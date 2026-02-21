<?php
/**
 * GP.Parts - Checkout Page (Modified: Order First, Pay Later)
 */

session_start();
require_once 'config/config.php';
require_once 'config/database.php';
require_once 'includes/functions.php';
require_once 'includes/shipping_helpers.php';

// 1. เช็ค Login
if (!isset($_SESSION['user_id'])) {
    $_SESSION['redirect_url'] = 'checkout.php';
    header("Location: login.php?msg=please_login");
    exit();
}

// 2. เช็คตะกร้า
if (empty($_SESSION['cart'])) {
    header("Location: index.php");
    exit();
}

$user_id = $_SESSION['user_id'];

// ดึงข้อมูล User ล่าสุด
$stmt = $pdo->prepare("SELECT * FROM users WHERE id = ?");
$stmt->execute([$user_id]);
$user = $stmt->fetch();

$error = '';

// --- 3. PROCESS ORDER ---
if ($_SERVER['REQUEST_METHOD'] == 'POST') {
    if (!verify_csrf_token($_POST['csrf_token'] ?? '')) {
        $error = 'เซสชันหมดอายุ กรุณารีเฟรชหน้าและลองใหม่อีกครั้ง';
    } else {
    try {
        $name        = trim($_POST['name']);
        $phone       = trim($_POST['phone']);
        $house_no    = trim($_POST['house_no'] ?? '');
        $subdistrict = trim($_POST['subdistrict'] ?? '');
        $district    = trim($_POST['district'] ?? '');
        $province    = trim($_POST['province'] ?? '');
        $zipcode     = trim($_POST['zipcode'] ?? '');
        $payment_method = $_POST['payment_method'] ?? 'transfer';

        if (empty($name) || empty($phone) || empty($house_no)) {
            throw new Exception("กรุณากรอกชื่อ เบอร์โทร และที่อยู่ให้ครบถ้วน");
        }

        // สร้าง shipping_address เต็มรูปแบบจากฟิลด์ที่กรอก
        $subdistrict_formatted = '';
        $district_formatted = '';
        
        if ($subdistrict) {
            if ($province === 'กรุงเทพมหานคร') {
                $subdistrict_formatted = (mb_strpos($subdistrict, 'แขวง') === 0) ? $subdistrict : 'แขวง'.$subdistrict;
            } else {
                $subdistrict_formatted = (mb_strpos($subdistrict, 'ต.') === 0) ? $subdistrict : 'ต.'.$subdistrict;
            }
        }
        
        if ($district) {
            if ($province === 'กรุงเทพมหานคร') {
                $district_formatted = (mb_strpos($district, 'เขต') === 0) ? $district : 'เขต'.$district;
            } else {
                $district_formatted = (mb_strpos($district, 'อ.') === 0) ? $district : 'อ.'.$district;
            }
        }
        
        $addr_parts = array_filter([$house_no, $subdistrict_formatted, $district_formatted, $province, $zipcode]);
        $address = implode(' ', $addr_parts);

        $pdo->beginTransaction();

        // A. คำนวณยอดเงินและเตรียมข้อมูลสินค้า
        $ids = implode(',', array_keys($_SESSION['cart']));
        $sql_products = "SELECT p.*, u.id as seller_user_id, u.commission_rate 
                         FROM products p 
                         LEFT JOIN users u ON p.seller_id = u.id 
                         WHERE p.id IN ($ids)";
        $stmt_p = $pdo->query($sql_products);
        $products_db = $stmt_p->fetchAll(PDO::FETCH_ASSOC);

        $total_amount = 0;
        $cart_details = [];
        
        // เช็คสต็อกก่อน (Double Check)
        foreach ($products_db as $p) {
            $qty = $_SESSION['cart'][$p['id']];
            
            // NEW: เช็คสต็อกทุกสินค้า
            if ($p['stock'] < $qty) {
                throw new Exception("สินค้า {$p['name']} มีสต็อกเหลือ {$p['stock']} ชิ้น (คุณสั่ง {$qty} ชิ้น)");
            }
            
            // เช็คว่าเป็น active หรือไม่
            if ($p['status'] != 'active') {
                throw new Exception("สินค้า {$p['name']} ไม่พร้อมขายในขณะนี้");
            }
            
            $total_amount += $p['price'] * $qty;
            $cart_details[$p['id']] = $p;
        }

        // ★ คำนวณค่าจัดส่ง
        $shipping_result = calculateShippingCost($pdo, $_SESSION['cart']);
        $shipping_cost = $shipping_result['shipping_cost'];
        $grand_total = $total_amount + $shipping_cost;

        // B. จัดการไฟล์สลิป (Optional)
        $slip_path = null;
        $order_status = 'pending_payment'; // ค่าเริ่มต้น: รอชำระเงิน

        if (isset($_FILES['slip']) && $_FILES['slip']['error'] === 0) {
            $upload_dir = 'assets/uploads/slips/';
            if (!is_dir($upload_dir)) mkdir($upload_dir, 0777, true);
            
            $ext = pathinfo($_FILES['slip']['name'], PATHINFO_EXTENSION);
            $new_name = 'slip_' . uniqid() . '.' . $ext;
            
            if (move_uploaded_file($_FILES['slip']['tmp_name'], $upload_dir . $new_name)) {
                $slip_path = $upload_dir . $new_name;
                $order_status = 'pending_slip_check'; // ถ้าแนบมา ให้รอตรวจเลย
            }
        }

        // C. สร้าง Order
        $order_number = 'INV-' . strtoupper(uniqid()); 
        $sql_order = "INSERT INTO orders (user_id, order_number, total_amount, shipping_cost, status,
                          shipping_name, shipping_phone, shipping_address,
                          shipping_house_no, shipping_subdistrict, shipping_district,
                          shipping_province, shipping_zipcode,
                          payment_method, slip_image, created_at)
                      VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, NOW())";
        $stmt_order = $pdo->prepare($sql_order);
        $stmt_order->execute([
            $user_id, $order_number, $grand_total, $shipping_cost, $order_status,
            $name, $phone, $address,
            $house_no, $subdistrict, $district, $province, $zipcode,
            $payment_method, $slip_path
        ]);
        $order_id = $pdo->lastInsertId();

        // D. สร้าง Order Items + ตัดสต็อก
        $sql_item = "INSERT INTO order_items (order_id, product_id, price, quantity, seller_id, commission_rate, commission_fee, seller_earning) 
                     VALUES (?, ?, ?, ?, ?, ?, ?, ?)";
        $stmt_item = $pdo->prepare($sql_item);

        // NEW: ตัดสต็อกทุกสินค้า (ไม่แยก new/used แล้ว)
        $sql_stock = "UPDATE products SET stock = stock - ?, status = CASE WHEN stock - ? <= 0 THEN 'sold' ELSE status END WHERE id = ?";
        $stmt_stock = $pdo->prepare($sql_stock);

        foreach ($_SESSION['cart'] as $pid => $qty) {
            if (isset($cart_details[$pid])) {
                $p = $cart_details[$pid];
                
                $price = $p['price'];
                $seller_id = $p['seller_user_id'];
                $comm_rate = $p['commission_rate'] ?? 10.00;
                
                $total_line_price = $price * $qty;
                $comm_fee = $total_line_price * ($comm_rate / 100);
                $seller_earn = $total_line_price - $comm_fee;

                // Insert Item
                $stmt_item->execute([
                    $order_id, $pid, $price, $qty, $seller_id, $comm_rate, $comm_fee, $seller_earn
                ]);

                // ตัดสต็อก (ทุกสินค้า)
                $stmt_stock->execute([$qty, $qty, $pid]);
            }
        }

        // E. เคลียร์ตะกร้า
        unset($_SESSION['cart']);

        $pdo->commit();
        
        // Redirect ตามสถานะ
        if ($order_status == 'pending_payment') {
            header("Location: payment.php?order_id=" . $order_id); // ไปหน้าแจ้งโอน
        } else {
            header("Location: orders.php?success=1"); // เสร็จสิ้น
        }
        exit();

    } catch (Exception $e) {
        $pdo->rollBack();
        $error = $e->getMessage();
    }
    }
}

// --- 4. PREPARE VIEW ---
$total_view = 0;
$ids = implode(',', array_keys($_SESSION['cart']));
$stmt = $pdo->query("SELECT id, name, price, stock, images, condition_type FROM products WHERE id IN ($ids)");
$cart_display = $stmt->fetchAll(PDO::FETCH_ASSOC);
foreach ($cart_display as $item) {
    $total_view += $item['price'] * $_SESSION['cart'][$item['id']];
}

// ★ คำนวณค่าส่งสำหรับแสดงผล
$shipping_preview = calculateShippingCost($pdo, $_SESSION['cart']);
$shipping_cost_view = $shipping_preview['shipping_cost'];
$grand_total_view = $total_view + $shipping_cost_view;

// ดึงบัญชีธนาคารจาก DB
$stmt_banks = $pdo->query("SELECT * FROM shop_bank_accounts WHERE is_active = 1 ORDER BY id ASC");
$bank_accounts = $stmt_banks->fetchAll(PDO::FETCH_ASSOC);

// Bank logo map
$bank_logos = [
    'กสิกรไทย'  => 'https://upload.wikimedia.org/wikipedia/commons/2/22/Kbank_Logo.png',
    'ไทยพาณิชย์'=> 'https://upload.wikimedia.org/wikipedia/commons/9/99/SCB.png',
    'กรุงเทพ'   => 'https://upload.wikimedia.org/wikipedia/commons/c/cb/BBL_Logo.png',
    'กรุงไทย'   => 'https://upload.wikimedia.org/wikipedia/commons/b/b3/Krung_Thai_Bank_logo.png',
    'กรุงศรี'   => 'https://upload.wikimedia.org/wikipedia/commons/a/a5/Bank_of_Ayudhya_%28Krungsri%29_logo.png',
    'ออมสิน'    => 'https://upload.wikimedia.org/wikipedia/commons/f/fe/GSB_logo.png',
    'ทหารไทยธนชาต'=> 'https://upload.wikimedia.org/wikipedia/commons/f/f5/TMBThanachart_Logo.png',
];

$page_title = "ชำระเงิน | GP.Parts";
require_once 'includes/header.php';
?>

<main class="max-w-[1440px] mx-auto px-4 md:px-8 py-10 font-sans min-h-[80vh]">
    
    <div class="flex items-center gap-3 mb-8 text-gray-400 text-sm font-bold">
        <a href="cart.php" class="hover:text-primary">ตะกร้าสินค้า</a>
        <span class="material-symbols-outlined text-xs">chevron_right</span>
        <span class="text-gray-900">ชำระเงิน & ยืนยัน</span>
    </div>

    <div class="grid grid-cols-1 lg:grid-cols-12 gap-8 lg:gap-12">
        
        <div class="lg:col-span-7 space-y-8">
            
            <?php if($error): ?>
                <div class="bg-red-50 text-red-600 p-4 rounded-xl flex items-center gap-3 border border-red-100">
                    <span class="material-symbols-outlined">error</span>
                    <?php echo htmlspecialchars($error, ENT_QUOTES, 'UTF-8'); ?>
                </div>
            <?php endif; ?>

            <form action="checkout.php" method="POST" enctype="multipart/form-data" id="checkoutForm">
                <input type="hidden" name="csrf_token" value="<?php echo htmlspecialchars(generate_csrf_token()); ?>">
                
                <div class="bg-white rounded-[24px] shadow-[0_4px_20px_rgba(0,0,0,0.03)] p-8 mb-6">
                    <h3 class="text-lg font-black italic tracking-tighter uppercase mb-6 flex items-center gap-2">
                        <span class="w-8 h-8 rounded-full bg-gray-100 flex items-center justify-center text-gray-500 text-sm font-black">1</span>
                        ข้อมูลจัดส่ง
                    </h3>

                    <!-- ชื่อ + เบอร์ -->
                    <div class="grid grid-cols-1 md:grid-cols-2 gap-4 mb-4">
                        <div>
                            <label class="block text-[10px] font-black text-gray-400 uppercase tracking-widest mb-1.5 ml-3">ชื่อ-นามสกุล ผู้รับ *</label>
                            <input type="text" name="name" value="<?php echo htmlspecialchars($user['name']); ?>" required
                                   class="w-full bg-gray-100 border-none rounded-full px-6 py-3 text-sm  focus:ring-2 focus:ring-[#e60000] focus:bg-white transition-all outline-none">
                        </div>
                        <div>
                            <label class="block text-[10px] font-black text-gray-400 uppercase tracking-widest mb-1.5 ml-3">เบอร์โทรศัพท์ *</label>
                            <input type="tel" name="phone" id="phone-input" value="<?php echo htmlspecialchars($user['phone'] ?? ''); ?>" required placeholder="08x-xxx-xxxx"
                                   pattern="^0[0-9]{8,9}$" title="กรุณากรอกเบอร์โทร 9-10 หลัก เช่น 0812345678"
                                   class="w-full bg-gray-100 border-none rounded-full px-6 py-3 text-sm focus:ring-2 focus:ring-[#e60000] focus:bg-white transition-all outline-none">
                        </div>
                    </div>

                    <!-- บ้านเลขที่ -->
                    <div class="mb-4">
                        <label class="block text-[10px] font-black text-gray-400 uppercase tracking-widest mb-1.5 ml-3">บ้านเลขที่ / อาคาร / หมู่บ้าน *</label>
                        <textarea name="house_no" rows="2" required
                                  placeholder="เช่น 123/4 หมู่บ้านกลางเมือง ซ.ลาดพร้าว 10"
                                  class="w-full bg-gray-100 border-none rounded-[20px] px-6 py-3 text-sm font-medium  transition-all outline-none resize-none"><?php echo htmlspecialchars($user['addr_house_no'] ?? ''); ?></textarea>
                    </div>

                    <!-- Thai Address Autocomplete -->
                    <div class="bg-gray-50 rounded-[20px] p-4 space-y-3">
                        <p class="text-[10px] font-black text-gray-400 uppercase tracking-widest flex items-center gap-1.5">
                            <span class="material-symbols-outlined text-sm text-[#e60000]">search</span>
                            พิมพ์ชื่อตำบล ระบบจะกรอกข้อมูลให้อัตโนมัติ
                        </p>
                        <div class="relative">
                            <input type="text" id="co_subdistrict_input" name="subdistrict"
                                   value="<?php echo htmlspecialchars($user['addr_subdistrict'] ?? ''); ?>"
                                   placeholder="ค้นหาตำบล/แขวง..." autocomplete="off"
                                   class="w-full bg-white border border-gray-200 rounded-full px-5 py-2.5 text-sm  outline-none transition-all">
                            <div id="co_dropdown" class="absolute left-0 right-0 top-full mt-1 bg-white border border-gray-200 rounded-[20px] shadow-xl z-50 hidden max-h-52 overflow-y-auto"></div>
                        </div>
                        <div class="grid grid-cols-3 gap-2">
                            <div>
                                <label class="text-[10px] font-bold text-gray-400 mb-1 block">อำเภอ/เขต</label>
                                <input type="text" id="co_district" name="district" value="<?php echo htmlspecialchars($user['addr_district'] ?? ''); ?>"
                                       placeholder="อำเภอ/เขต"
                                       class="w-full bg-white border border-gray-200 rounded-full px-5 py-2.5 text-sm  outline-none transition-all">
                            </div>
                            <div>
                                <label class="text-[10px] font-bold text-gray-400 mb-1 block">จังหวัด</label>
                                <input type="text" id="co_province" name="province" value="<?php echo htmlspecialchars($user['addr_province'] ?? ''); ?>"
                                       placeholder="จังหวัด"
                                       class="w-full bg-white border border-gray-200 rounded-full px-5 py-2.5 text-sm  outline-none transition-all">
                            </div>
                            <div>
                                <label class="text-[10px] font-bold text-gray-400 mb-1 block">รหัสไปรษณีย์</label>
                                <input type="text" id="co_zipcode" name="zipcode" value="<?php echo htmlspecialchars($user['addr_zipcode'] ?? ''); ?>"
                                       placeholder="รหัสไปรษณีย์" maxlength="5"
                                       class="w-full bg-white border border-gray-200 rounded-full px-5 py-2.5 text-sm  outline-none transition-all">
                            </div>
                        </div>
                    </div>
                </div>

                <div class="bg-white rounded-[24px] shadow-[0_4px_20px_rgba(0,0,0,0.03)] p-8">
                    <h3 class="text-lg font-black italic tracking-tighter uppercase mb-6 flex items-center gap-2">
                        <span class="w-8 h-8 rounded-full bg-gray-100 flex items-center justify-center text-gray-500 text-sm font-black">2</span>
                        การชำระเงิน
                    </h3>

                    <?php if (!empty($bank_accounts)): ?>
                    <div class="space-y-3 mb-6">
                        <?php foreach ($bank_accounts as $bank):
                            // หา logo จาก map
                            $logo = '';
                            foreach ($bank_logos as $key => $url) {
                                if (mb_strpos($bank['bank_name'], $key) !== false) {
                                    $logo = $url; break;
                                }
                            }
                            // ถ้ามีรูปใน DB ใช้แทน
                            if (!empty($bank['logo'])) $logo = $bank['logo'];
                        ?>
                        <div class="bg-gray-50 rounded-[20px] p-5 border border-gray-200 hover:border-gray-300 transition-all">
                            
                            <!-- Bank Info (คลิกเพื่อคัดลอก) -->
                            <div class="flex items-center gap-4 -m-5 p-5 rounded-t-[20px] cursor-pointer hover:bg-gray-100/50 transition-colors group"
                                 onclick="copyAccNo('<?= htmlspecialchars($bank['account_number']) ?>', this)">
                                <?php if ($logo): ?>
                                <img src="<?= htmlspecialchars($logo) ?>"
                                     class="w-12 h-12 rounded-xl object-contain bg-white p-1.5 border border-gray-100 shrink-0"
                                     onerror="this.style.display='none'">
                                <?php else: ?>
                                <div class="w-12 h-12 rounded-xl bg-gray-200 flex items-center justify-center shrink-0">
                                    <span class="material-symbols-outlined text-gray-400">account_balance</span>
                                </div>
                                <?php endif; ?>
                                <div class="flex-1 min-w-0">
                                    <p class="font-bold text-gray-900 text-sm"><?= htmlspecialchars($bank['bank_name']) ?></p>
                                    <p class="text-xs text-gray-500">
                                        ชื่อบัญชี: <span class="font-bold text-gray-700"><?= htmlspecialchars($bank['account_name']) ?></span>
                                        <?php if ($bank['branch']): ?>
                                        <span class="text-gray-300 mx-1">·</span>
                                        <span><?= htmlspecialchars($bank['branch']) ?></span>
                                        <?php endif; ?>
                                    </p>
                                    <p class="text-lg font-black text-gray-800 tracking-wider font-mono mt-0.5"><?= htmlspecialchars($bank['account_number']) ?></p>
                                </div>
                                <!-- Copy button -->
                                <button type="button"
                                        class="w-9 h-9 bg-gray-100 group-hover:bg-gray-200 rounded-full flex items-center justify-center text-gray-500 transition-colors shrink-0"
                                        title="คัดลอกเลขบัญชี">
                                    <span class="material-symbols-outlined text-base">content_copy</span>
                                </button>
                            </div>

                            <!-- QR Code Section (ถ้ามี) -->
                            <?php if(!empty($bank['qr_code'])): ?>
                            <div class="border-t border-gray-200 mt-5 pt-4 flex items-center gap-3">
                                
                                <!-- QR Button -->
                                <div class="flex-1">
                                    <button type="button" onclick="event.stopPropagation(); showQRModal('<?= htmlspecialchars($bank['qr_code']) ?>', '<?= htmlspecialchars(addslashes($bank['bank_name'])) ?>', '<?= htmlspecialchars(addslashes($bank['account_number'])) ?>');"
                                            class="w-full bg-gradient-to-r from-green-500 to-emerald-500 hover:from-green-600 hover:to-emerald-600 text-white font-bold py-2.5 px-4 rounded-full transition-all transform hover:scale-[1.02] shadow-md shadow-green-500/20 flex items-center justify-center gap-2 text-sm">
                                        <span class="material-symbols-outlined text-[18px]">qr_code_scanner</span>
                                        <span>สแกน QR Code</span>
                                    </button>
                                </div>
                            </div>
                            <?php endif; ?>

                        </div>
                        <?php endforeach; ?>
                    </div>
                    <?php else: ?>
                    <div class="bg-gray-50 rounded-[20px] p-5 border border-gray-200 mb-6 text-center text-sm text-gray-400">
                        <span class="material-symbols-outlined text-2xl block mb-1">account_balance</span>
                        ยังไม่มีข้อมูลบัญชีธนาคาร — กรุณาติดต่อผู้ดูแล
                    </div>
                    <?php endif; ?>

                    <div>
                        <label class="block text-xs font-bold text-gray-400 uppercase tracking-wider mb-3 ml-3">
                            หลักฐานการโอนเงิน (แนบตอนนี้ หรือ จ่ายทีหลังก็ได้)
                        </label>
                        <div class="relative">
                            <input type="file" name="slip" id="slipInput" accept="image/*" class="hidden" onchange="previewSlip(this)">
                            <label for="slipInput" class="flex items-center gap-4 cursor-pointer p-4 border-2 border-dashed border-gray-200 rounded-2xl hover:bg-gray-50 hover:border-primary/50 transition-all group">
                                <div class="w-16 h-16 bg-gray-100 rounded-xl flex items-center justify-center group-hover:bg-white group-hover:text-primary transition-colors overflow-hidden">
                                    <img id="slipPreview" class="hidden w-full h-full object-cover">
                                    <span id="slipIcon" class="material-symbols-outlined text-3xl text-gray-400">add_photo_alternate</span>
                                </div>
                                <div>
                                    <p class="font-bold text-gray-700 text-sm group-hover:text-primary">คลิกเพื่ออัปโหลดสลิป</p>
                                    <p class="text-xs text-gray-400">รองรับ JPG, PNG (ไม่บังคับ)</p>
                                </div>
                            </label>
                        </div>
                    </div>

                    <input type="hidden" name="payment_method" value="transfer">
                </div>



            </form>
        </div>

        <div class="lg:col-span-5">
            <div class="bg-white rounded-[24px] shadow-[0_4px_20px_rgba(0,0,0,0.03)] p-8 sticky top-24">
                <h4 class="font-bold text-gray-900 mb-6 uppercase text-sm tracking-wider">สรุปรายการสั่งซื้อ</h4>
                
                <div class="space-y-4 mb-6 max-h-[300px] overflow-y-auto pr-2 custom-scrollbar">
                    <?php foreach ($cart_display as $item): 
                        $qty = $_SESSION['cart'][$item['id']];
                        $imgs = json_decode($item['images'], true);
                        $thumb = !empty($imgs) ? $imgs[0] : 'assets/images/no-image.png';
                    ?>
                    <div class="flex gap-4">
                        <div class="w-16 h-16 rounded-lg bg-white border border-gray-200 overflow-hidden flex-shrink-0">
                            <img src="<?php echo $thumb; ?>" class="w-full h-full object-cover">
                        </div>
                        <div class="flex-1 min-w-0">
                            <p class="text-sm font-bold text-gray-800 truncate"><?php echo $item['name']; ?></p>
                            <p class="text-xs text-gray-500">x <?php echo $qty; ?></p>
                        </div>
                        <div class="font-bold text-gray-900 text-sm">
                            ฿<?php echo number_format($item['price'] * $qty); ?>
                        </div>
                    </div>
                    <?php endforeach; ?>
                </div>

                <div class="border-t border-gray-200 pt-4 space-y-2">
                    <div class="flex justify-between text-sm text-gray-600">
                        <span>ยอดรวมสินค้า</span>
                        <span>฿<?php echo number_format($total_view, 2); ?></span>
                    </div>
                    <div class="flex justify-between text-sm items-center">
                        <span class="text-gray-600 flex items-center gap-1">
                            <span class="material-symbols-outlined text-[16px] text-orange-500">local_shipping</span>
                            ค่าจัดส่ง
                        </span>
                        <?php if($shipping_cost_view > 0): ?>
                            <span class="text-orange-600 font-bold">+฿<?php echo number_format($shipping_cost_view, 2); ?></span>
                        <?php else: ?>
                            <span class="text-green-600 font-bold flex items-center gap-1">
                                <span class="material-symbols-outlined text-[14px]">local_shipping</span>
                                ฟรีค่าส่ง
                            </span>
                        <?php endif; ?>
                    </div>
                    <?php if($shipping_preview['free_shipping_applied']): ?>
                    <div class="bg-green-50 border border-green-200 rounded-lg px-3 py-2 flex items-center gap-2">
                        <span class="material-symbols-outlined text-green-600 text-sm">check_circle</span>
                        <span class="text-xs text-green-700 font-bold">🎉 คุณได้รับฟรีค่าส่ง! (ซื้อครบ ฿<?php echo number_format($shipping_preview['free_threshold']); ?>)</span>
                    </div>
                    <?php endif; ?>
                    <div class="flex justify-between items-center pt-4 border-t border-gray-200 mt-4">
                        <span class="font-black text-gray-900">ยอดชำระสุทธิ</span>
                        <span class="text-2xl font-black text-primary">฿<?php echo number_format($grand_total_view, 2); ?></span>
                    </div>
                </div>



                <button type="submit" form="checkoutForm" class="mt-8 w-full bg-primary hover:bg-primary-hover text-white font-black uppercase  tracking-tighter py-3 rounded-full   transition-all transform hover:-translate-y-1 text-lg flex items-center justify-center gap-2">
                    <span class="material-symbols-outlined">check_circle</span>
                    ยืนยันการสั่งซื้อ
                </button>
                <p class="text-center text-xs text-gray-400 mt-4">
                    หากยังไม่สะดวกชำระเงิน สามารถกดยืนยันเพื่อจองสินค้าไว้ก่อนได้
                </p>




            </div>
        </div>

    </div>

    <!-- ========================================== -->
    <!-- QR Code Modal -->
    <!-- ========================================== -->
    <div id="qrModal" class="fixed inset-0 bg-black/70 backdrop-blur-md z-50 hidden items-center justify-center p-4" onclick="closeQRModal(event)">
        <div class="bg-white rounded-3xl max-w-lg w-full p-8 transform transition-all scale-95 opacity-0" id="qrModalContent" onclick="event.stopPropagation()">
            
            <!-- Header -->
            <div class="flex justify-between items-start mb-6">
                <div>
                    <h3 class="text-2xl font-black text-gray-900 flex items-center gap-2 mb-1">
                        <span class="material-symbols-outlined text-green-500 text-3xl">qr_code_scanner</span>
                        QR Code ชำระเงิน
                    </h3>
                    <p id="qrBankName" class="text-sm text-gray-600 font-semibold"></p>
                    <p id="qrAccountNumber" class="text-xs text-gray-400 font-mono mt-0.5"></p>
                </div>
                <button onclick="closeQRModal(event)" class="w-10 h-10 rounded-full bg-gray-100 hover:bg-gray-200 flex items-center justify-center transition-colors shrink-0">
                    <span class="material-symbols-outlined text-gray-600">close</span>
                </button>
            </div>

            <!-- QR Code Image -->
            <div class="bg-gray-50 via-emerald-50 to-teal-50 rounded-2xl p-8 mb-6 relative overflow-hidden">
                <div class="absolute inset-0 opacity-5">
                    <div class="absolute top-0 left-0 w-32 h-32 bg-green-500 rounded-full blur-3xl"></div>
                    <div class="absolute bottom-0 right-0 w-32 h-32 bg-emerald-500 rounded-full blur-3xl"></div>
                </div>
                <div class="relative bg-white rounded-xl p-4 shadow-xl border-4 border-white">
                    <img id="qrImage" src="" class="w-full max-w-sm mx-auto rounded-lg" alt="QR Code">
                </div>
            </div>

            <!-- Instructions -->
            <div class="bg-blue-50 border border-blue-100 rounded-xl p-4 mb-4">
                <div class="flex items-start gap-3">
                    <span class="material-symbols-outlined text-blue-500 text-xl mt-0.5">info</span>
                    <div class="flex-1">
                        <p class="font-bold text-blue-800 text-sm mb-1">วิธีชำระเงินด้วย QR Code</p>
                        <ol class="text-xs text-blue-700 space-y-1 list-decimal list-inside">
                            <li>เปิดแอปธนาคารของคุณ</li>
                            <li>เลือกเมนู "สแกน QR" หรือ "ชำระเงิน"</li>
                            <li>สแกน QR Code ด้านบน</li>
                            <li>ตรวจสอบยอดเงินและยืนยันการโอน</li>
                            <li>บันทึกสลิปและแนบในระบบ</li>
                        </ol>
                    </div>
                </div>
            </div>

            <!-- Action Buttons -->
            <div class="grid grid-cols-2 gap-3">
                <button onclick="downloadQR()" 
                        class="bg-gray-100 hover:bg-gray-200 text-gray-700 font-bold py-3 px-4 rounded-full transition-all flex items-center justify-center gap-2 text-sm">
                    <span class="material-symbols-outlined text-[18px]">download</span>
                    <span>ดาวน์โหลด</span>
                </button>
                <button onclick="closeQRModal(event)" 
                        class="bg-red-600 text-white font-bold py-3 px-4 rounded-full transition-all flex items-center justify-center gap-2 text-sm shadow-lg shadow-green-500/20">
                    <span class="material-symbols-outlined text-[18px]">check_circle</span>
                    <span>เข้าใจแล้ว</span>
                </button>
            </div>

        </div>
    </div>

</main>

<script>
// ========================================
// Slip Preview
// ========================================
function previewSlip(input) {
    if (input.files && input.files[0]) {
        var reader = new FileReader();
        reader.onload = function(e) {
            document.getElementById('slipPreview').src = e.target.result;
            document.getElementById('slipPreview').classList.remove('hidden');
            document.getElementById('slipIcon').classList.add('hidden');
        }
        reader.readAsDataURL(input.files[0]);
    }
}

// ========================================
// Copy Account Number
// ========================================
function copyAccNo(accNo, btn) {
    navigator.clipboard.writeText(accNo.replace(/-/g, '')).then(() => {
        const icon = btn.querySelector('.material-symbols-outlined');
        icon.textContent = 'check';
        btn.classList.add('bg-green-100', 'text-green-600');
        setTimeout(() => {
            icon.textContent = 'content_copy';
            btn.classList.remove('bg-green-100', 'text-green-600');
        }, 1500);
    });
}

// ========================================
// QR Code Modal Functions
// ========================================
let currentQRPath = '';

function showQRModal(qrPath, bankName, accountNumber) {
    currentQRPath = qrPath;
    const modal = document.getElementById('qrModal');
    const modalContent = document.getElementById('qrModalContent');
    
    // Set content
    document.getElementById('qrImage').src = qrPath;
    document.getElementById('qrBankName').textContent = bankName;
    document.getElementById('qrAccountNumber').textContent = accountNumber;
    
    // Show modal with animation
    modal.classList.remove('hidden');
    modal.classList.add('flex');
    document.body.style.overflow = 'hidden';
    
    // Animate in
    setTimeout(() => {
        modalContent.classList.remove('scale-95', 'opacity-0');
        modalContent.classList.add('scale-100', 'opacity-100');
    }, 10);
}

function closeQRModal(event) {
    if (event) event.stopPropagation();
    
    const modal = document.getElementById('qrModal');
    const modalContent = document.getElementById('qrModalContent');
    
    // Animate out
    modalContent.classList.remove('scale-100', 'opacity-100');
    modalContent.classList.add('scale-95', 'opacity-0');
    
    setTimeout(() => {
        modal.classList.add('hidden');
        modal.classList.remove('flex');
        document.body.style.overflow = 'auto';
    }, 200);
}

function downloadQR() {
    const link = document.createElement('a');
    link.href = currentQRPath;
    link.download = 'QR_Payment_' + Date.now() + '.png';
    link.click();
}

// Close modal on ESC key
document.addEventListener('keydown', (e) => {
    if (e.key === 'Escape') {
        const modal = document.getElementById('qrModal');
        if (!modal.classList.contains('hidden')) {
            closeQRModal(e);
        }
    }
});

// ========================================
// Form Submit Handler
// ========================================
document.getElementById('checkoutForm').addEventListener('submit', function(e) {
    const btn = document.querySelector('button[form="checkoutForm"]');
    if (btn) {
        btn.disabled = true;
        btn.innerHTML = '<span class="material-symbols-outlined animate-spin">refresh</span> กำลังประมวลผล...';
    }
});

// ── Thai Address Autocomplete ─────────────────────────────────
let _coTimer = null;
const _coInput    = document.getElementById('co_subdistrict_input');
const _coDrop     = document.getElementById('co_dropdown');

_coInput.addEventListener('input', function() {
    const q = this.value.trim();
    _coDrop.innerHTML = '';
    clearTimeout(_coTimer);
    if (q.length < 2) { _coDrop.classList.add('hidden'); return; }

    _coDrop.innerHTML = '<div class="px-4 py-3 text-xs text-gray-400 flex items-center gap-2"><span class="material-symbols-outlined text-sm animate-spin">progress_activity</span>กำลังค้นหา...</div>';
    _coDrop.classList.remove('hidden');

    _coTimer = setTimeout(() => {
        fetch('address_search.php?q=' + encodeURIComponent(q))
        .then(r => r.json())
        .then(results => {
            _coDrop.innerHTML = '';
            if (!results.length) {
                _coDrop.innerHTML = '<div class="px-4 py-3 text-xs text-gray-400">ไม่พบผลลัพธ์</div>';
                return;
            }
            results.forEach(r => {
                const item = document.createElement('div');
                item.className = 'px-4 py-2.5 hover:bg-red-50 cursor-pointer border-b border-gray-50 last:border-0 transition-colors';
                item.innerHTML =
                    '<span class="font-bold text-gray-800 text-sm">' + r.subdistrict + '</span>' +
                    '<span class="text-gray-400 text-xs ml-2">' + r.district + ' · ' + r.province +
                    ' · <span class="font-mono font-bold text-gray-600">' + r.zipcode + '</span></span>';
                item.addEventListener('mousedown', function(e) {
                    e.preventDefault();
                    _coInput.value = r.subdistrict;
                    document.getElementById('co_district').value  = r.district;
                    document.getElementById('co_province').value  = r.province;
                    document.getElementById('co_zipcode').value   = r.zipcode;
                    _coDrop.classList.add('hidden');
                });
                _coDrop.appendChild(item);
            });
        })
        .catch(() => {
            _coDrop.innerHTML = '<div class="px-4 py-3 text-xs text-red-400">เกิดข้อผิดพลาด</div>';
        });
    }, 250);
});
document.addEventListener('click', function(e) {
    if (!_coInput.contains(e.target) && !_coDrop.contains(e.target)) _coDrop.classList.add('hidden');
});

// Real-time Phone Validation
const phoneInput = document.getElementById('phone-input');
if (phoneInput) {
    phoneInput.addEventListener('input', function() {
        this.value = this.value.replace(/[^0-9]/g, '');
        const isValid = /^0[0-9]{8,9}$/.test(this.value);
        this.classList.toggle('ring-2', !isValid && this.value.length > 0);
        this.classList.toggle('ring-red-300', !isValid && this.value.length > 0);
    });
}
</script>

<?php require_once 'includes/footer.php'; ?>