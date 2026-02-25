<?php
/**
 * GP.Parts - Analytics AI API
 * Enhanced with new AI presets for all features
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

// Read-only DB Connection for AI (ใช้จาก Settings หรือ fallback จาก config)
try {
    $db_host_read = get_setting('ai_db_host') ?: (defined('AI_DB_HOST') ? AI_DB_HOST : '');
    $db_name_read = get_setting('ai_db_name') ?: (defined('AI_DB_NAME') ? AI_DB_NAME : '');
    $db_user_read = get_setting('ai_db_user') ?: (defined('AI_DB_USER') ? AI_DB_USER : '');
    $db_pass_read = get_setting('ai_db_pass') !== null && get_setting('ai_db_pass') !== '' ? get_setting('ai_db_pass') : (defined('AI_DB_PASS') ? AI_DB_PASS : '');
    
    if (empty($db_host_read) || empty($db_name_read) || empty($db_user_read)) {
        $pdo_read = $pdo;
    } else {
        $pdo_read = new PDO("mysql:host=$db_host_read;dbname=$db_name_read;charset=utf8", $db_user_read, $db_pass_read);
        $pdo_read->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
    }
} catch (PDOException $e) {
    $pdo_read = $pdo;
}

header('Content-Type: application/json; charset=utf-8');

try {
    if (!isset($_SESSION['admin_id'])) {
        throw new Exception('Session expired. Please login again.');
    }
    
    $api_key = trim(get_setting('gemini_api_key'));
    if (empty($api_key)) {
        throw new Exception('Gemini API Key not configured. Please set it in Settings.');
    }
    
    $input = json_decode(file_get_contents('php://input'), true);
    $user_question = $input['question'] ?? '';
    $data_type = $input['data_type'] ?? 'general';
    $days = isset($input['days']) ? (int)$input['days'] : 7;
    $preset = $input['preset'] ?? '';
    
    $model = "gemini-2.0-flash";
    
    // Cache Check
    $cache_key = md5($preset . $data_type . $days . $user_question);
    $cache_duration = 3600;
    
    if (!empty($preset) || !empty($user_question)) {
        try {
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
                    'mode' => 'cached'
                ]);
                exit;
            }
        } catch (Exception $e) {
            // Cache table might not exist, continue
        }
    }
    
    // Data Loading based on preset
    $data_summary = [];
    
    // TRENDING PRODUCTS
    if ($preset == 'trending' || $data_type == 'product') {
        $sql = "SELECT 
                    p.id, p.name, p.price,
                    COUNT(DISTINCT pv.id) as views,
                    COUNT(DISTINCT pc.id) as clicks,
                    ROUND(COUNT(DISTINCT pc.id) / NULLIF(COUNT(DISTINCT pv.id), 0) * 100, 2) as ctr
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
    
    // ZERO RESULTS
    if ($preset == 'zero_results' || $data_type == 'search') {
        $sql = "SELECT query, COUNT(*) as search_count
                FROM search_logs
                WHERE result_count = 0
                AND created_at > DATE_SUB(NOW(), INTERVAL ? DAY)
                GROUP BY query
                ORDER BY search_count DESC
                LIMIT 20";
        $stmt = $pdo_read->prepare($sql);
        $stmt->execute([$days]);
        $data_summary['zero_result_searches'] = $stmt->fetchAll(PDO::FETCH_ASSOC);
        
        $sql2 = "SELECT query, COUNT(*) as search_count, AVG(result_count) as avg_results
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
    
    // CTR ANALYSIS
    if ($preset == 'ctr' || $data_type == 'click') {
        $sql = "SELECT source_page, COUNT(*) as clicks, COUNT(DISTINCT product_id) as unique_products
                FROM product_clicks
                WHERE created_at > DATE_SUB(NOW(), INTERVAL ? DAY)
                GROUP BY source_page
                ORDER BY clicks DESC";
        $stmt = $pdo_read->prepare($sql);
        $stmt->execute([$days]);
        $data_summary['ctr_by_source'] = $stmt->fetchAll(PDO::FETCH_ASSOC);
    }
    
    // DEAD PRODUCTS
    if ($preset == 'dead_products') {
        $sql = "SELECT 
                    p.id, p.name, p.price, p.status,
                    COUNT(DISTINCT pv.id) as views,
                    COUNT(DISTINCT pc.id) as clicks,
                    ROUND(COUNT(DISTINCT pc.id) / NULLIF(COUNT(DISTINCT pv.id), 0) * 100, 2) as ctr
                FROM products p
                LEFT JOIN product_views pv ON p.id = pv.product_id AND pv.created_at > DATE_SUB(NOW(), INTERVAL ? DAY)
                LEFT JOIN product_clicks pc ON p.id = pc.product_id AND pc.created_at > DATE_SUB(NOW(), INTERVAL ? DAY)
                WHERE pv.id IS NOT NULL
                GROUP BY p.id
                HAVING views >= 10 AND ctr < 5
                ORDER BY views DESC
                LIMIT 20";
        $stmt = $pdo_read->prepare($sql);
        $stmt->execute([$days, $days]);
        $data_summary['dead_products'] = $stmt->fetchAll(PDO::FETCH_ASSOC);
    }
    
    // UX INSIGHTS
    if ($preset == 'ux') {
        try {
            $sql = "SELECT 
                        CASE WHEN JSON_EXTRACT(context, '$.is_mobile') = true THEN 'Mobile' ELSE 'Desktop' END as device,
                        JSON_UNQUOTE(JSON_EXTRACT(context, '$.click_element')) as click_element,
                        COUNT(*) as clicks
                    FROM product_clicks
                    WHERE context IS NOT NULL
                    AND created_at > DATE_SUB(NOW(), INTERVAL ? DAY)
                    GROUP BY device, click_element
                    ORDER BY clicks DESC
                    LIMIT 20";
            $stmt = $pdo_read->prepare($sql);
            $stmt->execute([$days]);
            $data_summary['ux_behavior'] = $stmt->fetchAll(PDO::FETCH_ASSOC);
        } catch (Exception $e) {
            $data_summary['ux_behavior'] = [];
        }
    }
    
    // FUNNEL ANALYSIS
    if ($preset == 'funnel') {
        $stmt = $pdo_read->prepare("SELECT COUNT(*) FROM product_views WHERE created_at > DATE_SUB(NOW(), INTERVAL ? DAY)");
        $stmt->execute([$days]);
        $views = $stmt->fetchColumn();
        
        $stmt = $pdo_read->prepare("SELECT COUNT(*) FROM product_clicks WHERE created_at > DATE_SUB(NOW(), INTERVAL ? DAY)");
        $stmt->execute([$days]);
        $clicks = $stmt->fetchColumn();
        
        $stmt = $pdo_read->prepare("SELECT COUNT(*) FROM orders WHERE created_at > DATE_SUB(NOW(), INTERVAL ? DAY)");
        $stmt->execute([$days]);
        $orders = $stmt->fetchColumn();
        
        $data_summary['funnel'] = [
            'views' => (int)$views,
            'clicks' => (int)$clicks,
            'orders' => (int)$orders,
            'view_to_click' => $views > 0 ? round($clicks / $views * 100, 2) : 0,
            'click_to_order' => $clicks > 0 ? round($orders / $clicks * 100, 2) : 0
        ];
    }
    
    // OPPORTUNITY FINDER
    if ($preset == 'opportunity') {
        $sql = "SELECT query, COUNT(*) as search_count
                FROM search_logs
                WHERE result_count = 0
                AND created_at > DATE_SUB(NOW(), INTERVAL ? DAY)
                GROUP BY query
                ORDER BY search_count DESC
                LIMIT 15";
        $stmt = $pdo_read->prepare($sql);
        $stmt->execute([$days]);
        $data_summary['missing_products'] = $stmt->fetchAll(PDO::FETCH_ASSOC);
        
        $sql2 = "SELECT 
                    p.name, COUNT(DISTINCT pv.id) as views,
                    COUNT(DISTINCT pc.id) as clicks,
                    ROUND(COUNT(DISTINCT pc.id) / NULLIF(COUNT(DISTINCT pv.id), 0) * 100, 2) as ctr
                FROM products p
                LEFT JOIN product_views pv ON p.id = pv.product_id AND pv.created_at > DATE_SUB(NOW(), INTERVAL ? DAY)
                LEFT JOIN product_clicks pc ON p.id = pc.product_id AND pc.created_at > DATE_SUB(NOW(), INTERVAL ? DAY)
                WHERE pv.id IS NOT NULL
                GROUP BY p.id
                HAVING views >= 10 AND ctr < 5
                ORDER BY views DESC
                LIMIT 10";
        $stmt2 = $pdo_read->prepare($sql2);
        $stmt2->execute([$days, $days]);
        $data_summary['underperforming'] = $stmt2->fetchAll(PDO::FETCH_ASSOC);
    }
    
    // PRICING ANALYSIS
    if ($preset == 'pricing') {
        $sql = "SELECT 
                    p.name, p.price, p.cost_price,
                    ROUND((p.price - p.cost_price) / p.price * 100, 2) as margin_percent,
                    COUNT(DISTINCT oi.id) as sales_count,
                    SUM(oi.quantity) as total_sold
                FROM products p
                LEFT JOIN order_items oi ON p.id = oi.product_id
                LEFT JOIN orders o ON oi.order_id = o.id AND o.created_at > DATE_SUB(NOW(), INTERVAL ? DAY)
                WHERE p.price > 0
                GROUP BY p.id
                ORDER BY sales_count DESC
                LIMIT 20";
        try {
            $stmt = $pdo_read->prepare($sql);
            $stmt->execute([$days]);
            $data_summary['pricing_data'] = $stmt->fetchAll(PDO::FETCH_ASSOC);
        } catch (Exception $e) {
            $data_summary['pricing_data'] = [];
        }
        
        // Price distribution
        $sql2 = "SELECT 
                    CASE 
                        WHEN price < 500 THEN 'Under ฿500'
                        WHEN price < 1000 THEN '฿500-1000'
                        WHEN price < 2000 THEN '฿1000-2000'
                        WHEN price < 5000 THEN '฿2000-5000'
                        ELSE 'Over ฿5000'
                    END as price_range,
                    COUNT(*) as product_count,
                    SUM(stock) as total_stock
                FROM products
                WHERE status = 'active'
                GROUP BY price_range
                ORDER BY MIN(price)";
        $stmt2 = $pdo_read->prepare($sql2);
        $stmt2->execute();
        $data_summary['price_distribution'] = $stmt2->fetchAll(PDO::FETCH_ASSOC);
    }
    
    // INVENTORY ANALYSIS
    if ($preset == 'inventory') {
        $sql = "SELECT 
                    p.name, p.stock, p.price,
                    COUNT(DISTINCT oi.id) as orders_count,
                    SUM(oi.quantity) as total_sold,
                    p.stock / NULLIF(SUM(oi.quantity) / ?, 1) as days_of_stock
                FROM products p
                LEFT JOIN order_items oi ON p.id = oi.product_id
                LEFT JOIN orders o ON oi.order_id = o.id AND o.created_at > DATE_SUB(NOW(), INTERVAL ? DAY)
                WHERE p.status = 'active'
                GROUP BY p.id
                ORDER BY days_of_stock ASC
                LIMIT 20";
        try {
            $stmt = $pdo_read->prepare($sql);
            $stmt->execute([$days, $days]);
            $data_summary['inventory_data'] = $stmt->fetchAll(PDO::FETCH_ASSOC);
        } catch (Exception $e) {
            $data_summary['inventory_data'] = [];
        }
        
        // Low stock products
        $sql2 = "SELECT name, stock, price 
                FROM products 
                WHERE status = 'active' AND stock > 0 AND stock < 10
                ORDER BY stock ASC
                LIMIT 15";
        $stmt2 = $pdo_read->prepare($sql2);
        $stmt2->execute();
        $data_summary['low_stock'] = $stmt2->fetchAll(PDO::FETCH_ASSOC);
    }
    
    // GROWTH ANALYSIS
    if ($preset == 'growth') {
        // Revenue trend
        $sql = "SELECT 
                    DATE_FORMAT(created_at, '%d/%m') as date_label,
                    SUM(total_amount) as revenue,
                    COUNT(*) as orders
                FROM orders
                WHERE status != 'cancelled'
                AND created_at > DATE_SUB(NOW(), INTERVAL ? DAY)
                GROUP BY DATE(created_at)
                ORDER BY created_at ASC";
        $stmt = $pdo_read->prepare($sql);
        $stmt->execute([$days]);
        $data_summary['revenue_trend'] = $stmt->fetchAll(PDO::FETCH_ASSOC);
        
        // New customers
        $sql2 = "SELECT 
                    DATE_FORMAT(created_at, '%d/%m') as date_label,
                    COUNT(*) as new_customers
                FROM users
                WHERE role = 'customer'
                AND created_at > DATE_SUB(NOW(), INTERVAL ? DAY)
                GROUP BY DATE(created_at)
                ORDER BY created_at ASC";
        $stmt2 = $pdo_read->prepare($sql2);
        $stmt2->execute([$days]);
        $data_summary['customer_growth'] = $stmt2->fetchAll(PDO::FETCH_ASSOC);
        
        // Category performance
        $sql3 = "SELECT 
                    c.name_th as category,
                    COUNT(DISTINCT o.id) as orders,
                    SUM(oi.quantity * oi.price) as revenue
                FROM categories c
                JOIN products p ON c.id = p.category_id
                JOIN order_items oi ON p.id = oi.product_id
                JOIN orders o ON oi.order_id = o.id
                WHERE o.created_at > DATE_SUB(NOW(), INTERVAL ? DAY)
                GROUP BY c.id
                ORDER BY revenue DESC
                LIMIT 10";
        $stmt3 = $pdo_read->prepare($sql3);
        $stmt3->execute([$days]);
        $data_summary['category_performance'] = $stmt3->fetchAll(PDO::FETCH_ASSOC);
    }
    
    // Analytics Schema for AI
    $analytics_schema = "
    คุณคือ AI Data Analyst สำหรับ GP.Parts - แพลตฟอร์มอะไหล่มอเตอร์ไซค์
    
    ข้อมูลที่คุณมี:
    - product_views: การดูสินค้า (product_id, user_id, session_id)
    - product_clicks: การคลิกสินค้า (product_id, source_page, position, context JSON)
    - search_logs: การค้นหา (query, result_count)
    - orders: คำสั่งซื้อ (user_id, total_amount, status)
    - order_items: รายการสินค้าในออเดอร์
    - products: สินค้า (name, price, cost_price, stock, category_id)
    - users: ลูกค้า (role, created_at)
    
    วิธีตอบ:
    1. วิเคราะห์ข้อมูลที่ให้มา
    2. หา Insights ที่สำคัญ (พูดตรงๆ ไม่อ้อม)
    3. ระบุ Problems ถ้ามี
    4. แนะนำ Actions ที่ทำได้ทันที (actionable, specific)
    5. บอก Opportunities ที่มองเห็น
    
    ตอบเป็นภาษาไทย แบบสบายๆ ใช้ emoji ประกอบ
    ระยะเวลาวิเคราะห์: {$days} วันที่ผ่านมา
    ";
    
    // Preset Prompts
    $preset_prompts = [
        'trending' => "วิเคราะห์สินค้าที่กำลังมาแรง:\n\nข้อมูล:\n" . json_encode($data_summary, JSON_UNESCAPED_UNICODE) . "\n\n" .
                      "บอก:\n1. สินค้าไหนฮอตสุด\n2. ทำไมถึงมาแรง\n3. ควร promote หรือ stock เพิ่มไหม\n4. มีโอกาสอะไรบ้าง",
        
        'zero_results' => "วิเคราะห์คำค้นหาที่ไม่เจอสินค้า:\n\nข้อมูล:\n" . json_encode($data_summary, JSON_UNESCAPED_UNICODE) . "\n\n" .
                          "บอก:\n1. คำไหนน่าเพิ่มสินค้ามากที่สุด (demand สูง)\n2. คำไหนอาจพิมพ์ผิด\n3. แนะนำ keywords ที่ควรเพิ่มใน SEO\n4. โอกาสทางธุรกิจ",
        
        'ctr' => "วิเคราะห์ CTR (Click-Through Rate):\n\nข้อมูล:\n" . json_encode($data_summary, JSON_UNESCAPED_UNICODE) . "\n\n" .
                 "บอก:\n1. Source page ไหน CTR ดีสุด\n2. ทำไม CTR บาง source ต่ำ\n3. แนะนำวิธีเพิ่ม CTR\n4. ควรปรับ algorithm แสดงสินค้าอย่างไร",
        
        'dead_products' => "วิเคราะห์สินค้าที่คนดูแต่ไม่คลิก:\n\nข้อมูล:\n" . json_encode($data_summary, JSON_UNESCAPED_UNICODE) . "\n\n" .
                           "บอก:\n1. ทำไมคนดูแต่ไม่คลิก (ราคา? รูป? คำอธิบาย?)\n2. สินค้าไหนต้องปรับปรุงด่วน\n3. แนะนำวิธีแก้เฉพาะเจาะจง\n4. ควรพิจารณาลบหรือลดราคาอะไรบ้าง",
        
        'ux' => "วิเคราะห์พฤติกรรม UX:\n\nข้อมูล:\n" . json_encode($data_summary, JSON_UNESCAPED_UNICODE) . "\n\n" .
                "บอก:\n1. Mobile vs Desktop ต่างกันอย่างไร\n2. คนคลิก element ไหนบ่อยสุด\n3. แนะนำการปรับ UI/UX\n4. สิ่งที่ควรทดสอบ A/B",
        
        'funnel' => "วิเคราะห์ Conversion Funnel:\n\nข้อมูล:\n" . json_encode($data_summary, JSON_UNESCAPED_UNICODE) . "\n\n" .
                    "บอก:\n1. จุดที่คนหลุดออกเยอะสุดคือตรงไหน\n2. ทำไมคนหลุดตรงนั้น\n3. แนะนำวิธีลด drop-off แต่ละจุด\n4. เป้าหมาย conversion rate ที่ควรตั้ง",
        
        'opportunity' => "วิเคราะห์โอกาสทางธุรกิจ:\n\nข้อมูล:\n" . json_encode($data_summary, JSON_UNESCAPED_UNICODE) . "\n\n" .
                         "บอก:\n1. สินค้าอะไรที่คนต้องการแต่เราไม่มี (จากคำค้นหา)\n2. สินค้าที่ควรปรับปรุงด่วน\n3. โอกาส cross-sell/up-sell\n4. แนะนำสินค้าใหม่ที่ควรเพิ่ม",
        
        'pricing' => "วิเคราะห์กลยุทธ์ราคา:\n\nข้อมูล:\n" . json_encode($data_summary, JSON_UNESCAPED_UNICODE) . "\n\n" .
                     "บอก:\n1. สินค้าไหนราคาเหมาะสม ขายดี\n2. สินค้าไหนอาจราคาสูง/ต่ำเกินไป\n3. แนะนำการปรับราคาเฉพาะเจาะจง\n4. กลยุทธ์ promotion ที่ควรทำ",
        
        'inventory' => "วิเคราะห์ Inventory:\n\nข้อมูล:\n" . json_encode($data_summary, JSON_UNESCAPED_UNICODE) . "\n\n" .
                       "บอก:\n1. สินค้าไหนจะหมด stock เร็ว\n2. สินค้าไหนค้างสต็อก ควรลดราคา\n3. แนะนำจำนวนที่ควรสั่งเพิ่ม\n4. สินค้าที่ควรเลิกขาย",
        
        'growth' => "วิเคราะห์โอกาสเติบโต:\n\nข้อมูล:\n" . json_encode($data_summary, JSON_UNESCAPED_UNICODE) . "\n\n" .
                    "บอก:\n1. Trend รายได้เป็นอย่างไร\n2. ลูกค้าใหม่เพิ่มขึ้นไหม\n3. หมวดหมู่ไหนโตเร็วสุด\n4. แนะนำ 3 อย่างที่ควรทำเพื่อเพิ่มการเติบโต"
    ];
    
    // Build Final Prompt
    $final_prompt = $analytics_schema . "\n\n";
    
    if (!empty($preset) && isset($preset_prompts[$preset])) {
        $final_prompt .= $preset_prompts[$preset];
    } else if (!empty($user_question)) {
        // Load general data for custom questions
        $general_data = [];
        
        $stmt = $pdo_read->prepare("SELECT COUNT(*) as views FROM product_views WHERE created_at > DATE_SUB(NOW(), INTERVAL ? DAY)");
        $stmt->execute([$days]);
        $general_data['views'] = $stmt->fetchColumn();
        
        $stmt = $pdo_read->prepare("SELECT COUNT(*) as clicks FROM product_clicks WHERE created_at > DATE_SUB(NOW(), INTERVAL ? DAY)");
        $stmt->execute([$days]);
        $general_data['clicks'] = $stmt->fetchColumn();
        
        $stmt = $pdo_read->prepare("SELECT COUNT(*) as orders, SUM(total_amount) as revenue FROM orders WHERE created_at > DATE_SUB(NOW(), INTERVAL ? DAY) AND status != 'cancelled'");
        $stmt->execute([$days]);
        $order_data = $stmt->fetch(PDO::FETCH_ASSOC);
        $general_data['orders'] = $order_data['orders'];
        $general_data['revenue'] = $order_data['revenue'];
        
        $final_prompt .= "คำถาม: " . $user_question . "\n\n";
        $final_prompt .= "ข้อมูลพื้นฐาน:\n" . json_encode($general_data, JSON_UNESCAPED_UNICODE);
        $final_prompt .= "\n\nข้อมูลเพิ่มเติม:\n" . json_encode($data_summary, JSON_UNESCAPED_UNICODE);
    } else {
        throw new Exception("No question or preset provided");
    }
    
    // Call Gemini
    $contents = [
        ["role" => "user", "parts" => [["text" => $final_prompt]]]
    ];
    
    $response = callGemini($contents, $api_key, $model);
    
    if (!isset($response['candidates'][0]['content']['parts'][0]['text'])) {
        if (isset($response['error'])) {
            throw new Exception("Gemini API Error: " . $response['error']['message']);
        }
        throw new Exception("AI response invalid");
    }
    
    $ai_answer = $response['candidates'][0]['content']['parts'][0]['text'];
    
    // Auto Chart Generation
    $chart_config = null;
    
    if (!empty($data_summary)) {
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
                'options' => ['responsive' => true, 'indexAxis' => 'y']
            ];
        } elseif ($preset == 'zero_results' && isset($data_summary['zero_result_searches'])) {
            $chart_config = [
                'type' => 'bar',
                'data' => [
                    'labels' => array_column(array_slice($data_summary['zero_result_searches'], 0, 10), 'query'),
                    'datasets' => [[
                        'label' => 'Search Count',
                        'data' => array_column(array_slice($data_summary['zero_result_searches'], 0, 10), 'search_count'),
                        'backgroundColor' => '#f59e0b'
                    ]]
                ],
                'options' => ['responsive' => true, 'indexAxis' => 'y']
            ];
        } elseif ($preset == 'growth' && isset($data_summary['revenue_trend'])) {
            $chart_config = [
                'type' => 'line',
                'data' => [
                    'labels' => array_column($data_summary['revenue_trend'], 'date_label'),
                    'datasets' => [[
                        'label' => 'Revenue',
                        'data' => array_column($data_summary['revenue_trend'], 'revenue'),
                        'borderColor' => '#10b981',
                        'fill' => false,
                        'tension' => 0.4
                    ]]
                ],
                'options' => ['responsive' => true]
            ];
        }
    }
    
    // Save to Cache
    try {
        $cache_insert = $pdo->prepare("INSERT INTO analytics_ai_cache 
                                      (cache_key, preset, data_type, days, question, answer, chart_config, created_at)
                                      VALUES (?, ?, ?, ?, ?, ?, ?, NOW())");
        $cache_insert->execute([
            $cache_key, $preset, $data_type, $days, $user_question, $ai_answer,
            $chart_config ? json_encode($chart_config) : null
        ]);
    } catch (Exception $e) {}
    
    // Log Usage
    try {
        $tokens_used = $response['usageMetadata']['totalTokenCount'] ?? 0;
        $log_stmt = $pdo->prepare("INSERT INTO analytics_ai_logs 
                                   (admin_id, preset, data_type, days, question, answer, tokens_used, ip_address, created_at)
                                   VALUES (?, ?, ?, ?, ?, ?, ?, ?, NOW())");
        $log_stmt->execute([
            $_SESSION['admin_id'], $preset, $data_type, $days, $user_question, $ai_answer,
            $tokens_used, $_SERVER['REMOTE_ADDR'] ?? 'unknown'
        ]);
    } catch (Exception $e) {}
    
    // Return Response
    ob_clean();
    echo json_encode([
        'success' => true,
        'answer' => $ai_answer,
        'chart_config' => $chart_config,
        'mode' => 'ai',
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

// Gemini API Call Function
function callGemini($contents, $apiKey, $model, $maxRetries = 3) {
    $url = "https://generativelanguage.googleapis.com/v1beta/models/{$model}:generateContent?key=" . $apiKey;
    $payload = json_encode(["contents" => $contents, "generationConfig" => ["temperature" => 0.3]]);
    
    for ($retry = 0; $retry <= $maxRetries; $retry++) {
        if ($retry > 0) {
            sleep(pow(2, $retry));
        }
        
        $ch = curl_init($url);
        curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
        curl_setopt($ch, CURLOPT_POST, true);
        curl_setopt($ch, CURLOPT_POSTFIELDS, $payload);
        curl_setopt($ch, CURLOPT_HTTPHEADER, ['Content-Type: application/json']);
        curl_setopt($ch, CURLOPT_SSL_VERIFYPEER, false);
        curl_setopt($ch, CURLOPT_TIMEOUT, 60);
        $res = curl_exec($ch);
        $httpCode = curl_getinfo($ch, CURLINFO_HTTP_CODE);
        if (curl_errno($ch)) throw new Exception("Curl Error: " . curl_error($ch));
        curl_close($ch);
        
        if ($httpCode !== 429 && $httpCode !== 503) {
            break;
        }
    }
    
    $decoded = json_decode($res, true);
    
    if ($httpCode === 429) {
        throw new Exception("AI กำลังถูกใช้งานหนัก กรุณารอสักครู่");
    }
    
    return $decoded;
}
