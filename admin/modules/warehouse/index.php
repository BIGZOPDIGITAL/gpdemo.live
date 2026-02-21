<?php
// admin/modules/warehouse/index.php
$page_title = 'คลังสินค้า (WMS)';
require_once '../../includes/header.php';

if (!isset($_SESSION['admin_logged_in'])) { 
    header("Location: ../../login.php"); 
    exit(); 
}

// Stats
$stats = [
    'total' => $pdo->query("SELECT COUNT(*) FROM warehouse_locations")->fetchColumn(),
    'empty' => $pdo->query("SELECT COUNT(*) FROM warehouse_locations WHERE status = 'empty'")->fetchColumn(),
    'occupied' => $pdo->query("SELECT COUNT(*) FROM warehouse_locations WHERE status = 'occupied'")->fetchColumn(),
    'full' => $pdo->query("SELECT COUNT(*) FROM warehouse_locations WHERE status = 'full'")->fetchColumn(),
];
?>

<div class="p-6 md:p-8 bg-[#f8fafc] min-h-screen font-sans">
    
    <!-- Header -->
    <div class="flex flex-col md:flex-row justify-between items-start md:items-center gap-4 mb-6">
        <div>
            <h1 class="text-2xl font-black text-gray-800 tracking-tight flex items-center gap-2">
                <span class="material-symbols-outlined text-gray-400">warehouse</span>
                คลังสินค้า (WMS)
            </h1>
            <p class="text-sm text-gray-500 font-medium mt-1">จัดการตำแหน่งจัดเก็บสินค้า</p>
        </div>
        <a href="form.php" class="bg-[#e60000] hover:bg-red-700 text-white px-5 py-2.5 rounded-full font-bold text-sm flex items-center gap-2 transition-all">
            <span class="material-symbols-outlined text-lg">add</span> เพิ่มตำแหน่งใหม่
        </a>
    </div>

    <!-- Stats Cards -->
    <div class="grid grid-cols-2 md:grid-cols-4 gap-4 mb-6">
        <div class="bg-white rounded-2xl p-5 cursor-pointer hover:ring-2 hover:ring-[#e60000] transition-all stat-card" data-filter="all" onclick="filterByStatus('')">
            <p class="text-xs font-bold text-gray-400 uppercase">ทั้งหมด</p>
            <p class="text-2xl font-black text-gray-800 mt-1"><?= number_format($stats['total']) ?></p>
        </div>
        <div class="bg-white rounded-2xl p-5 cursor-pointer hover:ring-2 hover:ring-[#e60000] transition-all stat-card" data-filter="empty" onclick="filterByStatus('empty')">
            <p class="text-xs font-bold text-gray-400 uppercase">ว่าง</p>
            <p class="text-2xl font-black text-emerald-600 mt-1"><?= number_format($stats['empty']) ?></p>
        </div>
        <div class="bg-white rounded-2xl p-5 cursor-pointer hover:ring-2 hover:ring-[#e60000] transition-all stat-card" data-filter="occupied" onclick="filterByStatus('occupied')">
            <p class="text-xs font-bold text-gray-400 uppercase">มีของอยู่</p>
            <p class="text-2xl font-black text-blue-600 mt-1"><?= number_format($stats['occupied']) ?></p>
        </div>
        <div class="bg-white rounded-2xl p-5 cursor-pointer hover:ring-2 hover:ring-[#e60000] transition-all stat-card" data-filter="full" onclick="filterByStatus('full')">
            <p class="text-xs font-bold text-gray-400 uppercase">เต็ม</p>
            <p class="text-2xl font-black text-orange-500 mt-1"><?= number_format($stats['full']) ?></p>
        </div>
    </div>

    <!-- Filters -->
    <div class="bg-white rounded-2xl p-5 mb-6">
        <div class="grid grid-cols-1 md:grid-cols-3 gap-4">
            <div class="md:col-span-2">
                <label class="text-xs font-bold text-gray-400 uppercase mb-2 block ml-4">ค้นหา</label>
                <div class="relative">
                    <span class="material-symbols-outlined absolute left-4 top-1/2 -translate-y-1/2 text-gray-400">search</span>
                    <input type="text" id="searchInput" placeholder="ค้นหา Zone, Shelf, Bin..."
                           class="w-full bg-gray-100 rounded-full pl-12 pr-4 py-3 text-sm outline-none focus:ring-2 focus:ring-[#e60000]"
                           oninput="filterTable()">
                </div>
            </div>
            <div>
                <label class="text-xs font-bold text-gray-400 uppercase mb-2 block ml-4">สถานะ</label>
                <select id="filterStatus" onchange="filterTable()" class="w-full bg-gray-100 rounded-full px-4 py-3 text-sm outline-none">
                    <option value="">ทั้งหมด</option>
                    <option value="empty">ว่าง (Empty)</option>
                    <option value="occupied">มีของอยู่ (Occupied)</option>
                    <option value="full">เต็มแล้ว (Full)</option>
                    <option value="disabled">ปิดใช้งาน</option>
                </select>
            </div>
        </div>
    </div>

    <!-- Bulk Actions Bar -->
    <div id="bulkActionsBar" class="hidden bg-[#313131] text-white rounded-full px-6 py-3 mb-4 flex items-center justify-between">
        <div class="flex items-center gap-3">
            <span class="text-sm">เลือก <strong id="selectedCount">0</strong> รายการ</span>
        </div>
        <div class="flex gap-2">
            <button onclick="bulkUpdateStatus('empty')" class="px-4 py-2 bg-[#171717] hover:bg-black rounded-full text-sm font-bold transition-all">ตั้งเป็นว่าง</button>
            <button onclick="bulkUpdateStatus('occupied')" class="px-4 py-2 bg-[#171717] hover:bg-black rounded-full text-sm font-bold transition-all">ตั้งเป็นมีของ</button>
            <button onclick="bulkDelete()" class="px-4 py-2 bg-[#e60000] hover:bg-red-700 rounded-full text-sm font-bold transition-all">ลบ</button>
            <button onclick="clearSelection()" class="w-9 h-9 bg-gray-700 hover:bg-gray-600 rounded-full flex items-center justify-center">
                <span class="material-symbols-outlined text-sm">close</span>
            </button>
        </div>
    </div>

    <!-- Table -->
    <div class="bg-white rounded-2xl overflow-hidden">
        <div class="overflow-x-auto">
            <table class="w-full text-left border-collapse">
                <thead class="bg-gray-50/50 border-b border-gray-100">
                    <tr>
                        <th class="p-4 pl-5 w-10">
                            <input type="checkbox" id="selectAll" onchange="toggleSelectAll(this)" class="w-4 h-4 rounded accent-[#e60000] cursor-pointer">
                        </th>
                        <th class="p-4 text-xs font-bold text-gray-400 uppercase">รหัสตำแหน่ง</th>
                        <th class="p-4 text-xs font-bold text-gray-400 uppercase">Zone</th>
                        <th class="p-4 text-xs font-bold text-gray-400 uppercase">Shelf</th>
                        <th class="p-4 text-xs font-bold text-gray-400 uppercase">Bin</th>
                        <th class="p-4 text-xs font-bold text-gray-400 uppercase">สถานะ</th>
                        <th class="p-4 text-xs font-bold text-gray-400 uppercase text-right pr-5">จัดการ</th>
                    </tr>
                </thead>
                <tbody id="tableBody">
                    <?php
                    $stmt = $pdo->query("SELECT * FROM warehouse_locations ORDER BY zone ASC, shelf ASC, bin ASC");
                    $locations = $stmt->fetchAll(PDO::FETCH_ASSOC);
                    
                    if (empty($locations)):
                    ?>
                    <tr>
                        <td colspan="7" class="p-12 text-center text-gray-400">
                            <span class="material-symbols-outlined text-4xl text-gray-200 block mb-2">warehouse</span>
                            <p class="font-medium">ยังไม่มีตำแหน่งจัดเก็บ</p>
                            <a href="form.php" class="text-[#e60000] font-bold text-sm hover:underline mt-2 inline-block">+ เพิ่มตำแหน่งใหม่</a>
                        </td>
                    </tr>
                    <?php else: ?>
                    <?php foreach ($locations as $loc): 
                        $locationCode = $loc['zone'] . '-' . $loc['shelf'] . '-' . $loc['bin'];
                        $statusText = ['empty' => 'ว่าง', 'occupied' => 'มีของ', 'full' => 'เต็ม', 'disabled' => 'ปิดใช้งาน'];
                    ?>
                    <tr class="hover:bg-gray-50/80 transition-colors border-b border-gray-50 location-row" 
                        data-id="<?= $loc['id'] ?>" 
                        data-zone="<?= htmlspecialchars($loc['zone']) ?>"
                        data-shelf="<?= htmlspecialchars($loc['shelf']) ?>"
                        data-bin="<?= htmlspecialchars($loc['bin']) ?>"
                        data-status="<?= $loc['status'] ?>">
                        <td class="p-4 pl-5">
                            <input type="checkbox" class="row-cb w-4 h-4 rounded accent-[#e60000] cursor-pointer" value="<?= $loc['id'] ?>" onchange="updateBulkBar()">
                        </td>
                        <td class="p-4">
                            <span class="font-mono text-sm font-bold text-gray-800"><?= htmlspecialchars($locationCode) ?></span>
                        </td>
                        <td class="p-4">
                            <span class="bg-gray-100 text-gray-700 px-3 py-1 rounded-full text-xs font-bold"><?= htmlspecialchars($loc['zone']) ?></span>
                        </td>
                        <td class="p-4 text-sm text-gray-600"><?= htmlspecialchars($loc['shelf']) ?></td>
                        <td class="p-4 text-sm text-gray-600"><?= htmlspecialchars($loc['bin']) ?></td>
                        <td class="p-4">
                            <span class="bg-gray-100 text-gray-600 px-3 py-1 rounded-full text-xs font-bold"><?= $statusText[$loc['status']] ?? $loc['status'] ?></span>
                        </td>
                        <td class="p-4 text-right pr-5">
                            <div class="flex items-center justify-end gap-1">
                                <a href="form.php?id=<?= $loc['id'] ?>" class="w-8 h-8 rounded-full bg-gray-100 flex items-center justify-center text-gray-400 hover:bg-gray-800 hover:text-white transition-all">
                                    <span class="material-symbols-outlined text-lg">edit</span>
                                </a>
                                <button onclick="deleteLocation(<?= $loc['id'] ?>)" class="w-8 h-8 rounded-full bg-gray-100 flex items-center justify-center text-gray-400 hover:bg-[#e60000] hover:text-white transition-all">
                                    <span class="material-symbols-outlined text-lg">delete</span>
                                </button>
                            </div>
                        </td>
                    </tr>
                    <?php endforeach; ?>
                    <?php endif; ?>
                </tbody>
            </table>
        </div>
    </div>
</div>

<!-- Toast -->
<div id="toast" class="fixed bottom-6 right-6 bg-gray-800 text-white px-5 py-3 rounded-full font-medium transform translate-y-20 opacity-0 transition-all z-50"></div>

<script>
let selectedIds = [];

function filterByStatus(status) {
    document.getElementById('filterStatus').value = status;
    document.querySelectorAll('.stat-card').forEach(c => c.classList.remove('ring-2', 'ring-[#e60000]'));
    if (status) {
        document.querySelector(`.stat-card[data-filter="${status}"]`)?.classList.add('ring-2', 'ring-[#e60000]');
    } else {
        document.querySelector('.stat-card[data-filter="all"]')?.classList.add('ring-2', 'ring-[#e60000]');
    }
    filterTable();
}

function filterTable() {
    const search = document.getElementById('searchInput').value.toLowerCase();
    const status = document.getElementById('filterStatus').value;
    
    document.querySelectorAll('.location-row').forEach(row => {
        const zone = row.dataset.zone.toLowerCase();
        const shelf = row.dataset.shelf.toLowerCase();
        const bin = row.dataset.bin.toLowerCase();
        const rowStatus = row.dataset.status;
        
        const matchSearch = !search || zone.includes(search) || shelf.includes(search) || bin.includes(search);
        const matchStatus = !status || rowStatus === status;
        
        row.style.display = (matchSearch && matchStatus) ? '' : 'none';
    });
}

function toggleSelectAll(checkbox) {
    document.querySelectorAll('.row-cb').forEach(cb => {
        if (cb.closest('tr').style.display !== 'none') {
            cb.checked = checkbox.checked;
        }
    });
    updateBulkBar();
}

function updateBulkBar() {
    selectedIds = Array.from(document.querySelectorAll('.row-cb:checked')).map(cb => parseInt(cb.value));
    const bar = document.getElementById('bulkActionsBar');
    
    if (selectedIds.length > 0) {
        bar.classList.remove('hidden');
        document.getElementById('selectedCount').textContent = selectedIds.length;
    } else {
        bar.classList.add('hidden');
    }
}

function clearSelection() {
    document.querySelectorAll('.row-cb').forEach(cb => cb.checked = false);
    document.getElementById('selectAll').checked = false;
    updateBulkBar();
}

function deleteLocation(id) {
    if (!confirm('ยืนยันการลบตำแหน่งนี้?')) return;
    
    const fd = new FormData();
    fd.append('action', 'delete');
    fd.append('id', id);
    
    fetch('api.php', { method: 'POST', body: fd })
        .then(r => r.json())
        .then(data => {
            if (data.status === 'success' || data.success) {
                showToast('ลบสำเร็จ');
                setTimeout(() => location.reload(), 1000);
            } else {
                alert('เกิดข้อผิดพลาด');
            }
        });
}

function bulkUpdateStatus(status) {
    if (!selectedIds.length) return;
    if (!confirm(`เปลี่ยนสถานะ ${selectedIds.length} รายการ?`)) return;
    
    const fd = new FormData();
    fd.append('action', 'bulk_status');
    fd.append('ids', JSON.stringify(selectedIds));
    fd.append('status', status);
    
    fetch('api.php', { method: 'POST', body: fd })
        .then(r => r.json())
        .then(data => {
            if (data.success) {
                showToast('อัปเดตสำเร็จ');
                setTimeout(() => location.reload(), 1000);
            } else {
                alert('เกิดข้อผิดพลาด');
            }
        });
}

function bulkDelete() {
    if (!selectedIds.length) return;
    if (!confirm(`ลบ ${selectedIds.length} รายการ?`)) return;
    
    const fd = new FormData();
    fd.append('action', 'bulk_delete');
    fd.append('ids', JSON.stringify(selectedIds));
    
    fetch('api.php', { method: 'POST', body: fd })
        .then(r => r.json())
        .then(data => {
            if (data.success) {
                showToast('ลบสำเร็จ');
                setTimeout(() => location.reload(), 1000);
            } else {
                alert('เกิดข้อผิดพลาด');
            }
        });
}

function showToast(msg) {
    const toast = document.getElementById('toast');
    toast.textContent = msg;
    toast.classList.remove('translate-y-20', 'opacity-0');
    setTimeout(() => toast.classList.add('translate-y-20', 'opacity-0'), 2500);
}
</script>

<?php require_once '../../includes/footer.php'; ?>
