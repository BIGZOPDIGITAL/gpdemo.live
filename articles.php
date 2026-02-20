<?php
/**
 * GP.Parts — Articles Listing Page
 */
session_start();
require_once 'config/config.php';
require_once 'config/database.php';
require_once 'includes/functions.php';

$category = $_GET['category'] ?? '';
$page     = max(1, (int)($_GET['page'] ?? 1));
$limit    = 9;
$offset   = ($page - 1) * $limit;

$where  = "WHERE status = 'active'";
$params = [];
if (!empty($category)) {
    $where .= " AND category = :cat";
    $params[':cat'] = $category;
}

try {
    $stmt = $pdo->prepare("SELECT COUNT(*) FROM articles $where");
    $stmt->execute($params);
    $total      = (int)$stmt->fetchColumn();
    $totalPages = (int)ceil($total / $limit);

    $sql = "SELECT id, title, category, cover_image, excerpt, author_name, published_at
            FROM articles $where ORDER BY published_at DESC LIMIT :lim OFFSET :off";
    $stmt = $pdo->prepare($sql);
    foreach ($params as $k => $v) $stmt->bindValue($k, $v);
    $stmt->bindValue(':lim', $limit, PDO::PARAM_INT);
    $stmt->bindValue(':off', $offset, PDO::PARAM_INT);
    $stmt->execute();
    $articles = $stmt->fetchAll(PDO::FETCH_ASSOC);
} catch(PDOException $e) {
    $articles = []; $total = 0; $totalPages = 1;
}

$page_title = "บทความ & เนื้อหา | GP.Parts";
$CATS = ['Tip & Trick', 'Review', 'Knowledge', 'News'];
$CAT_COLOR = [
    'Tip & Trick' => 'bg-blue-100 text-blue-700',
    'Review'      => 'bg-purple-100 text-purple-700',
    'Knowledge'   => 'bg-amber-100 text-amber-700',
    'News'        => 'bg-emerald-100 text-emerald-700',
];

require_once 'includes/header.php';
?>

<style>
    .article-card { transition: all .25s cubic-bezier(.4,0,.2,1); }
    .article-card:hover { transform: translateY(-4px); box-shadow: 0 20px 40px -12px rgba(0,0,0,.12); }
    .article-card:hover .article-img { transform: scale(1.06); }
    .article-img { transition: transform .5s cubic-bezier(.4,0,.2,1); }
    .cat-pill { transition: all .2s; }
    .cat-pill.active { background:#e60000 !important; color:#fff !important; border-color:#e60000 !important; }
    @keyframes fadeUp { from{opacity:0;transform:translateY(14px)} to{opacity:1;transform:translateY(0)} }
    .fade-up { animation: fadeUp .35s ease-out forwards; opacity:0; }
</style>

<main class="w-full max-w-[1440px] mx-auto px-3 sm:px-4 md:px-8 pb-16 md:pb-24 font-sans">

    <!-- Breadcrumb -->
    <nav class="flex items-center gap-2 text-xs text-gray-400 font-medium mt-5 mb-6 flex-wrap">
        <a href="index.php" class="hover:text-[#e60000] transition-colors flex items-center gap-1">
            <span class="material-symbols-outlined text-[14px]">home</span> หน้าหลัก
        </a>
        <span class="material-symbols-outlined text-[14px]">chevron_right</span>
        <?php if (!empty($category)): ?>
            <a href="articles.php" class="hover:text-[#e60000] transition-colors">บทความ</a>
            <span class="material-symbols-outlined text-[14px]">chevron_right</span>
            <span class="text-gray-700 font-bold"><?= htmlspecialchars($category) ?></span>
        <?php else: ?>
            <span class="text-gray-700 font-bold">บทความ</span>
        <?php endif; ?>
    </nav>

    <!-- Page Header -->
    <div class="mb-7">
        <h1 class="text-2xl sm:text-3xl font-black text-gray-900 tracking-tight">
            <?= !empty($category) ? htmlspecialchars($category) : 'บทความ & เนื้อหา' ?>
        </h1>
        <p class="text-gray-500 mt-1.5 text-sm">
            ความรู้ เทคนิค รีวิว สำหรับคนรักมอเตอร์ไซค์
            <?php if($total > 0): ?>
                <span class="text-gray-400">— <?= number_format($total) ?> บทความ</span>
            <?php endif; ?>
        </p>
    </div>

    <!-- Category Filter Pills -->
    <div class="flex items-center gap-2 flex-wrap mb-8">
        <a href="articles.php"
           class="cat-pill <?= empty($category) ? 'active' : 'bg-white border border-gray-200 text-gray-500' ?> px-4 py-2 rounded-full text-xs font-bold shadow-sm">
            ทั้งหมด
        </a>
        <?php foreach($CATS as $c): ?>
        <a href="articles.php?category=<?= urlencode($c) ?>"
           class="cat-pill <?= $category === $c ? 'active' : 'bg-white border border-gray-200 text-gray-500' ?> px-4 py-2 rounded-full text-xs font-bold shadow-sm">
            <?= $c ?>
        </a>
        <?php endforeach; ?>
    </div>

    <!-- Grid 3 cols -->
    <?php if (empty($articles)): ?>
    <div class="text-center py-24 text-gray-400">
        <span class="material-symbols-outlined text-5xl block mb-3 text-gray-200">article</span>
        <p class="font-bold text-lg">ยังไม่มีบทความในหมวดนี้</p>
    </div>
    <?php else: ?>

    <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-3 gap-5 md:gap-6">
        <?php foreach($articles as $i => $art):
            $img    = !empty($art['cover_image']) ? $art['cover_image'] : 'assets/images/no-image.png';
            $catCls = $CAT_COLOR[$art['category'] ?? ''] ?? 'bg-gray-100 text-gray-600';
            $date   = !empty($art['published_at']) ? date('d M Y', strtotime($art['published_at'])) : '';
        ?>
        <a href="article-detail.php?id=<?= $art['id'] ?>"
           class="article-card group bg-white rounded-2xl md:rounded-[24px] overflow-hidden border border-gray-100 shadow-sm flex flex-col fade-up"
           style="animation-delay:<?= $i * 0.05 ?>s">

            <div class="aspect-video overflow-hidden bg-gray-100 relative">
                <img src="<?= htmlspecialchars($img) ?>" alt="<?= htmlspecialchars($art['title']) ?>"
                     class="article-img w-full h-full object-cover" loading="lazy"
                     onerror="this.src='assets/images/no-image.png'">
                <?php if(!empty($art['category'])): ?>
                <span class="absolute top-3 left-3 text-[10px] font-bold px-3 py-1 rounded-full shadow-sm bg-white/90 text-gray-700">
                    <?= htmlspecialchars($art['category']) ?>
                </span>
                <?php endif; ?>
            </div>

            <div class="p-5 flex flex-col flex-1">
                <h3 class="font-bold text-sm md:text-base text-gray-800 leading-snug line-clamp-2 mb-2 group-hover:text-[#e60000] transition-colors flex-1">
                    <?= htmlspecialchars($art['title']) ?>
                </h3>
                <?php if(!empty($art['excerpt'])): ?>
                <p class="text-xs text-gray-400 line-clamp-2 mb-3 leading-relaxed"><?= htmlspecialchars($art['excerpt']) ?></p>
                <?php endif; ?>
                <div class="flex items-center justify-between mt-auto pt-3 border-t border-gray-50">
                    <span class="text-xs text-gray-400"><?= $date ?></span>
                    <span class="text-[#e60000] text-xs font-bold flex items-center gap-1 group-hover:gap-2 transition-all">
                        อ่าน <span class="material-symbols-outlined text-[14px]">arrow_forward</span>
                    </span>
                </div>
            </div>
        </a>
        <?php endforeach; ?>
    </div>

    <!-- Pagination -->
    <?php if ($totalPages > 1): ?>
    <div class="flex justify-center items-center gap-2 mt-12 flex-wrap">
        <?php if ($page > 1): ?>
        <a href="?<?= http_build_query(array_merge($_GET, ['page' => $page - 1])) ?>"
           class="px-5 py-2.5 rounded-full text-sm font-bold bg-white border border-gray-200 text-gray-500 hover:bg-gray-50 shadow-sm transition-all">← ก่อนหน้า</a>
        <?php endif; ?>
        <?php
        $start = max(1, $page - 2); $end = min($totalPages, $start + 4);
        if ($end - $start < 4) $start = max(1, $end - 4);
        for ($p = $start; $p <= $end; $p++):
        ?>
        <a href="?<?= http_build_query(array_merge($_GET, ['page' => $p])) ?>"
           class="w-10 h-10 rounded-full text-sm font-bold flex items-center justify-center transition-all <?= $p === $page ? 'bg-[#e60000] text-white' : 'bg-white border border-gray-200 text-gray-500 hover:bg-gray-50' ?>">
            <?= $p ?>
        </a>
        <?php endfor; ?>
        <?php if ($page < $totalPages): ?>
        <a href="?<?= http_build_query(array_merge($_GET, ['page' => $page + 1])) ?>"
           class="px-5 py-2.5 rounded-full text-sm font-bold bg-white border border-gray-200 text-gray-500 hover:bg-gray-50 shadow-sm transition-all">ถัดไป →</a>
        <?php endif; ?>
    </div>
    <?php endif; ?>

    <?php endif; ?>
</main>

<?php require_once 'includes/footer.php'; ?>
