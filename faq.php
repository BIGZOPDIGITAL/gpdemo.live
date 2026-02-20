<?php
// File: faq.php — GP.Parts คำถามที่พบบ่อย
session_start();
require_once 'config/config.php';
require_once 'config/database.php';
require_once 'includes/functions.php';

try {
    $stmt = $pdo->query("SELECT setting_key, setting_value FROM settings");
    $settings = $stmt->fetchAll(PDO::FETCH_KEY_PAIR);
} catch(PDOException $e) { $settings = []; }

$site_name = $settings['site_name'] ?? 'GP.Parts';

// Load FAQs
$faqs = [];
try {
    $stmt = $pdo->query("SELECT * FROM faqs ORDER BY sort_order ASC, id ASC");
    $faqs = $stmt->fetchAll(PDO::FETCH_ASSOC);
} catch(PDOException $e) { $faqs = []; }

// Search
$search = trim($_GET['q'] ?? '');
if ($search !== '') {
    $faqs = array_filter($faqs, function($f) use ($search) {
        return stripos($f['question'],$search) !== false || stripos($f['answer'],$search) !== false;
    });
}

$page_title = 'คำถามที่พบบ่อย — ' . $site_name;
require_once 'includes/header.php';
?>
<main class="bg-[#f8fafc] min-h-screen pb-16">
<div class="max-w-[1100px] mx-auto px-4 sm:px-6 md:px-8 py-6 md:py-10">

    <!-- Breadcrumb -->
    <nav class="flex items-center gap-2 text-sm text-gray-400 mb-6 flex-wrap">
        <a href="index.php" class="hover:text-[#e60000] transition-colors font-medium">หน้าแรก</a>
        <span class="material-symbols-outlined text-[14px]">chevron_right</span>
        <span class="text-gray-700 font-semibold">คำถามที่พบบ่อย</span>
    </nav>

    <!-- Header Card -->
    <div class="bg-white rounded-[24px] shadow-[0_4px_20px_rgba(0,0,0,0.03)] overflow-hidden mb-6">
        <div class="relative bg-gradient-to-br from-[#e60000] via-[#cc0000] to-[#990000] px-8 py-12 text-white overflow-hidden">
            <div class="absolute inset-0 opacity-5" style="background-image:radial-gradient(circle at 1px 1px,white 1px,transparent 0);background-size:28px 28px;"></div>
            <div class="absolute -right-8 -top-8 w-40 h-40 bg-white/5 rounded-full"></div>
            <div class="absolute -left-4 -bottom-4 w-28 h-28 bg-white/5 rounded-full"></div>
            <div class="relative z-10 text-center">
                <div class="w-16 h-16 bg-white/10 rounded-[20px] flex items-center justify-center mx-auto mb-4 backdrop-blur-sm">
                    <span class="material-symbols-outlined text-3xl">quiz</span>
                </div>
                <h1 class="text-3xl md:text-4xl font-black tracking-tight mb-2">คำถามที่พบบ่อย</h1>
                <p class="text-white/70 text-sm">Frequently Asked Questions · <?= htmlspecialchars($site_name) ?></p>
            </div>
        </div>

        <!-- Search Bar -->
        <div class="p-4 md:p-6 bg-white border-t border-gray-50">
            <form method="GET" class="relative max-w-xl mx-auto">
                <span class="material-symbols-outlined absolute left-5 top-1/2 -translate-y-1/2 text-gray-400 pointer-events-none">search</span>
                <input type="text" name="q"
                       value="<?= htmlspecialchars($search) ?>"
                       placeholder="ค้นหาคำถาม..."
                       class="w-full bg-gray-100 border-none rounded-full pl-12 pr-14 py-3.5 text-sm focus:ring-2 focus:ring-[#e60000] focus:bg-white transition-all">
                <?php if($search): ?>
                <a href="faq.php" class="absolute right-2 top-1/2 -translate-y-1/2 w-9 h-9 bg-gray-200 hover:bg-gray-300 rounded-full flex items-center justify-center transition-colors">
                    <span class="material-symbols-outlined text-gray-500 text-sm">close</span>
                </a>
                <?php else: ?>
                <button type="submit" class="absolute right-2 top-1/2 -translate-y-1/2 w-9 h-9 bg-[#e60000] hover:bg-red-700 rounded-full flex items-center justify-center transition-colors">
                    <span class="material-symbols-outlined text-white text-sm">search</span>
                </button>
                <?php endif; ?>
            </form>
        </div>
    </div>

    <!-- Search result notice -->
    <?php if($search !== ''): ?>
    <div class="flex items-center justify-between mb-4">
        <p class="text-sm text-gray-500">
            ค้นหา "<strong class="text-gray-800"><?= htmlspecialchars($search) ?></strong>"
            — พบ <strong class="text-[#e60000]"><?= count($faqs) ?></strong> ผลลัพธ์
        </p>
        <a href="faq.php" class="text-xs text-gray-400 hover:text-[#e60000] transition-colors flex items-center gap-1">
            <span class="material-symbols-outlined text-[13px]">close</span> ล้างการค้นหา
        </a>
    </div>
    <?php else: ?>
    <p class="text-sm text-gray-400 mb-5 flex items-center gap-1.5">
        <span class="material-symbols-outlined text-[15px]">help_outline</span>
        ทั้งหมด <?= count($faqs) ?> คำถาม · คลิกเพื่อดูคำตอบ
    </p>
    <?php endif; ?>

    <!-- FAQ Accordion List -->
    <?php if(empty($faqs)): ?>
    <div class="bg-white rounded-[24px] shadow-[0_4px_20px_rgba(0,0,0,0.03)] py-20 text-center">
        <span class="material-symbols-outlined text-5xl text-gray-200 block mb-3">question_mark</span>
        <?php if($search): ?>
        <p class="text-gray-500 font-bold">ไม่พบคำถามที่ตรงกับ "<?= htmlspecialchars($search) ?>"</p>
        <a href="faq.php" class="inline-flex items-center gap-2 mt-4 text-sm text-[#e60000] font-bold hover:underline">
            ดูคำถามทั้งหมด <span class="material-symbols-outlined text-base">arrow_forward</span>
        </a>
        <?php else: ?>
        <p class="text-gray-500 font-bold">ยังไม่มีคำถามที่พบบ่อย</p>
        <p class="text-xs text-gray-400 mt-1">แอดมินสามารถเพิ่มได้จากหน้าตั้งค่า</p>
        <?php endif; ?>
    </div>
    <?php else: ?>
    <div class="space-y-3" id="faq-list">
        <?php foreach(array_values($faqs) as $idx => $faq): ?>
        <div class="bg-white rounded-[20px] shadow-[0_2px_12px_rgba(0,0,0,0.04)] overflow-hidden border border-gray-50 faq-item"
             style="animation: fadeUpIn .25s ease-out <?= $idx * 0.04 ?>s both">
            <button onclick="toggleFaq(<?= $idx ?>)"
                    class="w-full flex items-start justify-between gap-4 px-6 py-5 text-left hover:bg-gray-50/50 transition-colors faq-btn"
                    id="faq-btn-<?= $idx ?>">
                <div class="flex items-start gap-3 flex-1 min-w-0">
                    <span class="w-7 h-7 rounded-full bg-[#e60000]/10 text-[#e60000] flex items-center justify-center shrink-0 text-xs font-black mt-0.5">
                        <?= $idx + 1 ?>
                    </span>
                    <p class="font-bold text-gray-900 text-sm leading-relaxed">
                        <?php
                        $q = htmlspecialchars($faq['question']);
                        if ($search) $q = preg_replace('/('.preg_quote(htmlspecialchars($search),'/').')/i','<mark class="bg-yellow-200 rounded px-0.5">$1</mark>',$q);
                        echo $q;
                        ?>
                    </p>
                </div>
                <span class="material-symbols-outlined text-gray-300 shrink-0 mt-0.5 transition-transform duration-300 faq-chevron" id="faq-chev-<?= $idx ?>">expand_more</span>
            </button>
            <div class="faq-body overflow-hidden" id="faq-body-<?= $idx ?>" style="max-height:0;transition:max-height .35s cubic-bezier(.4,0,.2,1)">
                <div class="px-6 pb-5">
                    <div class="ml-10 pl-4 border-l-2 border-[#e60000]/20">
                        <p class="text-sm text-gray-600 leading-relaxed">
                            <?php
                            $a = nl2br(htmlspecialchars($faq['answer']));
                            if ($search) $a = preg_replace('/('.preg_quote(htmlspecialchars($search),'/').')/i','<mark class="bg-yellow-200 rounded px-0.5">$1</mark>',$a);
                            echo $a;
                            ?>
                        </p>
                    </div>
                </div>
            </div>
        </div>
        <?php endforeach; ?>
    </div>
    <?php endif; ?>

    <!-- Still need help? -->
    <div class="mt-8 bg-white rounded-[24px] shadow-[0_4px_20px_rgba(0,0,0,0.03)] p-6 md:p-8 text-center">
        <span class="material-symbols-outlined text-3xl text-[#e60000] block mb-3">support_agent</span>
        <h3 class="font-black text-gray-900 text-lg mb-1">ยังหาคำตอบไม่เจอ?</h3>
        <p class="text-sm text-gray-500 mb-5">ทีมงานของเราพร้อมช่วยเหลือคุณตลอดเวลา</p>
        <a href="contact.php"
           class="inline-flex items-center gap-2 bg-[#e60000] hover:bg-red-700 text-white font-bold px-8 py-3.5 rounded-full shadow-lg shadow-red-500/20 transition-all transform hover:-translate-y-0.5 text-sm">
            <span class="material-symbols-outlined text-lg">contact_support</span> ติดต่อเรา
        </a>
    </div>
</div>
</main>

<style>
@keyframes fadeUpIn { from{opacity:0;transform:translateY(10px)} to{opacity:1;transform:translateY(0)} }
.faq-item { }
.faq-chev.rotated { transform: rotate(180deg); }
mark { font-weight:inherit; }
</style>

<script>
let openFaq = null;

function toggleFaq(idx) {
    const body = document.getElementById('faq-body-' + idx);
    const chev = document.getElementById('faq-chev-' + idx);

    if (openFaq !== null && openFaq !== idx) {
        const prevBody = document.getElementById('faq-body-' + openFaq);
        const prevChev = document.getElementById('faq-chev-' + openFaq);
        prevBody.style.maxHeight = '0';
        prevChev.classList.remove('rotated');
        prevChev.style.transform = '';
        prevChev.style.color = '';
    }

    const isOpen = body.style.maxHeight !== '0px' && body.style.maxHeight !== '';
    if (isOpen) {
        body.style.maxHeight = '0';
        chev.style.transform = '';
        chev.style.color = '';
        openFaq = null;
    } else {
        body.style.maxHeight = body.scrollHeight + 'px';
        chev.style.transform = 'rotate(180deg)';
        chev.style.color = '#e60000';
        openFaq = idx;
    }
}

// Open first FAQ by default
document.addEventListener('DOMContentLoaded', function() {
    const firstBody = document.getElementById('faq-body-0');
    const firstChev = document.getElementById('faq-chev-0');
    if (firstBody) {
        firstBody.style.maxHeight = firstBody.scrollHeight + 'px';
        if (firstChev) { firstChev.style.transform = 'rotate(180deg)'; firstChev.style.color = '#e60000'; }
        openFaq = 0;
    }
});
</script>

<?php require_once 'includes/footer.php'; ?>
