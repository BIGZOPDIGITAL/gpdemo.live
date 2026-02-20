<?php
require_once '../../../config/database.php';
require_once '../../includes/functions.php';

// แก้ไขการเช็ค Login ให้ตรงกับระบบ
if (!isset($_SESSION['admin_logged_in'])) { 
    header("Location: ../../login.php"); 
    exit(); 
}

$id = isset($_GET['id']) ? (int)$_GET['id'] : 0;
$loc = ['zone' => '', 'shelf' => '', 'bin' => '', 'status' => 'empty'];
if ($id > 0) {
    $stmt = $pdo->prepare("SELECT * FROM warehouse_locations WHERE id = ?");
    $stmt->execute([$id]);
    $loc = $stmt->fetch(PDO::FETCH_ASSOC) ?: $loc;
}

$page_title = $id > 0 ? 'แก้ไขตำแหน่งจัดเก็บ' : 'เพิ่มตำแหน่งจัดเก็บใหม่';
require_once '../../includes/header.php';
?>
<div class="p-6 bg-[#f8fafc] min-h-screen flex justify-center items-start pt-10">
    <div class="w-full max-w-2xl">
        <h1 class="text-2xl font-bold text-gray-800 mb-6"><?= $page_title ?></h1>
        
        <form action="api.php" method="POST" class="bg-white rounded-[24px] shadow-[0_4px_20px_rgba(0,0,0,0.03)] border-none p-8">
            <input type="hidden" name="action" value="<?= $id > 0 ? 'update' : 'create' ?>">
            <input type="hidden" name="id" value="<?= $id ?>">

            <div class="space-y-5">
                <div>
                    <label class="block text-sm font-medium text-gray-700 mb-2 ml-4">โซน (Zone) *</label>
                    <input type="text" name="zone" value="<?= htmlspecialchars($loc['zone']) ?>" required placeholder="เช่น Zone A"
                           class="w-full bg-gray-100 border-none rounded-full px-6 py-3 transition-all focus:ring-2 focus:ring-[#e60000] focus:bg-white outline-none text-gray-800">
                </div>

                <div>
                    <label class="block text-sm font-medium text-gray-700 mb-2 ml-4">ชั้นวาง (Shelf) *</label>
                    <input type="text" name="shelf" value="<?= htmlspecialchars($loc['shelf']) ?>" required placeholder="เช่น Shelf 01"
                           class="w-full bg-gray-100 border-none rounded-full px-6 py-3 transition-all focus:ring-2 focus:ring-[#e60000] focus:bg-white outline-none text-gray-800">
                </div>

                <div>
                    <label class="block text-sm font-medium text-gray-700 mb-2 ml-4">ช่อง/กล่อง (Bin) *</label>
                    <input type="text" name="bin" value="<?= htmlspecialchars($loc['bin']) ?>" required placeholder="เช่น Bin 05"
                           class="w-full bg-gray-100 border-none rounded-full px-6 py-3 transition-all focus:ring-2 focus:ring-[#e60000] focus:bg-white outline-none text-gray-800">
                </div>

                <div>
                    <label class="block text-sm font-medium text-gray-700 mb-2 ml-4">สถานะ</label>
                    <div class="relative">
                        <select name="status" class="w-full bg-gray-100 border-none rounded-full px-6 py-3 transition-all focus:ring-2 focus:ring-[#e60000] focus:bg-white outline-none text-gray-800 appearance-none cursor-pointer">
                            <option value="empty" <?= $loc['status']=='empty'?'selected':'' ?>>ว่าง (Empty)</option>
                            <option value="occupied" <?= $loc['status']=='occupied'?'selected':'' ?>>มีของอยู่ (Occupied)</option>
                            <option value="full" <?= $loc['status']=='full'?'selected':'' ?>>เต็มแล้ว (Full)</option>
                            <option value="disabled" <?= $loc['status']=='disabled'?'selected':'' ?>>ปิดใช้งาน (Disabled)</option>
                        </select>
                        <span class="absolute right-4 top-1/2 -translate-y-1/2 pointer-events-none text-gray-400 material-symbols-outlined">expand_more</span>
                    </div>
                </div>
            </div>

            <div class="mt-8 flex gap-3 pt-6 border-t border-gray-100">
                <button type="submit" class="px-8 py-3 bg-[#e60000] text-white rounded-full shadow-lg hover:bg-red-700 transition-colors font-medium">
                    บันทึกข้อมูล
                </button>
                <a href="index.php" class="px-8 py-3 bg-white border border-gray-200 text-gray-500 rounded-full hover:bg-gray-50 transition-colors font-medium text-center">
                    ยกเลิก
                </a>
            </div>
        </form>
    </div>
</div>
<?php require_once '../../includes/footer.php'; ?>