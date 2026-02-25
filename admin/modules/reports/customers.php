<?php
// PATH: admin/modules/reports/customers.php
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
            <span class="material-symbols-outlined text-gray-400">group</span> Customers Report
        </h1>
        <p class="text-sm text-gray-400 mt-1">วิเคราะห์ลูกค้า, พฤติกรรมการซื้อ, และ Customer Lifetime Value</p>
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
    <?php foreach($tabs as [$f,$k,$ic,$lb]): $active=($k==='customers'); ?>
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
    <!-- New vs Returning -->
    <div class="bg-white rounded-2xl p-6">
        <h3 class="font-bold text-gray-800 mb-4 flex items-center gap-2">
            <span class="material-symbols-outlined text-gray-400">pie_chart</span> ลูกค้าใหม่ vs เก่า
        </h3>
        <div class="h-48"><canvas id="newVsReturningChart"></canvas></div>
        <div id="newVsReturningLegend" class="mt-4 space-y-2"></div>
    </div>
    
    <!-- Customer Growth Trend -->
    <div class="lg:col-span-2 bg-white rounded-2xl p-6">
        <h3 class="font-bold text-gray-800 mb-4 flex items-center gap-2">
            <span class="material-symbols-outlined text-gray-400">show_chart</span> Customer Growth Trend
        </h3>
        <div class="flex gap-4 mb-4 text-xs">
            <span class="flex items-center gap-1"><span class="w-3 h-3 rounded-full bg-[#e60000] inline-block"></span> สมาชิกใหม่</span>
            <span class="flex items-center gap-1"><span class="w-3 h-3 rounded-full bg-blue-400 inline-block"></span> มีคำสั่งซื้อ</span>
        </div>
        <div class="h-56"><canvas id="growthChart"></canvas></div>
    </div>
</div>

<!-- Customer Segments + Top Customers -->
<div class="grid grid-cols-1 lg:grid-cols-3 gap-6 mb-6">
    <!-- Customer Segments -->
    <div class="bg-white rounded-2xl p-6">
        <h3 class="font-bold text-gray-800 mb-5 flex items-center gap-2">
            <span class="material-symbols-outlined text-gray-400">donut_large</span> Customer Segments
        </h3>
        <div id="segmentsView" class="space-y-3"></div>
    </div>
    
    <!-- Top Customers by LTV -->
    <div class="lg:col-span-2 bg-white rounded-2xl overflow-hidden">
        <div class="px-6 py-4 border-b border-gray-50 flex justify-between items-center">
            <h3 class="font-bold text-gray-800 flex items-center gap-2">
                <span class="material-symbols-outlined text-gray-400">diamond</span> Top Customers (LTV)
            </h3>
        </div>
        <div class="overflow-x-auto">
            <table class="w-full text-sm">
                <thead class="bg-gray-50 text-xs text-gray-400 uppercase">
                    <tr>
                        <th class="p-4 text-left">#</th>
                        <th class="p-4 text-left">ลูกค้า</th>
                        <th class="p-4 text-right">Orders</th>
                        <th class="p-4 text-right">LTV</th>
                        <th class="p-4 text-right">Avg Order</th>
                        <th class="p-4 text-left">สมัคร</th>
                    </tr>
                </thead>
                <tbody id="topCustomersTable" class="divide-y divide-gray-50"></tbody>
            </table>
        </div>
    </div>
</div>

<!-- Purchase Frequency + Inactive Customers -->
<div class="grid grid-cols-1 lg:grid-cols-2 gap-6">
    <!-- Purchase Frequency -->
    <div class="bg-white rounded-2xl p-6">
        <h3 class="font-bold text-gray-800 mb-5 flex items-center gap-2">
            <span class="material-symbols-outlined text-gray-400">repeat</span> ความถี่การซื้อ
        </h3>
        <div id="frequencyView" class="space-y-3"></div>
    </div>
    
    <!-- At-Risk Customers -->
    <div class="bg-white rounded-2xl overflow-hidden">
        <div class="px-6 py-4 border-b border-gray-50 flex justify-between items-center">
            <h3 class="font-bold text-gray-800 flex items-center gap-2">
                <span class="material-symbols-outlined text-gray-400">person_off</span> ลูกค้าเสี่ยงหาย (ไม่ซื้อ 90+ วัน)
            </h3>
            <span class="text-xs text-orange-600 bg-orange-100 px-3 py-1 rounded-full font-bold" id="atRiskCount">—</span>
        </div>
        <div id="atRiskTable" class="divide-y divide-gray-50 max-h-80 overflow-y-auto"></div>
    </div>
</div>

</div>

<style>.no-scrollbar::-webkit-scrollbar{display:none}</style>
<script>
let preset='month', dFrom='', dTo='';
let newVsReturningChart=null, growthChart=null;
const COLORS=['#e60000','#3b82f6','#10b981','#f59e0b','#8b5cf6'];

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
    let url=`api.php?action=customers&preset=${preset}`;
    if(dFrom&&dTo) url+=`&date_from=${dFrom}&date_to=${dTo}`;
    
    fetch(url)
    .then(r=>{if(!r.ok)throw new Error('HTTP '+r.status);return r.json();})
    .catch(e=>{console.error('Customers API error:',e);})
    .then(d=>{
        if(!d||!d.success){if(d)console.error(d.message);return;}
        
        const k=d.kpi;
        
        // KPI Cards
        document.getElementById('kpiCards').innerHTML=`
            <div class="bg-gradient-to-br from-[#e60000] to-red-700 text-white p-5 rounded-2xl relative overflow-hidden">
                <div class="absolute -top-3 -right-3 w-20 h-20 bg-white/10 rounded-full"></div>
                <span class="material-symbols-outlined text-white/60 text-2xl mb-3 block">group</span>
                <p class="text-2xl font-black">${fmtN(k.total_customers)}</p>
                <p class="text-xs text-white/70 mt-1">ลูกค้าทั้งหมด</p>
                <div class="mt-2 flex items-center gap-1">${vs(k.growth_pct)}<span class="text-[10px] text-white/50">vs ช่วงก่อน</span></div>
            </div>
            <div class="bg-white p-5 rounded-2xl">
                <span class="material-symbols-outlined text-gray-400 text-2xl mb-2 block">person_add</span>
                <p class="text-2xl font-black text-gray-800">${fmtN(k.new_customers)}</p>
                <p class="text-xs text-gray-400 mt-1">ลูกค้าใหม่</p>
                <div class="mt-1 text-xs">${vs(k.new_pct)}</div>
            </div>
            <div class="bg-white p-5 rounded-2xl">
                <span class="material-symbols-outlined text-gray-400 text-2xl mb-2 block">repeat</span>
                <p class="text-2xl font-black text-gray-800">${fmtN(k.returning_customers)}</p>
                <p class="text-xs text-gray-400 mt-1">ลูกค้ากลับมาซื้อ</p>
                <p class="text-xs text-emerald-600 font-bold mt-1">${k.retention_rate}% retention</p>
            </div>
            <div class="bg-white p-5 rounded-2xl">
                <span class="material-symbols-outlined text-gray-400 text-2xl mb-2 block">payments</span>
                <p class="text-2xl font-black text-gray-800">${fmt(k.avg_ltv)}</p>
                <p class="text-xs text-gray-400 mt-1">Avg. Customer LTV</p>
            </div>`;
        
        // New vs Returning Chart
        if(newVsReturningChart)newVsReturningChart.destroy();
        const nvr=d.new_vs_returning;
        newVsReturningChart=new Chart(document.getElementById('newVsReturningChart'),{
            type:'doughnut',
            data:{
                labels:['ลูกค้าใหม่','ลูกค้าเก่า'],
                datasets:[{data:[nvr.new_count,nvr.returning_count],backgroundColor:['#e60000','#3b82f6'],borderWidth:2,borderColor:'#fff'}]
            },
            options:{responsive:true,maintainAspectRatio:false,plugins:{legend:{display:false}},cutout:'68%'}
        });
        const nvrTotal=nvr.new_count+nvr.returning_count;
        document.getElementById('newVsReturningLegend').innerHTML=`
            <div class="flex items-center justify-between text-xs">
                <div class="flex items-center gap-1.5"><span class="w-2.5 h-2.5 rounded-full bg-[#e60000]"></span><span class="text-gray-600">ลูกค้าใหม่</span></div>
                <span class="font-bold text-gray-700">${fmtN(nvr.new_count)} (${nvrTotal>0?Math.round(nvr.new_count/nvrTotal*100):0}%)</span>
            </div>
            <div class="flex items-center justify-between text-xs">
                <div class="flex items-center gap-1.5"><span class="w-2.5 h-2.5 rounded-full bg-blue-500"></span><span class="text-gray-600">ลูกค้าเก่า</span></div>
                <span class="font-bold text-gray-700">${fmtN(nvr.returning_count)} (${nvrTotal>0?Math.round(nvr.returning_count/nvrTotal*100):0}%)</span>
            </div>`;
        
        // Growth Trend Chart
        if(growthChart)growthChart.destroy();
        const trend=d.growth_trend;
        const ctx=document.getElementById('growthChart').getContext('2d');
        const g=ctx.createLinearGradient(0,0,0,200);
        g.addColorStop(0,'rgba(230,0,0,0.15)');g.addColorStop(1,'rgba(230,0,0,0)');
        growthChart=new Chart(ctx,{
            type:'line',
            data:{
                labels:trend.map(t=>t.label),
                datasets:[
                    {label:'สมาชิกใหม่',data:trend.map(t=>parseInt(t.new_users)),borderColor:'#e60000',backgroundColor:g,borderWidth:2.5,fill:true,tension:0.4,pointRadius:3},
                    {label:'มีคำสั่งซื้อ',data:trend.map(t=>parseInt(t.buyers)),borderColor:'#60a5fa',backgroundColor:'transparent',borderWidth:2,tension:0.4,pointRadius:3,borderDash:[4,3]}
                ]
            },
            options:{
                responsive:true,maintainAspectRatio:false,
                plugins:{legend:{display:false},tooltip:{backgroundColor:'#111',padding:12,cornerRadius:12}},
                scales:{
                    x:{grid:{display:false},border:{display:false},ticks:{font:{size:10},color:'#9ca3af'}},
                    y:{grid:{color:'#f3f4f6'},border:{display:false},ticks:{font:{size:10},color:'#9ca3af'}}
                }
            }
        });
        
        // Customer Segments
        const seg=d.segments;
        const segTotal=seg.reduce((a,s)=>a+s.count,0);
        document.getElementById('segmentsView').innerHTML=seg.map((s,i)=>`
            <div class="p-3 rounded-xl bg-gray-50 hover:bg-gray-100 transition-colors">
                <div class="flex items-center justify-between mb-2">
                    <span class="text-sm font-bold text-gray-700">${s.name}</span>
                    <span class="text-sm font-black text-gray-800">${fmtN(s.count)}</span>
                </div>
                <div class="w-full bg-gray-200 rounded-full h-1.5">
                    <div class="h-1.5 rounded-full transition-all" style="width:${segTotal>0?Math.round(s.count/segTotal*100):0}%;background:${COLORS[i]}"></div>
                </div>
                <p class="text-xs text-gray-400 mt-1.5">${s.description}</p>
            </div>`).join('');
        
        // Top Customers Table
        const medals=['🥇','🥈','🥉'];
        document.getElementById('topCustomersTable').innerHTML=d.top_customers.length?d.top_customers.map((c,i)=>`
            <tr class="hover:bg-gray-50/50">
                <td class="p-4 font-black text-gray-500">${medals[i]||i+1}</td>
                <td class="p-4">
                    <p class="font-bold text-gray-800">${c.name}</p>
                    <p class="text-xs text-gray-400">${c.email}</p>
                </td>
                <td class="p-4 text-right font-bold">${fmtN(c.orders)}</td>
                <td class="p-4 text-right font-black text-[#e60000]">${fmt(c.ltv)}</td>
                <td class="p-4 text-right text-gray-600">${fmt(c.avg_order)}</td>
                <td class="p-4 text-gray-400 text-sm">${c.joined}</td>
            </tr>`).join(''):'<tr><td colspan="6" class="p-8 text-center text-gray-300">ไม่มีข้อมูล</td></tr>';
        
        // Purchase Frequency
        const freq=d.frequency;
        document.getElementById('frequencyView').innerHTML=freq.map((f,i)=>`
            <div class="flex items-center gap-3">
                <div class="w-10 h-10 rounded-xl flex items-center justify-center shrink-0" style="background:${COLORS[i]}20">
                    <span class="font-black text-sm" style="color:${COLORS[i]}">${f.label}</span>
                </div>
                <div class="flex-1">
                    <div class="flex justify-between text-sm mb-1">
                        <span class="text-gray-600">${f.name}</span>
                        <span class="font-bold text-gray-800">${fmtN(f.count)}</span>
                    </div>
                    <div class="w-full bg-gray-100 rounded-full h-1.5">
                        <div class="h-1.5 rounded-full" style="width:${f.pct}%;background:${COLORS[i]}"></div>
                    </div>
                </div>
            </div>`).join('');
        
        // At-Risk Customers
        document.getElementById('atRiskCount').textContent=d.at_risk.length+' คน';
        document.getElementById('atRiskTable').innerHTML=d.at_risk.length?d.at_risk.map(c=>`
            <div class="px-6 py-3.5 flex items-center gap-3 hover:bg-gray-50/50">
                <div class="w-10 h-10 rounded-full bg-orange-100 flex items-center justify-center shrink-0">
                    <span class="material-symbols-outlined text-orange-600 text-lg">person_off</span>
                </div>
                <div class="flex-1 min-w-0">
                    <p class="text-sm font-bold text-gray-800 truncate">${c.name}</p>
                    <p class="text-xs text-gray-400">ซื้อครั้งสุดท้าย: ${c.last_order}</p>
                </div>
                <div class="text-right">
                    <p class="font-bold text-orange-600">${c.days_inactive} วัน</p>
                    <p class="text-xs text-gray-400">ไม่มี activity</p>
                </div>
            </div>`).join(''):'<div class="p-8 text-center text-gray-300"><span class="material-symbols-outlined text-4xl block mb-2">sentiment_satisfied</span>ไม่มีลูกค้าเสี่ยงหาย</div>';
    });
}

function exportData(){
    let url=`api.php?action=export&type=customers&preset=${preset}`;
    if(dFrom&&dTo) url+=`&date_from=${dFrom}&date_to=${dTo}`;
    window.location=url;
}

function exportPDF(){
    let url=`export-pdf.php?type=customers&preset=${preset}`;
    if(dFrom&&dTo) url+=`&date_from=${dFrom}&date_to=${dTo}`;
    window.open(url,'_blank');
}

setPreset('month');
</script>

<?php require_once '../../includes/footer.php'; ?>
