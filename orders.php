<?php
// path/filename: GPFF/orders.php

session_start();
require_once 'config/config.php';
require_once 'config/database.php';
require_once 'includes/functions.php';

if (!isset($_SESSION['user_id'])) { header("Location: login.php"); exit(); }
$user_id = $_SESSION['user_id'];

// ==========================================
//  CANCEL LOGIC
// ==========================================
if ($_SERVER['REQUEST_METHOD'] == 'POST' && isset($_POST['action']) && $_POST['action'] == 'cancel') {
    $order_id = (int)$_POST['order_id'];
    $stmt = $pdo->prepare("SELECT status FROM orders WHERE id = ? AND user_id = ?");
    $stmt->execute([$order_id, $user_id]);
    $chk = $stmt->fetch();
    if ($chk && $chk['status'] == 'pending_payment') {
        $pdo->prepare("UPDATE orders SET status = 'cancelled' WHERE id = ?")->execute([$order_id]);
    }
    header("Location: orders.php"); exit();
}

// ==========================================
//  AJAX: Search & Filter
// ==========================================
if (isset($_GET['ajax']) && $_GET['ajax'] == '1') {
    header('Content-Type: application/json');

    $where = "WHERE user_id = ?";
    $params = [$user_id];

    $search = trim($_GET['search'] ?? '');
    $status = $_GET['status'] ?? '';
    $sort   = $_GET['sort']   ?? 'newest';

    if (!empty($search)) {
        $s = "%$search%";
        $where .= " AND (order_number LIKE ? OR shipping_name LIKE ?)";
        $params[] = $s; $params[] = $s;
    }

    if (!empty($status) && $status !== 'all') {
        $where .= " AND status = ?";
        $params[] = $status;
    }

    $orderBy = "ORDER BY created_at DESC";
    if ($sort === 'oldest')     $orderBy = "ORDER BY created_at ASC";
    if ($sort === 'price_high') $orderBy = "ORDER BY total_amount DESC";

    $stmt = $pdo->prepare("SELECT o.*, 
        (SELECT COUNT(*) FROM order_items WHERE order_id = o.id) as items_count,
        (SELECT p.name FROM order_items oi LEFT JOIN products p ON oi.product_id = p.id WHERE oi.order_id = o.id LIMIT 1) as first_product_name,
        (SELECT p.images FROM order_items oi LEFT JOIN products p ON oi.product_id = p.id WHERE oi.order_id = o.id LIMIT 1) as first_images
        FROM orders o $where $orderBy");
    $stmt->execute($params);
    $orders = $stmt->fetchAll(PDO::FETCH_ASSOC);

    $result = [];
    $statusMap = [
        'pending_payment'    => ['label'=>'รอชำระเงิน',     'cls'=>'bg-orange-100 text-orange-600',  'ico'=>'pending'],
        'pending_slip_check' => ['label'=>'รอตรวจสลิป',     'cls'=>'bg-yellow-100 text-yellow-700',  'ico'=>'hourglass_top'],
        'paid'               => ['label'=>'ชำระแล้ว',       'cls'=>'bg-blue-100 text-blue-700',      'ico'=>'check_circle'],
        'shipping'           => ['label'=>'กำลังจัดส่ง',   'cls'=>'bg-purple-100 text-purple-700',  'ico'=>'local_shipping'],
        'completed'          => ['label'=>'สำเร็จ',          'cls'=>'bg-green-100 text-green-700',    'ico'=>'task_alt'],
        'cancelled'          => ['label'=>'ยกเลิก',          'cls'=>'bg-red-100 text-red-600',        'ico'=>'cancel'],
    ];

    foreach ($orders as $o) {
        $s  = $o['status'];
        $sm = $statusMap[$s] ?? ['label'=>$s,'cls'=>'bg-gray-100 text-gray-500','ico'=>'help'];

        $thumb = 'assets/images/no-image.png';
        $imgs  = json_decode($o['first_images'] ?? '[]', true);
        if (!empty($imgs)) {
            $thumb = (strpos($imgs[0],'http')===0) ? $imgs[0] : $imgs[0];
        }

        $result[] = [
            'id'           => $o['id'],
            'order_number' => $o['order_number'],
            'total_amount' => number_format($o['total_amount']),
            'created_at'   => date('d/m/Y H:i', strtotime($o['created_at'])),
            'status'       => $s,
            'status_label' => $sm['label'],
            'status_cls'   => $sm['cls'],
            'status_ico'   => $sm['ico'],
            'items_count'  => (int)$o['items_count'],
            'first_product'=> $o['first_product_name'] ?? 'ไม่ระบุสินค้า',
            'thumb'        => $thumb,
            'shipping_name'=> $o['shipping_name'],
        ];
    }

    echo json_encode(['success'=>true,'data'=>$result,'count'=>count($result)]);
    exit();
}

// ==========================================
//  COUNT PER STATUS (for filter badges)
// ==========================================
$stmtCount = $pdo->prepare("SELECT status, COUNT(*) as cnt FROM orders WHERE user_id = ? GROUP BY status");
$stmtCount->execute([$user_id]);
$statusCounts = [];
$totalOrders = 0;
foreach ($stmtCount->fetchAll(PDO::FETCH_ASSOC) as $row) {
    $statusCounts[$row['status']] = (int)$row['cnt'];
    $totalOrders += (int)$row['cnt'];
}

$page_title = "ประวัติการสั่งซื้อ | GP.Parts";
require_once 'includes/header.php';
?>

<main class="bg-[#f8fafc] w-full max-w-[1440px] mx-auto px-4 md:px-6 py-6 font-sans min-h-[80vh]">

    <nav class="flex items-center gap-2 text-sm text-gray-500 mb-6">
        <a href="index.php" class="hover:text-[#e60000] transition-colors font-medium">หน้าแรก</a>
        <span class="material-symbols-outlined text-[14px]">chevron_right</span>
        <span class="text-gray-800 font-semibold">ประวัติการสั่งซื้อ</span>
    </nav>

    <div class="flex flex-col lg:flex-row gap-6">

        <aside class="hidden lg:block lg:w-1/4 flex-shrink-0">
            <?php require_once 'includes/user_sidebar.php'; ?>
        </aside>

        <div class="flex-1 lg:w-3/4 min-w-0 space-y-4">

            <!-- Header + Search -->
            <div class="bg-white rounded-[24px] shadow-xs p-6">
                <div class="flex flex-col sm:flex-row sm:items-center gap-4 mb-5">
                    <div class="flex-1">
                        <h1 class="text-xl font-bold text-gray-900 flex items-center gap-2">
                            <span class="material-symbols-outlined text-[#e60000]">receipt_long</span>
                            รายการคำสั่งซื้อ
                        </h1>
                        <p class="text-xs text-gray-400 mt-1">ทั้งหมด <span id="total-badge"><?= $totalOrders ?></span> รายการ</p>
                    </div>
                    <!-- Sort -->
                    <select id="sort-select" class="bg-gray-100 border-none rounded-full px-5 py-2.5 text-sm font-medium text-gray-600 focus:ring-2 focus:ring-[#e60000] focus:bg-white transition-all cursor-pointer appearance-none pr-9 relative">
                        <option value="newest">ล่าสุดก่อน</option>
                        <option value="oldest">เก่าสุดก่อน</option>
                        <option value="price_high">ราคาสูงสุด</option>
                    </select>
                </div>

                <!-- Search Input -->
                <div class="relative mb-4">
                    <span class="material-symbols-outlined absolute left-5 top-1/2 -translate-y-1/2 text-gray-400 text-xl pointer-events-none">search</span>
                    <input 
                        type="text" 
                        id="search-input" 
                        placeholder="ค้นหา เลข Order, ชื่อผู้รับ..." 
                        class="w-full bg-gray-100 border-none rounded-full pl-14 pr-5 py-3.5 text-sm focus:ring-2 focus:ring-[#e60000] focus:bg-white transition-all"
                        autocomplete="off"
                    >
                    <div id="search-spinner" class="hidden absolute right-5 top-1/2 -translate-y-1/2">
                        <span class="material-symbols-outlined text-gray-400 text-xl animate-spin">sync</span>
                    </div>
                </div>

                <!-- Status Filter Pills -->
                <div class="flex flex-wrap gap-2" id="status-filters">
                    <?php
                    $filterDefs = [
                        ['value'=>'all',                'label'=>'ทั้งหมด',       'color'=>'gray'],
                        ['value'=>'pending_payment',    'label'=>'รอชำระ',        'color'=>'orange'],
                        ['value'=>'pending_slip_check', 'label'=>'รอตรวจสลิป',   'color'=>'yellow'],
                        ['value'=>'paid',               'label'=>'ชำระแล้ว',      'color'=>'blue'],
                        ['value'=>'shipping',           'label'=>'จัดส่ง',        'color'=>'purple'],
                        ['value'=>'completed',          'label'=>'สำเร็จ',         'color'=>'green'],
                        ['value'=>'cancelled',          'label'=>'ยกเลิก',         'color'=>'red'],
                    ];
                    foreach ($filterDefs as $f):
                        $cnt = ($f['value'] === 'all') ? $totalOrders : ($statusCounts[$f['value']] ?? 0);
                        if ($cnt === 0 && $f['value'] !== 'all') continue;
                    ?>
                    <button 
                        class="filter-pill flex items-center gap-1.5 px-4 py-2 rounded-full text-xs font-bold border-2 transition-all <?= $f['value']==='all' ? 'border-[#e60000] bg-[#e60000] text-white' : 'border-gray-200 bg-white text-gray-500 hover:border-gray-300' ?>"
                        data-status="<?= $f['value'] ?>"
                    >
                        <?= $f['label'] ?>
                        <span class="<?= $f['value']==='all' ? 'bg-white/20' : 'bg-gray-100' ?> px-1.5 py-0.5 rounded-full text-[10px] pill-count"><?= $cnt ?></span>
                    </button>
                    <?php endforeach; ?>
                </div>
            </div>

            <!-- Orders List -->
            <div id="orders-container" class="space-y-3">
                <!-- Skeleton -->
                <?php for($s=0;$s<3;$s++): ?>
                <div class="bg-white rounded-[20px] p-5 animate-pulse">
                    <div class="flex gap-4">
                        <div class="w-16 h-16 rounded-xl bg-gray-100 shrink-0"></div>
                        <div class="flex-1 space-y-2 pt-1">
                            <div class="h-4 bg-gray-100 rounded-full w-2/3"></div>
                            <div class="h-3 bg-gray-100 rounded-full w-1/3"></div>
                            <div class="h-3 bg-gray-100 rounded-full w-1/2"></div>
                        </div>
                        <div class="w-24 space-y-2 pt-1">
                            <div class="h-5 bg-gray-100 rounded-full"></div>
                            <div class="h-8 bg-gray-100 rounded-full"></div>
                        </div>
                    </div>
                </div>
                <?php endfor; ?>
            </div>

            <!-- Empty State (hidden by default) -->
            <div id="empty-state" class="hidden bg-white rounded-[24px] p-16 text-center shadow-xs">
                <div class="w-20 h-20 bg-gray-50 rounded-full flex items-center justify-center mx-auto mb-5">
                    <span class="material-symbols-outlined text-4xl text-gray-300">search_off</span>
                </div>
                <h3 class="text-lg font-bold text-gray-700 mb-2">ไม่พบรายการสั่งซื้อ</h3>
                <p class="text-sm text-gray-400 mb-6">ลองเปลี่ยนคำค้นหาหรือตัวกรองใหม่</p>
                <button onclick="resetFilters()" class="bg-[#e60000] text-white px-8 py-3 rounded-full font-bold shadow-lg hover:bg-red-700 transition-all">
                    ล้างตัวกรอง
                </button>
            </div>

        </div>
    </div>
</main>

<!-- Cancel Modal -->
<div id="cancel-modal" class="fixed inset-0 bg-black/50 hidden z-50 flex items-center justify-center p-4 backdrop-blur-sm">
    <div class="bg-white rounded-[28px] p-8 w-full max-w-sm shadow-2xl">
        <div class="w-14 h-14 bg-red-50 rounded-full flex items-center justify-center mx-auto mb-5">
            <span class="material-symbols-outlined text-[#e60000] text-3xl">warning</span>
        </div>
        <h3 class="text-lg font-bold text-gray-900 text-center mb-2">ยืนยันการยกเลิก?</h3>
        <p class="text-sm text-gray-400 text-center mb-6">คำสั่งซื้อนี้จะถูกยกเลิกและไม่สามารถกู้คืนได้</p>
        <form id="cancel-form" method="POST">
            <input type="hidden" name="action" value="cancel">
            <input type="hidden" name="order_id" id="cancel-order-id">
            <div class="flex gap-3">
                <button type="button" onclick="closeCancelModal()" class="flex-1 bg-white border border-gray-200 text-gray-500 py-3 rounded-full font-bold hover:bg-gray-50 transition-all">
                    ไม่ยกเลิก
                </button>
                <button type="submit" class="flex-1 bg-[#e60000] text-white py-3 rounded-full font-bold shadow-lg shadow-red-500/20 hover:bg-red-700 transition-all">
                    ยืนยันยกเลิก
                </button>
            </div>
        </form>
    </div>
</div>

<script>
// ==========================================
//  State
// ==========================================
let currentSearch = '';
let currentStatus = 'all';
let currentSort   = 'newest';
let searchTimer;

// ==========================================
//  Init
// ==========================================
document.addEventListener('DOMContentLoaded', function () {
    loadOrders();

    // Search input with debounce
    document.getElementById('search-input').addEventListener('input', function () {
        currentSearch = this.value.trim();
        clearTimeout(searchTimer);
        searchTimer = setTimeout(loadOrders, 350);
    });

    // Sort select
    document.getElementById('sort-select').addEventListener('change', function () {
        currentSort = this.value;
        loadOrders();
    });

    // Filter pills
    document.querySelectorAll('.filter-pill').forEach(btn => {
        btn.addEventListener('click', function () {
            currentStatus = this.dataset.status;
            document.querySelectorAll('.filter-pill').forEach(b => {
                b.classList.remove('border-[#e60000]','bg-[#e60000]','text-white');
                b.classList.add('border-gray-200','bg-white','text-gray-500');
                b.querySelector('.pill-count').classList.replace('bg-white/20','bg-gray-100');
            });
            this.classList.add('border-[#e60000]','bg-[#e60000]','text-white');
            this.classList.remove('border-gray-200','bg-white','text-gray-500');
            this.querySelector('.pill-count').classList.replace('bg-gray-100','bg-white/20');
            loadOrders();
        });
    });
});

// ==========================================
//  Load Orders via AJAX
// ==========================================
function loadOrders() {
    const spinner = document.getElementById('search-spinner');
    spinner.classList.remove('hidden');

    const params = new URLSearchParams({
        ajax: '1',
        search: currentSearch,
        status: currentStatus,
        sort:   currentSort,
    });

    fetch(`orders.php?${params}`)
        .then(r => r.json())
        .then(data => {
            spinner.classList.add('hidden');
            if (data.success) {
                renderOrders(data.data);
                document.getElementById('total-badge').textContent = data.count;
            }
        })
        .catch(() => spinner.classList.add('hidden'));
}

// ==========================================
//  Render Order Cards
// ==========================================
function renderOrders(orders) {
    const container = document.getElementById('orders-container');
    const emptyState = document.getElementById('empty-state');

    if (orders.length === 0) {
        container.innerHTML = '';
        emptyState.classList.remove('hidden');
        return;
    }

    emptyState.classList.add('hidden');

    const statusColors = {
        'pending_payment':    'bg-orange-50 text-orange-600 border-orange-100',
        'pending_slip_check': 'bg-yellow-50 text-yellow-700 border-yellow-100',
        'paid':               'bg-blue-50 text-blue-700 border-blue-100',
        'shipping':           'bg-purple-50 text-purple-700 border-purple-100',
        'completed':          'bg-green-50 text-green-700 border-green-100',
        'cancelled':          'bg-red-50 text-red-500 border-red-100',
    };

    let html = '';
    orders.forEach(o => {
        const statusCls = statusColors[o.status] || 'bg-gray-100 text-gray-500 border-gray-100';
        const isPending = o.status === 'pending_payment';
        const isCancelled = o.status === 'cancelled';

        const actionBtns = isPending
            ? `<a href="payment.php?order_id=${o.id}" class="flex-1 sm:flex-none bg-[#e60000] text-white px-5 py-2.5 rounded-full font-bold text-sm shadow-lg shadow-red-500/20 hover:bg-red-700 transition-all text-center flex items-center justify-center gap-1.5">
                    <span class="material-symbols-outlined text-base">upload_file</span> แจ้งโอน
               </a>
               <a href="order-detail.php?id=${o.id}" class="flex-1 sm:flex-none bg-white border border-gray-200 text-gray-700 px-4 py-2.5 rounded-full font-bold text-sm hover:bg-gray-50 transition-all text-center flex items-center justify-center gap-1.5">
                    <span class="material-symbols-outlined text-base">open_in_new</span> รายละเอียด
               </a>
               <button onclick="openCancelModal(${o.id})" class="sm:flex-none bg-white border border-gray-200 text-gray-400 px-4 py-2.5 rounded-full font-bold text-sm hover:border-red-200 hover:text-red-500 transition-all">
                    ยกเลิก
               </button>`
            : `<a href="order-detail.php?id=${o.id}" class="flex-1 sm:flex-none bg-white border border-gray-200 text-gray-700 px-5 py-2.5 rounded-full font-bold text-sm hover:bg-gray-50 transition-all text-center flex items-center justify-center gap-1.5">
                    <span class="material-symbols-outlined text-base">open_in_new</span> รายละเอียด
               </a>`;

        html += `
        <div class="bg-white rounded-[20px]  transition-all duration-200 overflow-hidden ${isCancelled ? 'opacity-60' : ''}">
            
            <!-- Top: Order number + status -->
            <div class="flex items-center justify-between px-5 pt-4 pb-3 border-b border-gray-50">
                <div class="flex items-center gap-2">
                    <span class="font-black text-gray-900 text-sm">#${o.order_number}</span>
                    <span class="text-xs text-gray-400">${o.created_at}</span>
                </div>
                <span class="inline-flex items-center gap-1 px-3 py-1 rounded-full text-[11px] font-bold border ${statusCls}">
                    <span class="material-symbols-outlined text-[12px]">${o.status_ico}</span>
                    ${o.status_label}
                </span>
            </div>

            <!-- Body: Product + amount + actions -->
            <div class="p-5 flex flex-col sm:flex-row sm:items-center gap-4">
                
                <!-- Product Thumb + Info -->
                <div class="flex items-center gap-4 flex-1 min-w-0">
                    <div class="w-16 h-16 rounded-xl bg-gray-50 border border-gray-100 overflow-hidden shrink-0">
                        <img src="${o.thumb}" class="w-full h-full object-cover" onerror="this.src='assets/images/no-image.png'">
                    </div>
                    <div class="min-w-0">
                        <p class="font-semibold text-gray-800 text-sm line-clamp-2 leading-relaxed">${o.first_product}</p>
                        <p class="text-xs text-gray-400 mt-1">${o.items_count > 1 ? `+ ${o.items_count-1} รายการอื่น` : ''}</p>
                        <p class="text-xs text-gray-500 mt-1 truncate flex items-center gap-1">
                            <span class="material-symbols-outlined text-[12px]">person</span>${o.shipping_name}
                            ${o.shipping_province ? '<span class="ml-1 text-[10px] bg-gray-100 text-gray-500 px-1.5 py-0.5 rounded-full font-medium">'+o.shipping_province+'</span>' : ''}
                        </p>
                    </div>
                </div>

                <!-- Amount + Actions -->
                <div class="flex sm:flex-col items-center sm:items-end gap-3 shrink-0">
                    <div class="text-right">
                        <p class="text-[10px] text-gray-400 font-bold uppercase">ยอดชำระ</p>
                        <p class="text-xl font-black text-[#e60000]">฿${o.total_amount}</p>
                    </div>
                    <div class="flex gap-2 flex-wrap sm:flex-nowrap justify-end">
                        ${actionBtns}
                    </div>
                </div>
            </div>

            ${isPending ? `
            <div class="px-5 pb-4">
                <div class="bg-orange-50 border border-orange-100 rounded-xl px-4 py-2.5 flex items-center gap-2">
                    <span class="material-symbols-outlined text-orange-500 text-base">info</span>
                    <p class="text-xs text-orange-700 font-medium">กรุณาชำระเงินภายใน 24 ชั่วโมง เพื่อยืนยันการสั่งซื้อ</p>
                </div>
            </div>` : ''}
        </div>`;
    });

    container.innerHTML = html;
}

// ==========================================
//  Cancel Modal
// ==========================================
function openCancelModal(orderId) {
    document.getElementById('cancel-order-id').value = orderId;
    document.getElementById('cancel-modal').classList.remove('hidden');
}
function closeCancelModal() {
    document.getElementById('cancel-modal').classList.add('hidden');
}
function resetFilters() {
    currentSearch = '';
    currentStatus = 'all';
    currentSort   = 'newest';
    document.getElementById('search-input').value = '';
    document.getElementById('sort-select').value  = 'newest';
    document.querySelectorAll('.filter-pill').forEach((b, i) => {
        if (i === 0) {
            b.classList.add('border-[#e60000]','bg-[#e60000]','text-white');
            b.classList.remove('border-gray-200','bg-white','text-gray-500');
        } else {
            b.classList.remove('border-[#e60000]','bg-[#e60000]','text-white');
            b.classList.add('border-gray-200','bg-white','text-gray-500');
        }
    });
    loadOrders();
}

// Close modal on backdrop click
document.getElementById('cancel-modal').addEventListener('click', function(e){
    if(e.target === this) closeCancelModal();
});
</script>

<!-- Mobile Bottom Nav -->
<div class="lg:hidden fixed bottom-0 left-0 right-0 bg-white border-t border-gray-100 p-2 z-50 flex justify-around pb-safe shadow-[0_-5px_20px_rgba(0,0,0,0.03)]">
    <a href="dashboard.php" class="flex flex-col items-center p-2 text-gray-400 hover:text-[#e60000] transition-colors">
        <span class="material-symbols-outlined">dashboard</span>
        <span class="text-[10px] font-bold mt-1">ภาพรวม</span>
    </a>
    <a href="orders.php" class="flex flex-col items-center p-2 text-[#e60000]">
        <span class="material-symbols-outlined">receipt_long</span>
        <span class="text-[10px] font-bold mt-1">คำสั่งซื้อ</span>
    </a>
    <a href="my-garage.php" class="flex flex-col items-center p-2 text-gray-400 hover:text-[#e60000] transition-colors">
        <span class="material-symbols-outlined">two_wheeler</span>
        <span class="text-[10px] font-bold mt-1">รถของฉัน</span>
    </a>
    <a href="profile.php" class="flex flex-col items-center p-2 text-gray-400 hover:text-[#e60000] transition-colors">
        <span class="material-symbols-outlined">person</span>
        <span class="text-[10px] font-bold mt-1">โปรไฟล์</span>
    </a>
</div>

<?php require_once 'includes/footer.php'; ?>