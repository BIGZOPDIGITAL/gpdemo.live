-- ============================================================
-- GP.Parts - Product Click Analytics Table
-- Designed for AI/ML Analysis
-- ============================================================

-- Product Clicks Table (เก็บทุก click บน product)
CREATE TABLE IF NOT EXISTS `product_clicks` (
    `id` int(11) NOT NULL AUTO_INCREMENT,
    `product_id` int(11) NOT NULL COMMENT 'สินค้าที่ถูกคลิก',
    `source_page` varchar(50) NOT NULL COMMENT 'หน้าที่คลิก: index, marketplace, category, brand, search, recommended, new_arrivals, related',
    `position` int(11) DEFAULT NULL COMMENT 'ตำแหน่งใน grid (1, 2, 3...)',
    `context` JSON DEFAULT NULL COMMENT 'ข้อมูล context สำหรับ AI analysis',
    `user_id` int(11) DEFAULT NULL COMMENT 'User ID (ถ้า login)',
    `session_id` varchar(100) DEFAULT NULL,
    `ip_address` varchar(45) DEFAULT NULL,
    `user_agent` varchar(500) DEFAULT NULL,
    `referer` varchar(500) DEFAULT NULL,
    `created_at` datetime DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (`id`),
    KEY `idx_product` (`product_id`),
    KEY `idx_source` (`source_page`),
    KEY `idx_user` (`user_id`),
    KEY `idx_session` (`session_id`),
    KEY `idx_created` (`created_at`),
    KEY `idx_product_source` (`product_id`, `source_page`),
    KEY `idx_created_source` (`created_at`, `source_page`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ============================================================
-- CONTEXT JSON STRUCTURE (สำหรับ AI)
-- ============================================================
-- {
--     "search_query": "ohlins",           // คำค้นหา (ถ้ามี)
--     "category_id": 2,                   // หมวดหมู่ที่ filter
--     "category_name": "ช่วงล่าง",
--     "brand_id": 2,                      // แบรนด์ที่ filter
--     "brand_name": "Ohlins",
--     "condition_filter": "used",         // new/used/null
--     "price_min": 5000,                  // ช่วงราคาที่ filter
--     "price_max": 20000,
--     "sort": "price_low",                // การเรียงลำดับ
--     "page": 1,                          // หน้าที่อยู่
--     "total_results": 45,                // จำนวนผลลัพธ์ทั้งหมด
--     "viewport_width": 1920,             // ขนาดหน้าจอ
--     "is_mobile": false,                 // อุปกรณ์
--     "click_element": "image",           // คลิกที่อะไร: image, title, card, cart_button
--     "time_on_page": 15.5,               // อยู่หน้านี้กี่วินาทีก่อนคลิก
--     "scroll_depth": 45                  // scroll ไปกี่ % ก่อนคลิก
-- }

-- ============================================================
-- AI-READY QUERIES (พร้อมใช้งานกับ AI/ML)
-- ============================================================

-- 1. สินค้ายอดนิยม (Click-through Rate by Product)
-- SELECT 
--     p.id,
--     p.name,
--     p.price,
--     COUNT(pc.id) as click_count,
--     COUNT(DISTINCT pc.session_id) as unique_sessions
-- FROM products p
-- LEFT JOIN product_clicks pc ON pc.product_id = p.id 
--     AND pc.created_at > DATE_SUB(NOW(), INTERVAL 30 DAY)
-- WHERE p.status = 'active'
-- GROUP BY p.id
-- ORDER BY click_count DESC
-- LIMIT 50;

-- 2. Position Bias Analysis (ตำแหน่งไหนถูกคลิกมากสุด)
-- SELECT 
--     position,
--     COUNT(*) as clicks,
--     COUNT(DISTINCT product_id) as unique_products,
--     ROUND(COUNT(*) / (SELECT COUNT(*) FROM product_clicks WHERE position IS NOT NULL) * 100, 2) as click_share_percent
-- FROM product_clicks
-- WHERE position IS NOT NULL
--     AND created_at > DATE_SUB(NOW(), INTERVAL 30 DAY)
-- GROUP BY position
-- ORDER BY position;

-- 3. Search Query → Product Click (คำค้นหาไหน นำไปสู่ click อะไร)
-- SELECT 
--     JSON_UNQUOTE(JSON_EXTRACT(context, '$.search_query')) as search_query,
--     p.name as product_name,
--     COUNT(*) as clicks
-- FROM product_clicks pc
-- JOIN products p ON p.id = pc.product_id
-- WHERE JSON_EXTRACT(context, '$.search_query') IS NOT NULL
--     AND pc.created_at > DATE_SUB(NOW(), INTERVAL 30 DAY)
-- GROUP BY JSON_EXTRACT(context, '$.search_query'), pc.product_id
-- ORDER BY clicks DESC
-- LIMIT 100;

-- 4. Category Performance (หมวดหมู่ไหน engage ดี)
-- SELECT 
--     JSON_UNQUOTE(JSON_EXTRACT(context, '$.category_name')) as category,
--     COUNT(*) as total_clicks,
--     COUNT(DISTINCT session_id) as unique_sessions,
--     ROUND(AVG(position), 1) as avg_click_position
-- FROM product_clicks
-- WHERE JSON_EXTRACT(context, '$.category_id') IS NOT NULL
--     AND created_at > DATE_SUB(NOW(), INTERVAL 30 DAY)
-- GROUP BY JSON_EXTRACT(context, '$.category_id')
-- ORDER BY total_clicks DESC;

-- 5. Click Element Analysis (คลิกที่รูป vs หัวข้อ vs ปุ่ม)
-- SELECT 
--     JSON_UNQUOTE(JSON_EXTRACT(context, '$.click_element')) as click_element,
--     COUNT(*) as clicks,
--     ROUND(COUNT(*) / (SELECT COUNT(*) FROM product_clicks) * 100, 2) as percentage
-- FROM product_clicks
-- WHERE JSON_EXTRACT(context, '$.click_element') IS NOT NULL
--     AND created_at > DATE_SUB(NOW(), INTERVAL 30 DAY)
-- GROUP BY JSON_EXTRACT(context, '$.click_element')
-- ORDER BY clicks DESC;

-- 6. Mobile vs Desktop Behavior
-- SELECT 
--     CASE WHEN JSON_EXTRACT(context, '$.is_mobile') = true THEN 'Mobile' ELSE 'Desktop' END as device,
--     COUNT(*) as clicks,
--     ROUND(AVG(JSON_EXTRACT(context, '$.time_on_page')), 1) as avg_time_before_click,
--     ROUND(AVG(JSON_EXTRACT(context, '$.scroll_depth')), 1) as avg_scroll_depth,
--     ROUND(AVG(position), 1) as avg_click_position
-- FROM product_clicks
-- WHERE created_at > DATE_SUB(NOW(), INTERVAL 30 DAY)
-- GROUP BY JSON_EXTRACT(context, '$.is_mobile');

-- 7. Time-based Click Patterns (ช่วงเวลาไหนคลิกเยอะ)
-- SELECT 
--     HOUR(created_at) as hour_of_day,
--     DAYNAME(created_at) as day_of_week,
--     COUNT(*) as clicks
-- FROM product_clicks
-- WHERE created_at > DATE_SUB(NOW(), INTERVAL 30 DAY)
-- GROUP BY HOUR(created_at), DAYOFWEEK(created_at)
-- ORDER BY clicks DESC;

-- 8. User Journey (Session Click Sequence)
-- SELECT 
--     session_id,
--     GROUP_CONCAT(
--         CONCAT(source_page, ':', product_id) 
--         ORDER BY created_at 
--         SEPARATOR ' → '
--     ) as click_journey,
--     COUNT(*) as clicks_in_session,
--     TIMESTAMPDIFF(MINUTE, MIN(created_at), MAX(created_at)) as session_duration_minutes
-- FROM product_clicks
-- WHERE created_at > DATE_SUB(NOW(), INTERVAL 7 DAY)
-- GROUP BY session_id
-- HAVING clicks_in_session > 1
-- ORDER BY clicks_in_session DESC
-- LIMIT 100;

-- 9. Price Range vs Click Rate (ช่วงราคาไหนขายดี)
-- SELECT 
--     CASE 
--         WHEN p.price < 5000 THEN '0-5K'
--         WHEN p.price < 10000 THEN '5K-10K'
--         WHEN p.price < 20000 THEN '10K-20K'
--         WHEN p.price < 50000 THEN '20K-50K'
--         ELSE '50K+'
--     END as price_range,
--     COUNT(*) as clicks,
--     COUNT(DISTINCT pc.product_id) as unique_products
-- FROM product_clicks pc
-- JOIN products p ON p.id = pc.product_id
-- WHERE pc.created_at > DATE_SUB(NOW(), INTERVAL 30 DAY)
-- GROUP BY price_range
-- ORDER BY FIELD(price_range, '0-5K', '5K-10K', '10K-20K', '20K-50K', '50K+');

-- 10. Source Page Effectiveness (หน้าไหน convert ดี)
-- SELECT 
--     source_page,
--     COUNT(*) as total_clicks,
--     COUNT(DISTINCT product_id) as unique_products_clicked,
--     COUNT(DISTINCT session_id) as unique_sessions,
--     ROUND(AVG(position), 1) as avg_position_clicked
-- FROM product_clicks
-- WHERE created_at > DATE_SUB(NOW(), INTERVAL 30 DAY)
-- GROUP BY source_page
-- ORDER BY total_clicks DESC;

-- ============================================================
-- DATA EXPORT FOR AI/ML TRAINING
-- ============================================================

-- Export click data with product features for ML
-- SELECT 
--     pc.id as click_id,
--     pc.product_id,
--     p.name as product_name,
--     p.price,
--     p.condition_type,
--     p.condition_percent,
--     p.is_verified,
--     c.name_th as category,
--     b.name as brand,
--     pc.source_page,
--     pc.position,
--     pc.context,
--     pc.created_at,
--     HOUR(pc.created_at) as hour,
--     DAYOFWEEK(pc.created_at) as day_of_week
-- FROM product_clicks pc
-- JOIN products p ON p.id = pc.product_id
-- LEFT JOIN categories c ON c.id = p.category_id
-- LEFT JOIN brands b ON b.id = p.brand_id
-- WHERE pc.created_at > DATE_SUB(NOW(), INTERVAL 90 DAY)
-- INTO OUTFILE '/tmp/click_data_for_ml.csv'
-- FIELDS TERMINATED BY ',' 
-- ENCLOSED BY '"' 
-- LINES TERMINATED BY '\n';

-- ============================================================
-- CLEANUP (รันทุกวัน)
-- ============================================================
-- DELETE FROM product_clicks WHERE created_at < DATE_SUB(NOW(), INTERVAL 180 DAY);
