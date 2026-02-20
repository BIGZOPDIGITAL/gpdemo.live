<?php
// GPFF/admin/modules/bank/api.php
session_start();
require_once '../../../config/database.php';
header('Content-Type: application/json');

if (!isset($_SESSION['admin_id'])) { echo json_encode(['success'=>false]); exit(); }

$action = $_REQUEST['action'] ?? '';

try {
    if ($action == 'save') {
        $id = $_POST['id'] ?? 0;
        $logo = null;
        $qr_code = null;
        
        // Handle Logo Upload
        if (isset($_FILES['logo']) && $_FILES['logo']['error'] === 0) {
            $ext = pathinfo($_FILES['logo']['name'], PATHINFO_EXTENSION);
            $new_name = 'bank_' . time() . '.' . $ext;
            $target = '../../../assets/uploads/settings/' . $new_name;
            if (!is_dir('../../../assets/uploads/settings/')) mkdir('../../../assets/uploads/settings/', 0777, true);
            if (move_uploaded_file($_FILES['logo']['tmp_name'], $target)) {
                $logo = 'assets/uploads/settings/' . $new_name;
            }
        }

        // Handle QR Code Upload
        if (isset($_FILES['qr_code']) && $_FILES['qr_code']['error'] === 0) {
            $ext = pathinfo($_FILES['qr_code']['name'], PATHINFO_EXTENSION);
            $new_name = 'qr_' . time() . '.' . $ext;
            $target = '../../../assets/uploads/settings/' . $new_name;
            if (!is_dir('../../../assets/uploads/settings/')) mkdir('../../../assets/uploads/settings/', 0777, true);
            if (move_uploaded_file($_FILES['qr_code']['tmp_name'], $target)) {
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
        } else {
            $sql = "INSERT INTO shop_bank_accounts (bank_name, account_name, account_number, branch, logo, qr_code) VALUES (?, ?, ?, ?, ?, ?)";
            $pdo->prepare($sql)->execute([$_POST['bank_name'], $_POST['account_name'], $_POST['account_number'], $_POST['branch'], $logo, $qr_code]);
        }
        echo json_encode(['success' => true]);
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