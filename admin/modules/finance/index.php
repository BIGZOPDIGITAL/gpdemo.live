<?php
// GP.Parts Admin - finance/index.php
session_start();
require_once '../../../config/database.php';
require_once '../../includes/header.php';

// Check Auth
if (!isset($_SESSION['admin_id'])) { header("Location: ../../login.php"); exit(); }
?>

<div class="p-6 bg-[#f8fafc] min-h-screen font-sans">
    
    <div class="flex flex-col md:flex-row justify-between items-start md:items-center gap-4 mb-8">
        <div>
            <h1 class="text-2xl font-black text-gray-800 tracking-tight">รายการเบิกจ่าย (Payouts)</h1>
            <p class="text-sm text-gray-500 font-medium mt-1">จัดการการโอนเงินให้ร้านค้า แยกตามออเดอร์</p>
        </div>
        <button onclick="loadPayouts(1)" class="bg-gray-800 hover:bg-black text-white px-5 py-2.5 rounded-full font-bold shadow-xs transition-all flex items-center gap-2 transform hover:-translate-y-0.5 text-sm">
            <span class="material-symbols-outlined">refresh</span> รีเฟรช
        </button>
    </div>

    <div class="bg-white p-6 rounded-[24px] shadow-[0_4px_20px_rgba(0,0,0,0.03)] border-none mb-8">
        <div class="grid grid-cols-1 md:grid-cols-4 gap-4">
            
            <div class="md:col-span-1">
                <label class="text-[10px] font-bold text-gray-400 uppercase tracking-wider mb-2 block ml-2">ค้นหา</label>
                <div class="relative group">
                    <span class="material-symbols-outlined absolute left-3 top-2.5 text-gray-400 group-focus-within:text-[#e60000]">search</span>
                    <input type="text" id="searchInput" onkeyup="handleSearch()"
                           placeholder="เลข Order, ร้านค้า..." 
                           class="w-full bg-gray-50 border-none rounded-full pl-10 pr-4 py-2.5 text-sm font-medium focus:ring-2 focus:ring-[#e60000]">
                </div>
            </div>

            <div>
                <label class="text-[10px] font-bold text-gray-400 uppercase tracking-wider mb-2 block ml-2">สถานะการโอน</label>
                <div class="relative">
                    <select id="statusFilter" onchange="loadPayouts(1)" class="w-full bg-gray-50 border-none rounded-full px-4 py-2.5 text-sm font-medium focus:ring-2 focus:ring-[#e60000] appearance-none cursor-pointer">
                        <option value="pending">⏳ รอโอน (Pending)</option>
                        <option value="paid">✅ โอนแล้ว (Paid)</option>
                        <option value="all">ทั้งหมด (All)</option>
                    </select>
                    <span class="material-symbols-outlined absolute right-3 top-2.5 text-gray-400 pointer-events-none text-lg">expand_more</span>
                </div>
            </div>

            <div class="md:col-span-2">
                <label class="text-[10px] font-bold text-gray-400 uppercase tracking-wider mb-2 block ml-2">ช่วงวันที่ (Order Date)</label>
                <div class="flex gap-2">
                    <input type="date" id="startDate" onchange="loadPayouts(1)" class="w-full bg-gray-50 border-none rounded-full px-4 py-2.5 text-sm font-medium focus:ring-2 focus:ring-[#e60000]">
                    <input type="date" id="endDate" onchange="loadPayouts(1)" class="w-full bg-gray-50 border-none rounded-full px-4 py-2.5 text-sm font-medium focus:ring-2 focus:ring-[#e60000]">
                </div>
            </div>

        </div>
    </div>

    <div class="bg-white rounded-[24px] shadow-[0_4px_20px_rgba(0,0,0,0.03)] border-none overflow-hidden flex flex-col min-h-[400px]">
        <div class="overflow-x-auto">
            <table class="w-full text-left border-collapse">
                <thead class="bg-gray-50/50 border-b border-gray-100">
                    <tr>
                        <th class="p-5 text-xs font-extrabold text-gray-400 uppercase tracking-wider pl-8">Order No. / วันที่</th>
                        <th class="p-5 text-xs font-extrabold text-gray-400 uppercase tracking-wider">ร้านค้า (Seller)</th>
                        <th class="p-5 text-xs font-extrabold text-gray-400 uppercase tracking-wider">บัญชีรับเงิน</th>
                        <th class="p-5 text-xs font-extrabold text-gray-400 uppercase tracking-wider text-right">ยอดโอนสุทธิ</th>
                        <th class="p-5 text-xs font-extrabold text-gray-400 uppercase tracking-wider text-center">สถานะ</th>
                        <th class="p-5 text-xs font-extrabold text-gray-400 uppercase tracking-wider text-right pr-8">จัดการ</th>
                    </tr>
                </thead>
                <tbody id="payoutTableBody" class="divide-y divide-gray-50">
                    <tr><td colspan="6" class="p-10 text-center text-gray-400">กำลังโหลดข้อมูล...</td></tr>
                </tbody>
            </table>
        </div>
        
        <div id="paginationControls" class="p-6 border-t border-gray-100 flex justify-end items-center gap-2 mt-auto"></div>
    </div>
</div>

<script src="https://cdn.jsdelivr.net/npm/sweetalert2@11"></script>
<script>
let currentPage = 1;
let searchTimer = null;

document.addEventListener('DOMContentLoaded', () => {
    loadPayouts(1);
});

function handleSearch() {
    clearTimeout(searchTimer);
    searchTimer = setTimeout(() => {
        currentPage = 1;
        loadPayouts(1);
    }, 500);
}

function loadPayouts(page) {
    const search = document.getElementById('searchInput').value;
    const status = document.getElementById('statusFilter').value;
    const start = document.getElementById('startDate').value;
    const end = document.getElementById('endDate').value;

    const tbody = document.getElementById('payoutTableBody');
    tbody.style.opacity = '0.5';

    const params = new URLSearchParams({
        action: 'fetch_payouts',
        page: page,
        search: search,
        status: status,
        start_date: start,
        end_date: end
    });

    fetch(`api.php?${params.toString()}`)
        .then(response => response.json())
        .then(data => {
            if (data.success) {
                renderTable(data.data);
                renderPagination(data.pagination);
                currentPage = page;
            } else {
                Swal.fire('Error', data.message, 'error');
            }
        })
        .finally(() => {
            tbody.style.opacity = '1';
        });
}

function renderTable(payouts) {
    const tbody = document.getElementById('payoutTableBody');
    
    if (payouts.length === 0) {
        tbody.innerHTML = `
            <tr>
                <td colspan="6" class="p-16 text-center text-gray-400 ">
                    <p class="font-medium">ไม่พบรายการ</p>
                </td>
            </tr>`;
        return;
    }

    let html = '';
    payouts.forEach(p => {
        let statusBadge = '';
        if(p.payout_status == 'pending') {
            statusBadge = `<span class="inline-flex items-center gap-1 bg-amber-50 text-amber-600 px-2.5 py-1 rounded-full text-[10px] font-bold border border-amber-100"><span class="w-1.5 h-1.5 rounded-full bg-amber-500 animate-pulse"></span> รอโอน</span>`;
        } else {
            statusBadge = `<span class="inline-flex items-center gap-1 bg-emerald-50 text-emerald-600 px-2.5 py-1 rounded-full text-[10px] font-bold border border-emerald-100"><span class="material-symbols-outlined text-[12px]">check</span> โอนแล้ว</span>`;
        }

        html += `
        <tr class="hover:bg-gray-50/80 transition-colors group">
            <td class="p-5 pl-8">
                <span class="font-black text-gray-800 text-sm">#${p.order_number}</span>
                <p class="text-[10px] text-gray-400 mt-1">${p.order_date_fmt}</p>
            </td>
            <td class="p-5">
                <div class="flex items-center gap-3">
                    <img src="${p.profile_image}" class="w-8 h-8 rounded-full object-cover border border-gray-100">
                    <div>
                        <p class="font-bold text-gray-800 text-xs">${p.shop_name}</p>
                        <p class="text-[10px] text-gray-400">${p.seller_name}</p>
                    </div>
                </div>
            </td>
            <td class="p-5">
                <div class="text-xs">
                    <p class="font-bold text-gray-600">${p.bank_name || '-'}</p>
                    <p class="font-mono text-gray-500">${p.bank_account_number || '-'}</p>
                </div>
            </td>
            <td class="p-5 text-right">
                <span class="font-black text-[#e60000] text-sm">฿${p.total_payout_fmt}</span>
                <p class="text-[10px] text-gray-400 mt-0.5">(${p.items_count} items)</p>
            </td>
            <td class="p-5 text-center">
                ${statusBadge}
                ${p.payout_date ? `<p class="text-[9px] text-gray-400 mt-1">${p.payout_date_fmt}</p>` : ''}
            </td>
            <td class="p-5 text-right pr-8">
                ${p.payout_status == 'pending' ? 
                `<a href="detail.php?order_id=${p.order_id}&seller_id=${p.seller_id}" class="inline-flex items-center justify-center bg-gray-900 hover:bg-black text-white px-4 py-2 rounded-full text-xs font-bold shadow-sm transition-all gap-1">
                    แจ้งโอน <span class="material-symbols-outlined text-[14px]">arrow_forward</span>
                 </a>` : 
                `<a href="detail.php?order_id=${p.order_id}&seller_id=${p.seller_id}" class="inline-flex items-center justify-center bg-white border border-gray-200 text-gray-500 hover:text-gray-800 px-4 py-2 rounded-full text-xs font-bold transition-all gap-1">
                    ดูรายละเอียด
                 </a>`
                }
            </td>
        </tr>`;
    });
    tbody.innerHTML = html;
}

function renderPagination(pg) {
    const container = document.getElementById('paginationControls');
    if (pg.total_pages <= 1) { container.innerHTML = ''; return; }
    
    let html = `<div class="flex items-center gap-2">`;
    html += `<button onclick="loadPayouts(${pg.current_page - 1})" class="w-8 h-8 rounded-full border border-gray-200 flex items-center justify-center hover:bg-gray-50 ${pg.current_page <= 1 ? 'opacity-50 pointer-events-none' : ''}"><span class="material-symbols-outlined text-sm">chevron_left</span></button>`;
    html += `<span class="text-xs font-bold text-gray-600">หน้า ${pg.current_page} / ${pg.total_pages}</span>`;
    html += `<button onclick="loadPayouts(${pg.current_page + 1})" class="w-8 h-8 rounded-full border border-gray-200 flex items-center justify-center hover:bg-gray-50 ${pg.current_page >= pg.total_pages ? 'opacity-50 pointer-events-none' : ''}"><span class="material-symbols-outlined text-sm">chevron_right</span></button>`;
    html += `</div>`;
    container.innerHTML = html;
}
</script>

<?php require_once '../../includes/footer.php'; ?>