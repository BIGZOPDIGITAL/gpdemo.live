<?php
/**
 * GP.Parts - LINE OAuth Callback
 * Database Structure: google_id, line_oauth_id, oauth_provider
 */

session_start();
require_once '../config/config.php';
require_once '../config/database.php';
require_once '../includes/functions.php';
require_once '../includes/login_log.php';
require_once '../config/oauth_config.php';

// Check if LINE OAuth is enabled
if (!LINE_OAUTH_ENABLED || empty(LINE_CHANNEL_ID) || empty(LINE_CHANNEL_SECRET)) {
    header("Location: ../login.php?error=oauth_disabled");
    exit();
}

// Check for code and state
if (!isset($_GET['code']) || !isset($_GET['state'])) {
    header("Location: ../login.php?error=oauth_failed");
    exit();
}

// Verify state (CSRF protection)
if (!verify_oauth_state($_GET['state'])) {
    header("Location: ../login.php?error=invalid_state");
    exit();
}

try {
    // Exchange code for access token
    $token_data = get_line_access_token($_GET['code']);
    
    if (!isset($token_data['access_token'])) {
        throw new Exception("Failed to get access token");
    }
    
    // Get user profile from LINE
    $profile = get_line_user_profile($token_data['access_token']);
    
    if (!isset($profile['userId'])) {
        throw new Exception("Failed to get user profile");
    }
    
    $line_oauth_id = $profile['userId'];
    $display_name = $profile['displayName'] ?? 'LINE User';
    $picture = $profile['pictureUrl'] ?? null;
    
    // Try to get email from id_token
    $email = '';
    if (isset($token_data['id_token'])) {
        $id_token_parts = explode('.', $token_data['id_token']);
        if (count($id_token_parts) === 3) {
            $payload = json_decode(base64_decode(str_replace(['-', '_'], ['+', '/'], $id_token_parts[1])), true);
            $email = $payload['email'] ?? '';
        }
    }
    
    // Generate email if not available
    if (empty($email)) {
        $email = 'line_' . $line_oauth_id . '@gp.parts';
    }
    
    // Check if user exists
    $stmt = $pdo->prepare("SELECT * FROM users WHERE line_oauth_id = :line_id OR email = :email LIMIT 1");
    $stmt->execute([
        ':line_id' => $line_oauth_id,
        ':email' => $email
    ]);
    $user = $stmt->fetch(PDO::FETCH_ASSOC);
    
    if ($user) {
        // User exists - update line_oauth_id if not set
        if (empty($user['line_oauth_id'])) {
            $update = $pdo->prepare("UPDATE users SET 
                line_oauth_id = :line_id,
                oauth_provider = CASE 
                    WHEN oauth_provider = 'google' THEN 'both'
                    ELSE 'line'
                END
                WHERE id = :id");
            $update->execute([
                ':line_id' => $line_oauth_id,
                ':id' => $user['id']
            ]);
        }
        
        // Login
        $_SESSION['user_id'] = $user['id'];
        $_SESSION['user_email'] = $user['email'];
        $_SESSION['user_name'] = $user['name'];
        $_SESSION['user_role'] = $user['role'];
        $_SESSION['user_avatar'] = $user['profile_image'] ?? $picture;
        log_login($pdo, 'user', $user['id'], $user['email'], 'line');
        
    } else {
        // New user - create account
        $stmt = $pdo->prepare("INSERT INTO users (
            name, email, line_oauth_id, oauth_provider, 
            profile_image, role, is_verified, created_at
        ) VALUES (
            :name, :email, :line_id, 'line', 
            :picture, 'buyer', 1, NOW()
        )");
        
        $stmt->execute([
            ':name' => $display_name,
            ':email' => $email,
            ':line_id' => $line_oauth_id,
            ':picture' => $picture
        ]);
        
        $new_user_id = $pdo->lastInsertId();
        
        // Login
        $_SESSION['user_id'] = $new_user_id;
        $_SESSION['user_email'] = $email;
        $_SESSION['user_name'] = $display_name;
        $_SESSION['user_role'] = 'buyer';
        $_SESSION['user_avatar'] = $picture;
        log_login($pdo, 'user', $new_user_id, $email, 'line');
    }
    
    // Redirect
    $redirect = $_SESSION['oauth_redirect'] ?? 'index.php';
    unset($_SESSION['oauth_redirect']);
    unset($_SESSION['oauth_state']);
    
    header("Location: ../$redirect");
    exit();
    
} catch (Exception $e) {
    error_log("LINE OAuth Error: " . $e->getMessage());
    header("Location: ../login.php?error=oauth_error");
    exit();
}
