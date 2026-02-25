<?php
// PATH: admin/modules/reports/api.php
session_start();
// Suppress ALL PHP warnings from polluting JSON output
ini_set('display_errors', 0);
error_reporting(0);
ob_start(); // Buffer output - prevents stray whitespace/notices

require_once '../../../config/database.php';
require_once '../../includes/security.php';

// Clean any buffered output before sending JSON
ob_clean();
set_json_headers();

if (!isset($_SESSION['admin_id'])) {
    echo json_encode(['success'=>false,'message'=>'Unauthorized']); exit();
}

// Security: Rate Limiting (60 requests/min)
rate_limit($pdo, 'reports_api');

// Security: CSRF Check for write operations
csrf_check();

$action = $_REQUEST['action'] ?? '';

function getDateRange() {
    $preset = $_GET['preset'] ?? 'month';
    $df = $_GET['date_from'] ?? null;
    $dt = $_GET['date_to']   ?? null;
    if ($df && $dt) return [$df, $dt, 'custom'];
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
function prevPeriod($f, $t) {
    $d = (strtotime($t) - strtotime($f)) / 86400 + 1;
    return [date('Y-m-d', strtotime($f) - $d*86400), date('Y-m-d', strtotime($f) - 86400)];
}
function pct($n, $p) {
    if (!$p || $p == 0) return $n > 0 ? 100 : 0;
    return round(($n - $p) / abs($p) * 100, 1);
}
function chartFmt($days) {
    if ($days <= 31) return ['%d/%m', '%d/%m/%Y'];
    if ($days <= 92) return ['W%u', '%u/%Y'];
    return ['%m/%Y', '%m/%Y'];
}

try {

// ─────────────────────────────────────────
// OVERVIEW
// ─────────────────────────────────────────
if ($action === 'overview') {
    [$from,$to,$preset] = getDateRange();
    [$pf,$pt] = prevPeriod($from,$to);
    $days = (strtotime($to)-strtotime($from))/86400+1;
    [$lbl,$grp] = chartFmt($days);

    $c = $pdo->prepare("SELECT COALESCE(SUM(total_amount),0) rev, COUNT(*) orders, COALESCE(AVG(total_amount),0) avg_order, SUM(CASE WHEN status='completed' THEN 1 ELSE 0 END) as completed, SUM(CASE WHEN status='cancelled' THEN 1 ELSE 0 END) as cancelled FROM orders WHERE DATE(created_at) BETWEEN ? AND ?");
    $c->execute([$from,$to]); $cur = $c->fetch(PDO::FETCH_ASSOC);

    $pq = $pdo->prepare("SELECT COALESCE(SUM(total_amount),0) rev, COUNT(*) orders FROM orders WHERE DATE(created_at) BETWEEN ? AND ?");
    $pq->execute([$pf,$pt]); $prv = $pq->fetch(PDO::FETCH_ASSOC);

    $comm = $pdo->prepare("SELECT COALESCE(SUM(oi.commission_fee),0) FROM order_items oi JOIN orders o ON oi.order_id=o.id WHERE DATE(o.created_at) BETWEEN ? AND ?");
    $comm->execute([$from,$to]); $commission = (float)$comm->fetchColumn();

    $uq = $pdo->prepare("SELECT COUNT(*) FROM users WHERE role != 'admin' AND DATE(created_at) BETWEEN ? AND ?");
    $uq->execute([$from,$to]); $new_users = (int)$uq->fetchColumn();

    $chart = $pdo->prepare("SELECT DATE_FORMAT(created_at,?) lbl, COALESCE(SUM(total_amount),0) revenue, COUNT(*) orders FROM orders WHERE DATE(created_at) BETWEEN ? AND ? GROUP BY DATE_FORMAT(created_at,?) ORDER BY MIN(created_at)");
    $chart->execute([$lbl,$from,$to,$grp]);

    $topP = $pdo->prepare("SELECT p.name, COUNT(oi.id) sold, COALESCE(SUM(oi.price*oi.quantity),0) revenue FROM order_items oi JOIN orders o ON oi.order_id=o.id JOIN products p ON oi.product_id=p.id WHERE DATE(o.created_at) BETWEEN ? AND ? AND o.status='completed' GROUP BY oi.product_id ORDER BY revenue DESC LIMIT 5");
    $topP->execute([$from,$to]);

    $topS = $pdo->prepare("SELECT COALESCE(u.shop_name, u.name) shop, COALESCE(SUM(oi.seller_earning),0) earned, COUNT(DISTINCT o.id) orders FROM order_items oi JOIN orders o ON oi.order_id=o.id JOIN users u ON oi.seller_id=u.id WHERE DATE(o.created_at) BETWEEN ? AND ? AND o.status='completed' GROUP BY oi.seller_id ORDER BY earned DESC LIMIT 5");
    $topS->execute([$from,$to]);

    $sd = $pdo->prepare("SELECT status, COUNT(*) cnt FROM orders WHERE DATE(created_at) BETWEEN ? AND ? GROUP BY status");
    $sd->execute([$from,$to]);

    echo json_encode(['success'=>true,
        'period' => ['from'=>$from,'to'=>$to,'preset'=>$preset],
        'kpi' => ['revenue'=>(float)$cur['rev'],'orders'=>(int)$cur['orders'],'avg_order'=>(float)$cur['avg_order'],'completed'=>(int)$cur['completed'],'cancelled'=>(int)$cur['cancelled'],'commission'=>$commission,'new_users'=>$new_users,'completion_rate'=>$cur['orders']>0?round($cur['completed']/$cur['orders']*100,1):0],
        'vs_prev' => ['revenue_pct'=>pct($cur['rev'],$prv['rev']),'orders_pct'=>pct($cur['orders'],$prv['orders'])],
        'chart' => array_values($chart->fetchAll(PDO::FETCH_ASSOC)),
        'top_products' => $topP->fetchAll(PDO::FETCH_ASSOC),
        'top_sellers' => $topS->fetchAll(PDO::FETCH_ASSOC),
        'status_breakdown' => $sd->fetchAll(PDO::FETCH_KEY_PAIR)
    ]); exit();
}

// ─────────────────────────────────────────
// SALES
// ─────────────────────────────────────────
if ($action === 'sales') {
    [$from,$to,$preset] = getDateRange();
    [$pf,$pt] = prevPeriod($from,$to);
    $days = (strtotime($to)-strtotime($from))/86400+1;
    [$lbl,$grp] = chartFmt($days);

    $q = $pdo->prepare("
        SELECT DATE_FORMAT(o.created_at, ?) as label,
               COALESCE(SUM(o.total_amount), 0) as revenue,
               COALESCE(SUM(sub.comm), 0) as commission,
               COUNT(DISTINCT o.id) as orders,
               COALESCE(AVG(o.total_amount), 0) as avg_order
        FROM orders o
        LEFT JOIN (
            SELECT order_id, SUM(commission_fee) as comm
            FROM order_items GROUP BY order_id
        ) sub ON sub.order_id = o.id
        WHERE DATE(o.created_at) BETWEEN ? AND ?
          AND o.status IN ('completed','shipping','paid')
        GROUP BY DATE_FORMAT(o.created_at, ?)
        ORDER BY MIN(o.created_at)
    ");
    $q->execute([$lbl, $from, $to, $grp]);

    $cat = $pdo->prepare("
        SELECT COALESCE(c.name_th, 'ไม่ระบุ') as cat,
               COALESCE(SUM(oi.price * oi.quantity), 0) as revenue,
               COUNT(oi.id) as qty
        FROM order_items oi
        JOIN orders o ON oi.order_id = o.id
        JOIN products p ON oi.product_id = p.id
        LEFT JOIN categories c ON p.category_id = c.id
        WHERE DATE(o.created_at) BETWEEN ? AND ? AND o.status='completed'
        GROUP BY c.id ORDER BY revenue DESC LIMIT 8
    ");
    $cat->execute([$from,$to]);

    $cs = $pdo->prepare("SELECT COALESCE(SUM(total_amount),0) rev, COUNT(*) orders FROM orders WHERE DATE(created_at) BETWEEN ? AND ? AND status IN ('completed','shipping','paid')");
    $cs->execute([$from,$to]); $curr = $cs->fetch(PDO::FETCH_ASSOC);

    $ps = $pdo->prepare("SELECT COALESCE(SUM(total_amount),0) rev, COUNT(*) orders FROM orders WHERE DATE(created_at) BETWEEN ? AND ? AND status IN ('completed','shipping','paid')");
    $ps->execute([$pf,$pt]); $prev = $ps->fetch(PDO::FETCH_ASSOC);

    echo json_encode(['success'=>true,
        'chart' => array_values($q->fetchAll(PDO::FETCH_ASSOC)),
        'categories' => $cat->fetchAll(PDO::FETCH_ASSOC),
        'summary' => ['current'=>$curr, 'prev'=>$prev, 'revenue_pct'=>pct($curr['rev'],$prev['rev']), 'orders_pct'=>pct($curr['orders'],$prev['orders'])]
    ]); exit();
}

// ─────────────────────────────────────────
// ORDERS
// ─────────────────────────────────────────
if ($action === 'orders') {
    [$from,$to,$preset] = getDateRange();
    [$pf,$pt] = prevPeriod($from,$to);
    $days = (strtotime($to)-strtotime($from))/86400+1;
    [$lbl,$grp] = chartFmt($days);

    // Volume chart
    $vol = $pdo->prepare("
        SELECT DATE_FORMAT(created_at,?) as label,
               COUNT(*) as total,
               SUM(CASE WHEN status='completed' THEN 1 ELSE 0 END) as completed,
               SUM(CASE WHEN status='cancelled' THEN 1 ELSE 0 END) as cancelled
        FROM orders
        WHERE DATE(created_at) BETWEEN ? AND ?
        GROUP BY DATE_FORMAT(created_at,?)
        ORDER BY MIN(created_at)
    ");
    $vol->execute([$lbl,$from,$to,$grp]);

    // Status distribution
    $dist = $pdo->prepare("SELECT status, COUNT(*) as cnt FROM orders WHERE DATE(created_at) BETWEEN ? AND ? GROUP BY status");
    $dist->execute([$from,$to]);

    // Totals current period
    $tot = $pdo->prepare("
        SELECT
            COUNT(*) as total,
            SUM(CASE WHEN status='completed'          THEN 1 ELSE 0 END) as completed,
            SUM(CASE WHEN status='cancelled'           THEN 1 ELSE 0 END) as cancelled,
            SUM(CASE WHEN status='refunded'            THEN 1 ELSE 0 END) as refunded,
            SUM(CASE WHEN status='shipping'            THEN 1 ELSE 0 END) as shipping,
            SUM(CASE WHEN status='pending_slip_check'  THEN 1 ELSE 0 END) as pending_slip
        FROM orders WHERE DATE(created_at) BETWEEN ? AND ?
    ");
    $tot->execute([$from,$to]); $t = $tot->fetch(PDO::FETCH_ASSOC);

    // Totals prev period
    $ptt = $pdo->prepare("
        SELECT COUNT(*) as total,
               SUM(CASE WHEN status='completed' THEN 1 ELSE 0 END) as completed
        FROM orders WHERE DATE(created_at) BETWEEN ? AND ?
    ");
    $ptt->execute([$pf,$pt]); $pt2 = $ptt->fetch(PDO::FETCH_ASSOC);

    // Avg days to complete — safe with try/catch
    $avg_days = 0;
    try {
        $avgQ = $pdo->prepare("SELECT ROUND(AVG(DATEDIFF(updated_at, created_at)), 1) FROM orders WHERE status='completed' AND created_at >= DATE_SUB(NOW(), INTERVAL 3 MONTH)");
        $avgQ->execute();
        $avg_days = (float)($avgQ->fetchColumn() ?: 0);
    } catch(Exception $e) { $avg_days = 0; }

    $total = (int)($t['total'] ?? 0);
    $completed = (int)($t['completed'] ?? 0);
    $cancelled = (int)($t['cancelled'] ?? 0);

    echo json_encode(['success'=>true,
        'chart'           => array_values($vol->fetchAll(PDO::FETCH_ASSOC)),
        'status_dist'     => $dist->fetchAll(PDO::FETCH_KEY_PAIR),
        'totals'          => $t,
        'prev'            => $pt2,
        'vs_prev'         => [
            'total_pct'     => pct($total, (int)($pt2['total'] ?? 0)),
            'completed_pct' => pct($completed, (int)($pt2['completed'] ?? 0))
        ],
        'avg_days'        => $avg_days,
        'completion_rate' => $total > 0 ? round($completed / $total * 100, 1) : 0,
        'cancel_rate'     => $total > 0 ? round($cancelled / $total * 100, 1) : 0,
    ]); exit();
}

// ─────────────────────────────────────────
// SELLERS
// ─────────────────────────────────────────
if ($action === 'sellers') {
    [$from,$to,$preset] = getDateRange();
    $days = (strtotime($to)-strtotime($from))/86400+1;
    [$lbl,$grp] = chartFmt($days);

    $list = $pdo->prepare("
        SELECT COALESCE(u.shop_name, u.name) as shop_name, u.name,
               COUNT(DISTINCT o.id) as orders,
               COALESCE(SUM(oi.seller_earning), 0) as earned,
               COALESCE(SUM(oi.commission_fee), 0) as commission,
               COALESCE(SUM(oi.price * oi.quantity), 0) as gmv,
               COALESCE(SUM(CASE WHEN oi.payout_status='pending' THEN oi.seller_earning ELSE 0 END), 0) as pending_payout
        FROM users u
        JOIN order_items oi ON oi.seller_id = u.id
        JOIN orders o ON oi.order_id = o.id
        WHERE DATE(o.created_at) BETWEEN ? AND ? AND o.status='completed'
        GROUP BY u.id ORDER BY earned DESC LIMIT 20
    ");
    $list->execute([$from,$to]);

    $active = $pdo->prepare("SELECT COUNT(DISTINCT oi.seller_id) FROM order_items oi JOIN orders o ON oi.order_id=o.id WHERE DATE(o.created_at) BETWEEN ? AND ? AND o.status='completed'");
    $active->execute([$from,$to]);

    $inactive = $pdo->prepare("SELECT COUNT(*) FROM users WHERE role='seller' AND is_verified=1 AND id NOT IN (SELECT DISTINCT oi.seller_id FROM order_items oi JOIN orders o ON oi.order_id=o.id WHERE DATE(o.created_at) BETWEEN ? AND ? AND o.status='completed')");
    $inactive->execute([$from,$to]);

    $ec = $pdo->prepare("SELECT DATE_FORMAT(o.created_at,?) label, COALESCE(SUM(oi.seller_earning),0) earned FROM order_items oi JOIN orders o ON oi.order_id=o.id WHERE DATE(o.created_at) BETWEEN ? AND ? AND o.status='completed' GROUP BY DATE_FORMAT(o.created_at,?) ORDER BY MIN(o.created_at)");
    $ec->execute([$lbl,$from,$to,$grp]);

    echo json_encode(['success'=>true,
        'sellers' => $list->fetchAll(PDO::FETCH_ASSOC),
        'active_count' => (int)$active->fetchColumn(),
        'inactive_count' => (int)$inactive->fetchColumn(),
        'earning_chart' => array_values($ec->fetchAll(PDO::FETCH_ASSOC))
    ]); exit();
}

// ─────────────────────────────────────────
// FINANCE
// ─────────────────────────────────────────
if ($action === 'finance') {
    [$from,$to,$preset] = getDateRange();
    [$pf,$pt] = prevPeriod($from,$to);
    $days = (strtotime($to)-strtotime($from))/86400+1;
    [$lbl,$grp] = chartFmt($days);

    $cc = $pdo->prepare("SELECT DATE_FORMAT(o.created_at,?) label, COALESCE(SUM(oi.commission_fee),0) commission, COALESCE(SUM(oi.seller_earning),0) seller_earning, COALESCE(SUM(o.total_amount),0) gmv FROM order_items oi JOIN orders o ON oi.order_id=o.id WHERE DATE(o.created_at) BETWEEN ? AND ? AND o.status='completed' GROUP BY DATE_FORMAT(o.created_at,?) ORDER BY MIN(o.created_at)");
    $cc->execute([$lbl,$from,$to,$grp]);

    $po = $pdo->query("SELECT COALESCE(SUM(CASE WHEN oi.payout_status='pending' THEN oi.seller_earning ELSE 0 END),0) as pending, COALESCE(SUM(CASE WHEN oi.payout_status='paid' THEN oi.seller_earning ELSE 0 END),0) as paid FROM order_items oi JOIN orders o ON oi.order_id=o.id WHERE o.status='completed'")->fetch(PDO::FETCH_ASSOC);

    // Safely check if order_refunds table exists
    $rf_data = ['total'=>0,'count'=>0];
    try {
        $rf = $pdo->prepare("SELECT COALESCE(SUM(refund_amount),0) total, COUNT(*) count FROM order_refunds WHERE DATE(created_at) BETWEEN ? AND ?");
        $rf->execute([$from,$to]);
        $rf_data = $rf->fetch(PDO::FETCH_ASSOC);
    } catch(Exception $e) { /* table may not exist yet */ }

    $kq = $pdo->prepare("SELECT COALESCE(SUM(oi.commission_fee),0) commission, COALESCE(SUM(oi.seller_earning),0) payable, COALESCE(SUM(o.total_amount),0) gmv, COUNT(DISTINCT o.id) orders FROM order_items oi JOIN orders o ON oi.order_id=o.id WHERE DATE(o.created_at) BETWEEN ? AND ? AND o.status='completed'");
    $kq->execute([$from,$to]); $k = $kq->fetch(PDO::FETCH_ASSOC);

    $pk = $pdo->prepare("SELECT COALESCE(SUM(oi.commission_fee),0) commission FROM order_items oi JOIN orders o ON oi.order_id=o.id WHERE DATE(o.created_at) BETWEEN ? AND ? AND o.status='completed'");
    $pk->execute([$pf,$pt]); $pkv = $pk->fetch(PDO::FETCH_ASSOC);

    echo json_encode(['success'=>true,
        'kpi' => $k,
        'prev' => $pkv,
        'vs_prev' => ['commission_pct'=>pct($k['commission'],$pkv['commission'])],
        'commission_chart' => array_values($cc->fetchAll(PDO::FETCH_ASSOC)),
        'payout_summary' => $po,
        'refunds' => $rf_data,
    ]); exit();
}

// ─────────────────────────────────────────
// EXPORT
// ─────────────────────────────────────────
if ($action === 'export') {
    $type = $_GET['type'] ?? 'overview';
    [$from,$to] = getDateRange();

    // Clear any buffered output before sending file
    ob_clean();
    header('Content-Type: application/vnd.ms-excel; charset=utf-8');
    header('Content-Disposition: attachment; filename="GP_Parts_'.$type.'_'.date('Ymd').'.xls"');
    header('Pragma: no-cache');
    header('Expires: 0');

    $titles = ['overview'=>'ภาพรวม','sales'=>'ยอดขาย','orders'=>'คำสั่งซื้อ','sellers'=>'ร้านค้า','finance'=>'การเงิน','products'=>'สินค้า','customers'=>'ลูกค้า','devices'=>'อุปกรณ์ลูกค้า'];
    $label = $titles[$type] ?? $type;

    $queries = [
        'overview' => ["SELECT o.order_number `เลข Order`, DATE_FORMAT(o.created_at,'%d/%m/%Y') `วันที่`, u.name `ลูกค้า`, u.phone `เบอร์โทร`, o.total_amount `ยอดรวม`, o.status `สถานะ`, COALESCE(SUM(oi.commission_fee),0) `Commission`, COALESCE(SUM(oi.seller_earning),0) `ร้านค้าได้รับ` FROM orders o LEFT JOIN users u ON o.user_id=u.id LEFT JOIN order_items oi ON oi.order_id=o.id WHERE DATE(o.created_at) BETWEEN ? AND ? GROUP BY o.id ORDER BY o.created_at DESC", [$from,$to]],
        'devices' => ["SELECT DATE_FORMAT(created_at,'%d/%m/%Y %H:%i') `วันเวลา`, identifier `ตัวระบุ`, ip_address `IP`, COALESCE(browser,'-') `เบราว์เซอร์`, COALESCE(platform,'-') `แพลตฟอร์ม`, CASE login_method WHEN 'form' THEN 'ฟอร์ม' WHEN 'google' THEN 'Google' WHEN 'line' THEN 'LINE' ELSE COALESCE(login_method,'-') END `วิธีเข้า` FROM login_logs WHERE login_type='user' AND DATE(created_at) BETWEEN ? AND ? ORDER BY created_at DESC LIMIT 10000", [$from,$to]],
        'sales' => ["SELECT o.order_number `เลข Order`, DATE_FORMAT(o.created_at,'%d/%m/%Y') `วันที่`, u.name `ลูกค้า`, o.total_amount `ยอดรวม`, o.status `สถานะ`, COALESCE(SUM(oi.commission_fee),0) `Commission`, COALESCE(SUM(oi.seller_earning),0) `ร้านค้าได้รับ` FROM orders o LEFT JOIN users u ON o.user_id=u.id LEFT JOIN order_items oi ON oi.order_id=o.id WHERE DATE(o.created_at) BETWEEN ? AND ? AND o.status IN ('completed','shipping','paid') GROUP BY o.id ORDER BY o.created_at DESC", [$from,$to]],
        'orders' => ["SELECT o.order_number `เลข Order`, DATE_FORMAT(o.created_at,'%d/%m/%Y %H:%i') `วันที่สั่ง`, u.name `ลูกค้า`, u.phone `เบอร์โทร`, o.total_amount `ยอดรวม`, o.status `สถานะ`, o.shipping_provider `ขนส่ง`, o.tracking_number `Tracking` FROM orders o LEFT JOIN users u ON o.user_id=u.id WHERE DATE(o.created_at) BETWEEN ? AND ? ORDER BY o.created_at DESC", [$from,$to]],
        'sellers' => ["SELECT COALESCE(u.shop_name,u.name) `ร้านค้า`, u.name `ชื่อเจ้าของ`, COUNT(DISTINCT o.id) `จำนวน Order`, COALESCE(SUM(oi.seller_earning),0) `ยอดรับ`, COALESCE(SUM(oi.commission_fee),0) `Commission GP`, COALESCE(SUM(CASE WHEN oi.payout_status='pending' THEN oi.seller_earning ELSE 0 END),0) `รอโอน` FROM users u JOIN order_items oi ON oi.seller_id=u.id JOIN orders o ON oi.order_id=o.id WHERE DATE(o.created_at) BETWEEN ? AND ? AND o.status='completed' GROUP BY u.id ORDER BY `ยอดรับ` DESC", [$from,$to]],
        'finance' => ["SELECT DATE_FORMAT(o.created_at,'%d/%m/%Y') `วันที่`, o.order_number `เลข Order`, COALESCE(u.shop_name,u.name) `ร้านค้า`, oi.seller_earning `ยอดร้านค้า`, oi.commission_fee `Commission`, oi.payout_status `สถานะโอน`, DATE_FORMAT(oi.payout_date,'%d/%m/%Y') `วันที่โอน` FROM order_items oi JOIN orders o ON oi.order_id=o.id JOIN users u ON oi.seller_id=u.id WHERE DATE(o.created_at) BETWEEN ? AND ? AND o.status='completed' ORDER BY o.created_at DESC", [$from,$to]],
        'products' => ["SELECT p.name `ชื่อสินค้า`, COALESCE(c.name_th,'ไม่ระบุ') `หมวดหมู่`, p.price `ราคา`, p.stock `Stock`, COALESCE(SUM(oi.quantity),0) `ขายได้`, COALESCE(SUM(oi.price*oi.quantity),0) `รายได้`, COALESCE(u.shop_name,u.name) `ร้านค้า` FROM products p LEFT JOIN categories c ON p.category_id=c.id LEFT JOIN users u ON p.seller_id=u.id LEFT JOIN order_items oi ON oi.product_id=p.id LEFT JOIN orders o ON oi.order_id=o.id AND DATE(o.created_at) BETWEEN ? AND ? AND o.status='completed' WHERE p.status='active' GROUP BY p.id ORDER BY `ขายได้` DESC", [$from,$to]],
        'customers' => ["SELECT u.name `ชื่อ`, u.email `อีเมล`, u.phone `เบอร์โทร`, DATE_FORMAT(u.created_at,'%d/%m/%Y') `สมัครเมื่อ`, COUNT(o.id) `จำนวน Order`, COALESCE(SUM(o.total_amount),0) `LTV`, COALESCE(AVG(o.total_amount),0) `Avg Order` FROM users u LEFT JOIN orders o ON o.user_id=u.id AND o.status='completed' WHERE u.role != 'admin' GROUP BY u.id ORDER BY `LTV` DESC", []],
    ];

    [$sql, $params] = $queries[$type] ?? $queries['overview'];
    $q = $pdo->prepare($sql); $q->execute($params);
    $rows = $q->fetchAll(PDO::FETCH_ASSOC);

    echo "<html><head><meta charset='utf-8'></head><body>";
    echo "<h2>GP.Parts Report — $label</h2>";
    echo "<p>ช่วงเวลา: $from — $to</p>";
    echo "<p>สร้างเมื่อ: " . date('d/m/Y H:i') . "</p><br>";
    echo "<table border='1' style='border-collapse:collapse;font-family:Arial,sans-serif;font-size:12px'>";

    if ($rows) {
        // Header row
        echo "<thead><tr style='background:#e60000;color:white'>";
        foreach (array_keys($rows[0]) as $col) echo "<th style='padding:8px 12px;text-align:left'>$col</th>";
        echo "</tr></thead><tbody>";
        foreach ($rows as $i => $r) {
            $bg = $i % 2 ? '#f9f9f9' : 'white';
            echo "<tr style='background:$bg'>";
            foreach ($r as $v) echo "<td style='padding:6px 12px;border:1px solid #e5e7eb'>".htmlspecialchars($v ?? '')."</td>";
            echo "</tr>";
        }
        echo "</tbody>";
    } else {
        echo "<tr><td style='padding:20px;color:#999'>ไม่มีข้อมูลในช่วงเวลาที่เลือก</td></tr>";
    }
    echo "</table>";
    echo "<br><p style='color:#999;font-size:11px'>ข้อมูลจาก GP.Parts Admin System | " . date('d/m/Y H:i') . "</p>";
    echo "</body></html>";
    exit();
}

// ─────────────────────────────────────────
// GEO / SHIPPING AREA REPORT
// ─────────────────────────────────────────
if ($action === 'geo') {
    [$from,$to,$preset] = getDateRange();
    [$pf,$pt] = prevPeriod($from,$to);
    $statuses = ["'completed'","'shipping'","'paid'","'pending_slip_check'"];
    $statusIn = implode(',', $statuses);

    // Top provinces — orders + revenue + avg
    $provQ = $pdo->prepare("
        SELECT
            COALESCE(shipping_province,'ไม่ระบุ') as province,
            COUNT(*) as orders,
            COALESCE(SUM(total_amount),0) as revenue,
            COALESCE(AVG(total_amount),0) as avg_order,
            SUM(CASE WHEN status='completed' THEN 1 ELSE 0 END) as completed
        FROM orders
        WHERE DATE(created_at) BETWEEN ? AND ?
          AND shipping_province IS NOT NULL AND shipping_province != ''
        GROUP BY shipping_province
        ORDER BY orders DESC
        LIMIT 15
    ");
    $provQ->execute([$from,$to]);
    $provinces = $provQ->fetchAll(PDO::FETCH_ASSOC);

    // Top districts (filtered by province if given)
    $province_filter = $_GET['province'] ?? null;
    $distWhere = "DATE(created_at) BETWEEN ? AND ? AND shipping_district IS NOT NULL AND shipping_district != ''";
    $distParams = [$from,$to];
    if ($province_filter) { $distWhere .= " AND shipping_province = ?"; $distParams[] = $province_filter; }
    $distQ = $pdo->prepare("SELECT COALESCE(shipping_district,'ไม่ระบุ') as district, COALESCE(shipping_province,'') as province, COUNT(*) as orders, COALESCE(SUM(total_amount),0) as revenue FROM orders WHERE $distWhere GROUP BY shipping_district, shipping_province ORDER BY orders DESC LIMIT 15");
    $distQ->execute($distParams);

    // Shipping provider by province
    $providerQ = $pdo->prepare("
        SELECT
            COALESCE(shipping_provider,'ไม่ระบุ') as provider,
            COUNT(*) as orders,
            COALESCE(SUM(total_amount),0) as revenue
        FROM orders
        WHERE DATE(created_at) BETWEEN ? AND ?
          AND shipping_provider IS NOT NULL AND shipping_provider != ''
        GROUP BY shipping_provider ORDER BY orders DESC
    ");
    $providerQ->execute([$from,$to]);

    // KPI summary
    $kpiQ = $pdo->prepare("
        SELECT
            COUNT(*) as total_orders,
            COUNT(DISTINCT COALESCE(shipping_province,'?')) as total_provinces,
            COUNT(DISTINCT COALESCE(shipping_district,'?')) as total_districts,
            COALESCE(SUM(total_amount),0) as total_revenue
        FROM orders
        WHERE DATE(created_at) BETWEEN ? AND ?
          AND shipping_province IS NOT NULL
    ");
    $kpiQ->execute([$from,$to]);
    $kpi = $kpiQ->fetch(PDO::FETCH_ASSOC);

    // Prev period for comparison
    $prevQ = $pdo->prepare("SELECT COUNT(*) total, COUNT(DISTINCT shipping_province) provinces FROM orders WHERE DATE(created_at) BETWEEN ? AND ? AND shipping_province IS NOT NULL");
    $prevQ->execute([$pf,$pt]);
    $prev = $prevQ->fetch(PDO::FETCH_ASSOC);

    // Zipcode heatmap top 10
    $zipQ = $pdo->prepare("SELECT COALESCE(shipping_zipcode,'ไม่ระบุ') as zipcode, COALESCE(shipping_province,'') as province, COUNT(*) orders FROM orders WHERE DATE(created_at) BETWEEN ? AND ? AND shipping_zipcode IS NOT NULL AND shipping_zipcode != '' GROUP BY shipping_zipcode, shipping_province ORDER BY orders DESC LIMIT 10");
    $zipQ->execute([$from,$to]);

    echo json_encode(['success'=>true,
        'period'     => ['from'=>$from,'to'=>$to,'preset'=>$preset],
        'kpi'        => $kpi,
        'vs_prev'    => ['orders_pct'=>pct($kpi['total_orders'],$prev['total']),'province_pct'=>pct($kpi['total_provinces'],$prev['provinces'])],
        'provinces'  => array_values($provinces),
        'districts'  => array_values($distQ->fetchAll(PDO::FETCH_ASSOC)),
        'providers'  => $providerQ->fetchAll(PDO::FETCH_ASSOC),
        'zipcodes'   => $zipQ->fetchAll(PDO::FETCH_ASSOC),
    ]); exit();
}

// ─────────────────────────────────────────
// DEVICES REPORT (วิเคราะห์อุปกรณ์ลูกค้าจาก login_logs)
// ─────────────────────────────────────────
if ($action === 'devices') {
    [$from,$to,$preset] = getDateRange();
    [$pf,$pt] = prevPeriod($from,$to);

    $baseWhere = "login_type = 'user' AND DATE(created_at) BETWEEN ? AND ?";
    $params = [$from, $to];

    // KPI: จำนวนครั้งที่ login, จำนวน user ไม่ซ้ำ, เบราว์เซอร์/แพลตฟอร์มที่ใช้มากสุด
    $kpiQ = $pdo->prepare("SELECT COUNT(*) total_logins, COUNT(DISTINCT user_id) unique_users FROM login_logs WHERE $baseWhere");
    $kpiQ->execute($params);
    $kpi = $kpiQ->fetch(PDO::FETCH_ASSOC);
    $kpi['total_logins'] = (int)($kpi['total_logins'] ?? 0);
    $kpi['unique_users'] = (int)($kpi['unique_users'] ?? 0);

    $prevQ = $pdo->prepare("SELECT COUNT(*) total_logins, COUNT(DISTINCT user_id) unique_users FROM login_logs WHERE login_type = 'user' AND DATE(created_at) BETWEEN ? AND ?");
    $prevQ->execute([$pf, $pt]);
    $prev = $prevQ->fetch(PDO::FETCH_ASSOC);
    $kpi['logins_pct'] = pct($kpi['total_logins'], $prev['total_logins'] ?? 0);
    $kpi['users_pct'] = pct($kpi['unique_users'], $prev['unique_users'] ?? 0);

    $topBrowserQ = $pdo->prepare("SELECT COALESCE(browser,'ไม่ระบุ') b FROM login_logs WHERE $baseWhere GROUP BY browser ORDER BY COUNT(*) DESC LIMIT 1");
    $topBrowserQ->execute($params);
    $kpi['top_browser'] = $topBrowserQ->fetchColumn() ?: '-';

    $topPlatformQ = $pdo->prepare("SELECT COALESCE(platform,'ไม่ระบุ') p FROM login_logs WHERE $baseWhere GROUP BY platform ORDER BY COUNT(*) DESC LIMIT 1");
    $topPlatformQ->execute($params);
    $kpi['top_platform'] = $topPlatformQ->fetchColumn() ?: '-';

    // เบราว์เซอร์
    $browserQ = $pdo->prepare("SELECT COALESCE(browser,'ไม่ระบุ') name, COUNT(*) cnt FROM login_logs WHERE $baseWhere GROUP BY browser ORDER BY cnt DESC");
    $browserQ->execute($params);
    $browsers = $browserQ->fetchAll(PDO::FETCH_ASSOC);

    // แพลตฟอร์ม (OS/Device)
    $platformQ = $pdo->prepare("SELECT COALESCE(platform,'ไม่ระบุ') name, COUNT(*) cnt FROM login_logs WHERE $baseWhere GROUP BY platform ORDER BY cnt DESC");
    $platformQ->execute($params);
    $platforms = $platformQ->fetchAll(PDO::FETCH_ASSOC);

    // วิธีเข้า (form / google / line)
    $methodQ = $pdo->prepare("SELECT COALESCE(login_method,'form') name, COUNT(*) cnt FROM login_logs WHERE $baseWhere GROUP BY login_method ORDER BY cnt DESC");
    $methodQ->execute($params);
    $methods = $methodQ->fetchAll(PDO::FETCH_ASSOC);
    $methodLabels = ['form'=>'ฟอร์ม','google'=>'Google','line'=>'LINE'];
    foreach ($methods as &$m) { $m['label'] = $methodLabels[$m['name']] ?? $m['name']; }

    // เทรนด์ login ต่อวัน
    $days = (strtotime($to)-strtotime($from))/86400+1;
    $lbl = $days <= 31 ? '%d/%m' : ($days <= 92 ? 'W%u' : '%m/%Y');
    $grp = $days <= 31 ? '%d/%m/%Y' : ($days <= 92 ? '%u/%Y' : '%m/%Y');
    $trendQ = $pdo->prepare("SELECT DATE_FORMAT(created_at,?) label, COUNT(*) logins, COUNT(DISTINCT user_id) users FROM login_logs WHERE $baseWhere GROUP BY DATE_FORMAT(created_at,?) ORDER BY MIN(created_at)");
    $trendQ->execute([$lbl, $from, $to, $grp]);
    $trendRows = $trendQ->fetchAll(PDO::FETCH_ASSOC);
    $trend = [];
    foreach ($trendRows as $r) { $trend[] = ['label'=>$r['label'],'logins'=>(int)$r['logins'],'users'=>(int)$r['users']]; }

    echo json_encode(['success'=>true,
        'period' => ['from'=>$from,'to'=>$to,'preset'=>$preset],
        'kpi' => $kpi,
        'browsers' => array_values($browsers),
        'platforms' => array_values($platforms),
        'methods' => array_values($methods),
        'trend' => $trend
    ]); exit();
}

// ─────────────────────────────────────────
// PRODUCTS REPORT
// ─────────────────────────────────────────
if ($action === 'products') {
    [$from,$to,$preset] = getDateRange();
    [$pf,$pt] = prevPeriod($from,$to);
    $days = (strtotime($to)-strtotime($from))/86400+1;
    [$lbl,$grp] = chartFmt($days);

    // KPI
    $totalProducts = (int)$pdo->query("SELECT COUNT(*) FROM products")->fetchColumn();
    $activeProducts = (int)$pdo->query("SELECT COUNT(*) FROM products WHERE status='active'")->fetchColumn();
    
    $soldQ = $pdo->prepare("SELECT COALESCE(SUM(oi.quantity),0) qty, COALESCE(SUM(oi.price*oi.quantity),0) rev FROM order_items oi JOIN orders o ON oi.order_id=o.id WHERE DATE(o.created_at) BETWEEN ? AND ? AND o.status='completed'");
    $soldQ->execute([$from,$to]); $sold = $soldQ->fetch(PDO::FETCH_ASSOC);
    
    $prevSoldQ = $pdo->prepare("SELECT COALESCE(SUM(oi.quantity),0) qty FROM order_items oi JOIN orders o ON oi.order_id=o.id WHERE DATE(o.created_at) BETWEEN ? AND ? AND o.status='completed'");
    $prevSoldQ->execute([$pf,$pt]); $prevSold = (int)$prevSoldQ->fetchColumn();
    
    $avgPrice = (float)$pdo->query("SELECT COALESCE(AVG(price),0) FROM products WHERE status='active'")->fetchColumn();

    // Categories
    $catQ = $pdo->prepare("SELECT COALESCE(c.name_th,'ไม่ระบุ') name, COALESCE(SUM(oi.price*oi.quantity),0) revenue, COUNT(DISTINCT oi.product_id) products FROM order_items oi JOIN orders o ON oi.order_id=o.id JOIN products p ON oi.product_id=p.id LEFT JOIN categories c ON p.category_id=c.id WHERE DATE(o.created_at) BETWEEN ? AND ? AND o.status='completed' GROUP BY c.id ORDER BY revenue DESC LIMIT 8");
    $catQ->execute([$from,$to]);

    // Trend
    $trendQ = $pdo->prepare("SELECT DATE_FORMAT(o.created_at,?) label, COALESCE(SUM(oi.price*oi.quantity),0) revenue, COALESCE(SUM(oi.quantity),0) qty FROM order_items oi JOIN orders o ON oi.order_id=o.id WHERE DATE(o.created_at) BETWEEN ? AND ? AND o.status='completed' GROUP BY DATE_FORMAT(o.created_at,?) ORDER BY MIN(o.created_at)");
    $trendQ->execute([$lbl,$from,$to,$grp]);

    // Top Selling
    $topQ = $pdo->prepare("SELECT p.name, SUM(oi.quantity) sold, SUM(oi.price*oi.quantity) revenue FROM order_items oi JOIN orders o ON oi.order_id=o.id JOIN products p ON oi.product_id=p.id WHERE DATE(o.created_at) BETWEEN ? AND ? AND o.status='completed' GROUP BY oi.product_id ORDER BY sold DESC LIMIT 10");
    $topQ->execute([$from,$to]);

    // Low Stock (stock <= 5)
    $lowQ = $pdo->query("SELECT p.name, p.stock, COALESCE(u.shop_name,u.name) shop_name FROM products p LEFT JOIN users u ON p.seller_id=u.id WHERE p.status='active' AND p.stock <= 5 ORDER BY p.stock ASC LIMIT 15");

    // Never Sold
    $neverQ = $pdo->query("SELECT p.name, p.price, DATE_FORMAT(p.created_at,'%d/%m/%Y') created_at FROM products p WHERE p.id NOT IN (SELECT DISTINCT product_id FROM order_items) AND p.status='active' ORDER BY p.created_at DESC LIMIT 15");

    // High Margin (products with margin field or estimated)
    $marginQ = $pdo->query("SELECT p.name, p.price, 
        CASE WHEN p.original_price > 0 THEN ROUND((p.price - p.original_price) / p.price * 100, 1) ELSE 0 END as margin
        FROM products p WHERE p.status='active' AND p.original_price > 0 ORDER BY margin DESC LIMIT 10");

    $periodLabel = date('d/m', strtotime($from)) . ' - ' . date('d/m/Y', strtotime($to));

    echo json_encode(['success'=>true,
        'period' => $periodLabel,
        'kpi' => [
            'total_products' => $totalProducts,
            'active_products' => $activeProducts,
            'sold_qty' => (int)$sold['qty'],
            'sold_pct' => pct($sold['qty'], $prevSold),
            'revenue' => (float)$sold['rev'],
            'avg_price' => $avgPrice
        ],
        'categories' => $catQ->fetchAll(PDO::FETCH_ASSOC),
        'trend' => $trendQ->fetchAll(PDO::FETCH_ASSOC),
        'top_selling' => $topQ->fetchAll(PDO::FETCH_ASSOC),
        'low_stock' => $lowQ->fetchAll(PDO::FETCH_ASSOC),
        'never_sold' => $neverQ->fetchAll(PDO::FETCH_ASSOC),
        'high_margin' => $marginQ->fetchAll(PDO::FETCH_ASSOC)
    ]); exit();
}

// ─────────────────────────────────────────
// CUSTOMERS REPORT
// ─────────────────────────────────────────
if ($action === 'customers') {
    [$from,$to,$preset] = getDateRange();
    [$pf,$pt] = prevPeriod($from,$to);
    $days = (strtotime($to)-strtotime($from))/86400+1;
    [$lbl,$grp] = chartFmt($days);

    // Total Customers
    $totalCustomers = (int)$pdo->query("SELECT COUNT(*) FROM users WHERE role != 'admin'")->fetchColumn();
    
    // New Customers in period
    $newQ = $pdo->prepare("SELECT COUNT(*) FROM users WHERE role != 'admin' AND DATE(created_at) BETWEEN ? AND ?");
    $newQ->execute([$from,$to]); $newCustomers = (int)$newQ->fetchColumn();
    
    $prevNewQ = $pdo->prepare("SELECT COUNT(*) FROM users WHERE role != 'admin' AND DATE(created_at) BETWEEN ? AND ?");
    $prevNewQ->execute([$pf,$pt]); $prevNew = (int)$prevNewQ->fetchColumn();

    // Returning Customers (ordered more than once in period)
    $returningQ = $pdo->prepare("SELECT COUNT(DISTINCT user_id) FROM orders WHERE DATE(created_at) BETWEEN ? AND ? AND user_id IN (SELECT user_id FROM orders WHERE DATE(created_at) < ? GROUP BY user_id)");
    $returningQ->execute([$from,$to,$from]); $returningCustomers = (int)$returningQ->fetchColumn();

    // Active Buyers in period
    $activeBuyersQ = $pdo->prepare("SELECT COUNT(DISTINCT user_id) FROM orders WHERE DATE(created_at) BETWEEN ? AND ?");
    $activeBuyersQ->execute([$from,$to]); $activeBuyers = (int)$activeBuyersQ->fetchColumn();

    // Retention Rate
    $retentionRate = $activeBuyers > 0 ? round($returningCustomers / $activeBuyers * 100, 1) : 0;

    // Avg LTV
    $ltvQ = $pdo->query("SELECT AVG(ltv) FROM (SELECT user_id, SUM(total_amount) ltv FROM orders WHERE status='completed' GROUP BY user_id) t");
    $avgLtv = (float)$ltvQ->fetchColumn();

    // Growth %
    $prevTotalQ = $pdo->prepare("SELECT COUNT(*) FROM users WHERE role != 'admin' AND DATE(created_at) <= ?");
    $prevTotalQ->execute([$pf]); $prevTotal = (int)$prevTotalQ->fetchColumn();
    $growthPct = pct($totalCustomers, $prevTotal);

    // New vs Returning breakdown for current period
    $newBuyersQ = $pdo->prepare("SELECT COUNT(DISTINCT o.user_id) FROM orders o JOIN users u ON o.user_id=u.id WHERE DATE(o.created_at) BETWEEN ? AND ? AND DATE(u.created_at) BETWEEN ? AND ?");
    $newBuyersQ->execute([$from,$to,$from,$to]); $newBuyers = (int)$newBuyersQ->fetchColumn();
    $returningBuyers = $activeBuyers - $newBuyers;
    if ($returningBuyers < 0) $returningBuyers = 0;

    // Growth Trend
    $trendQ = $pdo->prepare("SELECT DATE_FORMAT(created_at,?) label, COUNT(*) new_users, (SELECT COUNT(DISTINCT user_id) FROM orders WHERE DATE(created_at) BETWEEN DATE_FORMAT(u.created_at,?) AND DATE_FORMAT(u.created_at,?)) buyers FROM users u WHERE role != 'admin' AND DATE(created_at) BETWEEN ? AND ? GROUP BY DATE_FORMAT(created_at,?) ORDER BY MIN(created_at)");
    
    // Simpler trend query
    $trendQ = $pdo->prepare("SELECT DATE_FORMAT(created_at,?) label, COUNT(*) new_users FROM users WHERE role != 'admin' AND DATE(created_at) BETWEEN ? AND ? GROUP BY DATE_FORMAT(created_at,?) ORDER BY MIN(created_at)");
    $trendQ->execute([$lbl,$from,$to,$grp]);
    $trendData = $trendQ->fetchAll(PDO::FETCH_ASSOC);
    
    // Add buyers data
    foreach ($trendData as &$t) {
        $buyersQ = $pdo->prepare("SELECT COUNT(DISTINCT user_id) FROM orders WHERE DATE_FORMAT(created_at,?) = ?");
        $buyersQ->execute([$lbl, $t['label']]);
        $t['buyers'] = (int)$buyersQ->fetchColumn();
    }

    // Customer Segments
    $segments = [
        ['name'=>'VIP (LTV > 10,000)', 'description'=>'ลูกค้าที่ซื้อสะสมเกิน 10,000 บาท', 'count'=>0],
        ['name'=>'Regular (3+ orders)', 'description'=>'ลูกค้าที่สั่งซื้อ 3 ครั้งขึ้นไป', 'count'=>0],
        ['name'=>'New (1 order)', 'description'=>'ลูกค้าที่สั่งซื้อครั้งแรก', 'count'=>0],
        ['name'=>'Inactive (90+ days)', 'description'=>'ไม่มีคำสั่งซื้อ 90 วัน', 'count'=>0],
    ];
    $segments[0]['count'] = (int)$pdo->query("SELECT COUNT(*) FROM (SELECT user_id FROM orders WHERE status='completed' GROUP BY user_id HAVING SUM(total_amount)>10000) t")->fetchColumn();
    $segments[1]['count'] = (int)$pdo->query("SELECT COUNT(*) FROM (SELECT user_id FROM orders WHERE status='completed' GROUP BY user_id HAVING COUNT(*)>=3) t")->fetchColumn();
    $segments[2]['count'] = (int)$pdo->query("SELECT COUNT(*) FROM (SELECT user_id FROM orders WHERE status='completed' GROUP BY user_id HAVING COUNT(*)=1) t")->fetchColumn();
    $segments[3]['count'] = (int)$pdo->query("SELECT COUNT(DISTINCT user_id) FROM orders WHERE DATE(created_at) < DATE_SUB(NOW(), INTERVAL 90 DAY) AND user_id NOT IN (SELECT DISTINCT user_id FROM orders WHERE DATE(created_at) >= DATE_SUB(NOW(), INTERVAL 90 DAY))")->fetchColumn();

    // Top Customers by LTV
    $topQ = $pdo->query("SELECT u.name, u.email, COUNT(o.id) orders, SUM(o.total_amount) ltv, AVG(o.total_amount) avg_order, DATE_FORMAT(u.created_at,'%d/%m/%Y') joined FROM users u JOIN orders o ON o.user_id=u.id WHERE o.status='completed' GROUP BY u.id ORDER BY ltv DESC LIMIT 10");

    // Purchase Frequency
    $freqData = [
        ['label'=>'1x', 'name'=>'ซื้อ 1 ครั้ง', 'count'=>0, 'pct'=>0],
        ['label'=>'2-3x', 'name'=>'ซื้อ 2-3 ครั้ง', 'count'=>0, 'pct'=>0],
        ['label'=>'4-5x', 'name'=>'ซื้อ 4-5 ครั้ง', 'count'=>0, 'pct'=>0],
        ['label'=>'6+', 'name'=>'ซื้อ 6+ ครั้ง', 'count'=>0, 'pct'=>0],
    ];
    $freqData[0]['count'] = (int)$pdo->query("SELECT COUNT(*) FROM (SELECT user_id FROM orders WHERE status='completed' GROUP BY user_id HAVING COUNT(*)=1) t")->fetchColumn();
    $freqData[1]['count'] = (int)$pdo->query("SELECT COUNT(*) FROM (SELECT user_id FROM orders WHERE status='completed' GROUP BY user_id HAVING COUNT(*) BETWEEN 2 AND 3) t")->fetchColumn();
    $freqData[2]['count'] = (int)$pdo->query("SELECT COUNT(*) FROM (SELECT user_id FROM orders WHERE status='completed' GROUP BY user_id HAVING COUNT(*) BETWEEN 4 AND 5) t")->fetchColumn();
    $freqData[3]['count'] = (int)$pdo->query("SELECT COUNT(*) FROM (SELECT user_id FROM orders WHERE status='completed' GROUP BY user_id HAVING COUNT(*)>=6) t")->fetchColumn();
    $freqTotal = array_sum(array_column($freqData,'count'));
    foreach ($freqData as &$f) { $f['pct'] = $freqTotal > 0 ? round($f['count']/$freqTotal*100) : 0; }

    // At-Risk Customers (no order in 90+ days but ordered before)
    $atRiskQ = $pdo->query("SELECT u.name, DATE_FORMAT(MAX(o.created_at),'%d/%m/%Y') last_order, DATEDIFF(NOW(), MAX(o.created_at)) days_inactive FROM users u JOIN orders o ON o.user_id=u.id WHERE o.status='completed' GROUP BY u.id HAVING days_inactive >= 90 ORDER BY days_inactive DESC LIMIT 10");

    echo json_encode(['success'=>true,
        'kpi' => [
            'total_customers' => $totalCustomers,
            'new_customers' => $newCustomers,
            'new_pct' => pct($newCustomers, $prevNew),
            'returning_customers' => $returningCustomers,
            'retention_rate' => $retentionRate,
            'avg_ltv' => $avgLtv,
            'growth_pct' => $growthPct
        ],
        'new_vs_returning' => ['new_count'=>$newBuyers, 'returning_count'=>$returningBuyers],
        'growth_trend' => $trendData,
        'segments' => $segments,
        'top_customers' => $topQ->fetchAll(PDO::FETCH_ASSOC),
        'frequency' => $freqData,
        'at_risk' => $atRiskQ->fetchAll(PDO::FETCH_ASSOC)
    ]); exit();
}

// GEO EXPORT
if ($action === 'export' && ($_GET['type'] ?? '') === 'geo') {
    [$from,$to] = getDateRange();
    ob_clean();
    header('Content-Type: application/vnd.ms-excel; charset=utf-8');
    header('Content-Disposition: attachment; filename="GP_Parts_geo_'.date('Ymd').'.xls"');
    header('Pragma: no-cache');
    $q = $pdo->prepare("
        SELECT shipping_province `จังหวัด`, shipping_district `อำเภอ/เขต`, shipping_subdistrict `ตำบล/แขวง`, shipping_zipcode `รหัสไปรษณีย์`,
               COUNT(*) `จำนวน Order`, COALESCE(SUM(total_amount),0) `ยอดรวม`, COALESCE(AVG(total_amount),0) `ยอดเฉลี่ย`
        FROM orders WHERE DATE(created_at) BETWEEN ? AND ? AND shipping_province IS NOT NULL
        GROUP BY shipping_province, shipping_district, shipping_subdistrict, shipping_zipcode
        ORDER BY `จำนวน Order` DESC
    ");
    $q->execute([$from,$to]); $rows = $q->fetchAll(PDO::FETCH_ASSOC);
    echo "<html><head><meta charset='utf-8'></head><body>";
    echo "<h2>GP.Parts — Shipping Area Report</h2><p>$from — $to | สร้างเมื่อ ".date('d/m/Y H:i')."</p><br>";
    echo "<table border='1' style='border-collapse:collapse;font-family:Arial;font-size:12px'><thead><tr style='background:#e60000;color:white'>";
    if ($rows) { foreach(array_keys($rows[0]) as $c) echo "<th style='padding:8px 12px'>$c</th>"; echo "</tr></thead><tbody>"; foreach($rows as $i=>$r){echo "<tr style='background:".($i%2?'#f9f9f9':'white')."'>";foreach($r as $v)echo "<td style='padding:6px 12px;border:1px solid #e5e7eb'>".htmlspecialchars($v??'')."</td>";echo "</tr>";} }
    echo "</tbody></table></body></html>"; exit();
}

// ─────────────────────────────────────────
// GOALS & TARGETS
// ─────────────────────────────────────────
if ($action === 'goals') {
    $periodType = $_GET['period_type'] ?? 'monthly';
    $periodValue = $_GET['period_value'] ?? date('Y-m');
    
    // Get date range for the period
    if ($periodType === 'monthly') {
        $from = $periodValue . '-01';
        $to = date('Y-m-t', strtotime($from));
    } elseif ($periodType === 'quarterly') {
        preg_match('/(\d{4})-Q(\d)/', $periodValue, $m);
        $year = $m[1]; $q = $m[2];
        $startMonth = ($q - 1) * 3 + 1;
        $from = "$year-" . str_pad($startMonth, 2, '0', STR_PAD_LEFT) . "-01";
        $to = date('Y-m-t', strtotime("$year-" . str_pad($startMonth + 2, 2, '0', STR_PAD_LEFT) . "-01"));
    } else {
        $from = "$periodValue-01-01";
        $to = "$periodValue-12-31";
    }
    
    // Get goals for this period
    $goalsQ = $pdo->prepare("SELECT * FROM report_goals WHERE period_type = ? AND period_value = ?");
    $goalsQ->execute([$periodType, $periodValue]);
    $goals = $goalsQ->fetchAll(PDO::FETCH_ASSOC);
    
    // Get actual values
    $actuals = [];
    
    // Revenue
    $revQ = $pdo->prepare("SELECT COALESCE(SUM(total_amount),0) FROM orders WHERE DATE(created_at) BETWEEN ? AND ? AND status='completed'");
    $revQ->execute([$from, $to]);
    $actuals['revenue'] = (float)$revQ->fetchColumn();
    
    // Orders
    $ordQ = $pdo->prepare("SELECT COUNT(*) FROM orders WHERE DATE(created_at) BETWEEN ? AND ? AND status='completed'");
    $ordQ->execute([$from, $to]);
    $actuals['orders'] = (int)$ordQ->fetchColumn();
    
    // Customers
    $custQ = $pdo->prepare("SELECT COUNT(*) FROM users WHERE role != 'admin' AND DATE(created_at) BETWEEN ? AND ?");
    $custQ->execute([$from, $to]);
    $actuals['customers'] = (int)$custQ->fetchColumn();
    
    // Products Sold
    $prodQ = $pdo->prepare("SELECT COALESCE(SUM(oi.quantity),0) FROM order_items oi JOIN orders o ON oi.order_id=o.id WHERE DATE(o.created_at) BETWEEN ? AND ? AND o.status='completed'");
    $prodQ->execute([$from, $to]);
    $actuals['products_sold'] = (int)$prodQ->fetchColumn();
    
    // Trend data (daily/weekly based on period)
    $days = (strtotime($to) - strtotime($from)) / 86400 + 1;
    $fmt = $days <= 31 ? '%d/%m' : '%u/%Y';
    $grp = $days <= 31 ? '%Y-%m-%d' : '%Y-%u';
    
    $trendQ = $pdo->prepare("SELECT DATE_FORMAT(created_at, ?) label, COALESCE(SUM(total_amount),0) revenue FROM orders WHERE DATE(created_at) BETWEEN ? AND ? AND status='completed' GROUP BY DATE_FORMAT(created_at, ?) ORDER BY MIN(created_at)");
    $trendQ->execute([$fmt, $from, $to, $grp]);
    
    // All goals with actuals
    $allGoalsQ = $pdo->prepare("SELECT g.*, 
        CASE g.period_type 
            WHEN 'monthly' THEN DATE_FORMAT(CONCAT(g.period_value, '-01'), '%M %Y')
            WHEN 'quarterly' THEN g.period_value
            ELSE g.period_value
        END as period_label
        FROM report_goals g ORDER BY g.created_at DESC LIMIT 20");
    $allGoalsQ->execute();
    $allGoals = $allGoalsQ->fetchAll(PDO::FETCH_ASSOC);
    
    // Add actual values to all goals
    foreach ($allGoals as &$g) {
        $gFrom = $gTo = '';
        if ($g['period_type'] === 'monthly') {
            $gFrom = $g['period_value'] . '-01';
            $gTo = date('Y-m-t', strtotime($gFrom));
        } elseif ($g['period_type'] === 'quarterly') {
            preg_match('/(\d{4})-Q(\d)/', $g['period_value'], $m);
            $gy = $m[1]; $gq = $m[2];
            $gsm = ($gq - 1) * 3 + 1;
            $gFrom = "$gy-" . str_pad($gsm, 2, '0', STR_PAD_LEFT) . "-01";
            $gTo = date('Y-m-t', strtotime("$gy-" . str_pad($gsm + 2, 2, '0', STR_PAD_LEFT) . "-01"));
        } else {
            $gFrom = $g['period_value'] . "-01-01";
            $gTo = $g['period_value'] . "-12-31";
        }
        
        if ($g['metric_type'] === 'revenue') {
            $aq = $pdo->prepare("SELECT COALESCE(SUM(total_amount),0) FROM orders WHERE DATE(created_at) BETWEEN ? AND ? AND status='completed'");
        } elseif ($g['metric_type'] === 'orders') {
            $aq = $pdo->prepare("SELECT COUNT(*) FROM orders WHERE DATE(created_at) BETWEEN ? AND ? AND status='completed'");
        } elseif ($g['metric_type'] === 'customers') {
            $aq = $pdo->prepare("SELECT COUNT(*) FROM users WHERE role != 'admin' AND DATE(created_at) BETWEEN ? AND ?");
        } else {
            $aq = $pdo->prepare("SELECT COALESCE(SUM(oi.quantity),0) FROM order_items oi JOIN orders o ON oi.order_id=o.id WHERE DATE(o.created_at) BETWEEN ? AND ? AND o.status='completed'");
        }
        $aq->execute([$gFrom, $gTo]);
        $g['actual'] = $aq->fetchColumn();
    }
    
    echo json_encode(['success'=>true,
        'goals' => $goals,
        'actuals' => $actuals,
        'trend' => $trendQ->fetchAll(PDO::FETCH_ASSOC),
        'all_goals' => $allGoals
    ]); exit();
}

if ($action === 'save_goal') {
    $data = json_decode(file_get_contents('php://input'), true);
    $id = $data['id'] ?? null;
    $periodType = $data['period_type'] ?? 'monthly';
    $periodValue = $data['period_value'] ?? '';
    $metricType = $data['metric_type'] ?? 'revenue';
    $targetValue = floatval($data['target_value'] ?? 0);
    
    if (!$periodValue || $targetValue <= 0) {
        echo json_encode(['success'=>false,'message'=>'ข้อมูลไม่ครบถ้วน']); exit();
    }
    
    if ($id) {
        $stmt = $pdo->prepare("UPDATE report_goals SET period_type=?, period_value=?, metric_type=?, target_value=? WHERE id=?");
        $stmt->execute([$periodType, $periodValue, $metricType, $targetValue, $id]);
    } else {
        $stmt = $pdo->prepare("INSERT INTO report_goals (period_type, period_value, metric_type, target_value, created_by) VALUES (?, ?, ?, ?, ?) ON DUPLICATE KEY UPDATE target_value=VALUES(target_value)");
        $stmt->execute([$periodType, $periodValue, $metricType, $targetValue, $_SESSION['admin_id']]);
    }
    
    echo json_encode(['success'=>true]); exit();
}

if ($action === 'get_goal') {
    $id = (int)($_GET['id'] ?? 0);
    $stmt = $pdo->prepare("SELECT * FROM report_goals WHERE id = ?");
    $stmt->execute([$id]);
    $goal = $stmt->fetch(PDO::FETCH_ASSOC);
    echo json_encode(['success'=>!!$goal, 'goal'=>$goal]); exit();
}

if ($action === 'delete_goal') {
    $id = (int)($_GET['id'] ?? 0);
    $stmt = $pdo->prepare("DELETE FROM report_goals WHERE id = ?");
    $stmt->execute([$id]);
    echo json_encode(['success'=>true]); exit();
}

echo json_encode(['success'=>false,'message'=>'Unknown action: '.$action]);

} catch (Exception $e) {
    ob_clean();
    echo json_encode(['success'=>false,'message'=>$e->getMessage()]);
}
