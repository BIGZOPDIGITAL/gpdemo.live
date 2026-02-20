<?php
// File: admin/modules/ai/chat-logs.php
// VERSION: GP Parts Edition - Fixed Admin Join & Theme

session_start();

// 1. เรียกใช้ Config และ Functions ให้ถูกต้องตามโครงสร้าง
require_once '../../../config/database.php';
require_once '../../includes/functions.php';

// 2. ตรวจสอบสิทธิ์ Admin
if (!isset($_SESSION['admin_id'])) {
    header("Location: ../../login.php");
    exit;
}

$page_title = "ประวัติการสนทนา AI";

// --- Pagination Setup ---
$page = isset($_GET['page']) ? (int)$_GET['page'] : 1;
$per_page = 20;
$offset = ($page - 1) * $per_page;

// --- Filter Setup ---
$filter_admin = isset($_GET['admin_id']) ? (int)$_GET['admin_id'] : 0;
$filter_date = isset($_GET['date']) ? $_GET['date'] : '';
$filter_mode = isset($_GET['mode']) ? $_GET['mode'] : '';

// --- Build Query ---
$where_clauses = ["1=1"];
$params = [];

if ($filter_admin > 0) {
    $where_clauses[] = "l.admin_id = ?";
    $params[] = $filter_admin;
}
if ($filter_date) {
    $where_clauses[] = "DATE(l.created_at) = ?";
    $params[] = $filter_date;
}
if ($filter_mode) {
    $where_clauses[] = "l.mode = ?";
    $params[] = $filter_mode;
}

$where_sql = implode(" AND ", $where_clauses);

// Count Total
$count_sql = "SELECT COUNT(*) FROM ai_chat_logs l WHERE $where_sql";
$stmt = $pdo->prepare($count_sql);
$stmt->execute($params);
$total_logs = $stmt->fetchColumn();
$total_pages = ceil($total_logs / $per_page);

// Get Logs (แก้ไข JOIN เป็นตาราง admins)
$sql = "SELECT l.*, a.username, a.name as admin_name 
        FROM ai_chat_logs l 
        LEFT JOIN admins a ON l.admin_id = a.id 
        WHERE $where_sql 
        ORDER BY l.created_at DESC 
        LIMIT $per_page OFFSET $offset";

$stmt = $pdo->prepare($sql);
$stmt->execute($params);
$logs = $stmt->fetchAll(PDO::FETCH_ASSOC);

// Get Admin List for Filter
$admins = $pdo->query("SELECT id, username, name FROM admins ORDER BY name")->fetchAll(PDO::FETCH_ASSOC);

require_once '../../includes/header.php';
?>

<style>
    /* Custom Scrollbar for Code Blocks */
    .code-scroll::-webkit-scrollbar { height: 6px; width: 6px; }
    .code-scroll::-webkit-scrollbar-track { background: #1e293b; }
    .code-scroll::-webkit-scrollbar-thumb { background: #475569; border-radius: 3px; }
    
    .log-card { transition: transform 0.2s, box-shadow 0.2s; }
    .log-card:hover { transform: translateY(-2px); box-shadow: 0 10px 15px -3px rgba(0, 0, 0, 0.1); }
    
    .status-badge { @apply px-2.5 py-0.5 rounded-full text-xs font-medium border; }
</style>

<div class="p-6">
    <div class="mb-6 flex flex-col md:flex-row md:items-center justify-between gap-4">
        <div>
            <h1 class="text-2xl font-bold text-gray-800 flex items-center gap-3">
                <span class="w-10 h-10 rounded-xl bg-red-600 text-white flex items-center justify-center shadow-md">
                    <i class="fas fa-history"></i>
                </span>
                <?php echo $page_title; ?>
            </h1>
            <p class="text-gray-500 text-sm mt-1 ml-14">ตรวจสอบการทำงานและการตอบกลับของ AI</p>
        </div>
        <div>
            <a href="index.php" class="inline-flex items-center px-4 py-2 bg-white   rounded-full  text-sm font-medium text-gray-700 hover:bg-gray-50 shadow-xs transition-colors">
                <i class="fas fa-arrow-left mr-2"></i> กลับหน้าแชท
            </a>
        </div>
    </div>

    <div class="grid grid-cols-2 md:grid-cols-4 lg:grid-cols-6 gap-4 mb-6">
        <?php
        $stats = $pdo->query("SELECT 
            COUNT(*) as total,
            SUM(tokens) as total_tokens,
            SUM(cost) as total_cost,
            COUNT(CASE WHEN mode = 'error' THEN 1 END) as errors,
            COUNT(CASE WHEN mode = 'basic' THEN 1 END) as basic_mode,
            COUNT(CASE WHEN mode = 'pro' THEN 1 END) as pro_mode
            FROM ai_chat_logs")->fetch(PDO::FETCH_ASSOC);
        ?>
        <div class="bg-white p-4 rounded-xl shadow-xs border border-gray-100">
            <div class="text-xs text-gray-500 uppercase font-bold tracking-wider">ทั้งหมด</div>
            <div class="text-2xl font-bold text-gray-800 mt-1"><?php echo number_format($stats['total']); ?></div>
        </div>
        <div class="bg-white p-4 rounded-xl shadow-xs border border-gray-100">
            <div class="text-xs text-gray-500 uppercase font-bold tracking-wider">Basic</div>
            <div class="text-2xl font-bold text-blue-600 mt-1"><?php echo number_format($stats['basic_mode']); ?></div>
        </div>
        <div class="bg-white p-4 rounded-xl shadow-xs border border-gray-100">
            <div class="text-xs text-gray-500 uppercase font-bold tracking-wider">Pro</div>
            <div class="text-2xl font-bold text-red-600 mt-1"><?php echo number_format($stats['pro_mode']); ?></div>
        </div>
        <div class="bg-white p-4 rounded-xl shadow-xs border border-gray-100">
            <div class="text-xs text-gray-500 uppercase font-bold tracking-wider">Error</div>
            <div class="text-2xl font-bold text-orange-500 mt-1"><?php echo number_format($stats['errors']); ?></div>
        </div>
        <div class="bg-white p-4 rounded-xl shadow-xs border border-gray-100">
            <div class="text-xs text-gray-500 uppercase font-bold tracking-wider">Tokens</div>
            <div class="text-2xl font-bold text-purple-600 mt-1"><?php echo number_format($stats['total_tokens']); ?></div>
        </div>
        <div class="bg-white p-4 rounded-xl shadow-xs border border-gray-100">
            <div class="text-xs text-gray-500 uppercase font-bold tracking-wider">Cost (฿)</div>
            <div class="text-2xl font-bold text-green-600 mt-1"><?php echo number_format($stats['total_cost'], 2); ?></div>
        </div>
    </div>

    <div class="bg-white rounded-xl shadow-xs  p-5 mb-6">
        <form method="GET" class="grid grid-cols-1 md:grid-cols-4 gap-4 items-end">
            <div>
                <label class="block text-xs font-medium text-gray-700 mb-1">Admin ผู้ใช้งาน</label>
                <select name="admin_id" class="w-full text-sm border-gray-300 rounded-lg focus:ring-red-500 focus:border-red-500">
                    <option value="0">ทั้งหมด</option>
                    <?php foreach ($admins as $admin): ?>
                        <option value="<?php echo $admin['id']; ?>" <?php echo $filter_admin == $admin['id'] ? 'selected' : ''; ?>>
                            <?php echo htmlspecialchars($admin['name'] . ' (' . $admin['username'] . ')'); ?>
                        </option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div>
                <label class="block text-xs font-medium text-gray-700 mb-1">โหมดการทำงาน</label>
                <select name="mode" class="w-full text-sm border-gray-300 rounded-lg focus:ring-red-500 focus:border-red-500">
                    <option value="">ทั้งหมด</option>
                    <option value="basic" <?php echo $filter_mode == 'basic' ? 'selected' : ''; ?>>Basic Mode</option>
                    <option value="pro" <?php echo $filter_mode == 'pro' ? 'selected' : ''; ?>>Pro Mode</option>
                    <option value="error" <?php echo $filter_mode == 'error' ? 'selected' : ''; ?>>Error</option>
                </select>
            </div>
            <div>
                <label class="block text-xs font-medium text-gray-700 mb-1">วันที่</label>
                <input type="date" name="date" value="<?php echo htmlspecialchars($filter_date); ?>" 
                       class="w-full text-sm border-gray-300 rounded-lg focus:ring-red-500 focus:border-red-500">
            </div>
            <div>
                <button type="submit" class="w-full bg-gray-800 hover:bg-gray-900 text-white py-2 px-4 rounded-full text-sm font-medium transition-colors shadow-xs">
                    <i class="fas fa-filter mr-1"></i> กรองข้อมูล
                </button>
            </div>
        </form>
    </div>

    <div class="space-y-4">
        <?php if (empty($logs)): ?>
            <div class="bg-white rounded-xl shadow-xs  p-12 text-center">
                <div class="w-20 h-20 bg-gray-50 rounded-full flex items-center justify-center mx-auto mb-4">
                    <i class="fas fa-search text-3xl text-gray-300"></i>
                </div>
                <h3 class="text-lg font-medium text-gray-900">ไม่พบประวัติการสนทนา</h3>
                <p class="text-gray-500 mt-1">ลองเปลี่ยนเงื่อนไขการค้นหาหรือเริ่มการสนทนาใหม่</p>
            </div>
        <?php else: ?>
            <?php foreach ($logs as $log): ?>
                <div class="bg-white rounded-xl shadow-xs  p-6 log-card relative overflow-hidden">
                    <div class="absolute left-0 top-0 bottom-0 w-1 
                        <?php echo $log['mode'] === 'error' ? 'bg-orange-500' : ($log['mode'] === 'pro' ? '' : ''); ?>">
                    </div>

                    <div class="flex flex-col md:flex-row md:items-start justify-between gap-4 mb-4 pl-3">
                        <div class="flex items-center gap-3">
                            <div class="w-10 h-10 bg-gray-100 rounded-full flex items-center justify-center text-gray-600 font-bold ">
                                <?php echo strtoupper(substr($log['admin_name'] ?? 'U', 0, 1)); ?>
                            </div>
                            <div>
                                <div class="font-bold text-gray-900">
                                    <?php echo htmlspecialchars($log['admin_name'] ?? 'Unknown Admin'); ?>
                                </div>
                                <div class="text-xs text-gray-500 flex items-center gap-2">
                                    <span><i class="far fa-clock mr-1"></i><?php echo date('d/m/Y H:i:s', strtotime($log['created_at'])); ?></span>
                                    <span>•</span>
                                    <span><?php echo htmlspecialchars($log['username'] ?? '-'); ?></span>
                                </div>
                            </div>
                        </div>

                        <div class="flex flex-wrap items-center gap-2">
                            <?php if ($log['mode'] === 'error'): ?>
                                <span class="px-2.5 py-1 rounded-full text-xs font-bold bg-orange-100 text-orange-700">
                                    <i class="fas fa-exclamation-circle mr-1"></i> Error
                                </span>
                            <?php elseif ($log['mode'] === 'pro'): ?>
                                <span class="px-2.5 py-1 rounded-full text-xs font-bold bg-red-100 text-red-700 ">
                                    <i class="fas fa-magic mr-1"></i> Pro Mode
                                </span>
                            <?php else: ?>
                                <span class="px-2.5 py-1 rounded-full text-xs font-bold bg-blue-100 text-blue-700 ">
                                    <i class="fas fa-bolt mr-1"></i> Basic
                                </span>
                            <?php endif; ?>

                            <span class="px-2.5 py-1 rounded-full text-xs bg-gray-100 text-gray-600 " title="Tokens Usage">
                                <i class="fas fa-microchip mr-1"></i> <?php echo number_format($log['tokens']); ?>
                            </span>
                            <span class="px-2.5 py-1 rounded-full text-xs bg-green-50 text-green-700 " title="Estimated Cost">
                                <i class="fas fa-coins mr-1"></i> ฿<?php echo number_format($log['cost'], 4); ?>
                            </span>
                        </div>
                    </div>

                    <div class="grid grid-cols-1 lg:grid-cols-2 gap-6 pl-3">
                        <div class="space-y-2">
                            <label class="text-xs font-bold text-gray-500 uppercase tracking-wider flex items-center gap-2">
                                <i class="fas fa-user-circle"></i> คำถาม
                            </label>
                            <div class="bg-gray-50 rounded-lg p-3 text-sm text-gray-800 ">
                                <?php echo nl2br(htmlspecialchars($log['question'])); ?>
                            </div>
                        </div>

                        <div class="space-y-2">
                            <label class="text-xs font-bold text-gray-500 uppercase tracking-wider flex items-center gap-2">
                                <i class="fas fa-robot"></i> คำตอบ
                            </label>
                            <div class="bg-white rounded-lg p-3 text-sm text-gray-800  shadow-xs">
                                <?php 
                                    $answer = htmlspecialchars($log['answer']);
                                    // Highlight Important text
                                    $answer = preg_replace('/\*\*(.*?)\*\*/', '<strong class="text-red-600">$1</strong>', $answer);
                                    echo nl2br($answer); 
                                ?>
                            </div>
                        </div>
                    </div>

                    <?php if (!empty($log['sql_query']) || !empty($log['chart_config'])): ?>
                        <div class="mt-4 pl-3 pt-4 border-t border-gray-100">
                            <details class="group">
                                <summary class="flex items-center gap-2 text-xs font-medium text-gray-500 cursor-pointer hover:text-red-600 transition-colors select-none">
                                    <i class="fas fa-chevron-right group-open:rotate-90 transition-transform"></i>
                                    ข้อมูลทางเทคนิค (Debug Info)
                                </summary>
                                
                                <div class="mt-3 grid grid-cols-1 gap-4">
                                    <?php if (!empty($log['sql_query'])): ?>
                                        <div>
                                            <div class="text-[10px] font-bold text-gray-400 uppercase mb-1">Generated SQL</div>
                                            <pre class="bg-gray-900 text-green-400 p-3 rounded-lg text-xs font-mono overflow-x-auto code-scroll border border-gray-800 shadow-inner"><?php echo htmlspecialchars($log['sql_query']); ?></pre>
                                        </div>
                                    <?php endif; ?>

                                    <?php if (!empty($log['chart_config'])): ?>
                                        <div>
                                            <div class="text-[10px] font-bold text-gray-400 uppercase mb-1">Chart Config JSON</div>
                                            <pre class="bg-gray-50 text-gray-600 p-3 rounded-lg text-xs font-mono overflow-x-auto code-scroll "><?php 
                                                $json = json_decode($log['chart_config']);
                                                echo htmlspecialchars(json_encode($json, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE)); 
                                            ?></pre>
                                        </div>
                                    <?php endif; ?>
                                </div>
                            </details>
                        </div>
                    <?php endif; ?>
                </div>
            <?php endforeach; ?>
        <?php endif; ?>
    </div>

    <?php if ($total_pages > 1): ?>
        <div class="flex justify-center items-center gap-2 mt-8">
            <a href="?page=<?php echo max(1, $page - 1); ?>&admin_id=<?php echo $filter_admin; ?>&mode=<?php echo $filter_mode; ?>&date=<?php echo $filter_date; ?>" 
               class="px-4 py-2 bg-white  rounded-lg text-gray-600 hover:bg-gray-50 hover:text-red-600 disabled:opacity-50 transition-colors shadow-xs <?php echo $page <= 1 ? 'pointer-events-none opacity-50' : ''; ?>">
                <i class="fas fa-chevron-left"></i>
            </a>
            
            <div class="hidden md:flex gap-1">
                <?php
                $start = max(1, $page - 2);
                $end = min($total_pages, $page + 2);
                for ($i = $start; $i <= $end; $i++):
                ?>
                    <a href="?page=<?php echo $i; ?>&admin_id=<?php echo $filter_admin; ?>&mode=<?php echo $filter_mode; ?>&date=<?php echo $filter_date; ?>" 
                       class="w-10 h-10 flex items-center justify-center rounded-lg text-sm font-medium transition-all <?php echo $i == $page ? 'bg-red-600 text-white shadow-md' : 'bg-white  text-gray-600 hover:bg-gray-50'; ?>">
                        <?php echo $i; ?>
                    </a>
                <?php endfor; ?>
            </div>
            
            <a href="?page=<?php echo min($total_pages, $page + 1); ?>&admin_id=<?php echo $filter_admin; ?>&mode=<?php echo $filter_mode; ?>&date=<?php echo $filter_date; ?>" 
               class="px-4 py-2 bg-white  rounded-lg text-gray-600 hover:bg-gray-50 hover:text-red-600 disabled:opacity-50 transition-colors shadow-xs <?php echo $page >= $total_pages ? 'pointer-events-none opacity-50' : ''; ?>">
                <i class="fas fa-chevron-right"></i>
            </a>
        </div>
        <div class="text-center text-xs text-gray-400 mt-2">
            หน้า <?php echo $page; ?> จาก <?php echo $total_pages; ?>
        </div>
    <?php endif; ?>
</div>

<?php require_once '../../includes/footer.php'; ?>