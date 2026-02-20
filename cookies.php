<?php
// File: cookies.php — GP.Parts นโยบายคุกกี้
session_start();
require_once 'config/config.php';
require_once 'config/database.php';
require_once 'includes/functions.php';

try {
    $stmt = $pdo->query("SELECT setting_key, setting_value FROM settings");
    $settings = $stmt->fetchAll(PDO::FETCH_KEY_PAIR);
} catch(PDOException $e) { $settings = []; }

$site_name = $settings['site_name']      ?? 'GP.Parts';
$content   = $settings['policy_cookies'] ?? '';

$page_title = 'นโยบายคุกกี้ — ' . $site_name;
require_once 'includes/header.php';
?>
<main class="bg-[#f8fafc] min-h-screen pb-16">
<div class="max-w-[1100px] mx-auto px-4 sm:px-6 md:px-8 py-6 md:py-10">

    <!-- Breadcrumb -->
    <nav class="flex items-center gap-2 text-sm text-gray-400 mb-6 flex-wrap">
        <a href="index.php" class="hover:text-[#e60000] transition-colors font-medium">หน้าแรก</a>
        <span class="material-symbols-outlined text-[14px]">chevron_right</span>
        <span class="text-gray-700 font-semibold">นโยบายคุกกี้</span>
    </nav>

    <!-- Header Card -->
    <div class="bg-white rounded-[24px] shadow-[0_4px_20px_rgba(0,0,0,0.03)] overflow-hidden mb-6">
        <div class="relative bg-gradient-to-br from-[#e60000] via-[#cc0000] to-[#990000] px-8 py-12 text-white overflow-hidden">
            <div class="absolute inset-0 opacity-5" style="background-image:radial-gradient(circle at 1px 1px,white 1px,transparent 0);background-size:28px 28px;"></div>
            <div class="absolute -right-8 -top-8 w-40 h-40 bg-white/5 rounded-full"></div>
            <div class="relative z-10 text-center">
                <div class="w-16 h-16 bg-white/10 rounded-[20px] flex items-center justify-center mx-auto mb-4 backdrop-blur-sm">
                    <span class="material-symbols-outlined text-3xl">cookie</span>
                </div>
                <h1 class="text-3xl md:text-4xl font-black tracking-tight mb-2">นโยบายคุกกี้</h1>
                <p class="text-white/70 text-sm">Cookie Policy · <?= htmlspecialchars($site_name) ?></p>
            </div>
        </div>
        <div class="px-6 py-3 bg-red-50 border-t border-red-100 flex items-center gap-2 text-xs text-[#e60000] font-medium">
            <span class="material-symbols-outlined text-sm">calendar_today</span>
            อัปเดตล่าสุด: <?= date('d F Y', strtotime('-30 days')) ?>
        </div>
    </div>

    <!-- Cookie Types Quick Summary -->
    <div class="grid grid-cols-2 sm:grid-cols-4 gap-3 mb-6">
        <?php
        $types = [
            ['lock','คุกกี้จำเป็น','bg-red-50 text-[#e60000] border-red-100','ใช้งานเสมอ'],
            ['tune','คุกกี้ฟังก์ชัน','bg-red-50 text-[#e60000] border-red-100','ปรับแต่งระบบ'],
            ['analytics','คุกกี้วิเคราะห์','bg-red-50 text-[#e60000] border-red-100','วิเคราะห์ข้อมูล'],
            ['ads_click','คุกกี้โฆษณา','bg-red-50 text-[#e60000] border-red-100','เป้าหมายโฆษณา'],
        ];
        foreach($types as [$ico,$lbl,$cls,$sub]):
        ?>
        <div class="bg-white rounded-[20px] shadow-[0_2px_12px_rgba(0,0,0,0.04)] p-4 border <?= $cls ?> text-center">
            <span class="material-symbols-outlined text-2xl mb-1 block"><?= $ico ?></span>
            <p class="text-xs font-black text-gray-800 leading-snug"><?= $lbl ?></p>
            <p class="text-[10px] text-gray-400 mt-0.5"><?= $sub ?></p>
        </div>
        <?php endforeach; ?>
    </div>

    <!-- Content -->
    <div class="bg-white rounded-[24px] shadow-[0_4px_20px_rgba(0,0,0,0.03)] p-6 md:p-10">
        <?php if($content): ?>
        <div class="prose prose-sm md:prose max-w-none text-gray-700 leading-relaxed policy-content">
            <?= $content ?>
        </div>
        <?php else: ?>
        <p class="text-gray-500 italic text-sm bg-gray-50 rounded-[16px] p-4 flex items-center gap-2">
            <span class="material-symbols-outlined text-gray-400">info</span>
            ยังไม่มีเนื้อหา — กรุณาเพิ่มเนื้อหาจาก Admin &gt; ตั้งค่า &gt; นโยบาย
        </p>
        <?php endif; ?>
    </div>

    <!-- Other Policies -->
    <div class="mt-6 grid grid-cols-1 sm:grid-cols-2 gap-4">
        <a href="privacy.php" class="bg-white rounded-[20px] shadow-[0_2px_12px_rgba(0,0,0,0.04)] p-5 flex items-center gap-4 hover:shadow-md transition-all group border border-gray-50 hover:border-gray-200">
            <span class="w-10 h-10 bg-red-50 text-[#e60000] rounded-xl flex items-center justify-center shrink-0"><span class="material-symbols-outlined">shield_person</span></span>
            <div class="flex-1 min-w-0"><p class="text-xs text-gray-400 font-medium">อ่านต่อ</p><p class="font-bold text-gray-800 text-sm">นโยบายความเป็นส่วนตัว</p></div>
            <span class="material-symbols-outlined text-gray-300 group-hover:text-gray-500">arrow_forward_ios</span>
        </a>
        <a href="terms.php" class="bg-white rounded-[20px] shadow-[0_2px_12px_rgba(0,0,0,0.04)] p-5 flex items-center gap-4 hover:shadow-md transition-all group border border-gray-50 hover:border-gray-200">
            <span class="w-10 h-10 bg-red-50 text-[#e60000] rounded-xl flex items-center justify-center shrink-0"><span class="material-symbols-outlined">gavel</span></span>
            <div class="flex-1 min-w-0"><p class="text-xs text-gray-400 font-medium">อ่านต่อ</p><p class="font-bold text-gray-800 text-sm">เงื่อนไขการใช้งาน</p></div>
            <span class="material-symbols-outlined text-gray-300 group-hover:text-gray-500">arrow_forward_ios</span>
        </a>
    </div>
</div>
</main>
<style>
.policy-content h1,.policy-content h2,.policy-content h3,.policy-content h4 { font-weight:900; color:#111; margin:1.5em 0 .5em; }
.policy-content h2 { font-size:1.2rem; border-left:3px solid #e60000; padding-left:.75rem; }
.policy-content h3 { font-size:1rem; }
.policy-content ul,.policy-content ol { padding-left:1.5rem; margin:.75em 0; }
.policy-content li { margin:.35em 0; }
.policy-content a { color:#e60000; }
.policy-content strong { color:#111; }
.policy-content p { margin:.75em 0; }
</style>
<?php require_once 'includes/footer.php'; ?>
