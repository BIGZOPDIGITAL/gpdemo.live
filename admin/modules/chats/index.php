<?php
// GP.Parts Admin - chats/index.php
session_start();
require_once '../../../config/database.php';
require_once '../../includes/header.php';

if (!isset($_SESSION['admin_id'])) { header("Location: ../../login.php"); exit(); }

// KPI counts (PHP, fast)
try {
    $kpi = $pdo->query("
        SELECT
            COUNT(DISTINCT CONCAT(product_id, '-', user_id)) as total_threads,
            SUM(CASE WHEN sender_type = 'user' AND is_read = 0 THEN 1 ELSE 0 END) as unread_messages,
            COUNT(DISTINCT CASE WHEN sender_type = 'admin' THEN CONCAT(product_id, '-', user_id) END) as replied_threads,
            COUNT(DISTINCT CASE WHEN DATE(created_at) = CURDATE() THEN CONCAT(product_id, '-', user_id) END) as today_threads
        FROM product_inquiries
    ")->fetch(PDO::FETCH_ASSOC);
} catch(Exception $e) {
    $kpi = ['total_threads'=>0,'unread_messages'=>0,'replied_threads'=>0,'today_threads'=>0];
}
?>

<div class="p-6 bg-[#f8fafc] min-h-screen">

    <div class="flex justify-between items-center mb-6">
        <div>
            <h1 class="text-2xl font-black text-gray-800 tracking-tight flex items-center gap-2">
                <span class="material-symbols-outlined text-gray-400">forum</span>
                จัดการแชทสอบถามสินค้า
            </h1>
            <p class="text-sm text-gray-500 font-medium mt-1">ตอบคำถามและสนทนากับลูกค้าที่สนใจสินค้า</p>
        </div>
        <div class="flex gap-2">
            <button onclick="exportCSV()"
                    class="bg-white border border-gray-200 text-gray-600 px-5 py-2.5 rounded-full font-bold text-sm flex items-center gap-2 hover:bg-gray-50 transition-all">
                <span class="material-symbols-outlined text-lg">download</span> Export CSV
            </button>
            <button onclick="loadChats(1)"
                    class="bg-[#e60000] hover:bg-red-700 text-white px-5 py-2.5 rounded-full font-bold transition-all flex items-center gap-2 text-sm">
                <span class="material-symbols-outlined">refresh</span> รีเฟรช
            </button>
        </div>
    </div>

    <!-- KPI Cards -->
    <div class="grid grid-cols-2 md:grid-cols-4 gap-4 mb-6">
        <div onclick="filterByCard('all')" class="kpi-card bg-white rounded-2xl p-5 flex flex-col gap-2 cursor-pointer hover:bg-gray-50 transition-all" data-filter="all">
            <p class="text-2xl font-black text-gray-900"><?php echo number_format($kpi['total_threads']); ?></p>
            <p class="text-xs text-gray-400 font-bold">แชททั้งหมด</p>
        </div>
        <div onclick="filterByCard('pending')" class="kpi-card bg-white rounded-2xl p-5 flex flex-col gap-2 cursor-pointer hover:bg-gray-50 transition-all" data-filter="pending">
            <p class="text-2xl font-black text-gray-900"><?php echo number_format($kpi['unread_messages']); ?></p>
            <p class="text-xs text-gray-400 font-bold">ข้อความใหม่</p>
        </div>
        <div onclick="filterByCard('replied')" class="kpi-card bg-white rounded-2xl p-5 flex flex-col gap-2 cursor-pointer hover:bg-gray-50 transition-all" data-filter="replied">
            <p class="text-2xl font-black text-gray-900"><?php echo number_format($kpi['replied_threads']); ?></p>
            <p class="text-xs text-gray-400 font-bold">ตอบแล้ว</p>
        </div>
        <div onclick="filterByCard('today')" class="kpi-card bg-white rounded-2xl p-5 flex flex-col gap-2 cursor-pointer hover:bg-gray-50 transition-all" data-filter="today">
            <p class="text-2xl font-black text-gray-900"><?php echo number_format($kpi['today_threads']); ?></p>
            <p class="text-xs text-gray-400 font-bold">แชทวันนี้</p>
        </div>
    </div>

    <!-- Filters -->
    <div class="bg-white p-8 rounded-2xl mb-8">
        <div class="grid grid-cols-1 md:grid-cols-5 gap-6">

            <div class="md:col-span-2">
                <label class="text-xs font-bold text-gray-400 uppercase tracking-wider mb-2 block ml-4">ค้นหา</label>
                <div class="relative">
                    <span class="material-symbols-outlined absolute left-4 top-3.5 text-gray-400">search</span>
                    <input type="text" id="searchInput" onkeyup="handleSearch()"
                           placeholder="ชื่อสินค้า, ชื่อลูกค้า, ข้อความ..."
                           class="w-full bg-gray-100 border-none rounded-full pl-12 pr-6 py-3 text-sm font-medium text-gray-700 placeholder-gray-400 focus:ring-2 focus:ring-[#e60000] focus:bg-white transition-all outline-none">
                </div>
            </div>

            <div>
                <label class="text-xs font-bold text-gray-400 uppercase tracking-wider mb-2 block ml-4">สถานะ</label>
                <div class="relative">
                    <select id="filterStatus" onchange="handleSearch()"
                            class="w-full bg-gray-100 border-none rounded-full px-6 py-3 text-sm font-medium text-gray-700 focus:ring-2 focus:ring-[#e60000] focus:bg-white transition-all outline-none appearance-none cursor-pointer">
                        <option value="">ทั้งหมด</option>
                        <option value="pending">รอตอบกลับ</option>
                        <option value="replied">ตอบแล้ว</option>
                    </select>
                    <span class="material-symbols-outlined absolute right-4 top-3.5 text-gray-400 pointer-events-none">expand_more</span>
                </div>
            </div>

            <div>
                <label class="text-xs font-bold text-gray-400 uppercase tracking-wider mb-2 block ml-4">วันที่</label>
                <input type="date" id="dateFilter" onchange="handleSearch()"
                       class="w-full bg-gray-100 border-none rounded-full px-6 py-3 text-sm font-medium text-gray-700 focus:ring-2 focus:ring-[#e60000] focus:bg-white transition-all outline-none">
            </div>

            <div class="flex items-end">
                <button onclick="resetFilters()"
                        class="w-full bg-gray-100 hover:bg-gray-200 text-gray-600 py-3 rounded-full font-bold text-sm transition-all flex items-center justify-center gap-2">
                    <span class="material-symbols-outlined text-lg">filter_alt_off</span> รีเซ็ต
                </button>
            </div>

        </div>
    </div>

    <!-- Table -->
    <div class="bg-white rounded-2xl overflow-hidden flex flex-col min-h-[400px]">
        <div class="overflow-x-auto">
            <table class="w-full text-left border-collapse">
                <thead class="bg-gray-50/50 border-b border-gray-100">
                    <tr>
                        <th class="p-5 text-xs font-extrabold text-gray-400 uppercase tracking-wider pl-8">สินค้า</th>
                        <th class="p-5 text-xs font-extrabold text-gray-400 uppercase tracking-wider">ลูกค้า</th>
                        <th class="p-5 text-xs font-extrabold text-gray-400 uppercase tracking-wider">ข้อความล่าสุด</th>
                        <th class="p-5 text-xs font-extrabold text-gray-400 uppercase tracking-wider">สถานะ</th>
                        <th class="p-5 text-xs font-extrabold text-gray-400 uppercase tracking-wider text-right pr-8">จัดการ</th>
                    </tr>
                </thead>
                <tbody id="productTableBody" class="divide-y divide-gray-50">
                    <tr><td colspan="5" class="p-10 text-center text-gray-400">กำลังโหลดข้อมูล...</td></tr>
                </tbody>
            </table>
        </div>
        
        <div id="paginationControls" class="p-6 border-t border-gray-100 flex justify-end gap-2 mt-auto"></div>
    </div>

</div>

<script>
// ══════════════════════════════════════════════════════════════
//  STATE & CONFIG
// ══════════════════════════════════════════════════════════════
let currentPage = 1;
let currentStatus = '';
let currentSearch = '';
let currentDate = '';
let searchTimer = null;

// ══════════════════════════════════════════════════════════════
//  INITIAL LOAD
// ══════════════════════════════════════════════════════════════
document.addEventListener('DOMContentLoaded', () => {
    loadChats(1);
});

// ══════════════════════════════════════════════════════════════
//  SEARCH HANDLER
// ══════════════════════════════════════════════════════════════
function handleSearch() {
    clearTimeout(searchTimer);
    searchTimer = setTimeout(() => {
        currentPage = 1;
        loadChats(1);
    }, 500);
}

// ══════════════════════════════════════════════════════════════
//  LOAD CHATS
// ══════════════════════════════════════════════════════════════
function loadChats(page) {
    currentSearch = document.getElementById('searchInput').value;
    currentStatus = document.getElementById('filterStatus').value;
    currentDate = document.getElementById('dateFilter').value;
    
    const tbody = document.getElementById('productTableBody');
    tbody.style.opacity = '0.5';
    
    const params = new URLSearchParams({
        action: 'get_chats',
        page: page,
        status: currentStatus,
        search: currentSearch,
        date: currentDate
    });
    
    fetch(`api.php?${params.toString()}`)
        .then(response => response.json())
        .then(data => {
            if (data.success) {
                renderTable(data.data);
                renderPagination(data.pagination);
                currentPage = page;
            } else {
                alert('เกิดข้อผิดพลาด: ' + data.message);
            }
        })
        .catch(err => console.error(err))
        .finally(() => {
            tbody.style.opacity = '1';
        });
}

// ══════════════════════════════════════════════════════════════
//  RENDER TABLE (เหมือน Products 100%)
// ══════════════════════════════════════════════════════════════
function renderTable(chats) {
    const tbody = document.getElementById('productTableBody');
    
    if (!chats || chats.length === 0) {
        tbody.innerHTML = `
            <tr>
                <td colspan="5" class="p-12 text-center text-gray-400 justify-center">
                    <span class="material-symbols-outlined text-4xl mb-2 text-gray-300">search_off</span>
                    <p class="font-medium mt-2">ไม่พบข้อมูลแชท</p>
                </td>
            </tr>`;
        return;
    }
    
    let html = '';
    chats.forEach(chat => {
        const statusHtml = chat.unread_count > 0
            ? `<span class="px-3 py-1 rounded-full text-[10px] font-black uppercase tracking-wide bg-amber-100 text-amber-700">รอตอบ (${chat.unread_count})</span>`
            : `<span class="px-3 py-1 rounded-full text-[10px] font-black uppercase tracking-wide bg-emerald-100 text-emerald-700">ตอบแล้ว</span>`;
        
        html += `
        <tr class="hover:bg-gray-50/80 transition-colors group">
            <td class="p-5 pl-8">
                <div class="flex items-center gap-4">
                    <a href="../../../product-detail.php?id=${chat.product_id}" target="_blank" class="w-12 h-12 rounded-2xl bg-gray-100 overflow-hidden border border-gray-100 shrink-0 hover:ring-2 hover:ring-[#e60000] transition-all">
                        <img src="${chat.product_image}" class="w-full h-full object-cover" onerror="this.src='../../../assets/images/no-image.png'">
                    </a>
                    <div>
                        <a href="../../../product-detail.php?id=${chat.product_id}" target="_blank" class="text-sm font-bold text-gray-800 line-clamp-1 hover:text-[#e60000] hover:underline flex items-center gap-1">
                            ${escapeHtml(chat.product_name)}
                            <span class="material-symbols-outlined text-xs text-gray-400">open_in_new</span>
                        </a>
                        <span class="text-xs text-gray-400">฿${numberFormat(chat.product_price)}</span>
                    </div>
                </div>
            </td>
            <td class="p-5">
                <div>
                    <p class="text-sm font-bold text-gray-800">${escapeHtml(chat.customer_name)}</p>
                    <span class="text-xs text-gray-400">${escapeHtml(chat.customer_email || '-')}</span>
                </div>
            </td>
            <td class="p-5">
                <p class="text-sm text-gray-600 line-clamp-2">${escapeHtml(chat.last_message)}</p>
                <span class="text-xs text-gray-400">${chat.last_message_ago}</span>
            </td>
            <td class="p-5">
                ${statusHtml}
            </td>
            <td class="p-5 text-right pr-8">
                <div class="flex items-center justify-end gap-2">
                    <a href="detail.php?product_id=${chat.product_id}&user_id=${chat.user_id}"
                       class="w-9 h-9 rounded-full bg-gray-100 flex items-center justify-center text-gray-500 hover:bg-[#e60000] hover:text-white transition-all">
                        <span class="material-symbols-outlined text-[18px]">reply</span>
                    </a>
                </div>
            </td>
        </tr>`;
    });
    tbody.innerHTML = html;
}

// ══════════════════════════════════════════════════════════════
//  RENDER PAGINATION (เหมือน Products 100%)
// ══════════════════════════════════════════════════════════════
function renderPagination(pg) {
    const container = document.getElementById('paginationControls');
    let html = '';

    if (pg.total_pages > 1) {
        // Prev Button: Secondary Style (Rounded-Full)
        html += `<button onclick="loadChats(${pg.current_page - 1})" 
                 class="px-4 py-2 rounded-full text-sm font-bold transition-all ${pg.current_page > 1 ? 'bg-white text-gray-500 border border-gray-200 hover:bg-gray-50' : 'bg-gray-50 text-gray-300 border border-gray-100 cursor-not-allowed'}" 
                 ${pg.current_page <= 1 ? 'disabled' : ''}>Prev</button>`;

        // Number Buttons
        let startPage = Math.max(1, pg.current_page - 2);
        let endPage = Math.min(pg.total_pages, startPage + 4);
        if (endPage - startPage < 4) startPage = Math.max(1, endPage - 4);

        for (let i = startPage; i <= endPage; i++) {
            let activeClass = i === pg.current_page 
                ? 'bg-[#e60000] text-white border border-[#e60000]' 
                : 'bg-white text-gray-500 border border-gray-200 hover:bg-gray-50';
            html += `<button onclick="loadChats(${i})" class="w-9 h-9 rounded-full text-sm font-bold ml-1 transition-all ${activeClass}">${i}</button>`;
        }

        // Next Button: Secondary Style (Rounded-Full)
        html += `<button onclick="loadChats(${pg.current_page + 1})" 
                 class="px-4 py-2 rounded-full text-sm font-bold ml-1 transition-all ${pg.current_page < pg.total_pages ? 'bg-white text-gray-500 border border-gray-200 hover:bg-gray-50' : 'bg-gray-50 text-gray-300 border border-gray-100 cursor-not-allowed'}" 
                 ${pg.current_page >= pg.total_pages ? 'disabled' : ''}>Next</button>`;
    }
    
    html += `<div class="flex items-center ml-4 text-xs font-medium text-gray-400 bg-gray-100 px-3 py-1 rounded-full">หน้า ${pg.current_page}/${pg.total_pages}</div>`;
    container.innerHTML = html;
}

// ══════════════════════════════════════════════════════════════
//  FILTER BY KPI CARD
// ══════════════════════════════════════════════════════════════
function filterByCard(filter) {
    // Reset all filters first
    document.getElementById('searchInput').value = '';
    document.getElementById('filterStatus').value = '';
    document.getElementById('dateFilter').value = '';
    
    // Apply filter based on card clicked
    if (filter === 'all') {
        currentStatus = '';
        currentDate = '';
    } else if (filter === 'pending') {
        currentStatus = 'pending';
        document.getElementById('filterStatus').value = 'pending';
        currentDate = '';
    } else if (filter === 'replied') {
        currentStatus = 'replied';
        document.getElementById('filterStatus').value = 'replied';
        currentDate = '';
    } else if (filter === 'today') {
        currentStatus = '';
        currentDate = new Date().toISOString().split('T')[0];
        document.getElementById('dateFilter').value = currentDate;
    }
    
    currentSearch = '';
    currentPage = 1;
    
    loadChats(1);
}

// ══════════════════════════════════════════════════════════════
//  RESET FILTERS
// ══════════════════════════════════════════════════════════════
function resetFilters() {
    document.getElementById('searchInput').value = '';
    document.getElementById('filterStatus').value = '';
    document.getElementById('dateFilter').value = '';
    currentSearch = '';
    currentStatus = '';
    currentDate = '';
    currentPage = 1;
    
    loadChats(1);
}

// ══════════════════════════════════════════════════════════════
//  EXPORT CSV
// ══════════════════════════════════════════════════════════════
function exportCSV() {
    const params = new URLSearchParams({
        action: 'export_csv',
        status: currentStatus,
        search: currentSearch,
        date: currentDate
    });
    window.location.href = `api.php?${params}`;
}

// ══════════════════════════════════════════════════════════════
//  UTILITIES
// ══════════════════════════════════════════════════════════════
function escapeHtml(text) {
    const div = document.createElement('div');
    div.textContent = text;
    return div.innerHTML;
}

function numberFormat(num) {
    return new Intl.NumberFormat('th-TH').format(num);
}
</script>

<?php require_once '../../includes/footer.php'; ?>