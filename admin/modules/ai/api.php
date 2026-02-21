<?php
// File: admin/modules/ai/api.php
// VERSION: Level 6.6 - GP Parts Schema Sync (Basic) + Strict SQL Enforcement

ob_start();

error_reporting(E_ALL);
ini_set('display_errors', 0);
ini_set('log_errors', 1);

session_start();

// เรียกใช้ Config และ Functions
require_once '../../../config/database.php';
require_once '../../includes/functions.php';
require_once '../../includes/security.php';

// Security: Rate Limiting (30 requests/min for AI - higher cost)
rate_limit($pdo, 'ai_api', 30, 1);

// Security: CSRF Check for write operations
csrf_check(); 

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

    $api_key = trim(get_setting('gemini_api_key'));
    $input = json_decode(file_get_contents('php://input'), true);
    
    // [FIX 1] ตัดช่องว่าง และดักจับคำถามว่างเปล่า
    $user_question = trim($input['question'] ?? '');
    $history = $input['history'] ?? [];

    if (empty($user_question)) {
        echo json_encode([
            'answer' => 'กรุณาระบุคำถาม หรือพิมพ์สิ่งที่คุณต้องการค้นหาครับ', 
            'mode' => 'basic'
        ]);
        exit;
    }

    $model = "gemini-2.0-flash"; 

    // --- [SCHEMA: GP PARTS / RIDEDEAL] ---
    $db_schema = "
    Database: MariaDB (GP Parts / RideDeal)
    
    [Users & Sellers]
    - users (
        id, name, email, role ENUM('buyer','seller'), 
        shop_name, phone, line_id, 
        is_verified (1=KYC Passed), 
        rating_score, review_count, 
        commission_rate, created_at
    )
    - admins (id, username, name, email, last_login)

    [Products - อะไหล่/รถ]
    - products (
        id, seller_id, category_id, brand_id,
        name, description, 
        price, original_price,
        condition_type ENUM('new','used'),
        condition_percent (0-100%),
        compatible_models JSON COMMENT 'รุ่นรถที่ใส่ได้ เช่น [\"XMAX 300\", \"Forza 350\"]',
        status ENUM('active','sold','hidden'),
        is_verified (1=GP Verified),
        view_count, created_at
    )
    - categories (id, name_th, name_en)
    - brands (id, name)

    [Orders - คำสั่งซื้อ]
    - orders (
        id, user_id (Buyer), order_number,
        total_amount, 
        status ENUM('pending_payment','pending_slip_check','paid','shipping','completed','cancelled'),
        payment_method, shipping_provider, tracking_number,
        created_at
    )
    - order_items (
        id, order_id, product_id, seller_id,
        price, commission_fee, seller_earning,
        payout_status ENUM('pending','paid')
    )

    [Analytics & Logs]
    - search_logs (
        id, query, result_count, created_at
    ) COMMENT 'เก็บประวัติคำค้นหา ถ้า result_count=0 แสดงว่าลูกค้าหาของไม่เจอ'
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
    ";

    // --- [SYSTEM PROMPT] ---
    $system_prompt = "
    Role: GP Parts Basic AI Assistant
    หน้าที่: ตอบคำถามเกี่ยวกับข้อมูลอะไหล่ ยอดขาย และผู้ใช้งาน จาก Database

    Schema Reference:
    $db_schema

    กฎการสร้าง SQL:
    1. ตอบเป็น SQL SELECT ภายใน ```sql ... ``` เท่านั้น
    2. *** การค้นหาชื่อ/สินค้า ***: ต้องใช้ `LIKE '%คำค้น%'` เสมอ ห้ามใช้ `=`
    3. *** การค้นหารุ่นรถ ***: ข้อมูลอยู่ใน `compatible_models` (JSON) ให้ใช้ `LIKE '%รุ่นรถ%'`
    4. ห้ามแก้ไขข้อมูล (NO DELETE, UPDATE, INSERT) ใช้ SELECT เท่านั้น
    5. ถ้าถามถึง 'รถที่หาไม่เจอ' หรือ 'สินค้าขาดตลาด' ให้ดู table `search_logs` ที่ `result_count = 0`
    6. ถ้าถามถึงยอดขาย ให้ดู table `orders` ที่ `status = 'completed'` หรือ `paid`
    7. ห้ามปฏิเสธก่อนลองเขียน SQL

    การจัดรูปแบบคำตอบ:
    - สรุปผลเป็นภาษาไทย
    - ใช้ Bullet Points (*) สำหรับรายการ
    - แสดงข้อมูลเฉพาะที่สำคัญ (ชื่อ, ราคา, สถานะ) ไม่ต้องแสดง ID หรือ JSON ยาวๆ
    ";

    $contents = [
        ["role" => "user", "parts" => [["text" => $system_prompt]]],
        ["role" => "model", "parts" => [["text" => "รับทราบครับ ผมพร้อมค้นหาข้อมูลจากฐานข้อมูล GP Parts ด้วยคำสั่ง SELECT และใช้ LIKE ในการค้นหาชื่อหรือรุ่นรถเสมอครับ"]]]
    ];

    // === [FEATURE] Few-shot: ดึงตัวอย่าง SQL จาก ai_chat_logs ===
    try {
        $fewshot_stmt = $pdo->prepare("
            SELECT question, sql_query 
            FROM ai_chat_logs 
            WHERE sql_query IS NOT NULL 
              AND sql_query != ''
              AND answer NOT LIKE '%ระบบขัดข้อง%'
              AND answer NOT LIKE '%Error%'
              AND question != ?
            GROUP BY question
            ORDER BY created_at DESC 
            LIMIT 3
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
        error_log("Basic few-shot error: " . $e->getMessage());
    }

    // --- [FIX 2] Append History แบบจำกัดเฉพาะคำถาม ป้องกัน AI จำผิด ---
    foreach (array_slice($history, -4) as $msg) {
        if (!is_array($msg) || ($msg['role'] ?? '') === 'model') continue; 
        $contents[] = ["role" => "user", "parts" => [["text" => "คำถามก่อนหน้า: " . strip_tags($msg['content'] ?? '')]]];
    }

    // ห้อยคำสั่งบังคับไว้ ท้ายคำถามปัจจุบัน เสมอ 
    $force_prompt = "คำถามปัจจุบัน: " . $user_question . "\n\n";
    $force_prompt .= "[คำสั่งบังคับระดับสูงสุด]: คุณต้องวิเคราะห์คำถามนี้และสร้างคำสั่ง SQL SELECT เพื่อหาคำตอบให้คำถามนี้ และตอบกลับมาภายใน block ```sql ... ``` เท่านั้น ห้ามตอบรับ ห้ามถามกลับ หรือตอบเป็นข้อความสนทนาทั่วไปเด็ดขาด";
    
    $contents[] = ["role" => "user", "parts" => [["text" => $force_prompt]]];

    // --- [FUNCTION] Gemini API Call with Retry ---
    function callGemini($contents, $apiKey, $model, $maxRetries = 2) {
        $url = "https://generativelanguage.googleapis.com/v1beta/models/{$model}:generateContent?key=" . $apiKey;
        $payload = json_encode(["contents" => $contents, "generationConfig" => ["temperature" => 0.1]]);
        
        for ($retry = 0; $retry <= $maxRetries; $retry++) {
            if ($retry > 0) {
                $delay = pow(2, $retry);
                error_log("Basic Gemini | Retry in {$delay}s (attempt " . ($retry + 1) . ")");
                sleep($delay);
            }
            
            $ch = curl_init($url);
            curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
            curl_setopt($ch, CURLOPT_POST, true);
            curl_setopt($ch, CURLOPT_POSTFIELDS, $payload);
            curl_setopt($ch, CURLOPT_HTTPHEADER, ['Content-Type: application/json']);
            curl_setopt($ch, CURLOPT_SSL_VERIFYPEER, false);
            curl_setopt($ch, CURLOPT_TIMEOUT, 30);
            $res = curl_exec($ch);
            $httpCode = curl_getinfo($ch, CURLINFO_HTTP_CODE);
            if (curl_errno($ch)) throw new Exception("Curl Error: " . curl_error($ch));
            curl_close($ch);
            
            if ($httpCode !== 429 && $httpCode !== 503) break;
        }
        
        if ($httpCode === 429 || $httpCode === 503) {
            throw new Exception("🚦 ระบบ AI กำลังถูกใช้งานหนัก กรุณารอสักครู่แล้วลองใหม่");
        }
        
        $data = json_decode($res, true);
        if (isset($data['error'])) throw new Exception("AI Error: " . $data['error']['message']);
        return $data;
    }

    // --- LOG FUNCTION ---
    function saveAiChatLog($admin_id, $question, $answer, $sql_query, $chart_config, $tokens, $cost, $mode) {
        global $pdo; 
        try {
            $stmt = $pdo->prepare("INSERT INTO ai_chat_logs (admin_id, question, answer, sql_query, chart_config, tokens, cost, mode, ip_address, created_at) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, NOW())");
            $stmt->execute([$admin_id, $question, $answer, $sql_query, ($chart_config ? json_encode($chart_config) : null), $tokens, $cost, $mode, $_SERVER['REMOTE_ADDR'] ?? 'unknown']);
            return true;
        } catch (Exception $e) { return false; }
    }

    // === MAIN LOGIC ===
    
    // STEP 1: Gemini สร้าง SQL
    $step1 = callGemini($contents, $api_key, $model);
    
    if (!isset($step1['candidates'][0]['content']['parts'][0]['text'])) {
        $block_reason = $step1['candidates'][0]['finishReason'] ?? 'NO_CANDIDATES';
        throw new Exception("AI ไม่สามารถตอบคำถามนี้ได้ (Reason: {$block_reason})");
    }

    $ans_text = $step1['candidates'][0]['content']['parts'][0]['text'];
    $total_in = $step1['usageMetadata']['promptTokenCount'] ?? 0;
    $total_out = $step1['usageMetadata']['candidatesTokenCount'] ?? 0;

    // Fallback: Empty Response
    if (trim($ans_text) === '') {
        $ans_text = "ขออภัยครับ ระบบประมวลผลคำตอบไม่ได้ กรุณาลองถามใหม่อีกครั้งครับ";
    }

    $debug_sql = "";

    // --- CASE: มี SQL → Execute + Summarize ---
    if (preg_match('/```sql\s*(.*?)\s*```/is', $ans_text, $matches)) {
        $sql = trim($matches[1]);
        $debug_sql = $sql;

        // [SECURITY] Block dangerous queries
        if (preg_match('/\b(DELETE|UPDATE|INSERT|DROP|ALTER|TRUNCATE|CREATE|GRANT|REVOKE)\b/i', $sql)) {
            $ans_text = "ขออภัย ระบบอนุญาตเฉพาะคำสั่ง SELECT เพื่อความปลอดภัยครับ";
        } else {
            try {
                $stmt = $pdo_read->query($sql);
                $db_res = $stmt->fetchAll(PDO::FETCH_ASSOC);
                array_walk_recursive($db_res, function(&$item) { if (is_null($item)) $item = "-"; });

                if (empty($db_res)) {
                    $ans_text = "ค้นหาข้อมูลในฐานข้อมูลแล้ว แต่ไม่พบรายการที่ตรงกับเงื่อนไขครับ";
                } else {
                    // STEP 2: Gemini สรุปผลลัพธ์
                    $db_json = json_encode(array_slice($db_res, 0, 30), JSON_UNESCAPED_UNICODE);
                    
                    $prompt_step2 = "DB Result (" . count($db_res) . " rows): {$db_json}\n\n";
                    $prompt_step2 .= "คำถามเดิม: {$user_question}\n\n";
                    $prompt_step2 .= "สรุปเป็นภาษาไทยสั้นๆ กระชับ อ่านง่าย สำหรับ Admin ร้านขายอะไหล่\n";
                    $prompt_step2 .= "- ถ้าเป็น Order ให้บอกสถานะ (Paid, Shipping)\n";
                    $prompt_step2 .= "- ห้ามแสดง raw dump ทุก field\n";
                    $prompt_step2 .= "- ใช้ Bullet Points จัดให้ชิดกัน (Compact)\n";
                    $prompt_step2 .= "- ห้ามเว้นบรรทัดห่างเกินไป\n";
                    $prompt_step2 .= "\nแนะนำคำถามต่อเนื่อง 2-3 ข้อ ใส่ใน ```json_suggestions [\"...\",\"...\"] ```\n";

                    $contents[] = ["role" => "model", "parts" => [["text" => $ans_text]]];
                    $contents[] = ["role" => "user", "parts" => [["text" => $prompt_step2]]];

                    $step2 = callGemini($contents, $api_key, $model);
                    
                    if (isset($step2['candidates'][0]['content']['parts'][0]['text'])) {
                        $ans_text = $step2['candidates'][0]['content']['parts'][0]['text'];
                        $total_in += $step2['usageMetadata']['promptTokenCount'] ?? 0;
                        $total_out += $step2['usageMetadata']['candidatesTokenCount'] ?? 0;
                    } else {
                        // Fallback: สรุปเองแบบง่าย
                        $ans_text = "พบข้อมูล " . count($db_res) . " รายการ\n";
                        foreach (array_slice($db_res, 0, 5) as $row) {
                            $important = array_intersect_key($row, array_flip(
                                array_filter(array_keys($row), function($k) {
                                    return preg_match('/(name|status|total|amount|price|query|count)/i', $k);
                                })
                            ));
                            if (!empty($important)) {
                                $ans_text .= "* " . implode(' | ', $important) . "\n";
                            }
                        }
                    }
                }
            } catch (PDOException $e) {
                $error_msg = $e->getMessage();
                error_log("Basic SQL Error: {$error_msg} | SQL: {$sql}");
                
                // === [AUTO-REPAIR] ลอง fix SQL อัตโนมัติ ===
                try {
                    $repair_prompt = "SQL Error: {$error_msg}\nFailed SQL: {$sql}\n\nแก้ SQL ให้ถูกต้องสำหรับ MariaDB แล้วตอบเป็น ```sql ... ``` เท่านั้น ห้ามอธิบาย";
                    $repair_contents = [
                        ["role" => "user", "parts" => [["text" => $repair_prompt]]]
                    ];
                    $repair_step = callGemini($repair_contents, $api_key, $model);
                    $repair_text = $repair_step['candidates'][0]['content']['parts'][0]['text'] ?? '';
                    
                    if (preg_match('/```sql\s*(.*?)\s*```/is', $repair_text, $repair_matches)) {
                        $repaired_sql = trim($repair_matches[1]);
                        
                        if (!preg_match('/\b(DELETE|UPDATE|INSERT|DROP|ALTER|TRUNCATE)\b/i', $repaired_sql)) {
                            $stmt2 = $pdo_read->query($repaired_sql);
                            $db_res = $stmt2->fetchAll(PDO::FETCH_ASSOC);
                            array_walk_recursive($db_res, function(&$item) { if (is_null($item)) $item = "-"; });
                            $debug_sql = $repaired_sql . " /* auto-repaired */";
                            
                            if (empty($db_res)) {
                                $ans_text = "ค้นหาข้อมูลแล้ว ไม่พบรายการที่ตรงกับเงื่อนไขครับ";
                            } else {
                                $db_json = json_encode(array_slice($db_res, 0, 30), JSON_UNESCAPED_UNICODE);
                                $sum_prompt = "DB Result (" . count($db_res) . " rows): {$db_json}\n\nคำถาม: {$user_question}\nสรุปเป็นภาษาไทยสั้นๆ กระชับ\nแนะนำคำถามต่อเนื่องใส่ใน ```json_suggestions ... ```";
                                $sum_contents = [["role" => "user", "parts" => [["text" => $sum_prompt]]]];
                                $sum_step = callGemini($sum_contents, $api_key, $model);
                                $ans_text = $sum_step['candidates'][0]['content']['parts'][0]['text'] ?? "พบ " . count($db_res) . " รายการ";
                                $total_in += ($repair_step['usageMetadata']['promptTokenCount'] ?? 0) + ($sum_step['usageMetadata']['promptTokenCount'] ?? 0);
                                $total_out += ($repair_step['usageMetadata']['candidatesTokenCount'] ?? 0) + ($sum_step['usageMetadata']['candidatesTokenCount'] ?? 0);
                            }
                        } else {
                            $ans_text = "⚠️ ขออภัย ไม่สามารถดึงข้อมูลได้: " . $error_msg;
                        }
                    } else {
                        $ans_text = "⚠️ ขออภัย ไม่สามารถดึงข้อมูลได้: " . $error_msg;
                    }
                } catch (Exception $re) {
                    $ans_text = "⚠️ ขออภัย ไม่สามารถดึงข้อมูลได้: " . $error_msg;
                    error_log("Basic SQL Auto-repair failed: " . $re->getMessage());
                }
            }
        }
    }
    // --- CASE: AI ตอบแบบทั่วไป (ไม่มี SQL) → Retry บังคับให้เขียน SQL ---
    else {
        $q_lower = mb_strtolower($user_question);
        $is_data_query = (bool)preg_match('/(สรุป|ยอดขาย|ออเดอร์|สินค้า|กราฟ|วิเคราะห์|ข้อมูล|เท่าไหร่|กี่รายการ|รายการ|ขายดี|รอตรวจ|รอจัดส่ง|ตรวจสลิป|แบรนด์)/iu', $q_lower);

        if ($is_data_query) {
            $force_prompt = "คำถามนี้ต้องตอบด้วย SQL เท่านั้น ห้ามตอบแบบทั่วไป\n\nเขียน SELECT query ใน block ```sql ... ``` สำหรับคำถาม:\n{$user_question}";
            $retry_contents = [
                ["role" => "user", "parts" => [["text" => $system_prompt . "\n\nคำถาม: " . $user_question]]],
                ["role" => "user", "parts" => [["text" => $force_prompt]]]
            ];
            $retry_step = callGemini($retry_contents, $api_key, $model);
            $retry_text = $retry_step['candidates'][0]['content']['parts'][0]['text'] ?? '';

            if (preg_match('/```sql\s*(.*?)\s*```/is', $retry_text, $retry_matches)) {
                $sql = trim($retry_matches[1]);
                if (!preg_match('/\b(DELETE|UPDATE|INSERT|DROP|ALTER|TRUNCATE)\b/i', $sql)) {
                    try {
                        $stmt = $pdo_read->query($sql);
                        $db_res = $stmt->fetchAll(PDO::FETCH_ASSOC);
                        array_walk_recursive($db_res, function(&$item) { if (is_null($item)) $item = "-"; });
                        $debug_sql = $sql;

                        if (empty($db_res)) {
                            $ans_text = "ค้นหาข้อมูลแล้ว ไม่พบรายการที่ตรงกับเงื่อนไขครับ";
                        } else {
                            $db_json = json_encode(array_slice($db_res, 0, 30), JSON_UNESCAPED_UNICODE);
                            $sum_prompt = "DB Result (" . count($db_res) . " rows): {$db_json}\n\nคำถาม: {$user_question}\nสรุปเป็นภาษาไทยสั้นๆ กระชับ\nแนะนำคำถามต่อเนื่องใส่ใน ```json_suggestions [\"...\",\"...\"] ```";
                            $sum_contents = [["role" => "user", "parts" => [["text" => $sum_prompt]]]];
                            $sum_step = callGemini($sum_contents, $api_key, $model);
                            $ans_text = $sum_step['candidates'][0]['content']['parts'][0]['text'] ?? "พบ " . count($db_res) . " รายการ";
                            $total_in += ($retry_step['usageMetadata']['promptTokenCount'] ?? 0) + ($sum_step['usageMetadata']['promptTokenCount'] ?? 0);
                            $total_out += ($retry_step['usageMetadata']['candidatesTokenCount'] ?? 0) + ($sum_step['usageMetadata']['candidatesTokenCount'] ?? 0);
                        }
                    } catch (Exception $e) {
                        $ans_text = "⚠️ Retry SQL Error: " . $e->getMessage();
                    }
                }
            }
        }
    }

    // --- Clean up formatting ---
    $ans_text = preg_replace('/```sql\s*(.*?)\s*```/is', '', $ans_text);
    
    // === Parse Suggested Follow-up Questions ===
    $suggestions = [];
    if (preg_match('/```json_suggestions\s*(.*?)\s*```/is', $ans_text, $sugg_matches)) {
        $parsed_sugg = json_decode(trim($sugg_matches[1]), true);
        if (is_array($parsed_sugg) && !empty($parsed_sugg)) {
            $suggestions = array_slice(array_filter($parsed_sugg, function($v) { return $v !== null; }), 0, 3);
            $suggestions = array_map(function($v) { return is_string($v) ? $v : (string)$v; }, $suggestions);
        }
        $ans_text = preg_replace('/```json_suggestions\s*(.*?)\s*```/is', '', $ans_text);
    }
    
    $ans_text = trim($ans_text);
    $ans_text = preg_replace("/\n{3,}/", "\n\n", $ans_text);
    $ans_text = preg_replace("/\n\n(-|\*|\d+\.)/", "\n$1", $ans_text);

    $total_tokens = $total_in + $total_out;
    $total_cost = ($total_tokens / 1000000) * 0.10 * 34;

    saveAiChatLog($_SESSION['admin_id'], $user_question, $ans_text, $debug_sql, null, $total_tokens, $total_cost, 'basic');

    $response = [
        'answer' => $ans_text,
        'sql' => $debug_sql,
        'suggestions' => $suggestions,
        'cost' => number_format($total_cost, 4),
        'tokens' => $total_tokens,
        'mode' => 'basic'
    ];

} catch (Exception $e) {
    $response = ['answer' => "⚠️ ระบบขัดข้อง: " . $e->getMessage(), 'mode' => 'error'];
    if (isset($_SESSION['admin_id'])) {
        saveAiChatLog($_SESSION['admin_id'], $user_question ?? 'Unknown', $response['answer'], null, null, 0, 0, 'error');
    }
}

ob_clean();
echo json_encode($response);
exit;
?>