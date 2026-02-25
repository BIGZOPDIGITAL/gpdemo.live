<?php
// PATH: admin/modules/reports/orders.php
session_start();
require_once '../../../config/database.php';
require_once '../../includes/header.php';
if (!isset($_SESSION['admin_id'])) { header("Location: ../../login.php"); exit(); }
?>
<script src="https://cdn.jsdelivr.net/npm/chart.js@4.4.0/dist/chart.umd.min.js"></script>

<div class="p-6 md:p-8 bg-[#f8fafc] min-h-screen">
<div class="flex justify-between items-center mb-6">
    <div>
        <h1 class="text-2xl font-black text-gray-800 tracking-tight flex items-center gap-2">
            <span class="material-symbols-outlined text-gray-400">receipt_long</span> Orders Report
        </h1>
        <p class="text-sm text-gray-400 mt-1">วิเคราะห์คำสั่งซื้อและสถานะ</p>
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
    <?php foreach($tabs as [$f,$k,$ic,$lb]): $active=($k==='orders'); ?>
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
            <button onclick="setPreset('<?php echo $v; ?>')" id="btn-<?php echo $v; ?>" class="preset-btn px-4 py-2 rounded-full text-xs font-bold transition-all bg-gray-100 text-gray-600 hover:bg-gray-200"><?php echo $l; ?></button>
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

<!-- KPI Cards -->
<div class="grid grid-cols-2 lg:grid-cols-4 gap-4 mb-6" id="kpiCards">
    <?php for($i=0;$i<4;$i++): ?><div class="bg-white rounded-2xl p-5 animate-pulse"><div class="h-4 bg-gray-100 rounded w-20 mb-3"></div><div class="h-8 bg-gray-100 rounded w-28"></div></div><?php endfor; ?>
</div>

<!-- Volume Chart + Funnel -->
<div class="grid grid-cols-1 lg:grid-cols-3 gap-6 mb-6">
    <div class="lg:col-span-2 bg-white rounded-2xl p-6">
        <h3 class="font-bold text-gray-800 mb-4 flex items-center gap-2"><span class="material-symbols-outlined text-gray-400">show_chart</span> Order Volume Trend</h3>
        <div class="flex gap-4 mb-4 text-xs">
            <span class="flex items-center gap-1"><span class="w-3 h-3 rounded-sm bg-blue-400 inline-block"></span> ทั้งหมด</span>
            <span class="flex items-center gap-1"><span class="w-3 h-3 rounded-sm bg-emerald-400 inline-block"></span> สำเร็จ</span>
            <span class="flex items-center gap-1"><span class="w-3 h-3 rounded-sm bg-red-300 inline-block"></span> ยกเลิก</span>
        </div>
        <div class="h-52"><canvas id="volChart"></canvas></div>
    </div>
    <div class="bg-white rounded-2xl p-6">
        <h3 class="font-bold text-gray-800 mb-4 flex items-center gap-2"><span class="material-symbols-outlined text-gray-400">filter_list</span> Order Funnel</h3>
        <div id="funnelView" class="space-y-2"></div>
    </div>
</div>

<!-- Stats Detail -->
<div class="grid grid-cols-1 lg:grid-cols-3 gap-4">
    <div class="bg-white rounded-2xl p-5 flex flex-col items-center justify-center text-center">
        <span class="material-symbols-outlined text-3xl text-gray-400 mb-2">check_circle</span>
        <p class="text-3xl font-black text-gray-800" id="completionRateStat">—</p>
        <p class="text-sm text-gray-400 mt-1">Completion Rate</p>
        <p class="text-xs text-gray-300 mt-1" id="completionVsPrev"></p>
    </div>
    <div class="bg-white rounded-2xl p-5 flex flex-col items-center justify-center text-center">
        <span class="material-symbols-outlined text-3xl text-gray-400 mb-2">cancel</span>
        <p class="text-3xl font-black text-gray-800" id="cancelRateStat">—</p>
        <p class="text-sm text-gray-400 mt-1">Cancellation Rate</p>
    </div>
    <div class="bg-white rounded-2xl p-5 flex flex-col items-center justify-center text-center">
        <span class="material-symbols-outlined text-3xl text-gray-400 mb-2">schedule</span>
        <p class="text-3xl font-black text-gray-800" id="avgDaysStat">—</p>
        <p class="text-sm text-gray-400 mt-1">วันเฉลี่ยต่อ Order</p>
        <p class="text-xs text-gray-400 mt-1">(สั่ง → สำเร็จ)</p>
    </div>
</div>
</div>

<style>.no-scrollbar::-webkit-scrollbar{display:none}</style>
<script>
let preset='month',dFrom='',dTo='',volChart=null;
const STATUS_LABELS={'pending_payment':'รอชำระ','pending_slip_check':'รอตรวจสลิป','paid':'ชำระแล้ว','shipping':'จัดส่ง','completed':'สำเร็จ','cancelled':'ยกเลิก','refunded':'คืนเงิน'};
const STATUS_COLORS={'pending_payment':'#9ca3af','pending_slip_check':'#f59e0b','paid':'#3b82f6','shipping':'#8b5cf6','completed':'#10b981','cancelled':'#ef4444','refunded':'#f97316'};

function setPreset(p){preset=p;dFrom='';dTo='';document.querySelectorAll('.preset-btn').forEach(b=>{b.classList.remove('bg-[#e60000]','text-white');b.classList.add('bg-gray-100','text-gray-600');});const activeBtn=document.getElementById('btn-'+p);if(activeBtn){activeBtn.classList.remove('bg-gray-100','text-gray-600','hover:bg-gray-200');activeBtn.classList.add('bg-[#e60000]','text-white','shadow-md');}loadData();}
function applyCustomDate(){dFrom=document.getElementById('dateFrom').value;dTo=document.getElementById('dateTo').value;if(!dFrom||!dTo)return;document.querySelectorAll('.preset-btn').forEach(b=>{b.classList.remove('bg-[#e60000]','text-white');b.classList.add('bg-gray-100','text-gray-600');});loadData();}
function vs(pct){if(!pct)return'';const up=pct>0;return`<span class="font-bold ${up?'text-emerald-500':'text-red-500'}">${up?'▲':'▼'} ${Math.abs(pct)}%</span>`;}

function loadData(){
    let url=`api.php?action=orders&preset=${preset}`;
    if(dFrom&&dTo)url+=`&date_from=${dFrom}&date_to=${dTo}`;
    fetch(url)
    .then(r=>{
        if(!r.ok) throw new Error('HTTP '+r.status);
        return r.text().then(txt=>{
            try{return JSON.parse(txt);}
            catch(e){console.error('API response (not JSON):',txt);throw new Error('Invalid JSON response');}
        });
    })
    .catch(e=>{
        document.getElementById('kpiCards').innerHTML=`<div class="col-span-4 bg-red-50 border border-red-200 text-red-700 p-4 rounded-2xl text-sm font-bold">❌ โหลดข้อมูลไม่ได้: ${e.message}</div>`;
    })
    .then(d=>{
        if(!d||!d.success){if(d)console.error('API error:',d.message);return;}
        const t=d.totals,v=d.vs_prev,c=d.chart;
        document.getElementById('kpiCards').innerHTML=`
            <div class="bg-white p-5 rounded-2xl"><span class="material-symbols-outlined text-gray-400 text-2xl mb-2 block">receipt_long</span><p class="text-2xl font-black text-gray-800">${parseInt(t.total).toLocaleString()}</p><p class="text-xs text-gray-400 mt-1">Orders ทั้งหมด</p><div class="mt-1 text-xs">${vs(v.total_pct)} <span class="text-gray-400">vs ก่อนหน้า</span></div></div>
            <div class="bg-white p-5 rounded-2xl"><span class="material-symbols-outlined text-gray-400 text-2xl mb-2 block">check_circle</span><p class="text-2xl font-black text-gray-800">${parseInt(t.completed).toLocaleString()}</p><p class="text-xs text-gray-400 mt-1">สำเร็จ</p><div class="mt-1 text-xs">${vs(v.completed_pct)}</div></div>
            <div class="bg-white p-5 rounded-2xl"><span class="material-symbols-outlined text-gray-400 text-2xl mb-2 block">cancel</span><p class="text-2xl font-black text-gray-800">${parseInt(t.cancelled||0).toLocaleString()}</p><p class="text-xs text-gray-400 mt-1">ยกเลิก</p></div>
            <div class="bg-white p-5 rounded-2xl"><span class="material-symbols-outlined text-gray-400 text-2xl mb-2 block">local_shipping</span><p class="text-2xl font-black text-gray-800">${parseInt(t.shipping||0).toLocaleString()}</p><p class="text-xs text-gray-400 mt-1">กำลังส่ง</p></div>`;

        document.getElementById('completionRateStat').textContent=d.completion_rate+'%';
        document.getElementById('cancelRateStat').textContent=d.cancel_rate+'%';
        document.getElementById('avgDaysStat').textContent=(d.avg_days||0)+' วัน';

        // Volume chart
        if(volChart)volChart.destroy();
        volChart=new Chart(document.getElementById('volChart'),{type:'bar',data:{labels:c.map(x=>x.label),datasets:[
            {label:'ทั้งหมด',data:c.map(x=>x.total),backgroundColor:'rgba(96,165,250,0.6)',borderColor:'#3b82f6',borderWidth:1.5,borderRadius:6},
            {label:'สำเร็จ',data:c.map(x=>x.completed),backgroundColor:'rgba(52,211,153,0.7)',borderColor:'#10b981',borderWidth:1.5,borderRadius:6},
            {label:'ยกเลิก',data:c.map(x=>x.cancelled),backgroundColor:'rgba(252,165,165,0.7)',borderColor:'#ef4444',borderWidth:1.5,borderRadius:6}
        ]},options:{responsive:true,maintainAspectRatio:false,plugins:{legend:{display:false},tooltip:{backgroundColor:'#111',padding:10,cornerRadius:10}},scales:{x:{grid:{display:false},border:{display:false},ticks:{font:{size:10},color:'#9ca3af'}},y:{grid:{color:'#f3f4f6'},border:{display:false},ticks:{font:{size:10},color:'#9ca3af'}}}}});

        // Funnel
        const sd=d.status_dist;
        const total=Object.values(sd).reduce((a,b)=>parseInt(a)+parseInt(b),0);
        document.getElementById('funnelView').innerHTML=Object.keys(sd).map(k=>{
            const n=parseInt(sd[k]);const pct=total>0?Math.round(n/total*100):0;
            return `<div><div class="flex justify-between text-xs mb-1"><span class="font-bold text-gray-600">${STATUS_LABELS[k]||k}</span><span class="font-black text-gray-800">${n.toLocaleString()} <span class="text-gray-400">(${pct}%)</span></span></div><div class="w-full bg-gray-100 rounded-full h-2"><div class="h-2 rounded-full transition-all" style="width:${pct}%;background:${STATUS_COLORS[k]||'#ccc'}"></div></div></div>`;
        }).join('');
    });
}
function exportData(){let u=`api.php?action=export&type=orders&preset=${preset}`;if(dFrom&&dTo)u+=`&date_from=${dFrom}&date_to=${dTo}`;window.location=u;}
function exportPDF(){let u=`export-pdf.php?type=orders&preset=${preset}`;if(dFrom&&dTo)u+=`&date_from=${dFrom}&date_to=${dTo}`;window.open(u,'_blank');}
setPreset('month');
</script>
<?php require_once '../../includes/footer.php'; ?>
