<?php
// PATH: admin/modules/chats/detail.php
session_start();
require_once '../../../config/database.php';
require_once '../../includes/header.php';

if (!isset($_SESSION['admin_id'])) { header("Location: ../../login.php"); exit(); }

$product_id = (int)($_GET['product_id'] ?? 0);
$user_id    = (int)($_GET['user_id'] ?? 0);

if (!$product_id || !$user_id) {
    echo '<div class="p-10 text-center text-red-500 font-bold">ข้อมูลไม่ครบถ้วน</div>';
    require_once '../../includes/footer.php'; exit();
}

// 1. Fetch Product
$stmt = $pdo->prepare("SELECT * FROM products WHERE id = ?");
$stmt->execute([$product_id]);
$product = $stmt->fetch();

// 2. Fetch User
$stmt = $pdo->prepare("SELECT * FROM users WHERE id = ?");
$stmt->execute([$user_id]);
$user = $stmt->fetch();

// 3. Fetch Messages
$stmt = $pdo->prepare("SELECT * FROM product_inquiries 
                       WHERE product_id = ? AND user_id = ? 
                       ORDER BY created_at ASC");
$stmt->execute([$product_id, $user_id]);
$messages = $stmt->fetchAll();

// 4. Mark as read
$pdo->prepare("UPDATE product_inquiries SET is_read = 1 
               WHERE product_id = ? AND user_id = ? AND sender_type = 'user' AND is_read = 0")
    ->execute([$product_id, $user_id]);

// Product image
$product_images = json_decode($product['images'] ?? '[]', true);
$product_image = !empty($product_images) ? $product_images[0] : 'assets/images/no-image.png';
if (strpos($product_image, 'http') !== 0) {
    $product_image = '../../../' . $product_image;
}

// Count messages
$user_msg_count = 0;
$admin_msg_count = 0;
foreach ($messages as $msg) {
    if ($msg['sender_type'] === 'user') $user_msg_count++;
    else if ($msg['sender_type'] === 'admin') $admin_msg_count++;
}
?>

<div class="p-6 md:p-8 bg-[#f8fafc] min-h-screen font-sans">

    <!-- Header -->
    <div class="flex flex-col md:flex-row justify-between items-start md:items-center gap-4 mb-6">
        <div class="flex items-center gap-4">
            <a href="index.php" class="w-12 h-12 rounded-full bg-gray-100 text-gray-500 hover:text-[#e60000] flex items-center justify-center transition-all group">
                <span class="material-symbols-outlined group-hover:-translate-x-1 transition-transform text-xl">arrow_back</span>
            </a>
            <div>
                <h1 class="text-2xl font-black text-gray-800 tracking-tight flex items-center gap-2">
                    <span class="material-symbols-outlined text-gray-400">forum</span>
                    แชทสอบถามสินค้า
                </h1>
                <p class="text-sm text-gray-500 font-medium mt-1">
                    ข้อความทั้งหมด: <span class="font-bold"><?php echo count($messages); ?></span> รายการ 
                    (ลูกค้า: <?php echo $user_msg_count; ?> | Admin: <?php echo $admin_msg_count; ?>)
                </p>
            </div>
        </div>
    </div>

    <div class="grid grid-cols-1 lg:grid-cols-3 gap-6">

        <!-- LEFT: Chat Messages -->
        <div class="lg:col-span-2">
            <div class="bg-white rounded-2xl overflow-hidden flex flex-col" style="height: calc(100vh - 220px); min-height: 600px;">
                
                <!-- Chat Header -->
                <div class="p-5 border-b border-gray-100 bg-gray-50/80 shrink-0">
                    <div class="flex items-center gap-4">
                        <a href="../../../product-detail.php?id=<?php echo $product['id']; ?>" target="_blank" class="shrink-0 hover:ring-2 hover:ring-[#e60000] rounded-xl transition-all">
                            <img src="<?php echo htmlspecialchars($product_image); ?>" 
                                 class="w-16 h-16 rounded-xl object-cover border border-gray-200"
                                 onerror="this.src='../../../assets/images/no-image.png'">
                        </a>
                        <div class="flex-1">
                            <a href="../../../product-detail.php?id=<?php echo $product['id']; ?>" target="_blank" class="font-bold text-gray-800 text-base mb-1 hover:text-[#e60000] hover:underline flex items-center gap-1">
                                <?php echo htmlspecialchars($product['name']); ?>
                                <span class="material-symbols-outlined text-xs text-gray-400">open_in_new</span>
                            </a>
                            <p class="text-sm text-gray-500">ราคา: <span class="font-bold text-[#e60000]">฿<?php echo number_format($product['price']); ?></span></p>
                        </div>
                        <a href="../../../product-detail.php?id=<?php echo $product['id']; ?>" target="_blank"
                           class="px-4 py-2 bg-gray-100 hover:bg-gray-200 rounded-full text-sm font-bold text-gray-600 transition-colors flex items-center gap-1.5">
                            <span class="material-symbols-outlined text-base">open_in_new</span> ดูสินค้า
                        </a>
                    </div>
                </div>

                <!-- Messages -->
                <div id="messagesContainer" class="flex-1 overflow-y-auto p-6 space-y-4 bg-gray-50">
                    <?php if (empty($messages)): ?>
                        <div class="h-full flex items-center justify-center text-gray-300">
                            <div class="text-center">
                                <span class="material-symbols-outlined text-6xl mb-3">chat_bubble_outline</span>
                                <p class="font-medium">ยังไม่มีข้อความ</p>
                            </div>
                        </div>
                    <?php else: ?>
                        <?php foreach ($messages as $msg): ?>
                            <?php 
                            $is_admin = $msg['sender_type'] === 'admin';
                            $align = $is_admin ? 'justify-end' : 'justify-start';
                            $bubble_bg = $is_admin 
                                ? 'bg-[#e60000] text-white rounded-2xl rounded-tr-sm' 
                                : 'bg-white border border-gray-200 text-gray-800 rounded-2xl rounded-tl-sm shadow-sm';
                            ?>
                            <div class="flex w-full <?php echo $align; ?> animate-fade-in">
                                <div class="max-w-[80%] flex flex-col <?php echo $is_admin ? 'items-end' : 'items-start'; ?>">
                                    <?php if (!$is_admin): ?>
                                        <span class="text-[10px] font-bold text-gray-400 mb-1 px-2">ลูกค้า</span>
                                    <?php endif; ?>
                                    <div class="px-5 py-3 text-sm leading-relaxed <?php echo $bubble_bg; ?>">
                                        <?php echo nl2br(htmlspecialchars($msg['message'])); ?>
                                    </div>
                                    <span class="text-[10px] text-gray-400 mt-1 px-1">
                                        <?php echo date('d/m/Y H:i', strtotime($msg['created_at'])); ?>
                                    </span>
                                </div>
                            </div>
                        <?php endforeach; ?>
                    <?php endif; ?>
                </div>

                <!-- Input Area -->
                <div class="p-5 border-t border-gray-100 bg-white shrink-0">
                    <form id="replyForm" class="flex items-end gap-3">
                        <textarea id="messageInput" rows="1" placeholder="พิมพ์ข้อความตอบกลับ..." 
                                  class="flex-1 bg-gray-100 border-none rounded-[20px] px-5 py-3 text-sm resize-none  focus:bg-white transition-all max-h-[120px] outline-none"
                                  style="overflow: hidden;"></textarea>
                        <button type="submit" id="sendBtn"
                                class="w-12 h-12 bg-[#e60000] hover:bg-red-700 rounded-full flex items-center justify-center transition-all shrink-0 disabled:opacity-50">
                            <span class="material-symbols-outlined text-white text-xl">send</span>
                        </button>
                    </form>
                </div>

            </div>
        </div>

        <!-- RIGHT: Customer Info -->
        <div class="lg:col-span-1 space-y-6">
            
            <!-- Customer Card -->
            <div class="bg-white rounded-2xl p-6">
                <h3 class="text-xs font-black text-gray-400 uppercase tracking-wider mb-4 flex items-center gap-2">
                    <span class="material-symbols-outlined text-base">person</span> ข้อมูลลูกค้า
                </h3>
                
                <div class="flex items-center gap-3 mb-4 pb-4 border-b border-gray-100">
                    <?php 
                    $avatar_url = !empty($user['profile_image']) 
                        ? '../../../' . $user['profile_image'] 
                        : 'https://ui-avatars.com/api/?name=' . urlencode($user['name']) . '&background=e60000&color=fff&bold=true&size=80';
                    ?>
                    <img src="<?php echo htmlspecialchars($avatar_url); ?>" 
                         class="w-16 h-16 rounded-full border-2 border-red-100 object-cover">
                    <div>
                        <p class="font-bold text-gray-800 text-base"><?php echo htmlspecialchars($user['name']); ?></p>
                        <p class="text-xs text-gray-400">ID: <?php echo $user['id']; ?></p>
                    </div>
                </div>

                <div class="space-y-3">
                    <div class="flex items-start gap-3">
                        <span class="material-symbols-outlined text-gray-400 text-lg">mail</span>
                        <div class="flex-1">
                            <p class="text-xs text-gray-400 mb-0.5">อีเมล</p>
                            <p class="text-sm font-medium text-gray-700"><?php echo htmlspecialchars($user['email']); ?></p>
                        </div>
                    </div>

                    <?php if (!empty($user['phone'])): ?>
                    <div class="flex items-start gap-3">
                        <span class="material-symbols-outlined text-gray-400 text-lg">call</span>
                        <div class="flex-1">
                            <p class="text-xs text-gray-400 mb-0.5">เบอร์โทร</p>
                            <p class="text-sm font-medium text-gray-700"><?php echo htmlspecialchars($user['phone']); ?></p>
                        </div>
                    </div>
                    <?php endif; ?>

                    <div class="flex items-start gap-3">
                        <span class="material-symbols-outlined text-gray-400 text-lg">schedule</span>
                        <div class="flex-1">
                            <p class="text-xs text-gray-400 mb-0.5">สมัครสมาชิก</p>
                            <p class="text-sm font-medium text-gray-700"><?php echo date('d/m/Y', strtotime($user['created_at'])); ?></p>
                        </div>
                    </div>
                </div>

                <a href="../users/form.php?id=<?php echo $user['id']; ?>"
                   class="mt-4 w-full bg-gray-100 hover:bg-gray-200 text-gray-700 py-2.5 rounded-full text-sm font-bold transition-all flex items-center justify-center gap-2">
                    <span class="material-symbols-outlined text-base">person_search</span> ดูโปรไฟล์
                </a>
            </div>

            <!-- Quick Actions -->
            <div class="bg-white rounded-2xl p-6">
                <h3 class="text-xs font-black text-gray-400 uppercase tracking-wider mb-4 flex items-center gap-2">
                    <span class="material-symbols-outlined text-base">quick_reference</span> การกระทำเร็ว
                </h3>

                <div class="space-y-2">
                    <button onclick="sendQuickReply('สวัสดีครับ ยินดีให้บริการครับ')"
                            class="w-full bg-gray-50 hover:bg-gray-100 text-gray-700 py-2.5 px-4 rounded-full text-sm font-medium transition-all text-left">
                        💬 สวัสดี ยินดีให้บริการ
                    </button>
                    <button onclick="sendQuickReply('สินค้ามีสต็อกครับ พร้อมจัดส่ง')"
                            class="w-full bg-gray-50 hover:bg-gray-100 text-gray-700 py-2.5 px-4 rounded-full text-sm font-medium transition-all text-left">
                        ✅ มีสต็อก พร้อมจัดส่ง
                    </button>
                    <button onclick="sendQuickReply('ขออภัยครับ สินค้าหมดแล้ว')"
                            class="w-full bg-gray-50 hover:bg-gray-100 text-gray-700 py-2.5 px-4 rounded-full text-sm font-medium transition-all text-left">
                        ❌ สินค้าหมด
                    </button>
                    <button onclick="sendQuickReply('สามารถสั่งซื้อได้เลยครับ ขอบคุณครับ')"
                            class="w-full bg-gray-50 hover:bg-gray-100 text-gray-700 py-2.5 px-4 rounded-full text-sm font-medium transition-all text-left">
                        🛒 สามารถสั่งซื้อได้
                    </button>
                </div>
            </div>

        </div>

    </div>

</div>

<script>
const productId = <?php echo $product_id; ?>;
const userId = <?php echo $user_id; ?>;

// ══════════════════════════════════════════════════════════════
//  AUTO-RESIZE TEXTAREA
// ══════════════════════════════════════════════════════════════
const textarea = document.getElementById('messageInput');
textarea.addEventListener('input', function() {
    this.style.height = 'auto';
    this.style.height = Math.min(this.scrollHeight, 120) + 'px';
});

// ══════════════════════════════════════════════════════════════
//  SEND REPLY
// ══════════════════════════════════════════════════════════════
document.getElementById('replyForm').addEventListener('submit', async function(e) {
    e.preventDefault();
    
    const message = textarea.value.trim();
    if (!message) return;
    
    const sendBtn = document.getElementById('sendBtn');
    sendBtn.disabled = true;
    textarea.disabled = true;
    
    try {
        const formData = new FormData();
        formData.append('action', 'send_reply');
        formData.append('product_id', productId);
        formData.append('user_id', userId);
        formData.append('message', message);
        
        const response = await fetch('api.php', {
            method: 'POST',
            body: formData
        });
        
        const data = await response.json();
        
        if (data.success) {
            textarea.value = '';
            textarea.style.height = 'auto';
            appendMessage(message, true);
            scrollToBottom();
        } else {
            alert(data.message || 'เกิดข้อผิดพลาด');
        }
        
    } catch (error) {
        console.error('Error:', error);
        alert('ไม่สามารถส่งข้อความได้');
    } finally {
        sendBtn.disabled = false;
        textarea.disabled = false;
        textarea.focus();
    }
});

// ══════════════════════════════════════════════════════════════
//  QUICK REPLY
// ══════════════════════════════════════════════════════════════
function sendQuickReply(message) {
    textarea.value = message;
    textarea.focus();
    textarea.dispatchEvent(new Event('input'));
}

// ══════════════════════════════════════════════════════════════
//  APPEND MESSAGE TO UI
// ══════════════════════════════════════════════════════════════
function appendMessage(message, isAdmin) {
    const container = document.getElementById('messagesContainer');
    
    const align = isAdmin ? 'justify-end' : 'justify-start';
    const bubbleBg = isAdmin 
        ? 'bg-[#e60000] text-white rounded-2xl rounded-tr-sm' 
        : 'bg-white border border-gray-200 text-gray-800 rounded-2xl rounded-tl-sm shadow-sm';
    
    const messageEl = document.createElement('div');
    messageEl.className = `flex w-full ${align} animate-fade-in`;
    messageEl.innerHTML = `
        <div class="max-w-[80%] flex flex-col ${isAdmin ? 'items-end' : 'items-start'}">
            ${!isAdmin ? '<span class="text-[10px] font-bold text-gray-400 mb-1 px-2">ลูกค้า</span>' : ''}
            <div class="px-5 py-3 text-sm leading-relaxed ${bubbleBg}">
                ${escapeHtml(message).replace(/\n/g, '<br>')}
            </div>
            <span class="text-[10px] text-gray-400 mt-1 px-1">เมื่อสักครู่</span>
        </div>
    `;
    
    container.appendChild(messageEl);
}

// ══════════════════════════════════════════════════════════════
//  SCROLL TO BOTTOM
// ══════════════════════════════════════════════════════════════
function scrollToBottom() {
    const container = document.getElementById('messagesContainer');
    container.scrollTop = container.scrollHeight;
}

// ══════════════════════════════════════════════════════════════
//  UTILITIES
// ══════════════════════════════════════════════════════════════
function escapeHtml(text) {
    const div = document.createElement('div');
    div.textContent = text;
    return div.innerHTML;
}

// ══════════════════════════════════════════════════════════════
//  INIT
// ══════════════════════════════════════════════════════════════
document.addEventListener('DOMContentLoaded', () => {
    scrollToBottom();
    textarea.focus();
});
</script>

<style>
@keyframes fadeIn { 
    from { opacity: 0; transform: translateY(10px); } 
    to { opacity: 1; transform: translateY(0); } 
}
.animate-fade-in { animation: fadeIn 0.3s ease-out; }
</style>

<?php require_once '../../includes/footer.php'; ?>
