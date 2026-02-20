<?php
// PATH: admin/modules/reports/api.php
session_start();
// Suppress ALL PHP warnings from polluting JSON output
ini_set('display_errors', 0);
error_reporting(0);
ob_start(); // Buffer output - prevents stray whitespace/notices

require_once '../../../config/database.php';

// Clean any buffered output before sending JSON
ob_clean();
header('Content-Type: application/json; charset=utf-8');

if (!isset($_SESSION['admin_id'])) {
    echo json_encode(['success'=>false,'message'=>'Unauthorized']); exit();
}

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

    $titles = ['overview'=>'ภาพรวม','sales'=>'ยอดขาย','orders'=>'คำสั่งซื้อ','sellers'=>'ร้านค้า','finance'=>'การเงิน'];
    $label = $titles[$type] ?? $type;

    $queries = [
        'overview' => ["SELECT o.order_number `เลข Order`, DATE_FORMAT(o.created_at,'%d/%m/%Y') `วันที่`, u.name `ลูกค้า`, u.phone `เบอร์โทร`, o.total_amount `ยอดรวม`, o.status `สถานะ`, COALESCE(SUM(oi.commission_fee),0) `Commission`, COALESCE(SUM(oi.seller_earning),0) `ร้านค้าได้รับ` FROM orders o LEFT JOIN users u ON o.user_id=u.id LEFT JOIN order_items oi ON oi.order_id=o.id WHERE DATE(o.created_at) BETWEEN ? AND ? GROUP BY o.id ORDER BY o.created_at DESC", [$from,$to]],
        'sales' => ["SELECT o.order_number `เลข Order`, DATE_FORMAT(o.created_at,'%d/%m/%Y') `วันที่`, u.name `ลูกค้า`, o.total_amount `ยอดรวม`, o.status `สถานะ`, COALESCE(SUM(oi.commission_fee),0) `Commission`, COALESCE(SUM(oi.seller_earning),0) `ร้านค้าได้รับ` FROM orders o LEFT JOIN users u ON o.user_id=u.id LEFT JOIN order_items oi ON oi.order_id=o.id WHERE DATE(o.created_at) BETWEEN ? AND ? AND o.status IN ('completed','shipping','paid') GROUP BY o.id ORDER BY o.created_at DESC", [$from,$to]],
        'orders' => ["SELECT o.order_number `เลข Order`, DATE_FORMAT(o.created_at,'%d/%m/%Y %H:%i') `วันที่สั่ง`, u.name `ลูกค้า`, u.phone `เบอร์โทร`, o.total_amount `ยอดรวม`, o.status `สถานะ`, o.shipping_provider `ขนส่ง`, o.tracking_number `Tracking` FROM orders o LEFT JOIN users u ON o.user_id=u.id WHERE DATE(o.created_at) BETWEEN ? AND ? ORDER BY o.created_at DESC", [$from,$to]],
        'sellers' => ["SELECT COALESCE(u.shop_name,u.name) `ร้านค้า`, u.name `ชื่อเจ้าของ`, COUNT(DISTINCT o.id) `จำนวน Order`, COALESCE(SUM(oi.seller_earning),0) `ยอดรับ`, COALESCE(SUM(oi.commission_fee),0) `Commission GP`, COALESCE(SUM(CASE WHEN oi.payout_status='pending' THEN oi.seller_earning ELSE 0 END),0) `รอโอน` FROM users u JOIN order_items oi ON oi.seller_id=u.id JOIN orders o ON oi.order_id=o.id WHERE DATE(o.created_at) BETWEEN ? AND ? AND o.status='completed' GROUP BY u.id ORDER BY `ยอดรับ` DESC", [$from,$to]],
        'finance' => ["SELECT DATE_FORMAT(o.created_at,'%d/%m/%Y') `วันที่`, o.order_number `เลข Order`, COALESCE(u.shop_name,u.name) `ร้านค้า`, oi.seller_earning `ยอดร้านค้า`, oi.commission_fee `Commission`, oi.payout_status `สถานะโอน`, DATE_FORMAT(oi.payout_date,'%d/%m/%Y') `วันที่โอน` FROM order_items oi JOIN orders o ON oi.order_id=o.id JOIN users u ON oi.seller_id=u.id WHERE DATE(o.created_at) BETWEEN ? AND ? AND o.status='completed' ORDER BY o.created_at DESC", [$from,$to]],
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

echo json_encode(['success'=>false,'message'=>'Unknown action: '.$action]);

} catch (Exception $e) {
    ob_clean();
    echo json_encode(['success'=>false,'message'=>$e->getMessage()]);
}
