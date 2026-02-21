<?php
/**
 * GP.Parts — Send Product Inquiry Message
 * ส่งข้อความสอบถามสินค้า (Pre-purchase Chat)
 * 
 * ⚠️ REQUIRED LOGIN
 */
session_start();
require_once '../config/database.php';
require_once '../includes/functions.php';

header('Content-Type: application/json');

// ══════════════════════════════════════════════════════════════
// AUTHENTICATION CHECK (บังคับ Login)
// ══════════════════════════════════════════════════════════════
if (!isset($_SESSION['user_id'])) {
    echo json_encode(['success' => false, 'message' => 'กรุณาเข้าสู่ระบบก่อนแชท', 'require_login' => true]);
    exit();
}

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    echo json_encode(['success' => false, 'message' => 'Invalid request method']);
    exit();
}

$user_id    = (int)$_SESSION['user_id'];
$session_id = session_id();
$product_id = (int)($_POST['product_id'] ?? 0);
$message    = trim($_POST['message'] ?? '');

if (!verify_csrf_token($_POST['csrf_token'] ?? '')) {
    echo json_encode(['success' => false, 'message' => 'เซสชันหมดอายุ กรุณารีเฟรชหน้า']);
    exit();
}

if (!$product_id || empty($message)) {
    echo json_encode(['success' => false, 'message' => 'Missing required fields']);
    exit();
}

// ตรวจสอบว่า Product มีอยู่จริง
$stmt_chk = $pdo->prepare("SELECT id FROM products WHERE id = ? AND status = 'active'");
$stmt_chk->execute([$product_id]);
if (!$stmt_chk->fetch()) {
    echo json_encode(['success' => false, 'message' => 'Product not found']);
    exit();
}

try {
    // บันทึกข้อความ (User Only)
    $stmt = $pdo->prepare("
        INSERT INTO product_inquiries 
        (product_id, user_id, session_id, sender_type, message, is_read, created_at) 
        VALUES (?, ?, ?, 'user', ?, 0, NOW())
    ");
    
    $stmt->execute([$product_id, $user_id, $session_id, $message]);
    
    echo json_encode([
        'success' => true,
        'message' => 'ส่งข้อความสำเร็จ'
    ]);
    
} catch (PDOException $e) {
    echo json_encode([
        'success' => false,
        'message' => 'เกิดข้อผิดพลาด: ' . $e->getMessage()
    ]);
}