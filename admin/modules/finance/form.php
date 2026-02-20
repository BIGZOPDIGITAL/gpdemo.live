<?php
// GP.Parts Admin - finance/form.php
session_start();
require_once '../../../config/database.php';
require_once '../../includes/header.php';

// Check Auth
if (!isset($_SESSION['admin_id'])) { header("Location: ../../login.php"); exit(); }

$seller_id = $_GET['seller_id'] ?? 0;

if (!$seller_id) {
    echo "<script>window.location='index.php';</script>";
    exit();
}

// 1. Fetch Seller Info
$sql_seller = "SELECT u.*, 
               (SELECT COUNT(id) FROM order_items WHERE seller_id = u.id AND payout_status = 'pending' AND order_id IN (SELECT id FROM orders WHERE status = 'completed')) as pending_count,
               (SELECT SUM(seller_earning) FROM order_items WHERE seller_id = u.id AND payout_status = 'pending' AND order_id IN (SELECT id FROM orders WHERE status = 'completed')) as pending_amount
               FROM users u WHERE u.id = ?";
$stmt = $pdo->prepare($sql_seller);
$stmt->execute([$seller_id]);
$seller = $stmt->fetch(PDO::FETCH_ASSOC);

if (!$seller) {
    echo "<div class='p-10 text-center text-red-500 font-bold'>ไม่พบข้อมูลร้านค้า</div>";
    require_once '../../includes/footer.php';
    exit();
}

// Check if no pending items
if ($seller['pending_count'] == 0) {
    echo "<div class='p-10 text-center text-gray-500 font-bold'>ร้านค้านี้ไม่มีรายการค้างจ่าย</div><div class='text-center'><a href='index.php' class='text-blue-500 underline'>ย้อนกลับ</a></div>";
    require_once '../../includes/footer.php';
    exit();
}

// 2. Fetch Pending Items
$sql_items = "SELECT 
                oi.id, oi.price, oi.quantity, oi.commission_fee, oi.seller_earning, 
                o.order_number, o.created_at as order_date,
                p.name as product_name, p.images
              FROM order_items oi
              JOIN orders o ON oi.order_id = o.id
              LEFT JOIN products p ON oi.product_id = p.id
              WHERE oi.seller_id = ? 
                AND oi.payout_status = 'pending' 
                AND o.status = 'completed'
              ORDER BY o.created_at ASC";
$stmt_items = $pdo->prepare($sql_items);
$stmt_items->execute([$seller_id]);
$items = $stmt_items->fetchAll(PDO::FETCH_ASSOC);

// Prepare Image Helper
function getThumb($jsonImages) {
    $imgs = json_decode($jsonImages, true);
    if (!empty($imgs)) {
        return (strpos($imgs[0], 'http') === 0) ? $imgs[0] : '../../../' . $imgs[0];
    }
    return '../../../assets/images/no-image.png';
}
?>

<div class="p-6 md:p-8 bg-[#f8fafc] min-h-screen font-sans">
    
    <div class="flex items-center gap-4 mb-8">
        <a href="index.php" class="w-12 h-12 rounded-full bg-white text-gray-500 hover:text-[#e60000] shadow-sm flex items-center justify-center transition-all group">
            <span class="material-symbols-outlined group-hover:-translate-x-1 transition-transform text-xl">arrow_back</span>
        </a>
        <div>
            <h1 class="text-3xl font-black text-gray-800 tracking-tight">ดำเนินการเบิกจ่ายเงิน (Payout Process)</h1>
            <p class="text-sm text-gray-500 font-medium mt-1">ตรวจสอบรายละเอียดและยืนยันการโอนเงิน</p>
        </div>
    </div>

    <div class="grid grid-cols-1 lg:grid-cols-3 gap-8">
        
        <div class="lg:col-span-2 space-y-6">
            
            <div class="bg-white rounded-[24px] shadow-sm border border-gray-100/50 overflow-hidden">
                <div class="p-6 border-b border-gray-50 flex justify-between items-center bg-gray-50/30">
                    <h3 class="font-bold text-gray-800 flex items-center gap-2 text-lg">
                        <span class="material-symbols-outlined text-gray-400">list_alt</span> รายการค้างจ่าย (Pending Items)
                    </h3>
                    <span class="bg-red-50 text-red-600 px-4 py-1.5 rounded-full text-sm font-bold border border-red-100"><?php echo count($items); ?> รายการ</span>
                </div>
                <div class="overflow-x-auto">
                    <table class="w-full text-left">
                        <thead class="bg-gray-50/50 text-xs text-gray-400 uppercase">
                            <tr>
                                <th class="p-5 pl-8">สินค้า / เลขออเดอร์</th>
                                <th class="p-5 text-center">ราคาขาย</th>
                                <th class="p-5 text-center">หัก GP</th>
                                <th class="p-5 text-right pr-8 text-emerald-600">ยอดโอนสุทธิ</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-gray-50 text-sm">
                            <?php foreach($items as $item): ?>
                            <tr class="hover:bg-gray-50/50 transition-colors">
                                <td class="p-5 pl-8">
                                    <div class="flex items-center gap-4">
                                        <img src="<?php echo getThumb($item['images']); ?>" class="w-12 h-12 rounded-lg object-cover border border-gray-200 bg-gray-50">
                                        <div>
                                            <p class="font-bold text-gray-800 line-clamp-1"><?php echo htmlspecialchars($item['product_name']); ?></p>
                                            <div class="flex items-center gap-2 mt-1">
                                                <span class="text-xs bg-gray-100 text-gray-600 px-2 py-0.5 rounded font-bold">#<?php echo $item['order_number']; ?></span>
                                                <span class="text-[10px] text-gray-400"><?php echo date('d/m/Y', strtotime($item['order_date'])); ?></span>
                                            </div>
                                        </div>
                                    </div>
                                </td>
                                <td class="p-5 text-center text-gray-500">
                                    ฿<?php echo number_format($item['price']); ?> x <?php echo $item['quantity']; ?>
                                </td>
                                <td class="p-5 text-center text-red-400">
                                    -฿<?php echo number_format($item['commission_fee']); ?>
                                </td>
                                <td class="p-5 text-right pr-8 font-bold text-emerald-600 text-base">
                                    ฿<?php echo number_format($item['seller_earning']); ?>
                                </td>
                            </tr>
                            <?php endforeach; ?>
                        </tbody>
                        <tfoot class="bg-gray-50/50 border-t border-gray-200">
                            <tr>
                                <td colspan="3" class="p-5 text-right font-bold text-gray-500">รวมยอดโอนสุทธิ</td>
                                <td class="p-5 pr-8 text-right font-black text-2xl text-[#e60000]">
                                    ฿<?php echo number_format($seller['pending_amount'], 2); ?>
                                </td>
                            </tr>
                        </tfoot>
                    </table>
                </div>
            </div>

        </div>

        <div class="space-y-6">
            
            <div class="bg-white rounded-[24px] shadow-sm border border-gray-100/50 p-6 md:p-8 relative overflow-hidden group">
                <div class="absolute top-0 right-0 -mt-6 -mr-6 w-32 h-32 bg-gray-50 rounded-full blur-2xl opacity-50"></div>
                
                <div class="relative z-10 flex flex-col items-center text-center mb-6">
                    <?php 
                        $profileImg = (!empty($seller['profile_image'])) 
                            ? (strpos($seller['profile_image'], 'http') === 0 ? $seller['profile_image'] : '../../../'.$seller['profile_image']) 
                            : '../../../assets/images/no-image.png'; 
                    ?>
                    <img src="<?php echo $profileImg; ?>" class="w-20 h-20 rounded-full object-cover border-4 border-white shadow-md mb-3">
                    <h3 class="font-bold text-xl text-gray-800"><?php echo htmlspecialchars($seller['shop_name']); ?></h3>
                    <p class="text-sm text-gray-500"><?php echo htmlspecialchars($seller['name']); ?></p>
                    <p class="text-xs text-gray-400 mt-1"><?php echo htmlspecialchars($seller['phone']); ?></p>
                </div>

                <div class="bg-gray-50 rounded-2xl p-4 border border-gray-200 space-y-3 relative z-10">
                    <h4 class="text-xs font-bold text-gray-400 uppercase tracking-wider mb-2">ข้อมูลบัญชีรับเงิน</h4>
                    <div class="flex justify-between items-center border-b border-gray-200 pb-2">
                        <span class="text-sm text-gray-500">ธนาคาร</span>
                        <span class="font-bold text-gray-800"><?php echo htmlspecialchars($seller['bank_name'] ?: '-'); ?></span>
                    </div>
                    <div class="flex justify-between items-center border-b border-gray-200 pb-2">
                        <span class="text-sm text-gray-500">เลขบัญชี</span>
                        <span class="font-bold text-lg text-gray-800 tracking-wider"><?php echo htmlspecialchars($seller['bank_account_number'] ?: '-'); ?></span>
                    </div>
                    <div class="flex justify-between items-center">
                        <span class="text-sm text-gray-500">ชื่อบัญชี</span>
                        <span class="font-bold text-gray-800"><?php echo htmlspecialchars($seller['bank_account_name'] ?: '-'); ?></span>
                    </div>
                </div>
            </div>

            <div class="bg-white rounded-[24px] shadow-lg shadow-red-500/5 border border-red-100 p-6 md:p-8">
                <h3 class="font-bold text-gray-800 mb-6 flex items-center gap-2 text-lg">
                    <span class="material-symbols-outlined text-[#e60000]">payments</span> ยืนยันการโอน
                </h3>

                <form id="payoutForm" onsubmit="submitPayout(event)">
                    <input type="hidden" name="seller_id" value="<?php echo $seller_id; ?>">
                    <input type="hidden" name="amount" value="<?php echo $seller['pending_amount']; ?>">
                    
                    <div class="mb-5">
                        <label class="block text-xs font-bold text-gray-500 uppercase tracking-wider mb-2">ยอดเงินที่ต้องโอน</label>
                        <div class="w-full bg-red-50 border border-red-100 rounded-xl px-4 py-3 text-2xl font-black text-[#e60000] text-center">
                            ฿<?php echo number_format($seller['pending_amount'], 2); ?>
                        </div>
                    </div>

                    <div class="mb-5">
                        <label class="block text-xs font-bold text-gray-500 uppercase tracking-wider mb-2">หลักฐาน / หมายเหตุ (Admin Note)</label>
                        <textarea name="note" rows="3" placeholder="ระบุเวลาโอน หรือเลข Transaction ID..." class="w-full bg-gray-50 border-gray-200 rounded-xl px-4 py-3 text-sm focus:ring-2 focus:ring-[#e60000] shadow-sm resize-none"></textarea>
                    </div>

                    <button type="submit" class="w-full bg-[#e60000] hover:bg-[#cc0000] text-white py-4 rounded-full font-bold shadow-lg shadow-red-500/30 transition-all transform hover:-translate-y-1 text-lg flex justify-center items-center gap-2">
                        <span class="material-symbols-outlined">check_circle</span> ยืนยันการโอนเงิน
                    </button>
                    <p class="text-xs text-center text-gray-400 mt-4">
                        * เมื่อกดแล้วสถานะสินค้า <?php echo count($items); ?> รายการ จะเปลี่ยนเป็น "จ่ายแล้ว" (Paid) ทันที
                    </p>
                </form>
            </div>

        </div>
    </div>
</div>

<script src="https://cdn.jsdelivr.net/npm/sweetalert2@11"></script>
<script>
function submitPayout(e) {
    e.preventDefault();
    
    Swal.fire({
        title: 'ยืนยันยอดโอนถูกต้อง?',
        text: "คุณได้ทำการโอนเงินเข้าบัญชีปลายทางเรียบร้อยแล้วใช่หรือไม่? ระบบจะบันทึกสถานะการจ่ายเงินทันที",
        icon: 'warning',
        showCancelButton: true,
        confirmButtonColor: '#e60000',
        confirmButtonText: 'ยืนยัน, บันทึกเลย!',
        cancelButtonText: 'ตรวจสอบก่อน'
    }).then((result) => {
        if (result.isConfirmed) {
            const formData = new FormData(e.target);
            formData.append('action', 'confirm_payout');

            // Show Loading
            Swal.fire({ title: 'กำลังบันทึก...', allowOutsideClick: false, didOpen: () => Swal.showLoading() });

            fetch('api.php', {
                method: 'POST',
                body: formData
            })
            .then(res => res.json())
            .then(data => {
                if (data.success) {
                    Swal.fire({
                        icon: 'success',
                        title: 'บันทึกสำเร็จ!',
                        text: data.message,
                        timer: 2000,
                        showConfirmButton: false
                    }).then(() => {
                        window.location = 'index.php';
                    });
                } else {
                    Swal.fire('เกิดข้อผิดพลาด', data.message, 'error');
                }
            })
            .catch(err => Swal.fire('Error', 'Server Connection Error', 'error'));
        }
    });
}
</script>

<?php require_once '../../includes/footer.php'; ?>