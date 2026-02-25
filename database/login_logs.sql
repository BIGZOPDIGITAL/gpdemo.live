-- =====================================================
-- GP.Parts - Login Logs (Admin + User)
-- เก็บ log การเข้าสู่ระบบ: ใคร เข้าเมื่อไหร่ เบราว์เซอร์อะไร IP อะไร
-- รันครั้งเดียวใน DB หลัก (ที่เก็บ admins / users)
-- =====================================================

CREATE TABLE IF NOT EXISTS `login_logs` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `login_type` enum('admin','user') NOT NULL COMMENT 'admin = หลังบ้าน, user = ลูกค้า',
  `user_id` int(11) NOT NULL COMMENT 'id จากตาราง admins หรือ users',
  `identifier` varchar(255) DEFAULT NULL COMMENT 'username หรือ email สำหรับแสดง',
  `ip_address` varchar(45) DEFAULT NULL COMMENT 'IPv4 หรือ IPv6',
  `user_agent` varchar(500) DEFAULT NULL COMMENT 'User-Agent string เต็ม',
  `browser` varchar(100) DEFAULT NULL COMMENT 'ชื่อเบราว์เซอร์ที่ parse ได้',
  `platform` varchar(80) DEFAULT NULL COMMENT 'OS/Platform เช่น Windows, iPhone',
  `login_method` varchar(30) DEFAULT 'form' COMMENT 'form, google, line',
  `created_at` datetime NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  KEY `idx_login_type` (`login_type`),
  KEY `idx_user_id` (`user_id`),
  KEY `idx_created_at` (`created_at`),
  KEY `idx_ip` (`ip_address`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci COMMENT='Log การ Login ของ Admin และ User';
