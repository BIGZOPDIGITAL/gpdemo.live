<?php
// File: admin/modules/settings/api.php
session_start();
require_once '../../../config/database.php';
require_once '../../includes/security.php';

set_json_headers();

// Check Auth: ใช้ session admin_id
if (!isset($_SESSION['admin_id'])) {
    http_response_code(401);
    echo json_encode(['success' => false, 'message' => 'Unauthorized']);
    exit();
}

// Security: Rate Limiting (60 requests/min)
rate_limit($pdo, 'settings_api');

// Security: CSRF Check for write operations
csrf_check();

$admin_id = $_SESSION['admin_id'];
$action = $_GET['action'] ?? 'get_all';

try {
    switch ($action) {
        
        // --- 1. จัดการ SETTINGS ---
        
        case 'get_settings':
            $stmt = $pdo->query("SELECT setting_key, setting_value FROM settings");
            $settings = $stmt->fetchAll(PDO::FETCH_KEY_PAIR); 
            
            // ใช้ Relative Path แทน Constant
            function getFileUrl($filename, $subfolder = 'settings') {
                if (empty($filename)) return '../../../assets/images/no-image.png';
                return (strpos($filename, 'http') === 0) 
                    ? $filename 
                    : '../../../assets/uploads/' . $subfolder . '/' . $filename;
            }

            // Prepare Image URLs
            $settings['site_logo_url'] = getFileUrl($settings['site_logo'] ?? '');
            $settings['site_favicon_url'] = getFileUrl($settings['site_favicon'] ?? '');
            $settings['site_icon_inverse_url'] = getFileUrl($settings['site_icon_inverse'] ?? '');
            $settings['site_main_banner_url'] = getFileUrl($settings['site_main_banner'] ?? '');
            $settings['site_hero_image_url'] = getFileUrl($settings['site_hero_image'] ?? '');
            $settings['site_bg_pattern_url'] = getFileUrl($settings['site_bg_pattern'] ?? '');
            
            // ★ NEW: Easy Slip default values
            if (!isset($settings['easyslip_enabled'])) $settings['easyslip_enabled'] = '0';
            if (!isset($settings['easyslip_api_key'])) $settings['easyslip_api_key'] = '';
            if (!isset($settings['easyslip_check_duplicate'])) $settings['easyslip_check_duplicate'] = '1';
            
            // ★ NEW: OAuth default values
            if (!isset($settings['google_oauth_enabled'])) $settings['google_oauth_enabled'] = '0';
            if (!isset($settings['google_client_id'])) $settings['google_client_id'] = '';
            if (!isset($settings['google_client_secret'])) $settings['google_client_secret'] = '';
            if (!isset($settings['line_oauth_enabled'])) $settings['line_oauth_enabled'] = '0';
            if (!isset($settings['line_channel_id'])) $settings['line_channel_id'] = '';
            if (!isset($settings['line_channel_secret'])) $settings['line_channel_secret'] = '';
            
            echo json_encode(['success' => true, 'data' => $settings]);
            break;

        case 'save_settings':
            if ($_SERVER['REQUEST_METHOD'] !== 'POST') throw new Exception("Invalid Method");

            $upload_dir = __DIR__ . '/../../../assets/uploads/settings/';
            if (!is_dir($upload_dir)) mkdir($upload_dir, 0755, true);

            $file_inputs = [
                'site_logo' => 'logo_',
                'site_favicon' => 'favicon_',
                'site_icon_inverse' => 'icon_inverse_',
                'site_main_banner' => 'banner_',
                'site_hero_image' => 'hero_',
                'site_bg_pattern' => 'bg_pattern_'
            ];

            foreach ($file_inputs as $input_name => $prefix) {
                if (!empty($_FILES[$input_name]['name']) && $_FILES[$input_name]['error'] === UPLOAD_ERR_OK) {
                    // Validate uploaded image
                    $validation = validate_image_upload($_FILES[$input_name]);
                    if (!$validation['valid']) {
                        error_log("Settings upload validation failed for $input_name: " . $validation['error']);
                        continue; // Skip invalid files
                    }
                    
                    $new_name = generate_safe_filename($prefix, $validation['ext']);
                    
                    if (move_uploaded_file($_FILES[$input_name]['tmp_name'], $upload_dir . $new_name)) {
                        $pdo->prepare("REPLACE INTO settings (setting_key, setting_value) VALUES (?, ?)")
                            ->execute([$input_name, $new_name]);
                    }
                }
            }

            // ★ Handle checkboxes (ensure '0' is sent if unchecked)
            $checkbox_fields = ['ai_feature_enable', 'easyslip_enabled', 'easyslip_check_duplicate', 'google_oauth_enabled', 'line_oauth_enabled'];
            foreach ($checkbox_fields as $field) {
                if (!isset($_POST[$field])) {
                    $pdo->prepare("REPLACE INTO settings (setting_key, setting_value) VALUES (?, '0')")
                        ->execute([$field]);
                }
            }

            $exclude_keys = array_merge(array_keys($file_inputs), $checkbox_fields); 
            foreach ($_POST as $key => $value) {
                if (!in_array($key, $exclude_keys)) {
                    $pdo->prepare("REPLACE INTO settings (setting_key, setting_value) VALUES (?, ?)")
                        ->execute([$key, trim($value)]);
                } elseif (in_array($key, $checkbox_fields) && isset($_POST[$key])) {
                    // Save checked checkboxes
                    $pdo->prepare("REPLACE INTO settings (setting_key, setting_value) VALUES (?, '1')")
                        ->execute([$key]);
                }
            }
            
            // Add Log
            logAdminAction($pdo, $admin_id, 'update_settings', 'settings', 0, 'อัปเดตการตั้งค่าระบบ');

            echo json_encode(['success' => true, 'message' => 'บันทึกข้อมูลสำเร็จ']);
            break;


        // --- 2. จัดการ FAQ ---

        case 'list_faqs':
            $stmt = $pdo->query("SELECT * FROM faqs ORDER BY sort_order ASC, id ASC");
            echo json_encode(['success' => true, 'data' => $stmt->fetchAll(PDO::FETCH_ASSOC)]);
            break;

        case 'save_faq':
            $id = (int)($_POST['id'] ?? 0);
            $question = trim($_POST['question'] ?? '');
            $answer = trim($_POST['answer'] ?? '');
            $sort_order = (int)($_POST['sort_order'] ?? 0);
            
            if (empty($question) || empty($answer)) throw new Exception("กรุณากรอกคำถามและคำตอบ");

            if ($id > 0) {
                $stmt = $pdo->prepare("UPDATE faqs SET question=?, answer=?, sort_order=? WHERE id=?");
                $stmt->execute([$question, $answer, $sort_order, $id]);
                logAdminAction($pdo, $admin_id, 'update_faq', 'faq', $id, "แก้ไข FAQ: $question");
            } else {
                $stmt = $pdo->prepare("INSERT INTO faqs (question, answer, sort_order) VALUES (?, ?, ?)");
                $stmt->execute([$question, $answer, $sort_order]);
                $id = $pdo->lastInsertId();
                logAdminAction($pdo, $admin_id, 'create_faq', 'faq', $id, "เพิ่ม FAQ: $question");
            }
            echo json_encode(['success' => true]);
            break;

        case 'delete_faq':
            $id = (int)$_POST['id'];
            $pdo->prepare("DELETE FROM faqs WHERE id = ?")->execute([$id]);
            logAdminAction($pdo, $admin_id, 'delete_faq', 'faq', $id, "ลบ FAQ ID: $id");
            echo json_encode(['success' => true]);
            break;

        default:
            echo json_encode(['success' => false, 'message' => 'Invalid action']);
    }

} catch (Exception $e) {
    http_response_code(400);
    echo json_encode(['success' => false, 'message' => $e->getMessage()]);
}

// Helper Function
function logAdminAction($pdo, $admin_id, $action, $target_type, $target_id, $details) {
    try {
        $sql = "INSERT INTO admin_logs (admin_id, action, target_type, target_id, details, ip_address, created_at) VALUES (?, ?, ?, ?, ?, ?, NOW())";
        $stmt = $pdo->prepare($sql);
        $stmt->execute([$admin_id, $action, $target_type, $target_id, $details, $_SERVER['REMOTE_ADDR'] ?? 'UNKNOWN']);
    } catch (Exception $e) { }
}
?>