<?php
/**
 * GP.Parts - Easy Slip API Integration
 * Path: admin/modules/orders/EasySlipAPI.php
 * 
 * คลาสสำหรับเรียกใช้ Easy Slip API เพื่อตรวจสอบความถูกต้องของสลิปโอนเงิน
 * 
 * Documentation: https://developer.easyslip.com/docs
 * 
 * @author GP.Parts Dev Team
 * @version 1.0
 */

class EasySlipAPI {
    
    private $apiUrl = 'https://developer.easyslip.com/api/v1/verify';
    private $apiKey;
    private $pdo;
    
    /**
     * Constructor
     * 
     * @param PDO $pdo Database connection
     * @param string|null $apiKey Easy Slip API Key (ถ้าไม่ส่งมา จะดึงจาก settings)
     */
    public function __construct($pdo, $apiKey = null) {
        $this->pdo = $pdo;
        
        if ($apiKey) {
            $this->apiKey = $apiKey;
        } else {
            // ดึง API Key จาก settings
            $stmt = $pdo->prepare("SELECT setting_value FROM settings WHERE setting_key = 'easyslip_api_key'");
            $stmt->execute();
            $result = $stmt->fetch(PDO::FETCH_ASSOC);
            $this->apiKey = $result['setting_value'] ?? '';
        }
    }
    
    /**
     * ตรวจสอบว่าเปิดใช้งาน Easy Slip หรือไม่
     * 
     * @return bool
     */
    public function isEnabled() {
        $stmt = $this->pdo->prepare("SELECT setting_value FROM settings WHERE setting_key = 'easyslip_enabled'");
        $stmt->execute();
        $result = $stmt->fetch(PDO::FETCH_ASSOC);
        return ($result && $result['setting_value'] == '1');
    }
    
    /**
     * ตรวจสอบความถูกต้องของสลิปโอนเงิน
     * 
     * @param string $imagePath Path ของไฟล์สลิป (absolute path)
     * @param bool $checkDuplicate ตรวจสอบสลิปซ้ำหรือไม่
     * @return array Response array
     * @throws Exception
     */
    public function verifySlip($imagePath, $checkDuplicate = true) {
        
        // ตรวจสอบ API Key
        if (empty($this->apiKey)) {
            throw new Exception('Easy Slip API Key ไม่ถูกต้อง กรุณาตั้งค่าใน Settings');
        }
        
        // ตรวจสอบไฟล์
        if (!file_exists($imagePath)) {
            throw new Exception('ไม่พบไฟล์สลิป: ' . $imagePath);
        }
        
        // สร้าง CURLFile
        $cfile = new CURLFile($imagePath, mime_content_type($imagePath), basename($imagePath));
        
        // เตรียม POST data
        $postData = [
            'file' => $cfile
        ];
        
        // ถ้าต้องการตรวจสอบสลิปซ้ำ
        if ($checkDuplicate) {
            $postData['checkDuplicate'] = true;
        }
        
        // เรียก API
        $ch = curl_init();
        curl_setopt($ch, CURLOPT_URL, $this->apiUrl);
        curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
        curl_setopt($ch, CURLOPT_POST, true);
        curl_setopt($ch, CURLOPT_POSTFIELDS, $postData);
        curl_setopt($ch, CURLOPT_HTTPHEADER, [
            'Authorization: Bearer ' . $this->apiKey
        ]);
        curl_setopt($ch, CURLOPT_TIMEOUT, 30); // Timeout 30 วินาที
        
        $response = curl_exec($ch);
        $httpCode = curl_getinfo($ch, CURLINFO_HTTP_CODE);
        $curlError = curl_error($ch);
        curl_close($ch);
        
        // ตรวจสอบ CURL Error
        if ($curlError) {
            throw new Exception('CURL Error: ' . $curlError);
        }
        
        // แปลง JSON Response
        $data = json_decode($response, true);
        
        if (json_last_error() !== JSON_ERROR_NONE) {
            throw new Exception('JSON Parse Error: ' . json_last_error_msg());
        }
        
        // จัดการ Response ตาม HTTP Code
        return $this->handleResponse($httpCode, $data);
    }
    
    /**
     * จัดการ Response จาก API
     * 
     * @param int $httpCode HTTP Status Code
     * @param array $data Response data
     * @return array Processed response
     */
    private function handleResponse($httpCode, $data) {
        
        $result = [
            'success' => false,
            'status' => 'error',
            'message' => '',
            'data' => null,
            'raw_response' => $data
        ];
        
        // HTTP 200 - Success
        if ($httpCode === 200 && isset($data['data'])) {
            $result['success'] = true;
            $result['status'] = 'verified';
            $result['message'] = 'สลิปถูกต้อง ตรวจสอบผ่าน';
            $result['data'] = [
                'trans_ref' => $data['data']['transRef'] ?? null,
                'amount' => $data['data']['amount']['amount'] ?? 0,
                'date' => $data['data']['date'] ?? null,
                'sender_bank_id' => $data['data']['sender']['bank']['id'] ?? null,
                'sender_bank_name' => $data['data']['sender']['bank']['name'] ?? null,
                'sender_account_name' => $data['data']['sender']['account']['name']['th'] ?? 
                                         $data['data']['sender']['account']['name']['en'] ?? null,
                'sender_account_number' => $data['data']['sender']['account']['bank']['account'] ?? 
                                           $data['data']['sender']['account']['proxy']['account'] ?? null,
                'receiver_bank_id' => $data['data']['receiver']['bank']['id'] ?? null,
                'receiver_bank_name' => $data['data']['receiver']['bank']['name'] ?? null,
                'receiver_account_number' => $data['data']['receiver']['account']['bank']['account'] ?? 
                                             $data['data']['receiver']['account']['proxy']['account'] ?? null
            ];
            return $result;
        }
        
        // HTTP 400 - Bad Request
        if ($httpCode === 400) {
            $message = $data['message'] ?? 'ข้อมูลไม่ถูกต้อง';
            
            switch ($message) {
                case 'invalid_payload':
                    $result['status'] = 'failed';
                    $result['message'] = 'ข้อมูลสลิปไม่ถูกต้อง';
                    break;
                    
                case 'invalid_image':
                    $result['status'] = 'failed';
                    $result['message'] = 'รูปภาพไม่ถูกต้องหรือเสียหาย';
                    break;
                    
                case 'duplicate_slip':
                    $result['status'] = 'duplicate';
                    $result['message'] = 'สลิปนี้เคยถูกใช้ไปแล้ว';
                    // ใน case duplicate ยังคงมีข้อมูลสลิปมาด้วย
                    if (isset($data['data'])) {
                        $result['data'] = [
                            'trans_ref' => $data['data']['transRef'] ?? null,
                            'amount' => $data['data']['amount']['amount'] ?? 0,
                            'date' => $data['data']['date'] ?? null
                        ];
                    }
                    break;
                    
                case 'image_size_too_large':
                    $result['status'] = 'failed';
                    $result['message'] = 'ขนาดไฟล์ใหญ่เกินไป';
                    break;
                    
                default:
                    $result['status'] = 'failed';
                    $result['message'] = $message;
            }
            return $result;
        }
        
        // HTTP 401 - Unauthorized
        if ($httpCode === 401) {
            $result['message'] = 'API Key ไม่ถูกต้อง กรุณาตรวจสอบการตั้งค่า';
            return $result;
        }
        
        // HTTP 403 - Forbidden
        if ($httpCode === 403) {
            $message = $data['message'] ?? 'ไม่มีสิทธิ์เข้าถึง';
            
            switch ($message) {
                case 'quota_exceeded':
                    $result['message'] = 'โควต้าการใช้งาน API หมดแล้ว กรุณาติดต่อ Easy Slip';
                    break;
                case 'application_expired':
                    $result['message'] = 'API Key หมดอายุ กรุณาต่ออายุ';
                    break;
                case 'application_deactivated':
                    $result['message'] = 'บัญชี Easy Slip ถูกปิดการใช้งาน';
                    break;
                default:
                    $result['message'] = $message;
            }
            return $result;
        }
        
        // HTTP 404 - Not Found
        if ($httpCode === 404) {
            $message = $data['message'] ?? 'ไม่พบข้อมูล';
            
            switch ($message) {
                case 'slip_not_found':
                    $result['status'] = 'failed';
                    $result['message'] = 'ไม่พบข้อมูลสลิปนี้ในระบบธนาคาร (อาจเป็นสลิปปลอม)';
                    break;
                case 'qrcode_not_found':
                    $result['status'] = 'failed';
                    $result['message'] = 'QR Code ไม่ถูกต้องหรือหมดอายุ';
                    break;
                default:
                    $result['status'] = 'failed';
                    $result['message'] = $message;
            }
            return $result;
        }
        
        // HTTP 500 - Server Error
        if ($httpCode >= 500) {
            $result['message'] = 'Easy Slip API มีปัญหา กรุณาลองใหม่อีกครั้ง';
            return $result;
        }
        
        // Unknown Error
        $result['message'] = 'เกิดข้อผิดพลาดที่ไม่ทราบสาเหตุ (HTTP ' . $httpCode . ')';
        return $result;
    }
    
    /**
     * บันทึกผลการตรวจสอบลง payment_slips table
     * 
     * @param int $orderId Order ID
     * @param string $slipImage Path ของสลิป
     * @param array $verifyResult ผลจาก verifySlip()
     * @param int|null $adminId Admin ที่กดตรวจสอบ
     * @return int Insert ID
     */
    public function saveVerificationResult($orderId, $slipImage, $verifyResult, $adminId = null) {
        
        $data = $verifyResult['data'] ?? null;
        
        $stmt = $this->pdo->prepare("
            INSERT INTO payment_slips (
                order_id, slip_image, verification_status,
                trans_ref, amount, transfer_date,
                sender_bank_id, sender_bank_name, sender_account_name, sender_account_number,
                receiver_bank_id, receiver_bank_name, receiver_account_number,
                api_response, api_error_message,
                verified_by_admin_id, verified_at
            ) VALUES (
                ?, ?, ?,
                ?, ?, ?,
                ?, ?, ?, ?,
                ?, ?, ?,
                ?, ?,
                ?, NOW()
            )
        ");
        
        $stmt->execute([
            $orderId,
            $slipImage,
            $verifyResult['status'],
            $data['trans_ref'] ?? null,
            $data['amount'] ?? null,
            isset($data['date']) ? date('Y-m-d H:i:s', strtotime($data['date'])) : null,
            $data['sender_bank_id'] ?? null,
            $data['sender_bank_name'] ?? null,
            $data['sender_account_name'] ?? null,
            $data['sender_account_number'] ?? null,
            $data['receiver_bank_id'] ?? null,
            $data['receiver_bank_name'] ?? null,
            $data['receiver_account_number'] ?? null,
            json_encode($verifyResult['raw_response']),
            $verifyResult['success'] ? null : $verifyResult['message'],
            $adminId
        ]);
        
        return $this->pdo->lastInsertId();
    }
    
    /**
     * ดึงข้อมูลการตรวจสอบล่าสุดของ order
     * 
     * @param int $orderId
     * @return array|null
     */
    public function getLatestVerification($orderId) {
        $stmt = $this->pdo->prepare("
            SELECT * FROM payment_slips 
            WHERE order_id = ? 
            ORDER BY verified_at DESC 
            LIMIT 1
        ");
        $stmt->execute([$orderId]);
        return $stmt->fetch(PDO::FETCH_ASSOC);
    }
}