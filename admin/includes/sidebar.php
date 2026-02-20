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
		.material-symbols-outlined {
			font-size: 19px;
		}
</style>
<aside class="w-64 bg-[#1a1a1a] text-gray-400 flex flex-col h-screen fixed left-0 top-0 z-50 transition-all duration-300">
    <div class="p-4 flex items-center px-6 border-b border-gray-800 bg-[#111]">
		<a href="<?php echo ADMIN_URL; ?>/index.php">
		<img 
                    src="<?php echo $settings_upload_path . htmlspecialchars($site_logo); ?>" 
                    alt="<?php echo htmlspecialchars($site_name); ?>" 
                    class="h-10 w-auto object-contain transition-transform duration-300 group-hover:scale-105" style="height: 58px;"
                    onerror="this.style.display='none'; this.nextElementSibling.style.display='flex';"
                >
		</a>
    </div>

    <nav class="flex-1 overflow-y-auto py-4 px-3 space-y-1">
        
        <p class="px-3 text-xs font-bold text-gray-500 uppercase tracking-wider mb-2 mt-2">Overview</p>
        
        <a href="<?php echo ADMIN_URL; ?>/index.php" class="flex items-center gap-3 px-3 py-2.5 rounded-full text-white transition-colors <?php echo $current_page == 'index.php' && strpos($current_path, '/modules/') === false ? 'text-red-600' : 'hover:bg-gray-800 hover:text-white'; ?>">
            <span class="material-symbols-outlined">dashboard</span>
            <span class="text-sm font-medium">Dashboard</span>
        </a>

        <a href="<?php echo ADMIN_URL; ?>/modules/ai/index.php" class="flex items-center gap-3 px-3 py-2.5 rounded-full text-white transition-colors <?php echo (strpos($current_path, '/ai/') !== false) ? 'bg-red-600 text-white shadow-md' : 'hover:bg-gray-800 hover:text-white'; ?>">
            <span class="material-symbols-outlined">smart_toy</span>
            <span class="text-sm font-medium">AI Assistant</span>
        </a>

        <p class="px-3 text-xs font-bold text-gray-500 uppercase tracking-wider mb-2 pt-6">Sales</p>

        <a href="<?php echo ADMIN_URL; ?>/modules/orders/index.php" class="flex items-center gap-3 px-3 py-2.5 rounded-full text-white transition-colors <?php echo (strpos($current_path, '/orders/') !== false) ? 'bg-red-600 text-white shadow-md' : 'hover:bg-gray-800 hover:text-white'; ?>">
            <span class="material-symbols-outlined">shopping_cart</span>
            <span class="text-sm font-medium">คำสั่งซื้อ</span>
        </a>

        <a href="<?php echo ADMIN_URL; ?>/modules/qc_inspection/index.php" class="flex items-center gap-3 px-3 py-2.5 rounded-full text-white transition-colors <?php echo (strpos($current_path, '/qc_inspection/') !== false) ? 'bg-red-600 text-white shadow-md' : 'hover:bg-gray-800 hover:text-white'; ?>">
            <span class="material-symbols-outlined">biotech</span>
            <span class="text-sm font-medium">ตรวจสภาพ</span>
        </a>

        <a href="<?php echo ADMIN_URL; ?>/modules/finance/index.php" class="flex items-center gap-3 px-3 py-2.5 rounded-full text-white transition-colors <?php echo (strpos($current_path, '/finance/') !== false) ? 'bg-red-600 text-white shadow-md' : 'hover:bg-gray-800 hover:text-white'; ?>">
            <span class="material-symbols-outlined">account_balance_wallet</span>
            <span class="text-sm font-medium">ถอนเงิน</span>
        </a>

        <p class="px-3 text-xs font-bold text-gray-500 uppercase tracking-wider mb-2 pt-6">Products</p>

        <a href="<?php echo ADMIN_URL; ?>/modules/products/index.php" class="flex items-center gap-3 px-3 py-2.5 rounded-full text-white transition-colors <?php echo (strpos($current_path, '/products/') !== false) ? 'bg-red-600 text-white shadow-md' : 'hover:bg-gray-800 hover:text-white'; ?>">
            <span class="material-symbols-outlined">inventory_2</span>
            <span class="text-sm font-medium">สินค้า</span>
        </a>

        <a href="<?php echo ADMIN_URL; ?>/modules/warehouse/index.php" class="flex items-center gap-3 px-3 py-2.5 rounded-full text-white transition-colors <?php echo (strpos($current_path, '/warehouse/') !== false) ? 'bg-red-600 text-white shadow-md' : 'hover:bg-gray-800 hover:text-white'; ?>">
            <span class="material-symbols-outlined">warehouse</span>
            <span class="text-sm font-medium">คลังสินค้า (WMS)</span>
        </a>

        <a href="<?php echo ADMIN_URL; ?>/modules/categories/index.php" class="flex items-center gap-3 px-3 py-2.5 rounded-full text-white transition-colors <?php echo (strpos($current_path, '/categories/') !== false) ? 'bg-red-600 text-white shadow-md' : 'hover:bg-gray-800 hover:text-white'; ?>">
            <span class="material-symbols-outlined">category</span>
            <span class="text-sm font-medium">หมวดหมู่</span>
        </a>

        <a href="<?php echo ADMIN_URL; ?>/modules/brands/index.php" class="flex items-center gap-3 px-3 py-2.5 rounded-full text-white transition-colors <?php echo (strpos($current_path, '/brands/') !== false) ? 'bg-red-600 text-white shadow-md' : 'hover:bg-gray-800 hover:text-white'; ?>">
            <span class="material-symbols-outlined">verified</span>
            <span class="text-sm font-medium">ยี่ห้อสินค้า</span>
        </a>

        <a href="<?php echo ADMIN_URL; ?>/modules/vehicle_brands/index.php" class="flex items-center gap-3 px-3 py-2.5 rounded-full text-white transition-colors <?php echo (strpos($current_path, '/vehicle_brands/') !== false) ? 'bg-red-600 text-white shadow-md' : 'hover:bg-gray-800 hover:text-white'; ?>">
			<span class="material-symbols-outlined text-[20px]">directions_bike</span>
			<span class="font-bold text-sm">ยี่ห้อรถ</span>
		</a>
        <a href="<?php echo ADMIN_URL; ?>/modules/vehicle_models/index.php" class="flex items-center gap-3 px-3 py-2.5 rounded-full text-white transition-colors <?php echo (strpos($current_path, '/vehicle_models/') !== false) ? 'bg-red-600 text-white shadow-md' : 'hover:bg-gray-800 hover:text-white'; ?>">
			<span class="material-symbols-outlined text-[20px]">two_wheeler</span>
			<span class="font-bold text-sm">รุ่นรถ</span>
		</a>

        <p class="px-3 text-xs font-bold text-gray-500 uppercase tracking-wider mb-2 pt-6">Support</p>

        <a href="<?php echo ADMIN_URL; ?>/modules/chats/index.php" class="flex items-center gap-3 px-3 py-2.5 rounded-full text-white transition-colors <?php echo (strpos($current_path, '/chats/') !== false) ? 'bg-red-600 text-white shadow-md' : 'hover:bg-gray-800 hover:text-white'; ?>">
            <span class="material-symbols-outlined">chat_bubble</span>
            <span class="text-sm font-medium">แชทสินค้า</span>
        </a>

        <a href="<?php echo ADMIN_URL; ?>/modules/support/index.php" class="flex items-center gap-3 px-3 py-2.5 rounded-full text-white transition-colors <?php echo (strpos($current_path, '/support/') !== false) ? 'bg-red-600 text-white shadow-md' : 'hover:bg-gray-800 hover:text-white'; ?>">
            <span class="material-symbols-outlined">support_agent</span>
            <span class="text-sm font-medium">Support Tickets</span>
        </a>

        <p class="px-3 text-xs font-bold text-gray-500 uppercase tracking-wider mb-2 pt-6">Users</p>

        <a href="<?php echo ADMIN_URL; ?>/modules/users/index.php" class="flex items-center gap-3 px-3 py-2.5 rounded-full text-white transition-colors <?php echo (strpos($current_path, '/users/') !== false) ? 'bg-red-600 text-white shadow-md' : 'hover:bg-gray-800 hover:text-white'; ?>">
            <span class="material-symbols-outlined">group</span>
            <span class="text-sm font-medium">สมาชิก/ร้านค้า</span>
        </a>

        <p class="px-3 text-xs font-bold text-gray-500 uppercase tracking-wider mb-2 pt-6">Content</p>

        <a href="<?php echo ADMIN_URL; ?>/modules/banners/index.php" class="flex items-center gap-3 px-3 py-2.5 rounded-full text-white transition-colors <?php echo (strpos($current_path, '/banners/') !== false) ? 'bg-red-600 text-white shadow-md' : 'hover:bg-gray-800 hover:text-white'; ?>">
            <span class="material-symbols-outlined">image</span>
            <span class="text-sm font-medium">แบนเนอร์</span>
        </a>

        <a href="<?php echo ADMIN_URL; ?>/modules/promotions/index.php" class="flex items-center gap-3 px-3 py-2.5 rounded-full text-white transition-colors <?php echo (strpos($current_path, '/promotions/') !== false) ? 'bg-red-600 text-white shadow-md' : 'hover:bg-gray-800 hover:text-white'; ?>">
            <span class="material-symbols-outlined">local_offer</span>
            <span class="text-sm font-medium">โปรโมชั่น</span>
        </a>

        <a href="<?php echo ADMIN_URL; ?>/modules/articles/index.php" class="flex items-center gap-3 px-3 py-2.5 rounded-full text-white transition-colors <?php echo (strpos($current_path, '/articles/') !== false) ? 'bg-red-600 text-white shadow-md' : 'hover:bg-gray-800 hover:text-white'; ?>">
            <span class="material-symbols-outlined">article</span>
            <span class="text-sm font-medium">บทความ</span>
        </a>

        <p class="px-3 text-xs font-bold text-gray-500 uppercase tracking-wider mb-2 pt-6">System</p>

        <a href="<?php echo ADMIN_URL; ?>/modules/reports/index.php" class="flex items-center gap-3 px-3 py-2.5 rounded-full text-white transition-colors <?php echo (strpos($current_path, '/reports/') !== false) ? 'bg-red-600 text-white shadow-md' : 'hover:bg-gray-800 hover:text-white'; ?>">
            <span class="material-symbols-outlined">bar_chart</span>
            <span class="text-sm font-medium">รายงาน</span>
        </a>


        <a href="<?php echo ADMIN_URL; ?>/modules/analytics-pro/index.php" class="flex items-center gap-3 px-3 py-2.5 rounded-full text-white transition-colors <?php echo (strpos($current_path, '/analytics-pro/') !== false) ? 'bg-red-600 text-white shadow-md' : 'hover:bg-gray-800 hover:text-white'; ?>">
            <span class="material-symbols-outlined">smart_toy</span>
            <span class="text-sm font-medium">AI Analytics</span>
        </a>



        <a href="<?php echo ADMIN_URL; ?>/modules/bank/index.php" class="flex items-center gap-3 px-3 py-2.5 rounded-full text-white transition-colors <?php echo (strpos($current_path, '/bank/') !== false) ? 'bg-red-600 text-white shadow-md' : 'hover:bg-gray-800 hover:text-white'; ?>">
            <span class="material-symbols-outlined">account_balance</span>
            <span class="text-sm font-medium">ธนาคาร</span>
        </a>

        <a href="<?php echo ADMIN_URL; ?>/modules/settings/index.php" class="flex items-center gap-3 px-3 py-2.5 rounded-full text-white transition-colors <?php echo (strpos($current_path, '/settings/') !== false) ? 'bg-red-600 text-white shadow-md' : 'hover:bg-gray-800 hover:text-white'; ?>">
            <span class="material-symbols-outlined">settings</span>
            <span class="text-sm font-medium">ตั้งค่าระบบ</span>
        </a>

        <a href="<?php echo ADMIN_URL; ?>/logout.php" class="flex items-center gap-3 px-3 py-2.5 rounded-full transition-colors text-red-400 hover:bg-red-900/20 hover:text-red-300 mt-10 mb-4">
            <span class="material-symbols-outlined">logout</span>
            <span class="text-sm font-medium">Logout</span>
        </a>
    </nav>
</aside>