<?php
// admin/modules/articles/index.php
$page_title = 'บทความ (Articles)';
require_once '../../includes/header.php';

if (!isset($_SESSION['admin_logged_in'])) {
    header("Location: ../../login.php"); 
    exit();
}

// Stats
$stats = [
    'total' => $pdo->query("SELECT COUNT(*) FROM articles")->fetchColumn(),
    'published' => $pdo->query("SELECT COUNT(*) FROM articles WHERE status = 'active'")->fetchColumn(),
    'draft' => $pdo->query("SELECT COUNT(*) FROM articles WHERE status = 'hidden'")->fetchColumn(),
    'views' => $pdo->query("SELECT COALESCE(SUM(view_count), 0) FROM articles")->fetchColumn(),
];
?>

<div class="p-6 md:p-8 bg-[#f8fafc] min-h-screen font-sans">
    
    <!-- Header -->
    <div class="flex flex-col md:flex-row justify-between items-start md:items-center gap-4 mb-6">
        <div>
            <h1 class="text-2xl font-black text-gray-800 tracking-tight flex items-center gap-2">
                <span class="material-symbols-outlined text-gray-400">article</span>
                บทความ (Articles)
            </h1>
            <p class="text-sm text-gray-500 font-medium mt-1">จัดการบทความและเนื้อหาทั้งหมด</p>
        </div>
        <a href="form.php" class="bg-[#e60000] hover:bg-red-700 text-white px-5 py-2.5 rounded-full font-bold text-sm flex items-center gap-2 transition-all">
            <span class="material-symbols-outlined text-lg">add</span> เพิ่มบทความใหม่
        </a>
    </div>

    <!-- Stats Cards -->
    <div class="grid grid-cols-2 md:grid-cols-4 gap-4 mb-6">
        <div class="bg-white rounded-2xl p-5 cursor-pointer hover:ring-2 hover:ring-[#e60000] transition-all stat-card" data-filter="all" onclick="filterByStatus('')">
            <p class="text-xs font-bold text-gray-400 uppercase">ทั้งหมด</p>
            <p class="text-2xl font-black text-gray-800 mt-1"><?= number_format($stats['total']) ?></p>
        </div>
        <div class="bg-white rounded-2xl p-5 cursor-pointer hover:ring-2 hover:ring-[#e60000] transition-all stat-card" data-filter="active" onclick="filterByStatus('active')">
            <p class="text-xs font-bold text-gray-400 uppercase">Published</p>
            <p class="text-2xl font-black text-emerald-600 mt-1"><?= number_format($stats['published']) ?></p>
        </div>
        <div class="bg-white rounded-2xl p-5 cursor-pointer hover:ring-2 hover:ring-[#e60000] transition-all stat-card" data-filter="hidden" onclick="filterByStatus('hidden')">
            <p class="text-xs font-bold text-gray-400 uppercase">Draft</p>
            <p class="text-2xl font-black text-gray-400 mt-1"><?= number_format($stats['draft']) ?></p>
        </div>
        <div class="bg-white rounded-2xl p-5">
            <p class="text-xs font-bold text-gray-400 uppercase">Views รวม</p>
            <p class="text-2xl font-black text-blue-600 mt-1"><?= number_format($stats['views']) ?></p>
        </div>
    </div>

    <!-- Filters -->
    <div class="bg-white rounded-2xl p-5 mb-6">
        <div class="grid grid-cols-1 md:grid-cols-4 gap-4">
            <div class="md:col-span-2">
                <label class="text-xs font-bold text-gray-400 uppercase mb-2 block ml-4">ค้นหา</label>
                <div class="relative">
                    <span class="material-symbols-outlined absolute left-4 top-1/2 -translate-y-1/2 text-gray-400">search</span>
                    <input type="text" id="searchInput" placeholder="ชื่อบทความ, สรุปย่อ..."
                           class="w-full bg-gray-100 rounded-full pl-12 pr-4 py-3 text-sm outline-none focus:ring-2 focus:ring-[#e60000]"
                           oninput="handleSearch()">
                </div>
            </div>
            <div>
                <label class="text-xs font-bold text-gray-400 uppercase mb-2 block ml-4">หมวดหมู่</label>
                <select id="filterCategory" onchange="handleSearch()" class="w-full bg-gray-100 rounded-full px-4 py-3 text-sm outline-none">
                    <option value="">ทั้งหมด</option>
                    <option value="Tip & Trick">Tip & Trick</option>
                    <option value="Review">Review</option>
                    <option value="Knowledge">Knowledge</option>
                    <option value="News">News</option>
                </select>
            </div>
            <div>
                <label class="text-xs font-bold text-gray-400 uppercase mb-2 block ml-4">สถานะ</label>
                <select id="filterStatus" onchange="handleSearch()" class="w-full bg-gray-100 rounded-full px-4 py-3 text-sm outline-none">
                    <option value="">ทั้งหมด</option>
                    <option value="active">Published</option>
                    <option value="hidden">Draft</option>
                </select>
            </div>
        </div>
    </div>

    <!-- Bulk Actions Bar -->
    <div id="bulkActionsBar" class="hidden bg-[#313131] text-white rounded-full px-6 py-3 mb-4 flex items-center justify-between">
        <div class="flex items-center gap-3">
            <span class="text-sm">เลือก <strong id="selectedCount">0</strong> รายการ</span>
        </div>
        <div class="flex gap-2">
            <button onclick="bulkUpdateStatus('active')" class="px-4 py-2 bg-[#171717] hover:bg-black rounded-full text-sm font-bold transition-all">Publish</button>
            <button onclick="bulkUpdateStatus('hidden')" class="px-4 py-2 bg-[#171717] hover:bg-black rounded-full text-sm font-bold transition-all">Unpublish</button>
            <button onclick="bulkDelete()" class="px-4 py-2 bg-[#e60000] hover:bg-red-700 rounded-full text-sm font-bold transition-all">ลบ</button>
            <button onclick="clearSelection()" class="w-9 h-9 bg-gray-700 hover:bg-gray-600 rounded-full flex items-center justify-center">
                <span class="material-symbols-outlined text-sm">close</span>
            </button>
        </div>
    </div>

    <!-- Table -->
    <div class="bg-white rounded-2xl overflow-hidden">
        <div class="overflow-x-auto">
            <table class="w-full text-left border-collapse">
                <thead class="bg-gray-50/50 border-b border-gray-100">
                    <tr>
                        <th class="p-4 pl-5 w-10">
                            <input type="checkbox" id="selectAll" onchange="toggleSelectAll(this)" class="w-4 h-4 rounded accent-[#e60000] cursor-pointer">
                        </th>
                        <th class="p-4 text-xs font-bold text-gray-400 uppercase">บทความ</th>
                        <th class="p-4 text-xs font-bold text-gray-400 uppercase">หมวดหมู่</th>
                        <th class="p-4 text-xs font-bold text-gray-400 uppercase">Views</th>
                        <th class="p-4 text-xs font-bold text-gray-400 uppercase">วันที่</th>
                        <th class="p-4 text-xs font-bold text-gray-400 uppercase">สถานะ</th>
                        <th class="p-4 text-xs font-bold text-gray-400 uppercase text-right pr-5">จัดการ</th>
                    </tr>
                </thead>
                <tbody id="articleTableBody">
                    <tr><td colspan="7" class="p-10 text-center text-gray-400">กำลังโหลดข้อมูล...</td></tr>
                </tbody>
            </table>
        </div>
        <div id="paginationControls" class="p-4 border-t border-gray-100 flex justify-end gap-2"></div>
    </div>
</div>

<!-- Toast -->
<div id="toast" class="fixed bottom-6 right-6 bg-gray-800 text-white px-5 py-3 rounded-full font-medium transform translate-y-20 opacity-0 transition-all z-50"></div>

<script>
let currentPage = 1;
let searchTimer = null;
let selectedIds = [];

// Security: Escape HTML to prevent XSS
function escapeHtml(str) {
    if (str === null || str === undefined) return '';
    const div = document.createElement('div');
    div.textContent = str;
    return div.innerHTML;
}

document.addEventListener('DOMContentLoaded', () => loadArticles(1));

function filterByStatus(status) {
    document.getElementById('filterStatus').value = status;
    document.querySelectorAll('.stat-card').forEach(c => c.classList.remove('ring-2', 'ring-[#e60000]'));
    if (status) {
        document.querySelector(`.stat-card[data-filter="${status}"]`)?.classList.add('ring-2', 'ring-[#e60000]');
    } else {
        document.querySelector('.stat-card[data-filter="all"]')?.classList.add('ring-2', 'ring-[#e60000]');
    }
    handleSearch();
}

function handleSearch() {
    clearTimeout(searchTimer);
    searchTimer = setTimeout(() => { currentPage = 1; loadArticles(1); }, 400);
}

function loadArticles(page) {
    const search = document.getElementById('searchInput').value;
    const category = document.getElementById('filterCategory').value;
    const status = document.getElementById('filterStatus').value;
    const tbody = document.getElementById('articleTableBody');
    tbody.style.opacity = '0.5';

    const params = new URLSearchParams({ action: 'fetch', page, search, category, status });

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

const CATEGORY_COLORS = {
    'Tip & Trick' : 'bg-gray-100 text-gray-600',
    'Review'      : 'bg-gray-100 text-gray-600',
    'Knowledge'   : 'bg-gray-100 text-gray-600',
    'News'        : 'bg-gray-100 text-gray-600',
};

function renderTable(articles) {
    const tbody = document.getElementById('articleTableBody');

    if (!articles.length) {
        tbody.innerHTML = `
            <tr><td colspan="7" class="p-12 text-center text-gray-400">
                <span class="material-symbols-outlined text-4xl block mb-2 text-gray-200">article</span>
                <p class="font-medium">ไม่พบบทความ</p>
                <a href="form.php" class="text-[#e60000] font-bold text-sm hover:underline mt-2 inline-block">+ เพิ่มบทความใหม่</a>
            </td></tr>`;
        return;
    }

    let html = '';
    articles.forEach(a => {
        const catColor = CATEGORY_COLORS[a.category] || 'bg-gray-100 text-gray-500';
        const statusHtml = a.status === 'active'
            ? `<span class="bg-gray-100 text-gray-600 px-3 py-1 rounded-full text-xs font-bold">Published</span>`
            : `<span class="bg-gray-100 text-gray-400 px-3 py-1 rounded-full text-xs font-bold">Draft</span>`;

        const thumbHtml = a.cover_thumb
            ? `<img src="${a.cover_thumb}" class="w-full h-full object-cover" onerror="this.parentElement.innerHTML='<span class=\\'material-symbols-outlined text-gray-300 text-xl\\'>image</span>'">`
            : `<span class="material-symbols-outlined text-gray-300 text-xl">image</span>`;

        html += `
        <tr class="hover:bg-gray-50/80 transition-colors group border-b border-gray-50">
            <td class="p-4 pl-5">
                <input type="checkbox" class="row-cb w-4 h-4 rounded accent-[#e60000] cursor-pointer" value="${a.id}" onchange="updateBulkBar()">
            </td>
            <td class="p-4">
                <div class="flex items-center gap-3">
                    <div class="w-14 h-10 rounded-xl bg-gray-100 overflow-hidden shrink-0 flex items-center justify-center">
                        ${thumbHtml}
                    </div>
                    <div class="min-w-0">
                        <a href="form.php?id=${a.id}" class="text-sm font-bold text-gray-800 hover:text-[#e60000] line-clamp-1 transition-colors">${escapeHtml(a.title)}</a>
                        <p class="text-xs text-gray-400 mt-0.5 line-clamp-1">${escapeHtml(a.excerpt || '-')}</p>
                    </div>
                </div>
            </td>
            <td class="p-4">
                <span class="px-3 py-1 rounded-full text-xs font-bold ${catColor}">${escapeHtml(a.category || '-')}</span>
            </td>
            <td class="p-4">
                <span class="text-sm text-gray-600 font-medium">${(a.view_count || 0).toLocaleString()}</span>
            </td>
            <td class="p-4">
                <span class="text-sm text-gray-500">${a.date_fmt}</span>
            </td>
            <td class="p-4">${statusHtml}</td>
            <td class="p-4 pr-5 text-right">
                <div class="flex items-center justify-end gap-1">
                    <a href="form.php?id=${a.id}" class="w-8 h-8 rounded-full bg-gray-100 flex items-center justify-center text-gray-400 hover:bg-gray-800 hover:text-white transition-all">
                        <span class="material-symbols-outlined text-lg">edit</span>
                    </a>
                    <button onclick="deleteItem(${a.id})" class="w-8 h-8 rounded-full bg-gray-100 flex items-center justify-center text-gray-400 hover:bg-[#e60000] hover:text-white transition-all">
                        <span class="material-symbols-outlined text-lg">delete</span>
                    </button>
                </div>
            </td>
        </tr>`;
    });
    tbody.innerHTML = html;
}

function renderPagination(pg) {
    const container = document.getElementById('paginationControls');
    if (pg.total_pages <= 1) {
        container.innerHTML = `<span class="text-xs text-gray-400">แสดง ${pg.total_items} รายการ</span>`;
        return;
    }

    let html = `<span class="text-xs text-gray-400 mr-4">หน้า ${pg.current_page}/${pg.total_pages}</span>`;
    
    html += `<button onclick="loadArticles(${pg.current_page - 1})"
             class="px-3 py-1.5 rounded-full text-sm font-bold transition-all ${pg.current_page > 1 ? 'bg-gray-100 hover:bg-gray-200 text-gray-600' : 'bg-gray-50 text-gray-300 cursor-not-allowed'}"
             ${pg.current_page <= 1 ? 'disabled' : ''}>Prev</button>`;

    html += `<button onclick="loadArticles(${pg.current_page + 1})"
             class="px-3 py-1.5 rounded-full text-sm font-bold ml-1 transition-all ${pg.current_page < pg.total_pages ? 'bg-gray-100 hover:bg-gray-200 text-gray-600' : 'bg-gray-50 text-gray-300 cursor-not-allowed'}"
             ${pg.current_page >= pg.total_pages ? 'disabled' : ''}>Next</button>`;

    container.innerHTML = html;
}

function toggleSelectAll(checkbox) {
    document.querySelectorAll('.row-cb').forEach(cb => cb.checked = checkbox.checked);
    updateBulkBar();
}

function updateBulkBar() {
    selectedIds = Array.from(document.querySelectorAll('.row-cb:checked')).map(cb => parseInt(cb.value));
    const bar = document.getElementById('bulkActionsBar');
    
    if (selectedIds.length > 0) {
        bar.classList.remove('hidden');
        document.getElementById('selectedCount').textContent = selectedIds.length;
    } else {
        bar.classList.add('hidden');
    }
}

function clearSelection() {
    document.querySelectorAll('.row-cb').forEach(cb => cb.checked = false);
    document.getElementById('selectAll').checked = false;
    updateBulkBar();
}

function deleteItem(id) {
    if (!confirm('ยืนยันการลบบทความนี้?')) return;
    
    const fd = new FormData();
    fd.append('id', id);
    
    fetch('api.php?action=delete', { method: 'POST', body: fd })
        .then(r => r.json())
        .then(d => {
            if (d.success) {
                showToast('ลบสำเร็จ');
                loadArticles(currentPage);
            } else {
                alert(d.message);
            }
        });
}

function bulkUpdateStatus(status) {
    if (!selectedIds.length) return;
    if (!confirm(`เปลี่ยนสถานะ ${selectedIds.length} รายการ?`)) return;
    
    const fd = new FormData();
    fd.append('ids', JSON.stringify(selectedIds));
    fd.append('status', status);
    
    fetch('api.php?action=bulk_status', { method: 'POST', body: fd })
        .then(r => r.json())
        .then(data => {
            if (data.success) {
                showToast('อัปเดตสำเร็จ');
                clearSelection();
                loadArticles(currentPage);
            } else {
                alert(data.message);
            }
        });
}

function bulkDelete() {
    if (!selectedIds.length) return;
    if (!confirm(`ลบ ${selectedIds.length} บทความ?`)) return;
    
    const fd = new FormData();
    fd.append('ids', JSON.stringify(selectedIds));
    
    fetch('api.php?action=bulk_delete', { method: 'POST', body: fd })
        .then(r => r.json())
        .then(data => {
            if (data.success) {
                showToast('ลบสำเร็จ');
                clearSelection();
                loadArticles(currentPage);
            } else {
                alert(data.message);
            }
        });
}

function showToast(msg) {
    const toast = document.getElementById('toast');
    toast.textContent = msg;
    toast.classList.remove('translate-y-20', 'opacity-0');
    setTimeout(() => toast.classList.add('translate-y-20', 'opacity-0'), 2500);
}
</script>

<?php require_once '../../includes/footer.php'; ?>
