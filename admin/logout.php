<?php
session_start();
// ล้าง Session ทั้งหมด
session_unset();
session_destroy();

// ส่งกลับหน้า Login
header("Location: login.php");
exit();
?>