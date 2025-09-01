<?php
// Base url

define('BASE_URL', 'http://localhost/byp');

// if($_SERVER['HTTP_HOST'] === 'localhost') {
//     define('BASE_URL', 'http://' . $_SERVER['HTTP_HOST'] . '/byp');
// } else {
//     define('BASE_URL', 'https://' . $_SERVER['HTTP_HOST'] . '/byp');
// }

$base_url = BASE_URL; // just for legacy code; fix later

// MySQL settings
define('DB_HOST', 'localhost');
define('DB_NAME', 'byp');
define('DB_USER', 'root');
define('DB_PASS', 'root');

// SMTP settings
$smtp_host = 'smtp.example.com';
$smtp_user = 'your_smtp_username';
$smtp_pass = 'your_smtp_password';
$smtp_from = 'no-reply@yourdomain.com';
$smtp_from_name = 'Your App Name';

define('PAGE_TITLE', 'BYP');
$page_title = PAGE_TITLE;
