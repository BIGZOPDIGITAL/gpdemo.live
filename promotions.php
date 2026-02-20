<?php
/**
 * GP.Parts — Promotions Listing Page
 */
session_start();
require_once 'config/config.php';
require_once 'config/database.php';
require_once 'includes/functions.php';

try {
    $now    = date('Y-m-d H:i:s');
    $promos = $pdo->query("
        SELECT * FROM promotions WHERE status = 'active'
        ORDER BY sort_order ASC, created_at DESC
    ")->fetchAll(PDO::FETCH_ASSOC);
} catch(PDOException $e) { $promos = []; }

$page_title = "โปรโมชั่น & ส่วนลด | GP.Parts";
require_once 'includes/header.php';
?>

<style>
    .promo-card { transition: all .25s cubic-bezier(.4,0,.2,1); }
    .promo-card:hover { transform: translateY(-4px); box-shadow: 0 20px 40px -12px rgba(0,0,0,.12); }
    .promo-card:hover .promo-img { transform: scale(1.06); }
    .promo-img { transition: transform .5s cubic-bezier(.4,0,.2,1); }
    @keyframes fadeUp { from{opacity:0;transform:translateY(14px)} to{opacity:1;transform:translateY(0)} }
    .fade-up { animation: fadeUp .35s ease-out forwards; opacity:0; }
</style>

<main class="w-full max-w-[1440px] mx-auto px-3 sm:px-4 md:px-8 pb-16 md:pb-24 font-sans">

    <!-- Breadcrumb -->
    <nav class="flex items-center gap-2 text-xs text-gray-400 font-medium mt-5 mb-6">
        <a href="index.php" class="hover:text-[#e60000] transition-colors flex items-center gap-1">
            <span class="material-symbols-outlined text-[14px]">home</span> หน้าหลัก
        </a>
        <span class="material-symbols-outlined text-[14px]">chevron_right</span>
        <span class="text-gray-700 font-bold">โปรโมชั่น</span>
    </nav>

    <!-- Page Header -->
    <div class="mb-8">
        <h1 class="text-2xl sm:text-3xl font-black text-gray-900 tracking-tight">โปรโมชั่น & ส่วนลด</h1>
        <p class="text-gray-500 mt-1.5 text-sm">ดีลพิเศษและโปรโมชั่นล่าสุดจาก GP.Parts</p>
    </div>

    <?php if (empty($promos)): ?>
    <div class="text-center py-24 text-gray-400">
        <span class="material-symbols-outlined text-5xl block mb-3 text-gray-200">local_offer</span>
        <p class="font-bold text-lg">ยังไม่มีโปรโมชั่นในขณะนี้</p>
        <p class="text-sm mt-1">กลับมาเช็คใหม่เร็ว ๆ นี้นะครับ</p>
    </div>
    <?php else: ?>

    <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-3 gap-5 md:gap-6">
        <?php foreach($promos as $i => $p):
            $img     = !empty($p['cover_image']) ? $p['cover_image'] : 'assets/images/no-image.png';
            $endDate = !empty($p['end_date']) ? date('d/m/Y', strtotime($p['end_date'])) : null;
            $isExpired   = $endDate && $p['end_date'] < $now;
            $isUpcoming  = !empty($p['start_date']) && $p['start_date'] > $now;
        ?>
        <a href="promotion-detail.php?id=<?= $p['id'] ?>"
           class="promo-card group bg-white rounded-2xl md:rounded-[24px] overflow-hidden border border-gray-100 shadow-sm flex flex-col fade-up <?= $isExpired ? 'opacity-50' : '' ?>"
           style="animation-delay:<?= $i * 0.05 ?>s">

            <div class="aspect-video overflow-hidden bg-gray-100 relative">
                <img src="<?= htmlspecialchars($img) ?>" alt="<?= htmlspecialchars($p['title']) ?>"
                     class="promo-img w-full h-full object-cover <?= $isExpired ? 'grayscale' : '' ?>"
                     loading="lazy" onerror="this.src='assets/images/no-image.png'">

                <!-- Status badge -->
                <?php if ($isExpired): ?>
                <span class="absolute top-3 left-3 bg-gray-500 text-white text-[10px] font-bold px-3 py-1 rounded-full shadow-sm">หมดอายุ</span>
                <?php elseif ($isUpcoming): ?>
                <span class="absolute top-3 left-3 bg-blue-500 text-white text-[10px] font-bold px-3 py-1 rounded-full shadow-sm">เร็ว ๆ นี้</span>
                <?php else: ?>
                <span class="absolute top-3 left-3 bg-[#e60000] text-white text-[10px] font-bold px-3 py-1 rounded-full shadow-sm">🔥 กำลังแสดง</span>
                <?php endif; ?>
            </div>

            <div class="p-5 flex flex-col flex-1">
                <h3 class="font-bold text-sm md:text-base text-gray-800 leading-snug line-clamp-2 mb-1.5 group-hover:text-[#e60000] transition-colors flex-1">
                    <?= htmlspecialchars($p['title']) ?>
                </h3>
                <?php if(!empty($p['subtitle'])): ?>
                <p class="text-xs text-gray-400 mb-3"><?= htmlspecialchars($p['subtitle']) ?></p>
                <?php endif; ?>
                <div class="flex items-center justify-between mt-auto pt-3 border-t border-gray-50">
                    <?php if ($endDate): ?>
                    <span class="text-[10px] text-gray-400 flex items-center gap-1">
                        <span class="material-symbols-outlined text-[13px]">event_busy</span>
                        <?= $isExpired ? 'สิ้นสุด ' : 'ถึง ' ?><?= $endDate ?>
                    </span>
                    <?php elseif ($isUpcoming && !empty($p['start_date'])): ?>
                    <span class="text-[10px] text-blue-500 font-bold flex items-center gap-1">
                        <span class="material-symbols-outlined text-[13px]">calendar_today</span>
                        เริ่ม <?= date('d/m/Y', strtotime($p['start_date'])) ?>
                    </span>
                    <?php else: ?>
                    <span class="text-[10px] text-emerald-600 font-bold">ไม่มีกำหนด</span>
                    <?php endif; ?>
                    <span class="text-[#e60000] text-xs font-bold flex items-center gap-1 group-hover:gap-2 transition-all">
                        ดูรายละเอียด <span class="material-symbols-outlined text-[14px]">arrow_forward</span>
                    </span>
                </div>
            </div>
        </a>
        <?php endforeach; ?>
    </div>

    <?php endif; ?>
</main>

<?php require_once 'includes/footer.php'; ?>
