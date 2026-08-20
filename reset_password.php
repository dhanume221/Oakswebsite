<?php
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}
require_once __DIR__ . '/db.php';
require_once __DIR__ . '/room_helpers.php';

$token = trim($_GET['token'] ?? $_POST['token'] ?? '');
$error = '';
$resetSuccess = false;
$validUser = null;

if (!empty($token)) {
    try {
        $stmt = $pdo->prepare("SELECT * FROM users WHERE reset_token = ? AND reset_expires_at > ?");
        $stmt->execute([$token, date('Y-m-d H:i:s')]);
        $validUser = $stmt->fetch(PDO::FETCH_ASSOC);
    } catch (PDOException $e) {
        $validUser = null;
    }
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $newPass = $_POST['new_password'] ?? '';
    $confirmPass = $_POST['confirm_password'] ?? '';

    if (!$validUser) {
        $error = "This password reset link is invalid or has expired. Please request a new one.";
    } elseif (empty($newPass) || empty($confirmPass)) {
        $error = "Please enter and confirm your new password.";
    } elseif (strlen($newPass) < 6) {
        $error = "Password must be at least 6 characters long.";
    } elseif ($newPass !== $confirmPass) {
        $error = "New password and confirmation password do not match.";
    } else {
        try {
            $hashedPassword = password_hash($newPass, PASSWORD_DEFAULT);
            $upd = $pdo->prepare("UPDATE users SET password = ?, reset_token = NULL, reset_expires_at = NULL WHERE id = ?");
            $upd->execute([$hashedPassword, $validUser['id']]);

            $resetSuccess = true;
        } catch (PDOException $e) {
            $error = "Database error updating password: " . $e->getMessage();
        }
    }
}

// ── SEO ─────────────────────────────────────────────────────────────
$pageTitle       = 'Reset Password | Oaks Residency';
$pageDescription = 'Set a new password for your Oaks Residency member account.';
$pageNoIndex     = true;
include __DIR__ . '/inc/header.php';
?>

<div class="auth-modal-wrapper" style="min-height: 80vh; display: flex; align-items: center; justify-content: center; padding: 60px 15px;">
  <div class="auth-popup-card" style="max-width: 480px; width: 100%; background: #ffffff; border-radius: 24px; padding: 36px; box-shadow: 0 15px 40px rgba(0,0,0,0.06); border: 1px solid rgba(0,0,0,0.04);">
    
    <div class="auth-popup-header" style="text-align: center; margin-bottom: 24px;">
      <div style="font-size: 2.8rem; margin-bottom: 8px;">🔐</div>
      <h2 style="font-family: var(--font-heading); color: var(--dark); font-size: 1.6rem; margin: 0 0 6px 0;">Set New Password</h2>
      <p style="color: #64748b; font-size: 0.88rem; margin: 0;">Create a new secure password for your Oaks Residency account.</p>
    </div>

    <?php if ($resetSuccess): ?>
      <div style="background: #e6f6ec; border-left: 4px solid #2a7a4d; color: #1e5636; padding: 20px; border-radius: 14px; margin-bottom: 24px; text-align: center; font-size: 0.92rem; line-height: 1.6;">
        <div style="font-size: 2.5rem; margin-bottom: 10px;">🎉</div>
        <strong style="font-size: 1.1rem; display: block; margin-bottom: 6px; color: #15803d;">Password Updated Successfully!</strong>
        Your account password has been updated. You can now sign in using your new credentials.
      </div>

      <a href="login.php" class="btn-primary" 
         style="display: flex; align-items: center; justify-content: center; width: 100%; background: var(--gold); color: #ffffff; padding: 14px; border-radius: 12px; font-weight: 700; text-decoration: none; font-size: 0.95rem;">
         <span>Log In to Your Account</span> &rarr;
      </a>

    <?php elseif (!$validUser): ?>

      <div style="background: #fdf2f2; border-left: 4px solid #9b1c1c; color: #9b1c1c; padding: 18px; border-radius: 14px; margin-bottom: 24px; font-size: 0.88rem; line-height: 1.6;">
        <strong style="font-size: 0.95rem; display: block; margin-bottom: 4px;">⚠️ Invalid or Expired Reset Link</strong>
        This password reset link is invalid or has expired (1-hour window). Please request a new link.
      </div>

      <a href="forgot_password.php" class="btn-primary" 
         style="display: flex; align-items: center; justify-content: center; width: 100%; background: #222; color: #ffffff; padding: 14px; border-radius: 12px; font-weight: 700; text-decoration: none; font-size: 0.92rem;">
         <span>Request New Reset Link</span> &rarr;
      </a>

    <?php else: ?>

      <?php if (!empty($error)): ?>
        <div style="background: #fdf2f2; border-left: 4px solid #9b1c1c; color: #9b1c1c; padding: 14px 18px; border-radius: 12px; margin-bottom: 20px; font-size: 0.88rem; font-weight: 500;">
          ⚠️ <?php echo htmlspecialchars($error); ?>
        </div>
      <?php endif; ?>

      <form action="reset_password.php?token=<?php echo urlencode($token); ?>" method="POST" style="display: flex; flex-direction: column; gap: 18px;">
        <input type="hidden" name="token" value="<?php echo htmlspecialchars($token); ?>">
        
        <div class="form-field-group">
          <label class="form-field-label" style="font-weight: 600; color: #475569; font-size: 0.85rem; margin-bottom: 6px; display: block;">New Password</label>
          <div class="input-with-icon" style="position: relative;">
            <span class="field-icon" style="position: absolute; left: 14px; top: 50%; transform: translateY(-50%); font-size: 1.1rem;">🔒</span>
            <input type="password" name="new_password" required placeholder="At least 6 characters" id="newPassField"
                   style="width: 100%; padding: 12px 14px 12px 44px; border: 1.5px solid #cbd5e1; border-radius: 10px; font-size: 0.92rem; outline: none; transition: border-color 0.2s;"
                   onfocus="this.style.borderColor='var(--gold)'" onblur="this.style.borderColor='#cbd5e1'">
          </div>
        </div>

        <div class="form-field-group">
          <label class="form-field-label" style="font-weight: 600; color: #475569; font-size: 0.85rem; margin-bottom: 6px; display: block;">Confirm New Password</label>
          <div class="input-with-icon" style="position: relative;">
            <span class="field-icon" style="position: absolute; left: 14px; top: 50%; transform: translateY(-50%); font-size: 1.1rem;">🔒</span>
            <input type="password" name="confirm_password" required placeholder="Re-enter new password"
                   style="width: 100%; padding: 12px 14px 12px 44px; border: 1.5px solid #cbd5e1; border-radius: 10px; font-size: 0.92rem; outline: none; transition: border-color 0.2s;"
                   onfocus="this.style.borderColor='var(--gold)'" onblur="this.style.borderColor='#cbd5e1'">
          </div>
        </div>

        <button type="submit" class="btn-primary-gold" style="width: 100%; padding: 14px; font-weight: 700; border-radius: 12px; margin-top: 6px; font-size: 0.95rem;">
          <span>Update Account Password</span> &rarr;
        </button>
      </form>

    <?php endif; ?>

  </div>
</div>

<?php include __DIR__ . '/inc/footer.php'; ?>
