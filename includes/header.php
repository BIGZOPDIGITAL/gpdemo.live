<?php
// File: GPFF/includes/header.php
// Frontend Header with Smart Navigator & Image Error Handling (Fixed Image Paths)
// Updated: Added Notification System + Support Tickets Menu

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

// 1. โหลด Config เพื่อใช้ BASE_URL และ Database (สำคัญมากสำหรับรูปภาพ)
// ตรวจสอบ Path ให้แน่ใจว่าถูกต้อง
$config_path = __DIR__ . '/../config/config.php';
$db_path = __DIR__ . '/../config/database.php';

if (file_exists($config_path)) require_once $config_path;
if (file_exists($db_path)) require_once $db_path;

// ดึงข้อมูล Settings จาก Database
if (!function_exists('get_setting')) {
    function get_setting($key, $default = '') {
        global $pdo;
        try {
            if (!isset($pdo)) {
                require __DIR__ . '/../config/database.php';
            }
            $stmt = $pdo->prepare("SELECT setting_value FROM settings WHERE setting_key = ?");
            $stmt->execute([$key]);
            $value = $stmt->fetchColumn();
            return $value !== false ? $value : $default;
        } catch (PDOException $e) {
            return $default;
        }
    }
}

// โหลด Settings สำหรับ Header
$site_name = get_setting('site_name', 'GP.Parts');
$site_description = get_setting('site_description', 'ศูนย์รวมอะไหล่แต่งมอเตอร์ไซค์');
$site_keywords = get_setting('site_keywords', '');
$site_logo = get_setting('site_logo', '');
$site_favicon = get_setting('site_favicon', '');

// จัดการ Path รูปภาพ (ใช้ BASE_URL เสมอ เพื่อแก้ปัญหารูปแตก)
$settings_upload_path = (defined('BASE_URL') ? BASE_URL : '') . '/assets/uploads/settings/';
$default_no_image = (defined('BASE_URL') ? BASE_URL : '') . '/assets/images/no-image.png';

// Helper: แปลง Path รูปภาพให้สมบูรณ์ (Absolute Path)
if (!function_exists('get_image_url')) {
    function get_image_url($path) {
        if (empty($path)) return (defined('BASE_URL') ? BASE_URL : '') . '/assets/images/no-image.png';
        if (strpos($path, 'http') === 0) return $path; // กรณีเป็น URL ภายนอกอยู่แล้ว
        return (defined('BASE_URL') ? BASE_URL : '') . '/' . ltrim($path, '/'); // กรณีเป็น Path ภายใน ให้เติม BASE_URL
    }
}


// Helper functions ทั่วไป
if (!function_exists('is_logged_in')) {
    function is_logged_in() { return isset($_SESSION['user_id']); }
}
if (!function_exists('current_user')) {
    function current_user() { 
        return [
            'id' => $_SESSION['user_id'] ?? 0, 
            'name' => $_SESSION['user_name'] ?? 'User', 
            'email' => $_SESSION['user_email'] ?? ''
        ]; 
    }
}

// --- NEW: Notification Logic ---
$unread_count = 0;
$notifications = [];
$unread_messages_count = 0; // ← Chat Badge Counter
$unread_tickets_count = 0;  // ← Support Tickets Badge Counter

if (is_logged_in() && isset($pdo)) {
    try {
        // นับจำนวน Notifications ที่ยังไม่อ่าน
        $stmt = $pdo->prepare("SELECT COUNT(*) FROM notifications WHERE user_id = ? AND is_read = 0");
        $stmt->execute([$_SESSION['user_id']]);
        $unread_count = $stmt->fetchColumn();

        // ดึง 5 รายการล่าสุด
        $stmt = $pdo->prepare("SELECT * FROM notifications WHERE user_id = ? ORDER BY created_at DESC LIMIT 5");
        $stmt->execute([$_SESSION['user_id']]);
        $notifications = $stmt->fetchAll(PDO::FETCH_ASSOC);
        
        // ← นับแชทที่ Admin ตอบแล้ว แต่ User ยังไม่อ่าน
        $stmt = $pdo->prepare("SELECT COUNT(*) FROM product_inquiries 
                               WHERE user_id = ? 
                               AND sender_type = 'admin' 
                               AND is_read = 0");
        $stmt->execute([$_SESSION['user_id']]);
        $unread_messages_count = (int)$stmt->fetchColumn();
        
        // ← นับ Support Tickets ที่มีข้อความใหม่จาก Admin
        $stmt = $pdo->prepare("SELECT COUNT(DISTINCT t.id) FROM support_tickets t
                               INNER JOIN ticket_messages tm ON t.id = tm.ticket_id
                               WHERE t.user_id = ? 
                               AND tm.sender_type = 'admin' 
                               AND tm.is_read = 0");
        $stmt->execute([$_SESSION['user_id']]);
        $unread_tickets_count = (int)$stmt->fetchColumn();
        
    } catch (PDOException $e) {
        // Silent fail if table doesn't exist yet
    }
}
?>
<!DOCTYPE html>
<html lang="th">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0, maximum-scale=5.0, user-scalable=yes">
    <meta name="mobile-web-app-capable" content="yes">
    <meta name="apple-mobile-web-app-capable" content="yes">
    
    <title><?php echo isset($page_title) ? $page_title : $site_name . ' | ' . $site_description; ?></title>
    <meta name="description" content="<?php echo htmlspecialchars($site_description); ?>">
    <meta name="keywords" content="<?php echo htmlspecialchars($site_keywords); ?>">
    <?php if (function_exists('generate_csrf_token')): ?>
    <meta name="csrf-token" content="<?php echo htmlspecialchars(generate_csrf_token()); ?>">
    <?php endif; ?>
    
    <?php if (!empty($site_favicon)): ?>
    <link rel="icon" type="image/x-icon" href="<?php echo $settings_upload_path . htmlspecialchars($site_favicon); ?>">
    <link rel="shortcut icon" type="image/x-icon" href="<?php echo $settings_upload_path . htmlspecialchars($site_favicon); ?>">
    <?php endif; ?>
    
    <script src="https://cdn.tailwindcss.com?plugins=forms,container-queries"></script>
    
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700;800&family=Noto+Sans+Thai:wght@300;400;500;600;700&display=swap" rel="stylesheet">
    <link href="https://fonts.googleapis.com/css2?family=Sarabun:wght@300;400;500;600;700&display=swap" rel="stylesheet">
    
    <link href="https://fonts.googleapis.com/css2?family=Material+Symbols+Outlined:wght,FILL@100..700,0..1&display=swap" rel="stylesheet"/>
    <script src="https://kit.fontawesome.com/867b201773.js" crossorigin="anonymous"></script>
    
    <script id="tailwind-config">
        tailwind.config = {
            darkMode: "class",
            theme: {
                extend: {
                    colors: {
                        "primary": "#e60000",
                        "primary-hover": "#cc0000",
                        "background-light": "#F9FAFB",
                        "background-dark": "#0a0606",
                    },
                    fontFamily: {
                        "sans": ["Noto Sans Thai", "Sarabun", "sans-serif"],
                        "display": ["Noto Sans Thai", "sans-serif"]
                    },
                    borderRadius: { "DEFAULT": "16px" },
                    boxShadow: {
                        'glow': '0 0 15px rgba(230, 0, 0, 0.2)',
                        'soft': '0 10px 40px -10px rgba(0,0,0,0.08)',
                    }
                },
            },
        }
    </script>
    
    <style>
        /* Mobile-First Responsive Reset */
        * { box-sizing: border-box; }
        html, body { 
            font-family: 'Noto Sans Thai', sans-serif; 
            background-color: #F9FAFB; 
            color: #1a1a1a;
            overflow-x: hidden;
            max-width: 100vw;
        }
        
        /* Prevent horizontal scroll */
        body { width: 100%; position: relative; }
        
        /* Responsive images */
        img { max-width: 100%; height: auto; display: block; }
        
        ::-webkit-scrollbar { width: 6px; }
        ::-webkit-scrollbar-track { background: #f1f1f1; }
        ::-webkit-scrollbar-thumb { background: #ccc; border-radius: 3px; }
        ::-webkit-scrollbar-thumb:hover { background: #e60000; }
        
        .group:hover .group-hover\:block { display: block; animation: fadeIn 0.2s ease-out; }
        @keyframes fadeIn { from { opacity: 0; transform: translateY(10px); } to { opacity: 1; transform: translateY(0); } }
        
        /* Mobile dropdown - show when not hidden */
        .header-dropdown:not(.hidden) { display: block; animation: fadeIn 0.2s ease-out; }
        
        /* Focus Styles */
        input:focus, select:focus, textarea:focus, button:focus {
            outline: none !important;
            box-shadow: none !important;
        }
        
        /* Live Search & Navigator Styles */
        .search-dropdown {
            opacity: 0;
            visibility: hidden;
            transform: translateY(8px) scale(0.98);
            transition: all 0.2s cubic-bezier(0.4, 0, 0.2, 1);
            transform-origin: top center;
        }
        .search-dropdown.active {
            opacity: 1;
            visibility: visible;
            transform: translateY(0) scale(1);
        }
        .search-result-item { transition: all 0.15s ease; }
        .search-result-item:hover, .search-result-item.selected { background-color: #fef2f2; }
        .search-highlight { background-color: #fef08a; border-radius: 2px; padding: 0 1px; }
        
        /* Navigator Item Style */
        .nav-item { border-left: 3px solid transparent; }
        .nav-item:hover, .nav-item.selected { background-color: #f8fafc; }

        /* Skeleton Loading */
        .skeleton {
            background: linear-gradient(90deg, #f0f0f0 25%, #e0e0e0 50%, #f0f0f0 75%);
            background-size: 200% 100%;
            animation: skeleton-wave 1.5s ease-in-out infinite;
        }
        @keyframes skeleton-wave {
            0% { background-position: 200% 0; }
            100% { background-position: -200% 0; }
        }
        
        /* Mobile Search Overlay */
        .mobile-search-overlay { opacity: 0; visibility: hidden; transition: all 0.3s ease; }
        .mobile-search-overlay.active { opacity: 1; visibility: visible; }
        .mobile-search-panel { transform: translateY(-100%); transition: transform 0.3s cubic-bezier(0.4, 0, 0.2, 1); }
        .mobile-search-overlay.active .mobile-search-panel { transform: translateY(0); }
        
        /* Product Card Link */
        .product-card-link { display: block; cursor: pointer; }
        .product-card-link:hover .product-image { transform: scale(1.1); }
        
        /* Custom Scrollbar for Notification */
        .custom-scrollbar::-webkit-scrollbar { width: 4px; }
        .custom-scrollbar::-webkit-scrollbar-thumb { background: #e5e7eb; border-radius: 4px; }
    </style>
</head>
<body class="bg-background-light text-gray-900 antialiased selection:bg-primary selection:text-white flex flex-col min-h-screen">

<header class="sticky top-0 z-50 w-full border-b border-gray-200 bg-white/90 backdrop-blur-md px-3 sm:px-4 md:px-8 py-2.5 md:py-3 shadow-sm transition-all duration-300">
    <div class="w-full max-w-[1440px] mx-auto flex items-center justify-between gap-2 md:gap-4">
        
        <a href="index.php" class="flex items-center gap-1.5 md:gap-2 group shrink-0 mr-2 md:mr-4">
            <?php if (!empty($site_logo)): ?>
                <img 
                    src="<?php echo $settings_upload_path . htmlspecialchars($site_logo); ?>" 
                    alt="<?php echo htmlspecialchars($site_name); ?>" 
                    class="h-8 md:h-10 w-auto object-contain transition-transform duration-300 group-hover:scale-105"
                    onerror="this.onerror=null; this.src='<?php echo $default_no_image; ?>';"
                >
            <?php else: ?>
                <div class="bg-primary p-1.5 rounded-lg transform group-hover:rotate-12 transition-transform duration-300 shadow-md shadow-red-500/30">
                    <span class="material-symbols-outlined text-white text-2xl">settings_input_component</span>
                </div>
                <h1 class="text-2xl font-black tracking-tighter italic text-gray-900 font-display"><?php echo htmlspecialchars($site_name); ?></h1>
            <?php endif; ?>
        </a>
        
        <div class="hidden lg:flex flex-1 max-w-xl mx-auto transition-all duration-300 group/search focus-within:max-w-2xl">
            <div class="relative w-full" id="header-search-container">
                <div class="absolute inset-y-0 left-0 pl-4 flex items-center pointer-events-none text-gray-400 transition-colors group-focus-within/search:text-primary" id="header-search-icon">
                    <span class="material-symbols-outlined">search</span>
                </div>
                <input 
                    id="header-search-input"
                    class="block w-full bg-gray-50 border border-gray-200 rounded-full py-2.5 pl-12 pr-10 text-sm 
                           transition-all duration-300 
                           focus:bg-white focus:border-red-200 focus:ring-4 focus:ring-red-50/50 focus:shadow-glow
                           placeholder-gray-400 text-gray-700 font-medium" 
                    placeholder="ค้นหาสินค้าที่คุณต้องการ ..." 
                    type="text"
                    autocomplete="off"
                />
                <button 
                    id="header-search-clear" 
                    class="absolute inset-y-0 right-3 flex items-center text-gray-400 hover:text-gray-600 hidden"
                    type="button"
                >
                    <span class="material-symbols-outlined text-[18px]">close</span>
                </button>
                
                <div id="header-search-dropdown" class="search-dropdown absolute top-full left-0 right-0 mt-3 bg-white rounded-2xl shadow-soft border border-gray-100 overflow-hidden z-50 max-h-[600px] overflow-y-auto">
                </div>
            </div>
        </div>
        
        <nav class="hidden xl:flex items-center gap-1 mx-auto pl-4">
            <a href="index.php" class="px-4 py-2 text-sm font-bold text-gray-600 hover:text-primary hover:bg-red-50 rounded-full transition-all">หน้าแรก</a>
            <a href="marketplace.php" class="px-4 py-2 text-sm font-bold text-gray-600 hover:text-primary hover:bg-red-50 rounded-full transition-all">ตลาดอะไหล่</a>
            <a href="promotions.php" class="px-4 py-2 text-sm font-bold text-gray-600 hover:text-primary hover:bg-red-50 rounded-full transition-all">โปรโมชั่น</a>
        </nav>

        <div class="flex items-center gap-1 md:gap-2 lg:gap-3 ml-auto">
            
            <button 
                id="mobile-search-btn"
                class="flex lg:hidden p-1.5 md:p-2 rounded-full hover:bg-gray-100 text-gray-600 transition-colors"
                aria-label="ค้นหา"
            >
                <span class="material-symbols-outlined text-[22px] md:text-[24px]">search</span>
            </button>
            
            <a href="cart.php" class="flex p-1.5 md:p-2 rounded-full hover:bg-gray-100 text-gray-600 relative transition-colors duration-200 group">
                <span class="material-symbols-outlined text-[22px] md:text-[24px] group-hover:text-primary transition-colors">shopping_cart</span>
                <?php if(isset($_SESSION['cart']) && count($_SESSION['cart']) > 0): ?>
                    <span class="absolute top-1 right-1 w-2 h-2 bg-primary rounded-full ring-2 ring-white animate-pulse"></span>
                <?php endif; ?>
            </a>

            <a href="messages.php" class="flex p-1.5 md:p-2 rounded-full hover:bg-gray-100 text-gray-600 relative transition-colors duration-200 group">
                <span class="material-symbols-outlined text-[22px] md:text-[24px] group-hover:text-primary transition-colors">chat_bubble</span>
                <?php if($unread_messages_count > 0): ?>
                    <span class="absolute top-1 right-1 w-2 h-2 bg-primary rounded-full ring-2 ring-white animate-pulse"></span>
                <?php endif; ?>
            </a>


            <div class="h-6 w-px mx-1 bg-gray-200 hidden md:block"></div>

            <?php if (is_logged_in()): 
                $user = current_user();
                $raw_avatar = $_SESSION['user_avatar'] ?? '';
                $avatar_url = !empty($raw_avatar) 
                    ? ((strpos($raw_avatar, 'http') === 0) ? $raw_avatar : (defined('BASE_URL') ? BASE_URL : '') . '/' . ltrim($raw_avatar, '/'))
                    : $default_no_image;
            ?>

                <!-- Notification Bell -->
                <div class="relative group" id="notif-dropdown-wrapper">
                    <button class="flex p-1.5 md:p-2 rounded-full hover:bg-gray-100 text-gray-600 relative transition-colors" onclick="toggleDropdown('notif-dropdown', event)">
                        <span class="material-symbols-outlined text-[22px] md:text-[24px]">notifications</span>
                        <?php if($unread_count > 0): ?>
                            <span class="absolute top-1 right-1 w-2 h-2 bg-primary rounded-full ring-2 ring-white animate-pulse"></span>
                        <?php endif; ?>
                    </button>
                    
                    <div id="notif-dropdown" class="header-dropdown hidden lg:group-hover:block absolute right-0 top-full pt-2 w-80 z-50">
                        <div class="bg-white rounded-xl shadow-xl border border-gray-100 overflow-hidden ring-1 ring-black ring-opacity-5">
                            <div class="p-3 border-b border-gray-50 bg-gray-50/80 flex justify-between items-center">
                                <span class="text-xs text-gray-500 font-bold uppercase tracking-wider">การแจ้งเตือน</span>
                                <?php if($unread_count > 0): ?>
                                    <span class="text-[10px] bg-primary text-white px-2 py-0.5 rounded-full font-bold"><?php echo $unread_count; ?> ใหม่</span>
                                <?php endif; ?>
                            </div>
                            <div class="max-h-[300px] overflow-y-auto custom-scrollbar bg-white">
                                <?php if(empty($notifications)): ?>
                                    <div class="p-8 text-center text-sm text-gray-400">
                                        <span class="material-symbols-outlined text-3xl mb-1 text-gray-200">notifications_off</span>
                                        <p>ไม่มีการแจ้งเตือนใหม่</p>
                                    </div>
                                <?php else: ?>
                                    <?php foreach($notifications as $n): ?>
                                    <a href="<?php echo htmlspecialchars($n['link'] ?? '#'); ?>" class="block p-3 hover:bg-red-50 border-b border-gray-50 transition-colors relative <?php echo $n['is_read'] ? 'opacity-60 bg-gray-50/50' : 'bg-white'; ?>">
                                        <div class="flex gap-3">
                                            <div class="mt-1 flex-shrink-0 w-2 h-2 rounded-full <?php echo $n['is_read'] ? 'bg-transparent' : 'bg-primary'; ?>"></div>
                                            <div>
                                                <p class="text-sm font-bold text-gray-800 mb-0.5 line-clamp-1"><?php echo htmlspecialchars($n['title']); ?></p>
                                                <p class="text-xs text-gray-500 line-clamp-2"><?php echo htmlspecialchars($n['message']); ?></p>
                                                <p class="text-[10px] text-gray-400 mt-1"><?php echo date('d/m H:i', strtotime($n['created_at'])); ?></p>
                                            </div>
                                        </div>
                                    </a>
                                    <?php endforeach; ?>
                                <?php endif; ?>
                            </div>
                        </div>
                    </div>
                </div>

                <div class="relative group ml-1" id="user-dropdown-wrapper">
                    <button class="flex items-center gap-1.5 md:gap-2 pl-0.5 md:pl-1 pr-1.5 md:pr-2 py-0.5 md:py-1 rounded-full hover:bg-gray-50 transition-all border border-transparent hover:border-gray-100" onclick="toggleDropdown('user-dropdown', event)">
                        <img src="<?php echo $avatar_url; ?>" 
                             class="w-7 h-7 md:w-8 md:h-8 rounded-full object-cover shadow-sm bg-gray-100"
                             onerror="this.onerror=null; this.src='<?php echo $default_no_image; ?>';">
                        
                        <span class="hidden md:block text-sm font-bold text-gray-700 max-w-[100px] truncate"><?php echo htmlspecialchars($user['name']); ?></span>
                        <span class="material-symbols-outlined text-gray-400">expand_more</span>
                    </button>
                    
                    <div id="user-dropdown" class="header-dropdown hidden lg:group-hover:block absolute right-0 top-full pt-2 w-60 z-50">
                        <div class="bg-white rounded-xl shadow-xl border border-gray-100 overflow-hidden ring-1 ring-black ring-opacity-5">
                            <div class="p-4 border-b border-gray-50 bg-gray-50/80">
                                <p class="text-xs text-gray-500 font-bold uppercase tracking-wider">บัญชีของฉัน</p>
                                <p class="text-sm font-bold text-gray-800 truncate"><?php echo htmlspecialchars($user['email'] ?? ''); ?></p>
                            </div>
                            <ul class="py-2 text-sm text-gray-700">
                                <li><a href="profile.php" class="block px-4 py-2.5 hover:bg-red-50 hover:text-primary flex items-center gap-3"><span class="material-symbols-outlined text-[20px] text-gray-400">person</span> ข้อมูลส่วนตัว</a></li>
                                <li><a href="orders.php" class="block px-4 py-2.5 hover:bg-red-50 hover:text-primary flex items-center gap-3"><span class="material-symbols-outlined text-[20px] text-gray-400">receipt_long</span> รายการสั่งซื้อ</a></li>
                                <li>
                                    <a href="support-tickets.php" class="block px-4 py-2.5 hover:bg-red-50 hover:text-primary flex items-center gap-3 relative">
                                        <span class="material-symbols-outlined text-[20px] text-gray-400">support_agent</span> 
                                        Support Tickets
                                        <?php if($unread_tickets_count > 0): ?>
                                            <span class="ml-auto text-[10px] bg-primary text-white px-1.5 py-0.5 rounded-full font-bold"><?php echo $unread_tickets_count; ?></span>
                                        <?php endif; ?>
                                    </a>
                                </li>

                                <li><a href="my-garage.php" class="block px-4 py-2.5 hover:bg-red-50 hover:text-primary flex items-center gap-3"><span class="material-symbols-outlined text-[20px] text-gray-400">two_wheeler</span> รถของฉัน</a></li>


                                <li><a href="wishlist.php" class="block px-4 py-2.5 hover:bg-red-50 hover:text-primary flex items-center gap-3"><span class="material-symbols-outlined text-[20px] text-gray-400">favorite_border</span> สินค้าที่บันทึกไว้</a></li>


                                <?php if($_SESSION['user_role'] == 'seller'): ?>
                                    <li class="border-t border-gray-50 my-1"></li>
                                    <li><a href="seller-inventory.php" class="block px-4 py-2.5 hover:bg-red-50 hover:text-primary flex items-center gap-3"><span class="material-symbols-outlined text-[20px] text-gray-400">inventory_2</span> คลังสินค้า</a></li>
                                    <li><a href="wallet.php" class="block px-4 py-2.5 hover:bg-red-50 hover:text-primary flex items-center gap-3"><span class="material-symbols-outlined text-[20px] text-gray-400">account_balance_wallet</span> กระเป๋าเงิน</a></li>
                                <?php endif; ?>
                            </ul>
                            <div class="border-t border-gray-100 py-2">
                                <a href="logout.php" class="block px-4 py-2 text-red-600 hover:bg-red-50 flex items-center gap-3 font-bold transition-colors">
                                    <span class="material-symbols-outlined text-[20px]">logout</span> ออกจากระบบ
                                </a>
                            </div>
                        </div>
                    </div>
                </div>

            <?php else: ?>
                <div class="flex items-center gap-1 md:gap-2">
                    <a href="login.php" class="flex text-xs md:text-sm font-bold text-gray-600 hover:text-primary px-3 md:px-4 py-2 rounded-full hover:bg-gray-50 transition-all">
                        เข้าสู่ระบบ
                    </a>
                    <a href="register.php" class="flex items-center gap-1 bg-gray-900 hover:bg-black text-white text-xs font-bold px-3 md:px-5 py-2 md:py-2.5 rounded-full transition-all transform hover:-translate-y-0.5 shadow-lg shadow-gray-900/20">
                        <span class="material-symbols-outlined text-[16px] md:text-[18px]">person_add</span>
                        <span class="hidden sm:inline">สมัครสมาชิก</span>
                    </a>
                </div>
            <?php endif; ?>

        </div>
    </div>
</header>

<div id="mobile-search-overlay" class="mobile-search-overlay fixed inset-0 z-[100] bg-black/60 lg:hidden backdrop-blur-sm">
    <div class="mobile-search-panel bg-white w-full rounded-b-3xl shadow-xl overflow-hidden">
        <div class="p-4 border-b border-gray-100 bg-white">
            <div class="flex items-center gap-3">
                <button id="mobile-search-close" class="p-2 -ml-2 rounded-full hover:bg-gray-100 text-gray-500">
                    <span class="material-symbols-outlined">arrow_back</span>
                </button>
                <div class="relative flex-1">
                    <span class="material-symbols-outlined absolute left-3 top-1/2 -translate-y-1/2 text-gray-400">search</span>
                    <input 
                        id="mobile-search-input"
                        type="text"
                        class="w-full bg-gray-100 border-0 focus:ring-2 focus:ring-primary/20 rounded-full py-3 pl-10 pr-10 text-sm transition-all"
                        placeholder="ค้นหาอะไหล่ หรือเมนู..."
                        autocomplete="off"
                    />
                    <button 
                        id="mobile-search-clear"
                        class="absolute right-3 top-1/2 -translate-y-1/2 text-gray-400 hover:text-gray-600 hidden"
                    >
                        <span class="material-symbols-outlined text-[18px]">close</span>
                    </button>
                </div>
            </div>
        </div>
        
        <div id="mobile-search-results" class="max-h-[70vh] overflow-y-auto bg-white">
            <div class="p-5" id="mobile-search-initial">
                <p class="text-xs text-gray-400 font-bold uppercase tracking-wider mb-4">เมนูลัดแนะนำ</p>
                <div class="grid grid-cols-2 gap-3 mb-6">
                    <a href="orders.php" class="flex items-center gap-2 p-3 rounded-xl bg-gray-50 hover:bg-red-50 transition-colors group">
                        <div class="w-8 h-8 rounded-lg bg-white flex items-center justify-center text-primary shadow-sm group-hover:scale-110 transition-transform">
                            <span class="material-symbols-outlined text-[20px]">receipt_long</span>
                        </div>
                        <span class="text-sm font-bold text-gray-700">ออเดอร์</span>
                    </a>
                    <a href="cart.php" class="flex items-center gap-2 p-3 rounded-xl bg-gray-50 hover:bg-red-50 transition-colors group">
                        <div class="w-8 h-8 rounded-lg bg-white flex items-center justify-center text-primary shadow-sm group-hover:scale-110 transition-transform">
                            <span class="material-symbols-outlined text-[20px]">shopping_cart</span>
                        </div>
                        <span class="text-sm font-bold text-gray-700">ตะกร้า</span>
                    </a>
                    <a href="profile.php" class="flex items-center gap-2 p-3 rounded-xl bg-gray-50 hover:bg-red-50 transition-colors group">
                        <div class="w-8 h-8 rounded-lg bg-white flex items-center justify-center text-primary shadow-sm group-hover:scale-110 transition-transform">
                            <span class="material-symbols-outlined text-[20px]">person</span>
                        </div>
                        <span class="text-sm font-bold text-gray-700">โปรไฟล์</span>
                    </a>
                    <a href="support-tickets.php" class="flex items-center gap-2 p-3 rounded-xl bg-gray-50 hover:bg-red-50 transition-colors group">
                        <div class="w-8 h-8 rounded-lg bg-white flex items-center justify-center text-primary shadow-sm group-hover:scale-110 transition-transform">
                            <span class="material-symbols-outlined text-[20px]">support_agent</span>
                        </div>
                        <span class="text-sm font-bold text-gray-700">Support</span>
                    </a>
                </div>
                
                <p class="text-xs text-gray-400 font-bold uppercase tracking-wider mb-3">หมวดหมู่ยอดนิยม</p>
                <div class="flex flex-wrap gap-2">
                    <a href="marketplace.php?cat=brakes" class="px-4 py-2 rounded-full bg-gray-100 hover:bg-red-100 hover:text-primary text-xs font-bold text-gray-600 transition-all">ระบบเบรก</a>
                    <a href="marketplace.php?cat=suspension" class="px-4 py-2 rounded-full bg-gray-100 hover:bg-red-100 hover:text-primary text-xs font-bold text-gray-600 transition-all">โช้คอัพ</a>
                    <a href="marketplace.php?cat=exhausts" class="px-4 py-2 rounded-full bg-gray-100 hover:bg-red-100 hover:text-primary text-xs font-bold text-gray-600 transition-all">ท่อไอเสีย</a>
                    <a href="marketplace.php?cat=wheels" class="px-4 py-2 rounded-full bg-gray-100 hover:bg-red-100 hover:text-primary text-xs font-bold text-gray-600 transition-all">ล้อ/ยาง</a>
                </div>
            </div>
            
            <div id="mobile-search-content" class="p-4"></div>
        </div>
    </div>
</div>

<script>
// Page Load Time for Analytics
window.GP_PAGE_LOAD_TIME = Date.now();

// ============================================================
// GP Live Search Class (Universal: Desktop & Mobile)
// ============================================================
class GPLiveSearch {
    constructor(options = {}) {
        this.inputEl = document.querySelector(options.inputSelector);
        this.dropdownEl = document.querySelector(options.dropdownSelector);
        this.clearBtn = document.querySelector(options.clearSelector);
        this.iconEl = document.querySelector(options.iconSelector);
        this.apiUrl = options.apiUrl || 'api/search.php';
        this.trackClickUrl = options.trackClickUrl || 'api/track-click.php';
        this.debounceTime = options.debounceTime || 200;
        this.minChars = options.minChars || 1;
        this.isMobile = options.isMobile || false;
        
        this.debounceTimer = null;
        this.currentRequest = null;
        
        if (this.inputEl) this.init();
    }
    
    init() {
        this.inputEl.addEventListener('input', (e) => this.handleInput(e));
        this.inputEl.addEventListener('keydown', (e) => this.handleKeydown(e));
        this.inputEl.addEventListener('focus', () => this.handleFocus());
        
        if (this.clearBtn) {
            this.clearBtn.addEventListener('click', () => this.clearSearch());
        }
        
        if (!this.isMobile) {
            document.addEventListener('click', (e) => {
                if (!this.inputEl.contains(e.target) && !this.dropdownEl.contains(e.target)) {
                    this.hideDropdown();
                }
            });
        }
    }
    
    handleInput(e) {
        const query = e.target.value.trim();
        this.toggleUIState(query);
        
        clearTimeout(this.debounceTimer);
        
        if (query.length < this.minChars) {
            this.hideDropdown();
            if (this.isMobile) {
                document.getElementById('mobile-search-initial')?.classList.remove('hidden');
                document.getElementById('mobile-search-content').innerHTML = '';
            }
            return;
        }
        
        this.debounceTimer = setTimeout(() => this.performSearch(query), this.debounceTime);
    }
    
    async performSearch(query) {
        if (this.currentRequest) this.currentRequest.abort();
        
        const controller = new AbortController();
        this.currentRequest = controller;
        
        this.renderLoading();
        
        try {
            const response = await fetch(`${this.apiUrl}?q=${encodeURIComponent(query)}&limit=8`, {
                signal: controller.signal
            });
            
            if (!response.ok) throw new Error('Network error');
            
            const data = await response.json();
            this.renderResults(data, query);
            
        } catch (error) {
            if (error.name !== 'AbortError') {
                this.renderError();
            }
        }
    }
    
    renderLoading() {
        const html = `
            <div class="p-4">
                <div class="flex items-center gap-3 mb-3">
                    <div class="skeleton w-16 h-16 rounded-xl"></div>
                    <div class="flex-1 space-y-2">
                        <div class="skeleton h-4 w-3/4 rounded"></div>
                        <div class="skeleton h-3 w-1/2 rounded"></div>
                    </div>
                </div>
                <div class="flex items-center gap-3">
                    <div class="skeleton w-16 h-16 rounded-xl"></div>
                    <div class="flex-1 space-y-2">
                        <div class="skeleton h-4 w-2/3 rounded"></div>
                        <div class="skeleton h-3 w-1/3 rounded"></div>
                    </div>
                </div>
            </div>
        `;
        
        if (this.isMobile) {
            document.getElementById('mobile-search-initial')?.classList.add('hidden');
            document.getElementById('mobile-search-content').innerHTML = html;
        } else {
            this.dropdownEl.innerHTML = html;
            this.showDropdown();
        }
    }
    
    renderResults(data, query) {
        const products = data.products || [];
        const navigators = data.navigators || [];
        
        let html = '';
        
        // Navigator Results (Quick Links)
        if (navigators.length > 0) {
            html += `
                <div class="p-3 border-b border-gray-100">
                    <p class="text-[10px] text-gray-400 font-bold uppercase tracking-wider mb-2 px-1">เมนูลัด</p>
                    <div class="space-y-1">
            `;
            navigators.forEach(nav => {
                html += `
                    <a href="${nav.url}" class="nav-item flex items-center gap-3 p-2 rounded-xl hover:bg-red-50 transition-colors group">
                        <div class="w-10 h-10 rounded-xl ${nav.color || 'bg-gray-100'} flex items-center justify-center text-white shadow-sm">
                            <span class="material-symbols-outlined text-lg">${nav.icon}</span>
                        </div>
                        <div>
                            <p class="font-bold text-gray-800 text-sm group-hover:text-primary">${nav.title}</p>
                            <p class="text-xs text-gray-400">${nav.description || ''}</p>
                        </div>
                    </a>
                `;
            });
            html += '</div></div>';
        }
        
        // Product Results
        if (products.length > 0) {
            html += `
                <div class="p-3">
                    <p class="text-[10px] text-gray-400 font-bold uppercase tracking-wider mb-2 px-1">สินค้า</p>
                    <div class="space-y-1">
            `;
            products.forEach((p, index) => {
                const thumb = p.thumbnail || 'assets/images/no-image.png';
                const highlightedName = this.highlightMatch(p.name, query);
                
                html += `
                    <a href="product-detail.php?id=${p.id}" 
                       class="search-result-item flex items-center gap-3 p-2 rounded-xl transition-colors group"
                       data-product-id="${p.id}"
                       data-position="${index + 1}">
                        <div class="w-14 h-14 rounded-xl overflow-hidden bg-gray-100 border border-gray-100 shrink-0">
                            <img src="${thumb}" class="w-full h-full object-cover" 
                                 onerror="this.src='assets/images/no-image.png'" alt="${p.name}">
                        </div>
                        <div class="flex-1 min-w-0">
                            <p class="font-bold text-gray-800 text-sm group-hover:text-primary truncate">${highlightedName}</p>
                            <div class="flex items-center gap-2 mt-0.5">
                                <span class="text-primary font-black text-sm">฿${Number(p.price).toLocaleString()}</span>
                                ${p.brand ? `<span class="text-[10px] bg-gray-100 text-gray-500 px-2 py-0.5 rounded-full font-bold">${p.brand}</span>` : ''}
                            </div>
                        </div>
                        <span class="material-symbols-outlined text-gray-300 group-hover:text-primary transition-colors">arrow_forward</span>
                    </a>
                `;
            });
            html += '</div></div>';
            
            // View All Link
            html += `
                <div class="p-3 border-t border-gray-100 bg-gray-50/50">
                    <a href="marketplace.php?q=${encodeURIComponent(query)}" 
                       class="flex items-center justify-center gap-2 text-sm font-bold text-primary hover:text-red-700 transition-colors py-2">
                        ดูทั้งหมด
                        <span class="material-symbols-outlined text-lg">arrow_forward</span>
                    </a>
                </div>
            `;
        }
        
        // No Results
        if (products.length === 0 && navigators.length === 0) {
            html = `
                <div class="p-8 text-center">
                    <div class="w-16 h-16 mx-auto mb-3 bg-gray-100 rounded-full flex items-center justify-center">
                        <span class="material-symbols-outlined text-3xl text-gray-300">search_off</span>
                    </div>
                    <p class="text-gray-600 font-bold mb-1">ไม่พบผลลัพธ์</p>
                    <p class="text-sm text-gray-400">ลองค้นหาด้วยคำอื่น</p>
                </div>
            `;
        }
        
        if (this.isMobile) {
            document.getElementById('mobile-search-initial')?.classList.add('hidden');
            document.getElementById('mobile-search-content').innerHTML = html;
        } else {
            this.dropdownEl.innerHTML = html;
            this.showDropdown();
        }
    }
    
    renderError() {
        const html = `
            <div class="p-8 text-center">
                <div class="w-12 h-12 mx-auto mb-3 bg-red-100 rounded-full flex items-center justify-center">
                    <span class="material-symbols-outlined text-2xl text-red-500">error</span>
                </div>
                <p class="text-gray-600 font-medium">เกิดข้อผิดพลาด</p>
                <p class="text-sm text-gray-400">กรุณาลองใหม่อีกครั้ง</p>
            </div>
        `;
        if (this.isMobile) {
            document.getElementById('mobile-search-content').innerHTML = html;
        } else {
            this.dropdownEl.innerHTML = html;
            this.showDropdown();
        }
    }

    handleKeydown(e) {
        if (e.key === 'Enter' && this.inputEl.value.trim()) {
            window.location.href = `marketplace.php?q=${encodeURIComponent(this.inputEl.value.trim())}`;
        }
    }

    handleFocus() {
        if (this.inputEl.value.trim().length >= this.minChars) this.showDropdown();
    }
    
    showDropdown() { if (!this.isMobile) this.dropdownEl.classList.add('active'); }
    hideDropdown() { if (!this.isMobile) this.dropdownEl.classList.remove('active'); }
    
    clearSearch() {
        this.inputEl.value = '';
        this.hideDropdown();
        this.toggleUIState('');
        this.inputEl.focus();
        if (this.isMobile) {
            document.getElementById('mobile-search-initial')?.classList.remove('hidden');
            document.getElementById('mobile-search-content').innerHTML = '';
        }
    }
    
    toggleUIState(query) {
        if (this.clearBtn) this.clearBtn.classList.toggle('hidden', query.length === 0);
        if (this.iconEl) {
            this.iconEl.classList.toggle('text-primary', query.length > 0);
            this.iconEl.classList.toggle('text-gray-400', query.length === 0);
        }
    }
    
    highlightMatch(text, query) {
        if (!query) return this.escapeHtml(text);
        const escaped = this.escapeHtml(text);
        const regex = new RegExp(`(${this.escapeRegex(query)})`, 'gi');
        return escaped.replace(regex, '<mark class="search-highlight">$1</mark>');
    }
    
    escapeHtml(text) { return document.createElement('div').appendChild(document.createTextNode(text)).parentNode.innerHTML; }
    escapeRegex(str) { return str.replace(/[.*+?^${}()|[\]\\]/g, '\\$&'); }
}

// ============================================================
// GP Product Click Tracker
// ============================================================
class GPProductTracker {
    constructor(options = {}) {
        this.apiUrl = options.apiUrl || 'api/track-product-click.php';
        this.sourcePage = options.sourcePage || 'unknown';
        this.context = options.context || {};
        
        this.init();
    }
    
    init() {
        // Track scroll depth
        this.maxScrollDepth = 0;
        window.addEventListener('scroll', () => {
            const scrollTop = window.scrollY;
            const docHeight = document.documentElement.scrollHeight - window.innerHeight;
            const scrollPercent = Math.round((scrollTop / docHeight) * 100);
            this.maxScrollDepth = Math.max(this.maxScrollDepth, scrollPercent);
        });
    }
    
    // Track a product click
    async trackClick(productId, position, clickElement = 'card') {
        const timeOnPage = Math.round((Date.now() - window.GP_PAGE_LOAD_TIME) / 1000);
        
        const data = {
            product_id: productId,
            source_page: this.sourcePage,
            position: position,
            click_element: clickElement,
            time_on_page: timeOnPage,
            scroll_depth: this.maxScrollDepth,
            viewport_width: window.innerWidth,
            is_mobile: window.innerWidth < 768,
            ...this.context
        };
        
        try {
            // Use sendBeacon for reliable tracking even on page unload
            if (navigator.sendBeacon) {
                navigator.sendBeacon(this.apiUrl, JSON.stringify(data));
            } else {
                await fetch(this.apiUrl, {
                    method: 'POST',
                    headers: { 'Content-Type': 'application/json' },
                    body: JSON.stringify(data)
                });
            }
        } catch (e) {
            // Silent fail
        }
    }
    
    // Attach tracking to product cards
    attachToCards(containerSelector = '.product-grid') {
        const container = document.querySelector(containerSelector);
        if (!container) return;
        
        const cards = container.querySelectorAll('[data-product-id]');
        cards.forEach((card, index) => {
            const productId = parseInt(card.dataset.productId);
            const position = index + 1;
            
            // Track clicks on different elements
            card.addEventListener('click', (e) => {
                let clickElement = 'card';
                
                if (e.target.closest('.product-image, .product-image-wrapper, img')) {
                    clickElement = 'image';
                } else if (e.target.closest('.product-title, h4, h3')) {
                    clickElement = 'title';
                } else if (e.target.closest('.add-to-cart-btn, .cart-btn')) {
                    clickElement = 'cart_button';
                }
                
                this.trackClick(productId, position, clickElement);
            });
        });
    }
}

// Make classes globally available
window.GPLiveSearch = GPLiveSearch;
window.GPProductTracker = GPProductTracker;

// Initialize Header Searches
// Mobile Dropdown Toggle (for User Menu & Notifications)
function toggleDropdown(dropdownId, event) {
    event.stopPropagation();
    const dropdown = document.getElementById(dropdownId);
    if (!dropdown) return;
    
    // Close other dropdowns first
    document.querySelectorAll('.header-dropdown').forEach(d => {
        if (d.id !== dropdownId) d.classList.add('hidden');
    });
    
    // Toggle current dropdown
    dropdown.classList.toggle('hidden');
}

// Close dropdowns when clicking outside
document.addEventListener('click', (e) => {
    const notifWrapper = document.getElementById('notif-dropdown-wrapper');
    const userWrapper = document.getElementById('user-dropdown-wrapper');
    
    if (notifWrapper && !notifWrapper.contains(e.target)) {
        document.getElementById('notif-dropdown')?.classList.add('hidden');
    }
    if (userWrapper && !userWrapper.contains(e.target)) {
        document.getElementById('user-dropdown')?.classList.add('hidden');
    }
});

document.addEventListener('DOMContentLoaded', () => {
    // Desktop Header Search
    new GPLiveSearch({
        inputSelector: '#header-search-input',
        dropdownSelector: '#header-search-dropdown',
        clearSelector: '#header-search-clear',
        iconSelector: '#header-search-icon',
        apiUrl: 'api/search.php',
        trackClickUrl: 'api/track-click.php'
    });
    
    // Mobile Search Logic
    const mobileOverlay = document.getElementById('mobile-search-overlay');
    const mobileSearchBtn = document.getElementById('mobile-search-btn');
    const mobileCloseBtn = document.getElementById('mobile-search-close');
    const mobileInput = document.getElementById('mobile-search-input');
    
    let mobileSearch = null;
    
    mobileSearchBtn?.addEventListener('click', () => {
        mobileOverlay.classList.add('active');
        document.body.style.overflow = 'hidden';
        setTimeout(() => mobileInput?.focus(), 300);
        
        if (!mobileSearch) {
            mobileSearch = new GPLiveSearch({
                inputSelector: '#mobile-search-input',
                dropdownSelector: '#mobile-search-content',
                clearSelector: '#mobile-search-clear',
                apiUrl: 'api/search.php',
                trackClickUrl: 'api/track-click.php',
                isMobile: true
            });
        }
    });
    
    mobileCloseBtn?.addEventListener('click', () => {
        mobileOverlay.classList.remove('active');
        document.body.style.overflow = '';
    });
    
    mobileOverlay?.addEventListener('click', (e) => {
        if (e.target === mobileOverlay) {
            mobileOverlay.classList.remove('active');
            document.body.style.overflow = '';
        }
    });
});
</script>