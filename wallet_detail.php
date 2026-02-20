<?php
// path/filename: GPFF/wallet_detail.php
session_start();
require_once 'config/config.php';
require_once 'config/database.php';
require_once 'includes/functions.php';

if (!isset($_SESSION['user_id'])) { header("Location: login.php"); exit(); }
$user_id = $_SESSION['user_id'];
$date = $_GET['date'] ?? '';
if (!$date) { header("Location: wallet.php"); exit(); }

$sql = "SELECT oi.*, o.order_number, p.name as product_name, p.images FROM order_items oi JOIN orders o ON oi.order_id=o.id LEFT JOIN products p ON oi.product_id=p.id WHERE oi.seller_id=? AND oi.payout_status='paid' AND oi.payout_date=?";
$stmt = $pdo->prepare($sql);
$stmt->execute([$user_id, $date]);
$items = $stmt->fetchAll(PDO::FETCH_ASSOC);
if(empty($items)) { echo "Not found"; exit; }

$total = 0; foreach($items as $i) $total += $i['seller_earning'];
$page_title = "รายละเอียดการโอนเงิน";
require_once 'includes/header.php';
function getThumb($j){ $a=json_decode($j??'[]',true); return $a[0]??'assets/images/no-image.png'; }
?>
<main class="w-full max-w-[1440px] mx-auto px-4 md:px-6 py-6 font-sans min-h-[80vh]">
    <nav class="flex items-center gap-2 text-sm text-gray-500 mb-6">
        <a href="wallet.php">กระเป๋าเงิน</a><span class="material-symbols-outlined text-[16px]">chevron_right</span><span>รายละเอียด</span>
    </nav>
    <div class="flex flex-col lg:flex-row gap-6">
        <aside class="hidden lg:block lg:w-1/4 flex-shrink-0"><?php require_once 'includes/user_sidebar.php'; ?></aside>
        <div class="flex-1 lg:w-3/4 min-w-0 space-y-6">
            <div class="bg-emerald-600 rounded-[32px] p-8 text-white flex justify-between items-center shadow-lg relative overflow-hidden">
                <div class="relative z-10">
                    <p class="text-emerald-100 text-xs font-bold uppercase tracking-wider mb-1">ยอดเงินเข้าบัญชี</p>
                    <h1 class="text-4xl font-black">฿<?php echo number_format($total, 2); ?></h1>
                    <p class="mt-2 text-emerald-100 text-xs flex items-center gap-2"><span class="material-symbols-outlined text-sm">event</span> <?php echo date('d M Y H:i', strtotime($date)); ?></p>
                </div>
            </div>
            <div class="bg-white rounded-[24px] border border-gray-100 p-8 shadow-sm">
                <h3 class="font-bold text-gray-900 mb-6">รายการในรอบโอนนี้</h3>
                <div class="overflow-x-auto">
                    <table class="w-full text-left min-w-[600px]">
                        <thead class="bg-gray-50 text-xs text-gray-400 uppercase font-bold">
                            <tr><th class="p-4 pl-6 rounded-l-xl">สินค้า</th><th class="p-4 text-center">ราคาขาย</th><th class="p-4 text-center">GP</th><th class="p-4 text-right pr-6 rounded-r-xl">ยอดสุทธิ</th></tr>
                        </thead>
                        <tbody class="divide-y divide-gray-50 text-sm">
                            <?php foreach($items as $i): ?>
                            <tr>
                                <td class="p-4 pl-6">
                                    <div class="flex items-center gap-3">
                                        <img src="<?php echo getThumb($i['images']); ?>" class="w-10 h-10 rounded-lg object-cover bg-gray-100" onerror="this.src='assets/images/no-image.png'">
                                        <div><p class="font-bold text-gray-800 line-clamp-1"><?php echo htmlspecialchars($i['product_name']); ?></p><p class="text-xs text-gray-400">#<?php echo $i['order_number']; ?></p></div>
                                    </div>
                                </td>
                                <td class="p-4 text-center text-gray-500">฿<?php echo number_format($i['price']*$i['quantity']); ?></td>
                                <td class="p-4 text-center text-red-400">-฿<?php echo number_format($i['commission_fee']); ?></td>
                                <td class="p-4 text-right pr-6 font-bold text-emerald-600">+฿<?php echo number_format($i['seller_earning']); ?></td>
                            </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
            </div>
        </div>
    </div>
</main>
<?php require_once 'includes/footer.php'; ?>