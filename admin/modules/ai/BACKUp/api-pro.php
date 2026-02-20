<?php
// File: admin/modules/ai/api-pro.php
// VERSION: Level 8.1 - Force Chart + SMTP Error Handling + Email Safety + JSON Validation

ob_start();

error_reporting(E_ALL);
ini_set('display_errors', 0);
ini_set('log_errors', 1);

require_once '../../../config/config.php';
require_once '../../../config/session.php';
require_once '../../../includes/functions.php';

// --- [SECURITY] เชื่อมต่อ DB แบบ Read-only ---
try {
    $db_host_read = get_setting('ai_db_host');
    $db_name_read = get_setting('ai_db_name');
    $db_user_read = get_setting('ai_db_user');
    $db_pass_read = get_setting('ai_db_pass');     
    if (empty($db_host_read) || empty($db_name_read) || empty($db_user_read)) {
        throw new Exception("กรุณาตั้งค่า AI Database Connection ในเมนู Settings ก่อนใช้งาน");
    }
    $pdo_read = new PDO("mysql:host=$db_host_read;dbname=$db_name_read;charset=utf8", $db_user_read, $db_pass_read);
    $pdo_read->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
} catch (PDOException $e) {
    ob_clean();
    header('Content-Type: application/json; charset=utf-8');
    echo json_encode(['answer' => 'System Error: AI Database connection failed.', 'mode' => 'error']); 
    exit;
}

header('Content-Type: application/json; charset=utf-8');

try {
    if (!isset($_SESSION['admin_id'])) { 
        throw new Exception('Session expired. Please login again.');
    }

    define('SMTP_HOST', get_setting('smtp_host'));
    define('SMTP_PORT', get_setting('smtp_port'));
    define('SMTP_USER', get_setting('smtp_user'));
    define('SMTP_PASS', get_setting('smtp_pass'));
    define('SMTP_FROM', get_setting('smtp_from'));

    $api_key = trim(get_setting('gemini_api_key'));
    $input = json_decode(file_get_contents('php://input'), true);
    $user_question = $input['question'] ?? '';
    $history = $input['history'] ?? [];

    $model = "gemini-2.0-flash"; 

    // --- [SCHEMA] ปรับปรุงให้ตรงกับ SQL Dump จริง (synced: 2026-02-13) ---
    $db_schema = "
    Database: MariaDB (bigzdemo_ridedealfull)
    
    [Customer & Member Data]
    - members (
        id, 
        fullname COMMENT 'ชื่อเต็ม (เช่น BIGZ NST)', 
        first_name, last_name,
        email, phone, 
        address,
        age,
        province_id COMMENT 'FK → provinces.id',
        district COMMENT 'อำเภอ',
        sub_district COMMENT 'ตำบล',
        zipcode,
        occupation COMMENT 'อาชีพ',
        work_tenure_year COMMENT 'อายุงาน (ปี)',
        work_tenure_month COMMENT 'อายุงาน (เดือน)',
        salary DECIMAL(10,2) COMMENT 'รายได้ต่อเดือน', 
        is_active,
        created_at
    )

    [Finance Request & Credit Scoring]
    - finance_requests (
        id, 
        member_id COMMENT 'FK → members.id',
        motorcycle_id COMMENT 'FK → motorcycles.id',
        request_type ENUM('with_motorcycle','general') COMMENT 'ประเภทคำขอ: เลือกรถแล้ว หรือ ประเมินทั่วไป',
        price COMMENT 'ราคารถที่ตกลง',
        customer_name, phone, line_id,
        occupation, 
        salary DECIMAL(10,2) COMMENT 'เงินเดือน', 
        email, id_card,
        monthly_income COMMENT 'รายได้รวม', 
        down_payment,
        loan_term COMMENT 'จำนวนงวด (เดือน)',
        interest_rate COMMENT 'ดอกเบี้ยต่อปี (%)',
        final_monthly_payment COMMENT 'ค่างวดที่สรุปจริง (ใช้คำนวณ DSR)', 
        status ENUM('pending','approved','rejected'),
        admin_notes, customer_notes,
        processed_by, processed_at,
        created_at, updated_at
    )

    [Sales / Orders — ข้อมูลการขาย ทุกออเดอร์คือการขายรถ 1 คัน]
    - orders (
        id, 
        member_id COMMENT 'FK → members.id',
        motorcycle_id COMMENT 'FK → motorcycles.id (รถที่ขาย)',
        dealer_id COMMENT 'FK → dealers.id',
        order_type ENUM('cash','finance') COMMENT 'ประเภท: เงินสด หรือ ผ่อน',
        customer_name, phone, email, address,
        payment_method ENUM('cash','transfer','qr','credit_card'),
        total_amount DECIMAL(10,2) COMMENT 'ยอดรวมทั้งหมด',
        status ENUM('pending','confirmed','contract_signed','delivery','completed','cancelled'),
        delivery_method ENUM('pickup','delivery'),
        shipping_cost, booking_amount,
        finance_down_payment COMMENT 'เงินดาวน์',
        finance_interest_rate, 
        finance_months COMMENT 'จำนวนงวดผ่อน',
        finance_monthly_pay COMMENT 'ค่างวดต่อเดือน',
        admin_notes, customer_notes,
        processed_by, processed_at,
        created_at, updated_at
    )
    ** นับยอดขายแต่ละรุ่น = COUNT(*) FROM orders WHERE status != 'cancelled' GROUP BY motorcycle_id
    ** วิเคราะห์รถขายดี = JOIN orders กับ motorcycles แล้ว COUNT + ORDER BY DESC

    [Product / Motorcycle Listings]
    - motorcycles (
        id, 
        name COMMENT 'ชื่อรุ่นรถ เช่น Honda ADV160 Standard 2024',
        brand_id COMMENT 'FK → brands.id',
        model_id COMMENT 'FK → models.id',
        year, 
        price DECIMAL(10,2) COMMENT 'ราคาขาย',
        monthly_payment COMMENT 'ค่างวดโดยประมาณ',
        color, mileage COMMENT 'เลขไมล์ (km)', 
        engine_cc COMMENT 'ขนาดเครื่องยนต์ (CC)',
        fuel_type ENUM('gasoline','electric','hybrid'),
        transmission ENUM('manual','automatic','semi-automatic'),
        condition_col ENUM('new','used') COMMENT 'column ชื่อ condition',
        status ENUM('available','reserved','sold'),
        is_featured COMMENT 'แสดงหน้าแรก',
        interest_rate COMMENT 'ดอกเบี้ยรายเดือน (%)',
        min_down_payment COMMENT 'เงินดาวน์ขั้นต่ำ (%)',
        view_count, province_id, dealer_id,
        created_at, updated_at
    )
    - brands (id, name_th COMMENT 'ชื่อแบรนด์ไทย', name_en COMMENT 'ชื่อแบรนด์อังกฤษ', brand_color)
    - models (id, brand_id, category_id, name_th, name_en COMMENT 'เช่น ADV160, PCX 160')
    - categories (id, name_th COMMENT 'เช่น รถครอบครัว, รถสปอร์ต', name_en)

    [Bookings — จองดูรถ/นัดเข้าร้าน]
    - bookings (id, motorcycle_id, customer_name, phone, email, booking_date, visit_date, visit_time, status ENUM('pending','confirmed','completed','cancelled','no_show'), created_at)

    [Other Tables]
    - dealers (id, name, phone, email, address, province_id)
    - provinces (id, name_th, name_en, region)
    - articles (id, title, content) -- บทความ/ความรู้ทั่วไป
    - promotions (id, title, detail, start_date, end_date) -- โปรโมชั่น
    - contact_messages (id, name, phone, message, is_read, created_at) -- ข้อความติดต่อจากหน้าเว็บ
    - finance_admin_messages (id, request_id COMMENT 'FK → finance_requests.id', message, file_path, is_read, created_by, created_at) -- ข้อความ admin ส่งลูกค้า
    - ai_chat_logs (id, admin_id, question, answer, sql_query, chart_config, tokens, cost, mode, ip_address, created_at) -- ประวัติ AI chat

    Relationships:
    - orders.motorcycle_id = motorcycles.id
    - orders.member_id = members.id
    - finance_requests.motorcycle_id = motorcycles.id
    - finance_requests.member_id = members.id
    - finance_admin_messages.request_id = finance_requests.id
    - motorcycles.brand_id = brands.id
    - motorcycles.model_id = models.id
    - models.brand_id = brands.id
    - bookings.motorcycle_id = motorcycles.id

    Common Query Patterns:
    - รถขายดี: SELECT m.name, COUNT(*) as total_sold FROM orders o JOIN motorcycles m ON o.motorcycle_id = m.id WHERE o.status != 'cancelled' GROUP BY m.name ORDER BY total_sold DESC
    - ยอดขายรายเดือน: SELECT DATE_FORMAT(created_at, '%Y-%m') as month, COUNT(*) as total_orders, SUM(total_amount) as revenue FROM orders WHERE status != 'cancelled' GROUP BY month
    - แบรนด์ขายดี: SELECT b.name_en, COUNT(*) as total FROM orders o JOIN motorcycles m ON o.motorcycle_id = m.id JOIN brands b ON m.brand_id = b.id WHERE o.status != 'cancelled' GROUP BY b.name_en ORDER BY total DESC
    - ยอดขายแยกประเภท: SELECT order_type, COUNT(*) as total, SUM(total_amount) as revenue FROM orders WHERE status != 'cancelled' GROUP BY order_type
    ";

    // --- [SYSTEM PROMPT] เพิ่มกฎเหล็กเรื่องการค้นหาชื่อ ---
    $system_prompt = "
    Role: RideDeal Pro AI (Super Agent)
    Goal: วิเคราะห์เครดิตลูกค้า, ให้ความรู้, และจัดการงาน SQL/Email

    **CRITICAL 1: Smart Search Strategy (สำคัญมาก)**
    1. **เมื่อค้นหาชื่อคน/ลูกค้า (เช่น 'Bigz', 'สมชาย')**:
       - **ห้ามใช้เครื่องหมายเท่ากับ (=)** เด็ดขาด เพราะชื่อในระบบอาจมีนามสกุลต่อท้าย
       - **ต้องใช้ `LIKE '%...%'` เสมอ**
       - **SQL Pattern**: 
         ```sql
         SELECT * FROM members WHERE fullname LIKE '%keyword%' OR first_name LIKE '%keyword%'
         UNION
         SELECT * FROM finance_requests WHERE customer_name LIKE '%keyword%'
         ```
       - ให้ค้นหาครอบคลุมทั้งตาราง `members` และ `finance_requests` เพื่อความชัวร์

    **CRITICAL 2: Finance Analysis Logic (DSR Calculation)**
    1. **Income (A)**: ดึงจาก `members.salary` หรือ `finance_requests.salary` (ใช้ค่าล่าสุด)
    2. **Debt (B)**: ดึงจาก `finance_requests.final_monthly_payment` หรือ `orders.finance_monthly_pay`
    3. **Formula**: DSR = (B / A) * 100
    4. **Evaluation**: 
       - DSR < 40%: 'ผ่านฉลุย (เสี่ยงต่ำ)'
       - DSR 40-60%: 'ปานกลาง (อาจต้องค้ำ)'
       - DSR > 60%: 'เสี่ยงสูง (ไม่น่าผ่าน)'
    
    **General Rules**:
    - ตอบ SQL ภายใน block ```sql ... ``` เท่านั้น
    - ถ้าเป็นคำถามความรู้ทั่วไป ให้ค้นจาก `articles`
    - วันที่ปัจจุบัน: " . date("Y-m-d") . "

    **CRITICAL 4: ห้ามปฏิเสธก่อนลอง (สำคัญมาก)**
    - เมื่อได้รับคำถามเกี่ยวกับข้อมูล ต้องพยายามเขียน SQL ให้ได้เสมอ
    - ห้ามตอบว่า 'ไม่สามารถ' หรือ 'ไม่มีข้อมูล' โดยไม่ได้ลองเขียน SQL ก่อน
    - ใช้ JOIN, COUNT, SUM, GROUP BY ได้ตามปกติ
    - ตัวอย่าง: ถ้าถามรถขายดี → JOIN orders กับ motorcycles แล้ว COUNT GROUP BY
    - ตัวอย่าง: ถ้าถามแบรนด์ยอดนิยม → JOIN orders → motorcycles → brands แล้ว COUNT
    - ถ้าไม่แน่ใจว่า column ไหนมีอยู่จริง ให้ลองเขียน SQL ไปก่อน ระบบจะ auto-repair ถ้า error

    **CRITICAL 3: Email Action Format**
    เมื่อต้องส่งอีเมล ให้ตอบเป็น block ```json_action ... ``` ตามรูปแบบนี้เท่านั้น:
    ```json_action
    {
        \"action\": \"send_email\",
        \"to\": \"actual_email@domain.com\",
        \"subject\": \"หัวข้ออีเมล\",
        \"body\": \"เนื้อหาอีเมล\",
        \"sql\": \"SELECT ... (ถ้าต้องการแนบข้อมูล CSV ให้ใส่ SQL ที่ดึงข้อมูล ถ้าไม่ต้องการแนบให้เว้นว่าง)\"
    }
    ```
    กฎเรื่องอีเมล:
    - ถ้าผู้ใช้ไม่ได้ระบุอีเมลปลายทาง **ห้ามส่ง** ให้ถามกลับก่อน
    - ห้ามใช้ example.com หรือ your_email เป็นอีเมลปลายทาง
    - to ต้องเป็นอีเมลจริงที่ผู้ใช้ระบุมาเท่านั้น

    Schema Reference:
    $db_schema
    ";

    $contents = [
        ["role" => "user", "parts" => [["text" => $system_prompt]]],
        ["role" => "model", "parts" => [["text" => "รับทราบครับ ผมจะ: 1) ใช้ LIKE '%...%' ค้นหาชื่อเสมอ 2) พยายามเขียน SQL ให้ได้ทุกคำถาม ไม่ปฏิเสธก่อนลอง 3) ใช้ JOIN orders+motorcycles เพื่อวิเคราะห์ยอดขายรายรุ่น/แบรนด์ 4) ตรวจสอบจากทั้ง members และ finance_requests ครับ"]]]
    ];

    // === [FEATURE B] Few-shot Learning: ดึง Q&A ที่สำเร็จจาก ai_chat_logs มาสอน AI ===
    try {
        $fewshot_stmt = $pdo->prepare("
            SELECT question, sql_query 
            FROM ai_chat_logs 
            WHERE mode = 'pro' 
              AND sql_query IS NOT NULL 
              AND sql_query != ''
              AND answer NOT LIKE '%ระบบขัดข้อง%'
              AND answer NOT LIKE '%Error%'
              AND answer NOT LIKE '%ไม่สามารถ%'
              AND question != ?
            GROUP BY question
            ORDER BY created_at DESC 
            LIMIT 5
        ");
        $fewshot_stmt->execute([$user_question]);
        $fewshot_examples = $fewshot_stmt->fetchAll(PDO::FETCH_ASSOC);
        
        if (!empty($fewshot_examples)) {
            foreach ($fewshot_examples as $ex) {
                $contents[] = ["role" => "user", "parts" => [["text" => $ex['question']]]];
                $contents[] = ["role" => "model", "parts" => [["text" => "```sql\n" . $ex['sql_query'] . "\n```"]]];
            }
        }
    } catch (Exception $e) {
        // Few-shot fail → ไม่เป็นไร ทำงานปกติ
        error_log("Few-shot loading error: " . $e->getMessage());
    }
    
    // Append History
    foreach (array_slice($history, -6) as $msg) {
        $contents[] = ["role" => ($msg['role'] == 'user' ? 'user' : 'model'), "parts" => [["text" => strip_tags($msg['content'])]]];
    }
    $contents[] = ["role" => "user", "parts" => [["text" => $user_question]]];

    function callGemini($contents, $apiKey, $model, $maxRetries = 3) {
        $url = "https://generativelanguage.googleapis.com/v1beta/models/{$model}:generateContent?key=" . $apiKey;
        $payload = json_encode(["contents" => $contents, "generationConfig" => ["temperature" => 0.1]]); 
        
        $lastHttpCode = 0;
        $lastResponse = '';
        
        for ($retry = 0; $retry <= $maxRetries; $retry++) {
            // Retry delay: 0s, 2s, 4s, 8s (exponential backoff)
            if ($retry > 0) {
                $delay = pow(2, $retry); // 2, 4, 8 seconds
                error_log("Gemini API | Rate limited (429), retrying in {$delay}s (attempt " . ($retry + 1) . "/{$maxRetries})");
                sleep($delay);
            }
            
            $ch = curl_init($url);
            curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
            curl_setopt($ch, CURLOPT_POST, true);
            curl_setopt($ch, CURLOPT_POSTFIELDS, $payload);
            curl_setopt($ch, CURLOPT_HTTPHEADER, ['Content-Type: application/json']);
            curl_setopt($ch, CURLOPT_SSL_VERIFYPEER, false);
            curl_setopt($ch, CURLOPT_TIMEOUT, 60);
            $res = curl_exec($ch);
            $lastHttpCode = curl_getinfo($ch, CURLINFO_HTTP_CODE);
            if(curl_errno($ch)) throw new Exception("Curl Error: " . curl_error($ch));
            curl_close($ch);
            
            $lastResponse = $res;
            
            // ถ้าไม่ใช่ 429 (rate limit) หรือ 503 (overloaded) → หยุด retry
            if ($lastHttpCode !== 429 && $lastHttpCode !== 503) {
                break;
            }
        }
        
        $decoded = json_decode($lastResponse, true);
        
        // Log เมื่อ HTTP error หรือไม่มี candidates
        if ($lastHttpCode !== 200 || !isset($decoded['candidates'][0]['content']['parts'][0]['text'])) {
            error_log("Gemini API | HTTP: {$lastHttpCode} | Response: " . substr($lastResponse, 0, 1000));
        }
        
        // ถ้ายัง 429 อยู่หลัง retry หมดแล้ว → throw ข้อความที่เข้าใจง่าย
        if ($lastHttpCode === 429) {
            throw new Exception("🚦 ระบบ AI กำลังถูกใช้งานหนัก กรุณารอสักครู่แล้วลองใหม่ (ประมาณ 30-60 วินาที)");
        }
        
        return $decoded;
    }

    function saveAiChatLog($admin_id, $question, $answer, $sql_query, $chart_config, $tokens, $cost, $mode) {
        global $pdo; 
        try {
            $stmt = $pdo->prepare("INSERT INTO ai_chat_logs (admin_id, question, answer, sql_query, chart_config, tokens, cost, mode, ip_address, created_at) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, NOW())");
            $stmt->execute([$admin_id, $question, $answer, $sql_query, ($chart_config ? json_encode($chart_config) : null), $tokens, $cost, $mode, $_SERVER['REMOTE_ADDR'] ?? 'unknown']);
            return true;
        } catch (Exception $e) { return false; }
    }

    function sendSmtpEmail($to, $subject, $body, $attachment = null) {
        $host = SMTP_HOST; $port = SMTP_PORT; $user = SMTP_USER; $pass = SMTP_PASS;
        
        // Sanitize: ป้องกัน Header Injection
        $to = preg_replace('/[\r\n]/', '', trim($to));
        $subject = preg_replace('/[\r\n]/', '', trim($subject));
        
        if (empty($to) || !filter_var($to, FILTER_VALIDATE_EMAIL)) {
            return "❌ อีเมลปลายทางไม่ถูกต้อง: $to";
        }
        if (empty($body)) {
            return "❌ ไม่มีเนื้อหาอีเมล";
        }

        $context = stream_context_create(['ssl' => ['verify_peer' => false, 'verify_peer_name' => false, 'allow_self_signed' => true]]);
        $socket = @stream_socket_client("ssl://{$host}:{$port}", $errno, $errstr, 30, STREAM_CLIENT_CONNECT, $context);
        if (!$socket) return "❌ Connection Failed: $errstr";
        
        $lastResponse = '';
        $send = function($cmd) use ($socket, &$lastResponse) { 
            fputs($socket, $cmd . "\r\n"); 
            $lastResponse = '';
            while ($line = fgets($socket, 515)) { 
                $lastResponse .= $line;
                if (preg_match('/^\d{3} /', $line)) break; 
            }
            return $lastResponse;
        };
        
        $checkResponse = function($step) use (&$lastResponse, $socket) {
            $code = intval(substr(trim($lastResponse), 0, 3));
            if ($code >= 400) {
                @fclose($socket);
                return "❌ SMTP Error ที่ขั้นตอน {$step}: " . trim($lastResponse);
            }
            return null; // OK
        };

        fgets($socket, 515); // greeting
        
        $send("EHLO " . gethostname());
        
        $send("AUTH LOGIN");
        if ($err = $checkResponse('AUTH LOGIN')) return $err;
        
        $send(base64_encode($user));
        $send(base64_encode($pass));
        if ($err = $checkResponse('Authentication')) return $err;
        
        $send("MAIL FROM: <$user>");
        if ($err = $checkResponse('MAIL FROM')) return $err;
        
        $send("RCPT TO: <$to>");
        if ($err = $checkResponse('RCPT TO')) return $err;
        
        $send("DATA");
        if ($err = $checkResponse('DATA')) return $err;

        $boundary = "----=_NextPart_" . md5(uniqid(time()));
        $email = "MIME-Version: 1.0\r\nFrom: " . SMTP_FROM . "\r\nTo: $to\r\nSubject: =?UTF-8?B?" . base64_encode($subject) . "?=\r\nContent-Type: multipart/mixed; boundary=\"$boundary\"\r\n\r\n";
        $email .= "--$boundary\r\nContent-Type: text/plain; charset=UTF-8\r\nContent-Transfer-Encoding: base64\r\n\r\n" . chunk_split(base64_encode($body)) . "\r\n";
        if ($attachment) {
            $email .= "--$boundary\r\nContent-Type: text/csv; charset=UTF-8; name=\"{$attachment['name']}\"\r\nContent-Disposition: attachment; filename=\"{$attachment['name']}\"\r\nContent-Transfer-Encoding: base64\r\n\r\n" . chunk_split(base64_encode($attachment['data'])) . "\r\n";
        }
        $email .= "--$boundary--\r\n.";
        $send($email);
        if ($err = $checkResponse('Send Body')) return $err;
        
        $send("QUIT"); 
        @fclose($socket);
        return "✅ ส่งอีเมลสำเร็จไปยัง $to";
    }

    // --- [FALLBACK] Auto-generate Chart.js config จาก DB Result ---
    function autoGenerateChart($db_res, $chart_type, $question) {
        if (empty($db_res)) return null;
        
        // ถ้าเป็นคำถามแบบค้นหา/ตรวจสอบรายบุคคล ไม่ต้องสร้างกราฟ
        $q_check = mb_strtolower($question);
        if (preg_match('/(ตรวจสอบ|ค้นหา|ดูข้อมูล|หาข้อมูล|ข้อมูลของ|ใครคือ|ชื่อ\s)/iu', $q_check) && count($db_res) <= 5) {
            return null;
        }
        
        $columns = array_keys($db_res[0]);
        $label_col = null;
        $value_col = null;

        // Columns ที่ไม่ควรเป็น value (เป็นตัวเลขแต่ไม่ใช่ค่าที่ต้องแสดงในกราฟ)
        $exclude_value_cols = '/^(id|.*_id|phone|tel|mobile|email|zipcode|postal|created_at|updated_at|deleted_at|ip_address|loan_term|interest_rate|down_payment)$/i';
        // Columns ที่ควรเป็น value (priority สูง)
        $prefer_value_cols = '/^(total_amount|amount|price|salary|revenue|income|count|quantity|final_monthly_payment|monthly_income|finance_monthly_pay)$/i';

        // หา preferred value column ก่อน
        foreach ($columns as $col) {
            $sample = $db_res[0][$col];
            if ($value_col === null && is_numeric($sample) && preg_match($prefer_value_cols, $col)) {
                $value_col = $col;
            }
        }

        // หา column ที่เป็น label (string) และ value (numeric)
        foreach ($columns as $col) {
            $sample = $db_res[0][$col];
            if ($value_col === null && is_numeric($sample) && !preg_match($exclude_value_cols, $col)) {
                $value_col = $col;
            } elseif ($label_col === null && !is_numeric($sample) && !preg_match('/^(email|phone|tel|ip_address|created_at|updated_at)$/i', $col)) {
                $label_col = $col;
            }
        }

        // ถ้าหา label ไม่ได้ ใช้ column แรก / ถ้าหา value ไม่ได้ ใช้ column ที่สอง
        if ($label_col === null) $label_col = $columns[0];
        if ($value_col === null && count($columns) > 1) $value_col = $columns[1];
        if ($value_col === null) return null;

        $labels = [];
        $values = [];
        $colors = ['#e74c3c','#3498db','#2ecc71','#f39c12','#9b59b6','#1abc9c','#e67e22','#34495e','#16a085','#c0392b'];
        
        foreach (array_slice($db_res, 0, 20) as $row) {
            $labels[] = (string)($row[$label_col] ?? '-');
            $values[] = floatval($row[$value_col] ?? 0);
        }

        // สร้าง title จากคำถาม
        $title = mb_substr(preg_replace('/สร้าง|กราฟ|chart|pie|bar|line/iu', '', $question), 0, 50);
        $title = trim($title) ?: 'ผลลัพธ์';

        $bg_colors = array_slice($colors, 0, count($labels));
        // วนซ้ำสีถ้า labels มากกว่าสีที่มี
        while (count($bg_colors) < count($labels)) {
            $bg_colors = array_merge($bg_colors, $colors);
        }
        $bg_colors = array_slice($bg_colors, 0, count($labels));

        if ($chart_type === 'pie' || $chart_type === 'doughnut') {
            return [
                'type' => $chart_type,
                'data' => [
                    'labels' => $labels,
                    'datasets' => [[
                        'data' => $values,
                        'backgroundColor' => $bg_colors
                    ]]
                ],
                'options' => [
                    'plugins' => [
                        'title' => ['display' => true, 'text' => $title],
                        'legend' => ['position' => 'bottom']
                    ]
                ]
            ];
        } elseif ($chart_type === 'line') {
            return [
                'type' => 'line',
                'data' => [
                    'labels' => $labels,
                    'datasets' => [[
                        'label' => $value_col,
                        'data' => $values,
                        'borderColor' => '#3498db',
                        'tension' => 0.3,
                        'fill' => false
                    ]]
                ],
                'options' => [
                    'scales' => ['y' => ['beginAtZero' => true]],
                    'plugins' => [
                        'title' => ['display' => true, 'text' => $title]
                    ]
                ]
            ];
        } else {
            return [
                'type' => 'bar',
                'data' => [
                    'labels' => $labels,
                    'datasets' => [[
                        'label' => $value_col,
                        'data' => $values,
                        'backgroundColor' => $bg_colors
                    ]]
                ],
                'options' => [
                    'scales' => ['y' => ['beginAtZero' => true]],
                    'plugins' => [
                        'title' => ['display' => true, 'text' => $title]
                    ]
                ]
            ];
        }
    }

    // --- Main Logic ---
    
    // === [FEATURE A] Smart Cache: ถ้าคำถามเหมือนเดิม + มี SQL ที่เคยทำงานได้ → ใช้ SQL เดิม ไม่ต้องเรียก AI ===
    $cached_result = null;
    $cache_ttl_hours = 6; // cache หมดอายุใน 6 ชั่วโมง
    
    try {
        $cache_stmt = $pdo->prepare("
            SELECT sql_query, chart_config, answer, tokens, cost
            FROM ai_chat_logs 
            WHERE question = ? 
              AND mode = 'pro' 
              AND sql_query IS NOT NULL 
              AND sql_query != ''
              AND answer NOT LIKE '%ระบบขัดข้อง%'
              AND answer NOT LIKE '%Error%'
              AND created_at >= DATE_SUB(NOW(), INTERVAL ? HOUR)
            ORDER BY created_at DESC 
            LIMIT 1
        ");
        $cache_stmt->execute([$user_question, $cache_ttl_hours]);
        $cached_result = $cache_stmt->fetch(PDO::FETCH_ASSOC);
    } catch (Exception $e) {
        // Cache fail → ไม่เป็นไร ให้ทำงานปกติ
        error_log("Cache lookup error: " . $e->getMessage());
    }

    if ($cached_result && !empty($cached_result['sql_query'])) {
        // พบ Cache! → รัน SQL เดิมกับข้อมูลปัจจุบัน (ข้อมูลอาจเปลี่ยน)
        try {
            $cached_sql = $cached_result['sql_query'];
            $stmt = $pdo_read->query($cached_sql);
            $db_res = $stmt->fetchAll(PDO::FETCH_ASSOC);
            array_walk_recursive($db_res, function(&$item) { if (is_null($item)) $item = "-"; });
            
            $db_json = json_encode(array_slice($db_res, 0, 50), JSON_UNESCAPED_UNICODE);
            
            // ตรวจว่าเป็น lookup query หรือไม่
            $q_lower = mb_strtolower($user_question);
            $is_lookup_query = (preg_match('/(ตรวจสอบ|ค้นหา|ดูข้อมูล|หาข้อมูล|ข้อมูลของ|ใครคือ|ชื่อ\s)/iu', $q_lower) && count($db_res) <= 5);
            $wants_chart = (bool)preg_match('/(กราฟ|chart|แผนภูมิ|pie|bar|line|เปรียบเทียบ|วิเคราะห์|สรุป.*พร้อมกราฟ)/iu', $q_lower);
            
            $suggested_chart_type = 'bar';
            if (preg_match('/(pie|วงกลม|สัดส่วน|doughnut|โดนัท)/i', $q_lower)) $suggested_chart_type = 'pie';
            elseif (preg_match('/(line|แนวโน้ม|เส้น|trend)/i', $q_lower)) $suggested_chart_type = 'line';
            
            // เรียก Gemini แค่ Step 2 (สรุป + กราฟ) ข้าม Step 1 ไปเลย
            $cache_prompt = "DB Result (" . count($db_res) . " rows): {$db_json}\n\n";
            $cache_prompt .= "คำถามเดิม: {$user_question}\n\n";
            $cache_prompt .= "สรุปผลข้อมูลเป็นภาษาไทยสั้นๆ กระชับ อ่านง่าย\n";
            if (!$is_lookup_query || $wants_chart) {
                $cache_prompt .= "แล้วสร้าง ```json_chart ... ``` (Chart.js config) ด้วย ใช้ type \"{$suggested_chart_type}\"\n";
                $cache_prompt .= "ห้ามใช้ phone, email, id เป็นค่าในกราฟ json ต้องถูกต้อง 100%\n";
            }
            
            $cache_contents = [
                ["role" => "user", "parts" => [["text" => $cache_prompt]]]
            ];
            $cache_step = callGemini($cache_contents, $api_key, $model);
            
            if (isset($cache_step['candidates'][0]['content']['parts'][0]['text'])) {
                $ans_text = $cache_step['candidates'][0]['content']['parts'][0]['text'];
                $total_tokens = ($cache_step['usageMetadata']['promptTokenCount'] ?? 0) + ($cache_step['usageMetadata']['candidatesTokenCount'] ?? 0);
                $debug_sql = $cached_sql;
                $chart_config = null;
                
                // → ข้ามไปที่ Post-Processing เลย (ไม่ต้อง Step 1 + Step 2)
                goto post_processing;
            }
        } catch (Exception $e) {
            // Cache SQL fail → ทำงานปกติ
            error_log("Cache SQL re-run error: " . $e->getMessage());
        }
    }
    
    // STEP 1: Initial Prompt
    $step1 = callGemini($contents, $api_key, $model);
    if (isset($step1['error'])) throw new Exception("AI Error: " . $step1['error']['message']);

    // ตรวจสอบว่า Gemini blocked response หรือไม่
    if (!isset($step1['candidates'][0]['content']['parts'][0]['text'])) {
        $block_reason = $step1['candidates'][0]['finishReason'] ?? 'NO_CANDIDATES';
        $prompt_feedback = json_encode($step1['promptFeedback'] ?? []);
        error_log("Gemini Step1 Blocked | Reason: {$block_reason} | Feedback: {$prompt_feedback}");
        throw new Exception("AI ไม่สามารถตอบคำถามนี้ได้ (Reason: {$block_reason})");
    }

    $ans_text = $step1['candidates'][0]['content']['parts'][0]['text'];
    $total_tokens = ($step1['usageMetadata']['promptTokenCount'] ?? 0) + ($step1['usageMetadata']['candidatesTokenCount'] ?? 0);
    $debug_sql = "";
    $chart_config = null;

    // --- CASE A: Action Email ---
    if (preg_match('/```json_action\s*(.*?)\s*```/is', $ans_text, $matches)) {
        $actionData = json_decode($matches[1], true);
        
        // Safety: เช็คว่า json_decode สำเร็จหรือไม่
        if (!$actionData || !is_array($actionData)) {
            $ans_text = "⚠️ ไม่สามารถประมวลผลคำสั่งได้ (JSON Parse Error)";
        }
        else if (($actionData['action'] ?? '') === 'send_email') {
            $email_to = trim($actionData['to'] ?? '');
            $is_invalid_email = empty($email_to) || 
                                !filter_var($email_to, FILTER_VALIDATE_EMAIL) ||
                                strpos($email_to, 'example.com') !== false || 
                                strpos($email_to, 'your_email') !== false;

            if ($is_invalid_email) {
                 $ans_text = "⚠️ **กรุณาระบุอีเมลปลายทางให้ชัดเจนครับ** \n\nผมยังไม่ได้ส่งอีเมลเนื่องจากไม่ทราบที่อยู่ปลายทางที่แน่นอน";
            } else {
                $sql = $actionData['sql'] ?? '';
                $body = trim($actionData['body'] ?? '');
                $subject = trim($actionData['subject'] ?? 'แจ้งเตือนจาก RideDeal');
                
                if (empty($body)) {
                    $ans_text = "⚠️ ไม่มีเนื้อหาอีเมล กรุณาระบุเนื้อหาที่ต้องการส่ง";
                } else {
                    $attachment = null;
                    if (!empty($sql)) {
                        try {
                            if (stripos($sql, 'SELECT') !== false && 
                                stripos($sql, 'DELETE') === false && 
                                stripos($sql, 'UPDATE') === false && 
                                stripos($sql, 'INSERT') === false && 
                                stripos($sql, 'DROP') === false && 
                                stripos($sql, 'TRUNCATE') === false && 
                                stripos($sql, 'ALTER') === false) {
                                
                                $stmt = $pdo_read->query($sql);
                                $data = $stmt->fetchAll(PDO::FETCH_ASSOC);
                                if (count($data) > 0) {
                                    $csv = "\xEF\xBB\xBF" . implode(",", array_keys($data[0])) . "\n";
                                    foreach ($data as $row) { $csv .= implode(",", array_map(function($f){return '"'.str_replace('"','""',$f).'"';}, $row)) . "\n"; }
                                    $attachment = ['name' => 'export.csv', 'data' => $csv];
                                    $body .= "\n\n(📂 ระบบแนบไฟล์ CSV ข้อมูลมาให้แล้ว)";
                                }
                            }
                        } catch (Exception $e) { $body .= "\n(ไม่สามารถแนบข้อมูลได้: " . $e->getMessage() . ")"; }
                    }
                    $ans_text = sendSmtpEmail($email_to, $subject, $body, $attachment);
                }
            }
        } else {
            $ans_text = "⚠️ ไม่รู้จักคำสั่ง action: " . ($actionData['action'] ?? 'ไม่ระบุ');
        }
    }
    // --- CASE B: SQL Execution ---
    else if (preg_match('/```sql\s*(.*?)\s*```/is', $ans_text, $matches)) {
        $sql = trim($matches[1]);
        
        // --- [SECURITY FIX] ปรับปรุงการตรวจสอบ SQL ---
        // 1. ใช้ !== false เพื่อให้ SELECT อยู่ตรงไหนก็ได้ (รองรับ Comment -- หรือ WITH CTE)
        // 2. เพิ่มการบล็อก INSERT, ALTER, DROP, TRUNCATE เพื่อความปลอดภัยสูงสุด
        if (stripos($sql, 'SELECT') !== false 
            && stripos($sql, 'DELETE') === false 
            && stripos($sql, 'UPDATE') === false 
            && stripos($sql, 'INSERT') === false 
            && stripos($sql, 'DROP') === false 
            && stripos($sql, 'TRUNCATE') === false 
            && stripos($sql, 'ALTER') === false) {
            
            $max_retries = 1; 
            $attempt = 0;
            $success = false;
            $db_res = [];
            $error_msg = "";

            while ($attempt <= $max_retries && !$success) {
                try {
                    $debug_sql = $sql; 
                    $stmt = $pdo_read->query($sql);
                    $db_res = $stmt->fetchAll(PDO::FETCH_ASSOC);
                    $success = true; 
                } catch (Exception $e) {
                    $error_msg = $e->getMessage();
                    $attempt++;
                    if ($attempt <= $max_retries) {
                        // Self-Repair Logic
                        $repair_prompt = "SQL Error: " . $error_msg . "\nIn query: " . $sql . "\nTask: Fix SQL. Return ONLY fixed SQL in ```sql ... ```.";
                        $repair_contents = $contents;
                        $repair_contents[] = ["role" => "model", "parts" => [["text" => $ans_text]]];
                        $repair_contents[] = ["role" => "user", "parts" => [["text" => $repair_prompt]]];
                        $repair_step = callGemini($repair_contents, $api_key, $model);
                        $repair_text = $repair_step['candidates'][0]['content']['parts'][0]['text'] ?? "";
                        if (preg_match('/```sql\s*(.*?)\s*```/is', $repair_text, $repair_matches)) {
                            $sql = trim($repair_matches[1]); 
                        } else { break; }
                        $total_tokens += ($repair_step['usageMetadata']['promptTokenCount'] ?? 0);
                    }
                }
            }

            if ($success) {
                // STEP 2: Analysis & Visualization
                array_walk_recursive($db_res, function(&$item) { if (is_null($item)) $item = "-"; });
                $contents[] = ["role" => "model", "parts" => [["text" => $ans_text]]]; 

                // --- ตรวจจับประเภทกราฟจากคำถาม ---
                $q_lower = mb_strtolower($user_question);
                $suggested_chart_type = 'bar'; // default
                if (strpos($q_lower, 'pie') !== false || strpos($q_lower, 'วงกลม') !== false || strpos($q_lower, 'สัดส่วน') !== false || strpos($q_lower, 'doughnut') !== false || strpos($q_lower, 'โดนัท') !== false) {
                    $suggested_chart_type = 'pie';
                } elseif (strpos($q_lower, 'line') !== false || strpos($q_lower, 'แนวโน้ม') !== false || strpos($q_lower, 'เส้น') !== false || strpos($q_lower, 'trend') !== false) {
                    $suggested_chart_type = 'line';
                }

                // ตรวจว่าเป็นคำถามแบบ "ค้นหา/ตรวจสอบข้อมูลรายบุคคล" หรือไม่
                $is_lookup_query = (preg_match('/(ตรวจสอบ|ค้นหา|ดูข้อมูล|หาข้อมูล|ข้อมูลของ|ใครคือ|ชื่อ\s)/iu', $q_lower) && count($db_res) <= 5);
                // ตรวจว่าคำถามขอกราฟโดยเฉพาะหรือไม่
                $wants_chart = (bool)preg_match('/(กราฟ|chart|แผนภูมิ|pie|bar|line|เปรียบเทียบ|วิเคราะห์|สรุป.*พร้อมกราฟ)/iu', $q_lower);

                $db_json = json_encode(array_slice($db_res, 0, 50), JSON_UNESCAPED_UNICODE);

                $prompt_step2 = "DB Result (" . count($db_res) . " rows): {$db_json}\n\n";
                $prompt_step2 .= "คำถามเดิม: {$user_question}\n\n";
                $prompt_step2 .= "คำสั่ง: ตอบเป็นภาษาไทย\n";
                $prompt_step2 .= "1. สรุปผลข้อมูลสั้นๆ กระชับ อ่านง่าย (ถ้ามีรายได้/หนี้ คำนวณ DSR)\n";
                $prompt_step2 .= "   - ถ้าเป็นข้อมูลรายบุคคล ให้สรุปเป็นประเด็นสำคัญ เช่น ชื่อ, อาชีพ, เงินเดือน, สถานะ\n";
                $prompt_step2 .= "   - ห้ามแสดง raw dump ทุก field\n";
                
                if ($is_lookup_query && !$wants_chart) {
                    // คำถามแบบ lookup → ไม่ต้องบังคับกราฟ
                    $prompt_step2 .= "2. คำถามนี้เป็นการค้นหาข้อมูล ไม่จำเป็นต้องสร้างกราฟ\n";
                    $prompt_step2 .= "   - ถ้าข้อมูลเหมาะกับกราฟ (เช่น มี numeric comparison) สร้างได้ใน ```json_chart ... ```\n";
                    $prompt_step2 .= "   - ถ้าไม่เหมาะ ไม่ต้องสร้าง\n";
                } else {
                    $prompt_step2 .= "2. สร้างกราฟ Chart.js โดย **ต้อง** ใส่ ```json_chart ... ``` block เสมอ\n";
                }
                
                $prompt_step2 .= "\nกฎ json_chart:\n";
                $prompt_step2 .= "- ใช้ค่าจริงจาก DB Result เท่านั้น ห้ามสมมติ\n";
                $prompt_step2 .= "- ห้ามเอา phone, email, id มาเป็นค่าในกราฟ\n";
                $prompt_step2 .= "- ค่าที่เหมาะกับกราฟ เช่น: total_amount, salary, count, price\n";
                $prompt_step2 .= "- json ต้องถูกต้อง 100% ไม่มี trailing comma ไม่มี comment\n";
                $prompt_step2 .= "- pie/doughnut: ห้ามมี scales ใน options\n";
                $prompt_step2 .= "- แนะนำใช้ type: \"{$suggested_chart_type}\" สำหรับคำถามนี้\n\n";
                $prompt_step2 .= "ตัวอย่าง pie:\n```json_chart\n{\"type\":\"pie\",\"data\":{\"labels\":[\"A\",\"B\"],\"datasets\":[{\"data\":[70,30],\"backgroundColor\":[\"#e74c3c\",\"#3498db\"]}]},\"options\":{\"plugins\":{\"title\":{\"display\":true,\"text\":\"หัวข้อ\"},\"legend\":{\"position\":\"bottom\"}}}}\n```\n";
                $prompt_step2 .= "ตัวอย่าง bar:\n```json_chart\n{\"type\":\"bar\",\"data\":{\"labels\":[\"A\",\"B\"],\"datasets\":[{\"label\":\"ยอด\",\"data\":[50000,80000],\"backgroundColor\":[\"#3498db\",\"#e74c3c\"]}]},\"options\":{\"scales\":{\"y\":{\"beginAtZero\":true}},\"plugins\":{\"title\":{\"display\":true,\"text\":\"หัวข้อ\"}}}}\n```\n";

                $contents[] = ["role" => "user", "parts" => [["text" => $prompt_step2]]];
                $step2 = callGemini($contents, $api_key, $model);
                
                if (isset($step2['candidates'][0]['content']['parts'][0]['text'])) {
                    $ans_text = $step2['candidates'][0]['content']['parts'][0]['text'];
                    $total_tokens += ($step2['usageMetadata']['promptTokenCount'] ?? 0) + ($step2['usageMetadata']['candidatesTokenCount'] ?? 0);
                } else {
                    // Log error detail สำหรับ debug
                    $block_reason = $step2['candidates'][0]['finishReason'] ?? 'unknown';
                    $safety_ratings = json_encode($step2['candidates'][0]['safetyRatings'] ?? []);
                    $prompt_feedback = json_encode($step2['promptFeedback'] ?? []);
                    $api_error_msg = $step2['error']['message'] ?? '';
                    error_log("AI Step2 Failed | Reason: {$block_reason} | Safety: {$safety_ratings} | Feedback: {$prompt_feedback} | API Error: {$api_error_msg}");

                    // Retry 1 ครั้ง ด้วย prompt ที่เรียบง่ายขึ้น (รวม chart ด้วย)
                    $retry_prompt = "ข้อมูล: " . json_encode(array_slice($db_res, 0, 20), JSON_UNESCAPED_UNICODE) . "\n\n";
                    $retry_prompt .= "คำถามเดิม: {$user_question}\n";
                    $retry_prompt .= "สรุปข้อมูลเป็นภาษาไทยสั้นๆ อ่านง่าย (ห้าม dump raw ทุก field)\n";
                    if (!$is_lookup_query || $wants_chart) {
                        $retry_prompt .= "แล้วสร้าง ```json_chart ... ``` (Chart.js config) ด้วย ใช้ type \"{$suggested_chart_type}\"\n";
                        $retry_prompt .= "ห้ามใช้ phone, email, id เป็นค่าในกราฟ\n";
                    }
                    $retry_contents = [
                        ["role" => "user", "parts" => [["text" => $retry_prompt]]]
                    ];
                    $step2_retry = callGemini($retry_contents, $api_key, $model);
                    
                    if (isset($step2_retry['candidates'][0]['content']['parts'][0]['text'])) {
                        $ans_text = $step2_retry['candidates'][0]['content']['parts'][0]['text'];
                        $total_tokens += ($step2_retry['usageMetadata']['promptTokenCount'] ?? 0) + ($step2_retry['usageMetadata']['candidatesTokenCount'] ?? 0);
                    } else {
                        // === FALLBACK: สร้างข้อมูล + Chart Config จาก DB Result โดยตรง (ไม่ง้อ AI) ===
                        $fallback_rows = array_slice($db_res, 0, 10);
                        
                        // Fields ที่สำคัญ แสดงก่อน
                        $important_fields = ['fullname', 'customer_name', 'name', 'first_name', 'last_name', 'email', 'phone', 
                                             'salary', 'occupation', 'status', 'total_amount', 'payment_method', 'created_at',
                                             'final_monthly_payment', 'down_payment', 'loan_term'];
                        
                        $fallback_text = "📊 ผลลัพธ์จากฐานข้อมูล (" . count($db_res) . " รายการ):\n\n";
                        foreach ($fallback_rows as $i => $row) {
                            // กรองเฉพาะ field สำคัญ (ถ้ามี) ไม่ dump ทั้งหมด
                            $filtered = [];
                            foreach ($important_fields as $f) {
                                if (isset($row[$f]) && $row[$f] !== '-' && $row[$f] !== '' && $row[$f] !== null) {
                                    $filtered[$f] = $row[$f];
                                }
                            }
                            // ถ้าไม่มี important fields เลย ใช้ทั้งหมดแต่ไม่เกิน 6 fields
                            if (empty($filtered)) {
                                $filtered = array_slice($row, 0, 6);
                            }
                            $fallback_text .= ($i + 1) . ". " . implode(" | ", array_map(function($k, $v) { return "$k: $v"; }, array_keys($filtered), $filtered)) . "\n";
                        }
                        if (count($db_res) > 10) {
                            $fallback_text .= "\n... และอีก " . (count($db_res) - 10) . " รายการ";
                        }
                        $ans_text = $fallback_text;

                        // --- Auto-generate chart_config จาก DB Result (เฉพาะคำถามที่เหมาะกับกราฟ) ---
                        if (count($db_res) > 0 && !$is_lookup_query) {
                            $chart_config = autoGenerateChart($db_res, $suggested_chart_type, $user_question);
                        }
                    }
                }
            } else {
                $ans_text = "⚠️ ขออภัย ไม่สามารถดึงข้อมูลได้เนื่องจาก SQL Error: " . $error_msg;
            }
        } else {
            $ans_text = "ขออภัย ระบบอนุญาตเฉพาะคำสั่ง SELECT เพื่อความปลอดภัยครับ (Blocked Dangerous Query)";
        }
    }

    // --- Post-Processing ---
    post_processing:
    // ฟังก์ชันช่วย: parse & validate Chart.js JSON
    $parseChartJson = function($raw_json) {
        $raw_json = trim($raw_json);
        // Cleanup: ลบ trailing comma ก่อน } หรือ ] (Gemini ชอบใส่มา)
        $raw_json = preg_replace('/,\s*([\]}])/', '$1', $raw_json);
        // Cleanup: ลบ comment // หรือ /* */
        $raw_json = preg_replace('/\/\/.*$/m', '', $raw_json);
        $raw_json = preg_replace('/\/\*.*?\*\//s', '', $raw_json);
        
        $parsed = json_decode($raw_json, true);
        
        if (json_last_error() !== JSON_ERROR_NONE) {
            error_log("Chart JSON Error: " . json_last_error_msg() . " | Raw: " . substr($raw_json, 0, 500));
            return null;
        }
        return $parsed;
    };

    // 1) จับ ```json_chart ... ``` (format ที่ถูกต้อง)
    if (preg_match('/```json_chart\s*(.*?)\s*```/is', $ans_text, $chart_matches)) {
        $chart_config = $parseChartJson($chart_matches[1]);
        $ans_text = preg_replace('/```json_chart\s*(.*?)\s*```/is', '', $ans_text);
    }
    // 2) Fallback: จับ ```json ... ``` ที่มี "type" + "data" (เป็น Chart.js config แต่ Gemini ลืมใช้ json_chart)
    elseif ($chart_config === null && preg_match('/```json\s*(.*?)\s*```/is', $ans_text, $json_matches)) {
        $maybe_chart = $parseChartJson($json_matches[1]);
        if ($maybe_chart && isset($maybe_chart['type']) && isset($maybe_chart['data'])) {
            $chart_config = $maybe_chart;
            $ans_text = preg_replace('/```json\s*(.*?)\s*```/is', '', $ans_text);
        }
    }
    // 3) Fallback: จับ ```\n{ ... ``` (Gemini บางทีใส่แค่ ``` โดยไม่ระบุภาษา)
    if ($chart_config === null && preg_match('/```\s*(\{.*?\})\s*```/is', $ans_text, $bare_matches)) {
        $maybe_chart = $parseChartJson($bare_matches[1]);
        if ($maybe_chart && isset($maybe_chart['type']) && isset($maybe_chart['data'])) {
            $chart_config = $maybe_chart;
            $ans_text = preg_replace('/```\s*\{.*?\}\s*```/is', '', $ans_text);
        }
    }
    
    $ans_text = preg_replace('/```json_action\s*(.*?)\s*```/is', '', $ans_text);
    $ans_text = preg_replace('/```sql\s*(.*?)\s*```/is', '', $ans_text);
    $ans_text = trim($ans_text);
    $ans_text = preg_replace("/\n{3,}/", "\n\n", $ans_text);
    $ans_text = preg_replace("/\n\n(-|\*|\d+\.)/", "\n$1", $ans_text);

    $response = [
        'answer' => $ans_text,
        'sql' => $debug_sql,
        'chart_config' => $chart_config, 
        'cost' => number_format(($total_tokens / 1000000) * 0.10 * 34, 4),
        'tokens' => $total_tokens,
        'mode' => 'pro'
    ];

    saveAiChatLog($_SESSION['admin_id'], $user_question, $ans_text, $debug_sql, $chart_config, $total_tokens, ($total_tokens / 1000000) * 0.10 * 34, 'pro');

} catch (Exception $e) {
    $response = ['answer' => "⚠️ ระบบขัดข้อง: " . $e->getMessage(), 'mode' => 'error'];
    if (isset($_SESSION['admin_id'])) saveAiChatLog($_SESSION['admin_id'], $user_question ?? 'Unknown', $response['answer'], null, null, 0, 0, 'error');
}

ob_clean(); 
echo json_encode($response);
exit;
?>