<?php
// PATH: admin/modules/orders/detail.php (Updated: Timeline + Refund)
session_start();
require_once '../../../config/database.php';
require_once '../../includes/header.php';

if (!isset($_SESSION['admin_id'])) { header("Location: ../../login.php"); exit(); }

$order_id = (int)($_GET['id'] ?? 0);

// 1. Fetch Order
$stmt = $pdo->prepare("SELECT o.*, u.name as customer_name, u.email as customer_email, u.phone as customer_phone, u.address as customer_address FROM orders o LEFT JOIN users u ON o.user_id = u.id WHERE o.id = ?");
// NOTE: shipping_house_no, shipping_subdistrict, shipping_district, shipping_province, shipping_zipcode
// จะถูกดึงอัตโนมัติผ่าน o.* หลังจาก run migrate_address.sql แล้ว
$stmt->execute([$order_id]);
$order = $stmt->fetch();
if (!$order) {
    echo '<div class="p-10 text-center text-red-500 font-bold">ไม่พบข้อมูล</div>';
    require_once '../../includes/footer.php'; exit();
}

// 2. Fetch Items
$stmt_items = $pdo->prepare("SELECT oi.*, p.name as product_name, p.images, u.shop_name, u.name as seller_name FROM order_items oi LEFT JOIN products p ON oi.product_id = p.id LEFT JOIN users u ON oi.seller_id = u.id WHERE oi.order_id = ?");
$stmt_items->execute([$order_id]);
$items = $stmt_items->fetchAll();

// 3. Fetch Shipping Logs
$stmt_ship = $pdo->prepare("SELECT * FROM order_shipping_logs WHERE order_id = ? ORDER BY created_at DESC");
$stmt_ship->execute([$order_id]);
$shipping_logs = $stmt_ship->fetchAll();

// 4. Fetch Notes
$stmt_notes = $pdo->prepare("SELECT n.*, a.name as admin_name FROM order_internal_notes n LEFT JOIN admins a ON n.admin_id = a.id WHERE n.order_id = ? ORDER BY n.created_at DESC");
$stmt_notes->execute([$order_id]);
$notes = $stmt_notes->fetchAll();

// 5. Fetch Refund (latest)
$stmt_refund = $pdo->prepare("SELECT r.*, a.name as resolved_by_name FROM order_refunds r LEFT JOIN admins a ON r.resolved_by = a.id WHERE r.order_id = ? ORDER BY r.created_at DESC LIMIT 1");
$stmt_refund->execute([$order_id]);
$refund = $stmt_refund->fetch();

// Timeline Steps
$steps = ['pending_payment', 'pending_slip_check', 'paid', 'shipping', 'completed'];
$current_step_index = array_search($order['status'], $steps);
if ($current_step_index === false && in_array($order['status'], ['warehouse_received', 'qc_passed'])) $current_step_index = 2;
if ($order['status'] == 'cancelled') $current_step_index = -1;

$providers = ['Kerry Express','Flash Express','J&T Express','Thailand Post (EMS)','Thailand Post (ลงทะเบียน)','NinjaVan','DHL','SCG Express','Lalamove','อื่นๆ'];

$slip_url = '';
if (!empty($order['slip_image'])) {
    $slip_url = (strpos($order['slip_image'], 'http') === 0) ? $order['slip_image'] : '../../../' . $order['slip_image'];
}

// Status ที่อนุญาตให้ขอ refund
$can_refund = in_array($order['status'], ['completed','return_requested','return_approved']) && !$refund;
$has_refund = !empty($refund);
?>

<div class="p-6 md:p-8 bg-[#f8fafc] min-h-screen font-sans">

    <!-- Header -->
    <div class="flex flex-col md:flex-row justify-between items-start md:items-center gap-4 mb-6">
        <div class="flex items-center gap-4">
            <a href="index.php" class="w-12 h-12 rounded-full bg-gray-100 text-gray-500 hover:text-[#e60000] flex items-center justify-center transition-all group">
                <span class="material-symbols-outlined group-hover:-translate-x-1 transition-transform text-xl">arrow_back</span>
            </a>
            <div>
                <h1 class="text-3xl font-black text-gray-800 tracking-tight flex items-center gap-2">
                    Order <span class="text-[#e60000]">#<?php echo htmlspecialchars($order['order_number']); ?></span>
                    <?php if($order['status'] == 'pending_slip_check'): ?>
                    <span class="text-xs bg-amber-100 text-amber-600 font-bold px-3 py-1 rounded-full animate-pulse">รอตรวจสลิป</span>
                    <?php endif; ?>
                    <?php if($has_refund): ?>
                    <span class="text-xs bg-orange-100 text-orange-600 font-bold px-3 py-1 rounded-full flex items-center gap-1">
                        <span class="material-symbols-outlined text-[12px]">assignment_return</span>
                        <?php $rs=['pending'=>'รอคืนเงิน','approved'=>'อนุมัติแล้ว','completed'=>'คืนเงินแล้ว','rejected'=>'ปฏิเสธ']; echo $rs[$refund['status']] ?? $refund['status']; ?>
                    </span>
                    <?php endif; ?>
                </h1>
                <p class="text-sm text-gray-500 font-medium mt-1">สั่งซื้อ: <?php echo date('d/m/Y H:i', strtotime($order['created_at'])); ?></p>
            </div>
        </div>
        <div class="flex gap-2 flex-wrap">
            <a href="shipping_label.php?id=<?php echo $order['id']; ?>" target="_blank"
               class="bg-gray-800 hover:bg-black text-white px-5 py-2 rounded-full font-bold flex items-center gap-2 transition-all text-sm">
                <span class="material-symbols-outlined text-lg">print</span> ใบปะหน้า
            </a>
            <a href="pick_list.php?id=<?php echo $order['id']; ?>" target="_blank"
               class="bg-gray-100 text-gray-700 px-5 py-2 rounded-full font-bold hover:bg-gray-200 flex items-center gap-2 transition-all text-sm">
                <span class="material-symbols-outlined text-lg">list_alt</span> ใบจัดของ
            </a>
            <a href="invoice.php?id=<?php echo $order['id']; ?>" target="_blank"
               class="bg-gray-100 text-gray-700 px-5 py-2 rounded-full font-bold hover:bg-gray-200 flex items-center gap-2 transition-all text-sm">
                <span class="material-symbols-outlined text-lg">receipt</span> ใบเสร็จ
            </a>
            <button onclick="openManualPaymentModal()"
                    class="bg-[#e60000] hover:bg-red-700 text-white px-5 py-2 rounded-full font-bold flex items-center gap-2 transition-all text-sm">
                <span class="material-symbols-outlined text-lg">upload_file</span> แจ้งโอนแทน
            </button>
            <?php if($can_refund): ?>
            <button onclick="openRefundModal()"
                    class="bg-gray-700 hover:bg-gray-800 text-white px-5 py-2 rounded-full font-bold flex items-center gap-2 transition-all text-sm">
                <span class="material-symbols-outlined text-lg">assignment_return</span> คืนเงิน
            </button>
            <?php endif; ?>
        </div>
    </div>

    <!-- RMA Banner -->
    <?php if($has_refund && in_array($refund['status'], ['pending','approved'])): ?>
    <div class="bg-orange-50 border border-orange-100 rounded-[24px] p-5 mb-6 flex items-center justify-between flex-wrap gap-4">
        <div class="flex items-center gap-4">
            <div class="w-12 h-12 rounded-full bg-orange-100 flex items-center justify-center text-orange-500 shrink-0">
                <span class="material-symbols-outlined text-2xl">assignment_return</span>
            </div>
            <div>
                <h3 class="font-bold text-orange-800 text-base">มีคำขอคืนเงิน — ยอด <span class="text-[#e60000]">฿<?php echo number_format($refund['refund_amount'], 2); ?></span></h3>
                <p class="text-sm text-orange-600 mt-0.5">เหตุผล: <?php echo htmlspecialchars($refund['reason']); ?></p>
                <p class="text-xs text-orange-400 mt-0.5">สร้างเมื่อ: <?php echo date('d/m/Y H:i', strtotime($refund['created_at'])); ?></p>
            </div>
        </div>
        <?php if($refund['status'] == 'pending'): ?>
        <div class="flex gap-2">
            <button onclick="updateRefund(<?php echo $refund['id']; ?>, 'rejected')"
                    class="bg-white border border-red-200 text-red-600 px-4 py-2 rounded-full text-sm font-bold hover:bg-red-50 transition-colors">
                ❌ ปฏิเสธ
            </button>
            <button onclick="updateRefund(<?php echo $refund['id']; ?>, 'approved')"
                    class="bg-white border border-blue-200 text-blue-600 px-4 py-2 rounded-full text-sm font-bold hover:bg-blue-50 transition-colors">
                👍 อนุมัติ
            </button>
            <button onclick="updateRefund(<?php echo $refund['id']; ?>, 'completed')"
                    class="bg-orange-500 text-white px-4 py-2 rounded-full text-sm font-bold shadow-xs hover:bg-orange-600 transition-colors">
                💸 คืนเงินแล้ว
            </button>
        </div>
        <?php elseif($refund['status'] == 'approved'): ?>
        <button onclick="updateRefund(<?php echo $refund['id']; ?>, 'completed')"
                class="bg-emerald-600 text-white px-5 py-2.5 rounded-full text-sm font-bold shadow-xs hover:bg-emerald-700 transition-colors">
            💸 ยืนยันคืนเงินแล้ว
        </button>
        <?php endif; ?>
    </div>
    <?php endif; ?>

    <!-- Status Progress Bar -->
    <?php if(!in_array($order['status'], ['cancelled','refunded'])): ?>
    <div class="bg-white rounded-[24px] p-8 mb-8 overflow-x-auto">
        <div class="relative flex items-center justify-between min-w-[600px]">
            <div class="absolute left-0 top-1/3 transform -translate-y-1/2 w-full h-1 bg-gray-100 rounded-full -z-0"></div>
            <div class="absolute left-0 top-1/3 transform -translate-y-1/2 h-1 bg-[#e60000] rounded-full -z-0 transition-all duration-1000"
                 style="width: <?php echo max(0, $current_step_index) * 25; ?>%;"></div>
            <?php
            $timeline_steps = [
                ['label' => 'สั่งซื้อ',     'icon' => 'shopping_cart'],
                ['label' => 'แจ้งโอน',       'icon' => 'receipt_long'],
                ['label' => 'ตรวจสอบ/คลัง', 'icon' => 'warehouse'],
                ['label' => 'ขนส่ง',         'icon' => 'local_shipping'],
                ['label' => 'สำเร็จ',        'icon' => 'check_circle'],
            ];
            foreach($timeline_steps as $index => $step):
                $isActive = $index <= $current_step_index;
            ?>
            <div class="relative z-10 flex flex-col items-center bg-white px-2">
                <div class="w-10 h-10 rounded-full flex items-center justify-center transition-all <?php echo $isActive ? 'bg-[#e60000] text-white' : 'bg-gray-100 text-gray-300'; ?>">
                    <span class="material-symbols-outlined text-lg"><?php echo $step['icon']; ?></span>
                </div>
                <span class="text-xs font-bold mt-2 <?php echo $isActive ? 'text-[#e60000]' : 'text-gray-400'; ?>"><?php echo $step['label']; ?></span>
            </div>
            <?php endforeach; ?>
        </div>
    </div>
    <?php endif; ?>

    <div class="grid grid-cols-1 lg:grid-cols-3 gap-8">

        <!-- LEFT COLUMN -->
        <div class="lg:col-span-2 space-y-8">

            <!-- Items List -->
            <div class="bg-white rounded-[24px] overflow-hidden">
                <div class="p-6 flex justify-between items-center">
                    <h3 class="font-bold text-gray-800 text-lg flex items-center gap-2">
                        <span class="material-symbols-outlined text-gray-400">shopping_bag</span>
                        รายการสินค้า
                    </h3>
                    <span class="text-sm text-gray-400"><?php echo count($items); ?> รายการ</span>
                </div>
                
                <div class="px-6 pb-6 space-y-4">
                    <?php 
                    $total_seller_earning = 0;
                    $total_platform_fee = 0;
                    foreach($items as $item):
                        $imgs  = json_decode($item['images'], true);
                        $thumb = (!empty($imgs))
                            ? (strpos($imgs[0],'http')===0 ? $imgs[0] : '../../../'.$imgs[0])
                            : '../../../assets/images/no-image.png';
                        $itemTotal = $item['price'] * $item['quantity'];
                        $seller_earning = $item['seller_earning'] ?? 0;
                        $platform_fee = $itemTotal - $seller_earning;
                        $total_seller_earning += $seller_earning;
                        $total_platform_fee += $platform_fee;
                    ?>
                    <div class="p-4 bg-gray-50 rounded-2xl">
                        <div class="flex gap-4">
                            <!-- Product Image -->
                            <a href="../../../product-detail.php?id=<?php echo $item['product_id']; ?>" target="_blank" class="shrink-0">
                                <img src="<?php echo htmlspecialchars($thumb); ?>"
                                     class="w-16 h-16 rounded-xl object-cover bg-gray-200 hover:opacity-80 transition-opacity"
                                     onerror="this.src='../../../assets/images/no-image.png'">
                            </a>
                            
                            <!-- Product Info -->
                            <div class="flex-1 min-w-0">
                                <div class="flex items-start justify-between gap-3">
                                    <div class="min-w-0">
                                        <a href="../../../product-detail.php?id=<?php echo $item['product_id']; ?>" target="_blank" 
                                           class="font-bold text-gray-800 hover:text-[#e60000] transition-colors line-clamp-1 text-sm">
                                            <?php echo htmlspecialchars($item['product_name']); ?>
                                        </a>
                                        <p class="text-xs text-gray-400 mt-0.5">
                                            ฿<?php echo number_format($item['price']); ?> × <?php echo $item['quantity']; ?>
                                            <?php if($item['shop_name']): ?>
                                            · <?php echo htmlspecialchars($item['shop_name']); ?>
                                            <?php endif; ?>
                                        </p>
                                    </div>
                                    <p class="font-bold text-gray-900 shrink-0">฿<?php echo number_format($itemTotal); ?></p>
                                </div>
                                
                                <!-- Finance Info -->
                                <div class="flex items-center gap-4 mt-2 text-xs">
                                    <span class="text-gray-400">ค่าคอม: <span class="text-gray-600 font-medium">฿<?php echo number_format($platform_fee); ?></span></span>
                                    <span class="text-gray-400">ร้านได้: <span class="text-gray-800 font-bold">฿<?php echo number_format($seller_earning); ?></span></span>
                                    
                                    <!-- Payout Status -->
                                    <?php if(($item['payout_status'] ?? 'pending') == 'paid'): ?>
                                        <span class="text-gray-500 ml-auto">✓ โอนแล้ว</span>
                                    <?php elseif($order['status'] == 'completed'): ?>
                                        <button onclick="updatePayout(<?php echo $item['id']; ?>, 'paid')"
                                                class="ml-auto text-xs font-bold text-white bg-gray-800 hover:bg-black px-3 py-1 rounded-full transition-all">
                                            โอนเงิน
                                        </button>
                                    <?php else: ?>
                                        <span class="text-gray-400 ml-auto">รอสำเร็จ</span>
                                    <?php endif; ?>
                                </div>
                            </div>
                        </div>
                        
                        <!-- Actions -->
                        <div class="flex items-center gap-3 mt-3 pt-3 border-t border-gray-200/50">
                            <a href="../products/form.php?id=<?php echo $item['product_id']; ?>" 
                               class="inline-flex items-center gap-1 text-xs text-gray-400 hover:text-[#e60000] transition-colors">
                                <span class="material-symbols-outlined text-sm">edit</span> แก้ไข
                            </a>
                            <a href="../../../product-detail.php?id=<?php echo $item['product_id']; ?>" target="_blank"
                               class="inline-flex items-center gap-1 text-xs text-gray-400 hover:text-[#e60000] transition-colors">
                                <span class="material-symbols-outlined text-sm">visibility</span> ดูหน้าร้าน
                            </a>
                        </div>
                    </div>
                    <?php endforeach; ?>
                </div>
                
                <!-- Summary -->
                <?php 
                $product_total = $order['total_amount'] - ($order['shipping_cost'] ?? 0);
                $shipping_cost = $order['shipping_cost'] ?? 0;
                ?>
                <div class="bg-gray-50 p-6">
                    <div class="grid grid-cols-2 gap-6">
                        <!-- Left: Finance Summary -->
                        <div class="space-y-1 text-sm">
                            <div class="flex justify-between">
                                <span class="text-gray-400">ค่าคอมรวม</span>
                                <span class="font-medium text-gray-600">฿<?php echo number_format($total_platform_fee); ?></span>
                            </div>
                            <div class="flex justify-between">
                                <span class="text-gray-400">ร้านค้าได้รับรวม</span>
                                <span class="font-bold text-gray-800">฿<?php echo number_format($total_seller_earning); ?></span>
                            </div>
                        </div>
                        
                        <!-- Right: Order Summary -->
                        <div class="space-y-1 text-sm text-right">
                            <div class="flex justify-between">
                                <span class="text-gray-400">สินค้า</span>
                                <span class="font-medium">฿<?php echo number_format($product_total); ?></span>
                            </div>
                            <div class="flex justify-between">
                                <span class="text-gray-400">ค่าส่ง</span>
                                <span class="font-medium"><?php echo $shipping_cost > 0 ? '฿'.number_format($shipping_cost) : 'ฟรี'; ?></span>
                            </div>
                            <div class="flex justify-between pt-2 border-t border-gray-200">
                                <span class="font-bold text-gray-700">รวม</span>
                                <span class="text-lg font-black text-[#e60000]">฿<?php echo number_format($order['total_amount']); ?></span>
                            </div>
                        </div>
                    </div>
                </div>
            </div>

            <!-- Order Activity Timeline ★ NEW -->
            <div class="bg-white rounded-[24px] p-6 md:p-8">
                <div class="flex justify-between items-center mb-6">
                    <h3 class="font-bold text-gray-800 flex items-center gap-2 text-lg">
                        <span class="material-symbols-outlined text-gray-400">timeline</span>
                        Activity Log
                        <span id="timelineCount" class="text-xs bg-gray-100 text-gray-500 font-bold px-2.5 py-1 rounded-full hidden"></span>
                    </h3>
                    <button onclick="loadTimeline()" class="text-xs text-gray-400 hover:text-gray-600 flex items-center gap-1 transition-colors">
                        <span class="material-symbols-outlined text-sm">refresh</span> รีเฟรช
                    </button>
                </div>
                <div id="timelineContainer">
                    <div class="flex items-center justify-center py-10 text-gray-300">
                        <span class="material-symbols-outlined animate-spin text-3xl">progress_activity</span>
                    </div>
                </div>
            </div>

            <!-- Shipping Timeline -->
            <div class="bg-white rounded-[24px] p-6 md:p-8">
                <div class="flex justify-between items-center mb-6">
                    <h3 class="font-bold text-gray-800 flex items-center gap-2 text-lg">
                        <span class="material-symbols-outlined text-gray-400">local_shipping</span> ไทม์ไลน์การขนส่ง
                        <?php if(!empty($shipping_logs)): ?>
                        <span class="text-xs bg-gray-100 text-gray-500 font-bold px-2.5 py-1 rounded-full"><?php echo count($shipping_logs); ?></span>
                        <?php endif; ?>
                    </h3>
                    <button onclick="document.getElementById('shippingForm').classList.toggle('hidden')"
                            class="bg-gray-100 text-gray-600 px-5 py-2.5 rounded-full font-bold hover:bg-gray-200 transition-colors flex items-center gap-2 text-sm">
                        <span class="material-symbols-outlined text-lg">add_circle</span> เพิ่มสถานะ
                    </button>
                </div>

                <form id="shippingForm" class="hidden mb-8 bg-gray-50 p-6 rounded-[24px]" onsubmit="addShippingLog(event)">
                    <div class="grid grid-cols-1 md:grid-cols-2 gap-4 mb-4">
                        <div>
                            <label class="text-xs font-bold text-gray-400 uppercase tracking-wider mb-1.5 block">หัวข้อสถานะ *</label>
                            <input type="text" name="status_title" placeholder="เช่น ถึงศูนย์คัดแยก, กำลังนำส่ง"
                                   class="w-full bg-white rounded-xl px-4 py-3 text-sm focus:ring-2 focus:ring-[#e60000] outline-none" required>
                        </div>
                        <div>
                            <label class="text-xs font-bold text-gray-400 uppercase tracking-wider mb-1.5 block">สถานที่</label>
                            <input type="text" name="location" placeholder="เช่น ศูนย์กระจายสินค้า กรุงเทพ"
                                   class="w-full bg-white rounded-xl px-4 py-3 text-sm focus:ring-2 focus:ring-[#e60000] outline-none">
                        </div>
                    </div>
                    <div class="mb-4">
                        <label class="text-xs font-bold text-gray-400 uppercase tracking-wider mb-1.5 block">รายละเอียดเพิ่มเติม</label>
                        <textarea name="description" placeholder="คำอธิบายเพิ่มเติม..."
                                  class="w-full bg-white rounded-xl px-4 py-3 text-sm focus:ring-2 focus:ring-[#e60000] outline-none" rows="2"></textarea>
                    </div>
                    <div class="flex justify-between items-center bg-white p-3 rounded-xl">
                        <input type="file" name="evidence" accept="image/*"
                               class="text-sm text-gray-500 file:mr-4 file:py-2 file:px-4 file:rounded-full file:border-0 file:text-sm file:font-bold file:bg-gray-100 file:text-gray-600 hover:file:bg-gray-200">
                        <button type="submit" class="bg-gray-800 text-white px-6 py-2.5 rounded-full text-sm font-bold hover:bg-black transform hover:-translate-y-0.5 transition-all">
                            บันทึก
                        </button>
                    </div>
                </form>

                <?php if(empty($shipping_logs)): ?>
                <div class="flex flex-col items-center justify-center py-10 text-gray-300">
                    <span class="material-symbols-outlined text-4xl mb-2">route</span>
                    <p class="text-sm font-bold">ยังไม่มีสถานะการขนส่ง</p>
                </div>
                <?php else: ?>
                <div class="relative pl-6 border-l-2 border-dashed border-gray-200 space-y-6 ml-2">
                    <?php foreach($shipping_logs as $log): ?>
                    <div class="relative pl-4 group">
                        <div class="absolute -left-[31px] top-1 w-4 h-4 rounded-full bg-gray-700 group-hover:scale-125 transition-transform"></div>
                        <div class="flex items-start justify-between gap-2">
                            <p class="font-bold text-gray-800 text-base"><?php echo htmlspecialchars($log['status_title']); ?></p>
                            <span class="text-[10px] text-gray-400 font-medium shrink-0"><?php echo date('d/m H:i', strtotime($log['created_at'])); ?></span>
                        </div>
                        <?php if(!empty($log['location'])): ?>
                        <p class="text-xs text-gray-400 flex items-center gap-1 mt-0.5">
                            <span class="material-symbols-outlined text-[13px]">location_on</span>
                            <?php echo htmlspecialchars($log['location']); ?>
                        </p>
                        <?php endif; ?>
                        <?php if(!empty($log['description'])): ?>
                        <p class="text-sm text-gray-500 mt-1.5 bg-gray-50 px-3 py-2 rounded-lg"><?php echo htmlspecialchars($log['description']); ?></p>
                        <?php endif; ?>
                        <?php if(!empty($log['evidence_image'])): ?>
                        <img src="../../../<?php echo htmlspecialchars($log['evidence_image']); ?>"
                             class="mt-2 w-28 h-28 object-cover rounded-xl bg-gray-100 cursor-pointer hover:scale-105 transition-transform"
                             onclick="window.open(this.src)" title="คลิกขยาย">
                        <?php endif; ?>
                    </div>
                    <?php endforeach; ?>
                </div>
                <?php endif; ?>
            </div>

            <!-- Internal Notes (Admin Only) -->
            <div class="bg-white rounded-[24px] p-6 md:p-8">
                <h3 class="font-bold text-gray-800 mb-4 flex items-center gap-2 text-lg">
                    <span class="material-symbols-outlined text-gray-400">sticky_note_2</span> โน้ตภายใน
                    <span class="text-xs text-gray-400 font-normal ml-1">(ลูกค้าไม่เห็น)</span>
                </h3>
                <div id="internalNotes" class="space-y-3 mb-4 max-h-[200px] overflow-y-auto">
                    <div class="text-center text-gray-300 py-4">
                        <span class="material-symbols-outlined">sync</span>
                    </div>
                </div>
                <form onsubmit="addInternalNote(event)" class="flex gap-2">
                    <input type="text" name="note" placeholder="เพิ่มโน้ต..."
                           class="flex-1 bg-gray-100 rounded-full px-4 py-2.5 text-sm focus:ring-2 focus:ring-[#e60000] outline-none">
                    <button type="submit" class="bg-gray-800 text-white px-4 py-2.5 rounded-full text-sm font-bold hover:bg-black transition-colors">
                        เพิ่ม
                    </button>
                </form>
            </div>

            <!-- Chat -->
            <div class="bg-white rounded-[24px] p-6 md:p-8">
                <h3 class="font-bold text-gray-800 mb-6 flex items-center gap-2 text-lg">
                    <span class="material-symbols-outlined text-gray-400">forum</span> สนทนากับลูกค้า
                </h3>
                <div id="chatContainer"
                     class="bg-gray-50/50 rounded-[24px] p-6 h-[400px] overflow-y-auto mb-4 flex flex-col gap-3 custom-scrollbar">
                    <div class="m-auto text-center opacity-40">
                        <span class="material-symbols-outlined text-4xl animate-pulse">sync</span>
                        <p class="font-bold mt-2 text-xs">กำลังโหลดข้อความ...</p>
                    </div>
                </div>
                <form onsubmit="sendMessage(event)" class="relative flex items-center gap-2">
                    <input type="text" name="message" placeholder="พิมพ์ข้อความตอบกลับ..."
                           class="w-full bg-gray-100 rounded-full pl-6 pr-14 py-4 text-sm focus:ring-2 focus:ring-[#e60000] transition-all outline-none"
                           required autocomplete="off">
                    <button type="submit"
                            class="absolute right-2 w-10 h-10 bg-[#e60000] text-white rounded-full flex items-center justify-center hover:bg-red-700 transition-all">
                        <span class="material-symbols-outlined text-xl ml-0.5">send</span>
                    </button>
                </form>
            </div>
        </div>

        <!-- RIGHT COLUMN -->
        <div class="space-y-6">

            <!-- Status Manager -->
            <div class="bg-white rounded-[24px] p-6 md:p-8 relative overflow-hidden group">
                <div class="absolute top-0 right-0 -mt-6 -mr-6 w-32 h-32 bg-red-50 rounded-full blur-3xl opacity-40 group-hover:opacity-70 transition-opacity"></div>
                <h3 class="font-bold text-gray-800 mb-5 flex items-center gap-2 relative z-10 text-lg">
                    <span class="material-symbols-outlined text-gray-400">tune</span> จัดการสถานะ
                </h3>
                <div class="relative z-10 flex flex-col gap-3">
                    <select id="manualStatus"
                            class="w-full bg-gray-100 rounded-full px-4 py-3 text-sm font-medium focus:ring-2 focus:ring-[#e60000] outline-none">
                        <option value="pending_payment"    <?php echo $order['status']=='pending_payment'    ?'selected':''; ?>>⏳ รอชำระเงิน</option>
                        <option value="pending_slip_check" <?php echo $order['status']=='pending_slip_check' ?'selected':''; ?>>⚠️ รอตรวจสลิป</option>
                        <option value="paid"               <?php echo $order['status']=='paid'               ?'selected':''; ?>>✅ ชำระแล้ว</option>
                        <option value="shipping"           <?php echo $order['status']=='shipping'           ?'selected':''; ?>>🚚 กำลังจัดส่ง</option>
                        <option value="completed"          <?php echo $order['status']=='completed'          ?'selected':''; ?>>🎉 สำเร็จ</option>
                        <option value="cancelled"          <?php echo $order['status']=='cancelled'          ?'selected':''; ?>>❌ ยกเลิก</option>
                        <optgroup label="RMA / คืนของ">
                            <option value="return_requested" <?php echo $order['status']=='return_requested' ?'selected':''; ?>>↩️ ลูกค้าขอคืนของ</option>
                            <option value="return_approved"  <?php echo $order['status']=='return_approved'  ?'selected':''; ?>>👍 อนุมัติคืนของ</option>
                            <option value="refunded"         <?php echo $order['status']=='refunded'         ?'selected':''; ?>>💸 คืนเงินแล้ว</option>
                        </optgroup>
                    </select>
                    <button onclick="updateStatusManual()"
                            class="w-full bg-gray-900 hover:bg-black text-white py-3 rounded-full font-bold transition-all text-sm flex justify-center items-center gap-2">
                        <span class="material-symbols-outlined text-lg">save</span> บันทึกสถานะใหม่
                    </button>
                </div>
            </div>

            <!-- Refund Card ★ NEW -->
            <?php if($has_refund): ?>
            <div class="rounded-[24px] p-6 md:p-8
                <?php
                $rc = ['pending'=>'bg-gray-100',
                       'approved'=>'bg-gray-200',
                       'completed'=>'bg-gray-100',
                       'rejected'=>'bg-gray-50'];
                echo $rc[$refund['status']] ?? 'bg-gray-50';
                ?>">
                <h3 class="font-bold mb-4 flex items-center gap-2 text-base
                    <?php echo $refund['status']=='completed' ? 'text-emerald-800' : ($refund['status']=='rejected' ? 'text-gray-600' : 'text-orange-800'); ?>">
                    <span class="material-symbols-outlined">assignment_return</span>
                    ข้อมูลการคืนเงิน
                </h3>
                <div class="space-y-3 text-sm">
                    <div class="flex justify-between">
                        <span class="text-gray-500">ยอดคืน</span>
                        <span class="font-black text-[#e60000]">฿<?php echo number_format($refund['refund_amount'], 2); ?></span>
                    </div>
                    <div class="flex justify-between">
                        <span class="text-gray-500">สถานะ</span>
                        <?php
                        $rb = [
                            'pending'   => '<span class="bg-amber-100 text-amber-600 px-2 py-0.5 rounded-full text-xs font-bold">รอดำเนินการ</span>',
                            'approved'  => '<span class="bg-blue-100 text-blue-600 px-2 py-0.5 rounded-full text-xs font-bold">อนุมัติแล้ว</span>',
                            'completed' => '<span class="bg-emerald-100 text-emerald-600 px-2 py-0.5 rounded-full text-xs font-bold">คืนเงินแล้ว ✓</span>',
                            'rejected'  => '<span class="bg-gray-100 text-gray-600 px-2 py-0.5 rounded-full text-xs font-bold">ปฏิเสธ</span>',
                        ];
                        echo $rb[$refund['status']] ?? $refund['status'];
                        ?>
                    </div>
                    <div>
                        <span class="text-gray-400 text-xs block mb-1">เหตุผล</span>
                        <p class="text-gray-700 font-medium bg-white/80 px-3 py-2 rounded-lg text-xs leading-relaxed"><?php echo nl2br(htmlspecialchars($refund['reason'])); ?></p>
                    </div>
                    <?php if(!empty($refund['admin_note'])): ?>
                    <div>
                        <span class="text-gray-400 text-xs block mb-1">หมายเหตุ Admin</span>
                        <p class="text-gray-600 text-xs bg-white/80 px-3 py-2 rounded-lg"><?php echo htmlspecialchars($refund['admin_note']); ?></p>
                    </div>
                    <?php endif; ?>
                    <?php if($refund['resolved_by_name']): ?>
                    <div class="flex justify-between text-xs text-gray-400 border-t border-white/50 pt-2 mt-2">
                        <span>โดย: <strong><?php echo htmlspecialchars($refund['resolved_by_name']); ?></strong></span>
                        <span><?php echo $refund['resolved_at'] ? date('d/m/Y H:i', strtotime($refund['resolved_at'])) : '-'; ?></span>
                    </div>
                    <?php endif; ?>
                </div>
            </div>
            <?php endif; ?>

            <!-- Customer Info -->
            <div class="bg-white rounded-[24px] p-6 md:p-8">
                <h3 class="font-bold text-gray-800 mb-5 flex items-center gap-2 text-lg border-b border-gray-50 pb-3">
                    <span class="material-symbols-outlined text-gray-400">person</span> ข้อมูลลูกค้า
                </h3>
                <div class="space-y-3">
                    <div class="flex items-center gap-3">
                        <div class="w-9 h-9 rounded-full bg-gray-100 flex items-center justify-center shrink-0">
                            <span class="material-symbols-outlined text-gray-400 text-[18px]">person</span>
                        </div>
                        <div class="min-w-0">
                            <p class="text-[10px] font-bold text-gray-400 uppercase tracking-wider">ชื่อ</p>
                            <p class="font-bold text-gray-800 text-sm truncate"><?php echo htmlspecialchars($order['customer_name'] ?: '-'); ?></p>
                        </div>
                    </div>
                    <?php if(!empty($order['customer_phone'])): ?>
                    <a href="tel:<?php echo preg_replace('/[^0-9+]/','',$order['customer_phone']); ?>"
                       class="flex items-center gap-3 p-3 rounded-xl bg-gray-50 hover:bg-gray-100 transition-colors group">
                        <div class="w-9 h-9 rounded-full bg-white flex items-center justify-center shrink-0">
                            <span class="material-symbols-outlined text-gray-400 text-[18px] group-hover:text-[#e60000] transition-colors">call</span>
                        </div>
                        <div>
                            <p class="text-[10px] font-bold text-gray-400 uppercase tracking-wider">โทรศัพท์</p>
                            <p class="font-bold text-gray-700 text-sm"><?php echo htmlspecialchars($order['customer_phone']); ?></p>
                        </div>
                    </a>
                    <?php endif; ?>
                    <?php if(!empty($order['customer_email'])): ?>
                    <a href="mailto:<?php echo htmlspecialchars($order['customer_email']); ?>"
                       class="flex items-center gap-3 p-3 rounded-xl bg-gray-50 hover:bg-gray-100 transition-colors group">
                        <div class="w-9 h-9 rounded-full bg-white flex items-center justify-center shrink-0">
                            <span class="material-symbols-outlined text-gray-400 text-[18px] group-hover:text-[#e60000] transition-colors">mail</span>
                        </div>
                        <div class="min-w-0">
                            <p class="text-[10px] font-bold text-gray-400 uppercase tracking-wider">อีเมล</p>
                            <p class="font-bold text-gray-700 text-sm truncate"><?php echo htmlspecialchars($order['customer_email']); ?></p>
                        </div>
                    </a>
                    <?php endif; ?>
                </div>
            </div>

            <!-- Shipping Info + Tracking -->
            <div class="bg-white rounded-[24px] p-6 md:p-8">
                <div class="flex justify-between items-center mb-5 border-b border-gray-50 pb-3">
                    <h3 class="font-bold text-gray-800 text-lg">ที่อยู่จัดส่ง</h3>
                    <button onclick="openEditAddressModal()"
                            class="flex items-center gap-1.5 text-xs font-bold text-[#e60000] bg-red-50 hover:bg-red-100 px-3 py-1.5 rounded-full transition-colors">
                        <span class="material-symbols-outlined text-sm">edit_location</span> แก้ไขที่อยู่
                    </button>
                </div>
                <div class="space-y-5">
                    <div id="shippingAddressDisplay">
                        <p class="font-bold text-gray-800 text-sm" id="displayShippingName"><?php echo htmlspecialchars($order['shipping_name']); ?></p>

                        <?php
                        $hasStructured = !empty($order['shipping_province']) || !empty($order['shipping_district']);
                        ?>
                        <?php if($hasStructured): ?>
                        <div class="bg-gray-50 p-4 rounded-xl text-sm text-gray-600 leading-relaxed font-medium mt-2" id="displayAddressBox">
                            <?php if(!empty($order['shipping_house_no'])): ?>
                            <p><?php echo htmlspecialchars($order['shipping_house_no']); ?></p>
                            <?php endif; ?>
                            <p class="text-gray-500 text-xs flex flex-wrap gap-x-3 mt-1">
                                <?php if(!empty($order['shipping_subdistrict'])): ?><span><span class="text-gray-400">ต.</span><?php echo htmlspecialchars($order['shipping_subdistrict']); ?></span><?php endif; ?>
                                <?php if(!empty($order['shipping_district'])): ?><span><span class="text-gray-400">อ.</span><?php echo htmlspecialchars($order['shipping_district']); ?></span><?php endif; ?>
                                <?php if(!empty($order['shipping_province'])): ?><span><span class="text-gray-400">จ.</span><?php echo htmlspecialchars($order['shipping_province']); ?></span><?php endif; ?>
                                <?php if(!empty($order['shipping_zipcode'])): ?><span class="font-mono font-bold text-gray-700"><?php echo htmlspecialchars($order['shipping_zipcode']); ?></span><?php endif; ?>
                            </p>
                        </div>
                        <?php else: ?>
                        <div class="bg-gray-50 p-4 rounded-xl text-sm text-gray-600 leading-relaxed font-medium mt-2" id="displayAddressBox">
                            <?php echo nl2br(htmlspecialchars($order['shipping_address'])); ?>
                        </div>
                        <?php endif; ?>

                        <?php if(!empty($order['shipping_phone'])): ?>
                        <p class="text-sm text-gray-500 mt-2 flex items-center gap-1.5">
                            <span class="material-symbols-outlined text-[14px] text-gray-400">call</span>
                            <span id="displayShippingPhone"><?php echo htmlspecialchars($order['shipping_phone']); ?></span>
                        </p>
                        <?php endif; ?>
                    </div>
                    <div class="pt-4 border-t border-gray-50">
                        <label class="text-xs font-bold text-gray-400 uppercase tracking-wider block mb-3">Tracking Number</label>
                        <input type="text" id="trackingInput"
                               value="<?php echo htmlspecialchars($order['tracking_number'] ?? ''); ?>"
                               placeholder="เลขพัสดุ..."
                               class="w-full bg-gray-100 rounded-xl px-4 py-3 text-sm font-bold tracking-wider mb-3 focus:ring-2 focus:ring-[#e60000] outline-none">
                        <select id="providerInput"
                                class="w-full bg-gray-100 rounded-xl px-4 py-3 text-sm mb-3 font-medium text-gray-700 focus:ring-2 focus:ring-[#e60000] outline-none">
                            <option value="">เลือกขนส่ง...</option>
                            <?php foreach($providers as $p): ?>
                            <option value="<?php echo htmlspecialchars($p); ?>" <?php echo ($order['shipping_provider'] ?? '') === $p ? 'selected' : ''; ?>><?php echo htmlspecialchars($p); ?></option>
                            <?php endforeach; ?>
                        </select>
                        <button onclick="saveTracking()" class="w-full bg-[#e60000] text-white py-2 rounded-full text-sm font-bold hover:bg-red-700 transition-colors">
                            บันทึก Tracking
                        </button>
                    </div>
                </div>
            </div>

            <!-- Slip Viewer with Easy Slip Integration -->
            <div class="bg-white rounded-[24px] p-6 md:p-8">
                <h3 class="font-bold text-gray-800 mb-5 flex justify-between items-center text-lg">
                    <span class="flex items-center gap-2">
                        <span class="material-symbols-outlined text-gray-400">receipt</span> หลักฐานการโอน
                    </span>
                    <?php if($order['status'] == 'pending_slip_check'): ?>
                    <span class="bg-amber-100 text-amber-700 text-xs px-4 py-1.5 rounded-full font-bold animate-pulse flex items-center gap-1.5">
                        <span class="w-1.5 h-1.5 bg-amber-500 rounded-full"></span> รอตรวจ
                    </span>
                    <?php endif; ?>
                </h3>
                
                <?php if($slip_url): ?>
                <div class="relative group mb-4">
                    <img src="<?php echo htmlspecialchars($slip_url); ?>"
                         class="w-full rounded-[20px] bg-gray-100 cursor-pointer hover:scale-[1.02] transition-transform duration-300"
                         onclick="window.open('<?php echo htmlspecialchars($slip_url); ?>')" alt="Slip">
                    <div class="absolute inset-0 bg-black/40 opacity-0 group-hover:opacity-100 transition-opacity rounded-[20px] flex items-center justify-center pointer-events-none">
                        <span class="text-white font-bold text-sm flex items-center gap-2">
                            <span class="material-symbols-outlined">zoom_in</span> คลิกเพื่อขยาย
                        </span>
                    </div>
                </div>
                
                <!-- ★ Easy Slip Verification Badge -->
                <?php 
                // ดึงผลการตรวจสอบล่าสุด
                $stmt_verify = $pdo->prepare("SELECT * FROM payment_slips WHERE order_id = ? ORDER BY verified_at DESC LIMIT 1");
                $stmt_verify->execute([$order_id]);
                $verification = $stmt_verify->fetch();
                ?>
                
                <?php if($verification): ?>
                <div class="mb-4 p-5 rounded-[20px] 
                    <?php 
                    if($verification['verification_status'] == 'verified') echo 'bg-gray-100';
                    elseif($verification['verification_status'] == 'failed') echo 'bg-red-50';
                    elseif($verification['verification_status'] == 'duplicate') echo 'bg-gray-200';
                    else echo 'bg-gray-50';
                    ?>">
                    
                    <div class="flex items-start gap-3">
                        <div class="w-11 h-11 rounded-full flex items-center justify-center shrink-0
                            <?php 
                            if($verification['verification_status'] == 'verified') echo 'bg-green-100';
                            elseif($verification['verification_status'] == 'failed') echo 'bg-red-100';
                            elseif($verification['verification_status'] == 'duplicate') echo 'bg-orange-100';
                            else echo 'bg-gray-100';
                            ?>">
                            <span class="material-symbols-outlined text-2xl
                                <?php 
                                if($verification['verification_status'] == 'verified') echo 'text-green-600';
                                elseif($verification['verification_status'] == 'failed') echo 'text-red-600';
                                elseif($verification['verification_status'] == 'duplicate') echo 'text-orange-600';
                                else echo 'text-gray-600';
                                ?>">
                                <?php 
                                if($verification['verification_status'] == 'verified') echo 'verified';
                                elseif($verification['verification_status'] == 'failed') echo 'cancel';
                                elseif($verification['verification_status'] == 'duplicate') echo 'content_copy';
                                else echo 'help';
                                ?>
                            </span>
                        </div>
                        <div class="flex-1 min-w-0">
                            <p class="font-bold text-sm mb-1
                                <?php 
                                if($verification['verification_status'] == 'verified') echo 'text-green-900';
                                elseif($verification['verification_status'] == 'failed') echo 'text-red-900';
                                elseif($verification['verification_status'] == 'duplicate') echo 'text-orange-900';
                                else echo 'text-gray-900';
                                ?>">
                                <?php 
                                if($verification['verification_status'] == 'verified') echo '✅ ตรวจสอบแล้ว - สลิปถูกต้อง';
                                elseif($verification['verification_status'] == 'failed') echo '❌ ตรวจสอบแล้ว - สลิปไม่ถูกต้อง';
                                elseif($verification['verification_status'] == 'duplicate') echo '⚠️ สลิปซ้ำ - เคยถูกใช้แล้ว';
                                else echo '⏳ กำลังตรวจสอบ...';
                                ?>
                            </p>
                            
                            <?php if($verification['verification_status'] == 'verified'): ?>
                            <div class="text-xs text-green-700 space-y-1.5 mt-2">
                                <?php if($verification['amount']): ?>
                                <p class="flex items-center gap-2">
                                    <span class="font-bold">จำนวนเงิน:</span>
                                    <span class="font-mono font-black">฿<?php echo number_format($verification['amount'], 2); ?></span>
                                    <?php if(abs($verification['amount'] - $order['total_amount']) < 0.01): ?>
                                    <span class="bg-green-600 text-white px-2.5 py-0.5 rounded-full text-[10px] font-bold">ตรงกับยอด Order</span>
                                    <?php else: ?>
                                    <span class="bg-orange-600 text-white px-2.5 py-0.5 rounded-full text-[10px] font-bold">ไม่ตรง (<?php echo number_format($order['total_amount'], 2); ?>)</span>
                                    <?php endif; ?>
                                </p>
                                <?php endif; ?>
                                
                                <?php if($verification['sender_bank_name']): ?>
                                <p><span class="font-bold">ธนาคารผู้โอน:</span> <?php echo htmlspecialchars($verification['sender_bank_name']); ?></p>
                                <?php endif; ?>
                                
                                <?php if($verification['sender_account_name']): ?>
                                <p><span class="font-bold">ผู้โอน:</span> <?php echo htmlspecialchars($verification['sender_account_name']); ?></p>
                                <?php endif; ?>
                                
                                <?php if($verification['transfer_date']): ?>
                                <p><span class="font-bold">เวลาโอน:</span> <?php echo date('d/m/Y H:i', strtotime($verification['transfer_date'])); ?> น.</p>
                                <?php endif; ?>
                                
                                <?php if($verification['trans_ref']): ?>
                                <p class="flex items-center gap-2">
                                    <span class="font-bold">เลขอ้างอิง:</span>
                                    <span class="font-mono text-[10px]"><?php echo htmlspecialchars($verification['trans_ref']); ?></span>
                                </p>
                                <?php endif; ?>
                            </div>
                            <?php elseif($verification['api_error_message']): ?>
                            <p class="text-xs text-red-700 mt-1"><?php echo htmlspecialchars($verification['api_error_message']); ?></p>
                            <?php endif; ?>
                            
                            <p class="text-[10px] text-gray-500 mt-2">
                                ตรวจสอบเมื่อ: <?php echo date('d/m/Y H:i', strtotime($verification['verified_at'])); ?> น.
                            </p>
                        </div>
                        <button onclick="openVerifyDetailsModal(<?php echo $order_id; ?>)"
                                class="w-9 h-9 bg-white border border-gray-200 rounded-full hover:bg-gray-50 transition-colors flex items-center justify-center shrink-0">
                            <span class="material-symbols-outlined text-gray-500 text-sm">visibility</span>
                        </button>
                    </div>
                </div>
                <?php endif; ?>
                
                <?php if(in_array($order['status'], ['pending_slip_check', 'paid', 'shipping', 'completed'])): ?>
                <div class="grid grid-cols-3 gap-2">
                    <!-- ★ ปุ่มตรวจสอบสลิป - Capsule Design -->
                    <button onclick="verifySlipWithEasySlip(<?php echo $order['id']; ?>)"
                            id="verify-slip-btn"
                            class="bg-blue-600 hover:bg-blue-700 text-white py-2 rounded-full font-bold text-sm transition-all shadow-lg shadow-blue-500/20 flex items-center justify-center gap-1.5 active:scale-95">
                        <span class="material-symbols-outlined text-lg">verified_user</span>
                        <span class="hidden sm:inline">ตรวจสลิป</span>
                    </button>
                    
                    <button onclick="rejectPayment()"
                            class="bg-white border border-red-100 text-red-600 py-2 rounded-full font-bold text-sm hover:bg-red-50 transition-all flex items-center justify-center gap-1.5 active:scale-95">
                        <span class="material-symbols-outlined text-lg">block</span>
                        <span class="hidden sm:inline">ปฏิเสธ</span>
                    </button>
                    
                    <?php if($order['status'] == 'pending_slip_check'): ?>
                    <button onclick="updateStatusManualValue('paid')"
                            class="bg-[#e60000] hover:bg-red-700 text-white py-2 rounded-full font-bold text-sm transition-all shadow-lg shadow-red-500/20 flex items-center justify-center gap-1.5 active:scale-95">
                        <span class="material-symbols-outlined text-lg">check_circle</span>
                        <span class="hidden sm:inline">อนุมัติ</span>
                    </button>
                    <?php endif; ?>
                </div>
                <?php endif; ?>
                
                <?php else: ?>
                <div class="h-36 bg-gray-50 rounded-[20px] border-2 border-dashed border-gray-200 flex flex-col items-center justify-center text-gray-400">
                    <span class="material-symbols-outlined text-3xl opacity-40">image_not_supported</span>
                    <span class="text-xs font-bold mt-2">ยังไม่มีสลิป</span>
                    <?php if($order['status'] == 'pending_payment'): ?>
                    <span class="text-[10px] text-amber-400 mt-1">ลูกค้ากำลังดำเนินการ...</span>
                    <?php endif; ?>
                </div>
                <?php endif; ?>
            </div>

            <!-- Internal Notes -->
            <div class="bg-white rounded-[24px] shadow-xs border border-white p-6 md:p-8">
                <h3 class="font-bold text-gray-800 mb-4 flex items-center gap-2 text-lg">
                    <span class="material-symbols-outlined">lock</span> บันทึกภายใน
                </h3>
                <div class="space-y-3 mb-4 max-h-48 overflow-y-auto pr-1 custom-scrollbar">
                    <?php if(empty($notes)): ?>
                    <p class="text-center text-gray-300 text-xs py-4 font-bold">ยังไม่มีบันทึก</p>
                    <?php endif; ?>
                    <?php foreach($notes as $note): ?>
                    <div class="bg-white/80 p-4 rounded-2xl border border-gray-100 shadow-xs">
                        <p class="text-gray-700 text-sm font-medium"><?php echo nl2br(htmlspecialchars($note['note'])); ?></p>
                        <div class="flex justify-between items-center mt-2 border-t border-gray-100/60 pt-2">
                            <span class="text-[10px] font-bold text-gray-500 bg-amber-100 px-2 py-0.5 rounded-md"><?php echo htmlspecialchars($note['admin_name']); ?></span>
                            <span class="text-[10px] text-gray-500"><?php echo date('d/m H:i', strtotime($note['created_at'])); ?></span>
                        </div>
                    </div>
                    <?php endforeach; ?>
                </div>
                <form onsubmit="addNote(event)" class="relative">
                    <input type="text" name="note" placeholder="บันทึกกันลืม..."
                           class="w-full bg-white border-none rounded-full pl-5 pr-14 py-3.5 text-sm focus:ring-2 focus:ring-amber-400 shadow-xs font-medium outline-none" required>
                    <button type="submit"
                            class="absolute right-1.5 top-1.5 w-9 h-9 bg-amber-500 text-white rounded-full flex items-center justify-center hover:bg-amber-600 transition-colors shadow-md">
                        <span class="material-symbols-outlined text-lg">send</span>
                    </button>
                </form>
            </div>
        </div>
    </div>
</div>

<!-- ===================== MODALS ===================== -->

<!-- Edit Shipping Address Modal -->
<div id="editAddressModal" class="fixed inset-0 bg-black/60 hidden z-50 flex items-center justify-center backdrop-blur-sm p-4">
    <div class="bg-white rounded-[32px] p-8 w-full max-w-lg shadow-2xl max-h-[90vh] overflow-y-auto">
        <!-- Header -->
        <div class="flex items-center justify-between mb-6">
            <div>
                <h3 class="text-xl font-black text-gray-900 flex items-center gap-2">
                    <span class="material-symbols-outlined text-[#e60000]">edit_location</span>
                    แก้ไขที่อยู่จัดส่ง
                </h3>
                <p class="text-xs text-gray-400 mt-0.5">การแก้ไขจะถูก log ทุกครั้ง</p>
            </div>
            <button onclick="closeEditAddressModal()"
                    class="w-9 h-9 rounded-full bg-gray-100 hover:bg-gray-200 flex items-center justify-center text-gray-500 transition-colors">
                <span class="material-symbols-outlined text-lg">close</span>
            </button>
        </div>

        <form id="editAddressForm" onsubmit="submitEditAddress(event)" class="space-y-4">

            <!-- ชื่อผู้รับ + เบอร์โทร -->
            <div class="grid grid-cols-2 gap-3">
                <div>
                    <label class="text-[10px] font-black text-gray-400 uppercase tracking-widest mb-1.5 block">ชื่อผู้รับ *</label>
                    <input type="text" name="shipping_name" id="editShippingName" required
                           class="w-full bg-gray-50 border border-gray-200 rounded-xl px-4 py-2.5 text-sm font-medium focus:ring-2 focus:ring-[#e60000] focus:border-[#e60000] outline-none transition-all">
                </div>
                <div>
                    <label class="text-[10px] font-black text-gray-400 uppercase tracking-widest mb-1.5 block">เบอร์โทร *</label>
                    <input type="text" name="shipping_phone" id="editShippingPhone" required
                           class="w-full bg-gray-50 border border-gray-200 rounded-xl px-4 py-2.5 text-sm font-medium focus:ring-2 focus:ring-[#e60000] focus:border-[#e60000] outline-none transition-all">
                </div>
            </div>

            <!-- บ้านเลขที่ -->
            <div>
                <label class="text-[10px] font-black text-gray-400 uppercase tracking-widest mb-1.5 block">บ้านเลขที่ / อาคาร / หมู่บ้าน *</label>
                <textarea name="shipping_house_no" id="editHouseNo" rows="2" required
                          placeholder="เช่น 99/99 คอนโด The Base ชั้น 3 ห้อง 301"
                          class="w-full bg-gray-50 border border-gray-200 rounded-2xl px-4 py-3 text-sm font-medium focus:ring-2 focus:ring-[#e60000] focus:border-[#e60000] outline-none resize-none transition-all"></textarea>
            </div>

            <!-- Thai Address Autocomplete -->
            <div class="bg-gray-50 border border-gray-200 rounded-2xl p-4 space-y-3">
                <p class="text-[10px] font-black text-gray-400 uppercase tracking-widest flex items-center gap-1.5">
                    <span class="material-symbols-outlined text-sm text-[#e60000]">search</span>
                    พิมพ์ตำบล — ระบบจะ fill ข้อมูลอื่นให้อัตโนมัติ
                </p>

                <div class="relative">
                    <label class="text-[10px] font-bold text-gray-400 mb-1 block">ตำบล/แขวง <span class="text-[#e60000]">*</span></label>
                    <input type="text" id="addr_subdistrict" name="shipping_subdistrict"
                           placeholder="พิมพ์ชื่อตำบล..." autocomplete="off"
                           class="w-full bg-white border border-gray-200 rounded-full px-4 py-2.5 text-sm focus:ring-2 focus:ring-[#e60000] focus:border-[#e60000] outline-none transition-all">
                    <div id="addr_dropdown" class="absolute left-0 right-0 top-full mt-1 bg-white border border-gray-200 rounded-2xl shadow-xl z-50 hidden max-h-52 overflow-y-auto text-sm"></div>
                </div>

                <div class="grid grid-cols-3 gap-2">
                    <div>
                        <label class="text-[10px] font-bold text-gray-400 mb-1 block">อำเภอ/เขต</label>
                        <input type="text" id="addr_district" name="shipping_district"
                               placeholder="อำเภอ/เขต"
                               class="w-full bg-white border-none rounded-full px-3 py-2.5 text-sm font-medium focus:ring-2 focus:ring-[#e60000] focus:bg-white outline-none transition-all">
                    </div>
                    <div>
                        <label class="text-[10px] font-bold text-gray-400 mb-1 block">จังหวัด</label>
                        <input type="text" id="addr_province" name="shipping_province"
                               placeholder="จังหวัด"
                               class="w-full bg-white border-none rounded-full px-3 py-2.5 text-sm font-medium focus:ring-2 focus:ring-[#e60000] focus:bg-white outline-none transition-all">
                    </div>
                    <div>
                        <label class="text-[10px] font-bold text-gray-400 mb-1 block">รหัสไปรษณีย์</label>
                        <input type="text" id="addr_zipcode" name="shipping_zipcode"
                               placeholder="รหัสไปรษณีย์" maxlength="5"
                               class="w-full bg-white border-none rounded-full px-3 py-2.5 text-sm font-mono font-bold focus:ring-2 focus:ring-[#e60000] focus:bg-white outline-none transition-all">
                    </div>
                </div>
            </div>

            <!-- เหตุผล (log) -->
            <div>
                <label class="text-[10px] font-black text-gray-400 uppercase tracking-widest mb-1.5 block">
                    เหตุผลที่แก้ไข <span class="text-gray-300 font-normal normal-case tracking-normal">(บันทึกใน log)</span>
                </label>
                <input type="text" name="edit_reason" id="editReason"
                       placeholder="เช่น ลูกค้าขอเปลี่ยนที่อยู่, พิมพ์ผิด..."
                       class="w-full bg-gray-50 border border-gray-200 rounded-xl px-4 py-2.5 text-sm font-medium focus:ring-2 focus:ring-[#e60000] focus:border-[#e60000] outline-none transition-all">
            </div>

            <!-- Buttons -->
            <div class="flex gap-3 pt-2">
                <button type="button" onclick="closeEditAddressModal()"
                        class="flex-1 py-3 bg-gray-100 hover:bg-gray-200 text-gray-700 rounded-full font-bold text-sm transition-colors">
                    ยกเลิก
                </button>
                <button type="submit" id="editAddressSubmitBtn"
                        class="flex-1 py-3 bg-[#e60000] hover:bg-red-700 text-white rounded-full font-bold text-sm shadow-md shadow-red-500/20 flex items-center justify-center gap-2 transition-all">
                    <span class="material-symbols-outlined text-lg">save</span> บันทึกที่อยู่ใหม่
                </button>
            </div>
        </form>
    </div>
</div>

<!-- Manual Payment Modal -->
<div id="manualPaymentModal" class="fixed inset-0 bg-black/60 hidden z-50 flex items-center justify-center backdrop-blur-sm p-4">
    <div class="bg-white rounded-[32px] p-8 w-full max-w-md shadow-2xl">
        <div class="flex items-center justify-between mb-6">
            <h3 class="text-xl font-black text-gray-900 flex items-center gap-2">
                <span class="material-symbols-outlined text-blue-500">upload_file</span> แจ้งโอนแทน
            </h3>
            <button onclick="document.getElementById('manualPaymentModal').classList.add('hidden')"
                    class="w-9 h-9 rounded-full bg-gray-100 hover:bg-gray-200 flex items-center justify-center text-gray-500">
                <span class="material-symbols-outlined text-lg">close</span>
            </button>
        </div>
        <form id="manualPaymentForm" onsubmit="submitManualPayment(event)" class="space-y-4">
            <div>
                <label class="text-xs font-bold text-gray-400 uppercase tracking-wider mb-1.5 block">ยอดเงิน (บาท)</label>
                <input type="number" name="amount" value="<?php echo $order['total_amount']; ?>" step="0.01"
                       class="w-full bg-gray-100 border-none rounded-full px-5 py-3.5 text-sm font-bold focus:ring-2 focus:ring-blue-500 focus:bg-white transition-all outline-none">
            </div>
            <div>
                <label class="text-xs font-bold text-gray-400 uppercase tracking-wider mb-1.5 block">เวลาโอน *</label>
                <input type="datetime-local" name="transfer_time" required
                       class="w-full bg-gray-100 border-none rounded-full px-5 py-3.5 text-sm font-medium focus:ring-2 focus:ring-blue-500 focus:bg-white transition-all outline-none">
            </div>
            <div>
                <label class="text-xs font-bold text-gray-400 uppercase tracking-wider mb-1.5 block">แนบสลิป (ถ้ามี)</label>
                <div class="bg-gray-100 rounded-[20px] p-4 text-center hover:bg-gray-50 transition-colors cursor-pointer" onclick="document.getElementById('slipFileInput').click()">
                    <span class="material-symbols-outlined text-gray-400 text-2xl">image</span>
                    <p class="text-xs text-gray-400 mt-1 font-medium">คลิกเพื่อเลือกไฟล์ / JPG, PNG, PDF</p>
                    <p id="slipFileName" class="text-xs text-blue-600 font-bold mt-1 hidden"></p>
                </div>
                <input type="file" id="slipFileInput" name="slip" accept="image/*,application/pdf" class="hidden"
                       onchange="document.getElementById('slipFileName').textContent = this.files[0]?.name || ''; document.getElementById('slipFileName').classList.toggle('hidden', !this.files[0])">
            </div>
            <div class="flex gap-3 pt-2">
                <button type="button" onclick="document.getElementById('manualPaymentModal').classList.add('hidden')"
                        class="flex-1 py-3 bg-gray-100 hover:bg-gray-200 text-gray-700 rounded-full font-bold text-sm">ยกเลิก</button>
                <button type="submit" class="flex-1 py-3 bg-blue-600 hover:bg-blue-700 text-white rounded-full font-bold text-sm shadow-md shadow-blue-500/20">บันทึก</button>
            </div>
        </form>
    </div>
</div>

<!-- Refund Modal ★ NEW -->
<div id="refundModal" class="fixed inset-0 bg-black/60 hidden z-50 flex items-center justify-center backdrop-blur-sm p-4">
    <div class="bg-white rounded-[32px] p-8 w-full max-w-md shadow-2xl">
        <div class="flex items-center justify-between mb-2">
            <h3 class="text-xl font-black text-gray-900 flex items-center gap-2">
                <span class="material-symbols-outlined text-orange-500">assignment_return</span> สร้างคำขอคืนเงิน
            </h3>
            <button onclick="document.getElementById('refundModal').classList.add('hidden')"
                    class="w-9 h-9 rounded-full bg-gray-100 hover:bg-gray-200 flex items-center justify-center text-gray-500">
                <span class="material-symbols-outlined text-lg">close</span>
            </button>
        </div>
        <p class="text-xs text-gray-400 mb-6">Admin จัดการคำขอคืนเงินแทนลูกค้า — การโอนเงินจริงทำผ่านแอปธนาคาร</p>
        <form id="refundForm" onsubmit="submitRefund(event)" class="space-y-4">
            <div>
                <label class="text-xs font-bold text-gray-400 uppercase tracking-wider mb-1.5 block">ยอดเงินที่คืน (บาท) *</label>
                <input type="number" name="refund_amount" step="0.01" max="<?php echo $order['total_amount']; ?>"
                       placeholder="0.00" required
                       class="w-full bg-gray-100 border-none rounded-full px-5 py-3.5 text-sm font-bold focus:ring-2 focus:ring-orange-400 focus:bg-white transition-all outline-none">
                <p class="text-[10px] text-gray-400 mt-1 ml-2">ยอดรวมออเดอร์: ฿<?php echo number_format($order['total_amount'], 2); ?></p>
            </div>
            <div>
                <label class="text-xs font-bold text-gray-400 uppercase tracking-wider mb-1.5 block">สินค้าที่ขอคืน (ถ้าระบุได้)</label>
                <select name="order_item_id" class="w-full bg-gray-100 border-none rounded-full px-5 py-3.5 text-sm font-medium focus:ring-2 focus:ring-orange-400 focus:bg-white transition-all outline-none">
                    <option value="">— คืนทั้งออเดอร์ —</option>
                    <?php foreach($items as $item): ?>
                    <option value="<?php echo $item['id']; ?>">
                        <?php echo htmlspecialchars(mb_substr($item['product_name'],0,40)); ?> (฿<?php echo number_format($item['seller_earning'],0); ?>)
                    </option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div>
                <label class="text-xs font-bold text-gray-400 uppercase tracking-wider mb-1.5 block">เหตุผลการคืนเงิน *</label>
                <textarea name="reason" rows="3" required placeholder="เช่น สินค้าชำรุด, ไม่ตรงตามที่สั่ง, ลูกค้ายกเลิก..."
                          class="w-full bg-gray-100 border-none rounded-[20px] px-5 py-3.5 text-sm focus:ring-2 focus:ring-orange-400 focus:bg-white transition-all outline-none resize-none"></textarea>
            </div>
            <div class="bg-orange-50 border border-orange-100 rounded-[16px] p-4 text-xs text-orange-700 flex items-start gap-2">
                <span class="material-symbols-outlined text-sm shrink-0 mt-0.5">info</span>
                <span>ระบบจะบันทึกคำขอนี้และแจ้งลูกค้าอัตโนมัติ การโอนเงินจริงต้องดำเนินการผ่านแอปธนาคาร</span>
            </div>
            <div class="flex gap-3 pt-2">
                <button type="button" onclick="document.getElementById('refundModal').classList.add('hidden')"
                        class="flex-1 py-3 bg-gray-100 hover:bg-gray-200 text-gray-700 rounded-full font-bold text-sm">ยกเลิก</button>
                <button type="submit" class="flex-1 py-3 bg-orange-500 hover:bg-orange-600 text-white rounded-full font-bold text-sm shadow-md shadow-orange-500/20">สร้างคำขอ</button>
            </div>
        </form>
    </div>
</div>

<!-- Refund Action Modal ★ NEW (approve/reject/complete) -->
<div id="refundActionModal" class="fixed inset-0 bg-black/60 hidden z-50 flex items-center justify-center backdrop-blur-sm p-4">
    <div class="bg-white rounded-[32px] p-8 w-full max-w-sm shadow-2xl">
        <h3 id="refundActionTitle" class="text-lg font-black text-gray-900 mb-5"></h3>
        <div class="space-y-4">
            <div>
                <label class="text-xs font-bold text-gray-400 uppercase tracking-wider mb-1.5 block">หมายเหตุ (ถ้ามี)</label>
                <textarea id="refundActionNote" rows="3" placeholder="ระบุเหตุผลหรือรายละเอียดเพิ่มเติม..."
                          class="w-full bg-gray-100 border-none rounded-[20px] px-4 py-3 text-sm focus:ring-2 focus:ring-gray-400 outline-none resize-none"></textarea>
            </div>
            <div class="flex gap-3">
                <button onclick="document.getElementById('refundActionModal').classList.add('hidden')"
                        class="flex-1 py-3 bg-gray-100 text-gray-700 rounded-full font-bold text-sm hover:bg-gray-200">ยกเลิก</button>
                <button id="refundActionConfirm" class="flex-1 py-3 rounded-full font-bold text-sm text-white shadow-md">ยืนยัน</button>
            </div>
        </div>
    </div>
</div>

<!-- ★ Easy Slip Verification Modal - Capsule Design -->
<div id="verifySlipModal" class="fixed inset-0 bg-black/60 hidden z-50 flex items-center justify-center backdrop-blur-sm p-4">
    <div class="bg-white rounded-[32px] p-8 w-full max-w-2xl shadow-2xl max-h-[90vh] overflow-y-auto">
        <!-- Header -->
        <div class="flex items-center justify-between mb-6">
            <div>
                <h3 class="text-xl font-black text-gray-900 flex items-center gap-2">
                    <span class="material-symbols-outlined text-blue-600">verified_user</span>
                    ผลการตรวจสอบสลิป
                </h3>
                <p class="text-xs text-gray-400 mt-0.5">ตรวจสอบโดย Easy Slip API</p>
            </div>
            <button onclick="closeVerifySlipModal()"
                    class="w-10 h-10 rounded-full bg-gray-100 hover:bg-gray-200 flex items-center justify-center text-gray-500 transition-colors">
                <span class="material-symbols-outlined text-lg">close</span>
            </button>
        </div>
        
        <!-- Loading State -->
        <div id="verify-loading" class="text-center py-12">
            <div class="inline-block w-12 h-12 border-4 border-blue-200 border-t-blue-600 rounded-full animate-spin mb-4"></div>
            <p class="text-gray-600 font-bold">กำลังตรวจสอบสลิป...</p>
            <p class="text-xs text-gray-400 mt-1">โปรดรอสักครู่</p>
        </div>
        
        <!-- Result Content -->
        <div id="verify-result" class="hidden"></div>
    </div>
</div>

<script src="https://cdn.jsdelivr.net/npm/sweetalert2@11"></script>
<script>
const ORDER_ID = <?php echo (int)$order_id; ?>;

// ── Timeline ─────────────────────────────────────────────────
const colorMap = {
    red:     { dot: 'bg-red-500',     text: 'text-red-600',     bg: 'bg-red-50',     border: 'border-red-100' },
    emerald: { dot: 'bg-emerald-500', text: 'text-emerald-600', bg: 'bg-emerald-50', border: 'border-emerald-100' },
    blue:    { dot: 'bg-blue-500',    text: 'text-blue-600',    bg: 'bg-blue-50',    border: 'border-blue-100' },
    amber:   { dot: 'bg-amber-500',   text: 'text-amber-600',   bg: 'bg-amber-50',   border: 'border-amber-100' },
    orange:  { dot: 'bg-orange-500',  text: 'text-orange-600',  bg: 'bg-orange-50',  border: 'border-orange-100' },
    purple:  { dot: 'bg-purple-500',  text: 'text-purple-600',  bg: 'bg-purple-50',  border: 'border-purple-100' },
    gray:    { dot: 'bg-gray-400',    text: 'text-gray-600',    bg: 'bg-gray-50',    border: 'border-gray-100' },
};

function loadTimeline() {
    fetch(`api.php?action=get_timeline&order_id=${ORDER_ID}`)
    .then(r => r.json())
    .then(data => {
        const container = document.getElementById('timelineContainer');
        if (!data.success || !data.data.length) {
            container.innerHTML = `<div class="flex flex-col items-center py-10 text-gray-300">
                <span class="material-symbols-outlined text-4xl mb-2">timeline</span>
                <p class="text-sm font-bold">ยังไม่มีกิจกรรม</p>
                <p class="text-xs mt-1 text-gray-300">กิจกรรมจะถูกบันทึกอัตโนมัติเมื่อมีการเปลี่ยนแปลง</p>
            </div>`;
            return;
        }

        const count = document.getElementById('timelineCount');
        count.textContent = data.data.length;
        count.classList.remove('hidden');

        let html = '<div class="relative space-y-1">';
        data.data.forEach((e, i) => {
            const c = colorMap[e.color] || colorMap.gray;
            const isLast = i === data.data.length - 1;
            html += `
            <div class="flex gap-4 group">
                <div class="flex flex-col items-center">
                    <div class="w-8 h-8 rounded-full ${c.bg} ${c.border} border flex items-center justify-center shrink-0 shadow-xs group-hover:scale-110 transition-transform">
                        <span class="material-symbols-outlined text-sm ${c.text}">${e.icon}</span>
                    </div>
                    ${!isLast ? `<div class="w-0.5 bg-gray-100 flex-1 my-1 min-h-[20px]"></div>` : ''}
                </div>
                <div class="pb-4 flex-1 min-w-0">
                    <div class="flex items-start justify-between gap-2">
                        <p class="font-bold text-gray-800 text-sm leading-tight">${e.title}</p>
                        <span class="text-[10px] text-gray-400 shrink-0 font-medium">${e.time_ago}</span>
                    </div>
                    ${e.description ? `<p class="text-xs text-gray-500 mt-1 leading-relaxed">${e.description}</p>` : ''}
                    <div class="flex items-center gap-1 mt-1.5">
                        <span class="text-[10px] font-bold text-gray-400">${e.actor_name || 'System'}</span>
                        <span class="text-[10px] text-gray-300">•</span>
                        <span class="text-[10px] text-gray-400">${e.time_fmt}</span>
                    </div>
                </div>
            </div>`;
        });
        html += '</div>';
        container.innerHTML = html;
    });
}

loadTimeline();

// ── Payout ───────────────────────────────────────────────────
function updatePayout(itemId, status) {
    Swal.fire({
        title: 'ยืนยันโอนเงิน?',
        text: 'บันทึกว่าโอนเงินรายการนี้ให้ร้านค้าแล้ว',
        icon: 'question',
        showCancelButton: true,
        confirmButtonColor: '#10b981',
        confirmButtonText: 'ยืนยันการโอน',
        cancelButtonText: 'ยกเลิก'
    }).then(r => { if(r.isConfirmed) postApi({ action: 'update_payout', item_id: itemId, status }); });
}

// ── Status ───────────────────────────────────────────────────
function updateStatusManual() { updateStatusManualValue(document.getElementById('manualStatus').value); }
function updateStatusManualValue(status) { postApi({ action: 'update_status', status, note: 'Manual Override' }); }

// ── Reject Payment ───────────────────────────────────────────
function rejectPayment() {
    Swal.fire({
        title: 'ปฏิเสธยอดเงิน?',
        input: 'text',
        inputPlaceholder: 'เช่น สลิปไม่ชัด, ยอดเงินไม่ครบ',
        icon: 'warning',
        showCancelButton: true,
        confirmButtonColor: '#d33',
        confirmButtonText: 'ยืนยันปฏิเสธ',
        cancelButtonText: 'ยกเลิก',
        inputValidator: v => { if (!v) return 'กรุณาระบุเหตุผล!'; }
    }).then(r => { if(r.isConfirmed) postApi({ action: 'reject_payment', reason: r.value }); });
}

// ── Chat ─────────────────────────────────────────────────────
function loadMessages() {
    fetch(`api.php?action=get_messages&order_id=${ORDER_ID}`)
    .then(r => r.json())
    .then(data => {
        if (!data.success) return;
        const container = document.getElementById('chatContainer');
        if (!data.data.length) {
            container.innerHTML = `<div class="m-auto text-center opacity-40"><span class="material-symbols-outlined text-5xl">chat_bubble_outline</span><p class="font-bold mt-2 text-sm">ยังไม่มีข้อความ</p></div>`;
            return;
        }
        let html = '';
        data.data.forEach(msg => {
            const isAdmin   = msg.sender_type === 'admin';
            const align     = isAdmin ? 'justify-end' : 'justify-start';
            const itemAlign = isAdmin ? 'items-end' : 'items-start';
            const bubble    = isAdmin
                ? 'bg-[#e60000] text-white rounded-t-[20px] rounded-bl-[20px]'
                : 'bg-white text-gray-800 border border-gray-200 rounded-t-[20px] rounded-br-[20px]';
            html += `<div class="flex w-full ${align}">
                <div class="max-w-[70%] ${itemAlign} flex flex-col">
                    <div class="px-5 py-3 text-sm shadow-xs ${bubble}">${msg.message_display}</div>
                    <span class="text-[10px] text-gray-400 mt-1 px-1">${msg.time_fmt}</span>
                </div>
            </div>`;
        });
        if (container.innerHTML !== html) { container.innerHTML = html; container.scrollTop = container.scrollHeight; }
    });
}
function sendMessage(e) {
    e.preventDefault();
    const fd = new FormData(e.target);
    fd.append('action', 'send_message'); fd.append('order_id', ORDER_ID);
    fetch('api.php', { method: 'POST', body: fd })
    .then(r => r.json())
    .then(data => { if(data.success) { e.target.reset(); loadMessages(); } else Swal.fire({icon:'error',title:'Error',text:data.message}); });
}
setInterval(loadMessages, 3000);
loadMessages();

// ── Refund ★ NEW ─────────────────────────────────────────────
function openRefundModal() { document.getElementById('refundModal').classList.remove('hidden'); }

function submitRefund(e) {
    e.preventDefault();
    const fd = new FormData(e.target);
    fd.append('action', 'create_refund'); fd.append('order_id', ORDER_ID);
    fetch('api.php', { method: 'POST', body: fd })
    .then(r => r.json())
    .then(data => {
        document.getElementById('refundModal').classList.add('hidden');
        if(data.success) {
            showSuccessPopup('สร้างคำขอคืนเงินแล้ว');
        } else {
            Swal.fire({ icon: 'error', title: 'ผิดพลาด', text: data.message });
        }
    });
}

let _refundActionId   = null;
let _refundActionType = null;

function updateRefund(refundId, status) {
    _refundActionId   = refundId;
    _refundActionType = status;
    const titles = { approved: '👍 อนุมัติคำขอคืนเงิน', rejected: '❌ ปฏิเสธคำขอคืนเงิน', completed: '💸 ยืนยันคืนเงินให้ลูกค้าแล้ว' };
    const colors = { approved: 'bg-blue-600', rejected: 'bg-red-600', completed: 'bg-emerald-600' };
    document.getElementById('refundActionTitle').textContent = titles[status] || 'ดำเนินการ';
    const btn = document.getElementById('refundActionConfirm');
    btn.className = `flex-1 py-3 rounded-full font-bold text-sm text-white shadow-md ${colors[status] || 'bg-gray-700'}`;
    btn.onclick = confirmRefundAction;
    document.getElementById('refundActionNote').value = '';
    document.getElementById('refundActionModal').classList.remove('hidden');
}

function confirmRefundAction() {
    const note = document.getElementById('refundActionNote').value;
    document.getElementById('refundActionModal').classList.add('hidden');
    const fd = new FormData();
    fd.append('action', 'update_refund');
    fd.append('refund_id', _refundActionId);
    fd.append('order_id', ORDER_ID);
    fd.append('status', _refundActionType);
    fd.append('admin_note', note);
    fetch('api.php', { method: 'POST', body: fd })
    .then(r => r.json())
    .then(data => {
        if(data.success) {
            showSuccessPopup('ดำเนินการสำเร็จ');
        } else {
            Swal.fire({ icon: 'error', title: 'ผิดพลาด', text: data.message });
        }
    });
}

// ── Core API Helper ───────────────────────────────────────────
function postApi(data) {
    const fd = new FormData();
    for (const k in data) fd.append(k, data[k]);
    fd.append('order_id', ORDER_ID);
    fetch('api.php', { method: 'POST', body: fd })
    .then(r => r.json())
    .then(data => {
        if(data.success) {
            showSuccessPopup('อัปเดตสำเร็จ');
        } else {
            Swal.fire({ icon: 'error', title: 'ผิดพลาด', text: data.message });
        }
    });
}

// ── Tracking ─────────────────────────────────────────────────
function saveTracking() {
    const tracking = document.getElementById('trackingInput').value.trim();
    const provider = document.getElementById('providerInput').value;
    if (!tracking) { Swal.fire({ icon: 'warning', title: 'กรุณากรอกเลขพัสดุ', timer: 1500, showConfirmButton: false }); return; }
    postApi({ action: 'update_tracking', provider, tracking });
}

// ── Internal Notes ───────────────────────────────────────────
function loadInternalNotes() {
    fetch('api.php?action=get_internal_notes&order_id=' + ORDER_ID)
    .then(r => r.json())
    .then(data => {
        const container = document.getElementById('internalNotes');
        if (!data.success || !data.notes.length) {
            container.innerHTML = '<p class="text-center text-gray-300 text-xs py-4">ยังไม่มีโน้ต</p>';
            return;
        }
        let html = '';
        data.notes.forEach(n => {
            html += `<div class="bg-gray-50 rounded-xl px-4 py-3 text-sm">
                <div class="flex justify-between items-start gap-2">
                    <p class="text-gray-700">${n.note}</p>
                    <button onclick="deleteNote(${n.id})" class="text-gray-300 hover:text-red-500 transition-colors shrink-0">
                        <span class="material-symbols-outlined text-sm">close</span>
                    </button>
                </div>
                <p class="text-xs text-gray-400 mt-1">${n.admin_name} · ${n.created_fmt}</p>
            </div>`;
        });
        container.innerHTML = html;
    });
}

function addInternalNote(e) {
    e.preventDefault();
    const fd = new FormData(e.target);
    fd.append('action', 'add_internal_note');
    fd.append('order_id', ORDER_ID);
    fetch('api.php', { method: 'POST', body: fd })
    .then(r => r.json())
    .then(data => {
        if (data.success) { e.target.reset(); loadInternalNotes(); }
        else Swal.fire({ icon: 'error', text: data.message });
    });
}

function deleteNote(noteId) {
    const fd = new FormData();
    fd.append('action', 'delete_internal_note');
    fd.append('note_id', noteId);
    fd.append('order_id', ORDER_ID);
    fetch('api.php', { method: 'POST', body: fd })
    .then(r => r.json())
    .then(data => {
        if (data.success) loadInternalNotes();
    });
}

loadInternalNotes();

// ── Modal Helpers ─────────────────────────────────────────────
function openManualPaymentModal() { document.getElementById('manualPaymentModal').classList.remove('hidden'); }
function submitManualPayment(e) { 
    e.preventDefault(); 
    const fd = new FormData(e.target); 
    fd.append('action','manual_payment'); 
    fd.append('order_id',ORDER_ID); 
    fetch('api.php',{method:'POST',body:fd})
        .then(r=>r.json())
        .then(d=>{
            document.getElementById('manualPaymentModal').classList.add('hidden');
            if(d.success) {
                showSuccessPopup('บันทึกการแจ้งโอนแล้ว');
            } else {
                Swal.fire({icon:'error',title:'ผิดพลาด',text:d.message});
            }
        }); 
}
function addShippingLog(e) { 
    e.preventDefault(); 
    const fd = new FormData(e.target);
    fd.append('action','add_shipping_log');
    fd.append('order_id',ORDER_ID);
    fetch('api.php',{method:'POST',body:fd})
        .then(r=>r.json())
        .then(d=>{
            if(d.success) {
                showSuccessPopup('บันทึก Shipping Log แล้ว');
            } else {
                Swal.fire({icon:'error',text:d.message});
            }
        }); 
}
function addNote(e) { 
    e.preventDefault(); 
    const fd = new FormData(e.target);
    fd.append('action','add_note');
    fd.append('order_id',ORDER_ID);
    fetch('api.php',{method:'POST',body:fd})
        .then(r=>r.json())
        .then(d=>{
            if(d.success) {
                showSuccessPopup('บันทึกโน้ตแล้ว');
            } else {
                Swal.fire({icon:'error',text:d.message});
            }
        }); 
}
</script>

<script>
// ── Edit Address ────────────────────────────────────────────────

const SHIPPING_DATA = {
    name:        <?php echo json_encode($order['shipping_name'] ?? ''); ?>,
    phone:       <?php echo json_encode($order['shipping_phone'] ?? ''); ?>,
    house_no:    <?php echo json_encode($order['shipping_house_no'] ?? $order['shipping_address'] ?? ''); ?>,
    subdistrict: <?php echo json_encode($order['shipping_subdistrict'] ?? ''); ?>,
    district:    <?php echo json_encode($order['shipping_district'] ?? ''); ?>,
    province:    <?php echo json_encode($order['shipping_province'] ?? ''); ?>,
    zipcode:     <?php echo json_encode($order['shipping_zipcode'] ?? ''); ?>
};

let _searchTimeout  = null;
let _autocompleteReady = false;

function setupThaiAutocomplete() {
    if (_autocompleteReady) return;
    _autocompleteReady = true;

    const inputEl    = document.getElementById('addr_subdistrict');
    const dropdownEl = document.getElementById('addr_dropdown');

    inputEl.addEventListener('input', function () {
        const q = this.value.trim();
        dropdownEl.innerHTML = '';
        clearTimeout(_searchTimeout);

        if (q.length < 2) { dropdownEl.classList.add('hidden'); return; }

        dropdownEl.innerHTML = '<div class="px-4 py-3 text-xs text-gray-400 flex items-center gap-2"><span class="material-symbols-outlined text-sm animate-spin">progress_activity</span>กำลังค้นหา...</div>';
        dropdownEl.classList.remove('hidden');

        _searchTimeout = setTimeout(() => {
            fetch('address_search.php?q=' + encodeURIComponent(q))
            .then(r => r.json())
            .then(results => {
                dropdownEl.innerHTML = '';

                if (results.error) {
                    dropdownEl.innerHTML = '<div class="px-4 py-3 text-xs text-red-400">' + results.error + '</div>';
                    return;
                }
                if (!results.length) {
                    dropdownEl.innerHTML = '<div class="px-4 py-3 text-xs text-gray-400">ไม่พบผลลัพธ์</div>';
                    return;
                }

                results.forEach(r => {
                    const item = document.createElement('div');
                    item.className = 'px-4 py-2.5 hover:bg-red-50 cursor-pointer border-b border-gray-50 last:border-0 transition-colors';
                    item.innerHTML =
                        '<span class="font-bold text-gray-800 text-sm">' + r.subdistrict + '</span>' +
                        '<span class="text-gray-400 text-xs ml-2">' + r.district + ' · ' + r.province +
                        ' · <span class="font-mono font-bold text-gray-600">' + r.zipcode + '</span></span>';
                    item.addEventListener('mousedown', function (e) {
                        e.preventDefault();
                        inputEl.value = r.subdistrict;
                        document.getElementById('addr_district').value = r.district;
                        document.getElementById('addr_province').value = r.province;
                        document.getElementById('addr_zipcode').value  = r.zipcode;
                        dropdownEl.classList.add('hidden');
                    });
                    dropdownEl.appendChild(item);
                });
            })
            .catch(() => {
                dropdownEl.innerHTML = '<div class="px-4 py-3 text-xs text-red-400">เกิดข้อผิดพลาด</div>';
            });
        }, 250);
    });

    document.addEventListener('click', function (e) {
        const inp = document.getElementById('addr_subdistrict');
        const drp = document.getElementById('addr_dropdown');
        if (inp && drp && !inp.contains(e.target) && !drp.contains(e.target)) {
            drp.classList.add('hidden');
        }
    });
}

function openEditAddressModal() {
    document.getElementById('editShippingName').value  = SHIPPING_DATA.name;
    document.getElementById('editShippingPhone').value = SHIPPING_DATA.phone;
    document.getElementById('editHouseNo').value       = SHIPPING_DATA.house_no;
    document.getElementById('addr_subdistrict').value  = SHIPPING_DATA.subdistrict;
    document.getElementById('addr_district').value     = SHIPPING_DATA.district;
    document.getElementById('addr_province').value     = SHIPPING_DATA.province;
    document.getElementById('addr_zipcode').value      = SHIPPING_DATA.zipcode;
    document.getElementById('editAddressModal').classList.remove('hidden');
    setupThaiAutocomplete();
}

function closeEditAddressModal() {
    document.getElementById('editAddressModal').classList.add('hidden');
    document.getElementById('addr_dropdown').classList.add('hidden');
}

function submitEditAddress(e) {
    e.preventDefault();
    const btn = document.getElementById('editAddressSubmitBtn');
    btn.disabled = true;
    btn.innerHTML = '<span class="material-symbols-outlined text-lg animate-spin">progress_activity</span> กำลังบันทึก...';

    const fd = new FormData(e.target);
    fd.append('action', 'update_shipping_address');
    fd.append('order_id', ORDER_ID);

    fetch('api.php', { method: 'POST', body: fd })
    .then(r => r.json())
    .then(data => {
        btn.disabled = false;
        btn.innerHTML = '<span class="material-symbols-outlined text-lg">save</span> บันทึกที่อยู่ใหม่';
        if (data.success) {
            closeEditAddressModal();
            showSuccessPopup('อัปเดตที่อยู่แล้ว');
        } else {
            Swal.fire({ icon: 'error', title: 'ผิดพลาด', text: data.message });
        }
    })
    .catch(() => {
        btn.disabled = false;
        btn.innerHTML = '<span class="material-symbols-outlined text-lg">save</span> บันทึกที่อยู่ใหม่';
        Swal.fire({ icon: 'error', title: 'เกิดข้อผิดพลาด', text: 'ไม่สามารถเชื่อมต่อได้' });
    });
}

document.getElementById('editAddressModal').addEventListener('click', function (e) {
    if (e.target === this) closeEditAddressModal();
});

// ========================================
//  Easy Slip API Functions
// ========================================

/**
 * เรียก Easy Slip API เพื่อตรวจสอบสลิป
 */
function verifySlipWithEasySlip(orderId) {
    const modal = document.getElementById('verifySlipModal');
    const loading = document.getElementById('verify-loading');
    const result = document.getElementById('verify-result');
    
    modal.classList.remove('hidden');
    loading.classList.remove('hidden');
    result.classList.add('hidden');
    
    // Disable ปุ่ม
    const btn = document.getElementById('verify-slip-btn');
    if (btn) {
        btn.disabled = true;
        btn.innerHTML = '<span class="material-symbols-outlined text-lg animate-spin">sync</span> <span class="hidden sm:inline">กำลังตรวจ...</span>';
    }
    
    // เรียก API
    fetch('api.php', {
        method: 'POST',
        headers: { 'Content-Type': 'application/x-www-form-urlencoded' },
        body: `action=verify_slip&order_id=${orderId}`
    })
    .then(r => r.json())
    .then(data => {
        loading.classList.add('hidden');
        result.classList.remove('hidden');
        
        if (data.success && data.verification) {
            showVerificationResult(data.verification);
            
            // Reload หน้าเพื่อแสดง Badge
            setTimeout(() => {
                location.reload();
            }, 3000);
        } else {
            result.innerHTML = `
                <div class="bg-red-50 border-2 border-red-200 rounded-[24px] p-6 text-center">
                    <span class="material-symbols-outlined text-5xl text-red-500 mb-3 block">error</span>
                    <p class="font-bold text-red-900 mb-2">เกิดข้อผิดพลาด</p>
                    <p class="text-sm text-red-700">${data.message || 'ไม่สามารถตรวจสอบสลิปได้'}</p>
                </div>
            `;
        }
    })
    .catch(err => {
        loading.classList.add('hidden');
        result.classList.remove('hidden');
        result.innerHTML = `
            <div class="bg-red-50 border-2 border-red-200 rounded-[24px] p-6 text-center">
                <span class="material-symbols-outlined text-5xl text-red-500 mb-3 block">wifi_off</span>
                <p class="font-bold text-red-900 mb-2">เชื่อมต่อล้มเหลว</p>
                <p class="text-sm text-red-700">${err.message}</p>
            </div>
        `;
    })
    .finally(() => {
        // Enable ปุ่มกลับ
        if (btn) {
            btn.disabled = false;
            btn.innerHTML = '<span class="material-symbols-outlined text-lg">verified_user</span> <span class="hidden sm:inline">ตรวจสลิป</span>';
        }
    });
}

/**
 * แสดงผลการตรวจสอบใน Modal - Capsule Design
 */
function showVerificationResult(verification) {
    const result = document.getElementById('verify-result');
    
    if (verification.verified) {
        // ✅ ตรวจสอบผ่าน
        const details = verification.details;
        const amountMatch = details.amount_match;
        
        result.innerHTML = `
            <div class="bg-green-50 border-2 border-green-200 rounded-[24px] p-6 mb-4">
                <div class="text-center mb-6">
                    <div class="w-16 h-16 bg-green-100 rounded-full flex items-center justify-center mx-auto mb-4">
                        <span class="material-symbols-outlined text-5xl text-green-600 animate-bounce">verified</span>
                    </div>
                    <p class="font-black text-green-900 text-xl mb-1">✅ สลิปถูกต้อง</p>
                    <p class="text-sm text-green-700">${verification.message}</p>
                </div>
                
                <div class="space-y-3">
                    <div class="bg-white rounded-[20px] p-4 border border-green-100">
                        <p class="text-xs text-gray-500 mb-1">จำนวนเงิน</p>
                        <div class="flex items-center justify-between">
                            <p class="font-black text-2xl text-gray-900">฿${details.amount_formatted}</p>
                            ${amountMatch 
                                ? '<span class="bg-green-600 text-white px-3 py-1.5 rounded-full text-xs font-bold">ตรงกับ Order ✓</span>'
                                : '<span class="bg-orange-600 text-white px-3 py-1.5 rounded-full text-xs font-bold">ไม่ตรงกับ Order ⚠️</span>'
                            }
                        </div>
                    </div>
                    
                    <div class="bg-white rounded-[20px] p-4 border border-green-100">
                        <p class="text-xs text-gray-500 mb-2">ผู้โอนเงิน</p>
                        <div class="space-y-1.5 text-sm">
                            <p><span class="font-bold text-gray-700">ธนาคาร:</span> ${details.sender.bank_name || '-'}</p>
                            <p><span class="font-bold text-gray-700">ชื่อบัญชี:</span> ${details.sender.account_name || '-'}</p>
                            <p><span class="font-bold text-gray-700">เลขบัญชี:</span> <span class="font-mono">${details.sender.account_number || '-'}</span></p>
                        </div>
                    </div>
                    
                    ${details.transfer_date ? `
                    <div class="bg-white rounded-[20px] p-4 border border-green-100">
                        <p class="text-xs text-gray-500 mb-1">วันเวลาที่โอน</p>
                        <p class="font-bold text-gray-900">${details.transfer_date}</p>
                    </div>
                    ` : ''}
                    
                    ${details.trans_ref ? `
                    <div class="bg-white rounded-[20px] p-4 border border-green-100">
                        <p class="text-xs text-gray-500 mb-1">เลขอ้างอิงธนาคาร</p>
                        <p class="font-mono text-xs text-gray-700 break-all">${details.trans_ref}</p>
                    </div>
                    ` : ''}
                </div>
            </div>
            
            <button onclick="closeVerifySlipModal()" 
                    class="w-full bg-green-600 hover:bg-green-700 text-white font-bold py-3.5 rounded-full transition-all shadow-lg active:scale-95">
                เข้าใจแล้ว
            </button>
        `;
    } else {
        // ❌ ตรวจสอบไม่ผ่าน
        const statusIcon = verification.status === 'duplicate' ? 'content_copy' : 'cancel';
        const statusColor = verification.status === 'duplicate' ? 'orange' : 'red';
        
        result.innerHTML = `
            <div class="bg-${statusColor}-50 border-2 border-${statusColor}-200 rounded-[24px] p-6 mb-4">
                <div class="text-center mb-4">
                    <div class="w-16 h-16 bg-${statusColor}-100 rounded-full flex items-center justify-center mx-auto mb-4">
                        <span class="material-symbols-outlined text-5xl text-${statusColor}-600">${statusIcon}</span>
                    </div>
                    <p class="font-black text-${statusColor}-900 text-xl mb-1">${verification.status === 'duplicate' ? '⚠️ สลิปซ้ำ' : '❌ สลิปไม่ถูกต้อง'}</p>
                    <p class="text-sm text-${statusColor}-700">${verification.message}</p>
                </div>
                
                ${verification.details ? `
                <div class="bg-white rounded-[20px] p-4 border border-${statusColor}-100">
                    <p class="text-xs text-gray-500 mb-2">ข้อมูลที่ตรวจพบ</p>
                    ${verification.details.amount ? `<p class="text-sm"><span class="font-bold">จำนวนเงิน:</span> ฿${verification.details.amount}</p>` : ''}
                    ${verification.details.trans_ref ? `<p class="text-sm mt-1"><span class="font-bold">เลขอ้างอิง:</span> ${verification.details.trans_ref}</p>` : ''}
                </div>
                ` : ''}
            </div>
            
            <button onclick="closeVerifySlipModal()" 
                    class="w-full bg-gray-600 hover:bg-gray-700 text-white font-bold py-3.5 rounded-full transition-all active:scale-95">
                ปิด
            </button>
        `;
    }
}

/**
 * ปิด Modal
 */
function closeVerifySlipModal() {
    document.getElementById('verifySlipModal').classList.add('hidden');
}

/**
 * เปิด Modal ดูรายละเอียดการตรวจสอบเดิม
 */
function openVerifyDetailsModal(orderId) {
    // TODO: Implement แสดงประวัติการตรวจสอบทั้งหมด
    alert('Feature: ดูประวัติการตรวจสอบ (Coming Soon)');
}

// ========================================
// SUCCESS POPUP (ตามที่ตกลงกันไว้)
// ========================================
function showSuccessPopup(message = 'บันทึกสำเร็จ') {
    document.getElementById('successMessage').textContent = message;
    document.getElementById('successModal').classList.remove('hidden');
}

function continueEditing() {
    document.getElementById('successModal').classList.add('hidden');
    // อยู่หน้านี้ต่อ - reload เพื่อ refresh data
    location.reload();
}

function goToList() {
    window.location.href = 'index.php';
}
</script>

<!-- Success Modal (ตามที่ตกลงกันไว้) -->
<div id="successModal" class="fixed inset-0 bg-black/50 flex items-center justify-center z-[9999] hidden">
    <div class="bg-white rounded-3xl p-8 max-w-sm w-full mx-4 text-center shadow-2xl">
        <div class="w-20 h-20 bg-green-100 rounded-full flex items-center justify-center mx-auto mb-4">
            <span class="material-symbols-outlined text-5xl text-green-600">check_circle</span>
        </div>
        <h3 class="text-xl font-bold text-gray-800 mb-2">สำเร็จ!</h3>
        <p id="successMessage" class="text-sm text-gray-500 text-center mb-6">บันทึกเรียบร้อยแล้ว</p>
        <div class="flex gap-3">
            <button onclick="continueEditing()" class="flex-1 bg-gray-100 hover:bg-gray-200 text-gray-700 py-3 rounded-full font-bold text-sm transition-all flex items-center justify-center gap-2">
                <span class="material-symbols-outlined text-base">edit</span> แก้ไขต่อ
            </button>
            <button onclick="goToList()" class="flex-1 bg-[#e60000] hover:bg-red-700 text-white py-3 rounded-full font-bold text-sm transition-all flex items-center justify-center gap-2">
                <span class="material-symbols-outlined text-base">list</span> ไปหน้ารายการ
            </button>
        </div>
    </div>
</div>

<?php require_once '../../includes/footer.php'; ?>