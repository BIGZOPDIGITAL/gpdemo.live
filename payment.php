<?php
// path/filename: GPFF/payment.php

session_start();
require_once 'config/config.php';
require_once 'config/database.php';
require_once 'includes/functions.php';

if (!isset($_SESSION['user_id'])) { header("Location: login.php"); exit(); }

$order_id = (int)($_GET['order_id'] ?? 0);
if (!$order_id) { header("Location: orders.php"); exit(); }

$stmt = $pdo->prepare("SELECT * FROM orders WHERE id = ? AND user_id = ?");
$stmt->execute([$order_id, $_SESSION['user_id']]);
$order = $stmt->fetch(PDO::FETCH_ASSOC);
if (!$order) { header("Location: index.php"); exit(); }

// ==========================================
//  POST: Upload Slip (handle from this page)
// ==========================================
if ($_SERVER['REQUEST_METHOD'] == 'POST' && ($_POST['action'] ?? '') == 'upload_slip') {
    if (isset($_FILES['slip']) && $_FILES['slip']['error'] === 0) {
        $ext = strtolower(pathinfo($_FILES['slip']['name'], PATHINFO_EXTENSION));
        if (in_array($ext, ['jpg','jpeg','png','webp','pdf'])) {
            $dir = 'assets/uploads/slips/';
            if (!is_dir($dir)) mkdir($dir, 0777, true);
            $newname = 'slip_' . $order['order_number'] . '_' . uniqid() . '.' . $ext;
            if (move_uploaded_file($_FILES['slip']['tmp_name'], $dir . $newname)) {
                $pdo->prepare("UPDATE orders SET status = 'pending_slip_check', slip_image = ? WHERE id = ?")
                    ->execute([$dir . $newname, $order_id]);
                header("Location: order-detail.php?id=$order_id&msg=slip_uploaded");
                exit();
            }
        }
    }
    header("Location: payment.php?order_id=$order_id&err=1");
    exit();
}

$stmt_banks = $pdo->query("SELECT * FROM shop_bank_accounts WHERE is_active = 1 ORDER BY id ASC");
$banks = $stmt_banks->fetchAll(PDO::FETCH_ASSOC);

$page_title = "ชำระเงิน Order #" . $order['order_number'];
require_once 'includes/header.php';
?>

<main class="w-full max-w-[1440px] mx-auto px-4 md:px-6 py-6 font-sans min-h-[80vh] bg-[#f8fafc]">

    <!-- Breadcrumb -->
    <nav class="flex items-center gap-2 text-sm text-gray-500 mb-6">
        <a href="orders.php" class="hover:text-[#e60000] transition-colors font-medium">ประวัติการสั่งซื้อ</a>
        <span class="material-symbols-outlined text-[14px]">chevron_right</span>
        <span class="text-gray-800 font-semibold">ชำระเงิน</span>
    </nav>

    <div class="flex flex-col lg:flex-row gap-6">

        <aside class="hidden lg:block lg:w-1/4 flex-shrink-0">
            <?php require_once 'includes/user_sidebar.php'; ?>
        </aside>

        <div class="flex-1 lg:w-3/4 min-w-0 space-y-5">

            <?php if(isset($_GET['err'])): ?>
            <div class="bg-red-50 border border-red-100 rounded-[20px] p-4 flex items-center gap-3">
                <span class="material-symbols-outlined text-red-500">error</span>
                <p class="text-sm text-red-700 font-bold">อัปโหลดสลิปไม่สำเร็จ กรุณาตรวจสอบไฟล์และลองใหม่อีกครั้ง</p>
            </div>
            <?php endif; ?>

            <!-- Success Banner -->
            <div class="bg-white rounded-[24px] shadow-[0_4px_20px_rgba(0,0,0,0.03)] p-8 relative overflow-hidden text-center ">
                <div class="absolute inset-0 bg-gradient-to-br from-green-50 to-white pointer-events-none"></div>
                <div class="relative z-10">
                    <div class="w-20 h-20 bg-green-100 rounded-full flex items-center justify-center mx-auto mb-5 animate-bounce">
                        <span class="material-symbols-outlined text-green-500 text-4xl">check_circle</span>
                    </div>
                    <h1 class="text-2xl font-black text-gray-900 mb-2">สั่งซื้อสำเร็จเรียบร้อย!</h1>
                    <p class="text-gray-500 text-sm mb-1">Order <span class="font-bold text-gray-900">#<?= $order['order_number'] ?></span></p>
                    <p class="text-gray-400 text-xs">กรุณาโอนเงินและแนบสลิปเพื่อยืนยันการสั่งซื้อ</p>
                </div>
            </div>

            <!-- Main Grid -->
            <div class="grid grid-cols-1 xl:grid-cols-2 gap-5">

                <!-- ===== Amount + Notice ===== -->
                <div class="bg-white rounded-[24px] shadow-[0_4px_20px_rgba(0,0,0,0.03)] p-8 flex flex-col justify-center">
                    <p class="text-[10px] text-gray-400 uppercase font-bold tracking-widest mb-2 text-center">ยอดที่ต้องชำระ (Total Amount)</p>
                    <p class="text-4xl font-black text-[#e60000] text-center mb-8 tracking-tight py-2">
                        ฿<?= number_format($order['total_amount']) ?>
                    </p>

                    <!-- Steps -->
                    <div class="space-y-3">
                        <?php
                        $steps = [
                            ['swap_horiz',     'โอนเงินตามยอดข้างต้น',              'ไปที่บัญชีที่แสดงด้านขวา'],
                            ['receipt_long', 'บันทึกสลิปหลักฐานการโอน',            'รูปภาพหรือ PDF ที่ชัดเจน'],
                            ['upload_file',  'กดแนบสลิปด้านล่าง',                 'ระบบจะแจ้งเตือนเมื่อตรวจสอบเสร็จ'],
                        ];
                        foreach($steps as $i => [$ico,$title,$sub]):
                        ?>
                        <div class="flex items-start gap-4 p-4 bg-gray-50/70 rounded-xl border border-gray-100">
                            <div class="w-9 h-9 bg-[#e60000]/10 rounded-xl flex items-center justify-center shrink-0">
                                <span class="material-symbols-outlined text-[#e60000] text-base"><?= $ico ?></span>
                            </div>
                            <div>
                                <p class="font-bold text-gray-800 text-sm"><?= $title ?></p>
                                <p class="text-xs text-gray-400 mt-0.5"><?= $sub ?></p>
                            </div>
                            <span class="ml-auto w-6 h-6 rounded-full bg-gray-200 flex items-center justify-center text-xs font-black text-gray-500 shrink-0"><?= $i+1 ?></span>
                        </div>
                        <?php endforeach; ?>
                    </div>

                    <div class="mt-5 bg-orange-50 border border-orange-100 rounded-xl p-4 flex items-start gap-3">
                        <span class="material-symbols-outlined text-orange-500 text-lg mt-0.5">timer</span>
                        <div>
                            <p class="font-bold text-orange-800 text-sm">กรุณาชำระภายใน 24 ชั่วโมง</p>
                            <p class="text-xs text-orange-600 mt-0.5">หากไม่ชำระภายในเวลาที่กำหนด ออเดอร์จะถูกยกเลิกโดยอัตโนมัติ</p>
                        </div>
                    </div>
                </div>

                <!-- ===== Bank Accounts + Slip Upload ===== -->
                <div class="bg-white rounded-[24px] p-6 flex flex-col gap-5">

                    <!-- Bank Accounts -->
                    <div>
                        <h3 class="font-bold text-gray-900 mb-4 flex items-center gap-2">
                            <span class="material-symbols-outlined text-blue-600 text-xl">account_balance</span>
                            ช่องทางการโอนเงิน
                        </h3>
                        <div class="space-y-3 max-h-[420px] overflow-y-auto pr-0.5 scrollbar-thin scrollbar-thumb-gray-300 scrollbar-track-gray-100">
                            <?php if(!empty($banks)): ?>
                                <?php foreach($banks as $b): ?>
                                <div class="bg-white border-2 border-gray-100 rounded-[18px] p-4  transition-all">
                                    
                                    <!-- Bank Info (คลิกเพื่อคัดลอก) -->
                                    <div onclick="navigator.clipboard.writeText('<?= htmlspecialchars($b['account_number']) ?>'); showCopiedToast();"
                                         class="flex items-center gap-4 cursor-pointer hover:bg-blue-50/30 -m-4 p-4 rounded-t-[18px] transition-colors group select-none">
                                        <div class="w-12 h-12 rounded-xl bg-gray-50 flex items-center justify-center border border-gray-100 overflow-hidden shrink-0">
                                            <?php if($b['logo']): ?>
                                            <img src="<?= htmlspecialchars($b['logo']) ?>" class="w-full h-full object-cover">
                                            <?php else: ?>
                                            <span class="material-symbols-outlined text-gray-400">account_balance</span>
                                            <?php endif; ?>
                                        </div>
                                        <div class="flex-1 min-w-0">
                                            <p class="text-xs text-gray-500 font-semibold"><?= htmlspecialchars($b['bank_name']) ?></p>
                                            <p class="font-black text-gray-800 text-xl tracking-widest font-mono leading-tight"><?= htmlspecialchars($b['account_number']) ?></p>
                                            <p class="text-xs text-gray-400 truncate"><?= htmlspecialchars($b['account_name']) ?></p>
                                        </div>
                                        <div class="w-9 h-9 rounded-xl bg-gray-50 group-hover:bg-blue-50 border border-gray-100 flex items-center justify-center transition-colors shrink-0">
                                            <span class="material-symbols-outlined text-gray-400 group-hover:text-blue-500 text-base transition-colors">content_copy</span>
                                        </div>
                                    </div>

                                    <!-- QR Code Section (ถ้ามี) -->
                                    <?php if(!empty($b['qr_code'])): ?>
                                    <div class="border-t border-gray-100 mt-4 pt-3 flex items-center gap-3">
                                        <!-- QR Button -->
                                        <div class="flex-1">
                                            <button onclick="event.stopPropagation(); showQRModal('<?= htmlspecialchars($b['qr_code']) ?>', '<?= htmlspecialchars(addslashes($b['bank_name'])) ?>', '<?= htmlspecialchars(addslashes($b['account_number'])) ?>');"
                                                    class="w-full bg-red-600 hover:from-green-600  text-white font-bold py-2.5 px-4 rounded-full transition-all transform hover:scale-[1.02] shadow-md  flex items-center justify-center gap-2 text-sm">
                                                <span class="material-symbols-outlined text-[18px]">qr_code_scanner</span>
                                                <span>สแกน QR Code</span>
                                            </button>
                                        </div>
                                    </div>
                                    <?php endif; ?>

                                </div>
                                <?php endforeach; ?>
                            <?php else: ?>
                            <div class="text-center py-8 border-2 border-dashed border-gray-200 rounded-xl text-gray-400">
                                <span class="material-symbols-outlined text-3xl mb-2 block opacity-50">account_balance_wallet</span>
                                ไม่พบข้อมูลบัญชีธนาคาร
                            </div>
                            <?php endif; ?>
                        </div>
                    </div>

                    <!-- Divider -->
                    <div class="border-t border-gray-100"></div>

                    <!-- Upload Slip -->
                    <div>
                        <h3 class="font-bold text-gray-900 mb-4 flex items-center gap-2">
                            <span class="material-symbols-outlined text-[#e60000] text-xl">upload_file</span>
                            แนบสลิปโอนเงิน
                        </h3>

                        <!-- Drop Zone -->
                        <form method="POST" enctype="multipart/form-data" id="slip-form">
                            <input type="hidden" name="action" value="upload_slip">
                            <label id="drop-zone" class="block cursor-pointer group">
                                <div id="drop-inner"
                                     class="w-full border-2 border-dashed border-gray-200 rounded-[18px] p-8 text-center group-hover:border-[#e60000] group-hover:bg-red-50/30 transition-all">
                                    <span class="material-symbols-outlined text-4xl text-gray-300 group-hover:text-[#e60000] transition-colors mb-3 block">cloud_upload</span>
                                    <p class="font-bold text-gray-700 text-sm mb-1">คลิกเพื่อเลือกไฟล์</p>
                                    <p class="text-xs text-gray-400">รองรับ JPG, PNG, PDF (ขนาดไม่เกิน 10MB)</p>
                                    <p id="file-name" class="text-xs text-[#e60000] font-bold mt-3 hidden"></p>
                                </div>
                                <input type="file" name="slip" id="slip-input" accept="image/*,.pdf" class="hidden" required>
                            </label>

                            <!-- Preview (hidden until file selected) -->
                            <div id="img-preview-wrap" class="hidden mt-4 relative">
                                <img id="img-preview" class="w-full rounded-xl border border-gray-200 object-contain max-h-48">
                                <button type="button" onclick="clearFile()"
                                        class="absolute top-2 right-2 w-8 h-8 bg-gray-900/60 text-white rounded-full flex items-center justify-center hover:bg-gray-900">
                                    <span class="material-symbols-outlined text-sm">close</span>
                                </button>
                            </div>

                            <button type="submit" id="submit-btn"
                                    class="hidden mt-4 w-full bg-[#e60000] hover:bg-red-700 text-white font-bold py-4 rounded-full shadow-lg shadow-red-500/20 transition-all transform hover:-translate-y-0.5 flex items-center justify-center gap-2">
                                <span class="material-symbols-outlined">check_circle</span>
                                ยืนยันแนบสลิปนี้
                            </button>
                        </form>
                    </div>
                </div>
            </div>

            <!-- Bottom Buttons -->
            <div class="flex flex-col sm:flex-row gap-3">
                <a href="order-detail.php?id=<?= $order_id ?>"
                   class="flex-1 bg-white border border-gray-200 hover:bg-gray-50 text-gray-700 font-bold py-4 rounded-full transition-all flex justify-center items-center gap-2">
                    <span class="material-symbols-outlined">receipt_long</span> ดูรายละเอียด Order
                </a>
                <a href="index.php"
                   class="flex-1 bg-gray-100 hover:bg-gray-200 text-gray-700 font-bold py-4 rounded-full transition-all flex justify-center items-center gap-2">
                    <span class="material-symbols-outlined">home</span> กลับหน้าแรก
                </a>
            </div>

        </div>
    </div>

    <!-- ========================================== -->
    <!-- QR Code Modal (Full Screen) -->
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
                <!-- Decorative Pattern -->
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

<!-- Toast -->
<div id="toast" class="fixed bottom-8 left-1/2 -translate-x-1/2 bg-gray-900 text-white px-6 py-3 rounded-full shadow-2xl z-50 hidden items-center gap-2 text-sm font-bold">
    <span class="material-symbols-outlined text-green-400">check_circle</span>
    คัดลอกเลขบัญชีแล้ว
</div>

<script>
// ========================================
// Toast Notification (Copy Account)
// ========================================
function showCopiedToast() {
    const t = document.getElementById('toast');
    t.classList.remove('hidden'); t.classList.add('flex');
    clearTimeout(window._t);
    window._t = setTimeout(() => { t.classList.add('hidden'); t.classList.remove('flex'); }, 2500);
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
// File Preview (Slip Upload)
// ========================================
const slipInput  = document.getElementById('slip-input');
const fileNameEl = document.getElementById('file-name');
const previewWrap = document.getElementById('img-preview-wrap');
const previewImg = document.getElementById('img-preview');
const submitBtn  = document.getElementById('submit-btn');
const dropInner  = document.getElementById('drop-inner');

slipInput.addEventListener('change', function () {
    const file = this.files[0];
    if (!file) return;

    fileNameEl.textContent = '📎 ' + file.name;
    fileNameEl.classList.remove('hidden');
    submitBtn.classList.remove('hidden');

    if (file.type.startsWith('image/')) {
        const reader = new FileReader();
        reader.onload = e => {
            previewImg.src = e.target.result;
            previewWrap.classList.remove('hidden');
            dropInner.classList.add('hidden');
        };
        reader.readAsDataURL(file);
    } else {
        // PDF: show icon
        previewWrap.classList.add('hidden');
    }
});

function clearFile() {
    slipInput.value = '';
    fileNameEl.classList.add('hidden');
    previewWrap.classList.add('hidden');
    submitBtn.classList.add('hidden');
    dropInner.classList.remove('hidden');
}

// Drag & Drop
const dropZone = document.getElementById('drop-zone');
['dragenter','dragover'].forEach(e => {
    dropZone.addEventListener(e, ev => { ev.preventDefault(); dropInner.classList.add('border-[#e60000]','bg-red-50/30'); });
});
['dragleave','drop'].forEach(e => {
    dropZone.addEventListener(e, ev => { ev.preventDefault(); dropInner.classList.remove('border-[#e60000]','bg-red-50/30'); });
});
dropZone.addEventListener('drop', function(ev) {
    const files = ev.dataTransfer.files;
    if (files.length) {
        slipInput.files = files;
        slipInput.dispatchEvent(new Event('change'));
    }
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