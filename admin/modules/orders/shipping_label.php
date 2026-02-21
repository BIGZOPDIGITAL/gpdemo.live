<?php
// PATH: admin/modules/orders/shipping_label.php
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
$stmt = $pdo->prepare("SELECT * FROM orders WHERE id IN ($placeholders)");
$stmt->execute($order_ids);
$orders = $stmt->fetchAll(PDO::FETCH_ASSOC);

if (empty($orders)) exit('Orders not found');

// Dynamic sender info from settings
try {
    $st = $pdo->query("SELECT setting_key, setting_value FROM settings");
    $cfg = $st->fetchAll(PDO::FETCH_KEY_PAIR);
} catch(Exception $e) { $cfg = []; }

$sender_name    = $cfg['site_name']       ?? 'GP.Parts';
$sender_address = $cfg['contact_address'] ?? 'กรุงเทพมหานคร';
$sender_phone   = $cfg['contact_phone']   ?? '';
$logo_file      = $cfg['site_logo']       ?? '';
$logo_url       = $logo_file ? '../../../assets/uploads/settings/' . $logo_file : '';
?>
<!DOCTYPE html>
<html lang="th">
<head>
<meta charset="UTF-8">
<title>Shipping Labels (<?php echo count($orders); ?>)</title>
<link href="https://fonts.googleapis.com/css2?family=Kanit:wght@300;500;700;900&display=swap" rel="stylesheet">
<style>
* { box-sizing: border-box; margin: 0; padding: 0; }
body { font-family: 'Kanit', sans-serif; background: #f0f0f0; padding: 10mm; }
.label-wrap { width: 100mm; background: #fff; padding: 6mm; display: flex; flex-direction: column; gap: 4mm; border: 1px solid #ccc; margin-bottom: 10mm; page-break-after: always; }
.label-wrap:last-child { page-break-after: auto; }
.header { display: flex; justify-content: space-between; align-items: center; border-bottom: 2.5px solid #111; padding-bottom: 4mm; }
.brand { display: flex; align-items: center; gap: 6px; }
.brand img { height: 28px; object-fit: contain; }
.brand-name { font-size: 16px; font-weight: 900; color: #111; }
.order-no { text-align: right; }
.order-no .label-sm { font-size: 7px; font-weight: 700; text-transform: uppercase; color: #888; }
.order-no .num { font-size: 18px; font-weight: 900; color: #e60000; }
.box { border: 1.5px solid #111; border-radius: 8px; padding: 4mm; }
.box.dashed { border-style: dashed; border-color: #888; }
.lbl { font-size: 7px; font-weight: 700; text-transform: uppercase; color: #888; letter-spacing: .05em; margin-bottom: 2px; }
.val-lg { font-size: 16px; font-weight: 700; line-height: 1.3; color: #111; }
.val-sm { font-size: 11px; font-weight: 500; color: #333; margin-top: 2px; }
.tel { font-size: 13px; font-weight: 700; margin-top: 3px; color: #111; }
.footer-row { display: flex; justify-content: space-between; align-items: flex-end; border-top: 1px solid #eee; padding-top: 3mm; }
.cod-box .lbl2 { font-size: 7px; font-weight: 700; text-transform: uppercase; color: #888; }
.cod-box .cod-val { font-size: 13px; font-weight: 900; color: #111; }
.footer-note { font-size: 7px; color: #aaa; text-align: center; margin-top: 2mm; }
.print-btn { position: fixed; top: 20px; right: 20px; background: #e60000; color: #fff; border: none; padding: 12px 24px; border-radius: 8px; font-weight: 700; cursor: pointer; font-family: inherit; }
.print-btn:hover { background: #c00; }
@media print {
    body { background: #fff; padding: 0; }
    .label-wrap { border: none; margin: 0; }
    .print-btn { display: none; }
    @page { size: 100mm 150mm; margin: 0; }
}
</style>
</head>
<body>
<button class="print-btn" onclick="window.print()">🖨️ พิมพ์ทั้งหมด (<?php echo count($orders); ?>)</button>

<?php foreach($orders as $order): ?>
<div class="label-wrap">
    <div class="header">
        <div class="brand">
            <?php if($logo_url): ?>
            <img src="<?php echo htmlspecialchars($logo_url); ?>" alt="logo">
            <?php else: ?>
            <span class="brand-name"><?php echo htmlspecialchars($sender_name); ?></span>
            <?php endif; ?>
        </div>
        <div class="order-no">
            <div class="label-sm">Order No.</div>
            <div class="num">#<?php echo htmlspecialchars($order['order_number']); ?></div>
            <div class="label-sm"><?php echo date('d/m/Y', strtotime($order['created_at'])); ?></div>
        </div>
    </div>

    <div class="box">
        <div class="lbl">ผู้รับ (To)</div>
        <div class="val-lg"><?php echo htmlspecialchars($order['shipping_name']); ?></div>
        <div class="val-sm"><?php echo nl2br(htmlspecialchars($order['shipping_address'])); ?></div>
        <div class="tel">☎ <?php echo htmlspecialchars($order['shipping_phone']); ?></div>
    </div>

    <div class="box dashed">
        <div class="lbl">ผู้ส่ง (From)</div>
        <div class="val-lg" style="font-size:13px"><?php echo htmlspecialchars($sender_name); ?></div>
        <div class="val-sm"><?php echo nl2br(htmlspecialchars($sender_address)); ?></div>
        <?php if($sender_phone): ?>
        <div class="tel" style="font-size:11px">☎ <?php echo htmlspecialchars($sender_phone); ?></div>
        <?php endif; ?>
    </div>

    <div class="footer-row">
        <div class="cod-box">
            <div class="cod-val lbl2">COD Amount</div>
            <div class="cod-val">NON-COD</div>
            <?php if(!empty($order['tracking_number'])): ?>
            <div class="lbl" style="margin-top:4px">Tracking</div>
            <div class="val-sm" style="font-weight:700"><?php echo htmlspecialchars($order['tracking_number']); ?></div>
            <?php endif; ?>
        </div>
        <img src="https://api.qrserver.com/v1/create-qr-code/?size=160x160&data=<?php echo urlencode($order['order_number']); ?>" style="width:72px;height:72px;">
    </div>

    <div class="footer-note">Generated by <?php echo htmlspecialchars($sender_name); ?> Admin System</div>
</div>
<?php endforeach; ?>
</body>
</html>
