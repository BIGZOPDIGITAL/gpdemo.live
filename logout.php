<?php
session_start();
require_once 'config/config.php';

// ล้างค่า Session ทั้งหมด (User Data, Cart, etc.)
session_unset();

// ทำลาย Session ทิ้ง
session_destroy();

// ส่งกลับไปหน้าแรกพร้อมพารามิเตอร์ (เผื่ออยากแสดงข้อความแจ้งเตือน)
header("Location: index.php?msg=logged_out");
exit();
?>