<?php
/**
 * Asynchronous Razorpay Webhook Endpoint
 * Listens for background events from Razorpay (e.g. payment.captured, order.paid).
 * Verifies webhook HMAC signature to prevent spoofing.
 */

header('Content-Type: application/json');

require_once __DIR__ . '/db.php';
require_once __DIR__ . '/room_helpers.php';
require_once __DIR__ . '/razorpay_helper.php';

// Fetch raw request body & header signature
$rawPayload = file_get_contents('php://input');
$headerSignature = $_SERVER['HTTP_X_RAZORPAY_SIGNATURE'] ?? '';

if (empty($rawPayload) || empty($headerSignature)) {
    http_response_code(400);
    echo json_encode(['status' => 'error', 'message' => 'Missing payload or signature header']);
    exit;
}

// Verify webhook cryptographic signature
$isValidWebhook = verify_razorpay_webhook_signature($rawPayload, $headerSignature, RAZORPAY_WEBHOOK_SECRET);

if (!$isValidWebhook) {
    http_response_code(400);
    echo json_encode(['status' => 'error', 'message' => 'Invalid webhook signature']);
    exit;
}

$eventData = json_decode($rawPayload, true);
$event = $eventData['event'] ?? '';

// Handle payment.captured event
if ($event === 'payment.captured' || $event === 'order.paid') {
    $paymentEntity = $eventData['payload']['payment']['entity'] ?? [];
    $orderId   = $paymentEntity['order_id'] ?? ($eventData['payload']['order']['entity']['id'] ?? '');
    $paymentId = $paymentEntity['id'] ?? '';
    
    if (!empty($orderId)) {
        try {
            // Find pending booking with this razorpay_order_id
            $stmt = $pdo->prepare("SELECT id, payment_status FROM bookings WHERE razorpay_order_id = ?");
            $stmt->execute([$orderId]);
            $booking = $stmt->fetch(PDO::FETCH_ASSOC);

            if ($booking && $booking['payment_status'] !== 'paid') {
                $upd = $pdo->prepare("UPDATE bookings SET payment_status = 'paid', razorpay_payment_id = ? WHERE id = ?");
                $upd->execute([$paymentId, $booking['id']]);
            }
        } catch (PDOException $e) {
            http_response_code(500);
            echo json_encode(['status' => 'error', 'message' => $e->getMessage()]);
            exit;
        }
    }
}

// Acknowledge Razorpay with 200 OK
http_response_code(200);
echo json_encode(['status' => 'success', 'event_processed' => $event]);
