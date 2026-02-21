<?php
// admin/modules/banners/form.php
session_start();
require_once '../../../config/database.php';
require_once '../../includes/header.php';
if (!isset($_SESSION['admin_logged_in'])) { header("Location: ../../login.php"); exit(); }

$id = $_GET['id'] ?? '';
$data = ['title' => '', 'subtitle' => '', 'link_url' => '', 'sort_order' => 0, 'status' => 'active', 'image_path' => '', 'styles' => null];
$page_title = "เพิ่มแบนเนอร์ใหม่";

if ($id) {
    $stmt = $pdo->prepare("SELECT * FROM banners WHERE id = ?");
    $stmt->execute([$id]);
    $data = $stmt->fetch(PDO::FETCH_ASSOC);
    $page_title = "แก้ไขแบนเนอร์";
}

// Default styles
$default_styles = [
    'title' => [
        'fontSize' => 36, 'fontWeight' => 700, 'italic' => false, 'underline' => false,
        'color' => '#ffffff', 'shadowEnabled' => false, 'shadowColor' => '#000000',
        'shadowX' => 2, 'shadowY' => 2, 'shadowBlur' => 4
    ],
    'subtitle' => [
        'fontSize' => 18, 'fontWeight' => 400, 'italic' => false, 'underline' => false,
        'color' => '#ffffff', 'shadowEnabled' => false, 'shadowColor' => '#000000',
        'shadowX' => 1, 'shadowY' => 1, 'shadowBlur' => 2
    ]
];

$styles = $data['styles'] ? json_decode($data['styles'], true) : $default_styles;
// Merge defaults for missing keys
$styles['title'] = array_merge($default_styles['title'], $styles['title'] ?? []);
$styles['subtitle'] = array_merge($default_styles['subtitle'], $styles['subtitle'] ?? []);
$styles_json = json_encode($styles);
?>

<style>
    .style-panel { transition: all 0.3s ease; }
    .style-btn { @apply w-9 h-9 rounded-xl flex items-center justify-center transition-all border-2 border-transparent cursor-pointer; }
    .style-btn:hover { @apply bg-gray-200; }
    .style-btn.active { @apply bg-blue-100 border-blue-400 text-blue-600; }
    .range-track { @apply w-full h-2 bg-gray-200 rounded-full appearance-none cursor-pointer; }
    .range-track::-webkit-slider-thumb { @apply appearance-none w-5 h-5 bg-[#e60000] rounded-full shadow-md cursor-pointer; }
    .range-track::-moz-range-thumb { @apply w-5 h-5 bg-[#e60000] rounded-full shadow-md cursor-pointer border-0; }
    .color-input { @apply w-9 h-9 rounded-xl border-2 border-gray-200 cursor-pointer overflow-hidden p-0; }
    .color-input::-webkit-color-swatch-wrapper { padding: 0; }
    .color-input::-webkit-color-swatch { border: none; border-radius: 10px; }
    .preview-overlay { position: absolute; bottom: 0; left: 0; right: 0; padding: 24px 32px; pointer-events: none; }
    .tab-btn { @apply px-4 py-2 text-xs font-bold rounded-full transition-all cursor-pointer; }
    .tab-btn.active { @apply bg-[#e60000] text-white shadow-lg shadow-red-300/40; }
    .tab-btn:not(.active) { @apply bg-gray-100 text-gray-500 hover:bg-gray-200; }
</style>

<div class="p-6 bg-[#f8fafc] min-h-screen flex justify-center">
    <div class="w-full max-w-3xl">
        <!-- Header -->
        <div class="flex items-center gap-4 mb-6">
            <a href="index.php" class="w-10 h-10 rounded-full bg-white shadow-sm flex items-center justify-center text-gray-500 hover:bg-gray-50 transition-all">
                <span class="material-symbols-outlined">arrow_back</span>
            </a>
            <h1 class="text-2xl font-black text-gray-800 tracking-tight"><?php echo $page_title; ?></h1>
        </div>

        <form id="formData" onsubmit="saveData(event)" enctype="multipart/form-data">
            <input type="hidden" name="id" value="<?php echo $id; ?>">
            <input type="hidden" name="styles" id="stylesInput" value='<?php echo htmlspecialchars($styles_json); ?>'>

            <!-- ==================== PREVIEW ==================== -->
            <div class="bg-white p-6 rounded-[24px] shadow-[0_4px_20px_rgba(0,0,0,0.03)] mb-6">
                <label class="block text-xs font-bold text-gray-400 uppercase tracking-wider mb-3 ml-1">👁️ ตัวอย่างแบนเนอร์ (Preview)</label>
                <div id="bannerPreview" class="relative w-full rounded-2xl overflow-hidden bg-gradient-to-br from-gray-700 to-gray-900" style="min-height:200px;">
                    <img id="previewImg" src="<?php echo $data['image_path'] ? '../../../'.$data['image_path'] : ''; ?>" 
                         class="<?php echo $data['image_path'] ? 'w-full h-full object-cover absolute inset-0' : 'hidden'; ?>">
                    <div class="preview-overlay bg-gradient-to-t from-black/50 to-transparent">
                        <div id="previewTitle" class="leading-tight"></div>
                        <div id="previewSubtitle" class="mt-1 leading-tight"></div>
                    </div>
                </div>
            </div>

            <!-- ==================== BASIC INFO ==================== -->
            <div class="bg-white p-8 rounded-[24px] shadow-[0_4px_20px_rgba(0,0,0,0.03)] mb-6">
                <h2 class="text-sm font-black text-gray-700 uppercase tracking-wider mb-6 flex items-center gap-2">
                    <span class="material-symbols-outlined text-[#e60000]">edit_note</span> ข้อมูลแบนเนอร์
                </h2>
                <div class="space-y-5">
                    <div>
                        <label class="block text-xs font-bold text-gray-400 uppercase tracking-wider mb-2 ml-4">ข้อความหลัก (Title)</label>
                        <input type="text" name="title" id="inputTitle" value="<?php echo htmlspecialchars($data['title']); ?>"
                               class="w-full bg-gray-100 border-none rounded-full px-6 py-3 text-sm font-medium text-gray-700 focus:ring-2 focus:ring-[#e60000] focus:bg-white outline-none transition-all"
                               placeholder="เช่น โปรโมชั่นสุดพิเศษ!" oninput="updatePreview()">
                    </div>
                    <div>
                        <label class="block text-xs font-bold text-gray-400 uppercase tracking-wider mb-2 ml-4">ข้อความรอง (Subtitle)</label>
                        <input type="text" name="subtitle" id="inputSubtitle" value="<?php echo htmlspecialchars($data['subtitle'] ?? ''); ?>"
                               class="w-full bg-gray-100 border-none rounded-full px-6 py-3 text-sm font-medium text-gray-700 focus:ring-2 focus:ring-[#e60000] focus:bg-white outline-none transition-all"
                               placeholder="เช่น ลดสูงสุด 50% เฉพาะเดือนนี้" oninput="updatePreview()">
                    </div>
                    <div>
                        <label class="block text-xs font-bold text-gray-400 uppercase tracking-wider mb-2 ml-4">ลิ้งค์ปลายทาง (URL)</label>
                        <input type="text" name="link_url" value="<?php echo htmlspecialchars($data['link_url']); ?>"
                               class="w-full bg-gray-100 border-none rounded-full px-6 py-3 text-sm font-medium text-gray-700 focus:ring-2 focus:ring-[#e60000] focus:bg-white outline-none transition-all"
                               placeholder="https://gp.parts/promotion/xyz">
                    </div>
                    <div class="grid grid-cols-2 gap-6">
                        <div>
                            <label class="block text-xs font-bold text-gray-400 uppercase tracking-wider mb-2 ml-4">ลำดับการแสดง</label>
                            <input type="number" name="sort_order" value="<?php echo $data['sort_order']; ?>"
                                   class="w-full bg-gray-100 border-none rounded-full px-6 py-3 text-sm font-medium text-gray-700 focus:ring-2 focus:ring-[#e60000] focus:bg-white outline-none transition-all">
                        </div>
                        <div>
                            <label class="block text-xs font-bold text-gray-400 uppercase tracking-wider mb-2 ml-4">สถานะ</label>
                            <div class="relative">
                                <select name="status" class="w-full bg-gray-100 border-none rounded-full px-6 py-3 text-sm font-medium text-gray-700 focus:ring-2 focus:ring-[#e60000] focus:bg-white outline-none appearance-none cursor-pointer">
                                    <option value="active" <?php echo $data['status']=='active'?'selected':''; ?>>Active (แสดง)</option>
                                    <option value="hidden" <?php echo $data['status']=='hidden'?'selected':''; ?>>Hidden (ซ่อน)</option>
                                </select>
                                <span class="material-symbols-outlined absolute right-4 top-3 text-gray-400 pointer-events-none">expand_more</span>
                            </div>
                        </div>
                    </div>
                </div>
            </div>

            <!-- ==================== IMAGE UPLOAD ==================== -->
            <div class="bg-white p-8 rounded-[24px] shadow-[0_4px_20px_rgba(0,0,0,0.03)] mb-6">
                <h2 class="text-sm font-black text-gray-700 uppercase tracking-wider mb-6 flex items-center gap-2">
                    <span class="material-symbols-outlined text-[#e60000]">image</span> รูปภาพแบนเนอร์
                </h2>
                <div class="flex flex-col items-center justify-center w-full h-48 bg-gray-50 border-2 border-dashed border-gray-200 rounded-3xl relative overflow-hidden group hover:border-[#e60000] transition-colors">
                    <img id="uploadPreview" src="<?php echo $data['image_path'] ? '../../../'.$data['image_path'] : ''; ?>" 
                         class="<?php echo $data['image_path'] ? 'w-full h-full object-cover' : 'hidden'; ?> absolute inset-0">
                    <div class="relative z-10 flex flex-col items-center pointer-events-none group-hover:opacity-100 transition-opacity <?php echo $data['image_path'] ? 'opacity-0 bg-white/80 p-4 rounded-xl backdrop-blur-sm' : ''; ?>">
                        <span class="material-symbols-outlined text-4xl text-gray-300 group-hover:text-[#e60000]">cloud_upload</span>
                        <p class="text-xs text-gray-400 mt-2">คลิกเพื่ออัปโหลด (แนะนำ 1200×400)</p>
                    </div>
                    <input type="file" name="image" class="absolute inset-0 w-full h-full opacity-0 cursor-pointer" 
                           accept="image/*" onchange="handleImageUpload(this)">
                </div>
            </div>

            <!-- ==================== TEXT STYLING ==================== -->
            <div class="bg-white p-8 rounded-[24px] shadow-[0_4px_20px_rgba(0,0,0,0.03)] mb-6">
                <h2 class="text-sm font-black text-gray-700 uppercase tracking-wider mb-6 flex items-center gap-2">
                    <span class="material-symbols-outlined text-[#e60000]">format_paint</span> ปรับแต่งตัวอักษร
                </h2>

                <!-- Tabs -->
                <div class="flex gap-2 mb-6">
                    <button type="button" class="tab-btn active" onclick="switchTab('title', this)">🔤 Title</button>
                    <button type="button" class="tab-btn" onclick="switchTab('subtitle', this)">🔡 Subtitle</button>
                </div>

                <!-- Title Style Panel -->
                <div id="panel-title" class="style-panel">
                    <!-- Font Size -->
                    <div class="mb-5">
                        <div class="flex items-center justify-between mb-2 ml-1">
                            <label class="text-xs font-bold text-gray-400 uppercase tracking-wider">ขนาดตัวอักษร</label>
                            <span id="title-fontSize-val" class="text-xs font-bold text-[#e60000] bg-red-50 px-2 py-0.5 rounded-full"><?php echo $styles['title']['fontSize']; ?>px</span>
                        </div>
                        <input type="range" id="title-fontSize" min="12" max="72" value="<?php echo $styles['title']['fontSize']; ?>" 
                               class="range-track" oninput="updateStyle('title','fontSize',this.value)">
                    </div>

                    <!-- Font Weight -->
                    <div class="mb-5">
                        <div class="flex items-center justify-between mb-2 ml-1">
                            <label class="text-xs font-bold text-gray-400 uppercase tracking-wider">ความหนาตัวอักษร</label>
                            <span id="title-fontWeight-val" class="text-xs font-bold text-[#e60000] bg-red-50 px-2 py-0.5 rounded-full"><?php echo $styles['title']['fontWeight']; ?></span>
                        </div>
                        <input type="range" id="title-fontWeight" min="100" max="900" step="100" value="<?php echo $styles['title']['fontWeight']; ?>" 
                               class="range-track" oninput="updateStyle('title','fontWeight',this.value)">
                        <div class="flex justify-between text-[10px] text-gray-300 mt-1 px-1">
                            <span>Thin</span><span>Light</span><span>Regular</span><span>Medium</span><span>Semi</span><span>Bold</span><span>Extra</span><span>Heavy</span><span>Black</span>
                        </div>
                    </div>

                    <!-- Toggle Buttons -->
                    <div class="flex gap-2 mb-5">
                        <button type="button" id="title-italic-btn" class="style-btn <?php echo $styles['title']['italic']?'active':''; ?>" 
                                onclick="toggleStyle('title','italic')" title="ตัวเอียง">
                            <span class="material-symbols-outlined text-lg">format_italic</span>
                        </button>
                        <button type="button" id="title-underline-btn" class="style-btn <?php echo $styles['title']['underline']?'active':''; ?>" 
                                onclick="toggleStyle('title','underline')" title="ขีดเส้นใต้">
                            <span class="material-symbols-outlined text-lg">format_underlined</span>
                        </button>
                        <div class="w-px bg-gray-200 mx-1"></div>
                        <div class="flex items-center gap-2">
                            <label class="text-xs text-gray-400 font-bold">สี</label>
                            <input type="color" id="title-color" value="<?php echo $styles['title']['color']; ?>" 
                                   class="color-input" onchange="updateStyle('title','color',this.value)">
                        </div>
                    </div>

                    <!-- Shadow -->
                    <div class="bg-gray-50 rounded-2xl p-4">
                        <div class="flex items-center justify-between mb-3">
                            <label class="text-xs font-bold text-gray-400 uppercase tracking-wider flex items-center gap-1">
                                <span class="material-symbols-outlined text-sm">shadow</span> เงาตัวอักษร (Text Shadow)
                            </label>
                            <label class="relative inline-flex items-center cursor-pointer">
                                <input type="checkbox" id="title-shadowEnabled" class="sr-only peer" 
                                       <?php echo $styles['title']['shadowEnabled']?'checked':''; ?>
                                       onchange="toggleShadow('title')">
                                <div class="w-9 h-5 bg-gray-300 peer-checked:bg-[#e60000] rounded-full transition-all
                                            after:content-[''] after:absolute after:top-0.5 after:left-0.5 after:bg-white after:rounded-full after:h-4 after:w-4 after:transition-all peer-checked:after:translate-x-4"></div>
                            </label>
                        </div>
                        <div id="title-shadow-controls" class="space-y-3 <?php echo $styles['title']['shadowEnabled']?'':'hidden'; ?>">
                            <div class="flex items-center gap-3">
                                <label class="text-xs text-gray-400 w-20">สีเงา</label>
                                <input type="color" id="title-shadowColor" value="<?php echo $styles['title']['shadowColor']; ?>" 
                                       class="color-input" onchange="updateStyle('title','shadowColor',this.value)">
                            </div>
                            <div class="grid grid-cols-3 gap-3">
                                <div>
                                    <label class="text-[10px] text-gray-400 block mb-1">แนวนอน (X)</label>
                                    <input type="range" id="title-shadowX" min="-10" max="10" value="<?php echo $styles['title']['shadowX']; ?>"
                                           class="range-track w-full" oninput="updateStyle('title','shadowX',this.value)">
                                    <div class="text-center text-[10px] text-gray-400" id="title-shadowX-val"><?php echo $styles['title']['shadowX']; ?>px</div>
                                </div>
                                <div>
                                    <label class="text-[10px] text-gray-400 block mb-1">แนวตั้ง (Y)</label>
                                    <input type="range" id="title-shadowY" min="-10" max="10" value="<?php echo $styles['title']['shadowY']; ?>"
                                           class="range-track w-full" oninput="updateStyle('title','shadowY',this.value)">
                                    <div class="text-center text-[10px] text-gray-400" id="title-shadowY-val"><?php echo $styles['title']['shadowY']; ?>px</div>
                                </div>
                                <div>
                                    <label class="text-[10px] text-gray-400 block mb-1">ความเบลอ</label>
                                    <input type="range" id="title-shadowBlur" min="0" max="20" value="<?php echo $styles['title']['shadowBlur']; ?>"
                                           class="range-track w-full" oninput="updateStyle('title','shadowBlur',this.value)">
                                    <div class="text-center text-[10px] text-gray-400" id="title-shadowBlur-val"><?php echo $styles['title']['shadowBlur']; ?>px</div>
                                </div>
                            </div>
                        </div>
                    </div>
                </div>

                <!-- Subtitle Style Panel (hidden by default) -->
                <div id="panel-subtitle" class="style-panel hidden">
                    <!-- Font Size -->
                    <div class="mb-5">
                        <div class="flex items-center justify-between mb-2 ml-1">
                            <label class="text-xs font-bold text-gray-400 uppercase tracking-wider">ขนาดตัวอักษร</label>
                            <span id="subtitle-fontSize-val" class="text-xs font-bold text-[#e60000] bg-red-50 px-2 py-0.5 rounded-full"><?php echo $styles['subtitle']['fontSize']; ?>px</span>
                        </div>
                        <input type="range" id="subtitle-fontSize" min="10" max="48" value="<?php echo $styles['subtitle']['fontSize']; ?>" 
                               class="range-track" oninput="updateStyle('subtitle','fontSize',this.value)">
                    </div>

                    <!-- Font Weight -->
                    <div class="mb-5">
                        <div class="flex items-center justify-between mb-2 ml-1">
                            <label class="text-xs font-bold text-gray-400 uppercase tracking-wider">ความหนาตัวอักษร</label>
                            <span id="subtitle-fontWeight-val" class="text-xs font-bold text-[#e60000] bg-red-50 px-2 py-0.5 rounded-full"><?php echo $styles['subtitle']['fontWeight']; ?></span>
                        </div>
                        <input type="range" id="subtitle-fontWeight" min="100" max="900" step="100" value="<?php echo $styles['subtitle']['fontWeight']; ?>" 
                               class="range-track" oninput="updateStyle('subtitle','fontWeight',this.value)">
                        <div class="flex justify-between text-[10px] text-gray-300 mt-1 px-1">
                            <span>Thin</span><span>Light</span><span>Regular</span><span>Medium</span><span>Semi</span><span>Bold</span><span>Extra</span><span>Heavy</span><span>Black</span>
                        </div>
                    </div>

                    <!-- Toggle Buttons -->
                    <div class="flex gap-2 mb-5">
                        <button type="button" id="subtitle-italic-btn" class="style-btn <?php echo $styles['subtitle']['italic']?'active':''; ?>" 
                                onclick="toggleStyle('subtitle','italic')" title="ตัวเอียง">
                            <span class="material-symbols-outlined text-lg">format_italic</span>
                        </button>
                        <button type="button" id="subtitle-underline-btn" class="style-btn <?php echo $styles['subtitle']['underline']?'active':''; ?>" 
                                onclick="toggleStyle('subtitle','underline')" title="ขีดเส้นใต้">
                            <span class="material-symbols-outlined text-lg">format_underlined</span>
                        </button>
                        <div class="w-px bg-gray-200 mx-1"></div>
                        <div class="flex items-center gap-2">
                            <label class="text-xs text-gray-400 font-bold">สี</label>
                            <input type="color" id="subtitle-color" value="<?php echo $styles['subtitle']['color']; ?>" 
                                   class="color-input" onchange="updateStyle('subtitle','color',this.value)">
                        </div>
                    </div>

                    <!-- Shadow -->
                    <div class="bg-gray-50 rounded-2xl p-4">
                        <div class="flex items-center justify-between mb-3">
                            <label class="text-xs font-bold text-gray-400 uppercase tracking-wider flex items-center gap-1">
                                <span class="material-symbols-outlined text-sm">shadow</span> เงาตัวอักษร (Text Shadow)
                            </label>
                            <label class="relative inline-flex items-center cursor-pointer">
                                <input type="checkbox" id="subtitle-shadowEnabled" class="sr-only peer" 
                                       <?php echo $styles['subtitle']['shadowEnabled']?'checked':''; ?>
                                       onchange="toggleShadow('subtitle')">
                                <div class="w-9 h-5 bg-gray-300 peer-checked:bg-[#e60000] rounded-full transition-all
                                            after:content-[''] after:absolute after:top-0.5 after:left-0.5 after:bg-white after:rounded-full after:h-4 after:w-4 after:transition-all peer-checked:after:translate-x-4"></div>
                            </label>
                        </div>
                        <div id="subtitle-shadow-controls" class="space-y-3 <?php echo $styles['subtitle']['shadowEnabled']?'':'hidden'; ?>">
                            <div class="flex items-center gap-3">
                                <label class="text-xs text-gray-400 w-20">สีเงา</label>
                                <input type="color" id="subtitle-shadowColor" value="<?php echo $styles['subtitle']['shadowColor']; ?>" 
                                       class="color-input" onchange="updateStyle('subtitle','shadowColor',this.value)">
                            </div>
                            <div class="grid grid-cols-3 gap-3">
                                <div>
                                    <label class="text-[10px] text-gray-400 block mb-1">แนวนอน (X)</label>
                                    <input type="range" id="subtitle-shadowX" min="-10" max="10" value="<?php echo $styles['subtitle']['shadowX']; ?>"
                                           class="range-track w-full" oninput="updateStyle('subtitle','shadowX',this.value)">
                                    <div class="text-center text-[10px] text-gray-400" id="subtitle-shadowX-val"><?php echo $styles['subtitle']['shadowX']; ?>px</div>
                                </div>
                                <div>
                                    <label class="text-[10px] text-gray-400 block mb-1">แนวตั้ง (Y)</label>
                                    <input type="range" id="subtitle-shadowY" min="-10" max="10" value="<?php echo $styles['subtitle']['shadowY']; ?>"
                                           class="range-track w-full" oninput="updateStyle('subtitle','shadowY',this.value)">
                                    <div class="text-center text-[10px] text-gray-400" id="subtitle-shadowY-val"><?php echo $styles['subtitle']['shadowY']; ?>px</div>
                                </div>
                                <div>
                                    <label class="text-[10px] text-gray-400 block mb-1">ความเบลอ</label>
                                    <input type="range" id="subtitle-shadowBlur" min="0" max="20" value="<?php echo $styles['subtitle']['shadowBlur']; ?>"
                                           class="range-track w-full" oninput="updateStyle('subtitle','shadowBlur',this.value)">
                                    <div class="text-center text-[10px] text-gray-400" id="subtitle-shadowBlur-val"><?php echo $styles['subtitle']['shadowBlur']; ?>px</div>
                                </div>
                            </div>
                        </div>
                    </div>
                </div>


            </div>

            <!-- ==================== SUBMIT ==================== -->
            <div class="bg-white p-6 rounded-[24px] shadow-[0_4px_20px_rgba(0,0,0,0.03)] flex justify-end gap-3">
                <a href="index.php" class="px-6 py-3 rounded-full text-sm font-bold text-gray-500 bg-gray-100 hover:bg-gray-200 transition-all">ยกเลิก</a>
                <button type="submit" class="px-8 py-3 rounded-full text-sm font-bold text-white bg-[#e60000] hover:bg-[#cc0000] shadow-lg shadow-red-500/30 transition-all transform hover:-translate-y-0.5">
                    <span class="material-symbols-outlined text-sm align-middle mr-1">save</span> บันทึกข้อมูล
                </button>
            </div>
        </form>
    </div>
</div>

<script>
// ===== State =====
let styles = <?php echo $styles_json; ?>;

// ===== Tab Switching =====
function switchTab(tab, btn) {
    document.querySelectorAll('.tab-btn').forEach(b => b.classList.remove('active'));
    btn.classList.add('active');
    document.getElementById('panel-title').classList.toggle('hidden', tab !== 'title');
    document.getElementById('panel-subtitle').classList.toggle('hidden', tab !== 'subtitle');
}

// ===== Style Updates =====
function updateStyle(target, prop, value) {
    // Numeric values
    if (['fontSize','fontWeight','shadowX','shadowY','shadowBlur'].includes(prop)) {
        value = parseInt(value);
    }
    styles[target][prop] = value;

    // Update display labels
    const valEl = document.getElementById(`${target}-${prop}-val`);
    if (valEl) {
        valEl.textContent = ['fontSize','shadowX','shadowY','shadowBlur'].includes(prop) ? value + 'px' : value;
    }

    syncAndPreview();
}

function toggleStyle(target, prop) {
    styles[target][prop] = !styles[target][prop];
    document.getElementById(`${target}-${prop}-btn`).classList.toggle('active');
    syncAndPreview();
}

function toggleShadow(target) {
    styles[target].shadowEnabled = document.getElementById(`${target}-shadowEnabled`).checked;
    document.getElementById(`${target}-shadow-controls`).classList.toggle('hidden', !styles[target].shadowEnabled);
    syncAndPreview();
}

// ===== Sync JSON to hidden input & update preview =====
function syncAndPreview() {
    document.getElementById('stylesInput').value = JSON.stringify(styles);
    updatePreview();
}

// ===== Live Preview =====
function updatePreview() {
    const titleText = document.getElementById('inputTitle').value || 'ข้อความหลัก';
    const subtitleText = document.getElementById('inputSubtitle').value || '';

    const titleEl = document.getElementById('previewTitle');
    const subtitleEl = document.getElementById('previewSubtitle');

    titleEl.textContent = titleText;
    applyStyleToElement(titleEl, styles.title);

    if (subtitleText) {
        subtitleEl.textContent = subtitleText;
        subtitleEl.classList.remove('hidden');
        applyStyleToElement(subtitleEl, styles.subtitle);
    } else {
        subtitleEl.classList.add('hidden');
    }
}

function applyStyleToElement(el, s) {
    el.style.fontSize = s.fontSize + 'px';
    el.style.fontWeight = s.fontWeight;
    el.style.fontStyle = s.italic ? 'italic' : 'normal';
    el.style.textDecoration = s.underline ? 'underline' : 'none';
    el.style.color = s.color;

    if (s.shadowEnabled) {
        el.style.textShadow = `${s.shadowX}px ${s.shadowY}px ${s.shadowBlur}px ${s.shadowColor}`;
    } else {
        el.style.textShadow = 'none';
    }
}

// ===== Image Upload + Preview =====
function handleImageUpload(input) {
    if (input.files && input.files[0]) {
        var reader = new FileReader();
        reader.onload = function(e) {
            // Upload area preview
            const uploadPreview = document.getElementById('uploadPreview');
            uploadPreview.src = e.target.result;
            uploadPreview.classList.remove('hidden');
            uploadPreview.classList.add('w-full', 'h-full', 'object-cover');

            // Banner preview
            const previewImg = document.getElementById('previewImg');
            previewImg.src = e.target.result;
            previewImg.classList.remove('hidden');
            previewImg.classList.add('w-full', 'h-full', 'object-cover', 'absolute', 'inset-0');
        }
        reader.readAsDataURL(input.files[0]);
    }
}

// ===== Presets =====
function applyPreset(name) {
    const presets = {
        clean: {
            title:    { fontSize:36, fontWeight:600, italic:false, underline:false, color:'#ffffff', shadowEnabled:false, shadowColor:'#000000', shadowX:0, shadowY:0, shadowBlur:0 },
            subtitle: { fontSize:16, fontWeight:400, italic:false, underline:false, color:'#e0e0e0', shadowEnabled:false, shadowColor:'#000000', shadowX:0, shadowY:0, shadowBlur:0 }
        },
        bold: {
            title:    { fontSize:48, fontWeight:900, italic:false, underline:false, color:'#ffffff', shadowEnabled:true, shadowColor:'#000000', shadowX:3, shadowY:3, shadowBlur:6 },
            subtitle: { fontSize:20, fontWeight:700, italic:false, underline:false, color:'#ffd700', shadowEnabled:true, shadowColor:'#000000', shadowX:2, shadowY:2, shadowBlur:4 }
        },
        elegant: {
            title:    { fontSize:40, fontWeight:300, italic:true, underline:false, color:'#ffffff', shadowEnabled:true, shadowColor:'#000000', shadowX:1, shadowY:1, shadowBlur:3 },
            subtitle: { fontSize:16, fontWeight:300, italic:false, underline:true, color:'#d4af37', shadowEnabled:false, shadowColor:'#000000', shadowX:0, shadowY:0, shadowBlur:0 }
        },
        neon: {
            title:    { fontSize:42, fontWeight:800, italic:false, underline:false, color:'#00ffff', shadowEnabled:true, shadowColor:'#00ffff', shadowX:0, shadowY:0, shadowBlur:12 },
            subtitle: { fontSize:18, fontWeight:400, italic:false, underline:false, color:'#ff00ff', shadowEnabled:true, shadowColor:'#ff00ff', shadowX:0, shadowY:0, shadowBlur:10 }
        }
    };

    if (!presets[name]) return;

    styles = JSON.parse(JSON.stringify(presets[name]));

    // Sync all UI controls
    ['title','subtitle'].forEach(target => {
        const s = styles[target];
        document.getElementById(`${target}-fontSize`).value = s.fontSize;
        document.getElementById(`${target}-fontWeight`).value = s.fontWeight;
        document.getElementById(`${target}-color`).value = s.color;
        document.getElementById(`${target}-shadowEnabled`).checked = s.shadowEnabled;
        document.getElementById(`${target}-shadowColor`).value = s.shadowColor;
        document.getElementById(`${target}-shadowX`).value = s.shadowX;
        document.getElementById(`${target}-shadowY`).value = s.shadowY;
        document.getElementById(`${target}-shadowBlur`).value = s.shadowBlur;

        // Labels
        document.getElementById(`${target}-fontSize-val`).textContent = s.fontSize + 'px';
        document.getElementById(`${target}-fontWeight-val`).textContent = s.fontWeight;
        document.getElementById(`${target}-shadowX-val`).textContent = s.shadowX + 'px';
        document.getElementById(`${target}-shadowY-val`).textContent = s.shadowY + 'px';
        document.getElementById(`${target}-shadowBlur-val`).textContent = s.shadowBlur + 'px';

        // Toggle buttons
        document.getElementById(`${target}-italic-btn`).classList.toggle('active', s.italic);
        document.getElementById(`${target}-underline-btn`).classList.toggle('active', s.underline);

        // Shadow controls visibility
        document.getElementById(`${target}-shadow-controls`).classList.toggle('hidden', !s.shadowEnabled);
    });

    syncAndPreview();

    // Quick feedback animation
    event.target.closest('button').style.transform = 'scale(0.95)';
    setTimeout(() => event.target.closest('button').style.transform = '', 150);
}

// ===== Save =====
function saveData(e) {
    e.preventDefault();
    const formData = new FormData(document.getElementById('formData'));
    const btn = document.querySelector('button[type="submit"]');

    // Validate image for new banner
    const id = document.querySelector('input[name="id"]').value;
    const file = document.querySelector('input[name="image"]').files[0];
    if (!id && !file) {
        alert('กรุณาเลือกรูปภาพแบนเนอร์');
        return;
    }

    // Ensure styles JSON is up to date
    formData.set('styles', JSON.stringify(styles));

    btn.innerHTML = '<span class="material-symbols-outlined text-sm align-middle mr-1 animate-spin">progress_activity</span> กำลังบันทึก...';
    btn.disabled = true;

    fetch('api.php?action=save', { method: 'POST', body: formData })
    .then(res => res.json())
    .then(data => {
        if (data.success) {
            showSuccessPopup();
        } else {
            alert('Error: ' + data.message);
            btn.innerHTML = '<span class="material-symbols-outlined text-sm align-middle mr-1">save</span> บันทึกข้อมูล';
            btn.disabled = false;
        }
    })
    .catch(err => {
        alert('เกิดข้อผิดพลาด');
        console.error(err);
        btn.innerHTML = '<span class="material-symbols-outlined text-sm align-middle mr-1">save</span> บันทึกข้อมูล';
        btn.disabled = false;
    });
}

function showSuccessPopup() {
    document.getElementById('successModal').classList.remove('hidden');
}

function continueEditing() {
    document.getElementById('successModal').classList.add('hidden');
    location.reload();
}

function goToList() {
    window.location.href = 'index.php';
}

// ===== Init Preview =====
document.addEventListener('DOMContentLoaded', updatePreview);
</script>

<!-- Success Modal -->
<div id="successModal" class="fixed inset-0 z-50 hidden">
    <div class="absolute inset-0 bg-black/50 backdrop-blur-sm" onclick="continueEditing()"></div>
    <div class="flex items-center justify-center min-h-screen p-4">
        <div class="relative bg-white rounded-2xl p-8 max-w-md w-full shadow-2xl text-center" style="animation: fade-in 0.2s ease-out;">
            <div class="w-16 h-16 bg-emerald-100 rounded-full flex items-center justify-center mx-auto mb-4">
                <span class="material-symbols-outlined text-3xl text-emerald-600">check_circle</span>
            </div>
            <h3 class="text-xl font-bold text-gray-800 mb-2">บันทึกสำเร็จ!</h3>
            <p class="text-gray-500 mb-6">แบนเนอร์ถูกบันทึกเรียบร้อยแล้ว</p>
            <div class="flex gap-3 justify-center">
                <button onclick="continueEditing()" class="px-6 py-3 bg-gray-100 hover:bg-gray-200 text-gray-600 rounded-full font-bold text-sm transition-all">
                    <span class="material-symbols-outlined text-sm align-middle mr-1">edit</span>
                    แก้ไขต่อ
                </button>
                <button onclick="goToList()" class="px-6 py-3 bg-[#e60000] hover:bg-red-700 text-white rounded-full font-bold text-sm transition-all">
                    <span class="material-symbols-outlined text-sm align-middle mr-1">list</span>
                    ไปหน้ารายการ
                </button>
            </div>
        </div>
    </div>
</div>

<style>
@keyframes fade-in { from { opacity: 0; transform: scale(0.95); } to { opacity: 1; transform: scale(1); } }
</style>

<?php require_once '../../includes/footer.php'; ?>