<?php
// File: admin/modules/ai/index.php
session_start();

// 1. เรียกใช้ Config และ Functions
require_once '../../../config/database.php';
require_once '../../includes/functions.php';

// 2. Check Auth (ใช้ Session ตรวจสอบ)
if (!isset($_SESSION['admin_id'])) {
    header("Location: ../../login.php");
    exit;
}

// 3. Check Feature Enable (ใช้ get_setting จาก functions.php)
$ai_enable = get_setting('ai_feature_enable');

if ($ai_enable != '1') {
    echo '<div style="padding: 20px; font-family: sans-serif; color: #dc2626; background: #fee2e2; border: 1px solid #fecaca; margin: 20px; border-radius: 8px;">
            <strong>⚠️ ระบบ AI ปิดการใช้งานอยู่</strong><br>
            กรุณาไปเปิดใช้งานที่เมนู "ตั้งค่าระบบ" (Settings) > แท็บ API
          </div>';
    exit;
}

$page_title = "GP Parts AI Assistant";
require_once '../../includes/header.php';
?>

<script src="https://cdn.jsdelivr.net/npm/chart.js"></script>

<style>
    /* --- 1. Global Setup --- */
    html, body {
        overflow: hidden; 
        height: 100%;
        width: 100%;
        position: fixed;
        touch-action: manipulation; 
        -ms-touch-action: manipulation;
        overscroll-behavior: none;
        -webkit-text-size-adjust: 100%;
    }

    /* Scrollbar */
    #chat-messages::-webkit-scrollbar { width: 6px; }
    #chat-messages::-webkit-scrollbar-track { background: #f8f9fa; }
    #chat-messages::-webkit-scrollbar-thumb { background: #cbd5e1; border-radius: 10px; }
    #chat-messages::-webkit-scrollbar-thumb:hover { background: #94a3b8; }
    
    .text-brand { color: #E31E24; }
    .bg-brand { background-color: #E31E24; }
    
    /* Quick Buttons */
    .quick-btn {
        transition: all 0.2s;
        border: 1px solid #e5e7eb;
        background: white;
        color: #374151;
        font-size: 0.85rem;
        padding: 6px 12px;
        border-radius: 30px;
        cursor: pointer;
        white-space: nowrap;
        box-shadow: 0 1px 2px rgba(0,0,0,0.05);
    }
    .quick-btn:hover:not(:disabled) {
        border-color: #E31E24;
        color: #E31E24;
        background: #fff5f5;
        transform: translateY(-1px);
    }
    .quick-btn:disabled {
        opacity: 0.5;
        cursor: not-allowed;
        background: #f3f4f6;
        border-color: #e5e7eb;
        color: #9ca3af;
    }

    /* --- Animation: Typing Indicator (จุด 3 จุดเด้งๆ) --- */
    .typing-indicator {
        display: flex;
        align-items: center;
        gap: 4px;
        padding: 2px 0;
        height: 20px;
    }
    .typing-dot {
        width: 6px;
        height: 6px;
        background-color: #94a3b8; /* สีเทา */
        border-radius: 50%;
        animation: typingBounce 1.4s infinite ease-in-out both;
    }
    .typing-dot:nth-child(1) { animation-delay: -0.32s; }
    .typing-dot:nth-child(2) { animation-delay: -0.16s; }
    
    @keyframes typingBounce {
        0%, 80%, 100% { transform: scale(0); opacity: 0.5; }
        40% { transform: scale(1); opacity: 1; }
    }

    /* Animation: Robot Shake (เขย่าเบาๆ ตอนรอ) */
    @keyframes robotShake {
        0%, 100% { transform: rotate(0deg); }
        10% { transform: rotate(-8deg); }
        20% { transform: rotate(8deg); }
        30% { transform: rotate(-6deg); }
        40% { transform: rotate(6deg); }
        50% { transform: rotate(-3deg); }
        60% { transform: rotate(3deg); }
        70% { transform: rotate(-1deg); }
        80% { transform: rotate(1deg); }
        90% { transform: rotate(0deg); }
    }
    .robot-thinking {
        animation: robotShake 1.5s ease-in-out infinite;
        transform-origin: center bottom;
    }

    /* Animation: Fade In */
    @keyframes fadeInUp {
        from { opacity: 0; transform: translateY(10px); }
        to { opacity: 1; transform: translateY(0); }
    }
    .animate-fade-in-up {
        animation: fadeInUp 0.3s ease-out forwards;
    }

    /* --- Desktop Layout --- */
    @media (min-width: 1024px) {

		#quick-buttons-container {
			display: flex;
			flex-wrap: wrap;
            gap: 8px;
		}
		.ms  {
			overflow: hidden;
		}


        .ai-layout-container {
            height: calc(100vh - 70px);
            overflow: hidden;
            padding-bottom: 0 !important;
        }

        #chat-messages {
            flex: 1 1 0%;
            overflow-y: auto;
            min-height: 0;
            scroll-behavior: smooth;
            padding-bottom: 20px !important;
        }
        
        #chat-footer-wrapper {
            background: white;
            position: relative;
            z-index: 20;
			padding: 20px;
        }

        #mobile-fab-btn, #mobile-backdrop { display: none !important; }
		.mh80 { max-height: 80vh !important; }
    }

    /* --- Mobile Layout --- */
    @media (max-width: 1023px) {
        .ai-layout-container {
            position: fixed;
            top: 60px;
            left: 0;
            right: 0;
            bottom: 0;
            height: calc(100dvh - 60px);
            overflow: hidden;
            padding: 0 !important;
            display: flex;
            flex-direction: column;
            z-index: 40;
        }

        #chat-messages {
            flex: 1;
            overflow-y: auto;
            padding-bottom: 260px !important; 
            -webkit-overflow-scrolling: touch;
            scroll-behavior: smooth;
        }

        /* Footer Chat Box */
		.chat-footer-container {
			position: fixed;
			bottom: 5px;
			left: 5px;
			right: 5px;
			z-index: 999;
			width: calc(100% - 10px);
			background: #ffffff;
			border-top: 1px solid #e5e7eb;
			padding: 15px 16px;
			padding-bottom: calc(20px + env(safe-area-inset-bottom));
			box-shadow: 0 -4px 30px rgba(0, 0, 0, 0.15);
			border-radius: 15px !important;
			transform: translateY(calc(100% + 20px));
			visibility: hidden;
			transition: transform 0.35s cubic-bezier(0.2, 0.8, 0.2, 1), visibility 0s linear 0.35s;
		}

        .chat-footer-container.show-mobile {
            visibility: visible;
            transform: translateY(0);
            transition: transform 0.35s cubic-bezier(0.2, 0.8, 0.2, 1), visibility 0s linear 0s;
        }

        #quick-buttons-container {
            flex-wrap: nowrap !important;
            overflow-x: auto;
            padding-bottom: 10px;
            margin-bottom: 5px;
            -ms-overflow-style: none;
            scrollbar-width: none;
        }
        #quick-buttons-container::-webkit-scrollbar { display: none; }
        
        #mobile-fab-btn {
            position: fixed;
            bottom: calc(30px + env(safe-area-inset-bottom));
            right: 20px;
            width: 60px;
            height: 60px;
            background: #E31E24;
            color: white;
            border-radius: 50%;
            display: flex;
            align-items: center;
            justify-content: center;
            z-index: 90;
            cursor: pointer;
            transition: transform 0.2s;
            box-shadow: 0 4px 15px rgba(227, 30, 36, 0.3);
        }
        #mobile-fab-btn:active { transform: scale(0.95); }

        #mobile-backdrop {
            position: fixed;
            top: 0; left: 0; right: 0; bottom: 0;
            background: rgba(0,0,0,0.6);
            z-index: 150; 
            backdrop-filter: blur(2px);
            opacity: 0;
            visibility: hidden;
            transition: opacity 0.3s ease, visibility 0s linear 0.3s;
        }
        #mobile-backdrop.show { opacity: 1; visibility: visible; transition: opacity 0.3s ease, visibility 0s linear 0s; }

        #user-input {
            font-size: 16px !important; /* ป้องกัน Zoom ใน iPhone */
        }
    }
</style>

<div class="p-6 ai-layout-container">
    <div class="grid grid-cols-1 lg:grid-cols-4 gap-6 h-full">
        
           
        <div class="lg:col-span-1 space-y-4 flex flex-col hidden lg:flex h-full overflow-hidden">
            <div id="ai-status-card" class="bg-gradient-to-br from-gray-900 to-gray-800 p-6 rounded-2xl shadow-xs text-white shrink-0">
                <div class="flex items-center gap-3 mb-4">
                    <div class="relative">
                        <div class="w-3 h-3 bg-green-500 rounded-full animate-pulse absolute -right-0 -top-0 border-2 border-gray-800"></div>
                        <i class="fas fa-robot text-2xl"></i>
                    </div>
                    <div>
                        <h3 class="font-bold">GP Parts AI</h3>
                        <div class="flex items-center gap-2">
                            <p id="ai-model-text" class="text-white text-xs opacity-90">Mode: Basic</p>
                            <a href="chat-logs.php" class="text-white/50 hover:text-white text-xs" title="ดูประวัติการสนทนา"><i class="fas fa-history"></i> Log</a>
                        </div>
                    </div>
                </div>
                <p id="ai-desc-text" class="text-white/90 text-sm leading-relaxed font-light">
                    ผู้ช่วยวิเคราะห์ยอดขายและจัดการอะไหล่
                </p>
            </div>

            <div class="bg-white p-5 rounded-2xl shadow-xs border border-gray-100 flex items-center justify-between shrink-0 hover:shadow-md transition-shadow cursor-pointer" onclick="sendQuickMessage('มีออเดอร์ที่รอตรวจสอบสลิปกี่รายการ')">
                <div>
                    <h3 class="text-xs text-gray-500 font-bold uppercase tracking-wider">รอตรวจสลิป</h3>
                    <p class="text-3xl font-bold text-gray-800 mt-1">
                        <?php 
                        echo $pdo->query("SELECT COUNT(*) FROM orders WHERE status='pending_slip_check'")->fetchColumn(); 
                        ?>
                    </p>
                    <p class="text-xs text-slate-500 mt-1">รายการที่ต้องดำเนินการ</p>
                </div>
                <div class="w-12 h-12 rounded-full bg-slate-50 flex items-center justify-center text-slate-500">
                    <i class="fas fa-file-invoice-dollar text-xl"></i>
                </div>
            </div>

            <div class="bg-white p-5 rounded-2xl shadow-xs border border-gray-100 flex items-center justify-between shrink-0 hover:shadow-md transition-shadow cursor-pointer" onclick="sendQuickMessage('ขอรายการออเดอร์ที่สถานะ Paid รอจัดส่งหน่อย')">
                <div>
                    <h3 class="text-xs text-gray-500 font-bold uppercase tracking-wider">รอจัดส่ง</h3>
                    <p class="text-3xl font-bold text-gray-800 mt-1">
                        <?php 
                        // นับออเดอร์ที่จ่ายเงินแล้ว (Paid) รอ Admin ส่งของ
                        echo $pdo->query("SELECT COUNT(*) FROM orders WHERE status='paid'")->fetchColumn(); 
                        ?>
                    </p>
                    <p class="text-xs text-slate-500 mt-1">พร้อมแพ็คลงกล่อง</p>
                </div>
                <div class="w-12 h-12 rounded-full bg-slate-50 flex items-center justify-center text-slate-500">
                    <i class="fas fa-box-open text-xl"></i>
                </div>
            </div>

            <div class="bg-white p-5 rounded-2xl shadow-xs border border-gray-100 flex items-center justify-between shrink-0 hover:shadow-md transition-shadow cursor-pointer" onclick="sendQuickMessage('สรุปยอดขายรวมวันนี้ให้หน่อย')">
                <div>
                    <h3 class="text-xs text-gray-500 font-bold uppercase tracking-wider">ยอดขายวันนี้</h3>
                    <p class="text-3xl font-bold text-gray-800 mt-1">
                        <?php 
                        // ยอดรวมเฉพาะออเดอร์ที่จ่ายแล้ว, ส่งแล้ว, หรือเสร็จสิ้น วันนี้
                        $today_sales = $pdo->query("SELECT COALESCE(SUM(total_amount), 0) FROM orders WHERE status IN ('paid', 'shipping', 'completed') AND DATE(created_at) = CURDATE()")->fetchColumn(); 
                        // แปลงเป็นรูปแบบ 1.5K, 10K ถ้าเลขเยอะ หรือแสดงเต็มถ้าเลขน้อย
                        if ($today_sales >= 10000) {
                            echo number_format($today_sales / 1000, 1) . 'K';
                        } else {
                            echo number_format($today_sales);
                        }
                        ?>
                    </p>
                    <p class="text-xs text-slate-500 mt-1">บาท (Paid Only)</p>
                </div>
                <div class="w-12 h-12 rounded-full bg-slate-50 flex items-center justify-center text-slate-500">
                    <i class="fas fa-chart-line text-xl"></i>
                </div>
            </div>

            <div class="bg-white p-5 rounded-2xl shadow-xs border border-gray-100 flex items-center justify-between shrink-0 hover:shadow-md transition-shadow cursor-pointer" onclick="sendQuickMessage('มีคำค้นหาไหนบ้างที่ลูกค้าหาไม่เจอ')">
                <div>
                    <h3 class="text-xs text-gray-500 font-bold uppercase tracking-wider">Demand ตกหล่น</h3>
                    <p class="text-3xl font-bold text-gray-800 mt-1">
                        <?php 
                        echo $pdo->query("SELECT COUNT(*) FROM search_logs WHERE result_count = 0 AND created_at >= DATE_SUB(NOW(), INTERVAL 7 DAY)")->fetchColumn(); 
                        ?>
                    </p>
                    <p class="text-xs text-slate-500 mt-1">ค้นหาไม่เจอ (7 วัน)</p>
                </div>
                <div class="w-12 h-12 rounded-full bg-slate-50 flex items-center justify-center text-slate-500">
                    <i class="fas fa-search-minus text-xl"></i>
                </div>
            </div>
            
            <div class="flex-1"></div>
        </div>



        <div class="lg:col-span-3 bg-white lg:rounded-2xl shadow-xs   flex flex-col overflow-hidden relative h-full mh80">
            
            <div class="bg-white p-4 border-b border-gray-100 absolute top-0 w-full z-10 flex items-center gap-3 shadow-xs backdrop-blur-sm">
                <span class="relative flex h-2 w-2">
				  <span class="animate-ping absolute inline-flex h-full w-full rounded-full bg-green-400 opacity-75"></span>
				  <span class="relative inline-flex rounded-full h-2 w-2 bg-green-500"></span>
				</span>
                <span class="text-sm font-medium text-gray-600">GP Assistant</span>
                
                <div class="ml-2 flex bg-gray-100 rounded-full p-1 border border-white">
                    <button onclick="setAiVersion('basic')" id="btn-basic" class="px-3 py-1 rounded-full text-xs font-medium transition-all shadow-xs bg-white text-gray-800">Basic</button>
                    <button onclick="setAiVersion('pro')" id="btn-pro" class="px-3 py-1 rounded-full text-xs font-medium text-gray-500 hover:text-gray-700 transition-all">Pro ✨</button>
                </div>

                <button onclick="clearHistory()" class="ml-auto text-xs text-gray-400 hover:text-red-500 transition-colors">
                    <i class="fas fa-trash-alt mr-1"></i> ล้างประวัติ
                </button>
            </div>

            <div id="chat-messages" class="flex-1 p-6 pt-24 space-y-6 bg-slate-50 w-full" style="background: #fdfdfd;">
            </div>
            
            <div id="mobile-backdrop" onclick="toggleMobileChat()"></div>
            <div id="mobile-fab-btn" onclick="toggleMobileChat()">
                <i class="fas fa-comment-dots text-2xl"></i>
            </div>

            <div id="chat-footer-wrapper" class="chat-footer-container bg-white border-t border-gray-100 w-full">
                <div class="lg:hidden w-12 h-1 bg-gray-300 rounded-full mx-auto mb-3"></div>

                <div id="quick-buttons-container" class="flex gap-2 mb-3 overflow-x-auto pb-1 scrollbar-hide">
                </div>

                <div class="relative flex gap-2 items-center" style="background: #f8fafc; border-radius: 30px; padding: 7px 25px 7px 10px; border: 1px solid #edf2f7; box-shadow: inset 0 2px 4px rgba(0,0,0,0.02);">
                    <input type="text" id="user-input" 
                           class="w-full bg-transparent border-0 rounded-full pl-3 pr-12 py-2 text-gray-700 focus:ring-0 outline-none transition-colors placeholder-gray-400"
                           placeholder="ถามยอดขาย, หาอะไหล่, เช็คสลิป..."
                           autocomplete="off"
                           onkeypress="if(event.key === 'Enter') sendToAI()">
                    
                    <div class="absolute right-1 top-1 bottom-1 flex items-center gap-1">
                        <button id="send-btn" onclick="sendToAI()" class="bg-brand text-white w-9 h-9 rounded-full flex items-center justify-center shadow-md transition-all active:scale-95 hover:bg-red-700" style="margin-right: 5px;">
                            <i class="fas fa-paper-plane text-xs"></i>
                        </button>
                    </div>
                </div>
            </div>
        </div>
    </div>
</div>

<script>
// --- Script ป้องกัน Zoom & Init ---
document.addEventListener('DOMContentLoaded', () => {
    let viewport = document.querySelector('meta[name="viewport"]');
    if (!viewport) {
        viewport = document.createElement('meta');
        viewport.name = 'viewport';
        document.head.appendChild(viewport);
    }
    viewport.setAttribute('content', 'width=device-width, initial-scale=1.0, maximum-scale=1.0, user-scalable=no');

    document.addEventListener('touchmove', function(event) {
        if (event.scale !== 1) { event.preventDefault(); }
    }, { passive: false });

    // เริ่มต้นระบบ
    setAiVersion('basic');

    // --- [NEW] รองรับ Magic Search (รับค่า q มาจาก Header) ---
    const urlParams = new URLSearchParams(window.location.search);
    const q = urlParams.get('q');
    if (q) {
        // หน่วงเวลานิดนึงเพื่อให้ระบบ Initial เสร็จก่อน (500ms)
        setTimeout(() => {
            const input = document.getElementById('user-input');
            if (input) {
                input.value = q;
                sendToAI(); // สั่งส่งข้อความทันที
                
                // เคลียร์ URL ไม่ให้ Refresh แล้วส่งซ้ำ
                window.history.replaceState({}, document.title, window.location.pathname);
            }
        }, 500);
    }
});

// --- ตัวแปรระบบ ---
let chatHistory = [];
let currentApiVersion = 'basic';
let isOnCooldown = false;
let cooldownTimer = null;
let cooldownSeconds = 0;
const COOLDOWN_DURATION = 30; // 30 วินาทีสำหรับ Pro Mode
const apiEndpoints = { 'basic': 'api.php', 'pro': 'api-pro.php' };

// --- ข้อมูล Quick Actions (ปรับให้ตรงกับ GP Parts) ---
const quickActions = {
    basic: [
        { icon: '🧾', text: 'ตรวจสลิป', query: 'มีออเดอร์ไหนรอตรวจสอบสลิปบ้าง ขอรายละเอียด' },
        { icon: '💰', text: 'ยอดขายวันนี้', query: 'ยอดขายรวมวันนี้เท่าไหร่ และมีกี่ออเดอร์' },
        { icon: '📦', text: 'รอจัดส่ง', query: 'มีออเดอร์สถานะ Paid ที่รอจัดส่งกี่รายการ' },
        { icon: '🏍️', text: 'อะไหล่ขายดี', query: 'สินค้าขายดี 5 อันดับแรกคืออะไร' },
        { icon: '🔍', text: 'ของขาดตลาด', query: 'มีคำค้นหาไหนบ้างที่ลูกค้าหาไม่เจอ (Result Count = 0)' }
    ],
    pro: [
        { icon: '📊', text: 'สรุปภาพรวม', query: 'สรุปภาพรวมยอดขาย ออเดอร์รอตรวจสอบ และสินค้าขายดีวันนี้ พร้อมสร้างกราฟ' },
        { icon: '📈', text: 'Trend ยอดขาย', query: 'สร้างกราฟเส้นแสดงยอดขายย้อนหลัง 7 วัน' },
        { icon: '🏆', text: 'Top Brands', query: 'วิเคราะห์แบรนด์ที่ทำยอดขายสูงสุด 5 อันดับ เป็นกราฟวงกลม' },
        { icon: '📉', text: 'วิเคราะห์ Demand', query: 'วิเคราะห์คำค้นหาที่ลูกค้าหาไม่เจอ (Lost Demand) เพื่อแนะนำการเติมสต็อก' },
        { icon: '🚚', text: 'ประสิทธิภาพส่งของ', query: 'สรุปออเดอร์ที่จัดส่งสำเร็จเทียบกับยกเลิกในเดือนนี้' },
        { icon: '👥', text: 'ลูกค้า Top Spender', query: 'ขอรายชื่อลูกค้าที่มียอดซื้อสะสมสูงสุด 5 คนแรก' },
        { icon: '🏍️', text: 'แยกตามรุ่นรถ', query: 'วิเคราะห์ยอดขายแยกตามรุ่นรถ (Compatible Models) ว่ารุ่นไหนอะไหล่ขายดีสุด' },
        { icon: '🎫', text: 'โปรโมชั่นวันนี้', query: 'มีโปรโมชั่นที่ยัง active อยู่กี่รายการ และมีอะไรบ้างวันนี้' },
        { icon: '🎧', text: 'Support Tickets', query: 'สรุป support_tickets: กี่รายการ open/pending/in_progress และมี urgent กี่รายการ' }
    ]
};

const welcomeMessages = {
    basic: {
        title: 'สวัสดีครับ! ผมคือผู้ช่วย GP Parts',
        content: `<ul class="mt-2 space-y-1 text-gray-600">
                    <li>• ตรวจสอบออเดอร์รอโอน/รอส่ง</li>
                    <li>• เช็คยอดขายประจำวัน</li>
                    <li>• ดูรายการสินค้าขายดี</li>
                  </ul>`
    },
    pro: {
        title: 'GP Parts Pro AI พร้อมวิเคราะห์ข้อมูลเชิงลึก 🚀',
        content: `<ul class="mt-2 space-y-1 text-gray-600">
                    <li>• 📊 สร้างกราฟยอดขายและส่วนแบ่งแบรนด์</li>
                    <li>• 🔍 วิเคราะห์ Lost Demand (ลูกค้าหาอะไรแต่ไม่มีของ)</li>
                    <li>• 📩 ช่วยเขียนอีเมลแจ้งลูกค้า</li>
                  </ul>`
    }
};

const aiStatusConfig = {
    basic: { 
        model: 'Mode: Basic', 
        description: 'ตอบคำถามทั่วไป เช็คสต็อก ออเดอร์', 
        cardClass: 'bg-gradient-to-br from-gray-800 to-gray-700' 
    },
    pro: { 
        model: 'Mode: Pro (Analytics)', 
        description: 'วิเคราะห์กราฟ, Search Trends, Email Automation', 
        cardClass: 'bg-gradient-to-br from-red-700 to-red-600' 
    }
};

// --- Mobile UI Functions ---
function toggleMobileChat() {
    if (window.innerWidth >= 1024) return; 

    const footer = document.getElementById('chat-footer-wrapper');
    const backdrop = document.getElementById('mobile-backdrop');
    const fab = document.getElementById('mobile-fab-btn');

    if (footer.classList.contains('show-mobile')) {
        footer.classList.remove('show-mobile');
        backdrop.classList.remove('show');
        fab.style.display = 'flex'; 
    } else {
        footer.classList.add('show-mobile');
        backdrop.classList.add('show');
        fab.style.display = 'none'; 
        setTimeout(() => {
            if(!isOnCooldown) document.getElementById('user-input').focus();
        }, 100);
    }
}

// --- AI Core Functions ---
function setAiVersion(ver) {
    if (isOnCooldown) endCooldown(); // รีเซ็ต Cooldown เมื่อเปลี่ยนโหมด

    currentApiVersion = ver;
    
    // Update Button Styles
    document.getElementById('btn-basic').className = ver === 'basic' ? "px-3 py-1 rounded-full text-xs font-medium transition-all shadow-xs bg-white text-gray-800 border border-gray-200" : "px-3 py-1 rounded-full text-xs font-medium text-gray-500 hover:text-gray-700 transition-all";
    document.getElementById('btn-pro').className = ver === 'pro' ? "px-3 py-1 rounded-full text-xs font-medium transition-all shadow-xs bg-gradient-to-r from-red-600 to-red-500 text-white shadow-red-200 border border-transparent" : "px-3 py-1 rounded-full text-xs font-medium text-gray-500 hover:text-gray-700 transition-all";
    
    renderQuickButtons(ver);
    updateAiStatusCard(ver);
    showWelcomeMessage(ver);
}

function renderQuickButtons(ver) {
    const container = document.getElementById('quick-buttons-container');
    container.innerHTML = quickActions[ver].map(action => 
        `<button onclick="sendQuickMessage('${action.query}')" class="quick-btn" id="qbtn-${Math.random().toString(36).substr(2, 9)}">${action.icon} ${action.text}</button>`
    ).join('');
}

function updateAiStatusCard(ver) {
    const config = aiStatusConfig[ver];
    const card = document.getElementById('ai-status-card');
    if(card) {
        card.className = `${config.cardClass} p-6 rounded-2xl shadow-xs text-white transition-all shrink-0`;
        document.getElementById('ai-model-text').textContent = config.model;
        document.getElementById('ai-desc-text').textContent = config.description;
    }
}

function showWelcomeMessage(ver) {
    const iconStyle = ver === 'pro' ? 'bg-red-600 text-white' : 'bg-white border text-brand';
    const chatDiv = document.getElementById('chat-messages');
    
    // แสดง bubble เปล่าก่อน พร้อม typing indicator
    chatDiv.innerHTML = `
        <div class="flex items-start gap-4 animate-fade-in-up">
            <div class="w-10 h-10 rounded-full ${iconStyle} flex items-center justify-center shrink-0 shadow-xs border border-gray-100 border">
                <i class="fas fa-robot"></i>
            </div>
            <div class="bg-white p-4 rounded-2xl rounded-tl-none text-gray-700 max-w-[85%] shadow-xs border border-gray-100 text-sm">
                <div id="welcome-title" class="font-semibold text-gray-800 mb-1"><b></b></div>
                <div id="welcome-content" style="display:none;"></div>
            </div>
        </div>`;
    chatHistory = [];

    // Typing effect ทีละคำ
    const titleWords = welcomeMessages[ver].title.split(' ');
    const contentHtml = welcomeMessages[ver].content;
    const titleEl = document.querySelector('#welcome-title b');
    const contentEl = document.getElementById('welcome-content');
    let wordIndex = 0;
    let typingInterval = null;

    if (window._welcomeTypingTimer) clearInterval(window._welcomeTypingTimer);

    typingInterval = setInterval(() => {
        if (wordIndex < titleWords.length) {
            titleEl.textContent += (wordIndex > 0 ? ' ' : '') + titleWords[wordIndex];
            wordIndex++;
            scrollToBottom();
        } else {
            clearInterval(typingInterval);
            window._welcomeTypingTimer = null;

            // แยก list items ออกมาแสดงทีละข้อ
            const tempDiv = document.createElement('div');
            tempDiv.innerHTML = contentHtml;
            const listItems = tempDiv.querySelectorAll('li');

            if (listItems.length > 0) {
                const ul = document.createElement('ul');
                ul.className = 'mt-2 space-y-1 text-gray-600';
                contentEl.innerHTML = '';
                contentEl.appendChild(ul);
                contentEl.style.display = 'block';

                let itemIndex = 0;
                const itemInterval = setInterval(() => {
                    if (itemIndex < listItems.length) {
                        const li = document.createElement('li');
                        li.innerHTML = listItems[itemIndex].innerHTML;
                        li.style.opacity = '0';
                        li.style.transform = 'translateY(6px)';
                        li.style.transition = 'opacity 0.3s ease, transform 0.3s ease';
                        ul.appendChild(li);
                        requestAnimationFrame(() => {
                            li.style.opacity = '1';
                            li.style.transform = 'translateY(0)';
                        });
                        itemIndex++;
                        scrollToBottom();
                    } else {
                        clearInterval(itemInterval);
                    }
                }, 300);

                window._welcomeTypingTimer = itemInterval;
            } else {
                contentEl.innerHTML = contentHtml;
                contentEl.style.display = 'block';
                contentEl.style.opacity = '0';
                contentEl.style.transition = 'opacity 0.4s ease';
                requestAnimationFrame(() => { contentEl.style.opacity = '1'; });
                scrollToBottom();
            }
        }
    }, 80);

    window._welcomeTypingTimer = typingInterval;
}

function sendQuickMessage(text) { 
    if (isOnCooldown) return;
    document.getElementById('user-input').value = text; 
    sendToAI(); 
}

function clearHistory() { chatHistory = []; showWelcomeMessage(currentApiVersion); }

function executeScripts(container) {
    const scripts = container.querySelectorAll('script');
    scripts.forEach(oldScript => {
        const newScript = document.createElement('script');
        Array.from(oldScript.attributes).forEach(attr => newScript.setAttribute(attr.name, attr.value));
        newScript.appendChild(document.createTextNode(oldScript.innerHTML));
        document.body.appendChild(newScript);
    });
}

function getFriendlyErrorMessage(errorMsg) {
    const msg = (errorMsg || '').toLowerCase();
    if (msg.includes('resource exhausted') || msg.includes('429') || msg.includes('quota')) {
        return '⚠️ ขณะนี้มีผู้ใช้งาน AI จำนวนมาก ทำให้ระบบล่าช้า กรุณารอสัก 1-2 นาทีแล้วลองใหม่ครับ';
    }
    if (msg.includes('500') || msg.includes('internal server error')) {
        return '❌ ระบบหลังบ้านขัดข้องชั่วคราว กรุณาติดต่อผู้ดูแลระบบ';
    }
    if (msg.includes('fetch') || msg.includes('network') || msg.includes('failed to fetch')) {
        return '🌐 ไม่สามารถเชื่อมต่อกับเซิร์ฟเวอร์ได้ กรุณาตรวจสอบอินเทอร์เน็ต';
    }
    if (msg.includes('json') || msg.includes('syntaxerror')) {
        return '🚧 ข้อมูลที่ได้รับจากระบบไม่ถูกต้อง (Invalid Data)';
    }
    return `😓 เกิดข้อผิดพลาดบางอย่าง (${errorMsg})`;
}

function askSuggestion(btn) {
    const question = btn.getAttribute('data-question');
    if (!question || isOnCooldown) return;
    document.querySelectorAll('.suggestion-btn').forEach(b => {
        b.disabled = true;
        b.classList.add('opacity-50', 'pointer-events-none');
    });
    document.getElementById('user-input').value = question;
    sendToAI();
}

async function sendToAI() {
    if (isOnCooldown) return;
    
    const input = document.getElementById('user-input');
    const question = input.value.trim();
    if (!question) return;

    const iconStyle = currentApiVersion === 'pro' ? 'bg-red-600 text-white' : 'bg-white border text-brand';
    const chatDiv = document.getElementById('chat-messages');

    // 1. แสดงคำถาม User
    chatDiv.innerHTML += `<div class="flex items-start gap-4 justify-end animate-fade-in-up"><div class="bg-brand text-white p-3 px-5 rounded-2xl rounded-tr-none max-w-[85%] shadow-md text-sm">${question}</div></div>`;
    input.value = '';
    input.blur(); 
    scrollToBottom();

    if (window.innerWidth < 1024) {
        const footer = document.getElementById('chat-footer-wrapper');
        const backdrop = document.getElementById('mobile-backdrop');
        const fab = document.getElementById('mobile-fab-btn');
        if (footer.classList.contains('show-mobile')) {
            footer.classList.remove('show-mobile');
            backdrop.classList.remove('show');
            fab.style.display = 'flex';
        }
    }

    if (currentApiVersion === 'pro') {
        startCooldown();
    }

    const loadingId = 'loading-' + Date.now();
    chatDiv.innerHTML += `
        <div id="${loadingId}" class="flex items-start gap-4">
            <div class="w-10 h-10 rounded-full ${iconStyle} flex items-center justify-center shrink-0 shadow-xs border border-gray-100 robot-thinking">
                <i class="fas fa-robot"></i>
            </div>
            <div class="bg-white p-4 rounded-2xl text-gray-500 shadow-xs border">
                <div class="typing-indicator">
                    <div class="typing-dot"></div>
                    <div class="typing-dot"></div>
                    <div class="typing-dot"></div>
                </div>
            </div>
        </div>`;
    scrollToBottom();

    try {
        const limitedHistory = chatHistory.slice(-6);
        const res = await fetch(apiEndpoints[currentApiVersion], { 
            method: 'POST', 
            headers: {'Content-Type': 'application/json'}, 
            body: JSON.stringify({ question, history: limitedHistory }) 
        });

        if (!res.ok) {
            const errorText = await res.text();
            throw new Error(errorText || `HTTP Error ${res.status}`);
        }

        const data = await res.json();
        
        if (data.error) {
            throw new Error(data.error);
        }

        document.getElementById(loadingId)?.remove();

        let contentHtml = (data.answer || '').replace(/\*\*(.*?)\*\*/g, '<b>$1</b>').replace(/\n/g, '<br>');
        
        const messageId = 'msg-' + Date.now();
        const toggleId = 'toggle-' + Date.now();
        const hasChart = data.chart_config && typeof data.chart_config === 'object';

        let debugHtml = '';
        if (data.sql || data.tokens || data.cost || data.mode) {
            const sqlDisplay = data.sql ? `<div class="mt-2"><span class="font-semibold text-gray-500">SQL Query:</span><pre class="mt-1 bg-gray-800 text-green-400 p-3 rounded-lg text-xs overflow-x-auto whitespace-pre-wrap scrollbar-thin">${data.sql}</pre></div>` : '';
            const costDisplay = `<div class="mt-2 flex flex-wrap gap-3 text-xs">
                ${data.tokens ? `<span class="bg-blue-50 text-blue-600 px-2 py-1 rounded-full border border-blue-100"><i class="fas fa-microchip mr-1"></i>${data.tokens.toLocaleString()} toks</span>` : ''}
                ${data.cost ? `<span class="bg-green-50 text-green-600 px-2 py-1 rounded-full border border-green-100"><i class="fas fa-coins mr-1"></i>฿${data.cost}</span>` : ''}
                ${data.mode ? `<span class="bg-purple-50 text-purple-600 px-2 py-1 rounded-full border border-purple-100"><i class="fas fa-brain mr-1"></i>${data.mode}</span>` : ''}
            </div>`;
            
            debugHtml = `
                <div id="${messageId}-debug" class="mt-3 pt-2 border-t border-gray-100">
                    <button onclick="document.getElementById('${toggleId}').classList.toggle('hidden'); this.querySelector('.toggle-icon').classList.toggle('fa-chevron-down'); this.querySelector('.toggle-icon').classList.toggle('fa-chevron-up');" 
                            class="text-xs text-gray-400 hover:text-gray-600 flex items-center gap-1 transition-colors">
                        <i class="fas fa-code text-[10px]"></i>
                        <span>Debug Info</span>
                        <i class="fas fa-chevron-down toggle-icon text-[10px] ml-1"></i>
                    </button>
                    <div id="${toggleId}" class="hidden mt-2 animate-fade-in-up">
                        ${sqlDisplay}
                        ${costDisplay}
                    </div>
                </div>`;
        }

        const msgWrapper = document.createElement('div');
        msgWrapper.className = "flex items-start gap-4 animate-fade-in-up";
        msgWrapper.innerHTML = `
            <div class="w-10 h-10 rounded-full ${iconStyle} flex items-center justify-center shadow-xs shrink-0 border border-gray-100">
                <i class="fas fa-robot"></i>
            </div>
            <div id="${messageId}" class="bg-white p-4 rounded-2xl text-gray-700 max-w-[90%] shadow-xs border border-gray-100 text-sm overflow-hidden w-full">
                <span id="${messageId}-text">${hasChart ? contentHtml : ''}</span>
                ${debugHtml}
            </div>`;
        
        chatDiv.appendChild(msgWrapper);

        if (!hasChart && data.answer && data.answer.trim().length > 0) {
            const rawWords = data.answer.split(' ');
            const textEl = document.getElementById(messageId + '-text');
            let wi = 0;
            let accumulated = '';

            if (window._answerTypingTimer) clearInterval(window._answerTypingTimer);

            window._answerTypingTimer = setInterval(() => {
                if (wi < rawWords.length) {
                    accumulated += (wi > 0 ? ' ' : '') + rawWords[wi];
                    textEl.innerHTML = accumulated.replace(/\*\*(.*?)\*\*/g, '<b>$1</b>').replace(/\n/g, '<br>');
                    wi++;
                    scrollToBottom();
                } else {
                    clearInterval(window._answerTypingTimer);
                    window._answerTypingTimer = null;
                }
            }, 30);
        }

        if (data.chart_config && typeof data.chart_config === 'object') {
            try {
                const chartId = 'chart-' + Date.now();
                const chartContainer = document.createElement('div');
                chartContainer.className = 'flex items-start gap-4 animate-fade-in-up mt-2';
                chartContainer.innerHTML = `
                    <div class="w-10 h-10 shrink-0"></div>
                    <div class="bg-white p-4 rounded-2xl shadow-xs border border-gray-100 text-sm w-full" style="max-width: 600px;">
                        <canvas id="${chartId}" style="max-height: 350px;"></canvas>
                    </div>`;
                chatDiv.appendChild(chartContainer);

                const ctx = document.getElementById(chartId).getContext('2d');
                const chartConfig = JSON.parse(JSON.stringify(data.chart_config)); 
                
                if (!chartConfig.options) chartConfig.options = {};
                chartConfig.options.responsive = true;
                chartConfig.options.maintainAspectRatio = true;
                chartConfig.options.font = { family: "'Sarabun', sans-serif" };
                
                if (chartConfig.type === 'pie' || chartConfig.type === 'doughnut') {
                    delete chartConfig.options.scales;
                }
                
                new Chart(ctx, chartConfig);
                setTimeout(() => scrollToBottom(), 300);
            } catch (chartErr) {
                console.error('❌ Chart render error:', chartErr);
            }
        }

        executeScripts(msgWrapper);

        if (data.suggestions && Array.isArray(data.suggestions) && data.suggestions.length > 0) {
            const suggContainer = document.createElement('div');
            suggContainer.className = 'flex items-start gap-4 mt-2 animate-fade-in-up';
            suggContainer.innerHTML = `
                <div class="w-10 h-10 shrink-0"></div>
                <div class="flex flex-wrap gap-2">
                    ${data.suggestions.filter(s => s != null).map(s => {
                        const str = typeof s === 'string' ? s : String(s);
                        const safeText = str.replace(/</g, '&lt;').replace(/>/g, '&gt;');
                        const safeAttr = str.replace(/"/g, '&quot;').replace(/</g, '&lt;');
                        return `
                        <button onclick="askSuggestion(this)" 
                                data-question="${safeAttr}"
                                class="suggestion-btn text-xs px-3 py-1.5 bg-white text-gray-600 rounded-full border border-gray-200 hover:border-red-400 hover:text-red-600 transition-all duration-200 cursor-pointer shadow-xs hover:shadow-md">
                            <i class="fas fa-lightbulb mr-1 text-yellow-500"></i>${safeText}
                        </button>`;
                    }).join('')}
                </div>`;
            chatDiv.appendChild(suggContainer);
            setTimeout(() => scrollToBottom(), 100);
        }

        chatHistory.push({ role: 'user', content: question }, { role: 'model', content: data.answer });
        scrollToBottom();

    } catch (e) { 
        document.getElementById(loadingId)?.remove();
        console.error("AI Error:", e);
        
        const friendlyMsg = getFriendlyErrorMessage(e.message);

        chatDiv.innerHTML += `
            <div class="flex items-center justify-center mt-4 mb-4 animate-fade-in-up">
                <div class="text-xs text-red-600 bg-red-50 px-4 py-2 rounded-lg border border-red-100 shadow-xs flex items-center gap-2">
                    ${friendlyMsg}
                </div>
            </div>`;
        scrollToBottom();
    }
}

function startCooldown() {
    isOnCooldown = true;
    cooldownSeconds = COOLDOWN_DURATION;
    
    const input = document.getElementById('user-input');
    const sendBtn = document.getElementById('send-btn');
    const quickBtns = document.querySelectorAll('.quick-btn');

    input.disabled = true;
    input.style.backgroundColor = '#f3f4f6';
    input.placeholder = `⏳ ส่งได้อีกครั้งใน ... (${cooldownSeconds}s)`;

    sendBtn.disabled = true;
    sendBtn.classList.remove('bg-brand', 'hover:bg-red-700');
    sendBtn.classList.add('bg-gray-400', 'cursor-not-allowed');

    quickBtns.forEach(btn => btn.disabled = true);

    if (cooldownTimer) clearInterval(cooldownTimer);
    
    cooldownTimer = setInterval(() => {
        cooldownSeconds--;
        input.placeholder = `⏳ กำลังประมวลผล... (${cooldownSeconds}s)`;

        if (cooldownSeconds <= 0) {
            endCooldown();
        }
    }, 1000);
}

function endCooldown() {
    if (cooldownTimer) {
        clearInterval(cooldownTimer);
        cooldownTimer = null;
    }
    isOnCooldown = false;

    const input = document.getElementById('user-input');
    const sendBtn = document.getElementById('send-btn');
    const quickBtns = document.querySelectorAll('.quick-btn');

    input.disabled = false;
    input.style.backgroundColor = 'transparent';
    input.placeholder = 'ถามยอดขาย, หาอะไหล่, เช็คสลิป...';

    sendBtn.disabled = false;
    sendBtn.classList.remove('bg-gray-400', 'cursor-not-allowed');
    sendBtn.classList.add('bg-brand', 'hover:bg-red-700');

    quickBtns.forEach(btn => btn.disabled = false);

    if (window.innerWidth >= 1024) {
        input.focus();
    }
}

function scrollToBottom() { 
    requestAnimationFrame(() => {
        const d = document.getElementById('chat-messages'); 
        d.scrollTop = d.scrollHeight; 
    });
}
</script>

<?php require_once '../../includes/footer.php'; ?>