<?php
// admin/modules/categories/form.php
session_start();
require_once '../../../config/database.php';
require_once '../../includes/header.php';
if (!isset($_SESSION['admin_logged_in'])) { header("Location: ../../login.php"); exit(); }

$id = $_GET['id'] ?? '';
$parent_id_param = $_GET['parent_id'] ?? '';

$data = [
    'name_th' => '', 
    'name_en' => '', 
    'icon_class' => '', 
    'slug' => '',
    'parent_id' => $parent_id_param ?: null
];

$title = "เพิ่มหมวดหมู่ใหม่";
$subtitle = "สร้างหมวดหมู่ระดับ 1, 2 หรือ 3";

if ($id) {
    $stmt = $pdo->prepare("SELECT * FROM categories WHERE id = ?");
    $stmt->execute([$id]);
    $data = $stmt->fetch(PDO::FETCH_ASSOC);
    $title = "แก้ไขหมวดหมู่";
}

// ฟังก์ชันหา Level
function getCategoryLevel($pdo, $category_id) {
    if (!$category_id) return 0;
    $level = 1;
    $current_id = $category_id;
    $visited = [];
    while ($current_id && !in_array($current_id, $visited)) {
        $visited[] = $current_id;
        $stmt = $pdo->prepare("SELECT parent_id FROM categories WHERE id = ?");
        $stmt->execute([$current_id]);
        $row = $stmt->fetch();
        if ($row && $row['parent_id']) {
            $level++;
            $current_id = $row['parent_id'];
        } else {
            break;
        }
    }
    return $level;
}

// ดึงหมวดหมู่ที่สามารถเป็น parent ได้ (Level 1 และ 2)
function getParentOptions($pdo, $exclude_id = null) {
    $options = [];
    
    // Level 1
    $sql = "SELECT id, name_th, name_en FROM categories WHERE (parent_id IS NULL OR parent_id = 0) ORDER BY name_th";
    $level1 = $pdo->query($sql)->fetchAll(PDO::FETCH_ASSOC);
    
    foreach ($level1 as $cat1) {
        if ($exclude_id && $cat1['id'] == $exclude_id) continue;
        
        $options[] = [
            'id' => $cat1['id'],
            'name_th' => $cat1['name_th'],
            'name_en' => $cat1['name_en'],
            'level' => 1,
            'display' => $cat1['name_th']
        ];
        
        // Level 2
        $stmt = $pdo->prepare("SELECT id, name_th, name_en FROM categories WHERE parent_id = ? ORDER BY name_th");
        $stmt->execute([$cat1['id']]);
        $level2 = $stmt->fetchAll(PDO::FETCH_ASSOC);
        
        foreach ($level2 as $cat2) {
            if ($exclude_id && $cat2['id'] == $exclude_id) continue;
            
            $options[] = [
                'id' => $cat2['id'],
                'name_th' => $cat2['name_th'],
                'name_en' => $cat2['name_en'],
                'level' => 2,
                'display' => '├─ ' . $cat2['name_th'],
                'parent_name' => $cat1['name_th']
            ];
        }
    }
    
    return $options;
}

$parentOptions = getParentOptions($pdo, $id ?: null);

// ถ้ามี parent_id_param
$parentInfo = null;
if ($parent_id_param) {
    $stmt = $pdo->prepare("SELECT id, name_th, parent_id FROM categories WHERE id = ?");
    $stmt->execute([$parent_id_param]);
    $parentInfo = $stmt->fetch();
    
    $parentLevel = getCategoryLevel($pdo, $parent_id_param);
    $newLevel = $parentLevel + 1;
    
    if ($newLevel > 3) {
        echo "<script>alert('ไม่สามารถสร้างหมวดย่อยได้ เนื่องจากเกิน 3 ระดับแล้ว'); window.location.href='index.php';</script>";
        exit;
    }
    
    $title = "เพิ่มหมวดย่อยใน \"{$parentInfo['name_th']}\"";
    $subtitle = "สร้างหมวดหมู่ระดับ {$newLevel}";
}

$isSubCategory = !empty($data['parent_id']) || !empty($parent_id_param);
?>

<style>
    .input-modern { 
        background: #f1f5f9; 
        border: none; 
        border-radius: 9999px; 
        padding: 12px 20px; 
        width: 100%; 
        transition: all .2s; 
        font-weight: 500; 
        color: #334155; 
    }
    .input-modern:focus { 
        background: #fff; 
        box-shadow: 0 0 0 2px #e60000; 
        outline: none; 
    }
    .select-modern {
        background: #f1f5f9; 
        border: none; 
        border-radius: 9999px; 
        padding: 12px 20px; 
        width: 100%; 
        transition: all .2s; 
        font-weight: 500; 
        color: #334155; 
        appearance: none; 
        cursor: pointer;
    }
    .select-modern:focus { 
        background: #fff; 
        box-shadow: 0 0 0 2px #e60000; 
        outline: none; 
    }
    
    /* Radio Cards */
    .radio-card {
        display: flex;
        align-items: center;
        gap: 12px;
        cursor: pointer;
        padding: 16px;
        border-radius: 16px;
        background: white;
        transition: all 0.2s;
    }
    .radio-card:hover {
        background: #f9fafb;
    }
    .radio-card.active-red {
        background: #fef2f2;
    }
    .radio-card.active-gray {
        background: #f3f4f6;
    }
    
    .radio-dot {
        width: 20px;
        height: 20px;
        border-radius: 50%;
        border: 2px solid #d1d5db;
        display: flex;
        align-items: center;
        justify-content: center;
        transition: all 0.2s;
        flex-shrink: 0;
    }
    .radio-dot::after {
        content: '';
        width: 10px;
        height: 10px;
        border-radius: 50%;
        background: transparent;
        transition: all 0.2s;
    }
    .radio-card.active-red .radio-dot {
        border-color: #e60000;
    }
    .radio-card.active-red .radio-dot::after {
        background: #e60000;
    }
    .radio-card.active-gray .radio-dot {
        border-color: #6b7280;
    }
    .radio-card.active-gray .radio-dot::after {
        background: #6b7280;
    }
</style>

<div class="p-6 bg-[#f8fafc] min-h-screen flex justify-center">
    <div class="w-full max-w-2xl">
        <!-- Header -->
        <div class="flex items-center gap-4 mb-6">
            <a href="index.php" class="w-10 h-10 rounded-full bg-gray-100 flex items-center justify-center text-gray-500 hover:bg-gray-200 transition-all">
                <span class="material-symbols-outlined">arrow_back</span>
            </a>
            <div>
                <h1 class="text-2xl font-black text-gray-800 tracking-tight"><?php echo $title; ?></h1>
                <p class="text-sm text-gray-500"><?php echo $subtitle; ?></p>
            </div>
        </div>

        <!-- Form Card -->
        <div class="bg-white p-8 rounded-[24px]">
            <form id="formData" onsubmit="saveData(event)">
                <input type="hidden" name="id" value="<?php echo $id; ?>">
                
                <div class="space-y-6">

                    <!-- Category Type Selection -->
                    <div class="p-5 bg-gray-50 rounded-2xl">
                        <label class="block text-xs font-bold text-gray-500 uppercase tracking-wider mb-4 ml-1">
                            <span class="material-symbols-outlined text-sm align-middle mr-1">account_tree</span>
                            ประเภทหมวดหมู่
                        </label>
                        
                        <div class="space-y-3">
                            <!-- หมวดหลัก (สีแดง) -->
                            <div class="radio-card <?php echo !$isSubCategory ? 'active-red' : ''; ?>" onclick="selectType('parent')" id="cardParent">
                                <input type="radio" name="category_type" value="parent" 
                                       <?php echo !$isSubCategory ? 'checked' : ''; ?>
                                       class="hidden" id="radioParent">
                                <div class="radio-dot"></div>
                                <div class="flex items-center gap-3 flex-1">
                                    <span class="w-10 h-10 rounded-full bg-red-100 text-[#e60000] flex items-center justify-center">
                                        <span class="material-symbols-outlined">folder</span>
                                    </span>
                                    <div>
                                        <span class="text-sm font-bold text-gray-700">หมวดหมู่หลัก</span>
                                        <p class="text-xs text-gray-400">ระดับบนสุด ไม่มี Parent</p>
                                    </div>
                                </div>
                                <span class="px-3 py-1 rounded-full text-[10px] font-bold bg-red-100 text-[#e60000]">Lv.1</span>
                            </div>
                            
                            <!-- หมวดย่อย (สีเทา) -->
                            <div class="radio-card <?php echo $isSubCategory ? 'active-gray' : ''; ?>" onclick="selectType('child')" id="cardChild">
                                <input type="radio" name="category_type" value="child" 
                                       <?php echo $isSubCategory ? 'checked' : ''; ?>
                                       class="hidden" id="radioChild">
                                <div class="radio-dot"></div>
                                <div class="flex items-center gap-3 flex-1">
                                    <span class="w-10 h-10 rounded-full bg-gray-200 text-gray-600 flex items-center justify-center">
                                        <span class="material-symbols-outlined">subdirectory_arrow_right</span>
                                    </span>
                                    <div>
                                        <span class="text-sm font-bold text-gray-700">หมวดหมู่ย่อย</span>
                                        <p class="text-xs text-gray-400">อยู่ภายใต้หมวดอื่น (ระดับ 2 หรือ 3)</p>
                                    </div>
                                </div>
                                <span class="px-3 py-1 rounded-full text-[10px] font-bold bg-gray-200 text-gray-600">Lv.2-3</span>
                            </div>
                        </div>

                        <!-- Parent Dropdown -->
                        <div id="parentSelectBox" class="mt-4 <?php echo !$isSubCategory ? 'hidden' : ''; ?>">
                            <label class="block text-xs font-bold text-gray-500 uppercase tracking-wider mb-2 ml-4">เลือก Parent</label>
                            <div class="relative">
                                <span class="material-symbols-outlined absolute left-4 top-3.5 text-gray-400">folder_open</span>
                                <select name="parent_id" id="parentIdSelect" class="select-modern pl-12">
                                    <option value="">— เลือกหมวดที่ต้องการอยู่ภายใต้ —</option>
                                    <?php foreach ($parentOptions as $opt): ?>
                                        <option value="<?php echo $opt['id']; ?>" 
                                                data-level="<?php echo $opt['level']; ?>"
                                                <?php echo ($data['parent_id'] == $opt['id']) ? 'selected' : ''; ?>
                                                style="<?php echo $opt['level'] == 1 ? 'font-weight:700;' : 'padding-left:20px;color:#6b7280;'; ?>">
                                            <?php echo $opt['display']; ?>
                                            <?php if (!empty($opt['name_en'])): ?> (<?php echo $opt['name_en']; ?>)<?php endif; ?>
                                        </option>
                                    <?php endforeach; ?>
                                </select>
                                <span class="material-symbols-outlined absolute right-4 top-3.5 text-gray-400 pointer-events-none">expand_more</span>
                            </div>
                            
                            <!-- Level Preview -->
                            <div id="levelPreview" class="mt-3 hidden">
                                <div class="flex items-center gap-2 p-3 bg-gray-50 rounded-xl">
                                    <span class="material-symbols-outlined text-gray-400 text-base">info</span>
                                    <span class="text-sm text-gray-600">หมวดหมู่นี้จะเป็น: </span>
                                    <span id="levelBadge" class="px-2 py-0.5 rounded-full text-xs font-bold"></span>
                                </div>
                            </div>
                        </div>
                    </div>

                    <!-- ชื่อหมวดหมู่ (ไทย) -->
                    <div>
                        <label class="block text-xs font-bold text-gray-400 uppercase tracking-wider mb-2 ml-4">
                            ชื่อหมวดหมู่ (ไทย) <span class="text-red-500">*</span>
                        </label>
                        <input type="text" name="name_th" value="<?php echo htmlspecialchars($data['name_th']); ?>" required
                               class="input-modern"
                               placeholder="เช่น ระบบเบรก">
                    </div>

                    <!-- ชื่อหมวดหมู่ (English) -->
                    <div>
                        <label class="block text-xs font-bold text-gray-400 uppercase tracking-wider mb-2 ml-4">
                            ชื่อหมวดหมู่ (English)
                        </label>
                        <input type="text" name="name_en" value="<?php echo htmlspecialchars($data['name_en']); ?>"
                               class="input-modern"
                               placeholder="e.g. Brakes">
                    </div>

                    <div class="grid grid-cols-2 gap-6">
                        <!-- Icon Class -->
                        <div>
                            <label class="block text-xs font-bold text-gray-400 uppercase tracking-wider mb-2 ml-4">
                                Icon (<a href="https://fonts.google.com/icons" target="_blank" class="text-[#e60000] hover:underline">ดูไอคอน</a>)
                            </label>
                            <div class="relative">
                                <span id="iconPreview" class="material-symbols-outlined absolute left-4 top-3 text-gray-400"><?php echo $data['icon_class'] ?: 'category'; ?></span>
                                <input type="text" name="icon_class" id="iconInput"
                                       value="<?php echo htmlspecialchars($data['icon_class']); ?>"
                                       class="input-modern pl-12"
                                       placeholder="category"
                                       oninput="updateIconPreview()">
                            </div>
                        </div>

                        <!-- Slug -->
                        <div>
                            <label class="block text-xs font-bold text-gray-400 uppercase tracking-wider mb-2 ml-4">Slug (URL)</label>
                            <input type="text" name="slug" value="<?php echo htmlspecialchars($data['slug']); ?>"
                                   class="input-modern"
                                   placeholder="ว่างไว้ = สร้างอัตโนมัติ">
                        </div>
                    </div>
                </div>

                <!-- Actions -->
                <div class="mt-8 pt-6 border-t border-gray-100 flex justify-end gap-3">
                    <a href="index.php" class="px-6 py-3 rounded-full text-sm font-bold text-gray-500 bg-gray-100 hover:bg-gray-200 transition-all">
                        ยกเลิก
                    </a>
                    <button type="submit" class="px-8 py-3 rounded-full text-sm font-bold text-white bg-[#e60000] hover:bg-[#cc0000] transition-all transform hover:-translate-y-0.5 flex items-center gap-2">
                        <span class="material-symbols-outlined text-base">save</span> บันทึกข้อมูล
                    </button>
                </div>
            </form>
        </div>

        <!-- Tips -->
        <div class="mt-6 p-4 bg-gray-100 rounded-2xl">
            <div class="flex items-start gap-3">
                <span class="material-symbols-outlined text-gray-500">lightbulb</span>
                <div class="text-sm text-gray-600">
                    <p class="font-bold mb-1 text-gray-700">โครงสร้าง 3 ระดับ:</p>
                    <div class="text-xs text-gray-500 space-y-1">
                        <div><span class="text-[#e60000] font-bold">Lv.1</span> หมวดหลัก เช่น "ระบบเบรก"</div>
                        <div class="pl-4"><span class="text-gray-600 font-bold">Lv.2</span> หมวดย่อย เช่น "ผ้าเบรก"</div>
                        <div class="pl-8"><span class="text-gray-400 font-bold">Lv.3</span> ย่อยย่อย เช่น "ผ้าเบรกหน้า"</div>
                    </div>
                </div>
            </div>
        </div>
    </div>
</div>

<script>
function selectType(type) {
    const cardParent = document.getElementById('cardParent');
    const cardChild = document.getElementById('cardChild');
    const radioParent = document.getElementById('radioParent');
    const radioChild = document.getElementById('radioChild');
    const parentBox = document.getElementById('parentSelectBox');
    const parentSelect = document.getElementById('parentIdSelect');
    
    if (type === 'parent') {
        radioParent.checked = true;
        radioChild.checked = false;
        cardParent.classList.add('active-red');
        cardParent.classList.remove('active-gray');
        cardChild.classList.remove('active-gray');
        cardChild.classList.remove('active-red');
        parentBox.classList.add('hidden');
        parentSelect.value = '';
        document.getElementById('levelPreview').classList.add('hidden');
    } else {
        radioChild.checked = true;
        radioParent.checked = false;
        cardChild.classList.add('active-gray');
        cardChild.classList.remove('active-red');
        cardParent.classList.remove('active-red');
        cardParent.classList.remove('active-gray');
        parentBox.classList.remove('hidden');
        updateLevelPreview();
    }
}

function updateLevelPreview() {
    const select = document.getElementById('parentIdSelect');
    const preview = document.getElementById('levelPreview');
    
    if (!select.value) {
        preview.classList.add('hidden');
        return;
    }
    
    const selectedOption = select.options[select.selectedIndex];
    const parentLevel = parseInt(selectedOption.dataset.level) || 1;
    const newLevel = parentLevel + 1;
    
    if (newLevel > 3) {
        preview.innerHTML = `
            <div class="flex items-center gap-2 p-3 bg-red-50 rounded-xl">
                <span class="material-symbols-outlined text-[#e60000] text-base">error</span>
                <span class="text-sm text-[#e60000] font-medium">ไม่สามารถสร้างได้ เกิน 3 ระดับ!</span>
            </div>
        `;
        preview.classList.remove('hidden');
        return;
    }
    
    const levelText = newLevel === 2 ? 'Lv.2 หมวดย่อย' : 'Lv.3 ย่อยย่อย';
    const levelClass = 'bg-gray-200 text-gray-700';
    
    preview.innerHTML = `
        <div class="flex items-center gap-2 p-3 bg-gray-50 rounded-xl">
            <span class="material-symbols-outlined text-gray-400 text-base">info</span>
            <span class="text-sm text-gray-600">หมวดหมู่นี้จะเป็น: </span>
            <span class="px-2 py-0.5 rounded-full text-xs font-bold ${levelClass}">${levelText}</span>
        </div>
    `;
    preview.classList.remove('hidden');
}

document.getElementById('parentIdSelect').addEventListener('change', updateLevelPreview);

function updateIconPreview() {
    const icon = document.getElementById('iconInput').value || 'category';
    document.getElementById('iconPreview').textContent = icon;
}

function saveData(e) {
    e.preventDefault();
    
    const isParent = document.getElementById('radioParent').checked;
    const parentId = document.getElementById('parentIdSelect').value;
    
    if (!isParent && !parentId) {
        alert('กรุณาเลือก Parent ที่ต้องการอยู่ภายใต้');
        return;
    }
    
    // Check level limit
    if (!isParent && parentId) {
        const selectedOption = document.getElementById('parentIdSelect').options[document.getElementById('parentIdSelect').selectedIndex];
        const parentLevel = parseInt(selectedOption.dataset.level) || 1;
        if (parentLevel >= 3) {
            alert('ไม่สามารถสร้างหมวดย่อยได้ เนื่องจากเกิน 3 ระดับแล้ว');
            return;
        }
    }
    
    const formData = new FormData(document.getElementById('formData'));
    
    if (isParent) {
        formData.set('parent_id', '');
    }
    
    fetch('api.php?action=save', {
        method: 'POST',
        body: formData
    })
    .then(res => res.json())
    .then(data => {
        if(data.success) {
            window.savedItemId = data.id;
            document.getElementById('saveSuccessModal').classList.remove('hidden');
        } else {
            alert('Error: ' + data.message);
        }
    });
}

// Init
document.addEventListener('DOMContentLoaded', () => {
    updateLevelPreview();
});

function continueEditing() {
    document.getElementById('saveSuccessModal').classList.add('hidden');
    if (window.savedItemId && !<?= (int)($id ?? 0) ?>) {
        window.location.href = 'form.php?id=' + window.savedItemId;
    }
}

function goToList() {
    window.location.href = 'index.php';
}
</script>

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