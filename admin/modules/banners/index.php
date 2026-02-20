<?php
// admin/modules/banners/index.php
session_start();
require_once '../../../config/database.php';
require_once '../../includes/header.php';

if (!isset($_SESSION['admin_logged_in'])) { header("Location: ../../login.php"); exit(); }
?>

<div class="p-6 bg-[#f8fafc] min-h-screen">
    <div class="flex justify-between items-center mb-8">
        <div>
            <h1 class="text-2xl font-black text-gray-800 tracking-tight">จัดการแบนเนอร์ (Banners)</h1>
            <p class="text-sm text-gray-500 font-medium mt-1">ภาพสไลด์หน้าแรกและโปรโมชั่น</p>
        </div>
        <a href="form.php" class="bg-[#e60000] hover:bg-[#cc0000] text-white px-6 py-3 rounded-full font-bold  transition-all flex items-center gap-2 transform hover:-translate-y-0.5">
            <span class="material-symbols-outlined">add_photo_alternate</span> เพิ่มแบนเนอร์
        </a>
    </div>

    <div class="bg-white p-8 rounded-[24px] shadow-[0_4px_20px_rgba(0,0,0,0.03)] border-none mb-8">
        <div class="relative">
            <span class="material-symbols-outlined absolute left-4 top-3.5 text-gray-400">search</span>
            <input type="text" id="searchInput" onkeyup="handleSearch()"
                   placeholder="ค้นหาชื่อแบนเนอร์..." 
                   class="w-full bg-gray-100 border-none rounded-full pl-12 pr-6 py-3 text-sm font-medium text-gray-700 placeholder-gray-400 focus:ring-2 focus:ring-[#e60000] focus:bg-white transition-all outline-none">
        </div>
    </div>

    <div class="bg-white rounded-[24px] shadow-[0_4px_20px_rgba(0,0,0,0.03)] border-none overflow-hidden flex flex-col min-h-[400px]">
        <div class="overflow-x-auto">
            <table class="w-full text-left border-collapse">
                <thead class="bg-gray-50/50 border-b border-gray-100">
                    <tr>
                        <th class="p-5 text-xs font-extrabold text-gray-400 uppercase tracking-wider pl-8">Preview</th>
                        <th class="p-5 text-xs font-extrabold text-gray-400 uppercase tracking-wider">รายละเอียด</th>
                        <th class="p-5 text-xs font-extrabold text-gray-400 uppercase tracking-wider">สถานะ</th>
                        <th class="p-5 text-xs font-extrabold text-gray-400 uppercase tracking-wider text-right pr-8">จัดการ</th>
                    </tr>
                </thead>
                <tbody id="tableBody" class="divide-y divide-gray-50">
                    <tr><td colspan="4" class="p-10 text-center text-gray-400">กำลังโหลด...</td></tr>
                </tbody>
            </table>
        </div>
        <div id="paginationControls" class="p-6 border-t border-gray-100 flex justify-end gap-2 mt-auto"></div>
    </div>
</div>

<script>
let currentPage = 1;
let searchTimer = null;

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
        let statusColor = item.status === 'active' 
            ? 'bg-emerald-100 text-emerald-700' 
            : 'bg-gray-100 text-gray-500';

        // ปรับ Path รูปให้ถูก
        let imgPath = item.image.startsWith('http') ? item.image : `../../../${item.image}`;

        html += `
        <tr class="hover:bg-gray-50/80 transition-colors">
            <td class="p-5 pl-8 w-48">
                <div class="w-40 h-24 rounded-xl bg-gray-100 overflow-hidden border border-gray-100 shadow-sm">
                    <img src="${imgPath}" class="w-full h-full object-cover" onerror="this.src='../../../assets/images/no-image.png'">
                </div>
            </td>
            <td class="p-5">
                <div class="font-bold text-gray-800 text-sm">${item.title || '(ไม่มีชื่อ)'}</div>
                <div class="text-xs text-gray-500 mt-1 flex items-center gap-1">
                    <span class="material-symbols-outlined text-[14px]">link</span> 
                    ${item.link_url || '-'}
                </div>
                <div class="text-xs text-gray-400 mt-1">ลำดับ: ${item.sort_order}</div>
            </td>
            <td class="p-5">
                <span class="px-3 py-1 rounded-full text-[10px] font-black uppercase tracking-wide ${statusColor}">
                    ${item.status}
                </span>
            </td>
            <td class="p-5 text-right pr-8">
                <div class="flex items-center justify-end gap-2">
                    <a href="form.php?id=${item.id}" class="w-9 h-9 rounded-full bg-gray-100 flex items-center justify-center text-gray-500 hover:bg-[#e60000] hover:text-white transition-all shadow-sm">
                        <span class="material-symbols-outlined text-[18px]">edit</span>
                    </a>
                    <button onclick="deleteItem(${item.id})" class="w-9 h-9 rounded-full bg-gray-100 flex items-center justify-center text-gray-500 hover:bg-red-500 hover:text-white transition-all shadow-sm">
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
        html += `<button onclick="loadData(${pg.current_page - 1})" class="px-4 py-2 rounded-full text-sm font-bold ${pg.current_page > 1 ? 'bg-white hover:bg-gray-50 border border-gray-200' : 'bg-gray-50 text-gray-300 cursor-not-allowed'}" ${pg.current_page <= 1 ? 'disabled' : ''}>Prev</button>`;
        html += `<span class="px-3 py-1 text-xs font-medium text-gray-400 bg-gray-100 rounded-full flex items-center">หน้า ${pg.current_page}/${pg.total_pages}</span>`;
        html += `<button onclick="loadData(${pg.current_page + 1})" class="px-4 py-2 rounded-full text-sm font-bold ${pg.current_page < pg.total_pages ? 'bg-white hover:bg-gray-50 border border-gray-200' : 'bg-gray-50 text-gray-300 cursor-not-allowed'}" ${pg.current_page >= pg.total_pages ? 'disabled' : ''}>Next</button>`;
    }
    container.innerHTML = html;
}

function deleteItem(id) {
    if(confirm('ยืนยันการลบแบนเนอร์?')) {
        fetch('api.php?action=delete', {
            method: 'POST',
            body: 'id=' + id,
            headers: {'Content-Type': 'application/x-www-form-urlencoded'}
        }).then(res => res.json()).then(data => {
            if(data.success) loadData(currentPage);
            else alert(data.message);
        });
    }
}
</script>

<?php require_once '../../includes/footer.php'; ?>