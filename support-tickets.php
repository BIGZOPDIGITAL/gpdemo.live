<?php
/**
 * GP.Parts — Support Tickets (User Frontend)
 * หน้า Support Tickets สำหรับผู้ใช้งาน
 * Path: /support-tickets.php
 * * ⚠️ REQUIRED LOGIN
 */

session_start();
require_once 'config/database.php';
require_once 'includes/functions.php';

// ══════════════════════════════════════════════════════════════
// AUTHENTICATION CHECK (บังคับ Login)
// ══════════════════════════════════════════════════════════════
if (!isset($_SESSION['user_id'])) {
    $current_url = urlencode($_SERVER['REQUEST_URI']);
    header("Location: login.php?redirect=$current_url");
    exit();
}

$user_id = (int)$_SESSION['user_id'];
$success = '';
$error = '';

// ══════════════════════════════════════════════════════════════
// HANDLE FORM SUBMISSIONS
// ══════════════════════════════════════════════════════════════

// สร้าง Ticket ใหม่
if ($_SERVER['REQUEST_METHOD'] == 'POST' && ($_POST['action'] ?? '') == 'create_ticket') {
    $category_id = (int)($_POST['category_id'] ?? 0);
    $subject = trim($_POST['subject'] ?? '');
    $message = trim($_POST['message'] ?? '');
    $order_id = !empty($_POST['order_id']) ? (int)$_POST['order_id'] : null;
    
    if (empty($subject) || empty($message) || $category_id <= 0) {
        $error = 'กรุณากรอกข้อมูลให้ครบถ้วน';
    } else {
        try {
            $pdo->beginTransaction();
            
            // สร้าง Ticket Number
            $date_part = date('Ymd');
            $stmt = $pdo->query("SELECT COUNT(*) + 1 as next_num FROM support_tickets WHERE DATE(created_at) = CURDATE()");
            $next_num = str_pad($stmt->fetchColumn(), 3, '0', STR_PAD_LEFT);
            $ticket_number = "TK-{$date_part}-{$next_num}";
            
            // Insert Ticket
            $stmt = $pdo->prepare("INSERT INTO support_tickets 
                (ticket_number, user_id, category_id, order_id, subject, status, priority, created_at, updated_at) 
                VALUES (?, ?, ?, ?, ?, 'open', 'medium', NOW(), NOW())");
            $stmt->execute([$ticket_number, $user_id, $category_id, $order_id, $subject]);
            $ticket_id = $pdo->lastInsertId();
            
            // Insert First Message
            $stmt = $pdo->prepare("INSERT INTO ticket_messages 
                (ticket_id, sender_type, sender_id, message, is_internal, is_read, created_at) 
                VALUES (?, 'user', ?, ?, 0, 1, NOW())");
            $stmt->execute([$ticket_id, $user_id, $message]);
            $message_id = $pdo->lastInsertId();
            
            // Handle File Upload (แก้ไขส่วนนี้แล้ว)
            if (isset($_FILES['attachment']) && $_FILES['attachment']['error'] === 0) {
                $allowed = ['jpg', 'jpeg', 'png', 'gif', 'pdf', 'doc', 'docx'];
                $ext = strtolower(pathinfo($_FILES['attachment']['name'], PATHINFO_EXTENSION));
                
                if (in_array($ext, $allowed) && $_FILES['attachment']['size'] <= 10 * 1024 * 1024) {
                    $upload_dir = 'assets/uploads/tickets/';
                    if (!is_dir($upload_dir)) mkdir($upload_dir, 0777, true);
                    
                    $new_name = 'ticket_' . $ticket_id . '_' . time() . '_' . uniqid() . '.' . $ext;
                    $target = $upload_dir . $new_name;
                    
                    if (move_uploaded_file($_FILES['attachment']['tmp_name'], $target)) {
                        // สร้างรูปแบบ JSON Array สำหรับ attachments ตามโครงสร้างฐานข้อมูล
                        $attachment_data = [[
                            'filename' => $_FILES['attachment']['name'],
                            'path' => $target,
                            'size' => $_FILES['attachment']['size']
                        ]];
                        $json_attachments = json_encode($attachment_data, JSON_UNESCAPED_UNICODE);

                        // Update message with attachments (JSON)
                        $stmt = $pdo->prepare("UPDATE ticket_messages SET attachments = ? WHERE id = ?");
                        $stmt->execute([$json_attachments, $message_id]);
                    }
                }
            }
            
            $pdo->commit();
            $success = 'สร้าง Ticket เรียบร้อยแล้ว หมายเลข: ' . $ticket_number;
            
            // Redirect to ticket detail
            header("Location: support-ticket-detail.php?id=" . $ticket_id . "&created=1");
            exit();
            
        } catch (PDOException $e) {
            $pdo->rollBack();
            $error = 'เกิดข้อผิดพลาด: ' . $e->getMessage();
        }
    }
}

// ══════════════════════════════════════════════════════════════
// FETCH DATA
// ══════════════════════════════════════════════════════════════

// ดึง Categories
$categories = $pdo->query("SELECT * FROM ticket_categories ORDER BY sort_order")->fetchAll(PDO::FETCH_ASSOC);

// ดึง User's Orders (สำหรับ Link กับ Ticket)
$stmt = $pdo->prepare("SELECT id, order_number, total_amount, created_at FROM orders WHERE user_id = ? ORDER BY created_at DESC LIMIT 20");
$stmt->execute([$user_id]);
$user_orders = $stmt->fetchAll(PDO::FETCH_ASSOC);

// ดึง Tickets ของ User
$status_filter = $_GET['status'] ?? '';
$where_status = '';
$params = [$user_id];

if ($status_filter && in_array($status_filter, ['open', 'pending', 'in_progress', 'resolved', 'closed'])) {
    $where_status = " AND t.status = ?";
    $params[] = $status_filter;
}

$stmt = $pdo->prepare("
    SELECT t.*, 
           c.name as category_name, c.icon as category_icon,
           (SELECT COUNT(*) FROM ticket_messages tm 
            WHERE tm.ticket_id = t.id AND tm.sender_type = 'admin' AND tm.is_read = 0) as unread_count,
           (SELECT message FROM ticket_messages 
            WHERE ticket_id = t.id ORDER BY created_at DESC LIMIT 1) as last_message,
           (SELECT created_at FROM ticket_messages 
            WHERE ticket_id = t.id ORDER BY created_at DESC LIMIT 1) as last_message_at
    FROM support_tickets t
    LEFT JOIN ticket_categories c ON t.category_id = c.id
    WHERE t.user_id = ? {$where_status}
    ORDER BY t.updated_at DESC
");
$stmt->execute($params);
$tickets = $stmt->fetchAll(PDO::FETCH_ASSOC);

// นับตาม Status
$stmt = $pdo->prepare("SELECT status, COUNT(*) as cnt FROM support_tickets WHERE user_id = ? GROUP BY status");
$stmt->execute([$user_id]);
$status_counts = [];
while ($row = $stmt->fetch()) {
    $status_counts[$row['status']] = $row['cnt'];
}

// Status Labels
$status_labels = [
    'open' => ['label' => 'รอตอบกลับ', 'color' => 'bg-blue-100 text-blue-600'],
    'pending' => ['label' => 'รอข้อมูลเพิ่ม', 'color' => 'bg-yellow-100 text-yellow-700'],
    'in_progress' => ['label' => 'กำลังดำเนินการ', 'color' => 'bg-purple-100 text-purple-600'],
    'resolved' => ['label' => 'แก้ไขแล้ว', 'color' => 'bg-green-100 text-green-600'],
    'closed' => ['label' => 'ปิดแล้ว', 'color' => 'bg-gray-100 text-gray-500'],
];

$page_title = "Support Tickets";
require_once 'includes/header.php';
?>

<style>
/* Ticket Item */
.ticket-item {
    transition: all .2s;
}
.ticket-item:hover {
    background: #fef2f2;
    border-color: #fecaca;
}
/* Modal Styles */
.modal-overlay {
    opacity: 0;
    visibility: hidden;
    pointer-events: none;
    transition: all 0.3s ease;
}
.modal-overlay.active {
    opacity: 1;
    visibility: visible;
    pointer-events: auto;
}
.modal-content {
    transform: translateY(20px) scale(0.95);
    transition: all 0.3s cubic-bezier(0.4, 0, 0.2, 1);
}
.modal-overlay.active .modal-content {
    transform: translateY(0) scale(1);
}
</style>

<main class="bg-[#f8fafc] min-h-screen">
    <div class="w-full max-w-[1440px] mx-auto px-4 md:px-6 py-6 font-sans">
        
        <nav class="flex items-center gap-2 text-sm text-gray-500 mb-6">
            <a href="index.php" class="hover:text-primary transition-colors">หน้าแรก</a>
            <span class="material-symbols-outlined text-[16px]">chevron_right</span>
            <span class="text-gray-800 font-medium">Support Tickets</span>
        </nav>
        
        <div class="flex flex-col lg:flex-row gap-6">
            
            <aside class="hidden lg:block lg:w-1/4 flex-shrink-0">
                <?php require_once 'includes/user_sidebar.php'; ?>
            </aside>

            <div class="flex-1 lg:w-3/4 min-w-0 space-y-6">
                
                <?php if($success): ?>
                    <div class="bg-green-50 text-green-600 p-4 rounded-[20px] font-bold flex items-center gap-2 border border-green-200">
                        <span class="material-symbols-outlined">check_circle</span> <?php echo $success; ?>
                    </div>
                <?php endif; ?>

                <?php if($error): ?>
                    <div class="bg-red-50 text-red-600 p-4 rounded-[20px] font-bold flex items-center gap-2 border border-red-200">
                        <span class="material-symbols-outlined">error</span> <?php echo $error; ?>
                    </div>
                <?php endif; ?>
                
                <div class="flex flex-col sm:flex-row sm:items-center justify-between gap-4">
                    <div>
                        <h1 class="text-2xl font-bold text-gray-900 flex items-center gap-2">
                            <span class="material-symbols-outlined text-[#e60000]">support_agent</span>
                            Support Tickets
                        </h1>
                        <p class="text-gray-500 text-sm mt-1">ส่งเรื่องร้องเรียน หรือขอความช่วยเหลือจากทีมงาน</p>
                    </div>
                    <button onclick="openCreateModal()" class="inline-flex items-center gap-2 bg-[#e60000] hover:bg-red-700 text-white px-6 py-3 rounded-full font-bold  transition-all transform hover:-translate-y-0.5">
                        <span class="material-symbols-outlined">add</span>
                        สร้าง Ticket ใหม่
                    </button>
                </div>
                
                <div class="bg-white rounded-[24px] p-2 shadow-xs border border-white">
                    <div class="flex items-center gap-1 overflow-x-auto">
                        <a href="support-tickets.php" class="px-4 py-2.5 rounded-full text-sm font-bold transition-all whitespace-nowrap <?php echo !$status_filter ? 'bg-[#e60000] text-white' : 'text-gray-600 hover:bg-gray-100'; ?>">
                            ทั้งหมด
                            <span class="ml-1 text-xs opacity-80">(<?php echo array_sum($status_counts); ?>)</span>
                        </a>
                        <?php foreach ($status_labels as $key => $val): ?>
                            <?php $cnt = $status_counts[$key] ?? 0; ?>
                            <?php if ($cnt > 0 || in_array($key, ['open', 'in_progress'])): ?>
                            <a href="?status=<?php echo $key; ?>" class="px-4 py-2.5 rounded-full text-sm font-bold transition-all whitespace-nowrap <?php echo $status_filter === $key ? 'bg-[#e60000] text-white' : 'text-gray-600 hover:bg-gray-100'; ?>">
                                <?php echo $val['label']; ?>
                                <?php if ($cnt > 0): ?>
                                    <span class="ml-1 text-xs opacity-80">(<?php echo $cnt; ?>)</span>
                                <?php endif; ?>
                            </a>
                            <?php endif; ?>
                        <?php endforeach; ?>
                    </div>
                </div>
                
                <div class="bg-white rounded-[24px] shadow-xs border border-white overflow-hidden">
                    <?php if (empty($tickets)): ?>
                        <div class="p-12 text-center">
                            <div class="w-20 h-20 mx-auto mb-4 bg-gray-100 rounded-full flex items-center justify-center">
                                <span class="material-symbols-outlined text-4xl text-gray-300">confirmation_number</span>
                            </div>
                            <h3 class="text-lg font-bold text-gray-700 mb-2">ยังไม่มี Ticket</h3>
                            <p class="text-gray-400 text-sm mb-6">คุณยังไม่เคยส่งเรื่องขอความช่วยเหลือ</p>
                            <button onclick="openCreateModal()" class="inline-flex items-center gap-2 bg-[#e60000] hover:bg-red-700 text-white px-6 py-3 rounded-full font-bold shadow-lg transition-all">
                                <span class="material-symbols-outlined">add</span>
                                สร้าง Ticket แรกของคุณ
                            </button>
                        </div>
                    <?php else: ?>
                        <div class="divide-y divide-gray-100">
                            <?php foreach ($tickets as $ticket): ?>
                                <?php 
                                    $st = $status_labels[$ticket['status']] ?? ['label' => $ticket['status'], 'color' => 'bg-gray-100 text-gray-500'];
                                    $unread = (int)$ticket['unread_count'];
                                ?>
                                <a href="support-ticket-detail.php?id=<?php echo $ticket['id']; ?>" class="ticket-item block p-5  border-transparent hover:border-[#e60000]">
                                    <div class="flex items-start gap-4">
                                        <div class="w-12 h-12 rounded-2xl bg-gray-100 flex items-center justify-center shrink-0">
                                            <span class="material-symbols-outlined text-gray-400"><?php echo $ticket['category_icon'] ?: 'help'; ?></span>
                                        </div>
                                        
                                        <div class="flex-1 min-w-0">
                                            <div class="flex items-center gap-2 flex-wrap mb-1">
                                                <span class="text-xs font-mono font-bold text-gray-400"><?php echo $ticket['ticket_number']; ?></span>
                                                <span class="text-xs px-2 py-0.5 rounded-full font-bold <?php echo $st['color']; ?>"><?php echo $st['label']; ?></span>
                                                <?php if ($unread > 0): ?>
                                                    <span class="text-[10px] px-1.5 py-0.5 rounded-full font-bold bg-[#e60000] text-white"><?php echo $unread; ?> ใหม่</span>
                                                <?php endif; ?>
                                            </div>
                                            <h3 class="font-bold text-gray-800 truncate mb-1"><?php echo htmlspecialchars($ticket['subject']); ?></h3>
                                            <p class="text-sm text-gray-400 truncate"><?php echo htmlspecialchars(mb_substr($ticket['last_message'] ?? '', 0, 80)); ?></p>
                                        </div>
                                        
                                        <div class="text-right shrink-0 hidden sm:block">
                                            <p class="text-xs text-gray-400"><?php echo date('d/m/y H:i', strtotime($ticket['updated_at'])); ?></p>
                                            <?php if ($ticket['category_name']): ?>
                                                <span class="text-[10px] px-2 py-0.5 rounded-full bg-gray-100 text-gray-500 font-bold mt-1 inline-block">
                                                    <?php echo htmlspecialchars($ticket['category_name']); ?>
                                                </span>
                                            <?php endif; ?>
                                        </div>
                                        
                                        <span class="material-symbols-outlined text-gray-300 self-center">chevron_right</span>
                                    </div>
                                </a>
                            <?php endforeach; ?>
                        </div>
                    <?php endif; ?>
                </div>
                
            </div>
        </div>
    </div>
</main>

<div id="createModal" class="modal-overlay fixed inset-0 z-[100] bg-black/60 flex items-center justify-center p-4" onclick="if(event.target === this) closeCreateModal()">
    <div class="modal-content bg-white rounded-[24px] w-full max-w-lg max-h-[90vh] overflow-hidden shadow-2xl">
        
        <div class="p-6 border-b border-white flex items-center justify-between">
            <h2 class="text-xl font-bold text-gray-900 flex items-center gap-2">
                <span class="material-symbols-outlined text-[#e60000]">add_circle</span>
                สร้าง Ticket ใหม่
            </h2>
            <button onclick="closeCreateModal()" class="w-10 h-10 rounded-full bg-gray-100 hover:bg-gray-200 flex items-center justify-center transition-colors">
                <span class="material-symbols-outlined text-gray-500">close</span>
            </button>
        </div>
        
        <form method="POST" enctype="multipart/form-data" class="p-6 space-y-5 overflow-y-auto max-h-[calc(90vh-180px)]">
            <input type="hidden" name="action" value="create_ticket">
            
            <div>
                <label class="block text-xs font-bold text-gray-500 mb-2 ml-3">หมวดหมู่ปัญหา <span class="text-red-500">*</span></label>
                <select name="category_id" required class="w-full bg-gray-100 border-none rounded-full px-6 py-3 font-bold cursor-pointer focus:ring-2 focus:ring-[#e60000] focus:bg-white transition-all">
                    <option value="">-- เลือกหมวดหมู่ --</option>
                    <?php foreach ($categories as $cat): ?>
                        <option value="<?php echo $cat['id']; ?>"><?php echo htmlspecialchars($cat['name']); ?></option>
                    <?php endforeach; ?>
                </select>
            </div>
            
            <?php if (!empty($user_orders)): ?>
            <div>
                <label class="block text-xs font-bold text-gray-500 mb-2 ml-3">เกี่ยวข้องกับคำสั่งซื้อ (ถ้ามี)</label>
                <select name="order_id" class="w-full bg-gray-100 border-none rounded-full px-6 py-3 font-bold cursor-pointer focus:ring-2 focus:ring-[#e60000] focus:bg-white transition-all">
                    <option value="">-- ไม่เกี่ยวข้องกับคำสั่งซื้อ --</option>
                    <?php foreach ($user_orders as $ord): ?>
                        <option value="<?php echo $ord['id']; ?>">
                            <?php echo $ord['order_number']; ?> - ฿<?php echo number_format($ord['total_amount']); ?> (<?php echo date('d/m/y', strtotime($ord['created_at'])); ?>)
                        </option>
                    <?php endforeach; ?>
                </select>
            </div>
            <?php endif; ?>
            
            <div>
                <label class="block text-xs font-bold text-gray-500 mb-2 ml-3">หัวข้อเรื่อง <span class="text-red-500">*</span></label>
                <input type="text" name="subject" required maxlength="200" placeholder="สรุปปัญหาสั้นๆ" class="w-full bg-gray-100 border-none rounded-full px-6 py-3 focus:ring-2 focus:ring-[#e60000] focus:bg-white transition-all">
            </div>
            
            <div>
                <label class="block text-xs font-bold text-gray-500 mb-2 ml-3">รายละเอียด <span class="text-red-500">*</span></label>
                <textarea name="message" required rows="5" placeholder="อธิบายปัญหาหรือสิ่งที่ต้องการความช่วยเหลือ..." class="w-full bg-gray-100 border-none rounded-[20px] px-6 py-4 focus:ring-2 focus:ring-[#e60000] focus:bg-white transition-all resize-none"></textarea>
            </div>
            
            <div>
                <label class="block text-xs font-bold text-gray-500 mb-2 ml-3">แนบไฟล์ (ถ้ามี)</label>
                <div class="relative">
                    <input type="file" name="attachment" id="attachment-input" accept=".jpg,.jpeg,.png,.gif,.pdf,.doc,.docx" class="hidden">
                    <label for="attachment-input" class="flex items-center gap-3 w-full bg-gray-100 border-2 border-dashed border-gray-300 rounded-[20px] px-6 py-4 cursor-pointer hover:border-[#e60000] hover:bg-red-50/30 transition-all">
                        <span class="material-symbols-outlined text-gray-400">attach_file</span>
                        <span class="text-sm text-gray-500" id="attachment-label">คลิกเพื่อเลือกไฟล์ (รูปภาพ, PDF, DOC - ไม่เกิน 10MB)</span>
                    </label>
                </div>
            </div>
            
            <div class="flex gap-3 pt-2">
                <button type="button" onclick="closeCreateModal()" class="flex-1 px-6 py-3 rounded-full font-bold border border-gray-200 text-gray-500 hover:bg-gray-50 transition-all">
                    ยกเลิก
                </button>
                <button type="submit" class="flex-1 px-6 py-3 rounded-full font-bold bg-[#e60000] text-white hover:bg-red-700 shadow-lg transition-all flex items-center justify-center gap-2">
                    <span class="material-symbols-outlined">send</span>
                    ส่ง Ticket
                </button>
            </div>
        </form>
    </div>
</div>

<script>
// Modal Functions
function openCreateModal() {
    document.getElementById('createModal').classList.add('active');
    document.body.style.overflow = 'hidden';
}

function closeCreateModal() {
    document.getElementById('createModal').classList.remove('active');
    document.body.style.overflow = '';
}

// File Input Label
document.getElementById('attachment-input')?.addEventListener('change', function() {
    const label = document.getElementById('attachment-label');
    if (this.files.length > 0) {
        label.textContent = this.files[0].name;
        label.classList.add('text-[#e60000]', 'font-bold');
    } else {
        label.textContent = 'คลิกเพื่อเลือกไฟล์ (รูปภาพ, PDF, DOC - ไม่เกิน 10MB)';
        label.classList.remove('text-[#e60000]', 'font-bold');
    }
});

// ESC to close
document.addEventListener('keydown', function(e) {
    if (e.key === 'Escape') closeCreateModal();
});
</script>

<?php require_once 'includes/footer.php'; ?>