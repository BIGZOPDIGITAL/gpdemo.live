<?php
/**
 * GP.Parts - Marketplace v3
 * Features: Product Click Analytics (AI-Ready), Clickable Images, No Focus Ring
 */

session_start();
require_once 'config/config.php';
require_once 'config/database.php';
require_once 'includes/functions.php';

// ============================================================
// GET PARAMETERS
// ============================================================
$search_query = isset($_GET['q']) ? trim($_GET['q']) : '';
$category_id = isset($_GET['cat']) ? (int)$_GET['cat'] : 0;
$brand_id = isset($_GET['brand']) ? (int)$_GET['brand'] : 0;
$condition = isset($_GET['condition']) ? $_GET['condition'] : '';
$price_min = isset($_GET['price_min']) ? (int)$_GET['price_min'] : 0;
$price_max = isset($_GET['price_max']) ? (int)$_GET['price_max'] : 0;
$sort = isset($_GET['sort']) ? $_GET['sort'] : 'newest';
$page = isset($_GET['page']) ? max(1, (int)$_GET['page']) : 1;
$per_page = 20;
$offset = ($page - 1) * $per_page;

// Page title
$page_title = "ตลาดอะไหล่";
if ($search_query) {
    $page_title = "ค้นหา: " . htmlspecialchars($search_query);
}

// ============================================================
// FETCH FILTERS DATA
// ============================================================
try {
    $categories = $pdo->query("SELECT * FROM categories ORDER BY name_th ASC")->fetchAll();
    $brands = $pdo->query("SELECT * FROM brands ORDER BY name ASC")->fetchAll();
    
    $price_stats = $pdo->query("SELECT MIN(price) as min_price, MAX(price) as max_price FROM products WHERE status = 'active'")->fetch();
    $db_min_price = (int)($price_stats['min_price'] ?? 0);
    $db_max_price = (int)($price_stats['max_price'] ?? 100000);
    
} catch (PDOException $e) {
    $categories = [];
    $brands = [];
    $db_min_price = 0;
    $db_max_price = 100000;
}

// ============================================================
// BUILD CATEGORY TREE (3 Levels Support)
// ============================================================
function buildCategoryTree($categories) {
    $tree = [];
    $byId = [];
    
    // Index by ID
    foreach ($categories as $cat) {
        $cat['children'] = [];
        $byId[$cat['id']] = $cat;
    }
    
    // Build tree
    foreach ($byId as $id => $cat) {
        if (empty($cat['parent_id'])) {
            $tree[$id] = &$byId[$id];
        } else {
            if (isset($byId[$cat['parent_id']])) {
                $byId[$cat['parent_id']]['children'][$id] = &$byId[$id];
            }
        }
    }
    
    return $tree;
}

// Get all descendant IDs (children + grandchildren)
function getCategoryDescendantIds($categories, $parentId) {
    $ids = [$parentId];
    foreach ($categories as $cat) {
        if ($cat['parent_id'] == $parentId) {
            $ids[] = $cat['id'];
            // Level 3
            foreach ($categories as $subCat) {
                if ($subCat['parent_id'] == $cat['id']) {
                    $ids[] = $subCat['id'];
                }
            }
        }
    }
    return $ids;
}

// Get category path (for breadcrumb)
function getCategoryPath($categories, $categoryId) {
    $path = [];
    $currentId = $categoryId;
    $byId = [];
    foreach ($categories as $cat) {
        $byId[$cat['id']] = $cat;
    }
    
    while ($currentId && isset($byId[$currentId])) {
        array_unshift($path, $byId[$currentId]);
        $currentId = $byId[$currentId]['parent_id'] ?? null;
    }
    return $path;
}

// Check if category is active or has active child
function isCategoryActive($categories, $checkId, $activeId) {
    if ($checkId == $activeId) return true;
    foreach ($categories as $cat) {
        if ($cat['parent_id'] == $checkId) {
            if ($cat['id'] == $activeId) return true;
            // Check level 3
            foreach ($categories as $subCat) {
                if ($subCat['parent_id'] == $cat['id'] && $subCat['id'] == $activeId) {
                    return true;
                }
            }
        }
    }
    return false;
}

// Get category level (1, 2, or 3)
function getCategoryLevel($categories, $categoryId) {
    if (!$categoryId) return 0;
    
    $byId = [];
    foreach ($categories as $cat) {
        $byId[$cat['id']] = $cat;
    }
    
    if (!isset($byId[$categoryId])) return 0;
    
    $level = 1;
    $currentId = $categoryId;
    $visited = [];
    
    while (isset($byId[$currentId]) && !in_array($currentId, $visited)) {
        $visited[] = $currentId;
        $parentId = $byId[$currentId]['parent_id'] ?? null;
        if ($parentId && isset($byId[$parentId])) {
            $level++;
            $currentId = $parentId;
        } else {
            break;
        }
    }
    
    return $level;
}

$categoryTree = buildCategoryTree($categories);
$categoryPath = $category_id ? getCategoryPath($categories, $category_id) : [];
$selectedCategoryLevel = $category_id ? getCategoryLevel($categories, $category_id) : 0;

// ============================================================
// BUILD QUERY
// ============================================================
$where_clauses = ["p.status = 'active'"];
$params = [];

if ($search_query) {
    $where_clauses[] = "(p.name LIKE :search1 OR p.description LIKE :search2 OR p.compatible_models LIKE :search3 OR b.name LIKE :search4)";
    $search_term = '%' . $search_query . '%';
    $params[':search1'] = $search_term;
    $params[':search2'] = $search_term;
    $params[':search3'] = $search_term;
    $params[':search4'] = $search_term;
}

if ($category_id > 0) {
    // ใช้ category_id_1, category_id_2, category_id_3 แทน subquery
    // Filter ตาม level ของ category ที่เลือก
    switch ($selectedCategoryLevel) {
        case 1:
            // เลือกหมวดหลัก → หาสินค้าที่ category_id_1 ตรงกัน
            $where_clauses[] = "p.category_id_1 = :cat_filter";
            break;
        case 2:
            // เลือกหมวดย่อย → หาสินค้าที่ category_id_2 ตรงกัน
            $where_clauses[] = "p.category_id_2 = :cat_filter";
            break;
        case 3:
        default:
            // เลือกย่อยย่อย → หาสินค้าที่ category_id ตรงกัน
            $where_clauses[] = "p.category_id = :cat_filter";
            break;
    }
    $params[':cat_filter'] = $category_id;
}

if ($brand_id > 0) {
    $where_clauses[] = "p.brand_id = :brand_id";
    $params[':brand_id'] = $brand_id;
}

if ($condition === 'new') {
    $where_clauses[] = "p.condition_type = 'new'";
} elseif ($condition === 'used') {
    $where_clauses[] = "p.condition_type = 'used'";
}

if ($price_min > 0) {
    $where_clauses[] = "p.price >= :price_min";
    $params[':price_min'] = $price_min;
}
if ($price_max > 0) {
    $where_clauses[] = "p.price <= :price_max";
    $params[':price_max'] = $price_max;
}

$where_sql = implode(' AND ', $where_clauses);

// Sort order (PHP 7.x compatible)
switch($sort) {
    case 'price_low':
        $order_sql = 'p.price ASC';
        break;
    case 'price_high':
        $order_sql = 'p.price DESC';
        break;
    case 'oldest':
        $order_sql = 'p.created_at ASC';
        break;
    case 'popular':
        $order_sql = 'p.is_verified DESC, p.created_at DESC';
        break;
    default:
        $order_sql = 'p.created_at DESC';
}

// ============================================================
// COUNT TOTAL RESULTS
// ============================================================
try {
    $count_sql = "SELECT COUNT(*) FROM products p 
                  LEFT JOIN brands b ON p.brand_id = b.id 
                  WHERE {$where_sql}";
    $count_stmt = $pdo->prepare($count_sql);
    $count_stmt->execute($params);
    $total_products = $count_stmt->fetchColumn();
    $total_pages = ceil($total_products / $per_page);
} catch (PDOException $e) {
    $total_products = 0;
    $total_pages = 1;
}

// ============================================================
// FETCH PRODUCTS
// ============================================================
try {
    $sql = "SELECT p.*, 
                   c.name_th as category_name,
                   c.icon_class as category_icon,
                   b.name as brand_name
            FROM products p
            LEFT JOIN categories c ON p.category_id = c.id
            LEFT JOIN brands b ON p.brand_id = b.id
            WHERE {$where_sql}
            ORDER BY {$order_sql}
            LIMIT :limit OFFSET :offset";
    
    $stmt = $pdo->prepare($sql);
    foreach ($params as $key => $value) {
        $stmt->bindValue($key, $value);
    }
    $stmt->bindValue(':limit', $per_page, PDO::PARAM_INT);
    $stmt->bindValue(':offset', $offset, PDO::PARAM_INT);
    $stmt->execute();
    $products = $stmt->fetchAll();
    
} catch (PDOException $e) {
    $products = [];
}

// ============================================================
// HELPER: Build URL with current filters
// ============================================================
function buildFilterUrl($overrides = []) {
    global $search_query, $category_id, $brand_id, $condition, $price_min, $price_max, $sort;
    
    $params = [
        'q' => $search_query,
        'cat' => $category_id,
        'brand' => $brand_id,
        'condition' => $condition,
        'price_min' => $price_min,
        'price_max' => $price_max,
        'sort' => $sort,
    ];
    
    $params = array_merge($params, $overrides);
    $params = array_filter($params, fn($v) => $v !== '' && $v !== 0 && $v !== null);
    
    return 'marketplace.php' . ($params ? '?' . http_build_query($params) : '');
}

// Get current category/brand names
$current_category_name = '';
$current_brand_name = '';
foreach ($categories as $cat) {
    if ($cat['id'] == $category_id) {
        $current_category_name = $cat['name_th'];
        break;
    }
}
foreach ($brands as $br) {
    if ($br['id'] == $brand_id) {
        $current_brand_name = $br['name'];
        break;
    }
}

require_once 'includes/header.php';
?>

<style>
    .filter-section {
        border-bottom: 1px solid #f3f4f6;
        padding-bottom: 1.25rem;
        margin-bottom: 1.25rem;
    }
    .filter-section:last-child {
        border-bottom: none;
        margin-bottom: 0;
    }
    .filter-checkbox {
        display: flex;
        align-items: center;
        gap: 0.5rem;
        padding: 0.5rem 0;
        cursor: pointer;
        transition: all 0.15s;
    }
    .filter-checkbox:hover {
        color: #e60000;
    }
    .filter-checkbox input[type="checkbox"],
    .filter-checkbox input[type="radio"] {
        width: 1.125rem;
        height: 1.125rem;
        accent-color: #e60000;
        cursor: pointer;
    }
    
    /* Category Accordion Styles */
    .cat-accordion {
        border-radius: 16px;
        overflow: hidden;
    }
    .cat-item {
        border-bottom: 1px solid #f1f5f9;
    }
    .cat-item:last-child {
        border-bottom: none;
    }
    .cat-header {
        display: flex;
        align-items: center;
        gap: 10px;
        padding: 12px 14px;
        cursor: pointer;
        transition: all 0.2s;
        border-radius: 12px;
        margin: 4px;
    }
    .cat-header:hover {
        background: #f8fafc;
    }
    .cat-header.active {
        background: linear-gradient(135deg, #fef2f2 0%, #fff 100%);
        border: 1px solid #fecaca;
    }
    .cat-header .cat-icon {
        width: 36px;
        height: 36px;
        border-radius: 10px;
        background: #f1f5f9;
        display: flex;
        align-items: center;
        justify-content: center;
        color: #64748b;
        transition: all 0.2s;
        flex-shrink: 0;
    }
    .cat-header.active .cat-icon {
        background: #e60000;
        color: white;
    }
    .cat-header .cat-name {
        flex: 1;
        font-weight: 600;
        font-size: 14px;
        color: #334155;
        transition: color 0.2s;
    }
    .cat-header.active .cat-name {
        color: #e60000;
        font-weight: 700;
    }
    .cat-header .cat-arrow {
        color: #94a3b8;
        transition: transform 0.3s, color 0.2s;
        font-size: 20px;
    }
    .cat-header.active .cat-arrow {
        color: #e60000;
    }
    .cat-header.open .cat-arrow {
        transform: rotate(180deg);
    }
    .cat-header .cat-count {
        font-size: 11px;
        font-weight: 700;
        background: #e2e8f0;
        color: #64748b;
        padding: 2px 8px;
        border-radius: 999px;
    }
    .cat-header.active .cat-count {
        background: #fecaca;
        color: #e60000;
    }
    
    /* Sub Categories */
    .cat-children {
        max-height: 0;
        overflow: hidden;
        transition: max-height 0.35s cubic-bezier(0.4, 0, 0.2, 1);
        background: #fafbfc;
        margin: 0 8px;
        border-radius: 12px;
    }
    .cat-children.open {
        max-height: 500px;
    }
    .cat-child {
        display: flex;
        align-items: center;
        gap: 8px;
        padding: 10px 14px;
        cursor: pointer;
        transition: all 0.15s;
        font-size: 13px;
        color: #64748b;
        border-left: 2px solid transparent;
    }
    .cat-child:hover {
        color: #e60000;
        background: #fff;
    }
    .cat-child.active {
        color: #e60000;
        font-weight: 700;
        border-left-color: #e60000;
        background: #fff;
    }
    .cat-child .child-line {
        color: #cbd5e1;
        font-size: 12px;
    }
    
    /* Level 3 */
    .cat-grandchildren {
        max-height: 0;
        overflow: hidden;
        transition: max-height 0.3s ease;
        padding-left: 20px;
    }
    .cat-grandchildren.open {
        max-height: 300px;
    }
    .cat-grandchild {
        display: flex;
        align-items: center;
        gap: 6px;
        padding: 8px 12px;
        cursor: pointer;
        transition: all 0.15s;
        font-size: 12px;
        color: #94a3b8;
    }
    .cat-grandchild:hover {
        color: #e60000;
    }
    .cat-grandchild.active {
        color: #e60000;
        font-weight: 700;
    }
    .cat-grandchild .gc-dot {
        width: 4px;
        height: 4px;
        border-radius: 50%;
        background: #cbd5e1;
    }
    .cat-grandchild.active .gc-dot {
        background: #e60000;
    }
    
    .mobile-filter-overlay {
        opacity: 0;
        visibility: hidden;
        transition: all 0.3s ease;
    }
    .mobile-filter-overlay.active {
        opacity: 1;
        visibility: visible;
    }
    .mobile-filter-panel {
        transform: translateX(-100%);
        transition: transform 0.3s cubic-bezier(0.4, 0, 0.2, 1);
    }
    .mobile-filter-overlay.active .mobile-filter-panel {
        transform: translateX(0);
    }
    
    .active-filter-tag {
        display: inline-flex;
        align-items: center;
        gap: 0.25rem;
        background: #fef2f2;
        color: #e60000;
        font-size: 0.75rem;
        font-weight: 600;
        padding: 0.375rem 0.75rem;
        border-radius: 9999px;
        border: 1px solid #fecaca;
    }
    .active-filter-tag button {
        display: flex;
        align-items: center;
        justify-content: center;
        width: 1rem;
        height: 1rem;
        margin-left: 0.25rem;
        border-radius: 50%;
        background: #e60000;
        color: white;
    }
    .active-filter-tag button:hover {
        background: #b91c1c;
    }
    
    .product-card {
        animation: fadeInUp 0.4s ease forwards;
        opacity: 0;
    }
    @keyframes fadeInUp {
        from { opacity: 0; transform: translateY(20px); }
        to { opacity: 1; transform: translateY(0); }
    }
    .product-card:nth-child(1) { animation-delay: 0.02s; }
    .product-card:nth-child(2) { animation-delay: 0.04s; }
    .product-card:nth-child(3) { animation-delay: 0.06s; }
    .product-card:nth-child(4) { animation-delay: 0.08s; }
    .product-card:nth-child(5) { animation-delay: 0.1s; }
    .product-card:nth-child(6) { animation-delay: 0.12s; }
    .product-card:nth-child(7) { animation-delay: 0.14s; }
    .product-card:nth-child(8) { animation-delay: 0.16s; }
</style>

<main class="max-w-[1440px] mx-auto px-4 md:px-0 py-6 font-sans">
    
    <!-- Breadcrumb -->
    <nav class="flex items-center gap-2 text-sm text-gray-500 mb-6 overflow-x-auto whitespace-nowrap">
        <a href="index.php" class="hover:text-primary transition-colors shrink-0">หน้าแรก</a>
        <span class="material-symbols-outlined text-[16px] shrink-0">chevron_right</span>
        <a href="marketplace.php" class="hover:text-primary transition-colors shrink-0">ตลาดอะไหล่</a>
        <?php if (!empty($categoryPath)): ?>
            <?php foreach ($categoryPath as $idx => $pathCat): ?>
                <span class="material-symbols-outlined text-[16px] shrink-0">chevron_right</span>
                <?php if ($idx === count($categoryPath) - 1): ?>
                    <span class="text-gray-800 font-medium shrink-0"><?php echo htmlspecialchars($pathCat['name_th']); ?></span>
                <?php else: ?>
                    <a href="marketplace.php?cat=<?php echo $pathCat['id']; ?>" class="hover:text-primary transition-colors shrink-0"><?php echo htmlspecialchars($pathCat['name_th']); ?></a>
                <?php endif; ?>
            <?php endforeach; ?>
        <?php endif; ?>
        <?php if ($search_query): ?>
            <span class="material-symbols-outlined text-[16px] shrink-0">chevron_right</span>
            <span class="text-gray-800 font-medium shrink-0">ค้นหา: "<?php echo htmlspecialchars($search_query); ?>"</span>
        <?php endif; ?>
    </nav>
    
    <div class="flex flex-col lg:flex-row gap-8">
        
        <!-- Sidebar Filters (Desktop) -->
        <aside class="hidden lg:block w-72 flex-shrink-0">
            <div class="bg-white rounded-[24px] shadow-xs   p-6  top-24">
                <h3 class="text-lg font-bold text-gray-800 mb-5 flex items-center gap-2">
                    <span class="material-symbols-outlined text-primary">tune</span>
                    ตัวกรอง
                </h3>
                
                <form action="marketplace.php" method="GET" id="filter-form">
                    <?php if ($search_query): ?>
                        <input type="hidden" name="q" value="<?php echo htmlspecialchars($search_query); ?>">
                    <?php endif; ?>
                    
                    <!-- Categories (Accordion 3 Levels) -->
                    <div class="filter-section">
                        <h4 class="font-bold text-gray-700 mb-3 text-sm uppercase tracking-wider flex items-center gap-2">
                            <span class="material-symbols-outlined text-[16px]">category</span>
                            หมวดหมู่
                        </h4>
                        
                        <div class="cat-accordion">
                            <?php foreach ($categoryTree as $level1): 
                                $isL1Active = isCategoryActive($categories, $level1['id'], $category_id);
                                $isL1Current = ($level1['id'] == $category_id);
                                $hasChildren = !empty($level1['children']);
                                $childCount = count($level1['children']);
                                
                                // Count grandchildren
                                $grandCount = 0;
                                foreach ($level1['children'] as $child) {
                                    $grandCount += count($child['children'] ?? []);
                                }
                                $totalSub = $childCount + $grandCount;
                            ?>
                            <div class="cat-item">
                                <!-- Level 1 Header -->
                                <div class="cat-header <?php echo $isL1Current ? 'active' : ''; ?> <?php echo $isL1Active && $hasChildren ? 'open' : ''; ?>"
                                     onclick="handleCatClick(event, <?php echo $level1['id']; ?>, <?php echo $hasChildren ? 'true' : 'false'; ?>, 'cat-children-<?php echo $level1['id']; ?>')">
                                    <div class="cat-icon">
                                        <span class="material-symbols-outlined text-[18px]"><?php echo $level1['icon_class'] ?: 'folder'; ?></span>
                                    </div>
                                    <span class="cat-name"><?php echo htmlspecialchars($level1['name_th']); ?></span>
                                    <?php if ($totalSub > 0): ?>
                                        <span class="cat-count"><?php echo $totalSub; ?></span>
                                    <?php endif; ?>
                                    <?php if ($hasChildren): ?>
                                        <span class="material-symbols-outlined cat-arrow">expand_more</span>
                                    <?php endif; ?>
                                </div>
                                
                                <!-- Level 2 Children -->
                                <?php if ($hasChildren): ?>
                                <div class="cat-children <?php echo $isL1Active ? 'open' : ''; ?>" id="cat-children-<?php echo $level1['id']; ?>">
                                    <?php foreach ($level1['children'] as $level2): 
                                        $isL2Active = isCategoryActive($categories, $level2['id'], $category_id);
                                        $isL2Current = ($level2['id'] == $category_id);
                                        $hasGrandChildren = !empty($level2['children']);
                                    ?>
                                    <div>
                                        <div class="cat-child <?php echo $isL2Current ? 'active' : ''; ?>"
                                             onclick="handleCatClick(event, <?php echo $level2['id']; ?>, <?php echo $hasGrandChildren ? 'true' : 'false'; ?>, 'cat-grandchildren-<?php echo $level2['id']; ?>')">
                                            <span class="child-line">├─</span>
                                            <span class="flex-1"><?php echo htmlspecialchars($level2['name_th']); ?></span>
                                            <?php if ($hasGrandChildren): ?>
                                                <span class="text-[10px] text-gray-400"><?php echo count($level2['children']); ?></span>
                                                <span class="material-symbols-outlined text-[14px] text-gray-400 transition-transform <?php echo $isL2Active ? 'rotate-180' : ''; ?>" 
                                                      id="arrow-<?php echo $level2['id']; ?>">expand_more</span>
                                            <?php endif; ?>
                                        </div>
                                        
                                        <!-- Level 3 Grandchildren -->
                                        <?php if ($hasGrandChildren): ?>
                                        <div class="cat-grandchildren <?php echo $isL2Active ? 'open' : ''; ?>" id="cat-grandchildren-<?php echo $level2['id']; ?>">
                                            <?php foreach ($level2['children'] as $level3): 
                                                $isL3Current = ($level3['id'] == $category_id);
                                            ?>
                                            <div class="cat-grandchild <?php echo $isL3Current ? 'active' : ''; ?>"
                                                 onclick="goToCategory(<?php echo $level3['id']; ?>)">
                                                <span class="gc-dot"></span>
                                                <span><?php echo htmlspecialchars($level3['name_th']); ?></span>
                                            </div>
                                            <?php endforeach; ?>
                                        </div>
                                        <?php endif; ?>
                                    </div>
                                    <?php endforeach; ?>
                                </div>
                                <?php endif; ?>
                            </div>
                            <?php endforeach; ?>
                        </div>
                        
                        <?php if ($category_id): ?>
                        <a href="<?php echo buildFilterUrl(['cat' => 0]); ?>" class="flex items-center gap-1 text-xs text-primary hover:underline mt-3 ml-1">
                            <span class="material-symbols-outlined text-[14px]">close</span>
                            ล้างหมวดหมู่
                        </a>
                        <?php endif; ?>
                    </div>
                    
                    <!-- Brands -->
                    <div class="filter-section">
                        <h4 class="font-bold text-gray-700 mb-3 text-sm uppercase tracking-wider">แบรนด์</h4>
                        <div class="space-y-1  overflow-y-auto pr-2">
                            <?php foreach ($brands as $br): ?>
                            <label class="filter-checkbox text-sm <?php echo $brand_id == $br['id'] ? 'text-primary font-bold' : 'text-gray-600'; ?>">
                                <input type="radio" name="brand" value="<?php echo $br['id']; ?>" 
                                       <?php echo $brand_id == $br['id'] ? 'checked' : ''; ?>
                                       onchange="this.form.submit()">
                                <?php echo $br['name']; ?>
                            </label>
                            <?php endforeach; ?>
                        </div>
                        <?php if ($brand_id): ?>
                        <a href="<?php echo buildFilterUrl(['brand' => 0]); ?>" class="text-xs text-primary hover:underline mt-2 inline-block">
                            ล้างแบรนด์
                        </a>
                        <?php endif; ?>
                    </div>
                    
                    <!-- Condition -->
                    <div class="filter-section">
                        <h4 class="font-bold text-gray-700 mb-3 text-sm uppercase tracking-wider">สภาพสินค้า</h4>
                        <div class="space-y-1">
                            <label class="filter-checkbox text-sm <?php echo $condition === '' ? 'text-primary font-bold' : 'text-gray-600'; ?>">
                                <input type="radio" name="condition" value="" <?php echo $condition === '' ? 'checked' : ''; ?> onchange="this.form.submit()">
                                ทั้งหมด
                            </label>
                            <label class="filter-checkbox text-sm <?php echo $condition === 'new' ? 'text-primary font-bold' : 'text-gray-600'; ?>">
                                <input type="radio" name="condition" value="new" <?php echo $condition === 'new' ? 'checked' : ''; ?> onchange="this.form.submit()">
                                <span class="inline-block w-2 h-2 rounded-full bg-emerald-500"></span>
                                ของใหม่
                            </label>
                            <label class="filter-checkbox text-sm <?php echo $condition === 'used' ? 'text-primary font-bold' : 'text-gray-600'; ?>">
                                <input type="radio" name="condition" value="used" <?php echo $condition === 'used' ? 'checked' : ''; ?> onchange="this.form.submit()">
                                <span class="inline-block w-2 h-2 rounded-full bg-amber-500"></span>
                                มือสอง
                            </label>
                        </div>
                    </div>
                    
                    <!-- Price Range -->
                    <div class="filter-section">
                        <h4 class="font-bold text-gray-700 mb-3 text-sm uppercase tracking-wider">ช่วงราคา</h4>
                        <div class="flex items-center gap-2">
                            <div class="relative flex-1">
                                <span class="absolute left-3 top-1/2 -translate-y-1/2 text-gray-400 text-sm">฿</span>
                                <input type="number" name="price_min" placeholder="ต่ำสุด" 
                                       value="<?php echo $price_min ?: ''; ?>"
                                       class="w-full bg-gray-100 border-none rounded-full pl-7 pr-3 py-2.5 text-sm">
                            </div>
                            <span class="text-gray-400">-</span>
                            <div class="relative flex-1">
                                <span class="absolute left-3 top-1/2 -translate-y-1/2 text-gray-400 text-sm">฿</span>
                                <input type="number" name="price_max" placeholder="สูงสุด" 
                                       value="<?php echo $price_max ?: ''; ?>"
                                       class="w-full bg-gray-100 border-none rounded-full pl-7 pr-3 py-2.5 text-sm">
                            </div>
                        </div>
                        <button type="submit" class="w-full mt-3 bg-gray-100 hover:bg-gray-200 text-gray-700 font-bold py-2.5 rounded-full text-sm transition-all">
                            ใช้ราคานี้
                        </button>
                    </div>
                    
                    <input type="hidden" name="sort" value="<?php echo htmlspecialchars($sort); ?>">
                </form>
                
                <?php if ($category_id || $brand_id || $condition || $price_min || $price_max): ?>
                <div class="mt-4 pt-4 border-t border-gray-100">
                    <a href="marketplace.php<?php echo $search_query ? '?q=' . urlencode($search_query) : ''; ?>" 
                       class="flex items-center justify-center gap-2 text-sm text-red-600 hover:text-red-700 font-bold">
                        <span class="material-symbols-outlined text-[18px]">delete</span>
                        ล้างตัวกรองทั้งหมด
                    </a>
                </div>
                <?php endif; ?>
            </div>
        </aside>
        
        <!-- Main Content -->
        <div class="flex-1 min-w-0">
            
            <!-- Search & Sort Bar -->
            <div class="bg-white rounded-[20px] shadow-xs   p-4 mb-6">
                <div class="flex flex-col md:flex-row md:items-center gap-4">
                    
                    <!-- Search Box (No Focus Ring) -->
                    <div class="flex-1 relative" id="marketplace-search-container">
                        <span class="material-symbols-outlined absolute left-4 top-1/2 -translate-y-1/2 text-gray-400" id="marketplace-search-icon">search</span>
                        <input 
                            type="text" 
                            id="marketplace-search-input"
                            value="<?php echo htmlspecialchars($search_query); ?>"
                            placeholder="ค้นหาอะไหล่ เช่น โช้ค Ohlins, ปั๊มเบรค Brembo..."
                            class="w-full bg-gray-100 border-none rounded-full py-3 pl-12 pr-10 text-sm transition-all"
                            autocomplete="off"
                        >
                        <button 
                            id="marketplace-search-clear"
                            class="absolute right-3 top-1/2 -translate-y-1/2 text-gray-400 hover:text-gray-600 <?php echo $search_query ? '' : 'hidden'; ?>"
                            type="button"
                        >
                            <span class="material-symbols-outlined text-[18px]">close</span>
                        </button>
                        
                        <div id="marketplace-search-dropdown" class="search-dropdown absolute top-full left-0 right-0 mt-2 bg-white rounded-[20px] shadow-2xl border border-gray-100 overflow-hidden z-50 max-h-[400px] overflow-y-auto">
                        </div>
                    </div>
                    
                    <!-- Mobile Filter Button -->
                    <button 
                        id="mobile-filter-btn"
                        class="lg:hidden flex items-center justify-center gap-2 bg-gray-100 hover:bg-gray-200 text-gray-700 font-bold py-3 px-5 rounded-full transition-all"
                    >
                        <span class="material-symbols-outlined">tune</span>
                        ตัวกรอง
                        <?php 
                        $active_filters = ($category_id ? 1 : 0) + ($brand_id ? 1 : 0) + ($condition ? 1 : 0) + (($price_min || $price_max) ? 1 : 0);
                        if ($active_filters > 0):
                        ?>
                        <span class="bg-primary text-white text-xs w-5 h-5 rounded-full flex items-center justify-center"><?php echo $active_filters; ?></span>
                        <?php endif; ?>
                    </button>
                    
                    <!-- Sort Dropdown -->
                    <div class="relative">
                        <select 
                            id="sort-select"
                            class="appearance-none bg-gray-100 border-none rounded-full py-3 pl-4 pr-10 text-sm font-medium text-gray-700 cursor-pointer min-w-[160px]"
                            onchange="updateSort(this.value)"
                        >
                            <option value="newest" <?php echo $sort === 'newest' ? 'selected' : ''; ?>>ใหม่ล่าสุด</option>
                            <option value="popular" <?php echo $sort === 'popular' ? 'selected' : ''; ?>>ยอดนิยม</option>
                            <option value="price_low" <?php echo $sort === 'price_low' ? 'selected' : ''; ?>>ราคาต่ำ → สูง</option>
                            <option value="price_high" <?php echo $sort === 'price_high' ? 'selected' : ''; ?>>ราคาสูง → ต่ำ</option>
                        </select>
                    </div>
                </div>
                
                <!-- Active Filters Tags -->
                <?php if ($category_id || $brand_id || $condition || $price_min || $price_max): ?>
                <div class="flex flex-wrap items-center gap-2 mt-4 pt-4 border-t border-gray-100">
                    <span class="text-xs text-gray-500 font-medium">ตัวกรองที่ใช้:</span>
                    
                    <?php if ($current_category_name): ?>
                    <span class="active-filter-tag">
                        <?php echo htmlspecialchars($current_category_name); ?>
                        <a href="<?php echo buildFilterUrl(['cat' => 0]); ?>">
                            <button type="button"><span class="material-symbols-outlined text-[10px]">close</span></button>
                        </a>
                    </span>
                    <?php endif; ?>
                    
                    <?php if ($current_brand_name): ?>
                    <span class="active-filter-tag">
                        <?php echo htmlspecialchars($current_brand_name); ?>
                        <a href="<?php echo buildFilterUrl(['brand' => 0]); ?>">
                            <button type="button"><span class="material-symbols-outlined text-[10px]">close</span></button>
                        </a>
                    </span>
                    <?php endif; ?>
                    
                    <?php if ($condition): ?>
                    <span class="active-filter-tag">
                        <?php echo $condition === 'new' ? 'ของใหม่' : 'มือสอง'; ?>
                        <a href="<?php echo buildFilterUrl(['condition' => '']); ?>">
                            <button type="button"><span class="material-symbols-outlined text-[10px]">close</span></button>
                        </a>
                    </span>
                    <?php endif; ?>
                    
                    <?php if ($price_min || $price_max): ?>
                    <span class="active-filter-tag">
                        ฿<?php echo number_format($price_min); ?> - ฿<?php echo $price_max ? number_format($price_max) : '∞'; ?>
                        <a href="<?php echo buildFilterUrl(['price_min' => 0, 'price_max' => 0]); ?>">
                            <button type="button"><span class="material-symbols-outlined text-[10px]">close</span></button>
                        </a>
                    </span>
                    <?php endif; ?>
                </div>
                <?php endif; ?>
            </div>
            
            <!-- Results Info -->
            <div class="flex items-center justify-between mb-4">
                <p class="text-sm text-gray-500">
                    <?php if ($total_products > 0): ?>
                        พบ <span class="font-bold text-gray-800"><?php echo number_format($total_products); ?></span> รายการ
                        <?php if ($search_query): ?>
                            สำหรับ "<span class="text-primary font-bold"><?php echo htmlspecialchars($search_query); ?></span>"
                        <?php endif; ?>
                    <?php else: ?>
                        ไม่พบสินค้า
                    <?php endif; ?>
                </p>
                
                <?php if ($total_pages > 1): ?>
                <p class="text-sm text-gray-400">
                    หน้า <?php echo $page; ?> จาก <?php echo $total_pages; ?>
                </p>
                <?php endif; ?>
            </div>
            
            <!-- Products Grid (with Click Tracking) -->
            <?php if (empty($products)): ?>
                <div class="bg-white rounded-[24px] shadow-md border border-gray-100 p-12 text-center">
                    <div class="w-20 h-20 mx-auto mb-4 bg-gray-100 rounded-full flex items-center justify-center">
                        <span class="material-symbols-outlined text-4xl text-gray-400">search_off</span>
                    </div>
                    <h3 class="text-xl font-bold text-gray-800 mb-2">ไม่พบสินค้า</h3>
                    <p class="text-gray-500 mb-6">ลองปรับตัวกรองหรือค้นหาด้วยคำอื่น</p>
                    <a href="marketplace.php" class="inline-flex items-center gap-2 bg-primary hover:bg-red-700 text-white font-bold py-3 px-6 rounded-full transition-all">
                        <span class="material-symbols-outlined">refresh</span>
                        ดูสินค้าทั้งหมด
                    </a>
                </div>
            <?php else: ?>
                <div class="grid grid-cols-2 md:grid-cols-3 xl:grid-cols-4 gap-4 md:gap-5 product-grid" 
                     id="marketplace-product-grid"
                     data-source="marketplace">
                    <?php foreach ($products as $index => $item): 
                        $images = json_decode($item['images'], true);
                        $first_image = (!empty($images) && is_array($images)) ? $images[0] : 'assets/images/no-image.png';
                        $models = json_decode($item['compatible_models'], true);
                        $models_text = (!empty($models) && is_array($models)) ? implode(', ', $models) : 'Universal';
                        $position = $offset + $index + 1;
                    ?>
                    <div class="product-card bg-white rounded-[20px] border border-gray-100 overflow-hidden hover:shadow-xl transition-all duration-300 group flex flex-col h-full"
                         data-product-id="<?php echo $item['id']; ?>"
                         data-position="<?php echo $position; ?>">
                        
                        <!-- Clickable Image -->
                        <a href="product-detail.php?id=<?php echo $item['id']; ?>" 
                           class="product-image-wrapper block relative aspect-square bg-gray-100 overflow-hidden">
                            <img src="<?php echo $first_image; ?>" 
                                 class="product-image w-full h-full object-cover group-hover:scale-110 transition-transform duration-500"
                                 alt="<?php echo htmlspecialchars($item['name']); ?>"
                                 loading="lazy"
                                 onerror="this.onerror=null; this.src='assets/images/no-image.png';">
                            
                            <div class="absolute top-2 left-2 flex flex-col gap-1">
                                <?php if($item['condition_type'] == 'new'): ?>
                                    <span class="bg-emerald-500 text-white text-[9px] font-bold px-2 py-0.5 rounded shadow-sm uppercase">New</span>
                                <?php else: ?>
                                    <span class="bg-amber-400 text-black text-[9px] font-bold px-2 py-0.5 rounded shadow-sm uppercase">Used <?php echo $item['condition_percent']; ?>%</span>
                                <?php endif; ?>
                                <?php if($item['is_verified']): ?>
                                    <span class="bg-primary/90 backdrop-blur text-white text-[9px] font-bold px-2 py-0.5 rounded-full flex items-center gap-0.5 shadow-sm">
                                        <span class="material-symbols-outlined text-[10px]">verified</span> Verified
                                    </span>
                                <?php endif; ?>
                            </div>
                        </a>
                        
                        <div class="p-3 md:p-4 flex-1 flex flex-col">
                            <div class="text-[9px] text-primary font-bold mb-1 uppercase tracking-wider">
                                <?php echo $item['brand_name'] ?? 'GP Parts'; ?>
                            </div>
                            
                            <!-- Clickable Title -->
                            <h4 class="product-title text-sm font-bold text-gray-800 leading-snug line-clamp-2 mb-1 group-hover:text-primary transition-colors flex-1">
                                <a href="product-detail.php?id=<?php echo $item['id']; ?>"><?php echo htmlspecialchars($item['name']); ?></a>
                            </h4>
                            
                            <p class="text-[10px] text-gray-400 truncate mb-2">
                                <span class="material-symbols-outlined text-[10px] align-middle"><?php echo $item['category_icon'] ?? 'category'; ?></span>
                                <?php echo $item['category_name'] ?? 'ทั่วไป'; ?> • <?php echo $models_text; ?>
                            </p>
                            
                            <div class="flex items-center justify-between border-t border-gray-50 pt-2 mt-auto">
                                <span class="text-base md:text-lg font-black text-gray-900">฿<?php echo number_format($item['price']); ?></span>
                                <button 
                                    class="add-to-cart-btn w-8 h-8 rounded-full bg-gray-50 text-gray-400 hover:bg-primary hover:text-white transition-all flex items-center justify-center shadow-sm"
                                    onclick="event.preventDefault(); event.stopPropagation(); addToCart(<?php echo $item['id']; ?>, <?php echo $position; ?>);"
                                >
                                    <span class="material-symbols-outlined text-[18px]">add_shopping_cart</span>
                                </button>
                            </div>
                        </div>
                    </div>
                    <?php endforeach; ?>
                </div>
                
                <!-- Pagination -->
                <?php if ($total_pages > 1): ?>
                <nav class="flex items-center justify-center gap-2 mt-10">
                    <?php if ($page > 1): ?>
                    <a href="<?php echo buildFilterUrl(['page' => $page - 1]); ?>" 
                       class="w-10 h-10 rounded-full bg-white border border-gray-200 flex items-center justify-center text-gray-600 hover:bg-primary hover:text-white hover:border-primary transition-all shadow-sm">
                        <span class="material-symbols-outlined">chevron_left</span>
                    </a>
                    <?php endif; ?>
                    
                    <?php
                    $start_page = max(1, $page - 2);
                    $end_page = min($total_pages, $page + 2);
                    
                    if ($start_page > 1):
                    ?>
                    <a href="<?php echo buildFilterUrl(['page' => 1]); ?>" 
                       class="w-10 h-10 rounded-full bg-white border border-gray-200 flex items-center justify-center text-gray-600 hover:bg-primary hover:text-white hover:border-primary transition-all shadow-sm text-sm font-bold">
                        1
                    </a>
                    <?php if ($start_page > 2): ?>
                    <span class="text-gray-400">...</span>
                    <?php endif; ?>
                    <?php endif; ?>
                    
                    <?php for ($i = $start_page; $i <= $end_page; $i++): ?>
                    <a href="<?php echo buildFilterUrl(['page' => $i]); ?>" 
                       class="w-10 h-10 rounded-full flex items-center justify-center text-sm font-bold transition-all shadow-sm
                              <?php echo $i === $page 
                                  ? 'bg-primary text-white border-primary' 
                                  : 'bg-white border border-gray-200 text-gray-600 hover:bg-primary hover:text-white hover:border-primary'; ?>">
                        <?php echo $i; ?>
                    </a>
                    <?php endfor; ?>
                    
                    <?php if ($end_page < $total_pages): ?>
                    <?php if ($end_page < $total_pages - 1): ?>
                    <span class="text-gray-400">...</span>
                    <?php endif; ?>
                    <a href="<?php echo buildFilterUrl(['page' => $total_pages]); ?>" 
                       class="w-10 h-10 rounded-full bg-white border border-gray-200 flex items-center justify-center text-gray-600 hover:bg-primary hover:text-white hover:border-primary transition-all shadow-sm text-sm font-bold">
                        <?php echo $total_pages; ?>
                    </a>
                    <?php endif; ?>
                    
                    <?php if ($page < $total_pages): ?>
                    <a href="<?php echo buildFilterUrl(['page' => $page + 1]); ?>" 
                       class="w-10 h-10 rounded-full bg-white border border-gray-200 flex items-center justify-center text-gray-600 hover:bg-primary hover:text-white hover:border-primary transition-all shadow-sm">
                        <span class="material-symbols-outlined">chevron_right</span>
                    </a>
                    <?php endif; ?>
                </nav>
                <?php endif; ?>
            <?php endif; ?>
        </div>
    </div>
</main>

<!-- Mobile Filter Modal -->
<div id="mobile-filter-overlay" class="mobile-filter-overlay fixed inset-0 z-[100] bg-black/50 lg:hidden">
    <div class="mobile-filter-panel bg-white w-80 max-w-[85vw] h-full overflow-y-auto">
        <div class="sticky top-0 bg-white border-b border-gray-100 p-4 flex items-center justify-between z-10">
            <h3 class="text-lg font-bold text-gray-800 flex items-center gap-2">
                <span class="material-symbols-outlined text-primary">tune</span>
                ตัวกรอง
            </h3>
            <button id="mobile-filter-close" class="w-10 h-10 rounded-full bg-gray-100 flex items-center justify-center text-gray-600 hover:bg-gray-200">
                <span class="material-symbols-outlined">close</span>
            </button>
        </div>
        
        <form action="marketplace.php" method="GET" class="p-5">
            <?php if ($search_query): ?>
                <input type="hidden" name="q" value="<?php echo htmlspecialchars($search_query); ?>">
            <?php endif; ?>
            <input type="hidden" name="sort" value="<?php echo htmlspecialchars($sort); ?>">
            
            <!-- Categories -->
            <div class="filter-section">
                <h4 class="font-bold text-gray-700 mb-3 text-sm uppercase tracking-wider">หมวดหมู่</h4>
                <div class="cat-accordion">
                    <?php foreach ($categoryTree as $level1): 
                        $isL1Active = isCategoryActive($categories, $level1['id'], $category_id);
                        $isL1Current = ($level1['id'] == $category_id);
                        $hasChildren = !empty($level1['children']);
                    ?>
                    <div class="cat-item">
                        <div class="cat-header <?php echo $isL1Current ? 'active' : ''; ?> <?php echo $isL1Active && $hasChildren ? 'open' : ''; ?>"
                             onclick="handleCatClick(event, <?php echo $level1['id']; ?>, <?php echo $hasChildren ? 'true' : 'false'; ?>, 'mob-cat-children-<?php echo $level1['id']; ?>')">
                            <div class="cat-icon">
                                <span class="material-symbols-outlined text-[18px]"><?php echo $level1['icon_class'] ?: 'folder'; ?></span>
                            </div>
                            <span class="cat-name"><?php echo htmlspecialchars($level1['name_th']); ?></span>
                            <?php if ($hasChildren): ?>
                                <span class="material-symbols-outlined cat-arrow">expand_more</span>
                            <?php endif; ?>
                        </div>
                        
                        <?php if ($hasChildren): ?>
                        <div class="cat-children <?php echo $isL1Active ? 'open' : ''; ?>" id="mob-cat-children-<?php echo $level1['id']; ?>">
                            <?php foreach ($level1['children'] as $level2): 
                                $isL2Active = isCategoryActive($categories, $level2['id'], $category_id);
                                $isL2Current = ($level2['id'] == $category_id);
                                $hasGrandChildren = !empty($level2['children']);
                            ?>
                            <div>
                                <div class="cat-child <?php echo $isL2Current ? 'active' : ''; ?>"
                                     onclick="handleCatClick(event, <?php echo $level2['id']; ?>, <?php echo $hasGrandChildren ? 'true' : 'false'; ?>, 'mob-cat-grandchildren-<?php echo $level2['id']; ?>')">
                                    <span class="child-line">├─</span>
                                    <span class="flex-1"><?php echo htmlspecialchars($level2['name_th']); ?></span>
                                    <?php if ($hasGrandChildren): ?>
                                        <span class="material-symbols-outlined text-[14px] text-gray-400 transition-transform <?php echo $isL2Active ? 'rotate-180' : ''; ?>">expand_more</span>
                                    <?php endif; ?>
                                </div>
                                
                                <?php if ($hasGrandChildren): ?>
                                <div class="cat-grandchildren <?php echo $isL2Active ? 'open' : ''; ?>" id="mob-cat-grandchildren-<?php echo $level2['id']; ?>">
                                    <?php foreach ($level2['children'] as $level3): 
                                        $isL3Current = ($level3['id'] == $category_id);
                                    ?>
                                    <div class="cat-grandchild <?php echo $isL3Current ? 'active' : ''; ?>"
                                         onclick="goToCategory(<?php echo $level3['id']; ?>)">
                                        <span class="gc-dot"></span>
                                        <span><?php echo htmlspecialchars($level3['name_th']); ?></span>
                                    </div>
                                    <?php endforeach; ?>
                                </div>
                                <?php endif; ?>
                            </div>
                            <?php endforeach; ?>
                        </div>
                        <?php endif; ?>
                    </div>
                    <?php endforeach; ?>
                </div>
            </div>
            
            <!-- Brands -->
            <div class="filter-section">
                <h4 class="font-bold text-gray-700 mb-3 text-sm uppercase tracking-wider">แบรนด์</h4>
                <div class="space-y-1 max-h-40 overflow-y-auto">
                    <?php foreach ($brands as $br): ?>
                    <label class="filter-checkbox text-sm <?php echo $brand_id == $br['id'] ? 'text-primary font-bold' : 'text-gray-600'; ?>">
                        <input type="radio" name="brand" value="<?php echo $br['id']; ?>" <?php echo $brand_id == $br['id'] ? 'checked' : ''; ?>>
                        <?php echo $br['name']; ?>
                    </label>
                    <?php endforeach; ?>
                </div>
            </div>
            
            <!-- Condition -->
            <div class="filter-section">
                <h4 class="font-bold text-gray-700 mb-3 text-sm uppercase tracking-wider">สภาพสินค้า</h4>
                <div class="space-y-1">
                    <label class="filter-checkbox text-sm <?php echo $condition === '' ? 'text-primary font-bold' : 'text-gray-600'; ?>">
                        <input type="radio" name="condition" value="" <?php echo $condition === '' ? 'checked' : ''; ?>>
                        ทั้งหมด
                    </label>
                    <label class="filter-checkbox text-sm <?php echo $condition === 'new' ? 'text-primary font-bold' : 'text-gray-600'; ?>">
                        <input type="radio" name="condition" value="new" <?php echo $condition === 'new' ? 'checked' : ''; ?>>
                        <span class="inline-block w-2 h-2 rounded-full bg-emerald-500"></span>
                        ของใหม่
                    </label>
                    <label class="filter-checkbox text-sm <?php echo $condition === 'used' ? 'text-primary font-bold' : 'text-gray-600'; ?>">
                        <input type="radio" name="condition" value="used" <?php echo $condition === 'used' ? 'checked' : ''; ?>>
                        <span class="inline-block w-2 h-2 rounded-full bg-amber-500"></span>
                        มือสอง
                    </label>
                </div>
            </div>
            
            <!-- Price Range -->
            <div class="filter-section">
                <h4 class="font-bold text-gray-700 mb-3 text-sm uppercase tracking-wider">ช่วงราคา</h4>
                <div class="flex items-center gap-2">
                    <div class="relative flex-1">
                        <span class="absolute left-3 top-1/2 -translate-y-1/2 text-gray-400 text-sm">฿</span>
                        <input type="number" name="price_min" placeholder="ต่ำสุด" 
                               value="<?php echo $price_min ?: ''; ?>"
                               class="w-full bg-gray-100 border-none rounded-full pl-7 pr-2 py-2.5 text-sm">
                    </div>
                    <span class="text-gray-400">-</span>
                    <div class="relative flex-1">
                        <span class="absolute left-3 top-1/2 -translate-y-1/2 text-gray-400 text-sm">฿</span>
                        <input type="number" name="price_max" placeholder="สูงสุด" 
                               value="<?php echo $price_max ?: ''; ?>"
                               class="w-full bg-gray-100 border-none rounded-full pl-7 pr-2 py-2.5 text-sm">
                    </div>
                </div>
            </div>
            
            <div class="flex gap-3 mt-6">
                <a href="marketplace.php<?php echo $search_query ? '?q=' . urlencode($search_query) : ''; ?>" 
                   class="flex-1 bg-gray-100 hover:bg-gray-200 text-gray-700 font-bold py-3 rounded-full text-center transition-all">
                    ล้าง
                </a>
                <button type="submit" class="flex-1 bg-primary hover:bg-red-700 text-white font-bold py-3 rounded-full transition-all shadow-lg shadow-red-500/30">
                    ใช้ตัวกรอง
                </button>
            </div>
        </form>
    </div>
</div>

<script>
// ============================================================
// CATEGORY ACCORDION FUNCTIONS
// ============================================================
function goToCategory(catId) {
    const url = new URL(window.location.href);
    url.searchParams.set('cat', catId);
    url.searchParams.delete('page');
    window.location.href = url.toString();
}

function handleCatClick(event, catId, hasChildren, childrenId) {
    event.stopPropagation();
    
    if (hasChildren) {
        // Toggle accordion
        const childrenEl = document.getElementById(childrenId);
        const header = event.currentTarget;
        
        if (childrenEl) {
            childrenEl.classList.toggle('open');
            header.classList.toggle('open');
            
            // Also toggle arrow for level 2
            const arrowEl = document.getElementById('arrow-' + catId);
            if (arrowEl) {
                arrowEl.classList.toggle('rotate-180');
            }
        }
        
        // If clicking header directly (not just toggling), also navigate
        if (event.target.closest('.cat-icon') || event.target.closest('.cat-name')) {
            goToCategory(catId);
        }
    } else {
        // No children, just navigate
        goToCategory(catId);
    }
}

// Sort function
function updateSort(value) {
    const url = new URL(window.location.href);
    url.searchParams.set('sort', value);
    url.searchParams.delete('page');
    window.location.href = url.toString();
}

// Context data for analytics (AI-ready)
const ANALYTICS_CONTEXT = {
    search_query: <?php echo json_encode($search_query); ?>,
    category_id: <?php echo $category_id ?: 'null'; ?>,
    category_name: <?php echo json_encode($current_category_name); ?>,
    brand_id: <?php echo $brand_id ?: 'null'; ?>,
    brand_name: <?php echo json_encode($current_brand_name); ?>,
    condition_filter: <?php echo json_encode($condition); ?>,
    price_min: <?php echo $price_min ?: 'null'; ?>,
    price_max: <?php echo $price_max ?: 'null'; ?>,
    sort: <?php echo json_encode($sort); ?>,
    page: <?php echo $page; ?>,
    total_results: <?php echo $total_products; ?>
};

document.addEventListener('DOMContentLoaded', () => {
    // Mobile filter modal
    const filterOverlay = document.getElementById('mobile-filter-overlay');
    const filterBtn = document.getElementById('mobile-filter-btn');
    const filterClose = document.getElementById('mobile-filter-close');
    
    filterBtn?.addEventListener('click', () => {
        filterOverlay.classList.add('active');
        document.body.style.overflow = 'hidden';
    });
    
    filterClose?.addEventListener('click', () => {
        filterOverlay.classList.remove('active');
        document.body.style.overflow = '';
    });
    
    filterOverlay?.addEventListener('click', (e) => {
        if (e.target === filterOverlay) {
            filterOverlay.classList.remove('active');
            document.body.style.overflow = '';
        }
    });
    
    // Marketplace Live Search
    if (typeof GPLiveSearch !== 'undefined') {
        new GPLiveSearch({
            inputSelector: '#marketplace-search-input',
            dropdownSelector: '#marketplace-search-dropdown',
            clearSelector: '#marketplace-search-clear',
            iconSelector: '#marketplace-search-icon',
            apiUrl: 'api/search.php',
            trackClickUrl: 'api/track-click.php'
        });
    }
    
    // Product Click Tracking (AI-ready)
    if (typeof GPProductTracker !== 'undefined') {
        const tracker = new GPProductTracker({
            apiUrl: 'api/track-product-click.php',
            sourcePage: 'marketplace',
            context: ANALYTICS_CONTEXT
        });
        tracker.attachToCards('#marketplace-product-grid');
    }
    
    // Search form submit on Enter
    const searchInput = document.getElementById('marketplace-search-input');
    searchInput?.addEventListener('keydown', (e) => {
        if (e.key === 'Enter') {
            e.preventDefault();
            const query = searchInput.value.trim();
            const url = new URL(window.location.href);
            if (query) {
                url.searchParams.set('q', query);
            } else {
                url.searchParams.delete('q');
            }
            url.searchParams.delete('page');
            window.location.href = url.toString();
        }
    });
});

// Add to cart function
function addToCart(productId, position) {
    // Track cart button click
    if (typeof GPProductTracker !== 'undefined') {
        const tracker = new GPProductTracker({
            apiUrl: 'api/track-product-click.php',
            sourcePage: 'marketplace',
            context: { ...ANALYTICS_CONTEXT, action: 'add_to_cart' }
        });
        tracker.trackClick(productId, position, 'cart_button');
    }
    
    alert('เพิ่มสินค้า #' + productId + ' ลงตะกร้าแล้ว');
}
</script>

<?php require_once 'includes/footer.php'; ?>