<?php
require_once '../../../config/database.php';
require_once '../../includes/functions.php';

// แก้ไขการเช็ค Login ให้ตรงกับระบบ
if (!isset($_SESSION['admin_logged_in'])) { 
    header("Location: ../../login.php"); 
    exit(); 
}

$page_title = 'จัดการพื้นที่คลังสินค้า (WMS)';
require_once '../../includes/header.php';

// ดึงข้อมูลพิกัดทั้งหมด
$stmt = $pdo->query("SELECT * FROM warehouse_locations ORDER BY zone ASC, shelf ASC, bin ASC");
$locations = $stmt->fetchAll(PDO::FETCH_ASSOC);
?>
<div class="p-6 bg-[#f8fafc] min-h-screen">
    <div class="flex justify-between items-center mb-6">
        <h1 class="text-2xl font-bold text-gray-800">การจัดการคลังสินค้า (Locations)</h1>
        <a href="form.php" class="inline-flex items-center px-6 py-3 bg-[#e60000] text-white rounded-full shadow-lg hover:bg-red-700 transition-colors font-medium">
            <span class="material-symbols-outlined mr-2">add</span> เพิ่มตำแหน่งใหม่
        </a>
    </div>

    <div class="bg-white rounded-[24px] shadow-[0_4px_20px_rgba(0,0,0,0.03)] border-none overflow-hidden">
        <div class="p-6">
            <table class="w-full text-left border-collapse">
                <thead>
                    <tr class="text-gray-500 text-sm border-b border-gray-100">
                        <th class="pb-3 font-medium px-4">โซน (Zone)</th>
                        <th class="pb-3 font-medium px-4">ชั้นวาง (Shelf)</th>
                        <th class="pb-3 font-medium px-4">ช่อง/กล่อง (Bin)</th>
                        <th class="pb-3 font-medium px-4">สถานะ</th>
                        <th class="pb-3 font-medium text-right px-4">จัดการ</th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($locations as $loc): ?>
                    <tr class="border-b border-gray-50 hover:bg-gray-50/50 transition-colors">
                        <td class="py-4 px-4 font-medium text-gray-800"><?= htmlspecialchars($loc['zone']) ?></td>
                        <td class="py-4 px-4 text-gray-600"><?= htmlspecialchars($loc['shelf']) ?></td>
                        <td class="py-4 px-4 text-gray-600"><?= htmlspecialchars($loc['bin']) ?></td>
                        <td class="py-4 px-4">
                            <?php
                            $badgeClass = 'bg-gray-100 text-gray-600';
                            if($loc['status'] == 'empty') $badgeClass = 'bg-green-100 text-green-700';
                            else if($loc['status'] == 'occupied') $badgeClass = 'bg-blue-100 text-blue-700';
                            else if($loc['status'] == 'full') $badgeClass = 'bg-red-100 text-red-700';
                            ?>
                            <span class="px-3 py-1 rounded-full text-xs font-medium <?= $badgeClass ?>"><?= ucfirst($loc['status']) ?></span>
                        </td>
                        <td class="py-4 px-4 flex justify-end gap-2">
                            <a href="form.php?id=<?= $loc['id'] ?>" class="w-9 h-9 bg-gray-100 text-gray-500 rounded-full flex items-center justify-center hover:bg-gray-200 transition-colors">
                                <span class="material-symbols-outlined text-[18px]">edit</span>
                            </a>
                            <button onclick="deleteLocation(<?= $loc['id'] ?>)" class="w-9 h-9 bg-gray-100 text-gray-500 rounded-full flex items-center justify-center hover:bg-red-50 hover:text-[#e60000] transition-colors">
                                <span class="material-symbols-outlined text-[18px]">delete</span>
                            </button>
                        </td>
                    </tr>
                    <?php endforeach; ?>
                    <?php if(empty($locations)): ?>
                    <tr><td colspan="5" class="py-8 text-center text-gray-500">ยังไม่มีข้อมูลตำแหน่งจัดเก็บในระบบ</td></tr>
                    <?php endif; ?>
                </tbody>
            </table>
        </div>
    </div>
</div>

<script>
function deleteLocation(id) {
    if(confirm('ยืนยันการลบตำแหน่งนี้?')) {
        fetch('api.php', {
            method: 'POST',
            headers: { 'Content-Type': 'application/x-www-form-urlencoded' },
            body: 'action=delete&id=' + id
        }).then(r=>r.json()).then(data => {
            if(data.status === 'success') location.reload();
            else alert('เกิดข้อผิดพลาดในการลบข้อมูล');
        });
    }
}
</script>
<?php require_once '../../includes/footer.php'; ?>