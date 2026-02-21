<?php
// path: GPPRAT/admin/modules/vehicle_brands/index.php
session_start();
require_once '../../../config/config.php';
require_once '../../../config/database.php';
require_once '../../includes/functions.php';

// --- จัดการ POST (เพิ่ม/ลบ/แก้ไข) ---
if ($_SERVER['REQUEST_METHOD'] == 'POST') {
    $action = $_POST['action'] ?? '';
    if ($action == 'add' || $action == 'edit') {
        $name = trim($_POST['name']);
        $sort_order = (int)$_POST['sort_order'];
        $status = $_POST['status'];
        
        if ($action == 'add') {
            $stmt = $pdo->prepare("INSERT INTO vehicle_brands (name, sort_order, status) VALUES (?, ?, ?)");
            $stmt->execute([$name, $sort_order, $status]);
        } else {
            $id = (int)$_POST['id'];
            $stmt = $pdo->prepare("UPDATE vehicle_brands SET name=?, sort_order=?, status=? WHERE id=?");
            $stmt->execute([$name, $sort_order, $status, $id]);
        }
    } elseif ($action == 'delete') {
        $id = (int)$_POST['id'];
        $stmt = $pdo->prepare("DELETE FROM vehicle_brands WHERE id=?");
        $stmt->execute([$id]);
    }
    header("Location: index.php");
    exit();
}

// โหลดข้อมูลยี่ห้อรถทั้งหมด
$stmt = $pdo->query("SELECT * FROM vehicle_brands ORDER BY sort_order ASC, name ASC");
$brands = $stmt->fetchAll();

$page_title = "จัดการยี่ห้อรถ (Vehicle Brands)";
require_once '../../includes/header.php';
require_once '../../includes/sidebar.php';
?>

<div class="p-6 md:p-8 min-h-screen bg-[#f8fafc]">
    <div class="max-w-6xl mx-auto">
        <div class="mb-6">
            <h1 class="text-2xl font-black text-gray-800 tracking-tight flex items-center gap-2">
                <span class="material-symbols-outlined text-gray-400">directions_bike</span>
                จัดการยี่ห้อรถมอเตอร์ไซค์
            </h1>
            <p class="text-gray-500 text-sm font-medium mt-1">เพิ่ม แก้ไข ลบ ยี่ห้อรถในระบบ</p>
        </div>
        
        <div class="grid grid-cols-1 md:grid-cols-3 gap-6">
            <div class="bg-white rounded-2xl p-6 md:col-span-1 h-fit">
                <h2 class="text-base font-bold mb-4 text-gray-800 flex items-center gap-2">
                    <span class="material-symbols-outlined text-gray-400 text-lg">add_circle</span>
                    เพิ่มยี่ห้อใหม่
                </h2>
                <form method="POST" class="space-y-4">
                    <input type="hidden" name="action" value="add">
                    <div>
                        <label class="block text-xs font-bold text-gray-500 mb-2 ml-3">ชื่อยี่ห้อ (เช่น Honda)</label>
                        <input type="text" name="name" required class="w-full bg-gray-100 border-none rounded-full px-6 py-3 focus:ring-2 focus:ring-[#e60000] focus:bg-white transition-all text-sm">
                    </div>
                    <div>
                        <label class="block text-xs font-bold text-gray-500 mb-2 ml-3">ลำดับแสดงผล (น้อยแสดงก่อน)</label>
                        <input type="number" name="sort_order" value="0" class="w-full bg-gray-100 border-none rounded-full px-6 py-3 focus:ring-2 focus:ring-[#e60000] focus:bg-white transition-all text-sm">
                    </div>
                    <div>
                        <label class="block text-xs font-bold text-gray-500 mb-2 ml-3">สถานะ</label>
                        <select name="status" class="w-full bg-gray-100 border-none rounded-full px-6 py-3 focus:ring-2 focus:ring-[#e60000] focus:bg-white transition-all text-sm">
                            <option value="active">เปิดใช้งาน</option>
                            <option value="inactive">ปิดใช้งาน</option>
                        </select>
                    </div>
                    <button type="submit" class="w-full bg-[#e60000] text-white rounded-full py-3 font-bold hover:bg-red-700 transition-colors mt-2 flex items-center justify-center gap-2">
                        <span class="material-symbols-outlined text-sm">save</span> บันทึกยี่ห้อรถ
                    </button>
                </form>
            </div>

            <div class="bg-white rounded-2xl md:col-span-2 overflow-hidden">
                <table class="w-full text-left border-collapse">
                    <thead class="bg-gray-50/50 border-b border-gray-100">
                        <tr>
                            <th class="p-4 text-xs font-extrabold text-gray-400 uppercase tracking-wider">ID</th>
                            <th class="p-4 text-xs font-extrabold text-gray-400 uppercase tracking-wider">ชื่อยี่ห้อ</th>
                            <th class="p-4 text-xs font-extrabold text-gray-400 uppercase tracking-wider">ลำดับ</th>
                            <th class="p-4 text-xs font-extrabold text-gray-400 uppercase tracking-wider">สถานะ</th>
                            <th class="p-4 text-xs font-extrabold text-gray-400 uppercase tracking-wider text-right">จัดการ</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-gray-100 text-sm">
                        <?php foreach($brands as $b): ?>
                        <tr class="hover:bg-gray-50 transition-colors">
                            <td class="p-4 font-mono text-gray-400">#<?= $b['id'] ?></td>
                            <td class="p-4 font-bold text-gray-800"><?= htmlspecialchars($b['name']) ?></td>
                            <td class="p-4 text-gray-500"><?= $b['sort_order'] ?></td>
                            <td class="p-4">
<span class="px-3 py-1 text-[10px] font-black uppercase rounded-full <?= $b['status']=='active' ? 'bg-gray-100 text-gray-600' : 'bg-gray-100 text-gray-400' ?>">
                                    <?= $b['status']=='active' ? 'Active' : 'Inactive' ?>
                                </span>
                            </td>
                            <td class="p-4 text-right">
                                <form method="POST" onsubmit="return confirm('ยืนยันการลบยี่ห้อนี้ (รุ่นรถที่ผูกอยู่จะถูกลบไปด้วย)?');" class="inline">
                                    <input type="hidden" name="action" value="delete">
                                    <input type="hidden" name="id" value="<?= $b['id'] ?>">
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