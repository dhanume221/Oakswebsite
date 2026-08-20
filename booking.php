<?php
if (session_status() === PHP_SESSION_NONE)
  session_start();
require_once __DIR__ . '/db.php';
require_once __DIR__ . '/room_helpers.php';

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

$bookingError = '';

// Enforce login check for reservation submission
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
  if (!isset($_SESSION['user'])) {
    header('Location: login.php?redirect=booking.php');
    exit;
  }

  $userId = $_SESSION['user']['id'] ?? null;
  $sessionId = session_id();

  // Release any stale session locks
  release_rooms_by_session($pdo, $sessionId);

  $booking = [];
  $booking['user_id'] = $userId;
  $booking['name'] = trim($_POST['name'] ?? $_SESSION['user']['name']);
  $booking['email'] = trim($_POST['email'] ?? $_SESSION['user']['email']);
  $booking['checkIn'] = $_POST['checkIn'] ?? '';
  $booking['checkOut'] = $_POST['checkOut'] ?? '';

  $multiRoomsJson = $_POST['multiRoomsJson'] ?? '';
  $multiRooms = !empty($multiRoomsJson) ? json_decode($multiRoomsJson, true) : null;

  if (is_array($multiRooms) && count($multiRooms) > 0) {
    // ── Multi-Room Booking ──────────────────────────────────────────
    $insertedIds = [];
    $totalGrandPrice = 0.0;
    $totalGuests = 0;
    $processedRooms = [];
    $allLockedInventoryIds = [];

    foreach ($multiRooms as $rItem) {
      $rType = $rItem['roomType'] ?? 'Standard';
      $rCheckIn = !empty($rItem['checkIn']) ? $rItem['checkIn'] : $booking['checkIn'];
      $rCheckOut = !empty($rItem['checkOut']) ? $rItem['checkOut'] : $booking['checkOut'];

      if (empty($rCheckIn)) {
        $rCheckIn = date('Y-m-d');
      }
      if (empty($rCheckOut) || strtotime($rCheckOut) <= strtotime($rCheckIn)) {
        $rCheckOut = date('Y-m-d', strtotime($rCheckIn . ' +1 day'));
      }

      $rNights = calculate_nights($rCheckIn, $rCheckOut);
      $rAdults = intval($rItem['adults'] ?? 1);
      $rChildren = intval($rItem['children'] ?? 0);
      $rGuests = intval($rItem['guests'] ?? ($rAdults + $rChildren));
      if ($rGuests <= 0)
        $rGuests = 1;

      $rRoom = $dbRooms[$rType] ?? ['price' => 2500.00, 'max_adults' => 2, 'max_children' => 1];
      $rate = $rRoom['price'];
      $itemTotal = $rate * $rNights;

      // Lock one room of this type for 15 minutes for this specific stay date range
      $lockedIds = lock_rooms($pdo, $rType, 1, $sessionId, $rCheckIn, $rCheckOut, $userId, $allLockedInventoryIds);
      if (empty($lockedIds)) {
        // No rooms available for these dates – release any locks we already acquired and abort
        release_rooms_by_session($pdo, $sessionId);
        if (!empty($insertedIds)) {
          $delPlaceholders = implode(',', array_fill(0, count($insertedIds), '?'));
          $pdo->prepare("DELETE FROM bookings WHERE id IN ($delPlaceholders)")->execute($insertedIds);
        }
        $bookingError = "Sorry, no rooms of type \"$rType\" are available for the selected dates ($rCheckIn to $rCheckOut). Please select different dates or room type.";
        break;
      }
      $allLockedInventoryIds = array_merge($allLockedInventoryIds, $lockedIds);

      $totalGrandPrice += $itemTotal;
      $totalGuests += $rGuests;
      $processedRooms[] = [
        'roomType' => $rType,
        'checkIn' => $rCheckIn,
        'checkOut' => $rCheckOut,
        'nights' => $rNights,
        'adults' => $rAdults,
        'children' => $rChildren,
        'guests' => $rGuests,
        'rate' => $rate,
        'total' => $itemTotal
      ];

      try {
        $stmt = $pdo->prepare("
          INSERT INTO bookings (user_id, name, email, check_in, check_out, room_type, guests, total_price, payment_status)
          VALUES (?, ?, ?, ?, ?, ?, ?, ?, 'pending')
        ");
        $stmt->execute([
          $userId,
          $booking['name'],
          $booking['email'],
          $rCheckIn,
          $rCheckOut,
          $rType,
          $rGuests,
          $itemTotal
        ]);
        $newId = $pdo->lastInsertId();
        $refStr = format_booking_ref($newId);
        $pdo->prepare("UPDATE bookings SET booking_reference = ? WHERE id = ?")->execute([$refStr, $newId]);
        $insertedIds[] = (int) $newId;
      } catch (PDOException $e) {
        release_rooms_by_session($pdo, $sessionId);
        die("Error saving reservation: " . $e->getMessage());
      }
    }

    if (empty($bookingError) && !empty($processedRooms)) {
      $groupRef = format_booking_ref($insertedIds[0] ?? null);
      if (!empty($insertedIds) && !empty($groupRef)) {
        $inClause = implode(',', array_fill(0, count($insertedIds), '?'));
        $pdo->prepare("UPDATE bookings SET group_reference = ? WHERE id IN ($inClause)")->execute(array_merge([$groupRef], $insertedIds));
      }

      $booking['isMulti'] = true;
      $booking['rooms'] = $processedRooms;
      $booking['guests'] = $totalGuests;
      $booking['totalPrice'] = $totalGrandPrice;
      $booking['ids'] = $insertedIds;
      $booking['id'] = $insertedIds[0];
      $booking['reference'] = $groupRef;
      $booking['group_reference'] = $groupRef;
      $booking['lock_session_id'] = $sessionId;
      $booking['created_at'] = date('Y-m-d H:i:s');

      $checkIns = array_column($processedRooms, 'checkIn');
      $checkOuts = array_column($processedRooms, 'checkOut');
      $booking['checkIn'] = min($checkIns);
      $booking['checkOut'] = max($checkOuts);

      $_SESSION['booking'] = $booking;
      header('Location: checkout.php');
      exit;
    }

  } else {
    // ── Single-Room Booking ─────────────────────────────────────────
    $booking['roomType'] = $_POST['roomType'] ?? 'Standard';
    $booking['adults'] = intval($_POST['adults'] ?? 1);
    $booking['children'] = intval($_POST['children'] ?? 0);
    $booking['guests'] = $booking['adults'] + $booking['children'];
    if ($booking['guests'] <= 0)
      $booking['guests'] = 1;
    $room = $dbRooms[$booking['roomType']] ?? ['price' => 2500.00, 'max_adults' => 2, 'max_children' => 1];
    $rate = $room['price'];
    $nights = calculate_nights($booking['checkIn'], $booking['checkOut']);
    $totalPrice = $rate * $nights;
    $booking['totalPrice'] = $totalPrice;
    $booking['isMulti'] = false;

    // Lock one room of this type for 15 minutes for the selected stay dates
    $lockedIds = lock_rooms($pdo, $booking['roomType'], 1, $sessionId, $booking['checkIn'], $booking['checkOut'], $userId);
    if (empty($lockedIds)) {
      $bookingError = "Sorry, no rooms of type \"{$booking['roomType']}\" are available for the selected dates ({$booking['checkIn']} to {$booking['checkOut']}). Please select different stay dates.";
    } else {
      try {
        $stmt = $pdo->prepare("
          INSERT INTO bookings (user_id, name, email, check_in, check_out, room_type, guests, total_price, payment_status)
          VALUES (?, ?, ?, ?, ?, ?, ?, ?, 'pending')
        ");
        $stmt->execute([
          $userId,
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
        $booking['ids'] = [$booking['id']];
        $booking['lock_session_id'] = $sessionId;
        $booking['created_at'] = date('Y-m-d H:i:s');
        $_SESSION['booking'] = $booking;

        header('Location: checkout.php');
        exit;
      } catch (PDOException $e) {
        release_rooms_by_session($pdo, $sessionId);
        die("Error saving reservation: " . $e->getMessage());
      }
    }
  }
}
?>
<script>
  window.roomPricingMatrix = <?php echo json_encode($dbRooms); ?>;
</script>
<?php
// ── Booking Page SEO & Schema ─────────────────────────────────────
$pageTitle = 'Book a Room | Oaks Residency – Luxury Hotel Reservations';
$pageDescription = 'Reserve your stay at Oaks Residency. Choose from Standard, Executive Suite, Junior Suite, or Premium Triple rooms. Flexible check-in/out and instant confirmation.';
$pageCanonical = 'https://www.oaksresidency.com/booking.php';
$pageSchema = [
  '@context' => 'https://schema.org',
  '@graph' => [
    [
      '@type' => 'LodgingBusiness',
      '@id' => 'https://www.oaksresidency.com/#hotel',
      'name' => 'Oaks Residency',
      'url' => 'https://www.oaksresidency.com/',
      'logo' => 'https://www.oaksresidency.com/logo.png',
      'image' => 'https://www.oaksresidency.com/logo.png',
      'priceRange' => '₹₹₹',
      'hasMap' => 'https://www.oaksresidency.com/#location',
      'potentialAction' => [
        '@type' => 'ReserveAction',
        'target' => 'https://www.oaksresidency.com/booking.php',
        'name' => 'Book a Room',
      ],
    ],
    [
      '@type' => 'WebPage',
      '@id' => 'https://www.oaksresidency.com/booking.php#webpage',
      'url' => 'https://www.oaksresidency.com/booking.php',
      'name' => 'Book a Room | Oaks Residency',
      'description' => 'Reserve your luxury room at Oaks Residency with flexible dates and instant confirmation.',
      'isPartOf' => ['@id' => 'https://www.oaksresidency.com/#website'],
      'breadcrumb' => [
        '@type' => 'BreadcrumbList',
        'itemListElement' => [
          ['@type' => 'ListItem', 'position' => 1, 'name' => 'Home', 'item' => 'https://www.oaksresidency.com/'],
          ['@type' => 'ListItem', 'position' => 2, 'name' => 'Book a Room', 'item' => 'https://www.oaksresidency.com/booking.php'],
        ],
      ],
    ],
  ],
];
// ─────────────────────────────────────────────────────────────────────
include __DIR__ . '/inc/header.php';
?>

<section class="page-hero">
  <div class="page-hero-bg"></div>
  <div class="page-hero-overlay"></div>
  <div class="page-hero-content reveal">
    <p class="hero-sub">RESERVE WITH CONFIDENCE</p>
    <h1>Secure Your Oaks Residency Stay</h1>
    <p>Choose your room, set your travel dates, and proceed to a polished checkout experience designed for elegant
      travel planning.</p>
    <a href="#bookingSection" class="btn-primary">Start Booking</a>
  </div>
</section>

<section class="booking booking-page" id="bookingSection">
  <div class="container booking-grid">
    <div class="booking-text reveal-left">
      <p class="section-tag">Reservation</p>
      <h2>Book Your Perfect Stay</h2>
      <p>Complete the form to reserve your room. For groups of 4 or more guests, click <strong>"Add Room to
          Reservation"</strong> to book multiple rooms and pay together.</p>
      <div class="booking-highlights">
        <div>
          <strong>1.</strong> Select room type & occupancy
        </div>
        <div>
          <strong>2.</strong> Add rooms or proceed directly
        </div>
        <div>
          <strong>3.</strong> Pay for single/multiple bookings together
        </div>
      </div>
    </div>
    <form class="booking-form" id="bookingForm" action="booking.php" method="post" data-server="php">
      <input type="hidden" name="multiRoomsJson" id="multiRoomsJsonInput" value="">

      <div class="booking-form-header">
        <h3>Reservation Details</h3>
        <p>Configure your room preference, dates, and guest details below</p>
      </div>

      <?php if (!isset($_SESSION['user'])): ?>
        <div
          style="grid-column: 1 / -1; background: #fffbe3; border-left: 4px solid var(--gold); padding: 14px 18px; border-radius: 12px; font-size: 0.88rem; color: #744210; display: flex; align-items: center; gap: 8px;">
          <span>🔒</span> <span><strong>Login Required:</strong> Please <a href="login.php?redirect=booking.php"
              style="color: #744210; font-weight: 700; text-decoration: underline;">Log In</a> or <a
              href="register.php?redirect=booking.php"
              style="color: #744210; font-weight: 700; text-decoration: underline;">Register</a> to complete
            reservations.</span>
        </div>
      <?php else: ?>
        <div
          style="grid-column: 1 / -1; background: rgba(42, 122, 77, 0.08); border-left: 4px solid #2a7a4d; padding: 12px 18px; border-radius: 12px; font-size: 0.88rem; color: #1e5a38; display: flex; align-items: center; gap: 8px;">
          <span>✅</span> <span>Logged in as <strong><?php echo htmlspecialchars($_SESSION['user']['name']); ?></strong>
            (<?php echo htmlspecialchars($_SESSION['user']['email']); ?>)</span>
        </div>
      <?php endif; ?>

      <div class="form-row">
        <div class="form-field-group">
          <label class="form-field-label">Full Name</label>
          <div class="input-with-icon">
            <span class="field-icon">👤</span>
            <input name="name" type="text" placeholder="Full Name"
              value="<?php echo htmlspecialchars($_SESSION['user']['name'] ?? ''); ?>" required>
          </div>
        </div>
        <div class="form-field-group">
          <label class="form-field-label">Email Address</label>
          <div class="input-with-icon">
            <span class="field-icon">✉️</span>
            <input name="email" type="email" placeholder="Email Address"
              value="<?php echo htmlspecialchars($_SESSION['user']['email'] ?? ''); ?>" required>
          </div>
        </div>
      </div>

      <div class="form-row">
        <div class="form-field-group">
          <label class="form-field-label">Check-In Date</label>
          <div class="input-with-icon">
            <span class="field-icon">📅</span>
            <input name="checkIn" id="checkInInput" type="date" required>
          </div>
        </div>
        <div class="form-field-group">
          <label class="form-field-label">Check-Out Date</label>
          <div class="input-with-icon">
            <span class="field-icon">📅</span>
            <input name="checkOut" id="checkOutInput" type="date" required>
          </div>
        </div>
      </div>

      <div class="form-row">
        <div class="form-field-group full-width">
          <label class="form-field-label">Select Room Type</label>
          <div class="input-with-icon custom-select-wrapper">
            <span class="field-icon">🏨</span>
            <select id="roomTypeSelect" name="roomType" required>
              <option value="">Choose Room Type...</option>
              <?php
              $preselectedRoom = $_GET['room'] ?? '';
              foreach ($dbRooms as $name => $room):
                $isSelected = ($preselectedRoom === $name) ? 'selected' : '';
                ?>
                <option value="<?php echo htmlspecialchars($name); ?>" <?php echo $isSelected; ?>>
                  <?php echo htmlspecialchars($name); ?> — ₹<?php echo number_format($room['price'], 0); ?> / night
                </option>
              <?php endforeach; ?>
            </select>
          </div>
          <div id="roomAvailabilityBadge" style="margin-top: 8px; font-size: 0.84rem; display: none;"></div>
        </div>
      </div>

      <div class="form-row guests-counter-row">
        <div class="guest-counter-group">
          <label class="form-field-label">Adults</label>
          <div class="counter-control">
            <button type="button" class="counter-btn" id="adultsMinusBtn" aria-label="Decrease Adults">&minus;</button>
            <input type="number" id="adultsInput" name="adults" value="1" min="1" max="3" readonly>
            <button type="button" class="counter-btn" id="adultsPlusBtn" aria-label="Increase Adults">+</button>
          </div>
          <span class="counter-hint" id="adultsHint">Max 2</span>
        </div>
        <div class="guest-counter-group">
          <label class="form-field-label">Children</label>
          <div class="counter-control">
            <button type="button" class="counter-btn" id="childrenMinusBtn"
              aria-label="Decrease Children">&minus;</button>
            <input type="number" id="childrenInput" name="children" value="0" min="0" max="1" readonly>
            <button type="button" class="counter-btn" id="childrenPlusBtn" aria-label="Increase Children">+</button>
          </div>
          <span class="counter-hint" id="childrenHint">Max 1</span>
        </div>
        <input type="hidden" name="guests" id="totalGuestsHidden" value="1">
      </div>

      <div class="form-row">
        <div class="price-summary-card">
          <div class="price-summary-icon">💳</div>
          <div class="price-summary-info">
            <span class="price-summary-label">Estimated Rate</span>
            <input type="text" id="priceDisplay" readonly placeholder="Price (Select Room Type)"
              class="price-display-field">
          </div>
        </div>
      </div>

      <div class="button-group-row">
        <button type="button" id="addRoomBtn" class="btn-secondary-gold">➕ Add Room to Reservation</button>
        <button type="submit" id="submitDirectBtn" class="btn-primary-gold" style="flex:1;">Proceed to Payment <span
            class="btn-arrow">→</span></button>
      </div>

      <!-- Multi-Booking Reservation List Box -->
      <div class="reservation-list-container" id="reservationListContainer" style="display: none;">
        <div class="reservation-list-header">
          <h4>🏨 Reservation Room List (<span id="roomCountBadge">0</span> Rooms)</h4>
          <button type="button" id="clearRoomsBtn" class="remove-room-btn">Clear All</button>
        </div>
        <div id="addedRoomsList"></div>
        <div class="grand-total-box">
          <div>
            <div class="total-label" id="summaryGuestsBadge">0 Guests | 0 Nights</div>
            <div class="total-amount" id="grandTotalAmount">₹0</div>
          </div>
          <button type="submit" id="payAllBtn" class="btn-primary" style="padding: 12px 24px; font-size: 0.9rem;">💳 Pay
            All Bookings Together</button>
        </div>
      </div>

      <?php if (!empty($bookingError)): ?>
        <div
          style="grid-column:1/-1;background:#fdf2f2;border-left:4px solid #e53e3e;padding:14px 18px;border-radius:10px;font-size:0.88rem;color:#9b1c1c;margin-top:4px;">
          ⚠️ <strong><?php echo htmlspecialchars($bookingError); ?></strong>
        </div>
      <?php endif; ?>

      <p class="form-success" id="formSuccess">🎉 Booking details saved. Redirecting to checkout...</p>
    </form>
  </div>
</section>

<script>
  document.addEventListener('DOMContentLoaded', () => {
    const roomTypeSelect = document.getElementById('roomTypeSelect');
    const checkInInput = document.getElementById('checkInInput');
    const checkOutInput = document.getElementById('checkOutInput');
    const priceDisplay = document.getElementById('priceDisplay');
    const adultsInput = document.getElementById('adultsInput');
    const childrenInput = document.getElementById('childrenInput');
    const totalGuestsHidden = document.getElementById('totalGuestsHidden');
    const adultsHint = document.getElementById('adultsHint');
    const childrenHint = document.getElementById('childrenHint');
    const addRoomBtn = document.getElementById('addRoomBtn');
    const reservationListContainer = document.getElementById('reservationListContainer');
    const addedRoomsList = document.getElementById('addedRoomsList');
    const roomCountBadge = document.getElementById('roomCountBadge');
    const summaryGuestsBadge = document.getElementById('summaryGuestsBadge');
    const grandTotalAmount = document.getElementById('grandTotalAmount');
    const multiRoomsJsonInput = document.getElementById('multiRoomsJsonInput');
    const clearRoomsBtn = document.getElementById('clearRoomsBtn');
    const submitDirectBtn = document.getElementById('submitDirectBtn');
    const matrix = window.roomPricingMatrix || {};

    let addedRooms = [];

    let currentAvailability = {};

    async function fetchRoomAvailability() {
      const checkIn = checkInInput ? checkInInput.value : '';
      const checkOut = checkOutInput ? checkOutInput.value : '';
      if (!checkIn || !checkOut || checkOut <= checkIn) {
        updateAvailabilityBadge();
        return;
      }

      try {
        const res = await fetch(`api_check_availability.php?room_type=all&check_in=${encodeURIComponent(checkIn)}&check_out=${encodeURIComponent(checkOut)}`);
        const data = await res.json();
        if (data.success && data.rooms) {
          currentAvailability = data.rooms;
          updateRoomSelectOptions();
        }
      } catch (e) {
        console.error('Availability fetch error', e);
      }
    }

    function updateRoomSelectOptions() {
      if (!roomTypeSelect) return;
      const selectedVal = roomTypeSelect.value;

      Array.from(roomTypeSelect.options).forEach(opt => {
        const roomName = opt.value;
        if (!roomName) return;

        const info = currentAvailability[roomName];
        const matrixInfo = matrix[roomName];
        const price = matrixInfo ? matrixInfo.price : 0;
        const priceStr = `₹${price.toLocaleString('en-IN')}`;

        if (info) {
          if (info.available_rooms <= 0) {
            opt.textContent = `${roomName} — ${priceStr} / night (❌ Not Available for selected dates)`;
            opt.disabled = true;
            if (roomName === selectedVal) {
              roomTypeSelect.value = '';
            }
          } else {
            opt.textContent = `${roomName} — ${priceStr} / night (${info.available_rooms} left)`;
            opt.disabled = false;
          }
        } else {
          opt.textContent = `${roomName} — ${priceStr} / night`;
          opt.disabled = false;
        }
      });

      updateAvailabilityBadge();
    }

    function updateAvailabilityBadge() {
      const badge = document.getElementById('roomAvailabilityBadge');
      if (!badge || !roomTypeSelect) return;

      const roomName = roomTypeSelect.value;
      if (!roomName) {
        badge.style.display = 'none';
        badge.innerHTML = '';
        return;
      }

      const info = currentAvailability[roomName];
      const checkIn = checkInInput ? checkInInput.value : '';
      const checkOut = checkOutInput ? checkOutInput.value : '';

      if (info && checkIn && checkOut) {
        badge.style.display = 'flex';
        badge.style.alignItems = 'center';
        badge.style.gap = '6px';
        badge.style.padding = '8px 14px';
        badge.style.borderRadius = '8px';

        if (info.available_rooms > 0) {
          badge.style.background = '#e6f6ec';
          badge.style.color = '#15803d';
          badge.style.border = '1px solid #bbf7d0';
          badge.innerHTML = `<span>✅</span> <strong>${info.available_rooms} room(s) available</strong> for ${checkIn} to ${checkOut}`;
          if (addRoomBtn) addRoomBtn.disabled = false;
          if (submitDirectBtn) submitDirectBtn.disabled = false;
        } else {
          badge.style.background = '#fef2f2';
          badge.style.color = '#991b1b';
          badge.style.border = '1px solid #fecaca';
          badge.innerHTML = `<span>❌</span> <strong>Sold Out</strong> for ${checkIn} to ${checkOut}. Please choose other dates or room type.`;
          if (addRoomBtn) addRoomBtn.disabled = true;
          if (submitDirectBtn) submitDirectBtn.disabled = true;
        }
      } else {
        badge.style.display = 'none';
      }
    }

    // Date constraint logic
    if (checkInInput) {
      const today = new Date().toISOString().split('T')[0];
      checkInInput.min = today;
      checkInInput.addEventListener('change', () => {
        if (checkOutInput) {
          checkOutInput.min = checkInInput.value;
          if (checkOutInput.value && checkOutInput.value < checkInInput.value) {
            checkOutInput.value = checkInInput.value;
          }
        }
        updatePriceDisplay();
        renderReservationList();
        fetchRoomAvailability();
      });
    }
    if (checkOutInput) {
      checkOutInput.addEventListener('change', () => {
        updatePriceDisplay();
        renderReservationList();
        fetchRoomAvailability();
      });
    }

    function calculateNights(startVal, endVal) {
      if (!startVal || !endVal) return 1;
      const start = new Date(startVal);
      const end = new Date(endVal);
      if (isNaN(start.getTime()) || isNaN(end.getTime())) return 1;
      const diffDays = Math.ceil((end - start) / (1000 * 60 * 60 * 24));
      return diffDays > 0 ? diffDays : 1;
    }

    function getRate(roomName) {
      const room = matrix[roomName];
      if (!room) return 0;
      return room.price || 0;
    }

    function updateGuestLimits() {
      const roomName = roomTypeSelect ? roomTypeSelect.value : '';
      const room = matrix[roomName];
      const maxAdults = room ? room.max_adults : 2;
      const maxChildren = room ? room.max_children : 1;

      if (adultsInput) adultsInput.max = maxAdults;
      if (childrenInput) childrenInput.max = maxChildren;
      if (adultsHint) adultsHint.textContent = `Max ${maxAdults}`;
      if (childrenHint) childrenHint.textContent = maxChildren > 0 ? `Max ${maxChildren}` : 'Not available';

      if (adultsInput && parseInt(adultsInput.value) > maxAdults) adultsInput.value = maxAdults;
      if (childrenInput && parseInt(childrenInput.value) > maxChildren) childrenInput.value = maxChildren;

      const totalGuests = parseInt(adultsInput ? adultsInput.value : 1) + parseInt(childrenInput ? childrenInput.value : 0);
      if (totalGuestsHidden) totalGuestsHidden.value = totalGuests;

      const childPlusBtn = document.getElementById('childrenPlusBtn');
      const childMinusBtn = document.getElementById('childrenMinusBtn');
      if (childPlusBtn) childPlusBtn.disabled = maxChildren === 0;
      if (childMinusBtn) childMinusBtn.disabled = maxChildren === 0;
    }

    function updatePriceDisplay() {
      if (!priceDisplay) return;
      const roomName = roomTypeSelect ? roomTypeSelect.value : '';
      const room = matrix[roomName];

      if (!room) {
        priceDisplay.value = '';
        priceDisplay.placeholder = 'Price (Select Room Type)';
        return;
      }

      const ratePerNight = room.price;
      const checkIn = checkInInput ? checkInInput.value : '';
      const checkOut = checkOutInput ? checkOutInput.value : '';

      if (checkIn && checkOut) {
        const nights = calculateNights(checkIn, checkOut);
        const total = ratePerNight * nights;
        priceDisplay.value = `₹${total.toLocaleString('en-IN')} total (${nights} ${nights === 1 ? 'night' : 'nights'} @ ₹${ratePerNight.toLocaleString('en-IN')}/night)`;
      } else {
        priceDisplay.value = `₹${ratePerNight.toLocaleString('en-IN')} / night`;
      }
    }

    function setupCounter(minusId, plusId, inputId, onChanged) {
      const minusBtn = document.getElementById(minusId);
      const plusBtn = document.getElementById(plusId);
      const inp = document.getElementById(inputId);
      if (!minusBtn || !plusBtn || !inp) return;
      minusBtn.addEventListener('click', () => {
        const min = parseInt(inp.min) || 0;
        const val = parseInt(inp.value) || 0;
        if (val > min) { inp.value = val - 1; if (onChanged) onChanged(); }
      });
      plusBtn.addEventListener('click', () => {
        const max = parseInt(inp.max);
        const val = parseInt(inp.value) || 0;
        if (val < max) { inp.value = val + 1; if (onChanged) onChanged(); }
      });
    }

    setupCounter('adultsMinusBtn', 'adultsPlusBtn', 'adultsInput', () => { updateGuestLimits(); updatePriceDisplay(); });
    setupCounter('childrenMinusBtn', 'childrenPlusBtn', 'childrenInput', () => { updateGuestLimits(); updatePriceDisplay(); });

    function renderReservationList() {
      if (!reservationListContainer || !addedRoomsList) return;

      if (addedRooms.length === 0) {
        reservationListContainer.style.display = 'none';
        multiRoomsJsonInput.value = '';
        if (submitDirectBtn) submitDirectBtn.style.display = 'inline-block';
        return;
      }

      reservationListContainer.style.display = 'block';
      multiRoomsJsonInput.value = JSON.stringify(addedRooms);
      roomCountBadge.textContent = addedRooms.length;
      if (submitDirectBtn) submitDirectBtn.style.display = 'none';

      let grandTotal = 0;
      let totalGuestsCount = 0;

      addedRoomsList.innerHTML = '';

      addedRooms.forEach((item, index) => {
        const itemTotal = Number(item.total) || (getRate(item.roomType) * (item.nights || 1));
        grandTotal += itemTotal;
        totalGuestsCount += (item.guests || 1);

        const occupancyLabel = `${item.adults} Adult(s)${item.children > 0 ? ` + ${item.children} Child(ren)` : ''}`;
        const stayDatesLabel = `${item.checkIn} → ${item.checkOut} (${item.nights} ${item.nights === 1 ? 'night' : 'nights'})`;

        const div = document.createElement('div');
        div.className = 'added-room-item';
        div.innerHTML = `
          <div class="room-info">
            <strong>Room ${index + 1}: ${item.roomType}</strong>
            <span style="font-size: 0.82rem; color: #1e293b; font-weight: 500;">📅 ${stayDatesLabel}</span>
            <span>👥 ${occupancyLabel} • ₹${item.rate.toLocaleString('en-IN')}/night</span>
          </div>
          <div class="room-price-remove">
            <span class="room-price-tag">₹${itemTotal.toLocaleString('en-IN')}</span>
            <button type="button" class="remove-room-btn" data-index="${index}">✕ Remove</button>
          </div>
        `;
        addedRoomsList.appendChild(div);
      });

      summaryGuestsBadge.textContent = `${addedRooms.length} Rooms | ${totalGuestsCount} Guests`;
      grandTotalAmount.textContent = `₹${grandTotal.toLocaleString('en-IN')}`;

      // Attach remove handlers
      document.querySelectorAll('.remove-room-btn').forEach(btn => {
        btn.addEventListener('click', (e) => {
          const idx = parseInt(e.target.getAttribute('data-index'));
          if (!isNaN(idx)) {
            addedRooms.splice(idx, 1);
            renderReservationList();
          }
        });
      });
    }

    if (addRoomBtn) {
      addRoomBtn.addEventListener('click', () => {
        const roomName = roomTypeSelect ? roomTypeSelect.value : '';
        const checkIn = checkInInput ? checkInInput.value : '';
        const checkOut = checkOutInput ? checkOutInput.value : '';
        const adults = adultsInput ? parseInt(adultsInput.value) : 0;
        const children = childrenInput ? parseInt(childrenInput.value) : 0;
        const guests = adults + children;

        if (!checkIn) {
          alert('Please select a Check-In Date first.');
          checkInInput.focus();
          return;
        }
        if (!checkOut) {
          alert('Please select a Check-Out Date first.');
          checkOutInput.focus();
          return;
        }
        if (checkOut <= checkIn) {
          alert('Check-Out date must be after Check-In date.');
          checkOutInput.focus();
          return;
        }
        if (!roomName) {
          alert('Please select a Room Type first.');
          roomTypeSelect.focus();
          return;
        }
        if (!adults || isNaN(adults)) {
          alert('Please set the number of adults.');
          return;
        }

        const info = currentAvailability[roomName];
        if (info && info.available_rooms <= 0) {
          alert(`Sorry, all ${roomName} rooms are fully booked for ${checkIn} to ${checkOut}. Please choose another room type or different stay dates.`);
          return;
        }

        const nights = calculateNights(checkIn, checkOut);
        const rate = getRate(roomName);
        const total = rate * nights;

        addedRooms.push({
          roomType: roomName,
          checkIn: checkIn,
          checkOut: checkOut,
          nights: nights,
          adults: adults,
          children: children,
          guests: guests,
          rate: rate,
          total: total
        });
        renderReservationList();
      });
    }

    if (clearRoomsBtn) {
      clearRoomsBtn.addEventListener('click', () => {
        addedRooms = [];
        renderReservationList();
      });
    }

    if (roomTypeSelect) {
      roomTypeSelect.addEventListener('change', () => {
        updateGuestLimits();
        updatePriceDisplay();
        updateAvailabilityBadge();
      });
    }

    updateGuestLimits();
    updatePriceDisplay();
    fetchRoomAvailability();
  });
</script>

<?php include __DIR__ . '/inc/footer.php'; ?>