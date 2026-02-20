-- ============================================================
-- GP.Parts - Search Analytics & Rate Limiting Tables
-- ============================================================

-- 1. Rate Limiting Table (ป้องกัน spam)
CREATE TABLE IF NOT EXISTS `search_rate_limits` (
    `id` int(11) NOT NULL AUTO_INCREMENT,
    `ip_address` varchar(45) NOT NULL,
    `created_at` datetime DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (`id`),
    KEY `idx_ip_created` (`ip_address`, `created_at`),
    KEY `idx_created` (`created_at`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 2. Search Logs Table (เก็บประวัติการค้นหา)
CREATE TABLE IF NOT EXISTS `search_logs` (
    `id` int(11) NOT NULL AUTO_INCREMENT,
    `query` varchar(100) NOT NULL COMMENT 'คำที่ค้นหา',
    `result_count` int(11) DEFAULT 0 COMMENT 'จำนวนผลลัพธ์ที่พบ',
    `ip_address` varchar(45) DEFAULT NULL,
    `user_agent` varchar(255) DEFAULT NULL,
    `session_id` varchar(100) DEFAULT NULL,
    `user_id` int(11) DEFAULT NULL COMMENT 'ถ้า login อยู่',
    `created_at` datetime DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (`id`),
    KEY `idx_query` (`query`),
    KEY `idx_created` (`created_at`),
    KEY `idx_user` (`user_id`),
    KEY `idx_result_count` (`result_count`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 3. Search Clicks Table (เก็บว่าคลิกสินค้าอะไรจากการค้นหา)
CREATE TABLE IF NOT EXISTS `search_clicks` (
    `id` int(11) NOT NULL AUTO_INCREMENT,
    `search_log_id` int(11) DEFAULT NULL COMMENT 'FK to search_logs',
    `product_id` int(11) NOT NULL COMMENT 'สินค้าที่คลิก',
    `position` int(11) DEFAULT NULL COMMENT 'ตำแหน่งในผลการค้นหา (1, 2, 3...)',
    `query` varchar(100) DEFAULT NULL COMMENT 'คำค้นหา (duplicate เพื่อง่ายต่อการ query)',
    `ip_address` varchar(45) DEFAULT NULL,
    `session_id` varchar(100) DEFAULT NULL,
    `created_at` datetime DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (`id`),
    KEY `idx_search_log` (`search_log_id`),
    KEY `idx_product` (`product_id`),
    KEY `idx_query` (`query`),
    KEY `idx_created` (`created_at`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ============================================================
-- USEFUL QUERIES FOR ANALYTICS
-- ============================================================

-- Top 10 คำค้นหายอดนิยม (7 วันล่าสุด)
-- SELECT query, COUNT(*) as search_count 
-- FROM search_logs 
-- WHERE created_at > DATE_SUB(NOW(), INTERVAL 7 DAY)
-- GROUP BY query 
-- ORDER BY search_count DESC 
-- LIMIT 10;

-- คำค้นหาที่ไม่พบผลลัพธ์ (ควรเพิ่มสินค้า)
-- SELECT query, COUNT(*) as search_count 
-- FROM search_logs 
-- WHERE result_count = 0 
-- AND created_at > DATE_SUB(NOW(), INTERVAL 30 DAY)
-- GROUP BY query 
-- ORDER BY search_count DESC 
-- LIMIT 20;

-- สินค้าที่ถูกคลิกมากที่สุดจากการค้นหา
-- SELECT p.name, sc.product_id, COUNT(*) as click_count
-- FROM search_clicks sc
-- JOIN products p ON p.id = sc.product_id
-- WHERE sc.created_at > DATE_SUB(NOW(), INTERVAL 30 DAY)
-- GROUP BY sc.product_id
-- ORDER BY click_count DESC
-- LIMIT 20;

-- Click-through rate ต่อ query
-- SELECT 
--     sl.query,
--     COUNT(DISTINCT sl.id) as searches,
--     COUNT(sc.id) as clicks,
--     ROUND(COUNT(sc.id) / COUNT(DISTINCT sl.id) * 100, 2) as ctr_percent
-- FROM search_logs sl
-- LEFT JOIN search_clicks sc ON sc.search_log_id = sl.id
-- WHERE sl.created_at > DATE_SUB(NOW(), INTERVAL 30 DAY)
-- GROUP BY sl.query
-- HAVING searches > 10
-- ORDER BY ctr_percent DESC;

-- ============================================================
-- CLEANUP CRONJOB (รันทุกวัน - ลบ data เก่า)
-- ============================================================
-- DELETE FROM search_rate_limits WHERE created_at < DATE_SUB(NOW(), INTERVAL 1 HOUR);
-- DELETE FROM search_logs WHERE created_at < DATE_SUB(NOW(), INTERVAL 90 DAY);
-- DELETE FROM search_clicks WHERE created_at < DATE_SUB(NOW(), INTERVAL 90 DAY);
