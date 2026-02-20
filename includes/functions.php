<?php
// includes/functions.php

/**
 * ฟังก์ชันช่วย Debug ค่าตัวแปร (Dump & Die)
 */
function dd($data) {
    echo '<pre style="background: #1a1a1a; color: #00ff00; padding: 20px; border-radius: 10px; z-index: 9999; position: relative;">';
    print_r($data);
    echo '</pre>';
    die();
}

/**
 * สร้าง URL แบบเต็ม (ป้องกัน Link พัง)
 * ตัวอย่าง: base_url('assets/css/style.css')
 */
function base_url($path = '') {
    return rtrim(BASE_URL, '/') . '/' . ltrim($path, '/');
}

/**
 * Redirect ไปหน้าอื่นอย่างปลอดภัย
 */
function redirect($path) {
    header("Location: " . base_url($path));
    exit();
}

/**
 * สร้าง CSRF Token สำหรับฟอร์ม (ป้องกันการ Hack)
 */
function generate_csrf_token() {
    if (empty($_SESSION['csrf_token'])) {
        $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
    }
    return $_SESSION['csrf_token'];
}

/**
 * ตรวจสอบ CSRF Token
 */
function verify_csrf_token($token) {
    return isset($_SESSION['csrf_token']) && hash_equals($_SESSION['csrf_token'], $token);
}

/**
 * จัดรูปแบบราคา (เช่น 1000 -> 1,000.00)
 */
function format_price($amount) {
    return number_format((float)$amount, 2);
}

/**
 * ระบบ Flash Message (แจ้งเตือนครั้งเดียวแล้วหายไป)
 * ใช้สำหรับแจ้ง: "บันทึกสำเร็จ", "รหัสผ่านผิด"
 */
function set_flash($message, $type = 'success') {
    $_SESSION['flash_message'] = [
        'message' => $message,
        'type' => $type // success, error, warning
    ];
}

function get_flash() {
    if (isset($_SESSION['flash_message'])) {
        $flash = $_SESSION['flash_message'];
        unset($_SESSION['flash_message']);
        
        // Return HTML สำหรับ Tailwind CSS
        $bg_color = ($flash['type'] === 'error') ? 'bg-red-100 text-red-700' : 'bg-green-100 text-green-700';
        return "<div class='{$bg_color} p-4 rounded-lg mb-4 text-sm font-bold text-center animate-pulse'>{$flash['message']}</div>";
    }
    return '';
}

/**
 * ตรวจสอบว่า Login หรือยัง
 */
function is_logged_in() {
    return isset($_SESSION['user_id']);
}

/**
 * ดึงข้อมูล User ปัจจุบัน
 */
function current_user() {
    if (is_logged_in()) {
        return [
            'id' => $_SESSION['user_id'],
            'name' => $_SESSION['user_name'] ?? 'User',
            'role' => $_SESSION['user_role'] ?? 'member'
        ];
    }
    return null;
}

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

?>