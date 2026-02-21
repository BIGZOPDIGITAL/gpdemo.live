<?php
// GP.Parts Admin - chats/api.php
session_start();
require_once '../../../config/database.php';
require_once '../../includes/security.php';

set_json_headers();

if (!isset($_SESSION['admin_id'])) {
    echo json_encode(['success' => false, 'message' => 'Unauthorized']);
    exit();
}

// Security: Rate Limiting (60 requests/min)
rate_limit($pdo, 'chats_api');

// Security: CSRF Check for write operations
csrf_check();

$admin_id   = $_SESSION['admin_id'];
$admin_name = $_SESSION['admin_name'] ?? 'Admin';
$action     = $_REQUEST['action'] ?? '';

try {

    // ==========================================
    //  ACTION: Get Chats List
    // ==========================================
    if ($action == 'get_chats') {
        $page   = max(1, (int)($_GET['page'] ?? 1));
        $limit  = 20;
        $offset = ($page - 1) * $limit;

        $whereConditions = [];
        $params = [];

        // Filter: Search
        if (!empty($_GET['search'])) {
            $s = "%" . $_GET['search'] . "%";
            $whereConditions[] = "(p.name LIKE ? OR u.name LIKE ? OR u.email LIKE ? OR base.last_message LIKE ?)";
            $params[] = $s; $params[] = $s; $params[] = $s; $params[] = $s;
        }

        // Filter: Status
        if (isset($_GET['status']) && $_GET['status'] !== '') {
            if ($_GET['status'] === 'pending') {
                $whereConditions[] = "base.unread_count > 0";
            } elseif ($_GET['status'] === 'replied') {
                $whereConditions[] = "base.has_admin_reply = 1";
            }
        }

        // Filter: Date
        if (!empty($_GET['date'])) {
            $whereConditions[] = "DATE(base.last_message_at) = ?";
            $params[] = $_GET['date'];
        }

        $whereClause = !empty($whereConditions) ? "WHERE " . implode(" AND ", $whereConditions) : "";

        // Export CSV
        if ($action === 'export_csv') {
            header('Content-Type: text/csv; charset=utf-8');
            header('Content-Disposition: attachment; filename="chats_' . date('Ymd_His') . '.csv"');
            $out = fopen('php://output', 'w');
            fprintf($out, chr(0xEF).chr(0xBB).chr(0xBF));

            fputcsv($out, ['สินค้า','ลูกค้า','อีเมล','ข้อความล่าสุด','เวลา','สถานะ']);

            $sql = "SELECT 
                        base.product_id,
                        base.user_id,
                        p.name as product_name,
                        u.name as customer_name,
                        u.email as customer_email,
                        lm.message as last_message,
                        base.last_message_at,
                        CASE WHEN base.unread_count > 0 THEN 'รอตอบ' ELSE 'ตอบแล้ว' END as status
                    FROM (
                        SELECT 
                            product_id,
                            user_id,
                            MAX(created_at) as last_message_at,
                            SUM(CASE WHEN sender_type = 'user' AND is_read = 0 THEN 1 ELSE 0 END) as unread_count,
                            SUM(CASE WHEN sender_type = 'admin' THEN 1 ELSE 0 END) as has_admin_reply
                        FROM product_inquiries
                        GROUP BY product_id, user_id
                    ) base
                    LEFT JOIN products p ON base.product_id = p.id
                    LEFT JOIN users u ON base.user_id = u.id
                    LEFT JOIN product_inquiries lm ON lm.product_id = base.product_id 
                        AND lm.user_id = base.user_id 
                        AND lm.created_at = base.last_message_at
                    $whereClause
                    ORDER BY base.last_message_at DESC";

            $stmt = $pdo->prepare($sql);
            $stmt->execute($params);
            while ($row = $stmt->fetch(PDO::FETCH_ASSOC)) {
                fputcsv($out, [
                    $row['product_name'],
                    $row['customer_name'],
                    $row['customer_email'],
                    mb_substr($row['last_message'], 0, 100),
                    date('d/m/Y H:i', strtotime($row['last_message_at'])),
                    $row['status']
                ]);
            }
            fclose($out);
            exit();
        }

        // Count Total
        $sql_count = "SELECT COUNT(*) FROM (
            SELECT product_id, user_id
            FROM product_inquiries pi
            GROUP BY product_id, user_id
        ) base_count
        LEFT JOIN products p ON base_count.product_id = p.id
        LEFT JOIN users u ON base_count.user_id = u.id";

        if (!empty($whereConditions)) {
            // For count, we need to build base with full data - Optimized
            $sql_count = "SELECT COUNT(*) FROM (
                SELECT 
                    product_id,
                    user_id,
                    MAX(created_at) as last_message_at,
                    SUM(CASE WHEN sender_type = 'user' AND is_read = 0 THEN 1 ELSE 0 END) as unread_count,
                    SUM(CASE WHEN sender_type = 'admin' THEN 1 ELSE 0 END) as has_admin_reply
                FROM product_inquiries
                GROUP BY product_id, user_id
            ) base
            LEFT JOIN products p ON base.product_id = p.id
            LEFT JOIN users u ON base.user_id = u.id
            LEFT JOIN (
                SELECT product_id, user_id, message, created_at
                FROM product_inquiries pi1
                WHERE created_at = (
                    SELECT MAX(created_at) FROM product_inquiries pi2 
                    WHERE pi2.product_id = pi1.product_id AND pi2.user_id = pi1.user_id
                )
            ) lm ON lm.product_id = base.product_id AND lm.user_id = base.user_id
            $whereClause";
        }

        $stmt = $pdo->prepare($sql_count);
        $stmt->execute($params);
        $totalChats = (int)$stmt->fetchColumn();
        $totalPages = (int)ceil($totalChats / $limit);

        // Get Chats - Optimized query using JOIN instead of subqueries
        $sql = "SELECT 
                    base.product_id,
                    base.user_id,
                    p.name as product_name,
                    p.price as product_price,
                    p.images as product_images,
                    u.name as customer_name,
                    u.email as customer_email,
                    lm.message as last_message,
                    base.last_message_at,
                    base.unread_count,
                    base.has_admin_reply
                FROM (
                    SELECT 
                        product_id,
                        user_id,
                        MAX(created_at) as last_message_at,
                        SUM(CASE WHEN sender_type = 'user' AND is_read = 0 THEN 1 ELSE 0 END) as unread_count,
                        SUM(CASE WHEN sender_type = 'admin' THEN 1 ELSE 0 END) as has_admin_reply
                    FROM product_inquiries
                    GROUP BY product_id, user_id
                ) base
                LEFT JOIN products p ON base.product_id = p.id
                LEFT JOIN users u ON base.user_id = u.id
                LEFT JOIN product_inquiries lm ON lm.product_id = base.product_id 
                    AND lm.user_id = base.user_id 
                    AND lm.created_at = base.last_message_at
                $whereClause
                ORDER BY base.last_message_at DESC
                LIMIT $limit OFFSET $offset";

        $stmt = $pdo->prepare($sql);
        $stmt->execute($params);
        $chats = $stmt->fetchAll(PDO::FETCH_ASSOC);

        // Format data
        foreach ($chats as &$chat) {
            $images = json_decode($chat['product_images'] ?? '[]', true);
            if (!empty($images)) {
                $img = $images[0];
                $chat['product_image'] = (strpos($img, 'http') === 0) ? $img : '../../../' . $img;
            } else {
                $chat['product_image'] = '../../../assets/images/no-image.png';
            }

            $diff = time() - strtotime($chat['last_message_at']);
            if ($diff < 60)          $ago = $diff . ' วิที่แล้ว';
            elseif ($diff < 3600)    $ago = floor($diff/60) . ' นาทีที่แล้ว';
            elseif ($diff < 86400)   $ago = floor($diff/3600) . ' ชม.ที่แล้ว';
            elseif ($diff < 604800)  $ago = floor($diff/86400) . ' วันที่แล้ว';
            else                     $ago = date('d/m/Y', strtotime($chat['last_message_at']));

            $chat['last_message_time'] = date('d/m/Y H:i', strtotime($chat['last_message_at']));
            $chat['last_message_ago'] = $ago;
            $chat['unread_count'] = (int)$chat['unread_count'];

            unset($chat['product_images']);
        }

        echo json_encode([
            'success' => true,
            'data' => $chats,
            'pagination' => [
                'current_page' => $page,
                'total_pages' => $totalPages,
                'total_items' => $totalChats
            ]
        ]);
        exit();
    }

    // ==========================================
    //  ACTION: Send Reply
    // ==========================================
    if ($action == 'send_reply') {
        $product_id = (int)$_POST['product_id'];
        $user_id = (int)$_POST['user_id'];
        $message = trim($_POST['message'] ?? '');

        if (!$product_id || !$user_id || empty($message)) {
            echo json_encode(['success' => false, 'message' => 'ข้อมูลไม่ครบ']);
            exit();
        }

        // Insert message
        $stmt = $pdo->prepare("
            INSERT INTO product_inquiries 
            (product_id, user_id, session_id, sender_type, message, is_read, created_at) 
            VALUES (?, ?, '', 'admin', ?, 0, NOW())
        ");
        $stmt->execute([$product_id, $user_id, $message]);

        // Log Admin Action
        try {
            $pdo->prepare("INSERT INTO admin_logs (admin_id, action, target_type, target_id, details, ip_address, created_at) 
                           VALUES (?, 'chat_reply', 'product_inquiry', ?, ?, ?, NOW())")
                ->execute([
                    $admin_id, 
                    $product_id, 
                    "ตอบแชท User ID: $user_id, Product ID: $product_id",
                    $_SERVER['REMOTE_ADDR'] ?? 'UNKNOWN'
                ]);
        } catch (Exception $e) {
            // Silent fail
        }

        echo json_encode(['success' => true]);
        exit();
    }

    // ==========================================
    //  ACTION: Mark as Read
    // ==========================================
    if ($action == 'mark_as_read') {
        $product_id = (int)$_POST['product_id'];
        $user_id = (int)$_POST['user_id'];

        if (!$product_id || !$user_id) {
            echo json_encode(['success' => false, 'message' => 'ข้อมูลไม่ครบ']);
            exit();
        }

        $pdo->prepare("UPDATE product_inquiries SET is_read = 1 
                       WHERE product_id = ? AND user_id = ? AND sender_type = 'user' AND is_read = 0")
            ->execute([$product_id, $user_id]);

        echo json_encode(['success' => true]);
        exit();
    }

} catch (Exception $e) {
    echo json_encode(['success' => false, 'message' => $e->getMessage()]);
}
?>