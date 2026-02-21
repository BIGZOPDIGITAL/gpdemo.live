<?php
// GPFF/admin/modules/bank/api.php
session_start();
require_once '../../../config/database.php';
require_once '../../includes/security.php';

set_json_headers();

if (!isset($_SESSION['admin_id'])) { echo json_encode(['success'=>false]); exit(); }

// Security: Rate Limiting (60 requests/min)
rate_limit($pdo, 'bank_api');

// Security: CSRF Check for write operations
csrf_check();

$action = $_REQUEST['action'] ?? '';

try {
    if ($action == 'save') {
        $id = $_POST['id'] ?? 0;
        $logo = null;
        $qr_code = null;
        $upload_dir = '../../../assets/uploads/settings/';
        
        // Ensure upload directory exists
        if (!is_dir($upload_dir)) {
            mkdir($upload_dir, 0755, true);
        }
        
        // Handle Logo Upload with validation
        if (isset($_FILES['logo']) && $_FILES['logo']['error'] === UPLOAD_ERR_OK) {
            $validation = validate_image_upload($_FILES['logo']);
            if (!$validation['valid']) {
                throw new Exception('Logo: ' . $validation['error']);
            }
            $new_name = generate_safe_filename('bank', $validation['ext']);
            if (move_uploaded_file($_FILES['logo']['tmp_name'], $upload_dir . $new_name)) {
                $logo = 'assets/uploads/settings/' . $new_name;
            }
        }

        // Handle QR Code Upload with validation
        if (isset($_FILES['qr_code']) && $_FILES['qr_code']['error'] === UPLOAD_ERR_OK) {
            $validation = validate_image_upload($_FILES['qr_code']);
            if (!$validation['valid']) {
                throw new Exception('QR Code: ' . $validation['error']);
            }
            $new_name = generate_safe_filename('qr', $validation['ext']);
            if (move_uploaded_file($_FILES['qr_code']['tmp_name'], $upload_dir . $new_name)) {
                $qr_code = 'assets/uploads/settings/' . $new_name;
            }
        }

        if ($id > 0) {
            $sql = "UPDATE shop_bank_accounts SET bank_name=?, account_name=?, account_number=?, branch=?";
            $params = [$_POST['bank_name'], $_POST['account_name'], $_POST['account_number'], $_POST['branch']];
            if ($logo) { $sql .= ", logo=?"; $params[] = $logo; }
            if ($qr_code) { $sql .= ", qr_code=?"; $params[] = $qr_code; }
            $sql .= " WHERE id=?";
            $params[] = $id;
            $pdo->prepare($sql)->execute($params);
            echo json_encode(['success' => true, 'id' => $id]);
        } else {
            $sql = "INSERT INTO shop_bank_accounts (bank_name, account_name, account_number, branch, logo, qr_code) VALUES (?, ?, ?, ?, ?, ?)";
            $pdo->prepare($sql)->execute([$_POST['bank_name'], $_POST['account_name'], $_POST['account_number'], $_POST['branch'], $logo, $qr_code]);
            $newId = $pdo->lastInsertId();
            echo json_encode(['success' => true, 'id' => $newId]);
        }
    }

    if ($action == 'delete') {
        $pdo->prepare("DELETE FROM shop_bank_accounts WHERE id = ?")->execute([$_POST['id']]);
        echo json_encode(['success' => true]);
    }

    if ($action == 'toggle_status') {
        $pdo->prepare("UPDATE shop_bank_accounts SET is_active = NOT is_active WHERE id = ?")->execute([$_POST['id']]);
        echo json_encode(['success' => true]);
    }
} catch (Exception $e) {
    echo json_encode(['success' => false, 'message' => $e->getMessage()]);
}
?>