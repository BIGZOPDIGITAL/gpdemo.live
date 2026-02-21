<?php
// admin/modules/shipments/api.php
session_start();
require_once '../../../config/database.php';
require_once '../../includes/security.php';

set_json_headers();

if (!isset($_SESSION['admin_id'])) {
    echo json_encode(['success' => false, 'message' => 'Unauthorized']);
    exit();
}

// Security
rate_limit($pdo, 'shipments_api');
csrf_check();

$action = $_GET['action'] ?? '';

// ==========================================
// STATS
// ==========================================
if ($action === 'stats') {
    try {
        // Total orders with tracking
        $stmt = $pdo->query("SELECT COUNT(*) FROM orders WHERE tracking_number IS NOT NULL AND tracking_number != ''");
        $all = (int)$stmt->fetchColumn();
        
        // Shipping status
        $stmt = $pdo->query("SELECT COUNT(*) FROM orders WHERE status = 'shipping' AND tracking_number IS NOT NULL AND tracking_number != ''");
        $shipping = (int)$stmt->fetchColumn();
        
        // Completed
        $stmt = $pdo->query("SELECT COUNT(*) FROM orders WHERE status = 'completed' AND tracking_number IS NOT NULL AND tracking_number != ''");
        $completed = (int)$stmt->fetchColumn();
        
        // No tracking (paid but no tracking)
        $stmt = $pdo->query("SELECT COUNT(*) FROM orders WHERE status IN ('paid', 'shipping') AND (tracking_number IS NULL OR tracking_number = '')");
        $noTracking = (int)$stmt->fetchColumn();
        
        echo json_encode([
            'success' => true,
            'stats' => [
                'all' => $all,
                'shipping' => $shipping,
                'completed' => $completed,
                'no_tracking' => $noTracking
            ]
        ]);
    } catch (Exception $e) {
        error_log('[Shipments API] Stats error: ' . $e->getMessage());
        echo json_encode(['success' => false, 'message' => 'เกิดข้อผิดพลาด']);
    }
    exit();
}

// ==========================================
// FETCH
// ==========================================
if ($action === 'fetch') {
    try {
        $page = max(1, (int)($_GET['page'] ?? 1));
        $limit = 15;
        $offset = ($page - 1) * $limit;
        
        $where = "WHERE 1=1";
        $params = [];
        
        // Status filter
        $status = $_GET['status'] ?? 'all';
        if ($status === 'shipping') {
            $where .= " AND o.status = 'shipping' AND o.tracking_number IS NOT NULL AND o.tracking_number != ''";
        } elseif ($status === 'completed') {
            $where .= " AND o.status = 'completed' AND o.tracking_number IS NOT NULL AND o.tracking_number != ''";
        } elseif ($status === 'no_tracking') {
            $where .= " AND o.status IN ('paid', 'shipping') AND (o.tracking_number IS NULL OR o.tracking_number = '')";
        } elseif ($status === 'all') {
            // Show orders that have tracking OR are waiting for tracking (paid/shipping)
            $where .= " AND (o.tracking_number IS NOT NULL AND o.tracking_number != '' OR o.status IN ('paid', 'shipping'))";
        }
        
        // Search
        if (!empty($_GET['search'])) {
            $s = '%' . $_GET['search'] . '%';
            $where .= " AND (o.order_number LIKE ? OR o.tracking_number LIKE ? OR u.name LIKE ? OR u.phone LIKE ?)";
            $params = array_merge($params, [$s, $s, $s, $s]);
        }
        
        // Provider filter
        if (!empty($_GET['provider'])) {
            $where .= " AND o.shipping_provider = ?";
            $params[] = $_GET['provider'];
        }
        
        // Sort
        $sort = $_GET['sort'] ?? 'latest';
        $orderBy = $sort === 'oldest' ? 'ORDER BY o.created_at ASC' : 'ORDER BY o.created_at DESC';
        
        // Count
        $stmt = $pdo->prepare("SELECT COUNT(*) FROM orders o LEFT JOIN users u ON o.user_id = u.id $where");
        $stmt->execute($params);
        $total = (int)$stmt->fetchColumn();
        $totalPages = ceil($total / $limit);
        
        // Fetch
        $sql = "SELECT o.id, o.order_number, o.status, o.tracking_number, o.shipping_provider, o.created_at,
                       u.name AS customer_name, u.phone AS customer_phone
                FROM orders o
                LEFT JOIN users u ON o.user_id = u.id
                $where $orderBy
                LIMIT $limit OFFSET $offset";
        
        $stmt = $pdo->prepare($sql);
        $stmt->execute($params);
        $orders = $stmt->fetchAll(PDO::FETCH_ASSOC);
        
        foreach ($orders as &$o) {
            $o['created_at_fmt'] = date('d/m/Y H:i', strtotime($o['created_at']));
        }
        
        echo json_encode([
            'success' => true,
            'data' => $orders,
            'pagination' => [
                'current_page' => $page,
                'total_pages' => $totalPages,
                'total_items' => $total
            ]
        ]);
    } catch (Exception $e) {
        error_log('[Shipments API] Fetch error: ' . $e->getMessage());
        echo json_encode(['success' => false, 'message' => 'เกิดข้อผิดพลาด']);
    }
    exit();
}

// ==========================================
// EXPORT CSV
// ==========================================
if ($action === 'export') {
    try {
        $where = "WHERE 1=1";
        $params = [];
        
        $status = $_GET['status'] ?? 'all';
        if ($status === 'shipping') {
            $where .= " AND o.status = 'shipping' AND o.tracking_number IS NOT NULL AND o.tracking_number != ''";
        } elseif ($status === 'completed') {
            $where .= " AND o.status = 'completed' AND o.tracking_number IS NOT NULL AND o.tracking_number != ''";
        } elseif ($status === 'no_tracking') {
            $where .= " AND o.status IN ('paid', 'shipping') AND (o.tracking_number IS NULL OR o.tracking_number = '')";
        } elseif ($status === 'all') {
            $where .= " AND (o.tracking_number IS NOT NULL AND o.tracking_number != '' OR o.status IN ('paid', 'shipping'))";
        }
        
        if (!empty($_GET['search'])) {
            $s = '%' . $_GET['search'] . '%';
            $where .= " AND (o.order_number LIKE ? OR o.tracking_number LIKE ? OR u.name LIKE ?)";
            $params = array_merge($params, [$s, $s, $s]);
        }
        
        if (!empty($_GET['provider'])) {
            $where .= " AND o.shipping_provider = ?";
            $params[] = $_GET['provider'];
        }
        
        $sql = "SELECT o.order_number, u.name AS customer_name, u.phone AS customer_phone,
                       o.shipping_provider, o.tracking_number, o.status, o.created_at
                FROM orders o
                LEFT JOIN users u ON o.user_id = u.id
                $where ORDER BY o.created_at DESC";
        
        $stmt = $pdo->prepare($sql);
        $stmt->execute($params);
        $rows = $stmt->fetchAll(PDO::FETCH_ASSOC);
        
        // Output CSV
        header('Content-Type: text/csv; charset=utf-8');
        header('Content-Disposition: attachment; filename="shipments_' . date('Y-m-d_His') . '.csv"');
        
        $output = fopen('php://output', 'w');
        
        // BOM for Excel UTF-8
        fprintf($output, chr(0xEF).chr(0xBB).chr(0xBF));
        
        // Header
        fputcsv($output, ['Order', 'ชื่อลูกค้า', 'เบอร์โทร', 'ขนส่ง', 'Tracking Number', 'สถานะ', 'วันที่สั่ง']);
        
        // Data
        foreach ($rows as $row) {
            fputcsv($output, [
                $row['order_number'],
                $row['customer_name'],
                $row['customer_phone'],
                $row['shipping_provider'],
                $row['tracking_number'],
                $row['status'],
                $row['created_at']
            ]);
        }
        
        fclose($output);
    } catch (Exception $e) {
        error_log('[Shipments API] Export error: ' . $e->getMessage());
        echo "Error: " . $e->getMessage();
    }
    exit();
}

echo json_encode(['success' => false, 'message' => 'Invalid action']);
