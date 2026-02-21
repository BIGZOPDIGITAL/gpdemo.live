<?php
// admin/modules/shipments/index.php - รวม Tracking ทั้งหมด
$page_title = "การจัดส่ง (Shipments)";
require_once '../../includes/header.php';

if (!isset($_SESSION['admin_id'])) {
    header("Location: ../../login.php");
    exit();
}
?>

<div class="p-6 md:p-8 bg-[#f8fafc] min-h-screen font-sans">
    
    <!-- Header -->
    <div class="flex flex-col md:flex-row justify-between items-start md:items-center gap-4 mb-6">
        <div>
            <h1 class="text-2xl font-black text-gray-800 tracking-tight flex items-center gap-2">
                <span class="material-symbols-outlined text-gray-400">local_shipping</span>
                การจัดส่ง (Shipments)
            </h1>
            <p class="text-sm text-gray-500 font-medium mt-1">รวม Tracking Number ทั้งหมดที่กรอกไว้</p>
        </div>
        <div class="flex gap-2">
            <button onclick="exportCSV()" class="bg-gray-100 hover:bg-gray-200 text-gray-700 px-4 py-2 rounded-full font-bold text-sm flex items-center gap-2 transition-all">
                <span class="material-symbols-outlined text-lg">download</span> Export CSV
            </button>
        </div>
    </div>

    <!-- Stats Cards -->
    <div class="grid grid-cols-2 md:grid-cols-4 gap-4 mb-6">
        <div class="bg-white rounded-2xl p-5 cursor-pointer hover:ring-2 hover:ring-[#e60000] transition-all stat-card" data-filter="all" onclick="filterByStatus('all')">
            <p class="text-xs font-bold text-gray-400 uppercase">ทั้งหมด</p>
            <p id="statAll" class="text-2xl font-black text-gray-800 mt-1">-</p>
        </div>
        <div class="bg-white rounded-2xl p-5 cursor-pointer hover:ring-2 hover:ring-[#e60000] transition-all stat-card" data-filter="shipping" onclick="filterByStatus('shipping')">
            <p class="text-xs font-bold text-gray-400 uppercase">กำลังส่ง</p>
            <p id="statShipping" class="text-2xl font-black text-blue-600 mt-1">-</p>
        </div>
        <div class="bg-white rounded-2xl p-5 cursor-pointer hover:ring-2 hover:ring-[#e60000] transition-all stat-card" data-filter="completed" onclick="filterByStatus('completed')">
            <p class="text-xs font-bold text-gray-400 uppercase">ส่งแล้ว</p>
            <p id="statCompleted" class="text-2xl font-black text-green-600 mt-1">-</p>
        </div>
        <div class="bg-white rounded-2xl p-5 cursor-pointer hover:ring-2 hover:ring-[#e60000] transition-all stat-card" data-filter="no_tracking" onclick="filterByStatus('no_tracking')">
            <p class="text-xs font-bold text-gray-400 uppercase">ยังไม่กรอก Tracking</p>
            <p id="statNoTracking" class="text-2xl font-black text-orange-500 mt-1">-</p>
        </div>
    </div>

    <!-- Filters -->
    <div class="bg-white rounded-2xl p-5 mb-6">
        <div class="grid grid-cols-1 md:grid-cols-4 gap-4">
            <div class="md:col-span-2">
                <label class="text-xs font-bold text-gray-400 uppercase mb-2 block ml-4">ค้นหา</label>
                <div class="relative">
                    <span class="material-symbols-outlined absolute left-4 top-1/2 -translate-y-1/2 text-gray-400">search</span>
                    <input type="text" id="searchInput" placeholder="ค้นหา Order, Tracking, ชื่อลูกค้า..."
                           class="w-full bg-gray-100 rounded-full pl-12 pr-4 py-3 text-sm outline-none focus:ring-2 focus:ring-[#e60000]"
                           oninput="debounceSearch()">
                </div>
            </div>
            <div>
                <label class="text-xs font-bold text-gray-400 uppercase mb-2 block ml-4">ขนส่ง</label>
                <select id="filterProvider" onchange="loadShipments()" class="w-full bg-gray-100 rounded-full px-4 py-3 text-sm outline-none">
                    <option value="">ทั้งหมด</option>
                    <option value="Kerry Express">Kerry Express</option>
                    <option value="Flash Express">Flash Express</option>
                    <option value="J&T Express">J&T Express</option>
                    <option value="Thailand Post (EMS)">Thailand Post (EMS)</option>
                    <option value="Thailand Post (ลงทะเบียน)">Thailand Post (ลงทะเบียน)</option>
                    <option value="NinjaVan">NinjaVan</option>
                    <option value="DHL">DHL</option>
                    <option value="SCG Express">SCG Express</option>
                </select>
            </div>
            <div>
                <label class="text-xs font-bold text-gray-400 uppercase mb-2 block ml-4">เรียงตาม</label>
                <select id="filterSort" onchange="loadShipments()" class="w-full bg-gray-100 rounded-full px-4 py-3 text-sm outline-none">
                    <option value="latest">ล่าสุด</option>
                    <option value="oldest">เก่าสุด</option>
                </select>
            </div>
        </div>
    </div>

    <!-- Table -->
    <div class="bg-white rounded-2xl overflow-hidden">
        <div class="overflow-x-auto">
            <table class="w-full text-left border-collapse">
                <thead class="bg-gray-50/50 border-b border-gray-100">
                    <tr>
                        <th class="p-4 text-xs font-bold text-gray-400 uppercase">Order</th>
                        <th class="p-4 text-xs font-bold text-gray-400 uppercase">ลูกค้า</th>
                        <th class="p-4 text-xs font-bold text-gray-400 uppercase">ขนส่ง</th>
                        <th class="p-4 text-xs font-bold text-gray-400 uppercase">Tracking Number</th>
                        <th class="p-4 text-xs font-bold text-gray-400 uppercase">สถานะ</th>
                        <th class="p-4 text-xs font-bold text-gray-400 uppercase">วันที่สั่ง</th>
                        <th class="p-4 text-xs font-bold text-gray-400 uppercase text-right">จัดการ</th>
                    </tr>
                </thead>
                <tbody id="shipmentsBody">
                    <tr>
                        <td colspan="7" class="p-12 text-center text-gray-400">
                            <span class="material-symbols-outlined text-4xl animate-spin">progress_activity</span>
                            <p class="mt-2">กำลังโหลด...</p>
                        </td>
                    </tr>
                </tbody>
            </table>
        </div>
        
        <!-- Pagination -->
        <div class="p-4 border-t border-gray-100 flex items-center justify-between">
            <p id="paginationInfo" class="text-sm text-gray-500"></p>
            <div id="paginationButtons" class="flex gap-1"></div>
        </div>
    </div>
</div>

<!-- Toast -->
<div id="toast" class="fixed bottom-6 right-6 bg-gray-800 text-white px-5 py-3 rounded-full font-medium transform translate-y-20 opacity-0 transition-all z-50"></div>

<script>
let currentPage = 1;
let currentStatus = 'all';
let searchTimeout;

// Security: Escape HTML to prevent XSS
function escapeHtml(str) {
    if (str === null || str === undefined) return '';
    const div = document.createElement('div');
    div.textContent = str;
    return div.innerHTML;
}

document.addEventListener('DOMContentLoaded', () => {
    loadShipments();
    loadStats();
});

function debounceSearch() {
    clearTimeout(searchTimeout);
    searchTimeout = setTimeout(() => loadShipments(), 400);
}

function filterByStatus(status) {
    currentStatus = status;
    currentPage = 1;
    
    // Update active card
    document.querySelectorAll('.stat-card').forEach(c => c.classList.remove('ring-2', 'ring-[#e60000]'));
    document.querySelector(`.stat-card[data-filter="${status}"]`)?.classList.add('ring-2', 'ring-[#e60000]');
    
    loadShipments();
}

function loadStats() {
    fetch('api.php?action=stats')
        .then(r => r.json())
        .then(data => {
            if (data.success) {
                document.getElementById('statAll').textContent = data.stats.all || 0;
                document.getElementById('statShipping').textContent = data.stats.shipping || 0;
                document.getElementById('statCompleted').textContent = data.stats.completed || 0;
                document.getElementById('statNoTracking').textContent = data.stats.no_tracking || 0;
            }
        });
}

function loadShipments(page = 1) {
    currentPage = page;
    const search = document.getElementById('searchInput').value;
    const provider = document.getElementById('filterProvider').value;
    const sort = document.getElementById('filterSort').value;
    
    const params = new URLSearchParams({
        action: 'fetch',
        page,
        search,
        provider,
        sort,
        status: currentStatus
    });
    
    const tbody = document.getElementById('shipmentsBody');
    tbody.style.opacity = '0.5';
    
    fetch(`api.php?${params}`)
        .then(r => r.json())
        .then(data => {
            if (data.success) {
                renderTable(data.data);
                renderPagination(data.pagination);
            } else {
                tbody.innerHTML = `<tr><td colspan="7" class="p-12 text-center text-red-500">${data.message}</td></tr>`;
            }
        })
        .catch(err => {
            tbody.innerHTML = `<tr><td colspan="7" class="p-12 text-center text-red-500">เกิดข้อผิดพลาด</td></tr>`;
        })
        .finally(() => tbody.style.opacity = '1');
}

function renderTable(shipments) {
    const tbody = document.getElementById('shipmentsBody');
    
    if (!shipments.length) {
        tbody.innerHTML = `<tr><td colspan="7" class="p-12 text-center text-gray-400">
            <span class="material-symbols-outlined text-4xl text-gray-200 block mb-2">local_shipping</span>
            <p class="font-medium">ไม่พบรายการจัดส่ง</p>
        </td></tr>`;
        return;
    }
    
    let html = '';
    shipments.forEach(s => {
        const statusBadge = getStatusBadge(s.status);
        const trackingDisplay = s.tracking_number 
            ? `<span class="font-mono text-sm font-bold text-gray-800">${escapeHtml(s.tracking_number)}</span>`
            : `<span class="text-gray-300 text-sm">ยังไม่กรอก</span>`;
        const providerDisplay = escapeHtml(s.shipping_provider || '-');
        
        html += `
        <tr class="hover:bg-gray-50/80 transition-colors border-b border-gray-50">
            <td class="p-4">
                <a href="../orders/detail.php?id=${s.id}" class="text-sm font-bold text-gray-800 hover:text-[#e60000]">#${s.order_number}</a>
            </td>
            <td class="p-4">
                <p class="text-sm font-medium text-gray-800 truncate max-w-[120px]">${escapeHtml(s.customer_name || '-')}</p>
                <p class="text-xs text-gray-400">${escapeHtml(s.customer_phone || '-')}</p>
            </td>
            <td class="p-4">
                <span class="text-sm text-gray-600">${providerDisplay}</span>
            </td>
            <td class="p-4">
                ${trackingDisplay}
                ${s.tracking_number ? `<button onclick="copyTracking('${s.tracking_number}')" class="ml-2 text-gray-400 hover:text-gray-600"><span class="material-symbols-outlined text-sm">content_copy</span></button>` : ''}
            </td>
            <td class="p-4">${statusBadge}</td>
            <td class="p-4 text-sm text-gray-500">${s.created_at_fmt}</td>
            <td class="p-4 text-right">
                <a href="../orders/detail.php?id=${s.id}" class="w-8 h-8 rounded-full bg-gray-100 inline-flex items-center justify-center text-gray-400 hover:bg-[#e60000] hover:text-white transition-all">
                    <span class="material-symbols-outlined text-lg">visibility</span>
                </a>
            </td>
        </tr>`;
    });
    
    tbody.innerHTML = html;
}

function getStatusBadge(status) {
    const badges = {
        'pending_payment': '<span class="bg-gray-100 text-gray-600 text-xs font-bold px-3 py-1 rounded-full">รอชำระ</span>',
        'pending_slip_check': '<span class="bg-amber-100 text-amber-700 text-xs font-bold px-3 py-1 rounded-full">รอตรวจสลิป</span>',
        'paid': '<span class="bg-blue-100 text-blue-700 text-xs font-bold px-3 py-1 rounded-full">ชำระแล้ว</span>',
        'shipping': '<span class="bg-indigo-100 text-indigo-700 text-xs font-bold px-3 py-1 rounded-full">กำลังส่ง</span>',
        'completed': '<span class="bg-emerald-100 text-emerald-700 text-xs font-bold px-3 py-1 rounded-full">สำเร็จ</span>',
        'cancelled': '<span class="bg-red-100 text-red-600 text-xs font-bold px-3 py-1 rounded-full">ยกเลิก</span>'
    };
    return badges[status] || `<span class="bg-gray-100 text-gray-600 text-xs font-bold px-3 py-1 rounded-full">${status}</span>`;
}

function renderPagination(p) {
    document.getElementById('paginationInfo').textContent = `แสดง ${p.total_items} รายการ`;
    
    const container = document.getElementById('paginationButtons');
    if (p.total_pages <= 1) {
        container.innerHTML = '';
        return;
    }
    
    let html = '';
    for (let i = 1; i <= p.total_pages; i++) {
        const active = i === p.current_page ? 'bg-[#e60000] text-white' : 'bg-gray-100 text-gray-600 hover:bg-gray-200';
        html += `<button onclick="loadShipments(${i})" class="${active} w-8 h-8 rounded-full font-bold text-sm transition-all">${i}</button>`;
    }
    container.innerHTML = html;
}

function copyTracking(tracking) {
    navigator.clipboard.writeText(tracking).then(() => {
        showToast('คัดลอก Tracking แล้ว');
    });
}

function exportCSV() {
    const search = document.getElementById('searchInput').value;
    const provider = document.getElementById('filterProvider').value;
    
    const params = new URLSearchParams({
        action: 'export',
        search,
        provider,
        status: currentStatus
    });
    
    window.location.href = `api.php?${params}`;
}

function showToast(msg) {
    const toast = document.getElementById('toast');
    toast.textContent = msg;
    toast.classList.remove('translate-y-20', 'opacity-0');
    setTimeout(() => toast.classList.add('translate-y-20', 'opacity-0'), 2500);
}
</script>

<?php require_once '../../includes/footer.php'; ?>
