<?php
// admin/modules/analytics-pro/index.php
session_start();
require_once '../../../config/database.php';
require_once '../../includes/header.php';

// Check Auth
if (!isset($_SESSION['admin_logged_in'])) { 
    header("Location: ../../login.php"); 
    exit(); 
}

// Get summary stats (7 days)
$days = 7;

// Total Views
$stmt_views = $pdo->prepare("SELECT COUNT(*) FROM product_views WHERE created_at > DATE_SUB(NOW(), INTERVAL ? DAY)");
$stmt_views->execute([$days]);
$total_views = $stmt_views->fetchColumn();

// Total Clicks
$stmt_clicks = $pdo->prepare("SELECT COUNT(*) FROM product_clicks WHERE created_at > DATE_SUB(NOW(), INTERVAL ? DAY)");
$stmt_clicks->execute([$days]);
$total_clicks = $stmt_clicks->fetchColumn();

// CTR
$ctr = $total_views > 0 ? round(($total_clicks / $total_views) * 100, 2) : 0;

// Total Searches
$stmt_searches = $pdo->prepare("SELECT COUNT(*) FROM search_logs WHERE created_at > DATE_SUB(NOW(), INTERVAL ? DAY)");
$stmt_searches->execute([$days]);
$total_searches = $stmt_searches->fetchColumn();

// Zero Result Searches
$stmt_zero = $pdo->prepare("SELECT COUNT(*) FROM search_logs WHERE result_count = 0 AND created_at > DATE_SUB(NOW(), INTERVAL ? DAY)");
$stmt_zero->execute([$days]);
$zero_results = $stmt_zero->fetchColumn();

// AI Quota
$stmt_quota = $pdo->prepare("SELECT COUNT(*) FROM analytics_ai_logs WHERE DATE(created_at) = CURDATE()");
$stmt_quota->execute();
$ai_used_today = $stmt_quota->fetchColumn();
$ai_quota_limit = 1500;
$ai_remaining = max(0, $ai_quota_limit - $ai_used_today);
?>

<div class="p-6 bg-[#f8fafc] min-h-screen">
    
    <!-- Header -->
    <div class="flex justify-between items-center mb-8">
        <div>
            <h1 class="text-2xl font-black text-gray-800 tracking-tight">📊 Analytics Pro</h1>
            <p class="text-sm text-gray-500 font-medium mt-1">วิเคราะห์พฤติกรรมผู้ใช้และประสิทธิภาพสินค้าด้วย AI • <span class="text-emerald-600 font-bold"><?= $ai_remaining ?>/<?= $ai_quota_limit ?> calls remaining</span></p>
        </div>
        <div class="flex items-center gap-2">
            <button onclick="setDays(7)" id="btn-7" class="px-4 py-2 rounded-full text-sm font-bold bg-[#e60000] text-white shadow-sm shadow-red-500/30 transition-all">7 วัน</button>
            <button onclick="setDays(30)" id="btn-30" class="px-4 py-2 rounded-full text-sm font-bold bg-white text-gray-500 border border-gray-200 hover:bg-gray-50 transition-all">30 วัน</button>
            <button onclick="setDays(90)" id="btn-90" class="px-4 py-2 rounded-full text-sm font-bold bg-white text-gray-500 border border-gray-200 hover:bg-gray-50 transition-all">90 วัน</button>
        </div>
    </div>

    <!-- Stats Cards -->
    <div class="grid grid-cols-1 md:grid-cols-4 gap-6 mb-8">
        <!-- Total Views -->
        <div class="bg-white p-6 rounded-[24px] shadow-[0_4px_20px_rgba(0,0,0,0.03)] border-none">
            <div class="flex items-center justify-between">
                <div>
                    <p class="text-xs font-bold text-gray-400 uppercase tracking-wider mb-2 flex items-center gap-2">
                        Total Views
                        <button onclick="showInfoModal('views')" class="w-5 h-5 rounded-full bg-gray-200 text-gray-500 hover:bg-gray-300 text-xs font-bold flex items-center justify-center transition-all">?</button>
                    </p>
                    <h2 class="text-3xl font-black text-gray-900" id="stat-views"><?= number_format($total_views) ?></h2>
                    <p class="text-xs text-gray-400 mt-2">การดูสินค้าทั้งหมด</p>
                </div>
                <div class="w-14 h-14 rounded-2xl bg-blue-50 flex items-center justify-center">
                    <span class="material-symbols-outlined text-blue-500 text-3xl">visibility</span>
                </div>
            </div>
        </div>

        <!-- Total Clicks -->
        <div class="bg-white p-6 rounded-[24px] shadow-[0_4px_20px_rgba(0,0,0,0.03)] border-none">
            <div class="flex items-center justify-between">
                <div>
                    <p class="text-xs font-bold text-gray-400 uppercase tracking-wider mb-2 flex items-center gap-2">
                        Total Clicks
                        <button onclick="showInfoModal('clicks')" class="w-5 h-5 rounded-full bg-gray-200 text-gray-500 hover:bg-gray-300 text-xs font-bold flex items-center justify-center transition-all">?</button>
                    </p>
                    <h2 class="text-3xl font-black text-gray-900" id="stat-clicks"><?= number_format($total_clicks) ?></h2>
                    <p class="text-xs text-gray-400 mt-2">การคลิกสินค้าทั้งหมด</p>
                </div>
                <div class="w-14 h-14 rounded-2xl bg-purple-50 flex items-center justify-center">
                    <span class="material-symbols-outlined text-purple-500 text-3xl">touch_app</span>
                </div>
            </div>
        </div>

        <!-- CTR -->
        <div class="bg-white p-6 rounded-[24px] shadow-[0_4px_20px_rgba(0,0,0,0.03)] border-none">
            <div class="flex items-center justify-between">
                <div>
                    <p class="text-xs font-bold text-gray-400 uppercase tracking-wider mb-2 flex items-center gap-2">
                        CTR
                        <button onclick="showInfoModal('ctr')" class="w-5 h-5 rounded-full bg-gray-200 text-gray-500 hover:bg-gray-300 text-xs font-bold flex items-center justify-center transition-all">?</button>
                    </p>
                    <h2 class="text-3xl font-black text-emerald-600" id="stat-ctr"><?= $ctr ?>%</h2>
                    <p class="text-xs text-gray-400 mt-2">Click-Through Rate</p>
                </div>
                <div class="w-14 h-14 rounded-2xl bg-emerald-50 flex items-center justify-center">
                    <span class="material-symbols-outlined text-emerald-500 text-3xl">trending_up</span>
                </div>
            </div>
        </div>

        <!-- Searches -->
        <div class="bg-white p-6 rounded-[24px] shadow-[0_4px_20px_rgba(0,0,0,0.03)] border-none">
            <div class="flex items-center justify-between">
                <div>
                    <p class="text-xs font-bold text-gray-400 uppercase tracking-wider mb-2 flex items-center gap-2">
                        Searches
                        <button onclick="showInfoModal('searches')" class="w-5 h-5 rounded-full bg-gray-200 text-gray-500 hover:bg-gray-300 text-xs font-bold flex items-center justify-center transition-all">?</button>
                    </p>
                    <h2 class="text-3xl font-black text-[#e60000]" id="stat-searches"><?= number_format($total_searches) ?></h2>
                    <p class="text-xs text-gray-400 mt-2"><?= $zero_results ?> ไม่เจอ</p>
                </div>
                <div class="w-14 h-14 rounded-2xl bg-red-50 flex items-center justify-center">
                    <span class="material-symbols-outlined text-[#e60000] text-3xl">search</span>
                </div>
            </div>
        </div>
    </div>

    <!-- Info Modal -->
    <div id="infoModal" class="hidden fixed inset-0 bg-black/50 z-50 flex items-center justify-center p-4" onclick="closeInfoModal(event)">
        <div class="bg-white rounded-3xl shadow-2xl max-w-lg w-full p-8 transform transition-all" onclick="event.stopPropagation()">
            <div class="flex justify-between items-start mb-6">
                <div>
                    <h3 class="text-2xl font-black text-gray-900" id="modal-title">Title</h3>
                    <p class="text-sm text-gray-500 mt-1" id="modal-subtitle">Subtitle</p>
                </div>
                <button onclick="closeInfoModal()" class="w-8 h-8 rounded-full bg-gray-100 hover:bg-gray-200 flex items-center justify-center transition-all">
                    <span class="text-gray-500 text-xl">×</span>
                </button>
            </div>
            <div class="space-y-4" id="modal-content">
                <!-- Content will be injected here -->
            </div>
        </div>
    </div>

    <!-- Tabs -->
    <div class="flex gap-2 mb-6 flex-wrap">
        <button onclick="switchTab('products')" id="tab-products" class="px-6 py-3 rounded-full text-sm font-bold bg-[#e60000] text-white shadow-sm transition-all">
            📦 Product Performance
        </button>
        <button onclick="switchTab('search')" id="tab-search" class="px-6 py-3 rounded-full text-sm font-bold bg-white text-gray-500 border border-white hover:bg-gray-50 transition-all">
            🔍 Search Analytics
        </button>
        <button onclick="switchTab('clicks')" id="tab-clicks" class="px-6 py-3 rounded-full text-sm font-bold bg-white text-gray-500 border border-white hover:bg-gray-50 transition-all">
            🖱️ Click Heatmap
        </button>
        <button onclick="switchTab('ai')" id="tab-ai" class="px-6 py-3 rounded-full text-sm font-bold bg-white text-gray-500 border border-white hover:bg-gray-50 transition-all">
            🤖 AI Deep Dive
        </button>
    </div>

    <!-- Tab Content -->
    <div id="tabContent">
        
        <!-- Products Tab -->
        <div id="content-products" class="tab-content">
            <div class="bg-white rounded-[24px] shadow-[0_4px_20px_rgba(0,0,0,0.03)] border-none overflow-hidden">
                <div class="p-8 border-b border-gray-100">
                    <h3 class="text-lg font-black text-gray-800">Product Performance</h3>
                    <p class="text-sm text-gray-500 mt-1">สินค้าที่มี views และ clicks สูงสุด</p>
                </div>
                <div class="overflow-x-auto">
                    <table class="w-full text-left border-collapse">
                        <thead class="bg-gray-50/50 border-b border-gray-100">
                            <tr>
                                <th class="p-5 text-xs font-extrabold text-gray-400 uppercase tracking-wider pl-8">Product</th>
                                <th class="p-5 text-xs font-extrabold text-gray-400 uppercase tracking-wider">Category</th>
                                <th class="p-5 text-xs font-extrabold text-gray-400 uppercase tracking-wider">Brand</th>
                                <th class="p-5 text-xs font-extrabold text-gray-400 uppercase tracking-wider text-right">
                                    <div class="flex items-center justify-end gap-2">
                                        Views
                                        <button onclick="showInfoModal('views')" class="w-4 h-4 rounded-full bg-gray-200 text-gray-500 hover:bg-gray-300 text-xs font-bold flex items-center justify-center">?</button>
                                    </div>
                                </th>
                                <th class="p-5 text-xs font-extrabold text-gray-400 uppercase tracking-wider text-right">
                                    <div class="flex items-center justify-end gap-2">
                                        Clicks
                                        <button onclick="showInfoModal('clicks')" class="w-4 h-4 rounded-full bg-gray-200 text-gray-500 hover:bg-gray-300 text-xs font-bold flex items-center justify-center">?</button>
                                    </div>
                                </th>
                                <th class="p-5 text-xs font-extrabold text-gray-400 uppercase tracking-wider text-right pr-8">
                                    <div class="flex items-center justify-end gap-2">
                                        CTR
                                        <button onclick="showInfoModal('ctr')" class="w-4 h-4 rounded-full bg-gray-200 text-gray-500 hover:bg-gray-300 text-xs font-bold flex items-center justify-center">?</button>
                                    </div>
                                </th>
                            </tr>
                        </thead>
                        <tbody id="products-tbody" class="divide-y divide-gray-50">
                            <tr><td colspan="6" class="p-10 text-center text-gray-400">
                                <div class="inline-block animate-spin rounded-full h-8 w-8 border-b-2 border-[#e60000]"></div>
                                <p class="mt-4">กำลังโหลด...</p>
                            </td></tr>
                        </tbody>
                    </table>
                </div>
            </div>
        </div>

        <!-- Search Tab -->
        <div id="content-search" class="tab-content hidden">
            <div class="grid grid-cols-1 md:grid-cols-2 gap-6">
                <!-- Popular Searches -->
                <div class="bg-white rounded-[24px] shadow-[0_4px_20px_rgba(0,0,0,0.03)] border-none p-8">
                    <h3 class="text-lg font-black text-gray-800 mb-6">🔥 Popular Searches</h3>
                    <div id="popular-searches-list">
                        <div class="text-center py-12">
                            <div class="inline-block animate-spin rounded-full h-8 w-8 border-b-2 border-[#e60000]"></div>
                            <p class="text-gray-400 text-sm mt-4">กำลังโหลด...</p>
                        </div>
                    </div>
                </div>
                
                <!-- Zero Results -->
                <div class="bg-white rounded-[24px] shadow-[0_4px_20px_rgba(0,0,0,0.03)] border-none p-8">
                    <h3 class="text-lg font-black text-gray-800 mb-6">❌ Zero Results</h3>
                    <div id="zero-results-list">
                        <div class="text-center py-12">
                            <div class="inline-block animate-spin rounded-full h-8 w-8 border-b-2 border-[#e60000]"></div>
                            <p class="text-gray-400 text-sm mt-4">กำลังโหลด...</p>
                        </div>
                    </div>
                </div>
            </div>
        </div>

        <!-- Clicks Tab -->
        <div id="content-clicks" class="tab-content hidden">
            <div class="bg-white rounded-[24px] shadow-[0_4px_20px_rgba(0,0,0,0.03)] border-none p-8">
                <h3 class="text-lg font-black text-gray-800 mb-6">Click Heatmap Analysis</h3>
                <div id="clicks-content">
                    <div class="text-center py-12">
                        <div class="inline-block animate-spin rounded-full h-8 w-8 border-b-2 border-[#e60000]"></div>
                        <p class="text-gray-400 text-sm mt-4">กำลังโหลด...</p>
                    </div>
                </div>
            </div>
        </div>

        <!-- AI Tab -->
        <div id="content-ai" class="tab-content hidden">
            <div class="bg-white rounded-[24px]  border-none p-8">
               
				<div class="bg-gray-50 p-6 rounded-2xl mb-6">
                    <h3 class="text-lg font-black text-gray-600 mb-2">🤖 AI Deep Dive</h3>
                    <p class="text-sm text-gray-600">ให้ AI วิเคราะห์ข้อมูลและแนะนำ actionable insights</p>
                </div>

                <!-- Quick Actions -->
                <div class="mb-6">
                    <h4 class="text-sm font-bold text-gray-400 uppercase tracking-wider mb-3">Quick Actions</h4>
                    <div class="flex flex-wrap gap-2">
                        <button onclick="callAI('trending')" class="px-5 py-2.5 rounded-full text-sm font-bold bg-white text-gray-700 border border-gray-200 hover:border-[#e60000] hover:text-[#e60000] transition-all">
                            🔥 Trending Products
                        </button>
                        <button onclick="callAI('zero_results')" class="px-5 py-2.5 rounded-full text-sm font-bold bg-white text-gray-700 border border-gray-200 hover:border-[#e60000] hover:text-[#e60000] transition-all">
                            ❌ Zero Results
                        </button>
                        <button onclick="callAI('ctr')" class="px-5 py-2.5 rounded-full text-sm font-bold bg-white text-gray-700 border border-gray-200 hover:border-[#e60000] hover:text-[#e60000] transition-all">
                            📈 CTR Analysis
                        </button>
                        <button onclick="callAI('dead_products')" class="px-5 py-2.5 rounded-full text-sm font-bold bg-white text-gray-700 border border-gray-200 hover:border-[#e60000] hover:text-[#e60000] transition-all">
                            🎯 Dead Products
                        </button>
                        <button onclick="callAI('ux')" class="px-5 py-2.5 rounded-full text-sm font-bold bg-white text-gray-700 border border-gray-200 hover:border-[#e60000] hover:text-[#e60000] transition-all">
                            💡 UX Insights
                        </button>
                    </div>
                </div>

                <!-- Custom Question -->
                <div class="mb-6">
                    <h4 class="text-sm font-bold text-gray-400 uppercase tracking-wider mb-3">Custom Question</h4>
                    <div class="flex gap-2">
                        <input type="text" id="ai-question" placeholder="ถาม AI อะไรก็ได้... เช่น 'หาสินค้าที่ควร promote'" 
                               class="flex-1 bg-gray-100 border-none rounded-full px-6 py-3 text-sm font-medium text-gray-700 placeholder-gray-400 focus:ring-2 focus:ring-[#e60000] focus:bg-white transition-all outline-none">
                        <button onclick="callAICustom()" class="px-8 py-3 rounded-full text-sm font-bold bg-[#e60000] text-white hover:bg-[#cc0000] transition-all">
                            Ask AI
                        </button>
                    </div>
                </div>

                <!-- AI Response -->
                <div id="ai-response" class="hidden">
                    <div class="bg-gray-50 p-10 rounded-2xl">
                        <h4 class="text-sm font-bold text-gray-600 uppercase tracking-wider mb-3">💡 AI Insights</h4>
                        <div id="ai-text" class="text-gray-700 whitespace-pre-wrap"></div>
                    </div>
                </div>
            </div>
        </div>

    </div>

</div>

<script src="https://code.jquery.com/jquery-3.6.0.min.js"></script>
<script>
let currentDays = 7;
let currentTab = 'products';

// Format Number: 1234 → 1.2K, 12345 → 12.3K, 1234567 → 1.2M
function formatNumber(num) {
    if (num === null || num === undefined) return '0';
    num = parseInt(num);
    if (num >= 1000000) {
        return (num / 1000000).toFixed(1).replace(/\.0$/, '') + 'M';
    }
    if (num >= 1000) {
        return (num / 1000).toFixed(1).replace(/\.0$/, '') + 'K';
    }
    return num.toString();
}

// Set Days Filter
function setDays(days) {
    currentDays = days;
    ['7', '30', '90'].forEach(d => {
        const btn = document.getElementById('btn-' + d);
        if (d == days) {
            btn.className = 'px-4 py-2 rounded-full text-sm font-bold bg-[#e60000] text-white shadow-sm shadow-red-500/30 transition-all';
        } else {
            btn.className = 'px-4 py-2 rounded-full text-sm font-bold bg-white text-gray-500 border border-gray-200 hover:bg-gray-50 transition-all';
        }
    });
    loadStats();
    loadCurrentTab();
}

// Switch Tab
function switchTab(tab) {
    currentTab = tab;
    ['products', 'search', 'clicks', 'ai'].forEach(t => {
        document.getElementById('content-' + t).classList.add('hidden');
        const btn = document.getElementById('tab-' + t);
        if (t === tab) {
            btn.className = 'px-6 py-3 rounded-full text-sm font-bold bg-[#e60000] text-white shadow-sm transition-all';
        } else {
            btn.className = 'px-6 py-3 rounded-full text-sm font-bold bg-white text-gray-500 border border-white hover:bg-gray-50 transition-all';
        }
    });
    document.getElementById('content-' + tab).classList.remove('hidden');
    loadCurrentTab();
}

// Load Stats
function loadStats() {
    $.get('api.php?action=overview&days=' + currentDays, function(r) {
        if (r.success) {
            $('#stat-views').text(formatNumber(r.data.total_views));
            $('#stat-clicks').text(formatNumber(r.data.total_clicks));
            $('#stat-ctr').text(r.data.ctr + '%');
            $('#stat-searches').text(formatNumber(r.data.total_searches));
        }
    });
}

// Load Current Tab
function loadCurrentTab() {
    if (currentTab === 'products') loadProducts();
    else if (currentTab === 'search') loadSearch();
    else if (currentTab === 'clicks') loadClicks();
}

// Load Products
function loadProducts() {
    $.get('api.php?action=product_performance&days=' + currentDays, function(r) {
        if (r.success) {
            let html = '';
            r.data.forEach(p => {
                const productUrl = '/product-detail.php?id=' + p.id; // ปรับ URL ตามระบบจริง
                html += `<tr class="hover:bg-gray-50/50 transition-colors">
                    <td class="p-5 pl-8">
                        <a href="${productUrl}" target="_blank" class="font-bold text-gray-900 hover:text-[#e60000] transition-colors">
                            ${p.name}
                        </a>
                    </td>
                    <td class="p-5 text-gray-600">${p.category || '-'}</td>
                    <td class="p-5 text-gray-600">${p.brand || '-'}</td>
                    <td class="p-5 text-right font-bold text-gray-900" title="${parseInt(p.views).toLocaleString()} views">${formatNumber(p.views)}</td>
                    <td class="p-5 text-right font-bold text-gray-900" title="${parseInt(p.clicks).toLocaleString()} clicks">${formatNumber(p.clicks)}</td>
                    <td class="p-5 pr-8 text-right"><span class="px-3 py-1 rounded-full text-xs font-bold ${p.ctr >= 10 ? 'bg-emerald-100 text-emerald-700' : 'bg-gray-100 text-gray-600'}">${p.ctr}%</span></td>
                </tr>`;
            });
            $('#products-tbody').html(html);
        }
    });
}

// Load Search
function loadSearch() {
    $.get('api.php?action=search_analytics&days=' + currentDays, function(r) {
        if (r.success) {
            let popHtml = '';
            r.data.popular_searches.forEach(s => {
                popHtml += `<div class="mb-4 pb-4 border-b border-gray-100 last:border-0">
                    <div class="flex justify-between items-start mb-1">
                        <span class="font-bold text-gray-900">${s.query}</span>
                        <span class="text-xs font-bold text-gray-400" title="${s.search_count} searches">${s.search_count}x</span>
                    </div>
                    <span class="text-xs text-gray-500">Avg Results: ${Math.round(s.avg_results)}</span>
                </div>`;
            });
            $('#popular-searches-list').html(popHtml);

            let zeroHtml = '';
            r.data.zero_results.forEach(s => {
                zeroHtml += `<div class="mb-4 pb-4 border-b border-gray-100 last:border-0">
                    <div class="flex justify-between items-start mb-1">
                        <span class="font-bold text-gray-900">${s.query}</span>
                        <span class="text-xs font-bold text-red-500" title="${s.search_count} searches with 0 results">${s.search_count}x</span>
                    </div>
                    <span class="text-xs text-gray-500">${s.last_search}</span>
                </div>`;
            });
            $('#zero-results-list').html(zeroHtml);
        }
    });
}

// Load Clicks
function loadClicks() {
    $.get('api.php?action=click_heatmap&days=' + currentDays, function(r) {
        if (r.success) {
            let html = '<div class="grid grid-cols-2 gap-6">';
            
            // By Source
            html += '<div><h4 class="text-sm font-bold text-gray-400 uppercase tracking-wider mb-4">By Source Page</h4>';
            r.data.by_source.forEach(s => {
                const clicksNum = parseInt(s.clicks);
                html += `<div class="mb-3 pb-3 border-b border-gray-100 last:border-0">
                    <div class="flex justify-between items-center mb-2">
                        <span class="font-bold text-gray-900">${s.source_page}</span>
                        <span class="text-sm font-bold text-[#e60000]" title="${clicksNum.toLocaleString()} clicks">${formatNumber(clicksNum)}</span>
                    </div>
                    <div class="text-xs text-gray-500">${s.unique_products} products • Avg pos: ${s.avg_position}</div>
                </div>`;
            });
            html += '</div>';

            // By Position
            html += '<div><h4 class="text-sm font-bold text-gray-400 uppercase tracking-wider mb-4">By Position</h4>';
            r.data.by_position.forEach(p => {
                const clicksNum = parseInt(p.clicks);
                html += `<div class="mb-3 pb-3 border-b border-gray-100 last:border-0">
                    <div class="flex justify-between items-center">
                        <span class="font-bold text-gray-900">${p.position_range}</span>
                        <span class="text-sm font-bold text-[#e60000]" title="${clicksNum.toLocaleString()} clicks">${formatNumber(clicksNum)}</span>
                    </div>
                </div>`;
            });
            html += '</div></div>';

            $('#clicks-content').html(html);
        }
    });
}

// Call AI
function callAI(preset) {
    $('#ai-response').removeClass('hidden');
    $('#ai-text').html('<div class="text-center"><div class="inline-block animate-spin rounded-full h-6 w-6 border-b-2 border-gray-500"></div><p class="text-gray-500 text-sm mt-2">กำลังวิเคราะห์...</p></div>');

    $.ajax({
        url: 'api-analytics.php',
        method: 'POST',
        contentType: 'application/json',
        data: JSON.stringify({ preset: preset, days: currentDays }),
        success: function(r) {
            if (r.success) {
                $('#ai-text').html(r.answer);
            } else {
                $('#ai-text').html('<span class="text-red-600">Error: ' + r.answer + '</span>');
            }
        },
        error: function() {
            $('#ai-text').html('<span class="text-red-600">เกิดข้อผิดพลาดในการเชื่อมต่อ AI</span>');
        }
    });
}

function callAICustom() {
    const question = $('#ai-question').val().trim();
    if (!question) { alert('กรุณาใส่คำถาม'); return; }
    
    $('#ai-response').removeClass('hidden');
    $('#ai-text').html('<div class="text-center"><div class="inline-block animate-spin rounded-full h-6 w-6 border-b-2 border-gray-500"></div><p class="text-gray-500 text-sm mt-2">กำลังวิเคราะห์...</p></div>');

    $.ajax({
        url: 'api-analytics.php',
        method: 'POST',
        contentType: 'application/json',
        data: JSON.stringify({ question: question, days: currentDays }),
        success: function(r) {
            if (r.success) {
                $('#ai-text').html(r.answer);
            } else {
                $('#ai-text').html('<span class="text-red-600">Error: ' + r.answer + '</span>');
            }
        },
        error: function() {
            $('#ai-text').html('<span class="text-red-600">เกิดข้อผิดพลาดในการเชื่อมต่อ AI</span>');
        }
    });
}

// Initial Load
$(document).ready(function() {
    loadStats();
    loadProducts();
});

// Info Modal Functions
function showInfoModal(type) {
    const modal = document.getElementById('infoModal');
    const title = document.getElementById('modal-title');
    const subtitle = document.getElementById('modal-subtitle');
    const content = document.getElementById('modal-content');
    
    const infoData = {
        views: {
            title: 'Total Views',
            subtitle: 'การดูสินค้า',
            icon: '👁️',
            color: 'blue',
            content: `
                <div class="bg-gray-50 p-4 rounded-2xl mb-4">
                    <p class="text-sm text-gray-700 leading-relaxed">
                        <strong class="text-gray-600">Product Views</strong> คือจำนวนครั้งที่ผู้ใช้เปิดดูหน้ารายละเอียดสินค้า (Product Detail Page)
                    </p>
                </div>
                <div class="space-y-3">
                    <div class="flex items-start gap-3">
                        <span class="text-2xl">📊</span>
                        <div>
                            <p class="font-bold text-gray-900">วัดได้อย่างไร</p>
                            <p class="text-sm text-gray-600">นับทุกครั้งที่มีการเปิดหน้าสินค้า (มี deduplication 30 นาที)</p>
                        </div>
                    </div>
                    <div class="flex items-start gap-3">
                        <span class="text-2xl">📈</span>
                        <div>
                            <p class="font-bold text-gray-900">ใช้ประโยชน์อย่างไร</p>
                            <p class="text-sm text-gray-600">• หาสินค้าที่ได้รับความสนใจสูง<br>• วิเคราะห์ว่าสินค้าไหนน่าสนใจ<br>• เทียบกับ Clicks เพื่อหา CTR</p>
                        </div>
                    </div>
                    <div class="flex items-start gap-3">
                        <span class="text-2xl">💡</span>
                        <div>
                            <p class="font-bold text-gray-900">ตัวอย่าง</p>
                            <p class="text-sm text-gray-600">Views สูง + Clicks ต่ำ = รูปไม่ดี หรือ ราคาไม่เหมาะสม</p>
                        </div>
                    </div>
                </div>
            `
        },
        clicks: {
            title: 'Total Clicks',
            subtitle: 'การคลิกสินค้า',
            icon: '👆',
            color: 'purple',
            content: `
                <div class="bg-purple-50 p-4 rounded-2xl mb-4">
                    <p class="text-sm text-gray-700 leading-relaxed">
                        <strong class="text-purple-600">Product Clicks</strong> คือจำนวนครั้งที่ผู้ใช้คลิกที่สินค้าจาก grid/listing (ก่อนเข้าหน้ารายละเอียด)
                    </p>
                </div>
                <div class="space-y-3">
                    <div class="flex items-start gap-3">
                        <span class="text-2xl">🎯</span>
                        <div>
                            <p class="font-bold text-gray-900">นับจากที่ไหน</p>
                            <p class="text-sm text-gray-600">• หน้าแรก (Homepage)<br>• หมวดหมู่ (Category)<br>• ผลค้นหา (Search Results)<br>• สินค้าแนะนำ (Recommended)</p>
                        </div>
                    </div>
                    <div class="flex items-start gap-3">
                        <span class="text-2xl">🔍</span>
                        <div>
                            <p class="font-bold text-gray-900">ข้อมูลที่บันทึก</p>
                            <p class="text-sm text-gray-600">• Source page (มาจากหน้าไหน)<br>• Position (ตำแหน่งที่)<br>• Click element (คลิกที่รูป/ชื่อ/ปุ่ม)<br>• Context (มือถือ/คอม, scroll depth)</p>
                        </div>
                    </div>
                    <div class="flex items-start gap-3">
                        <span class="text-2xl">💡</span>
                        <div>
                            <p class="font-bold text-gray-900">Insight</p>
                            <p class="text-sm text-gray-600">Clicks สูง = สินค้ามี appeal ดี (รูป/ราคา/ชื่อน่าสนใจ)</p>
                        </div>
                    </div>
                </div>
            `
        },
        ctr: {
            title: 'CTR (Click-Through Rate)',
            subtitle: 'อัตราการคลิก',
            icon: '📈',
            color: 'emerald',
            content: `
                <div class="bg-emerald-50 p-4 rounded-2xl mb-4">
                    <p class="text-sm text-gray-700 leading-relaxed">
                        <strong class="text-emerald-600">CTR</strong> คือเปอร์เซ็นต์ของการแปลงจาก Clicks เป็น Views
                    </p>
                </div>
                <div class="bg-gray-50 p-4 rounded-2xl mb-4">
                    <p class="text-center text-lg font-black text-gray-900">
                        CTR = (Clicks ÷ Views) × 100%
                    </p>
                    <p class="text-center text-sm text-gray-500 mt-2">
                        ตัวอย่าง: 21 clicks ÷ 2 views × 100% = 1050%
                    </p>
                </div>
                <div class="space-y-3">
                    <div class="flex items-start gap-3">
                        <span class="text-2xl">✅</span>
                        <div>
                            <p class="font-bold text-gray-900">CTR สูง (>10%)</p>
                            <p class="text-sm text-gray-600">สินค้ามี conversion ดี มีคนสนใจคลิกเข้าดู</p>
                        </div>
                    </div>
                    <div class="flex items-start gap-3">
                        <span class="text-2xl">⚠️</span>
                        <div>
                            <p class="font-bold text-gray-900">CTR ต่ำ (<5%)</p>
                            <p class="text-sm text-gray-600">ควรปรับปรุง: รูปสินค้า, ชื่อสินค้า, ราคา, หรือ position</p>
                        </div>
                    </div>
                    <div class="flex items-start gap-3">
                        <span class="text-2xl">💡</span>
                        <div>
                            <p class="font-bold text-gray-900">วิธีเพิ่ม CTR</p>
                            <p class="text-sm text-gray-600">• ใช้รูปคุณภาพสูง<br>• ตั้งราคาแข่งขันได้<br>• เพิ่ม badge (ลดราคา, ขายดี)<br>• ปรับ position ให้เด่น</p>
                        </div>
                    </div>
                </div>
            `
        },
        searches: {
            title: 'Searches',
            subtitle: 'การค้นหาสินค้า',
            icon: '🔍',
            color: 'red',
            content: `
                <div class="bg-red-50 p-4 rounded-2xl mb-4">
                    <p class="text-sm text-gray-700 leading-relaxed">
                        <strong class="text-[#e60000]">Searches</strong> คือจำนวนครั้งที่ผู้ใช้ค้นหาสินค้าในเว็บไซต์
                    </p>
                </div>
                <div class="space-y-3">
                    <div class="flex items-start gap-3">
                        <span class="text-2xl">📊</span>
                        <div>
                            <p class="font-bold text-gray-900">ข้อมูลที่เก็บ</p>
                            <p class="text-sm text-gray-600">• คำค้นหา (query)<br>• จำนวนผลลัพธ์ (result count)<br>• คำที่ค้นแล้วไม่เจอ (zero results)</p>
                        </div>
                    </div>
                    <div class="flex items-start gap-3">
                        <span class="text-2xl">❌</span>
                        <div>
                            <p class="font-bold text-gray-900">Zero Results</p>
                            <p class="text-sm text-gray-600">คำค้นหาที่ไม่เจอสินค้า = โอกาสเพิ่มสินค้าใหม่ หรือ ปรับ SEO keywords</p>
                        </div>
                    </div>
                    <div class="flex items-start gap-3">
                        <span class="text-2xl">🔥</span>
                        <div>
                            <p class="font-bold text-gray-900">Popular Searches</p>
                            <p class="text-sm text-gray-600">คำที่ค้นบ่อย = ควร stock สินค้าให้เพียงพอ และโปรโมต</p>
                        </div>
                    </div>
                    <div class="flex items-start gap-3">
                        <span class="text-2xl">💡</span>
                        <div>
                            <p class="font-bold text-gray-900">Insight</p>
                            <p class="text-sm text-gray-600">ใช้ AI Deep Dive → "Zero Results" เพื่อหาคำค้นหาที่ลูกค้าต้องการ</p>
                        </div>
                    </div>
                </div>
            `
        }
    };
    
    const info = infoData[type];
    if (!info) return;
    
    title.textContent = info.title;
    subtitle.textContent = info.subtitle;
    content.innerHTML = info.content;
    
    modal.classList.remove('hidden');
}

function closeInfoModal(event) {
    if (event && event.target.id !== 'infoModal') return;
    document.getElementById('infoModal').classList.add('hidden');
}

// Close modal with ESC key
document.addEventListener('keydown', function(e) {
    if (e.key === 'Escape') closeInfoModal();
});
</script>

<?php include '../../includes/footer.php'; ?>
