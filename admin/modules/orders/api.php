<?php
// GP.Parts Admin - orders/api.php (Updated: Timeline + Refund)
session_start();
require_once '../../../config/database.php';
require_once '../../includes/functions.php';
require_once '../../includes/security.php';

set_json_headers();

if (!isset($_SESSION['admin_id'])) {
    echo json_encode(['success' => false, 'message' => 'Unauthorized']);
    exit();
}

// Security: Rate Limiting (60 requests/min)
rate_limit($pdo, 'orders_api');

// Security: CSRF Check for write operations
csrf_check();

$admin_id   = $_SESSION['admin_id'];
$admin_name = $_SESSION['admin_name'] ?? 'Admin';
$action     = $_REQUEST['action'] ?? '';

try {

    // ==========================================
    //  SECTION 1: Action จัดการข้อมูล (POST)
    // ==========================================



	if ($action == 'verify_slip') {
		try {
			$order_id = (int)$_POST['order_id'];
			
			// ดึงข้อมูล order
			$stmt = $pdo->prepare("SELECT * FROM orders WHERE id = ?");
			$stmt->execute([$order_id]);
			$order = $stmt->fetch(PDO::FETCH_ASSOC);
			
			if (!$order) {
				echo json_encode(['success' => false, 'message' => 'ไม่พบ Order']);
				exit();
			}
			
			if (empty($order['slip_image'])) {
				echo json_encode(['success' => false, 'message' => 'ไม่มีสลิปที่จะตรวจสอบ']);
				exit();
			}
			
			// โหลด EasySlipAPI Class จากโฟลเดอร์เดียวกัน
			require_once __DIR__ . '/EasySlipAPI.php';
			$easySlip = new EasySlipAPI($pdo);
			
			// ตรวจสอบว่าเปิดใช้งานหรือไม่
			if (!$easySlip->isEnabled()) {
				echo json_encode([
					'success' => false, 
					'message' => 'Easy Slip API ยังไม่เปิดใช้งาน กรุณาไปที่ Settings เพื่อเปิดใช้งาน'
				]);
				exit();
			}
			
			// ดึงการตั้งค่า checkDuplicate
			$stmt = $pdo->prepare("SELECT setting_value FROM settings WHERE setting_key = 'easyslip_check_duplicate'");
			$stmt->execute();
			$checkDup = $stmt->fetch(PDO::FETCH_ASSOC);
			$checkDuplicate = ($checkDup && $checkDup['setting_value'] == '1');
			
			// แปลง path เป็น absolute path
			$slipPath = '../../../' . $order['slip_image'];
			
			// เรียก Easy Slip API
			$result = $easySlip->verifySlip($slipPath, $checkDuplicate);
			
			// บันทึกผลการตรวจสอบ
			$easySlip->saveVerificationResult($order_id, $order['slip_image'], $result, $admin_id);
			
			// อัพเดท orders table
			if ($result['success']) {
				$pdo->prepare("UPDATE orders SET slip_verification_status = 'verified', slip_verified_at = NOW() WHERE id = ?")
					->execute([$order_id]);
				
				// Log Timeline
				$amount = number_format($result['data']['amount'] ?? 0, 2);
				$bank = $result['data']['sender_bank_name'] ?? 'N/A';
				addOrderTimeline(
					$pdo, $order_id,
					'slip_verified',
					$admin_id, $admin_name,
					'✅ ตรวจสอบสลิปด้วย Easy Slip API',
					"ยอด ฿{$amount} | ธนาคาร: {$bank}",
					'verified', 'green'
				);
			} else {
				$pdo->prepare("UPDATE orders SET slip_verification_status = 'failed', slip_verified_at = NOW() WHERE id = ?")
					->execute([$order_id]);
				
				// Log Timeline
				addOrderTimeline(
					$pdo, $order_id,
					'slip_verification_failed',
					$admin_id, $admin_name,
					'⚠️ ตรวจสอบสลิปไม่ผ่าน',
					$result['message'],
					'error', 'red'
				);
			}
			
			// Log Admin Action
			logAdminAction(
				$pdo, $admin_id,
				'verify_slip',
				'order', $order_id,
				$result['success'] ? "ตรวจสอบสลิปผ่าน: " . $result['message'] : "ตรวจสอบสลิปไม่ผ่าน: " . $result['message']
			);
			
			// เตรียม response สำหรับ frontend
			$response = [
				'success' => true,
				'verification' => [
					'status' => $result['status'],
					'verified' => $result['success'],
					'message' => $result['message']
				]
			];
			
			// ถ้าตรวจสอบผ่าน เพิ่มข้อมูลเพิ่มเติม
			if ($result['success'] && isset($result['data'])) {
				$data = $result['data'];
				
				$response['verification']['details'] = [
					'amount' => $data['amount'],
					'amount_formatted' => number_format($data['amount'], 2),
					'transfer_date' => $data['date'] ? date('d/m/Y H:i', strtotime($data['date'])) : null,
					'trans_ref' => $data['trans_ref'],
					'sender' => [
						'bank_name' => $data['sender_bank_name'],
						'account_name' => $data['sender_account_name'],
						'account_number' => $data['sender_account_number']
					],
					'receiver' => [
						'bank_name' => $data['receiver_bank_name'],
						'account_number' => $data['receiver_account_number']
					],
					// ตรวจสอบว่าจำนวนเงินตรงกับ order หรือไม่
					'amount_match' => abs($data['amount'] - $order['total_amount']) < 0.01
				];
			}
			
			echo json_encode($response);
			exit();
			
		} catch (Exception $e) {
			error_log('[Orders/verify_slip] Error: ' . $e->getMessage());
			logAdminAction(
				$pdo, $admin_id ?? 0,
				'verify_slip_error',
				'order', $_POST['order_id'] ?? 0,
				"Error: " . $e->getMessage()
			);
			
			echo json_encode([
				'success' => false,
				'message' => 'เกิดข้อผิดพลาดในการตรวจสอบสลิป'
			]);
			exit();
		}
	}


	if ($action == 'update_shipping_address') {
		$order_id    = (int)$_POST['order_id'];
		$name        = trim($_POST['shipping_name']    ?? '');
		$phone       = trim($_POST['shipping_phone']   ?? '');
		$house_no    = trim($_POST['shipping_house_no']    ?? '');
		$subdistrict = trim($_POST['shipping_subdistrict'] ?? '');
		$district    = trim($_POST['shipping_district']    ?? '');
		$province    = trim($_POST['shipping_province']    ?? '');
		$zipcode     = trim($_POST['shipping_zipcode']     ?? '');

		if (!$order_id || !$name || !$phone || !$house_no) {
			echo json_encode(['success' => false, 'message' => 'กรุณากรอกข้อมูลให้ครบ']);
			exit();
		}

		// ดึงข้อมูลเดิมเพื่อ log
		$old = $pdo->prepare("SELECT shipping_name, shipping_phone, shipping_address, shipping_house_no,
									 shipping_subdistrict, shipping_district, shipping_province, shipping_zipcode
							  FROM orders WHERE id = ?");
		$old->execute([$order_id]);
		$old_data = $old->fetch(PDO::FETCH_ASSOC);

		// สร้าง shipping_address (full text) โดยเช็คว่ามีคำนำหน้าอยู่แล้วหรือไม่
		$subdistrict_formatted = '';
		$district_formatted = '';
		
		if ($subdistrict) {
			if ($province === 'กรุงเทพมหานคร') {
				$subdistrict_formatted = (mb_strpos($subdistrict, 'แขวง') === 0) ? $subdistrict : 'แขวง'.$subdistrict;
			} else {
				$subdistrict_formatted = (mb_strpos($subdistrict, 'ต.') === 0) ? $subdistrict : 'ต.'.$subdistrict;
			}
		}
		
		if ($district) {
			if ($province === 'กรุงเทพมหานคร') {
				$district_formatted = (mb_strpos($district, 'เขต') === 0) ? $district : 'เขต'.$district;
			} else {
				$district_formatted = (mb_strpos($district, 'อ.') === 0) ? $district : 'อ.'.$district;
			}
		}
		
		$parts = array_filter([$house_no, $subdistrict_formatted, $district_formatted, $province, $zipcode]);
		$full_address = implode(' ', $parts);

		// Update
		$stmt = $pdo->prepare("UPDATE orders SET
			shipping_name        = ?,
			shipping_phone       = ?,
			shipping_address     = ?,
			shipping_house_no    = ?,
			shipping_subdistrict = ?,
			shipping_district    = ?,
			shipping_province    = ?,
			shipping_zipcode     = ?
			WHERE id = ?");
		$stmt->execute([
			$name, $phone, $full_address,
			$house_no, $subdistrict, $district, $province, $zipcode,
			$order_id
		]);

		// สร้าง log detail เปรียบเทียบ old vs new
		$old_addr = $old_data['shipping_address'] ?? $old_data['shipping_house_no'] ?? '-';
		$log_detail = sprintf(
			'แก้ที่อยู่จัดส่ง | ชื่อ: %s → %s | โทร: %s → %s | ที่อยู่: [%s] → [%s]',
			$old_data['shipping_name'] ?? '-', $name,
			$old_data['shipping_phone'] ?? '-', $phone,
			$old_addr,
			$full_address
		);

		// บันทึกลง admin_logs
		logAdminAction($pdo, $admin_id, 'update_shipping_address', 'order', $order_id, $log_detail);

		// บันทึกลง order_timeline
		addOrderTimeline(
			$pdo, $order_id,
			'address_updated',
			$admin_id, $admin_name,
			'📍 Admin แก้ไขที่อยู่จัดส่ง',
			sprintf('%s %s | %s %s %s %s', $name, $phone, $house_no, $subdistrict, $district, $province),
			'location_on', 'blue'
		);

		echo json_encode(['success' => true, 'full_address' => htmlspecialchars($full_address)]);
		exit();
	}




    // 1. Manual Payment (Admin แจ้งโอนแทน)
    if ($action == 'manual_payment') {
        $order_id      = (int)$_POST['order_id'];
        $amount        = (float)$_POST['amount'];
        $transfer_time = $_POST['transfer_time'] ?? null;

        $slip_path = null;
        if (isset($_FILES['slip']) && $_FILES['slip']['error'] === 0) {
            $slip_path = uploadFile($_FILES['slip'], 'slips');
        }

        $pdo->prepare("UPDATE orders SET status = 'pending_slip_check', slip_image = ? WHERE id = ?")
            ->execute([$slip_path, $order_id]);

        if ($transfer_time) {
            $note_text = "Admin แจ้งโอนแทน ยอด: " . number_format($amount, 2) . " บาท | เวลาโอน: " . $transfer_time;
            $pdo->prepare("INSERT INTO order_internal_notes (order_id, admin_id, note, created_at) VALUES (?, ?, ?, NOW())")
                ->execute([$order_id, $admin_id, $note_text]);
        }

        addOrderTimeline($pdo, $order_id, 'manual_payment', $admin_id, $admin_name,
            '📋 Admin แจ้งโอนเงินแทนลูกค้า',
            'ยอด ฿' . number_format($amount, 2) . ($transfer_time ? ' | เวลา: ' . $transfer_time : ''),
            'upload_file', 'blue');

        logAdminAction($pdo, $admin_id, 'manual_payment', 'order', $order_id,
            "แจ้งโอนแทน: " . number_format($amount, 2) . " บาท | เวลา: $transfer_time");
        echo json_encode(['success' => true]);
        exit();
    }

    // 2. Reject Payment
    if ($action == 'reject_payment') {
        $order_id = (int)$_POST['order_id'];
        $reason   = trim($_POST['reason']);

        $pdo->prepare("UPDATE orders SET status = 'pending_payment' WHERE id = ?")
            ->execute([$order_id]);

        $msg = "❌ สลิป/การโอนเงิน ถูกปฏิเสธ\nเหตุผล: " . $reason . "\n\nกรุณาตรวจสอบและแจ้งโอนใหม่อีกครั้งครับ";
        $pdo->prepare("INSERT INTO order_messages (order_id, sender_type, sender_id, message, created_at) VALUES (?, 'admin', ?, ?, NOW())")
            ->execute([$order_id, $admin_id, $msg]);

        $ord = fetchOrder($pdo, $order_id);
        if ($ord && function_exists('send_notification')) {
            send_notification($ord['user_id'], "⚠️ แจ้งเตือนการชำระเงิน",
                "Order #{$ord['order_number']}: ยอดเงินถูกปฏิเสธ ($reason) โปรดตรวจสอบ",
                "order-detail.php?id=$order_id");
        }

        addOrderTimeline($pdo, $order_id, 'payment_rejected', $admin_id, $admin_name,
            '❌ ปฏิเสธหลักฐานการชำระเงิน',
            'เหตุผล: ' . $reason,
            'block', 'red');

        logAdminAction($pdo, $admin_id, 'reject_payment', 'order', $order_id, "ปฏิเสธยอดเงิน: $reason");
        echo json_encode(['success' => true]);
        exit();
    }

    // 3. Update Status
    if ($action == 'update_status') {
        $order_id = (int)$_POST['order_id'];
        $status   = $_POST['status'];
        $note     = $_POST['note'] ?? '';

        // ดึง status เดิมก่อนอัปเดต
        $old = $pdo->prepare("SELECT status, order_number, user_id FROM orders WHERE id = ?");
        $old->execute([$order_id]);
        $old_order = $old->fetch();
        $old_status = $old_order['status'] ?? '';

        $pdo->prepare("UPDATE orders SET status = ? WHERE id = ?")
            ->execute([$status, $order_id]);

        // Timeline icon/color ตาม status
        $timeline_map = [
            'pending_payment'    => ['⏳ รอชำระเงิน',      'schedule',       'gray'],
            'pending_slip_check' => ['⚠️ รอตรวจสลิป',      'receipt_long',   'amber'],
            'paid'               => ['✅ ยืนยันชำระเงินแล้ว','check_circle',   'emerald'],
            'shipping'           => ['🚚 จัดส่งสินค้าแล้ว', 'local_shipping', 'blue'],
            'completed'          => ['🎉 ออเดอร์สำเร็จ',   'celebration',    'emerald'],
            'cancelled'          => ['❌ ยกเลิกออเดอร์',    'cancel',         'red'],
            'return_requested'   => ['↩️ ลูกค้าขอคืนสินค้า','assignment_return','orange'],
            'return_approved'    => ['👍 อนุมัติการคืนสินค้า','thumb_up',      'blue'],
            'refunded'           => ['💸 คืนเงินให้ลูกค้าแล้ว','payments',    'purple'],
        ];
        $tl = $timeline_map[$status] ?? ["เปลี่ยนสถานะเป็น $status", 'swap_horiz', 'gray'];
        $desc = $note ? "หมายเหตุ: $note" : ("จากสถานะ: " . ($old_status ?: '-'));

        addOrderTimeline($pdo, $order_id, 'status_changed', $admin_id, $admin_name,
            $tl[0], $desc, $tl[1], $tl[2],
            ['old_status' => $old_status, 'new_status' => $status]);

        // Notification ตาม status
        if (function_exists('send_notification') && $old_order) {
            $notif_map = [
                'paid'      => ["✅ การชำระเงินสำเร็จ", "Order #{$old_order['order_number']}: ตรวจสอบยอดเงินเรียบร้อย กำลังเตรียมจัดส่ง"],
                'shipping'  => ["🚚 สินค้ากำลังจัดส่ง", "Order #{$old_order['order_number']}: สินค้าของคุณกำลังเดินทาง"],
                'completed' => ["🎉 ออเดอร์สำเร็จ!", "Order #{$old_order['order_number']}: สินค้าถึงมือคุณแล้ว ขอบคุณที่ใช้บริการ"],
                'cancelled' => ["❌ ออเดอร์ถูกยกเลิก", "Order #{$old_order['order_number']}: ถูกยกเลิก" . ($note ? " เหตุผล: $note" : '')],
            ];
            if (isset($notif_map[$status])) {
                send_notification($old_order['user_id'], $notif_map[$status][0], $notif_map[$status][1],
                    "order-detail.php?id=$order_id");
            }
        }

        logAdminAction($pdo, $admin_id, 'update_status', 'order', $order_id, "เปลี่ยนสถานะ $old_status → $status ($note)");
        echo json_encode(['success' => true]);
        exit();
    }

    // 3b. Bulk Status Update
    if ($action == 'bulk_status') {
        $status    = $_POST['status']    ?? '';
        $order_ids = $_POST['order_ids'] ?? [];

        $allowed_statuses = ['pending_payment','pending_slip_check','paid','shipping','completed','cancelled'];
        if (!in_array($status, $allowed_statuses)) throw new Exception("Invalid status");
        if (empty($order_ids)) throw new Exception("No orders selected");

        $ids          = array_map('intval', (array)$order_ids);
        $placeholders = implode(',', array_fill(0, count($ids), '?'));
        $params       = array_merge([$status], $ids);

        $pdo->prepare("UPDATE orders SET status = ? WHERE id IN ($placeholders)")
            ->execute($params);

        // Timeline ทุก order
        foreach ($ids as $oid) {
            addOrderTimeline($pdo, $oid, 'status_changed', $admin_id, $admin_name,
                "🔄 Bulk เปลี่ยนสถานะเป็น $status", "ดำเนินการพร้อมกัน " . count($ids) . " ออเดอร์",
                'sync', 'gray');
        }

        logAdminAction($pdo, $admin_id, 'bulk_status', 'order', 0,
            "Bulk เปลี่ยนสถานะเป็น $status | IDs: " . implode(',', $ids));
        echo json_encode(['success' => true, 'updated' => count($ids)]);
        exit();
    }

    // 4. Update Tracking
    if ($action == 'update_tracking') {
        $order_id = (int)$_POST['order_id'];
        $provider = trim($_POST['provider']);
        $tracking = trim($_POST['tracking']);

        $pdo->prepare("UPDATE orders SET shipping_provider = ?, tracking_number = ? WHERE id = ?")
            ->execute([$provider, $tracking, $order_id]);

        $pdo->prepare("UPDATE orders SET status = 'shipping' WHERE id = ? AND status NOT IN ('shipping','completed','cancelled')")
            ->execute([$order_id]);

        $ord = fetchOrder($pdo, $order_id);
        if ($ord && function_exists('send_notification')) {
            send_notification($ord['user_id'], "🚚 สินค้าจัดส่งแล้ว",
                "Order #{$ord['order_number']}: เลขพัสดุ $tracking ($provider)",
                "order-detail.php?id=$order_id");
        }

        addOrderTimeline($pdo, $order_id, 'tracking_updated', $admin_id, $admin_name,
            '🚚 บันทึกเลขพัสดุแล้ว',
            "เลขพัสดุ: $tracking | ขนส่ง: $provider",
            'local_shipping', 'blue',
            ['tracking' => $tracking, 'provider' => $provider]);

        logAdminAction($pdo, $admin_id, 'update_tracking', 'order', $order_id, "Tracking: $tracking ($provider)");
        echo json_encode(['success' => true]);
        exit();
    }

    // 5. Add Shipping Log
    if ($action == 'add_shipping_log') {
        $order_id = (int)$_POST['order_id'];
        $evidence = null;
        if (isset($_FILES['evidence']) && $_FILES['evidence']['error'] === 0) {
            $evidence = uploadFile($_FILES['evidence'], 'shipping');
        }
        $status_title = $_POST['status_title'] ?? '';
        $location     = $_POST['location']     ?? '';

        $pdo->prepare("INSERT INTO order_shipping_logs (order_id, status_title, description, location, evidence_image, created_by, created_at) VALUES (?, ?, ?, ?, ?, ?, NOW())")
            ->execute([
                $order_id, $status_title,
                $_POST['description'] ?? '',
                $location, $evidence, $admin_id
            ]);

        addOrderTimeline($pdo, $order_id, 'shipping_log', $admin_id, $admin_name,
            '📦 อัปเดตสถานะขนส่ง: ' . $status_title,
            $location ? "📍 $location" : null,
            'route', 'blue');

        echo json_encode(['success' => true]);
        exit();
    }

    // 6. Send Message
    if ($action == 'send_message') {
        $order_id = (int)$_POST['order_id'];
        $message  = trim($_POST['message'] ?? '');

        if (empty($message) && empty($_FILES['attachment']['name'])) {
            throw new Exception("Message cannot be empty");
        }

        $attach = null;
        if (isset($_FILES['attachment']) && $_FILES['attachment']['error'] === 0) {
            $attach = uploadFile($_FILES['attachment'], 'messages');
        }

        $pdo->prepare("INSERT INTO order_messages (order_id, sender_type, sender_id, message, attachment, created_at) VALUES (?, 'admin', ?, ?, ?, NOW())")
            ->execute([$order_id, $admin_id, $message, $attach]);

        $ord = fetchOrder($pdo, $order_id);
        if ($ord && function_exists('send_notification')) {
            $preview = mb_substr($message, 0, 50) . (mb_strlen($message) > 50 ? '...' : '');
            send_notification($ord['user_id'], "💬 ข้อความใหม่จาก Admin",
                "Order #{$ord['order_number']}: $preview",
                "order-detail.php?id=$order_id");
        }

        echo json_encode(['success' => true]);
        exit();
    }

    // 7. Add Internal Note
    if ($action == 'add_note') {
        $order_id = (int)$_POST['order_id'];
        $note     = trim($_POST['note'] ?? '');
        if (empty($note)) throw new Exception("Note cannot be empty");

        $pdo->prepare("INSERT INTO order_internal_notes (order_id, admin_id, note, created_at) VALUES (?, ?, ?, NOW())")
            ->execute([$order_id, $admin_id, $note]);

        addOrderTimeline($pdo, $order_id, 'note_added', $admin_id, $admin_name,
            '🔒 เพิ่มบันทึกภายใน',
            mb_substr($note, 0, 100) . (mb_strlen($note) > 100 ? '...' : ''),
            'lock', 'amber');

        logAdminAction($pdo, $admin_id, 'add_note', 'order', $order_id, "เพิ่ม Note: $note");
        echo json_encode(['success' => true]);
        exit();
    }

    // 8. Finance Payout Update
    if ($action == 'update_payout') {
        $item_id  = (int)$_POST['item_id'];
        $order_id = (int)$_POST['order_id'];
        $status   = $_POST['status'];

        $pdo->prepare("UPDATE order_items SET payout_status = ?, payout_date = NOW() WHERE id = ?")
            ->execute([$status, $item_id]);

        // ดึงชื่อร้านค้า
        $item_stmt = $pdo->prepare("SELECT oi.seller_earning, u.shop_name, u.id as seller_id FROM order_items oi LEFT JOIN users u ON oi.seller_id = u.id WHERE oi.id = ?");
        $item_stmt->execute([$item_id]);
        $item_data = $item_stmt->fetch();

        if ($item_data) {
            addOrderTimeline($pdo, $order_id, 'payout_confirmed', $admin_id, $admin_name,
                '💸 โอนเงินให้ร้านค้าแล้ว',
                'ร้านค้า: ' . ($item_data['shop_name'] ?: 'N/A') . ' | ยอด: ฿' . number_format($item_data['seller_earning'], 2),
                'payments', 'emerald',
                ['seller_id' => $item_data['seller_id'], 'amount' => $item_data['seller_earning']]);

            // แจ้ง seller
            if (function_exists('send_notification') && $item_data['seller_id']) {
                $ord = fetchOrder($pdo, $order_id);
                send_notification($item_data['seller_id'],
                    "💸 เงินเข้าแล้ว: ฿" . number_format($item_data['seller_earning'], 2),
                    "Admin ได้โอนเงินค่าสินค้าจาก Order #{$ord['order_number']} ให้คุณแล้ว",
                    "wallet.php");
            }
        }

        logAdminAction($pdo, $admin_id, 'payout_update', 'order', $order_id, "อัปเดตการโอนเงินร้านค้า (Item #$item_id) เป็น: $status");
        echo json_encode(['success' => true]);
        exit();
    }

    // ==========================================
    //  SECTION 2: Refund Actions ★ NEW
    // ==========================================

    // 9. Create Refund Request
    if ($action == 'create_refund') {
        $order_id      = (int)$_POST['order_id'];
        $order_item_id = !empty($_POST['order_item_id']) ? (int)$_POST['order_item_id'] : null;
        $refund_amount = (float)$_POST['refund_amount'];
        $reason        = trim($_POST['reason'] ?? '');

        if ($refund_amount <= 0) throw new Exception('กรุณาระบุยอดเงินที่ถูกต้อง');
        if (empty($reason))     throw new Exception('กรุณาระบุเหตุผลการคืนเงิน');

        // เช็คว่ามี refund pending อยู่แล้วไหม
        $check = $pdo->prepare("SELECT id FROM order_refunds WHERE order_id = ? AND status IN ('pending','approved') LIMIT 1");
        $check->execute([$order_id]);
        if ($check->fetch()) throw new Exception('ออเดอร์นี้มีรายการคืนเงินที่รอดำเนินการอยู่แล้ว');

        $pdo->prepare("INSERT INTO order_refunds (order_id, order_item_id, refund_amount, reason, status, created_at) VALUES (?, ?, ?, ?, 'pending', NOW())")
            ->execute([$order_id, $order_item_id, $refund_amount, $reason]);

        $refund_id = $pdo->lastInsertId();

        // เปลี่ยนสถานะ order เป็น return_requested
        $pdo->prepare("UPDATE orders SET status = 'return_requested' WHERE id = ?")
            ->execute([$order_id]);

        addOrderTimeline($pdo, $order_id, 'refund_created', $admin_id, $admin_name,
            '↩️ สร้างคำขอคืนเงิน',
            'ยอดคืน: ฿' . number_format($refund_amount, 2) . ' | เหตุผล: ' . $reason,
            'assignment_return', 'orange',
            ['refund_id' => $refund_id, 'amount' => $refund_amount]);

        // แจ้ง buyer
        $ord = fetchOrder($pdo, $order_id);
        if ($ord && function_exists('send_notification')) {
            send_notification($ord['user_id'], "↩️ คำขอคืนเงินของคุณอยู่ระหว่างดำเนินการ",
                "Order #{$ord['order_number']}: ยอดคืนเงิน ฿" . number_format($refund_amount, 2),
                "order-detail.php?id=$order_id");
        }

        logAdminAction($pdo, $admin_id, 'create_refund', 'order', $order_id,
            "สร้าง Refund ยอด: " . number_format($refund_amount, 2) . " เหตุผล: $reason");

        echo json_encode(['success' => true, 'refund_id' => $refund_id]);
        exit();
    }

    // 10. Update Refund Status (approved / rejected / completed)
    if ($action == 'update_refund') {
        $refund_id  = (int)$_POST['refund_id'];
        $order_id   = (int)$_POST['order_id'];
        $new_status = $_POST['status'];
        $admin_note = trim($_POST['admin_note'] ?? '');

        $allowed = ['approved', 'rejected', 'completed'];
        if (!in_array($new_status, $allowed)) throw new Exception('Invalid refund status');

        $pdo->prepare("UPDATE order_refunds SET status = ?, admin_note = ?, resolved_by = ?, resolved_at = NOW() WHERE id = ?")
            ->execute([$new_status, $admin_note, $admin_id, $refund_id]);

        // ดึงข้อมูล refund
        $ref_stmt = $pdo->prepare("SELECT * FROM order_refunds WHERE id = ?");
        $ref_stmt->execute([$refund_id]);
        $ref = $ref_stmt->fetch();

        $ord = fetchOrder($pdo, $order_id);

        if ($new_status == 'completed') {
            // เปลี่ยนสถานะ order เป็น refunded
            $pdo->prepare("UPDATE orders SET status = 'refunded' WHERE id = ?")->execute([$order_id]);

            // บันทึก transactions (record ไว้ ไม่ได้โอนจริงผ่านระบบ)
            $pdo->prepare("INSERT INTO transactions (user_id, amount, type, order_id, description, created_at) VALUES (?, ?, 'refund', ?, ?, NOW())")
                ->execute([$ord['user_id'], -$ref['refund_amount'], $order_id,
                    "คืนเงิน Order #{$ord['order_number']} (Manual)"]
                );

            addOrderTimeline($pdo, $order_id, 'refund_completed', $admin_id, $admin_name,
                '💸 คืนเงินให้ลูกค้าแล้ว',
                'ยอดคืน: ฿' . number_format($ref['refund_amount'], 2) . ($admin_note ? ' | Note: ' . $admin_note : ''),
                'payments', 'purple',
                ['refund_id' => $refund_id, 'amount' => $ref['refund_amount']]);

            if ($ord && function_exists('send_notification')) {
                send_notification($ord['user_id'], "💸 คืนเงินสำเร็จ",
                    "Order #{$ord['order_number']}: Admin ได้คืนเงิน ฿" . number_format($ref['refund_amount'], 2) . " ให้คุณแล้ว",
                    "order-detail.php?id=$order_id");
            }

        } elseif ($new_status == 'approved') {
            $pdo->prepare("UPDATE orders SET status = 'return_approved' WHERE id = ?")->execute([$order_id]);

            addOrderTimeline($pdo, $order_id, 'refund_approved', $admin_id, $admin_name,
                '👍 อนุมัติคำขอคืนเงิน',
                ($admin_note ?: 'อยู่ระหว่างดำเนินการโอนเงินคืน'),
                'thumb_up', 'blue');

            if ($ord && function_exists('send_notification')) {
                send_notification($ord['user_id'], "👍 คำขอคืนเงินได้รับการอนุมัติ",
                    "Order #{$ord['order_number']}: อยู่ระหว่างโอนเงินคืน",
                    "order-detail.php?id=$order_id");
            }

        } elseif ($new_status == 'rejected') {
            $pdo->prepare("UPDATE orders SET status = 'completed' WHERE id = ?")->execute([$order_id]);

            addOrderTimeline($pdo, $order_id, 'refund_rejected', $admin_id, $admin_name,
                '❌ ปฏิเสธคำขอคืนเงิน',
                $admin_note ?: 'ไม่เป็นไปตามเงื่อนไขการคืนสินค้า',
                'cancel', 'red');

            if ($ord && function_exists('send_notification')) {
                send_notification($ord['user_id'], "❌ คำขอคืนเงินถูกปฏิเสธ",
                    "Order #{$ord['order_number']}: " . ($admin_note ?: 'ไม่เป็นไปตามเงื่อนไขการคืนสินค้า'),
                    "order-detail.php?id=$order_id");
            }
        }

        logAdminAction($pdo, $admin_id, 'update_refund', 'order', $order_id,
            "Refund #$refund_id → $new_status | Note: $admin_note");
        echo json_encode(['success' => true]);
        exit();
    }

    // 11. Get Timeline ★ NEW
    if ($action == 'get_timeline') {
        $order_id = (int)($_GET['order_id'] ?? 0);

        $stmt = $pdo->prepare("SELECT * FROM order_timeline WHERE order_id = ? ORDER BY created_at DESC");
        $stmt->execute([$order_id]);
        $events = $stmt->fetchAll(PDO::FETCH_ASSOC);

        foreach ($events as &$e) {
            $e['time_fmt']     = date('d/m/Y H:i', strtotime($e['created_at']));
            $e['time_ago']     = timeAgo($e['created_at']);
            $e['meta_decoded'] = $e['meta'] ? json_decode($e['meta'], true) : null;
        }

        echo json_encode(['success' => true, 'data' => $events]);
        exit();
    }

    // 12. Get Refund Info ★ NEW
    if ($action == 'get_refund') {
        $order_id = (int)($_GET['order_id'] ?? 0);

        $stmt = $pdo->prepare("SELECT r.*, a.name as resolved_by_name
                               FROM order_refunds r
                               LEFT JOIN admins a ON r.resolved_by = a.id
                               WHERE r.order_id = ?
                               ORDER BY r.created_at DESC
                               LIMIT 1");
        $stmt->execute([$order_id]);
        $refund = $stmt->fetch(PDO::FETCH_ASSOC);

        if ($refund) {
            $refund['amount_fmt']  = number_format($refund['refund_amount'], 2);
            $refund['created_fmt'] = date('d/m/Y H:i', strtotime($refund['created_at']));
            $refund['resolved_fmt']= $refund['resolved_at'] ? date('d/m/Y H:i', strtotime($refund['resolved_at'])) : null;
        }

        echo json_encode(['success' => true, 'data' => $refund ?: null]);
        exit();
    }

    // 9. Get Messages (AJAX Real-time Chat)
    if ($action == 'get_messages') {
        $order_id = (int)($_GET['order_id'] ?? 0);

        $pdo->prepare("UPDATE order_messages SET is_read = 1 WHERE order_id = ? AND sender_type = 'user'")
            ->execute([$order_id]);

        $stmt = $pdo->prepare("SELECT * FROM order_messages WHERE order_id = ? ORDER BY created_at ASC");
        $stmt->execute([$order_id]);
        $messages = $stmt->fetchAll(PDO::FETCH_ASSOC);

        foreach ($messages as &$msg) {
            $msg['time_fmt']        = date('H:i', strtotime($msg['created_at']));
            $msg['message_display'] = nl2br(htmlspecialchars($msg['message']));
        }

        echo json_encode(['success' => true, 'data' => $messages]);
        exit();
    }

    // ==========================================
    //  SECTION 3: Fetch Orders for Index (GET)
    // ==========================================

    if ($action == 'fetch' || $action == 'export_csv') {
        $page   = max(1, (int)($_GET['page'] ?? 1));
        $limit  = ($action === 'export_csv') ? 99999 : 10;
        $offset = ($page - 1) * $limit;

        $where  = "WHERE 1=1";
        $params = [];

        if (!empty($_GET['search'])) {
            $s = "%" . $_GET['search'] . "%";
            $where .= " AND (o.order_number LIKE ? OR u.name LIKE ? OR u.phone LIKE ?)";
            $params[] = $s; $params[] = $s; $params[] = $s;
        }

        if (!empty($_GET['status'])) {
            $where .= " AND o.status = ?";
            $params[] = $_GET['status'];
        }

        if (!empty($_GET['date_from'])) {
            $where .= " AND DATE(o.created_at) >= ?";
            $params[] = $_GET['date_from'];
        }
        if (!empty($_GET['date_to'])) {
            $where .= " AND DATE(o.created_at) <= ?";
            $params[] = $_GET['date_to'];
        }
        if (!empty($_GET['date']) && empty($_GET['date_from']) && empty($_GET['date_to'])) {
            $where .= " AND DATE(o.created_at) = ?";
            $params[] = $_GET['date'];
        }

        $orderBy = "ORDER BY o.created_at DESC";
        switch ($_GET['sort'] ?? '') {
            case 'oldest':     $orderBy = "ORDER BY o.created_at ASC";    break;
            case 'price_high': $orderBy = "ORDER BY o.total_amount DESC"; break;
        }

        if ($action === 'export_csv') {
            header('Content-Type: text/csv; charset=utf-8');
            header('Content-Disposition: attachment; filename="orders_' . date('Ymd_His') . '.csv"');
            $out = fopen('php://output', 'w');
            fprintf($out, chr(0xEF).chr(0xBB).chr(0xBF));

            fputcsv($out, ['Order No.','วันที่','ชื่อลูกค้า','เบอร์โทร','ยอดรวม','สถานะ','เลข Tracking','ขนส่ง']);

            $sql = "SELECT o.order_number, o.created_at, u.name as customer_name, u.phone as customer_phone,
                           o.total_amount, o.status, o.tracking_number, o.shipping_provider
                    FROM orders o LEFT JOIN users u ON o.user_id = u.id $where $orderBy";
            $stmt = $pdo->prepare($sql);
            $stmt->execute($params);
            while ($row = $stmt->fetch(PDO::FETCH_ASSOC)) {
                fputcsv($out, [
                    $row['order_number'],
                    date('d/m/Y H:i', strtotime($row['created_at'])),
                    $row['customer_name'],
                    $row['customer_phone'],
                    $row['total_amount'],
                    $row['status'],
                    $row['tracking_number'],
                    $row['shipping_provider'],
                ]);
            }
            fclose($out);
            exit();
        }

        $stmt = $pdo->prepare("SELECT COUNT(*) FROM orders o LEFT JOIN users u ON o.user_id = u.id $where");
        $stmt->execute($params);
        $totalOrders = (int)$stmt->fetchColumn();
        $totalPages  = (int)ceil($totalOrders / $limit);

        $sql = "SELECT o.*,
                    u.name  AS customer_name,
                    u.phone AS customer_phone,
                    (SELECT p.name FROM order_items oi LEFT JOIN products p ON oi.product_id = p.id WHERE oi.order_id = o.id LIMIT 1) AS first_product_name,
                    (SELECT p.images FROM order_items oi LEFT JOIN products p ON oi.product_id = p.id WHERE oi.order_id = o.id LIMIT 1) AS first_images,
                    (SELECT SUM(oi2.quantity) FROM order_items oi2 WHERE oi2.order_id = o.id) AS items_count,
                    (SELECT COUNT(*) FROM order_messages om WHERE om.order_id = o.id AND om.sender_type = 'user' AND om.is_read = 0) AS unread_messages,
                    (SELECT tl.title FROM order_timeline tl WHERE tl.order_id = o.id ORDER BY tl.created_at DESC LIMIT 1) AS last_activity_title,
                    (SELECT tl.color FROM order_timeline tl WHERE tl.order_id = o.id ORDER BY tl.created_at DESC LIMIT 1) AS last_activity_color,
                    (SELECT tl.icon FROM order_timeline tl WHERE tl.order_id = o.id ORDER BY tl.created_at DESC LIMIT 1) AS last_activity_icon,
                    (SELECT tl.created_at FROM order_timeline tl WHERE tl.order_id = o.id ORDER BY tl.created_at DESC LIMIT 1) AS last_activity_at
                FROM orders o
                LEFT JOIN users u ON o.user_id = u.id
                $where $orderBy
                LIMIT $limit OFFSET $offset";

        $stmt = $pdo->prepare($sql);
        $stmt->execute($params);
        $orders = $stmt->fetchAll(PDO::FETCH_ASSOC);

        foreach ($orders as &$order) {
            $order['total_amount_fmt'] = number_format($order['total_amount']);
            $order['created_at_fmt']   = date('d/m/Y H:i', strtotime($order['created_at']));
            $order['items_count']      = (int)($order['items_count'] ?? 0);
            $order['unread_messages']  = (int)($order['unread_messages'] ?? 0);

            // Last Activity
            if (!empty($order['last_activity_at'])) {
                $diff = time() - strtotime($order['last_activity_at']);
                if ($diff < 60)          $ago = $diff . ' วิที่แล้ว';
                elseif ($diff < 3600)    $ago = floor($diff/60) . ' นาทีที่แล้ว';
                elseif ($diff < 86400)   $ago = floor($diff/3600) . ' ชม.ที่แล้ว';
                elseif ($diff < 604800)  $ago = floor($diff/86400) . ' วันที่แล้ว';
                else                     $ago = date('d/m/Y', strtotime($order['last_activity_at']));
                $order['last_activity_ago'] = $ago;
                $order['last_activity_time'] = date('d/m/Y H:i', strtotime($order['last_activity_at']));
            } else {
                $order['last_activity_ago']   = null;
                $order['last_activity_title'] = null;
                $order['last_activity_time']  = null;
            }

            $images = json_decode($order['first_images'] ?? '[]', true);
            if (!empty($images)) {
                $img = $images[0];
                $order['first_image'] = (strpos($img, 'http') === 0) ? $img : '../../../' . $img;
            } else {
                $order['first_image'] = '../../../assets/images/no-image.png';
            }
        }

        echo json_encode([
            'success' => true,
            'data'    => $orders,
            'pagination' => [
                'current_page' => $page,
                'total_pages'  => $totalPages,
                'total_items'  => $totalOrders
            ]
        ]);
        exit();
    }

    // INTERNAL NOTES - Get
    if ($action == 'get_internal_notes') {
        $order_id = (int)($_GET['order_id'] ?? 0);
        
        // Auto-create table if not exists
        $pdo->exec("CREATE TABLE IF NOT EXISTS `order_internal_notes` (
            `id` int(11) NOT NULL AUTO_INCREMENT,
            `order_id` int(11) NOT NULL,
            `admin_id` int(11) NOT NULL,
            `note` text NOT NULL,
            `created_at` datetime NOT NULL,
            PRIMARY KEY (`id`),
            KEY `order_id` (`order_id`)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
        
        $stmt = $pdo->prepare("SELECT n.*, a.name as admin_name 
                               FROM order_internal_notes n 
                               LEFT JOIN admins a ON n.admin_id = a.id 
                               WHERE n.order_id = ? 
                               ORDER BY n.created_at DESC");
        $stmt->execute([$order_id]);
        $notes = $stmt->fetchAll(PDO::FETCH_ASSOC);
        foreach ($notes as &$n) {
            $n['created_fmt'] = date('d/m/Y H:i', strtotime($n['created_at']));
        }
        echo json_encode(['success' => true, 'notes' => $notes]);
        exit();
    }

    // INTERNAL NOTES - Add
    if ($action == 'add_internal_note') {
        $order_id = (int)($_POST['order_id'] ?? 0);
        $note = trim($_POST['note'] ?? '');
        if (!$note) {
            echo json_encode(['success' => false, 'message' => 'กรุณากรอกโน้ต']);
            exit();
        }
        $pdo->prepare("INSERT INTO order_internal_notes (order_id, admin_id, note, created_at) VALUES (?, ?, ?, NOW())")
            ->execute([$order_id, $admin_id, $note]);
        echo json_encode(['success' => true]);
        exit();
    }

    // INTERNAL NOTES - Delete
    if ($action == 'delete_internal_note') {
        $note_id = (int)($_POST['note_id'] ?? 0);
        $pdo->prepare("DELETE FROM order_internal_notes WHERE id = ?")->execute([$note_id]);
        echo json_encode(['success' => true]);
        exit();
    }

    // GET STATS - Charts & Top Lists
    if ($action == 'get_stats') {
        // Sales chart - last 7 days
        $chartStmt = $pdo->query("
            SELECT DATE(created_at) as date, SUM(total_amount) as total
            FROM orders 
            WHERE created_at >= DATE_SUB(CURDATE(), INTERVAL 7 DAY)
              AND status NOT IN ('cancelled', 'refunded')
            GROUP BY DATE(created_at)
            ORDER BY date ASC
        ");
        $chartData = $chartStmt->fetchAll(PDO::FETCH_ASSOC);
        
        $labels = [];
        $values = [];
        for ($i = 6; $i >= 0; $i--) {
            $date = date('Y-m-d', strtotime("-$i days"));
            $labels[] = date('d/m', strtotime($date));
            $found = false;
            foreach ($chartData as $row) {
                if ($row['date'] == $date) {
                    $values[] = (float)$row['total'];
                    $found = true;
                    break;
                }
            }
            if (!$found) $values[] = 0;
        }
        
        // Top products
        $topProducts = $pdo->query("
            SELECT p.name, SUM(oi.quantity) as qty
            FROM order_items oi
            JOIN products p ON oi.product_id = p.id
            JOIN orders o ON oi.order_id = o.id
            WHERE o.created_at >= DATE_SUB(CURDATE(), INTERVAL 30 DAY)
              AND o.status NOT IN ('cancelled', 'refunded')
            GROUP BY oi.product_id
            ORDER BY qty DESC
            LIMIT 5
        ")->fetchAll(PDO::FETCH_ASSOC);
        
        // Top customers
        $topCustomers = $pdo->query("
            SELECT u.name, COUNT(o.id) as orders
            FROM orders o
            JOIN users u ON o.user_id = u.id
            WHERE o.created_at >= DATE_SUB(CURDATE(), INTERVAL 30 DAY)
              AND o.status NOT IN ('cancelled', 'refunded')
            GROUP BY o.user_id
            ORDER BY orders DESC
            LIMIT 5
        ")->fetchAll(PDO::FETCH_ASSOC);
        
        echo json_encode([
            'success' => true,
            'chart' => ['labels' => $labels, 'values' => $values],
            'top_products' => $topProducts,
            'top_customers' => $topCustomers
        ]);
        exit();
    }

} catch (Exception $e) {
    error_log('[Orders/api] Error in action ' . ($action ?? 'unknown') . ': ' . $e->getMessage());
    echo json_encode(['success' => false, 'message' => 'เกิดข้อผิดพลาด กรุณาลองใหม่อีกครั้ง']);
}

// ==========================================
//  Helpers
// ==========================================

function addOrderTimeline($pdo, $order_id, $event_type, $actor_id, $actor_name, $title, $description = null, $icon = 'info', $color = 'gray', $meta = null) {
    try {
        $pdo->prepare("INSERT INTO order_timeline (order_id, event_type, actor_type, actor_id, actor_name, title, description, icon, color, meta, created_at) VALUES (?, ?, 'admin', ?, ?, ?, ?, ?, ?, ?, NOW())")
            ->execute([
                $order_id, $event_type, $actor_id, $actor_name,
                $title, $description, $icon, $color,
                $meta ? json_encode($meta) : null
            ]);
    } catch (Exception $e) {
        error_log('[Orders/addOrderTimeline] Error: ' . $e->getMessage());
    }
}

function fetchOrder($pdo, $order_id) {
    $s = $pdo->prepare("SELECT * FROM orders WHERE id = ?");
    $s->execute([$order_id]);
    return $s->fetch();
}

function timeAgo($datetime) {
    $diff = time() - strtotime($datetime);
    if ($diff < 60)     return $diff . ' วินาทีที่แล้ว';
    if ($diff < 3600)   return floor($diff/60) . ' นาทีที่แล้ว';
    if ($diff < 86400)  return floor($diff/3600) . ' ชั่วโมงที่แล้ว';
    if ($diff < 604800) return floor($diff/86400) . ' วันที่แล้ว';
    return date('d/m/Y', strtotime($datetime));
}

function logAdminAction($pdo, $admin_id, $action, $target_type, $target_id, $details) {
    try {
        $pdo->prepare("INSERT INTO admin_logs (admin_id, action, target_type, target_id, details, ip_address, created_at) VALUES (?, ?, ?, ?, ?, ?, NOW())")
            ->execute([$admin_id, $action, $target_type, $target_id, $details, $_SERVER['REMOTE_ADDR'] ?? 'UNKNOWN']);
    } catch (Exception $e) {
        error_log('[Orders/logAdminAction] Error: ' . $e->getMessage());
    }
}

function uploadFile($file, $subfolder) {
    $allowed = ['jpg', 'jpeg', 'png', 'webp', 'pdf'];
    $ext     = strtolower(pathinfo($file['name'], PATHINFO_EXTENSION));
    if (!in_array($ext, $allowed)) {
        throw new Exception("ไฟล์ไม่รองรับ: อนุญาตเฉพาะ JPG, PNG, WEBP และ PDF เท่านั้น");
    }
    $target_dir = "../../../assets/uploads/" . $subfolder . "/";
    if (!is_dir($target_dir)) mkdir($target_dir, 0777, true);
    $new_name = uniqid() . '_' . time() . '.' . $ext;
    if (move_uploaded_file($file['tmp_name'], $target_dir . $new_name)) {
        return "assets/uploads/" . $subfolder . "/" . $new_name;
    }
    throw new Exception("Upload Failed");
}
?>