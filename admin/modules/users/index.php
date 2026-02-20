<?php
// admin/modules/users/index.php
session_start();
require_once '../../../config/database.php';
require_once '../../includes/header.php';

// Check Auth
if (!isset($_SESSION['admin_logged_in'])) { header("Location: ../../login.php"); exit(); }

// Get Stats
try {
    $stmt = $pdo->query("SELECT 
        COUNT(*) as total,
        SUM(CASE WHEN oauth_provider = 'google' OR oauth_provider = 'both' THEN 1 ELSE 0 END) as google_users,
        SUM(CASE WHEN oauth_provider = 'line' OR oauth_provider = 'both' THEN 1 ELSE 0 END) as line_users,
        SUM(CASE WHEN oauth_provider = 'normal' THEN 1 ELSE 0 END) as email_users,
        SUM(CASE WHEN is_verified = 1 THEN 1 ELSE 0 END) as verified_users
    FROM users");
    $stats = $stmt->fetch(PDO::FETCH_ASSOC);
} catch (Exception $e) {
    $stats = ['total' => 0, 'google_users' => 0, 'line_users' => 0, 'email_users' => 0, 'verified_users' => 0];
}
?>

<div class="p-6 bg-[#f8fafc] min-h-screen">
    
    <!-- Header -->
    <div class="flex justify-between items-center mb-2">
        <div>
            <h1 class="text-2xl font-black text-gray-800 tracking-tight">จัดการผู้ใช้งาน (Users)</h1>
            <p class="text-sm text-gray-500 font-medium mt-1">รายชื่อสมาชิกและร้านค้าในระบบ</p>
        </div>
        <a href="form.php" class="bg-[#e60000] hover:bg-[#cc0000] text-white px-6 py-3 rounded-full font-bold shadow-lg transition-all flex items-center gap-2 transform hover:-translate-y-0.5">
            <span class="material-symbols-outlined">person_add</span> เพิ่มสมาชิกใหม่
        </a>
    </div>


    <!-- Stats Cards - Clickable! (GP Theme) -->
    <div class="grid grid-cols-1 md:grid-cols-5 gap-4 mb-6 mt-6">
        <!-- Card: ทั้งหมด -->
        <div onclick="filterByCard('all')" id="card-all" 
             class="bg-white rounded-[24px] shadow-[0_4px_20px_rgba(0,0,0,0.03)] p-5 cursor-pointer transition-all hover:shadow-[0_8px_30px_rgba(0,0,0,0.12)] hover:-translate-y-1">
            <div class="flex items-center justify-between">
                <div>
                    <p class="text-xs font-bold text-gray-400 uppercase tracking-wider">ทั้งหมด</p>
                    <p class="text-2xl font-black text-gray-800 mt-1"><?php echo number_format($stats['total']); ?></p>
                </div>
                <div class="w-12 h-12 bg-gray-100 rounded-full flex items-center justify-center transition-all">
                    <span class="material-symbols-outlined text-gray-500 text-xl">group</span>
                </div>
            </div>
        </div>

        <!-- Card: Google -->
        <div onclick="filterByCard('google')" id="card-google" 
             class="bg-white rounded-[24px] shadow-[0_4px_20px_rgba(0,0,0,0.03)] p-5 cursor-pointer transition-all hover:shadow-[0_8px_30px_rgba(66,133,244,0.15)] hover:-translate-y-1">
            <div class="flex items-center justify-between">
                <div>
                    <p class="text-xs font-bold text-gray-400 uppercase tracking-wider">Google</p>
                    <p class="text-2xl font-black text-blue-600 mt-1"><?php echo number_format($stats['google_users']); ?></p>
                </div>
                <div class="w-12 h-12 bg-blue-50 rounded-full flex items-center justify-center transition-all">
                    <svg class="w-6 h-6" viewBox="0 0 24 24">
                        <path fill="#4285F4" d="M22.56 12.25c0-.78-.07-1.53-.2-2.25H12v4.26h5.92c-.26 1.37-1.04 2.53-2.21 3.31v2.77h3.57c2.08-1.92 3.28-4.74 3.28-8.09z"/>
                        <path fill="#34A853" d="M12 23c2.97 0 5.46-.98 7.28-2.66l-3.57-2.77c-.98.66-2.23 1.06-3.71 1.06-2.86 0-5.29-1.93-6.16-4.53H2.18v2.84C3.99 20.53 7.7 23 12 23z"/>
                        <path fill="#FBBC05" d="M5.84 14.09c-.22-.66-.35-1.36-.35-2.09s.13-1.43.35-2.09V7.07H2.18C1.43 8.55 1 10.22 1 12s.43 3.45 1.18 4.93l2.85-2.22.81-.62z"/>
                        <path fill="#EA4335" d="M12 5.38c1.62 0 3.06.56 4.21 1.64l3.15-3.15C17.45 2.09 14.97 1 12 1 7.7 1 3.99 3.47 2.18 7.07l3.66 2.84c.87-2.6 3.3-4.53 6.16-4.53z"/>
                    </svg>
                </div>
            </div>
        </div>

        <!-- Card: LINE -->
        <div onclick="filterByCard('line')" id="card-line" 
             class="bg-white rounded-[24px] shadow-[0_4px_20px_rgba(0,0,0,0.03)] p-5 cursor-pointer transition-all hover:shadow-[0_8px_30px_rgba(6,199,85,0.15)] hover:-translate-y-1">
            <div class="flex items-center justify-between">
                <div>
                    <p class="text-xs font-bold text-gray-400 uppercase tracking-wider">LINE</p>
                    <p class="text-2xl font-black text-green-600 mt-1"><?php echo number_format($stats['line_users']); ?></p>
                </div>
                <div class="w-12 h-12 bg-green-50 rounded-full flex items-center justify-center transition-all">
                    <svg class="w-6 h-6 fill-green-600" viewBox="0 0 24 24">
                        <path d="M19.365 9.863c.349 0 .63.285.63.631 0 .345-.281.63-.63.63H17.61v1.125h1.755c.349 0 .63.283.63.63 0 .344-.281.629-.63.629h-2.386c-.345 0-.627-.285-.627-.629V8.108c0-.345.282-.63.63-.63h2.386c.346 0 .627.285.627.63 0 .349-.281.63-.63.63H17.61v1.125h1.755zm-3.855 3.016c0 .27-.174.51-.432.596-.064.021-.133.031-.199.031-.211 0-.391-.09-.51-.25l-2.443-3.317v2.94c0 .344-.279.629-.631.629-.346 0-.626-.285-.626-.629V8.108c0-.27.173-.51.43-.595.06-.023.136-.033.194-.033.195 0 .375.104.495.254l2.462 3.33V8.108c0-.345.282-.63.63-.63.345 0 .63.285.63.63v4.771zm-5.741 0c0 .344-.282.629-.631.629-.345 0-.627-.285-.627-.629V8.108c0-.345.282-.63.63-.63.346 0 .628.285.628.63v4.771zm-2.466.629H4.917c-.345 0-.63-.285-.63-.629V8.108c0-.345.285-.63.63-.63.348 0 .63.285.63.63v4.141h1.756c.348 0 .629.283.629.63 0 .344-.282.629-.629.629M24 10.314C24 4.943 18.615.572 12 .572S0 4.943 0 10.314c0 4.811 4.27 8.842 10.035 9.608.391.082.923.258 1.058.59.12.301.079.766.038 1.08l-.164 1.02c-.045.301-.24 1.186 1.049.645 1.291-.539 6.916-4.078 9.436-6.975C23.176 14.393 24 12.458 24 10.314"/>
                    </svg>
                </div>
            </div>
        </div>

        <!-- Card: Email (เปลี่ยนเป็นสีแดง GP) -->
        <div onclick="filterByCard('normal')" id="card-normal" 
             class="bg-white rounded-[24px] shadow-[0_4px_20px_rgba(0,0,0,0.03)] p-5 cursor-pointer transition-all hover:shadow-[0_8px_30px_rgba(230,0,0,0.15)] hover:-translate-y-1">
            <div class="flex items-center justify-between">
                <div>
                    <p class="text-xs font-bold text-gray-400 uppercase tracking-wider">Email</p>
                    <p class="text-2xl font-black text-[#e60000] mt-1"><?php echo number_format($stats['email_users']); ?></p>
                </div>
                <div class="w-12 h-12 bg-red-50 rounded-full flex items-center justify-center transition-all">
                    <span class="material-symbols-outlined text-[#e60000] text-xl">mail</span>
                </div>
            </div>
        </div>

        <!-- Card: Verified -->
        <div onclick="filterByCard('verified')" id="card-verified" 
             class="bg-white rounded-[24px] shadow-[0_4px_20px_rgba(0,0,0,0.03)] p-5 cursor-pointer transition-all hover:shadow-[0_8px_30px_rgba(16,185,129,0.15)] hover:-translate-y-1">
            <div class="flex items-center justify-between">
                <div>
                    <p class="text-xs font-bold text-gray-400 uppercase tracking-wider">Verified</p>
                    <p class="text-2xl font-black text-emerald-600 mt-1"><?php echo number_format($stats['verified_users']); ?></p>
                </div>
                <div class="w-12 h-12 bg-emerald-50 rounded-full flex items-center justify-center transition-all">
                    <span class="material-symbols-outlined text-emerald-600 text-xl">check</span>
                </div>
            </div>
        </div>
    </div>

    <!-- Filters -->
    <div class="bg-white p-8 rounded-[24px] shadow-[0_4px_20px_rgba(0,0,0,0.03)] border-none mb-8">
        <div class="grid grid-cols-1 md:grid-cols-4 gap-6">
            
            <div>
                <label class="text-xs font-bold text-gray-400 uppercase tracking-wider mb-2 block ml-4">ค้นหา</label>
                <div class="relative">
                    <span class="material-symbols-outlined absolute left-4 top-3.5 text-gray-400">search</span>
                    <input type="text" id="searchInput" 
                           onkeyup="handleSearch()"
                           placeholder="ชื่อ, อีเมล, เบอร์โทร..." 
                           class="w-full bg-gray-100 border-none rounded-full pl-12 pr-6 py-3 text-sm font-medium text-gray-700 placeholder-gray-400 focus:ring-2 focus:ring-[#e60000] focus:bg-white transition-all outline-none">
                </div>
            </div>

            <div>
                <label class="text-xs font-bold text-gray-400 uppercase tracking-wider mb-2 block ml-4">ประเภทสมาชิก</label>
                <div class="relative">
                    <select id="filterRole" onchange="handleSearch()" 
                            class="w-full bg-gray-100 border-none rounded-full px-6 py-3 text-sm font-medium text-gray-700 focus:ring-2 focus:ring-[#e60000] focus:bg-white transition-all outline-none appearance-none cursor-pointer">
                        <option value="">ทั้งหมด</option>
                        <option value="buyer">ผู้ซื้อ (Buyer)</option>
                        <option value="seller">ผู้ขาย (Seller)</option>
                    </select>
                    <span class="material-symbols-outlined absolute right-4 top-3.5 text-gray-400 pointer-events-none">expand_more</span>
                </div>
            </div>

            <div>
                <label class="text-xs font-bold text-gray-400 uppercase tracking-wider mb-2 block ml-4">วิธีสมัคร</label>
                <div class="relative">
                    <select id="filterOAuth" onchange="handleSearch()" 
                            class="w-full bg-gray-100 border-none rounded-full px-6 py-3 text-sm font-medium text-gray-700 focus:ring-2 focus:ring-[#e60000] focus:bg-white transition-all outline-none appearance-none cursor-pointer">
                        <option value="">ทั้งหมด</option>
                        <option value="normal">📧 Email/Password</option>
                        <option value="google">🔵 Google</option>
                        <option value="line">🟢 LINE</option>
                        <option value="both">🔵🟢 Google + LINE</option>
                    </select>
                    <span class="material-symbols-outlined absolute right-4 top-3.5 text-gray-400 pointer-events-none">expand_more</span>
                </div>
            </div>

            <div>
                <label class="text-xs font-bold text-gray-400 uppercase tracking-wider mb-2 block ml-4">สถานะยืนยันตัวตน</label>
                <div class="relative">
                    <select id="filterStatus" onchange="handleSearch()" 
                            class="w-full bg-gray-100 border-none rounded-full px-6 py-3 text-sm font-medium text-gray-700 focus:ring-2 focus:ring-[#e60000] focus:bg-white transition-all outline-none appearance-none cursor-pointer">
                        <option value="">ทั้งหมด</option>
                        <option value="1">✅ Verified</option>
                        <option value="0">⏳ Pending</option>
                    </select>
                    <span class="material-symbols-outlined absolute right-4 top-3.5 text-gray-400 pointer-events-none">expand_more</span>
                </div>
            </div>
        </div>
    </div>

    <!-- Table -->
    <div class="bg-white rounded-[24px] shadow-[0_4px_20px_rgba(0,0,0,0.03)] border-none overflow-hidden flex flex-col min-h-[400px]">
        <div class="overflow-x-auto">
            <table class="w-full text-left border-collapse">
                <thead class="bg-gray-50/50 border-b border-gray-100">
                    <tr>
                        <th class="p-5 text-xs font-extrabold text-gray-400 uppercase tracking-wider pl-8">ผู้ใช้งาน</th>
                        <th class="p-5 text-xs font-extrabold text-gray-400 uppercase tracking-wider">บทบาท</th>
                        <th class="p-5 text-xs font-extrabold text-gray-400 uppercase tracking-wider">วิธีสมัคร</th>
                        <th class="p-5 text-xs font-extrabold text-gray-400 uppercase tracking-wider">ข้อมูลติดต่อ</th>
                        <th class="p-5 text-xs font-extrabold text-gray-400 uppercase tracking-wider">สถานะ</th>
                        <th class="p-5 text-xs font-extrabold text-gray-400 uppercase tracking-wider text-right pr-8">จัดการ</th>
                    </tr>
                </thead>
                <tbody id="userTableBody" class="divide-y divide-gray-50">
                    <tr><td colspan="6" class="p-10 text-center text-gray-400">กำลังโหลดข้อมูล...</td></tr>
                </tbody>
            </table>
        </div>
        
        <div id="paginationControls" class="p-6 border-t border-gray-100 flex justify-end gap-2 mt-auto"></div>
    </div>
</div>

<script>
let currentPage = 1;
let searchTimer = null;

document.addEventListener('DOMContentLoaded', () => {
    // Set "All" card as active by default (shadow เรียบๆ)
    const allCard = document.getElementById('card-all');
    if (allCard) {
        allCard.classList.add('scale-100', 'shadow-xs');
    }
    
    loadUsers(1);
});

function handleSearch() {
    // Clear active card states when using manual filters
    const cards = ['all', 'google', 'line', 'normal', 'verified'];
    cards.forEach(cardType => {
        const card = document.getElementById(`card-${cardType}`);
        if (card) {
            card.classList.remove('scale-105', 'shadow-[0_12px_40px_rgba(0,0,0,0.2)]');
        }
    });
    
    clearTimeout(searchTimer);
    searchTimer = setTimeout(() => {
        currentPage = 1;
        loadUsers(1);
    }, 500);
}

/**
 * Filter by Stats Card Click
 * @param {string} type - 'all', 'google', 'line', 'normal', 'verified'
 */
function filterByCard(type) {
    // Reset all cards to default state
    const cards = ['all', 'google', 'line', 'normal', 'verified'];
    cards.forEach(cardType => {
        const card = document.getElementById(`card-${cardType}`);
        if (card) {
            // Remove active state (shadow เรียบๆ เดียวกันหมด)
            card.classList.remove('scale-105', 'shadow-[0_12px_40px_rgba(0,0,0,0.2)]');
        }
    });
    
    // Clear search input
    document.getElementById('searchInput').value = '';
    
    // Set active card with simple shadow + scale
    const activeCard = document.getElementById(`card-${type}`);
    if (activeCard) {
        activeCard.classList.add('scale-105', 'shadow-[0_12px_40px_rgba(0,0,0,0.2)]');
    }
    
    // Set filter dropdowns based on card type
    if (type === 'all') {
        // Reset all filters
        document.getElementById('filterRole').value = '';
        document.getElementById('filterOAuth').value = '';
        document.getElementById('filterStatus').value = '';
    } else if (type === 'verified') {
        // Set verified filter
        document.getElementById('filterRole').value = '';
        document.getElementById('filterOAuth').value = '';
        document.getElementById('filterStatus').value = '1';
    } else {
        // Set OAuth filter (google, line, normal)
        document.getElementById('filterRole').value = '';
        document.getElementById('filterOAuth').value = type;
        document.getElementById('filterStatus').value = '';
    }
    
    // Load users with new filter
    currentPage = 1;
    loadUsers(1);
}

function loadUsers(page) {
    const search = document.getElementById('searchInput').value;
    const role = document.getElementById('filterRole').value;
    const oauth = document.getElementById('filterOAuth').value;
    const status = document.getElementById('filterStatus').value;
    
    const tbody = document.getElementById('userTableBody');
    tbody.style.opacity = '0.5';

    const params = new URLSearchParams({
        action: 'fetch',
        page: page,
        search: search,
        role: role,
        oauth: oauth,
        status: status
    });

    fetch(`api.php?${params.toString()}`)
        .then(response => response.json())
        .then(data => {
            if (data.success) {
                renderTable(data.data);
                renderPagination(data.pagination);
                currentPage = page;
            } else {
                alert('Error: ' + data.message);
            }
        })
        .finally(() => {
            tbody.style.opacity = '1';
        });
}

function renderTable(users) {
    const tbody = document.getElementById('userTableBody');
    
    if (users.length === 0) {
        tbody.innerHTML = `
            <tr>
                <td colspan="6" class="p-12 text-center text-gray-400 flex flex-col items-center justify-center">
                    <span class="material-symbols-outlined text-4xl mb-2 text-gray-300">person_off</span>
                    <p class="font-medium mt-2">ไม่พบข้อมูลผู้ใช้งาน</p>
                </td>
            </tr>`;
        return;
    }

    let html = '';
    users.forEach(u => {
        // Role Badge (เปลี่ยนม่วงเป็นแดง GP)
        let roleBadge = u.role === 'seller' 
            ? '<span class="px-3 py-1 rounded-full text-[10px] font-black uppercase tracking-wide bg-red-50 text-[#e60000]">Seller</span>'
            : '<span class="px-3 py-1 rounded-full text-[10px] font-black uppercase tracking-wide bg-blue-50 text-blue-600">Buyer</span>';

        // OAuth Provider Badge
        let oauthBadge = '';
        if (u.oauth_provider === 'google') {
            oauthBadge = '<div class="flex items-center gap-1"><span class="text-xs font-bold text-blue-600">Google</span></div>';
        } else if (u.oauth_provider === 'line') {
            oauthBadge = '<div class="flex items-center gap-1"><span class="text-xs font-bold text-green-600">LINE</span></div>';
        } else if (u.oauth_provider === 'both') {
            oauthBadge = '<div class="flex items-center gap-1"><span class="text-xs font-bold text-gray-700">Google / LINE</span></div>';
        } else {
            oauthBadge = '<div class="flex items-center gap-1"><span class="text-xs font-medium text-gray-500">Email</span></div>';
        }

        // Password Status
        let passwordIcon = u.has_password 
            ? '<span class="material-symbols-outlined text-xs text-emerald-500" title="มี Password">lock</span>'
            : '<span class="material-symbols-outlined text-xs text-amber-500" title="ไม่มี Password">lock_open</span>';

        // Status Badge (Pill style แบบ Role)
        let verifiedBadge = u.is_verified == 1
            ? '<span class="px-3 py-1 rounded-full text-[10px] font-black uppercase tracking-wide bg-emerald-100 text-emerald-700 inline-flex items-center gap-1"> Verified</span>'
            : '<span class="px-3 py-1 rounded-full text-[10px] font-black uppercase tracking-wide bg-amber-100 text-amber-700 inline-flex items-center gap-1"> Pending</span>';

        // Shop Name (เปลี่ยนม่วงเป็นแดง GP)
        let shopName = u.role === 'seller' && u.shop_name 
            ? `<div class="text-xs text-[#e60000] font-bold mt-1"> ${u.shop_name}</div>` 
            : '';

        html += `
        <tr class="hover:bg-gray-50/80 transition-colors group">
            <td class="p-5 pl-8">
                <div class="flex items-center gap-4">
                    <div class="relative">
                        <div class="w-12 h-12 rounded-full bg-gray-100 overflow-hidden border border-gray-100 shrink-0 shadow-sm">
                            <img src="${u.avatar.startsWith('http://') || u.avatar.startsWith('https://') ? u.avatar : '../../../' + u.avatar}" class="w-full h-full object-cover" 
                                 onerror="this.src='../../../assets/images/no-image.png'">
                        </div>
                    </div>
                    <div>
                        <p class="text-sm font-bold text-gray-800">${u.name}</p>
                        ${shopName}
                    </div>
                </div>
            </td>
            <td class="p-5">
                ${roleBadge}
            </td>
            <td class="p-5">
                <div class="flex items-center gap-2">
                    ${oauthBadge}
                    ${passwordIcon}
                </div>
            </td>
            <td class="p-5">
                <div class="flex flex-col gap-1">
                    <div class="text-xs text-gray-500 flex items-center gap-1.5">
                        <span class="material-symbols-outlined text-[14px]">mail</span> ${u.email}
                    </div>
                    ${u.phone ? `<div class="text-xs text-gray-500 flex items-center gap-1.5"><span class="material-symbols-outlined text-[14px]">call</span> ${u.phone}</div>` : ''}
                </div>
            </td>
            <td class="p-5">
                ${verifiedBadge}
            </td>
            <td class="p-5 text-right pr-8">
                <div class="flex items-center justify-end gap-2">
                    <a href="form.php?id=${u.id}" class="w-9 h-9 rounded-full bg-gray-100 flex items-center justify-center text-gray-500 hover:bg-[#e60000] hover:text-white transition-all shadow-sm">
                        <span class="material-symbols-outlined text-[18px]">edit</span>
                    </a>
                    <button onclick="deleteUser(${u.id})" class="w-9 h-9 rounded-full bg-gray-100 flex items-center justify-center text-gray-500 hover:bg-red-500 hover:text-white transition-all shadow-sm">
                        <span class="material-symbols-outlined text-[18px]">delete</span>
                    </button>
                </div>
            </td>
        </tr>`;
    });
    tbody.innerHTML = html;
}

function renderPagination(pg) {
    const container = document.getElementById('paginationControls');
    let html = '';

    if (pg.total_pages > 1) {
        html += `<button onclick="loadUsers(${pg.current_page - 1})" 
                 class="px-4 py-2 rounded-full text-sm font-bold transition-all ${pg.current_page > 1 ? 'bg-white text-gray-500 border border-gray-200 hover:bg-gray-50 shadow-sm' : 'bg-gray-50 text-gray-300 border border-gray-100 cursor-not-allowed'}" 
                 ${pg.current_page <= 1 ? 'disabled' : ''}>Prev</button>`;

        let startPage = Math.max(1, pg.current_page - 2);
        let endPage = Math.min(pg.total_pages, startPage + 4);
        if (endPage - startPage < 4) startPage = Math.max(1, endPage - 4);

        for (let i = startPage; i <= endPage; i++) {
            let activeClass = i === pg.current_page 
                ? 'bg-[#e60000] text-white shadow-lg shadow-red-500/30 border border-[#e60000]' 
                : 'bg-white text-gray-500 border border-gray-200 hover:bg-gray-50';
            html += `<button onclick="loadUsers(${i})" class="w-9 h-9 rounded-full text-sm font-bold ml-1 transition-all ${activeClass}">${i}</button>`;
        }

        html += `<button onclick="loadUsers(${pg.current_page + 1})" 
                 class="px-4 py-2 rounded-full text-sm font-bold ml-1 transition-all ${pg.current_page < pg.total_pages ? 'bg-white text-gray-500 border border-gray-200 hover:bg-gray-50 shadow-sm' : 'bg-gray-50 text-gray-300 border border-gray-100 cursor-not-allowed'}" 
                 ${pg.current_page >= pg.total_pages ? 'disabled' : ''}>Next</button>`;
    }
    
    html += `<div class="flex items-center ml-4 text-xs font-medium text-gray-400 bg-gray-100 px-3 py-1 rounded-full">หน้า ${pg.current_page}/${pg.total_pages}</div>`;
    container.innerHTML = html;
}

function deleteUser(id) {
    if(confirm('ยืนยันการลบผู้ใช้งานนี้? ข้อมูลร้านค้าและสินค้าจะถูกลบไปด้วย')) {
        fetch('api.php?action=delete', {
            method: 'POST',
            headers: {'Content-Type': 'application/x-www-form-urlencoded'},
            body: 'id=' + id
        }).then(res => res.json()).then(data => {
            if(data.success) {
                alert('ลบสำเร็จ');
                loadUsers(currentPage);
            } else {
                alert(data.message);
            }
        });
    }
}
</script>

<?php require_once '../../includes/footer.php'; ?>