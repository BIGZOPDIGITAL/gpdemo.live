<?php
// admin/modules/qc/index.php
session_start();
require_once '../../../config/database.php';
require_once '../../includes/header.php';

// Check Auth
if (!isset($_SESSION['admin_logged_in'])) { 
    header("Location: ../../login.php"); 
    exit(); 
}

// ดึงข้อมูลสำหรับ Filters
$categories = $pdo->query("SELECT * FROM categories ORDER BY name_th ASC")->fetchAll();
$brands = $pdo->query("SELECT * FROM brands ORDER BY name ASC")->fetchAll();
$sellers = $pdo->query("SELECT id, name, email FROM users WHERE role='seller' ORDER BY name ASC")->fetchAll();

// ============================================================
// BUILD CATEGORY ARRAYS (3 Levels) for Cascading Dropdowns
// ============================================================
$categoriesLevel1 = [];
$categoriesLevel2 = [];
$categoriesLevel3 = [];

foreach ($categories as $cat) {
    if (empty($cat['parent_id'])) {
        $categoriesLevel1[] = $cat;
    } else {
        $parentIsLevel1 = false;
        foreach ($categories as $checkCat) {
            if ($checkCat['id'] == $cat['parent_id'] && empty($checkCat['parent_id'])) {
                $parentIsLevel1 = true;
                break;
            }
        }
        
        if ($parentIsLevel1) {
            $categoriesLevel2[] = $cat;
        } else {
            $categoriesLevel3[] = $cat;
        }
    }
}
?>

<div class="p-6 bg-[#f8fafc] min-h-screen">
    
    <!-- Header -->
    <div class="flex justify-between items-center mb-8">
        <div>
            <h1 class="text-2xl font-black text-gray-800 tracking-tight">🔬 QC Management</h1>
            <p class="text-sm text-gray-500 font-medium mt-1">ระบบตรวจสอบคุณภาพสินค้า (Quality Control)</p>
        </div>
        <a href="form.php" class="bg-[#e60000] hover:bg-[#cc0000] text-white px-6 py-3 rounded-full font-bold  transition-all flex items-center gap-2 transform hover:-translate-y-0.5">
            <span class="material-symbols-outlined">add_circle</span> 
            เปิดฟอร์มรับสินค้าใหม่
        </a>
    </div>

    <!-- Stats Cards -->
    <div class="grid grid-cols-1 md:grid-cols-4 gap-6 mb-8">
        <div class="bg-white p-6 rounded-[24px]">
            <div class="flex items-center justify-between">
                <div>
                    <p class="text-xs font-bold text-gray-500 uppercase tracking-wider mb-1 flex items-center gap-1">
                        <span class="material-symbols-outlined text-[16px]">pending_actions</span> รอตรวจสอบ
                    </p>
                    <h3 class="text-3xl font-black text-gray-800" id="statPending">-</h3>
                </div>
                <div class="w-14 h-14 rounded-2xl bg-gray-100 flex items-center justify-center">
                    <span class="material-symbols-outlined text-gray-600 text-3xl">hourglass_empty</span>
                </div>
            </div>
        </div>
        
        <div class="bg-white p-6 rounded-[24px]">
            <div class="flex items-center justify-between">
                <div>
                    <p class="text-xs font-bold text-gray-800 uppercase tracking-wider mb-1 flex items-center gap-1">
                        <span class="material-symbols-outlined text-[16px]">check_circle</span> ผ่าน QC
                    </p>
                    <h3 class="text-3xl font-black text-gray-800" id="statPassed">-</h3>
                </div>
                <div class="w-14 h-14 rounded-2xl bg-gray-800 flex items-center justify-center">
                    <span class="material-symbols-outlined text-white text-3xl">verified</span>
                </div>
            </div>
        </div>
        
        <div class="bg-white p-6 rounded-[24px]">
            <div class="flex items-center justify-between">
                <div>
                    <p class="text-xs font-bold text-[#e60000] uppercase tracking-wider mb-1 flex items-center gap-1">
                        <span class="material-symbols-outlined text-[16px]">cancel</span> ไม่ผ่าน QC
                    </p>
                    <h3 class="text-3xl font-black text-gray-800" id="statRejected">-</h3>
                </div>
                <div class="w-14 h-14 rounded-2xl bg-red-50 flex items-center justify-center">
                    <span class="material-symbols-outlined text-[#e60000] text-3xl">dangerous</span>
                </div>
            </div>
        </div>
        
        <div class="bg-white p-6 rounded-[24px]">
            <div class="flex items-center justify-between">
                <div>
                    <p class="text-xs font-bold text-gray-500 uppercase tracking-wider mb-1 flex items-center gap-1">
                        <span class="material-symbols-outlined text-[16px]">inventory</span> ทั้งหมด
                    </p>
                    <h3 class="text-3xl font-black text-gray-800" id="statTotal">-</h3>
                </div>
                <div class="w-14 h-14 rounded-2xl bg-gray-100 flex items-center justify-center">
                    <span class="material-symbols-outlined text-gray-600 text-3xl">package_2</span>
                </div>
            </div>
        </div>
    </div>

    <!-- Filters -->
    <div class="bg-white p-8 rounded-[24px] mb-8">
        <div class="grid grid-cols-1 md:grid-cols-6 gap-6">
            
            <!-- Search -->
            <div class="md:col-span-1">
                <label class="text-xs font-bold text-gray-400 uppercase tracking-wider mb-2 block ml-4">ค้นหา</label>
                <div class="relative">
                    <span class="material-symbols-outlined absolute left-4 top-3.5 text-gray-400">search</span>
                    <input type="text" id="searchInput" 
                           onkeyup="handleSearch()"
                           placeholder="ชื่อสินค้า..." 
                           class="w-full bg-gray-100 border-none rounded-full pl-12 pr-6 py-3 text-sm font-medium text-gray-700 placeholder-gray-400 focus:ring-2 focus:ring-[#e60000] focus:bg-white transition-all outline-none">
                </div>
            </div>

            <!-- Seller -->
            <div>
                <label class="text-xs font-bold text-gray-400 uppercase tracking-wider mb-2 block ml-4">ร้านค้า</label>
                <div class="relative">
                    <select id="filterSeller" onchange="handleSearch()" 
                            class="w-full bg-gray-100 border-none rounded-full px-6 py-3 text-sm font-medium text-gray-700 focus:ring-2 focus:ring-[#e60000] focus:bg-white transition-all outline-none appearance-none cursor-pointer">
                        <option value="">ทั้งหมด</option>
                        <?php foreach($sellers as $s): ?>
                            <option value="<?php echo $s['id']; ?>"><?php echo htmlspecialchars($s['name']); ?></option>
                        <?php endforeach; ?>
                    </select>
                    <span class="material-symbols-outlined absolute right-4 top-3.5 text-gray-400 pointer-events-none">expand_more</span>
                </div>
            </div>

            <!-- Category Level 1 -->
            <div>
                <label class="text-xs font-bold text-gray-400 uppercase tracking-wider mb-2 block ml-4">หมวดหลัก</label>
                <div class="relative">
                    <select id="filterCatLevel1" onchange="onFilterCat1Change()" 
                            class="w-full bg-gray-100 border-none rounded-full px-6 py-3 text-sm font-medium text-gray-700 focus:ring-2 focus:ring-[#e60000] focus:bg-white transition-all outline-none appearance-none cursor-pointer">
                        <option value="">ทั้งหมด</option>
                        <?php foreach($categoriesLevel1 as $c): ?>
                            <option value="<?php echo $c['id']; ?>"><?php echo $c['name_th']; ?></option>
                        <?php endforeach; ?>
                    </select>
                    <span class="material-symbols-outlined absolute right-4 top-3.5 text-gray-400 pointer-events-none">expand_more</span>
                </div>
            </div>

            <!-- Category Level 2 -->
            <div>
                <label class="text-xs font-bold text-gray-400 uppercase tracking-wider mb-2 block ml-4">หมวดย่อย</label>
                <div class="relative">
                    <select id="filterCatLevel2" onchange="onFilterCat2Change()" disabled
                            class="w-full bg-gray-100 border-none rounded-full px-6 py-3 text-sm font-medium text-gray-700 focus:ring-2 focus:ring-[#e60000] focus:bg-white transition-all outline-none appearance-none cursor-pointer disabled:opacity-50">
                        <option value="">ทั้งหมด</option>
                    </select>
                    <span class="material-symbols-outlined absolute right-4 top-3.5 text-gray-400 pointer-events-none">expand_more</span>
                </div>
            </div>

            <!-- Brand -->
            <div>
                <label class="text-xs font-bold text-gray-400 uppercase tracking-wider mb-2 block ml-4">แบรนด์</label>
                <div class="relative">
                    <select id="filterBrand" onchange="handleSearch()" 
                            class="w-full bg-gray-100 border-none rounded-full px-6 py-3 text-sm font-medium text-gray-700 focus:ring-2 focus:ring-[#e60000] focus:bg-white transition-all outline-none appearance-none cursor-pointer">
                        <option value="">ทั้งหมด</option>
                        <?php foreach($brands as $b): ?>
                            <option value="<?php echo $b['id']; ?>"><?php echo $b['name']; ?></option>
                        <?php endforeach; ?>
                    </select>
                    <span class="material-symbols-outlined absolute right-4 top-3.5 text-gray-400 pointer-events-none">expand_more</span>
                </div>
            </div>

            <!-- Status -->
            <div>
                <label class="text-xs font-bold text-gray-400 uppercase tracking-wider mb-2 block ml-4">สถานะ QC</label>
                <div class="relative">
                    <select id="filterStatus" onchange="handleSearch()" 
                            class="w-full bg-gray-100 border-none rounded-full px-6 py-3 text-sm font-medium text-gray-700 focus:ring-2 focus:ring-[#e60000] focus:bg-white transition-all outline-none appearance-none cursor-pointer">
                        <option value="">ทั้งหมด</option>
                        <option value="pending">🟡 Pending</option>
                        <option value="passed">🟢 Passed</option>
                        <option value="rejected">🔴 Rejected</option>
                    </select>
                    <span class="material-symbols-outlined absolute right-4 top-3.5 text-gray-400 pointer-events-none">expand_more</span>
                </div>
            </div>
        </div>
    </div>

    <!-- Bulk Actions Bar -->
    <div id="bulkActionsBar" class="hidden bg-[#313131] text-white px-6 py-3 rounded-full mb-4 flex items-center justify-between">
        <div class="flex items-center gap-3">
            <span class="material-symbols-outlined">check_box</span>
            <span id="selectedCount">0</span> รายการที่เลือก
        </div>
        <div class="flex items-center gap-2">
            <button onclick="bulkChangeStatus('passed')" class="bg-[#171717] hover:bg-black px-4 py-2 rounded-full text-sm font-bold flex items-center gap-1 transition-all">
                <span class="material-symbols-outlined text-base">check_circle</span> ผ่าน QC
            </button>
            <button onclick="bulkChangeStatus('rejected')" class="bg-[#171717] hover:bg-black px-4 py-2 rounded-full text-sm font-bold flex items-center gap-1 transition-all">
                <span class="material-symbols-outlined text-base">cancel</span> ไม่ผ่าน
            </button>
            <button onclick="bulkDelete()" class="bg-[#e60000] hover:bg-red-700 px-4 py-2 rounded-full text-sm font-bold flex items-center gap-1 transition-all">
                <span class="material-symbols-outlined text-base">delete</span> ลบ
            </button>
        </div>
    </div>

    <!-- Table -->
    <div class="bg-white rounded-[24px] overflow-hidden flex flex-col min-h-[400px]">
        <div class="overflow-x-auto">
            <table class="w-full text-left border-collapse">
                <thead class="bg-gray-50/50 border-b border-gray-100">
                    <tr>
                        <th class="p-5 pl-6 w-12">
                            <input type="checkbox" id="selectAll" onchange="toggleSelectAll()" class="w-4 h-4 text-[#e60000] rounded focus:ring-0 border-gray-300 cursor-pointer">
                        </th>
                        <th class="p-5 text-xs font-extrabold text-gray-400 uppercase tracking-wider">สินค้า</th>
                        <th class="p-5 text-xs font-extrabold text-gray-400 uppercase tracking-wider">ร้านค้า</th>
                        <th class="p-5 text-xs font-extrabold text-gray-400 uppercase tracking-wider">ราคา</th>
                        <th class="p-5 text-xs font-extrabold text-gray-400 uppercase tracking-wider">สถานะ QC</th>
                        <th class="p-5 text-xs font-extrabold text-gray-400 uppercase tracking-wider">วันที่</th>
                        <th class="p-5 text-xs font-extrabold text-gray-400 uppercase tracking-wider text-right pr-8">จัดการ</th>
                    </tr>
                </thead>
                <tbody id="qcTableBody" class="divide-y divide-gray-50">
                    <tr><td colspan="7" class="p-10 text-center text-gray-400">กำลังโหลดข้อมูล...</td></tr>
                </tbody>
            </table>
        </div>
        
        <div id="paginationControls" class="p-6 border-t border-gray-100 flex justify-end gap-2 mt-auto"></div>
    </div>

    <!-- Toast -->
    <div id="toast" class="fixed bottom-8 right-8 hidden z-50">
        <div class="bg-gray-900 text-white px-5 py-3 rounded-full flex items-center gap-2 text-sm font-bold">
            <span class="material-symbols-outlined text-green-400" id="toastIcon">check_circle</span>
            <span id="toastText"></span>
        </div>
    </div>
</div>

<script>
let currentPage = 1;
let searchTimer = null;
let currentCategoryFilter = '';

// Category data for cascading filters
const categoriesLevel2 = <?= json_encode(array_map(function($c) {
    return ['id' => $c['id'], 'parent_id' => $c['parent_id'], 'name' => $c['name_th']];
}, $categoriesLevel2)) ?>;

const categoriesLevel3 = <?= json_encode(array_map(function($c) {
    return ['id' => $c['id'], 'parent_id' => $c['parent_id'], 'name' => $c['name_th']];
}, $categoriesLevel3)) ?>;

// Initial Load
document.addEventListener('DOMContentLoaded', () => {
    loadStats();
    loadItems(1);
});

function loadStats() {
    fetch('api.php?action=stats')
        .then(r => r.json())
        .then(data => {
            if (data.success) {
                document.getElementById('statPending').textContent = data.stats.pending;
                document.getElementById('statPassed').textContent = data.stats.passed;
                document.getElementById('statRejected').textContent = data.stats.rejected;
                document.getElementById('statTotal').textContent = data.stats.total;
            }
        });
}

function handleSearch() {
    clearTimeout(searchTimer);
    searchTimer = setTimeout(() => {
        currentPage = 1;
        loadItems(1);
    }, 500);
}

// Cascading category filters
function onFilterCat1Change() {
    const level1 = document.getElementById('filterCatLevel1');
    const level2 = document.getElementById('filterCatLevel2');
    const val1 = level1.value;
    
    level2.innerHTML = '<option value="">ทั้งหมด</option>';
    
    if (val1) {
        const filtered = categoriesLevel2.filter(c => c.parent_id == val1);
        filtered.forEach(c => {
            level2.innerHTML += `<option value="${c.id}">${c.name}</option>`;
        });
        level2.disabled = false;
        currentCategoryFilter = val1;
    } else {
        level2.disabled = true;
        currentCategoryFilter = '';
    }
    
    handleSearch();
}

function onFilterCat2Change() {
    const level2 = document.getElementById('filterCatLevel2');
    const val2 = level2.value;
    
    if (val2) {
        currentCategoryFilter = val2;
    } else {
        currentCategoryFilter = document.getElementById('filterCatLevel1').value || '';
    }
    
    handleSearch();
}

function loadItems(page) {
    const search = document.getElementById('searchInput').value;
    const seller = document.getElementById('filterSeller').value;
    const brand = document.getElementById('filterBrand').value;
    const status = document.getElementById('filterStatus').value;
    
    const tbody = document.getElementById('qcTableBody');
    tbody.style.opacity = '0.5';

    const params = new URLSearchParams({
        action: 'fetch',
        page: page,
        search: search,
        seller_id: seller,
        category_id: currentCategoryFilter,
        brand_id: brand,
        qc_status: status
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

let selectedIds = [];

function renderTable(items) {
    const tbody = document.getElementById('qcTableBody');
    selectedIds = [];
    updateBulkBar();
    document.getElementById('selectAll').checked = false;
    
    if (items.length === 0) {
        tbody.innerHTML = `
            <tr>
                <td colspan="7" class="p-12 text-center text-gray-400">
                    <span class="material-symbols-outlined text-4xl mb-2 text-gray-300 block">search_off</span>
                    <p class="font-medium">ไม่พบข้อมูลตามเงื่อนไข</p>
                </td>
            </tr>`;
        return;
    }

    let html = '';
    items.forEach(item => {
        let statusColor = 'bg-gray-100 text-gray-500';
        let statusIcon = 'pending';
        if(item.qc_status === 'pending') { statusColor = 'bg-gray-200 text-gray-600'; statusIcon = 'hourglass_empty'; }
        else if(item.qc_status === 'passed') { statusColor = 'bg-gray-800 text-white'; statusIcon = 'check_circle'; }
        else if(item.qc_status === 'rejected') { statusColor = 'bg-red-100 text-[#e60000]'; statusIcon = 'cancel'; }

        const unreadBadge = item.unread_count > 0 
            ? `<span class="absolute -top-1 -right-1 w-5 h-5 bg-red-500 text-white text-[10px] font-bold rounded-full flex items-center justify-center animate-pulse">${item.unread_count}</span>` 
            : '';

        html += `
        <tr class="hover:bg-gray-50/80 transition-colors group" data-id="${item.id}">
            <td class="p-5 pl-6">
                <input type="checkbox" class="row-checkbox w-4 h-4 text-[#e60000] rounded focus:ring-0 border-gray-300 cursor-pointer" value="${item.id}" onchange="toggleRowSelect(${item.id})">
            </td>
            <td class="p-5">
                <div class="flex items-center gap-4">
                    <div class="w-12 h-12 rounded-2xl bg-gray-100 overflow-hidden shrink-0 relative">
                        <img src="${item.thumb || '../../../assets/images/no-image.png'}" class="w-full h-full object-cover" onerror="this.src='../../../assets/images/no-image.png'">
                        ${item.qc_status === 'passed' ? '<span class="absolute bottom-0 right-0 w-4 h-4 bg-gray-800 text-white rounded-full flex items-center justify-center"><span class="material-symbols-outlined text-[10px]">check</span></span>' : ''}
                    </div>
                    <div>
                        <p class="text-sm font-bold text-gray-800 line-clamp-1">${item.name}</p>
                        <div class="flex items-center gap-2 mt-1">
                            <span class="text-[10px] bg-gray-100 text-gray-500 px-2 py-0.5 rounded-full font-bold uppercase tracking-wide">
                                ${item.brand_name || '-'}
                            </span>
                            <span class="text-xs text-gray-400">• ${item.category_name || '-'}</span>
                        </div>
                    </div>
                </div>
            </td>
            <td class="p-5">
                <span class="text-sm font-medium text-gray-700">${item.seller_name || '-'}</span>
            </td>
            <td class="p-5">
                <span class="text-sm font-black text-gray-900">฿${item.price_fmt}</span>
            </td>
            <td class="p-5">
                <div class="relative inline-block">
                    <select onchange="quickChangeStatus(${item.id}, this.value)" class="appearance-none px-3 py-1.5 pr-7 rounded-full text-[10px] font-black uppercase tracking-wide ${statusColor} cursor-pointer focus:outline-none focus:ring-2 focus:ring-[#e60000]">
                        <option value="pending" ${item.qc_status === 'pending' ? 'selected' : ''}>PENDING</option>
                        <option value="passed" ${item.qc_status === 'passed' ? 'selected' : ''}>PASSED</option>
                        <option value="rejected" ${item.qc_status === 'rejected' ? 'selected' : ''}>REJECTED</option>
                    </select>
                    <span class="material-symbols-outlined absolute right-1 top-1/2 -translate-y-1/2 pointer-events-none text-[12px]">expand_more</span>
                </div>
            </td>
            <td class="p-5">
                <span class="text-sm text-gray-500">${item.created_at_fmt}</span>
            </td>
            <td class="p-5 text-right pr-8">
                <div class="flex items-center justify-end gap-2">
                    <a href="form.php?id=${item.id}" class="w-9 h-9 rounded-full bg-gray-100 flex items-center justify-center text-gray-500 hover:bg-[#e60000] hover:text-white transition-all relative">
                        <span class="material-symbols-outlined text-[18px]">edit</span>
                        ${unreadBadge}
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

function toggleSelectAll() {
    const checked = document.getElementById('selectAll').checked;
    const checkboxes = document.querySelectorAll('.row-checkbox');
    selectedIds = [];
    checkboxes.forEach(cb => {
        cb.checked = checked;
        if(checked) selectedIds.push(parseInt(cb.value));
    });
    updateBulkBar();
}

function toggleRowSelect(id) {
    const idx = selectedIds.indexOf(id);
    if(idx > -1) {
        selectedIds.splice(idx, 1);
    } else {
        selectedIds.push(id);
    }
    updateBulkBar();
}

function updateBulkBar() {
    const bar = document.getElementById('bulkActionsBar');
    const countEl = document.getElementById('selectedCount');
    if(selectedIds.length > 0) {
        bar.classList.remove('hidden');
        countEl.textContent = selectedIds.length;
    } else {
        bar.classList.add('hidden');
    }
}

function bulkChangeStatus(status) {
    if(selectedIds.length === 0) return;
    if(!confirm(`ต้องการเปลี่ยนสถานะ ${selectedIds.length} รายการเป็น "${status}"?`)) return;
    
    fetch('api.php?action=bulk_status', {
        method: 'POST',
        headers: {'Content-Type': 'application/x-www-form-urlencoded'},
        body: `ids=${selectedIds.join(',')}&status=${status}`
    }).then(r => r.json()).then(d => {
        if(d.success) {
            showToast(`เปลี่ยนสถานะ ${d.count} รายการแล้ว`);
            loadStats();
            loadItems(currentPage);
        } else {
            showToast(d.message, 'error', 'text-red-400');
        }
    });
}

function bulkDelete() {
    if(selectedIds.length === 0) return;
    if(!confirm(`ยืนยันลบ ${selectedIds.length} รายการ? การกระทำนี้ไม่สามารถย้อนกลับได้`)) return;
    
    fetch('api.php?action=bulk_delete', {
        method: 'POST',
        headers: {'Content-Type': 'application/x-www-form-urlencoded'},
        body: `ids=${selectedIds.join(',')}`
    }).then(r => r.json()).then(d => {
        if(d.success) {
            showToast(`ลบ ${d.count} รายการแล้ว`);
            loadStats();
            loadItems(currentPage);
        } else {
            showToast(d.message, 'error', 'text-red-400');
        }
    });
}

function quickChangeStatus(id, status) {
    fetch('api.php?action=quick_status', {
        method: 'POST',
        headers: {'Content-Type': 'application/x-www-form-urlencoded'},
        body: `id=${id}&status=${status}`
    }).then(r => r.json()).then(d => {
        if(d.success) {
            showToast('เปลี่ยนสถานะแล้ว');
            loadStats();
            loadItems(currentPage);
        } else {
            showToast(d.message, 'error', 'text-red-400');
        }
    });
}

function showToast(text, icon = 'check_circle', iconClass = 'text-green-400') {
    const el = document.getElementById('toast');
    document.getElementById('toastText').textContent = text;
    const ico = document.getElementById('toastIcon');
    ico.textContent = icon;
    ico.className = 'material-symbols-outlined ' + iconClass;
    el.classList.remove('hidden');
    clearTimeout(window._toastTimer);
    window._toastTimer = setTimeout(() => el.classList.add('hidden'), 3000);
}

function renderPagination(pg) {
    const container = document.getElementById('paginationControls');
    let html = '';

    if (pg.total_pages > 1) {
        html += `<button onclick="loadItems(${pg.current_page - 1})" 
                 class="px-4 py-2 rounded-full text-sm font-bold transition-all ${pg.current_page > 1 ? 'bg-gray-100 text-gray-600 hover:bg-gray-200' : 'bg-gray-50 text-gray-300 cursor-not-allowed'}" 
                 ${pg.current_page <= 1 ? 'disabled' : ''}>Prev</button>`;

        let startPage = Math.max(1, pg.current_page - 2);
        let endPage = Math.min(pg.total_pages, startPage + 4);
        if (endPage - startPage < 4) startPage = Math.max(1, endPage - 4);

        for (let i = startPage; i <= endPage; i++) {
            let activeClass = i === pg.current_page 
                ? 'bg-[#e60000] text-white' 
                : 'bg-gray-100 text-gray-600 hover:bg-gray-200';
            html += `<button onclick="loadItems(${i})" class="w-9 h-9 rounded-full text-sm font-bold ml-1 transition-all ${activeClass}">${i}</button>`;
        }

        html += `<button onclick="loadItems(${pg.current_page + 1})" 
                 class="px-4 py-2 rounded-full text-sm font-bold ml-1 transition-all ${pg.current_page < pg.total_pages ? 'bg-gray-100 text-gray-600 hover:bg-gray-200' : 'bg-gray-50 text-gray-300 cursor-not-allowed'}" 
                 ${pg.current_page >= pg.total_pages ? 'disabled' : ''}>Next</button>`;
    }
    
    html += `<div class="flex items-center ml-4 text-xs font-medium text-gray-400 bg-gray-100 px-3 py-1 rounded-full">หน้า ${pg.current_page}/${pg.total_pages}</div>`;
    container.innerHTML = html;
}

function deleteItem(id) {
    if(confirm('ยืนยันการลบ QC Item นี้?')) {
        fetch('api.php?action=delete', {
            method: 'POST',
            headers: {'Content-Type': 'application/x-www-form-urlencoded'},
            body: 'id=' + id
        }).then(res => res.json()).then(data => {
            if(data.success) {
                loadStats();
                loadItems(currentPage);
            } else {
                alert(data.message);
            }
        });
    }
}
</script>

<?php require_once '../../includes/footer.php'; ?>