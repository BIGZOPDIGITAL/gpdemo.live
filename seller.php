<?php
/**
 * GP.Parts — Seller Profile Page
 * แสดงโปรไฟล์ร้านค้า + รายการสินค้า + รีวิว
 */
session_start();
require_once 'config/config.php';
require_once 'config/database.php';
require_once 'includes/functions.php';

$seller_id = isset($_GET['id']) ? (int)$_GET['id'] : 0;
if (!$seller_id) { header("Location: marketplace.php"); exit(); }

// ── Sort / Filters ──
$sort      = $_GET['sort']      ?? 'newest';
$condition = $_GET['condition'] ?? '';
$page      = max(1, (int)($_GET['page'] ?? 1));
$per_page  = 16;
$offset    = ($page - 1) * $per_page;

// ── Reviews Pagination ──
$rev_page    = max(1, (int)($_GET['rev_page'] ?? 1));
$rev_per_pg  = 5;
$rev_offset  = ($rev_page - 1) * $rev_per_pg;

try {
    // ── Seller Info ──
    $stmt = $pdo->prepare("SELECT * FROM users WHERE id = ? AND role IN ('seller','admin')");
    $stmt->execute([$seller_id]);
    $seller = $stmt->fetch();
    if (!$seller) { header("Location: marketplace.php"); exit(); }

    $shop_name     = !empty($seller['shop_name'])    ? $seller['shop_name']    : $seller['name'];
    $cover_img     = !empty($seller['shop_cover_image']) ? $seller['shop_cover_image'] : null;
    $avatar        = !empty($seller['profile_image']) ? $seller['profile_image'] : null;
    $gallery       = !empty($seller['shop_gallery'])  ? json_decode($seller['shop_gallery'], true) : [];
    $socials       = !empty($seller['social_links'])  ? json_decode($seller['social_links'], true) : [];
    $rating        = (float)($seller['rating_score'] ?? 0);
    $review_count  = (int)($seller['review_count'] ?? 0);
    $is_verified   = (int)$seller['is_verified'];

    // ── Product Count (all) ──
    $stmt_cnt = $pdo->prepare("SELECT COUNT(*) FROM products WHERE seller_id = ? AND status = 'active'");
    $stmt_cnt->execute([$seller_id]);
    $total_all = (int)$stmt_cnt->fetchColumn();

    // ── Build product query ──
    $where  = "p.seller_id = :sid AND p.status = 'active'";
    $params = [':sid' => $seller_id];

    if ($condition === 'new')  { $where .= " AND p.condition_type = 'new'"; }
    if ($condition === 'used') { $where .= " AND p.condition_type = 'used'"; }

    if ($sort === 'price_low')       { $order = 'p.price ASC'; }
    elseif ($sort === 'price_high')  { $order = 'p.price DESC'; }
    elseif ($sort === 'popular')     { $order = 'p.is_verified DESC, p.created_at DESC'; }
    else                             { $order = 'p.created_at DESC'; }

    $stmt_total = $pdo->prepare("SELECT COUNT(*) FROM products p WHERE $where");
    $stmt_total->execute($params);
    $total_products = (int)$stmt_total->fetchColumn();
    $total_pages = (int)ceil($total_products / $per_page);

    $stmt_prod = $pdo->prepare("
        SELECT p.*, b.name as brand_name, c.name_th as category_name
        FROM products p
        LEFT JOIN brands b     ON p.brand_id    = b.id
        LEFT JOIN categories c ON p.category_id = c.id
        WHERE $where
        ORDER BY $order
        LIMIT :lim OFFSET :off
    ");
    foreach ($params as $k => $v) $stmt_prod->bindValue($k, $v);
    $stmt_prod->bindValue(':lim', $per_page, PDO::PARAM_INT);
    $stmt_prod->bindValue(':off', $offset,   PDO::PARAM_INT);
    $stmt_prod->execute();
    $products = $stmt_prod->fetchAll();

    // ── Condition counts ──
    $stmt_new = $pdo->prepare("SELECT COUNT(*) FROM products WHERE seller_id=? AND status='active' AND condition_type='new'");
    $stmt_new->execute([$seller_id]); $count_new = (int)$stmt_new->fetchColumn();

    $stmt_used = $pdo->prepare("SELECT COUNT(*) FROM products WHERE seller_id=? AND status='active' AND condition_type='used'");
    $stmt_used->execute([$seller_id]); $count_used = (int)$stmt_used->fetchColumn();

    // ── Rating Breakdown ──
    $stmt_breakdown = $pdo->prepare("
        SELECT rating, COUNT(*) as cnt
        FROM shop_reviews
        WHERE seller_id = ? AND is_approved = 1
        GROUP BY rating
        ORDER BY rating DESC
    ");
    $stmt_breakdown->execute([$seller_id]);
    $breakdown_raw = $stmt_breakdown->fetchAll(PDO::FETCH_ASSOC);
    $breakdown = [5=>0, 4=>0, 3=>0, 2=>0, 1=>0];
    foreach ($breakdown_raw as $br) { $breakdown[(int)$br['rating']] = (int)$br['cnt']; }

    // ── Reviews List ──
    $stmt_rev_cnt = $pdo->prepare("SELECT COUNT(*) FROM shop_reviews WHERE seller_id = ? AND is_approved = 1");
    $stmt_rev_cnt->execute([$seller_id]);
    $total_reviews = (int)$stmt_rev_cnt->fetchColumn();
    $rev_total_pages = (int)ceil($total_reviews / $rev_per_pg);

    // ✅ แก้ไขปัญหาเรื่องการ Bind Value ที่ผสมกันระหว่าง ? กับ :ชื่อ ให้เป็น :ชื่อ ทั้งหมด ป้องกัน Error
    $stmt_reviews = $pdo->prepare("
        SELECT sr.*, u.name as buyer_name, u.profile_image as buyer_avatar,
               o.order_number,
               (SELECT p.name FROM order_items oi LEFT JOIN products p ON oi.product_id = p.id
                WHERE oi.order_id = sr.order_id LIMIT 1) as product_name
        FROM shop_reviews sr
        LEFT JOIN users u   ON sr.buyer_id = u.id
        LEFT JOIN orders o  ON sr.order_id = o.id
        WHERE sr.seller_id = :sid AND sr.is_approved = 1
        ORDER BY sr.created_at DESC
        LIMIT :lim OFFSET :off
    ");
    $stmt_reviews->bindValue(':sid', $seller_id, PDO::PARAM_INT);
    $stmt_reviews->bindValue(':lim', $rev_per_pg, PDO::PARAM_INT);
    $stmt_reviews->bindValue(':off', $rev_offset,  PDO::PARAM_INT);
    $stmt_reviews->execute();
    $reviews = $stmt_reviews->fetchAll(PDO::FETCH_ASSOC);

} catch (PDOException $e) {
    // โชว์ข้อความแทนการเด้งกลับ เพื่อให้รู้ว่าเกิด Error อะไรขึ้น (ถ้ายังมีปัญหาอยู่)
    die("<div style='padding:20px; font-family:sans-serif; text-align:center;'><h3>เกิดข้อผิดพลาดในการเชื่อมต่อฐานข้อมูล</h3><p>" . $e->getMessage() . "</p><a href='marketplace.php'>กลับหน้าหลัก</a></div>");
}

$page_title = $shop_name . ' — GP.Parts';
require_once 'includes/header.php';
?>

<style>
/* ═══════════════════════════════════
   SELLER PAGE STYLES
═══════════════════════════════════ */
.no-scrollbar::-webkit-scrollbar { display:none }
.no-scrollbar { -ms-overflow-style:none; scrollbar-width:none }

/* Cover */
.cover-wrap { position: relative; height: 260px; overflow: hidden; }
@media (max-width: 640px) { .cover-wrap { height: 200px; } }
.cover-wrap img { width:100%; height:100%; object-fit:cover; }
.cover-overlay { position: absolute; inset: 0; background: linear-gradient(to bottom, rgba(0,0,0,.05) 0%, rgba(0,0,0,.55) 100%); }
.cover-pattern { position: absolute; inset: 0; opacity: .06; background-image: radial-gradient(circle at 1px 1px, white 1px, transparent 0); background-size: 28px 28px; }

/* Avatar ring */
.seller-avatar-ring {
    position: relative; width: 88px; height: 88px; border-radius: 50%;
    border: 4px solid #fff; box-shadow: 0 4px 20px rgba(0,0,0,.15);
    overflow: hidden; flex-shrink: 0; background: #f1f5f9;
}
@media (max-width:640px) { .seller-avatar-ring { width:72px; height:72px; } }
.seller-avatar-ring img { width:100%; height:100%; object-fit:cover; }

/* Stats pill */
.stat-pill {
    display: flex; flex-direction: column; align-items: center;
    padding: 10px 20px; border-radius: 16px;
    background: rgba(255,255,255,.08); backdrop-filter: blur(8px);
    border: 1px solid rgba(255,255,255,.12); min-width: 72px;
}

/* Social buttons */
.social-btn {
    width: 36px; height: 36px; border-radius: 50%; display: flex; align-items: center; justify-content: center;
    background: #f1f5f9; border: 1px solid #e2e8f0; transition: all .2s; text-decoration: none; color: #64748b; font-size: 14px; flex-shrink: 0;
}
.social-btn:hover { background: #e60000; color: #fff; border-color: #e60000; transform: translateY(-2px); }

/* Tab pills */
.tab-pill {
    display: inline-flex; align-items: center; gap: 6px; padding: 8px 18px; border-radius: 9999px;
    font-size: 13px; font-weight: 700; cursor: pointer; border: 2px solid #e2e8f0; background: #fff;
    transition: all .2s; white-space: nowrap; text-decoration: none; color: #64748b;
}
.tab-pill:hover { border-color: #fca5a5; background: #fff5f5; color: #e60000; }
.tab-pill.active { border-color: #e60000; background: #e60000; color: #fff; }
.tab-pill .count { font-size: 10px; background: rgba(255,255,255,.25); padding: 1px 6px; border-radius: 20px; }
.tab-pill:not(.active) .count { background: #f1f5f9; color: #94a3b8; }

/* Sort select */
.sort-select {
    background: #f8fafc; border: 2px solid #e2e8f0; border-radius: 9999px;
    padding: 8px 36px 8px 16px; font-size: 13px; font-weight: 700; color: #374151;
    appearance: none; cursor: pointer; outline: none; transition: all .2s;
}
.sort-select:focus { border-color: #e60000; background: #fff; }

/* Product card */
.product-card {
    background: #fff; border-radius: 20px; border: 1px solid #f1f5f9;
    overflow: hidden; transition: all .25s cubic-bezier(.4,0,.2,1); display: flex; flex-direction: column; height: 100%;
}
.product-card:hover { box-shadow: 0 12px 40px -10px rgba(0,0,0,.12); transform: translateY(-3px); border-color: #fecaca; }

/* Gallery strip */
.gallery-strip { display: flex; gap: 8px; overflow-x: auto; padding-bottom: 4px; }
.gallery-strip img { width: 80px; height: 80px; border-radius: 12px; object-fit: cover; flex-shrink: 0; border: 1px solid #e2e8f0; cursor: pointer; transition: all .2s; }
.gallery-strip img:hover { transform: scale(1.05); border-color: #fca5a5; }

/* Pagination */
.page-btn {
    width: 36px; height: 36px; border-radius: 50%; font-size: 13px; font-weight: 700;
    display: flex; align-items: center; justify-content: center;
    border: 2px solid #e2e8f0; background: #fff; color: #64748b; transition: all .2s; cursor: pointer; text-decoration: none;
}
.page-btn:hover { border-color: #e60000; color: #e60000; }
.page-btn.active { background: #e60000; border-color: #e60000; color: #fff; }
.page-btn.disabled { opacity: .35; pointer-events: none; }

@keyframes floatUp { 0%,100%{transform:translateY(0)} 50%{transform:translateY(-8px)} }
.float-icon { animation: floatUp 3s ease-in-out infinite; }
@keyframes fadeUpIn { from{opacity:0;transform:translateY(12px)} to{opacity:1;transform:translateY(0)} }
</style>

<?php if($cover_img): ?>
<div class="cover-wrap">
    <img src="<?php echo htmlspecialchars($cover_img); ?>"
         onerror="this.parentElement.style.display='none'">
    <div class="cover-overlay"></div>
    <div class="cover-pattern"></div>

    <div class="absolute bottom-5 right-5 flex items-center gap-2">
        <div class="stat-pill">
            <span class="text-white/60 text-[9px] font-bold uppercase tracking-wider">สินค้า</span>
            <span class="text-white text-lg font-black leading-tight"><?php echo $total_all; ?></span>
        </div>
        <?php if($rating > 0): ?>
        <div class="stat-pill">
            <span class="text-white/60 text-[9px] font-bold uppercase tracking-wider">คะแนน</span>
            <span class="text-white text-lg font-black leading-tight"><?php echo number_format($rating,1); ?></span>
        </div>
        <?php endif; ?>
        <?php if($review_count > 0): ?>
        <div class="stat-pill">
            <span class="text-white/60 text-[9px] font-bold uppercase tracking-wider">รีวิว</span>
            <span class="text-white text-lg font-black leading-tight"><?php echo $review_count; ?></span>
        </div>
        <?php endif; ?>
    </div>
</div>
<?php endif; ?>

<div class="bg-white border-b border-gray-100 shadow-sm">
    <div class="max-w-[1440px] mx-auto px-4 sm:px-6 md:px-8">
        <div class="flex flex-col sm:flex-row sm:items-end gap-4 <?php echo $cover_img ? '-mt-10 sm:-mt-12' : ''; ?> pb-5 pt-5">

            <div class="seller-avatar-ring shrink-0">
                <?php if($avatar): ?>
                <img src="<?php echo htmlspecialchars($avatar); ?>"
                     onerror="this.src='https://ui-avatars.com/api/?name=<?php echo urlencode($shop_name); ?>&background=e60000&color=fff&bold=true&size=200'">
                <?php else: ?>
                <img src="https://ui-avatars.com/api/?name=<?php echo urlencode($shop_name); ?>&background=e60000&color=fff&bold=true&size=200">
                <?php endif; ?>
            </div>

            <div class="flex-1 min-w-0 pb-1">
                <div class="flex flex-wrap items-center gap-2 mb-1">
                    <h1 class="text-xl md:text-2xl font-black text-gray-900 tracking-tight"><?php echo htmlspecialchars($shop_name); ?></h1>
                    <?php if($is_verified): ?>
                    <span class="inline-flex items-center gap-1 bg-emerald-100 text-emerald-700 text-[10px] font-black px-2.5 py-1 rounded-full border border-emerald-200">
                        <span class="material-symbols-outlined text-sm">verified</span> GP Verified
                    </span>
                    <?php endif; ?>
                </div>
                <p class="text-sm text-gray-400 font-medium flex items-center gap-1.5">
                    <span class="material-symbols-outlined text-sm">person</span>
                    <?php echo htmlspecialchars($seller['name']); ?>
                    <?php if(!empty($seller['address'])): ?>
                    <span class="mx-1 text-gray-200">·</span>
                    <span class="material-symbols-outlined text-sm">location_on</span>
                    <?php echo htmlspecialchars($seller['address']); ?>
                    <?php endif; ?>
                </p>

                <?php if($rating > 0): ?>
                <div class="flex items-center gap-2 mt-2">
                    <div class="flex items-center gap-0.5">
                        <?php
                        $full  = floor($rating);
                        $half  = ($rating - $full) >= 0.4;
                        for ($si=1; $si<=5; $si++):
                            if ($si <= $full) $ico = 'star';
                            elseif ($si == $full+1 && $half) $ico = 'star_half';
                            else $ico = 'star_border';
                        ?>
                        <span class="material-symbols-outlined text-base text-amber-400" style="font-variation-settings:'FILL' 1"><?php echo $ico; ?></span>
                        <?php endfor; ?>
                    </div>
                    <span class="text-sm font-black text-gray-700"><?php echo number_format($rating, 1); ?></span>
                    <span class="text-xs text-gray-400">(<?php echo number_format($review_count); ?> รีวิว)</span>
                </div>
                <?php endif; ?>

                <?php if(!empty(array_filter($socials))): ?>
                <div class="flex items-center gap-2 mt-2.5">
                    <?php if(!empty($socials['facebook'])): ?>
                    <a href="<?php echo htmlspecialchars($socials['facebook']); ?>" target="_blank" rel="nofollow" class="social-btn" title="Facebook">
                        <svg width="16" height="16" viewBox="0 0 24 24" fill="currentColor"><path d="M24 12.073c0-6.627-5.373-12-12-12s-12 5.373-12 12c0 5.99 4.388 10.954 10.125 11.854v-8.385H7.078v-3.47h3.047V9.43c0-3.007 1.792-4.669 4.533-4.669 1.312 0 2.686.235 2.686.235v2.953H15.83c-1.491 0-1.956.925-1.956 1.874v2.25h3.328l-.532 3.47h-2.796v8.385C19.612 23.027 24 18.062 24 12.073z"/></svg>
                    </a>
                    <?php endif; ?>
                    <?php if(!empty($socials['line'])): ?>
                    <a href="<?php echo strpos($socials['line'],'http')===0?htmlspecialchars($socials['line']):'https://line.me/ti/p/'.htmlspecialchars($socials['line']); ?>" target="_blank" rel="nofollow" class="social-btn" title="Line">
                        <svg width="16" height="16" viewBox="0 0 24 24" fill="currentColor"><path d="M19.365 9.863c.349 0 .63.285.63.631 0 .345-.281.63-.63.63H17.61v1.125h1.755c.349 0 .63.283.63.630 0 .344-.281.629-.63.629h-2.386c-.345 0-.627-.285-.627-.629V8.108c0-.345.282-.63.627-.63h2.386c.349 0 .63.285.63.63 0 .349-.281.63-.63.63H17.61v1.125h1.755zm-3.855 3.016c0 .27-.174.51-.432.596-.064.021-.133.031-.199.031-.211 0-.391-.09-.51-.25l-2.443-3.317v2.94c0 .344-.279.629-.631.629-.346 0-.626-.285-.626-.629V8.108c0-.27.173-.51.43-.595.06-.023.136-.033.194-.033.195 0 .375.104.495.254l2.462 3.33V8.108c0-.345.282-.63.63-.63.345 0 .63.285.63.63v4.771zm-5.741 0c0 .344-.282.629-.631.629-.345 0-.627-.285-.627-.629V8.108c0-.345.282-.63.627-.63.349 0 .631.285.631.63v4.771zm-2.466.629H4.917c-.345 0-.63-.285-.63-.629V8.108c0-.345.285-.63.63-.63.348 0 .63.285.63.63v4.141h1.756c.348 0 .629.283.629.630 0 .344-.281.629-.629.629M24 10.314C24 4.943 18.615.572 12 .572S0 4.943 0 10.314c0 4.811 4.27 8.842 10.035 9.608.391.082.923.258 1.058.59.12.301.079.766.038 1.08l-.164 1.02c-.045.301-.24 1.186 1.049.645 1.291-.539 6.916-4.078 9.436-6.975C23.176 14.393 24 12.458 24 10.314"/></svg>
                    </a>
                    <?php endif; ?>
                    <?php if(!empty($socials['tiktok'])): ?>
                    <a href="<?php echo htmlspecialchars($socials['tiktok']); ?>" target="_blank" rel="nofollow" class="social-btn" title="TikTok">
                        <svg width="16" height="16" viewBox="0 0 24 24" fill="currentColor"><path d="M12.525.02c1.31-.02 2.61-.01 3.91-.02.08 1.53.63 3.09 1.75 4.17 1.12 1.11 2.7 1.62 4.24 1.79v4.03c-1.44-.05-2.89-.35-4.2-.97-.57-.26-1.1-.59-1.62-.93-.01 2.92.01 5.84-.02 8.75-.08 1.4-.54 2.79-1.35 3.94-1.31 1.92-3.58 3.17-5.91 3.21-1.43.08-2.86-.31-4.08-1.03-2.02-1.19-3.44-3.37-3.65-5.71-.02-.5-.03-1-.01-1.49.18-1.9 1.12-3.72 2.58-4.96 1.66-1.44 3.98-2.13 6.15-1.72.02 1.48-.04 2.96-.04 4.44-.99-.32-2.15-.23-3.02.37-.63.41-1.11 1.04-1.36 1.75-.21.51-.15 1.07-.14 1.61.24 1.64 1.82 3.02 3.5 2.87 1.12-.01 2.19-.66 2.77-1.61.19-.33.4-.67.41-1.06.1-1.79.06-3.57.07-5.36.01-4.03-.01-8.05.02-12.07z"/></svg>
                    </a>
                    <?php endif; ?>
                </div>
                <?php endif; ?>
            </div>
        </div>

        <?php if(!empty($gallery)): ?>
        <div class="pb-4 mt-2">
            <p class="text-[10px] font-bold text-gray-400 uppercase tracking-widest mb-2 flex items-center gap-1.5">
                <span class="material-symbols-outlined text-sm">photo_library</span> แกลลอรี่ร้านค้า
            </p>
            <div class="gallery-strip no-scrollbar">
                <?php foreach($gallery as $g_img): ?>
                <img src="<?php echo htmlspecialchars($g_img); ?>"
                     onclick="openGalleryLightbox('<?php echo htmlspecialchars(addslashes($g_img)); ?>')"
                     onerror="this.style.display='none'"
                     alt="">
                <?php endforeach; ?>
            </div>
        </div>
        <?php endif; ?>
    </div>
</div>

<div class="max-w-[1440px] mx-auto px-4 sm:px-6 md:px-8 py-6 md:py-8">
    <div class="flex flex-col sm:flex-row sm:items-center justify-between gap-3 mb-5">
        <div class="flex items-center gap-2 overflow-x-auto no-scrollbar pb-1">
            <?php
            $base = "seller.php?id=$seller_id&sort=$sort";
            $tabs = [
                ['', 'สินค้าทั้งหมด', $total_all],
                ['new',  'ของใหม่',   $count_new],
                ['used', 'มือสอง',   $count_used],
            ];
            foreach($tabs as [$val, $lbl, $cnt]):
                $is_active = $condition === $val;
                $url = $val ? "$base&condition=$val" : $base;
            ?>
            <a href="<?php echo $url; ?>"
               class="tab-pill <?php echo $is_active?'active':''; ?> shrink-0">
                <?php echo $lbl; ?>
                <span class="count"><?php echo $cnt; ?></span>
            </a>
            <?php endforeach; ?>
        </div>

        <div class="flex items-center gap-3 shrink-0">
            <span class="text-xs text-gray-400 hidden sm:block">
                พบ <strong class="text-gray-700"><?php echo number_format($total_products); ?></strong> รายการ
            </span>
            <div class="relative">
                <select class="sort-select" onchange="location.href=this.value">
                    <?php
                    $base_sort = "seller.php?id=$seller_id" . ($condition?"&condition=$condition":'');
                    $sorts = [
                        'newest'     => 'ล่าสุด',
                        'price_low'  => 'ราคาต่ำ → สูง',
                        'price_high' => 'ราคาสูง → ต่ำ',
                        'popular'    => 'แนะนำ',
                    ];
                    foreach($sorts as $v => $l):
                    ?>
                    <option value="<?php echo "$base_sort&sort=$v"; ?>" <?php echo $sort===$v?'selected':''; ?>>
                        <?php echo $l; ?>
                    </option>
                    <?php endforeach; ?>
                </select>
                <span class="material-symbols-outlined absolute right-3 top-1/2 -translate-y-1/2 text-gray-400 pointer-events-none text-base">expand_more</span>
            </div>
        </div>
    </div>

    <?php if(empty($products)): ?>
    <div class="bg-white rounded-[24px] py-20 text-center shadow-[0_2px_16px_rgba(0,0,0,0.04)]">
        <span class="material-symbols-outlined text-5xl text-gray-200 block mb-3 float-icon">inventory_2</span>
        <p class="text-gray-500 font-bold">ยังไม่มีสินค้า<?php echo $condition?'ประเภทนี้':''; ?>ในขณะนี้</p>
        <a href="seller.php?id=<?php echo $seller_id; ?>" class="inline-flex items-center gap-2 mt-4 text-sm text-[#e60000] font-bold hover:underline">
            ดูสินค้าทั้งหมด <span class="material-symbols-outlined text-base">arrow_forward</span>
        </a>
    </div>
    <?php else: ?>
    <div class="grid grid-cols-2 sm:grid-cols-3 md:grid-cols-4 xl:grid-cols-4 gap-3 md:gap-4">
        <?php foreach($products as $idx => $item):
            $imgs       = json_decode($item['images'], true);
            $thumb      = !empty($imgs) ? $imgs[0] : 'assets/images/no-image.png';
            $models     = json_decode($item['compatible_models'], true);
            $models_txt = !empty($models) ? implode(', ', $models) : 'Universal';
            $disc       = (!empty($item['original_price'])&&$item['original_price']>$item['price'])
                          ? round((1-$item['price']/$item['original_price'])*100) : 0;
        ?>
        <div class="product-card" style="animation:fadeUpIn .3s ease-out <?php echo $idx*0.04; ?>s both">
            <a href="product-detail.php?id=<?php echo $item['id']; ?>" class="block relative aspect-square bg-gray-100 overflow-hidden">
                <img src="<?php echo $thumb; ?>" class="w-full h-full object-cover transition-transform duration-500 hover:scale-110" loading="lazy" onerror="this.src='assets/images/no-image.png'" alt="<?php echo htmlspecialchars($item['name']); ?>">
                <div class="absolute top-2 left-2 flex flex-col gap-1">
                    <?php if($item['condition_type']=='new'): ?>
                    <span class="bg-emerald-500 text-white text-[9px] font-bold px-2 py-0.5 rounded shadow-sm">NEW</span>
                    <?php else: ?>
                    <span class="bg-amber-400 text-black text-[9px] font-bold px-2 py-0.5 rounded shadow-sm">USED <?php echo $item['condition_percent']; ?>%</span>
                    <?php endif; ?>
                    <?php if($item['is_verified']): ?>
                    <span class="bg-[#e60000]/90 text-white text-[9px] font-bold px-2 py-0.5 rounded-full flex items-center gap-0.5">
                        <span class="material-symbols-outlined text-[10px]">verified</span> GP
                    </span>
                    <?php endif; ?>
                    <?php if($disc>0): ?>
                    <span class="bg-gray-900/80 text-white text-[9px] font-bold px-2 py-0.5 rounded">-<?php echo $disc; ?>%</span>
                    <?php endif; ?>
                </div>
            </a>
            <div class="p-3 flex-1 flex flex-col">
                <p class="text-[9px] text-[#e60000] font-black uppercase tracking-wider mb-1"><?php echo htmlspecialchars($item['brand_name'] ?? 'GP Parts'); ?></p>
                <a href="product-detail.php?id=<?php echo $item['id']; ?>" class="text-sm font-bold text-gray-800 leading-snug line-clamp-2 mb-1 hover:text-[#e60000] transition-colors flex-1">
                    <?php echo htmlspecialchars($item['name']); ?>
                </a>
                <p class="text-[10px] text-gray-400 truncate mb-2.5">
                    <span class="material-symbols-outlined text-[10px] align-middle">category</span>
                    <?php echo htmlspecialchars($item['category_name'] ?? 'ทั่วไป'); ?> · <?php echo $models_txt; ?>
                </p>
                <div class="flex items-center justify-between border-t border-gray-50 pt-2.5 mt-auto">
                    <div>
                        <span class="text-base font-black text-gray-900">฿<?php echo number_format($item['price']); ?></span>
                        <?php if($disc>0): ?>
                        <p class="text-[10px] text-gray-400 line-through leading-none mt-0.5">฿<?php echo number_format($item['original_price']); ?></p>
                        <?php endif; ?>
                    </div>
                    <button onclick="addToCart(<?php echo $item['id']; ?>)" class="w-8 h-8 rounded-full bg-gray-100 hover:bg-[#e60000] text-gray-400 hover:text-white flex items-center justify-center transition-all shadow-sm active:scale-95">
                        <span class="material-symbols-outlined text-[18px]">add_shopping_cart</span>
                    </button>
                </div>
            </div>
        </div>
        <?php endforeach; ?>
    </div>

    <?php if($total_pages > 1): ?>
    <div class="flex items-center justify-center gap-1.5 mt-8 flex-wrap">
        <?php $base_pg = "seller.php?id=$seller_id&sort=$sort" . ($condition?"&condition=$condition":''); ?>
        <a href="<?php echo "$base_pg&page=".max(1,$page-1); ?>" class="page-btn <?php echo $page<=1?'disabled':''; ?>"><span class="material-symbols-outlined text-base">chevron_left</span></a>
        <?php
        $start = max(1, $page - 2); $end = min($total_pages, $start + 4);
        if ($end - $start < 4) $start = max(1, $end - 4);
        for ($i = $start; $i <= $end; $i++):
        ?>
        <a href="<?php echo "$base_pg&page=$i"; ?>" class="page-btn <?php echo $i===$page?'active':''; ?>"><?php echo $i; ?></a>
        <?php endfor; ?>
        <a href="<?php echo "$base_pg&page=".min($total_pages,$page+1); ?>" class="page-btn <?php echo $page>=$total_pages?'disabled':''; ?>"><span class="material-symbols-outlined text-base">chevron_right</span></a>
    </div>
    <?php endif; ?>
    <?php endif; ?>
</div>

<div class="bg-gray-50 border-t border-gray-200/60 pt-10 pb-16" id="reviews">
    <div class="max-w-[1440px] mx-auto px-4 sm:px-6 md:px-8">
        
        <div class="flex items-center gap-3 mb-8">
            <div class="w-12 h-12 bg-white rounded-full flex items-center justify-center shadow-sm text-amber-400">
                <span class="material-symbols-outlined text-2xl" style="font-variation-settings:'FILL' 1">stars</span>
            </div>
            <div>
                <h2 class="text-2xl font-black text-gray-900">รีวิวจากลูกค้า</h2>
                <p class="text-sm text-gray-500">ความคิดเห็นจากผู้ใช้งานจริงที่ซื้อสินค้าจากร้านนี้</p>
            </div>
        </div>

        <?php if($total_reviews === 0): ?>
        <div class="bg-white rounded-[24px] py-16 text-center border border-gray-100 shadow-sm">
            <span class="material-symbols-outlined text-6xl text-gray-200 block mb-4 float-icon">rate_review</span>
            <p class="text-gray-900 text-lg font-bold">ยังไม่มีรีวิวสำหรับร้านนี้</p>
            <p class="text-sm text-gray-400 mt-1">มาร่วมเป็นคนแรกที่รีวิวสินค้าจากร้านนี้กันเถอะ!</p>
        </div>
        <?php else: ?>
        <div class="grid grid-cols-1 lg:grid-cols-12 gap-8">

            <div class="lg:col-span-4 xl:col-span-3">
                <div class="bg-white rounded-[24px] shadow-sm border border-gray-100 p-8 sticky top-6">
                    
                    <div class="text-center mb-8">
                        <div class="inline-flex flex-col items-center justify-center w-32 h-32 rounded-full bg-gradient-to-b from-amber-50 to-white border border-amber-100/50 shadow-inner mb-4">
                            <span class="text-5xl font-black text-gray-900 tracking-tighter leading-none mb-1"><?php echo number_format($rating, 1); ?></span>
                            <span class="text-xs font-bold text-gray-400">เต็ม 5.0</span>
                        </div>
                        <div class="flex items-center justify-center gap-1 mb-2">
                            <?php
                            $full  = floor($rating);
                            $half  = ($rating - $full) >= 0.4;
                            for ($si=1; $si<=5; $si++):
                                if ($si <= $full) $star_ico = 'star';
                                elseif ($si == $full+1 && $half) $star_ico = 'star_half';
                                else $star_ico = 'star_border';
                            ?>
                            <span class="material-symbols-outlined text-2xl text-amber-400" style="font-variation-settings:'FILL' 1"><?php echo $star_ico; ?></span>
                            <?php endfor; ?>
                        </div>
                        <p class="text-sm text-gray-500 font-medium">จากทั้งหมด <strong class="text-gray-900"><?php echo number_format($total_reviews); ?></strong> รีวิว</p>
                    </div>

                    <div class="space-y-3">
                        <?php foreach([5,4,3,2,1] as $star): ?>
                        <?php
                        $cnt  = $breakdown[$star];
                        $pct  = $total_reviews > 0 ? round($cnt / $total_reviews * 100) : 0;
                        $bar_colors = [5=>'bg-emerald-400', 4=>'bg-green-400', 3=>'bg-yellow-400', 2=>'bg-orange-400', 1=>'bg-red-500'];
                        $bar_col = $bar_colors[$star];
                        ?>
                        <div class="flex items-center gap-3">
                            <div class="flex items-center gap-1 w-8 justify-end text-sm font-bold text-gray-600">
                                <?php echo $star; ?> <span class="material-symbols-outlined text-[12px] text-gray-400" style="font-variation-settings:'FILL' 1">star</span>
                            </div>
                            <div class="flex-1 h-2.5 bg-gray-100 rounded-full overflow-hidden">
                                <div class="h-full <?php echo $bar_col; ?> rounded-full transition-all duration-1000 ease-out" style="width:<?php echo $pct; ?>%"></div>
                            </div>
                            <span class="text-xs text-gray-400 font-medium w-8 text-right"><?php echo $cnt; ?></span>
                        </div>
                        <?php endforeach; ?>
                    </div>
                </div>
            </div>

            <div class="lg:col-span-8 xl:col-span-9 space-y-5">
                <?php foreach($reviews as $rev):
                    $rev_imgs = json_decode($rev['review_images'] ?? '[]', true);
                    $buyer_avatar = $rev['buyer_avatar'];
                    $buyer_initials = mb_substr($rev['buyer_name'] ?? 'U', 0, 1, 'UTF-8');
                    $star_labels = [1=>'ต้องปรับปรุงด่วน', 2=>'พอใช้ได้', 3=>'ปานกลาง', 4=>'ดีมาก', 5=>'ยอดเยี่ยมประทับใจ'];
                    $star_cls    = [1=>'text-red-500 bg-red-50', 2=>'text-orange-500 bg-orange-50', 3=>'text-yellow-600 bg-yellow-50', 4=>'text-green-600 bg-green-50', 5=>'text-emerald-600 bg-emerald-50'];
                ?>
                <div class="bg-white rounded-[24px] p-6 sm:p-8 border border-gray-100 shadow-[0_2px_10px_rgba(0,0,0,0.02)] transition-all hover:shadow-[0_8px_30px_rgba(0,0,0,0.06)]">
                    
                    <div class="flex flex-col sm:flex-row gap-5">
                        <div class="shrink-0 flex items-start">
                            <div class="w-14 h-14 rounded-full overflow-hidden bg-gray-100 border-2 border-white shadow-md flex items-center justify-center">
                                <?php if($buyer_avatar): ?>
                                <img src="<?php echo htmlspecialchars($buyer_avatar); ?>" class="w-full h-full object-cover" onerror="this.style.display='none'; this.nextSibling.style.display='flex'">
                                <span class="w-full h-full hidden items-center justify-center bg-gray-800 text-white text-lg font-black"><?php echo $buyer_initials; ?></span>
                                <?php else: ?>
                                <span class="text-lg font-black text-white bg-gray-800 w-full h-full flex items-center justify-center"><?php echo $buyer_initials; ?></span>
                                <?php endif; ?>
                            </div>
                        </div>

                        <div class="flex-1 min-w-0">
                            <div class="flex flex-col sm:flex-row sm:items-center justify-between gap-2 mb-2">
                                <div>
                                    <p class="font-bold text-gray-900 text-base">
                                        <?php
                                        $bname = $rev['buyer_name'] ?? 'ผู้ซื้อ';
                                        echo htmlspecialchars(mb_substr($bname, 0, 2, 'UTF-8') . str_repeat('*', max(2, mb_strlen($bname,'UTF-8')-2)));
                                        ?>
                                    </p>
                                    <div class="flex items-center gap-2 mt-1">
                                        <div class="flex items-center gap-0.5">
                                            <?php for($ss=1;$ss<=5;$ss++): ?>
                                            <span class="material-symbols-outlined text-[16px] <?= $ss<=$rev['rating']?'text-amber-400':'text-gray-200' ?>" style="font-variation-settings:'FILL' <?= $ss<=$rev['rating']?1:0 ?>">star</span>
                                            <?php endfor; ?>
                                        </div>
                                        <span class="text-[11px] font-bold px-2.5 py-0.5 rounded-full <?php echo $star_cls[$rev['rating']] ?? 'text-gray-500 bg-gray-100'; ?>">
                                            <?php echo $star_labels[$rev['rating']] ?? ''; ?>
                                        </span>
                                    </div>
                                </div>
                                <span class="text-xs text-gray-400 font-medium whitespace-nowrap bg-gray-50 px-3 py-1.5 rounded-full flex items-center gap-1">
                                    <span class="material-symbols-outlined text-[14px]">schedule</span>
                                    <?php echo date('d M Y', strtotime($rev['created_at'])); ?>
                                </span>
                            </div>

                            <div class="mt-4 mb-4">
                                <?php if(!empty($rev['comment'])): ?>
                                <p class="text-gray-700 leading-relaxed text-sm md:text-base">
                                    "<?php echo nl2br(htmlspecialchars($rev['comment'])); ?>"
                                </p>
                                <?php else: ?>
                                <p class="text-sm text-gray-400 italic">" ผู้ซื้อไม่ได้ระบุความคิดเห็น "</p>
                                <?php endif; ?>
                            </div>

                            <?php if(!empty($rev['product_name'])): ?>
                            <div class="mb-4 flex items-center">
                                <span class="inline-flex items-center gap-1.5 bg-blue-50 text-blue-600 hover:bg-blue-100 transition-colors cursor-default text-[11px] font-bold px-3 py-1.5 rounded-lg border border-blue-100/50">
                                    <span class="material-symbols-outlined text-[14px]">shopping_bag</span>
                                    สั่งซื้อ: <?php echo htmlspecialchars(mb_substr($rev['product_name'], 0, 50, 'UTF-8') . (mb_strlen($rev['product_name'],'UTF-8')>50?'…':'')); ?>
                                </span>
                            </div>
                            <?php endif; ?>

                            <?php if(!empty($rev_imgs)): ?>
                            <div class="flex gap-2.5 flex-wrap mt-2">
                                <?php foreach($rev_imgs as $ri): ?>
                                <div onclick="openGalleryLightbox('<?php echo htmlspecialchars(addslashes($ri)); ?>')"
                                     class="w-20 h-20 sm:w-24 sm:h-24 rounded-2xl overflow-hidden border border-gray-200 cursor-zoom-in group relative shadow-sm">
                                    <img src="<?php echo htmlspecialchars($ri); ?>" class="w-full h-full object-cover transition-transform duration-500 group-hover:scale-110">
                                    <div class="absolute inset-0 bg-black/40 opacity-0 group-hover:opacity-100 flex items-center justify-center transition-opacity duration-300">
                                        <span class="material-symbols-outlined text-white text-2xl drop-shadow-md">zoom_in</span>
                                    </div>
                                </div>
                                <?php endforeach; ?>
                            </div>
                            <?php endif; ?>

                        </div>
                    </div>
                </div>
                <?php endforeach; ?>

                <?php if($rev_total_pages > 1): ?>
                <div class="flex items-center justify-center gap-2 pt-6">
                    <?php $rev_base = "seller.php?id=$seller_id&sort=$sort" . ($condition?"&condition=$condition":'') . ($page>1?"&page=$page":'') . "#reviews"; ?>
                    <a href="<?php echo "$rev_base&rev_page=".max(1,$rev_page-1); ?>" class="w-10 h-10 rounded-full flex items-center justify-center bg-white border border-gray-200 text-gray-500 hover:border-[#e60000] hover:text-[#e60000] transition-all shadow-sm <?php echo $rev_page<=1?'opacity-50 pointer-events-none':''; ?>">
                        <span class="material-symbols-outlined text-lg">chevron_left</span>
                    </a>
                    <?php
                    $rs = max(1, $rev_page-2); $re = min($rev_total_pages, $rs+4);
                    if($re-$rs<4) $rs = max(1,$re-4);
                    for($ri=$rs;$ri<=$re;$ri++):
                    ?>
                    <a href="<?php echo "$rev_base&rev_page=$ri"; ?>" class="w-10 h-10 rounded-full flex items-center justify-center font-bold text-sm transition-all shadow-sm <?php echo $ri===$rev_page ? 'bg-[#e60000] text-white border-none' : 'bg-white border border-gray-200 text-gray-600 hover:border-[#e60000] hover:text-[#e60000]'; ?>"><?php echo $ri; ?></a>
                    <?php endfor; ?>
                    <a href="<?php echo "$rev_base&rev_page=".min($rev_total_pages,$rev_page+1); ?>" class="w-10 h-10 rounded-full flex items-center justify-center bg-white border border-gray-200 text-gray-500 hover:border-[#e60000] hover:text-[#e60000] transition-all shadow-sm <?php echo $rev_page>=$rev_total_pages?'opacity-50 pointer-events-none':''; ?>">
                        <span class="material-symbols-outlined text-lg">chevron_right</span>
                    </a>
                </div>
                <?php endif; ?>

            </div>
        </div>
        <?php endif; ?>

    </div>
</div>

<div class="sm:hidden fixed bottom-6 right-4 z-50">
    <a href="#" class="flex items-center gap-2 bg-[#e60000] text-white text-sm font-bold px-5 py-3 rounded-full shadow-xl shadow-red-500/30 transition-all active:scale-95">
        <span class="material-symbols-outlined">chat</span> ส่งข้อความ
    </a>
</div>

<div id="galleryLightbox" onclick="closeGalleryLightbox()"
     style="display:none;position:fixed;inset:0;background:rgba(15,23,42,.95);backdrop-filter:blur(10px);z-index:9999;align-items:center;justify-content:center;cursor:zoom-out"
     class="flex">
    <img id="galleryLbImg" src="" style="max-width:92vw;max-height:90vh;object-fit:contain;border-radius:16px;box-shadow:0 25px 50px -12px rgba(0,0,0,0.5);">
    <div class="absolute top-6 right-6 w-12 h-12 bg-white/10 rounded-full flex items-center justify-center text-white hover:bg-[#e60000] transition-colors cursor-pointer" onclick="closeGalleryLightbox()">
        <span class="material-symbols-outlined text-2xl">close</span>
    </div>
</div>

<script>
function openGalleryLightbox(src) {
    document.getElementById('galleryLbImg').src = src;
    document.getElementById('galleryLightbox').style.display = 'flex';
    document.body.style.overflow = 'hidden';
}
function closeGalleryLightbox() {
    document.getElementById('galleryLightbox').style.display = 'none';
    document.body.style.overflow = '';
}
document.addEventListener('keydown', e => { if(e.key==='Escape') closeGalleryLightbox(); });

function addToCart(productId) {
    fetch('api/cart.php', {
        method: 'POST',
        headers: { 'Content-Type': 'application/x-www-form-urlencoded' },
        body: 'action=add&product_id=' + productId
    })
    .then(r => r.json())
    .then(d => {
        if (d.success) {
            const btn = event.currentTarget;
            btn.classList.add('!bg-emerald-500','!text-white');
            btn.innerHTML = '<span class="material-symbols-outlined text-[18px]">check</span>';
            setTimeout(() => {
                btn.classList.remove('!bg-emerald-500','!text-white');
                btn.innerHTML = '<span class="material-symbols-outlined text-[18px]">add_shopping_cart</span>';
            }, 1200);
        }
    })
    .catch(() => {});
}
</script>

<?php require_once 'includes/footer.php'; ?>