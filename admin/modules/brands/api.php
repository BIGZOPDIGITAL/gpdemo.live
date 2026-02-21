<?php
// admin/modules/brands/api.php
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
rate_limit($pdo, 'brands_api');

// Security: CSRF Check for write operations
csrf_check();

$action = $_GET['action'] ?? '';
$upload_dir = '../../../assets/uploads/brands/';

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
            $where .= " AND name LIKE :s";
            $params[':s'] = "%$search%";
        }

        // Count
        $stmt = $pdo->prepare("SELECT COUNT(*) FROM brands $where");
        $stmt->execute($params);
        $total_items = $stmt->fetchColumn();
        $total_pages = ceil($total_items / $limit);

        // Fetch
        $sql = "SELECT * FROM brands $where ORDER BY name ASC LIMIT :limit OFFSET :offset";
        $stmt = $pdo->prepare($sql);
        foreach ($params as $key => $val) $stmt->bindValue($key, $val);
        $stmt->bindValue(':limit', (int)$limit, PDO::PARAM_INT);
        $stmt->bindValue(':offset', (int)$offset, PDO::PARAM_INT);
        $stmt->execute();
        $data = $stmt->fetchAll(PDO::FETCH_ASSOC);

        // จัดการ Path รูปภาพ
        foreach ($data as &$item) {
            if (!empty($item['image'])) {
                $item['logo'] = $item['image']; 
            } else {
                $item['logo'] = 'assets/images/no-image.png';
            }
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
        $name = trim($_POST['name']);
        
        // Validate required fields
        if (empty($name)) {
            throw new Exception('กรุณากรอกชื่อแบรนด์');
        }
        
        // สร้างโฟลเดอร์ถ้ายังไม่มี
        if(!is_dir($upload_dir)) mkdir($upload_dir, 0755, true);

        $image_path = null;

        // จัดการรูปภาพ with validation
        if (isset($_FILES['image']) && $_FILES['image']['error'] === UPLOAD_ERR_OK) {
            $validation = validate_image_upload($_FILES['image']);
            if (!$validation['valid']) {
                throw new Exception($validation['error']);
            }
            
            $new_name = generate_safe_filename('brand', $validation['ext']);
            if (move_uploaded_file($_FILES['image']['tmp_name'], $upload_dir . $new_name)) {
                $image_path = 'assets/uploads/brands/' . $new_name;
                
                // ถ้าเป็นการแก้ไขและอัปรูปใหม่ ให้ลบรูปเก่า
                if ($id) {
                    $stmt = $pdo->prepare("SELECT image FROM brands WHERE id = ?");
                    $stmt->execute([$id]);
                    $old_img = $stmt->fetchColumn();
                    if ($old_img && file_exists('../../../' . $old_img)) {
                        @unlink('../../../' . $old_img);
                    }
                }
            }
        }

        if ($id) {
            // Update
            $sql = "UPDATE brands SET name = ?";
            $params = [$name];
            if ($image_path) {
                $sql .= ", image = ?";
                $params[] = $image_path;
            }
            $sql .= " WHERE id = ?";
            $params[] = $id;
            
            $pdo->prepare($sql)->execute($params);
            echo json_encode(['success' => true, 'id' => $id]);

        } else {
            // Insert
            $sql = "INSERT INTO brands (name, image) VALUES (?, ?)";
            $pdo->prepare($sql)->execute([$name, $image_path]);
            $newId = $pdo->lastInsertId();
            echo json_encode(['success' => true, 'id' => $newId]);
        }

    } catch (Exception $e) {
        echo json_encode(['success' => false, 'message' => $e->getMessage()]);
    }
}

// --- 3. Delete Data ---
elseif ($action == 'delete') {
    try {
        $id = $_POST['id'];

        // เช็คว่ามีสินค้าผูกอยู่ไหม
        $check = $pdo->prepare("SELECT COUNT(*) FROM products WHERE brand_id = ?");
        $check->execute([$id]);
        if ($check->fetchColumn() > 0) {
            throw new Exception("ไม่สามารถลบได้ เนื่องจากมีสินค้าภายใต้แบรนด์นี้");
        }

        // ลบรูปภาพ
        $stmt = $pdo->prepare("SELECT image FROM brands WHERE id = ?");
        $stmt->execute([$id]);
        $img = $stmt->fetchColumn();
        if ($img && file_exists('../../../' . $img)) {
            unlink('../../../' . $img);
        }

        // ลบข้อมูล
        $pdo->prepare("DELETE FROM brands WHERE id = ?")->execute([$id]);
        
        echo json_encode(['success' => true]);

    } catch (Exception $e) {
        echo json_encode(['success' => false, 'message' => $e->getMessage()]);
    }
}
?>