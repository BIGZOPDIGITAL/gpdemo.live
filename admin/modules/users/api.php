<?php
// admin/modules/users/api.php
session_start();
require_once '../../../config/database.php';
require_once '../../includes/functions.php';
require_once '../../includes/security.php';

set_json_headers();

// Check Auth
if (!isset($_SESSION['admin_logged_in'])) { 
    echo json_encode(['success' => false, 'message' => 'Unauthorized']); 
    exit(); 
}

// Security: Rate Limiting (60 requests/min)
rate_limit($pdo, 'users_api');

// Security: CSRF Check for write operations
csrf_check();

$action = $_GET['action'] ?? '';

// --- Fetch Data (Search + Filter + Pagination) ---
if ($action == 'fetch') {
    try {
        $page = isset($_GET['page']) ? (int)$_GET['page'] : 1;
        $limit = 10;
        $offset = ($page - 1) * $limit;
        
        // รับค่า Search & Filters
        $search = $_GET['search'] ?? '';
        $role = $_GET['role'] ?? '';
        $oauth = $_GET['oauth'] ?? ''; // NEW: OAuth filter
        $status = $_GET['status'] ?? '';

        // สร้างเงื่อนไข WHERE
        $where = "WHERE 1=1";
        $params = [];
        
        // 1. Search Logic
        if (!empty($search)) {
            $where .= " AND (name LIKE :s_name OR email LIKE :s_email OR phone LIKE :s_phone OR shop_name LIKE :s_shop)";
            $params[':s_name'] = "%$search%";
            $params[':s_email'] = "%$search%";
            $params[':s_phone'] = "%$search%";
            $params[':s_shop'] = "%$search%";
        }

        // 2. Filter Role
        if (!empty($role)) {
            $where .= " AND role = :role";
            $params[':role'] = $role;
        }

        // 3. Filter OAuth Provider (NEW)
        if (!empty($oauth)) {
            $where .= " AND oauth_provider = :oauth";
            $params[':oauth'] = $oauth;
        }

        // 4. Filter Status (Verified)
        if ($status !== '') {
            $where .= " AND is_verified = :status";
            $params[':status'] = $status;
        }

        // Count Total
        $sql_count = "SELECT COUNT(*) FROM users $where";
        $stmt = $pdo->prepare($sql_count);
        $stmt->execute($params);
        $total_items = $stmt->fetchColumn();
        $total_pages = ceil($total_items / $limit);

        // Fetch Data - explicitly list columns (exclude sensitive data like password hash)
        $sql = "SELECT id, name, email, phone, role, shop_name, shop_cover_image, shop_gallery,
                       profile_image, social_links, commission_rate, 
                       bank_name, bank_account_number, bank_account_name,
                       id_card_image, book_bank_image,
                       addr_house_no, addr_subdistrict, addr_district, addr_province, addr_zipcode,
                       oauth_provider, google_id, line_oauth_id, is_verified, created_at, updated_at
                FROM users $where ORDER BY created_at DESC LIMIT :limit OFFSET :offset";
        $stmt = $pdo->prepare($sql);
        
        foreach ($params as $key => $val) {
            $stmt->bindValue($key, $val);
        }
        $stmt->bindValue(':limit', (int)$limit, PDO::PARAM_INT);
        $stmt->bindValue(':offset', (int)$offset, PDO::PARAM_INT);
        
        $stmt->execute();
        $users = $stmt->fetchAll(PDO::FETCH_ASSOC);

        // จัดการข้อมูลก่อนส่งกลับ
        foreach ($users as &$u) {
            // Avatar - Check if full URL (OAuth) or relative path
            if (!empty($u['profile_image'])) {
                // If starts with http:// or https:// = use as is (OAuth image)
                if (strpos($u['profile_image'], 'http://') === 0 || strpos($u['profile_image'], 'https://') === 0) {
                    $u['avatar'] = $u['profile_image'];
                } else {
                    // Relative path = use as is (will be prefixed in frontend)
                    $u['avatar'] = $u['profile_image'];
                }
            } else {
                $u['avatar'] = 'assets/images/no-image.png';
            }
            
            // OAuth Status (NEW)
            $u['has_google'] = !empty($u['google_id']);
            $u['has_line'] = !empty($u['line_oauth_id']);
            
            // Remove sensitive OAuth IDs from response
            unset($u['google_id'], $u['line_oauth_id']);
            
            // OAuth Display Name (NEW)
            switch ($u['oauth_provider']) {
                case 'google':
                    $u['oauth_display'] = 'Google';
                    break;
                case 'line':
                    $u['oauth_display'] = 'LINE';
                    break;
                case 'both':
                    $u['oauth_display'] = 'Google & LINE';
                    break;
                default:
                    $u['oauth_display'] = 'Email/Password';
            }
            
            // Format วันที่
            $u['joined_date'] = date('d/m/Y', strtotime($u['created_at']));
        }

        echo json_encode([
            'success' => true,
            'data' => $users,
            'pagination' => [
                'current_page' => $page,
                'total_pages' => $total_pages,
                'total_items' => $total_items
            ]
        ]);

    } catch (Exception $e) {
        echo json_encode(['success' => false, 'message' => $e->getMessage()]);
    }
    exit;
}

// --- Save User (Create/Update) ---
elseif ($action == 'save') {
    try {
        $id = $_POST['id'] ?? null;
        $is_edit = !empty($id);

        // รับข้อมูลพื้นฐาน
        $name = $_POST['name'] ?? '';
        $email = $_POST['email'] ?? '';
        $phone = $_POST['phone'] ?? '';
        $role = $_POST['role'] ?? 'buyer';
        $is_verified = isset($_POST['is_verified']) ? (int)$_POST['is_verified'] : 0;
        
        // ข้อมูลร้านค้า
        $shop_name = $_POST['shop_name'] ?? '';
        $commission_rate = $_POST['commission_rate'] ?? 10.00;
        
        // ข้อมูลธนาคาร
        $bank_name = $_POST['bank_name'] ?? '';
        $bank_account_number = $_POST['bank_account_number'] ?? '';
        $bank_account_name = $_POST['bank_account_name'] ?? '';
        
        // ที่อยู่
        $addr_house_no = $_POST['addr_house_no'] ?? '';
        $addr_subdistrict = $_POST['addr_subdistrict'] ?? '';
        $addr_district = $_POST['addr_district'] ?? '';
        $addr_province = $_POST['addr_province'] ?? '';
        $addr_zipcode = $_POST['addr_zipcode'] ?? '';

        // Validation
        if (empty($name) || empty($email)) {
            throw new Exception('กรุณากรอกชื่อและอีเมล');
        }

        // เช็ค email ซ้ำ
        if (!$is_edit) {
            $check = $pdo->prepare("SELECT id FROM users WHERE email = ?");
            $check->execute([$email]);
            if ($check->fetch()) {
                throw new Exception('อีเมลนี้ถูกใช้งานแล้ว');
            }
        } else {
            $check = $pdo->prepare("SELECT id FROM users WHERE email = ? AND id != ?");
            $check->execute([$email, $id]);
            if ($check->fetch()) {
                throw new Exception('อีเมลนี้ถูกใช้งานแล้ว');
            }
        }

        // จัดการ Social Links
        $social_links = json_encode([
            'facebook' => $_POST['social_facebook'] ?? '',
            'line' => $_POST['social_line'] ?? '',
            'tiktok' => $_POST['social_tiktok'] ?? '',
            'website' => $_POST['social_website'] ?? ''
        ]);

        // จัดการ Upload Files
        $upload_dir = '../../../uploads/users/';
        if (!file_exists($upload_dir)) mkdir($upload_dir, 0755, true);

        // Shop Cover Image
        $shop_cover_image = '';
        if ($is_edit) {
            $old = $pdo->prepare("SELECT shop_cover_image FROM users WHERE id = ?");
            $old->execute([$id]);
            $old_data = $old->fetch();
            $shop_cover_image = $old_data['shop_cover_image'] ?? '';
        }
        
        if (!empty($_FILES['shop_cover_image']['name'])) {
            $validation = validate_image_upload($_FILES['shop_cover_image']);
            if ($validation['valid']) {
                $filename = generate_safe_filename($_FILES['shop_cover_image']['name'], 'cover');
                if (move_uploaded_file($_FILES['shop_cover_image']['tmp_name'], $upload_dir . $filename)) {
                    $shop_cover_image = 'uploads/users/' . $filename;
                }
            }
        }

        // Profile Image
        $profile_image = '';
        if ($is_edit) {
            $profile_image = $old_data['profile_image'] ?? '';
        }
        
        if (!empty($_FILES['profile_image']['name'])) {
            $validation = validate_image_upload($_FILES['profile_image']);
            if ($validation['valid']) {
                $filename = generate_safe_filename($_FILES['profile_image']['name'], 'profile');
                if (move_uploaded_file($_FILES['profile_image']['tmp_name'], $upload_dir . $filename)) {
                    $profile_image = 'uploads/users/' . $filename;
                }
            }
        }

        // ID Card Images (Multi-upload) - use secure validation
        $id_card_images = [];
        if (!empty($_POST['existing_id_card'])) {
            $id_card_images = json_decode($_POST['existing_id_card'], true) ?: [];
        }
        if (!empty($_FILES['new_id_card']['name'][0])) {
            $validated_files = validate_image_upload_multi($_FILES['new_id_card']);
            foreach ($validated_files as $file) {
                $filename = generate_safe_filename($file['name'], 'id');
                if (move_uploaded_file($file['tmp_name'], $upload_dir . $filename)) {
                    $id_card_images[] = 'uploads/users/' . $filename;
                }
            }
        }
        $id_card_json = json_encode($id_card_images);

        // Book Bank Images (Multi-upload) - use secure validation
        $book_bank_images = [];
        if (!empty($_POST['existing_book_bank'])) {
            $book_bank_images = json_decode($_POST['existing_book_bank'], true) ?: [];
        }
        if (!empty($_FILES['new_book_bank']['name'][0])) {
            $validated_files = validate_image_upload_multi($_FILES['new_book_bank']);
            foreach ($validated_files as $file) {
                $filename = generate_safe_filename($file['name'], 'book');
                if (move_uploaded_file($file['tmp_name'], $upload_dir . $filename)) {
                    $book_bank_images[] = 'uploads/users/' . $filename;
                }
            }
        }
        $book_bank_json = json_encode($book_bank_images);

        // Shop Gallery (Multi-upload) - use secure validation
        $shop_gallery = [];
        if (!empty($_POST['existing_shop_gallery'])) {
            $shop_gallery = json_decode($_POST['existing_shop_gallery'], true) ?: [];
        }
        if (!empty($_FILES['new_shop_gallery']['name'][0])) {
            $validated_files = validate_image_upload_multi($_FILES['new_shop_gallery']);
            foreach ($validated_files as $file) {
                $filename = generate_safe_filename($file['name'], 'gallery');
                if (move_uploaded_file($file['tmp_name'], $upload_dir . $filename)) {
                    $shop_gallery[] = 'uploads/users/' . $filename;
                }
            }
        }
        $shop_gallery_json = json_encode($shop_gallery);

        // Save to Database
        if ($is_edit) {
            // UPDATE (ห้ามแก้ OAuth fields - read-only)
            $sql = "UPDATE users SET 
                name = ?, email = ?, phone = ?, role = ?, 
                shop_name = ?, shop_cover_image = ?, shop_gallery = ?,
                social_links = ?, commission_rate = ?,
                bank_name = ?, bank_account_number = ?, bank_account_name = ?,
                id_card_image = ?, book_bank_image = ?,
                profile_image = ?, is_verified = ?,
                addr_house_no = ?, addr_subdistrict = ?, addr_district = ?, 
                addr_province = ?, addr_zipcode = ?,
                updated_at = NOW()
                WHERE id = ?";
            
            $stmt = $pdo->prepare($sql);
            $stmt->execute([
                $name, $email, $phone, $role,
                $shop_name, $shop_cover_image, $shop_gallery_json,
                $social_links, $commission_rate,
                $bank_name, $bank_account_number, $bank_account_name,
                $id_card_json, $book_bank_json,
                $profile_image, $is_verified,
                $addr_house_no, $addr_subdistrict, $addr_district,
                $addr_province, $addr_zipcode,
                $id
            ]);
        } else {
            // INSERT (normal user with password)
            $password = password_hash('123456', PASSWORD_DEFAULT); // Default password
            
            $sql = "INSERT INTO users (
                name, email, password, phone, role,
                shop_name, shop_cover_image, shop_gallery,
                social_links, commission_rate,
                bank_name, bank_account_number, bank_account_name,
                id_card_image, book_bank_image,
                profile_image, is_verified,
                addr_house_no, addr_subdistrict, addr_district,
                addr_province, addr_zipcode,
                oauth_provider, created_at
            ) VALUES (
                ?, ?, ?, ?, ?,
                ?, ?, ?,
                ?, ?,
                ?, ?, ?,
                ?, ?,
                ?, ?,
                ?, ?, ?,
                ?, ?,
                'normal', NOW()
            )";
            
            $stmt = $pdo->prepare($sql);
            $stmt->execute([
                $name, $email, $password, $phone, $role,
                $shop_name, $shop_cover_image, $shop_gallery_json,
                $social_links, $commission_rate,
                $bank_name, $bank_account_number, $bank_account_name,
                $id_card_json, $book_bank_json,
                $profile_image, $is_verified,
                $addr_house_no, $addr_subdistrict, $addr_district,
                $addr_province, $addr_zipcode
            ]);
        }

        echo json_encode(['success' => true]);

    } catch (Exception $e) {
        echo json_encode(['success' => false, 'message' => $e->getMessage()]);
    }
}

// --- Delete User ---
elseif ($action == 'delete') {
    try {
        $id = $_POST['id'];
        
        // ป้องกันการลบตัวเอง
        if (isset($_SESSION['admin_id']) && $id == $_SESSION['admin_id']) {
            throw new Exception('ไม่สามารถลบบัญชีของตัวเองได้');
        }

        $stmt = $pdo->prepare("DELETE FROM users WHERE id = ?");
        $stmt->execute([$id]);

        echo json_encode(['success' => true]);
    } catch (Exception $e) {
        echo json_encode(['success' => false, 'message' => $e->getMessage()]);
    }
}

// --- Bulk Verify ---
elseif ($action == 'bulk_verify') {
    try {
        $ids = json_decode($_POST['ids'] ?? '[]', true);
        $status = intval($_POST['status'] ?? 0);
        
        if (empty($ids)) throw new Exception('No users selected');
        
        $placeholders = implode(',', array_fill(0, count($ids), '?'));
        $stmt = $pdo->prepare("UPDATE users SET is_verified = ? WHERE id IN ($placeholders)");
        $stmt->execute(array_merge([$status], $ids));
        
        echo json_encode(['success' => true, 'count' => count($ids)]);
    } catch (Exception $e) {
        echo json_encode(['success' => false, 'message' => $e->getMessage()]);
    }
}

// --- Bulk Delete ---
elseif ($action == 'bulk_delete') {
    try {
        $ids = json_decode($_POST['ids'] ?? '[]', true);
        
        if (empty($ids)) throw new Exception('No users selected');
        
        $placeholders = implode(',', array_fill(0, count($ids), '?'));
        $stmt = $pdo->prepare("DELETE FROM users WHERE id IN ($placeholders)");
        $stmt->execute($ids);
        
        echo json_encode(['success' => true, 'count' => count($ids)]);
    } catch (Exception $e) {
        echo json_encode(['success' => false, 'message' => $e->getMessage()]);
    }
}

// --- Export CSV ---
elseif ($action == 'export_csv') {
    try {
        $where = "WHERE 1=1";
        $params = [];
        
        if (!empty($_GET['search'])) {
            $where .= " AND (name LIKE :s_name OR email LIKE :s_email OR phone LIKE :s_phone OR shop_name LIKE :s_shop)";
            $params[':s_name'] = "%{$_GET['search']}%";
            $params[':s_email'] = "%{$_GET['search']}%";
            $params[':s_phone'] = "%{$_GET['search']}%";
            $params[':s_shop'] = "%{$_GET['search']}%";
        }
        if (!empty($_GET['role'])) {
            $where .= " AND role = :role";
            $params[':role'] = $_GET['role'];
        }
        if (!empty($_GET['oauth'])) {
            $where .= " AND oauth_provider = :oauth";
            $params[':oauth'] = $_GET['oauth'];
        }
        if ($_GET['status'] !== '') {
            $where .= " AND is_verified = :status";
            $params[':status'] = $_GET['status'];
        }
        
        $sql = "SELECT id, name, email, phone, role, shop_name, oauth_provider, is_verified, 
                       bank_name, bank_account_number, bank_account_name, 
                       addr_province, created_at 
                FROM users $where ORDER BY created_at DESC";
        $stmt = $pdo->prepare($sql);
        $stmt->execute($params);
        $users = $stmt->fetchAll(PDO::FETCH_ASSOC);
        
        header('Content-Type: text/csv; charset=utf-8');
        header('Content-Disposition: attachment; filename="users_' . date('Ymd_His') . '.csv"');
        
        $output = fopen('php://output', 'w');
        fprintf($output, chr(0xEF).chr(0xBB).chr(0xBF)); // UTF-8 BOM
        
        fputcsv($output, ['ID', 'ชื่อ', 'อีเมล', 'เบอร์โทร', 'บทบาท', 'ชื่อร้าน', 'วิธีสมัคร', 'Verified', 'ธนาคาร', 'เลขบัญชี', 'ชื่อบัญชี', 'จังหวัด', 'วันที่สมัคร']);
        
        foreach ($users as $u) {
            fputcsv($output, [
                $u['id'],
                $u['name'],
                $u['email'],
                $u['phone'],
                $u['role'] === 'seller' ? 'ผู้ขาย' : 'ผู้ซื้อ',
                $u['shop_name'],
                $u['oauth_provider'],
                $u['is_verified'] ? 'Yes' : 'No',
                $u['bank_name'],
                $u['bank_account_number'],
                $u['bank_account_name'],
                $u['addr_province'],
                $u['created_at']
            ]);
        }
        
        fclose($output);
        exit();
        
    } catch (Exception $e) {
        echo json_encode(['success' => false, 'message' => $e->getMessage()]);
    }
}
?>
