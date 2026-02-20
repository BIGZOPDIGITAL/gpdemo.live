<?php
// seller-profile.php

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
$success_msg = '';
$error_msg = '';

// ดึงข้อมูลผู้ใช้ปัจจุบัน
$stmt = $pdo->prepare("SELECT * FROM users WHERE id = ?");
$stmt->execute([$user_id]);
$user = $stmt->fetch();

// เช็คว่าเป็น Seller ไหม
if (!$user || $user['role'] !== 'seller') {
    header("Location: dashboard.php");
    exit();
}

$upload_dir = 'assets/uploads/users/';
if (!is_dir($upload_dir)) {
    mkdir($upload_dir, 0777, true);
}

// --- จัดการการลบรูปภาพแกลลอรี่ (AJAX / Form Post) ---
if ($_SERVER['REQUEST_METHOD'] == 'POST' && isset($_POST['action']) && $_POST['action'] == 'delete_gallery_image') {
    $img_to_delete = $_POST['image_path'] ?? '';
    $current_gallery = !empty($user['shop_gallery']) ? json_decode($user['shop_gallery'], true) : [];
    
    if (($key = array_search($img_to_delete, $current_gallery)) !== false) {
        unset($current_gallery[$key]);
        $new_gallery = array_values($current_gallery); // Re-index array
        
        // ลบไฟล์จริง (ถ้ามี)
        if (file_exists($img_to_delete)) {
            unlink($img_to_delete);
        }

        // อัปเดต DB
        $update_gal = $pdo->prepare("UPDATE users SET shop_gallery = ? WHERE id = ?");
        $update_gal->execute([json_encode($new_gallery), $user_id]);
        
        $success_msg = "ลบรูปภาพออกจากแกลลอรี่เรียบร้อยแล้ว";
        // Refresh User Data
        $stmt->execute([$user_id]);
        $user = $stmt->fetch();
    }
}

// --- จัดการอัปเดตข้อมูลร้านค้า ---
if ($_SERVER['REQUEST_METHOD'] == 'POST' && isset($_POST['action']) && $_POST['action'] == 'update_shop') {
    $shop_name = trim($_POST['shop_name'] ?? '');
    
    // Social Links
    $social_links = [
        'facebook' => trim($_POST['social_facebook'] ?? ''),
        'line' => trim($_POST['social_line'] ?? ''),
        'tiktok' => trim($_POST['social_tiktok'] ?? ''),
        'website' => trim($_POST['social_website'] ?? '')
    ];
    $social_json = json_encode($social_links);

    $cover_image_path = $user['shop_cover_image'];
    
    // จัดการอัปโหลด Cover Image
    if (isset($_FILES['cover_image']) && $_FILES['cover_image']['error'] == 0) {
        $allowed = ['jpg', 'jpeg', 'png', 'webp'];
        $ext = strtolower(pathinfo($_FILES['cover_image']['name'], PATHINFO_EXTENSION));
        
        if (in_array($ext, $allowed)) {
            $filename = 'cover_' . $user_id . '_' . time() . '.' . $ext;
            if (move_uploaded_file($_FILES['cover_image']['tmp_name'], $upload_dir . $filename)) {
                // ลบรูปเก่า
                if (!empty($cover_image_path) && file_exists($cover_image_path)) {
                    unlink($cover_image_path);
                }
                $cover_image_path = $upload_dir . $filename;
            }
        } else {
            $error_msg = "ไฟล์รูปภาพปกไม่รองรับ กรุณาใช้ JPG, PNG, WEBP";
        }
    }

    // จัดการอัปโหลด Gallery Images (Multiple)
    $current_gallery = !empty($user['shop_gallery']) ? json_decode($user['shop_gallery'], true) : [];
    if (isset($_FILES['gallery_images']) && !empty($_FILES['gallery_images']['name'][0])) {
        $allowed = ['jpg', 'jpeg', 'png', 'webp'];
        foreach ($_FILES['gallery_images']['name'] as $key => $name) {
            if ($_FILES['gallery_images']['error'][$key] == 0) {
                $ext = strtolower(pathinfo($name, PATHINFO_EXTENSION));
                if (in_array($ext, $allowed)) {
                    $gal_filename = 'gal_' . $user_id . '_' . time() . '_' . $key . '.' . $ext;
                    if (move_uploaded_file($_FILES['gallery_images']['tmp_name'][$key], $upload_dir . $gal_filename)) {
                        $current_gallery[] = $upload_dir . $gal_filename;
                    }
                }
            }
        }
    }
    $gallery_json = json_encode(array_values($current_gallery));

    // บันทึกลง Database
    if (empty($error_msg)) {
        try {
            $update_stmt = $pdo->prepare("UPDATE users SET shop_name = ?, shop_cover_image = ?, shop_gallery = ?, social_links = ? WHERE id = ?");
            $update_stmt->execute([$shop_name, $cover_image_path, $gallery_json, $social_json, $user_id]);
            $success_msg = "อัปเดตข้อมูลร้านค้าเรียบร้อยแล้ว!";
            
            // Refresh Data
            $stmt->execute([$user_id]);
            $user = $stmt->fetch();
        } catch (PDOException $e) {
            $error_msg = "เกิดข้อผิดพลาดในการบันทึกข้อมูล: " . $e->getMessage();
        }
    }
}

// เตรียมตัวแปรสำหรับแสดงผล
$current_socials = !empty($user['social_links']) ? json_decode($user['social_links'], true) : ['facebook'=>'', 'line'=>'', 'tiktok'=>'', 'website'=>''];
$current_gallery_view = !empty($user['shop_gallery']) ? json_decode($user['shop_gallery'], true) : [];

$page_title = "จัดการข้อมูลร้านค้า | GP.Parts";
require_once 'includes/header.php';
?>

<main class="bg-[#f8fafc] min-h-screen pb-12">
    <div class="w-full max-w-[1440px] mx-auto px-4 md:px-6 py-8 font-sans">
        
        <nav class="flex items-center gap-2 text-sm text-gray-500 mb-6">
            <a href="index.php" class="hover:text-[#e60000] transition-colors">หน้าแรก</a>
            <span class="material-symbols-outlined text-[16px]">chevron_right</span>
            <a href="dashboard.php" class="hover:text-[#e60000] transition-colors">ภาพรวมบัญชี</a>
            <span class="material-symbols-outlined text-[16px]">chevron_right</span>
            <span class="text-gray-800 font-medium">จัดการข้อมูลร้านค้า</span>
        </nav>
        
        <div class="flex flex-col lg:flex-row gap-8">
            
            <aside class="hidden lg:block lg:w-1/4 flex-shrink-0">
                <?php require_once 'includes/user_sidebar.php'; ?>
            </aside>

            <div class="flex-1 lg:w-3/4 min-w-0 space-y-6">

                <?php if($success_msg): ?>
                    <div class="bg-emerald-50 text-emerald-600 px-6 py-4 rounded-[24px] font-bold flex items-center gap-3 border-none shadow-sm">
                        <div class="w-8 h-8 bg-emerald-500 rounded-full flex items-center justify-center shrink-0">
                            <span class="material-symbols-outlined text-white text-lg">check</span>
                        </div>
                        <?php echo $success_msg; ?>
                    </div>
                <?php endif; ?>

                <?php if($error_msg): ?>
                    <div class="bg-red-50 text-[#e60000] px-6 py-4 rounded-[24px] font-bold flex items-center gap-3 border-none shadow-sm">
                        <div class="w-8 h-8 bg-[#e60000] rounded-full flex items-center justify-center shrink-0">
                            <span class="material-symbols-outlined text-white text-lg">close</span>
                        </div>
                        <?php echo $error_msg; ?>
                    </div>
                <?php endif; ?>

                <div class="bg-white rounded-[24px] shadow-[0_4px_20px_rgba(0,0,0,0.03)] border border-gray-100 overflow-hidden">
                    <div class="p-6 md:p-8 border-b border-gray-50 flex items-center gap-3">
                        <span class="material-symbols-outlined text-[#e60000] text-3xl">storefront</span>
                        <div>
                            <h2 class="font-black text-gray-900 text-xl">จัดการข้อมูลหน้าร้าน (Seller Profile)</h2>
                            <p class="text-sm text-gray-500">ข้อมูลนี้จะไปแสดงที่หน้าร้านของคุณให้ลูกค้าเห็น</p>
                        </div>
                    </div>

                    <form action="seller-profile.php" method="POST" enctype="multipart/form-data" class="p-6 md:p-8 space-y-8">
                        <input type="hidden" name="action" value="update_shop">

                        <div>
                            <label class="block text-sm font-bold text-gray-800 mb-3">รูปภาพปกหน้าร้าน (Cover Image)</label>
                            <div class="relative w-full h-48 md:h-64 bg-gray-100 rounded-[20px] overflow-hidden border-2 border-dashed border-gray-300 hover:border-[#e60000] transition-colors group">
                                <?php if(!empty($user['shop_cover_image']) && file_exists($user['shop_cover_image'])): ?>
                                    <img id="cover-preview" src="<?php echo htmlspecialchars($user['shop_cover_image']); ?>" class="w-full h-full object-cover">
                                    <div class="absolute inset-0 bg-black/40 flex flex-col items-center justify-center opacity-0 group-hover:opacity-100 transition-opacity">
                                        <span class="material-symbols-outlined text-white text-3xl mb-2">cloud_upload</span>
                                        <span class="text-white font-bold text-sm bg-[#e60000] px-4 py-2 rounded-full">เปลี่ยนรูปปก</span>
                                    </div>
                                <?php else: ?>
                                    <img id="cover-preview" src="" class="w-full h-full object-cover hidden">
                                    <div id="cover-placeholder" class="absolute inset-0 flex flex-col items-center justify-center text-gray-400 group-hover:text-[#e60000] transition-colors">
                                        <span class="material-symbols-outlined text-4xl mb-2">add_photo_alternate</span>
                                        <span class="text-sm font-bold">คลิกอัปโหลดรูปปก (แนะนำขนาด 1200x400)</span>
                                    </div>
                                <?php endif; ?>
                                <input type="file" name="cover_image" id="cover_image" accept="image/jpeg, image/png, image/webp" class="absolute inset-0 w-full h-full opacity-0 cursor-pointer" onchange="previewCover(this)">
                            </div>
                        </div>

                        <div>
                            <label class="block text-sm font-bold text-gray-800 mb-3 ml-4">ชื่อร้านค้า <span class="text-[#e60000]">*</span></label>
                            <input type="text" name="shop_name" value="<?php echo htmlspecialchars($user['shop_name'] ?? $user['name']); ?>" required
                                   class="w-full bg-gray-100 border-none rounded-full px-6 py-3.5 transition-all text-gray-800 text-sm focus:ring-2 focus:ring-[#e60000] focus:bg-white outline-none"
                                   placeholder="ระบุชื่อร้านของคุณ">
                        </div>

                        <div>
                            <h3 class="font-bold text-gray-900 text-lg mb-4 flex items-center gap-2">
                                <span class="material-symbols-outlined text-blue-500">connect_without_contact</span>
                                ช่องทางการติดต่อ (Social Links)
                            </h3>
                            <div class="grid grid-cols-1 md:grid-cols-2 gap-5">
                                <div>
                                    <label class="block text-xs font-bold text-gray-500 mb-2 ml-4">Facebook URL</label>
                                    <div class="relative">
                                        <span class="absolute left-5 top-1/2 -translate-y-1/2 text-blue-600 font-bold">f</span>
                                        <input type="url" name="social_facebook" value="<?php echo htmlspecialchars($current_socials['facebook'] ?? ''); ?>"
                                               class="w-full bg-gray-100 border-none rounded-full pl-10 pr-6 py-3.5 transition-all text-gray-800 text-sm focus:ring-2 focus:ring-[#e60000] focus:bg-white outline-none" placeholder="https://facebook.com/yourshop">
                                    </div>
                                </div>
                                <div>
                                    <label class="block text-xs font-bold text-gray-500 mb-2 ml-4">LINE ID หรือ URL</label>
                                    <div class="relative">
                                        <span class="absolute left-4 top-1/2 -translate-y-1/2 text-green-500 font-black text-sm">LINE</span>
                                        <input type="text" name="social_line" value="<?php echo htmlspecialchars($current_socials['line'] ?? ''); ?>"
                                               class="w-full bg-gray-100 border-none rounded-full pl-14 pr-6 py-3.5 transition-all text-gray-800 text-sm focus:ring-2 focus:ring-[#e60000] focus:bg-white outline-none" placeholder="@yourline">
                                    </div>
                                </div>
                                <div>
                                    <label class="block text-xs font-bold text-gray-500 mb-2 ml-4">TikTok URL</label>
                                    <div class="relative">
                                        <span class="absolute left-4 top-1/2 -translate-y-1/2 font-bold text-black text-sm">TikTok</span>
                                        <input type="url" name="social_tiktok" value="<?php echo htmlspecialchars($current_socials['tiktok'] ?? ''); ?>"
                                               class="w-full bg-gray-100 border-none rounded-full pl-16 pr-6 py-3.5 transition-all text-gray-800 text-sm focus:ring-2 focus:ring-[#e60000] focus:bg-white outline-none" placeholder="https://tiktok.com/@yourshop">
                                    </div>
                                </div>
                                <div>
                                    <label class="block text-xs font-bold text-gray-500 mb-2 ml-4">Website URL</label>
                                    <div class="relative">
                                        <span class="absolute left-4 top-1/2 -translate-y-1/2 material-symbols-outlined text-gray-400 text-[18px]">language</span>
                                        <input type="url" name="social_website" value="<?php echo htmlspecialchars($current_socials['website'] ?? ''); ?>"
                                               class="w-full bg-gray-100 border-none rounded-full pl-12 pr-6 py-3.5 transition-all text-gray-800 text-sm focus:ring-2 focus:ring-[#e60000] focus:bg-white outline-none" placeholder="https://yourwebsite.com">
                                    </div>
                                </div>
                            </div>
                        </div>

                        <div class="pt-4 border-t border-gray-50">
                            <div class="flex items-center justify-between mb-4">
                                <h3 class="font-bold text-gray-900 text-lg flex items-center gap-2">
                                    <span class="material-symbols-outlined text-purple-500">photo_library</span>
                                    แกลลอรี่ร้านค้า
                                </h3>
                                <label class="bg-gray-100 hover:bg-gray-200 text-gray-700 px-4 py-2 rounded-full text-xs font-bold cursor-pointer transition-colors flex items-center gap-1">
                                    <span class="material-symbols-outlined text-[16px]">add_photo_alternate</span> เพิ่มรูปใหม่
                                    <input type="file" name="gallery_images[]" multiple accept="image/jpeg, image/png, image/webp" class="hidden" onchange="previewGallery(this)">
                                </label>
                            </div>
                            
                            <div id="new-gallery-preview" class="flex gap-3 overflow-x-auto pb-2 hidden mb-4"></div>

                            <?php if(!empty($current_gallery_view)): ?>
                                <div class="grid grid-cols-3 sm:grid-cols-4 md:grid-cols-5 gap-4">
                                    <?php foreach($current_gallery_view as $g_img): ?>
                                    <div class="aspect-square rounded-[16px] border border-gray-200 overflow-hidden relative group shadow-sm">
                                        <img src="<?php echo htmlspecialchars($g_img); ?>" class="w-full h-full object-cover">
                                        <div class="absolute inset-0 bg-black/40 flex items-center justify-center opacity-0 group-hover:opacity-100 transition-opacity">
                                            <button type="button" onclick="deleteGalleryImage('<?php echo htmlspecialchars(addslashes($g_img)); ?>')" class="w-10 h-10 bg-white text-[#e60000] rounded-full flex items-center justify-center hover:scale-110 transition-transform shadow-md">
                                                <span class="material-symbols-outlined">delete</span>
                                            </button>
                                        </div>
                                    </div>
                                    <?php endforeach; ?>
                                </div>
                            <?php else: ?>
                                <div class="text-center py-8 bg-gray-50 rounded-[20px] border border-dashed border-gray-200">
                                    <span class="material-symbols-outlined text-3xl text-gray-300 mb-2 block">imagesmode</span>
                                    <p class="text-sm text-gray-500 font-bold">ยังไม่มีรูปแกลลอรี่</p>
                                </div>
                            <?php endif; ?>
                        </div>

                        <div class="flex justify-end pt-6">
                            <button type="submit" class="bg-[#e60000] text-white shadow-lg rounded-full px-10 py-3.5 font-bold hover:bg-red-700 transition-all inline-flex items-center gap-2 transform hover:-translate-y-0.5">
                                <span class="material-symbols-outlined text-lg">save</span>
                                บันทึกข้อมูลร้านค้า
                            </button>
                        </div>
                    </form>
                </div>

            </div>
        </div>
    </div>
</main>

<form id="delete-gallery-form" method="POST" style="display: none;">
    <input type="hidden" name="action" value="delete_gallery_image">
    <input type="hidden" name="image_path" id="delete-image-path">
</form>

<script>
// พรีวิวรูป Cover
function previewCover(input) {
    if (input.files && input.files[0]) {
        var reader = new FileReader();
        reader.onload = function(e) {
            const preview = document.getElementById('cover-preview');
            preview.src = e.target.result;
            preview.classList.remove('hidden');
            
            const placeholder = document.getElementById('cover-placeholder');
            if (placeholder) placeholder.classList.add('hidden');
        }
        reader.readAsDataURL(input.files[0]);
    }
}

// พรีวิวรูปแกลลอรี่ที่จะอัปโหลดใหม่
function previewGallery(input) {
    const previewContainer = document.getElementById('new-gallery-preview');
    previewContainer.innerHTML = ''; // Clear old previews
    
    if (input.files && input.files.length > 0) {
        previewContainer.classList.remove('hidden');
        for (let i = 0; i < input.files.length; i++) {
            const reader = new FileReader();
            reader.onload = function(e) {
                const imgWrap = document.createElement('div');
                imgWrap.className = 'w-24 h-24 shrink-0 rounded-[16px] overflow-hidden border-2 border-emerald-400 relative';
                imgWrap.innerHTML = `
                    <img src="${e.target.result}" class="w-full h-full object-cover">
                    <div class="absolute top-1 right-1 bg-emerald-500 text-white text-[9px] font-bold px-1.5 py-0.5 rounded shadow">NEW</div>
                `;
                previewContainer.appendChild(imgWrap);
            }
            reader.readAsDataURL(input.files[i]);
        }
    } else {
        previewContainer.classList.add('hidden');
    }
}

// ฟังก์ชันลบรูปแกลลอรี่ผ่าน Form
function deleteGalleryImage(imagePath) {
    if (confirm('คุณต้องการลบรูปภาพนี้ออกจากแกลลอรี่ใช่หรือไม่?')) {
        document.getElementById('delete-image-path').value = imagePath;
        document.getElementById('delete-gallery-form').submit();
    }
}
</script>

<?php require_once 'includes/footer.php'; ?>