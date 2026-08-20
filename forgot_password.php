<?php
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}
require_once __DIR__ . '/db.php';
require_once __DIR__ . '/room_helpers.php';
require_once __DIR__ . '/mail_helper.php';

// Redirect if already logged in
if (isset($_SESSION['user'])) {
    header('Location: index.php');
    exit;
}

$error = '';
$success = false;
$identity = '';
$sentUser = null;
$whatsAppUrl = '';
$resetUrl = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $identity = trim($_POST['identity'] ?? '');

    if (empty($identity)) {
        $error = "Please enter your registered email address or mobile phone number.";
    } else {
        try {
            // Find user by email OR mobile number
            $stmt = $pdo->prepare("SELECT * FROM users WHERE email = ? OR mobile = ?");
            $stmt->execute([$identity, $identity]);
            $user = $stmt->fetch(PDO::FETCH_ASSOC);

            if ($user) {
                // Generate 64-character secure hexadecimal token & 1-hour expiration
                $token = bin2hex(random_bytes(32));
                $expiresAt = date('Y-m-d H:i:s', strtotime('+1 hour'));

                $updStmt = $pdo->prepare("UPDATE users SET reset_token = ?, reset_expires_at = ? WHERE id = ?");
                $updStmt->execute([$token, $expiresAt, $user['id']]);

                // Send Email Notification
                send_password_reset_email($pdo, (int) $user['id'], $token);

                // Format WhatsApp Direct Link
                $baseUrl = get_email_base_url();
                $resetUrl = $baseUrl . '/reset_password.php?token=' . urlencode($token);

                $cleanPhone = preg_replace('/[^0-9]/', '', $user['mobile']);
                if (strlen($cleanPhone) === 10) {
                    $cleanPhone = '91' . $cleanPhone; // Default India country code
                }

                $waText = "Hello " . $user['name'] . ",\n\nHere is your password reset link for Oaks Residency:\n" . $resetUrl . "\n\nThis link is valid for 1 hour.";
                $whatsAppUrl = "https://api.whatsapp.com/send?phone=" . $cleanPhone . "&text=" . rawurlencode($waText);

                $success = true;
                $sentUser = $user;
            } else {
                $error = "No registered account found matching '$identity'. Please verify your details or register a new account.";
            }
        } catch (PDOException $e) {
            $error = "Database error: " . $e->getMessage();
        }
    }
}

// ── SEO ─────────────────────────────────────────────────────────────
$pageTitle       = 'Forgot Password | Oaks Residency';
$pageDescription = 'Reset your Oaks Residency account password easily via email or WhatsApp.';
$pageNoIndex     = true;
include __DIR__ . '/inc/header.php';
?>

<div class="auth-modal-wrapper" style="min-height: 80vh; display: flex; align-items: center; justify-content: center; padding: 60px 15px;">
  <div class="auth-popup-card" style="max-width: 480px; width: 100%; background: #ffffff; border-radius: 24px; padding: 36px; box-shadow: 0 15px 40px rgba(0,0,0,0.06); border: 1px solid rgba(0,0,0,0.04);">
    
    <div class="auth-popup-header" style="text-align: center; margin-bottom: 24px;">
      <div style="font-size: 2.8rem; margin-bottom: 8px;">🔑</div>
      <h2 style="font-family: var(--font-heading); color: var(--dark); font-size: 1.6rem; margin: 0 0 6px 0;">Forgot Password</h2>
      <p style="color: #64748b; font-size: 0.88rem; margin: 0;">Enter your registered email address or mobile number to receive your password reset link.</p>
    </div>

    <?php if ($success && $sentUser): ?>
      <div style="background: #e6f6ec; border-left: 4px solid #2a7a4d; color: #1e5636; padding: 18px 20px; border-radius: 14px; margin-bottom: 24px; font-size: 0.88rem; line-height: 1.6;">
        <strong style="font-size: 0.95rem; display: block; margin-bottom: 6px;">🎉 Reset Link Generated!</strong>
        A password reset link has been dispatched to <strong><?php echo htmlspecialchars($sentUser['email']); ?></strong>.
      </div>

      <div style="display: flex; flex-direction: column; gap: 14px; margin-bottom: 24px;">
        <!-- WhatsApp Direct Launch Button -->
        <a href="<?php echo htmlspecialchars($whatsAppUrl); ?>" target="_blank" class="btn-primary" 
           style="background: #25D366; color: #ffffff; padding: 14px 20px; border-radius: 12px; font-weight: 700; text-decoration: none; display: flex; align-items: center; justify-content: center; gap: 10px; font-size: 0.92rem; box-shadow: 0 4px 15px rgba(37,211,102,0.25);">
           <span>💬 Send Link via WhatsApp</span> &rarr;
        </a>

        <!-- Copy / Open Reset Link Button -->
        <a href="<?php echo htmlspecialchars($resetUrl); ?>" class="btn-primary" 
           style="background: var(--gold); color: #ffffff; padding: 12px 20px; border-radius: 12px; font-weight: 700; text-decoration: none; display: flex; align-items: center; justify-content: center; gap: 8px; font-size: 0.88rem;">
           <span>🔗 Open Reset Page Now</span>
        </a>
      </div>

      <div style="text-align: center; border-top: 1px solid #edf2f7; padding-top: 18px;">
        <a href="login.php" style="color: var(--dark); font-weight: 600; text-decoration: none; font-size: 0.88rem;">&larr; Return to Login</a>
      </div>

    <?php else: ?>

      <?php if (!empty($error)): ?>
        <div style="background: #fdf2f2; border-left: 4px solid #9b1c1c; color: #9b1c1c; padding: 14px 18px; border-radius: 12px; margin-bottom: 20px; font-size: 0.88rem; font-weight: 500;">
          ⚠️ <?php echo htmlspecialchars($error); ?>
        </div>
      <?php endif; ?>

      <form action="forgot_password.php" method="POST" style="display: flex; flex-direction: column; gap: 18px;">
        
        <div class="form-field-group">
          <label class="form-field-label" style="font-weight: 600; color: #475569; font-size: 0.85rem; margin-bottom: 6px; display: block;">Registered Email or Mobile Number</label>
          <div class="input-with-icon" style="position: relative;">
            <span class="field-icon" style="position: absolute; left: 14px; top: 50%; transform: translateY(-50%); font-size: 1.1rem;">📱</span>
            <input type="text" name="identity" value="<?php echo htmlspecialchars($identity); ?>" placeholder="Enter email or 10-digit phone number" required
                   style="width: 100%; padding: 12px 14px 12px 44px; border: 1.5px solid #cbd5e1; border-radius: 10px; font-size: 0.92rem; outline: none; transition: border-color 0.2s;"
                   onfocus="this.style.borderColor='var(--gold)'" onblur="this.style.borderColor='#cbd5e1'">
          </div>
        </div>

        <button type="submit" class="btn-primary-gold" style="width: 100%; padding: 14px; font-weight: 700; border-radius: 12px; margin-top: 6px; font-size: 0.95rem;">
          <span>Generate Password Reset Link</span> &rarr;
        </button>
      </form>

      <div style="text-align: center; margin-top: 24px; padding-top: 18px; border-top: 1px solid #f1f5f9; font-size: 0.88rem; color: #64748b;">
        Remembered your password? <a href="login.php" style="color: var(--gold); font-weight: 700; text-decoration: none;">Log In</a>
      </div>

    <?php endif; ?>

  </div>
</div>

<?php include __DIR__ . '/inc/footer.php'; ?>
