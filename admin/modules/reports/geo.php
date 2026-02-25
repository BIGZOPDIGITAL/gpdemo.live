<?php
// PATH: admin/modules/reports/geo.php
session_start();
require_once '../../../config/database.php';
require_once '../../includes/header.php';
if (!isset($_SESSION['admin_id'])) { header("Location: ../../login.php"); exit(); }
?>
<script src="https://cdn.jsdelivr.net/npm/chart.js@4.4.0/dist/chart.umd.min.js"></script>

<div class="p-6 md:p-8 bg-[#f8fafc] min-h-screen">

<!-- Header -->
<div class="flex justify-between items-center mb-6">
    <div>
        <h1 class="text-2xl font-black text-gray-800 tracking-tight flex items-center gap-2">
            <span class="material-symbols-outlined text-gray-400">location_on</span>
            Shipping Area Report
        </h1>
        <p class="text-sm text-gray-400 mt-1">วิเคราะห์พื้นที่จัดส่งและความหนาแน่นของ Order</p>
    </div>
    <div class="flex gap-2">
        <button onclick="exportPDF()"
                class="bg-white hover:bg-gray-50 text-gray-700 px-4 py-2.5 rounded-full font-bold text-sm flex items-center gap-2 transition-all border border-gray-200">
            <span class="material-symbols-outlined text-lg">picture_as_pdf</span> PDF
        </button>
        <button onclick="exportData()"
                class="bg-gray-800 hover:bg-gray-900 text-white px-5 py-2.5 rounded-full font-bold text-sm flex items-center gap-2 transition-all">
            <span class="material-symbols-outlined text-lg">download</span> Excel
        </button>
    </div>
</div>

<!-- Tabs -->
<div class="flex gap-2 mb-6 overflow-x-auto pb-1 no-scrollbar">
    <?php
    $tabs = [
        ['index.php',   'overview', 'bar_chart',    'ภาพรวม'],
        ['sales.php',   'sales',    'trending_up',  'ยอดขาย'],
        ['orders.php',  'orders',   'receipt_long', 'คำสั่งซื้อ'],
        ['sellers.php', 'sellers',  'storefront',   'ร้านค้า'],
        ['finance.php', 'finance',  'payments',     'การเงิน'],
        ['geo.php',     'geo',      'location_on',  'พื้นที่จัดส่ง'],
        ['products.php','products', 'inventory_2',  'สินค้า'],
        ['customers.php','customers','group',       'ลูกค้า'],
        ['devices.php', 'devices',  'devices',      'อุปกรณ์'],
    ];
    foreach ($tabs as [$f,$k,$ic,$lb]):
        $active = $k === 'geo';
    ?>
    <a href="<?php echo $f; ?>"
       class="flex items-center gap-2 px-5 py-2.5 rounded-full font-bold text-sm shrink-0 transition-all
              <?php echo $active ? 'bg-[#e60000] text-white' : 'bg-white text-gray-500 border border-gray-200 hover:bg-gray-50'; ?>">
        <span class="material-symbols-outlined text-lg"><?php echo $ic; ?></span> <?php echo $lb; ?>
    </a>
    <?php endforeach; ?>
</div>

<!-- Date Filter -->
<div class="bg-white rounded-2xl p-5 mb-6">
    <div class="flex flex-wrap items-center gap-3">
        <span class="text-xs font-bold text-gray-400 uppercase tracking-wider">ช่วงเวลา</span>
        <div class="flex gap-2 flex-wrap">
            <?php foreach([['today','วันนี้'],['week','สัปดาห์'],['month','เดือนนี้'],['quarter','ไตรมาส'],['year','ปีนี้']] as [$v,$l]): ?>
            <button onclick="setPreset('<?php echo $v; ?>')" id="btn-<?php echo $v; ?>"
                    class="preset-btn px-4 py-2 rounded-full text-xs font-bold transition-all bg-gray-100 text-gray-600 hover:bg-gray-200">
                <?php echo $l; ?>
            </button>
            <?php endforeach; ?>
        </div>
        <div class="flex items-center gap-2 ml-auto flex-wrap">
            <input type="date" id="dateFrom" class="bg-gray-100 border-none rounded-full px-4 py-2 text-xs focus:ring-2 focus:ring-[#e60000] outline-none">
            <span class="text-gray-300">—</span>
            <input type="date" id="dateTo"   class="bg-gray-100 border-none rounded-full px-4 py-2 text-xs focus:ring-2 focus:ring-[#e60000] outline-none">
            <button onclick="applyCustomDate()" class="bg-[#e60000] text-white px-5 py-2 rounded-full text-xs font-bold hover:bg-red-700 transition-colors">ดู</button>
        </div>
    </div>
    <div id="periodLabel" class="text-xs text-gray-400 mt-2 ml-1 font-medium"></div>
</div>

<!-- KPI Cards -->
<div class="grid grid-cols-2 lg:grid-cols-4 gap-4 mb-6" id="kpiCards">
    <?php for($i=0;$i<4;$i++): ?>
    <div class="bg-white rounded-2xl p-5 animate-pulse">
        <div class="h-4 bg-gray-100 rounded-full w-20 mb-3"></div>
        <div class="h-8 bg-gray-100 rounded-full w-28 mb-2"></div>
        <div class="h-3 bg-gray-100 rounded-full w-16"></div>
    </div>
    <?php endfor; ?>
</div>

<!-- Main Charts Row -->
<div class="grid grid-cols-1 lg:grid-cols-2 gap-6 mb-6">

    <!-- Province Bar Chart -->
    <div class="bg-white rounded-2xl p-6">
        <div class="flex justify-between items-center mb-4">
            <h3 class="font-bold text-gray-800 flex items-center gap-2">
                <span class="material-symbols-outlined text-gray-400">bar_chart</span>
                Top จังหวัดที่ส่งมากสุด
            </h3>
            <div class="flex gap-2 text-xs">
                <button onclick="toggleProvinceMetric('orders')" id="metricOrders"
                        class="metric-btn px-3 py-1.5 rounded-full font-bold bg-[#e60000] text-white">Orders</button>
                <button onclick="toggleProvinceMetric('revenue')" id="metricRevenue"
                        class="metric-btn px-3 py-1.5 rounded-full font-bold bg-gray-100 text-gray-600">ยอดเงิน</button>
            </div>
        </div>
        <div class="h-64"><canvas id="provinceChart"></canvas></div>
    </div>

    <!-- Shipping Provider Donut -->
    <div class="bg-white rounded-2xl p-6">
        <h3 class="font-bold text-gray-800 mb-4 flex items-center gap-2">
            <span class="material-symbols-outlined text-gray-400">local_shipping</span>
            ขนส่งที่ใช้บ่อย
        </h3>
        <div class="grid grid-cols-2 gap-4 items-center">
            <div class="h-48"><canvas id="providerChart"></canvas></div>
            <div id="providerLegend" class="space-y-2"></div>
        </div>
    </div>
</div>

<!-- Province Rankings + District Table -->
<div class="grid grid-cols-1 lg:grid-cols-2 gap-6 mb-6">

    <!-- Province Heatmap Table -->
    <div class="bg-white rounded-2xl overflow-hidden">
        <div class="px-6 py-4 border-b border-gray-50 flex justify-between items-center">
            <h3 class="font-bold text-gray-800 flex items-center gap-2">
                <span class="material-symbols-outlined text-gray-400">map</span>
                Rankings จังหวัด
            </h3>
            <span class="text-xs text-gray-400 bg-gray-100 px-3 py-1 rounded-full font-medium" id="totalProvincesLabel">—</span>
        </div>
        <div id="provinceTable" class="divide-y divide-gray-50 max-h-96 overflow-y-auto custom-scrollbar"></div>
    </div>

    <!-- District Breakdown -->
    <div class="bg-white rounded-2xl overflow-hidden">
        <div class="px-6 py-4 border-b border-gray-50 flex justify-between items-center">
            <h3 class="font-bold text-gray-800 flex items-center gap-2">
                <span class="material-symbols-outlined text-gray-400">location_city</span>
                Top อำเภอ/เขต
            </h3>
            <span id="districtFilter" class="text-xs text-gray-400 bg-gray-100 px-3 py-1 rounded-full font-medium">ทั้งหมด</span>
        </div>
        <div id="districtTable" class="divide-y divide-gray-50 max-h-96 overflow-y-auto custom-scrollbar"></div>
    </div>
</div>

<!-- Zipcode Heatmap + Insights -->
<div class="grid grid-cols-1 lg:grid-cols-3 gap-6">

    <!-- Zipcode top 10 -->
    <div class="bg-white rounded-2xl p-6">
        <h3 class="font-bold text-gray-800 mb-4 flex items-center gap-2">
            <span class="material-symbols-outlined text-gray-400">pin_drop</span>
            Top รหัสไปรษณีย์
        </h3>
        <div id="zipcodeList" class="space-y-2"></div>
    </div>

    <!-- Key Insights -->
    <div class="lg:col-span-2 bg-white rounded-2xl p-6">
        <h3 class="font-bold text-gray-800 mb-5 flex items-center gap-2">
            <span class="material-symbols-outlined text-gray-400">lightbulb</span>
            Insights สำคัญ
        </h3>
        <div id="insightsView" class="grid grid-cols-1 md:grid-cols-2 gap-4"></div>
    </div>
</div>

</div>

<style>
.no-scrollbar::-webkit-scrollbar{display:none}
.custom-scrollbar::-webkit-scrollbar{width:4px}
.custom-scrollbar::-webkit-scrollbar-track{background:transparent}
.custom-scrollbar::-webkit-scrollbar-thumb{background:#e5e7eb;border-radius:99px}
</style>

<script>
let preset = 'month', dFrom = '', dTo = '';
let provinceData = [], provinceMetric = 'orders';
let provinceChart = null, providerChart = null;

const COLORS = ['#e60000','#3b82f6','#10b981','#f59e0b','#8b5cf6','#f97316','#06b6d4','#84cc16','#ec4899','#64748b','#ef4444','#6366f1','#14b8a6','#eab308','#a855f7'];

function fmt(n){ return '฿'+parseFloat(n||0).toLocaleString('th-TH',{minimumFractionDigits:0,maximumFractionDigits:0}); }
function fmtN(n){ return parseInt(n||0).toLocaleString('th-TH'); }
function vs(pct){ if(!pct&&pct!==0)return''; const up=pct>=0; return `<span class="text-xs font-bold ${up?'text-emerald-500':'text-red-500'}">${up?'▲':'▼'} ${Math.abs(pct)}%</span>`; }

function setPreset(p) {
    preset = p; dFrom = ''; dTo = '';
    document.querySelectorAll('.preset-btn').forEach(b => {
        b.classList.remove('bg-[#e60000]','text-white','shadow-md');
        b.classList.add('bg-gray-100','text-gray-600');
    });
    const btn = document.getElementById('btn-'+p);
    if(btn){ btn.classList.remove('bg-gray-100','text-gray-600'); btn.classList.add('bg-[#e60000]','text-white','shadow-md'); }
    loadData();
}

function applyCustomDate() {
    dFrom = document.getElementById('dateFrom').value;
    dTo   = document.getElementById('dateTo').value;
    if(!dFrom || !dTo) return;
    document.querySelectorAll('.preset-btn').forEach(b => {
        b.classList.remove('bg-[#e60000]','text-white','shadow-md');
        b.classList.add('bg-gray-100','text-gray-600');
    });
    loadData();
}

function toggleProvinceMetric(metric) {
    provinceMetric = metric;
    document.querySelectorAll('.metric-btn').forEach(b => { b.classList.remove('bg-[#e60000]','text-white'); b.classList.add('bg-gray-100','text-gray-600'); });
    document.getElementById('metric'+metric.charAt(0).toUpperCase()+metric.slice(1)).classList.add('bg-[#e60000]','text-white');
    document.getElementById('metric'+metric.charAt(0).toUpperCase()+metric.slice(1)).classList.remove('bg-gray-100','text-gray-600');
    renderProvinceChart();
}

function renderProvinceChart() {
    const top = provinceData.slice(0, 10);
    const labels = top.map(p => p.province.length > 12 ? p.province.slice(0,12)+'…' : p.province);
    const values = top.map(p => provinceMetric === 'orders' ? parseInt(p.orders) : parseFloat(p.revenue));
    const maxVal = Math.max(...values);

    if(provinceChart) provinceChart.destroy();
    provinceChart = new Chart(document.getElementById('provinceChart'), {
        type: 'bar',
        data: {
            labels,
            datasets:[{
                data: values,
                backgroundColor: values.map((v,i) => i===0?'rgba(230,0,0,0.9)': `rgba(230,0,0,${0.15 + (v/maxVal)*0.6})`),
                borderColor: values.map((v,i) => i===0?'#e60000':'rgba(230,0,0,0.4)'),
                borderWidth: 1.5,
                borderRadius: 8,
                borderSkipped: false,
            }]
        },
        options: {
            indexAxis: 'y',
            responsive: true,
            maintainAspectRatio: false,
            plugins: {
                legend: { display: false },
                tooltip: {
                    backgroundColor: '#111', padding: 12, cornerRadius: 12,
                    callbacks: {
                        label: ctx => provinceMetric === 'orders'
                            ? ctx.parsed.x + ' orders'
                            : '฿' + ctx.parsed.x.toLocaleString()
                    }
                }
            },
            scales: {
                x: { grid:{color:'#f3f4f6'}, border:{display:false}, ticks:{font:{size:10},color:'#9ca3af',callback:v=>provinceMetric==='orders'?v:'฿'+(v>=1000?(v/1000).toFixed(0)+'k':v)} },
                y: { grid:{display:false}, border:{display:false}, ticks:{font:{size:11},color:'#374151',fontWeight:'bold'} }
            }
        }
    });
}

function loadData() {
    let url = `api.php?action=geo&preset=${preset}`;
    if(dFrom && dTo) url += `&date_from=${dFrom}&date_to=${dTo}`;

    fetch(url)
    .then(r=>{ if(!r.ok) throw new Error('HTTP '+r.status); return r.text().then(t=>{ try{return JSON.parse(t);}catch(e){console.error('Not JSON:',t.substr(0,300));throw new Error('Bad JSON');} }); })
    .catch(e => console.error('Geo API error:', e))
    .then(d => {
        if(!d || !d.success) { if(d) console.error(d.message); return; }

        document.getElementById('periodLabel').textContent = `${d.period.from} — ${d.period.to}`;
        const k = d.kpi, v = d.vs_prev;

        // KPI Cards
        document.getElementById('kpiCards').innerHTML = `
            <div class="bg-gradient-to-br from-[#e60000] to-red-700 text-white p-5 rounded-2xl relative overflow-hidden">
                <div class="absolute -top-3 -right-3 w-20 h-20 bg-white/10 rounded-full"></div>
                <span class="material-symbols-outlined text-white/60 text-2xl mb-3 block">receipt_long</span>
                <p class="text-2xl font-black">${fmtN(k.total_orders)}</p>
                <p class="text-xs text-white/70 mt-1">Orders ที่จัดส่ง</p>
                <div class="mt-2 flex items-center gap-1">${vs(v.orders_pct)}<span class="text-[10px] text-white/50 ml-1">vs ช่วงก่อน</span></div>
            </div>
            <div class="bg-white p-5 rounded-2xl">
                <span class="material-symbols-outlined text-gray-400 text-2xl mb-3 block">location_on</span>
                <p class="text-2xl font-black text-gray-800">${fmtN(k.total_provinces)}</p>
                <p class="text-xs text-gray-400 mt-1">จังหวัดที่ส่งถึง</p>
                <div class="mt-2 flex items-center gap-1">${vs(v.province_pct)}<span class="text-[10px] text-gray-400 ml-1">vs ช่วงก่อน</span></div>
            </div>
            <div class="bg-white p-5 rounded-2xl">
                <span class="material-symbols-outlined text-gray-400 text-2xl mb-3 block">location_city</span>
                <p class="text-2xl font-black text-gray-800">${fmtN(k.total_districts)}</p>
                <p class="text-xs text-gray-400 mt-1">อำเภอ/เขตที่ส่งถึง</p>
            </div>
            <div class="bg-white p-5 rounded-2xl">
                <span class="material-symbols-outlined text-gray-400 text-2xl mb-3 block">payments</span>
                <p class="text-2xl font-black text-gray-800">${fmt(k.total_revenue)}</p>
                <p class="text-xs text-gray-400 mt-1">รายได้รวม</p>
            </div>`;

        // Province data + chart
        provinceData = d.provinces;
        renderProvinceChart();

        // Province table
        const maxOrders = Math.max(...d.provinces.map(p=>parseInt(p.orders)));
        document.getElementById('totalProvincesLabel').textContent = d.provinces.length + ' จังหวัด';
        document.getElementById('provinceTable').innerHTML = d.provinces.length
            ? d.provinces.map((p,i) => `
                <div class="px-6 py-3.5 hover:bg-gray-50/50 cursor-pointer group" onclick="filterDistrict('${p.province}')">
                    <div class="flex items-center gap-3 mb-1.5">
                        <span class="w-6 h-6 rounded-lg ${i===0?'bg-red-100 text-red-600':i===1?'bg-orange-100 text-orange-600':i===2?'bg-amber-100 text-amber-600':'bg-gray-100 text-gray-500'} flex items-center justify-center text-[10px] font-black shrink-0">${i+1}</span>
                        <span class="font-bold text-gray-800 text-sm flex-1">${p.province}</span>
                        <span class="font-black text-[#e60000] text-sm">${fmtN(p.orders)}</span>
                        <span class="text-[10px] text-gray-400">orders</span>
                        <span class="material-symbols-outlined text-gray-300 text-sm group-hover:text-[#e60000] transition-colors">arrow_forward</span>
                    </div>
                    <div class="ml-9">
                        <div class="w-full bg-gray-100 rounded-full h-1.5 mb-1">
                            <div class="h-1.5 rounded-full bg-gradient-to-r from-[#e60000] to-red-400 transition-all" style="width:${maxOrders>0?Math.round(p.orders/maxOrders*100):0}%"></div>
                        </div>
                        <div class="flex justify-between text-[10px] text-gray-400">
                            <span>${fmt(p.revenue)}</span>
                            <span>เฉลี่ย ${fmt(p.avg_order)}/order</span>
                        </div>
                    </div>
                </div>`).join('')
            : '<div class="p-8 text-center text-gray-300"><span class="material-symbols-outlined text-4xl block mb-2">map</span>ไม่มีข้อมูล</div>';

        // District table
        renderDistrictTable(d.districts, null);

        // Provider donut
        if(providerChart) providerChart.destroy();
        const pLabels = d.providers.map(p=>p.provider);
        const pData   = d.providers.map(p=>parseInt(p.orders));
        const pTotal  = pData.reduce((a,b)=>a+b,0);
        providerChart = new Chart(document.getElementById('providerChart'), {
            type: 'doughnut',
            data: { labels: pLabels, datasets:[{ data:pData, backgroundColor:COLORS, borderWidth:2, borderColor:'#fff', hoverOffset:4 }] },
            options: { responsive:true, maintainAspectRatio:false, plugins:{ legend:{display:false}, tooltip:{backgroundColor:'#111',padding:10,cornerRadius:10} }, cutout:'68%' }
        });
        document.getElementById('providerLegend').innerHTML = d.providers.map((p,i) => `
            <div class="flex items-center justify-between gap-2">
                <div class="flex items-center gap-1.5 min-w-0">
                    <span class="w-2.5 h-2.5 rounded-full shrink-0" style="background:${COLORS[i]}"></span>
                    <span class="text-xs text-gray-600 truncate">${p.provider}</span>
                </div>
                <div class="text-right shrink-0">
                    <span class="text-xs font-black text-gray-800">${fmtN(p.orders)}</span>
                    <span class="text-[10px] text-gray-400 ml-1">${pTotal>0?Math.round(p.orders/pTotal*100):0}%</span>
                </div>
            </div>`).join('');

        // Zipcode
        document.getElementById('zipcodeList').innerHTML = d.zipcodes.map((z,i) => `
            <div class="flex items-center gap-3 py-2 ${i < d.zipcodes.length-1 ? 'border-b border-gray-50' : ''}">
                <div class="w-8 h-8 rounded-xl bg-blue-50 flex items-center justify-center shrink-0">
                    <span class="text-xs font-black text-blue-600">${i+1}</span>
                </div>
                <div class="flex-1 min-w-0">
                    <p class="text-sm font-black text-gray-800">${z.zipcode}</p>
                    <p class="text-[10px] text-gray-400 truncate">${z.province}</p>
                </div>
                <div class="text-right">
                    <p class="text-sm font-black text-[#e60000]">${fmtN(z.orders)}</p>
                    <p class="text-[10px] text-gray-400">orders</p>
                </div>
            </div>`).join('');

        // Insights
        const topProv = d.provinces[0];
        const topProvider = d.providers[0];
        const bangkokOrders = d.provinces.find(p=>p.province==='กรุงเทพมหานคร')?.orders || 0;
        const totalOrders = d.provinces.reduce((a,p)=>a+parseInt(p.orders),0);
        const bkkPct = totalOrders > 0 ? Math.round(bangkokOrders/totalOrders*100) : 0;
        const upcountryPct = 100 - bkkPct;

        document.getElementById('insightsView').innerHTML = `
            <div class="bg-red-50 rounded-2xl p-4">
                <div class="flex items-center gap-2 mb-2">
                    <span class="material-symbols-outlined text-red-500">trophy</span>
                    <span class="text-sm font-black text-red-700">จังหวัดอันดับ 1</span>
                </div>
                <p class="text-xl font-black text-gray-800">${topProv?.province || '—'}</p>
                <p class="text-sm text-gray-500 mt-1">${fmtN(topProv?.orders||0)} orders · ${fmt(topProv?.revenue||0)}</p>
            </div>
            <div class="bg-blue-50 rounded-2xl p-4">
                <div class="flex items-center gap-2 mb-2">
                    <span class="material-symbols-outlined text-blue-500">local_shipping</span>
                    <span class="text-sm font-black text-blue-700">ขนส่งอันดับ 1</span>
                </div>
                <p class="text-xl font-black text-gray-800">${topProvider?.provider || '—'}</p>
                <p class="text-sm text-gray-500 mt-1">${fmtN(topProvider?.orders||0)} orders</p>
            </div>
            <div class="bg-purple-50 rounded-2xl p-4">
                <div class="flex items-center gap-2 mb-2">
                    <span class="material-symbols-outlined text-purple-500">location_city</span>
                    <span class="text-sm font-black text-purple-700">กรุงเทพฯ vs ต่างจังหวัด</span>
                </div>
                <div class="flex items-center gap-2 mt-2">
                    <div class="flex-1 bg-gray-200 rounded-full h-3">
                        <div class="h-3 rounded-full bg-purple-500" style="width:${bkkPct}%"></div>
                    </div>
                </div>
                <div class="flex justify-between text-xs mt-1.5 text-gray-600 font-bold">
                    <span>กทม. ${bkkPct}%</span>
                    <span>ต่างจังหวัด ${upcountryPct}%</span>
                </div>
            </div>
            <div class="bg-emerald-50 rounded-2xl p-4">
                <div class="flex items-center gap-2 mb-2">
                    <span class="material-symbols-outlined text-emerald-500">map</span>
                    <span class="text-sm font-black text-emerald-700">Coverage</span>
                </div>
                <p class="text-xl font-black text-gray-800">${fmtN(k.total_provinces)} <span class="text-base font-medium text-gray-500">จังหวัด</span></p>
                <p class="text-sm text-gray-500 mt-1">${fmtN(k.total_districts)} อำเภอ/เขต ทั่วประเทศ</p>
            </div>`;
    });
}

function renderDistrictTable(districts, provinceFilter) {
    document.getElementById('districtFilter').textContent = provinceFilter || 'ทั้งหมด';
    const maxD = Math.max(...districts.map(d=>parseInt(d.orders)));
    document.getElementById('districtTable').innerHTML = districts.length
        ? districts.map((d,i) => `
            <div class="px-6 py-3.5 hover:bg-gray-50/50">
                <div class="flex items-center gap-3 mb-1">
                    <span class="w-5 h-5 rounded-md bg-gray-100 flex items-center justify-center text-[9px] font-black text-gray-500 shrink-0">${i+1}</span>
                    <span class="font-bold text-gray-800 text-sm flex-1">${d.district}</span>
                    <span class="text-[10px] text-gray-400">${d.province}</span>
                    <span class="font-black text-blue-600 text-sm">${fmtN(d.orders)}</span>
                </div>
                <div class="ml-8">
                    <div class="w-full bg-gray-100 rounded-full h-1">
                        <div class="h-1 rounded-full bg-blue-400" style="width:${maxD>0?Math.round(d.orders/maxD*100):0}%"></div>
                    </div>
                    <p class="text-[10px] text-gray-400 mt-0.5">${fmt(d.revenue)}</p>
                </div>
            </div>`).join('')
        : '<div class="p-8 text-center text-gray-300"><span class="material-symbols-outlined text-4xl block mb-2">location_city</span>ไม่มีข้อมูล</div>';
}

function filterDistrict(province) {
    let url = `api.php?action=geo&preset=${preset}&province=${encodeURIComponent(province)}`;
    if(dFrom && dTo) url += `&date_from=${dFrom}&date_to=${dTo}`;
    fetch(url)
    .then(r => r.json())
    .then(d => { if(d.success) renderDistrictTable(d.districts, province); })
    .catch(console.error);
}

function exportData() {
    let url = `api.php?action=export&type=geo&preset=${preset}`;
    if(dFrom && dTo) url += `&date_from=${dFrom}&date_to=${dTo}`;
    window.location = url;
}

function exportPDF() {
    let url = `export-pdf.php?type=geo&preset=${preset}`;
    if(dFrom && dTo) url += `&date_from=${dFrom}&date_to=${dTo}`;
    window.open(url, '_blank');
}

setPreset('month');
</script>

<?php require_once '../../includes/footer.php'; ?>
