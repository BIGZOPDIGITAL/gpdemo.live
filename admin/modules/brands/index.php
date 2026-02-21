<?php
// admin/modules/brands/index.php
session_start();
require_once '../../../config/database.php';
require_once '../../includes/header.php';

if (!isset($_SESSION['admin_logged_in'])) { header("Location: ../../login.php"); exit(); }
?>

<div class="p-6 bg-[#f8fafc] min-h-screen">
    <div class="flex justify-between items-center mb-8">
        <div>
            <h1 class="text-2xl font-black text-gray-800 tracking-tight">แบรนด์สินค้า (Brands)</h1>
            <p class="text-sm text-gray-500 font-medium mt-1">จัดการรายชื่อแบรนด์และโลโก้</p>
        </div>
        <a href="form.php" class="bg-[#e60000] hover:bg-red-700 text-white px-6 py-3 rounded-full font-bold transition-all flex items-center gap-2">
            <span class="material-symbols-outlined">add</span> เพิ่มแบรนด์
        </a>
    </div>

    <div class="bg-white p-8 rounded-2xl mb-8">
        <div class="relative">
            <span class="material-symbols-outlined absolute left-4 top-3.5 text-gray-400">search</span>
            <input type="text" id="searchInput" onkeyup="handleSearch()"
                   placeholder="ค้นหาชื่อแบรนด์..." 
                   class="w-full bg-gray-100 border-none rounded-full pl-12 pr-6 py-3 text-sm font-medium text-gray-700 placeholder-gray-400 focus:ring-2 focus:ring-[#e60000] focus:bg-white transition-all outline-none">
        </div>
    </div>

    <div class="bg-white rounded-2xl overflow-hidden flex flex-col min-h-[400px]">
        <div class="overflow-x-auto">
            <table class="w-full text-left border-collapse">
                <thead class="bg-gray-50/50 border-b border-gray-100">
                    <tr>
                        <th class="p-5 text-xs font-extrabold text-gray-400 uppercase tracking-wider pl-8">Logo</th>
                        <th class="p-5 text-xs font-extrabold text-gray-400 uppercase tracking-wider">ชื่อแบรนด์</th>
                        <th class="p-5 text-xs font-extrabold text-gray-400 uppercase tracking-wider">วันที่สร้าง</th>
                        <th class="p-5 text-xs font-extrabold text-gray-400 uppercase tracking-wider text-right pr-8">จัดการ</th>
                    </tr>
                </thead>
                <tbody id="tableBody" class="divide-y divide-gray-50">
                    <tr><td colspan="4" class="p-10 text-center text-gray-400">กำลังโหลดข้อมูล...</td></tr>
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

document.addEventListener('DOMContentLoaded', () => loadData(1));

function handleSearch() {
    clearTimeout(searchTimer);
    searchTimer = setTimeout(() => { currentPage = 1; loadData(1); }, 500);
}

function loadData(page) {
    const search = document.getElementById('searchInput').value;
    const tbody = document.getElementById('tableBody');
    tbody.style.opacity = '0.5';

    fetch(`api.php?action=fetch&page=${page}&search=${search}`)
        .then(res => res.json())
        .then(data => {
            if(data.success) {
                renderTable(data.data);
                renderPagination(data.pagination);
                currentPage = page;
            } else { alert(data.message); }
        })
        .finally(() => tbody.style.opacity = '1');
}

function renderTable(items) {
    const tbody = document.getElementById('tableBody');
    if(items.length === 0) {
        tbody.innerHTML = `<tr><td colspan="4" class="p-12 text-center text-gray-400">ไม่พบข้อมูล</td></tr>`;
        return;
    }
    let html = '';
    items.forEach(item => {
        // ใช้ ../../../ นำหน้า path รูปเพื่อให้แสดงผลถูกต้อง
        const logoPath = item.logo.startsWith('http') ? item.logo : `../../../${item.logo}`;
        
        html += `
        <tr class="hover:bg-gray-50/80 transition-colors">
            <td class="p-5 pl-8">
                <div class="w-16 h-12 rounded-xl bg-gray-100 overflow-hidden border border-gray-100 shrink-0 flex items-center justify-center p-1">
                    <img src="${logoPath}" class="w-full h-full object-contain" onerror="this.src='../../../assets/images/no-image.png'">
                </div>
            </td>
            <td class="p-5 font-bold text-gray-800 text-sm">${escapeHtml(item.name)}</td>
            <td class="p-5 text-gray-500 text-sm">${item.created_at || '-'}</td>
            <td class="p-5 text-right pr-8">
                <div class="flex items-center justify-end gap-2">
                    <a href="form.php?id=${item.id}" class="w-9 h-9 rounded-full bg-gray-100 flex items-center justify-center text-gray-500 hover:bg-[#e60000] hover:text-white transition-all">
                        <span class="material-symbols-outlined text-[18px]">edit</span>
                    </a>
                    <button onclick="deleteItem(${item.id})" class="w-9 h-9 rounded-full bg-gray-100 flex items-center justify-center text-gray-500 hover:bg-red-500 hover:text-white transition-all">
                        <span class="material-symbols-outlined text-[18px]">delete</span>
                    </button>
                </div>
            </td>
        </tr>`;
    });
    tbody.innerHTML = html;
}

function renderPagination(pg) {
    const container = document.getElementById('paginationControls');
    let html = '';
    if(pg.total_pages > 1) {
        html += `<button onclick="loadData(${pg.current_page - 1})" class="px-4 py-2 rounded-full text-sm font-bold transition-all ${pg.current_page > 1 ? 'bg-white border border-gray-200 hover:bg-gray-50' : 'bg-gray-50 text-gray-300 cursor-not-allowed'}" ${pg.current_page <= 1 ? 'disabled' : ''}>Prev</button>`;
        html += `<div class="flex items-center ml-2 mr-2 text-xs font-medium text-gray-400 bg-gray-100 px-3 py-1 rounded-full">หน้า ${pg.current_page}/${pg.total_pages}</div>`;
        html += `<button onclick="loadData(${pg.current_page + 1})" class="px-4 py-2 rounded-full text-sm font-bold transition-all ${pg.current_page < pg.total_pages ? 'bg-white border border-gray-200 hover:bg-gray-50' : 'bg-gray-50 text-gray-300 cursor-not-allowed'}" ${pg.current_page >= pg.total_pages ? 'disabled' : ''}>Next</button>`;
    }
    container.innerHTML = html;
}

function deleteItem(id) {
    if(confirm('ยืนยันการลบแบรนด์นี้? หากมีสินค้าผูกอยู่จะไม่สามารถลบได้')) {
        fetch('api.php?action=delete', {
            method: 'POST',
            headers: {'Content-Type': 'application/x-www-form-urlencoded'},
            body: 'id=' + id
        }).then(res => res.json()).then(data => {
            if(data.success) loadData(currentPage);
            else alert(data.message);
        });
    }
}
</script>

<?php require_once '../../includes/footer.php'; ?>