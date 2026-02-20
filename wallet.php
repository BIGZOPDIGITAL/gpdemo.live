<?php
// path/filename: GPFF/wallet.php

/**
 * GP.Parts - Seller Wallet & Statement
 * Concept: "Push Payment" (Admin โอนให้ -> Seller ดูประวัติ)
 */
session_start();
require_once 'config/config.php';
require_once 'config/database.php';
require_once 'includes/functions.php';

if (!isset($_SESSION['user_id'])) { header("Location: login.php"); exit(); }
$user_id = $_SESSION['user_id'];

// Check Seller Role
$stmt = $pdo->prepare("SELECT role FROM users WHERE id = ?");
$stmt->execute([$user_id]);
if ($stmt->fetchColumn() !== 'seller') { header("Location: dashboard.php"); exit(); }

// 1. คำนวณยอดเงิน
// A. ยอดขายทั้งหมดที่ทำเสร็จแล้ว (Completed Orders)
$sql_earnings = "SELECT SUM(seller_earning) FROM order_items 
                 JOIN orders ON order_items.order_id = orders.id 
                 WHERE order_items.seller_id = ? AND orders.status = 'completed'";
$stmt = $pdo->prepare($sql_earnings);
$stmt->execute([$user_id]);
$total_earnings = $stmt->fetchColumn() ?: 0.00;

// B. ยอดที่แอดมินโอนให้แล้ว (Paid)
$sql_payouts = "SELECT SUM(seller_earning) FROM order_items 
                WHERE seller_id = ? AND payout_status = 'paid'";
$stmt = $pdo->prepare($sql_payouts);
$stmt->execute([$user_id]);
$total_paid = $stmt->fetchColumn() ?: 0.00;

// C. ยอดคงค้าง (ที่รอแอดมินโอน)
$pending_balance = $total_earnings - $total_paid;

// 2. ดึงประวัติธุรกรรม (Statement)
// เอามารวมกันระหว่าง "ขายได้ (Income)" กับ "ได้รับเงินโอน (Payout)"
// (ในที่นี้เราจะดึงจาก order_items เป็นหลัก เพราะง่ายต่อการแสดงผลตาม Flow ของคุณ)
$sql_history = "
    SELECT 
        oi.id, 
        oi.seller_earning, 
        oi.payout_status, 
        oi.payout_date,
        o.order_number, 
        o.created_at as order_date,
        p.name as product_name
    FROM order_items oi
    JOIN orders o ON oi.order_id = o.id
    JOIN products p ON oi.product_id = p.id
    WHERE oi.seller_id = ? AND o.status = 'completed'
    ORDER BY o.created_at DESC
";
$stmt = $pdo->prepare($sql_history);
$stmt->execute([$user_id]);
$transactions = $stmt->fetchAll(PDO::FETCH_ASSOC);

$page_title = "กระเป๋าเงินร้านค้า | GP.Parts";
require_once 'includes/header.php';
?>

<main class="w-full max-w-[1440px] mx-auto px-4 md:px-6 py-6 font-sans min-h-[80vh]">
    <nav class="flex items-center gap-2 text-sm text-gray-500 mb-6">
        <a href="index.php">หน้าแรก</a>
        <span class="material-symbols-outlined text-[16px]">chevron_right</span>
        <span class="text-gray-800 font-medium">กระเป๋าเงิน & รายรับ</span>
    </nav>
    
    <div class="flex flex-col lg:flex-row gap-6">
        <aside class="hidden lg:block lg:w-1/4 flex-shrink-0">
            <?php require_once 'includes/user_sidebar.php'; ?>
        </aside>

        <div class="flex-1 lg:w-3/4 min-w-0 space-y-6">
            
            <div class="grid grid-cols-1 md:grid-cols-2 gap-6">
                <div class="bg-gradient-to-br from-gray-900 to-black text-white rounded-[32px] p-8 relative overflow-hidden shadow-xs">
                    <div class="absolute top-0 right-0 w-40 h-40 bg-white/10 rounded-full blur-3xl -mr-10 -mt-10"></div>
                    <div class="relative z-10">
                        <p class="text-gray-400 text-xs font-bold uppercase tracking-wider mb-1 flex items-center gap-2">
                            <span class="w-2 h-2 rounded-full bg-orange-500 animate-pulse"></span> ยอดรอโอน (Pending)
                        </p>
                        <h2 class="text-4xl font-black mb-2">฿<?php echo number_format($pending_balance, 2); ?></h2>
                        <p class="text-xs text-gray-400">ยอดเงินจากการขายที่ Admin ยังไม่ได้โอนเข้าบัญชี</p>
                    </div>
                </div>

                <div class="bg-white border border-white rounded-[32px] p-8 shadow-xs relative overflow-hidden">
                    <div class="absolute top-0 right-0 w-32 h-32 bg-green-50 rounded-full blur-2xl -mr-8 -mt-8 pointer-events-none"></div>
                    <p class="text-gray-400 text-xs font-bold uppercase tracking-wider mb-1">รายได้ที่รับแล้ว (Paid)</p>
                    <h2 class="text-4xl font-black text-green-600 mb-2">฿<?php echo number_format($total_paid, 2); ?></h2>
                    <p class="text-xs text-gray-400">ยอดเงินที่ Admin โอนเข้าบัญชีธนาคารเรียบร้อยแล้ว</p>
                </div>
            </div>

            <div class="bg-white rounded-[24px] border border-white p-8 shadow-xs">
                <h3 class="font-bold text-gray-900 text-lg mb-6 flex items-center gap-2">
                    <span class="material-symbols-outlined text-gray-400">receipt_long</span> รายการเดินบัญชี (Statement)
                </h3>

                <?php if(empty($transactions)): ?>
                    <div class="text-center py-12">
                        <span class="material-symbols-outlined text-4xl text-gray-200 mb-2">savings</span>
                        <p class="text-gray-400 text-sm">ยังไม่มีรายการขายสำเร็จ</p>
                    </div>
                <?php else: ?>
                    <div class="space-y-4">
                        <?php foreach($transactions as $txn): 
                            $is_paid = ($txn['payout_status'] == 'paid');
                        ?>
                        <div class="flex flex-col md:flex-row md:items-center justify-between p-5 rounded-2xl border <?php echo $is_paid ? 'border-white bg-white' : 'border-orange-100 bg-orange-50/30'; ?> hover:shadow-xs transition-all gap-4">
                            
                            <div class="flex items-start gap-4">
                                <div class="w-12 h-12 rounded-full <?php echo $is_paid ? 'bg-green-100 text-green-600' : 'bg-orange-100 text-orange-600'; ?> flex items-center justify-center shrink-0">
                                    <span class="material-symbols-outlined"><?php echo $is_paid ? 'check_circle' : 'hourglass_top'; ?></span>
                                </div>
                                <div>
                                    <p class="font-bold text-gray-800 line-clamp-1"><?php echo htmlspecialchars($txn['product_name']); ?></p>
                                    <p class="text-xs text-gray-500 mt-0.5">Order: #<?php echo $txn['order_number']; ?> • <?php echo date('d/m/Y', strtotime($txn['order_date'])); ?></p>
                                </div>
                            </div>

                            <div class="text-left md:text-right shrink-0">
                                <p class="font-black text-lg <?php echo $is_paid ? 'text-gray-900' : 'text-orange-600'; ?>">+฿<?php echo number_format($txn['seller_earning'], 2); ?></p>
                                
                                <?php if($is_paid): ?>
                                    <p class="text-[10px] font-bold text-green-600 bg-green-50 px-2 py-1 rounded-full inline-block mt-1">
                                        โอนแล้ว: <?php echo date('d/m/y', strtotime($txn['payout_date'])); ?>
                                    </p>
                                <?php else: ?>
                                    <p class="text-[10px] font-bold text-orange-500 bg-orange-50 px-2 py-1 rounded-full inline-block mt-1">
                                        รอ Admin โอน
                                    </p>
                                <?php endif; ?>
                            </div>

                        </div>
                        <?php endforeach; ?>
                    </div>
                <?php endif; ?>
            </div>

        </div>
    </div>
</main>

<?php require_once 'includes/footer.php'; ?>