<?php
// admin/modules/brands/form.php
session_start();
require_once '../../../config/database.php';
require_once '../../includes/header.php';
if (!isset($_SESSION['admin_logged_in'])) { header("Location: ../../login.php"); exit(); }

$id = $_GET['id'] ?? '';
$data = ['name' => '', 'image' => ''];
$title = "เพิ่มแบรนด์ใหม่";

if ($id) {
    $stmt = $pdo->prepare("SELECT * FROM brands WHERE id = ?");
    $stmt->execute([$id]);
    $data = $stmt->fetch(PDO::FETCH_ASSOC);
    $title = "แก้ไขแบรนด์";
}
?>

<div class="p-6 bg-[#f8fafc] min-h-screen flex justify-center">
    <div class="w-full max-w-2xl">
        <div class="flex items-center gap-4 mb-6">
            <a href="index.php" class="w-10 h-10 rounded-full bg-gray-100 flex items-center justify-center text-gray-500 hover:bg-gray-200 transition-all">
                <span class="material-symbols-outlined">arrow_back</span>
            </a>
            <h1 class="text-2xl font-black text-gray-800 tracking-tight"><?php echo $title; ?></h1>
        </div>

        <div class="bg-white p-8 rounded-2xl">
            <form id="formData" onsubmit="saveData(event)" enctype="multipart/form-data">
                <input type="hidden" name="id" value="<?php echo $id; ?>">
                
                <div class="space-y-8">
                    <div>
                        <label class="block text-xs font-bold text-gray-400 uppercase tracking-wider mb-2 ml-4">ชื่อแบรนด์</label>
                        <input type="text" name="name" value="<?php echo $data['name']; ?>" required
                               class="w-full bg-gray-100 border-none rounded-full px-6 py-3 text-sm font-medium text-gray-700 focus:ring-2 focus:ring-[#e60000] focus:bg-white outline-none transition-all"
                               placeholder="เช่น Yamaha, Honda, Brembo">
                    </div>

                    <div>
                        <label class="block text-xs font-bold text-gray-400 uppercase tracking-wider mb-3 ml-4">โลโก้แบรนด์</label>
                        <div class="flex items-start gap-6">
                            <div class="w-24 h-24 rounded-2xl bg-gray-50 border-2 border-dashed border-gray-200 flex items-center justify-center overflow-hidden relative group">
                                <img id="preview" src="<?php echo $data['image'] ? '../../../'.$data['image'] : '../../../assets/images/no-image.png'; ?>" 
                                     class="w-full h-full object-contain p-2 transition-all">
                            </div>
                            
                            <div class="flex-1">
                                <label class="cursor-pointer bg-gray-100 hover:bg-gray-200 text-gray-600 text-sm font-bold py-3 px-6 rounded-full inline-flex items-center gap-2 transition-all">
                                    <span class="material-symbols-outlined">cloud_upload</span>
                                    เลือกรูปภาพ
                                    <input type="file" name="image" class="hidden" accept="image/*" onchange="previewImage(this)">
                                </label>
                                <p class="text-xs text-gray-400 mt-2 ml-2">รองรับไฟล์ JPG, PNG (แนะนำพื้นหลังโปร่งใส)</p>
                            </div>
                        </div>
                    </div>
                </div>

                <div class="mt-10 pt-6 border-t border-gray-100 flex justify-end gap-3">
                    <a href="index.php" class="px-6 py-3 rounded-full text-sm font-bold text-gray-500 bg-gray-100 hover:bg-gray-200 transition-all">ยกเลิก</a>
                    <button type="submit" id="btnSave" class="px-8 py-3 rounded-full text-sm font-bold text-white bg-[#e60000] hover:bg-red-700 transition-all flex items-center gap-2">
                        <span class="material-symbols-outlined text-sm">save</span> บันทึกข้อมูล
                    </button>
                </div>
            </form>
        </div>
    </div>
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
            <p class="text-gray-500 mb-6">ข้อมูลแบรนด์ถูกบันทึกเรียบร้อยแล้ว</p>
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

<script>
let savedBrandId = null;

// ฟังก์ชันแสดงตัวอย่างรูปภาพเมื่อเลือกไฟล์
function previewImage(input) {
    if (input.files && input.files[0]) {
        var reader = new FileReader();
        reader.onload = function(e) {
            document.getElementById('preview').src = e.target.result;
        }
        reader.readAsDataURL(input.files[0]);
    }
}

function saveData(e) {
    e.preventDefault();
    const formData = new FormData(document.getElementById('formData'));
    
    const btn = document.getElementById('btnSave');
    const originalText = btn.innerHTML;
    btn.innerHTML = '<span class="material-symbols-outlined animate-spin text-sm">sync</span> กำลังบันทึก...';
    btn.disabled = true;

    fetch('api.php?action=save', {
        method: 'POST',
        body: formData
    })
    .then(res => res.json())
    .then(data => {
        if(data.success) {
            savedBrandId = data.id || formData.get('id');
            showSuccessPopup();
        } else {
            alert('Error: ' + data.message);
            btn.innerHTML = originalText;
            btn.disabled = false;
        }
    })
    .catch(err => {
        alert('เกิดข้อผิดพลาดในการเชื่อมต่อ');
        console.error(err);
        btn.innerHTML = originalText;
        btn.disabled = false;
    });
}

function showSuccessPopup() {
    document.getElementById('successModal').classList.remove('hidden');
}

function continueEditing() {
    document.getElementById('successModal').classList.add('hidden');
    if (savedBrandId) {
        window.location.href = 'form.php?id=' + savedBrandId;
    } else {
        location.reload();
    }
}

function goToList() {
    window.location.href = 'index.php';
}
</script>

<?php require_once '../../includes/footer.php'; ?>