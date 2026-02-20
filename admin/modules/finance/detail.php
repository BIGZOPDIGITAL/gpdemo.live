<?php
// GP.Parts Admin - finance/detail.php
session_start();
require_once '../../../config/database.php';
require_once '../../includes/header.php';

if (!isset($_SESSION['admin_id'])) { header("Location: ../../login.php"); exit(); }

$order_id = $_GET['order_id'] ?? 0;
$seller_id = $_GET['seller_id'] ?? 0;

if (!$order_id || !$seller_id) { echo "<script>window.location='index.php';</script>"; exit(); }

// 1. Fetch Summary (Seller + Order Info)
$sql_summary = "SELECT 
                    u.id as seller_id, u.shop_name, u.name as seller_name, 
                    u.bank_name, u.bank_account_number, u.bank_account_name, u.profile_image,
                    o.order_number, o.created_at as order_date,
                    SUM(oi.seller_earning) as payout_amount,
                    MIN(oi.payout_status) as current_status
                FROM order_items oi 
                JOIN users u ON oi.seller_id = u.id 
                JOIN orders o ON oi.order_id = o.id
                WHERE oi.order_id = ? AND oi.seller_id = ? AND o.status = 'completed'";

$stmt = $pdo->prepare($sql_summary);
$stmt->execute([$order_id, $seller_id]);
$info = $stmt->fetch(PDO::FETCH_ASSOC);

if (!$info || !$info['seller_id']) { echo "<div class='p-10 text-center'>ไม่พบข้อมูล หรือออเดอร์ยังไม่จบงาน</div>"; require_once '../../includes/footer.php'; exit(); }

// 2. Fetch Items
$sql_items = "SELECT 
                oi.*, p.name as product_name, p.images
              FROM order_items oi
              LEFT JOIN products p ON oi.product_id = p.id
              WHERE oi.order_id = ? AND oi.seller_id = ?";
$stmt_items = $pdo->prepare($sql_items);
$stmt_items->execute([$order_id, $seller_id]);
$items = $stmt_items->fetchAll(PDO::FETCH_ASSOC);

// 3. Fetch Payout Log (ใครเป็นคนอนุมัติ)
$payout_log = null;
if ($info['current_status'] == 'paid') {
    // ดึง Log ล่าสุดที่ action = 'payout_order' ของ Order นี้
    $sql_log = "SELECT al.*, a.name as admin_name 
                FROM admin_logs al 
                LEFT JOIN admins a ON al.admin_id = a.id 
                WHERE al.action = 'payout_order' AND al.target_id = ? 
                ORDER BY al.created_at DESC LIMIT 1";
    $stmt_log = $pdo->prepare($sql_log);
    $stmt_log->execute([$order_id]);
    $payout_log = $stmt_log->fetch(PDO::FETCH_ASSOC);
}

// --- Image Helper Function ---
function getThumb($jsonImages) {
    $default = '../../../assets/images/no-image.png';
    if (empty($jsonImages)) return $default;
    $imgs = json_decode($jsonImages, true);
    if (!is_array($imgs) || empty($imgs)) return $default;
    
    $path = $imgs[0];
    if (strpos($path, 'http') === 0) return $path;
    return '../../../' . $path;
}
?>

<div class="p-6 md:p-8 bg-[#f8fafc] min-h-screen font-sans">
    
    <div class="flex flex-col md:flex-row justify-between items-start md:items-center gap-4 mb-8">
        <div class="flex items-center gap-4">
            <a href="index.php" class="w-10 h-10 rounded-full bg-white text-gray-500 hover:text-gray-800 shadow-xs flex items-center justify-center transition-all">
                <span class="material-symbols-outlined text-lg">arrow_back</span>
            </a>
            <div>
                <h1 class="text-2xl font-black text-gray-800 tracking-tight flex items-center gap-2">
                    รายละเอียดการโอน <span class="text-gray-400 text-lg font-medium">#<?php echo $info['order_number']; ?></span>
                </h1>
                <p class="text-sm text-gray-500">ร้านค้า: <?php echo htmlspecialchars($info['shop_name']); ?></p>
            </div>
        </div>
        
        <?php if($info['current_status'] == 'paid'): ?>
            <div class="bg-emerald-50 text-emerald-700 px-4 py-2 rounded-full border border-transparent flex items-center gap-2">
                 <span class="material-symbols-outlined text-lg">check_circle</span>
                 <span class="text-sm font-bold">โอนเงินเรียบร้อยแล้ว</span>
            </div>
        <?php else: ?>
            <div class="bg-amber-50 text-amber-700 px-4 py-2 rounded-full border border-transparent flex items-center gap-2">
                 <span class="w-2 h-2 rounded-full bg-amber-500 animate-pulse"></span>
                 <span class="text-sm font-bold">สถานะ: รอโอน (Pending)</span>
            </div>
        <?php endif; ?>
    </div>

    <div class="grid grid-cols-1 lg:grid-cols-3 gap-8">
        
        <div class="lg:col-span-2 space-y-6">
            <div class="bg-white rounded-[24px] shadow-xs border border-gray-100/50 overflow-hidden">
                <div class="p-6 border-b border-gray-50 bg-gray-50/30">
                    <h3 class="font-bold text-gray-800 text-base">รายการสินค้าที่ต้องชำระ</h3>
                </div>
                <div class="overflow-x-auto">
                    <table class="w-full text-left">
                        <thead class="bg-gray-50/50 text-xs text-gray-400 uppercase">
                            <tr>
                                <th class="p-4 pl-6">สินค้า</th>
                                <th class="p-4 text-center">ราคาขาย</th>
                                <th class="p-4 text-center">GP Fee</th>
                                <th class="p-4 text-right pr-6">ยอดสุทธิ</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-gray-50 text-sm">
                            <?php foreach($items as $item): ?>
                            <tr>
                                <td class="p-4 pl-6">
                                    <div class="flex items-center gap-3">
                                        <img src="<?php echo getThumb($item['images']); ?>" 
                                             onerror="this.onerror=null; this.src='../../../assets/images/no-image.png';"
                                             class="w-10 h-10 rounded-lg object-cover bg-gray-100 border border-gray-200">
                                        <div>
                                            <p class="font-bold text-gray-800 line-clamp-1"><?php echo htmlspecialchars($item['product_name']); ?></p>
                                            <p class="text-xs text-gray-400">x<?php echo $item['quantity']; ?></p>
                                        </div>
                                    </div>
                                </td>
                                <td class="p-4 text-center text-gray-500">฿<?php echo number_format($item['price'] * $item['quantity']); ?></td>
                                <td class="p-4 text-center text-red-400">-฿<?php echo number_format($item['commission_fee']); ?></td>
                                <td class="p-4 text-right pr-6 font-bold text-emerald-600">฿<?php echo number_format($item['seller_earning']); ?></td>
                            </tr>
                            <?php endforeach; ?>
                        </tbody>
                        <tfoot class="bg-gray-50/50 border-t border-gray-100">
                            <tr>
                                <td colspan="3" class="p-4 text-right font-bold text-gray-500">รวมยอดโอนสุทธิ</td>
                                <td class="p-4 pr-6 text-right font-black text-xl text-[#e60000]">฿<?php echo number_format($info['payout_amount'], 2); ?></td>
                            </tr>
                        </tfoot>
                    </table>
                </div>
            </div>
            
            <a href="../orders/detail.php?id=<?php echo $order_id; ?>" target="_blank" class="inline-flex items-center gap-2 text-sm text-gray-500 hover:text-gray-800 transition-colors pl-2">
                <span class="material-symbols-outlined text-lg">open_in_new</span> ดูรายละเอียดออเดอร์ฉบับเต็ม
            </a>
        </div>

        <div class="space-y-6">
            
            <div class="bg-white rounded-[24px] shadow-xs border border-white p-6 relative">
                <h4 class="text-xs font-bold text-gray-400 uppercase tracking-wider mb-4">บัญชีปลายทาง</h4>
                <div class="flex items-center gap-3 mb-4">
                    <?php 
                        $profileImg = (!empty($info['profile_image'])) 
                            ? (strpos($info['profile_image'], 'http') === 0 ? $info['profile_image'] : '../../../'.$info['profile_image']) 
                            : '../../../assets/images/no-image.png'; 
                    ?>
                    <img src="<?php echo $profileImg; ?>" 
                         onerror="this.onerror=null; this.src='../../../assets/images/no-image.png';"
                         class="w-10 h-10 rounded-full border border-gray-200 object-cover">
                    <div>
                        <p class="font-bold text-sm text-gray-800"><?php echo htmlspecialchars($info['shop_name']); ?></p>
                        <p class="text-xs text-gray-500"><?php echo htmlspecialchars($info['seller_name']); ?></p>
                    </div>
                </div>
                <div class="bg-gray-50 rounded-xl p-3 space-y-2 border border-gray-100 text-sm">
                    <div class="flex justify-between">
                        <span class="text-gray-500">ธนาคาร</span>
                        <span class="font-bold text-gray-800"><?php echo htmlspecialchars($info['bank_name'] ?: '-'); ?></span>
                    </div>
                    <div class="flex justify-between">
                        <span class="text-gray-500">เลขบัญชี</span>
                        <span class="font-mono font-bold text-gray-800 tracking-wide"><?php echo htmlspecialchars($info['bank_account_number'] ?: '-'); ?></span>
                    </div>
                     <div class="flex justify-between">
                        <span class="text-gray-500">ชื่อบัญชี</span>
                        <span class="font-bold text-gray-800"><?php echo htmlspecialchars($info['bank_account_name'] ?: '-'); ?></span>
                    </div>
                </div>
            </div>

            <?php if($info['current_status'] == 'pending'): ?>
            <div class="bg-white rounded-[24px] shadow-xs shadow-red-500/5 border border-red-100 p-6">
                <h3 class="font-bold text-gray-800 mb-4 flex items-center gap-2">
                    <span class="material-symbols-outlined text-[#e60000]">payments</span> ยืนยันการโอน
                </h3>
                <form onsubmit="submitPayout(event)">
                    <input type="hidden" name="order_id" value="<?php echo $order_id; ?>">
                    <input type="hidden" name="seller_id" value="<?php echo $seller_id; ?>">
                    <input type="hidden" name="amount" value="<?php echo $info['payout_amount']; ?>">
                    
                    <div class="mb-4">
                        <label class="block text-[10px] font-bold text-gray-400 uppercase mb-1">ยอดโอน (บาท)</label>
                        <div class="text-2xl font-black text-[#e60000]">฿<?php echo number_format($info['payout_amount'], 2); ?></div>
                    </div>

                    <div class="mb-4">
                        <label class="block text-[10px] font-bold text-gray-400 uppercase mb-2">Note / หลักฐาน</label>
                        <textarea name="note" rows="2" placeholder="ระบุเวลาโอน หรือเลข Transaction..." class="w-full bg-gray-50 border-gray-200 rounded-xl px-3 py-2 text-sm focus:ring-2 focus:ring-[#e60000] resize-none"></textarea>
                    </div>

                    <button type="submit" class="w-full bg-[#e60000] hover:bg-[#cc0000] text-white py-3 rounded-full font-bold shadow-md transition-all text-sm flex justify-center items-center gap-2">
                        <span class="material-symbols-outlined text-lg">check_circle</span> ยืนยันว่าโอนแล้ว
                    </button>
                </form>
            </div>
            <?php elseif($payout_log): ?>
            <div class="bg-white rounded-[24px] shadow-xs border border-white p-6">
                <h3 class="font-bold text-emerald-700 mb-4 flex items-center gap-2">
                    <span class="material-symbols-outlined">history</span> ประวัติการทำรายการ
                </h3>
                <div class="space-y-4 text-sm">
                    <div class="flex items-start gap-3">
                        <div class="w-8 h-8 rounded-full bg-emerald-100 flex items-center justify-center text-emerald-600 shrink-0">
                            <span class="material-symbols-outlined text-lg">admin_panel_settings</span>
                        </div>
                        <div>
                            <p class="text-gray-500 text-xs">อนุมัติโดย (Approved By)</p>
                            <p class="font-bold text-gray-800"><?php echo htmlspecialchars($payout_log['admin_name'] ?? 'Unknown Admin'); ?></p>
                        </div>
                    </div>
                    <div class="flex items-start gap-3">
                         <div class="w-8 h-8 rounded-full bg-emerald-100 flex items-center justify-center text-emerald-600 shrink-0">
                            <span class="material-symbols-outlined text-lg">event</span>
                        </div>
                        <div>
                            <p class="text-gray-500 text-xs">เวลาที่โอน (Payout Date)</p>
                            <p class="font-bold text-gray-800"><?php echo date('d/m/Y H:i', strtotime($payout_log['created_at'])); ?></p>
                        </div>
                    </div>
                     <div class="flex items-start gap-3">
                         <div class="w-8 h-8 rounded-full bg-emerald-100 flex items-center justify-center text-emerald-600 shrink-0">
                            <span class="material-symbols-outlined text-lg">description</span>
                        </div>
                        <div>
                            <p class="text-gray-500 text-xs">บันทึกช่วยจำ (Note)</p>
                            <p class="font-medium text-gray-800 bg-gray-50 p-2 rounded-lg mt-1 border border-gray-100">
                                <?php 
                                    // ดึง Note ออกมาจาก text log (แบบง่าย) หรือแสดง details ทั้งหมด
                                    // ปกติ log เขียนว่า: "โอนเงิน... (Note: xxx)"
                                    if(preg_match('/\(Note: (.*)\)/', $payout_log['details'], $matches)) {
                                        echo htmlspecialchars($matches[1]);
                                    } else {
                                        echo htmlspecialchars($payout_log['details']);
                                    }
                                ?>
                            </p>
                        </div>
                    </div>
                </div>
            </div>
            <?php endif; ?>

        </div>
    </div>
</div>

<script src="https://cdn.jsdelivr.net/npm/sweetalert2@11"></script>
<script>
	function submitPayout(e) {
		e.preventDefault();
		Swal.fire({
			title: 'ยืนยันการโอน?',
			text: "คุณได้โอนเงินสำหรับออเดอร์นี้แล้วใช่หรือไม่?",
			icon: 'warning',
			showCancelButton: true,
			confirmButtonColor: '#e60000',
			confirmButtonText: 'ยืนยัน',
			cancelButtonText: 'ยกเลิก'
		}).then((result) => {
			if (result.isConfirmed) {
				const formData = new FormData(e.target);
				formData.append('action', 'confirm_payout');
				Swal.fire({ title: 'กำลังบันทึก...', allowOutsideClick: false, didOpen: () => Swal.showLoading() });

				fetch('api.php', { method: 'POST', body: formData })
				.then(res => res.json())
				.then(data => {
					if (data.success) {
						Swal.fire({ icon: 'success', title: 'สำเร็จ!', text: data.message, timer: 1500, showConfirmButton: false })
						.then(() => window.location.reload());
					} else {
						Swal.fire('Error', data.message, 'error');
					}
				})
				.catch(err => Swal.fire('Error', 'Server Error', 'error'));
			}
		});
	}
</script>

<?php require_once '../../includes/footer.php'; ?>