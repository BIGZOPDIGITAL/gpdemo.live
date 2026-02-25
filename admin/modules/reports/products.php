<?php
// PATH: admin/modules/reports/products.php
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
            <span class="material-symbols-outlined text-gray-400">inventory_2</span> Products Report
        </h1>
        <p class="text-sm text-gray-400 mt-1">วิเคราะห์สินค้าขายดี, สินค้าไม่เคลื่อนไหว, และ Stock Alert</p>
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
    <?php foreach($tabs as [$f,$k,$ic,$lb]): $active=($k==='products'); ?>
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

<!-- KPI Cards -->
<div class="grid grid-cols-2 lg:grid-cols-4 gap-4 mb-6" id="kpiCards">
    <?php for($i=0;$i<4;$i++): ?><div class="bg-white rounded-2xl p-5 animate-pulse"><div class="h-4 bg-gray-100 rounded w-20 mb-3"></div><div class="h-8 bg-gray-100 rounded w-28"></div></div><?php endfor; ?>
</div>

<!-- Charts Row -->
<div class="grid grid-cols-1 lg:grid-cols-3 gap-6 mb-6">
    <!-- Category Sales -->
    <div class="bg-white rounded-2xl p-6">
        <h3 class="font-bold text-gray-800 mb-4 flex items-center gap-2">
            <span class="material-symbols-outlined text-gray-400">category</span> ยอดขายตามหมวดหมู่
        </h3>
        <div class="h-48"><canvas id="categoryChart"></canvas></div>
        <div id="categoryLegend" class="mt-4 space-y-2"></div>
    </div>
    
    <!-- Sales Trend -->
    <div class="lg:col-span-2 bg-white rounded-2xl p-6">
        <h3 class="font-bold text-gray-800 mb-4 flex items-center gap-2">
            <span class="material-symbols-outlined text-gray-400">show_chart</span> Product Sales Trend
        </h3>
        <div class="h-56"><canvas id="salesTrendChart"></canvas></div>
    </div>
</div>

<!-- Tables Row -->
<div class="grid grid-cols-1 lg:grid-cols-2 gap-6 mb-6">
    <!-- Top Selling Products -->
    <div class="bg-white rounded-2xl overflow-hidden">
        <div class="px-6 py-4 border-b border-gray-50 flex justify-between items-center">
            <h3 class="font-bold text-gray-800 flex items-center gap-2">
                <span class="material-symbols-outlined text-gray-400">trending_up</span> Top 10 สินค้าขายดี
            </h3>
            <span class="text-xs text-gray-400 bg-gray-100 px-3 py-1 rounded-full" id="topSellingPeriod">—</span>
        </div>
        <div id="topSellingTable" class="divide-y divide-gray-50 max-h-96 overflow-y-auto"></div>
    </div>
    
    <!-- Low Stock Alert -->
    <div class="bg-white rounded-2xl overflow-hidden">
        <div class="px-6 py-4 border-b border-gray-50 flex justify-between items-center">
            <h3 class="font-bold text-gray-800 flex items-center gap-2">
                <span class="material-symbols-outlined text-gray-400">warning</span> Stock Alert (ใกล้หมด)
            </h3>
            <span class="text-xs text-orange-600 bg-orange-100 px-3 py-1 rounded-full font-bold" id="lowStockCount">—</span>
        </div>
        <div id="lowStockTable" class="divide-y divide-gray-50 max-h-96 overflow-y-auto"></div>
    </div>
</div>

<!-- Never Sold & High Margin -->
<div class="grid grid-cols-1 lg:grid-cols-2 gap-6">
    <!-- Never Sold Products -->
    <div class="bg-white rounded-2xl overflow-hidden">
        <div class="px-6 py-4 border-b border-gray-50 flex justify-between items-center">
            <h3 class="font-bold text-gray-800 flex items-center gap-2">
                <span class="material-symbols-outlined text-gray-400">block</span> สินค้าไม่เคยขาย
            </h3>
            <span class="text-xs text-red-600 bg-red-100 px-3 py-1 rounded-full font-bold" id="neverSoldCount">—</span>
        </div>
        <div id="neverSoldTable" class="divide-y divide-gray-50 max-h-80 overflow-y-auto"></div>
    </div>
    
    <!-- High Margin Products -->
    <div class="bg-white rounded-2xl overflow-hidden">
        <div class="px-6 py-4 border-b border-gray-50 flex justify-between items-center">
            <h3 class="font-bold text-gray-800 flex items-center gap-2">
                <span class="material-symbols-outlined text-gray-400">diamond</span> สินค้า Margin สูง
            </h3>
        </div>
        <div id="highMarginTable" class="divide-y divide-gray-50 max-h-80 overflow-y-auto"></div>
    </div>
</div>

</div>

<style>.no-scrollbar::-webkit-scrollbar{display:none}</style>
<script>
let preset='month', dFrom='', dTo='';
let categoryChart=null, salesTrendChart=null;
const COLORS=['#e60000','#3b82f6','#10b981','#f59e0b','#8b5cf6','#f97316','#06b6d4','#84cc16','#ec4899','#64748b'];

function fmt(n){return '฿'+parseFloat(n||0).toLocaleString('th-TH',{minimumFractionDigits:0,maximumFractionDigits:0});}
function fmtN(n){return parseInt(n||0).toLocaleString('th-TH');}
function vs(pct){if(!pct&&pct!==0)return'';const up=pct>=0;return`<span class="text-xs font-bold ${up?'text-emerald-500':'text-red-500'}">${up?'▲':'▼'} ${Math.abs(pct)}%</span>`;}

function setPreset(p){
    preset=p;dFrom='';dTo='';
    document.querySelectorAll('.preset-btn').forEach(b=>{b.classList.remove('bg-[#e60000]','text-white');b.classList.add('bg-gray-100','text-gray-600');});
    const btn=document.getElementById('btn-'+p);
    if(btn){btn.classList.remove('bg-gray-100','text-gray-600');btn.classList.add('bg-[#e60000]','text-white');}
    loadData();
}

function applyCustomDate(){
    dFrom=document.getElementById('dateFrom').value;
    dTo=document.getElementById('dateTo').value;
    if(!dFrom||!dTo)return;
    document.querySelectorAll('.preset-btn').forEach(b=>{b.classList.remove('bg-[#e60000]','text-white');b.classList.add('bg-gray-100','text-gray-600');});
    loadData();
}

function loadData(){
    let url=`api.php?action=products&preset=${preset}`;
    if(dFrom&&dTo) url+=`&date_from=${dFrom}&date_to=${dTo}`;
    
    fetch(url)
    .then(r=>{if(!r.ok)throw new Error('HTTP '+r.status);return r.json();})
    .catch(e=>{console.error('Products API error:',e);})
    .then(d=>{
        if(!d||!d.success){if(d)console.error(d.message);return;}
        
        const k=d.kpi;
        
        // KPI Cards
        document.getElementById('kpiCards').innerHTML=`
            <div class="bg-gradient-to-br from-[#e60000] to-red-700 text-white p-5 rounded-2xl relative overflow-hidden">
                <div class="absolute -top-3 -right-3 w-20 h-20 bg-white/10 rounded-full"></div>
                <span class="material-symbols-outlined text-white/60 text-2xl mb-3 block">inventory_2</span>
                <p class="text-2xl font-black">${fmtN(k.total_products)}</p>
                <p class="text-xs text-white/70 mt-1">สินค้าทั้งหมด</p>
                <p class="text-xs text-white/50 mt-0.5">Active: ${fmtN(k.active_products)}</p>
            </div>
            <div class="bg-white p-5 rounded-2xl">
                <span class="material-symbols-outlined text-gray-400 text-2xl mb-2 block">local_mall</span>
                <p class="text-2xl font-black text-gray-800">${fmtN(k.sold_qty)}</p>
                <p class="text-xs text-gray-400 mt-1">ขายได้ (ชิ้น)</p>
                <div class="mt-1 text-xs">${vs(k.sold_pct)}</div>
            </div>
            <div class="bg-white p-5 rounded-2xl">
                <span class="material-symbols-outlined text-gray-400 text-2xl mb-2 block">payments</span>
                <p class="text-2xl font-black text-gray-800">${fmt(k.revenue)}</p>
                <p class="text-xs text-gray-400 mt-1">รายได้จากสินค้า</p>
            </div>
            <div class="bg-white p-5 rounded-2xl">
                <span class="material-symbols-outlined text-gray-400 text-2xl mb-2 block">avg_pace</span>
                <p class="text-2xl font-black text-gray-800">${fmt(k.avg_price)}</p>
                <p class="text-xs text-gray-400 mt-1">ราคาเฉลี่ย</p>
            </div>`;
        
        // Category Chart
        if(categoryChart)categoryChart.destroy();
        const cats=d.categories;
        const catTotal=cats.reduce((a,b)=>a+parseFloat(b.revenue),0);
        categoryChart=new Chart(document.getElementById('categoryChart'),{
            type:'doughnut',
            data:{
                labels:cats.map(c=>c.name),
                datasets:[{data:cats.map(c=>parseFloat(c.revenue)),backgroundColor:COLORS,borderWidth:2,borderColor:'#fff'}]
            },
            options:{responsive:true,maintainAspectRatio:false,plugins:{legend:{display:false}},cutout:'65%'}
        });
        document.getElementById('categoryLegend').innerHTML=cats.slice(0,5).map((c,i)=>`
            <div class="flex items-center justify-between text-xs">
                <div class="flex items-center gap-1.5">
                    <span class="w-2.5 h-2.5 rounded-full" style="background:${COLORS[i]}"></span>
                    <span class="text-gray-600 truncate max-w-[100px]">${c.name}</span>
                </div>
                <span class="font-bold text-gray-700">${catTotal>0?Math.round(parseFloat(c.revenue)/catTotal*100):0}%</span>
            </div>`).join('');
        
        // Sales Trend Chart
        if(salesTrendChart)salesTrendChart.destroy();
        const trend=d.trend;
        const ctx=document.getElementById('salesTrendChart').getContext('2d');
        const g=ctx.createLinearGradient(0,0,0,200);
        g.addColorStop(0,'rgba(230,0,0,0.15)');g.addColorStop(1,'rgba(230,0,0,0)');
        salesTrendChart=new Chart(ctx,{
            type:'line',
            data:{
                labels:trend.map(t=>t.label),
                datasets:[
                    {label:'รายได้',data:trend.map(t=>parseFloat(t.revenue)),borderColor:'#e60000',backgroundColor:g,borderWidth:2.5,fill:true,tension:0.4,pointRadius:3,yAxisID:'y'},
                    {label:'จำนวนขาย',data:trend.map(t=>parseInt(t.qty)),borderColor:'#3b82f6',backgroundColor:'transparent',borderWidth:2,tension:0.4,pointRadius:3,borderDash:[4,3],yAxisID:'y1'}
                ]
            },
            options:{
                responsive:true,maintainAspectRatio:false,
                plugins:{legend:{display:false},tooltip:{backgroundColor:'#111',padding:12,cornerRadius:12}},
                scales:{
                    x:{grid:{display:false},border:{display:false},ticks:{font:{size:10},color:'#9ca3af'}},
                    y:{grid:{color:'#f3f4f6'},border:{display:false},ticks:{font:{size:10},color:'#9ca3af',callback:v=>'฿'+(v>=1000?(v/1000).toFixed(0)+'k':v)}},
                    y1:{position:'right',grid:{display:false},border:{display:false},ticks:{font:{size:10},color:'#9ca3af'}}
                }
            }
        });
        
        // Top Selling Table
        document.getElementById('topSellingPeriod').textContent=d.period;
        document.getElementById('topSellingTable').innerHTML=d.top_selling.length?d.top_selling.map((p,i)=>`
            <div class="px-6 py-3.5 flex items-center gap-3 hover:bg-gray-50/50">
                <span class="w-7 h-7 rounded-full ${i===0?'bg-amber-100 text-amber-600':i===1?'bg-gray-200 text-gray-600':i===2?'bg-orange-100 text-orange-600':'bg-gray-100 text-gray-500'} flex items-center justify-center text-xs font-black shrink-0">${i+1}</span>
                <div class="flex-1 min-w-0">
                    <p class="text-sm font-bold text-gray-800 truncate">${p.name}</p>
                    <p class="text-xs text-gray-400">${fmtN(p.sold)} ชิ้น</p>
                </div>
                <span class="font-black text-[#e60000] text-sm">${fmt(p.revenue)}</span>
            </div>`).join(''):'<div class="p-8 text-center text-gray-300"><span class="material-symbols-outlined text-4xl block mb-2">inventory_2</span>ไม่มีข้อมูล</div>';
        
        // Low Stock Table
        document.getElementById('lowStockCount').textContent=d.low_stock.length+' รายการ';
        document.getElementById('lowStockTable').innerHTML=d.low_stock.length?d.low_stock.map(p=>`
            <div class="px-6 py-3.5 flex items-center gap-3 hover:bg-gray-50/50">
                <div class="w-10 h-10 rounded-xl bg-orange-100 flex items-center justify-center shrink-0">
                    <span class="material-symbols-outlined text-orange-600">warning</span>
                </div>
                <div class="flex-1 min-w-0">
                    <p class="text-sm font-bold text-gray-800 truncate">${p.name}</p>
                    <p class="text-xs text-gray-400">${p.shop_name||'—'}</p>
                </div>
                <div class="text-right">
                    <p class="font-black text-orange-600">${fmtN(p.stock)}</p>
                    <p class="text-xs text-gray-400">เหลือ</p>
                </div>
            </div>`).join(''):'<div class="p-8 text-center text-gray-300"><span class="material-symbols-outlined text-4xl block mb-2">check_circle</span>ไม่มี Stock Alert</div>';
        
        // Never Sold Table
        document.getElementById('neverSoldCount').textContent=d.never_sold.length+' รายการ';
        document.getElementById('neverSoldTable').innerHTML=d.never_sold.length?d.never_sold.slice(0,10).map(p=>`
            <div class="px-6 py-3.5 flex items-center gap-3 hover:bg-gray-50/50">
                <div class="w-10 h-10 rounded-xl bg-red-100 flex items-center justify-center shrink-0">
                    <span class="material-symbols-outlined text-red-500">block</span>
                </div>
                <div class="flex-1 min-w-0">
                    <p class="text-sm font-bold text-gray-800 truncate">${p.name}</p>
                    <p class="text-xs text-gray-400">สร้าง: ${p.created_at}</p>
                </div>
                <span class="font-bold text-gray-500 text-sm">${fmt(p.price)}</span>
            </div>`).join(''):'<div class="p-8 text-center text-gray-300"><span class="material-symbols-outlined text-4xl block mb-2">celebration</span>ทุกสินค้าขายได้!</div>';
        
        // High Margin Table
        document.getElementById('highMarginTable').innerHTML=d.high_margin.length?d.high_margin.map((p,i)=>`
            <div class="px-6 py-3.5 flex items-center gap-3 hover:bg-gray-50/50">
                <span class="w-7 h-7 rounded-lg bg-emerald-100 text-emerald-600 flex items-center justify-center text-xs font-black shrink-0">${i+1}</span>
                <div class="flex-1 min-w-0">
                    <p class="text-sm font-bold text-gray-800 truncate">${p.name}</p>
                    <p class="text-xs text-gray-400">${fmt(p.price)}</p>
                </div>
                <div class="text-right">
                    <p class="font-black text-emerald-600">${p.margin}%</p>
                    <p class="text-xs text-gray-400">Margin</p>
                </div>
            </div>`).join(''):'<div class="p-8 text-center text-gray-300"><span class="material-symbols-outlined text-4xl block mb-2">diamond</span>ไม่มีข้อมูล</div>';
    });
}

function exportData(){
    let url=`api.php?action=export&type=products&preset=${preset}`;
    if(dFrom&&dTo) url+=`&date_from=${dFrom}&date_to=${dTo}`;
    window.location=url;
}

function exportPDF(){
    let url=`export-pdf.php?type=products&preset=${preset}`;
    if(dFrom&&dTo) url+=`&date_from=${dFrom}&date_to=${dTo}`;
    window.open(url,'_blank');
}

setPreset('month');
</script>

<?php require_once '../../includes/footer.php'; ?>
