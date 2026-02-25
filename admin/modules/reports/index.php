<?php
// PATH: admin/modules/reports/index.php
session_start();
require_once '../../../config/database.php';
require_once '../../includes/header.php';
if (!isset($_SESSION['admin_id'])) { header("Location: ../../login.php"); exit(); }
?>
<script src="https://cdn.jsdelivr.net/npm/chart.js@4.4.0/dist/chart.umd.min.js"></script>

<div class="p-6 md:p-8 bg-[#f8fafc] min-h-screen">

<!-- Header -->
<div class="flex flex-col md:flex-row justify-between items-start md:items-center gap-4 mb-6">
    <div>
        <h1 class="text-2xl font-black text-gray-800 tracking-tight flex items-center gap-2">
            <span class="material-symbols-outlined text-gray-400">bar_chart</span> Reports & Analytics
        </h1>
        <p class="text-sm text-gray-400 mt-1">วิเคราะห์ข้อมูลและสถิติระบบ GP.Parts</p>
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
    <?php $tabs=[['index.php','overview','bar_chart','ภาพรวม'],['sales.php','sales','trending_up','ยอดขาย'],['orders.php','orders','receipt_long','คำสั่งซื้อ'],['sellers.php','sellers','storefront','ร้านค้า'],['finance.php','finance','payments','การเงิน'],['geo.php','geo','location_on','พื้นที่จัดส่ง'],['products.php','products','inventory_2','สินค้า'],['customers.php','customers','group','ลูกค้า'],['devices.php','devices','devices','อุปกรณ์']]; ?>
    <?php foreach($tabs as [$f,$k,$ic,$lb]): $active=($k==='overview'); ?>
    <a href="<?php echo $f; ?>"
       class="flex items-center gap-2 px-5 py-2.5 rounded-full font-bold text-sm shrink-0 transition-all <?php echo $active?'bg-[#e60000] text-white':'bg-white text-gray-500 border border-gray-200 hover:bg-gray-50'; ?>">
        <span class="material-symbols-outlined text-lg"><?php echo $ic; ?></span> <?php echo $lb; ?>
    </a>
    <?php endforeach; ?>
</div>

<!-- Date Filter -->
<div class="bg-white rounded-2xl p-5 mb-6">
    <div class="flex flex-wrap items-center gap-3">
        <span class="text-xs font-bold text-gray-400 uppercase tracking-wider">ช่วงเวลา</span>
        <div class="flex gap-2 flex-wrap">
            <?php $presets=[['today','วันนี้'],['week','สัปดาห์นี้'],['month','เดือนนี้'],['quarter','ไตรมาส'],['year','ปีนี้']]; ?>
            <?php foreach($presets as [$v,$l]): ?>
            <button onclick="setPreset('<?php echo $v; ?>')" id="btn-<?php echo $v; ?>"
                    class="preset-btn px-4 py-2 rounded-full text-xs font-bold transition-all bg-gray-100 text-gray-600 hover:bg-gray-200">
                <?php echo $l; ?>
            </button>
            <?php endforeach; ?>
        </div>
        <div class="flex items-center gap-2 ml-auto flex-wrap">
            <span class="text-xs text-gray-400 font-medium">กำหนดเอง:</span>
            <input type="date" id="dateFrom" class="bg-gray-100 border-none rounded-full px-4 py-2 text-xs font-medium focus:ring-2 focus:ring-[#e60000] outline-none">
            <span class="text-gray-300">—</span>
            <input type="date" id="dateTo"   class="bg-gray-100 border-none rounded-full px-4 py-2 text-xs font-medium focus:ring-2 focus:ring-[#e60000] outline-none">
            <button onclick="applyCustomDate()"
                    class="bg-[#e60000] text-white px-5 py-2 rounded-full text-xs font-bold hover:bg-red-700 transition-colors">
                ดู
            </button>
        </div>
    </div>
    <div id="periodLabel" class="text-xs text-gray-400 mt-2 ml-1"></div>
</div>

<!-- KPI Cards -->
<div class="grid grid-cols-2 lg:grid-cols-4 gap-4 mb-6" id="kpiGrid">
    <?php for($i=0;$i<4;$i++): ?>
    <div class="bg-white rounded-2xl p-5 animate-pulse">
        <div class="h-4 bg-gray-100 rounded-full w-20 mb-3"></div>
        <div class="h-8 bg-gray-100 rounded-full w-32 mb-2"></div>
        <div class="h-3 bg-gray-100 rounded-full w-24"></div>
    </div>
    <?php endfor; ?>
</div>

<!-- Charts Row -->
<div class="grid grid-cols-1 lg:grid-cols-3 gap-6 mb-6">
    <!-- Revenue Chart -->
    <div class="lg:col-span-2 bg-white rounded-2xl p-6">
        <div class="flex justify-between items-center mb-4">
            <h3 class="font-bold text-gray-800 text-base flex items-center gap-2">
                <span class="material-symbols-outlined text-gray-400">show_chart</span> Revenue & Orders Trend
            </h3>
            <div class="flex gap-3 text-xs">
                <span class="flex items-center gap-1"><span class="w-3 h-3 rounded-full bg-[#e60000] inline-block"></span> รายได้</span>
                <span class="flex items-center gap-1"><span class="w-3 h-3 rounded-full bg-blue-400 inline-block"></span> Orders</span>
            </div>
        </div>
        <div class="h-56"><canvas id="revenueChart"></canvas></div>
    </div>
    <!-- Status Breakdown -->
    <div class="bg-white rounded-2xl p-6">
        <h3 class="font-bold text-gray-800 text-base mb-4 flex items-center gap-2">
            <span class="material-symbols-outlined text-gray-400">donut_large</span> สถานะ Order
        </h3>
        <div class="h-44"><canvas id="statusChart"></canvas></div>
        <div id="statusLegend" class="mt-3 space-y-1.5"></div>
    </div>
</div>

<!-- Top Tables Row -->
<div class="grid grid-cols-1 lg:grid-cols-2 gap-6 mb-6">
    <!-- Top Products -->
    <div class="bg-white rounded-2xl overflow-hidden">
        <div class="px-6 py-4 border-b border-gray-50 flex justify-between items-center">
            <h3 class="font-bold text-gray-800 flex items-center gap-2">
                <span class="material-symbols-outlined text-gray-400">inventory_2</span> Top 5 สินค้าขายดี
            </h3>
        </div>
        <div id="topProducts" class="divide-y divide-gray-50"></div>
    </div>
    <!-- Top Sellers -->
    <div class="bg-white rounded-2xl overflow-hidden">
        <div class="px-6 py-4 border-b border-gray-50 flex justify-between items-center">
            <h3 class="font-bold text-gray-800 flex items-center gap-2">
                <span class="material-symbols-outlined text-gray-400">storefront</span> Top 5 ร้านค้า
            </h3>
        </div>
        <div id="topSellers" class="divide-y divide-gray-50"></div>
    </div>
</div>

</div>

<style>.no-scrollbar::-webkit-scrollbar{display:none}</style>
<script>
let currentPreset='month', chartFrom='', chartTo='';
let revenueChart=null, statusChart=null;

const STATUS_LABELS={'pending_payment':'รอชำระ','pending_slip_check':'รอตรวจสลิป','paid':'ชำระแล้ว','shipping':'จัดส่ง','completed':'สำเร็จ','cancelled':'ยกเลิก','refunded':'คืนเงิน'};
const STATUS_COLORS={'pending_payment':'#9ca3af','pending_slip_check':'#f59e0b','paid':'#3b82f6','shipping':'#8b5cf6','completed':'#10b981','cancelled':'#ef4444','refunded':'#f97316'};

function setPreset(p) {
    currentPreset=p; chartFrom=''; chartTo='';
    document.querySelectorAll('.preset-btn').forEach(b=>b.classList.remove('bg-[#e60000]','text-white','shadow-md'));
    document.querySelectorAll('.preset-btn').forEach(b=>b.classList.add('bg-gray-100','text-gray-600'));
    const btn=document.getElementById('btn-'+p);
    if(btn){btn.classList.remove('bg-gray-100','text-gray-600');btn.classList.add('bg-[#e60000]','text-white','shadow-md');}
    loadData();
}

function applyCustomDate() {
    chartFrom=document.getElementById('dateFrom').value;
    chartTo=document.getElementById('dateTo').value;
    if(!chartFrom||!chartTo){alert('กรุณาเลือกช่วงวันที่');return;}
    document.querySelectorAll('.preset-btn').forEach(b=>{b.classList.remove('bg-[#e60000]','text-white');b.classList.add('bg-gray-100','text-gray-600');});
    loadData();
}

function buildParams() {
    let p=`action=overview&preset=${currentPreset}`;
    if(chartFrom&&chartTo) p+=`&date_from=${chartFrom}&date_to=${chartTo}`;
    return p;
}

function vs(pct) {
    if(pct===0||pct===null||isNaN(pct)) return '<span class="text-gray-400 text-xs">—</span>';
    const up=pct>0;
    return `<span class="text-xs font-bold flex items-center gap-0.5 ${up?'text-emerald-500':'text-red-500'}">
        <span class="material-symbols-outlined text-sm">${up?'arrow_upward':'arrow_downward'}</span>${Math.abs(pct)}%
    </span>`;
}

function fmt(n){return '฿'+parseFloat(n||0).toLocaleString('th-TH',{minimumFractionDigits:0,maximumFractionDigits:0});}
function fmtN(n){return parseInt(n||0).toLocaleString('th-TH');}

function loadData() {
    fetch('api.php?'+buildParams())
    .then(r=>{if(!r.ok)throw new Error('HTTP '+r.status);return r.text().then(t=>{try{return JSON.parse(t);}catch(e){console.error('Not JSON:',t.substr(0,300));throw new Error('Bad JSON');}});})
    .catch(e=>console.error('Overview API error:',e))
    .then(d=>{if(!d||!d.success){if(d)console.error(d.message);return;}
        const k=d.kpi, v=d.vs_prev;
        document.getElementById('periodLabel').textContent=`${d.period.from} — ${d.period.to}`;
        document.getElementById('kpiGrid').innerHTML=`
            <div class="bg-gradient-to-br from-[#e60000] to-red-700 text-white p-5 rounded-2xl relative overflow-hidden">
                <div class="absolute -top-3 -right-3 w-20 h-20 bg-white/10 rounded-full"></div>
                <span class="material-symbols-outlined text-white/60 text-2xl mb-3 block">payments</span>
                <p class="text-2xl font-black">${fmt(k.revenue)}</p>
                <p class="text-xs text-white/70 mt-1">รายได้รวม</p>
                <div class="mt-2 flex items-center gap-1">${vs(v.revenue_pct)}<span class="text-[10px] text-white/50">vs ช่วงก่อน</span></div>
            </div>
            <div class="bg-white p-5 rounded-2xl">
                <span class="material-symbols-outlined text-gray-400 text-2xl mb-3 block">receipt_long</span>
                <p class="text-2xl font-black text-gray-800">${fmtN(k.orders)}</p>
                <p class="text-xs text-gray-400 mt-1">คำสั่งซื้อ</p>
                <div class="mt-2 flex items-center gap-1">${vs(v.orders_pct)}<span class="text-[10px] text-gray-400">vs ช่วงก่อน</span></div>
            </div>
            <div class="bg-white p-5 rounded-2xl">
                <span class="material-symbols-outlined text-gray-400 text-2xl mb-3 block">check_circle</span>
                <p class="text-2xl font-black text-gray-800">${k.completion_rate}%</p>
                <p class="text-xs text-gray-400 mt-1">Completion Rate</p>
                <p class="text-xs text-emerald-600 mt-1 font-bold">${fmtN(k.completed)} orders สำเร็จ</p>
            </div>
            <div class="bg-white p-5 rounded-2xl">
                <span class="material-symbols-outlined text-gray-400 text-2xl mb-3 block">toll</span>
                <p class="text-2xl font-black text-gray-800">${fmt(k.commission)}</p>
                <p class="text-xs text-gray-400 mt-1">Commission (GP)</p>
                <p class="text-xs text-gray-400 mt-1">ลูกค้าใหม่: ${fmtN(k.new_users)} ราย</p>
            </div>`;

        // Revenue Chart
        const labels=d.chart.map(x=>x.lbl);
        const revData=d.chart.map(x=>parseFloat(x.revenue));
        const ordData=d.chart.map(x=>parseInt(x.orders));
        if(revenueChart) revenueChart.destroy();
        const ctx=document.getElementById('revenueChart').getContext('2d');
        const g=ctx.createLinearGradient(0,0,0,200);
        g.addColorStop(0,'rgba(230,0,0,0.15)'); g.addColorStop(1,'rgba(230,0,0,0)');
        revenueChart=new Chart(ctx,{type:'line',data:{labels,datasets:[
            {label:'รายได้',data:revData,borderColor:'#e60000',backgroundColor:g,borderWidth:2.5,fill:true,tension:0.4,pointRadius:3,pointBorderColor:'#fff',pointBorderWidth:2,pointBackgroundColor:'#e60000',yAxisID:'y'},
            {label:'Orders',data:ordData,borderColor:'#60a5fa',backgroundColor:'transparent',borderWidth:2,tension:0.4,pointRadius:3,borderDash:[4,3],yAxisID:'y1'}
        ]},options:{responsive:true,maintainAspectRatio:false,plugins:{legend:{display:false},tooltip:{backgroundColor:'#111',padding:12,cornerRadius:12,callbacks:{label:c=>c.dataset.yAxisID==='y'?'฿'+c.parsed.y.toLocaleString():c.parsed.y+' orders'}}},scales:{x:{grid:{display:false},border:{display:false},ticks:{font:{size:10},color:'#9ca3af'}},y:{grid:{color:'#f3f4f6'},border:{display:false},ticks:{font:{size:10},color:'#9ca3af',callback:v=>'฿'+(v>=1000?(v/1000).toFixed(0)+'k':v)}},y1:{position:'right',grid:{display:false},border:{display:false},ticks:{font:{size:10},color:'#9ca3af'}}}}});

        // Status Donut
        const sd=d.status_breakdown;
        const sdLabels=Object.keys(sd).map(k=>STATUS_LABELS[k]||k);
        const sdData=Object.values(sd);
        const sdColors=Object.keys(sd).map(k=>STATUS_COLORS[k]||'#ccc');
        if(statusChart) statusChart.destroy();
        statusChart=new Chart(document.getElementById('statusChart'),{type:'doughnut',data:{labels:sdLabels,datasets:[{data:sdData,backgroundColor:sdColors,borderWidth:2,borderColor:'#fff',hoverOffset:4}]},options:{responsive:true,maintainAspectRatio:false,plugins:{legend:{display:false},tooltip:{backgroundColor:'#111',padding:10,cornerRadius:10}},cutout:'70%'}});
        const total=sdData.reduce((a,b)=>a+b,0);
        document.getElementById('statusLegend').innerHTML=Object.keys(sd).map((k,i)=>`<div class="flex items-center justify-between text-xs"><div class="flex items-center gap-1.5"><span class="w-2.5 h-2.5 rounded-full inline-block" style="background:${sdColors[i]}"></span><span class="text-gray-600">${sdLabels[i]}</span></div><span class="font-bold text-gray-700">${sd[k]} <span class="text-gray-400 font-normal">(${total>0?Math.round(sd[k]/total*100):0}%)</span></span></div>`).join('');

        // Top Products
        document.getElementById('topProducts').innerHTML=d.top_products.length?d.top_products.map((p,i)=>`
            <div class="px-6 py-3.5 flex items-center gap-3 hover:bg-gray-50/50">
                <span class="w-7 h-7 rounded-full bg-gray-100 flex items-center justify-center text-xs font-black text-gray-500 shrink-0">${i+1}</span>
                <div class="flex-1 min-w-0"><p class="text-sm font-bold text-gray-800 line-clamp-1">${p.name}</p><p class="text-xs text-gray-400">${fmtN(p.sold)} ชิ้น</p></div>
                <span class="font-black text-[#e60000] text-sm">${fmt(p.revenue)}</span>
            </div>`).join(''):'<div class="p-8 text-center text-gray-300"><span class="material-symbols-outlined text-3xl">inventory_2</span><p class="text-sm mt-1">ไม่มีข้อมูล</p></div>';

        // Top Sellers
        document.getElementById('topSellers').innerHTML=d.top_sellers.length?d.top_sellers.map((s,i)=>`
            <div class="px-6 py-3.5 flex items-center gap-3 hover:bg-gray-50/50">
                <span class="w-7 h-7 rounded-full ${i===0?'bg-amber-100 text-amber-600':i===1?'bg-gray-100 text-gray-500':i===2?'bg-orange-100 text-orange-600':'bg-gray-50 text-gray-400'} flex items-center justify-center text-xs font-black shrink-0">${i+1}</span>
                <div class="flex-1 min-w-0"><p class="text-sm font-bold text-gray-800 line-clamp-1">${s.shop||s.name}</p><p class="text-xs text-gray-400">${fmtN(s.orders)} orders</p></div>
                <span class="font-black text-emerald-600 text-sm">${fmt(s.earned)}</span>
            </div>`).join(''):'<div class="p-8 text-center text-gray-300"><span class="material-symbols-outlined text-3xl">storefront</span><p class="text-sm mt-1">ไม่มีข้อมูล</p></div>';
    });
}

function exportData() {
    let url=`api.php?action=export&type=overview&preset=${currentPreset}`;
    if(chartFrom&&chartTo) url+=`&date_from=${chartFrom}&date_to=${chartTo}`;
    window.location=url;
}

function exportPDF() {
    let url=`export-pdf.php?type=overview&preset=${currentPreset}`;
    if(chartFrom&&chartTo) url+=`&date_from=${chartFrom}&date_to=${chartTo}`;
    window.open(url,'_blank');
}

setPreset('month');
</script>

<?php require_once '../../includes/footer.php'; ?>
