<?php
// GPFF/admin/modules/bank/index.php
session_start();
require_once '../../../config/database.php';
require_once '../../includes/header.php';

// Check Auth
if (!isset($_SESSION['admin_id'])) { header("Location: ../../login.php"); exit(); }

// Fetch All Banks
$stmt = $pdo->query("SELECT * FROM shop_bank_accounts ORDER BY is_active DESC, id ASC");
$banks = $stmt->fetchAll(PDO::FETCH_ASSOC);
?>

<div class="p-6 bg-[#f8fafc] min-h-screen">
    
    <div class="flex justify-between items-center mb-8">
        <div>
            <h1 class="text-2xl font-black text-gray-800 tracking-tight">บัญชีรับเงิน (Bank Accounts)</h1>
            <p class="text-sm text-gray-500 font-medium mt-1">จัดการบัญชีธนาคารสำหรับรับชำระเงิน</p>
        </div>
        <a href="form.php" class="bg-[#e60000] hover:bg-[#cc0000] text-white px-6 py-3 rounded-full font-bold shadow-lg shadow-red-500/30 transition-all flex items-center gap-2 transform hover:-translate-y-0.5">
            <span class="material-symbols-outlined">add</span> เพิ่มบัญชีใหม่
        </a>
    </div>

    <div class="bg-white p-8 rounded-[24px] shadow-[0_4px_20px_rgba(0,0,0,0.03)] border-none mb-8">
        <div class="grid grid-cols-1 md:grid-cols-2 gap-6">
            <div class="md:col-span-1">
                <label class="text-xs font-bold text-gray-400 uppercase tracking-wider mb-2 block ml-4">ค้นหา</label>
                <div class="relative">
                    <span class="material-symbols-outlined absolute left-4 top-3.5 text-gray-400">search</span>
                    <input type="text" id="searchInput" onkeyup="filterTable()" 
                           placeholder="ชื่อธนาคาร, เลขบัญชี, ชื่อบัญชี..." 
                           class="w-full bg-gray-100 border-none rounded-full pl-12 pr-6 py-3 text-sm font-medium text-gray-700 placeholder-gray-400 focus:ring-2 focus:ring-[#e60000] focus:bg-white transition-all outline-none">
                </div>
            </div>
            <div>
                <label class="text-xs font-bold text-gray-400 uppercase tracking-wider mb-2 block ml-4">สถานะ</label>
                <div class="relative">
                    <select id="filterStatus" onchange="filterTable()" 
                            class="w-full bg-gray-100 border-none rounded-full px-6 py-3 text-sm font-medium text-gray-700 focus:ring-2 focus:ring-[#e60000] focus:bg-white transition-all outline-none appearance-none cursor-pointer">
                        <option value="">ทั้งหมด</option>
                        <option value="active">ใช้งานอยู่</option>
                        <option value="inactive">ปิดใช้งาน</option>
                    </select>
                    <span class="material-symbols-outlined absolute right-4 top-3.5 text-gray-400 pointer-events-none">expand_more</span>
                </div>
            </div>
        </div>
    </div>

    <div class="bg-white rounded-[24px] shadow-[0_4px_20px_rgba(0,0,0,0.03)] border-none overflow-hidden flex flex-col min-h-[400px]">
        <div class="overflow-x-auto">
            <table class="w-full text-left border-collapse">
                <thead class="bg-gray-50/50 border-b border-gray-100">
                    <tr>
                        <th class="p-5 text-xs font-extrabold text-gray-400 uppercase tracking-wider pl-8">ธนาคาร</th>
                        <th class="p-5 text-xs font-extrabold text-gray-400 uppercase tracking-wider">ชื่อบัญชี</th>
                        <th class="p-5 text-xs font-extrabold text-gray-400 uppercase tracking-wider">เลขที่บัญชี</th>
                        <th class="p-5 text-xs font-extrabold text-gray-400 uppercase tracking-wider text-center">QR Code</th>
                        <th class="p-5 text-xs font-extrabold text-gray-400 uppercase tracking-wider text-center">สถานะ</th>
                        <th class="p-5 text-xs font-extrabold text-gray-400 uppercase tracking-wider text-right pr-8">จัดการ</th>
                    </tr>
                </thead>
                <tbody id="bankTableBody" class="divide-y divide-gray-50">
                    <?php if(empty($banks)): ?>
                    <tr><td colspan="5" class="p-12 text-center text-gray-400 flex flex-col items-center justify-center">
                        <span class="material-symbols-outlined text-4xl mb-2 text-gray-300">account_balance</span>
                        <p class="font-medium mt-2">ยังไม่มีข้อมูลบัญชีธนาคาร</p>
                    </td></tr>
                    <?php endif; ?>

                    <?php foreach($banks as $b): 
                        $statusClass = $b['is_active'] ? 'bg-emerald-100 text-emerald-700' : 'bg-gray-100 text-gray-400';
                        $statusText = $b['is_active'] ? 'Active' : 'Inactive';
                    ?>
                    <tr class="hover:bg-gray-50/80 transition-colors group bank-row" data-name="<?php echo $b['bank_name'].' '.$b['account_name'].' '.$b['account_number']; ?>" data-status="<?php echo $b['is_active'] ? 'active' : 'inactive'; ?>">
                        <td class="p-5 pl-8">
                            <div class="flex items-center gap-4">
                                <div class="w-12 h-12 rounded-2xl bg-gray-100 overflow-hidden border border-gray-100 shrink-0 flex items-center justify-center">
                                    <?php if($b['logo']): ?>
                                        <img src="../../../<?php echo $b['logo']; ?>" class="w-full h-full object-cover">
                                    <?php else: ?>
                                        <span class="material-symbols-outlined text-gray-400">account_balance</span>
                                    <?php endif; ?>
                                </div>
                                <div>
                                    <p class="text-sm font-bold text-gray-800 line-clamp-1"><?php echo htmlspecialchars($b['bank_name']); ?></p>
                                    <?php if($b['branch']): ?>
                                    <p class="text-[10px] text-gray-400 mt-0.5">สาขา: <?php echo htmlspecialchars($b['branch']); ?></p>
                                    <?php endif; ?>
                                </div>
                            </div>
                        </td>
                        <td class="p-5 text-gray-600 font-medium text-sm"><?php echo htmlspecialchars($b['account_name']); ?></td>
                        <td class="p-5">
                            <span class="font-mono font-bold text-gray-800 tracking-wider text-sm bg-gray-50 px-2 py-1 rounded-md border border-gray-100">
                                <?php echo htmlspecialchars($b['account_number']); ?>
                            </span>
                        </td>
                        <td class="p-5 text-center">
                            <?php if($b['qr_code']): ?>
                                <button onclick="showQR('<?php echo $b['qr_code']; ?>', '<?php echo htmlspecialchars($b['bank_name']); ?>')" 
                                        class="inline-flex items-center gap-1 px-3 py-1.5 rounded-full bg-green-100 text-green-700 hover:bg-green-200 transition-all text-xs font-bold">
                                    <span class="material-symbols-outlined text-[16px]">qr_code_scanner</span>
                                    ดู QR
                                </button>
                            <?php else: ?>
                                <span class="text-xs text-gray-400 italic">ไม่มี QR</span>
                            <?php endif; ?>
                        </td>
                        <td class="p-5 text-center">
                            <span class="px-3 py-1 rounded-full text-[10px] font-black uppercase tracking-wide <?php echo $statusClass; ?>">
                                <?php echo $statusText; ?>
                            </span>
                        </td>
                        <td class="p-5 text-right pr-8">
                            <div class="flex items-center justify-end gap-2  group-hover:opacity-100 transition-opacity">
                                <a href="form.php?id=<?php echo $b['id']; ?>" class="w-9 h-9 rounded-full bg-gray-100 flex items-center justify-center text-gray-500 hover:bg-[#e60000] hover:text-white transition-all shadow-sm">
                                    <span class="material-symbols-outlined text-[18px]">edit</span>
                                </a>
                                <button onclick="deleteBank(<?php echo $b['id']; ?>)" class="w-9 h-9 rounded-full bg-gray-100 flex items-center justify-center text-gray-500 hover:bg-red-500 hover:text-white transition-all shadow-sm">
                                    <span class="material-symbols-outlined text-[18px]">delete</span>
                                </button>
                            </div>
                        </td>
                    </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>
        <div class="p-6 border-t border-gray-100 text-right">
            <span class="text-xs font-medium text-gray-400 bg-gray-100 px-3 py-1 rounded-full">Total: <?php echo count($banks); ?> Accounts</span>
        </div>
    </div>
</div>

<!-- QR Code Modal -->
<div id="qrModal" class="fixed inset-0 bg-black/60 backdrop-blur-sm z-50 hidden flex items-center justify-center p-4" onclick="closeQR(event)">
    <div class="bg-white rounded-3xl max-w-md w-full p-8 transform transition-all" onclick="event.stopPropagation()">
        <div class="flex justify-between items-center mb-6">
            <h3 class="text-xl font-black text-gray-800 flex items-center gap-2">
                <span class="material-symbols-outlined text-green-500">qr_code_scanner</span>
                QR Code ชำระเงิน
            </h3>
            <button onclick="closeQR(event)" class="w-10 h-10 rounded-full bg-gray-100 hover:bg-gray-200 flex items-center justify-center transition-colors">
                <span class="material-symbols-outlined text-gray-600">close</span>
            </button>
        </div>
        <div class="bg-gradient-to-br from-green-50 to-emerald-50 rounded-2xl p-6 mb-4">
            <img id="qrImage" src="" class="w-full max-w-xs mx-auto rounded-xl shadow-lg border-4 border-white">
        </div>
        <div class="text-center">
            <p id="qrBankName" class="text-sm font-bold text-gray-700 mb-3"></p>
            <button onclick="downloadQR()" class="w-full bg-green-500 hover:bg-green-600 text-white px-6 py-3 rounded-full font-bold transition-all flex items-center justify-center gap-2">
                <span class="material-symbols-outlined">download</span>
                ดาวน์โหลด QR Code
            </button>
        </div>
    </div>
</div>

<script src="https://cdn.jsdelivr.net/npm/sweetalert2@11"></script>
<script>
function filterTable() {
    const search = document.getElementById('searchInput').value.toLowerCase();
    const status = document.getElementById('filterStatus').value;
    const rows = document.querySelectorAll('.bank-row');

    rows.forEach(row => {
        const text = row.dataset.name.toLowerCase();
        const rowStatus = row.dataset.status;
        const matchSearch = text.includes(search);
        const matchStatus = status === '' || rowStatus === status;

        if (matchSearch && matchStatus) row.style.display = '';
        else row.style.display = 'none';
    });
}

function deleteBank(id) {
    Swal.fire({
        title: 'ยืนยันการลบ?',
        text: "ข้อมูลนี้จะถูกลบถาวร",
        icon: 'warning',
        showCancelButton: true,
        confirmButtonColor: '#d33',
        confirmButtonText: 'ลบเลย'
    }).then((result) => {
        if (result.isConfirmed) {
            const formData = new FormData();
            formData.append('action', 'delete');
            formData.append('id', id);
            
            fetch('api.php', { method: 'POST', body: formData })
            .then(res => res.json())
            .then(data => {
                if(data.success) location.reload();
                else Swal.fire('Error', data.message, 'error');
            });
        }
    });
}

let currentQRPath = '';

function showQR(qrPath, bankName) {
    currentQRPath = qrPath;
    document.getElementById('qrImage').src = '../../../' + qrPath;
    document.getElementById('qrBankName').textContent = bankName;
    document.getElementById('qrModal').classList.remove('hidden');
    document.body.style.overflow = 'hidden';
}

function closeQR(event) {
    if (event) event.stopPropagation();
    document.getElementById('qrModal').classList.add('hidden');
    document.body.style.overflow = 'auto';
}

function downloadQR() {
    const link = document.createElement('a');
    link.href = '../../../' + currentQRPath;
    link.download = 'QR_Code_' + Date.now() + '.png';
    link.click();
}

// Close modal on ESC key
document.addEventListener('keydown', (e) => {
    if (e.key === 'Escape') closeQR(e);
});
</script>

<?php require_once '../../includes/footer.php'; ?>