<?php
// admin/modules/banners/api.php
session_start();
require_once '../../../config/database.php';
require_once '../../includes/functions.php';
require_once '../../includes/security.php';

set_json_headers();

if (!isset($_SESSION['admin_logged_in'])) { 
    echo json_encode(['success' => false, 'message' => 'Unauthorized']); 
    exit(); 
}

// Security: Rate Limiting (60 requests/min)
rate_limit($pdo, 'banners_api');

// Security: CSRF Check for write operations
csrf_check();

$action = $_GET['action'] ?? '';
$upload_dir = '../../../assets/uploads/banners/';

// --- 1. Fetch Data ---
if ($action == 'fetch') {
    try {
        $page = isset($_GET['page']) ? (int)$_GET['page'] : 1;
        $limit = 10;
        $offset = ($page - 1) * $limit;
        $search = $_GET['search'] ?? '';

        $where = "WHERE 1=1";
        $params = [];

        if (!empty($search)) {
            $where .= " AND (title LIKE :s OR subtitle LIKE :s2)";
            $params[':s'] = "%$search%";
            $params[':s2'] = "%$search%";
        }
        
        $status = $_GET['status'] ?? '';
        if (!empty($status)) {
            $where .= " AND status = :status";
            $params[':status'] = $status;
        }

        // Count
        $stmt = $pdo->prepare("SELECT COUNT(*) FROM banners $where");
        $stmt->execute($params);
        $total_items = $stmt->fetchColumn();
        $total_pages = ceil($total_items / $limit);

        // Fetch
        $sql = "SELECT * FROM banners $where ORDER BY sort_order ASC, id DESC LIMIT :limit OFFSET :offset";
        $stmt = $pdo->prepare($sql);
        foreach ($params as $key => $val) $stmt->bindValue($key, $val);
        $stmt->bindValue(':limit', (int)$limit, PDO::PARAM_INT);
        $stmt->bindValue(':offset', (int)$offset, PDO::PARAM_INT);
        $stmt->execute();
        $data = $stmt->fetchAll(PDO::FETCH_ASSOC);

        foreach ($data as &$item) {
            $item['image'] = (!empty($item['image_path'])) ? $item['image_path'] : 'assets/images/no-image.png';
            // Decode styles JSON for frontend use
            $item['styles'] = $item['styles'] ? json_decode($item['styles'], true) : null;
        }

        echo json_encode([
            'success' => true,
            'data' => $data,
            'pagination' => [
                'current_page' => $page,
                'total_pages' => $total_pages,
                'total_items' => $total_items
            ]
        ]);

    } catch (Exception $e) {
        echo json_encode(['success' => false, 'message' => $e->getMessage()]);
    }
}

// --- 2. Save Data ---
elseif ($action == 'save') {
    try {
        $id = $_POST['id'] ?? '';
        $title = trim($_POST['title']);
        $subtitle = trim($_POST['subtitle'] ?? '');
        $link_url = trim($_POST['link_url']);
        $sort_order = (int)$_POST['sort_order'];
        $status = $_POST['status'];
        $styles_raw = $_POST['styles'] ?? null;

        // Validate & sanitize styles JSON
        $styles = null;
        if ($styles_raw) {
            $decoded = json_decode($styles_raw, true);
            if (json_last_error() === JSON_ERROR_NONE) {
                $styles = json_encode($decoded, JSON_UNESCAPED_UNICODE);
            }
        }

        if(!is_dir($upload_dir)) mkdir($upload_dir, 0777, true);
        
        $image_path = null;

        // Upload Image
        if (isset($_FILES['image']) && $_FILES['image']['error'] === 0) {
            $ext = strtolower(pathinfo($_FILES['image']['name'], PATHINFO_EXTENSION));
            $allowed = ['jpg','jpeg','png','gif','webp','svg'];
            if (!in_array($ext, $allowed)) throw new Exception("ไฟล์ไม่รองรับ กรุณาใช้ jpg, png, gif, webp");

            $new_name = 'banner_' . uniqid() . '.' . $ext;
            if (move_uploaded_file($_FILES['image']['tmp_name'], $upload_dir . $new_name)) {
                $image_path = 'assets/uploads/banners/' . $new_name;
                
                // ลบรูปเก่า
                if ($id) {
                    $stmt = $pdo->prepare("SELECT image_path FROM banners WHERE id = ?");
                    $stmt->execute([$id]);
                    $old = $stmt->fetchColumn();
                    if ($old && file_exists('../../../' . $old)) unlink('../../../' . $old);
                }
            }
        }

        if ($id) {
            // Update
            $sql = "UPDATE banners SET title=?, subtitle=?, link_url=?, sort_order=?, status=?, styles=?";
            $params = [$title, $subtitle ?: null, $link_url, $sort_order, $status, $styles];
            
            if ($image_path) {
                $sql .= ", image_path=?";
                $params[] = $image_path;
            }
            
            $sql .= " WHERE id=?";
            $params[] = $id;
            
            $pdo->prepare($sql)->execute($params);

        } else {
            // Insert
            if (!$image_path) throw new Exception("กรุณาอัปโหลดรูปภาพ");
            
            $sql = "INSERT INTO banners (title, subtitle, image_path, link_url, styles, sort_order, status) VALUES (?, ?, ?, ?, ?, ?, ?)";
            $pdo->prepare($sql)->execute([$title, $subtitle ?: null, $image_path, $link_url, $styles, $sort_order, $status]);
        }

        echo json_encode(['success' => true]);

    } catch (Exception $e) {
        echo json_encode(['success' => false, 'message' => $e->getMessage()]);
    }
}

// --- 3. Bulk Update Status ---
elseif ($action == 'bulk_status') {
    try {
        $ids = json_decode($_POST['ids'] ?? '[]', true);
        $status = $_POST['status'] ?? '';
        
        if (empty($ids) || !is_array($ids)) {
            echo json_encode(['success' => false, 'message' => 'No items selected']);
            exit;
        }
        
        if (!in_array($status, ['active', 'hidden'])) {
            echo json_encode(['success' => false, 'message' => 'Invalid status']);
            exit;
        }
        
        $placeholders = implode(',', array_fill(0, count($ids), '?'));
        $params = array_merge([$status], $ids);
        
        $stmt = $pdo->prepare("UPDATE banners SET status = ? WHERE id IN ($placeholders)");
        $stmt->execute($params);
        
        echo json_encode(['success' => true, 'message' => 'Updated ' . count($ids) . ' items']);
    } catch (Exception $e) {
        echo json_encode(['success' => false, 'message' => $e->getMessage()]);
    }
}

// --- 4. Bulk Delete ---
elseif ($action == 'bulk_delete') {
    try {
        $ids = json_decode($_POST['ids'] ?? '[]', true);
        
        if (empty($ids) || !is_array($ids)) {
            echo json_encode(['success' => false, 'message' => 'No items selected']);
            exit;
        }
        
        foreach ($ids as $id) {
            $id = (int)$id;
            
            $stmt = $pdo->prepare("SELECT image_path FROM banners WHERE id = ?");
            $stmt->execute([$id]);
            $img = $stmt->fetchColumn();
            
            if ($img && file_exists('../../../' . $img)) {
                @unlink('../../../' . $img);
            }
            
            $pdo->prepare("DELETE FROM banners WHERE id = ?")->execute([$id]);
        }
        
        echo json_encode(['success' => true, 'message' => 'Deleted ' . count($ids) . ' items']);
    } catch (Exception $e) {
        echo json_encode(['success' => false, 'message' => $e->getMessage()]);
    }
}

// --- 5. Delete Data ---
elseif ($action == 'delete') {
    try {
        $id = $_POST['id'];
        
        $stmt = $pdo->prepare("SELECT image_path FROM banners WHERE id = ?");
        $stmt->execute([$id]);
        $img = $stmt->fetchColumn();
        
        if ($img && file_exists('../../../' . $img)) unlink('../../../' . $img);
        
        $pdo->prepare("DELETE FROM banners WHERE id = ?")->execute([$id]);
        
        echo json_encode(['success' => true]);

    } catch (Exception $e) {
        echo json_encode(['success' => false, 'message' => $e->getMessage()]);
    }
}
?>