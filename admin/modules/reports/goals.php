<?php
// PATH: admin/modules/reports/goals.php
session_start();
require_once '../../../config/database.php';
require_once '../../includes/header.php';
if (!isset($_SESSION['admin_id'])) { header("Location: ../../login.php"); exit(); }

// Check if goals table exists, if not create it
try {
    $pdo->query("SELECT 1 FROM report_goals LIMIT 1");
} catch (Exception $e) {
    $pdo->exec("CREATE TABLE IF NOT EXISTS report_goals (
        id INT AUTO_INCREMENT PRIMARY KEY,
        period_type ENUM('monthly','quarterly','yearly') NOT NULL DEFAULT 'monthly',
        period_value VARCHAR(20) NOT NULL,
        metric_type ENUM('revenue','orders','customers','products_sold') NOT NULL,
        target_value DECIMAL(15,2) NOT NULL DEFAULT 0,
        created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
        updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
        created_by INT,
        UNIQUE KEY unique_goal (period_type, period_value, metric_type)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
}
?>
<script src="https://cdn.jsdelivr.net/npm/chart.js@4.4.0/dist/chart.umd.min.js"></script>

<div class="p-6 md:p-8 bg-[#f8fafc] min-h-screen">

<div class="flex justify-between items-center mb-6">
    <div>
        <h1 class="text-2xl font-black text-gray-800 tracking-tight flex items-center gap-2">
            <span class="material-symbols-outlined text-gray-400">flag</span> Goals & Targets
        </h1>
        <p class="text-sm text-gray-400 mt-1">ตั้งเป้าหมายและติดตามความคืบหน้า</p>
    </div>
    <button onclick="openGoalModal()" class="bg-[#e60000] hover:bg-red-700 text-white px-5 py-2.5 rounded-full font-bold text-sm flex items-center gap-2 transition-all">
        <span class="material-symbols-outlined text-lg">add</span> ตั้งเป้าหมายใหม่
    </button>
</div>

<!-- Period Selector -->
<div class="bg-white rounded-2xl p-5 mb-6">
    <div class="flex flex-wrap items-center gap-3">
        <span class="text-xs font-bold text-gray-400 uppercase tracking-wider">ดูข้อมูล</span>
        <div class="flex gap-2">
            <button onclick="setPeriod('monthly')" id="btn-monthly" class="period-btn px-4 py-2 rounded-full text-xs font-bold transition-all bg-[#e60000] text-white">รายเดือน</button>
            <button onclick="setPeriod('quarterly')" id="btn-quarterly" class="period-btn px-4 py-2 rounded-full text-xs font-bold transition-all bg-gray-100 text-gray-600 hover:bg-gray-200">รายไตรมาส</button>
            <button onclick="setPeriod('yearly')" id="btn-yearly" class="period-btn px-4 py-2 rounded-full text-xs font-bold transition-all bg-gray-100 text-gray-600 hover:bg-gray-200">รายปี</button>
        </div>
        <select id="periodSelect" onchange="loadGoals()" class="ml-auto bg-gray-100 border-none rounded-full px-4 py-2 text-sm font-bold focus:ring-2 focus:ring-[#e60000] outline-none">
        </select>
    </div>
</div>

<!-- Goals Progress Cards -->
<div class="grid grid-cols-1 md:grid-cols-2 lg:grid-cols-4 gap-4 mb-6" id="goalCards">
    <div class="bg-white rounded-2xl p-5 animate-pulse"><div class="h-4 bg-gray-100 rounded w-20 mb-3"></div><div class="h-8 bg-gray-100 rounded w-28"></div></div>
    <div class="bg-white rounded-2xl p-5 animate-pulse"><div class="h-4 bg-gray-100 rounded w-20 mb-3"></div><div class="h-8 bg-gray-100 rounded w-28"></div></div>
    <div class="bg-white rounded-2xl p-5 animate-pulse"><div class="h-4 bg-gray-100 rounded w-20 mb-3"></div><div class="h-8 bg-gray-100 rounded w-28"></div></div>
    <div class="bg-white rounded-2xl p-5 animate-pulse"><div class="h-4 bg-gray-100 rounded w-20 mb-3"></div><div class="h-8 bg-gray-100 rounded w-28"></div></div>
</div>

<!-- Progress Chart -->
<div class="grid grid-cols-1 lg:grid-cols-3 gap-6 mb-6">
    <div class="lg:col-span-2 bg-white rounded-2xl p-6">
        <h3 class="font-bold text-gray-800 mb-4 flex items-center gap-2">
            <span class="material-symbols-outlined text-gray-400">show_chart</span> Progress Over Time
        </h3>
        <div class="h-64"><canvas id="progressChart"></canvas></div>
    </div>
    <div class="bg-white rounded-2xl p-6">
        <h3 class="font-bold text-gray-800 mb-4 flex items-center gap-2">
            <span class="material-symbols-outlined text-gray-400">speed</span> Overall Progress
        </h3>
        <div class="h-48"><canvas id="overallChart"></canvas></div>
        <div id="overallLegend" class="mt-4 space-y-2 text-xs"></div>
    </div>
</div>

<!-- Goals List -->
<div class="bg-white rounded-2xl overflow-hidden">
    <div class="px-6 py-4 border-b border-gray-50 flex justify-between items-center">
        <h3 class="font-bold text-gray-800 flex items-center gap-2">
            <span class="material-symbols-outlined text-gray-400">list_alt</span> รายการเป้าหมาย
        </h3>
    </div>
    <div class="overflow-x-auto">
        <table class="w-full text-sm">
            <thead class="bg-gray-50 text-xs text-gray-400 uppercase">
                <tr>
                    <th class="p-4 text-left">เป้าหมาย</th>
                    <th class="p-4 text-left">ช่วงเวลา</th>
                    <th class="p-4 text-right">เป้า</th>
                    <th class="p-4 text-right">ผลลัพธ์</th>
                    <th class="p-4 text-center">Progress</th>
                    <th class="p-4 text-center">สถานะ</th>
                    <th class="p-4 text-center">จัดการ</th>
                </tr>
            </thead>
            <tbody id="goalsTable" class="divide-y divide-gray-50"></tbody>
        </table>
    </div>
</div>

</div>

<!-- Goal Modal -->
<div id="goalModal" class="fixed inset-0 bg-black/50 z-50 hidden items-center justify-center p-4">
    <div class="bg-white rounded-2xl w-full max-w-md">
        <div class="p-6 border-b border-gray-100">
            <h3 class="text-lg font-black text-gray-800" id="modalTitle">ตั้งเป้าหมายใหม่</h3>
        </div>
        <div class="p-6 space-y-4">
            <input type="hidden" id="goalId">
            <div>
                <label class="block text-xs font-bold text-gray-500 uppercase mb-2">ประเภทเป้าหมาย</label>
                <select id="metricType" class="w-full bg-gray-100 border-none rounded-xl px-4 py-3 text-sm focus:ring-2 focus:ring-[#e60000] outline-none">
                    <option value="revenue">รายได้</option>
                    <option value="orders">คำสั่งซื้อ</option>
                    <option value="customers">ลูกค้าใหม่</option>
                    <option value="products_sold">สินค้าขาย (ชิ้น)</option>
                </select>
            </div>
            <div>
                <label class="block text-xs font-bold text-gray-500 uppercase mb-2">ช่วงเวลา</label>
                <select id="periodType" onchange="updatePeriodOptions()" class="w-full bg-gray-100 border-none rounded-xl px-4 py-3 text-sm focus:ring-2 focus:ring-[#e60000] outline-none">
                    <option value="monthly">รายเดือน</option>
                    <option value="quarterly">รายไตรมาส</option>
                    <option value="yearly">รายปี</option>
                </select>
            </div>
            <div>
                <label class="block text-xs font-bold text-gray-500 uppercase mb-2">เลือกช่วง</label>
                <select id="periodValue" class="w-full bg-gray-100 border-none rounded-xl px-4 py-3 text-sm focus:ring-2 focus:ring-[#e60000] outline-none">
                </select>
            </div>
            <div>
                <label class="block text-xs font-bold text-gray-500 uppercase mb-2">เป้าหมาย</label>
                <input type="number" id="targetValue" placeholder="ระบุตัวเลขเป้าหมาย" class="w-full bg-gray-100 border-none rounded-xl px-4 py-3 text-sm focus:ring-2 focus:ring-[#e60000] outline-none">
            </div>
        </div>
        <div class="p-6 border-t border-gray-100 flex gap-3 justify-end">
            <button onclick="closeGoalModal()" class="px-5 py-2.5 rounded-full text-sm font-bold text-gray-500 hover:bg-gray-100 transition-colors">ยกเลิก</button>
            <button onclick="saveGoal()" class="px-5 py-2.5 rounded-full text-sm font-bold bg-[#e60000] text-white hover:bg-red-700 transition-colors">บันทึก</button>
        </div>
    </div>
</div>

<script>
let currentPeriodType = 'monthly';
let progressChart = null, overallChart = null;
const COLORS = ['#e60000','#3b82f6','#10b981','#f59e0b'];
const METRIC_LABELS = {revenue:'รายได้',orders:'คำสั่งซื้อ',customers:'ลูกค้าใหม่',products_sold:'สินค้าขาย'};
const METRIC_ICONS = {revenue:'payments',orders:'receipt_long',customers:'person_add',products_sold:'inventory_2'};

function fmt(n){return '฿'+parseFloat(n||0).toLocaleString('th-TH',{minimumFractionDigits:0,maximumFractionDigits:0});}
function fmtN(n){return parseInt(n||0).toLocaleString('th-TH');}

function setPeriod(type) {
    currentPeriodType = type;
    document.querySelectorAll('.period-btn').forEach(b=>{
        b.classList.remove('bg-[#e60000]','text-white');
        b.classList.add('bg-gray-100','text-gray-600');
    });
    document.getElementById('btn-'+type).classList.remove('bg-gray-100','text-gray-600');
    document.getElementById('btn-'+type).classList.add('bg-[#e60000]','text-white');
    updateMainPeriodOptions();
    loadGoals();
}

function updateMainPeriodOptions() {
    const sel = document.getElementById('periodSelect');
    sel.innerHTML = '';
    const now = new Date();
    
    if (currentPeriodType === 'monthly') {
        for (let i = 0; i < 12; i++) {
            const d = new Date(now.getFullYear(), now.getMonth() - i, 1);
            const val = d.getFullYear() + '-' + String(d.getMonth()+1).padStart(2,'0');
            const label = d.toLocaleDateString('th-TH', {month:'long', year:'numeric'});
            sel.innerHTML += `<option value="${val}">${label}</option>`;
        }
    } else if (currentPeriodType === 'quarterly') {
        for (let i = 0; i < 8; i++) {
            const q = Math.ceil((now.getMonth() + 1) / 3) - i;
            let year = now.getFullYear();
            let qNum = q;
            while (qNum <= 0) { qNum += 4; year--; }
            const val = year + '-Q' + qNum;
            sel.innerHTML += `<option value="${val}">Q${qNum} ${year}</option>`;
        }
    } else {
        for (let i = 0; i < 5; i++) {
            const y = now.getFullYear() - i;
            sel.innerHTML += `<option value="${y}">${y}</option>`;
        }
    }
}

function loadGoals() {
    const period = document.getElementById('periodSelect').value;
    fetch(`api.php?action=goals&period_type=${currentPeriodType}&period_value=${period}`)
    .then(r=>r.json())
    .then(d=>{
        if (!d.success) return;
        
        // Goal Cards
        const metrics = ['revenue','orders','customers','products_sold'];
        let cardsHtml = '';
        metrics.forEach((m,i) => {
            const g = d.goals.find(x=>x.metric_type===m) || {target_value:0};
            const actual = d.actuals[m] || 0;
            const target = parseFloat(g.target_value) || 0;
            const pct = target > 0 ? Math.min(Math.round(actual/target*100), 100) : 0;
            const isRevenue = m === 'revenue';
            const status = pct >= 100 ? 'text-emerald-500' : pct >= 75 ? 'text-amber-500' : 'text-gray-400';
            
            cardsHtml += `
            <div class="bg-white rounded-2xl p-5 relative overflow-hidden">
                <div class="flex items-start justify-between mb-3">
                    <span class="material-symbols-outlined text-gray-400 text-2xl">${METRIC_ICONS[m]}</span>
                    <span class="text-xs font-bold ${status}">${pct}%</span>
                </div>
                <p class="text-xs text-gray-400 font-bold uppercase">${METRIC_LABELS[m]}</p>
                <p class="text-2xl font-black text-gray-800 mt-1">${isRevenue ? fmt(actual) : fmtN(actual)}</p>
                <p class="text-xs text-gray-400 mt-1">เป้า: ${isRevenue ? fmt(target) : fmtN(target)}</p>
                <div class="w-full bg-gray-100 rounded-full h-1.5 mt-3">
                    <div class="h-1.5 rounded-full transition-all" style="width:${pct}%;background:${COLORS[i]}"></div>
                </div>
            </div>`;
        });
        document.getElementById('goalCards').innerHTML = cardsHtml;
        
        // Progress Chart
        if (progressChart) progressChart.destroy();
        const ctx = document.getElementById('progressChart').getContext('2d');
        const trend = d.trend || [];
        progressChart = new Chart(ctx, {
            type: 'line',
            data: {
                labels: trend.map(t=>t.label),
                datasets: [{
                    label: 'รายได้',
                    data: trend.map(t=>parseFloat(t.revenue)),
                    borderColor: '#e60000',
                    backgroundColor: 'rgba(230,0,0,0.1)',
                    borderWidth: 2.5,
                    fill: true,
                    tension: 0.4
                }]
            },
            options: {
                responsive: true,
                maintainAspectRatio: false,
                plugins: {legend:{display:false}},
                scales: {
                    x: {grid:{display:false}},
                    y: {grid:{color:'#f3f4f6'},ticks:{callback:v=>'฿'+(v>=1000?(v/1000).toFixed(0)+'k':v)}}
                }
            }
        });
        
        // Overall Chart
        if (overallChart) overallChart.destroy();
        const totalTarget = d.goals.reduce((a,g)=>a+parseFloat(g.target_value||0), 0);
        const totalActual = Object.values(d.actuals).reduce((a,v)=>a+parseFloat(v||0), 0);
        const achieved = Math.min(totalActual, totalTarget);
        const remaining = Math.max(totalTarget - achieved, 0);
        
        overallChart = new Chart(document.getElementById('overallChart'), {
            type: 'doughnut',
            data: {
                labels: ['ทำได้','เหลือ'],
                datasets: [{
                    data: [achieved, remaining],
                    backgroundColor: ['#10b981','#e5e7eb'],
                    borderWidth: 0
                }]
            },
            options: {
                responsive: true,
                maintainAspectRatio: false,
                plugins: {legend:{display:false}},
                cutout: '70%'
            }
        });
        
        const overallPct = totalTarget > 0 ? Math.round(totalActual/totalTarget*100) : 0;
        document.getElementById('overallLegend').innerHTML = `
            <div class="flex justify-between"><span class="text-gray-600">ความคืบหน้ารวม</span><span class="font-black text-gray-800">${overallPct}%</span></div>
            <div class="flex justify-between"><span class="text-gray-600">เป้าหมายที่ตั้ง</span><span class="font-bold text-gray-700">${d.goals.length} รายการ</span></div>
        `;
        
        // Goals Table
        let tableHtml = '';
        if (d.all_goals && d.all_goals.length) {
            d.all_goals.forEach(g => {
                const actual = parseFloat(g.actual || 0);
                const target = parseFloat(g.target_value || 0);
                const pct = target > 0 ? Math.round(actual/target*100) : 0;
                const isRevenue = g.metric_type === 'revenue';
                const statusClass = pct >= 100 ? 'bg-emerald-100 text-emerald-700' : pct >= 75 ? 'bg-amber-100 text-amber-700' : 'bg-gray-100 text-gray-600';
                const statusText = pct >= 100 ? 'สำเร็จ' : pct >= 75 ? 'ใกล้ถึง' : 'กำลังดำเนินการ';
                
                tableHtml += `
                <tr class="hover:bg-gray-50/50">
                    <td class="p-4">
                        <div class="flex items-center gap-2">
                            <span class="material-symbols-outlined text-gray-400">${METRIC_ICONS[g.metric_type]}</span>
                            <span class="font-bold text-gray-800">${METRIC_LABELS[g.metric_type]}</span>
                        </div>
                    </td>
                    <td class="p-4 text-gray-600">${g.period_label || g.period_value}</td>
                    <td class="p-4 text-right font-bold text-gray-800">${isRevenue ? fmt(target) : fmtN(target)}</td>
                    <td class="p-4 text-right font-bold text-[#e60000]">${isRevenue ? fmt(actual) : fmtN(actual)}</td>
                    <td class="p-4">
                        <div class="flex items-center gap-2">
                            <div class="flex-1 bg-gray-100 rounded-full h-2">
                                <div class="h-2 rounded-full bg-[#e60000]" style="width:${Math.min(pct,100)}%"></div>
                            </div>
                            <span class="text-xs font-bold text-gray-600 w-10">${pct}%</span>
                        </div>
                    </td>
                    <td class="p-4 text-center"><span class="px-3 py-1 rounded-full text-xs font-bold ${statusClass}">${statusText}</span></td>
                    <td class="p-4 text-center">
                        <button onclick="editGoal(${g.id})" class="w-8 h-8 rounded-full bg-gray-100 hover:bg-gray-200 text-gray-500 transition-colors inline-flex items-center justify-center">
                            <span class="material-symbols-outlined text-base">edit</span>
                        </button>
                        <button onclick="deleteGoal(${g.id})" class="w-8 h-8 rounded-full bg-gray-100 hover:bg-red-100 text-gray-500 hover:text-red-600 transition-colors inline-flex items-center justify-center ml-1">
                            <span class="material-symbols-outlined text-base">delete</span>
                        </button>
                    </td>
                </tr>`;
            });
        } else {
            tableHtml = '<tr><td colspan="7" class="p-8 text-center text-gray-300"><span class="material-symbols-outlined text-4xl block mb-2">flag</span>ยังไม่มีเป้าหมาย กดปุ่ม "ตั้งเป้าหมายใหม่" เพื่อเริ่มต้น</td></tr>';
        }
        document.getElementById('goalsTable').innerHTML = tableHtml;
    });
}

function openGoalModal(goal = null) {
    document.getElementById('goalId').value = goal ? goal.id : '';
    document.getElementById('modalTitle').textContent = goal ? 'แก้ไขเป้าหมาย' : 'ตั้งเป้าหมายใหม่';
    document.getElementById('metricType').value = goal ? goal.metric_type : 'revenue';
    document.getElementById('periodType').value = goal ? goal.period_type : 'monthly';
    document.getElementById('targetValue').value = goal ? goal.target_value : '';
    updatePeriodOptions();
    if (goal) document.getElementById('periodValue').value = goal.period_value;
    document.getElementById('goalModal').classList.remove('hidden');
    document.getElementById('goalModal').classList.add('flex');
}

function closeGoalModal() {
    document.getElementById('goalModal').classList.add('hidden');
    document.getElementById('goalModal').classList.remove('flex');
}

function updatePeriodOptions() {
    const type = document.getElementById('periodType').value;
    const sel = document.getElementById('periodValue');
    sel.innerHTML = '';
    const now = new Date();
    
    if (type === 'monthly') {
        for (let i = -2; i < 12; i++) {
            const d = new Date(now.getFullYear(), now.getMonth() + i, 1);
            const val = d.getFullYear() + '-' + String(d.getMonth()+1).padStart(2,'0');
            const label = d.toLocaleDateString('th-TH', {month:'long', year:'numeric'});
            sel.innerHTML += `<option value="${val}">${label}</option>`;
        }
    } else if (type === 'quarterly') {
        for (let i = -1; i < 6; i++) {
            const q = Math.ceil((now.getMonth() + 1) / 3) + i;
            let year = now.getFullYear();
            let qNum = q;
            while (qNum > 4) { qNum -= 4; year++; }
            while (qNum <= 0) { qNum += 4; year--; }
            const val = year + '-Q' + qNum;
            sel.innerHTML += `<option value="${val}">Q${qNum} ${year}</option>`;
        }
    } else {
        for (let i = -1; i < 5; i++) {
            const y = now.getFullYear() + i;
            sel.innerHTML += `<option value="${y}">${y}</option>`;
        }
    }
}

function saveGoal() {
    const data = {
        id: document.getElementById('goalId').value || null,
        period_type: document.getElementById('periodType').value,
        period_value: document.getElementById('periodValue').value,
        metric_type: document.getElementById('metricType').value,
        target_value: parseFloat(document.getElementById('targetValue').value) || 0
    };
    
    fetch('api.php?action=save_goal', {
        method: 'POST',
        headers: {'Content-Type':'application/json'},
        body: JSON.stringify(data)
    })
    .then(r=>r.json())
    .then(d=>{
        if (d.success) {
            closeGoalModal();
            loadGoals();
        } else {
            alert(d.message || 'เกิดข้อผิดพลาด');
        }
    });
}

function editGoal(id) {
    fetch(`api.php?action=get_goal&id=${id}`)
    .then(r=>r.json())
    .then(d=>{
        if (d.success && d.goal) {
            openGoalModal(d.goal);
        }
    });
}

function deleteGoal(id) {
    if (!confirm('ยืนยันการลบเป้าหมายนี้?')) return;
    fetch(`api.php?action=delete_goal&id=${id}`, {method:'POST'})
    .then(r=>r.json())
    .then(d=>{
        if (d.success) loadGoals();
        else alert(d.message || 'เกิดข้อผิดพลาด');
    });
}

// Init
updateMainPeriodOptions();
loadGoals();
</script>

<?php require_once '../../includes/footer.php'; ?>
