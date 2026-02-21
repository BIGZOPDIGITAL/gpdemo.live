<?php
// admin/modules/categories/api.php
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
rate_limit($pdo, 'categories_api');

// Security: CSRF Check for write operations
csrf_check();

$action = $_GET['action'] ?? '';

// =====================================================
// HELPER: คำนวณ Level
// =====================================================
function getCategoryLevel($pdo, $category_id) {
    if (!$category_id) return 1;
    
    $level = 1;
    $current_id = $category_id;
    $visited = [];
    
    while ($current_id && !in_array($current_id, $visited)) {
        $visited[] = $current_id;
        $stmt = $pdo->prepare("SELECT parent_id FROM categories WHERE id = ?");
        $stmt->execute([$current_id]);
        $row = $stmt->fetch();
        if ($row && $row['parent_id']) {
            $level++;
            $current_id = $row['parent_id'];
        } else {
            break;
        }
    }
    return $level;
}

// =====================================================
// ACTION: FETCH (Tree Structure)
// =====================================================
if ($action == 'fetch') {
    try {
        $search = $_GET['search'] ?? '';
        $filterLevel = $_GET['filter_level'] ?? '';

        // ดึงทั้งหมด
        $sql = "SELECT c.*, 
                       (SELECT COUNT(*) FROM categories WHERE parent_id = c.id) AS sub_count
                FROM categories c 
                ORDER BY c.name_th ASC";
        $allRows = $pdo->query($sql)->fetchAll(PDO::FETCH_ASSOC);
        
        // Index by ID for quick lookup
        $byId = [];
        foreach ($allRows as $row) {
            $byId[$row['id']] = $row;
        }

        // Build Tree
        $result = [];
        
        // Level 1: parent_id IS NULL หรือ 0 หรือ ''
        foreach ($allRows as $cat1) {
            if (!empty($cat1['parent_id'])) continue; // Skip non-root
            
            $cat1['level'] = 1;
            $cat1['parent_path'] = '';
            $cat1['parent_name'] = '';
            
            // Search filter for L1
            $matchSearch = empty($search) || 
                           stripos($cat1['name_th'], $search) !== false || 
                           stripos($cat1['name_en'] ?? '', $search) !== false;
            
            // Level filter
            $matchLevel = empty($filterLevel) || $filterLevel == '1';
            
            if ($matchSearch && $matchLevel) {
                $result[] = $cat1;
            }
            
            // Level 2: children of this L1
            foreach ($allRows as $cat2) {
                if ($cat2['parent_id'] != $cat1['id']) continue;
                
                $cat2['level'] = 2;
                $cat2['parent_path'] = $cat1['name_th'];
                $cat2['parent_name'] = $cat1['name_th'];
                
                $matchSearch2 = empty($search) || 
                                stripos($cat2['name_th'], $search) !== false || 
                                stripos($cat2['name_en'] ?? '', $search) !== false;
                
                $matchLevel2 = empty($filterLevel) || $filterLevel == '2';
                
                if ($matchSearch2 && $matchLevel2) {
                    $result[] = $cat2;
                }
                
                // Level 3: children of this L2
                foreach ($allRows as $cat3) {
                    if ($cat3['parent_id'] != $cat2['id']) continue;
                    
                    $cat3['level'] = 3;
                    $cat3['parent_path'] = $cat1['name_th'] . ' → ' . $cat2['name_th'];
                    $cat3['parent_name'] = $cat2['name_th'];
                    
                    $matchSearch3 = empty($search) || 
                                    stripos($cat3['name_th'], $search) !== false || 
                                    stripos($cat3['name_en'] ?? '', $search) !== false;
                    
                    $matchLevel3 = empty($filterLevel) || $filterLevel == '3';
                    
                    if ($matchSearch3 && $matchLevel3) {
                        $result[] = $cat3;
                    }
                }
            }
        }

        // Pagination
        $page = isset($_GET['page']) ? (int)$_GET['page'] : 1;
        $limit = 50;
        $offset = ($page - 1) * $limit;
        
        $total_items = count($result);
        $total_pages = max(1, ceil($total_items / $limit));
        
        $pagedResult = array_slice($result, $offset, $limit);

        echo json_encode([
            'success' => true,
            'data' => $pagedResult,
            'pagination' => [
                'current_page' => $page,
                'total_pages' => $total_pages,
                'total_items' => $total_items
            ]
        ]);

    } catch (Exception $e) {
        error_log('Categories Fetch Error: ' . $e->getMessage());
        echo json_encode(['success' => false, 'message' => 'เกิดข้อผิดพลาดในการโหลดข้อมูล']);
    }
    exit;
}

// =====================================================
// ACTION: SAVE
// =====================================================
if ($action == 'save') {
    try {
        $id = $_POST['id'] ?? '';
        $name_th = trim($_POST['name_th']);
        $name_en = trim($_POST['name_en'] ?? '');
        $icon_class = trim($_POST['icon_class'] ?? '') ?: 'category';
        $slug = trim($_POST['slug'] ?? '');
        $parent_id = !empty($_POST['parent_id']) ? (int)$_POST['parent_id'] : null;

        if (empty($name_th)) {
            throw new Exception('กรุณากรอกชื่อหมวดหมู่ (ไทย)');
        }

        // Auto Slug
        if (empty($slug)) {
            $slug = strtolower(preg_replace('/[^a-z0-9]+/i', '-', $name_en ?: $name_th));
            $slug = trim($slug, '-');
            if (empty($slug)) $slug = 'category-' . time();
        }

        // ป้องกัน circular reference
        if ($id && $parent_id == $id) {
            throw new Exception('ไม่สามารถเลือกตัวเองเป็น Parent ได้');
        }

        // ตรวจสอบว่า parent มีอยู่จริง
        if ($parent_id) {
            $checkParent = $pdo->prepare("SELECT id FROM categories WHERE id = ?");
            $checkParent->execute([$parent_id]);
            if (!$checkParent->fetch()) {
                throw new Exception('ไม่พบ Parent ที่เลือก');
            }
            
            // จำกัด 3 ระดับ
            $parentLevel = getCategoryLevel($pdo, $parent_id);
            if ($parentLevel >= 3) {
                throw new Exception('ไม่สามารถสร้างหมวดย่อยได้ เนื่องจากเกิน 3 ระดับแล้ว');
            }
        }

        // ตรวจสอบไม่ให้ย้ายไปอยู่ใต้ child ตัวเอง
        if ($id && $parent_id) {
            $currentId = $parent_id;
            $visited = [];
            while ($currentId && !in_array($currentId, $visited)) {
                if ($currentId == $id) {
                    throw new Exception('ไม่สามารถย้ายหมวดหมู่ไปอยู่ใต้หมวดย่อยของตัวเองได้');
                }
                $visited[] = $currentId;
                $stmt = $pdo->prepare("SELECT parent_id FROM categories WHERE id = ?");
                $stmt->execute([$currentId]);
                $row = $stmt->fetch();
                $currentId = $row ? $row['parent_id'] : null;
            }
        }

        if ($id) {
            $sql = "UPDATE categories SET name_th=?, name_en=?, icon_class=?, slug=?, parent_id=? WHERE id=?";
            $stmt = $pdo->prepare($sql);
            $stmt->execute([$name_th, $name_en, $icon_class, $slug, $parent_id, $id]);
        } else {
            $sql = "INSERT INTO categories (name_th, name_en, icon_class, slug, parent_id) VALUES (?, ?, ?, ?, ?)";
            $stmt = $pdo->prepare($sql);
            $stmt->execute([$name_th, $name_en, $icon_class, $slug, $parent_id]);
        }

        echo json_encode(['success' => true]);

    } catch (Exception $e) {
        error_log('Categories Save Error: ' . $e->getMessage());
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
        
        $checkSub = $pdo->prepare("SELECT COUNT(*) FROM categories WHERE parent_id = ?");
        $checkSub->execute([$id]);
        if ($checkSub->fetchColumn() > 0) {
            throw new Exception("ไม่สามารถลบได้ เนื่องจากมีหมวดย่อยอยู่ กรุณาลบหมวดย่อยก่อน");
        }

        $checkProducts = $pdo->prepare("SELECT COUNT(*) FROM products WHERE category_id = ?");
        $checkProducts->execute([$id]);
        if ($checkProducts->fetchColumn() > 0) {
            throw new Exception("ไม่สามารถลบได้ เนื่องจากมีสินค้าอยู่ในหมวดหมู่นี้");
        }

        $stmt = $pdo->prepare("DELETE FROM categories WHERE id = ?");
        $stmt->execute([$id]);
        
        echo json_encode(['success' => true]);

    } catch (Exception $e) {
        error_log('Categories Delete Error: ' . $e->getMessage());
        echo json_encode(['success' => false, 'message' => $e->getMessage()]);
    }
    exit;
}

// =====================================================
// ACTION: GET_TREE (สำหรับ Dropdown)
// =====================================================
if ($action == 'get_tree') {
    try {
        $exclude_id = $_GET['exclude_id'] ?? null;
        
        $result = [];
        
        $sql = "SELECT * FROM categories WHERE (parent_id IS NULL OR parent_id = 0) ORDER BY name_th";
        $level1 = $pdo->query($sql)->fetchAll(PDO::FETCH_ASSOC);
        
        foreach ($level1 as $cat1) {
            if ($exclude_id && $cat1['id'] == $exclude_id) continue;
            
            $result[] = [
                'id' => $cat1['id'],
                'name_th' => $cat1['name_th'],
                'name_en' => $cat1['name_en'],
                'level' => 1,
                'display' => $cat1['name_th']
            ];
            
            $stmt = $pdo->prepare("SELECT * FROM categories WHERE parent_id = ? ORDER BY name_th");
            $stmt->execute([$cat1['id']]);
            $level2 = $stmt->fetchAll(PDO::FETCH_ASSOC);
            
            foreach ($level2 as $cat2) {
                if ($exclude_id && $cat2['id'] == $exclude_id) continue;
                
                $result[] = [
                    'id' => $cat2['id'],
                    'name_th' => $cat2['name_th'],
                    'name_en' => $cat2['name_en'],
                    'level' => 2,
                    'display' => '├─ ' . $cat2['name_th'],
                    'parent_name' => $cat1['name_th']
                ];
            }
        }
        
        echo json_encode(['success' => true, 'data' => $result]);
        
    } catch (Exception $e) {
        error_log('Categories GetTree Error: ' . $e->getMessage());
        echo json_encode(['success' => false, 'message' => 'เกิดข้อผิดพลาดในการโหลดรายการ']);
    }
    exit;
}

echo json_encode(['success' => false, 'message' => 'Invalid action']);
?>