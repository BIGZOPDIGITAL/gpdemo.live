<?php
// GP.Parts Admin - finance/api.php
session_start();
require_once '../../../config/database.php';
require_once '../../includes/functions.php';

header('Content-Type: application/json');

if (!isset($_SESSION['admin_id'])) {
    echo json_encode(['success' => false, 'message' => 'Unauthorized']);
    exit();
}

$admin_id = $_SESSION['admin_id'];
$action = $_REQUEST['action'] ?? '';

try {
    
    // ==========================================
    //  FETCH: ดึงรายการเบิกจ่าย (Group by Order + Seller)
    // ==========================================
    if ($action == 'fetch_payouts') {
        $page = isset($_GET['page']) ? (int)$_GET['page'] : 1;
        $limit = 10;
        $offset = ($page - 1) * $limit;
        
        $search = $_GET['search'] ?? '';
        $status = $_GET['status'] ?? 'pending'; // pending, paid, all
        $startDate = $_GET['start_date'] ?? '';
        $endDate = $_GET['end_date'] ?? '';

        // Base Condition: ต้องเป็นออเดอร์ที่จบงานแล้วเท่านั้น
        $where = "WHERE o.status = 'completed'";
        $params = [];

        // 1. Status Filter
        if ($status == 'pending') {
            $where .= " AND oi.payout_status = 'pending'";
        } elseif ($status == 'paid') {
            $where .= " AND oi.payout_status = 'paid'";
        }
        // ถ้า all ก็ไม่ต้องกรอง payout_status (แต่ต้อง completed อยู่ดี)

        // 2. Date Filter (กรองจากวันที่สั่งซื้อ)
        if (!empty($startDate) && !empty($endDate)) {
            $where .= " AND DATE(o.created_at) BETWEEN ? AND ?";
            $params[] = $startDate;
            $params[] = $endDate;
        }

        // 3. Search Filter
        if (!empty($search)) {
            $s = "%" . $search . "%";
            $where .= " AND (
                u.shop_name LIKE ? 
                OR u.name LIKE ? 
                OR u.bank_account_number LIKE ?
                OR o.order_number LIKE ?
            )";
            $params[] = $s; $params[] = $s; $params[] = $s; $params[] = $s;
        }

        // Count Total (Group by Order+Seller)
        // ต้องใช้ Subquery หรือ Count Distinct Pair เพราะ 1 แถวคือ (order_id, seller_id)
        $countSql = "SELECT COUNT(*) FROM (
                        SELECT oi.order_id 
                        FROM order_items oi 
                        JOIN orders o ON oi.order_id = o.id 
                        JOIN users u ON oi.seller_id = u.id 
                        $where
                        GROUP BY oi.order_id, oi.seller_id
                     ) as grouped_table";
        $stmt = $pdo->prepare($countSql);
        $stmt->execute($params);
        $totalItems = $stmt->fetchColumn();
        $totalPages = ceil($totalItems / $limit);

        // Fetch Data Query
        // Group by Order + Seller เพื่อรวมยอดเงินในออเดอร์เดียวกันของร้านนั้นๆ
        $sql = "SELECT 
                    o.id as order_id,
                    o.order_number,
                    o.created_at as order_date,
                    u.id as seller_id,
                    u.shop_name,
                    u.name as seller_name,
                    u.bank_name,
                    u.bank_account_number,
                    u.profile_image,
                    COUNT(oi.id) as items_count,
                    SUM(oi.seller_earning) as total_payout,
                    oi.payout_status,
                    MAX(oi.payout_date) as payout_date
                FROM order_items oi
                JOIN orders o ON oi.order_id = o.id
                JOIN users u ON oi.seller_id = u.id
                $where
                GROUP BY oi.order_id, oi.seller_id
                ORDER BY o.created_at DESC
                LIMIT $limit OFFSET $offset";
        
        $stmt = $pdo->prepare($sql);
        $stmt->execute($params);
        $payouts = $stmt->fetchAll(PDO::FETCH_ASSOC);

        // Enrich Data
        foreach ($payouts as &$row) {
            $row['total_payout_fmt'] = number_format($row['total_payout'], 2);
            $row['order_date_fmt'] = date('d/m/Y H:i', strtotime($row['order_date']));
            $row['payout_date_fmt'] = $row['payout_date'] ? date('d/m/Y H:i', strtotime($row['payout_date'])) : '-';
            $row['profile_image'] = (!empty($row['profile_image'])) 
                ? (strpos($row['profile_image'], 'http') === 0 ? $row['profile_image'] : '../../../' . $row['profile_image']) 
                : '../../../assets/images/no-image.png';
        }

        echo json_encode([
            'success' => true,
            'data' => $payouts,
            'pagination' => [
                'current_page' => $page,
                'total_pages' => $totalPages,
                'total_items' => $totalItems
            ]
        ]);
        exit();
    }

    // ==========================================
    //  ACTION: บันทึกการโอนเงิน (Payout) - ราย Order
    // ==========================================
    if ($action == 'confirm_payout') {
        $order_id = $_POST['order_id'];
        $seller_id = $_POST['seller_id'];
        $amount = $_POST['amount'];
        $note = $_POST['note'] ?? '';

        // อัปเดตเฉพาะ Items ของร้านนี้ ในออเดอร์นี้
        $sql = "UPDATE order_items oi
                JOIN orders o ON oi.order_id = o.id
                SET 
                    oi.payout_status = 'paid', 
                    oi.payout_date = NOW()
                WHERE 
                    oi.order_id = ?
                    AND oi.seller_id = ? 
                    AND oi.payout_status = 'pending'
                    AND o.status = 'completed'";
        
        $stmt = $pdo->prepare($sql);
        $stmt->execute([$order_id, $seller_id]);
        $updatedCount = $stmt->rowCount();

        if ($updatedCount > 0) {
            // ดึงเลข Order มาเก็บ Log
            $oStmt = $pdo->prepare("SELECT order_number FROM orders WHERE id = ?");
            $oStmt->execute([$order_id]);
            $orderNum = $oStmt->fetchColumn();

            logAdminAction($pdo, $admin_id, 'payout_order', 'order', $order_id, "โอนเงินออเดอร์ $orderNum ให้ร้านค้า ID:$seller_id รวม $amount บาท (Note: $note)");
            
            // --- Trigger Notification ---
            send_notification(
                $seller_id,
                "💸 เงินเข้าแล้ว: ฿$amount",
                "แอดมินได้โอนเงินค่าสินค้าจาก Order #$orderNum ให้คุณแล้ว",
                "wallet.php"
            );
            // -----------------------------

            echo json_encode(['success' => true, 'message' => "บันทึกการโอนเรียบร้อย"]);
        } else {
            echo json_encode(['success' => false, 'message' => 'ไม่พบรายการที่ต้องโอน หรือสถานะไม่ถูกต้อง']);
        }
        exit();
    }

} catch (Exception $e) {
    echo json_encode(['success' => false, 'message' => $e->getMessage()]);
}

function logAdminAction($pdo, $admin_id, $action, $target_type, $target_id, $details) {
    try {
        $sql = "INSERT INTO admin_logs (admin_id, action, target_type, target_id, details, ip_address, created_at) VALUES (?, ?, ?, ?, ?, ?, NOW())";
        $stmt = $pdo->prepare($sql);
        $stmt->execute([$admin_id, $action, $target_type, $target_id, $details, $_SERVER['REMOTE_ADDR'] ?? 'UNKNOWN']);
    } catch (Exception $e) {}
}
?>