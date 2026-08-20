<?php
/**
 * Razorpay Helper Utilities for Oaks Residency
 * Handles Razorpay Order Creation, HMAC Signature Verification, and Webhook Validation.
 */

require_once __DIR__ . '/config.php';

/**
 * Creates an order directly via the Razorpay Orders API.
 *
 * @param int $amountInPaise Amount in paise (e.g. ₹2625.00 -> 262500)
 * @param string $receiptId Unique receipt/booking reference ID
 * @param string $keyId Razorpay Key ID
 * @param string $keySecret Razorpay Key Secret
 * @param string $currency Currency code (default: 'INR')
 * @return array Array with ['success' => bool, 'order_id' => string|null, 'error' => string|null]
 */
function create_razorpay_order($amountInPaise, $receiptId, $keyId = RAZORPAY_KEY_ID, $keySecret = RAZORPAY_KEY_SECRET, $currency = RAZORPAY_CURRENCY)
{
    // If using sample test keys or keys not configured, return simulated order ID for testing
    if (empty($keyId) || $keyId === 'rzp_test_samplekey123' || empty($keySecret) || $keySecret === 'sample_secret_key_12345') {
        return [
            'success' => true,
            'simulated' => true,
            'order_id' => 'order_simulated_' . bin2hex(random_bytes(6)),
            'amount' => $amountInPaise,
            'currency' => $currency
        ];
    }

    $url = 'https://api.razorpay.com/v1/orders';
    $data = [
        'amount' => (int) $amountInPaise,
        'currency' => $currency,
        'receipt' => (string) $receiptId,
        'payment_capture' => 1 // Automatic capture
    ];

    $ch = curl_init($url);
    curl_setopt_array($ch, [
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_POST => true,
        CURLOPT_POSTFIELDS => json_encode($data),
        CURLOPT_USERPWD => $keyId . ':' . $keySecret,
        CURLOPT_HTTPHEADER => ['Content-Type: application/json'],
        CURLOPT_TIMEOUT => 15,
        CURLOPT_SSL_VERIFYPEER => false, // Bypass SSL cert check on local development (Windows)
        CURLOPT_SSL_VERIFYHOST => 0
    ]);

    $response = curl_exec($ch);
    $httpCode = curl_getinfo($ch, CURLINFO_HTTP_CODE);
    $curlError = curl_error($ch);
    if (PHP_VERSION_ID < 80500) {
        @curl_close($ch);
    }

    if ($curlError) {
        return ['success' => false, 'error' => 'cURL error: ' . $curlError];
    }


    $result = json_decode($response, true);
    if ($httpCode === 200 && isset($result['id'])) {
        return [
            'success' => true,
            'simulated' => false,
            'order_id' => $result['id'],
            'amount' => $result['amount'],
            'currency' => $result['currency']
        ];
    }

    $errorMsg = $result['error']['description'] ?? 'Razorpay API returned HTTP code ' . $httpCode;
    return ['success' => false, 'error' => $errorMsg];
}

/**
 * Verifies the Razorpay payment signature after client modal completion.
 * Formula: HMAC-SHA256(order_id + "|" + payment_id, key_secret)
 *
 * @param string $orderId Razorpay Order ID
 * @param string $paymentId Razorpay Payment ID
 * @param string $signature Razorpay Signature received from client
 * @param string $keySecret Razorpay Key Secret
 * @return bool True if signature is valid and authentic
 */
function verify_razorpay_signature($orderId, $paymentId, $signature, $keySecret = RAZORPAY_KEY_SECRET)
{
    if (empty($orderId) || empty($paymentId) || empty($signature)) {
        return false;
    }

    // Only allow simulation if real keys are NOT configured
    if (strpos($orderId, 'order_simulated_') === 0) {
        if (RAZORPAY_KEY_SECRET === 'sample_secret_key_12345' || empty(RAZORPAY_KEY_SECRET)) {
            return true;
        }
        return false; // Reject simulated order ID if real keys are active
    }

    $expectedSignature = hash_hmac('sha256', $orderId . '|' . $paymentId, $keySecret);
    return hash_equals($expectedSignature, $signature);
}


/**
 * Verifies Razorpay Webhook signature sent in HTTP headers.
 * Formula: HMAC-SHA256(raw_request_body, webhook_secret)
 *
 * @param string $rawPayload Raw HTTP request body
 * @param string $headerSignature Value of HTTP_X_RAZORPAY_SIGNATURE header
 * @param string $webhookSecret Configured Webhook Secret
 * @return bool True if webhook request is authentic
 */
function verify_razorpay_webhook_signature($rawPayload, $headerSignature, $webhookSecret = RAZORPAY_WEBHOOK_SECRET)
{
    if (empty($rawPayload) || empty($headerSignature) || empty($webhookSecret)) {
        return false;
    }

    $expectedSignature = hash_hmac('sha256', $rawPayload, $webhookSecret);
    return hash_equals($expectedSignature, $headerSignature);
}
