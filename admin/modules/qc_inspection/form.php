<?php
// admin/modules/qc_inspection/form.php
session_start();
require_once '../../../config/database.php';
require_once '../../includes/functions.php';

if (!isset($_SESSION['admin_logged_in'])) { header("Location: ../../login.php"); exit(); }

$id      = $_GET['id'] ?? null;
$is_edit = !empty($id);
$item    = null;
$models_val   = '';
$models_arr   = [];
$keywords_val = '';
$images_data  = [];
$checklist_images_data = []; 

if ($is_edit) {
    $stmt = $pdo->prepare("SELECT * FROM qc_inspections WHERE id = ?");
    $stmt->execute([$id]);
    $item = $stmt->fetch();

    if ($item) {
        $models_arr_raw = json_decode($item['compatible_models'] ?? '[]', true) ?: [];
        $models_arr = $models_arr_raw;
        $models_val = implode(',', $models_arr);
        
        $keywords_val = $item['seo_keywords'] ?? '';

        $qc_images = json_decode($item['qc_images'] ?? '[]', true) ?: [];
        foreach ($qc_images as $img) {
            $images_data[] = [
                'url' => '../../../' . $img, 
                'dbPath' => $img, 
                'alt' => ''
            ];
        }
        
        $qc_checklist_images = json_decode($item['qc_checklist_images'] ?? '[]', true) ?: [];
        foreach ($qc_checklist_images as $img) {
            $checklist_images_data[] = [
                'url' => '../../../' . $img,
                'dbPath' => $img
            ];
        }
        
        $unread_stmt = $pdo->prepare("SELECT COUNT(*) FROM qc_messages WHERE qc_id = ? AND sender_type = 'user' AND is_read = 0");
        $unread_stmt->execute([$id]);
        $unread_count = $unread_stmt->fetchColumn();
    }
}

$brands     = $pdo->query("SELECT * FROM brands ORDER BY name")->fetchAll();
$categories = $pdo->query("SELECT * FROM categories ORDER BY name_th")->fetchAll();
$users      = $pdo->query("SELECT id, name, shop_name FROM users WHERE role IN ('seller','admin') ORDER BY shop_name DESC, name ASC")->fetchAll();

// ดึงข้อมูลตำแหน่งจัดเก็บคลังสินค้า (WMS)
$warehouse_locations = $pdo->query("SELECT id, zone, shelf, bin FROM warehouse_locations WHERE status != 'disabled' ORDER BY zone, shelf")->fetchAll(PDO::FETCH_ASSOC);

// BUILD CATEGORY ARRAYS 
$categoriesLevel1 = []; $categoriesLevel2 = []; $categoriesLevel3 = [];
foreach ($categories as $cat) {
    if (empty($cat['parent_id'])) { $categoriesLevel1[] = $cat; } 
    else {
        $parentIsLevel1 = false;
        foreach ($categories as $checkCat) { if ($checkCat['id'] == $cat['parent_id'] && empty($checkCat['parent_id'])) { $parentIsLevel1 = true; break; } }
        if ($parentIsLevel1) { $categoriesLevel2[] = $cat; } else { $categoriesLevel3[] = $cat; }
    }
}

// FETCH VEHICLE MODELS
$stmtModels = $pdo->query("SELECT m.name as model_name, b.name as brand_name FROM vehicle_models m JOIN vehicle_brands b ON m.brand_id = b.id WHERE m.status = 'active' AND b.status = 'active' ORDER BY b.sort_order ASC, m.name ASC");
$vehicleModelsGrouped = [];
while($row = $stmtModels->fetch(PDO::FETCH_ASSOC)) { $vehicleModelsGrouped[$row['brand_name']][] = $row['model_name']; }

$selectedCat1 = $item['category_id_1'] ?? '';
$selectedCat2 = $item['category_id_2'] ?? '';
$selectedCat3 = $item['category_id_3'] ?? '';

require_once '../../includes/header.php';
?>

<link href="https://cdn.jsdelivr.net/npm/summernote@0.8.18/dist/summernote-lite.min.css" rel="stylesheet">
<link href="https://cdn.jsdelivr.net/npm/@yaireo/tagify/dist/tagify.css" rel="stylesheet">
<link href="https://cdn.jsdelivr.net/npm/select2@4.1.0-rc.0/dist/css/select2.min.css" rel="stylesheet">

<style>
    .input-modern { background:#f1f5f9; border:none; border-radius:9999px; padding:12px 20px; width:100%; transition:all .2s; font-weight:500; color:#334155; }
    .input-modern:focus { background:#fff; box-shadow:0 0 0 2px #e60000; outline:none; }
    .tagify { --tags-border-color:#f1f5f9; --tags-focus-border-color:#e60000; border-radius:20px; background:#f1f5f9; padding:6px 12px; }
    .tagify__tag { background:#e60000; --tag-text-color:#fff; --tag-remove-btn-color:#fff; border-radius:6px; }
    .select2-container .select2-selection--single { height:50px!important; background:#f1f5f9!important; border:none!important; border-radius:9999px!important; display:flex; align-items:center; }
    .select2-container--default .select2-selection--single .select2-selection__rendered { padding-left:20px!important; color:#334155!important; font-weight:500; line-height:normal!important; }
    .select2-container--default .select2-selection--single .select2-selection__arrow { height:48px!important; right:15px!important; }
    .select2-dropdown { border:none!important; border-radius:20px!important; margin-top:8px; overflow:hidden!important; }
    .select2-search__field { border-radius:9999px!important; padding:8px 15px!important; }
    .select2-search__field:focus { outline:none; }
    .select2-results__option--highlighted[aria-selected] { background:#e60000!important; }
    .form-card { background:white; border-radius:24px; padding:28px; margin-bottom:24px; }
    .gallery-grid { display:grid; grid-template-columns:repeat(2,1fr); gap:14px; margin-top:16px; }
    @media (min-width:640px) { .gallery-grid { grid-template-columns:repeat(3,1fr); } }
    @media (min-width:768px) { .gallery-grid { grid-template-columns:repeat(4,1fr); } }
    @media (min-width:1024px) { .gallery-grid { grid-template-columns:repeat(5,1fr); } }
    .gallery-item { border-radius:14px; overflow:hidden; position:relative; background:#f8fafc; }
    .gallery-item.is-primary { background:#fef2f2; }
    .img-wrapper { aspect-ratio:1; background:#f8fafc; position:relative; }
    .img-wrapper img { width:100%; height:100%; object-fit:cover; }
    .img-actions { position:absolute; top:6px; right:6px; display:flex; gap:5px; }
    .btn-icon { width:26px; height:26px; border-radius:50%; background:rgba(255,255,255,.92); display:flex; align-items:center; justify-content:center; cursor:pointer; border:none; transition:.15s; }
    .btn-icon:hover { background:#e60000; color:white; }
    .btn-icon.star.active { background:gray; color:white; }
    .primary-badge { position:absolute; bottom:6px; left:6px; background:#e60000; color:white; font-size:9px; font-weight:700; padding:2px 6px; border-radius:4px; }
    .char-count { font-size:11px; color:#94a3b8; text-align:right; margin-top:4px; }
    .char-count.good { color:#22c55e; } .char-count.bad { color:#ef4444; }
    label { font-size:.85rem; font-weight:700; color:#64748b; margin-bottom:6px; display:block; margin-left:10px; }
    
    .custom-scrollbar::-webkit-scrollbar { width: 6px; }
    .custom-scrollbar::-webkit-scrollbar-thumb { background: #cbd5e1; border-radius: 10px; }
    @keyframes fadeInUp { from { opacity:0; transform:translateY(5px); } to { opacity:1; transform:translateY(0); } }
    .animate-fade-in-up { animation: fadeInUp 0.3s ease-out forwards; }
    .no-scrollbar::-webkit-scrollbar { display: none; }
    .no-scrollbar { -ms-overflow-style: none; scrollbar-width: none; }
</style>

<div class="p-6 max-w-7xl mx-auto bg-[#f8fafc] min-h-screen">

    <div class="flex justify-between items-center mb-8 sticky top-4 z-20 bg-white backdrop-blur px-5 py-3 rounded-full">
        <div class="flex items-center gap-3">
            <a href="index.php" class="w-10 h-10 rounded-full bg-gray-100 flex items-center justify-center text-gray-500 hover:text-[#e60000] hover:bg-red-50 transition-colors">
                <span class="material-symbols-outlined">arrow_back</span>
            </a>
            <div>
                <h1 class="text-xl font-black text-gray-800 flex items-center gap-2">
                    🔬 <?= $is_edit ? 'ตรวจสอบ QC #'.$id : 'เปิดฟอร์ม QC ใหม่' ?>
                    <?php if($is_edit && ($item['qc_status'] ?? '') == 'pending'): ?>
                    <span class="text-xs bg-amber-100 text-amber-600 px-2.5 py-1 rounded-full font-bold animate-pulse">รอตรวจสอบ</span>
                    <?php endif; ?>
                </h1>
            </div>
        </div>
        <div class="flex items-center gap-2">
            <?php if($is_edit && ($item['qc_status'] ?? '') == 'pending'): ?>
            <button type="button" id="btnReject"
                    class="bg-gray-100 hover:bg-red-50 text-gray-600 hover:text-red-600 px-5 py-2.5 rounded-full font-bold transition-all flex items-center gap-2 text-sm border border-gray-200 hover:border-red-200">
                <span class="material-symbols-outlined text-base">cancel</span> ไม่ผ่าน
            </button>
            <button type="button" id="btnApprove"
                    class="bg-emerald-500 hover:bg-emerald-600 text-white px-5 py-2.5 rounded-full font-bold   transition-all flex items-center gap-2 text-sm">
                <span class="material-symbols-outlined text-base">check_circle</span> ผ่าน QC
            </button>
            <?php endif; ?>
            <button type="button" id="btnSave"
                    class="bg-[#e60000] hover:bg-red-700 text-white px-8 py-2.5 rounded-full font-bold   transition-all flex items-center gap-2 transform hover:-translate-y-0.5 text-sm">
                <span class="material-symbols-outlined text-base">save</span> บันทึก
            </button>
        </div>
    </div>

    <?php if($is_edit && $item): 
        // 1. หาข้อความตำแหน่งจัดเก็บ
        $current_location_text = '';
        if (!empty($item['warehouse_location_id'])) {
            foreach($warehouse_locations as $loc) {
                if($loc['id'] == $item['warehouse_location_id']) {
                    $current_location_text = "โซน {$loc['zone']} • ชั้น {$loc['shelf']} • ช่อง {$loc['bin']}";
                    break;
                }
            }
        }
        
        // 2. กำหนดสีและข้อความสถานะ QC
        $qc_status = $item['qc_status'] ?? 'pending';
        if ($qc_status == 'passed') {
            $s_bg = 'bg-gray-800'; $s_text = 'text-white'; $s_icon = 'check_circle'; $s_label = 'ผ่าน QC'; $s_icon_bg = 'bg-gray-800';
        } elseif ($qc_status == 'rejected') {
            $s_bg = 'bg-red-50'; $s_text = 'text-[#e60000]'; $s_icon = 'cancel'; $s_label = 'ไม่ผ่าน QC'; $s_icon_bg = 'bg-red-50';
        } else {
            $s_bg = 'bg-gray-100'; $s_text = 'text-gray-600'; $s_icon = 'hourglass_empty'; $s_label = 'รอตรวจสอบ'; $s_icon_bg = 'bg-gray-100';
        }
    ?>
    <div class="grid grid-cols-1 md:grid-cols-3 gap-4 mb-6">
        <div class="bg-white rounded-[24px] p-5">
            <div class="flex items-center justify-between">
                <div>
                    <p class="text-xs font-bold text-gray-400 uppercase tracking-wider mb-2">สถานะการตรวจสอบ</p>
                    <div class="<?= $s_bg ?> px-3 py-1.5 rounded-full inline-block">
                        <p class="text-xs font-black <?= $s_text ?> flex items-center gap-1"><span class="material-symbols-outlined text-[14px]"><?= $s_icon ?></span> <?= $s_label ?></p>
                    </div>
                </div>
                <div class="w-14 h-14 rounded-full <?= $s_icon_bg ?> flex items-center justify-center shrink-0">
                    <span class="material-symbols-outlined <?= $s_text ?> text-3xl">biotech</span>
                </div>
            </div>
        </div>

        <div class="bg-white rounded-[24px] p-5">
            <div class="flex items-center justify-between">
                <div>
                    <p class="text-xs font-bold text-gray-400 uppercase tracking-wider mb-2">สินค้าหน้าร้าน (Product)</p>
                    <?php if(!empty($item['product_id'])): ?>
                        <a href="../products/form.php?id=<?= $item['product_id'] ?>" class="bg-gray-800 hover:bg-gray-700 px-3 py-1.5 rounded-full inline-block transition-colors">
                            <p class="text-xs font-black text-white flex items-center gap-1">Product #<?= $item['product_id'] ?> <span class="material-symbols-outlined text-[14px]">open_in_new</span></p>
                        </a>
                    <?php else: ?>
                        <div class="bg-gray-100 px-3 py-1.5 rounded-full inline-block">
                            <p class="text-xs font-bold text-gray-400">ยังไม่เชื่อมสินค้า</p>
                        </div>
                    <?php endif; ?>
                </div>
                <div class="w-14 h-14 rounded-full <?php echo !empty($item['product_id']) ? 'bg-gray-100' : 'bg-gray-50'; ?> flex items-center justify-center shrink-0">
                    <span class="material-symbols-outlined <?php echo !empty($item['product_id']) ? 'text-gray-600' : 'text-gray-300'; ?> text-3xl">inventory_2</span>
                </div>
            </div>
        </div>

        <div class="bg-white rounded-[24px] p-5">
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
                </div>
                <div class="w-14 h-14 rounded-full <?php echo $current_location_text ? 'bg-gray-100' : 'bg-gray-50'; ?> flex items-center justify-center shrink-0">
                    <span class="material-symbols-outlined <?php echo $current_location_text ? 'text-gray-600' : 'text-gray-300'; ?> text-3xl">warehouse</span>
                </div>
            </div>
        </div>
    </div>
    <?php endif; ?>
    <form id="qcForm" class="grid grid-cols-1 lg:grid-cols-3 gap-6">
        <input type="hidden" name="id" value="<?= $id ?>">
        <input type="hidden" name="action" value="save">

        <div class="lg:col-span-2 space-y-6">

            <!-- รูปภาพสินค้า (ย้ายมาด้านซ้าย) -->
            <div class="form-card">
                <div class="text-base font-black text-gray-800 mb-4 flex items-center gap-2">
                    <span class="material-symbols-outlined text-[#e60000]">photo_camera</span> รูปภาพสินค้า
                    <span class="text-xs font-normal text-gray-400 ml-auto">(รูปแรกจะเป็นรูปปก)</span>
                </div>
                <div class="border-2 border-dashed border-gray-200 rounded-3xl p-6 text-center cursor-pointer hover:border-[#e60000] hover:bg-red-50/20 transition-all" id="uploadArea">
                    <input type="file" id="fileInput" multiple accept="image/*" class="hidden">
                    <span class="material-symbols-outlined text-3xl text-gray-300 mb-1 block">cloud_upload</span>
                    <p class="text-xs text-gray-400">คลิกหรือลากรูปมาวาง</p>
                    <p class="text-[10px] text-gray-300 mt-0.5">รองรับ JPG, PNG, WEBP</p>
                </div>
                <div id="galleryGrid" class="gallery-grid"></div>
            </div>

            <?php if($is_edit): ?>
            <div class="form-card flex flex-col overflow-hidden" style="height:360px" id="chat-box">
                <div class="flex items-center justify-between mb-4 pb-3 border-b border-gray-100">
                    <div class="text-base font-black text-gray-800 flex items-center gap-2">
                        <span class="material-symbols-outlined text-gray-500">forum</span> 
                        แชทกับผู้ฝากขาย
                        <?php if(isset($unread_count) && $unread_count > 0): ?>
                        <span class="bg-red-500 text-white text-[10px] font-bold px-2 py-0.5 rounded-full animate-pulse"><?= $unread_count ?> ใหม่</span>
                        <?php endif; ?>
                    </div>
                    <span class="text-[10px] text-gray-400 bg-gray-100 px-2.5 py-1 rounded-full">สอบถาม / แจ้งแก้ไข</span>
                </div>
                <div class="flex-1 overflow-y-auto space-y-3 bg-gray-50/50 rounded-2xl p-4 custom-scrollbar" id="messages-container">
                    <div class="h-full flex flex-col items-center justify-center text-gray-300">
                        <span class="material-symbols-outlined text-4xl mb-2 animate-spin">sync</span>
                    </div>
                </div>
                <div class="mt-4 shrink-0">
                    <div class="relative flex items-center">
                        <input type="text" id="chat-input" placeholder="พิมพ์ข้อความถึงผู้ฝากขาย..."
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

            <div class="form-card">
                <div class="text-base font-black text-gray-800 mb-5 flex items-center gap-2">
                    <span class="material-symbols-outlined text-gray-500">package_2</span> ข้อมูลสินค้า
                </div>
                <div class="space-y-4">
                    <div>
                        <label>ชื่อสินค้า <span class="text-red-500">*</span></label>
                        <input type="text" name="name" class="input-modern" required
                               value="<?= htmlspecialchars($item['name'] ?? '') ?>"
                               placeholder="เช่น โช้คหลัง Ohlins HO-818">
                    </div>
                    
                    <div>
                        <div class="flex items-center justify-between mb-2">
                            <label class="mb-0">รุ่นรถที่รองรับ</label>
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
                    <span class="material-symbols-outlined text-gray-500">payments</span> ราคา
                </div>
                <div class="grid grid-cols-2 gap-4">
                    <div>
                        <label>ราคาเต็ม / มือหนึ่ง</label>
                        <input type="number" name="original_price" class="input-modern"
                               value="<?= $item['original_price'] ?? '' ?>" placeholder="0.00">
                    </div>
                    <div>
                        <label class="text-[#e60000]">ราคาขายจริง <span class="text-red-500">*</span></label>
                        <input type="number" name="price" class="input-modern bg-red-50 text-[#e60000] font-bold" required
                               value="<?= $item['price'] ?? '' ?>" placeholder="0.00">
                    </div>
                </div>
            </div>

            <div class="form-card">
                <div class="text-base font-black text-gray-800 mb-5 flex items-center gap-2">
                    <span class="material-symbols-outlined text-gray-500">description</span> รายละเอียด
                </div>
                <div class="space-y-4">
                    <div>
                        <label>คำอธิบายสินค้า</label>
                        <textarea id="descEditor" name="description"><?= htmlspecialchars($item['description'] ?? '') ?></textarea>
                    </div>
                    <div>
                        <label class="text-gray-600">หมายเหตุจากผู้ฝาก</label>
                        <textarea name="seller_note" rows="2" class="input-modern resize-none bg-gray-100 text-gray-800" style="border-radius:20px"
                                  placeholder="ข้อความที่ผู้ฝากแจ้งมา..."><?= htmlspecialchars($item['seller_note'] ?? '') ?></textarea>
                    </div>
                </div>
            </div>

            <div class="form-card">
                <div class="text-base font-black text-gray-800 mb-5 flex items-center gap-2">
                    <span class="material-symbols-outlined text-gray-500">checklist</span> QC Checklist
                </div>
                <?php 
                $checklist = json_decode($item['qc_checklist'] ?? '[]', true) ?: [];
                $checkItems = [
                    'appearance' => 'สภาพภายนอก (รอยขีดข่วน, สีซีด)',
                    'function' => 'การทำงาน (ทดสอบแล้ว)',
                    'parts' => 'อะไหล่ครบ / ไม่ขาดหาย',
                    'packaging' => 'บรรจุภัณฑ์ / กล่องเดิม',
                    'authentic' => 'ยืนยันของแท้'
                ];
                ?>
                <div class="space-y-3">
                    <?php foreach($checkItems as $key => $label): ?>
                    <label class="flex items-center gap-3 cursor-pointer p-3 rounded-2xl bg-gray-50 hover:bg-gray-100 transition-colors">
                        <input type="checkbox" name="qc_checklist[<?= $key ?>]" value="1"
                               <?= !empty($checklist[$key]) ? 'checked' : '' ?>
                               class="w-5 h-5 text-[#e60000] rounded focus:ring-0">
                        <span class="font-medium text-gray-700 text-sm"><?= $label ?></span>
                    </label>
                    <?php endforeach; ?>
                </div>
                <div class="mt-6 border-t border-gray-100 pt-5">
                    
                    <div class="mb-5">
                        <label class="flex items-center gap-2">
                            <span class="material-symbols-outlined text-gray-500 text-[18px]">inventory_2</span>
                            จัดเก็บเข้าคลังที่ (Location)
                        </label>
                        <div class="relative">
                            <select name="warehouse_location_id" class="input-modern w-full appearance-none cursor-pointer">
                                <option value="">-- ไม่ระบุตำแหน่ง --</option>
                                <?php foreach($warehouse_locations as $loc): ?>
                                    <option value="<?= $loc['id'] ?>" <?= ($item['warehouse_location_id'] ?? '') == $loc['id'] ? 'selected' : '' ?>>
                                        โซน <?= htmlspecialchars($loc['zone']) ?> / ชั้น <?= htmlspecialchars($loc['shelf']) ?> / ตะกร้า <?= htmlspecialchars($loc['bin']) ?>
                                    </option>
                                <?php endforeach; ?>
                            </select>
                            <span class="material-symbols-outlined absolute right-4 top-1/2 -translate-y-1/2 pointer-events-none text-gray-400">expand_more</span>
                        </div>
                    </div>

                    <label>หมายเหตุ QC</label>
                    <textarea name="qc_notes" rows="2" class="input-modern resize-none" style="border-radius:20px;height:120px;"
                              placeholder="บันทึกเพิ่มเติมจากการตรวจสอบ..."><?= htmlspecialchars($item['qc_notes'] ?? '') ?></textarea>
                </div>
            </div>

            <div class="form-card">
                <div class="text-base font-black text-gray-800 mb-5 flex items-center gap-2">
                    <span class="material-symbols-outlined text-gray-500">photo_library</span> 
                    รูปภาพประกอบการตรวจสอบ QC
                    <span class="text-xs font-normal text-gray-400 ml-auto">(รองรับ Drag & Drop)</span>
                </div>
                
                <div id="qcChecklistDropZone" 
                     class="relative border-2 border-dashed border-gray-300 rounded-3xl p-8 text-center transition-all hover:border-[#e60000] hover:bg-red-50/30 cursor-pointer group">
                    <input type="file" id="qcChecklistInput" accept="image/*" multiple class="hidden">
                    <div class="pointer-events-none">
                        <div class="w-16 h-16 mx-auto mb-3 rounded-full bg-gray-100 flex items-center justify-center group-hover:bg-red-50 transition-colors">
                            <span class="material-symbols-outlined text-gray-400 text-3xl group-hover:text-[#e60000] transition-colors">add_photo_alternate</span>
                        </div>
                        <p class="text-sm font-bold text-gray-600 mb-1">ลากรูปมาวางที่นี่ หรือคลิกเพื่อเลือกรูป</p>
                        <p class="text-xs text-gray-400">รองรับไฟล์ JPG, PNG, WEBP</p>
                    </div>
                </div>

                <div id="qcChecklistGallery" class="gallery-grid mt-6 hidden">
                </div>
            </div>

            <div class="form-card">
                <div class="text-base font-black text-gray-800 mb-5 flex items-center gap-2">
                    <span class="material-symbols-outlined text-gray-500">travel_explore</span> SEO
                </div>
                <div class="space-y-4">
                    <div>
                        <div class="flex items-center justify-between mb-1">
                            <label class="mb-0">SEO Title</label>
                            <span class="char-count" id="seoTitleCount">0/60</span>
                        </div>
                        <input name="seo_title" id="seoTitle" class="input-modern"
                               value="<?= htmlspecialchars($item['seo_title'] ?? '') ?>"
                               placeholder="หัวข้อสำหรับ Google Search">
                    </div>
                    <div>
                        <div class="flex items-center justify-between mb-1">
                            <label class="mb-0">Meta Description</label>
                            <span class="char-count" id="seoDescCount">0/160</span>
                        </div>
                        <textarea name="seo_description" id="seoDesc" rows="3"
                                  class="input-modern resize-none" style="border-radius:20px"><?= htmlspecialchars($item['seo_description'] ?? '') ?></textarea>
                    </div>
                    <div>
                        <label>Meta Keywords</label>
                        <input name="seo_keywords" id="keywordsInput" class="input-modern"
                               value="<?= htmlspecialchars($keywords_val) ?>"
                               placeholder="พิมพ์คำค้นหาแล้วกด Enter...">
                    </div>
                </div>
            </div>

        </div>

        <div class="space-y-6">

            <div class="form-card">
                <div class="text-base font-black text-gray-800 mb-4 flex items-center gap-2">
                    <span class="material-symbols-outlined text-gray-500">tune</span> ตั้งค่าสินค้า
                </div>
                <div class="space-y-4">
                    <div>
                        <label class="text-[#e60000]">ผู้ฝากขาย (Seller) <span class="text-red-500">*</span></label>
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
                        <label class="flex items-center gap-2">
                            <span class="material-symbols-outlined text-[16px] text-[#e60000]">category</span>
                            หมวดหมู่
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
                                if ($selectedCat1) {
                                    foreach($categoriesLevel1 as $c) if ($c['id'] == $selectedCat1) $pathParts[] = $c['name_th'];
                                }
                                if ($selectedCat2) {
                                    foreach($categoriesLevel2 as $c) if ($c['id'] == $selectedCat2) $pathParts[] = $c['name_th'];
                                }
                                if ($selectedCat3) {
                                    foreach($categoriesLevel3 as $c) if ($c['id'] == $selectedCat3) $pathParts[] = $c['name_th'];
                                }
                                echo implode(' → ', $pathParts);
                            ?></span>
                        </div>
                    </div>
                    
                    <div>
                        <label>แบรนด์</label>
                        <select name="brand_id" id="brandSelect" class="input-modern w-full">
                            <option value="">-- เลือกแบรนด์ --</option>
                            <?php foreach($brands as $b): ?>
                            <option value="<?= $b['id'] ?>" <?= ($item['brand_id'] ?? '') == $b['id'] ? 'selected' : '' ?>><?= $b['name'] ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div class="grid grid-cols-2 gap-3">
                        <div>
                            <label>สภาพ</label>
                            <select name="condition_type" class="input-modern">
                                <option value="new"  <?= ($item['condition_type'] ?? '') == 'new'  ? 'selected' : '' ?>>ของใหม่</option>
                                <option value="used" <?= ($item['condition_type'] ?? 'used') == 'used' ? 'selected' : '' ?>>มือสอง</option>
                            </select>
                        </div>
                        <div>
                            <label>% สภาพ</label>
                            <input type="number" name="condition_percent" class="input-modern text-center"
                                   value="<?= $item['condition_percent'] ?? '90' ?>" min="1" max="100">
                        </div>
                    </div>
                    
                </div>
            </div>
        </div>
    </form>
</div>

<div id="rejectModal" class="fixed inset-0 bg-black/50 backdrop-blur-sm hidden z-50 flex items-center justify-center p-4">
    <div class="bg-white rounded-[28px] w-full max-w-sm p-8 shadow-2xl">
        <div class="w-14 h-14 bg-red-100 rounded-full flex items-center justify-center mx-auto mb-4">
            <span class="material-symbols-outlined text-red-600 text-2xl">cancel</span>
        </div>
        <h3 class="text-lg font-black text-gray-900 text-center mb-2">ไม่ผ่าน QC</h3>
        <p class="text-sm text-gray-500 text-center mb-4">กรุณาระบุเหตุผล</p>
        <textarea id="rejectReason" rows="3" class="input-modern w-full resize-none mb-4" style="border-radius:16px"
                  placeholder="เหตุผลที่ไม่ผ่าน QC..."></textarea>
        <div class="flex gap-3">
            <button onclick="closeRejectModal()" class="flex-1 border border-gray-200 text-gray-500 py-3 rounded-full font-bold text-sm hover:bg-gray-50 transition-all">ยกเลิก</button>
            <button onclick="confirmReject()" class="flex-1 bg-red-600 hover:bg-red-700 text-white py-3 rounded-full font-bold text-sm transition-all">ยืนยัน</button>
        </div>
    </div>
</div>

<div id="toast" class="fixed bottom-8 right-8 hidden z-50">
    <div class="bg-gray-900 text-white px-5 py-3 rounded-full shadow-2xl flex items-center gap-2 text-sm font-bold">
        <span class="material-symbols-outlined text-green-400" id="toastIcon">check_circle</span>
        <span id="toastText"></span>
    </div>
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
const CURRENT_QC_ID = <?= (int)($id ?? 0) ?>;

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

modelCheckboxes.forEach(cb => {
    cb.addEventListener('change', updateModelTags);
});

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

updateModelTags();


// ============================================================
// CATEGORY DATA (สำหรับ Cascading Dropdowns)
// ============================================================
const categoriesLevel2 = <?= json_encode(array_map(function($c) {
    return ['id' => $c['id'], 'parent_id' => $c['parent_id'], 'name' => $c['name_th']];
}, $categoriesLevel2)) ?>;

const categoriesLevel3 = <?= json_encode(array_map(function($c) {
    return ['id' => $c['id'], 'parent_id' => $c['parent_id'], 'name' => $c['name_th']];
}, $categoriesLevel3)) ?>;

function onCatLevel1Change() {
    const level1 = document.getElementById('catLevel1');
    const level2 = document.getElementById('catLevel2');
    const level3 = document.getElementById('catLevel3');
    const val1 = level1.value;
    
    level2.innerHTML = '<option value="">-- เลือกหมวดย่อย --</option>';
    level3.innerHTML = '<option value="">-- เลือกย่อยย่อย (ถ้ามี) --</option>';
    level3.disabled = true;
    
    if (val1) {
        const filtered = categoriesLevel2.filter(c => c.parent_id == val1);
        filtered.forEach(c => {
            level2.innerHTML += `<option value="${c.id}" data-parent="${c.parent_id}">${c.name}</option>`;
        });
        level2.disabled = false;
        document.getElementById('categoryIdFinal').value = val1;
    } else {
        level2.disabled = true;
        document.getElementById('categoryIdFinal').value = '';
    }
    updateCategoryPathDisplay();
}

function onCatLevel2Change() {
    const level2 = document.getElementById('catLevel2');
    const level3 = document.getElementById('catLevel3');
    const val2 = level2.value;
    
    level3.innerHTML = '<option value="">-- เลือกย่อยย่อย (ถ้ามี) --</option>';
    
    if (val2) {
        const filtered = categoriesLevel3.filter(c => c.parent_id == val2);
        filtered.forEach(c => {
            level3.innerHTML += `<option value="${c.id}" data-parent="${c.parent_id}">${c.name}</option>`;
        });
        level3.disabled = filtered.length === 0;
        document.getElementById('categoryIdFinal').value = val2;
    } else {
        level3.disabled = true;
        const val1 = document.getElementById('catLevel1').value;
        document.getElementById('categoryIdFinal').value = val1 || '';
    }
    updateCategoryPathDisplay();
}

function onCatLevel3Change() {
    const level3 = document.getElementById('catLevel3');
    const val3 = level3.value;
    if (val3) {
        document.getElementById('categoryIdFinal').value = val3;
    } else {
        const val2 = document.getElementById('catLevel2').value;
        document.getElementById('categoryIdFinal').value = val2 || document.getElementById('catLevel1').value || '';
    }
    updateCategoryPathDisplay();
}

function updateCategoryPathDisplay() {
    const level1 = document.getElementById('catLevel1');
    const level2 = document.getElementById('catLevel2');
    const level3 = document.getElementById('catLevel3');
    const pathDisplay = document.getElementById('categoryPathDisplay');
    const pathText = document.getElementById('categoryPathText');
    
    const parts = [];
    if (level1.value) parts.push(level1.options[level1.selectedIndex].text);
    if (level2.value) parts.push(level2.options[level2.selectedIndex].text);
    if (level3.value) parts.push(level3.options[level3.selectedIndex].text);
    
    if (parts.length > 0) {
        pathText.textContent = parts.join(' → ');
        pathDisplay.classList.remove('hidden');
    } else {
        pathDisplay.classList.add('hidden');
    }
}

$(document).ready(function () {

    $('#sellerSelect').select2({ width: '100%', placeholder: '-- ค้นหาผู้ขาย --' });
    $('#brandSelect').select2({ width: '100%' });

    new Tagify(document.querySelector('#keywordsInput'), { maxTags: 30 });

    $('#descEditor').summernote({
        height: 180, minHeight: 100, maxHeight: 350, focus: false, toolbar: [
            ['style', ['bold', 'italic', 'underline', 'clear']],
            ['para', ['ul', 'ol']],
            ['insert', ['link']],
            ['view', ['codeview']]
        ],
        callbacks: { onInit: function() { $(this).closest('.note-editor').addClass('rounded-3xl overflow-hidden border-none shadow-none'); } }
    });

    const updateCharCount = (input, counter, max) => {
        const len = input.value.length;
        counter.textContent = `${len}/${max}`;
        counter.classList.toggle('good', len > 0 && len <= max);
        counter.classList.toggle('bad', len > max);
    };
    const seoTitle = document.getElementById('seoTitle');
    const seoDesc  = document.getElementById('seoDesc');
    const titleCnt = document.getElementById('seoTitleCount');
    const descCnt  = document.getElementById('seoDescCount');
    seoTitle.addEventListener('input', () => updateCharCount(seoTitle, titleCnt, 60));
    seoDesc.addEventListener('input', () => updateCharCount(seoDesc, descCnt, 160));
    updateCharCount(seoTitle, titleCnt, 60);
    updateCharCount(seoDesc, descCnt, 160);
}); 

// ============================================================
//  IMAGE GALLERY
// ============================================================
let images = <?= json_encode($images_data) ?>;

const uploadArea = document.getElementById('uploadArea');
const fileInput  = document.getElementById('fileInput');

uploadArea.onclick = () => fileInput.click();
uploadArea.ondragover = e => { e.preventDefault(); uploadArea.classList.add('border-[#e60000]', 'bg-red-50/30'); };
uploadArea.ondragleave = () => uploadArea.classList.remove('border-[#e60000]', 'bg-red-50/30');
uploadArea.ondrop = e => { e.preventDefault(); uploadArea.classList.remove('border-[#e60000]', 'bg-red-50/30'); handleFiles(e.dataTransfer.files); };
fileInput.onchange = () => handleFiles(fileInput.files);

function handleFiles(files) {
    Array.from(files).forEach(file => {
        if (!file.type.startsWith('image/')) return;
        const reader = new FileReader();
        reader.onload = ev => {
            images.push({ url: ev.target.result, file, alt: '', isPrimary: images.length === 0 });
            renderGallery();
        };
        reader.readAsDataURL(file);
    });
}

function renderGallery() {
    const grid = document.getElementById('galleryGrid');
    if (images.length === 0) { grid.innerHTML = ''; return; }
    grid.innerHTML = images.map((img, i) => `
        <div class="gallery-item ${i === 0 ? 'is-primary' : ''}" draggable="true">
            <div class="img-wrapper">
                <img src="${img.url}" onerror="this.src='../../../assets/images/no-image.png'">
                ${i === 0 ? '<span class="primary-badge">ปก</span>' : ''}
                <div class="img-actions">
                    <button type="button" class="btn-icon star ${i === 0 ? 'active' : ''}" onclick="setPrimary(${i})"><span class="material-symbols-outlined text-xs">star</span></button>
                    <button type="button" class="btn-icon" onclick="removeImg(${i})"><span class="material-symbols-outlined text-xs">close</span></button>
                </div>
            </div>
        </div>
    `).join('');
}

window.removeImg   = (i) => { images.splice(i, 1); renderGallery(); };
window.setPrimary  = (i) => { images.forEach((x, j) => x.isPrimary = j === i); const p = images.splice(i, 1)[0]; images.unshift(p); renderGallery(); };

new Sortable(document.getElementById('galleryGrid'), {
    animation: 150,
    onEnd: (e) => { const item = images.splice(e.oldIndex, 1)[0]; images.splice(e.newIndex, 0, item); renderGallery(); }
});

renderGallery();

// ============================================================
//  QC CHECKLIST IMAGES
// ============================================================
let checklistImages = <?= json_encode($checklist_images_data) ?>;

const checklistDropZone = document.getElementById('qcChecklistDropZone');
const checklistInput = document.getElementById('qcChecklistInput');
const checklistGallery = document.getElementById('qcChecklistGallery');

checklistDropZone.onclick = () => checklistInput.click();
checklistDropZone.ondragover = e => { e.preventDefault(); checklistDropZone.classList.add('border-[#e60000]', 'bg-red-50'); };
checklistDropZone.ondragleave = () => { checklistDropZone.classList.remove('border-[#e60000]', 'bg-red-50'); };
checklistDropZone.ondrop = e => { e.preventDefault(); checklistDropZone.classList.remove('border-[#e60000]', 'bg-red-50'); handleChecklistFiles(e.dataTransfer.files); };
checklistInput.onchange = () => handleChecklistFiles(checklistInput.files);

async function compressImage(file, maxWidth = 1920, quality = 0.85) {
    return new Promise((resolve) => {
        const reader = new FileReader();
        reader.onload = (e) => {
            const img = new Image();
            img.onload = () => {
                const canvas = document.createElement('canvas');
                let width = img.width;
                let height = img.height;
                if (width > maxWidth) { height = (height * maxWidth) / width; width = maxWidth; }
                canvas.width = width; canvas.height = height;
                const ctx = canvas.getContext('2d'); ctx.drawImage(img, 0, 0, width, height);
                canvas.toBlob((blob) => { resolve(new File([blob], file.name, { type: 'image/jpeg', lastModified: Date.now() })); }, 'image/jpeg', quality);
            };
            img.src = e.target.result;
        };
        reader.readAsDataURL(file);
    });
}

async function handleChecklistFiles(files) {
    const fileArray = Array.from(files);
    for (let file of fileArray) {
        if (!file.type.startsWith('image/')) continue;
        const compressedFile = await compressImage(file);
        const reader = new FileReader();
        reader.onload = (ev) => {
            checklistImages.push({ url: ev.target.result, file: compressedFile });
            renderChecklistGallery();
        };
        reader.readAsDataURL(compressedFile);
    }
}

function renderChecklistGallery() {
    if (checklistImages.length === 0) { checklistGallery.classList.add('hidden'); return; }
    checklistGallery.classList.remove('hidden');
    checklistGallery.innerHTML = checklistImages.map((img, i) => {
        return `
        <div class="gallery-item">
            <div class="img-wrapper">
                <img src="${img.url}" onerror="this.src='../../../assets/images/no-image.png'">
                <div class="img-actions">
                    <button type="button" class="btn-icon" onclick="removeChecklistImg(${i})">
                        <span class="material-symbols-outlined text-xs">close</span>
                    </button>
                </div>
            </div>
        </div>
        `;
    }).join('');
}

window.removeChecklistImg = (i) => { checklistImages.splice(i, 1); renderChecklistGallery(); };
renderChecklistGallery();

// ============================================================
//  CHAT SYSTEM
// ============================================================
<?php if($is_edit): ?>
const chatInput = document.getElementById('chat-input');
const chatBtn   = document.getElementById('chat-submit-btn');
const msgBox    = document.getElementById('messages-container');
let lastMsgCount = 0;

function loadMessages() {
    fetch(`api.php?action=get_messages&qc_id=${CURRENT_QC_ID}`)
        .then(r => r.json())
        .then(res => {
            if (!res.success) return;
            if (res.data.length === lastMsgCount) return;
            lastMsgCount = res.data.length;

            if (res.data.length === 0) {
                msgBox.innerHTML = `<div class="h-full flex flex-col items-center justify-center text-gray-300">
                    <span class="material-symbols-outlined text-4xl mb-2">chat_bubble_outline</span>
                    <p class="text-sm">ยังไม่มีข้อความ</p>
                </div>`;
                return;
            }

            msgBox.innerHTML = res.data.map(msg => {
                const isAdmin = msg.sender_type === 'admin';
                const time = new Date(msg.created_at).toLocaleTimeString('th-TH', {hour:'2-digit', minute:'2-digit'});
                return `
                <div class="flex w-full ${isAdmin ? 'justify-end' : 'justify-start'} animate-fade-in-up">
                    <div class="max-w-[85%] flex flex-col ${isAdmin ? 'items-end' : 'items-start'}">
                        <div class="px-4 py-2.5 text-sm ${isAdmin ? 'bg-[#e60000] text-white rounded-2xl rounded-tr-sm' : 'bg-white border border-gray-200 text-gray-800 rounded-2xl rounded-tl-sm shadow-xs'}">
                            ${msg.message.replace(/\n/g,'<br>')}
                        </div>
                        <span class="text-[10px] text-gray-400 mt-1 px-1">${time} • ${msg.sender_name || (isAdmin ? 'Admin' : 'ผู้ฝาก')}</span>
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
    fd.append('qc_id', CURRENT_QC_ID);
    fd.append('message', msg);

    fetch('api.php', { method: 'POST', body: fd })
        .then(r => r.json())
        .then(d => {
            chatInput.disabled = false;
            chatInput.focus();
            if (d.success) { lastMsgCount = 0; loadMessages(); }
            else alert('ส่งไม่สำเร็จ');
        });
}

chatBtn.addEventListener('click', sendMessage);
chatInput.addEventListener('keypress', e => { if (e.key === 'Enter') sendMessage(); });
loadMessages();
setInterval(loadMessages, 3000);
<?php endif; ?>

// ============================================================
//  SAVE QC
// ============================================================
document.getElementById('btnSave').addEventListener('click', function () {
    const btn = this;
    if (!$('input[name="name"]').val() || !$('input[name="price"]').val() || !$('#sellerSelect').val()) {
        showToast('กรุณากรอกชื่อสินค้า, ราคา และผู้ขาย', 'error', 'text-red-400');
        return;
    }

    btn.disabled = true;
    btn.innerHTML = '<span class="material-symbols-outlined text-base animate-spin">sync</span> กำลังบันทึก...';

    const fd = new FormData(document.getElementById('qcForm'));

    const selectedModels = Array.from(document.querySelectorAll('.model-checkbox:checked')).map(cb => cb.value);
    const otherModel = document.getElementById('modelOtherInput').value.trim();
    if(otherModel) selectedModels.push(otherModel);
    
    const modelsFormatted = selectedModels.map(m => ({ value: m }));
    fd.set('compatible_models', JSON.stringify(modelsFormatted));

    const existingImgs = images.filter(x => !x.file).map(x => ({ path: x.dbPath, alt: x.alt }));
    fd.append('existing_images_data', JSON.stringify(existingImgs));
    images.forEach(x => { 
        if (x.file) { fd.append('new_images[]', x.file); fd.append('new_images_alt[]', x.alt); } 
    });

    const existingChecklistImgs = checklistImages.filter(x => !x.file).map(x => ({ path: x.dbPath }));
    fd.append('existing_checklist_images', JSON.stringify(existingChecklistImgs));
    checklistImages.forEach(x => {
        if (x.file) { fd.append('new_checklist_images[]', x.file); }
    });

    fetch('api.php?action=save', { method: 'POST', body: fd })
        .then(r => r.json())
        .then(d => {
            if (d.success) {
                window.savedItemId = d.id;
                document.getElementById('saveSuccessModal').classList.remove('hidden');
                btn.disabled = false;
                btn.innerHTML = '<span class="material-symbols-outlined text-base">save</span> บันทึก';
            } else {
                showToast('Error: ' + d.message, 'error', 'text-red-400');
                btn.disabled = false;
                btn.innerHTML = '<span class="material-symbols-outlined text-base">save</span> บันทึก';
            }
        });
});

function continueEditing() {
    document.getElementById('saveSuccessModal').classList.add('hidden');
    if (window.savedItemId && !CURRENT_QC_ID) {
        window.location.href = 'form.php?id=' + window.savedItemId;
    }
}

function goToList() {
    window.location.href = 'index.php';
}

// ============================================================
//  APPROVE / REJECT
// ============================================================
<?php if($is_edit): ?>
document.getElementById('btnApprove')?.addEventListener('click', function() {
    if (!confirm('ยืนยันอนุมัติ QC และสร้างสินค้าใหม่?')) return;
    
    const btn = this;
    btn.disabled = true;
    btn.innerHTML = '<span class="material-symbols-outlined text-base animate-spin">sync</span>';
    
    const fd = new FormData();
    fd.append('action', 'approve');
    fd.append('id', CURRENT_QC_ID);
    
    fetch('api.php', { method: 'POST', body: fd })
        .then(r => r.json())
        .then(d => {
            if (d.success) {
                showToast('✅ อนุมัติ QC และสร้างสินค้า #' + d.product_id + ' แล้ว!', 'check_circle', 'text-green-400');
                setTimeout(() => window.location.reload(), 1500);
            } else {
                showToast('Error: ' + d.message, 'error', 'text-red-400');
                btn.disabled = false;
                btn.innerHTML = '<span class="material-symbols-outlined text-base">check_circle</span> ผ่าน QC';
            }
        });
});

document.getElementById('btnReject')?.addEventListener('click', function() {
    document.getElementById('rejectModal').classList.remove('hidden');
});

function closeRejectModal() {
    document.getElementById('rejectModal').classList.add('hidden');
}

function confirmReject() {
    const reason = document.getElementById('rejectReason').value.trim();
    if (!reason) {
        alert('กรุณาระบุเหตุผล');
        return;
    }
    closeRejectModal();
    
    const fd = new FormData();
    fd.append('action', 'reject');
    fd.append('id', CURRENT_QC_ID);
    fd.append('reason', reason);
    
    fetch('api.php', { method: 'POST', body: fd })
        .then(r => r.json())
        .then(d => {
            if (d.success) {
                showToast('❌ ปฏิเสธ QC แล้ว', 'cancel', 'text-red-400');
                setTimeout(() => window.location.reload(), 1500);
            } else {
                showToast('Error: ' + d.message, 'error', 'text-red-400');
            }
        });
}

document.getElementById('rejectModal')?.addEventListener('click', function(e) {
    if (e.target === this) closeRejectModal();
});
<?php endif; ?>

// ============================================================
//  Toast
// ============================================================
function showToast(text, icon = 'check_circle', iconClass = 'text-green-400') {
    const el = document.getElementById('toast');
    document.getElementById('toastText').textContent = text;
    const ico = document.getElementById('toastIcon');
    ico.textContent = icon;
    ico.className = 'material-symbols-outlined ' + iconClass;
    el.classList.remove('hidden');
    clearTimeout(window._tt);
    window._tt = setTimeout(() => el.classList.add('hidden'), 3000);
}
</script>