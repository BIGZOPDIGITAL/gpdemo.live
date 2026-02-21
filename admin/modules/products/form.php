<?php
// admin/modules/products/form.php
session_start();
require_once '../../../config/database.php';
require_once '../../includes/functions.php';

if (!isset($_SESSION['admin_logged_in'])) { header("Location: ../../login.php"); exit(); }

$id      = $_GET['id'] ?? null;
$is_edit = !empty($id);
$item    = null;
$models_arr   = []; // เปลี่ยนจาก models_val เป็น array เพื่อใช้เช็ค checkbox
$keywords_val = '';
$images_data  = [];

if ($is_edit) {
    $stmt = $pdo->prepare("SELECT * FROM products WHERE id = ?");
    $stmt->execute([$id]);
    $item = $stmt->fetch();

    if ($item) {
        $stmt_models = $pdo->prepare("SELECT model_name FROM product_models WHERE product_id = ?");
        $stmt_models->execute([$id]);
        $models_arr = $stmt_models->fetchAll(PDO::FETCH_COLUMN); // ดึงเป็น Array

        $keywords_val = $item['seo_keywords'] ?? '';

        $stmt_images = $pdo->prepare("SELECT image_path, alt_text FROM product_images WHERE product_id = ? ORDER BY sort_order ASC");
        $stmt_images->execute([$id]);
        foreach ($stmt_images->fetchAll(PDO::FETCH_ASSOC) as $img) {
            $images_data[] = ['url' => '../../../' . $img['image_path'], 'dbPath' => $img['image_path'], 'alt' => $img['alt_text'] ?? ''];
        }

        // ดึงสมาชิก group ปัจจุบัน
        $group_members = [];
        if (!empty($item['product_group_id'])) {
            $stmt_grp = $pdo->prepare("SELECT p.id, p.name, p.condition_type, p.condition_percent, p.price, p.status,
                                              b.name as brand_name
                                       FROM products p
                                       LEFT JOIN brands b ON p.brand_id = b.id
                                       WHERE p.product_group_id = ? AND p.id != ?
                                       ORDER BY p.condition_type ASC, p.price ASC");
            $stmt_grp->execute([$item['product_group_id'], $id]);
            $group_members = $stmt_grp->fetchAll(PDO::FETCH_ASSOC);
        }
    }
}

$brands     = $pdo->query("SELECT * FROM brands ORDER BY name")->fetchAll();
$categories = $pdo->query("SELECT * FROM categories ORDER BY name_th")->fetchAll();
$users      = $pdo->query("SELECT id, name, shop_name FROM users WHERE role IN ('seller','admin') ORDER BY shop_name DESC, name ASC")->fetchAll();

// ============================================================
// ดึงข้อมูลตำแหน่งจัดเก็บคลังสินค้า (WMS)
// ============================================================
$warehouse_locations = $pdo->query("SELECT id, zone, shelf, bin FROM warehouse_locations WHERE status != 'disabled' ORDER BY zone, shelf")->fetchAll(PDO::FETCH_ASSOC);

// ============================================================
// BUILD CATEGORY ARRAYS (3 Levels) for Cascading Dropdowns
// ============================================================
$categoriesLevel1 = [];
$categoriesLevel2 = [];
$categoriesLevel3 = [];

foreach ($categories as $cat) {
    if (empty($cat['parent_id'])) {
        $categoriesLevel1[] = $cat;
    } else {
        $parentIsLevel1 = false;
        foreach ($categories as $checkCat) {
            if ($checkCat['id'] == $cat['parent_id'] && empty($checkCat['parent_id'])) {
                $parentIsLevel1 = true;
                break;
            }
        }
        
        if ($parentIsLevel1) {
            $categoriesLevel2[] = $cat;
        } else {
            $categoriesLevel3[] = $cat;
        }
    }
}

// ============================================================
// FETCH VEHICLE MODELS (จัดกลุ่มตามแบรนด์ สำหรับ Dropdown)
// ============================================================
$stmtModels = $pdo->query("SELECT m.name as model_name, b.name as brand_name 
                           FROM vehicle_models m 
                           JOIN vehicle_brands b ON m.brand_id = b.id 
                           WHERE m.status = 'active' AND b.status = 'active'
                           ORDER BY b.sort_order ASC, m.name ASC");
$vehicleModelsGrouped = [];
while($row = $stmtModels->fetch(PDO::FETCH_ASSOC)) {
    $vehicleModelsGrouped[$row['brand_name']][] = $row['model_name'];
}

$selectedCat1 = $item['category_id_1'] ?? '';
$selectedCat2 = $item['category_id_2'] ?? '';
$selectedCat3 = $item['category_id_3'] ?? '';

require_once '../../includes/header.php';
?>

<link href="https://cdn.jsdelivr.net/npm/summernote@0.8.18/dist/summernote-lite.min.css" rel="stylesheet">
<link href="https://cdn.jsdelivr.net/npm/@yaireo/tagify/dist/tagify.css" rel="stylesheet">
<link href="https://cdn.jsdelivr.net/npm/select2@4.1.0-rc.0/dist/css/select2.min.css" rel="stylesheet">

<style>
    /* ═══════════════════════════════════════════════════════════ */
    /* GP.Parts Design System - แดง ดำ เทา ขาว (ไม่มีสีอื่น) */
    /* ═══════════════════════════════════════════════════════════ */
    
    .input-modern { background: #f1f5f9; border: none; border-radius: 9999px; padding: 12px 20px; width: 100%; transition: all .2s; font-weight: 500; color: #1f2937; }
    .input-modern:focus { background: #fff; box-shadow: 0 0 0 2px #e60000; outline: none; }
    
    .tagify { --tags-border-color: #f1f5f9; --tags-focus-border-color: #e60000; border-radius: 20px; background: #f1f5f9; padding: 6px 12px; }
    .tagify__tag { background: #e60000; --tag-text-color: #fff; --tag-remove-btn-color: #fff; border-radius: 6px; }
    
    .select2-container .select2-selection--single { height: 50px !important; background: #f1f5f9 !important; border: none !important; border-radius: 9999px !important; display: flex; align-items: center; }
    .select2-container--default .select2-selection--single .select2-selection__rendered { padding-left: 20px !important; color: #1f2937 !important; font-weight: 500; line-height: normal !important; }
    .select2-container--default .select2-selection--single .select2-selection__arrow { height: 48px !important; right: 15px !important; }
    .select2-dropdown { border: none !important; border-radius: 20px !important; box-shadow: 0 10px 40px -10px rgba(0,0,0,.15) !important; margin-top: 8px; overflow: hidden !important; }
    .select2-search__field { border-radius: 9999px !important; padding: 8px 15px !important; border: 1px solid #e5e7eb !important; }
    .select2-search__field:focus { outline: none; border-color: #e60000 !important; }
    .select2-results__option--highlighted[aria-selected] { background: #e60000 !important; }

    /* Product Group Live Search */
    .gp-search-wrap { position: relative; }
    .gp-search-input { width: 100%; background: #f8fafc; border: 2px solid #e5e7eb; border-radius: 9999px; padding: 12px 44px 12px 46px; font-size: 13px; font-weight: 600; color: #1f2937; transition: all .2s; outline: none; }
    .gp-search-input:focus { background: #fff; border-color: #e60000; box-shadow: 0 0 0 4px rgba(230,0,0,.08); }
    .gp-search-input::placeholder { color: #94a3b8; font-weight: 500; }
    .gp-search-icon { position: absolute; left: 14px; top: 50%; transform: translateY(-50%); color: #94a3b8; pointer-events: none; transition: color .2s; font-size: 20px; }
    .gp-search-input:focus ~ .gp-search-icon, .gp-search-wrap:focus-within .gp-search-icon { color: #e60000; }
    .gp-search-clear { position: absolute; right: 12px; top: 50%; transform: translateY(-50%); color: #94a3b8; cursor: pointer; display: none; background: none; border: none; padding: 4px; border-radius: 50%; transition: all .15s; }
    .gp-search-clear:hover { background: #f1f5f9; color: #64748b; }
    .gp-dropdown { position: absolute; top: calc(100% + 8px); left: 0; right: 0; background: #fff; border-radius: 20px; box-shadow: 0 20px 60px -10px rgba(0,0,0,.15); border: 1px solid #f1f5f9; z-index: 999; overflow: hidden; max-height: 420px; overflow-y: auto; display: none; animation: gpDropIn .18s cubic-bezier(.4,0,.2,1); }
    .gp-dropdown.active { display: block; }
    @keyframes gpDropIn { from{opacity:0;transform:translateY(6px) scale(.98)} to{opacity:1;transform:translateY(0) scale(1)} }
    .gp-result-item { display: flex; align-items: center; gap: 12px; padding: 10px 14px; cursor: pointer; transition: background .12s; border-radius: 0; }
    .gp-result-item:hover, .gp-result-item.selected { background: #fef2f2; }
    .gp-result-item.active-selection { background: #fee2e2; border-left: 3px solid #e60000; }
    .gp-result-thumb { width: 52px; height: 52px; border-radius: 12px; overflow: hidden; background: #f1f5f9; border: 1px solid #e5e7eb; flex-shrink: 0; }
    .gp-result-thumb img { width: 100%; height: 100%; object-fit: cover; }
    .gp-skeleton { padding: 12px 14px; animation: pulse 1.5s ease-in-out infinite; }
    @keyframes pulse { 0%,100%{opacity:1} 50%{opacity:.5} }
    .gp-skeleton-line { height: 12px; background: #f1f5f9; border-radius: 6px; margin-bottom: 6px; }
    .no-scrollbar-gp::-webkit-scrollbar { width: 4px; }
    .no-scrollbar-gp::-webkit-scrollbar-thumb { background: #e5e7eb; border-radius: 4px; }
    
    .form-card { background: white; border-radius: 24px; padding: 28px; margin-bottom: 24px; }
    
    .gallery-grid { display: grid; grid-template-columns: repeat(auto-fill, minmax(120px, 1fr)); gap: 12px; }
    .gallery-item { border-radius: 14px; overflow: hidden; position: relative; background: #f8fafc; }
    .gallery-item.is-primary .primary-badge { display: flex; }
    .img-wrapper { aspect-ratio: 1; background: #f8fafc; position: relative; }
    .img-wrapper img { width: 100%; height: 100%; object-fit: cover; }
    .img-actions { position: absolute; top: 6px; right: 6px; display: flex; gap: 5px; }
    .btn-icon { width: 26px; height: 26px; border-radius: 50%; background: rgba(255,255,255,.92); display: flex; align-items: center; justify-content: center; cursor: pointer; border: none; transition: .15s; }
    .btn-icon:hover { background: #e60000; color: white; }
    .btn-icon.star.active { background: #e60000; color: white; }
    .char-count { font-size: 11px; color: #94a3b8; text-align: right; margin-top: 4px; }
    .char-count.good { color: #1f2937; } .char-count.bad { color: #e60000; }
    label.field-label { font-size: .85rem; font-weight: 700; color: #64748b; margin-bottom: 6px; display: block; margin-left: 10px; }

    .group-member { display: flex; align-items: center; gap: 12px; padding: 12px 14px; background: #f8fafc; border-radius: 16px; border: 1px solid #e5e7eb; }
    .group-member:hover { border-color: #fca5a5; background: #fef2f2; }
    @keyframes fadeInUp { from{opacity:0;transform:translateY(6px)} to{opacity:1;transform:translateY(0)} }
    .animate-in { animation: fadeInUp .25s ease-out forwards; }
    
    .shipping-option { transition: all .2s; border: 0px solid #e5e7eb; }
    .shipping-option:hover { background: #f8fafc; }
    .shipping-option.selected { background: #f8fafc; }

    /* ซ่อน Scrollbar ของ Dropdown รุ่นรถ ให้ดูสะอาดตาขึ้น */
    .no-scrollbar::-webkit-scrollbar { display: none; }
    .no-scrollbar { -ms-overflow-style: none; scrollbar-width: none; }
</style>

<div class="p-6 max-w-7xl mx-auto bg-[#f8fafc] min-h-screen">

    <div class="flex justify-between items-center mb-8 sticky top-4 z-20 bg-white px-5 py-3 rounded-full ">
        <div class="flex items-center gap-3">
            <a href="index.php" class="w-10 h-10 rounded-full bg-gray-100 flex items-center justify-center text-gray-500 hover:text-[#e60000] hover:bg-red-50 transition-colors">
                <span class="material-symbols-outlined">arrow_back</span>
            </a>
            <h1 class="text-xl font-black text-gray-800"><?= $is_edit ? 'แก้ไขสินค้า' : 'เพิ่มสินค้าใหม่' ?></h1>
        </div>
        <button type="button" id="btnSave" class="bg-[#e60000] hover:bg-red-700 text-white px-8 py-2.5 rounded-full font-bold transition-all flex items-center gap-2 text-sm">
            <span class="material-symbols-outlined text-base">save</span> บันทึก
        </button>
    </div>

    <?php if($is_edit && $item): 
        // หาข้อความตำแหน่งจัดเก็บจาก array ที่ดึงมาแล้ว
        $current_location_text = '';
        if (!empty($item['warehouse_location_id'])) {
            foreach($warehouse_locations as $loc) {
                if($loc['id'] == $item['warehouse_location_id']) {
                    $current_location_text = "โซน {$loc['zone']} • ชั้น {$loc['shelf']} • ช่อง {$loc['bin']}";
                    break;
                }
            }
        }
    ?>
    <div class="grid grid-cols-1 md:grid-cols-3 gap-4 mb-6">
        <div class="bg-white rounded-[20px] p-5">
            <div class="flex items-center justify-between">
                <div>
                    <p class="text-xs font-bold text-gray-400 uppercase tracking-wider mb-1">ยอดเข้าชม</p>
                    <p class="text-3xl font-black text-gray-800"><?php echo number_format($item['view_count'] ?? 0); ?></p>
                    <p class="text-[10px] text-gray-400 mt-0.5">ครั้งทั้งหมด</p>
                </div>
                <div class="w-14 h-14 rounded-full bg-gray-100 flex items-center justify-center shrink-0">
                    <span class="material-symbols-outlined text-gray-500 text-3xl">visibility</span>
                </div>
            </div>
        </div>

        <div class="bg-white rounded-[20px] p-5">
            <div class="flex items-center justify-between">
                <div>
                    <p class="text-xs font-bold text-gray-400 uppercase tracking-wider mb-2">สถานะสินค้าแนะนำ</p>
                    <button onclick="toggleRecommendStatus(<?php echo $id; ?>)" id="recommend-toggle-btn" class="px-4 py-2 rounded-full text-sm font-bold transition-all flex items-center gap-2 <?php echo ($item['is_recommended'] ?? 0) ? 'bg-[#e60000] text-white' : 'bg-gray-100 text-gray-600 hover:bg-gray-200'; ?>">
                        <span class="material-symbols-outlined text-base" style="<?php echo ($item['is_recommended'] ?? 0) ? 'font-variation-settings:\'FILL\' 1' : ''; ?>">recommend</span>
                        <?php echo ($item['is_recommended'] ?? 0) ? 'แนะนำอยู่' : 'ไม่แนะนำ'; ?>
                    </button>
                    <p class="text-[10px] text-gray-400 mt-2">แสดงในหน้าแรก (Featured)</p>
                </div>
                <div class="w-14 h-14 rounded-full <?php echo ($item['is_recommended'] ?? 0) ? 'bg-red-50' : 'bg-gray-100'; ?> flex items-center justify-center shrink-0">
                    <span class="material-symbols-outlined <?php echo ($item['is_recommended'] ?? 0) ? 'text-[#e60000]' : 'text-gray-400'; ?> text-3xl" style="<?php echo ($item['is_recommended'] ?? 0) ? 'font-variation-settings:\'FILL\' 1' : ''; ?>">star</span>
                </div>
            </div>
        </div>

        <div class="bg-white rounded-[20px] p-5">
            <div class="flex items-center justify-between">
                <div class="flex-1 pr-2">
                    <p class="text-xs font-bold text-gray-400 uppercase tracking-wider mb-2">ตำแหน่งจัดเก็บ (WMS)</p>
                    <?php if($current_location_text): ?>
                        <div class="bg-gray-800 px-3 py-1.5 rounded-full inline-block">
                            <p class="text-xs font-black text-white"><?= $current_location_text ?></p>
                        </div>
                    <?php else: ?>
                        <div class="bg-gray-100 px-3 py-1.5 rounded-full inline-block">
                            <p class="text-xs font-bold text-gray-400">ยังไม่ระบุตำแหน่ง</p>
                        </div>
                    <?php endif; ?>
                    <p class="text-[10px] text-gray-400 mt-2">อัปเดตตำแหน่งได้ในตั้งค่าสินค้า</p>
                </div>
                <div class="w-14 h-14 rounded-full <?php echo $current_location_text ? 'bg-gray-800' : 'bg-gray-100'; ?> flex items-center justify-center shrink-0">
                    <span class="material-symbols-outlined <?php echo $current_location_text ? 'text-white' : 'text-gray-300'; ?> text-3xl">warehouse</span>
                </div>
            </div>
        </div>
    </div>
    <?php endif; ?>

    <form id="productForm" class="grid grid-cols-1 lg:grid-cols-3 gap-6">
        <input type="hidden" name="id"     value="<?= $id ?>">
        <input type="hidden" name="action" value="save">

        <div class="lg:col-span-2 space-y-6">

            <!-- รูปภาพสินค้า - ย้ายมาไว้บนสุด -->
            <div class="form-card">
                <div class="flex items-center justify-between mb-4">
                    <div class="text-base font-black text-gray-800 flex items-center gap-2">
                        <span class="material-symbols-outlined text-[#e60000]">photo_camera</span> รูปภาพสินค้า
                    </div>
                    <button type="button" onclick="openAIModal()" class="px-4 py-2 bg-gray-800 hover:bg-gray-900 text-white rounded-full font-bold transition-all flex items-center gap-2 text-sm">
                        <span class="material-symbols-outlined text-base">auto_awesome</span> สร้างด้วย AI
                    </button>
                </div>
                
                <div class="grid grid-cols-1 md:grid-cols-2 gap-4">
                    <div class="border-2 border-dashed border-gray-200 rounded-2xl p-8 text-center cursor-pointer hover:border-gray-400 hover:bg-gray-50 transition-all" id="uploadArea">
                        <input type="file" id="fileInput" multiple accept="image/*" class="hidden">
                        <span class="material-symbols-outlined text-4xl text-gray-300 mb-2 block">cloud_upload</span>
                        <p class="text-sm text-gray-500 font-medium">คลิกหรือลากรูปมาวาง</p>
                        <p class="text-xs text-gray-400 mt-1">รองรับ JPG, PNG, GIF • รูปแรกจะเป็นรูปปก</p>
                    </div>
                    <div id="aiLoadingBox" class="hidden p-6 bg-gray-50 rounded-2xl flex items-center justify-center">
                        <div class="text-center">
                            <span class="material-symbols-outlined text-[#e60000] text-3xl animate-spin block mb-2">progress_activity</span>
                            <p id="aiLoadingText" class="text-sm font-bold text-gray-700">AI กำลังวาดรูป...</p>
                            <p class="text-xs text-gray-500">อาจใช้เวลา 10-30 วินาที</p>
                        </div>
                    </div>
                </div>
                
                <div id="galleryGrid" class="grid grid-cols-2 sm:grid-cols-3 md:grid-cols-4 lg:grid-cols-5 gap-3 mt-4"></div>
            </div>

            <div class="form-card">
                <div class="text-base font-black text-gray-800 mb-5 flex items-center gap-2">
                    <span class="material-symbols-outlined text-[#e60000]">package_2</span> ข้อมูลทั่วไป
                </div>
                <div class="space-y-4">
                    <div>
                        <label class="field-label">ชื่อสินค้า <span class="text-red-500">*</span></label>
                        <input type="text" name="name" class="input-modern" required value="<?= htmlspecialchars($item['name'] ?? '') ?>" placeholder="เช่น โช้คหลัง Ohlins HO-818">
                    </div>
                    
                    <div>
                        <div class="flex items-center justify-between mb-2">
                            <label class="field-label mb-0">รุ่นรถที่รองรับ</label>
                            <span class="text-[10px] text-gray-400 bg-gray-100 px-2 py-0.5 rounded-full">เลือกได้มากกว่า 1 รุ่น</span>
                        </div>
                        
                        <div class="relative">
                            <div id="modelSelectBtn" class="w-full input-modern flex items-center justify-between cursor-pointer transition-colors focus-within:ring-2 focus-within:ring-[#e60000] focus-within:bg-white" style="border-radius:20px; min-height:48px;">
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
                                        <input type="checkbox" value="Universal" class="model-checkbox w-4 h-4 text-[#e60000] rounded focus:ring-0 border-gray-300" <?= in_array('Universal', $models_arr) ? 'checked' : '' ?>>
                                        <span class="text-sm font-bold text-gray-800">ใส่ได้ทุกรุ่น (Universal)</span>
                                    </label>
                                    
                                    <?php foreach($vehicleModelsGrouped as $brandName => $models): ?>
                                    <div class="mt-3 mb-1 px-3 text-[10px] font-black text-gray-400 uppercase tracking-widest brand-group-header"><?= $brandName ?></div>
                                    <?php foreach($models as $mName): ?>
                                    <label class="flex items-center gap-3 p-2.5 rounded-xl hover:bg-gray-50 cursor-pointer transition-colors model-item">
                                        <input type="checkbox" value="<?= htmlspecialchars($mName) ?>" class="model-checkbox w-4 h-4 text-[#e60000] rounded focus:ring-0 border-gray-300" <?= in_array($mName, $models_arr) ? 'checked' : '' ?>>
                                        <span class="text-sm font-medium text-gray-700 model-name-text"><?= htmlspecialchars($mName) ?></span>
                                    </label>
                                    <?php endforeach; endforeach; ?>
                                    
                                    <div id="modelNoResult" class="text-center py-4 text-sm text-gray-400 hidden">ไม่พบรุ่นรถที่ค้นหา</div>
                                </div>
                                
                                <div class="p-3 bg-gray-50 border-t border-gray-100">
                                    <input type="text" id="modelOtherInput" placeholder="รุ่นอื่นๆ (พิมพ์เพิ่มเองได้)" class="w-full bg-white border border-gray-200 rounded-full px-4 py-2 text-sm focus:ring-1 focus:ring-[#e60000] outline-none">
                                </div>
                            </div>
                        </div>
                    </div>
                </div>
            </div>

            <div class="form-card">
                <div class="text-base font-black text-gray-800 mb-5 flex items-center gap-2">
                    <span class="material-symbols-outlined text-[#e60000]">payments</span> ราคา
                </div>
                <div class="grid grid-cols-2 gap-4">
                    <div>
                        <label class="field-label">ราคาเต็ม / มือหนึ่ง</label>
                        <input type="number" name="original_price" class="input-modern" value="<?= $item['original_price'] ?? '' ?>" placeholder="0.00">
                    </div>
                    <div>
                        <label class="field-label text-[#e60000]">ราคาขายจริง <span class="text-red-500">*</span></label>
                        <input type="number" name="price" class="input-modern bg-red-50 text-[#e60000] font-bold" required value="<?= $item['price'] ?? '' ?>" placeholder="0.00">
                    </div>
                </div>
            </div>

            <div class="form-card">
                <div class="text-base font-black text-gray-800 mb-5 flex items-center gap-2">
                    <span class="material-symbols-outlined text-gray-600">local_shipping</span> การจัดส่ง
                </div>
                <div class="space-y-4">
                    <div class="space-y-3">
                        <?php 
                        $shipping_type = $item['shipping_type'] ?? 'flat';
                        $shipping_flat_rate = $item['shipping_flat_rate'] ?? 50.00;
                        $weight_kg = $item['weight_kg'] ?? '';
                        ?>
                        
                        <label class="flex items-start gap-3 p-4 rounded-2xl cursor-pointer shipping-option <?= $shipping_type == 'flat' ? 'selected' : '' ?>" onclick="toggleShippingType('flat')">
                            <input type="radio" name="shipping_type" value="flat" <?= $shipping_type == 'flat' ? 'checked' : '' ?> class="mt-0.5 w-5 h-5 text-gray-800 focus:ring-gray-800">
                            <div class="flex-1">
                                <span class="font-bold text-gray-800 block mb-1">เหมาค่าส่งต่อชิ้น</span>
                                <div class="flex items-center gap-2">
                                    <input type="number" step="0.01" name="shipping_flat_rate" id="flatRateInput" value="<?= $shipping_flat_rate ?>" class="w-32 px-4 py-2 rounded-full bg-gray-100 border-none text-center font-bold text-gray-800 focus:ring-2 focus:ring-[#e60000] outline-none" placeholder="50.00" <?= $shipping_type == 'flat' ? '' : 'disabled' ?>>
                                    <span class="text-sm text-gray-500">บาท/ชิ้น</span>
                                </div>
                                <p class="text-xs text-gray-400 mt-1.5">เหมาจ่ายไม่ว่าจะซื้อกี่ชิ้น</p>
                            </div>
                        </label>

                        <label class="flex items-start gap-3 p-4 rounded-2xl cursor-pointer shipping-option <?= $shipping_type == 'free' ? 'selected' : '' ?>" onclick="toggleShippingType('free')">
                            <input type="radio" name="shipping_type" value="free" <?= $shipping_type == 'free' ? 'checked' : '' ?> class="mt-0.5 w-5 h-5 text-gray-800 focus:ring-gray-800">
                            <div class="flex-1">
                                <span class="font-bold text-gray-800 flex items-center gap-2">ฟรีค่าส่ง <span class="text-xl">🎁</span></span>
                                <p class="text-xs text-gray-400 mt-1">ไม่คิดค่าจัดส่ง (เหมาะสำหรับโปรโมชั่น)</p>
                            </div>
                        </label>

                        <label class="flex items-start gap-3 p-4 rounded-2xl cursor-pointer shipping-option <?= $shipping_type == 'weight' ? 'selected' : '' ?>" onclick="toggleShippingType('weight')">
                            <input type="radio" name="shipping_type" value="weight" <?= $shipping_type == 'weight' ? 'checked' : '' ?> class="mt-0.5 w-5 h-5 text-gray-800 focus:ring-gray-800">
                            <div class="flex-1">
                                <span class="font-bold text-gray-800 block mb-1">คิดตามน้ำหนัก</span>
                                <div class="flex items-center gap-2">
                                    <input type="number" step="0.01" name="weight_kg" id="weightInput" value="<?= $weight_kg ?>" class="w-32 px-4 py-2 rounded-full bg-gray-100 border-none text-center font-bold text-gray-800 focus:ring-2 focus:ring-[#e60000] outline-none" placeholder="0.5" <?= $shipping_type == 'weight' ? '' : 'disabled' ?>>
                                    <span class="text-sm text-gray-500">กก.</span>
                                </div>
                                <p class="text-xs text-gray-400 mt-1.5">คำนวณจากอัตราต่อกิโลกรัม (ตั้งค่าในระบบ)</p>
                            </div>
                        </label>
                    </div>

                    <div class="bg-gray-100 rounded-xl p-3 flex items-start gap-2">
                        <span class="material-symbols-outlined text-gray-500 text-base mt-0.5">info</span>
                        <div class="text-xs text-gray-600 leading-relaxed">
                            <strong>หมายเหตุ:</strong> ค่าส่งจะแสดงให้ลูกค้าเห็นตอน Checkout และสามารถตั้งค่า "ฟรีค่าส่งเมื่อซื้อครบ X บาท" ได้ที่เมนู <strong>ตั้งค่า > ขนส่ง</strong>
                        </div>
                    </div>
                </div>
            </div>

            <div class="form-card">
                <div class="text-base font-black text-gray-800 mb-5 flex items-center gap-2">
                    <span class="material-symbols-outlined text-gray-600">description</span> รายละเอียดสินค้า
                </div>
                <textarea id="summernote" name="description"><?= $item['description'] ?? '' ?></textarea>
            </div>

            <?php if($is_edit): ?>
            <div class="form-card" id="groupSection">
                <div class="flex items-center justify-between mb-5">
                    <div class="text-base font-black text-gray-800 flex items-center gap-2">
                        <span class="material-symbols-outlined text-gray-600">link</span>
                        เชื่อมสินค้าชนิดเดียวกัน
                    </div>
                    <?php if(!empty($item['product_group_id'])): ?>
                    <span class="text-[10px] font-bold text-gray-600 bg-gray-200 px-3 py-1 rounded-full uppercase tracking-wider">Group #<?= $item['product_group_id'] ?></span>
                    <?php endif; ?>
                </div>

                <p class="text-xs text-gray-500 mb-4 leading-relaxed">เชื่อมสินค้าที่เป็น <strong>ชนิดเดียวกัน</strong> เช่น โช้ค Ohlins HO-818 มือหนึ่ง และมือสอง เพื่อให้ผู้ซื้อเปรียบเทียบและเลือกสภาพได้บนหน้า product detail</p>

                <div id="groupMembersList" class="space-y-2 mb-4">
                    <?php if(!empty($group_members)): ?>
                        <?php foreach($group_members as $gm):
                            $gm_cond = $gm['condition_type'] == 'new' ? 'ของใหม่' : 'มือสอง ' . $gm['condition_percent'] . '%';
                            $gm_status_cls = $gm['status'] == 'active' ? 'bg-gray-800 text-white' : 'bg-gray-100 text-gray-500';
                        ?>
                        <div class="group-member" id="gm-<?= $gm['id'] ?>">
                            <div class="w-8 h-8 rounded-full bg-gray-200 flex items-center justify-center shrink-0"><span class="material-symbols-outlined text-gray-600 text-base">inventory_2</span></div>
                            <div class="flex-1 min-w-0">
                                <p class="text-sm font-bold text-gray-800 truncate"><?= htmlspecialchars($gm['name']) ?></p>
                                <p class="text-xs text-gray-400"><?= $gm_cond ?> · ฿<?= number_format($gm['price']) ?></p>
                            </div>
                            <span class="text-[10px] font-bold px-2 py-1 rounded-full <?= $gm_status_cls ?>"><?= $gm['status'] ?></span>
                            <a href="form.php?id=<?= $gm['id'] ?>" target="_blank" class="w-7 h-7 rounded-full bg-gray-100 flex items-center justify-center text-gray-400 hover:bg-gray-800 hover:text-white transition-all shrink-0"><span class="material-symbols-outlined text-[14px]">open_in_new</span></a>
                            <button type="button" onclick="unlinkMember(<?= $gm['id'] ?>, '<?= htmlspecialchars(addslashes($gm['name'])) ?>')" class="w-7 h-7 rounded-full bg-gray-100 flex items-center justify-center text-gray-400 hover:bg-[#e60000] hover:text-white transition-all shrink-0"><span class="material-symbols-outlined text-[14px]">link_off</span></button>
                        </div>
                        <?php endforeach; ?>
                    <?php else: ?>
                        <div id="emptyGroupMsg" class="text-center py-5 text-gray-300">
                            <span class="material-symbols-outlined text-3xl block mb-1">link_off</span>
                            <p class="text-xs">ยังไม่ได้เชื่อมกับสินค้าใด</p>
                        </div>
                    <?php endif; ?>
                </div>

                <div class="flex gap-2 items-start">
                    <div class="flex-1 gp-search-wrap">
                        <span class="material-symbols-outlined gp-search-icon">search</span>
                        <input type="text" id="linkSearchInput" class="gp-search-input" placeholder="พิมพ์ชื่อสินค้าเพื่อค้นหา..." autocomplete="off">
                        <button type="button" id="linkSearchClear" class="gp-search-clear"><span class="material-symbols-outlined" style="font-size:16px">close</span></button>
                        <div id="linkSearchDropdown" class="gp-dropdown no-scrollbar-gp"></div>
                    </div>
                    <button type="button" id="btnLinkProduct" class="shrink-0 bg-gray-800 hover:bg-gray-900 disabled:opacity-40 text-white px-5 py-3 rounded-full font-bold text-sm transition-all flex items-center gap-1.5 shadow-md" disabled>
                        <span class="material-symbols-outlined text-base">add_link</span> เชื่อม
                    </button>
                </div>
                <div id="linkSelectedPreview" class="hidden mt-3 flex items-center gap-3 p-3 bg-gray-100 border border-gray-300 rounded-2xl">
                    <div class="w-10 h-10 rounded-lg overflow-hidden bg-gray-100 shrink-0">
                        <img id="linkSelectedThumb" src="" class="w-full h-full object-cover" onerror="this.src='../../../assets/images/no-image.png'">
                    </div>
                    <div class="flex-1 min-w-0">
                        <p id="linkSelectedName" class="text-sm font-bold text-gray-800 truncate"></p>
                        <p id="linkSelectedMeta" class="text-xs text-gray-500 mt-0.5"></p>
                    </div>
                    <span class="material-symbols-outlined text-gray-500 text-base">check_circle</span>
                </div>
            </div>
            <?php endif; ?>

            <div class="form-card">
                <div class="text-base font-black text-gray-800 mb-5 flex items-center gap-2">
                    <span class="material-symbols-outlined text-gray-600">search</span> SEO
                </div>
                <div class="space-y-4">
                    <div>
                        <div class="flex justify-between">
                            <label class="field-label">Meta Title</label>
                            <span id="titleCount" class="char-count">0/60</span>
                        </div>
                        <input type="text" name="seo_title" id="seoTitle" class="input-modern" value="<?= htmlspecialchars($item['seo_title'] ?? '') ?>" placeholder="ชื่อสินค้า | GP.Parts">
                    </div>
                    <div>
                        <div class="flex justify-between">
                            <label class="field-label">Meta Description</label>
                            <span id="descCount" class="char-count">0/160</span>
                        </div>
                        <textarea name="seo_description" id="seoDesc" rows="3" class="input-modern resize-none" style="border-radius:20px"><?= htmlspecialchars($item['seo_description'] ?? '') ?></textarea>
                    </div>
                    <div>
                        <label class="field-label">Meta Keywords</label>
                        <input name="seo_keywords" id="keywordsInput" class="input-modern" value="<?= htmlspecialchars($keywords_val) ?>" placeholder="พิมพ์คำค้นหาแล้วกด Enter...">
                    </div>
                </div>
            </div>

        </div>

        <div class="space-y-6">

            <div class="form-card">
                <div class="text-base font-black text-gray-800 mb-4 flex items-center gap-2">
                    <span class="material-symbols-outlined text-gray-600">tune</span> ตั้งค่าสินค้า
                </div>
                <div class="space-y-4">
                    <div>
                        <label class="field-label text-[#e60000]">เจ้าของสินค้า (Seller) <span class="text-red-500">*</span></label>
                        <select name="seller_id" id="sellerSelect" class="input-modern w-full">
                            <option value="">-- ค้นหาผู้ขาย --</option>
                            <?php foreach($users as $u):
                                $dn = $u['shop_name'] ? "{$u['shop_name']} ({$u['name']})" : $u['name'];
                            ?>
                            <option value="<?= $u['id'] ?>" <?= ($item['seller_id'] ?? '') == $u['id'] ? 'selected' : '' ?>><?= htmlspecialchars($dn) ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div>
                        <label class="field-label flex items-center gap-2">
                            <span class="material-symbols-outlined text-[16px] text-[#e60000]">category</span> หมวดหมู่
                        </label>
                        <input type="hidden" name="category_id" id="categoryIdFinal" value="<?= $item['category_id'] ?? '' ?>">
                        
                        <div class="space-y-2">
                            <div class="relative">
                                <select id="catLevel1" class="input-modern w-full pr-10" onchange="onCatLevel1Change()">
                                    <option value="">-- เลือกหมวดหลัก --</option>
                                    <?php foreach($categoriesLevel1 as $c1): ?>
                                    <option value="<?= $c1['id'] ?>" <?= $selectedCat1 == $c1['id'] ? 'selected' : '' ?>><?= htmlspecialchars($c1['name_th']) ?></option>
                                    <?php endforeach; ?>
                                </select>
                                <span class="absolute right-3 top-1/2 -translate-y-1/2 text-[10px] font-bold text-gray-400 bg-gray-200 px-2 py-0.5 rounded-full pointer-events-none">Lv.1</span>
                            </div>
                            <div class="relative">
                                <select id="catLevel2" class="input-modern w-full pr-10" onchange="onCatLevel2Change()" <?= empty($selectedCat1) ? 'disabled' : '' ?>>
                                    <option value="">-- เลือกหมวดย่อย --</option>
                                    <?php foreach($categoriesLevel2 as $c2): 
                                        if ($c2['parent_id'] == $selectedCat1): ?>
                                    <option value="<?= $c2['id'] ?>" data-parent="<?= $c2['parent_id'] ?>" <?= $selectedCat2 == $c2['id'] ? 'selected' : '' ?>><?= htmlspecialchars($c2['name_th']) ?></option>
                                    <?php endif; endforeach; ?>
                                </select>
                                <span class="absolute right-3 top-1/2 -translate-y-1/2 text-[10px] font-bold text-gray-400 bg-gray-200 px-2 py-0.5 rounded-full pointer-events-none">Lv.2</span>
                            </div>
                            <div class="relative">
                                <select id="catLevel3" class="input-modern w-full pr-10" onchange="onCatLevel3Change()" <?= empty($selectedCat2) ? 'disabled' : '' ?>>
                                    <option value="">-- เลือกย่อยย่อย (ถ้ามี) --</option>
                                    <?php foreach($categoriesLevel3 as $c3): 
                                        if ($c3['parent_id'] == $selectedCat2): ?>
                                    <option value="<?= $c3['id'] ?>" data-parent="<?= $c3['parent_id'] ?>" <?= $selectedCat3 == $c3['id'] ? 'selected' : '' ?>><?= htmlspecialchars($c3['name_th']) ?></option>
                                    <?php endif; endforeach; ?>
                                </select>
                                <span class="absolute right-3 top-1/2 -translate-y-1/2 text-[10px] font-bold text-gray-400 bg-gray-200 px-2 py-0.5 rounded-full pointer-events-none">Lv.3</span>
                            </div>
                        </div>
                        
                        <div id="categoryPathDisplay" class="mt-2 text-xs text-gray-500 flex items-center gap-1 <?= empty($item['category_id']) ? 'hidden' : '' ?>">
                            <span class="material-symbols-outlined text-[14px]">subdirectory_arrow_right</span>
                            <span id="categoryPathText"><?php
                                $pathParts = [];
                                if ($selectedCat1) { foreach($categoriesLevel1 as $c) if ($c['id'] == $selectedCat1) $pathParts[] = $c['name_th']; }
                                if ($selectedCat2) { foreach($categoriesLevel2 as $c) if ($c['id'] == $selectedCat2) $pathParts[] = $c['name_th']; }
                                if ($selectedCat3) { foreach($categoriesLevel3 as $c) if ($c['id'] == $selectedCat3) $pathParts[] = $c['name_th']; }
                                echo implode(' → ', $pathParts);
                            ?></span>
                        </div>
                    </div>
                    <div>
                        <label class="field-label">แบรนด์</label>
                        <select name="brand_id" id="brandSelect" class="input-modern w-full">
                            <option value="">-- เลือกแบรนด์ --</option>
                            <?php foreach($brands as $b): ?>
                            <option value="<?= $b['id'] ?>" <?= ($item['brand_id'] ?? '') == $b['id'] ? 'selected' : '' ?>><?= $b['name'] ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div class="grid grid-cols-2 gap-3">
                        <div>
                            <label class="field-label">สภาพ</label>
                            <select name="condition_type" class="input-modern">
                                <option value="new"  <?= ($item['condition_type'] ?? '') == 'new'  ? 'selected' : '' ?>>ของใหม่</option>
                                <option value="used" <?= ($item['condition_type'] ?? 'used') == 'used' ? 'selected' : '' ?>>มือสอง</option>
                            </select>
                        </div>
                        <div>
                            <label class="field-label">% สภาพ</label>
                            <input type="number" name="condition_percent" class="input-modern text-center" value="<?= $item['condition_percent'] ?? '95' ?>" min="1" max="100">
                        </div>
                    </div>
                    
                    <div class="pt-3 border-t border-gray-100 space-y-4">
                        
                        <div>
                            <label class="field-label">ตำแหน่งจัดเก็บ (Warehouse Location)</label>
                            <div class="relative">
                                <select name="warehouse_location_id" class="input-modern w-full cursor-pointer appearance-none pr-10">
                                    <option value="">-- ไม่ระบุตำแหน่ง --</option>
                                    <?php foreach($warehouse_locations as $loc): ?>
                                        <option value="<?= $loc['id'] ?>" <?= ($item['warehouse_location_id'] ?? '') == $loc['id'] ? 'selected' : '' ?>>
                                            โซน <?= htmlspecialchars($loc['zone']) ?> / ชั้น <?= htmlspecialchars($loc['shelf']) ?> / ตะกร้า <?= htmlspecialchars($loc['bin']) ?>
                                        </option>
                                    <?php endforeach; ?>
                                </select>
                                <span class="absolute right-4 top-1/2 -translate-y-1/2 text-gray-400 pointer-events-none material-symbols-outlined text-[20px]">expand_more</span>
                            </div>
                        </div>

                        <label class="flex items-center gap-3 cursor-pointer p-3 rounded-2xl bg-gray-50 hover:bg-gray-100 transition-colors">
                            <input type="checkbox" name="is_verified" value="1" <?= ($item['is_verified'] ?? 0) ? 'checked' : '' ?> class="w-5 h-5 text-[#e60000] rounded focus:ring-[#e60000]">
                            <div>
                                <span class="font-bold text-gray-800 text-sm block">GP Verified</span>
                                <span class="text-xs text-gray-500">ผ่านการ QC แล้ว</span>
                            </div>
                        </label>

                        <div>
                            <label class="field-label">สถานะ</label>
                            <select name="status" class="input-modern cursor-pointer">
                                <option value="active" <?= ($item['status'] ?? '') == 'active' ? 'selected' : '' ?>>🟢 วางขาย</option>
                                <option value="sold"   <?= ($item['status'] ?? '') == 'sold'   ? 'selected' : '' ?>>🔴 ขายแล้ว</option>
                                <option value="hidden" <?= ($item['status'] ?? '') == 'hidden' ? 'selected' : '' ?>>⚪ ซ่อน</option>
                            </select>
                        </div>
                    </div>

                </div>
            </div>
        </div>
    </form>
</div>

<div id="aiModal" class="fixed inset-0 bg-black/60 backdrop-blur-sm hidden z-50 flex items-center justify-center p-4" onclick="if(event.target === this) closeAIModal()">
    <div class="bg-white rounded-3xl max-w-md w-full mx-4 overflow-hidden">
        <div class="bg-[#e60000] p-6 text-white">
            <div class="flex items-center justify-between">
                <h3 class="text-xl font-black flex items-center gap-3"><span class="material-symbols-outlined">auto_awesome</span> สร้างรูปด้วย AI</h3>
                <button type="button" onclick="closeAIModal()" class="w-8 h-8 rounded-full bg-white/20 hover:bg-white/30 flex items-center justify-center transition-colors"><span class="material-symbols-outlined text-sm">close</span></button>
            </div>
            <p class="text-white/80 text-xs mt-2">OpenAI DALL-E 3 คุณภาพสูง</p>
        </div>
        
        <div class="p-6 space-y-5">
            <div class="space-y-3">
                <label class="flex items-center gap-3 cursor-pointer p-3 rounded-2xl bg-gray-50 hover:bg-gray-100 transition-colors has-[:checked]:bg-red-50 has-[:checked]:ring-2 has-[:checked]:ring-[#e60000]">
                    <input type="radio" name="aiPromptMode" value="name" checked class="w-5 h-5 text-[#e60000] focus:ring-[#e60000]">
                    <div>
                        <span class="text-sm font-bold text-gray-700">ใช้ชื่อสินค้า</span>
                        <p class="text-xs text-gray-400 mt-0.5">AI จะสร้างรูปจากชื่อสินค้าอัตโนมัติ</p>
                    </div>
                </label>
                <label class="flex items-center gap-3 cursor-pointer p-3 rounded-2xl bg-gray-50 hover:bg-gray-100 transition-colors has-[:checked]:bg-red-50 has-[:checked]:ring-2 has-[:checked]:ring-[#e60000]">
                    <input type="radio" name="aiPromptMode" value="custom" class="w-5 h-5 text-[#e60000] focus:ring-[#e60000]">
                    <div>
                        <span class="text-sm font-bold text-gray-700">ใส่ Prompt เอง</span>
                        <p class="text-xs text-gray-400 mt-0.5">กำหนด Prompt ที่ต้องการเอง</p>
                    </div>
                </label>
            </div>
            
            <div id="aiCustomPromptBox" class="hidden">
                <label class="text-xs font-bold text-gray-500 uppercase tracking-wider mb-2 block">Custom Prompt</label>
                <textarea id="aiCustomPrompt" rows="4" class="w-full px-4 py-3 bg-gray-100 border-none rounded-2xl focus:ring-2 focus:ring-[#e60000] focus:bg-white resize-none text-sm text-gray-700 placeholder-gray-400 transition-all" placeholder="เช่น: Motorcycle shock absorber, professional product photography..."></textarea>
            </div>
            
            <div class="flex gap-3 pt-2">
                <button type="button" onclick="closeAIModal()" class="flex-1 py-3 bg-gray-100 hover:bg-gray-200 text-gray-600 rounded-full font-bold transition-colors">ยกเลิก</button>
                <button type="button" onclick="executeAIGeneration()" class="flex-1 py-3 bg-[#e60000] hover:bg-red-700 text-white rounded-full font-bold transition-all flex items-center justify-center gap-2"><span class="material-symbols-outlined text-base">auto_awesome</span> สร้างรูป</button>
            </div>
        </div>
    </div>
</div>

<div id="unlinkModal" class="fixed inset-0 bg-black/50 backdrop-blur-sm hidden z-50 flex items-center justify-center p-4">
    <div class="bg-white rounded-[28px] w-full max-w-sm p-8">
        <div class="w-14 h-14 bg-red-100 rounded-full flex items-center justify-center mx-auto mb-4"><span class="material-symbols-outlined text-[#e60000] text-2xl">link_off</span></div>
        <h3 class="text-lg font-black text-gray-900 text-center mb-2">ถอดออกจาก Group?</h3>
        <p class="text-sm text-gray-500 text-center mb-1">สินค้า</p>
        <p class="text-sm font-bold text-gray-800 text-center bg-gray-50 rounded-xl px-4 py-2 mb-6" id="unlinkItemName">-</p>
        <div class="flex gap-3">
            <button onclick="closeUnlinkModal()" class="flex-1 border border-gray-200 text-gray-500 py-3 rounded-full font-bold text-sm hover:bg-gray-50 transition-all">ยกเลิก</button>
            <button onclick="confirmUnlink()" class="flex-1 bg-[#e60000] hover:bg-red-700 text-white py-3 rounded-full font-bold text-sm transition-all">ถอดออก</button>
        </div>
    </div>
</div>

<div id="toast" class="fixed bottom-8 right-8 hidden z-50">
    <div class="bg-gray-900 text-white px-5 py-3 rounded-full flex items-center gap-2 text-sm font-bold"><span class="material-symbols-outlined" id="toastIcon">check_circle</span> <span id="toastText"></span></div>
</div>

<!-- Save Success Modal -->
<div id="saveSuccessModal" class="fixed inset-0 bg-black/50 backdrop-blur-sm hidden z-50 flex items-center justify-center p-4">
    <div class="bg-white rounded-[28px] w-full max-w-sm p-8">
        <div class="w-16 h-16 bg-green-100 rounded-full flex items-center justify-center mx-auto mb-4">
            <span class="material-symbols-outlined text-green-600 text-3xl">check_circle</span>
        </div>
        <h3 class="text-lg font-black text-gray-900 text-center mb-2">บันทึกสำเร็จ!</h3>
        <p class="text-sm text-gray-500 text-center mb-6">ต้องการทำอะไรต่อ?</p>
        <div class="flex gap-3">
            <button onclick="continueEditing()" class="flex-1 bg-gray-100 hover:bg-gray-200 text-gray-700 py-3 rounded-full font-bold text-sm transition-all flex items-center justify-center gap-2">
                <span class="material-symbols-outlined text-base">edit</span> แก้ไขต่อ
            </button>
            <button onclick="goToList()" class="flex-1 bg-[#e60000] hover:bg-red-700 text-white py-3 rounded-full font-bold text-sm transition-all flex items-center justify-center gap-2">
                <span class="material-symbols-outlined text-base">list</span> ไปหน้าแรก
            </button>
        </div>
    </div>
</div>

<?php require_once '../../includes/footer.php'; ?>

<script src="https://code.jquery.com/jquery-3.6.0.min.js"></script>
<script src="https://cdn.jsdelivr.net/npm/summernote@0.8.18/dist/summernote-lite.min.js"></script>
<script src="https://cdn.jsdelivr.net/npm/sortablejs@latest/Sortable.min.js"></script>
<script src="https://cdn.jsdelivr.net/npm/@yaireo/tagify"></script>
<script src="https://cdn.jsdelivr.net/npm/@yaireo/tagify/dist/tagify.polyfills.min.js"></script>
<script src="https://cdn.jsdelivr.net/npm/select2@4.1.0-rc.0/dist/js/select2.min.js"></script>

<script>
const CURRENT_PRODUCT_ID = <?= (int)($id ?? 0) ?>;

// ============================================================
//  Custom Multi-select Dropdown (รุ่นรถ)
// ============================================================
const modelBtn = document.getElementById('modelSelectBtn');
const modelPanel = document.getElementById('modelDropdownPanel');
const modelIcon = document.getElementById('modelSelectIcon');
const modelCheckboxes = document.querySelectorAll('.model-checkbox');
const modelPlaceholder = document.getElementById('modelSelectPlaceholder');
const modelTags = document.getElementById('modelSelectTags');
const modelSearch = document.getElementById('modelSearchInput');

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

document.addEventListener('click', (e) => {
    if(!modelBtn.contains(e.target) && !modelPanel.contains(e.target)) {
        modelPanel.classList.add('hidden');
        modelIcon.classList.remove('rotate-180');
    }
});

function updateModelTags() {
    const selected = Array.from(modelCheckboxes).filter(cb => cb.checked).map(cb => cb.value);
    if(selected.length > 0) {
        modelPlaceholder.classList.add('hidden');
        modelTags.classList.remove('hidden');
        let html = '';
        const limit = 3;
        selected.slice(0, limit).forEach(val => { html += `<span class="bg-red-50 text-[#e60000] border border-red-100 px-2 py-0.5 rounded-md text-xs font-bold">${val}</span>`; });
        if(selected.length > limit) { html += `<span class="bg-gray-100 text-gray-500 px-2 py-0.5 rounded-md text-xs font-bold">+${selected.length - limit}</span>`; }
        modelTags.innerHTML = html;
    } else {
        modelPlaceholder.classList.remove('hidden');
        modelTags.classList.add('hidden');
        modelTags.innerHTML = '';
    }
}

modelCheckboxes.forEach(cb => { cb.addEventListener('change', updateModelTags); });

modelSearch.addEventListener('input', (e) => {
    const term = e.target.value.toLowerCase();
    const items = document.querySelectorAll('.model-item');
    const headers = document.querySelectorAll('.brand-group-header');
    let hasResult = false;
    items.forEach(item => {
        const text = item.querySelector('.model-name-text').textContent.toLowerCase();
        if(text.includes(term)) { item.style.display = 'flex'; hasResult = true; } 
        else { item.style.display = 'none'; }
    });
    headers.forEach(header => {
        let sibling = header.nextElementSibling;
        let hasVisibleChild = false;
        while(sibling && sibling.classList.contains('model-item')) {
            if(sibling.style.display !== 'none') { hasVisibleChild = true; break; }
            sibling = sibling.nextElementSibling;
        }
        header.style.display = hasVisibleChild ? 'block' : 'none';
    });
    document.getElementById('modelNoResult').classList.toggle('hidden', hasResult);
});

updateModelTags();


// ============================================================
// CATEGORY DATA & CASCADING
// ============================================================
const categoriesLevel2 = <?= json_encode(array_map(function($c) { return ['id' => $c['id'], 'parent_id' => $c['parent_id'], 'name' => $c['name_th']]; }, $categoriesLevel2)) ?>;
const categoriesLevel3 = <?= json_encode(array_map(function($c) { return ['id' => $c['id'], 'parent_id' => $c['parent_id'], 'name' => $c['name_th']]; }, $categoriesLevel3)) ?>;

function onCatLevel1Change() {
    const level1 = document.getElementById('catLevel1'); const level2 = document.getElementById('catLevel2'); const level3 = document.getElementById('catLevel3');
    const val1 = level1.value;
    level2.innerHTML = '<option value="">-- เลือกหมวดย่อย --</option>'; level3.innerHTML = '<option value="">-- เลือกย่อยย่อย (ถ้ามี) --</option>'; level3.disabled = true;
    if (val1) {
        const filtered = categoriesLevel2.filter(c => c.parent_id == val1);
        filtered.forEach(c => { level2.innerHTML += `<option value="${c.id}" data-parent="${c.parent_id}">${c.name}</option>`; });
        level2.disabled = false; document.getElementById('categoryIdFinal').value = val1;
    } else { level2.disabled = true; document.getElementById('categoryIdFinal').value = ''; }
    updateCategoryPath();
}

function onCatLevel2Change() {
    const level2 = document.getElementById('catLevel2'); const level3 = document.getElementById('catLevel3');
    const val2 = level2.value;
    level3.innerHTML = '<option value="">-- เลือกย่อยย่อย (ถ้ามี) --</option>';
    if (val2) {
        const filtered = categoriesLevel3.filter(c => c.parent_id == val2);
        filtered.forEach(c => { level3.innerHTML += `<option value="${c.id}" data-parent="${c.parent_id}">${c.name}</option>`; });
        level3.disabled = filtered.length === 0; document.getElementById('categoryIdFinal').value = val2;
    } else { level3.disabled = true; document.getElementById('categoryIdFinal').value = document.getElementById('catLevel1').value || ''; }
    updateCategoryPath();
}

function onCatLevel3Change() {
    const val3 = document.getElementById('catLevel3').value;
    if (val3) { document.getElementById('categoryIdFinal').value = val3; } 
    else { document.getElementById('categoryIdFinal').value = document.getElementById('catLevel2').value || document.getElementById('catLevel1').value || ''; }
    updateCategoryPath();
}

function updateCategoryPath() {
    const level1 = document.getElementById('catLevel1'); const level2 = document.getElementById('catLevel2'); const level3 = document.getElementById('catLevel3');
    const display = document.getElementById('categoryPathDisplay'); const text = document.getElementById('categoryPathText');
    const parts = [];
    if (level1.value && level1.selectedOptions[0]) parts.push(level1.selectedOptions[0].text);
    if (level2.value && level2.selectedOptions[0]) parts.push(level2.selectedOptions[0].text);
    if (level3.value && level3.selectedOptions[0]) parts.push(level3.selectedOptions[0].text);
    if (parts.length > 0) { text.textContent = parts.join(' → '); display.classList.remove('hidden'); } else { display.classList.add('hidden'); }
}

// ============================================================
//  GALLERY STATE & FUNCTIONS
// ============================================================
let galleryItems = [];
const initImages = <?= json_encode($images_data) ?>;
initImages.forEach(img => galleryItems.push({ url: img.url, dbPath: img.dbPath, alt: img.alt, isNew: false }));

function renderGallery() {
    const grid = document.getElementById('galleryGrid');
    if (!galleryItems.length) { 
        grid.innerHTML = '<p class="text-sm text-gray-400 col-span-full text-center py-4">ยังไม่มีรูปภาพ</p>'; 
        return; 
    }
    grid.innerHTML = galleryItems.map((item, idx) => `
    <div class="gallery-item ${idx === 0 ? 'is-primary' : ''}" data-idx="${idx}">
        <div class="img-wrapper">
            <img src="${item.url}" alt="${item.alt}" loading="lazy">
            <div class="primary-badge hidden absolute top-2 left-2 bg-gray-800 text-white text-[10px] font-bold px-2 py-1 rounded-full items-center gap-1">
                <span class="material-symbols-outlined text-xs">photo_camera</span> ปก
            </div>
            <div class="img-actions">
                <button type="button" class="btn-icon ${idx === 0 ? '' : 'star'}" title="${idx === 0 ? 'รูปปกปัจจุบัน' : 'ตั้งเป็นรูปปก'}" onclick="${idx === 0 ? '' : 'setPrimary('+idx+')'}"><span class="material-symbols-outlined text-[13px]">${idx === 0 ? 'check' : 'arrow_upward'}</span></button>
                <button type="button" class="btn-icon" title="ลบ" onclick="removeImage(${idx})"><span class="material-symbols-outlined text-[13px]">close</span></button>
            </div>
        </div>
    </div>`).join('');
}
function setPrimary(idx) { const item = galleryItems.splice(idx, 1)[0]; galleryItems.unshift(item); renderGallery(); }
function removeImage(idx) { galleryItems.splice(idx, 1); renderGallery(); }

// ============================================================
//  PAGE READY
// ============================================================
document.addEventListener('DOMContentLoaded', () => {
    renderGallery();

    const uploadArea = document.getElementById('uploadArea');
    const fileInput  = document.getElementById('fileInput');
    uploadArea.addEventListener('click', () => fileInput.click());
    uploadArea.addEventListener('dragover', e => { e.preventDefault(); uploadArea.classList.add('!border-[#e60000]', '!bg-red-50'); });
    uploadArea.addEventListener('dragleave', () => uploadArea.classList.remove('!border-[#e60000]', '!bg-red-50'));
    uploadArea.addEventListener('drop', e => { e.preventDefault(); uploadArea.classList.remove('!border-[#e60000]', '!bg-red-50'); handleFiles(e.dataTransfer.files); });
    fileInput.addEventListener('change', () => handleFiles(fileInput.files));

    function handleFiles(files) {
        Array.from(files).forEach(f => {
            if (!f.type.startsWith('image/')) return;
            galleryItems.push({ url: URL.createObjectURL(f), dbPath: null, alt: '', isNew: true, fileObj: f });
        });
        renderGallery();
    }

    new Sortable(document.getElementById('galleryGrid'), {
        animation: 150, ghostClass: 'opacity-40',
        onEnd: e => { const moved = galleryItems.splice(e.oldIndex, 1)[0]; galleryItems.splice(e.newIndex, 0, moved); renderGallery(); }
    });

    $('#summernote').summernote({ height: 220, toolbar: [['style', ['bold', 'italic', 'underline', 'clear']],['para', ['ul', 'ol']],['insert', ['link', 'picture']],['view', ['codeview']]] });
    new Tagify(document.getElementById('keywordsInput'));
    $('#sellerSelect, #brandSelect').select2({ width: '100%', placeholder: function() { return $(this).data('placeholder'); } });

    const seoTitle = document.getElementById('seoTitle'); const seoDesc = document.getElementById('seoDesc');
    const titleCnt = document.getElementById('titleCount'); const descCnt = document.getElementById('descCount');
    function updateSeoCount() {
        const tl = seoTitle.value.length; const dl = seoDesc.value.length;
        titleCnt.textContent = `${tl}/60`; titleCnt.className = 'char-count ' + (tl > 60 ? 'bad' : tl >= 30 ? 'good' : '');
        descCnt.textContent = `${dl}/160`; descCnt.className = 'char-count ' + (dl > 160 ? 'bad' : dl >= 70 ? 'good' : '');
    }
    seoTitle.addEventListener('input', updateSeoCount); seoDesc.addEventListener('input', updateSeoCount); updateSeoCount();

    document.getElementById('btnSave').addEventListener('click', saveProduct);
    initLinkSearch();
    
    document.querySelectorAll('input[name="aiPromptMode"]').forEach(radio => {
        radio.addEventListener('change', function() { document.getElementById('aiCustomPromptBox').classList.toggle('hidden', this.value !== 'custom'); });
    });
});

// ============================================================
//  SAVE PRODUCT
// ============================================================
function saveProduct() {
    const btn = document.getElementById('btnSave');
    btn.disabled = true; btn.innerHTML = '<span class="material-symbols-outlined text-base animate-spin">sync</span> กำลังบันทึก...';

    const existingData = galleryItems.filter(g => !g.isNew && g.dbPath).map(g => ({ path: g.dbPath, alt: g.alt }));
    const fd = new FormData(document.getElementById('productForm'));
    fd.set('description', $('#summernote').summernote('code'));
    fd.set('existing_images_data', JSON.stringify(existingData));

    // === จัดการ Dropdown รุ่นรถให้เป็นฟอร์แมตเดิมของ Tagify ก่อนส่ง ===
    const selectedModels = Array.from(document.querySelectorAll('.model-checkbox:checked')).map(cb => cb.value);
    const otherModel = document.getElementById('modelOtherInput').value.trim();
    if(otherModel) selectedModels.push(otherModel);
    
    const modelsFormatted = selectedModels.map(m => ({ value: m }));
    fd.set('compatible_models', JSON.stringify(modelsFormatted));
    // ==========================================================

    galleryItems.forEach((g) => { if (g.isNew && g.fileObj) { fd.append('new_images[]', g.fileObj, g.fileObj.name); fd.append('new_images_alt[]', g.alt || ''); } });

    fetch('api.php', { method: 'POST', body: fd })
        .then(r => r.json())
        .then(data => {
            if (data.success) { 
                window.savedItemId = data.id;
                document.getElementById('saveSuccessModal').classList.remove('hidden');
                btn.disabled = false; 
                btn.innerHTML = '<span class="material-symbols-outlined text-base">save</span> บันทึก';
            } 
            else { showToast('Error: ' + data.message, 'error', 'text-red-400'); btn.disabled = false; btn.innerHTML = '<span class="material-symbols-outlined text-base">save</span> บันทึก'; }
        })
        .catch(() => { showToast('เกิดข้อผิดพลาด', 'error', 'text-red-400'); btn.disabled = false; btn.innerHTML = '<span class="material-symbols-outlined text-base">save</span> บันทึก'; });
}

function continueEditing() {
    document.getElementById('saveSuccessModal').classList.add('hidden');
    if (window.savedItemId && window.savedItemId != CURRENT_PRODUCT_ID) {
        window.location.href = 'form.php?id=' + window.savedItemId;
    }
}

function goToList() {
    window.location.href = 'index.php';
}

// ============================================================
//  PRODUCT GROUP & OTHER FUNCTIONS
// ============================================================
function initLinkSearch() {
    if (!CURRENT_PRODUCT_ID) return;
    const searchInput = document.getElementById('linkSearchInput'); const searchClear = document.getElementById('linkSearchClear');
    const dropdown = document.getElementById('linkSearchDropdown'); const preview = document.getElementById('linkSelectedPreview');
    const btnLink = document.getElementById('btnLinkProduct');
    if (!searchInput) return;

    let debounceTimer = null; let selectedProductId = null;
    function showSkeleton() { dropdown.innerHTML = `<div class="gp-skeleton"><div class="gp-skeleton-line" style="width:60%"></div><div class="gp-skeleton-line" style="width:40%"></div></div>`.repeat(3); dropdown.classList.add('active'); }
    function renderResults(results, q) {
        if (!results.length) { dropdown.innerHTML = `<div class="p-6 text-center text-xs text-gray-400">ไม่พบสินค้า "${q}"</div>`; dropdown.classList.add('active'); return; }
        dropdown.innerHTML = results.map(p => `<div class="gp-result-item" data-id="${p.id}" onclick="selectLinkProduct(${p.id}, this)"><div class="gp-result-thumb"><img src="${p.thumb}" onerror="this.src='../../../assets/images/no-image.png'"></div><div class="flex-1 min-w-0"><p class="text-sm font-bold text-gray-800 truncate">${p.name}</p><p class="text-xs text-gray-400 mt-0.5">${p.condition_label} · ฿${p.price_fmt}</p></div>${p.product_group_id ? '<span class="text-[9px] bg-gray-200 text-gray-600 px-2 py-0.5 rounded-full font-bold">มี Group</span>' : ''}</div>`).join('');
        dropdown.classList.add('active');
    }
    window.selectLinkProduct = function(id, el) {
        document.querySelectorAll('.gp-result-item').forEach(e => e.classList.remove('active-selection')); el.classList.add('active-selection');
        selectedProductId = id; btnLink.disabled = false;
        document.getElementById('linkSelectedThumb').src = el.querySelector('img').src; document.getElementById('linkSelectedName').textContent = el.querySelector('.text-sm').textContent; document.getElementById('linkSelectedMeta').textContent = el.querySelector('.text-xs').textContent;
        preview.classList.remove('hidden');
    };
    function clearSearch() { searchInput.value = ''; selectedProductId = null; dropdown.classList.remove('active'); dropdown.innerHTML = ''; searchClear.style.display = 'none'; preview.classList.add('hidden'); btnLink.disabled = true; searchInput.focus(); }
    async function doSearch(q) {
        showSkeleton();
        try { const res = await fetch(`api.php?action=search_products&q=${encodeURIComponent(q)}&exclude=${CURRENT_PRODUCT_ID}`); const data = await res.json(); renderResults(data.results || [], q); } 
        catch(e) { dropdown.innerHTML = `<div class="p-6 text-center text-xs text-red-400">เกิดข้อผิดพลาด กรุณาลองใหม่</div>`; dropdown.classList.add('active'); }
    }
    searchInput.addEventListener('input', e => {
        const q = e.target.value.trim(); searchClear.style.display = q ? 'flex' : 'none'; selectedProductId = null; btnLink.disabled = true; preview.classList.add('hidden');
        clearTimeout(debounceTimer); if (q.length < 1) { dropdown.classList.remove('active'); return; } debounceTimer = setTimeout(() => doSearch(q), 250);
    });
    searchClear.addEventListener('click', clearSearch);
    document.addEventListener('click', e => { if (!searchInput.contains(e.target) && !dropdown.contains(e.target)) { dropdown.classList.remove('active'); } });
    btnLink.addEventListener('click', () => {
        if (!selectedProductId) return; btnLink.disabled = true; btnLink.innerHTML = '<span class="material-symbols-outlined text-base animate-spin">sync</span>';
        fetch('api.php', { method: 'POST', headers: { 'Content-Type': 'application/x-www-form-urlencoded' }, body: new URLSearchParams({ action: 'link_group', product_id: CURRENT_PRODUCT_ID, link_product_id: selectedProductId }) })
        .then(r => r.json()).then(d => { if (d.success) { showToast('เชื่อมสินค้าสำเร็จ!', 'check_circle', 'text-green-400'); setTimeout(() => location.reload(), 800); } else { showToast('Error: ' + d.message, 'error', 'text-red-400'); btnLink.disabled = false; btnLink.innerHTML = '<span class="material-symbols-outlined text-base">add_link</span> เชื่อม'; } });
    });
}

let unlinkTargetId = null;
function unlinkMember(productId, productName) { unlinkTargetId = productId; document.getElementById('unlinkItemName').textContent = productName; document.getElementById('unlinkModal').classList.remove('hidden'); }
function closeUnlinkModal() { document.getElementById('unlinkModal').classList.add('hidden'); unlinkTargetId = null; }
function confirmUnlink() {
    if (!unlinkTargetId) return; closeUnlinkModal();
    fetch('api.php', { method: 'POST', headers: { 'Content-Type': 'application/x-www-form-urlencoded' }, body: new URLSearchParams({ action: 'unlink_group', product_id: unlinkTargetId }) })
    .then(r => r.json()).then(d => {
        if (d.success) {
            const el = document.getElementById('gm-' + unlinkTargetId); if (el) el.remove();
            const list = document.getElementById('groupMembersList'); if (list && !list.querySelector('.group-member')) { list.innerHTML = `<div id="emptyGroupMsg" class="text-center py-5 text-gray-300"><span class="material-symbols-outlined text-3xl block mb-1">link_off</span><p class="text-xs">ยังไม่ได้เชื่อมกับสินค้าใด</p></div>`; }
            showToast('ถอดออกจาก Group แล้ว', 'link_off', 'text-gray-400');
        }
    });
}
document.getElementById('unlinkModal')?.addEventListener('click', function(e) { if (e.target === this) closeUnlinkModal(); });

function showToast(text, icon = 'check_circle', iconClass = 'text-green-400') {
    const el = document.getElementById('toast'); document.getElementById('toastText').textContent = text; const ico = document.getElementById('toastIcon'); ico.textContent = icon; ico.className = 'material-symbols-outlined ' + iconClass;
    el.classList.remove('hidden'); clearTimeout(window._tt); window._tt = setTimeout(() => el.classList.add('hidden'), 3000);
}

function toggleShippingType(type) {
    const flatInput = document.getElementById('flatRateInput'); const weightInput = document.getElementById('weightInput');
    document.querySelectorAll('.shipping-option').forEach(el => el.classList.remove('selected')); event.currentTarget.classList.add('selected');
    if (type === 'flat') { flatInput.disabled = false; weightInput.disabled = true; flatInput.focus(); } 
    else if (type === 'weight') { flatInput.disabled = true; weightInput.disabled = false; weightInput.focus(); } 
    else if (type === 'free') { flatInput.disabled = true; weightInput.disabled = true; }
}

function openAIModal() { document.getElementById('aiModal').classList.remove('hidden'); document.getElementById('aiModal').classList.add('flex'); }
function closeAIModal() { document.getElementById('aiModal').classList.remove('flex'); document.getElementById('aiModal').classList.add('hidden'); document.querySelector('input[name="aiPromptMode"][value="name"]').checked = true; document.getElementById('aiCustomPromptBox').classList.add('hidden'); document.getElementById('aiCustomPrompt').value = ''; }
function executeAIGeneration() {
    const mode = document.querySelector('input[name="aiPromptMode"]:checked').value; const productName = document.querySelector('input[name="name"]').value.trim(); let prompt = '';
    if (mode === 'name') {
        if (!productName) { showToast('กรุณากรอกชื่อสินค้าก่อน', 'warning', 'text-amber-400'); closeAIModal(); document.querySelector('input[name="name"]').focus(); return; }
        prompt = `Professional product photography of: "${productName}". Clean white background, studio lighting, high quality, commercial product shot, no text overlay, detailed view.`;
    } else { prompt = document.getElementById('aiCustomPrompt').value.trim(); if (!prompt) { showToast('กรุณาใส่ Prompt', 'warning', 'text-amber-400'); return; } }
    closeAIModal();
    const loadingBox = document.getElementById('aiLoadingBox'); document.getElementById('aiLoadingText').textContent = 'OpenAI DALL-E 3 กำลังวาดรูป...'; loadingBox.classList.remove('hidden');
    const fd = new FormData(); fd.append('action', 'gen_cover_ai'); fd.append('prompt', prompt);
    fetch('api.php', { method: 'POST', body: fd })
        .then(r => r.json()).then(data => {
            if (data.success) { galleryItems.push({ url: data.image_url, dbPath: data.image_path, alt: 'AI Generated', isNew: false }); renderGallery(); showToast('สร้างรูปด้วย AI สำเร็จ!', 'auto_awesome', 'text-[#e60000]'); } 
            else { showToast(data.message || 'เกิดข้อผิดพลาด', 'error', 'text-red-400'); }
        }).catch(err => { console.error(err); showToast('เชื่อมต่อ API ไม่สำเร็จ', 'error', 'text-red-400'); }).finally(() => { loadingBox.classList.add('hidden'); });
}

function toggleRecommendStatus(productId) {
    if (!confirm('ต้องการเปลี่ยนสถานะสินค้าแนะนำหรือไม่?')) return;
    const btn = document.getElementById('recommend-toggle-btn'); btn.disabled = true; btn.style.opacity = '0.5';
    fetch('api.php?action=toggle_recommend', { method: 'POST', headers: { 'Content-Type': 'application/json' }, body: JSON.stringify({ product_id: productId }) })
    .then(r => r.json()).then(data => {
        if (data.success) {
            if (data.is_recommended) { btn.classList.remove('bg-gray-100', 'text-gray-600', 'hover:bg-gray-200'); btn.classList.add('bg-[#e60000]', 'text-white'); btn.innerHTML = `<span class="material-symbols-outlined text-base" style="font-variation-settings:'FILL' 1">recommend</span> แนะนำอยู่`; } 
            else { btn.classList.remove('bg-[#e60000]', 'text-white'); btn.classList.add('bg-gray-100', 'text-gray-600', 'hover:bg-gray-200'); btn.innerHTML = `<span class="material-symbols-outlined text-base">recommend</span> ไม่แนะนำ`; }
            showToast(data.message, 'success');
        } else { alert('เกิดข้อผิดพลาด: ' + data.message); }
        btn.disabled = false; btn.style.opacity = '1';
    }).catch(err => { alert('เกิดข้อผิดพลาด'); btn.disabled = false; btn.style.opacity = '1'; });
}
</script>