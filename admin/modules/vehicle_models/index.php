<?php
// path: GPPRAT/admin/modules/vehicle_models/index.php
session_start();
require_once '../../../config/config.php';
require_once '../../../config/database.php';
require_once '../../includes/functions.php';

// --- จัดการ POST ---
if ($_SERVER['REQUEST_METHOD'] == 'POST') {
    $action = $_POST['action'] ?? '';
    if ($action == 'add') {
        $stmt = $pdo->prepare("INSERT INTO vehicle_models (brand_id, name, engine_cc, status) VALUES (?, ?, ?, ?)");
        $stmt->execute([$_POST['brand_id'], trim($_POST['name']), trim($_POST['engine_cc']), $_POST['status']]);
    } elseif ($action == 'delete') {
        $stmt = $pdo->prepare("DELETE FROM vehicle_models WHERE id=?");
        $stmt->execute([(int)$_POST['id']]);
    }
    header("Location: index.php");
    exit();
}

// โหลดข้อมูลยี่ห้อ (สำหรับใส่ Dropdown)
$stmtBrand = $pdo->query("SELECT id, name FROM vehicle_brands ORDER BY name ASC");
$brands = $stmtBrand->fetchAll();

// โหลดข้อมูลรุ่นรถ พร้อม JOIN ชื่อยี่ห้อ
$stmt = $pdo->query("SELECT m.*, b.name as brand_name FROM vehicle_models m JOIN vehicle_brands b ON m.brand_id = b.id ORDER BY b.name ASC, m.name ASC");
$models = $stmt->fetchAll();

$page_title = "จัดการรุ่นรถ (Vehicle Models)";
require_once '../../includes/header.php';
require_once '../../includes/sidebar.php';
?>

<div class="p-6 md:p-8 min-h-screen bg-[#f8fafc]">
    <div class="max-w-6xl mx-auto">
        <div class="mb-6">
            <h1 class="text-2xl font-black text-gray-800 tracking-tight flex items-center gap-2">
                <span class="material-symbols-outlined text-gray-400">two_wheeler</span>
                จัดการรุ่นรถมอเตอร์ไซค์
            </h1>
            <p class="text-gray-500 text-sm font-medium mt-1">เพิ่ม แก้ไข ลบ รุ่นรถในระบบ</p>
        </div>
        
        <div class="grid grid-cols-1 lg:grid-cols-4 gap-6">
            <div class="bg-white rounded-2xl p-6 lg:col-span-1 h-fit">
                <h2 class="text-base font-bold mb-4 text-gray-800 flex items-center gap-2">
                    <span class="material-symbols-outlined text-gray-400 text-lg">add_circle</span>
                    เพิ่มรุ่นใหม่
                </h2>
                <form method="POST" class="space-y-4">
                    <input type="hidden" name="action" value="add">
                    
                    <div>
                        <label class="block text-xs font-bold text-gray-500 mb-2 ml-3">ยี่ห้อรถ</label>
                        <select name="brand_id" required class="w-full bg-gray-100 border-none rounded-full px-6 py-3 focus:ring-2 focus:ring-[#e60000] focus:bg-white transition-all text-sm font-bold">
                            <option value="">-- เลือกยี่ห้อ --</option>
                            <?php foreach($brands as $b): ?>
                                <option value="<?= $b['id'] ?>"><?= htmlspecialchars($b['name']) ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>

                    <div>
                        <label class="block text-xs font-bold text-gray-500 mb-2 ml-3">ชื่อรุ่น (เช่น PCX 160)</label>
                        <input type="text" name="name" required class="w-full bg-gray-100 border-none rounded-full px-6 py-3 focus:ring-2 focus:ring-[#e60000] focus:bg-white transition-all text-sm">
                    </div>
                    
                    <div>
                        <label class="block text-xs font-bold text-gray-500 mb-2 ml-3">CC (ซ๊ซี) / ปริมาตร</label>
                        <input type="text" name="engine_cc" placeholder="เช่น 157" class="w-full bg-gray-100 border-none rounded-full px-6 py-3 focus:ring-2 focus:ring-[#e60000] focus:bg-white transition-all text-sm">
                    </div>

                    <div>
                        <label class="block text-xs font-bold text-gray-500 mb-2 ml-3">สถานะ</label>
                        <select name="status" class="w-full bg-gray-100 border-none rounded-full px-6 py-3 focus:ring-2 focus:ring-[#e60000] focus:bg-white transition-all text-sm">
                            <option value="active">เปิดใช้งาน</option>
                            <option value="inactive">ปิดใช้งาน</option>
                        </select>
                    </div>
                    
                    <button type="submit" class="w-full bg-[#e60000] text-white rounded-full py-3 font-bold hover:bg-red-700 transition-colors mt-2 flex items-center justify-center gap-2">
                        <span class="material-symbols-outlined text-sm">save</span> บันทึกรุ่นรถ
                    </button>
                </form>
            </div>

            <div class="bg-white rounded-2xl lg:col-span-3 overflow-hidden">
                <table class="w-full text-left border-collapse">
                    <thead class="bg-gray-50/50 border-b border-gray-100">
                        <tr>
                            <th class="p-4 text-xs font-extrabold text-gray-400 uppercase tracking-wider">ยี่ห้อ</th>
                            <th class="p-4 text-xs font-extrabold text-gray-400 uppercase tracking-wider">รุ่นรถ (Model)</th>
                            <th class="p-4 text-xs font-extrabold text-gray-400 uppercase tracking-wider">CC</th>
                            <th class="p-4 text-xs font-extrabold text-gray-400 uppercase tracking-wider">สถานะ</th>
                            <th class="p-4 text-xs font-extrabold text-gray-400 uppercase tracking-wider text-right">จัดการ</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-gray-100 text-sm">
                        <?php foreach($models as $m): ?>
                        <tr class="hover:bg-gray-50 transition-colors">
                            <td class="p-4 font-bold text-gray-500"><?= htmlspecialchars($m['brand_name']) ?></td>
                            <td class="p-4 font-bold text-gray-900"><?= htmlspecialchars($m['name']) ?></td>
                            <td class="p-4 text-gray-500"><?= htmlspecialchars($m['engine_cc'] ?: '-') ?> cc</td>
                            <td class="p-4">
                                <span class="px-3 py-1 text-[10px] font-black uppercase rounded-full <?= $m['status']=='active' ? 'bg-gray-100 text-gray-600' : 'bg-gray-100 text-gray-400' ?>">
                                    <?= $m['status']=='active' ? 'Active' : 'Inactive' ?>
                                </span>
                            </td>
                            <td class="p-4 text-right">
                                <form method="POST" onsubmit="return confirm('ยืนยันการลบ?');" class="inline">
                                    <input type="hidden" name="action" value="delete">
                                    <input type="hidden" name="id" value="<?= $m['id'] ?>">
                                    <button type="submit" class="w-8 h-8 rounded-full bg-gray-100 text-gray-500 hover:text-[#e60000] hover:bg-red-50 inline-flex items-center justify-center transition-colors">
                                        <span class="material-symbols-outlined text-[18px]">delete</span>
                                    </button>
                                </form>
                            </td>
                        </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        </div>
    </div>
</div>
<?php require_once '../../includes/footer.php'; ?>