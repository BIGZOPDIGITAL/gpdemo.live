<?php
/**
 * GP.Parts - Analytics PDF Export
 * Generate PDF report with AI insights
 * 
 * File: admin/modules/analytics-pro/exports/pdf.php
 * Requires: TCPDF library
 */

session_start();
require_once '../../../../config/database.php';
require_once '../../../includes/functions.php';

if (!isset($_SESSION['admin_id'])) {
    die('Unauthorized');
}

$days = isset($_GET['days']) ? (int)$_GET['days'] : 7;
$include_ai = isset($_GET['include_ai']) ? (int)$_GET['include_ai'] : 0;

// Check if TCPDF is available
if (!file_exists('../../../../vendor/tecnickcom/tcpdf/tcpdf.php')) {
    die('TCPDF library not found. Please install via composer: composer require tecnickcom/tcpdf');
}

require_once '../../../../vendor/tecnickcom/tcpdf/tcpdf.php';

// Fetch Overview Data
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

// Fetch Top Products
$sql_products = "SELECT 
                    p.name,
                    COUNT(DISTINCT pv.id) as views,
                    COUNT(DISTINCT pc.id) as clicks,
                    ROUND(COUNT(DISTINCT pc.id) / NULLIF(COUNT(DISTINCT pv.id), 0) * 100, 2) as ctr
                FROM products p
                LEFT JOIN product_views pv ON p.id = pv.product_id AND pv.created_at > DATE_SUB(NOW(), INTERVAL ? DAY)
                LEFT JOIN product_clicks pc ON p.id = pc.product_id AND pc.created_at > DATE_SUB(NOW(), INTERVAL ? DAY)
                WHERE pv.id IS NOT NULL
                GROUP BY p.id
                ORDER BY views DESC
                LIMIT 10";
$stmt = $pdo->prepare($sql_products);
$stmt->execute([$days]);
$top_products = $stmt->fetchAll(PDO::FETCH_ASSOC);

// Create PDF
$pdf = new TCPDF('P', 'mm', 'A4', true, 'UTF-8');

$pdf->SetCreator('GP.Parts');
$pdf->SetAuthor('GP.Parts Analytics');
$pdf->SetTitle('Analytics Report - ' . date('Y-m-d'));

$pdf->SetHeaderData('', 0, 'GP.Parts Analytics Report', 'Generated: ' . date('d/m/Y H:i'));
$pdf->setHeaderFont(['thsarabunnew', '', 14]);
$pdf->setFooterFont(['thsarabunnew', '', 10]);

$pdf->SetMargins(15, 27, 15);
$pdf->SetAutoPageBreak(TRUE, 25);

$pdf->AddPage();

// Set Thai font
$pdf->SetFont('thsarabunnew', 'B', 18);

// Title
$pdf->Cell(0, 10, 'Analytics Report', 0, 1, 'C');
$pdf->SetFont('thsarabunnew', '', 12);
$pdf->Cell(0, 6, 'Period: Last ' . $days . ' days', 0, 1, 'C');
$pdf->Ln(5);

// Overview Section
$pdf->SetFont('thsarabunnew', 'B', 14);
$pdf->Cell(0, 8, 'Overview', 0, 1);
$pdf->SetFont('thsarabunnew', '', 12);

$html = '<table border="1" cellpadding="5">
    <tr>
        <td width="25%"><b>Total Views</b></td>
        <td width="25%">' . number_format($total_views) . '</td>
        <td width="25%"><b>Total Clicks</b></td>
        <td width="25%">' . number_format($total_clicks) . '</td>
    </tr>
    <tr>
        <td><b>CTR</b></td>
        <td>' . $ctr . '%</td>
        <td><b>Searches</b></td>
        <td>' . number_format($total_searches) . '</td>
    </tr>
</table>';

$pdf->writeHTML($html, true, false, true, false, '');
$pdf->Ln(5);

// Top Products Section
$pdf->SetFont('thsarabunnew', 'B', 14);
$pdf->Cell(0, 8, 'Top 10 Products', 0, 1);
$pdf->SetFont('thsarabunnew', '', 11);

$html = '<table border="1" cellpadding="4">
    <thead>
        <tr style="background-color: #e60000; color: white;">
            <th width="50%"><b>Product</b></th>
            <th width="17%"><b>Views</b></th>
            <th width="17%"><b>Clicks</b></th>
            <th width="16%"><b>CTR</b></th>
        </tr>
    </thead>
    <tbody>';

foreach ($top_products as $product) {
    $html .= '<tr>
        <td>' . htmlspecialchars($product['name']) . '</td>
        <td align="center">' . number_format($product['views']) . '</td>
        <td align="center">' . number_format($product['clicks']) . '</td>
        <td align="center">' . $product['ctr'] . '%</td>
    </tr>';
}

$html .= '</tbody></table>';
$pdf->writeHTML($html, true, false, true, false, '');

// AI Insights (if requested)
if ($include_ai) {
    $pdf->AddPage();
    $pdf->SetFont('thsarabunnew', 'B', 14);
    $pdf->Cell(0, 8, 'AI Insights', 0, 1);
    $pdf->SetFont('thsarabunnew', '', 12);
    
    // Fetch latest AI analysis from cache
    $stmt_ai = $pdo->prepare("SELECT answer, created_at 
                              FROM analytics_ai_cache 
                              WHERE created_at > DATE_SUB(NOW(), INTERVAL 24 HOUR)
                              ORDER BY created_at DESC
                              LIMIT 1");
    $stmt_ai->execute();
    $ai_data = $stmt_ai->fetch(PDO::FETCH_ASSOC);
    
    if ($ai_data) {
        $pdf->MultiCell(0, 6, strip_tags($ai_data['answer']), 0, 'L');
        $pdf->Ln(3);
        $pdf->SetFont('thsarabunnew', 'I', 10);
        $pdf->Cell(0, 5, 'Generated: ' . $ai_data['created_at'], 0, 1, 'R');
    } else {
        $pdf->MultiCell(0, 6, 'No AI insights available. Please run AI analysis first.', 0, 'L');
    }
}

// Output PDF
$pdf->Output('GP_Analytics_Report_' . date('Y-m-d') . '.pdf', 'D');
