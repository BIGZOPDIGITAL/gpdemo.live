<?php
// GP.Parts Admin - orders/index.php
session_start();
require_once '../../../config/database.php';
require_once '../../includes/header.php';

if (!isset($_SESSION['admin_id'])) { header("Location: ../../login.php"); exit(); }

// KPI counts (PHP, fast)
try {
    $kpi = $pdo->query("
        SELECT
            COUNT(*) as total,
            SUM(CASE WHEN status = 'pending_slip_check' THEN 1 ELSE 0 END) as pending_slip,
            SUM(CASE WHEN status = 'paid'               THEN 1 ELSE 0 END) as paid,
            SUM(CASE WHEN status = 'shipping'           THEN 1 ELSE 0 END) as shipping,
            SUM(CASE WHEN DATE(created_at) = CURDATE()  THEN 1 ELSE 0 END) as today,
            SUM(CASE WHEN DATE(created_at) = CURDATE()  THEN total_amount ELSE 0 END) as today_revenue,
            SUM(CASE WHEN status = 'pending_slip_check' AND created_at < NOW() - INTERVAL 24 HOUR THEN 1 ELSE 0 END) as pending_long,
            SUM(CASE WHEN status = 'paid' AND created_at < NOW() - INTERVAL 48 HOUR THEN 1 ELSE 0 END) as paid_long
        FROM orders
    ")->fetch(PDO::FETCH_ASSOC);
} catch(Exception $e) {
    $kpi = ['total'=>0,'pending_slip'=>0,'paid'=>0,'shipping'=>0,'today'=>0,'today_revenue'=>0,'pending_long'=>0,'paid_long'=>0];
}
$alerts_count = ($kpi['pending_long'] ?? 0) + ($kpi['paid_long'] ?? 0);
?>

<div class="p-6 bg-[#f8fafc] min-h-screen font-sans">

    <div class="flex justify-between items-center mb-6">
        <div>
            <h1 class="text-2xl font-black text-gray-800 tracking-tight">จัดการคำสั่งซื้อ (Orders)</h1>
            <p class="text-sm text-gray-500 font-medium mt-1">รายการสั่งซื้อและสถานะการจัดส่ง</p>
        </div>
        <div class="flex gap-2">
            <button onclick="exportCSV()"
                    class="bg-gray-100 text-gray-600 px-5 py-2.5 rounded-full font-bold text-sm flex items-center gap-2 hover:bg-gray-200 transition-all">
                <span class="material-symbols-outlined text-lg">download</span> Export CSV
            </button>
            <button onclick="loadOrders(1)"
                    class="bg-[#e60000] hover:bg-[#cc0000] text-white px-5 py-2.5 rounded-full font-bold transition-all flex items-center gap-2 text-sm">
                <span class="material-symbols-outlined">refresh</span> รีเฟรช
            </button>
        </div>
    </div>

    <!-- KPI Cards -->
    <div class="grid grid-cols-2 md:grid-cols-3 lg:grid-cols-6 gap-4 mb-6">
        <?php
        $cards = [
            ['label'=>'ทั้งหมด',     'val'=>number_format($kpi['total']),         'icon'=>'receipt_long',   'cls'=>'text-gray-500',   'filter'=>''],
            ['label'=>'รอตรวจสลิป',  'val'=>number_format($kpi['pending_slip']),  'icon'=>'pending_actions','cls'=>'text-gray-600',  'filter'=>'pending_slip_check'],
            ['label'=>'ชำระแล้ว',    'val'=>number_format($kpi['paid']),          'icon'=>'payments',        'cls'=>'text-gray-800',   'filter'=>'paid'],
            ['label'=>'กำลังส่ง',    'val'=>number_format($kpi['shipping']),      'icon'=>'local_shipping',  'cls'=>'text-gray-600', 'filter'=>'shipping'],
            ['label'=>'สั่งวันนี้',  'val'=>number_format($kpi['today']),         'icon'=>'today',           'cls'=>'text-gray-600','filter'=>'today'],
            ['label'=>'ยอดวันนี้',   'val'=>'฿'.number_format($kpi['today_revenue']), 'icon'=>'payments',    'cls'=>'text-[#e60000]',  'filter'=>'today'],
        ];
        foreach($cards as $c): ?>
        <div class="bg-white rounded-[20px] p-5 flex flex-col gap-2 cursor-pointer hover:bg-gray-50 transition-all group"
             onclick="quickFilter('<?php echo $c['filter']; ?>')">
            <p class="text-2xl font-black text-gray-900"><?php echo $c['val']; ?></p>
            <p class="text-xs text-gray-400 font-bold"><?php echo $c['label']; ?></p>
        </div>
        <?php endforeach; ?>
    </div>

    <!-- Alert Banner -->
    <?php if($alerts_count > 0): ?>
    <div id="alertBanner" class="bg-[#313131] rounded-full px-5 py-3 mb-4 flex items-center justify-between" style="display:none;">
        <div class="flex items-center gap-3">
            <span class="material-symbols-outlined text-gray-400">warning</span>
            <div>
                <p class="font-bold text-sm text-white">มี <?php echo $alerts_count; ?> รายการที่ต้องดูแล</p>
                <p class="text-xs text-gray-400 mt-0.5">
                    <?php if($kpi['pending_long'] > 0): ?>รอตรวจสลิป > 24 ชม.: <?php echo $kpi['pending_long']; ?><?php endif; ?>
                    <?php if($kpi['pending_long'] > 0 && $kpi['paid_long'] > 0): ?> · <?php endif; ?>
                    <?php if($kpi['paid_long'] > 0): ?>ชำระแล้วรอส่ง > 48 ชม.: <?php echo $kpi['paid_long']; ?><?php endif; ?>
                </p>
            </div>
        </div>
        <div class="flex items-center gap-2">
            <button onclick="quickFilter('pending_slip_check')" class="bg-[#171717] hover:bg-black text-white px-4 py-2 rounded-full text-xs font-bold transition-all">
                ดูรายการ
            </button>
            <div class="relative">
                <button onclick="toggleDismissMenu()" class="w-8 h-8 rounded-full bg-[#171717] hover:bg-black flex items-center justify-center text-gray-400 transition-all">
                    <span class="material-symbols-outlined text-lg">close</span>
                </button>
                <div id="dismissMenu" class="hidden absolute right-0 top-10 bg-white rounded-lg shadow-lg py-2 z-50 min-w-[140px]">
                    <button onclick="dismissAlert('2h')" class="w-full px-4 py-2 text-left text-sm text-gray-600 hover:bg-gray-50">ปิด 2 ชั่วโมง</button>
                    <button onclick="dismissAlert('today')" class="w-full px-4 py-2 text-left text-sm text-gray-600 hover:bg-gray-50">ปิดวันนี้</button>
                </div>
            </div>
        </div>
    </div>
    <script>
    (function() {
        const dismissed = localStorage.getItem('orderAlertDismissed');
        if (dismissed) {
            const dismissedTime = parseInt(dismissed);
            if (Date.now() < dismissedTime) return;
            localStorage.removeItem('orderAlertDismissed');
        }
        document.getElementById('alertBanner').style.display = 'flex';
    })();
    function toggleDismissMenu() {
        document.getElementById('dismissMenu').classList.toggle('hidden');
    }
    function dismissAlert(duration) {
        let until;
        if (duration === '2h') {
            until = Date.now() + (2 * 60 * 60 * 1000);
        } else {
            const tomorrow = new Date();
            tomorrow.setHours(23, 59, 59, 999);
            until = tomorrow.getTime();
        }
        localStorage.setItem('orderAlertDismissed', until.toString());
        document.getElementById('alertBanner').style.display = 'none';
        document.getElementById('dismissMenu').classList.add('hidden');
    }
    document.addEventListener('click', function(e) {
        const menu = document.getElementById('dismissMenu');
        if (!e.target.closest('#dismissMenu') && !e.target.closest('[onclick="toggleDismissMenu()"]')) {
            menu.classList.add('hidden');
        }
    });
    </script>
    <?php endif; ?>

    <!-- Quick Status Tabs -->
    <div class="flex gap-2 mb-4 overflow-x-auto pb-1 no-scrollbar">
        <?php
        $tabs = [
            ['','ทั้งหมด','all'],
            ['pending_slip_check','รอตรวจสลิป','slip'],
            ['pending_payment','รอชำระ','pay'],
            ['paid','ชำระแล้ว','paid'],
            ['shipping','กำลังส่ง','ship'],
            ['completed','สำเร็จ','done'],
            ['cancelled','ยกเลิก','cancel'],
        ];
        foreach($tabs as [$val,$lbl,$id]): ?>
        <button id="tab-<?php echo $id; ?>"
                onclick="setStatusTab('<?php echo $val; ?>')"
                class="status-tab shrink-0 px-5 py-2 rounded-full text-sm font-bold transition-all bg-gray-100 text-gray-500 hover:bg-gray-200">
            <?php echo $lbl; ?>
        </button>
        <?php endforeach; ?>
    </div>

    <!-- Stats Toggle -->
    <div class="mb-4">
        <button onclick="toggleStats()" class="flex items-center gap-2 text-sm text-gray-500 hover:text-gray-700 transition-colors">
            <span class="material-symbols-outlined text-sm" id="statsIcon">expand_more</span>
            <span>สถิติการขาย</span>
        </button>
    </div>
    
    <!-- Stats Panel (Hidden by default) -->
    <div id="statsPanel" class="hidden mb-6 grid grid-cols-1 lg:grid-cols-3 gap-4">
        <!-- Chart -->
        <div class="lg:col-span-2 bg-white rounded-2xl p-5">
            <h4 class="text-sm font-bold text-gray-700 mb-3 flex items-center gap-2">
                <span class="material-symbols-outlined text-gray-400 text-lg">trending_up</span>
                ยอดขาย 7 วันล่าสุด
            </h4>
            <canvas id="salesChart" height="120"></canvas>
        </div>
        
        <!-- Top Products & Customers -->
        <div class="space-y-4">
            <div class="bg-white rounded-2xl p-5">
                <h4 class="text-sm font-bold text-gray-700 mb-3 flex items-center gap-2">
                    <span class="material-symbols-outlined text-gray-400 text-lg">star</span>
                    สินค้าขายดี
                </h4>
                <div id="topProducts" class="text-sm text-gray-500">กำลังโหลด...</div>
            </div>
            <div class="bg-white rounded-2xl p-5">
                <h4 class="text-sm font-bold text-gray-700 mb-3 flex items-center gap-2">
                    <span class="material-symbols-outlined text-gray-400 text-lg">person</span>
                    ลูกค้าซื้อบ่อย
                </h4>
                <div id="topCustomers" class="text-sm text-gray-500">กำลังโหลด...</div>
            </div>
        </div>
    </div>

    <!-- Filters -->
    <div class="bg-white p-6 rounded-[24px] mb-6">
        <div class="grid grid-cols-1 md:grid-cols-5 gap-4 items-end">

            <div class="md:col-span-2">
                <label class="text-xs font-bold text-gray-400 uppercase tracking-wider mb-2 block ml-4">ค้นหา</label>
                <div class="relative">
                    <span class="material-symbols-outlined absolute left-4 top-3.5 text-gray-400 text-lg">search</span>
                    <input type="text" id="searchInput" onkeyup="handleSearch()"
                           placeholder="เลขคำสั่งซื้อ, ชื่อลูกค้า, เบอร์..."
                           class="w-full bg-gray-100 border-none rounded-full pl-12 pr-6 py-3 text-sm font-medium text-gray-700 placeholder-gray-400 focus:ring-2 focus:ring-[#e60000] focus:bg-white transition-all outline-none">
                </div>
            </div>

            <div>
                <label class="text-xs font-bold text-gray-400 uppercase tracking-wider mb-2 block ml-4">เรียง</label>
                <div class="relative">
                    <select id="filterSort" onchange="handleSearch()"
                            class="w-full bg-gray-100 border-none rounded-full px-6 py-3 text-sm font-medium text-gray-700 focus:ring-2 focus:ring-[#e60000] focus:bg-white transition-all outline-none appearance-none cursor-pointer">
                        <option value="newest">ใหม่ล่าสุด</option>
                        <option value="oldest">เก่าสุด</option>
                        <option value="price_high">ยอดเงินสูงไปต่ำ</option>
                    </select>
                    <span class="material-symbols-outlined absolute right-4 top-3.5 text-gray-400 pointer-events-none">expand_more</span>
                </div>
            </div>

            <div>
                <label class="text-xs font-bold text-gray-400 uppercase tracking-wider mb-2 block ml-4">จากวันที่</label>
                <input type="date" id="filterDateFrom" onchange="handleSearch()"
                       class="w-full bg-gray-100 border-none rounded-full px-5 py-3 text-sm font-medium text-gray-700 focus:ring-2 focus:ring-[#e60000] focus:bg-white transition-all outline-none">
            </div>

            <div>
                <label class="text-xs font-bold text-gray-400 uppercase tracking-wider mb-2 block ml-4">ถึงวันที่</label>
                <input type="date" id="filterDateTo" onchange="handleSearch()"
                       class="w-full bg-gray-100 border-none rounded-full px-5 py-3 text-sm font-medium text-gray-700 focus:ring-2 focus:ring-[#e60000] focus:bg-white transition-all outline-none">
            </div>
        </div>
    </div>

    <!-- Bulk Action Bar -->
    <div id="bulkBar" class="hidden bg-[#313131] text-white rounded-full px-5 py-3 mb-4 flex items-center gap-3 flex-wrap">
        <span class="material-symbols-outlined text-gray-400">check_box</span>
        <span id="bulkCount" class="text-sm font-bold">0 รายการ</span>
        <div class="flex gap-2 ml-auto flex-wrap">
            <button onclick="bulkPrintLabels()" class="bg-[#171717] hover:bg-black text-white px-4 py-2 rounded-full text-xs font-bold transition-all flex items-center gap-1">
                <span class="material-symbols-outlined text-sm">print</span> พิมพ์ใบปะหน้า
            </button>
            <button onclick="bulkPrintPickList()" class="bg-[#171717] hover:bg-black text-white px-4 py-2 rounded-full text-xs font-bold transition-all flex items-center gap-1">
                <span class="material-symbols-outlined text-sm">list_alt</span> ใบจัดของ
            </button>
            <select id="bulkStatus" class="bg-[#171717] text-white text-xs rounded-full px-3 py-2 font-medium outline-none">
                <option value="">สถานะ...</option>
                <option value="paid">ชำระแล้ว</option>
                <option value="shipping">กำลังส่ง</option>
                <option value="completed">สำเร็จ</option>
                <option value="cancelled">ยกเลิก</option>
            </select>
            <button onclick="applyBulkStatus()" class="bg-[#e60000] hover:bg-red-700 text-white px-4 py-2 rounded-full text-xs font-bold transition-all">
                ใช้
            </button>
            <button onclick="clearSelection()" class="text-gray-400 hover:text-white px-3 py-2 text-xs font-bold transition-all">
                ยกเลิก
            </button>
        </div>
    </div>

    <!-- Table -->
    <div class="bg-white rounded-[24px] overflow-hidden flex flex-col min-h-[400px]">
        <div class="overflow-x-auto">
            <table class="w-full text-left border-collapse">
                <thead class="bg-gray-50/50 border-b border-gray-100">
                    <tr>
                        <th class="p-3 pl-5 w-10">
                            <input type="checkbox" id="selectAll" onchange="toggleSelectAll(this)"
                                   class="w-4 h-4 rounded accent-[#e60000] cursor-pointer">
                        </th>
                        <th class="p-3 text-xs font-bold text-gray-400 uppercase">Order</th>
                        <th class="p-3 text-xs font-bold text-gray-400 uppercase">ลูกค้า</th>
                        <th class="p-3 text-xs font-bold text-gray-400 uppercase">รายการ</th>
                        <th class="p-3 text-xs font-bold text-gray-400 uppercase">ยอด</th>
                        <th class="p-3 text-xs font-bold text-gray-400 uppercase">การจัดส่ง</th>
                        <th class="p-3 text-xs font-bold text-gray-400 uppercase">สถานะ</th>
                        <th class="p-3 text-xs font-bold text-gray-400 uppercase text-right pr-5">จัดการ</th>
                    </tr>
                </thead>
                <tbody id="orderTableBody" class="divide-y divide-gray-50">
                    <tr><td colspan="6" class="p-10 text-center text-gray-400">กำลังโหลดข้อมูล...</td></tr>
                </tbody>
            </table>
        </div>
        <div id="paginationControls" class="p-6 border-t border-gray-100 flex justify-end gap-2 mt-auto"></div>
    </div>
</div>

<script src="https://cdn.jsdelivr.net/npm/chart.js"></script>
<style>
.no-scrollbar::-webkit-scrollbar{display:none}
.no-scrollbar{-ms-overflow-style:none;scrollbar-width:none}
.status-tab.active { background:#e60000; color:#fff; }
</style>

<script>
let currentPage = 1;
let searchTimer = null;
let selectedIds = [];
let currentStatusFilter = '';

// Security: Escape HTML to prevent XSS
function escapeHtml(str) {
    if (str === null || str === undefined) return '';
    const div = document.createElement('div');
    div.textContent = str;
    return div.innerHTML;
}

document.addEventListener('DOMContentLoaded', () => {
    setStatusTab('', false);
    loadOrders(1);
});

function handleSearch() {
    clearTimeout(searchTimer);
    searchTimer = setTimeout(() => { currentPage = 1; loadOrders(1); }, 400);
}

function quickFilter(filter) {
    if (filter === 'today') {
        const today = new Date().toISOString().slice(0,10);
        document.getElementById('filterDateFrom').value = today;
        document.getElementById('filterDateTo').value   = today;
        setStatusTab('', false);
    } else {
        setStatusTab(filter);
    }
    loadOrders(1);
}

function setStatusTab(val, doLoad = true) {
    currentStatusFilter = val;
    document.querySelectorAll('.status-tab').forEach(b => b.classList.remove('active'));
    const map = {'':'all','pending_slip_check':'slip','pending_payment':'pay','paid':'paid','shipping':'ship','completed':'done','cancelled':'cancel'};
    const el = document.getElementById('tab-' + (map[val] || 'all'));
    if (el) el.classList.add('active');
    if (doLoad) { currentPage = 1; loadOrders(1); }
}

function loadOrders(page) {
    const search   = document.getElementById('searchInput').value;
    const sort     = document.getElementById('filterSort').value;
    const dateFrom = document.getElementById('filterDateFrom').value;
    const dateTo   = document.getElementById('filterDateTo').value;
    const tbody    = document.getElementById('orderTableBody');
    tbody.style.opacity = '0.5';

    const params = new URLSearchParams({
        action: 'fetch', page, search,
        status: currentStatusFilter, sort,
        date_from: dateFrom, date_to: dateTo
    });

    fetch(`api.php?${params.toString()}`)
        .then(r => r.json())
        .then(data => {
            if (data.success) { renderTable(data.data); renderPagination(data.pagination); currentPage = page; }
            else alert('เกิดข้อผิดพลาด: ' + data.message);
        })
        .catch(console.error)
        .finally(() => { tbody.style.opacity = '1'; });
}

function renderTable(orders) {
    const tbody = document.getElementById('orderTableBody');
    if (!orders.length) {
        tbody.innerHTML = `<tr><td colspan="8" class="p-12 text-center text-gray-400"><span class="material-symbols-outlined text-4xl mb-2 text-gray-200 block">search_off</span><p class="font-medium">ไม่พบรายการสั่งซื้อ</p></td></tr>`;
        return;
    }
    let html = '';
    orders.forEach((o, idx) => {
        const checked = selectedIds.includes(o.id) ? 'checked' : '';
        const moreBadge = o.items_count > 1 ? `<span class="absolute bottom-0 right-0 bg-black/60 text-white text-[10px] font-bold px-1.5 py-0.5 rounded-tl-lg">+${o.items_count-1}</span>` : '';
        const imgHtml = (o.first_image && !o.first_image.includes('no-image'))
            ? `<img src="${o.first_image}" class="w-full h-full object-cover" onerror="this.parentNode.innerHTML='<div class=\\'w-full h-full bg-gray-50 flex items-center justify-center text-gray-300\\'><span class=\\'material-symbols-outlined text-xl\\'>receipt_long</span></div>'">`
            : `<div class="w-full h-full bg-gray-50 flex items-center justify-center text-gray-300"><span class="material-symbols-outlined text-xl">receipt_long</span></div>`;
        const slipDot = (o.slip_image && o.status==='pending_slip_check') ? '<span class="w-1.5 h-1.5 bg-red-500 rounded-full animate-pulse inline-block ml-1"></span>' : '';
        const unreadBadge = o.unread_messages > 0 ? `<span class="ml-2.5 inline-flex items-center justify-center w-6 h-6 rounded-full bg-red-500 text-white text-[10px] font-black leading-none shrink-0">${o.unread_messages}</span>` : '';
        
        // Items count display
        const itemsDisplay = o.items_count ? `<span class="text-sm font-medium text-gray-600">${o.items_count} ชิ้น</span>` : '<span class="text-gray-300 text-sm">-</span>';
        
        // Shipping display
        let shippingHtml = '';
        if (o.tracking_number) {
            const providerShort = (o.shipping_provider || '').replace(' Express', '').replace('Thailand Post', 'ไปรษณีย์');
            shippingHtml = `
                <div class="text-sm">
                    <span class="font-medium text-gray-700">${escapeHtml(providerShort || 'ขนส่ง')}</span>
                    <p class="text-xs text-gray-400 font-mono truncate max-w-[120px]" title="${escapeHtml(o.tracking_number)}">${escapeHtml(o.tracking_number)}</p>
                </div>`;
        } else {
            shippingHtml = `<span class="text-sm text-gray-300">ยังไม่กรอก</span>`;
        }

        html += `
        <tr class="hover:bg-gray-50/80 transition-colors group order-row" data-id="${o.id}" data-index="${idx}">
            <td class="py-3 px-4 pl-5">
                <input type="checkbox" class="row-cb w-4 h-4 rounded cursor-pointer accent-[#e60000]" value="${o.id}" onchange="onRowCheck(this, ${o.id})" ${checked}>
            </td>
            <td class="py-3 px-4">
                <div class="flex items-center gap-3">
                    <div class="w-11 h-11 rounded-xl bg-gray-100 overflow-hidden shrink-0 relative">
                        ${imgHtml}${moreBadge}
                    </div>
                    <div class="min-w-0">
                        <a href="detail.php?id=${o.id}" class="text-sm font-bold text-gray-800 hover:text-[#e60000] hover:underline flex items-center">#${o.order_number}${slipDot}${unreadBadge}</a>
                        <p class="text-xs text-gray-400">${o.created_at_fmt}</p>
                    </div>
                </div>
            </td>
            <td class="py-3 px-4">
                <p class="text-sm font-medium text-gray-800 truncate max-w-[120px]">${escapeHtml(o.customer_name || '-')}</p>
                <p class="text-xs text-gray-400">${escapeHtml(o.customer_phone || '-')}</p>
            </td>
            <td class="py-3 px-4 text-center">
                ${itemsDisplay}
            </td>
            <td class="py-3 px-4">
                <span class="text-sm font-black text-gray-900">฿${o.total_amount_fmt}</span>
            </td>
            <td class="py-3 px-4">
                ${shippingHtml}
            </td>
            <td class="py-3 px-4" onclick="event.stopPropagation()">
                <select onchange="quickStatus(${o.id}, this.value)" class="text-xs font-bold bg-gray-100 rounded-full px-3 py-1.5 cursor-pointer hover:bg-gray-200 transition-colors outline-none">
                    <option value="pending_payment" ${o.status==='pending_payment'?'selected':''}>รอชำระ</option>
                    <option value="pending_slip_check" ${o.status==='pending_slip_check'?'selected':''}>รอตรวจสลิป</option>
                    <option value="paid" ${o.status==='paid'?'selected':''}>ชำระแล้ว</option>
                    <option value="shipping" ${o.status==='shipping'?'selected':''}>กำลังส่ง</option>
                    <option value="completed" ${o.status==='completed'?'selected':''}>สำเร็จ</option>
                    <option value="cancelled" ${o.status==='cancelled'?'selected':''}>ยกเลิก</option>
                </select>
            </td>
            <td class="py-3 px-4 text-right pr-5">
                <div class="flex items-center justify-end gap-1.5">
                    <button onclick="event.stopPropagation(); printLabel(${o.id})" title="พิมพ์ใบปะหน้ากล่อง"
                            class="w-9 h-9 rounded-full bg-gray-100 flex items-center justify-center text-gray-400 hover:bg-gray-800 hover:text-white transition-all">
                        <span class="material-symbols-outlined text-lg">print</span>
                    </button>
                    <button onclick="event.stopPropagation(); printInvoice(${o.id})" title="พิมพ์อินวอย"
                            class="w-9 h-9 rounded-full bg-gray-100 flex items-center justify-center text-gray-400 hover:bg-gray-800 hover:text-white transition-all">
                        <span class="material-symbols-outlined text-lg">receipt_long</span>
                    </button>
                    <a href="detail.php?id=${o.id}" title="ดูรายละเอียด"
                       class="w-9 h-9 rounded-full bg-gray-100 flex items-center justify-center text-gray-400 hover:bg-[#e60000] hover:text-white transition-all">
                        <span class="material-symbols-outlined text-lg">visibility</span>
                    </a>
                </div>
            </td>
        </tr>`;
    });
    tbody.innerHTML = html;
    document.querySelectorAll('.row-cb').forEach(cb => {
        cb.checked = selectedIds.includes(parseInt(cb.value));
    });
    updateBulkBar();
}

// Quick Status Change
function quickStatus(orderId, newStatus) {
    const fd = new FormData();
    fd.append('action', 'update_status');
    fd.append('order_id', orderId);
    fd.append('status', newStatus);
    fetch('api.php', { method: 'POST', body: fd })
        .then(r => r.json())
        .then(d => {
            if(d.success) {
                showToast('อัปเดตสถานะสำเร็จ', 'success');
            } else {
                showToast('Error: ' + d.message, 'error');
                loadOrders(currentPage);
            }
        });
}

// Print Label (ใบปะหน้ากล่อง)
function printLabel(orderId) {
    window.open('shipping_label.php?id=' + orderId, '_blank');
}

// Print Invoice (อินวอย)
function printInvoice(orderId) {
    window.open('invoice.php?id=' + orderId, '_blank');
}

function rowClick(e, id) {
    if (e.target.type === 'checkbox') return;
    window.location = 'detail.php?id=' + id;
}

// ── Checkbox / Bulk ──────────────────────────────────────────
function onRowCheck(cb, id) {
    if (cb.checked) { if(!selectedIds.includes(id)) selectedIds.push(id); }
    else { selectedIds = selectedIds.filter(x => x !== id); }
    updateBulkBar();
}

function toggleSelectAll(master) {
    document.querySelectorAll('.row-cb').forEach(cb => {
        cb.checked = master.checked;
        const id = parseInt(cb.value);
        if (master.checked) { if(!selectedIds.includes(id)) selectedIds.push(id); }
        else { selectedIds = selectedIds.filter(x => x !== id); }
    });
    updateBulkBar();
}

function clearSelection() {
    selectedIds = [];
    document.querySelectorAll('.row-cb').forEach(cb => cb.checked = false);
    const all = document.getElementById('selectAll');
    if(all) all.checked = false;
    updateBulkBar();
}

function updateBulkBar() {
    const bar = document.getElementById('bulkBar');
    const cnt = document.getElementById('bulkCount');
    if(selectedIds.length > 0) {
        bar.classList.remove('hidden');
        cnt.textContent = selectedIds.length + ' รายการที่เลือก';
    } else {
        bar.classList.add('hidden');
    }
}

function applyBulkStatus() {
    const status = document.getElementById('bulkStatus').value;
    if (!status) { alert('กรุณาเลือกสถานะ'); return; }
    if (!confirm(`ต้องการเปลี่ยนสถานะ ${selectedIds.length} รายการ เป็น "${status}"?`)) return;

    const fd = new FormData();
    fd.append('action', 'bulk_status');
    fd.append('status', status);
    selectedIds.forEach(id => fd.append('order_ids[]', id));

    fetch('api.php', { method: 'POST', body: fd })
        .then(r => r.json())
        .then(d => {
            if(d.success) { clearSelection(); loadOrders(currentPage); }
            else alert('Error: ' + d.message);
        });
}

// ── Export CSV ────────────────────────────────────────────────
function exportCSV() {
    const search   = document.getElementById('searchInput').value;
    const sort     = document.getElementById('filterSort').value;
    const dateFrom = document.getElementById('filterDateFrom').value;
    const dateTo   = document.getElementById('filterDateTo').value;
    const params = new URLSearchParams({
        action: 'export_csv', search,
        status: currentStatusFilter, sort,
        date_from: dateFrom, date_to: dateTo
    });
    window.location = 'api.php?' + params.toString();
}

function renderPagination(pg) {
    const container = document.getElementById('paginationControls');
    let html = '';
    if (pg.total_pages > 1) {
        html += `<button onclick="loadOrders(${pg.current_page-1})" class="px-4 py-2 rounded-full text-sm font-bold transition-all ${pg.current_page>1?'bg-gray-100 text-gray-500 hover:bg-gray-200':'bg-gray-50 text-gray-300 cursor-not-allowed'}" ${pg.current_page<=1?'disabled':''}>Prev</button>`;
        let s = Math.max(1,pg.current_page-2), e = Math.min(pg.total_pages,s+4);
        if(e-s<4) s = Math.max(1,e-4);
        for(let i=s;i<=e;i++){
            const ac = i===pg.current_page?'bg-[#e60000] text-white':'bg-gray-100 text-gray-500 hover:bg-gray-200';
            html += `<button onclick="loadOrders(${i})" class="w-9 h-9 rounded-full text-sm font-bold ml-1 transition-all ${ac}">${i}</button>`;
        }
        html += `<button onclick="loadOrders(${pg.current_page+1})" class="px-4 py-2 rounded-full text-sm font-bold ml-1 transition-all ${pg.current_page<pg.total_pages?'bg-gray-100 text-gray-500 hover:bg-gray-200':'bg-gray-50 text-gray-300 cursor-not-allowed'}" ${pg.current_page>=pg.total_pages?'disabled':''}>Next</button>`;
    }
    html += `<div class="flex items-center ml-4 text-xs font-medium text-gray-400 bg-gray-100 px-3 py-1 rounded-full">หน้า ${pg.current_page}/${pg.total_pages} · ${pg.total_items} รายการ</div>`;
    container.innerHTML = html;
}

// ── Bulk Print ────────────────────────────────────────────────
function bulkPrintLabels() {
    if (selectedIds.length === 0) { showToast('กรุณาเลือก order', 'error'); return; }
    window.open('shipping_label.php?ids=' + selectedIds.join(','), '_blank');
}

function bulkPrintPickList() {
    if (selectedIds.length === 0) { showToast('กรุณาเลือก order', 'error'); return; }
    window.open('pick_list.php?ids=' + selectedIds.join(','), '_blank');
}

// ── Toast Notification ────────────────────────────────────────
function showToast(message, type = 'success') {
    const toast = document.createElement('div');
    const bgColor = type === 'success' ? 'bg-gray-900' : 'bg-red-600';
    toast.className = `fixed bottom-6 right-6 ${bgColor} text-white px-5 py-3 rounded-xl text-sm font-medium z-50 animate-fade-in`;
    toast.innerHTML = `<span class="material-symbols-outlined text-sm align-middle mr-2">${type === 'success' ? 'check_circle' : 'error'}</span>${message}`;
    document.body.appendChild(toast);
    setTimeout(() => { toast.classList.add('opacity-0', 'transition-opacity'); setTimeout(() => toast.remove(), 300); }, 3000);
}

// ── Keyboard Shortcuts ────────────────────────────────────────
let focusedRowIndex = -1;
document.addEventListener('keydown', function(e) {
    const rows = document.querySelectorAll('.order-row');
    if (!rows.length) return;
    
    // Arrow Down
    if (e.key === 'ArrowDown') {
        e.preventDefault();
        focusedRowIndex = Math.min(focusedRowIndex + 1, rows.length - 1);
        highlightRow(rows, focusedRowIndex);
    }
    // Arrow Up
    else if (e.key === 'ArrowUp') {
        e.preventDefault();
        focusedRowIndex = Math.max(focusedRowIndex - 1, 0);
        highlightRow(rows, focusedRowIndex);
    }
    // Enter - Open detail
    else if (e.key === 'Enter' && focusedRowIndex >= 0) {
        e.preventDefault();
        const id = rows[focusedRowIndex].dataset.id;
        window.location = 'detail.php?id=' + id;
    }
    // Space - Toggle checkbox
    else if (e.key === ' ' && focusedRowIndex >= 0 && !['INPUT','SELECT','TEXTAREA'].includes(document.activeElement.tagName)) {
        e.preventDefault();
        const cb = rows[focusedRowIndex].querySelector('.row-cb');
        if (cb) { cb.checked = !cb.checked; cb.dispatchEvent(new Event('change')); }
    }
    // P - Print
    else if (e.key === 'p' && focusedRowIndex >= 0 && !['INPUT','SELECT','TEXTAREA'].includes(document.activeElement.tagName)) {
        e.preventDefault();
        const id = rows[focusedRowIndex].dataset.id;
        printLabel(id);
    }
    // R - Refresh
    else if (e.key === 'r' && !['INPUT','SELECT','TEXTAREA'].includes(document.activeElement.tagName)) {
        e.preventDefault();
        loadOrders(currentPage);
    }
});

function highlightRow(rows, index) {
    rows.forEach((r, i) => {
        r.classList.toggle('bg-gray-100', i === index);
        r.classList.toggle('ring-2', i === index);
        r.classList.toggle('ring-[#e60000]/30', i === index);
    });
    if (rows[index]) rows[index].scrollIntoView({ behavior: 'smooth', block: 'nearest' });
}

// ── Stats Dashboard ────────────────────────────────────────
let salesChart = null;
let statsLoaded = false;

function toggleStats() {
    const panel = document.getElementById('statsPanel');
    const icon = document.getElementById('statsIcon');
    panel.classList.toggle('hidden');
    icon.textContent = panel.classList.contains('hidden') ? 'expand_more' : 'expand_less';
    if (!statsLoaded && !panel.classList.contains('hidden')) {
        loadStats();
        statsLoaded = true;
    }
}

function loadStats() {
    fetch('api.php?action=get_stats')
        .then(r => r.json())
        .then(data => {
            if (data.success) {
                renderSalesChart(data.chart);
                renderTopProducts(data.top_products);
                renderTopCustomers(data.top_customers);
            }
        });
}

function renderSalesChart(chartData) {
    const ctx = document.getElementById('salesChart').getContext('2d');
    if (salesChart) salesChart.destroy();
    salesChart = new Chart(ctx, {
        type: 'bar',
        data: {
            labels: chartData.labels,
            datasets: [{
                label: 'ยอดขาย (บาท)',
                data: chartData.values,
                backgroundColor: '#e60000',
                borderRadius: 6,
            }]
        },
        options: {
            responsive: true,
            plugins: { legend: { display: false } },
            scales: {
                y: { beginAtZero: true, grid: { color: '#f3f4f6' } },
                x: { grid: { display: false } }
            }
        }
    });
}

function renderTopProducts(products) {
    const container = document.getElementById('topProducts');
    if (!products.length) { container.innerHTML = '<p class="text-gray-400 text-xs">ยังไม่มีข้อมูล</p>'; return; }
    container.innerHTML = products.map((p, i) => `
        <div class="flex justify-between items-center py-1.5 ${i > 0 ? 'border-t border-gray-100' : ''}">
            <span class="truncate text-gray-700">${p.name}</span>
            <span class="text-xs font-bold text-gray-500 shrink-0 ml-2">${p.qty} ชิ้น</span>
        </div>
    `).join('');
}

function renderTopCustomers(customers) {
    const container = document.getElementById('topCustomers');
    if (!customers.length) { container.innerHTML = '<p class="text-gray-400 text-xs">ยังไม่มีข้อมูล</p>'; return; }
    container.innerHTML = customers.map((c, i) => `
        <div class="flex justify-between items-center py-1.5 ${i > 0 ? 'border-t border-gray-100' : ''}">
            <span class="truncate text-gray-700">${c.name}</span>
            <span class="text-xs font-bold text-gray-500 shrink-0 ml-2">${c.orders} orders</span>
        </div>
    `).join('');
}
</script>

<?php require_once '../../includes/footer.php'; ?>