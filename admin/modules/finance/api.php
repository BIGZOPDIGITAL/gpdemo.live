<?php
// GP.Parts Admin - finance/api.php
session_start();
require_once '../../../config/database.php';
require_once '../../includes/security.php';

set_json_headers();

if (!isset($_SESSION['admin_id'])) {
    echo json_encode(['success' => false, 'message' => 'Unauthorized']);
    exit();
}

// Security: Rate Limiting (60 requests/min)
rate_limit($pdo, 'finance_api');

// Security: CSRF Check for write operations
csrf_check();

$action = $_GET['action'] ?? $_POST['action'] ?? '';

switch ($action) {
    case 'fetch_payouts':
        fetchPayouts();
        break;
    case 'confirm_payout':
        confirmPayout();
        break;
    case 'bulk_payout':
        bulkPayout();
        break;
    case 'update_slip':
        updateSlip();
        break;
    case 'update_note':
        updateNote();
        break;
    case 'export_csv':
        exportCSV();
        break;
    case 'get_stats':
        getStats();
        break;
    default:
        echo json_encode(['success' => false, 'message' => 'Invalid action']);
}

function fetchPayouts() {
    global $pdo;
    
    $page = max(1, intval($_GET['page'] ?? 1));
    $perPage = 15;
    $offset = ($page - 1) * $perPage;
    
    $search = trim($_GET['search'] ?? '');
    $status = $_GET['status'] ?? 'all';
    $startDate = $_GET['start_date'] ?? '';
    $endDate = $_GET['end_date'] ?? '';
    
    try {
        $where = "WHERE o.status = 'completed'";
        $params = [];
        
        if ($status !== 'all') {
            $where .= " AND oi.payout_status = ?";
            $params[] = $status;
        }
        
        if ($search) {
            $where .= " AND (o.order_number LIKE ? OR u.shop_name LIKE ? OR u.first_name LIKE ? OR u.last_name LIKE ?)";
            $searchTerm = '%' . $search . '%';
            $params = array_merge($params, [$searchTerm, $searchTerm, $searchTerm, $searchTerm]);
        }
        
        if ($startDate) {
            $where .= " AND DATE(o.created_at) >= ?";
            $params[] = $startDate;
        }
        
        if ($endDate) {
            $where .= " AND DATE(o.created_at) <= ?";
            $params[] = $endDate;
        }
        
        // Count total
        $countSql = "
            SELECT COUNT(DISTINCT CONCAT(oi.order_id, '-', oi.seller_id))
            FROM order_items oi
            JOIN orders o ON oi.order_id = o.id
            JOIN users u ON oi.seller_id = u.id
            $where
        ";
        $countStmt = $pdo->prepare($countSql);
        $countStmt->execute($params);
        $totalRecords = $countStmt->fetchColumn();
        $totalPages = ceil($totalRecords / $perPage);
        
        // Fetch data grouped by order_id and seller_id
        $sql = "
            SELECT 
                oi.order_id, oi.seller_id,
                CONCAT(oi.order_id, '-', oi.seller_id) as `key`,
                o.order_number, o.created_at as order_date,
                u.shop_name, u.name as seller_name,
                u.profile_image, u.bank_name, u.bank_account_number,
                SUM(oi.seller_earning) as total_payout,
                COUNT(oi.id) as items_count,
                MAX(oi.payout_status) as payout_status,
                MAX(oi.payout_date) as payout_date
            FROM order_items oi
            JOIN orders o ON oi.order_id = o.id
            JOIN users u ON oi.seller_id = u.id
            $where
            GROUP BY oi.order_id, oi.seller_id, o.order_number, o.created_at, u.shop_name, 
                     u.name, u.profile_image, u.bank_name, u.bank_account_number
            ORDER BY o.created_at DESC
            LIMIT $perPage OFFSET $offset
        ";
        
        $stmt = $pdo->prepare($sql);
        $stmt->execute($params);
        $payouts = $stmt->fetchAll(PDO::FETCH_ASSOC);
        
        // Format data
        foreach ($payouts as &$p) {
            $p['order_date_fmt'] = date('d/m/Y', strtotime($p['order_date']));
            $p['total_payout_fmt'] = number_format($p['total_payout'], 2);
            $p['payout_date_fmt'] = $p['payout_date'] ? date('d/m/Y', strtotime($p['payout_date'])) : '';
        }
        
        echo json_encode([
            'success' => true,
            'data' => $payouts,
            'pagination' => [
                'current_page' => $page,
                'total_pages' => $totalPages,
                'total_records' => $totalRecords
            ]
        ]);
        
    } catch (Exception $e) {
        error_log('[Finance/API] fetchPayouts error: ' . $e->getMessage());
        echo json_encode(['success' => false, 'message' => 'เกิดข้อผิดพลาดในการดึงข้อมูล']);
    }
}

function confirmPayout() {
    global $pdo;
    
    $orderId = intval($_POST['order_id'] ?? 0);
    $sellerId = intval($_POST['seller_id'] ?? 0);
    $note = trim($_POST['note'] ?? '');
    $adminId = $_SESSION['admin_id'];
    
    if (!$orderId || !$sellerId) {
        echo json_encode(['success' => false, 'message' => 'ข้อมูลไม่ครบถ้วน']);
        return;
    }
    
    try {
        $slipFilename = null;
        
        // Handle file upload with validation
        if (!empty($_FILES['slip']['tmp_name']) && $_FILES['slip']['error'] === UPLOAD_ERR_OK) {
            // Validate image using security function
            $validation = validate_image_upload($_FILES['slip']);
            if (!$validation['valid']) {
                echo json_encode(['success' => false, 'message' => $validation['error']]);
                return;
            }
            
            $uploadDir = __DIR__ . '/../../../uploads/payout_slips/';
            if (!is_dir($uploadDir)) {
                mkdir($uploadDir, 0755, true);
            }
            
            $slipFilename = generate_safe_filename('slip_' . $orderId . '_' . $sellerId, $validation['ext']);
            $targetPath = $uploadDir . $slipFilename;
            
            if (!move_uploaded_file($_FILES['slip']['tmp_name'], $targetPath)) {
                echo json_encode(['success' => false, 'message' => 'อัพโหลดไฟล์ไม่สำเร็จ']);
                return;
            }
        }
        
        // Get payout amount for logging
        $amountStmt = $pdo->prepare("SELECT SUM(seller_earning) as amount FROM order_items WHERE order_id = ? AND seller_id = ?");
        $amountStmt->execute([$orderId, $sellerId]);
        $payoutAmount = $amountStmt->fetchColumn() ?? 0;
        
        // Update order_items
        $sql = "UPDATE order_items SET 
                payout_status = 'paid',
                payout_date = NOW(),
                payout_note = ?,
                payout_by = ?";
        
        $params = [$note, $adminId];
        
        if ($slipFilename) {
            $sql .= ", payout_slip = ?";
            $params[] = $slipFilename;
        }
        
        $sql .= " WHERE order_id = ? AND seller_id = ?";
        $params[] = $orderId;
        $params[] = $sellerId;
        
        $stmt = $pdo->prepare($sql);
        $stmt->execute($params);
        
        // Log admin action
        logFinanceAction($pdo, $adminId, 'confirm_payout', $orderId, $sellerId, $payoutAmount);
        
        echo json_encode(['success' => true, 'message' => 'บันทึกข้อมูลสำเร็จ']);
        
    } catch (Exception $e) {
        error_log('[Finance/API] confirmPayout error: ' . $e->getMessage());
        echo json_encode(['success' => false, 'message' => 'เกิดข้อผิดพลาด กรุณาลองใหม่']);
    }
}

function bulkPayout() {
    global $pdo;
    
    $keys = json_decode($_POST['keys'] ?? '[]', true);
    $adminId = $_SESSION['admin_id'];
    
    if (empty($keys)) {
        echo json_encode(['success' => false, 'message' => 'ไม่มีรายการที่เลือก']);
        return;
    }
    
    try {
        $pdo->beginTransaction();
        
        $updated = 0;
        $totalAmount = 0;
        
        foreach ($keys as $key) {
            list($orderId, $sellerId) = explode('-', $key);
            
            // Get amount for this payout
            $amountStmt = $pdo->prepare("SELECT SUM(seller_earning) FROM order_items WHERE order_id = ? AND seller_id = ? AND payout_status = 'pending'");
            $amountStmt->execute([$orderId, $sellerId]);
            $amount = $amountStmt->fetchColumn() ?? 0;
            $totalAmount += $amount;
            
            $stmt = $pdo->prepare("
                UPDATE order_items SET 
                    payout_status = 'paid',
                    payout_date = NOW(),
                    payout_by = ?
                WHERE order_id = ? AND seller_id = ? AND payout_status = 'pending'
            ");
            $stmt->execute([$adminId, $orderId, $sellerId]);
            $updated += $stmt->rowCount();
        }
        
        // Log bulk payout action
        logFinanceAction($pdo, $adminId, 'bulk_payout', 0, 0, $totalAmount, "Bulk payout: $updated รายการ, " . count($keys) . " keys");
        
        $pdo->commit();
        
        echo json_encode([
            'success' => true, 
            'message' => "อัพเดทสำเร็จ $updated รายการ"
        ]);
        
    } catch (Exception $e) {
        $pdo->rollBack();
        error_log('[Finance/API] bulkPayout error: ' . $e->getMessage());
        echo json_encode(['success' => false, 'message' => 'เกิดข้อผิดพลาด กรุณาลองใหม่']);
    }
}

function updateSlip() {
    global $pdo;
    
    $orderId = intval($_POST['order_id'] ?? 0);
    $sellerId = intval($_POST['seller_id'] ?? 0);
    $note = trim($_POST['note'] ?? '');
    $adminId = $_SESSION['admin_id'];
    
    if (!$orderId || !$sellerId) {
        echo json_encode(['success' => false, 'message' => 'ข้อมูลไม่ครบถ้วน']);
        return;
    }
    
    try {
        $slipFilename = null;
        
        // Handle file upload with validation
        if (!empty($_FILES['slip']['tmp_name']) && $_FILES['slip']['error'] === UPLOAD_ERR_OK) {
            // Validate image using security function
            $validation = validate_image_upload($_FILES['slip']);
            if (!$validation['valid']) {
                echo json_encode(['success' => false, 'message' => $validation['error']]);
                return;
            }
            
            $uploadDir = __DIR__ . '/../../../uploads/payout_slips/';
            if (!is_dir($uploadDir)) {
                mkdir($uploadDir, 0755, true);
            }
            
            $slipFilename = generate_safe_filename('slip_' . $orderId . '_' . $sellerId, $validation['ext']);
            $targetPath = $uploadDir . $slipFilename;
            
            if (!move_uploaded_file($_FILES['slip']['tmp_name'], $targetPath)) {
                echo json_encode(['success' => false, 'message' => 'อัพโหลดไฟล์ไม่สำเร็จ']);
                return;
            }
        }
        
        $params = [$note];
        $sql = "UPDATE order_items SET payout_note = ?";
        
        if ($slipFilename) {
            $sql .= ", payout_slip = ?";
            $params[] = $slipFilename;
        }
        
        $sql .= " WHERE order_id = ? AND seller_id = ?";
        $params[] = $orderId;
        $params[] = $sellerId;
        
        $stmt = $pdo->prepare($sql);
        $stmt->execute($params);
        
        // Log admin action
        logFinanceAction($pdo, $adminId, 'update_slip', $orderId, $sellerId, 0, 'Updated slip/note');
        
        echo json_encode(['success' => true, 'message' => 'บันทึกสำเร็จ']);
        
    } catch (Exception $e) {
        error_log('[Finance/API] updateSlip error: ' . $e->getMessage());
        echo json_encode(['success' => false, 'message' => 'เกิดข้อผิดพลาด กรุณาลองใหม่']);
    }
}

function updateNote() {
    global $pdo;
    
    $orderId = intval($_POST['order_id'] ?? 0);
    $sellerId = intval($_POST['seller_id'] ?? 0);
    $note = trim($_POST['note'] ?? '');
    
    if (!$orderId || !$sellerId) {
        echo json_encode(['success' => false, 'message' => 'ข้อมูลไม่ครบถ้วน']);
        return;
    }
    
    try {
        $stmt = $pdo->prepare("UPDATE order_items SET payout_note = ? WHERE order_id = ? AND seller_id = ?");
        $stmt->execute([$note, $orderId, $sellerId]);
        
        echo json_encode(['success' => true, 'message' => 'บันทึกสำเร็จ']);
        
    } catch (Exception $e) {
        error_log('[Finance/API] updateNote error: ' . $e->getMessage());
        echo json_encode(['success' => false, 'message' => 'เกิดข้อผิดพลาด กรุณาลองใหม่']);
    }
}

function exportCSV() {
    global $pdo;
    
    $status = $_GET['status'] ?? 'all';
    $startDate = $_GET['start_date'] ?? '';
    $endDate = $_GET['end_date'] ?? '';
    $search = trim($_GET['search'] ?? '');
    
    try {
        $where = "WHERE o.status = 'completed'";
        $params = [];
        
        if ($status !== 'all') {
            $where .= " AND oi.payout_status = ?";
            $params[] = $status;
        }
        
        if ($search) {
            $where .= " AND (o.order_number LIKE ? OR u.shop_name LIKE ?)";
            $searchTerm = '%' . $search . '%';
            $params = array_merge($params, [$searchTerm, $searchTerm]);
        }
        
        if ($startDate) {
            $where .= " AND DATE(o.created_at) >= ?";
            $params[] = $startDate;
        }
        
        if ($endDate) {
            $where .= " AND DATE(o.created_at) <= ?";
            $params[] = $endDate;
        }
        
        $sql = "
            SELECT 
                o.order_number,
                DATE(o.created_at) as order_date,
                u.shop_name,
                u.name as seller_name,
                u.bank_name,
                u.bank_account_number,
                u.bank_account_name,
                SUM(oi.seller_earning) as total_payout,
                COUNT(oi.id) as items_count,
                MAX(oi.payout_status) as payout_status,
                MAX(oi.payout_date) as payout_date
            FROM order_items oi
            JOIN orders o ON oi.order_id = o.id
            JOIN users u ON oi.seller_id = u.id
            $where
            GROUP BY oi.order_id, oi.seller_id, o.order_number, o.created_at, 
                     u.shop_name, u.name, u.bank_name, 
                     u.bank_account_number, u.bank_account_name
            ORDER BY o.created_at DESC
        ";
        
        $stmt = $pdo->prepare($sql);
        $stmt->execute($params);
        $data = $stmt->fetchAll(PDO::FETCH_ASSOC);
        
        // Generate CSV
        header('Content-Type: text/csv; charset=utf-8');
        header('Content-Disposition: attachment; filename=payouts_' . date('Ymd_His') . '.csv');
        
        // BOM for UTF-8
        echo "\xEF\xBB\xBF";
        
        $output = fopen('php://output', 'w');
        
        // Header
        fputcsv($output, [
            'Order', 'วันที่ออเดอร์', 'ร้านค้า', 'ผู้ขาย', 'ธนาคาร', 
            'เลขบัญชี', 'ชื่อบัญชี', 'ยอดโอน', 'จำนวนสินค้า', 'สถานะ', 'วันที่โอน'
        ]);
        
        // Data
        foreach ($data as $row) {
            fputcsv($output, [
                $row['order_number'],
                $row['order_date'],
                $row['shop_name'],
                $row['seller_name'],
                $row['bank_name'],
                $row['bank_account_number'],
                $row['bank_account_name'],
                $row['total_payout'],
                $row['items_count'],
                $row['payout_status'] === 'paid' ? 'โอนแล้ว' : 'รอโอน',
                $row['payout_date'] ? date('Y-m-d', strtotime($row['payout_date'])) : ''
            ]);
        }
        
        fclose($output);
        exit();
        
    } catch (Exception $e) {
        error_log('[Finance/API] exportCSV error: ' . $e->getMessage());
        header('Content-Type: application/json');
        echo json_encode(['success' => false, 'message' => 'เกิดข้อผิดพลาดในการ Export']);
    }
}

function getStats() {
    global $pdo;
    
    try {
        // Last 7 days payout stats
        $chartSql = "
            SELECT 
                DATE(payout_date) as date,
                SUM(seller_earning) as total
            FROM order_items
            WHERE payout_status = 'paid' 
              AND payout_date >= DATE_SUB(CURDATE(), INTERVAL 7 DAY)
            GROUP BY DATE(payout_date)
            ORDER BY date ASC
        ";
        $chartData = $pdo->query($chartSql)->fetchAll(PDO::FETCH_ASSOC);
        
        // Build chart arrays
        $labels = [];
        $values = [];
        for ($i = 6; $i >= 0; $i--) {
            $date = date('Y-m-d', strtotime("-$i days"));
            $labels[] = date('d/m', strtotime($date));
            $found = false;
            foreach ($chartData as $row) {
                if ($row['date'] === $date) {
                    $values[] = floatval($row['total']);
                    $found = true;
                    break;
                }
            }
            if (!$found) $values[] = 0;
        }
        
        echo json_encode([
            'success' => true,
            'chart' => [
                'labels' => $labels,
                'values' => $values
            ]
        ]);
        
    } catch (Exception $e) {
        error_log('[Finance/API] getStats error: ' . $e->getMessage());
        echo json_encode(['success' => false, 'message' => 'เกิดข้อผิดพลาด']);
    }
}

/**
 * Log finance-related admin actions
 */
function logFinanceAction($pdo, $adminId, $action, $orderId, $sellerId, $amount, $details = '') {
    try {
        $detailsText = $details ?: "Order ID: $orderId, Seller ID: $sellerId, Amount: " . number_format($amount, 2);
        
        $stmt = $pdo->prepare("
            INSERT INTO admin_logs (admin_id, action, target_type, target_id, details, ip_address, created_at) 
            VALUES (?, ?, 'finance', ?, ?, ?, NOW())
        ");
        $stmt->execute([
            $adminId, 
            $action, 
            $orderId,
            $detailsText,
            $_SERVER['REMOTE_ADDR'] ?? 'UNKNOWN'
        ]);
    } catch (Exception $e) {
        error_log('[Finance/API] logFinanceAction error: ' . $e->getMessage());
    }
}
