<?php
// GPPRAT/dashboard.php

session_start();
require_once 'config/config.php';
require_once 'config/database.php';
require_once 'includes/functions.php';

// Check Login
if (!isset($_SESSION['user_id'])) {
    header("Location: login.php");
    exit();
}

$user_id = $_SESSION['user_id'];

// 1. Fetch User Info
$stmt = $pdo->prepare("SELECT * FROM users WHERE id = ?");
$stmt->execute([$user_id]);
$user = $stmt->fetch();

// 2. Fetch Orders Stats
$stmt_orders = $pdo->prepare("SELECT COUNT(*) FROM orders WHERE user_id = ?");
$stmt_orders->execute([$user_id]);
$total_orders = $stmt_orders->fetchColumn();

$stmt_recent = $pdo->prepare("SELECT * FROM orders WHERE user_id = ? ORDER BY created_at DESC LIMIT 5");
$stmt_recent->execute([$user_id]);
$recent_orders = $stmt_recent->fetchAll(PDO::FETCH_ASSOC);

// 3. Fetch Seller Stats (ถ้าเป็นคนขาย)
$wallet_balance = $user['wallet_balance'] ?? 0;
$seller_stats = ['total_products' => 0, 'total_views' => 0, 'total_clicks' => 0];

// ข้อมูลสำหรับวาดกราฟ 7 วันย้อนหลัง
$chart_labels = [];
$chart_clicks_data = [];

if ($user['role'] == 'seller') {
    // ✅ แก้ไขชื่อคอลัมน์จาก views เป็น view_count ให้ตรงกับฐานข้อมูล
    $stmt_prod = $pdo->prepare("SELECT COUNT(*) as cnt, SUM(view_count) as views FROM products WHERE seller_id = ?");
    $stmt_prod->execute([$user_id]);
    $res = $stmt_prod->fetch();
    $seller_stats['total_products'] = $res['cnt'] ?? 0;
    $seller_stats['total_views'] = $res['views'] ?? 0;

    // ดึงยอดคลิก (รวมทั้งหมด)
    try {
        $stmt_clicks = $pdo->prepare("SELECT COUNT(*) FROM product_clicks pc JOIN products p ON pc.product_id = p.id WHERE p.seller_id = ?");
        $stmt_clicks->execute([$user_id]);
        $seller_stats['total_clicks'] = $stmt_clicks->fetchColumn();
    } catch (PDOException $e) {}

    // ดึงข้อมูลคลิก 7 วันย้อนหลัง สำหรับวาดกราฟ
    for ($i = 6; $i >= 0; $i--) {
        $date = date('Y-m-d', strtotime("-$i days"));
        $display_date = date('d/m', strtotime($date));
        $chart_labels[] = $display_date;
        
        $daily_clicks = 0;
        try {
            $stmt_daily = $pdo->prepare("SELECT COUNT(*) FROM product_clicks pc JOIN products p ON pc.product_id = p.id WHERE p.seller_id = ? AND DATE(pc.created_at) = ?");
            $stmt_daily->execute([$user_id, $date]);
            $daily_clicks = $stmt_daily->fetchColumn();
        } catch (PDOException $e) {}
        
        $chart_clicks_data[] = $daily_clicks;
    }
}

// 4. Fetch My Garage Data (เช็คว่ามีรถคันหลักหรือไม่)
$primary_vehicle = null;
$garage_products = [];
try {
    $stmt_garage = $pdo->prepare("SELECT * FROM user_garage WHERE user_id = ? AND is_primary = 1 LIMIT 1");
    $stmt_garage->execute([$user_id]);
    $primary_vehicle = $stmt_garage->fetch(PDO::FETCH_ASSOC);

    if ($primary_vehicle) {
        $search_term = '%"' . $primary_vehicle['model_name'] . '"%';
        $stmt_gp = $pdo->prepare("
            SELECT p.id, p.name, p.price, p.condition_type, p.images, b.name as brand_name
            FROM products p
            LEFT JOIN brands b ON p.brand_id = b.id
            WHERE p.status = 'active' 
            AND (p.compatible_models LIKE ? OR p.compatible_models LIKE '%\"Universal\"%')
            ORDER BY p.is_recommended DESC, p.created_at DESC
            LIMIT 4
        ");
        $stmt_gp->execute([$search_term]);
        $garage_products = $stmt_gp->fetchAll(PDO::FETCH_ASSOC);
    }
} catch (PDOException $e) {}

// ฟังก์ชันทำป้ายสถานะคำสั่งซื้อ
function getOrderStatusBadge($status) {
    switch($status) {
        case 'pending_payment': return '<span class="bg-orange-50 text-orange-600 px-3 py-1 rounded-full text-[11px] font-bold border border-orange-100">รอชำระเงิน</span>';
        case 'pending_slip_check': return '<span class="bg-amber-50 text-amber-600 px-3 py-1 rounded-full text-[11px] font-bold border border-amber-100">รอตรวจสลิป</span>';
        case 'paid': return '<span class="bg-blue-50 text-blue-600 px-3 py-1 rounded-full text-[11px] font-bold border border-blue-100">รอจัดส่ง</span>';
        case 'shipping': return '<span class="bg-purple-50 text-purple-600 px-3 py-1 rounded-full text-[11px] font-bold border border-purple-100">กำลังจัดส่ง</span>';
        case 'completed': return '<span class="bg-emerald-50 text-emerald-600 px-3 py-1 rounded-full text-[11px] font-bold border border-emerald-100">สำเร็จ</span>';
        case 'cancelled': return '<span class="bg-red-50 text-[#e60000] px-3 py-1 rounded-full text-[11px] font-bold border border-red-100">ยกเลิก</span>';
        default: return '<span class="bg-gray-100 text-gray-600 px-3 py-1 rounded-full text-[11px] font-bold">'.$status.'</span>';
    }
}

$page_title = "ภาพรวมบัญชี | GP.Parts";
require_once 'includes/header.php';
?>

<script src="https://cdn.jsdelivr.net/npm/chart.js"></script>

<main class="bg-[#f8fafc] min-h-screen pb-12">
    <div class="w-full max-w-[1440px] mx-auto px-4 md:px-6 py-8 font-sans">
        
        <nav class="flex items-center gap-2 text-sm text-gray-500 mb-6">
            <a href="index.php" class="hover:text-[#e60000] transition-colors">หน้าแรก</a>
            <span class="material-symbols-outlined text-[16px]">chevron_right</span>
            <span class="text-gray-800 font-medium">ภาพรวมบัญชี</span>
        </nav>
        
        <div class="flex flex-col lg:flex-row gap-8">
            
            <aside class="hidden lg:block lg:w-1/4 flex-shrink-0">
                <?php require_once 'includes/user_sidebar.php'; ?>
            </aside>

            <div class="flex-1 lg:w-3/4 min-w-0 space-y-8">
                
                <div class="bg-gradient-to-r from-gray-900 to-gray-800 rounded-[24px] p-8 text-white relative overflow-hidden shadow-lg border-none">
                    <div class="absolute right-0 top-0 h-full w-1/2 bg-white/5 skew-x-12 transform translate-x-20"></div>
                    <div class="relative z-10 flex flex-col md:flex-row md:items-center justify-between gap-6">
                        <div>
                            <h1 class="text-3xl font-black mb-2 flex items-center gap-2">
                                สวัสดี, <?php echo htmlspecialchars($user['name']); ?> 👋
                            </h1>
                            <p class="text-gray-400 text-sm">ยินดีต้อนรับสู่ศูนย์จัดการบัญชีของคุณ</p>
                        </div>
                        <div class="flex flex-wrap gap-3">
                            <a href="marketplace.php" class="bg-[#e60000] hover:bg-red-700 text-white px-6 py-3 rounded-full text-sm font-bold transition-all shadow-md flex items-center gap-2 transform hover:-translate-y-0.5">
                                <span class="material-symbols-outlined text-[20px]">shopping_cart</span> ไปช้อปปิ้ง
                            </a>
                            <?php if($user['role'] == 'seller'): ?>
                            <a href="seller-inventory.php" class="bg-white/10 hover:bg-white/20 text-white px-6 py-3 rounded-full text-sm font-bold transition-all border border-white/10 flex items-center gap-2 backdrop-blur-sm">
                                <span class="material-symbols-outlined text-[20px]">storefront</span> จัดการร้านค้า
                            </a>
                            <?php endif; ?>
                        </div>
                    </div>
                </div>

                <?php if($user['role'] == 'seller'): ?>
                <div class="space-y-5">
                    <h3 class="font-bold text-gray-800 text-lg flex items-center gap-2">
                        <span class="material-symbols-outlined text-orange-500">insights</span>
                        สถิติร้านค้าของคุณ
                    </h3>
                    
                    <div class="grid grid-cols-2 md:grid-cols-4 gap-4 md:gap-5">
                        <div class="bg-white p-6 rounded-[24px] shadow-[0_4px_20px_rgba(0,0,0,0.03)] border border-gray-100 flex flex-col justify-center relative overflow-hidden group">
                            <div class="w-12 h-12 rounded-full bg-emerald-50 text-emerald-500 flex items-center justify-center mb-3 group-hover:scale-110 transition-transform">
                                <span class="material-symbols-outlined">account_balance_wallet</span>
                            </div>
                            <p class="text-xs text-gray-500 font-bold mb-1">ยอดเงินในวอลเล็ต</p>
                            <p class="text-2xl font-black text-gray-900">฿<?php echo number_format($wallet_balance); ?></p>
                        </div>

                        <div class="bg-white p-6 rounded-[24px] shadow-[0_4px_20px_rgba(0,0,0,0.03)] border border-gray-100 flex flex-col justify-center group">
                            <div class="w-12 h-12 rounded-full bg-blue-50 text-blue-500 flex items-center justify-center mb-3 group-hover:scale-110 transition-transform">
                                <span class="material-symbols-outlined">inventory_2</span>
                            </div>
                            <p class="text-xs text-gray-500 font-bold mb-1">สินค้าที่ฝากขาย</p>
                            <p class="text-2xl font-black text-gray-900"><?php echo number_format($seller_stats['total_products']); ?> <span class="text-sm font-normal text-gray-400">รายการ</span></p>
                        </div>

                        <div class="bg-white p-6 rounded-[24px] shadow-[0_4px_20px_rgba(0,0,0,0.03)] border border-gray-100 flex flex-col justify-center group">
                            <div class="w-12 h-12 rounded-full bg-purple-50 text-purple-500 flex items-center justify-center mb-3 group-hover:scale-110 transition-transform">
                                <span class="material-symbols-outlined">visibility</span>
                            </div>
                            <p class="text-xs text-gray-500 font-bold mb-1">ยอดผู้เข้าชมรวม</p>
                            <p class="text-2xl font-black text-gray-900"><?php echo number_format($seller_stats['total_views']); ?> <span class="text-sm font-normal text-gray-400">ครั้ง</span></p>
                        </div>

                        <div class="bg-white p-6 rounded-[24px] shadow-[0_4px_20px_rgba(0,0,0,0.03)] border border-gray-100 flex flex-col justify-center group">
                            <div class="w-12 h-12 rounded-full bg-orange-50 text-orange-500 flex items-center justify-center mb-3 group-hover:scale-110 transition-transform">
                                <span class="material-symbols-outlined">ads_click</span>
                            </div>
                            <p class="text-xs text-gray-500 font-bold mb-1">ยอดคลิกดูสินค้า</p>
                            <p class="text-2xl font-black text-gray-900"><?php echo number_format($seller_stats['total_clicks']); ?> <span class="text-sm font-normal text-gray-400">ครั้ง</span></p>
                        </div>
                    </div>

                    <div class="bg-white p-6 md:p-8 rounded-[24px] shadow-[0_4px_20px_rgba(0,0,0,0.03)] border border-gray-100 mt-4">
                        <div class="flex items-center justify-between mb-6">
                            <div>
                                <h4 class="font-bold text-gray-900 text-lg">แนวโน้มผู้เข้าชม (7 วันล่าสุด)</h4>
                                <p class="text-xs text-gray-500 mt-1">จำนวนครั้งที่ลูกค้าคลิกดูสินค้าของคุณในแต่ละวัน</p>
                            </div>
                            <span class="material-symbols-outlined text-gray-300 text-3xl">trending_up</span>
                        </div>
                        <div class="w-full h-[250px] relative">
                            <canvas id="sellerPerformanceChart"></canvas>
                        </div>
                    </div>
                </div>
                <?php endif; ?>

                <div class="grid grid-cols-1 md:grid-cols-2 gap-8">
                    <div class="bg-white rounded-[24px] border border-gray-100 p-6 md:p-8 shadow-[0_4px_20px_rgba(0,0,0,0.03)] flex flex-col h-full">
                        <div class="flex items-center justify-between mb-6">
                            <h3 class="font-bold text-gray-900 text-lg flex items-center gap-2">
                                <span class="material-symbols-outlined text-[#e60000]">receipt_long</span>
                                คำสั่งซื้อล่าสุด
                            </h3>
                            <a href="orders.php" class="text-sm font-bold text-gray-500 hover:text-[#e60000] flex items-center gap-1 bg-gray-50 px-4 py-1.5 rounded-full transition-colors">
                                ดูทั้งหมด <span class="material-symbols-outlined text-[16px]">arrow_forward</span>
                            </a>
                        </div>

                        <?php if(empty($recent_orders)): ?>
                            <div class="flex-1 flex flex-col items-center justify-center py-10 text-center">
                                <div class="w-16 h-16 bg-gray-50 rounded-full flex items-center justify-center text-gray-300 mb-3">
                                    <span class="material-symbols-outlined text-3xl">inbox</span>
                                </div>
                                <p class="text-gray-500 font-bold">ยังไม่มีรายการสั่งซื้อ</p>
                                <a href="marketplace.php" class="text-sm text-[#e60000] hover:underline mt-2">ไปเลือกซื้อสินค้ากันเลย!</a>
                            </div>
                        <?php else: ?>
                            <div class="space-y-4 flex-1">
                                <?php foreach($recent_orders as $o): ?>
                                <a href="order-detail.php?id=<?= $o['id'] ?>" class="flex items-center justify-between p-4 bg-gray-50 hover:bg-[#fff5f5] hover:border-[#ffe5e5] rounded-[16px] transition-colors border border-transparent group">
                                    <div class="flex items-center gap-4">
                                        <div class="w-12 h-12 rounded-full bg-white shadow-sm flex items-center justify-center text-[#e60000] shrink-0">
                                            <span class="material-symbols-outlined">local_mall</span>
                                        </div>
                                        <div>
                                            <p class="font-black text-sm text-gray-900 group-hover:text-[#e60000] transition-colors">#<?php echo $o['order_number']; ?></p>
                                            <p class="text-xs text-gray-500 mt-0.5 flex items-center gap-1">
                                                <span class="material-symbols-outlined text-[12px]">schedule</span>
                                                <?php echo date('d/m/Y H:i', strtotime($o['created_at'])); ?>
                                            </p>
                                        </div>
                                    </div>
                                    <div class="text-right">
                                        <p class="text-sm font-black text-gray-900 mb-1">฿<?php echo number_format($o['total_amount']); ?></p>
                                        <?php echo getOrderStatusBadge($o['status']); ?>
                                    </div>
                                </a>
                                <?php endforeach; ?>
                            </div>
                        <?php endif; ?>
                    </div>

                    <div class="h-full">
                        <?php if ($primary_vehicle): ?>
                            <div class="bg-white rounded-[24px] border border-gray-100 p-6 md:p-8 shadow-[0_4px_20px_rgba(0,0,0,0.03)] h-full flex flex-col">
                                <div class="flex items-center justify-between mb-6">
                                    <h3 class="font-bold text-gray-900 text-lg flex items-center gap-2">
                                        <span class="material-symbols-outlined text-emerald-500">verified</span>
                                        อะไหล่สำหรับรถคุณ
                                    </h3>
                                    <a href="my-garage.php" class="w-8 h-8 rounded-full bg-gray-50 text-gray-500 flex items-center justify-center hover:bg-[#e60000] hover:text-white transition-colors">
                                        <span class="material-symbols-outlined text-[18px]">edit</span>
                                    </a>
                                </div>
                                
                                <p class="text-xs text-gray-500 font-bold mb-4 bg-gray-50 inline-block px-3 py-1.5 rounded-full border border-gray-100">
                                    รุ่นรถของคุณ: <span class="text-gray-900"><?= htmlspecialchars($primary_vehicle['brand'] . ' ' . $primary_vehicle['model_name']) ?></span>
                                </p>

                                <?php if(empty($garage_products)): ?>
                                    <div class="flex-1 flex flex-col items-center justify-center py-6 text-center">
                                        <span class="material-symbols-outlined text-4xl text-gray-300 mb-2">search_off</span>
                                        <p class="text-gray-500 text-sm">ยังไม่มีอะไหล่ตรงรุ่นในขณะนี้</p>
                                    </div>
                                <?php else: ?>
                                    <div class="grid grid-cols-2 gap-3 flex-1">
                                        <?php foreach($garage_products as $gp): 
                                            $imgs = json_decode($gp['images'], true);
                                            $g_img = !empty($imgs) ? $imgs[0] : 'assets/images/no-image.png';
                                        ?>
                                        <a href="product-detail.php?id=<?= $gp['id'] ?>" class="border border-gray-100 rounded-[16px] overflow-hidden group hover:border-[#e60000] transition-colors flex flex-col">
                                            <div class="aspect-square bg-gray-50 overflow-hidden relative">
                                                <img src="<?= $g_img ?>" class="w-full h-full object-cover group-hover:scale-105 transition-transform">
                                            </div>
                                            <div class="p-3 bg-white flex-1 flex flex-col justify-between">
                                                <h4 class="text-[12px] font-bold text-gray-800 line-clamp-2 leading-tight group-hover:text-[#e60000] transition-colors mb-2"><?= htmlspecialchars($gp['name']) ?></h4>
                                                <p class="text-[#e60000] font-black text-sm">฿<?= number_format($gp['price']) ?></p>
                                            </div>
                                        </a>
                                        <?php endforeach; ?>
                                    </div>
                                <?php endif; ?>
                            </div>

                        <?php else: ?>
                            <div class="bg-gradient-to-br from-gray-900 to-gray-800 rounded-[24px] border-none p-8 shadow-[0_10px_30px_rgba(230,0,0,0.15)] h-full flex flex-col justify-center items-center text-center relative overflow-hidden group">
                                <div class="absolute -top-20 -right-20 w-64 h-64 bg-[#e60000] opacity-20 blur-[60px] rounded-full pointer-events-none group-hover:opacity-40 transition-opacity duration-700"></div>
                                <div class="absolute -bottom-20 -left-20 w-40 h-40 bg-blue-500 opacity-20 blur-[50px] rounded-full pointer-events-none"></div>

                                <div class="w-20 h-20 bg-white/10 rounded-full flex items-center justify-center text-[#e60000] mb-5 backdrop-blur-sm shadow-[0_0_30px_rgba(230,0,0,0.2)]">
                                    <span class="material-symbols-outlined text-[40px]">two_wheeler</span>
                                </div>
                                <h3 class="text-2xl font-black text-white mb-2 leading-tight">เพิ่มรถของคุณลงใน<br><span class="text-[#e60000]">My Garage</span></h3>
                                <p class="text-gray-300 text-sm mb-8 leading-relaxed max-w-[250px]">
                                    ปรึกษาปัญหาอะไหล่กับช่าง AI ฟรี! และรับการแนะนำสินค้าที่ใส่กับรถคุณได้พอดีเป๊ะ
                                </p>
                                <a href="my-garage.php" class="bg-[#e60000] text-white px-8 py-3.5 rounded-full text-sm font-bold hover:bg-red-700 transition-all shadow-lg flex items-center gap-2 transform hover:-translate-y-1">
                                    <span class="material-symbols-outlined text-[18px]">add_circle</span>
                                    เพิ่มรถคันแรกเลย
                                </a>
                            </div>
                        <?php endif; ?>
                    </div>
                </div>

            </div>
        </div>
    </div>
</main>

<div class="lg:hidden fixed bottom-0 left-0 right-0 bg-white border-t border-gray-100 p-2 z-50 flex justify-around pb-safe shadow-[0_-5px_20px_rgba(0,0,0,0.03)]">
    <a href="dashboard.php" class="flex flex-col items-center p-2 text-[#e60000]">
        <span class="material-symbols-outlined">dashboard</span>
        <span class="text-[10px] font-bold mt-1">ภาพรวม</span>
    </a>
    <a href="orders.php" class="flex flex-col items-center p-2 text-gray-400 hover:text-[#e60000] transition-colors">
        <span class="material-symbols-outlined">receipt_long</span>
        <span class="text-[10px] font-bold mt-1">คำสั่งซื้อ</span>
    </a>
    <a href="my-garage.php" class="flex flex-col items-center p-2 text-gray-400 hover:text-[#e60000] transition-colors">
        <span class="material-symbols-outlined">two_wheeler</span>
        <span class="text-[10px] font-bold mt-1">รถของฉัน</span>
    </a>
    <a href="profile.php" class="flex flex-col items-center p-2 text-gray-400 hover:text-[#e60000] transition-colors">
        <span class="material-symbols-outlined">person</span>
        <span class="text-[10px] font-bold mt-1">โปรไฟล์</span>
    </a>
</div>

<?php if($user['role'] == 'seller'): ?>
<script>
// วาดกราฟด้วย Chart.js
document.addEventListener('DOMContentLoaded', function() {
    const ctx = document.getElementById('sellerPerformanceChart').getContext('2d');
    
    let gradient = ctx.createLinearGradient(0, 0, 0, 300);
    gradient.addColorStop(0, 'rgba(230, 0, 0, 0.2)');
    gradient.addColorStop(1, 'rgba(230, 0, 0, 0)');

    new Chart(ctx, {
        type: 'line',
        data: {
            labels: <?php echo json_encode($chart_labels); ?>,
            datasets: [{
                label: 'ยอดคลิกดูสินค้า',
                data: <?php echo json_encode($chart_clicks_data); ?>,
                borderColor: '#e60000',
                backgroundColor: gradient,
                borderWidth: 3,
                pointBackgroundColor: '#ffffff',
                pointBorderColor: '#e60000',
                pointBorderWidth: 2,
                pointRadius: 4,
                pointHoverRadius: 6,
                fill: true,
                tension: 0.4
            }]
        },
        options: {
            responsive: true,
            maintainAspectRatio: false,
            plugins: {
                legend: { display: false },
                tooltip: {
                    backgroundColor: 'rgba(17, 24, 39, 0.9)',
                    titleFont: { size: 13, family: "'Prompt', sans-serif" },
                    bodyFont: { size: 14, weight: 'bold', family: "'Prompt', sans-serif" },
                    padding: 12,
                    cornerRadius: 8,
                    displayColors: false
                }
            },
            scales: {
                y: {
                    beginAtZero: true,
                    ticks: { precision: 0, font: { family: "'Prompt', sans-serif" } },
                    grid: { color: '#f1f5f9', drawBorder: false }
                },
                x: {
                    ticks: { font: { family: "'Prompt', sans-serif", size: 12 } },
                    grid: { display: false, drawBorder: false }
                }
            },
            interaction: {
                intersect: false,
                mode: 'index',
            },
        }
    });
});
</script>
<?php endif; ?>

<?php require_once 'includes/footer.php'; ?>