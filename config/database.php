<?php
// config/database.php
require_once __DIR__ . '/config.php';

try {
    $dsn = "mysql:host=" . DB_HOST . ";dbname=" . DB_NAME . ";charset=" . DB_CHARSET;
    $options = [
        PDO::ATTR_ERRMODE            => PDO::ERRMODE_EXCEPTION, // แจ้ง Error เป็น Exception
        PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,      // ดึงข้อมูลเป็น Array เสมอ
        PDO::ATTR_EMULATE_PREPARES   => false,                 // ป้องกัน SQL Injection ได้จริง
    ];

    $pdo = new PDO($dsn, DB_USER, DB_PASS, $options);

} catch (\PDOException $e) {
    // กรณีเชื่อมต่อไม่ได้ ให้หยุดทำงานและแจ้ง Error
    die("Database Connection Failed: " . $e->getMessage());
}
?>