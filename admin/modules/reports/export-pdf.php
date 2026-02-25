<?php
// PATH: admin/modules/reports/export-pdf.php
// Generates print-friendly HTML report that can be saved as PDF
session_start();
require_once '../../../config/database.php';
if (!isset($_SESSION['admin_id'])) { header("Location: ../../login.php"); exit(); }

$type = $_GET['type'] ?? 'overview';
$preset = $_GET['preset'] ?? 'month';
$dateFrom = $_GET['date_from'] ?? null;
$dateTo = $_GET['date_to'] ?? null;

function getDateRange($preset, $dateFrom = null, $dateTo = null) {
    if ($dateFrom && $dateTo) return [$dateFrom, $dateTo, 'custom'];
    $today = date('Y-m-d');
    switch ($preset) {
        case 'today':   return [$today, $today, 'today'];
        case 'week':    return [date('Y-m-d', strtotime('monday this week')), $today, 'week'];
        case 'month':   return [date('Y-m-01'), date('Y-m-t'), 'month'];
        case 'quarter':
            $q = ceil(date('n') / 3);
            $qs = date('Y') . '-' . str_pad(($q-1)*3+1, 2, '0', STR_PAD_LEFT) . '-01';
            return [$qs, date('Y-m-d', strtotime($qs . ' +3 months -1 day')), 'quarter'];
        case 'year':    return [date('Y-01-01'), date('Y-12-31'), 'year'];
        default:        return [date('Y-m-01'), date('Y-m-t'), 'month'];
    }
}

[$from, $to, $presetLabel] = getDateRange($preset, $dateFrom, $dateTo);

function fmt($n) { return '฿' . number_format(floatval($n), 0, '.', ','); }
function fmtN($n) { return number_format(intval($n), 0, '.', ','); }

$titles = [
    'overview' => 'รายงานภาพรวม',
    'sales' => 'รายงานยอดขาย',
    'orders' => 'รายงานคำสั่งซื้อ',
    'sellers' => 'รายงานร้านค้า',
    'finance' => 'รายงานการเงิน',
    'products' => 'รายงานสินค้า',
    'customers' => 'รายงานลูกค้า',
    'geo' => 'รายงานพื้นที่จัดส่ง',
    'devices' => 'รายงานอุปกรณ์ลูกค้า'
];

$title = $titles[$type] ?? 'รายงาน';
$periodText = date('d/m/Y', strtotime($from)) . ' - ' . date('d/m/Y', strtotime($to));

// Fetch data based on type
$data = [];
try {
    if ($type === 'overview') {
        $q = $pdo->prepare("SELECT COALESCE(SUM(total_amount),0) revenue, COUNT(*) orders, SUM(CASE WHEN status='completed' THEN 1 ELSE 0 END) completed FROM orders WHERE DATE(created_at) BETWEEN ? AND ?");
        $q->execute([$from, $to]); 
        $data['summary'] = $q->fetch(PDO::FETCH_ASSOC);
        
        $topP = $pdo->prepare("SELECT p.name, SUM(oi.quantity) sold, SUM(oi.price*oi.quantity) revenue FROM order_items oi JOIN orders o ON oi.order_id=o.id JOIN products p ON oi.product_id=p.id WHERE DATE(o.created_at) BETWEEN ? AND ? AND o.status='completed' GROUP BY p.id ORDER BY revenue DESC LIMIT 10");
        $topP->execute([$from, $to]);
        $data['top_products'] = $topP->fetchAll(PDO::FETCH_ASSOC);
        
        $topS = $pdo->prepare("SELECT COALESCE(u.shop_name, u.name) shop, SUM(oi.seller_earning) earned, COUNT(DISTINCT o.id) orders FROM order_items oi JOIN orders o ON oi.order_id=o.id JOIN users u ON oi.seller_id=u.id WHERE DATE(o.created_at) BETWEEN ? AND ? AND o.status='completed' GROUP BY u.id ORDER BY earned DESC LIMIT 10");
        $topS->execute([$from, $to]);
        $data['top_sellers'] = $topS->fetchAll(PDO::FETCH_ASSOC);
    }
    
    if ($type === 'sales') {
        $q = $pdo->prepare("SELECT COALESCE(SUM(total_amount),0) revenue, COUNT(*) orders FROM orders WHERE DATE(created_at) BETWEEN ? AND ? AND status IN ('completed','shipping','paid')");
        $q->execute([$from, $to]); 
        $data['summary'] = $q->fetch(PDO::FETCH_ASSOC);
        
        $cat = $pdo->prepare("SELECT COALESCE(c.name_th,'ไม่ระบุ') category, SUM(oi.price*oi.quantity) revenue FROM order_items oi JOIN orders o ON oi.order_id=o.id JOIN products p ON oi.product_id=p.id LEFT JOIN categories c ON p.category_id=c.id WHERE DATE(o.created_at) BETWEEN ? AND ? AND o.status='completed' GROUP BY c.id ORDER BY revenue DESC LIMIT 10");
        $cat->execute([$from, $to]);
        $data['categories'] = $cat->fetchAll(PDO::FETCH_ASSOC);
    }
    
    if ($type === 'orders') {
        $q = $pdo->prepare("SELECT COUNT(*) total, SUM(CASE WHEN status='completed' THEN 1 ELSE 0 END) completed, SUM(CASE WHEN status='cancelled' THEN 1 ELSE 0 END) cancelled, SUM(CASE WHEN status='shipping' THEN 1 ELSE 0 END) shipping FROM orders WHERE DATE(created_at) BETWEEN ? AND ?");
        $q->execute([$from, $to]); 
        $data['summary'] = $q->fetch(PDO::FETCH_ASSOC);
    }
    
    if ($type === 'products') {
        $data['summary'] = [
            'total' => $pdo->query("SELECT COUNT(*) FROM products WHERE status='active'")->fetchColumn(),
            'sold' => $pdo->prepare("SELECT COALESCE(SUM(oi.quantity),0) FROM order_items oi JOIN orders o ON oi.order_id=o.id WHERE DATE(o.created_at) BETWEEN '$from' AND '$to' AND o.status='completed'")->fetchColumn()
        ];
        
        $top = $pdo->prepare("SELECT p.name, SUM(oi.quantity) sold, SUM(oi.price*oi.quantity) revenue FROM order_items oi JOIN orders o ON oi.order_id=o.id JOIN products p ON oi.product_id=p.id WHERE DATE(o.created_at) BETWEEN ? AND ? AND o.status='completed' GROUP BY p.id ORDER BY sold DESC LIMIT 10");
        $top->execute([$from, $to]);
        $data['top_products'] = $top->fetchAll(PDO::FETCH_ASSOC);
    }
    
    if ($type === 'customers') {
        $data['summary'] = [
            'total' => $pdo->query("SELECT COUNT(*) FROM users WHERE role != 'admin'")->fetchColumn(),
            'new' => $pdo->prepare("SELECT COUNT(*) FROM users WHERE role != 'admin' AND DATE(created_at) BETWEEN '$from' AND '$to'")->fetchColumn()
        ];
        
        $top = $pdo->query("SELECT u.name, u.email, COUNT(o.id) orders, SUM(o.total_amount) ltv FROM users u JOIN orders o ON o.user_id=u.id WHERE o.status='completed' GROUP BY u.id ORDER BY ltv DESC LIMIT 10");
        $data['top_customers'] = $top->fetchAll(PDO::FETCH_ASSOC);
    }

    if ($type === 'devices') {
        $baseWhere = "login_type = 'user' AND DATE(created_at) BETWEEN ? AND ?";
        $kpiQ = $pdo->prepare("SELECT COUNT(*) total_logins, COUNT(DISTINCT user_id) unique_users FROM login_logs WHERE $baseWhere");
        $kpiQ->execute([$from, $to]);
        $data['summary'] = $kpiQ->fetch(PDO::FETCH_ASSOC);
        $topB = $pdo->prepare("SELECT COALESCE(browser,'ไม่ระบุ') name, COUNT(*) cnt FROM login_logs WHERE $baseWhere GROUP BY browser ORDER BY cnt DESC LIMIT 10");
        $topB->execute([$from, $to]);
        $data['browsers'] = $topB->fetchAll(PDO::FETCH_ASSOC);
        $topP = $pdo->prepare("SELECT COALESCE(platform,'ไม่ระบุ') name, COUNT(*) cnt FROM login_logs WHERE $baseWhere GROUP BY platform ORDER BY cnt DESC LIMIT 10");
        $topP->execute([$from, $to]);
        $data['platforms'] = $topP->fetchAll(PDO::FETCH_ASSOC);
        $methodLabels = ['form'=>'ฟอร์ม','google'=>'Google','line'=>'LINE'];
        $topM = $pdo->prepare("SELECT COALESCE(login_method,'form') name, COUNT(*) cnt FROM login_logs WHERE $baseWhere GROUP BY login_method ORDER BY cnt DESC");
        $topM->execute([$from, $to]);
        $data['methods'] = $topM->fetchAll(PDO::FETCH_ASSOC);
        foreach ($data['methods'] as &$m) { $m['label'] = $methodLabels[$m['name']] ?? $m['name']; }
    }
    
} catch (Exception $e) {
    $data['error'] = $e->getMessage();
}
?>
<!DOCTYPE html>
<html lang="th">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title><?= $title ?> - GP.Parts</title>
    <style>
        * { margin: 0; padding: 0; box-sizing: border-box; }
        body { font-family: 'Sarabun', 'Segoe UI', Tahoma, sans-serif; font-size: 12px; color: #333; padding: 20px; }
        
        .header { text-align: center; margin-bottom: 30px; padding-bottom: 20px; border-bottom: 2px solid #e60000; }
        .header img { height: 40px; margin-bottom: 10px; }
        .header h1 { font-size: 24px; font-weight: 900; color: #1f2937; margin-bottom: 5px; }
        .header .period { color: #6b7280; font-size: 14px; }
        .header .generated { color: #9ca3af; font-size: 11px; margin-top: 5px; }
        
        .section { margin-bottom: 25px; }
        .section-title { font-size: 14px; font-weight: 700; color: #1f2937; margin-bottom: 12px; padding-bottom: 8px; border-bottom: 1px solid #e5e7eb; }
        
        .kpi-grid { display: grid; grid-template-columns: repeat(4, 1fr); gap: 15px; margin-bottom: 25px; }
        .kpi-card { background: #f9fafb; border-radius: 10px; padding: 15px; text-align: center; }
        .kpi-card.primary { background: #e60000; color: white; }
        .kpi-card .value { font-size: 20px; font-weight: 900; }
        .kpi-card .label { font-size: 11px; color: #6b7280; margin-top: 4px; }
        .kpi-card.primary .label { color: rgba(255,255,255,0.7); }
        
        table { width: 100%; border-collapse: collapse; font-size: 11px; }
        table th { background: #f3f4f6; padding: 10px 12px; text-align: left; font-weight: 600; color: #374151; border-bottom: 2px solid #e5e7eb; }
        table td { padding: 10px 12px; border-bottom: 1px solid #e5e7eb; }
        table tr:nth-child(even) { background: #f9fafb; }
        table tr:hover { background: #f3f4f6; }
        .text-right { text-align: right; }
        .font-bold { font-weight: 700; }
        .text-red { color: #e60000; }
        
        .footer { margin-top: 30px; padding-top: 15px; border-top: 1px solid #e5e7eb; text-align: center; color: #9ca3af; font-size: 10px; }
        
        .print-btn { position: fixed; top: 20px; right: 20px; background: #e60000; color: white; border: none; padding: 12px 24px; border-radius: 50px; font-weight: 700; cursor: pointer; font-size: 13px; display: flex; align-items: center; gap: 8px; box-shadow: 0 4px 12px rgba(230,0,0,0.3); }
        .print-btn:hover { background: #c00; }
        
        @media print {
            .print-btn { display: none; }
            body { padding: 0; }
            .header { page-break-inside: avoid; }
            table { page-break-inside: auto; }
            tr { page-break-inside: avoid; page-break-after: auto; }
        }
    </style>
    <link href="https://fonts.googleapis.com/css2?family=Sarabun:wght@400;600;700;900&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="https://fonts.googleapis.com/css2?family=Material+Symbols+Outlined:opsz,wght,FILL,GRAD@24,400,0,0" />
</head>
<body>

<button class="print-btn" onclick="window.print()">
    <span class="material-symbols-outlined">print</span> พิมพ์ / Save PDF
</button>

<div class="header">
    <h1>GP.Parts - <?= $title ?></h1>
    <div class="period">ช่วงเวลา: <?= $periodText ?></div>
    <div class="generated">สร้างเมื่อ: <?= date('d/m/Y H:i:s') ?></div>
</div>

<?php if ($type === 'overview'): ?>
<div class="kpi-grid">
    <div class="kpi-card primary">
        <div class="value"><?= fmt($data['summary']['revenue'] ?? 0) ?></div>
        <div class="label">รายได้รวม</div>
    </div>
    <div class="kpi-card">
        <div class="value"><?= fmtN($data['summary']['orders'] ?? 0) ?></div>
        <div class="label">คำสั่งซื้อ</div>
    </div>
    <div class="kpi-card">
        <div class="value"><?= fmtN($data['summary']['completed'] ?? 0) ?></div>
        <div class="label">สำเร็จ</div>
    </div>
    <div class="kpi-card">
        <div class="value"><?php $t = intval($data['summary']['orders'] ?? 0); $c = intval($data['summary']['completed'] ?? 0); echo $t > 0 ? round($c/$t*100, 1) : 0; ?>%</div>
        <div class="label">Completion Rate</div>
    </div>
</div>

<div class="section">
    <div class="section-title">Top 10 สินค้าขายดี</div>
    <table>
        <thead><tr><th>#</th><th>ชื่อสินค้า</th><th class="text-right">ขายได้ (ชิ้น)</th><th class="text-right">รายได้</th></tr></thead>
        <tbody>
        <?php foreach (($data['top_products'] ?? []) as $i => $p): ?>
        <tr>
            <td class="font-bold"><?= $i + 1 ?></td>
            <td><?= htmlspecialchars($p['name']) ?></td>
            <td class="text-right"><?= fmtN($p['sold']) ?></td>
            <td class="text-right font-bold text-red"><?= fmt($p['revenue']) ?></td>
        </tr>
        <?php endforeach; ?>
        <?php if (empty($data['top_products'])): ?>
        <tr><td colspan="4" style="text-align:center;color:#9ca3af;padding:20px;">ไม่มีข้อมูล</td></tr>
        <?php endif; ?>
        </tbody>
    </table>
</div>

<div class="section">
    <div class="section-title">Top 10 ร้านค้า</div>
    <table>
        <thead><tr><th>#</th><th>ร้านค้า</th><th class="text-right">Orders</th><th class="text-right">ยอดรับ</th></tr></thead>
        <tbody>
        <?php foreach (($data['top_sellers'] ?? []) as $i => $s): ?>
        <tr>
            <td class="font-bold"><?= $i + 1 ?></td>
            <td><?= htmlspecialchars($s['shop']) ?></td>
            <td class="text-right"><?= fmtN($s['orders']) ?></td>
            <td class="text-right font-bold text-red"><?= fmt($s['earned']) ?></td>
        </tr>
        <?php endforeach; ?>
        <?php if (empty($data['top_sellers'])): ?>
        <tr><td colspan="4" style="text-align:center;color:#9ca3af;padding:20px;">ไม่มีข้อมูล</td></tr>
        <?php endif; ?>
        </tbody>
    </table>
</div>
<?php endif; ?>

<?php if ($type === 'sales'): ?>
<div class="kpi-grid">
    <div class="kpi-card primary">
        <div class="value"><?= fmt($data['summary']['revenue'] ?? 0) ?></div>
        <div class="label">รายได้รวม</div>
    </div>
    <div class="kpi-card">
        <div class="value"><?= fmtN($data['summary']['orders'] ?? 0) ?></div>
        <div class="label">จำนวน Orders</div>
    </div>
    <div class="kpi-card">
        <div class="value"><?php $r = floatval($data['summary']['revenue'] ?? 0); $o = intval($data['summary']['orders'] ?? 0); echo $o > 0 ? fmt($r/$o) : '฿0'; ?></div>
        <div class="label">Avg Order Value</div>
    </div>
</div>

<div class="section">
    <div class="section-title">ยอดขายตามหมวดหมู่</div>
    <table>
        <thead><tr><th>#</th><th>หมวดหมู่</th><th class="text-right">รายได้</th></tr></thead>
        <tbody>
        <?php foreach (($data['categories'] ?? []) as $i => $c): ?>
        <tr>
            <td class="font-bold"><?= $i + 1 ?></td>
            <td><?= htmlspecialchars($c['category']) ?></td>
            <td class="text-right font-bold text-red"><?= fmt($c['revenue']) ?></td>
        </tr>
        <?php endforeach; ?>
        </tbody>
    </table>
</div>
<?php endif; ?>

<?php if ($type === 'orders'): ?>
<div class="kpi-grid">
    <div class="kpi-card primary">
        <div class="value"><?= fmtN($data['summary']['total'] ?? 0) ?></div>
        <div class="label">Orders ทั้งหมด</div>
    </div>
    <div class="kpi-card">
        <div class="value"><?= fmtN($data['summary']['completed'] ?? 0) ?></div>
        <div class="label">สำเร็จ</div>
    </div>
    <div class="kpi-card">
        <div class="value"><?= fmtN($data['summary']['shipping'] ?? 0) ?></div>
        <div class="label">กำลังจัดส่ง</div>
    </div>
    <div class="kpi-card">
        <div class="value"><?= fmtN($data['summary']['cancelled'] ?? 0) ?></div>
        <div class="label">ยกเลิก</div>
    </div>
</div>
<?php endif; ?>

<?php if ($type === 'products'): ?>
<div class="kpi-grid">
    <div class="kpi-card primary">
        <div class="value"><?= fmtN($data['summary']['total'] ?? 0) ?></div>
        <div class="label">สินค้าทั้งหมด</div>
    </div>
    <div class="kpi-card">
        <div class="value"><?= fmtN($data['summary']['sold'] ?? 0) ?></div>
        <div class="label">ขายได้ (ชิ้น)</div>
    </div>
</div>

<div class="section">
    <div class="section-title">Top 10 สินค้าขายดี</div>
    <table>
        <thead><tr><th>#</th><th>ชื่อสินค้า</th><th class="text-right">ขายได้</th><th class="text-right">รายได้</th></tr></thead>
        <tbody>
        <?php foreach (($data['top_products'] ?? []) as $i => $p): ?>
        <tr>
            <td class="font-bold"><?= $i + 1 ?></td>
            <td><?= htmlspecialchars($p['name']) ?></td>
            <td class="text-right"><?= fmtN($p['sold']) ?></td>
            <td class="text-right font-bold text-red"><?= fmt($p['revenue']) ?></td>
        </tr>
        <?php endforeach; ?>
        </tbody>
    </table>
</div>
<?php endif; ?>

<?php if ($type === 'customers'): ?>
<div class="kpi-grid">
    <div class="kpi-card primary">
        <div class="value"><?= fmtN($data['summary']['total'] ?? 0) ?></div>
        <div class="label">ลูกค้าทั้งหมด</div>
    </div>
    <div class="kpi-card">
        <div class="value"><?= fmtN($data['summary']['new'] ?? 0) ?></div>
        <div class="label">ลูกค้าใหม่</div>
    </div>
</div>

<div class="section">
    <div class="section-title">Top 10 ลูกค้า (LTV)</div>
    <table>
        <thead><tr><th>#</th><th>ชื่อ</th><th>อีเมล</th><th class="text-right">Orders</th><th class="text-right">LTV</th></tr></thead>
        <tbody>
        <?php foreach (($data['top_customers'] ?? []) as $i => $c): ?>
        <tr>
            <td class="font-bold"><?= $i + 1 ?></td>
            <td><?= htmlspecialchars($c['name']) ?></td>
            <td><?= htmlspecialchars($c['email']) ?></td>
            <td class="text-right"><?= fmtN($c['orders']) ?></td>
            <td class="text-right font-bold text-red"><?= fmt($c['ltv']) ?></td>
        </tr>
        <?php endforeach; ?>
        </tbody>
    </table>
</div>
<?php endif; ?>

<?php if ($type === 'devices'): ?>
<div class="kpi-grid">
    <div class="kpi-card primary">
        <div class="value"><?= fmtN($data['summary']['total_logins'] ?? 0) ?></div>
        <div class="label">ครั้งที่ Login (ลูกค้า)</div>
    </div>
    <div class="kpi-card">
        <div class="value"><?= fmtN($data['summary']['unique_users'] ?? 0) ?></div>
        <div class="label">User ไม่ซ้ำ</div>
    </div>
</div>

<div class="section">
    <div class="section-title">เบราว์เซอร์</div>
    <table>
        <thead><tr><th>#</th><th>เบราว์เซอร์</th><th class="text-right">จำนวน</th></tr></thead>
        <tbody>
        <?php foreach (($data['browsers'] ?? []) as $i => $b): ?>
        <tr>
            <td class="font-bold"><?= $i + 1 ?></td>
            <td><?= htmlspecialchars($b['name']) ?></td>
            <td class="text-right"><?= fmtN($b['cnt']) ?></td>
        </tr>
        <?php endforeach; ?>
        <?php if (empty($data['browsers'])): ?>
        <tr><td colspan="3" style="text-align:center;color:#9ca3af;padding:20px;">ไม่มีข้อมูล</td></tr>
        <?php endif; ?>
        </tbody>
    </table>
</div>

<div class="section">
    <div class="section-title">แพลตฟอร์ม (OS)</div>
    <table>
        <thead><tr><th>#</th><th>แพลตฟอร์ม</th><th class="text-right">จำนวน</th></tr></thead>
        <tbody>
        <?php foreach (($data['platforms'] ?? []) as $i => $p): ?>
        <tr>
            <td class="font-bold"><?= $i + 1 ?></td>
            <td><?= htmlspecialchars($p['name']) ?></td>
            <td class="text-right"><?= fmtN($p['cnt']) ?></td>
        </tr>
        <?php endforeach; ?>
        <?php if (empty($data['platforms'])): ?>
        <tr><td colspan="3" style="text-align:center;color:#9ca3af;padding:20px;">ไม่มีข้อมูล</td></tr>
        <?php endif; ?>
        </tbody>
    </table>
</div>

<div class="section">
    <div class="section-title">วิธีเข้าสู่ระบบ</div>
    <table>
        <thead><tr><th>#</th><th>วิธีเข้า</th><th class="text-right">จำนวน</th></tr></thead>
        <tbody>
        <?php foreach (($data['methods'] ?? []) as $i => $m): ?>
        <tr>
            <td class="font-bold"><?= $i + 1 ?></td>
            <td><?= htmlspecialchars($m['label'] ?? $m['name']) ?></td>
            <td class="text-right"><?= fmtN($m['cnt']) ?></td>
        </tr>
        <?php endforeach; ?>
        <?php if (empty($data['methods'])): ?>
        <tr><td colspan="3" style="text-align:center;color:#9ca3af;padding:20px;">ไม่มีข้อมูล</td></tr>
        <?php endif; ?>
        </tbody>
    </table>
</div>
<?php endif; ?>

<div class="footer">
    <p>GP.Parts Admin System | <?= date('d/m/Y H:i:s') ?></p>
    <p>เอกสารนี้สร้างโดยอัตโนมัติจากระบบ</p>
</div>

</body>
</html>
