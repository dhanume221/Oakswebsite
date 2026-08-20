<?php
if (session_status() === PHP_SESSION_NONE)
  session_start();
require_once __DIR__ . '/db.php';
require_once __DIR__ . '/room_helpers.php';

// Must be logged in
if (!isset($_SESSION['user'])) {
  header('Location: login.php?redirect=profile.php');
  exit;
}

$userId = $_SESSION['user']['id'];
$success = '';
$error = '';

// ─── Fetch latest user data ───────────────────────────────────────────────────
try {
  $stmt = $pdo->prepare("SELECT id, name, email, mobile, role, bio, profile_picture, created_at FROM users WHERE id = ?");
  $stmt->execute([$userId]);
  $user = $stmt->fetch(PDO::FETCH_ASSOC);
  if (!$user) {
    header('Location: logout.php');
    exit;
  }
} catch (PDOException $e) {
  die('Database error: ' . htmlspecialchars($e->getMessage()));
}

// ─── Handle actions ──────────────────────────────────────────────────────────
$activeTab = $_GET['tab'] ?? 'details';

// Handle cancel booking request
if (isset($_GET['action']) && $_GET['action'] === 'cancel_booking' && isset($_GET['booking_id'])) {
  $cancelId = (int) $_GET['booking_id'];
  if (cancel_and_release_booking($pdo, $cancelId, $userId)) {
    $success = "Reservation #$cancelId has been cancelled and the room hold has been released for other guests.";
  } else {
    $error = "Unable to cancel reservation #$cancelId or it is no longer pending.";
  }
  $activeTab = 'bookings';
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
  $action = $_POST['action'] ?? '';

  // 1. Update personal details
  if ($action === 'update_details') {
    $newName = trim($_POST['name'] ?? '');
    $newMobile = trim($_POST['mobile'] ?? '');
    $newBio = trim($_POST['bio'] ?? '');

    if (empty($newName)) {
      $error = 'Full name is required.';
    } elseif (!preg_match('/^[0-9]{10,15}$/', $newMobile)) {
      $error = 'Mobile must be 10–15 digits.';
    } else {
      // Handle profile picture upload
      $newPicturePath = $user['profile_picture'];
      if (!empty($_FILES['profile_picture']['name']) && $_FILES['profile_picture']['error'] === UPLOAD_ERR_OK) {
        $allowedExts = ['jpg', 'jpeg', 'png', 'gif', 'webp'];
        $allowedMimes = ['image/jpeg', 'image/png', 'image/gif', 'image/webp'];
        $ext = strtolower(pathinfo($_FILES['profile_picture']['name'], PATHINFO_EXTENSION));
        // Use getimagesize() — always available, no extension required
        $imgInfo = @getimagesize($_FILES['profile_picture']['tmp_name']);
        $mime = $imgInfo['mime'] ?? '';
        if (!in_array($ext, $allowedExts) || !in_array($mime, $allowedMimes)) {
          $error = 'Only JPG, PNG, GIF or WebP images are allowed.';
        } elseif ($_FILES['profile_picture']['size'] > 2 * 1024 * 1024) {
          $error = 'Profile picture must be under 2 MB.';
        } else {
          $ext = pathinfo($_FILES['profile_picture']['name'], PATHINFO_EXTENSION);
          $dest = __DIR__ . '/uploads/profile/user_' . $userId . '_' . time() . '.' . $ext;
          if (move_uploaded_file($_FILES['profile_picture']['tmp_name'], $dest)) {
            // Delete old file if exists
            if ($user['profile_picture'] && file_exists(__DIR__ . '/' . $user['profile_picture'])) {
              @unlink(__DIR__ . '/' . $user['profile_picture']);
            }
            $newPicturePath = 'uploads/profile/' . basename($dest);
          }
        }
      }

      if (!$error) {
        try {
          $stmt = $pdo->prepare("UPDATE users SET name=?, mobile=?, bio=?, profile_picture=? WHERE id=?");
          $stmt->execute([$newName, $newMobile, $newBio, $newPicturePath, $userId]);
          // Update session
          $_SESSION['user']['name'] = $newName;
          $_SESSION['user']['mobile'] = $newMobile;
          // Refresh from DB
          $stmt = $pdo->prepare("SELECT id, name, email, mobile, role, bio, profile_picture, created_at FROM users WHERE id = ?");
          $stmt->execute([$userId]);
          $user = $stmt->fetch(PDO::FETCH_ASSOC);
          $success = 'Profile updated successfully!';
        } catch (PDOException $e) {
          $error = 'Database error: ' . $e->getMessage();
        }
      }
    }
    $activeTab = 'details';
  }

  // 2. Change password
  if ($action === 'change_password') {
    $currentPwd = $_POST['current_password'] ?? '';
    $newPwd = $_POST['new_password'] ?? '';
    $confirmPwd = $_POST['confirm_password'] ?? '';

    // Fetch password hash
    $stmt = $pdo->prepare("SELECT password FROM users WHERE id = ?");
    $stmt->execute([$userId]);
    $pwRow = $stmt->fetch(PDO::FETCH_ASSOC);

    if (!password_verify($currentPwd, $pwRow['password'] ?? '')) {
      $error = 'Current password is incorrect.';
    } elseif (strlen($newPwd) < 8) {
      $error = 'New password must be at least 8 characters.';
    } elseif (!preg_match('/[0-9]/', $newPwd)) {
      $error = 'New password must contain at least one number.';
    } elseif ($newPwd !== $confirmPwd) {
      $error = 'Passwords do not match.';
    } else {
      try {
        $hash = password_hash($newPwd, PASSWORD_DEFAULT);
        $stmt = $pdo->prepare("UPDATE users SET password=? WHERE id=?");
        $stmt->execute([$hash, $userId]);
        $success = 'Password changed successfully!';
      } catch (PDOException $e) {
        $error = 'Database error: ' . $e->getMessage();
      }
    }
    $activeTab = 'security';
  }
}

// ─── Fetch booking history ────────────────────────────────────────────────────
release_expired_locks($pdo);

try {
  $stmt = $pdo->prepare("SELECT *, (900 - TIMESTAMPDIFF(SECOND, created_at, NOW())) AS remaining_sec FROM bookings WHERE user_id = ? ORDER BY id DESC");
  $stmt->execute([$userId]);
  $myBookings = $stmt->fetchAll(PDO::FETCH_ASSOC);
} catch (PDOException $e) {
  $myBookings = [];
}

// Stats
$totalBookings = count($myBookings);
$totalSpent = array_sum(array_column(array_filter($myBookings, fn($b) => $b['payment_status'] === 'paid'), 'total_price'));
$pendingCount = count(array_filter($myBookings, fn($b) => $b['payment_status'] === 'pending' && (time() - strtotime($b['created_at'])) <= 900));
$memberSince = date('M Y', strtotime($user['created_at']));

// ─── SEO ──────────────────────────────────────────────────────────────────────
$pageTitle = 'My Profile | Oaks Residency';
$pageNoIndex = true;
include __DIR__ . '/inc/header.php';
?>

<section class="page-hero page-hero-small" style="background: linear-gradient(135deg, #0f1219 0%, #1a2235 100%);">
  <div class="page-hero-bg"></div>
  <div class="page-hero-overlay"></div>
  <div class="page-hero-content reveal">
    <p class="hero-sub" style="color: var(--gold);">MY ACCOUNT</p>
    <h1>Profile Dashboard</h1>
    <p>Manage your personal details, view bookings, and keep your account secure.</p>
  </div>
</section>

<section style="padding: 60px 0; background: #f4f6f9; min-height: 70vh;">
  <div class="container" style="max-width: 1100px;">

    <?php if ($success): ?>
      <div
        style="background:#e6f6ec;border-left:4px solid #2a7a4d;color:#2a7a4d;padding:14px 20px;border-radius:10px;margin-bottom:24px;font-weight:500;display:flex;align-items:center;justify-content:space-between;">
        <span>✅ <?php echo htmlspecialchars($success); ?></span>
        <button onclick="this.parentElement.remove()"
          style="background:none;border:none;color:inherit;cursor:pointer;font-weight:bold;">✕</button>
      </div>
    <?php endif; ?>

    <?php if ($error): ?>
      <div
        style="background:#fdf2f2;border-left:4px solid #9b1c1c;color:#9b1c1c;padding:14px 20px;border-radius:10px;margin-bottom:24px;font-weight:500;display:flex;align-items:center;justify-content:space-between;">
        <span>⚠️ <?php echo htmlspecialchars($error); ?></span>
        <button onclick="this.parentElement.remove()"
          style="background:none;border:none;color:inherit;cursor:pointer;font-weight:bold;">✕</button>
      </div>
    <?php endif; ?>

    <div class="profile-grid">

      <!-- ── Sidebar ── -->
      <div>
        <!-- Avatar Card -->
        <div
          style="background:#fff;border-radius:20px;padding:30px 24px;text-align:center;box-shadow:0 10px 30px rgba(0,0,0,0.05);border:1px solid rgba(0,0,0,0.04);margin-bottom:18px;">
          <div style="position:relative;display:inline-block;margin-bottom:16px;">
            <?php if (!empty($user['profile_picture']) && file_exists(__DIR__ . '/' . $user['profile_picture'])): ?>
              <img src="<?php echo htmlspecialchars($user['profile_picture']); ?>?v=<?php echo time(); ?>"
                alt="Profile picture" id="avatarPreview"
                style="width:100px;height:100px;border-radius:50%;object-fit:cover;border:4px solid var(--gold);box-shadow:0 4px 15px rgba(0,0,0,0.1);">
            <?php else: ?>
              <div id="avatarPreview"
                style="width:100px;height:100px;border-radius:50%;background:linear-gradient(135deg,var(--gold),#5E7116);display:flex;align-items:center;justify-content:center;font-size:2.2rem;font-weight:700;color:#fff;border:4px solid var(--gold);box-shadow:0 4px 15px rgba(0,0,0,0.1);margin:0 auto;">
                <?php echo strtoupper(mb_substr($user['name'], 0, 1)); ?>
              </div>
            <?php endif; ?>
          </div>
          <h3 style="font-family:var(--font-heading);font-size:1.2rem;color:var(--dark);margin:0 0 4px;">
            <?php echo htmlspecialchars($user['name']); ?></h3>
          <p style="color:#888;font-size:0.82rem;margin:0 0 8px;"><?php echo htmlspecialchars($user['email']); ?></p>
          <span
            style="background:#dcfce7;color:#15803d;padding:3px 10px;border-radius:20px;font-size:0.72rem;font-weight:700;"><?php echo strtoupper($user['role']); ?></span>
          <p style="color:#aaa;font-size:0.75rem;margin:12px 0 0;">Member since <?php echo $memberSince; ?></p>
        </div>

        <!-- Stats -->
        <div
          style="background:#fff;border-radius:20px;padding:20px 24px;box-shadow:0 10px 30px rgba(0,0,0,0.05);border:1px solid rgba(0,0,0,0.04);margin-bottom:18px;">
          <h4 style="font-size:0.8rem;text-transform:uppercase;letter-spacing:0.8px;color:#999;margin:0 0 14px;">Account
            Stats</h4>
          <div style="display:flex;flex-direction:column;gap:12px;">
            <div style="display:flex;justify-content:space-between;align-items:center;">
              <span style="font-size:0.85rem;color:#555;">Total Bookings</span>
              <strong style="color:var(--dark);"><?php echo $totalBookings; ?></strong>
            </div>
            <div style="display:flex;justify-content:space-between;align-items:center;">
              <span style="font-size:0.85rem;color:#555;">Total Spent</span>
              <strong style="color:#15803d;">₹<?php echo number_format($totalSpent, 0); ?></strong>
            </div>
            <div style="display:flex;justify-content:space-between;align-items:center;">
              <span style="font-size:0.85rem;color:#555;">Pending</span>
              <strong style="color:#b45309;"><?php echo $pendingCount; ?></strong>
            </div>
          </div>
        </div>

        <!-- Nav Links -->
        <div
          style="background:#fff;border-radius:20px;overflow:hidden;box-shadow:0 10px 30px rgba(0,0,0,0.05);border:1px solid rgba(0,0,0,0.04);">
          <?php
          $tabs = [
            'details' => ['icon' => '👤', 'label' => 'Personal Details'],
            'bookings' => ['icon' => '🏨', 'label' => 'My Bookings'],
            'security' => ['icon' => '🔒', 'label' => 'Security'],
          ];
          foreach ($tabs as $tab => $info):
            $isActive = $activeTab === $tab;
            ?>
            <a href="profile.php?tab=<?php echo $tab; ?>"
              style="display:flex;align-items:center;gap:12px;padding:14px 20px;text-decoration:none;font-size:0.88rem;font-weight:<?php echo $isActive ? '600' : '500'; ?>;color:<?php echo $isActive ? 'var(--gold)' : '#444'; ?>;background:<?php echo $isActive ? '#f4f7e8' : '#fff'; ?>;border-left:3px solid <?php echo $isActive ? 'var(--gold)' : 'transparent'; ?>;transition:all 0.2s;">
              <span><?php echo $info['icon']; ?></span>
              <?php echo $info['label']; ?>
            </a>
          <?php endforeach; ?>
          <a href="logout.php"
            style="display:flex;align-items:center;gap:12px;padding:14px 20px;text-decoration:none;font-size:0.88rem;font-weight:500;color:#9b1c1c;background:#fff;border-left:3px solid transparent;border-top:1px solid #f0f0f0;">
            🚪 Sign Out
          </a>
        </div>
      </div><!-- /sidebar -->

      <!-- ── Main Panel ── -->
      <div>

        <!-- TAB: PERSONAL DETAILS -->
        <?php if ($activeTab === 'details'): ?>
          <div
            style="background:#fff;border-radius:20px;padding:36px;box-shadow:0 10px 30px rgba(0,0,0,0.05);border:1px solid rgba(0,0,0,0.04);">
            <h2 style="font-family:var(--font-heading);font-size:1.5rem;color:var(--dark);margin:0 0 6px;">Personal
              Details</h2>
            <p style="color:#888;font-size:0.85rem;margin:0 0 30px;">Update your name, contact info, and profile picture.
            </p>

            <form action="profile.php?tab=details" method="POST" enctype="multipart/form-data">
              <input type="hidden" name="action" value="update_details">

              <!-- Profile Picture Upload -->
              <div style="margin-bottom:28px;display:flex;align-items:center;gap:20px;">
                <div id="avatarContainer" style="flex-shrink:0;">
                  <?php if (!empty($user['profile_picture']) && file_exists(__DIR__ . '/' . $user['profile_picture'])): ?>
                    <img src="<?php echo htmlspecialchars($user['profile_picture']); ?>?v=<?php echo time(); ?>"
                      id="formAvatarPreview" alt="Preview"
                      style="width:80px;height:80px;border-radius:50%;object-fit:cover;border:3px solid var(--gold);">
                  <?php else: ?>
                    <div id="formAvatarPreview"
                      style="width:80px;height:80px;border-radius:50%;background:linear-gradient(135deg,var(--gold),#5E7116);display:flex;align-items:center;justify-content:center;font-size:1.8rem;font-weight:700;color:#fff;border:3px solid var(--gold);">
                      <?php echo strtoupper(mb_substr($user['name'], 0, 1)); ?>
                    </div>
                  <?php endif; ?>
                </div>
                <div>
                  <label for="profilePicInput"
                    style="display:inline-block;background:var(--gold);color:#ffffff;padding:8px 16px;border-radius:8px;font-size:0.82rem;font-weight:700;cursor:pointer;">📷
                    Change Photo</label>
                  <input type="file" id="profilePicInput" name="profile_picture" accept="image/*" style="display:none;"
                    onchange="previewImage(this)">
                  <p style="font-size:0.75rem;color:#aaa;margin:6px 0 0;">JPG, PNG, WebP • Max 2 MB</p>
                </div>
              </div>

              <!-- Name -->
              <div style="margin-bottom:20px;">
                <label style="display:block;font-size:0.82rem;font-weight:600;color:#555;margin-bottom:6px;">Full Name
                  *</label>
                <input type="text" name="name" value="<?php echo htmlspecialchars($user['name']); ?>" required
                  style="width:100%;padding:12px 16px;border:1.5px solid #e0e0e0;border-radius:10px;font-size:0.9rem;outline:none;box-sizing:border-box;transition:border-color 0.2s;"
                  onfocus="this.style.borderColor='var(--gold)'" onblur="this.style.borderColor='#e0e0e0'">
              </div>

              <!-- Email (read-only) -->
              <div style="margin-bottom:20px;">
                <label style="display:block;font-size:0.82rem;font-weight:600;color:#555;margin-bottom:6px;">Email
                  Address</label>
                <input type="email" value="<?php echo htmlspecialchars($user['email']); ?>" readonly
                  style="width:100%;padding:12px 16px;border:1.5px solid #e8e8e8;border-radius:10px;font-size:0.9rem;background:#f9f9f9;color:#888;box-sizing:border-box;">
                <p style="font-size:0.75rem;color:#aaa;margin:4px 0 0;">Email cannot be changed. Contact admin if needed.
                </p>
              </div>

              <!-- Mobile -->
              <div style="margin-bottom:20px;">
                <label style="display:block;font-size:0.82rem;font-weight:600;color:#555;margin-bottom:6px;">Mobile Number
                  *</label>
                <input type="tel" name="mobile" value="<?php echo htmlspecialchars($user['mobile']); ?>" required
                  pattern="[0-9]{10,15}"
                  style="width:100%;padding:12px 16px;border:1.5px solid #e0e0e0;border-radius:10px;font-size:0.9rem;outline:none;box-sizing:border-box;transition:border-color 0.2s;"
                  onfocus="this.style.borderColor='var(--gold)'" onblur="this.style.borderColor='#e0e0e0'">
              </div>

              <!-- Bio -->
              <div style="margin-bottom:28px;">
                <label style="display:block;font-size:0.82rem;font-weight:600;color:#555;margin-bottom:6px;">About Me
                  <span style="font-weight:400;color:#aaa;">(optional)</span></label>
                <textarea name="bio" rows="3" placeholder="Tell us a little about yourself..."
                  style="width:100%;padding:12px 16px;border:1.5px solid #e0e0e0;border-radius:10px;font-size:0.9rem;outline:none;box-sizing:border-box;resize:vertical;font-family:inherit;transition:border-color 0.2s;"
                  onfocus="this.style.borderColor='var(--gold)'"
                  onblur="this.style.borderColor='#e0e0e0'"><?php echo htmlspecialchars($user['bio'] ?? ''); ?></textarea>
              </div>

              <button type="submit" class="btn-primary" style="padding:13px 32px;font-size:0.92rem;">💾 Save
                Changes</button>
            </form>
          </div>

          <!-- TAB: BOOKINGS -->
        <?php elseif ($activeTab === 'bookings'): ?>
          <div
            style="background:#fff;border-radius:20px;padding:36px;box-shadow:0 10px 30px rgba(0,0,0,0.05);border:1px solid rgba(0,0,0,0.04);">
            <h2 style="font-family:var(--font-heading);font-size:1.5rem;color:var(--dark);margin:0 0 6px;">My Bookings
            </h2>
            <p style="color:#888;font-size:0.85rem;margin:0 0 30px;">Your complete reservation history with Oaks
              Residency.</p>

            <?php if (empty($myBookings)): ?>
              <div style="text-align:center;padding:60px 20px;">
                <div style="font-size:3rem;margin-bottom:12px;">🏨</div>
                <h3 style="font-family:var(--font-heading);color:var(--dark);margin:0 0 8px;">No bookings yet</h3>
                <p style="color:#888;font-size:0.88rem;margin:0 0 24px;">Start your Oaks Residency experience today.</p>
                <a href="booking.php" class="btn-primary">Book a Room</a>
              </div>
            <?php else: ?>
              <div class="table-responsive">
                <table style="width:100%;border-collapse:collapse;font-size:0.86rem;white-space:nowrap;">
                  <thead>
                    <tr style="background:#f8f9fa;">
                      <th
                        style="padding:14px 16px;text-align:left;font-weight:600;color:#555;border-bottom:2px solid #eee;white-space:nowrap;vertical-align:middle;">
                        Booking Ref</th>
                      <th
                        style="padding:14px 16px;text-align:left;font-weight:600;color:#555;border-bottom:2px solid #eee;white-space:nowrap;vertical-align:middle;">
                        Room</th>
                      <th
                        style="padding:14px 16px;text-align:left;font-weight:600;color:#555;border-bottom:2px solid #eee;white-space:nowrap;vertical-align:middle;">
                        Check-In</th>
                      <th
                        style="padding:14px 16px;text-align:left;font-weight:600;color:#555;border-bottom:2px solid #eee;white-space:nowrap;vertical-align:middle;">
                        Check-Out</th>
                      <th
                        style="padding:14px 16px;text-align:left;font-weight:600;color:#555;border-bottom:2px solid #eee;white-space:nowrap;vertical-align:middle;">
                        Guests</th>
                      <th
                        style="padding:14px 16px;text-align:left;font-weight:600;color:#555;border-bottom:2px solid #eee;white-space:nowrap;vertical-align:middle;">
                        Total</th>
                      <th
                        style="padding:14px 16px;text-align:left;font-weight:600;color:#555;border-bottom:2px solid #eee;white-space:nowrap;vertical-align:middle;">
                        Status</th>
                      <th
                        style="padding:14px 16px;text-align:center;font-weight:600;color:#555;border-bottom:2px solid #eee;white-space:nowrap;vertical-align:middle;">
                        Action</th>
                    </tr>
                  </thead>
                  <tbody>
                    <?php foreach ($myBookings as $bk): ?>
                      <?php
                      $st = $bk['payment_status'];
                      $remainingSec = max(0, (int) ($bk['remaining_sec'] ?? 0));
                      $isPendingWithinWindow = ($st === 'pending' && $remainingSec > 0);
                      $refDisp = htmlspecialchars($bk['booking_reference'] ?? format_booking_ref($bk['id']));
                      ?>
                      <tr style="border-bottom:1px solid #f0f0f0;transition:background 0.15s;"
                        onmouseover="this.style.background='#f4f7e8'" onmouseout="this.style.background=''">
                        <td style="padding:14px 16px;color:var(--dark);font-weight:700;white-space:nowrap;vertical-align:middle;">
                          <?php echo $refDisp; ?>
                          <?php if (!empty($bk['group_reference']) && $bk['group_reference'] !== ($bk['booking_reference'] ?? '')): ?>
                            <br><span style="font-size:0.7rem;color:#4b5563;background:#e5e7eb;padding:2px 7px;border-radius:6px;font-weight:600;display:inline-block;margin-top:3px;">👥 Group <?php echo htmlspecialchars($bk['group_reference']); ?></span>
                          <?php endif; ?>
                        </td>
                        <td style="padding:14px 16px;white-space:nowrap;vertical-align:middle;">
                          <span
                            style="background:linear-gradient(135deg,var(--gold),#5E7116);color:#ffffff;padding:4px 12px;border-radius:20px;font-size:0.75rem;font-weight:700;white-space:nowrap;display:inline-block;">
                            <?php echo htmlspecialchars($bk['room_type']); ?>
                          </span>
                        </td>
                        <td style="padding:14px 16px;color:#444;white-space:nowrap;vertical-align:middle;"><?php echo htmlspecialchars($bk['check_in']); ?></td>
                        <td style="padding:14px 16px;color:#444;white-space:nowrap;vertical-align:middle;"><?php echo htmlspecialchars($bk['check_out']); ?></td>
                        <td style="padding:14px 16px;color:#444;white-space:nowrap;vertical-align:middle;"><?php echo $bk['guests']; ?></td>
                        <td style="padding:14px 16px;font-weight:700;color:var(--dark);white-space:nowrap;vertical-align:middle;">
                          ₹<?php echo number_format($bk['total_price'], 0); ?></td>
                        <td style="padding:14px 16px;white-space:nowrap;vertical-align:middle;">
                          <?php
                          $stColors = ['paid' => '#dcfce7:#15803d', 'pending' => '#fef3c7:#b45309', 'cancelled' => '#fee2e2:#b91c1c'];
                          [$stBg, $stFg] = explode(':', $stColors[$st] ?? '#f0f0f0:#666');
                          ?>
                          <span
                            style="background:<?php echo $stBg; ?>;color:<?php echo $stFg; ?>;padding:4px 12px;border-radius:20px;font-size:0.73rem;font-weight:700;text-transform:uppercase;white-space:nowrap;display:inline-block;">
                            <?php echo ($st === 'pending' && $remainingSec <= 0) ? 'EXPIRED' : $st; ?>
                          </span>
                        </td>
                        <td style="padding:14px 16px;text-align:center;white-space:nowrap;vertical-align:middle;">
                          <?php if ($isPendingWithinWindow): ?>
                            <div style="display:flex;flex-direction:column;align-items:center;gap:5px;white-space:nowrap;">
                              <a href="checkout.php?retry_booking_id=<?php echo $bk['id']; ?>" class="btn-primary"
                                style="padding:5px 12px;font-size:0.75rem;background:var(--gold);color:#ffffff;text-decoration:none;display:inline-flex;align-items:center;gap:4px;border-radius:20px;font-weight:700;white-space:nowrap;">
                                🔄 Pay / Retry
                              </a>
                              <a href="profile.php?tab=bookings&action=cancel_booking&booking_id=<?php echo $bk['id']; ?>"
                                onclick="return confirm('Are you sure you want to cancel reservation <?php echo $refDisp; ?>? This can not be reverted once done!.');"
                                style="padding:3px 10px;font-size:0.72rem;background:#fee2e2;color:#b91c1c;border:1px solid #fca5a5;text-decoration:none;display:inline-flex;align-items:center;gap:3px;border-radius:15px;font-weight:600;white-space:nowrap;">
                                🚫 Cancel
                              </a>
                              <span class="booking-retry-timer" data-remaining="<?php echo $remainingSec; ?>"
                                style="font-size:0.72rem;color:#b45309;font-weight:600;white-space:nowrap;">
                                ⏳ <?php echo sprintf('%02d:%02d', floor($remainingSec / 60), $remainingSec % 60); ?> left
                              </span>
                            </div>
                          <?php elseif ($st === 'pending'): ?>
                            <span style="color:#b91c1c;font-size:0.75rem;font-weight:600;white-space:nowrap;">⌛ Expired (15m limit)</span>
                          <?php elseif ($st === 'paid'): ?>
                            <span style="color:#15803d;font-size:0.78rem;font-weight:600;white-space:nowrap;">✓ Paid</span>
                          <?php else: ?>
                            <span style="color:#aaa;font-size:0.78rem;white-space:nowrap;">—</span>
                          <?php endif; ?>
                        </td>
                      </tr>
                    <?php endforeach; ?>
                  </tbody>
                </table>
              </div>
            <?php endif; ?>
          </div>

          <!-- TAB: SECURITY -->
        <?php elseif ($activeTab === 'security'): ?>
          <div
            style="background:#fff;border-radius:20px;padding:36px;box-shadow:0 10px 30px rgba(0,0,0,0.05);border:1px solid rgba(0,0,0,0.04);">
            <h2 style="font-family:var(--font-heading);font-size:1.5rem;color:var(--dark);margin:0 0 6px;">Security</h2>
            <p style="color:#888;font-size:0.85rem;margin:0 0 30px;">Change your password to keep your account secure.</p>

            <form action="profile.php?tab=security" method="POST" style="max-width:480px;">
              <input type="hidden" name="action" value="change_password">

              <div style="margin-bottom:20px;">
                <label style="display:block;font-size:0.82rem;font-weight:600;color:#555;margin-bottom:6px;">Current
                  Password *</label>
                <input type="password" name="current_password" required
                  style="width:100%;padding:12px 16px;border:1.5px solid #e0e0e0;border-radius:10px;font-size:0.9rem;outline:none;box-sizing:border-box;transition:border-color 0.2s;"
                  onfocus="this.style.borderColor='var(--gold)'" onblur="this.style.borderColor='#e0e0e0'">
              </div>

              <div style="margin-bottom:20px;">
                <label style="display:block;font-size:0.82rem;font-weight:600;color:#555;margin-bottom:6px;">New Password
                  *</label>
                <input type="password" name="new_password" required id="newPwdField"
                  style="width:100%;padding:12px 16px;border:1.5px solid #e0e0e0;border-radius:10px;font-size:0.9rem;outline:none;box-sizing:border-box;transition:border-color 0.2s;"
                  onfocus="this.style.borderColor='var(--gold)'" onblur="this.style.borderColor='#e0e0e0'">
                <p style="font-size:0.75rem;color:#aaa;margin:4px 0 0;">Min 8 characters, at least 1 number.</p>
              </div>

              <div style="margin-bottom:28px;">
                <label style="display:block;font-size:0.82rem;font-weight:600;color:#555;margin-bottom:6px;">Confirm New
                  Password *</label>
                <input type="password" name="confirm_password" required id="confirmPwdField"
                  style="width:100%;padding:12px 16px;border:1.5px solid #e0e0e0;border-radius:10px;font-size:0.9rem;outline:none;box-sizing:border-box;transition:border-color 0.2s;"
                  onfocus="this.style.borderColor='var(--gold)'" onblur="this.style.borderColor='#e0e0e0'">
                <p id="pwdMatchMsg" style="font-size:0.75rem;margin:4px 0 0;display:none;"></p>
              </div>

              <button type="submit" class="btn-primary" style="padding:13px 32px;font-size:0.92rem;">🔒 Update
                Password</button>
            </form>

            <!-- Account Info -->
            <div style="margin-top:40px;padding-top:30px;border-top:1px solid #f0f0f0;">
              <h4 style="font-family:var(--font-heading);color:var(--dark);margin:0 0 14px;font-size:1rem;">Account
                Information</h4>
              <div style="display:flex;flex-direction:column;gap:10px;font-size:0.86rem;color:#555;">
                <div><strong>User ID:</strong> #<?php echo $user['id']; ?></div>
                <div><strong>Email:</strong> <?php echo htmlspecialchars($user['email']); ?></div>
                <div><strong>Role:</strong> <?php echo strtoupper($user['role']); ?></div>
                <div><strong>Member since:</strong> <?php echo date('d M Y', strtotime($user['created_at'])); ?></div>
              </div>
            </div>
          </div>
        <?php endif; ?>

      </div><!-- /main -->
    </div>
  </div>
</section>

<script>
  function previewImage(input) {
    if (input.files && input.files[0]) {
      const reader = new FileReader();
      reader.onload = function (e) {
        const prev = document.getElementById('formAvatarPreview');
        if (prev.tagName === 'IMG') {
          prev.src = e.target.result;
        } else {
          // Replace div with img
          const img = document.createElement('img');
          img.id = 'formAvatarPreview';
          img.src = e.target.result;
          img.alt = 'Preview';
          img.style.cssText = 'width:80px;height:80px;border-radius:50%;object-fit:cover;border:3px solid var(--gold);';
          prev.replaceWith(img);
        }
      };
      reader.readAsDataURL(input.files[0]);
    }
  }

  // Password match checker
  const np = document.getElementById('newPwdField');
  const cp = document.getElementById('confirmPwdField');
  if (cp) {
    cp.addEventListener('input', function () {
      const msg = document.getElementById('pwdMatchMsg');
      if (!this.value) { msg.style.display = 'none'; return; }
      if (this.value === np.value) {
        msg.style.display = 'block'; msg.style.color = '#15803d'; msg.textContent = '✓ Passwords match';
      } else {
        msg.style.display = 'block'; msg.style.color = '#b91c1c'; msg.textContent = '✗ Passwords do not match';
      }
    });
  }

  (function () {
    function tick() {
      const timers = document.querySelectorAll('.booking-retry-timer');
      timers.forEach(el => {
        let remaining = parseInt(el.getAttribute('data-remaining')) || 0;
        if (remaining <= 0) {
          if (el.parentElement) {
            el.parentElement.innerHTML = '<span style="color:#b91c1c;font-size:0.75rem;font-weight:600;">⌛ Expired (15m limit)</span>';
          }
        } else {
          remaining -= 1;
          el.setAttribute('data-remaining', remaining);
          const m = String(Math.floor(remaining / 60)).padStart(2, '0');
          const s = String(Math.floor(remaining % 60)).padStart(2, '0');
          el.textContent = '⏳ ' + m + ':' + s + ' left';
        }
      });
    }
    setInterval(tick, 1000);
  })();
</script>

<style>
  @media (max-width: 768px) {
    .container>div[style*="grid-template-columns"] {
      grid-template-columns: 1fr !important;
    }
  }
</style>

<?php include __DIR__ . '/inc/footer.php'; ?>