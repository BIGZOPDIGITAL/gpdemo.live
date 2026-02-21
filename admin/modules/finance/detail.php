<?php
// GP.Parts Admin - finance/detail.php
session_start();
require_once '../../../config/database.php';
require_once '../../includes/header.php';

if (!isset($_SESSION['admin_id'])) { header("Location: ../../login.php"); exit(); }

$orderId = filter_input(INPUT_GET, 'order_id', FILTER_VALIDATE_INT);
$sellerId = filter_input(INPUT_GET, 'seller_id', FILTER_VALIDATE_INT);

if (!$orderId || !$sellerId) {
    header("Location: index.php");
    exit();
}

// Get order info
try {
    $orderStmt = $pdo->prepare("
        SELECT o.*, o.order_number
        FROM orders o
        WHERE o.id = ?
    ");
    $orderStmt->execute([$orderId]);
    $order = $orderStmt->fetch(PDO::FETCH_ASSOC);
    
    if (!$order) {
        header("Location: index.php");
        exit();
    }
} catch (Exception $e) {
    error_log('[Finance/detail] Order fetch error: ' . $e->getMessage());
    header("Location: index.php");
    exit();
}

// Get seller info
try {
    $sellerStmt = $pdo->prepare("
        SELECT u.*, u.name, u.shop_name, u.profile_image,
               u.bank_name, u.bank_account_number, u.bank_account_name
        FROM users u
        WHERE u.id = ?
    ");
    $sellerStmt->execute([$sellerId]);
    $seller = $sellerStmt->fetch(PDO::FETCH_ASSOC);
} catch (Exception $e) {
    error_log('[Finance/detail] Seller fetch error: ' . $e->getMessage());
    $seller = [];
}

// Get items for this order & seller
try {
    $itemsStmt = $pdo->prepare("
        SELECT oi.*, p.name as product_name, p.id as product_id_ref, p.images as product_image
        FROM order_items oi
        JOIN products p ON oi.product_id = p.id
        WHERE oi.order_id = ? AND oi.seller_id = ?
        ORDER BY oi.id
    ");
    $itemsStmt->execute([$orderId, $sellerId]);
    $items = $itemsStmt->fetchAll(PDO::FETCH_ASSOC);
} catch (Exception $e) {
    error_log('[Finance/detail] Items fetch error: ' . $e->getMessage());
    $items = [];
}

// Calculate totals
$totalPayout = 0;
$totalRevenue = 0;
$totalCommission = 0;
foreach ($items as $item) {
    $itemTotal = floatval($item['price']) * intval($item['quantity']);
    $totalPayout += floatval($item['seller_earning']);
    $totalRevenue += $itemTotal;
    $totalCommission += floatval($item['commission_fee']);
}

// Check payout status (all items must be paid for the group to be "paid")
$isPaid = !empty($items) && $items[0]['payout_status'] === 'paid';
$payoutDate = $isPaid && !empty($items[0]['payout_date']) ? $items[0]['payout_date'] : null;
$payoutSlip = !empty($items[0]['payout_slip']) ? $items[0]['payout_slip'] : null;
$payoutNote = !empty($items[0]['payout_note']) ? $items[0]['payout_note'] : '';
$payoutBy = !empty($items[0]['payout_by']) ? $items[0]['payout_by'] : null;

// Get admin who marked as paid
$payoutAdmin = null;
if ($payoutBy) {
    try {
        $adminStmt = $pdo->prepare("SELECT name FROM admins WHERE id = ?");
        $adminStmt->execute([$payoutBy]);
        $payoutAdmin = $adminStmt->fetch(PDO::FETCH_ASSOC);
    } catch(Exception $e) {}
}
?>

<div class="p-6 bg-[#f8fafc] min-h-screen font-sans">
    <!-- Back -->
    <div class="mb-6">
        <a href="index.php" class="inline-flex items-center gap-2 text-gray-400 hover:text-gray-600 transition-colors text-sm font-bold">
            <span class="material-symbols-outlined text-lg">arrow_back</span>
            กลับรายการ
        </a>
    </div>

    <!-- Header -->
    <div class="flex flex-col md:flex-row justify-between items-start md:items-center gap-4 mb-6">
        <div>
            <h1 class="text-2xl font-black text-gray-800 tracking-tight">
                ออเดอร์ #<?php echo htmlspecialchars($order['order_number']); ?>
            </h1>
            <p class="text-sm text-gray-500 font-medium mt-1">
                รายละเอียดการโอนเงินให้ร้านค้า
            </p>
        </div>
        <div>
            <?php if ($isPaid): ?>
                <span class="bg-emerald-100 text-emerald-700 px-5 py-2.5 rounded-full text-sm font-bold">โอนแล้ว</span>
            <?php else: ?>
                <span class="bg-amber-100 text-amber-700 px-5 py-2.5 rounded-full text-sm font-bold">รอโอน</span>
            <?php endif; ?>
        </div>
    </div>

    <div class="grid grid-cols-1 lg:grid-cols-3 gap-6">
        <!-- Left: Items -->
        <div class="lg:col-span-2 space-y-6">
            <!-- Seller Info Card -->
            <div class="bg-white rounded-[24px] p-6">
                <h2 class="text-sm font-bold text-gray-700 mb-4 flex items-center gap-2">
                    <span class="material-symbols-outlined text-gray-400 text-lg">store</span>
                    ข้อมูลร้านค้า
                </h2>
                <div class="flex items-center gap-4">
                    <img src="<?php echo htmlspecialchars($seller['profile_image'] ?? '../../../assets/images/no-image.png'); ?>" 
                         class="w-16 h-16 rounded-full object-cover bg-gray-100" 
                         onerror="this.src='../../../assets/images/no-image.png'">
                    <div>
                        <p class="font-bold text-lg text-gray-900"><?php echo htmlspecialchars($seller['shop_name'] ?? '-'); ?></p>
                        <p class="text-sm text-gray-500"><?php echo htmlspecialchars($seller['name'] ?? '-'); ?></p>
                    </div>
                </div>
                <!-- Bank Info -->
                <div class="mt-6 bg-gray-50 rounded-2xl p-4">
                    <div class="grid grid-cols-3 gap-4 text-sm">
                        <div>
                            <p class="text-gray-400 font-medium mb-1">ธนาคาร</p>
                            <p class="font-bold text-gray-800"><?php echo htmlspecialchars($seller['bank_name'] ?? '-'); ?></p>
                        </div>
                        <div>
                            <p class="text-gray-400 font-medium mb-1">เลขบัญชี</p>
                            <p class="font-bold text-gray-800 font-mono"><?php echo htmlspecialchars($seller['bank_account_number'] ?? '-'); ?></p>
                        </div>
                        <div>
                            <p class="text-gray-400 font-medium mb-1">ชื่อบัญชี</p>
                            <p class="font-bold text-gray-800"><?php echo htmlspecialchars($seller['bank_account_name'] ?? '-'); ?></p>
                        </div>
                    </div>
                </div>
            </div>

            <!-- Items List -->
            <div class="bg-white rounded-[24px] p-6">
                <h2 class="text-sm font-bold text-gray-700 mb-4 flex items-center gap-2">
                    <span class="material-symbols-outlined text-gray-400 text-lg">shopping_bag</span>
                    สินค้าในออเดอร์ (<?php echo count($items); ?> รายการ)
                </h2>
                <div class="space-y-3">
                    <?php foreach ($items as $item): 
                        $imgs = json_decode($item['product_image'] ?? '[]', true);
                        $thumb = (!empty($imgs) && isset($imgs[0])) 
                            ? (strpos($imgs[0], 'http') === 0 ? $imgs[0] : '../../../' . $imgs[0])
                            : '../../../assets/images/no-image.png';
                    ?>
                    <div class="flex items-center gap-4 p-4 bg-gray-50 rounded-2xl">
                        <img src="<?php echo htmlspecialchars($thumb); ?>" 
                             class="w-14 h-14 rounded-xl object-cover bg-gray-100"
                             onerror="this.src='../../../assets/images/no-image.png'">
                        <div class="flex-1 min-w-0">
                            <p class="font-bold text-gray-800 text-sm truncate"><?php echo htmlspecialchars($item['product_name']); ?></p>
                            <p class="text-xs text-gray-400 mt-0.5">฿<?php echo number_format($item['price']); ?> × <?php echo $item['quantity']; ?></p>
                        </div>
                        <div class="text-right">
                            <p class="font-bold text-gray-900">฿<?php echo number_format($item['seller_earning'], 2); ?></p>
                            <p class="text-[10px] text-gray-400">ค่าคอม ฿<?php echo number_format($item['commission_fee'], 2); ?></p>
                        </div>
                    </div>
                    <?php endforeach; ?>
                </div>
            </div>
        </div>

        <!-- Right: Summary & Action -->
        <div class="space-y-6">
            <!-- Summary -->
            <div class="bg-white rounded-[24px] p-6">
                <h2 class="text-sm font-bold text-gray-700 mb-4 flex items-center gap-2">
                    <span class="material-symbols-outlined text-gray-400 text-lg">receipt_long</span>
                    สรุปยอด
                </h2>
                <div class="space-y-3">
                    <div class="flex justify-between text-sm">
                        <span class="text-gray-500">ยอดขายรวม</span>
                        <span class="font-bold text-gray-900">฿<?php echo number_format($totalRevenue, 2); ?></span>
                    </div>
                    <div class="flex justify-between text-sm">
                        <span class="text-gray-500">หักค่าคอม</span>
                        <span class="font-bold text-[#e60000]">-฿<?php echo number_format($totalCommission, 2); ?></span>
                    </div>
                    <div class="border-t border-gray-100 pt-3 mt-3">
                        <div class="flex justify-between">
                            <span class="font-bold text-gray-700">ยอดโอนร้านค้า</span>
                            <span class="text-2xl font-black text-gray-900">฿<?php echo number_format($totalPayout, 2); ?></span>
                        </div>
                    </div>
                </div>
            </div>

            <!-- Payout Form / Status -->
            <div class="bg-white rounded-[24px] p-6">
                <h2 class="text-sm font-bold text-gray-700 mb-4 flex items-center gap-2">
                    <span class="material-symbols-outlined text-gray-400 text-lg">payments</span>
                    <?php echo $isPaid ? 'ข้อมูลการโอน' : 'ยืนยันการโอน'; ?>
                </h2>

                <?php if ($isPaid): ?>
                    <!-- Paid Info -->
                    <div class="space-y-4">
                        <?php if ($payoutDate): ?>
                        <div class="bg-gray-50 rounded-2xl p-4">
                            <p class="text-xs text-gray-400 font-medium mb-1">วันที่โอน</p>
                            <p class="font-bold text-gray-800"><?php echo date('d/m/Y H:i', strtotime($payoutDate)); ?></p>
                        </div>
                        <?php endif; ?>

                        <?php if ($payoutAdmin): ?>
                        <div class="bg-gray-50 rounded-2xl p-4">
                            <p class="text-xs text-gray-400 font-medium mb-1">โอนโดย</p>
                            <p class="font-bold text-gray-800"><?php echo htmlspecialchars($payoutAdmin['name']); ?></p>
                        </div>
                        <?php endif; ?>

                        <?php if ($payoutSlip): ?>
                        <div class="bg-gray-50 rounded-2xl p-4">
                            <p class="text-xs text-gray-400 font-medium mb-2">สลิปหลักฐาน</p>
                            <a href="../../../uploads/payout_slips/<?php echo htmlspecialchars($payoutSlip); ?>" target="_blank" class="block">
                                <img src="../../../uploads/payout_slips/<?php echo htmlspecialchars($payoutSlip); ?>" 
                                     class="w-full rounded-xl border border-gray-100 hover:opacity-80 transition-opacity"
                                     onerror="this.src='../../../assets/images/no-image.png'">
                            </a>
                        </div>
                        <?php endif; ?>

                        <!-- Note Section -->
                        <div class="bg-gray-50 rounded-2xl p-4">
                            <div class="flex items-center justify-between mb-2">
                                <p class="text-xs text-gray-400 font-medium">หมายเหตุ</p>
                                <button onclick="showNoteForm()" class="text-xs text-gray-400 hover:text-[#e60000] transition-colors">
                                    <span class="material-symbols-outlined text-sm align-middle">edit</span> แก้ไข
                                </button>
                            </div>
                            <p id="noteDisplay" class="text-sm text-gray-700"><?php echo $payoutNote ? nl2br(htmlspecialchars($payoutNote)) : '<span class="text-gray-400">ไม่มีหมายเหตุ</span>'; ?></p>
                            
                            <!-- Inline Note Edit -->
                            <div id="noteEditForm" class="hidden mt-3">
                                <textarea id="noteInput" rows="3" class="w-full bg-white border border-gray-200 rounded-xl px-3 py-2 text-sm text-gray-700 focus:ring-2 focus:ring-[#e60000] outline-none resize-none"><?php echo htmlspecialchars($payoutNote); ?></textarea>
                                <div class="flex gap-2 mt-2">
                                    <button type="button" onclick="hideNoteForm()" class="flex-1 py-2 rounded-full bg-gray-200 text-gray-600 font-bold text-xs hover:bg-gray-300 transition-all">ยกเลิก</button>
                                    <button type="button" onclick="saveNote()" class="flex-1 py-2 rounded-full bg-gray-900 text-white font-bold text-xs hover:bg-black transition-all">บันทึก</button>
                                </div>
                            </div>
                        </div>

                        <!-- Option to re-upload slip -->
                        <button onclick="showUploadForm()" id="reuploadBtn" class="w-full py-3 rounded-full bg-gray-100 text-gray-600 font-bold text-sm hover:bg-gray-200 transition-all flex items-center justify-center gap-2">
                            <span class="material-symbols-outlined text-lg">edit</span>
                            แก้ไขสลิป
                        </button>
                    </div>
                <?php else: ?>
                    <!-- Payout Form -->
                    <form id="payoutForm" enctype="multipart/form-data">
                        <input type="hidden" name="order_id" value="<?php echo $orderId; ?>">
                        <input type="hidden" name="seller_id" value="<?php echo $sellerId; ?>">
                        
                        <div class="space-y-4">
                            <!-- Slip Upload -->
                            <div>
                                <label class="text-xs font-bold text-gray-400 uppercase tracking-wider mb-2 block">สลิปหลักฐาน</label>
                                <div id="dropZone" class="border-2 border-dashed border-gray-200 rounded-2xl p-6 text-center hover:border-[#e60000] hover:bg-red-50/30 transition-all cursor-pointer"
                                     onclick="document.getElementById('slipFile').click()">
                                    <input type="file" id="slipFile" name="slip" accept="image/*" class="hidden" onchange="previewSlip(this)">
                                    <div id="dropContent">
                                        <span class="material-symbols-outlined text-3xl text-gray-300 mb-2">upload_file</span>
                                        <p class="text-sm text-gray-500">คลิกหรือลากไฟล์มาวาง</p>
                                        <p class="text-xs text-gray-400 mt-1">รองรับ JPG, PNG</p>
                                    </div>
                                    <img id="slipPreview" class="hidden max-h-48 mx-auto rounded-xl" alt="preview">
                                </div>
                            </div>

                            <!-- Note -->
                            <div>
                                <label class="text-xs font-bold text-gray-400 uppercase tracking-wider mb-2 block">หมายเหตุ (ถ้ามี)</label>
                                <textarea name="note" rows="2" 
                                          placeholder="เช่น เลขที่อ้างอิง, รายละเอียดเพิ่มเติม..."
                                          class="w-full bg-gray-100 border-none rounded-2xl px-4 py-3 text-sm font-medium text-gray-700 placeholder-gray-400 focus:ring-2 focus:ring-[#e60000] outline-none resize-none"></textarea>
                            </div>

                            <!-- Submit Button -->
                            <button type="submit" class="w-full py-4 rounded-full bg-[#e60000] hover:bg-[#cc0000] text-white font-bold text-sm transition-all flex items-center justify-center gap-2">
                                <span class="material-symbols-outlined">check_circle</span>
                                ยืนยันโอนเงิน ฿<?php echo number_format($totalPayout, 2); ?>
                            </button>
                        </div>
                    </form>
                <?php endif; ?>

                <!-- Edit Slip Form (hidden by default for paid items) -->
                <form id="editSlipForm" class="hidden" enctype="multipart/form-data">
                    <input type="hidden" name="order_id" value="<?php echo $orderId; ?>">
                    <input type="hidden" name="seller_id" value="<?php echo $sellerId; ?>">
                    <input type="hidden" name="update_only" value="1">
                    
                    <div class="space-y-4">
                        <!-- Slip Upload -->
                        <div>
                            <label class="text-xs font-bold text-gray-400 uppercase tracking-wider mb-2 block">สลิปหลักฐานใหม่</label>
                            <div class="border-2 border-dashed border-gray-200 rounded-2xl p-6 text-center hover:border-[#e60000] hover:bg-red-50/30 transition-all cursor-pointer"
                                 onclick="document.getElementById('editSlipFile').click()">
                                <input type="file" id="editSlipFile" name="slip" accept="image/*" class="hidden" onchange="previewEditSlip(this)">
                                <div id="editDropContent">
                                    <span class="material-symbols-outlined text-3xl text-gray-300 mb-2">upload_file</span>
                                    <p class="text-sm text-gray-500">คลิกหรือลากไฟล์มาวาง</p>
                                </div>
                                <img id="editSlipPreview" class="hidden max-h-48 mx-auto rounded-xl" alt="preview">
                            </div>
                        </div>

                        <!-- Note -->
                        <div>
                            <label class="text-xs font-bold text-gray-400 uppercase tracking-wider mb-2 block">หมายเหตุ</label>
                            <textarea name="note" rows="2" class="w-full bg-gray-100 border-none rounded-2xl px-4 py-3 text-sm font-medium text-gray-700 placeholder-gray-400 focus:ring-2 focus:ring-[#e60000] outline-none resize-none"><?php echo htmlspecialchars($payoutNote); ?></textarea>
                        </div>

                        <div class="flex gap-2">
                            <button type="button" onclick="hideUploadForm()" class="flex-1 py-3 rounded-full bg-gray-100 text-gray-600 font-bold text-sm hover:bg-gray-200 transition-all">
                                ยกเลิก
                            </button>
                            <button type="submit" class="flex-1 py-3 rounded-full bg-gray-900 text-white font-bold text-sm hover:bg-black transition-all flex items-center justify-center gap-2">
                                <span class="material-symbols-outlined text-lg">save</span>
                                บันทึก
                            </button>
                        </div>
                    </div>
                </form>
            </div>

            <!-- Order Link -->
            <div class="bg-white rounded-[24px] p-6">
                <a href="../orders/detail.php?id=<?php echo $orderId; ?>" 
                   class="w-full py-3 rounded-full bg-gray-100 text-gray-600 font-bold text-sm hover:bg-gray-200 transition-all flex items-center justify-center gap-2">
                    <span class="material-symbols-outlined text-lg">visibility</span>
                    ดูรายละเอียดออเดอร์
                </a>
            </div>
        </div>
    </div>
</div>

<!-- Success Modal -->
<div id="successModal" class="fixed inset-0 bg-black/50 z-50 hidden items-center justify-center">
    <div class="bg-white rounded-[24px] p-8 max-w-sm w-full mx-4 shadow-2xl">
        <div class="w-16 h-16 bg-green-100 rounded-full flex items-center justify-center mx-auto mb-4">
            <span class="material-symbols-outlined text-green-600 text-3xl">check_circle</span>
        </div>
        <h3 class="text-lg font-black text-gray-900 text-center mb-2">บันทึกสำเร็จ!</h3>
        <p class="text-sm text-gray-500 text-center mb-6">ต้องการทำอะไรต่อ?</p>
        <div class="flex gap-3">
            <button onclick="continueEditing()" class="flex-1 bg-gray-100 hover:bg-gray-200 text-gray-700 py-3 rounded-full font-bold text-sm transition-all flex items-center justify-center gap-2">
                <span class="material-symbols-outlined text-base">edit</span> แก้ไขต่อ
            </button>
            <button onclick="goToList()" class="flex-1 bg-[#e60000] hover:bg-red-700 text-white py-3 rounded-full font-bold text-sm transition-all flex items-center justify-center gap-2">
                <span class="material-symbols-outlined text-base">list</span> ไปหน้าหลัก
            </button>
        </div>
    </div>
</div>

<script src="https://cdn.jsdelivr.net/npm/sweetalert2@11"></script>
<script>
// Preview slip
function previewSlip(input) {
    const preview = document.getElementById('slipPreview');
    const content = document.getElementById('dropContent');
    if (input.files && input.files[0]) {
        const reader = new FileReader();
        reader.onload = e => {
            preview.src = e.target.result;
            preview.classList.remove('hidden');
            content.classList.add('hidden');
        };
        reader.readAsDataURL(input.files[0]);
    }
}

function previewEditSlip(input) {
    const preview = document.getElementById('editSlipPreview');
    const content = document.getElementById('editDropContent');
    if (input.files && input.files[0]) {
        const reader = new FileReader();
        reader.onload = e => {
            preview.src = e.target.result;
            preview.classList.remove('hidden');
            content.classList.add('hidden');
        };
        reader.readAsDataURL(input.files[0]);
    }
}

function showUploadForm() {
    document.getElementById('editSlipForm').classList.remove('hidden');
    document.getElementById('reuploadBtn').classList.add('hidden');
}

function hideUploadForm() {
    document.getElementById('editSlipForm').classList.add('hidden');
    document.getElementById('reuploadBtn').classList.remove('hidden');
}

// Note inline edit
function showNoteForm() {
    document.getElementById('noteEditForm').classList.remove('hidden');
    document.getElementById('noteDisplay').classList.add('hidden');
}

function hideNoteForm() {
    document.getElementById('noteEditForm').classList.add('hidden');
    document.getElementById('noteDisplay').classList.remove('hidden');
}

function saveNote() {
    const note = document.getElementById('noteInput').value;
    const fd = new FormData();
    fd.append('action', 'update_note');
    fd.append('order_id', <?php echo $orderId; ?>);
    fd.append('seller_id', <?php echo $sellerId; ?>);
    fd.append('note', note);
    
    fetch('api.php', { method: 'POST', body: fd })
        .then(r => r.json())
        .then(data => {
            if (data.success) {
                document.getElementById('noteDisplay').innerHTML = note ? note.replace(/\n/g, '<br>') : '<span class="text-gray-400">ไม่มีหมายเหตุ</span>';
                hideNoteForm();
                showSuccessPopup();
            } else {
                Swal.fire('Error', data.message, 'error');
            }
        });
}

function showSuccessPopup() {
    document.getElementById('successModal').classList.remove('hidden');
    document.getElementById('successModal').classList.add('flex');
}

function continueEditing() {
    document.getElementById('successModal').classList.add('hidden');
    document.getElementById('successModal').classList.remove('flex');
    window.location.reload();
}

function goToList() {
    window.location.href = 'index.php';
}

// Drag & drop
const dropZone = document.getElementById('dropZone');
if (dropZone) {
    ['dragenter', 'dragover', 'dragleave', 'drop'].forEach(e => {
        dropZone.addEventListener(e, ev => { ev.preventDefault(); ev.stopPropagation(); });
    });
    dropZone.addEventListener('drop', e => {
        const file = e.dataTransfer.files[0];
        if (file) {
            const input = document.getElementById('slipFile');
            const dt = new DataTransfer();
            dt.items.add(file);
            input.files = dt.files;
            previewSlip(input);
        }
    });
}

// Submit payout
const payoutForm = document.getElementById('payoutForm');
if (payoutForm) {
    payoutForm.addEventListener('submit', function(e) {
        e.preventDefault();
        
        Swal.fire({
            title: 'ยืนยันการโอนเงิน?',
            text: 'คุณแน่ใจว่าต้องการยืนยันการโอนเงินนี้?',
            icon: 'warning',
            showCancelButton: true,
            confirmButtonColor: '#e60000',
            confirmButtonText: 'ยืนยัน',
            cancelButtonText: 'ยกเลิก'
        }).then(result => {
            if (result.isConfirmed) {
                const fd = new FormData(payoutForm);
                fd.append('action', 'confirm_payout');
                
                Swal.fire({ title: 'กำลังดำเนินการ...', allowOutsideClick: false, didOpen: () => Swal.showLoading() });
                
                fetch('api.php', { method: 'POST', body: fd })
                    .then(r => r.json())
                    .then(data => {
                        if (data.success) {
                            Swal.close();
                            showSuccessPopup();
                        } else {
                            Swal.fire('Error', data.message, 'error');
                        }
                    })
                    .catch(() => Swal.fire('Error', 'เกิดข้อผิดพลาด กรุณาลองใหม่', 'error'));
            }
        });
    });
}

// Submit edit slip
const editSlipForm = document.getElementById('editSlipForm');
if (editSlipForm) {
    editSlipForm.addEventListener('submit', function(e) {
        e.preventDefault();
        
        const fd = new FormData(editSlipForm);
        fd.append('action', 'update_slip');
        
        Swal.fire({ title: 'กำลังบันทึก...', allowOutsideClick: false, didOpen: () => Swal.showLoading() });
        
        fetch('api.php', { method: 'POST', body: fd })
            .then(r => r.json())
            .then(data => {
                if (data.success) {
                    Swal.close();
                    showSuccessPopup();
                } else {
                    Swal.fire('Error', data.message, 'error');
                }
            })
            .catch(() => Swal.fire('Error', 'เกิดข้อผิดพลาด', 'error'));
    });
}
</script>

<?php require_once '../../includes/footer.php'; ?>
