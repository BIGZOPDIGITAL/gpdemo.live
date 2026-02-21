<?php
// GP.Parts Admin - finance/index.php
session_start();
require_once '../../../config/database.php';
require_once '../../includes/header.php';

if (!isset($_SESSION['admin_id'])) { header("Location: ../../login.php"); exit(); }

// KPI Summary
try {
    $kpi = $pdo->query("
        SELECT
            COUNT(DISTINCT CONCAT(oi.order_id, '-', oi.seller_id)) as total_records,
            SUM(CASE WHEN oi.payout_status = 'pending' THEN 1 ELSE 0 END) as pending_count,
            SUM(CASE WHEN oi.payout_status = 'paid' THEN 1 ELSE 0 END) as paid_count,
            SUM(CASE WHEN oi.payout_status = 'pending' THEN oi.seller_earning ELSE 0 END) as pending_amount,
            SUM(CASE WHEN oi.payout_status = 'paid' THEN oi.seller_earning ELSE 0 END) as paid_amount,
            SUM(oi.seller_earning) as total_amount
        FROM order_items oi
        JOIN orders o ON oi.order_id = o.id
        WHERE o.status = 'completed'
    ")->fetch(PDO::FETCH_ASSOC);
} catch(Exception $e) {
    error_log('[Finance/index] KPI Error: ' . $e->getMessage());
    $kpi = ['total_records'=>0,'pending_count'=>0,'paid_count'=>0,'pending_amount'=>0,'paid_amount'=>0,'total_amount'=>0];
}

// Check pending payouts older than 7 days
$pendingLong = 0;
$pendingLongAmount = 0;
try {
    $alertQuery = $pdo->query("
        SELECT COUNT(DISTINCT CONCAT(oi.order_id, '-', oi.seller_id)) as cnt,
               SUM(oi.seller_earning) as amount
        FROM order_items oi
        JOIN orders o ON oi.order_id = o.id
        WHERE o.status = 'completed' 
          AND oi.payout_status = 'pending'
          AND o.created_at < DATE_SUB(NOW(), INTERVAL 7 DAY)
    ")->fetch(PDO::FETCH_ASSOC);
    $pendingLong = intval($alertQuery['cnt'] ?? 0);
    $pendingLongAmount = floatval($alertQuery['amount'] ?? 0);
} catch(Exception $e) {
    error_log('[Finance/index] Alert query error: ' . $e->getMessage());
}

// Default date range: last 7 days
$defaultStartDate = date('Y-m-d', strtotime('-7 days'));
$defaultEndDate = date('Y-m-d');
?>

<div class="p-6 bg-[#f8fafc] min-h-screen font-sans">
    
    <div class="flex flex-col md:flex-row justify-between items-start md:items-center gap-4 mb-6">
        <div>
            <h1 class="text-2xl font-black text-gray-800 tracking-tight">รายการเบิกจ่าย (Payouts)</h1>
            <p class="text-sm text-gray-500 font-medium mt-1">จัดการการโอนเงินให้ร้านค้า แยกตามออเดอร์</p>
        </div>
        <div class="flex gap-2">
            <button onclick="exportCSV()" class="bg-gray-100 text-gray-600 px-5 py-2.5 rounded-full font-bold text-sm flex items-center gap-2 hover:bg-gray-200 transition-all">
                <span class="material-symbols-outlined text-lg">download</span> Export CSV
            </button>
            <button onclick="loadPayouts(1)" class="bg-[#e60000] hover:bg-[#cc0000] text-white px-5 py-2.5 rounded-full font-bold transition-all flex items-center gap-2 text-sm">
                <span class="material-symbols-outlined">refresh</span> รีเฟรช
            </button>
        </div>
    </div>

    <!-- KPI Cards -->
    <div class="grid grid-cols-2 md:grid-cols-4 gap-4 mb-6">
        <div class="bg-white rounded-[20px] p-5 cursor-pointer hover:bg-gray-50 transition-all" onclick="setStatusFilter('pending')">
            <p class="text-2xl font-black text-gray-900">฿<?php echo number_format($kpi['pending_amount']); ?></p>
            <p class="text-xs text-gray-400 font-bold mt-1">รอโอน (<?php echo number_format($kpi['pending_count']); ?>)</p>
        </div>
        <div class="bg-white rounded-[20px] p-5 cursor-pointer hover:bg-gray-50 transition-all" onclick="setStatusFilter('paid')">
            <p class="text-2xl font-black text-gray-900">฿<?php echo number_format($kpi['paid_amount']); ?></p>
            <p class="text-xs text-gray-400 font-bold mt-1">โอนแล้ว (<?php echo number_format($kpi['paid_count']); ?>)</p>
        </div>
        <div class="bg-white rounded-[20px] p-5 cursor-pointer hover:bg-gray-50 transition-all" onclick="setStatusFilter('all')">
            <p class="text-2xl font-black text-[#e60000]">฿<?php echo number_format($kpi['total_amount']); ?></p>
            <p class="text-xs text-gray-400 font-bold mt-1">ยอดรวมทั้งหมด</p>
        </div>
        <div class="bg-white rounded-[20px] p-5">
            <p class="text-2xl font-black text-gray-900"><?php echo number_format($kpi['total_records']); ?></p>
            <p class="text-xs text-gray-400 font-bold mt-1">รายการทั้งหมด</p>
        </div>
    </div>

    <!-- Alert Banner: Pending > 7 days -->
    <?php if ($pendingLong > 0): ?>
    <div id="alertBanner" class="bg-gray-900 text-white rounded-full px-5 py-3 mb-6 flex items-center justify-between">
        <div class="flex items-center gap-3">
            <span class="material-symbols-outlined text-amber-400">warning</span>
            <span class="text-sm font-medium">
                มี <strong><?php echo $pendingLong; ?></strong> รายการรอโอนเกิน 7 วัน 
                (฿<?php echo number_format($pendingLongAmount); ?>)
            </span>
        </div>
        <div class="flex items-center gap-2">
            <button onclick="filterLongPending()" class="bg-amber-500 hover:bg-amber-600 text-white px-4 py-1.5 rounded-full text-xs font-bold transition-all">
                ดูรายการ
            </button>
            <button onclick="dismissAlert('2h')" class="text-gray-400 hover:text-white px-2 py-1 text-xs font-medium transition-all">
                ปิด 2 ชม.
            </button>
            <button onclick="dismissAlert('today')" class="text-gray-400 hover:text-white px-2 py-1 text-xs font-medium transition-all">
                ปิดวันนี้
            </button>
        </div>
    </div>
    <?php endif; ?>

    <!-- Stats Toggle -->
    <div class="mb-4">
        <button onclick="toggleStats()" class="flex items-center gap-2 text-sm text-gray-500 hover:text-gray-700 transition-colors">
            <span class="material-symbols-outlined text-sm" id="statsIcon">expand_more</span>
            <span>สถิติการโอน</span>
        </button>
    </div>
    
    <!-- Stats Panel -->
    <div id="statsPanel" class="hidden mb-6 bg-white rounded-[20px] p-6">
        <h4 class="text-sm font-bold text-gray-700 mb-4 flex items-center gap-2">
            <span class="material-symbols-outlined text-gray-400 text-lg">trending_up</span>
            ยอดโอน 7 วันล่าสุด
        </h4>
        <canvas id="payoutChart" height="100"></canvas>
    </div>

    <!-- Bulk Actions Bar -->
    <div id="bulkBar" class="hidden bg-[#313131] text-white rounded-full px-5 py-3 mb-4 flex items-center gap-3">
        <span class="material-symbols-outlined text-gray-400">check_box</span>
        <span id="bulkCount" class="text-sm font-bold">0 รายการ</span>
        <div class="flex gap-2 ml-auto">
            <button onclick="bulkPayout()" class="bg-[#171717] hover:bg-black text-white px-4 py-2 rounded-full text-xs font-bold transition-all flex items-center gap-1">
                <span class="material-symbols-outlined text-sm">payments</span> โอนทั้งหมด
            </button>
            <button onclick="clearSelection()" class="text-gray-400 hover:text-white px-3 py-2 text-xs font-bold transition-all">
                ยกเลิก
            </button>
        </div>
    </div>

    <!-- Filters -->
    <div class="bg-white p-6 rounded-[24px] mb-6">
        <div class="grid grid-cols-1 md:grid-cols-5 gap-4 items-end">
            <div class="md:col-span-2">
                <label class="text-xs font-bold text-gray-400 uppercase tracking-wider mb-2 block ml-4">ค้นหา</label>
                <div class="relative">
                    <span class="material-symbols-outlined absolute left-4 top-3 text-gray-400 text-lg">search</span>
                    <input type="text" id="searchInput" onkeyup="handleSearch()"
                           placeholder="เลข Order, ร้านค้า..." 
                           class="w-full bg-gray-100 border-none rounded-full pl-12 pr-6 py-3 text-sm font-medium text-gray-700 placeholder-gray-400 focus:ring-2 focus:ring-[#e60000] focus:bg-white transition-all outline-none">
                </div>
            </div>
            <div>
                <label class="text-xs font-bold text-gray-400 uppercase tracking-wider mb-2 block ml-4">สถานะ</label>
                <select id="statusFilter" onchange="loadPayouts(1)" class="w-full bg-gray-100 border-none rounded-full px-4 py-3 text-sm font-medium focus:ring-2 focus:ring-[#e60000] outline-none appearance-none cursor-pointer">
                    <option value="all" selected>ทั้งหมด</option>
                    <option value="pending">รอโอน</option>
                    <option value="paid">โอนแล้ว</option>
                </select>
            </div>
            <div>
                <label class="text-xs font-bold text-gray-400 uppercase tracking-wider mb-2 block ml-4">จากวันที่</label>
                <input type="date" id="startDate" onchange="loadPayouts(1)" class="w-full bg-gray-100 border-none rounded-full px-4 py-3 text-sm font-medium focus:ring-2 focus:ring-[#e60000] outline-none">
            </div>
            <div>
                <label class="text-xs font-bold text-gray-400 uppercase tracking-wider mb-2 block ml-4">ถึงวันที่</label>
                <input type="date" id="endDate" onchange="loadPayouts(1)" class="w-full bg-gray-100 border-none rounded-full px-4 py-3 text-sm font-medium focus:ring-2 focus:ring-[#e60000] outline-none">
            </div>
        </div>
    </div>

    <!-- Table -->
    <div class="bg-white rounded-[24px] overflow-hidden flex flex-col min-h-[400px]">
        <div class="overflow-x-auto">
            <table class="w-full text-left border-collapse">
                <thead class="bg-gray-50/50 border-b border-gray-100">
                    <tr>
                        <th class="p-3 pl-5 w-10">
                            <input type="checkbox" id="selectAll" onchange="toggleSelectAll(this)" class="w-4 h-4 rounded accent-[#e60000] cursor-pointer">
                        </th>
                        <th class="p-3 text-xs font-bold text-gray-400 uppercase">Order</th>
                        <th class="p-3 text-xs font-bold text-gray-400 uppercase">ร้านค้า</th>
                        <th class="p-3 text-xs font-bold text-gray-400 uppercase">บัญชี</th>
                        <th class="p-3 text-xs font-bold text-gray-400 uppercase text-right">ยอดโอน</th>
                        <th class="p-3 text-xs font-bold text-gray-400 uppercase text-center">สถานะ</th>
                        <th class="p-3 text-xs font-bold text-gray-400 uppercase text-center">วันที่โอน</th>
                        <th class="p-3 text-xs font-bold text-gray-400 uppercase text-right pr-5">จัดการ</th>
                    </tr>
                </thead>
                <tbody id="payoutTableBody" class="divide-y divide-gray-50">
                    <tr><td colspan="7" class="p-10 text-center text-gray-400">กำลังโหลดข้อมูล...</td></tr>
                </tbody>
            </table>
        </div>
        <div id="paginationControls" class="p-4 border-t border-gray-100 flex justify-end items-center gap-2 mt-auto"></div>
    </div>
</div>

<script src="https://cdn.jsdelivr.net/npm/sweetalert2@11"></script>
<script src="https://cdn.jsdelivr.net/npm/chart.js"></script>
<script>
let currentPage = 1;
let searchTimer = null;
let selectedIds = [];
let payoutChart = null;
let statsLoaded = false;

document.addEventListener('DOMContentLoaded', () => {
    checkAlertDismiss();
    loadPayouts(1);
});

function checkAlertDismiss() {
    const banner = document.getElementById('alertBanner');
    if (!banner) return;
    
    const dismissData = localStorage.getItem('finance_alert_dismiss');
    if (dismissData) {
        const { until } = JSON.parse(dismissData);
        if (new Date().getTime() < until) {
            banner.style.display = 'none';
        } else {
            localStorage.removeItem('finance_alert_dismiss');
        }
    }
}

function dismissAlert(duration) {
    const banner = document.getElementById('alertBanner');
    if (!banner) return;
    
    let until;
    if (duration === '2h') {
        until = new Date().getTime() + (2 * 60 * 60 * 1000);
    } else {
        const tomorrow = new Date();
        tomorrow.setDate(tomorrow.getDate() + 1);
        tomorrow.setHours(0, 0, 0, 0);
        until = tomorrow.getTime();
    }
    
    localStorage.setItem('finance_alert_dismiss', JSON.stringify({ until }));
    banner.style.display = 'none';
    showToast('ซ่อนการแจ้งเตือนแล้ว', 'success');
}

function filterLongPending() {
    document.getElementById('statusFilter').value = 'pending';
    document.getElementById('startDate').value = '';
    document.getElementById('endDate').value = '';
    loadPayouts(1);
}

function handleSearch() {
    clearTimeout(searchTimer);
    searchTimer = setTimeout(() => loadPayouts(1), 500);
}

function setStatusFilter(status) {
    document.getElementById('statusFilter').value = status;
    loadPayouts(1);
}

function loadPayouts(page) {
    const search = document.getElementById('searchInput').value;
    const status = document.getElementById('statusFilter').value;
    const start = document.getElementById('startDate').value;
    const end = document.getElementById('endDate').value;

    const tbody = document.getElementById('payoutTableBody');
    tbody.style.opacity = '0.5';

    const params = new URLSearchParams({
        action: 'fetch_payouts',
        page, search, status,
        start_date: start,
        end_date: end
    });

    fetch(`api.php?${params.toString()}`)
        .then(r => r.json())
        .then(data => {
            if (data.success) {
                renderTable(data.data);
                renderPagination(data.pagination);
                currentPage = page;
            } else {
                showToast(data.message, 'error');
            }
        })
        .finally(() => tbody.style.opacity = '1');
}

function renderTable(payouts) {
    const tbody = document.getElementById('payoutTableBody');
    
    if (!payouts.length) {
        tbody.innerHTML = `<tr><td colspan="8" class="p-12 text-center text-gray-400">
            <span class="material-symbols-outlined text-4xl mb-2 text-gray-200 block">search_off</span>
            <p class="font-medium">ไม่พบรายการ</p>
        </td></tr>`;
        return;
    }

    let html = '';
    payouts.forEach(p => {
        const checked = selectedIds.includes(p.key) ? 'checked' : '';
        const statusBadge = p.payout_status === 'pending' 
            ? `<span class="bg-amber-100 text-amber-700 px-3 py-1.5 rounded-full text-[11px] font-bold">รอโอน</span>`
            : `<span class="bg-emerald-100 text-emerald-700 px-3 py-1.5 rounded-full text-[11px] font-bold">โอนแล้ว</span>`;

        html += `
        <tr class="hover:bg-gray-50/80 transition-colors">
            <td class="p-3 pl-5">
                <input type="checkbox" class="row-cb w-4 h-4 rounded accent-[#e60000] cursor-pointer" 
                       value="${p.key}" onchange="onRowCheck(this)" ${checked} ${p.payout_status === 'paid' ? 'disabled' : ''}>
            </td>
            <td class="p-3">
                <a href="../orders/detail.php?id=${p.order_id}" class="font-bold text-[#e60000] hover:underline">#${p.order_number}</a>
                <p class="text-[10px] text-gray-400 mt-0.5">${p.order_date_fmt}</p>
            </td>
            <td class="p-3">
                <div class="flex items-center gap-2">
                    <img src="${p.profile_image || '../../../assets/images/no-image.png'}" class="w-8 h-8 rounded-full object-cover bg-gray-100" onerror="this.src='../../../assets/images/no-image.png'">
                    <div class="min-w-0">
                        <p class="font-bold text-gray-800 text-xs truncate max-w-[120px]">${p.shop_name || '-'}</p>
                        <p class="text-[10px] text-gray-400 truncate">${p.seller_name || '-'}</p>
                    </div>
                </div>
            </td>
            <td class="p-3">
                <p class="text-xs font-medium text-gray-600">${p.bank_name || '-'}</p>
                <p class="text-[10px] font-mono text-gray-400">${p.bank_account_number || '-'}</p>
            </td>
            <td class="p-3 text-right">
                <span class="font-bold text-gray-900">฿${p.total_payout_fmt}</span>
                <p class="text-[10px] text-gray-400">${p.items_count} รายการ</p>
            </td>
            <td class="p-3 text-center">
                ${statusBadge}
            </td>
            <td class="p-3 text-center">
                <span class="text-xs text-gray-500">${p.payout_date_fmt || '-'}</span>
            </td>
            <td class="p-3 text-right pr-5">
                <a href="detail.php?order_id=${p.order_id}&seller_id=${p.seller_id}" 
                   class="w-8 h-8 rounded-full bg-gray-100 inline-flex items-center justify-center text-gray-400 hover:bg-[#e60000] hover:text-white transition-all">
                    <span class="material-symbols-outlined text-lg">${p.payout_status === 'pending' ? 'payments' : 'visibility'}</span>
                </a>
            </td>
        </tr>`;
    });
    tbody.innerHTML = html;
    updateBulkBar();
}

function renderPagination(pg) {
    const container = document.getElementById('paginationControls');
    if (pg.total_pages <= 1) { container.innerHTML = ''; return; }
    
    let html = '';
    html += `<button onclick="loadPayouts(${pg.current_page - 1})" class="px-4 py-2 rounded-full text-sm font-bold transition-all ${pg.current_page > 1 ? 'bg-gray-100 text-gray-500 hover:bg-gray-200' : 'bg-gray-50 text-gray-300 cursor-not-allowed'}" ${pg.current_page <= 1 ? 'disabled' : ''}>Prev</button>`;
    html += `<span class="text-xs font-bold text-gray-500 px-3">หน้า ${pg.current_page}/${pg.total_pages}</span>`;
    html += `<button onclick="loadPayouts(${pg.current_page + 1})" class="px-4 py-2 rounded-full text-sm font-bold transition-all ${pg.current_page < pg.total_pages ? 'bg-gray-100 text-gray-500 hover:bg-gray-200' : 'bg-gray-50 text-gray-300 cursor-not-allowed'}" ${pg.current_page >= pg.total_pages ? 'disabled' : ''}>Next</button>`;
    container.innerHTML = html;
}

// Selection
function toggleSelectAll(cb) {
    const checkboxes = document.querySelectorAll('.row-cb:not(:disabled)');
    checkboxes.forEach(c => {
        c.checked = cb.checked;
        const key = c.value;
        if (cb.checked && !selectedIds.includes(key)) selectedIds.push(key);
        if (!cb.checked) selectedIds = selectedIds.filter(id => id !== key);
    });
    updateBulkBar();
}

function onRowCheck(cb) {
    const key = cb.value;
    if (cb.checked && !selectedIds.includes(key)) selectedIds.push(key);
    if (!cb.checked) selectedIds = selectedIds.filter(id => id !== key);
    updateBulkBar();
}

function updateBulkBar() {
    const bar = document.getElementById('bulkBar');
    const count = document.getElementById('bulkCount');
    if (selectedIds.length > 0) {
        bar.classList.remove('hidden');
        count.textContent = selectedIds.length + ' รายการ';
    } else {
        bar.classList.add('hidden');
    }
}

function clearSelection() {
    selectedIds = [];
    document.querySelectorAll('.row-cb').forEach(cb => cb.checked = false);
    document.getElementById('selectAll').checked = false;
    updateBulkBar();
}

// Bulk Payout
function bulkPayout() {
    if (!selectedIds.length) return;
    
    Swal.fire({
        title: 'ยืนยันโอนทั้งหมด?',
        html: `คุณกำลังจะยืนยันการโอน <b>${selectedIds.length}</b> รายการ`,
        icon: 'warning',
        showCancelButton: true,
        confirmButtonColor: '#e60000',
        confirmButtonText: 'ยืนยัน',
        cancelButtonText: 'ยกเลิก'
    }).then(result => {
        if (result.isConfirmed) {
            const fd = new FormData();
            fd.append('action', 'bulk_payout');
            fd.append('keys', JSON.stringify(selectedIds));
            
            Swal.fire({ title: 'กำลังดำเนินการ...', allowOutsideClick: false, didOpen: () => Swal.showLoading() });
            
            fetch('api.php', { method: 'POST', body: fd })
                .then(r => r.json())
                .then(data => {
                    if (data.success) {
                        Swal.fire({ icon: 'success', title: 'สำเร็จ!', text: data.message, timer: 1500, showConfirmButton: false })
                            .then(() => { clearSelection(); loadPayouts(currentPage); });
                    } else {
                        Swal.fire('Error', data.message, 'error');
                    }
                });
        }
    });
}

// Export CSV
function exportCSV() {
    const status = document.getElementById('statusFilter').value;
    const start = document.getElementById('startDate').value;
    const end = document.getElementById('endDate').value;
    const search = document.getElementById('searchInput').value;
    
    const params = new URLSearchParams({
        action: 'export_csv',
        status, start_date: start, end_date: end, search
    });
    window.location = 'api.php?' + params.toString();
}

// Stats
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
            if (data.success) renderChart(data.chart);
        });
}

function renderChart(chartData) {
    const ctx = document.getElementById('payoutChart').getContext('2d');
    if (payoutChart) payoutChart.destroy();
    payoutChart = new Chart(ctx, {
        type: 'bar',
        data: {
            labels: chartData.labels,
            datasets: [{
                label: 'ยอดโอน (บาท)',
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

// Toast
function showToast(message, type = 'success') {
    const toast = document.createElement('div');
    const bgColor = type === 'success' ? 'bg-gray-900' : 'bg-red-600';
    toast.className = `fixed bottom-6 right-6 ${bgColor} text-white px-5 py-3 rounded-full text-sm font-medium z-50`;
    toast.innerHTML = `<span class="material-symbols-outlined text-sm align-middle mr-2">${type === 'success' ? 'check_circle' : 'error'}</span>${message}`;
    document.body.appendChild(toast);
    setTimeout(() => { toast.remove(); }, 3000);
}
</script>

<?php require_once '../../includes/footer.php'; ?>
