<?php
// admin/modules/categories/index.php
session_start();
require_once '../../../config/database.php';
require_once '../../includes/header.php';

if (!isset($_SESSION['admin_logged_in'])) { header("Location: ../../login.php"); exit(); }
?>

<style>
    .tree-indent-2 { padding-left: 24px; }
    .tree-indent-3 { padding-left: 48px; }
    .tree-line { color: #9ca3af; font-family: monospace; margin-right: 8px; font-size: 12px; }
</style>

<div class="p-6 bg-[#f8fafc] min-h-screen">
    <div class="flex justify-between items-center mb-8">
        <div>
            <h1 class="text-2xl font-black text-gray-800 tracking-tight">หมวดหมู่สินค้า (Categories)</h1>
            <p class="text-sm text-gray-500 font-medium mt-1">จัดการหมวดหมู่ 3 ระดับ (หลัก → ย่อย → ย่อยย่อย)</p>
        </div>
        <a href="form.php" class="bg-[#e60000] hover:bg-[#cc0000] text-white px-6 py-3 rounded-full font-bold transition-all flex items-center gap-2 transform hover:-translate-y-0.5">
            <span class="material-symbols-outlined">add</span> เพิ่มหมวดหมู่
        </a>
    </div>

    <!-- Filters -->
    <div class="bg-white p-6 rounded-[24px] mb-8">
        <div class="grid grid-cols-1 md:grid-cols-2 gap-6">
            <div class="relative">
                <span class="material-symbols-outlined absolute left-4 top-3.5 text-gray-400">search</span>
                <input type="text" id="searchInput" onkeyup="handleSearch()"
                       placeholder="ค้นหาชื่อหมวดหมู่..." 
                       class="w-full bg-gray-100 border-none rounded-full pl-12 pr-6 py-3 text-sm font-medium text-gray-700 placeholder-gray-400 focus:ring-2 focus:ring-[#e60000] focus:bg-white transition-all outline-none">
            </div>
            <div class="relative">
                <span class="material-symbols-outlined absolute left-4 top-3.5 text-gray-400">filter_list</span>
                <select id="filterLevel" onchange="handleSearch()"
                        class="w-full bg-gray-100 border-none rounded-full pl-12 pr-6 py-3 text-sm font-medium text-gray-700 focus:ring-2 focus:ring-[#e60000] focus:bg-white transition-all outline-none appearance-none cursor-pointer">
                    <option value="">ทุกระดับ</option>
                    <option value="1">ระดับ 1 (หมวดหลัก)</option>
                    <option value="2">ระดับ 2 (หมวดย่อย)</option>
                    <option value="3">ระดับ 3 (ย่อยย่อย)</option>
                </select>
                <span class="material-symbols-outlined absolute right-4 top-3.5 text-gray-400 pointer-events-none">expand_more</span>
            </div>
        </div>
    </div>

    <!-- Table -->
    <div class="bg-white rounded-[24px] overflow-hidden flex flex-col min-h-[400px]">
        <div class="overflow-x-auto">
            <table class="w-full text-left border-collapse">
                <thead class="bg-gray-50/50 border-b border-gray-100">
                    <tr>
                        <th class="p-5 text-xs font-extrabold text-gray-400 uppercase tracking-wider pl-8" style="width:50%">หมวดหมู่</th>
                        <th class="p-5 text-xs font-extrabold text-gray-400 uppercase tracking-wider text-center">ระดับ</th>
                        <th class="p-5 text-xs font-extrabold text-gray-400 uppercase tracking-wider text-center">หมวดย่อย</th>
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
// สีแดงสำหรับหมวดหลัก, สีเทาสำหรับหมวดย่อย
const LEVEL_CONFIG = {
    1: { 
        badge: 'bg-red-100 text-[#e60000]', 
        label: 'หมวดหลัก',
        iconBg: 'bg-red-50 text-[#e60000]',
        rowBg: '',
        line: ''
    },
    2: { 
        badge: 'bg-gray-200 text-gray-600', 
        label: 'หมวดย่อย',
        iconBg: 'bg-gray-100 text-gray-500',
        rowBg: 'bg-gray-50/40',
        line: '├─'
    },
    3: { 
        badge: 'bg-gray-100 text-gray-400', 
        label: 'ย่อยย่อย',
        iconBg: 'bg-gray-50 text-gray-400',
        rowBg: 'bg-gray-50/60',
        line: '└──'
    }
};

let currentPage = 1;
let searchTimer = null;

document.addEventListener('DOMContentLoaded', () => loadData(1));

function handleSearch() {
    clearTimeout(searchTimer);
    searchTimer = setTimeout(() => { currentPage = 1; loadData(1); }, 400);
}

function loadData(page) {
    const search = document.getElementById('searchInput').value;
    const filterLevel = document.getElementById('filterLevel').value;
    const tbody = document.getElementById('tableBody');
    tbody.style.opacity = '0.5';

    const params = new URLSearchParams({ 
        action: 'fetch', 
        page, 
        search, 
        filter_level: filterLevel 
    });

    fetch(`api.php?${params}`)
        .then(res => res.json())
        .then(data => {
            if(data.success) {
                renderTable(data.data);
                renderPagination(data.pagination);
                currentPage = page;
            } else { 
                alert(data.message); 
            }
        })
        .catch(err => {
            console.error(err);
            tbody.innerHTML = `<tr><td colspan="4" class="p-10 text-center text-red-400">เกิดข้อผิดพลาด</td></tr>`;
        })
        .finally(() => tbody.style.opacity = '1');
}

function renderTable(items) {
    const tbody = document.getElementById('tableBody');
    
    if(!items || items.length === 0) {
        tbody.innerHTML = `
            <tr><td colspan="4" class="p-12 text-center text-gray-400">
                <span class="material-symbols-outlined text-4xl block mb-2 text-gray-300">category</span>
                <p class="font-medium">ไม่พบข้อมูลหมวดหมู่</p>
            </td></tr>`;
        return;
    }

    let html = '';
    items.forEach(item => {
        const level = parseInt(item.level) || 1;
        const config = LEVEL_CONFIG[level] || LEVEL_CONFIG[1];
        const canAddSub = level < 3;
        
        // Sub count display
        const subCount = item.sub_count > 0
            ? `<span class="w-8 h-8 rounded-full bg-gray-200 text-gray-700 text-sm font-bold flex items-center justify-center">${item.sub_count}</span>`
            : `<span class="text-gray-300">—</span>`;

        // Tree line prefix
        const treeLine = level > 1 ? `<span class="tree-line">${config.line}</span>` : '';
        
        // Parent path info
        const parentPath = item.parent_path 
            ? `<div class="text-[10px] text-gray-400 mt-0.5 truncate" title="${item.parent_path}">📁 ${item.parent_path}</div>` 
            : '';

        // Add sub button
        const addSubBtnClass = 'bg-gray-100 text-gray-500 hover:bg-[#e60000] hover:text-white';

        html += `
        <tr class="hover:bg-gray-50/80 transition-colors ${config.rowBg}">
            <td class="p-4 pl-8">
                <div class="flex items-center gap-3 tree-indent-${level}">
                    ${treeLine}
                    <div class="w-10 h-10 rounded-full ${config.iconBg} flex items-center justify-center shrink-0">
                        <span class="material-symbols-outlined">${item.icon_class || 'category'}</span>
                    </div>
                    <div class="min-w-0">
                        <div class="font-bold text-gray-800 truncate">${item.name_th}</div>
                        <div class="text-xs text-gray-400 truncate">${item.name_en || ''}</div>
                        ${parentPath}
                    </div>
                </div>
            </td>
            <td class="p-4 text-center">
                <span class="px-3 py-1 rounded-full text-[10px] font-black uppercase tracking-wide ${config.badge} whitespace-nowrap">
                    Lv.${level} ${config.label}
                </span>
            </td>
            <td class="p-4 text-center">${subCount}</td>
            <td class="p-4 text-right pr-8">
                <div class="flex items-center justify-end gap-2">
                    ${canAddSub ? `
                    <a href="form.php?parent_id=${item.id}" 
                       class="w-9 h-9 rounded-full ${addSubBtnClass} flex items-center justify-center transition-all"
                       title="เพิ่มหมวดย่อยใน ${item.name_th}">
                        <span class="material-symbols-outlined text-[18px]">add</span>
                    </a>
                    ` : ''}
                    <a href="form.php?id=${item.id}" 
                       class="w-9 h-9 rounded-full bg-gray-100 flex items-center justify-center text-gray-500 hover:bg-[#e60000] hover:text-white transition-all"
                       title="แก้ไข">
                        <span class="material-symbols-outlined text-[18px]">edit</span>
                    </a>
                    <button onclick="deleteItem(${item.id}, ${item.sub_count || 0}, '${item.name_th.replace(/'/g, "\\'")}')" 
                            class="w-9 h-9 rounded-full bg-gray-100 flex items-center justify-center text-gray-500 hover:bg-[#e60000] hover:text-white transition-all"
                            title="ลบ">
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
    if (!pg) {
        container.innerHTML = '';
        return;
    }
    
    let html = '';
    if(pg.total_pages > 1) {
        html += `<button onclick="loadData(${pg.current_page - 1})" class="px-4 py-2 rounded-full text-sm font-bold transition-all ${pg.current_page > 1 ? 'bg-gray-100 hover:bg-gray-200 text-gray-700' : 'bg-gray-50 text-gray-300 cursor-not-allowed'}" ${pg.current_page <= 1 ? 'disabled' : ''}>Prev</button>`;
        html += `<div class="flex items-center ml-2 mr-2 text-xs font-medium text-gray-500 bg-gray-100 px-3 py-1 rounded-full">หน้า ${pg.current_page}/${pg.total_pages}</div>`;
        html += `<button onclick="loadData(${pg.current_page + 1})" class="px-4 py-2 rounded-full text-sm font-bold transition-all ${pg.current_page < pg.total_pages ? 'bg-gray-100 hover:bg-gray-200 text-gray-700' : 'bg-gray-50 text-gray-300 cursor-not-allowed'}" ${pg.current_page >= pg.total_pages ? 'disabled' : ''}>Next</button>`;
    }
    html += `<div class="flex items-center ml-4 text-xs font-medium text-gray-500 bg-gray-100 px-3 py-1 rounded-full">ทั้งหมด ${pg.total_items} รายการ</div>`;
    container.innerHTML = html;
}

function deleteItem(id, subCount, name) {
    if (subCount > 0) {
        alert(`ไม่สามารถลบ "${name}" ได้\nเนื่องจากมีหมวดย่อยอยู่ ${subCount} รายการ\n\nกรุณาลบหรือย้ายหมวดย่อยก่อน`);
        return;
    }
    
    if(confirm(`ยืนยันการลบหมวดหมู่ "${name}"?`)) {
        fetch('api.php?action=delete', {
            method: 'POST',
            headers: {'Content-Type': 'application/x-www-form-urlencoded'},
            body: 'id=' + id
        }).then(res => res.json()).then(data => {
            if(data.success) {
                loadData(currentPage);
            } else {
                alert(data.message);
            }
        });
    }
}
</script>

<?php require_once '../../includes/footer.php'; ?>