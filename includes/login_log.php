<?php
/**
 * GP.Parts - Login Log Helper
 * เก็บ log การเข้าสู่ระบบ (Admin + User): ใคร, เบราว์เซอร์, IP
 * ใช้: require แล้วเรียก log_login($pdo, 'admin', $admin_id, $username);
 */

if (!function_exists('log_login')) {

/**
 * Parse User-Agent เป็นชื่อเบราว์เซอร์และ platform
 */
function parse_user_agent($ua) {
    if (empty($ua)) return ['browser' => null, 'platform' => null];
    $ua = substr($ua, 0, 500);
    $browser = null;
    $platform = null;
    if (preg_match('/MSIE\s(\d+)/i', $ua)) $browser = 'Internet Explorer';
    elseif (preg_match('/Edg\//i', $ua)) $browser = 'Edge';
    elseif (preg_match('/Chrome\//i', $ua) && !preg_match('/Chromium|Edg/i', $ua)) $browser = 'Chrome';
    elseif (preg_match('/Safari\//i', $ua) && !preg_match('/Chrome/i', $ua)) $browser = 'Safari';
    elseif (preg_match('/Firefox\//i', $ua)) $browser = 'Firefox';
    elseif (preg_match('/OPR\//i', $ua)) $browser = 'Opera';
    elseif (preg_match('/SamsungBrowser/i', $ua)) $browser = 'Samsung Internet';
    elseif (preg_match('/Line\//i', $ua)) $browser = 'LINE';
    else $browser = 'Other';
    if (preg_match('/Windows NT/i', $ua)) $platform = 'Windows';
    elseif (preg_match('/Mac OS X/i', $ua)) $platform = 'macOS';
    elseif (preg_match('/iPhone|iPad/i', $ua)) $platform = (strpos($ua, 'iPad') !== false) ? 'iPad' : 'iPhone';
    elseif (preg_match('/Android/i', $ua)) $platform = 'Android';
    elseif (preg_match('/Linux/i', $ua)) $platform = 'Linux';
    else $platform = 'Other';
    return ['browser' => $browser, 'platform' => $platform];
}

/**
 * บันทึก log การ Login
 * @param PDO $pdo
 * @param string $login_type 'admin' หรือ 'user'
 * @param int $user_id id จาก admins หรือ users
 * @param string $identifier username (admin) หรือ email (user) สำหรับแสดง
 * @param string $login_method 'form', 'google', 'line'
 */
function log_login($pdo, $login_type, $user_id, $identifier = '', $login_method = 'form') {
    if (!$pdo || !in_array($login_type, ['admin', 'user'], true)) return false;
    $user_id = (int) $user_id;
    $ip = $_SERVER['HTTP_X_FORWARDED_FOR'] ?? $_SERVER['HTTP_X_REAL_IP'] ?? $_SERVER['REMOTE_ADDR'] ?? '';
    if (strpos($ip, ',') !== false) $ip = trim(explode(',', $ip)[0]);
    $ip = substr($ip, 0, 45);
    $ua_raw = $_SERVER['HTTP_USER_AGENT'] ?? '';
    $parsed = parse_user_agent($ua_raw);
    $browser = $parsed['browser'];
    $platform = $parsed['platform'];
    $identifier = substr(trim($identifier), 0, 255);
    $login_method = in_array($login_method, ['form', 'google', 'line'], true) ? $login_method : 'form';
    try {
        $stmt = $pdo->prepare("
            INSERT INTO login_logs (login_type, user_id, identifier, ip_address, user_agent, browser, platform, login_method, created_at)
            VALUES (?, ?, ?, ?, ?, ?, ?, ?, NOW())
        ");
        $stmt->execute([$login_type, $user_id, $identifier, $ip, $ua_raw, $browser, $platform, $login_method]);
        return true;
    } catch (PDOException $e) {
        error_log('login_log: ' . $e->getMessage());
        return false;
    }
}
}
