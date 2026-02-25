<?php
// PATH: admin/modules/reports/finance.php
session_start();
require_once '../../../config/database.php';
require_once '../../includes/header.php';
if (!isset($_SESSION['admin_id'])) { header("Location: ../../login.php"); exit(); }
?>
<script src="https://cdn.jsdelivr.net/npm/chart.js@4.4.0/dist/chart.umd.min.js"></script>
<div class="p-6 md:p-8 bg-[#f8fafc] min-h-screen">
<div class="flex justify-between items-center mb-6">
    <div>
        <h1 class="text-2xl font-black text-gray-800 tracking-tight flex items-center gap-2"><span class="material-symbols-outlined text-gray-400">payments</span> Finance Report</h1>
        <p class="text-sm text-gray-400 mt-1">รายได้, Commission, Payout และ Refund</p>
    </div>
    <div class="flex gap-2">
        <button onclick="exportPDF()" class="bg-white hover:bg-gray-50 text-gray-700 px-4 py-2.5 rounded-full font-bold text-sm flex items-center gap-2 transition-all border border-gray-200">
            <span class="material-symbols-outlined text-lg">picture_as_pdf</span> PDF
        </button>
        <button onclick="exportData()" class="bg-gray-800 hover:bg-gray-900 text-white px-5 py-2.5 rounded-full font-bold text-sm flex items-center gap-2 transition-all">
            <span class="material-symbols-outlined text-lg">download</span> Excel
        </button>
    </div>
</div>

<!-- Tabs -->
<div class="flex gap-2 mb-6 overflow-x-auto pb-1 no-scrollbar">
    <?php $tabs=[['index.php','overview','bar_chart','ภาพรวม'],['sales.php','sales','trending_up','ยอดขาย'],['orders.php','orders','receipt_long','คำสั่งซื้อ'],['sellers.php','sellers','storefront','ร้านค้า'],['finance.php','finance','payments','การเงิน'],['geo.php','geo','location_on','พื้นที่จัดส่ง'],['products.php','products','inventory_2','สินค้า'],['customers.php','customers','group','ลูกค้า'],['devices.php','devices','devices','อุปกรณ์']]; ?>
    <?php foreach($tabs as [$f,$k,$ic,$lb]): $active=($k==='finance'); ?>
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
            <?php foreach([['today','วันนี้'],['week','สัปดาห์'],['month','เดือนนี้'],['quarter','ไตรมาส'],['year','ปีนี้']] as [$v,$l]): ?>
            <button onclick="setPreset('<?php echo $v; ?>')" id="btn-<?php echo $v; ?>" class="preset-btn px-4 py-2 rounded-full text-xs font-bold bg-gray-100 text-gray-600 hover:bg-gray-200 transition-all"><?php echo $l; ?></button>
            <?php endforeach; ?>
        </div>
        <div class="flex items-center gap-2 ml-auto flex-wrap">
            <input type="date" id="dateFrom" class="bg-gray-100 border-none rounded-full px-4 py-2 text-xs focus:ring-2 focus:ring-[#e60000] outline-none">
            <span class="text-gray-300">—</span>
            <input type="date" id="dateTo" class="bg-gray-100 border-none rounded-full px-4 py-2 text-xs focus:ring-2 focus:ring-[#e60000] outline-none">
            <button onclick="applyCustomDate()" class="bg-[#e60000] text-white px-5 py-2 rounded-full text-xs font-bold hover:bg-red-700">ดู</button>
        </div>
    </div>
</div>

<!-- KPI -->
<div class="grid grid-cols-2 lg:grid-cols-4 gap-4 mb-6" id="kpiCards">
    <?php for($i=0;$i<4;$i++): ?><div class="bg-white rounded-2xl p-5 animate-pulse"><div class="h-4 bg-gray-100 rounded w-20 mb-3"></div><div class="h-8 bg-gray-100 rounded w-28"></div></div><?php endfor; ?>
</div>

<!-- Main Chart -->
<div class="bg-white rounded-2xl p-6 mb-6">
    <div class="flex justify-between items-center mb-4">
        <h3 class="font-bold text-gray-800 flex items-center gap-2"><span class="material-symbols-outlined text-gray-400">stacked_bar_chart</span> Commission vs Payout Trend</h3>
        <div class="flex gap-4 text-xs">
            <span class="flex items-center gap-1"><span class="w-3 h-3 rounded-sm bg-[#e60000] inline-block"></span> GMV</span>
            <span class="flex items-center gap-1"><span class="w-3 h-3 rounded-sm bg-emerald-400 inline-block"></span> ร้านค้าได้รับ</span>
            <span class="flex items-center gap-1"><span class="w-3 h-3 rounded-sm bg-blue-400 inline-block"></span> Commission</span>
        </div>
    </div>
    <div class="h-60"><canvas id="financeChart"></canvas></div>
</div>

<!-- Payout + Refund Cards -->
<div class="grid grid-cols-1 lg:grid-cols-3 gap-6">
    <!-- Payout Summary -->
    <div class="lg:col-span-2 bg-white rounded-2xl p-6">
        <h3 class="font-bold text-gray-800 mb-5 flex items-center gap-2"><span class="material-symbols-outlined text-gray-400">account_balance_wallet</span> Payout Summary (ทั้งหมด)</h3>
        <div class="space-y-4" id="payoutView">
            <div class="animate-pulse h-20 bg-gray-50 rounded-2xl"></div>
        </div>
    </div>
    <!-- Refund Summary -->
    <div class="bg-white rounded-2xl p-6">
        <h3 class="font-bold text-gray-800 mb-5 flex items-center gap-2"><span class="material-symbols-outlined text-gray-400">assignment_return</span> Refund ช่วงนี้</h3>
        <div id="refundView"></div>
        <a href="../orders/index.php?status=return_requested" class="mt-5 flex items-center gap-2 text-xs text-[#e60000] font-bold hover:underline">
            ดู Order คืนเงิน <span class="material-symbols-outlined text-sm">arrow_forward</span>
        </a>
    </div>
</div>
</div>

<style>.no-scrollbar::-webkit-scrollbar{display:none}</style>
<script>
let preset='month',dFrom='',dTo='',finChart=null;
function fmt(n){return '฿'+parseFloat(n||0).toLocaleString('th-TH',{minimumFractionDigits:0,maximumFractionDigits:0});}
function vs(pct){if(!pct&&pct!==0)return'';const up=pct>=0;return`<span class="text-xs font-bold ${up?'text-emerald-500':'text-red-500'}">${up?'▲':'▼'} ${Math.abs(pct)}%</span>`;}

function setPreset(p){preset=p;dFrom='';dTo='';document.querySelectorAll('.preset-btn').forEach(b=>{b.classList.remove('bg-[#e60000]','text-white');b.classList.add('bg-gray-100','text-gray-600');});const activeBtn=document.getElementById('btn-'+p);if(activeBtn){activeBtn.classList.remove('bg-gray-100','text-gray-600','hover:bg-gray-200');activeBtn.classList.add('bg-[#e60000]','text-white','shadow-md');}loadData();}
function applyCustomDate(){dFrom=document.getElementById('dateFrom').value;dTo=document.getElementById('dateTo').value;if(!dFrom||!dTo)return;document.querySelectorAll('.preset-btn').forEach(b=>{b.classList.remove('bg-[#e60000]','text-white');b.classList.add('bg-gray-100','text-gray-600');});loadData();}

function loadData(){
    let url=`api.php?action=finance&preset=${preset}`;
    if(dFrom&&dTo)url+=`&date_from=${dFrom}&date_to=${dTo}`;
    fetch(url)
    .then(r=>{if(!r.ok)throw new Error('HTTP '+r.status);return r.text().then(t=>{try{return JSON.parse(t);}catch(e){console.error('Not JSON:',t.substr(0,300));throw new Error('Bad JSON');}}); })
    .catch(e=>{ console.error('Report API error:', e); })
    .then(d=>{ if(!d||!d.success){if(d)console.error(d.message);return;}
                const k=d.kpi,po=d.payout_summary,rf=d.refunds,v=d.vs_prev;
        const gmvMargin=k.gmv>0?((k.commission/k.gmv)*100).toFixed(1):0;

        document.getElementById('kpiCards').innerHTML=`
            <div class="bg-gradient-to-br from-[#e60000] to-red-700 text-white p-5 rounded-2xl relative overflow-hidden">
                <div class="absolute -top-3 -right-3 w-20 h-20 bg-white/10 rounded-full"></div>
                <span class="material-symbols-outlined text-white/60 text-2xl mb-3 block">paid</span>
                <p class="text-2xl font-black">${fmt(k.gmv)}</p>
                <p class="text-xs text-white/70 mt-1">GMV ช่วงนี้</p>
                <p class="text-xs text-white/50 mt-0.5">${k.orders} orders</p>
            </div>
            <div class="bg-white p-5 rounded-2xl">
                <span class="material-symbols-outlined text-gray-400 text-2xl mb-2 block">toll</span>
                <p class="text-2xl font-black text-gray-800">${fmt(k.commission)}</p>
                <p class="text-xs text-gray-400 mt-1">Commission ที่ได้</p>
                <div class="mt-1 text-xs">${vs(v.commission_pct)} <span class="text-gray-400">vs ช่วงก่อน</span></div>
            </div>
            <div class="bg-white p-5 rounded-2xl">
                <span class="material-symbols-outlined text-gray-400 text-2xl mb-2 block">account_balance_wallet</span>
                <p class="text-2xl font-black text-gray-800">${fmt(k.payable)}</p>
                <p class="text-xs text-gray-400 mt-1">จ่ายร้านค้า</p>
            </div>
            <div class="bg-white p-5 rounded-2xl">
                <span class="material-symbols-outlined text-gray-400 text-2xl mb-2 block">percent</span>
                <p class="text-2xl font-black text-gray-800">${gmvMargin}%</p>
                <p class="text-xs text-gray-400 mt-1">Commission Margin</p>
            </div>`;

        // Finance Chart
        if(finChart)finChart.destroy();
        const c=d.commission_chart;
        finChart=new Chart(document.getElementById('financeChart'),{type:'bar',data:{labels:c.map(x=>x.label),datasets:[
            {label:'GMV',data:c.map(x=>parseFloat(x.gmv)),backgroundColor:'rgba(230,0,0,0.15)',borderColor:'#e60000',borderWidth:1.5,borderRadius:6},
            {label:'ร้านค้าได้รับ',data:c.map(x=>parseFloat(x.seller_earning)),borderColor:'#10b981',borderWidth:2.5,type:'line',tension:0.4,pointRadius:3,fill:false,yAxisID:'y'},
            {label:'Commission',data:c.map(x=>parseFloat(x.commission)),borderColor:'#3b82f6',borderWidth:2,type:'line',tension:0.4,pointRadius:3,fill:false,borderDash:[4,3],yAxisID:'y'}
        ]},options:{responsive:true,maintainAspectRatio:false,plugins:{legend:{display:false},tooltip:{backgroundColor:'#111',padding:12,cornerRadius:12,callbacks:{label:ctx=>'฿'+ctx.parsed.y.toLocaleString()}}},scales:{x:{grid:{display:false},border:{display:false},ticks:{font:{size:10},color:'#9ca3af'}},y:{grid:{color:'#f3f4f6'},border:{display:false},ticks:{font:{size:10},color:'#9ca3af',callback:v=>'฿'+(v>=1000?(v/1000).toFixed(0)+'k':v)}}}}});

        // Payout
        const total=(parseFloat(po?.pending||0)+parseFloat(po?.paid||0));
        const paidPct=total>0?Math.round(parseFloat(po?.paid||0)/total*100):0;
        document.getElementById('payoutView').innerHTML=`
            <div class="flex justify-between items-center p-4 bg-amber-50 rounded-2xl">
                <div><p class="text-xs font-bold text-amber-700 uppercase">รอโอน</p><p class="text-xl font-black text-amber-700 mt-1">${fmt(po?.pending||0)}</p></div>
                <a href="../finance/index.php" class="bg-amber-500 text-white px-4 py-2 rounded-full text-xs font-bold hover:bg-amber-600 transition-colors">จัดการ →</a>
            </div>
            <div class="flex justify-between items-center p-4 bg-emerald-50 rounded-2xl">
                <div><p class="text-xs font-bold text-emerald-700 uppercase">โอนแล้ว (ทั้งหมด)</p><p class="text-xl font-black text-emerald-700 mt-1">${fmt(po?.paid||0)}</p></div>
                <span class="text-xs bg-emerald-100 text-emerald-700 font-bold px-3 py-1.5 rounded-full">${paidPct}%</span>
            </div>
            <div>
                <div class="flex justify-between text-xs text-gray-400 mb-1"><span>รวมทั้งหมด</span><span>${fmt(total)}</span></div>
                <div class="w-full bg-gray-100 rounded-full h-2.5"><div class="h-2.5 rounded-full bg-emerald-400 transition-all" style="width:${paidPct}%"></div></div>
            </div>`;

        // Refund
        document.getElementById('refundView').innerHTML=`
            <div class="text-center py-4">
                <p class="text-3xl font-black text-orange-600">${parseInt(rf?.count||0)}</p>
                <p class="text-sm text-gray-400 mt-1">รายการคืนเงิน</p>
                <p class="text-lg font-black text-gray-800 mt-3">${fmt(rf?.total||0)}</p>
                <p class="text-xs text-gray-400">มูลค่ารวม</p>
                ${k.gmv>0?`<div class="mt-4 p-3 bg-orange-50 rounded-2xl"><p class="text-xs text-orange-700 font-bold">Refund Rate</p><p class="text-xl font-black text-orange-700">${((parseFloat(rf?.total||0)/k.gmv)*100).toFixed(2)}%</p></div>`:''}
            </div>`;
    });
}
function exportData(){let u=`api.php?action=export&type=finance&preset=${preset}`;if(dFrom&&dTo)u+=`&date_from=${dFrom}&date_to=${dTo}`;window.location=u;}
function exportPDF(){let u=`export-pdf.php?type=finance&preset=${preset}`;if(dFrom&&dTo)u+=`&date_from=${dFrom}&date_to=${dTo}`;window.open(u,'_blank');}
setPreset('month');
</script>
<?php require_once '../../includes/footer.php'; ?>
