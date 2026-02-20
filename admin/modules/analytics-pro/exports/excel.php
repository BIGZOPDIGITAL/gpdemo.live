<?php
/**
 * GP.Parts - Analytics Excel Export
 * Generate Excel file with multiple sheets
 * 
 * File: admin/modules/analytics-pro/exports/excel.php
 * Requires: PhpSpreadsheet library
 */

session_start();
require_once '../../../../config/database.php';
require_once '../../../includes/functions.php';

if (!isset($_SESSION['admin_id'])) {
    die('Unauthorized');
}

$days = isset($_GET['days']) ? (int)$_GET['days'] : 7;

// Check if PhpSpreadsheet is available
if (!file_exists('../../../../vendor/phpoffice/phpspreadsheet/src/PhpSpreadsheet/Spreadsheet.php')) {
    die('PhpSpreadsheet library not found. Please install via composer: composer require phpoffice/phpspreadsheet');
}

require_once '../../../../vendor/autoload.php';

use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;
use PhpOffice\PhpSpreadsheet\Style\Fill;
use PhpOffice\PhpSpreadsheet\Style\Alignment;

$spreadsheet = new Spreadsheet();

// ==========================================
// SHEET 1: Overview
// ==========================================
$sheet1 = $spreadsheet->getActiveSheet();
$sheet1->setTitle('Overview');

// Header Style
$headerStyle = [
    'font' => ['bold' => true, 'color' => ['rgb' => 'FFFFFF']],
    'fill' => ['fillType' => Fill::FILL_SOLID, 'startColor' => ['rgb' => 'E60000']],
    'alignment' => ['horizontal' => Alignment::HORIZONTAL_CENTER]
];

$sheet1->setCellValue('A1', 'GP.Parts Analytics Report');
$sheet1->mergeCells('A1:D1');
$sheet1->getStyle('A1')->getFont()->setSize(16)->setBold(true);
$sheet1->getStyle('A1')->getAlignment()->setHorizontal(Alignment::HORIZONTAL_CENTER);

$sheet1->setCellValue('A2', 'Period: Last ' . $days . ' days');
$sheet1->mergeCells('A2:D2');
$sheet1->getStyle('A2')->getAlignment()->setHorizontal(Alignment::HORIZONTAL_CENTER);

// Overview Data
$stmt_views = $pdo->prepare("SELECT COUNT(*) FROM product_views WHERE created_at > DATE_SUB(NOW(), INTERVAL ? DAY)");
$stmt_views->execute([$days]);
$total_views = $stmt_views->fetchColumn();

$stmt_clicks = $pdo->prepare("SELECT COUNT(*) FROM product_clicks WHERE created_at > DATE_SUB(NOW(), INTERVAL ? DAY)");
$stmt_clicks->execute([$days]);
$total_clicks = $stmt_clicks->fetchColumn();

$ctr = $total_views > 0 ? round(($total_clicks / $total_views) * 100, 2) : 0;

$stmt_searches = $pdo->prepare("SELECT COUNT(*) FROM search_logs WHERE created_at > DATE_SUB(NOW(), INTERVAL ? DAY)");
$stmt_searches->execute([$days]);
$total_searches = $stmt_searches->fetchColumn();

$sheet1->setCellValue('A4', 'Metric');
$sheet1->setCellValue('B4', 'Value');
$sheet1->getStyle('A4:B4')->applyFromArray($headerStyle);

$sheet1->setCellValue('A5', 'Total Views');
$sheet1->setCellValue('B5', $total_views);
$sheet1->setCellValue('A6', 'Total Clicks');
$sheet1->setCellValue('B6', $total_clicks);
$sheet1->setCellValue('A7', 'CTR (%)');
$sheet1->setCellValue('B7', $ctr);
$sheet1->setCellValue('A8', 'Total Searches');
$sheet1->setCellValue('B8', $total_searches);

$sheet1->getColumnDimension('A')->setWidth(20);
$sheet1->getColumnDimension('B')->setWidth(15);

// ==========================================
// SHEET 2: Product Performance
// ==========================================
$sheet2 = $spreadsheet->createSheet();
$sheet2->setTitle('Product Performance');

$sheet2->setCellValue('A1', 'Product Name');
$sheet2->setCellValue('B1', 'Category');
$sheet2->setCellValue('C1', 'Brand');
$sheet2->setCellValue('D1', 'Views');
$sheet2->setCellValue('E1', 'Clicks');
$sheet2->setCellValue('F1', 'CTR (%)');
$sheet2->getStyle('A1:F1')->applyFromArray($headerStyle);

$sql = "SELECT 
            p.name, c.name_th as category, b.name as brand,
            COUNT(DISTINCT pv.id) as views,
            COUNT(DISTINCT pc.id) as clicks,
            ROUND(COUNT(DISTINCT pc.id) / NULLIF(COUNT(DISTINCT pv.id), 0) * 100, 2) as ctr
        FROM products p
        LEFT JOIN categories c ON p.category_id = c.id
        LEFT JOIN brands b ON p.brand_id = b.id
        LEFT JOIN product_views pv ON p.id = pv.product_id AND pv.created_at > DATE_SUB(NOW(), INTERVAL ? DAY)
        LEFT JOIN product_clicks pc ON p.id = pc.product_id AND pc.created_at > DATE_SUB(NOW(), INTERVAL ? DAY)
        WHERE pv.id IS NOT NULL
        GROUP BY p.id
        ORDER BY views DESC
        LIMIT 100";

$stmt = $pdo->prepare($sql);
$stmt->execute([$days]);
$products = $stmt->fetchAll(PDO::FETCH_ASSOC);

$row = 2;
foreach ($products as $product) {
    $sheet2->setCellValue('A' . $row, $product['name']);
    $sheet2->setCellValue('B' . $row, $product['category']);
    $sheet2->setCellValue('C' . $row, $product['brand']);
    $sheet2->setCellValue('D' . $row, $product['views']);
    $sheet2->setCellValue('E' . $row, $product['clicks']);
    $sheet2->setCellValue('F' . $row, $product['ctr']);
    $row++;
}

$sheet2->getColumnDimension('A')->setWidth(40);
$sheet2->getColumnDimension('B')->setWidth(20);
$sheet2->getColumnDimension('C')->setWidth(15);
$sheet2->getColumnDimension('D')->setWidth(12);
$sheet2->getColumnDimension('E')->setWidth(12);
$sheet2->getColumnDimension('F')->setWidth(12);

// ==========================================
// SHEET 3: Search Analytics
// ==========================================
$sheet3 = $spreadsheet->createSheet();
$sheet3->setTitle('Search Analytics');

$sheet3->setCellValue('A1', 'Query');
$sheet3->setCellValue('B1', 'Search Count');
$sheet3->setCellValue('C1', 'Avg Results');
$sheet3->setCellValue('D1', 'Last Search');
$sheet3->getStyle('A1:D1')->applyFromArray($headerStyle);

$sql_search = "SELECT 
                  query,
                  COUNT(*) as search_count,
                  AVG(result_count) as avg_results,
                  MAX(created_at) as last_search
              FROM search_logs
              WHERE created_at > DATE_SUB(NOW(), INTERVAL ? DAY)
              GROUP BY query
              ORDER BY search_count DESC
              LIMIT 100";

$stmt = $pdo->prepare($sql_search);
$stmt->execute([$days]);
$searches = $stmt->fetchAll(PDO::FETCH_ASSOC);

$row = 2;
foreach ($searches as $search) {
    $sheet3->setCellValue('A' . $row, $search['query']);
    $sheet3->setCellValue('B' . $row, $search['search_count']);
    $sheet3->setCellValue('C' . $row, round($search['avg_results'], 2));
    $sheet3->setCellValue('D' . $row, $search['last_search']);
    $row++;
}

$sheet3->getColumnDimension('A')->setWidth(30);
$sheet3->getColumnDimension('B')->setWidth(15);
$sheet3->getColumnDimension('C')->setWidth(15);
$sheet3->getColumnDimension('D')->setWidth(20);

// ==========================================
// SHEET 4: Zero Result Searches
// ==========================================
$sheet4 = $spreadsheet->createSheet();
$sheet4->setTitle('Zero Results');

$sheet4->setCellValue('A1', 'Query');
$sheet4->setCellValue('B1', 'Search Count');
$sheet4->setCellValue('C1', 'Last Search');
$sheet4->getStyle('A1:C1')->applyFromArray($headerStyle);

$sql_zero = "SELECT 
                query,
                COUNT(*) as search_count,
                MAX(created_at) as last_search
            FROM search_logs
            WHERE result_count = 0
            AND created_at > DATE_SUB(NOW(), INTERVAL ? DAY)
            GROUP BY query
            ORDER BY search_count DESC
            LIMIT 100";

$stmt = $pdo->prepare($sql_zero);
$stmt->execute([$days]);
$zero_searches = $stmt->fetchAll(PDO::FETCH_ASSOC);

$row = 2;
foreach ($zero_searches as $search) {
    $sheet4->setCellValue('A' . $row, $search['query']);
    $sheet4->setCellValue('B' . $row, $search['search_count']);
    $sheet4->setCellValue('C' . $row, $search['last_search']);
    $row++;
}

$sheet4->getColumnDimension('A')->setWidth(30);
$sheet4->getColumnDimension('B')->setWidth(15);
$sheet4->getColumnDimension('C')->setWidth(20);

// Set first sheet as active
$spreadsheet->setActiveSheetIndex(0);

// Output Excel file
$writer = new Xlsx($spreadsheet);

header('Content-Type: application/vnd.openxmlformats-officedocument.spreadsheetml.sheet');
header('Content-Disposition: attachment; filename="GP_Analytics_' . date('Y-m-d') . '.xlsx"');
header('Cache-Control: max-age=0');

$writer->save('php://output');
exit;
