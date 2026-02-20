<?php
/**
 * GP.Parts - Live Search API v2
 * Features: Rate Limiting, Input Sanitization, Click Analytics, Skeleton Support
 */

header('Content-Type: application/json; charset=utf-8');
header('Access-Control-Allow-Origin: *');
header('Cache-Control: no-cache, must-revalidate');

require_once '../config/database.php';

// ============================================================
// RATE LIMITING (ป้องกัน spam - 30 requests per minute per IP)
// ============================================================
function checkRateLimit($pdo) {
    $ip = $_SERVER['REMOTE_ADDR'] ?? 'unknown';
    $limit = 30; // requests
    $window = 60; // seconds
    
    try {
        // ลบ records เก่า
        $pdo->exec("DELETE FROM search_rate_limits WHERE created_at < DATE_SUB(NOW(), INTERVAL {$window} SECOND)");
        
        // นับ requests ของ IP นี้
        $stmt = $pdo->prepare("SELECT COUNT(*) FROM search_rate_limits WHERE ip_address = ?");
        $stmt->execute([$ip]);
        $count = $stmt->fetchColumn();
        
        if ($count >= $limit) {
            return false; // Rate limited
        }
        
        // บันทึก request ใหม่
        $stmt = $pdo->prepare("INSERT INTO search_rate_limits (ip_address) VALUES (?)");
        $stmt->execute([$ip]);
        
        return true;
    } catch (PDOException $e) {
        // ถ้าตาราง rate limit ไม่มี ก็ข้ามไป (graceful degradation)
        return true;
    }
}

// ============================================================
// INPUT SANITIZATION
// ============================================================
function sanitizeSearchQuery($query) {
    // Remove null bytes
    $query = str_replace(chr(0), '', $query);
    
    // Trim whitespace
    $query = trim($query);
    
    // Remove excessive whitespace
    $query = preg_replace('/\s+/', ' ', $query);
    
    // Limit length (ป้องกัน DoS)
    $query = mb_substr($query, 0, 100);
    
    // Remove potential SQL wildcards abuse (แต่ยังอนุญาตให้ค้นหาปกติ)
    // ไม่ลบ % หรือ _ เพราะอาจเป็นส่วนหนึ่งของชื่อสินค้า
    
    // Strip HTML/PHP tags
    $query = strip_tags($query);
    
    return $query;
}

// ============================================================
// CLICK ANALYTICS - Log Search
// ============================================================
function logSearch($pdo, $query, $resultCount) {
    try {
        $ip = $_SERVER['REMOTE_ADDR'] ?? 'unknown';
        $userAgent = $_SERVER['HTTP_USER_AGENT'] ?? '';
        $sessionId = session_id() ?: 'no-session';
        
        $stmt = $pdo->prepare("
            INSERT INTO search_logs (query, result_count, ip_address, user_agent, session_id) 
            VALUES (?, ?, ?, ?, ?)
        ");
        $stmt->execute([$query, $resultCount, $ip, mb_substr($userAgent, 0, 255), $sessionId]);
        
        return $pdo->lastInsertId();
    } catch (PDOException $e) {
        // ถ้าตารางไม่มี ก็ข้ามไป
        return null;
    }
}

// ============================================================
// MAIN LOGIC
// ============================================================

// Check rate limit first
if (!checkRateLimit($pdo)) {
    http_response_code(429);
    echo json_encode([
        'success' => false,
        'error' => 'rate_limited',
        'message' => 'คุณค้นหาบ่อยเกินไป กรุณารอสักครู่',
        'data' => []
    ], JSON_UNESCAPED_UNICODE);
    exit;
}

// Get and sanitize parameters
$query = isset($_GET['q']) ? sanitizeSearchQuery($_GET['q']) : '';
$limit = isset($_GET['limit']) ? min(max((int)$_GET['limit'], 1), 20) : 8;

// Validate query
if (empty($query)) {
    echo json_encode([
        'success' => false,
        'error' => 'empty_query',
        'message' => 'กรุณาระบุคำค้นหา',
        'data' => []
    ], JSON_UNESCAPED_UNICODE);
    exit;
}

if (mb_strlen($query) < 2) {
    echo json_encode([
        'success' => false,
        'error' => 'query_too_short',
        'message' => 'กรุณาพิมพ์อย่างน้อย 2 ตัวอักษร',
        'data' => []
    ], JSON_UNESCAPED_UNICODE);
    exit;
}

try {
    // Search products with category and brand info
    $sql = "SELECT 
                p.id,
                p.name,
                p.price,
                p.original_price,
                p.images,
                p.condition_type,
                p.condition_percent,
                p.is_verified,
                c.name_th as category_name,
                c.icon_class as category_icon,
                b.name as brand_name
            FROM products p
            LEFT JOIN categories c ON p.category_id = c.id
            LEFT JOIN brands b ON p.brand_id = b.id
            WHERE p.status = 'active' 
            AND (
                p.name LIKE :query1
                OR p.description LIKE :query2
                OR p.compatible_models LIKE :query3
                OR b.name LIKE :query4
                OR c.name_th LIKE :query5
            )
            ORDER BY 
                CASE 
                    WHEN p.name LIKE :exact THEN 1
                    WHEN p.name LIKE :starts THEN 2
                    ELSE 3
                END,
                p.is_verified DESC,
                p.created_at DESC
            LIMIT :limit";
    
    $stmt = $pdo->prepare($sql);
    
    $searchTerm = '%' . $query . '%';
    $exactTerm = $query;
    $startsTerm = $query . '%';
    
    $stmt->bindValue(':query1', $searchTerm, PDO::PARAM_STR);
    $stmt->bindValue(':query2', $searchTerm, PDO::PARAM_STR);
    $stmt->bindValue(':query3', $searchTerm, PDO::PARAM_STR);
    $stmt->bindValue(':query4', $searchTerm, PDO::PARAM_STR);
    $stmt->bindValue(':query5', $searchTerm, PDO::PARAM_STR);
    $stmt->bindValue(':exact', $exactTerm, PDO::PARAM_STR);
    $stmt->bindValue(':starts', $startsTerm, PDO::PARAM_STR);
    $stmt->bindValue(':limit', $limit, PDO::PARAM_INT);
    
    $stmt->execute();
    $results = $stmt->fetchAll(PDO::FETCH_ASSOC);
    
    // Process results
    $processed = [];
    foreach ($results as $row) {
        // Get first image
        $images = json_decode($row['images'], true);
        $thumbnail = (!empty($images) && is_array($images)) 
            ? $images[0] 
            : 'assets/images/no-image.png';
        
        $processed[] = [
            'id' => (int)$row['id'],
            'name' => $row['name'],
            'price' => (float)$row['price'],
            'price_formatted' => '฿' . number_format($row['price']),
            'original_price' => $row['original_price'] ? (float)$row['original_price'] : null,
            'thumbnail' => $thumbnail,
            'category' => $row['category_name'] ?? 'ไม่ระบุหมวด',
            'category_icon' => $row['category_icon'] ?? 'category',
            'brand' => $row['brand_name'] ?? '',
            'condition_type' => $row['condition_type'],
            'condition_percent' => (int)$row['condition_percent'],
            'is_verified' => (bool)$row['is_verified'],
            'url' => 'product-detail.php?id=' . $row['id']
        ];
    }
    
    // Log search for analytics
    $searchLogId = logSearch($pdo, $query, count($processed));
    
    echo json_encode([
        'success' => true,
        'query' => $query,
        'count' => count($processed),
        'search_id' => $searchLogId, // ส่งกลับไปเพื่อใช้ track click
        'data' => $processed
    ], JSON_UNESCAPED_UNICODE);
    
} catch (PDOException $e) {
    http_response_code(500);
    echo json_encode([
        'success' => false,
        'error' => 'database_error',
        'message' => 'เกิดข้อผิดพลาด กรุณาลองใหม่',
        'data' => []
    ], JSON_UNESCAPED_UNICODE);
}
