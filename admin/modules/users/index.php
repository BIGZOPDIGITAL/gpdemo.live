<?php
// admin/modules/users/index.php
session_start();
require_once '../../../config/database.php';
require_once '../../includes/header.php';

// Check Auth
if (!isset($_SESSION['admin_logged_in'])) { header("Location: ../../login.php"); exit(); }

// Get Stats
try {
    $stmt = $pdo->query("SELECT 
        COUNT(*) as total,
        SUM(CASE WHEN oauth_provider = 'google' OR oauth_provider = 'both' THEN 1 ELSE 0 END) as google_users,
        SUM(CASE WHEN oauth_provider = 'line' OR oauth_provider = 'both' THEN 1 ELSE 0 END) as line_users,
        SUM(CASE WHEN oauth_provider = 'normal' THEN 1 ELSE 0 END) as email_users,
        SUM(CASE WHEN is_verified = 1 THEN 1 ELSE 0 END) as verified_users
    FROM users");
    $stats = $stmt->fetch(PDO::FETCH_ASSOC);
} catch (Exception $e) {
    $stats = ['total' => 0, 'google_users' => 0, 'line_users' => 0, 'email_users' => 0, 'verified_users' => 0];
}
?>

<div class="p-6 bg-[#f8fafc] min-h-screen">
    
    <!-- Header -->
    <div class="flex justify-between items-center mb-2">
        <div>
            <h1 class="text-2xl font-black text-gray-800 tracking-tight">จัดการผู้ใช้งาน (Users)</h1>
            <p class="text-sm text-gray-500 font-medium mt-1">รายชื่อสมาชิกและร้านค้าในระบบ</p>
        </div>
        <a href="form.php" class="bg-[#e60000] hover:bg-[#cc0000] text-white px-6 py-3 rounded-full font-bold shadow-lg transition-all flex items-center gap-2 transform hover:-translate-y-0.5">
            <span class="material-symbols-outlined">person_add</span> เพิ่มสมาชิกใหม่
        </a>
    </div>


    <!-- Stats Cards - Clickable! (GP Theme) -->
    <div class="grid grid-cols-1 md:grid-cols-5 gap-4 mb-6 mt-6">
        <!-- Card: ทั้งหมด -->
        <div onclick="filterByCard('all')" id="card-all" 
             class="bg-white rounded-[20px] p-5 cursor-pointer transition-all hover:bg-gray-50">
            <p class="text-2xl font-black text-gray-800"><?php echo number_format($stats['total']); ?></p>
            <p class="text-xs font-bold text-gray-400 mt-1">ทั้งหมด</p>
        </div>

        <!-- Card: Google -->
        <div onclick="filterByCard('google')" id="card-google" 
             class="bg-white rounded-[20px] p-5 cursor-pointer transition-all hover:bg-gray-50">
            <p class="text-2xl font-black text-blue-600"><?php echo number_format($stats['google_users']); ?></p>
            <p class="text-xs font-bold text-gray-400 mt-1">Google</p>
        </div>

        <!-- Card: LINE -->
        <div onclick="filterByCard('line')" id="card-line" 
             class="bg-white rounded-[20px] p-5 cursor-pointer transition-all hover:bg-gray-50">
            <p class="text-2xl font-black text-green-600"><?php echo number_format($stats['line_users']); ?></p>
            <p class="text-xs font-bold text-gray-400 mt-1">LINE</p>
        </div>

        <!-- Card: Email -->
        <div onclick="filterByCard('normal')" id="card-normal" 
             class="bg-white rounded-[20px] p-5 cursor-pointer transition-all hover:bg-gray-50">
            <p class="text-2xl font-black text-[#e60000]"><?php echo number_format($stats['email_users']); ?></p>
            <p class="text-xs font-bold text-gray-400 mt-1">Email</p>
        </div>

        <!-- Card: Verified -->
        <div onclick="filterByCard('verified')" id="card-verified" 
             class="bg-white rounded-[20px] p-5 cursor-pointer transition-all hover:bg-gray-50">
            <p class="text-2xl font-black text-emerald-600"><?php echo number_format($stats['verified_users']); ?></p>
            <p class="text-xs font-bold text-gray-400 mt-1">Verified</p>
        </div>
    </div>

    <!-- Bulk Actions Bar -->
    <div id="bulkBar" class="hidden bg-[#313131] text-white rounded-full px-5 py-3 mb-4 flex items-center gap-3">
        <span class="material-symbols-outlined text-gray-400">check_box</span>
        <span id="bulkCount" class="text-sm font-bold">0 รายการ</span>
        <div class="flex gap-2 ml-auto">
            <button onclick="bulkVerify(1)" class="bg-[#171717] hover:bg-black text-white px-4 py-2 rounded-full text-xs font-bold transition-all flex items-center gap-1">
                <span class="material-symbols-outlined text-sm">verified</span> Verify
            </button>
            <button onclick="bulkVerify(0)" class="bg-[#171717] hover:bg-black text-white px-4 py-2 rounded-full text-xs font-bold transition-all flex items-center gap-1">
                <span class="material-symbols-outlined text-sm">cancel</span> Unverify
            </button>
            <button onclick="bulkDelete()" class="bg-red-600 hover:bg-red-700 text-white px-4 py-2 rounded-full text-xs font-bold transition-all flex items-center gap-1">
                <span class="material-symbols-outlined text-sm">delete</span> ลบ
            </button>
            <button onclick="clearSelection()" class="text-gray-400 hover:text-white px-3 py-2 text-xs font-bold transition-all">
                ยกเลิก
            </button>
        </div>
    </div>

    <!-- Filters -->
    <div class="bg-white p-6 rounded-[24px] mb-6">
        <div class="flex items-center justify-between mb-4">
            <span class="text-xs font-bold text-gray-400 uppercase tracking-wider">ตัวกรอง</span>
            <button onclick="exportCSV()" class="bg-gray-100 text-gray-600 px-4 py-2 rounded-full font-bold text-xs flex items-center gap-2 hover:bg-gray-200 transition-all">
                <span class="material-symbols-outlined text-sm">download</span> Export CSV
            </button>
        </div>
        <div class="grid grid-cols-1 md:grid-cols-4 gap-6">
            
            <div>
                <label class="text-xs font-bold text-gray-400 uppercase tracking-wider mb-2 block ml-4">ค้นหา</label>
                <div class="relative">
                    <span class="material-symbols-outlined absolute left-4 top-3.5 text-gray-400">search</span>
                    <input type="text" id="searchInput" 
                           onkeyup="handleSearch()"
                           placeholder="ชื่อ, อีเมล, เบอร์โทร..." 
                           class="w-full bg-gray-100 border-none rounded-full pl-12 pr-6 py-3 text-sm font-medium text-gray-700 placeholder-gray-400 focus:ring-2 focus:ring-[#e60000] focus:bg-white transition-all outline-none">
                </div>
            </div>

            <div>
                <label class="text-xs font-bold text-gray-400 uppercase tracking-wider mb-2 block ml-4">ประเภทสมาชิก</label>
                <div class="relative">
                    <select id="filterRole" onchange="handleSearch()" 
                            class="w-full bg-gray-100 border-none rounded-full px-6 py-3 text-sm font-medium text-gray-700 focus:ring-2 focus:ring-[#e60000] focus:bg-white transition-all outline-none appearance-none cursor-pointer">
                        <option value="">ทั้งหมด</option>
                        <option value="buyer">ผู้ซื้อ (Buyer)</option>
                        <option value="seller">ผู้ขาย (Seller)</option>
                    </select>
                    <span class="material-symbols-outlined absolute right-4 top-3.5 text-gray-400 pointer-events-none">expand_more</span>
                </div>
            </div>

            <div>
                <label class="text-xs font-bold text-gray-400 uppercase tracking-wider mb-2 block ml-4">วิธีสมัคร</label>
                <div class="relative">
                    <select id="filterOAuth" onchange="handleSearch()" 
                            class="w-full bg-gray-100 border-none rounded-full px-6 py-3 text-sm font-medium text-gray-700 focus:ring-2 focus:ring-[#e60000] focus:bg-white transition-all outline-none appearance-none cursor-pointer">
                        <option value="">ทั้งหมด</option>
                        <option value="normal">📧 Email/Password</option>
                        <option value="google">🔵 Google</option>
                        <option value="line">🟢 LINE</option>
                        <option value="both">🔵🟢 Google + LINE</option>
                    </select>
                    <span class="material-symbols-outlined absolute right-4 top-3.5 text-gray-400 pointer-events-none">expand_more</span>
                </div>
            </div>

            <div>
                <label class="text-xs font-bold text-gray-400 uppercase tracking-wider mb-2 block ml-4">สถานะยืนยันตัวตน</label>
                <div class="relative">
                    <select id="filterStatus" onchange="handleSearch()" 
                            class="w-full bg-gray-100 border-none rounded-full px-6 py-3 text-sm font-medium text-gray-700 focus:ring-2 focus:ring-[#e60000] focus:bg-white transition-all outline-none appearance-none cursor-pointer">
                        <option value="">ทั้งหมด</option>
                        <option value="1">✅ Verified</option>
                        <option value="0">⏳ Pending</option>
                    </select>
                    <span class="material-symbols-outlined absolute right-4 top-3.5 text-gray-400 pointer-events-none">expand_more</span>
                </div>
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
                        <th class="p-5 text-xs font-extrabold text-gray-400 uppercase tracking-wider">ผู้ใช้งาน</th>
                        <th class="p-5 text-xs font-extrabold text-gray-400 uppercase tracking-wider">บทบาท</th>
                        <th class="p-5 text-xs font-extrabold text-gray-400 uppercase tracking-wider">วิธีสมัคร</th>
                        <th class="p-5 text-xs font-extrabold text-gray-400 uppercase tracking-wider">ข้อมูลติดต่อ</th>
                        <th class="p-5 text-xs font-extrabold text-gray-400 uppercase tracking-wider">สถานะ</th>
                        <th class="p-5 text-xs font-extrabold text-gray-400 uppercase tracking-wider text-right pr-6">จัดการ</th>
                    </tr>
                </thead>
                <tbody id="userTableBody" class="divide-y divide-gray-50">
                    <tr><td colspan="7" class="p-10 text-center text-gray-400">กำลังโหลดข้อมูล...</td></tr>
                </tbody>
            </table>
        </div>
        
        <div id="paginationControls" class="p-6 border-t border-gray-100 flex justify-end gap-2 mt-auto"></div>
    </div>
</div>

<script>
let currentPage = 1;
let searchTimer = null;
let selectedIds = [];
let userData = [];
let selectedRowIndex = -1;

document.addEventListener('DOMContentLoaded', () => {
    loadUsers(1);
    document.addEventListener('keydown', handleKeyboard);
});

function handleKeyboard(e) {
    if (e.target.tagName === 'INPUT' || e.target.tagName === 'TEXTAREA' || e.target.tagName === 'SELECT') return;
    
    const rows = document.querySelectorAll('#userTableBody tr[data-id]');
    if (rows.length === 0) return;
    
    if (e.key === 'ArrowDown') {
        e.preventDefault();
        selectedRowIndex = Math.min(selectedRowIndex + 1, rows.length - 1);
        highlightRow(rows);
    } else if (e.key === 'ArrowUp') {
        e.preventDefault();
        selectedRowIndex = Math.max(selectedRowIndex - 1, 0);
        highlightRow(rows);
    } else if (e.key === 'Enter' && selectedRowIndex >= 0) {
        e.preventDefault();
        const id = rows[selectedRowIndex].dataset.id;
        window.location = 'form.php?id=' + id;
    }
}

function highlightRow(rows) {
    rows.forEach((row, i) => {
        row.classList.remove('bg-blue-50');
        if (i === selectedRowIndex) {
            row.classList.add('bg-blue-50');
            row.scrollIntoView({ behavior: 'smooth', block: 'nearest' });
        }
    });
}

function handleSearch() {
    // Clear active card states when using manual filters
    const cards = ['all', 'google', 'line', 'normal', 'verified'];
    cards.forEach(cardType => {
        const card = document.getElementById(`card-${cardType}`);
        if (card) {
            card.classList.remove('scale-105', 'shadow-[0_12px_40px_rgba(0,0,0,0.2)]');
        }
    });
    
    clearTimeout(searchTimer);
    searchTimer = setTimeout(() => {
        currentPage = 1;
        loadUsers(1);
    }, 500);
}

/**
 * Filter by Stats Card Click
 * @param {string} type - 'all', 'google', 'line', 'normal', 'verified'
 */
function filterByCard(type) {
    // Reset all cards to default state
    const cards = ['all', 'google', 'line', 'normal', 'verified'];
    cards.forEach(cardType => {
        const card = document.getElementById(`card-${cardType}`);
        if (card) {
            card.classList.remove('ring-2', 'ring-[#e60000]');
        }
    });
    
    // Clear search input
    document.getElementById('searchInput').value = '';
    
    // Set active card
    const activeCard = document.getElementById(`card-${type}`);
    if (activeCard) {
        activeCard.classList.add('ring-2', 'ring-[#e60000]');
    }
    
    // Set filter dropdowns based on card type
    if (type === 'all') {
        document.getElementById('filterRole').value = '';
        document.getElementById('filterOAuth').value = '';
        document.getElementById('filterStatus').value = '';
    } else if (type === 'verified') {
        document.getElementById('filterRole').value = '';
        document.getElementById('filterOAuth').value = '';
        document.getElementById('filterStatus').value = '1';
    } else {
        document.getElementById('filterRole').value = '';
        document.getElementById('filterOAuth').value = type;
        document.getElementById('filterStatus').value = '';
    }
    
    currentPage = 1;
    loadUsers(1);
}

function loadUsers(page) {
    const search = document.getElementById('searchInput').value;
    const role = document.getElementById('filterRole').value;
    const oauth = document.getElementById('filterOAuth').value;
    const status = document.getElementById('filterStatus').value;
    
    const tbody = document.getElementById('userTableBody');
    tbody.style.opacity = '0.5';

    const params = new URLSearchParams({
        action: 'fetch',
        page: page,
        search: search,
        role: role,
        oauth: oauth,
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
                alert('Error: ' + data.message);
            }
        })
        .finally(() => {
            tbody.style.opacity = '1';
        });
}

function renderTable(users) {
    const tbody = document.getElementById('userTableBody');
    userData = users;
    selectedRowIndex = -1;
    
    if (users.length === 0) {
        tbody.innerHTML = `
            <tr>
                <td colspan="7" class="p-12 text-center text-gray-400">
                    <span class="material-symbols-outlined text-4xl mb-2 text-gray-300 block">person_off</span>
                    <p class="font-medium mt-2">ไม่พบข้อมูลผู้ใช้งาน</p>
                </td>
            </tr>`;
        return;
    }

    let html = '';
    users.forEach(u => {
        // Role Badge
        let roleBadge = u.role === 'seller' 
            ? '<span class="px-3 py-1 rounded-full text-[10px] font-black uppercase tracking-wide bg-red-50 text-[#e60000]">Seller</span>'
            : '<span class="px-3 py-1 rounded-full text-[10px] font-black uppercase tracking-wide bg-blue-50 text-blue-600">Buyer</span>';

        // OAuth Provider Badge
        let oauthBadge = '';
        if (u.oauth_provider === 'google') {
            oauthBadge = '<span class="text-xs font-bold text-blue-600">Google</span>';
        } else if (u.oauth_provider === 'line') {
            oauthBadge = '<span class="text-xs font-bold text-green-600">LINE</span>';
        } else if (u.oauth_provider === 'both') {
            oauthBadge = '<span class="text-xs font-bold text-gray-700">Google / LINE</span>';
        } else {
            oauthBadge = '<span class="text-xs font-medium text-gray-500">Email</span>';
        }

        // Password Status
        let passwordIcon = u.has_password 
            ? '<span class="material-symbols-outlined text-xs text-emerald-500" title="มี Password">lock</span>'
            : '<span class="material-symbols-outlined text-xs text-amber-500" title="ไม่มี Password">lock_open</span>';

        // Status Badge (no icons)
        let verifiedBadge = u.is_verified == 1
            ? '<span class="px-3 py-1 rounded-full text-[10px] font-black uppercase tracking-wide bg-emerald-100 text-emerald-700">Verified</span>'
            : '<span class="px-3 py-1 rounded-full text-[10px] font-black uppercase tracking-wide bg-amber-100 text-amber-700">Pending</span>';

        // Shop Name
        let shopName = u.role === 'seller' && u.shop_name 
            ? `<div class="text-xs text-[#e60000] font-bold mt-1">${escapeHtml(u.shop_name)}</div>` 
            : '';

        const isChecked = selectedIds.includes(u.id) ? 'checked' : '';

        html += `
        <tr class="hover:bg-gray-50/80 transition-colors group" data-id="${u.id}">
            <td class="p-3 pl-5" onclick="event.stopPropagation()">
                <input type="checkbox" class="row-checkbox w-4 h-4 rounded accent-[#e60000] cursor-pointer" 
                       value="${u.id}" ${isChecked} onchange="toggleSelect(${u.id}, this.checked)">
            </td>
            <td class="p-5">
                <div class="flex items-center gap-4">
                    <div class="w-12 h-12 rounded-full bg-gray-100 overflow-hidden border border-gray-100 shrink-0">
                        <img src="${u.avatar.startsWith('http://') || u.avatar.startsWith('https://') ? u.avatar : '../../../' + u.avatar}" class="w-full h-full object-cover" 
                             onerror="this.src='../../../assets/images/no-image.png'">
                    </div>
                    <div>
                        <p class="text-sm font-bold text-gray-800">${escapeHtml(u.name)}</p>
                        ${shopName}
                    </div>
                </div>
            </td>
            <td class="p-5">
                ${roleBadge}
            </td>
            <td class="p-5">
                <div class="flex items-center gap-2">
                    ${oauthBadge}
                    ${passwordIcon}
                </div>
            </td>
            <td class="p-5">
                <div class="flex flex-col gap-1">
                    <div class="text-xs text-gray-500 flex items-center gap-1.5">
                        <span class="material-symbols-outlined text-[14px] text-gray-400">mail</span> ${escapeHtml(u.email)}
                    </div>
                    ${u.phone ? `<div class="text-xs text-gray-500 flex items-center gap-1.5"><span class="material-symbols-outlined text-[14px] text-gray-400">call</span> ${escapeHtml(u.phone)}</div>` : ''}
                </div>
            </td>
            <td class="p-5">
                ${verifiedBadge}
            </td>
            <td class="p-5 text-right pr-6">
                <div class="flex items-center justify-end gap-2">
                    <a href="form.php?id=${u.id}" class="w-9 h-9 rounded-full bg-gray-100 flex items-center justify-center text-gray-500 hover:bg-[#e60000] hover:text-white transition-all">
                        <span class="material-symbols-outlined text-[18px]">edit</span>
                    </a>
                    <button onclick="deleteUser(${u.id})" class="w-9 h-9 rounded-full bg-gray-100 flex items-center justify-center text-gray-500 hover:bg-red-500 hover:text-white transition-all">
                        <span class="material-symbols-outlined text-[18px]">delete</span>
                    </button>
                </div>
            </td>
        </tr>`;
    });
    tbody.innerHTML = html;
}

function escapeHtml(text) {
    if (!text) return '';
    const div = document.createElement('div');
    div.textContent = text;
    return div.innerHTML;
}

// Selection functions
function toggleSelect(id, checked) {
    if (checked) {
        if (!selectedIds.includes(id)) selectedIds.push(id);
    } else {
        selectedIds = selectedIds.filter(x => x !== id);
    }
    updateBulkBar();
}

function toggleSelectAll(checkbox) {
    const checkboxes = document.querySelectorAll('.row-checkbox');
    selectedIds = [];
    if (checkbox.checked) {
        checkboxes.forEach(cb => {
            cb.checked = true;
            selectedIds.push(parseInt(cb.value));
        });
    } else {
        checkboxes.forEach(cb => cb.checked = false);
    }
    updateBulkBar();
}

function updateBulkBar() {
    const bulkBar = document.getElementById('bulkBar');
    const bulkCount = document.getElementById('bulkCount');
    if (selectedIds.length > 0) {
        bulkBar.classList.remove('hidden');
        bulkCount.textContent = selectedIds.length + ' รายการ';
    } else {
        bulkBar.classList.add('hidden');
    }
}

function clearSelection() {
    selectedIds = [];
    document.querySelectorAll('.row-checkbox').forEach(cb => cb.checked = false);
    document.getElementById('selectAll').checked = false;
    updateBulkBar();
}

function bulkVerify(status) {
    if (selectedIds.length === 0) return;
    
    if (!confirm(`ต้องการ ${status === 1 ? 'Verify' : 'Unverify'} ${selectedIds.length} รายการ?`)) return;
    
    fetch('api.php?action=bulk_verify', {
        method: 'POST',
        headers: {'Content-Type': 'application/x-www-form-urlencoded'},
        body: 'ids=' + JSON.stringify(selectedIds) + '&status=' + status
    })
    .then(r => r.json())
    .then(data => {
        if (data.success) {
            showToast('อัปเดตสำเร็จ ' + data.count + ' รายการ');
            clearSelection();
            loadUsers(currentPage);
        } else {
            alert('Error: ' + data.message);
        }
    });
}

function bulkDelete() {
    if (selectedIds.length === 0) return;
    
    if (!confirm(`ยืนยันลบ ${selectedIds.length} รายการ? ข้อมูลจะถูกลบถาวร`)) return;
    
    fetch('api.php?action=bulk_delete', {
        method: 'POST',
        headers: {'Content-Type': 'application/x-www-form-urlencoded'},
        body: 'ids=' + JSON.stringify(selectedIds)
    })
    .then(r => r.json())
    .then(data => {
        if (data.success) {
            showToast('ลบสำเร็จ ' + data.count + ' รายการ');
            clearSelection();
            loadUsers(currentPage);
        } else {
            alert('Error: ' + data.message);
        }
    });
}

function exportCSV() {
    const search = document.getElementById('searchInput').value;
    const role = document.getElementById('filterRole').value;
    const oauth = document.getElementById('filterOAuth').value;
    const status = document.getElementById('filterStatus').value;
    
    const params = new URLSearchParams({
        action: 'export_csv',
        search, role, oauth, status
    });
    
    window.location = 'api.php?' + params.toString();
}

function showToast(message) {
    const toast = document.createElement('div');
    toast.className = 'fixed bottom-6 right-6 bg-gray-900 text-white px-5 py-3 rounded-full font-medium text-sm z-50';
    toast.innerHTML = `<span class="material-symbols-outlined text-green-400 align-middle mr-2">check_circle</span>${message}`;
    document.body.appendChild(toast);
    setTimeout(() => toast.remove(), 3000);
}

function renderPagination(pg) {
    const container = document.getElementById('paginationControls');
    let html = '';

    if (pg.total_pages > 1) {
        html += `<button onclick="loadUsers(${pg.current_page - 1})" 
                 class="px-4 py-2 rounded-full text-sm font-bold transition-all ${pg.current_page > 1 ? 'bg-white text-gray-500 border border-gray-200 hover:bg-gray-50' : 'bg-gray-50 text-gray-300 border border-gray-100 cursor-not-allowed'}" 
                 ${pg.current_page <= 1 ? 'disabled' : ''}>Prev</button>`;

        let startPage = Math.max(1, pg.current_page - 2);
        let endPage = Math.min(pg.total_pages, startPage + 4);
        if (endPage - startPage < 4) startPage = Math.max(1, endPage - 4);

        for (let i = startPage; i <= endPage; i++) {
            let activeClass = i === pg.current_page 
                ? 'bg-[#e60000] text-white' 
                : 'bg-white text-gray-500 border border-gray-200 hover:bg-gray-50';
            html += `<button onclick="loadUsers(${i})" class="w-9 h-9 rounded-full text-sm font-bold ml-1 transition-all ${activeClass}">${i}</button>`;
        }

        html += `<button onclick="loadUsers(${pg.current_page + 1})" 
                 class="px-4 py-2 rounded-full text-sm font-bold ml-1 transition-all ${pg.current_page < pg.total_pages ? 'bg-white text-gray-500 border border-gray-200 hover:bg-gray-50' : 'bg-gray-50 text-gray-300 border border-gray-100 cursor-not-allowed'}" 
                 ${pg.current_page >= pg.total_pages ? 'disabled' : ''}>Next</button>`;
    }
    
    html += `<div class="flex items-center ml-4 text-xs font-medium text-gray-400 bg-gray-100 px-3 py-1 rounded-full">หน้า ${pg.current_page}/${pg.total_pages}</div>`;
    container.innerHTML = html;
}

function deleteUser(id) {
    if(confirm('ยืนยันการลบผู้ใช้งานนี้? ข้อมูลร้านค้าและสินค้าจะถูกลบไปด้วย')) {
        fetch('api.php?action=delete', {
            method: 'POST',
            headers: {'Content-Type': 'application/x-www-form-urlencoded'},
            body: 'id=' + id
        }).then(res => res.json()).then(data => {
            if(data.success) {
                alert('ลบสำเร็จ');
                loadUsers(currentPage);
            } else {
                alert(data.message);
            }
        });
    }
}
</script>

<?php require_once '../../includes/footer.php'; ?>