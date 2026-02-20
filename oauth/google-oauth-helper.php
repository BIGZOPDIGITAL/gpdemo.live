<?php
/**
 * GP.Parts - Google OAuth Helper Functions
 * ใช้ Database State แทน Session (แก้ปัญหา State Mismatch)
 */

// ========================================
// DATABASE STATE FUNCTIONS (แทน Session)
// ========================================

/**
 * สร้าง OAuth State และเก็บใน Database
 */
function create_oauth_state($pdo) {
    // สร้าง state แบบ random
    $state = bin2hex(random_bytes(32));
    
    // เก็บข้อมูลเพิ่มเติม
    $user_ip = $_SERVER['REMOTE_ADDR'] ?? '';
    $user_agent = $_SERVER['HTTP_USER_AGENT'] ?? '';
    
    // หมดอายุใน 10 นาที
    $expires_at = date('Y-m-d H:i:s', time() + 600);
    
    try {
        // ลบ state เก่าที่หมดอายุ
        $pdo->exec("DELETE FROM oauth_states WHERE expires_at < NOW()");
        
        // เก็บ state ใหม่
        $stmt = $pdo->prepare("
            INSERT INTO oauth_states (state, user_ip, user_agent, expires_at) 
            VALUES (?, ?, ?, ?)
        ");
        $stmt->execute([$state, $user_ip, $user_agent, $expires_at]);
        
        return $state;
        
    } catch (PDOException $e) {
        error_log("Failed to create OAuth state: " . $e->getMessage());
        return null;
    }
}

/**
 * ตรวจสอบ OAuth State จาก Database
 */
function verify_oauth_state($pdo, $state) {
    try {
        // ลบ state เก่าที่หมดอายุ
        $pdo->exec("DELETE FROM oauth_states WHERE expires_at < NOW()");
        
        // เช็ค state
        $stmt = $pdo->prepare("
            SELECT id FROM oauth_states 
            WHERE state = ? AND expires_at > NOW()
        ");
        $stmt->execute([$state]);
        $result = $stmt->fetch();
        
        if ($result) {
            // ลบ state ที่ใช้แล้ว (one-time use)
            $pdo->prepare("DELETE FROM oauth_states WHERE state = ?")->execute([$state]);
            return true;
        }
        
        return false;
        
    } catch (PDOException $e) {
        error_log("Failed to verify OAuth state: " . $e->getMessage());
        return false;
    }
}

// ========================================
// GOOGLE OAUTH FUNCTIONS
// ========================================

/**
 * สร้าง Google Login URL
 */
function get_google_login_url($pdo, $client_id, $redirect_uri) {
    $state = create_oauth_state($pdo);
    
    if (!$state) {
        return null;
    }
    
    $params = http_build_query([
        'client_id' => $client_id,
        'redirect_uri' => $redirect_uri,
        'response_type' => 'code',
        'scope' => 'email profile',
        'access_type' => 'online',
        'state' => $state
    ]);
    
    return 'https://accounts.google.com/o/oauth2/v2/auth?' . $params;
}

/**
 * แลก Authorization Code เป็น Access Token
 */
function exchange_google_code($code, $client_id, $client_secret, $redirect_uri) {
    $url = 'https://oauth2.googleapis.com/token';
    
    $post_data = [
        'code' => $code,
        'client_id' => $client_id,
        'client_secret' => $client_secret,
        'redirect_uri' => $redirect_uri,
        'grant_type' => 'authorization_code'
    ];
    
    $ch = curl_init($url);
    curl_setopt($ch, CURLOPT_POST, true);
    curl_setopt($ch, CURLOPT_POSTFIELDS, http_build_query($post_data));
    curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
    curl_setopt($ch, CURLOPT_SSL_VERIFYPEER, false);
    
    $response = curl_exec($ch);
    $http_code = curl_getinfo($ch, CURLINFO_HTTP_CODE);
    curl_close($ch);
    
    if ($http_code !== 200) {
        error_log("Google token exchange failed: HTTP $http_code - $response");
        return null;
    }
    
    $data = json_decode($response, true);
    
    if (!isset($data['access_token'])) {
        error_log("No access token in response: " . $response);
        return null;
    }
    
    return $data['access_token'];
}

/**
 * ดึงข้อมูล User จาก Google
 */
function get_google_user_info($access_token) {
    $url = 'https://www.googleapis.com/oauth2/v2/userinfo';
    
    $ch = curl_init($url);
    curl_setopt($ch, CURLOPT_HTTPHEADER, ['Authorization: Bearer ' . $access_token]);
    curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
    curl_setopt($ch, CURLOPT_SSL_VERIFYPEER, false);
    
    $response = curl_exec($ch);
    curl_close($ch);
    
    $user = json_decode($response, true);
    
    if (!isset($user['id']) || !isset($user['email'])) {
        error_log("Invalid Google user info: " . $response);
        return null;
    }
    
    return $user;
}

/**
 * สร้างหรืออัพเดท User ใน Database
 */
function create_or_update_google_user($pdo, $google_user) {
    $google_id = $google_user['id'];
    $email = $google_user['email'];
    $name = $google_user['name'] ?? 'User';
    $picture = $google_user['picture'] ?? null;
    
    // เช็คว่ามี user อยู่หรือยัง
    $stmt = $pdo->prepare("
        SELECT * FROM users 
        WHERE google_id = ? OR email = ? 
        LIMIT 1
    ");
    $stmt->execute([$google_id, $email]);
    $user = $stmt->fetch(PDO::FETCH_ASSOC);
    
    if ($user) {
        // User มีอยู่แล้ว - อัพเดท
        if (empty($user['google_id'])) {
            // ผูก Google ID
            $stmt = $pdo->prepare("
                UPDATE users SET 
                    google_id = ?,
                    oauth_provider = CASE 
                        WHEN line_oauth_id IS NOT NULL THEN 'both'
                        ELSE 'google'
                    END,
                    updated_at = NOW()
                WHERE id = ?
            ");
            $stmt->execute([$google_id, $user['id']]);
        }
        
        return $user;
        
    } else {
        // User ใหม่ - สร้าง
        $stmt = $pdo->prepare("
            INSERT INTO users (
                name, email, google_id, oauth_provider,
                profile_image, role, is_verified, created_at
            ) VALUES (?, ?, ?, 'google', ?, 'buyer', 1, NOW())
        ");
        
        $stmt->execute([$name, $email, $google_id, $picture]);
        
        $user_id = $pdo->lastInsertId();
        
        // ดึงข้อมูล user ที่สร้างใหม่
        $stmt = $pdo->prepare("SELECT * FROM users WHERE id = ?");
        $stmt->execute([$user_id]);
        
        return $stmt->fetch(PDO::FETCH_ASSOC);
    }
}

/**
 * Login User (Set Session)
 */
function login_user($user) {
    // Start session ถ้ายังไม่ start
    if (session_status() === PHP_SESSION_NONE) {
        ini_set('session.gc_maxlifetime', 86400);
        ini_set('session.cookie_lifetime', 86400);
        
        session_set_cookie_params([
            'lifetime' => 86400,
            'path' => '/',
            'secure' => true,
            'httponly' => true,
            'samesite' => 'None'
        ]);
        
        session_start();
    }
    
    // Set session
    $_SESSION['user_logged_in'] = true;
    $_SESSION['user_id'] = $user['id'];
    $_SESSION['user_email'] = $user['email'];
    $_SESSION['user_name'] = $user['name'];
    $_SESSION['user_role'] = $user['role'];
    $_SESSION['user_avatar'] = $user['profile_image'] ?? null;
    $_SESSION['oauth_login'] = true;
    $_SESSION['login_method'] = 'google';
    
    // Regenerate session ID
    session_regenerate_id(true);
    
    // บันทึก session
    session_write_close();
}
