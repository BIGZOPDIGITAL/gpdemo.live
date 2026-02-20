<?php
/**
 * GP.Parts — Support Ticket Detail (User Frontend)
 * หน้าดูรายละเอียด Ticket และแชทกับทีมงาน
 * Path: /support-ticket-detail.php
 * 
 * ⚠️ REQUIRED LOGIN
 */

session_start();
require_once 'config/database.php';
require_once 'includes/functions.php';

// ══════════════════════════════════════════════════════════════
// AUTHENTICATION CHECK
// ══════════════════════════════════════════════════════════════
if (!isset($_SESSION['user_id'])) {
    $current_url = urlencode($_SERVER['REQUEST_URI']);
    header("Location: login.php?redirect=$current_url");
    exit();
}

$user_id = (int)$_SESSION['user_id'];
$ticket_id = (int)($_GET['id'] ?? 0);

if (!$ticket_id) {
    header("Location: support-tickets.php");
    exit();
}

// ══════════════════════════════════════════════════════════════
// FETCH TICKET
// ══════════════════════════════════════════════════════════════
$stmt = $pdo->prepare("
    SELECT t.*, c.name as category_name, c.icon as category_icon,
           o.order_number, o.total_amount as order_total
    FROM support_tickets t
    LEFT JOIN ticket_categories c ON t.category_id = c.id
    LEFT JOIN orders o ON t.order_id = o.id
    WHERE t.id = ? AND t.user_id = ?
");
$stmt->execute([$ticket_id, $user_id]);
$ticket = $stmt->fetch(PDO::FETCH_ASSOC);

if (!$ticket) {
    header("Location: support-tickets.php");
    exit();
}

// ══════════════════════════════════════════════════════════════
// AJAX: GET MESSAGES
// ══════════════════════════════════════════════════════════════
if (isset($_GET['action']) && $_GET['action'] == 'get_messages') {
    header('Content-Type: application/json');
    
    // Mark admin messages as read
    $stmt = $pdo->prepare("UPDATE ticket_messages SET is_read = 1 
                           WHERE ticket_id = ? AND sender_type = 'admin' AND is_read = 0");
    $stmt->execute([$ticket_id]);
    
    // Get messages
    $stmt = $pdo->prepare("SELECT * FROM ticket_messages WHERE ticket_id = ? AND is_internal = 0 ORDER BY created_at ASC");
    $stmt->execute([$ticket_id]);
    $messages = $stmt->fetchAll(PDO::FETCH_ASSOC);
    
    $data = [];
    foreach ($messages as $msg) {
        // Parse attachments JSON
        $attachment = null;
        if (!empty($msg['attachments'])) {
            $att_arr = json_decode($msg['attachments'], true);
            if (!empty($att_arr[0]['path'])) {
                $attachment = $att_arr[0]['path'];
            }
        }
        
        $data[] = [
            'id' => $msg['id'],
            'message' => nl2br(htmlspecialchars($msg['message'])),
            'time' => date('H:i', strtotime($msg['created_at'])),
            'date' => date('d/m/Y', strtotime($msg['created_at'])),
            'is_admin' => ($msg['sender_type'] === 'admin'),
            'is_me' => ($msg['sender_type'] === 'user'),
            'attachment' => $attachment,
        ];
    }
    
    echo json_encode(['success' => true, 'data' => $data]);
    exit();
}

// ══════════════════════════════════════════════════════════════
// POST: SEND MESSAGE
// ══════════════════════════════════════════════════════════════
if ($_SERVER['REQUEST_METHOD'] == 'POST' && ($_POST['action'] ?? '') == 'send_message') {
    header('Content-Type: application/json');
    
    // Check if ticket is closed
    if ($ticket['status'] === 'closed') {
        echo json_encode(['success' => false, 'message' => 'Ticket นี้ปิดแล้ว ไม่สามารถส่งข้อความได้']);
        exit();
    }
    
    $message = trim($_POST['message'] ?? '');
    
    if (empty($message)) {
        echo json_encode(['success' => false, 'message' => 'กรุณาพิมพ์ข้อความ']);
        exit();
    }
    
    try {
        $attachments = null;
        
        // Handle File Upload
        if (isset($_FILES['attachment']) && $_FILES['attachment']['error'] === 0) {
            $allowed = ['jpg', 'jpeg', 'png', 'gif', 'pdf', 'doc', 'docx'];
            $ext = strtolower(pathinfo($_FILES['attachment']['name'], PATHINFO_EXTENSION));
            
            if (in_array($ext, $allowed) && $_FILES['attachment']['size'] <= 10 * 1024 * 1024) {
                $upload_dir = 'assets/uploads/tickets/';
                if (!is_dir($upload_dir)) mkdir($upload_dir, 0777, true);
                
                $new_name = 'msg_' . $ticket_id . '_' . time() . '_' . uniqid() . '.' . $ext;
                $target = $upload_dir . $new_name;
                
                if (move_uploaded_file($_FILES['attachment']['tmp_name'], $target)) {
                    $attachments = json_encode([
                        ['filename' => $_FILES['attachment']['name'], 'path' => $target, 'size' => $_FILES['attachment']['size']]
                    ]);
                }
            }
        }
        
        // Insert message
        $stmt = $pdo->prepare("INSERT INTO ticket_messages 
            (ticket_id, sender_type, sender_id, message, attachments, is_internal, is_read, created_at) 
            VALUES (?, 'user', ?, ?, ?, 0, 0, NOW())");
        $stmt->execute([$ticket_id, $user_id, $message, $attachments]);
        
        // Update ticket status if it was resolved/closed
        if (in_array($ticket['status'], ['resolved', 'closed'])) {
            $stmt = $pdo->prepare("UPDATE support_tickets SET status = 'open', updated_at = NOW() WHERE id = ?");
            $stmt->execute([$ticket_id]);
        } else {
            // Just update timestamp
            $stmt = $pdo->prepare("UPDATE support_tickets SET updated_at = NOW() WHERE id = ?");
            $stmt->execute([$ticket_id]);
        }
        
        echo json_encode(['success' => true]);
        
    } catch (PDOException $e) {
        echo json_encode(['success' => false, 'message' => 'เกิดข้อผิดพลาด']);
    }
    exit();
}

// ══════════════════════════════════════════════════════════════
// POST: CLOSE TICKET
// ══════════════════════════════════════════════════════════════
if ($_SERVER['REQUEST_METHOD'] == 'POST' && ($_POST['action'] ?? '') == 'close_ticket') {
    header('Content-Type: application/json');
    
    try {
        $stmt = $pdo->prepare("UPDATE support_tickets SET status = 'closed', updated_at = NOW() WHERE id = ? AND user_id = ?");
        $stmt->execute([$ticket_id, $user_id]);
        
        // Add system message
        $stmt = $pdo->prepare("INSERT INTO ticket_messages 
            (ticket_id, sender_type, sender_id, message, is_internal, is_read, created_at) 
            VALUES (?, 'system', 0, 'ลูกค้าปิด Ticket นี้แล้ว', 0, 1, NOW())");
        $stmt->execute([$ticket_id]);
        
        echo json_encode(['success' => true]);
        
    } catch (PDOException $e) {
        echo json_encode(['success' => false, 'message' => 'เกิดข้อผิดพลาด']);
    }
    exit();
}

// Status Labels
$status_labels = [
    'open' => ['label' => 'รอตอบกลับ', 'color' => 'bg-blue-100 text-blue-600', 'icon' => 'schedule'],
    'pending' => ['label' => 'รอข้อมูลเพิ่ม', 'color' => 'bg-yellow-100 text-yellow-700', 'icon' => 'hourglass_empty'],
    'in_progress' => ['label' => 'กำลังดำเนินการ', 'color' => 'bg-purple-100 text-purple-600', 'icon' => 'autorenew'],
    'resolved' => ['label' => 'แก้ไขแล้ว', 'color' => 'bg-green-100 text-green-600', 'icon' => 'check_circle'],
    'closed' => ['label' => 'ปิดแล้ว', 'color' => 'bg-gray-100 text-gray-500', 'icon' => 'lock'],
];

$st = $status_labels[$ticket['status']] ?? ['label' => $ticket['status'], 'color' => 'bg-gray-100 text-gray-500', 'icon' => 'help'];
$is_closed = ($ticket['status'] === 'closed');

$page_title = "Ticket: " . $ticket['ticket_number'];
require_once 'includes/header.php';
?>

<style>
/* Chat Styles */
.chat-container {
    height: calc(100vh - 380px);
    min-height: 350px;
}
@media (max-width: 1023px) {
    .chat-container {
        height: calc(100vh - 320px);
    }
}
.messages-scroll::-webkit-scrollbar { width: 4px; }
.messages-scroll::-webkit-scrollbar-track { background: transparent; }
.messages-scroll::-webkit-scrollbar-thumb { background: #cbd5e1; border-radius: 10px; }
.messages-scroll::-webkit-scrollbar-thumb:hover { background: #94a3b8; }

@keyframes fadeInUp { from { opacity:0; transform:translateY(8px); } to { opacity:1; transform:translateY(0); } }
.animate-fade-in-up { animation: fadeInUp .3s ease-out forwards; }

.bubble-user {
    background: linear-gradient(135deg, #e60000 0%, #cc0000 100%);
}
.bubble-admin {
    background: linear-gradient(135deg, #f8fafc 0%, #f1f5f9 100%);
}
.bubble-system {
    background: #fef3c7;
}
</style>

<main class="bg-[#f8fafc] min-h-screen">
    <div class="w-full max-w-[1440px] mx-auto px-4 md:px-6 py-6 font-sans">
        
        <!-- Breadcrumb -->
        <nav class="flex items-center gap-2 text-sm text-gray-500 mb-6">
            <a href="index.php" class="hover:text-primary transition-colors">หน้าแรก</a>
            <span class="material-symbols-outlined text-[16px]">chevron_right</span>
            <a href="support-tickets.php" class="hover:text-primary transition-colors">Support Tickets</a>
            <span class="material-symbols-outlined text-[16px]">chevron_right</span>
            <span class="text-gray-800 font-medium"><?php echo $ticket['ticket_number']; ?></span>
        </nav>
        
        <div class="flex flex-col lg:flex-row gap-6">
            
            <!-- Sidebar (Desktop Only) -->
            <aside class="hidden lg:block lg:w-1/4 flex-shrink-0">
                <?php require_once 'includes/user_sidebar.php'; ?>
            </aside>

            <!-- Main Content -->
            <div class="flex-1 lg:w-3/4 min-w-0">
                
                <?php if (isset($_GET['created'])): ?>
                    <div class="bg-green-50 text-green-600 p-4 rounded-[20px] font-bold flex items-center gap-2 border border-0 mb-6 text-[14px]">
                        <span class="material-symbols-outlined">check_circle</span> สร้าง Ticket เรียบร้อยแล้ว ทีมงานจะตอบกลับโดยเร็วที่สุด
                    </div>
                <?php endif; ?>
                
                <div class="bg-white rounded-[24px] shadow-xs border border-0 overflow-hidden flex flex-col" style="height: calc(100vh - 180px); min-height: 500px;">
                    
                    <!-- Header -->
                    <div class="p-4 md:p-6 border-b border-gray-100 shrink-0">
                        <div class="flex items-start gap-4">
                            <!-- Back Button (Mobile) -->
                            <a href="support-tickets.php" class="lg:hidden w-10 h-10 bg-gray-100 rounded-full flex items-center justify-center shrink-0">
                                <span class="material-symbols-outlined text-gray-600">arrow_back</span>
                            </a>
                            
                            <!-- Icon -->
                            <div class="w-12 h-12 rounded-2xl bg-gray-100 flex items-center justify-center shrink-0 hidden sm:flex">
                                <span class="material-symbols-outlined text-gray-400"><?php echo $ticket['category_icon'] ?: 'help'; ?></span>
                            </div>
                            
                            <!-- Info -->
                            <div class="flex-1 min-w-0">
                                <div class="flex items-center gap-2 flex-wrap mb-1">
                                    <span class="text-xs font-mono font-bold text-gray-400"><?php echo $ticket['ticket_number']; ?></span>
                                    <span class="text-xs px-2.5 py-1 rounded-full font-bold <?php echo $st['color']; ?> flex items-center gap-1">
                                        <span class="material-symbols-outlined text-[14px]"><?php echo $st['icon']; ?></span>
                                        <?php echo $st['label']; ?>
                                    </span>
                                </div>
                                <h1 class="font-bold text-gray-800 text-lg truncate"><?php echo htmlspecialchars($ticket['subject']); ?></h1>
                                <div class="flex items-center gap-3 mt-1 text-xs text-gray-400">
                                    <?php if ($ticket['category_name']): ?>
                                        <span class="flex items-center gap-1">
                                            <span class="material-symbols-outlined text-[14px]">folder</span>
                                            <?php echo htmlspecialchars($ticket['category_name']); ?>
                                        </span>
                                    <?php endif; ?>
                                    <span class="flex items-center gap-1">
                                        <span class="material-symbols-outlined text-[14px]">schedule</span>
                                        <?php echo date('d/m/y H:i', strtotime($ticket['created_at'])); ?>
                                    </span>
                                </div>
                            </div>
                            
                            <!-- Actions -->
                            <?php if (!$is_closed): ?>
                            <button onclick="closeTicket()" class="px-4 py-2 rounded-full text-xs font-bold border border-gray-200 text-gray-500 hover:bg-gray-50 transition-all hidden sm:flex items-center gap-1">
                                <span class="material-symbols-outlined text-[16px]">check</span>
                                ปิด Ticket
                            </button>
                            <?php endif; ?>
                        </div>
                        
                        <!-- Related Order -->
                        <?php if ($ticket['order_number']): ?>
                        <div class="mt-4 p-3 bg-gray-50 rounded-2xl flex items-center gap-3">
                            <span class="material-symbols-outlined text-gray-500">receipt_long</span>
                            <div class="flex-1">
                                <p class="text-xs text-gray-600 font-bold">เกี่ยวข้องกับคำสั่งซื้อ</p>
                                <p class="text-sm font-bold text-gray-800"><?php echo $ticket['order_number']; ?> - ฿<?php echo number_format($ticket['order_total']); ?></p>
                            </div>
                            <a href="order-detail.php?id=<?php echo $ticket['order_id']; ?>" class="text-xs font-bold text-gray-600 hover:underline">ดูรายละเอียด →</a>
                        </div>
                        <?php endif; ?>
                    </div>
                    
                    <!-- Messages -->
                    <div id="chat-messages" class="flex-1 overflow-y-auto px-4 md:px-6 py-4 space-y-4 bg-gray-50/50 messages-scroll">
                        <div id="chat-loading" class="h-full flex items-center justify-center text-gray-300">
                            <span class="material-symbols-outlined text-4xl animate-pulse">forum</span>
                        </div>
                    </div>
                    
                    <!-- Input -->
                    <?php if (!$is_closed): ?>
                    <div class="px-4 md:px-6 py-4 border-t border-gray-100 bg-white shrink-0">
                        <form id="chat-form" class="flex items-end gap-3" enctype="multipart/form-data">
                            <input type="hidden" name="action" value="send_message">
                            
                            <div class="flex-1 relative">
                                <textarea id="chat-input" name="message" rows="1" placeholder="พิมพ์ข้อความ..." 
                                          class="w-full bg-gray-100 border-none rounded-[20px] px-5 py-3 pr-12 text-sm resize-none focus:ring-2 focus:ring-[#e60000] focus:bg-white transition-all max-h-[120px]"></textarea>
                                
                                <!-- Attachment Button -->
                                <label class="absolute right-3 bottom-3 cursor-pointer text-gray-400 hover:text-[#e60000] transition-colors">
                                    <span class="material-symbols-outlined text-[20px]">attach_file</span>
                                    <input type="file" name="attachment" id="msg-attachment" accept=".jpg,.jpeg,.png,.gif,.pdf,.doc,.docx" class="hidden">
                                </label>
                            </div>
                            
                            <button type="submit" id="send-btn" class="w-12 h-12 bg-[#e60000] hover:bg-red-700 rounded-full flex items-center justify-center transition-all shrink-0 shadow-lg">
                                <span class="material-symbols-outlined text-white">send</span>
                            </button>
                        </form>
                        
                        <!-- Attachment Preview -->
                        <div id="attachment-preview" class="hidden mt-2 p-2 bg-gray-100 rounded-xl flex items-center gap-2">
                            <span class="material-symbols-outlined text-gray-400">description</span>
                            <span id="attachment-name" class="text-xs text-gray-600 flex-1 truncate"></span>
                            <button type="button" onclick="clearAttachment()" class="text-red-500 hover:text-red-700">
                                <span class="material-symbols-outlined text-[18px]">close</span>
                            </button>
                        </div>
                    </div>
                    <?php else: ?>
                    <div class="px-6 py-4 border-t border-gray-100 bg-gray-50 text-center">
                        <p class="text-gray-500 text-sm">
                            <span class="material-symbols-outlined text-[18px] align-middle">lock</span>
                            Ticket นี้ปิดแล้ว หากต้องการความช่วยเหลือเพิ่มเติม กรุณา
                            <a href="support-tickets.php" class="text-[#e60000] font-bold hover:underline">สร้าง Ticket ใหม่</a>
                        </p>
                    </div>
                    <?php endif; ?>
                    
                </div>
                
            </div>
        </div>
    </div>
</main>

<script>
// ══════════════════════════════════════════════════════════════
// CHAT SYSTEM
// ══════════════════════════════════════════════════════════════
const ticketId = <?php echo $ticket_id; ?>;
const isClosed = <?php echo $is_closed ? 'true' : 'false'; ?>;

const chatMessages = document.getElementById('chat-messages');
const chatForm = document.getElementById('chat-form');
const chatInput = document.getElementById('chat-input');
const sendBtn = document.getElementById('send-btn');
const msgAttachment = document.getElementById('msg-attachment');
const attachmentPreview = document.getElementById('attachment-preview');
const attachmentName = document.getElementById('attachment-name');

let lastHtml = '';
let chatInterval = null;

// Auto-resize textarea
if (chatInput) {
    chatInput.addEventListener('input', function() {
        this.style.height = 'auto';
        this.style.height = Math.min(this.scrollHeight, 120) + 'px';
    });
}

// Attachment handling
if (msgAttachment) {
    msgAttachment.addEventListener('change', function() {
        if (this.files.length > 0) {
            attachmentName.textContent = this.files[0].name;
            attachmentPreview.classList.remove('hidden');
        }
    });
}

function clearAttachment() {
    msgAttachment.value = '';
    attachmentPreview.classList.add('hidden');
}

// Load Messages
function loadMessages() {
    fetch(`support-ticket-detail.php?id=${ticketId}&action=get_messages`)
        .then(r => r.json())
        .then(data => {
            if (!data.success) return;
            
            document.getElementById('chat-loading')?.classList.add('hidden');
            renderMessages(data.data);
        })
        .catch(err => console.error('Error loading messages:', err));
}

// Render Messages
function renderMessages(messages) {
    let html = '';
    let currentDate = '';
    
    if (messages.length === 0) {
        html = `<div class="h-full flex flex-col items-center justify-center text-gray-300 py-10">
            <span class="material-symbols-outlined text-5xl mb-3">chat_bubble_outline</span>
            <p class="text-sm">ยังไม่มีข้อความ</p>
        </div>`;
    } else {
        messages.forEach(msg => {
            // Date separator
            if (msg.date !== currentDate) {
                currentDate = msg.date;
                html += `<div class="flex items-center justify-center my-4">
                    <div class="px-3 py-1 bg-gray-200 rounded-full text-[10px] font-bold text-gray-500">${msg.date}</div>
                </div>`;
            }
            
            // System message
            if (!msg.is_me && !msg.is_admin) {
                html += `<div class="flex justify-center animate-fade-in-up">
                    <div class="px-4 py-2 bubble-system text-yellow-800 text-xs font-bold rounded-full">
                        ${msg.message}
                    </div>
                </div>`;
                return;
            }
            
            const align = msg.is_me ? 'justify-end' : 'justify-start';
            const bubble = msg.is_me
                ? 'bubble-user text-white rounded-2xl rounded-tr-sm'
                : 'bubble-admin border border-gray-200 text-gray-800 rounded-2xl rounded-tl-sm';
            
            let attachmentHtml = '';
            if (msg.attachment) {
                const isImage = /\.(jpg|jpeg|png|gif)$/i.test(msg.attachment);
                if (isImage) {
                    attachmentHtml = `<a href="${msg.attachment}" target="_blank" class="block mt-2">
                        <img src="${msg.attachment}" class="max-w-[200px] rounded-lg border border-white/20" alt="Attachment">
                    </a>`;
                } else {
                    attachmentHtml = `<a href="${msg.attachment}" target="_blank" class="flex items-center gap-2 mt-2 text-xs ${msg.is_me ? 'text-white/80' : 'text-blue-600'} hover:underline">
                        <span class="material-symbols-outlined text-[16px]">attachment</span>
                        ดูไฟล์แนบ
                    </a>`;
                }
            }
            
            html += `<div class="flex w-full ${align} animate-fade-in-up">
                <div class="max-w-[80%] flex flex-col ${msg.is_me ? 'items-end' : 'items-start'}">
                    ${!msg.is_me ? `<span class="text-[10px] font-bold text-gray-400 mb-1 px-2">ทีมงาน GP.Parts</span>` : ''}
                    <div class="px-4 py-3 text-sm leading-relaxed ${bubble} shadow-xs">
                        ${msg.message}
                        ${attachmentHtml}
                    </div>
                    <span class="text-[10px] text-gray-400 mt-1 px-1">${msg.time}</span>
                </div>
            </div>`;
        });
    }
    
    if (html !== lastHtml) {
        chatMessages.innerHTML = html;
        lastHtml = html;
        scrollToBottom();
    }
}

function scrollToBottom() {
    chatMessages.scrollTop = chatMessages.scrollHeight;
}

// Handle Submit
if (chatForm && !isClosed) {
    chatForm.addEventListener('submit', function(e) {
        e.preventDefault();
        
        const message = chatInput.value.trim();
        if (!message && !msgAttachment.files.length) return;
        
        const formData = new FormData(chatForm);
        chatInput.disabled = true;
        sendBtn.disabled = true;
        
        fetch(`support-ticket-detail.php?id=${ticketId}`, {
            method: 'POST',
            body: formData
        })
        .then(r => r.json())
        .then(data => {
            if (data.success) {
                chatInput.value = '';
                chatInput.style.height = 'auto';
                clearAttachment();
                lastHtml = '';
                loadMessages();
            } else {
                alert(data.message || 'เกิดข้อผิดพลาด');
            }
        })
        .catch(err => {
            console.error('Error:', err);
            alert('เกิดข้อผิดพลาดในการส่งข้อความ');
        })
        .finally(() => {
            chatInput.disabled = false;
            sendBtn.disabled = false;
            chatInput.focus();
        });
    });
    
    // Enter to submit (Shift+Enter for new line)
    chatInput.addEventListener('keydown', function(e) {
        if (e.key === 'Enter' && !e.shiftKey) {
            e.preventDefault();
            chatForm.dispatchEvent(new Event('submit'));
        }
    });
}

// Close Ticket
function closeTicket() {
    if (!confirm('คุณต้องการปิด Ticket นี้หรือไม่?')) return;
    
    fetch(`support-ticket-detail.php?id=${ticketId}`, {
        method: 'POST',
        headers: { 'Content-Type': 'application/x-www-form-urlencoded' },
        body: 'action=close_ticket'
    })
    .then(r => r.json())
    .then(data => {
        if (data.success) {
            location.reload();
        } else {
            alert(data.message || 'เกิดข้อผิดพลาด');
        }
    });
}

// Initialize
loadMessages();
if (!isClosed) {
    chatInterval = setInterval(loadMessages, 5000); // Poll every 5 seconds
}
</script>

<?php require_once 'includes/footer.php'; ?>