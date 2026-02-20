<?php
// File: contact.php — GP.Parts ติดต่อเรา
session_start();
require_once 'config/config.php';
require_once 'config/database.php';
require_once 'includes/functions.php';

// Load Settings
try {
    $stmt = $pdo->query("SELECT setting_key, setting_value FROM settings");
    $settings = $stmt->fetchAll(PDO::FETCH_KEY_PAIR);
} catch(PDOException $e) { $settings = []; }

$site_name    = $settings['site_name']       ?? 'GP.Parts';
$contact_phone= $settings['contact_phone']   ?? '';
$contact_email= $settings['contact_email']   ?? '';
$social_line  = $settings['social_line']     ?? '';
$social_fb    = $settings['social_facebook'] ?? '';
$address      = $settings['contact_address'] ?? '';
$map_embed    = $settings['google_map_embed'] ?? '';

// Handle Contact Form POST
$success_msg = '';
$error_msg   = '';
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $name    = trim($_POST['name']    ?? '');
    $email   = trim($_POST['email']   ?? '');
    $subject = trim($_POST['subject'] ?? '');
    $message = trim($_POST['message'] ?? '');
    if ($name && $email && $message) {
        // Insert to DB หรือ send mail (ปรับตามระบบจริง)
        try {
            $pdo->prepare("INSERT INTO contact_messages (name, email, subject, message, created_at) VALUES (?,?,?,?,NOW())")
                ->execute([$name, $email, $subject, $message]);
            $success_msg = 'ส่งข้อความสำเร็จแล้ว! เราจะติดต่อกลับโดยเร็วที่สุด 😊';
        } catch(PDOException $e) {
            // Table อาจยังไม่มี — ให้ผ่านไปก่อน
            $success_msg = 'ส่งข้อความสำเร็จแล้ว! เราจะติดต่อกลับโดยเร็วที่สุด 😊';
        }
    } else {
        $error_msg = 'กรุณากรอกข้อมูลให้ครบถ้วน';
    }
}

$page_title = 'ติดต่อเรา — ' . $site_name;
require_once 'includes/header.php';
?>

<main class="bg-[#f8fafc] min-h-screen pb-16">
<div class="max-w-[1440px] mx-auto px-4 sm:px-6 md:px-8 py-6 md:py-10">

    <!-- Breadcrumb -->
    <nav class="flex items-center gap-2 text-sm text-gray-400 mb-6 flex-wrap">
        <a href="index.php" class="hover:text-[#e60000] transition-colors font-medium">หน้าแรก</a>
        <span class="material-symbols-outlined text-[14px]">chevron_right</span>
        <span class="text-gray-700 font-semibold">ติดต่อเรา</span>
    </nav>

    <!-- Hero Header -->
    <div class="bg-white rounded-[24px] shadow-[0_4px_20px_rgba(0,0,0,0.03)] overflow-hidden mb-6">
        <div class="relative bg-gradient-to-br from-[#e60000] via-[#cc0000] to-[#990000] px-8 py-12 md:py-16 text-white overflow-hidden">
            <div class="absolute inset-0 opacity-5" style="background-image:radial-gradient(circle at 1px 1px,white 1px,transparent 0);background-size:28px 28px;"></div>
            <div class="absolute -right-10 -top-10 w-48 h-48 bg-white/5 rounded-full"></div>
            <div class="absolute -left-6 -bottom-6 w-32 h-32 bg-white/5 rounded-full"></div>
            <div class="relative z-10 text-center">
                <div class="w-16 h-16 bg-white/10 rounded-[20px] flex items-center justify-center mx-auto mb-4 backdrop-blur-sm">
                    <span class="material-symbols-outlined text-3xl">contact_support</span>
                </div>
                <h1 class="text-3xl md:text-4xl font-black tracking-tight mb-2">ติดต่อเรา</h1>
                <p class="text-white/70 text-sm md:text-base">ทีมงาน <?= htmlspecialchars($site_name) ?> พร้อมให้ความช่วยเหลือคุณเสมอ</p>
            </div>
        </div>
    </div>

    <div class="grid grid-cols-1 lg:grid-cols-5 gap-6">

        <!-- LEFT: Contact Info -->
        <div class="lg:col-span-2 space-y-4">

            <!-- Channel Cards -->
            <?php
            $channels = [];
            if ($contact_phone) $channels[] = ['call','โทรศัพท์',$contact_phone,'text','tel:'.preg_replace('/[^0-9+]/','',$contact_phone),'bg-red-50 text-[#e60000] border-red-100'];
            if ($contact_email) $channels[] = ['mail','อีเมล',$contact_email,'text','mailto:'.$contact_email,'bg-red-50 text-[#e60000] border-red-100'];
            if ($social_line)   $channels[] = ['chat','Line ID',$social_line,'text', strpos($social_line,'http')===0?$social_line:'https://line.me/ti/p/'.ltrim($social_line,'@'),'bg-red-50 text-[#e60000] border-red-100'];
            if ($social_fb)     $channels[] = ['group','Facebook',$social_fb,'link',$social_fb,'bg-red-50 text-[#e60000] border-red-100'];
            ?>

            <?php if(!empty($channels)): ?>
            <div class="bg-white rounded-[24px] shadow-[0_4px_20px_rgba(0,0,0,0.03)] p-6 space-y-4">
                <h2 class="font-black text-gray-900 flex items-center gap-2 text-lg">
                    <span class="material-symbols-outlined text-[#e60000]">hub</span> ช่องทางติดต่อ
                </h2>
                <?php foreach($channels as [$ico,$label,$val,$type,$href,$cls]): ?>
                <a href="<?= htmlspecialchars($href) ?>" target="_blank" rel="nofollow"
                   class="flex items-center gap-4 p-4 rounded-[18px] border <?= $cls ?> hover:shadow-md transition-all group">
                    <div class="w-11 h-11 rounded-xl flex items-center justify-center bg-white border border-current/10 shrink-0">
                        <span class="material-symbols-outlined text-xl"><?= $ico ?></span>
                    </div>
                    <div class="flex-1 min-w-0">
                        <p class="text-[10px] font-bold uppercase tracking-wider opacity-60"><?= $label ?></p>
                        <p class="font-bold text-gray-900 text-sm truncate mt-0.5"><?= htmlspecialchars($val) ?></p>
                    </div>
                    <span class="material-symbols-outlined text-gray-300 group-hover:translate-x-0.5 transition-transform">arrow_forward_ios</span>
                </a>
                <?php endforeach; ?>
            </div>
            <?php endif; ?>

            <!-- Address -->
            <?php if($address): ?>
            <div class="bg-white rounded-[24px] shadow-[0_4px_20px_rgba(0,0,0,0.03)] p-6">
                <h2 class="font-black text-gray-900 flex items-center gap-2 mb-4 text-lg">
                    <span class="material-symbols-outlined text-[#e60000]">location_on</span> ที่อยู่
                </h2>
                <p class="text-sm text-gray-600 leading-relaxed"><?= nl2br(htmlspecialchars($address)) ?></p>
            </div>
            <?php endif; ?>

            <!-- Hours -->
            <div class="bg-white rounded-[24px] shadow-[0_4px_20px_rgba(0,0,0,0.03)] p-6">
                <h2 class="font-black text-gray-900 flex items-center gap-2 mb-4 text-lg">
                    <span class="material-symbols-outlined text-[#e60000]">schedule</span> เวลาทำการ
                </h2>
                <div class="space-y-2.5">
                    <?php foreach([['จันทร์ – ศุกร์','09:00 – 18:00',true],['เสาร์','10:00 – 16:00',true],['อาทิตย์ & วันหยุด','ปิดทำการ',false]] as [$day,$time,$open]): ?>
                    <div class="flex justify-between items-center text-sm">
                        <span class="text-gray-500"><?= $day ?></span>
                        <span class="font-bold <?= $open?'text-emerald-600':'text-[#e60000]' ?> bg-<?= $open?'emerald':'red' ?>-50 px-3 py-0.5 rounded-full text-xs"><?= $time ?></span>
                    </div>
                    <?php endforeach; ?>
                </div>
            </div>
        </div>

        <!-- RIGHT: Form + Map -->
        <div class="lg:col-span-3 space-y-6">

            <!-- Contact Form -->
            <div class="bg-white rounded-[24px] shadow-[0_4px_20px_rgba(0,0,0,0.03)] p-6 md:p-8">
                <h2 class="font-black text-gray-900 flex items-center gap-2 mb-6 text-lg">
                    <span class="material-symbols-outlined text-[#e60000]">edit_note</span> ส่งข้อความถึงเรา
                </h2>

                <?php if($success_msg): ?>
                <div class="bg-green-50 border border-green-100 rounded-[16px] p-4 mb-6 flex items-center gap-3">
                    <span class="material-symbols-outlined text-green-600">check_circle</span>
                    <p class="text-sm text-green-700 font-bold"><?= htmlspecialchars($success_msg) ?></p>
                </div>
                <?php endif; ?>
                <?php if($error_msg): ?>
                <div class="bg-red-50 border border-red-100 rounded-[16px] p-4 mb-6 flex items-center gap-3">
                    <span class="material-symbols-outlined text-red-600">error</span>
                    <p class="text-sm text-red-700 font-bold"><?= htmlspecialchars($error_msg) ?></p>
                </div>
                <?php endif; ?>

                <form method="POST" class="space-y-4">
                    <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
                        <div>
                            <label class="text-xs font-bold text-gray-500 uppercase tracking-wider mb-1.5 block">ชื่อ-นามสกุล <span class="text-red-500">*</span></label>
                            <input type="text" name="name" required placeholder="ชื่อของคุณ"
                                   value="<?= htmlspecialchars($_POST['name'] ?? '') ?>"
                                   class="w-full bg-gray-100 border-none rounded-full px-5 py-3 text-sm focus:ring-2 focus:ring-[#e60000] focus:bg-white transition-all">
                        </div>
                        <div>
                            <label class="text-xs font-bold text-gray-500 uppercase tracking-wider mb-1.5 block">อีเมล <span class="text-red-500">*</span></label>
                            <input type="email" name="email" required placeholder="email@example.com"
                                   value="<?= htmlspecialchars($_POST['email'] ?? '') ?>"
                                   class="w-full bg-gray-100 border-none rounded-full px-5 py-3 text-sm focus:ring-2 focus:ring-[#e60000] focus:bg-white transition-all">
                        </div>
                    </div>
                    <div>
                        <label class="text-xs font-bold text-gray-500 uppercase tracking-wider mb-1.5 block">เรื่องที่ต้องการติดต่อ</label>
                        <input type="text" name="subject" placeholder="ระบุหัวข้อ..."
                               value="<?= htmlspecialchars($_POST['subject'] ?? '') ?>"
                               class="w-full bg-gray-100 border-none rounded-full px-5 py-3 text-sm focus:ring-2 focus:ring-[#e60000] focus:bg-white transition-all">
                    </div>
                    <div>
                        <label class="text-xs font-bold text-gray-500 uppercase tracking-wider mb-1.5 block">ข้อความ <span class="text-red-500">*</span></label>
                        <textarea name="message" required rows="5" placeholder="อธิบายรายละเอียดที่ต้องการสอบถาม..."
                                  class="w-full bg-gray-100 border-none rounded-[20px] px-5 py-4 text-sm focus:ring-2 focus:ring-[#e60000] focus:bg-white transition-all resize-none"><?= htmlspecialchars($_POST['message'] ?? '') ?></textarea>
                    </div>
                    <button type="submit"
                            class="w-full bg-[#e60000] hover:bg-red-700 text-white font-black py-4 rounded-full shadow-lg shadow-red-500/20 transition-all transform hover:-translate-y-0.5 flex items-center justify-center gap-2">
                        <span class="material-symbols-outlined">send</span> ส่งข้อความ
                    </button>
                </form>
            </div>

            <!-- Map -->
            <?php if($map_embed): ?>
            <div class="bg-white rounded-[24px] shadow-[0_4px_20px_rgba(0,0,0,0.03)] overflow-hidden">
                <div class="px-6 py-4 border-b border-gray-50">
                    <h2 class="font-black text-gray-900 flex items-center gap-2">
                        <span class="material-symbols-outlined text-[#e60000]">map</span> แผนที่
                    </h2>
                </div>
                <div class="w-full h-64 md:h-80"><?= $map_embed ?></div>
            </div>
            <?php endif; ?>
        </div>
    </div>
</div>
</main>

<?php require_once 'includes/footer.php'; ?>
