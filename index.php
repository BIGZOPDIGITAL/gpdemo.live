<?php
/**
 * GP.Parts - Homepage v3
 * Features: Product Click Analytics, Clickable Images, No Focus Ring
 */

session_start();
require_once 'config/config.php';
require_once 'config/database.php';
require_once 'includes/functions.php';

$page_title = "GP.Parts | ตลาดซื้อขายอะไหล่มอเตอร์ไซค์มือสอง คัดเกรด พรีเมียม";

try {
    $banners = $pdo->query("SELECT * FROM banners WHERE status = 'active' ORDER BY sort_order ASC")->fetchAll();
    $categories = $pdo->query("SELECT * FROM categories ORDER BY id ASC")->fetchAll();
    $brands = $pdo->query("SELECT * FROM brands ORDER BY name ASC")->fetchAll();
    
    $sql_promo = "SELECT * FROM promotions WHERE status = 'active' ORDER BY id DESC LIMIT 10";
    $promotions = $pdo->query($sql_promo)->fetchAll();

    // แก้ ORDER BY RAND() ให้เร็วขึ้น - ใช้ view_count + id แทน
    $sql_rec = "SELECT p.*, b.name as brand_name 
                FROM products p 
                LEFT JOIN brands b ON p.brand_id = b.id 
                WHERE p.status = 'active' AND p.is_recommended = 1 
                ORDER BY p.view_count DESC, p.id DESC LIMIT 10";
    $recommended = $pdo->query($sql_rec)->fetchAll();

    $sql_new = "SELECT p.*, b.name as brand_name 
                FROM products p 
                LEFT JOIN brands b ON p.brand_id = b.id 
                WHERE p.status = 'active' 
                ORDER BY p.created_at DESC LIMIT 10";
    $new_arrivals = $pdo->query($sql_new)->fetchAll();

    $articles = $pdo->query("SELECT id, title, category, cover_image, excerpt FROM articles WHERE status = 'active' ORDER BY published_at DESC LIMIT 10")->fetchAll();

    // === SOCIAL PROOF: ดึงข้อมูลยอดขายของแต่ละสินค้า ===
    $product_sales = [];
    try {
        $sql_sales = "SELECT oi.product_id, SUM(oi.quantity) as sold_count 
                      FROM order_items oi 
                      INNER JOIN orders o ON oi.order_id = o.id 
                      WHERE o.status IN ('completed', 'shipping', 'paid')
                      GROUP BY oi.product_id";
        $stmt_sales = $pdo->query($sql_sales);
        while ($row = $stmt_sales->fetch()) {
            $product_sales[$row['product_id']] = (int)$row['sold_count'];
        }
    } catch (PDOException $e) {
        $product_sales = [];
    }
    
    // === WISHLIST: ดึงรายการที่ User บันทึกไว้ ===
    $user_favorites = [];
    if (isset($_SESSION['user_id'])) {
        try {
            $stmt_fav = $pdo->prepare("SELECT product_id FROM favorites WHERE user_id = ?");
            $stmt_fav->execute([$_SESSION['user_id']]);
            $user_favorites = $stmt_fav->fetchAll(PDO::FETCH_COLUMN);
        } catch (PDOException $e) {
            $user_favorites = [];
        }
    }
    
    // === AI RECOMMENDATION: แนะนำสินค้าตามรถของ User (เฉพาะคนที่มี Garage) ===
    $ai_products = [];
    $user_has_garage = false;
    try {
        if (isset($_SESSION['user_id'])) {
            // เช็คว่า user มีรายการรถในโรงรถหรือไม่
            $stmt_garage = $pdo->prepare("SELECT vehicle_model_id, model_name FROM user_garage WHERE user_id = ? ORDER BY is_primary DESC LIMIT 1");
            $stmt_garage->execute([$_SESSION['user_id']]);
            $user_vehicle = $stmt_garage->fetch();
            
            if ($user_vehicle) {
                $user_has_garage = true;
                
                // แนะนำสินค้าที่เข้ากับรถของ user (จาก compatible_models)
                $vehicle_model = $user_vehicle['model_name'];
                $sql_ai = "SELECT DISTINCT p.*, b.name as brand_name,
                           (p.view_count * 0.3 + COALESCE(sales.sold, 0) * 0.7) as ai_score
                           FROM products p
                           LEFT JOIN brands b ON p.brand_id = b.id
                           LEFT JOIN (
                               SELECT oi.product_id, SUM(oi.quantity) as sold
                               FROM order_items oi
                               INNER JOIN orders o ON oi.order_id = o.id
                               WHERE o.status IN ('completed', 'shipping', 'paid')
                               GROUP BY oi.product_id
                           ) sales ON p.id = sales.product_id
                           WHERE p.status = 'active'
                           AND (p.compatible_models LIKE ? OR p.compatible_models LIKE '%Universal%')
                           ORDER BY ai_score DESC
                           LIMIT 8";
                $stmt_ai = $pdo->prepare($sql_ai);
                $stmt_ai->execute(['%' . $vehicle_model . '%']);
                $ai_products = $stmt_ai->fetchAll();
            }
        }
    } catch (PDOException $e) {
        $ai_products = [];
    }

} catch (PDOException $e) {
    $banners = []; $categories = []; $brands = []; $promotions = []; 
    $recommended = []; $new_arrivals = []; $articles = [];
    $product_sales = [];
}

require_once 'includes/header.php';
?>

<link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/swiper@11/swiper-bundle.min.css" />

<style>
    /* Mobile Responsive Base */
    * { box-sizing: border-box; }
    body { overflow-x: hidden; max-width: 100vw; }
    img { max-width: 100%; height: auto; }
    
    /* Swiper: หมวดหมู่ โปรโมชั่น สาระน่ารู้ สินค้าแนะนำ แนะนำรถ - ซ่อน slide ถัดไปไม่ให้โผล่ */
    .category-slider, .promo-slider, .articles-slider, .recommended-slider, .ai-slider { overflow: hidden; }
    /* สาระน่ารู้: ป้องกัน content โดนกินขอบ + padding สวย */
    .articles-slider { width: 100%; max-width: 100%; }
    .articles-slider .swiper-slide { min-width: 0; height: auto; box-sizing: border-box; }
    .articles-slider .swiper-wrapper { align-items: stretch; }
    
    /* Hero Banner: ซ่อน slide ถัดไป ไม่ให้เห็นกรอบ/ขอบ */
    #hero-slider .banner-slide {
        will-change: opacity;
    }
    #hero-slider .banner-slide.opacity-0 {
        visibility: hidden;
        pointer-events: none;
    }
    #hero-slider .banner-slide.opacity-100 {
        visibility: visible;
    }

    /* Hero Banner Navigation Arrows */
    .hero-nav-btn {
        position: absolute;
        top: 50%;
        transform: translateY(-50%);
        width: 48px;
        height: 48px;
        background: rgba(255, 255, 255, 0.9);
        border-radius: 50%;
        display: flex;
        align-items: center;
        justify-content: center;
        cursor: pointer;
        transition: all 0.3s ease;
        z-index: 20;
        opacity: 0;
        pointer-events: none;
        box-shadow: 0 4px 12px rgba(0, 0, 0, 0.15);
    }
    .hero-nav-btn:hover {
        background: #e60000;
        color: white;
        transform: translateY(-50%) scale(1.1);
    }
    .hero-nav-btn.prev { left: 16px; }
    .hero-nav-btn.next { right: 16px; }
    
    /* Show arrows on hover */
    .group:hover .hero-nav-btn {
        opacity: 1;
        pointer-events: auto;
    }
    
    /* Mobile adjustments */
    @media (max-width: 768px) {
        .hero-nav-btn {
            width: 36px;
            height: 36px;
        }
        .hero-nav-btn.prev { left: 8px; }
        .hero-nav-btn.next { right: 8px; }
    }
    
    /* Main Search - No Focus Ring */
    .main-search-dropdown {
        opacity: 0;
        visibility: hidden;
        transform: translateY(8px);
        transition: all 0.25s cubic-bezier(0.4, 0, 0.2, 1);
    }
    .main-search-dropdown.active {
        opacity: 1;
        visibility: visible;
        transform: translateY(0);
    }
    
    /* Product Card Animations */
    .product-card {
        animation: fadeInUp 0.4s ease forwards;
        opacity: 0;
    }
    @keyframes fadeInUp {
        from { opacity: 0; transform: translateY(20px); }
        to { opacity: 1; transform: translateY(0); }
    }
    .product-card:nth-child(1) { animation-delay: 0.05s; }
    .product-card:nth-child(2) { animation-delay: 0.1s; }
    .product-card:nth-child(3) { animation-delay: 0.15s; }
    .product-card:nth-child(4) { animation-delay: 0.2s; }
    .product-card:nth-child(5) { animation-delay: 0.25s; }
    
    /* === SOCIAL PROOF STYLES === */
    .sold-badge {
        background: linear-gradient(135deg, #f97316 0%, #ea580c 100%);
    }
    
    
    /* === WISHLIST BUTTON === */
    .wishlist-btn {
        position: absolute;
        top: 8px;
        right: 8px;
        width: 32px;
        height: 32px;
        border-radius: 50%;
        background: white;
        border: none;
        cursor: pointer;
        display: flex;
        align-items: center;
        justify-content: center;
        box-shadow: 0 2px 8px rgba(0,0,0,0.15);
        transition: all 0.2s ease;
        z-index: 10;
        opacity: 0;
    }
    .product-card:hover .wishlist-btn,
    .wishlist-btn.active {
        opacity: 1;
    }
    .wishlist-btn:hover {
        transform: scale(1.1);
    }
    .wishlist-btn .heart-icon {
        font-size: 18px;
        color: #d1d5db;
        transition: all 0.2s ease;
    }
    .wishlist-btn:hover .heart-icon {
        color: #e60000;
    }
    .wishlist-btn.active .heart-icon {
        color: #e60000;
        font-variation-settings: 'FILL' 1;
    }
    .wishlist-btn.animate {
        animation: wishlist-pop 0.4s ease;
    }
    @keyframes wishlist-pop {
        0% { transform: scale(1); }
        50% { transform: scale(1.3); }
        100% { transform: scale(1); }
    }
    @media (max-width: 768px) {
        .wishlist-btn { 
            opacity: 1; 
            width: 28px; 
            height: 28px; 
        }
        .wishlist-btn .heart-icon { font-size: 16px; }
    }
    
    /* === TOAST NOTIFICATION === */
    .toast-container {
        position: fixed;
        top: 80px;
        right: 20px;
        z-index: 9999;
        display: flex;
        flex-direction: column;
        gap: 10px;
        pointer-events: none;
    }
    .toast {
        background: white;
        border-radius: 16px;
        box-shadow: 0 10px 40px rgba(0,0,0,0.15), 0 0 0 1px rgba(0,0,0,0.05);
        padding: 16px 20px;
        display: flex;
        align-items: center;
        gap: 12px;
        min-width: 320px;
        max-width: 400px;
        transform: translateX(120%);
        opacity: 0;
        transition: all 0.4s cubic-bezier(0.68, -0.55, 0.265, 1.55);
        pointer-events: auto;
    }
    .toast.show {
        transform: translateX(0);
        opacity: 1;
    }
    .toast.hide {
        transform: translateX(120%);
        opacity: 0;
    }
    .toast-icon {
        width: 44px;
        height: 44px;
        border-radius: 12px;
        display: flex;
        align-items: center;
        justify-content: center;
        flex-shrink: 0;
    }
    .toast-icon.success {
        background: linear-gradient(135deg, #22c55e 0%, #16a34a 100%);
        color: white;
    }
    .toast-icon.error {
        background: linear-gradient(135deg, #ef4444 0%, #dc2626 100%);
        color: white;
    }
    .toast-icon img {
        width: 44px;
        height: 44px;
        border-radius: 10px;
        object-fit: cover;
    }
    .toast-content {
        flex: 1;
        min-width: 0;
    }
    .toast-title {
        font-weight: 700;
        font-size: 14px;
        color: #1f2937;
        margin-bottom: 2px;
    }
    .toast-message {
        font-size: 12px;
        color: #6b7280;
        white-space: nowrap;
        overflow: hidden;
        text-overflow: ellipsis;
    }
    .toast-close {
        width: 28px;
        height: 28px;
        border-radius: 50%;
        background: #f3f4f6;
        border: none;
        cursor: pointer;
        display: flex;
        align-items: center;
        justify-content: center;
        color: #9ca3af;
        transition: all 0.2s;
        flex-shrink: 0;
    }
    .toast-close:hover {
        background: #e5e7eb;
        color: #374151;
    }
    .toast-progress {
        position: absolute;
        bottom: 0;
        left: 0;
        height: 3px;
        background: linear-gradient(90deg, #e60000, #ff4444);
        border-radius: 0 0 16px 16px;
        animation: toast-progress 3s linear forwards;
    }
    @keyframes toast-progress {
        from { width: 100%; }
        to { width: 0%; }
    }
    
    /* Toast Mobile */
    @media (max-width: 640px) {
        .toast-container {
            top: auto;
            bottom: 20px;
            right: 10px;
            left: 10px;
        }
        .toast {
            min-width: auto;
            max-width: none;
            transform: translateY(120%);
        }
        .toast.show {
            transform: translateY(0);
        }
        .toast.hide {
            transform: translateY(120%);
        }
    }
</style>

<main class="w-full max-w-[1440px] mx-auto px-3 sm:px-4 md:px-8 pb-12 md:pb-20 font-sans overflow-x-hidden">
    
    <!-- Hero Banner (มือถือ: pad ซ้ายขวาเท่ากับ search ใช้ค่าเดียวกัน) -->
    <div class="px-2 md:px-0">
    <section class="mt-4 md:mt-6 relative h-[280px] sm:h-[350px] md:h-[500px] w-full max-w-full rounded-2xl md:rounded-[32px] overflow-hidden shadow-2xl bg-gray-900 group">
        <?php if (!empty($banners)): ?>
            <div id="hero-slider" class="relative w-full h-full overflow-hidden">
                <?php foreach($banners as $index => $ban): 
                    $imgUrl = $ban['image_path'];
                    $isActive = ($index === 0) ? 'opacity-100 z-10' : 'opacity-0 z-0';

                    // Parse styles JSON
                    $bStyles = $ban['styles'] ? json_decode($ban['styles'], true) : null;
                    $titleStyle = '';
                    $subtitleStyle = '';

                    if ($bStyles) {
                        // Title inline style
                        $ts = $bStyles['title'] ?? [];
                        $titleParts = [];
                        if (!empty($ts['fontSize']))   $titleParts[] = 'font-size:' . (int)$ts['fontSize'] . 'px';
                        if (!empty($ts['fontWeight']))  $titleParts[] = 'font-weight:' . (int)$ts['fontWeight'];
                        if (!empty($ts['italic']))      $titleParts[] = 'font-style:italic';
                        if (!empty($ts['underline']))   $titleParts[] = 'text-decoration:underline';
                        if (!empty($ts['color']))       $titleParts[] = 'color:' . htmlspecialchars($ts['color']);
                        if (!empty($ts['shadowEnabled']) && !empty($ts['shadowColor'])) {
                            $titleParts[] = 'text-shadow:' . (int)($ts['shadowX']??2) . 'px ' . (int)($ts['shadowY']??2) . 'px ' . (int)($ts['shadowBlur']??4) . 'px ' . htmlspecialchars($ts['shadowColor']);
                        }
                        $titleStyle = implode(';', $titleParts);

                        // Subtitle inline style
                        $ss = $bStyles['subtitle'] ?? [];
                        $subParts = [];
                        if (!empty($ss['fontSize']))   $subParts[] = 'font-size:' . (int)$ss['fontSize'] . 'px';
                        if (!empty($ss['fontWeight']))  $subParts[] = 'font-weight:' . (int)$ss['fontWeight'];
                        if (!empty($ss['italic']))      $subParts[] = 'font-style:italic';
                        if (!empty($ss['underline']))   $subParts[] = 'text-decoration:underline';
                        if (!empty($ss['color']))       $subParts[] = 'color:' . htmlspecialchars($ss['color']);
                        if (!empty($ss['shadowEnabled']) && !empty($ss['shadowColor'])) {
                            $subParts[] = 'text-shadow:' . (int)($ss['shadowX']??1) . 'px ' . (int)($ss['shadowY']??1) . 'px ' . (int)($ss['shadowBlur']??2) . 'px ' . htmlspecialchars($ss['shadowColor']);
                        }
                        $subtitleStyle = implode(';', $subParts);
                    }
                ?>
                <div class="banner-slide absolute inset-0 transition-opacity duration-1000 ease-in-out <?php echo $isActive; ?>" data-index="<?php echo $index; ?>">
                    <div class="absolute inset-0 bg-cover bg-center transition-transform duration-[5000ms] ease-out scale-100 group-hover:scale-105" 
                         style="background-image: url('<?php echo $imgUrl; ?>');">
                    </div>
                    <div class="absolute inset-0 bg-gradient-to-r from-black/80 via-black/40 to-transparent"></div>
                    <div class="relative h-full flex flex-col justify-center px-5 sm:px-8 md:px-20 max-w-3xl md:max-w-4xl text-white">
                        <div class="animate-fade-in-up">
                            <span class="bg-[#e60000] text-white text-[9px] md:text-[10px] font-bold uppercase px-2 md:px-3 py-0.5 md:py-1 rounded-full tracking-wider shadow-lg shadow-red-600/40 mb-2 md:mb-4 inline-block">Highlight</span>
                            
                            <?php if ($titleStyle): ?>
                                <h2 class="mb-4 leading-tight" style="<?php echo $titleStyle; ?>">
                                    <?php echo htmlspecialchars($ban['title']); ?>
                                </h2>
                            <?php else: ?>
                                <h2 class="text-xl sm:text-2xl md:text-5xl lg:text-6xl font-black italic tracking-tighter mb-3 md:mb-4 leading-tight drop-shadow-lg">
                                    <?php echo htmlspecialchars($ban['title']); ?>
                                </h2>
                            <?php endif; ?>

                            <?php if (!empty($ban['subtitle'])): ?>
                                <?php if ($subtitleStyle): ?>
                                    <p class="mb-4 leading-snug" style="<?php echo $subtitleStyle; ?>">
                                        <?php echo htmlspecialchars($ban['subtitle']); ?>
                                    </p>
                                <?php else: ?>
                                    <p class="text-sm sm:text-base md:text-xl font-normal text-white/80 mb-3 md:mb-4 leading-snug">
                                        <?php echo htmlspecialchars($ban['subtitle']); ?>
                                    </p>
                                <?php endif; ?>
                            <?php endif; ?>

                            <?php if(!empty($ban['link_url'])): ?>
                            <a href="<?php echo $ban['link_url']; ?>" class="mt-3 md:mt-4 bg-white text-gray-900 hover:bg-[#e60000] hover:text-white font-bold py-2 md:py-3 px-6 md:px-8 rounded-full text-xs md:text-sm transition-all shadow-xl inline-flex items-center gap-2 transform hover:-translate-y-1">
                                ดูรายละเอียด <span class="material-symbols-outlined text-sm">arrow_forward</span>
                            </a>
                            <?php endif; ?>
                        </div>
                    </div>
                </div>
                <?php endforeach; ?>
            </div>
            
            <!-- Navigation Arrows (Show on Hover) -->
            <?php if (count($banners) > 1): ?>
            <button class="hero-nav-btn prev" onclick="heroPrev()">
                <span class="material-symbols-outlined">chevron_left</span>
            </button>
            <button class="hero-nav-btn next" onclick="heroNext()">
                <span class="material-symbols-outlined">chevron_right</span>
            </button>
            <?php endif; ?>
        <?php else: ?>
            <div class="absolute inset-0 bg-cover bg-center" style="background-image: url('https://images.unsplash.com/photo-1580910549405-b3858042456e?auto=format&fit=crop&q=80&w=1600');"></div>
            <div class="absolute inset-0 bg-gradient-to-r from-black/90 via-black/50 to-transparent"></div>
            <div class="relative h-full flex flex-col justify-center px-5 sm:px-8 md:px-16 text-white">
                <h2 class="text-2xl sm:text-3xl md:text-5xl lg:text-7xl font-black italic tracking-tighter mb-3 md:mb-4 leading-[1.1]">ซื้อ-ขาย อะไหล่แต่ง<br><span class="text-[#e60000]">มั่นใจ</span> ด้วยคนกลาง</h2>
                <a href="#new-arrivals" class="bg-[#e60000] hover:bg-red-700 text-white font-bold py-2.5 md:py-3.5 px-6 md:px-8 rounded-full text-xs md:text-sm transition-all shadow-xl w-fit flex items-center gap-2">ช้อปเลย <span class="material-symbols-outlined text-sm">arrow_forward</span></a>
            </div>
        <?php endif; ?>
    </section>
    </div>

    <!-- Main Search Box: มือถือไม่ทับ hero, PC ทับแบบเดิม -->
    <div class="relative mt-4 md:-mt-8 z-20 max-w-6xl mx-auto px-2 md:px-4 mb-10 md:mb-16">
        <div class="bg-white rounded-2xl md:rounded-2xl md:rounded-[24px] shadow-xl p-4 md:p-6 border border-gray-100 backdrop-blur-xl bg-opacity-95">
            <h3 class="text-gray-800 font-bold mb-3 md:mb-4 flex items-center gap-2 text-base md:text-lg">
                <span class="material-symbols-outlined text-[#e60000]">search</span> ค้นหาอะไหล่ที่ใช่
            </h3>
            <form action="marketplace.php" method="GET" class="grid grid-cols-1 md:grid-cols-12 gap-2 md:gap-4" id="main-search-form">
                
                <!-- Live Search Input (No Focus Ring) -->
                <div class="md:col-span-5 relative" id="main-search-container">
                    <span class="material-symbols-outlined absolute left-4 top-1/2 -translate-y-1/2 text-gray-400 transition-colors z-10" id="main-search-icon">manage_search</span>
                    <input 
                        type="text" 
                        name="q" 
                        id="main-search-input"
                        placeholder="พิมพ์ชื่อสินค้า, รุ่นรถ (เช่น XMAX, โช้ค Ohlins)" 
                        class="w-full h-[48px] md:h-[48px] md:h-[52px] bg-gray-50 border border-transparent focus:bg-white focus:border-gray-200 rounded-full pl-12 pr-10 text-sm transition-all"
                        autocomplete="off"
                    >
                    <button 
                        type="button"
                        id="main-search-clear" 
                        class="absolute right-3 top-1/2 -translate-y-1/2 text-gray-400 hover:text-gray-600 hidden z-10"
                    >
                        <span class="material-symbols-outlined text-[18px]">close</span>
                    </button>
                    
                    <!-- Live Search Dropdown -->
                    <div id="main-search-dropdown" class="main-search-dropdown absolute top-full left-0 right-0 mt-2 bg-white rounded-[20px] shadow-2xl border border-gray-100 overflow-hidden z-50 max-h-[400px] overflow-y-auto">
                    </div>
                </div>

                <div class="md:col-span-3 relative">
                    <span class="material-symbols-outlined absolute left-4 top-1/2 -translate-y-1/2 text-gray-400">grid_view</span>
                    <select name="cat" class="w-full h-[48px] md:h-[52px] bg-gray-50 border border-transparent focus:bg-white focus:border-gray-200 rounded-full pl-12 pr-10 text-sm appearance-none cursor-pointer text-gray-600">
                        <option value="">ทุกหมวดหมู่</option>
                        <?php foreach($categories as $cat): ?>
                            <option value="<?php echo $cat['id']; ?>"><?php echo $cat['name_th']; ?></option>
                        <?php endforeach; ?>
                    </select>
                    <span class="material-symbols-outlined absolute right-4 top-1/2 -translate-y-1/2 text-gray-400 text-sm pointer-events-none">expand_more</span>
                </div>

                <div class="md:col-span-2 relative">
                    <span class="material-symbols-outlined absolute left-4 top-1/2 -translate-y-1/2 text-gray-400">sell</span>
                    <select name="brand" class="w-full h-[48px] md:h-[52px] bg-gray-50 border border-transparent focus:bg-white focus:border-gray-200 rounded-full pl-12 pr-10 text-sm appearance-none cursor-pointer text-gray-600">
                        <option value="">ทุกแบรนด์</option>
                        <?php foreach($brands as $brand): ?>
                            <option value="<?php echo $brand['id']; ?>"><?php echo $brand['name']; ?></option>
                        <?php endforeach; ?>
                    </select>
                    <span class="material-symbols-outlined absolute right-4 top-1/2 -translate-y-1/2 text-gray-400 text-sm pointer-events-none">expand_more</span>
                </div>

                <div class="md:col-span-2">
                    <button type="submit" class="w-full h-[48px] md:h-[52px] bg-[#e60000] hover:bg-red-700 text-white font-bold rounded-full shadow-lg shadow-red-500/30 transition-all flex items-center justify-center gap-2 text-sm">
                        <span class="material-symbols-outlined">search</span> ค้นหา
                    </button>
                </div>
            </form>
        </div>
    </div>

    <!-- Categories Slider -->
    <section class="mb-8 md:mb-12">
        <div class="flex items-center justify-between mb-4">
            <h3 class="text-lg md:text-xl font-bold flex items-center gap-2">
                <span class="w-1.5 h-6 bg-[#e60000] rounded-full"></span> หมวดหมู่สินค้า
            </h3>
            <div class="flex gap-2">
                <button class="cat-prev w-8 h-8 md:w-9 md:h-9 rounded-full bg-gray-100 flex items-center justify-center text-gray-500 hover:bg-[#e60000] hover:text-white transition-all shadow-sm">
                    <span class="material-symbols-outlined">chevron_left</span>
                </button>
                <button class="cat-next w-8 h-8 md:w-9 md:h-9 rounded-full bg-gray-100 flex items-center justify-center text-gray-500 hover:bg-[#e60000] hover:text-white transition-all shadow-sm">
                    <span class="material-symbols-outlined">chevron_right</span>
                </button>
            </div>
        </div>
        <div class="swiper category-slider">
            <div class="swiper-wrapper">
                <?php foreach($categories as $cat): ?>
                <div class="swiper-slide">
                    <a href="marketplace.php?cat=<?php echo $cat['id']; ?>" class="block bg-white rounded-2xl md:rounded-[20px] p-4 md:p-5 text-center hover:shadow-lg transition-all group border border-gray-100">
                        <div class="w-12 h-12 md:w-14 md:h-14 mx-auto mb-2 md:mb-3 rounded-full bg-red-50 flex items-center justify-center text-[#e60000] group-hover:bg-[#e60000] group-hover:text-white transition-all shadow-sm">
                            <span class="material-symbols-outlined text-xl md:text-2xl"><?php echo $cat['icon_class']; ?></span>
                        </div>
                        <h4 class="font-bold text-xs md:text-sm text-gray-800"><?php echo $cat['name_th']; ?></h4>
                        <p class="text-[10px] md:text-xs text-gray-400 mt-0.5 md:mt-1"><?php echo $cat['name_en']; ?></p>
                    </a>
                </div>
                <?php endforeach; ?>
            </div>
        </div>
    </section>

    <!-- Promotions Section (Slider) -->
    <?php if (!empty($promotions)): ?>
    <section class="mb-8 md:mb-12">
        <div class="flex items-center justify-between mb-4 md:mb-6">
            <h3 class="text-lg md:text-xl font-bold flex items-center gap-2">
                <span class="w-1.5 h-6 bg-[#e60000] rounded-full"></span> โปรโมชั่น
            </h3>
            <div class="flex items-center gap-2">
                <div class="flex gap-2">
                    <button class="promo-prev w-8 h-8 md:w-9 md:h-9 rounded-full bg-gray-100 flex items-center justify-center text-gray-500 hover:bg-[#e60000] hover:text-white transition-all shadow-sm">
                        <span class="material-symbols-outlined">chevron_left</span>
                    </button>
                    <button class="promo-next w-8 h-8 md:w-9 md:h-9 rounded-full bg-gray-100 flex items-center justify-center text-gray-500 hover:bg-[#e60000] hover:text-white transition-all shadow-sm">
                        <span class="material-symbols-outlined">chevron_right</span>
                    </button>
                </div>
                <a href="promotions.php" class="text-[#e60000] text-sm font-bold hover:underline hidden md:block">ดูทั้งหมด</a>
            </div>
        </div>
        <div class="swiper promo-slider">
            <div class="swiper-wrapper">
                <?php foreach($promotions as $promo):
                    $pImg = !empty($promo['cover_image']) ? $promo['cover_image'] : (!empty($promo['image_url']) ? $promo['image_url'] : 'assets/images/no-image.png');
                ?>
                <div class="swiper-slide">
                    <a href="promotion-detail.php?id=<?php echo $promo['id']; ?>" class="group block">
                        <div class="aspect-video rounded-2xl md:rounded-[24px] overflow-hidden bg-gray-200 mb-3 relative shadow-sm">
                            <img src="<?php echo htmlspecialchars($pImg); ?>" class="w-full h-full object-cover group-hover:scale-105 transition-transform duration-500" loading="lazy" onerror="this.onerror=null; this.src='assets/images/no-image.png';">
                            <span class="absolute top-3 left-3 bg-[#e60000] text-white text-[10px] font-bold px-3 py-1 rounded-full shadow-sm">🔥 PROMO</span>
                        </div>
                        <h4 class="font-bold text-sm md:text-base text-gray-800 group-hover:text-[#e60000] transition-colors line-clamp-2"><?php echo htmlspecialchars($promo['title']); ?></h4>
                        <?php if(!empty($promo['subtitle'])): ?>
                        <p class="text-xs text-gray-400 mt-1 line-clamp-1"><?php echo htmlspecialchars($promo['subtitle']); ?></p>
                        <?php endif; ?>
                    </a>
                </div>
                <?php endforeach; ?>
            </div>
        </div>
        <a href="promotions.php" class="mt-4 text-[#e60000] text-sm font-bold hover:underline block text-center md:hidden">ดูโปรโมชั่นทั้งหมด</a>
    </section>
    <?php endif; ?>

    <!-- Recommended Products (with Click Tracking) -->
    <?php if (!empty($recommended)): ?>
    <section class="mb-8 md:mb-12">
        <div class="flex items-center justify-between mb-4 md:mb-6">
            <h3 class="text-lg md:text-xl font-bold flex items-center gap-2">
                <span class="w-1.5 h-6 bg-[#e60000] rounded-full"></span> 
                สินค้าแนะนำ
            </h3>
            <div class="flex gap-2">
                <button class="rec-prev w-8 h-8 md:w-9 md:h-9 rounded-full bg-gray-100 flex items-center justify-center text-gray-500 hover:bg-[#e60000] hover:text-white transition-all shadow-sm">
                    <span class="material-symbols-outlined">chevron_left</span>
                </button>
                <button class="rec-next w-8 h-8 md:w-9 md:h-9 rounded-full bg-gray-100 flex items-center justify-center text-gray-500 hover:bg-[#e60000] hover:text-white transition-all shadow-sm">
                    <span class="material-symbols-outlined">chevron_right</span>
                </button>
            </div>
        </div>
        <div class="swiper recommended-slider product-grid" data-source="recommended">
            <div class="swiper-wrapper">
                <?php foreach($recommended as $index => $item): 
                    renderProductCard($item, $index, $product_sales, $user_favorites);
                endforeach; ?>
            </div>
        </div>
    </section>
    <?php endif; ?>

    <!-- AI Recommendation (เฉพาะคนที่มี Garage) -->
    <?php if ($user_has_garage && !empty($ai_products)): ?>
    <section class="mb-8 md:mb-12">
        <div class="flex items-center justify-between mb-4 md:mb-6">
            <h3 class="text-lg md:text-xl font-bold flex items-center gap-2">
                <span class="w-1.5 h-6 bg-[#e60000] rounded-full"></span>
                แนะนำสำหรับรถของคุณ
            </h3>
            <div class="flex gap-2">
                <button class="ai-prev w-8 h-8 md:w-9 md:h-9 rounded-full bg-gray-100 flex items-center justify-center text-gray-500 hover:bg-[#e60000] hover:text-white transition-all shadow-sm">
                    <span class="material-symbols-outlined">chevron_left</span>
                </button>
                <button class="ai-next w-8 h-8 md:w-9 md:h-9 rounded-full bg-gray-100 flex items-center justify-center text-gray-500 hover:bg-[#e60000] hover:text-white transition-all shadow-sm">
                    <span class="material-symbols-outlined">chevron_right</span>
                </button>
            </div>
        </div>
        <div class="swiper ai-slider product-grid" data-source="ai_recommendation">
            <div class="swiper-wrapper">
                <?php foreach($ai_products as $index => $item): 
                    renderProductCard($item, $index, $product_sales, $user_favorites);
                endforeach; ?>
            </div>
        </div>
    </section>
    <?php endif; ?>

    <!-- New Arrivals (with Click Tracking) -->
    <section id="new-arrivals" class="mt-10 md:mt-16">
        <div class="flex items-center justify-between mb-4 md:mb-6">
            <h3 class="text-lg md:text-xl font-bold flex items-center gap-2">
                <span class="w-1.5 h-6 bg-[#e60000] rounded-full"></span> สินค้ามาใหม่ล่าสุด
            </h3>
            <a href="marketplace.php?sort=newest" class="text-[#e60000] text-sm font-bold hover:underline">ดูทั้งหมด</a>
        </div>

        <?php if(empty($new_arrivals)): ?>
            <div class="p-10 text-center bg-gray-50 rounded-2xl md:rounded-[24px] border border-dashed border-gray-300">
                <p class="text-gray-400">ยังไม่มีสินค้าในขณะนี้</p>
            </div>
        <?php else: ?>
            <div class="grid grid-cols-2 md:grid-cols-3 lg:grid-cols-5 gap-3 md:gap-5 product-grid" data-source="new_arrivals">
                <?php foreach($new_arrivals as $index => $item): 
                    renderProductCard($item, $index, $product_sales, $user_favorites);
                endforeach; ?>
            </div>
        <?php endif; ?>
    </section>
    
    <!-- Articles (สารถน่ารู้) - Slider เหมือนโปรโมชั่น -->
    <?php if (!empty($articles)): ?>
    <section class="mt-12 md:mt-20 mb-10">
        <div class="flex items-center justify-between mb-4 md:mb-6">
            <h3 class="text-lg md:text-xl font-bold flex items-center gap-2">
                <span class="w-1.5 h-6 bg-[#e60000] rounded-full"></span> สาระน่ารู้
            </h3>
            <div class="flex items-center gap-2">
                <div class="flex gap-2">
                    <button class="article-prev w-8 h-8 md:w-9 md:h-9 rounded-full bg-gray-100 flex items-center justify-center text-gray-500 hover:bg-[#e60000] hover:text-white transition-all shadow-sm">
                        <span class="material-symbols-outlined">chevron_left</span>
                    </button>
                    <button class="article-next w-8 h-8 md:w-9 md:h-9 rounded-full bg-gray-100 flex items-center justify-center text-gray-500 hover:bg-[#e60000] hover:text-white transition-all shadow-sm">
                        <span class="material-symbols-outlined">chevron_right</span>
                    </button>
                </div>
                <a href="articles.php" class="text-[#e60000] text-sm font-bold hover:underline hidden md:block">ดูทั้งหมด</a>
            </div>
        </div>
        <div class="swiper articles-slider w-full">
            <div class="swiper-wrapper">
                <?php foreach($articles as $article):
                    $aImg = !empty($article['cover_image']) ? $article['cover_image'] : 'assets/images/no-image.png';
                ?>
                <div class="swiper-slide">
                    <a href="article-detail.php?id=<?php echo $article['id']; ?>" class="group block bg-white rounded-2xl md:rounded-[24px] overflow-hidden border border-gray-100 shadow-sm hover:shadow-lg transition-shadow h-full">
                        <div class="aspect-video rounded-t-2xl md:rounded-t-[24px] overflow-hidden bg-gray-200 relative shadow-sm">
                            <img src="<?php echo htmlspecialchars($aImg); ?>" class="w-full h-full object-cover group-hover:scale-105 transition-transform duration-500" onerror="this.onerror=null; this.src='assets/images/no-image.png';" loading="lazy">
                            <?php if(!empty($article['category'])): ?>
                            <span class="absolute top-3 left-3 bg-white/90 text-[10px] font-bold px-3 py-1 rounded-full shadow-sm text-gray-800"><?php echo htmlspecialchars($article['category']); ?></span>
                            <?php endif; ?>
                        </div>
                        <div class="p-4">
                            <h4 class="font-bold text-sm md:text-base text-gray-800 group-hover:text-[#e60000] transition-colors line-clamp-2 mb-1"><?php echo htmlspecialchars($article['title']); ?></h4>
                            <?php if(!empty($article['excerpt'])): ?>
                            <p class="text-xs text-gray-400 line-clamp-2 leading-relaxed"><?php echo htmlspecialchars($article['excerpt']); ?></p>
                            <?php endif; ?>
                        </div>
                    </a>
                </div>
                <?php endforeach; ?>
            </div>
        </div>
        <a href="articles.php" class="mt-4 text-[#e60000] text-sm font-bold hover:underline block text-center md:hidden">ดูบทความทั้งหมด</a>
    </section>
    <?php endif; ?>





</main>

<?php 
/**
 * Render Product Card (Clickable Image + Title + Analytics Ready + Social Proof + Wishlist)
 */
function renderProductCard($item, $index = 0, $sales_data = [], $favorites = []) { 
    $images = json_decode($item['images'], true);
    $first_image = (!empty($images) && is_array($images)) ? $images[0] : 'assets/images/no-image.png';
    $models = json_decode($item['compatible_models'], true);
    $models_text = (!empty($models) && is_array($models)) ? implode(', ', $models) : 'Universal';
    $position = $index + 1;
    
    // === SOCIAL PROOF DATA ===
    $sold_count = isset($sales_data[$item['id']]) ? (int)$sales_data[$item['id']] : 0;
    
    // === WISHLIST DATA ===
    $is_favorited = in_array($item['id'], $favorites);
?>
    <div class="product-card bg-white rounded-2xl md:rounded-[24px] border border-gray-100 overflow-hidden hover:border-gray-200 transition-colors duration-200 group flex flex-col h-full swiper-slide"
         data-product-id="<?php echo $item['id']; ?>"
         data-position="<?php echo $position; ?>">
        
        <!-- Clickable Image -->
        <a href="product-detail.php?id=<?php echo $item['id']; ?>" 
           class="product-image-wrapper block relative aspect-square bg-gray-100 overflow-hidden">
            <img src="<?php echo $first_image; ?>" 
                 class="product-image w-full h-full object-cover group-hover:scale-110 transition-transform duration-500"
                 alt="<?php echo htmlspecialchars($item['name']); ?>"
                 loading="lazy"
                 onerror="this.onerror=null; this.src='assets/images/no-image.png';">
            
            <!-- Wishlist Button -->
            <button class="wishlist-btn <?php echo $is_favorited ? 'active' : ''; ?>" 
                    onclick="event.preventDefault(); event.stopPropagation(); toggleWishlist(<?php echo $item['id']; ?>, this);"
                    aria-label="บันทึกสินค้า">
                <span class="material-symbols-outlined heart-icon">favorite</span>
            </button>
            
            <div class="absolute top-2 md:top-3 left-2 md:left-3 flex flex-col gap-1">
                <?php if($item['condition_type'] == 'new'): ?>
                    <span class="bg-emerald-500 text-white text-[9px] font-bold px-2 py-0.5 rounded shadow-sm w-fit uppercase">New</span>
                <?php else: ?>
                    <span class="bg-amber-400 text-black text-[9px] font-bold px-2 py-0.5 rounded shadow-sm w-fit uppercase">Used <?php echo $item['condition_percent']; ?>%</span>
                <?php endif; ?>
                <?php if($item['is_verified']): ?>
                    <span class="bg-[#e60000]/90 backdrop-blur text-white text-[9px] font-bold px-2 py-0.5 rounded-full flex items-center gap-1 shadow-sm">
                        <span class="material-symbols-outlined text-[12px]">recommend</span> สินค้าแนะนำ
                    </span>
                <?php endif; ?>
            </div>
            
            <!-- === SOCIAL PROOF: Sold Badge (มุมซ้ายล่าง) === -->
            <?php if($sold_count > 0): ?>
            <div class="absolute bottom-2 md:bottom-3 left-2 md:left-3">
                <span class="sold-badge text-white text-[9px] font-bold px-2 py-0.5 rounded shadow-sm flex items-center gap-1">
                    <span class="material-symbols-outlined text-[11px]">local_fire_department</span>
                    ขายแล้ว <?php echo $sold_count; ?>
                </span>
            </div>
            <?php endif; ?>
            
        </a>
        
        <div class="p-3 md:p-4 flex-1 flex flex-col">
            <div class="text-[9px] text-[#e60000] font-bold mb-1 uppercase tracking-wider flex justify-between">
                <span><?php echo $item['brand_name'] ?? 'GP Parts'; ?></span>
                <span class="text-gray-400 truncate max-w-[50%]"><?php echo $models_text; ?></span>
            </div>
            
            <!-- Clickable Title -->
            <h4 class="product-title text-xs md:text-sm font-bold text-gray-800 leading-snug line-clamp-2 mb-2 group-hover:text-[#e60000] transition-colors flex-1">
                <a href="product-detail.php?id=<?php echo $item['id']; ?>"><?php echo htmlspecialchars($item['name']); ?></a>
            </h4>
            
            <div class="flex items-center justify-between border-t border-gray-50 pt-2 md:pt-3 mt-auto">
                <span class="text-base md:text-lg font-black text-gray-900">฿<?php echo number_format($item['price']); ?></span>
                <button class="add-to-cart-btn w-7 h-7 md:w-8 md:h-8 rounded-full bg-gray-50 text-gray-400 hover:bg-[#e60000] hover:text-white transition-all flex items-center justify-center shadow-sm"
                        onclick="event.stopPropagation(); addToCart(<?php echo $item['id']; ?>);">
                    <span class="material-symbols-outlined text-[18px]">add_shopping_cart</span>
                </button>
            </div>
        </div>
    </div>
<?php } ?>

<script src="https://cdn.jsdelivr.net/npm/swiper@11/swiper-bundle.min.js"></script>
<script>
document.addEventListener('DOMContentLoaded', () => {
    // Swiper Sliders (ใช้เลขเต็มเพื่อไม่ให้เห็น slide ถัดไปโผล่)
    new Swiper('.category-slider', {
        slidesPerView: 2, spaceBetween: 8,
        navigation: { nextEl: '.cat-next', prevEl: '.cat-prev' },
        breakpoints: { 640: { slidesPerView: 4, spaceBetween: 12 }, 1024: { slidesPerView: 7, spaceBetween: 12 } }
    });
    
    // Promotions Slider
    new Swiper('.promo-slider', {
        slidesPerView: 1,
        spaceBetween: 12,
        navigation: { nextEl: '.promo-next', prevEl: '.promo-prev' },
        autoplay: {
            delay: 4000,
            disableOnInteraction: false,
            pauseOnMouseEnter: true
        },
        breakpoints: { 
            640: { slidesPerView: 2, spaceBetween: 16 }, 
            1024: { slidesPerView: 3, spaceBetween: 20 } 
        }
    });

    // Articles Slider (สาระน่ารู้) - เหมือนโปรโมชั่น
    new Swiper('.articles-slider', {
        slidesPerView: 1,
        spaceBetween: 12,
        navigation: { nextEl: '.article-next', prevEl: '.article-prev' },
        autoplay: {
            delay: 4000,
            disableOnInteraction: false,
            pauseOnMouseEnter: true
        },
        breakpoints: { 
            640: { slidesPerView: 2, spaceBetween: 16 }, 
            1024: { slidesPerView: 3, spaceBetween: 20 } 
        }
    });

    const recommendedSwiper = new Swiper('.recommended-slider', {
        slidesPerView: 2, spaceBetween: 12,
        navigation: { nextEl: '.rec-next', prevEl: '.rec-prev' },
        autoplay: {
            delay: 3000,
            disableOnInteraction: false,
            pauseOnMouseEnter: true
        },
        loop: true,
        breakpoints: { 768: { slidesPerView: 3, spaceBetween: 16 }, 1280: { slidesPerView: 5, spaceBetween: 16 } },
        on: {
            init: function() {
                if (typeof GPProductTracker !== 'undefined') {
                    setTimeout(() => {
                        const recommendedTracker = new GPProductTracker({
                            apiUrl: 'api/track-product-click.php',
                            sourcePage: 'recommended',
                            context: {}
                        });
                        recommendedTracker.attachToCards('.recommended-slider');
                    }, 100);
                }
            }
        }
    });
    
    // AI Recommendation Slider
    new Swiper('.ai-slider', {
        slidesPerView: 2, spaceBetween: 12,
        navigation: { nextEl: '.ai-next', prevEl: '.ai-prev' },
        autoplay: {
            delay: 4000,
            disableOnInteraction: false,
            pauseOnMouseEnter: true
        },
        loop: true,
        breakpoints: { 768: { slidesPerView: 3, spaceBetween: 16 }, 1280: { slidesPerView: 4, spaceBetween: 16 } },
        on: {
            init: function() {
                if (typeof GPProductTracker !== 'undefined') {
                    setTimeout(() => {
                        const aiTracker = new GPProductTracker({
                            apiUrl: 'api/track-product-click.php',
                            sourcePage: 'ai_recommendation',
                            context: {}
                        });
                        aiTracker.attachToCards('.ai-slider');
                    }, 100);
                }
            }
        }
    });

    // Banner Slider with Manual Controls
    const slides = document.querySelectorAll('.banner-slide');
    let current = 0;
    let autoSlideInterval;
    
    function showSlide(index) {
        slides[current].classList.replace('opacity-100', 'opacity-0');
        slides[current].classList.replace('z-10', 'z-0');
        current = index;
        slides[current].classList.replace('opacity-0', 'opacity-100');
        slides[current].classList.replace('z-0', 'z-10');
    }
    
    function heroNext() {
        showSlide((current + 1) % slides.length);
        resetAutoSlide();
    }
    
    function heroPrev() {
        showSlide((current - 1 + slides.length) % slides.length);
        resetAutoSlide();
    }
    
    function startAutoSlide() {
        if (slides.length > 1) {
            autoSlideInterval = setInterval(() => {
                heroNext();
            }, 5000);
        }
    }
    
    function resetAutoSlide() {
        clearInterval(autoSlideInterval);
        startAutoSlide();
    }
    
    // Make functions global for onclick handlers
    window.heroNext = heroNext;
    window.heroPrev = heroPrev;
    
    // Start auto slide
    startAutoSlide();
    
    // Main Search Live Search
    if (typeof GPLiveSearch !== 'undefined') {
        new GPLiveSearch({
            inputSelector: '#main-search-input',
            dropdownSelector: '#main-search-dropdown',
            clearSelector: '#main-search-clear',
            iconSelector: '#main-search-icon',
            apiUrl: 'api/search.php',
            trackClickUrl: 'api/track-click.php'
        });
    }
    
    // Product Click Tracking for New Arrivals (not in slider)
    if (typeof GPProductTracker !== 'undefined') {
        const newArrivalsTracker = new GPProductTracker({
            apiUrl: 'api/track-product-click.php',
            sourcePage: 'new_arrivals',
            context: {}
        });
        newArrivalsTracker.attachToCards('#new-arrivals .product-grid');
    }
});

// === TOAST NOTIFICATION SYSTEM ===
const GPToast = {
    container: null,
    
    init() {
        if (!this.container) {
            this.container = document.createElement('div');
            this.container.className = 'toast-container';
            document.body.appendChild(this.container);
        }
    },
    
    show(options = {}) {
        this.init();
        
        const {
            title = 'สำเร็จ!',
            message = '',
            icon = 'check_circle',
            image = null,
            duration = 3000,
            type = 'success'
        } = options;
        
        const toast = document.createElement('div');
        toast.className = 'toast';
        toast.innerHTML = `
            ${image 
                ? `<div class="toast-icon"><img src="${image}" onerror="this.parentElement.innerHTML='<span class=\\'material-symbols-outlined\\'>shopping_cart</span>'; this.parentElement.classList.add('success');"></div>`
                : `<div class="toast-icon ${type}"><span class="material-symbols-outlined">${icon}</span></div>`
            }
            <div class="toast-content">
                <div class="toast-title">${title}</div>
                <div class="toast-message">${message}</div>
            </div>
            <button class="toast-close" onclick="this.parentElement.classList.replace('show','hide'); setTimeout(() => this.parentElement.remove(), 400);">
                <span class="material-symbols-outlined" style="font-size:16px;">close</span>
            </button>
            <div class="toast-progress"></div>
        `;
        
        this.container.appendChild(toast);
        
        // Trigger animation
        requestAnimationFrame(() => {
            toast.classList.add('show');
        });
        
        // Auto remove
        setTimeout(() => {
            if (toast.parentElement) {
                toast.classList.replace('show', 'hide');
                setTimeout(() => toast.remove(), 400);
            }
        }, duration);
        
        return toast;
    },
    
    success(title, message, image = null) {
        return this.show({ title, message, icon: 'check_circle', image });
    },
    
    cartAdded(productName, productImage = null) {
        return this.show({
            title: 'เพิ่มลงตะกร้าแล้ว!',
            message: productName,
            icon: 'shopping_cart',
            image: productImage
        });
    }
};

// Toggle Wishlist function
function toggleWishlist(productId, button) {
    fetch('ajax/toggle_favorite.php', {
        method: 'POST',
        headers: { 'Content-Type': 'application/json' },
        body: JSON.stringify({ product_id: productId })
    })
    .then(res => res.json())
    .then(data => {
        if (data.success) {
            button.classList.add('animate');
            setTimeout(() => button.classList.remove('animate'), 400);
            
            if (data.action === 'added') {
                button.classList.add('active');
                GPToast.show({
                    title: 'บันทึกแล้ว!',
                    message: 'เพิ่มในรายการโปรดเรียบร้อย',
                    icon: 'favorite'
                });
            } else {
                button.classList.remove('active');
                GPToast.show({
                    title: 'นำออกแล้ว',
                    message: 'ลบออกจากรายการโปรดแล้ว',
                    icon: 'heart_broken'
                });
            }
        } else if (data.redirect) {
            GPToast.show({
                title: 'กรุณาล็อกอิน',
                message: 'ต้องล็อกอินก่อนบันทึกสินค้า',
                icon: 'login',
                duration: 4000
            });
        }
    })
    .catch(err => {
        console.error('Wishlist error:', err);
    });
}

// Add to cart function
function addToCart(productId) {
    // Track cart button click
    if (typeof GPProductTracker !== 'undefined') {
        const tracker = new GPProductTracker({
            apiUrl: 'api/track-product-click.php',
            sourcePage: 'index',
            context: { action: 'add_to_cart' }
        });
        tracker.trackClick(productId, 0, 'cart_button');
    }
    
    // Get product info from card
    const card = document.querySelector(`[data-product-id="${productId}"]`);
    const productName = card?.querySelector('.product-title a')?.textContent?.trim() || 'สินค้า';
    const productImage = card?.querySelector('.product-image')?.src || null;
    
    // AJAX add to cart
    const formData = new FormData();
    const csrfToken = document.querySelector('meta[name="csrf-token"]')?.content || '';
    formData.append('csrf_token', csrfToken);
    formData.append('product_id', productId);
    formData.append('quantity', 1);
    
    fetch('ajax/add_to_cart.php', {
        method: 'POST',
        body: formData
    })
    .then(res => res.json())
    .then(data => {
        if (data.success) {
            GPToast.cartAdded(data.product_name, data.product_image);
            // Update cart badge if exists
            const cartBadges = document.querySelectorAll('.cart-badge');
            cartBadges.forEach(badge => {
                badge.textContent = data.cart_count;
                badge.classList.remove('hidden');
            });
        } else {
            GPToast.show({
                title: 'ไม่สามารถเพิ่มได้',
                message: data.message,
                icon: 'error',
                type: 'error'
            });
        }
    })
    .catch(err => {
        console.error('Cart error:', err);
        GPToast.show({
            title: 'เกิดข้อผิดพลาด',
            message: 'กรุณาลองใหม่อีกครั้ง',
            icon: 'error',
            type: 'error'
        });
    });
}
</script>

<!-- Mobile Bottom Nav -->
<div class="lg:hidden fixed bottom-0 left-0 right-0 bg-white border-t border-gray-100 p-2 z-50 flex justify-around pb-safe shadow-[0_-5px_20px_rgba(0,0,0,0.03)]">
    <a href="index.php" class="flex flex-col items-center p-2 text-[#e60000]">
        <span class="material-symbols-outlined">home</span>
        <span class="text-[10px] font-bold mt-1">หน้าแรก</span>
    </a>
    <a href="marketplace.php" class="flex flex-col items-center p-2 text-gray-400 hover:text-[#e60000] transition-colors">
        <span class="material-symbols-outlined">storefront</span>
        <span class="text-[10px] font-bold mt-1">ตลาด</span>
    </a>
    <a href="cart.php" class="flex flex-col items-center p-2 text-gray-400 hover:text-[#e60000] transition-colors relative">
        <span class="material-symbols-outlined">shopping_cart</span>
        <span class="text-[10px] font-bold mt-1">ตะกร้า</span>
        <?php if(isset($_SESSION['cart']) && count($_SESSION['cart']) > 0): ?>
            <span class="absolute top-1 right-3 w-2 h-2 bg-[#e60000] rounded-full"></span>
        <?php endif; ?>
    </a>
    <?php if(isset($_SESSION['user_id'])): ?>
    <a href="dashboard.php" class="flex flex-col items-center p-2 text-gray-400 hover:text-[#e60000] transition-colors">
        <span class="material-symbols-outlined">person</span>
        <span class="text-[10px] font-bold mt-1">บัญชี</span>
    </a>
    <?php else: ?>
    <a href="login.php" class="flex flex-col items-center p-2 text-gray-400 hover:text-[#e60000] transition-colors">
        <span class="material-symbols-outlined">login</span>
        <span class="text-[10px] font-bold mt-1">เข้าสู่ระบบ</span>
    </a>
    <?php endif; ?>
</div>

<?php require_once 'includes/footer.php'; ?>