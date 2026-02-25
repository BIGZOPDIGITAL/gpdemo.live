<?php
// PATH: admin/modules/reports/devices.php - วิเคราะห์อุปกรณ์ของลูกค้า (จาก login_logs)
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
            <span class="material-symbols-outlined text-gray-400">devices</span>
            อุปกรณ์ลูกค้า
        </h1>
        <p class="text-sm text-gray-400 mt-1">วิเคราะห์เบราว์เซอร์, แพลตฟอร์ม และวิธีเข้าสู่ระบบของลูกค้าจาก Login Logs</p>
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
    <?php
    $tabs = [
        ['index.php','overview','bar_chart','ภาพรวม'],
        ['sales.php','sales','trending_up','ยอดขาย'],
        ['orders.php','orders','receipt_long','คำสั่งซื้อ'],
        ['sellers.php','sellers','storefront','ร้านค้า'],
        ['finance.php','finance','payments','การเงิน'],
        ['geo.php','geo','location_on','พื้นที่จัดส่ง'],
        ['products.php','products','inventory_2','สินค้า'],
        ['customers.php','customers','group','ลูกค้า'],
        ['devices.php','devices','devices','อุปกรณ์'],
    ];
    foreach ($tabs as [$f,$k,$ic,$lb]):
        $active = $k === 'devices';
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
            <input type="date" id="dateTo" class="bg-gray-100 border-none rounded-full px-4 py-2 text-xs focus:ring-2 focus:ring-[#e60000] outline-none">
            <button onclick="applyCustomDate()" class="bg-[#e60000] text-white px-5 py-2 rounded-full text-xs font-bold hover:bg-red-700 transition-colors">ดู</button>
        </div>
    </div>
    <div id="periodLabel" class="text-xs text-gray-400 mt-2 ml-1 font-medium"></div>
</div>

<!-- KPI Cards -->
<div class="grid grid-cols-2 lg:grid-cols-4 gap-4 mb-6" id="kpiCards">
    <?php for($i=0;$i<4;$i++): ?>
    <div class="bg-white rounded-2xl p-5 animate-pulse">
        <div class="h-4 bg-gray-100 rounded w-20 mb-3"></div>
        <div class="h-8 bg-gray-100 rounded w-28 mb-2"></div>
        <div class="h-3 bg-gray-100 rounded w-16"></div>
    </div>
    <?php endfor; ?>
</div>

<!-- ช่องทางเข้าสู่ระบบ: Email, Gmail, LINE -->
<div class="grid grid-cols-1 md:grid-cols-3 gap-4 mb-6" id="methodCards">
    <div class="bg-white rounded-2xl p-5 flex items-center gap-4 animate-pulse">
        <div class="w-12 h-12 rounded-2xl bg-gray-100 shrink-0"></div>
        <div class="min-w-0">
            <div class="h-4 bg-gray-100 rounded w-16 mb-2"></div>
            <div class="h-6 bg-gray-100 rounded w-20"></div>
        </div>
    </div>
    <div class="bg-white rounded-2xl p-5 flex items-center gap-4 animate-pulse">
        <div class="w-12 h-12 rounded-2xl bg-gray-100 shrink-0"></div>
        <div class="min-w-0">
            <div class="h-4 bg-gray-100 rounded w-16 mb-2"></div>
            <div class="h-6 bg-gray-100 rounded w-20"></div>
        </div>
    </div>
    <div class="bg-white rounded-2xl p-5 flex items-center gap-4 animate-pulse">
        <div class="w-12 h-12 rounded-2xl bg-gray-100 shrink-0"></div>
        <div class="min-w-0">
            <div class="h-4 bg-gray-100 rounded w-16 mb-2"></div>
            <div class="h-6 bg-gray-100 rounded w-20"></div>
        </div>
    </div>
</div>

<!-- Charts Row -->
<div class="grid grid-cols-1 lg:grid-cols-3 gap-6 mb-6">
    <div class="bg-white rounded-2xl p-6">
        <h3 class="font-bold text-gray-800 mb-4 flex items-center gap-2">
            <span class="material-symbols-outlined text-gray-400">web</span> เบราว์เซอร์
        </h3>
        <div class="h-48"><canvas id="browserChart"></canvas></div>
        <div id="browserLegend" class="mt-4 space-y-2"></div>
    </div>
    <div class="bg-white rounded-2xl p-6">
        <h3 class="font-bold text-gray-800 mb-4 flex items-center gap-2">
            <span class="material-symbols-outlined text-gray-400">phone_android</span> แพลตฟอร์ม (OS)
        </h3>
        <div class="h-48"><canvas id="platformChart"></canvas></div>
        <div id="platformLegend" class="mt-4 space-y-2"></div>
    </div>
    <div class="bg-white rounded-2xl p-6">
        <h3 class="font-bold text-gray-800 mb-4 flex items-center gap-2">
            <span class="material-symbols-outlined text-gray-400">login</span> วิธีเข้าสู่ระบบ
        </h3>
        <div class="h-48"><canvas id="methodChart"></canvas></div>
        <div id="methodLegend" class="mt-4 space-y-2"></div>
    </div>
</div>

<!-- Trend -->
<div class="bg-white rounded-2xl p-6 mb-6">
    <h3 class="font-bold text-gray-800 mb-4 flex items-center gap-2">
        <span class="material-symbols-outlined text-gray-400">show_chart</span> เทรนด์การ Login (ลูกค้า)
    </h3>
    <div class="flex gap-4 mb-4 text-xs">
        <span class="flex items-center gap-1"><span class="w-3 h-3 rounded-full bg-[#e60000] inline-block"></span> จำนวนครั้ง Login</span>
        <span class="flex items-center gap-1"><span class="w-3 h-3 rounded-full bg-blue-400 inline-block"></span> จำนวน User ไม่ซ้ำ</span>
    </div>
    <div class="h-56"><canvas id="trendChart"></canvas></div>
</div>

</div>

<style>.no-scrollbar::-webkit-scrollbar{display:none}</style>
<script>
let preset='month', dFrom='', dTo='';
let browserChart=null, platformChart=null, methodChart=null, trendChart=null;
const COLORS=['#e60000','#3b82f6','#10b981','#f59e0b','#8b5cf6','#ec4899','#14b8a6','#6366f1'];

function fmtN(n){ return parseInt(n||0).toLocaleString('th-TH'); }
function vs(pct){ if(!pct&&pct!==0)return''; const up=pct>=0; return `<span class="text-xs font-bold ${up?'text-emerald-500':'text-red-500'}">${up?'▲':'▼'} ${Math.abs(pct)}%</span>`; }

function setPreset(p){
    preset=p; dFrom=''; dTo='';
    document.querySelectorAll('.preset-btn').forEach(b=>{ b.classList.remove('bg-[#e60000]','text-white'); b.classList.add('bg-gray-100','text-gray-600'); });
    const btn=document.getElementById('btn-'+p);
    if(btn){ btn.classList.remove('bg-gray-100','text-gray-600'); btn.classList.add('bg-[#e60000]','text-white'); }
    loadData();
}

function applyCustomDate(){
    dFrom=document.getElementById('dateFrom').value;
    dTo=document.getElementById('dateTo').value;
    if(!dFrom||!dTo) return;
    document.querySelectorAll('.preset-btn').forEach(b=>{ b.classList.remove('bg-[#e60000]','text-white'); b.classList.add('bg-gray-100','text-gray-600'); });
    loadData();
}

function makeDoughnut(canvasId, labels, data, legendId){
    const el=document.getElementById(canvasId);
    if(!el) return;
    const bg=COLORS.slice(0, data.length);
    if(canvasId==='browserChart'&&browserChart){ browserChart.destroy(); browserChart=null; }
    if(canvasId==='platformChart'&&platformChart){ platformChart.destroy(); platformChart=null; }
    if(canvasId==='methodChart'&&methodChart){ methodChart.destroy(); methodChart=null; }
    const chart=new Chart(el.getContext('2d'),{
        type:'doughnut',
        data:{ labels, datasets:[{ data, backgroundColor:bg, borderWidth:2, borderColor:'#fff' }] },
        options:{ responsive:true, maintainAspectRatio:false, plugins:{ legend:{ display:false } }, cutout:'65%' }
    });
    if(canvasId==='browserChart') browserChart=chart;
    if(canvasId==='platformChart') platformChart=chart;
    if(canvasId==='methodChart') methodChart=chart;
    const total=data.reduce((a,b)=>a+b,0);
    const legendEl=document.getElementById(legendId);
    if(legendEl) legendEl.innerHTML=labels.map((lbl,i)=>`
        <div class="flex items-center justify-between text-xs">
            <div class="flex items-center gap-1.5"><span class="w-2.5 h-2.5 rounded-full" style="background:${bg[i]}"></span><span class="text-gray-600">${lbl}</span></div>
            <span class="font-bold text-gray-700">${fmtN(data[i])} (${total>0?Math.round(data[i]/total*100):0}%)</span>
        </div>`).join('');
}

function loadData(){
    let url='api.php?action=devices&preset='+preset;
    if(dFrom&&dTo) url+='&date_from='+encodeURIComponent(dFrom)+'&date_to='+encodeURIComponent(dTo);

    fetch(url)
    .then(r=>{ if(!r.ok) throw new Error('HTTP '+r.status); return r.json(); })
    .catch(e=>{ console.error('Devices API error:',e); })
    .then(d=>{
        if(!d||!d.success){ if(d) console.error(d.message); return; }

        const k=d.kpi;
        const period=d.period||{};
        document.getElementById('periodLabel').textContent = (period.from&&period.to) ? (period.from+' — '+period.to) : '';

        // KPI
        document.getElementById('kpiCards').innerHTML=`
            <div class="bg-gradient-to-br from-[#e60000] to-red-700 text-white p-5 rounded-2xl relative overflow-hidden">
                <div class="absolute -top-3 -right-3 w-20 h-20 bg-white/10 rounded-full"></div>
                <span class="material-symbols-outlined text-white/60 text-2xl mb-3 block">login</span>
                <p class="text-2xl font-black">${fmtN(k.total_logins)}</p>
                <p class="text-xs text-white/70 mt-1">ครั้งที่ Login (ลูกค้า)</p>
                <div class="mt-2 flex items-center gap-1">${vs(k.logins_pct)}<span class="text-[10px] text-white/50">vs ช่วงก่อน</span></div>
            </div>
            <div class="bg-white p-5 rounded-2xl">
                <span class="material-symbols-outlined text-gray-400 text-2xl mb-2 block">person</span>
                <p class="text-2xl font-black text-gray-800">${fmtN(k.unique_users)}</p>
                <p class="text-xs text-gray-400 mt-1">User ไม่ซ้ำ</p>
                <div class="mt-1 text-xs">${vs(k.users_pct)}</div>
            </div>
            <div class="bg-white p-5 rounded-2xl">
                <span class="material-symbols-outlined text-gray-400 text-2xl mb-2 block">web</span>
                <p class="text-lg font-black text-gray-800 truncate" title="${k.top_browser}">${k.top_browser||'-'}</p>
                <p class="text-xs text-gray-400 mt-1">เบราว์เซอร์ที่ใช้มากสุด</p>
            </div>
            <div class="bg-white p-5 rounded-2xl">
                <span class="material-symbols-outlined text-gray-400 text-2xl mb-2 block">phone_android</span>
                <p class="text-lg font-black text-gray-800 truncate" title="${k.top_platform}">${k.top_platform||'-'}</p>
                <p class="text-xs text-gray-400 mt-1">แพลตฟอร์มที่ใช้มากสุด</p>
            </div>`;

        // ช่องทางเข้าสู่ระบบ: Email, Gmail, LINE
        const methods=d.methods||[];
        const totalLogins=parseInt(k.total_logins)||0;
        const getMethodCnt=(name)=>{ const m=methods.find(x=>(x.name||'').toLowerCase()===name); return m?parseInt(m.cnt)||0:0; };
        const emailCnt=getMethodCnt('form');
        const gmailCnt=getMethodCnt('google');
        const lineCnt=getMethodCnt('line');
        const methodCards=[
            { label:'Email', sub:'อีเมล / รหัสผ่าน', cnt:emailCnt, icon:'mail', bg:'bg-gray-100', color:'text-gray-600', iconColor:'text-gray-500' },
            { label:'Gmail', sub:'Google Account', cnt:gmailCnt, icon:'mail', bg:'bg-blue-50', color:'text-blue-700', iconColor:'text-blue-500' },
            { label:'LINE', sub:'LINE Login', cnt:lineCnt, icon:'chat', bg:'bg-green-50', color:'text-green-700', iconColor:'text-green-500' }
        ];
        document.getElementById('methodCards').innerHTML=methodCards.map(m=>{
            const pct=totalLogins>0?Math.round(m.cnt/totalLogins*100):0;
            return `<div class="bg-white rounded-2xl p-5 flex items-center gap-4 border border-gray-100">
                <div class="w-12 h-12 rounded-2xl ${m.bg} flex items-center justify-center shrink-0">
                    <span class="material-symbols-outlined text-2xl ${m.iconColor}">${m.icon}</span>
                </div>
                <div class="min-w-0 flex-1">
                    <p class="text-xs font-bold text-gray-400 uppercase tracking-wider">${m.label}</p>
                    <p class="text-lg font-black ${m.color}">${fmtN(m.cnt)} ครั้ง</p>
                    <p class="text-[10px] text-gray-400 mt-0.5">${m.sub}${pct>0?' · '+pct+'%':''}</p>
                </div>
            </div>`;
        }).join('');

        const browsers=d.browsers||[];
        if(browsers.length){
            makeDoughnut('browserChart', browsers.map(x=>x.name), browsers.map(x=>parseInt(x.cnt)), 'browserLegend');
        } else {
            document.getElementById('browserLegend').innerHTML='<p class="text-gray-400 text-sm">ไม่มีข้อมูล</p>';
        }

        const platforms=d.platforms||[];
        if(platforms.length){
            makeDoughnut('platformChart', platforms.map(x=>x.name), platforms.map(x=>parseInt(x.cnt)), 'platformLegend');
        } else {
            document.getElementById('platformLegend').innerHTML='<p class="text-gray-400 text-sm">ไม่มีข้อมูล</p>';
        }

        if(methods.length){
            makeDoughnut('methodChart', methods.map(x=>x.label||x.name), methods.map(x=>parseInt(x.cnt)), 'methodLegend');
        } else {
            document.getElementById('methodLegend').innerHTML='<p class="text-gray-400 text-sm">ไม่มีข้อมูล</p>';
        }

        const trend=d.trend||[];
        if(trendChart) trendChart.destroy();
        const ctx=document.getElementById('trendChart').getContext('2d');
        const g=ctx.createLinearGradient(0,0,0,200);
        g.addColorStop(0,'rgba(230,0,0,0.15)'); g.addColorStop(1,'rgba(230,0,0,0)');
        trendChart=new Chart(ctx,{
            type:'line',
            data:{
                labels: trend.map(t=>t.label),
                datasets:[
                    { label:'ครั้ง Login', data: trend.map(t=>t.logins), borderColor:'#e60000', backgroundColor:g, borderWidth:2.5, fill:true, tension:0.4, pointRadius:3 },
                    { label:'User ไม่ซ้ำ', data: trend.map(t=>t.users), borderColor:'#60a5fa', backgroundColor:'transparent', borderWidth:2, tension:0.4, pointRadius:3, borderDash:[4,3] }
                ]
            },
            options:{
                responsive:true, maintainAspectRatio:false,
                plugins:{ legend:{ display:false }, tooltip:{ backgroundColor:'#111', padding:12, cornerRadius:12 } },
                scales:{
                    x:{ grid:{ display:false }, border:{ display:false }, ticks:{ font:{ size:10 }, color:'#9ca3af' } },
                    y:{ grid:{ color:'#f3f4f6' }, border:{ display:false }, ticks:{ font:{ size:10 }, color:'#9ca3af' } }
                }
            }
        });
    });
}

function exportData(){
    let url='api.php?action=export&type=devices&preset='+preset;
    if(dFrom&&dTo) url+='&date_from='+encodeURIComponent(dFrom)+'&date_to='+encodeURIComponent(dTo);
    window.location=url;
}

function exportPDF(){
    let url='export-pdf.php?type=devices&preset='+preset;
    if(dFrom&&dTo) url+='&date_from='+encodeURIComponent(dFrom)+'&date_to='+encodeURIComponent(dTo);
    window.open(url,'_blank');
}

setPreset('month');
</script>

<?php require_once '../../includes/footer.php'; ?>
