<?php
// หาชื่อไฟล์ปัจจุบันเพื่อทำ Active State
$current_page = basename($_SERVER['PHP_SELF']);
$current_path = $_SERVER['REQUEST_URI'];

$site_logo = get_setting('site_logo', '');
$site_favicon = get_setting('site_favicon', '');

// Path สำหรับรูปภาพ Settings
$settings_upload_path = '/assets/uploads/settings/';

?>
<style type="text/css">
    .material-symbols-outlined { font-size: 19px; }
    
    /* Sidebar Collapse Styles */
    #admin-sidebar { width: 256px; }
    #admin-sidebar.collapsed { width: 72px; }
    #admin-sidebar.collapsed .sidebar-text { display: none; }
    #admin-sidebar.collapsed .sidebar-logo { display: none; }
    #admin-sidebar.collapsed .sidebar-logo-mini { display: flex !important; }
    #admin-sidebar.collapsed .sidebar-section-title { display: none; }
    #admin-sidebar.collapsed .nav-item { justify-content: center; padding-left: 0; padding-right: 0; }
    #admin-sidebar.collapsed .nav-item .material-symbols-outlined { margin: 0; }
    /* Toggle icon in header rotates when sidebar collapsed */
    .sidebar-collapsed .toggle-icon { transform: rotate(180deg); }
    
    /* Main content adjustment */
    #main-content { margin-left: 256px; }
    #main-content.sidebar-collapsed { margin-left: 72px; }
    
    /* Tooltip for collapsed sidebar */
    #admin-sidebar.collapsed .nav-item { position: relative; }
    #admin-sidebar.collapsed .nav-item:hover::after {
        content: attr(data-tooltip);
        position: absolute;
        left: 100%;
        top: 50%;
        transform: translateY(-50%);
        background: #333;
        color: white;
        padding: 6px 12px;
        border-radius: 6px;
        font-size: 12px;
        white-space: nowrap;
        z-index: 100;
        margin-left: 10px;
        box-shadow: 0 2px 10px rgba(0,0,0,0.2);
    }
    #admin-sidebar.collapsed .nav-item:hover::before {
        content: '';
        position: absolute;
        left: 100%;
        top: 50%;
        transform: translateY(-50%);
        border: 6px solid transparent;
        border-right-color: #333;
        margin-left: -2px;
    }
</style>
<aside id="admin-sidebar" class="bg-[#1a1a1a] text-gray-400 flex flex-col h-screen fixed left-0 top-0 z-50 transition-all duration-300">
    <div class="p-4 flex items-center justify-center border-b border-gray-800 bg-[#111]">
        <a href="<?php echo ADMIN_URL; ?>/index.php" class="sidebar-logo">
            <img 
                src="<?php echo $settings_upload_path . htmlspecialchars($site_logo); ?>" 
                alt="<?php echo htmlspecialchars($site_name ?? 'GP.Parts'); ?>" 
                class="h-10 w-auto object-contain transition-transform duration-300 hover:scale-105" style="height: 58px;"
                onerror="this.style.display='none';"
            >
        </a>
        <a href="<?php echo ADMIN_URL; ?>/index.php" class="sidebar-logo-mini hidden w-10 h-10 bg-[#e60000] rounded-xl items-center justify-center text-white font-black text-lg">
            GP
        </a>
    </div>

    <nav class="flex-1 overflow-y-auto py-4 px-3 space-y-1">
        
        <p class="sidebar-section-title px-3 text-xs font-bold text-gray-500 uppercase tracking-wider mb-2 mt-2">ภาพรวม</p>
        
        <a href="<?php echo ADMIN_URL; ?>/index.php" data-tooltip="Dashboard" class="nav-item flex items-center gap-3 px-3 py-2.5 rounded-full text-white transition-colors <?php echo $current_page == 'index.php' && strpos($current_path, '/modules/') === false ? 'text-red-600' : 'hover:bg-gray-800 hover:text-white'; ?>">
            <span class="material-symbols-outlined">dashboard</span>
            <span class="sidebar-text text-sm font-medium">Dashboard</span>
        </a>

        <p class="sidebar-section-title px-3 text-xs font-bold text-gray-500 uppercase tracking-wider mb-2 pt-6">AI ช่วยเหลือ</p>

        <a href="<?php echo ADMIN_URL; ?>/modules/ai/index.php" data-tooltip="AI Assistant" class="nav-item flex items-center gap-3 px-3 py-2.5 rounded-full text-white transition-colors <?php echo (strpos($current_path, '/ai/') !== false && strpos($current_path, '/analytics-pro/') === false) ? 'bg-red-600 text-white shadow-md' : 'hover:bg-gray-800 hover:text-white'; ?>">
            <span class="material-symbols-outlined">smart_toy</span>
            <span class="sidebar-text text-sm font-medium">AI Assistant</span>
        </a>

        <a href="<?php echo ADMIN_URL; ?>/modules/analytics-pro/index.php" data-tooltip="AI Analytics" class="nav-item flex items-center gap-3 px-3 py-2.5 rounded-full text-white transition-colors <?php echo (strpos($current_path, '/analytics-pro/') !== false) ? 'bg-red-600 text-white shadow-md' : 'hover:bg-gray-800 hover:text-white'; ?>">
            <span class="material-symbols-outlined">analytics</span>
            <span class="sidebar-text text-sm font-medium">AI Analytics</span>
        </a>

        <p class="sidebar-section-title px-3 text-xs font-bold text-gray-500 uppercase tracking-wider mb-2 pt-6">การขาย</p>

        <a href="<?php echo ADMIN_URL; ?>/modules/orders/index.php" data-tooltip="คำสั่งซื้อ" class="nav-item flex items-center gap-3 px-3 py-2.5 rounded-full text-white transition-colors <?php echo (strpos($current_path, '/orders/') !== false && strpos($current_path, '/shipments/') === false) ? 'bg-red-600 text-white shadow-md' : 'hover:bg-gray-800 hover:text-white'; ?>">
            <span class="material-symbols-outlined">shopping_cart</span>
            <span class="sidebar-text text-sm font-medium">คำสั่งซื้อ</span>
        </a>

        <a href="<?php echo ADMIN_URL; ?>/modules/shipments/index.php" data-tooltip="การจัดส่ง" class="nav-item flex items-center gap-3 px-3 py-2.5 rounded-full text-white transition-colors <?php echo (strpos($current_path, '/shipments/') !== false) ? 'bg-red-600 text-white shadow-md' : 'hover:bg-gray-800 hover:text-white'; ?>">
            <span class="material-symbols-outlined">local_shipping</span>
            <span class="sidebar-text text-sm font-medium">การจัดส่ง</span>
        </a>

        <a href="<?php echo ADMIN_URL; ?>/modules/qc_inspection/index.php" data-tooltip="ตรวจสภาพ" class="nav-item flex items-center gap-3 px-3 py-2.5 rounded-full text-white transition-colors <?php echo (strpos($current_path, '/qc_inspection/') !== false) ? 'bg-red-600 text-white shadow-md' : 'hover:bg-gray-800 hover:text-white'; ?>">
            <span class="material-symbols-outlined">biotech</span>
            <span class="sidebar-text text-sm font-medium">ตรวจสภาพ</span>
        </a>

        <a href="<?php echo ADMIN_URL; ?>/modules/finance/index.php" data-tooltip="ถอนเงิน" class="nav-item flex items-center gap-3 px-3 py-2.5 rounded-full text-white transition-colors <?php echo (strpos($current_path, '/finance/') !== false) ? 'bg-red-600 text-white shadow-md' : 'hover:bg-gray-800 hover:text-white'; ?>">
            <span class="material-symbols-outlined">account_balance_wallet</span>
            <span class="sidebar-text text-sm font-medium">ถอนเงิน</span>
        </a>

        <p class="sidebar-section-title px-3 text-xs font-bold text-gray-500 uppercase tracking-wider mb-2 pt-6">สินค้า</p>

        <a href="<?php echo ADMIN_URL; ?>/modules/products/index.php" data-tooltip="สินค้า" class="nav-item flex items-center gap-3 px-3 py-2.5 rounded-full text-white transition-colors <?php echo (strpos($current_path, '/products/') !== false) ? 'bg-red-600 text-white shadow-md' : 'hover:bg-gray-800 hover:text-white'; ?>">
            <span class="material-symbols-outlined">inventory_2</span>
            <span class="sidebar-text text-sm font-medium">สินค้า</span>
        </a>

        <a href="<?php echo ADMIN_URL; ?>/modules/warehouse/index.php" data-tooltip="คลังสินค้า" class="nav-item flex items-center gap-3 px-3 py-2.5 rounded-full text-white transition-colors <?php echo (strpos($current_path, '/warehouse/') !== false) ? 'bg-red-600 text-white shadow-md' : 'hover:bg-gray-800 hover:text-white'; ?>">
            <span class="material-symbols-outlined">warehouse</span>
            <span class="sidebar-text text-sm font-medium">คลังสินค้า</span>
        </a>

        <a href="<?php echo ADMIN_URL; ?>/modules/categories/index.php" data-tooltip="หมวดหมู่" class="nav-item flex items-center gap-3 px-3 py-2.5 rounded-full text-white transition-colors <?php echo (strpos($current_path, '/categories/') !== false) ? 'bg-red-600 text-white shadow-md' : 'hover:bg-gray-800 hover:text-white'; ?>">
            <span class="material-symbols-outlined">category</span>
            <span class="sidebar-text text-sm font-medium">หมวดหมู่</span>
        </a>

        <a href="<?php echo ADMIN_URL; ?>/modules/brands/index.php" data-tooltip="ยี่ห้อสินค้า" class="nav-item flex items-center gap-3 px-3 py-2.5 rounded-full text-white transition-colors <?php echo (strpos($current_path, '/brands/') !== false) ? 'bg-red-600 text-white shadow-md' : 'hover:bg-gray-800 hover:text-white'; ?>">
            <span class="material-symbols-outlined">verified</span>
            <span class="sidebar-text text-sm font-medium">ยี่ห้อสินค้า</span>
        </a>

        <a href="<?php echo ADMIN_URL; ?>/modules/vehicle_brands/index.php" data-tooltip="ยี่ห้อรถ" class="nav-item flex items-center gap-3 px-3 py-2.5 rounded-full text-white transition-colors <?php echo (strpos($current_path, '/vehicle_brands/') !== false) ? 'bg-red-600 text-white shadow-md' : 'hover:bg-gray-800 hover:text-white'; ?>">
            <span class="material-symbols-outlined text-[20px]">directions_bike</span>
            <span class="sidebar-text font-bold text-sm">ยี่ห้อรถ</span>
        </a>
        <a href="<?php echo ADMIN_URL; ?>/modules/vehicle_models/index.php" data-tooltip="รุ่นรถ" class="nav-item flex items-center gap-3 px-3 py-2.5 rounded-full text-white transition-colors <?php echo (strpos($current_path, '/vehicle_models/') !== false) ? 'bg-red-600 text-white shadow-md' : 'hover:bg-gray-800 hover:text-white'; ?>">
            <span class="material-symbols-outlined text-[20px]">two_wheeler</span>
            <span class="sidebar-text font-bold text-sm">รุ่นรถ</span>
        </a>

        <p class="sidebar-section-title px-3 text-xs font-bold text-gray-500 uppercase tracking-wider mb-2 pt-6">ช่วยเหลือ</p>

        <a href="<?php echo ADMIN_URL; ?>/modules/chats/index.php" data-tooltip="แชทสินค้า" class="nav-item flex items-center gap-3 px-3 py-2.5 rounded-full text-white transition-colors <?php echo (strpos($current_path, '/chats/') !== false) ? 'bg-red-600 text-white shadow-md' : 'hover:bg-gray-800 hover:text-white'; ?>">
            <span class="material-symbols-outlined">chat_bubble</span>
            <span class="sidebar-text text-sm font-medium">แชทสินค้า</span>
        </a>

        <a href="<?php echo ADMIN_URL; ?>/modules/support/index.php" data-tooltip="Support Tickets" class="nav-item flex items-center gap-3 px-3 py-2.5 rounded-full text-white transition-colors <?php echo (strpos($current_path, '/support/') !== false) ? 'bg-red-600 text-white shadow-md' : 'hover:bg-gray-800 hover:text-white'; ?>">
            <span class="material-symbols-outlined">support_agent</span>
            <span class="sidebar-text text-sm font-medium">Support Tickets</span>
        </a>

        <p class="sidebar-section-title px-3 text-xs font-bold text-gray-500 uppercase tracking-wider mb-2 pt-6">ผู้ใช้งาน</p>

        <a href="<?php echo ADMIN_URL; ?>/modules/users/index.php" data-tooltip="สมาชิก/ร้านค้า" class="nav-item flex items-center gap-3 px-3 py-2.5 rounded-full text-white transition-colors <?php echo (strpos($current_path, '/users/') !== false) ? 'bg-red-600 text-white shadow-md' : 'hover:bg-gray-800 hover:text-white'; ?>">
            <span class="material-symbols-outlined">group</span>
            <span class="sidebar-text text-sm font-medium">สมาชิก/ร้านค้า</span>
        </a>

        <p class="sidebar-section-title px-3 text-xs font-bold text-gray-500 uppercase tracking-wider mb-2 pt-6">เนื้อหา</p>

        <a href="<?php echo ADMIN_URL; ?>/modules/banners/index.php" data-tooltip="แบนเนอร์" class="nav-item flex items-center gap-3 px-3 py-2.5 rounded-full text-white transition-colors <?php echo (strpos($current_path, '/banners/') !== false) ? 'bg-red-600 text-white shadow-md' : 'hover:bg-gray-800 hover:text-white'; ?>">
            <span class="material-symbols-outlined">image</span>
            <span class="sidebar-text text-sm font-medium">แบนเนอร์</span>
        </a>

        <a href="<?php echo ADMIN_URL; ?>/modules/promotions/index.php" data-tooltip="โปรโมชั่น" class="nav-item flex items-center gap-3 px-3 py-2.5 rounded-full text-white transition-colors <?php echo (strpos($current_path, '/promotions/') !== false) ? 'bg-red-600 text-white shadow-md' : 'hover:bg-gray-800 hover:text-white'; ?>">
            <span class="material-symbols-outlined">local_offer</span>
            <span class="sidebar-text text-sm font-medium">โปรโมชั่น</span>
        </a>

        <a href="<?php echo ADMIN_URL; ?>/modules/articles/index.php" data-tooltip="บทความ" class="nav-item flex items-center gap-3 px-3 py-2.5 rounded-full text-white transition-colors <?php echo (strpos($current_path, '/articles/') !== false) ? 'bg-red-600 text-white shadow-md' : 'hover:bg-gray-800 hover:text-white'; ?>">
            <span class="material-symbols-outlined">article</span>
            <span class="sidebar-text text-sm font-medium">บทความ</span>
        </a>

        <p class="sidebar-section-title px-3 text-xs font-bold text-gray-500 uppercase tracking-wider mb-2 pt-6">ระบบ</p>

        <a href="<?php echo ADMIN_URL; ?>/modules/reports/index.php" data-tooltip="รายงาน" class="nav-item flex items-center gap-3 px-3 py-2.5 rounded-full text-white transition-colors <?php echo (strpos($current_path, '/reports/') !== false) ? 'bg-red-600 text-white shadow-md' : 'hover:bg-gray-800 hover:text-white'; ?>">
            <span class="material-symbols-outlined">bar_chart</span>
            <span class="sidebar-text text-sm font-medium">รายงาน</span>
        </a>

        <a href="<?php echo ADMIN_URL; ?>/modules/bank/index.php" data-tooltip="ธนาคาร" class="nav-item flex items-center gap-3 px-3 py-2.5 rounded-full text-white transition-colors <?php echo (strpos($current_path, '/bank/') !== false) ? 'bg-red-600 text-white shadow-md' : 'hover:bg-gray-800 hover:text-white'; ?>">
            <span class="material-symbols-outlined">account_balance</span>
            <span class="sidebar-text text-sm font-medium">ธนาคาร</span>
        </a>

        <a href="<?php echo ADMIN_URL; ?>/modules/settings/index.php" data-tooltip="ตั้งค่าระบบ" class="nav-item flex items-center gap-3 px-3 py-2.5 rounded-full text-white transition-colors <?php echo (strpos($current_path, '/settings/') !== false) ? 'bg-red-600 text-white shadow-md' : 'hover:bg-gray-800 hover:text-white'; ?>">
            <span class="material-symbols-outlined">settings</span>
            <span class="sidebar-text text-sm font-medium">ตั้งค่าระบบ</span>
        </a>

        <a href="<?php echo ADMIN_URL; ?>/modules/login_logs/index.php" data-tooltip="Login Logs" class="nav-item flex items-center gap-3 px-3 py-2.5 rounded-full text-white transition-colors <?php echo (strpos($current_path, '/login_logs/') !== false) ? 'bg-red-600 text-white shadow-md' : 'hover:bg-gray-800 hover:text-white'; ?>">
            <span class="material-symbols-outlined">history</span>
            <span class="sidebar-text text-sm font-medium">Login Logs</span>
        </a>

        <a href="<?php echo ADMIN_URL; ?>/logout.php" data-tooltip="Logout" class="nav-item flex items-center gap-3 px-3 py-2.5 rounded-full transition-colors text-red-400 hover:bg-red-900/20 hover:text-red-300 mt-10 mb-4">
            <span class="material-symbols-outlined">logout</span>
            <span class="sidebar-text text-sm font-medium">Logout</span>
        </a>
    </nav>
</aside>

<script>
function toggleSidebar() {
    const sidebar = document.getElementById('admin-sidebar');
    const mainContent = document.getElementById('main-content');
    const isCollapsed = sidebar.classList.toggle('collapsed');
    
    if (mainContent) {
        mainContent.classList.toggle('sidebar-collapsed', isCollapsed);
    }
    
    // Save state to localStorage
    localStorage.setItem('sidebarCollapsed', isCollapsed ? '1' : '0');
}

// Restore sidebar state on page load
document.addEventListener('DOMContentLoaded', function() {
    const sidebar = document.getElementById('admin-sidebar');
    const mainContent = document.getElementById('main-content');
    const isCollapsed = localStorage.getItem('sidebarCollapsed') === '1';
    
    if (isCollapsed) {
        sidebar.classList.add('collapsed');
        if (mainContent) {
            mainContent.classList.add('sidebar-collapsed');
        }
    }
});
</script>