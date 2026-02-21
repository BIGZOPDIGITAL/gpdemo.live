<?php
// admin/modules/products/api.php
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
rate_limit($pdo, 'products_api');

// Security: CSRF Check for write operations
csrf_check();

$action = $_GET['action'] ?? $_POST['action'] ?? '';

// =====================================================
// ACTION: TOGGLE RECOMMEND (Admin กดแนะนำสินค้า)
// =====================================================
if ($action == 'toggle_recommend') {
    try {
        $input = json_decode(file_get_contents('php://input'), true);
        $product_id = (int)($input['product_id'] ?? 0);
        
        if ($product_id <= 0) {
            throw new Exception('Invalid product ID');
        }
        
        $stmt = $pdo->prepare("SELECT is_recommended FROM products WHERE id = ?");
        $stmt->execute([$product_id]);
        $product = $stmt->fetch();
        
        if (!$product) {
            throw new Exception('Product not found');
        }
        
        $new_status = $product['is_recommended'] ? 0 : 1;
        
        $update_stmt = $pdo->prepare("UPDATE products SET is_recommended = ? WHERE id = ?");
        $update_stmt->execute([$new_status, $product_id]);
        
        echo json_encode([
            'success' => true,
            'is_recommended' => (bool)$new_status,
            'message' => $new_status ? 'เพิ่มเป็นสินค้าแนะนำ' : 'ยกเลิกสินค้าแนะนำ'
        ]);
        
    } catch (Exception $e) {
        error_log('Products Toggle Recommend Error: ' . $e->getMessage());
        echo json_encode(['success' => false, 'message' => 'เกิดข้อผิดพลาด']);
    }
    exit;
}

// =====================================================
// ACTION: BULK STATUS (เปลี่ยนสถานะหลายรายการ)
// =====================================================
if ($action == 'bulk_status') {
    try {
        $input = json_decode(file_get_contents('php://input'), true);
        $ids = $input['ids'] ?? [];
        $status = $input['status'] ?? '';
        
        if (empty($ids) || !in_array($status, ['active', 'sold', 'hidden'])) {
            throw new Exception('Invalid parameters');
        }
        
        $placeholders = implode(',', array_fill(0, count($ids), '?'));
        $stmt = $pdo->prepare("UPDATE products SET status = ? WHERE id IN ($placeholders)");
        $stmt->execute(array_merge([$status], $ids));
        
        echo json_encode(['success' => true, 'updated' => $stmt->rowCount()]);
        
    } catch (Exception $e) {
        error_log('Products Bulk Status Error: ' . $e->getMessage());
        echo json_encode(['success' => false, 'message' => 'เกิดข้อผิดพลาด']);
    }
    exit;
}

// =====================================================
// ACTION: BULK DELETE (ลบหลายรายการ)
// =====================================================
if ($action == 'bulk_delete') {
    try {
        $input = json_decode(file_get_contents('php://input'), true);
        $ids = $input['ids'] ?? [];
        
        if (empty($ids)) {
            throw new Exception('No products selected');
        }
        
        $pdo->beginTransaction();
        $deleted = 0;
        
        foreach ($ids as $id) {
            $id = (int)$id;
            
            // ลบรูปภาพ
            $stmt = $pdo->prepare("SELECT image_path FROM product_images WHERE product_id = ?");
            $stmt->execute([$id]);
            while ($row = $stmt->fetch()) {
                $p = '../../../' . $row['image_path'];
                if (file_exists($p)) @unlink($p);
            }
            
            $pdo->prepare("DELETE FROM product_models WHERE product_id = ?")->execute([$id]);
            $pdo->prepare("DELETE FROM product_images WHERE product_id = ?")->execute([$id]);
            $pdo->prepare("DELETE FROM products WHERE id = ?")->execute([$id]);
            $deleted++;
        }
        
        $pdo->commit();
        echo json_encode(['success' => true, 'deleted' => $deleted]);
        
    } catch (Exception $e) {
        $pdo->rollBack();
        error_log('Products Bulk Delete Error: ' . $e->getMessage());
        echo json_encode(['success' => false, 'message' => 'เกิดข้อผิดพลาด']);
    }
    exit;
}

// =====================================================
// ACTION: QUICK STATUS (เปลี่ยนสถานะเดี่ยว)
// =====================================================
if ($action == 'quick_status') {
    try {
        $input = json_decode(file_get_contents('php://input'), true);
        $product_id = (int)($input['product_id'] ?? 0);
        $status = $input['status'] ?? '';
        
        if ($product_id <= 0 || !in_array($status, ['active', 'sold', 'hidden'])) {
            throw new Exception('Invalid parameters');
        }
        
        $stmt = $pdo->prepare("UPDATE products SET status = ? WHERE id = ?");
        $stmt->execute([$status, $product_id]);
        
        echo json_encode(['success' => true]);
        
    } catch (Exception $e) {
        error_log('Products Quick Status Error: ' . $e->getMessage());
        echo json_encode(['success' => false, 'message' => 'เกิดข้อผิดพลาด']);
    }
    exit;
}

// =====================================================
// ACTION: QUICK EDIT (แก้ไขฟิลด์เดี่ยว)
// =====================================================
if ($action == 'quick_edit') {
    try {
        $input = json_decode(file_get_contents('php://input'), true);
        $product_id = (int)($input['product_id'] ?? 0);
        $field = $input['field'] ?? '';
        $value = $input['value'] ?? '';
        
        $allowed_fields = ['price', 'stock', 'name'];
        if ($product_id <= 0 || !in_array($field, $allowed_fields)) {
            throw new Exception('Invalid parameters');
        }
        
        if ($field === 'price') {
            $value = max(0, (float)$value);
        } elseif ($field === 'stock') {
            $value = max(0, (int)$value);
        }
        
        $stmt = $pdo->prepare("UPDATE products SET $field = ? WHERE id = ?");
        $stmt->execute([$value, $product_id]);
        
        echo json_encode(['success' => true]);
        
    } catch (Exception $e) {
        error_log('Products Quick Edit Error: ' . $e->getMessage());
        echo json_encode(['success' => false, 'message' => 'เกิดข้อผิดพลาด']);
    }
    exit;
}

// =====================================================
// ACTION: DUPLICATE (คัดลอกสินค้า)
// =====================================================
if ($action == 'duplicate') {
    try {
        $input = json_decode(file_get_contents('php://input'), true);
        $product_id = (int)($input['product_id'] ?? 0);
        
        if ($product_id <= 0) {
            throw new Exception('Invalid product ID');
        }
        
        $pdo->beginTransaction();
        
        // ดึงข้อมูลสินค้าเดิม
        $stmt = $pdo->prepare("SELECT * FROM products WHERE id = ?");
        $stmt->execute([$product_id]);
        $original = $stmt->fetch(PDO::FETCH_ASSOC);
        
        if (!$original) {
            throw new Exception('Product not found');
        }
        
        // สร้างสินค้าใหม่
        $new_name = $original['name'] . ' (สำเนา)';
        $stmt = $pdo->prepare("INSERT INTO products 
            (seller_id, category_id, category_id_1, category_id_2, category_id_3, brand_id, name, description, 
             price, original_price, condition_type, condition_percent, stock, status, is_verified, 
             shipping_type, shipping_flat_rate, weight_kg, seo_title, seo_description, seo_keywords, 
             images, compatible_models, created_at)
            VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, 'hidden', 0, ?, ?, ?, ?, ?, ?, ?, ?, NOW())");
        
        $stmt->execute([
            $original['seller_id'], $original['category_id'], $original['category_id_1'], 
            $original['category_id_2'], $original['category_id_3'], $original['brand_id'], 
            $new_name, $original['description'], $original['price'], $original['original_price'],
            $original['condition_type'], $original['condition_percent'], $original['stock'] ?? 1,
            $original['shipping_type'], $original['shipping_flat_rate'], $original['weight_kg'],
            $original['seo_title'], $original['seo_description'], $original['seo_keywords'],
            $original['images'], $original['compatible_models']
        ]);
        
        $new_id = $pdo->lastInsertId();
        
        // คัดลอก product_models
        $stmt = $pdo->prepare("INSERT INTO product_models (product_id, model_name) 
                               SELECT ?, model_name FROM product_models WHERE product_id = ?");
        $stmt->execute([$new_id, $product_id]);
        
        // คัดลอก product_images
        $stmt = $pdo->prepare("INSERT INTO product_images (product_id, image_path, is_primary, sort_order, alt_text) 
                               SELECT ?, image_path, is_primary, sort_order, alt_text FROM product_images WHERE product_id = ?");
        $stmt->execute([$new_id, $product_id]);
        
        $pdo->commit();
        echo json_encode(['success' => true, 'new_id' => $new_id]);
        
    } catch (Exception $e) {
        $pdo->rollBack();
        error_log('Products Duplicate Error: ' . $e->getMessage());
        echo json_encode(['success' => false, 'message' => 'เกิดข้อผิดพลาด']);
    }
    exit;
}

// =====================================================
// ACTION: EXPORT (ส่งออก CSV)
// =====================================================
if ($action == 'export') {
    try {
        $search = $_GET['search'] ?? '';
        $category_id = $_GET['category_id'] ?? '';
        $brand_id = $_GET['brand_id'] ?? '';
        $status = $_GET['status'] ?? '';
        
        $where = "WHERE 1=1";
        $params = [];
        
        if (!empty($search)) {
            $where .= " AND (p.name LIKE ? OR p.id LIKE ?)";
            $params[] = "%$search%";
            $params[] = "%$search%";
        }
        if (!empty($category_id)) {
            $descendantIds = getCategoryDescendantIds($pdo, $category_id);
            $placeholders = implode(',', array_fill(0, count($descendantIds), '?'));
            $where .= " AND p.category_id IN ($placeholders)";
            $params = array_merge($params, $descendantIds);
        }
        if (!empty($brand_id)) { $where .= " AND p.brand_id = ?"; $params[] = $brand_id; }
        if (!empty($status)) { $where .= " AND p.status = ?"; $params[] = $status; }
        
        $sql = "SELECT p.id, p.name, p.price, p.original_price, p.condition_type, p.condition_percent, 
                       p.stock, p.status, p.view_count, p.is_recommended, p.shipping_type, p.shipping_flat_rate,
                       b.name as brand_name, c.name_th as category_name
                FROM products p
                LEFT JOIN brands b ON p.brand_id = b.id
                LEFT JOIN categories c ON p.category_id = c.id
                $where
                ORDER BY p.created_at DESC";
        
        $stmt = $pdo->prepare($sql);
        $stmt->execute($params);
        $products = $stmt->fetchAll(PDO::FETCH_ASSOC);
        
        header('Content-Type: text/csv; charset=utf-8');
        header('Content-Disposition: attachment; filename="products_' . date('Y-m-d_His') . '.csv"');
        
        $output = fopen('php://output', 'w');
        fprintf($output, chr(0xEF).chr(0xBB).chr(0xBF)); // UTF-8 BOM
        
        // Header
        fputcsv($output, ['ID', 'ชื่อสินค้า', 'ราคา', 'ราคาเต็ม', 'สภาพ', '%สภาพ', 'Stock', 'สถานะ', 'ยอดวิว', 'แนะนำ', 'แบรนด์', 'หมวดหมู่', 'ค่าส่ง']);
        
        foreach ($products as $p) {
            $shipping = $p['shipping_type'] === 'free' ? 'ฟรี' : ($p['shipping_type'] === 'flat' ? $p['shipping_flat_rate'] : 'ตามน้ำหนัก');
            fputcsv($output, [
                $p['id'], $p['name'], $p['price'], $p['original_price'], 
                $p['condition_type'] === 'new' ? 'ใหม่' : 'มือสอง', $p['condition_percent'],
                $p['stock'] ?? 1, $p['status'], $p['view_count'], $p['is_recommended'] ? 'ใช่' : 'ไม่',
                $p['brand_name'], $p['category_name'], $shipping
            ]);
        }
        
        fclose($output);
        
    } catch (Exception $e) {
        error_log('Products Export Error: ' . $e->getMessage());
        header('Content-Type: application/json');
        echo json_encode(['success' => false, 'message' => 'เกิดข้อผิดพลาด']);
    }
    exit;
}

// ============================================================
// HELPER: Get all descendant category IDs (for 3-level filter)
// ============================================================
function getCategoryDescendantIds($pdo, $parentId) {
    $ids = [(int)$parentId];
    
    // Level 2: Direct children
    $stmt = $pdo->prepare("SELECT id FROM categories WHERE parent_id = ?");
    $stmt->execute([$parentId]);
    $level2 = $stmt->fetchAll(PDO::FETCH_COLUMN);
    
    foreach ($level2 as $l2id) {
        $ids[] = (int)$l2id;
        
        // Level 3: Children of level 2
        $stmt3 = $pdo->prepare("SELECT id FROM categories WHERE parent_id = ?");
        $stmt3->execute([$l2id]);
        $level3 = $stmt3->fetchAll(PDO::FETCH_COLUMN);
        
        foreach ($level3 as $l3id) {
            $ids[] = (int)$l3id;
        }
    }
    
    return $ids;
}

// ============================================================
// HELPER: Get category hierarchy IDs (for saving product)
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
// ACTION: FETCH (list with filters + pagination)
// =====================================================
if ($action == 'fetch') {
    try {
        $page   = max(1, (int)($_GET['page'] ?? 1));
        $limit  = 10;
        $offset = ($page - 1) * $limit;

        $search      = $_GET['search']      ?? '';
        $category_id = $_GET['category_id'] ?? '';
        $brand_id    = $_GET['brand_id']    ?? '';
        $status      = $_GET['status']      ?? '';

        $where  = "WHERE 1=1";
        $params = [];

        if (!empty($search)) {
            $where .= " AND (p.name LIKE :search_name OR p.id LIKE :search_id OR b.name LIKE :search_brand)";
            $params[':search_name']  = "%$search%";
            $params[':search_id']    = "%$search%";
            $params[':search_brand'] = "%$search%";
        }
        
        // Category filter with descendants (3-level support)
        if (!empty($category_id)) { 
            $descendantIds = getCategoryDescendantIds($pdo, $category_id);
            $catPlaceholders = [];
            foreach ($descendantIds as $idx => $descId) {
                $paramName = ":cat_id_$idx";
                $catPlaceholders[] = $paramName;
                $params[$paramName] = $descId;
            }
            $where .= " AND p.category_id IN (" . implode(',', $catPlaceholders) . ")";
        }
        
        if (!empty($brand_id))    { $where .= " AND p.brand_id = :brand_id";   $params[':brand_id'] = $brand_id; }
        if (!empty($status))      { $where .= " AND p.status = :status";       $params[':status']   = $status; }

        $stmt = $pdo->prepare("SELECT COUNT(*) FROM products p LEFT JOIN brands b ON p.brand_id = b.id $where");
        $stmt->execute($params);
        $total_items = (int)$stmt->fetchColumn();
        $total_pages = (int)ceil($total_items / $limit);

        $sql = "SELECT p.*, b.name as brand_name, c.name_th as category_name,
                       p.view_count, p.is_recommended
                FROM products p
                LEFT JOIN brands b    ON p.brand_id    = b.id
                LEFT JOIN categories c ON p.category_id = c.id
                $where
                ORDER BY p.created_at DESC
                LIMIT :limit OFFSET :offset";

        $stmt = $pdo->prepare($sql);
        foreach ($params as $key => $val) $stmt->bindValue($key, $val);
        $stmt->bindValue(':limit',  (int)$limit,  PDO::PARAM_INT);
        $stmt->bindValue(':offset', (int)$offset, PDO::PARAM_INT);
        $stmt->execute();
        $products = $stmt->fetchAll(PDO::FETCH_ASSOC);

        foreach ($products as &$p) {
            $imgs = json_decode($p['images'], true);
            // ต้องใส่ ../../../ นำหน้า path รูปที่มาจาก database
            $p['thumb']                = !empty($imgs) ? '../../../' . $imgs[0] : '../../../assets/images/no-image.png';
            $p['price_fmt']            = number_format($p['price']);
            $p['original_price_fmt']   = $p['original_price'] ? number_format($p['original_price']) : null;
            $p['view_count_fmt']       = number_format($p['view_count'] ?? 0);
            $p['is_recommended']       = (bool)($p['is_recommended'] ?? 0);
        }

        echo json_encode([
            'success' => true,
            'data'    => $products,
            'pagination' => ['current_page' => $page, 'total_pages' => $total_pages, 'total_items' => $total_items]
        ]);

    } catch (Exception $e) {
        error_log('Products Fetch Error: ' . $e->getMessage());
        echo json_encode(['success' => false, 'message' => 'เกิดข้อผิดพลาดในการโหลดข้อมูล']);
    }
    exit;
}

// =====================================================
// ACTION: SEARCH PRODUCTS (สำหรับ Select2 ค้นหาเพื่อ link group)
// =====================================================
if ($action == 'search_products') {
    try {
        $q          = trim($_GET['q'] ?? '');
        $exclude_id = (int)($_GET['exclude'] ?? 0);

        $params = [];
        $where  = "WHERE p.status != 'hidden'";

        if (!empty($q)) {
            // strip วรรณยุกต์ไทย (่ ้ ๊ ๋) ออกจาก query ใน PHP
            $q_no_tone = preg_replace('/[\x{0E48}\x{0E49}\x{0E4A}\x{0E4B}]/u', '', $q);

            if ($q_no_tone !== $q && $q_no_tone !== '') {
                // ค้นทั้งแบบมีวรรณยุกต์และไม่มี เช่น "ปั้มล่าง" → เจอ "ปั๊มล่าง"
                $where .= " AND (p.name LIKE :q OR b.name LIKE :q2 OR p.name LIKE :q_nt OR b.name LIKE :q_nt2)";
                $params[':q']    = "%$q%";
                $params[':q2']   = "%$q%";
                $params[':q_nt'] = "%$q_no_tone%";
                $params[':q_nt2']= "%$q_no_tone%";
            } else {
                $where .= " AND (p.name LIKE :q OR b.name LIKE :q2)";
                $params[':q']  = "%$q%";
                $params[':q2'] = "%$q%";
            }
        }
        if ($exclude_id > 0) {
            $where .= " AND p.id != :excl";
            $params[':excl'] = $exclude_id;
        }

        $sql  = "SELECT p.id, p.name, p.condition_type, p.condition_percent, p.price, p.images, p.product_group_id,
                        b.name as brand_name, c.name_th as category_name
                 FROM products p
                 LEFT JOIN brands b     ON p.brand_id    = b.id
                 LEFT JOIN categories c ON p.category_id = c.id
                 $where
                 ORDER BY p.name ASC
                 LIMIT 20";

        $stmt = $pdo->prepare($sql);
        foreach ($params as $k => $v) $stmt->bindValue($k, $v);
        $stmt->execute();
        $rows = $stmt->fetchAll(PDO::FETCH_ASSOC);

        $results = array_map(function($r) {
            $imgs  = json_decode($r['images'], true);
            $thumb = (!empty($imgs) && is_array($imgs)) ? '../../../' . $imgs[0] : '';
            $cond  = $r['condition_type'] == 'new' ? 'ของใหม่' : 'มือสอง ' . $r['condition_percent'] . '%';
            return [
                'id'               => $r['id'],
                'text'             => $r['name'],
                'name'             => $r['name'],
                'thumb'            => $thumb,
                'price_fmt'        => number_format($r['price']),
                'condition_label'  => $cond,
                'condition_type'   => $r['condition_type'],
                'brand'            => $r['brand_name'] ?? '',
                'category'         => $r['category_name'] ?? '',
                'product_group_id' => $r['product_group_id'],
            ];
        }, $rows);

        echo json_encode(['results' => $results]);

    } catch (Exception $e) {
        error_log('Products Search Error: ' . $e->getMessage());
        echo json_encode(['results' => []]);
    }
    exit;
}

// =====================================================
// ACTION: GET GROUP MEMBERS (แสดงสมาชิกปัจจุบันใน group)
// =====================================================
if ($action == 'get_group') {
    try {
        $product_id = (int)($_GET['product_id'] ?? 0);

        // หา group_id ของสินค้านี้
        $stmt = $pdo->prepare("SELECT product_group_id FROM products WHERE id = ?");
        $stmt->execute([$product_id]);
        $row      = $stmt->fetch();
        $group_id = $row['product_group_id'] ?? null;

        if (!$group_id) {
            echo json_encode(['success' => true, 'data' => []]);
            exit;
        }

        $stmt = $pdo->prepare("SELECT p.id, p.name, p.condition_type, p.condition_percent, p.price, p.status,
                                       b.name as brand_name
                                FROM products p
                                LEFT JOIN brands b ON p.brand_id = b.id
                                WHERE p.product_group_id = ? AND p.id != ?
                                ORDER BY p.condition_type ASC, p.price ASC");
        $stmt->execute([$group_id, $product_id]);
        $members = $stmt->fetchAll(PDO::FETCH_ASSOC);

        echo json_encode(['success' => true, 'data' => $members, 'group_id' => $group_id]);

    } catch (Exception $e) {
        error_log('Products Get Group Error: ' . $e->getMessage());
        echo json_encode(['success' => false, 'message' => 'เกิดข้อผิดพลาด']);
    }
    exit;
}

// =====================================================
// ACTION: LINK GROUP (เชื่อมสินค้าเข้า group เดียวกัน)
// =====================================================
if ($action == 'link_group') {
    try {
        $product_a = (int)$_POST['product_id'];
        $product_b = (int)$_POST['link_product_id'];

        if (!$product_a || !$product_b || $product_a === $product_b) {
            throw new Exception('Invalid product IDs');
        }

        // หา group_id ที่มีอยู่แล้วของทั้งสอง (ถ้ามี)
        $stmt = $pdo->prepare("SELECT id, product_group_id FROM products WHERE id IN (?, ?)");
        $stmt->execute([$product_a, $product_b]);
        $rows = $stmt->fetchAll(PDO::FETCH_ASSOC);

        $existing_groups = array_filter(array_column($rows, 'product_group_id'));
        // ใช้ group_id ที่เล็กที่สุดที่มีอยู่แล้ว หรือสร้างใหม่จาก product_id ที่น้อยกว่า
        $group_id = !empty($existing_groups) ? min($existing_groups) : min($product_a, $product_b);

        // Update ทุก member ของ group เดิม (กรณี merge 2 groups)
        foreach ($existing_groups as $old_gid) {
            if ($old_gid != $group_id) {
                $pdo->prepare("UPDATE products SET product_group_id = ? WHERE product_group_id = ?")
                    ->execute([$group_id, $old_gid]);
            }
        }

        // Set group_id ให้ทั้งสอง product
        $pdo->prepare("UPDATE products SET product_group_id = ? WHERE id IN (?, ?)")
            ->execute([$group_id, $product_a, $product_b]);

        echo json_encode(['success' => true, 'group_id' => $group_id]);

    } catch (Exception $e) {
        error_log('Products Link Group Error: ' . $e->getMessage());
        echo json_encode(['success' => false, 'message' => 'เกิดข้อผิดพลาด']);
    }
    exit;
}

// =====================================================
// ACTION: UNLINK GROUP (เอาสินค้าออกจาก group)
// =====================================================
if ($action == 'unlink_group') {
    try {
        $product_id = (int)$_POST['product_id'];
        $pdo->prepare("UPDATE products SET product_group_id = NULL WHERE id = ?")
            ->execute([$product_id]);
        echo json_encode(['success' => true]);
    } catch (Exception $e) {
        error_log('Products Unlink Group Error: ' . $e->getMessage());
        echo json_encode(['success' => false, 'message' => 'เกิดข้อผิดพลาด']);
    }
    exit;
}

// =====================================================
// ACTION: SAVE (create/update product)
// =====================================================
if ($action == 'save') {
    try {
        $pdo->beginTransaction();

        $id                = $_POST['id'] ?? '';
        $name              = $_POST['name'];
        $price             = $_POST['price'];
        $original_price    = !empty($_POST['original_price']) ? $_POST['original_price'] : null;
        $description       = $_POST['description'];
        $seller_id         = $_POST['seller_id'];
        $category_id       = $_POST['category_id'];
        $brand_id          = $_POST['brand_id'];
        $condition_type    = $_POST['condition_type'];
        $condition_percent = $_POST['condition_percent'];
        $status            = $_POST['status'];
        $is_verified       = isset($_POST['is_verified']) ? 1 : 0;
        
        // รับค่า ตำแหน่งจัดเก็บ (WMS) (รองรับค่าว่าง=null)
        $warehouse_location_id = !empty($_POST['warehouse_location_id']) ? $_POST['warehouse_location_id'] : null;
        
        // Shipping fields
        $shipping_type = $_POST['shipping_type'] ?? 'flat';
        $shipping_flat_rate = !empty($_POST['shipping_flat_rate']) ? $_POST['shipping_flat_rate'] : 50.00;
        $weight_kg = !empty($_POST['weight_kg']) ? $_POST['weight_kg'] : null;
        
        // Validate shipping data
        if ($shipping_type == 'flat' && ($shipping_flat_rate < 0 || $shipping_flat_rate === '')) {
            throw new Exception('กรุณากรอกค่าส่งเหมาต่อชิ้นให้ถูกต้อง');
        }
        if ($shipping_type == 'weight' && (empty($weight_kg) || $weight_kg <= 0)) {
            throw new Exception('กรุณากรอกน้ำหนักสินค้า (กก.) สำหรับการคำนวณค่าส่ง');
        }

        $seo_title       = $_POST['seo_title'] ?? '';
        $seo_description = $_POST['seo_description'] ?? '';
        $seo_keywords    = '';
        if (!empty($_POST['seo_keywords'])) {
            $k_json = json_decode($_POST['seo_keywords'], true);
            if (is_array($k_json)) $seo_keywords = implode(',', array_column($k_json, 'value'));
            else $seo_keywords = $_POST['seo_keywords'];
        }

        // Get category hierarchy (3 levels)
        list($category_id_1, $category_id_2, $category_id_3) = getCategoryHierarchy($pdo, $category_id);

        if ($id) {
            // เพิ่ม warehouse_location_id ในคำสั่ง UPDATE
            $pdo->prepare("UPDATE products SET
                    seller_id=?, category_id=?, category_id_1=?, category_id_2=?, category_id_3=?,
                    brand_id=?, name=?, description=?,
                    price=?, original_price=?, condition_type=?, condition_percent=?,
                    status=?, is_verified=?, warehouse_location_id=?,
                    shipping_type=?, shipping_flat_rate=?, weight_kg=?,
                    seo_title=?, seo_description=?, seo_keywords=?
                    WHERE id=?")
                ->execute([$seller_id, $category_id, $category_id_1, $category_id_2, $category_id_3,
                           $brand_id, $name, $description,
                           $price, $original_price, $condition_type, $condition_percent,
                           $status, $is_verified, $warehouse_location_id,
                           $shipping_type, $shipping_flat_rate, $weight_kg,
                           $seo_title, $seo_description, $seo_keywords, $id]);
        } else {
            // เพิ่ม warehouse_location_id ในคำสั่ง INSERT
            $pdo->prepare("INSERT INTO products
                    (seller_id, category_id, category_id_1, category_id_2, category_id_3,
                     brand_id, name, description, price, original_price,
                     condition_type, condition_percent, status, is_verified, warehouse_location_id,
                     shipping_type, shipping_flat_rate, weight_kg,
                     seo_title, seo_description, seo_keywords, created_at)
                    VALUES (?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,NOW())")
                ->execute([$seller_id, $category_id, $category_id_1, $category_id_2, $category_id_3,
                           $brand_id, $name, $description,
                           $price, $original_price, $condition_type, $condition_percent,
                           $status, $is_verified, $warehouse_location_id,
                           $shipping_type, $shipping_flat_rate, $weight_kg,
                           $seo_title, $seo_description, $seo_keywords]);
            $id = $pdo->lastInsertId();
        }

        // Compatible models
        $pdo->prepare("DELETE FROM product_models WHERE product_id = ?")->execute([$id]);
        if (!empty($_POST['compatible_models'])) {
            $tags = json_decode($_POST['compatible_models'], true);
            $stmt_model = $pdo->prepare("INSERT INTO product_models (product_id, model_name) VALUES (?, ?)");
            if (is_array($tags)) {
                foreach ($tags as $tag) if (!empty($tag['value'])) $stmt_model->execute([$id, trim($tag['value'])]);
            } else {
                foreach (explode(',', $_POST['compatible_models']) as $m) if (trim($m)) $stmt_model->execute([$id, trim($m)]);
            }
        }

        // Images
        $upload_dir = '../../../assets/uploads/products/';
        if (!is_dir($upload_dir)) mkdir($upload_dir, 0777, true);

        $existing_images_data = isset($_POST['existing_images_data']) ? json_decode($_POST['existing_images_data'], true) : [];
        $kept_paths = array_column($existing_images_data, 'path');

        $stmt_old = $pdo->prepare("SELECT image_path FROM product_images WHERE product_id = ?");
        $stmt_old->execute([$id]);
        $db_images = $stmt_old->fetchAll(PDO::FETCH_COLUMN);

        foreach (array_diff($db_images, $kept_paths) as $del) {
            $real = '../../../' . $del;
            if (file_exists($real)) unlink($real);
        }
        $pdo->prepare("DELETE FROM product_images WHERE product_id = ?")->execute([$id]);

        $sort = 0;
        $stmt_img = $pdo->prepare("INSERT INTO product_images (product_id, image_path, is_primary, sort_order, alt_text) VALUES (?,?,?,?,?)");

        foreach ($existing_images_data as $img) {
            $stmt_img->execute([$id, $img['path'], $sort == 0 ? 1 : 0, $sort++, $img['alt']]);
        }

        if (isset($_FILES['new_images']) && !empty($_FILES['new_images']['name'][0])) {
            $new_alts = $_POST['new_images_alt'] ?? [];
            for ($i = 0; $i < count($_FILES['new_images']['name']); $i++) {
                if ($_FILES['new_images']['error'][$i] !== UPLOAD_ERR_OK) continue;
                
                // Validate each uploaded image
                $validation = validate_image_upload_multi($_FILES['new_images'], $i);
                if (!$validation['valid']) {
                    error_log('Product image upload validation failed: ' . $validation['error']);
                    continue; // Skip invalid files instead of throwing error
                }
                
                $new_name = generate_safe_filename('prod', $validation['ext']);
                if (move_uploaded_file($_FILES['new_images']['tmp_name'][$i], $upload_dir . $new_name)) {
                    $path = 'assets/uploads/products/' . $new_name;
                    $stmt_img->execute([$id, $path, $sort == 0 ? 1 : 0, $sort++, $new_alts[$i] ?? '']);
                }
            }
        }

        // Sync denormalized columns
        $all_images = $pdo->prepare("SELECT image_path FROM product_images WHERE product_id = ? ORDER BY sort_order ASC");
        $all_images->execute([$id]);
        $all_models = $pdo->prepare("SELECT model_name FROM product_models WHERE product_id = ?");
        $all_models->execute([$id]);

        $pdo->prepare("UPDATE products SET images = ?, compatible_models = ? WHERE id = ?")
            ->execute([
                json_encode($all_images->fetchAll(PDO::FETCH_COLUMN)),
                json_encode($all_models->fetchAll(PDO::FETCH_COLUMN)),
                $id
            ]);

        $pdo->commit();
        echo json_encode(['success' => true, 'id' => $id]);

    } catch (Exception $e) {
        $pdo->rollBack();
        error_log('Products Save Error: ' . $e->getMessage());
        echo json_encode(['success' => false, 'message' => $e->getMessage()]);
    }
    exit;
}

// =====================================================
// ACTION: DELETE
// =====================================================
if ($action == 'delete') {
    try {
        $id = (int)$_POST['id'];
        $pdo->beginTransaction();

        $stmt = $pdo->prepare("SELECT image_path FROM product_images WHERE product_id = ?");
        $stmt->execute([$id]);
        while ($row = $stmt->fetch()) {
            $p = '../../../' . $row['image_path'];
            if (file_exists($p)) unlink($p);
        }

        $pdo->prepare("DELETE FROM product_models WHERE product_id = ?")->execute([$id]);
        $pdo->prepare("DELETE FROM product_images WHERE product_id = ?")->execute([$id]);
        $pdo->prepare("DELETE FROM products WHERE id = ?")->execute([$id]);

        $pdo->commit();
        echo json_encode(['success' => true]);

    } catch (Exception $e) {
        $pdo->rollBack();
        error_log('Products Delete Error: ' . $e->getMessage());
        echo json_encode(['success' => false, 'message' => 'เกิดข้อผิดพลาดในการลบ']);
    }
    exit;
}

// =====================================================
// ACTION: GENERATE IMAGE WITH OPENAI DALL-E 3
// =====================================================
if ($action == 'gen_cover_ai') {
    try {
        $prompt = trim($_POST['prompt'] ?? '');
        if (empty($prompt)) {
            throw new Exception('กรุณาระบุ Prompt');
        }

        // Get OpenAI API Key from settings
        $stmt = $pdo->prepare("SELECT setting_value FROM settings WHERE setting_key = 'openai_api_key'");
        $stmt->execute();
        $apiKey = $stmt->fetchColumn();

        if (empty($apiKey)) {
            throw new Exception('ไม่พบ OpenAI API Key กรุณาไปตั้งค่าที่เมนู Setting ก่อนครับ');
        }

        // OpenAI DALL-E 3 Endpoint
        $endpoint = "https://api.openai.com/v1/images/generations";

        $postData = [
            'model' => 'dall-e-3',
            'prompt' => $prompt,
            'n' => 1,
            'size' => '1024x1024',
            'quality' => 'standard',
            'response_format' => 'b64_json'
        ];

        $ch = curl_init($endpoint);
        curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
        curl_setopt($ch, CURLOPT_POST, true);
        curl_setopt($ch, CURLOPT_POSTFIELDS, json_encode($postData));
        curl_setopt($ch, CURLOPT_HTTPHEADER, [
            'Content-Type: application/json',
            'Authorization: Bearer ' . $apiKey
        ]);
        curl_setopt($ch, CURLOPT_TIMEOUT, 90);

        $response = curl_exec($ch);
        $curlError = curl_error($ch);
        $httpCode = curl_getinfo($ch, CURLINFO_HTTP_CODE);
        curl_close($ch);

        if ($curlError) {
            throw new Exception('Connection Error: ' . $curlError);
        }

        $result = json_decode($response, true);

        if (isset($result['error'])) {
            $errorMsg = $result['error']['message'] ?? 'Unknown Error';
            throw new Exception('OpenAI Error: ' . $errorMsg);
        }

        if (!isset($result['data'][0]['b64_json'])) {
            throw new Exception('AI ไม่ส่งรูปกลับมา');
        }

        // Decode base64 and save
        $imageBase64 = $result['data'][0]['b64_json'];
        $imageData = base64_decode($imageBase64);

        $fileName = 'ai_prod_' . time() . '_' . uniqid() . '.png';
        $uploadDir = '../../../assets/uploads/products/';
        $relativePath = 'assets/uploads/products/' . $fileName;

        if (!is_dir($uploadDir)) mkdir($uploadDir, 0755, true);

        file_put_contents($uploadDir . $fileName, $imageData);

        echo json_encode([
            'success' => true,
            'filename' => $fileName,
            'image_path' => $relativePath,
            'image_url' => '../../../' . $relativePath
        ]);

    } catch (Exception $e) {
        error_log('Products AI Generate Error: ' . $e->getMessage());
        echo json_encode(['success' => false, 'message' => $e->getMessage()]);
    }
    exit;
}

// =====================================================
// DEFAULT: UNKNOWN ACTION
// =====================================================
echo json_encode(['success' => false, 'message' => 'Invalid action']);
?>