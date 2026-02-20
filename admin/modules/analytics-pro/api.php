<?php
/**
 * GP.Parts - Analytics Data API (No AI)
 * Fast data endpoints for dashboard
 * 
 * File: admin/modules/analytics-pro/api.php
 */

session_start();
require_once '../../../config/database.php';

header('Content-Type: application/json');

if (!isset($_SESSION['admin_id'])) {
    echo json_encode(['success' => false, 'message' => 'Unauthorized']);
    exit();
}

$action = $_REQUEST['action'] ?? '';
$days = isset($_REQUEST['days']) ? (int)$_REQUEST['days'] : 7;

try {
    
    // ==========================================
    //  OVERVIEW CARDS
    // ==========================================
    if ($action == 'overview') {
        // Total Views
        $stmt_views = $pdo->prepare("SELECT COUNT(*) FROM product_views WHERE created_at > DATE_SUB(NOW(), INTERVAL ? DAY)");
        $stmt_views->execute([$days]);
        $total_views = $stmt_views->fetchColumn();
        
        // Total Clicks
        $stmt_clicks = $pdo->prepare("SELECT COUNT(*) FROM product_clicks WHERE created_at > DATE_SUB(NOW(), INTERVAL ? DAY)");
        $stmt_clicks->execute([$days]);
        $total_clicks = $stmt_clicks->fetchColumn();
        
        // CTR
        $ctr = $total_views > 0 ? round(($total_clicks / $total_views) * 100, 2) : 0;
        
        // Total Searches
        $stmt_searches = $pdo->prepare("SELECT COUNT(*) FROM search_logs WHERE created_at > DATE_SUB(NOW(), INTERVAL ? DAY)");
        $stmt_searches->execute([$days]);
        $total_searches = $stmt_searches->fetchColumn();
        
        // Zero Result Searches
        $stmt_zero = $pdo->prepare("SELECT COUNT(*) FROM search_logs WHERE result_count = 0 AND created_at > DATE_SUB(NOW(), INTERVAL ? DAY)");
        $stmt_zero->execute([$days]);
        $zero_results = $stmt_zero->fetchColumn();
        
        echo json_encode([
            'success' => true,
            'data' => [
                'total_views' => (int)$total_views,
                'total_clicks' => (int)$total_clicks,
                'ctr' => (float)$ctr,
                'total_searches' => (int)$total_searches,
                'zero_results' => (int)$zero_results,
                'zero_results_percent' => $total_searches > 0 ? round(($zero_results / $total_searches) * 100, 2) : 0
            ]
        ]);
        exit();
    }
    
    // ==========================================
    //  DAILY TRENDS (Chart Data)
    // ==========================================
    if ($action == 'daily_trends') {
        $sql = "SELECT 
                    DATE(created_at) as date,
                    DATE_FORMAT(created_at, '%d/%m') as date_label,
                    COUNT(DISTINCT pv.id) as views,
                    COUNT(DISTINCT pc.id) as clicks
                FROM (
                    SELECT id, created_at FROM product_views WHERE created_at > DATE_SUB(NOW(), INTERVAL ? DAY)
                ) pv
                LEFT JOIN product_clicks pc ON DATE(pc.created_at) = DATE(pv.created_at)
                GROUP BY DATE(pv.created_at)
                ORDER BY date ASC";
        
        $stmt = $pdo->prepare($sql);
        $stmt->execute([$days]);
        $data = $stmt->fetchAll(PDO::FETCH_ASSOC);
        
        echo json_encode(['success' => true, 'data' => $data]);
        exit();
    }
    
    // ==========================================
    //  SEARCH ANALYTICS TAB
    // ==========================================
    if ($action == 'search_analytics') {
        // Popular Searches
        $sql_popular = "SELECT 
                            query,
                            COUNT(*) as search_count,
                            AVG(result_count) as avg_results,
                            MAX(DATE_FORMAT(created_at, '%d/%m/%Y %H:%i')) as last_search
                        FROM search_logs
                        WHERE result_count > 0
                        AND created_at > DATE_SUB(NOW(), INTERVAL ? DAY)
                        GROUP BY query
                        ORDER BY search_count DESC
                        LIMIT 20";
        $stmt = $pdo->prepare($sql_popular);
        $stmt->execute([$days]);
        $popular = $stmt->fetchAll(PDO::FETCH_ASSOC);
        
        // Zero Result Searches
        $sql_zero = "SELECT 
                        query,
                        COUNT(*) as search_count,
                        MAX(DATE_FORMAT(created_at, '%d/%m/%Y %H:%i')) as last_search
                    FROM search_logs
                    WHERE result_count = 0
                    AND created_at > DATE_SUB(NOW(), INTERVAL ? DAY)
                    GROUP BY query
                    ORDER BY search_count DESC
                    LIMIT 20";
        $stmt2 = $pdo->prepare($sql_zero);
        $stmt2->execute([$days]);
        $zero = $stmt2->fetchAll(PDO::FETCH_ASSOC);
        
        echo json_encode([
            'success' => true,
            'data' => [
                'popular_searches' => $popular,
                'zero_results' => $zero
            ]
        ]);
        exit();
    }
    
    // ==========================================
    //  PRODUCT PERFORMANCE TAB
    // ==========================================
    if ($action == 'product_performance') {
        $sql = "SELECT 
                    p.id,
                    p.name,
                    p.price,
                    p.status,
                    c.name_th as category,
                    b.name as brand,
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
                ORDER BY views DESC, clicks DESC
                LIMIT 50";
        
        $stmt = $pdo->prepare($sql);
        $stmt->execute([$days, $days]); // 2 parameters for 2 placeholders
        $data = $stmt->fetchAll(PDO::FETCH_ASSOC);
        
        echo json_encode(['success' => true, 'data' => $data]);
        exit();
    }
    
    // ==========================================
    //  CLICK HEATMAP TAB (Position Analysis)
    // ==========================================
    if ($action == 'click_heatmap') {
        // Clicks by Source Page
        $sql_source = "SELECT 
                          source_page,
                          COUNT(*) as clicks,
                          COUNT(DISTINCT product_id) as unique_products,
                          ROUND(AVG(position), 1) as avg_position
                      FROM product_clicks
                      WHERE created_at > DATE_SUB(NOW(), INTERVAL ? DAY)
                      GROUP BY source_page
                      ORDER BY clicks DESC";
        $stmt = $pdo->prepare($sql_source);
        $stmt->execute([$days]);
        $by_source = $stmt->fetchAll(PDO::FETCH_ASSOC);
        
        // Clicks by Position Range
        $sql_position = "SELECT 
                            CASE 
                                WHEN position BETWEEN 1 AND 3 THEN 'Position 1-3'
                                WHEN position BETWEEN 4 AND 6 THEN 'Position 4-6'
                                WHEN position BETWEEN 7 AND 9 THEN 'Position 7-9'
                                WHEN position BETWEEN 10 AND 12 THEN 'Position 10-12'
                                ELSE 'Position 13+'
                            END as position_range,
                            COUNT(*) as clicks
                        FROM product_clicks
                        WHERE position IS NOT NULL
                        AND created_at > DATE_SUB(NOW(), INTERVAL ? DAY)
                        GROUP BY position_range
                        ORDER BY MIN(position)";
        $stmt2 = $pdo->prepare($sql_position);
        $stmt2->execute([$days]);
        $by_position = $stmt2->fetchAll(PDO::FETCH_ASSOC);
        
        echo json_encode([
            'success' => true,
            'data' => [
                'by_source' => $by_source,
                'by_position' => $by_position
            ]
        ]);
        exit();
    }
    
    // ==========================================
    //  UX BEHAVIOR TAB
    // ==========================================
    if ($action == 'ux_behavior') {
        // Click Element Analysis
        $sql_element = "SELECT 
                           JSON_UNQUOTE(JSON_EXTRACT(context, '$.click_element')) as click_element,
                           COUNT(*) as clicks,
                           ROUND(AVG(JSON_EXTRACT(context, '$.time_on_page')), 1) as avg_time_on_page,
                           ROUND(AVG(JSON_EXTRACT(context, '$.scroll_depth')), 1) as avg_scroll_depth
                       FROM product_clicks
                       WHERE context IS NOT NULL
                       AND JSON_EXTRACT(context, '$.click_element') IS NOT NULL
                       AND created_at > DATE_SUB(NOW(), INTERVAL ? DAY)
                       GROUP BY click_element
                       ORDER BY clicks DESC";
        $stmt = $pdo->prepare($sql_element);
        $stmt->execute([$days]);
        $by_element = $stmt->fetchAll(PDO::FETCH_ASSOC);
        
        // Mobile vs Desktop
        $sql_device = "SELECT 
                          CASE 
                              WHEN JSON_EXTRACT(context, '$.is_mobile') = true THEN 'Mobile'
                              ELSE 'Desktop'
                          END as device,
                          COUNT(*) as clicks,
                          ROUND(AVG(JSON_EXTRACT(context, '$.time_on_page')), 1) as avg_time_on_page,
                          ROUND(AVG(JSON_EXTRACT(context, '$.scroll_depth')), 1) as avg_scroll_depth
                      FROM product_clicks
                      WHERE context IS NOT NULL
                      AND JSON_EXTRACT(context, '$.is_mobile') IS NOT NULL
                      AND created_at > DATE_SUB(NOW(), INTERVAL ? DAY)
                      GROUP BY device
                      ORDER BY clicks DESC";
        $stmt2 = $pdo->prepare($sql_device);
        $stmt2->execute([$days]);
        $by_device = $stmt2->fetchAll(PDO::FETCH_ASSOC);
        
        echo json_encode([
            'success' => true,
            'data' => [
                'by_element' => $by_element,
                'by_device' => $by_device
            ]
        ]);
        exit();
    }
    
    // ==========================================
    //  AI QUOTA CHECK
    // ==========================================
    if ($action == 'ai_quota') {
        // Count AI calls today
        $stmt = $pdo->prepare("SELECT COUNT(*) FROM analytics_ai_logs WHERE DATE(created_at) = CURDATE()");
        $stmt->execute();
        $used_today = $stmt->fetchColumn();
        
        // Free quota limit
        $daily_limit = 1500; // Gemini 2.0 Flash free tier
        
        echo json_encode([
            'success' => true,
            'quota' => [
                'used' => (int)$used_today,
                'limit' => $daily_limit,
                'remaining' => max(0, $daily_limit - $used_today),
                'percent_used' => round(($used_today / $daily_limit) * 100, 1)
            ]
        ]);
        exit();
    }
    
    // ==========================================
    //  EXPORT CSV
    // ==========================================
    if ($action == 'export_csv') {
        $type = $_REQUEST['type'] ?? 'overview';
        
        header('Content-Type: text/csv; charset=utf-8');
        header('Content-Disposition: attachment; filename="analytics_' . $type . '_' . date('Y-m-d') . '.csv"');
        
        $output = fopen('php://output', 'w');
        fprintf($output, chr(0xEF) . chr(0xBB) . chr(0xBF)); // UTF-8 BOM
        
        if ($type == 'products') {
            fputcsv($output, ['Product ID', 'Name', 'Price', 'Category', 'Brand', 'Views', 'Clicks', 'CTR %']);
            
            $sql = "SELECT 
                        p.id, p.name, p.price,
                        c.name_th as category, b.name as brand,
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
                    ORDER BY views DESC";
            
            $stmt = $pdo->prepare($sql);
            $stmt->execute([$days]);
            
            while ($row = $stmt->fetch(PDO::FETCH_NUM)) {
                fputcsv($output, $row);
            }
        } elseif ($type == 'searches') {
            fputcsv($output, ['Query', 'Search Count', 'Avg Results', 'Last Search']);
            
            $sql = "SELECT query, COUNT(*) as count, AVG(result_count) as avg, MAX(created_at) as last
                    FROM search_logs
                    WHERE created_at > DATE_SUB(NOW(), INTERVAL ? DAY)
                    GROUP BY query
                    ORDER BY count DESC";
            
            $stmt = $pdo->prepare($sql);
            $stmt->execute([$days]);
            
            while ($row = $stmt->fetch(PDO::FETCH_NUM)) {
                fputcsv($output, $row);
            }
        }
        
        fclose($output);
        exit();
    }

} catch (Exception $e) {
    echo json_encode(['success' => false, 'message' => $e->getMessage()]);
}
