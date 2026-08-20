<?php
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}
require_once __DIR__ . '/db.php';

// Redirect if already logged in
if (isset($_SESSION['user'])) {
    if ($_SESSION['user']['role'] === 'admin') {
        header('Location: admin_dashboard.php');
    } else {
        header('Location: index.php');
    }
    exit;
}

$error = '';
$email = '';
$redirect = $_GET['redirect'] ?? 'booking.php';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $email = trim($_POST['email'] ?? '');
    $password = $_POST['password'] ?? '';
    $redirect = $_POST['redirect'] ?? 'booking.php';

    if (empty($email) || empty($password)) {
        $error = "Please enter both Email and Password.";
    } else {
        try {
            $stmt = $pdo->prepare("SELECT id, name, email, mobile, password, role FROM users WHERE email = ?");
            $stmt->execute([$email]);
            $user = $stmt->fetch(PDO::FETCH_ASSOC);

            if ($user && password_verify($password, $user['password'])) {
                // Successful login
                $_SESSION['user'] = [
                    'id' => $user['id'],
                    'name' => $user['name'],
                    'email' => $user['email'],
                    'mobile' => $user['mobile'],
                    'role' => $user['role']
                ];

                if ($user['role'] === 'admin') {
                    header('Location: admin_dashboard.php');
                } else {
                    $target = !empty($redirect) ? $redirect : 'index.php';
                    header("Location: $target");
                }
                exit;
            } else {
                $error = "Invalid Email or Password. Please try again.";
            }
        } catch (PDOException $e) {
            $error = "Database error: " . $e->getMessage();
        }
    }
}

// ── Login Page SEO & Schema ───────────────────────────────────────
$pageTitle       = 'Login | Oaks Residency Member Portal';
$pageDescription = 'Sign in to your Oaks Residency account to manage bookings, view reservation history, and complete your luxury hotel stay reservation.';
$pageCanonical   = 'https://www.oaksresidency.com/login.php';
$pageSchema      = [
  '@context' => 'https://schema.org',
  '@type'    => 'WebPage',
  '@id'      => 'https://www.oaksresidency.com/login.php#webpage',
  'url'      => 'https://www.oaksresidency.com/login.php',
  'name'     => 'Login | Oaks Residency',
  'description' => 'Sign in to your Oaks Residency member account.',
  'isPartOf' => ['@id' => 'https://www.oaksresidency.com/#website'],
  'breadcrumb' => [
    '@type'           => 'BreadcrumbList',
    'itemListElement' => [
      ['@type' => 'ListItem', 'position' => 1, 'name' => 'Home',  'item' => 'https://www.oaksresidency.com/'],
      ['@type' => 'ListItem', 'position' => 2, 'name' => 'Login', 'item' => 'https://www.oaksresidency.com/login.php'],
    ],
  ],
];
// ─────────────────────────────────────────────────────────────────────
include __DIR__ . '/inc/header.php';
?>

<div class="auth-modal-wrapper">
  <div class="auth-popup-card">
    
    <div class="auth-popup-header">
      <h2>Welcome Back</h2>
      <p>Sign in to your Oaks Residency account</p>
    </div>

    <!-- Navigation Tabs inside Pop-up Window -->
    <div class="auth-popup-tabs">
      <a href="login.php?redirect=<?php echo urlencode($redirect); ?>" class="auth-popup-tab active">👤 User Login</a>
      <a href="register.php?redirect=<?php echo urlencode($redirect); ?>" class="auth-popup-tab">📝 Register</a>
      <a href="admin_login.php" class="auth-popup-tab">🔑 Admin</a>
    </div>

    <?php if (!empty($redirect) && $redirect === 'booking.php'): ?>
      <div class="auth-alert-box info">
        <span>ℹ️</span> <span><strong>Login Required:</strong> Please log in or create an account before reserving a room.</span>
      </div>
    <?php endif; ?>

    <?php if (!empty($error)): ?>
      <div class="auth-alert-box error">
        <span>⚠️</span> <span><?php echo htmlspecialchars($error); ?></span>
      </div>
    <?php endif; ?>

    <form action="login.php?redirect=<?php echo urlencode($redirect); ?>" method="POST" style="display: flex; flex-direction: column; gap: 18px;">
      <input type="hidden" name="redirect" value="<?php echo htmlspecialchars($redirect); ?>">
      
      <div class="form-field-group">
        <label class="form-field-label">Email Address</label>
        <div class="input-with-icon">
          <span class="field-icon">✉️</span>
          <input type="email" name="email" value="<?php echo htmlspecialchars($email); ?>" placeholder="name@domain.com" required>
        </div>
      </div>

      <div class="form-field-group">
        <div style="display: flex; justify-content: space-between; align-items: center; margin-bottom: 6px;">
          <label class="form-field-label" style="margin-bottom: 0;">Password</label>
          <a href="forgot_password.php" style="font-size: 0.82rem; color: var(--gold); text-decoration: none; font-weight: 600;">Forgot Password?</a>
        </div>
        <div class="input-with-icon">
          <span class="field-icon">🔒</span>
          <input type="password" name="password" placeholder="Enter your password" required>
        </div>
      </div>

      <button type="submit" class="btn-primary-gold" style="width: 100%; margin-top: 6px;">
        <span>Log In to Account</span> <span class="btn-arrow">→</span>
      </button>
    </form>

    <div style="text-align: center; margin-top: 24px; padding-top: 18px; border-top: 1px solid #f1f5f9; font-size: 0.88rem; color: #64748b; display: flex; flex-direction: column; gap: 8px;">
      <div>Don't have an account? <a href="register.php?redirect=<?php echo urlencode($redirect); ?>" style="color: var(--gold); font-weight: 700; text-decoration: none;">Register Now</a></div>
      <div style="font-size: 0.82rem;"><a href="admin_login.php" style="color: #64748b; text-decoration: underline;">Hotel Management & Admin Portal</a></div>
    </div>
  </div>
</div>

<?php include __DIR__ . '/inc/footer.php'; ?>
