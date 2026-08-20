<?php


// Helper to parse a local .env file if it exists
if (file_exists(__DIR__ . '/.env')) {
    $envLines = file(__DIR__ . '/.env', FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES);
    foreach ($envLines as $line) {
        $line = trim($line);
        if (empty($line) || strpos($line, '#') === 0)
            continue;
        if (strpos($line, '=') !== false) {
            list($name, $value) = explode('=', $line, 2);
            $name = trim($name);
            $value = trim(trim($value), '"\'');
            putenv("$name=$value");
            $_ENV[$name] = $value;
            $_SERVER[$name] = $value;
        }
    }
}

// 1. Your Razorpay Key ID (e.g. 'rzp_test_xxxxxxxxxxxx' or 'rzp_live_xxxxxxxxxxxx')
if (!defined('RAZORPAY_KEY_ID')) {
    define('RAZORPAY_KEY_ID', getenv('RAZORPAY_KEY_ID') ?: 'rzp_test_samplekey123');
}

// 2. Your Razorpay Key Secret (e.g. 'xxxxxxxxxxxxxxxxxxxxxxxx')
if (!defined('RAZORPAY_KEY_SECRET')) {
    define('RAZORPAY_KEY_SECRET', getenv('RAZORPAY_KEY_SECRET') ?: 'sample_secret_key_12345');
}

// 3. Your Razorpay Webhook Secret (configured in Razorpay Dashboard > Settings > Webhooks)
if (!defined('RAZORPAY_WEBHOOK_SECRET')) {
    define('RAZORPAY_WEBHOOK_SECRET', getenv('RAZORPAY_WEBHOOK_SECRET') ?: 'sample_webhook_secret');
}

// 4. Default Currency
if (!defined('RAZORPAY_CURRENCY')) {
    define('RAZORPAY_CURRENCY', getenv('RAZORPAY_CURRENCY') ?: 'INR');
}
