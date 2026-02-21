<?php
session_start();
require_once '../../../config/database.php';
require_once '../../includes/functions.php';
require_once '../../includes/security.php';

set_json_headers();

if (!isset($_SESSION['admin_logged_in'])) { 
    echo json_encode(['success' => false, 'message' => 'Unauthorized']);
    exit(); 
}

rate_limit($pdo, 'warehouse_api');
csrf_check();

$action = $_POST['action'] ?? $_GET['action'] ?? '';

// CREATE
if ($action === 'create') {
    $zone = trim($_POST['zone'] ?? '');
    $shelf = trim($_POST['shelf'] ?? '');
    $bin = trim($_POST['bin'] ?? '');
    $status = $_POST['status'] ?? 'empty';
    $notes = trim($_POST['notes'] ?? '');
    
    if (empty($zone) || empty($shelf) || empty($bin)) {
        echo json_encode(['success' => false, 'message' => 'Please fill all required fields']);
        exit;
    }
    
    // Check duplicate
    $check = $pdo->prepare("SELECT id FROM warehouse_locations WHERE zone = ? AND shelf = ? AND bin = ?");
    $check->execute([$zone, $shelf, $bin]);
    if ($check->fetch()) {
        echo json_encode(['success' => false, 'message' => 'Location already exists']);
        exit;
    }
    
    $stmt = $pdo->prepare("INSERT INTO warehouse_locations (zone, shelf, bin, status, notes) VALUES (?, ?, ?, ?, ?)");
    $stmt->execute([$zone, $shelf, $bin, $status, $notes]);
    $newId = $pdo->lastInsertId();
    
    echo json_encode(['success' => true, 'id' => $newId, 'message' => 'Location added successfully']);
    exit;
}

// UPDATE
if ($action === 'update') {
    $id = (int)($_POST['id'] ?? 0);
    $zone = trim($_POST['zone'] ?? '');
    $shelf = trim($_POST['shelf'] ?? '');
    $bin = trim($_POST['bin'] ?? '');
    $status = $_POST['status'] ?? 'empty';
    $notes = trim($_POST['notes'] ?? '');
    
    if ($id <= 0 || empty($zone) || empty($shelf) || empty($bin)) {
        echo json_encode(['success' => false, 'message' => 'Invalid data']);
        exit;
    }
    
    // Check duplicate (exclude self)
    $check = $pdo->prepare("SELECT id FROM warehouse_locations WHERE zone = ? AND shelf = ? AND bin = ? AND id != ?");
    $check->execute([$zone, $shelf, $bin, $id]);
    if ($check->fetch()) {
        echo json_encode(['success' => false, 'message' => 'Location already exists']);
        exit;
    }
    
    $stmt = $pdo->prepare("UPDATE warehouse_locations SET zone = ?, shelf = ?, bin = ?, status = ?, notes = ? WHERE id = ?");
    $stmt->execute([$zone, $shelf, $bin, $status, $notes, $id]);
    
    echo json_encode(['success' => true, 'message' => 'Updated successfully']);
    exit;
}

// DELETE
if ($action === 'delete') {
    $id = (int)($_POST['id'] ?? 0);
    
    if ($id <= 0) {
        echo json_encode(['success' => false, 'message' => 'Invalid ID']);
        exit;
    }
    
    $stmt = $pdo->prepare("DELETE FROM warehouse_locations WHERE id = ?");
    $stmt->execute([$id]);
    
    echo json_encode(['success' => true, 'status' => 'success', 'message' => 'Deleted']);
    exit;
}

// BULK UPDATE STATUS
if ($action === 'bulk_status') {
    $ids = json_decode($_POST['ids'] ?? '[]', true);
    $status = $_POST['status'] ?? '';
    
    if (empty($ids) || !is_array($ids)) {
        echo json_encode(['success' => false, 'message' => 'No items selected']);
        exit;
    }
    
    $validStatuses = ['empty', 'occupied', 'full', 'disabled'];
    if (!in_array($status, $validStatuses)) {
        echo json_encode(['success' => false, 'message' => 'Invalid status']);
        exit;
    }
    
    $placeholders = implode(',', array_fill(0, count($ids), '?'));
    $stmt = $pdo->prepare("UPDATE warehouse_locations SET status = ? WHERE id IN ($placeholders)");
    $params = array_merge([$status], $ids);
    $stmt->execute($params);
    
    echo json_encode(['success' => true, 'message' => 'Updated ' . count($ids) . ' items']);
    exit;
}

// BULK DELETE
if ($action === 'bulk_delete') {
    $ids = json_decode($_POST['ids'] ?? '[]', true);
    
    if (empty($ids) || !is_array($ids)) {
        echo json_encode(['success' => false, 'message' => 'No items selected']);
        exit;
    }
    
    $placeholders = implode(',', array_fill(0, count($ids), '?'));
    $stmt = $pdo->prepare("DELETE FROM warehouse_locations WHERE id IN ($placeholders)");
    $stmt->execute($ids);
    
    echo json_encode(['success' => true, 'message' => 'Deleted ' . count($ids) . ' items']);
    exit;
}

// FETCH (for AJAX)
if ($action === 'fetch') {
    $search = $_GET['search'] ?? '';
    $status = $_GET['status'] ?? '';
    $page = max(1, (int)($_GET['page'] ?? 1));
    $limit = 50;
    $offset = ($page - 1) * $limit;
    
    $where = "1=1";
    $params = [];
    
    if (!empty($search)) {
        $where .= " AND (zone LIKE ? OR shelf LIKE ? OR bin LIKE ?)";
        $params[] = "%$search%";
        $params[] = "%$search%";
        $params[] = "%$search%";
    }
    
    if (!empty($status)) {
        $where .= " AND status = ?";
        $params[] = $status;
    }
    
    // Count
    $countStmt = $pdo->prepare("SELECT COUNT(*) FROM warehouse_locations WHERE $where");
    $countStmt->execute($params);
    $total = $countStmt->fetchColumn();
    
    // Data
    $sql = "SELECT * FROM warehouse_locations WHERE $where ORDER BY zone ASC, shelf ASC, bin ASC LIMIT $limit OFFSET $offset";
    $stmt = $pdo->prepare($sql);
    $stmt->execute($params);
    $locations = $stmt->fetchAll(PDO::FETCH_ASSOC);
    
    echo json_encode([
        'success' => true,
        'data' => $locations,
        'total' => $total,
        'page' => $page,
        'pages' => ceil($total / $limit)
    ]);
    exit;
}

// STATS
if ($action === 'stats') {
    $stats = [
        'total' => $pdo->query("SELECT COUNT(*) FROM warehouse_locations")->fetchColumn(),
        'empty' => $pdo->query("SELECT COUNT(*) FROM warehouse_locations WHERE status = 'empty'")->fetchColumn(),
        'occupied' => $pdo->query("SELECT COUNT(*) FROM warehouse_locations WHERE status = 'occupied'")->fetchColumn(),
        'full' => $pdo->query("SELECT COUNT(*) FROM warehouse_locations WHERE status = 'full'")->fetchColumn(),
        'disabled' => $pdo->query("SELECT COUNT(*) FROM warehouse_locations WHERE status = 'disabled'")->fetchColumn(),
    ];
    
    echo json_encode(['success' => true, 'stats' => $stats]);
    exit;
}

echo json_encode(['success' => false, 'message' => 'Invalid action']);
