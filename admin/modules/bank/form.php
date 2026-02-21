<?php
// GPFF/admin/modules/bank/form.php
session_start();
require_once '../../../config/database.php';
require_once '../../includes/header.php';

if (!isset($_SESSION['admin_id'])) { header("Location: ../../login.php"); exit(); }

$id = $_GET['id'] ?? 0;
$bank = ['bank_name'=>'','account_name'=>'','account_number'=>'','branch'=>'','logo'=>'','qr_code'=>'','is_active'=>1];

if ($id) {
    $stmt = $pdo->prepare("SELECT * FROM shop_bank_accounts WHERE id = ?");
    $stmt->execute([$id]);
    $bank = $stmt->fetch(PDO::FETCH_ASSOC);
    if(!$bank) { echo "<script>window.location='index.php';</script>"; exit; }
}
?>

<style>
    .input-modern {
        background-color: #f3f4f6; border: none; border-radius: 9999px; padding: 12px 20px;
        width: 100%; transition: all 0.2s ease; font-weight: 500; color: #374151;
    }
    .input-modern:focus { background-color: #ffffff; box-shadow: 0 0 0 2px #e60000; outline: none; }
    
    .form-card { background: white; border-radius: 16px; padding: 24px; margin-bottom: 24px; }
    .form-section-title { font-size: 1.1rem; font-weight: 800; color: #1f2937; margin-bottom: 20px; display: flex; align-items: center; gap: 8px; }
    .form-section-title .material-symbols-outlined { color: #9ca3af; }

    label { font-size: 0.75rem; font-weight: 700; color: #9ca3af; text-transform: uppercase; margin-bottom: 6px; display: block; margin-left: 10px; }
    
    @keyframes fade-in { from { opacity: 0; transform: scale(0.95); } to { opacity: 1; transform: scale(1); } }
</style>

<div class="p-6 max-w-7xl mx-auto">
    
    <div class="flex justify-between items-center mb-8 sticky top-4 z-20 bg-white/80 backdrop-blur p-4 rounded-full border border-gray-100">
        <div class="flex items-center gap-3">
            <a href="index.php" class="w-10 h-10 rounded-full bg-gray-100 flex items-center justify-center text-gray-500 hover:text-[#e60000] transition-colors">
                <span class="material-symbols-outlined">arrow_back</span>
            </a>
            <h1 class="text-xl font-black text-gray-800"><?php echo $id ? 'แก้ไขบัญชีธนาคาร' : 'เพิ่มบัญชีใหม่'; ?></h1>
        </div>
        <button type="button" onclick="saveBank()" id="btnSave" class="bg-[#e60000] hover:bg-red-700 text-white px-8 py-2.5 rounded-full font-bold transition-all flex items-center gap-2">
            <span class="material-symbols-outlined">save</span> บันทึก
        </button>
    </div>

    <form id="bankForm" class="grid grid-cols-1 lg:grid-cols-3 gap-8">
        <input type="hidden" name="id" value="<?php echo $id; ?>">
        <input type="hidden" name="action" value="save">

        <div class="lg:col-span-2 space-y-6">
            
            <div class="form-card">
                <div class="form-section-title"><span class="material-symbols-outlined">account_balance</span> ข้อมูลบัญชี</div>
                <div class="space-y-4">
                    <div>
                        <label>ชื่อธนาคาร <span class="text-red-500">*</span></label>
                        <input type="text" name="bank_name" class="input-modern" value="<?php echo htmlspecialchars($bank['bank_name']); ?>" required placeholder="เช่น ธนาคารกสิกรไทย">
                    </div>
                    <div class="grid grid-cols-1 md:grid-cols-2 gap-6">
                        <div>
                            <label>เลขที่บัญชี <span class="text-red-500">*</span></label>
                            <input type="text" name="account_number" class="input-modern font-mono tracking-wider" value="<?php echo htmlspecialchars($bank['account_number']); ?>" required placeholder="XXX-X-XXXXX-X">
                        </div>
                        <div>
                            <label>ชื่อเจ้าของบัญชี <span class="text-red-500">*</span></label>
                            <input type="text" name="account_name" class="input-modern" value="<?php echo htmlspecialchars($bank['account_name']); ?>" required placeholder="เช่น บจก. จีพี พาร์ท">
                        </div>
                    </div>
                </div>
            </div>

            <div class="form-card">
                <div class="form-section-title"><span class="material-symbols-outlined">store</span> ข้อมูลสาขา</div>
                <div>
                    <label>สาขา (ถ้ามี)</label>
                    <input type="text" name="branch" class="input-modern" value="<?php echo htmlspecialchars($bank['branch']); ?>" placeholder="เช่น สาขาสยามพารากอน">
                </div>
            </div>

        </div>

        <div class="space-y-6">
            
            <div class="form-card">
                <div class="form-section-title"><span class="material-symbols-outlined">image</span> โลโก้ธนาคาร</div>
                
                <div class="border-2 border-dashed border-gray-300 rounded-3xl p-6 text-center cursor-pointer hover:border-[#e60000] hover:bg-red-50 transition-all relative overflow-hidden group" id="uploadArea">
                    <input type="file" name="logo" id="fileInput" accept="image/*" class="hidden" onchange="previewImage(this)">
                    
                    <div id="previewContainer" class="<?php echo $bank['logo'] ? '' : 'hidden'; ?>">
                        <img id="logoPreview" src="<?php echo $bank['logo'] ? '../../../'.$bank['logo'] : ''; ?>" class="w-24 h-24 object-contain mx-auto mb-2 rounded-xl shadow-sm bg-white p-2">
                        <p class="text-xs text-green-600 font-bold">เลือกรูปแล้ว</p>
                    </div>

                    <div id="placeholderContainer" class="<?php echo $bank['logo'] ? 'hidden' : ''; ?>">
                        <span class="material-symbols-outlined text-3xl text-gray-300 group-hover:text-[#e60000] transition-colors">cloud_upload</span>
                        <p class="text-xs text-gray-400 mt-1">คลิกเพื่ออัปโหลดโลโก้</p>
                    </div>
                </div>
            </div>

            <div class="form-card">
                <div class="form-section-title"><span class="material-symbols-outlined">qr_code_scanner</span> QR Code ชำระเงิน</div>
                
                <div class="border-2 border-dashed border-gray-300 rounded-3xl p-6 text-center cursor-pointer hover:border-green-500 hover:bg-green-50 transition-all relative overflow-hidden group" id="uploadQRArea">
                    <input type="file" name="qr_code" id="qrInput" accept="image/*" class="hidden" onchange="previewQR(this)">
                    
                    <div id="qrPreviewContainer" class="<?php echo $bank['qr_code'] ? '' : 'hidden'; ?>">
                        <img id="qrPreview" src="<?php echo $bank['qr_code'] ? '../../../'.$bank['qr_code'] : ''; ?>" class="w-32 h-32 object-contain mx-auto mb-2 rounded-xl  bg-white p-2  ">
                    </div>

                    <div id="qrPlaceholderContainer" class="<?php echo $bank['qr_code'] ? 'hidden' : ''; ?>">
                        <span class="material-symbols-outlined text-4xl text-gray-300 group-hover:text-green-500 transition-colors">qr_code_2</span>
                        <p class="text-xs text-gray-400 mt-2">คลิกเพื่ออัปโหลด QR Code</p>
                        <p class="text-[10px] text-gray-400 mt-1">(สำหรับลูกค้าสแกนจ่าย)</p>
                    </div>
                </div>
            </div>

            <div class="form-card">
                <div class="form-section-title"><span class="material-symbols-outlined text-gray-600">tune</span> ตั้งค่า</div>
                <div class="space-y-4">
                    <label class="flex items-center gap-3 cursor-pointer p-4 rounded-2xl border border-blue-100 bg-blue-50/50 hover:bg-blue-50 transition-colors">
                        <input type="checkbox" name="is_active" value="1" <?php echo ($bank['is_active'] ?? 1) ? 'checked' : ''; ?> class="w-5 h-5 text-blue-600 rounded-full border-gray-300 focus:ring-blue-500">
                        <div>
                            <span class="font-bold text-gray-800 text-sm block">เปิดใช้งาน</span>
                            <span class="text-xs text-gray-500">แสดงบัญชีนี้ให้ลูกค้าเห็น</span>
                        </div>
                    </label>
                </div>
            </div>

        </div>
    </form>
</div>

<!-- Success Modal -->
<div id="successModal" class="fixed inset-0 z-50 hidden">
    <div class="absolute inset-0 bg-black/50 backdrop-blur-sm" onclick="continueEditing()"></div>
    <div class="flex items-center justify-center min-h-screen p-4">
        <div class="relative bg-white rounded-2xl p-8 max-w-md w-full text-center" style="animation: fade-in 0.2s ease-out;">
            <div class="w-16 h-16 bg-emerald-100 rounded-full flex items-center justify-center mx-auto mb-4">
                <span class="material-symbols-outlined text-3xl text-emerald-600">check_circle</span>
            </div>
            <h3 class="text-xl font-bold text-gray-800 mb-2">บันทึกสำเร็จ!</h3>
            <p class="text-gray-500 mb-6">ข้อมูลบัญชีธนาคารถูกบันทึกเรียบร้อยแล้ว</p>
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

<script src="https://cdn.jsdelivr.net/npm/sweetalert2@11"></script>
<script>
let savedBankId = null;

// Click to Upload Logo
document.getElementById('uploadArea').addEventListener('click', () => document.getElementById('fileInput').click());

// Click to Upload QR Code
document.getElementById('uploadQRArea').addEventListener('click', () => document.getElementById('qrInput').click());

function previewImage(input) {
    if (input.files && input.files[0]) {
        var reader = new FileReader();
        reader.onload = function(e) {
            document.getElementById('logoPreview').src = e.target.result;
            document.getElementById('previewContainer').classList.remove('hidden');
            document.getElementById('placeholderContainer').classList.add('hidden');
        }
        reader.readAsDataURL(input.files[0]);
    }
}

function previewQR(input) {
    if (input.files && input.files[0]) {
        var reader = new FileReader();
        reader.onload = function(e) {
            document.getElementById('qrPreview').src = e.target.result;
            document.getElementById('qrPreviewContainer').classList.remove('hidden');
            document.getElementById('qrPlaceholderContainer').classList.add('hidden');
        }
        reader.readAsDataURL(input.files[0]);
    }
}

function saveBank() {
    const btn = document.getElementById('btnSave');
    const form = document.getElementById('bankForm');
    
    // Validate
    if(!form.bank_name.value || !form.account_number.value || !form.account_name.value) {
        Swal.fire({ icon: 'warning', title: 'กรุณากรอกข้อมูล', text: 'ชื่อธนาคาร, เลขบัญชี และชื่อบัญชี ห้ามเว้นว่าง' });
        return;
    }

    btn.disabled = true; 
    btn.innerHTML = '<span class="material-symbols-outlined animate-spin">sync</span> กำลังบันทึก...';
    
    const formData = new FormData(form);
    
    fetch('api.php', { method: 'POST', body: formData })
    .then(res => res.json())
    .then(data => {
        if(data.success) {
            savedBankId = data.id || formData.get('id');
            showSuccessPopup();
        } else {
            Swal.fire({ icon: 'error', title: 'ผิดพลาด', text: data.message });
            btn.disabled = false; 
            btn.innerHTML = '<span class="material-symbols-outlined">save</span> บันทึก';
        }
    })
    .catch(err => {
        console.error(err);
        btn.disabled = false; 
        btn.innerHTML = '<span class="material-symbols-outlined">save</span> บันทึก';
    });
}

function showSuccessPopup() {
    document.getElementById('successModal').classList.remove('hidden');
}

function continueEditing() {
    document.getElementById('successModal').classList.add('hidden');
    if (savedBankId) {
        window.location.href = 'form.php?id=' + savedBankId;
    } else {
        location.reload();
    }
}

function goToList() {
    window.location.href = 'index.php';
}
</script>

<?php require_once '../../includes/footer.php'; ?>