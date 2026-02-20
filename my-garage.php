<?php
// my-garage.php
// ✅ V2: CSRF Token, Dynamic Quick Buttons, DOMPurify XSS, Chat History, Honeypot

session_start();
require_once 'config/config.php';
require_once 'config/database.php';
require_once 'includes/functions.php';

// Check Login
if (!isset($_SESSION['user_id'])) { 
    header("Location: login.php"); 
    exit(); 
}

$user_id = $_SESSION['user_id'];
$success = ''; 
$error = '';

// ✅ สร้าง CSRF Token (ถ้ายังไม่มี)
if (empty($_SESSION['csrf_token'])) {
    $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
}
$csrf_token = $_SESSION['csrf_token'];

// --- Handle Form Submit (เพิ่ม/ลบ รถ) ---
if ($_SERVER['REQUEST_METHOD'] == 'POST') {
    // ✅ เช็ค CSRF ทุก POST action
    $post_csrf = $_POST['csrf_token'] ?? '';
    if (empty($post_csrf) || !hash_equals($csrf_token, $post_csrf)) {
        $error = 'Session หมดอายุ กรุณารีเฟรชหน้าเว็บ';
    } else {
        $action = $_POST['action'] ?? '';
        try {
            if ($action == 'add_garage') {
                $brand_id = (int)($_POST['brand_id'] ?? 0);
                $model_id = (int)($_POST['model_id'] ?? 0);
                $manufacture_year = trim($_POST['manufacture_year'] ?? '');
                
                if ($brand_id > 0 && $model_id > 0) {
                    $bStmt = $pdo->prepare("SELECT name FROM vehicle_brands WHERE id = ?");
                    $bStmt->execute([$brand_id]);
                    $brand_name = $bStmt->fetchColumn();

                    $mStmt = $pdo->prepare("SELECT name FROM vehicle_models WHERE id = ?");
                    $mStmt->execute([$model_id]);
                    $model_name = $mStmt->fetchColumn();

                    $checkStmt = $pdo->prepare("SELECT COUNT(*) FROM user_garage WHERE user_id = ? AND is_primary = 1");
                    $checkStmt->execute([$user_id]);
                    $hasPrimary = $checkStmt->fetchColumn() > 0;
                    $isPrimary = $hasPrimary ? 0 : 1;

                    $vehicle_image = null;
                    if (isset($_FILES['vehicle_image']) && $_FILES['vehicle_image']['error'] == 0) {
                        $allowed = ['jpg', 'jpeg', 'png', 'webp'];
                        $ext = strtolower(pathinfo($_FILES['vehicle_image']['name'], PATHINFO_EXTENSION));
                        if (in_array($ext, $allowed)) {
                            $upload_dir = 'assets/uploads/garage/';
                            if (!is_dir($upload_dir)) mkdir($upload_dir, 0777, true);
                            $filename = 'garage_' . $user_id . '_' . time() . '_' . uniqid() . '.' . $ext;
                            if (move_uploaded_file($_FILES['vehicle_image']['tmp_name'], $upload_dir . $filename)) {
                                $vehicle_image = $upload_dir . $filename;
                            }
                        }
                    }

                    $stmt = $pdo->prepare("INSERT INTO user_garage (user_id, vehicle_brand_id, vehicle_model_id, brand, model_name, manufacture_year, vehicle_image, is_primary) VALUES (?, ?, ?, ?, ?, ?, ?, ?)");
                    $stmt->execute([$user_id, $brand_id, $model_id, $brand_name, $model_name, $manufacture_year, $vehicle_image, $isPrimary]);
                    $success = 'เพิ่มรถเข้า My Garage เรียบร้อยแล้ว';
                } else {
                    $error = 'กรุณาเลือกยี่ห้อและรุ่นรถให้ครบถ้วน';
                }
            }
            if ($action == 'delete_garage') {
                $garage_id = (int)($_POST['garage_id'] ?? 0);
                $checkStmt = $pdo->prepare("SELECT is_primary, vehicle_image FROM user_garage WHERE id = ? AND user_id = ?");
                $checkStmt->execute([$garage_id, $user_id]);
                $garageItem = $checkStmt->fetch();

                if ($garageItem) {
                    if ($garageItem['vehicle_image'] && file_exists($garageItem['vehicle_image'])) {
                        unlink($garageItem['vehicle_image']);
                    }
                    $stmt = $pdo->prepare("DELETE FROM user_garage WHERE id = ? AND user_id = ?");
                    $stmt->execute([$garage_id, $user_id]);
                    if ($garageItem['is_primary'] == 1) {
                         $updateStmt = $pdo->prepare("UPDATE user_garage SET is_primary = 1 WHERE user_id = ? ORDER BY id ASC LIMIT 1");
                         $updateStmt->execute([$user_id]);
                    }
                    $success = 'ลบรถออกจาก My Garage เรียบร้อยแล้ว';
                }
            }
            if ($action == 'set_primary_garage') {
                 $garage_id = (int)($_POST['garage_id'] ?? 0);
                 $clearStmt = $pdo->prepare("UPDATE user_garage SET is_primary = 0 WHERE user_id = ?");
                 $clearStmt->execute([$user_id]);
                 
                 $setStmt = $pdo->prepare("UPDATE user_garage SET is_primary = 1 WHERE id = ? AND user_id = ?");
                 $setStmt->execute([$garage_id, $user_id]);
                 $success = 'เปลี่ยนรถคันหลักเรียบร้อยแล้ว';
            }
        } catch (PDOException $e) {
            $error = 'Database Error: ' . $e->getMessage();
        }
    }
}

// ── 1. Fetch User Garage Data ─────────────────────────────
$garageItems = [];
$primary_vehicle = null;
try {
    $garageStmt = $pdo->prepare("SELECT * FROM user_garage WHERE user_id = ? ORDER BY is_primary DESC, created_at DESC");
    $garageStmt->execute([$user_id]);
    $garageItems = $garageStmt->fetchAll(PDO::FETCH_ASSOC);

    foreach($garageItems as $item) {
        if($item['is_primary'] == 1) { $primary_vehicle = $item; break; }
    }
} catch (PDOException $e) {}

// ── 2. ดึงข้อมูล ยี่ห้อรถ และ รุ่นรถ สำหรับ Dropdown ─────────────────────────────
$brandsList = $pdo->query("SELECT id, name FROM vehicle_brands WHERE status = 'active' ORDER BY sort_order ASC, name ASC")->fetchAll(PDO::FETCH_ASSOC);
$modelsStmt = $pdo->query("SELECT id, brand_id, name FROM vehicle_models WHERE status = 'active' ORDER BY name ASC");
$modelsByBrand = [];
while($row = $modelsStmt->fetch(PDO::FETCH_ASSOC)) {
    $modelsByBrand[$row['brand_id']][] = ['id' => $row['id'], 'name' => $row['name']];
}

// ── 3. แนะนำสินค้าตรงรุ่นสำหรับคันหลักตอนโหลดหน้าแรก ─────────────────────────────
$recommended_products = [];
if ($primary_vehicle) {
    $model_name = $primary_vehicle['model_name'];
    $search_term = '%"' . $model_name . '"%'; 
    
    $stmtProd = $pdo->prepare("
        SELECT p.id, p.name, p.price, p.condition_type, p.images, b.name as brand_name
        FROM products p
        LEFT JOIN brands b ON p.brand_id = b.id
        WHERE p.status = 'active' 
        AND (p.compatible_models LIKE ? OR p.compatible_models LIKE '%\"Universal\"%')
        ORDER BY p.is_recommended DESC, p.created_at DESC
        LIMIT 10
    ");
    $stmtProd->execute([$search_term]);
    $recommended_products = $stmtProd->fetchAll(PDO::FETCH_ASSOC);
}

// ── 4. คำนวณโควต้า AI ประจำวัน ─────────────────────────────
$ai_limit = 5;
$stmtQuota = $pdo->prepare("SELECT COUNT(*) FROM ai_frontend_logs WHERE user_id = ? AND DATE(created_at) = CURDATE() AND source = 'garage'");
$stmtQuota->execute([$user_id]);
$ai_used_today = $stmtQuota->fetchColumn();
$ai_remaining = max(0, $ai_limit - $ai_used_today);

// ── 5. ✅ ดึง Categories สำหรับ Quick Action Buttons ─────────────────────────────
$quick_buttons = [];
if ($primary_vehicle) {
    $catBtnStmt = $pdo->query("SELECT name_th, icon_class FROM categories WHERE parent_id IS NULL ORDER BY id ASC LIMIT 6");
    $quick_buttons = $catBtnStmt->fetchAll(PDO::FETCH_ASSOC);
}

$page_title = "รถของฉัน (My Garage)";
require_once 'includes/header.php';
?>

<link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/swiper@11/swiper-bundle.min.css" />
<!-- ✅ DOMPurify สำหรับป้องกัน XSS ใน AI chat -->
<script src="https://cdnjs.cloudflare.com/ajax/libs/dompurify/3.0.6/purify.min.js"></script>

<style>
select.capsule-select {
    appearance: none;
    background-image: url("data:image/svg+xml;charset=US-ASCII,%3Csvg%20xmlns%3D%22http%3A%2F%2Fwww.w3.org%2F2000%2Fsvg%22%20width%3D%22292.4%22%20height%3D%22292.4%22%3E%3Cpath%20fill%3D%22%239CA3AF%22%20d%3D%22M287%2069.4a17.6%2017.6%200%200%200-13-5.4H18.4c-5%200-9.3%201.8-12.9%205.4A17.6%2017.6%200%200%200%200%2082.2c0%205%201.8%209.3%205.4%2012.9l128%20127.9c3.6%203.6%207.8%205.4%2012.8%205.4s9.2-1.8%2012.8-5.4L287%2095c3.5-3.5%205.4-7.8%205.4-12.8%200-5-1.9-9.2-5.5-12.8z%22%2F%3E%3C%2Fsvg%3E");
    background-repeat: no-repeat;
    background-position: right 1.5rem top 50%;
    background-size: 0.65rem auto;
}
#chat-messages::-webkit-scrollbar { width: 6px; }
#chat-messages::-webkit-scrollbar-track { background: transparent; }
#chat-messages::-webkit-scrollbar-thumb { background: #cbd5e1; border-radius: 10px; }
.animate-fade-in-up { animation: fadeInUp 0.4s ease forwards; }
@keyframes fadeInUp {
    from { opacity: 0; transform: translateY(15px); }
    to { opacity: 1; transform: translateY(0); }
}
.hide-scroll::-webkit-scrollbar { display: none; }
.hide-scroll { -ms-overflow-style: none; scrollbar-width: none; }
</style>

<main class="bg-[#f8fafc] min-h-screen">
    <div class="w-full max-w-[1440px] mx-auto px-4 md:px-6 py-8 font-sans">
        
        <nav class="flex items-center gap-2 text-sm text-gray-500 mb-8">
            <a href="index.php" class="hover:text-[#e60000] transition-colors">หน้าแรก</a>
            <span class="material-symbols-outlined text-[16px]">chevron_right</span>
            <span class="text-gray-800 font-medium">รถของฉัน (My Garage)</span>
        </nav>
        
        <div class="flex flex-col lg:flex-row gap-8">
            <aside class="hidden lg:block lg:w-1/4 flex-shrink-0">
                <?php require_once 'includes/user_sidebar.php'; ?>
            </aside>

            <div class="flex-1 lg:w-3/4 min-w-0 space-y-8">
                
                <?php if($success): ?>
                    <div class="bg-emerald-50 text-emerald-600 px-6 py-4 rounded-[24px] font-bold flex items-center gap-3 border-none shadow-[0_4px_20px_rgba(0,0,0,0.03)]">
                        <div class="w-8 h-8 bg-emerald-500 rounded-full flex items-center justify-center shrink-0">
                            <span class="material-symbols-outlined text-white text-lg">check</span>
                        </div>
                        <?php echo htmlspecialchars($success); ?>
                    </div>
                <?php endif; ?>

                <?php if($error): ?>
                    <div class="bg-red-50 text-[#e60000] px-6 py-4 rounded-[24px] font-bold flex items-center gap-3 border-none shadow-[0_4px_20px_rgba(0,0,0,0.03)]">
                        <div class="w-8 h-8 bg-[#e60000] rounded-full flex items-center justify-center shrink-0">
                            <span class="material-symbols-outlined text-white text-lg">close</span>
                        </div>
                        <?php echo htmlspecialchars($error); ?>
                    </div>
                <?php endif; ?>
                
                <div class="bg-white shadow-[0_4px_20px_rgba(0,0,0,0.03)] border-none rounded-[24px] p-6 md:p-8">
                    
                    <div class="flex flex-col md:flex-row md:items-center justify-between mb-8 gap-4">
                        <div>
                            <h2 class="font-black text-gray-900 text-2xl flex items-center gap-3">
                                <span class="material-symbols-outlined text-[#e60000] text-3xl">two_wheeler</span> 
                                โรงรถของคุณ
                            </h2>
                            <p class="text-sm text-gray-500 mt-2">เพิ่มรถเพื่อรับสิทธิพิเศษ ถาม AI หรือรับการแนะนำอะไหล่ตรงรุ่น</p>
                        </div>
                        
                        <div class="flex items-center gap-3 self-start md:self-auto flex-wrap">
                            <span class="text-sm bg-gray-100 text-gray-600 px-5 py-2.5 rounded-full font-bold shrink-0">
                                ทั้งหมด <?= count($garageItems) ?> คัน
                            </span>
                            <?php if (!empty($garageItems)): ?>
                            <button type="button" id="btn-show-add-car" class="bg-white border border-gray-200 text-gray-600 hover:text-[#e60000] hover:border-[#e60000] rounded-full px-5 py-2.5 text-sm font-bold transition-all shadow-sm flex items-center gap-2 group shrink-0">
                                <span class="material-symbols-outlined text-[18px] group-hover:rotate-90 transition-transform">add</span> เพิ่มรถคันใหม่
                            </button>
                            <?php endif; ?>
                        </div>
                    </div>

                    <?php if (!empty($garageItems)): ?>
                        <div class="grid grid-cols-1 xl:grid-cols-2 gap-5 mb-6">
                            <?php foreach($garageItems as $vehicle): ?>
                                <div class="bg-gray-50 rounded-[24px] p-5 flex items-start justify-between group transition-all">
                                    <div class="flex items-center gap-4">
                                        <div class="w-16 h-16 rounded-full overflow-hidden shrink-0 <?= $vehicle['is_primary'] ? 'bg-red-50 text-[#e60000]' : 'bg-white border border-gray-100 text-gray-400' ?> flex items-center justify-center">
                                            <?php if(!empty($vehicle['vehicle_image']) && file_exists($vehicle['vehicle_image'])): ?>
                                                <img src="<?= htmlspecialchars($vehicle['vehicle_image']) ?>" class="w-full h-full object-cover">
                                            <?php else: ?>
                                                <span class="material-symbols-outlined text-[32px]">motorcycle</span>
                                            <?php endif; ?>
                                        </div>
                                        <div>
                                            <p class="font-bold text-gray-900 text-lg leading-tight mb-1.5">
                                                <?= htmlspecialchars($vehicle['brand'] . ' ' . $vehicle['model_name']) ?>
                                            </p>
                                            <div class="flex flex-wrap items-center gap-2">
                                                <span class="bg-white text-gray-600 text-[11px] font-bold px-2.5 py-1 rounded-full flex items-center gap-1 shadow-sm">
                                                    <span class="material-symbols-outlined text-[12px]">calendar_today</span>
                                                    ปี <?= htmlspecialchars($vehicle['manufacture_year'] ?: 'ไม่ระบุ') ?>
                                                </span>
                                                <?php if($vehicle['is_primary']): ?>
                                                    <span class="bg-gray-800 text-white text-[11px] font-bold px-2.5 py-1 rounded-full shadow-sm">คันหลัก</span>
                                                <?php endif; ?>
                                            </div>
                                        </div>
                                    </div>
                                    
                                    <div class="flex flex-col gap-2">
                                        <?php if(!$vehicle['is_primary']): ?>
                                            <form method="POST">
                                                <input type="hidden" name="csrf_token" value="<?= $csrf_token ?>">
                                                <input type="hidden" name="action" value="set_primary_garage">
                                                <input type="hidden" name="garage_id" value="<?= $vehicle['id'] ?>">
                                                <button type="submit" title="ตั้งเป็นคันหลัก" class="w-9 h-9 bg-white text-gray-500 rounded-full flex items-center justify-center hover:bg-emerald-50 hover:text-emerald-600 transition-all shadow-sm"><span class="material-symbols-outlined text-[18px]">done_all</span></button>
                                            </form>
                                        <?php endif; ?>
                                        <form method="POST" onsubmit="return confirm('คุณต้องการลบรถคันนี้ใช่หรือไม่?');">
                                            <input type="hidden" name="csrf_token" value="<?= $csrf_token ?>">
                                            <input type="hidden" name="action" value="delete_garage">
                                            <input type="hidden" name="garage_id" value="<?= $vehicle['id'] ?>">
                                            <button type="submit" title="ลบข้อมูล" class="w-9 h-9 bg-white text-gray-500 rounded-full flex items-center justify-center hover:bg-red-50 hover:text-[#e60000] transition-all shadow-sm"><span class="material-symbols-outlined text-[18px]">delete</span></button>
                                        </form>
                                    </div>
                                </div>
                            <?php endforeach; ?>
                        </div>
                    <?php else: ?>
                        <div class="text-center py-16 mb-10 bg-gray-50 rounded-[24px] border-none shadow-[inset_0_2px_10px_rgba(0,0,0,0.02)]">
                            <span class="material-symbols-outlined text-6xl text-gray-300 mb-4 block">garage</span>
                            <p class="font-bold text-gray-700 text-xl mb-2">ยังไม่มีรถในโรงรถของคุณ</p>
                            <p class="text-gray-500 text-sm">เพิ่มรถด้านล่างนี้ได้เลยครับ</p>
                        </div>
                    <?php endif; ?>

                    <div id="add-car-form-container" class="bg-[#f8fafc] rounded-[24px] p-6 md:p-8 relative <?= !empty($garageItems) ? 'hidden' : '' ?> border border-gray-100/50 mt-4">
                        <?php if (!empty($garageItems)): ?>
                        <button type="button" id="btn-hide-add-car" class="absolute top-6 right-6 w-8 h-8 bg-white border border-gray-100 text-gray-400 hover:text-[#e60000] hover:bg-red-50 rounded-full flex items-center justify-center shadow-sm transition-all z-10"><span class="material-symbols-outlined text-[18px]">close</span></button>
                        <?php endif; ?>
                        <div class="flex items-center gap-2 mb-6">
                            <span class="material-symbols-outlined text-[#e60000]">add_circle</span><h3 class="font-bold text-gray-900 text-lg">เพิ่มรถคันใหม่</h3>
                        </div>
                        <form method="POST" enctype="multipart/form-data" class="space-y-5">
                            <input type="hidden" name="csrf_token" value="<?= $csrf_token ?>">
                            <input type="hidden" name="action" value="add_garage">
                            <div class="grid grid-cols-1 md:grid-cols-12 gap-5">
                                <div class="md:col-span-4 relative"><label class="block text-xs font-bold text-gray-500 mb-2 ml-4">ยี่ห้อรถ <span class="text-[#e60000]">*</span></label><select name="brand_id" id="brandSelect" required class="capsule-select w-full bg-gray-100 border-none rounded-full px-6 py-3.5 transition-all text-gray-800 text-sm focus:ring-2 focus:ring-[#e60000] focus:bg-white cursor-pointer" onchange="updateModels()"><option value="" disabled selected>เลือกยี่ห้อรถ...</option><?php foreach($brandsList as $b): ?><option value="<?= $b['id'] ?>"><?= htmlspecialchars($b['name']) ?></option><?php endforeach; ?></select></div>
                                <div class="md:col-span-5 relative"><label class="block text-xs font-bold text-gray-500 mb-2 ml-4">รุ่นรถ <span class="text-[#e60000]">*</span></label><select name="model_id" id="modelSelect" required disabled class="capsule-select w-full bg-gray-100 border-none rounded-full px-6 py-3.5 transition-all text-gray-800 text-sm focus:ring-2 focus:ring-[#e60000] focus:bg-white cursor-pointer disabled:opacity-50 disabled:cursor-not-allowed"><option value="" disabled selected>กรุณาเลือกยี่ห้อก่อน...</option></select></div>
                                <div class="md:col-span-3"><label class="block text-xs font-bold text-gray-500 mb-2 ml-4">ปีที่ผลิต</label><input type="number" name="manufacture_year" placeholder="เช่น 2023" class="w-full bg-gray-100 border-none rounded-full px-6 py-3.5 transition-all text-gray-800 text-sm focus:ring-2 focus:ring-[#e60000] focus:bg-white placeholder-gray-400 outline-none"></div>
                            </div>
                            <div class="mt-4"><label class="block text-xs font-bold text-gray-500 mb-2 ml-4">อัปโหลดรูปรถของคุณ (ไม่บังคับ)</label><label class="w-full flex items-center justify-between bg-gray-100 hover:bg-gray-200 transition-colors rounded-full px-6 py-3 cursor-pointer group"><span id="file-chosen" class="text-sm text-gray-500 truncate">เลือกไฟล์รูปภาพ (JPG, PNG)</span><span class="bg-white text-gray-600 text-xs font-bold px-4 py-1.5 rounded-full shadow-sm group-hover:text-[#e60000] transition-colors">Browse</span><input type="file" name="vehicle_image" accept="image/jpeg, image/png, image/webp" class="hidden" onchange="document.getElementById('file-chosen').textContent = this.files[0] ? this.files[0].name : 'เลือกไฟล์รูปภาพ (JPG, PNG)'"></label></div>
                            <div class="flex justify-end pt-4"><button type="submit" class="bg-[#e60000] text-white shadow-lg rounded-full px-8 py-3.5 font-bold hover:bg-red-700 transition-all inline-flex items-center gap-2 transform hover:-translate-y-0.5"><span class="material-symbols-outlined text-lg">save</span>บันทึกข้อมูลรถ</button></div>
                        </form>
                    </div>
                </div>

                <?php if ($primary_vehicle): ?>
                
                <!-- ═══════════════════════════════════════════════════════ -->
                <!-- ✅ Card บน: Info Bar (ซ้าย = ชื่อรถ+โควต้า / ขวา = คำอธิบาย+ปุ่มลัด) -->
                <!-- ═══════════════════════════════════════════════════════ -->
                <div class="bg-gradient-to-br from-gray-900 to-gray-800 rounded-[24px] shadow-lg overflow-hidden border-none relative">
                    <div class="absolute -top-24 -left-24 w-64 h-64 bg-[#e60000] opacity-20 blur-[80px] rounded-full pointer-events-none"></div>
                    
                    <div class="flex flex-col md:flex-row relative z-10">
                        <!-- ซ้าย: ชื่อรถ + โควต้า -->
                        <div class="p-6 md:p-8 flex-1 flex flex-col justify-center text-white">
                            <div class="inline-flex items-center gap-2 bg-white/10 px-4 py-1.5 rounded-full text-xs font-bold text-gray-200 mb-4 w-fit backdrop-blur-sm border border-white/5">
                                <span class="material-symbols-outlined text-[16px] text-[#e60000]">auto_awesome</span>
                                ช่างประจำรถ AI
                            </div>
                            <h2 class="text-2xl md:text-3xl font-black mb-3 leading-tight">
                                ปรึกษาอะไหล่สำหรับ
                                <span class="text-[#e60000]"><?= htmlspecialchars($primary_vehicle['brand'] . ' ' . $primary_vehicle['model_name']) ?></span> 
                            </h2>
                            <div class="flex items-center gap-4 text-sm font-medium mt-2">
                                <span class="text-gray-400">โควต้าวันนี้:</span>
                                <div class="flex gap-1.5" id="quota-dots">
                                    <?php for($i=1; $i<=$ai_limit; $i++): ?>
                                        <div class="w-8 h-2.5 rounded-full transition-all <?= $i <= $ai_remaining ? 'bg-emerald-500 shadow-[0_0_10px_rgba(16,185,129,0.5)]' : 'bg-gray-700' ?>"></div>
                                    <?php endfor; ?>
                                </div>
                                <span id="quota-text" class="font-bold <?= $ai_remaining > 0 ? 'text-emerald-400' : 'text-red-400' ?>"><?= $ai_remaining ?> / <?= $ai_limit ?> ครั้ง</span>
                            </div>
                        </div>
                        
                        <!-- ขวา: คำอธิบาย + ปุ่มลัด -->
                        <div class="p-6 md:p-8 md:w-[420px] flex flex-col justify-center md:border-l border-white/10">
                            <p class="text-gray-400 text-sm mb-5 leading-relaxed">
                                <span class="material-symbols-outlined text-[16px] align-middle mr-1 text-gray-500">tips_and_updates</span>
                                กดปุ่มลัดด้านล่าง หรือพิมพ์สอบถามอะไหล่ที่ต้องการได้เลย! สินค้าจะถูกคัดกรองตามที่คุณถามทันที
                            </p>
                            
                            <!-- ✅ Dynamic Quick Action Buttons จาก Categories -->
                            <div class="flex items-center gap-2 flex-wrap">
                                <?php if (!empty($quick_buttons)): ?>
                                    <?php foreach($quick_buttons as $qb): 
                                        $cat_label = $qb['name_th'];
                                        $short_label = $cat_label;
                                        if (strpos($cat_label, '/') !== false) {
                                            $parts = explode('/', $cat_label);
                                            $short_label = trim(end($parts));
                                        } elseif (mb_strpos($cat_label, 'ระบบ') === 0) {
                                            $short_label = mb_substr($cat_label, 5);
                                        }
                                        $ai_query = "มี{$short_label}สำหรับรุ่นนี้ไหมครับ?";
                                    ?>
                                    <button type="button" class="quick-ai-btn shrink-0 text-[11px] font-bold bg-white/10 border border-white/15 text-gray-300 px-3.5 py-2 rounded-full hover:bg-[#e60000] hover:text-white hover:border-[#e60000] transition-colors" data-query="<?= htmlspecialchars($ai_query) ?>">
                                        <?php if (!empty($qb['icon_class'])): ?>
                                            <span class="material-symbols-outlined text-[13px] align-middle mr-0.5"><?= htmlspecialchars($qb['icon_class']) ?></span>
                                        <?php endif; ?>
                                        <?= htmlspecialchars($short_label) ?>
                                    </button>
                                    <?php endforeach; ?>
                                <?php else: ?>
                                    <button type="button" class="quick-ai-btn shrink-0 text-[11px] font-bold bg-white/10 border border-white/15 text-gray-300 px-3.5 py-2 rounded-full hover:bg-[#e60000] hover:text-white hover:border-[#e60000] transition-colors" data-query="มีล้อแม็กของรุ่นนี้ไหม?">ล้อแม็ก</button>
                                    <button type="button" class="quick-ai-btn shrink-0 text-[11px] font-bold bg-white/10 border border-white/15 text-gray-300 px-3.5 py-2 rounded-full hover:bg-[#e60000] hover:text-white hover:border-[#e60000] transition-colors" data-query="แนะนำโช้คอัพนุ่มๆให้หน่อย">โช้คอัพ</button>
                                    <button type="button" class="quick-ai-btn shrink-0 text-[11px] font-bold bg-white/10 border border-white/15 text-gray-300 px-3.5 py-2 rounded-full hover:bg-[#e60000] hover:text-white hover:border-[#e60000] transition-colors" data-query="อยากดูท่อไอเสียแต่งครับ">ท่อไอเสีย</button>
                                    <button type="button" class="quick-ai-btn shrink-0 text-[11px] font-bold bg-white/10 border border-white/15 text-gray-300 px-3.5 py-2 rounded-full hover:bg-[#e60000] hover:text-white hover:border-[#e60000] transition-colors" data-query="มีปั๊มเบรกสวยๆไหม?">เบรก/ปั๊ม</button>
                                <?php endif; ?>
                            </div>
                        </div>
                    </div>
                </div>

                <!-- ═══════════════════════════════════════════════════════ -->
                <!-- ✅ Card ล่าง: Chat เต็มความกว้าง -->
                <!-- ═══════════════════════════════════════════════════════ -->
                <div class="bg-white rounded-[24px] shadow-[0_4px_20px_rgba(0,0,0,0.03)] overflow-hidden border border-gray-100">
                    <!-- Chat Messages -->
                    <div id="chat-messages" class="p-6 overflow-y-auto space-y-5 h-[420px] bg-[#f8fafc]">
                        <div class="flex gap-3">
                            <div class="w-9 h-9 rounded-full bg-red-50 flex items-center justify-center shrink-0">
                                <span class="material-symbols-outlined text-[#e60000] text-[18px]">smart_toy</span>
                            </div>
                            <div class="bg-white border border-gray-100 shadow-[0_2px_10px_rgba(0,0,0,0.02)] rounded-[20px] rounded-tl-sm px-5 py-3.5 text-sm text-gray-700 max-w-[75%] leading-relaxed">
                                สวัสดีครับ! สนใจอะไหล่ส่วนไหนของ <b><?= htmlspecialchars($primary_vehicle['model_name']) ?></b> พิมพ์บอกช่างได้เลยครับเดี๋ยวช่างหาให้!
                            </div>
                        </div>
                    </div>
                    
                    <!-- Chat Input -->
                    <div class="p-5 bg-white border-t border-gray-100">
                        <?php if ($ai_remaining > 0): ?>
                        <form id="ai-garage-form" class="relative flex items-center">
                            <input type="hidden" name="csrf_token" value="<?= $csrf_token ?>">
                            <input type="text" name="website_url" value="" style="position:absolute;left:-9999px;opacity:0;height:0;width:0;" tabindex="-1" autocomplete="off" aria-hidden="true">
                            
                            <input type="text" id="ai-input" placeholder="พิมพ์ชื่ออะไหล่ที่ตามหา หรือถามอะไรก็ได้เลยครับ..." autocomplete="off" maxlength="500" class="w-full bg-gray-100 border-none rounded-full pl-6 pr-14 py-3.5 text-sm transition-all focus:ring-2 focus:ring-[#e60000] focus:bg-white outline-none">
                            <button type="submit" id="ai-submit" class="absolute right-1.5 w-10 h-10 bg-[#e60000] text-white rounded-full flex items-center justify-center hover:bg-red-700 shadow-md transition-transform hover:scale-105">
                                <span class="material-symbols-outlined text-[20px] ml-0.5">send</span>
                            </button>
                        </form>
                        <?php else: ?>
                        <div class="text-center p-4 bg-gray-100 text-gray-500 rounded-full text-sm font-bold" id="quota-empty-msg">โควต้าหมดแล้ว พรุ่งนี้มาคุยกันใหม่นะ!</div>
                        <?php endif; ?>
                    </div>
                </div>

                <?php if (!empty($recommended_products)): ?>
                <div class="mt-12" id="ai-product-section">
                    <div class="flex flex-col md:flex-row md:items-center justify-between mb-6 gap-4">
                        <h3 class="font-black text-gray-900 text-2xl flex items-center gap-2">
                            <span id="ai-product-title-text">สินค้าที่เหมาะกับรถของคุณ</span>
                        </h3>
                        
                        <div class="flex gap-2 self-end md:self-auto">
                            <button class="gp-prev w-9 h-9 rounded-full bg-white border border-gray-200 flex items-center justify-center text-gray-500 hover:bg-[#e60000] hover:text-white hover:border-[#e60000] transition-all shadow-sm">
                                <span class="material-symbols-outlined text-lg">chevron_left</span>
                            </button>
                            <button class="gp-next w-9 h-9 rounded-full bg-white border border-gray-200 flex items-center justify-center text-gray-500 hover:bg-[#e60000] hover:text-white hover:border-[#e60000] transition-all shadow-sm">
                                <span class="material-symbols-outlined text-lg">chevron_right</span>
                            </button>
                        </div>
                    </div>
                    
                    <div class="swiper garage-product-slider pb-4">
                        <div class="swiper-wrapper" id="ai-product-slider-wrapper">
                            <?php foreach($recommended_products as $p): 
                                $images = json_decode($p['images'], true) ?: [];
                                $img_url = !empty($images) ? $images[0] : 'assets/images/no-image.png';
                            ?>
                            <div class="swiper-slide h-auto">
                                <a href="product-detail.php?id=<?= $p['id'] ?>" class="bg-white rounded-[24px] overflow-hidden shadow-[0_4px_20px_rgba(0,0,0,0.03)] hover:shadow-[0_8px_30px_rgba(0,0,0,0.08)] transition-all group flex flex-col h-full border border-gray-100">
                                    <div class="aspect-square bg-gray-50 relative overflow-hidden">
                                        <img src="<?= htmlspecialchars($img_url) ?>" alt="<?= htmlspecialchars($p['name']) ?>" class="w-full h-full object-cover group-hover:scale-105 transition-transform duration-500" onerror="this.onerror=null; this.src='assets/images/no-image.png';">
                                        <?php if($p['condition_type'] == 'new'): ?>
                                            <span class="absolute top-3 left-3 bg-[#e60000] text-white text-xs font-bold px-3 py-1 rounded-full shadow-md">มือหนึ่ง</span>
                                        <?php else: ?>
                                            <span class="absolute top-3 left-3 bg-gray-800 text-white text-xs font-bold px-3 py-1 rounded-full shadow-md">มือสอง</span>
                                        <?php endif; ?>
                                    </div>
                                    <div class="p-5 flex flex-col flex-1">
                                        <p class="text-xs text-gray-400 font-bold mb-1 truncate"><?= htmlspecialchars($p['brand_name'] ?: 'General') ?></p>
                                        <h4 class="font-bold text-gray-800 text-[15px] line-clamp-2 leading-tight mb-3 group-hover:text-[#e60000] transition-colors flex-1"><?= htmlspecialchars($p['name']) ?></h4>
                                        <div class="flex items-center justify-between mt-auto pt-3 border-t border-gray-50">
                                            <p class="text-[#e60000] font-black text-lg">฿<?= number_format($p['price']) ?></p>
                                            <div class="w-8 h-8 rounded-full bg-gray-50 flex items-center justify-center text-gray-400 group-hover:bg-[#e60000] group-hover:text-white transition-colors">
                                                <span class="material-symbols-outlined text-[18px]">shopping_cart</span>
                                            </div>
                                        </div>
                                    </div>
                                </a>
                            </div>
                            <?php endforeach; ?>
                        </div>
                    </div>
                </div>
                <?php endif; ?>

                <?php endif; // end if($primary_vehicle) ?>
            </div>
        </div>
    </div>
</main>

<script src="https://cdn.jsdelivr.net/npm/swiper@11/swiper-bundle.min.js"></script>
<script>
const modelsData = <?= json_encode($modelsByBrand) ?>;

function updateModels() {
    const brandSelect = document.getElementById('brandSelect');
    const modelSelect = document.getElementById('modelSelect');
    const brandId = brandSelect.value;
    modelSelect.innerHTML = '<option value="" disabled selected>เลือกรุ่นรถ...</option>';
    if (brandId && modelsData[brandId]) {
        modelsData[brandId].forEach(model => {
            const option = document.createElement('option');
            option.value = model.id; option.textContent = model.name;
            modelSelect.appendChild(option);
        });
        modelSelect.disabled = false; modelSelect.classList.remove('opacity-50', 'cursor-not-allowed');
    } else {
        modelSelect.disabled = true; modelSelect.classList.add('opacity-50', 'cursor-not-allowed');
    }
}

// โชว์ซ่อนฟอร์มรถ
const btnShowAddCar = document.getElementById('btn-show-add-car');
const btnHideAddCar = document.getElementById('btn-hide-add-car');
const addCarForm = document.getElementById('add-car-form-container');

if (btnShowAddCar && addCarForm) {
    btnShowAddCar.addEventListener('click', () => { 
        addCarForm.classList.remove('hidden'); 
        addCarForm.classList.add('animate-fade-in-up'); 
        btnShowAddCar.classList.add('hidden');
    });
}
if (btnHideAddCar && addCarForm) {
    btnHideAddCar.addEventListener('click', () => { 
        addCarForm.classList.add('hidden'); 
        addCarForm.classList.remove('animate-fade-in-up'); 
        btnShowAddCar.classList.remove('hidden');
    });
}

// Global Swiper Variable
let garageProductSwiper;

document.addEventListener('DOMContentLoaded', function() {
    if(document.querySelector('.garage-product-slider')) {
        garageProductSwiper = new Swiper('.garage-product-slider', {
            slidesPerView: 2, spaceBetween: 16,
            navigation: { nextEl: '.gp-next', prevEl: '.gp-prev' },
            breakpoints: { 768: { slidesPerView: 3, spaceBetween: 20 }, 1024: { slidesPerView: 4, spaceBetween: 20 } }
        });
    }

    // Quick Action กดปุ่มลัด AI
    document.querySelectorAll('.quick-ai-btn').forEach(btn => {
        btn.addEventListener('click', function() {
            const query = this.getAttribute('data-query');
            const aiInput = document.getElementById('ai-input');
            if(aiInput && !aiInput.disabled) {
                aiInput.value = query;
                document.getElementById('ai-submit').click();
            }
        });
    });
});

// AI Form Submit & Dynamic UI
<?php if ($primary_vehicle && $ai_remaining > 0): ?>
const aiForm = document.getElementById('ai-garage-form');
const aiInput = document.getElementById('ai-input');
const chatBox = document.getElementById('chat-messages');
const aiBtn = document.getElementById('ai-submit');

// ✅ Chat History สำหรับส่งไป API (เก็บ context สนทนา)
const chatHistory = [];

// ✅ Helper: Escape HTML เพื่อป้องกัน XSS ตอนแสดงข้อความ user
function escapeHtml(text) {
    const div = document.createElement('div');
    div.textContent = text;
    return div.innerHTML;
}

function appendMessage(text, isUser = false) {
    const div = document.createElement('div');
    div.className = 'flex gap-3 ' + (isUser ? 'flex-row-reverse' : '');
    
    let avatar = isUser 
        ? `<div class="w-9 h-9 rounded-full bg-gray-800 flex items-center justify-center shrink-0"><span class="material-symbols-outlined text-white text-[18px]">person</span></div>` 
        : `<div class="w-9 h-9 rounded-full bg-red-50 flex items-center justify-center shrink-0"><span class="material-symbols-outlined text-[#e60000] text-[18px]">smart_toy</span></div>`;
    
    // ✅ User message: escapeHtml, AI message: DOMPurify sanitize
    let safeText = isUser ? escapeHtml(text) : DOMPurify.sanitize(text, { ALLOWED_TAGS: ['b', 'br', 'strong', 'em', 'span'], ALLOWED_ATTR: ['class'] });
    
    let bubble = isUser 
        ? `<div class="bg-gray-800 text-white rounded-[20px] rounded-tr-sm px-5 py-3.5 text-sm shadow-[0_2px_10px_rgba(0,0,0,0.05)] max-w-[85%] leading-relaxed">${safeText}</div>` 
        : `<div class="bg-white border border-gray-100 rounded-[20px] rounded-tl-sm px-5 py-3.5 text-sm text-gray-700 shadow-[0_2px_10px_rgba(0,0,0,0.02)] max-w-[85%] leading-relaxed html-content">${safeText}</div>`;
    
    div.innerHTML = avatar + bubble;
    chatBox.appendChild(div);
    chatBox.scrollTop = chatBox.scrollHeight;
}

function appendLoading() {
    const div = document.createElement('div');
    div.id = 'ai-typing';
    div.className = 'flex gap-3';
    div.innerHTML = `<div class="w-9 h-9 rounded-full bg-red-50 flex items-center justify-center shrink-0"><span class="material-symbols-outlined text-[#e60000] text-[18px]">smart_toy</span></div><div class="bg-white border border-gray-100 rounded-[20px] rounded-tl-sm px-5 py-3.5 flex items-center gap-1.5 shadow-[0_2px_10px_rgba(0,0,0,0.02)]"><div class="w-2 h-2 bg-gray-300 rounded-full animate-bounce"></div><div class="w-2 h-2 bg-gray-300 rounded-full animate-bounce" style="animation-delay: 0.1s"></div><div class="w-2 h-2 bg-gray-300 rounded-full animate-bounce" style="animation-delay: 0.2s"></div></div>`;
    chatBox.appendChild(div);
    chatBox.scrollTop = chatBox.scrollHeight;
}

aiForm.addEventListener('submit', function(e) {
    e.preventDefault();
    const query = aiInput.value.trim();
    if (!query) return;
    
    appendMessage(query, true);
    aiInput.value = '';
    aiInput.disabled = true;
    aiBtn.disabled = true;
    appendLoading();
    
    // ✅ บันทึก user message ลง history
    chatHistory.push({ role: 'user', text: query });
    
    const fd = new FormData();
    fd.append('query', query);
    fd.append('vehicle_model', '<?= addslashes($primary_vehicle['model_name']) ?>');
    fd.append('vehicle_brand', '<?= addslashes($primary_vehicle['brand']) ?>');
    fd.append('vehicle_model_id', '<?= (int)$primary_vehicle['vehicle_model_id'] ?>');
    fd.append('csrf_token', '<?= $csrf_token ?>');
    fd.append('website_url', ''); // ✅ Honeypot: ส่งค่าว่าง (บอทจะกรอกเอง)
    
    // ✅ ส่ง chat history (3 คู่ล่าสุด) เพื่อ AI จำบทสนทนาได้
    fd.append('chat_history', JSON.stringify(chatHistory.slice(-6)));
    
    fetch('api/ai-garage.php', { method: 'POST', body: fd })
    .then(r => r.json())
    .then(data => {
        document.getElementById('ai-typing').remove();
        
        if (data.error) {
            appendMessage(`<span class="text-red-500 font-bold">⚠️ ${escapeHtml(data.answer)}</span>`);
        } else {
            // ✅ Format markdown bold → HTML bold, newline → br
            let formattedAnswer = data.answer.replace(/\*\*(.*?)\*\*/g, '<b>$1</b>').replace(/\n/g, '<br>');
            appendMessage(formattedAnswer);
            
            // ✅ บันทึก AI response ลง history
            chatHistory.push({ role: 'model', text: data.answer });
            
            // อัปเดตโควต้า Real-time
            if (data.remaining_quota !== undefined) {
                let limit = 5;
                let rem = data.remaining_quota;
                
                document.getElementById('quota-text').innerText = rem + ' / ' + limit + ' ครั้ง';
                document.getElementById('quota-text').className = 'font-bold ' + (rem > 0 ? 'text-emerald-400' : 'text-red-400');
                
                let dotsHtml = '';
                for(let i=1; i<=limit; i++) {
                    let dotClass = i <= rem ? 'bg-emerald-500 shadow-[0_0_10px_rgba(16,185,129,0.5)]' : 'bg-gray-700';
                    dotsHtml += `<div class="w-8 h-2.5 rounded-full transition-all ${dotClass}"></div>`;
                }
                document.getElementById('quota-dots').innerHTML = dotsHtml;
                
                if(rem === 0) {
                    aiForm.style.display = 'none';
                    if(!document.getElementById('quota-empty-msg')) {
                        let emptyMsg = document.createElement('div');
                        emptyMsg.id = 'quota-empty-msg';
                        emptyMsg.className = 'text-center p-4 bg-gray-100 text-gray-500 rounded-full text-sm font-bold';
                        emptyMsg.innerText = 'โควต้าหมดแล้ว พรุ่งนี้มาคุยกันใหม่นะ!';
                        aiForm.parentNode.insertBefore(emptyMsg, aiForm.nextSibling);
                    }
                }
            }
            
            // อัปเดตสินค้าด้านล่าง
            if (data.products && data.products.length > 0) {
                document.getElementById('ai-product-title-text').innerHTML = `ผลการค้นหา: ${escapeHtml(data.search_kw)} สำหรับรถของคุณ`;
                const wrapper = document.getElementById('ai-product-slider-wrapper');
                let html = '';
                
                data.products.forEach(p => {
                    let badge = p.condition_type == 'new' 
                        ? `<span class="absolute top-3 left-3 bg-[#e60000] text-white text-xs font-bold px-3 py-1 rounded-full shadow-md">มือหนึ่ง</span>`
                        : `<span class="absolute top-3 left-3 bg-gray-800 text-white text-xs font-bold px-3 py-1 rounded-full shadow-md">มือสอง</span>`;
                    
                    html += `
                    <div class="swiper-slide h-auto animate-fade-in-up">
                        <a href="product-detail.php?id=${parseInt(p.id)}" class="bg-white rounded-[24px] overflow-hidden shadow-[0_4px_20px_rgba(0,0,0,0.03)] hover:shadow-[0_8px_30px_rgba(0,0,0,0.08)] transition-all group flex flex-col h-full border border-gray-100">
                            <div class="aspect-square bg-gray-50 relative overflow-hidden">
                                <img src="${escapeHtml(p.image_url)}" class="w-full h-full object-cover group-hover:scale-105 transition-transform duration-500" onerror="this.onerror=null; this.src='assets/images/no-image.png';">
                                ${badge}
                            </div>
                            <div class="p-5 flex flex-col flex-1">
                                <p class="text-xs text-gray-400 font-bold mb-1 truncate">${escapeHtml(p.brand_name)}</p>
                                <h4 class="font-bold text-gray-800 text-[15px] line-clamp-2 leading-tight mb-3 group-hover:text-[#e60000] transition-colors flex-1">${escapeHtml(p.name)}</h4>
                                <div class="flex items-center justify-between mt-auto pt-3 border-t border-gray-50">
                                    <p class="text-[#e60000] font-black text-lg">฿${escapeHtml(p.price_formatted)}</p>
                                    <div class="w-8 h-8 rounded-full bg-gray-50 flex items-center justify-center text-gray-400 group-hover:bg-[#e60000] group-hover:text-white transition-colors">
                                        <span class="material-symbols-outlined text-[18px]">shopping_cart</span>
                                    </div>
                                </div>
                            </div>
                        </a>
                    </div>`;
                });
                
                wrapper.innerHTML = html;
                if(garageProductSwiper) {
                    garageProductSwiper.update();
                    garageProductSwiper.slideTo(0);
                }
                
                setTimeout(() => {
                    document.getElementById('ai-product-section').scrollIntoView({ behavior: 'smooth', block: 'nearest' });
                }, 300);
            }
        }
        
        if (data.remaining_quota !== 0) {
            aiInput.disabled = false;
            aiBtn.disabled = false;
            aiInput.focus();
        }
    })
    .catch(err => {
        document.getElementById('ai-typing').remove();
        appendMessage(`<span class="text-red-500">เกิดข้อผิดพลาดในการเชื่อมต่อ กรุณาลองใหม่</span>`);
        aiInput.disabled = false; aiBtn.disabled = false;
    });
});
<?php endif; ?>
</script>

<?php require_once 'includes/footer.php'; ?>