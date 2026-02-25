<?php
// PATH: admin/modules/reports/sellers.php
session_start();
require_once '../../../config/database.php';
require_once '../../includes/header.php';
if (!isset($_SESSION['admin_id'])) { header("Location: ../../login.php"); exit(); }
?>
<script src="https://cdn.jsdelivr.net/npm/chart.js@4.4.0/dist/chart.umd.min.js"></script>
<div class="p-6 md:p-8 bg-[#f8fafc] min-h-screen">
<div class="flex justify-between items-center mb-6">
    <div>
        <h1 class="text-2xl font-black text-gray-800 tracking-tight flex items-center gap-2"><span class="material-symbols-outlined text-gray-400">storefront</span> Sellers Report</h1>
        <p class="text-sm text-gray-400 mt-1">วิเคราะห์ประสิทธิภาพร้านค้า</p>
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
    <?php foreach($tabs as [$f,$k,$ic,$lb]): $active=($k==='sellers'); ?>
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

<!-- Summary Cards -->
<div class="grid grid-cols-2 lg:grid-cols-3 gap-4 mb-6" id="summaryCards">
    <?php for($i=0;$i<3;$i++): ?><div class="bg-white rounded-2xl p-5 animate-pulse"><div class="h-4 bg-gray-100 rounded w-20 mb-3"></div><div class="h-8 bg-gray-100 rounded w-28"></div></div><?php endfor; ?>
</div>

<!-- Chart -->
<div class="bg-white rounded-2xl p-6 mb-6">
    <h3 class="font-bold text-gray-800 mb-4 flex items-center gap-2"><span class="material-symbols-outlined text-gray-400">show_chart</span> Seller Earnings Trend</h3>
    <div class="h-48"><canvas id="earnChart"></canvas></div>
</div>

<!-- Seller Rankings Table -->
<div class="bg-white rounded-2xl overflow-hidden">
    <div class="px-6 py-4 border-b border-gray-50"><h3 class="font-bold text-gray-800 flex items-center gap-2"><span class="material-symbols-outlined text-gray-400">leaderboard</span> Seller Rankings</h3></div>
    <div class="overflow-x-auto">
        <table class="w-full text-sm">
            <thead class="bg-gray-50 text-xs text-gray-400 uppercase tracking-wider">
                <tr>
                    <th class="p-4 text-left w-10">#</th>
                    <th class="p-4 text-left">ร้านค้า</th>
                    <th class="p-4 text-right">GMV</th>
                    <th class="p-4 text-right">ร้านได้รับ</th>
                    <th class="p-4 text-right">Commission GP</th>
                    <th class="p-4 text-right">Orders</th>
                    <th class="p-4 text-right">รอโอน</th>
                </tr>
            </thead>
            <tbody id="sellerTable" class="divide-y divide-gray-50"></tbody>
        </table>
    </div>
</div>
</div>

<style>.no-scrollbar::-webkit-scrollbar{display:none}</style>
<script>
let preset='month',dFrom='',dTo='',earnChart=null;
const COLORS=['#e60000','#3b82f6','#10b981','#f59e0b','#8b5cf6','#f97316','#06b6d4','#84cc16'];
function fmt(n){return '฿'+parseFloat(n||0).toLocaleString('th-TH',{minimumFractionDigits:0,maximumFractionDigits:0});}

function setPreset(p){preset=p;dFrom='';dTo='';document.querySelectorAll('.preset-btn').forEach(b=>{b.classList.remove('bg-[#e60000]','text-white');b.classList.add('bg-gray-100','text-gray-600');});const activeBtn=document.getElementById('btn-'+p);if(activeBtn){activeBtn.classList.remove('bg-gray-100','text-gray-600','hover:bg-gray-200');activeBtn.classList.add('bg-[#e60000]','text-white','shadow-md');}loadData();}
function applyCustomDate(){dFrom=document.getElementById('dateFrom').value;dTo=document.getElementById('dateTo').value;if(!dFrom||!dTo)return;document.querySelectorAll('.preset-btn').forEach(b=>{b.classList.remove('bg-[#e60000]','text-white');b.classList.add('bg-gray-100','text-gray-600');});loadData();}

function loadData(){
    let url=`api.php?action=sellers&preset=${preset}`;
    if(dFrom&&dTo)url+=`&date_from=${dFrom}&date_to=${dTo}`;
    fetch(url)
    .then(r=>{if(!r.ok)throw new Error('HTTP '+r.status);return r.text().then(t=>{try{return JSON.parse(t);}catch(e){console.error('Not JSON:',t.substr(0,300));throw new Error('Bad JSON');}}); })
    .catch(e=>{ console.error('Report API error:', e); })
    .then(d=>{ if(!d||!d.success){if(d)console.error(d.message);return;}
                const sellers=d.sellers;
        const totalEarned=sellers.reduce((a,s)=>a+parseFloat(s.earned),0);
        const totalComm=sellers.reduce((a,s)=>a+parseFloat(s.commission),0);

        document.getElementById('summaryCards').innerHTML=`
            <div class="bg-white p-5 rounded-2xl">
                <span class="material-symbols-outlined text-gray-400 text-2xl mb-2 block">storefront</span>
                <p class="text-2xl font-black text-gray-800">${d.active_count}</p>
                <p class="text-xs text-gray-400 mt-1">ร้านค้า Active ช่วงนี้</p>
                <p class="text-xs text-gray-400 mt-0.5">${d.inactive_count} ร้านไม่มียอด</p>
            </div>
            <div class="bg-white p-5 rounded-2xl">
                <span class="material-symbols-outlined text-gray-400 text-2xl mb-2 block">payments</span>
                <p class="text-2xl font-black text-gray-800">${fmt(totalEarned)}</p>
                <p class="text-xs text-gray-400 mt-1">ยอดจ่ายร้านค้ารวม</p>
            </div>
            <div class="bg-white p-5 rounded-2xl">
                <span class="material-symbols-outlined text-gray-400 text-2xl mb-2 block">toll</span>
                <p class="text-2xl font-black text-gray-800">${fmt(totalComm)}</p>
                <p class="text-xs text-gray-400 mt-1">Commission ที่ได้รับ</p>
            </div>`;

        // Earning chart
        if(earnChart)earnChart.destroy();
        const ec=d.earning_chart;
        const ctx=document.getElementById('earnChart').getContext('2d');
        const g=ctx.createLinearGradient(0,0,0,180);
        g.addColorStop(0,'rgba(16,185,129,0.2)');g.addColorStop(1,'rgba(16,185,129,0)');
        earnChart=new Chart(ctx,{type:'line',data:{labels:ec.map(x=>x.label),datasets:[{label:'ยอดร้านค้า',data:ec.map(x=>parseFloat(x.earned)),borderColor:'#10b981',backgroundColor:g,borderWidth:2.5,fill:true,tension:0.4,pointRadius:3,pointBorderColor:'#fff',pointBorderWidth:2,pointBackgroundColor:'#10b981'}]},options:{responsive:true,maintainAspectRatio:false,plugins:{legend:{display:false},tooltip:{backgroundColor:'#111',padding:12,cornerRadius:12,callbacks:{label:c=>'฿'+c.parsed.y.toLocaleString()}}},scales:{x:{grid:{display:false},border:{display:false},ticks:{font:{size:10},color:'#9ca3af'}},y:{grid:{color:'#f3f4f6'},border:{display:false},ticks:{font:{size:10},color:'#9ca3af',callback:v=>'฿'+(v>=1000?(v/1000).toFixed(0)+'k':v)}}}}});

        // Seller table
        const medals=['🥇','🥈','🥉'];
        document.getElementById('sellerTable').innerHTML=sellers.length?sellers.map((s,i)=>`
            <tr class="hover:bg-gray-50/50 transition-colors">
                <td class="p-4 text-center font-bold text-gray-500">${medals[i]||i+1}</td>
                <td class="p-4"><p class="font-bold text-gray-800">${s.shop_name}</p><p class="text-xs text-gray-400">${s.name}</p></td>
                <td class="p-4 text-right font-bold text-gray-700">${fmt(s.gmv)}</td>
                <td class="p-4 text-right font-black text-emerald-600">${fmt(s.earned)}</td>
                <td class="p-4 text-right text-blue-600 font-bold">${fmt(s.commission)}</td>
                <td class="p-4 text-right">${parseInt(s.orders).toLocaleString()}</td>
                <td class="p-4 text-right font-bold ${parseFloat(s.pending_payout)>0?'text-orange-500':'text-gray-300'}">${fmt(s.pending_payout)}</td>
            </tr>`).join('')
        :'<tr><td colspan="7" class="p-10 text-center text-gray-300"><span class="material-symbols-outlined text-4xl block mb-2">storefront</span>ไม่มีข้อมูลในช่วงนี้</td></tr>';
    });
}
function exportData(){let u=`api.php?action=export&type=sellers&preset=${preset}`;if(dFrom&&dTo)u+=`&date_from=${dFrom}&date_to=${dTo}`;window.location=u;}
function exportPDF(){let u=`export-pdf.php?type=sellers&preset=${preset}`;if(dFrom&&dTo)u+=`&date_from=${dFrom}&date_to=${dTo}`;window.open(u,'_blank');}
setPreset('month');
</script>
<?php require_once '../../includes/footer.php'; ?>
