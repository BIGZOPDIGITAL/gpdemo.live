<?php
// admin/modules/qc_inspection/api.php
session_start();
require_once '../../../config/database.php';
require_once '../../includes/security.php';

set_json_headers();

if (!isset($_SESSION['admin_logged_in'])) { 
    echo json_encode(['success' => false, 'message' => 'Unauthorized']); 
    exit(); 
}

// Security: Rate Limiting (60 requests/min)
rate_limit($pdo, 'qc_api');

// Security: CSRF Check for write operations
csrf_check();

$action = $_GET['action'] ?? $_POST['action'] ?? '';
$admin_id = $_SESSION['admin_id'] ?? 1;

// ============================================================
// HELPER: Get category hierarchy IDs (for saving)
// Returns [category_id_1, category_id_2, category_id_3]
// ============================================================
function getCategoryHierarchy($pdo, $categoryId) {
    if (empty($categoryId)) {
        return [null, null, null];
    }
    
    // Build path from bottom to top
    $path = [];
    $currentId = $categoryId;
    $visited = [];
    
    while ($currentId && !in_array($currentId, $visited)) {
        $visited[] = $currentId;
        $stmt = $pdo->prepare("SELECT id, parent_id FROM categories WHERE id = ?");
        $stmt->execute([$currentId]);
        $cat = $stmt->fetch();
        
        if ($cat) {
            array_unshift($path, $cat['id']);
            $currentId = $cat['parent_id'];
        } else {
            break;
        }
    }
    
    // Map to 3 levels
    $result = [null, null, null];
    foreach ($path as $idx => $id) {
        if ($idx < 3) {
            $result[$idx] = $id;
        }
    }
    
    return $result;
}

// =====================================================
// ACTION: STATS (สถิติ)
// =====================================================
if ($action == 'stats') {
    try {
        $stats = [];
        $stats['pending'] = $pdo->query("SELECT COUNT(*) FROM qc_inspections WHERE qc_status='pending'")->fetchColumn();
        $stats['passed'] = $pdo->query("SELECT COUNT(*) FROM qc_inspections WHERE qc_status='passed'")->fetchColumn();
        $stats['rejected'] = $pdo->query("SELECT COUNT(*) FROM qc_inspections WHERE qc_status='rejected'")->fetchColumn();
        $stats['total'] = $pdo->query("SELECT COUNT(*) FROM qc_inspections")->fetchColumn();
        
        echo json_encode(['success' => true, 'stats' => $stats]);
    } catch (Exception $e) {
        error_log("QC API stats error: " . $e->getMessage());
        echo json_encode(['success' => false, 'message' => 'เกิดข้อผิดพลาดในการดึงสถิติ']);
    }
    exit;
}

// =====================================================
// ACTION: FETCH (ดึงข้อมูลพร้อม Pagination)
// =====================================================
if ($action == 'fetch') {
    try {
        $page = isset($_GET['page']) ? (int)$_GET['page'] : 1;
        $limit = 10;
        $offset = ($page - 1) * $limit;
        
        $search = $_GET['search'] ?? '';
        $seller_id = $_GET['seller_id'] ?? '';
        $category_id = $_GET['category_id'] ?? '';
        $brand_id = $_GET['brand_id'] ?? '';
        $qc_status = $_GET['qc_status'] ?? '';

        $where = "WHERE 1=1";
        $params = [];
        
        if (!empty($search)) {
            $where .= " AND (q.name LIKE :search OR q.id LIKE :search_id)";
            $params[':search'] = "%$search%";
            $params[':search_id'] = "%$search%";
        }

        if (!empty($seller_id)) {
            $where .= " AND q.seller_id = :seller_id";
            $params[':seller_id'] = $seller_id;
        }

        // Category filter with 3-level support
        if (!empty($category_id)) {
            // ใช้ category_id_1, 2, 3 ถ้ามี
            $where .= " AND (q.category_id = :cat_id OR q.category_id_1 = :cat_id1 OR q.category_id_2 = :cat_id2 OR q.category_id_3 = :cat_id3)";
            $params[':cat_id'] = $category_id;
            $params[':cat_id1'] = $category_id;
            $params[':cat_id2'] = $category_id;
            $params[':cat_id3'] = $category_id;
        }

        if (!empty($brand_id)) {
            $where .= " AND q.brand_id = :brand_id";
            $params[':brand_id'] = $brand_id;
        }

        if (!empty($qc_status)) {
            $where .= " AND q.qc_status = :qc_status";
            $params[':qc_status'] = $qc_status;
        }

        $sql_count = "SELECT COUNT(*) FROM qc_inspections q $where";
        $stmt = $pdo->prepare($sql_count);
        $stmt->execute($params);
        $total_items = $stmt->fetchColumn();
        $total_pages = ceil($total_items / $limit);

        $sql = "SELECT q.*, 
                       u.name as seller_name,
                       b.name as brand_name, 
                       c.name_th as category_name,
                       (SELECT COUNT(*) FROM qc_messages WHERE qc_id = q.id AND sender_type = 'user' AND is_read = 0) as unread_count
                FROM qc_inspections q
                LEFT JOIN users u ON q.seller_id = u.id
                LEFT JOIN brands b ON q.brand_id = b.id
                LEFT JOIN categories c ON q.category_id = c.id
                $where
                ORDER BY q.created_at DESC
                LIMIT :limit OFFSET :offset";
        
        $stmt = $pdo->prepare($sql);
        
        foreach ($params as $key => $val) {
            $stmt->bindValue($key, $val);
        }
        $stmt->bindValue(':limit', (int)$limit, PDO::PARAM_INT);
        $stmt->bindValue(':offset', (int)$offset, PDO::PARAM_INT);
        
        $stmt->execute();
        $items = $stmt->fetchAll(PDO::FETCH_ASSOC);

        foreach ($items as &$item) {
            $images = json_decode($item['qc_images'], true);
            $item['thumb'] = !empty($images) && is_array($images) ? '../../../' . $images[0] : null;
            $item['price_fmt'] = number_format($item['price']);
            $item['created_at_fmt'] = date('d/m/Y', strtotime($item['created_at']));
        }

        echo json_encode([
            'success' => true,
            'data' => $items,
            'pagination' => [
                'current_page' => $page,
                'total_pages' => $total_pages,
                'total_items' => $total_items
            ]
        ]);

    } catch (Exception $e) {
        error_log("QC API fetch error: " . $e->getMessage());
        echo json_encode(['success' => false, 'message' => 'เกิดข้อผิดพลาดในการดึงข้อมูล']);
    }
    exit;
}

// =====================================================
// ACTION: GET MESSAGES (ดึงข้อความแชท)
// =====================================================
if ($action == 'get_messages') {
    try {
        $qc_id = (int)($_GET['qc_id'] ?? 0);
        if (!$qc_id) throw new Exception('Missing qc_id');
        
        // Mark user messages as read
        $pdo->prepare("UPDATE qc_messages SET is_read = 1 WHERE qc_id = ? AND sender_type = 'user'")->execute([$qc_id]);
        
        // Fetch all messages
        $stmt = $pdo->prepare("
            SELECT m.*, 
                   CASE WHEN m.sender_type = 'user' THEN u.name ELSE a.name END as sender_name
            FROM qc_messages m
            LEFT JOIN users u ON m.sender_type = 'user' AND m.sender_id = u.id
            LEFT JOIN admins a ON m.sender_type = 'admin' AND m.sender_id = a.id
            WHERE m.qc_id = ?
            ORDER BY m.created_at ASC
        ");
        $stmt->execute([$qc_id]);
        $messages = $stmt->fetchAll(PDO::FETCH_ASSOC);
        
        echo json_encode(['success' => true, 'data' => $messages]);
        
    } catch (Exception $e) {
        error_log("QC API get_messages error: " . $e->getMessage());
        echo json_encode(['success' => false, 'message' => 'เกิดข้อผิดพลาดในการดึงข้อความ']);
    }
    exit;
}

// =====================================================
// ACTION: SEND MESSAGE (ส่งข้อความแชท)
// =====================================================
if ($action == 'send_message') {
    try {
        $qc_id = (int)($_POST['qc_id'] ?? 0);
        $message = trim($_POST['message'] ?? '');
        
        if (!$qc_id) throw new Exception('Missing qc_id');
        if (empty($message)) throw new Exception('Empty message');
        
        $pdo->prepare("INSERT INTO qc_messages (qc_id, sender_type, sender_id, message, created_at) VALUES (?, 'admin', ?, ?, NOW())")
            ->execute([$qc_id, $admin_id, $message]);
        
        echo json_encode(['success' => true, 'id' => $pdo->lastInsertId()]);
        
    } catch (Exception $e) {
        error_log("QC API send_message error: " . $e->getMessage());
        echo json_encode(['success' => false, 'message' => 'เกิดข้อผิดพลาดในการส่งข้อความ']);
    }
    exit;
}

// =====================================================
// ACTION: SAVE (บันทึก/แก้ไข QC Item)
// =====================================================
if ($action == 'save') {
    try {
        $pdo->beginTransaction();

        $id = $_POST['id'] ?? '';
        $seller_id = $_POST['seller_id'];
        $seller_note = $_POST['seller_note'] ?? '';
        $category_id = $_POST['category_id'];
        $brand_id = $_POST['brand_id'];
        $name = $_POST['name'];
        $description = $_POST['description'] ?? '';
        $price = $_POST['price'];
        $original_price = !empty($_POST['original_price']) ? $_POST['original_price'] : null;
        $condition_type = $_POST['condition_type'];
        $condition_percent = $_POST['condition_percent'] ?? 85;
        
        // รับค่า ตำแหน่งจัดเก็บคลังสินค้า (WMS)
        $warehouse_location_id = !empty($_POST['warehouse_location_id']) ? $_POST['warehouse_location_id'] : null;
        
        // Get category hierarchy (3 levels)
        list($category_id_1, $category_id_2, $category_id_3) = getCategoryHierarchy($pdo, $category_id);
        
        // Compatible Models (Tagify format)
        $models_input = $_POST['compatible_models'] ?? '';
        $models_json = json_decode($models_input, true);
        if(is_array($models_json)) {
            $models_arr = array_column($models_json, 'value');
        } else {
            $models_arr = array_filter(array_map('trim', explode(',', $models_input)));
        }
        $compatible_models = json_encode($models_arr);
        
        // QC Checklist
        $checklist_data = $_POST['qc_checklist'] ?? [];
        $qc_checklist = json_encode($checklist_data);
        
        $qc_notes = $_POST['qc_notes'] ?? '';
        
        // SEO
        $seo_title = $_POST['seo_title'] ?? '';
        $seo_description = $_POST['seo_description'] ?? '';
        $seo_keywords = '';
        if(!empty($_POST['seo_keywords'])) {
            $k_json = json_decode($_POST['seo_keywords'], true);
            if(is_array($k_json)) {
                $k_arr = array_column($k_json, 'value');
                $seo_keywords = implode(',', $k_arr);
            } else {
                $seo_keywords = $_POST['seo_keywords'];
            }
        }

        $qc_inspector_id = $admin_id;

        if ($id) {
            // UPDATE
            $sql = "UPDATE qc_inspections SET 
                    seller_id=?, seller_note=?, category_id=?, category_id_1=?, category_id_2=?, category_id_3=?,
                    brand_id=?, name=?, description=?, 
                    price=?, original_price=?, condition_type=?, condition_percent=?, 
                    compatible_models=?, qc_checklist=?, qc_notes=?, qc_inspector_id=?, warehouse_location_id=?,
                    seo_title=?, seo_description=?, seo_keywords=?
                    WHERE id=?";
            $pdo->prepare($sql)->execute([
                $seller_id, $seller_note, $category_id, $category_id_1, $category_id_2, $category_id_3,
                $brand_id, $name, $description,
                $price, $original_price, $condition_type, $condition_percent,
                $compatible_models, $qc_checklist, $qc_notes, $qc_inspector_id, $warehouse_location_id,
                $seo_title, $seo_description, $seo_keywords, $id
            ]);
        } else {
            // INSERT
            $sql = "INSERT INTO qc_inspections 
                    (seller_id, seller_note, category_id, category_id_1, category_id_2, category_id_3,
                     brand_id, name, description, price, original_price, 
                     condition_type, condition_percent, compatible_models, qc_checklist, qc_notes, qc_inspector_id, warehouse_location_id,
                     seo_title, seo_description, seo_keywords, qc_status, created_at) 
                    VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, 'pending', NOW())";
            $pdo->prepare($sql)->execute([
                $seller_id, $seller_note, $category_id, $category_id_1, $category_id_2, $category_id_3,
                $brand_id, $name, $description,
                $price, $original_price, $condition_type, $condition_percent,
                $compatible_models, $qc_checklist, $qc_notes, $qc_inspector_id, $warehouse_location_id,
                $seo_title, $seo_description, $seo_keywords
            ]);
            $id = $pdo->lastInsertId();
        }

        // =====================================================
        // IMAGE HANDLING (Same as Products Module)
        // =====================================================
        $upload_dir = '../../../assets/uploads/qc/';
        if(!is_dir($upload_dir)) mkdir($upload_dir, 0777, true);

        // Get existing images from DB
        $stmt_old_imgs = $pdo->prepare("SELECT qc_images FROM qc_inspections WHERE id = ?");
        $stmt_old_imgs->execute([$id]);
        $old_images_json = $stmt_old_imgs->fetchColumn();
        $db_images = json_decode($old_images_json, true) ?: [];

        // Get images to keep (from form - same format as products)
        $existing_images_data = isset($_POST['existing_images_data']) ? json_decode($_POST['existing_images_data'], true) : [];
        $kept_paths = array_column($existing_images_data, 'path');

        // Delete removed images
        $images_to_delete = array_diff($db_images, $kept_paths);
        foreach ($images_to_delete as $del_path) {
            $real_path = '../../../' . $del_path;
            if (file_exists($real_path)) unlink($real_path);
        }

        // Start with kept images
        $all_images = $kept_paths;

        // Upload new images with validation
        if(isset($_FILES['new_images']) && !empty($_FILES['new_images']['name'][0])) {
            $new_alts = $_POST['new_images_alt'] ?? [];
            $count = count($_FILES['new_images']['name']);
            for($i=0; $i<$count; $i++) {
                if($_FILES['new_images']['error'][$i] !== UPLOAD_ERR_OK) continue;
                
                // Validate image
                $validation = validate_image_upload_multi($_FILES['new_images'], $i);
                if(!$validation['valid']) {
                    error_log('QC image upload validation failed: ' . $validation['error']);
                    continue;
                }
                
                $new_name = generate_safe_filename('qc', $validation['ext']);
                if(move_uploaded_file($_FILES['new_images']['tmp_name'][$i], $upload_dir . $new_name)) {
                    $all_images[] = 'assets/uploads/qc/' . $new_name;
                }
            }
        }

        // Update qc_images in DB
        $pdo->prepare("UPDATE qc_inspections SET qc_images = ? WHERE id = ?")
            ->execute([json_encode($all_images), $id]);

        // =====================================================
        // QC CHECKLIST IMAGES HANDLING
        // =====================================================
        
        // Get existing checklist images from DB
        $stmt_old_checklist = $pdo->prepare("SELECT qc_checklist_images FROM qc_inspections WHERE id = ?");
        $stmt_old_checklist->execute([$id]);
        $old_checklist_json = $stmt_old_checklist->fetchColumn();
        $db_checklist_images = json_decode($old_checklist_json, true) ?: [];

        // Get checklist images to keep (from form)
        $existing_checklist_images = isset($_POST['existing_checklist_images']) ? json_decode($_POST['existing_checklist_images'], true) : [];
        $kept_checklist_paths = array_column($existing_checklist_images, 'path');

        // Delete removed checklist images
        $checklist_to_delete = array_diff($db_checklist_images, $kept_checklist_paths);
        foreach ($checklist_to_delete as $del_path) {
            $real_path = '../../../' . $del_path;
            if (file_exists($real_path)) unlink($real_path);
        }

        // Start with kept checklist images
        $all_checklist_images = $kept_checklist_paths;

        // Upload new checklist images with validation
        if(isset($_FILES['new_checklist_images']) && !empty($_FILES['new_checklist_images']['name'][0])) {
            $count = count($_FILES['new_checklist_images']['name']);
            for($i=0; $i<$count; $i++) {
                if($_FILES['new_checklist_images']['error'][$i] !== UPLOAD_ERR_OK) continue;
                
                // Validate image
                $validation = validate_image_upload_multi($_FILES['new_checklist_images'], $i);
                if(!$validation['valid']) {
                    error_log('QC checklist image upload validation failed: ' . $validation['error']);
                    continue;
                }
                
                $new_name = generate_safe_filename('qc_checklist', $validation['ext']);
                if(move_uploaded_file($_FILES['new_checklist_images']['tmp_name'][$i], $upload_dir . $new_name)) {
                    $all_checklist_images[] = 'assets/uploads/qc/' . $new_name;
                }
            }
        }

        // Update qc_checklist_images in DB
        $pdo->prepare("UPDATE qc_inspections SET qc_checklist_images = ? WHERE id = ?")
            ->execute([json_encode($all_checklist_images), $id]);

        $pdo->commit();
        echo json_encode(['success' => true, 'id' => $id]);

    } catch (Exception $e) {
        $pdo->rollBack();
        error_log("QC API save error: " . $e->getMessage());
        echo json_encode(['success' => false, 'message' => 'เกิดข้อผิดพลาดในการบันทึก']);
    }
    exit;
}

// =====================================================
// ACTION: APPROVE (อนุมัติ QC → สร้าง Product)
// =====================================================
if ($action == 'approve') {
    try {
        $pdo->beginTransaction();

        $id = $_POST['id'];
        
        $stmt = $pdo->prepare("SELECT * FROM qc_inspections WHERE id = ? AND qc_status = 'pending'");
        $stmt->execute([$id]);
        $qc = $stmt->fetch(PDO::FETCH_ASSOC);
        
        if(!$qc) {
            throw new Exception('QC Item not found or already processed');
        }

        // สร้าง Product ใหม่ พร้อมส่งค่า warehouse_location_id เข้าไปด้วย
        $sql_product = "INSERT INTO products 
                        (seller_id, category_id, category_id_1, category_id_2, category_id_3,
                         brand_id, name, description, price, original_price, 
                         condition_type, condition_percent, status, is_verified, warehouse_location_id,
                         seo_title, seo_description, seo_keywords, created_at) 
                        VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, 'active', 1, ?, ?, ?, ?, NOW())";
        
        $pdo->prepare($sql_product)->execute([
            $qc['seller_id'], $qc['category_id'], 
            $qc['category_id_1'], $qc['category_id_2'], $qc['category_id_3'],
            $qc['brand_id'], 
            $qc['name'], $qc['description'], $qc['price'], $qc['original_price'],
            $qc['condition_type'], $qc['condition_percent'], $qc['warehouse_location_id'],
            $qc['seo_title'], $qc['seo_description'], $qc['seo_keywords']
        ]);
        
        $product_id = $pdo->lastInsertId();

        // Copy QC Images to product_images table
        $qc_images = json_decode($qc['qc_images'], true) ?: [];
        $stmt_img = $pdo->prepare("INSERT INTO product_images (product_id, image_path, is_primary, sort_order, alt_text) VALUES (?, ?, ?, ?, ?)");
        foreach($qc_images as $idx => $img) {
            $is_primary = ($idx == 0) ? 1 : 0;
            $stmt_img->execute([$product_id, $img, $is_primary, $idx, '']);
        }

        // Update products.images (JSON)
        $pdo->prepare("UPDATE products SET images = ? WHERE id = ?")
            ->execute([json_encode($qc_images), $product_id]);

        // Copy Compatible Models to product_models
        $models = json_decode($qc['compatible_models'], true) ?: [];
        if(!empty($models)) {
            $stmt_model = $pdo->prepare("INSERT INTO product_models (product_id, model_name) VALUES (?, ?)");
            foreach($models as $model) {
                if(!empty($model)) $stmt_model->execute([$product_id, trim($model)]);
            }
            
            // Update products.compatible_models (JSON)
            $pdo->prepare("UPDATE products SET compatible_models = ? WHERE id = ?")
                ->execute([json_encode($models), $product_id]);
        }

        // Update QC Status
        $pdo->prepare("UPDATE qc_inspections SET qc_status='passed', qc_date=NOW(), product_id=?, is_verified=1 WHERE id=?")
            ->execute([$product_id, $id]);

        $pdo->commit();
        echo json_encode(['success' => true, 'product_id' => $product_id]);

    } catch (Exception $e) {
        $pdo->rollBack();
        error_log("QC API approve error: " . $e->getMessage());
        echo json_encode(['success' => false, 'message' => 'เกิดข้อผิดพลาดในการอนุมัติ QC']);
    }
    exit;
}

// =====================================================
// ACTION: REJECT (ปฏิเสธ QC)
// =====================================================
if ($action == 'reject') {
    try {
        $id = $_POST['id'];
        $reason = $_POST['reason'] ?? $_POST['reject_reason'] ?? 'ไม่ผ่าน QC';
        
        $pdo->prepare("UPDATE qc_inspections SET qc_status='rejected', qc_notes=CONCAT(IFNULL(qc_notes,''), '\n[REJECTED] ', ?), qc_date=NOW() WHERE id=?")
            ->execute([$reason, $id]);

        echo json_encode(['success' => true]);
    } catch (Exception $e) {
        error_log("QC API reject error: " . $e->getMessage());
        echo json_encode(['success' => false, 'message' => 'เกิดข้อผิดพลาดในการปฏิเสธ QC']);
    }
    exit;
}

// =====================================================
// ACTION: DELETE (ลบ QC Item)
// =====================================================
if ($action == 'delete') {
    try {
        $id = $_POST['id'];
        
        // Delete images
        $stmt_img = $pdo->prepare("SELECT qc_images, qc_checklist_images FROM qc_inspections WHERE id = ?");
        $stmt_img->execute([$id]);
        $img_data = $stmt_img->fetch(PDO::FETCH_ASSOC);
        
        // Delete qc_images
        $images = json_decode($img_data['qc_images'] ?? '[]', true) ?: [];
        foreach($images as $img) {
            $real_path = '../../../' . $img;
            if(file_exists($real_path)) unlink($real_path);
        }
        
        // Delete qc_checklist_images
        $checklist_images = json_decode($img_data['qc_checklist_images'] ?? '[]', true) ?: [];
        foreach($checklist_images as $img) {
            $real_path = '../../../' . $img;
            if(file_exists($real_path)) unlink($real_path);
        }

        // Delete messages
        $pdo->prepare("DELETE FROM qc_messages WHERE qc_id = ?")->execute([$id]);
        
        // Delete QC item
        $pdo->prepare("DELETE FROM qc_inspections WHERE id = ?")->execute([$id]);

        echo json_encode(['success' => true]);
    } catch (Exception $e) {
        error_log("QC API delete error: " . $e->getMessage());
        echo json_encode(['success' => false, 'message' => 'เกิดข้อผิดพลาดในการลบ']);
    }
    exit;
}

// =====================================================
// ACTION: BULK STATUS (เปลี่ยนสถานะหลายรายการ)
// =====================================================
if ($action == 'bulk_status') {
    try {
        $ids = array_filter(array_map('intval', explode(',', $_POST['ids'] ?? '')));
        $status = $_POST['status'] ?? '';
        
        if (empty($ids)) throw new Exception('No items selected');
        if (!in_array($status, ['pending', 'passed', 'rejected'])) throw new Exception('Invalid status');
        
        $placeholders = implode(',', array_fill(0, count($ids), '?'));
        $stmt = $pdo->prepare("UPDATE qc_inspections SET qc_status = ?, qc_date = NOW() WHERE id IN ($placeholders)");
        $stmt->execute(array_merge([$status], $ids));
        
        echo json_encode(['success' => true, 'count' => $stmt->rowCount()]);
    } catch (Exception $e) {
        error_log("QC API bulk_status error: " . $e->getMessage());
        echo json_encode(['success' => false, 'message' => 'เกิดข้อผิดพลาดในการเปลี่ยนสถานะ']);
    }
    exit;
}

// =====================================================
// ACTION: BULK DELETE (ลบหลายรายการ)
// =====================================================
if ($action == 'bulk_delete') {
    try {
        $ids = array_filter(array_map('intval', explode(',', $_POST['ids'] ?? '')));
        
        if (empty($ids)) throw new Exception('No items selected');
        
        $count = 0;
        foreach ($ids as $id) {
            // Delete images
            $stmt_img = $pdo->prepare("SELECT qc_images, qc_checklist_images FROM qc_inspections WHERE id = ?");
            $stmt_img->execute([$id]);
            $img_data = $stmt_img->fetch(PDO::FETCH_ASSOC);
            
            if ($img_data) {
                $images = json_decode($img_data['qc_images'] ?? '[]', true) ?: [];
                foreach($images as $img) {
                    $real_path = '../../../' . $img;
                    if(file_exists($real_path)) unlink($real_path);
                }
                
                $checklist_images = json_decode($img_data['qc_checklist_images'] ?? '[]', true) ?: [];
                foreach($checklist_images as $img) {
                    $real_path = '../../../' . $img;
                    if(file_exists($real_path)) unlink($real_path);
                }
            }
            
            // Delete messages
            $pdo->prepare("DELETE FROM qc_messages WHERE qc_id = ?")->execute([$id]);
            
            // Delete QC item
            $pdo->prepare("DELETE FROM qc_inspections WHERE id = ?")->execute([$id]);
            $count++;
        }
        
        echo json_encode(['success' => true, 'count' => $count]);
    } catch (Exception $e) {
        error_log("QC API bulk_delete error: " . $e->getMessage());
        echo json_encode(['success' => false, 'message' => 'เกิดข้อผิดพลาดในการลบ']);
    }
    exit;
}

// =====================================================
// ACTION: QUICK STATUS (เปลี่ยนสถานะเร็ว 1 รายการ)
// =====================================================
if ($action == 'quick_status') {
    try {
        $id = (int)($_POST['id'] ?? 0);
        $status = $_POST['status'] ?? '';
        
        if (!$id) throw new Exception('Missing id');
        if (!in_array($status, ['pending', 'passed', 'rejected'])) throw new Exception('Invalid status');
        
        $pdo->prepare("UPDATE qc_inspections SET qc_status = ?, qc_date = NOW() WHERE id = ?")
            ->execute([$status, $id]);
        
        echo json_encode(['success' => true]);
    } catch (Exception $e) {
        error_log("QC API quick_status error: " . $e->getMessage());
        echo json_encode(['success' => false, 'message' => 'เกิดข้อผิดพลาดในการเปลี่ยนสถานะ']);
    }
    exit;
}

echo json_encode(['success' => false, 'message' => 'Invalid action']);
?>