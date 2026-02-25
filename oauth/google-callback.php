<?php
/**
 * GP.Parts - Google OAuth Callback
 * ใช้ Database State - ไม่มีปัญหา Session Mismatch!
 */

require_once __DIR__ . '/../config/config.php';
require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/google-oauth-helper.php';
require_once __DIR__ . '/../includes/login_log.php';

// ========================================
// LOAD GOOGLE CREDENTIALS FROM DATABASE
// ========================================

require_once __DIR__ . '/../includes/functions.php';

$google_enabled = get_setting('google_oauth_enabled', '0') === '1';
$google_client_id = get_setting('google_client_id', '');
$google_client_secret = get_setting('google_client_secret', '');
$google_redirect_uri = BASE_URL . '/oauth/google-callback.php';

// ========================================
// CHECK CONFIGURATION
// ========================================

if (!$google_enabled || empty($google_client_id) || empty($google_client_secret)) {
    die('Google OAuth is not configured. Please enable it in admin settings.');
}

// ========================================
// CHECK PARAMETERS
// ========================================

if (!isset($_GET['code']) || !isset($_GET['state'])) {
    header('Location: ' . BASE_URL . '/login.php?error=missing_parameters');
    exit;
}

$code = $_GET['code'];
$state = $_GET['state'];

// ========================================
// VERIFY STATE (from Database)
// ========================================

if (!verify_oauth_state($pdo, $state)) {
    // State ไม่ตรงหรือหมดอายุ
    header('Location: ' . BASE_URL . '/login.php?error=invalid_state&msg=' . urlencode('Security check failed. Please try again.'));
    exit;
}

// ========================================
// EXCHANGE CODE FOR TOKEN
// ========================================

$access_token = exchange_google_code(
    $code,
    $google_client_id,
    $google_client_secret,
    $google_redirect_uri
);

if (!$access_token) {
    header('Location: ' . BASE_URL . '/login.php?error=token_failed');
    exit;
}

// ========================================
// GET USER INFO FROM GOOGLE
// ========================================

$google_user = get_google_user_info($access_token);

if (!$google_user) {
    header('Location: ' . BASE_URL . '/login.php?error=userinfo_failed');
    exit;
}

// ========================================
// CREATE OR UPDATE USER
// ========================================

try {
    $user = create_or_update_google_user($pdo, $google_user);
    
    if (!$user) {
        throw new Exception('Failed to create or update user');
    }
    
} catch (Exception $e) {
    error_log('Google OAuth Error: ' . $e->getMessage());
    header('Location: ' . BASE_URL . '/login.php?error=database_error');
    exit;
}

// ========================================
// LOGIN USER
// ========================================

login_user($user);

// Log การ Login (User, Google)
log_login($pdo, 'user', $user['id'], $user['email'], 'google');

// ========================================
// REDIRECT TO HOME
// ========================================

header('Location: ' . BASE_URL . '/index.php');
exit;
