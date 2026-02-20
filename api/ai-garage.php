<?php
// api/ai-garage.php
// ✅ V2: CSRF, Anti-Bot, Rate Limit, Dynamic Keywords, Conversation Context, systemInstruction, Token Saving

ob_start();
error_reporting(E_ALL);
ini_set('display_errors', 0);
ini_set('log_errors', 1);

session_start();
require_once '../config/database.php';
require_once '../includes/functions.php';

header('Content-Type: application/json; charset=utf-8');

try {
    if ($_SERVER['REQUEST_METHOD'] !== 'POST') throw new Exception('Invalid method');

    // =============================================
    // ✅ Security 1: CSRF Token
    // =============================================
    $csrf_token = $_POST['csrf_token'] ?? '';
    if (empty($csrf_token) || !hash_equals($_SESSION['csrf_token'] ?? '', $csrf_token)) {
        throw new Exception('Session หมดอายุ กรุณารีเฟรชหน้าเว็บแล้วลองใหม่ครับ');
    }

    // =============================================
    // ✅ Security 2: Honeypot (ดักบอท)
    // =============================================
    if (!empty(trim($_POST['website_url'] ?? ''))) {
        // บอทกรอก hidden field → แกล้งตอบปกติ ไม่เรียก API
        sleep(1);
        ob_clean();
        echo json_encode([
            'error' => false, 
            'answer' => 'ขอบคุณครับ ยินดีให้คำปรึกษาเสมอ! 😊', 
            'products' => [], 'search_kw' => '', 'remaining_quota' => 5
        ], JSON_UNESCAPED_UNICODE);
        exit;
    }

    // =============================================
    // ✅ Security 3: Rate Limit (20 req/min per IP)
    // =============================================
    $client_ip = $_SERVER['REMOTE_ADDR'];
    $rate_key = 'ai_rate_' . md5($client_ip);
    if (!isset($_SESSION[$rate_key])) {
        $_SESSION[$rate_key] = ['count' => 0, 'start' => time()];
    }
    $rate = &$_SESSION[$rate_key];
    if (time() - $rate['start'] > 60) {
        $rate = ['count' => 0, 'start' => time()];
    }
    $rate['count']++;
    if ($rate['count'] > 20) {
        throw new Exception('คุณส่งข้อความเร็วเกินไปครับ รอสักครู่แล้วลองใหม่นะครับ ⏳');
    }

    // =============================================
    // ✅ Validate User & Input
    // =============================================
    $user_id = $_SESSION['user_id'] ?? 0;
    if (!$user_id) throw new Exception('กรุณาล็อกอินก่อนใช้งานครับ');

    $question = strip_tags(trim($_POST['query'] ?? ''));
    $model    = strip_tags(trim($_POST['vehicle_model'] ?? ''));
    $brand    = strip_tags(trim($_POST['vehicle_brand'] ?? ''));

    if (empty($question)) throw new Exception('กรุณาพิมพ์คำถามด้วยครับ');
    if (mb_strlen($question) > 500) $question = mb_substr($question, 0, 500);

    // =============================================
    // ✅ Chat History (จาก frontend, จำกัด 3 คู่สนทนาล่าสุด)
    // =============================================
    $raw_history = json_decode($_POST['chat_history'] ?? '[]', true);
    $chat_history = [];
    if (is_array($raw_history)) {
        $sliced = array_slice($raw_history, -6); // 3 คู่สนทนาล่าสุด
        foreach ($sliced as $msg) {
            if (isset($msg['role'], $msg['text']) && in_array($msg['role'], ['user', 'model'])) {
                $chat_history[] = [
                    'role' => $msg['role'],
                    'text' => mb_substr(strip_tags($msg['text']), 0, 300)
                ];
            }
        }
    }

    // =============================================
    // เช็คโควต้า 5 ครั้ง/วัน
    // =============================================
    $stmt = $pdo->prepare("SELECT COUNT(*) FROM ai_frontend_logs WHERE user_id = ? AND DATE(created_at) = CURDATE() AND source = 'garage'");
    $stmt->execute([$user_id]);
    if ($stmt->fetchColumn() >= 5) {
        throw new Exception('โควต้าช่างประจำรถ AI ประจำวันของคุณครบแล้วครับ พรุ่งนี้มาคุยกันใหม่นะ! 😊');
    }

    $api_key = get_setting('gemini_api_key');
    if (empty($api_key)) throw new Exception('ยังไม่ได้ตั้งค่า Gemini API Key');

    // =============================================
    // ✅ Dynamic Keywords จาก DB Categories + Synonyms
    // =============================================
    $found_products = [];
    $product_context = "";

    // ดึง keyword จาก categories ใน DB
    $catStmt = $pdo->query("SELECT name_th FROM categories WHERE parent_id IS NULL ORDER BY id ASC");
    $db_cats = $catStmt->fetchAll(PDO::FETCH_COLUMN);

    $keyword_list = [];
    foreach ($db_cats as $cat_name) {
        $parts = preg_split('/[\/]+/', $cat_name);
        foreach ($parts as $p) {
            $p = trim($p);
            if (mb_strlen($p) >= 2) $keyword_list[] = $p;
        }
    }

    // Synonyms ที่ user มักพิมพ์
    $synonyms = [
        'แม็ก' => 'ล้อ', 'ล้อแม็ก' => 'ล้อ', 'วงล้อ' => 'ล้อ',
        'โช้ค' => 'โช้ค', 'โช๊ค' => 'โช้ค', 'โช๊คอัพ' => 'โช้ค', 'ซัส' => 'โช้ค', 'สปริง' => 'โช้ค',
        'เบรค' => 'เบรก', 'ดิสเบรก' => 'เบรก', 'ผ้าเบรก' => 'เบรก', 'ผ้าเบรค' => 'เบรก',
        'จานเบรก' => 'เบรก', 'คาลิเปอร์' => 'เบรก', 'ปั๊มเบรก' => 'ปั๊ม', 'ปั๊ม' => 'ปั๊ม',
        'ท่อ' => 'ท่อ', 'ท่อไอเสีย' => 'ท่อ', 'ท่อแต่ง' => 'ท่อ', 'ปลายท่อ' => 'ท่อ',
        'ยาง' => 'ยาง', 'ยางนอก' => 'ยาง', 'ยางใน' => 'ยาง',
        'โซ่' => 'โซ่', 'สเตอร์' => 'สเตอร์', 'ชุดโซ่' => 'โซ่',
        'แฟริ่ง' => 'แฟริ่ง', 'ชุดสี' => 'แฟริ่ง', 'ชิว' => 'ชิว', 'บังลม' => 'ชิว',
        'กระจก' => 'กระจก', 'ไฟ' => 'ไฟ', 'ไฟหน้า' => 'ไฟ', 'ไฟท้าย' => 'ไฟ', 'ไฟเลี้ยว' => 'ไฟ',
        'แบต' => 'แบต', 'แบตเตอรี่' => 'แบต',
        'หมวก' => 'หมวก', 'หมวกกันน็อค' => 'หมวก',
        'แฮนด์' => 'แฮนด์', 'กันล้ม' => 'กันล้ม', 'น้ำมันเครื่อง' => 'น้ำมัน',
        'CDI' => 'CDI', 'สายเร่ง' => 'สายเร่ง', 'ผ้าครัทช์' => 'ครัทช์',
    ];

    $search_kw = '';

    // 1) เช็ค synonyms ก่อน (specific กว่า)
    foreach ($synonyms as $syn => $mapped) {
        if (mb_stripos($question, $syn) !== false) {
            $search_kw = $mapped;
            break;
        }
    }
    // 2) fallback ไป keyword จาก categories
    if (empty($search_kw)) {
        foreach ($keyword_list as $kw) {
            if (mb_stripos($question, $kw) !== false) {
                $search_kw = $kw;
                break;
            }
        }
    }

    // =============================================
    // ค้นหาสินค้า (logic เดิม + escape LIKE chars)
    // =============================================
    if ($search_kw) {
        $model_escaped = str_replace(['%', '_'], ['\\%', '\\_'], $model);
        $kw_escaped    = str_replace(['%', '_'], ['\\%', '\\_'], $search_kw);

        $model_term = '%"' . $model_escaped . '"%';
        $kw_term    = '%' . $kw_escaped . '%';

        $stmtProd = $pdo->prepare("
            SELECT p.id, p.name, p.price, p.condition_type, p.images, b.name as brand_name
            FROM products p
            LEFT JOIN brands b ON p.brand_id = b.id
            WHERE p.status = 'active' 
            AND (p.compatible_models LIKE ? OR p.compatible_models LIKE '%\"Universal\"%')
            AND p.name LIKE ?
            ORDER BY p.is_recommended DESC, p.created_at DESC
            LIMIT 10
        ");
        $stmtProd->execute([$model_term, $kw_term]);
        $found_products = $stmtProd->fetchAll(PDO::FETCH_ASSOC);

        // ✅ ประหยัด token: ส่งข้อมูลสินค้ากระชับ
        if (count($found_products) > 0) {
            $product_context = "\n[สินค้าที่พบสำหรับ {$model}]:";
            foreach ($found_products as $p) {
                $product_context .= "\n- " . $p['name'] . " (" . number_format($p['price']) . "฿)";
            }
            $product_context .= "\nบอกลูกค้าว่าค้นหา {$search_kw} สำหรับ {$model} มาให้แล้ว ดูการ์ดด้านล่างได้เลย";
        } else {
            $product_context = "\n[ไม่พบสินค้า '{$search_kw}' สำหรับ {$model}] แจ้งลูกค้าสุภาพว่ายังไม่มี แนะนำถามอะไหล่อื่น";
        }
    }

    // =============================================
    // ✅ Gemini API + systemInstruction + Multi-turn
    // =============================================
    $system_prompt = "คุณชื่อ 'ช่าง GP' ช่างมอเตอร์ไซค์จาก GP.Parts\n"
        . "ลูกค้าขับ: {$brand} {$model}\n"
        . "กฎ: ตอบสั้น 3-4 ประโยค เป็นกันเอง เน้นรถรุ่นนี้ ถ้าไม่แน่ใจบอกตรงๆ\n"
        . "ห้ามแต่งราคา/สต็อกเอง อ้างอิงจากข้อมูลสินค้าที่ระบบค้นพบเท่านั้น"
        . $product_context;

    // สร้าง multi-turn contents
    $contents = [];
    foreach ($chat_history as $msg) {
        $contents[] = [
            "role" => $msg['role'],
            "parts" => [["text" => $msg['text']]]
        ];
    }
    $contents[] = [
        "role" => "user",
        "parts" => [["text" => $question]]
    ];

    $url = "https://generativelanguage.googleapis.com/v1beta/models/gemini-2.0-flash:generateContent?key=" . $api_key;
    $data = [
        "systemInstruction" => [
            "parts" => [["text" => $system_prompt]]
        ],
        "contents" => $contents,
        "generationConfig" => [
            "temperature" => 0.7,
            "maxOutputTokens" => 400
        ]
    ];
    
    $ch = curl_init($url);
    curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
    curl_setopt($ch, CURLOPT_POST, true);
    curl_setopt($ch, CURLOPT_POSTFIELDS, json_encode($data, JSON_UNESCAPED_UNICODE));
    curl_setopt($ch, CURLOPT_HTTPHEADER, ['Content-Type: application/json']);
    curl_setopt($ch, CURLOPT_TIMEOUT, 30);
    curl_setopt($ch, CURLOPT_SSL_VERIFYPEER, false);
    curl_setopt($ch, CURLOPT_SSL_VERIFYHOST, 0);
    
    $response = curl_exec($ch);
    $http_code = curl_getinfo($ch, CURLINFO_HTTP_CODE);
    $curl_error = curl_error($ch);
    curl_close($ch);

    if ($curl_error) throw new Exception("cURL Error: " . $curl_error);
    
    if ($http_code !== 200) {
        $err_data = json_decode($response, true);
        $api_msg = $err_data['error']['message'] ?? "Status Code $http_code";
        if ($http_code == 429 || stripos($api_msg, 'Resource exhausted') !== false) {
            throw new Exception("ตอนนี้ช่าง AI มีลูกค้าปรึกษาเยอะมากครับ 😅 รบกวนรอสัก 2-3 นาที แล้วลองพิมพ์ถามใหม่อีกครั้งนะครับ ⏳");
        }
        throw new Exception("Google API Error: " . $api_msg);
    }

    $result = json_decode($response, true);
    $answer = $result['candidates'][0]['content']['parts'][0]['text'] ?? null;
    if (!$answer) throw new Exception('AI ไม่ส่งคำตอบกลับมา');
    $answer = trim($answer);

    // ✅ บันทึก log (เฉพาะสำเร็จเท่านั้น - โควต้าหักตรงนี้)
    $log = $pdo->prepare("INSERT INTO ai_frontend_logs (user_id, session_id, ip_address, question, answer, source, created_at) VALUES (?, ?, ?, ?, ?, 'garage', NOW())");
    $log->execute([$user_id, session_id(), $_SERVER['REMOTE_ADDR'], $question, $answer]);

    // เช็คโควต้าที่เหลือ
    $stmtQuota = $pdo->prepare("SELECT COUNT(*) FROM ai_frontend_logs WHERE user_id = ? AND DATE(created_at) = CURDATE() AND source = 'garage'");
    $stmtQuota->execute([$user_id]);
    $ai_used_today = $stmtQuota->fetchColumn();
    $ai_remaining = max(0, 5 - $ai_used_today);

    foreach ($found_products as &$fp) {
        $images = json_decode($fp['images'], true) ?: [];
        $fp['image_url'] = !empty($images) ? $images[0] : 'assets/images/no-image.png';
        $fp['price_formatted'] = number_format($fp['price']);
        $fp['brand_name'] = $fp['brand_name'] ?: 'General';
    }

    ob_clean();
    echo json_encode([
        'error' => false, 
        'answer' => $answer, 
        'products' => $found_products,
        'search_kw' => $search_kw,
        'remaining_quota' => $ai_remaining
    ], JSON_UNESCAPED_UNICODE);

} catch (Exception $e) {
    ob_clean();
    echo json_encode(['error' => true, 'answer' => $e->getMessage()], JSON_UNESCAPED_UNICODE);
}
exit;