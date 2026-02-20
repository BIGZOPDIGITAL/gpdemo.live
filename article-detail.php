<?php
/**
 * GP.Parts — Article Detail Page
 */
session_start();
require_once 'config/config.php';
require_once 'config/database.php';
require_once 'includes/functions.php';

$article_id = (int)($_GET['id'] ?? 0);

try {
    $stmt = $pdo->prepare("SELECT * FROM articles WHERE id = ? AND status = 'active'");
    $stmt->execute([$article_id]);
    $article = $stmt->fetch();
    if (!$article) { header("Location: articles.php"); exit(); }

    // เพิ่ม view count
    $pdo->prepare("UPDATE articles SET view_count = view_count + 1 WHERE id = ?")->execute([$article_id]);

    // Gallery images
    $stmt_imgs = $pdo->prepare("SELECT * FROM article_images WHERE article_id = ? ORDER BY sort_order ASC");
    $stmt_imgs->execute([$article_id]);
    $gallery = $stmt_imgs->fetchAll(PDO::FETCH_ASSOC);

    // Related articles (หมวดเดียวกัน ยกเว้นอันนี้)
    $stmt_rel = $pdo->prepare("SELECT id, title, cover_image, category, published_at, excerpt
                                FROM articles
                                WHERE status = 'active' AND id != ? AND category = ?
                                ORDER BY published_at DESC LIMIT 3");
    $stmt_rel->execute([$article_id, $article['category']]);
    $related = $stmt_rel->fetchAll(PDO::FETCH_ASSOC);

    // ถ้า related น้อย ดึงเพิ่มจากทั้งหมด
    if (count($related) < 3) {
        $existing_ids = array_column($related, 'id');
        $existing_ids[] = $article_id;
        $placeholders = implode(',', array_fill(0, count($existing_ids), '?'));
        $stmt_more = $pdo->prepare("SELECT id, title, cover_image, category, published_at, excerpt
                                    FROM articles WHERE status = 'active' AND id NOT IN ($placeholders)
                                    ORDER BY published_at DESC LIMIT " . (3 - count($related)));
        $stmt_more->execute($existing_ids);
        $related = array_merge($related, $stmt_more->fetchAll(PDO::FETCH_ASSOC));
    }

} catch(PDOException $e) { header("Location: articles.php"); exit(); }

$page_title = htmlspecialchars($article['title']) . " | GP.Parts";

$CAT_COLOR = [
    'Tip & Trick' => 'bg-blue-100 text-blue-700',
    'Review'      => 'bg-purple-100 text-purple-700',
    'Knowledge'   => 'bg-amber-100 text-amber-700',
    'News'        => 'bg-emerald-100 text-emerald-700',
];
$catCls  = $CAT_COLOR[$article['category'] ?? ''] ?? 'bg-gray-100 text-gray-600';
$pubDate = !empty($article['published_at']) ? date('d F Y', strtotime($article['published_at'])) : '';
$coverImg = !empty($article['cover_image']) ? $article['cover_image'] : null;

require_once 'includes/header.php';
?>

<style>
    /* Article content typography */
    .article-content { color: #374151; line-height: 1.85; font-size: 1rem; }
    .article-content h1, .article-content h2, .article-content h3,
    .article-content h4, .article-content h5 { font-weight: 800; color: #111827; margin: 1.8em 0 .6em; line-height:1.3; }
    .article-content h2 { font-size: 1.4rem; border-left: 4px solid #e60000; padding-left: 12px; }
    .article-content h3 { font-size: 1.15rem; }
    .article-content p { margin: .9em 0; }
    .article-content ul, .article-content ol { padding-left: 1.5em; margin: .8em 0; }
    .article-content li { margin: .4em 0; }
    .article-content img { border-radius: 16px; max-width: 100%; height: auto; margin: 1.5em 0; box-shadow: 0 4px 20px rgba(0,0,0,.08); }
    .article-content a { color: #e60000; text-decoration: underline; }
    .article-content blockquote { border-left: 4px solid #e60000; background: #fff5f5; padding: 12px 16px; margin: 1.2em 0; border-radius: 0 12px 12px 0; color: #6b7280; font-style: italic; }
    .article-content table { width: 100%; border-collapse: collapse; margin: 1.2em 0; border-radius: 12px; overflow:hidden; }
    .article-content th { background: #f8fafc; font-weight: 700; padding: 10px 14px; border-bottom: 2px solid #e5e7eb; }
    .article-content td { padding: 10px 14px; border-bottom: 1px solid #f3f4f6; }
    .article-content tr:last-child td { border-bottom: none; }
    .article-content pre { background:#1e293b; color:#e2e8f0; padding:16px; border-radius:12px; overflow-x:auto; font-size:.875rem; }
    .article-content code { background:#f1f5f9; padding:2px 6px; border-radius:6px; font-size:.875rem; color:#e60000; }

    /* Gallery lightbox */
    #lightbox { display:none; position:fixed; inset:0; background:rgba(0,0,0,.93); z-index:9999; align-items:center; justify-content:center; cursor:zoom-out; }
    #lightbox.active { display:flex; }
    #lightbox img { max-width:92vw; max-height:90vh; object-fit:contain; border-radius:16px; }
    #lb-close { position:absolute; top:20px; right:22px; color:#fff; cursor:pointer; background:rgba(255,255,255,.1); border-radius:50%; padding:4px; display:flex; align-items:center; justify-content:center; transition:.15s; }
    #lb-close:hover { background:rgba(255,255,255,.2); }

    .gallery-thumb { transition:all .2s; cursor:pointer; }
    .gallery-thumb:hover { opacity:.8; transform:scale(.97); }

    @keyframes fadeUp { from{opacity:0;transform:translateY(12px)} to{opacity:1;transform:translateY(0)} }
    .fade-up { animation: fadeUp .35s ease-out forwards; }
</style>

<main class="w-full max-w-[1440px] mx-auto px-3 sm:px-4 md:px-8 pb-16 md:pb-24 font-sans">

    <!-- Breadcrumb -->
    <nav class="flex items-center gap-2 text-xs text-gray-400 font-medium mt-5 mb-6 flex-wrap">
        <a href="index.php" class="hover:text-[#e60000] transition-colors flex items-center gap-1">
             หน้าแรก
        </a>
        <span class="material-symbols-outlined text-[14px]">chevron_right</span>
        <a href="articles.php" class="hover:text-[#e60000] transition-colors">บทความ</a>
        <?php if(!empty($article['category'])): ?>
        <span class="material-symbols-outlined text-[14px]">chevron_right</span>
        <a href="articles.php?category=<?= urlencode($article['category']) ?>" class="hover:text-[#e60000] transition-colors">
            <?= htmlspecialchars($article['category']) ?>
        </a>
        <?php endif; ?>
        <span class="material-symbols-outlined text-[14px]">chevron_right</span>
        <span class="text-gray-700 font-bold line-clamp-1 max-w-[200px]"><?= htmlspecialchars($article['title']) ?></span>
    </nav>

    <div class="flex flex-col lg:flex-row gap-8">

        <!-- ===== MAIN CONTENT ===== -->
        <div class="flex-1 min-w-0">

            <!-- Cover Image -->
            <?php if ($coverImg): ?>
            <div class="rounded-2xl md:rounded-[28px] overflow-hidden aspect-video bg-gray-100 mb-8 shadow-sm fade-up">
                <img src="<?= htmlspecialchars($coverImg) ?>" alt="<?= htmlspecialchars($article['title']) ?>"
                     class="w-full h-full object-cover"
                     onerror="this.src='assets/images/no-image.png'">
            </div>
            <?php endif; ?>

            <!-- Article Header -->
            <div class="mb-8 fade-up">
                <div class="flex items-center gap-3 mb-4 flex-wrap">
                    <?php if(!empty($article['category'])): ?>
                    <span class="text-[11px] font-bold px-3 py-1 rounded-full <?= $catCls ?>"><?= htmlspecialchars($article['category']) ?></span>
                    <?php endif; ?>
                    <?php if($pubDate): ?>
                    <span class="flex items-center gap-1 text-xs text-gray-400">
                        <span class="material-symbols-outlined text-[14px]">calendar_today</span><?= $pubDate ?>
                    </span>
                    <?php endif; ?>
                    <span class="flex items-center gap-1 text-xs text-gray-400">
                        <span class="material-symbols-outlined text-[14px]">visibility</span>
                        <?= number_format($article['view_count'] ?? 0) ?> views
                    </span>
                </div>

                <h1 class="text-2xl sm:text-3xl md:text-4xl font-black text-gray-900 leading-tight tracking-tight mb-4">
                    <?= htmlspecialchars($article['title']) ?>
                </h1>

                <?php if(!empty($article['excerpt'])): ?>
                <p class="text-gray-500 text-base md:text-lg leading-relaxed border-l-4 border-[#e60000] pl-4 italic">
                    <?= htmlspecialchars($article['excerpt']) ?>
                </p>
                <?php endif; ?>

                <!-- Author -->
                <?php if(!empty($article['author_name'])): ?>
                <div class="flex items-center gap-3 mt-5 pt-5 border-t border-gray-100">
                    <div class="w-9 h-9 rounded-full bg-[#e60000] flex items-center justify-center text-white font-black text-sm">
                        <?= mb_substr($article['author_name'], 0, 1) ?>
                    </div>
                    <div>
                        <p class="text-sm font-bold text-gray-700"><?= htmlspecialchars($article['author_name']) ?></p>
                        <p class="text-xs text-gray-400">GP.Parts</p>
                    </div>
                </div>
                <?php endif; ?>
            </div>

            <!-- Article Content -->
            <div class="bg-white rounded-2xl md:rounded-[24px] p-6 md:p-10 shadow-sm border border-gray-50 mb-8 fade-up">
                <div class="article-content">
                    <?= $article['content'] ?>
                </div>
            </div>

            <!-- Photo Gallery (ถ้ามีรูปมากกว่า 1) -->
            <?php if (count($gallery) > 1): ?>
            <div class="bg-white rounded-2xl md:rounded-[24px] p-6 md:p-8 shadow-sm border border-gray-50 mb-8 fade-up">
                <h3 class="text-base font-black text-gray-800 mb-4 flex items-center gap-2">
                    <span class="material-symbols-outlined text-[#e60000]">photo_library</span> แกลเลอรี่รูปภาพ
                </h3>
                <div class="grid grid-cols-2 sm:grid-cols-3 gap-3">
                    <?php foreach($gallery as $gi => $gimg): ?>
                    <div class="gallery-thumb aspect-video rounded-xl overflow-hidden bg-gray-100"
                         onclick="openLightbox('<?= htmlspecialchars($gimg['image_path']) ?>')">
                        <img src="<?= htmlspecialchars($gimg['image_path']) ?>"
                             alt="<?= htmlspecialchars($gimg['alt_text'] ?? '') ?>"
                             class="w-full h-full object-cover"
                             loading="lazy"
                             onerror="this.src='assets/images/no-image.png'">
                    </div>
                    <?php endforeach; ?>
                </div>
            </div>
            <?php endif; ?>


        </div><!-- end main content -->

        <!-- ===== SIDEBAR ===== -->
        <aside class="lg:w-72 xl:w-80 shrink-0 space-y-6">

            <!-- Related Articles -->
            <?php if (!empty($related)): ?>
            <div class="bg-white rounded-2xl md:rounded-[24px] p-6 shadow-sm border border-gray-50 sticky top-24">
                <h3 class="text-base font-black text-gray-800 mb-5 flex items-center gap-2">
                    <span class="material-symbols-outlined text-[#e60000]">article</span> บทความที่เกี่ยวข้อง
                </h3>
                <div class="space-y-4">
                    <?php foreach($related as $rel):
                        $relImg = !empty($rel['cover_image']) ? $rel['cover_image'] : 'assets/images/no-image.png';
                        $relDate = !empty($rel['published_at']) ? date('d M Y', strtotime($rel['published_at'])) : '';
                        $relCatCls = $CAT_COLOR[$rel['category'] ?? ''] ?? 'bg-gray-100 text-gray-600';
                    ?>
                    <a href="article-detail.php?id=<?= $rel['id'] ?>"
                       class="group flex gap-3 hover:bg-gray-50 rounded-2xl p-2 -mx-2 transition-colors">
                        <div class="w-16 h-16 rounded-xl overflow-hidden bg-gray-100 shrink-0">
                            <img src="<?= htmlspecialchars($relImg) ?>" alt=""
                                 class="w-full h-full object-cover group-hover:scale-105 transition-transform duration-300"
                                 loading="lazy" onerror="this.src='assets/images/no-image.png'">
                        </div>
                        <div class="flex-1 min-w-0">
                            <p class="text-xs font-bold text-gray-700 leading-snug line-clamp-2 group-hover:text-[#e60000] transition-colors">
                                <?= htmlspecialchars($rel['title']) ?>
                            </p>
                            <span class="text-[10px] text-gray-400 mt-1 block"><?= $relDate ?></span>
                        </div>
                    </a>
                    <?php endforeach; ?>
                </div>
                <a href="articles.php<?= !empty($article['category']) ? '?category='.urlencode($article['category']) : '' ?>"
                   class="block mt-5 text-center text-sm font-bold text-[#e60000] hover:underline">
                    ดูบทความทั้งหมด →
                </a>
            </div>
            <?php endif; ?>

        </aside>
    </div>

</main>

<!-- Lightbox -->
<div id="lightbox" onclick="closeLightbox()">
    <div id="lb-close"><span class="material-symbols-outlined text-xl">close</span></div>
    <img id="lb-img" src="" alt="">
</div>

<!-- Toast -->
<div id="toast" class="hidden fixed bottom-6 right-6 z-50 bg-gray-900 text-white px-5 py-3 rounded-2xl shadow-xl flex items-center gap-3 text-sm font-medium">
    <span class="material-symbols-outlined text-green-400">check_circle</span>
    <span id="toastText">คัดลอกลิงก์แล้ว!</span>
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

function copyLink() {
    navigator.clipboard.writeText(window.location.href).then(() => {
        const t = document.getElementById('toast');
        t.classList.remove('hidden');
        clearTimeout(window._t);
        window._t = setTimeout(() => t.classList.add('hidden'), 2500);
    });
}
</script>

<?php require_once 'includes/footer.php'; ?>
