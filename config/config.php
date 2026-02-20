<?php
// config/config.php

// 1. ตั้งค่า Database Connection
define('DB_HOST', 'localhost');
define('DB_USER', 'bigzdemo_gp'); 
define('DB_PASS', '1gq6X2kh%TyOisp@');    
define('DB_NAME', 'bigzdemo_gp');
define('DB_CHARSET', 'utf8mb4');


define('BASE_URL', 'https://bigzdemo18.live'); 


define('SITE_URL', BASE_URL); 
define('ADMIN_URL', BASE_URL . '/admin');


define('ROOT_PATH', dirname(__DIR__)); 
define('UPLOAD_PATH', ROOT_PATH . '/assets/uploads');

// 4. Error Reporting
ini_set('display_errors', 1);
ini_set('display_startup_errors', 1);
error_reporting(E_ALL);

// 5. Timezone
date_default_timezone_set('Asia/Bangkok');
?>