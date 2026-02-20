<?php
// path/filename: GPFF/invoice.php

/**
 * GP.Parts - Customer Invoice (Print Friendly)
 */

session_start();
require_once 'config/config.php';
require_once 'config/database.php';
require_once 'includes/functions.php';

// Check Login
if (!isset($_SESSION['user_id'])) { die("Access Denied"); }
$user_id = $_SESSION['user_id'];
$order_id = $_GET['id'] ?? 0;

// Fetch Order
$stmt = $pdo->prepare("SELECT * FROM orders WHERE id = ? AND user_id = ?");
$stmt->execute([$order_id, $user_id]);
$order = $stmt->fetch(PDO::FETCH_ASSOC);

if (!$order) { die("Order not found."); }

// Fetch Items
$stmt_items = $pdo->prepare("
    SELECT oi.*, p.name as product_name, p.condition_type 
    FROM order_items oi 
    JOIN products p ON oi.product_id = p.id 
    WHERE oi.order_id = ?
");
$stmt_items->execute([$order_id]);
$items = $stmt_items->fetchAll(PDO::FETCH_ASSOC);

// Fetch Site Settings
$settings = [];
$keys = ['site_name', 'site_logo', 'contact_address', 'contact_phone', 'contact_email'];
foreach ($keys as $k) {
    $s = $pdo->prepare("SELECT setting_value FROM settings WHERE setting_key = ?");
    $s->execute([$k]);
    $settings[$k] = $s->fetchColumn();
}

// Logo Path
$logo_path = 'assets/uploads/settings/' . ($settings['site_logo'] ?? 'logo.png');
// ถ้าไม่มีไฟล์จริง ให้ใช้ Text แทน
$has_logo = file_exists($logo_path) && !empty($settings['site_logo']);

?>
<!DOCTYPE html>
<html lang="th">
<head>
    <meta charset="UTF-8">
    <title>Invoice #<?php echo $order['order_number']; ?></title>
    <link href="https://fonts.googleapis.com/css2?family=Sarabun:wght@400;700&display=swap" rel="stylesheet">
    <script src="https://cdn.tailwindcss.com"></script>
    <style>
        body { font-family: 'Sarabun', sans-serif; background: #eee; }
        .page {
            background: white;
            width: 210mm; min-height: 297mm;
            margin: 20px auto; padding: 15mm;
            box-shadow: 0 0 10px rgba(0,0,0,0.1);
            position: relative;
        }
        @media print {
            body { background: white; margin: 0; }
            .page { margin: 0; box-shadow: none; border: none; width: 100%; height: auto; padding: 0; }
            .no-print { display: none !important; }
        }
        .table-invoice th { background-color: #f3f4f6; text-transform: uppercase; font-size: 0.75rem; letter-spacing: 0.05em; }
    </style>
</head>
<body>

    <div class="no-print fixed top-0 left-0 w-full bg-gray-900 text-white p-3 flex justify-between items-center shadow-md z-50">
        <div class="font-bold pl-4">ใบเสร็จรับเงิน (Invoice)</div>
        <div class="flex gap-2 pr-4">
            <button onclick="window.close()" class="px-4 py-1.5 bg-gray-700 hover:bg-gray-600 rounded text-sm">ปิด</button>
            <button onclick="window.print()" class="px-4 py-1.5 bg-blue-600 hover:bg-blue-500 rounded text-sm font-bold flex items-center gap-2">
                <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M17 17h2a2 2 0 002-2v-4a2 2 0 00-2-2H5a2 2 0 00-2 2v4a2 2 0 002 2h2m2 4h6a2 2 0 002-2v-4a2 2 0 00-2-2H9a2 2 0 00-2 2v4a2 2 0 002 2zm8-12V5a2 2 0 00-2-2H9a2 2 0 00-2 2v4h10z"></path></svg>
                พิมพ์
            </button>
        </div>
    </div>

    <div class="page flex flex-col pt-10">
        
        <div class="flex justify-between items-start border-b border-gray-200 pb-6 mb-6">
            <div class="flex items-start gap-4">
                <?php if($has_logo): ?>
                    <img src="<?php echo $logo_path; ?>" class="h-16 w-auto object-contain">
                <?php else: ?>
                    <div class="text-3xl font-black italic text-gray-800"><?php echo htmlspecialchars($settings['site_name']); ?></div>
                <?php endif; ?>
                
                <div class="text-sm text-gray-600 ml-2">
                    <p class="font-bold text-gray-900 text-lg"><?php echo htmlspecialchars($settings['site_name']); ?></p>
                    <p class="whitespace-pre-line"><?php echo htmlspecialchars($settings['contact_address']); ?></p>
                    <p>โทร: <?php echo htmlspecialchars($settings['contact_phone']); ?></p>
                    <p>อีเมล: <?php echo htmlspecialchars($settings['contact_email']); ?></p>
                </div>
            </div>
            
            <div class="text-right">
                <h1 class="text-3xl font-bold text-gray-800 uppercase tracking-widest text-[#e60000]">Invoice</h1>
                <p class="text-sm text-gray-500 mt-1">#<?php echo $order['order_number']; ?></p>
                
                <div class="mt-4 text-sm">
                    <div class="flex justify-end gap-4">
                        <span class="text-gray-500 font-bold">วันที่สั่งซื้อ:</span>
                        <span><?php echo date('d/m/Y', strtotime($order['created_at'])); ?></span>
                    </div>
                    <div class="flex justify-end gap-4 mt-1">
                        <span class="text-gray-500 font-bold">สถานะ:</span>
                        <span class="uppercase font-bold text-green-600"><?php echo $order['status']; ?></span>
                    </div>
                </div>
            </div>
        </div>

        <div class="mb-8">
            <p class="text-xs font-bold text-gray-400 uppercase mb-2">ที่อยู่จัดส่ง (Ship To):</p>
            <div class="text-sm text-gray-800">
                <p class="font-bold text-lg"><?php echo htmlspecialchars($order['shipping_name']); ?></p>
                <p class="mt-1"><?php echo nl2br(htmlspecialchars($order['shipping_address'])); ?></p>
                <p class="mt-1">โทร: <?php echo htmlspecialchars($order['shipping_phone']); ?></p>
            </div>
        </div>

        <table class="w-full text-left table-invoice mb-8">
            <thead>
                <tr>
                    <th class="py-3 pl-2 w-16 text-center">#</th>
                    <th class="py-3">รายการสินค้า (Description)</th>
                    <th class="py-3 text-center w-24">สภาพ</th>
                    <th class="py-3 text-right w-24">ราคาต่อหน่วย</th>
                    <th class="py-3 text-center w-16">จำนวน</th>
                    <th class="py-3 text-right w-32 pr-2">รวมเงิน</th>
                </tr>
            </thead>
            <tbody class="text-sm border-t border-b border-gray-200">
                <?php foreach($items as $idx => $item): ?>
                <tr class="border-b border-gray-100 last:border-0">
                    <td class="py-3 text-center text-gray-500"><?php echo $idx+1; ?></td>
                    <td class="py-3 font-bold text-gray-800">
                        <?php echo htmlspecialchars($item['product_name']); ?>
                    </td>
                    <td class="py-3 text-center text-gray-500 capitalize"><?php echo $item['condition_type']; ?></td>
                    <td class="py-3 text-right"><?php echo number_format($item['price'], 2); ?></td>
                    <td class="py-3 text-center"><?php echo $item['quantity']; ?></td>
                    <td class="py-3 text-right pr-2 font-bold"><?php echo number_format($item['price'] * $item['quantity'], 2); ?></td>
                </tr>
                <?php endforeach; ?>
            </tbody>
        </table>

        <div class="flex justify-end mb-12">
            <div class="w-64">
                <div class="flex justify-between py-2 text-sm text-gray-600">
                    <span>รวมเป็นเงิน</span>
                    <span><?php echo number_format($order['total_amount'], 2); ?></span>
                </div>
                <div class="flex justify-between py-2 text-sm text-gray-600 border-b border-gray-200">
                    <span>ค่าจัดส่ง</span>
                    <span>0.00</span>
                </div>
                <div class="flex justify-between py-4 text-lg font-bold text-gray-900">
                    <span>ยอดสุทธิ (Total)</span>
                    <span class="text-[#e60000]"><?php echo number_format($order['total_amount'], 2); ?> บาท</span>
                </div>
            </div>
        </div>

        <div class="mt-auto border-t border-gray-200 pt-6 text-center text-xs text-gray-400">
            <p>ขอบคุณที่ใช้บริการ <?php echo htmlspecialchars($settings['site_name']); ?></p>
            <p class="mt-1">หากมีข้อสงสัยเกี่ยวกับรายการนี้ โปรดติดต่อเราที่ <?php echo htmlspecialchars($settings['contact_email']); ?></p>
        </div>

    </div>
</body>
</html>