<?php
/**
 * GP.Parts AI Assistant Pro 2.0
 * Smart, Safe, and Stunning AI Helper for Users
 * * Features:
 * - Rate Limiting (IP + Session based)
 * - Semantic Cache
 * - Smart Product Recommendations
 * - Quick Actions Detection
 * - Suggested Follow-up Questions
 * - Safe SQL Injection Prevention
 * - [NEW] Order & Tracking Status with Ownership Verification
 */

ob_start();
error_reporting(E_ALL);
ini_set('display_errors', 0);
ini_set('log_errors', 1);

session_start();

// Path Structure:
require_once '../config/database.php';
require_once '../includes/functions.php';

header('Content-Type: application/json; charset=utf-8');

try {
    // =====================================
    // 1. SECURITY: Request Validation
    // =====================================
    if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
        throw new Exception('Invalid request method');
    }

    $question = trim($_POST['query'] ?? '');
    
    if (empty($question)) {
        throw new Exception('กรุณาพิมพ์คำถามด้วยครับ');
    }

    if (mb_strlen($question) > 500) {
        throw new Exception('คำถามยาวเกินไป กรุณาสั้นกว่า 500 ตัวอักษร');
    }

    $ip_address = $_SERVER['REMOTE_ADDR'] ?? 'unknown';
    $session_id = session_id();
    $user_id = $_SESSION['user_id'] ?? 0;

    // =====================================
    // 2. RATE LIMITING (Multi-Layer)
    // =====================================
    $stmt = $pdo->prepare("SELECT COUNT(*) FROM ai_frontend_logs WHERE ip_address = ? AND created_at > DATE_SUB(NOW(), INTERVAL 1 HOUR)");
    $stmt->execute([$ip_address]);
    if ($stmt->fetchColumn() > 20) {
        throw new Exception('⏰ คุณใช้งานเกินจำกัด กรุณารอ 1 ชั่วโมง หรือลองล็อกอินเพื่อใช้งานต่อ');
    }

    $stmt = $pdo->prepare("SELECT COUNT(*) FROM ai_frontend_logs WHERE session_id = ? AND created_at > DATE_SUB(NOW(), INTERVAL 5 MINUTE)");
    $stmt->execute([$session_id]);
    if ($stmt->fetchColumn() > 10) {
        throw new Exception('⏰ โปรดใช้งานช้าลงหน่อยครับ ระบบจะพร้อมให้บริการอีกครั้งในอีก 5 นาที');
    }

    if (isset($_SESSION['last_question']) && $_SESSION['last_question'] === $question) {
        if (isset($_SESSION['last_question_time']) && (time() - $_SESSION['last_question_time']) < 10) {
            throw new Exception('คุณเพิ่งถามคำถามนี้ไปแล้วครับ ลองถามอย่างอื่นดูไหม? 😊');
        }
    }

    // =====================================
    // 3. SEMANTIC CACHE
    // =====================================
    $stmt = $pdo->prepare("
        SELECT answer, suggestions, quick_actions 
        FROM ai_frontend_logs 
        WHERE question = ? 
        AND created_at > DATE_SUB(NOW(), INTERVAL 24 HOUR)
        AND answer IS NOT NULL
        AND answer NOT LIKE '%error%'
        ORDER BY created_at DESC 
        LIMIT 1
    ");
    $stmt->execute([$question]);
    $cached = $stmt->fetch(PDO::FETCH_ASSOC);
    
    if ($cached) {
        ob_clean();
        echo json_encode([
            'answer' => $cached['answer'],
            'suggestions' => json_decode($cached['suggestions'], true) ?? [],
            'quick_actions' => json_decode($cached['quick_actions'], true) ?? [],
            'cached' => true
        ]);
        exit;
    }

    // =====================================
    // 4. BUILD SMART CONTEXT & ORDER TRACKING
    // =====================================
    $api_key = get_setting('gemini_api_key');
    if (empty($api_key)) {
        throw new Exception('ระบบ AI ยังไม่ได้ตั้งค่า กรุณาติดต่อผู้ดูแลระบบ');
    }

    // -- 4.1 Products & Categories --
    try {
        $popular_products = $pdo->query("SELECT p.name, p.price, b.name as brand, p.condition_type FROM products p LEFT JOIN brands b ON p.brand_id = b.id WHERE p.status = 'active' AND p.is_verified = 1 ORDER BY p.is_verified DESC, p.created_at DESC LIMIT 8")->fetchAll(PDO::FETCH_ASSOC);
        $categories = $pdo->query("SELECT name_th, slug FROM categories LIMIT 10")->fetchAll(PDO::FETCH_ASSOC);
        $brands = $pdo->query("SELECT name FROM brands ORDER BY name LIMIT 15")->fetchAll(PDO::FETCH_ASSOC);
    } catch (PDOException $e) {
        $popular_products = []; $categories = []; $brands = [];
    }

    $product_context = !empty($popular_products) ? "**สินค้ายอดนิยม:**\n" . implode("\n", array_map(fn($p) => "- " . ($p['brand'] ?: 'Generic') . " {$p['name']} (฿" . number_format($p['price']) . ")", $popular_products)) : "**กำลังเติมสินค้า**";
    $category_list = !empty($categories) ? implode(', ', array_column($categories, 'name_th')) : 'กำลังอัปเดต';
    $brand_list = !empty($brands) ? implode(', ', array_column($brands, 'name')) : 'กำลังอัปเดต';

    // -- 4.2 Order & Tracking Verification --
    $order_context = "";
    $status_map = [
        'pending_payment' => 'รอชำระเงิน',
        'pending_slip_check' => 'รอตรวจสอบสลิป',
        'paid' => 'ชำระเงินแล้ว/รอดำเนินการจัดส่ง',
        'shipping' => 'กำลังจัดส่ง',
        'completed' => 'ส่งมอบสำเร็จ',
        'cancelled' => 'ยกเลิกคำสั่งซื้อ'
    ];

    // กรณีที่ 1: ลูกค้า Login อยู่ ดึงออเดอร์ล่าสุด 3 รายการมาเป็น Context เผื่อสอบถาม
    if ($user_id > 0) {
        try {
            $stmt = $pdo->prepare("SELECT order_number, status, shipping_provider, tracking_number FROM orders WHERE user_id = ? ORDER BY created_at DESC LIMIT 3");
            $stmt->execute([$user_id]);
            $my_orders = $stmt->fetchAll(PDO::FETCH_ASSOC);
            if ($my_orders) {
                $order_context .= "**ข้อมูลออเดอร์ล่าสุดของลูกค้ารายนี้ (ยืนยันตัวตนแล้ว):**\n";
                foreach ($my_orders as $o) {
                    $st_th = $status_map[$o['status']] ?? $o['status'];
                    $track = $o['tracking_number'] ? "เลขพัสดุ: {$o['tracking_number']} ({$o['shipping_provider']})" : "ยังไม่มีเลขพัสดุ";
                    $order_context .= "- {$o['order_number']} (สถานะ: $st_th) $track\n";
                }
            }
        } catch (PDOException $e) {}
    }

    // กรณีที่ 2: ดึงเลขที่ Order จากคำถาม (INV-YYYYMMDD-XXX)
    if (preg_match('/INV-\d{8}-\d{3}/i', $question, $inv_matches)) {
        $inv_num = strtoupper($inv_matches[0]);
        try {
            $stmt = $pdo->prepare("SELECT order_number, status, shipping_name, shipping_phone, shipping_provider, tracking_number, user_id FROM orders WHERE order_number = ?");
            $stmt->execute([$inv_num]);
            $found_order = $stmt->fetch(PDO::FETCH_ASSOC);
            
            if ($found_order) {
                $st_th = $status_map[$found_order['status']] ?? $found_order['status'];
                $track = $found_order['tracking_number'] ? "เลขพัสดุ: {$found_order['tracking_number']} ({$found_order['shipping_provider']})" : "ยังไม่มีเลขพัสดุ";
                
                if ($user_id > 0 && $found_order['user_id'] == $user_id) {
                    // ล็อกอินและเป็นเจ้าของออเดอร์
                    $order_context .= "**พบข้อมูลออเดอร์ที่ค้นหา:** {$found_order['order_number']} สถานะ: $st_th, $track\n";
                } else {
                    // ไม่ได้ล็อกอิน หรือไม่ใช่เจ้าของออเดอร์ -> ต้องเช็คชื่อหรือเบอร์
                    $order_context .= "\n**พบข้อมูลออเดอร์ {$found_order['order_number']} ในระบบฐานข้อมูล**\n";
                    $order_context .= "- ชื่อผู้รับที่ระบบบันทึกไว้: {$found_order['shipping_name']}\n";
                    $order_context .= "- เบอร์โทรที่ระบบบันทึกไว้: {$found_order['shipping_phone']}\n";
                    $order_context .= "- สถานะออเดอร์จริง: $st_th, $track\n";
                    $order_context .= "⚠️ **คำสั่งสำคัญ**: เนื่องจากเป็นข้อมูลส่วนบุคคล คุณต้องเช็คก่อนว่าผู้ใช้ได้พิมพ์ 'ชื่อผู้รับ' หรือ 'เบอร์โทรศัพท์' ที่ตรงกับข้อมูลด้านบนมาในคำถามด้วยหรือไม่! ถ้ามีระบุมาตรงกัน ให้แจ้งสถานะออเดอร์และเลขพัสดุได้เลย แต่ถ้าไม่ตรงหรือผู้ใช้ยังไม่ระบุ ให้คุณปฏิเสธการให้ข้อมูลและตอบกลับว่า 'เพื่อความปลอดภัยของข้อมูล กรุณายืนยันชื่อผู้รับหรือเบอร์โทรศัพท์ที่ใช้สั่งซื้อออเดอร์นี้ด้วยครับ'\n";
                }
            } else {
                $order_context .= "**ระบบไม่พบออเดอร์หมายเลข $inv_num**\n";
            }
        } catch (PDOException $e) {}
    }

    // กรณีที่ 3: ดึงจากเบอร์โทรที่พิมพ์มาในคำถาม (ถ้าไม่มีการพิมพ์เลข INV)
    if (!isset($inv_matches[0]) && preg_match('/0[0-9]{1,2}-?[0-9]{3}-?[0-9]{4}/', $question, $phone_matches)) {
        $phone_num = str_replace('-', '', $phone_matches[0]);
        try {
            $stmt = $pdo->prepare("SELECT order_number, status, shipping_provider, tracking_number FROM orders WHERE REPLACE(shipping_phone, '-', '') = ? ORDER BY created_at DESC LIMIT 3");
            $stmt->execute([$phone_num]);
            $found_orders = $stmt->fetchAll(PDO::FETCH_ASSOC);
            
            if ($found_orders) {
                $order_context .= "**พบออเดอร์ที่สั่งด้วยเบอร์โทร $phone_num ดังนี้:**\n";
                foreach ($found_orders as $o) {
                    $st_th = $status_map[$o['status']] ?? $o['status'];
                    $track = $o['tracking_number'] ? "เลขพัสดุ: {$o['tracking_number']} ({$o['shipping_provider']})" : "ยังไม่มีเลขพัสดุ";
                    $order_context .= "- {$o['order_number']} (สถานะ: $st_th) $track\n";
                }
                $order_context .= "**คำสั่ง**: สามารถแจ้งข้อมูลข้างต้นให้ผู้ใช้ทราบได้เลย เนื่องจากผู้ใช้ค้นหาด้วยเบอร์โทรที่ตรงกับในระบบ\n";
            } else {
                $order_context .= "**ไม่พบประวัติการสั่งซื้อสำหรับเบอร์โทรศัพท์ $phone_num**\n";
            }
        } catch (PDOException $e) {}
    }


    // =====================================
    // 5. DETECT INTENT (Quick Actions)
    // =====================================
    $quick_actions = [];
    $q_lower = mb_strtolower($question);

    if (preg_match('/(ตะกร้า|cart|สั่งซื้อ)/u', $q_lower)) {
        $quick_actions[] = ['type' => 'link', 'label' => '🛒 เปิดตะกร้าสินค้า', 'url' => 'cart.php', 'icon' => 'shopping_cart'];
    }
    if (preg_match('/(ออเดอร์|คำสั่งซื้อ|order|ติดตาม|พัสดุ|สถานะ)/u', $q_lower)) {
        $quick_actions[] = ['type' => 'link', 'label' => '📦 ตรวจสอบออเดอร์', 'url' => 'orders.php', 'icon' => 'local_shipping'];
    }
    if (preg_match('/(ตลาด|marketplace|หาของ|ค้นหา)/u', $q_lower)) {
        $quick_actions[] = ['type' => 'link', 'label' => '🏪 ไปตลาดอะไหล่', 'url' => 'marketplace.php', 'icon' => 'storefront'];
    }
    if (preg_match('/(สมัคร|ลงขาย|ขาย|seller|ร้านค้า)/u', $q_lower)) {
        $quick_actions[] = ['type' => 'link', 'label' => '💼 ลงขายสินค้าฟรี', 'url' => 'profile.php', 'icon' => 'store'];
    }

    if (preg_match_all('/\b(brembo|ohlins|yss|กระจก|โช้ค|ปั๊ม|ล้อ|ไฟ|เบรก|ครัช|xmax|pcx|forza|aerox)\b/iu', $question, $matches)) {
        $search_keywords = array_unique($matches[0]);
        if (!empty($search_keywords)) {
            $quick_actions[] = ['type' => 'search', 'label' => '🔍 ค้นหา: ' . implode(', ', array_slice($search_keywords, 0, 2)), 'url' => 'marketplace.php?q=' . urlencode(implode(' ', $search_keywords)), 'icon' => 'search'];
        }
    }

    // =====================================
    // 6. GEMINI API CALL
    // =====================================
    
    $system_prompt = "คุณคือ **GP AI Pro 2.0** ผู้ช่วยอัจฉริยะของร้าน GP.Parts - ตลาดอะไหล่มอเตอร์ไซค์ออนไลน์\n\n" .
                     "**ข้อมูลระบบ:**\n$product_context\n\n" .
                     "**หมวดหมู่สินค้า:** $category_list\n" .
                     "**แบรนด์ที่มี:** $brand_list\n\n" .
                     "**ข้อมูลออเดอร์และการติดตามพัสดุ:**\n" .
                     ($order_context ?: "- (ยังไม่มีข้อมูลออเดอร์ที่เกี่ยวข้องในระบบ)\n") . "\n" .
                     "**บุคลิกภาพ:**\n" .
                     "- พูดเป็นกันเอง ชัดเจน กระชับ\n" .
                     "- ใช้ภาษาไทยที่เข้าใจง่าย ไม่เป็นทางการจนเกินไป\n" .
                     "- ใส่ emoji ให้น่ารักบ้าง (แต่ไม่เยอะจนเกินไป)\n" .
                     "- เชี่ยวชาญเรื่องอะไหล่และรถมอเตอร์ไซค์\n\n" .
                     "**กฎการตอบ:**\n" .
                     "1. ถ้าถามเรื่องสินค้า → แนะนำสินค้าจากรายการข้างต้น พร้อมราคา\n" .
                     "2. ถ้าไม่มีสินค้าที่ต้องการ → แนะนำให้ลองค้นหาที่ 'ตลาดอะไหล่'\n" .
                     "3. ถ้าถามราคา → บอกช่วงราคาที่พบในระบบ\n" .
                     "4. ถ้าถามสถานะออเดอร์หรือตามพัสดุ → ให้ใช้ข้อมูลจาก 'ข้อมูลออเดอร์และการติดตามพัสดุ' ที่ระบบแนบให้เท่านั้น! ห้ามแต่งข้อมูลขึ้นมาเองเด็ดขาด ถ้าไม่มีข้อมูลให้แจ้งลูกค้าว่า 'สามารถพิมพ์เลขที่ออเดอร์ (เช่น INV-2026...) หรือเบอร์โทรศัพท์' ให้ตรวจสอบได้\n" .
                     "5. ห้ามแสดง SQL, Code, หรือข้อมูลทางเทคนิค\n" .
                     "6. ตอบไม่เกิน 150 คำ ให้กระชับ\n\n" .
                     "**คำถามของลูกค้า:** $question\n\n" .
                     "**คำสั่งพิเศษ:**\n" .
                     "- ท้ายคำตอบให้แนะนำคำถามต่อเนื่อง 2-3 ข้อ ในรูปแบบ ```json_suggestions [\"...\", \"...\"] ```\n" .
                     "- ถ้าเกี่ยวกับสินค้าเฉพาะ ให้แนะนำสินค้าที่เกี่ยวข้องใน ```json_products [{\"name\": \"...\", \"url\": \"product-detail.php?id=XX\"}] ```";

    $url = "https://generativelanguage.googleapis.com/v1beta/models/gemini-2.0-flash:generateContent?key=" . $api_key;
    
    $data = [
        "contents" => [["parts" => [["text" => $system_prompt]]]],
        "generationConfig" => ["temperature" => 0.7, "maxOutputTokens" => 500]
    ];
    
    $ch = curl_init($url);
    curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
    curl_setopt($ch, CURLOPT_POST, true);
    curl_setopt($ch, CURLOPT_POSTFIELDS, json_encode($data));
    curl_setopt($ch, CURLOPT_HTTPHEADER, ['Content-Type: application/json']);
    curl_setopt($ch, CURLOPT_TIMEOUT, 30);
    curl_setopt($ch, CURLOPT_SSL_VERIFYPEER, false);
    curl_setopt($ch, CURLOPT_SSL_VERIFYHOST, 0);
    
    $response = curl_exec($ch);
    $http_code = curl_getinfo($ch, CURLINFO_HTTP_CODE);
    curl_close($ch);

    if ($http_code !== 200 || !$response) {
        throw new Exception('ระบบ AI ไม่สามารถเชื่อมต่อได้ในขณะนี้ กรุณาลองใหม่');
    }

    $result = json_decode($response, true);
    if (!isset($result['candidates'][0]['content']['parts'][0]['text'])) {
        throw new Exception('AI ไม่สามารถตอบคำถามนี้ได้ในขณะนี้');
    }

    $answer = $result['candidates'][0]['content']['parts'][0]['text'];

    // =====================================
    // 7. PARSE SUGGESTIONS & PRODUCTS
    // =====================================
    $suggestions = [];
    if (preg_match('/```json_suggestions\s*(.*?)\s*```/is', $answer, $sugg_matches)) {
        $parsed_sugg = json_decode(trim($sugg_matches[1]), true);
        if (is_array($parsed_sugg)) $suggestions = array_slice($parsed_sugg, 0, 3);
        $answer = preg_replace('/```json_suggestions\s*(.*?)\s*```/is', '', $answer);
    }

    $recommended_products = [];
    if (preg_match('/```json_products\s*(.*?)\s*```/is', $answer, $prod_matches)) {
        $parsed_prod = json_decode(trim($prod_matches[1]), true);
        if (is_array($parsed_prod)) $recommended_products = array_slice($parsed_prod, 0, 3);
        $answer = preg_replace('/```json_products\s*(.*?)\s*```/is', '', $answer);
    }

    $answer = trim($answer);

    // =====================================
    // 8. SAVE LOG
    // =====================================
    $stmt = $pdo->prepare("INSERT INTO ai_frontend_logs (user_id, session_id, ip_address, question, answer, suggestions, quick_actions, created_at) VALUES (?, ?, ?, ?, ?, ?, ?, NOW())");
    $stmt->execute([$user_id, $session_id, $ip_address, $question, $answer, json_encode($suggestions, JSON_UNESCAPED_UNICODE), json_encode($quick_actions, JSON_UNESCAPED_UNICODE)]);

    $_SESSION['last_question'] = $question;
    $_SESSION['last_question_time'] = time();

    // =====================================
    // 9. RESPONSE
    // =====================================
    ob_clean();
    echo json_encode([
        'answer' => $answer,
        'suggestions' => $suggestions,
        'quick_actions' => $quick_actions,
        'recommended_products' => $recommended_products,
        'cached' => false
    ], JSON_UNESCAPED_UNICODE);

} catch (Exception $e) {
    ob_clean();
    $error_message = $e->getMessage();
    
    if (strpos($error_message, '⏰') === false && strpos($error_message, 'ระบบ') === false) {
        error_log("AI Assistant Error: " . $error_message);
    }
    
    echo json_encode([
        'error' => true,
        'answer' => $error_message,
        'suggestions' => [],
        'quick_actions' => []
    ], JSON_UNESCAPED_UNICODE);
}
exit;