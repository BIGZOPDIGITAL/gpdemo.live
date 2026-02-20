<?php
/**
 * GP.Parts — Get Product Inquiry Messages
 * ดึงข้อความสอบถามสินค้า (Pre-purchase Chat)
 * 
 * ⚠️ REQUIRED LOGIN
 */
session_start();
require_once '../config/database.php';

header('Content-Type: application/json');

// ══════════════════════════════════════════════════════════════
// AUTHENTICATION CHECK (บังคับ Login)
// ══════════════════════════════════════════════════════════════
if (!isset($_SESSION['user_id'])) {
    echo json_encode(['success' => false, 'message' => 'กรุณาเข้าสู่ระบบก่อนแชท', 'require_login' => true]);
    exit();
}

if ($_SERVER['REQUEST_METHOD'] !== 'GET') {
    echo json_encode(['success' => false, 'message' => 'Invalid request method']);
    exit();
}

$user_id    = (int)$_SESSION['user_id'];
$product_id = (int)($_GET['product_id'] ?? 0);

if (!$product_id) {
    echo json_encode(['success' => false, 'message' => 'Missing product ID']);
    exit();
}

try {
    // ดึงข้อความของ User คนนี้เท่านั้น
    $stmt = $pdo->prepare("SELECT * FROM product_inquiries 
                           WHERE product_id = ? AND user_id = ?
                           ORDER BY created_at ASC");
    $stmt->execute([$product_id, $user_id]);
    $messages = $stmt->fetchAll(PDO::FETCH_ASSOC);
    
    // Mark admin messages as read
    $pdo->prepare("UPDATE product_inquiries SET is_read = 1 
                   WHERE product_id = ? AND user_id = ?
                   AND sender_type = 'admin' AND is_read = 0")
        ->execute([$product_id, $user_id]);
    
    // Format data
    $data = [];
    foreach ($messages as $msg) {
        $data[] = [
            'id'         => $msg['id'],
            'message'    => nl2br(htmlspecialchars($msg['message'])),
            'time'       => date('H:i', strtotime($msg['created_at'])),
            'date'       => date('d/m/Y', strtotime($msg['created_at'])),
            'is_admin'   => ($msg['sender_type'] === 'admin'),
            'is_me'      => ($msg['sender_type'] === 'user'),
        ];
    }
    
    echo json_encode([
        'success' => true,
        'data' => $data
    ]);
    
} catch (PDOException $e) {
    echo json_encode([
        'success' => false,
        'message' => 'เกิดข้อผิดพลาด: ' . $e->getMessage()
    ]);
}