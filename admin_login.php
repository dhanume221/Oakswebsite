<?php
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}
require_once __DIR__ . '/db.php';

// Redirect if already logged in as admin
if (isset($_SESSION['user']) && $_SESSION['user']['role'] === 'admin') {
    header('Location: admin_dashboard.php');
    exit;
}

$error = '';
$email = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $email = trim($_POST['email'] ?? '');
    $password = $_POST['password'] ?? '';

    if (empty($email) || empty($password)) {
        $error = "Please enter both Email and Password.";
    } else {
        try {
            $stmt = $pdo->prepare("SELECT id, name, email, mobile, password, role FROM users WHERE email = ?");
            $stmt->execute([$email]);
            $user = $stmt->fetch(PDO::FETCH_ASSOC);

            if ($user && password_verify($password, $user['password'])) {
                if ($user['role'] !== 'admin') {
                    $error = "Access Denied. Your account does not have administrator privileges.";
                } else {
                    $_SESSION['user'] = [
                        'id' => $user['id'],
                        'name' => $user['name'],
                        'email' => $user['email'],
                        'mobile' => $user['mobile'],
                        'role' => $user['role']
                    ];
                    header('Location: admin_dashboard.php');
                    exit;
                }
            } else {
                $error = "Invalid Administrator credentials.";
            }
        } catch (PDOException $e) {
            $error = "Database error: " . $e->getMessage();
        }
    }
}

// ── Admin Login SEO (noindex – private page) ─────────────────────
$pageTitle       = 'Admin Login | Oaks Residency';
$pageDescription = 'Oaks Residency administration portal login.';
$pageNoIndex     = true;
// ─────────────────────────────────────────────────────────────────────
include __DIR__ . '/inc/header.php';
?>

<div class="auth-modal-wrapper">
  <div class="auth-popup-card">
    
    <div class="auth-popup-header">
      <h2>Admin Control Portal</h2>
      <p>Management authentication for Oaks Residency staff</p>
    </div>

    <!-- Navigation Tabs inside Pop-up Window -->
    <div class="auth-popup-tabs">
      <a href="login.php" class="auth-popup-tab">👤 User Login</a>
      <a href="register.php" class="auth-popup-tab">📝 Register</a>
      <a href="admin_login.php" class="auth-popup-tab active">🔑 Admin</a>
    </div>

    <?php if (!empty($error)): ?>
      <div class="auth-alert-box error">
        <span>⚠️</span> <span><?php echo htmlspecialchars($error); ?></span>
      </div>
    <?php endif; ?>

    <form action="admin_login.php" method="POST" style="display: flex; flex-direction: column; gap: 18px;">
      
      <div class="form-field-group">
        <label class="form-field-label">Admin Email Address</label>
        <div class="input-with-icon">
          <span class="field-icon">✉️</span>
          <input type="email" name="email" value="<?php echo htmlspecialchars($email ?: 'admin@oaksresidency.com'); ?>" placeholder="admin@oaksresidency.com" required>
        </div>
      </div>

      <div class="form-field-group">
        <label class="form-field-label">Admin Password</label>
        <div class="input-with-icon">
          <span class="field-icon">🔒</span>
          <input type="password" name="password" placeholder="Enter administrator password" required>
        </div>
      </div>

      <button type="submit" class="btn-primary-gold" style="width: 100%; margin-top: 6px;">
        <span>Access Admin Portal</span> <span class="btn-arrow">→</span>
      </button>
    </form>

    <div style="text-align: center; margin-top: 24px; padding-top: 18px; border-top: 1px solid #f1f5f9; font-size: 0.85rem; color: #64748b;">
      Default Master Login Credentials:<br>
      <span style="color: #758D1C; font-family: monospace; font-size: 0.82rem; font-weight: 700;">Email: admin@oaksresidency.com | Pass: Admin@1234</span>
    </div>
  </div>
</div>

<?php include __DIR__ . '/inc/footer.php'; ?>
