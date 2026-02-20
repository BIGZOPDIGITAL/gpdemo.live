<?php
require_once '../../../config/database.php';
require_once '../../includes/functions.php';

// แก้ไขการเช็ค Login ให้ตรงกับระบบ
if (!isset($_SESSION['admin_logged_in'])) { 
    echo json_encode(['status' => 'error', 'message' => 'Unauthorized']);
    exit(); 
}

$action = $_POST['action'] ?? '';

if ($action === 'create') {
    $stmt = $pdo->prepare("INSERT INTO warehouse_locations (zone, shelf, bin, status) VALUES (?, ?, ?, ?)");
    $stmt->execute([$_POST['zone'], $_POST['shelf'], $_POST['bin'], $_POST['status']]);
    header('Location: index.php');
    exit;
}

if ($action === 'update') {
    $stmt = $pdo->prepare("UPDATE warehouse_locations SET zone=?, shelf=?, bin=?, status=? WHERE id=?");
    $stmt->execute([$_POST['zone'], $_POST['shelf'], $_POST['bin'], $_POST['status'], $_POST['id']]);
    header('Location: index.php');
    exit;
}

if ($action === 'delete') {
    $id = (int)$_POST['id'];
    $stmt = $pdo->prepare("DELETE FROM warehouse_locations WHERE id=?");
    $stmt->execute([$id]);
    echo json_encode(['status' => 'success']);
    exit;
}