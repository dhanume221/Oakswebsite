<?php
if (session_status() === PHP_SESSION_NONE)
  session_start();
require_once __DIR__ . '/db.php';
require_once __DIR__ . '/room_helpers.php';
require_once __DIR__ . '/razorpay_helper.php';
require_once __DIR__ . '/mail_helper.php';

// Release any expired payment locks first
release_expired_locks($pdo);


// Fetch current room pricing from database
try {
  $stmt = $pdo->query("SELECT room_name, price_single, price_double, price_triple, max_adults, max_children FROM rooms");
  $dbRooms = [];
  while ($row = $stmt->fetch(PDO::FETCH_ASSOC)) {
    $dbRooms[$row['room_name']] = [
      'price' => (float) ($row['price_single'] ?? $row['price_double'] ?? $row['price_triple'] ?? 0),
      'max_adults' => (int) ($row['max_adults'] ?? 2),
      'max_children' => (int) ($row['max_children'] ?? 1),
    ];
  }
} catch (PDOException $e) {
  $dbRooms = [
    'Standard' => ['price' => 2500.00, 'max_adults' => 2, 'max_children' => 1],
    'Junior Suite' => ['price' => 2800.00, 'max_adults' => 2, 'max_children' => 1],
    'Premium Triple' => ['price' => 3000.00, 'max_adults' => 3, 'max_children' => 0],
    'Executive Suite' => ['price' => 3500.00, 'max_adults' => 2, 'max_children' => 1],
  ];
}

function calculate_nights($start, $end)
{
  $s = date_create($start);
  $e = date_create($end);
  if (!$s || !$e)
    return 1;
  $diff = date_diff($s, $e);
  $n = (int) $diff->format('%a');
  return $n > 0 ? $n : 1;
}

// Function to calculate room rate per night
function get_room_rate($room, $guests)
{
  return $room['price'] ?? 0;
}

// Enforce login check for checkout
if (!isset($_SESSION['user'])) {
  header('Location: login.php?redirect=checkout.php');
  exit;
}

// Check if user is retrying a specific pending booking or multi-room group from profile/history
$retryId = (int) ($_GET['retry_booking_id'] ?? $_GET['booking_id'] ?? 0);
$retryGroupRef = trim($_GET['retry_group_ref'] ?? '');
$retryExpiredError = null;

if (($retryId > 0 || !empty($retryGroupRef)) && isset($_SESSION['user'])) {
  release_expired_locks($pdo); // Clear expired holds first
  try {
    // 1. Find primary booking
    if ($retryId > 0) {
      $stmt = $pdo->prepare("
        SELECT *, (900 - TIMESTAMPDIFF(SECOND, created_at, NOW())) AS remaining_sec 
        FROM bookings 
        WHERE id = ? 
          AND user_id = ? 
          AND payment_status = 'pending'
      ");
      $stmt->execute([$retryId, $_SESSION['user']['id']]);
    } else {
      $stmt = $pdo->prepare("
        SELECT *, (900 - TIMESTAMPDIFF(SECOND, created_at, NOW())) AS remaining_sec 
        FROM bookings 
        WHERE group_reference = ? 
          AND user_id = ? 
          AND payment_status = 'pending'
        ORDER BY id ASC LIMIT 1
      ");
      $stmt->execute([$retryGroupRef, $_SESSION['user']['id']]);
    }
    $bkRow = $stmt->fetch(PDO::FETCH_ASSOC);

    if ($bkRow) {
      $groupRef = $bkRow['group_reference'] ?? $bkRow['booking_reference'] ?? format_booking_ref($bkRow['id']);

      // Check if there are multiple pending bookings in this group
      $groupStmt = $pdo->prepare("
        SELECT *, (900 - TIMESTAMPDIFF(SECOND, created_at, NOW())) AS remaining_sec 
        FROM bookings 
        WHERE group_reference = ? 
          AND user_id = ? 
          AND payment_status = 'pending'
        ORDER BY id ASC
      ");
      $groupStmt->execute([$groupRef, $_SESSION['user']['id']]);
      $allPendingGroupRows = $groupStmt->fetchAll(PDO::FETCH_ASSOC);

      // If multiple pending rooms exist in this group, load all of them together
      if (count($allPendingGroupRows) > 1) {
        $sessionId = session_id();
        $processedRooms = [];
        $insertedIds = [];
        $totalGrandPrice = 0.0;
        $totalGuests = 0;
        $allLockedInventoryIds = [];
        $minRemainingSec = 900;

        foreach ($allPendingGroupRows as $gRow) {
          $rRemaining = (int) ($gRow['remaining_sec'] ?? 0);
          if ($rRemaining > 0) {
            $minRemainingSec = min($minRemainingSec, $rRemaining);
            $rNights = calculate_nights($gRow['check_in'], $gRow['check_out']);
            $rRoom = $dbRooms[$gRow['room_type']] ?? ['price' => 2500.00, 'max_adults' => 2, 'max_children' => 1];
            $rate = $rRoom['price'];
            $itemTotal = (float) $gRow['total_price'];
            if ($itemTotal <= 0) $itemTotal = $rate * $rNights;

            $lockedIds = lock_rooms($pdo, $gRow['room_type'], 1, $sessionId, $gRow['check_in'], $gRow['check_out'], $_SESSION['user']['id'], $allLockedInventoryIds);
            $allLockedInventoryIds = array_merge($allLockedInventoryIds, $lockedIds);

            $totalGrandPrice += $itemTotal;
            $totalGuests += (int) $gRow['guests'];
            $insertedIds[] = (int) $gRow['id'];

            $processedRooms[] = [
              'roomType' => $gRow['room_type'],
              'checkIn' => $gRow['check_in'],
              'checkOut' => $gRow['check_out'],
              'nights' => $rNights,
              'guests' => (int) $gRow['guests'],
              'rate' => $rate,
              'total' => $itemTotal
            ];
          }
        }

        if (!empty($processedRooms)) {
          $checkIns = array_column($processedRooms, 'checkIn');
          $checkOuts = array_column($processedRooms, 'checkOut');

          $booking = [
            'isMulti' => true,
            'user_id' => (int) $_SESSION['user']['id'],
            'name' => $bkRow['name'],
            'email' => $bkRow['email'],
            'checkIn' => min($checkIns),
            'checkOut' => max($checkOuts),
            'rooms' => $processedRooms,
            'guests' => $totalGuests,
            'totalPrice' => $totalGrandPrice,
            'ids' => $insertedIds,
            'id' => $insertedIds[0],
            'reference' => $groupRef,
            'group_reference' => $groupRef,
            'lock_session_id' => $sessionId,
            'created_at' => $bkRow['created_at'],
            'remaining_seconds' => $minRemainingSec
          ];
          $_SESSION['booking'] = $booking;
        } else {
          $retryExpiredError = "The 15-minute payment window for this group reservation has expired.";
        }

      } else {
        // Single pending booking in group or individual retry
        $remainingSec = (int) ($bkRow['remaining_sec'] ?? 0);
        if ($remainingSec > 0) {
          $rNights = calculate_nights($bkRow['check_in'], $bkRow['check_out']);
          $sessionId = session_id();
          $lockedIds = lock_rooms($pdo, $bkRow['room_type'], 1, $sessionId, $bkRow['check_in'], $bkRow['check_out'], $_SESSION['user']['id']);

          $booking = [
            'id' => (int) $bkRow['id'],
            'ids' => [(int) $bkRow['id']],
            'user_id' => (int) $bkRow['user_id'],
            'name' => $bkRow['name'],
            'email' => $bkRow['email'],
            'roomType' => $bkRow['room_type'],
            'checkIn' => $bkRow['check_in'],
            'checkOut' => $bkRow['check_out'],
            'guests' => (int) $bkRow['guests'],
            'totalPrice' => (float) $bkRow['total_price'],
            'reference' => $bkRow['booking_reference'] ?? format_booking_ref($bkRow['id']),
            'group_reference' => $bkRow['group_reference'] ?? null,
            'created_at' => $bkRow['created_at'],
            'remaining_seconds' => $remainingSec,
            'lock_session_id' => $sessionId,
            'isMulti' => false
          ];

          $_SESSION['booking'] = $booking;
        } else {
          $pdo->prepare("UPDATE bookings SET payment_status = 'cancelled' WHERE id = ?")->execute([$bkRow['id']]);
          $retryExpiredError = "The 15-minute payment window for reservation " . format_booking_ref($bkRow['id']) . " has expired.";
        }
      }
    } else {
      $retryExpiredError = "Reservation is no longer pending or has expired.";
    }
  } catch (PDOException $e) {
    // Fall back to session
  }
}

$booking = $_SESSION['booking'] ?? null;

// Only allow creating a new booking from query params if no session booking exists and room param is explicitly provided
if (!$booking && empty($retryExpiredError) && !empty($_GET['room'])) {
  $booking = [
    'user_id' => $_SESSION['user']['id'],
    'roomType' => $_GET['room'] ?? 'Standard',
    'checkIn' => $_GET['checkIn'] ?? date('Y-m-d'),
    'checkOut' => $_GET['checkOut'] ?? date('Y-m-d', strtotime('+1 day')),
    'guests' => (int) ($_GET['guests'] ?? 1),
    'name' => $_GET['name'] ?? $_SESSION['user']['name'],
    'email' => $_GET['email'] ?? $_SESSION['user']['email'],
  ];

  $nights = calculate_nights($booking['checkIn'], $booking['checkOut']);
  $room = $dbRooms[$booking['roomType']] ?? ['price' => 2500.00, 'max_adults' => 2, 'max_children' => 1];
  $rate = get_room_rate($room, $booking['guests']);
  $totalPrice = $rate * $nights;
  $booking['totalPrice'] = $totalPrice;

  // Insert a pending booking for this direct GET entry
  try {
    $stmt = $pdo->prepare("
          INSERT INTO bookings (user_id, name, email, check_in, check_out, room_type, guests, total_price, payment_status)
          VALUES (?, ?, ?, ?, ?, ?, ?, ?, 'pending')
      ");
    $stmt->execute([
      $_SESSION['user']['id'],
      $booking['name'],
      $booking['email'],
      $booking['checkIn'],
      $booking['checkOut'],
      $booking['roomType'],
      $booking['guests'],
      $totalPrice
    ]);
    $newId = $pdo->lastInsertId();
    $refStr = format_booking_ref($newId);
    $pdo->prepare("UPDATE bookings SET booking_reference = ?, group_reference = ? WHERE id = ?")->execute([$refStr, $refStr, $newId]);
    $booking['id'] = (int) $newId;
    $booking['reference'] = $refStr;
    $booking['group_reference'] = $refStr;
    $booking['ids'] = [(int) $newId];
    $_SESSION['booking'] = $booking;
  } catch (PDOException $e) {
    $booking['id'] = null;
  }
}

// Check if redirected after successful Razorpay payment verification
$paymentSuccess = (isset($_GET['success']) && $_GET['success'] === '1');

// Support fallback direct form post (simulated)
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['simulated_fallback'])) {
  $paymentSuccess = true;

  $lockSessionId = $booking['lock_session_id'] ?? null;

  $bookingIds = $booking['ids'] ?? ($booking['id'] ? [$booking['id']] : []);
  if (!empty($bookingIds)) {
    try {
      if (!empty($booking['isMulti']) && !empty($booking['rooms'])) {
        foreach ($booking['rooms'] as $idx => $r) {
          $bId = $bookingIds[$idx] ?? null;
          if ($bId) {
            $itemTotalWithTax = round(($r['total'] ?? 0) * 1.05, 2);
            $stmt = $pdo->prepare("UPDATE bookings SET payment_status = 'paid', total_price = ? WHERE id = ?");
            $stmt->execute([$itemTotalWithTax, $bId]);
          }
        }
      } else {
        $savedSubtotal = $booking['totalPrice'] ?? 0;
        $savedGrandTotal = round($savedSubtotal * 1.05, 2);
        $inClause = implode(',', array_fill(0, count($bookingIds), '?'));
        $stmt = $pdo->prepare("UPDATE bookings SET payment_status = 'paid', total_price = ? WHERE id IN ($inClause)");
        $stmt->execute(array_merge([$savedGrandTotal], $bookingIds));
      }
    } catch (PDOException $e) {
      // Continue even if database update fails
    }
  }

  if ($lockSessionId) {
    $primaryBookingId = $bookingIds[0] ?? null;
    if ($primaryBookingId) {
      confirm_rooms($pdo, $lockSessionId, (int) $primaryBookingId);
    }
  }

  // Send Booking Confirmation Email
  if (!empty($bookingIds)) {
    foreach ($bookingIds as $bId) {
      send_booking_confirmation_email($pdo, (int) $bId);
    }
  }

  unset($_SESSION['booking']);
}

// Validate that the payment lock is still active
$lockExpiredWarning = false;
$lockExpiresAt = null;
if (!$paymentSuccess && !empty($_SESSION['booking'])) {
  $lockSid = $_SESSION['booking']['lock_session_id'] ?? null;
  if ($lockSid) {
    $lockExpiry = get_lock_expiry($pdo, $lockSid);
    if ($lockExpiry === null) {
      $lockExpiredWarning = true;
    } else {
      $lockExpiresAt = $lockExpiry;
    }
  } elseif (!empty($_SESSION['booking']['created_at'])) {
    $cTime = strtotime($_SESSION['booking']['created_at']);
    $expTime = $cTime + 900;
    if (time() >= $expTime) {
      $lockExpiredWarning = true;
    } else {
      $lockExpiresAt = $expTime;
    }
  }
}

if (!empty($retryExpiredError)) {
  $lockExpiredWarning = true;
}

$nights = calculate_nights($booking['checkIn'] ?? date('Y-m-d'), $booking['checkOut'] ?? date('Y-m-d', strtotime('+1 day')));

if (!empty($booking['isMulti']) && !empty($booking['rooms'])) {
  $subtotalVal = 0;
  foreach ($booking['rooms'] as $r) {
    $subtotalVal += (float) ($r['total'] ?? 0);
  }
} else {
  $subtotalVal = (float) ($booking['totalPrice'] ?? 0);
  if (!$subtotalVal) {
    $room = $dbRooms[$booking['roomType'] ?? 'Standard'] ?? ['price' => 2500.00, 'max_adults' => 2, 'max_children' => 1];
    $rate = get_room_rate($room, intval($booking['guests'] ?? 1));
    $subtotalVal = $rate * $nights;
  }
}

if (!defined('TAX_RATE')) {
  define('TAX_RATE', 0.05); // 5% GST
}
$taxVal = round($subtotalVal * TAX_RATE, 2);
$totalPayVal = round($subtotalVal + $taxVal, 2);
$subtotal = '₹' . number_format($subtotalVal, 2);
$taxAmount = '₹' . number_format($taxVal, 2);
$totalPay = '₹' . number_format($totalPayVal, 2);

// Create Razorpay Order if booking session active & not paid yet
$razorpayOrderId = '';
$razorpayOrderError = '';
$razorpayAmountPaise = (int) round($totalPayVal * 100);
if (!$paymentSuccess && !empty($booking)) {
  $receiptId = !empty($booking['id']) ? format_booking_ref($booking['id']) : ('REC_' . time());
  $orderRes = create_razorpay_order($razorpayAmountPaise, $receiptId, RAZORPAY_KEY_ID, RAZORPAY_KEY_SECRET, RAZORPAY_CURRENCY);
  if (!empty($orderRes['success'])) {
    $razorpayOrderId = $orderRes['order_id'] ?? '';

    // Save order_id to booking records
    $bIds = $booking['ids'] ?? ($booking['id'] ? [$booking['id']] : []);
    if (!empty($bIds) && !empty($razorpayOrderId)) {
      try {
        $inClause = implode(',', array_fill(0, count($bIds), '?'));
        $params = array_merge([$razorpayOrderId], $bIds);
        $stmt = $pdo->prepare("UPDATE bookings SET razorpay_order_id = ? WHERE id IN ($inClause)");
        $stmt->execute($params);
      } catch (PDOException $e) {
      }
    }
  } else {
    $razorpayOrderError = $orderRes['error'] ?? 'Could not create Razorpay Order.';
  }
}

?>
<script>
  window.roomPricingMatrix = <?php echo json_encode($dbRooms); ?>;
</script>
<?php
// ── Checkout Page SEO & Schema ────────────────────────────────────
$pageTitle = 'Checkout | Confirm Your Booking – Oaks Residency';
$pageDescription = 'Complete your Oaks Residency booking securely. Review your room selection, stay details, and confirm payment for a seamless luxury hotel experience.';
$pageCanonical = 'https://www.oaksresidency.com/checkout.php';
$pageSchema = [
  '@context' => 'https://schema.org',
  '@type' => 'WebPage',
  '@id' => 'https://www.oaksresidency.com/checkout.php#webpage',
  'url' => 'https://www.oaksresidency.com/checkout.php',
  'name' => 'Checkout | Oaks Residency',
  'description' => 'Securely confirm and pay for your Oaks Residency luxury room booking.',
  'isPartOf' => ['@id' => 'https://www.oaksresidency.com/#website'],
  'breadcrumb' => [
    '@type' => 'BreadcrumbList',
    'itemListElement' => [
      ['@type' => 'ListItem', 'position' => 1, 'name' => 'Home', 'item' => 'https://www.oaksresidency.com/'],
      ['@type' => 'ListItem', 'position' => 2, 'name' => 'Book a Room', 'item' => 'https://www.oaksresidency.com/booking.php'],
      ['@type' => 'ListItem', 'position' => 3, 'name' => 'Checkout', 'item' => 'https://www.oaksresidency.com/checkout.php'],
    ],
  ],
];
// ─────────────────────────────────────────────────────────────────────
include __DIR__ . '/inc/header.php';
?>

<section class="page-hero page-hero-small">
  <div class="page-hero-bg"></div>
  <div class="page-hero-overlay"></div>
  <div class="page-hero-content reveal">
    <p class="hero-sub">SECURE PAYMENT</p>
    <h1>Checkout &amp; Confirm Your Stay</h1>
    <p>Enter your payment details securely to complete your booking with Oaks Residency.</p>
    <a href="#checkoutSection" class="btn-primary">Pay Now</a>
  </div>
</section>

<?php if ($lockExpiredWarning): ?>
  <div style="max-width:860px;margin:30px auto 0;padding:0 20px;">
    <div
      style="background:#fdf2f2;border-left:4px solid #e53e3e;padding:18px 22px;border-radius:12px;font-size:0.9rem;color:#9b1c1c;">
      ⏱️ <strong>Your 15-minute payment window has expired.</strong> The room hold has been released.
      Please <a href="booking.php" style="color:#9b1c1c;font-weight:700;text-decoration:underline;">go back to booking</a>
      and try again.
    </div>
  </div>
<?php elseif ($lockExpiresAt && !$paymentSuccess): ?>
  <div style="max-width:860px;margin:30px auto 0;padding:0 20px;">
    <div
      style="background:#fffbe3;border-left:4px solid var(--gold);padding:14px 20px;border-radius:12px;font-size:0.88rem;color:#744210;display:flex;align-items:center;gap:12px;">
      <span style="font-size:1.3rem;">⏳</span>
      <span>Your room is <strong>reserved for you</strong> for <strong id="paymentCountdown"
          style="font-variant-numeric:tabular-nums;">15:00</strong>. Complete payment before the timer expires.</span>
    </div>
  </div>
  <script>
    (function () {
      const expiresAt = <?php echo $lockExpiresAt; ?> * 1000;
      function tick() {
        const diff = Math.max(0, expiresAt - Date.now());
        const m = String(Math.floor(diff / 60000)).padStart(2, '0');
        const s = String(Math.floor((diff % 60000) / 1000)).padStart(2, '0');
        const el = document.getElementById('paymentCountdown');
        if (el) el.textContent = m + ':' + s;
        if (diff <= 0) {
          if (el) el.textContent = '00:00';
          setTimeout(() => { window.location.href = 'booking.php?expired=1'; }, 1500);
          return;
        }
        setTimeout(tick, 1000);
      }
      tick();
    })();
  </script>
<?php endif; ?>

<section class="checkout" id="checkoutSection">
  <div class="container checkout-flex">
    <div class="checkout-summary reveal-left">
      <p class="section-tag">Booking Summary</p>
      <h2>Your Reservation</h2>
      <div class="summary-card">
        <?php if (!empty($booking['isMulti']) && !empty($booking['rooms'])): ?>
          <div class="summary-row"><span>Total Rooms</span><strong><?php echo count($booking['rooms']); ?> Rooms</strong>
          </div>
          <div class="summary-row"><span>Total Guests</span><strong><?php echo htmlspecialchars($booking['guests']); ?>
              Guests</strong></div>
          <div class="summary-row">
            <span>Overall Dates</span><strong><?php echo htmlspecialchars($booking['checkIn'] ?? ''); ?> to <?php echo htmlspecialchars($booking['checkOut'] ?? ''); ?></strong>
          </div>
          <div style="margin-top: 14px; padding-top: 12px; border-top: 1px dashed rgba(0,0,0,0.15);">
            <strong style="display: block; margin-bottom: 8px; font-size: 0.9rem; color: var(--dark);">Room
              Breakdown:</strong>
            <?php foreach ($booking['rooms'] as $idx => $r): ?>
              <div style="display: flex; justify-content: space-between; align-items: flex-start; font-size: 0.85rem; padding: 6px 0; border-bottom: 1px dotted rgba(0,0,0,0.06); color: #444;">
                <div>
                  <strong style="color: var(--dark); display: block;">Room <?php echo ($idx + 1); ?>: <?php echo htmlspecialchars($r['roomType']); ?></strong>
                  <span style="font-size: 0.78rem; color: #64748b;">
                    📅 <?php echo htmlspecialchars($r['checkIn'] ?? $booking['checkIn']); ?> → <?php echo htmlspecialchars($r['checkOut'] ?? $booking['checkOut']); ?> (<?php echo ($r['nights'] ?? 1); ?> night<?php echo (($r['nights'] ?? 1) > 1 ? 's' : ''); ?>) • <?php echo ($r['guests'] ?? 1); ?> guest(s)
                  </span>
                </div>
                <span style="font-weight: 700; color: var(--gold); white-space: nowrap; margin-left: 10px;">₹<?php echo number_format($r['total'], 2); ?></span>
              </div>
            <?php endforeach; ?>
          </div>
          <!-- Tax Breakdown -->
          <div
            style="margin-top:14px;padding-top:12px;border-top:1px dashed rgba(0,0,0,0.15);display:flex;flex-direction:column;gap:6px;">
            <div class="summary-row"><span>Room Total</span><strong><?php echo $subtotal; ?></strong></div>
            <div class="summary-row" style="color:#b45309;">
              <span>GST (5%)</span><strong style="color:#b45309;"><?php echo $taxAmount; ?></strong>
            </div>
          </div>
          <div class="summary-row total" style="margin-top:10px;">
            <span>Total Payable</span><strong id="summaryTotal"><?php echo $totalPay; ?></strong>
          </div>
        <?php else: ?>
          <div class="summary-row"><span>Room</span><strong
              id="summaryRoom"><?php echo htmlspecialchars($booking['roomType'] ?? 'Standard'); ?></strong></div>
          <div class="summary-row"><span>Check-in</span><strong
              id="summaryCheckIn"><?php echo htmlspecialchars($booking['checkIn'] ?? ''); ?></strong></div>
          <div class="summary-row"><span>Check-out</span><strong
              id="summaryCheckOut"><?php echo htmlspecialchars($booking['checkOut'] ?? ''); ?></strong></div>
          <div class="summary-row"><span>Guests</span><strong
              id="summaryGuests"><?php echo htmlspecialchars($booking['guests'] ?? 1); ?> Guests</strong></div>
          <div class="summary-row"><span>Nights</span><strong><?php echo $nights; ?>
              Night<?php echo $nights > 1 ? 's' : ''; ?></strong></div>
          <!-- Tax Breakdown -->
          <div
            style="margin-top:14px;padding-top:12px;border-top:1px dashed rgba(0,0,0,0.15);display:flex;flex-direction:column;gap:6px;">
            <div class="summary-row"><span>Room Total</span><strong><?php echo $subtotal; ?></strong></div>
            <div class="summary-row" style="color:#b45309;">
              <span>GST (5%)</span><strong style="color:#b45309;"><?php echo $taxAmount; ?></strong>
            </div>
          </div>
          <div class="summary-row total" style="margin-top:10px;">
            <span>Total Payable</span><strong id="summaryTotal"><?php echo $totalPay; ?></strong>
          </div>
        <?php endif; ?>
      </div>

      <div
        style="margin-top: 24px; padding: 20px; background: #fff; border-radius: 18px; box-shadow: 0 10px 30px rgba(0,0,0,0.03); border: 1px solid rgba(0,0,0,0.04);">
        <h4 style="font-family: var(--font-heading); color: var(--dark); margin-bottom: 10px; font-size: 0.95rem;">
          Policies & Notes</h4>
        <ul
          style="list-style: none; display: flex; flex-direction: column; gap: 8px; font-size: 0.82rem; color: #555; padding: 0; margin: 0;">
          <li style="display: flex; gap: 8px; align-items: flex-start;"><span>•</span> <span>Room rate is exclusive of
              5% GST, which is added at checkout.</span></li>
          <li style="display: flex; gap: 8px; align-items: flex-start;"><span>•</span> <span>Children under 7 years will
              be served free.</span></li>
          <li style="display: flex; gap: 8px; align-items: flex-start;"><span>•</span> <span>Seven years or older will
              be considered as Adults.</span></li>
        </ul>
      </div>

      <p class="summary-note">We use industry-standard encryption for all payment details. Your booking is protected and
        confirmed instantly once payment succeeds.</p>
    </div>
    <?php if ($paymentSuccess): ?>
      <div class="checkout-success reveal-right"
        style="text-align:center;padding:40px;background:#fff;border-radius:24px;box-shadow:0 10px 30px rgba(0,0,0,0.05);">
        <div style="font-size:3.5rem;margin-bottom:16px;">🎉</div>
        <h2 style="font-family:var(--font-heading);color:var(--dark);margin-bottom:12px;">Payment Verified &amp;
          Confirmed!</h2>
        <p style="color:#555;font-size:0.95rem;max-width:480px;margin:0 auto 24px;">Your Oaks Residency room reservation
          has been successfully booked and paid for. A confirmation summary has been saved to your account.</p>
        <div style="display:flex;gap:12px;justify-content:center;">
          <a href="profile.php" class="btn-primary">View My Bookings</a>
          <a href="index.php" class="btn-primary" style="background:#222;color:#fff;">Return Home</a>
        </div>
      </div>
    <?php else: ?>
      <div class="checkout-form reveal-right" id="checkoutForm"
        style="background:#fff;padding:32px;border-radius:24px;box-shadow:0 15px 35px rgba(0,0,0,0.05);border:1px solid rgba(0,0,0,0.05);">
        <p class="section-tag" style="margin-bottom:6px;">Razorpay Gateway</p>
        <h2 style="font-family:var(--font-heading);color:var(--dark);margin-bottom:18px;">Pay &amp; Complete Booking</h2>

        <!-- Alert Container for Verification Status -->
        <div id="paymentAlert"
          style="display:none;padding:14px 18px;border-radius:12px;margin-bottom:18px;font-size:0.9rem;"></div>

        <div style="background:#f9fafb;padding:18px;border-radius:16px;border:1px solid #edf2f7;margin-bottom:24px;">
          <div style="display:flex;align-items:center;justify-content:space-between;margin-bottom:8px;">
            <span style="font-size:0.88rem;color:#666;">Guest Name:</span>
            <strong
              style="color:var(--dark);"><?php echo htmlspecialchars($booking['name'] ?? $_SESSION['user']['name']); ?></strong>
          </div>
          <div style="display:flex;align-items:center;justify-content:space-between;margin-bottom:8px;">
            <span style="font-size:0.88rem;color:#666;">Guest Email:</span>
            <strong
              style="color:var(--dark);"><?php echo htmlspecialchars($booking['email'] ?? $_SESSION['user']['email']); ?></strong>
          </div>
          <div style="display:flex;align-items:center;justify-content:space-between;">
            <span style="font-size:0.88rem;color:#666;">Total Payable (incl. 5% GST):</span>
            <strong style="font-size:1.15rem;color:var(--gold);"><?php echo $totalPay; ?></strong>
          </div>
        </div>

        <div style="display:flex;flex-direction:column;gap:12px;">
          <!-- Primary Razorpay Checkout Button -->
          <button id="rzp-button" type="button" class="btn-primary full"
            style="display:flex;align-items:center;justify-content:center;gap:10px;padding:16px;">
            <svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
              <rect x="1" y="4" width="22" height="16" rx="2" ry="2"></rect>
              <line x1="1" y1="10" x2="23" y2="10"></line>
            </svg>
            Pay <?php echo $totalPay; ?> via Razorpay
          </button>

          <!-- Standard Simulated Fallback Button for instant testing -->
          <form action="checkout.php" method="post" style="margin-top:6px;">
            <input type="hidden" name="simulated_fallback" value="1">
            <button type="submit"
              style="width:100%;background:transparent;border:1px dashed #ccc;padding:10px;border-radius:10px;color:#777;font-size:0.82rem;cursor:pointer;">
              ⚡ Or Simulate Test Payment Direct
            </button>
          </form>
        </div>

        <div
          style="margin-top:20px;text-align:center;display:flex;align-items:center;justify-content:center;gap:12px;color:#888;font-size:0.78rem;">
          <span>🔒 256-Bit SSL Encrypted</span>
          <span>•</span>
          <span>🛡️ Server Signature Verified</span>
        </div>
      </div>

      <!-- Razorpay JavaScript SDK -->
      <script src="https://checkout.razorpay.com/v1/checkout.js"></script>
      <script>
        document.getElementById('rzp-button').onclick = function (e) {
          e.preventDefault();
          const alertBox = document.getElementById('paymentAlert');
          alertBox.style.display = 'none';

          const razorpayKeyId = <?php echo json_encode(RAZORPAY_KEY_ID); ?>;
          const razorpayOrderId = <?php echo json_encode($razorpayOrderId); ?>;
          const razorpayOrderError = <?php echo json_encode($razorpayOrderError); ?>;

          // If order creation returned an API error
          if (razorpayOrderError) {
            alertBox.style.display = 'block';
            alertBox.style.background = '#fde8e8';
            alertBox.style.color = '#9b1c1c';
            alertBox.style.borderLeft = '4px solid #f05252';
            alertBox.innerHTML = '<strong>❌ Cannot open Razorpay Checkout:</strong> ' + razorpayOrderError;
            return;
          }

          // Only simulate if sample keys are present and no real key is set
          if (razorpayKeyId === 'rzp_test_samplekey123' || !razorpayKeyId) {
            const simulatedPayId = 'pay_sim_' + Math.random().toString(36).substring(2, 10);
            const simulatedSig = 'sig_sim_' + Math.random().toString(36).substring(2, 15);

            verifyPaymentOnServer(razorpayOrderId || 'order_simulated_test', simulatedPayId, simulatedSig);
            return;
          }

          if (!razorpayOrderId) {
            alertBox.style.display = 'block';
            alertBox.style.background = '#fde8e8';
            alertBox.style.color = '#9b1c1c';
            alertBox.style.borderLeft = '4px solid #f05252';
            alertBox.innerHTML = '<strong>❌ Order Error:</strong> Razorpay Order ID could not be generated.';
            return;
          }

          const options = {
            "key": razorpayKeyId,
            "amount": <?php echo json_encode($razorpayAmountPaise); ?>,
            "currency": <?php echo json_encode(RAZORPAY_CURRENCY); ?>,
            "name": "Oaks Residency",
            "description": "Room Booking Payment",
            "image": "logo.png",
            "order_id": razorpayOrderId,
            "handler": function (response) {
              // Server-Side Verification: Send receipt credentials to verify_razorpay.php
              verifyPaymentOnServer(
                response.razorpay_order_id,
                response.razorpay_payment_id,
                response.razorpay_signature
              );
            },
            "prefill": {
              "name": <?php echo json_encode($booking['name'] ?? $_SESSION['user']['name'] ?? ''); ?>,
              "email": <?php echo json_encode($booking['email'] ?? $_SESSION['user']['email'] ?? ''); ?>
            },
            "theme": { "color": "#c8a165" }
          };

          try {
            const rzp1 = new Razorpay(options);
            rzp1.on('payment.failed', function (response) {
              alertBox.style.display = 'block';
              alertBox.style.background = '#fde8e8';
              alertBox.style.color = '#9b1c1c';
              alertBox.style.borderLeft = '4px solid #f05252';
              alertBox.innerHTML = '<strong>❌ Payment Failed:</strong> ' + (response.error.description || 'Transaction could not be completed.');
            });
            rzp1.open();
          } catch (err) {
            alertBox.style.display = 'block';
            alertBox.style.background = '#fde8e8';
            alertBox.style.color = '#9b1c1c';
            alertBox.style.borderLeft = '4px solid #f05252';
            alertBox.innerHTML = '<strong>❌ Razorpay SDK Error:</strong> ' + err.message;
          }
        };


        function verifyPaymentOnServer(orderId, paymentId, signature) {
          const alertBox = document.getElementById('paymentAlert');
          alertBox.style.display = 'block';
          alertBox.style.background = '#eff6ff';
          alertBox.style.color = '#1e40af';
          alertBox.style.borderLeft = '4px solid #3b82f6';
          alertBox.innerHTML = '⏳ <strong>Verifying Cryptographic Signature...</strong> Please do not refresh.';

          fetch('verify_razorpay.php', {
            method: 'POST',
            headers: { 'Content-Type': 'application/json' },
            body: JSON.stringify({
              razorpay_order_id: orderId,
              razorpay_payment_id: paymentId,
              razorpay_signature: signature
            })
          })
            .then(res => res.json())
            .then(data => {
              if (data.success) {
                window.location.href = 'checkout.php?success=1';
              } else {
                alertBox.style.background = '#fde8e8';
                alertBox.style.color = '#9b1c1c';
                alertBox.style.borderLeft = '4px solid #f05252';
                alertBox.innerHTML = '<strong>🚨 Verification Failed:</strong> ' + (data.error || 'Server signature mismatch.');
              }
            })
            .catch(err => {
              alertBox.style.background = '#fde8e8';
              alertBox.style.color = '#9b1c1c';
              alertBox.style.borderLeft = '4px solid #f05252';
              alertBox.innerHTML = '<strong>🚨 Communication Error:</strong> Could not connect to verification server.';
            });
        }
      </script>
    <?php endif; ?>
  </div>
</section>

<?php include __DIR__ . '/inc/footer.php'; ?>