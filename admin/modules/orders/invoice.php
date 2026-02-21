<?php
// GP.Parts Admin - Invoice Printable
session_start();
require_once '../../../config/database.php';
require_once '../../includes/functions.php';

if (!isset($_SESSION['admin_id'])) { die("Access Denied"); }

$order_id = (int)($_GET['id'] ?? 0);
$stmt = $pdo->prepare("SELECT o.*, u.name as customer_name, u.email, u.phone, u.address
                       FROM orders o LEFT JOIN users u ON o.user_id = u.id WHERE o.id = ?");
$stmt->execute([$order_id]);
$order = $stmt->fetch();
if (!$order) die("Order not found");

$stmt_items = $pdo->prepare("SELECT oi.*, p.name as product_name FROM order_items oi
                             LEFT JOIN products p ON oi.product_id = p.id WHERE oi.order_id = ?");
$stmt_items->execute([$order_id]);
$items = $stmt_items->fetchAll();

// Dynamic settings
try {
    $st = $pdo->query("SELECT setting_key, setting_value FROM settings");
    $cfg = $st->fetchAll(PDO::FETCH_KEY_PAIR);
} catch(Exception $e) { $cfg = []; }

$site_name    = $cfg['site_name']       ?? 'GP.Parts';
$site_address = $cfg['contact_address'] ?? '';
$site_phone   = $cfg['contact_phone']   ?? '';
$site_email   = $cfg['contact_email']   ?? '';
$tax_id       = $cfg['tax_id']          ?? '';
$logo_file    = $cfg['site_logo']       ?? '';
$logo_url     = $logo_file ? '../../../assets/uploads/settings/' . $logo_file : '';

// Calculations
$subtotal     = array_sum(array_map(fn($i) => $i['price'] * $i['quantity'], $items));
$shipping_fee = (float)($order['shipping_fee'] ?? 0);
$discount     = (float)($order['discount_amount'] ?? 0);
$grand_total  = (float)$order['total_amount'];

// สร้าง shipping address จากฟิลด์แยก (ถ้ามี)
$shipping_address_display = '';
if (!empty($order['shipping_house_no']) || !empty($order['shipping_province'])) {
    $addr_parts = [];
    if (!empty($order['shipping_house_no'])) {
        $addr_parts[] = $order['shipping_house_no'];
    }
    
    if (!empty($order['shipping_subdistrict'])) {
        $prefix = ($order['shipping_province'] === 'กรุงเทพมหานคร') ? 'แขวง' : 'ต.';
        $sub = (mb_strpos($order['shipping_subdistrict'], $prefix) === 0) 
            ? $order['shipping_subdistrict'] 
            : $prefix . $order['shipping_subdistrict'];
        $addr_parts[] = $sub;
    }
    
    if (!empty($order['shipping_district'])) {
        $prefix = ($order['shipping_province'] === 'กรุงเทพมหานคร') ? 'เขต' : 'อ.';
        $dist = (mb_strpos($order['shipping_district'], $prefix) === 0) 
            ? $order['shipping_district'] 
            : $prefix . $order['shipping_district'];
        $addr_parts[] = $dist;
    }
    
    if (!empty($order['shipping_province'])) {
        $addr_parts[] = $order['shipping_province'];
    }
    
    if (!empty($order['shipping_zipcode'])) {
        $addr_parts[] = $order['shipping_zipcode'];
    }
    
    $shipping_address_display = implode(' ', $addr_parts);
} else {
    // ถ้าไม่มีฟิลด์แยก ใช้ shipping_address โดยตรง
    $shipping_address_display = $order['shipping_address'] ?? '';
}
?>
<!DOCTYPE html>
<html lang="th">
<head>
<meta charset="UTF-8">
<title>Invoice #<?php echo htmlspecialchars($order['order_number']); ?></title>
<script src="https://cdn.tailwindcss.com"></script>
<link href="https://fonts.googleapis.com/css2?family=Sarabun:wght@300;400;600;700;800&display=swap" rel="stylesheet">
<style>
body { font-family: 'Sarabun', sans-serif; -webkit-print-color-adjust: exact; print-color-adjust: exact; }
@media print { .no-print { display: none !important; } @page { size: A4; margin: 12mm; } }
.accent { color: #e60000; }
.accent-bg { background-color: #e60000; }
</style>
</head>
<body class="bg-gray-100 p-6 print:p-0 print:bg-white">

<!-- Print/Close Buttons -->
<div class="fixed bottom-8 right-8 no-print flex gap-2 z-10">
    <button onclick="window.print()"
            class="bg-[#e60000] text-white px-6 py-3 rounded-full font-bold shadow-lg hover:scale-105 transition-transform flex items-center gap-2 text-sm">
        <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M17 17h2a2 2 0 002-2v-4a2 2 0 00-2-2H5a2 2 0 00-2 2v4a2 2 0 002 2h2m2 4h6a2 2 0 002-2v-4a2 2 0 00-2-2H9a2 2 0 00-2 2v4a2 2 0 002 2zm8-12V5a2 2 0 00-2-2H9a2 2 0 00-2 2v4h10z"></path></svg>
        พิมพ์ใบเสร็จ
    </button>
    <button onclick="window.close()"
            class="bg-gray-800 text-white px-5 py-3 rounded-full font-bold shadow-lg hover:scale-105 transition-transform text-sm">ปิดหน้าต่าง</button>
</div>

<div class="max-w-[210mm] mx-auto bg-white shadow-xl print:shadow-none min-h-[297mm] flex flex-col">

    <!-- Header stripe -->
    <div class="accent-bg h-2 rounded-t-none"></div>

    <div class="p-10 flex-1">

        <!-- Top: brand + invoice info -->
        <div class="flex justify-between items-start mb-8">
            <div>
                <?php if($logo_url): ?>
                <img src="<?php echo htmlspecialchars($logo_url); ?>" alt="logo" class="h-12 mb-2 object-contain">
                <?php else: ?>
                <h2 class="text-2xl font-black accent"><?php echo htmlspecialchars(strtoupper($site_name)); ?></h2>
                <?php endif; ?>
                <?php if($site_address): ?>
                <p class="text-gray-500 text-xs mt-1 leading-relaxed max-w-[200px]"><?php echo nl2br(htmlspecialchars($site_address)); ?></p>
                <?php endif; ?>
                <div class="flex flex-col gap-0.5 mt-2">
                    <?php if($site_phone): ?><p class="text-gray-500 text-xs">โทร: <?php echo htmlspecialchars($site_phone); ?></p><?php endif; ?>
                    <?php if($site_email): ?><p class="text-gray-500 text-xs">อีเมล: <?php echo htmlspecialchars($site_email); ?></p><?php endif; ?>
                    <?php if($tax_id):    ?><p class="text-gray-500 text-xs">Tax ID: <?php echo htmlspecialchars($tax_id); ?></p><?php endif; ?>
                </div>
            </div>
            <div class="text-right">
                <h1 class="text-4xl font-black text-gray-800 tracking-tight">INVOICE</h1>
                <p class="text-gray-400 text-xs mt-1">ใบเสร็จรับเงิน / ใบกำกับภาษีอย่างย่อ</p>
                <div class="mt-4 space-y-1.5 text-sm">
                    <div class="flex justify-end items-center gap-4">
                        <span class="text-gray-400 text-xs uppercase font-bold">เลขที่ใบเสร็จ</span>
                        <span class="font-black text-gray-900">#<?php echo htmlspecialchars($order['order_number']); ?></span>
                    </div>
                    <div class="flex justify-end items-center gap-4">
                        <span class="text-gray-400 text-xs uppercase font-bold">วันที่</span>
                        <span class="font-medium text-gray-700"><?php echo date('d/m/Y', strtotime($order['created_at'])); ?></span>
                    </div>
                    <?php if ($order['status'] !== 'pending_slip_check'): ?>
                    <div class="flex justify-end items-center gap-4">
                        <span class="text-gray-400 text-xs uppercase font-bold">สถานะ</span>
                        <span class="font-black text-xs border-2 border-gray-800 text-gray-800 px-3 py-0.5 rounded uppercase tracking-wide"><?php echo htmlspecialchars($order['status']); ?></span>
                    </div>
                    <?php endif; ?>
                </div>
            </div>
        </div>

        <hr class="border-gray-100 mb-8">

        <!-- Bill To -->
        <div class="flex justify-between mb-8 gap-8">
            <div class="flex-1">
                <p class="text-[10px] font-black text-gray-400 uppercase tracking-widest mb-2">ลูกค้า (Bill To)</p>
                <p class="font-bold text-base text-gray-900"><?php echo htmlspecialchars($order['customer_name'] ?: $order['shipping_name']); ?></p>
                <p class="text-gray-500 text-sm leading-relaxed mt-1"><?php echo nl2br(htmlspecialchars($shipping_address_display)); ?></p>
                <p class="text-gray-500 text-sm mt-1">โทร: <?php echo htmlspecialchars($order['shipping_phone'] ?: $order['phone'] ?? ''); ?></p>
                <?php if(!empty($order['email'])): ?>
                <p class="text-gray-500 text-xs mt-0.5"><?php echo htmlspecialchars($order['email']); ?></p>
                <?php endif; ?>
            </div>
            <?php if(!empty($order['tracking_number'])): ?>
            <div class="text-right">
                <p class="text-[10px] font-black text-gray-400 uppercase tracking-widest mb-2">ข้อมูลจัดส่ง</p>
                <p class="text-sm font-bold text-gray-700"><?php echo htmlspecialchars($order['shipping_provider'] ?? ''); ?></p>
                <p class="text-sm text-gray-500 font-mono"><?php echo htmlspecialchars($order['tracking_number']); ?></p>
            </div>
            <?php endif; ?>
        </div>

        <!-- Items Table -->
        <table class="w-full mb-0 border-collapse">
            <thead>
                <tr class="border-y border-gray-100">
                    <th class="py-3 pl-4 text-[10px] font-black text-gray-400 uppercase tracking-wider text-left">รายการสินค้า</th>
                    <th class="py-3 text-center text-[10px] font-black text-gray-400 uppercase tracking-wider">จำนวน</th>
                    <th class="py-3 text-right text-[10px] font-black text-gray-400 uppercase tracking-wider">ราคา/หน่วย</th>
                    <th class="py-3 pr-4 text-right text-[10px] font-black text-gray-400 uppercase tracking-wider">รวม</th>
                </tr>
            </thead>
            <tbody class="divide-y divide-gray-50">
                <?php foreach($items as $item): ?>
                <tr>
                    <td class="py-3.5 pl-4">
                        <p class="font-bold text-sm text-gray-800"><?php echo htmlspecialchars($item['product_name']); ?></p>
                        <p class="text-[10px] text-gray-400 mt-0.5">รหัส: P-<?php echo str_pad($item['product_id'],5,'0',STR_PAD_LEFT); ?></p>
                    </td>
                    <td class="py-3.5 text-center text-sm text-gray-700">x<?php echo $item['quantity']; ?></td>
                    <td class="py-3.5 text-right text-sm text-gray-700">฿<?php echo number_format($item['price'],2); ?></td>
                    <td class="py-3.5 pr-4 text-right font-bold text-sm text-gray-900">฿<?php echo number_format($item['price']*$item['quantity'],2); ?></td>
                </tr>
                <?php endforeach; ?>
            </tbody>
        </table>

        <!-- Totals -->
        <div class="flex justify-end mt-4 mb-12">
            <div class="w-64 border border-gray-100 rounded-2xl overflow-hidden">
                <div class="px-5 py-3 flex justify-between text-sm border-b border-gray-50">
                    <span class="text-gray-500">รวมสินค้า</span>
                    <span class="font-bold">฿<?php echo number_format($subtotal,2); ?></span>
                </div>
                <?php if($shipping_fee > 0): ?>
                <div class="px-5 py-3 flex justify-between text-sm border-b border-gray-50">
                    <span class="text-gray-500">ค่าจัดส่ง</span>
                    <span class="font-bold">฿<?php echo number_format($shipping_fee,2); ?></span>
                </div>
                <?php endif; ?>
                <?php if($discount > 0): ?>
                <div class="px-5 py-3 flex justify-between text-sm border-b border-gray-50">
                    <span class="text-gray-500">ส่วนลด</span>
                    <span class="font-bold text-red-500">-฿<?php echo number_format($discount,2); ?></span>
                </div>
                <?php endif; ?>
                <div class="px-5 py-4 flex justify-between items-center bg-gray-50">
                    <span class="font-bold text-gray-800">ยอดสุทธิ</span>
                    <span class="text-2xl font-black accent">฿<?php echo number_format($grand_total,2); ?></span>
                </div>
            </div>
        </div>

        <!-- Footer note -->
        <div class="border-t border-gray-100 pt-6 text-center text-xs text-gray-400 space-y-1">
            <p class="font-bold">ขอบคุณที่ใช้บริการ <?php echo htmlspecialchars($site_name); ?></p>
            <p>หากสินค้ามีปัญหา กรุณาติดต่อภายใน 7 วัน พร้อมใบเสร็จนี้</p>
        </div>
    </div>

    <div class="accent-bg h-1"></div>
</div>

</body>
</html>