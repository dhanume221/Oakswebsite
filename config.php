<?php
// Central MySQL Database Configuration
// $db_config = [
//     'host' => 'server27.myowndns.info',
//     'dbname' => 'dhanushm_db',
//     'user' => 'dhanushm_db',
//     'pass' => 'Dhanush@121'
// ];

// $db_config = [
$db_config = [
    'host' => 'localhost',
    'dbname' => 'oaks_residency',
    'user' => 'root',
    'pass' => ''
];

// $db_config = [
//     'host' => 'localhost',
//     'dbname' => 'oaksresidency_webdb',
//     'user' => 'oaksresidency_dbusr',
//     'pass' => 'TPv783YmJTgk'
// ];

// App base URL (no trailing slash)
define('APP_URL', 'https://oaksresidency.com');

// Load Razorpay Payment Gateway Credentials
require_once __DIR__ . '/razorpay_keys.php';

// SMTP Mailer Configuration
// Configure your SMTP credentials below or in .env to send live emails to inbox.
// Gmail Example: Host 'smtp.gmail.com', Port 587, Secure 'tls', User 'your@gmail.com', Pass '16-char-app-password'
define('SMTP_HOST', getenv('SMTP_HOST') ?: '');
define('SMTP_PORT', getenv('SMTP_PORT') ? (int) getenv('SMTP_PORT') : 587);
define('SMTP_USER', getenv('SMTP_USER') ?: '');
define('SMTP_PASS', getenv('SMTP_PASS') ?: '');
define('SMTP_SECURE', getenv('SMTP_SECURE') ?: 'tls'); // 'tls' (port 587) or 'ssl' (port 465)
define('SMTP_FROM_EMAIL', getenv('SMTP_FROM_EMAIL') ?: 'oaksresidency@gmail.com');
define('SMTP_FROM_NAME', getenv('SMTP_FROM_NAME') ?: 'Oaks Residency');

