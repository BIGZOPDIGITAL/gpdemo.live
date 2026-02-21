<?php
// admin/modules/products/index.php
session_start();
require_once '../../../config/database.php';
require_once '../../includes/header.php';

// Check Auth
if (!isset($_SESSION['admin_logged_in'])) { header("Location: ../../login.php"); exit(); }

// ดึงข้อมูล Categories และ Brands สำหรับ Dropdown
$categories = $pdo->query("SELECT * FROM categories ORDER BY name_th ASC")->fetchAll();
$brands = $pdo->query("SELECT * FROM brands ORDER BY name ASC")->fetchAll();

// ============================================================
// BUILD CATEGORY TREE (3 Levels) for Dropdown
// ============================================================
function buildCategoryTreeForDropdown($categories) {
    $options = [];
    
    // Level 1 (parent_id IS NULL or 0 or '')
    foreach ($categories as $cat1) {
        if (!empty($cat1['parent_id'])) continue;
        
        $options[] = [
            'id' => $cat1['id'],
            'name' => $cat1['name_th'],
            'level' => 1,
            'icon' => $cat1['icon_class'] ?? 'folder'
        ];
        
        // Level 2 (children of Level 1)
        foreach ($categories as $cat2) {
            if ($cat2['parent_id'] != $cat1['id']) continue;
            
            $options[] = [
                'id' => $cat2['id'],
                'name' => '├─ ' . $cat2['name_th'],
                'level' => 2,
                'icon' => $cat2['icon_class'] ?? 'folder'
            ];
            
            // Level 3 (children of Level 2)
            foreach ($categories as $cat3) {
                if ($cat3['parent_id'] != $cat2['id']) continue;
                
                $options[] = [
                    'id' => $cat3['id'],
                    'name' => '│  └─ ' . $cat3['name_th'],
                    'level' => 3,
                    'icon' => $cat3['icon_class'] ?? 'folder'
                ];
            }
        }
    }
    
    return $options;
}

$categoryOptions = buildCategoryTreeForDropdown($categories);
?>

<div class="p-6 bg-[#f8fafc] min-h-screen">
    
    <div class="flex justify-between items-center mb-8">
        <div>
            <h1 class="text-2xl font-black text-gray-800 tracking-tight">จัดการสินค้า (Products)</h1>
            <p class="text-sm text-gray-500 font-medium mt-1">รายการสินค้าทั้งหมดในระบบ</p>
        </div>
        <div class="flex items-center gap-3">
            <button onclick="exportProducts()" class="bg-gray-100 hover:bg-gray-200 text-gray-700 px-5 py-3 rounded-full font-bold transition-all flex items-center gap-2">
                <span class="material-symbols-outlined text-lg">download</span> Export
            </button>
            <a href="form.php" class="bg-[#e60000] hover:bg-[#cc0000] text-white px-6 py-3 rounded-full font-bold transition-all flex items-center gap-2 transform hover:-translate-y-0.5">
                <span class="material-symbols-outlined">add</span> เพิ่มสินค้าใหม่
            </a>
        </div>
    </div>

    <div class="bg-white p-8 rounded-[24px] mb-8">
        <div class="grid grid-cols-1 md:grid-cols-4 gap-6">
            
            <div class="md:col-span-1">
                <label class="text-xs font-bold text-gray-400 uppercase tracking-wider mb-2 block ml-4">ค้นหา</label>
                <div class="relative">
                    <span class="material-symbols-outlined absolute left-4 top-3.5 text-gray-400">search</span>
                    <input type="text" id="searchInput" 
                           onkeyup="handleSearch()"
                           placeholder="ชื่อสินค้า, รหัส..." 
                           class="w-full bg-gray-100 border-none rounded-full pl-12 pr-6 py-3 text-sm font-medium text-gray-700 placeholder-gray-400 focus:ring-2 focus:ring-[#e60000] focus:bg-white transition-all outline-none">
                </div>
            </div>

            <div>
                <label class="text-xs font-bold text-gray-400 uppercase tracking-wider mb-2 block ml-4">หมวดหมู่</label>
                <div class="relative">
                    <select id="filterCategory" onchange="handleSearch()" 
                            class="w-full bg-gray-100 border-none rounded-full px-6 py-3 text-sm font-medium text-gray-700 focus:ring-2 focus:ring-[#e60000] focus:bg-white transition-all outline-none appearance-none cursor-pointer">
                        <option value="">ทุกหมวดหมู่</option>
                        <?php foreach($categoryOptions as $opt): 
                            $fontWeight = $opt['level'] == 1 ? 'font-weight:700;' : '';
                            $color = $opt['level'] == 1 ? 'color:#1e293b;' : ($opt['level'] == 2 ? 'color:#475569;' : 'color:#94a3b8;');
                        ?>
                            <option value="<?php echo $opt['id']; ?>" style="<?php echo $fontWeight . $color; ?>"><?php echo $opt['name']; ?></option>
                        <?php endforeach; ?>
                    </select>
                    <span class="material-symbols-outlined absolute right-4 top-3.5 text-gray-400 pointer-events-none">expand_more</span>
                </div>
            </div>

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

            <div>
                <label class="text-xs font-bold text-gray-400 uppercase tracking-wider mb-2 block ml-4">สถานะ</label>
                <div class="relative">
                    <select id="filterStatus" onchange="handleSearch()" 
                            class="w-full bg-gray-100 border-none rounded-full px-6 py-3 text-sm font-medium text-gray-700 focus:ring-2 focus:ring-[#e60000] focus:bg-white transition-all outline-none appearance-none cursor-pointer">
                        <option value="">ทั้งหมด</option>
                        <option value="active">Active (ขายอยู่)</option>
                        <option value="sold">Sold (ขายแล้ว)</option>
                        <option value="hidden">Hidden (ซ่อน)</option>
                    </select>
                    <span class="material-symbols-outlined absolute right-4 top-3.5 text-gray-400 pointer-events-none">expand_more</span>
                </div>
            </div>
        </div>
    </div>

    <!-- Bulk Actions Bar -->
    <div id="bulkActionsBar" class="hidden bg-[#313131] text-white p-4 rounded-full mb-4 flex items-center justify-between animate-slideIn">
        <div class="flex items-center gap-3">
            <span class="material-symbols-outlined">checklist</span>
            <span class="font-bold">เลือก <span id="selectedCount">0</span> รายการ</span>
        </div>
        <div class="flex items-center gap-2">
            <button onclick="bulkChangeStatus('active')" class="px-4 py-2 bg-gray-700 hover:bg-gray-600 rounded-full text-sm font-bold transition-all flex items-center gap-1">
                <span class="material-symbols-outlined text-sm">visibility</span> วางขาย
            </button>
            <button onclick="bulkChangeStatus('hidden')" class="px-4 py-2 bg-gray-700 hover:bg-gray-600 rounded-full text-sm font-bold transition-all flex items-center gap-1">
                <span class="material-symbols-outlined text-sm">visibility_off</span> ซ่อน
            </button>
            <button onclick="bulkChangeStatus('sold')" class="px-4 py-2 bg-gray-700 hover:bg-gray-600 rounded-full text-sm font-bold transition-all flex items-center gap-1">
                <span class="material-symbols-outlined text-sm">sell</span> ขายแล้ว
            </button>
            <button onclick="bulkDelete()" class="px-4 py-2 bg-[#e60000] hover:bg-red-700 rounded-full text-sm font-bold transition-all flex items-center gap-1">
                <span class="material-symbols-outlined text-sm">delete</span> ลบ
            </button>
            <button onclick="clearSelection()" class="ml-2 w-9 h-9 bg-gray-700 hover:bg-gray-600 rounded-full flex items-center justify-center transition-all">
                <span class="material-symbols-outlined text-sm">close</span>
            </button>
        </div>
    </div>

    <div class="bg-white rounded-[24px] overflow-hidden flex flex-col min-h-[400px]">
        <div class="overflow-x-auto">
            <table class="w-full text-left border-collapse">
                <thead class="bg-gray-50/50 border-b border-gray-100">
                    <tr>
                        <th class="p-5 text-xs font-extrabold text-gray-400 uppercase tracking-wider pl-4 w-12">
                            <input type="checkbox" id="selectAllCheckbox" onchange="toggleSelectAll(this)" class="w-4 h-4 text-[#e60000] rounded focus:ring-0 border-gray-300 cursor-pointer">
                        </th>
                        <th class="p-5 text-xs font-extrabold text-gray-400 uppercase tracking-wider">สินค้า</th>
                        <th class="p-5 text-xs font-extrabold text-gray-400 uppercase tracking-wider">ราคา</th>
                        <th class="p-5 text-xs font-extrabold text-gray-400 uppercase tracking-wider">Stock</th>
                        <th class="p-5 text-xs font-extrabold text-gray-400 uppercase tracking-wider">ยอดวิว</th>
                        <th class="p-5 text-xs font-extrabold text-gray-400 uppercase tracking-wider">แนะนำ</th>
                        <th class="p-5 text-xs font-extrabold text-gray-400 uppercase tracking-wider">สถานะ</th>
                        <th class="p-5 text-xs font-extrabold text-gray-400 uppercase tracking-wider text-right pr-8">จัดการ</th>
                    </tr>
                </thead>
                <tbody id="productTableBody" class="divide-y divide-gray-50">
                    <tr><td colspan="8" class="p-10 text-center text-gray-400">กำลังโหลดข้อมูล...</td></tr>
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

// Initial Load
document.addEventListener('DOMContentLoaded', () => {
    loadProducts(1);
});

function handleSearch() {
    clearTimeout(searchTimer);
    searchTimer = setTimeout(() => {
        currentPage = 1;
        loadProducts(1);
    }, 500);
}

function loadProducts(page) {
    const search = document.getElementById('searchInput').value;
    const category = document.getElementById('filterCategory').value;
    const brand = document.getElementById('filterBrand').value;
    const status = document.getElementById('filterStatus').value;
    
    const tbody = document.getElementById('productTableBody');
    tbody.style.opacity = '0.5';

    const params = new URLSearchParams({
        action: 'fetch',
        page: page,
        search: search,
        category_id: category,
        brand_id: brand,
        status: status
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

function renderTable(products) {
    const tbody = document.getElementById('productTableBody');
    document.getElementById('selectAllCheckbox').checked = false;
    updateBulkActionsBar();
    
    if (products.length === 0) {
        tbody.innerHTML = `
            <tr>
                <td colspan="8" class="p-12 text-center text-gray-400">
                    <span class="material-symbols-outlined text-4xl mb-2 text-gray-300 block">search_off</span>
                    <p class="font-medium mt-2">ไม่พบสินค้าตามเงื่อนไข</p>
                </td>
            </tr>`;
        return;
    }

    let html = '';
    products.forEach(p => {
        let statusColor = 'bg-gray-100 text-gray-500';
        if(p.status === 'active') statusColor = 'bg-gray-100 text-gray-700';
        else if(p.status === 'sold') statusColor = 'bg-gray-100 text-gray-400 line-through';
        else if(p.status === 'hidden') statusColor = 'bg-gray-100 text-gray-400';

        let originalPriceHtml = p.original_price ? `<span class="text-xs text-gray-400 line-through">฿${p.original_price_fmt}</span>` : '';
        
        // Condition badge (now shown under product name)
        let conditionBadge = p.condition_type === 'new' 
            ? `<span class="font-bold text-emerald-600 bg-emerald-50 px-2 py-0.5 rounded-full text-[9px]">NEW</span>` 
            : `<span class="font-bold text-gray-500 bg-gray-100 px-2 py-0.5 rounded-full text-[9px]">USED ${p.condition_percent}%</span>`;

        // Stock badge with low stock alert
        const stock = p.stock ?? 1;
        let stockBadge = '';
        if (stock <= 0) {
            stockBadge = `<span class="px-3 py-1 rounded-full text-[10px] font-bold bg-gray-100 text-gray-500">หมด</span>`;
        } else if (stock <= 3) {
            stockBadge = `<span class="px-3 py-1 rounded-full text-[10px] font-bold bg-gray-100 text-gray-600">${stock} ใกล้หมด</span>`;
        } else {
            stockBadge = `<span class="px-3 py-1 rounded-full text-[10px] font-bold bg-gray-100 text-gray-600">${stock}</span>`;
        }

        html += `
        <tr class="hover:bg-gray-50/80 transition-colors group" data-id="${p.id}">
            <td class="p-5 pl-4">
                <input type="checkbox" class="product-checkbox w-4 h-4 text-[#e60000] rounded focus:ring-0 border-gray-300 cursor-pointer" value="${p.id}" onchange="updateBulkActionsBar()">
            </td>
            <td class="p-5">
                <div class="flex items-center gap-4">
                    <a href="../../../product-detail.php?id=${p.id}" target="_blank" class="w-12 h-12 rounded-2xl bg-gray-100 overflow-hidden shrink-0 hover:ring-2 hover:ring-[#e60000] transition-all">
                        <img src="${p.thumb}" class="w-full h-full object-cover" onerror="this.src='../../../assets/images/no-image.png'">
                    </a>
                    <div class="min-w-0">
                        <a href="../../../product-detail.php?id=${p.id}" target="_blank" class="text-sm font-bold text-gray-800 line-clamp-1 hover:text-[#e60000] hover:underline flex items-center gap-1">
                            ${escapeHtml(p.name)}
                            <span class="material-symbols-outlined text-xs text-gray-400">open_in_new</span>
                        </a>
                        <div class="flex items-center gap-2 mt-1 flex-wrap">
                            ${conditionBadge}
                            <span class="text-[10px] bg-gray-100 text-gray-500 px-2 py-0.5 rounded-full font-bold uppercase tracking-wide">
                                ${escapeHtml(p.brand_name || '-')}
                            </span>
                            <span class="text-[10px] text-gray-400 truncate max-w-[100px]">${escapeHtml(p.category_name || '-')}</span>
                        </div>
                    </div>
                </div>
            </td>
            <td class="p-5">
                <div class="flex flex-col cursor-pointer group/price" onclick="openQuickEdit(${p.id}, 'price', ${p.price})">
                    ${originalPriceHtml}
                    <span class="text-sm font-black text-gray-900 group-hover/price:text-[#e60000] transition-colors">฿${p.price_fmt}</span>
                    <span class="text-[10px] text-gray-400 opacity-0 group-hover/price:opacity-100 transition-opacity">คลิกแก้ไข</span>
                </div>
            </td>
            <td class="p-5">${stockBadge}</td>
            <td class="p-5">
                <div class="flex items-center gap-1.5 text-gray-600">
                    <span class="material-symbols-outlined text-base text-gray-400">visibility</span>
                    <span class="text-sm font-bold">${p.view_count_fmt}</span>
                </div>
            </td>
            <td class="p-5">
                <button onclick="toggleRecommend(${p.id}, this)" 
                        class="recommend-toggle-btn px-3 py-1.5 rounded-full text-xs font-bold transition-all flex items-center gap-1.5 ${p.is_recommended ? 'bg-[#e60000] text-white' : 'bg-gray-100 text-gray-600 hover:bg-gray-200'}">
                    <span class="material-symbols-outlined text-sm" style="${p.is_recommended ? 'font-variation-settings:\'FILL\' 1' : ''}">recommend</span>
                    ${p.is_recommended ? 'แนะนำ' : '-'}
                </button>
            </td>
            <td class="p-5">
                <select onchange="quickChangeStatus(${p.id}, this.value)" class="px-3 py-1 rounded-full text-[10px] font-black uppercase tracking-wide ${statusColor} border-none cursor-pointer focus:ring-2 focus:ring-[#e60000]">
                    <option value="active" ${p.status === 'active' ? 'selected' : ''}>ACTIVE</option>
                    <option value="sold" ${p.status === 'sold' ? 'selected' : ''}>SOLD</option>
                    <option value="hidden" ${p.status === 'hidden' ? 'selected' : ''}>HIDDEN</option>
                </select>
            </td>
            <td class="p-5 text-right pr-8">
                <div class="flex items-center justify-end gap-2">
                    <button onclick="duplicateProduct(${p.id})" title="คัดลอกสินค้า" class="w-9 h-9 rounded-full bg-gray-100 flex items-center justify-center text-gray-500 hover:bg-gray-800 hover:text-white transition-all">
                        <span class="material-symbols-outlined text-[18px]">content_copy</span>
                    </button>
                    <a href="form.php?id=${p.id}" class="w-9 h-9 rounded-full bg-gray-100 flex items-center justify-center text-gray-500 hover:bg-[#e60000] hover:text-white transition-all">
                        <span class="material-symbols-outlined text-[18px]">edit</span>
                    </a>
                    <button onclick="deleteItem(${p.id})" class="w-9 h-9 rounded-full bg-gray-100 flex items-center justify-center text-gray-500 hover:bg-[#e60000] hover:text-white transition-all">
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

    if (pg.total_pages > 1) {
        html += `<button onclick="loadProducts(${pg.current_page - 1})" 
                 class="px-4 py-2 rounded-full text-sm font-bold transition-all ${pg.current_page > 1 ? 'bg-gray-100 text-gray-700 hover:bg-gray-200' : 'bg-gray-50 text-gray-300 cursor-not-allowed'}" 
                 ${pg.current_page <= 1 ? 'disabled' : ''}>Prev</button>`;

        let startPage = Math.max(1, pg.current_page - 2);
        let endPage = Math.min(pg.total_pages, startPage + 4);
        if (endPage - startPage < 4) startPage = Math.max(1, endPage - 4);

        for (let i = startPage; i <= endPage; i++) {
            let activeClass = i === pg.current_page 
                ? 'bg-[#e60000] text-white' 
                : 'bg-gray-100 text-gray-600 hover:bg-gray-200';
            html += `<button onclick="loadProducts(${i})" class="w-9 h-9 rounded-full text-sm font-bold ml-1 transition-all ${activeClass}">${i}</button>`;
        }

        html += `<button onclick="loadProducts(${pg.current_page + 1})" 
                 class="px-4 py-2 rounded-full text-sm font-bold ml-1 transition-all ${pg.current_page < pg.total_pages ? 'bg-gray-100 text-gray-700 hover:bg-gray-200' : 'bg-gray-50 text-gray-300 cursor-not-allowed'}" 
                 ${pg.current_page >= pg.total_pages ? 'disabled' : ''}>Next</button>`;
    }
    
    html += `<div class="flex items-center ml-4 text-xs font-medium text-gray-500 bg-gray-100 px-3 py-1 rounded-full">หน้า ${pg.current_page}/${pg.total_pages}</div>`;
    container.innerHTML = html;
}

// Toggle Recommend Status
function toggleRecommend(productId, btnElement) {
    if (!confirm('ต้องการเปลี่ยนสถานะสินค้าแนะนำหรือไม่?')) return;
    
    btnElement.disabled = true;
    btnElement.style.opacity = '0.5';
    
    fetch('api.php?action=toggle_recommend', {
        method: 'POST',
        headers: { 'Content-Type': 'application/json' },
        body: JSON.stringify({ product_id: productId })
    })
    .then(r => r.json())
    .then(data => {
        if (data.success) {
            const icon = btnElement.querySelector('.material-symbols-outlined');
            
            if (data.is_recommended) {
                btnElement.classList.remove('bg-gray-100', 'text-gray-600', 'hover:bg-gray-200');
                btnElement.classList.add('bg-[#e60000]', 'text-white');
                btnElement.innerHTML = `<span class="material-symbols-outlined text-sm" style="font-variation-settings:'FILL' 1">recommend</span> แนะนำ`;
            } else {
                btnElement.classList.remove('bg-[#e60000]', 'text-white');
                btnElement.classList.add('bg-gray-100', 'text-gray-600', 'hover:bg-gray-200');
                btnElement.innerHTML = `<span class="material-symbols-outlined text-sm">recommend</span> ไม่แนะนำ`;
            }
            
            // Show toast notification
            const toast = document.createElement('div');
            toast.className = 'fixed bottom-5 right-5 bg-gray-900 text-white px-5 py-3 rounded-full shadow-lg z-50 text-sm font-bold';
            toast.textContent = data.message;
            document.body.appendChild(toast);
            setTimeout(() => toast.remove(), 3000);
        } else {
            alert('เกิดข้อผิดพลาด: ' + data.message);
        }
        btnElement.disabled = false;
        btnElement.style.opacity = '1';
    })
    .catch(err => {
        console.error(err);
        alert('เกิดข้อผิดพลาด');
        btnElement.disabled = false;
        btnElement.style.opacity = '1';
    });
}

function deleteItem(id) {
    if(confirm('ยืนยันการลบสินค้า?')) {
        fetch('api.php?action=delete', {
            method: 'POST',
            headers: {'Content-Type': 'application/x-www-form-urlencoded'},
            body: 'id=' + id
        }).then(res => res.json()).then(data => {
            if(data.success) loadProducts(currentPage);
            else alert(data.message);
        });
    }
}

// ============================================
// BULK ACTIONS
// ============================================
function toggleSelectAll(checkbox) {
    document.querySelectorAll('.product-checkbox').forEach(cb => cb.checked = checkbox.checked);
    updateBulkActionsBar();
}

function updateBulkActionsBar() {
    const selected = document.querySelectorAll('.product-checkbox:checked');
    const bar = document.getElementById('bulkActionsBar');
    const count = document.getElementById('selectedCount');
    
    if (selected.length > 0) {
        bar.classList.remove('hidden');
        count.textContent = selected.length;
    } else {
        bar.classList.add('hidden');
    }
}

function getSelectedIds() {
    return Array.from(document.querySelectorAll('.product-checkbox:checked')).map(cb => cb.value);
}

function clearSelection() {
    document.querySelectorAll('.product-checkbox').forEach(cb => cb.checked = false);
    document.getElementById('selectAllCheckbox').checked = false;
    updateBulkActionsBar();
}

function bulkChangeStatus(status) {
    const ids = getSelectedIds();
    if (!ids.length) return;
    
    const statusText = {active: 'วางขาย', hidden: 'ซ่อน', sold: 'ขายแล้ว'};
    if (!confirm(`เปลี่ยนสถานะ ${ids.length} รายการเป็น "${statusText[status]}"?`)) return;
    
    fetch('api.php?action=bulk_status', {
        method: 'POST',
        headers: {'Content-Type': 'application/json'},
        body: JSON.stringify({ ids, status })
    }).then(r => r.json()).then(data => {
        if (data.success) {
            showToast(`อัพเดท ${data.updated} รายการแล้ว`);
            clearSelection();
            loadProducts(currentPage);
        } else {
            alert('Error: ' + data.message);
        }
    });
}

function bulkDelete() {
    const ids = getSelectedIds();
    if (!ids.length) return;
    
    if (!confirm(`ยืนยันลบสินค้า ${ids.length} รายการ?\n\nการกระทำนี้ไม่สามารถย้อนกลับได้!`)) return;
    
    fetch('api.php?action=bulk_delete', {
        method: 'POST',
        headers: {'Content-Type': 'application/json'},
        body: JSON.stringify({ ids })
    }).then(r => r.json()).then(data => {
        if (data.success) {
            showToast(`ลบ ${data.deleted} รายการแล้ว`);
            clearSelection();
            loadProducts(currentPage);
        } else {
            alert('Error: ' + data.message);
        }
    });
}

// ============================================
// QUICK EDIT
// ============================================
function quickChangeStatus(productId, newStatus) {
    fetch('api.php?action=quick_status', {
        method: 'POST',
        headers: {'Content-Type': 'application/json'},
        body: JSON.stringify({ product_id: productId, status: newStatus })
    }).then(r => r.json()).then(data => {
        if (data.success) {
            showToast('อัพเดทสถานะแล้ว');
        } else {
            alert('Error: ' + data.message);
            loadProducts(currentPage);
        }
    });
}

function openQuickEdit(productId, field, currentValue) {
    const newValue = prompt(`แก้ไข${field === 'price' ? 'ราคา' : field}:`, currentValue);
    if (newValue === null || newValue === '' || newValue == currentValue) return;
    
    fetch('api.php?action=quick_edit', {
        method: 'POST',
        headers: {'Content-Type': 'application/json'},
        body: JSON.stringify({ product_id: productId, field, value: newValue })
    }).then(r => r.json()).then(data => {
        if (data.success) {
            showToast('อัพเดทแล้ว');
            loadProducts(currentPage);
        } else {
            alert('Error: ' + data.message);
        }
    });
}

// ============================================
// DUPLICATE PRODUCT
// ============================================
function duplicateProduct(productId) {
    if (!confirm('คัดลอกสินค้านี้เป็นรายการใหม่?')) return;
    
    fetch('api.php?action=duplicate', {
        method: 'POST',
        headers: {'Content-Type': 'application/json'},
        body: JSON.stringify({ product_id: productId })
    }).then(r => r.json()).then(data => {
        if (data.success) {
            showToast('คัดลอกสำเร็จ!');
            window.location.href = 'form.php?id=' + data.new_id;
        } else {
            alert('Error: ' + data.message);
        }
    });
}

// ============================================
// EXPORT
// ============================================
function exportProducts() {
    const search = document.getElementById('searchInput').value;
    const category = document.getElementById('filterCategory').value;
    const brand = document.getElementById('filterBrand').value;
    const status = document.getElementById('filterStatus').value;
    
    const params = new URLSearchParams({ action: 'export', search, category_id: category, brand_id: brand, status });
    window.location.href = `api.php?${params}`;
}

// ============================================
// TOAST
// ============================================
function showToast(msg) {
    const toast = document.createElement('div');
    toast.className = 'fixed bottom-5 right-5 bg-gray-900 text-white px-5 py-3 rounded-full shadow-lg z-50 text-sm font-bold flex items-center gap-2';
    toast.innerHTML = '<span class="material-symbols-outlined text-lg">check_circle</span>' + msg;
    document.body.appendChild(toast);
    setTimeout(() => toast.remove(), 3000);
}
</script>

<?php require_once '../../includes/footer.php'; ?>