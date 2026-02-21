<?php
/**
 * GP.Parts - Shopping Cart (Updated: Real-time Stock Check)
 */

session_start();
require_once 'config/config.php';
require_once 'config/database.php';
require_once 'includes/functions.php';

// --- 1. CART LOGIC ---
if ($_SERVER['REQUEST_METHOD'] == 'POST') {
    if (!verify_csrf_token($_POST['csrf_token'] ?? '')) {
        $_SESSION['cart_error'] = 'เซสชันหมดอายุ กรุณารีเฟรชหน้า';
    } else {
    $action = $_POST['action'] ?? '';
    $product_id = isset($_POST['product_id']) ? (int)$_POST['product_id'] : 0;

    if (!isset($_SESSION['cart'])) {
        $_SESSION['cart'] = [];
    }

    if ($action == 'add' && $product_id > 0) {
        // ตรวจสอบสต็อกก่อนเพิ่ม
        $stmt_stock = $pdo->prepare("SELECT stock FROM products WHERE id = ? AND status = 'active'");
        $stmt_stock->execute([$product_id]);
        $stock_data = $stmt_stock->fetch();
        
        if ($stock_data && $stock_data['stock'] > 0) {
            $current_in_cart = $_SESSION['cart'][$product_id] ?? 0;
            if ($current_in_cart < $stock_data['stock']) {
                $_SESSION['cart'][$product_id] = $current_in_cart + 1;
            } else {
                $_SESSION['cart_error'] = 'สินค้าในตะกร้าถึงจำนวนสูงสุดแล้ว';
            }
        } else {
            $_SESSION['cart_error'] = 'สินค้าหมดสต็อก';
        }
        header("Location: cart.php");
        exit();
    }

    if ($action == 'remove' && $product_id > 0) {
        unset($_SESSION['cart'][$product_id]);
        header("Location: cart.php");
        exit();
    }

    if ($action == 'update') {
        $qtys = $_POST['qty'] ?? [];
        
        // ดึงสต็อกทั้งหมดที่ต้องการ
        $pids = array_keys($qtys);
        if (!empty($pids)) {
            $placeholders = str_repeat('?,', count($pids) - 1) . '?';
            $stmt_stocks = $pdo->prepare("SELECT id, stock FROM products WHERE id IN ($placeholders)");
            $stmt_stocks->execute($pids);
            $stocks = [];
            foreach ($stmt_stocks->fetchAll() as $row) {
                $stocks[$row['id']] = $row['stock'];
            }
            
            // อัปเดตตะกร้า โดยไม่เกินสต็อก
            foreach ($qtys as $pid => $qty) {
                $qty = (int)$qty;
                $max_stock = $stocks[$pid] ?? 0;
                
                if ($qty > 0 && $qty <= $max_stock) {
                    $_SESSION['cart'][$pid] = $qty;
                } elseif ($qty > $max_stock) {
                    $_SESSION['cart'][$pid] = $max_stock;
                    $_SESSION['cart_error'] = 'ปรับจำนวนบางรายการให้ตรงกับสต็อกที่มี';
                } else {
                    unset($_SESSION['cart'][$pid]);
                }
            }
        }
        header("Location: cart.php");
        exit();
    }
    }
}

// --- 2. QUERY PRODUCTS & STOCK CHECK ---
$cart_items = [];
$total_price = 0;
$has_invalid_item = false; // ตัวแปรเช็คว่ามีของหมดไหม

if (!empty($_SESSION['cart'])) {
    $ids = implode(',', array_keys($_SESSION['cart']));
    $sql = "SELECT p.*, b.name as brand_name 
            FROM products p 
            LEFT JOIN brands b ON p.brand_id = b.id 
            WHERE p.id IN ($ids)";
    $stmt = $pdo->query($sql);
    $products = $stmt->fetchAll(PDO::FETCH_ASSOC);

    foreach ($products as $p) {
        $pid = $p['id'];
        $qty = $_SESSION['cart'][$pid];
        
        // เช็คสต็อก (ของมือสอง ถ้า status != active คือขายแล้ว)
        $is_available = true;
        if ($p['condition_type'] == 'used' && $p['status'] != 'active') {
            $is_available = false;
            $has_invalid_item = true;
        }
        
        $subtotal = $p['price'] * $qty;
        
        $images = json_decode($p['images'], true);
        $p['thumb'] = !empty($images) ? $images[0] : 'assets/images/no-image.png';
        $p['qty'] = $qty;
        $p['subtotal'] = $subtotal;
        $p['is_available'] = $is_available; // Flag สถานะไว้ใช้ใน Loop
        
        $cart_items[] = $p;
        
        // ถ้านับเฉพาะของที่มีของ
        if ($is_available) {
            $total_price += $subtotal;
        }
    }
}

$page_title = "ตะกร้าสินค้า | GP.Parts";
require_once 'includes/header.php';
?>

<main class="max-w-[1440px] mx-auto px-4 md:px-8 py-10 font-sans min-h-[60vh]">
    
    <div class="flex items-center gap-3 mb-8 text-sm font-bold">
        <a href="index.php" class="text-gray-400 hover:text-primary transition-colors">หน้าแรก</a>
        <span class="material-symbols-outlined text-xs text-gray-300">chevron_right</span>
        
        <div class="flex items-center gap-2 text-gray-900">
            <span class="material-symbols-outlined text-lg text-primary">shopping_cart</span>
            <span>ตะกร้าสินค้า</span>
        </div>
        
        <span class="material-symbols-outlined text-xs text-gray-300">chevron_right</span>
        <span class="text-gray-300">ยืนยันคำสั่งซื้อ</span>
    </div>

    <!-- Error/Warning Message -->
    <?php if (isset($_SESSION['cart_error'])): ?>
    <div class="mb-6 p-4 bg-amber-50 border border-amber-200 rounded-[24px] flex items-center gap-3">
        <span class="material-symbols-outlined text-amber-600">warning</span>
        <p class="text-sm font-medium text-amber-800"><?php echo $_SESSION['cart_error']; unset($_SESSION['cart_error']); ?></p>
    </div>
    <?php endif; ?>

    <?php if (empty($cart_items)): ?>
        <div class="flex flex-col items-center justify-center py-20 bg-white rounded-3xl border border-dashed border-gray-200">
            <div class="w-20 h-20 bg-gray-50 rounded-full flex items-center justify-center mb-6">
                <span class="material-symbols-outlined text-5xl text-gray-300">production_quantity_limits</span>
            </div>
            <h2 class="text-lg font-bold text-gray-800 mb-1">ตะกร้าสินค้าว่างเปล่า</h2>
            <p class="text-gray-400 text-sm mb-8">ยังไม่มีสินค้าในตะกร้า เลือกช้อปอะไหล่ที่ถูกใจได้เลย</p>
            <a href="index.php" class="bg-gray-900 hover:bg-black text-white font-bold py-3 px-8 rounded-full shadow-lg transition-all transform hover:-translate-y-0.5 text-sm">
                กลับไปเลือกสินค้า
            </a>
        </div>

    <?php else: ?>
        <div class="grid grid-cols-1 lg:grid-cols-12 gap-8">
            
            <div class="lg:col-span-8">
                
                <?php if($has_invalid_item): ?>
                <div class="mb-4 bg-red-50 border border-red-100 text-red-600 px-4 py-3 rounded-xl flex items-center gap-3 text-sm font-bold">
                    <span class="material-symbols-outlined">error</span>
                    มีสินค้าบางรายการที่ขายแล้วหรือสินค้าหมด กรุณาลบรายการที่แจ้งเตือนออกก่อน
                </div>
                <?php endif; ?>

                <form action="cart.php" method="POST" id="cartForm">
                    <input type="hidden" name="csrf_token" value="<?php echo htmlspecialchars(generate_csrf_token()); ?>">
                    <input type="hidden" name="action" value="update">
                    
                    <div class="bg-white rounded-3xl shadow-sm border border-gray-100 overflow-hidden">
                        <table class="w-full text-left">
                            <thead class="bg-gray-50 border-b border-gray-100 text-xs uppercase text-gray-500 font-bold">
                                <tr>
                                    <th class="p-5 pl-8">สินค้า</th>
                                    <th class="p-5 text-center hidden md:table-cell">ราคา</th>
                                    <th class="p-5 text-center">จำนวน</th>
                                    <th class="p-5 text-right pr-8">รวม</th>
                                </tr>
                            </thead>
                            <tbody class="divide-y divide-gray-50">
                                <?php foreach ($cart_items as $item): 
                                    $opacity = $item['is_available'] ? '' : 'opacity-50 grayscale bg-gray-50';
                                ?>
                                <tr class="<?php echo $opacity; ?>">
                                    <td class="p-5 pl-8">
                                        <div class="flex items-center gap-4">
                                            <a href="product-detail.php?id=<?php echo $item['id']; ?>" class="w-16 h-16 md:w-20 md:h-20 rounded-xl bg-gray-100 border border-gray-200 overflow-hidden flex-shrink-0 group relative">
                                                <img src="<?php echo $item['thumb']; ?>" class="w-full h-full object-cover group-hover:scale-110 transition-transform">
                                                
                                                <?php if(!$item['is_available']): ?>
                                                    <div class="absolute inset-0 bg-black/50 flex items-center justify-center">
                                                        <span class="text-[10px] font-bold text-white uppercase border border-white px-2 py-0.5 rounded">Sold Out</span>
                                                    </div>
                                                <?php endif; ?>
                                            </a>
                                            <div>
                                                <p class="text-[10px] text-gray-400 font-bold uppercase mb-1"><?php echo $item['brand_name']; ?></p>
                                                <a href="product-detail.php?id=<?php echo $item['id']; ?>" class="font-bold text-gray-900 hover:text-primary transition-colors line-clamp-1 text-sm md:text-base">
                                                    <?php echo $item['name']; ?>
                                                </a>
                                                
                                                <?php if(!$item['is_available']): ?>
                                                    <p class="text-xs text-red-500 font-bold mt-1">สินค้าหมด / ขายแล้ว</p>
                                                <?php else: ?>
                                                    <div class="md:hidden text-xs font-bold text-gray-500 mt-1">
                                                        ฿<?php echo number_format($item['price']); ?> / ชิ้น
                                                    </div>
                                                <?php endif; ?>

                                                <button type="button" onclick="removeItem(<?php echo $item['id']; ?>)" class="text-xs text-red-500 hover:underline mt-2 flex items-center gap-1">
                                                    <span class="material-symbols-outlined text-[14px]">delete</span> ลบ
                                                </button>
                                            </div>
                                        </div>
                                    </td>
                                    <td class="p-5 text-center font-bold text-gray-700 text-sm hidden md:table-cell">
                                        <?php if($item['is_available']): ?>
                                            ฿<?php echo number_format($item['price']); ?>
                                        <?php else: ?>
                                            -
                                        <?php endif; ?>
                                    </td>
                                    <td class="p-5">
                                        <div class="flex items-center justify-center gap-1">
                                            <?php if($item['is_available']): ?>
                                                <button type="button" onclick="changeQty(<?php echo $item['id']; ?>, -1, <?php echo $item['stock']; ?>)" class="w-7 h-7 rounded-lg bg-gray-100 hover:bg-gray-200 flex items-center justify-center text-gray-600 border-none cursor-pointer transition-colors">
                                                    <span class="material-symbols-outlined text-sm">remove</span>
                                                </button>
                                                <input type="number" name="qty[<?php echo $item['id']; ?>]" 
                                                       id="qty-<?php echo $item['id']; ?>"
                                                       value="<?php echo $item['qty']; ?>" 
                                                       min="1" max="<?php echo $item['stock']; ?>"
                                                       onchange="markChanged(this)"
                                                       class="w-12 text-center bg-gray-50 border border-gray-200 rounded-lg py-1 text-sm font-bold focus:ring-2 focus:ring-primary"
                                                       title="สต็อก: <?php echo $item['stock']; ?> ชิ้น">
                                                <button type="button" onclick="changeQty(<?php echo $item['id']; ?>, 1, <?php echo $item['stock']; ?>)" class="w-7 h-7 rounded-lg bg-gray-100 hover:bg-gray-200 flex items-center justify-center text-gray-600 border-none cursor-pointer transition-colors">
                                                    <span class="material-symbols-outlined text-sm">add</span>
                                                </button>
                                            <?php else: ?>
                                                <span class="text-gray-400 text-sm">-</span>
                                            <?php endif; ?>
                                        </div>
                                    </td>
                                    <td class="p-5 text-right pr-8 font-black text-gray-900 text-sm md:text-base">
                                        <?php if($item['is_available']): ?>
                                            ฿<?php echo number_format($item['subtotal']); ?>
                                        <?php else: ?>
                                            <span class="text-red-500 text-xs">ไม่นับรวม</span>
                                        <?php endif; ?>
                                    </td>
                                </tr>
                                <?php endforeach; ?>
                            </tbody>
                        </table>
                    </div>
                    
                    <!-- Update Cart Button (appears when quantity changed) -->
                    <div class="flex justify-end mt-4">
                        <button type="submit" id="updateCartBtn" class="hidden bg-gray-900 hover:bg-black text-white font-bold py-2.5 px-6 rounded-full text-sm transition-all shadow-lg">
                            <span class="material-symbols-outlined text-sm align-middle mr-1">refresh</span>
                            อัพเดทตะกร้า
                        </button>
                    </div>
                </form>
            </div>

            <div class="lg:col-span-4">
                <div class="bg-white rounded-3xl shadow-lg shadow-gray-200/50 border border-gray-100 p-6 md:p-8 sticky top-24">
                    <h3 class="text-base font-bold uppercase tracking-wider mb-6 border-b border-gray-100 pb-4 text-gray-800">สรุปคำสั่งซื้อ</h3>
                    
                    <div class="space-y-3 mb-6">
                        <div class="flex justify-between text-sm text-gray-600">
                            <span>ยอดรวมสินค้า (พร้อมส่ง)</span>
                            <span class="font-bold">฿<?php echo number_format($total_price); ?></span>
                        </div>
                        <div class="flex justify-between text-sm text-gray-600">
                            <span>ค่าจัดส่ง (Standard)</span>
                            <span class="font-bold text-green-600">ฟรี</span>
                        </div>
                    </div>

                    <div class="flex justify-between items-end border-t border-gray-100 pt-6 mb-8">
                        <span class="text-sm font-bold text-gray-800">ยอดสุทธิ</span>
                        <span class="text-2xl font-black text-primary tracking-tight">฿<?php echo number_format($total_price); ?></span>
                    </div>

                    <?php if (is_logged_in()): ?>
                        <?php if ($has_invalid_item): ?>
                            <button disabled class="w-full block bg-gray-300 text-gray-500 text-center font-bold uppercase tracking-wide py-4 rounded-full cursor-not-allowed text-sm">
                                กรุณาลบสินค้าที่หมดออกก่อน
                            </button>
                        <?php else: ?>
                            <a href="checkout.php" class="w-full block bg-primary hover:bg-primary-hover text-white text-center font-bold uppercase tracking-wide py-4 rounded-full shadow-lg shadow-red-500/30 transition-all transform hover:-translate-y-1 text-sm">
                                ดำเนินการสั่งซื้อ <span class="material-symbols-outlined text-sm align-middle ml-1">arrow_forward</span>
                            </a>
                        <?php endif; ?>
                    <?php else: ?>
                        <a href="login.php?redirect=checkout.php" class="w-full block bg-gray-900 hover:bg-black text-white text-center font-bold uppercase tracking-wide py-4 rounded-full shadow-lg transition-all transform hover:-translate-y-1 text-sm">
                            เข้าสู่ระบบเพื่อสั่งซื้อ
                        </a>
                        <p class="text-xs text-center text-gray-500 mt-3">กรุณาเข้าสู่ระบบเพื่อความปลอดภัย</p>
                    <?php endif; ?>
                    
                </div>
            </div>
        </div>
    <?php endif; ?>

</main>

<form id="removeForm" action="cart.php" method="POST" class="hidden">
    <input type="hidden" name="csrf_token" value="<?php echo htmlspecialchars(generate_csrf_token()); ?>">
    <input type="hidden" name="action" value="remove">
    <input type="hidden" name="product_id" id="removeId">
</form>

<script>
let hasChanges = false;

function removeItem(id) {
    if(confirm('ลบสินค้านี้ออกจากตะกร้า?')) {
        document.getElementById('removeId').value = id;
        document.getElementById('removeForm').submit();
    }
}

function changeQty(id, delta, maxStock) {
    const input = document.getElementById('qty-' + id);
    let newVal = parseInt(input.value) + delta;
    if (newVal < 1) newVal = 1;
    if (newVal > maxStock) newVal = maxStock;
    input.value = newVal;
    markChanged(input);
}

function markChanged(input) {
    hasChanges = true;
    const btn = document.getElementById('updateCartBtn');
    if (btn) {
        btn.classList.remove('hidden');
        btn.classList.add('animate-pulse');
    }
}

function updateCart() {
    document.getElementById('cartForm').submit();
}
</script>

<?php require_once 'includes/footer.php'; ?>