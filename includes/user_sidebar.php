<?php
// Path: GPFF/includes/user_sidebar.php
// User Sidebar (Fixed Image Path & Fallback) + Support Tickets Menu

// 1. เรียก Config เพื่อใช้ BASE_URL (ถ้ายังไม่มี)
if (!defined('BASE_URL')) {
    $config_path = __DIR__ . '/../config/config.php';
    if (file_exists($config_path)) {
        require_once $config_path;
    }
}

// 2. เตรียมข้อมูล User
$u_name = $user['name'] ?? $_SESSION['user_name'] ?? 'Guest';
$u_email = $user['email'] ?? $_SESSION['user_email'] ?? '';
$u_role = $user['role'] ?? $_SESSION['user_role'] ?? 'buyer';

// 3. จัดการรูปโปรไฟล์ (Image Logic)
$default_image = defined('BASE_URL') ? BASE_URL . '/assets/images/no-image.png' : 'assets/images/no-image.png';
$raw_image = '';

if (!empty($user['profile_image'])) {
    $raw_image = $user['profile_image'];
} elseif (!empty($_SESSION['user_avatar'])) {
    $raw_image = $_SESSION['user_avatar'];
}

if (empty($raw_image)) {
    $u_image = $default_image;
} elseif (strpos($raw_image, 'http') === 0) {
    $u_image = $raw_image; 
} else {
    $u_image = (defined('BASE_URL') ? BASE_URL : '') . '/' . ltrim($raw_image, '/');
}

$current_page = basename($_SERVER['PHP_SELF']);

// นับ Ticket ที่มีข้อความใหม่
$sidebar_unread_tickets = 0;
if (isset($_SESSION['user_id']) && isset($pdo)) {
    try {
        $stmt = $pdo->prepare("SELECT COUNT(DISTINCT t.id) FROM support_tickets t
                               INNER JOIN ticket_messages tm ON t.id = tm.ticket_id
                               WHERE t.user_id = ? 
                               AND tm.sender_type = 'admin' 
                               AND tm.is_read = 0");
        $stmt->execute([$_SESSION['user_id']]);
        $sidebar_unread_tickets = (int)$stmt->fetchColumn();
    } catch (PDOException $e) {}
}
?>

<div class="bg-white rounded-[24px] shadow-[0_4px_20px_rgba(0,0,0,0.03)] border border-gray-100 overflow-hidden sticky top-24">
    
    <div class="p-6 text-center border-b border-gray-50 bg-gradient-to-b from-white to-gray-50/50">
        <div class="w-24 h-24 mx-auto bg-gray-100 rounded-full overflow-hidden mb-3 border-4 border-white shadow-md group cursor-pointer relative">
            <img src="<?php echo htmlspecialchars($u_image); ?>" 
                 class="w-full h-full object-cover transition-transform duration-500 group-hover:scale-110" 
                 onerror="this.src='<?php echo $default_image; ?>'"
                 alt="Profile">
             <a href="profile.php" class="absolute inset-0 bg-black/30 flex items-center justify-center opacity-0 group-hover:opacity-100 transition-opacity">
                <span class="material-symbols-outlined text-white text-xl">edit</span>
             </a>
        </div>
        <h3 class="font-bold text-gray-900 text-lg line-clamp-1"><?php echo htmlspecialchars($u_name); ?></h3>
        <p class="text-gray-400 text-sm mb-3 truncate"><?php echo htmlspecialchars($u_email); ?></p>
        
        <?php if($u_role == 'seller'): ?>
            <span class="inline-flex items-center gap-1 bg-red-100 text-red-600 text-[11px] font-bold px-3 py-1 rounded-full uppercase tracking-wider">
                <span class="material-symbols-outlined text-[14px]">store</span> Seller Account
            </span>
        <?php else: ?>
            <span class="inline-flex items-center gap-1 bg-gray-100 text-gray-600 text-[11px] font-bold px-3 py-1 rounded-full uppercase tracking-wider">
                <span class="material-symbols-outlined text-[14px]">person</span> Buyer Account
            </span>
        <?php endif; ?>
    </div>

    <div class="p-4">
        <nav class="flex flex-col gap-1">
            
            <a href="dashboard.php" class="flex items-center gap-3 px-4 py-3 rounded-full transition-all font-bold text-sm <?php echo ($current_page == 'dashboard.php') ? 'bg-red-50 text-[#e60000]' : 'text-gray-600 hover:bg-gray-50 hover:text-gray-900'; ?>">
                <span class="material-symbols-outlined text-[20px]">dashboard</span>
                ภาพรวมบัญชี
            </a>

            
            <a href="wishlist.php" class="flex items-center gap-3 px-4 py-3 rounded-full transition-all font-bold text-sm <?php echo ($current_page == 'wishlist.php') ? 'bg-red-50 text-[#e60000]' : 'text-gray-600 hover:bg-gray-50 hover:text-gray-900'; ?>">
                <span class="material-symbols-outlined text-[20px]">favorite_border</span>
                สินค้าที่บันทึกไว้
            </a>



            <?php if($u_role == 'seller'): ?>
            <div class="px-4 py-2 text-[10px] font-bold text-gray-400 uppercase tracking-wider mt-2">สำหรับผู้ขาย</div>
            
            <a href="seller-inventory.php" class="flex items-center gap-3 px-4 py-3 rounded-full transition-all font-bold text-sm <?php echo ($current_page == 'seller-inventory.php') ? 'bg-red-50 text-[#e60000]' : 'text-gray-600 hover:bg-gray-50 hover:text-gray-900'; ?>">
                <span class="material-symbols-outlined text-[20px]">inventory_2</span>
                คลังสินค้าฝากขาย
            </a>

            <a href="seller-profile.php" class="flex items-center gap-3 px-4 py-3 rounded-full transition-all font-bold text-sm <?php echo ($current_page == 'seller-profile.php') ? 'bg-red-50 text-[#e60000]' : 'text-gray-600 hover:bg-gray-50 hover:text-gray-900'; ?>">
                <span class="material-symbols-outlined text-[20px]">storefront</span>
                จัดการข้อมูลร้านค้า
            </a>

            <a href="wallet.php" class="flex items-center gap-3 px-4 py-3 rounded-full transition-all font-bold text-sm <?php echo (strpos($current_page, 'wallet') === 0) ? 'bg-red-50 text-[#e60000]' : 'text-gray-600 hover:bg-gray-50 hover:text-gray-900'; ?>">
                <span class="material-symbols-outlined text-[20px]">account_balance_wallet</span>
                กระเป๋าเงิน
            </a>
            <?php endif; ?>

            <div class="px-4 py-2 text-[10px] font-bold text-gray-400 uppercase tracking-wider mt-2">เมนูหลัก</div>

            <a href="orders.php" class="flex items-center gap-3 px-4 py-3 rounded-full transition-all font-bold text-sm <?php echo ($current_page == 'orders.php' || $current_page == 'payment.php' || $current_page == 'order-detail.php') ? 'bg-red-50 text-[#e60000]' : 'text-gray-600 hover:bg-gray-50 hover:text-gray-900'; ?>">
                <span class="material-symbols-outlined text-[20px]">receipt_long</span>
                ประวัติคำสั่งซื้อ
            </a>

            <a href="my-garage.php" class="flex items-center gap-3 px-4 py-3 rounded-full transition-all font-bold text-sm <?php echo ($current_page == 'my-garage.php') ? 'bg-red-50 text-[#e60000]' : 'text-gray-600 hover:bg-gray-50 hover:text-gray-900'; ?>">
                <span class="material-symbols-outlined text-[20px]">two_wheeler</span>
                รถของฉัน
            </a>

            <a href="profile.php" class="flex items-center gap-3 px-4 py-3 rounded-full transition-all font-bold text-sm <?php echo ($current_page == 'profile.php') ? 'bg-red-50 text-[#e60000]' : 'text-gray-600 hover:bg-gray-50 hover:text-gray-900'; ?>">
                <span class="material-symbols-outlined text-[20px]">person</span>
                ข้อมูลส่วนตัว
            </a>

            <div class="px-4 py-2 text-[10px] font-bold text-gray-400 uppercase tracking-wider mt-2">ช่วยเหลือ</div>

            <a href="support-tickets.php" class="flex items-center gap-3 px-4 py-3 rounded-full transition-all font-bold text-sm <?php echo ($current_page == 'support-tickets.php' || $current_page == 'support-ticket-detail.php') ? 'bg-red-50 text-[#e60000]' : 'text-gray-600 hover:bg-gray-50 hover:text-gray-900'; ?>">
                <span class="material-symbols-outlined text-[20px]">support_agent</span>
                Support Tickets
                <?php if($sidebar_unread_tickets > 0): ?>
                    <span class="ml-auto text-[10px] bg-[#e60000] text-white px-1.5 py-0.5 rounded-full font-bold"><?php echo $sidebar_unread_tickets; ?></span>
                <?php endif; ?>
            </a>

            <a href="messages.php" class="flex items-center gap-3 px-4 py-3 rounded-full transition-all font-bold text-sm <?php echo ($current_page == 'messages.php') ? 'bg-red-50 text-[#e60000]' : 'text-gray-600 hover:bg-gray-50 hover:text-gray-900'; ?>">
                <span class="material-symbols-outlined text-[20px]">chat_bubble</span>
                แชทสินค้า
            </a>

            <div class="my-2 border-t border-gray-100"></div>

            <a href="logout.php" class="flex items-center gap-3 px-4 py-3 rounded-full transition-all font-bold text-sm text-gray-600 hover:bg-red-50 hover:text-red-600 group">
                <span class="material-symbols-outlined text-[20px] group-hover:text-red-600 transition-colors">logout</span>
                ออกจากระบบ
            </a>

        </nav>
    </div>
</div>