<?php
// config/config.php

// 1. ตั้งค่า Database Connection (คิวรี่หลัก)
define('DB_HOST', 'localhost');
define('DB_USER', 'bigzdemo_gplive');
define('DB_PASS', 's05I@sc%JgUosc6t');
define('DB_NAME', 'bigzdemo_gplive');
define('DB_CHARSET', 'utf8mb4');

// 2. ตั้งค่า AI Database (ใช้เมื่อยังไม่ได้ตั้งค่าใน Settings)
define('AI_DB_HOST', 'localhost');
define('AI_DB_NAME', 'bigzdemo_gpliveai');
define('AI_DB_USER', 'bigzdemo_gpliveai');
define('AI_DB_PASS', 'r7k&7P6b9');

define('BASE_URL', 'https://gpdemo.live'); 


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