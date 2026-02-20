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
            SUM(CASE WHEN DATE(created_at) = CURDATE()  THEN total_amount ELSE 0 END) as today_revenue
        FROM orders
    ")->fetch(PDO::FETCH_ASSOC);
} catch(Exception $e) {
    $kpi = ['total'=>0,'pending_slip'=>0,'paid'=>0,'shipping'=>0,'today'=>0,'today_revenue'=>0];
}
?>

<div class="p-6 bg-[#f8fafc] min-h-screen font-sans">

    <div class="flex justify-between items-center mb-6">
        <div>
            <h1 class="text-2xl font-black text-gray-800 tracking-tight">จัดการคำสั่งซื้อ (Orders)</h1>
            <p class="text-sm text-gray-500 font-medium mt-1">รายการสั่งซื้อและสถานะการจัดส่ง</p>
        </div>
        <div class="flex gap-2">
            <button onclick="exportCSV()"
                    class="bg-white border border-gray-200 text-gray-600 px-5 py-2.5 rounded-full font-bold text-sm flex items-center gap-2 hover:bg-gray-50 transition-all shadow-sm">
                <span class="material-symbols-outlined text-lg">download</span> Export CSV
            </button>
            <button onclick="loadOrders(1)"
                    class="bg-[#e60000] hover:bg-[#cc0000] text-white px-5 py-2.5 rounded-full font-bold shadow-xs shadow-red-500/30 transition-all flex items-center gap-2 text-sm transform hover:-translate-y-0.5">
                <span class="material-symbols-outlined">refresh</span> รีเฟรช
            </button>
        </div>
    </div>

    <!-- KPI Cards -->
    <div class="grid grid-cols-2 md:grid-cols-3 lg:grid-cols-6 gap-4 mb-6">
        <?php
        $cards = [
            ['label'=>'ทั้งหมด',     'val'=>number_format($kpi['total']),         'icon'=>'receipt_long',   'cls'=>'text-gray-500',   'filter'=>''],
            ['label'=>'รอตรวจสลิป',  'val'=>number_format($kpi['pending_slip']),  'icon'=>'pending_actions','cls'=>'text-amber-600',  'filter'=>'pending_slip_check'],
            ['label'=>'ชำระแล้ว',    'val'=>number_format($kpi['paid']),          'icon'=>'payments',        'cls'=>'text-blue-600',   'filter'=>'paid'],
            ['label'=>'กำลังส่ง',    'val'=>number_format($kpi['shipping']),      'icon'=>'local_shipping',  'cls'=>'text-purple-600', 'filter'=>'shipping'],
            ['label'=>'สั่งวันนี้',  'val'=>number_format($kpi['today']),         'icon'=>'today',           'cls'=>'text-emerald-600','filter'=>'today'],
            ['label'=>'ยอดวันนี้',   'val'=>'฿'.number_format($kpi['today_revenue']), 'icon'=>'payments',    'cls'=>'text-[#e60000]',  'filter'=>'today'],
        ];
        foreach($cards as $c): ?>
        <div class="bg-white rounded-[20px] shadow-[0_2px_12px_rgba(0,0,0,0.04)] p-5 flex flex-col gap-2 cursor-pointer hover:shadow-md transition-all group border border-transparent hover:border-gray-100"
             onclick="quickFilter('<?php echo $c['filter']; ?>')">
            <p class="text-2xl font-black text-gray-900"><?php echo $c['val']; ?></p>
            <p class="text-xs text-gray-400 font-bold"><?php echo $c['label']; ?></p>
        </div>
        <?php endforeach; ?>
    </div>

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
                class="status-tab shrink-0 px-5 py-2 rounded-full text-sm font-bold transition-all border border-transparent bg-white text-gray-500 hover:bg-gray-100 shadow-sm">
            <?php echo $lbl; ?>
        </button>
        <?php endforeach; ?>
    </div>

    <!-- Filters -->
    <div class="bg-white p-6 rounded-[24px] shadow-[0_4px_20px_rgba(0,0,0,0.03)] mb-6">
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

    <!-- Bulk Action Bar (hidden unless rows checked) -->
    <div id="bulkBar" class="hidden bg-gray-900 text-white rounded-[18px] px-6 py-3 mb-4 flex items-center gap-4 shadow-lg">
        <span class="material-symbols-outlined text-amber-400">check_box</span>
        <span id="bulkCount" class="text-sm font-bold">0 รายการที่เลือก</span>
        <div class="flex gap-2 ml-auto">
            <select id="bulkStatus" class="bg-gray-800 border-none text-white text-sm rounded-full px-4 py-2 font-medium outline-none">
                <option value="">เปลี่ยนสถานะเป็น...</option>
                <option value="paid">✅ ชำระแล้ว</option>
                <option value="shipping">🚚 กำลังจัดส่ง</option>
                <option value="completed">🎉 สำเร็จ</option>
                <option value="cancelled">❌ ยกเลิก</option>
            </select>
            <button onclick="applyBulkStatus()"
                    class="bg-[#e60000] hover:bg-red-700 text-white px-5 py-2 rounded-full text-sm font-bold transition-all">
                ดำเนินการ
            </button>
            <button onclick="clearSelection()"
                    class="bg-gray-700 hover:bg-gray-600 text-gray-300 px-4 py-2 rounded-full text-sm font-bold transition-all">
                ยกเลิก
            </button>
        </div>
    </div>

    <!-- Table -->
    <div class="bg-white rounded-[24px] shadow-[0_4px_20px_rgba(0,0,0,0.03)] overflow-hidden flex flex-col min-h-[400px]">
        <div class="overflow-x-auto">
            <table class="w-full text-left border-collapse">
                <thead class="bg-gray-50/50 border-b border-gray-100">
                    <tr>
                        <th class="p-4 pl-6 w-10">
                            <input type="checkbox" id="selectAll" onchange="toggleSelectAll(this)"
                                   class="w-4 h-4 rounded accent-[#e60000] cursor-pointer">
                        </th>
                        <th class="p-5 text-xs font-extrabold text-gray-400 uppercase tracking-wider">สินค้า / Order ID</th>
                        <th class="p-5 text-xs font-extrabold text-gray-400 uppercase tracking-wider">ลูกค้า</th>
                        <th class="p-5 text-xs font-extrabold text-gray-400 uppercase tracking-wider">ยอดรวม</th>
                        <th class="p-5 text-xs font-extrabold text-gray-400 uppercase tracking-wider">สถานะ</th>
                        <th class="p-5 text-xs font-extrabold text-gray-400 uppercase tracking-wider">อัปเดตล่าสุด</th>
                        <th class="p-5 text-xs font-extrabold text-gray-400 uppercase tracking-wider text-right pr-8">จัดการ</th>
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

<style>
.no-scrollbar::-webkit-scrollbar{display:none}
.no-scrollbar{-ms-overflow-style:none;scrollbar-width:none}
.status-tab.active { background:#e60000; color:#fff; border-color:#e60000; }
</style>

<script>
let currentPage = 1;
let searchTimer = null;
let selectedIds = [];
let currentStatusFilter = '';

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
        tbody.innerHTML = `<tr><td colspan="7" class="p-12 text-center text-gray-400"><span class="material-symbols-outlined text-4xl mb-2 text-gray-200 block">search_off</span><p class="font-medium">ไม่พบรายการสั่งซื้อ</p></td></tr>`;
        return;
    }
    let html = '';
    orders.forEach(o => {
        let sc = 'bg-gray-100 text-gray-500', sl = o.status;
        if(o.status==='pending_slip_check'){sc='bg-amber-50 text-amber-600 border border-amber-100';sl='รอตรวจสลิป';}
        else if(o.status==='paid')         {sc='bg-blue-50 text-blue-600 border border-blue-100';sl='ชำระแล้ว';}
        else if(o.status==='shipping')     {sc='bg-purple-50 text-purple-600 border border-purple-100';sl='กำลังส่ง';}
        else if(o.status==='completed')    {sc='bg-emerald-50 text-emerald-600 border border-emerald-100';sl='สำเร็จ';}
        else if(o.status==='cancelled')    {sc='bg-red-50 text-red-600 border border-red-100';sl='ยกเลิก';}
        else if(o.status==='pending_payment'){sc='bg-gray-50 text-gray-500 border border-gray-200';sl='รอชำระ';}

        const moreBadge = o.items_count > 1 ? `<span class="absolute bottom-0 right-0 bg-black/60 text-white text-[10px] font-bold px-1.5 py-0.5 rounded-tl-lg backdrop-blur-sm">+${o.items_count-1}</span>` : '';
        const imgHtml = (o.first_image && !o.first_image.includes('no-image'))
            ? `<img src="${o.first_image}" class="w-full h-full object-cover" onerror="this.parentNode.innerHTML='<div class=\\'w-full h-full bg-gray-50 flex items-center justify-center text-gray-300\\'><span class=\\'material-symbols-outlined text-2xl\\'>receipt_long</span></div>'">`
            : `<div class="w-full h-full bg-gray-50 flex items-center justify-center text-gray-300"><span class="material-symbols-outlined text-2xl">receipt_long</span></div>`;
        const slipDot = (o.slip_image && o.status==='pending_slip_check') ? '<span class="w-2 h-2 bg-red-500 rounded-full animate-pulse inline-block ml-1" title="มีสลิปรอตรวจ"></span>' : '';
        const unreadBadge = o.unread_messages > 0 ? `<span class="ml-2 bg-red-500 text-white text-[9px] font-black px-1.5 py-0.5 rounded-full">${o.unread_messages}</span>` : '';
        const checked = selectedIds.includes(o.id) ? 'checked' : '';

        const colorMap = {
            red:'text-red-500 bg-red-50', emerald:'text-emerald-600 bg-emerald-50',
            blue:'text-blue-500 bg-blue-50', amber:'text-amber-500 bg-amber-50',
            orange:'text-orange-500 bg-orange-50', purple:'text-purple-500 bg-purple-50',
            gray:'text-gray-400 bg-gray-50'
        };
        const actColor = colorMap[o.last_activity_color] || colorMap.gray;

        let lastActivityHtml = '';
        if (o.last_activity_title) {
            // strip emoji prefix (first 2 chars might be emoji)
            const title = o.last_activity_title.replace(/^[\u{1F300}-\u{1FFFF}][\s]?/u, '').replace(/^[^\w\u0E00-\u0E7F]+/, '').trim();
            lastActivityHtml = `
                <div class="flex items-start gap-2 max-w-[180px]">
                    <div class="w-6 h-6 rounded-lg ${actColor} flex items-center justify-center shrink-0 mt-0.5">
                        <span class="material-symbols-outlined text-[13px]">${o.last_activity_icon || 'info'}</span>
                    </div>
                    <div class="min-w-0">
                        <p class="text-xs font-bold text-gray-700 leading-tight line-clamp-1">${title}</p>
                        <p class="text-[10px] text-gray-400 mt-0.5 font-medium" title="${o.last_activity_time}">${o.last_activity_ago}</p>
                    </div>
                </div>`;
        } else {
            lastActivityHtml = `<span class="text-[11px] text-gray-300 font-medium">ยังไม่มีกิจกรรม</span>`;
        }

        html += `
        <tr class="hover:bg-gray-50/80 transition-colors group cursor-pointer order-row" data-id="${o.id}" onclick="rowClick(event, ${o.id})">
            <td class="p-4 pl-6" onclick="event.stopPropagation()">
                <input type="checkbox" class="row-cb w-4 h-4 rounded cursor-pointer" value="${o.id}" onchange="onRowCheck(this, ${o.id})" ${checked}>
            </td>
            <td class="p-5">
                <div class="flex items-center gap-4">
                    <div class="w-16 h-16 rounded-2xl bg-gray-100 overflow-hidden border border-gray-100 shrink-0 relative shadow-sm group-hover:shadow-md transition-all">
                        ${imgHtml}${moreBadge}
                    </div>
                    <div>
                        <div class="flex items-center gap-1">
                            <span class="font-black text-[#e60000] text-base">#${o.order_number}</span>
                            ${slipDot}${unreadBadge}
                        </div>
                        <p class="text-[10px] text-gray-400 font-bold mt-0.5 uppercase">${o.created_at_fmt}</p>
                        <p class="text-xs text-gray-500 mt-0.5 line-clamp-1 max-w-[150px]">${o.first_product_name || 'ไม่ระบุสินค้า'}</p>
                    </div>
                </div>
            </td>
            <td class="p-5">
                <p class="text-sm font-bold text-gray-800">${o.customer_name}</p>
                <p class="text-xs text-gray-400 mt-0.5 font-medium">${o.customer_phone}</p>
            </td>
            <td class="p-5"><span class="font-black text-gray-900 text-base">฿${o.total_amount_fmt}</span></td>
            <td class="p-5"><span class="px-3 py-1 rounded-full text-[10px] font-black uppercase tracking-wide ${sc}">${sl}</span></td>
            <td class="p-5">${lastActivityHtml}</td>
            <td class="p-5 text-right pr-8">
                <a href="detail.php?id=${o.id}" onclick="event.stopPropagation()"
                   class="w-10 h-10 rounded-full bg-gray-100 flex items-center justify-center text-gray-500 hover:bg-[#e60000] hover:text-white transition-all shadow-sm ml-auto group-hover:scale-110">
                    <span class="material-symbols-outlined text-[20px]">visibility</span>
                </a>
            </td>
        </tr>`;
    });
    tbody.innerHTML = html;
    // Restore checkboxes
    document.querySelectorAll('.row-cb').forEach(cb => {
        cb.checked = selectedIds.includes(parseInt(cb.value));
    });
    updateBulkBar();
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
        html += `<button onclick="loadOrders(${pg.current_page-1})" class="px-4 py-2 rounded-full text-sm font-bold transition-all ${pg.current_page>1?'bg-white text-gray-500 border border-gray-200 hover:bg-gray-50 shadow-sm':'bg-gray-50 text-gray-300 border border-gray-100 cursor-not-allowed'}" ${pg.current_page<=1?'disabled':''}>Prev</button>`;
        let s = Math.max(1,pg.current_page-2), e = Math.min(pg.total_pages,s+4);
        if(e-s<4) s = Math.max(1,e-4);
        for(let i=s;i<=e;i++){
            const ac = i===pg.current_page?'bg-[#e60000] text-white border border-[#e60000]':'bg-white text-gray-500 border border-gray-200 hover:bg-gray-50';
            html += `<button onclick="loadOrders(${i})" class="w-9 h-9 rounded-full text-sm font-bold ml-1 transition-all ${ac}">${i}</button>`;
        }
        html += `<button onclick="loadOrders(${pg.current_page+1})" class="px-4 py-2 rounded-full text-sm font-bold ml-1 transition-all ${pg.current_page<pg.total_pages?'bg-white text-gray-500 border border-gray-200 hover:bg-gray-50 shadow-sm':'bg-gray-50 text-gray-300 border border-gray-100 cursor-not-allowed'}" ${pg.current_page>=pg.total_pages?'disabled':''}>Next</button>`;
    }
    html += `<div class="flex items-center ml-4 text-xs font-medium text-gray-400 bg-gray-100 px-3 py-1 rounded-full">หน้า ${pg.current_page}/${pg.total_pages} · ${pg.total_items} รายการ</div>`;
    container.innerHTML = html;
}
</script>

<?php require_once '../../includes/footer.php'; ?>