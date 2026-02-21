<?php
// admin/modules/promotions/index.php
session_start();
require_once '../../../config/database.php';
require_once '../../includes/header.php';

if (!isset($_SESSION['admin_logged_in'])) {
    header("Location: ../../login.php"); exit();
}
?>

<div class="p-6 bg-[#f8fafc] min-h-screen">

    <!-- Header -->
    <div class="flex justify-between items-center mb-8">
        <div>
            <h1 class="text-2xl font-black text-gray-800 tracking-tight">จัดการโปรโมชั่น (Promotions)</h1>
            <p class="text-sm text-gray-500 font-medium mt-1">แบนเนอร์และโปรโมชั่นทั้งหมดในระบบ</p>
        </div>
        <a href="form.php"
           class="bg-[#e60000] hover:bg-red-700 text-white px-6 py-3 rounded-full font-bold transition-all flex items-center gap-2">
            <span class="material-symbols-outlined">add</span> เพิ่มโปรโมชั่นใหม่
        </a>
    </div>

    <!-- Filters -->
    <div class="bg-white p-8 rounded-2xl mb-8">
        <div class="grid grid-cols-1 md:grid-cols-2 gap-6 max-w-2xl">

            <div>
                <label class="text-xs font-bold text-gray-400 uppercase tracking-wider mb-2 block ml-4">ค้นหา</label>
                <div class="relative">
                    <span class="material-symbols-outlined absolute left-4 top-3.5 text-gray-400">search</span>
                    <input type="text" id="searchInput" onkeyup="handleSearch()"
                           placeholder="ชื่อโปรโมชั่น..."
                           class="w-full bg-gray-100 border-none rounded-full pl-12 pr-6 py-3 text-sm font-medium text-gray-700 placeholder-gray-400 focus:ring-2 focus:ring-[#e60000] focus:bg-white transition-all outline-none">
                </div>
            </div>

            <div>
                <label class="text-xs font-bold text-gray-400 uppercase tracking-wider mb-2 block ml-4">สถานะ</label>
                <div class="relative">
                    <select id="filterStatus" onchange="handleSearch()"
                            class="w-full bg-gray-100 border-none rounded-full px-6 py-3 text-sm font-medium text-gray-700 focus:ring-2 focus:ring-[#e60000] focus:bg-white transition-all outline-none appearance-none cursor-pointer">
                        <option value="">ทั้งหมด</option>
                        <option value="active">Active</option>
                        <option value="inactive">Inactive</option>
                    </select>
                    <span class="material-symbols-outlined absolute right-4 top-3.5 text-gray-400 pointer-events-none">expand_more</span>
                </div>
            </div>

        </div>
    </div>

    <!-- Table -->
    <div class="bg-white rounded-2xl overflow-hidden flex flex-col min-h-[400px]">
        <div class="overflow-x-auto">
            <table class="w-full text-left border-collapse">
                <thead class="bg-gray-50/50 border-b border-gray-100">
                    <tr>
                        <th class="p-5 pl-8 text-xs font-extrabold text-gray-400 uppercase tracking-wider">โปรโมชั่น</th>
                        <th class="p-5 text-xs font-extrabold text-gray-400 uppercase tracking-wider">ช่วงเวลา</th>
                        <th class="p-5 text-xs font-extrabold text-gray-400 uppercase tracking-wider">ลำดับ</th>
                        <th class="p-5 text-xs font-extrabold text-gray-400 uppercase tracking-wider">สถานะ</th>
                        <th class="p-5 text-xs font-extrabold text-gray-400 uppercase tracking-wider text-right pr-8">จัดการ</th>
                    </tr>
                </thead>
                <tbody id="promoTableBody" class="divide-y divide-gray-50">
                    <tr><td colspan="5" class="p-10 text-center text-gray-400">กำลังโหลดข้อมูล...</td></tr>
                </tbody>
            </table>
        </div>
        <div id="paginationControls" class="p-6 border-t border-gray-100 flex justify-end gap-2 mt-auto"></div>
    </div>
</div>

<script>
let currentPage = 1;
let searchTimer = null;

// Security: Escape HTML to prevent XSS
function escapeHtml(str) {
    if (str === null || str === undefined) return '';
    const div = document.createElement('div');
    div.textContent = str;
    return div.innerHTML;
}

document.addEventListener('DOMContentLoaded', () => loadPromos(1));

function handleSearch() {
    clearTimeout(searchTimer);
    searchTimer = setTimeout(() => { currentPage = 1; loadPromos(1); }, 400);
}

function loadPromos(page) {
    const search = document.getElementById('searchInput').value;
    const status = document.getElementById('filterStatus').value;
    const tbody  = document.getElementById('promoTableBody');
    tbody.style.opacity = '0.5';

    const params = new URLSearchParams({ action: 'fetch', page, search, status });

    fetch(`api.php?${params}`)
        .then(r => r.json())
        .then(data => {
            if (data.success) {
                renderTable(data.data);
                renderPagination(data.pagination);
                currentPage = page;
            }
        })
        .catch(console.error)
        .finally(() => { tbody.style.opacity = '1'; });
}

const DATE_STATUS = {
    live       : { cls: 'bg-gray-100 text-gray-600', label: 'กำลังแสดง' },
    scheduled  : { cls: 'bg-gray-100 text-gray-500', label: 'รอแสดง' },
    expired    : { cls: 'bg-gray-100 text-gray-400', label: 'หมดอายุ' },
    inactive   : { cls: 'bg-gray-100 text-gray-400', label: 'ปิดใช้งาน' },
};

function renderTable(promos) {
    const tbody = document.getElementById('promoTableBody');

    if (!promos.length) {
        tbody.innerHTML = `
            <tr><td colspan="5" class="p-12 text-center text-gray-400">
                <span class="material-symbols-outlined text-4xl block mb-2 text-gray-300">local_offer</span>
                <p class="font-medium">ไม่พบโปรโมชั่นตามเงื่อนไข</p>
            </td></tr>`;
        return;
    }

    let html = '';
    promos.forEach(p => {
        const ds = DATE_STATUS[p.date_status] || DATE_STATUS.inactive;

        const thumbHtml = p.cover_thumb
            ? `<img src="${p.cover_thumb}" class="w-full h-full object-cover" onerror="this.src='../../../assets/images/no-image.png'">`
            : `<span class="material-symbols-outlined text-gray-300 text-2xl">image</span>`;

        const linkHtml = p.link_url && p.link_url !== '#'
            ? `<a href="${p.link_url}" target="_blank" class="text-[10px] text-blue-400 hover:underline truncate block max-w-[120px]">${p.link_url}</a>`
            : `<span class="text-[10px] text-gray-300">—</span>`;

        html += `
        <tr class="hover:bg-gray-50/80 transition-colors group">
            <td class="p-5 pl-8">
                <div class="flex items-center gap-4">
                    <div class="w-20 h-12 rounded-2xl bg-gray-100 overflow-hidden border border-gray-100 shrink-0 flex items-center justify-center">
                        ${thumbHtml}
                    </div>
                    <div>
                        <p class="text-sm font-bold text-gray-800 line-clamp-1">${escapeHtml(p.title)}</p>
                        <p class="text-xs text-gray-400 mt-0.5">${escapeHtml(p.subtitle || '—')}</p>
                        ${linkHtml}
                    </div>
                </div>
            </td>
            <td class="p-5">
                <div class="text-xs text-gray-500 font-medium space-y-0.5">
                    <div class="flex items-center gap-1">
                        <span class="material-symbols-outlined text-[14px] text-gray-300">calendar_today</span>
                        <span>${p.start_fmt}</span>
                    </div>
                    <div class="flex items-center gap-1">
                        <span class="material-symbols-outlined text-[14px] text-gray-300">event_busy</span>
                        <span>${p.end_fmt}</span>
                    </div>
                </div>
            </td>
            <td class="p-5">
                <span class="w-8 h-8 rounded-full bg-gray-100 text-gray-600 text-sm font-black flex items-center justify-center">${p.sort_order}</span>
            </td>
            <td class="p-5">
                <button onclick="quickToggle(${p.id}, '${p.status}')"
                        class="px-3 py-1 rounded-full text-[10px] font-black uppercase tracking-wide ${ds.cls} cursor-pointer hover:opacity-80 transition-opacity"
                        title="คลิกเพื่อเปลี่ยนสถานะ">
                    ${ds.label}
                </button>
            </td>
            <td class="p-5 pr-8 text-right">
                <div class="flex items-center justify-end gap-2">
                    <a href="form.php?id=${p.id}"
                       class="w-9 h-9 rounded-full bg-gray-100 flex items-center justify-center text-gray-500 hover:bg-[#e60000] hover:text-white transition-all">
                        <span class="material-symbols-outlined text-[18px]">edit</span>
                    </a>
                    <button onclick="deleteItem(${p.id})"
                            class="w-9 h-9 rounded-full bg-gray-100 flex items-center justify-center text-gray-500 hover:bg-red-500 hover:text-white transition-all">
                        <span class="material-symbols-outlined text-[18px]">delete</span>
                    </button>
                </div>
            </td>
        </tr>`;
    });
    tbody.innerHTML = html;
}

function quickToggle(id, currentStatus) {
    fetch('api.php?action=toggle_status', {
        method: 'POST',
        headers: { 'Content-Type': 'application/x-www-form-urlencoded' },
        body: `id=${id}&status=${currentStatus}`
    })
    .then(r => r.json())
    .then(d => { if (d.success) loadPromos(currentPage); });
}

function renderPagination(pg) {
    const container = document.getElementById('paginationControls');
    let html = '';

    if (pg.total_pages > 1) {
        html += `<button onclick="loadPromos(${pg.current_page - 1})"
                 class="px-4 py-2 rounded-full text-sm font-bold transition-all ${pg.current_page > 1 ? 'bg-white text-gray-500 border border-gray-200 hover:bg-gray-50' : 'bg-gray-50 text-gray-300 border border-gray-100 cursor-not-allowed'}"
                 ${pg.current_page <= 1 ? 'disabled' : ''}>Prev</button>`;

        let startPage = Math.max(1, pg.current_page - 2);
        let endPage   = Math.min(pg.total_pages, startPage + 4);
        if (endPage - startPage < 4) startPage = Math.max(1, endPage - 4);

        for (let i = startPage; i <= endPage; i++) {
            const cls = i === pg.current_page
                ? 'bg-[#e60000] text-white border border-[#e60000]'
                : 'bg-white text-gray-500 border border-gray-200 hover:bg-gray-50';
            html += `<button onclick="loadPromos(${i})" class="w-9 h-9 rounded-full text-sm font-bold ml-1 transition-all ${cls}">${i}</button>`;
        }

        html += `<button onclick="loadPromos(${pg.current_page + 1})"
                 class="px-4 py-2 rounded-full text-sm font-bold ml-1 transition-all ${pg.current_page < pg.total_pages ? 'bg-white text-gray-500 border border-gray-200 hover:bg-gray-50' : 'bg-gray-50 text-gray-300 border border-gray-100 cursor-not-allowed'}"
                 ${pg.current_page >= pg.total_pages ? 'disabled' : ''}>Next</button>`;
    }

    html += `<div class="flex items-center ml-4 text-xs font-medium text-gray-400 bg-gray-100 px-3 py-1 rounded-full">หน้า ${pg.current_page}/${pg.total_pages}</div>`;
    container.innerHTML = html;
}

function deleteItem(id) {
    if (!confirm('ยืนยันการลบโปรโมชั่น?\nรูปภาพในแกลเลอรี่จะถูกลบด้วย')) return;
    fetch('api.php?action=delete', {
        method: 'POST',
        headers: { 'Content-Type': 'application/x-www-form-urlencoded' },
        body: 'id=' + id
    })
    .then(r => r.json())
    .then(d => {
        if (d.success) loadPromos(currentPage);
        else alert(d.message);
    });
}
</script>

<?php require_once '../../includes/footer.php'; ?>