<?php
// admin/modules/users/form.php
// Enhanced with OAuth Information Display
session_start();
require_once '../../../config/database.php';
require_once '../../includes/functions.php';

// Check Auth
if (!isset($_SESSION['admin_logged_in'])) { header("Location: ../../login.php"); exit(); }

$id = $_GET['id'] ?? null;
$is_edit = !empty($id);
$item = null;

// Default values
$id_card_images = [];
$book_bank_images = [];
$shop_gallery_images = [];
$socials = ['facebook'=>'', 'tiktok'=>'', 'line'=>'', 'website'=>''];

if ($is_edit) {
    $stmt = $pdo->prepare("SELECT * FROM users WHERE id = ?");
    $stmt->execute([$id]);
    $item = $stmt->fetch();

    if ($item) {
        // Decode JSON Images
        $id_card_images = !empty($item['id_card_image']) ? json_decode($item['id_card_image'], true) : [];
        if (!is_array($id_card_images)) $id_card_images = [];

        $book_bank_images = !empty($item['book_bank_image']) ? json_decode($item['book_bank_image'], true) : [];
        if (!is_array($book_bank_images)) $book_bank_images = [];

        $shop_gallery_images = !empty($item['shop_gallery']) ? json_decode($item['shop_gallery'], true) : [];
        if (!is_array($shop_gallery_images)) $shop_gallery_images = [];

        // Decode Social Links
        if (!empty($item['social_links'])) {
            $saved_socials = json_decode($item['social_links'], true);
            $socials = array_merge($socials, $saved_socials);
        }
    }
}

require_once '../../includes/header.php';
?>

<style>
    .input-capsule {
        background-color: #f1f5f9;
        border: none;
        border-radius: 9999px;
        padding: 12px 24px;
        width: 100%;
        transition: all 0.2s ease;
        font-weight: 500;
        color: #334155;
        outline: none;
    }
    .input-capsule:focus {
        background-color: #ffffff;
        box-shadow: 0 0 0 2px #e60000;
    }
    
    .form-card {
        background: white;
        border-radius: 24px;
        padding: 24px;
        margin-bottom: 24px;
    }
    
    .form-section-title {
        font-size: 1.1rem;
        font-weight: 800;
        color: #1e293b;
        margin-bottom: 20px;
        display: flex;
        align-items: center;
        gap: 8px;
    }
    
    .upload-zone {
        border: 2px dashed #cbd5e1;
        border-radius: 24px;
        padding: 30px;
        text-align: center;
        cursor: pointer;
        transition: all 0.2s;
        background: #f8fafc;
    }
    .upload-zone:hover {
        border-color: #e60000;
        background-color: #fef2f2;
    }
    
    .gallery-grid {
        display: grid;
        grid-template-columns: repeat(auto-fill, minmax(80px, 1fr));
        gap: 10px;
        margin-top: 15px;
    }
    .gallery-item {
        position: relative;
        aspect-ratio: 1;
        border-radius: 12px;
        overflow: hidden;
        border: 1px solid #e2e8f0;
        box-shadow: 0 2px 5px rgba(0,0,0,0.05);
    }
    .gallery-item img {
        width: 100%;
        height: 100%;
        object-fit: cover;
    }
    .btn-remove {
        position: absolute;
        top: 2px;
        right: 2px;
        background: rgba(220, 38, 38, 0.9);
        color: white;
        border-radius: 50%;
        width: 20px;
        height: 20px;
        display: flex;
        align-items: center;
        justify-content: center;
        cursor: pointer;
        font-size: 12px;
    }

    .cover-preview {
        width: 100%;
        height: 200px;
        border-radius: 16px;
        object-fit: cover;
        background: #eee;
        border: 2px solid #fff;
        box-shadow: 0 4px 10px rgba(0,0,0,0.1);
    }

    .social-input-group {
        position: relative;
    }
    .social-input-group i {
        position: absolute;
        left: 20px;
        top: 50%;
        transform: translateY(-50%);
        color: #64748b;
    }
    .social-input-group input {
        padding-left: 45px;
    }

    label {
        font-size: 0.85rem;
        font-weight: 700;
        color: #64748b;
        margin-bottom: 6px;
        display: block;
        margin-left: 10px;
    }

    /* OAuth Badge Styles */
    .oauth-badge {
        background: linear-gradient(135deg, #f0f9ff 0%, #e0f2fe 100%);
        border: 2px solid #bae6fd;
        border-radius: 16px;
        padding: 12px;
        margin-bottom: 12px;
    }
    .oauth-badge.google {
        background: linear-gradient(135deg, #eff6ff 0%, #dbeafe 100%);
        border-color: #93c5fd;
    }
    .oauth-badge.line {
        background: linear-gradient(135deg, #f0fdf4 0%, #dcfce7 100%);
        border-color: #86efac;
    }
    .oauth-badge-title {
        font-weight: 700;
        font-size: 0.75rem;
        text-transform: uppercase;
        letter-spacing: 0.05em;
        margin-bottom: 6px;
    }
    .oauth-badge-id {
        font-family: 'Courier New', monospace;
        font-size: 0.7rem;
        color: #64748b;
        background: white;
        padding: 4px 8px;
        border-radius: 6px;
        display: inline-block;
    }
    .oauth-badge-empty {
        background: #f8fafc;
        border: 2px dashed #cbd5e1;
        border-radius: 16px;
        padding: 12px;
        text-align: center;
        color: #94a3b8;
        font-size: 0.85rem;
        margin-bottom: 12px;
    }
</style>

<div class="p-6 max-w-7xl mx-auto bg-[#f8fafc]">
    
    <!-- Header -->
    <div class="flex justify-between items-center mb-8 sticky top-4 z-20 bg-white/90 backdrop-blur p-4 rounded-full">
        <div class="flex items-center gap-3">
            <a href="index.php" class="w-10 h-10 rounded-full bg-white border border-gray-200 flex items-center justify-center text-gray-500 hover:text-[#e60000] hover:border-[#e60000] transition-colors">
                <span class="material-symbols-outlined">arrow_back</span>
            </a>
            <h1 class="text-xl font-black text-gray-800"><?php echo $is_edit ? 'แก้ไขข้อมูลสมาชิก' : 'เพิ่มสมาชิกใหม่'; ?></h1>
        </div>
        <button type="button" id="btnSave" class="bg-[#e60000] hover:bg-[#cc0000] text-white px-8 py-2.5 rounded-full font-bold transition-all flex items-center gap-2">
            <span class="material-symbols-outlined">save</span> บันทึก
        </button>
    </div>

    <!-- Success Modal -->
    <div id="successModal" class="hidden fixed inset-0 z-50 flex items-center justify-center bg-black/50">
        <div class="bg-white rounded-[24px] p-8 max-w-sm w-full mx-4 text-center">
            <div class="w-16 h-16 bg-emerald-100 rounded-full flex items-center justify-center mx-auto mb-4">
                <span class="material-symbols-outlined text-emerald-600 text-3xl">check_circle</span>
            </div>
            <h3 class="text-xl font-black text-gray-800 mb-2">บันทึกสำเร็จ!</h3>
            <p class="text-sm text-gray-500 mb-6">ข้อมูลสมาชิกถูกบันทึกเรียบร้อยแล้ว</p>
            <div class="flex gap-3">
                <button onclick="continueEditing()" class="flex-1 px-4 py-3 bg-gray-100 text-gray-700 rounded-full font-bold hover:bg-gray-200 transition-all flex items-center justify-center gap-2">
                    <span class="material-symbols-outlined text-lg">edit</span> แก้ไขต่อ
                </button>
                <button onclick="goToList()" class="flex-1 px-4 py-3 bg-[#e60000] text-white rounded-full font-bold hover:bg-[#cc0000] transition-all flex items-center justify-center gap-2">
                    <span class="material-symbols-outlined text-lg">list</span> ไปหน้ารายการ
                </button>
            </div>
        </div>
    </div>

    <form id="userForm" class="grid grid-cols-1 lg:grid-cols-3 gap-6">
        <input type="hidden" name="id" value="<?php echo $id; ?>">
        <input type="hidden" name="action" value="save">

        <!-- Main Content (Left) -->
        <div class="lg:col-span-2 space-y-6">
            
            <!-- ข้อมูลพื้นฐาน -->
            <div class="form-card">
                <div class="form-section-title">
                    <span class="material-symbols-outlined text-[#e60000]">person</span> ข้อมูลพื้นฐาน
                </div>
                
                <div class="space-y-4">
                    <div class="grid grid-cols-1 md:grid-cols-2 gap-4">
                        <div>
                            <label>ชื่อ-นามสกุล *</label>
                            <input type="text" name="name" required class="input-capsule" value="<?php echo htmlspecialchars($item['name'] ?? ''); ?>" placeholder="ชื่อ-นามสกุล">
                        </div>
                        <div>
                            <label>อีเมล *</label>
                            <input type="email" name="email" required class="input-capsule" value="<?php echo htmlspecialchars($item['email'] ?? ''); ?>" placeholder="email@example.com">
                        </div>
                    </div>

                    <div class="grid grid-cols-1 md:grid-cols-2 gap-4">
                        <div>
                            <label>เบอร์โทรศัพท์</label>
                            <input type="tel" name="phone" class="input-capsule" value="<?php echo htmlspecialchars($item['phone'] ?? ''); ?>" placeholder="0812345678">
                        </div>
                        <div>
                            <label>บทบาท</label>
                            <select name="role" class="input-capsule appearance-none cursor-pointer">
                                <option value="buyer" <?php echo ($item['role'] ?? '') == 'buyer' ? 'selected' : ''; ?>>ผู้ซื้อ (Buyer)</option>
                                <option value="seller" <?php echo ($item['role'] ?? '') == 'seller' ? 'selected' : ''; ?>>ผู้ขาย (Seller)</option>
                            </select>
                        </div>
                    </div>

                    <div>
                        <label class="flex items-center gap-2 cursor-pointer">
                            <input type="checkbox" name="is_verified" value="1" <?php echo ($item['is_verified'] ?? 0) == 1 ? 'checked' : ''; ?> class="w-5 h-5 text-[#e60000] bg-gray-100 border-none rounded-full focus:ring-2 focus:ring-[#e60000]">
                            <span class="text-sm font-bold text-gray-700">ยืนยันตัวตนแล้ว (Verified)</span>
                        </label>
                    </div>
                </div>
            </div>

            <!-- ข้อมูลร้านค้า -->
            <div class="form-card">
                <div class="form-section-title">
                    <span class="material-symbols-outlined text-[#e60000]">storefront</span> ข้อมูลร้านค้า & การสร้างแบรนด์
                </div>
                
                <div class="space-y-6">
                    <div>
                        <label>ชื่อร้านค้า (Shop Name)</label>
                        <input type="text" name="shop_name" class="input-capsule" value="<?php echo htmlspecialchars($item['shop_name'] ?? ''); ?>" placeholder="เช่น S.C. Motoparts (Official)">
                    </div>

                    <div>
                        <label>รูปปกหน้าร้าน (Shop Cover) <span class="text-xs font-normal text-gray-400">- แนะนำขนาด 1200x400 px</span></label>
                        <div class="relative cursor-pointer group" onclick="document.getElementById('coverInput').click()">
                            <?php if(!empty($item['shop_cover_image'])): 
                                // Check if full URL or relative path
                                $cover_src = (strpos($item['shop_cover_image'], 'http://') === 0 || strpos($item['shop_cover_image'], 'https://') === 0) 
                                    ? $item['shop_cover_image'] 
                                    : '../../../' . $item['shop_cover_image'];
                            ?>
                                <img src="<?php echo $cover_src; ?>" class="cover-preview" id="coverPreview">
                            <?php else: ?>
                                <div class="cover-preview flex items-center justify-center bg-gray-100 text-gray-400 group-hover:bg-gray-200 transition-colors" id="coverPreview">
                                    <div class="text-center">
                                        <span class="material-symbols-outlined text-4xl">add_photo_alternate</span>
                                        <p class="text-sm">คลิกเพื่อเปลี่ยนรูปปก</p>
                                    </div>
                                </div>
                            <?php endif; ?>
                            <input type="file" name="shop_cover_image" id="coverInput" class="hidden" accept="image/*">
                        </div>
                    </div>

                    <div>
                        <label>อัตราค่าคอมมิชชั่น (%)</label>
                        <input type="number" step="0.01" name="commission_rate" class="input-capsule" value="<?php echo $item['commission_rate'] ?? 10.00; ?>" placeholder="10.00">
                    </div>

                    <div class="grid grid-cols-1 md:grid-cols-2 gap-4 pt-4 border-t border-gray-100">
                        <div class="social-input-group">
                            <i class="fa-brands fa-facebook"></i>
                            <input type="text" name="social_facebook" class="input-capsule" placeholder="Facebook Page URL" value="<?php echo htmlspecialchars($socials['facebook']); ?>">
                        </div>
                        <div class="social-input-group">
                            <i class="fa-brands fa-line"></i>
                            <input type="text" name="social_line" class="input-capsule" placeholder="Line ID / Link" value="<?php echo htmlspecialchars($socials['line']); ?>">
                        </div>
                        <div class="social-input-group">
                            <i class="fa-brands fa-tiktok"></i>
                            <input type="text" name="social_tiktok" class="input-capsule" placeholder="TikTok URL" value="<?php echo htmlspecialchars($socials['tiktok']); ?>">
                        </div>
                        <div class="social-input-group">
                            <i class="fa-solid fa-globe"></i>
                            <input type="text" name="social_website" class="input-capsule" placeholder="Website URL" value="<?php echo htmlspecialchars($socials['website']); ?>">
                        </div>
                    </div>

                    <div>
                        <label>รูปบรรยากาศร้าน (Gallery)</label>
                        <div class="upload-zone p-4" id="dropZoneGallery">
                            <input type="file" id="fileGallery" multiple accept="image/*" class="hidden">
                            <span class="material-symbols-outlined text-2xl text-gray-300">photo_library</span>
                            <span class="text-xs text-gray-400 block">คลิกอัปโหลดหลายรูป</span>
                        </div>
                        <div id="galleryShop" class="gallery-grid"></div>
                    </div>
                </div>
            </div>

            <!-- ที่อยู่ -->
            <div class="form-card">
                <div class="form-section-title">
                    <span class="material-symbols-outlined text-[#e60000]">home</span> ที่อยู่
                </div>
                
                <div class="space-y-4">
                    <div>
                        <label>บ้านเลขที่ / อาคาร / หมู่</label>
                        <input type="text" name="addr_house_no" class="input-capsule" value="<?php echo htmlspecialchars($item['addr_house_no'] ?? ''); ?>" placeholder="123/45 หมู่ 2">
                    </div>

                    <div class="grid grid-cols-1 md:grid-cols-2 gap-4">
                        <div>
                            <label>ตำบล / แขวง</label>
                            <input type="text" name="addr_subdistrict" class="input-capsule" value="<?php echo htmlspecialchars($item['addr_subdistrict'] ?? ''); ?>" placeholder="ตำบล/แขวง">
                        </div>
                        <div>
                            <label>อำเภอ / เขต</label>
                            <input type="text" name="addr_district" class="input-capsule" value="<?php echo htmlspecialchars($item['addr_district'] ?? ''); ?>" placeholder="อำเภอ/เขต">
                        </div>
                    </div>

                    <div class="grid grid-cols-1 md:grid-cols-2 gap-4">
                        <div>
                            <label>จังหวัด</label>
                            <input type="text" name="addr_province" class="input-capsule" value="<?php echo htmlspecialchars($item['addr_province'] ?? ''); ?>" placeholder="จังหวัด">
                        </div>
                        <div>
                            <label>รหัสไปรษณีย์</label>
                            <input type="text" name="addr_zipcode" class="input-capsule" value="<?php echo htmlspecialchars($item['addr_zipcode'] ?? ''); ?>" placeholder="10110">
                        </div>
                    </div>
                </div>
            </div>

            <!-- เอกสารยืนยันตัวตน -->
            <div class="form-card">
                <div class="form-section-title">
                    <span class="material-symbols-outlined text-blue-600">badge</span> เอกสารยืนยันตัวตน
                </div>
                
                <div class="space-y-4">
                    <div>
                        <label>บัตรประชาชน</label>
                        <div class="upload-zone p-4" id="dropZoneID">
                            <input type="file" id="fileID" multiple accept="image/*" class="hidden">
                            <span class="material-symbols-outlined text-2xl text-gray-300">id_card</span>
                            <span class="text-xs text-gray-400 block">คลิกอัปโหลดหลายรูป</span>
                        </div>
                        <div id="galleryID" class="gallery-grid"></div>
                    </div>

                    <div>
                        <label>สมุดบัญชี</label>
                        <div class="upload-zone p-4" id="dropZoneBank">
                            <input type="file" id="fileBank" multiple accept="image/*" class="hidden">
                            <span class="material-symbols-outlined text-2xl text-gray-300">menu_book</span>
                            <span class="text-xs text-gray-400 block">คลิกอัปโหลดหลายรูป</span>
                        </div>
                        <div id="galleryBank" class="gallery-grid"></div>
                    </div>
                    
                    <div class="pt-2 border-t border-gray-100 space-y-2">
                        <input type="text" name="bank_name" class="input-capsule" placeholder="ธนาคาร" value="<?php echo htmlspecialchars($item['bank_name'] ?? ''); ?>">
                        <input type="text" name="bank_account_number" class="input-capsule" placeholder="เลขบัญชี" value="<?php echo htmlspecialchars($item['bank_account_number'] ?? ''); ?>">
                        <input type="text" name="bank_account_name" class="input-capsule" placeholder="ชื่อบัญชี" value="<?php echo htmlspecialchars($item['bank_account_name'] ?? ''); ?>">
                    </div>
                </div>
            </div>

        </div>

        <!-- Sidebar (Right) -->
        <div class="lg:col-span-1 space-y-6">
            
            <!-- Profile Image -->
            <div class="form-card">
                <div class="form-section-title text-sm">
                    <span class="material-symbols-outlined text-[#e60000]">account_circle</span> รูปโปรไฟล์
                </div>
                
                <div class="text-center">
                    <div class="w-32 h-32 mx-auto mb-4 rounded-full overflow-hidden bg-gray-100 border-4 border-white shadow-lg cursor-pointer" onclick="document.getElementById('profileInput').click()">
                        <?php if(!empty($item['profile_image'])): 
                            // Check if full URL (OAuth image) or relative path
                            $profile_src = (strpos($item['profile_image'], 'http://') === 0 || strpos($item['profile_image'], 'https://') === 0) 
                                ? $item['profile_image'] 
                                : '../../../' . $item['profile_image'];
                        ?>
                            <img src="<?php echo $profile_src; ?>" class="w-full h-full object-cover" id="profilePreview">
                        <?php else: ?>
                            <div class="w-full h-full flex items-center justify-center text-gray-400" id="profilePreview">
                                <span class="material-symbols-outlined text-5xl">person</span>
                            </div>
                        <?php endif; ?>
                    </div>
                    <input type="file" name="profile_image" id="profileInput" class="hidden" accept="image/*">
                    <button type="button" onclick="document.getElementById('profileInput').click()" class="text-xs text-[#e60000] font-bold hover:underline">เปลี่ยนรูปโปรไฟล์</button>
                </div>
            </div>

            <?php if ($is_edit): ?>
            <!-- OAuth Information -->
            <div class="form-card">
                <div class="form-section-title text-sm">
                    <span class="material-symbols-outlined text-[#e60000]">key</span> OAuth Accounts
                </div>
                
                <div class="space-y-3">
                    <!-- Google OAuth -->
                    <?php if (!empty($item['google_id'])): ?>
                        <div class="oauth-badge google">
                            <div class="oauth-badge-title text-blue-600 flex items-center gap-2">
                                <svg class="w-4 h-4" viewBox="0 0 24 24">
                                    <path fill="#4285F4" d="M22.56 12.25c0-.78-.07-1.53-.2-2.25H12v4.26h5.92c-.26 1.37-1.04 2.53-2.21 3.31v2.77h3.57c2.08-1.92 3.28-4.74 3.28-8.09z"/>
                                    <path fill="#34A853" d="M12 23c2.97 0 5.46-.98 7.28-2.66l-3.57-2.77c-.98.66-2.23 1.06-3.71 1.06-2.86 0-5.29-1.93-6.16-4.53H2.18v2.84C3.99 20.53 7.7 23 12 23z"/>
                                    <path fill="#FBBC05" d="M5.84 14.09c-.22-.66-.35-1.36-.35-2.09s.13-1.43.35-2.09V7.07H2.18C1.43 8.55 1 10.22 1 12s.43 3.45 1.18 4.93l2.85-2.22.81-.62z"/>
                                    <path fill="#EA4335" d="M12 5.38c1.62 0 3.06.56 4.21 1.64l3.15-3.15C17.45 2.09 14.97 1 12 1 7.7 1 3.99 3.47 2.18 7.07l3.66 2.84c.87-2.6 3.3-4.53 6.16-4.53z"/>
                                </svg>
                                Google Connected
                            </div>
                            <div class="oauth-badge-id"><?php echo substr($item['google_id'], 0, 15); ?>...</div>
                        </div>
                    <?php else: ?>
                        <div class="oauth-badge-empty">
                            🔵 Google Not Connected
                        </div>
                    <?php endif; ?>

                    <!-- LINE OAuth -->
                    <?php if (!empty($item['line_oauth_id'])): ?>
                        <div class="oauth-badge line">
                            <div class="oauth-badge-title text-green-600 flex items-center gap-2">
                                <svg class="w-4 h-4 fill-current" viewBox="0 0 24 24">
                                    <path d="M19.365 9.863c.349 0 .63.285.63.631 0 .345-.281.63-.63.63H17.61v1.125h1.755c.349 0 .63.283.63.63 0 .344-.281.629-.63.629h-2.386c-.345 0-.627-.285-.627-.629V8.108c0-.345.282-.63.63-.63h2.386c.346 0 .627.285.627.63 0 .349-.281.63-.63.63H17.61v1.125h1.755zm-3.855 3.016c0 .27-.174.51-.432.596-.064.021-.133.031-.199.031-.211 0-.391-.09-.51-.25l-2.443-3.317v2.94c0 .344-.279.629-.631.629-.346 0-.626-.285-.626-.629V8.108c0-.27.173-.51.43-.595.06-.023.136-.033.194-.033.195 0 .375.104.495.254l2.462 3.33V8.108c0-.345.282-.63.63-.63.345 0 .63.285.63.63v4.771zm-5.741 0c0 .344-.282.629-.631.629-.345 0-.627-.285-.627-.629V8.108c0-.345.282-.63.63-.63.346 0 .628.285.628.63v4.771zm-2.466.629H4.917c-.345 0-.63-.285-.63-.629V8.108c0-.345.285-.63.63-.63.348 0 .63.285.63.63v4.141h1.756c.348 0 .629.283.629.63 0 .344-.282.629-.629.629M24 10.314C24 4.943 18.615.572 12 .572S0 4.943 0 10.314c0 4.811 4.27 8.842 10.035 9.608.391.082.923.258 1.058.59.12.301.079.766.038 1.08l-.164 1.02c-.045.301-.24 1.186 1.049.645 1.291-.539 6.916-4.078 9.436-6.975C23.176 14.393 24 12.458 24 10.314"/>
                                </svg>
                                LINE Connected
                            </div>
                            <div class="oauth-badge-id"><?php echo substr($item['line_oauth_id'], 0, 15); ?>...</div>
                        </div>
                    <?php else: ?>
                        <div class="oauth-badge-empty">
                            🟢 LINE Not Connected
                        </div>
                    <?php endif; ?>

                    <!-- OAuth Provider -->
                    <div class="pt-3 border-t border-gray-100">
                        <div class="text-xs font-bold text-gray-400 uppercase mb-2">สมัครมาทาง:</div>
                        <div class="text-sm font-bold">
                            <?php
                            $provider = $item['oauth_provider'] ?? 'normal';
                            if ($provider === 'google') {
                                echo '<span class="text-blue-600">🔵 Google</span>';
                            } elseif ($provider === 'line') {
                                echo '<span class="text-green-600">🟢 LINE</span>';
                            } elseif ($provider === 'both') {
                                echo '<span class="text-gray-700">🔵🟢 Google + LINE</span>';
                            } else {
                                echo '<span class="text-purple-600">📧 Email/Password</span>';
                            }
                            ?>
                        </div>
                    </div>
                </div>
            </div>

            <!-- Password Status -->
            <div class="form-card">
                <div class="form-section-title text-sm">
                    <span class="material-symbols-outlined text-[#e60000]">password</span> Login Security
                </div>
                
                <div>
                    <?php if (!empty($item['password'])): ?>
                        <div class="flex items-center gap-2 text-emerald-600 text-sm font-bold mb-3">
                            <span class="material-symbols-outlined">lock</span>
                            <span>มี Password</span>
                        </div>
                        <p class="text-xs text-gray-500 mb-3">สามารถ login ด้วย email/password ได้</p>
                        <button type="button" class="w-full bg-gray-100 hover:bg-gray-200 text-gray-700 px-4 py-2 rounded-full text-xs font-bold transition-all">
                            เปลี่ยนรหัสผ่าน
                        </button>
                    <?php else: ?>
                        <div class="flex items-center gap-2 text-amber-500 text-sm font-bold mb-3">
                            <span class="material-symbols-outlined">lock_open</span>
                            <span>ไม่มี Password</span>
                        </div>
                        <p class="text-xs text-gray-500 mb-3">OAuth-only user (ต้อง login ผ่าน Google/LINE)</p>
                        <button type="button" class="w-full bg-[#e60000] hover:bg-[#cc0000] text-white px-4 py-2 rounded-full text-xs font-bold transition-all">
                            ตั้งรหัสผ่าน
                        </button>
                    <?php endif; ?>
                </div>
            </div>

            <!-- Account Info -->
            <div class="form-card">
                <div class="form-section-title text-sm">
                    <span class="material-symbols-outlined text-gray-500">info</span> ข้อมูลบัญชี
                </div>
                
                <div class="space-y-3 text-xs">
                    <div class="flex justify-between">
                        <span class="text-gray-500">สร้างเมื่อ:</span>
                        <span class="font-bold text-gray-700"><?php echo date('d/m/Y H:i', strtotime($item['created_at'])); ?></span>
                    </div>
                    <div class="flex justify-between">
                        <span class="text-gray-500">อัพเดทล่าสุด:</span>
                        <span class="font-bold text-gray-700"><?php echo date('d/m/Y H:i', strtotime($item['updated_at'])); ?></span>
                    </div>
                    <?php if ($item['role'] === 'seller'): ?>
                    <div class="flex justify-between pt-2 border-t border-gray-100">
                        <span class="text-gray-500">Wallet Balance:</span>
                        <span class="font-bold text-emerald-600"><?php echo number_format($item['wallet_balance'] ?? 0, 2); ?> ฿</span>
                    </div>
                    <div class="flex justify-between">
                        <span class="text-gray-500">Rating:</span>
                        <span class="font-bold text-amber-500">⭐ <?php echo number_format($item['rating_score'] ?? 0, 2); ?></span>
                    </div>
                    <div class="flex justify-between">
                        <span class="text-gray-500">Reviews:</span>
                        <span class="font-bold text-gray-700"><?php echo number_format($item['review_count'] ?? 0); ?> รีวิว</span>
                    </div>
                    <?php endif; ?>
                </div>
            </div>
            <?php endif; ?>

        </div>
    </form>
</div>

<script src="https://code.jquery.com/jquery-3.6.0.min.js"></script>
<link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">

<script>
    // Preview Cover Image
    $('#coverInput').change(function(){
        const file = this.files[0];
        if(file){
            const reader = new FileReader();
            reader.onload = function(e){
                const parent = $('#coverPreview').parent();
                parent.html(`<img src="${e.target.result}" class="cover-preview" id="coverPreview"> <input type="file" name="shop_cover_image" id="coverInput" class="hidden" accept="image/*">`);
                parent.find('#coverInput').on('change', function(){ $('#coverInput').trigger('change'); });
            }
            reader.readAsDataURL(file);
        }
    });

    // Preview Profile Image
    $('#profileInput').change(function(){
        const file = this.files[0];
        if(file){
            const reader = new FileReader();
            reader.onload = function(e){
                $('#profilePreview').parent().html(`<img src="${e.target.result}" class="w-full h-full object-cover" id="profilePreview">`);
            }
            reader.readAsDataURL(file);
        }
    });

    // Multi-Upload Logic Class
    class FileUploader {
        constructor(dropZoneId, fileInputId, galleryId, existingFiles, formName) {
            this.files = []; 
            this.existing = existingFiles || []; 
            this.dropZone = document.getElementById(dropZoneId);
            this.fileInput = document.getElementById(fileInputId);
            this.gallery = document.getElementById(galleryId);
            this.formName = formName; 

            this.init();
        }

        init() {
            this.render();
            this.dropZone.addEventListener('click', () => this.fileInput.click());
            this.fileInput.addEventListener('change', (e) => this.handleFiles(e.target.files));
        }

        handleFiles(fileList) {
            Array.from(fileList).forEach(file => {
                if (file.type.startsWith('image/')) this.files.push(file);
            });
            this.render();
        }

        removeFile(index, isExisting) {
            if (confirm('ลบรูปนี้?')) {
                if (isExisting) this.existing.splice(index, 1);
                else this.files.splice(index, 1);
                this.render();
            }
        }

        render() {
            this.gallery.innerHTML = '';
            this.existing.forEach((url, i) => {
                this.createThumb(url, i, true);
            });
            this.files.forEach((file, i) => {
                const url = URL.createObjectURL(file);
                this.createThumb(url, i, false);
            });
        }

        createThumb(url, index, isExisting) {
            const div = document.createElement('div');
            div.className = 'gallery-item';
            const removeFn = isExisting 
                ? `uploader_${this.formName}.removeFile(${index}, true)` 
                : `uploader_${this.formName}.removeFile(${index}, false)`;
            div.innerHTML = `<img src="${url}"><div class="btn-remove" onclick="${removeFn}">×</div>`;
            this.gallery.appendChild(div);
        }
    }

    // Init Uploaders
    window.uploader_new_id_card = new FileUploader('dropZoneID', 'fileID', 'galleryID', <?php echo json_encode($id_card_images); ?>, 'new_id_card');
    window.uploader_new_book_bank = new FileUploader('dropZoneBank', 'fileBank', 'galleryBank', <?php echo json_encode($book_bank_images); ?>, 'new_book_bank');
    window.uploader_new_shop_gallery = new FileUploader('dropZoneGallery', 'fileGallery', 'galleryShop', <?php echo json_encode($shop_gallery_images); ?>, 'new_shop_gallery');

    // Save
    document.getElementById('btnSave').addEventListener('click', function() {
        const btn = this;
        const name = document.querySelector('input[name="name"]').value;
        const email = document.querySelector('input[name="email"]').value;
        if(!name || !email) { alert('กรุณากรอกชื่อและอีเมล'); return; }

        btn.disabled = true; btn.innerHTML = 'กำลังบันทึก...';
        
        const formData = new FormData(document.getElementById('userForm'));

        // Append Multi-files
        formData.append('existing_id_card', JSON.stringify(uploader_new_id_card.existing));
        uploader_new_id_card.files.forEach(f => formData.append('new_id_card[]', f));

        formData.append('existing_book_bank', JSON.stringify(uploader_new_book_bank.existing));
        uploader_new_book_bank.files.forEach(f => formData.append('new_book_bank[]', f));

        formData.append('existing_shop_gallery', JSON.stringify(uploader_new_shop_gallery.existing));
        uploader_new_shop_gallery.files.forEach(f => formData.append('new_shop_gallery[]', f));

        // Submit
        fetch('api.php?action=save', { method: 'POST', body: formData })
        .then(res => res.json())
        .then(data => {
            if(data.success) { 
                document.getElementById('successModal').classList.remove('hidden');
            }
            else { 
                alert('Error: ' + data.message); 
            }
            btn.disabled = false; 
            btn.innerHTML = '<span class="material-symbols-outlined">save</span> บันทึก'; 
        })
        .catch(err => { 
            console.error(err); 
            alert('เกิดข้อผิดพลาด กรุณาลองใหม่');
            btn.disabled = false; 
            btn.innerHTML = '<span class="material-symbols-outlined">save</span> บันทึก'; 
        });
    });
    
    function continueEditing() {
        document.getElementById('successModal').classList.add('hidden');
    }
    
    function goToList() {
        window.location.href = 'index.php';
    }
</script>

<?php require_once '../../includes/footer.php'; ?>
