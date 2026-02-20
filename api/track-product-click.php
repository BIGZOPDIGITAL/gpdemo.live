<?php
/**
 * GP.Parts - Product Click Analytics API
 * Track when user clicks on product from grid/listing
 * Designed for AI analysis in the future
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

$productId = isset($input['product_id']) ? (int)$input['product_id'] : null;
$sourcePage = isset($input['source_page']) ? trim($input['source_page']) : 'unknown';
$position = isset($input['position']) ? (int)$input['position'] : null;

// Context data for AI analysis
$context = [
    'search_query' => $input['search_query'] ?? null,
    'category_id' => $input['category_id'] ?? null,
    'category_name' => $input['category_name'] ?? null,
    'brand_id' => $input['brand_id'] ?? null,
    'brand_name' => $input['brand_name'] ?? null,
    'condition_filter' => $input['condition_filter'] ?? null,
    'price_min' => $input['price_min'] ?? null,
    'price_max' => $input['price_max'] ?? null,
    'sort' => $input['sort'] ?? null,
    'page' => $input['page'] ?? 1,
    'total_results' => $input['total_results'] ?? null,
    'viewport_width' => $input['viewport_width'] ?? null,
    'is_mobile' => $input['is_mobile'] ?? false,
    'click_element' => $input['click_element'] ?? 'unknown', // image, title, card, cart_button
    'time_on_page' => $input['time_on_page'] ?? null, // seconds before click
    'scroll_depth' => $input['scroll_depth'] ?? null, // % scrolled before click
];

// Validate
if (!$productId) {
    echo json_encode(['success' => false, 'message' => 'Product ID required']);
    exit;
}

// Validate source_page
$allowed_sources = ['index', 'marketplace', 'category', 'brand', 'search', 'recommended', 'new_arrivals', 'related'];
if (!in_array($sourcePage, $allowed_sources)) {
    $sourcePage = 'unknown';
}

try {
    session_start();
    $ip = $_SERVER['REMOTE_ADDR'] ?? 'unknown';
    $userAgent = $_SERVER['HTTP_USER_AGENT'] ?? '';
    $sessionId = session_id() ?: 'no-session';
    $userId = isset($_SESSION['user_id']) ? (int)$_SESSION['user_id'] : null;
    $referer = $_SERVER['HTTP_REFERER'] ?? '';
    
    $stmt = $pdo->prepare("
        INSERT INTO product_clicks 
        (product_id, source_page, position, context, user_id, session_id, ip_address, user_agent, referer) 
        VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?)
    ");
    
    $stmt->execute([
        $productId,
        $sourcePage,
        $position,
        json_encode($context, JSON_UNESCAPED_UNICODE),
        $userId,
        $sessionId,
        $ip,
        mb_substr($userAgent, 0, 500),
        mb_substr($referer, 0, 500)
    ]);
    
    echo json_encode([
        'success' => true,
        'message' => 'Click tracked',
        'click_id' => $pdo->lastInsertId()
    ]);
    
} catch (PDOException $e) {
    // Silently fail - don't break user experience
    echo json_encode([
        'success' => false,
        'message' => 'Could not track click'
    ]);
}
