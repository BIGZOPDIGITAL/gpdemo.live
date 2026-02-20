<?php
/**
 * GP.Parts - OAuth Configuration (Database Version)
 * Google & LINE Login Settings - ดึงข้อมูลจาก database
 * ใช้ get_setting() จาก functions.php ที่มีอยู่แล้ว
 */

// ไม่ต้อง include settings_helper.php เพราะใช้ function จาก functions.php แทน
// functions.php มี get_setting() อยู่แล้ว

// ==========================================
// GOOGLE OAUTH SETTINGS (จาก Database)
// ==========================================
$google_enabled = get_setting('google_oauth_enabled', '0') === '1';
$google_client_id = get_setting('google_client_id', '');
$google_client_secret = get_setting('google_client_secret', '');

define('GOOGLE_OAUTH_ENABLED', $google_enabled);
define('GOOGLE_CLIENT_ID', $google_client_id);
define('GOOGLE_CLIENT_SECRET', $google_client_secret);
define('GOOGLE_REDIRECT_URI', BASE_URL . '/oauth/google-callback.php');

// Google OAuth URLs
define('GOOGLE_AUTH_URL', 'https://accounts.google.com/o/oauth2/v2/auth');
define('GOOGLE_TOKEN_URL', 'https://oauth2.googleapis.com/token');
define('GOOGLE_USERINFO_URL', 'https://www.googleapis.com/oauth2/v2/userinfo');

// ==========================================
// LINE OAUTH SETTINGS (จาก Database)
// ==========================================
$line_enabled = get_setting('line_oauth_enabled', '0') === '1';
$line_channel_id = get_setting('line_channel_id', '');
$line_channel_secret = get_setting('line_channel_secret', '');

define('LINE_OAUTH_ENABLED', $line_enabled);
define('LINE_CHANNEL_ID', $line_channel_id);
define('LINE_CHANNEL_SECRET', $line_channel_secret);
define('LINE_REDIRECT_URI', BASE_URL . '/oauth/line-callback.php');

// LINE OAuth URLs
define('LINE_AUTH_URL', 'https://access.line.me/oauth2/v2.1/authorize');
define('LINE_TOKEN_URL', 'https://api.line.me/oauth2/v2.1/token');
define('LINE_PROFILE_URL', 'https://api.line.me/v2/profile');

// ==========================================
// OAUTH HELPER FUNCTIONS
// ==========================================

/**
 * Check if any OAuth provider is enabled and configured
 */
function is_any_oauth_enabled() {
    return (GOOGLE_OAUTH_ENABLED && !empty(GOOGLE_CLIENT_ID)) || 
           (LINE_OAUTH_ENABLED && !empty(LINE_CHANNEL_ID));
}

/**
 * Generate Google OAuth URL (only if enabled)
 */
function get_google_auth_url() {
    if (!GOOGLE_OAUTH_ENABLED || empty(GOOGLE_CLIENT_ID)) {
        return null;
    }
    
    $params = [
        'client_id' => GOOGLE_CLIENT_ID,
        'redirect_uri' => GOOGLE_REDIRECT_URI,
        'response_type' => 'code',
        'scope' => 'email profile',
        'access_type' => 'online',
        'state' => generate_oauth_state()
    ];
    
    return GOOGLE_AUTH_URL . '?' . http_build_query($params);
}

/**
 * Generate LINE OAuth URL (only if enabled)
 */
function get_line_auth_url() {
    if (!LINE_OAUTH_ENABLED || empty(LINE_CHANNEL_ID)) {
        return null;
    }
    
    $params = [
        'response_type' => 'code',
        'client_id' => LINE_CHANNEL_ID,
        'redirect_uri' => LINE_REDIRECT_URI,
        'state' => generate_oauth_state(),
        'scope' => 'profile openid email'
    ];
    
    return LINE_AUTH_URL . '?' . http_build_query($params);
}

/**
 * Generate and store OAuth state in DATABASE (แทน Session)
 */
function generate_oauth_state() {
    global $pdo;
    
    $state = bin2hex(random_bytes(32));
    $user_ip = $_SERVER['REMOTE_ADDR'] ?? '';
    $user_agent = $_SERVER['HTTP_USER_AGENT'] ?? '';
    $expires_at = date('Y-m-d H:i:s', time() + 600); // 10 นาที
    
    try {
        // ลบ state เก่าที่หมดอายุ
        $pdo->exec("DELETE FROM oauth_states WHERE expires_at < NOW()");
        
        // เก็บ state ใหม่
        $stmt = $pdo->prepare("INSERT INTO oauth_states (state, user_ip, user_agent, expires_at) VALUES (?, ?, ?, ?)");
        $stmt->execute([$state, $user_ip, $user_agent, $expires_at]);
        
        return $state;
    } catch (Exception $e) {
        error_log("Failed to create OAuth state: " . $e->getMessage());
        return null;
    }
}

/**
 * Verify OAuth state from DATABASE
 */
function verify_oauth_state($state) {
    global $pdo;
    
    try {
        // ลบ state เก่าที่หมดอายุ
        $pdo->exec("DELETE FROM oauth_states WHERE expires_at < NOW()");
        
        // เช็ค state
        $stmt = $pdo->prepare("SELECT id FROM oauth_states WHERE state = ? AND expires_at > NOW()");
        $stmt->execute([$state]);
        $result = $stmt->fetch();
        
        if ($result) {
            // ลบ state ที่ใช้แล้ว (one-time use)
            $pdo->prepare("DELETE FROM oauth_states WHERE state = ?")->execute([$state]);
            return true;
        }
        
        return false;
    } catch (Exception $e) {
        error_log("Failed to verify OAuth state: " . $e->getMessage());
        return false;
    }
}

/**
 * Get OAuth access token from Google
 */
function get_google_access_token($code) {
    if (!GOOGLE_OAUTH_ENABLED) return null;
    
    $post_data = [
        'code' => $code,
        'client_id' => GOOGLE_CLIENT_ID,
        'client_secret' => GOOGLE_CLIENT_SECRET,
        'redirect_uri' => GOOGLE_REDIRECT_URI,
        'grant_type' => 'authorization_code'
    ];
    
    $ch = curl_init(GOOGLE_TOKEN_URL);
    curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
    curl_setopt($ch, CURLOPT_POST, true);
    curl_setopt($ch, CURLOPT_POSTFIELDS, http_build_query($post_data));
    $response = curl_exec($ch);
    curl_close($ch);
    
    return json_decode($response, true);
}

/**
 * Get user info from Google
 */
function get_google_user_info($access_token) {
    if (!GOOGLE_OAUTH_ENABLED) return null;
    
    $ch = curl_init(GOOGLE_USERINFO_URL);
    curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
    curl_setopt($ch, CURLOPT_HTTPHEADER, [
        'Authorization: Bearer ' . $access_token
    ]);
    $response = curl_exec($ch);
    curl_close($ch);
    
    return json_decode($response, true);
}

/**
 * Get OAuth access token from LINE
 */
function get_line_access_token($code) {
    if (!LINE_OAUTH_ENABLED) return null;
    
    $post_data = [
        'grant_type' => 'authorization_code',
        'code' => $code,
        'redirect_uri' => LINE_REDIRECT_URI,
        'client_id' => LINE_CHANNEL_ID,
        'client_secret' => LINE_CHANNEL_SECRET
    ];
    
    $ch = curl_init(LINE_TOKEN_URL);
    curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
    curl_setopt($ch, CURLOPT_POST, true);
    curl_setopt($ch, CURLOPT_POSTFIELDS, http_build_query($post_data));
    $response = curl_exec($ch);
    curl_close($ch);
    
    return json_decode($response, true);
}

/**
 * Get user profile from LINE
 */
function get_line_user_profile($access_token) {
    if (!LINE_OAUTH_ENABLED) return null;
    
    $ch = curl_init(LINE_PROFILE_URL);
    curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
    curl_setopt($ch, CURLOPT_HTTPHEADER, [
        'Authorization: Bearer ' . $access_token
    ]);
    $response = curl_exec($ch);
    curl_close($ch);
    
    return json_decode($response, true);
}