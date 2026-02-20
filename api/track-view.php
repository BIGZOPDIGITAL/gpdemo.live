<?php
/**
 * GP.Parts - Track Product View API
 * Endpoint: POST /api/track-view.php
 */
session_start();
header('Content-Type: application/json');

require_once '../config/database.php';

// Allow CORS
header('Access-Control-Allow-Origin: *');
header('Access-Control-Allow-Methods: POST');
header('Access-Control-Allow-Headers: Content-Type');

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    http_response_code(405);
    echo json_encode(['success' => false, 'message' => 'Method not allowed']);
    exit;
}

try {
    $input = json_decode(file_get_contents('php://input'), true);
    $product_id = (int)($input['product_id'] ?? 0);
    
    if ($product_id <= 0) {
        throw new Exception('Invalid product ID');
    }
    
    // เก็บข้อมูล
    $user_id = isset($_SESSION['user_id']) ? (int)$_SESSION['user_id'] : null;
    $session_id = session_id();
    $ip_address = $_SERVER['REMOTE_ADDR'] ?? null;
    $user_agent = $_SERVER['HTTP_USER_AGENT'] ?? null;
    $referer = $_SERVER['HTTP_REFERER'] ?? null;
    
    // ตรวจสอบว่าเคย view ไปแล้วหรือยัง (ภายใน 30 นาที)
    $check_stmt = $pdo->prepare("SELECT id FROM product_views 
                                  WHERE product_id = ? 
                                  AND (user_id = ? OR session_id = ?)
                                  AND created_at > DATE_SUB(NOW(), INTERVAL 30 MINUTE)
                                  LIMIT 1");
    $check_stmt->execute([$product_id, $user_id, $session_id]);
    
    if ($check_stmt->fetch()) {
        // เคย view ไปแล้ว ไม่นับซ้ำ
        echo json_encode([
            'success' => true,
            'message' => 'Already viewed (within 30 min)',
            'duplicate' => true
        ]);
        exit;
    }
    
    // บันทึก view
    $stmt = $pdo->prepare("INSERT INTO product_views 
                          (product_id, user_id, session_id, ip_address, user_agent, referer)
                          VALUES (?, ?, ?, ?, ?, ?)");
    $stmt->execute([
        $product_id,
        $user_id,
        $session_id,
        $ip_address,
        $user_agent,
        $referer
    ]);
    
    // อัพเดท counter ในตาราง products
    $update_stmt = $pdo->prepare("UPDATE products 
                                   SET view_count = view_count + 1 
                                   WHERE id = ?");
    $update_stmt->execute([$product_id]);
    
    // ดึงจำนวน view ปัจจุบัน
    $count_stmt = $pdo->prepare("SELECT view_count FROM products WHERE id = ?");
    $count_stmt->execute([$product_id]);
    $view_count = $count_stmt->fetchColumn();
    
    echo json_encode([
        'success' => true,
        'message' => 'View tracked successfully',
        'view_count' => (int)$view_count
    ]);
    
} catch (Exception $e) {
    http_response_code(500);
    echo json_encode([
        'success' => false,
        'message' => 'Error: ' . $e->getMessage()
    ]);
}