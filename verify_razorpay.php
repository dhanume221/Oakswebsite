<?php
/**
 * Server-Side Razorpay Payment Verification Endpoint
 * Receives payment payment_id, order_id, and signature from client checkout modal.
 * Recalculates HMAC SHA256 signature on server to verify authenticity before confirming booking.
 */

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

header('Content-Type: application/json');

require_once __DIR__ . '/db.php';
require_once __DIR__ . '/room_helpers.php';
require_once __DIR__ . '/razorpay_helper.php';
require_once __DIR__ . '/mail_helper.php';

// Ensure user is logged in
if (!isset($_SESSION['user'])) {
    http_response_code(401);
    echo json_encode(['success' => false, 'error' => 'User session expired. Please log in again.']);
    exit;
}

// Read JSON input or POST fields
$rawInput = file_get_contents('php://input');
$input = json_decode($rawInput, true) ?: $_POST;

$orderId   = trim($input['razorpay_order_id'] ?? '');
$paymentId = trim($input['razorpay_payment_id'] ?? '');
$signature = trim($input['razorpay_signature'] ?? '');

if (empty($orderId) || empty($paymentId)) {
    http_response_code(400);
    echo json_encode(['success' => false, 'error' => 'Missing Razorpay Order ID or Payment ID.']);
    exit;
}

// Check session booking
$booking = $_SESSION['booking'] ?? null;
$bookingIds = $booking['ids'] ?? ($booking['id'] ? [$booking['id']] : []);

if (empty($bookingIds)) {
    http_response_code(400);
    echo json_encode(['success' => false, 'error' => 'No active booking session found.']);
    exit;
}

// Perform Server-Side Cryptographic Signature Verification
$isValidSignature = verify_razorpay_signature($orderId, $paymentId, $signature, RAZORPAY_KEY_SECRET);

if (!$isValidSignature) {
    // Record payment failure in database
    try {
        $inClause = implode(',', array_fill(0, count($bookingIds), '?'));
        $stmt = $pdo->prepare("UPDATE bookings SET payment_status = 'failed' WHERE id IN ($inClause)");
        $stmt->execute($bookingIds);
    } catch (PDOException $e) {
        // Log DB error if necessary
    }

    http_response_code(400);
    echo json_encode([
        'success' => false,
        'error' => 'Security Error: Payment signature verification failed. Possible payload tampering detected.'
    ]);
    exit;
}

// Signature is VALID! Proceed to update booking status to 'paid' and confirm inventory.
try {
    if (!empty($booking['isMulti']) && !empty($booking['rooms'])) {
        foreach ($booking['rooms'] as $idx => $r) {
            $bId = $bookingIds[$idx] ?? null;
            if ($bId) {
                $itemTotalWithTax = round(($r['total'] ?? 0) * 1.05, 2);
                $stmt = $pdo->prepare("
                    UPDATE bookings 
                    SET payment_status = 'paid', 
                        total_price = ?,
                        razorpay_order_id = ?, 
                        razorpay_payment_id = ?, 
                        razorpay_signature = ? 
                    WHERE id = ?
                ");
                $stmt->execute([$itemTotalWithTax, $orderId, $paymentId, $signature, $bId]);
            }
        }
    } else {
        $savedSubtotal = $booking['totalPrice'] ?? 0;
        $savedGrandTotal = round($savedSubtotal * 1.05, 2);
        $inClause = implode(',', array_fill(0, count($bookingIds), '?'));
        $params = array_merge([$savedGrandTotal, $orderId, $paymentId, $signature], $bookingIds);
        
        $stmt = $pdo->prepare("
            UPDATE bookings 
            SET payment_status = 'paid', 
                total_price = ?,
                razorpay_order_id = ?, 
                razorpay_payment_id = ?, 
                razorpay_signature = ? 
            WHERE id IN ($inClause)
        ");
        $stmt->execute($params);
    }

    // Confirm room inventory from status 2 (processing) -> 0 (occupied)
    $lockSessionId = $booking['lock_session_id'] ?? null;
    if ($lockSessionId && !empty($bookingIds[0])) {
        confirm_rooms($pdo, $lockSessionId, (int) $bookingIds[0]);
    }

    // Send Booking Confirmation Email
    foreach ($bookingIds as $bId) {
        send_booking_confirmation_email($pdo, (int) $bId);
    }

    // Clear booking session
    unset($_SESSION['booking']);

    echo json_encode([
        'success' => true,
        'message' => 'Payment verified successfully! Booking confirmed.',
        'payment_id' => $paymentId,
        'order_id' => $orderId
    ]);

} catch (PDOException $e) {
    http_response_code(500);
    echo json_encode(['success' => false, 'error' => 'Database update error: ' . $e->getMessage()]);
}
