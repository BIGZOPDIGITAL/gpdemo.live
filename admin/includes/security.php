<?php
/**
 * Security Functions for GP.Parts Admin
 * - CSRF Token Protection
 * - Rate Limiting
 * - Input Validation
 */

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

// ========================================
// CSRF TOKEN PROTECTION
// ========================================

/**
 * Generate CSRF Token
 * สร้าง token ใหม่ถ้ายังไม่มี หรือหมดอายุ
 */
function csrf_generate() {
    if (empty($_SESSION['csrf_token']) || empty($_SESSION['csrf_token_time']) || 
        (time() - $_SESSION['csrf_token_time']) > 3600) { // หมดอายุ 1 ชม.
        $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
        $_SESSION['csrf_token_time'] = time();
    }
    return $_SESSION['csrf_token'];
}

/**
 * Get CSRF Token for form
 */
function csrf_token() {
    return csrf_generate();
}

/**
 * Get CSRF hidden input field
 */
function csrf_field() {
    return '<input type="hidden" name="csrf_token" value="' . csrf_token() . '">';
}

/**
 * Get CSRF meta tag for AJAX
 */
function csrf_meta() {
    return '<meta name="csrf-token" content="' . csrf_token() . '">';
}

/**
 * Verify CSRF Token
 * @param string $token - token จาก request
 * @return bool
 */
function csrf_verify($token = null) {
    if ($token === null) {
        $token = $_POST['csrf_token'] ?? $_SERVER['HTTP_X_CSRF_TOKEN'] ?? '';
    }
    
    if (empty($token) || empty($_SESSION['csrf_token'])) {
        return false;
    }
    
    return hash_equals($_SESSION['csrf_token'], $token);
}

/**
 * Check CSRF and return error if invalid
 * ใช้สำหรับ API - จะ return JSON error ถ้า token ไม่ถูกต้อง
 */
function csrf_check() {
    if ($_SERVER['REQUEST_METHOD'] === 'POST' || 
        $_SERVER['REQUEST_METHOD'] === 'PUT' || 
        $_SERVER['REQUEST_METHOD'] === 'DELETE') {
        
        if (!csrf_verify()) {
            http_response_code(403);
            echo json_encode([
                'success' => false, 
                'message' => 'CSRF token invalid or expired. Please refresh the page.',
                'error_code' => 'CSRF_INVALID'
            ]);
            exit();
        }
    }
}

// ========================================
// RATE LIMITING
// ========================================

/**
 * Rate Limiter Class
 * จำกัดจำนวน requests ต่อ IP/User
 */
class RateLimiter {
    private $pdo;
    private $table = 'rate_limits';
    
    public function __construct($pdo) {
        $this->pdo = $pdo;
        $this->ensureTable();
    }
    
    /**
     * สร้างตาราง rate_limits ถ้ายังไม่มี
     */
    private function ensureTable() {
        try {
            $this->pdo->exec("
                CREATE TABLE IF NOT EXISTS `rate_limits` (
                    `id` int(11) NOT NULL AUTO_INCREMENT,
                    `identifier` varchar(255) NOT NULL,
                    `action` varchar(100) NOT NULL,
                    `attempts` int(11) DEFAULT 1,
                    `first_attempt` datetime NOT NULL,
                    `last_attempt` datetime NOT NULL,
                    PRIMARY KEY (`id`),
                    UNIQUE KEY `identifier_action` (`identifier`, `action`),
                    KEY `last_attempt` (`last_attempt`)
                ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
            ");
        } catch (PDOException $e) {
            error_log('[RateLimiter] Table creation error: ' . $e->getMessage());
        }
    }
    
    /**
     * Check if rate limited
     * @param string $identifier - IP address หรือ user ID
     * @param string $action - ชื่อ action (เช่น 'api_call', 'login')
     * @param int $maxAttempts - จำนวน attempts สูงสุด
     * @param int $decayMinutes - ช่วงเวลา reset (นาที)
     * @return array ['limited' => bool, 'remaining' => int, 'retry_after' => int]
     */
    public function check($identifier, $action = 'default', $maxAttempts = 60, $decayMinutes = 1) {
        try {
            // ลบ records เก่าที่หมดอายุแล้ว
            $this->cleanup($decayMinutes);
            
            // ดึงข้อมูล rate limit ปัจจุบัน
            $stmt = $this->pdo->prepare("
                SELECT attempts, first_attempt, last_attempt 
                FROM {$this->table} 
                WHERE identifier = ? AND action = ? 
                AND last_attempt > DATE_SUB(NOW(), INTERVAL ? MINUTE)
            ");
            $stmt->execute([$identifier, $action, $decayMinutes]);
            $record = $stmt->fetch(PDO::FETCH_ASSOC);
            
            if (!$record) {
                // ยังไม่มี record - สร้างใหม่
                $this->pdo->prepare("
                    INSERT INTO {$this->table} (identifier, action, attempts, first_attempt, last_attempt)
                    VALUES (?, ?, 1, NOW(), NOW())
                    ON DUPLICATE KEY UPDATE attempts = 1, first_attempt = NOW(), last_attempt = NOW()
                ")->execute([$identifier, $action]);
                
                return [
                    'limited' => false,
                    'remaining' => $maxAttempts - 1,
                    'retry_after' => 0
                ];
            }
            
            $attempts = (int)$record['attempts'];
            
            if ($attempts >= $maxAttempts) {
                // Rate limited!
                $firstAttempt = strtotime($record['first_attempt']);
                $retryAfter = ($firstAttempt + ($decayMinutes * 60)) - time();
                
                return [
                    'limited' => true,
                    'remaining' => 0,
                    'retry_after' => max(0, $retryAfter)
                ];
            }
            
            // เพิ่ม attempt count
            $this->pdo->prepare("
                UPDATE {$this->table} 
                SET attempts = attempts + 1, last_attempt = NOW() 
                WHERE identifier = ? AND action = ?
            ")->execute([$identifier, $action]);
            
            return [
                'limited' => false,
                'remaining' => $maxAttempts - $attempts - 1,
                'retry_after' => 0
            ];
            
        } catch (PDOException $e) {
            error_log('[RateLimiter] Check error: ' . $e->getMessage());
            return ['limited' => false, 'remaining' => $maxAttempts, 'retry_after' => 0];
        }
    }
    
    /**
     * ลบ records ที่หมดอายุ
     */
    private function cleanup($decayMinutes = 60) {
        try {
            $this->pdo->prepare("
                DELETE FROM {$this->table} 
                WHERE last_attempt < DATE_SUB(NOW(), INTERVAL ? MINUTE)
            ")->execute([$decayMinutes]);
        } catch (PDOException $e) {
            // Silent fail
        }
    }
    
    /**
     * Reset rate limit สำหรับ identifier
     */
    public function reset($identifier, $action = 'default') {
        try {
            $this->pdo->prepare("
                DELETE FROM {$this->table} 
                WHERE identifier = ? AND action = ?
            ")->execute([$identifier, $action]);
        } catch (PDOException $e) {
            error_log('[RateLimiter] Reset error: ' . $e->getMessage());
        }
    }
}

/**
 * Quick rate limit check function
 * @param PDO $pdo
 * @param string $action - ชื่อ action
 * @param int $maxAttempts - จำนวน requests สูงสุด (default: 200)
 * @param int $decayMinutes - ช่วงเวลา (default: 1 นาที)
 * @return bool - true if NOT limited, false if limited
 */
function rate_limit($pdo, $action = 'api', $maxAttempts = 200, $decayMinutes = 1) {
    // Skip rate limiting for logged-in admins in development
    // Comment this out in production if you want strict limiting
    if (!empty($_SESSION['admin_id'])) {
        return true; // Allow all requests from logged-in admins
    }
    
    $identifier = $_SERVER['REMOTE_ADDR'] ?? 'unknown';
    
    try {
        $limiter = new RateLimiter($pdo);
        $result = $limiter->check($identifier, $action, $maxAttempts, $decayMinutes);
        
        if ($result['limited']) {
            http_response_code(429); // Too Many Requests
            header('Retry-After: ' . $result['retry_after']);
            echo json_encode([
                'success' => false,
                'message' => 'Too many requests. Please try again in ' . $result['retry_after'] . ' seconds.',
                'error_code' => 'RATE_LIMITED',
                'retry_after' => $result['retry_after']
            ]);
            exit();
        }
    } catch (Exception $e) {
        // If rate limiter fails, allow the request (fail open)
        error_log('[RateLimit] Error: ' . $e->getMessage());
    }
    
    return true;
}

/**
 * Stricter rate limit สำหรับ sensitive actions (login, password reset, etc.)
 */
function rate_limit_strict($pdo, $action = 'sensitive') {
    return rate_limit($pdo, $action, 5, 5); // 5 requests per 5 minutes
}

/**
 * Check if rate limited (returns true if limited) - สำหรับหน้า HTML ที่ไม่ต้องการ exit()
 */
function is_rate_limited($pdo, $action = 'login', $maxAttempts = 5, $decayMinutes = 5) {
    $identifier = $_SERVER['REMOTE_ADDR'] ?? 'unknown';
    try {
        $limiter = new RateLimiter($pdo);
        $result = $limiter->check($identifier, $action, $maxAttempts, $decayMinutes);
        return $result['limited'];
    } catch (Exception $e) {
        error_log('[RateLimit] Check error: ' . $e->getMessage());
        return false;
    }
}

// ========================================
// INPUT VALIDATION HELPERS
// ========================================

/**
 * Sanitize string input
 */
function sanitize_string($input) {
    if (is_null($input)) return '';
    return htmlspecialchars(strip_tags(trim($input)), ENT_QUOTES, 'UTF-8');
}

/**
 * Sanitize integer
 */
function sanitize_int($input) {
    return filter_var($input, FILTER_VALIDATE_INT) !== false ? (int)$input : 0;
}

/**
 * Sanitize email
 */
function sanitize_email($input) {
    $email = filter_var(trim($input), FILTER_SANITIZE_EMAIL);
    return filter_var($email, FILTER_VALIDATE_EMAIL) ? $email : '';
}

/**
 * Validate required fields
 * @param array $data - ข้อมูลที่ต้องการตรวจสอบ
 * @param array $required - fields ที่ต้องมี
 * @return array - ['valid' => bool, 'missing' => array]
 */
function validate_required($data, $required) {
    $missing = [];
    foreach ($required as $field) {
        if (!isset($data[$field]) || trim($data[$field]) === '') {
            $missing[] = $field;
        }
    }
    return [
        'valid' => empty($missing),
        'missing' => $missing
    ];
}

// ========================================
// SECURE HEADERS
// ========================================

/**
 * Set secure headers for API responses
 */
function set_secure_headers() {
    header('X-Content-Type-Options: nosniff');
    header('X-Frame-Options: DENY');
    header('X-XSS-Protection: 1; mode=block');
    header('Referrer-Policy: strict-origin-when-cross-origin');
}

/**
 * Set JSON response headers
 */
function set_json_headers() {
    header('Content-Type: application/json; charset=utf-8');
    set_secure_headers();
}

// ========================================
// FILE UPLOAD VALIDATION
// ========================================

/**
 * Validate uploaded image file
 * @param array $file - $_FILES['field'] entry
 * @param int $maxSize - Maximum file size in bytes (default 5MB)
 * @return array - ['valid' => bool, 'error' => string|null, 'ext' => string|null]
 */
function validate_image_upload($file, $maxSize = 5242880) {
    // Allowed MIME types
    $allowed_mimes = [
        'image/jpeg' => 'jpg',
        'image/png' => 'png',
        'image/gif' => 'gif',
        'image/webp' => 'webp'
    ];
    
    // Check if file was uploaded
    if (!isset($file['tmp_name']) || !is_uploaded_file($file['tmp_name'])) {
        return ['valid' => false, 'error' => 'ไม่พบไฟล์ที่อัปโหลด', 'ext' => null];
    }
    
    // Check for upload errors
    if ($file['error'] !== UPLOAD_ERR_OK) {
        $errors = [
            UPLOAD_ERR_INI_SIZE => 'ไฟล์ใหญ่เกินที่กำหนดในเซิร์ฟเวอร์',
            UPLOAD_ERR_FORM_SIZE => 'ไฟล์ใหญ่เกินที่กำหนดในฟอร์ม',
            UPLOAD_ERR_PARTIAL => 'ไฟล์ถูกอัปโหลดไม่สมบูรณ์',
            UPLOAD_ERR_NO_FILE => 'ไม่มีไฟล์ถูกอัปโหลด',
            UPLOAD_ERR_NO_TMP_DIR => 'ไม่พบโฟลเดอร์ชั่วคราว',
            UPLOAD_ERR_CANT_WRITE => 'เขียนไฟล์ไม่สำเร็จ',
            UPLOAD_ERR_EXTENSION => 'ถูกหยุดโดย PHP extension'
        ];
        return ['valid' => false, 'error' => $errors[$file['error']] ?? 'เกิดข้อผิดพลาดในการอัปโหลด', 'ext' => null];
    }
    
    // Check file size
    if ($file['size'] > $maxSize) {
        return ['valid' => false, 'error' => 'ไฟล์ใหญ่เกิน ' . round($maxSize / 1048576) . 'MB', 'ext' => null];
    }
    
    // Check MIME type using finfo (more reliable than $_FILES['type'])
    $finfo = finfo_open(FILEINFO_MIME_TYPE);
    $mime = finfo_file($finfo, $file['tmp_name']);
    finfo_close($finfo);
    
    if (!isset($allowed_mimes[$mime])) {
        return ['valid' => false, 'error' => 'ประเภทไฟล์ไม่รองรับ (รองรับ: JPG, PNG, GIF, WEBP)', 'ext' => null];
    }
    
    // Additional check: verify it's actually an image
    $imageInfo = @getimagesize($file['tmp_name']);
    if ($imageInfo === false) {
        return ['valid' => false, 'error' => 'ไฟล์ไม่ใช่รูปภาพที่ถูกต้อง', 'ext' => null];
    }
    
    return ['valid' => true, 'error' => null, 'ext' => $allowed_mimes[$mime]];
}

/**
 * Validate uploaded document file (PDF, DOC, etc.)
 * @param array $file - $_FILES['field'] entry
 * @param int $maxSize - Maximum file size in bytes (default 10MB)
 * @return array - ['valid' => bool, 'error' => string|null, 'ext' => string|null]
 */
function validate_document_upload($file, $maxSize = 10485760) {
    $allowed_mimes = [
        'application/pdf' => 'pdf',
        'application/msword' => 'doc',
        'application/vnd.openxmlformats-officedocument.wordprocessingml.document' => 'docx',
        'application/vnd.ms-excel' => 'xls',
        'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet' => 'xlsx',
        'text/csv' => 'csv'
    ];
    
    if (!isset($file['tmp_name']) || !is_uploaded_file($file['tmp_name'])) {
        return ['valid' => false, 'error' => 'ไม่พบไฟล์ที่อัปโหลด', 'ext' => null];
    }
    
    if ($file['error'] !== UPLOAD_ERR_OK) {
        return ['valid' => false, 'error' => 'เกิดข้อผิดพลาดในการอัปโหลด', 'ext' => null];
    }
    
    if ($file['size'] > $maxSize) {
        return ['valid' => false, 'error' => 'ไฟล์ใหญ่เกิน ' . round($maxSize / 1048576) . 'MB', 'ext' => null];
    }
    
    $finfo = finfo_open(FILEINFO_MIME_TYPE);
    $mime = finfo_file($finfo, $file['tmp_name']);
    finfo_close($finfo);
    
    if (!isset($allowed_mimes[$mime])) {
        return ['valid' => false, 'error' => 'ประเภทไฟล์ไม่รองรับ', 'ext' => null];
    }
    
    return ['valid' => true, 'error' => null, 'ext' => $allowed_mimes[$mime]];
}

/**
 * Validate multiple uploaded images
 * @param array $files - $_FILES['field'] with multiple files
 * @param int $index - Index of file in array
 * @param int $maxSize - Maximum file size in bytes
 * @return array - ['valid' => bool, 'error' => string|null, 'ext' => string|null]
 */
function validate_image_upload_multi($files, $index, $maxSize = 5242880) {
    $file = [
        'name' => $files['name'][$index] ?? '',
        'type' => $files['type'][$index] ?? '',
        'tmp_name' => $files['tmp_name'][$index] ?? '',
        'error' => $files['error'][$index] ?? UPLOAD_ERR_NO_FILE,
        'size' => $files['size'][$index] ?? 0
    ];
    return validate_image_upload($file, $maxSize);
}

/**
 * Generate safe filename for upload
 * @param string $prefix - Prefix for filename (e.g., 'product', 'banner')
 * @param string $ext - File extension
 * @return string - Safe filename
 */
function generate_safe_filename($prefix, $ext) {
    return $prefix . '_' . uniqid() . '_' . time() . '.' . $ext;
}
