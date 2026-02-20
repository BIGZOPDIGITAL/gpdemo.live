<?php
/**
 * OAuth Helper Functions
 * เช็คว่า user สมัครมาทางไหน และมี OAuth provider อะไรบ้าง
 */

/**
 * เช็คว่า user มี Google OAuth หรือไม่
 */
function has_google_oauth($user) {
    return !empty($user['google_id']);
}

/**
 * เช็คว่า user มี LINE OAuth หรือไม่
 */
function has_line_oauth($user) {
    return !empty($user['line_oauth_id']);
}

/**
 * เช็คว่า user สมัครมาทาง OAuth หรือไม่ (ไม่ใช่ email/password)
 */
function is_oauth_user($user) {
    return in_array($user['oauth_provider'], ['google', 'line', 'both']);
}

/**
 * เช็คว่า user สมัครมาทาง Google หรือไม่
 */
function is_google_user($user) {
    return $user['oauth_provider'] === 'google' || $user['oauth_provider'] === 'both';
}

/**
 * เช็คว่า user สมัครมาทาง LINE หรือไม่
 */
function is_line_user($user) {
    return $user['oauth_provider'] === 'line' || $user['oauth_provider'] === 'both';
}

/**
 * เช็คว่า user สมัครด้วย email/password หรือไม่
 */
function is_normal_user($user) {
    return $user['oauth_provider'] === 'normal';
}

/**
 * ดึง OAuth providers ที่ user มี (array)
 */
function get_user_oauth_providers($user) {
    $providers = [];
    
    if (has_google_oauth($user)) {
        $providers[] = 'google';
    }
    
    if (has_line_oauth($user)) {
        $providers[] = 'line';
    }
    
    return $providers;
}

/**
 * ดึงชื่อ OAuth provider ที่ user สมัครมา (สำหรับแสดง)
 */
function get_oauth_display_name($user) {
    switch ($user['oauth_provider']) {
        case 'google':
            return 'Google';
        case 'line':
            return 'LINE';
        case 'both':
            return 'Google & LINE';
        case 'normal':
        default:
            return 'Email/Password';
    }
}

/**
 * เช็คว่า user สามารถเปลี่ยนรหัสผ่านได้หรือไม่
 * (OAuth-only users ที่ไม่มี password ไม่สามารถเปลี่ยนได้)
 */
function can_change_password($user) {
    // ถ้ามี password (not null) = สามารถเปลี่ยนได้
    // ถ้า password = null (OAuth-only) = ไม่สามารถเปลี่ยนได้
    return !empty($user['password']);
}

/**
 * เช็คว่า user ต้องมี password หรือไม่
 * (ถ้าเป็น OAuth-only และไม่มี password ต้องสร้าง password ก่อนถึงจะ unlink OAuth ได้)
 */
function requires_password_before_unlink($user) {
    return is_oauth_user($user) && empty($user['password']);
}

/**
 * ดึงข้อมูล OAuth IDs ของ user
 */
function get_oauth_ids($user) {
    return [
        'google_id' => $user['google_id'] ?? null,
        'line_id' => $user['line_oauth_id'] ?? null
    ];
}
