<?php
/**
 * GP.Parts - Thai Address Search API
 * PATH: admin/modules/orders/address_search.php
 *
 * ── SETUP (ทำครั้งเดียว) ───────────────────────────────────────
 * ดาวน์โหลดไฟล์นี้แล้วบันทึกเป็น  thai_address_db.json  ในโฟลเดอร์เดียวกัน:
 *
 * https://raw.githubusercontent.com/kongvut/thai-province-data/refs/heads/master/api/latest/sub_district_with_district_and_province.json
 *
 * Format: [{ id, zip_code, name_th, district:{ name_th, province:{ name_th } } }, ...]
 * ─────────────────────────────────────────────────────────────────
 */

session_start();

header('Content-Type: application/json; charset=utf-8');

// Security: Check Admin Auth
if (!isset($_SESSION['admin_logged_in']) && !isset($_SESSION['admin_id'])) {
    http_response_code(401);
    echo json_encode(['error' => 'Unauthorized']);
    exit();
}

$q = trim($_GET['q'] ?? '');
if (mb_strlen($q) < 2) {
    echo json_encode([]);
    exit();
}

$db_file = __DIR__ . '/thai_address_db.json';

if (!file_exists($db_file)) {
    echo json_encode(['error' => 'ไม่พบไฟล์ thai_address_db.json']);
    exit();
}

$db = json_decode(file_get_contents($db_file), true);

if (!is_array($db)) {
    echo json_encode(['error' => 'ไฟล์ DB ผิดรูปแบบ']);
    exit();
}

$results  = [];
$seen     = [];

foreach ($db as $row) {
    $tambon   = $row['name_th']                             ?? '';
    $amphoe   = $row['district']['name_th']                 ?? '';
    $province = $row['district']['province']['name_th']     ?? '';
    $zipcode  = (string)($row['zip_code']                   ?? '');

    // ค้นจากชื่อตำบล
    if (mb_strpos($tambon, $q) === false) continue;

    $key = $tambon . '|' . $amphoe;
    if (isset($seen[$key])) continue;
    $seen[$key] = true;

    $results[] = [
        'subdistrict' => $tambon,
        'district'    => $amphoe,
        'province'    => $province,
        'zipcode'     => $zipcode,
    ];

    if (count($results) >= 10) break;
}

echo json_encode($results, JSON_UNESCAPED_UNICODE);