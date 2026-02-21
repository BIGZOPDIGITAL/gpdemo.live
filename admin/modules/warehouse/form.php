<?php
$page_title = 'จัดการตำแหน่งจัดเก็บ';
require_once '../../includes/header.php';

if (!isset($_SESSION['admin_logged_in'])) { 
    header("Location: ../../login.php"); 
    exit(); 
}

$id = isset($_GET['id']) ? (int)$_GET['id'] : 0;
$loc = ['zone' => '', 'shelf' => '', 'bin' => '', 'status' => 'empty', 'notes' => ''];

if ($id > 0) {
    $stmt = $pdo->prepare("SELECT * FROM warehouse_locations WHERE id = ?");
    $stmt->execute([$id]);
    $loc = $stmt->fetch(PDO::FETCH_ASSOC) ?: $loc;
}

$isEdit = $id > 0;
$page_title = $isEdit ? 'แก้ไขตำแหน่ง: ' . $loc['zone'] . '-' . $loc['shelf'] . '-' . $loc['bin'] : 'เพิ่มตำแหน่งใหม่';
?>

<div class="p-6 md:p-8 bg-[#f8fafc] min-h-screen font-sans">
    
    <!-- Breadcrumb -->
    <nav class="flex items-center gap-2 text-sm mb-6">
        <a href="index.php" class="text-gray-400 hover:text-gray-600 flex items-center gap-1">
            <span class="material-symbols-outlined text-lg">warehouse</span>
            คลังสินค้า
        </a>
        <span class="text-gray-300">/</span>
        <span class="text-gray-600 font-medium"><?= $isEdit ? 'แก้ไข' : 'เพิ่มใหม่' ?></span>
    </nav>

    <div class="max-w-2xl mx-auto">
        
        <!-- Header -->
        <div class="mb-6">
            <h1 class="text-2xl font-black text-gray-800 tracking-tight flex items-center gap-2">
                <span class="material-symbols-outlined text-gray-400"><?= $isEdit ? 'edit_location_alt' : 'add_location_alt' ?></span>
                <?= $isEdit ? 'แก้ไขตำแหน่ง' : 'เพิ่มตำแหน่งใหม่' ?>
            </h1>
            <?php if ($isEdit): ?>
            <p class="text-sm text-gray-500 mt-1">รหัส: <span class="font-mono font-bold"><?= htmlspecialchars($loc['zone'] . '-' . $loc['shelf'] . '-' . $loc['bin']) ?></span></p>
            <?php endif; ?>
        </div>

        <!-- Form -->
        <form id="warehouseForm" class="bg-white rounded-2xl p-6">
            <input type="hidden" name="action" value="<?= $isEdit ? 'update' : 'create' ?>">
            <input type="hidden" name="id" value="<?= $id ?>">
            
            <div class="space-y-5">
                
                <!-- Zone/Shelf/Bin Row -->
                <div class="grid grid-cols-1 md:grid-cols-3 gap-4">
                    <div>
                        <label class="text-xs font-bold text-gray-400 uppercase mb-2 block ml-4">Zone <span class="text-red-500">*</span></label>
                        <input type="text" name="zone" value="<?= htmlspecialchars($loc['zone']) ?>" required
                               placeholder="เช่น A, B, C"
                               class="w-full bg-gray-100 rounded-full px-5 py-3 text-sm outline-none focus:ring-2 focus:ring-[#e60000] transition-all font-bold">
                    </div>
                    <div>
                        <label class="text-xs font-bold text-gray-400 uppercase mb-2 block ml-4">Shelf <span class="text-red-500">*</span></label>
                        <input type="text" name="shelf" value="<?= htmlspecialchars($loc['shelf']) ?>" required
                               placeholder="เช่น 01, 02, 03"
                               class="w-full bg-gray-100 rounded-full px-5 py-3 text-sm outline-none focus:ring-2 focus:ring-[#e60000] transition-all">
                    </div>
                    <div>
                        <label class="text-xs font-bold text-gray-400 uppercase mb-2 block ml-4">Bin <span class="text-red-500">*</span></label>
                        <input type="text" name="bin" value="<?= htmlspecialchars($loc['bin']) ?>" required
                               placeholder="เช่น 01, 02, 03"
                               class="w-full bg-gray-100 rounded-full px-5 py-3 text-sm outline-none focus:ring-2 focus:ring-[#e60000] transition-all">
                    </div>
                </div>
                
                <!-- Generated Code Preview -->
                <div class="bg-gray-50 rounded-xl p-4">
                    <p class="text-xs text-gray-400 mb-1">รหัสตำแหน่งที่จะได้:</p>
                    <p id="codePreview" class="text-lg font-mono font-black text-gray-800">-</p>
                </div>
                
                <!-- Status -->
                <div>
                    <label class="text-xs font-bold text-gray-400 uppercase mb-2 block ml-4">สถานะ</label>
                    <div class="grid grid-cols-2 md:grid-cols-4 gap-2">
                        <?php 
                        $statuses = [
                            'empty' => ['label' => 'ว่าง', 'icon' => 'check_box_outline_blank', 'color' => 'emerald'],
                            'occupied' => ['label' => 'มีของ', 'icon' => 'inventory_2', 'color' => 'blue'],
                            'full' => ['label' => 'เต็ม', 'icon' => 'inventory', 'color' => 'orange'],
                            'disabled' => ['label' => 'ปิดใช้งาน', 'icon' => 'block', 'color' => 'gray']
                        ];
                        foreach ($statuses as $key => $s):
                        ?>
                        <label class="status-option cursor-pointer">
                            <input type="radio" name="status" value="<?= $key ?>" <?= $loc['status'] == $key ? 'checked' : '' ?> class="hidden peer">
                            <div class="bg-gray-100 rounded-xl p-3 text-center transition-all peer-checked:bg-gray-800 peer-checked:text-white hover:bg-gray-200">
                                <span class="material-symbols-outlined text-xl block mb-1"><?= $s['icon'] ?></span>
                                <span class="text-xs font-bold"><?= $s['label'] ?></span>
                            </div>
                        </label>
                        <?php endforeach; ?>
                    </div>
                </div>
                
                <!-- Notes (optional) -->
                <div>
                    <label class="text-xs font-bold text-gray-400 uppercase mb-2 block ml-4">หมายเหตุ</label>
                    <textarea name="notes" rows="3" placeholder="หมายเหตุเพิ่มเติม (ถ้ามี)"
                              class="w-full bg-gray-100 rounded-xl px-5 py-3 text-sm outline-none focus:ring-2 focus:ring-[#e60000] transition-all resize-none"><?= htmlspecialchars($loc['notes'] ?? '') ?></textarea>
                </div>
                
            </div>
            
            <!-- Actions -->
            <div class="flex items-center gap-3 mt-8 pt-6 border-t border-gray-100">
                <button type="submit" id="saveBtn" class="bg-[#e60000] hover:bg-red-700 text-white px-6 py-3 rounded-full font-bold text-sm flex items-center gap-2 transition-all">
                    <span class="material-symbols-outlined">save</span>
                    บันทึก
                </button>
                <a href="index.php" class="bg-gray-100 hover:bg-gray-200 text-gray-600 px-6 py-3 rounded-full font-bold text-sm transition-all">
                    ยกเลิก
                </a>
                <?php if ($isEdit): ?>
                <button type="button" onclick="deleteThis()" class="ml-auto bg-gray-100 hover:bg-red-100 hover:text-[#e60000] text-gray-400 px-4 py-3 rounded-full font-bold text-sm flex items-center gap-2 transition-all">
                    <span class="material-symbols-outlined">delete</span>
                    ลบ
                </button>
                <?php endif; ?>
            </div>
        </form>
        
    </div>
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
            <p class="text-gray-500 mb-6">ข้อมูลถูกบันทึกเรียบร้อยแล้ว</p>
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

<script>
const currentId = <?= $id ?>;

// Update code preview
function updateCodePreview() {
    const zone = document.querySelector('input[name="zone"]').value.trim() || '-';
    const shelf = document.querySelector('input[name="shelf"]').value.trim() || '-';
    const bin = document.querySelector('input[name="bin"]').value.trim() || '-';
    document.getElementById('codePreview').textContent = `${zone}-${shelf}-${bin}`;
}

document.querySelector('input[name="zone"]').addEventListener('input', updateCodePreview);
document.querySelector('input[name="shelf"]').addEventListener('input', updateCodePreview);
document.querySelector('input[name="bin"]').addEventListener('input', updateCodePreview);
updateCodePreview();

// Form submit
document.getElementById('warehouseForm').addEventListener('submit', function(e) {
    e.preventDefault();
    
    const btn = document.getElementById('saveBtn');
    btn.disabled = true;
    btn.innerHTML = '<span class="material-symbols-outlined animate-spin">progress_activity</span> กำลังบันทึก...';
    
    const fd = new FormData(this);
    
    fetch('api.php', { method: 'POST', body: fd })
        .then(r => r.json())
        .then(data => {
            if (data.success || data.status === 'success') {
                if (!currentId && data.id) {
                    history.replaceState(null, '', 'form.php?id=' + data.id);
                }
                showSuccessPopup();
            } else {
                alert(data.message || 'เกิดข้อผิดพลาด');
            }
        })
        .catch(err => {
            console.error(err);
            alert('เกิดข้อผิดพลาด');
        })
        .finally(() => {
            btn.disabled = false;
            btn.innerHTML = '<span class="material-symbols-outlined">save</span> บันทึก';
        });
});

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

function deleteThis() {
    if (!confirm('ยืนยันการลบตำแหน่งนี้?')) return;
    
    const fd = new FormData();
    fd.append('action', 'delete');
    fd.append('id', currentId);
    
    fetch('api.php', { method: 'POST', body: fd })
        .then(r => r.json())
        .then(data => {
            if (data.success || data.status === 'success') {
                window.location.href = 'index.php';
            } else {
                alert('เกิดข้อผิดพลาด');
            }
        });
}
</script>

<?php require_once '../../includes/footer.php'; ?>
