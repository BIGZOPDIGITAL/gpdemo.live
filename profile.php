<?php
// path/filename: GPFF/profile.php

/**
 * GP.Parts - Profile
 * Theme: Full Width Layout (Sidebar 25% : Content 75%)
 */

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

// Helper Function: สร้างโฟลเดอร์และอัปโหลดไฟล์
function uploadFile($file, $folder_name, $prefix, $user_id) {
    if (!isset($file['name']) || $file['error'] !== 0) return null;
    
    $ext = strtolower(pathinfo($file['name'], PATHINFO_EXTENSION));
    $allowed = ['jpg', 'jpeg', 'png', 'webp'];
    
    if (!in_array($ext, $allowed)) return null; // ไฟล์ไม่รองรับ

    // สร้าง Path (ถ้ายังไม่มี)
    $target_dir = "assets/uploads/$folder_name/";
    if (!is_dir($target_dir)) {
        mkdir($target_dir, 0777, true);
    }

    $new_name = $prefix . '_' . $user_id . '_' . time() . '_' . uniqid() . '.' . $ext;
    $target_file = $target_dir . $new_name;

    if (move_uploaded_file($file['tmp_name'], $target_file)) {
        return $target_file;
    }
    return null;
}

// Helper Function: ดึงรูปแรกจาก JSON
function getFirstImage($json_data) {
    $arr = json_decode($json_data ?? '[]', true);
    return !empty($arr) ? $arr[0] : null;
}

// --- Handle Form Submit ---
if ($_SERVER['REQUEST_METHOD'] == 'POST') {
    $action = $_POST['action'] ?? '';

    try {
        // 1. Update Personal Info & Profile Image
        if ($action == 'update_info') {
            $name        = trim($_POST['name']);
            $phone       = trim($_POST['phone']);
            $house_no    = trim($_POST['house_no']    ?? '');
            $subdistrict = trim($_POST['subdistrict'] ?? '');
            $district    = trim($_POST['district']    ?? '');
            $province    = trim($_POST['province']    ?? '');
            $zipcode     = trim($_POST['zipcode']     ?? '');

            // อัปเดตข้อมูลที่อยู่ (ถ้า field ว่างก็เอาค่าเดิมมาใช้)
            $sql = "UPDATE users SET 
                        name = ?, 
                        phone = ?,
                        addr_house_no = COALESCE(NULLIF(?, ''), addr_house_no),
                        addr_subdistrict = COALESCE(NULLIF(?, ''), addr_subdistrict),
                        addr_district = COALESCE(NULLIF(?, ''), addr_district),
                        addr_province = COALESCE(NULLIF(?, ''), addr_province),
                        addr_zipcode = COALESCE(NULLIF(?, ''), addr_zipcode)";
            $params = [$name, $phone,
                       $house_no, $subdistrict, $district, $province, $zipcode];

            // เช็คว่ามีการอัปโหลดรูปโปรไฟล์ไหม
            if (isset($_FILES['profile_image']) && $_FILES['profile_image']['error'] === 0) {
                $img_path = uploadFile($_FILES['profile_image'], 'users', 'profile', $user_id);
                if ($img_path) {
                    $sql .= ", profile_image = ?";
                    $params[] = $img_path;
                } else {
                    $error = "อัปโหลดรูปโปรไฟล์ล้มเหลว (ตรวจสอบ Permission โฟลเดอร์ assets/uploads)";
                }
            }

            $sql .= " WHERE id = ?";
            $params[] = $user_id;

            if (!$error) {
                $stmt = $pdo->prepare($sql);
                $stmt->execute($params);
                $success = 'บันทึกข้อมูลส่วนตัวเรียบร้อยแล้ว';
            }
        }

        // 2. Update Bank Info
        if ($action == 'update_bank') {
            $sql = "UPDATE users SET bank_name=?, bank_account_name=?, bank_account_number=? WHERE id=?";
            $stmt = $pdo->prepare($sql);
            $stmt->execute([
                trim($_POST['bank_name']), 
                trim($_POST['bank_account_name']), 
                trim($_POST['bank_account_number']), 
                $user_id
            ]);
            $success = 'บันทึกบัญชีธนาคารแล้ว';
        }

        // 3. Update KYC (Seller Verification)
        if ($action == 'update_kyc') {
            $id_path = null;
            $book_path = null;
            
            if (isset($_FILES['id_card_image'])) {
                $res = uploadFile($_FILES['id_card_image'], 'kyc', 'idcard', $user_id);
                if ($res) $id_path = json_encode([$res]); 
            }
            
            if (isset($_FILES['book_bank_image'])) {
                $res = uploadFile($_FILES['book_bank_image'], 'kyc', 'bookbank', $user_id);
                if ($res) $book_path = json_encode([$res]);
            }

            if ($id_path || $book_path) {
                $sql = "UPDATE users SET is_verified = 0"; // Reset status to pending
                $params = [];

                if ($id_path) { $sql .= ", id_card_image = ?"; $params[] = $id_path; }
                if ($book_path) { $sql .= ", book_bank_image = ?"; $params[] = $book_path; }

                $sql .= " WHERE id = ?";
                $params[] = $user_id;

                $stmt = $pdo->prepare($sql);
                $stmt->execute($params);
                $success = 'อัปโหลดเอกสารเรียบร้อยแล้ว รอเจ้าหน้าที่ตรวจสอบ';
            } else {
                if (empty($_FILES['id_card_image']['name']) && empty($_FILES['book_bank_image']['name'])) {
                    $error = 'กรุณาเลือกไฟล์เอกสารที่ต้องการอัปโหลด';
                } else {
                    $error = 'เกิดข้อผิดพลาดในการอัปโหลดไฟล์ (ตรวจสอบชนิดไฟล์หรือขนาดไฟล์)';
                }
            }
        }

    } catch (PDOException $e) {
        $error = 'Database Error: ' . $e->getMessage();
    }
}


$page_title = "แก้ไขข้อมูลส่วนตัว";
require_once 'includes/header.php';



// Fetch Latest User Data
$stmt = $pdo->prepare("SELECT * FROM users WHERE id = ?");
$stmt->execute([$user_id]);
$user = $stmt->fetch();


// ใช้ ?? เพื่อป้องกัน Undefined Index กรณี Database เก่า
$u_is_verified = $user['is_verified'] ?? 0;
$u_id_card = $user['id_card_image'] ?? null;
$u_book_bank = $user['book_bank_image'] ?? null;
$u_profile_img = $user['profile_image'] ?? 'assets/images/no-image.png';


?>

<main class="bg-[#f8fafc] min-h-screen">
    <div class="w-full max-w-[1440px] mx-auto px-4 md:px-6 py-6 font-sans">
        
        <!-- Breadcrumb -->
        <nav class="flex items-center gap-2 text-sm text-gray-500 mb-6">
            <a href="index.php" class="hover:text-[#e60000] transition-colors">หน้าแรก</a>
            <span class="material-symbols-outlined text-[16px]">chevron_right</span>
            <span class="text-gray-800 font-medium">ข้อมูลส่วนตัว</span>
        </nav>
        
        <div class="flex flex-col lg:flex-row gap-8">
            
            <!-- Sidebar -->
            <aside class="hidden lg:block lg:w-1/4 flex-shrink-0">
                <?php require_once 'includes/user_sidebar.php'; ?>
            </aside>

            <!-- Main Content -->
            <div class="flex-1 lg:w-3/4 min-w-0 space-y-8">
                
                <!-- Alert Messages -->
                <?php if($success): ?>
                    <div class="bg-gray-50 text-gray-700 p-4 rounded-[20px] font-bold flex items-center gap-3 border border-gray-200">
                        <div class="w-8 h-8 bg-[#e60000] rounded-full flex items-center justify-center shrink-0">
                            <span class="material-symbols-outlined text-white text-lg">check</span>
                        </div>
                        <?php echo $success; ?>
                    </div>
                <?php endif; ?>

                <?php if($error): ?>
                    <div class="bg-red-50 text-[#e60000] p-4 rounded-[20px] font-bold flex items-center gap-3 border border-red-100">
                        <div class="w-8 h-8 bg-[#e60000] rounded-full flex items-center justify-center shrink-0">
                            <span class="material-symbols-outlined text-white text-lg">close</span>
                        </div>
                        <?php echo $error; ?>
                    </div>
                <?php endif; ?>
                
                <!-- ═══════════════════════════════════════════════════════════ -->
                <!-- CARD 1: ข้อมูลทั่วไป -->
                <!-- ═══════════════════════════════════════════════════════════ -->
                <div class="bg-white rounded-[24px] p-6 md:p-8 border border-gray-100 shadow-[0_4px_20px_rgba(0,0,0,0.03)]">
                    <h2 class="font-bold text-gray-900 text-xl mb-6 flex items-center gap-2">
                        <span class="material-symbols-outlined text-[#e60000]">person</span> 
                        ข้อมูลทั่วไป
                    </h2>
                    
                    <form method="POST" enctype="multipart/form-data" class="space-y-6">
                        <input type="hidden" name="action" value="update_info">
                        
                        <!-- Profile Image -->
                        <div class="flex items-center gap-6">
                            <div class="relative group cursor-pointer shrink-0">
                                <div class="w-24 h-24 rounded-full bg-gray-100 overflow-hidden border-2 border-dashed border-gray-300 group-hover:border-[#e60000] transition-all">
                                    <img id="preview_profile" src="<?php echo htmlspecialchars($u_profile_img); ?>" 
                                         class="w-full h-full object-cover" 
                                         onerror="this.src='assets/images/no-image.png'">
                                </div>
                                <div class="absolute inset-0 rounded-full bg-black/40 opacity-0 group-hover:opacity-100 transition-all flex items-center justify-center">
                                    <span class="material-symbols-outlined text-white">photo_camera</span>
                                </div>
                                <input type="file" name="profile_image" class="absolute inset-0 opacity-0 cursor-pointer" 
                                       onchange="document.getElementById('preview_profile').src = window.URL.createObjectURL(this.files[0])" accept="image/*">
                            </div>
                            <div>
                                <p class="font-bold text-gray-900">รูปโปรไฟล์</p>
                                <p class="text-xs text-gray-400 mb-2">คลิกที่รูปเพื่ออัปโหลดใหม่</p>
                                <label class="text-xs bg-gray-100 hover:bg-gray-200 text-gray-600 px-4 py-2 rounded-full cursor-pointer transition-colors inline-flex items-center gap-1.5 font-bold">
                                    <span class="material-symbols-outlined text-sm">upload</span>
                                    เลือกรูปภาพ
                                    <input type="file" name="profile_image" class="hidden" 
                                           onchange="document.getElementById('preview_profile').src = window.URL.createObjectURL(this.files[0])" accept="image/*">
                                </label>
                            </div>
                        </div>

                        <!-- Name & Phone -->
                        <div class="grid grid-cols-1 md:grid-cols-2 gap-6">
                            <div>
                                <label class="block text-xs font-bold text-gray-500 mb-2 ml-3">ชื่อ-นามสกุล</label>
                                <input type="text" name="name" value="<?php echo htmlspecialchars($user['name']); ?>" required 
                                       class="w-full bg-gray-100 border-none rounded-full px-6 py-3 focus:ring-2 focus:ring-[#e60000] focus:bg-white transition-all" placeholder="ชื่อ-นามสกุล">
                            </div>
                            <div>
                                <label class="block text-xs font-bold text-gray-500 mb-2 ml-3">เบอร์โทรศัพท์</label>
                                <input type="tel" name="phone" value="<?php echo htmlspecialchars($user['phone'] ?? ''); ?>" 
                                       class="w-full bg-gray-100 border-none rounded-full px-6 py-3 focus:ring-2 focus:ring-[#e60000] focus:bg-white transition-all" placeholder="เบอร์โทรศัพท์">
                            </div>
                        </div>
                        
                        <!-- ที่อยู่จัดส่ง -->
                        <div class="space-y-4">
                            <label class="block text-xs font-bold text-gray-500 ml-3">ที่อยู่จัดส่งสินค้า</label>

                            <!-- บ้านเลขที่ -->
                            <textarea name="house_no" rows="2"
                                      placeholder="บ้านเลขที่ / อาคาร / หมู่บ้าน / ซอย"
                                      class="w-full bg-gray-100 border-none rounded-[20px] px-6 py-4 text-sm focus:ring-2 focus:ring-[#e60000] focus:bg-white transition-all resize-none"><?php echo htmlspecialchars($user['addr_house_no'] ?? ''); ?></textarea>

                            <!-- Autocomplete ตำบล/อำเภอ/จังหวัด/ไปรษณีย์ -->
                            <div class="bg-gray-50 rounded-[20px] p-4 space-y-4">
                                <p class="text-[10px] font-black text-gray-400 uppercase tracking-widest flex items-center gap-1.5">
                                    <span class="material-symbols-outlined text-sm text-[#e60000]">search</span>
                                    พิมพ์ตำบล ระบบจะกรอกให้อัตโนมัติ
                                </p>
                                <div class="relative">
                                    <input type="text" id="pr_subdistrict_input" name="subdistrict"
                                           value="<?php echo htmlspecialchars($user['addr_subdistrict'] ?? ''); ?>"
                                           placeholder="ค้นหาตำบล/แขวง..." autocomplete="off"
                                           class="w-full bg-white border-none rounded-full px-6 py-3 text-sm focus:ring-2 focus:ring-[#e60000] transition-all">
                                    <div id="pr_dropdown" class="absolute left-0 right-0 top-full mt-2 bg-white border border-gray-100 rounded-[20px] shadow-xl z-50 hidden max-h-52 overflow-y-auto text-sm"></div>
                                </div>
                                <div class="grid grid-cols-1 md:grid-cols-3 gap-3">
                                    <div>
                                        <label class="text-[10px] font-bold text-gray-400 mb-1.5 block ml-3">อำเภอ/เขต</label>
                                        <input type="text" id="pr_district" name="district"
                                               value="<?php echo htmlspecialchars($user['addr_district'] ?? ''); ?>"
                                               placeholder="อำเภอ/เขต"
                                               class="w-full bg-white border-none rounded-full px-5 py-2.5 text-sm focus:ring-2 focus:ring-[#e60000] transition-all">
                                    </div>
                                    <div>
                                        <label class="text-[10px] font-bold text-gray-400 mb-1.5 block ml-3">จังหวัด</label>
                                        <input type="text" id="pr_province" name="province"
                                               value="<?php echo htmlspecialchars($user['addr_province'] ?? ''); ?>"
                                               placeholder="จังหวัด"
                                               class="w-full bg-white border-none rounded-full px-5 py-2.5 text-sm focus:ring-2 focus:ring-[#e60000] transition-all">
                                    </div>
                                    <div>
                                        <label class="text-[10px] font-bold text-gray-400 mb-1.5 block ml-3">รหัสไปรษณีย์</label>
                                        <input type="text" id="pr_zipcode" name="zipcode"
                                               value="<?php echo htmlspecialchars($user['addr_zipcode'] ?? ''); ?>"
                                               placeholder="รหัสไปรษณีย์" maxlength="5"
                                               class="w-full bg-white border-none rounded-full px-5 py-2.5 text-sm focus:ring-2 focus:ring-[#e60000] transition-all">
                                    </div>
                                </div>
                            </div>
                        </div>
                        
                        <!-- Submit Button -->
                        <div class="text-right pt-2">
                            <button type="submit" class="bg-[#e60000] text-white px-8 py-2.5 rounded-full font-bold  hover:bg-red-700 transition-all transform hover:-translate-y-0.5 inline-flex items-center gap-2">
                                <span class="material-symbols-outlined text-lg">save</span>
                                บันทึกข้อมูล
                            </button>
                        </div>
                    </form>
                </div>

                <?php if($user['role'] == 'seller'): ?>
                <!-- ═══════════════════════════════════════════════════════════ -->
                <!-- CARD 2: ยืนยันตัวตน (KYC) - เฉพาะ Seller -->
                <!-- ═══════════════════════════════════════════════════════════ -->
                <div class="bg-white rounded-[24px] p-6 md:p-8 border border-gray-100 shadow-[0_4px_20px_rgba(0,0,0,0.03)]">
                    <h2 class="font-bold text-gray-900 text-xl mb-6 flex items-center gap-2">
                        <span class="material-symbols-outlined text-[#e60000]">verified_user</span> 
                        ยืนยันตัวตน (KYC)
                    </h2>
                    
                    <!-- Status Badge -->
                    <div class="mb-6">
                        <?php if($u_is_verified): ?>
                            <div class="bg-gray-50 text-gray-700 p-4 rounded-[20px] flex gap-3 border border-gray-200">
                                <div class="w-10 h-10 bg-[#e60000] rounded-full flex items-center justify-center shrink-0">
                                    <span class="material-symbols-outlined text-white">verified</span>
                                </div>
                                <div>
                                    <p class="font-bold">ยืนยันตัวตนแล้ว</p>
                                    <p class="text-xs text-gray-500">บัญชีของคุณสามารถใช้งานฟีเจอร์ฝากขายได้เต็มรูปแบบ</p>
                                </div>
                            </div>
                        <?php else: ?>
                            <div class="bg-gray-50 text-gray-600 p-4 rounded-[20px] flex gap-3 border border-gray-200">
                                <div class="w-10 h-10 bg-gray-300 rounded-full flex items-center justify-center shrink-0">
                                    <span class="material-symbols-outlined text-white">pending</span>
                                </div>
                                <div>
                                    <p class="font-bold text-gray-700">รอตรวจสอบ / ยังไม่ยืนยัน</p>
                                    <p class="text-xs text-gray-500">กรุณาอัปโหลดเอกสารเพื่อเปิดใช้งานระบบฝากขาย</p>
                                </div>
                            </div>
                        <?php endif; ?>
                    </div>

                    <form method="POST" enctype="multipart/form-data" class="grid grid-cols-1 md:grid-cols-2 gap-6">
                        <input type="hidden" name="action" value="update_kyc">
                        
                        <!-- บัตรประชาชน -->
                        <div class="p-5 bg-gray-50 rounded-[20px] border-2 border-dashed border-gray-300 hover:border-[#e60000] transition-colors text-center group">
                            <div class="w-12 h-12 mx-auto mb-3 bg-gray-200 group-hover:bg-[#e60000] rounded-full flex items-center justify-center transition-colors">
                                <span class="material-symbols-outlined text-gray-500 group-hover:text-white transition-colors">badge</span>
                            </div>
                            <p class="font-bold mb-3 text-gray-700">บัตรประชาชน</p>
                            <?php if($img = getFirstImage($u_id_card)): ?>
                                <img src="<?php echo $img; ?>" class="h-28 mx-auto rounded-xl mb-3 border border-gray-200 bg-white object-cover" onerror="this.src='assets/images/no-image.png'">
                                <span class="text-xs text-gray-600 font-bold bg-gray-200 px-3 py-1 rounded-full inline-flex items-center gap-1">
                                    <span class="material-symbols-outlined text-sm text-[#e60000]">check_circle</span>
                                    มีไฟล์แล้ว
                                </span>
                            <?php else: ?>
                                <div class="h-28 flex items-center justify-center text-gray-300 mb-3">
                                    <span class="material-symbols-outlined text-4xl">image</span>
                                </div>
                            <?php endif; ?>
                            <label class="mt-4 block">
                                <span class="text-xs bg-gray-100 hover:bg-gray-200 text-gray-600 px-4 py-2 rounded-full cursor-pointer transition-colors inline-flex items-center gap-1.5 font-bold">
                                    <span class="material-symbols-outlined text-sm">upload</span>
                                    เลือกไฟล์
                                </span>
                                <input type="file" name="id_card_image" class="hidden" accept="image/*">
                            </label>
                        </div>
                        
                        <!-- หน้าสมุดบัญชี -->
                        <div class="p-5 bg-gray-50 rounded-[20px] border-2 border-dashed border-gray-300 hover:border-[#e60000] transition-colors text-center group">
                            <div class="w-12 h-12 mx-auto mb-3 bg-gray-200 group-hover:bg-[#e60000] rounded-full flex items-center justify-center transition-colors">
                                <span class="material-symbols-outlined text-gray-500 group-hover:text-white transition-colors">account_balance</span>
                            </div>
                            <p class="font-bold mb-3 text-gray-700">หน้าสมุดบัญชี</p>
                            <?php if($img = getFirstImage($u_book_bank)): ?>
                                <img src="<?php echo $img; ?>" class="h-28 mx-auto rounded-xl mb-3 border border-gray-200 bg-white object-cover" onerror="this.src='assets/images/no-image.png'">
                                <span class="text-xs text-gray-600 font-bold bg-gray-200 px-3 py-1 rounded-full inline-flex items-center gap-1">
                                    <span class="material-symbols-outlined text-sm text-[#e60000]">check_circle</span>
                                    มีไฟล์แล้ว
                                </span>
                            <?php else: ?>
                                <div class="h-28 flex items-center justify-center text-gray-300 mb-3">
                                    <span class="material-symbols-outlined text-4xl">image</span>
                                </div>
                            <?php endif; ?>
                            <label class="mt-4 block">
                                <span class="text-xs bg-gray-100 hover:bg-gray-200 text-gray-600 px-4 py-2 rounded-full cursor-pointer transition-colors inline-flex items-center gap-1.5 font-bold">
                                    <span class="material-symbols-outlined text-sm">upload</span>
                                    เลือกไฟล์
                                </span>
                                <input type="file" name="book_bank_image" class="hidden" accept="image/*">
                            </label>
                        </div>
                        
                        <!-- Submit Button -->
                        <div class="md:col-span-2 text-right pt-2">
                            <button type="submit" class="bg-[#e60000] text-white px-8 py-2.5 rounded-full font-bold  hover:bg-red-700 transition-all transform hover:-translate-y-0.5 inline-flex items-center gap-2">
                                <span class="material-symbols-outlined text-lg">upload_file</span>
                                อัปโหลดเอกสาร
                            </button>
                        </div>
                    </form>
                </div>
                
                <!-- ═══════════════════════════════════════════════════════════ -->
                <!-- CARD 3: บัญชีรับเงิน - เฉพาะ Seller -->
                <!-- ═══════════════════════════════════════════════════════════ -->
                <div class="bg-white rounded-[24px] p-6 md:p-8 border border-gray-100 shadow-[0_4px_20px_rgba(0,0,0,0.03)]">
                    <h2 class="font-bold text-gray-900 text-xl mb-6 flex items-center gap-2">
                        <span class="material-symbols-outlined text-[#e60000]">account_balance_wallet</span> 
                        บัญชีรับเงิน
                    </h2>
                    
                    <form method="POST" class="space-y-6">
                        <input type="hidden" name="action" value="update_bank">
                        
                        <div class="grid grid-cols-1 md:grid-cols-2 gap-6">
                            <div>
                                <label class="block text-xs font-bold text-gray-500 mb-2 ml-3">ธนาคาร</label>
                                <select name="bank_name" class="w-full bg-gray-100 border-none rounded-full px-6 py-3 font-bold cursor-pointer focus:ring-2 focus:ring-[#e60000] focus:bg-white transition-all">
                                    <option value="">-- เลือกธนาคาร --</option>
                                    <?php 
                                    $banks = ['กสิกรไทย (KBANK)', 'ไทยพาณิชย์ (SCB)', 'กรุงเทพ (BBL)', 'กรุงไทย (KTB)', 'กรุงศรี (BAY)', 'ออมสิน (GSB)', 'ทหารไทยธนชาต (TTB)'];
                                    foreach($banks as $b) { 
                                        $sel = ($user['bank_name'] == $b) ? 'selected' : '';
                                        echo "<option value='$b' $sel>$b</option>"; 
                                    } 
                                    ?>
                                </select>
                            </div>
                            <div>
                                <label class="block text-xs font-bold text-gray-500 mb-2 ml-3">เลขที่บัญชี</label>
                                <input type="text" name="bank_account_number" value="<?php echo htmlspecialchars($user['bank_account_number'] ?? ''); ?>" 
                                       class="w-full bg-gray-100 border-none rounded-full px-6 py-3 font-mono focus:ring-2 focus:ring-[#e60000] focus:bg-white transition-all" placeholder="xxx-x-xxxxx-x">
                            </div>
                        </div>
                        
                        <div>
                            <label class="block text-xs font-bold text-gray-500 mb-2 ml-3">ชื่อบัญชี</label>
                            <input type="text" name="bank_account_name" value="<?php echo htmlspecialchars($user['bank_account_name'] ?? ''); ?>" 
                                   class="w-full bg-gray-100 border-none rounded-full px-6 py-3 focus:ring-2 focus:ring-[#e60000] focus:bg-white transition-all" placeholder="ชื่อ-นามสกุลเจ้าของบัญชี">
                        </div>
                        
                        <!-- Submit Button -->
                        <div class="text-right pt-2">
                            <button type="submit" class="bg-[#e60000] text-white px-8 py-2.5 rounded-full font-bold  hover:bg-red-700 transition-all transform hover:-translate-y-0.5 inline-flex items-center gap-2">
                                <span class="material-symbols-outlined text-lg">save</span>
                                บันทึกบัญชี
                            </button>
                        </div>
                    </form>
                </div>
                <?php endif; ?>

            </div>
        </div>
    </div>
</main>

<script>
// ── Profile: Thai Address Autocomplete ─────────────────────
let _prTimer = null;
const _prInput = document.getElementById('pr_subdistrict_input');
const _prDrop  = document.getElementById('pr_dropdown');

if (_prInput) {
    _prInput.addEventListener('input', function() {
        const q = this.value.trim();
        _prDrop.innerHTML = '';
        clearTimeout(_prTimer);
        if (q.length < 2) { _prDrop.classList.add('hidden'); return; }

        _prDrop.innerHTML = '<div class="px-4 py-3 text-xs text-gray-400 flex items-center gap-2"><span class="material-symbols-outlined text-sm animate-spin">progress_activity</span>กำลังค้นหา...</div>';
        _prDrop.classList.remove('hidden');

        _prTimer = setTimeout(() => {
            fetch('address_search.php?q=' + encodeURIComponent(q))
            .then(r => r.json())
            .then(results => {
                _prDrop.innerHTML = '';
                if (!results.length) { _prDrop.innerHTML = '<div class="px-4 py-3 text-xs text-gray-400">ไม่พบผลลัพธ์</div>'; return; }
                results.forEach(r => {
                    const item = document.createElement('div');
                    item.className = 'px-4 py-2.5 hover:bg-red-50 cursor-pointer border-b border-gray-50 last:border-0 transition-colors';
                    item.innerHTML =
                        '<span class="font-bold text-gray-800 text-sm">' + r.subdistrict + '</span>' +
                        '<span class="text-gray-400 text-xs ml-2">' + r.district + ' · ' + r.province +
                        ' · <span class="font-mono font-bold text-gray-600">' + r.zipcode + '</span></span>';
                    item.addEventListener('mousedown', function(e) {
                        e.preventDefault();
                        _prInput.value = r.subdistrict;
                        document.getElementById('pr_district').value = r.district;
                        document.getElementById('pr_province').value = r.province;
                        document.getElementById('pr_zipcode').value  = r.zipcode;
                        _prDrop.classList.add('hidden');
                    });
                    _prDrop.appendChild(item);
                });
            })
            .catch(() => { _prDrop.innerHTML = '<div class="px-4 py-3 text-xs text-[#e60000]">เกิดข้อผิดพลาด</div>'; });
        }, 250);
    });
    document.addEventListener('click', function(e) {
        if (!_prInput.contains(e.target) && !_prDrop.contains(e.target)) _prDrop.classList.add('hidden');
    });
}
</script>

<!-- Mobile Bottom Nav -->
<div class="lg:hidden fixed bottom-0 left-0 right-0 bg-white border-t border-gray-100 p-2 z-50 flex justify-around pb-safe shadow-[0_-5px_20px_rgba(0,0,0,0.03)]">
    <a href="dashboard.php" class="flex flex-col items-center p-2 text-gray-400 hover:text-[#e60000] transition-colors">
        <span class="material-symbols-outlined">dashboard</span>
        <span class="text-[10px] font-bold mt-1">ภาพรวม</span>
    </a>
    <a href="orders.php" class="flex flex-col items-center p-2 text-gray-400 hover:text-[#e60000] transition-colors">
        <span class="material-symbols-outlined">receipt_long</span>
        <span class="text-[10px] font-bold mt-1">คำสั่งซื้อ</span>
    </a>
    <a href="my-garage.php" class="flex flex-col items-center p-2 text-gray-400 hover:text-[#e60000] transition-colors">
        <span class="material-symbols-outlined">two_wheeler</span>
        <span class="text-[10px] font-bold mt-1">รถของฉัน</span>
    </a>
    <a href="profile.php" class="flex flex-col items-center p-2 text-[#e60000]">
        <span class="material-symbols-outlined">person</span>
        <span class="text-[10px] font-bold mt-1">โปรไฟล์</span>
    </a>
</div>

<?php require_once 'includes/footer.php'; ?>