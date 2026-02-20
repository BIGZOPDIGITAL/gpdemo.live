<?php
// File: admin/modules/support/form.php
session_start();
require_once '../../../config/database.php';
require_once '../../includes/header.php';

// Check Auth
if (!isset($_SESSION['admin_logged_in'])) { 
    header("Location: ../../login.php"); 
    exit(); 
}

$ticket_id = $_GET['id'] ?? null;
if (!$ticket_id) {
    header("Location: index.php");
    exit();
}

// Get admins for assignment dropdown
$admins = $pdo->query("SELECT id, name FROM admins ORDER BY name")->fetchAll();
?>

<style>
    /* Chat Bubble Styles */
    .chat-bubble {
        max-width: 75%;
        padding: 14px 18px;
        border-radius: 20px;
        position: relative;
        animation: fadeInUp 0.3s ease;
    }
    .chat-bubble.user {
        background: linear-gradient(135deg, #f1f5f9 0%, #e2e8f0 100%);
        border-bottom-left-radius: 6px;
        margin-right: auto;
    }
    .chat-bubble.admin {
        background: linear-gradient(135deg, #e60000 0%, #cc0000 100%);
        color: white;
        border-bottom-right-radius: 6px;
        margin-left: auto;
    }
    .chat-bubble.system {
        background: #fef3c7;
        color: #92400e;
        font-size: 12px;
        text-align: center;
        max-width: 100%;
        border-radius: 12px;
    }
    .chat-bubble.internal {
        background: #fef9c3;
        border: 2px dashed #fbbf24;
        border-radius: 12px;
    }
    @keyframes fadeInUp {
        from { opacity: 0; transform: translateY(10px); }
        to { opacity: 1; transform: translateY(0); }
    }
    
    /* Scrollbar */
    .chat-container::-webkit-scrollbar { width: 6px; }
    .chat-container::-webkit-scrollbar-thumb { background: #e2e8f0; border-radius: 10px; }
    .chat-container::-webkit-scrollbar-thumb:hover { background: #cbd5e1; }
    
    /* Canned Response Dropdown */
    .canned-dropdown {
        max-height: 300px;
        overflow-y: auto;
    }
</style>

<div class="p-6 bg-[#f8fafc] min-h-screen">
    
    <!-- Header -->
    <div class="flex items-center justify-between mb-6">
        <div class="flex items-center gap-4">
            <a href="index.php" class="w-10 h-10 rounded-full bg-white border border-gray-200 flex items-center justify-center text-gray-500 hover:bg-gray-50 transition-all shadow-sm">
                <span class="material-symbols-outlined">arrow_back</span>
            </a>
            <div>
                <h1 id="ticketNumber" class="text-xl font-black text-gray-800">Loading...</h1>
                <p id="ticketSubject" class="text-sm text-gray-500 font-medium mt-0.5 max-w-md truncate"></p>
            </div>
        </div>
        <div class="flex items-center gap-3">
            <!-- Quick Status Change -->
            <div class="relative" id="statusDropdownWrap">
                <button onclick="toggleDropdown('statusDropdown')" id="statusBtn" class="flex items-center gap-2 px-5 py-2.5 rounded-full font-bold text-sm transition-all shadow-sm border">
                    <span id="statusIcon" class="material-symbols-outlined text-lg"></span>
                    <span id="statusLabel">-</span>
                    <span class="material-symbols-outlined text-sm">expand_more</span>
                </button>
                <div id="statusDropdown" class="hidden absolute right-0 top-full mt-2 w-48 bg-white rounded-2xl shadow-xl border border-gray-100 overflow-hidden z-50">
                    <button onclick="updateStatus('open')" class="w-full px-4 py-3 text-left text-sm font-medium hover:bg-gray-50 flex items-center gap-2">
                        <span class="w-2 h-2 rounded-full bg-orange-400"></span> เปิดใหม่
                    </button>
                    <button onclick="updateStatus('pending')" class="w-full px-4 py-3 text-left text-sm font-medium hover:bg-gray-50 flex items-center gap-2">
                        <span class="w-2 h-2 rounded-full bg-yellow-400"></span> รอดำเนินการ
                    </button>
                    <button onclick="updateStatus('in_progress')" class="w-full px-4 py-3 text-left text-sm font-medium hover:bg-gray-50 flex items-center gap-2">
                        <span class="w-2 h-2 rounded-full bg-blue-400"></span> กำลังดำเนินการ
                    </button>
                    <button onclick="updateStatus('resolved')" class="w-full px-4 py-3 text-left text-sm font-medium hover:bg-gray-50 flex items-center gap-2">
                        <span class="w-2 h-2 rounded-full bg-emerald-400"></span> แก้ไขแล้ว
                    </button>
                    <button onclick="updateStatus('closed')" class="w-full px-4 py-3 text-left text-sm font-medium hover:bg-gray-50 flex items-center gap-2 border-t">
                        <span class="w-2 h-2 rounded-full bg-gray-400"></span> ปิด Ticket
                    </button>
                </div>
            </div>
        </div>
    </div>

    <div class="grid grid-cols-1 lg:grid-cols-3 gap-6">
        
        <!-- Left: Chat Area -->
        <div class="lg:col-span-2">
            <div class="bg-white rounded-[24px] shadow-[0_4px_20px_rgba(0,0,0,0.03)] overflow-hidden flex flex-col" style="height: calc(100vh - 200px);">
                
                <!-- Chat Messages -->
                <div id="chatContainer" class="chat-container flex-1 p-6 overflow-y-auto space-y-4">
                    <!-- Messages populated by JS -->
                    <div class="text-center text-gray-400 py-12">
                        <span class="material-symbols-outlined text-4xl animate-spin">progress_activity</span>
                        <p class="mt-2">กำลังโหลด...</p>
                    </div>
                </div>
                
                <!-- Reply Form -->
                <div class="border-t border-gray-100 p-4 bg-gray-50/50">
                    <form id="replyForm" class="space-y-3">
                        <input type="hidden" name="ticket_id" value="<?php echo $ticket_id; ?>">
                        
                        <!-- Toolbar -->
                        <div class="flex items-center justify-between">
                            <div class="flex items-center gap-2">
                                <!-- Canned Responses -->
                                <div class="relative">
                                    <button type="button" onclick="toggleDropdown('cannedDropdown')" class="flex items-center gap-1.5 px-3 py-1.5 rounded-full bg-white border border-gray-200 text-gray-600 text-xs font-bold hover:bg-gray-50 transition-all">
                                        <span class="material-symbols-outlined text-sm">bolt</span>
                                        ข้อความสำเร็จรูป
                                    </button>
                                    <div id="cannedDropdown" class="hidden absolute left-0 bottom-full mb-2 w-72 bg-white rounded-2xl shadow-xl border border-gray-100 overflow-hidden z-50 canned-dropdown">
                                        <div class="p-3 border-b border-gray-100 bg-gray-50">
                                            <p class="text-xs font-bold text-gray-500">เลือกข้อความสำเร็จรูป</p>
                                        </div>
                                        <div id="cannedList" class="max-h-[250px] overflow-y-auto">
                                            <!-- Populated by JS -->
                                        </div>
                                    </div>
                                </div>
                                
                                <!-- Attachment -->
                                <label class="flex items-center gap-1.5 px-3 py-1.5 rounded-full bg-white border border-gray-200 text-gray-600 text-xs font-bold hover:bg-gray-50 transition-all cursor-pointer">
                                    <span class="material-symbols-outlined text-sm">attach_file</span>
                                    แนบไฟล์
                                    <input type="file" name="attachments[]" multiple accept="image/*,.pdf,.doc,.docx" class="hidden" onchange="showFileNames(this)">
                                </label>
                                <span id="fileNames" class="text-xs text-gray-400"></span>
                            </div>
                            
                            <!-- Internal Note Toggle -->
                            <label class="flex items-center gap-2 text-xs font-medium text-gray-500 cursor-pointer">
                                <input type="checkbox" name="is_internal" value="1" class="w-4 h-4 rounded border-gray-300 text-yellow-500 focus:ring-yellow-400">
                                <span class="material-symbols-outlined text-sm text-yellow-500">lock</span>
                                Note ภายใน
                            </label>
                        </div>
                        
                        <!-- Message Input -->
                        <div class="flex gap-3">
                            <textarea name="message" id="messageInput" rows="2" 
                                      placeholder="พิมพ์ข้อความตอบกลับ..." 
                                      class="flex-1 bg-white border border-gray-200 rounded-2xl px-5 py-3 text-sm font-medium text-gray-700 placeholder-gray-400 focus:ring-2 focus:ring-[#e60000] focus:border-transparent transition-all outline-none resize-none"></textarea>
                            <button type="submit" id="sendBtn" class="px-6 h-[52px] bg-[#e60000] hover:bg-[#cc0000] text-white rounded-2xl font-bold shadow-lg shadow-red-500/20 transition-all flex items-center gap-2 disabled:opacity-50 disabled:cursor-not-allowed">
                                <span class="material-symbols-outlined">send</span>
                                ส่ง
                            </button>
                        </div>
                    </form>
                </div>
            </div>
        </div>
        
        <!-- Right: Ticket Info -->
        <div class="space-y-6">
            
            <!-- Customer Info Card -->
            <div class="bg-white rounded-[24px] shadow-[0_4px_20px_rgba(0,0,0,0.03)] p-6">
                <h3 class="text-xs font-bold text-gray-400 uppercase tracking-wider mb-4 flex items-center gap-2">
                    <span class="material-symbols-outlined text-sm">person</span>
                    ข้อมูลลูกค้า
                </h3>
                <div id="customerInfo" class="space-y-3">
                    <!-- Populated by JS -->
                </div>
            </div>
            
            <!-- Ticket Details Card -->
            <div class="bg-white rounded-[24px] shadow-[0_4px_20px_rgba(0,0,0,0.03)] p-6">
                <h3 class="text-xs font-bold text-gray-400 uppercase tracking-wider mb-4 flex items-center gap-2">
                    <span class="material-symbols-outlined text-sm">info</span>
                    รายละเอียด Ticket
                </h3>
                <div class="space-y-4">
                    <!-- Category -->
                    <div>
                        <p class="text-xs text-gray-400 mb-1">หมวดหมู่</p>
                        <p id="ticketCategory" class="text-sm font-bold text-gray-700">-</p>
                    </div>
                    
                    <!-- Priority -->
                    <div>
                        <p class="text-xs text-gray-400 mb-2">ความเร่งด่วน</p>
                        <div class="flex gap-1">
                            <button onclick="updatePriority('low')" data-priority="low" class="priority-btn px-3 py-1.5 rounded-full text-xs font-bold transition-all border">ต่ำ</button>
                            <button onclick="updatePriority('medium')" data-priority="medium" class="priority-btn px-3 py-1.5 rounded-full text-xs font-bold transition-all border">ปานกลาง</button>
                            <button onclick="updatePriority('high')" data-priority="high" class="priority-btn px-3 py-1.5 rounded-full text-xs font-bold transition-all border">สูง</button>
                            <button onclick="updatePriority('urgent')" data-priority="urgent" class="priority-btn px-3 py-1.5 rounded-full text-xs font-bold transition-all border">ด่วน</button>
                        </div>
                    </div>
                    
                    <!-- Assigned Admin -->
                    <div>
                        <p class="text-xs text-gray-400 mb-2">ผู้รับผิดชอบ</p>
                        <select id="assignedAdmin" onchange="updateAssignment(this.value)" class="w-full bg-gray-100 border-none rounded-full px-4 py-2.5 text-sm font-medium text-gray-700 focus:ring-2 focus:ring-[#e60000] focus:bg-white transition-all outline-none appearance-none cursor-pointer">
                            <option value="">-- ยังไม่มอบหมาย --</option>
                            <?php foreach($admins as $adm): ?>
                                <option value="<?php echo $adm['id']; ?>"><?php echo htmlspecialchars($adm['name']); ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    
                    <!-- Timestamps -->
                    <div class="pt-3 border-t border-gray-100 space-y-2 text-xs">
                        <div class="flex justify-between">
                            <span class="text-gray-400">สร้างเมื่อ</span>
                            <span id="createdAt" class="font-medium text-gray-600">-</span>
                        </div>
                        <div class="flex justify-between">
                            <span class="text-gray-400">ตอบล่าสุด</span>
                            <span id="lastReplyAt" class="font-medium text-gray-600">-</span>
                        </div>
                    </div>
                </div>
            </div>
            
            <!-- Related Order Card (if any) -->
            <div id="orderCard" class="hidden bg-white rounded-[24px] shadow-[0_4px_20px_rgba(0,0,0,0.03)] p-6">
                <h3 class="text-xs font-bold text-gray-400 uppercase tracking-wider mb-4 flex items-center gap-2">
                    <span class="material-symbols-outlined text-sm">shopping_bag</span>
                    ออเดอร์ที่เกี่ยวข้อง
                </h3>
                <div id="orderInfo" class="space-y-2">
                    <!-- Populated by JS -->
                </div>
            </div>
        </div>
    </div>
</div>

<!-- Toast Notification -->
<div id="toast" class="hidden fixed bottom-6 right-6 bg-gray-900 text-white px-5 py-3 rounded-2xl shadow-2xl flex items-center gap-3 z-50 animate-bounce">
    <span id="toastIcon" class="material-symbols-outlined text-green-400">check_circle</span>
    <span id="toastText" class="font-medium text-sm"></span>
</div>

<script>
const TICKET_ID = <?php echo $ticket_id; ?>;
let currentTicket = null;

document.addEventListener('DOMContentLoaded', function() {
    loadTicket();
    loadCannedResponses();
    
    // Reply form handler
    document.getElementById('replyForm').addEventListener('submit', function(e) {
        e.preventDefault();
        sendReply();
    });
    
    // Close dropdowns on outside click
    document.addEventListener('click', function(e) {
        if (!e.target.closest('#statusDropdownWrap')) {
            document.getElementById('statusDropdown').classList.add('hidden');
        }
        if (!e.target.closest('.relative')) {
            document.getElementById('cannedDropdown').classList.add('hidden');
        }
    });
    
    // Keyboard shortcut: Ctrl+Enter to send
    document.getElementById('messageInput').addEventListener('keydown', function(e) {
        if (e.ctrlKey && e.key === 'Enter') {
            sendReply();
        }
    });
});

// Toggle dropdown
function toggleDropdown(id) {
    const el = document.getElementById(id);
    el.classList.toggle('hidden');
}

// Load Ticket Data
function loadTicket() {
    fetch(`api.php?action=get&id=${TICKET_ID}`)
        .then(res => res.json())
        .then(data => {
            if (data.success) {
                currentTicket = data.ticket;
                renderTicketInfo(data.ticket);
                renderMessages(data.messages);
            } else {
                alert('Error: ' + data.message);
                window.location = 'index.php';
            }
        });
}

// Render Ticket Info
function renderTicketInfo(t) {
    document.getElementById('ticketNumber').textContent = t.ticket_number;
    document.getElementById('ticketSubject').textContent = t.subject;
    
    // Status button
    const statusConfig = {
        'open': { bg: 'bg-orange-100 border-orange-200', text: 'text-orange-700', label: 'เปิดใหม่', icon: 'mark_email_unread' },
        'pending': { bg: 'bg-yellow-100 border-yellow-200', text: 'text-yellow-700', label: 'รอดำเนินการ', icon: 'schedule' },
        'in_progress': { bg: 'bg-blue-100 border-blue-200', text: 'text-blue-700', label: 'กำลังดำเนินการ', icon: 'pending_actions' },
        'resolved': { bg: 'bg-emerald-100 border-emerald-200', text: 'text-emerald-700', label: 'แก้ไขแล้ว', icon: 'check_circle' },
        'closed': { bg: 'bg-gray-100 border-gray-200', text: 'text-gray-500', label: 'ปิดแล้ว', icon: 'lock' }
    };
    const status = statusConfig[t.status] || statusConfig['open'];
    
    const statusBtn = document.getElementById('statusBtn');
    statusBtn.className = `flex items-center gap-2 px-5 py-2.5 rounded-full font-bold text-sm transition-all shadow-sm border ${status.bg} ${status.text}`;
    document.getElementById('statusIcon').textContent = status.icon;
    document.getElementById('statusLabel').textContent = status.label;
    
    // Category
    if (t.category_name) {
        document.getElementById('ticketCategory').innerHTML = `
            <span class="inline-flex items-center gap-1.5 px-3 py-1.5 rounded-full text-xs font-bold" style="background: ${t.category_color}15; color: ${t.category_color}">
                <span class="material-symbols-outlined text-sm">${t.category_icon || 'help'}</span>
                ${escapeHtml(t.category_name)}
            </span>`;
    }
    
    // Priority buttons
    document.querySelectorAll('.priority-btn').forEach(btn => {
        const p = btn.dataset.priority;
        const isActive = p === t.priority;
        const colors = {
            'low': isActive ? 'bg-gray-200 text-gray-700 border-gray-300' : 'bg-white text-gray-400 border-gray-200 hover:bg-gray-50',
            'medium': isActive ? 'bg-yellow-100 text-yellow-700 border-yellow-300' : 'bg-white text-gray-400 border-gray-200 hover:bg-gray-50',
            'high': isActive ? 'bg-orange-100 text-orange-700 border-orange-300' : 'bg-white text-gray-400 border-gray-200 hover:bg-gray-50',
            'urgent': isActive ? 'bg-red-100 text-red-700 border-red-300' : 'bg-white text-gray-400 border-gray-200 hover:bg-gray-50'
        };
        btn.className = `priority-btn px-3 py-1.5 rounded-full text-xs font-bold transition-all border ${colors[p]}`;
    });
    
    // Assigned Admin
    document.getElementById('assignedAdmin').value = t.assigned_admin_id || '';
    
    // Timestamps
    document.getElementById('createdAt').textContent = t.created_at_formatted || '-';
    document.getElementById('lastReplyAt').textContent = t.last_reply_at ? formatDateTime(t.last_reply_at) : '-';
    
    // Customer Info
    document.getElementById('customerInfo').innerHTML = `
        <div class="flex items-center gap-3">
            <div class="w-12 h-12 rounded-2xl bg-gray-100 flex items-center justify-center overflow-hidden">
                ${t.user_avatar ? `<img src="../../../${t.user_avatar}" class="w-full h-full object-cover">` : `<span class="material-symbols-outlined text-2xl text-gray-400">person</span>`}
            </div>
            <div>
                <p class="font-bold text-gray-800">${escapeHtml(t.user_name || '-')}</p>
                <p class="text-xs text-gray-400">${escapeHtml(t.user_email || '')}</p>
            </div>
        </div>
        ${t.user_phone ? `
            <a href="tel:${t.user_phone}" class="flex items-center gap-2 px-4 py-2.5 bg-gray-100 rounded-xl text-sm font-medium text-gray-600 hover:bg-gray-200 transition-all">
                <span class="material-symbols-outlined text-lg">call</span>
                ${t.user_phone}
            </a>
        ` : ''}
        <a href="../users/form.php?id=${t.user_id}" class="flex items-center gap-2 px-4 py-2.5 bg-blue-50 rounded-xl text-sm font-medium text-blue-600 hover:bg-blue-100 transition-all">
            <span class="material-symbols-outlined text-lg">open_in_new</span>
            ดูโปรไฟล์ลูกค้า
        </a>
    `;
    
    // Order Info (if exists)
    if (t.order_number) {
        document.getElementById('orderCard').classList.remove('hidden');
        const orderStatusColors = {
            'pending_payment': 'bg-yellow-100 text-yellow-700',
            'pending_slip_check': 'bg-orange-100 text-orange-700',
            'paid': 'bg-blue-100 text-blue-700',
            'shipping': 'bg-purple-100 text-purple-700',
            'completed': 'bg-emerald-100 text-emerald-700',
            'cancelled': 'bg-red-100 text-red-700'
        };
        const orderStatusColor = orderStatusColors[t.order_status] || 'bg-gray-100 text-gray-700';
        
        document.getElementById('orderInfo').innerHTML = `
            <div class="flex items-center justify-between">
                <span class="text-xs text-gray-400">เลขที่</span>
                <span class="font-bold text-sm text-gray-800">${t.order_number}</span>
            </div>
            <div class="flex items-center justify-between">
                <span class="text-xs text-gray-400">ยอดรวม</span>
                <span class="font-bold text-sm text-gray-800">฿${parseFloat(t.order_total || 0).toLocaleString()}</span>
            </div>
            <div class="flex items-center justify-between">
                <span class="text-xs text-gray-400">สถานะ</span>
                <span class="text-xs font-bold px-2 py-1 rounded-full ${orderStatusColor}">${t.order_status}</span>
            </div>
            <a href="../orders/detail.php?id=${t.order_id}" class="flex items-center justify-center gap-2 w-full mt-3 px-4 py-2.5 bg-purple-50 rounded-xl text-sm font-bold text-purple-600 hover:bg-purple-100 transition-all">
                <span class="material-symbols-outlined text-lg">receipt_long</span>
                ดูรายละเอียดออเดอร์
            </a>
        `;
    }
}

// Render Messages
function renderMessages(messages) {
    const container = document.getElementById('chatContainer');
    
    if (messages.length === 0) {
        container.innerHTML = `
            <div class="text-center text-gray-400 py-12">
                <span class="material-symbols-outlined text-5xl text-gray-300">chat_bubble</span>
                <p class="mt-3 font-medium">ยังไม่มีข้อความ</p>
            </div>`;
        return;
    }
    
    let html = '';
    let lastDate = '';
    
    messages.forEach((m, idx) => {
        // Date separator
        const msgDate = m.created_at.split(' ')[0];
        if (msgDate !== lastDate) {
            html += `
                <div class="flex items-center gap-3 my-6">
                    <div class="flex-1 h-px bg-gray-200"></div>
                    <span class="text-xs font-medium text-gray-400 px-3">${formatDate(m.created_at)}</span>
                    <div class="flex-1 h-px bg-gray-200"></div>
                </div>`;
            lastDate = msgDate;
        }
        
        // System message
        if (m.sender_type === 'system') {
            html += `
                <div class="chat-bubble system mx-auto flex items-center justify-center gap-2">
                    <span class="material-symbols-outlined text-sm">info</span>
                    ${escapeHtml(m.message)}
                </div>`;
            return;
        }
        
        // Internal note
        if (m.is_internal == 1) {
            html += `
                <div class="chat-bubble internal ml-auto flex flex-col">
                    <div class="flex items-center gap-2 mb-1">
                        <span class="material-symbols-outlined text-sm text-yellow-600">lock</span>
                        <span class="text-xs font-bold text-yellow-700">Note ภายใน</span>
                        <span class="text-xs text-yellow-600">• ${m.sender_name || 'Admin'}</span>
                    </div>
                    <p class="text-sm text-yellow-800 whitespace-pre-wrap">${escapeHtml(m.message)}</p>
                    <span class="text-[10px] text-yellow-500 mt-2 text-right">${formatTime(m.created_at)}</span>
                </div>`;
            return;
        }
        
        // Regular message
        const isUser = m.sender_type === 'user';
        const bubbleClass = isUser ? 'user' : 'admin';
        const avatarHtml = isUser 
            ? (m.sender_avatar 
                ? `<img src="../../../${m.sender_avatar}" class="w-full h-full object-cover">` 
                : `<span class="material-symbols-outlined text-gray-400">person</span>`)
            : `<span class="material-symbols-outlined text-white">support_agent</span>`;
        const avatarBg = isUser ? 'bg-gray-100' : 'bg-[#e60000]';
        
        html += `
            <div class="flex ${isUser ? 'justify-start' : 'justify-end'} items-end gap-2">
                ${isUser ? `<div class="w-8 h-8 rounded-xl ${avatarBg} flex items-center justify-center overflow-hidden shrink-0">${avatarHtml}</div>` : ''}
                <div class="chat-bubble ${bubbleClass}">
                    <p class="text-sm whitespace-pre-wrap">${escapeHtml(m.message)}</p>
                    ${m.attachments && m.attachments.length > 0 ? renderAttachments(m.attachments) : ''}
                    <div class="flex items-center ${isUser ? 'justify-start' : 'justify-end'} gap-2 mt-2">
                        <span class="text-[10px] ${isUser ? 'text-gray-400' : 'text-white/70'}">${formatTime(m.created_at)}</span>
                    </div>
                </div>
                ${!isUser ? `<div class="w-8 h-8 rounded-xl ${avatarBg} flex items-center justify-center overflow-hidden shrink-0">${avatarHtml}</div>` : ''}
            </div>`;
    });
    
    container.innerHTML = html;
    container.scrollTop = container.scrollHeight;
}

// Render Attachments
function renderAttachments(attachments) {
    let html = '<div class="mt-3 space-y-2">';
    attachments.forEach(a => {
        const isImage = /\.(jpg|jpeg|png|gif|webp)$/i.test(a.filename);
        if (isImage) {
            html += `
                <a href="../../../${a.path}" target="_blank" class="block">
                    <img src="../../../${a.path}" class="max-w-[200px] rounded-lg border border-white/20" alt="${escapeHtml(a.filename)}">
                </a>`;
        } else {
            html += `
                <a href="../../../${a.path}" target="_blank" class="flex items-center gap-2 px-3 py-2 bg-white/10 rounded-lg hover:bg-white/20 transition-all">
                    <span class="material-symbols-outlined text-sm">attachment</span>
                    <span class="text-xs truncate">${escapeHtml(a.filename)}</span>
                </a>`;
        }
    });
    html += '</div>';
    return html;
}

// Send Reply
function sendReply() {
    const form = document.getElementById('replyForm');
    const formData = new FormData(form);
    formData.append('action', 'reply');
    
    const message = formData.get('message').trim();
    if (!message) {
        showToast('กรุณากรอกข้อความ', 'error', 'text-red-400');
        return;
    }
    
    const sendBtn = document.getElementById('sendBtn');
    sendBtn.disabled = true;
    sendBtn.innerHTML = '<span class="material-symbols-outlined animate-spin">progress_activity</span>';
    
    fetch('api.php', {
        method: 'POST',
        body: formData
    })
    .then(res => res.json())
    .then(data => {
        if (data.success) {
            document.getElementById('messageInput').value = '';
            document.getElementById('fileNames').textContent = '';
            form.querySelector('input[type="file"]').value = '';
            form.querySelector('input[name="is_internal"]').checked = false;
            loadTicket();
            showToast('ส่งข้อความเรียบร้อย', 'check_circle', 'text-green-400');
        } else {
            showToast('Error: ' + data.message, 'error', 'text-red-400');
        }
    })
    .finally(() => {
        sendBtn.disabled = false;
        sendBtn.innerHTML = '<span class="material-symbols-outlined">send</span> ส่ง';
    });
}

// Update Status
function updateStatus(status) {
    document.getElementById('statusDropdown').classList.add('hidden');
    
    fetch('api.php', {
        method: 'POST',
        headers: { 'Content-Type': 'application/x-www-form-urlencoded' },
        body: new URLSearchParams({ action: 'update_status', ticket_id: TICKET_ID, status: status })
    })
    .then(res => res.json())
    .then(data => {
        if (data.success) {
            loadTicket();
            showToast('อัปเดตสถานะเรียบร้อย', 'check_circle', 'text-green-400');
        } else {
            showToast('Error: ' + data.message, 'error', 'text-red-400');
        }
    });
}

// Update Priority
function updatePriority(priority) {
    fetch('api.php', {
        method: 'POST',
        headers: { 'Content-Type': 'application/x-www-form-urlencoded' },
        body: new URLSearchParams({ action: 'update_priority', ticket_id: TICKET_ID, priority: priority })
    })
    .then(res => res.json())
    .then(data => {
        if (data.success) {
            currentTicket.priority = priority;
            renderTicketInfo(currentTicket);
            showToast('อัปเดตความเร่งด่วนเรียบร้อย', 'check_circle', 'text-green-400');
        }
    });
}

// Update Assignment
function updateAssignment(adminId) {
    fetch('api.php', {
        method: 'POST',
        headers: { 'Content-Type': 'application/x-www-form-urlencoded' },
        body: new URLSearchParams({ action: 'assign', ticket_id: TICKET_ID, admin_id: adminId })
    })
    .then(res => res.json())
    .then(data => {
        if (data.success) {
            showToast('มอบหมายเรียบร้อย', 'check_circle', 'text-green-400');
        }
    });
}

// Load Canned Responses
function loadCannedResponses() {
    const categoryId = currentTicket?.category_id || '';
    fetch(`api.php?action=get_canned&category_id=${categoryId}`)
        .then(res => res.json())
        .then(data => {
            if (data.success) {
                renderCannedResponses(data.data);
            }
        });
}

// Render Canned Responses
function renderCannedResponses(responses) {
    const container = document.getElementById('cannedList');
    if (responses.length === 0) {
        container.innerHTML = '<div class="p-4 text-center text-gray-400 text-sm">ไม่มีข้อความสำเร็จรูป</div>';
        return;
    }
    
    let html = '';
    responses.forEach(r => {
        html += `
            <button type="button" onclick="useCanned(${r.id}, '${escapeHtml(r.content).replace(/'/g, "\\'")}'))" 
                    class="w-full text-left px-4 py-3 hover:bg-gray-50 transition-all border-b border-gray-50 last:border-0">
                <p class="font-bold text-sm text-gray-700">${escapeHtml(r.title)}</p>
                <p class="text-xs text-gray-400 mt-1 line-clamp-2">${escapeHtml(r.content)}</p>
                ${r.shortcut ? `<span class="inline-block mt-1 text-[10px] bg-gray-100 text-gray-500 px-2 py-0.5 rounded-full font-mono">${r.shortcut}</span>` : ''}
            </button>`;
    });
    container.innerHTML = html;
}

// Use Canned Response
function useCanned(id, content) {
    document.getElementById('messageInput').value = content;
    document.getElementById('cannedDropdown').classList.add('hidden');
    
    // Track usage
    fetch('api.php', {
        method: 'POST',
        headers: { 'Content-Type': 'application/x-www-form-urlencoded' },
        body: new URLSearchParams({ action: 'use_canned', id: id })
    });
}

// Show file names
function showFileNames(input) {
    const names = Array.from(input.files).map(f => f.name).join(', ');
    document.getElementById('fileNames').textContent = names;
}

// Helpers
function escapeHtml(text) {
    if (!text) return '';
    const div = document.createElement('div');
    div.textContent = text;
    return div.innerHTML;
}

function formatDate(datetime) {
    const d = new Date(datetime);
    const thaiMonths = ['ม.ค.', 'ก.พ.', 'มี.ค.', 'เม.ย.', 'พ.ค.', 'มิ.ย.', 'ก.ค.', 'ส.ค.', 'ก.ย.', 'ต.ค.', 'พ.ย.', 'ธ.ค.'];
    return `${d.getDate()} ${thaiMonths[d.getMonth()]} ${d.getFullYear() + 543 - 2500}`;
}

function formatTime(datetime) {
    const d = new Date(datetime);
    return d.toTimeString().substring(0, 5);
}

function formatDateTime(datetime) {
    return formatDate(datetime) + ' ' + formatTime(datetime);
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
</script>

<?php require_once '../../includes/footer.php'; ?>
