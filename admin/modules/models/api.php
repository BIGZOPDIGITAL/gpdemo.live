<?php
// GP.Parts Admin - models/api.php
session_start();
require_once '../../../config/database.php';
require_once '../../includes/functions.php';
require_once '../../includes/security.php';

set_json_headers();

if (!isset($_SESSION['admin_logged_in'])) { 
    echo json_encode(['success' => false, 'message' => 'Unauthorized']); 
    exit(); 
}

// Security: Rate Limiting (60 requests/min)
rate_limit($pdo, 'models_api');

// Security: CSRF Check for write operations
csrf_check();

$action = $_GET['action'] ?? '';
// Switch Case for Actions
