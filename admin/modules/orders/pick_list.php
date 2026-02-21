<?php
// PATH: admin/modules/orders/pick_list.php
session_start();
require_once '../../../config/database.php';

if (!isset($_SESSION['admin_id'])) { exit('Unauthorized'); }

// Support single ID or multiple IDs
$order_ids = [];
if (!empty($_GET['ids'])) {
    $order_ids = array_map('intval', explode(',', $_GET['ids']));
} elseif (!empty($_GET['id'])) {
    $order_ids = [(int)$_GET['id']];
}

if (empty($order_ids)) exit('No orders specified');

// Fetch all orders
$placeholders = implode(',', array_fill(0, count($order_ids), '?'));
$stmt_o = $pdo->prepare("SELECT * FROM orders WHERE id IN ($placeholders)");
$stmt_o->execute($order_ids);
$orders = $stmt_o->fetchAll(PDO::FETCH_ASSOC);

if (empty($orders)) exit('Orders not found');

// Status mapping
$status_map = [
    'pending_payment'    => 'รอชำระเงิน',
    'pending_slip_check' => 'รอตรวจสลิป',
    'paid'               => 'ชำระเงินแล้ว',
    'shipping'           => 'กำลังจัดส่ง',
    'completed'          => 'เสร็จสิ้น',
    'cancelled'          => 'ยกเลิก'
];

// Sender info
try {
    $st = $pdo->query("SELECT setting_key, setting_value FROM settings");
    $cfg = $st->fetchAll(PDO::FETCH_KEY_PAIR);
} catch(Exception $e) { $cfg = []; }
$site_name = $cfg['site_name'] ?? 'GP.Parts';
?>
<!DOCTYPE html>
<html lang="th">
<head>
<meta charset="UTF-8">
<title>Pick List (<?php echo count($orders); ?> Orders)</title>
<link href="https://fonts.googleapis.com/css2?family=Kanit:wght@300;500;700;900&display=swap" rel="stylesheet">
<link rel="stylesheet" href="https://fonts.googleapis.com/css2?family=Material+Symbols+Outlined:opsz,wght,FILL,GRAD@20,400,0,0" />
<style>
* { box-sizing: border-box; }
body { font-family: 'Kanit', sans-serif; padding: 20px 28px; color: #111; background: #fff; }
.order-section { page-break-after: always; margin-bottom: 40px; }
.order-section:last-child { page-break-after: auto; }
.header { display: flex; justify-content: space-between; align-items: flex-start; margin-bottom: 20px; padding-bottom: 14px; border-bottom: 2px solid #111; }
.header h1 { font-size: 22px; font-weight: 900; margin: 0; }
.header .sub { font-size: 12px; color: #888; margin-top: 4px; }
.order-badge { text-align: right; }
.order-badge .num { font-size: 22px; font-weight: 900; color: #e60000; }
.order-badge .date { font-size: 11px; color: #888; margin-top: 2px; }
table { width: 100%; border-collapse: collapse; margin-top: 4px; }
thead tr { background: #f5f5f5; }
th { padding: 10px 12px; text-align: left; font-size: 10px; font-weight: 700; text-transform: uppercase; letter-spacing: .06em; color: #666; border-bottom: 1.5px solid #ddd; }
td { padding: 14px 12px; vertical-align: middle; border-bottom: 1px solid #f0f0f0; }
.img-thumb { width: 48px; height: 48px; object-fit: cover; border-radius: 8px; border: 1px solid #e8e8e8; background: #f5f5f5; display: block; }
.img-placeholder { width: 48px; height: 48px; border-radius: 8px; background: #f0f0f0; display: flex; align-items: center; justify-content: center; color: #ccc; font-size: 18px; border: 1px solid #e8e8e8; }
.prod-name { font-weight: 700; font-size: 14px; color: #111; }
.prod-sku  { font-size: 10px; color: #aaa; margin-top: 2px; }
.shop-name { font-size: 12px; color: #555; }
.qty-box { font-size: 18px; font-weight: 900; border: 2px solid #111; border-radius: 8px; padding: 4px 12px; display: inline-block; text-align: center; min-width: 50px; }
.checkbox-col { text-align: center; }
.check-circle { width: 20px; height: 20px; border: 2px solid #ccc; border-radius: 50%; display: inline-block; }
.sign-row { margin-top: 30px; border-top: 2px dashed #ddd; padding-top: 16px; display: flex; justify-content: space-between; }
.sign-box { text-align: center; width: 160px; }
.sign-line { border-top: 1.5px solid #999; margin-top: 30px; }
.sign-label { font-size: 10px; color: #777; margin-top: 4px; }
.summary-bar { background: #f9f9f9; border: 1px solid #eee; border-radius: 10px; padding: 10px 16px; margin-top: 14px; display: flex; gap: 24px; }
.summary-bar .item { font-size: 11px; color: #666; }
.summary-bar .item span { font-weight: 900; color: #111; font-size: 14px; display: block; }
.loc-badge { display: inline-flex; align-items: center; background: #f3f4f6; color: #374151; padding: 2px 8px; border-radius: 9999px; font-size: 10px; font-weight: 600; margin-top: 4px; }
.loc-badge span { margin-right: 3px; font-size: 12px; }
.loc-badge-empty { display: inline-flex; align-items: center; background: #f1f5f9; color: #94a3b8; padding: 2px 8px; border-radius: 9999px; font-size: 10px; margin-top: 4px; }
.status-badge { color: #e60000; font-weight: 900; }
.print-btn { position: fixed; top: 20px; right: 20px; background: #e60000; color: #fff; border: none; padding: 12px 24px; border-radius: 8px; font-weight: 700; cursor: pointer; font-family: inherit; z-index: 100; }
.print-btn:hover { background: #c00; }
@media print {
    @page { size: A4; margin: 12mm; }
    .print-btn { display: none !important; }
    .loc-badge, .loc-badge-empty, .status-badge { -webkit-print-color-adjust: exact; print-color-adjust: exact; }
}
</style>
</head>
<body>
<button class="print-btn" onclick="window.print()">🖨️ พิมพ์ทั้งหมด (<?php echo count($orders); ?>)</button>

<?php foreach($orders as $order): 
    $raw_status = strtolower(trim($order['status'] ?? ''));
    $display_status = $status_map[$raw_status] ?? strtoupper($order['status']);
    
    // Fetch Items for this order
    $sql = "SELECT oi.*, p.name as product_name, p.images, u.shop_name, u.name as seller_name,
                   wl.zone, wl.shelf, wl.bin
            FROM order_items oi
            LEFT JOIN products p ON oi.product_id = p.id
            LEFT JOIN users u    ON oi.seller_id  = u.id
            LEFT JOIN warehouse_locations wl ON p.warehouse_location_id = wl.id
            WHERE oi.order_id = ?";
    $stmt = $pdo->prepare($sql);
    $stmt->execute([$order['id']]);
    $items = $stmt->fetchAll();
?>
<div class="order-section">
    <div class="header">
        <div>
            <h1>ใบรายการจัดของ (Pick List)</h1>
            <div class="sub"><?php echo htmlspecialchars($site_name); ?> — พิมพ์: <?php echo date('d/m/Y H:i'); ?></div>
        </div>
        <div class="order-badge">
            <div class="num">#<?php echo htmlspecialchars($order['order_number']); ?></div>
            <div class="date">วันที่สั่ง: <?php echo date('d/m/Y H:i', strtotime($order['created_at'])); ?></div>
            <div class="date">ผู้รับ: <strong><?php echo htmlspecialchars($order['shipping_name']); ?></strong></div>
        </div>
    </div>

    <div class="summary-bar">
        <div class="item"><span><?php echo count($items); ?></span>รายการ</div>
        <div class="item"><span><?php echo array_sum(array_column($items,'quantity')); ?></span>ชิ้นรวม</div>
        <div class="item"><span>฿<?php echo number_format($order['total_amount']); ?></span>ยอดรวม</div>
        <div class="item"><span class="status-badge"><?php echo $display_status; ?></span>สถานะ</div>
    </div>

    <table>
        <thead>
            <tr>
                <th width="5%">✓</th>
                <th width="9%">รูป</th>
                <th width="46%">สินค้า / ตำแหน่ง</th>
                <th width="20%">ร้านค้า</th>
                <th width="20%" style="text-align:center">จำนวน</th>
            </tr>
        </thead>
        <tbody>
            <?php foreach($items as $item):
                $imgs  = json_decode($item['images'] ?? '[]', true);
                $thumb = (!empty($imgs)) ? (strpos($imgs[0],'http')===0 ? $imgs[0] : '../../../'.$imgs[0]) : null;
            ?>
            <tr>
                <td class="checkbox-col"><div class="check-circle"></div></td>
                <td>
                    <?php if($thumb): ?>
                    <img src="<?php echo htmlspecialchars($thumb); ?>" class="img-thumb" onerror="this.style.display='none'">
                    <?php else: ?>
                    <div class="img-placeholder">📦</div>
                    <?php endif; ?>
                </td>
                <td>
                    <div class="prod-name"><?php echo htmlspecialchars($item['product_name']); ?></div>
                    <div class="prod-sku">SKU: P-<?php echo str_pad($item['product_id'],5,'0',STR_PAD_LEFT); ?></div>
                    <?php if(!empty($item['zone']) || !empty($item['shelf']) || !empty($item['bin'])): ?>
                        <div class="loc-badge">
                            <span class="material-symbols-outlined">warehouse</span>
                            <?php echo htmlspecialchars($item['zone']); ?>/<?php echo htmlspecialchars($item['shelf']); ?>/<?php echo htmlspecialchars($item['bin']); ?>
                        </div>
                    <?php else: ?>
                        <div class="loc-badge-empty">ไม่ระบุตำแหน่ง</div>
                    <?php endif; ?>
                </td>
                <td class="shop-name"><?php echo htmlspecialchars($item['shop_name'] ?: $item['seller_name'] ?: '-'); ?></td>
                <td style="text-align:center"><div class="qty-box">x<?php echo $item['quantity']; ?></div></td>
            </tr>
            <?php endforeach; ?>
        </tbody>
    </table>

    <div class="sign-row">
        <div class="sign-box"><div class="sign-line"></div><div class="sign-label">ผู้เบิกสินค้า</div></div>
        <div class="sign-box"><div class="sign-line"></div><div class="sign-label">ผู้ตรวจสอบ</div></div>
        <div class="sign-box"><div class="sign-line"></div><div class="sign-label">ผู้อนุมัติ</div></div>
    </div>
</div>
<?php endforeach; ?>
</body>
</html>
