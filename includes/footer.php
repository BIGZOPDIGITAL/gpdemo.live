<?php
// ── Load Settings (if not already loaded) ──────────────────────
if (empty($settings)) {
    try {
        $stmt_ft = $pdo->query("SELECT setting_key, setting_value FROM settings");
        $settings = $stmt_ft->fetchAll(PDO::FETCH_KEY_PAIR);
    } catch(Exception $e) { $settings = []; }
}

$ft_site_name = $settings['site_name']       ?? 'GP.Parts';
$ft_tagline   = $settings['site_tagline']    ?? 'ตลาดกลางอะไหล่แต่งมอเตอร์ไซค์มือสองที่น่าเชื่อถือที่สุดในไทย เรามีระบบตรวจสอบสภาพสินค้า (QC) และระบบคนกลาง (Escrow) เพื่อความมั่นใจของไบค์เกอร์ทุกคน';
$ft_phone     = $settings['contact_phone']   ?? '';
$ft_email     = $settings['contact_email']   ?? '';
$ft_fb        = $settings['social_facebook'] ?? '';
$ft_line      = $settings['social_line']     ?? '';
$ft_youtube   = $settings['social_youtube']  ?? '';
$ft_tiktok    = $settings['social_tiktok']   ?? '';

// Build Line URL
$ft_line_url = '';
if ($ft_line) {
    $ft_line_url = strpos($ft_line, 'http') === 0 ? $ft_line : 'https://line.me/ti/p/' . ltrim($ft_line, '@');
}

// Social links array
$socials = [];
if ($ft_fb)       $socials[] = ['fa-facebook-f', $ft_fb,       'Facebook'];
if ($ft_line_url) $socials[] = ['fa-line',        $ft_line_url, 'Line'];
if ($ft_youtube)  $socials[] = ['fa-youtube',     $ft_youtube,  'YouTube'];
if ($ft_tiktok)   $socials[] = ['fa-tiktok',      $ft_tiktok,   'TikTok'];
// ถ้าไม่มี social links ก็ปล่อย array ว่าง (จะซ่อน section)
?>

<footer class="bg-[#0f0f0f] text-gray-400 py-16 px-4 md:px-8 mt-20 border-t border-gray-800 font-sans">
    <div class="max-w-[1440px] mx-auto">
        <div class="grid grid-cols-1 md:grid-cols-4 gap-12 mb-12">

            <!-- Brand -->
            <div class="col-span-1 md:col-span-1">
                <div class="flex items-center gap-2 mb-6">
                    <div class="bg-primary p-1.5 rounded-lg">
                        <span class="material-symbols-outlined text-white text-xl">settings_input_component</span>
                    </div>
                    <h2 class="text-2xl font-black tracking-tighter italic text-white font-display">
                        <?= htmlspecialchars($ft_site_name) ?><span class="text-primary">.</span>
                    </h2>
                </div>

                <p class="text-sm leading-7 font-light text-gray-500">
                    <?= htmlspecialchars($ft_tagline) ?>
                </p>

                <!-- Contact mini -->
                <div class="mt-6 space-y-2.5">
                    <?php if ($ft_phone): ?>
                    <a href="tel:<?= preg_replace('/[^0-9+]/', '', $ft_phone) ?>"
                       class="flex items-center gap-2 text-xs text-gray-500 hover:text-white transition-colors">
                        <span class="material-symbols-outlined text-[14px] text-primary">call</span>
                        <?= htmlspecialchars($ft_phone) ?>
                    </a>
                    <?php endif; ?>
                    <?php if ($ft_email): ?>
                    <a href="mailto:<?= htmlspecialchars($ft_email) ?>"
                       class="flex items-center gap-2 text-xs text-gray-500 hover:text-white transition-colors">
                        <span class="material-symbols-outlined text-[14px] text-primary">mail</span>
                        <?= htmlspecialchars($ft_email) ?>
                    </a>
                    <?php endif; ?>
                    <div class="flex items-center gap-2 text-xs text-gray-600 pt-1">
                        <span class="w-2 h-2 rounded-full bg-green-500 animate-pulse"></span>
                        ระบบออนไลน์ 24 ชม.
                    </div>
                </div>
            </div>

            <!-- เลือกซื้อสินค้า -->
            <div>
                <h5 class="font-bold mb-6 text-white uppercase tracking-wider text-sm">เลือกซื้อสินค้า</h5>
                <ul class="space-y-3 text-sm font-light">
                    <li><a href="marketplace.php?sort=newest"   class="hover:text-primary hover:pl-1 transition-all">สินค้ามาใหม่</a></li>
                    <li><a href="marketplace.php?sort=popular"  class="hover:text-primary hover:pl-1 transition-all">สินค้าขายดี</a></li>
                    <li><a href="marketplace.php?cat=clearance" class="hover:text-primary hover:pl-1 transition-all">ลดล้างสต็อก</a></li>
                    <li><a href="marketplace.php?verified=1"    class="hover:text-primary hover:pl-1 transition-all">อะไหล่ Verified (เกรด A)</a></li>
                </ul>
            </div>

            <!-- ช่วยเหลือ & บริการ -->
            <div>
                <h5 class="font-bold mb-6 text-white uppercase tracking-wider text-sm">ช่วยเหลือ & บริการ</h5>
                <ul class="space-y-3 text-sm font-light">
                    <li><a href="orders.php"   class="hover:text-primary hover:pl-1 transition-all">ติดตามสถานะคำสั่งซื้อ</a></li>
                    <li>
                        <a href="support-tickets.php" class="hover:text-primary hover:pl-1 transition-all flex items-center gap-2">
                            ส่งเรื่องขอความช่วยเหลือ
                        </a>
                    <li><a href="orders.php"   class="hover:text-primary hover:pl-1 transition-all">แจ้งชำระเงิน</a></li>
                    </li>
                    <li><a href="faq.php"      class="hover:text-primary hover:pl-1 transition-all">คำถามที่พบบ่อย (FAQ)</a></li>
                    <li><a href="contact.php"  class="hover:text-primary hover:pl-1 transition-all">ติดต่อเรา / แผนที่ร้าน</a></li>
                </ul>
            </div>

            <!-- ติดตามข่าวสาร -->
            <div>
                <h5 class="font-bold mb-6 text-white uppercase tracking-wider text-sm">ติดตามข่าวสาร & โปรโมชั่น</h5>

                <div class="flex items-center gap-4 flex-wrap">
                    <?php foreach ($socials as [$ico, $url, $title]): ?>
                    <a href="<?= htmlspecialchars($url) ?>"
                       target="<?= $url !== '#' ? '_blank' : '_self' ?>"
                       rel="nofollow"
                       title="<?= htmlspecialchars($title) ?>"
                       class="w-12 h-12 rounded-full bg-primary text-white flex items-center justify-center shadow-lg shadow-red-900/20 hover:bg-white hover:text-primary hover:scale-110 transition-all duration-300">
                        <i class="fa-brands <?= $ico ?> text-xl"></i>
                    </a>
                    <?php endforeach; ?>
                </div>

                <!-- Trust Badges -->
                <div class="mt-8 space-y-2">
                    <p class="text-[10px] text-gray-600 uppercase tracking-wider font-bold mb-3">ได้รับความไว้วางใจ</p>
                    <div class="flex items-center gap-2 flex-wrap">
                        <span class="bg-gray-800 border border-gray-700 text-gray-400 text-[9px] font-bold px-2.5 py-1 rounded-full flex items-center gap-1.5">
                            <span class="material-symbols-outlined text-[10px] text-green-500">verified</span> GP Escrow
                        </span>
                        <span class="bg-gray-800 border border-gray-700 text-gray-400 text-[9px] font-bold px-2.5 py-1 rounded-full flex items-center gap-1.5">
                            <span class="material-symbols-outlined text-[10px] text-blue-400">shield</span> QC Certified
                        </span>
                    </div>
                </div>
            </div>
        </div>

        <!-- Bottom Bar -->
        <div class="pt-8 flex flex-col md:flex-row justify-between items-center gap-4 border-t border-gray-800">
            <p class="text-xs text-gray-500">
                © <?= date('Y') ?> <?= htmlspecialchars($ft_site_name) ?> Automotive Group. สงวนลิขสิทธิ์.
            </p>
            <div class="flex flex-wrap justify-center gap-4 md:gap-6 text-xs text-gray-500 font-medium">
                <a href="privacy.php" class="hover:text-white transition-colors">นโยบายความเป็นส่วนตัว</a>
                <a href="terms.php"   class="hover:text-white transition-colors">เงื่อนไขการใช้งาน</a>
                <a href="cookies.php" class="hover:text-white transition-colors">นโยบายคุกกี้</a>
            </div>
        </div>
                <a href="faq.php"     class="hover:text-white transition-colors">FAQ</a>
                <a href="contact.php" class="hover:text-white transition-colors">ติดต่อเรา</a>
    </div>

    <!-- GP AI Assistant Widget -->
    <?php include_once __DIR__ . '/ai-chat-widget.php'; ?>

</footer>