<?php
// path/filename: GPFF/order-detail.php

session_start();
require_once 'config/config.php';
require_once 'config/database.php';
require_once 'includes/functions.php';

if (!isset($_SESSION['user_id'])) { header("Location: login.php"); exit(); }
$user_id  = $_SESSION['user_id'];
$order_id = (int)($_GET['id'] ?? 0);
if (!$order_id) { header("Location: orders.php"); exit(); }

// Fetch Order
$stmt = $pdo->prepare("SELECT * FROM orders WHERE id = ? AND user_id = ?");
$stmt->execute([$order_id, $user_id]);
$order = $stmt->fetch(PDO::FETCH_ASSOC);
if (!$order) { header("Location: orders.php"); exit(); }

// Fetch Banks
$stmt_banks = $pdo->query("SELECT * FROM shop_bank_accounts WHERE is_active = 1 ORDER BY id ASC");
$banks = $stmt_banks->fetchAll(PDO::FETCH_ASSOC);

// ==========================================
//  AJAX: Get Messages
// ==========================================
if (isset($_GET['action']) && $_GET['action'] == 'get_messages') {
    header('Content-Type: application/json');
    $pdo->prepare("UPDATE order_messages SET is_read = 1 WHERE order_id = ? AND sender_type = 'admin' AND is_read = 0")->execute([$order_id]);
    $stmt_msg = $pdo->prepare("SELECT * FROM order_messages WHERE order_id = ? ORDER BY created_at ASC");
    $stmt_msg->execute([$order_id]);
    $data = [];
    foreach ($stmt_msg->fetchAll(PDO::FETCH_ASSOC) as $msg) {
        $data[] = [
            'id'      => $msg['id'],
            'message' => nl2br(htmlspecialchars($msg['message'])),
            'time'    => date('H:i', strtotime($msg['created_at'])),
            'is_me'   => ($msg['sender_type'] == 'user'),
        ];
    }
    echo json_encode(['success'=>true,'data'=>$data]);
    exit();
}

// ==========================================
//  POST: Send Message
// ==========================================
if ($_SERVER['REQUEST_METHOD'] == 'POST' && ($_POST['action'] ?? '') == 'send_message') {
    $msg = trim($_POST['message'] ?? '');
    if (!empty($msg)) {
        $pdo->prepare("INSERT INTO order_messages (order_id, sender_type, sender_id, message, created_at) VALUES (?, 'user', ?, ?, NOW())")->execute([$order_id, $user_id, $msg]);
        if (!empty($_POST['ajax'])) { header('Content-Type: application/json'); echo json_encode(['success'=>true]); exit(); }
        header("Location: order-detail.php?id=$order_id#chat-box"); exit();
    }
}

// ==========================================
//  POST: Upload Slip
// ==========================================
if ($_SERVER['REQUEST_METHOD'] == 'POST' && ($_POST['action'] ?? '') == 'upload_slip') {
    if (isset($_FILES['slip']) && $_FILES['slip']['error'] === 0) {
        $ext     = strtolower(pathinfo($_FILES['slip']['name'], PATHINFO_EXTENSION));
        $allowed = ['jpg','jpeg','png','webp','pdf'];
        if (in_array($ext, $allowed)) {
            $dir = 'assets/uploads/slips/';
            if (!is_dir($dir)) mkdir($dir, 0777, true);
            $newname = 'slip_' . $order['order_number'] . '_' . uniqid() . '.' . $ext;
            if (move_uploaded_file($_FILES['slip']['tmp_name'], $dir . $newname)) {
                $pdo->prepare("UPDATE orders SET status = 'pending_slip_check', slip_image = ? WHERE id = ?")->execute([$dir . $newname, $order_id]);
                header("Location: order-detail.php?id=$order_id&msg=slip_uploaded"); exit();
            }
        }
    }
}

// ==========================================
//  POST: Submit Review  ★ NEW ★
// ==========================================
if ($_SERVER['REQUEST_METHOD'] == 'POST' && ($_POST['action'] ?? '') == 'submit_review') {
    // ตรวจสอบว่า order เป็น completed และยังไม่มีรีวิว
    if ($order['status'] === 'completed') {
        $chk = $pdo->prepare("SELECT id FROM shop_reviews WHERE order_id = ? AND buyer_id = ?");
        $chk->execute([$order_id, $user_id]);
        if (!$chk->fetch()) {
            $rating    = max(1, min(5, (int)($_POST['rating'] ?? 5)));
            $comment   = trim($_POST['comment'] ?? '');
            $seller_id = (int)($_POST['seller_id'] ?? 0);
            $review_images = null;

            // Upload review image (optional)
            if (isset($_FILES['review_image']) && $_FILES['review_image']['error'] === 0) {
                $ext     = strtolower(pathinfo($_FILES['review_image']['name'], PATHINFO_EXTENSION));
                $allowed = ['jpg','jpeg','png','webp'];
                if (in_array($ext, $allowed) && $_FILES['review_image']['size'] <= 5 * 1024 * 1024) {
                    $dir = 'assets/uploads/reviews/';
                    if (!is_dir($dir)) mkdir($dir, 0777, true);
                    $newname = 'rev_' . $order['order_number'] . '_' . uniqid() . '.' . $ext;
                    if (move_uploaded_file($_FILES['review_image']['tmp_name'], $dir . $newname)) {
                        $review_images = json_encode([$dir . $newname]);
                    }
                }
            }

            // Insert review
            $pdo->prepare("INSERT INTO shop_reviews (order_id, buyer_id, seller_id, rating, comment, review_images, is_approved, created_at)
                           VALUES (?, ?, ?, ?, ?, ?, 1, NOW())")
                ->execute([$order_id, $user_id, $seller_id, $rating, $comment, $review_images]);

            // Recalculate seller rating_score & review_count
            $pdo->prepare("UPDATE users SET
                review_count = (SELECT COUNT(*) FROM shop_reviews WHERE seller_id = ? AND is_approved = 1),
                rating_score = (SELECT ROUND(AVG(rating), 2) FROM shop_reviews WHERE seller_id = ? AND is_approved = 1)
                WHERE id = ?")
                ->execute([$seller_id, $seller_id, $seller_id]);

            header("Location: order-detail.php?id=$order_id&msg=review_done"); exit();
        }
    }
    header("Location: order-detail.php?id=$order_id"); exit();
}

// Mark notifications as read
$pdo->prepare("UPDATE notifications SET is_read = 1 WHERE user_id = ? AND link LIKE ?")->execute([$user_id, "%id=$order_id%"]);

// Fetch Items
$stmt_items = $pdo->prepare("SELECT oi.*, p.name as product_name, p.images, p.seller_id FROM order_items oi LEFT JOIN products p ON oi.product_id = p.id WHERE oi.order_id = ?");
$stmt_items->execute([$order_id]);
$items = $stmt_items->fetchAll(PDO::FETCH_ASSOC);

// Fetch Shipping Logs
$stmt_logs = $pdo->prepare("SELECT * FROM order_shipping_logs WHERE order_id = ? ORDER BY created_at DESC");
$stmt_logs->execute([$order_id]);
$shipping_logs = $stmt_logs->fetchAll(PDO::FETCH_ASSOC);

// ★ NEW: Fetch existing review for this order
$stmt_rev = $pdo->prepare("SELECT * FROM shop_reviews WHERE order_id = ? AND buyer_id = ?");
$stmt_rev->execute([$order_id, $user_id]);
$existing_review = $stmt_rev->fetch(PDO::FETCH_ASSOC);

// ★ NEW: Get seller_id from first item (for review target)
$review_seller_id = 0;
if (!empty($items)) {
    foreach ($items as $it) {
        if (!empty($it['seller_id'])) { $review_seller_id = (int)$it['seller_id']; break; }
    }
}
// Fallback: get from orders table if exists
if (!$review_seller_id && !empty($order['seller_id'])) {
    $review_seller_id = (int)$order['seller_id'];
}

$page_title = "Order #" . $order['order_number'];
require_once 'includes/header.php';

function getThumb($json) {
    $arr = json_decode($json ?? '[]', true);
    return !empty($arr) ? $arr[0] : 'assets/images/no-image.png';
}
function getImg($path) {
    if (!$path) return '';
    return (strpos($path,'http')===0) ? $path : (defined('BASE_URL') ? BASE_URL.'/'.$path : $path);
}

$st = $order['status'];

// Timeline step calculator
$tlStep = 1;
if (in_array($st, ['pending_slip_check','paid','warehouse_received','qc_passed'])) $tlStep = 2;
if ($st == 'shipping')  $tlStep = 3;
if ($st == 'completed') $tlStep = 4;
if ($st == 'cancelled') $tlStep = -1;

$statusMap = [
    'pending_payment'    => ['label'=>'รอชำระเงิน',     'cls'=>'bg-orange-100 text-orange-600 border-orange-200', 'dot'=>'bg-orange-400'],
    'pending_slip_check' => ['label'=>'รอตรวจสลิป',     'cls'=>'bg-yellow-100 text-yellow-700 border-yellow-200', 'dot'=>'bg-yellow-400'],
    'paid'               => ['label'=>'ชำระแล้ว',       'cls'=>'bg-blue-100 text-blue-700 border-blue-200',       'dot'=>'bg-blue-400'],
    'warehouse_received' => ['label'=>'รับเข้าคลัง',    'cls'=>'bg-indigo-100 text-indigo-700 border-indigo-200', 'dot'=>'bg-indigo-400'],
    'qc_passed'          => ['label'=>'ผ่าน QC',         'cls'=>'bg-teal-100 text-teal-700 border-teal-200',       'dot'=>'bg-teal-400'],
    'shipping'           => ['label'=>'กำลังจัดส่ง',   'cls'=>'bg-purple-100 text-purple-700 border-purple-200', 'dot'=>'bg-purple-400'],
    'completed'          => ['label'=>'สำเร็จ',          'cls'=>'bg-green-100 text-green-700 border-green-200',    'dot'=>'bg-green-400'],
    'cancelled'          => ['label'=>'ยกเลิก',          'cls'=>'bg-red-100 text-red-600 border-red-200',          'dot'=>'bg-red-400'],
    'return_requested'   => ['label'=>'ขอคืนสินค้า',    'cls'=>'bg-red-100 text-red-600 border-red-200',          'dot'=>'bg-red-400'],
    'refunded'           => ['label'=>'คืนเงินแล้ว',    'cls'=>'bg-gray-100 text-gray-600 border-gray-200',       'dot'=>'bg-gray-400'],
];
$statusInfo = $statusMap[$st] ?? ['label'=>$st,'cls'=>'bg-gray-100 text-gray-600 border-gray-200','dot'=>'bg-gray-400'];
?>

<main class="w-full max-w-[1440px] mx-auto px-4 md:px-6 py-6 font-sans min-h-[80vh] bg-[#f8fafc]">

    <!-- Breadcrumb -->
    <nav class="flex items-center gap-2 text-sm text-gray-500 mb-6">
        <a href="orders.php" class="hover:text-[#e60000] transition-colors font-medium">ประวัติการสั่งซื้อ</a>
        <span class="material-symbols-outlined text-[14px]">chevron_right</span>
        <span class="text-gray-800 font-semibold">#<?= $order['order_number'] ?></span>
    </nav>

    <?php if(isset($_GET['msg']) && $_GET['msg']=='slip_uploaded'): ?>
    <div class="bg-green-50 border border-green-100 rounded-[20px] p-4 mb-5 flex items-center gap-3 animate-fade-in-up">
        <span class="material-symbols-outlined text-green-600">check_circle</span>
        <p class="text-sm text-green-700 font-bold">แนบสลิปสำเร็จ! แอดมินจะตรวจสอบยอดเงินภายใน 24 ชั่วโมง</p>
    </div>
    <?php endif; ?>

    <?php if(isset($_GET['msg']) && $_GET['msg']=='review_done'): ?>
    <div class="bg-amber-50 border border-amber-100 rounded-[20px] p-4 mb-5 flex items-center gap-3 animate-fade-in-up">
        <span class="material-symbols-outlined text-amber-500">star</span>
        <p class="text-sm text-amber-700 font-bold">ขอบคุณสำหรับรีวิว! ความคิดเห็นของคุณมีคุณค่ามากครับ ⭐</p>
    </div>
    <?php endif; ?>

    <div class="flex flex-col lg:flex-row gap-6">

        <aside class="hidden lg:block lg:w-1/4 flex-shrink-0">
            <?php require_once 'includes/user_sidebar.php'; ?>
        </aside>

        <div class="flex-1 lg:w-3/4 min-w-0 space-y-5">

            <!-- ===== Header Card ===== -->
            <div class="bg-white rounded-[24px] shadow-[0_4px_20px_rgba(0,0,0,0.03)] p-6 flex flex-col sm:flex-row justify-between items-start sm:items-center gap-4">
                <div>
                    <div class="flex items-center gap-3 flex-wrap">
                        <h1 class="text-2xl font-black text-gray-900 tracking-tight">
                            Order <span class="text-[#e60000]">#<?= $order['order_number'] ?></span>
                        </h1>
                        <span class="inline-flex items-center gap-1.5 px-3 py-1 rounded-full text-xs font-bold border <?= $statusInfo['cls'] ?> <?= $st=='pending_payment'?'animate-pulse':'' ?>">
                            <span class="w-1.5 h-1.5 rounded-full <?= $statusInfo['dot'] ?>"></span>
                            <?= $statusInfo['label'] ?>
                        </span>
                    </div>
                    <p class="text-xs text-gray-400 mt-2 flex items-center gap-1.5">
                        <span class="material-symbols-outlined text-sm">calendar_today</span>
                        สั่งซื้อเมื่อ <?= date('d/m/Y เวลา H:i', strtotime($order['created_at'])) ?>
                    </p>
                </div>
                <a href="invoice.php?id=<?= $order['id'] ?>" target="_blank" class="bg-white border border-gray-200 text-gray-600 hover:bg-gray-50 px-5 py-2.5 rounded-full font-bold text-sm transition-all flex items-center gap-2 shrink-0">
                    <span class="material-symbols-outlined text-base">receipt</span> ใบเสร็จ
                </a>
            </div>

            <!-- ===== Timeline (ถ้าไม่ใช่ cancelled) ===== -->
            <?php if($st !== 'cancelled'): ?>
            <div class="bg-white rounded-[24px] shadow-[0_4px_20px_rgba(0,0,0,0.03)] p-6 overflow-x-auto">
                <div class="relative flex items-center justify-between min-w-[440px]">
                    <div class="absolute left-0 top-[20px] w-full h-1 bg-gray-100 rounded-full z-0"></div>
                    <div class="absolute left-0 top-[20px] h-1 bg-[#e60000] rounded-full z-0 transition-all duration-1000"
                         style="width: <?= max(0, ($tlStep-1) / 3 * 100) ?>%"></div>
                    <?php
                    $tl = [
                        ['shopping_cart','สั่งซื้อ',   1],
                        ['payments',     'ชำระเงิน',   2],
                        ['local_shipping','จัดส่ง',    3],
                        ['task_alt',     'สำเร็จ',      4],
                    ];
                    foreach ($tl as [$ico,$label,$step]):
                        $done = $tlStep >= $step;
                    ?>
                    <div class="relative z-10 flex flex-col items-center gap-2 bg-white px-2">
                        <div class="w-10 h-10 rounded-full flex items-center justify-center border-2 transition-all duration-500
                            <?= $done ? 'bg-[#e60000] border-[#e60000] text-white shadow-xs ' : 'bg-white border-gray-200 text-gray-300' ?>">
                            <span class="material-symbols-outlined text-sm"><?= $ico ?></span>
                        </div>
                        <span class="text-xs font-bold whitespace-nowrap
                            <?= $done ? 'text-[#e60000]' : 'text-gray-300' ?>">
                            <?= $label ?>
                        </span>
                    </div>
                    <?php endforeach; ?>
                </div>
            </div>
            <?php endif; ?>

            <!-- ===== Main Grid ===== -->
            <div class="grid grid-cols-1 xl:grid-cols-3 gap-5">

                <!-- LEFT: Items + Review + Chat -->
                <div class="xl:col-span-2 space-y-5">

                    <!-- Product List -->
                    <div class="bg-white rounded-[24px] shadow-[0_4px_20px_rgba(0,0,0,0.03)] overflow-hidden">
                        <div class="px-6 py-4 border-b border-gray-50 flex items-center justify-between">
                            <h3 class="font-bold text-gray-900 flex items-center gap-2">
                                <span class="material-symbols-outlined text-red-600 text-xl">inventory_2</span>
                                รายการสินค้า
                            </h3>
                            <span class="bg-gray-100 text-gray-500 text-xs font-bold px-3 py-1 rounded-full"><?= count($items) ?> ชิ้น</span>
                        </div>
                        <div class="divide-y divide-gray-50">
                            <?php foreach($items as $item):
                                $thumb = getThumb($item['images']);
                                $imgUrl = getImg($thumb);
                            ?>
                            <div class="flex gap-4 p-5 hover:bg-gray-50/40 transition-colors">
                                <div class="w-20 h-20 rounded-xl bg-gray-50 border border-gray-100 overflow-hidden shrink-0">
                                    <img src="<?= $imgUrl ?>" class="w-full h-full object-cover" onerror="this.src='assets/images/no-image.png'">
                                </div>
                                <div class="flex-1 min-w-0 flex flex-col justify-between py-1">
                                    <p class="font-semibold text-gray-800 text-sm leading-relaxed line-clamp-2"><?= htmlspecialchars($item['product_name']) ?></p>
                                    <div class="flex justify-between items-end">
                                        <span class="text-xs text-gray-400 bg-gray-100 px-2.5 py-1 rounded-lg font-medium">จำนวน x<?= $item['quantity'] ?></span>
                                        <span class="font-bold text-gray-900">฿<?= number_format($item['price'] * $item['quantity']) ?></span>
                                    </div>
                                </div>
                            </div>
                            <?php endforeach; ?>
                        </div>
                        <!-- Summary -->
                        <div class="px-6 py-4 bg-gray-50/50 border-t border-gray-100 space-y-2">
                            <?php 
                            $product_price = $order['total_amount'] - ($order['shipping_cost'] ?? 0);
                            $shipping_cost = $order['shipping_cost'] ?? 0;
                            ?>
                            <div class="flex justify-between text-sm text-gray-500">
                                <span>ราคาสินค้า</span>
                                <span>฿<?= number_format($product_price, 2) ?></span>
                            </div>
                            <div class="flex justify-between text-sm items-center">
                                <span class="text-gray-500 flex items-center gap-1">
                                    ค่าจัดส่ง
                                </span>
                                <?php if($shipping_cost > 0): ?>
                                    <span class="text-orange-600 font-semibold">+฿<?= number_format($shipping_cost, 2) ?></span>
                                <?php else: ?>
                                    <span class="text-green-600 font-semibold flex items-center gap-1">
                                        ฟรีค่าส่ง
                                    </span>
                                <?php endif; ?>
                            </div>
                            <div class="flex justify-between font-black text-base pt-2 border-t border-gray-200">
                                <span class="text-gray-900">ยอดสุทธิ</span>
                                <span class="text-[#e60000]">฿<?= number_format($order['total_amount'], 2) ?></span>
                            </div>
                        </div>
                    </div>

                    <!-- ★ NEW: Review Section (แสดงเฉพาะ status = completed) -->
                    <?php if($st === 'completed'): ?>
                    <div class="bg-white rounded-[24px] shadow-[0_4px_20px_rgba(0,0,0,0.03)] overflow-hidden" id="review-section">
                        <div class="px-6 py-4 border-b border-gray-50 flex items-center gap-2">
                            <span class="material-symbols-outlined text-amber-400 text-xl">star</span>
                            <h3 class="font-bold text-gray-900">รีวิวการซื้อครั้งนี้</h3>
                            <?php if($existing_review): ?>
                            <span class="ml-auto bg-green-100 text-green-700 text-[10px] font-bold px-2.5 py-1 rounded-full flex items-center gap-1">
                                <span class="material-symbols-outlined text-sm">check_circle</span> รีวิวแล้ว
                            </span>
                            <?php endif; ?>
                        </div>

                        <?php if($existing_review): ?>
                        <!-- ★ Already Reviewed -->
                        <div class="p-6">
                            <div class="bg-amber-50 border border-amber-100 rounded-[18px] p-5">
                                <div class="flex items-center gap-3 mb-3">
                                    <div class="flex items-center gap-0.5">
                                        <?php for($s=1;$s<=5;$s++): ?>
                                        <span class="material-symbols-outlined text-lg <?= $s <= $existing_review['rating'] ? 'text-amber-400' : 'text-gray-200' ?>"
                                              style="font-variation-settings:'FILL' <?= $s <= $existing_review['rating'] ? 1 : 0 ?>">star</span>
                                        <?php endfor; ?>
                                    </div>
                                    <span class="text-sm font-black text-amber-600"><?= $existing_review['rating'] ?>.0</span>
                                    <span class="text-xs text-gray-400 ml-auto"><?= date('d/m/Y', strtotime($existing_review['created_at'])) ?></span>
                                </div>
                                <?php if(!empty($existing_review['comment'])): ?>
                                <p class="text-sm text-gray-700 leading-relaxed"><?= nl2br(htmlspecialchars($existing_review['comment'])) ?></p>
                                <?php else: ?>
                                <p class="text-sm text-gray-400 italic">ไม่ได้เขียนความคิดเห็น</p>
                                <?php endif; ?>
                                <?php
                                $rev_imgs = json_decode($existing_review['review_images'] ?? '[]', true);
                                if(!empty($rev_imgs)):
                                ?>
                                <div class="flex gap-2 mt-3 flex-wrap">
                                    <?php foreach($rev_imgs as $ri): ?>
                                    <a href="<?= getImg($ri) ?>" target="_blank"
                                       class="w-16 h-16 rounded-xl overflow-hidden border border-amber-200 block hover:opacity-80 transition-opacity">
                                        <img src="<?= getImg($ri) ?>" class="w-full h-full object-cover">
                                    </a>
                                    <?php endforeach; ?>
                                </div>
                                <?php endif; ?>
                            </div>
                        </div>

                        <?php else: ?>
                        <!-- ★ Review Form -->
                        <div class="p-6">
                            <p class="text-sm text-gray-500 mb-5">แชร์ประสบการณ์การซื้อครั้งนี้ให้ผู้ซื้อท่านอื่นทราบ 😊</p>
                            <form method="POST" enctype="multipart/form-data" id="review-form">
                                <input type="hidden" name="action" value="submit_review">
                                <input type="hidden" name="seller_id" value="<?= $review_seller_id ?>">

                                <!-- Star Rating Widget -->
                                <div class="mb-5">
                                    <p class="text-xs text-gray-500 font-bold uppercase tracking-wider mb-3">คะแนนความพึงพอใจ</p>
                                    <div class="flex items-center gap-1" id="star-widget">
                                        <?php for($s=1;$s<=5;$s++): ?>
                                        <button type="button" data-star="<?= $s ?>"
                                                class="star-btn w-11 h-11 flex items-center justify-center rounded-full hover:bg-amber-50 transition-all active:scale-90"
                                                onclick="setRating(<?= $s ?>)">
                                            <span class="material-symbols-outlined text-3xl text-gray-200 transition-all star-icon"
                                                  style="font-variation-settings:'FILL' 0">star</span>
                                        </button>
                                        <?php endfor; ?>
                                        <input type="hidden" name="rating" id="rating-input" value="5">
                                        <span class="ml-3 text-sm font-black text-gray-400" id="rating-label">เลือกคะแนน</span>
                                    </div>
                                </div>

                                <!-- Comment -->
                                <div class="mb-5">
                                    <p class="text-xs text-gray-500 font-bold uppercase tracking-wider mb-2">ความคิดเห็น (ไม่บังคับ)</p>
                                    <textarea name="comment" rows="3"
                                              placeholder="เล่าประสบการณ์การซื้อ... สินค้าตรงตามที่โฆษณา? การบริการดีไหม?"
                                              class="w-full bg-gray-100 border-none rounded-[18px] px-5 py-4 text-sm focus:ring-2 focus:ring-[#e60000] focus:bg-white transition-all resize-none placeholder-gray-400"></textarea>
                                </div>

                                <!-- Image Upload -->
                                <div class="mb-6">
                                    <p class="text-xs text-gray-500 font-bold uppercase tracking-wider mb-2">แนบรูปประกอบ (ไม่บังคับ)</p>
                                    <label class="cursor-pointer block" id="review-img-label">
                                        <div class="border-2 border-dashed border-gray-200 rounded-[18px] p-5 flex flex-col items-center justify-center gap-2 hover:border-amber-300 hover:bg-amber-50/30 transition-all group" id="review-img-zone">
                                            <span class="material-symbols-outlined text-2xl text-gray-300 group-hover:text-amber-400 transition-colors">add_photo_alternate</span>
                                            <p class="text-xs text-gray-400 font-medium" id="review-img-text">คลิกเพื่ออัปโหลดรูป (JPG, PNG ไม่เกิน 5MB)</p>
                                        </div>
                                        <input type="file" name="review_image" accept="image/*" class="hidden"
                                               onchange="previewReviewImg(this)">
                                    </label>
                                    <div id="review-img-preview" class="hidden mt-3">
                                        <div class="relative inline-block">
                                            <img id="review-preview-img" src="" class="w-24 h-24 object-cover rounded-xl border border-gray-200">
                                            <button type="button" onclick="clearReviewImg()"
                                                    class="absolute -top-2 -right-2 w-6 h-6 bg-gray-900 text-white rounded-full flex items-center justify-center hover:bg-red-600 transition-colors">
                                                <span class="material-symbols-outlined text-sm">close</span>
                                            </button>
                                        </div>
                                    </div>
                                </div>

                                <!-- Submit -->
                                <button type="submit" id="review-submit-btn"
                                        class="w-full bg-[#e60000] hover:bg-red-700 text-white font-bold py-3.5 rounded-full shadow-lg shadow-red-500/20 transition-all transform hover:-translate-y-0.5 text-sm flex items-center justify-center gap-2">
                                    <span class="material-symbols-outlined text-lg">star</span>
                                    ส่งรีวิว
                                </button>
                            </form>
                        </div>
                        <?php endif; ?>
                    </div>
                    <?php endif; ?>

                    <!-- Tracking / Shipping Logs -->
                    <?php if(!empty($order['tracking_number']) || !empty($shipping_logs)): ?>
                    <div class="bg-white rounded-[24px] shadow-[0_4px_20px_rgba(0,0,0,0.03)] overflow-hidden">
                        <div class="px-6 py-4 border-b border-gray-50">
                            <h3 class="font-bold text-gray-900 flex items-center gap-2">
                                <span class="material-symbols-outlined text-purple-500 text-xl">local_shipping</span>
                                ข้อมูลการจัดส่ง
                            </h3>
                        </div>

                        <?php if($order['tracking_number']): ?>
                        <!-- Tracking Card -->
                        <div class="p-6 border-b border-gray-50">
                            <div class="bg-purple-50 border border-purple-100 rounded-[18px] p-5">
                                <div class="flex items-start gap-4">
                                    <div class="w-11 h-11 bg-purple-100 rounded-xl flex items-center justify-center shrink-0">
                                        <span class="material-symbols-outlined text-purple-600 text-xl">package_2</span>
                                    </div>
                                    <div class="flex-1 min-w-0">
                                        <div class="flex items-center gap-2 mb-1">
                                            <p class="text-xs text-purple-500 font-bold uppercase tracking-wider">เลขพัสดุ</p>
                                            <?php if($order['shipping_provider']): ?>
                                            <span class="bg-purple-100 text-purple-700 text-[10px] font-bold px-2 py-0.5 rounded-full"><?= htmlspecialchars($order['shipping_provider']) ?></span>
                                            <?php endif; ?>
                                        </div>
                                        <p class="font-black text-gray-900 text-xl tracking-widest font-mono" id="tracking-num">
                                            <?= htmlspecialchars($order['tracking_number']) ?>
                                        </p>
                                    </div>
                                    <button onclick="copyTracking()" class="w-10 h-10 bg-white border border-purple-200 rounded-xl flex items-center justify-center hover:bg-purple-50 transition-colors shrink-0" title="คัดลอก">
                                        <span class="material-symbols-outlined text-purple-500 text-lg">content_copy</span>
                                    </button>
                                </div>
                                <div class="mt-4 pt-4 border-t border-purple-100 flex flex-col sm:flex-row gap-3">
                                    <?php
                                    $provider = strtolower($order['shipping_provider'] ?? '');
                                    $trackLinks = [
                                        'kerry'   => 'https://th.kerryexpress.com/th/track/?track=',
                                        'flash'   => 'https://www.flashexpress.co.th/tracking/?se=',
                                        'thaipost'=> 'https://track.thailandpost.co.th/?trackNumber=',
                                        'j&t'     => 'https://www.jtexpressth.com/track-order?waybill_id=',
                                        'scg'     => 'https://www.scgexpress.co.th/tracking?tracking=',
                                        'ninja'   => 'https://www.ninjavan.co/th-th/tracking?id=',
                                        'dhl'     => 'https://www.dhl.com/th-th/home/tracking.html',
                                    ];
                                    $trackUrl = null;
                                    foreach($trackLinks as $key=>$url) {
                                        if(strpos($provider,$key) !== false) { $trackUrl = $url . urlencode($order['tracking_number']); break; }
                                    }
                                    ?>
                                    <?php if($trackUrl): ?>
                                    <a href="<?= $trackUrl ?>" target="_blank"
                                       class="flex-1 bg-purple-600 hover:bg-purple-700 text-white font-bold py-2.5 rounded-full text-sm transition-all flex items-center justify-center gap-2 shadow-lg shadow-purple-500/20">
                                        <span class="material-symbols-outlined text-base">open_in_new</span>
                                        ติดตามพัสดุ (<?= htmlspecialchars($order['shipping_provider']) ?>)
                                    </a>
                                    <?php endif; ?>
                                    <button onclick="copyTracking()"
                                            class="flex-1 bg-white border border-purple-200 text-purple-700 font-bold py-2.5 rounded-full text-sm hover:bg-purple-50 transition-all flex items-center justify-center gap-2">
                                        <span class="material-symbols-outlined text-base">content_copy</span>
                                        คัดลอกเลขพัสดุ
                                    </button>
                                </div>
                            </div>
                        </div>
                        <?php endif; ?>

                        <!-- Shipping Timeline Logs -->
                        <?php if(!empty($shipping_logs)): ?>
                        <div class="p-6">
                            <p class="text-xs text-gray-400 font-bold uppercase tracking-wider mb-5">สถานะการจัดส่ง</p>
                            <div class="relative pl-5 border-l-2 border-dashed border-gray-100 space-y-6 ml-1">
                                <?php foreach($shipping_logs as $idx=>$log): ?>
                                <div class="relative pl-5 group">
                                    <div class="absolute -left-[25px] top-1 w-4 h-4 rounded-full border-2 border-white shadow-md transition-transform group-hover:scale-110
                                        <?= $idx===0 ? 'bg-purple-500' : 'bg-gray-300' ?>">
                                    </div>
                                    <div class="flex items-start justify-between gap-4">
                                        <div>
                                            <p class="font-bold text-gray-800 text-sm"><?= htmlspecialchars($log['status_title']) ?></p>
                                            <?php if($log['description']): ?>
                                            <p class="text-xs text-gray-500 mt-0.5"><?= htmlspecialchars($log['description']) ?></p>
                                            <?php endif; ?>
                                            <?php if($log['location']): ?>
                                            <p class="text-xs text-gray-400 mt-1 flex items-center gap-1">
                                                <span class="material-symbols-outlined text-[12px]">location_on</span>
                                                <?= htmlspecialchars($log['location']) ?>
                                            </p>
                                            <?php endif; ?>
                                        </div>
                                        <span class="text-[10px] text-gray-400 whitespace-nowrap shrink-0 mt-0.5">
                                            <?= date('d/m H:i', strtotime($log['created_at'])) ?>
                                        </span>
                                    </div>
                                </div>
                                <?php endforeach; ?>
                            </div>
                        </div>
                        <?php endif; ?>
                    </div>
                    <?php endif; ?>

                    <!-- Chat Box -->
                    <div class="bg-white rounded-[24px] shadow-[0_4px_20px_rgba(0,0,0,0.03)] flex flex-col overflow-hidden" id="chat-box" style="height:500px">
                        <div class="flex items-center justify-between px-6 py-4 border-b border-gray-50 shrink-0">
                            <h3 class="font-bold text-gray-900 flex items-center gap-2">
                                <span class="material-symbols-outlined text-[#e60000] text-xl">forum</span>
                                สอบถาม / แจ้งปัญหา
                            </h3>
                            <span class="text-[10px] bg-green-100 text-green-700 px-2.5 py-1 rounded-full font-bold flex items-center gap-1">
                                <span class="w-1.5 h-1.5 bg-green-500 rounded-full animate-pulse"></span> Online
                            </span>
                        </div>
                        <div id="messages-container" class="flex-1 overflow-y-auto p-5 space-y-3 scroll-smooth bg-gray-50/30">
                            <div class="h-full flex flex-col items-center justify-center text-gray-300">
                                <span class="material-symbols-outlined text-4xl mb-2 animate-spin">sync</span>
                            </div>
                        </div>
                        <div class="p-4 border-t border-gray-100 bg-white shrink-0">
                            <form id="chat-form" class="relative flex items-center gap-2">
                                <input type="hidden" name="action" value="send_message">
                                <input type="hidden" name="ajax"   value="1">
                                <input type="text" id="chat-input" name="message"
                                       placeholder="พิมพ์ข้อความ..."
                                       class="w-full bg-gray-100 border-none rounded-full pl-5 pr-14 py-3.5 text-sm focus:ring-2 focus:ring-[#e60000] focus:bg-white transition-all"
                                       required autocomplete="off">
                                <button type="submit"
                                        class="absolute right-1.5 w-10 h-10 bg-[#e60000] text-white rounded-full flex items-center justify-center hover:bg-red-700 shadow-md transition-all hover:scale-105 active:scale-95">
                                    <span class="material-symbols-outlined text-xl ml-0.5">send</span>
                                </button>
                            </form>
                        </div>
                    </div>

                </div>

                <!-- RIGHT: Sidebar -->
                <div class="space-y-5">

                    <!-- Payment Section -->
                    <div class="bg-white rounded-[24px] shadow-[0_4px_20px_rgba(0,0,0,0.03)] overflow-hidden">
                        <div class="px-6 py-4 border-b border-gray-50 flex items-center gap-2">
                            <span class="material-symbols-outlined text-red-600 text-xl">payments</span>
                            <h3 class="font-bold text-gray-900">การชำระเงิน</h3>
                        </div>
                        <div class="p-6">

                            <?php if($st == 'pending_payment'): ?>
                            <!-- รอชำระ -->
                            <div class="text-center mb-5">
                                <p class="text-[10px] text-gray-400 uppercase font-bold tracking-widest mb-1">ยอดที่ต้องชำระ</p>
                                <p class="text-4xl font-black text-[#e60000] tracking-tight">฿<?= number_format($order['total_amount'], 2) ?></p>
                                <?php if(($order['shipping_cost'] ?? 0) > 0): ?>
                                <p class="text-xs text-gray-500 mt-1">
                                    (รวมค่าจัดส่ง ฿<?= number_format($order['shipping_cost'], 2) ?>)
                                </p>
                                <?php endif; ?>
                            </div>

                            <!-- Banks -->
                            <div class=" mb-5    ">
                                <?php foreach($banks as $b): ?>
                                <div class="border-t border-gray-200 pt-3   transition-all">
                                    
                                    <!-- Bank Info (คลิกเพื่อคัดลอก) -->
                                    <div onclick="navigator.clipboard.writeText('<?= $b['account_number'] ?>'); showCopiedToast();"
                                         class="flex items-center gap-3 cursor-pointer hover:bg-blue-50/30 -m-3 p-3 rounded-t-xl transition-all group select-none">
                                        <div class="w-10 h-10 rounded-xl bg-white flex items-center justify-center border border-gray-100 overflow-hidden shrink-0">
                                            <?php if($b['logo']): ?>
                                            <img src="<?= htmlspecialchars($b['logo']) ?>" class="w-full h-full object-cover">
                                            <?php else: ?>
                                            <span class="material-symbols-outlined text-gray-400 text-lg">account_balance</span>
                                            <?php endif; ?>
                                        </div>
                                        <div class="flex-1 min-w-0">
                                            <p class="text-xs text-gray-500 font-medium truncate"><?= htmlspecialchars($b['bank_name']) ?></p>
                                            <p class="font-mono font-black text-gray-700 tracking-wider text-base"><?= htmlspecialchars($b['account_number']) ?></p>
                                            <p class="text-[10px] text-gray-400 truncate"><?= htmlspecialchars($b['account_name']) ?></p>
                                        </div>
                                        <span class="material-symbols-outlined text-gray-300 group-hover:text-blue-500 text-lg transition-colors">content_copy</span>
                                    </div>

                                    <!-- QR Code Section (ถ้ามี) -->
                                    <?php if(!empty($b['qr_code'])): ?>
                                    <div class="border-t border-gray-200 mt-3 pt-3 flex items-center gap-3">
                                        <!-- QR Thumbnail -->
                                        <!-- QR Button -->
                                        <div class="flex-1 pt-2">
                                            <button onclick="event.stopPropagation(); showQRModal('<?= htmlspecialchars($b['qr_code']) ?>', '<?= htmlspecialchars(addslashes($b['bank_name'])) ?>', '<?= htmlspecialchars(addslashes($b['account_number'])) ?>');"
                                                    class="w-full bg-gradient-to-r from-green-500 to-emerald-500 hover:from-green-600 hover:to-emerald-600 text-white font-bold py-2 px-3 rounded-full transition-all transform hover:scale-[1.02] shadow-md shadow-green-500/20 flex items-center justify-center gap-2 text-xs">
                                                <span class="material-symbols-outlined text-base">qr_code_scanner</span>
                                                <span>สแกน QR</span>
                                            </button>
                                        </div>
                                    </div>
                                    <?php endif; ?>

                                </div>
                                <?php endforeach; ?>
                            </div>

                            <!-- Upload Slip -->
                            <form method="POST" enctype="multipart/form-data">
                                <input type="hidden" name="action" value="upload_slip">
                                <label class="cursor-pointer group block">
                                    <div class="w-full bg-[#e60000] group-hover:bg-red-700 text-white font-bold py-2 rounded-full   transition-all transform group-hover:-translate-y-0.5 text-xs flex justify-center items-center gap-2" style="    height: 40px;">
                                        <span class="material-symbols-outlined text-lg">upload_file</span>
                                        <span id="upload-text">แนบสลิปโอนเงิน</span>
                                    </div>
                                    <input type="file" name="slip" accept="image/*,.pdf" class="hidden"
                                           onchange="document.getElementById('upload-text').innerText = '📎 ' + this.files[0].name; this.form.submit();">
                                </label>
                            </form>

                            <?php elseif(in_array($st, ['pending_slip_check','paid']) || !empty($order['slip_image'])): ?>
                            <!-- Slip แนบแล้ว -->
                            <div class="text-center mb-4">
                                <?php if($st == 'paid'): ?>
                                <span class="inline-flex items-center gap-1.5 bg-green-100 text-green-700 px-4 py-1.5 rounded-full text-xs font-bold">
                                    <span class="material-symbols-outlined text-sm">verified</span> ตรวจสอบยอดแล้ว
                                </span>
                                <?php else: ?>
                                <span class="inline-flex items-center gap-1.5 bg-blue-100 text-blue-700 px-4 py-1.5 rounded-full text-xs font-bold animate-pulse">
                                    <span class="material-symbols-outlined text-sm">hourglass_top</span> รอแอดมินตรวจสอบ
                                </span>
                                <?php endif; ?>
                            </div>
                            <?php if($order['slip_image']): ?>
                            <p class="text-[10px] text-gray-400 uppercase font-bold tracking-wider mb-2 text-center">หลักฐานการโอนเงิน</p>
                            <a href="<?= getImg($order['slip_image']) ?>" target="_blank"
                               class="block rounded-xl overflow-hidden border border-gray-200 hover:opacity-90 transition-opacity relative group">
                                <img src="<?= getImg($order['slip_image']) ?>" class="w-full h-auto">
                                <div class="absolute inset-0 bg-black/40 opacity-0 group-hover:opacity-100 flex items-center justify-center transition-opacity">
                                    <span class="text-white font-bold text-xs flex items-center gap-1">
                                        <span class="material-symbols-outlined text-sm">zoom_in</span> ดูรูปเต็ม
                                    </span>
                                </div>
                            </a>
                            <?php endif; ?>

                            <?php else: ?>
                            <p class="text-center text-gray-400 text-sm py-4">ไม่มีข้อมูลการชำระเงิน</p>
                            <?php endif; ?>
                        </div>
                    </div>

                    <!-- Shipping Address -->
                    <div class="bg-white rounded-[24px] shadow-[0_4px_20px_rgba(0,0,0,0.03)] p-6">
                        <h3 class="font-bold text-gray-900 mb-4 flex items-center gap-2">
                            <span class="material-symbols-outlined text-gray-400">location_on</span> ที่อยู่จัดส่ง
                        </h3>
                        <div class="bg-gray-50 rounded-[20px] p-4 space-y-3">
                            <p class="font-bold text-gray-900"><?= htmlspecialchars($order['shipping_name']) ?></p>
                            <a href="tel:<?= preg_replace('/[^0-9+]/','',$order['shipping_phone']) ?>"
                               class="text-sm text-gray-600 flex items-center gap-2 hover:text-[#e60000] transition-colors group">
                                <span class="material-symbols-outlined text-gray-400 text-base shrink-0 group-hover:text-[#e60000] transition-colors">call</span>
                                <?= htmlspecialchars($order['shipping_phone']) ?>
                            </a>
                            <?php
                            $hasStructured = !empty($order['shipping_province']) || !empty($order['shipping_district']);
                            ?>
                            <?php if($hasStructured): ?>
                            <div class="text-sm text-gray-600 flex items-start gap-2">
                                <span class="material-symbols-outlined text-gray-400 text-base shrink-0 mt-0.5">home</span>
                                <div class="leading-relaxed">
                                    <?php if(!empty($order['shipping_house_no'])): ?>
                                    <p><?= htmlspecialchars($order['shipping_house_no']) ?></p>
                                    <?php endif; ?>
                                    <p class="text-xs text-gray-400 flex flex-wrap gap-x-2 mt-0.5">
                                        <?php if(!empty($order['shipping_subdistrict'])): ?>
                                        <span>ต.<?= htmlspecialchars($order['shipping_subdistrict']) ?></span>
                                        <?php endif; ?>
                                        <?php if(!empty($order['shipping_district'])): ?>
                                        <span>อ.<?= htmlspecialchars($order['shipping_district']) ?></span>
                                        <?php endif; ?>
                                        <?php if(!empty($order['shipping_province'])): ?>
                                        <span>จ.<?= htmlspecialchars($order['shipping_province']) ?></span>
                                        <?php endif; ?>
                                        <?php if(!empty($order['shipping_zipcode'])): ?>
                                        <span class="font-mono font-bold text-gray-600"><?= htmlspecialchars($order['shipping_zipcode']) ?></span>
                                        <?php endif; ?>
                                    </p>
                                </div>
                            </div>
                            <?php else: ?>
                            <p class="text-sm text-gray-600 flex items-start gap-2">
                                <span class="material-symbols-outlined text-gray-400 text-base shrink-0 mt-0.5">home</span>
                                <span class="leading-relaxed"><?= nl2br(htmlspecialchars($order['shipping_address'])) ?></span>
                            </p>
                            <?php endif; ?>
                        </div>
                    </div>

                </div>
            </div>

        </div>
    </div>
</main>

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
                    class="bg-red-600   text-white font-bold py-3 px-4 rounded-full transition-all flex items-center justify-center gap-2 text-sm shadow-lg shadow-green-500/20">
                <span class="material-symbols-outlined text-[18px]">check_circle</span>
                <span>เข้าใจแล้ว</span>
            </button>
        </div>

    </div>
</div>

<!-- Toast -->
<div id="toast" class="fixed bottom-8 left-1/2 -translate-x-1/2 bg-gray-900 text-white px-6 py-3 rounded-full shadow-2xl z-50 hidden items-center gap-2 text-sm font-bold">
    <span class="material-symbols-outlined text-green-400">check_circle</span>
    <span id="toast-text">คัดลอกสำเร็จ</span>
</div>

<script>
// ========================================
// Toast Notification
// ========================================
function showCopiedToast(text = 'คัดลอกเลขบัญชีแล้ว') {
    const toast = document.getElementById('toast');
    document.getElementById('toast-text').textContent = text;
    toast.classList.remove('hidden');
    toast.classList.add('flex');
    clearTimeout(window._toastTimer);
    window._toastTimer = setTimeout(() => { toast.classList.add('hidden'); toast.classList.remove('flex'); }, 2500);
}

function copyTracking() {
    const num = document.getElementById('tracking-num')?.textContent?.trim();
    if (num) {
        navigator.clipboard.writeText(num).then(() => showCopiedToast('คัดลอกเลขพัสดุแล้ว: ' + num));
    }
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

// ==========================================
//  ★ NEW: Star Rating Widget
// ==========================================
const ratingLabels = { 1:'แย่มาก 😞', 2:'พอใช้ได้ 😐', 3:'ปานกลาง 🙂', 4:'ดีมาก 😊', 5:'ยอดเยี่ยม! 🤩' };

function setRating(val) {
    const ratingInput = document.getElementById('rating-input');
    if (!ratingInput) return; // ถ้าไม่มี element ให้หยุด
    
    ratingInput.value = val;
    document.querySelectorAll('.star-btn').forEach((btn, idx) => {
        const icon = btn.querySelector('.star-icon');
        if (!icon) return;
        
        if (idx < val) {
            icon.style.fontVariationSettings = "'FILL' 1";
            icon.classList.remove('text-gray-200');
            icon.classList.add('text-amber-400');
            btn.classList.add('scale-110');
        } else {
            icon.style.fontVariationSettings = "'FILL' 0";
            icon.classList.add('text-gray-200');
            icon.classList.remove('text-amber-400');
            btn.classList.remove('scale-110');
        }
    });
    const lbl = document.getElementById('rating-label');
    if (lbl) {
        lbl.textContent = ratingLabels[val] || '';
        lbl.classList.remove('text-gray-400');
        lbl.classList.add('text-amber-500');
    }
}

// Init Star Rating (เฉพาะเมื่อมี element)
document.addEventListener('DOMContentLoaded', function() {
    const starButtons = document.querySelectorAll('.star-btn');
    const ratingInput = document.getElementById('rating-input');
    
    if (starButtons.length === 0 || !ratingInput) return; // ไม่มี review form
    
    // Hover preview effect
    starButtons.forEach((btn) => {
        btn.addEventListener('mouseenter', function () {
            const hoverVal = parseInt(this.dataset.star);
            document.querySelectorAll('.star-btn').forEach((b, idx) => {
                const icon = b.querySelector('.star-icon');
                if (icon && idx < hoverVal) {
                    icon.style.fontVariationSettings = "'FILL' 1";
                    icon.classList.remove('text-gray-200');
                    icon.classList.add('text-amber-300');
                }
            });
        });
        btn.addEventListener('mouseleave', function () {
            const current = parseInt(ratingInput?.value || 0);
            setRating(current);
            if (!current) {
                document.querySelectorAll('.star-btn .star-icon').forEach(icon => {
                    icon.style.fontVariationSettings = "'FILL' 0";
                    icon.classList.add('text-gray-200');
                    icon.classList.remove('text-amber-400','text-amber-300');
                });
            }
        });
    });
    
    // Init default = 5 stars selected
    setRating(5);
});

// Review image preview
function previewReviewImg(input) {
    if (input.files && input.files[0]) {
        const reader = new FileReader();
        reader.onload = e => {
            document.getElementById('review-preview-img').src = e.target.result;
            document.getElementById('review-img-preview').classList.remove('hidden');
            document.getElementById('review-img-zone').classList.add('hidden');
        };
        reader.readAsDataURL(input.files[0]);
    }
}
function clearReviewImg() {
    document.querySelector('input[name="review_image"]').value = '';
    document.getElementById('review-img-preview').classList.add('hidden');
    document.getElementById('review-img-zone').classList.remove('hidden');
}

// Review form submit loading state
const reviewForm = document.getElementById('review-form');
if (reviewForm) {
    reviewForm.addEventListener('submit', function () {
        const btn = document.getElementById('review-submit-btn');
        btn.disabled = true;
        btn.innerHTML = '<span class="material-symbols-outlined text-lg animate-spin">sync</span> กำลังส่ง...';
    });
}

// ==========================================
//  Chat System
// ==========================================
document.addEventListener('DOMContentLoaded', function () {
    const form = document.getElementById('chat-form');
    const input = document.getElementById('chat-input');
    const container = document.getElementById('messages-container');
    const orderId = <?= (int)$order_id ?>;
    
    // เช็คว่ามี element ครบไหม
    if (!form || !input || !container) {
        console.log('Chat system: elements not found');
        return; // ถ้าไม่มี element ให้หยุดทำงาน
    }
    
    let lastHtml = '';

    function scrollToBottom() { container.scrollTop = container.scrollHeight; }

    function loadMessages() {
        fetch(`order-detail.php?id=${orderId}&action=get_messages`)
            .then(r => r.json())
            .then(data => {
                if (!data.success) return;
                if (data.data.length === 0) {
                    const empty = `<div class="h-full flex flex-col items-center justify-center text-gray-300 py-10">
                        <span class="material-symbols-outlined text-5xl mb-3">chat_bubble_outline</span>
                        <p class="text-sm">พิมพ์ข้อความเพื่อสอบถามแอดมิน</p></div>`;
                    if (lastHtml !== 'empty') { container.innerHTML = empty; lastHtml = 'empty'; }
                    return;
                }
                let html = '';
                data.data.forEach(msg => {
                    const align = msg.is_me ? 'justify-end' : 'justify-start';
                    const bubble = msg.is_me
                        ? 'bg-[#e60000] text-white rounded-2xl rounded-tr-sm'
                        : 'bg-white border border-gray-200 text-gray-800 rounded-2xl rounded-tl-sm shadow-sm';
                    html += `<div class="flex w-full ${align}">
                        <div class="max-w-[82%] flex flex-col ${msg.is_me?'items-end':'items-start'}">
                            <div class="px-4 py-2.5 text-sm ${bubble}">${msg.message}</div>
                            <span class="text-[10px] text-gray-400 mt-1 px-1">${msg.time}</span>
                        </div></div>`;
                });
                if (html !== lastHtml) { container.innerHTML = html; lastHtml = html; scrollToBottom(); }
            })
            .catch(err => console.error('Chat load error:', err));
    }

    form.addEventListener('submit', function (e) {
        e.preventDefault();
        if (!input.value.trim()) return;
        const fd = new FormData(form);
        input.disabled = true;
        fetch(`order-detail.php?id=${orderId}`, { method: 'POST', body: fd })
            .then(r => r.json())
            .then(d => { if (d.success) { input.value = ''; lastHtml = ''; loadMessages(); }})
            .catch(err => console.error('Chat send error:', err))
            .finally(() => { input.disabled = false; input.focus(); });
    });

    loadMessages();
    setInterval(loadMessages, 3000);
});
</script>

<style>
/* Scrollbar Styling */
.scrollbar-thin::-webkit-scrollbar { width: 6px; }
.scrollbar-thin::-webkit-scrollbar-track { background: #f1f5f9; border-radius: 10px; }
.scrollbar-thin::-webkit-scrollbar-thumb { background: #cbd5e1; border-radius: 10px; }
.scrollbar-thin::-webkit-scrollbar-thumb:hover { background: #94a3b8; }

/* Animations */
@keyframes fadeInUp { from { opacity:0; transform:translateY(8px); } to { opacity:1; transform:translateY(0); } }
.animate-fade-in-up { animation: fadeInUp .3s ease-out forwards; }

/* Modal Animation */
#qrModalContent {
    transition: all 0.2s cubic-bezier(0.4, 0, 0.2, 1);
}
</style>

<?php require_once 'includes/footer.php'; ?>