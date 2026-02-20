<?php
// File: admin/modules/ai/api-pro.php
// VERSION: Level 8.5 - GP Parts Enterprise (Full Schema + Analytics + JSON Logic)

ob_start();

error_reporting(E_ALL);
ini_set('display_errors', 0);
ini_set('log_errors', 1);

session_start();

// เรียกใช้ไฟล์ Config และ Functions ของ Admin ตามที่คุณระบุ
require_once '../../../config/database.php';
require_once '../../includes/functions.php'; 

// --- [SECURITY] เชื่อมต่อ DB แบบ Read-only สำหรับ AI ---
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

    // กำหนดค่า SMTP จาก Database Setting
    if (!defined('SMTP_HOST')) define('SMTP_HOST', get_setting('smtp_host'));
    if (!defined('SMTP_PORT')) define('SMTP_PORT', get_setting('smtp_port'));
    if (!defined('SMTP_USER')) define('SMTP_USER', get_setting('smtp_user'));
    if (!defined('SMTP_PASS')) define('SMTP_PASS', get_setting('smtp_pass'));
    if (!defined('SMTP_FROM')) define('SMTP_FROM', get_setting('smtp_from'));

    $api_key = trim(get_setting('gemini_api_key'));
    $input = json_decode(file_get_contents('php://input'), true);
    $user_question = $input['question'] ?? '';
    $history = $input['history'] ?? [];

    $model = "gemini-2.0-flash"; 

    // --- [SCHEMA: GP PARTS / RIDEDEAL] ---
    $db_schema = "
    Database: MariaDB (GP Parts / RideDeal)
    
    [User Data]
    - users (
        id, name, email, role ENUM('buyer','seller'), 
        shop_name, phone, 
        is_verified (1=KYC Passed, 0=Pending), 
        commission_rate (Default 10.00),
        rating_score, review_count, 
        created_at
    )
    - seller_verifications (id, user_id, status ENUM('pending','approved','rejected'))
    - admins (id, username, name, email)

    [Product Listings (อะไหล่/รถ)]
    - products (
        id, seller_id, category_id, brand_id,
        name COMMENT 'ชื่อสินค้า เช่น โช้ค Ohlins, ปั๊ม Brembo', 
        price, original_price,
        condition_type ENUM('new','used'),
        condition_percent (สภาพสินค้า 0-100%),
        compatible_models JSON COMMENT 'เก็บรุ่นรถเป็น Array เช่น [\"XMAX 300\", \"Forza 350\"]',
        status ENUM('active','sold','hidden'),
        is_verified (1=GP Verified),
        view_count, created_at
    )
    - brands (id, name, image_url)
    - categories (id, name_th, name_en, slug)

    [Orders & Transactions]
    - orders (
        id, user_id COMMENT 'คนซื้อ', 
        order_number COMMENT 'INV-YYYYMMDD-XXX',
        total_amount, 
        status ENUM('pending_payment','pending_slip_check','paid','shipping','completed','cancelled'),
        payment_method ENUM('transfer','credit'),
        shipping_provider, tracking_number,
        slip_image, created_at
    )
    - order_items (
        id, order_id, product_id, seller_id,
        price COMMENT 'ราคาต่อชิ้น', 
        commission_fee COMMENT 'รายได้ของระบบ', 
        seller_earning COMMENT 'รายได้ร้านค้า',
        payout_status ENUM('pending','paid') COMMENT 'จ่ายเงินร้านค้าหรือยัง'
    )

    [Analytics - พฤติกรรมลูกค้า]
    - search_logs (
        id, query, result_count, user_id, created_at
    ) COMMENT 'สำคัญ: ถ้า result_count=0 คือ Demand ที่ไม่มี Supply (ควรหาของมาเติม)'
    - search_clicks (
        id, search_log_id, product_id, query, position
    )
    - product_clicks (
        id, product_id, source_page, created_at
    )

    Relationships:
    - products.seller_id = users.id
    - orders.user_id = users.id
    - order_items.order_id = orders.id
    - order_items.product_id = products.id
    - order_items.seller_id = users.id

    Common Queries:
    - ยอดขายรวมของระบบ: SUM(commission_fee) FROM order_items JOIN orders ON ... WHERE status = 'completed'
    - สินค้าขายดี: COUNT(*) จาก order_items GROUP BY product_id
    - สิ่งที่ลูกค้าหาแต่ไม่มีของ: SELECT query, COUNT(*) as freq FROM search_logs WHERE result_count = 0 GROUP BY query ORDER BY freq DESC
    ";

    // --- [SYSTEM PROMPT] ---
    $system_prompt = "
    Role: GP Parts Pro AI (Super Agent)
    Goal: วิเคราะห์ยอดขายอะไหล่, พฤติกรรมลูกค้า (Search/Click), และช่วยงาน Admin

    **CRITICAL 1: Smart Search Strategy (สำคัญมาก)**
    1. **การค้นหารุ่นรถ (Compatible Models)**: 
       - ข้อมูลอยู่ใน column `products.compatible_models` (JSON)
       - ห้ามใช้ `=` หรือ `IN`
       - **ต้องใช้** `products.compatible_models LIKE '%Keyword%'`
       - ตัวอย่าง: หาสินค้าใส่ XMAX -> `WHERE products.compatible_models LIKE '%XMAX%'`
    2. **การค้นหา Keyword**:
       - ใช้ `LIKE '%...%'` เสมอ สำหรับ `products.name`, `users.name`, `search_logs.query`

    **CRITICAL 2: Analytics & Insights**
    1. **Demand vs Supply**:
       - ถ้าถามว่า 'ลูกค้าหาอะไรเยอะสุด', 'ของขาดตลาด' -> Query ตาราง `search_logs` ที่ `result_count = 0`
    2. **Sales Performance**:
       - ยอดขายรวม (GMV) = `orders.total_amount`
       - รายได้ของระบบ (Revenue) = `order_items.commission_fee`
       - รายได้ร้านค้า = `order_items.seller_earning`
       - Status ที่ถือว่าขายสำเร็จ: `completed`, `shipping`, `paid`, `qc_passed`

    **CRITICAL 3: Email Action Format**
    เมื่อต้องส่งอีเมล (เช่น ทวงค่าส่ง, แจ้งยอดขาย) ให้ตอบเป็น block ```json_action ... ```:
    ```json_action
    {
        \"action\": \"send_email\",
        \"to\": \"email@domain.com\",
        \"subject\": \"หัวข้อ\",
        \"body\": \"เนื้อหา\",
        \"sql\": \"SELECT ... (ถ้าจะแนบไฟล์ CSV)\"
    }
    ```

    **General Rules**:
    - ตอบ SQL ภายใน ```sql ... ```
    - ห้ามปฏิเสธก่อนลองเขียน SQL
    - วันที่ปัจจุบัน: " . date("Y-m-d") . "

    Schema Reference:
    $db_schema
    ";

    $contents = [
        ["role" => "user", "parts" => [["text" => $system_prompt]]],
        ["role" => "model", "parts" => [["text" => "รับทราบครับ ผมเข้าใจโครงสร้าง GP Parts ดีครับ จะเน้นเรื่อง: 1. JSON Compatible Models 2. Analytics จาก Search Logs 3. แยกแยะ GMV กับ Revenue ให้ถูกต้องครับ"]]]
    ];

    // === [FEATURE B] Few-shot Learning ===
    $context_for_step2 = ''; 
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
            if ($retry > 0) {
                $delay = pow(2, $retry); 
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
            
            if ($lastHttpCode !== 429 && $lastHttpCode !== 503) {
                break;
            }
        }
        
        $decoded = json_decode($lastResponse, true);
        
        if ($lastHttpCode !== 200 || !isset($decoded['candidates'][0]['content']['parts'][0]['text'])) {
            error_log("Gemini API | HTTP: {$lastHttpCode} | Response: " . substr($lastResponse, 0, 1000));
        }
        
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
            return null;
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

    function autoGenerateChart($db_res, $chart_type, $question) {
        if (empty($db_res)) return null;
        
        $q_check = mb_strtolower($question);
        if (preg_match('/(ตรวจสอบ|ค้นหา|ดูข้อมูล|หาข้อมูล|ข้อมูลของ|ใครคือ|ชื่อ\s)/iu', $q_check) && count($db_res) <= 5) {
            return null;
        }
        
        $columns = array_keys($db_res[0]);
        $label_col = null;
        $value_col = null;

        $exclude_value_cols = '/^(id|.*_id|phone|tel|mobile|email|zipcode|postal|created_at|updated_at|deleted_at|ip_address|loan_term|interest_rate|down_payment)$/i';
        $prefer_value_cols = '/^(total_amount|amount|price|salary|revenue|income|count|quantity|commission_fee|result_count)$/i';

        foreach ($columns as $col) {
            $sample = $db_res[0][$col];
            if ($value_col === null && is_numeric($sample) && preg_match($prefer_value_cols, $col)) {
                $value_col = $col;
            }
        }

        foreach ($columns as $col) {
            $sample = $db_res[0][$col];
            if ($value_col === null && is_numeric($sample) && !preg_match($exclude_value_cols, $col)) {
                $value_col = $col;
            } elseif ($label_col === null && !is_numeric($sample) && !preg_match('/^(email|phone|tel|ip_address|created_at|updated_at)$/i', $col)) {
                $label_col = $col;
            }
        }

        if ($label_col === null) $label_col = $columns[0];
        if ($value_col === null && count($columns) > 1) $value_col = $columns[1];
        if ($value_col === null) return null;

        $labels = [];
        $values = [];
        $colors = ['#e60000','#2b323b','#95a5a6','#bdc3c7','#ecf0f1','#e74c3c','#c0392b','#34495e','#7f8c8d','#2c3e50']; // GP Colors
        
        foreach (array_slice($db_res, 0, 20) as $row) {
            $labels[] = (string)($row[$label_col] ?? '-');
            $values[] = floatval($row[$value_col] ?? 0);
        }

        $title = mb_substr(preg_replace('/สร้าง|กราฟ|chart|pie|bar|line/iu', '', $question), 0, 50);
        $title = trim($title) ?: 'ผลลัพธ์การวิเคราะห์';

        $bg_colors = array_slice($colors, 0, count($labels));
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
                        'borderColor' => '#e60000',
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
    
    // === [FEATURE A] Smart Cache ===
    $cached_result = null;
    $cache_ttl_hours = 6; 
    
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
        error_log("Cache lookup error: " . $e->getMessage());
    }

    if ($cached_result && !empty($cached_result['sql_query'])) {
        try {
            $cached_sql = $cached_result['sql_query'];
            $stmt = $pdo_read->query($cached_sql);
            $db_res = $stmt->fetchAll(PDO::FETCH_ASSOC);
            array_walk_recursive($db_res, function(&$item) { if (is_null($item)) $item = "-"; });
            
            $db_json = json_encode(array_slice($db_res, 0, 50), JSON_UNESCAPED_UNICODE);
            
            $q_lower = mb_strtolower($user_question);
            $is_lookup_query = (preg_match('/(ตรวจสอบ|ค้นหา|ดูข้อมูล|หาข้อมูล|ข้อมูลของ|ใครคือ|ชื่อ\s)/iu', $q_lower) && count($db_res) <= 5);
            $wants_chart = (bool)preg_match('/(กราฟ|chart|แผนภูมิ|pie|bar|line|เปรียบเทียบ|วิเคราะห์|สรุป.*พร้อมกราฟ)/iu', $q_lower);
            
            $suggested_chart_type = 'bar';
            if (preg_match('/(pie|วงกลม|สัดส่วน|doughnut|โดนัท)/i', $q_lower)) $suggested_chart_type = 'pie';
            elseif (preg_match('/(line|แนวโน้ม|เส้น|trend)/i', $q_lower)) $suggested_chart_type = 'line';
            
            $cache_prompt = "DB Result (" . count($db_res) . " rows): {$db_json}\n\n";
            $cache_prompt .= "คำถามเดิม: {$user_question}\n\n";
            $cache_prompt .= "สรุปผลข้อมูลเป็นภาษาไทยสั้นๆ กระชับ อ่านง่าย\n";
            if (!$is_lookup_query || $wants_chart) {
                $cache_prompt .= "แล้วสร้าง ```json_chart ... ``` (Chart.js config) ด้วย ใช้ type \"{$suggested_chart_type}\"\n";
                $cache_prompt .= "ห้ามใช้ phone, email, id เป็นค่าในกราฟ json ต้องถูกต้อง 100%\n";
            }
            $cache_prompt .= "\nแนะนำคำถามต่อเนื่อง 2-3 ข้อ ใส่ใน ```json_suggestions [\"...\",\"...\"] ```\n";
            if (!empty($context_for_step2)) {
                $cache_prompt .= $context_for_step2;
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
                
                goto post_processing;
            }
        } catch (Exception $e) {
            error_log("Cache SQL re-run error: " . $e->getMessage());
        }
    }
    
    // STEP 1: Initial Prompt
    $step1 = callGemini($contents, $api_key, $model);
    if (isset($step1['error'])) throw new Exception("AI Error: " . $step1['error']['message']);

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
                $subject = trim($actionData['subject'] ?? 'แจ้งเตือนจาก GP Parts');
                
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

                $q_lower = mb_strtolower($user_question);
                $suggested_chart_type = 'bar'; 
                if (strpos($q_lower, 'pie') !== false || strpos($q_lower, 'วงกลม') !== false || strpos($q_lower, 'สัดส่วน') !== false || strpos($q_lower, 'doughnut') !== false || strpos($q_lower, 'โดนัท') !== false) {
                    $suggested_chart_type = 'pie';
                } elseif (strpos($q_lower, 'line') !== false || strpos($q_lower, 'แนวโน้ม') !== false || strpos($q_lower, 'เส้น') !== false || strpos($q_lower, 'trend') !== false) {
                    $suggested_chart_type = 'line';
                }

                $is_lookup_query = (preg_match('/(ตรวจสอบ|ค้นหา|ดูข้อมูล|หาข้อมูล|ข้อมูลของ|ใครคือ|ชื่อ\s)/iu', $q_lower) && count($db_res) <= 5);
                $wants_chart = (bool)preg_match('/(กราฟ|chart|แผนภูมิ|pie|bar|line|เปรียบเทียบ|วิเคราะห์|สรุป.*พร้อมกราฟ)/iu', $q_lower);

                $db_json = json_encode(array_slice($db_res, 0, 50), JSON_UNESCAPED_UNICODE);

                $prompt_step2 = "DB Result (" . count($db_res) . " rows): {$db_json}\n\n";
                $prompt_step2 .= "คำถามเดิม: {$user_question}\n\n";
                $prompt_step2 .= "คำสั่ง: ตอบเป็นภาษาไทย\n";
                $prompt_step2 .= "1. สรุปผลข้อมูลสั้นๆ กระชับ อ่านง่าย\n";
                $prompt_step2 .= "   - ห้ามแสดง raw dump ทุก field\n";
                
                if ($is_lookup_query && !$wants_chart) {
                    $prompt_step2 .= "2. คำถามนี้เป็นการค้นหาข้อมูล ไม่จำเป็นต้องสร้างกราฟ\n";
                } else {
                    $prompt_step2 .= "2. สร้างกราฟ Chart.js โดย **ต้อง** ใส่ ```json_chart ... ``` block เสมอ\n";
                }

                $prompt_step2 .= "\n3. แนะนำคำถามที่น่าสนใจต่อเนื่อง 2-3 ข้อ ใส่ใน block ```json_suggestions ... ```\n";
                
                if (!empty($context_for_step2)) {
                    $prompt_step2 .= $context_for_step2;
                }
                
                $prompt_step2 .= "\nกฎ json_chart:\n";
                $prompt_step2 .= "- ใช้ค่าจริงจาก DB Result เท่านั้น ห้ามสมมติ\n";
                $prompt_step2 .= "- json ต้องถูกต้อง 100%\n";
                $prompt_step2 .= "- แนะนำใช้ type: \"{$suggested_chart_type}\"\n";

                $contents[] = ["role" => "user", "parts" => [["text" => $prompt_step2]]];
                $step2 = callGemini($contents, $api_key, $model);
                
                if (isset($step2['candidates'][0]['content']['parts'][0]['text'])) {
                    $ans_text = $step2['candidates'][0]['content']['parts'][0]['text'];
                    $total_tokens += ($step2['usageMetadata']['promptTokenCount'] ?? 0) + ($step2['usageMetadata']['candidatesTokenCount'] ?? 0);
                } else {
                    // Fallback Logic
                    $block_reason = $step2['candidates'][0]['finishReason'] ?? 'unknown';
                    error_log("AI Step2 Failed | Reason: {$block_reason}");
                    
                    // Simple Summary
                    $fallback_text = "📊 พบข้อมูล " . count($db_res) . " รายการ:\n";
                    foreach(array_slice($db_res, 0, 5) as $r) {
                        $fallback_text .= "- " . implode(", ", array_values(array_slice($r, 0, 3))) . "\n";
                    }
                    $ans_text = $fallback_text;
                    
                    if (count($db_res) > 0 && !$is_lookup_query) {
                        $chart_config = autoGenerateChart($db_res, $suggested_chart_type, $user_question);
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
    $parseChartJson = function($raw_json) {
        $raw_json = trim($raw_json);
        $raw_json = preg_replace('/,\s*([\]}])/', '$1', $raw_json);
        $raw_json = preg_replace('/\/\/.*$/m', '', $raw_json);
        $raw_json = preg_replace('/\/\*.*?\*\//s', '', $raw_json);
        
        $parsed = json_decode($raw_json, true);
        
        if (json_last_error() !== JSON_ERROR_NONE) {
            error_log("Chart JSON Error: " . json_last_error_msg());
            return null;
        }
        return $parsed;
    };

    if (preg_match('/```json_chart\s*(.*?)\s*```/is', $ans_text, $chart_matches)) {
        $chart_config = $parseChartJson($chart_matches[1]);
        $ans_text = preg_replace('/```json_chart\s*(.*?)\s*```/is', '', $ans_text);
    }
    
    $ans_text = preg_replace('/```json_action\s*(.*?)\s*```/is', '', $ans_text);
    $ans_text = preg_replace('/```sql\s*(.*?)\s*```/is', '', $ans_text);
    
    $suggestions = [];
    if (preg_match('/```json_suggestions\s*(.*?)\s*```/is', $ans_text, $sugg_matches)) {
        $parsed_sugg = json_decode(trim($sugg_matches[1]), true);
        if (is_array($parsed_sugg) && !empty($parsed_sugg)) {
            $suggestions = array_slice($parsed_sugg, 0, 3); 
        }
        $ans_text = preg_replace('/```json_suggestions\s*(.*?)\s*```/is', '', $ans_text);
    }
    
    $ans_text = trim($ans_text);
    $ans_text = preg_replace("/\n{3,}/", "\n\n", $ans_text);
    $ans_text = preg_replace("/\n\n(-|\*|\d+\.)/", "\n$1", $ans_text);

    $response = [
        'answer' => $ans_text,
        'sql' => $debug_sql,
        'chart_config' => $chart_config, 
        'suggestions' => $suggestions,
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