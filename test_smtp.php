<?php
/**
 * test_smtp.php
 * Diagnostic tool for testing SMTP server credentials & email dispatch.
 */

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

require_once __DIR__ . '/config.php';
require_once __DIR__ . '/room_helpers.php';
require_once __DIR__ . '/mail_helper.php';

$testEmail = trim($_POST['test_email'] ?? $_GET['test_email'] ?? 'oaksresidency@gmail.com');
$templateType = trim($_POST['template_type'] ?? $_GET['template_type'] ?? 'welcome');
$smtpOutput = '';
$tested = false;
$success = false;

$reqMethod = $_SERVER['REQUEST_METHOD'] ?? 'GET';
if ($reqMethod === 'POST' || isset($_GET['test_email'])) {
    $tested = true;
    
    if ($templateType === 'welcome') {
        $dummyUser = [
            'id' => 999,
            'name' => 'John Doe',
            'email' => $testEmail,
            'mobile' => '9876543210',
            'created_at' => date('Y-m-d H:i:s')
        ];
        $subject = "Welcome to Oaks Residency, " . $dummyUser['name'] . "! ✨";
        $htmlBody = build_welcome_email_html($dummyUser);
        $testRoomType = 'Standard';
    } elseif ($templateType === 'confirmation') {
        $dummyBooking = [
            'id' => 999,
            'booking_reference' => 'OAKSBK9999',
            'name' => 'John Doe',
            'email' => $testEmail,
            'mobile' => '9876543210',
            'room_type' => 'Standard',
            'check_in' => date('Y-m-d'),
            'check_out' => date('Y-m-d', strtotime('+2 days')),
            'guests' => 2,
            'total_price' => 5250.00,
            'created_at' => date('Y-m-d H:i:s'),
            'payment_status' => 'paid',
            'razorpay_payment_id' => 'pay_demo_test123'
        ];
        $subject = "Booking Confirmation & Invoice - OAKSBK9999 | Oaks Residency";
        $htmlBody = build_booking_email_html($dummyBooking, 'confirmation');
        $testRoomType = 'Standard';
    } else {
        $subject = "Test Email Connection | Oaks Residency (" . date('H:i:s') . ")";
        $htmlBody = "
        <div style='font-family:sans-serif; padding:30px; background:#f4f6f8;'>
          <div style='max-width:500px; margin:0 auto; background:#fff; padding:30px; border-radius:16px; box-shadow:0 10px 25px rgba(0,0,0,0.05);'>
            <h2 style='color:#758D1C; margin-top:0;'>🎉 SMTP Connection Test Successful!</h2>
            <p>This is a test email sent from your <strong>Oaks Residency</strong> application.</p>
            <hr style='border:none; border-top:1px solid #eee; margin:20px 0;'>
            <p style='font-size:0.85rem; color:#666;'>Sent to: <strong>" . htmlspecialchars($testEmail) . "</strong><br>Time: " . date('Y-m-d H:i:s') . "</p>
          </div>
        </div>
        ";
        $testRoomType = 'Standard';
    }

    $log = '';
    if (!empty(SMTP_HOST) && !empty(SMTP_USER)) {
        $success = send_smtp_email($testEmail, "John Doe", $subject, $htmlBody, $log, $testRoomType);
        $smtpOutput = $log;
    } else {
        $success = send_html_email($testEmail, "John Doe", $subject, $htmlBody, 'test_' . $templateType, $testRoomType);
        $smtpOutput = "SMTP_HOST or SMTP_USER is empty in config.php / .env.\nAttempted fallback mail() & saved full HTML preview to email_previews/ folder.\nCheck email_previews/ folder for rendered HTML output.";
    }
}

// ── Diagnostics Display ───────────────────────────────────────────
?>
<!DOCTYPE html>
<html lang="en">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1.0">
  <title>SMTP Diagnostics - Oaks Residency</title>
  <style>
    body { font-family: -apple-system, BlinkMacSystemFont, 'Segoe UI', Roboto, sans-serif; background: #f1f5f9; margin: 0; padding: 40px 20px; color: #1e293b; }
    .card { max-width: 680px; margin: 0 auto; background: #fff; border-radius: 16px; padding: 32px; box-shadow: 0 4px 20px rgba(0,0,0,0.06); }
    h2 { margin-top: 0; color: #0f172a; }
    .status-box { padding: 16px; border-radius: 10px; margin-bottom: 24px; font-size: 0.9rem; line-height: 1.5; }
    .success { background: #dcfce7; color: #15803d; border-left: 4px solid #22c55e; }
    .error { background: #fee2e2; color: #b91c1c; border-left: 4px solid #dc2626; }
    table { width: 100%; border-collapse: collapse; margin: 20px 0; font-size: 0.88rem; }
    td, th { padding: 10px 14px; border: 1px solid #e2e8f0; text-align: left; }
    th { background: #f8fafc; font-weight: 600; color: #475569; }
    pre { background: #0f172a; color: #38bdf8; padding: 16px; border-radius: 12px; font-family: monospace; font-size: 0.82rem; overflow-x: auto; white-space: pre-wrap; line-height: 1.5; }
    .btn { background: #758D1C; color: #fff; padding: 12px 24px; border-radius: 10px; border: none; font-size: 0.9rem; font-weight: 600; cursor: pointer; text-decoration: none; display: inline-block; }
    .btn:hover { background: #5E7116; }
    input[type="email"] { width: 100%; padding: 12px 14px; border: 1.5px solid #cbd5e1; border-radius: 10px; font-size: 0.9rem; outline: none; box-sizing: border-box; }
  </style>
</head>
<body>

<div class="card">
  <h2>📬 SMTP Email Diagnostics</h2>
  <p style="color: #64748b; font-size: 0.88rem; margin: 0 0 24px 0;">Test your SMTP connection settings and verify live email delivery.</p>

  <?php if ($tested): ?>
    <?php if ($success): ?>
      <div class="status-box success">
        🎉 <strong>Email Dispatched Successfully!</strong><br>
        Check the inbox for <code><?php echo htmlspecialchars($testEmail); ?></code> (and Spam folder).
      </div>
    <?php else: ?>
      <div class="status-box error">
        ⚠️ <strong>Email Sending Failed or SMTP Not Configured</strong><br>
        Review the diagnostic log below to see exact server responses.
      </div>
    <?php endif; ?>
  <?php endif; ?>

  <h3 style="font-size:1rem; margin-bottom:10px;">Current SMTP Settings (config.php / .env)</h3>
  <table>
    <tr><th>Setting</th><th>Value</th></tr>
    <tr><td>SMTP_HOST</td><td><code><?php echo htmlspecialchars(SMTP_HOST ?: 'NOT CONFIGURED'); ?></code></td></tr>
    <tr><td>SMTP_PORT</td><td><code><?php echo SMTP_PORT; ?></code></td></tr>
    <tr><td>SMTP_USER</td><td><code><?php echo htmlspecialchars(SMTP_USER ?: 'NOT CONFIGURED'); ?></code></td></tr>
    <tr><td>SMTP_PASS</td><td><code><?php echo SMTP_PASS ? '••••••••' : 'NOT CONFIGURED'; ?></code></td></tr>
    <tr><td>SMTP_SECURE</td><td><code><?php echo htmlspecialchars(SMTP_SECURE); ?></code></td></tr>
    <tr><td>SMTP_FROM_EMAIL</td><td><code><?php echo htmlspecialchars(SMTP_FROM_EMAIL); ?></code></td></tr>
  </table>

  <form action="test_smtp.php" method="POST" style="margin-top:24px;">
    <div style="margin-bottom:14px;">
      <label style="font-size:0.85rem; font-weight:600; color:#475569; display:block; margin-bottom:6px;">Select Template to Test</label>
      <select name="template_type" style="width:100%; padding:12px 14px; border:1.5px solid #cbd5e1; border-radius:10px; font-size:0.9rem; outline:none; background:#fff; font-family:inherit;">
        <option value="confirmation" <?php echo $templateType === 'confirmation' ? 'selected' : ''; ?>>🏨 Booking Confirmation & Invoice (With Room Photo & Logo)</option>
        <option value="welcome" <?php echo $templateType === 'welcome' ? 'selected' : ''; ?>>✨ Oaks Welcome Email (With Logo & Luxury Template)</option>
        <option value="simple" <?php echo $templateType === 'simple' ? 'selected' : ''; ?>>✉️ Basic SMTP Ping / Connection Test</option>
      </select>
    </div>
    <label style="font-size:0.85rem; font-weight:600; color:#475569; display:block; margin-bottom:6px;">Test Recipient Email Address</label>
    <div style="display:flex; gap:10px;">
      <input type="email" name="test_email" value="<?php echo htmlspecialchars($testEmail); ?>" required placeholder="your_email@gmail.com">
      <button type="submit" class="btn" style="white-space:nowrap;">Send Test Email</button>
    </div>
  </form>

  <?php if (!empty($smtpOutput)): ?>
    <h3 style="font-size:1rem; margin-top:28px; margin-bottom:10px;">Diagnostic Server Log</h3>
    <pre><?php echo htmlspecialchars($smtpOutput); ?></pre>
  <?php endif; ?>

  <div style="margin-top:30px; font-size:0.82rem; color:#64748b; background:#f8fafc; padding:16px; border-radius:12px; border:1px solid #e2e8f0;">
    <strong>💡 How to configure Gmail SMTP for live email delivery:</strong><br>
    <ol style="margin:8px 0 0 20px; padding:0;">
      <li>Set <code>SMTP_HOST=smtp.gmail.com</code> in <code>.env</code> or <code>config.php</code></li>
      <li>Set <code>SMTP_PORT=587</code> and <code>SMTP_SECURE=tls</code></li>
      <li>Set <code>SMTP_USER=your_gmail_address@gmail.com</code></li>
      <li>Create a 16-character <strong>App Password</strong> in your Google Account (Security &rarr; 2-Step Verification &rarr; App Passwords) and set it as <code>SMTP_PASS</code></li>
    </ol>
  </div>
</div>

</body>
</html>
