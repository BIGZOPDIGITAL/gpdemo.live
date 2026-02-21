<?php
/**
 * GP.Parts - AJAX Add to Cart
 */

error_reporting(E_ALL);
ini_set('display_errors', 0);

header('Content-Type: application/json');

try {
    session_start();
    
    require_once __DIR__ . '/../config/config.php';
    require_once __DIR__ . '/../config/database.php';
    require_once __DIR__ . '/../includes/functions.php';

    if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
        echo json_encode(['success' => false, 'message' => 'Invalid request method']);
        exit();
    }

    $product_id = isset($_POST['product_id']) ? (int)$_POST['product_id'] : 0;
    $quantity = isset($_POST['quantity']) ? (int)$_POST['quantity'] : 1;

    if (!verify_csrf_token($_POST['csrf_token'] ?? '')) {
        echo json_encode(['success' => false, 'message' => 'เซสชันหมดอายุ กรุณารีเฟรชหน้า']);
        exit();
    }

    if ($product_id <= 0) {
        echo json_encode(['success' => false, 'message' => 'สินค้าไม่ถูกต้อง']);
        exit();
    }

    // Check if $pdo exists
    if (!isset($pdo)) {
        throw new Exception('Database connection not available');
    }

    // ดึงข้อมูลสินค้า
    $stmt = $pdo->prepare("SELECT id, name, price, stock, images FROM products WHERE id = ? AND status = 'active'");
    $stmt->execute([$product_id]);
    $product = $stmt->fetch();

    if (!$product) {
        echo json_encode(['success' => false, 'message' => 'ไม่พบสินค้า']);
        exit();
    }

    if ($product['stock'] <= 0) {
        echo json_encode(['success' => false, 'message' => 'สินค้าหมดสต็อก']);
        exit();
    }
    
    // Parse images JSON
    $images = json_decode($product['images'], true);
    $product_image = !empty($images) ? 'uploads/products/' . $images[0] : null;

    // Initialize cart
    if (!isset($_SESSION['cart'])) {
        $_SESSION['cart'] = [];
    }

    $current_in_cart = $_SESSION['cart'][$product_id] ?? 0;
    
    if ($current_in_cart >= $product['stock']) {
        echo json_encode([
            'success' => false, 
            'message' => 'สินค้าในตะกร้าถึงจำนวนสูงสุดแล้ว'
        ]);
        exit();
    }

    // Add to cart
    $_SESSION['cart'][$product_id] = $current_in_cart + $quantity;

    // Count total items in cart
    $cart_count = array_sum($_SESSION['cart']);

    echo json_encode([
        'success' => true,
        'message' => 'เพิ่มลงตะกร้าแล้ว',
        'product_name' => $product['name'],
        'product_image' => $product_image,
        'cart_count' => $cart_count,
        'quantity_in_cart' => $_SESSION['cart'][$product_id]
    ]);

} catch (PDOException $e) {
    error_log('Add to Cart PDO Error: ' . $e->getMessage());
    echo json_encode(['success' => false, 'message' => 'Database error: ' . $e->getMessage()]);
} catch (Exception $e) {
    error_log('Add to Cart Error: ' . $e->getMessage());
    echo json_encode(['success' => false, 'message' => 'Error: ' . $e->getMessage()]);
}
