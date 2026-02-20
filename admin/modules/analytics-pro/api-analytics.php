<?php
/**
 * GP.Parts - Analytics AI API
 * Based on api-pro.php (Working 100%)
 * Specialized for Analytics Module
 * 
 * File: admin/modules/analytics-pro/api-analytics.php
 * Model: Gemini 2.0 Flash
 */

ob_start();

error_reporting(E_ALL);
ini_set('display_errors', 0);
ini_set('log_errors', 1);

session_start();

require_once '../../../config/database.php';
require_once '../../includes/functions.php';

// --- [SECURITY] Read-only DB Connection ---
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
    if (empty($api_key)) {
        throw new Exception('Gemini API Key not configured');
    }
    
    $input = json_decode(file_get_contents('php://input'), true);
    $action = $input['action'] ?? '';
    $user_question = $input['question'] ?? '';
    $data_type = $input['data_type'] ?? 'general'; // search, product, click, ux
    $days = isset($input['days']) ? (int)$input['days'] : 7;
    $preset = $input['preset'] ?? ''; // trending, zero_results, ctr, dead_products
    
    $model = "gemini-2.0-flash"; // Use stable version instead of exp
    
    // --- [CACHE CHECK] ---
    $cache_key = md5($preset . $data_type . $days . $user_question);
    $cache_duration = 3600; // 1 hour
    
    if (!empty($preset) || !empty($user_question)) {
        $cache_check = $pdo->prepare("SELECT answer, chart_config, created_at 
                                       FROM analytics_ai_cache 
                                       WHERE cache_key = ? 
                                       AND created_at > DATE_SUB(NOW(), INTERVAL ? SECOND)
                                       LIMIT 1");
        $cache_check->execute([$cache_key, $cache_duration]);
        $cached = $cache_check->fetch(PDO::FETCH_ASSOC);
        
        if ($cached) {
            ob_clean();
            echo json_encode([
                'success' => true,
                'answer' => $cached['answer'],
                'chart_config' => $cached['chart_config'] ? json_decode($cached['chart_config'], true) : null,
                'mode' => 'cached',
                'cached_at' => $cached['created_at']
            ]);
            exit;
        }
    }
    
    // --- [DATA LOADING] ---
    $data_summary = [];
    
    if ($preset == 'trending' || $data_type == 'product') {
        // Top Trending Products (last N days)
        $sql = "SELECT 
                    p.id, p.name, p.price,
                    COUNT(DISTINCT pv.id) as views,
                    COUNT(DISTINCT pc.id) as clicks,
                    ROUND(COUNT(DISTINCT pc.id) / COUNT(DISTINCT pv.id) * 100, 2) as ctr
                FROM products p
                LEFT JOIN product_views pv ON p.id = pv.product_id AND pv.created_at > DATE_SUB(NOW(), INTERVAL ? DAY)
                LEFT JOIN product_clicks pc ON p.id = pc.product_id AND pc.created_at > DATE_SUB(NOW(), INTERVAL ? DAY)
                WHERE pv.id IS NOT NULL
                GROUP BY p.id
                ORDER BY views DESC, clicks DESC
                LIMIT 20";
        $stmt = $pdo_read->prepare($sql);
        $stmt->execute([$days, $days]);
        $data_summary['trending_products'] = $stmt->fetchAll(PDO::FETCH_ASSOC);
    }
    
    if ($preset == 'zero_results' || $data_type == 'search') {
        // Search Queries with Zero Results
        $sql = "SELECT 
                    query,
                    COUNT(*) as search_count,
                    MAX(DATE_FORMAT(created_at, '%d/%m/%Y %H:%i')) as last_search
                FROM search_logs
                WHERE result_count = 0
                AND created_at > DATE_SUB(NOW(), INTERVAL ? DAY)
                GROUP BY query
                ORDER BY search_count DESC
                LIMIT 20";
        $stmt = $pdo_read->prepare($sql);
        $stmt->execute([$days]);
        $data_summary['zero_result_searches'] = $stmt->fetchAll(PDO::FETCH_ASSOC);
        
        // Also get popular searches for comparison
        $sql2 = "SELECT 
                    query,
                    COUNT(*) as search_count,
                    AVG(result_count) as avg_results
                FROM search_logs
                WHERE result_count > 0
                AND created_at > DATE_SUB(NOW(), INTERVAL ? DAY)
                GROUP BY query
                ORDER BY search_count DESC
                LIMIT 10";
        $stmt2 = $pdo_read->prepare($sql2);
        $stmt2->execute([$days]);
        $data_summary['popular_searches'] = $stmt2->fetchAll(PDO::FETCH_ASSOC);
    }
    
    if ($preset == 'ctr' || $data_type == 'click') {
        // CTR by Source Page
        $sql = "SELECT 
                    source_page,
                    COUNT(*) as clicks,
                    COUNT(DISTINCT product_id) as unique_products,
                    AVG(position) as avg_position
                FROM product_clicks
                WHERE created_at > DATE_SUB(NOW(), INTERVAL ? DAY)
                GROUP BY source_page
                ORDER BY clicks DESC";
        $stmt = $pdo_read->prepare($sql);
        $stmt->execute([$days]);
        $data_summary['ctr_by_source'] = $stmt->fetchAll(PDO::FETCH_ASSOC);
        
        // CTR by Position
        $sql2 = "SELECT 
                    CASE 
                        WHEN position BETWEEN 1 AND 3 THEN '1-3'
                        WHEN position BETWEEN 4 AND 6 THEN '4-6'
                        WHEN position BETWEEN 7 AND 9 THEN '7-9'
                        ELSE '10+'
                    END as position_range,
                    COUNT(*) as clicks
                FROM product_clicks
                WHERE position IS NOT NULL
                AND created_at > DATE_SUB(NOW(), INTERVAL ? DAY)
                GROUP BY position_range
                ORDER BY position_range";
        $stmt2 = $pdo_read->prepare($sql2);
        $stmt2->execute([$days]);
        $data_summary['ctr_by_position'] = $stmt2->fetchAll(PDO::FETCH_ASSOC);
    }
    
    if ($preset == 'dead_products' || $data_type == 'product') {
        // Products with High Views but Low Clicks
        $sql = "SELECT 
                    p.id, p.name, p.price, p.status,
                    COUNT(DISTINCT pv.id) as views,
                    COUNT(DISTINCT pc.id) as clicks,
                    ROUND(COUNT(DISTINCT pc.id) / COUNT(DISTINCT pv.id) * 100, 2) as ctr
                FROM products p
                LEFT JOIN product_views pv ON p.id = pv.product_id AND pv.created_at > DATE_SUB(NOW(), INTERVAL ? DAY)
                LEFT JOIN product_clicks pc ON p.id = pc.product_id AND pc.created_at > DATE_SUB(NOW(), INTERVAL ? DAY)
                WHERE pv.id IS NOT NULL
                GROUP BY p.id
                HAVING views >= 10 AND ctr < 5
                ORDER BY views DESC, ctr ASC
                LIMIT 20";
        $stmt = $pdo_read->prepare($sql);
        $stmt->execute([$days]);
        $data_summary['dead_products'] = $stmt->fetchAll(PDO::FETCH_ASSOC);
    }
    
    if ($data_type == 'ux') {
        // UX Behavior Analysis (from context JSON in product_clicks)
        $sql = "SELECT 
                    JSON_EXTRACT(context, '$.is_mobile') as is_mobile,
                    JSON_EXTRACT(context, '$.click_element') as click_element,
                    AVG(JSON_EXTRACT(context, '$.time_on_page')) as avg_time,
                    AVG(JSON_EXTRACT(context, '$.scroll_depth')) as avg_scroll,
                    COUNT(*) as clicks
                FROM product_clicks
                WHERE context IS NOT NULL
                AND created_at > DATE_SUB(NOW(), INTERVAL ? DAY)
                GROUP BY is_mobile, click_element
                ORDER BY clicks DESC
                LIMIT 20";
        $stmt = $pdo_read->prepare($sql);
        $stmt->execute([$days]);
        $data_summary['ux_behavior'] = $stmt->fetchAll(PDO::FETCH_ASSOC);
    }
    
    // --- [ANALYTICS SCHEMA FOR AI] ---
    $analytics_schema = "
    คุณคือ AI Data Analyst สำหรับ GP.Parts - แพลตฟอร์มอะไหล่มอเตอร์ไซค์
    
    ฐานข้อมูล Analytics ที่คุณมี:
    
    1. product_views (การดูสินค้า)
       - product_id, user_id, session_id, ip_address
       - created_at (มี dedup 30 นาที)
    
    2. product_clicks (การคลิกสินค้า) - มี context JSON ละเอียด!
       - product_id, source_page (index, marketplace, category, brand, search, recommended, new_arrivals, related)
       - position (ตำแหน่งใน grid)
       - context JSON: {
           search_query, category_name, brand_name,
           click_element (image, title, card, cart_button),
           time_on_page (วินาที),
           scroll_depth (% ที่ scroll ลงไป),
           is_mobile (true/false),
           viewport_width, sort, page, total_results
         }
    
    3. search_logs (การค้นหา)
       - query (คำค้นหา)
       - result_count (จำนวนผลลัพธ์ที่เจอ)
       - 0 = ไม่เจออะไร, >0 = เจอ
    
    4. search_clicks (คลิกจากผลค้นหา)
       - search_log_id, product_id, position, query
    
    วิธีวิเคราะห์:
    1. **Insights** - สิ่งที่เห็นจากข้อมูล (พูดแบบสบายๆ ไม่เป็นทางการ)
    2. **Problems** - ปัญหาที่พบ (ถ้ามี บอกตรงๆ)
    3. **Actions** - สิ่งที่ควรทำทันที (เฉพาะเจาะจง actionable)
    4. **Opportunities** - โอกาสที่มองเห็นได้
    
    ตอบเป็นภาษาไทย แบบสบายๆ ไม่เป็นทางการ
    ใช้ emoji ประกอบให้น่าอ่าน
    ถ้าควรมี chart บอกประเภท chart ที่เหมาะสม (bar, pie, line, doughnut)
    
    ระยะเวลาที่วิเคราะห์: {$days} วันที่ผ่านมา
    ";
    
    // --- [PRESET PROMPTS] ---
    $preset_prompts = [
        'trending' => "วิเคราะห์สินค้าที่กำลังมาแรง (Trending Products):\n\nข้อมูล:\n" . json_encode($data_summary, JSON_UNESCAPED_UNICODE) . "\n\nบอก:\n1. สินค้าไหนมาแรงที่สุด และทำไม\n2. มีแนวโน้มอย่างไร\n3. ควร promote/stock เพิ่มไหม\n4. สร้าง bar chart: สินค้า vs views",
        
        'zero_results' => "วิเคราะห์คำค้นหาที่ไม่เจอสินค้า (Zero Results):\n\nข้อมูล:\n" . json_encode($data_summary, JSON_UNESCAPED_UNICODE) . "\n\nบอก:\n1. คำไหนที่น่าเพิ่มสินค้า (demand สูง)\n2. คำไหนที่อาจสะกดผิด/พิมพ์ผิด\n3. แนะนำ keywords สำหรับ SEO\n4. เปรียบเทียบกับ popular searches ที่เจอ\n5. สร้าง bar chart: top 10 zero result queries",
        
        'ctr' => "วิเคราะห์ Click-Through Rate (CTR):\n\nข้อมูล:\n" . json_encode($data_summary, JSON_UNESCAPED_UNICODE) . "\n\nบอก:\n1. Source page ไหนมี CTR ดีที่สุด\n2. Position มีผลต่อ clicks แค่ไหน\n3. ควรปรับ algorithm แสดงสินค้าอย่างไร\n4. สร้าง pie chart: CTR by source page\n5. สร้าง bar chart: clicks by position",
        
        'dead_products' => "วิเคราะห์สินค้า Dead Products (Views สูง แต่ Clicks ต่ำ):\n\nข้อมูล:\n" . json_encode($data_summary, JSON_UNESCAPED_UNICODE) . "\n\nบอก:\n1. ทำไมคนดูแต่ไม่คลิก (ราคา? รูป? คำอธิบาย?)\n2. สินค้าไหนต้องปรับปรุงด่วน\n3. แนะนำวิธีแก้ไขเฉพาะเจาะจง\n4. สร้าง bar chart: สินค้า vs CTR %",
        
        'ux' => "วิเคราะห์พฤติกรรม UX (User Experience):\n\nข้อมูล:\n" . json_encode($data_summary, JSON_UNESCAPED_UNICODE) . "\n\nบอก:\n1. Mobile vs Desktop แตกต่างอย่างไร\n2. คนคลิก element ไหนบ่อยสุด (image, title, card)\n3. Time on page กับ conversion สัมพันธ์ไหม\n4. Scroll depth บอกอะไร (คนเลื่อนลงไปแค่ไหนก่อนคลิก)\n5. แนะนำการปรับ UX/UI"
    ];
    
    // --- [BUILD PROMPT] ---
    $final_prompt = $analytics_schema . "\n\n";
    
    if (!empty($preset) && isset($preset_prompts[$preset])) {
        $final_prompt .= $preset_prompts[$preset];
    } else {
        // Custom question
        $final_prompt .= "คำถาม: " . $user_question . "\n\n";
        $final_prompt .= "ข้อมูลที่เกี่ยวข้อง:\n" . json_encode($data_summary, JSON_UNESCAPED_UNICODE);
    }
    
    // --- [CALL GEMINI] ---
    $contents = [
        ["role" => "user", "parts" => [["text" => $final_prompt]]]
    ];
    
    $response = callGemini($contents, $api_key, $model);
    
    // Debug: Log response structure
    if (!isset($response['candidates'][0]['content']['parts'][0]['text'])) {
        error_log("Gemini Response Structure: " . json_encode($response));
        
        // Check for error in response
        if (isset($response['error'])) {
            throw new Exception("Gemini API Error: " . $response['error']['message']);
        }
        
        // Check for safety block
        if (isset($response['candidates'][0]['finishReason']) && 
            $response['candidates'][0]['finishReason'] === 'SAFETY') {
            throw new Exception("คำถามถูกบล็อกโดยระบบความปลอดภัยของ AI กรุณาลองคำถามอื่น");
        }
        
        throw new Exception("AI response invalid: " . json_encode($response));
    }
    
    $ai_answer = $response['candidates'][0]['content']['parts'][0]['text'];
    
    // --- [AUTO CHART GENERATION] ---
    $chart_config = null;
    
    // Detect chart requests in answer
    if (preg_match('/(bar chart|pie chart|line chart|doughnut chart)/i', $ai_answer)) {
        if (!empty($data_summary)) {
            // Try to auto-generate chart based on data type
            if ($preset == 'trending' && isset($data_summary['trending_products'])) {
                $chart_config = [
                    'type' => 'bar',
                    'data' => [
                        'labels' => array_column(array_slice($data_summary['trending_products'], 0, 10), 'name'),
                        'datasets' => [[
                            'label' => 'Views',
                            'data' => array_column(array_slice($data_summary['trending_products'], 0, 10), 'views'),
                            'backgroundColor' => '#e60000'
                        ]]
                    ],
                    'options' => [
                        'responsive' => true,
                        'plugins' => ['legend' => ['display' => true]]
                    ]
                ];
            } elseif ($preset == 'zero_results' && isset($data_summary['zero_result_searches'])) {
                $chart_config = [
                    'type' => 'bar',
                    'data' => [
                        'labels' => array_column(array_slice($data_summary['zero_result_searches'], 0, 10), 'query'),
                        'datasets' => [[
                            'label' => 'Search Count',
                            'data' => array_column(array_slice($data_summary['zero_result_searches'], 0, 10), 'search_count'),
                            'backgroundColor' => '#e60000'
                        ]]
                    ],
                    'options' => [
                        'responsive' => true,
                        'indexAxis' => 'y',
                        'plugins' => ['legend' => ['display' => false]]
                    ]
                ];
            } elseif ($preset == 'ctr' && isset($data_summary['ctr_by_source'])) {
                $chart_config = [
                    'type' => 'pie',
                    'data' => [
                        'labels' => array_column($data_summary['ctr_by_source'], 'source_page'),
                        'datasets' => [[
                            'data' => array_column($data_summary['ctr_by_source'], 'clicks'),
                            'backgroundColor' => ['#e60000', '#cc0000', '#b30000', '#990000', '#800000', '#660000']
                        ]]
                    ],
                    'options' => [
                        'responsive' => true,
                        'plugins' => ['legend' => ['display' => true, 'position' => 'right']]
                    ]
                ];
            }
        }
    }
    
    // --- [SAVE TO CACHE] ---
    if (!empty($preset) || !empty($user_question)) {
        try {
            $cache_insert = $pdo->prepare("INSERT INTO analytics_ai_cache 
                                          (cache_key, preset, data_type, days, question, answer, chart_config, created_at)
                                          VALUES (?, ?, ?, ?, ?, ?, ?, NOW())");
            $cache_insert->execute([
                $cache_key,
                $preset,
                $data_type,
                $days,
                $user_question,
                $ai_answer,
                $chart_config ? json_encode($chart_config) : null
            ]);
        } catch (Exception $e) {
            // Cache insert failed, continue anyway
            error_log("Cache insert failed: " . $e->getMessage());
        }
    }
    
    // --- [LOG USAGE] ---
    try {
        $tokens_used = $response['usageMetadata']['totalTokenCount'] ?? 0;
        $log_stmt = $pdo->prepare("INSERT INTO analytics_ai_logs 
                                   (admin_id, preset, data_type, days, question, answer, tokens_used, ip_address, created_at)
                                   VALUES (?, ?, ?, ?, ?, ?, ?, ?, NOW())");
        $log_stmt->execute([
            $_SESSION['admin_id'],
            $preset,
            $data_type,
            $days,
            $user_question,
            $ai_answer,
            $tokens_used,
            $_SERVER['REMOTE_ADDR'] ?? 'unknown'
        ]);
    } catch (Exception $e) {
        error_log("Log insert failed: " . $e->getMessage());
    }
    
    // --- [RETURN RESPONSE] ---
    ob_clean();
    echo json_encode([
        'success' => true,
        'answer' => $ai_answer,
        'chart_config' => $chart_config,
        'mode' => 'ai',
        'data_summary' => $data_summary,
        'tokens_used' => $tokens_used ?? 0
    ]);
    
} catch (Exception $e) {
    ob_clean();
    echo json_encode([
        'success' => false,
        'answer' => 'Error: ' . $e->getMessage(),
        'mode' => 'error'
    ]);
}

// ===========================================
//  HELPER FUNCTIONS (From api-pro.php)
// ===========================================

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
        if (curl_errno($ch)) throw new Exception("Curl Error: " . curl_error($ch));
        curl_close($ch);
        
        $lastResponse = $res;
        
        if ($lastHttpCode !== 429 && $lastHttpCode !== 503) {
            break;
        }
    }
    
    $decoded = json_decode($lastResponse, true);
    
    // Better error logging
    if ($lastHttpCode !== 200) {
        error_log("Gemini API Error | HTTP: {$lastHttpCode} | Response: " . $lastResponse);
        
        if ($lastHttpCode === 400) {
            throw new Exception("Invalid request to Gemini API. Please check API key and model name.");
        }
        if ($lastHttpCode === 403) {
            throw new Exception("Gemini API Key is invalid or expired. Please update your API key.");
        }
        if ($lastHttpCode === 404) {
            throw new Exception("Gemini model '{$model}' not found. Please check model name.");
        }
    }
    
    if ($lastHttpCode === 429) {
        throw new Exception("🚦 ระบบ AI กำลังถูกใช้งานหนัก กรุณารอสักครู่แล้วลองใหม่ (ประมาณ 30-60 วินาที)");
    }
    
    return $decoded;
}
