<?php
// File: admin/modules/support/api.php
session_start();
require_once '../../../config/database.php';

header('Content-Type: application/json; charset=utf-8');

// Check Auth
if (!isset($_SESSION['admin_id'])) {
    http_response_code(401);
    echo json_encode(['success' => false, 'message' => 'Unauthorized']);
    exit();
}

$admin_id = $_SESSION['admin_id'];
$action = $_GET['action'] ?? $_POST['action'] ?? 'list';

try {
    switch ($action) {

        // ================================================================
        // 1. LIST TICKETS (with filters & pagination)
        // ================================================================
        case 'list':
            $page = max(1, intval($_GET['page'] ?? 1));
            $limit = 15;
            $offset = ($page - 1) * $limit;

            $where = ["1=1"];
            $params = [];

            // Filter: Search
            if (!empty($_GET['search'])) {
                $search = '%' . trim($_GET['search']) . '%';
                $where[] = "(t.ticket_number LIKE ? OR t.subject LIKE ? OR u.name LIKE ? OR u.email LIKE ?)";
                $params = array_merge($params, [$search, $search, $search, $search]);
            }

            // Filter: Status
            if (!empty($_GET['status'])) {
                $where[] = "t.status = ?";
                $params[] = $_GET['status'];
            }

            // Filter: Priority
            if (!empty($_GET['priority'])) {
                $where[] = "t.priority = ?";
                $params[] = $_GET['priority'];
            }

            // Filter: Category
            if (!empty($_GET['category'])) {
                $where[] = "t.category_id = ?";
                $params[] = $_GET['category'];
            }

            // Filter: Assigned Admin
            if (!empty($_GET['assigned'])) {
                if ($_GET['assigned'] === 'unassigned') {
                    $where[] = "t.assigned_admin_id IS NULL";
                } else {
                    $where[] = "t.assigned_admin_id = ?";
                    $params[] = $_GET['assigned'];
                }
            }

            $whereClause = implode(' AND ', $where);

            // Count Total
            $countSql = "SELECT COUNT(*) FROM support_tickets t 
                         LEFT JOIN users u ON t.user_id = u.id 
                         WHERE $whereClause";
            $stmt = $pdo->prepare($countSql);
            $stmt->execute($params);
            $total = $stmt->fetchColumn();
            $totalPages = ceil($total / $limit);

            // Fetch Data
            $sql = "SELECT t.*, 
                           u.name AS user_name, u.email AS user_email, u.phone AS user_phone, u.profile_image AS user_avatar,
                           c.name AS category_name, c.icon AS category_icon, c.color AS category_color,
                           o.order_number,
                           a.name AS assigned_admin_name,
                           (SELECT COUNT(*) FROM ticket_messages tm WHERE tm.ticket_id = t.id AND tm.is_read = 0 AND tm.sender_type = 'user') AS unread_count
                    FROM support_tickets t
                    LEFT JOIN users u ON t.user_id = u.id
                    LEFT JOIN ticket_categories c ON t.category_id = c.id
                    LEFT JOIN orders o ON t.order_id = o.id
                    LEFT JOIN admins a ON t.assigned_admin_id = a.id
                    WHERE $whereClause
                    ORDER BY 
                        CASE t.status 
                            WHEN 'open' THEN 1 
                            WHEN 'pending' THEN 2 
                            WHEN 'in_progress' THEN 3 
                            WHEN 'resolved' THEN 4 
                            WHEN 'closed' THEN 5 
                        END,
                        CASE t.priority 
                            WHEN 'urgent' THEN 1 
                            WHEN 'high' THEN 2 
                            WHEN 'medium' THEN 3 
                            WHEN 'low' THEN 4 
                        END,
                        t.created_at DESC
                    LIMIT $limit OFFSET $offset";
            
            $stmt = $pdo->prepare($sql);
            $stmt->execute($params);
            $tickets = $stmt->fetchAll(PDO::FETCH_ASSOC);

            // Format data
            foreach ($tickets as &$t) {
                $t['created_at_formatted'] = formatThaiDate($t['created_at']);
                $t['last_reply_formatted'] = $t['last_reply_at'] ? formatThaiDate($t['last_reply_at']) : '-';
            }

            echo json_encode([
                'success' => true,
                'data' => $tickets,
                'pagination' => [
                    'current_page' => $page,
                    'total_pages' => $totalPages,
                    'total_items' => $total,
                    'per_page' => $limit
                ]
            ]);
            break;


        // ================================================================
        // 2. GET TICKET DETAIL
        // ================================================================
        case 'get':
            $id = intval($_GET['id'] ?? 0);
            if (!$id) throw new Exception("Invalid ticket ID");

            // Ticket Info
            $sql = "SELECT t.*, 
                           u.name AS user_name, u.email AS user_email, u.phone AS user_phone, u.profile_image AS user_avatar,
                           c.name AS category_name, c.icon AS category_icon, c.color AS category_color,
                           o.order_number, o.total_amount AS order_total, o.status AS order_status,
                           a.name AS assigned_admin_name
                    FROM support_tickets t
                    LEFT JOIN users u ON t.user_id = u.id
                    LEFT JOIN ticket_categories c ON t.category_id = c.id
                    LEFT JOIN orders o ON t.order_id = o.id
                    LEFT JOIN admins a ON t.assigned_admin_id = a.id
                    WHERE t.id = ?";
            $stmt = $pdo->prepare($sql);
            $stmt->execute([$id]);
            $ticket = $stmt->fetch(PDO::FETCH_ASSOC);

            if (!$ticket) throw new Exception("Ticket not found");

            // Messages
            $sql = "SELECT m.*, 
                           CASE 
                               WHEN m.sender_type = 'user' THEN u.name 
                               WHEN m.sender_type = 'admin' THEN a.name 
                               ELSE 'ระบบ' 
                           END AS sender_name,
                           CASE 
                               WHEN m.sender_type = 'user' THEN u.profile_image 
                               WHEN m.sender_type = 'admin' THEN NULL 
                               ELSE NULL 
                           END AS sender_avatar
                    FROM ticket_messages m
                    LEFT JOIN users u ON m.sender_type = 'user' AND m.sender_id = u.id
                    LEFT JOIN admins a ON m.sender_type = 'admin' AND m.sender_id = a.id
                    WHERE m.ticket_id = ?
                    ORDER BY m.created_at ASC";
            $stmt = $pdo->prepare($sql);
            $stmt->execute([$id]);
            $messages = $stmt->fetchAll(PDO::FETCH_ASSOC);

            // Mark messages as read
            $pdo->prepare("UPDATE ticket_messages SET is_read = 1 WHERE ticket_id = ? AND sender_type = 'user'")
                ->execute([$id]);

            // Format
            $ticket['created_at_formatted'] = formatThaiDate($ticket['created_at']);
            foreach ($messages as &$m) {
                $m['created_at_formatted'] = formatThaiDate($m['created_at'], true);
                $m['attachments'] = $m['attachments'] ? json_decode($m['attachments'], true) : [];
            }

            echo json_encode([
                'success' => true,
                'ticket' => $ticket,
                'messages' => $messages
            ]);
            break;


        // ================================================================
        // 3. REPLY TO TICKET
        // ================================================================
        case 'reply':
            if ($_SERVER['REQUEST_METHOD'] !== 'POST') throw new Exception("Invalid Method");

            $ticket_id = intval($_POST['ticket_id'] ?? 0);
            $message = trim($_POST['message'] ?? '');
            $is_internal = intval($_POST['is_internal'] ?? 0);

            if (!$ticket_id || empty($message)) {
                throw new Exception("กรุณากรอกข้อความ");
            }

            // Check ticket exists
            $stmt = $pdo->prepare("SELECT id, status, user_id FROM support_tickets WHERE id = ?");
            $stmt->execute([$ticket_id]);
            $ticket = $stmt->fetch();
            if (!$ticket) throw new Exception("Ticket not found");

            // Handle attachments
            $attachments = [];
            if (!empty($_FILES['attachments']['name'][0])) {
                $upload_dir = __DIR__ . '/../../../assets/uploads/tickets/';
                if (!is_dir($upload_dir)) mkdir($upload_dir, 0755, true);

                foreach ($_FILES['attachments']['name'] as $key => $name) {
                    if ($_FILES['attachments']['error'][$key] === UPLOAD_ERR_OK) {
                        $ext = strtolower(pathinfo($name, PATHINFO_EXTENSION));
                        $allowed = ['jpg', 'jpeg', 'png', 'gif', 'pdf', 'doc', 'docx'];
                        if (!in_array($ext, $allowed)) continue;

                        $newName = 'ticket_' . $ticket_id . '_' . time() . '_' . $key . '.' . $ext;
                        if (move_uploaded_file($_FILES['attachments']['tmp_name'][$key], $upload_dir . $newName)) {
                            $attachments[] = [
                                'filename' => $name,
                                'path' => 'assets/uploads/tickets/' . $newName,
                                'size' => $_FILES['attachments']['size'][$key]
                            ];
                        }
                    }
                }
            }

            // Insert message
            $stmt = $pdo->prepare("INSERT INTO ticket_messages (ticket_id, sender_type, sender_id, message, attachments, is_internal) VALUES (?, 'admin', ?, ?, ?, ?)");
            $stmt->execute([
                $ticket_id,
                $admin_id,
                $message,
                !empty($attachments) ? json_encode($attachments) : null,
                $is_internal
            ]);

            // Update ticket
            $updates = [
                'last_reply_at' => date('Y-m-d H:i:s'),
                'last_reply_by' => 'admin'
            ];

            // Auto change status if open
            if ($ticket['status'] === 'open' && !$is_internal) {
                $updates['status'] = 'in_progress';
            }

            // Assign to current admin if unassigned
            $stmt = $pdo->prepare("SELECT assigned_admin_id FROM support_tickets WHERE id = ?");
            $stmt->execute([$ticket_id]);
            $current = $stmt->fetch();
            if (!$current['assigned_admin_id']) {
                $updates['assigned_admin_id'] = $admin_id;
            }

            $setClause = implode(', ', array_map(fn($k) => "$k = ?", array_keys($updates)));
            $pdo->prepare("UPDATE support_tickets SET $setClause WHERE id = ?")->execute([...array_values($updates), $ticket_id]);

            // Log
            logAdminAction($pdo, $admin_id, 'ticket_reply', 'ticket', $ticket_id, 
                ($is_internal ? '[Internal] ' : '') . mb_substr($message, 0, 100));

            echo json_encode(['success' => true, 'message' => 'ส่งข้อความเรียบร้อย']);
            break;


        // ================================================================
        // 4. UPDATE TICKET STATUS
        // ================================================================
        case 'update_status':
            if ($_SERVER['REQUEST_METHOD'] !== 'POST') throw new Exception("Invalid Method");

            $ticket_id = intval($_POST['ticket_id'] ?? 0);
            $status = $_POST['status'] ?? '';
            $valid_statuses = ['open', 'pending', 'in_progress', 'resolved', 'closed'];

            if (!$ticket_id || !in_array($status, $valid_statuses)) {
                throw new Exception("Invalid parameters");
            }

            $updates = ['status' => $status];
            
            if ($status === 'resolved') {
                $updates['resolved_at'] = date('Y-m-d H:i:s');
            } elseif ($status === 'closed') {
                $updates['closed_at'] = date('Y-m-d H:i:s');
            }

            $setClause = implode(', ', array_map(fn($k) => "$k = ?", array_keys($updates)));
            $pdo->prepare("UPDATE support_tickets SET $setClause WHERE id = ?")->execute([...array_values($updates), $ticket_id]);

            // Add system message
            $statusLabels = [
                'open' => 'เปิดใหม่',
                'pending' => 'รอดำเนินการ',
                'in_progress' => 'กำลังดำเนินการ',
                'resolved' => 'แก้ไขแล้ว',
                'closed' => 'ปิด Ticket'
            ];
            $pdo->prepare("INSERT INTO ticket_messages (ticket_id, sender_type, sender_id, message) VALUES (?, 'system', ?, ?)")
                ->execute([$ticket_id, $admin_id, "สถานะถูกเปลี่ยนเป็น: {$statusLabels[$status]}"]);

            logAdminAction($pdo, $admin_id, 'ticket_status', 'ticket', $ticket_id, "Status → $status");

            echo json_encode(['success' => true, 'message' => 'อัปเดตสถานะเรียบร้อย']);
            break;


        // ================================================================
        // 5. UPDATE TICKET PRIORITY
        // ================================================================
        case 'update_priority':
            if ($_SERVER['REQUEST_METHOD'] !== 'POST') throw new Exception("Invalid Method");

            $ticket_id = intval($_POST['ticket_id'] ?? 0);
            $priority = $_POST['priority'] ?? '';
            $valid_priorities = ['low', 'medium', 'high', 'urgent'];

            if (!$ticket_id || !in_array($priority, $valid_priorities)) {
                throw new Exception("Invalid parameters");
            }

            $pdo->prepare("UPDATE support_tickets SET priority = ? WHERE id = ?")->execute([$priority, $ticket_id]);
            
            logAdminAction($pdo, $admin_id, 'ticket_priority', 'ticket', $ticket_id, "Priority → $priority");

            echo json_encode(['success' => true, 'message' => 'อัปเดตความเร่งด่วนเรียบร้อย']);
            break;


        // ================================================================
        // 6. ASSIGN ADMIN
        // ================================================================
        case 'assign':
            if ($_SERVER['REQUEST_METHOD'] !== 'POST') throw new Exception("Invalid Method");

            $ticket_id = intval($_POST['ticket_id'] ?? 0);
            $assign_admin_id = $_POST['admin_id'] ?? null;

            if (!$ticket_id) throw new Exception("Invalid ticket ID");

            $assign_admin_id = $assign_admin_id ? intval($assign_admin_id) : null;
            
            $pdo->prepare("UPDATE support_tickets SET assigned_admin_id = ? WHERE id = ?")
                ->execute([$assign_admin_id, $ticket_id]);

            if ($assign_admin_id) {
                $stmt = $pdo->prepare("SELECT name FROM admins WHERE id = ?");
                $stmt->execute([$assign_admin_id]);
                $admin_name = $stmt->fetchColumn();

                $pdo->prepare("INSERT INTO ticket_messages (ticket_id, sender_type, sender_id, message, is_internal) VALUES (?, 'system', ?, ?, 1)")
                    ->execute([$ticket_id, $admin_id, "มอบหมายให้: $admin_name"]);
            }

            logAdminAction($pdo, $admin_id, 'ticket_assign', 'ticket', $ticket_id, "Assigned to Admin ID: $assign_admin_id");

            echo json_encode(['success' => true, 'message' => 'มอบหมายเรียบร้อย']);
            break;


        // ================================================================
        // 7. GET STATISTICS
        // ================================================================
        case 'stats':
            $stats = [];

            // Count by status
            $stmt = $pdo->query("SELECT status, COUNT(*) as count FROM support_tickets GROUP BY status");
            $statusCounts = $stmt->fetchAll(PDO::FETCH_KEY_PAIR);
            $stats['by_status'] = [
                'open' => $statusCounts['open'] ?? 0,
                'pending' => $statusCounts['pending'] ?? 0,
                'in_progress' => $statusCounts['in_progress'] ?? 0,
                'resolved' => $statusCounts['resolved'] ?? 0,
                'closed' => $statusCounts['closed'] ?? 0
            ];

            // Count urgent
            $stmt = $pdo->query("SELECT COUNT(*) FROM support_tickets WHERE priority = 'urgent' AND status NOT IN ('resolved','closed')");
            $stats['urgent_count'] = $stmt->fetchColumn();

            // Unread messages
            $stmt = $pdo->query("SELECT COUNT(DISTINCT ticket_id) FROM ticket_messages WHERE sender_type = 'user' AND is_read = 0");
            $stats['unread_tickets'] = $stmt->fetchColumn();

            // Today's tickets
            $stmt = $pdo->query("SELECT COUNT(*) FROM support_tickets WHERE DATE(created_at) = CURDATE()");
            $stats['today_count'] = $stmt->fetchColumn();

            // Average resolution time (hours)
            $stmt = $pdo->query("SELECT AVG(TIMESTAMPDIFF(HOUR, created_at, resolved_at)) FROM support_tickets WHERE resolved_at IS NOT NULL AND created_at >= DATE_SUB(NOW(), INTERVAL 30 DAY)");
            $stats['avg_resolution_hours'] = round($stmt->fetchColumn() ?? 0, 1);

            echo json_encode(['success' => true, 'stats' => $stats]);
            break;


        // ================================================================
        // 8. GET CATEGORIES
        // ================================================================
        case 'get_categories':
            $stmt = $pdo->query("SELECT * FROM ticket_categories WHERE status = 'active' ORDER BY sort_order ASC");
            echo json_encode(['success' => true, 'data' => $stmt->fetchAll(PDO::FETCH_ASSOC)]);
            break;


        // ================================================================
        // 9. GET ADMINS LIST (for assignment dropdown)
        // ================================================================
        case 'get_admins':
            $stmt = $pdo->query("SELECT id, name FROM admins ORDER BY name ASC");
            echo json_encode(['success' => true, 'data' => $stmt->fetchAll(PDO::FETCH_ASSOC)]);
            break;


        // ================================================================
        // 10. GET CANNED RESPONSES
        // ================================================================
        case 'get_canned':
            $category_id = $_GET['category_id'] ?? null;
            
            $sql = "SELECT * FROM ticket_canned_responses WHERE 1=1";
            $params = [];
            
            if ($category_id) {
                $sql .= " AND (category_id = ? OR category_id IS NULL)";
                $params[] = $category_id;
            }
            $sql .= " ORDER BY usage_count DESC, title ASC";
            
            $stmt = $pdo->prepare($sql);
            $stmt->execute($params);
            
            echo json_encode(['success' => true, 'data' => $stmt->fetchAll(PDO::FETCH_ASSOC)]);
            break;


        // ================================================================
        // 11. USE CANNED RESPONSE (increment counter)
        // ================================================================
        case 'use_canned':
            $id = intval($_POST['id'] ?? 0);
            if ($id) {
                $pdo->prepare("UPDATE ticket_canned_responses SET usage_count = usage_count + 1 WHERE id = ?")
                    ->execute([$id]);
            }
            echo json_encode(['success' => true]);
            break;


        default:
            echo json_encode(['success' => false, 'message' => 'Invalid action']);
    }

} catch (Exception $e) {
    http_response_code(400);
    echo json_encode(['success' => false, 'message' => $e->getMessage()]);
}


// ================================================================
// HELPER FUNCTIONS
// ================================================================

function formatThaiDate($datetime, $showTime = false) {
    if (!$datetime) return '-';
    $ts = strtotime($datetime);
    $thaiMonths = ['', 'ม.ค.', 'ก.พ.', 'มี.ค.', 'เม.ย.', 'พ.ค.', 'มิ.ย.', 'ก.ค.', 'ส.ค.', 'ก.ย.', 'ต.ค.', 'พ.ย.', 'ธ.ค.'];
    $d = date('j', $ts);
    $m = $thaiMonths[intval(date('n', $ts))];
    $y = date('Y', $ts) + 543 - 2500; // แสดงเป็น 69 แทน 2569
    
    if ($showTime) {
        return "$d $m $y " . date('H:i', $ts);
    }
    return "$d $m $y";
}

function logAdminAction($pdo, $admin_id, $action, $target_type, $target_id, $details) {
    try {
        $sql = "INSERT INTO admin_logs (admin_id, action, target_type, target_id, details, ip_address, created_at) VALUES (?, ?, ?, ?, ?, ?, NOW())";
        $stmt = $pdo->prepare($sql);
        $stmt->execute([$admin_id, $action, $target_type, $target_id, $details, $_SERVER['REMOTE_ADDR'] ?? 'UNKNOWN']);
    } catch (Exception $e) { /* silent */ }
}
?>