<?php
if (session_status() === PHP_SESSION_NONE) {
  session_start();
}
require_once __DIR__ . '/db.php';
require_once __DIR__ . '/room_helpers.php';
require_once __DIR__ . '/mail_helper.php';

// Release expired locks on every admin page load
release_expired_locks($pdo);

// Strict Admin Authorization Check
if (!isset($_SESSION['user']) || $_SESSION['user']['role'] !== 'admin') {
  header('Location: admin_login.php');
  exit;
}

$actionMessage = '';
$actionError = '';

// Handle Admin POST Actions
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
  $action = $_POST['action'] ?? '';

  // 1. Submit Vacate Room (Sets room status to 1 and current_booking_id to NULL)
  if ($action === 'vacate_room') {
    $bookingId = intval($_POST['booking_id'] ?? 0);
    $inventoryId = intval($_POST['inventory_id'] ?? 0);

    if ($bookingId > 0) {
      try {
        release_rooms_by_booking($pdo, $bookingId);
        send_room_vacate_email($pdo, $bookingId);
        $actionMessage = "Booking " . format_booking_ref($bookingId) . " marked as vacated. Room status updated to 1 (Available), booking link cleared, and vacate email sent.";
      } catch (PDOException $e) {
        $actionError = "Error vacating booking " . format_booking_ref($bookingId) . ": " . $e->getMessage();
      }
    } elseif ($inventoryId > 0) {
      try {
        vacate_room_by_inventory_id($pdo, $inventoryId);
        $actionMessage = "Room inventory #$inventoryId vacated successfully. Status set to 1 (Available) and current_booking_id set to NULL.";
      } catch (PDOException $e) {
        $actionError = "Error vacating room inventory #$inventoryId: " . $e->getMessage();
      }
    } else {
      $actionError = "Invalid vacate request. Missing booking or inventory ID.";
    }
  }

  // 2. Update Booking Payment Status
  if ($action === 'update_booking_status') {
    $bookingId = intval($_POST['booking_id'] ?? 0);
    $newStatus = $_POST['payment_status'] ?? 'pending';
    if ($bookingId > 0 && in_array($newStatus, ['paid', 'pending', 'cancelled'])) {
      try {
        $stmt = $pdo->prepare("UPDATE bookings SET payment_status = ? WHERE id = ?");
        $stmt->execute([$newStatus, $bookingId]);

        // If status changed to cancelled, automatically vacate/release associated rooms
        if ($newStatus === 'cancelled') {
          release_rooms_by_booking($pdo, $bookingId);
        } elseif ($newStatus === 'paid') {
          send_booking_confirmation_email($pdo, $bookingId);
        }

        $actionMessage = "Booking " . format_booking_ref($bookingId) . " payment status updated to '" . strtoupper($newStatus) . "'.";
      } catch (PDOException $e) {
        $actionError = "Error updating booking status: " . $e->getMessage();
      }
    }
  }

  // 3. Delete Booking
  if ($action === 'delete_booking') {
    $bookingId = intval($_POST['booking_id'] ?? 0);
    if ($bookingId > 0) {
      try {
        // Free room inventory first if tied to this booking
        release_rooms_by_booking($pdo, $bookingId);
        $stmt = $pdo->prepare("DELETE FROM bookings WHERE id = ?");
        $stmt->execute([$bookingId]);
        $actionMessage = "Booking " . format_booking_ref($bookingId) . " has been deleted and associated room released.";
      } catch (PDOException $e) {
        $actionError = "Error deleting booking: " . $e->getMessage();
      }
    }
  }

  // 4. Add New User Account
  if ($action === 'add_user') {
    $userName = trim($_POST['user_name'] ?? '');
    $userEmail = trim($_POST['user_email'] ?? '');
    $userMobile = trim($_POST['user_mobile'] ?? '');
    $userPass = $_POST['user_password'] ?? '';
    $userRole = $_POST['user_role'] ?? 'user';

    if (empty($userName) || empty($userEmail) || empty($userMobile) || empty($userPass)) {
      $actionError = "Please fill in all required fields to add a new user.";
    } elseif (!filter_var($userEmail, FILTER_VALIDATE_EMAIL)) {
      $actionError = "Please provide a valid email address.";
    } else {
      try {
        // Check email uniqueness
        $checkStmt = $pdo->prepare("SELECT COUNT(*) FROM users WHERE email = ?");
        $checkStmt->execute([$userEmail]);
        if ($checkStmt->fetchColumn() > 0) {
          $actionError = "An account with email '$userEmail' already exists.";
        } else {
          $hashedPassword = password_hash($userPass, PASSWORD_DEFAULT);
          $insertStmt = $pdo->prepare("INSERT INTO users (name, email, mobile, password, role) VALUES (?, ?, ?, ?, ?)");
          $insertStmt->execute([$userName, $userEmail, $userMobile, $hashedPassword, $userRole]);
          $actionMessage = "User account '$userName' ($userEmail) created successfully as " . strtoupper($userRole) . ".";
        }
      } catch (PDOException $e) {
        $actionError = "Error creating user: " . $e->getMessage();
      }
    }
  }

  // 5. Update User Role
  if ($action === 'update_user_role') {
    $targetUserId = intval($_POST['user_id'] ?? 0);
    $newRole = $_POST['role'] ?? 'user';
    if ($targetUserId > 0 && in_array($newRole, ['user', 'admin'])) {
      if ($targetUserId === intval($_SESSION['user']['id']) && $newRole !== 'admin') {
        $actionError = "Security Warning: You cannot demote your own active Admin account.";
      } else {
        try {
          $stmt = $pdo->prepare("UPDATE users SET role = ? WHERE id = ?");
          $stmt->execute([$newRole, $targetUserId]);
          $actionMessage = "User #$targetUserId role changed to '" . strtoupper($newRole) . "'.";
        } catch (PDOException $e) {
          $actionError = "Error updating user role: " . $e->getMessage();
        }
      }
    }
  }

  // 6. Delete User
  if ($action === 'delete_user') {
    $targetUserId = intval($_POST['user_id'] ?? 0);
    if ($targetUserId === intval($_SESSION['user']['id'])) {
      $actionError = "Security Warning: You cannot delete your own active Admin account.";
    } elseif ($targetUserId > 0) {
      try {
        $stmt = $pdo->prepare("DELETE FROM users WHERE id = ?");
        $stmt->execute([$targetUserId]);
        $actionMessage = "User #$targetUserId deleted successfully.";
      } catch (PDOException $e) {
        $actionError = "Error deleting user: " . $e->getMessage();
      }
    }
  }

  // 7. Update Room Pricing Matrix
  if ($action === 'update_room_pricing') {
    $roomId = intval($_POST['room_id'] ?? 0);
    $priceSingle = ($_POST['price_single'] === '') ? null : floatval($_POST['price_single']);
    $priceDouble = ($_POST['price_double'] === '') ? null : floatval($_POST['price_double']);
    $priceTriple = ($_POST['price_triple'] === '') ? null : floatval($_POST['price_triple']);

    if ($roomId > 0) {
      try {
        $stmt = $pdo->prepare("UPDATE rooms SET price_single = ?, price_double = ?, price_triple = ? WHERE id = ?");
        $stmt->execute([$priceSingle, $priceDouble, $priceTriple, $roomId]);
        $actionMessage = "Pricing matrix updated successfully for room ID #$roomId.";
      } catch (PDOException $e) {
        $actionError = "Database error: " . $e->getMessage();
      }
    }
  }

  // 8. Direct Walk-In / Cash Booking Creation by Admin
  if ($action === 'admin_direct_booking') {
    $guestName = trim($_POST['guest_name'] ?? '');
    $guestEmail = trim($_POST['guest_email'] ?? 'walkin@oaksresidency.com');
    $guestMobile = trim($_POST['guest_mobile'] ?? '');
    $roomType = trim($_POST['room_type'] ?? '');
    $checkIn = trim($_POST['check_in'] ?? '');
    $checkOut = trim($_POST['check_out'] ?? '');
    $guests = intval($_POST['guests'] ?? 1);
    $totalPrice = floatval($_POST['total_price'] ?? 0);
    $paymentStatus = $_POST['payment_status'] ?? 'paid';
    $paymentMethod = $_POST['payment_method'] ?? 'Cash at Counter';

    if (empty($guestName) || empty($roomType) || empty($checkIn) || empty($checkOut)) {
      $actionError = "Please fill in all required fields: Guest Name, Room Type, Check-In, and Check-Out dates.";
    } else {
      // 1. Check real-time room availability
      $avail = get_available_count($pdo, $roomType, $checkIn, $checkOut);
      if ($avail <= 0) {
        $actionError = "Sorry, no rooms of category '$roomType' are available for dates $checkIn to $checkOut.";
      } else {
        try {
          $razorRef = "OFFLINE_CASH_" . strtoupper(substr(md5(uniqid()), 0, 8));
          if ($paymentMethod !== 'Cash at Counter') {
            $cleanMethod = strtoupper(preg_replace('/[^A-Za-z0-9]/', '_', $paymentMethod));
            $razorRef = "OFFLINE_" . $cleanMethod . "_" . strtoupper(substr(md5(uniqid()), 0, 6));
          }

          $stmt = $pdo->prepare("
            INSERT INTO bookings (user_id, name, email, check_in, check_out, room_type, guests, total_price, payment_status, razorpay_payment_id)
            VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?)
          ");
          $stmt->execute([
            $_SESSION['user']['id'],
            $guestName,
            $guestEmail,
            $checkIn,
            $checkOut,
            $roomType,
            $guests,
            $totalPrice,
            $paymentStatus,
            $razorRef
          ]);
          $newBookingId = (int) $pdo->lastInsertId();
          $refStr = format_booking_ref($newBookingId);
          $pdo->prepare("UPDATE bookings SET booking_reference = ? WHERE id = ?")->execute([$refStr, $newBookingId]);

          // If paid, assign physical room inventory row (status = 0)
          if ($paymentStatus === 'paid') {
            $invStmt = $pdo->prepare("SELECT id FROM room_inventory WHERE room_type = ? AND status = 1 ORDER BY id ASC LIMIT 1");
            $invStmt->execute([$roomType]);
            $invId = $invStmt->fetchColumn();

            if ($invId) {
              $pdo->prepare("UPDATE room_inventory SET status = 0, current_booking_id = ? WHERE id = ?")->execute([$newBookingId, $invId]);
            }
            send_booking_confirmation_email($pdo, $newBookingId);
          }

          $actionMessage = "Direct reservation $refStr created for guest '$guestName' ($roomType) via $paymentMethod successfully!";
        } catch (PDOException $e) {
          $actionError = "Error creating direct booking: " . $e->getMessage();
        }
      }
    }
  }
}

// Fetch Metrics
$totalBookings = 0;
$totalUsers = 0;
$totalRevenue = 0.0;
$pendingRevenue = 0.0;
$occupiedRoomsCount = 0;
$availableRoomsCount = 0;

try {
  $totalBookings = (int) $pdo->query("SELECT COUNT(*) FROM bookings")->fetchColumn();
  $totalUsers = (int) $pdo->query("SELECT COUNT(*) FROM users")->fetchColumn();
  $totalRevenue = (float) $pdo->query("SELECT COALESCE(SUM(total_price), 0) FROM bookings WHERE payment_status = 'paid'")->fetchColumn();
  $pendingRevenue = (float) $pdo->query("SELECT COALESCE(SUM(total_price), 0) FROM bookings WHERE payment_status = 'pending'")->fetchColumn();
  $occupiedRoomsCount = (int) $pdo->query("SELECT COUNT(*) FROM room_inventory WHERE status = 0")->fetchColumn();
  $availableRoomsCount = (int) $pdo->query("SELECT COUNT(*) FROM room_inventory WHERE status = 1")->fetchColumn();
} catch (PDOException $e) {
  // Fallbacks
}

// Search & Filter Parameters
$searchBooking = trim($_GET['search_booking'] ?? '');
$statusFilter = trim($_GET['status_filter'] ?? '');
$searchUser = trim($_GET['search_user'] ?? '');
$activeTab = $_GET['tab'] ?? 'overview';

// Fetch Bookings with linked user details & assigned room numbers
$bookingsQuery = "
    SELECT b.*, 
           u.name as user_account_name, 
           u.mobile as user_account_mobile,
           (SELECT GROUP_CONCAT(ri.room_number SEPARATOR ', ') 
            FROM room_inventory ri 
            WHERE ri.current_booking_id = b.id) AS assigned_rooms
    FROM bookings b 
    LEFT JOIN users u ON b.user_id = u.id 
    WHERE 1=1
";
$bookingsParams = [];
if (!empty($searchBooking)) {
  $parsedId = parse_booking_ref($searchBooking);
  $bookingsQuery .= " AND (b.name LIKE ? OR b.email LIKE ? OR b.room_type LIKE ? OR b.id = ? OR b.booking_reference LIKE ? OR b.id LIKE ?)";
  $bookingsParams[] = "%$searchBooking%";
  $bookingsParams[] = "%$searchBooking%";
  $bookingsParams[] = "%$searchBooking%";
  $bookingsParams[] = $parsedId;
  $bookingsParams[] = "%$searchBooking%";
  $bookingsParams[] = "%$searchBooking%";
}
if (!empty($statusFilter)) {
  $bookingsQuery .= " AND b.payment_status = ?";
  $bookingsParams[] = $statusFilter;
}
$bookingsQuery .= " ORDER BY b.id DESC";

try {
  $stmt = $pdo->prepare($bookingsQuery);
  $stmt->execute($bookingsParams);
  $bookings = $stmt->fetchAll(PDO::FETCH_ASSOC);
} catch (PDOException $e) {
  $bookings = [];
}

// Fetch Users with total booking count
$usersQuery = "
    SELECT u.*, COUNT(b.id) AS booking_count 
    FROM users u 
    LEFT JOIN bookings b ON b.user_id = u.id 
    WHERE 1=1
";
$usersParams = [];
if (!empty($searchUser)) {
  $usersQuery .= " AND (u.name LIKE ? OR u.email LIKE ? OR u.mobile LIKE ?)";
  $usersParams[] = "%$searchUser%";
  $usersParams[] = "%$searchUser%";
  $usersParams[] = "%$searchUser%";
}
$usersQuery .= " GROUP BY u.id ORDER BY u.id DESC";

try {
  $stmt = $pdo->prepare($usersQuery);
  $stmt->execute($usersParams);
  $users = $stmt->fetchAll(PDO::FETCH_ASSOC);
} catch (PDOException $e) {
  $users = [];
}

// Fetch Accommodations Pricing Matrix
try {
  $stmt = $pdo->query("SELECT * FROM rooms ORDER BY id ASC");
  $rooms = $stmt->fetchAll(PDO::FETCH_ASSOC);
} catch (PDOException $e) {
  $rooms = [];
}

// Fetch Physical Room Inventory Summary
$roomInventory = get_inventory_summary($pdo);

// SEO Parameters
$pageTitle = 'Administrator Dashboard | Oaks Residency';
$pageDescription = 'Oaks Residency executive administration, booking control, user management, and room vacate center.';
$pageNoIndex = true;

include __DIR__ . '/inc/header.php';
?>

<section class="page-hero page-hero-small" style="background: #0f1219;">
  <div class="page-hero-bg"></div>
  <div class="page-hero-overlay"></div>
  <div class="page-hero-content reveal">
    <p class="hero-sub" style="color: var(--gold);">EXECUTIVE CONTROL PANEL</p>
    <h1>Administrator Dashboard</h1>
    <p>Manage bookings, user accounts, payment transactions, and room inventory vacate operations.</p>
  </div>
</section>

<section class="admin-dashboard-wrapper" style="background: #f4f6f9; padding: 40px 0; min-height: 85vh;">
  <div class="container" style="max-width: 1240px;">

    <!-- Flash Action Notifications -->
    <?php if ($actionMessage): ?>
      <div
        style="background: #e6f6ec; border-left: 4px solid #2a7a4d; color: #1e5636; padding: 14px 20px; border-radius: 10px; margin-bottom: 24px; font-weight: 600; display: flex; align-items: center; justify-content: space-between; box-shadow: 0 4px 15px rgba(0,0,0,0.03);">
        <span>🎉 <?php echo htmlspecialchars($actionMessage); ?></span>
        <button onclick="this.parentElement.remove()"
          style="background:none; border:none; color:inherit; cursor:pointer; font-weight:bold; font-size:1.1rem;">✕</button>
      </div>
    <?php endif; ?>

    <?php if ($actionError): ?>
      <div
        style="background: #fdf2f2; border-left: 4px solid #9b1c1c; color: #9b1c1c; padding: 14px 20px; border-radius: 10px; margin-bottom: 24px; font-weight: 600; display: flex; align-items: center; justify-content: space-between; box-shadow: 0 4px 15px rgba(0,0,0,0.03);">
        <span>⚠️ <?php echo htmlspecialchars($actionError); ?></span>
        <button onclick="this.parentElement.remove()"
          style="background:none; border:none; color:inherit; cursor:pointer; font-weight:bold; font-size:1.1rem;">✕</button>
      </div>
    <?php endif; ?>

    <!-- Navigation Tabs -->
    <div
      style="display: flex; gap: 10px; overflow-x: auto; margin-bottom: 28px; border-bottom: 2px solid rgba(0,0,0,0.06); padding-bottom: 12px;">
      <a href="admin_dashboard.php?tab=overview"
        class="tab-btn <?php echo $activeTab === 'overview' ? 'active' : ''; ?>">📊 Overview</a>
      <a href="admin_dashboard.php?tab=bookings"
        class="tab-btn <?php echo $activeTab === 'bookings' ? 'active' : ''; ?>">🏨 Booking Management
        (<?php echo count($bookings); ?>)</a>
      <a href="admin_dashboard.php?tab=users" class="tab-btn <?php echo $activeTab === 'users' ? 'active' : ''; ?>">👥
        User Management (<?php echo count($users); ?>)</a>
      <a href="admin_dashboard.php?tab=payments"
        class="tab-btn <?php echo $activeTab === 'payments' ? 'active' : ''; ?>">💳 Payment Details & Status</a>
      <a href="admin_dashboard.php?tab=inventory"
        class="tab-btn <?php echo $activeTab === 'inventory' ? 'active' : ''; ?>">🚪 Room Vacate & Inventory</a>
      <a href="admin_dashboard.php?tab=rooms" class="tab-btn <?php echo $activeTab === 'rooms' ? 'active' : ''; ?>">⚙️
        Pricing Matrix</a>
    </div>

    <!-- TAB 1: OVERVIEW METRICS & RECENT BOOKINGS -->
    <?php if ($activeTab === 'overview'): ?>
      <div
        style="display: grid; grid-template-columns: repeat(auto-fit, minmax(220px, 1fr)); gap: 18px; margin-bottom: 35px;">

        <div class="stat-card">
          <div class="stat-icon" style="background: #e0f2fe; color: #0284c7;">💳</div>
          <div>
            <div class="stat-title">Paid Revenue</div>
            <div class="stat-value" style="color: #0284c7;">₹<?php echo number_format($totalRevenue); ?></div>
          </div>
        </div>

        <div class="stat-card">
          <div class="stat-icon" style="background: #fef3c7; color: #d97706;">⏳</div>
          <div>
            <div class="stat-title">Pending Revenue</div>
            <div class="stat-value" style="color: #d97706;">₹<?php echo number_format($pendingRevenue); ?></div>
          </div>
        </div>

        <div class="stat-card">
          <div class="stat-icon" style="background: #dcfce7; color: #16a34a;">🏨</div>
          <div>
            <div class="stat-title">Total Bookings</div>
            <div class="stat-value" style="color: #16a34a;"><?php echo $totalBookings; ?></div>
          </div>
        </div>

        <div class="stat-card">
          <div class="stat-icon" style="background: #f3e8ff; color: #9333ea;">👥</div>
          <div>
            <div class="stat-title">Registered Users</div>
            <div class="stat-value" style="color: #9333ea;"><?php echo $totalUsers; ?></div>
          </div>
        </div>

        <div class="stat-card">
          <div class="stat-icon" style="background: #ecfdf5; color: #059669;">✅</div>
          <div>
            <div class="stat-title">Available Rooms</div>
            <div class="stat-value" style="color: #059669;"><?php echo $availableRoomsCount; ?></div>
          </div>
        </div>

        <div class="stat-card">
          <div class="stat-icon" style="background: #fee2e2; color: #dc2626;">🔒</div>
          <div>
            <div class="stat-title">Occupied Rooms</div>
            <div class="stat-value" style="color: #dc2626;"><?php echo $occupiedRoomsCount; ?></div>
          </div>
        </div>
      </div>

      <!-- Quick Recent Reservations Table -->
      <div
        style="background: #fff; border-radius: 16px; padding: 28px; box-shadow: 0 10px 30px rgba(0,0,0,0.03); border: 1px solid rgba(0,0,0,0.04);">
        <div style="display: flex; justify-content: space-between; align-items: center; margin-bottom: 20px; flex-wrap: wrap; gap: 12px;">
          <h3 style="font-family: var(--font-heading); color: var(--dark); margin: 0; font-size: 1.3rem;">Recent
            Reservations</h3>
          <div style="display: flex; gap: 10px; align-items: center;">
            <button type="button" onclick="document.getElementById('directBookingModal').style.display='flex'" class="btn-primary"
              style="padding: 8px 16px; font-size: 0.85rem; border-radius: 8px; background: linear-gradient(135deg, var(--gold), #5E7116); color: #ffffff; font-weight: 700; cursor: pointer;">➕ Direct / Cash Booking</button>
            <a href="admin_dashboard.php?tab=bookings"
              style="color: var(--gold); text-decoration: none; font-weight: 600; font-size: 0.9rem;">View All Bookings →</a>
          </div>
        </div>

        <?php if (empty($bookings)): ?>
          <p style="color: #777; font-size: 0.9rem; margin: 0; padding: 20px 0; text-align: center;">No bookings recorded
            yet.</p>
        <?php else: ?>
          <div class="table-responsive">
            <table class="admin-table">
              <thead>
                <tr>
                  <th>Booking Ref</th>
                  <th>Guest Name</th>
                  <th>Contact Email</th>
                  <th>Room Type</th>
                  <th>Check-In / Out</th>
                  <th>Amount</th>
                  <th>Payment Status</th>
                  <th>Action</th>
                </tr>
              </thead>
              <tbody>
                <?php foreach (array_slice($bookings, 0, 6) as $b): ?>
                  <tr>
                    <td><strong><?php echo htmlspecialchars($b['booking_reference'] ?? format_booking_ref($b['id'])); ?></strong></td>
                    <td>
                      <strong><?php echo htmlspecialchars($b['name']); ?></strong>
                      <?php if ($b['assigned_rooms']): ?>
                        <br><small style="color: #0369a1; font-weight:600;">Room:
                          <?php echo htmlspecialchars($b['assigned_rooms']); ?></small>
                      <?php endif; ?>
                    </td>
                    <td><?php echo htmlspecialchars($b['email']); ?></td>
                    <td><span class="room-tag"><?php echo htmlspecialchars($b['room_type']); ?></span></td>
                    <td><?php echo htmlspecialchars($b['check_in']); ?> → <?php echo htmlspecialchars($b['check_out']); ?>
                    </td>
                    <td><strong>₹<?php echo number_format($b['total_price']); ?></strong></td>
                    <td>
                      <span class="status-badge status-<?php echo htmlspecialchars($b['payment_status']); ?>">
                        <?php echo strtoupper($b['payment_status']); ?>
                      </span>
                    </td>
                    <td>
                      <?php if ($b['payment_status'] === 'paid'): ?>
                        <form action="admin_dashboard.php?tab=overview" method="POST"
                          onsubmit="return confirm('Submit vacate for Booking <?php echo htmlspecialchars($b['booking_reference'] ?? format_booking_ref($b['id'])); ?>? Room status will become 1 (Available) and booking ID will be cleared.');"
                          style="margin:0;">
                          <input type="hidden" name="action" value="vacate_room">
                          <input type="hidden" name="booking_id" value="<?php echo $b['id']; ?>">
                          <button type="submit" class="btn-vacate-sm">🚪 Submit Vacate</button>
                        </form>
                      <?php else: ?>
                        <span style="color:#888; font-size:0.8rem;">N/A</span>
                      <?php endif; ?>
                    </td>
                  </tr>
                <?php endforeach; ?>
              </tbody>
            </table>
          </div>
        <?php endif; ?>
      </div>

      <!-- TAB 2: BOOKING MANAGEMENT SECTION -->
    <?php elseif ($activeTab === 'bookings'): ?>
      <div
        style="background: #fff; border-radius: 16px; padding: 28px; box-shadow: 0 10px 30px rgba(0,0,0,0.03); border: 1px solid rgba(0,0,0,0.04);">

        <div
          style="display: flex; flex-wrap: wrap; justify-content: space-between; align-items: center; gap: 16px; margin-bottom: 24px;">
          <div>
            <h2 style="font-family: var(--font-heading); font-size: 1.6rem; color: var(--dark); margin: 0;">Booking
              Management</h2>
            <p style="color: #666; font-size: 0.88rem; margin: 4px 0 0 0;">Full management control over all guest
              reservations, payment status updates, and room vacate processing.</p>
          </div>

          <!-- Search & Filter Controls -->
          <div style="display: flex; gap: 10px; flex-wrap: wrap; align-items: center;">
            <button type="button" onclick="document.getElementById('directBookingModal').style.display='flex'" class="btn-primary"
              style="padding: 9px 18px; font-size: 0.88rem; border-radius: 8px; background: linear-gradient(135deg, var(--gold), #5E7116); color: #ffffff; font-weight: 700; cursor: pointer;">➕ Direct / Cash Booking</button>
            <form action="admin_dashboard.php" method="GET"
              style="display: flex; gap: 10px; flex-wrap: wrap; align-items: center; margin: 0;">
            <input type="hidden" name="tab" value="bookings">
            <input type="text" name="search_booking" value="<?php echo htmlspecialchars($searchBooking); ?>"
              placeholder="Search name, email, room, ID..."
              style="padding: 9px 14px; border: 1px solid #ddd; border-radius: 8px; font-size: 0.88rem; outline: none; min-width: 220px;">
            <select name="status_filter"
              style="padding: 9px 14px; border: 1px solid #ddd; border-radius: 8px; font-size: 0.88rem; outline: none;">
              <option value="">All Statuses</option>
              <option value="paid" <?php echo $statusFilter === 'paid' ? 'selected' : ''; ?>>Paid</option>
              <option value="pending" <?php echo $statusFilter === 'pending' ? 'selected' : ''; ?>>Pending</option>
              <option value="cancelled" <?php echo $statusFilter === 'cancelled' ? 'selected' : ''; ?>>Cancelled</option>
            </select>
            <button type="submit" class="btn-primary"
              style="padding: 9px 18px; font-size: 0.88rem; border-radius: 8px;">Filter</button>
            <?php if (!empty($searchBooking) || !empty($statusFilter)): ?>
              <a href="admin_dashboard.php?tab=bookings"
                style="padding: 9px 14px; border: 1px solid #ccc; border-radius: 8px; text-decoration: none; color: #555; font-size: 0.88rem;">Reset</a>
            <?php endif; ?>
          </form>
          </div>
        </div>

        <?php if (empty($bookings)): ?>
          <p style="color: #777; padding: 30px 0; text-align: center;">No bookings matching your criteria.</p>
        <?php else: ?>
          <div class="table-responsive">
            <table class="admin-table">
              <thead>
                <tr>
                  <th>Booking Ref</th>
                  <th>Guest Details</th>
                  <th>Room Info</th>
                  <th>Guests</th>
                  <th>Stay Dates</th>
                  <th>Total Amount</th>
                  <th>Payment Status</th>
                  <th>Payment Ref</th>
                  <th>Full Control Actions</th>
                </tr>
              </thead>
              <tbody>
                <?php foreach ($bookings as $b): ?>
                  <tr>
                    <td><strong><?php echo htmlspecialchars($b['booking_reference'] ?? format_booking_ref($b['id'])); ?></strong><br><small
                        style="color:#888;"><?php echo date('M d, Y', strtotime($b['created_at'])); ?></small></td>
                    <td>
                      <strong><?php echo htmlspecialchars($b['name']); ?></strong><br>
                      <small style="color: #555;">✉️ <?php echo htmlspecialchars($b['email']); ?></small>
                      <?php if ($b['user_account_name']): ?>
                        <br><small style="color: #0369a1;">User:
                          <?php echo htmlspecialchars($b['user_account_name']); ?></small>
                      <?php endif; ?>
                    </td>
                    <td>
                      <span class="room-tag"><?php echo htmlspecialchars($b['room_type']); ?></span>
                      <?php if ($b['assigned_rooms']): ?>
                        <br><small style="color: #15803d; font-weight:600;">Room #:
                          <?php echo htmlspecialchars($b['assigned_rooms']); ?></small>
                      <?php endif; ?>
                    </td>
                    <td><?php echo htmlspecialchars($b['guests']); ?> Guest(s)</td>
                    <td>
                      <?php echo htmlspecialchars($b['check_in']); ?><br>
                      <span style="color:#888;">to</span> <?php echo htmlspecialchars($b['check_out']); ?>
                    </td>
                    <td><strong
                        style="color: #047857; font-size: 1rem;">₹<?php echo number_format($b['total_price']); ?></strong>
                    </td>
                    <td>
                      <!-- Payment Status Changer -->
                      <form action="admin_dashboard.php?tab=bookings" method="POST" style="margin: 0;">
                        <input type="hidden" name="action" value="update_booking_status">
                        <input type="hidden" name="booking_id" value="<?php echo $b['id']; ?>">
                        <select name="payment_status" onchange="this.form.submit()"
                          class="status-select status-select-<?php echo htmlspecialchars($b['payment_status']); ?>">
                          <option value="pending" <?php echo $b['payment_status'] === 'pending' ? 'selected' : ''; ?>>PENDING
                          </option>
                          <option value="paid" <?php echo $b['payment_status'] === 'paid' ? 'selected' : ''; ?>>PAID</option>
                          <option value="cancelled" <?php echo $b['payment_status'] === 'cancelled' ? 'selected' : ''; ?>>
                            CANCELLED</option>
                        </select>
                      </form>
                    </td>
                    <td>
                      <?php if ($b['razorpay_payment_id']): ?>
                        <small style="font-family: monospace; color: #475569; display:block;">Pay ID:
                          <?php echo htmlspecialchars($b['razorpay_payment_id']); ?></small>
                        <small style="font-family: monospace; color: #94a3b8; display:block;">Ord ID:
                          <?php echo htmlspecialchars($b['razorpay_order_id']); ?></small>
                      <?php else: ?>
                        <span style="color:#aaa; font-size:0.8rem;">Manual / Offline</span>
                      <?php endif; ?>
                    </td>
                    <td>
                      <div style="display:flex; gap:6px; flex-wrap:wrap; align-items:center;">
                        <!-- Submit Vacate Button -->
                        <?php if ($b['payment_status'] === 'paid'): ?>
                          <form action="admin_dashboard.php?tab=bookings" method="POST"
                            onsubmit="return confirm('Submit vacate for Booking <?php echo htmlspecialchars($b['booking_reference'] ?? format_booking_ref($b['id'])); ?>? This will set room inventory status to 1 (Available) and current_booking_id to NULL.');"
                            style="margin: 0;">
                            <input type="hidden" name="action" value="vacate_room">
                            <input type="hidden" name="booking_id" value="<?php echo $b['id']; ?>">
                            <button type="submit" class="btn-vacate-sm"
                              title="Vacate Room (Status -> 1, current_booking_id -> NULL)">🚪 Submit Vacate</button>
                          </form>
                        <?php endif; ?>

                        <!-- Delete Booking Button -->
                        <form action="admin_dashboard.php?tab=bookings" method="POST"
                          onsubmit="return confirm('Are you sure you want to PERMANENTLY delete Booking <?php echo htmlspecialchars($b['booking_reference'] ?? format_booking_ref($b['id'])); ?>?');"
                          style="margin: 0;">
                          <input type="hidden" name="action" value="delete_booking">
                          <input type="hidden" name="booking_id" value="<?php echo $b['id']; ?>">
                          <button type="submit" class="btn-danger-sm" title="Delete Booking">🗑️ Delete</button>
                        </form>
                      </div>
                    </td>
                  </tr>
                <?php endforeach; ?>
              </tbody>
            </table>
          </div>
        <?php endif; ?>
      </div>

      <!-- TAB 3: USER MANAGEMENT SECTION -->
    <?php elseif ($activeTab === 'users'): ?>
      <div
        style="background: #fff; border-radius: 16px; padding: 28px; box-shadow: 0 10px 30px rgba(0,0,0,0.03); border: 1px solid rgba(0,0,0,0.04);">

        <div
          style="display: flex; flex-wrap: wrap; justify-content: space-between; align-items: center; gap: 16px; margin-bottom: 24px;">
          <div>
            <h2 style="font-family: var(--font-heading); font-size: 1.6rem; color: var(--dark); margin: 0;">User Account
              Management</h2>
            <p style="color: #666; font-size: 0.88rem; margin: 4px 0 0 0;">View registered guest accounts, create new
              accounts, manage access roles, and clean up inactive users.</p>
          </div>

          <div style="display: flex; gap: 10px; flex-wrap: wrap;">
            <button onclick="document.getElementById('addUserModal').style.display='flex'" class="btn-primary"
              style="padding: 9px 18px; font-size: 0.88rem; border-radius: 8px;">➕ Add New User</button>
            <form action="admin_dashboard.php" method="GET" style="display: flex; gap: 8px;">
              <input type="hidden" name="tab" value="users">
              <input type="text" name="search_user" value="<?php echo htmlspecialchars($searchUser); ?>"
                placeholder="Search name, email, phone..."
                style="padding: 9px 14px; border: 1px solid #ddd; border-radius: 8px; font-size: 0.88rem; outline: none; min-width: 200px;">
              <button type="submit" class="btn-primary"
                style="padding: 9px 16px; font-size: 0.88rem; border-radius: 8px;">Search</button>
              <?php if (!empty($searchUser)): ?>
                <a href="admin_dashboard.php?tab=users"
                  style="padding: 9px 14px; border: 1px solid #ccc; border-radius: 8px; text-decoration: none; color: #555; font-size: 0.88rem;">Reset</a>
              <?php endif; ?>
            </form>
          </div>
        </div>

        <?php if (empty($users)): ?>
          <p style="color: #777; padding: 30px 0; text-align: center;">No registered users found matching your search.</p>
        <?php else: ?>
          <div class="table-responsive">
            <table class="admin-table">
              <thead>
                <tr>
                  <th>User ID</th>
                  <th>Full Name</th>
                  <th>Email Address</th>
                  <th>Mobile Number</th>
                  <th>Role</th>
                  <th>Bookings Created</th>
                  <th>Registration Date</th>
                  <th>Role Management</th>
                  <th>Action</th>
                </tr>
              </thead>
              <tbody>
                <?php foreach ($users as $u): ?>
                  <tr>
                    <td>#USR-<?php echo $u['id']; ?></td>
                    <td><strong><?php echo htmlspecialchars($u['name']); ?></strong></td>
                    <td><?php echo htmlspecialchars($u['email']); ?></td>
                    <td><?php echo htmlspecialchars($u['mobile']); ?></td>
                    <td>
                      <span class="role-badge role-<?php echo htmlspecialchars($u['role']); ?>">
                        <?php echo strtoupper($u['role']); ?>
                      </span>
                    </td>
                    <td><strong><?php echo $u['booking_count']; ?></strong> booking(s)</td>
                    <td><?php echo date('M d, Y', strtotime($u['created_at'])); ?></td>
                    <td>
                      <form action="admin_dashboard.php?tab=users" method="POST" style="margin: 0;">
                        <input type="hidden" name="action" value="update_user_role">
                        <input type="hidden" name="user_id" value="<?php echo $u['id']; ?>">
                        <select name="role" onchange="this.form.submit()"
                          style="padding: 6px 10px; border-radius: 6px; border: 1px solid #ccc; font-size: 0.82rem; font-weight:600;">
                          <option value="user" <?php echo $u['role'] === 'user' ? 'selected' : ''; ?>>Standard User</option>
                          <option value="admin" <?php echo $u['role'] === 'admin' ? 'selected' : ''; ?>>Administrator</option>
                        </select>
                      </form>
                    </td>
                    <td>
                      <?php if ($u['id'] !== intval($_SESSION['user']['id'])): ?>
                        <form action="admin_dashboard.php?tab=users" method="POST"
                          onsubmit="return confirm('Are you sure you want to delete user account <?php echo htmlspecialchars($u['name']); ?>?');"
                          style="margin: 0;">
                          <input type="hidden" name="action" value="delete_user">
                          <input type="hidden" name="user_id" value="<?php echo $u['id']; ?>">
                          <button type="submit" class="btn-danger-sm">🗑️ Delete</button>
                        </form>
                      <?php else: ?>
                        <span style="color: #999; font-size: 0.82rem; font-style: italic;">(Active You)</span>
                      <?php endif; ?>
                    </td>
                  </tr>
                <?php endforeach; ?>
              </tbody>
            </table>
          </div>
        <?php endif; ?>

      </div>

      <!-- Add User Modal Dialog -->
      <div id="addUserModal"
        style="display: none; position: fixed; inset: 0; background: rgba(0,0,0,0.5); z-index: 9999; align-items: center; justify-content: center; padding: 20px;">
        <div
          style="background: #fff; border-radius: 16px; padding: 30px; width: 100%; max-width: 480px; box-shadow: 0 20px 50px rgba(0,0,0,0.2);">
          <div style="display: flex; justify-content: space-between; align-items: center; margin-bottom: 20px;">
            <h3 style="font-family: var(--font-heading); margin: 0; color: var(--dark);">Create New User Account</h3>
            <button onclick="document.getElementById('addUserModal').style.display='none'"
              style="background:none; border:none; font-size:1.4rem; cursor:pointer; color:#777;">✕</button>
          </div>

          <form action="admin_dashboard.php?tab=users" method="POST"
            style="display: flex; flex-direction: column; gap: 14px;">
            <input type="hidden" name="action" value="add_user">

            <div>
              <label style="font-size: 0.8rem; font-weight: 600; color: #555; display: block; margin-bottom: 4px;">Full
                Name</label>
              <input type="text" name="user_name" required placeholder="John Doe"
                style="width: 100%; padding: 9px 12px; border: 1px solid #ddd; border-radius: 8px;">
            </div>

            <div>
              <label style="font-size: 0.8rem; font-weight: 600; color: #555; display: block; margin-bottom: 4px;">Email
                Address</label>
              <input type="email" name="user_email" required placeholder="john@example.com"
                style="width: 100%; padding: 9px 12px; border: 1px solid #ddd; border-radius: 8px;">
            </div>

            <div>
              <label style="font-size: 0.8rem; font-weight: 600; color: #555; display: block; margin-bottom: 4px;">Mobile
                Phone</label>
              <input type="text" name="user_mobile" required placeholder="9876543210"
                style="width: 100%; padding: 9px 12px; border: 1px solid #ddd; border-radius: 8px;">
            </div>

            <div>
              <label
                style="font-size: 0.8rem; font-weight: 600; color: #555; display: block; margin-bottom: 4px;">Password</label>
              <input type="password" name="user_password" required placeholder="••••••••"
                style="width: 100%; padding: 9px 12px; border: 1px solid #ddd; border-radius: 8px;">
            </div>

            <div>
              <label style="font-size: 0.8rem; font-weight: 600; color: #555; display: block; margin-bottom: 4px;">Account
                Role</label>
              <select name="user_role"
                style="width: 100%; padding: 9px 12px; border: 1px solid #ddd; border-radius: 8px;">
                <option value="user">Standard User</option>
                <option value="admin">Administrator</option>
              </select>
            </div>

            <div style="display: flex; gap: 10px; justify-content: flex-end; margin-top: 10px;">
              <button type="button" onclick="document.getElementById('addUserModal').style.display='none'"
                style="padding: 9px 16px; border: 1px solid #ccc; border-radius: 8px; background: #fff; cursor: pointer;">Cancel</button>
              <button type="submit" class="btn-primary" style="padding: 9px 20px; border-radius: 8px;">Create
                Account</button>
            </div>
          </form>
        </div>
      </div>

      <!-- TAB 4: PAYMENT DETAILS & STATUS SECTION -->
    <?php elseif ($activeTab === 'payments'): ?>
      <div
        style="background: #fff; border-radius: 16px; padding: 28px; box-shadow: 0 10px 30px rgba(0,0,0,0.03); border: 1px solid rgba(0,0,0,0.04);">
        <h2 style="font-family: var(--font-heading); font-size: 1.6rem; color: var(--dark); margin-bottom: 8px;">Payment
          Details & Audit Trail</h2>
        <p style="color: #666; font-size: 0.88rem; margin-bottom: 24px;">View online payment gateway transaction tokens,
          signatures, amounts, and manage payment confirmation statuses.</p>

        <div class="table-responsive">
          <table class="admin-table">
            <thead>
              <tr>
                <th>Booking Ref</th>
                <th>Payer Name & Email</th>
                <th>Room Type & Dates</th>
                <th>Total Amount</th>
                <th>Payment Status</th>
                <th>Razorpay Order ID</th>
                <th>Razorpay Payment ID</th>
                <th>Signature Check</th>
                <th>Status Control</th>
              </tr>
            </thead>
            <tbody>
              <?php foreach ($bookings as $b): ?>
                <tr>
                  <td><strong><?php echo htmlspecialchars($b['booking_reference'] ?? format_booking_ref($b['id'])); ?></strong></td>
                  <td>
                    <strong><?php echo htmlspecialchars($b['name']); ?></strong><br>
                    <small style="color: #666;"><?php echo htmlspecialchars($b['email']); ?></small>
                  </td>
                  <td>
                    <span class="room-tag"><?php echo htmlspecialchars($b['room_type']); ?></span><br>
                    <small style="color: #777;"><?php echo htmlspecialchars($b['check_in']); ?> →
                      <?php echo htmlspecialchars($b['check_out']); ?></small>
                  </td>
                  <td><strong
                      style="color: #047857; font-size: 1rem;">₹<?php echo number_format($b['total_price']); ?></strong>
                  </td>
                  <td>
                    <span class="status-badge status-<?php echo htmlspecialchars($b['payment_status']); ?>">
                      <?php echo strtoupper($b['payment_status']); ?>
                    </span>
                  </td>
                  <td><code
                      style="font-size:0.8rem; background:#f1f5f9; padding:3px 6px; border-radius:4px;"><?php echo $b['razorpay_order_id'] ? htmlspecialchars($b['razorpay_order_id']) : 'N/A'; ?></code>
                  </td>
                  <td><code
                      style="font-size:0.8rem; background:#f1f5f9; padding:3px 6px; border-radius:4px;"><?php echo $b['razorpay_payment_id'] ? htmlspecialchars($b['razorpay_payment_id']) : 'N/A'; ?></code>
                  </td>
                  <td>
                    <?php if ($b['razorpay_signature']): ?>
                      <span style="color:#15803d; font-weight:600; font-size:0.8rem;">Verified ✓</span>
                    <?php else: ?>
                      <span style="color:#94a3b8; font-size:0.8rem;">Manual / None</span>
                    <?php endif; ?>
                  </td>
                  <td>
                    <form action="admin_dashboard.php?tab=payments" method="POST" style="margin: 0;">
                      <input type="hidden" name="action" value="update_booking_status">
                      <input type="hidden" name="booking_id" value="<?php echo $b['id']; ?>">
                      <select name="payment_status" onchange="this.form.submit()"
                        class="status-select status-select-<?php echo htmlspecialchars($b['payment_status']); ?>">
                        <option value="pending" <?php echo $b['payment_status'] === 'pending' ? 'selected' : ''; ?>>PENDING
                        </option>
                        <option value="paid" <?php echo $b['payment_status'] === 'paid' ? 'selected' : ''; ?>>PAID</option>
                        <option value="cancelled" <?php echo $b['payment_status'] === 'cancelled' ? 'selected' : ''; ?>>
                          CANCELLED</option>
                      </select>
                    </form>
                  </td>
                </tr>
              <?php endforeach; ?>
            </tbody>
          </table>
        </div>
      </div>

      <!-- TAB 5: ROOM INVENTORY & VACATE PROCESS SECTION -->
    <?php elseif ($activeTab === 'inventory'): ?>
      <div
        style="background:#fff; border-radius:16px; padding:28px; box-shadow:0 10px 30px rgba(0,0,0,0.03); border:1px solid rgba(0,0,0,0.04);">
        <div
          style="display:flex; justify-content:space-between; align-items:center; margin-bottom:20px; flex-wrap:wrap; gap:12px;">
          <div>
            <h2 style="font-family:var(--font-heading); font-size:1.6rem; color:var(--dark); margin:0;">🚪 Room Inventory
              & Vacate Processing</h2>
          </div>
        </div>

        <?php
        // Count inventory summary
        $invSummary = [];
        foreach ($roomInventory as $inv) {
          $t = $inv['room_type'];
          if (!isset($invSummary[$t]))
            $invSummary[$t] = ['available' => 0, 'locked' => 0, 'occupied' => 0, 'total' => 0];
          $invSummary[$t]['total']++;
          if ($inv['status'] == 1)
            $invSummary[$t]['available']++;
          elseif ($inv['status'] == 2)
            $invSummary[$t]['locked']++;
          else
            $invSummary[$t]['occupied']++;
        }
        ?>

        <!-- Live Summary Cards -->
        <div
          style="display:grid; grid-template-columns:repeat(auto-fit, minmax(200px, 1fr)); gap:14px; margin-bottom:28px;">
          <?php foreach ($invSummary as $type => $s): ?>
            <div style="border:1px solid #e8e4da; border-radius:12px; padding:16px; background: #fcfcf9;">
              <div
                style="font-weight:700; color:var(--dark); font-size:0.95rem; margin-bottom:8px; border-left:3px solid var(--gold); padding-left:8px;">
                <?php echo htmlspecialchars($type); ?></div>
              <div style="font-size:0.82rem; display:flex; flex-direction:column; gap:4px;">
                <span style="color:#15803d; font-weight:600;">✅ Available: <strong><?php echo $s['available']; ?></strong> /
                  <?php echo $s['total']; ?></span>
                <?php if ($s['locked'] > 0): ?><span style="color:#b45309;">⏳ Payment Pending:
                    <strong><?php echo $s['locked']; ?></strong></span><?php endif; ?>
                <?php if ($s['occupied'] > 0): ?><span style="color:#0369a1; font-weight:600;">🔒 Occupied:
                    <strong><?php echo $s['occupied']; ?></strong></span><?php endif; ?>
              </div>
            </div>
          <?php endforeach; ?>
        </div>

        <!-- Inventory Detail Table with Submit Vacate Action -->
        <div class="table-responsive">
          <table class="admin-table">
            <thead>
              <tr>
                <th>Room #</th>
                <th>Room Type</th>
                <th>Current Guest</th>
                <th>Booking Ref ID</th>
                <th>Check-In</th>
                <th>Check-Out</th>
                <th>Lock Expiry</th>
                <th>Vacate Control Action</th>
              </tr>
            </thead>
            <tbody>
              <?php foreach ($roomInventory as $inv): ?>
                <tr>
                  <td><strong
                      style="font-size:1.05rem; color:var(--dark);"><?php echo htmlspecialchars($inv['room_number']); ?></strong>
                  </td>
                  <td><span class="room-tag"><?php echo htmlspecialchars($inv['room_type']); ?></span></td>
                  <td>
                    <?php echo $inv['guest_name'] ? '<strong>' . htmlspecialchars($inv['guest_name']) . '</strong>' : '—'; ?>
                  </td>
                  <td><?php echo $inv['current_booking_id'] ? htmlspecialchars(format_booking_ref($inv['current_booking_id'])) : 'NULL'; ?></td>
                  <td><?php echo $inv['check_in'] ? htmlspecialchars($inv['check_in']) : '—'; ?></td>
                  <td><?php echo $inv['check_out'] ? htmlspecialchars($inv['check_out']) : '—'; ?></td>
                  <td style="font-size:0.8rem; color:#666;">
                    <?php echo $inv['lock_expires_at'] ? htmlspecialchars($inv['lock_expires_at']) : '—'; ?>
                  </td>
                  <td>
                    <?php if ($inv['status'] == 0 || $inv['current_booking_id']): ?>
                      <form action="admin_dashboard.php?tab=inventory" method="POST"
                        onsubmit="return confirm('Confirm vacate for Room <?php echo htmlspecialchars($inv['room_number']); ?>? Status will be updated to 1 (Available) and current_booking_id set to NULL.');">
                        <input type="hidden" name="action" value="vacate_room">
                        <input type="hidden" name="inventory_id" value="<?php echo (int) $inv['id']; ?>">
                        <?php if ($inv['current_booking_id']): ?>
                          <input type="hidden" name="booking_id" value="<?php echo (int) $inv['current_booking_id']; ?>">
                        <?php endif; ?>
                        <button type="submit" class="btn-vacate-sm" style="padding:6px 14px; font-size:0.82rem;">🚪 Submit
                          Vacate</button>
                      </form>
                    <?php elseif ($inv['status'] == 1): ?>
                      <span style="color:#059669; font-size:0.8rem; font-weight:600;">✓ Ready for Guests</span>
                    <?php else: ?>
                      <span style="color:#b45309; font-size:0.8rem;">Awaiting Checkout/Payment</span>
                    <?php endif; ?>
                  </td>
                </tr>
              <?php endforeach; ?>
              <?php if (empty($roomInventory)): ?>
                <tr>
                  <td colspan="8" style="text-align:center; color:#777; padding:30px;">No inventory items found. Please run
                    <a href="setup.php">setup.php</a> to seed room inventory.</td>
                </tr>
              <?php endif; ?>
            </tbody>
          </table>
        </div>
      </div>
    <?php endif; ?>

    <!-- TAB 6: ROOM PRICING MATRIX -->
    <?php if ($activeTab === 'rooms'): ?>
      <div
        style="background: #fff; border-radius: 16px; padding: 28px; box-shadow: 0 10px 30px rgba(0,0,0,0.03); border: 1px solid rgba(0,0,0,0.04);">
        <h2 style="font-family: var(--font-heading); font-size: 1.6rem; color: var(--dark); margin-bottom: 8px;">
          Accommodations Pricing Matrix</h2>
        <p style="color: #666; font-size: 0.88rem; margin-bottom: 24px;">Update nightly room rates based on single,
          double, or triple occupancy tiers. Leave blank to disable an occupancy option.</p>

        <div style="display: flex; flex-direction: column; gap: 20px;">
          <?php foreach ($rooms as $room): ?>
            <div style="padding: 20px; border-radius: 12px; background: #fafafa; border: 1px solid rgba(0,0,0,0.06);">
              <h3
                style="font-family: var(--font-heading); font-size: 1.3rem; color: var(--dark); margin-bottom: 16px; border-left: 3px solid var(--gold); padding-left: 10px;">
                <?php echo htmlspecialchars($room['room_name']); ?>
              </h3>

              <form action="admin_dashboard.php?tab=rooms" method="POST"
                style="display: flex; flex-direction: column; gap: 14px;">
                <input type="hidden" name="action" value="update_room_pricing">
                <input type="hidden" name="room_id" value="<?php echo $room['id']; ?>">

                <div style="display: grid; grid-template-columns: repeat(auto-fit, minmax(180px, 1fr)); gap: 16px;">
                  <div>
                    <label
                      style="font-size: 0.78rem; font-weight: 600; color: #666; text-transform: uppercase; display: block; margin-bottom: 4px;">Single
                      Occupancy</label>
                    <div style="position: relative; display: flex; align-items: center;">
                      <span style="position: absolute; left: 12px; color: #777;">₹</span>
                      <input name="price_single" type="number" step="0.01" min="1" placeholder="N/A"
                        value="<?php echo ($room['price_single'] !== null) ? htmlspecialchars($room['price_single']) : ''; ?>"
                        style="padding: 8px 12px 8px 26px; width: 100%; border: 1px solid #ddd; border-radius: 8px; outline: none;">
                    </div>
                  </div>

                  <div>
                    <label
                      style="font-size: 0.78rem; font-weight: 600; color: #666; text-transform: uppercase; display: block; margin-bottom: 4px;">Double
                      Occupancy</label>
                    <div style="position: relative; display: flex; align-items: center;">
                      <span style="position: absolute; left: 12px; color: #777;">₹</span>
                      <input name="price_double" type="number" step="0.01" min="1" placeholder="N/A"
                        value="<?php echo ($room['price_double'] !== null) ? htmlspecialchars($room['price_double']) : ''; ?>"
                        style="padding: 8px 12px 8px 26px; width: 100%; border: 1px solid #ddd; border-radius: 8px; outline: none;">
                    </div>
                  </div>

                  <div>
                    <label
                      style="font-size: 0.78rem; font-weight: 600; color: #666; text-transform: uppercase; display: block; margin-bottom: 4px;">Triple
                      Occupancy</label>
                    <div style="position: relative; display: flex; align-items: center;">
                      <span style="position: absolute; left: 12px; color: #777;">₹</span>
                      <input name="price_triple" type="number" step="0.01" min="1" placeholder="N/A"
                        value="<?php echo ($room['price_triple'] !== null) ? htmlspecialchars($room['price_triple']) : ''; ?>"
                        style="padding: 8px 12px 8px 26px; width: 100%; border: 1px solid #ddd; border-radius: 8px; outline: none;">
                    </div>
                  </div>
                </div>

                <div style="display: flex; justify-content: flex-end;">
                  <button type="submit" class="btn-primary"
                    style="padding: 8px 20px; font-size: 0.85rem; border-radius: 8px;">Save Pricing</button>
                </div>
              </form>
            </div>
          <?php endforeach; ?>
        </div>
      </div>
    <?php endif; ?>

  </div>
</section>

<!-- Custom Styling for Admin Control Center -->
<style>
  .tab-btn {
    padding: 10px 18px;
    background: #fff;
    border: 1px solid rgba(0, 0, 0, 0.08);
    border-radius: 10px;
    color: #444;
    text-decoration: none;
    font-weight: 500;
    font-size: 0.88rem;
    white-space: nowrap;
    transition: all 0.3s ease;
  }

  .tab-btn:hover,
  .tab-btn.active {
    background: var(--gold);
    color: #ffffff;
    font-weight: 700;
    border-color: var(--gold);
    transform: translateY(-1px);
    box-shadow: 0 4px 12px rgba(117, 141, 28, 0.25);
  }

  .stat-card {
    background: #fff;
    border-radius: 14px;
    padding: 20px;
    display: flex;
    align-items: center;
    gap: 14px;
    box-shadow: 0 8px 24px rgba(0, 0, 0, 0.03);
    border: 1px solid rgba(0, 0, 0, 0.04);
  }

  .stat-icon {
    width: 48px;
    height: 48px;
    border-radius: 12px;
    display: flex;
    align-items: center;
    justify-content: center;
    font-size: 1.4rem;
    flex-shrink: 0;
  }

  .stat-title {
    font-size: 0.78rem;
    color: #666;
    text-transform: uppercase;
    font-weight: 600;
    letter-spacing: 0.5px;
  }

  .stat-value {
    font-family: var(--font-heading);
    font-size: 1.5rem;
    font-weight: 700;
    margin-top: 2px;
  }

  .admin-table {
    width: 100%;
    border-collapse: collapse;
    margin-top: 8px;
    font-size: 0.88rem;
  }

  .admin-table th {
    background: #f8fafc;
    padding: 12px 14px;
    text-align: left;
    font-weight: 600;
    color: #475569;
    border-bottom: 2px solid #e2e8f0;
    white-space: nowrap;
  }

  .admin-table td {
    padding: 13px 14px;
    border-bottom: 1px solid #f1f5f9;
    color: #334155;
    vertical-align: middle;
  }

  .room-tag {
    background: #f1f5f9;
    color: #334155;
    padding: 3px 8px;
    border-radius: 6px;
    font-size: 0.78rem;
    font-weight: 600;
  }

  .status-badge {
    display: inline-block;
    padding: 4px 10px;
    border-radius: 20px;
    font-size: 0.75rem;
    font-weight: 700;
    letter-spacing: 0.5px;
  }

  .status-paid {
    background: #dcfce7;
    color: #15803d;
  }

  .status-pending {
    background: #fef3c7;
    color: #b45309;
  }

  .status-cancelled {
    background: #fee2e2;
    color: #b91c1c;
  }

  .role-badge {
    display: inline-block;
    padding: 3px 8px;
    border-radius: 6px;
    font-size: 0.75rem;
    font-weight: 600;
  }

  .role-admin {
    background: #f3e8ff;
    color: #7e22ce;
  }

  .role-user {
    background: #e0f2fe;
    color: #0369a1;
  }

  .status-select {
    padding: 6px 10px;
    border-radius: 8px;
    font-weight: 700;
    font-size: 0.78rem;
    border: 1px solid #ddd;
    outline: none;
    cursor: pointer;
  }

  .status-select-paid {
    background: #dcfce7;
    color: #15803d;
    border-color: #86efac;
  }

  .status-select-pending {
    background: #fef3c7;
    color: #b45309;
    border-color: #fde047;
  }

  .status-select-cancelled {
    background: #fee2e2;
    color: #b91c1c;
    border-color: #fca5a5;
  }

  .btn-danger-sm {
    background: #ef4444;
    color: #fff;
    border: none;
    padding: 5px 11px;
    border-radius: 6px;
    font-size: 0.78rem;
    font-weight: 600;
    cursor: pointer;
    transition: background 0.2s;
  }

  .btn-danger-sm:hover {
    background: #dc2626;
  }

  .btn-vacate-sm {
    background: #0284c7;
    color: #fff;
    border: none;
    padding: 5px 11px;
    border-radius: 6px;
    font-size: 0.78rem;
    font-weight: 600;
    cursor: pointer;
    transition: background 0.2s;
  }

  .btn-vacate-sm:hover {
    background: #0369a1;
  }

  .admin-modal-grid {
    display: grid;
    grid-template-columns: 1fr 1fr;
    gap: 14px;
  }

  @media (max-width: 576px) {
    .admin-modal-grid {
      grid-template-columns: 1fr !important;
    }
  }
</style>

<!-- Direct Walk-In / Cash Booking Modal -->
<div id="directBookingModal" style="display: none; position: fixed; inset: 0; background: rgba(0,0,0,0.65); backdrop-filter: blur(4px); z-index: 99999; align-items: center; justify-content: center; padding: 20px; overflow-y: auto;">
  <div style="background: #fff; border-radius: 20px; padding: 32px; width: 100%; max-width: 580px; box-shadow: 0 25px 60px rgba(0,0,0,0.3); border: 1px solid rgba(0,0,0,0.08); max-height: 90vh; overflow-y: auto;">
    <div style="display: flex; justify-content: space-between; align-items: center; margin-bottom: 22px; border-bottom: 1px solid #eee; padding-bottom: 14px;">
      <div>
        <h3 style="font-family: var(--font-heading); margin: 0; color: var(--dark); font-size: 1.4rem;">🏨 Direct Walk-In / Cash Booking</h3>
        <p style="margin: 4px 0 0 0; color: #666; font-size: 0.84rem;">Create immediate reservation for walk-in guests at counter.</p>
      </div>
      <button type="button" onclick="document.getElementById('directBookingModal').style.display='none'" style="background:none; border:none; font-size:1.6rem; cursor:pointer; color:#777;">✕</button>
    </div>

    <form action="admin_dashboard.php?tab=bookings" method="POST" style="display: flex; flex-direction: column; gap: 16px;">
      <input type="hidden" name="action" value="admin_direct_booking">

      <div class="admin-modal-grid">
        <div>
          <label style="font-size: 0.8rem; font-weight: 700; color: #444; display: block; margin-bottom: 5px;">Guest Full Name *</label>
          <input type="text" name="guest_name" required placeholder="e.g. Rahul Sharma" style="width: 100%; padding: 10px 14px; border: 1.5px solid #ddd; border-radius: 8px; font-size: 0.9rem; outline: none; box-sizing: border-box;">
        </div>
        <div>
          <label style="font-size: 0.8rem; font-weight: 700; color: #444; display: block; margin-bottom: 5px;">Mobile Number</label>
          <input type="tel" name="guest_mobile" placeholder="e.g. 9876543210" style="width: 100%; padding: 10px 14px; border: 1.5px solid #ddd; border-radius: 8px; font-size: 0.9rem; outline: none; box-sizing: border-box;">
        </div>
      </div>

      <div>
        <label style="font-size: 0.8rem; font-weight: 700; color: #444; display: block; margin-bottom: 5px;">Email Address <span style="font-weight:400; color:#888;">(Optional)</span></label>
        <input type="email" name="guest_email" value="walkin@oaksresidency.com" style="width: 100%; padding: 10px 14px; border: 1.5px solid #ddd; border-radius: 8px; font-size: 0.9rem; outline: none; box-sizing: border-box;">
      </div>

      <div class="admin-modal-grid">
        <div>
          <label style="font-size: 0.8rem; font-weight: 700; color: #444; display: block; margin-bottom: 5px;">Room Category *</label>
          <select name="room_type" id="directRoomType" onchange="calcDirectTotal()" style="width: 100%; padding: 10px 14px; border: 1.5px solid #ddd; border-radius: 8px; font-size: 0.9rem; outline: none; box-sizing: border-box; background: #fff;">
            <option value="Standard">Standard (₹2,500/night)</option>
            <option value="Junior Suite">Junior Suite (₹2,800/night)</option>
            <option value="Premium Triple">Premium Triple (₹3,000/night)</option>
            <option value="Executive Suite">Executive Suite (₹3,500/night)</option>
          </select>
        </div>
        <div>
          <label style="font-size: 0.8rem; font-weight: 700; color: #444; display: block; margin-bottom: 5px;">Guests Count *</label>
          <input type="number" name="guests" value="1" min="1" max="4" required style="width: 100%; padding: 10px 14px; border: 1.5px solid #ddd; border-radius: 8px; font-size: 0.9rem; outline: none; box-sizing: border-box;">
        </div>
      </div>

      <div class="admin-modal-grid">
        <div>
          <label style="font-size: 0.8rem; font-weight: 700; color: #444; display: block; margin-bottom: 5px;">Check-In Date *</label>
          <input type="date" name="check_in" id="directCheckIn" value="<?php echo date('Y-m-d'); ?>" onchange="calcDirectTotal()" required style="width: 100%; padding: 10px 14px; border: 1.5px solid #ddd; border-radius: 8px; font-size: 0.9rem; outline: none; box-sizing: border-box;">
        </div>
        <div>
          <label style="font-size: 0.8rem; font-weight: 700; color: #444; display: block; margin-bottom: 5px;">Check-Out Date *</label>
          <input type="date" name="check_out" id="directCheckOut" value="<?php echo date('Y-m-d', strtotime('+1 day')); ?>" onchange="calcDirectTotal()" required style="width: 100%; padding: 10px 14px; border: 1.5px solid #ddd; border-radius: 8px; font-size: 0.9rem; outline: none; box-sizing: border-box;">
        </div>
      </div>

      <div class="admin-modal-grid">
        <div>
          <label style="font-size: 0.8rem; font-weight: 700; color: #444; display: block; margin-bottom: 5px;">Payment Method</label>
          <select name="payment_method" style="width: 100%; padding: 10px 14px; border: 1.5px solid #ddd; border-radius: 8px; font-size: 0.9rem; outline: none; box-sizing: border-box; background: #fff;">
            <option value="Cash at Counter">💵 Cash at Counter</option>
            <option value="UPI / QR Code">📱 UPI / QR Code</option>
            <option value="POS Card Swipe">💳 POS Card Swipe</option>
            <option value="Bank Transfer">🏦 Bank Transfer</option>
          </select>
        </div>
        <div>
          <label style="font-size: 0.8rem; font-weight: 700; color: #444; display: block; margin-bottom: 5px;">Payment Status</label>
          <select name="payment_status" style="width: 100%; padding: 10px 14px; border: 1.5px solid #ddd; border-radius: 8px; font-size: 0.9rem; outline: none; box-sizing: border-box; background: #fff;">
            <option value="paid" selected>PAID (Money Received)</option>
            <option value="pending">PENDING (Pay at Check-Out)</option>
          </select>
        </div>
      </div>

      <div>
        <label style="font-size: 0.8rem; font-weight: 700; color: #444; display: block; margin-bottom: 5px;">Total Payable Price (₹) *</label>
        <input type="number" name="total_price" id="directTotalPrice" value="2500" step="1" required style="width: 100%; padding: 10px 14px; border: 1.5px solid #ddd; border-radius: 8px; font-size: 1.05rem; font-weight: 700; color: #047857; outline: none; box-sizing: border-box; background: #f0fdf4;">
      </div>

      <div style="display: flex; gap: 12px; justify-content: flex-end; margin-top: 14px; border-top: 1px solid #eee; padding-top: 16px;">
        <button type="button" onclick="document.getElementById('directBookingModal').style.display='none'" style="padding: 11px 20px; border: 1px solid #ccc; border-radius: 10px; background: #fff; cursor: pointer; font-weight: 600; color: #555;">Cancel</button>
        <button type="submit" class="btn-primary" style="padding: 11px 26px; border-radius: 10px; background: linear-gradient(135deg, var(--gold), #5E7116); color: #ffffff; font-weight: 700;">Confirm & Create Booking</button>
      </div>
    </form>
  </div>
</div>

<script>
function calcDirectTotal() {
  const prices = {
    'Standard': 2500,
    'Junior Suite': 2800,
    'Premium Triple': 3000,
    'Executive Suite': 3500
  };
  const room = document.getElementById('directRoomType').value;
  const inVal = document.getElementById('directCheckIn').value;
  const outVal = document.getElementById('directCheckOut').value;
  
  if (inVal && outVal) {
    const d1 = new Date(inVal);
    const d2 = new Date(outVal);
    const diffTime = d2 - d1;
    let nights = Math.ceil(diffTime / (1000 * 60 * 60 * 24));
    if (isNaN(nights) || nights < 1) nights = 1;
    const base = prices[room] || 2500;
    const total = base * nights;
    document.getElementById('directTotalPrice').value = total;
  }
}
</script>

<?php include __DIR__ . '/inc/footer.php'; ?>