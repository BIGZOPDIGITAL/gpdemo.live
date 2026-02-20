<?php
// admin/index.php
session_start();
if (!isset($_SESSION['admin_logged_in']) && !isset($_SESSION['admin_id'])) {
    header("Location: login.php");
    exit();
}
header("Location: modules/dashboard/index.php");
exit();