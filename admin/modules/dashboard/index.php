<?php
// PATH: admin/modules/dashboard/index.php
session_start();
require_once '../../../config/database.php';
require_once '../../includes/header.php';

if (!isset($_SESSION['admin_id'])) { header("Location: ../../login.php"); exit(); }

// ── Stats ─────────────────────────────────────────────────────
try {
    // Orders by status
    $stmt = $pdo->query("SELECT status, COUNT(*) as cnt FROM orders GROUP BY status");
    $order_stats_raw = $stmt->fetchAll(PDO::FETCH_KEY_PAIR);

    $pending_slip  = $order_stats_raw['pending_slip_check'] ?? 0;
    $orders_paid   = $order_stats_raw['paid']               ?? 0;
    $orders_ship   = $order_stats_raw['shipping']           ?? 0;
    $orders_done   = $order_stats_raw['completed']          ?? 0;
    $orders_all    = array_sum($order_stats_raw);

    // Revenue completed
    $stmt = $pdo->query("SELECT COALESCE(SUM(total_amount),0) FROM orders WHERE status='completed'");
    $total_revenue = (float)$stmt->fetchColumn();

    // Revenue this month
    $stmt = $pdo->query("SELECT COALESCE(SUM(total_amount),0) FROM orders WHERE status='completed' AND MONTH(created_at)=MONTH(NOW()) AND YEAR(created_at)=YEAR(NOW())");
    $month_revenue = (float)$stmt->fetchColumn();

    // Pending payout
    $stmt = $pdo->query("SELECT COALESCE(SUM(oi.seller_earning),0) FROM order_items oi JOIN orders o ON oi.order_id=o.id WHERE oi.payout_status='pending' AND o.status='completed'");
    $pending_payout = (float)$stmt->fetchColumn();

    // Products & users
    $stmt = $pdo->query("SELECT COUNT(*) FROM products WHERE status='active'");
    $active_products = (int)$stmt->fetchColumn();

    $stmt = $pdo->query("SELECT COUNT(*) FROM users WHERE role='seller' AND is_verified=1");
    $active_sellers = (int)$stmt->fetchColumn();

    $stmt = $pdo->query("SELECT COUNT(*) FROM users WHERE role='buyer'");
    $total_buyers = (int)$stmt->fetchColumn();

    // Pending refunds
    $stmt = $pdo->query("SELECT COUNT(*) FROM order_refunds WHERE status IN ('pending','approved')");
    $pending_refunds = (int)$stmt->fetchColumn();

    // Unread messages
    $stmt = $pdo->query("SELECT COUNT(*) FROM order_messages WHERE sender_type='user' AND is_read=0");
    $unread_msgs = (int)$stmt->fetchColumn();

    // Recent 8 orders
    $stmt = $pdo->query("
        SELECT o.*, u.name as customer_name, u.phone as customer_phone,
               (SELECT p.name FROM order_items oi LEFT JOIN products p ON oi.product_id=p.id WHERE oi.order_id=o.id LIMIT 1) as first_product,
               (SELECT SUM(oi2.quantity) FROM order_items oi2 WHERE oi2.order_id=o.id) as items_count
        FROM orders o LEFT JOIN users u ON o.user_id=u.id
        ORDER BY o.created_at DESC LIMIT 8
    ");
    $recent_orders = $stmt->fetchAll();

    // Revenue last 7 days
    $stmt = $pdo->query("
        SELECT DATE(created_at) as day, COALESCE(SUM(total_amount),0) as rev
        FROM orders WHERE status='completed' AND created_at >= DATE_SUB(NOW(), INTERVAL 7 DAY)
        GROUP BY DATE(created_at) ORDER BY day ASC
    ");
    $chart_raw = $stmt->fetchAll(PDO::FETCH_KEY_PAIR);
    $chart_labels = $chart_values = [];
    for ($i = 6; $i >= 0; $i--) {
        $d = date('Y-m-d', strtotime("-{$i} days"));
        $chart_labels[] = date('d/m', strtotime($d));
        $chart_values[] = (float)($chart_raw[$d] ?? 0);
    }

} catch (PDOException $e) {
    error_log('Dashboard Error: ' . $e->getMessage());
    $pending_slip = $orders_paid = $orders_ship = $orders_done = $orders_all = 0;
    $total_revenue = $month_revenue = $pending_payout = 0;
    $active_products = $active_sellers = $total_buyers = $pending_refunds = $unread_msgs = 0;
    $recent_orders = [];
    $chart_labels = $chart_values = [];
}

function statusBadge($s) {
    $m = [
        'pending_payment'    => ['⏳','รอชำระ',    'bg-gray-100 text-gray-500'],
        'pending_slip_check' => ['⚠️','รอตรวจสลิป','bg-amber-100 text-amber-600'],
        'paid'               => ['✅','รอส่งของ',   'bg-blue-100 text-blue-600'],
        'shipping'           => ['🚚','กำลังส่ง',  'bg-purple-100 text-purple-600'],
        'completed'          => ['🎉','สำเร็จ',     'bg-emerald-100 text-emerald-700'],
        'cancelled'          => ['❌','ยกเลิก',     'bg-red-100 text-red-500'],
        'refunded'           => ['💸','คืนเงินแล้ว','bg-orange-100 text-orange-600'],
    ];
    $r = $m[$s] ?? ['•',$s,'bg-gray-100 text-gray-400'];
    return "<span class=\"inline-flex items-center gap-1 px-2.5 py-1 rounded-full text-[10px] font-bold {$r[2]}\">{$r[0]} {$r[1]}</span>";
}
?>

<script src="https://cdn.jsdelivr.net/npm/chart.js@4.4.0/dist/chart.umd.min.js"></script>

<div class="p-6 md:p-8 bg-[#f8fafc] min-h-screen font-sans">

    <!-- Page Header -->
    <div class="flex flex-col sm:flex-row justify-between items-start sm:items-center gap-3 mb-8">
        <div>
            <h1 class="text-2xl font-black text-gray-800 tracking-tight">Dashboard</h1>
            <p class="text-sm text-gray-500 font-medium mt-1">
                <?php echo date('d/m/Y'); ?> — ยินดีต้อนรับ,
                <span class="text-gray-700 font-bold"><?php echo htmlspecialchars($_SESSION['admin_name'] ?? 'Admin'); ?></span> 👋
            </p>
        </div>
        <!-- Alert Pills -->
        <div class="flex flex-wrap gap-2">
            <?php if($pending_slip > 0): ?>
            <a href="../orders/index.php?status=pending_slip_check"
               class="flex items-center gap-1.5 bg-[#e60000] text-white px-4 py-2 rounded-full text-xs font-bold hover:bg-[#cc0000] transition-colors animate-pulse">
                <span class="material-symbols-outlined text-sm">receipt_long</span>
                <?php echo $pending_slip; ?> รอตรวจสลิป
            </a>
            <?php endif; ?>
            <?php if($unread_msgs > 0): ?>
            <a href="../orders/index.php"
               class="flex items-center gap-1.5 bg-gray-100 text-gray-700 px-4 py-2 rounded-full text-xs font-bold hover:bg-gray-200 transition-colors">
                <span class="material-symbols-outlined text-sm">forum</span>
                <?php echo $unread_msgs; ?> ข้อความใหม่
            </a>
            <?php endif; ?>
            <?php if($pending_refunds > 0): ?>
            <a href="../orders/index.php?status=return_requested"
               class="flex items-center gap-1.5 bg-gray-800 text-white px-4 py-2 rounded-full text-xs font-bold hover:bg-gray-900 transition-colors">
                <span class="material-symbols-outlined text-sm">assignment_return</span>
                <?php echo $pending_refunds; ?> รอคืนเงิน
            </a>
            <?php endif; ?>
        </div>
    </div>

    <!-- ── ROW 1: KPI Cards ── -->
    <div class="grid grid-cols-2 lg:grid-cols-4 gap-5 mb-8">

        <!-- Revenue This Month (Hero Card) -->
        <div class="bg-gradient-to-br from-[#e60000] to-[#cc0000] text-white p-6 rounded-[24px] relative overflow-hidden">
            <div class="absolute -top-5 -right-5 w-28 h-28 bg-white/10 rounded-full"></div>
            <div class="absolute -bottom-8 -right-2 w-20 h-20 bg-white/5 rounded-full"></div>
            <div class="relative z-10">
                <div class="flex items-center justify-between mb-4">
                    <span class="material-symbols-outlined text-white/60 text-2xl">payments</span>
                    <span class="text-[10px] font-bold bg-white/20 px-2.5 py-1 rounded-full">เดือนนี้</span>
                </div>
                <p class="text-3xl font-black tracking-tight">฿<?php echo number_format($month_revenue, 0); ?></p>
                <p class="text-xs text-white/60 mt-1">รวมทั้งหมด ฿<?php echo number_format($total_revenue, 0); ?></p>
            </div>
        </div>

        <!-- Pending Payout -->
        <div class="bg-white p-6 rounded-[24px] relative overflow-hidden group hover:bg-gray-50/50 transition-colors">
            <div class="absolute top-0 right-0 w-24 h-24 bg-gray-100 rounded-full -mt-6 -mr-6 group-hover:scale-150 transition-transform duration-500 opacity-60"></div>
            <div class="relative z-10">
                <div class="flex items-center justify-between mb-4">
                    <div class="w-10 h-10 rounded-2xl bg-gray-100 flex items-center justify-center">
                        <span class="material-symbols-outlined text-gray-600 text-xl">account_balance_wallet</span>
                    </div>
                    <a href="../finance/index.php" class="text-[10px] text-[#e60000] font-bold hover:underline">จัดการ →</a>
                </div>
                <p class="text-2xl font-black text-gray-800">฿<?php echo number_format($pending_payout, 0); ?></p>
                <p class="text-xs text-gray-400 mt-1">รอโอนให้ร้านค้า</p>
            </div>
        </div>

        <!-- Orders Pending -->
        <div class="bg-white p-6 rounded-[24px] relative overflow-hidden group hover:bg-gray-50/50 transition-colors">
            <div class="absolute top-0 right-0 w-24 h-24 bg-gray-100 rounded-full -mt-6 -mr-6 group-hover:scale-150 transition-transform duration-500 opacity-60"></div>
            <div class="relative z-10">
                <div class="flex items-center justify-between mb-4">
                    <div class="w-10 h-10 rounded-2xl bg-gray-100 flex items-center justify-center">
                        <span class="material-symbols-outlined text-gray-600 text-xl">pending_actions</span>
                    </div>
                    <a href="../orders/index.php" class="text-[10px] text-[#e60000] font-bold hover:underline">จัดการ →</a>
                </div>
                <p class="text-2xl font-black text-gray-800"><?php echo number_format($pending_slip + $orders_paid); ?></p>
                <p class="text-xs text-gray-400 mt-1">Order รอดำเนินการ</p>
                <div class="flex flex-wrap gap-1.5 mt-2">
                    <?php if($pending_slip > 0): ?>
                    <span class="text-[10px] bg-[#e60000] text-white px-2 py-0.5 rounded-full font-bold"><?php echo $pending_slip; ?> สลิป</span>
                    <?php endif; ?>
                    <?php if($orders_paid > 0): ?>
                    <span class="text-[10px] bg-gray-200 text-gray-700 px-2 py-0.5 rounded-full font-bold"><?php echo $orders_paid; ?> รอส่ง</span>
                    <?php endif; ?>
                </div>
            </div>
        </div>

        <!-- Active Products -->
        <div class="bg-white p-6 rounded-[24px] relative overflow-hidden group hover:bg-gray-50/50 transition-colors">
            <div class="absolute top-0 right-0 w-24 h-24 bg-gray-100 rounded-full -mt-6 -mr-6 group-hover:scale-150 transition-transform duration-500 opacity-60"></div>
            <div class="relative z-10">
                <div class="flex items-center justify-between mb-4">
                    <div class="w-10 h-10 rounded-2xl bg-gray-100 flex items-center justify-center">
                        <span class="material-symbols-outlined text-gray-600 text-xl">inventory_2</span>
                    </div>
                    <a href="../products/index.php" class="text-[10px] text-[#e60000] font-bold hover:underline">ดูสินค้า →</a>
                </div>
                <p class="text-2xl font-black text-gray-800"><?php echo number_format($active_products); ?></p>
                <p class="text-xs text-gray-400 mt-1">สินค้าวางขายอยู่</p>
            </div>
        </div>
    </div>

    <!-- ── ROW 2: Chart + Status Breakdown ── -->
    <div class="grid grid-cols-1 lg:grid-cols-3 gap-6 mb-8">

        <!-- Revenue Chart -->
        <div class="lg:col-span-2 bg-white rounded-[24px] p-6 md:p-8">
            <div class="flex justify-between items-center mb-6">
                <div>
                    <h3 class="font-bold text-gray-800 text-base">รายได้ 7 วันล่าสุด</h3>
                    <p class="text-xs text-gray-400 mt-0.5">เฉพาะ Order ที่สำเร็จแล้ว</p>
                </div>
                <div class="flex items-center gap-2">
                    <div class="w-2.5 h-2.5 rounded-full bg-[#e60000]"></div>
                    <span class="text-xs text-gray-400 font-medium">ยอดขาย</span>
                </div>
            </div>
            <div class="h-52">
                <canvas id="revenueChart"></canvas>
            </div>
        </div>

        <!-- Order Status Breakdown -->
        <div class="bg-white rounded-[24px] p-6 md:p-8">
            <h3 class="font-bold text-gray-800 text-base mb-5 flex items-center gap-2">
                <span class="material-symbols-outlined text-gray-400 text-xl">donut_large</span>
                สถานะ Order
            </h3>
            <div class="space-y-3.5">
                <?php
                $status_display = [
                    ['label'=>'รอชำระ',     'key'=>'pending_payment',    'icon'=>'schedule',       'color'=>'bg-gray-300',    'text'=>'text-gray-500'],
                    ['label'=>'รอตรวจสลิป', 'key'=>'pending_slip_check', 'icon'=>'receipt_long',   'color'=>'bg-amber-400',   'text'=>'text-amber-600'],
                    ['label'=>'รอส่งของ',   'key'=>'paid',               'icon'=>'inventory',      'color'=>'bg-blue-400',    'text'=>'text-blue-600'],
                    ['label'=>'กำลังส่ง',   'key'=>'shipping',           'icon'=>'local_shipping', 'color'=>'bg-purple-400',  'text'=>'text-purple-600'],
                    ['label'=>'สำเร็จ',     'key'=>'completed',          'icon'=>'check_circle',   'color'=>'bg-emerald-500', 'text'=>'text-emerald-600'],
                    ['label'=>'ยกเลิก',     'key'=>'cancelled',          'icon'=>'cancel',         'color'=>'bg-red-300',     'text'=>'text-red-500'],
                ];
                foreach($status_display as $s):
                    $count = $order_stats_raw[$s['key']] ?? 0;
                    $pct   = $orders_all > 0 ? round($count / $orders_all * 100) : 0;
                ?>
                <div class="flex items-center gap-3">
                    <span class="material-symbols-outlined text-[15px] <?php echo $s['text']; ?> shrink-0"><?php echo $s['icon']; ?></span>
                    <div class="flex-1 min-w-0">
                        <div class="flex justify-between mb-1.5">
                            <span class="text-xs font-bold text-gray-600"><?php echo $s['label']; ?></span>
                            <span class="text-xs font-black text-gray-800"><?php echo number_format($count); ?></span>
                        </div>
                        <div class="w-full bg-gray-100 rounded-full h-1.5">
                            <div class="<?php echo $s['color']; ?> h-1.5 rounded-full transition-all duration-700" style="width:<?php echo $pct; ?>%"></div>
                        </div>
                    </div>
                    <span class="text-[10px] text-gray-400 w-7 text-right shrink-0"><?php echo $pct; ?>%</span>
                </div>
                <?php endforeach; ?>
            </div>
            <div class="mt-5 pt-4 border-t border-gray-50 flex justify-between items-center">
                <span class="text-xs text-gray-400 font-medium">ทั้งหมด</span>
                <span class="text-xl font-black text-gray-800"><?php echo number_format($orders_all); ?></span>
            </div>
        </div>
    </div>

    <!-- ── ROW 3: Recent Orders + Sidebar ── -->
    <div class="grid grid-cols-1 lg:grid-cols-3 gap-6">

        <!-- Recent Orders -->
        <div class="lg:col-span-2 bg-white rounded-[24px] overflow-hidden">
            <div class="px-6 py-5 border-b border-gray-50 flex justify-between items-center bg-gray-50/30">
                <h3 class="font-bold text-gray-800 text-base flex items-center gap-2">
                    <span class="material-symbols-outlined text-gray-400">receipt_long</span>
                    Order ล่าสุด
                </h3>
                <a href="../orders/index.php"
                   class="bg-gray-100 hover:bg-gray-200 text-gray-600 px-4 py-2 rounded-full text-xs font-bold transition-colors flex items-center gap-1">
                    ดูทั้งหมด
                    <span class="material-symbols-outlined text-sm">arrow_forward</span>
                </a>
            </div>

            <?php if(empty($recent_orders)): ?>
            <div class="flex flex-col items-center justify-center py-16 text-gray-300">
                <span class="material-symbols-outlined text-5xl mb-2">inbox</span>
                <p class="font-bold text-sm">ยังไม่มี Order</p>
            </div>
            <?php else: ?>
            <div class="divide-y divide-gray-50">
                <?php foreach($recent_orders as $o): ?>
                <a href="../orders/detail.php?id=<?php echo $o['id']; ?>"
                   class="flex items-center gap-4 px-6 py-4 hover:bg-gray-50/80 transition-colors group">
                    <div class="w-10 h-10 rounded-2xl bg-gray-100 flex items-center justify-center shrink-0 group-hover:bg-[#e60000]/10 transition-colors">
                        <span class="material-symbols-outlined text-gray-400 text-lg group-hover:text-[#e60000] transition-colors">shopping_bag</span>
                    </div>
                    <div class="flex-1 min-w-0">
                        <div class="flex items-center gap-2 flex-wrap">
                            <span class="font-black text-gray-800 text-sm">#<?php echo htmlspecialchars($o['order_number']); ?></span>
                            <?php echo statusBadge($o['status']); ?>
                        </div>
                        <p class="text-xs text-gray-400 mt-0.5 truncate">
                            <?php echo htmlspecialchars($o['customer_name'] ?: 'ไม่ระบุ'); ?>
                            <?php if($o['first_product']): ?>
                            · <?php echo htmlspecialchars(mb_substr($o['first_product'], 0, 28)); ?>
                            <?php if($o['items_count'] > 1): ?> +<?php echo $o['items_count']-1; ?><?php endif; ?>
                            <?php endif; ?>
                        </p>
                    </div>
                    <div class="text-right shrink-0">
                        <p class="font-black text-gray-800 text-sm">฿<?php echo number_format($o['total_amount']); ?></p>
                        <p class="text-[10px] text-gray-400 mt-0.5"><?php echo date('d/m H:i', strtotime($o['created_at'])); ?></p>
                    </div>
                    <span class="material-symbols-outlined text-gray-200 text-lg group-hover:text-[#e60000] group-hover:translate-x-0.5 transition-all">chevron_right</span>
                </a>
                <?php endforeach; ?>
            </div>
            <?php endif; ?>
        </div>

        <!-- Right Column -->
        <div class="space-y-5">

            <!-- Quick Actions -->
            <div class="bg-white rounded-[24px] p-6">
                <h3 class="font-bold text-gray-800 text-sm mb-4 flex items-center gap-2">
                    <span class="material-symbols-outlined text-[#e60000] text-xl">bolt</span>
                    Quick Actions
                </h3>
                <div class="grid grid-cols-2 gap-2">
                    <a href="../orders/index.php?status=pending_slip_check"
                       class="flex flex-col items-center gap-2 p-3.5 bg-gray-100 hover:bg-[#e60000]/10 rounded-2xl text-center transition-colors relative group">
                        <span class="material-symbols-outlined text-gray-500 group-hover:text-[#e60000] text-2xl transition-colors">receipt_long</span>
                        <span class="text-[11px] font-bold text-gray-700 group-hover:text-[#e60000] transition-colors">ตรวจสลิป</span>
                        <?php if($pending_slip > 0): ?>
                        <span class="absolute -top-1.5 -right-1.5 bg-[#e60000] text-white text-[9px] font-black w-5 h-5 rounded-full flex items-center justify-center"><?php echo $pending_slip; ?></span>
                        <?php endif; ?>
                    </a>
                    <a href="../finance/index.php"
                       class="flex flex-col items-center gap-2 p-3.5 bg-gray-100 hover:bg-[#e60000]/10 rounded-2xl text-center transition-colors group">
                        <span class="material-symbols-outlined text-gray-500 group-hover:text-[#e60000] text-2xl transition-colors">payments</span>
                        <span class="text-[11px] font-bold text-gray-700 group-hover:text-[#e60000] transition-colors">โอนเงินร้านค้า</span>
                    </a>
                    <a href="../orders/index.php?status=paid"
                       class="flex flex-col items-center gap-2 p-3.5 bg-gray-100 hover:bg-[#e60000]/10 rounded-2xl text-center transition-colors relative group">
                        <span class="material-symbols-outlined text-gray-500 group-hover:text-[#e60000] text-2xl transition-colors">inventory</span>
                        <span class="text-[11px] font-bold text-gray-700 group-hover:text-[#e60000] transition-colors">รอจัดส่ง</span>
                        <?php if($orders_paid > 0): ?>
                        <span class="absolute -top-1.5 -right-1.5 bg-[#e60000] text-white text-[9px] font-black w-5 h-5 rounded-full flex items-center justify-center"><?php echo $orders_paid; ?></span>
                        <?php endif; ?>
                    </a>
                    <a href="../products/index.php"
                       class="flex flex-col items-center gap-2 p-3.5 bg-gray-100 hover:bg-[#e60000]/10 rounded-2xl text-center transition-colors group">
                        <span class="material-symbols-outlined text-gray-500 group-hover:text-[#e60000] text-2xl transition-colors">add_box</span>
                        <span class="text-[11px] font-bold text-gray-700 group-hover:text-[#e60000] transition-colors">จัดการสินค้า</span>
                    </a>
                </div>
            </div>

            <!-- Platform Stats -->
            <div class="bg-white rounded-[24px] p-6">
                <h3 class="font-bold text-gray-800 text-sm mb-5 flex items-center gap-2">
                    <span class="material-symbols-outlined text-gray-400 text-xl">analytics</span>
                    ภาพรวม Platform
                </h3>
                <div class="space-y-4">
                    <?php
                    $platform_stats = [
                        ['label'=>'ร้านค้า (Verified)', 'val'=>$active_sellers,  'icon'=>'storefront',  'bg'=>'bg-gray-100',   'text'=>'text-gray-600'],
                        ['label'=>'ลูกค้าทั้งหมด',     'val'=>$total_buyers,    'icon'=>'group',       'bg'=>'bg-gray-100',   'text'=>'text-gray-600'],
                        ['label'=>'สินค้าวางขาย',       'val'=>$active_products, 'icon'=>'inventory_2', 'bg'=>'bg-gray-100',   'text'=>'text-gray-600'],
                        ['label'=>'Order สำเร็จ',        'val'=>$orders_done,     'icon'=>'check_circle','bg'=>'bg-gray-100',   'text'=>'text-[#e60000]'],
                    ];
                    foreach($platform_stats as $ps): ?>
                    <div class="flex items-center justify-between">
                        <div class="flex items-center gap-3">
                            <div class="w-8 h-8 rounded-xl <?php echo $ps['bg']; ?> flex items-center justify-center shrink-0">
                                <span class="material-symbols-outlined <?php echo $ps['text']; ?> text-[16px]"><?php echo $ps['icon']; ?></span>
                            </div>
                            <span class="text-xs text-gray-600 font-medium"><?php echo $ps['label']; ?></span>
                        </div>
                        <span class="font-black text-gray-800 text-sm"><?php echo number_format($ps['val']); ?></span>
                    </div>
                    <?php endforeach; ?>
                    <?php if($pending_refunds > 0): ?>
                    <div class="flex items-center justify-between pt-3 border-t border-gray-100">
                        <div class="flex items-center gap-3">
                            <div class="w-8 h-8 rounded-xl bg-gray-100 flex items-center justify-center shrink-0">
                                <span class="material-symbols-outlined text-[#e60000] text-[16px]">assignment_return</span>
                            </div>
                            <span class="text-xs text-gray-600 font-medium">รอคืนเงิน</span>
                        </div>
                        <span class="font-black text-[#e60000] text-sm"><?php echo number_format($pending_refunds); ?></span>
                    </div>
                    <?php endif; ?>
                </div>
            </div>

            <!-- Payout CTA (แสดงเมื่อมียอดค้าง) -->
            <?php if($pending_payout > 0): ?>
            <a href="../finance/index.php"
               class="block bg-gray-800 text-white rounded-[24px] p-6 hover:bg-gray-900 transition-all group">
                <div class="flex items-center gap-2 mb-3">
                    <span class="material-symbols-outlined text-white/80 text-xl">account_balance_wallet</span>
                    <span class="text-sm font-bold">ยังไม่ได้โอนเงินร้านค้า</span>
                </div>
                <p class="text-2xl font-black">฿<?php echo number_format($pending_payout, 0); ?></p>
                <p class="text-xs text-white/70 mt-1">คลิกเพื่อไปหน้า Finance</p>
                <div class="mt-3 flex items-center gap-1 text-xs font-bold text-white/70 group-hover:text-white transition-colors">
                    ไปที่ Finance
                    <span class="material-symbols-outlined text-sm group-hover:translate-x-0.5 transition-transform">arrow_forward</span>
                </div>
            </a>
            <?php endif; ?>

        </div>
    </div>
</div>

<script>
const ctx = document.getElementById('revenueChart').getContext('2d');
const labels = <?php echo json_encode($chart_labels); ?>;
const values = <?php echo json_encode($chart_values); ?>;

const gradient = ctx.createLinearGradient(0, 0, 0, 200);
gradient.addColorStop(0, 'rgba(230,0,0,0.12)');
gradient.addColorStop(1, 'rgba(230,0,0,0)');

new Chart(ctx, {
    type: 'line',
    data: {
        labels,
        datasets: [{
            data: values,
            borderColor: '#e60000',
            borderWidth: 2.5,
            backgroundColor: gradient,
            fill: true,
            tension: 0.4,
            pointBackgroundColor: '#e60000',
            pointRadius: 4,
            pointHoverRadius: 6,
            pointBorderColor: '#fff',
            pointBorderWidth: 2,
        }]
    },
    options: {
        responsive: true,
        maintainAspectRatio: false,
        plugins: {
            legend: { display: false },
            tooltip: {
                backgroundColor: '#111827',
                titleColor: '#fff',
                bodyColor: '#9ca3af',
                padding: 12,
                cornerRadius: 12,
                callbacks: {
                    label: c => '฿' + c.parsed.y.toLocaleString('th-TH')
                }
            }
        },
        scales: {
            x: {
                grid: { display: false },
                border: { display: false },
                ticks: { font: { size: 11 }, color: '#9ca3af' }
            },
            y: {
                grid: { color: '#f3f4f6' },
                border: { display: false },
                ticks: {
                    font: { size: 11 }, color: '#9ca3af',
                    callback: v => '฿' + (v >= 1000 ? Math.floor(v/1000)+'k' : v)
                }
            }
        }
    }
});
</script>

<?php require_once '../../includes/footer.php'; ?>
