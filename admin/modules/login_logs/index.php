<?php
// admin/modules/login_logs/index.php - โมดูลดู Log การ Login (Admin + User)
session_start();
require_once '../../../config/database.php';
require_once '../../includes/header.php';

if (!isset($_SESSION['admin_logged_in'])) {
    header("Location: ../../login.php");
    exit();
}

$page_title = "Login Logs";
$current_page = "login_logs";

// ตัวกรองจาก GET
$filter_type = isset($_GET['type']) && in_array($_GET['type'], ['admin', 'user'], true) ? $_GET['type'] : '';
$filter_date_from = isset($_GET['date_from']) ? trim($_GET['date_from']) : '';
$filter_date_to = isset($_GET['date_to']) ? trim($_GET['date_to']) : '';
$filter_search = isset($_GET['search']) ? trim($_GET['search']) : '';
$page = max(1, (int)($_GET['page'] ?? 1));
$per_page = 50;
$offset = ($page - 1) * $per_page;

// Build query
$where = [];
$params = [];
if ($filter_type !== '') {
    $where[] = "ll.login_type = ?";
    $params[] = $filter_type;
}
if ($filter_date_from !== '') {
    $where[] = "DATE(ll.created_at) >= ?";
    $params[] = $filter_date_from;
}
if ($filter_date_to !== '') {
    $where[] = "DATE(ll.created_at) <= ?";
    $params[] = $filter_date_to;
}
if ($filter_search !== '') {
    $where[] = "(ll.identifier LIKE ? OR ll.ip_address LIKE ?)";
    $params[] = '%' . $filter_search . '%';
    $params[] = '%' . $filter_search . '%';
}
$where_sql = count($where) ? 'WHERE ' . implode(' AND ', $where) : '';

// นับรวม
$count_sql = "SELECT COUNT(*) FROM login_logs ll $where_sql";
try {
    $stmt = $pdo->prepare($count_sql);
    $stmt->execute($params);
    $total = (int) $stmt->fetchColumn();
} catch (PDOException $e) {
    $total = 0;
}

// ดึงรายการ (ใช้ alias ll เผื่ออนาคต join กับ admins/users)
$list_sql = "SELECT ll.* FROM login_logs ll $where_sql ORDER BY ll.created_at DESC LIMIT " . (int)$per_page . " OFFSET " . (int)$offset;
try {
    $stmt = $pdo->prepare($list_sql);
    $stmt->execute($params);
    $logs = $stmt->fetchAll(PDO::FETCH_ASSOC);
} catch (PDOException $e) {
    $logs = [];
}

$total_pages = $total > 0 ? (int) ceil($total / $per_page) : 1;

// Label สำหรับประเภทและวิธีเข้า
$type_labels = ['admin' => 'Admin', 'user' => 'ลูกค้า'];
$method_labels = ['form' => 'ฟอร์ม', 'google' => 'Google', 'line' => 'LINE'];
?>

<div class="p-6 bg-[#f8fafc] min-h-screen">
    <div class="flex justify-between items-center mb-6">
        <div>
            <h1 class="text-2xl font-black text-gray-800 tracking-tight">Login Logs</h1>
            <p class="text-sm text-gray-500 font-medium mt-1">ประวัติการเข้าสู่ระบบ (Admin และ User) — ใคร เข้าเมื่อไหร่ เบราว์เซอร์ IP</p>
        </div>
        <?php
        $export_params = array_filter([
            'type' => $filter_type,
            'date_from' => $filter_date_from,
            'date_to' => $filter_date_to,
            'search' => $filter_search,
        ]);
        $export_url = 'export.php' . (count($export_params) ? '?' . http_build_query($export_params) : '');
        ?>
        <a href="<?php echo htmlspecialchars($export_url); ?>" class="bg-gray-800 hover:bg-gray-900 text-white px-6 py-3 rounded-full font-bold transition-all flex items-center gap-2">
            <span class="material-symbols-outlined text-[20px]">download</span> Export CSV
        </a>
    </div>

    <!-- ตัวกรอง -->
    <div class="bg-white p-6 rounded-[24px] mb-6">
        <form method="get" action="" class="grid grid-cols-1 md:grid-cols-5 gap-4 items-end">
            <div>
                <label class="text-xs font-bold text-gray-400 uppercase tracking-wider mb-2 block">ประเภท</label>
                <select name="type" class="w-full bg-gray-100 border-none rounded-full px-4 py-3 text-sm font-medium text-gray-700 focus:ring-2 focus:ring-[#e60000] focus:bg-white outline-none appearance-none cursor-pointer">
                    <option value="">ทั้งหมด</option>
                    <option value="admin" <?php echo $filter_type === 'admin' ? 'selected' : ''; ?>>Admin</option>
                    <option value="user" <?php echo $filter_type === 'user' ? 'selected' : ''; ?>>ลูกค้า</option>
                </select>
            </div>
            <div>
                <label class="text-xs font-bold text-gray-400 uppercase tracking-wider mb-2 block">จากวันที่</label>
                <input type="date" name="date_from" value="<?php echo htmlspecialchars($filter_date_from); ?>"
                       class="w-full bg-gray-100 border-none rounded-full px-4 py-3 text-sm font-medium text-gray-700 focus:ring-2 focus:ring-[#e60000] focus:bg-white outline-none">
            </div>
            <div>
                <label class="text-xs font-bold text-gray-400 uppercase tracking-wider mb-2 block">ถึงวันที่</label>
                <input type="date" name="date_to" value="<?php echo htmlspecialchars($filter_date_to); ?>"
                       class="w-full bg-gray-100 border-none rounded-full px-4 py-3 text-sm font-medium text-gray-700 focus:ring-2 focus:ring-[#e60000] focus:bg-white outline-none">
            </div>
            <div>
                <label class="text-xs font-bold text-gray-400 uppercase tracking-wider mb-2 block">ค้นหา (อีเมล/username/IP)</label>
                <input type="text" name="search" value="<?php echo htmlspecialchars($filter_search); ?>"
                       placeholder="อีเมล, username หรือ IP"
                       class="w-full bg-gray-100 border-none rounded-full px-4 py-3 text-sm font-medium text-gray-700 placeholder-gray-400 focus:ring-2 focus:ring-[#e60000] focus:bg-white outline-none">
            </div>
            <div class="flex gap-2">
                <button type="submit" class="bg-[#e60000] hover:bg-[#cc0000] text-white px-6 py-3 rounded-full font-bold transition-all flex items-center gap-2">
                    <span class="material-symbols-outlined text-[20px]">search</span> กรอง
                </button>
                <a href="index.php" class="bg-gray-200 hover:bg-gray-300 text-gray-700 px-6 py-3 rounded-full font-bold transition-all flex items-center gap-2">
                    ล้าง
                </a>
            </div>
        </form>
    </div>

    <!-- ตาราง -->
    <div class="bg-white rounded-2xl overflow-hidden flex flex-col">
        <div class="overflow-x-auto">
            <table class="w-full text-left border-collapse">
                <thead class="bg-gray-50/50 border-b border-gray-100">
                    <tr>
                        <th class="p-4 text-xs font-extrabold text-gray-400 uppercase tracking-wider pl-6">วันเวลา</th>
                        <th class="p-4 text-xs font-extrabold text-gray-400 uppercase tracking-wider">ประเภท</th>
                        <th class="p-4 text-xs font-extrabold text-gray-400 uppercase tracking-wider">ตัวระบุ</th>
                        <th class="p-4 text-xs font-extrabold text-gray-400 uppercase tracking-wider">IP</th>
                        <th class="p-4 text-xs font-extrabold text-gray-400 uppercase tracking-wider">เบราว์เซอร์</th>
                        <th class="p-4 text-xs font-extrabold text-gray-400 uppercase tracking-wider">แพลตฟอร์ม</th>
                        <th class="p-4 text-xs font-extrabold text-gray-400 uppercase tracking-wider">วิธีเข้า</th>
                        <th class="p-4 text-xs font-extrabold text-gray-400 uppercase tracking-wider pr-6">User-Agent</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-gray-50">
                    <?php if (empty($logs)): ?>
                    <tr>
                        <td colspan="8" class="p-12 text-center text-gray-400">
                            <span class="material-symbols-outlined text-4xl mb-2 text-gray-300 block">history</span>
                            ยังไม่มี log หรือไม่พบข้อมูลตามตัวกรอง
                        </td>
                    </tr>
                    <?php else: ?>
                    <?php foreach ($logs as $row): 
                        $type_label = $type_labels[$row['login_type']] ?? $row['login_type'];
                        $method_label = $method_labels[$row['login_method']] ?? $row['login_method'];
                        $type_badge = $row['login_type'] === 'admin' ? 'bg-amber-100 text-amber-800' : 'bg-blue-50 text-blue-700';
                    ?>
                    <tr class="hover:bg-gray-50/80 transition-colors">
                        <td class="p-4 pl-6 text-sm text-gray-700 font-medium whitespace-nowrap">
                            <?php echo htmlspecialchars(date('d/m/Y H:i', strtotime($row['created_at']))); ?>
                        </td>
                        <td class="p-4">
                            <span class="px-2.5 py-1 rounded-full text-xs font-bold <?php echo $type_badge; ?>">
                                <?php echo htmlspecialchars($type_label); ?>
                            </span>
                        </td>
                        <td class="p-4 text-sm font-medium text-gray-800">
                            <?php echo htmlspecialchars($row['identifier'] ?: '-'); ?>
                        </td>
                        <td class="p-4">
                            <code class="text-xs bg-gray-100 px-2 py-1 rounded text-gray-700"><?php echo htmlspecialchars($row['ip_address'] ?: '-'); ?></code>
                        </td>
                        <td class="p-4 text-sm text-gray-600"><?php echo htmlspecialchars($row['browser'] ?: '-'); ?></td>
                        <td class="p-4 text-sm text-gray-600"><?php echo htmlspecialchars($row['platform'] ?: '-'); ?></td>
                        <td class="p-4 text-sm text-gray-600"><?php echo htmlspecialchars($method_label); ?></td>
                        <td class="p-4 pr-6 text-xs text-gray-500 max-w-[200px] truncate" title="<?php echo htmlspecialchars($row['user_agent'] ?? ''); ?>">
                            <?php echo htmlspecialchars($row['user_agent'] ?: '-'); ?>
                        </td>
                    </tr>
                    <?php endforeach; ?>
                    <?php endif; ?>
                </tbody>
            </table>
        </div>
        <div class="p-4 border-t border-gray-100 flex items-center justify-between flex-wrap gap-2">
            <span class="text-xs font-medium text-gray-500">
                แสดง <?php echo count($logs); ?> รายการ จากทั้งหมด <?php echo number_format($total); ?> รายการ
            </span>
            <?php if ($total_pages > 1): ?>
            <div class="flex items-center gap-2">
                <?php
                $query_params = $_GET;
                if (isset($query_params['page'])) unset($query_params['page']);
                $base_url = 'index.php?' . http_build_query($query_params);
                $base_url = rtrim($base_url, '?');
                if (strpos($base_url, '=') !== false) { $base_url .= '&'; } else { $base_url .= '?'; }
                ?>
                <?php if ($page > 1): ?>
                <a href="<?php echo $base_url; ?>page=<?php echo $page - 1; ?>" class="px-4 py-2 rounded-full bg-gray-100 hover:bg-gray-200 text-gray-700 text-sm font-bold transition-all">ก่อนหน้า</a>
                <?php endif; ?>
                <span class="px-3 py-2 text-sm text-gray-600">หน้า <?php echo $page; ?> / <?php echo $total_pages; ?></span>
                <?php if ($page < $total_pages): ?>
                <a href="<?php echo $base_url; ?>page=<?php echo $page + 1; ?>" class="px-4 py-2 rounded-full bg-gray-100 hover:bg-gray-200 text-gray-700 text-sm font-bold transition-all">ถัดไป</a>
                <?php endif; ?>
            </div>
            <?php endif; ?>
        </div>
    </div>
</div>
