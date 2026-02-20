<?php
// path/filename: GPFF/seller-consignment-form.php

session_start();
require_once 'config/config.php';
require_once 'config/database.php';
require_once 'includes/functions.php';

if (!isset($_SESSION['user_id'])) { header("Location: login.php"); exit(); }
$user_id = $_SESSION['user_id'];

$u_stmt = $pdo->prepare("SELECT role FROM users WHERE id=?");
$u_stmt->execute([$user_id]);
if ($u_stmt->fetchColumn() !== 'seller') { header("Location: dashboard.php"); exit(); }

$id = isset($_GET['id']) ? (int)$_GET['id'] : 0;
$item = null;
$existing_images = [];
$selected_models = [];

// --- AJAX: GET MESSAGES ---
if (isset($_GET['action']) && $_GET['action'] == 'get_messages' && $id > 0) {
    while(ob_get_level()) ob_end_clean();
    header('Content-Type: application/json');
    try {
        $pdo->prepare("UPDATE qc_messages SET is_read = 1 WHERE qc_id = ? AND sender_type = 'admin'")->execute([$id]);
        $stmt = $pdo->prepare("SELECT * FROM qc_messages WHERE qc_id = ? ORDER BY created_at ASC");
        $stmt->execute([$id]);
        $msgs = $stmt->fetchAll(PDO::FETCH_ASSOC);
        echo json_encode(['success' => true, 'data' => $msgs]);
    } catch(Exception $e) {
        echo json_encode(['success' => false, 'message' => $e->getMessage()]);
    }
    exit;
}

// Fetch Data (Edit Mode)
if ($id > 0) {
    $stmt = $pdo->prepare("SELECT * FROM qc_inspections WHERE id = ? AND seller_id = ?");
    $stmt->execute([$id, $user_id]);
    $item = $stmt->fetch(PDO::FETCH_ASSOC);
    if (!$item) { header("Location: seller-inventory.php"); exit(); }
    $existing_images = json_decode($item['qc_images'] ?? '[]', true) ?: [];
    
    // ดึงรายชื่อรถที่เคยเลือกไว้ มาแยกเป็น array เพื่อเช็ค Checked
    $models_raw = json_decode($item['compatible_models'] ?? '[]', true);
    if(is_array($models_raw)) {
        $selected_models = $models_raw;
    }
}

// ดึงหมวดหมู่ทั้งหมดเพื่อไปทำ 3-level dropdown ด้วย JS
$all_categories = $pdo->query("SELECT id, parent_id, name_th FROM categories ORDER BY name_th ASC")->fetchAll(PDO::FETCH_ASSOC);
$brands = $pdo->query("SELECT * FROM brands ORDER BY name ASC")->fetchAll();

// --- FETCH VEHICLE MODELS (ดึงรุ่นรถจัดกลุ่มตามแบรนด์) ---
$stmtModels = $pdo->query("SELECT m.name as model_name, b.name as brand_name 
                           FROM vehicle_models m 
                           JOIN vehicle_brands b ON m.brand_id = b.id 
                           WHERE m.status = 'active' AND b.status = 'active'
                           ORDER BY b.sort_order ASC, m.name ASC");
$vehicleModelsGrouped = [];
while($row = $stmtModels->fetch(PDO::FETCH_ASSOC)) {
    $vehicleModelsGrouped[$row['brand_name']][] = $row['model_name'];
}

// --- POST: SEND MESSAGE ---
if ($_SERVER['REQUEST_METHOD'] == 'POST' && ($_POST['action'] ?? '') == 'send_message' && $id > 0) {
    while(ob_get_level()) ob_end_clean();
    header('Content-Type: application/json');
    $msg = trim($_POST['message'] ?? '');
    if (!empty($msg)) {
        $pdo->prepare("INSERT INTO qc_messages (qc_id, sender_type, sender_id, message, created_at) VALUES (?, 'user', ?, ?, NOW())")
            ->execute([$id, $user_id, $msg]);
        echo json_encode(['success' => true]);
    } else {
        echo json_encode(['success' => false, 'message' => 'Empty message']);
    }
    exit;
}

// --- POST: SAVE QC ---
if ($_SERVER['REQUEST_METHOD'] == 'POST' && (isset($_POST['name']) || ($_POST['action'] ?? '') == 'save_qc')) {
    $name              = trim($_POST['name']);
    
    // จัดการ 3 Level Category
    $category_id_1     = !empty($_POST['category_id_1']) ? $_POST['category_id_1'] : null;
    $category_id_2     = !empty($_POST['category_id_2']) ? $_POST['category_id_2'] : null;
    $category_id_3     = !empty($_POST['category_id_3']) ? $_POST['category_id_3'] : null;
    $category_id       = $category_id_3 ?: ($category_id_2 ?: $category_id_1);
    
    $brand_id          = !empty($_POST['brand_id']) ? $_POST['brand_id'] : null;
    $description       = trim($_POST['description']);
    $seller_note       = trim($_POST['seller_note']);
    $price             = floatval(str_replace(',', '', $_POST['price']));
    $original_price    = !empty($_POST['original_price']) ? floatval(str_replace(',', '', $_POST['original_price'])) : null;
    $condition_type    = $_POST['condition_type'];
    $condition_percent = intval($_POST['condition_percent']);

    // --- จัดการ Compatible Models ที่ส่งมาเป็น Array ---
    $models_arr = isset($_POST['compatible_models']) && is_array($_POST['compatible_models']) ? $_POST['compatible_models'] : [];
    // เพิ่มคำว่า Universal เข้าไปถ้ายูสเซอร์กรอกในช่อง "อื่นๆ" (กรณีถ้าเราจะมีช่องให้กรอก)
    if(isset($_POST['compatible_models_other']) && !empty(trim($_POST['compatible_models_other']))) {
        $models_arr[] = trim($_POST['compatible_models_other']);
    }
    $compatible_models_json = json_encode(array_values(array_unique($models_arr)), JSON_UNESCAPED_UNICODE);

    // Image validation + handle kept/deleted images
    $kept_images = isset($_POST['kept_images']) ? json_decode($_POST['kept_images'], true) : [];
    $final_images = is_array($kept_images) ? $kept_images : [];

    if (isset($_FILES['images'])) {
        $allowed_ext = ['jpg', 'jpeg', 'png', 'webp'];
        $total = count($_FILES['images']['name']);
        for ($i = 0; $i < $total; $i++) {
            if ($_FILES['images']['error'][$i] !== 0) continue;
            $ext = strtolower(pathinfo($_FILES['images']['name'][$i], PATHINFO_EXTENSION));
            if (!in_array($ext, $allowed_ext)) continue;
            $new_name   = 'qc_' . $user_id . '_' . time() . '_' . $i . '.' . $ext;
            $target_dir = 'assets/uploads/qc/';
            if (!is_dir($target_dir)) mkdir($target_dir, 0777, true);
            if (move_uploaded_file($_FILES['images']['tmp_name'][$i], $target_dir . $new_name)) {
                $final_images[] = $target_dir . $new_name;
            }
        }
    }
    $qc_images_json = json_encode($final_images);

    if ($id > 0) {
        $pdo->prepare("UPDATE qc_inspections SET name=?, description=?, seller_note=?, category_id=?, category_id_1=?, category_id_2=?, category_id_3=?, brand_id=?, price=?, original_price=?, condition_type=?, condition_percent=?, compatible_models=?, qc_images=?, qc_status='pending', updated_at=NOW() WHERE id=? AND seller_id=?")
            ->execute([$name, $description, $seller_note, $category_id, $category_id_1, $category_id_2, $category_id_3, $brand_id, $price, $original_price, $condition_type, $condition_percent, $compatible_models_json, $qc_images_json, $id, $user_id]);
        header("Location: seller-inventory.php?msg=updated"); exit();
    } else {
        $pdo->prepare("INSERT INTO qc_inspections (seller_id, name, description, seller_note, category_id, category_id_1, category_id_2, category_id_3, brand_id, price, original_price, condition_type, condition_percent, compatible_models, qc_images, qc_status, created_at) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, 'pending', NOW())")
            ->execute([$user_id, $name, $description, $seller_note, $category_id, $category_id_1, $category_id_2, $category_id_3, $brand_id, $price, $original_price, $condition_type, $condition_percent, $compatible_models_json, $qc_images_json]);
        header("Location: seller-inventory.php?tab=pending&msg=success"); exit();
    }
}

$page_title = ($id > 0 ? "แก้ไข" : "แจ้ง") . "ฝากขายสินค้า | GP.Parts";
require_once 'includes/header.php';
?>

<style>
    .custom-scrollbar::-webkit-scrollbar { width: 6px; }
    .custom-scrollbar::-webkit-scrollbar-thumb { background: #cbd5e1; border-radius: 10px; }
    @keyframes fadeInUp { from { opacity:0; transform:translateY(5px); } to { opacity:1; transform:translateY(0); } }
    .animate-fade-in-up { animation: fadeInUp 0.3s ease-out forwards; }
    
    /* ซ่อน Scrollbar ของ Dropdown รุ่นรถ ให้ดูสะอาดตาขึ้น */
    .no-scrollbar::-webkit-scrollbar { display: none; }
    .no-scrollbar { -ms-overflow-style: none; scrollbar-width: none; }
</style>

<main class="w-full max-w-[1440px] mx-auto px-4 md:px-6 py-6 font-sans min-h-[80vh] bg-[#f8fafc]">

    <nav class="flex items-center gap-2 text-sm text-gray-500 mb-6">
        <a href="seller-inventory.php" class="hover:text-[#e60000] transition-colors font-medium">คลังสินค้า</a>
        <span class="material-symbols-outlined text-[14px]">chevron_right</span>
        <span class="text-gray-800 font-semibold"><?= $id > 0 ? "แก้ไขข้อมูล #$id" : "แจ้งฝากขาย" ?></span>
    </nav>

    <div class="flex flex-col lg:flex-row gap-6">

        <aside class="hidden lg:block lg:w-1/4 flex-shrink-0">
            <?php require_once 'includes/user_sidebar.php'; ?>
        </aside>

        <div class="flex-1 lg:w-3/4 min-w-0 space-y-5">

            <form method="POST" enctype="multipart/form-data" id="consignmentForm">
                <input type="hidden" name="action" value="save_qc">
                <input type="hidden" name="kept_images" id="keptImagesInput" value="<?= htmlspecialchars(json_encode($existing_images)) ?>">

                <div class="bg-white rounded-[24px] shadow-[0_4px_20px_rgba(0,0,0,0.03)] p-6 flex flex-col md:flex-row justify-between items-start md:items-center gap-4 mb-5">
                    <div class="flex items-center gap-4">
                        <div class="w-12 h-12 rounded-full bg-[#e60000] text-white flex items-center justify-center shrink-0">
                            <span class="material-symbols-outlined"><?= $id > 0 ? 'edit_note' : 'add_box' ?></span>
                        </div>
                        <div>
                            <h1 class="text-xl font-black text-gray-900"><?= $id > 0 ? 'แก้ไขข้อมูลสินค้า' : 'แจ้งส่งของฝากขาย' ?></h1>
                            <p class="text-xs text-gray-400 mt-0.5">
                                <?= $id > 0 ? 'แก้ไขตามที่ QC แนะนำ แล้วกดบันทึกเพื่อส่งตรวจใหม่' : 'กรอกข้อมูลให้ครบถ้วนเพื่อความรวดเร็วในการ QC' ?>
                            </p>
                        </div>
                    </div>
                    <div class="flex gap-2 w-full md:w-auto">
                        <a href="seller-inventory.php" class="flex-1 md:flex-none px-6 py-2.5 rounded-full border border-gray-200 text-gray-600 font-bold hover:bg-gray-50 text-sm text-center transition-all">ยกเลิก</a>
                        <button type="submit" class="flex-1 md:flex-none bg-[#e60000] hover:bg-red-700 text-white px-8 py-2.5 rounded-full font-bold text-sm transition-all flex items-center justify-center gap-2 transform hover:-translate-y-0.5">
                            <span class="material-symbols-outlined text-lg">save</span> บันทึกข้อมูล
                        </button>
                    </div>
                </div>

                <?php if($id > 0 && !empty($item['qc_status']) && $item['qc_status'] == 'rejected'): ?>
                <div class="bg-red-50 border border-red-100 rounded-[20px] p-5 flex items-start gap-4 mb-5">
                    <span class="material-symbols-outlined text-[#e60000] text-2xl shrink-0 mt-0.5">error</span>
                    <div>
                        <p class="font-bold text-red-800">สินค้านี้ไม่ผ่าน QC — กรุณาแก้ไขและบันทึกใหม่</p>
                        <?php if(!empty($item['qc_notes'])): ?>
                        <p class="text-sm text-red-600 mt-1"><?= nl2br(htmlspecialchars($item['qc_notes'])) ?></p>
                        <?php endif; ?>
                    </div>
                </div>
                <?php endif; ?>

                <div class="grid grid-cols-1 xl:grid-cols-3 gap-5">

                    <div class="xl:col-span-2 space-y-5">

                        <?php if($id > 0): ?>
                        <div class="bg-white rounded-[24px] shadow-[0_4px_20px_rgba(0,0,0,0.03)] flex flex-col overflow-hidden" style="height:380px" id="chat-box">
                            <div class="px-6 py-4 border-b border-gray-50 flex items-center justify-between shrink-0">
                                <h3 class="font-bold text-gray-900 flex items-center gap-2">
                                    <span class="material-symbols-outlined text-blue-500 text-xl">forum</span>
                                    แชทกับเจ้าหน้าที่ QC
                                </h3>
                                <span class="text-[10px] text-gray-400 bg-gray-100 px-2.5 py-1 rounded-full">สอบถาม / แจ้งแก้ไข</span>
                            </div>
                            <div class="flex-1 overflow-y-auto p-5 space-y-3 bg-gray-50/30 custom-scrollbar" id="messages-container">
                                <div class="h-full flex flex-col items-center justify-center text-gray-300">
                                    <span class="material-symbols-outlined text-4xl mb-2 animate-spin">sync</span>
                                </div>
                            </div>
                            <div class="p-4 border-t border-gray-100 bg-white shrink-0">
                                <div class="relative flex items-center">
                                    <input type="text" id="chat-input" placeholder="พิมพ์ข้อความ..."
                                           class="w-full bg-gray-100 border-none rounded-full pl-5 pr-14 py-3.5 text-sm focus:ring-2 focus:ring-[#e60000] focus:bg-white transition-all"
                                           autocomplete="off">
                                    <button type="button" id="chat-submit-btn"
                                            class="absolute right-1.5 w-10 h-10 bg-[#e60000] text-white rounded-full flex items-center justify-center hover:bg-red-700 shadow-md transition-all hover:scale-105 active:scale-95">
                                        <span class="material-symbols-outlined text-xl ml-0.5">send</span>
                                    </button>
                                </div>
                            </div>
                        </div>
                        <?php endif; ?>

                        <div class="bg-white rounded-[24px] shadow-[0_4px_20px_rgba(0,0,0,0.03)] p-6 md:p-8">
                            <h2 class="font-bold text-gray-900 text-lg mb-6 flex items-center gap-2 pb-4 border-b border-gray-50">
                                <span class="material-symbols-outlined text-gray-400">inventory_2</span> ข้อมูลสินค้า
                            </h2>
                            <div class="space-y-5">
                                <div>
                                    <label class="block text-xs font-bold text-gray-400 uppercase tracking-wider mb-2 ml-1">ชื่อสินค้า <span class="text-red-500">*</span></label>
                                    <input type="text" name="name" required
                                           value="<?= htmlspecialchars($item['name'] ?? '') ?>"
                                           placeholder="ระบุชื่อสินค้าให้ชัดเจน เช่น โช้ค Ohlins HO-818..."
                                           class="w-full bg-gray-100 border-none rounded-full px-5 py-3 text-sm font-medium focus:ring-2 focus:ring-[#e60000] focus:bg-white transition-all outline-none">
                                </div>
                                
                                <div class="grid grid-cols-1 md:grid-cols-3 gap-4">
                                    <div>
                                        <label class="block text-xs font-bold text-gray-400 uppercase tracking-wider mb-2 ml-1">หมวดหมู่หลัก <span class="text-red-500">*</span></label>
                                        <div class="relative">
                                            <select name="category_id_1" id="cat1" required class="w-full bg-gray-100 border-none rounded-full px-5 py-3 text-sm font-medium focus:ring-2 focus:ring-[#e60000] focus:bg-white transition-all outline-none appearance-none cursor-pointer">
                                                <option value="">-- หมวดหมู่หลัก --</option>
                                            </select>
                                            <span class="material-symbols-outlined absolute right-4 top-1/2 -translate-y-1/2 text-gray-400 pointer-events-none text-lg">expand_more</span>
                                        </div>
                                    </div>
                                    <div>
                                        <label class="block text-xs font-bold text-gray-400 uppercase tracking-wider mb-2 ml-1">หมวดหมู่ย่อย</label>
                                        <div class="relative">
                                            <select name="category_id_2" id="cat2" disabled class="w-full bg-gray-100 border-none rounded-full px-5 py-3 text-sm font-medium focus:ring-2 focus:ring-[#e60000] focus:bg-white transition-all outline-none appearance-none cursor-pointer disabled:opacity-50 disabled:cursor-not-allowed">
                                                <option value="">-- หมวดหมู่ย่อย --</option>
                                            </select>
                                            <span class="material-symbols-outlined absolute right-4 top-1/2 -translate-y-1/2 text-gray-400 pointer-events-none text-lg">expand_more</span>
                                        </div>
                                    </div>
                                    <div>
                                        <label class="block text-xs font-bold text-gray-400 uppercase tracking-wider mb-2 ml-1">หมวดย่อยระดับ 3</label>
                                        <div class="relative">
                                            <select name="category_id_3" id="cat3" disabled class="w-full bg-gray-100 border-none rounded-full px-5 py-3 text-sm font-medium focus:ring-2 focus:ring-[#e60000] focus:bg-white transition-all outline-none appearance-none cursor-pointer disabled:opacity-50 disabled:cursor-not-allowed">
                                                <option value="">-- หมวดย่อยระดับ 3 --</option>
                                            </select>
                                            <span class="material-symbols-outlined absolute right-4 top-1/2 -translate-y-1/2 text-gray-400 pointer-events-none text-lg">expand_more</span>
                                        </div>
                                    </div>
                                </div>
                                
                                <div class="grid grid-cols-1 md:grid-cols-2 gap-5">
                                    <div>
                                        <label class="block text-xs font-bold text-gray-400 uppercase tracking-wider mb-2 ml-1">ยี่ห้ออะไหล่ (แบรนด์)</label>
                                        <div class="relative">
                                            <select name="brand_id" class="w-full bg-gray-100 border-none rounded-full px-5 py-3 text-sm font-medium focus:ring-2 focus:ring-[#e60000] focus:bg-white transition-all outline-none appearance-none cursor-pointer">
                                                <option value="">-- ไม่ระบุ --</option>
                                                <?php foreach($brands as $b): ?>
                                                <option value="<?= $b['id'] ?>" <?= ($item && $item['brand_id'] == $b['id']) ? 'selected' : '' ?>><?= $b['name'] ?></option>
                                                <?php endforeach; ?>
                                            </select>
                                            <span class="material-symbols-outlined absolute right-4 top-1/2 -translate-y-1/2 text-gray-400 pointer-events-none text-lg">expand_more</span>
                                        </div>
                                    </div>
                                </div>
                                
                                <div>
                                    <div class="flex items-center justify-between mb-2">
                                        <label class="block text-xs font-bold text-gray-400 uppercase tracking-wider ml-1">รุ่นรถที่รองรับ</label>
                                        <span class="text-[10px] text-gray-400 bg-gray-100 px-2 py-0.5 rounded-full">เลือกได้มากกว่า 1 รุ่น</span>
                                    </div>
                                    
                                    <div class="relative">
                                        <div id="modelSelectBtn" class="w-full min-h-[44px] bg-gray-100 border-2 border-transparent hover:border-gray-200 rounded-[20px] px-5 py-2.5 flex items-center justify-between cursor-pointer transition-colors focus-within:border-[#e60000] focus-within:bg-white">
                                            <div id="modelSelectPlaceholder" class="text-sm font-medium text-gray-400">คลิกเพื่อเลือกรุ่นรถที่ใส่ได้...</div>
                                            <div id="modelSelectTags" class="flex flex-wrap gap-1.5 hidden"></div>
                                            <span class="material-symbols-outlined text-gray-400 transition-transform duration-200" id="modelSelectIcon">expand_more</span>
                                        </div>
                                        
                                        <div id="modelDropdownPanel" class="absolute z-50 top-full left-0 right-0 mt-2 bg-white rounded-[20px] shadow-[0_10px_40px_rgba(0,0,0,0.12)] border border-gray-100 overflow-hidden hidden">
                                            <div class="p-3 border-b border-gray-50">
                                                <div class="relative">
                                                    <span class="material-symbols-outlined absolute left-3 top-1/2 -translate-y-1/2 text-gray-400 text-sm">search</span>
                                                    <input type="text" id="modelSearchInput" placeholder="ค้นหารุ่นรถ..." class="w-full bg-gray-50 border-none rounded-full pl-9 pr-4 py-2 text-sm focus:ring-1 focus:ring-[#e60000] outline-none">
                                                </div>
                                            </div>
                                            
                                            <div class="max-h-[250px] overflow-y-auto p-2 no-scrollbar" id="modelListContainer">
                                                <label class="flex items-center gap-3 p-2.5 rounded-xl hover:bg-gray-50 cursor-pointer transition-colors">
                                                    <input type="checkbox" name="compatible_models[]" value="Universal" class="model-checkbox w-4 h-4 text-[#e60000] rounded focus:ring-0 border-gray-300" <?= in_array('Universal', $selected_models) ? 'checked' : '' ?>>
                                                    <span class="text-sm font-bold text-gray-800">ใส่ได้ทุกรุ่น (Universal)</span>
                                                </label>
                                                
                                                <?php foreach($vehicleModelsGrouped as $brandName => $models): ?>
                                                <div class="mt-3 mb-1 px-3 text-[10px] font-black text-gray-400 uppercase tracking-widest brand-group-header"><?= $brandName ?></div>
                                                <?php foreach($models as $mName): ?>
                                                <label class="flex items-center gap-3 p-2.5 rounded-xl hover:bg-gray-50 cursor-pointer transition-colors model-item">
                                                    <input type="checkbox" name="compatible_models[]" value="<?= htmlspecialchars($mName) ?>" class="model-checkbox w-4 h-4 text-[#e60000] rounded focus:ring-0 border-gray-300" <?= in_array($mName, $selected_models) ? 'checked' : '' ?>>
                                                    <span class="text-sm font-medium text-gray-700 model-name-text"><?= htmlspecialchars($mName) ?></span>
                                                </label>
                                                <?php endforeach; endforeach; ?>
                                                
                                                <div id="modelNoResult" class="text-center py-4 text-sm text-gray-400 hidden">ไม่พบรุ่นรถที่ค้นหา</div>
                                            </div>
                                            
                                            <div class="p-3 bg-gray-50 border-t border-gray-100">
                                                <input type="text" name="compatible_models_other" placeholder="รุ่นอื่นๆ (พิมพ์เพิ่มเองได้)" class="w-full bg-white border border-gray-200 rounded-full px-4 py-2 text-sm focus:ring-1 focus:ring-[#e60000] outline-none">
                                            </div>
                                        </div>
                                    </div>
                                </div>
                            </div>
                        </div>

                        <div class="bg-white rounded-[24px] shadow-[0_4px_20px_rgba(0,0,0,0.03)] p-6 md:p-8">
                            <h2 class="font-bold text-gray-900 text-lg mb-6 flex items-center gap-2 pb-4 border-b border-gray-50">
                                <span class="material-symbols-outlined text-gray-400">fact_check</span> รายละเอียด & สภาพ
                            </h2>
                            <div class="space-y-5">
                                <div class="grid grid-cols-1 md:grid-cols-2 gap-5">
                                    <div>
                                        <label class="block text-xs font-bold text-gray-400 uppercase tracking-wider mb-2 ml-1">ประเภทสภาพ</label>
                                        <div class="flex gap-3">
                                            <label class="flex-1 cursor-pointer">
                                                <input type="radio" name="condition_type" value="used" <?= (!$item || ($item['condition_type'] ?? 'used') == 'used') ? 'checked' : '' ?> class="peer hidden">
                                                <div class="text-center py-3 rounded-full bg-gray-100 text-gray-600 peer-checked:bg-red-50 peer-checked:text-[#e60000] peer-checked:font-black font-bold text-sm transition-all border-2 border-transparent peer-checked:border-[#e60000]">มือสอง</div>
                                            </label>
                                            <label class="flex-1 cursor-pointer">
                                                <input type="radio" name="condition_type" value="new" <?= (($item['condition_type'] ?? '') == 'new') ? 'checked' : '' ?> class="peer hidden">
                                                <div class="text-center py-3 rounded-full bg-gray-100 text-gray-600 peer-checked:bg-red-50 peer-checked:text-[#e60000] peer-checked:font-black font-bold text-sm transition-all border-2 border-transparent peer-checked:border-[#e60000]">ของใหม่</div>
                                            </label>
                                        </div>
                                    </div>
                                    <div>
                                        <label class="block text-xs font-bold text-gray-400 uppercase tracking-wider mb-2 ml-1">ประเมินสภาพ (%)</label>
                                        <input type="number" name="condition_percent" min="1" max="100"
                                               value="<?= $item['condition_percent'] ?? 90 ?>"
                                               class="w-full bg-gray-100 border-none rounded-full px-5 py-3 text-sm font-medium focus:ring-2 focus:ring-[#e60000] focus:bg-white transition-all outline-none text-center text-lg font-black">
                                    </div>
                                </div>

                                <div>
                                    <label class="block text-xs font-bold text-gray-400 uppercase tracking-wider mb-2 ml-1">รายละเอียดสินค้า / ตำหนิ</label>
                                    <textarea name="description" rows="4"
                                              placeholder="อธิบายสภาพสินค้าอย่างละเอียด รอยตำหนิ การใช้งาน..."
                                              class="w-full bg-gray-100 border-none rounded-2xl px-5 py-4 text-sm font-medium focus:ring-2 focus:ring-[#e60000] focus:bg-white transition-all outline-none resize-none"><?= htmlspecialchars($item['description'] ?? '') ?></textarea>
                                </div>

                                <div>
                                    <label class="block text-xs font-bold text-gray-400 uppercase tracking-wider mb-2 ml-1">หมายเหตุถึงแอดมิน (ไม่โชว์หน้าร้าน)</label>
                                    <textarea name="seller_note" rows="2"
                                              placeholder="ข้อมูลพิเศษหรือคำขอถึงแอดมิน..."
                                              class="w-full bg-blue-50 border-none rounded-2xl px-5 py-4 text-sm font-medium text-blue-800 placeholder-blue-300 focus:ring-2 focus:ring-blue-400 focus:bg-white transition-all outline-none resize-none"><?= htmlspecialchars($item['seller_note'] ?? '') ?></textarea>
                                </div>
                            </div>
                        </div>

                    </div>

                    <div class="space-y-5">

                        <div class="bg-white rounded-[24px] shadow-[0_4px_20px_rgba(0,0,0,0.03)] p-6 md:p-8">
                            <h2 class="font-bold text-gray-900 text-lg mb-5 flex items-center gap-2 pb-4 border-b border-gray-50">
                                <span class="material-symbols-outlined text-gray-400">payments</span> ราคา
                            </h2>
                            <div class="space-y-4">
                                <div>
                                    <label class="block text-xs font-bold text-gray-400 uppercase tracking-wider mb-2 ml-1">ราคาที่ต้องการขาย <span class="text-red-500">*</span></label>
                                    <div class="relative">
                                        <span class="absolute left-5 top-1/2 -translate-y-1/2 font-black text-gray-400">฿</span>
                                        <input type="number" name="price" required
                                               value="<?= $item['price'] ?? '' ?>" placeholder="0"
                                               class="w-full bg-gray-100 border-none rounded-full pl-10 pr-5 py-3 text-xl font-black text-[#e60000] focus:ring-2 focus:ring-[#e60000] focus:bg-white transition-all outline-none text-right">
                                    </div>
                                </div>
                                <div>
                                    <label class="block text-xs font-bold text-gray-400 uppercase tracking-wider mb-2 ml-1">ราคาเต็ม/มือหนึ่ง</label>
                                    <div class="relative">
                                        <span class="absolute left-5 top-1/2 -translate-y-1/2 font-black text-gray-300">฿</span>
                                        <input type="number" name="original_price"
                                               value="<?= $item['original_price'] ?? '' ?>" placeholder="0"
                                               class="w-full bg-gray-100 border-none rounded-full pl-10 pr-5 py-3 font-bold text-gray-500 focus:ring-2 focus:ring-[#e60000] focus:bg-white transition-all outline-none text-right">
                                    </div>
                                </div>
                            </div>
                        </div>

                        <div class="bg-white rounded-[24px] shadow-[0_4px_20px_rgba(0,0,0,0.03)] p-6 md:p-8">
                            <h2 class="font-bold text-gray-900 text-lg mb-5 flex items-center gap-2 pb-4 border-b border-gray-50">
                                <span class="material-symbols-outlined text-gray-400">add_a_photo</span> รูปภาพสินค้า
                            </h2>

                            <label class="block cursor-pointer group relative">
                                <div class="w-full border-2 border-dashed border-gray-200 rounded-[18px] p-6 text-center group-hover:border-[#e60000] group-hover:bg-red-50/20 transition-all">
                                    <span class="material-symbols-outlined text-3xl text-gray-300 group-hover:text-[#e60000] transition-colors mb-2 block">cloud_upload</span>
                                    <p class="font-bold text-gray-600 text-sm group-hover:text-[#e60000] transition-colors">คลิกเพื่ออัปโหลด</p>
                                    <p class="text-xs text-gray-400 mt-1">JPG, PNG, WEBP เท่านั้น (สูงสุด 10 รูป)</p>
                                </div>
                                <input type="file" name="images[]" id="imgInput" multiple accept=".jpg,.jpeg,.png,.webp,image/jpeg,image/png,image/webp" class="hidden" onchange="addNewImages(this)">
                            </label>

                            <div id="image-grid" class="grid grid-cols-3 gap-2 mt-4"></div>
                            <p class="text-[10px] text-gray-400 mt-2 text-center" id="img-count"></p>
                        </div>

                    </div>
                </div>

            </form>
        </div>
    </div>
</main>

<script>
// ==========================================
//  Category Cascading 3 Levels
// ==========================================
const categoriesData = <?= json_encode($all_categories) ?>;
const currentCat1 = <?= $item['category_id_1'] ?? 'null' ?>;
const currentCat2 = <?= $item['category_id_2'] ?? 'null' ?>;
const currentCat3 = <?= $item['category_id_3'] ?? 'null' ?>;

const cat1 = document.getElementById('cat1');
const cat2 = document.getElementById('cat2');
const cat3 = document.getElementById('cat3');

function populateCat1() {
    cat1.innerHTML = '<option value="">-- หมวดหมู่หลัก --</option>';
    const roots = categoriesData.filter(c => !c.parent_id);
    roots.forEach(c => {
        let opt = document.createElement('option');
        opt.value = c.id;
        opt.textContent = c.name_th;
        if (currentCat1 == c.id) opt.selected = true;
        cat1.appendChild(opt);
    });
    if (currentCat1) populateCat2(currentCat1);
}

function populateCat2(parentId) {
    cat2.innerHTML = '<option value="">-- หมวดหมู่ย่อย --</option>';
    cat3.innerHTML = '<option value="">-- หมวดย่อยระดับ 3 --</option>';
    cat2.disabled = true;
    cat3.disabled = true;

    if (!parentId) return;

    const children = categoriesData.filter(c => c.parent_id == parentId);
    if (children.length > 0) {
        cat2.disabled = false;
        children.forEach(c => {
            let opt = document.createElement('option');
            opt.value = c.id;
            opt.textContent = c.name_th;
            if (currentCat2 == c.id) opt.selected = true;
            cat2.appendChild(opt);
        });
        if (currentCat2) populateCat3(currentCat2);
    }
}

function populateCat3(parentId) {
    cat3.innerHTML = '<option value="">-- หมวดย่อยระดับ 3 --</option>';
    cat3.disabled = true;

    if (!parentId) return;

    const children = categoriesData.filter(c => c.parent_id == parentId);
    if (children.length > 0) {
        cat3.disabled = false;
        children.forEach(c => {
            let opt = document.createElement('option');
            opt.value = c.id;
            opt.textContent = c.name_th;
            if (currentCat3 == c.id) opt.selected = true;
            cat3.appendChild(opt);
        });
    }
}

cat1.addEventListener('change', function() { populateCat2(this.value); });
cat2.addEventListener('change', function() { populateCat3(this.value); });

// Initial load
populateCat1();


// ==========================================
//  Custom Multi-select Dropdown (รุ่นรถ)
// ==========================================
const modelBtn = document.getElementById('modelSelectBtn');
const modelPanel = document.getElementById('modelDropdownPanel');
const modelIcon = document.getElementById('modelSelectIcon');
const modelCheckboxes = document.querySelectorAll('.model-checkbox');
const modelPlaceholder = document.getElementById('modelSelectPlaceholder');
const modelTags = document.getElementById('modelSelectTags');
const modelSearch = document.getElementById('modelSearchInput');

// Toggle dropdown
modelBtn.addEventListener('click', (e) => {
    e.stopPropagation();
    modelPanel.classList.toggle('hidden');
    if(!modelPanel.classList.contains('hidden')) {
        modelIcon.classList.add('rotate-180');
        modelSearch.focus();
    } else {
        modelIcon.classList.remove('rotate-180');
    }
});

// Close when click outside
document.addEventListener('click', (e) => {
    if(!modelBtn.contains(e.target) && !modelPanel.contains(e.target)) {
        modelPanel.classList.add('hidden');
        modelIcon.classList.remove('rotate-180');
    }
});

// Update selected tags UI
function updateModelTags() {
    const selected = Array.from(modelCheckboxes).filter(cb => cb.checked).map(cb => cb.value);
    
    if(selected.length > 0) {
        modelPlaceholder.classList.add('hidden');
        modelTags.classList.remove('hidden');
        
        let html = '';
        const limit = 3;
        
        selected.slice(0, limit).forEach(val => {
            html += `<span class="bg-red-50 text-[#e60000] border border-red-100 px-2 py-0.5 rounded-md text-xs font-bold">${val}</span>`;
        });
        
        if(selected.length > limit) {
            html += `<span class="bg-gray-100 text-gray-500 px-2 py-0.5 rounded-md text-xs font-bold">+${selected.length - limit}</span>`;
        }
        
        modelTags.innerHTML = html;
    } else {
        modelPlaceholder.classList.remove('hidden');
        modelTags.classList.add('hidden');
        modelTags.innerHTML = '';
    }
}

// Bind change event to checkboxes
modelCheckboxes.forEach(cb => {
    cb.addEventListener('change', updateModelTags);
});

// Search filter
modelSearch.addEventListener('input', (e) => {
    const term = e.target.value.toLowerCase();
    const items = document.querySelectorAll('.model-item');
    const headers = document.querySelectorAll('.brand-group-header');
    let hasResult = false;
    
    items.forEach(item => {
        const text = item.querySelector('.model-name-text').textContent.toLowerCase();
        if(text.includes(term)) {
            item.style.display = 'flex';
            hasResult = true;
        } else {
            item.style.display = 'none';
        }
    });
    
    // ซ่อน/แสดง Header ของแบรนด์ (ซ่อนถ้าลูกหายหมด)
    headers.forEach(header => {
        let sibling = header.nextElementSibling;
        let hasVisibleChild = false;
        while(sibling && sibling.classList.contains('model-item')) {
            if(sibling.style.display !== 'none') {
                hasVisibleChild = true;
                break;
            }
            sibling = sibling.nextElementSibling;
        }
        header.style.display = hasVisibleChild ? 'block' : 'none';
    });
    
    document.getElementById('modelNoResult').classList.toggle('hidden', hasResult);
});

// Initial call to set tags if edit mode
updateModelTags();


// ==========================================
//  Image Manager
// ==========================================
let existingImgs = <?= json_encode($existing_images) ?>; 
let newFiles     = [];

function renderImageGrid() {
    const grid  = document.getElementById('image-grid');
    const count = document.getElementById('img-count');
    let html = '';
    const total = existingImgs.length + newFiles.length;

    existingImgs.forEach((path, idx) => {
        const src = path.startsWith('http') ? path : path;
        html += `
        <div class="relative aspect-square rounded-xl overflow-hidden border border-gray-200 bg-gray-50 group">
            <img src="${src}" class="w-full h-full object-cover" onerror="this.src='assets/images/no-image.png'">
            ${idx === 0 ? `<span class="absolute bottom-1 left-1 bg-[#e60000] text-white text-[9px] font-bold px-1.5 py-0.5 rounded">หลัก</span>` : ''}
            <button type="button" onclick="removeExisting(${idx})"
                    class="absolute top-1 right-1 w-6 h-6 bg-black/60 text-white rounded-full flex items-center justify-center opacity-0 group-hover:opacity-100 transition-opacity hover:bg-red-600">
                <span class="material-symbols-outlined text-[14px]">close</span>
            </button>
        </div>`;
    });

    newFiles.forEach((item, idx) => {
        html += `
        <div class="relative aspect-square rounded-xl overflow-hidden border-2 border-blue-200 bg-gray-50 group">
            <img src="${item.previewUrl}" class="w-full h-full object-cover">
            <span class="absolute bottom-1 left-1 bg-blue-500 text-white text-[9px] font-bold px-1.5 py-0.5 rounded">ใหม่</span>
            <button type="button" onclick="removeNew(${idx})"
                    class="absolute top-1 right-1 w-6 h-6 bg-black/60 text-white rounded-full flex items-center justify-center opacity-0 group-hover:opacity-100 transition-opacity hover:bg-red-600">
                <span class="material-symbols-outlined text-[14px]">close</span>
            </button>
        </div>`;
    });

    if (total === 0) {
        html = `<div class="col-span-3 text-center text-gray-300 py-4"><span class="material-symbols-outlined text-3xl">image_not_supported</span><p class="text-xs mt-1">ยังไม่มีรูปภาพ</p></div>`;
    }

    grid.innerHTML = html;
    count.textContent = total > 0 ? `รูปทั้งหมด ${total} รูป` : '';
    document.getElementById('keptImagesInput').value = JSON.stringify(existingImgs);
    syncFileInput();
}

function removeExisting(idx) {
    existingImgs.splice(idx, 1);
    renderImageGrid();
}

function removeNew(idx) {
    URL.revokeObjectURL(newFiles[idx].previewUrl);
    newFiles.splice(idx, 1);
    renderImageGrid();
}

function addNewImages(input) {
    const allowed = ['jpg','jpeg','png','webp'];
    Array.from(input.files).forEach(file => {
        const ext = file.name.split('.').pop().toLowerCase();
        if (!allowed.includes(ext)) return;
        newFiles.push({ file, previewUrl: URL.createObjectURL(file) });
    });
    renderImageGrid();
    input.value = '';
}

function syncFileInput() {
    const dt = new DataTransfer();
    newFiles.forEach(item => dt.items.add(item.file));
    const realInput = document.getElementById('imgInput');
    try { realInput.files = dt.files; } catch(e) {}
}

renderImageGrid();

// ==========================================
//  Chat System
// ==========================================
<?php if($id > 0): ?>
const chatInput = document.getElementById('chat-input');
const chatBtn   = document.getElementById('chat-submit-btn');
const msgBox    = document.getElementById('messages-container');
const qcId      = <?= $id ?>;
let lastCount   = 0;

function loadMessages() {
    fetch(`seller-consignment-form.php?action=get_messages&id=${qcId}`)
        .then(r => r.json())
        .then(res => {
            if (!res.success) return;
            if (res.data.length === lastCount) return;
            lastCount = res.data.length;

            if (res.data.length === 0) {
                msgBox.innerHTML = `<div class="h-full flex flex-col items-center justify-center text-gray-300"><span class="material-symbols-outlined text-4xl mb-2">chat_bubble_outline</span><p class="text-sm">ยังไม่มีข้อความ</p></div>`;
                return;
            }

            msgBox.innerHTML = res.data.map(msg => {
                const isMe = msg.sender_type === 'user';
                const time = new Date(msg.created_at).toLocaleTimeString('th-TH', {hour:'2-digit', minute:'2-digit'});
                return `
                <div class="flex w-full ${isMe ? 'justify-end' : 'justify-start'} animate-fade-in-up">
                    <div class="max-w-[85%] flex flex-col ${isMe ? 'items-end' : 'items-start'}">
                        <div class="px-4 py-2.5 text-sm ${isMe ? 'bg-[#e60000] text-white rounded-2xl rounded-tr-sm' : 'bg-white border border-gray-200 text-gray-800 rounded-2xl rounded-tl-sm shadow-sm'}">
                            ${msg.message.replace(/\n/g,'<br>')}
                        </div>
                        <span class="text-[10px] text-gray-400 mt-1 px-1">${time}${isMe && msg.is_read == 1 ? ' <span class="text-green-500">✓</span>' : ''}</span>
                    </div>
                </div>`;
            }).join('');
            msgBox.scrollTop = msgBox.scrollHeight;
        });
}

function sendMessage() {
    const msg = chatInput.value.trim();
    if (!msg) return;
    chatInput.value = '';
    chatInput.disabled = true;

    const fd = new FormData();
    fd.append('action', 'send_message');
    fd.append('message', msg);

    fetch(`seller-consignment-form.php?id=${qcId}`, { method: 'POST', body: fd })
        .then(r => r.json())
        .then(d => {
            chatInput.disabled = false;
            chatInput.focus();
            if (d.success) { lastCount = 0; loadMessages(); }
            else alert('ส่งไม่สำเร็จ');
        });
}

chatBtn.addEventListener('click', sendMessage);
chatInput.addEventListener('keypress', e => { if (e.key === 'Enter') sendMessage(); });
loadMessages();
setInterval(loadMessages, 3000);
<?php endif; ?>
</script>

<?php require_once 'includes/footer.php'; ?>