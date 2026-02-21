<?php
// path/filename: GPFF/wishlist.php

session_start();
require_once 'config/config.php';
require_once 'config/database.php';
require_once 'includes/functions.php';

if (!isset($_SESSION['user_id'])) { header("Location: login.php?redirect=wishlist.php"); exit(); }
$user_id = $_SESSION['user_id'];

// ==========================================
//  REMOVE FROM WISHLIST
// ==========================================
if ($_SERVER['REQUEST_METHOD'] == 'POST' && isset($_POST['action'])) {
    if ($_POST['action'] == 'remove') {
        $product_id = (int)$_POST['product_id'];
        $stmt = $pdo->prepare("DELETE FROM favorites WHERE user_id = ? AND product_id = ?");
        $stmt->execute([$user_id, $product_id]);
        if (isset($_POST['ajax'])) {
            echo json_encode(['success' => true]);
            exit();
        }
        header("Location: wishlist.php"); exit();
    }
    if ($_POST['action'] == 'clear_all') {
        $stmt = $pdo->prepare("DELETE FROM favorites WHERE user_id = ?");
        $stmt->execute([$user_id]);
        if (isset($_POST['ajax'])) {
            echo json_encode(['success' => true]);
            exit();
        }
        header("Location: wishlist.php"); exit();
    }
}

// ==========================================
//  AJAX: Search & Sort
// ==========================================
if (isset($_GET['ajax']) && $_GET['ajax'] == '1') {
    header('Content-Type: application/json');

    $where = "WHERE f.user_id = ? AND p.status = 'active'";
    $params = [$user_id];

    $search = trim($_GET['search'] ?? '');
    $sort   = $_GET['sort'] ?? 'newest';

    if (!empty($search)) {
        $s = "%$search%";
        $where .= " AND (p.name LIKE ? OR p.sku LIKE ?)";
        $params[] = $s; $params[] = $s;
    }

    $orderBy = "ORDER BY f.created_at DESC";
    if ($sort === 'oldest')     $orderBy = "ORDER BY f.created_at ASC";
    if ($sort === 'price_low')  $orderBy = "ORDER BY p.price ASC";
    if ($sort === 'price_high') $orderBy = "ORDER BY p.price DESC";
    if ($sort === 'name_asc')   $orderBy = "ORDER BY p.name ASC";

    $stmt = $pdo->prepare("
        SELECT p.*, f.created_at as fav_date 
        FROM favorites f
        JOIN products p ON f.product_id = p.id
        $where 
        $orderBy
    ");
    $stmt->execute($params);
    $favorites = $stmt->fetchAll(PDO::FETCH_ASSOC);

    $result = [];
    foreach ($favorites as $item) {
        $images = json_decode($item['images'] ?? '[]', true);
        $thumb = !empty($images) ? $images[0] : 'assets/images/no-image.png';
        
        $discount = 0;
        if (!empty($item['original_price']) && $item['original_price'] > $item['price']) {
            $discount = round((($item['original_price'] - $item['price']) / $item['original_price']) * 100);
        }

        $result[] = [
            'id'              => $item['id'],
            'name'            => $item['name'],
            'price'           => number_format($item['price']),
            'price_raw'       => $item['price'],
            'original_price'  => $item['original_price'] ? number_format($item['original_price']) : null,
            'discount'        => $discount,
            'condition_type'  => $item['condition_type'] ?? 'used',
            'condition_pct'   => $item['condition_percent'] ?? 100,
            'thumb'           => $thumb,
            'fav_date'        => date('d/m/Y', strtotime($item['fav_date'])),
        ];
    }

    echo json_encode(['success'=>true, 'data'=>$result, 'count'=>count($result)]);
    exit();
}

// ==========================================
//  COUNT TOTAL WISHLIST
// ==========================================
$stmtCount = $pdo->prepare("
    SELECT COUNT(*) as cnt 
    FROM favorites f 
    JOIN products p ON f.product_id = p.id 
    WHERE f.user_id = ? AND p.status = 'active'
");
$stmtCount->execute([$user_id]);
$totalFavorites = (int)$stmtCount->fetch()['cnt'];

$page_title = "สินค้าที่บันทึกไว้ | GP.Parts";
require_once 'includes/header.php';
?>

<main class="bg-[#f8fafc] w-full max-w-[1440px] mx-auto px-4 md:px-6 py-6 font-sans min-h-[80vh]">

    <nav class="flex items-center gap-2 text-sm text-gray-500 mb-6">
        <a href="index.php" class="hover:text-[#e60000] transition-colors font-medium">หน้าแรก</a>
        <span class="material-symbols-outlined text-[14px]">chevron_right</span>
        <span class="text-gray-800 font-semibold">สินค้าที่บันทึกไว้</span>
    </nav>

    <div class="flex flex-col lg:flex-row gap-6">

        <aside class="hidden lg:block lg:w-1/4 flex-shrink-0">
            <?php require_once 'includes/user_sidebar.php'; ?>
        </aside>

        <div class="flex-1 lg:w-3/4 min-w-0 space-y-4">

            <!-- Header + Search Card -->
            <div class="bg-white rounded-[24px] shadow-xs p-6">
                <div class="flex flex-col sm:flex-row sm:items-center gap-4 mb-5">
                    <div class="flex-1">
                        <h1 class="text-xl font-bold text-gray-900 flex items-center gap-2">
                            <span class="material-symbols-outlined text-[#e60000]" style="font-variation-settings: 'FILL' 1;">favorite</span>
                            สินค้าที่บันทึกไว้
                        </h1>
                        <p class="text-xs text-gray-400 mt-1">ทั้งหมด <span id="total-badge"><?= $totalFavorites ?></span> รายการ</p>
                    </div>
                    <div class="flex items-center gap-2">
                        <!-- Sort -->
                        <select id="sort-select" class="bg-gray-100 border-none rounded-full px-5 py-2.5 text-sm font-medium text-gray-600 focus:ring-2 focus:ring-[#e60000] focus:bg-white transition-all cursor-pointer appearance-none pr-9">
                            <option value="newest">ล่าสุดก่อน</option>
                            <option value="oldest">เก่าสุดก่อน</option>
                            <option value="price_low">ราคาต่ำสุด</option>
                            <option value="price_high">ราคาสูงสุด</option>
                            <option value="name_asc">ชื่อ A-Z</option>
                        </select>
                        <!-- Clear All Button -->
                        <button id="clear-all-btn" class="bg-white border border-gray-200 text-gray-400 hover:text-red-500 hover:border-red-200 px-4 py-2.5 rounded-full text-sm font-bold transition-all flex items-center gap-1.5 <?= $totalFavorites == 0 ? 'hidden' : '' ?>">
                            <span class="material-symbols-outlined text-[16px]">delete_sweep</span>
                            <span class="hidden sm:inline">ลบทั้งหมด</span>
                        </button>
                    </div>
                </div>

                <!-- Search Input -->
                <div class="relative">
                    <span class="material-symbols-outlined absolute left-5 top-1/2 -translate-y-1/2 text-gray-400 text-xl pointer-events-none">search</span>
                    <input 
                        type="text" 
                        id="search-input" 
                        placeholder="ค้นหาสินค้าที่บันทึกไว้..." 
                        class="w-full bg-gray-100 border-none rounded-full pl-14 pr-5 py-3.5 text-sm focus:ring-2 focus:ring-[#e60000] focus:bg-white transition-all"
                        autocomplete="off"
                    >
                    <div id="search-spinner" class="hidden absolute right-5 top-1/2 -translate-y-1/2">
                        <span class="material-symbols-outlined text-gray-400 text-xl animate-spin">sync</span>
                    </div>
                </div>
            </div>

            <!-- Wishlist Grid -->
            <div id="wishlist-container" class="grid grid-cols-1 sm:grid-cols-2 xl:grid-cols-3 gap-4">
                <!-- Skeleton Loading -->
                <?php for($s=0; $s<6; $s++): ?>
                <div class="bg-white rounded-[24px] overflow-hidden animate-pulse">
                    <div class="aspect-[4/3] bg-gray-100"></div>
                    <div class="p-5 space-y-3">
                        <div class="h-4 bg-gray-100 rounded-full w-3/4"></div>
                        <div class="h-3 bg-gray-100 rounded-full w-1/2"></div>
                        <div class="h-6 bg-gray-100 rounded-full w-1/3"></div>
                        <div class="h-10 bg-gray-100 rounded-full"></div>
                    </div>
                </div>
                <?php endfor; ?>
            </div>

            <!-- Empty State (hidden by default) -->
            <div id="empty-state" class="hidden bg-white rounded-[24px] p-16 text-center shadow-xs">
                <div class="w-20 h-20 bg-gray-50 rounded-full flex items-center justify-center mx-auto mb-5">
                    <span class="material-symbols-outlined text-4xl text-gray-300">heart_broken</span>
                </div>
                <h3 class="text-lg font-bold text-gray-700 mb-2">ยังไม่มีสินค้าใน Wishlist</h3>
                <p class="text-sm text-gray-400 mb-6">ลองค้นหาสินค้าที่โดนใจแล้วกดไอคอนหัวใจเพื่อบันทึกเก็บไว้</p>
                <a href="marketplace.php" class="inline-flex items-center gap-2 bg-[#e60000] text-white px-8 py-3 rounded-full font-bold shadow-lg shadow-red-500/20 hover:bg-red-700 transition-all">
                    <span class="material-symbols-outlined text-lg">storefront</span> ไปเลือกซื้อสินค้า
                </a>
            </div>

            <!-- No Search Results (hidden by default) -->
            <div id="no-results-state" class="hidden bg-white rounded-[24px] p-16 text-center shadow-xs">
                <div class="w-20 h-20 bg-gray-50 rounded-full flex items-center justify-center mx-auto mb-5">
                    <span class="material-symbols-outlined text-4xl text-gray-300">search_off</span>
                </div>
                <h3 class="text-lg font-bold text-gray-700 mb-2">ไม่พบสินค้าที่ค้นหา</h3>
                <p class="text-sm text-gray-400 mb-6">ลองเปลี่ยนคำค้นหาใหม่</p>
                <button onclick="resetFilters()" class="bg-[#e60000] text-white px-8 py-3 rounded-full font-bold shadow-lg hover:bg-red-700 transition-all">
                    ล้างการค้นหา
                </button>
            </div>

        </div>
    </div>
</main>

<!-- Confirm Delete Modal -->
<div id="delete-modal" class="fixed inset-0 bg-black/50 hidden z-50 flex items-center justify-center p-4 backdrop-blur-sm">
    <div class="bg-white rounded-[28px] p-8 w-full max-w-sm shadow-2xl">
        <div class="w-14 h-14 bg-red-50 rounded-full flex items-center justify-center mx-auto mb-5">
            <span class="material-symbols-outlined text-[#e60000] text-3xl">delete</span>
        </div>
        <h3 class="text-lg font-bold text-gray-900 text-center mb-2" id="modal-title">ลบออกจาก Wishlist?</h3>
        <p class="text-sm text-gray-400 text-center mb-6" id="modal-desc">ต้องการลบสินค้านี้ออกจากรายการที่บันทึกไว้?</p>
        <input type="hidden" id="delete-product-id">
        <div class="flex gap-3">
            <button type="button" onclick="closeDeleteModal()" class="flex-1 bg-white border border-gray-200 text-gray-500 py-3 rounded-full font-bold hover:bg-gray-50 transition-all">
                ยกเลิก
            </button>
            <button type="button" onclick="confirmDelete()" class="flex-1 bg-[#e60000] text-white py-3 rounded-full font-bold shadow-lg shadow-red-500/20 hover:bg-red-700 transition-all">
                ลบเลย
            </button>
        </div>
    </div>
</div>

<script>
// ==========================================
//  State
// ==========================================
let currentSearch = '';
let currentSort = 'newest';
let searchTimer;
let deleteMode = 'single'; // 'single' or 'all'

// ==========================================
//  Init
// ==========================================
document.addEventListener('DOMContentLoaded', function() {
    loadWishlist();

    // Search input with debounce
    document.getElementById('search-input').addEventListener('input', function() {
        currentSearch = this.value.trim();
        clearTimeout(searchTimer);
        searchTimer = setTimeout(loadWishlist, 350);
    });

    // Sort select
    document.getElementById('sort-select').addEventListener('change', function() {
        currentSort = this.value;
        loadWishlist();
    });

    // Clear all button
    document.getElementById('clear-all-btn').addEventListener('click', function() {
        deleteMode = 'all';
        document.getElementById('modal-title').textContent = 'ลบทั้งหมด?';
        document.getElementById('modal-desc').textContent = 'ต้องการลบสินค้าทั้งหมดออกจาก Wishlist?';
        document.getElementById('delete-modal').classList.remove('hidden');
    });

    // Close modal on backdrop click
    document.getElementById('delete-modal').addEventListener('click', function(e) {
        if (e.target === this) closeDeleteModal();
    });
});

// ==========================================
//  Load Wishlist via AJAX
// ==========================================
function loadWishlist() {
    const spinner = document.getElementById('search-spinner');
    spinner.classList.remove('hidden');

    const params = new URLSearchParams({
        ajax: '1',
        search: currentSearch,
        sort: currentSort,
    });

    fetch(`wishlist.php?${params}`)
        .then(r => r.json())
        .then(data => {
            spinner.classList.add('hidden');
            if (data.success) {
                renderWishlist(data.data);
                document.getElementById('total-badge').textContent = data.count;
                
                // Show/hide clear all button
                const clearBtn = document.getElementById('clear-all-btn');
                if (data.count > 0) {
                    clearBtn.classList.remove('hidden');
                } else {
                    clearBtn.classList.add('hidden');
                }
            }
        })
        .catch(() => spinner.classList.add('hidden'));
}

// ==========================================
//  Render Wishlist Cards
// ==========================================
function renderWishlist(items) {
    const container = document.getElementById('wishlist-container');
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

    let html = '';
    items.forEach(item => {
        const conditionBadge = item.condition_type === 'new' 
            ? `<span class="bg-emerald-500 text-white text-[10px] font-bold px-2.5 py-1 rounded-full shadow-sm uppercase">ของใหม่</span>`
            : `<span class="bg-amber-500 text-white text-[10px] font-bold px-2.5 py-1 rounded-full shadow-sm uppercase">มือสอง ${item.condition_pct}%</span>`;

        const discountBadge = item.discount > 0 
            ? `<span class="text-[10px] font-bold text-white bg-[#e60000] px-1.5 py-0.5 rounded-full leading-none mb-0.5">-${item.discount}%</span>` 
            : '';

        const originalPrice = item.original_price 
            ? `<span class="text-xs text-gray-400 line-through leading-none mb-0.5">฿${item.original_price}</span>` 
            : '';

        html += `
        <div class="bg-white rounded-[24px] shadow-[0_4px_20px_rgba(0,0,0,0.03)] overflow-hidden group flex flex-col relative transition-all hover:-translate-y-1 hover:shadow-[0_8px_30px_rgba(0,0,0,0.06)]" data-id="${item.id}">
            
            <!-- Delete Button -->
            <button onclick="openDeleteModal(${item.id})" class="absolute top-3 right-3 w-9 h-9 bg-white/90 backdrop-blur rounded-full flex items-center justify-center text-gray-400 hover:text-red-500 hover:bg-red-50 shadow-sm z-10 transition-all" title="ลบออกจาก Wishlist">
                <span class="material-symbols-outlined text-[18px]">close</span>
            </button>

            <!-- Product Image -->
            <a href="product-detail.php?id=${item.id}" class="block aspect-[4/3] bg-gray-100 overflow-hidden relative">
                <img src="${item.thumb}" class="w-full h-full object-cover group-hover:scale-105 transition-transform duration-500" onerror="this.src='assets/images/no-image.png'" alt="${item.name}">
                <div class="absolute bottom-3 left-3 flex gap-1.5">
                    ${conditionBadge}
                </div>
            </a>

            <!-- Product Info -->
            <div class="p-4 md:p-5 flex-1 flex flex-col">
                <a href="product-detail.php?id=${item.id}" class="text-sm font-bold text-gray-800 line-clamp-2 leading-snug group-hover:text-[#e60000] transition-colors mb-2">
                    ${item.name}
                </a>
                
                <!-- Saved Date -->
                <p class="text-xs text-gray-400 mb-3 flex items-center gap-1">
                    <span class="material-symbols-outlined text-[14px]">schedule</span>
                    บันทึกเมื่อ ${item.fav_date}
                </p>
                
                <div class="mt-auto">
                    <!-- Price -->
                    <div class="flex items-end gap-2 mb-4">
                        <span class="text-lg md:text-xl font-black text-[#e60000] leading-none">฿${item.price}</span>
                        ${originalPrice}
                        ${discountBadge}
                    </div>
                    
                    <!-- Actions -->
                    <div class="flex gap-2">
                        <button onclick="addToCart(${item.id})" class="flex-1 bg-[#e60000] text-white text-xs font-bold py-3 rounded-full flex items-center justify-center gap-1.5 transition-all shadow-lg shadow-red-500/20 hover:bg-red-700 outline-none">
                            <span class="material-symbols-outlined text-[16px]">add_shopping_cart</span> ใส่ตะกร้า
                        </button>
                        <button onclick="openDeleteModal(${item.id})" class="w-11 h-11 bg-gray-100 rounded-full flex items-center justify-center text-gray-400 hover:text-red-500 hover:bg-red-50 transition-all shrink-0" title="ลบออก">
                            <span class="material-symbols-outlined text-[18px]">delete</span>
                        </button>
                    </div>
                </div>
            </div>
        </div>`;
    });

    container.innerHTML = html;
}

// ==========================================
//  Delete Modal Functions
// ==========================================
function openDeleteModal(productId) {
    deleteMode = 'single';
    document.getElementById('delete-product-id').value = productId;
    document.getElementById('modal-title').textContent = 'ลบออกจาก Wishlist?';
    document.getElementById('modal-desc').textContent = 'ต้องการลบสินค้านี้ออกจากรายการที่บันทึกไว้?';
    document.getElementById('delete-modal').classList.remove('hidden');
}

function closeDeleteModal() {
    document.getElementById('delete-modal').classList.add('hidden');
}

function confirmDelete() {
    const formData = new FormData();
    formData.append('ajax', '1');
    
    if (deleteMode === 'all') {
        formData.append('action', 'clear_all');
    } else {
        formData.append('action', 'remove');
        formData.append('product_id', document.getElementById('delete-product-id').value);
    }

    fetch('wishlist.php', {
        method: 'POST',
        body: formData
    })
    .then(r => r.json())
    .then(data => {
        if (data.success) {
            closeDeleteModal();
            loadWishlist();
        }
    });
}

// ==========================================
//  Add to Cart
// ==========================================
function addToCart(productId) {
    const formData = new FormData();
    const csrfToken = document.querySelector('meta[name="csrf-token"]')?.content || '';
    formData.append('csrf_token', csrfToken);
    formData.append('product_id', productId);
    formData.append('action', 'add');

    fetch('cart.php', {
        method: 'POST',
        body: formData
    })
    .then(r => r.text())
    .then(() => {
        // Show success notification
        showToast('เพิ่มสินค้าลงตะกร้าแล้ว');
        // Update cart badge if exists
        const cartBadge = document.querySelector('.cart-badge');
        if (cartBadge) {
            cartBadge.textContent = parseInt(cartBadge.textContent || 0) + 1;
        }
    });
}

// ==========================================
//  Toast Notification
// ==========================================
function showToast(message) {
    const toast = document.createElement('div');
    toast.className = 'fixed bottom-6 left-1/2 -translate-x-1/2 bg-gray-900 text-white px-6 py-3 rounded-full shadow-xl z-50 flex items-center gap-2 animate-fade-in';
    toast.innerHTML = `<span class="material-symbols-outlined text-green-400 text-lg">check_circle</span> ${message}`;
    document.body.appendChild(toast);
    
    setTimeout(() => {
        toast.classList.add('opacity-0', 'transition-opacity');
        setTimeout(() => toast.remove(), 300);
    }, 2500);
}

// ==========================================
//  Reset Filters
// ==========================================
function resetFilters() {
    currentSearch = '';
    currentSort = 'newest';
    document.getElementById('search-input').value = '';
    document.getElementById('sort-select').value = 'newest';
    loadWishlist();
}
</script>

<style>
@keyframes fade-in {
    from { opacity: 0; transform: translate(-50%, 20px); }
    to { opacity: 1; transform: translate(-50%, 0); }
}
.animate-fade-in {
    animation: fade-in 0.3s ease-out;
}
</style>

<!-- Mobile Bottom Nav -->
<div class="lg:hidden fixed bottom-0 left-0 right-0 bg-white border-t border-gray-100 p-2 z-50 flex justify-around pb-safe shadow-[0_-5px_20px_rgba(0,0,0,0.03)]">
    <a href="dashboard.php" class="flex flex-col items-center p-2 text-gray-400 hover:text-[#e60000] transition-colors">
        <span class="material-symbols-outlined">dashboard</span>
        <span class="text-[10px] font-bold mt-1">ภาพรวม</span>
    </a>
    <a href="orders.php" class="flex flex-col items-center p-2 text-gray-400 hover:text-[#e60000] transition-colors">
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