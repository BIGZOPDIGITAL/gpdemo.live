<?php
/**
 * GP.Parts - Click Analytics API
 * Track when user clicks on search result
 */

header('Content-Type: application/json; charset=utf-8');
header('Access-Control-Allow-Origin: *');

require_once '../config/database.php';

// Only accept POST
if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    http_response_code(405);
    echo json_encode(['success' => false, 'message' => 'Method not allowed']);
    exit;
}

// Get POST data
$input = json_decode(file_get_contents('php://input'), true);

$searchId = isset($input['search_id']) ? (int)$input['search_id'] : null;
$productId = isset($input['product_id']) ? (int)$input['product_id'] : null;
$position = isset($input['position']) ? (int)$input['position'] : null;
$query = isset($input['query']) ? trim($input['query']) : '';

// Validate
if (!$productId) {
    echo json_encode(['success' => false, 'message' => 'Product ID required']);
    exit;
}

try {
    $ip = $_SERVER['REMOTE_ADDR'] ?? 'unknown';
    $sessionId = session_id() ?: 'no-session';
    
    $stmt = $pdo->prepare("
        INSERT INTO search_clicks (search_log_id, product_id, position, query, ip_address, session_id) 
        VALUES (?, ?, ?, ?, ?, ?)
    ");
    $stmt->execute([$searchId, $productId, $position, $query, $ip, $sessionId]);
    
    echo json_encode([
        'success' => true,
        'message' => 'Click tracked'
    ]);
    
} catch (PDOException $e) {
    // Silently fail - don't break user experience
    echo json_encode([
        'success' => false,
        'message' => 'Could not track click'
    ]);
}
