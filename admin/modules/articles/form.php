<?php
// admin/modules/content/articles/form.php
session_start();
require_once '../../../config/database.php';
require_once '../../includes/functions.php';

if (!isset($_SESSION['admin_logged_in'])) { header("Location: ../../../login.php"); exit(); }

$id      = $_GET['id'] ?? null;
$is_edit = !empty($id);
$item    = null;
$images_data = [];

if ($is_edit) {
    $stmt = $pdo->prepare("SELECT * FROM articles WHERE id = ?");
    $stmt->execute([$id]);
    $item = $stmt->fetch();

    if ($item) {
        $stmt_imgs = $pdo->prepare("SELECT image_path, alt_text, is_cover FROM article_images WHERE article_id = ? ORDER BY sort_order ASC");
        $stmt_imgs->execute([$id]);
        foreach ($stmt_imgs->fetchAll(PDO::FETCH_ASSOC) as $img) {
            $images_data[] = [
                'url'    => '../../../' . $img['image_path'],
                'dbPath' => $img['image_path'],
                'alt'    => $img['alt_text'] ?? '',
                'is_cover' => (bool)$img['is_cover'],
            ];
        }
    }
}

require_once '../../includes/header.php';
?>

<!-- Summernote CSS -->
<link href="https://cdn.jsdelivr.net/npm/summernote@0.8.18/dist/summernote-lite.min.css" rel="stylesheet">

<style>
    .input-modern { background:#f1f5f9; border:none; border-radius:9999px; padding:12px 20px; width:100%; transition:all .2s; font-weight:500; color:#334155; }
    .input-modern:focus { background:#fff; box-shadow:0 0 0 2px #e60000; outline:none; }
    .form-card { background:white; border-radius:24px; box-shadow:0 4px 20px rgba(0,0,0,.04); padding:28px; margin-bottom:24px; }
    label.field-label { font-size:.8rem; font-weight:700; color:#64748b; margin-bottom:6px; display:block; margin-left:10px; }

    /* Gallery */
    .gallery-grid { display:grid; grid-template-columns:repeat(auto-fill,minmax(140px,1fr)); gap:12px; margin-top:16px; }
    .gallery-item { border-radius:16px; overflow:hidden; border:2px solid #e2e8f0; position:relative; cursor:grab; transition:.2s; }
    .gallery-item.is-cover { border-color:#e60000; }
    .gallery-item:hover { border-color:#cbd5e1; }
    .img-wrapper { aspect-ratio:4/3; background:#f8fafc; position:relative; overflow:hidden; }
    .img-wrapper img { width:100%; height:100%; object-fit:cover; }
    .img-actions { position:absolute; top:6px; right:6px; display:flex; gap:5px; z-index:10; }
    .btn-icon { width:28px; height:28px; border-radius:50%; background:rgba(255,255,255,.9); display:flex; align-items:center; justify-content:center; cursor:pointer; border:none; transition:.15s; box-shadow:0 1px 4px rgba(0,0,0,.15); }
    .btn-icon:hover { transform:scale(1.1); }
    .btn-icon.cover-btn { background:rgba(255,255,255,.9); }
    .btn-icon.cover-btn.active, .gallery-item.is-cover .btn-icon.cover-btn { background:#e60000; color:white; }
    .btn-icon.del-btn:hover { background:#ef4444; color:white; }
    .cover-badge { position:absolute; bottom:6px; left:6px; background:#e60000; color:white; font-size:9px; font-weight:800; padding:2px 8px; border-radius:6px; letter-spacing:.5px; display:none; }
    .gallery-item.is-cover .cover-badge { display:block; }
    .alt-wrap { padding:8px 10px; background:#fff; border-top:1px solid #f1f5f9; }
    .alt-input { width:100%; font-size:11px; padding:5px 10px; border-radius:8px; background:#f8fafc; border:1px solid #e2e8f0; outline:none; }
    .alt-input:focus { border-color:#e60000; background:#fff; }

    /* Upload zone */
    .upload-zone { border:2px dashed #e2e8f0; border-radius:20px; padding:28px; text-align:center; cursor:pointer; transition:.2s; background:#fafafa; }
    .upload-zone:hover, .upload-zone.drag-over { border-color:#e60000; background:#fff5f5; }

    /* Summernote override */
    .note-editor.note-frame { border:none!important; border-radius:16px!important; overflow:hidden; box-shadow:0 2px 10px rgba(0,0,0,.04); }
    .note-toolbar { background:#f8fafc!important; border-bottom:1px solid #f1f5f9!important; padding:8px!important; }
    .note-editable { min-height:280px; padding:20px!important; font-size:15px!important; }

    /* Status toggle pill */
    .status-toggle input[type=checkbox] { display:none; }
    .status-toggle label { display:flex; align-items:center; gap:12px; cursor:pointer; user-select:none; }
    .status-toggle .track { width:52px; height:28px; background:#e2e8f0; border-radius:9999px; position:relative; transition:.3s; }
    .status-toggle input:checked + label .track { background:#22c55e; }
    .status-toggle .knob { width:22px; height:22px; background:#fff; border-radius:50%; position:absolute; top:3px; left:3px; transition:.3s; box-shadow:0 2px 4px rgba(0,0,0,.15); }
    .status-toggle input:checked + label .knob { transform:translateX(24px); }

    /* Char count */
    .char-count { font-size:11px; color:#94a3b8; text-align:right; margin-top:4px; }
    .char-count.good { color:#22c55e; } .char-count.bad { color:#ef4444; }
</style>

<div class="p-6 max-w-7xl mx-auto">

    <!-- Sticky Header -->
    <div class="flex justify-between items-center mb-8 sticky top-4 z-20 bg-white/80 backdrop-blur px-5 py-3 rounded-full shadow-xs border border-white">
        <div class="flex items-center gap-3">
            <a href="index.php" class="w-10 h-10 rounded-full bg-gray-100 flex items-center justify-center text-gray-500 hover:text-[#e60000] hover:bg-red-50 transition-colors">
                <span class="material-symbols-outlined">arrow_back</span>
            </a>
            <h1 class="text-xl font-black text-gray-800">
                <?= $is_edit ? 'แก้ไขบทความ' : 'เพิ่มบทความใหม่' ?>
            </h1>
        </div>
        <button type="button" id="btnSave"
                class="bg-[#e60000] hover:bg-red-700 text-white px-8 py-2.5 rounded-full font-bold   transition-all flex items-center gap-2 transform hover:-translate-y-0.5 text-sm">
            <span class="material-symbols-outlined text-base">save</span> บันทึก
        </button>
    </div>

    <form id="articleForm" class="grid grid-cols-1 lg:grid-cols-3 gap-6">
        <input type="hidden" name="id"     value="<?= $id ?>">
        <input type="hidden" name="action" value="save">
        <!-- cover_image: path ที่เลือกเป็นปก -->
        <input type="hidden" name="cover_image" id="cover_image_input" value="<?= htmlspecialchars($item['cover_image'] ?? '') ?>">
        <!-- existing images JSON -->
        <input type="hidden" name="existing_images_data" id="existing_images_data" value="">

        <!-- ===== LEFT 2/3 ===== -->
        <div class="lg:col-span-2 space-y-6">

            <!-- ข้อมูลหลัก -->
            <div class="form-card">
                <div class="text-base font-black text-gray-800 mb-5 flex items-center gap-2">
                    <span class="material-symbols-outlined text-[#e60000]">article</span> ข้อมูลบทความ
                </div>
                <div class="space-y-4">
                    <div>
                        <label class="field-label">ชื่อบทความ <span class="text-red-500">*</span></label>
                        <input type="text" name="title" id="titleInput"
                               class="input-modern" placeholder="เช่น วิธีเลือกโช้คอัพสำหรับ ADV150"
                               value="<?= htmlspecialchars($item['title'] ?? '') ?>" required>
                    </div>
                    <div>
                        <label class="field-label">Slug (URL)</label>
                        <input type="text" name="slug" id="slugInput"
                               class="input-modern" placeholder="จะสร้างอัตโนมัติจากชื่อ"
                               value="<?= htmlspecialchars($item['slug'] ?? '') ?>">
                        <p class="text-xs text-gray-400 mt-1 ml-4">ตัวอย่าง: how-to-choose-shock-absorber</p>
                    </div>
                    <div>
                        <label class="field-label">สรุปย่อ (Excerpt)</label>
                        <textarea name="excerpt" id="excerptInput" rows="2"
                                  class="input-modern resize-none rounded-[20px]"
                                  placeholder="สรุปสั้น ๆ แสดงใน listing และ SEO description"><?= htmlspecialchars($item['excerpt'] ?? '') ?></textarea>
                        <div class="char-count" id="excerptCount">0 / 160</div>
                    </div>
                </div>
            </div>

            <!-- เนื้อหา Summernote -->
            <div class="form-card">
                <div class="text-base font-black text-gray-800 mb-5 flex items-center gap-2">
                    <span class="material-symbols-outlined text-[#e60000]">edit_note</span> เนื้อหาบทความ
                </div>
                <textarea name="content" id="articleContent"><?= $item['content'] ?? '' ?></textarea>
            </div>

            <!-- Gallery รูปภาพ -->
            <div class="form-card">
                <div class="flex justify-between items-center mb-5">
                    <div class="text-base font-black text-gray-800 flex items-center gap-2">
                        <span class="material-symbols-outlined text-[#e60000]">photo_library</span> แกลเลอรี่รูปภาพ
                    </div>
                    <span class="text-xs text-gray-400 font-medium">กด ⭐ เพื่อตั้งเป็นรูปปก</span>
                </div>

                <!-- Drop Zone -->
                <div id="uploadZone" class="upload-zone">
                    <span class="material-symbols-outlined text-4xl text-gray-300 mb-2 block">cloud_upload</span>
                    <p class="text-sm font-bold text-gray-500">คลิกหรือลากไฟล์มาวางที่นี่</p>
                    <p class="text-xs text-gray-400 mt-1">JPG, PNG, WEBP ขนาดไม่เกิน 5MB</p>
                    <input type="file" id="fileInput" name="new_images[]" multiple accept="image/*" class="hidden">
                </div>

                <!-- AI Generate Buttons -->
                <div class="flex items-center gap-3 mt-6">
                    <span class="text-xs font-bold text-gray-400 uppercase tracking-wider">หรือสร้างด้วย AI:</span>
                    <button type="button" onclick="openAIModal('openai')"
                            class="px-4 py-2 bg-red-600 hover:from-[#cc0000] hover:to-rose-700 text-white rounded-full text-xs font-bold  transition-all flex items-center gap-2 transform hover:-translate-y-0.5">
                        <span class="material-symbols-outlined text-amber-300 text-sm">auto_awesome</span> OpenAI
                    </button>
                    <button type="button" onclick="openAIModal('pollinations')"
                            class="hidden px-4 py-2 bg-gradient-to-r from-slate-600 to-slate-700 hover:from-slate-700 hover:to-slate-800 text-white rounded-full text-xs font-bold   transition-all flex items-center gap-2 transform hover:-translate-y-0.5">
                        <span class="material-symbols-outlined text-purple-300 text-sm">brush</span> Pollinations
                    </button>
                </div>

                <!-- AI Loading Indicator -->
                <div id="aiLoadingBox" class="hidden mt-4 p-4 bg-gradient-to-r from-amber-50 to-orange-50 rounded-2xl border border-amber-200">
                    <div class="flex items-center gap-3">
                        <span class="material-symbols-outlined text-amber-500 text-2xl animate-spin">auto_awesome</span>
                        <div>
                            <p id="aiLoadingText" class="text-sm font-bold text-amber-700">AI กำลังวาดรูป...</p>
                            <p class="text-xs text-amber-500">อาจใช้เวลา 10-30 วินาที</p>
                        </div>
                    </div>
                </div>

                <!-- Gallery Grid -->
                <div class="gallery-grid" id="galleryGrid"></div>
                <p id="emptyGalleryMsg" class="text-center text-sm text-gray-300 py-4 <?= !empty($images_data) ? 'hidden' : '' ?>">
                    ยังไม่มีรูปภาพ
                </p>
            </div>

        </div><!-- end left -->

        <!-- ===== RIGHT 1/3 ===== -->
        <div class="space-y-6">

            <!-- สถานะ & หมวดหมู่ -->
            <div class="form-card">
                <div class="text-base font-black text-gray-800 mb-5 flex items-center gap-2">
                    <span class="material-symbols-outlined text-[#e60000]">settings</span> การตั้งค่า
                </div>
                <div class="space-y-5">

                    <!-- Status Toggle -->
                    <div>
                        <label class="field-label">สถานะการเผยแพร่</label>
                        <div class="status-toggle mt-2 pl-2">
                            <input type="checkbox" id="statusToggle" name="_status_toggle"
                                   <?= ($item['status'] ?? 'hidden') === 'active' ? 'checked' : '' ?>>
                            <label for="statusToggle">
                                <div class="track"><div class="knob"></div></div>
                                <span id="statusLabel" class="text-sm font-bold <?= ($item['status'] ?? 'hidden') === 'active' ? 'text-emerald-600' : 'text-gray-400' ?>">
                                    <?= ($item['status'] ?? 'hidden') === 'active' ? 'Published' : 'Draft' ?>
                                </span>
                            </label>
                        </div>
                        <input type="hidden" name="status" id="statusInput" value="<?= htmlspecialchars($item['status'] ?? 'hidden') ?>">
                    </div>

                    <!-- หมวดหมู่ -->
                    <div>
                        <label class="field-label">หมวดหมู่</label>
                        <div class="relative">
                            <select name="category"
                                    class="w-full bg-gray-100 border-none rounded-full px-6 py-3 text-sm font-medium text-gray-700 focus:ring-2 focus:ring-[#e60000] focus:bg-white transition-all outline-none appearance-none cursor-pointer">
                                <option value="">— เลือกหมวดหมู่ —</option>
                                <?php
                                $cats = ['Tip & Trick', 'Review', 'Knowledge', 'News'];
                                foreach ($cats as $c):
                                    $sel = ($item['category'] ?? '') === $c ? 'selected' : '';
                                ?>
                                <option value="<?= $c ?>" <?= $sel ?>><?= $c ?></option>
                                <?php endforeach; ?>
                            </select>
                            <span class="material-symbols-outlined absolute right-4 top-3.5 text-gray-400 pointer-events-none">expand_more</span>
                        </div>
                    </div>

                    <!-- ผู้เขียน -->
                    <div>
                        <label class="field-label">ชื่อผู้เขียน</label>
                        <input type="text" name="author_name"
                               class="input-modern"
                               placeholder="Admin"
                               value="<?= htmlspecialchars($item['author_name'] ?? 'Admin') ?>">
                    </div>
                </div>
            </div>

            <!-- รูปปกปัจจุบัน Preview -->
            <div class="form-card" id="coverPreviewCard" style="<?= empty($item['cover_image']) ? 'display:none' : '' ?>">
                <div class="text-base font-black text-gray-800 mb-4 flex items-center gap-2">
                    <span class="material-symbols-outlined text-[#e60000]">image</span> รูปปกปัจจุบัน
                </div>
                <div class="rounded-2xl overflow-hidden border border-gray-100 aspect-video bg-gray-50">
                    <img id="coverPreviewImg"
                         src="<?= !empty($item['cover_image']) ? '../../../' . htmlspecialchars($item['cover_image']) : '' ?>"
                         class="w-full h-full object-cover"
                         onerror="this.src='../../../assets/images/no-image.png'">
                </div>
            </div>

            <!-- SEO -->
            <div class="form-card">
                <div class="text-base font-black text-gray-800 mb-5 flex items-center gap-2">
                    <span class="material-symbols-outlined text-[#e60000]">manage_search</span> SEO
                </div>
                <div class="space-y-4">
                    <div>
                        <label class="field-label">SEO Title</label>
                        <input type="text" name="seo_title" id="seoTitle"
                               class="input-modern" placeholder="ปล่อยว่าง = ใช้ชื่อบทความ"
                               value="<?= htmlspecialchars($item['seo_title'] ?? '') ?>"
                               maxlength="70">
                        <div class="char-count" id="seoTitleCount">0 / 70</div>
                    </div>
                    <div>
                        <label class="field-label">SEO Description</label>
                        <textarea name="seo_description" id="seoDesc" rows="3"
                                  class="input-modern resize-none rounded-[20px]"
                                  placeholder="ปล่อยว่าง = ใช้ excerpt"
                                  maxlength="160"><?= htmlspecialchars($item['seo_description'] ?? '') ?></textarea>
                        <div class="char-count" id="seoDescCount">0 / 160</div>
                    </div>
                </div>
            </div>

        </div><!-- end right -->
    </form>
</div>

<!-- AI Generation Modal -->
<div id="aiModal" class="fixed inset-0 bg-black/60 backdrop-blur-sm hidden items-center justify-center z-50" onclick="if(event.target === this) closeAIModal()">
    <div class="bg-white rounded-3xl shadow-2xl max-w-md w-full mx-4 overflow-hidden transform transition-all">
        <!-- Modal Header -->
        <div class="bg-red-600 p-6 text-white">
            <div class="flex items-center justify-between">
                <h3 class="text-xl font-black flex items-center gap-3">
                    <span class="material-symbols-outlined text-amber-300">auto_awesome</span>
                    <span id="aiModalTitle">สร้างรูปด้วย AI</span>
                </h3>
                <button type="button" onclick="closeAIModal()" class="w-8 h-8 rounded-full bg-white/20 hover:bg-white/30 flex items-center justify-center transition-colors">
                    <span class="material-symbols-outlined text-sm">close</span>
                </button>
            </div>
            <p class="text-white/80 text-xs mt-2" id="aiModalSubtitle">สร้างรูปปกอัตโนมัติจากหัวข้อบทความ</p>
        </div>
        
        <!-- Modal Body -->
        <div class="p-6 space-y-5">
            <!-- Prompt Mode Selection -->
            <div class="space-y-3">
                <label class="flex items-center gap-3 cursor-pointer p-3 rounded-2xl border-2 border-gray-100 hover:border-[#e60000]/30 transition-colors has-[:checked]:border-[#e60000] has-[:checked]:bg-red-50">
                    <input type="radio" name="promptMode" value="title" checked class="w-5 h-5 text-[#e60000] focus:ring-[#e60000]">
                    <div>
                        <span class="text-sm font-bold text-gray-700">ใช้หัวข้อบทความ</span>
                        <p class="text-xs text-gray-400 mt-0.5">AI จะสร้างรูปจากชื่อบทความอัตโนมัติ</p>
                    </div>
                </label>
                <label class="flex items-center gap-3 cursor-pointer p-3 rounded-2xl border-2 border-gray-100 hover:border-[#e60000]/30 transition-colors has-[:checked]:border-[#e60000] has-[:checked]:bg-red-50">
                    <input type="radio" name="promptMode" value="custom" class="w-5 h-5 text-[#e60000] focus:ring-[#e60000]">
                    <div>
                        <span class="text-sm font-bold text-gray-700">ใส่ Prompt เอง</span>
                        <p class="text-xs text-gray-400 mt-0.5">กำหนด Prompt ที่ต้องการเอง</p>
                    </div>
                </label>
            </div>
            
            <!-- Custom Prompt Box -->
            <div id="customPromptBox" class="hidden">
                <label class="text-xs font-bold text-gray-500 uppercase tracking-wider mb-2 block">Custom Prompt</label>
                <textarea id="customPrompt" rows="4"
                          class="w-full px-4 py-3 bg-gray-50 border-2 border-gray-100 rounded-2xl focus:ring-2 focus:ring-[#e60000] focus:border-transparent resize-none text-sm text-gray-700 placeholder-gray-400 transition-all"
                          placeholder="เช่น: A modern minimalist motorcycle parts cover image, professional photography, soft lighting..."></textarea>
                <p class="text-xs text-gray-400 mt-1 ml-2">ใส่รายละเอียดเป็นภาษาอังกฤษจะได้ผลดีกว่า</p>
            </div>
            
            <!-- Action Buttons -->
            <div class="flex gap-3 pt-2">
                <button type="button" onclick="closeAIModal()"
                        class="flex-1 py-3 bg-gray-100 hover:bg-gray-200 text-gray-600 rounded-full font-bold transition-colors">
                    ยกเลิก
                </button>
                <button type="button" onclick="executeAIGeneration()"
                        class="flex-1 py-3 bg-gradient-to-r from-[#e60000] to-rose-600 hover:from-[#cc0000] hover:to-rose-700 text-white rounded-full font-bold shadow-lg shadow-red-500/30 transition-all flex items-center justify-center gap-2">
                    <span class="material-symbols-outlined text-base">auto_awesome</span> สร้างรูป
                </button>
            </div>
        </div>
    </div>
</div>

<!-- Toast -->
<div id="toast" class="hidden fixed bottom-6 right-6 z-50 bg-gray-900 text-white px-5 py-3 rounded-2xl shadow-xl flex items-center gap-3 text-sm font-medium">
    <span class="material-symbols-outlined text-green-400" id="toastIcon">check_circle</span>
    <span id="toastText">บันทึกสำเร็จ</span>
</div>

<!-- Success Modal -->
<div id="successModal" class="fixed inset-0 z-50 hidden">
    <div class="absolute inset-0 bg-black/50 backdrop-blur-sm" onclick="continueEditing()"></div>
    <div class="flex items-center justify-center min-h-screen p-4">
        <div class="relative bg-white rounded-2xl p-8 max-w-md w-full shadow-2xl text-center animate-fade-in">
            <div class="w-16 h-16 bg-emerald-100 rounded-full flex items-center justify-center mx-auto mb-4">
                <span class="material-symbols-outlined text-3xl text-emerald-600">check_circle</span>
            </div>
            <h3 class="text-xl font-bold text-gray-800 mb-2">บันทึกสำเร็จ!</h3>
            <p class="text-gray-500 mb-6">บทความถูกบันทึกเรียบร้อยแล้ว</p>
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
.animate-fade-in { animation: fade-in 0.2s ease-out; }
</style>

<!-- Summernote JS -->
<script src="https://cdn.jsdelivr.net/npm/jquery@3.6.0/dist/jquery.min.js"></script>
<script src="https://cdn.jsdelivr.net/npm/summernote@0.8.18/dist/summernote-lite.min.js"></script>

<script>
// ================================================================
//  STATE
// ================================================================
let galleryItems  = []; // { url, dbPath, alt, isNew, isNewFile, is_cover }
let newFiles      = []; // File objects สำหรับอัปโหลด
let coverPath     = document.getElementById('cover_image_input').value;

// โหลด existing images จาก PHP
<?php if (!empty($images_data)): ?>
const initImages = <?= json_encode($images_data) ?>;
initImages.forEach(img => {
    galleryItems.push({ url: img.url, dbPath: img.dbPath, alt: img.alt, isNew: false, is_cover: img.is_cover });
});
<?php endif; ?>

// ================================================================
//  SUMMERNOTE INIT
// ================================================================
$(document).ready(function() {
    $('#articleContent').summernote({
        height: 320,
        toolbar: [
            ['style',  ['bold','italic','underline','clear']],
            ['font',   ['strikethrough']],
            ['para',   ['ul','ol','paragraph']],
            ['insert', ['link','picture','video','hr']],
            ['view',   ['fullscreen','codeview']],
        ],
        callbacks: {
            onImageUpload: function(files) {
                for (let i = 0; i < files.length; i++) {
                    uploadSummernoteImage(files[i], this);
                }
            }
        },
        placeholder: 'เขียนเนื้อหาบทความที่นี่...',
    });

    renderGallery();
    initCharCounters();
    initStatusToggle();
    initSlugGenerator();
    initUploadZone();

    // Save
    document.getElementById('btnSave').addEventListener('click', saveForm);
});

// ================================================================
//  SUMMERNOTE IMAGE UPLOAD
// ================================================================
function uploadSummernoteImage(file, editor) {
    const fd = new FormData();
    fd.append('action', 'upload_image');
    fd.append('file', file);

    fetch('api.php', { method: 'POST', body: fd })
        .then(r => r.json())
        .then(data => {
            if (data.url) {
                $(editor).summernote('insertImage', data.url);
            } else {
                showToast(data.error || 'อัปโหลดไม่สำเร็จ', 'error', 'text-red-400');
            }
        });
}

// ================================================================
//  GALLERY
// ================================================================
function renderGallery() {
    const grid = document.getElementById('galleryGrid');
    const emptyMsg = document.getElementById('emptyGalleryMsg');

    if (!galleryItems.length) {
        grid.innerHTML = '';
        emptyMsg.classList.remove('hidden');
        document.getElementById('coverPreviewCard').style.display = 'none';
        return;
    }

    emptyMsg.classList.add('hidden');

    grid.innerHTML = galleryItems.map((item, idx) => {
        const isCover = item.dbPath === coverPath || item.url === coverPath;
        return `
        <div class="gallery-item ${isCover ? 'is-cover' : ''}" data-idx="${idx}">
            <div class="img-wrapper">
                <img src="${item.url}" alt="${item.alt}" loading="lazy">
                <div class="img-actions">
                    <button type="button" class="btn-icon cover-btn ${isCover ? 'active' : ''}"
                            title="ตั้งเป็นปก" onclick="setCover(${idx})">
                        <span class="material-symbols-outlined text-[14px]">${isCover ? 'star' : 'star'}</span>
                    </button>
                    <button type="button" class="btn-icon del-btn"
                            title="ลบ" onclick="removeImage(${idx})">
                        <span class="material-symbols-outlined text-[14px]">close</span>
                    </button>
                </div>
                <div class="cover-badge">COVER</div>
            </div>
            <div class="alt-wrap">
                <input type="text" class="alt-input" placeholder="Alt text..."
                       value="${item.alt}"
                       onchange="galleryItems[${idx}].alt = this.value">
            </div>
        </div>`;
    }).join('');

    updateCoverPreview();
}

function setCover(idx) {
    const item = galleryItems[idx];
    coverPath = item.dbPath || item.url;
    document.getElementById('cover_image_input').value = coverPath;
    renderGallery();
    showToast('ตั้งรูปปกแล้ว', 'star', 'text-amber-400');
}

function removeImage(idx) {
    galleryItems.splice(idx, 1);
    newFiles.splice(idx, 1); // อาจ index ไม่ตรง แต่ rebuild ตอน save
    if (coverPath && !galleryItems.find(g => g.dbPath === coverPath || g.url === coverPath)) {
        coverPath = galleryItems.length ? (galleryItems[0].dbPath || galleryItems[0].url) : '';
        document.getElementById('cover_image_input').value = coverPath;
    }
    renderGallery();
}

function updateCoverPreview() {
    const card = document.getElementById('coverPreviewCard');
    const img  = document.getElementById('coverPreviewImg');
    if (coverPath) {
        const item = galleryItems.find(g => g.dbPath === coverPath || g.url === coverPath);
        if (item) { img.src = item.url; card.style.display = ''; }
    } else {
        card.style.display = 'none';
    }
}

// ================================================================
//  UPLOAD ZONE
// ================================================================
function initUploadZone() {
    const zone      = document.getElementById('uploadZone');
    const fileInput = document.getElementById('fileInput');

    zone.addEventListener('click', () => fileInput.click());

    zone.addEventListener('dragover', e => { e.preventDefault(); zone.classList.add('drag-over'); });
    zone.addEventListener('dragleave', () => zone.classList.remove('drag-over'));
    zone.addEventListener('drop', e => {
        e.preventDefault();
        zone.classList.remove('drag-over');
        handleFiles(e.dataTransfer.files);
    });

    fileInput.addEventListener('change', () => handleFiles(fileInput.files));
}

function handleFiles(files) {
    Array.from(files).forEach(file => {
        if (!file.type.startsWith('image/')) return;
        const url = URL.createObjectURL(file);
        galleryItems.push({ url, dbPath: null, alt: '', isNew: true, fileObj: file });
        newFiles.push(file);
    });

    // ถ้ายังไม่มีปก ตั้งรูปแรกเป็นปกเลย
    if (!coverPath && galleryItems.length) {
        // ปกสำหรับไฟล์ใหม่ใช้ index แทนจนกว่าจะ save
        coverPath = '__new_0';
        document.getElementById('cover_image_input').value = coverPath;
    }

    renderGallery();
}

// ================================================================
//  SAVE FORM
// ================================================================
function saveForm() {
    const btn = document.getElementById('btnSave');
    btn.disabled = true;
    btn.innerHTML = '<span class="material-symbols-outlined text-base animate-spin">sync</span> กำลังบันทึก...';

    // sync Summernote content
    $('#articleContent').trigger('summernote.sync');
    document.querySelector('[name=content]').value = $('#articleContent').summernote('code');

    // Build existing_images_data (รูปเก่าที่ยังอยู่)
    const existing = galleryItems
        .filter(g => !g.isNew && g.dbPath)
        .map(g => ({ path: g.dbPath, alt: g.alt }));
    document.getElementById('existing_images_data').value = JSON.stringify(existing);

    const fd = new FormData(document.getElementById('articleForm'));

    // เพิ่มรูปใหม่
    let newIdx = 0;
    galleryItems.forEach((g, idx) => {
        if (g.isNew && g.fileObj) {
            fd.append('new_images[]', g.fileObj, g.fileObj.name);
            fd.append('new_images_alt[]', g.alt || '');
            newIdx++;
        }
    });

    fetch('api.php', { method: 'POST', body: fd })
        .then(r => r.json())
        .then(data => {
            if (data.success) {
                window.savedArticleId = data.id;
                showSuccessPopup();
            } else {
                showToast('Error: ' + data.message, 'error', 'text-red-400');
                btn.disabled = false;
                btn.innerHTML = '<span class="material-symbols-outlined text-base">save</span> บันทึก';
            }
        })
        .catch(err => {
            console.error(err);
            showToast('เกิดข้อผิดพลาดในการส่งข้อมูล', 'error', 'text-red-400');
            btn.disabled = false;
            btn.innerHTML = '<span class="material-symbols-outlined text-base">save</span> บันทึก';
        });
}

function showSuccessPopup() {
    document.getElementById('successModal').classList.remove('hidden');
}

function continueEditing() {
    document.getElementById('successModal').classList.add('hidden');
    if (window.savedArticleId) {
        window.location.href = 'form.php?id=' + window.savedArticleId;
    } else {
        location.reload();
    }
}

function goToList() {
    window.location.href = 'index.php';
}

// ================================================================
//  STATUS TOGGLE
// ================================================================
function initStatusToggle() {
    const toggle = document.getElementById('statusToggle');
    toggle.addEventListener('change', () => {
        const val   = toggle.checked ? 'active' : 'hidden';
        const label = document.getElementById('statusLabel');
        document.getElementById('statusInput').value = val;
        label.textContent  = toggle.checked ? 'Published' : 'Draft';
        label.className    = 'text-sm font-bold ' + (toggle.checked ? 'text-emerald-600' : 'text-gray-400');
    });
}

// ================================================================
//  SLUG GENERATOR
// ================================================================
function initSlugGenerator() {
    const titleInput = document.getElementById('titleInput');
    const slugInput  = document.getElementById('slugInput');

    titleInput.addEventListener('input', () => {
        if (slugInput.dataset.manual === 'true') return;
        const slug = titleInput.value
            .toLowerCase()
            .replace(/[^a-z0-9\s\-ก-๙]/g, '')
            .replace(/\s+/g, '-')
            .replace(/-+/g, '-')
            .replace(/^-|-$/g, '');
        slugInput.value = slug;
    });

    slugInput.addEventListener('input', () => {
        slugInput.dataset.manual = 'true';
    });
}

// ================================================================
//  CHAR COUNTERS
// ================================================================
function initCharCounters() {
    const fields = [
        { el: document.getElementById('excerptInput'),  count: document.getElementById('excerptCount'),  max: 160 },
        { el: document.getElementById('seoTitle'),      count: document.getElementById('seoTitleCount'), max: 70  },
        { el: document.getElementById('seoDesc'),       count: document.getElementById('seoDescCount'),  max: 160 },
    ];

    fields.forEach(({ el, count, max }) => {
        if (!el) return;
        const update = () => {
            const len = el.value.length;
            count.textContent = `${len} / ${max}`;
            count.className   = 'char-count ' + (len > max ? 'bad' : len >= max * 0.8 ? '' : 'good');
        };
        el.addEventListener('input', update);
        update();
    });
}

// ================================================================
//  TOAST
// ================================================================
function showToast(text, icon='check_circle', iconCls='text-green-400') {
    const el = document.getElementById('toast');
    document.getElementById('toastText').textContent = text;
    const ico = document.getElementById('toastIcon');
    ico.textContent = icon;
    ico.className   = 'material-symbols-outlined ' + iconCls;
    el.classList.remove('hidden');
    clearTimeout(window._toastTimer);
    window._toastTimer = setTimeout(() => el.classList.add('hidden'), 3000);
}

// ================================================================
//  AI GENERATION
// ================================================================
let currentAIProvider = 'openai';

function openAIModal(provider) {
    currentAIProvider = provider;
    const modal = document.getElementById('aiModal');
    const title = document.getElementById('aiModalTitle');
    const subtitle = document.getElementById('aiModalSubtitle');
    
    if (provider === 'openai') {
        title.textContent = 'สร้างรูปด้วย OpenAI DALL-E 3';
        subtitle.textContent = 'คุณภาพสูง รองรับ Prompt ภาษาไทย (ใช้ API Credit)';
    } else {
        title.textContent = 'สร้างรูปด้วย Pollinations AI';
        subtitle.textContent = 'ฟรี ไม่จำกัด แนะนำใช้ Prompt ภาษาอังกฤษ';
    }
    
    modal.classList.remove('hidden');
    modal.classList.add('flex');
}

function closeAIModal() {
    const modal = document.getElementById('aiModal');
    modal.classList.remove('flex');
    modal.classList.add('hidden');
    
    // Reset form
    document.querySelector('input[name="promptMode"][value="title"]').checked = true;
    document.getElementById('customPromptBox').classList.add('hidden');
    document.getElementById('customPrompt').value = '';
}

// Toggle Custom Prompt Box
document.addEventListener('change', function(e) {
    if (e.target.name === 'promptMode') {
        const customBox = document.getElementById('customPromptBox');
        if (e.target.value === 'custom') {
            customBox.classList.remove('hidden');
        } else {
            customBox.classList.add('hidden');
        }
    }
});

function executeAIGeneration() {
    const promptMode = document.querySelector('input[name="promptMode"]:checked').value;
    const title = document.getElementById('titleInput').value.trim();
    let prompt = '';
    
    if (promptMode === 'title') {
        if (!title) {
            showToast('กรุณากรอกชื่อบทความก่อน', 'warning', 'text-amber-400');
            closeAIModal();
            document.getElementById('titleInput').focus();
            return;
        }
        
        // Auto-generate prompt from title
        if (currentAIProvider === 'openai') {
            prompt = `A high quality, modern, professional blog cover image about: "${title}". Motorcycle parts theme, clean composition, no text overlay, 4k resolution, cinematic lighting.`;
        } else {
            prompt = `Modern professional blog cover image about: ${title}, motorcycle parts, clean minimal design, high quality, no text`;
        }
    } else {
        prompt = document.getElementById('customPrompt').value.trim();
        if (!prompt) {
            showToast('กรุณาใส่ Prompt ที่ต้องการ', 'warning', 'text-amber-400');
            return;
        }
    }
    
    closeAIModal();
    
    // Show loading
    const loadingBox = document.getElementById('aiLoadingBox');
    const loadingText = document.getElementById('aiLoadingText');
    loadingText.textContent = currentAIProvider === 'openai' ? 'OpenAI DALL-E 3 กำลังวาดรูป...' : 'Pollinations AI กำลังวาดรูป...';
    loadingBox.classList.remove('hidden');
    
    const action = currentAIProvider === 'openai' ? 'gen_cover_ai' : 'gen_cover_pollinations';
    
    const fd = new FormData();
    fd.append('action', action);
    fd.append('prompt', prompt);
    
    fetch('api.php', { method: 'POST', body: fd })
        .then(r => r.json())
        .then(data => {
            if (data.success) {
                // เพิ่มรูป AI เข้า Gallery และตั้งเป็น Cover
                addAIImageToGallery(data.image_url, data.image_path);
                showToast('สร้างรูปด้วย AI สำเร็จ!', 'auto_awesome', 'text-amber-400');
            } else {
                showToast(data.message || 'เกิดข้อผิดพลาด', 'error', 'text-red-400');
            }
        })
        .catch(err => {
            console.error(err);
            showToast('เชื่อมต่อ API ไม่สำเร็จ', 'error', 'text-red-400');
        })
        .finally(() => {
            loadingBox.classList.add('hidden');
        });
}

// เพิ่มรูป AI เข้า Gallery และตั้งเป็น Cover
function addAIImageToGallery(imageUrl, imagePath) {
    // เพิ่มรูป AI เข้า galleryItems
    galleryItems.push({
        url: imageUrl,
        dbPath: imagePath,
        alt: 'AI Generated Cover',
        isNew: false,  // รูป AI ถูก save แล้วบน server
        is_cover: true
    });
    
    // ตั้งเป็น Cover
    coverPath = imagePath;
    document.getElementById('cover_image_input').value = imagePath;
    
    // Render Gallery ใหม่
    renderGallery();
}
</script>

<?php require_once '../../includes/footer.php'; ?>