<?php
/**
 * GP.Parts — Promotion Detail Page
 */
session_start();
require_once 'config/config.php';
require_once 'config/database.php';
require_once 'includes/functions.php';

$promo_id = (int)($_GET['id'] ?? 0);

try {
    $stmt = $pdo->prepare("SELECT * FROM promotions WHERE id = ? AND status = 'active'");
    $stmt->execute([$promo_id]);
    $promo = $stmt->fetch();
    if (!$promo) { header("Location: promotions.php"); exit(); }

    // Gallery images
    $stmt_imgs = $pdo->prepare("SELECT * FROM promotion_images WHERE promo_id = ? ORDER BY sort_order ASC");
    $stmt_imgs->execute([$promo_id]);
    $gallery = $stmt_imgs->fetchAll(PDO::FETCH_ASSOC);

    // Other active promos (ไม่รวมอันนี้)
    $others = $pdo->prepare("SELECT id, title, subtitle, cover_image, end_date
                              FROM promotions WHERE status = 'active' AND id != ?
                              ORDER BY sort_order ASC LIMIT 4");
    $others->execute([$promo_id]);
    $others = $others->fetchAll(PDO::FETCH_ASSOC);

} catch(PDOException $e) { header("Location: promotions.php"); exit(); }

$now       = date('Y-m-d H:i:s');
$isExpired = !empty($promo['end_date']) && $promo['end_date'] < $now;
$startFmt  = !empty($promo['start_date']) ? date('d/m/Y H:i', strtotime($promo['start_date'])) : null;
$endFmt    = !empty($promo['end_date'])   ? date('d/m/Y H:i', strtotime($promo['end_date']))   : null;
$coverImg  = !empty($promo['cover_image']) ? $promo['cover_image'] : null;

$page_title = htmlspecialchars($promo['title']) . " | GP.Parts";
require_once 'includes/header.php';
?>

<style>
    #lightbox { display:none; position:fixed; inset:0; background:rgba(0,0,0,.93); z-index:9999; align-items:center; justify-content:center; cursor:zoom-out; }
    #lightbox.active { display:flex; }
    #lightbox img { max-width:92vw; max-height:90vh; object-fit:contain; border-radius:16px; }
    #lb-close { position:absolute; top:20px; right:22px; color:#fff; cursor:pointer; background:rgba(255,255,255,.1); border-radius:50%; padding:4px; display:flex; align-items:center; justify-content:center; transition:.15s; }
    #lb-close:hover { background:rgba(255,255,255,.2); }
    .gallery-thumb { transition:all .2s; cursor:pointer; }
    .gallery-thumb:hover { opacity:.8; transform:scale(.97); }
    @keyframes fadeUp { from{opacity:0;transform:translateY(12px)} to{opacity:1;transform:translateY(0)} }
    .fade-up { animation: fadeUp .35s ease-out forwards; }
    .other-card { transition: all .2s; }
    .other-card:hover { transform:translateY(-3px); box-shadow:0 12px 30px -8px rgba(0,0,0,.1); }
    .other-card:hover img { transform:scale(1.05); }
    .other-card img { transition:transform .4s; }
</style>

<main class="w-full max-w-[1440px] mx-auto px-3 sm:px-4 md:px-8 pb-16 md:pb-24 font-sans">

    <!-- Breadcrumb -->
    <nav class="flex items-center gap-2 text-xs text-gray-400 font-medium mt-5 mb-6 flex-wrap">
        <a href="index.php" class="hover:text-[#e60000] transition-colors flex items-center gap-1">
             หน้าแรก
        </a>
        <span class="material-symbols-outlined text-[14px]">chevron_right</span>
        <a href="promotions.php" class="hover:text-[#e60000] transition-colors">โปรโมชั่น</a>
        <span class="material-symbols-outlined text-[14px]">chevron_right</span>
        <span class="text-gray-700 font-bold line-clamp-1 max-w-[200px]"><?= htmlspecialchars($promo['title']) ?></span>
    </nav>

    <div class="flex flex-col lg:flex-row gap-8">

        <!-- ===== MAIN ===== -->
        <div class="flex-1 min-w-0">

            <!-- Cover Image -->
            <?php if ($coverImg): ?>
            <div class="w-full rounded-2xl md:rounded-[28px] overflow-hidden bg-gray-100 mb-8 shadow-sm fade-up relative <?= $isExpired ? 'opacity-70 grayscale' : '' ?>"
                 style="">
                <img src="<?= htmlspecialchars($coverImg) ?>" alt="<?= htmlspecialchars($promo['title']) ?>"
                     class="w-full h-full object-cover"
                     onerror="this.src='assets/images/no-image.png'">
                <?php if ($isExpired): ?>
                <div class="absolute inset-0 bg-black/20 flex items-center justify-center">
                    <span class="bg-gray-800/80 text-white text-sm font-black px-6 py-2 rounded-full backdrop-blur">โปรโมชั่นสิ้นสุดแล้ว</span>
                </div>
                <?php endif; ?>
            </div>
            <?php endif; ?>

            <!-- Header -->
            <div class="mb-8 fade-up">

                <!-- Status + Date chips -->
                <div class="flex items-center gap-3 mb-4 flex-wrap">
                    <?php if ($isExpired): ?>
                    <span class="text-[11px] font-bold px-3 py-1 rounded-full bg-gray-100 text-gray-500">หมดอายุ</span>
                    <?php else: ?>
                    <span class="text-[11px] font-bold px-3 py-1 rounded-full bg-[#e60000] text-white">🔥 กำลังแสดง</span>
                    <?php endif; ?>
                    <?php if ($startFmt): ?>
                    <span class="flex items-center gap-1 text-xs text-gray-400">
                        <span class="material-symbols-outlined text-[14px]">calendar_today</span> เริ่ม <?= $startFmt ?> น.
                    </span>
                    <?php endif; ?>
                    <?php if ($endFmt): ?>
                    <span class="flex items-center gap-1 text-xs <?= $isExpired ? 'text-gray-400' : 'text-orange-500 font-bold' ?>">
                        <span class="material-symbols-outlined text-[14px]">event_busy</span> สิ้นสุด <?= $endFmt ?> น.
                    </span>
                    <?php endif; ?>
                </div>

                <h1 class="text-2xl sm:text-3xl md:text-4xl font-black text-gray-900 leading-tight tracking-tight mb-3">
                    <?= htmlspecialchars($promo['title']) ?>
                </h1>
                <?php if(!empty($promo['subtitle'])): ?>
                <p class="text-gray-500 text-base md:text-lg"><?= htmlspecialchars($promo['subtitle']) ?></p>
                <?php endif; ?>
            </div>


            <!-- Gallery (ถ้ามีมากกว่า 1 รูป) -->
            <?php if (count($gallery) > 1): ?>
            <div class="bg-white rounded-2xl md:rounded-[24px] p-6 md:p-8 shadow-sm border border-gray-50 mb-8 fade-up">
                <h3 class="text-base font-black text-gray-800 mb-4 flex items-center gap-2">
                    <span class="material-symbols-outlined text-[#e60000]">photo_library</span> รูปภาพโปรโมชั่น
                </h3>
                <div class="grid grid-cols-2 sm:grid-cols-3 gap-3">
                    <?php foreach($gallery as $gimg): ?>
                    <div class="gallery-thumb aspect-video rounded-xl overflow-hidden bg-gray-100"
                         onclick="openLightbox('<?= htmlspecialchars($gimg['image_path']) ?>')">
                        <img src="<?= htmlspecialchars($gimg['image_path']) ?>"
                             alt="<?= htmlspecialchars($gimg['alt_text'] ?? '') ?>"
                             class="w-full h-full object-cover" loading="lazy"
                             onerror="this.src='assets/images/no-image.png'">
                    </div>
                    <?php endforeach; ?>
                </div>
            </div>
            <?php endif; ?>

        </div><!-- end main -->

        <!-- ===== SIDEBAR ===== -->
        <?php if (!empty($others)): ?>
        <aside class="lg:w-72 xl:w-80 shrink-0">
            <div class="bg-white rounded-2xl md:rounded-[24px] p-6 shadow-sm border border-gray-50 sticky top-24">
                <h3 class="text-base font-black text-gray-800 mb-5 flex items-center gap-2">
                    <span class="material-symbols-outlined text-[#e60000]">local_offer</span> โปรโมชั่นอื่น ๆ
                </h3>
                <div class="space-y-4">
                    <?php foreach($others as $o):
                        $oImg    = !empty($o['cover_image']) ? $o['cover_image'] : 'assets/images/no-image.png';
                        $oEndFmt = !empty($o['end_date']) ? date('d/m/Y', strtotime($o['end_date'])) : null;
                        $oExpire = $oEndFmt && $o['end_date'] < $now;
                    ?>
                    <a href="promotion-detail.php?id=<?= $o['id'] ?>"
                       class="other-card group flex gap-3 rounded-2xl p-2 -mx-2 <?= $oExpire ? 'opacity-50' : '' ?>">
                        <div class="w-16 h-16 rounded-xl overflow-hidden bg-gray-100 shrink-0">
                            <img src="<?= htmlspecialchars($oImg) ?>" alt=""
                                 class="w-full h-full object-cover <?= $oExpire ? 'grayscale' : '' ?>"
                                 loading="lazy" onerror="this.src='assets/images/no-image.png'">
                        </div>
                        <div class="flex-1 min-w-0">
                            <p class="text-xs font-bold text-gray-700 leading-snug line-clamp-2 group-hover:text-[#e60000] transition-colors">
                                <?= htmlspecialchars($o['title']) ?>
                            </p>
                            <?php if ($oEndFmt): ?>
                            <span class="text-[10px] text-gray-400 mt-1 block">ถึง <?= $oEndFmt ?></span>
                            <?php endif; ?>
                        </div>
                    </a>
                    <?php endforeach; ?>
                </div>
                <a href="promotions.php" class="block mt-5 text-center text-sm font-bold text-[#e60000] hover:underline">
                    ดูโปรโมชั่นทั้งหมด →
                </a>
            </div>
        </aside>
        <?php endif; ?>

    </div>
</main>

<!-- Lightbox -->
<div id="lightbox" onclick="closeLightbox()">
    <div id="lb-close"><span class="material-symbols-outlined text-xl">close</span></div>
    <img id="lb-img" src="" alt="">
</div>

<script>
function openLightbox(src) {
    document.getElementById('lb-img').src = src;
    document.getElementById('lightbox').classList.add('active');
    document.body.style.overflow = 'hidden';
}
function closeLightbox() {
    document.getElementById('lightbox').classList.remove('active');
    document.body.style.overflow = '';
}
document.addEventListener('keydown', e => { if (e.key === 'Escape') closeLightbox(); });
</script>

<?php require_once 'includes/footer.php'; ?>
