<?php
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}
require_once __DIR__ . '/db.php';
require_once __DIR__ . '/mail_helper.php';

// Redirect if already logged in
if (isset($_SESSION['user'])) {
    if ($_SESSION['user']['role'] === 'admin') {
        header('Location: admin_dashboard.php');
    } else {
        header('Location: index.php');
    }
    exit;
}

$errors = [];
$name = '';
$email = '';
$mobile = '';
$redirect = $_GET['redirect'] ?? 'booking.php';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $name = trim($_POST['name'] ?? '');
    $email = trim($_POST['email'] ?? '');
    $mobile = trim($_POST['mobile'] ?? '');
    $password = $_POST['password'] ?? '';
    $confirm_password = $_POST['confirm_password'] ?? '';
    $redirect = $_POST['redirect'] ?? 'booking.php';

    // 1. Name validation
    if (empty($name)) {
        $errors[] = "Full Name is required.";
    }

    // 2. Email validation
    if (empty($email)) {
        $errors[] = "Email Address is required.";
    } elseif (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
        $errors[] = "Please enter a valid Email Address (e.g. name@domain.com).";
    }

    // 3. Mobile Number validation
    if (empty($mobile)) {
        $errors[] = "Mobile Number is required.";
    } elseif (!preg_match('/^[0-9]{10,15}$/', $mobile)) {
        $errors[] = "Mobile Number must contain only digits (10 to 15 digits long).";
    }

    // 4. Password validation: minimum 8 chars & at least 1 number
    if (empty($password)) {
        $errors[] = "Password is required.";
    } elseif (strlen($password) < 8) {
        $errors[] = "Password must be at least 8 characters long.";
    } elseif (!preg_match('/[0-9]/', $password)) {
        $errors[] = "Password must contain at least one number (0-9).";
    }

    // 5. Confirm password validation
    if ($password !== $confirm_password) {
        $errors[] = "Passwords do not match. Please try again.";
    }

    // Check if email already registered
    if (empty($errors)) {
        try {
            $stmt = $pdo->prepare("SELECT id FROM users WHERE email = ?");
            $stmt->execute([$email]);
            if ($stmt->fetch()) {
                $errors[] = "An account with this email address already exists. Please login instead.";
            }
        } catch (PDOException $e) {
            $errors[] = "Database error checking email: " . $e->getMessage();
        }
    }

    // Register user if no validation errors
    if (empty($errors)) {
        try {
            $hashed_password = password_hash($password, PASSWORD_DEFAULT);
            $stmt = $pdo->prepare("INSERT INTO users (name, email, mobile, password, role) VALUES (?, ?, ?, ?, 'user')");
            $stmt->execute([$name, $email, $mobile, $hashed_password]);

            $userId = $pdo->lastInsertId();

            // Send automatic Welcome Email with Oaks template and logo
            try {
                send_welcome_email($pdo, (int)$userId);
            } catch (\Throwable $mailErr) {
                // Ensure email failures never disrupt registration or user login
                if (function_exists('log_email_diagnostic')) {
                    log_email_diagnostic("Notice: Welcome email dispatch error for User #{$userId}: " . $mailErr->getMessage());
                }
            }

            // Set user session
            $_SESSION['user'] = [
                'id' => $userId,
                'name' => $name,
                'email' => $email,
                'mobile' => $mobile,
                'role' => 'user'
            ];

            // Redirect to intended target or homepage
            $target = !empty($redirect) ? $redirect : 'index.php';
            header("Location: $target");
            exit;
        } catch (PDOException $e) {
            $errors[] = "Registration failed: " . $e->getMessage();
        }
    }
}

// ── Register Page SEO & Schema ────────────────────────────────────
$pageTitle       = 'Create Account | Oaks Residency – Register Now';
$pageDescription = 'Sign up for an Oaks Residency member account to book luxury rooms, track reservations, and enjoy exclusive guest privileges.';
$pageCanonical   = 'https://www.oaksresidency.com/register.php';
$pageSchema      = [
  '@context' => 'https://schema.org',
  '@type'    => 'WebPage',
  '@id'      => 'https://www.oaksresidency.com/register.php#webpage',
  'url'      => 'https://www.oaksresidency.com/register.php',
  'name'     => 'Create Account | Oaks Residency',
  'description' => 'Create your Oaks Residency guest account for seamless luxury hotel bookings.',
  'isPartOf' => ['@id' => 'https://www.oaksresidency.com/#website'],
  'breadcrumb' => [
    '@type'           => 'BreadcrumbList',
    'itemListElement' => [
      ['@type' => 'ListItem', 'position' => 1, 'name' => 'Home',     'item' => 'https://www.oaksresidency.com/'],
      ['@type' => 'ListItem', 'position' => 2, 'name' => 'Register', 'item' => 'https://www.oaksresidency.com/register.php'],
    ],
  ],
];
// ─────────────────────────────────────────────────────────────────────
include __DIR__ . '/inc/header.php';
?>

<div class="auth-modal-wrapper">
  <div class="auth-popup-card" style="max-width: 520px;">
    
    <div class="auth-popup-header">
      <h2>Create Your Account</h2>
      <p>Register for an Oaks Residency guest account</p>
    </div>

    <!-- Navigation Tabs inside Pop-up Window -->
    <div class="auth-popup-tabs">
      <a href="login.php?redirect=<?php echo urlencode($redirect); ?>" class="auth-popup-tab">👤 User Login</a>
      <a href="register.php?redirect=<?php echo urlencode($redirect); ?>" class="auth-popup-tab active">📝 Register</a>
      <a href="admin_login.php" class="auth-popup-tab">🔑 Admin</a>
    </div>

    <?php if (!empty($errors)): ?>
      <div class="auth-alert-box error" style="flex-direction: column; align-items: flex-start;">
        <strong style="display: flex; align-items: center; gap: 6px;">⚠️ Registration Error:</strong>
        <ul style="margin: 4px 0 0 0; padding-left: 20px; font-size: 0.82rem;">
          <?php foreach ($errors as $err): ?>
            <li><?php echo htmlspecialchars($err); ?></li>
          <?php endforeach; ?>
        </ul>
      </div>
    <?php endif; ?>

    <form action="register.php?redirect=<?php echo urlencode($redirect); ?>" method="POST" id="registerForm" novalidate style="display: flex; flex-direction: column; gap: 16px;">
      <input type="hidden" name="redirect" value="<?php echo htmlspecialchars($redirect); ?>">
      
      <div class="form-field-group">
        <label class="form-field-label">Full Name</label>
        <div class="input-with-icon">
          <span class="field-icon">👤</span>
          <input type="text" name="name" value="<?php echo htmlspecialchars($name); ?>" placeholder="e.g. John Doe" required>
        </div>
      </div>

      <div class="form-field-group">
        <label class="form-field-label">Email Address</label>
        <div class="input-with-icon">
          <span class="field-icon">✉️</span>
          <input type="email" name="email" value="<?php echo htmlspecialchars($email); ?>" placeholder="name@domain.com" required>
        </div>
      </div>

      <div class="form-field-group">
        <label class="form-field-label">Mobile Number</label>
        <div class="input-with-icon">
          <span class="field-icon">📱</span>
          <input type="tel" name="mobile" value="<?php echo htmlspecialchars($mobile); ?>" placeholder="e.g. 9876543210" required pattern="[0-9]{10,15}">
        </div>
      </div>

      <div class="form-field-group">
        <label class="form-field-label">Password</label>
        <div class="input-with-icon">
          <span class="field-icon">🔒</span>
          <input type="password" name="password" id="password" placeholder="Min 8 chars with a number" required>
        </div>
      </div>

      <div class="form-field-group">
        <label class="form-field-label">Confirm Password</label>
        <div class="input-with-icon">
          <span class="field-icon">🔒</span>
          <input type="password" name="confirm_password" id="confirm_password" placeholder="Re-enter password" required>
        </div>
      </div>

      <button type="submit" class="btn-primary-gold" style="width: 100%; margin-top: 6px;">
        <span>Create Account & Proceed</span> <span class="btn-arrow">→</span>
      </button>
    </form>

    <div style="text-align: center; margin-top: 22px; padding-top: 18px; border-top: 1px solid #f1f5f9; font-size: 0.88rem; color: #64748b;">
      Already have an account? <a href="login.php?redirect=<?php echo urlencode($redirect); ?>" style="color: var(--gold); font-weight: 700; text-decoration: none;">Log In Here</a>
    </div>
  </div>
</div>

<?php include __DIR__ . '/inc/footer.php'; ?>
