<?php
// GP.Parts Admin - models/api.php
session_start();
require_once '../../../config/database.php';
require_once '../../includes/functions.php';

header('Content-Type: application/json');
$action = $_GET['action'] ?? '';
// Switch Case for Actions
