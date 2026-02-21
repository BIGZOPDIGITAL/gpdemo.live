<?php
// admin/modules/analytics-pro/index.php
session_start();
require_once '../../../config/database.php';
require_once '../../includes/header.php';

if (!isset($_SESSION['admin_logged_in'])) { 
    header("Location: ../../login.php"); 
    exit(); 
}

// Get summary stats (7 days default)
$days = 7;

// Total Views
$stmt_views = $pdo->prepare("SELECT COUNT(*) FROM product_views WHERE created_at > DATE_SUB(NOW(), INTERVAL ? DAY)");
$stmt_views->execute([$days]);
$total_views = $stmt_views->fetchColumn();

// Total Clicks
$stmt_clicks = $pdo->prepare("SELECT COUNT(*) FROM product_clicks WHERE created_at > DATE_SUB(NOW(), INTERVAL ? DAY)");
$stmt_clicks->execute([$days]);
$total_clicks = $stmt_clicks->fetchColumn();

// CTR
$ctr = $total_views > 0 ? round(($total_clicks / $total_views) * 100, 2) : 0;

// Total Searches
$stmt_searches = $pdo->prepare("SELECT COUNT(*) FROM search_logs WHERE created_at > DATE_SUB(NOW(), INTERVAL ? DAY)");
$stmt_searches->execute([$days]);
$total_searches = $stmt_searches->fetchColumn();

// Zero Result Searches
$stmt_zero = $pdo->prepare("SELECT COUNT(*) FROM search_logs WHERE result_count = 0 AND created_at > DATE_SUB(NOW(), INTERVAL ? DAY)");
$stmt_zero->execute([$days]);
$zero_results = $stmt_zero->fetchColumn();

// AI Quota
$stmt_quota = $pdo->prepare("SELECT COUNT(*) FROM analytics_ai_logs WHERE DATE(created_at) = CURDATE()");
$stmt_quota->execute();
$ai_used_today = $stmt_quota->fetchColumn();
$ai_quota_limit = 1500;
$ai_remaining = max(0, $ai_quota_limit - $ai_used_today);
?>

<div class="p-6 bg-[#f8fafc] min-h-screen">
    
    <!-- Header -->
    <div class="flex justify-between items-center mb-8">
        <div>
            <h1 class="text-2xl font-black text-gray-800 tracking-tight flex items-center gap-3">
                <span class="material-symbols-outlined text-gray-400">analytics</span>
                Analytics Pro
            </h1>
            <p class="text-sm text-gray-500 font-medium mt-1">
                AI-Powered Analytics Dashboard
                <span class="inline-flex items-center gap-1 ml-2 px-2 py-0.5 rounded-full bg-emerald-100 text-emerald-700 text-xs font-bold">
                    <span class="material-symbols-outlined text-xs">bolt</span>
                    <?= $ai_remaining ?>/<?= $ai_quota_limit ?>
                </span>
            </p>
        </div>
        <div class="flex items-center gap-2">
            <button onclick="setDays(7)" id="btn-7" class="px-4 py-2 rounded-full text-sm font-bold bg-[#e60000] text-white transition-all">7 วัน</button>
            <button onclick="setDays(30)" id="btn-30" class="px-4 py-2 rounded-full text-sm font-bold bg-white text-gray-500 hover:bg-gray-50 transition-all">30 วัน</button>
            <button onclick="setDays(90)" id="btn-90" class="px-4 py-2 rounded-full text-sm font-bold bg-white text-gray-500 hover:bg-gray-50 transition-all">90 วัน</button>
        </div>
    </div>

    <!-- KPI Cards Row 1 -->
    <div class="grid grid-cols-1 md:grid-cols-4 gap-4 mb-4">
        <!-- Total Views -->
        <div class="bg-white p-5 rounded-2xl">
            <div class="flex items-center justify-between">
                <div>
                    <p class="text-xs font-bold text-gray-400 uppercase tracking-wider mb-1 flex items-center gap-1">
                        ยอดดู
                        <span class="help-icon" data-help="จำนวนครั้งที่สินค้าถูกแสดงบนหน้าเว็บ รวมทุกสินค้าในช่วงเวลาที่เลือก ยิ่งสูงแสดงว่าเว็บมี Traffic ดี">?</span>
                    </p>
                    <h2 class="text-2xl font-black text-gray-900" id="stat-views"><?= number_format($total_views) ?></h2>
                    <p class="text-xs text-gray-400 mt-1">ครั้ง</p>
                </div>
                <div class="w-12 h-12 rounded-full bg-blue-50 flex items-center justify-center">
                    <span class="material-symbols-outlined text-blue-500 text-2xl">visibility</span>
                </div>
            </div>
        </div>

        <!-- Total Clicks -->
        <div class="bg-white p-5 rounded-2xl">
            <div class="flex items-center justify-between">
                <div>
                    <p class="text-xs font-bold text-gray-400 uppercase tracking-wider mb-1 flex items-center gap-1">
                        ยอดคลิก
                        <span class="help-icon" data-help="จำนวนครั้งที่ลูกค้าคลิกเข้าดูรายละเอียดสินค้า ยิ่งสูงแสดงว่าสินค้าน่าสนใจ หากต่ำควรปรับปรุงรูปภาพหรือชื่อสินค้า">?</span>
                    </p>
                    <h2 class="text-2xl font-black text-gray-900" id="stat-clicks"><?= number_format($total_clicks) ?></h2>
                    <p class="text-xs text-gray-400 mt-1">ครั้ง</p>
                </div>
                <div class="w-12 h-12 rounded-full bg-purple-50 flex items-center justify-center">
                    <span class="material-symbols-outlined text-purple-500 text-2xl">touch_app</span>
                </div>
            </div>
        </div>

        <!-- CTR -->
        <div class="bg-white p-5 rounded-2xl">
            <div class="flex items-center justify-between">
                <div>
                    <p class="text-xs font-bold text-gray-400 uppercase tracking-wider mb-1 flex items-center gap-1">
                        อัตราคลิก
                        <span class="help-icon" data-help="CTR (Click-Through Rate) = คลิก ÷ ดู × 100 ค่าเฉลี่ยที่ดีคือ 3-10% หากต่ำกว่านี้ควรปรับปรุงการแสดงผลสินค้า">?</span>
                    </p>
                    <h2 class="text-2xl font-black text-emerald-600" id="stat-ctr"><?= $ctr ?>%</h2>
                    <p class="text-xs text-gray-400 mt-1">CTR</p>
                </div>
                <div class="w-12 h-12 rounded-full bg-emerald-50 flex items-center justify-center">
                    <span class="material-symbols-outlined text-emerald-500 text-2xl">trending_up</span>
                </div>
            </div>
        </div>

        <!-- Searches -->
        <div class="bg-white p-5 rounded-2xl">
            <div class="flex items-center justify-between">
                <div>
                    <p class="text-xs font-bold text-gray-400 uppercase tracking-wider mb-1 flex items-center gap-1">
                        ค้นหา
                        <span class="help-icon" data-help="จำนวนครั้งที่ลูกค้าใช้ช่องค้นหา ตัวเลขสีแดงคือจำนวนที่ค้นแล้วไม่เจอ - เป็นโอกาสทางธุรกิจที่ควรเพิ่มสินค้า">?</span>
                    </p>
                    <h2 class="text-2xl font-black text-gray-900" id="stat-searches"><?= number_format($total_searches) ?></h2>
                    <p class="text-xs text-gray-400 mt-1"><span class="text-[#e60000] font-bold" id="stat-zero"><?= $zero_results ?></span> ไม่เจอ</p>
                </div>
                <div class="w-12 h-12 rounded-full bg-red-50 flex items-center justify-center">
                    <span class="material-symbols-outlined text-[#e60000] text-2xl">search</span>
                </div>
            </div>
        </div>
    </div>

    <!-- Main Tabs Navigation -->
    <div class="bg-white rounded-2xl p-2 mb-4">
        <div class="flex gap-1 flex-wrap">
            <button onclick="switchTab('overview')" id="tab-overview" class="tab-btn active px-4 py-2.5 rounded-full text-sm font-bold bg-[#e60000] text-white transition-all flex items-center gap-2">
                <span class="material-symbols-outlined text-lg">dashboard</span>
                ภาพรวม
            </button>
            <button onclick="switchTab('products')" id="tab-products" class="tab-btn px-4 py-2.5 rounded-full text-sm font-bold bg-transparent text-gray-500 hover:bg-gray-100 transition-all flex items-center gap-2">
                <span class="material-symbols-outlined text-lg">inventory_2</span>
                สินค้า
            </button>
            <button onclick="switchTab('funnel')" id="tab-funnel" class="tab-btn px-4 py-2.5 rounded-full text-sm font-bold bg-transparent text-gray-500 hover:bg-gray-100 transition-all flex items-center gap-2">
                <span class="material-symbols-outlined text-lg">filter_alt</span>
                Funnel
            </button>
            <button onclick="switchTab('customers')" id="tab-customers" class="tab-btn px-4 py-2.5 rounded-full text-sm font-bold bg-transparent text-gray-500 hover:bg-gray-100 transition-all flex items-center gap-2">
                <span class="material-symbols-outlined text-lg">groups</span>
                ลูกค้า
            </button>
            <button onclick="switchTab('opportunity')" id="tab-opportunity" class="tab-btn px-4 py-2.5 rounded-full text-sm font-bold bg-transparent text-gray-500 hover:bg-gray-100 transition-all flex items-center gap-2">
                <span class="material-symbols-outlined text-lg">lightbulb</span>
                โอกาส
            </button>
            <button onclick="switchTab('pricing')" id="tab-pricing" class="tab-btn px-4 py-2.5 rounded-full text-sm font-bold bg-transparent text-gray-500 hover:bg-gray-100 transition-all flex items-center gap-2">
                <span class="material-symbols-outlined text-lg">price_change</span>
                วิเคราะห์ราคา
            </button>
            <button onclick="switchTab('whatif')" id="tab-whatif" class="tab-btn px-4 py-2.5 rounded-full text-sm font-bold bg-transparent text-gray-500 hover:bg-gray-100 transition-all flex items-center gap-2">
                <span class="material-symbols-outlined text-lg">science</span>
                จำลองสถานการณ์
            </button>
            <button onclick="switchTab('ai')" id="tab-ai" class="tab-btn px-4 py-2.5 rounded-full text-sm font-bold bg-transparent text-gray-500 hover:bg-gray-100 transition-all flex items-center gap-2">
                <span class="material-symbols-outlined text-lg">psychology</span>
                AI วิเคราะห์
            </button>
        </div>
    </div>

    <!-- Tab Contents -->
    <div id="tabContent">
        
        <!-- ============================================ -->
        <!-- OVERVIEW TAB -->
        <!-- ============================================ -->
        <div id="content-overview" class="tab-content">
            <div class="grid grid-cols-1 lg:grid-cols-2 gap-4 mb-4">
                <!-- Traffic Trend Chart -->
                <div class="bg-white rounded-2xl p-6">
                    <h3 class="text-lg font-bold text-gray-800 mb-4 flex items-center gap-2">
                        <span class="material-symbols-outlined text-gray-400">show_chart</span>
                        แนวโน้มการเข้าชม
                        <span class="help-icon" data-help="กราฟแสดงจำนวนการดูและคลิกรายวัน ช่วยให้เห็นแนวโน้มว่าเว็บมี Traffic เพิ่มขึ้นหรือลดลง และวันไหนมีคนเข้าเยอะ">?</span>
                    </h3>
                    <canvas id="chart-traffic" height="200"></canvas>
                </div>
                
                <!-- Device & Geo Chart -->
                <div class="bg-white rounded-2xl p-6">
                    <h3 class="text-lg font-bold text-gray-800 mb-4 flex items-center gap-2">
                        <span class="material-symbols-outlined text-gray-400">devices</span>
                        อุปกรณ์ที่ใช้
                        <span class="help-icon" data-help="แสดงสัดส่วนว่าลูกค้าใช้มือถือหรือคอมพิวเตอร์ในการเข้าชม ช่วยให้รู้ว่าควร Optimize เว็บสำหรับอุปกรณ์ใด">?</span>
                    </h3>
                    <canvas id="chart-device" height="200"></canvas>
                </div>
            </div>
            
            <div class="grid grid-cols-1 lg:grid-cols-3 gap-4">
                <!-- Click Source Chart -->
                <div class="bg-white rounded-2xl p-6">
                    <h3 class="text-lg font-bold text-gray-800 mb-4 flex items-center gap-2">
                        <span class="material-symbols-outlined text-gray-400">ads_click</span>
                        แหล่งที่มาคลิก
                        <span class="help-icon" data-help="แสดงว่าลูกค้าคลิกสินค้าจากหน้าไหน เช่น หน้าแรก, หน้าหมวดหมู่, หน้าค้นหา ช่วยให้รู้ว่าควรโปรโมทสินค้าตรงไหน">?</span>
                    </h3>
                    <canvas id="chart-source" height="200"></canvas>
                </div>
                
                <!-- Time Distribution -->
                <div class="bg-white rounded-2xl p-6">
                    <h3 class="text-lg font-bold text-gray-800 mb-4 flex items-center gap-2">
                        <span class="material-symbols-outlined text-gray-400">schedule</span>
                        กิจกรรมรายชั่วโมง
                        <span class="help-icon" data-help="แสดงว่าลูกค้าเข้าเว็บช่วงเวลาไหนมากที่สุด ช่วยให้วางแผนโพสต์โปรโมชั่นหรือจัดแคมเปญให้ตรงเวลา">?</span>
                    </h3>
                    <canvas id="chart-hourly" height="200"></canvas>
                </div>
                
                <!-- Top Categories -->
                <div class="bg-white rounded-2xl p-6">
                    <h3 class="text-lg font-bold text-gray-800 mb-4 flex items-center gap-2">
                        <span class="material-symbols-outlined text-gray-400">category</span>
                        หมวดหมู่ยอดนิยม
                        <span class="help-icon" data-help="แสดงหมวดหมู่สินค้าที่ได้รับความสนใจมากที่สุด ช่วยให้รู้ว่าควรเพิ่มสินค้าหมวดไหน หรือทำการตลาดหมวดไหน">?</span>
                    </h3>
                    <canvas id="chart-categories" height="200"></canvas>
                </div>
            </div>
        </div>

        <!-- ============================================ -->
        <!-- PRODUCTS TAB -->
        <!-- ============================================ -->
        <div id="content-products" class="tab-content hidden">
            <div class="grid grid-cols-1 lg:grid-cols-3 gap-4 mb-4">
                <!-- Search Analytics -->
                <div class="bg-white rounded-2xl p-6">
                    <h3 class="text-lg font-bold text-gray-800 mb-4 flex items-center gap-2">
                        <span class="material-symbols-outlined text-gray-400">trending_up</span>
                        คำค้นหายอดนิยม
                        <span class="help-icon" data-help="คำที่ลูกค้าพิมพ์ค้นหาบ่อยที่สุด ช่วยให้รู้ว่าลูกค้าต้องการสินค้าอะไร และควรเพิ่ม Keyword ใน SEO">?</span>
                    </h3>
                    <div id="popular-searches-list" class="space-y-2 max-h-[300px] overflow-y-auto">
                        <div class="text-center py-8"><div class="inline-block animate-spin rounded-full h-6 w-6 border-b-2 border-[#e60000]"></div></div>
                    </div>
                </div>
                
                <!-- Zero Results -->
                <div class="bg-white rounded-2xl p-6">
                    <h3 class="text-lg font-bold text-gray-800 mb-4 flex items-center gap-2">
                        <span class="material-symbols-outlined text-gray-400 text-[#e60000]">error</span>
                        ค้นหาไม่เจอ
                        <span class="help-icon" data-help="⚠️ โอกาสทางธุรกิจ! คำที่ลูกค้าค้นแต่ไม่เจอสินค้า แสดงว่ามีความต้องการแต่เรายังไม่มีสินค้า ควรพิจารณาเพิ่มสินค้าเหล่านี้">?</span>
                    </h3>
                    <div id="zero-results-list" class="space-y-2 max-h-[300px] overflow-y-auto">
                        <div class="text-center py-8"><div class="inline-block animate-spin rounded-full h-6 w-6 border-b-2 border-[#e60000]"></div></div>
                    </div>
                </div>
                
                <!-- Click Position -->
                <div class="bg-white rounded-2xl p-6">
                    <h3 class="text-lg font-bold text-gray-800 mb-4 flex items-center gap-2">
                        <span class="material-symbols-outlined text-gray-400">pin_drop</span>
                        คลิกตามตำแหน่ง
                        <span class="help-icon" data-help="แสดงว่าสินค้าตำแหน่งไหนถูกคลิกมากที่สุด ปกติตำแหน่ง 1-5 จะได้คลิกเยอะ ช่วยให้รู้ว่าควรจัดวางสินค้าอย่างไร">?</span>
                    </h3>
                    <canvas id="chart-position" height="200"></canvas>
                </div>
            </div>
            
            <!-- Product Performance Table -->
            <div class="bg-white rounded-2xl overflow-hidden">
                <div class="p-6 border-b border-gray-100">
                    <h3 class="text-lg font-bold text-gray-800 flex items-center gap-2">
                        ประสิทธิภาพสินค้า
                        <span class="help-icon" data-help="ตารางแสดงสินค้าที่มียอดดูและคลิกสูงสุด พร้อมอัตราคลิก (CTR) สินค้าที่ CTR สูง (>10%) หมายความว่าน่าสนใจมาก">?</span>
                    </h3>
                    <p class="text-sm text-gray-500 mt-1">สินค้าที่มียอดดูและคลิกสูงสุด</p>
                </div>
                <div class="overflow-x-auto">
                    <table class="w-full text-left">
                        <thead class="bg-gray-50 border-b border-gray-100">
                            <tr>
                                <th class="p-4 text-xs font-bold text-gray-400 uppercase">สินค้า</th>
                                <th class="p-4 text-xs font-bold text-gray-400 uppercase">หมวดหมู่</th>
                                <th class="p-4 text-xs font-bold text-gray-400 uppercase">แบรนด์</th>
                                <th class="p-4 text-xs font-bold text-gray-400 uppercase text-right">ดู</th>
                                <th class="p-4 text-xs font-bold text-gray-400 uppercase text-right">คลิก</th>
                                <th class="p-4 text-xs font-bold text-gray-400 uppercase text-right">อัตรา</th>
                            </tr>
                        </thead>
                        <tbody id="products-tbody" class="divide-y divide-gray-50">
                            <tr><td colspan="6" class="p-8 text-center text-gray-400">
                                <div class="inline-block animate-spin rounded-full h-6 w-6 border-b-2 border-[#e60000]"></div>
                            </td></tr>
                        </tbody>
                    </table>
                </div>
            </div>
        </div>

        <!-- ============================================ -->
        <!-- FUNNEL TAB -->
        <!-- ============================================ -->
        <div id="content-funnel" class="tab-content hidden">
            <div class="grid grid-cols-1 lg:grid-cols-4 gap-4 mb-4">
                <!-- Funnel Steps -->
                <div class="bg-white rounded-2xl p-6 text-center">
                    <div class="w-16 h-16 rounded-full bg-blue-100 flex items-center justify-center mx-auto mb-3">
                        <span class="material-symbols-outlined text-blue-600 text-3xl">visibility</span>
                    </div>
                    <p class="text-xs font-bold text-gray-400 uppercase mb-1 flex items-center justify-center gap-1">
                        ขั้นที่ 1
                        <span class="help-icon" data-help="จำนวนครั้งที่สินค้าถูกแสดง คือจุดเริ่มต้นของ Funnel ถือเป็น 100% ของ Traffic">?</span>
                    </p>
                    <h3 class="text-2xl font-black text-gray-900" id="funnel-views">-</h3>
                    <p class="text-sm text-gray-500">ดูสินค้า</p>
                    <div class="mt-3 text-xs text-gray-400">100%</div>
                </div>
                
                <div class="bg-white rounded-2xl p-6 text-center">
                    <div class="w-16 h-16 rounded-full bg-purple-100 flex items-center justify-center mx-auto mb-3">
                        <span class="material-symbols-outlined text-purple-600 text-3xl">touch_app</span>
                    </div>
                    <p class="text-xs font-bold text-gray-400 uppercase mb-1 flex items-center justify-center gap-1">
                        ขั้นที่ 2
                        <span class="help-icon" data-help="ลูกค้าสนใจคลิกเข้าดูรายละเอียด ค่าเปอร์เซ็นต์ที่ดีคือ 5-15% หากต่ำควรปรับปรุงรูปภาพและชื่อสินค้า">?</span>
                    </p>
                    <h3 class="text-2xl font-black text-gray-900" id="funnel-clicks">-</h3>
                    <p class="text-sm text-gray-500">คลิกสินค้า</p>
                    <div class="mt-3 text-xs text-emerald-600 font-bold" id="funnel-rate-1">-</div>
                </div>
                
                <div class="bg-white rounded-2xl p-6 text-center">
                    <div class="w-16 h-16 rounded-full bg-amber-100 flex items-center justify-center mx-auto mb-3">
                        <span class="material-symbols-outlined text-amber-600 text-3xl">shopping_cart</span>
                    </div>
                    <p class="text-xs font-bold text-gray-400 uppercase mb-1 flex items-center justify-center gap-1">
                        ขั้นที่ 3
                        <span class="help-icon" data-help="ลูกค้าตัดสินใจเพิ่มสินค้าในตะกร้า แสดงถึงความตั้งใจซื้อ หากต่ำควรดูเรื่องราคาหรือข้อมูลสินค้า">?</span>
                    </p>
                    <h3 class="text-2xl font-black text-gray-900" id="funnel-carts">-</h3>
                    <p class="text-sm text-gray-500">เพิ่มตะกร้า</p>
                    <div class="mt-3 text-xs text-emerald-600 font-bold" id="funnel-rate-2">-</div>
                </div>
                
                <div class="bg-white rounded-2xl p-6 text-center">
                    <div class="w-16 h-16 rounded-full bg-emerald-100 flex items-center justify-center mx-auto mb-3">
                        <span class="material-symbols-outlined text-emerald-600 text-3xl">shopping_bag</span>
                    </div>
                    <p class="text-xs font-bold text-gray-400 uppercase mb-1 flex items-center justify-center gap-1">
                        ขั้นที่ 4
                        <span class="help-icon" data-help="🎯 เป้าหมายสูงสุด! ลูกค้าสั่งซื้อจริง หากต่ำอาจมีปัญหาเรื่องค่าส่ง วิธีชำระเงิน หรือความน่าเชื่อถือ">?</span>
                    </p>
                    <h3 class="text-2xl font-black text-gray-900" id="funnel-orders">-</h3>
                    <p class="text-sm text-gray-500">สั่งซื้อ</p>
                    <div class="mt-3 text-xs text-emerald-600 font-bold" id="funnel-rate-3">-</div>
                </div>
            </div>
            
            <!-- Funnel Visual -->
            <div class="bg-white rounded-2xl p-6">
                <h3 class="text-lg font-bold text-gray-800 mb-4 flex items-center gap-2">
                    <span class="material-symbols-outlined text-gray-400">filter_alt</span>
                    กราฟ Conversion Funnel
                    <span class="help-icon" data-help="กราฟแสดงการไหลของลูกค้าจากดู→คลิก→ตะกร้า→สั่งซื้อ ยิ่งแท่งกราฟลดลงน้อยยิ่งดี หมายความว่า Conversion Rate สูง">?</span>
                </h3>
                <canvas id="chart-funnel" height="300"></canvas>
            </div>
            
            <!-- Drop-off Analysis -->
            <div class="grid grid-cols-1 lg:grid-cols-2 gap-4 mt-4">
                <div class="bg-white rounded-2xl p-6">
                    <h3 class="text-lg font-bold text-gray-800 mb-4 flex items-center gap-2">
                        <span class="material-symbols-outlined text-gray-400">warning</span>
                        จุดที่ลูกค้าหลุดออก
                        <span class="help-icon" data-help="แสดง % ของลูกค้าที่หลุดออกในแต่ละขั้นตอน จุดที่มีเปอร์เซ็นต์สูงที่สุดคือจุดที่ควรแก้ไขก่อน">?</span>
                    </h3>
                    <div id="dropoff-analysis" class="space-y-3">
                        <div class="text-center py-8"><div class="inline-block animate-spin rounded-full h-6 w-6 border-b-2 border-[#e60000]"></div></div>
                    </div>
                </div>
                
                <div class="bg-white rounded-2xl p-6">
                    <h3 class="text-lg font-bold text-gray-800 mb-4 flex items-center gap-2">
                        <span class="material-symbols-outlined text-gray-400">psychology</span>
                        AI แนะนำ
                        <span class="help-icon" data-help="AI วิเคราะห์ข้อมูล Funnel และแนะนำวิธีปรับปรุงเพื่อเพิ่ม Conversion Rate">?</span>
                    </h3>
                    <div id="funnel-ai-insights" class="text-gray-600 text-sm">
                        <button onclick="callAI('funnel')" class="w-full px-4 py-3 rounded-full bg-gray-100 text-gray-600 font-bold hover:bg-gray-200 transition-all flex items-center justify-center gap-2">
                            <span class="material-symbols-outlined">auto_awesome</span>
                            วิเคราะห์ Funnel ด้วย AI
                        </button>
                    </div>
                </div>
            </div>
        </div>

        <!-- ============================================ -->
        <!-- CUSTOMERS TAB -->
        <!-- ============================================ -->
        <div id="content-customers" class="tab-content hidden">
            <div class="grid grid-cols-1 lg:grid-cols-4 gap-4 mb-4">
                <div class="bg-white rounded-2xl p-5">
                    <p class="text-xs font-bold text-gray-400 uppercase mb-1 flex items-center gap-1">
                        ลูกค้าทั้งหมด
                        <span class="help-icon" data-help="จำนวนสมาชิกทั้งหมดที่ลงทะเบียนในระบบ ไม่ว่าจะเคยสั่งซื้อหรือยัง">?</span>
                    </p>
                    <h3 class="text-2xl font-black text-gray-900" id="cust-total">-</h3>
                </div>
                <div class="bg-white rounded-2xl p-5">
                    <p class="text-xs font-bold text-gray-400 uppercase mb-1 flex items-center gap-1">
                        ลูกค้าใหม่
                        <span class="help-icon" data-help="ลูกค้าที่เพิ่งสมัครสมาชิกในช่วงเวลาที่เลือก ตัวเลขสูงแสดงว่าการตลาดได้ผล">?</span>
                    </p>
                    <h3 class="text-2xl font-black text-emerald-600" id="cust-new">-</h3>
                </div>
                <div class="bg-white rounded-2xl p-5">
                    <p class="text-xs font-bold text-gray-400 uppercase mb-1 flex items-center gap-1">
                        กลับมาซื้อ
                        <span class="help-icon" data-help="ลูกค้าที่ซื้อมากกว่า 1 ครั้ง แสดงถึงความพึงพอใจ ยิ่งสูงยิ่งดี">?</span>
                    </p>
                    <h3 class="text-2xl font-black text-blue-600" id="cust-returning">-</h3>
                </div>
                <div class="bg-white rounded-2xl p-5">
                    <p class="text-xs font-bold text-gray-400 uppercase mb-1 flex items-center gap-1">
                        มูลค่าเฉลี่ย
                        <span class="help-icon" data-help="LTV (Lifetime Value) เฉลี่ยต่อลูกค้า คือยอดรวมที่ลูกค้าใช้จ่ายตลอดการเป็นสมาชิก">?</span>
                    </p>
                    <h3 class="text-2xl font-black text-purple-600" id="cust-ltv">-</h3>
                </div>
            </div>
            
            <div class="grid grid-cols-1 lg:grid-cols-2 gap-4 mb-4">
                <!-- Customer Segments -->
                <div class="bg-white rounded-2xl p-6">
                    <h3 class="text-lg font-bold text-gray-800 mb-4 flex items-center gap-2">
                        <span class="material-symbols-outlined text-gray-400">donut_large</span>
                        กลุ่มลูกค้า
                        <span class="help-icon" data-help="แบ่งลูกค้าตามพฤติกรรมการซื้อ ช่วยให้รู้ว่าควรทำการตลาดกับกลุ่มไหนอย่างไร">?</span>
                    </h3>
                    <canvas id="chart-segments" height="200"></canvas>
                </div>
                
                <!-- Customer Growth -->
                <div class="bg-white rounded-2xl p-6">
                    <h3 class="text-lg font-bold text-gray-800 mb-4 flex items-center gap-2">
                        <span class="material-symbols-outlined text-gray-400">trending_up</span>
                        การเติบโตลูกค้า
                        <span class="help-icon" data-help="กราฟแสดงจำนวนลูกค้าใหม่ที่สมัครในแต่ละวัน ช่วยให้เห็นผลของแคมเปญการตลาด">?</span>
                    </h3>
                    <canvas id="chart-cust-growth" height="200"></canvas>
                </div>
            </div>
            
            <!-- RFM Analysis -->
            <div class="bg-white rounded-2xl p-6">
                <h3 class="text-lg font-bold text-gray-800 mb-4 flex items-center gap-2">
                    <span class="material-symbols-outlined text-gray-400">analytics</span>
                    วิเคราะห์ RFM (ความถี่, ล่าสุด, มูลค่า)
                    <span class="help-icon" data-help="RFM = Recency (ซื้อล่าสุดเมื่อไหร่), Frequency (ซื้อบ่อยแค่ไหน), Monetary (ใช้เงินเท่าไหร่) เป็นวิธีแบ่งกลุ่มลูกค้าตามมูลค่าทางธุรกิจ">?</span>
                </h3>
                <div class="grid grid-cols-1 md:grid-cols-4 gap-4" id="rfm-segments">
                    <div class="p-4 rounded-xl bg-emerald-50 border-2 border-emerald-200">
                        <h4 class="font-bold text-emerald-700 mb-2 flex items-center gap-1">
                            ลูกค้า VIP
                            <span class="help-icon" data-help="💎 ลูกค้าที่ซื้อบ่อยและมูลค่าสูง ควรรักษาไว้ให้ดี ให้สิทธิพิเศษ ส่วนลดพิเศษ">?</span>
                        </h4>
                        <p class="text-2xl font-black text-emerald-600" id="rfm-vip">-</p>
                        <p class="text-xs text-emerald-600 mt-1">ซื้อบ่อย มูลค่าสูง</p>
                    </div>
                    <div class="p-4 rounded-xl bg-blue-50 border-2 border-blue-200">
                        <h4 class="font-bold text-blue-700 mb-2 flex items-center gap-1">
                            ลูกค้าภักดี
                            <span class="help-icon" data-help="💙 ลูกค้าที่ซื้อสม่ำเสมอ ควรรักษาความสัมพันธ์ ส่ง Notification สินค้าใหม่">?</span>
                        </h4>
                        <p class="text-2xl font-black text-blue-600" id="rfm-loyal">-</p>
                        <p class="text-xs text-blue-600 mt-1">ซื้อสม่ำเสมอ</p>
                    </div>
                    <div class="p-4 rounded-xl bg-amber-50 border-2 border-amber-200">
                        <h4 class="font-bold text-amber-700 mb-2 flex items-center gap-1">
                            เสี่ยงหลุด
                            <span class="help-icon" data-help="⚠️ ลูกค้าที่เคยซื้อแต่ไม่ได้กลับมานาน ควรส่งโปรโมชั่นดึงกลับ">?</span>
                        </h4>
                        <p class="text-2xl font-black text-amber-600" id="rfm-risk">-</p>
                        <p class="text-xs text-amber-600 mt-1">ไม่ได้สั่งนานแล้ว</p>
                    </div>
                    <div class="p-4 rounded-xl bg-red-50 border-2 border-red-200">
                        <h4 class="font-bold text-red-700 mb-2 flex items-center gap-1">
                            ลูกค้าหาย
                            <span class="help-icon" data-help="❌ ลูกค้าที่หายไปนานมาก ควรส่ง Re-engagement Campaign หรือถามความคิดเห็น">?</span>
                        </h4>
                        <p class="text-2xl font-black text-red-600" id="rfm-lost">-</p>
                        <p class="text-xs text-red-600 mt-1">ต้องดึงกลับ</p>
                    </div>
                </div>
            </div>
        </div>

        <!-- ============================================ -->
        <!-- OPPORTUNITY TAB -->
        <!-- ============================================ -->
        <div id="content-opportunity" class="tab-content hidden">
            <div class="grid grid-cols-1 lg:grid-cols-2 gap-4 mb-4">
                <!-- Product Opportunities -->
                <div class="bg-white rounded-2xl p-6">
                    <h3 class="text-lg font-bold text-gray-800 mb-4 flex items-center gap-2">
                        <span class="material-symbols-outlined text-gray-400">lightbulb</span>
                        สินค้าที่ควรเพิ่ม
                        <span class="help-icon" data-help="💡 โอกาสทางธุรกิจ! รายการนี้คือสิ่งที่ลูกค้าค้นหาแต่หาไม่เจอ แสดงว่ามีความต้องการแต่เรายังไม่มี ควรพิจารณาเพิ่มสินค้าเหล่านี้">?</span>
                    </h3>
                    <p class="text-sm text-gray-500 mb-4">สินค้าที่ลูกค้าค้นหาแต่เราไม่มี</p>
                    <div id="product-opportunities" class="space-y-3 max-h-[400px] overflow-y-auto">
                        <div class="text-center py-8"><div class="inline-block animate-spin rounded-full h-6 w-6 border-b-2 border-[#e60000]"></div></div>
                    </div>
                </div>
                
                <!-- Underperforming Products -->
                <div class="bg-white rounded-2xl p-6">
                    <h3 class="text-lg font-bold text-gray-800 mb-4 flex items-center gap-2">
                        <span class="material-symbols-outlined text-gray-400">trending_down</span>
                        สินค้าที่ต้องปรับปรุง
                        <span class="help-icon" data-help="⚠️ สินค้าเหล่านี้มียอดดูสูงแต่ CTR ต่ำ แสดงว่าลูกค้าเห็นแต่ไม่สนใจคลิก ควรปรับปรุงรูปภาพ ชื่อ หรือราคา">?</span>
                    </h3>
                    <p class="text-sm text-gray-500 mb-4">ดูเยอะแต่คลิกน้อย - ต้องแก้ไข</p>
                    <div id="underperforming-products" class="space-y-3 max-h-[400px] overflow-y-auto">
                        <div class="text-center py-8"><div class="inline-block animate-spin rounded-full h-6 w-6 border-b-2 border-[#e60000]"></div></div>
                    </div>
                </div>
            </div>
            
            <div class="grid grid-cols-1 lg:grid-cols-2 gap-4">
                <!-- Cross-sell Opportunities -->
                <div class="bg-white rounded-2xl p-6">
                    <h3 class="text-lg font-bold text-gray-800 mb-4 flex items-center gap-2">
                        <span class="material-symbols-outlined text-gray-400">link</span>
                        ขายคู่กัน
                        <span class="help-icon" data-help="🔗 สินค้าที่ลูกค้ามักดูพร้อมกัน เหมาะสำหรับทำ Bundle หรือแนะนำ 'ซื้อคู่กับ' เพื่อเพิ่มยอดขาย">?</span>
                    </h3>
                    <p class="text-sm text-gray-500 mb-4">สินค้าที่ลูกค้าดูพร้อมกันบ่อย</p>
                    <div id="crosssell-opportunities" class="space-y-3 max-h-[300px] overflow-y-auto">
                        <div class="text-center py-8"><div class="inline-block animate-spin rounded-full h-6 w-6 border-b-2 border-[#e60000]"></div></div>
                    </div>
                </div>
                
                <!-- AI Suggestions -->
                <div class="bg-white rounded-2xl p-6">
                    <h3 class="text-lg font-bold text-gray-800 mb-4 flex items-center gap-2">
                        <span class="material-symbols-outlined text-gray-400">auto_awesome</span>
                        AI แนะนำโอกาส
                        <span class="help-icon" data-help="🤖 AI วิเคราะห์ข้อมูลทั้งหมดและแนะนำโอกาสทางธุรกิจที่คุณอาจมองข้าม">?</span>
                    </h3>
                    <div id="opportunity-ai-insights" class="text-gray-600 text-sm">
                        <button onclick="callAI('opportunity')" class="w-full px-4 py-3 rounded-full bg-gray-100 text-gray-600 font-bold hover:bg-gray-200 transition-all flex items-center justify-center gap-2">
                            <span class="material-symbols-outlined">psychology</span>
                            ค้นหาโอกาสด้วย AI
                        </button>
                    </div>
                </div>
            </div>
        </div>

        <!-- ============================================ -->
        <!-- PRICING AI TAB -->
        <!-- ============================================ -->
        <div id="content-pricing" class="tab-content hidden">
            <div class="grid grid-cols-1 lg:grid-cols-3 gap-4 mb-4">
                <div class="bg-white rounded-2xl p-5">
                    <p class="text-xs font-bold text-gray-400 uppercase mb-1 flex items-center gap-1">
                        กำไรเฉลี่ย
                        <span class="help-icon" data-help="Margin เฉลี่ยของสินค้าทั้งหมด คำนวณจาก (ราคาขาย - ต้นทุน) / ราคาขาย × 100">?</span>
                    </p>
                    <h3 class="text-2xl font-black text-emerald-600" id="pricing-margin">-</h3>
                </div>
                <div class="bg-white rounded-2xl p-5">
                    <p class="text-xs font-bold text-gray-400 uppercase mb-1 flex items-center gap-1">
                        สินค้าขายได้
                        <span class="help-icon" data-help="จำนวนสินค้าที่มียอดขายในช่วงเวลาที่เลือก">?</span>
                    </p>
                    <h3 class="text-2xl font-black text-blue-600" id="pricing-competitive">-</h3>
                </div>
                <div class="bg-white rounded-2xl p-5">
                    <p class="text-xs font-bold text-gray-400 uppercase mb-1 flex items-center gap-1">
                        รายได้ที่พลาด
                        <span class="help-icon" data-help="ประมาณการรายได้ที่อาจได้เพิ่ม หากปรับราคาสินค้าที่ตั้งไว้ต่ำเกินไป">?</span>
                    </p>
                    <h3 class="text-2xl font-black text-purple-600" id="pricing-potential">-</h3>
                </div>
            </div>
            
            <div class="bg-white rounded-2xl p-6 mb-4">
                <h3 class="text-lg font-bold text-gray-800 mb-4 flex items-center gap-2">
                    <span class="material-symbols-outlined text-gray-400">price_change</span>
                    AI แนะนำการปรับราคา
                    <span class="help-icon" data-help="🤖 AI วิเคราะห์ข้อมูลหลายมิติ เช่น ความต้องการ, ราคาตลาด, margin เพื่อแนะนำว่าควรปรับราคาสินค้าใด">?</span>
                </h3>
                <p class="text-sm text-gray-500 mb-4">วิเคราะห์จาก demand, คู่แข่ง, และ margin</p>
                
                <div id="pricing-recommendations" class="space-y-3">
                    <div class="text-center py-8">
                        <button onclick="loadPricingRecommendations()" class="px-6 py-3 rounded-full bg-[#e60000] text-white font-bold hover:bg-[#cc0000] transition-all flex items-center justify-center gap-2 mx-auto">
                            <span class="material-symbols-outlined">auto_awesome</span>
                            วิเคราะห์ราคาด้วย AI
                        </button>
                    </div>
                </div>
            </div>
            
            <!-- Price Elasticity Analysis -->
            <div class="grid grid-cols-1 lg:grid-cols-2 gap-4">
                <div class="bg-white rounded-2xl p-6">
                    <h3 class="text-lg font-bold text-gray-800 mb-4 flex items-center gap-2">
                        <span class="material-symbols-outlined text-gray-400">trending_up</span>
                        ราคา vs ยอดขาย
                        <span class="help-icon" data-help="กราฟแสดงความสัมพันธ์ระหว่างราคาและยอดขาย ช่วยให้เข้าใจ Price Elasticity ว่าถ้าปรับราคายอดขายจะเปลี่ยนแปลงอย่างไร">?</span>
                    </h3>
                    <canvas id="chart-price-demand" height="200"></canvas>
                </div>
                
                <div class="bg-white rounded-2xl p-6">
                    <h3 class="text-lg font-bold text-gray-800 mb-4 flex items-center gap-2">
                        <span class="material-symbols-outlined text-gray-400">leaderboard</span>
                        การกระจายกำไร
                        <span class="help-icon" data-help="กราฟแสดงว่าสินค้ามี Margin กระจายตัวอย่างไร ช่วยให้รู้ว่าสินค้าส่วนใหญ่กำไรดีหรือไม่">?</span>
                    </h3>
                    <canvas id="chart-margin-dist" height="200"></canvas>
                </div>
            </div>
        </div>

        <!-- ============================================ -->
        <!-- WHAT-IF TAB -->
        <!-- ============================================ -->
        <div id="content-whatif" class="tab-content hidden">
            <div class="bg-white rounded-2xl p-6 mb-4">
                <h3 class="text-lg font-bold text-gray-800 mb-4 flex items-center gap-2">
                    <span class="material-symbols-outlined text-gray-400">science</span>
                    จำลองสถานการณ์
                    <span class="help-icon" data-help="🧪 เครื่องมือจำลองสถานการณ์ What-If ให้คุณทดลองปรับราคา จัดโปรโมชั่น และดูผลลัพธ์ที่คาดการณ์ก่อนทำจริง">?</span>
                </h3>
                <p class="text-sm text-gray-500 mb-6">ทดลองเปลี่ยนแปลงและดูผลลัพธ์ที่คาดการณ์</p>
                
                <div class="grid grid-cols-1 lg:grid-cols-2 gap-6">
                    <!-- Scenario Input -->
                    <div class="space-y-4">
                        <div>
                            <label class="block text-sm font-bold text-gray-600 mb-2">ประเภทการเปลี่ยนแปลง</label>
                            <select id="whatif-type" class="w-full px-4 py-3 rounded-full bg-gray-100 border-0 focus:ring-2 focus:ring-[#e60000] text-gray-700">
                                <option value="price_change">เปลี่ยนราคา</option>
                                <option value="promotion">จัดโปรโมชั่น</option>
                                <option value="stock_increase">เพิ่มสต็อก</option>
                                <option value="marketing">แคมเปญการตลาด</option>
                            </select>
                        </div>
                        
                        <div>
                            <label class="block text-sm font-bold text-gray-600 mb-2">หมวดหมู่ / สินค้า</label>
                            <select id="whatif-target" class="w-full px-4 py-3 rounded-full bg-gray-100 border-0 focus:ring-2 focus:ring-[#e60000] text-gray-700">
                                <option value="all">สินค้าทั้งหมด</option>
                            </select>
                        </div>
                        
                        <div>
                            <label class="block text-sm font-bold text-gray-600 mb-2">ปรับเปลี่ยน (%)</label>
                            <input type="range" id="whatif-amount" min="-50" max="50" value="0" class="w-full">
                            <div class="flex justify-between text-xs text-gray-400 mt-1">
                                <span>-50%</span>
                                <span id="whatif-amount-display" class="font-bold text-gray-700">0%</span>
                                <span>+50%</span>
                            </div>
                        </div>
                        
                        <button onclick="runSimulation()" class="w-full px-6 py-3 rounded-full bg-[#e60000] text-white font-bold hover:bg-[#cc0000] transition-all flex items-center justify-center gap-2">
                            <span class="material-symbols-outlined">play_arrow</span>
                            จำลองสถานการณ์
                        </button>
                    </div>
                    
                    <!-- Simulation Results -->
                    <div id="whatif-results" class="bg-gray-50 rounded-2xl p-6">
                        <h4 class="font-bold text-gray-700 mb-4">ผลลัพธ์ที่คาดการณ์</h4>
                        <div class="space-y-4 text-center text-gray-400">
                            <span class="material-symbols-outlined text-4xl">science</span>
                            <p>กดจำลองเพื่อดูผลลัพธ์</p>
                        </div>
                    </div>
                </div>
            </div>
            
            <!-- Historical Simulations -->
            <div class="bg-white rounded-2xl p-6">
                <h3 class="text-lg font-bold text-gray-800 mb-4 flex items-center gap-2">
                    <span class="material-symbols-outlined text-gray-400">history</span>
                    ประวัติโปรโมชั่น
                    <span class="help-icon" data-help="📊 ประวัติโปรโมชั่นที่เคยจัดพร้อมผลลัพธ์จริง ช่วยให้รู้ว่าโปรโมชั่นแบบไหนได้ผลดี นำไปใช้วางแผนต่อ">?</span>
                </h3>
                <div id="past-promotions" class="space-y-3">
                    <div class="text-center py-8"><div class="inline-block animate-spin rounded-full h-6 w-6 border-b-2 border-[#e60000]"></div></div>
                </div>
            </div>
        </div>

        <!-- ============================================ -->
        <!-- AI DEEP DIVE TAB -->
        <!-- ============================================ -->
        <div id="content-ai" class="tab-content hidden">
            <div class="bg-white rounded-2xl p-6">
                <div class="bg-gray-50 p-6 rounded-2xl mb-6">
                    <h3 class="text-lg font-bold text-gray-700 mb-2 flex items-center gap-2">
                        <span class="material-symbols-outlined text-gray-400">psychology</span>
                        AI วิเคราะห์เชิงลึก
                        <span class="help-icon" data-help="🧠 AI ที่ใช้ Gemini 2.0 Flash วิเคราะห์ข้อมูลทั้งหมดของคุณและให้คำแนะนำเฉพาะเจาะจง สามารถถามคำถามเองได้">?</span>
                    </h3>
                    <p class="text-sm text-gray-600">ให้ AI วิเคราะห์ข้อมูลและแนะนำสิ่งที่ควรทำ</p>
                </div>

                <!-- Quick Actions Grid -->
                <div class="mb-6">
                    <h4 class="text-sm font-bold text-gray-400 uppercase tracking-wider mb-3 flex items-center gap-1">
                        วิเคราะห์ด่วน
                        <span class="help-icon" data-help="คลิกปุ่มเพื่อให้ AI วิเคราะห์หัวข้อที่ต้องการทันที ไม่ต้องพิมพ์คำถาม">?</span>
                    </h4>
                    <div class="grid grid-cols-2 md:grid-cols-4 gap-2">
                        <button onclick="callAI('trending')" class="p-4 rounded-2xl bg-white border-2 border-gray-100 hover:border-[#e60000] transition-all text-left">
                            <span class="material-symbols-outlined text-orange-500 text-2xl mb-2">local_fire_department</span>
                            <p class="font-bold text-gray-800 text-sm">สินค้าฮอต</p>
                            <p class="text-xs text-gray-400">กำลังมาแรง</p>
                        </button>
                        <button onclick="callAI('zero_results')" class="p-4 rounded-2xl bg-white border-2 border-gray-100 hover:border-[#e60000] transition-all text-left">
                            <span class="material-symbols-outlined text-red-500 text-2xl mb-2">error</span>
                            <p class="font-bold text-gray-800 text-sm">ค้นไม่เจอ</p>
                            <p class="text-xs text-gray-400">โอกาสทางธุรกิจ</p>
                        </button>
                        <button onclick="callAI('ctr')" class="p-4 rounded-2xl bg-white border-2 border-gray-100 hover:border-[#e60000] transition-all text-left">
                            <span class="material-symbols-outlined text-emerald-500 text-2xl mb-2">ads_click</span>
                            <p class="font-bold text-gray-800 text-sm">อัตราคลิก</p>
                            <p class="text-xs text-gray-400">วิเคราะห์ CTR</p>
                        </button>
                        <button onclick="callAI('dead_products')" class="p-4 rounded-2xl bg-white border-2 border-gray-100 hover:border-[#e60000] transition-all text-left">
                            <span class="material-symbols-outlined text-gray-500 text-2xl mb-2">inventory</span>
                            <p class="font-bold text-gray-800 text-sm">สินค้าค้าง</p>
                            <p class="text-xs text-gray-400">ดูเยอะไม่คลิก</p>
                        </button>
                        <button onclick="callAI('ux')" class="p-4 rounded-2xl bg-white border-2 border-gray-100 hover:border-[#e60000] transition-all text-left">
                            <span class="material-symbols-outlined text-blue-500 text-2xl mb-2">touch_app</span>
                            <p class="font-bold text-gray-800 text-sm">พฤติกรรม</p>
                            <p class="text-xs text-gray-400">UX Insights</p>
                        </button>
                        <button onclick="callAI('pricing')" class="p-4 rounded-2xl bg-white border-2 border-gray-100 hover:border-[#e60000] transition-all text-left">
                            <span class="material-symbols-outlined text-purple-500 text-2xl mb-2">price_change</span>
                            <p class="font-bold text-gray-800 text-sm">ราคา</p>
                            <p class="text-xs text-gray-400">วิเคราะห์ราคา</p>
                        </button>
                        <button onclick="callAI('inventory')" class="p-4 rounded-2xl bg-white border-2 border-gray-100 hover:border-[#e60000] transition-all text-left">
                            <span class="material-symbols-outlined text-amber-500 text-2xl mb-2">warehouse</span>
                            <p class="font-bold text-gray-800 text-sm">สต็อก</p>
                            <p class="text-xs text-gray-400">แนะนำสต็อก</p>
                        </button>
                        <button onclick="callAI('growth')" class="p-4 rounded-2xl bg-white border-2 border-gray-100 hover:border-[#e60000] transition-all text-left">
                            <span class="material-symbols-outlined text-teal-500 text-2xl mb-2">rocket_launch</span>
                            <p class="font-bold text-gray-800 text-sm">เติบโต</p>
                            <p class="text-xs text-gray-400">โอกาสขยาย</p>
                        </button>
                    </div>
                </div>

                <!-- Custom Question -->
                <div class="mb-6">
                    <h4 class="text-sm font-bold text-gray-400 uppercase tracking-wider mb-3">ถามเอง</h4>
                    <div class="flex gap-2">
                        <input type="text" id="ai-question" placeholder="ถาม AI อะไรก็ได้... เช่น 'หาสินค้าที่ควร promote'" 
                               class="flex-1 bg-gray-100 border-none rounded-full px-6 py-3 text-sm font-medium text-gray-700 placeholder-gray-400 focus:ring-2 focus:ring-[#e60000] focus:bg-white transition-all outline-none">
                        <button onclick="callAICustom()" class="px-8 py-3 rounded-full text-sm font-bold bg-[#e60000] text-white hover:bg-[#cc0000] transition-all">
                            ถาม AI
                        </button>
                    </div>
                </div>

                <!-- AI Response -->
                <div id="ai-response" class="hidden">
                    <div class="bg-gray-50 p-6 rounded-2xl">
                        <h4 class="text-sm font-bold text-gray-600 uppercase tracking-wider mb-3 flex items-center gap-2">
                            <span class="material-symbols-outlined">auto_awesome</span>
                            ผลวิเคราะห์จาก AI
                        </h4>
                        <div id="ai-text" class="text-gray-700 whitespace-pre-wrap"></div>
                    </div>
                    
                    <!-- AI Chart -->
                    <div id="ai-chart-container" class="hidden mt-4 bg-gray-50 p-6 rounded-2xl">
                        <canvas id="ai-chart" height="200"></canvas>
                    </div>
                </div>
            </div>
        </div>

    </div>

</div>

<!-- Chart.js -->
<script src="https://cdn.jsdelivr.net/npm/chart.js"></script>
<script src="https://code.jquery.com/jquery-3.6.0.min.js"></script>
<script src="https://cdn.jsdelivr.net/npm/marked/marked.min.js"></script>
<style>
/* AI Response Markdown Styling */
.ai-markdown h1, .ai-markdown h2, .ai-markdown h3, .ai-markdown h4 { font-weight: 700; margin-top: 1rem; margin-bottom: 0.5rem; color: #1f2937; }
.ai-markdown h1 { font-size: 1.5rem; }
.ai-markdown h2 { font-size: 1.25rem; }
.ai-markdown h3 { font-size: 1.1rem; }
.ai-markdown h4 { font-size: 1rem; }
.ai-markdown p { margin-bottom: 0.75rem; line-height: 1.6; }
.ai-markdown ul, .ai-markdown ol { margin-left: 1.5rem; margin-bottom: 0.75rem; }
.ai-markdown li { margin-bottom: 0.25rem; }
.ai-markdown strong { font-weight: 700; color: #111827; }
.ai-markdown code { background: #f3f4f6; padding: 0.125rem 0.375rem; border-radius: 0.25rem; font-size: 0.875rem; }
.ai-markdown hr { border: none; border-top: 1px solid #e5e7eb; margin: 1rem 0; }

/* Help Icon Tooltip */
.help-icon {
    display: inline-flex;
    align-items: center;
    justify-content: center;
    width: 18px;
    height: 18px;
    border-radius: 50%;
    background: #f3f4f6;
    cursor: pointer;
    transition: all 0.2s;
    font-size: 12px;
    color: #9ca3af;
}
.help-icon:hover { background: #e5e7eb; color: #6b7280; }
.help-popup {
    display: none;
    position: fixed;
    z-index: 9999;
    background: #1f2937;
    color: white;
    padding: 12px 16px;
    border-radius: 12px;
    font-size: 13px;
    max-width: 300px;
    line-height: 1.5;
    box-shadow: 0 10px 25px rgba(0,0,0,0.3);
}
.help-popup::before {
    content: '';
    position: absolute;
    top: -6px;
    left: 20px;
    border-left: 6px solid transparent;
    border-right: 6px solid transparent;
    border-bottom: 6px solid #1f2937;
}
.help-popup.active { display: block; animation: fadeIn 0.2s ease; }
@keyframes fadeIn { from { opacity: 0; transform: translateY(-5px); } to { opacity: 1; transform: translateY(0); } }
</style>

<script>
let currentDays = 7;
let currentTab = 'overview';
let charts = {};

// CSRF Token Setup for jQuery AJAX
$.ajaxSetup({
    headers: {
        'X-CSRF-TOKEN': $('meta[name="csrf-token"]').attr('content')
    }
});

// Format Number: 1234 → 1.2K
function formatNumber(num) {
    if (num === null || num === undefined) return '0';
    num = parseInt(num);
    if (num >= 1000000) return (num / 1000000).toFixed(1).replace(/\.0$/, '') + 'M';
    if (num >= 1000) return (num / 1000).toFixed(1).replace(/\.0$/, '') + 'K';
    return num.toLocaleString();
}

// Format Currency
function formatCurrency(num) {
    return '฿' + parseFloat(num).toLocaleString('th-TH', {minimumFractionDigits: 0, maximumFractionDigits: 0});
}

// Set Days Filter
function setDays(days) {
    currentDays = days;
    ['7', '30', '90'].forEach(d => {
        const btn = document.getElementById('btn-' + d);
        btn.className = d == days 
            ? 'px-4 py-2 rounded-full text-sm font-bold bg-[#e60000] text-white transition-all'
            : 'px-4 py-2 rounded-full text-sm font-bold bg-white text-gray-500 hover:bg-gray-50 transition-all';
    });
    loadStats();
    loadCurrentTab();
}

// Switch Tab
function switchTab(tab) {
    currentTab = tab;
    document.querySelectorAll('.tab-content').forEach(el => el.classList.add('hidden'));
    document.querySelectorAll('.tab-btn').forEach(btn => {
        btn.className = btn.id === 'tab-' + tab
            ? 'tab-btn active px-4 py-2.5 rounded-full text-sm font-bold bg-[#e60000] text-white transition-all flex items-center gap-2'
            : 'tab-btn px-4 py-2.5 rounded-full text-sm font-bold bg-transparent text-gray-500 hover:bg-gray-100 transition-all flex items-center gap-2';
    });
    document.getElementById('content-' + tab).classList.remove('hidden');
    loadCurrentTab();
}

// Load Stats
function loadStats() {
    $.get('api.php?action=overview&days=' + currentDays, function(r) {
        if (r.success) {
            $('#stat-views').text(formatNumber(r.data.total_views));
            $('#stat-clicks').text(formatNumber(r.data.total_clicks));
            $('#stat-ctr').text(r.data.ctr + '%');
            $('#stat-searches').text(formatNumber(r.data.total_searches));
            $('#stat-zero').text(r.data.zero_results);
        }
    });
}

// Load Current Tab
function loadCurrentTab() {
    switch(currentTab) {
        case 'overview': loadOverview(); break;
        case 'products': loadProducts(); break;
        case 'funnel': loadFunnel(); break;
        case 'customers': loadCustomers(); break;
        case 'opportunity': loadOpportunities(); break;
        case 'pricing': loadPricing(); break;
        case 'whatif': loadWhatIf(); break;
    }
}

// ============================================
// OVERVIEW TAB
// ============================================
function loadOverview() {
    // Traffic Trend
    $.get('api.php?action=traffic_trend&days=' + currentDays, function(r) {
        if (r.success && r.data.length > 0) {
            if (charts.traffic) charts.traffic.destroy();
            charts.traffic = new Chart(document.getElementById('chart-traffic'), {
                type: 'line',
                data: {
                    labels: r.data.map(d => d.date_label),
                    datasets: [{
                        label: 'การดู',
                        data: r.data.map(d => d.views),
                        borderColor: '#3b82f6',
                        backgroundColor: 'rgba(59, 130, 246, 0.1)',
                        fill: true,
                        tension: 0.4
                    }, {
                        label: 'คลิก',
                        data: r.data.map(d => d.clicks),
                        borderColor: '#e60000',
                        backgroundColor: 'rgba(230, 0, 0, 0.1)',
                        fill: true,
                        tension: 0.4
                    }]
                },
                options: {
                    responsive: true,
                    plugins: { legend: { display: true, position: 'top' } },
                    scales: { y: { beginAtZero: true } }
                }
            });
        }
    });
    
    // Device Distribution
    $.get('api.php?action=device_stats&days=' + currentDays, function(r) {
        if (r.success) {
            if (charts.device) charts.device.destroy();
            charts.device = new Chart(document.getElementById('chart-device'), {
                type: 'doughnut',
                data: {
                    labels: r.data.map(d => d.device === 'Mobile' ? 'มือถือ' : (d.device === 'Desktop' ? 'คอมพิวเตอร์' : d.device)),
                    datasets: [{
                        data: r.data.map(d => d.clicks),
                        backgroundColor: ['#e60000', '#3b82f6', '#10b981', '#f59e0b']
                    }]
                },
                options: {
                    responsive: true,
                    plugins: { legend: { display: true, position: 'right' } }
                }
            });
        }
    });
    
    // Click Sources
    $.get('api.php?action=click_heatmap&days=' + currentDays, function(r) {
        if (r.success) {
            if (charts.source) charts.source.destroy();
            charts.source = new Chart(document.getElementById('chart-source'), {
                type: 'bar',
                data: {
                    labels: r.data.by_source.map(d => d.source_page),
                    datasets: [{
                        label: 'คลิก',
                        data: r.data.by_source.map(d => d.clicks),
                        backgroundColor: '#e60000'
                    }]
                },
                options: {
                    responsive: true,
                    indexAxis: 'y',
                    plugins: { legend: { display: false } }
                }
            });
        }
    });
    
    // Hourly Activity
    $.get('api.php?action=hourly_stats&days=' + currentDays, function(r) {
        if (r.success) {
            if (charts.hourly) charts.hourly.destroy();
            charts.hourly = new Chart(document.getElementById('chart-hourly'), {
                type: 'bar',
                data: {
                    labels: r.data.map(d => d.hour + ':00 น.'),
                    datasets: [{
                        label: 'กิจกรรม',
                        data: r.data.map(d => d.total),
                        backgroundColor: '#3b82f6'
                    }]
                },
                options: {
                    responsive: true,
                    plugins: { legend: { display: false } }
                }
            });
        }
    });
    
    // Top Categories
    $.get('api.php?action=category_stats&days=' + currentDays, function(r) {
        if (r.success) {
            if (charts.categories) charts.categories.destroy();
            charts.categories = new Chart(document.getElementById('chart-categories'), {
                type: 'pie',
                data: {
                    labels: r.data.map(d => d.category || 'อื่นๆ'),
                    datasets: [{
                        data: r.data.map(d => d.views),
                        backgroundColor: ['#e60000', '#f59e0b', '#10b981', '#3b82f6', '#8b5cf6', '#ec4899']
                    }]
                },
                options: {
                    responsive: true,
                    plugins: { legend: { display: true, position: 'right' } }
                }
            });
        }
    });
}

// ============================================
// PRODUCTS TAB
// ============================================
function loadProducts() {
    // Search Analytics
    $.get('api.php?action=search_analytics&days=' + currentDays, function(r) {
        if (r.success) {
            let popHtml = '';
            r.data.popular_searches.forEach((s, i) => {
                popHtml += `<div class="flex justify-between items-center p-3 rounded-xl ${i % 2 === 0 ? 'bg-gray-50' : ''}">
                    <span class="font-medium text-gray-800">${s.query}</span>
                    <span class="text-xs font-bold text-gray-500 bg-gray-200 px-2 py-1 rounded-full">${s.search_count} ครั้ง</span>
                </div>`;
            });
            $('#popular-searches-list').html(popHtml || '<p class="text-gray-400 text-center py-4">ไม่มีข้อมูล</p>');
            
            let zeroHtml = '';
            r.data.zero_results.forEach((s, i) => {
                zeroHtml += `<div class="flex justify-between items-center p-3 rounded-xl ${i % 2 === 0 ? 'bg-red-50' : ''}">
                    <span class="font-medium text-gray-800">${s.query}</span>
                    <span class="text-xs font-bold text-red-600 bg-red-100 px-2 py-1 rounded-full">${s.search_count} ครั้ง</span>
                </div>`;
            });
            $('#zero-results-list').html(zeroHtml || '<p class="text-gray-400 text-center py-4">ไม่มีข้อมูล</p>');
        }
    });
    
    // Click Position Chart
    $.get('api.php?action=click_heatmap&days=' + currentDays, function(r) {
        if (r.success && r.data.by_position) {
            if (charts.position) charts.position.destroy();
            charts.position = new Chart(document.getElementById('chart-position'), {
                type: 'bar',
                data: {
                    labels: r.data.by_position.map(d => d.position_range.replace('Position ', 'ตำแหน่ง ')),
                    datasets: [{
                        label: 'คลิก',
                        data: r.data.by_position.map(d => d.clicks),
                        backgroundColor: '#e60000'
                    }]
                },
                options: {
                    responsive: true,
                    plugins: { legend: { display: false } }
                }
            });
        }
    });
    
    // Product Performance Table
    $.get('api.php?action=product_performance&days=' + currentDays, function(r) {
        if (r.success) {
            let html = '';
            r.data.forEach(p => {
                html += `<tr class="hover:bg-gray-50">
                    <td class="p-4 font-medium text-gray-800">
                        <a href="../../../product-detail.php?id=${p.id}" target="_blank" class="hover:text-[#e60000] hover:underline flex items-center gap-1">
                            ${p.name}
                            <span class="material-symbols-outlined text-sm text-gray-400">open_in_new</span>
                        </a>
                    </td>
                    <td class="p-4 text-gray-600">${p.category || '-'}</td>
                    <td class="p-4 text-gray-600">${p.brand || '-'}</td>
                    <td class="p-4 text-right font-bold">${formatNumber(p.views)}</td>
                    <td class="p-4 text-right font-bold">${formatNumber(p.clicks)}</td>
                    <td class="p-4 text-right">
                        <span class="px-2 py-1 rounded-full text-xs font-bold ${p.ctr >= 10 ? 'bg-emerald-100 text-emerald-700' : 'bg-gray-100 text-gray-600'}">${p.ctr}%</span>
                    </td>
                </tr>`;
            });
            $('#products-tbody').html(html || '<tr><td colspan="6" class="p-8 text-center text-gray-400">ไม่มีข้อมูล</td></tr>');
        }
    });
}

// ============================================
// FUNNEL TAB
// ============================================
function loadFunnel() {
    $.get('api.php?action=funnel&days=' + currentDays, function(r) {
        if (r.success) {
            const d = r.data;
            $('#funnel-views').text(formatNumber(d.views));
            $('#funnel-clicks').text(formatNumber(d.clicks));
            $('#funnel-carts').text(formatNumber(d.carts));
            $('#funnel-orders').text(formatNumber(d.orders));
            
            $('#funnel-rate-1').text((d.views > 0 ? (d.clicks / d.views * 100).toFixed(1) : 0) + '%');
            $('#funnel-rate-2').text((d.clicks > 0 ? (d.carts / d.clicks * 100).toFixed(1) : 0) + '%');
            $('#funnel-rate-3').text((d.carts > 0 ? (d.orders / d.carts * 100).toFixed(1) : 0) + '%');
            
            // Funnel Chart
            if (charts.funnel) charts.funnel.destroy();
            charts.funnel = new Chart(document.getElementById('chart-funnel'), {
                type: 'bar',
                data: {
                    labels: ['ดูสินค้า', 'คลิกสินค้า', 'เพิ่มลงตะกร้า', 'สั่งซื้อ'],
                    datasets: [{
                        label: 'จำนวน',
                        data: [d.views, d.clicks, d.carts, d.orders],
                        backgroundColor: ['#3b82f6', '#8b5cf6', '#f59e0b', '#10b981']
                    }]
                },
                options: {
                    responsive: true,
                    plugins: { legend: { display: false } },
                    scales: { y: { beginAtZero: true } }
                }
            });
            
            // Drop-off Analysis
            let dropHtml = '';
            if (d.views > 0) {
                const dropView = 100 - (d.clicks / d.views * 100);
                const dropClick = d.clicks > 0 ? 100 - (d.carts / d.clicks * 100) : 100;
                const dropCart = d.carts > 0 ? 100 - (d.orders / d.carts * 100) : 100;
                
                dropHtml = `
                    <div class="flex items-center justify-between p-3 rounded-xl bg-red-50">
                        <span class="text-gray-700">ดู → คลิก</span>
                        <span class="font-bold text-red-600">${dropView.toFixed(1)}% หลุด</span>
                    </div>
                    <div class="flex items-center justify-between p-3 rounded-xl bg-amber-50">
                        <span class="text-gray-700">คลิก → ตะกร้า</span>
                        <span class="font-bold text-amber-600">${dropClick.toFixed(1)}% หลุด</span>
                    </div>
                    <div class="flex items-center justify-between p-3 rounded-xl bg-blue-50">
                        <span class="text-gray-700">ตะกร้า → สั่งซื้อ</span>
                        <span class="font-bold text-blue-600">${dropCart.toFixed(1)}% หลุด</span>
                    </div>
                `;
            }
            $('#dropoff-analysis').html(dropHtml || '<p class="text-gray-400 text-center py-4">ไม่มีข้อมูล</p>');
        }
    });
}

// ============================================
// CUSTOMERS TAB
// ============================================
function loadCustomers() {
    $.get('api.php?action=customers&days=' + currentDays, function(r) {
        if (r.success) {
            const d = r.data;
            $('#cust-total').text(formatNumber(d.total));
            $('#cust-new').text(formatNumber(d.new_customers));
            $('#cust-returning').text(formatNumber(d.returning));
            $('#cust-ltv').text(formatCurrency(d.avg_ltv));
            
            $('#rfm-vip').text(formatNumber(d.segments.vip));
            $('#rfm-loyal').text(formatNumber(d.segments.loyal));
            $('#rfm-risk').text(formatNumber(d.segments.at_risk));
            $('#rfm-lost').text(formatNumber(d.segments.lost));
            
            // Segments Chart
            if (charts.segments) charts.segments.destroy();
            charts.segments = new Chart(document.getElementById('chart-segments'), {
                type: 'doughnut',
                data: {
                    labels: ['VIP', 'ภักดี', 'ทั่วไป', 'เสี่ยงหลุด', 'หายไป'],
                    datasets: [{
                        data: [d.segments.vip, d.segments.loyal, d.segments.regular, d.segments.at_risk, d.segments.lost],
                        backgroundColor: ['#10b981', '#3b82f6', '#8b5cf6', '#f59e0b', '#ef4444']
                    }]
                },
                options: {
                    responsive: true,
                    plugins: { legend: { display: true, position: 'right' } }
                }
            });
            
            // Growth Chart
            if (d.growth && d.growth.length > 0) {
                if (charts.custGrowth) charts.custGrowth.destroy();
                charts.custGrowth = new Chart(document.getElementById('chart-cust-growth'), {
                    type: 'line',
                    data: {
                        labels: d.growth.map(g => g.date_label),
                        datasets: [{
                            label: 'ลูกค้าใหม่',
                            data: d.growth.map(g => g.count),
                            borderColor: '#10b981',
                            backgroundColor: 'rgba(16, 185, 129, 0.1)',
                            fill: true,
                            tension: 0.4
                        }]
                    },
                    options: {
                        responsive: true,
                        plugins: { legend: { display: false } },
                        scales: { y: { beginAtZero: true } }
                    }
                });
            }
        }
    });
}

// ============================================
// OPPORTUNITIES TAB
// ============================================
function loadOpportunities() {
    $.get('api.php?action=opportunities&days=' + currentDays, function(r) {
        if (r.success) {
            let html = '';
            r.data.zero_searches.forEach((s, i) => {
                html += `<div class="p-4 rounded-xl ${i % 2 === 0 ? 'bg-amber-50' : 'bg-white'} border border-amber-200">
                    <div class="flex justify-between items-start">
                        <div>
                            <p class="font-bold text-gray-800">"${s.query}"</p>
                            <p class="text-xs text-gray-500 mt-1">ค้นหา ${s.search_count} ครั้ง แต่ไม่เจอ</p>
                        </div>
                        <span class="material-symbols-outlined text-amber-500">lightbulb</span>
                    </div>
                </div>`;
            });
            $('#product-opportunities').html(html || '<p class="text-gray-400 text-center py-4">ไม่พบโอกาส</p>');
            
            // Underperforming
            let underHtml = '';
            r.data.underperforming.forEach((p, i) => {
                underHtml += `<div class="p-4 rounded-xl ${i % 2 === 0 ? 'bg-red-50' : 'bg-white'} border border-red-200">
                    <div class="flex justify-between items-start">
                        <div>
                            <a href="../../../product-detail.php?id=${p.id}" target="_blank" class="font-bold text-gray-800 hover:text-[#e60000] hover:underline flex items-center gap-1">
                                ${p.name}
                                <span class="material-symbols-outlined text-xs text-gray-400">open_in_new</span>
                            </a>
                            <p class="text-xs text-gray-500 mt-1">ดู ${formatNumber(p.views)} ครั้ง, คลิก ${formatNumber(p.clicks)} ครั้ง (${p.ctr}%)</p>
                        </div>
                        <span class="material-symbols-outlined text-red-500">trending_down</span>
                    </div>
                </div>`;
            });
            $('#underperforming-products').html(underHtml || '<p class="text-gray-400 text-center py-4">สินค้าทั้งหมดทำงานได้ดี!</p>');
            
            // Cross-sell
            let crossHtml = '';
            if (r.data.crosssell && r.data.crosssell.length > 0) {
                r.data.crosssell.forEach((pair, i) => {
                    crossHtml += `<div class="p-4 rounded-xl ${i % 2 === 0 ? 'bg-blue-50' : 'bg-white'} border border-blue-200">
                        <div class="flex items-center gap-2 flex-wrap">
                            <a href="../../../product-detail.php?id=${pair.product1_id}" target="_blank" class="font-medium text-gray-800 text-sm hover:text-[#e60000] hover:underline">${pair.product1}</a>
                            <span class="material-symbols-outlined text-blue-500 text-lg">link</span>
                            <a href="../../../product-detail.php?id=${pair.product2_id}" target="_blank" class="font-medium text-gray-800 text-sm hover:text-[#e60000] hover:underline">${pair.product2}</a>
                        </div>
                        <p class="text-xs text-gray-500 mt-1">${pair.count} คนดูทั้งคู่</p>
                    </div>`;
                });
            }
            $('#crosssell-opportunities').html(crossHtml || '<p class="text-gray-400 text-center py-4">ข้อมูลยังไม่เพียงพอ</p>');
        }
    });
}

// ============================================
// PRICING TAB
// ============================================
function loadPricing() {
    $.get('api.php?action=pricing_stats&days=' + currentDays, function(r) {
        if (r.success) {
            const d = r.data;
            $('#pricing-margin').text(d.avg_margin + '%');
            $('#pricing-competitive').text(d.competitive_count + ' รายการ');
            $('#pricing-potential').text(formatCurrency(d.revenue_potential));
        }
    });
}

function loadPricingRecommendations() {
    callAI('pricing', '#pricing-recommendations');
}

// ============================================
// WHAT-IF TAB
// ============================================
function loadWhatIf() {
    // Load categories for dropdown
    $.get('api.php?action=categories_list', function(r) {
        if (r.success) {
            let html = '<option value="all">สินค้าทั้งหมด</option>';
            r.data.forEach(c => {
                html += `<option value="${c.id}">${c.name}</option>`;
            });
            $('#whatif-target').html(html);
        }
    });
    
    // Load past promotions
    $.get('api.php?action=past_promotions&days=' + currentDays, function(r) {
        if (r.success && r.data.length > 0) {
            let html = '';
            r.data.forEach(p => {
                const impact = p.sales_increase > 0 ? 'text-emerald-600' : 'text-red-600';
                html += `<div class="p-4 rounded-xl bg-gray-50 flex justify-between items-center">
                    <div>
                        <p class="font-bold text-gray-800">${p.name}</p>
                        <p class="text-xs text-gray-500">${p.date_range} • ลด ${p.discount}%</p>
                    </div>
                    <div class="text-right">
                        <p class="font-bold ${impact}">${p.sales_increase > 0 ? '+' : ''}${p.sales_increase}%</p>
                        <p class="text-xs text-gray-500">ผลต่อยอดขาย</p>
                    </div>
                </div>`;
            });
            $('#past-promotions').html(html);
        } else {
            $('#past-promotions').html('<p class="text-gray-400 text-center py-4">ไม่มีข้อมูลโปรโมชั่นที่ผ่านมา</p>');
        }
    });
}

// Update slider display
document.getElementById('whatif-amount')?.addEventListener('input', function() {
    document.getElementById('whatif-amount-display').textContent = this.value + '%';
});

function runSimulation() {
    const type = $('#whatif-type').val();
    const target = $('#whatif-target').val();
    const amount = $('#whatif-amount').val();
    
    $('#whatif-results').html('<div class="text-center py-8"><div class="inline-block animate-spin rounded-full h-6 w-6 border-b-2 border-[#e60000]"></div><p class="text-gray-500 text-sm mt-2">กำลังจำลอง...</p></div>');
    
    $.ajax({
        url: 'api.php',
        method: 'POST',
        contentType: 'application/json',
        headers: {
            'X-CSRF-TOKEN': $('meta[name="csrf-token"]').attr('content')
        },
        data: JSON.stringify({ 
            action: 'simulate', 
            type: type, 
            target: target, 
            amount: amount,
            days: currentDays 
        }),
        success: function(r) {
            if (r.success) {
                const d = r.data;
                $('#whatif-results').html(`
                    <h4 class="font-bold text-gray-700 mb-4">ผลลัพธ์ที่คาดการณ์</h4>
                    <div class="space-y-3">
                        <div class="flex justify-between items-center p-3 rounded-xl bg-white">
                            <span class="text-gray-600">รายได้</span>
                            <span class="font-bold ${d.revenue_change >= 0 ? 'text-emerald-600' : 'text-red-600'}">${d.revenue_change >= 0 ? '+' : ''}${d.revenue_change}%</span>
                        </div>
                        <div class="flex justify-between items-center p-3 rounded-xl bg-white">
                            <span class="text-gray-600">ยอดสั่งซื้อ</span>
                            <span class="font-bold ${d.orders_change >= 0 ? 'text-emerald-600' : 'text-red-600'}">${d.orders_change >= 0 ? '+' : ''}${d.orders_change}%</span>
                        </div>
                        <div class="flex justify-between items-center p-3 rounded-xl bg-white">
                            <span class="text-gray-600">กำไร</span>
                            <span class="font-bold ${d.margin_change >= 0 ? 'text-emerald-600' : 'text-red-600'}">${d.margin_change >= 0 ? '+' : ''}${d.margin_change}%</span>
                        </div>
                        <div class="flex justify-between items-center p-3 rounded-xl bg-white">
                            <span class="text-gray-600">ความมั่นใจ</span>
                            <span class="font-bold text-blue-600">${d.confidence}%</span>
                        </div>
                    </div>
                    <div class="mt-4 p-3 rounded-xl bg-blue-50 text-sm text-blue-700">
                        <strong>AI แนะนำ:</strong> ${d.ai_note}
                    </div>
                `);
            }
        }
    });
}

// ============================================
// AI FUNCTIONS
// ============================================
function callAI(preset, targetElement = null) {
    const outputEl = targetElement || '#ai-text';
    
    if (!targetElement) {
        $('#ai-response').removeClass('hidden');
        $('#ai-chart-container').addClass('hidden');
    }
    
    $(outputEl).html('<div class="text-center"><div class="inline-block animate-spin rounded-full h-6 w-6 border-b-2 border-gray-500"></div><p class="text-gray-500 text-sm mt-2">AI กำลังวิเคราะห์...</p></div>');

    $.ajax({
        url: 'api-analytics.php',
        method: 'POST',
        contentType: 'application/json',
        headers: {
            'X-CSRF-TOKEN': $('meta[name="csrf-token"]').attr('content')
        },
        data: JSON.stringify({ preset: preset, days: currentDays }),
        success: function(r) {
            if (r.success) {
                // Parse markdown to HTML
                const htmlContent = marked.parse(r.answer);
                $(outputEl).html('<div class="ai-markdown">' + htmlContent + '</div>');
                
                // Show chart if available (only for main AI tab)
                if (!targetElement && r.chart_config) {
                    $('#ai-chart-container').removeClass('hidden');
                    if (charts.aiChart) charts.aiChart.destroy();
                    charts.aiChart = new Chart(document.getElementById('ai-chart'), r.chart_config);
                }
            } else {
                $(outputEl).html('<span class="text-red-600">เกิดข้อผิดพลาด: ' + (r.message || r.answer) + '</span>');
            }
        },
        error: function(xhr) {
            $(outputEl).html('<span class="text-red-600">เกิดข้อผิดพลาด: ' + (xhr.status == 403 ? 'กรุณา refresh หน้า' : 'ไม่สามารถเชื่อมต่อได้') + '</span>');
        }
    });
}

function callAICustom() {
    const question = $('#ai-question').val().trim();
    if (!question) { alert('กรุณาใส่คำถาม'); return; }
    
    $('#ai-response').removeClass('hidden');
    $('#ai-chart-container').addClass('hidden');
    $('#ai-text').html('<div class="text-center"><div class="inline-block animate-spin rounded-full h-6 w-6 border-b-2 border-gray-500"></div><p class="text-gray-500 text-sm mt-2">AI กำลังวิเคราะห์...</p></div>');

    $.ajax({
        url: 'api-analytics.php',
        method: 'POST',
        contentType: 'application/json',
        headers: {
            'X-CSRF-TOKEN': $('meta[name="csrf-token"]').attr('content')
        },
        data: JSON.stringify({ question: question, days: currentDays }),
        success: function(r) {
            if (r.success) {
                // Parse markdown to HTML
                const htmlContent = marked.parse(r.answer);
                $('#ai-text').html('<div class="ai-markdown">' + htmlContent + '</div>');
            } else {
                $('#ai-text').html('<span class="text-red-600">เกิดข้อผิดพลาด: ' + (r.message || r.answer) + '</span>');
            }
        },
        error: function(xhr) {
            $('#ai-text').html('<span class="text-red-600">เกิดข้อผิดพลาด: ' + (xhr.status == 403 ? 'กรุณา refresh หน้า' : 'ไม่สามารถเชื่อมต่อได้') + '</span>');
        }
    });
}

// Initial Load
$(document).ready(function() {
    loadStats();
    loadOverview();
    initHelpPopups();
});

// Help Popup System
function initHelpPopups() {
    // Create popup element
    if (!$('#help-popup').length) {
        $('body').append('<div id="help-popup" class="help-popup"></div>');
    }
    
    const popup = $('#help-popup');
    
    // Event delegation for help icons
    $(document).on('click', '.help-icon', function(e) {
        e.stopPropagation();
        const helpText = $(this).data('help');
        const rect = this.getBoundingClientRect();
        
        // Position popup
        popup.html(helpText)
            .css({
                top: rect.bottom + 10 + 'px',
                left: Math.min(rect.left, window.innerWidth - 320) + 'px'
            })
            .addClass('active');
    });
    
    // Close popup when clicking outside
    $(document).on('click', function(e) {
        if (!$(e.target).closest('.help-icon, .help-popup').length) {
            popup.removeClass('active');
        }
    });
    
    // Close on scroll
    $(window).on('scroll', function() {
        popup.removeClass('active');
    });
}
</script>

<?php include '../../includes/footer.php'; ?>
