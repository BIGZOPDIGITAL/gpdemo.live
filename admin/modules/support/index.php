<?php
// File: admin/modules/support/index.php
session_start();
require_once '../../../config/database.php';
require_once '../../includes/header.php';

// Check Auth
if (!isset($_SESSION['admin_logged_in'])) { 
    header("Location: ../../login.php"); 
    exit(); 
}

// Get categories for filter
$categories = $pdo->query("SELECT * FROM ticket_categories WHERE status = 'active' ORDER BY sort_order")->fetchAll();
$admins = $pdo->query("SELECT id, name FROM admins ORDER BY name")->fetchAll();
?>

<div class="p-6 bg-[#f8fafc] min-h-screen">
    
    <!-- Header -->
    <div class="flex justify-between items-center mb-8">
        <div>
            <h1 class="text-2xl font-black text-gray-800 tracking-tight">Support Tickets</h1>
            <p class="text-sm text-gray-500 font-medium mt-1">จัดการคำร้องและข้อสงสัยจากลูกค้า</p>
        </div>
        <!-- Stats Quick View -->
        <div class="flex items-center gap-3">
            <div id="quickStats" class="flex items-center gap-3">
                <!-- Populated by JS -->
            </div>
        </div>
    </div>

    <!-- Stats Cards (clickable for filter) -->
    <div class="grid grid-cols-2 md:grid-cols-5 gap-4 mb-8">
        <div class="bg-white rounded-[20px] p-5 cursor-pointer hover:bg-gray-50 transition-all" onclick="filterByStatus('open')">
            <p class="text-2xl font-black text-gray-800" id="stat_open">-</p>
            <p class="text-xs text-gray-400 font-bold mt-1">รอดำเนินการ</p>
        </div>
        <div class="bg-white rounded-[20px] p-5 cursor-pointer hover:bg-gray-50 transition-all" onclick="filterByStatus('in_progress')">
            <p class="text-2xl font-black text-blue-600" id="stat_progress">-</p>
            <p class="text-xs text-gray-400 font-bold mt-1">กำลังดำเนินการ</p>
        </div>
        <div class="bg-white rounded-[20px] p-5 cursor-pointer hover:bg-gray-50 transition-all" onclick="filterByStatus('urgent')">
            <p class="text-2xl font-black text-red-600" id="stat_urgent">-</p>
            <p class="text-xs text-red-500 font-bold mt-1">ด่วน!</p>
        </div>
        <div class="bg-white rounded-[20px] p-5 cursor-pointer hover:bg-gray-50 transition-all" onclick="filterByStatus('resolved')">
            <p class="text-2xl font-black text-emerald-600" id="stat_resolved">-</p>
            <p class="text-xs text-gray-400 font-bold mt-1">แก้ไขแล้ว</p>
        </div>
        <div class="bg-white rounded-[20px] p-5 cursor-pointer hover:bg-gray-50 transition-all" onclick="filterByStatus('today')">
            <p class="text-2xl font-black text-purple-600" id="stat_today">-</p>
            <p class="text-xs text-gray-400 font-bold mt-1">วันนี้</p>
        </div>
    </div>

    <!-- Bulk Actions Bar -->
    <div id="bulkBar" class="hidden bg-[#313131] text-white rounded-full px-5 py-3 mb-4 flex items-center gap-3">
        <span class="material-symbols-outlined text-gray-400">check_box</span>
        <span id="bulkCount" class="text-sm font-bold">0 รายการ</span>
        <div class="flex gap-2 ml-auto">
            <select id="bulkStatusSelect" class="bg-[#171717] text-white border-none rounded-full px-4 py-2 text-xs font-bold cursor-pointer outline-none">
                <option value="">เปลี่ยนสถานะ...</option>
                <option value="open">เปิดใหม่</option>
                <option value="pending">รอดำเนินการ</option>
                <option value="in_progress">กำลังดำเนินการ</option>
                <option value="resolved">แก้ไขแล้ว</option>
                <option value="closed">ปิด Ticket</option>
            </select>
            <select id="bulkAssignSelect" class="bg-[#171717] text-white border-none rounded-full px-4 py-2 text-xs font-bold cursor-pointer outline-none">
                <option value="">มอบหมายให้...</option>
                <?php foreach($admins as $adm): ?>
                    <option value="<?php echo $adm['id']; ?>"><?php echo htmlspecialchars($adm['name']); ?></option>
                <?php endforeach; ?>
            </select>
            <button onclick="applyBulkAction()" class="bg-[#171717] hover:bg-black text-white px-4 py-2 rounded-full text-xs font-bold transition-all flex items-center gap-1">
                <span class="material-symbols-outlined text-sm">check</span> ดำเนินการ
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
        <div class="grid grid-cols-1 md:grid-cols-5 gap-5">
            
            <!-- Search -->
            <div class="md:col-span-1">
                <label class="text-xs font-bold text-gray-400 uppercase tracking-wider mb-2 block ml-4">ค้นหา</label>
                <div class="relative">
                    <span class="material-symbols-outlined absolute left-4 top-3.5 text-gray-400">search</span>
                    <input type="text" id="searchInput" 
                           placeholder="เลข Ticket, หัวข้อ, ชื่อ..." 
                           class="w-full bg-gray-100 border-none rounded-full pl-12 pr-6 py-3 text-sm font-medium text-gray-700 placeholder-gray-400 focus:ring-2 focus:ring-[#e60000] focus:bg-white transition-all outline-none">
                </div>
            </div>

            <!-- Status Filter -->
            <div>
                <label class="text-xs font-bold text-gray-400 uppercase tracking-wider mb-2 block ml-4">สถานะ</label>
                <div class="relative">
                    <select id="filterStatus" class="w-full bg-gray-100 border-none rounded-full px-6 py-3 text-sm font-medium text-gray-700 focus:ring-2 focus:ring-[#e60000] focus:bg-white transition-all outline-none appearance-none cursor-pointer">
                        <option value="">ทั้งหมด</option>
                        <option value="open">🟠 เปิดใหม่</option>
                        <option value="pending">🟡 รอดำเนินการ</option>
                        <option value="in_progress">🔵 กำลังดำเนินการ</option>
                        <option value="resolved">🟢 แก้ไขแล้ว</option>
                        <option value="closed">⚫ ปิดแล้ว</option>
                    </select>
                    <span class="material-symbols-outlined absolute right-4 top-3.5 text-gray-400 pointer-events-none">expand_more</span>
                </div>
            </div>

            <!-- Priority Filter -->
            <div>
                <label class="text-xs font-bold text-gray-400 uppercase tracking-wider mb-2 block ml-4">ความเร่งด่วน</label>
                <div class="relative">
                    <select id="filterPriority" class="w-full bg-gray-100 border-none rounded-full px-6 py-3 text-sm font-medium text-gray-700 focus:ring-2 focus:ring-[#e60000] focus:bg-white transition-all outline-none appearance-none cursor-pointer">
                        <option value="">ทั้งหมด</option>
                        <option value="urgent">🔴 ด่วนมาก</option>
                        <option value="high">🟠 สูง</option>
                        <option value="medium">🟡 ปานกลาง</option>
                        <option value="low">🟢 ต่ำ</option>
                    </select>
                    <span class="material-symbols-outlined absolute right-4 top-3.5 text-gray-400 pointer-events-none">expand_more</span>
                </div>
            </div>

            <!-- Category Filter -->
            <div>
                <label class="text-xs font-bold text-gray-400 uppercase tracking-wider mb-2 block ml-4">หมวดหมู่</label>
                <div class="relative">
                    <select id="filterCategory" class="w-full bg-gray-100 border-none rounded-full px-6 py-3 text-sm font-medium text-gray-700 focus:ring-2 focus:ring-[#e60000] focus:bg-white transition-all outline-none appearance-none cursor-pointer">
                        <option value="">ทุกหมวดหมู่</option>
                        <?php foreach($categories as $cat): ?>
                            <option value="<?php echo $cat['id']; ?>"><?php echo htmlspecialchars($cat['name']); ?></option>
                        <?php endforeach; ?>
                    </select>
                    <span class="material-symbols-outlined absolute right-4 top-3.5 text-gray-400 pointer-events-none">expand_more</span>
                </div>
            </div>

            <!-- Assigned Filter -->
            <div>
                <label class="text-xs font-bold text-gray-400 uppercase tracking-wider mb-2 block ml-4">ผู้รับผิดชอบ</label>
                <div class="relative">
                    <select id="filterAssigned" class="w-full bg-gray-100 border-none rounded-full px-6 py-3 text-sm font-medium text-gray-700 focus:ring-2 focus:ring-[#e60000] focus:bg-white transition-all outline-none appearance-none cursor-pointer">
                        <option value="">ทั้งหมด</option>
                        <option value="unassigned">❌ ยังไม่มอบหมาย</option>
                        <?php foreach($admins as $adm): ?>
                            <option value="<?php echo $adm['id']; ?>"><?php echo htmlspecialchars($adm['name']); ?></option>
                        <?php endforeach; ?>
                    </select>
                    <span class="material-symbols-outlined absolute right-4 top-3.5 text-gray-400 pointer-events-none">expand_more</span>
                </div>
            </div>
        </div>
    </div>

    <!-- Tickets Table -->
    <div class="bg-white rounded-[24px] overflow-hidden">
        <div class="overflow-x-auto">
            <table class="w-full text-left border-collapse">
                <thead class="bg-gray-50/50 border-b border-gray-100">
                    <tr>
                        <th class="p-3 pl-5 w-10">
                            <input type="checkbox" id="selectAll" onchange="toggleSelectAll(this)" class="w-4 h-4 rounded accent-[#e60000] cursor-pointer">
                        </th>
                        <th class="p-5 text-xs font-extrabold text-gray-400 uppercase tracking-wider">Ticket</th>
                        <th class="p-5 text-xs font-extrabold text-gray-400 uppercase tracking-wider">ผู้ส่ง</th>
                        <th class="p-5 text-xs font-extrabold text-gray-400 uppercase tracking-wider">หมวดหมู่</th>
                        <th class="p-5 text-xs font-extrabold text-gray-400 uppercase tracking-wider">สถานะ</th>
                        <th class="p-5 text-xs font-extrabold text-gray-400 uppercase tracking-wider">ความเร่งด่วน</th>
                        <th class="p-5 text-xs font-extrabold text-gray-400 uppercase tracking-wider">ตอบล่าสุด</th>
                        <th class="p-5 text-xs font-extrabold text-gray-400 uppercase tracking-wider text-right pr-6">จัดการ</th>
                    </tr>
                </thead>
                <tbody id="ticketTableBody">
                    <!-- Populated by JS -->
                </tbody>
            </table>
        </div>
        
        <!-- Pagination -->
        <div class="flex items-center justify-between p-5 border-t border-gray-100 bg-gray-50/30">
            <div id="paginationInfo" class="text-sm text-gray-500 font-medium"></div>
            <div id="paginationControls" class="flex items-center gap-2"></div>
        </div>
    </div>
</div>

<script>
let currentPage = 1;
let debounceTimer;
let selectedIds = [];
let ticketData = [];
let selectedRowIndex = -1;

document.addEventListener('DOMContentLoaded', function() {
    loadStats();
    loadTickets(1);
    
    // Debounced search
    document.getElementById('searchInput').addEventListener('input', function() {
        clearTimeout(debounceTimer);
        debounceTimer = setTimeout(() => loadTickets(1), 300);
    });
    
    // Filter change handlers
    ['filterStatus', 'filterPriority', 'filterCategory', 'filterAssigned'].forEach(id => {
        document.getElementById(id).addEventListener('change', () => loadTickets(1));
    });
    
    // Keyboard shortcuts
    document.addEventListener('keydown', handleKeyboard);
});

function handleKeyboard(e) {
    if (e.target.tagName === 'INPUT' || e.target.tagName === 'TEXTAREA' || e.target.tagName === 'SELECT') return;
    
    const rows = document.querySelectorAll('#ticketTableBody tr[data-id]');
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

function filterByStatus(status) {
    if (status === 'urgent') {
        document.getElementById('filterStatus').value = '';
        document.getElementById('filterPriority').value = 'urgent';
    } else if (status === 'today') {
        document.getElementById('filterStatus').value = '';
        document.getElementById('filterPriority').value = '';
    } else {
        document.getElementById('filterStatus').value = status;
        document.getElementById('filterPriority').value = '';
    }
    loadTickets(1);
}

// Load Statistics
function loadStats() {
    fetch('api.php?action=stats')
        .then(res => res.json())
        .then(data => {
            if (data.success) {
                const s = data.stats;
                document.getElementById('stat_open').textContent = (s.by_status.open || 0) + (s.by_status.pending || 0);
                document.getElementById('stat_progress').textContent = s.by_status.in_progress || 0;
                document.getElementById('stat_urgent').textContent = s.urgent_count || 0;
                document.getElementById('stat_resolved').textContent = s.by_status.resolved || 0;
                document.getElementById('stat_today').textContent = s.today_count || 0;
            }
        });
}

// Load Tickets
function loadTickets(page = 1) {
    currentPage = page;
    
    const params = new URLSearchParams({
        action: 'list',
        page: page,
        search: document.getElementById('searchInput').value,
        status: document.getElementById('filterStatus').value,
        priority: document.getElementById('filterPriority').value,
        category: document.getElementById('filterCategory').value,
        assigned: document.getElementById('filterAssigned').value
    });
    
    const tbody = document.getElementById('ticketTableBody');
    tbody.innerHTML = `
        <tr>
            <td colspan="7" class="p-12 text-center">
                <div class="flex flex-col items-center justify-center text-gray-400">
                    <span class="material-symbols-outlined text-4xl animate-spin">progress_activity</span>
                    <p class="mt-2 font-medium">กำลังโหลด...</p>
                </div>
            </td>
        </tr>`;
    
    fetch('api.php?' + params.toString())
        .then(res => res.json())
        .then(data => {
            if (data.success) {
                renderTickets(data.data);
                renderPagination(data.pagination);
            }
        });
}

// Render Tickets Table
function renderTickets(tickets) {
    const tbody = document.getElementById('ticketTableBody');
    ticketData = tickets;
    selectedRowIndex = -1;
    
    if (tickets.length === 0) {
        tbody.innerHTML = `
            <tr>
                <td colspan="8" class="p-12 text-center">
                    <div class="flex flex-col items-center justify-center text-gray-400">
                        <span class="material-symbols-outlined text-5xl text-gray-300">inbox</span>
                        <p class="mt-3 font-bold text-gray-500">ไม่พบ Ticket</p>
                        <p class="text-sm text-gray-400">ลองเปลี่ยนตัวกรองหรือคำค้นหา</p>
                    </div>
                </td>
            </tr>`;
        return;
    }
    
    let html = '';
    tickets.forEach(t => {
        // Status badge (no icons)
        const statusConfig = {
            'open': { bg: 'bg-orange-100', text: 'text-orange-700', label: 'เปิดใหม่' },
            'pending': { bg: 'bg-amber-100', text: 'text-amber-700', label: 'รอดำเนินการ' },
            'in_progress': { bg: 'bg-blue-100', text: 'text-blue-700', label: 'กำลังดำเนินการ' },
            'resolved': { bg: 'bg-emerald-100', text: 'text-emerald-700', label: 'แก้ไขแล้ว' },
            'closed': { bg: 'bg-gray-100', text: 'text-gray-500', label: 'ปิดแล้ว' }
        };
        const status = statusConfig[t.status] || statusConfig['open'];
        
        // Priority badge
        const priorityConfig = {
            'urgent': { bg: 'bg-red-100', text: 'text-red-700', label: 'ด่วนมาก' },
            'high': { bg: 'bg-orange-100', text: 'text-orange-700', label: 'สูง' },
            'medium': { bg: 'bg-amber-100', text: 'text-amber-700', label: 'ปานกลาง' },
            'low': { bg: 'bg-gray-100', text: 'text-gray-500', label: 'ต่ำ' }
        };
        const priority = priorityConfig[t.priority] || priorityConfig['medium'];
        
        // Unread indicator
        const unreadBadge = t.unread_count > 0 
            ? `<span class="absolute -top-2 -right-2 w-5 h-5 bg-red-500 text-white text-[10px] font-bold rounded-full flex items-center justify-center">${t.unread_count}</span>` 
            : '';
        
        // Order link
        const orderBadge = t.order_number 
            ? `<span class="text-[10px] bg-purple-100 text-purple-700 px-2 py-0.5 rounded-full font-bold">${t.order_number}</span>` 
            : '';
        
        const isChecked = selectedIds.includes(t.id) ? 'checked' : '';
        
        html += `
        <tr class="hover:bg-gray-50/80 transition-colors group border-b border-gray-50 cursor-pointer" data-id="${t.id}" onclick="goToTicket(${t.id}, event)">
            <td class="p-3 pl-5" onclick="event.stopPropagation()">
                <input type="checkbox" class="row-checkbox w-4 h-4 rounded accent-[#e60000] cursor-pointer" 
                       value="${t.id}" ${isChecked} onchange="toggleSelect(${t.id}, this.checked)">
            </td>
            <td class="p-5">
                <div class="flex items-start gap-3">
                    <div class="relative">
                        <div class="w-10 h-10 rounded-xl ${status.bg} flex items-center justify-center">
                            <span class="text-sm font-black ${status.text}">${t.ticket_number.slice(-3)}</span>
                        </div>
                        ${unreadBadge}
                    </div>
                    <div class="min-w-0">
                        <p class="text-[11px] font-bold text-gray-400 uppercase tracking-wide">${t.ticket_number}</p>
                        <p class="text-sm font-bold text-gray-800 truncate max-w-[200px]">${escapeHtml(t.subject)}</p>
                        <div class="flex items-center gap-2 mt-1">
                            ${orderBadge}
                            <span class="text-[10px] text-gray-400">${t.created_at_formatted}</span>
                        </div>
                    </div>
                </div>
            </td>
            <td class="p-5">
                <div>
                    <p class="text-sm font-bold text-gray-700">${escapeHtml(t.user_name || '-')}</p>
                    <p class="text-xs text-gray-400">${escapeHtml(t.user_email || '')}</p>
                </div>
            </td>
            <td class="p-5">
                ${t.category_name ? `
                    <span class="inline-flex items-center gap-1.5 px-3 py-1.5 rounded-full text-xs font-bold" style="background: ${t.category_color}15; color: ${t.category_color}">
                        ${escapeHtml(t.category_name)}
                    </span>
                ` : '<span class="text-gray-300">-</span>'}
            </td>
            <td class="p-5">
                <span class="inline-block px-3 py-1 rounded-full text-[11px] font-bold ${status.bg} ${status.text}">
                    ${status.label}
                </span>
            </td>
            <td class="p-5">
                <span class="inline-block px-2.5 py-1 rounded-full text-[10px] font-bold ${priority.bg} ${priority.text}">
                    ${priority.label}
                </span>
            </td>
            <td class="p-5">
                <div class="text-xs">
                    ${t.last_reply_at ? `
                        <p class="font-medium text-gray-600">${t.last_reply_formatted}</p>
                        <p class="text-gray-400">${t.last_reply_by === 'admin' ? 'Admin' : 'ลูกค้า'}</p>
                    ` : '<span class="text-gray-300">ยังไม่มีการตอบ</span>'}
                </div>
            </td>
            <td class="p-5 text-right pr-6">
                <div class="flex items-center justify-end gap-2">
                    <a href="form.php?id=${t.id}" class="w-9 h-9 rounded-full bg-gray-100 flex items-center justify-center text-gray-500 hover:bg-[#e60000] hover:text-white transition-all" onclick="event.stopPropagation()">
                        <span class="material-symbols-outlined text-lg">visibility</span>
                    </a>
                </div>
            </td>
        </tr>`;
    });
    
    tbody.innerHTML = html;
}

function goToTicket(id, event) {
    if (event.target.type === 'checkbox') return;
    window.location = 'form.php?id=' + id;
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
    document.getElementById('bulkStatusSelect').value = '';
    document.getElementById('bulkAssignSelect').value = '';
    updateBulkBar();
}

function applyBulkAction() {
    const status = document.getElementById('bulkStatusSelect').value;
    const assignId = document.getElementById('bulkAssignSelect').value;
    
    if (!status && !assignId) {
        alert('กรุณาเลือกการดำเนินการ');
        return;
    }
    
    const formData = new FormData();
    formData.append('action', 'bulk_action');
    formData.append('ids', JSON.stringify(selectedIds));
    if (status) formData.append('status', status);
    if (assignId) formData.append('admin_id', assignId);
    
    fetch('api.php', {
        method: 'POST',
        body: formData
    })
    .then(r => r.json())
    .then(data => {
        if (data.success) {
            clearSelection();
            loadStats();
            loadTickets(currentPage);
            showToast('ดำเนินการเรียบร้อย ' + data.count + ' รายการ');
        } else {
            alert('Error: ' + data.message);
        }
    });
}

function exportCSV() {
    const status = document.getElementById('filterStatus').value;
    const priority = document.getElementById('filterPriority').value;
    const category = document.getElementById('filterCategory').value;
    const assigned = document.getElementById('filterAssigned').value;
    const search = document.getElementById('searchInput').value;
    
    const params = new URLSearchParams({
        action: 'export_csv',
        status, priority, category, assigned, search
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

// Render Pagination
function renderPagination(pg) {
    const info = document.getElementById('paginationInfo');
    const controls = document.getElementById('paginationControls');
    
    info.textContent = `แสดง ${((pg.current_page - 1) * pg.per_page) + 1} - ${Math.min(pg.current_page * pg.per_page, pg.total_items)} จาก ${pg.total_items} รายการ`;
    
    let html = '';
    if (pg.total_pages > 1) {
        // Prev
        html += `<button onclick="loadTickets(${pg.current_page - 1})" 
                 class="px-4 py-2 rounded-full text-sm font-bold transition-all ${pg.current_page > 1 ? 'bg-white text-gray-500 border border-gray-200 hover:bg-gray-50 shadow-sm' : 'bg-gray-50 text-gray-300 border border-gray-100 cursor-not-allowed'}" 
                 ${pg.current_page <= 1 ? 'disabled' : ''}>Prev</button>`;
        
        // Page numbers
        let startPage = Math.max(1, pg.current_page - 2);
        let endPage = Math.min(pg.total_pages, startPage + 4);
        if (endPage - startPage < 4) startPage = Math.max(1, endPage - 4);
        
        for (let i = startPage; i <= endPage; i++) {
            const isActive = i === pg.current_page;
            html += `<button onclick="loadTickets(${i})" 
                     class="w-9 h-9 rounded-full text-sm font-bold ml-1 transition-all ${isActive ? 'bg-[#e60000] text-white shadow-sm' : 'bg-white text-gray-500 border border-gray-200 hover:bg-gray-50'}">${i}</button>`;
        }
        
        // Next
        html += `<button onclick="loadTickets(${pg.current_page + 1})" 
                 class="px-4 py-2 rounded-full text-sm font-bold ml-1 transition-all ${pg.current_page < pg.total_pages ? 'bg-white text-gray-500 border border-gray-200 hover:bg-gray-50 shadow-sm' : 'bg-gray-50 text-gray-300 border border-gray-100 cursor-not-allowed'}" 
                 ${pg.current_page >= pg.total_pages ? 'disabled' : ''}>Next</button>`;
    }
    
    controls.innerHTML = html;
}

// Escape HTML
function escapeHtml(text) {
    if (!text) return '';
    const div = document.createElement('div');
    div.textContent = text;
    return div.innerHTML;
}
</script>

<?php require_once '../../includes/footer.php'; ?>
