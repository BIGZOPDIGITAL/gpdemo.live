<?php
// PATH: GPPRAT/admin/includes/functions.php

// ��ͧ�ѹ��� Start Session ���
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

/**
 * �ѧ��ѹ Debug ������
 */
function dd($data) {
    echo '<pre style="background: #222; color: #0f0; padding: 20px; z-index: 9999; position: relative;">';
    print_r($data);
    echo '</pre>';
    die();
}

/**
 * �ѧ��ѹ Redirect Ẻ Admin
 */
function admin_redirect($path) {
    header("Location: " . $path);
    exit();
}

/**
 * �ѧ��ѹ Auto-Logging (System Requirement #3)
 * �ѹ�֡�ء��á�зӢͧ Admin ŧ Database
 */
function logAdminActivity($pdo, $admin_id, $action, $target_type, $target_id, $details) {
    try {
        $sql = "INSERT INTO admin_logs (admin_id, action, target_type, target_id, details, ip_address, created_at) 
                VALUES (?, ?, ?, ?, ?, ?, NOW())";
        $stmt = $pdo->prepare($sql);
        $stmt->execute([
            $admin_id, 
            $action, 
            $target_type, 
            $target_id, 
            $details, 
            $_SERVER['REMOTE_ADDR'] ?? 'UNKNOWN'
        ]);
    } catch (Exception $e) {
        // �ó� Log ������� ����÷�����к���ѡ�ѧ �����¼�ҹ���ͺѹ�֡ error file
        error_log("Logging Failed: " . $e->getMessage());
    }
}

/**
 * ========================================
 * SETTINGS FUNCTIONS
 * ========================================
 */

/**
 * �֧��� Setting �ҡ Database
 */
function get_setting($key, $default = '') {
    global $pdo;
    try {
        $stmt = $pdo->prepare("SELECT setting_value FROM settings WHERE setting_key = ?");
        $stmt->execute([$key]);
        $value = $stmt->fetchColumn();
        return $value !== false ? $value : $default;
    } catch (PDOException $e) {
        error_log("Error getting setting '{$key}': " . $e->getMessage());
        return $default;
    }
}

/**
 * �֧��� Settings ���µ�Ǿ�����ѹ
 */
function get_settings($keys = []) {
    global $pdo;
    try {
        if (empty($keys)) {
            $stmt = $pdo->query("SELECT setting_key, setting_value FROM settings");
            return $stmt->fetchAll(PDO::FETCH_KEY_PAIR);
        } else {
            $placeholders = str_repeat('?,', count($keys) - 1) . '?';
            $stmt = $pdo->prepare("SELECT setting_key, setting_value FROM settings WHERE setting_key IN ($placeholders)");
            $stmt->execute($keys);
            return $stmt->fetchAll(PDO::FETCH_KEY_PAIR);
        }
    } catch (PDOException $e) {
        error_log("Error getting settings: " . $e->getMessage());
        return [];
    }
}

/**
 * �ѹ�֡��� Setting ŧ Database
 */
function update_setting($key, $value) {
    global $pdo;
    try {
        $stmt = $pdo->prepare("
            INSERT INTO settings (setting_key, setting_value) 
            VALUES (?, ?) 
            ON DUPLICATE KEY UPDATE setting_value = VALUES(setting_value)
        ");
        return $stmt->execute([$key, $value]);
    } catch (PDOException $e) {
        error_log("Error updating setting '{$key}': " . $e->getMessage());
        return false;
    }
}

/**
 * �֧ URL �ͧ�ٻ Setting
 */
function get_setting_image_url($key, $subfolder = 'settings', $default = '/assets/images/no-image.png') {
    $filename = get_setting($key);
    
    if (empty($filename)) {
        return $default;
    }
    
    if (strpos($filename, 'http') === 0) {
        return $filename;
    }
    
    return '/assets/uploads/' . $subfolder . '/' . $filename;
}

/**
 * Format ����Ţ���Թ�ҷ
 */
function format_price($amount, $decimals = 2) {
    return number_format($amount, $decimals, '.', ',');
}

/**
 * Sanitize ��ͤ�����ͧ�ѹ XSS
 */
function clean_text($text) {
    return htmlspecialchars($text, ENT_QUOTES, 'UTF-8');
}

/**
 * �� JSON Response
 */
function json_response($success, $data = null, $message = '') {
    header('Content-Type: application/json; charset=utf-8');
    $response = ['success' => $success];
    
    if ($data !== null) {
        $response['data'] = $data;
    }
    
    if (!empty($message)) {
        $response['message'] = $message;
    }
    
    echo json_encode($response);
    exit();
}

/**
 * ========================================
 * NOTIFICATION FUNCTION (NEW)
 * ========================================
 */
function send_notification($user_id, $title, $message, $link = '#') {
    global $pdo;
    try {
        // ��Ǩ�ͺ��͹����յ��ҧ notifications ������� (���ͤ�����ʹ���)
        $stmt = $pdo->prepare("INSERT INTO notifications (user_id, title, message, link, is_read, created_at) VALUES (?, ?, ?, ?, 0, NOW())");
        $stmt->execute([$user_id, $title, $message, $link]);
        return true;
    } catch (PDOException $e) {
        error_log("Notification Error: " . $e->getMessage());
        return false;
    }
}

/**
 * ========================================
 * IMAGE HELPER FUNCTIONS (OAuth Support)
 * ========================================
 * สำหรับจัดการรูปภาพที่อาจเป็น full URL (จาก OAuth) 
 * หรือ relative path (จาก upload)
 */

/**
 * แปลง image path ให้ถูกต้อง
 * - ถ้าเป็น full URL (http:// หรือ https://) ให้ใช้ตรงๆ
 * - ถ้าเป็น relative path ให้เพิ่ม prefix
 * 
 * @param string $image_path - path ของรูป
 * @param string $prefix - prefix ที่จะเพิ่ม (default: '../../../')
 * @param string $default - รูป default ถ้าไม่มี
 * @return string
 */
function get_image_url($image_path, $prefix = '../../../', $default = 'assets/images/no-image.png') {
    // ถ้าไม่มีรูป
    if (empty($image_path)) {
        return $prefix . $default;
    }
    
    // ถ้าเป็น full URL (OAuth image from Google/LINE)
    if (strpos($image_path, 'http://') === 0 || strpos($image_path, 'https://') === 0) {
        return $image_path;
    }
    
    // ถ้าเป็น relative path (uploaded file)
    return $prefix . $image_path;
}

/**
 * แสดง image tag พร้อม fallback
 * 
 * @param string $image_path - path ของรูป
 * @param string $alt - alt text
 * @param string $class - CSS class
 * @param string $prefix - prefix ที่จะเพิ่ม (default: '../../../')
 * @return string
 */
function render_image($image_path, $alt = '', $class = '', $prefix = '../../../') {
    $src = get_image_url($image_path, $prefix);
    $default_fallback = $prefix . 'assets/images/no-image.png';
    
    return sprintf(
        '<img src="%s" alt="%s" class="%s" onerror="this.src=\'%s\'">',
        htmlspecialchars($src),
        htmlspecialchars($alt),
        htmlspecialchars($class),
        htmlspecialchars($default_fallback)
    );
}

/**
 * เช็คว่าเป็น full URL หรือไม่
 * 
 * @param string $path
 * @return bool
 */
function is_full_url($path) {
    if (empty($path)) return false;
    return (strpos($path, 'http://') === 0 || strpos($path, 'https://') === 0);
}

/**
 * ดึง avatar URL จาก user data
 * 
 * @param array|object $user - user data
 * @param string $prefix - prefix path (default: '../../../')
 * @return string
 */
function get_avatar_url($user, $prefix = '../../../') {
    $profile_image = is_array($user) ? ($user['profile_image'] ?? '') : ($user->profile_image ?? '');
    return get_image_url($profile_image, $prefix);
}

/**
 * ดึง OAuth display name
 * 
 * @param array|object $user - user data
 * @return string
 */
function get_oauth_display_name($user) {
    $provider = is_array($user) ? ($user['oauth_provider'] ?? 'normal') : ($user->oauth_provider ?? 'normal');
    
    switch ($provider) {
        case 'google':
            return 'Google';
        case 'line':
            return 'LINE';
        case 'both':
            return 'Google & LINE';
        default:
            return 'Email/Password';
    }
}

/**
 * เช็คว่า user มี Google OAuth หรือไม่
 * 
 * @param array|object $user
 * @return bool
 */
function has_google_oauth($user) {
    $google_id = is_array($user) ? ($user['google_id'] ?? '') : ($user->google_id ?? '');
    return !empty($google_id);
}

/**
 * เช็คว่า user มี LINE OAuth หรือไม่
 * 
 * @param array|object $user
 * @return bool
 */
function has_line_oauth($user) {
    $line_id = is_array($user) ? ($user['line_oauth_id'] ?? '') : ($user->line_oauth_id ?? '');
    return !empty($line_id);
}

/**
 * เช็คว่า user มี password หรือไม่
 * 
 * @param array|object $user
 * @return bool
 */
function has_password($user) {
    $password = is_array($user) ? ($user['password'] ?? '') : ($user->password ?? '');
    return !empty($password);
}

/**
 * เช็คว่า user สมัครผ่าน OAuth หรือไม่
 * 
 * @param array|object $user
 * @return bool
 */
function is_oauth_user($user) {
    $provider = is_array($user) ? ($user['oauth_provider'] ?? 'normal') : ($user->oauth_provider ?? 'normal');
    return in_array($provider, ['google', 'line', 'both']);
}
?>