<?php
/**
 * GP.Parts — Product Detail Page v2
 * Beautiful variant selector + full mobile responsive
 */
session_start();
require_once 'config/config.php';
require_once 'config/database.php';
require_once 'includes/functions.php';

$product_id = isset($_GET['id']) ? (int)$_GET['id'] : 0;
$user_id = isset($_SESSION['user_id']) ? $_SESSION['user_id'] : 0;

try {
    // Query พร้อม JOIN category 3 ระดับ
    $stmt = $pdo->prepare("SELECT p.*, 
                                   b.name as brand_name, 
                                   c.name_th as category_name,
                                   c1.id as cat1_id, c1.name_th as cat1_name,
                                   c2.id as cat2_id, c2.name_th as cat2_name,
                                   c3.id as cat3_id, c3.name_th as cat3_name,
                                   u.name as seller_name, u.id as seller_user_id,
                                   u.shop_name as seller_shop_name, u.profile_image as seller_avatar,
                                   u.is_verified as seller_is_verified,
                                   u.rating_score as seller_rating, u.review_count as seller_review_count,
                                   p.view_count
                            FROM products p
                            LEFT JOIN brands b      ON p.brand_id       = b.id
                            LEFT JOIN categories c  ON p.category_id    = c.id
                            LEFT JOIN categories c1 ON p.category_id_1  = c1.id
                            LEFT JOIN categories c2 ON p.category_id_2  = c2.id
                            LEFT JOIN categories c3 ON p.category_id_3  = c3.id
                            LEFT JOIN users u       ON p.seller_id      = u.id
                            WHERE p.id = :id AND p.status = 'active'");
    $stmt->execute([':id' => $product_id]);
    $product = $stmt->fetch();
    if (!$product) { header("Location: index.php"); exit(); }

    // ★ เช็คสถานะ Wishlist ว่าเคยบันทึกไว้หรือยัง
    $is_favorited = false;
    if ($user_id > 0) {
        $stmt_fav = $pdo->prepare("SELECT id FROM favorites WHERE user_id = ? AND product_id = ?");
        $stmt_fav->execute([$user_id, $product_id]);
        if ($stmt_fav->fetch()) {
            $is_favorited = true;
        }
    }

    // Build category path จาก category_id_1, 2, 3 (เร็วกว่า loop)
    $categoryPath = [];
    if (!empty($product['cat1_id'])) {
        $categoryPath[] = ['id' => $product['cat1_id'], 'name_th' => $product['cat1_name']];
    }
    if (!empty($product['cat2_id'])) {
        $categoryPath[] = ['id' => $product['cat2_id'], 'name_th' => $product['cat2_name']];
    }
    if (!empty($product['cat3_id'])) {
        $categoryPath[] = ['id' => $product['cat3_id'], 'name_th' => $product['cat3_name']];
    }

    $images = json_decode($product['images'], true);
    if (empty($images)) $images = ['assets/images/no-image.png'];

    $compatible_models = json_decode($product['compatible_models'], true);
    $models_text = !empty($compatible_models) ? implode(', ', $compatible_models) : 'Universal';

    // Group variants
    $group_variants = [];
    if (!empty($product['product_group_id'])) {
        $stmt_grp = $pdo->prepare("SELECT p.id, p.name, p.condition_type, p.condition_percent,
                                          p.price, p.original_price, p.stock, p.status, p.images
                                   FROM products p
                                   WHERE p.product_group_id = :gid AND p.status IN ('active','sold')
                                   ORDER BY p.condition_type ASC, p.price ASC");
        $stmt_grp->execute([':gid' => $product['product_group_id']]);
        $group_variants = $stmt_grp->fetchAll();
    }

    // Related (exclude same group)
    $stmt_rel = $pdo->prepare("SELECT p.*, b.name as brand_name FROM products p
                                LEFT JOIN brands b ON p.brand_id = b.id
                                WHERE p.category_id=:cat AND p.id!=:pid AND p.status='active'
                                  AND (p.product_group_id IS NULL OR p.product_group_id!=:gid)
                                ORDER BY RAND() LIMIT 4");
    $stmt_rel->execute([':cat'=>$product['category_id'],':pid'=>$product_id,':gid'=>$product['product_group_id']??0]);
    $related = $stmt_rel->fetchAll();

    // Calculations
    $discount_pct = 0;
    if (!empty($product['original_price']) && $product['original_price'] > $product['price'])
        $discount_pct = round((1 - $product['price'] / $product['original_price']) * 100);

    $pct = (int)($product['condition_percent'] ?? 100);
    if ($product['condition_type'] == 'new') {
        $qc_grade='A+'; $qc_grade_color='#10b981';
        $qc_exterior='สมบูรณ์ 100%'; $qc_defect='ไม่มี'; $qc_function='ปกติสมบูรณ์';
        $qc_defect_icon='check_circle'; $qc_defect_ok=true;
    } else {
        if ($pct>=90){$qc_grade='A';$qc_grade_color='#10b981';}
        elseif($pct>=75){$qc_grade='B';$qc_grade_color='#f59e0b';}
        elseif($pct>=60){$qc_grade='C';$qc_grade_color='#f97316';}
        else{$qc_grade='D';$qc_grade_color='#ef4444';}
        $qc_exterior='ตามรูปถ่าย'; $qc_defect='เกรด '.$qc_grade.' ('.$pct.'%)';
        $qc_function=$pct>=80?'ใช้งานได้ปกติ':'ใช้งานได้ (มีรอยใช้งาน)';
        $qc_defect_icon=$pct>=90?'check_circle':'info'; $qc_defect_ok=$pct>=80;
    }

    // ★ NEW: Seller reviews (แสดงรีวิวของร้านนี้ใน product-detail)
    $seller_id_for_review = (int)($product['seller_user_id'] ?? 0);
    $seller_rating        = (float)($product['seller_rating'] ?? 0);
    $seller_review_count  = (int)($product['seller_review_count'] ?? 0);
    $seller_display_name  = !empty($product['seller_shop_name']) ? $product['seller_shop_name'] : $product['seller_name'];

    // Rating breakdown
    $rev_breakdown = [5=>0, 4=>0, 3=>0, 2=>0, 1=>0];
    $slider_reviews = []; // <--- ประกาศตัวแปรรับ Slider

    if ($seller_id_for_review > 0) {
        $stmt_bd = $pdo->prepare("SELECT rating, COUNT(*) as cnt FROM shop_reviews WHERE seller_id = ? AND is_approved = 1 GROUP BY rating");
        $stmt_bd->execute([$seller_id_for_review]);
        foreach ($stmt_bd->fetchAll(PDO::FETCH_ASSOC) as $row) {
            $rev_breakdown[(int)$row['rating']] = (int)$row['cnt'];
        }

        // ★ ดึงข้อมูลสไลด์รีวิว 10 รายการล่าสุด
        $stmt_slider = $pdo->prepare("
            SELECT sr.*, u.name as buyer_name, u.profile_image as buyer_avatar
            FROM shop_reviews sr
            LEFT JOIN users u ON sr.buyer_id = u.id
            WHERE sr.seller_id = ? AND sr.is_approved = 1
            ORDER BY sr.created_at DESC LIMIT 10
        ");
        $stmt_slider->execute([$seller_id_for_review]);
        $slider_reviews = $stmt_slider->fetchAll(PDO::FETCH_ASSOC);
    }

    // Reviews list (latest 6)
    $reviews = [];
    $rev_page    = max(1, (int)($_GET['rev_page'] ?? 1));
    $rev_per_pg  = 6;
    $rev_offset  = ($rev_page - 1) * $rev_per_pg;
    $rev_total_pages = 1;

    if ($seller_id_for_review > 0) {
        $stmt_rct = $pdo->prepare("SELECT COUNT(*) FROM shop_reviews WHERE seller_id = ? AND is_approved = 1");
        $stmt_rct->execute([$seller_id_for_review]);
        $total_rev = (int)$stmt_rct->fetchColumn();
        $rev_total_pages = (int)ceil($total_rev / $rev_per_pg);

        $stmt_rv = $pdo->prepare("
            SELECT sr.*, u.name as buyer_name, u.profile_image as buyer_avatar,
                   o.order_number,
                   (SELECT p2.name FROM order_items oi LEFT JOIN products p2 ON oi.product_id = p2.id
                    WHERE oi.order_id = sr.order_id LIMIT 1) as prod_name
            FROM shop_reviews sr
            LEFT JOIN users u  ON sr.buyer_id = u.id
            LEFT JOIN orders o ON sr.order_id = o.id
            WHERE sr.seller_id = ? AND sr.is_approved = 1
            ORDER BY sr.created_at DESC
            LIMIT :lim OFFSET :off
        ");
        $stmt_rv->bindValue(1, $seller_id_for_review, PDO::PARAM_INT);
        $stmt_rv->bindValue(':lim', $rev_per_pg, PDO::PARAM_INT);
        $stmt_rv->bindValue(':off', $rev_offset,  PDO::PARAM_INT);
        $stmt_rv->execute();
        $reviews = $stmt_rv->fetchAll(PDO::FETCH_ASSOC);
    }

} catch(PDOException $e){}

$page_title = $product['name'];
require_once 'includes/header.php';
?>

<style>
/* ═══════════════════════════════════════════
   BASE
═══════════════════════════════════════════ */
.no-scrollbar::-webkit-scrollbar{display:none}
.no-scrollbar{-ms-overflow-style:none;scrollbar-width:none}

/* ── Gallery ── */
.gallery-thumb { transition:all .2s; }
.gallery-thumb.active { border-color:#e60000 !important; opacity:1 !important; }

/* ── Lightbox ── */
#lightbox{display:none;position:fixed;inset:0;background:rgba(0,0,0,.93);z-index:9999;align-items:center;justify-content:center;cursor:zoom-out}
#lightbox.active{display:flex}
#lightbox img{max-width:92vw;max-height:90vh;object-fit:contain;border-radius:16px}
#lb-close{position:absolute;top:20px;right:22px;color:#fff;cursor:pointer;background:rgba(255,255,255,.1);border-radius:50%;padding:4px;display:flex;align-items:center;justify-content:center;transition:.15s}
#lb-close:hover{background:rgba(255,255,255,.2)}

/* ── VARIANT CARDS ── */
.variant-card {
    display: flex;
    align-items: center;
    gap: 12px;
    padding: 12px 14px;
    border-radius: 12px;
    border: 0px solid #e5e7eb;
    background: #f9fafb;
    cursor: pointer;
    transition: all .2s cubic-bezier(.4,0,.2,1);
    text-decoration: none;
    position: relative;
    overflow: hidden;
    flex-shrink: 0;
}
.variant-card:hover { background: #f3f4f6; border-color: #d1d5db; }
.variant-card.is-current {
    background: #fef2f2;
    border-color: #fecaca;
}
.variant-card.is-sold { opacity: .5; pointer-events: none; }
.variant-card-thumb {
    width: 48px; height: 48px;
    border-radius: 10px;
    overflow: hidden;
    background: #fff;
    border: 0px solid #e2e8f0;
    flex-shrink: 0;
    position: relative;
}
.variant-card-thumb img { width:100%;height:100%;object-fit:cover; }

/* Radio Button Style */
.variant-radio {
    width: 20px; height: 20px;
    border-radius: 50%;
    border: 2px solid #d1d5db;
    flex-shrink: 0;
    display: flex;
    align-items: center;
    justify-content: center;
    transition: all .2s;
}
.variant-card:hover .variant-radio { border-color: #9ca3af; }
.variant-card.is-current .variant-radio {
    border-color: #e60000;
}
.variant-radio-dot {
    width: 10px; height: 10px;
    border-radius: 50%;
    background: #e60000;
    transform: scale(0);
    transition: transform .15s ease-out;
}
.variant-card.is-current .variant-radio-dot {
    transform: scale(1);
}

/* ── QC Bar ── */
.qc-bar-track { background: #f1f5f9; border-radius: 999px; height: 10px; overflow: hidden; }
.qc-bar-fill { height: 100%; border-radius: 999px; transition: width 1s cubic-bezier(.4,0,.2,1); }

/* ── Sticky Buy Bar (mobile) ── */
#sticky-buy {
    position: fixed;
    bottom: 0; left: 0; right: 0;
    z-index: 100;
    background: rgba(255,255,255,.96);
    backdrop-filter: blur(16px);
    border-top: 1px solid #f1f5f9;
    padding: 12px 16px;
    padding-bottom: max(12px, env(safe-area-inset-bottom));
    transform: translateY(100%);
    transition: transform .3s cubic-bezier(.4,0,.2,1);
    box-shadow: 0 -8px 30px -10px rgba(0,0,0,.12);
}
#sticky-buy.visible { transform: translateY(0); }

/* ── Accordion ── */
.accordion-body { max-height: 0; overflow: hidden; transition: max-height .35s cubic-bezier(.4,0,.2,1); }
.accordion-body.open { max-height: 600px; }
.accordion-chevron { transition: transform .3s; }
.accordion-chevron.rotated { transform: rotate(180deg); }

/* ── Animations ── */
@keyframes fadeUp { from{opacity:0;transform:translateY(10px)} to{opacity:1;transform:translateY(0)} }
.fade-up { animation: fadeUp .3s ease-out forwards; }

/* ★ Review styles */
.review-card {
    background: #fff;
    border-radius: 20px;
    border: 1px solid #f1f5f9;
    padding: 18px 20px;
    transition: box-shadow .2s;
}
.review-card:hover { box-shadow: 0 4px 20px -4px rgba(0,0,0,.08); }
.page-btn {
    width: 34px; height: 34px; border-radius: 50%; font-size: 13px; font-weight: 700;
    display: flex; align-items: center; justify-content: center;
    border: 2px solid #e2e8f0; background: #fff; color: #64748b; transition: all .2s;
    text-decoration: none;
}
.page-btn:hover { border-color: #e60000; color: #e60000; }
.page-btn.active { background: #e60000; border-color: #e60000; color: #fff; }
.page-btn.disabled { opacity: .35; pointer-events: none; }

/* ── Chat Modal ── */
#chat-modal .absolute.inset-x-0 {
    transform: translateY(100%);
}

/* Custom Scrollbar for Chat */
#chat-messages::-webkit-scrollbar { width: 4px; }
#chat-messages::-webkit-scrollbar-track { background: transparent; }
#chat-messages::-webkit-scrollbar-thumb { background: #cbd5e1; border-radius: 10px; }
#chat-messages::-webkit-scrollbar-thumb:hover { background: #94a3b8; }

/* Chat animations */
@keyframes fadeInUp { from { opacity:0; transform:translateY(8px); } to { opacity:1; transform:translateY(0); } }
.animate-fade-in-up { animation: fadeInUp .3s ease-out forwards; }

/* Hide AI Chat Floating Button on Mobile (we have it in sticky bar) */
@media (max-width: 1023px) {
    #gp-float-btn { display: none !important; }
}
</style>

<main class="bg-[#f8fafc] min-h-screen pb-32 lg:pb-10">
<div class="max-w-[1440px] mx-auto px-3 sm:px-5 md:px-8 py-4 md:py-8">

    <nav class="flex items-center gap-1.5 text-[11px] font-bold uppercase tracking-wide text-gray-400 mb-5 overflow-x-auto whitespace-nowrap no-scrollbar">
        <a class="hover:text-[#e60000] transition-colors shrink-0" href="index.php">หน้าแรก</a>
        <span class="material-symbols-outlined text-xs shrink-0">chevron_right</span>
        <a class="hover:text-[#e60000] transition-colors shrink-0" href="marketplace.php">ตลาดอะไหล่</a>
        <?php if (!empty($categoryPath)): ?>
            <?php foreach ($categoryPath as $pathCat): ?>
                <span class="material-symbols-outlined text-xs shrink-0">chevron_right</span>
                <a class="hover:text-[#e60000] transition-colors shrink-0" href="marketplace.php?cat=<?php echo $pathCat['id']; ?>"><?php echo htmlspecialchars($pathCat['name_th']); ?></a>
            <?php endforeach; ?>
        <?php endif; ?>
        <span class="material-symbols-outlined text-xs shrink-0">chevron_right</span>
        <span class="text-gray-600 truncate max-w-[200px]" title="<?php echo htmlspecialchars($product['name']); ?>"><?php echo htmlspecialchars($product['name']); ?></span>
    </nav>

    <div class="grid grid-cols-1 lg:grid-cols-12 gap-5 lg:gap-10">

        <div class="lg:col-span-7 space-y-4">

            <div class="bg-white rounded-[24px] overflow-hidden shadow-[0_2px_16px_rgba(0,0,0,0.04)]">
                <div class="relative bg-gray-50 cursor-zoom-in aspect-[4/3] md:aspect-[16/10] group"
                     onclick="openLightbox(productImages[currentIndex])">
                    <img id="mainImg" src="<?php echo $images[0]; ?>"
                         class="absolute inset-0 w-full h-full object-cover transition-all duration-500 group-hover:scale-[1.02]"
                         onerror="this.src='assets/images/no-image.png'">

                    <?php if(count($images)>1): ?>
                    <button onclick="event.stopPropagation();prevSlide()" class="absolute left-3 top-1/2 -translate-y-1/2 w-9 h-9 bg-white/90 backdrop-blur rounded-full flex items-center justify-center shadow-md opacity-0 group-hover:opacity-100 transition-all hover:bg-white z-10">
                        <span class="material-symbols-outlined text-gray-700 text-xl">chevron_left</span>
                    </button>
                    <button onclick="event.stopPropagation();nextSlide()" class="absolute right-3 top-1/2 -translate-y-1/2 w-9 h-9 bg-white/90 backdrop-blur rounded-full flex items-center justify-center shadow-md opacity-0 group-hover:opacity-100 transition-all hover:bg-white z-10">
                        <span class="material-symbols-outlined text-gray-700 text-xl">chevron_right</span>
                    </button>
                    <div class="absolute bottom-3 right-3 bg-black/50 text-white text-[11px] font-bold px-2.5 py-1 rounded-full backdrop-blur z-10 flex items-center gap-1">
                        <span class="material-symbols-outlined text-xs">photo_library</span>
                        <span id="imgCounter">1</span>/<span><?php echo count($images); ?></span>
                    </div>
                    <?php endif; ?>

                    <div class="absolute top-3 left-3 flex flex-col gap-1.5 items-start z-10">
                        <?php if($product['is_verified']): ?>
                        <span class="bg-[#e60000] text-white text-[10px] font-black px-2.5 py-1 rounded-lg flex items-center gap-1 shadow-sm">
                            <span class="material-symbols-outlined text-sm">verified</span> GP Verified
                        </span>
                        <?php endif; ?>
                        <?php if($discount_pct>0): ?>
                        <span class="bg-gray-900/90 text-white text-[10px] font-black px-2.5 py-1 rounded-lg backdrop-blur shadow-sm">-<?php echo $discount_pct; ?>% OFF</span>
                        <?php endif; ?>
                    </div>
                    <div class="absolute bottom-3 left-3 flex items-center gap-1 bg-black/40 text-white text-[10px] px-2 py-1 rounded-full backdrop-blur opacity-0 group-hover:opacity-100 transition-all z-10">
                        <span class="material-symbols-outlined text-xs">zoom_in</span> คลิกดูรูปใหญ่
                    </div>
                </div>

                <?php if(count($images)>1): ?>
                <div class="p-3 flex gap-2 overflow-x-auto no-scrollbar">
                    <?php foreach($images as $i=>$img): ?>
                    <div onclick="selectImage(<?php echo $i; ?>)"
                         class="gallery-thumb flex-shrink-0 w-16 h-16 rounded-xl border-2 border-transparent overflow-hidden cursor-pointer opacity-50 hover:opacity-100 <?php echo $i===0?'active':''; ?>">
                        <img src="<?php echo $img; ?>" class="w-full h-full object-cover" onerror="this.src='assets/images/no-image.png'">
                    </div>
                    <?php endforeach; ?>
                </div>
                <?php endif; ?>
            </div>

            <?php if(!empty($group_variants)): ?>
            <div class="bg-white rounded-[24px] p-5 shadow-[0_2px_16px_rgba(0,0,0,0.04)]">
                <div class="flex items-center justify-between mb-4">
                    <div>
                        <p class="text-xs font-black uppercase tracking-widest text-gray-400">เลือกตามสภาพ</p>
                        <p class="text-[11px] text-gray-400 mt-0.5">สินค้าชนิดเดียวกัน ต่างสภาพ — เปรียบเทียบก่อนซื้อ</p>
                    </div>
                    <span class="text-[10px] font-bold bg-gray-100 text-gray-500 px-2.5 py-1 rounded-full"><?php echo count($group_variants); ?> ตัวเลือก</span>
                </div>

                <!-- Desktop: Horizontal Scroll -->
                <div class="hidden lg:flex gap-3 overflow-x-auto no-scrollbar pb-1">
                    <?php foreach($group_variants as $v):
                        $v_is_current = ($v['id'] == $product_id);
                        $v_pct   = (int)($v['condition_percent'] ?? 100);
                        $v_is_new  = $v['condition_type'] == 'new';
                        $v_stock   = (int)($v['stock'] ?? 0);
                        $v_sold    = ($v_stock <= 0);
                        $v_imgs  = json_decode($v['images'], true);
                        $v_thumb = !empty($v_imgs) ? $v_imgs[0] : 'assets/images/no-image.png';

                        if ($v_is_new) { $v_grade = 'NEW'; $v_grade_bg = 'bg-emerald-500'; $v_grade_label = 'ของใหม่'; }
                        elseif ($v_pct>=90) { $v_grade = 'A'; $v_grade_bg = 'bg-emerald-500'; $v_grade_label = 'เกรด A'; }
                        elseif ($v_pct>=75) { $v_grade = 'B'; $v_grade_bg = 'bg-amber-500'; $v_grade_label = 'เกรด B'; }
                        elseif ($v_pct>=60) { $v_grade = 'C'; $v_grade_bg = 'bg-orange-500'; $v_grade_label = 'เกรด C'; }
                        else               { $v_grade = 'D'; $v_grade_bg = 'bg-red-500'; $v_grade_label = 'เกรด D'; }

                        $cls = 'variant-card' . ($v_is_current?' is-current':'') . ($v_sold?' is-sold':'');
                    ?>

                    <?php if($v_is_current): ?>
                    <div class="<?php echo $cls; ?>" style="min-width:220px">
                    <?php elseif($v_sold): ?>
                    <div class="<?php echo $cls; ?>" style="min-width:220px" title="สินค้าหมด">
                    <?php else: ?>
                    <a href="product-detail.php?id=<?php echo $v['id']; ?>" class="<?php echo $cls; ?>" style="min-width:220px">
                    <?php endif; ?>

                        <div class="variant-card-thumb">
                            <img src="<?php echo $v_thumb; ?>" onerror="this.src='assets/images/no-image.png'" alt="">
                            <?php if($v_sold): ?>
                            <div class="absolute inset-0 bg-black/60 flex items-center justify-center rounded-[10px]">
                                <span class="text-white text-[9px] font-bold">หมด</span>
                            </div>
                            <?php endif; ?>
                        </div>

                        <div class="flex-1 min-w-0">
                            <div class="flex items-center gap-1.5 mb-1">
                                <span class="text-[9px] font-black text-white <?php echo $v_grade_bg; ?> px-1.5 py-0.5 rounded"><?php echo $v_grade; ?></span>
                                <span class="text-[10px] font-medium text-gray-500"><?php echo $v_grade_label; ?></span>
                                <?php if(!$v_is_new): ?>
                                <span class="text-[10px] text-gray-400"><?php echo $v_pct; ?>%</span>
                                <?php endif; ?>
                            </div>
                            <p class="text-sm font-black text-gray-900 leading-tight">
                                ฿<?php echo number_format($v['price']); ?>
                            </p>
                            <?php if($v_sold): ?>
                                <p class="text-[9px] text-gray-400 mt-0.5">หมดสต็อก</p>
                            <?php elseif($v_stock <= 3): ?>
                                <p class="text-[9px] text-amber-600 mt-0.5">เหลือ <?php echo $v_stock; ?> ชิ้น</p>
                            <?php else: ?>
                                <p class="text-[9px] text-emerald-600 mt-0.5">มีสินค้า</p>
                            <?php endif; ?>
                        </div>

                        <div class="variant-radio">
                            <div class="variant-radio-dot"></div>
                        </div>

                    <?php if($v_is_current): ?>
                    </div>
                    <?php elseif($v_sold): ?>
                    </div>
                    <?php else: ?>
                    </a>
                    <?php endif; ?>
                    <?php endforeach; ?>
                </div>

                <!-- Mobile: Vertical Stack with Show More -->
                <div class="lg:hidden space-y-2" id="mobile-variants-container">
                    <?php 
                    $variant_count = count($group_variants);
                    $show_more_btn = $variant_count > 3;
                    foreach($group_variants as $idx => $v):
                        $v_is_current = ($v['id'] == $product_id);
                        $v_pct   = (int)($v['condition_percent'] ?? 100);
                        $v_is_new  = $v['condition_type'] == 'new';
                        $v_stock   = (int)($v['stock'] ?? 0);
                        $v_sold    = ($v_stock <= 0);
                        $v_imgs  = json_decode($v['images'], true);
                        $v_thumb = !empty($v_imgs) ? $v_imgs[0] : 'assets/images/no-image.png';

                        if ($v_is_new) { $v_grade = 'NEW'; $v_grade_bg = 'bg-emerald-500'; $v_grade_label = 'ของใหม่'; }
                        elseif ($v_pct>=90) { $v_grade = 'A'; $v_grade_bg = 'bg-emerald-500'; $v_grade_label = 'เกรด A'; }
                        elseif ($v_pct>=75) { $v_grade = 'B'; $v_grade_bg = 'bg-amber-500'; $v_grade_label = 'เกรด B'; }
                        elseif ($v_pct>=60) { $v_grade = 'C'; $v_grade_bg = 'bg-orange-500'; $v_grade_label = 'เกรด C'; }
                        else               { $v_grade = 'D'; $v_grade_bg = 'bg-red-500'; $v_grade_label = 'เกรด D'; }

                        $hidden_class = ($idx >= 3 && $show_more_btn) ? 'mobile-variant-hidden hidden' : '';
                        $cls = 'variant-card w-full' . ($v_is_current?' is-current':'') . ($v_sold?' is-sold':'');
                    ?>
                    
                    <?php if($v_is_current): ?>
                    <div class="<?php echo $cls; ?> <?php echo $hidden_class; ?>">
                    <?php elseif($v_sold): ?>
                    <div class="<?php echo $cls; ?> <?php echo $hidden_class; ?>" title="สินค้าหมด">
                    <?php else: ?>
                    <a href="product-detail.php?id=<?php echo $v['id']; ?>" class="<?php echo $cls; ?> <?php echo $hidden_class; ?>">
                    <?php endif; ?>

                        <div class="variant-card-thumb">
                            <img src="<?php echo $v_thumb; ?>" onerror="this.src='assets/images/no-image.png'" alt="">
                            <?php if($v_sold): ?>
                            <div class="absolute inset-0 bg-black/60 flex items-center justify-center rounded-[10px]">
                                <span class="text-white text-[9px] font-bold">หมด</span>
                            </div>
                            <?php endif; ?>
                        </div>

                        <div class="flex-1 min-w-0">
                            <div class="flex items-center gap-1.5 mb-1">
                                <span class="text-[9px] font-black text-white <?php echo $v_grade_bg; ?> px-1.5 py-0.5 rounded"><?php echo $v_grade; ?></span>
                                <span class="text-[10px] font-medium text-gray-500"><?php echo $v_grade_label; ?></span>
                                <?php if(!$v_is_new): ?>
                                <span class="text-[10px] text-gray-400"><?php echo $v_pct; ?>%</span>
                                <?php endif; ?>
                            </div>
                            <p class="text-sm font-black text-gray-900 leading-tight">
                                ฿<?php echo number_format($v['price']); ?>
                            </p>
                            <?php if($v_sold): ?>
                                <p class="text-[9px] text-gray-400 mt-0.5">หมดสต็อก</p>
                            <?php elseif($v_stock <= 3): ?>
                                <p class="text-[9px] text-amber-600 mt-0.5">เหลือ <?php echo $v_stock; ?> ชิ้น</p>
                            <?php else: ?>
                                <p class="text-[9px] text-emerald-600 mt-0.5">มีสินค้า</p>
                            <?php endif; ?>
                        </div>

                        <div class="variant-radio">
                            <div class="variant-radio-dot"></div>
                        </div>

                    <?php if($v_is_current): ?>
                    </div>
                    <?php elseif($v_sold): ?>
                    </div>
                    <?php else: ?>
                    </a>
                    <?php endif; ?>
                    <?php endforeach; ?>
                    
                    <?php if($show_more_btn): ?>
                    <button type="button" onclick="toggleMobileVariants(this)" 
                            class="w-full py-2.5 text-center text-xs font-bold text-[#e60000] bg-red-50 hover:bg-red-100 rounded-xl transition-all flex items-center justify-center gap-1" 
                            id="show-more-variants-btn">
                        <span class="material-symbols-outlined text-sm">add</span>
                        <span>ดูเพิ่มอีก <?php echo $variant_count - 3; ?> ตัวเลือก</span>
                    </button>
                    <?php endif; ?>
                </div>
            </div>
            <?php endif; ?>

            <div class="bg-white rounded-[24px] shadow-[0_2px_16px_rgba(0,0,0,0.04)] overflow-hidden">
                <button onclick="toggleAccordion('qc')" class="w-full flex items-center justify-between p-5 md:p-6 text-left">
                    <div class="flex items-center gap-2.5">
                        <span class="material-symbols-outlined text-[#e60000]">analytics</span>
                        <div>
                            <p class="text-sm font-black uppercase tracking-tight text-gray-900">ผลการตรวจสภาพ (QC Report)</p>
                            <p class="text-[10px] text-gray-400 font-mono mt-0.5">ID: GP-<?php echo $product['id']; ?>-QC</p>
                        </div>
                    </div>
                    <div class="flex items-center gap-2 shrink-0">
                        <span class="text-sm font-black" style="color:<?php echo $qc_grade_color; ?>"><?php echo $qc_grade; ?></span>
                        <span class="material-symbols-outlined text-gray-300 accordion-chevron open rotated" id="qc-chevron">expand_more</span>
                    </div>
                </button>
                <div class="accordion-body open" id="qc-body">
                    <div class="px-5 pb-5 md:px-6 md:pb-6 space-y-4">
                        <?php if($product['condition_type']!='new'): ?>
                        <div class="flex items-center gap-4 p-4 rounded-2xl" style="background:<?php echo $qc_grade_color; ?>10">
                            <div class="text-center shrink-0 w-16">
                                <p class="text-[10px] font-bold text-gray-400 uppercase tracking-wider mb-0.5">เกรด</p>
                                <span class="text-4xl font-black" style="color:<?php echo $qc_grade_color; ?>"><?php echo $qc_grade; ?></span>
                            </div>
                            <div class="flex-1">
                                <div class="flex justify-between text-xs font-bold mb-2">
                                    <span class="text-gray-500">สภาพโดยรวม</span>
                                    <span style="color:<?php echo $qc_grade_color; ?>"><?php echo $pct; ?>%</span>
                                </div>
                                <div class="qc-bar-track">
                                    <div class="qc-bar-fill" style="width:<?php echo $pct; ?>%;background:<?php echo $qc_grade_color; ?>"></div>
                                </div>
                                <p class="text-[10px] text-gray-400 mt-1.5">
                                    <?php echo $pct>=90?'สภาพดีมาก เหมือนใหม่':($pct>=75?'สภาพดี มีรอยใช้งานเล็กน้อย':'มีรอยใช้งาน ดูรูปประกอบ'); ?>
                                </p>
                            </div>
                        </div>
                        <?php endif; ?>

                        <div class="grid grid-cols-3 gap-2">
                            <?php
                            $qc_items = [
                                ['สภาพภายนอก', $qc_exterior, 'check_circle', '#10b981'],
                                ['รอย/ตำหนิ', $qc_defect, $qc_defect_icon, $qc_defect_ok?'#10b981':'#f59e0b'],
                                ['การใช้งาน', $qc_function, ($product['condition_type']=='new'||$pct>=80)?'check_circle':'info', ($product['condition_type']=='new'||$pct>=80)?'#10b981':'#f59e0b'],
                            ];
                            foreach($qc_items as [$lbl,$val,$ico,$col]):
                            ?>
                            <div class="bg-gray-50 p-3 rounded-2xl">
                                <p class="text-[9px] text-gray-400 uppercase font-bold tracking-widest mb-2"><?php echo $lbl; ?></p>
                                <p class="text-xs font-bold text-gray-800 leading-snug"><?php echo $val; ?></p>
                                <span class="material-symbols-outlined mt-2 text-base block" style="color:<?php echo $col; ?>"><?php echo $ico; ?></span>
                            </div>
                            <?php endforeach; ?>
                        </div>

                        <p class="text-[11px] text-gray-400 leading-relaxed flex items-start gap-2 pt-5 border-t border-gray-100">
                            <span class="material-symbols-outlined text-[#e60000] text-sm shrink-0 ">info</span>
                            สินค้าผ่านการตรวจสอบโดยผู้เชี่ยวชาญ GP.Parts แล้ว สภาพซีลยาง การทำงาน และจุดยึดต่างๆ อยู่ในเกณฑ์มาตรฐาน
                        </p>
                    </div>
                </div>
            </div>

            <div class="bg-white rounded-[24px] shadow-[0_2px_16px_rgba(0,0,0,0.04)] overflow-hidden">
                <button onclick="toggleAccordion('escrow')" class="w-full flex items-center justify-between p-5 md:p-6 text-left">
                    <div class="flex items-center gap-2.5">
                        <span class="material-symbols-outlined text-[#e60000]">shield_with_heart</span>
                        <div>
                            <p class="text-sm font-black uppercase tracking-tight text-gray-900">ระบบคุ้มครองผู้ซื้อ</p>
                            <p class="text-[10px] text-gray-400 mt-0.5">GP Escrow · คืนเงิน 100% หากไม่ตรงปก</p>
                        </div>
                    </div>
                    <span class="material-symbols-outlined text-gray-300 accordion-chevron open rotated" id="escrow-chevron">expand_more</span>
                </button>
                <div class="accordion-body open" id="escrow-body">
                    <div class="px-5 pb-5 md:px-6 md:pb-6">
                        <div class="relative">
                            <div class="absolute top-5 left-[10%] right-[10%] h-0.5 bg-gradient-to-r from-gray-100 via-gray-200 to-gray-100"></div>
                            <div class="grid grid-cols-4 gap-2 relative">
                                <?php foreach([
                                    ['payments','ชำระเงิน','เงินอยู่ที่ GP',true,'#e60000'],
                                    ['local_shipping','ส่งเข้าคลัง','ผู้ขายส่งของ',false,'#94a3b8'],
                                    ['biotech','QC ตรวจสภาพ','Verify โดย GP',false,'#94a3b8'],
                                    ['package_2','ส่งถึงมือ','รับของ > ปล่อยเงิน',false,'#94a3b8'],
                                ] as [$ico,$lbl,$sub,$act,$col]): ?>
                                <div class="flex flex-col items-center text-center gap-2">
                                    <div class="w-10 h-10 rounded-full flex items-center justify-center border-4 border-white shadow-md" style="background:<?php echo $act?'#e60000':'#f1f5f9'; ?>">
                                        <span class="material-symbols-outlined text-lg" style="color:<?php echo $act?'#fff':'#94a3b8'; ?>"><?php echo $ico; ?></span>
                                    </div>
                                    <div>
                                        <p class="text-[10px] font-bold <?php echo $act?'text-gray-800':'text-gray-400'; ?> leading-tight"><?php echo $lbl; ?></p>
                                        <p class="text-[9px] text-gray-400 mt-0.5 leading-tight"><?php echo $sub; ?></p>
                                    </div>
                                </div>
                                <?php endforeach; ?>
                            </div>
                        </div>
                    </div>
                </div>
            </div>
        </div>

        <!-- Mobile Only: Seller & Reviews Section -->
        <div class="lg:hidden space-y-3 mt-4">
            <!-- Mobile: Seller Info Card -->
            <div class="bg-white rounded-[20px] p-4 shadow-[0_2px_12px_rgba(0,0,0,0.04)]">
                <div class="flex items-center justify-between">
                    <div class="flex items-center gap-3">
                        <?php if(!empty($product['seller_avatar'])): ?>
                        <img src="<?php echo htmlspecialchars($product['seller_avatar']); ?>"
                             class="w-10 h-10 rounded-full border-2 border-red-100 object-cover"
                             onerror="this.src='assets/images/no-image.png'">
                        <?php else: ?>
                        <img src="assets/images/no-image.png"
                             class="w-10 h-10 rounded-full border-2 border-red-100 object-cover">
                        <?php endif; ?>
                        <div>
                            <p class="text-sm font-bold text-gray-900"><?php echo htmlspecialchars($seller_display_name); ?></p>
                            <div class="flex items-center gap-1.5 mt-0.5">
                                <?php if($product['seller_is_verified']): ?>
                                <p class="text-[9px] text-gray-400 flex items-center gap-0.5">
                                    <span class="material-symbols-outlined text-[10px] text-emerald-500">verified</span> Verified
                                </p>
                                <?php endif; ?>
                                <?php if($seller_rating > 0): ?>
                                <span class="text-gray-200">·</span>
                                <div class="flex items-center gap-0.5">
                                    <span class="material-symbols-outlined text-[11px] text-amber-400" style="font-variation-settings:'FILL' 1">star</span>
                                    <span class="text-[10px] font-black text-gray-700"><?php echo number_format($seller_rating,1); ?></span>
                                    <span class="text-[9px] text-gray-400">(<?php echo $seller_review_count; ?>)</span>
                                </div>
                                <?php endif; ?>
                            </div>
                        </div>
                    </div>
                    <a href="seller.php?id=<?php echo $product['seller_user_id']; ?>"
                       class="text-[9px] font-bold text-[#e60000] border border-[#e60000]/20 px-3 py-1.5 rounded-full hover:bg-[#e60000] hover:text-white transition-all">ดูร้าน</a>
                </div>
            </div>

            <!-- Mobile: Review Slider -->
            <?php if(!empty($slider_reviews)): ?>
            <div class="bg-white rounded-[20px] p-4 shadow-[0_2px_12px_rgba(0,0,0,0.04)]">
                <div class="flex items-center justify-between mb-3">
                    <h4 class="text-xs font-black text-gray-900 flex items-center gap-1.5">
                        <span class="material-symbols-outlined text-amber-400 text-base" style="font-variation-settings:'FILL' 1">star</span> 
                        รีวิวจากผู้ซื้อ
                    </h4>
                    <div class="flex items-center gap-2">
                        <?php if(count($slider_reviews) > 1): ?>
                        <div class="flex items-center gap-1">
                            <button type="button" onclick="slideReviewMobile('prev')" class="w-6 h-6 rounded-full bg-gray-100 hover:bg-[#e60000] hover:text-white text-gray-500 flex items-center justify-center transition-all border-none cursor-pointer">
                                <span class="material-symbols-outlined text-xs">chevron_left</span>
                            </button>
                            <button type="button" onclick="slideReviewMobile('next')" class="w-6 h-6 rounded-full bg-gray-100 hover:bg-[#e60000] hover:text-white text-gray-500 flex items-center justify-center transition-all border-none cursor-pointer">
                                <span class="material-symbols-outlined text-xs">chevron_right</span>
                            </button>
                        </div>
                        <?php endif; ?>
                        <a href="seller.php?id=<?php echo $seller_id_for_review; ?>#reviews" class="text-[9px] text-gray-400 hover:text-[#e60000]">ทั้งหมด</a>
                    </div>
                </div>
                
                <div id="review-slider-mobile" class="flex overflow-x-auto gap-2.5 pb-1 no-scrollbar snap-x snap-mandatory scroll-smooth">
                    <?php foreach($slider_reviews as $s_rev):
                        $s_mask = mb_substr($s_rev['buyer_name'] ?? 'ผู้ซื้อ', 0, 2, 'UTF-8') . '***';
                    ?>
                    <div class="review-slide-mobile shrink-0 w-[85%] bg-gray-50 rounded-[16px] p-3 snap-center border border-gray-100">
                        <div class="flex items-center gap-2 mb-1.5">
                            <div class="w-7 h-7 rounded-full bg-gray-200 overflow-hidden shrink-0">
                                <img src="<?= !empty($s_rev['buyer_avatar']) ? $s_rev['buyer_avatar'] : 'assets/images/no-image.png' ?>" 
                                     class="w-full h-full object-cover"
                                     onerror="this.src='assets/images/no-image.png'">
                            </div>
                            <div class="flex-1 min-w-0">
                                <p class="text-[10px] font-bold text-gray-800 truncate"><?= htmlspecialchars($s_mask) ?></p>
                                <div class="flex items-center gap-0.5">
                                    <?php for($i=1; $i<=5; $i++): ?><span class="material-symbols-outlined text-[9px] <?= $i<=$s_rev['rating']?'text-amber-400':'text-gray-300' ?>" style="font-variation-settings:'FILL' <?= $i<=$s_rev['rating']?1:0 ?>">star</span><?php endfor; ?>
                                </div>
                            </div>
                        </div>
                        <p class="text-[10px] text-gray-600 line-clamp-2 leading-relaxed"><?= htmlspecialchars($s_rev['comment'] ?: 'ให้คะแนนเฉยๆ') ?></p>
                    </div>
                    <?php endforeach; ?>
                </div>
            </div>
            <?php endif; ?>

            <!-- Mobile: Related Products -->
            <?php if(!empty($related)): ?>
            <div class="bg-white rounded-[20px] overflow-hidden shadow-[0_2px_12px_rgba(0,0,0,0.04)]">
                <div class="px-4 py-3 border-b border-gray-50">
                    <h3 class="text-xs font-black uppercase tracking-wider text-gray-700">สินค้าอื่นๆ ที่น่าสนใจ</h3>
                </div>
                <div class="p-3">
                    <?php foreach($related as $r):
                        $r_imgs=json_decode($r['images'],true); $r_thumb=!empty($r_imgs)?$r_imgs[0]:'assets/images/no-image.png';
                        $r_cond=$r['condition_type']=='new'?'ของใหม่':'มือสอง '.($r['condition_percent']??'').'%';
                    ?>
                    <a href="product-detail.php?id=<?php echo $r['id']; ?>" class="flex items-center gap-3 p-2 rounded-xl hover:bg-gray-50 transition-all group">
                        <div class="w-11 h-11 rounded-lg bg-gray-100 overflow-hidden shrink-0"><img src="<?php echo $r_thumb; ?>" class="w-full h-full object-cover" onerror="this.src='assets/images/no-image.png'"></div>
                        <div class="flex-1 min-w-0">
                            <p class="text-xs font-bold text-gray-800 truncate group-hover:text-[#e60000] transition-colors"><?php echo htmlspecialchars($r['name']); ?></p>
                            <div class="flex items-center justify-between mt-0.5">
                                <span class="text-[9px] text-gray-400"><?php echo $r_cond; ?></span>
                                <span class="text-xs font-black text-[#e60000]">฿<?php echo number_format($r['price']); ?></span>
                            </div>
                        </div>
                    </a>
                    <?php endforeach; ?>
                </div>
            </div>
            <?php endif; ?>
        </div>

        <div class="hidden lg:block lg:col-span-5">
            <div class="sticky top-24 space-y-4">

                <div class="flex items-start justify-between gap-4">
                    <div class="space-y-2.5">
                        <div class="flex items-center gap-2 flex-wrap">
                            <?php if($product['condition_type']=='new'): ?>
                            <span class="bg-emerald-100 text-emerald-700 text-[10px] font-black uppercase px-3 py-1 rounded-full border border-emerald-200">ของใหม่ (New)</span>
                            <?php else: ?>
                            <span class="bg-amber-100 text-amber-700 text-[10px] font-black uppercase px-3 py-1 rounded-full border border-amber-200">มือสอง · <?php echo $pct; ?>%</span>
                            <?php endif; ?>
                            <span class="bg-gray-100 text-gray-500 text-[10px] font-bold uppercase px-3 py-1 rounded-full border border-gray-200"><?php echo htmlspecialchars($product['brand_name']); ?></span>
                            <span class="bg-red-50 text-red-600 text-[10px] font-bold px-3 py-1 rounded-full border border-red-100 flex items-center gap-1" id="view-badge">
                                <span class="material-symbols-outlined text-xs">visibility</span>
                                <span id="view-count-display"><?php echo number_format($product['view_count'] ?? 0); ?></span>
                            </span>
                        </div>
                        <h1 class="text-2xl font-black tracking-tight leading-tight text-gray-900" style="margin-top:20px !important;"><?php echo htmlspecialchars($product['name']); ?></h1>
                        <?php if(!empty($product['description'])): ?>
                        <p class="text-gray-500 text-sm leading-relaxed"><?php echo nl2br(htmlspecialchars($product['description'])); ?></p>
                        <?php endif; ?>
                    </div>

                    <div class="flex items-center gap-2 shrink-0">
                        <button onclick="toggleFavorite(this)" class="w-10 h-10 <?= $is_favorited ? 'bg-red-50 text-[#e60000]' : 'bg-gray-100 text-gray-400' ?> hover:bg-red-50 rounded-full flex items-center justify-center transition-all hover:text-[#e60000] border-none" title="บันทึกสินค้า">
                            <span class="material-symbols-outlined text-[20px]" style="font-variation-settings:'FILL' <?= $is_favorited ? '1' : '0' ?>;"><?= $is_favorited ? 'favorite' : 'favorite_border' ?></span>
                        </button>
                        <button onclick="shareProduct()" class="w-10 h-10 bg-gray-100 hover:bg-gray-200 rounded-full flex items-center justify-center transition-all text-gray-500 border-none" title="แชร์">
                            <span class="material-symbols-outlined text-[20px]">share</span>
                        </button>
                    </div>
                </div>

                <div class="bg-white rounded-[24px] p-6 shadow-[0_2px_16px_rgba(0,0,0,0.04)]">
                    <div class="flex items-end justify-between mb-5">
                        <div>
                            <p class="text-[10px] font-bold text-gray-400 uppercase tracking-widest mb-1">ราคาขาย</p>
                            <div class="flex items-baseline gap-2">
                                <span class="text-4xl font-black text-gray-900 tracking-tight">฿<?php echo number_format($product['price']); ?></span>
                                <?php if($discount_pct>0): ?>
                                <span class="bg-[#e60000] text-white text-xs font-black px-2 py-0.5 rounded-full">-<?php echo $discount_pct; ?>%</span>
                                <?php endif; ?>
                            </div>
                            <?php if(!empty($product['original_price'])&&$product['original_price']>$product['price']): ?>
                            <p class="text-sm text-gray-400 line-through mt-0.5">฿<?php echo number_format($product['original_price']); ?></p>
                            <?php endif; ?>
                        </div>
                        <?php if($product['stock'] > 0): ?>
                        <span class="text-[10px] font-bold text-emerald-600 bg-emerald-50 border border-emerald-100 px-3 py-1.5 rounded-full flex items-center gap-1">
                            <span class="material-symbols-outlined text-sm">check_circle</span> 
                            มีสินค้า <?php echo $product['stock']; ?> ชิ้น
                        </span>
                        <?php else: ?>
                        <span class="text-[10px] font-bold text-red-600 bg-red-50 border border-red-100 px-3 py-1.5 rounded-full flex items-center gap-1">
                            <span class="material-symbols-outlined text-sm">cancel</span> หมดสต็อก
                        </span>
                        <?php endif; ?>
                    </div>

                    <div class="space-y-2.5">
                        <?php if($product['stock'] > 0): ?>
                        <form action="cart.php" method="POST">
                            <input type="hidden" name="product_id" value="<?php echo $product['id']; ?>">
                            <input type="hidden" name="action" value="add">
                            <button type="submit" class="w-full bg-[#e60000] hover:bg-red-700 active:scale-[.98] text-white font-black uppercase tracking-tight py-4 rounded-full flex items-center justify-center gap-2.5 transition-all shadow-lg shadow-red-500/20">
                                <span class="material-symbols-outlined">add_shopping_cart</span>
                                เพิ่มลงตะกร้า (Secure)
                            </button>
                        </form>
                        <?php else: ?>
                        <button disabled class="w-full bg-gray-200 text-gray-400 font-black uppercase tracking-tight py-4 rounded-full flex items-center justify-center gap-2.5 cursor-not-allowed">
                            <span class="material-symbols-outlined">remove_shopping_cart</span>
                            สินค้าหมด
                        </button>
                        <?php endif; ?>
                        <button onclick="openChatModal()" class="w-full bg-gray-50 hover:bg-gray-100 text-gray-700 border border-gray-200 font-bold py-3.5 rounded-full flex items-center justify-center gap-2 transition-all text-sm">
                            <span class="material-symbols-outlined text-gray-400">chat_bubble</span> สอบถามสินค้า
                        </button>
                    </div>

                    <div class="mt-4 p-3.5 bg-red-50 border border-red-100 rounded-2xl flex gap-2.5" style="    align-items: center;">
                        <span class="material-symbols-outlined text-[#e60000] text-base shrink-0 mt-0.5">gpp_maybe</span>
                        <p class="text-[10px] text-gray-500 leading-relaxed">
                            ชำระผ่านระบบ GP.Parts เท่านั้น รับประกัน <strong class="text-[#e60000]">คืนเงิน 100%</strong> หากสินค้าไม่ตรงปก ห้ามโอนส่วนตัว
                        </p>
                    </div>
                </div>

                <div class="bg-white rounded-[24px] overflow-hidden shadow-[0_2px_16px_rgba(0,0,0,0.04)]">
                    <div class="px-5 py-3.5 border-b border-gray-50 flex items-center gap-2">
                        <span class="material-symbols-outlined text-base text-gray-400">info</span>
                        <h4 class="text-xs font-black uppercase tracking-wider text-gray-700">ข้อมูลจำเพาะ</h4>
                    </div>
                    <div class="divide-y divide-gray-50">
                        <?php foreach([
                            ['รุ่นรถที่รองรับ', htmlspecialchars($models_text)],
                            ['แบรนด์', htmlspecialchars($product['brand_name'])],
                            ['สภาพสินค้า', $product['condition_type']=='new'?'ของใหม่ (New)':'มือสอง (Used) '.$pct.'%'],
                            ['หมวดหมู่', htmlspecialchars($product['category_name'])],
                            ['รหัสสินค้า', 'GP-'.str_pad($product['id'],6,'0',STR_PAD_LEFT)],
                        ] as [$lbl,$val]): ?>
                        <div class="px-5 py-3 flex justify-between items-center">
                            <span class="text-xs text-gray-400"><?php echo $lbl; ?></span>
                            <span class="text-xs font-bold text-gray-800 text-right max-w-[60%] leading-snug"><?php echo $val; ?></span>
                        </div>
                        <?php endforeach; ?>
                    </div>
                </div>

                <div class="bg-white rounded-[24px] p-4 shadow-[0_2px_16px_rgba(0,0,0,0.04)]">
                    <div class="flex items-center justify-between">
                        <div class="flex items-center gap-3">
                            <?php if(!empty($product['seller_avatar'])): ?>
                            <img src="<?php echo htmlspecialchars($product['seller_avatar']); ?>"
                                 class="w-11 h-11 rounded-full border-2 border-red-100 object-cover"
                                 onerror="this.src='assets/images/no-image.png'">
                            <?php else: ?>
                            <img src="assets/images/no-image.png"
                                 class="w-11 h-11 rounded-full border-2 border-red-100 object-cover">
                            <?php endif; ?>
                            <div>
                                <p class="text-sm font-bold text-gray-900"><?php echo htmlspecialchars($seller_display_name); ?></p>
                                <div class="flex items-center gap-1.5 mt-0.5">
                                    <?php if($product['seller_is_verified']): ?>
                                    <p class="text-[10px] text-gray-400 flex items-center gap-1">
                                        <span class="material-symbols-outlined text-[11px] text-emerald-500">verified</span> Verified Seller
                                    </p>
                                    <?php endif; ?>
                                    <?php if($seller_rating > 0): ?>
                                    <span class="text-gray-200">·</span>
                                    <div class="flex items-center gap-0.5">
                                        <span class="material-symbols-outlined text-[12px] text-amber-400" style="font-variation-settings:'FILL' 1">star</span>
                                        <span class="text-[10px] font-black text-gray-700"><?php echo number_format($seller_rating,1); ?></span>
                                        <span class="text-[10px] text-gray-400">(<?php echo $seller_review_count; ?>)</span>
                                    </div>
                                    <?php endif; ?>
                                </div>
                            </div>
                        </div>
                        <a href="seller.php?id=<?php echo $product['seller_user_id']; ?>#reviews"
                           class="text-[10px] font-bold text-[#e60000] border border-[#e60000]/20 px-3.5 py-2 rounded-full hover:bg-[#e60000] hover:text-white transition-all">ดูร้านค้า</a>
                    </div>
                </div>

                <div class="bg-white rounded-[24px] p-5 shadow-[0_2px_16px_rgba(0,0,0,0.04)] overflow-hidden mt-4">
                    <div class="flex items-center justify-between mb-4">
                        <h4 class="text-sm font-black text-gray-900 flex items-center gap-1.5"><span class="material-symbols-outlined text-amber-400 text-lg" style="font-variation-settings:'FILL' 1">star</span> รีวิวล่าสุดจากร้านนี้</h4>
                        <div class="flex items-center gap-2">
                            <?php if(!empty($slider_reviews) && count($slider_reviews) > 1): ?>
                            <div class="flex items-center gap-1">
                                <button type="button" onclick="slideReview('prev')" class="w-7 h-7 rounded-full bg-gray-100 hover:bg-[#e60000] hover:text-white text-gray-500 flex items-center justify-center transition-all border-none cursor-pointer">
                                    <span class="material-symbols-outlined text-sm">chevron_left</span>
                                </button>
                                <button type="button" onclick="slideReview('next')" class="w-7 h-7 rounded-full bg-gray-100 hover:bg-[#e60000] hover:text-white text-gray-500 flex items-center justify-center transition-all border-none cursor-pointer">
                                    <span class="material-symbols-outlined text-sm">chevron_right</span>
                                </button>
                            </div>
                            <?php endif; ?>
                            <a href="seller.php?id=<?php echo $seller_id_for_review; ?>#reviews" class="text-[10px] text-gray-400 hover:text-[#e60000]">ดูทั้งหมด</a>
                        </div>
                    </div>
                    
                    <?php if(!empty($slider_reviews)): ?>
                    <div id="review-slider" class="flex overflow-x-auto gap-3 pb-2 no-scrollbar snap-x snap-mandatory scroll-smooth">
                        <?php foreach($slider_reviews as $s_rev):
                            $s_mask = mb_substr($s_rev['buyer_name'] ?? 'ผู้ซื้อ', 0, 2, 'UTF-8') . '***';
                        ?>
                        <div class="review-slide shrink-0 w-[85%] sm:w-[260px] bg-gray-50 rounded-[20px] p-4 snap-center border border-gray-100">
                            <div class="flex items-center gap-2 mb-2">
                                <div class="w-8 h-8 rounded-full bg-gray-200 overflow-hidden shrink-0">
                                    <img src="<?= !empty($s_rev['buyer_avatar']) ? $s_rev['buyer_avatar'] : 'assets/images/no-image.png' ?>" 
                                         class="w-full h-full object-cover"
                                         onerror="this.src='assets/images/no-image.png'">
                                </div>
                                <div class="flex-1 min-w-0">
                                    <p class="text-xs font-bold text-gray-800 truncate"><?= htmlspecialchars($s_mask) ?></p>
                                    <div class="flex items-center gap-0.5">
                                        <?php for($i=1; $i<=5; $i++): ?><span class="material-symbols-outlined text-[10px] <?= $i<=$s_rev['rating']?'text-amber-400':'text-gray-300' ?>" style="font-variation-settings:'FILL' <?= $i<=$s_rev['rating']?1:0 ?>">star</span><?php endfor; ?>
                                    </div>
                                </div>
                            </div>
                            <p class="text-[11px] text-gray-600 line-clamp-2 leading-relaxed"><?= htmlspecialchars($s_rev['comment'] ?: 'ให้คะแนนเฉยๆ') ?></p>
                        </div>
                        <?php endforeach; ?>
                    </div>
                    <?php else: ?>
                    <div class="bg-gray-50 rounded-[20px] p-6 text-center border border-gray-100">
                        <span class="material-symbols-outlined text-3xl text-gray-300 mb-2">star_half</span>
                        <p class="text-xs font-bold text-gray-500">ร้านนี้ยังไม่มีรีวิว</p>
                        <p class="text-[10px] text-gray-400 mt-1">เป็นคนแรกที่รีวิวสินค้าร้านนี้สิครับ</p>
                    </div>
                    <?php endif; ?>
                </div>

                <?php if(!empty($related)): ?>
                <div class="bg-white rounded-[24px] overflow-hidden shadow-[0_2px_16px_rgba(0,0,0,0.04)] mt-4">
                    <div class="px-5 py-3.5 border-b border-gray-50">
                        <h3 class="text-xs font-black uppercase tracking-wider text-gray-700">สินค้าอื่นๆ ที่น่าสนใจ</h3>
                    </div>
                    <div class="p-3">
                        <?php foreach($related as $r):
                            $r_imgs=json_decode($r['images'],true); $r_thumb=!empty($r_imgs)?$r_imgs[0]:'assets/images/no-image.png';
                            $r_cond=$r['condition_type']=='new'?'ของใหม่':'มือสอง '.($r['condition_percent']??'').'%';
                        ?>
                        <a href="product-detail.php?id=<?php echo $r['id']; ?>" class="flex items-center gap-3 p-2.5 rounded-2xl hover:bg-gray-50 transition-all group">
                            <div class="w-12 h-12 rounded-xl bg-gray-100 overflow-hidden shrink-0"><img src="<?php echo $r_thumb; ?>" class="w-full h-full object-cover group-hover:scale-105 transition-transform" onerror="this.src='assets/images/no-image.png'"></div>
                            <div class="flex-1 min-w-0">
                                <p class="text-xs font-bold text-gray-800 truncate group-hover:text-[#e60000] transition-colors"><?php echo htmlspecialchars($r['name']); ?></p>
                                <div class="flex items-center justify-between mt-0.5">
                                    <span class="text-[10px] text-gray-400"><?php echo $r_cond; ?></span>
                                    <span class="text-xs font-black text-[#e60000]">฿<?php echo number_format($r['price']); ?></span>
                                </div>
                            </div>
                        </a>
                        <?php endforeach; ?>
                    </div>
                </div>
                <?php endif; ?>

            </div>
        </div>

        <div class="lg:hidden order-first space-y-3" id="mobile-info">
            <div class="flex items-start justify-between gap-3">
                <div class="space-y-1.5">
                    <div class="flex items-center gap-2 flex-wrap" style="margin-bottom:20px !important;">
                        <?php if($product['condition_type']=='new'): ?>
                        <span class="bg-emerald-100 text-emerald-700 text-[10px] font-black uppercase px-2.5 py-1 rounded-full border border-emerald-200">ของใหม่</span>
                        <?php else: ?>
                        <span class="bg-amber-100 text-amber-700 text-[10px] font-black uppercase px-2.5 py-1 rounded-full border border-amber-200">มือสอง · <?php echo $pct; ?>%</span>
                        <?php endif; ?>
                        <span class="bg-gray-100 text-gray-500 text-[10px] font-bold uppercase px-2.5 py-1 rounded-full"><?php echo htmlspecialchars($product['brand_name']); ?></span>
                        <span class="bg-blue-50 text-blue-600 text-[10px] font-bold px-2.5 py-1 rounded-full border border-blue-100 flex items-center gap-1" id="view-badge-mobile">
                            <span class="material-symbols-outlined text-xs">visibility</span>
                            <span id="view-count-display-mobile"><?php echo number_format($product['view_count'] ?? 0); ?></span>
                        </span>
                    </div>
                    <h1 class="text-xl font-black tracking-tight leading-tight text-gray-900 mt-4"><?php echo htmlspecialchars($product['name']); ?></h1>
                </div>
                <div class="flex gap-1 shrink-0 pt-1">
                    <button onclick="toggleFavorite(this)" class="w-9 h-9 <?= $is_favorited ? 'bg-red-50 text-[#e60000]' : 'bg-gray-100 text-gray-400' ?> hover:bg-red-50 rounded-full flex items-center justify-center transition-all border-none">
                        <span class="material-symbols-outlined text-[18px]" style="font-variation-settings:'FILL' <?= $is_favorited ? '1' : '0' ?>;"><?= $is_favorited ? 'favorite' : 'favorite_border' ?></span>
                    </button>
                    <button onclick="shareProduct()" class="w-9 h-9 bg-gray-100 rounded-full flex items-center justify-center text-gray-500 border-none"><span class="material-symbols-outlined text-[18px]">share</span></button>
                </div>
            </div>
            
            <div class="flex items-center gap-3">
                <div>
                    <div class="flex items-baseline gap-2">
                        <span class="text-2xl font-black text-gray-900">฿<?php echo number_format($product['price']); ?></span>
                        <?php if($discount_pct>0): ?>
                        <span class="bg-[#e60000] text-white text-[10px] font-black px-2 py-0.5 rounded-full">-<?php echo $discount_pct; ?>%</span>
                        <?php endif; ?>
                    </div>
                    <?php if(!empty($product['original_price'])&&$product['original_price']>$product['price']): ?>
                    <p class="text-xs text-gray-400 line-through">฿<?php echo number_format($product['original_price']); ?></p>
                    <?php endif; ?>
                </div>
                <span class="text-[10px] font-bold text-emerald-600 bg-emerald-50 px-2.5 py-1 rounded-full flex items-center gap-1 border border-emerald-100 ml-auto">
                    <span class="material-symbols-outlined text-sm">check_circle</span> พร้อมส่ง
                </span>
            </div>
            
            <!-- Mobile Specs (Collapsible) -->
            <div class="bg-white rounded-[16px] overflow-hidden shadow-sm border border-gray-100 mt-2">
                <button onclick="this.nextElementSibling.classList.toggle('hidden'); this.querySelector('.chevron-icon').classList.toggle('rotate-180');" class="w-full px-4 py-3 flex items-center justify-between bg-gray-50 border-none cursor-pointer">
                    <span class="text-xs font-bold text-gray-700 flex items-center gap-2">
                        <span class="material-symbols-outlined text-sm text-gray-400">info</span>
                        ข้อมูลจำเพาะ
                    </span>
                    <span class="material-symbols-outlined text-sm text-gray-400 chevron-icon transition-transform">expand_more</span>
                </button>
                <div class="hidden divide-y divide-gray-50">
                    <?php foreach([
                        ['รุ่นรถที่รองรับ', htmlspecialchars($models_text)],
                        ['แบรนด์', htmlspecialchars($product['brand_name'])],
                        ['สภาพสินค้า', $product['condition_type']=='new'?'ของใหม่':'มือสอง '.$pct.'%'],
                        ['หมวดหมู่', htmlspecialchars($product['category_name'])],
                    ] as [$lbl,$val]): ?>
                    <div class="px-4 py-2.5 flex justify-between items-center">
                        <span class="text-[11px] text-gray-400"><?php echo $lbl; ?></span>
                        <span class="text-[11px] font-bold text-gray-700 text-right max-w-[55%] leading-snug"><?php echo $val; ?></span>
                    </div>
                    <?php endforeach; ?>
                </div>
            </div>
        </div>
    </div><?php if($seller_review_count > 0 || !empty($reviews)): ?>
    <div class="mt-8 pt-8 border-t border-gray-100" id="seller-reviews">

        <div class="flex items-center justify-between mb-6">
            <div>
                <h2 class="text-xl font-black text-gray-900 flex items-center gap-2">
                    <span class="material-symbols-outlined text-amber-400 text-2xl" style="font-variation-settings:'FILL' 1">star</span>
                    รีวิวจากผู้ซื้อร้านนี้
                </h2>
                <p class="text-xs text-gray-400 mt-1 flex items-center gap-1">
                    <span class="material-symbols-outlined text-[13px]">storefront</span>
                    <?php echo htmlspecialchars($seller_display_name); ?>
                    <span class="text-gray-200">·</span>
                    <?php echo number_format($seller_review_count); ?> รีวิวทั้งหมด
                </p>
            </div>
            <a href="seller.php?id=<?php echo $seller_id_for_review; ?>#reviews"
               class="hidden sm:flex items-center gap-1.5 text-[10px] font-bold text-[#e60000] border border-[#e60000]/20 px-4 py-2 rounded-full hover:bg-[#e60000] hover:text-white transition-all">
                ดูรีวิวทั้งหมด <span class="material-symbols-outlined text-[13px]">arrow_forward</span>
            </a>
        </div>

        <div class="grid grid-cols-1 lg:grid-cols-12 gap-6">

            <div class="lg:col-span-3">
                <div class="bg-white rounded-[24px] shadow-[0_2px_16px_rgba(0,0,0,0.04)] p-6">
                    <div class="text-center pb-5 mb-5 border-b border-gray-50">
                        <div class="text-5xl font-black text-gray-900 tracking-tight leading-none">
                            <?php echo number_format($seller_rating, 1); ?>
                        </div>
                        <div class="flex items-center justify-center gap-0.5 my-2.5">
                            <?php
                            $full_s  = floor($seller_rating);
                            $half_s  = ($seller_rating - $full_s) >= 0.4;
                            for ($si=1; $si<=5; $si++):
                                if ($si <= $full_s) $sico = 'star';
                                elseif ($si == $full_s+1 && $half_s) $sico = 'star_half';
                                else $sico = 'star_border';
                            ?>
                            <span class="material-symbols-outlined text-xl text-amber-400" style="font-variation-settings:'FILL' 1"><?php echo $sico; ?></span>
                            <?php endfor; ?>
                        </div>
                        <p class="text-xs text-gray-400"><?php echo number_format($seller_review_count); ?> รีวิว</p>
                    </div>

                    <div class="space-y-2">
                        <?php
                        $bar_clrs = [5=>'bg-emerald-400', 4=>'bg-green-400', 3=>'bg-yellow-400', 2=>'bg-orange-400', 1=>'bg-red-400'];
                        foreach([5,4,3,2,1] as $star):
                            $cnt = $rev_breakdown[$star];
                            $pct_bar = $seller_review_count > 0 ? round($cnt / $seller_review_count * 100) : 0;
                        ?>
                        <div class="flex items-center gap-2">
                            <div class="flex items-center gap-0.5 shrink-0 w-14">
                                <?php for($ss=1;$ss<=5;$ss++): ?>
                                <span class="material-symbols-outlined text-[10px] <?= $ss<=$star?'text-amber-400':'text-gray-200' ?>"
                                      style="font-variation-settings:'FILL' <?= $ss<=$star?1:0 ?>">star</span>
                                <?php endfor; ?>
                            </div>
                            <div class="flex-1 h-1.5 bg-gray-100 rounded-full overflow-hidden">
                                <div class="h-full <?php echo $bar_clrs[$star]; ?> rounded-full"
                                     style="width:<?php echo $pct_bar; ?>%; transition: width .8s cubic-bezier(.4,0,.2,1)"></div>
                            </div>
                            <span class="text-[10px] text-gray-400 font-bold w-5 text-right shrink-0"><?php echo $cnt; ?></span>
                        </div>
                        <?php endforeach; ?>
                    </div>

                    <a href="seller.php?id=<?php echo $seller_id_for_review; ?>#reviews"
                       class="mt-5 w-full flex items-center justify-center gap-1.5 text-[11px] font-bold text-gray-500 border border-gray-200 py-2.5 rounded-full hover:border-[#e60000] hover:text-[#e60000] transition-all">
                        ดูรีวิวทั้งหมด <span class="material-symbols-outlined text-[13px]">open_in_new</span>
                    </a>
                </div>
            </div>

            <div class="lg:col-span-9">
                <div class="grid grid-cols-1 md:grid-cols-2 gap-4">
                    <?php if(empty($reviews)): ?>
                    <div class="md:col-span-2 bg-white rounded-[24px] py-14 text-center shadow-[0_2px_16px_rgba(0,0,0,0.04)]">
                        <span class="material-symbols-outlined text-4xl text-gray-200 block mb-2">star_border</span>
                        <p class="text-gray-400 text-sm">ยังไม่มีรีวิว</p>
                    </div>
                    <?php else: ?>
                    <?php foreach($reviews as $idx => $rev):
                        $rev_imgs   = json_decode($rev['review_images'] ?? '[]', true);
                        $b_init     = mb_substr($rev['buyer_name'] ?? 'U', 0, 1, 'UTF-8');
                        $bname_raw  = $rev['buyer_name'] ?? 'ผู้ซื้อ';
                        $bname_mask = mb_substr($bname_raw, 0, 2, 'UTF-8') . str_repeat('*', max(2, mb_strlen($bname_raw,'UTF-8')-2));
                        $star_lbl   = [1=>'แย่มาก',2=>'พอใช้ได้',3=>'ปานกลาง',4=>'ดีมาก',5=>'ยอดเยี่ยม'];
                        $star_cls   = [1=>'text-red-500',2=>'text-orange-500',3=>'text-yellow-600',4=>'text-green-600',5=>'text-emerald-600'];
                    ?>
                    <div class="review-card fade-up" style="animation-delay:<?php echo $idx*0.06; ?>s">
                        <div class="flex items-start gap-3 mb-3">
                            <div class="w-9 h-9 rounded-full overflow-hidden bg-[#e60000] flex items-center justify-center shrink-0 border border-red-100">
                                <?php if(!empty($rev['buyer_avatar'])): ?>
                                <img src="<?php echo htmlspecialchars($rev['buyer_avatar']); ?>"
                                     class="w-full h-full object-cover"
                                     onerror="this.style.display='none'; this.parentElement.innerHTML='<span class=\'text-xs font-black text-white\'><?php echo $b_init; ?></span>'">
                                <?php else: ?>
                                <span class="text-xs font-black text-white"><?php echo $b_init; ?></span>
                                <?php endif; ?>
                            </div>
                            <div class="flex-1 min-w-0">
                                <div class="flex items-center justify-between gap-1 flex-wrap">
                                    <p class="text-sm font-bold text-gray-900"><?php echo htmlspecialchars($bname_mask); ?></p>
                                    <span class="text-[9px] text-gray-400 shrink-0"><?php echo date('d/m/Y', strtotime($rev['created_at'])); ?></span>
                                </div>
                                <div class="flex items-center gap-1 mt-0.5">
                                    <div class="flex items-center gap-0.5">
                                        <?php for($ss=1;$ss<=5;$ss++): ?>
                                        <span class="material-symbols-outlined text-[12px] <?= $ss<=$rev['rating']?'text-amber-400':'text-gray-200' ?>"
                                              style="font-variation-settings:'FILL' <?= $ss<=$rev['rating']?1:0 ?>">star</span>
                                        <?php endfor; ?>
                                    </div>
                                    <span class="text-[9px] font-bold <?php echo $star_cls[$rev['rating']] ?? 'text-gray-400'; ?>">
                                        <?php echo $star_lbl[$rev['rating']] ?? ''; ?>
                                    </span>
                                </div>
                            </div>
                        </div>

                        <?php if(!empty($rev['prod_name'])): ?>
                        <span class="inline-flex items-center gap-1 bg-gray-100 text-gray-500 text-[9px] font-bold px-2.5 py-0.5 rounded-full mb-2.5">
                            <span class="material-symbols-outlined text-[10px]">inventory_2</span>
                            <?php echo htmlspecialchars(mb_substr($rev['prod_name'], 0, 36, 'UTF-8') . (mb_strlen($rev['prod_name'],'UTF-8')>36?'…':'')); ?>
                        </span>
                        <?php endif; ?>

                        <?php if(!empty($rev['comment'])): ?>
                        <p class="text-xs text-gray-700 leading-relaxed line-clamp-3"><?php echo nl2br(htmlspecialchars($rev['comment'])); ?></p>
                        <?php else: ?>
                        <p class="text-xs text-gray-400 italic">ไม่ได้เขียนความคิดเห็น</p>
                        <?php endif; ?>

                        <?php if(!empty($rev_imgs)): ?>
                        <div class="flex gap-1.5 mt-2.5 flex-wrap">
                            <?php foreach(array_slice($rev_imgs,0,3) as $ri): ?>
                            <a href="<?php echo htmlspecialchars($ri); ?>" target="_blank"
                               class="w-12 h-12 rounded-xl overflow-hidden border border-gray-200 hover:opacity-80 transition-opacity">
                                <img src="<?php echo htmlspecialchars($ri); ?>" class="w-full h-full object-cover">
                            </a>
                            <?php endforeach; ?>
                        </div>
                        <?php endif; ?>
                    </div>
                    <?php endforeach; ?>
                    <?php endif; ?>
                </div>

                <?php if($rev_total_pages > 1): ?>
                <div class="flex items-center justify-center gap-1.5 mt-5 flex-wrap">
                    <?php $rev_base_url = "product-detail.php?id=$product_id#seller-reviews"; ?>
                    <a href="<?php echo "$rev_base_url&rev_page=".max(1,$rev_page-1); ?>"
                       class="page-btn <?php echo $rev_page<=1?'disabled':''; ?>">
                        <span class="material-symbols-outlined text-sm">chevron_left</span>
                    </a>
                    <?php
                    $rs = max(1,$rev_page-2); $re = min($rev_total_pages,$rs+4);
                    if($re-$rs<4) $rs = max(1,$re-4);
                    for($ri=$rs;$ri<=$re;$ri++):
                    ?>
                    <a href="<?php echo "$rev_base_url&rev_page=$ri"; ?>"
                       class="page-btn <?php echo $ri===$rev_page?'active':''; ?>"><?php echo $ri; ?></a>
                    <?php endfor; ?>
                    <a href="<?php echo "$rev_base_url&rev_page=".min($rev_total_pages,$rev_page+1); ?>"
                       class="page-btn <?php echo $rev_page>=$rev_total_pages?'disabled':''; ?>">
                        <span class="material-symbols-outlined text-sm">chevron_right</span>
                    </a>
                    <span class="text-xs text-gray-400 ml-1">หน้า <?php echo $rev_page; ?>/<?php echo $rev_total_pages; ?></span>
                </div>
                <?php endif; ?>

                <div class="sm:hidden text-center mt-4">
                    <a href="seller.php?id=<?php echo $seller_id_for_review; ?>#reviews"
                       class="inline-flex items-center gap-1.5 text-sm font-bold text-[#e60000] hover:underline">
                        ดูรีวิวทั้งหมด <span class="material-symbols-outlined text-base">arrow_forward</span>
                    </a>
                </div>
            </div>
        </div>
    </div>
    <?php endif; ?>

</div></main>

<div id="sticky-buy" class="lg:hidden">
    <div class="flex gap-2.5">
        <button onclick="toggleGPChat()" class="w-12 h-12 bg-red-600 rounded-full flex items-center justify-center text-white shrink-0 transition-all  relative group">
            <i class="fas fa-robot text-md"></i>
            <span class="absolute -top-1 -right-1 w-4 h-4 bg-white text-red-600 text-[8px] font-black rounded-full flex items-center justify-center">AI</span>
        </button>
        
        <button onclick="openChatModal()" class="w-12 h-12 bg-gray-200 rounded-full flex items-center justify-center text-gray-600 hover:bg-gray-200 shrink-0 transition-all relative">
            <span class="material-symbols-outlined">chat_bubble</span>
            <span id="chat-badge-mobile" class="hidden absolute -top-1 -right-1 w-5 h-5 bg-[#e60000] text-white text-[10px] font-bold rounded-full flex items-center justify-center">!</span>
        </button>
        
        <form action="cart.php" method="POST" class="flex-1">
            <input type="hidden" name="product_id" value="<?php echo $product['id']; ?>">
            <input type="hidden" name="action" value="add">
            <button type="submit" class="w-full bg-[#e60000] hover:bg-red-700 active:scale-[.98] text-white font-black py-3.5 rounded-full flex items-center justify-center gap-2 transition-all shadow-lg shadow-red-500/25 text-sm">
                <span class="material-symbols-outlined text-lg">add_shopping_cart</span>
                เพิ่มลงตะกร้า ฿<?php echo number_format($product['price']); ?>
            </button>
        </form>
    </div>
</div>

<div id="chat-modal" class="fixed inset-0 z-[999999] hidden">
    <div class="absolute inset-0 bg-black/60 backdrop-blur-sm transition-opacity" onclick="closeChatModal()"></div>
    
    <div class="absolute inset-x-0 bottom-0 lg:right-8 lg:bottom-8 lg:left-auto lg:top-auto lg:w-[420px] lg:max-h-[680px] bg-white lg:rounded-[32px] rounded-t-[32px] shadow-2xl flex flex-col max-h-[92vh] transform transition-transform duration-300">
        
        <div class="flex items-center justify-between px-6 py-5 border-b border-gray-100 shrink-0">
            <div class="flex items-center gap-3">
                <div class="w-10 h-10 bg-gradient-to-br from-[#e60000] to-red-700 rounded-full flex items-center justify-center shrink-0">
                    <span class="material-symbols-outlined text-white text-xl">support_agent</span>
                </div>
                <div>
                    <h3 class="font-black text-gray-800 text-base">สอบถามสินค้า</h3>
                    <p class="text-xs text-gray-400">แอดมินจะตอบกลับโดยเร็วที่สุด</p>
                </div>
            </div>
            <button onclick="closeChatModal()" class="w-9 h-9 bg-gray-100 hover:bg-gray-200 rounded-full flex items-center justify-center transition-all shrink-0">
                <span class="material-symbols-outlined text-gray-600 text-xl">close</span>
            </button>
        </div>

        <div id="chat-messages" class="flex-1 overflow-y-auto px-6 py-5 space-y-3 bg-gray-50" style="scrollbar-width: thin;">
            <div id="chat-loading" class="h-full flex flex-col items-center justify-center text-gray-300 py-10">
                <span class="material-symbols-outlined text-5xl mb-3 animate-pulse">forum</span>
                <p class="text-sm">กำลังโหลดข้อความ...</p>
            </div>
            
            <div id="chat-empty" class="hidden h-full flex flex-col items-center justify-center text-gray-300 py-10">
                <span class="material-symbols-outlined text-5xl mb-3">chat_bubble_outline</span>
                <p class="text-sm text-center">ยินดีต้อนรับ! 👋<br>พิมพ์ข้อความเพื่อสอบถามเกี่ยวกับสินค้า</p>
            </div>
        </div>

        <div class="px-6 py-4 border-t border-gray-100 bg-white shrink-0 lg:rounded-b-[32px] rounded-b-[32px]">
            <form id="chat-form" class="flex items-end gap-2.5">
                <textarea id="chat-input" rows="1" placeholder="พิมพ์ข้อความ..." 
                          class="flex-1 bg-gray-100 border-none rounded-[20px] px-5 py-3 text-sm resize-none focus:ring-2 focus:ring-[#e60000] focus:bg-white transition-all max-h-[120px]"
                          style="overflow: hidden;"></textarea>
                <button type="submit" id="chat-send-btn" class="w-11 h-11 bg-[#e60000] hover:bg-red-700 rounded-full flex items-center justify-center transition-all shrink-0 shadow-lg shadow-red-500/20 disabled:opacity-50 disabled:cursor-not-allowed">
                    <span class="material-symbols-outlined text-white text-xl">send</span>
                </button>
            </form>
            
            <div class="text-center mt-3 pt-3 border-t border-gray-100">
                <a href="messages.php" class="inline-flex items-center gap-1.5 text-xs font-bold text-[#e60000] hover:underline transition-all">
                    <span class="material-symbols-outlined text-sm">chat_bubble</span>
                    ดูแชททั้งหมด
                    <span class="material-symbols-outlined text-sm">arrow_forward</span>
                </a>
            </div>
        </div>

    </div>
</div>

<div id="lightbox" onclick="closeLightbox()">
    <div id="lb-close" onclick="closeLightbox()">
        <span class="material-symbols-outlined text-white text-2xl">close</span>
    </div>
    <img id="lb-img" src="" alt="">
</div>

<script>
// ★ ฟังก์ชันกดหัวใจ (เรียก API)
async function toggleFavorite(btn) {
    const icon = btn.querySelector('.material-symbols-outlined');
    const productId = <?php echo $product['id']; ?>;
    
    try {
        const response = await fetch('ajax/toggle_favorite.php', {
            method: 'POST',
            headers: { 'Content-Type': 'application/json' },
            body: JSON.stringify({ product_id: productId })
        });
        
        const data = await response.json();
        
        if (data.redirect) {
            window.location.href = 'login.php?redirect=' + encodeURIComponent(window.location.href);
            return;
        }

        if (data.success) {
            if (data.action === 'added') {
                icon.textContent = 'favorite';
                icon.style.fontVariationSettings = "'FILL' 1";
                icon.classList.remove('text-gray-400');
                icon.classList.add('text-[#e60000]');
                btn.classList.add('bg-red-50');
                btn.classList.remove('bg-gray-100');
            } else {
                icon.textContent = 'favorite_border';
                icon.style.fontVariationSettings = "'FILL' 0";
                icon.classList.remove('text-[#e60000]');
                icon.classList.add('text-gray-400');
                btn.classList.remove('bg-red-50');
                btn.classList.add('bg-gray-100');
            }
        } else {
            alert(data.message);
        }
    } catch (error) {
        console.error('Error:', error);
    }
}

// ★ ฟังก์ชันแชร์ลิงก์
function shareProduct() {
    if (navigator.share) {
        navigator.share({ title: document.title, url: window.location.href }).catch(()=>{});
    } else {
        navigator.clipboard.writeText(window.location.href);
        alert('คัดลอกลิงก์แล้ว');
    }
}

// ★ ฟังก์ชันเลื่อน Review Slider (Desktop)
function slideReview(direction) {
    const slider = document.getElementById('review-slider');
    if (!slider) return;
    
    const slides = slider.querySelectorAll('.review-slide');
    if (slides.length === 0) return;
    
    const slideWidth = slides[0].offsetWidth + 12; // width + gap
    const currentScroll = slider.scrollLeft;
    const maxScroll = slider.scrollWidth - slider.clientWidth;
    
    let newScroll;
    if (direction === 'next') {
        newScroll = Math.min(currentScroll + slideWidth, maxScroll);
        if (currentScroll >= maxScroll - 5) {
            newScroll = 0;
        }
    } else {
        newScroll = Math.max(currentScroll - slideWidth, 0);
        if (currentScroll <= 5) {
            newScroll = maxScroll;
        }
    }
    
    slider.scrollTo({
        left: newScroll,
        behavior: 'smooth'
    });
}

// ★ ฟังก์ชันเลื่อน Review Slider (Mobile)
function slideReviewMobile(direction) {
    const slider = document.getElementById('review-slider-mobile');
    if (!slider) return;
    
    const slides = slider.querySelectorAll('.review-slide-mobile');
    if (slides.length === 0) return;
    
    const slideWidth = slides[0].offsetWidth + 10; // width + gap
    const currentScroll = slider.scrollLeft;
    const maxScroll = slider.scrollWidth - slider.clientWidth;
    
    let newScroll;
    if (direction === 'next') {
        newScroll = Math.min(currentScroll + slideWidth, maxScroll);
        if (currentScroll >= maxScroll - 5) {
            newScroll = 0;
        }
    } else {
        newScroll = Math.max(currentScroll - slideWidth, 0);
        if (currentScroll <= 5) {
            newScroll = maxScroll;
        }
    }
    
    slider.scrollTo({
        left: newScroll,
        behavior: 'smooth'
    });
}

// ★ ฟังก์ชัน Toggle Mobile Variants
function toggleMobileVariants(btn) {
    const hiddenItems = document.querySelectorAll('.mobile-variant-hidden');
    const isHidden = hiddenItems[0]?.classList.contains('hidden');
    
    hiddenItems.forEach(item => {
        if (isHidden) {
            item.classList.remove('hidden');
        } else {
            item.classList.add('hidden');
        }
    });
    
    // Update button text
    if (isHidden) {
        btn.innerHTML = '<span class="material-symbols-outlined text-sm">remove</span><span>ซ่อนตัวเลือก</span>';
    } else {
        const count = hiddenItems.length;
        btn.innerHTML = '<span class="material-symbols-outlined text-sm">add</span><span>ดูเพิ่มอีก ' + count + ' ตัวเลือก</span>';
    }
}

// ── Gallery ──
const productImages = <?php echo json_encode($images); ?>;
let currentIndex = 0;

function updateGallery() {
    const m = document.getElementById('mainImg');
    const c = document.getElementById('imgCounter');
    m.style.opacity = '0';
    setTimeout(() => { m.src = productImages[currentIndex]; m.style.opacity = '1'; m.style.transition = 'opacity .18s'; }, 120);
    if (c) c.textContent = currentIndex + 1;
    document.querySelectorAll('.gallery-thumb').forEach((el, i) => {
        el.classList.toggle('active', i === currentIndex);
        el.style.opacity = i === currentIndex ? '1' : '0.45';
        if (i === currentIndex) el.scrollIntoView({ behavior: 'smooth', block: 'nearest', inline: 'center' });
    });
}
function nextSlide()    { currentIndex = (currentIndex + 1) % productImages.length; updateGallery(); }
function prevSlide()    { currentIndex = (currentIndex - 1 + productImages.length) % productImages.length; updateGallery(); }
function selectImage(i) { currentIndex = i; updateGallery(); }

// ── Lightbox ──
function openLightbox(src) { document.getElementById('lb-img').src = src; document.getElementById('lightbox').classList.add('active'); document.body.style.overflow = 'hidden'; }
function closeLightbox()   { document.getElementById('lightbox').classList.remove('active'); document.body.style.overflow = ''; }
document.addEventListener('keydown', e => { if (e.key === 'Escape') closeLightbox(); });

// ── Swipe on mobile gallery ──
(function(){
    const el = document.querySelector('#mainImg')?.parentElement;
    if (!el) return;
    let sx = 0;
    el.addEventListener('touchstart', e => { sx = e.touches[0].clientX; }, {passive:true});
    el.addEventListener('touchend',   e => {
        const dx = e.changedTouches[0].clientX - sx;
        if (Math.abs(dx) > 40) dx < 0 ? nextSlide() : prevSlide();
    }, {passive:true});
})();

// ── Accordion ──
function toggleAccordion(id) {
    const body = document.getElementById(id + '-body');
    const chev = document.getElementById(id + '-chevron');
    body.classList.toggle('open');
    chev.classList.toggle('rotated');
}

// ── Sticky buy bar on scroll ──
(function(){
    const bar      = document.getElementById('sticky-buy');
    const mobileInfo = document.getElementById('mobile-info');
    if (!bar || window.innerWidth >= 1024) return;

    const io = new IntersectionObserver(entries => {
        bar.classList.toggle('visible', !entries[0].isIntersecting);
    }, { threshold: 0, rootMargin: '-60px 0px 0px 0px' });

    if (mobileInfo) io.observe(mobileInfo);
    else bar.classList.add('visible');
})();

// ══════════════════════════════════════════════════════════════
//  PRODUCT INQUIRY CHAT SYSTEM
// ══════════════════════════════════════════════════════════════
(function() {
    const productId = <?php echo $product['id']; ?>;
    const isLoggedIn = <?php echo isset($_SESSION['user_id']) ? 'true' : 'false'; ?>;
    
    let chatInterval = null;
    let lastMessageHtml = '';

    const modal = document.getElementById('chat-modal');
    const messagesContainer = document.getElementById('chat-messages');
    const chatForm = document.getElementById('chat-form');
    const chatInput = document.getElementById('chat-input');
    const sendBtn = document.getElementById('chat-send-btn');
    const loadingEl = document.getElementById('chat-loading');
    const emptyEl = document.getElementById('chat-empty');

    // Auto-resize textarea
    chatInput.addEventListener('input', function() {
        this.style.height = 'auto';
        this.style.height = Math.min(this.scrollHeight, 120) + 'px';
    });

    // Open Modal
    window.openChatModal = function() {
        // ⚠️ Check Login First
        if (!isLoggedIn) {
            const currentUrl = encodeURIComponent(window.location.href);
            window.location.href = `login.php?redirect=${currentUrl}`;
            return;
        }
        
        modal.classList.remove('hidden');
        setTimeout(() => modal.querySelector('.absolute.inset-x-0').style.transform = 'translateY(0)', 10);
        document.body.style.overflow = 'hidden';
        chatInput.focus();
        
        loadMessages();
        startPolling();
    };

    // Close Modal
    window.closeChatModal = function() {
        modal.querySelector('.absolute.inset-x-0').style.transform = 'translateY(100%)';
        setTimeout(() => {
            modal.classList.add('hidden');
            document.body.style.overflow = '';
        }, 300);
        stopPolling();
    };

    // Load Messages
    function loadMessages() {
        fetch(`ajax/get_product_inquiries.php?product_id=${productId}`)
            .then(r => r.json())
            .then(data => {
                if (!data.success) {
                    console.error('Failed to load messages:', data.message);
                    return;
                }

                loadingEl.classList.add('hidden');
                
                if (data.data.length === 0) {
                    emptyEl.classList.remove('hidden');
                    return;
                }

                emptyEl.classList.add('hidden');
                renderMessages(data.data);
            })
            .catch(err => {
                console.error('Error loading messages:', err);
                loadingEl.classList.add('hidden');
            });
    }

    // Render Messages
    function renderMessages(messages) {
        let html = '';
        messages.forEach(msg => {
            const align = msg.is_me ? 'justify-end' : 'justify-start';
            const bubble = msg.is_me
                ? 'bg-[#e60000] text-white rounded-2xl rounded-tr-sm'
                : 'bg-white border border-gray-200 text-gray-800 rounded-2xl rounded-tl-sm shadow-sm';
            
            html += `<div class="flex w-full ${align} animate-fade-in-up">
                <div class="max-w-[82%] flex flex-col ${msg.is_me ? 'items-end' : 'items-start'}">
                    ${!msg.is_me ? `<span class="text-[10px] font-bold text-gray-400 mb-1 px-2">${msg.sender_name}</span>` : ''}
                    <div class="px-4 py-2.5 text-sm leading-relaxed ${bubble}">${msg.message}</div>
                    <span class="text-[10px] text-gray-400 mt-1 px-1">${msg.time}</span>
                </div>
            </div>`;
        });

        if (html !== lastMessageHtml) {
            messagesContainer.innerHTML = html;
            lastMessageHtml = html;
            scrollToBottom();
        }
    }

    // Scroll to bottom
    function scrollToBottom() {
        messagesContainer.scrollTop = messagesContainer.scrollHeight;
    }

    // Send Message
    chatForm.addEventListener('submit', function(e) {
        e.preventDefault();
        
        const message = chatInput.value.trim();
        if (!message) return;

        // Disable input
        sendBtn.disabled = true;
        chatInput.disabled = true;

        const formData = new FormData();
        const csrfToken = document.querySelector('meta[name="csrf-token"]')?.content || '';
        formData.append('csrf_token', csrfToken);
        formData.append('product_id', productId);
        formData.append('message', message);

        fetch('ajax/send_product_inquiry.php', {
            method: 'POST',
            body: formData
        })
        .then(r => r.json())
        .then(data => {
            if (data.success) {
                chatInput.value = '';
                chatInput.style.height = 'auto';
                lastMessageHtml = ''; // Force reload
                loadMessages();
            } else {
                alert(data.message || 'เกิดข้อผิดพลาดในการส่งข้อความ');
            }
        })
        .catch(err => {
            console.error('Error sending message:', err);
            alert('เกิดข้อผิดพลาดในการส่งข้อความ');
        })
        .finally(() => {
            sendBtn.disabled = false;
            chatInput.disabled = false;
            chatInput.focus();
        });
    });

    // Polling
    function startPolling() {
        chatInterval = setInterval(loadMessages, 4000);
    }

    function stopPolling() {
        if (chatInterval) {
            clearInterval(chatInterval);
            chatInterval = null;
        }
    }

    // Handle Enter key (Shift+Enter for new line)
    chatInput.addEventListener('keydown', function(e) {
        if (e.key === 'Enter' && !e.shiftKey) {
            e.preventDefault();
            chatForm.dispatchEvent(new Event('submit'));
        }
    });
})();

// ============================================================
// Product View Tracking
// ============================================================
(function() {
    const productId = <?php echo $product_id; ?>;
    
    function trackView() {
        fetch('api/track-view.php', {
            method: 'POST',
            headers: { 'Content-Type': 'application/json' },
            body: JSON.stringify({ product_id: productId })
        })
        .then(r => r.json())
        .then(data => {
            if (data.success && data.view_count) {
                const desktopEl = document.getElementById('view-count-display');
                const mobileEl = document.getElementById('view-count-display-mobile');
                if (desktopEl) desktopEl.textContent = data.view_count.toLocaleString('th-TH');
                if (mobileEl) mobileEl.textContent = data.view_count.toLocaleString('th-TH');
            }
        })
        .catch(err => console.error('Track view error:', err));
    }
    
    // Track after 1 second
    setTimeout(() => trackView(), 1000);
})();

</script>

<?php require_once 'includes/footer.php'; ?>