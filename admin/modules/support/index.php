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

    <!-- Stats Cards -->
    <div class="grid grid-cols-2 md:grid-cols-5 gap-4 mb-8">
        <div class="bg-white rounded-[20px] p-5 shadow-[0_4px_20px_rgba(0,0,0,0.03)]">
            <div class="flex items-center justify-between">
                <div>
                    <p class="text-xs font-bold text-gray-400 uppercase">รอดำเนินการ</p>
                    <p id="stat_open" class="text-2xl font-black text-gray-800 mt-1">-</p>
                </div>
                <div class="w-12 h-12 rounded-2xl bg-orange-100 flex items-center justify-center">
                    <span class="material-symbols-outlined text-orange-500">mark_email_unread</span>
                </div>
            </div>
        </div>
        <div class="bg-white rounded-[20px] p-5 shadow-[0_4px_20px_rgba(0,0,0,0.03)]">
            <div class="flex items-center justify-between">
                <div>
                    <p class="text-xs font-bold text-gray-400 uppercase">กำลังดำเนินการ</p>
                    <p id="stat_progress" class="text-2xl font-black text-blue-600 mt-1">-</p>
                </div>
                <div class="w-12 h-12 rounded-2xl bg-blue-100 flex items-center justify-center">
                    <span class="material-symbols-outlined text-blue-500">pending_actions</span>
                </div>
            </div>
        </div>
        <div class="bg-white rounded-[20px] p-5 shadow-[0_4px_20px_rgba(0,0,0,0.03)]">
            <div class="flex items-center justify-between">
                <div>
                    <p class="text-xs font-bold text-red-500 uppercase font-bold">ด่วน!</p>
                    <p id="stat_urgent" class="text-2xl font-black text-red-600 mt-1">-</p>
                </div>
                <div class="w-12 h-12 rounded-2xl bg-red-100 flex items-center justify-center">
                    <span class="material-symbols-outlined text-red-500">priority_high</span>
                </div>
            </div>
        </div>
        <div class="bg-white rounded-[20px] p-5 shadow-[0_4px_20px_rgba(0,0,0,0.03)]">
            <div class="flex items-center justify-between">
                <div>
                    <p class="text-xs font-bold text-gray-400 uppercase">แก้ไขแล้ว</p>
                    <p id="stat_resolved" class="text-2xl font-black text-emerald-600 mt-1">-</p>
                </div>
                <div class="w-12 h-12 rounded-2xl bg-emerald-100 flex items-center justify-center">
                    <span class="material-symbols-outlined text-emerald-500">check_circle</span>
                </div>
            </div>
        </div>
        <div class="bg-white rounded-[20px] p-5 shadow-[0_4px_20px_rgba(0,0,0,0.03)]">
            <div class="flex items-center justify-between">
                <div>
                    <p class="text-xs font-bold text-gray-400 uppercase">วันนี้</p>
                    <p id="stat_today" class="text-2xl font-black text-purple-600 mt-1">-</p>
                </div>
                <div class="w-12 h-12 rounded-2xl bg-purple-100 flex items-center justify-center">
                    <span class="material-symbols-outlined text-purple-500">today</span>
                </div>
            </div>
        </div>
    </div>

    <!-- Filters -->
    <div class="bg-white p-6 rounded-[24px] shadow-[0_4px_20px_rgba(0,0,0,0.03)] mb-8">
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
    <div class="bg-white rounded-[24px] shadow-[0_4px_20px_rgba(0,0,0,0.03)] overflow-hidden">
        <div class="overflow-x-auto">
            <table class="w-full text-left border-collapse">
                <thead class="bg-gray-50/50 border-b border-gray-100">
                    <tr>
                        <th class="p-5 text-xs font-extrabold text-gray-400 uppercase tracking-wider pl-6">Ticket</th>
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
});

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
    
    if (tickets.length === 0) {
        tbody.innerHTML = `
            <tr>
                <td colspan="7" class="p-12 text-center">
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
        // Status badge
        const statusConfig = {
            'open': { bg: 'bg-orange-100', text: 'text-orange-700', label: 'เปิดใหม่', icon: 'mark_email_unread' },
            'pending': { bg: 'bg-yellow-100', text: 'text-yellow-700', label: 'รอดำเนินการ', icon: 'schedule' },
            'in_progress': { bg: 'bg-blue-100', text: 'text-blue-700', label: 'กำลังดำเนินการ', icon: 'pending_actions' },
            'resolved': { bg: 'bg-emerald-100', text: 'text-emerald-700', label: 'แก้ไขแล้ว', icon: 'check_circle' },
            'closed': { bg: 'bg-gray-100', text: 'text-gray-500', label: 'ปิดแล้ว', icon: 'lock' }
        };
        const status = statusConfig[t.status] || statusConfig['open'];
        
        // Priority badge
        const priorityConfig = {
            'urgent': { bg: 'bg-red-500', text: 'text-white', label: 'ด่วนมาก' },
            'high': { bg: 'bg-orange-400', text: 'text-white', label: 'สูง' },
            'medium': { bg: 'bg-yellow-400', text: 'text-yellow-900', label: 'ปานกลาง' },
            'low': { bg: 'bg-gray-200', text: 'text-gray-600', label: 'ต่ำ' }
        };
        const priority = priorityConfig[t.priority] || priorityConfig['medium'];
        
        // Unread indicator
        const unreadBadge = t.unread_count > 0 
            ? `<span class="absolute -top-1 -right-1 w-5 h-5 bg-red-500 text-white text-[10px] font-bold rounded-full flex items-center justify-center">${t.unread_count}</span>` 
            : '';
        
        // Order link
        const orderBadge = t.order_number 
            ? `<span class="text-[10px] bg-purple-100 text-purple-700 px-2 py-0.5 rounded-full font-bold">${t.order_number}</span>` 
            : '';
        
        html += `
        <tr class="hover:bg-gray-50/80 transition-colors group border-b border-gray-50 cursor-pointer" onclick="window.location='form.php?id=${t.id}'">
            <td class="p-5 pl-6">
                <div class="flex items-start gap-3">
                    <div class="relative">
                        <div class="w-10 h-10 rounded-xl ${status.bg} flex items-center justify-center">
                            <span class="material-symbols-outlined ${status.text} text-lg">${status.icon}</span>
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
                        <span class="material-symbols-outlined text-sm">${t.category_icon || 'help'}</span>
                        ${escapeHtml(t.category_name)}
                    </span>
                ` : '<span class="text-gray-300">-</span>'}
            </td>
            <td class="p-5">
                <span class="inline-flex items-center gap-1 px-3 py-1 rounded-full text-[11px] font-bold ${status.bg} ${status.text}">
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
                        <p class="text-gray-400">${t.last_reply_by === 'admin' ? '👤 Admin' : '🙋 ลูกค้า'}</p>
                    ` : '<span class="text-gray-300">ยังไม่มีการตอบ</span>'}
                </div>
            </td>
            <td class="p-5 text-right pr-6">
                <div class="flex items-center justify-end gap-2">
                    <a href="form.php?id=${t.id}" class="w-9 h-9 rounded-full bg-gray-100 flex items-center justify-center text-gray-500 hover:bg-[#e60000] hover:text-white transition-all shadow-sm" onclick="event.stopPropagation()">
                        <span class="material-symbols-outlined text-lg">visibility</span>
                    </a>
                </div>
            </td>
        </tr>`;
    });
    
    tbody.innerHTML = html;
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
