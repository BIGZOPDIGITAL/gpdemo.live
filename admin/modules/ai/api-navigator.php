<?php
// File: admin/modules/ai/api-navigator.php
// ระบบนำทางอัจฉริยะ (Smart Navigator)

header('Content-Type: application/json; charset=utf-8');
session_start();

if (!isset($_SESSION['admin_logged_in'])) {
    echo json_encode(['error' => 'Unauthorized']);
    exit;
}

$input = json_decode(file_get_contents('php://input'), true);
$query = trim($input['query'] ?? '');

if (empty($query)) {
    echo json_encode([]);
    exit;
}

// 1. กำหนดแผนที่เมนู (Menu Map)
// รูปแบบ: 'keywords' => ['title', 'url', 'icon', 'description']
$menu_map = [
    // Dashboard
    'dashboard,home,main,index,ภาพรวม,หน้าหลัก,สถิติ,กราฟ' => [
        'title' => 'Dashboard (ภาพรวม)',
        'url' => 'index.php', // ถ้าอยู่ root admin
        'icon' => 'fas fa-chart-line',
        'desc' => 'ดูสรุปยอดขาย สถิติ และกราฟรวม'
    ],
    // Orders
    'order,sale,sell,invoice,bill,slip,ship,tracking,ออเดอร์,คำสั่งซื้อ,ยอดขาย,สลิป,โอนเงิน,ส่งของ,ใบเสร็จ,จัดส่ง' => [
        'title' => 'จัดการออเดอร์',
        'url' => 'modules/orders/index.php',
        'icon' => 'fas fa-box-open',
        'desc' => 'ตรวจสอบสลิป, อัปเดตสถานะจัดส่ง'
    ],
    // Products
    'product,item,stock,inventory,price,model,สินค้า,อะไหล่,ของ,สต็อก,ราคา,เพิ่มสินค้า,แก้ไขสินค้า,รุ่นรถ' => [
        'title' => 'จัดการสินค้า & สต็อก',
        'url' => 'modules/products/index.php',
        'icon' => 'fas fa-tags',
        'desc' => 'เพิ่ม/ลบ/แก้ไข รายการอะไหล่และราคา'
    ],
    // Users / Members
    'user,member,customer,client,buyer,seller,shop,kyc,verify,คน,ลูกค้า,สมาชิก,ผู้ซื้อ,ผู้ขาย,ร้านค้า,ยืนยันตัวตน' => [
        'title' => 'จัดการผู้ใช้งาน',
        'url' => 'modules/users/index.php',
        'icon' => 'fas fa-users',
        'desc' => 'ดูรายชื่อสมาชิก, อนุมัติร้านค้า (KYC)'
    ],
    // Finance
    'money,finance,wallet,withdraw,deposit,commission,fee,revenue,เงิน,รายได้,ถอน,ฝาก,คอมมิชชั่น,กระเป๋าเงิน' => [
        'title' => 'การเงิน & รายได้',
        'url' => 'modules/finance/index.php',
        'icon' => 'fas fa-wallet',
        'desc' => 'จัดการรายการถอนเงิน, รายได้ค่าธรรมเนียม'
    ],
    // AI
    'ai,bot,chat,gpt,gemini,ask,help,เอไอ,บอท,แชท,ถาม,ผู้ช่วย' => [
        'title' => 'AI Assistant',
        'url' => 'modules/ai/index.php',
        'icon' => 'fas fa-robot',
        'desc' => 'ห้องสนทนากับ AI, วิเคราะห์ข้อมูลเชิงลึก'
    ],
    // Settings
    'setting,config,setup,password,system,admin,ตั้งค่า,ระบบ,รหัสผ่าน,แอดมิน,เปลี่ยนรหัส' => [
        'title' => 'ตั้งค่าระบบ',
        'url' => 'modules/settings/index.php',
        'icon' => 'fas fa-cog',
        'desc' => 'จัดการผู้ดูแลระบบ, API Key, การตั้งค่าเว็บไซต์'
    ],
     // Articles / Content
     'article,news,blog,content,banner,promo,บทความ,ข่าว,แบนเนอร์,โฆษณา,โปรโมชั่น' => [
        'title' => 'จัดการเนื้อหา & แบนเนอร์',
        'url' => 'modules/banners/index.php', // หรือ articles/index.php แล้วแต่โครงสร้าง
        'icon' => 'fas fa-newspaper',
        'desc' => 'จัดการป้ายโฆษณาและบทความข่าวสาร'
    ],
     // QC
     'qc,inspect,check,quality,ตรวจสอบ,คุณภาพ,ตรวจของ' => [
        'title' => 'QC & ตรวจสอบสินค้า',
        'url' => 'modules/qc_inspection/index.php',
        'icon' => 'fas fa-clipboard-check',
        'desc' => 'ระบบตรวจสอบคุณภาพสินค้า'
    ]
];

// 2. ค้นหา (Fuzzy Match Logic)
$results = [];
$q_lower = mb_strtolower($query, 'UTF-8');

foreach ($menu_map as $keys => $data) {
    $keywords = explode(',', $keys);
    foreach ($keywords as $k) {
        if (strpos($q_lower, trim($k)) !== false) {
            $results[] = $data;
            break; // เจอ 1 keyword ในกลุ่มนี้ก็พอแล้ว ไปกลุ่มถัดไป
        }
    }
}

// 3. ถ้าไม่มีผลลัพธ์ ลองดูว่ามี Keyword พิเศษไหม (เช่น "เพิ่ม...")
if (empty($results)) {
    // Logic เพิ่มเติม: ถ้าขึ้นต้นด้วย "เพิ่ม" หรือ "add" ให้แนะนำไปหน้า Form ของโมดูลต่างๆ
    if (strpos($q_lower, 'เพิ่ม') !== false || strpos($q_lower, 'add') !== false) {
        if (strpos($q_lower, 'สินค้า') !== false || strpos($q_lower, 'product') !== false) {
            $results[] = [
                'title' => 'เพิ่มสินค้าใหม่',
                'url' => 'modules/products/form.php',
                'icon' => 'fas fa-plus-circle',
                'desc' => 'ไปยังหน้าฟอร์มเพิ่มสินค้าทันที'
            ];
        }
    }
}

echo json_encode(['menus' => array_slice($results, 0, 5)]); // ส่งคืนสูงสุด 5 รายการ
exit;
?>