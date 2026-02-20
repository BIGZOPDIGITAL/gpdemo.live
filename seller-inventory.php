<?php
// path/filename: GPFF/seller-inventory.php

/**
 * GP.Parts - Seller Inventory & Consignment List
 * Features: List active products & QC status with Edit/View links + AJAX Search
 */

session_start();
require_once 'config/config.php';
require_once 'config/database.php';
require_once 'includes/functions.php';

// Check Seller Login
if (!isset($_SESSION['user_id'])) { header("Location: login.php"); exit(); }
$user_id = $_SESSION['user_id'];
$u = $pdo->prepare("SELECT role FROM users WHERE id=?"); $u->execute([$user_id]);
if ($u->fetch()['role'] !== 'seller') { header("Location: dashboard.php"); exit(); }

// --- Fetch Categories & Brands for Metadata Mapping ---
$cat_map = $pdo->query("SELECT id, name_th FROM categories")->fetchAll(PDO::FETCH_KEY_PAIR);
$brand_map = $pdo->query("SELECT id, name FROM brands")->fetchAll(PDO::FETCH_KEY_PAIR);

// ==========================================
//  AJAX: Search & Filter
// ==========================================
if (isset($_GET['ajax']) && $_GET['ajax'] == '1') {
    header('Content-Type: application/json');

    $tab    = $_GET['tab'] ?? 'all';
    $search = trim($_GET['search'] ?? '');
    $sort   = $_GET['sort'] ?? 'newest';

    $items = [];

    // Build search condition
    $searchCond = "";
    $searchParams = [];
    if (!empty($search)) {
        $s = "%$search%";
        $searchCond = " AND (name LIKE ? OR description LIKE ? OR sku LIKE ?)";
        $searchParams = [$s, $s, $s];
    }

    // Sort order
    $orderBy = "ORDER BY created_at DESC";
    if ($sort === 'oldest')     $orderBy = "ORDER BY created_at ASC";
    if ($sort === 'price_high') $orderBy = "ORDER BY price DESC";
    if ($sort === 'price_low')  $orderBy = "ORDER BY price ASC";
    if ($sort === 'name_asc')   $orderBy = "ORDER BY name ASC";

    if ($tab == 'pending') {
        $sql = "SELECT 'qc' as item_type, q.* FROM qc_inspections q WHERE seller_id = ? AND (qc_status = 'pending' OR qc_status = 'rejected') $searchCond $orderBy";
        $stmt = $pdo->prepare($sql);
        $stmt->execute(array_merge([$user_id], $searchParams));
        $items = $stmt->fetchAll(PDO::FETCH_ASSOC);
    } elseif ($tab == 'active') {
        $sql = "SELECT 'product' as item_type, p.* FROM products p WHERE seller_id = ? $searchCond $orderBy";
        $stmt = $pdo->prepare($sql);
        $stmt->execute(array_merge([$user_id], $searchParams));
        $items = $stmt->fetchAll(PDO::FETCH_ASSOC);
    } else {
        // All items
        $sql_qc = "SELECT 'qc' as item_type, q.* FROM qc_inspections q WHERE seller_id = ? $searchCond";
        $stmt_qc = $pdo->prepare($sql_qc);
        $stmt_qc->execute(array_merge([$user_id], $searchParams));
        $qc_items = $stmt_qc->fetchAll(PDO::FETCH_ASSOC);

        $sql_prod = "SELECT 'product' as item_type, p.* FROM products p WHERE seller_id = ? $searchCond";
        $stmt_prod = $pdo->prepare($sql_prod);
        $stmt_prod->execute(array_merge([$user_id], $searchParams));
        $prod_items = $stmt_prod->fetchAll(PDO::FETCH_ASSOC);

        $items = array_merge($qc_items, $prod_items);
        
        // Apply sort
        usort($items, function($a, $b) use ($sort) {
            if ($sort === 'oldest') return strtotime($a['created_at']) - strtotime($b['created_at']);
            if ($sort === 'price_high') return ($b['price'] ?? 0) - ($a['price'] ?? 0);
            if ($sort === 'price_low') return ($a['price'] ?? 0) - ($b['price'] ?? 0);
            if ($sort === 'name_asc') return strcmp($a['name'] ?? '', $b['name'] ?? '');
            return strtotime($b['created_at']) - strtotime($a['created_at']); // newest
        });
    }

    // Format result
    $result = [];
    foreach ($items as $i) {
        $is_qc = ($i['item_type'] == 'qc');
        $images = json_decode($is_qc ? ($i['qc_images'] ?? '[]') : ($i['images'] ?? '[]'), true);
        $thumb = !empty($images) ? $images[0] : 'assets/images/no-image.png';
        $status = $is_qc ? ($i['qc_status'] ?? 'pending') : ($i['status'] ?? 'active');
        
        $models = json_decode($i['compatible_models'] ?? '[]', true);

        $result[] = [
            'id'          => $i['id'],
            'item_type'   => $i['item_type'],
            'name'        => $i['name'],
            'description' => $i['description'] ?? '-',
            'price'       => number_format($i['price'] ?? 0),
            'thumb'       => $thumb,
            'status'      => $status,
            'brand'       => $brand_map[$i['brand_id']] ?? 'ทั่วไป',
            'category'    => $cat_map[$i['category_id']] ?? 'ไม่ระบุ',
            'models'      => $models,
            'qc_notes'    => $i['qc_notes'] ?? '',
        ];
    }

    echo json_encode(['success' => true, 'data' => $result, 'count' => count($result)]);
    exit();
}

// ==========================================
//  COUNT PER TAB (for badges)
// ==========================================
$countAll = 0;
$countActive = 0;
$countPending = 0;

$stmt = $pdo->prepare("SELECT COUNT(*) FROM qc_inspections WHERE seller_id = ? AND (qc_status = 'pending' OR qc_status = 'rejected')");
$stmt->execute([$user_id]);
$countPending = (int)$stmt->fetchColumn();

$stmt = $pdo->prepare("SELECT COUNT(*) FROM products WHERE seller_id = ?");
$stmt->execute([$user_id]);
$countActive = (int)$stmt->fetchColumn();

$stmt = $pdo->prepare("SELECT COUNT(*) FROM qc_inspections WHERE seller_id = ?");
$stmt->execute([$user_id]);
$countAllQC = (int)$stmt->fetchColumn();

$countAll = $countAllQC + $countActive;

$tab = $_GET['tab'] ?? 'all';

$page_title = "คลังสินค้าของฉัน";
require_once 'includes/header.php';
?>

<main class="w-full max-w-[1440px] mx-auto px-4 md:px-6 py-6 font-sans min-h-[80vh] bg-[#f8fafc]">
    
    <nav class="flex items-center gap-2 text-sm text-gray-500 mb-6">
        <a href="index.php" class="hover:text-[#e60000] transition-colors">หน้าแรก</a>
        <span class="material-symbols-outlined text-[16px]">chevron_right</span>
        <span class="text-gray-800 font-medium">คลังสินค้า</span>
    </nav>
    
    <div class="flex flex-col lg:flex-row gap-6">
        
        <aside class="hidden lg:block lg:w-1/4 flex-shrink-0">
            <?php require_once 'includes/user_sidebar.php'; ?>
        </aside>

        <div class="flex-1 lg:w-3/4 min-w-0 space-y-4">
            
            <!-- Header Card with Search -->
            <div class="bg-white rounded-[24px] shadow-xs p-6">
                <div class="flex flex-col sm:flex-row sm:items-center gap-4 mb-5">
                    <div class="flex-1">
                        <h1 class="text-xl font-bold text-gray-900 flex items-center gap-2">
                            <span class="material-symbols-outlined text-[#e60000]">inventory_2</span>
                            จัดการคลังสินค้า
                        </h1>
                        <p class="text-xs text-gray-400 mt-1">ทั้งหมด <span id="total-badge"><?= $countAll ?></span> รายการ</p>
                    </div>
                    <div class="flex items-center gap-2">
                        <!-- Sort -->
                        <select id="sort-select" class="bg-gray-100 border-none rounded-full px-5 py-2.5 text-sm font-medium text-gray-600 focus:ring-2 focus:ring-[#e60000] focus:bg-white transition-all cursor-pointer appearance-none pr-9">
                            <option value="newest">ล่าสุดก่อน</option>
                            <option value="oldest">เก่าสุดก่อน</option>
                            <option value="price_high">ราคาสูงสุด</option>
                            <option value="price_low">ราคาต่ำสุด</option>
                            <option value="name_asc">ชื่อ A-Z</option>
                        </select>
                        <!-- Add Product Button -->
                        <a href="seller-consignment-form.php" class="bg-[#e60000] text-white font-bold py-2.5 px-5 rounded-full shadow-lg shadow-red-500/20 flex items-center gap-2 hover:bg-red-700 text-sm transition-all whitespace-nowrap">
                            <span class="material-symbols-outlined text-[18px]">add_box</span> 
                            <span class="hidden sm:inline">ส่งของฝากขาย</span>
                        </a>
                    </div>
                </div>

                <!-- Search Input -->
                <div class="relative mb-4">
                    <span class="material-symbols-outlined absolute left-5 top-1/2 -translate-y-1/2 text-gray-400 text-xl pointer-events-none">search</span>
                    <input 
                        type="text" 
                        id="search-input" 
                        placeholder="ค้นหาชื่อสินค้า, SKU, รายละเอียด..." 
                        class="w-full bg-gray-100 border-none rounded-full pl-14 pr-5 py-3.5 text-sm focus:ring-2 focus:ring-[#e60000] focus:bg-white transition-all"
                        autocomplete="off"
                    >
                    <div id="search-spinner" class="hidden absolute right-5 top-1/2 -translate-y-1/2">
                        <span class="material-symbols-outlined text-gray-400 text-xl animate-spin">sync</span>
                    </div>
                </div>

                <!-- Tab Filters -->
                <div class="flex flex-wrap gap-2" id="tab-filters">
                    <button class="tab-pill flex items-center gap-1.5 px-4 py-2 rounded-full text-xs font-bold border transition-all <?= $tab=='all' ? 'border-gray-900 bg-gray-900 text-white' : 'border-gray-200 bg-white text-gray-500 hover:border-gray-300' ?>" data-tab="all">
                        ทุกรายการ
                        <span class="<?= $tab=='all' ? 'bg-white/20' : 'bg-gray-100' ?> px-1.5 py-0.5 rounded-full text-[10px] tab-count"><?= $countAll ?></span>
                    </button>
                    <button class="tab-pill flex items-center gap-1.5 px-4 py-2 rounded-full text-xs font-bold border transition-all <?= $tab=='active' ? 'border-[#e60000] bg-[#e60000] text-white' : 'border-gray-200 bg-white text-gray-500 hover:border-gray-300' ?>" data-tab="active">
                        วางขายแล้ว / ขายแล้ว
                        <span class="<?= $tab=='active' ? 'bg-white/20' : 'bg-gray-100' ?> px-1.5 py-0.5 rounded-full text-[10px] tab-count"><?= $countActive ?></span>
                    </button>
                    <button class="tab-pill flex items-center gap-1.5 px-4 py-2 rounded-full text-xs font-bold border transition-all <?= $tab=='pending' ? 'border-orange-500 bg-orange-500 text-white' : 'border-gray-200 bg-white text-gray-500 hover:border-gray-300' ?>" data-tab="pending">
                        รอตรวจสอบ (QC)
                        <span class="<?= $tab=='pending' ? 'bg-white/20' : 'bg-gray-100' ?> px-1.5 py-0.5 rounded-full text-[10px] tab-count"><?= $countPending ?></span>
                    </button>
                </div>
            </div>

            <?php if(isset($_GET['msg']) && $_GET['msg'] == 'success'): ?>
            <div class="p-4 bg-green-50 border border-green-100 rounded-[20px] flex items-center gap-3 text-green-700 text-sm font-bold shadow-sm">
                <div class="w-8 h-8 rounded-full bg-green-100 flex items-center justify-center shrink-0">
                    <span class="material-symbols-outlined text-green-600">check</span>
                </div>
                บันทึกข้อมูลเรียบร้อยแล้ว รอเจ้าหน้าที่ตรวจสอบครับ
            </div>
            <?php endif; ?>

            <!-- Items Container -->
            <div id="items-container" class="space-y-4">
                <!-- Skeleton Loading -->
                <?php for($s=0; $s<3; $s++): ?>
                <div class="bg-white rounded-[24px] p-5 animate-pulse">
                    <div class="flex gap-5">
                        <div class="w-32 h-32 rounded-[20px] bg-gray-100 shrink-0"></div>
                        <div class="flex-1 space-y-3 py-2">
                            <div class="h-5 bg-gray-100 rounded-full w-2/3"></div>
                            <div class="flex gap-2">
                                <div class="h-6 bg-gray-100 rounded-full w-20"></div>
                                <div class="h-6 bg-gray-100 rounded-full w-24"></div>
                            </div>
                            <div class="h-4 bg-gray-100 rounded-full w-full"></div>
                            <div class="h-8 bg-gray-100 rounded-full w-32"></div>
                        </div>
                    </div>
                </div>
                <?php endfor; ?>
            </div>

            <!-- Empty State -->
            <div id="empty-state" class="hidden bg-white rounded-[24px] shadow-xs p-16 text-center">
                <div class="w-20 h-20 bg-gray-50 rounded-full flex items-center justify-center mx-auto mb-5">
                    <span class="material-symbols-outlined text-4xl text-gray-300">inbox</span>
                </div>
                <h3 class="text-lg font-bold text-gray-700 mb-2">ไม่พบรายการสินค้า</h3>
                <p class="text-sm text-gray-400 mb-6">คุณสามารถกด "ส่งของฝากขาย" เพื่อเริ่มขายสินค้าได้เลย</p>
                <a href="seller-consignment-form.php" class="inline-flex items-center gap-2 bg-[#e60000] text-white px-8 py-3 rounded-full font-bold shadow-lg shadow-red-500/20 hover:bg-red-700 transition-all">
                    <span class="material-symbols-outlined text-lg">add_box</span> ส่งของฝากขาย
                </a>
            </div>

            <!-- No Search Results -->
            <div id="no-results-state" class="hidden bg-white rounded-[24px] shadow-xs p-16 text-center">
                <div class="w-20 h-20 bg-gray-50 rounded-full flex items-center justify-center mx-auto mb-5">
                    <span class="material-symbols-outlined text-4xl text-gray-300">search_off</span>
                </div>
                <h3 class="text-lg font-bold text-gray-700 mb-2">ไม่พบสินค้าที่ค้นหา</h3>
                <p class="text-sm text-gray-400 mb-6">ลองเปลี่ยนคำค้นหาหรือตัวกรองใหม่</p>
                <button onclick="resetFilters()" class="bg-[#e60000] text-white px-8 py-3 rounded-full font-bold shadow-lg hover:bg-red-700 transition-all">
                    ล้างตัวกรอง
                </button>
            </div>

        </div>
    </div>
</main>

<script>
// ==========================================
//  State
// ==========================================
let currentTab = '<?= $tab ?>';
let currentSearch = '';
let currentSort = 'newest';
let searchTimer;

// Tab colors
const tabColors = {
    all: { active: 'border-gray-900 bg-gray-900 text-white', inactive: 'border-gray-200 bg-white text-gray-500' },
    active: { active: 'border-[#e60000] bg-[#e60000] text-white', inactive: 'border-gray-200 bg-white text-gray-500' },
    pending: { active: 'border-orange-500 bg-orange-500 text-white', inactive: 'border-gray-200 bg-white text-gray-500' }
};

// ==========================================
//  Init
// ==========================================
document.addEventListener('DOMContentLoaded', function() {
    loadItems();

    // Search input with debounce
    document.getElementById('search-input').addEventListener('input', function() {
        currentSearch = this.value.trim();
        clearTimeout(searchTimer);
        searchTimer = setTimeout(loadItems, 350);
    });

    // Sort select
    document.getElementById('sort-select').addEventListener('change', function() {
        currentSort = this.value;
        loadItems();
    });

    // Tab pills
    document.querySelectorAll('.tab-pill').forEach(btn => {
        btn.addEventListener('click', function() {
            currentTab = this.dataset.tab;
            
            // Update tab styles
            document.querySelectorAll('.tab-pill').forEach(b => {
                const tab = b.dataset.tab;
                b.className = `tab-pill flex items-center gap-1.5 px-4 py-2 rounded-full text-xs font-bold border transition-all ${tabColors[tab].inactive} hover:border-gray-300`;
                b.querySelector('.tab-count').classList.replace('bg-white/20', 'bg-gray-100');
            });
            
            this.className = `tab-pill flex items-center gap-1.5 px-4 py-2 rounded-full text-xs font-bold border transition-all ${tabColors[currentTab].active}`;
            this.querySelector('.tab-count').classList.replace('bg-gray-100', 'bg-white/20');
            
            loadItems();
        });
    });
});

// ==========================================
//  Load Items via AJAX
// ==========================================
function loadItems() {
    const spinner = document.getElementById('search-spinner');
    spinner.classList.remove('hidden');

    const params = new URLSearchParams({
        ajax: '1',
        tab: currentTab,
        search: currentSearch,
        sort: currentSort,
    });

    fetch(`seller-inventory.php?${params}`)
        .then(r => r.json())
        .then(data => {
            spinner.classList.add('hidden');
            if (data.success) {
                renderItems(data.data);
                document.getElementById('total-badge').textContent = data.count;
            }
        })
        .catch(() => spinner.classList.add('hidden'));
}

// ==========================================
//  Render Item Cards
// ==========================================
function renderItems(items) {
    const container = document.getElementById('items-container');
    const emptyState = document.getElementById('empty-state');
    const noResults = document.getElementById('no-results-state');

    if (items.length === 0) {
        container.innerHTML = '';
        if (currentSearch) {
            emptyState.classList.add('hidden');
            noResults.classList.remove('hidden');
        } else {
            noResults.classList.add('hidden');
            emptyState.classList.remove('hidden');
        }
        return;
    }

    emptyState.classList.add('hidden');
    noResults.classList.add('hidden');

    // Status badge config
    const statusConfig = {
        // QC statuses
        pending: { cls: 'bg-yellow-50 text-yellow-600 border-yellow-100', txt: 'รอตรวจสอบ' },
        rejected: { cls: 'bg-red-50 text-red-600 border-red-100', txt: 'ไม่ผ่าน QC' },
        passed: { cls: 'bg-green-50 text-green-600 border-green-100', txt: 'ผ่าน QC แล้ว' },
        // Product statuses
        active: { cls: 'bg-green-50 text-green-600 border-green-100', txt: 'วางขาย' },
        sold: { cls: 'bg-gray-100 text-gray-500 border-gray-200', txt: 'ขายแล้ว' },
    };

    let html = '';
    items.forEach(item => {
        const isQC = item.item_type === 'qc';
        const st = statusConfig[item.status] || { cls: 'bg-gray-100 text-gray-500', txt: item.status };
        
        const linkUrl = isQC ? `seller-consignment-form.php?id=${item.id}` : `product-detail.php?id=${item.id}`;
        const btnTxt = isQC ? 'แก้ไข / ดูแชท' : 'แก้ไข / ดูแผง';
        const btnIcon = isQC ? 'edit_note' : 'visibility';

        // Format models - show max 2 + count
        let modelsHtml = '';
        if (item.models && item.models.length > 0) {
            const showModels = item.models.slice(0, 2);
            const moreCount = item.models.length - 2;
            
            modelsHtml = showModels.map(m => `<span class="bg-gray-100 text-gray-500  px-2 py-0.5 rounded-full text-[10px] font-medium">${m}</span>`).join('');
            
            if (moreCount > 0) {
                modelsHtml += `<span class="bg-gray-100 text-gray-500 px-2 py-0.5 rounded-full text-[10px] font-medium">+${moreCount} รุ่น</span>`;
            }
        } else {
            modelsHtml = `<span class="bg-gray-100 text-gray-500 px-2 py-0.5 rounded-full text-[10px] font-medium">ใส่ได้ทั่วไป</span>`;
        }

        // Warning for rejected
        const warningBadge = (isQC && item.status === 'rejected') 
            ? `<span class="text-xs text-red-500 font-bold bg-red-50 px-3 py-1.5 rounded-full flex items-center gap-1"><span class="material-symbols-outlined text-[14px]">warning</span> ต้องแก้ไข</span>` 
            : '';

        // QC notes for rejected
        const qcNotesHtml = (isQC && item.status === 'rejected' && item.qc_notes) 
            ? `<div class="mt-3 bg-red-50 p-3 rounded-xl border border-red-100 flex gap-2 items-start">
                    <span class="material-symbols-outlined text-red-500 text-[16px] shrink-0 mt-0.5">error</span>
                    <div>
                        <p class="text-[10px] font-bold text-red-700 mb-0.5">เหตุผลที่ไม่ผ่าน:</p>
                        <p class="text-[11px] text-red-600 line-clamp-2">${item.qc_notes}</p>
                    </div>
               </div>` 
            : '';

        html += `
        <div class="bg-white rounded-[24px] shadow-[0_4px_20px_rgba(0,0,0,0.03)] p-5 hover:shadow-lg transition-all group">
            <div class="flex flex-col sm:flex-row gap-5">
                
                <!-- Thumbnail -->
                <div class="w-full sm:w-32 h-32 shrink-0 rounded-[20px] overflow-hidden bg-gray-50 relative">
                    <img src="${item.thumb}" class="w-full h-full object-cover group-hover:scale-105 transition-transform duration-500" onerror="this.src='assets/images/no-image.png'">
                    <span class="sm:hidden absolute top-2 right-2 px-2.5 py-1 rounded-full text-[10px] font-bold border ${st.cls}">${st.txt}</span>
                </div>

                <!-- Content -->
                <div class="flex-1 min-w-0 flex flex-col">
                    
                    <!-- Title + Status -->
                    <div class="flex items-start justify-between gap-3 mb-2">
                        <h3 class="font-bold text-gray-900 text-base line-clamp-1 group-hover:text-[#e60000] transition-colors">
                            ${item.name}
                        </h3>
                        <span class="hidden sm:flex px-2.5 py-1 rounded-full text-[10px] font-bold border whitespace-nowrap ${st.cls}">
                            ${st.txt}
                        </span>
                    </div>
                    
                    <!-- Meta: Brand + Category -->
                    <div class="flex flex-wrap items-center gap-1.5 mb-2">
                        <span class="bg-gray-100 text-gray-600 px-2.5 py-1 rounded-full text-[11px] font-medium flex items-center gap-1">
                            <span class="material-symbols-outlined text-[12px] text-gray-400">branding_watermark</span>
                            ${item.brand}
                        </span>
                        <span class="bg-gray-100 text-gray-600 px-2.5 py-1 rounded-full text-[11px] font-medium flex items-center gap-1">
                            <span class="material-symbols-outlined text-[12px] text-gray-400">category</span>
                            ${item.category}
                        </span>
                    </div>

                    <!-- Compatible Models -->
                    <div class="flex flex-wrap items-center gap-1.5 mb-3">
                        <span class="material-symbols-outlined text-[14px] text-gray-400">two_wheeler</span>
                        ${modelsHtml}
                    </div>
                    
                    <!-- Price + Actions -->
                    <div class="flex flex-col sm:flex-row items-start sm:items-center justify-between gap-3 mt-auto pt-3 border-t border-gray-50">
                        <p class="font-black text-xl text-[#e60000]">฿${item.price}</p>
                        
                        <div class="flex gap-2 w-full sm:w-auto">
                            ${warningBadge}
                            <a href="${linkUrl}" class="flex-1 sm:flex-none flex items-center justify-center gap-1.5 bg-gray-100 text-gray-600 hover:bg-[#e60000] hover:text-white px-5 py-2 rounded-full text-xs font-bold transition-all">
                                <span class="material-symbols-outlined text-[16px]">${btnIcon}</span>
                                ${btnTxt}
                            </a>
                        </div>
                    </div>

                    ${qcNotesHtml}
                </div>
            </div>
        </div>`;
    });

    container.innerHTML = html;
}

// ==========================================
//  Reset Filters
// ==========================================
function resetFilters() {
    currentSearch = '';
    currentSort = 'newest';
    document.getElementById('search-input').value = '';
    document.getElementById('sort-select').value = 'newest';
    loadItems();
}
</script>

<?php require_once 'includes/footer.php'; ?>