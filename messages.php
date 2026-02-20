<?php
/**
 * GP.Parts — User Messages (Product Inquiries)
 * หน้าแชทสอบถามสินค้าทั้งหมดของ User
 * Path: /messages.php
 * 
 * ⚠️ REQUIRED LOGIN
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

$user_id    = (int)$_SESSION['user_id'];
$session_id = session_id();

// ==========================================
//  AJAX: Get Messages for Thread
// ==========================================
if (isset($_GET['action']) && $_GET['action'] == 'get_messages') {
    header('Content-Type: application/json');
    $product_id = (int)($_GET['product_id'] ?? 0);
    
    if (!$product_id) {
        echo json_encode(['success' => false]);
        exit();
    }
    
    // ดึงข้อความของ User คนนี้เท่านั้น
    $stmt = $pdo->prepare("SELECT * FROM product_inquiries 
                           WHERE product_id = ? AND user_id = ?
                           ORDER BY created_at ASC");
    $stmt->execute([$product_id, $user_id]);
    $messages = $stmt->fetchAll(PDO::FETCH_ASSOC);
    
    // Mark admin messages as read
    $pdo->prepare("UPDATE product_inquiries SET is_read = 1 
                   WHERE product_id = ? AND user_id = ? 
                   AND sender_type = 'admin' AND is_read = 0")
        ->execute([$product_id, $user_id]);
    
    $data = [];
    foreach ($messages as $msg) {
        $data[] = [
            'id'         => $msg['id'],
            'message'    => nl2br(htmlspecialchars($msg['message'])),
            'time'       => date('H:i', strtotime($msg['created_at'])),
            'date'       => date('d/m/Y', strtotime($msg['created_at'])),
            'is_admin'   => ($msg['sender_type'] === 'admin'),
            'is_me'      => ($msg['sender_type'] === 'user'),
        ];
    }
    
    echo json_encode(['success' => true, 'data' => $data]);
    exit();
}

// ==========================================
//  POST: Send Message (User Only)
// ==========================================
if ($_SERVER['REQUEST_METHOD'] == 'POST' && ($_POST['action'] ?? '') == 'send_message') {
    $product_id = (int)($_POST['product_id'] ?? 0);
    $message    = trim($_POST['message'] ?? '');
    
    if (!$product_id || empty($message)) {
        if (!empty($_POST['ajax'])) {
            header('Content-Type: application/json');
            echo json_encode(['success' => false, 'message' => 'ข้อมูลไม่ครบ']);
            exit();
        }
        header("Location: messages.php");
        exit();
    }
    
    try {
        $stmt = $pdo->prepare("
            INSERT INTO product_inquiries 
            (product_id, user_id, session_id, sender_type, message, is_read, created_at) 
            VALUES (?, ?, ?, 'user', ?, 0, NOW())
        ");
        
        $stmt->execute([$product_id, $user_id, $session_id, $message]);
        
        if (!empty($_POST['ajax'])) {
            header('Content-Type: application/json');
            echo json_encode(['success' => true]);
            exit();
        }
        
        header("Location: messages.php?view=$product_id");
        exit();
        
    } catch (PDOException $e) {
        if (!empty($_POST['ajax'])) {
            header('Content-Type: application/json');
            echo json_encode(['success' => false, 'message' => 'เกิดข้อผิดพลาด']);
            exit();
        }
        header("Location: messages.php");
        exit();
    }
}

// ==========================================
//  Fetch User's Inquiry Threads
// ==========================================
$threads_query = "
    SELECT 
        pi.product_id,
        MAX(pi.created_at) as last_message_at,
        p.name as product_name,
        p.images as product_images,
        p.price,
        p.status as product_status,
        (SELECT message FROM product_inquiries 
         WHERE product_id = pi.product_id AND user_id = :uid
         ORDER BY created_at DESC LIMIT 1) as last_message,
        (SELECT sender_type FROM product_inquiries 
         WHERE product_id = pi.product_id AND user_id = :uid2
         ORDER BY created_at DESC LIMIT 1) as last_sender,
        SUM(CASE WHEN pi.sender_type = 'admin' AND pi.is_read = 0 THEN 1 ELSE 0 END) as unread_count
    FROM product_inquiries pi
    LEFT JOIN products p ON pi.product_id = p.id
    WHERE pi.user_id = :uid3
    GROUP BY pi.product_id
    ORDER BY last_message_at DESC
";

$stmt = $pdo->prepare($threads_query);
$stmt->execute([
    ':uid'  => $user_id,
    ':uid2' => $user_id,
    ':uid3' => $user_id
]);
$threads = $stmt->fetchAll(PDO::FETCH_ASSOC);

// ถ้ามีการเปิดดูแชทใดแชทหนึ่ง
$current_thread = null;
$current_product_id = isset($_GET['view']) ? (int)$_GET['view'] : 0;

if ($current_product_id) {
    foreach ($threads as $thread) {
        if ($thread['product_id'] == $current_product_id) {
            $current_thread = $thread;
            break;
        }
    }
}

function getThumb($json) {
    $arr = json_decode($json ?? '[]', true);
    return !empty($arr) ? $arr[0] : 'assets/images/no-image.png';
}

$page_title = "ข้อความ";
require_once 'includes/header.php';
?>

<style>
/* Messages Page Styles */
.thread-item {
    transition: all .2s;
    cursor: pointer;
}
.thread-item:hover {
    background: #f8fafc;
}
.thread-item.active {
    background: #fef2f2;
    border-left: 4px solid #e60000;
}
.chat-container {
    height: calc(100vh - 280px);
    min-height: 400px;
}
@media (max-width: 1023px) {
    .chat-container {
        height: calc(100vh - 220px);
    }
}
/* Custom Scrollbar */
.messages-scroll::-webkit-scrollbar { width: 4px; }
.messages-scroll::-webkit-scrollbar-track { background: transparent; }
.messages-scroll::-webkit-scrollbar-thumb { background: #cbd5e1; border-radius: 10px; }
.messages-scroll::-webkit-scrollbar-thumb:hover { background: #94a3b8; }

@keyframes fadeInUp { from { opacity:0; transform:translateY(8px); } to { opacity:1; transform:translateY(0); } }
.animate-fade-in-up { animation: fadeInUp .3s ease-out forwards; }
</style>

<main class="bg-[#f8fafc] min-h-screen">
    <div class="max-w-7xl mx-auto px-4 py-6 lg:py-8">
        
        <!-- Breadcrumb -->
        <nav class="mb-6 flex items-center gap-2 text-sm">
            <a href="index.php" class="text-gray-500 hover:text-[#e60000] transition-colors">หน้าแรก</a>
            <span class="material-symbols-outlined text-gray-300 text-sm">chevron_right</span>
            <span class="text-gray-800 font-medium">ข้อความ</span>
        </nav>

        <!-- Desktop Layout -->
        <div class="hidden lg:grid lg:grid-cols-12 gap-6">
            
            <!-- Threads List (Left) -->
            <div class="lg:col-span-4 xl:col-span-3">
                <div class="bg-white rounded-[24px] shadow-sm border border-gray-100 overflow-hidden">
                    <div class="p-5 border-b border-gray-100">
                        <h2 class="font-black text-gray-800 flex items-center gap-2">
                            <span class="material-symbols-outlined text-xl">forum</span>
                            การสนทนา (<?php echo count($threads); ?>)
                        </h2>
                    </div>
                    
                    <?php if (empty($threads)): ?>
                    <div class="p-12 text-center text-gray-300">
                        <span class="material-symbols-outlined text-5xl mb-3">inbox</span>
                        <p class="text-sm">ยังไม่มีแชท</p>
                        <a href="marketplace.php" class="inline-block mt-4 text-sm text-[#e60000] font-bold hover:underline">
                            เริ่มช้อปปิ้ง →
                        </a>
                    </div>
                    <?php else: ?>
                    <div class="divide-y divide-gray-100 max-h-[600px] overflow-y-auto messages-scroll">
                        <?php foreach ($threads as $thread): ?>
                        <?php
                        $thumb = getThumb($thread['product_images']);
                        $unread = (int)$thread['unread_count'];
                        $is_active = $current_product_id == $thread['product_id'];
                        ?>
                        <a href="?view=<?php echo $thread['product_id']; ?>" 
                           class="thread-item flex items-start gap-3 p-4 <?php echo $is_active ? 'active' : ''; ?>">
                            
                            <div class="w-14 h-14 rounded-2xl overflow-hidden border border-gray-200 shrink-0">
                                <img src="<?php echo htmlspecialchars($thumb); ?>" class="w-full h-full object-cover" alt="">
                            </div>
                            
                            <div class="flex-1 min-w-0">
                                <h3 class="font-bold text-sm text-gray-800 mb-1 truncate">
                                    <?php echo htmlspecialchars($thread['product_name']); ?>
                                </h3>
                                <p class="text-xs text-gray-500 mb-1">
                                    ฿<?php echo number_format($thread['price']); ?>
                                </p>
                                <p class="text-xs text-gray-600 truncate <?php echo $unread > 0 ? 'font-bold' : ''; ?>">
                                    <?php if ($thread['last_sender'] === 'admin'): ?>
                                    <span class="text-[#e60000]">Admin:</span>
                                    <?php endif; ?>
                                    <?php echo htmlspecialchars(mb_substr(strip_tags($thread['last_message']), 0, 40, 'UTF-8')); ?>
                                </p>
                                <p class="text-[10px] text-gray-400 mt-1">
                                    <?php echo date('d/m/y H:i', strtotime($thread['last_message_at'])); ?>
                                </p>
                            </div>
                            
                            <?php if ($unread > 0): ?>
                            <div class="shrink-0">
                                <div class="w-5 h-5 bg-[#e60000] text-white text-[10px] font-black rounded-full flex items-center justify-center">
                                    <?php echo $unread; ?>
                                </div>
                            </div>
                            <?php endif; ?>
                        </a>
                        <?php endforeach; ?>
                    </div>
                    <?php endif; ?>
                </div>
            </div>

            <!-- Chat View (Right) -->
            <div class="lg:col-span-8 xl:col-span-9">
                <?php if (!$current_thread): ?>
                <!-- Empty State -->
                <div class="bg-white rounded-[24px] shadow-sm border border-gray-100 h-full flex flex-col items-center justify-center p-12 text-gray-300">
                    <span class="material-symbols-outlined text-6xl mb-4">chat_bubble_outline</span>
                    <p class="text-base font-bold">เลือกแชทเพื่อดูข้อความ</p>
                    <p class="text-sm">คลิกที่แชททางซ้ายมือเพื่อเริ่มสนทนา</p>
                </div>
                <?php else: ?>
                <!-- Chat Active -->
                <div class="bg-white rounded-[24px] shadow-sm border border-gray-100 overflow-hidden flex flex-col chat-container">
                    
                    <!-- Chat Header -->
                    <div class="flex items-center gap-4 p-5 border-b border-gray-100 shrink-0">
                        <div class="w-14 h-14 rounded-2xl overflow-hidden border border-gray-200">
                            <img src="<?php echo htmlspecialchars(getThumb($current_thread['product_images'])); ?>" class="w-full h-full object-cover" alt="">
                        </div>
                        <div class="flex-1">
                            <h2 class="font-black text-gray-800 text-base truncate">
                                <?php echo htmlspecialchars($current_thread['product_name']); ?>
                            </h2>
                            <p class="text-sm text-gray-500">฿<?php echo number_format($current_thread['price']); ?></p>
                        </div>
                        <a href="product-detail.php?id=<?php echo $current_thread['product_id']; ?>" 
                           class="shrink-0 px-5 py-2.5 bg-gray-100 hover:bg-gray-200 rounded-full text-sm font-bold text-gray-700 transition-all">
                            ดูสินค้า
                        </a>
                    </div>

                    <!-- Messages -->
                    <div id="chat-messages" class="flex-1 overflow-y-auto px-6 py-5 space-y-3 bg-gray-50 messages-scroll">
                        <div id="chat-loading" class="h-full flex items-center justify-center text-gray-300">
                            <span class="material-symbols-outlined text-4xl animate-pulse">forum</span>
                        </div>
                    </div>

                    <!-- Input -->
                    <div class="px-6 py-4 border-t border-gray-100 bg-white shrink-0">
                        <form id="chat-form" class="flex items-end gap-3">
                            <input type="hidden" name="product_id" value="<?php echo $current_thread['product_id']; ?>">
                            <input type="hidden" name="action" value="send_message">
                            <input type="hidden" name="ajax" value="1">
                            <textarea id="chat-input" name="message" rows="1" placeholder="พิมพ์ข้อความ..." 
                                      class="flex-1 bg-gray-100 border-none rounded-[20px] px-5 py-3 text-sm resize-none focus:ring-2 focus:ring-[#e60000] focus:bg-white transition-all max-h-[120px]"></textarea>
                            <button type="submit" class="w-11 h-11 bg-[#e60000] hover:bg-red-700 rounded-full flex items-center justify-center transition-all shrink-0 shadow-lg shadow-red-500/20">
                                <span class="material-symbols-outlined text-white text-xl">send</span>
                            </button>
                        </form>
                    </div>

                </div>
                <?php endif; ?>
            </div>

        </div>

        <!-- Mobile Layout -->
        <div class="lg:hidden">
            <?php if (!$current_thread): ?>
            <!-- Threads List Mobile -->
            <div class="bg-white rounded-[24px] shadow-sm border border-gray-100 overflow-hidden">
                <?php if (empty($threads)): ?>
                <div class="p-12 text-center text-gray-300">
                    <span class="material-symbols-outlined text-5xl mb-3">inbox</span>
                    <p class="text-sm mb-4">ยังไม่มีแชท</p>
                    <a href="marketplace.php" class="inline-block px-6 py-3 bg-[#e60000] text-white rounded-full text-sm font-bold">
                        เริ่มช้อปปิ้ง
                    </a>
                </div>
                <?php else: ?>
                <div class="divide-y divide-gray-100">
                    <?php foreach ($threads as $thread): ?>
                    <?php
                    $thumb = getThumb($thread['product_images']);
                    $unread = (int)$thread['unread_count'];
                    ?>
                    <a href="?view=<?php echo $thread['product_id']; ?>" class="flex items-start gap-3 p-4 active:bg-gray-50">
                        <div class="w-16 h-16 rounded-2xl overflow-hidden border border-gray-200 shrink-0">
                            <img src="<?php echo htmlspecialchars($thumb); ?>" class="w-full h-full object-cover" alt="">
                        </div>
                        <div class="flex-1 min-w-0">
                            <h3 class="font-bold text-sm text-gray-800 mb-1 truncate">
                                <?php echo htmlspecialchars($thread['product_name']); ?>
                            </h3>
                            <p class="text-xs text-gray-500 mb-1">฿<?php echo number_format($thread['price']); ?></p>
                            <p class="text-xs text-gray-600 truncate <?php echo $unread > 0 ? 'font-bold' : ''; ?>">
                                <?php if ($thread['last_sender'] === 'admin'): ?>
                                <span class="text-[#e60000]">Admin:</span>
                                <?php endif; ?>
                                <?php echo htmlspecialchars(mb_substr(strip_tags($thread['last_message']), 0, 45, 'UTF-8')); ?>
                            </p>
                            <p class="text-[10px] text-gray-400 mt-1">
                                <?php echo date('d/m/y H:i', strtotime($thread['last_message_at'])); ?>
                            </p>
                        </div>
                        <?php if ($unread > 0): ?>
                        <div class="shrink-0 pt-1">
                            <div class="w-5 h-5 bg-[#e60000] text-white text-[10px] font-black rounded-full flex items-center justify-center">
                                <?php echo $unread; ?>
                            </div>
                        </div>
                        <?php endif; ?>
                    </a>
                    <?php endforeach; ?>
                </div>
                <?php endif; ?>
            </div>
            <?php else: ?>
            <!-- Chat View Mobile -->
            <div class="bg-white rounded-[24px] shadow-sm border border-gray-100 overflow-hidden flex flex-col" style="height: calc(100vh - 180px);">
                
                <!-- Back + Header -->
                <div class="flex items-center gap-3 p-4 border-b border-gray-100 shrink-0">
                    <a href="messages.php" class="w-9 h-9 bg-gray-100 rounded-full flex items-center justify-center shrink-0">
                        <span class="material-symbols-outlined text-gray-600">arrow_back</span>
                    </a>
                    <div class="w-12 h-12 rounded-2xl overflow-hidden border border-gray-200 shrink-0">
                        <img src="<?php echo htmlspecialchars(getThumb($current_thread['product_images'])); ?>" class="w-full h-full object-cover" alt="">
                    </div>
                    <div class="flex-1 min-w-0">
                        <h2 class="font-bold text-sm text-gray-800 truncate">
                            <?php echo htmlspecialchars($current_thread['product_name']); ?>
                        </h2>
                        <p class="text-xs text-gray-500">฿<?php echo number_format($current_thread['price']); ?></p>
                    </div>
                </div>

                <!-- Messages -->
                <div id="chat-messages-mobile" class="flex-1 overflow-y-auto px-4 py-4 space-y-3 bg-gray-50">
                    <div id="chat-loading-mobile" class="h-full flex items-center justify-center text-gray-300">
                        <span class="material-symbols-outlined text-4xl animate-pulse">forum</span>
                    </div>
                </div>

                <!-- Input -->
                <div class="px-4 py-3 border-t border-gray-100 bg-white shrink-0">
                    <form id="chat-form-mobile" class="flex items-end gap-2.5">
                        <input type="hidden" name="product_id" value="<?php echo $current_thread['product_id']; ?>">
                        <input type="hidden" name="action" value="send_message">
                        <input type="hidden" name="ajax" value="1">
                        <textarea id="chat-input-mobile" name="message" rows="1" placeholder="พิมพ์ข้อความ..." 
                                  class="flex-1 bg-gray-100 border-none rounded-[18px] px-4 py-2.5 text-sm resize-none focus:ring-2 focus:ring-[#e60000] focus:bg-white transition-all max-h-[100px]"></textarea>
                        <button type="submit" class="w-10 h-10 bg-[#e60000] hover:bg-red-700 rounded-full flex items-center justify-center transition-all shrink-0">
                            <span class="material-symbols-outlined text-white text-lg">send</span>
                        </button>
                    </form>
                </div>

            </div>
            <?php endif; ?>
        </div>

    </div>
</main>

<script>
// ══════════════════════════════════════════════════════════════
//  CHAT SYSTEM (User Only - Login Required)
// ══════════════════════════════════════════════════════════════
const currentProductId = <?php echo $current_product_id ?: 0; ?>;

if (currentProductId > 0) {
    // Desktop Chat
    const chatMessages = document.getElementById('chat-messages');
    const chatForm = document.getElementById('chat-form');
    const chatInput = document.getElementById('chat-input');
    
    // Mobile Chat
    const chatMessagesMobile = document.getElementById('chat-messages-mobile');
    const chatFormMobile = document.getElementById('chat-form-mobile');
    const chatInputMobile = document.getElementById('chat-input-mobile');
    
    let lastHtml = '';
    let chatInterval = null;
    
    // Auto-resize textarea
    [chatInput, chatInputMobile].forEach(inp => {
        if (inp) {
            inp.addEventListener('input', function() {
                this.style.height = 'auto';
                this.style.height = Math.min(this.scrollHeight, 120) + 'px';
            });
        }
    });
    
    // Load Messages
    function loadMessages() {
        fetch(`messages.php?action=get_messages&product_id=${currentProductId}`)
            .then(r => r.json())
            .then(data => {
                if (!data.success) return;
                
                // Hide loading
                const loadings = document.querySelectorAll('[id^="chat-loading"]');
                loadings.forEach(el => el.classList.add('hidden'));
                
                renderMessages(data.data);
            })
            .catch(err => console.error('Error loading messages:', err));
    }
    
    // Render Messages
    function renderMessages(messages) {
        let html = '';
        if (messages.length === 0) {
            html = `<div class="h-full flex flex-col items-center justify-center text-gray-300 py-10">
                <span class="material-symbols-outlined text-5xl mb-3">chat_bubble_outline</span>
                <p class="text-sm">ยังไม่มีข้อความ เริ่มสนทนาได้เลย!</p>
            </div>`;
        } else {
            messages.forEach(msg => {
                const align = msg.is_me ? 'justify-end' : 'justify-start';
                const bubble = msg.is_me
                    ? 'bg-[#e60000] text-white rounded-2xl rounded-tr-sm'
                    : 'bg-white border border-gray-200 text-gray-800 rounded-2xl rounded-tl-sm shadow-sm';
                
                html += `<div class="flex w-full ${align} animate-fade-in-up">
                    <div class="max-w-[82%] flex flex-col ${msg.is_me ? 'items-end' : 'items-start'}">
                        ${!msg.is_me ? `<span class="text-[10px] font-bold text-gray-400 mb-1 px-2">Admin</span>` : ''}
                        <div class="px-4 py-2.5 text-sm leading-relaxed ${bubble}">${msg.message}</div>
                        <span class="text-[10px] text-gray-400 mt-1 px-1">${msg.time}</span>
                    </div>
                </div>`;
            });
        }
        
        if (html !== lastHtml) {
            if (chatMessages) chatMessages.innerHTML = html;
            if (chatMessagesMobile) chatMessagesMobile.innerHTML = html;
            lastHtml = html;
            scrollToBottom();
        }
    }
    
    // Scroll to bottom
    function scrollToBottom() {
        if (chatMessages) chatMessages.scrollTop = chatMessages.scrollHeight;
        if (chatMessagesMobile) chatMessagesMobile.scrollTop = chatMessagesMobile.scrollHeight;
    }
    
    // Handle Submit (Desktop + Mobile)
    function handleSubmit(form, input) {
        form.addEventListener('submit', function(e) {
            e.preventDefault();
            
            const message = input.value.trim();
            if (!message) return;
            
            const formData = new FormData(form);
            input.disabled = true;
            
            fetch('messages.php', {
                method: 'POST',
                body: formData
            })
            .then(r => r.json())
            .then(data => {
                if (data.success) {
                    input.value = '';
                    input.style.height = 'auto';
                    lastHtml = '';
                    loadMessages();
                } else {
                    alert(data.message || 'เกิดข้อผิดพลาด');
                }
            })
            .catch(err => {
                console.error('Error sending message:', err);
                alert('เกิดข้อผิดพลาดในการส่งข้อความ');
            })
            .finally(() => {
                input.disabled = false;
                input.focus();
            });
        });
        
        // Enter to submit
        input.addEventListener('keydown', function(e) {
            if (e.key === 'Enter' && !e.shiftKey) {
                e.preventDefault();
                form.dispatchEvent(new Event('submit'));
            }
        });
    }
    
    if (chatForm && chatInput) handleSubmit(chatForm, chatInput);
    if (chatFormMobile && chatInputMobile) handleSubmit(chatFormMobile, chatInputMobile);
    
    // Start
    loadMessages();
    chatInterval = setInterval(loadMessages, 4000);
}
</script>

<?php require_once 'includes/footer.php'; ?>