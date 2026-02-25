<?php
// admin/modules/login_logs/export.php - Export Login Logs เป็น CSV
session_start();
require_once '../../../config/database.php';

if (!isset($_SESSION['admin_logged_in'])) {
    header("Location: ../../login.php");
    exit();
}

// ตัวกรองเดียวกับ index (จาก GET)
$filter_type = isset($_GET['type']) && in_array($_GET['type'], ['admin', 'user'], true) ? $_GET['type'] : '';
$filter_date_from = isset($_GET['date_from']) ? trim($_GET['date_from']) : '';
$filter_date_to = isset($_GET['date_to']) ? trim($_GET['date_to']) : '';
$filter_search = isset($_GET['search']) ? trim($_GET['search']) : '';

$where = [];
$params = [];
if ($filter_type !== '') {
    $where[] = "login_type = ?";
    $params[] = $filter_type;
}
if ($filter_date_from !== '') {
    $where[] = "DATE(created_at) >= ?";
    $params[] = $filter_date_from;
}
if ($filter_date_to !== '') {
    $where[] = "DATE(created_at) <= ?";
    $params[] = $filter_date_to;
}
if ($filter_search !== '') {
    $where[] = "(identifier LIKE ? OR ip_address LIKE ?)";
    $params[] = '%' . $filter_search . '%';
    $params[] = '%' . $filter_search . '%';
}
$where_sql = count($where) ? 'WHERE ' . implode(' AND ', $where) : '';

$method_labels = ['form' => 'ฟอร์ม', 'google' => 'Google', 'line' => 'LINE'];
$type_labels = ['admin' => 'Admin', 'user' => 'ลูกค้า'];

$sql = "SELECT * FROM login_logs $where_sql ORDER BY created_at DESC LIMIT 50000";
try {
    $stmt = $pdo->prepare($sql);
    $stmt->execute($params);
    $rows = $stmt->fetchAll(PDO::FETCH_ASSOC);
} catch (PDOException $e) {
    $rows = [];
}

$filename = 'login_logs_' . date('Ymd_His') . '.csv';
header('Content-Type: text/csv; charset=UTF-8');
header('Content-Disposition: attachment; filename="' . $filename . '"');
header('Pragma: no-cache');
header('Expires: 0');

$out = fopen('php://output', 'w');
// BOM สำหรับ Excel ให้อ่านภาษาไทยได้
fprintf($out, "\xEF\xBB\xBF");

$headers = ['วันเวลา', 'ประเภท', 'ตัวระบุ', 'IP', 'เบราว์เซอร์', 'แพลตฟอร์ม', 'วิธีเข้า', 'User-Agent'];
fputcsv($out, $headers);

foreach ($rows as $row) {
    $type_label = $type_labels[$row['login_type']] ?? $row['login_type'];
    $method_label = $method_labels[$row['login_method']] ?? $row['login_method'];
    fputcsv($out, [
        date('Y-m-d H:i:s', strtotime($row['created_at'])),
        $type_label,
        $row['identifier'] ?? '',
        $row['ip_address'] ?? '',
        $row['browser'] ?? '',
        $row['platform'] ?? '',
        $method_label,
        $row['user_agent'] ?? '',
    ]);
}
fclose($out);
exit();
