<?php
// PATH: admin/modules/reports/sales.php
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
            <span class="material-symbols-outlined text-gray-400">trending_up</span> Sales Report
        </h1>
        <p class="text-sm text-gray-400 mt-1">วิเคราะห์ยอดขายและรายได้</p>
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
    <?php foreach($tabs as [$f,$k,$ic,$lb]): $active=($k==='sales'); ?>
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
            <button onclick="applyCustomDate()" class="bg-[#e60000] text-white px-5 py-2 rounded-full text-xs font-bold hover:bg-red-700 transition-colors">ดู</button>
        </div>
    </div>
</div>

<!-- Compare KPI -->
<div class="grid grid-cols-1 md:grid-cols-3 gap-4 mb-6" id="compareCards">
    <?php for($i=0;$i<3;$i++): ?>
    <div class="bg-white rounded-2xl p-5 animate-pulse"><div class="h-4 bg-gray-100 rounded w-24 mb-3"></div><div class="h-8 bg-gray-100 rounded w-36"></div></div>
    <?php endfor; ?>
</div>

<!-- Revenue Chart -->
<div class="bg-white rounded-2xl p-6 mb-6">
    <h3 class="font-bold text-gray-800 mb-4 flex items-center gap-2"><span class="material-symbols-outlined text-gray-400">show_chart</span> Revenue Trend</h3>
    <div class="h-64"><canvas id="salesChart"></canvas></div>
</div>

<!-- Category Breakdown + Table -->
<div class="grid grid-cols-1 lg:grid-cols-3 gap-6">
    <div class="bg-white rounded-2xl p-6">
        <h3 class="font-bold text-gray-800 mb-4 flex items-center gap-2"><span class="material-symbols-outlined text-gray-400">category</span> ยอดขายตามหมวด</h3>
        <div class="h-48"><canvas id="catChart"></canvas></div>
        <div id="catLegend" class="mt-4 space-y-2"></div>
    </div>
    <div class="lg:col-span-2 bg-white rounded-2xl overflow-hidden">
        <div class="px-6 py-4 border-b border-gray-50"><h3 class="font-bold text-gray-800 flex items-center gap-2"><span class="material-symbols-outlined text-gray-400">table_chart</span> ข้อมูลรายช่วงเวลา</h3></div>
        <div class="overflow-x-auto">
            <table class="w-full text-sm">
                <thead class="bg-gray-50 text-xs text-gray-400 uppercase"><tr>
                    <th class="p-4 text-left">ช่วงเวลา</th>
                    <th class="p-4 text-right">รายได้</th>
                    <th class="p-4 text-right">Commission</th>
                    <th class="p-4 text-right">Orders</th>
                    <th class="p-4 text-right">Avg Order</th>
                </tr></thead>
                <tbody id="salesTable" class="divide-y divide-gray-50"></tbody>
                <tfoot id="salesFoot" class="bg-gray-50 font-bold border-t border-gray-100"></tfoot>
            </table>
        </div>
    </div>
</div>

</div>
<style>.no-scrollbar::-webkit-scrollbar{display:none}</style>
<script>
let preset='month', dFrom='', dTo='', salesChart=null, catChart=null;
const COLORS=['#e60000','#3b82f6','#10b981','#f59e0b','#8b5cf6','#f97316','#06b6d4','#84cc16'];
function fmt(n){return '฿'+parseFloat(n||0).toLocaleString('th-TH',{minimumFractionDigits:0,maximumFractionDigits:0});}
function vs(pct){if(!pct)return '<span class="text-gray-400">—</span>';const up=pct>0;return `<span class="text-xs font-bold ${up?'text-emerald-500':'text-red-500'}">${up?'▲':'▼'} ${Math.abs(pct)}%</span>`;}

function setPreset(p){
    preset=p;dFrom='';dTo='';
    document.querySelectorAll('.preset-btn').forEach(b=>{b.classList.remove('bg-[#e60000]','text-white');b.classList.add('bg-gray-100','text-gray-600');});
    const activeBtn=document.getElementById('btn-'+p);if(activeBtn){activeBtn.classList.remove('bg-gray-100','text-gray-600','hover:bg-gray-200');activeBtn.classList.add('bg-[#e60000]','text-white','shadow-md');}
    loadData();
}
function applyCustomDate(){dFrom=document.getElementById('dateFrom').value;dTo=document.getElementById('dateTo').value;if(!dFrom||!dTo)return;document.querySelectorAll('.preset-btn').forEach(b=>{b.classList.remove('bg-[#e60000]','text-white');b.classList.add('bg-gray-100','text-gray-600');});loadData();}

function loadData(){
    let url=`api.php?action=sales&preset=${preset}`;
    if(dFrom&&dTo) url+=`&date_from=${dFrom}&date_to=${dTo}`;
    fetch(url)
    .then(r=>{if(!r.ok)throw new Error('HTTP '+r.status);return r.text().then(t=>{try{return JSON.parse(t);}catch(e){console.error('Not JSON:',t.substr(0,300));throw new Error('Bad JSON');}}); })
    .catch(e=>{ console.error('Report API error:', e); })
    .then(d=>{ if(!d||!d.success){if(d)console.error(d.message);return;}
                const s=d.summary, c=d.chart, cat=d.categories;

        document.getElementById('compareCards').innerHTML=`
            <div class="bg-white p-5 rounded-2xl">
                <p class="text-xs text-gray-400 font-bold uppercase mb-2">รายได้ช่วงนี้</p>
                <p class="text-2xl font-black text-gray-800">${fmt(s.current.rev)}</p>
                <div class="flex items-center gap-2 mt-2">${vs(s.revenue_pct)}<span class="text-xs text-gray-400">vs ช่วงก่อน (${fmt(s.prev.rev)})</span></div>
            </div>
            <div class="bg-white p-5 rounded-2xl">
                <p class="text-xs text-gray-400 font-bold uppercase mb-2">จำนวน Orders</p>
                <p class="text-2xl font-black text-gray-800">${parseInt(s.current.orders).toLocaleString()}</p>
                <div class="flex items-center gap-2 mt-2">${vs(s.orders_pct)}<span class="text-xs text-gray-400">vs ช่วงก่อน (${parseInt(s.prev.orders).toLocaleString()} orders)</span></div>
            </div>
            <div class="bg-white p-5 rounded-2xl">
                <p class="text-xs text-gray-400 font-bold uppercase mb-2">Avg Order Value</p>
                <p class="text-2xl font-black text-gray-800">${s.current.orders>0?fmt(s.current.rev/s.current.orders):'฿0'}</p>
                <p class="text-xs text-gray-400 mt-2">มูลค่าเฉลี่ยต่อออเดอร์</p>
            </div>`;

        // Sales chart
        if(salesChart)salesChart.destroy();
        const ctx=document.getElementById('salesChart').getContext('2d');
        const g=ctx.createLinearGradient(0,0,0,250);
        g.addColorStop(0,'rgba(230,0,0,0.12)');g.addColorStop(1,'rgba(230,0,0,0)');
        salesChart=new Chart(ctx,{type:'bar',data:{labels:c.map(x=>x.label),datasets:[
            {label:'รายได้',data:c.map(x=>parseFloat(x.revenue)),backgroundColor:c.map((_,i)=>i===c.length-1?'rgba(230,0,0,0.2)':'rgba(230,0,0,0.15)'),borderColor:'#e60000',borderWidth:2,borderRadius:8,type:'bar',yAxisID:'y'},
            {label:'Commission',data:c.map(x=>parseFloat(x.commission)),borderColor:'#3b82f6',borderWidth:2,tension:0.4,type:'line',pointRadius:3,fill:false,yAxisID:'y'}
        ]},options:{responsive:true,maintainAspectRatio:false,plugins:{legend:{display:false},tooltip:{backgroundColor:'#111',padding:12,cornerRadius:12}},scales:{x:{grid:{display:false},border:{display:false},ticks:{font:{size:10},color:'#9ca3af'}},y:{grid:{color:'#f3f4f6'},border:{display:false},ticks:{font:{size:10},color:'#9ca3af',callback:v=>'฿'+(v>=1000?(v/1000).toFixed(0)+'k':v)}}}}});

        // Category chart
        if(catChart)catChart.destroy();
        catChart=new Chart(document.getElementById('catChart'),{type:'doughnut',data:{labels:cat.map(x=>x.cat),datasets:[{data:cat.map(x=>parseFloat(x.revenue)),backgroundColor:COLORS,borderWidth:2,borderColor:'#fff'}]},options:{responsive:true,maintainAspectRatio:false,plugins:{legend:{display:false}},cutout:'60%'}});
        const catTotal=cat.reduce((a,b)=>a+parseFloat(b.revenue),0);
        document.getElementById('catLegend').innerHTML=cat.map((x,i)=>`<div class="flex items-center justify-between text-xs"><div class="flex items-center gap-1.5"><span class="w-2.5 h-2.5 rounded-full" style="background:${COLORS[i]};display:inline-block"></span><span class="text-gray-600 truncate max-w-[120px]">${x.cat}</span></div><span class="font-bold text-gray-700">${catTotal>0?Math.round(parseFloat(x.revenue)/catTotal*100):0}%</span></div>`).join('');

        // Table
        let tTotal=0,cTotal=0,oTotal=0;
        document.getElementById('salesTable').innerHTML=c.map(row=>{
            tTotal+=parseFloat(row.revenue);cTotal+=parseFloat(row.commission);oTotal+=parseInt(row.orders);
            return `<tr class="hover:bg-gray-50/50"><td class="p-4 font-bold text-gray-700">${row.label}</td><td class="p-4 text-right font-bold text-[#e60000]">${fmt(row.revenue)}</td><td class="p-4 text-right text-blue-600 font-bold">${fmt(row.commission)}</td><td class="p-4 text-right">${parseInt(row.orders).toLocaleString()}</td><td class="p-4 text-right text-gray-500">${fmt(row.avg_order)}</td></tr>`;
        }).join('');
        document.getElementById('salesFoot').innerHTML=`<tr><td class="p-4 text-gray-500">รวม</td><td class="p-4 text-right text-[#e60000]">${fmt(tTotal)}</td><td class="p-4 text-right text-blue-600">${fmt(cTotal)}</td><td class="p-4 text-right">${oTotal.toLocaleString()}</td><td class="p-4"></td></tr>`;
    });
}
function exportData(){let u=`api.php?action=export&type=sales&preset=${preset}`;if(dFrom&&dTo)u+=`&date_from=${dFrom}&date_to=${dTo}`;window.location=u;}
function exportPDF(){let u=`export-pdf.php?type=sales&preset=${preset}`;if(dFrom&&dTo)u+=`&date_from=${dFrom}&date_to=${dTo}`;window.open(u,'_blank');}
setPreset('month');
</script>
<?php require_once '../../includes/footer.php'; ?>
