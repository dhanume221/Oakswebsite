<?php
/**
 * mail_helper.php
 * Email dispatch helper module for Oaks Residency.
 * Generates and sends high-end HTML emails for booking confirmations and room vacate summaries.
 */

require_once __DIR__ . '/db.php';
require_once __DIR__ . '/room_helpers.php';

/**
 * Gets absolute base URL for asset URLs in emails.
 */
function get_email_base_url(): string
{
  if (defined('APP_URL') && !empty(APP_URL) && strpos(APP_URL, 'localhost') === false && strpos(APP_URL, '127.0.0.1') === false) {
    return rtrim(APP_URL, '/');
  }
  $protocol = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') ? 'https://' : 'http://';
  $host = $_SERVER['HTTP_HOST'] ?? 'localhost:8080';
  return rtrim($protocol . $host, '/');
}

/**
 * Gets logo image URL for emails.
 * Uses CID inline attachment (cid:oaks_logo) so email clients (Gmail, Outlook, Yahoo)
 * render the logo 100% reliably without external HTTP server dependencies.
 */
function get_email_logo_url(): string
{
  return 'cid:oaks_logo';
}

/**
 * Returns room thumbnail file path, mime type, and name for email inline attachments.
 */
function get_room_thumbnail_file(string $roomType): array
{
  $roomTypeLower = strtolower($roomType);
  $thumbDir = __DIR__ . '/images/thumbnails';

  if (strpos($roomTypeLower, 'executive') !== false) {
    $thumbPath = $thumbDir . '/executive_suite.jpg';
    $origPath = __DIR__ . '/images/Executive/ES3.png';
    $name = 'executive_suite.jpg';
  } elseif (strpos($roomTypeLower, 'triple') !== false) {
    $thumbPath = $thumbDir . '/premium_triple.jpg';
    $origPath = __DIR__ . '/images/Premium Triple Suite/PT4.png';
    $name = 'premium_triple.jpg';
  } elseif (strpos($roomTypeLower, 'junior') !== false || strpos($roomTypeLower, 'grand') !== false) {
    $thumbPath = $thumbDir . '/junior_suite.jpg';
    $origPath = __DIR__ . '/images/Grand/GS4.png';
    $name = 'junior_suite.jpg';
  } else {
    $thumbPath = $thumbDir . '/standard.jpg';
    $origPath = __DIR__ . '/images/Standard Room/Nano2.png';
    $name = 'standard.jpg';
  }

  if (file_exists($thumbPath)) {
    return ['path' => $thumbPath, 'mime' => 'image/jpeg', 'name' => $name];
  }
  if (file_exists($origPath)) {
    $ext = strtolower(pathinfo($origPath, PATHINFO_EXTENSION));
    $mime = ($ext === 'jpg' || $ext === 'jpeg') ? 'image/jpeg' : 'image/png';
    return ['path' => $origPath, 'mime' => $mime, 'name' => basename($origPath)];
  }
  return ['path' => null, 'mime' => 'image/jpeg', 'name' => 'room.jpg'];
}

/**
 * Maps room type name to room thumbnail image URL.
 * Uses CID inline attachment (cid:oaks_room) so email clients render it reliably.
 */
function get_room_image_url(string $roomType): string
{
  return 'cid:oaks_room';
}

/**
 * Constructs a multipart/related MIME payload with CID inline attachments for logo.png and room photo.
 * This guarantees 100% image display in Gmail, Yahoo, Outlook, and mobile apps.
 */
function build_mime_email_payload(string $toEmail, string $toName, string $subject, string $htmlBody, string $fromEmail, string $fromName, string $roomType = 'Standard'): array
{
  $boundary = "----=_NextPart_" . md5(uniqid((string) mt_rand(), true));

  $logoPath = __DIR__ . '/logo.png';
  $hasLogo = file_exists($logoPath);

  // Map room image path
  $roomInfo = get_room_thumbnail_file($roomType);
  $roomPath = $roomInfo['path'];
  $hasRoom = ($roomPath && file_exists($roomPath) && strpos($htmlBody, 'cid:oaks_room') !== false);

  // If CID references are not in HTML, replace logo tags with CID references
  $processedHtml = $htmlBody;
  if ($hasLogo && strpos($processedHtml, 'cid:oaks_logo') === false) {
    $processedHtml = preg_replace('/src=["\'](?:https?:\/\/[^\/]+)?\/logo\.png["\']/i', 'src="cid:oaks_logo"', $processedHtml);
    $processedHtml = preg_replace('/src=["\']data:image\/[^;]+;base64,[^"\']+["\']/i', 'src="cid:oaks_logo"', $processedHtml, 1);
  }

  $headers = [];
  $headers[] = 'MIME-Version: 1.0';
  $headers[] = 'Content-Type: multipart/related; boundary="' . $boundary . '"';
  $headers[] = 'From: "' . addslashes($fromName) . '" <' . $fromEmail . '>';
  $headers[] = 'To: "' . addslashes($toName) . '" <' . $toEmail . '>';
  $headers[] = 'Subject: ' . $subject;
  $headers[] = 'Date: ' . date('r');
  $headers[] = 'X-Mailer: Oaks Residency MIME Mailer';

  $parts = [];

  // Part 1: HTML Content Body
  $parts[] = "--" . $boundary;
  $parts[] = "Content-Type: text/html; charset=UTF-8";
  $parts[] = "Content-Transfer-Encoding: 8bit";
  $parts[] = "";
  $parts[] = $processedHtml;

  // Part 2: Logo Inline Attachment (Content-ID: <oaks_logo>)
  if ($hasLogo) {
    $logoData = chunk_split(base64_encode(file_get_contents($logoPath)));
    $parts[] = "--" . $boundary;
    $parts[] = "Content-Type: image/png; name=\"logo.png\"";
    $parts[] = "Content-Transfer-Encoding: base64";
    $parts[] = "Content-ID: <oaks_logo>";
    $parts[] = "Content-Disposition: inline; filename=\"logo.png\"";
    $parts[] = "";
    $parts[] = $logoData;
  }

  // Part 3: Room Photo Inline Attachment (Content-ID: <oaks_room>)
  if ($hasRoom) {
    $mime = $roomInfo['mime'];
    $filename = $roomInfo['name'];
    $roomData = chunk_split(base64_encode(file_get_contents($roomPath)));

    $parts[] = "--" . $boundary;
    $parts[] = "Content-Type: {$mime}; name=\"{$filename}\"";
    $parts[] = "Content-Transfer-Encoding: base64";
    $parts[] = "Content-ID: <oaks_room>";
    $parts[] = "Content-Disposition: inline; filename=\"{$filename}\"";
    $parts[] = "";
    $parts[] = $roomData;
  }

  $parts[] = "--" . $boundary . "--";

  return [
    'headers' => $headers,
    'body' => implode("\r\n", $parts)
  ];
}

/**
 * Constructs responsive HTML email matching reference template design.
 *
 * @param array $b Booking record data array
 * @param string $type 'confirmation' or 'vacate'
 * @return string Complete HTML document string
 */
function build_booking_email_html(array $b, string $type = 'confirmation'): string
{
  $baseUrl = get_email_base_url();
  $logoUrl = get_email_logo_url();
  $roomImgUrl = get_room_image_url($b['room_type'] ?? 'Standard');
  $refNo = htmlspecialchars($b['booking_reference'] ?? format_booking_ref($b['id'] ?? 0));
  $guestName = htmlspecialchars($b['name'] ?? 'Valued Guest');
  $guestEmail = htmlspecialchars($b['email'] ?? '');
  $guestPhone = htmlspecialchars($b['user_account_mobile'] ?? $b['mobile'] ?? 'N/A');
  $roomType = htmlspecialchars($b['room_type'] ?? 'Standard Room');
  $checkIn = htmlspecialchars($b['check_in'] ?? '');
  $checkOut = htmlspecialchars($b['check_out'] ?? '');
  $guestsCount = (int) ($b['guests'] ?? 1);
  $totalAmount = '₹' . number_format((float) ($b['total_price'] ?? 0), 2);
  $createdDate = date('M d, Y', strtotime($b['created_at'] ?? 'now'));
  $paymentMethod = !empty($b['razorpay_payment_id']) ? 'Online (Razorpay)' : 'Cash / Counter Payment';

  if ($type === 'vacate') {
    $emailHeading = 'Your stay receipt is here!';
    $emailSubtext = 'Hi <strong>' . $guestName . '</strong>, thank you for staying at Oaks Residency. Here is your checkout summary.';
    $statusBadgeText = 'VACATED &amp; COMPLETED';
    $statusBadgeBg = '#dcfce7';
    $statusBadgeFg = '#15803d';
    $ctaButtonText = 'Download Receipt';
    $bannerDarkTitle = 'Thank you for choosing Oaks Residency!';
    $bannerDarkText = 'We hope you enjoyed your luxury stay. Manage your reservation history anytime on your portal.';
  } else {
    $emailHeading = 'Your invoice is here!';
    $emailSubtext = 'Hi <strong>' . $guestName . '</strong>, please take a moment to review your booking invoice.';
    $statusBadgeText = 'PAID &amp; CONFIRMED';
    $statusBadgeBg = '#dcfce7';
    $statusBadgeFg = '#15803d';
    $ctaButtonText = 'View My Booking';
    $bannerDarkTitle = 'Ready for your stay?';
    $bannerDarkText = 'See the full details, download your invoice, or manage your reservation anytime.';
  }

  $profileUrl = $baseUrl . '/profile.php';

  return <<<HTML
<!DOCTYPE html>
<html lang="en">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1.0">
  <title>{$emailHeading} - Oaks Residency</title>
</head>
<body style="margin:0; padding:0; background-color:#f4f6f8; font-family:'Segoe UI', Tahoma, Geneva, Verdana, sans-serif; color:#2d3748; -webkit-font-smoothing:antialiased;">

  <!-- Outer Background Table -->
  <table width="100%" border="0" cellspacing="0" cellpadding="0" style="background-color:#f4f6f8; padding:30px 10px;">
    <tr>
      <td align="center">
        
        <!-- Main Email Container -->
        <table width="100%" border="0" cellspacing="0" cellpadding="0" style="max-width:600px; background-color:#ffffff; border-radius:24px; box-shadow:0 15px 35px rgba(0,0,0,0.06); overflow:hidden;">
          
          <!-- Header Brand Logo Bar -->
          <tr>
            <td style="padding:28px 36px; border-bottom:1px solid #edf2f7; text-align:left;">
              <table width="100%" border="0" cellspacing="0" cellpadding="0">
                <tr>
                  <td align="left" style="vertical-align:middle;">
                    <img src="{$logoUrl}" alt="Oaks Residency Logo" style="height:64px; width:auto; max-width:180px; display:block;" />
                  </td>
                  <td align="right" style="vertical-align:middle; font-size:13px; font-weight:700; color:#758D1C; letter-spacing:1.5px; text-transform:uppercase;">
                    OAKS RESIDENCY
                  </td>
                </tr>
              </table>
            </td>
          </tr>

          <!-- Hero Heading Section -->
          <tr>
            <td style="padding:36px 36px 20px 36px; text-align:left;">
              <h1 style="margin:0 0 10px 0; font-size:28px; font-weight:800; color:#101828; line-height:1.2;">{$emailHeading}</h1>
              <p style="margin:0; font-size:15px; color:#667085; line-height:1.5;">{$emailSubtext}</p>
            </td>
          </tr>

          <!-- Invoice / Reservation Summary Card (Light Inset Box) -->
          <tr>
            <td style="padding:0 36px 24px 36px;">
              <table width="100%" border="0" cellspacing="0" cellpadding="0" style="background-color:#f8fafc; border-radius:20px; border:1px solid #e2e8f0; padding:24px;">
                <tr>
                  <td style="padding-bottom:18px; border-bottom:1px solid #e2e8f0;">
                    <h3 style="margin:0; font-size:18px; font-weight:700; color:#0f172a;">Booking Summary</h3>
                  </td>
                </tr>
              
                <!-- Table Details Rows -->
                <tr>
                  <td style="padding:16px 0 8px 0;">
                    <table width="100%" border="0" cellspacing="0" cellpadding="0" style="font-size:14px;">
                      <tr>
                        <td style="color:#64748b; padding:6px 0;">Reference number</td>
                        <td align="right" style="font-weight:700; color:#0f172a; padding:6px 0;">{$refNo}</td>
                      </tr> 
                      <tr>
                        <td style="color:#64748b; padding:6px 0;">Date</td>
                        <td align="right" style="font-weight:600; color:#334155; padding:6px 0;">{$createdDate}</td>
                      </tr>
                      <tr>
                        <td style="color:#64748b; padding:6px 0;">Stay Period</td>
                        <td align="right" style="font-weight:600; color:#334155; padding:6px 0;">{$checkIn} &mdash; {$checkOut}</td>
                      </tr>
                      <tr>
                        <td style="color:#64748b; padding:6px 0;">Payment Status</td>
                        <td align="right" style="padding:6px 0;">
                          <span style="background-color:{$statusBadgeBg}; color:{$statusBadgeFg}; padding:4px 12px; border-radius:20px; font-size:12px; font-weight:700; display:inline-block;">{$statusBadgeText}</span>
                        </td>
                      </tr>
                    </table>
                  </td>
                </tr>

                <!-- Selected Plan / Booked Room Card -->
                <tr>
                  <td style="padding-top:12px;">
                    <p style="margin:0 0 10px 0; font-size:13px; font-weight:600; color:#64748b; text-transform:uppercase; letter-spacing:0.5px;">Booked Accommodation</p>
                    <table width="100%" border="0" cellspacing="0" cellpadding="0" style="background-color:#ffffff; border-radius:14px; border:1px solid #e2e8f0; padding:14px;">
                      <tr>
                        <td width="70" style="vertical-align:middle;">
                          <img src="{$roomImgUrl}" alt="{$roomType}" style="width:64px; height:50px; border-radius:8px; object-fit:cover; display:block; border:1px solid #cbd5e1;" />
                        </td>
                        <td style="padding-left:14px; vertical-align:middle;">
                          <div style="font-size:15px; font-weight:700; color:#0f172a; margin-bottom:3px;">{$roomType}</div>
                          <div style="font-size:12px; color:#64748b;">{$guestsCount} Guest(s)</div>
                        </td>
                        <td align="right" style="vertical-align:middle;">
                          <div style="font-size:18px; font-weight:800; color:#758D1C;">{$totalAmount}</div>
                        </td>
                      </tr>
                    </table>
                  </td>
                </tr>

                <!-- Primary CTA Button -->
                <tr>
                  <td style="padding-top:20px;">
                    <a href="{$profileUrl}" target="_blank" style="display:block; width:100%; background-color:#758D1C; color:#ffffff; text-align:center; padding:14px 0; border-radius:12px; font-size:15px; font-weight:700; text-decoration:none; box-shadow:0 4px 12px rgba(117,141,28,0.25);">{$ctaButtonText}</a>
                  </td>
                </tr>
              </table>
            </td>
          </tr>

          <!-- Customer Information Section -->
          <tr>
            <td style="padding:0 36px 28px 36px;">
              <h3 style="margin:0 0 14px 0; font-size:18px; font-weight:700; color:#0f172a;">Customer information</h3>
              <table width="100%" border="0" cellspacing="0" cellpadding="0" style="font-size:13px; color:#475569; line-height:1.6;">
                <tr>
                  <td width="50%" style="vertical-align:top; padding-right:10px;">
                    <div style="color:#94a3b8; font-size:12px; margin-bottom:2px;">Guest Name</div>
                    <div style="font-weight:700; color:#0f172a; font-size:14px; margin-bottom:12px;">{$guestName}</div>
                    
                    <div style="color:#94a3b8; font-size:12px; margin-bottom:2px;">Guest Email</div>
                    <div style="font-weight:600; color:#334155; margin-bottom:12px;">{$guestEmail}</div>
                  </td>
                  <td width="50%" style="vertical-align:top; padding-left:10px;">
                    <div style="color:#94a3b8; font-size:12px; margin-bottom:2px;">Payment method</div>
                    <div style="font-weight:700; color:#0f172a; font-size:14px; margin-bottom:12px;">{$paymentMethod}</div>
                    
                    <div style="color:#94a3b8; font-size:12px; margin-bottom:2px;">Phone Number</div>
                    <div style="font-weight:600; color:#334155; margin-bottom:12px;">{$guestPhone}</div>
                  </td>
                </tr>
              </table>
            </td>
          </tr>

          <!-- Dark Branded Promotional Card -->
          <tr>
            <td style="padding:0 36px 36px 36px;">
              <table width="100%" border="0" cellspacing="0" cellpadding="0" style="background-color:#0f1219; border-radius:18px; padding:28px 24px; text-align:left; background-image:radial-gradient(circle at top right, rgba(117,141,28,0.2) 0%, transparent 60%);">
                <tr>
                  <td>
                    <h3 style="margin:0 0 8px 0; font-size:18px; font-weight:700; color:#ffffff;">{$bannerDarkTitle}</h3>
                    <p style="margin:0 0 18px 0; font-size:13px; color:#94a3b8; line-height:1.5;">{$bannerDarkText}</p>
                    <a href="{$profileUrl}" target="_blank" style="display:inline-block; background-color:#758D1C; color:#ffffff; padding:10px 22px; border-radius:30px; font-size:13px; font-weight:700; text-decoration:none;">Go to dashboard &rarr;</a>
                  </td>
                </tr>
              </table>
            </td>
          </tr>

          <!-- Footer & Socials -->
          <tr>
            <td style="padding:28px 36px; background-color:#f8fafc; border-top:1px solid #edf2f7; text-align:center; font-size:12px; color:#94a3b8; line-height:1.6;">
              <p style="margin:0 0 12px 0;">
                <a href="{$baseUrl}/index.php" style="color:#64748b; text-decoration:none; margin:0 8px; font-weight:600;">Home</a> &bull; 
                <a href="{$baseUrl}/booking.php" style="color:#64748b; text-decoration:none; margin:0 8px; font-weight:600;">Bookings</a> &bull; 
                <a href="{$baseUrl}/contact.php" style="color:#64748b; text-decoration:none; margin:0 8px; font-weight:600;">Contact Us</a>
              </p>
              <p style="margin:0 0 12px 0;">This email was sent to <strong style="color:#475569;">{$guestEmail}</strong> regarding your Oaks Residency reservation.</p>
              <div style="margin-bottom:12px;">
                <img src="{$logoUrl}" alt="Oaks Residency" style="height:24px; width:auto; opacity:0.7; display:inline-block;" />
              </div>
              <p style="margin:0; font-size:11px;">&copy; 2026 Oaks Residency. All rights reserved. | <a href="{$baseUrl}/contact.php" style="color:#758D1C; text-decoration:none;">Help center</a> &bull; <a href="{$baseUrl}/index.php" style="color:#758D1C; text-decoration:none;">Privacy policy</a></p>
            </td>
          </tr>

        </table>
        
      </td>
    </tr>
  </table>

</body>
</html>
HTML;
}

require_once __DIR__ . '/config.php';

/**
 * Logs email diagnostics to email_previews/mail_log.log for troubleshooting.
 */
function log_email_diagnostic(string $message): void
{
  try {
    $logDir = __DIR__ . '/email_previews';
    if (!is_dir($logDir)) {
      @mkdir($logDir, 0777, true);
    }
    $logFile = $logDir . '/mail_log.log';
    $entry = "[" . date('Y-m-d H:i:s') . "] " . $message . "\n" . str_repeat('-', 60) . "\n";
    @file_put_contents($logFile, $entry, FILE_APPEND);
  } catch (\Throwable $t) {
    // Ignore logging errors
  }
}

/**
 * Socket-based SMTP email sender with TLS/SSL authentication and diagnostic logging.
 * Supports Gmail (smtp.gmail.com:587 with App Password), cPanel/hosting SMTP, SendGrid, etc.
 */
function send_smtp_email(string $toEmail, string $toName, string $subject, string $htmlBody, string &$logOutput = '', string $roomType = 'Standard'): bool
{
  $smtpHost = defined('SMTP_HOST') ? SMTP_HOST : '';
  $smtpPort = defined('SMTP_PORT') ? (int) SMTP_PORT : 587;
  $smtpUser = defined('SMTP_USER') ? SMTP_USER : '';
  $smtpPass = defined('SMTP_PASS') ? SMTP_PASS : '';
  $smtpSecure = defined('SMTP_SECURE') ? strtolower(SMTP_SECURE) : 'tls';
  $fromEmail = defined('SMTP_FROM_EMAIL') ? SMTP_FROM_EMAIL : 'oaksresidency@gmail.com';
  $fromName = defined('SMTP_FROM_NAME') ? SMTP_FROM_NAME : 'Oaks Residency';

  if (empty($smtpHost) || empty($smtpUser)) {
    $logOutput = "SMTP settings not configured in config.php / .env (SMTP_HOST or SMTP_USER empty).";
    return false;
  }

  $log = [];
  $log[] = "Connecting to SMTP $smtpHost:$smtpPort (Secure: $smtpSecure)...";

  $timeout = 15;
  $context = stream_context_create([
    'ssl' => [
      'verify_peer' => false,
      'verify_peer_name' => false,
      'allow_self_signed' => true
    ]
  ]);

  if ($smtpSecure === 'ssl' || $smtpPort === 465) {
    $remote = "ssl://{$smtpHost}:{$smtpPort}";
  } else {
    $remote = "tcp://{$smtpHost}:{$smtpPort}";
  }

  $socket = @stream_socket_client($remote, $errno, $errstr, $timeout, STREAM_CLIENT_CONNECT, $context);
  if (!$socket) {
    $logOutput = "SMTP Connection Failed ($remote): [$errno] $errstr";
    log_email_diagnostic($logOutput);
    return false;
  }

  stream_set_timeout($socket, $timeout);

  $readResponse = function () use ($socket, &$log) {
    $response = '';
    while ($line = @fgets($socket, 515)) {
      $response .= $line;
      if (isset($line[3]) && $line[3] === ' ')
        break;
    }
    $log[] = "S: " . trim($response);
    return $response;
  };

  $sendCommand = function ($cmd, $expectedCodes) use ($socket, &$log, $readResponse) {
    $isSensitive = (strpos($cmd, 'AUTH') !== false || (strlen($cmd) > 30 && !strpos($cmd, 'MAIL') && !strpos($cmd, 'RCPT') && !strpos($cmd, 'EHLO')));
    $log[] = "C: " . ($isSensitive ? '[AUTHENTICATION DATA]' : trim($cmd));
    @fputs($socket, $cmd . "\r\n");
    $res = $readResponse();
    $code = (int) substr($res, 0, 3);
    if (!in_array($code, (array) $expectedCodes, true)) {
      throw new \Exception("SMTP Error for command [" . trim($cmd) . "]: Expected " . implode('/', (array) $expectedCodes) . ", Got: " . trim($res));
    }
    return $res;
  };

  try {
    $readResponse(); // Banner

    $hostName = gethostname() ?: 'localhost';
    $sendCommand("EHLO $hostName", 250);

    if (($smtpSecure === 'tls' || $smtpPort === 587) && strpos($remote, 'ssl://') === false) {
      $sendCommand("STARTTLS", 220);
      $cryptoMethod = STREAM_CRYPTO_METHOD_TLS_CLIENT;
      if (defined('STREAM_CRYPTO_METHOD_TLSv1_2_CLIENT')) {
        $cryptoMethod |= STREAM_CRYPTO_METHOD_TLSv1_2_CLIENT;
      }
      if (!@stream_socket_enable_crypto($socket, true, $cryptoMethod)) {
        throw new \Exception("STARTTLS Crypto Handshake Failed.");
      }
      $log[] = "TLS Handshake Successful.";
      $sendCommand("EHLO $hostName", 250);
    }

    if (!empty($smtpUser) && !empty($smtpPass)) {
      $sendCommand("AUTH LOGIN", 334);
      $sendCommand(base64_encode($smtpUser), 334);
      $sendCommand(base64_encode($smtpPass), 235);
    }

    $sendCommand("MAIL FROM: <$fromEmail>", 250);
    $sendCommand("RCPT TO: <$toEmail>", [250, 251]);
    $sendCommand("DATA", 354);

    // Build MIME payload with CID inline attachments for logo.png & room images
    $mimePayload = build_mime_email_payload($toEmail, $toName, $subject, $htmlBody, $fromEmail, $fromName, $roomType);
    $dataPayload = implode("\r\n", $mimePayload['headers']) . "\r\n\r\n" . $mimePayload['body'] . "\r\n.";
    $sendCommand($dataPayload, 250);
    $sendCommand("QUIT", 221);

    @fclose($socket);

    $logOutput = implode("\n", $log);
    log_email_diagnostic("SUCCESS Sending email to $toEmail:\n" . $logOutput);
    return true;
  } catch (\Throwable $e) {
    if (is_resource($socket))
      @fclose($socket);
    $log[] = "ERROR: " . $e->getMessage();
    $logOutput = implode("\n", $log);
    log_email_diagnostic("FAILED Sending email to $toEmail:\n" . $logOutput);
    return false;
  }
}

/**
 * Sends HTML email via SMTP if configured, or falls back to PHP mail().
 * Saves local HTML preview copy to email_previews/
 *
 * @param string $toEmail Recipient email address
 * @param string $toName Recipient name
 * @param string $subject Email subject
 * @param string $htmlBody HTML content
 * @param string $refNo Booking reference number for file naming
 * @param string $roomType Room type category for inline photo attachment
 * @return bool True if mail dispatched successfully
 */
function send_html_email(string $toEmail, string $toName, string $subject, string $htmlBody, string $refNo = '', string $roomType = 'Standard'): bool
{
  // Save preview file locally for inspection/testing (converting cid: references to local base64 data URIs)
  try {
    $previewDir = __DIR__ . '/email_previews';
    if (!is_dir($previewDir)) {
      @mkdir($previewDir, 0777, true);
    }
    $safeRef = preg_replace('/[^A-Za-z0-9_]/', '', $refNo ?: 'email_' . time());
    $previewFile = $previewDir . '/' . $safeRef . '_' . time() . '.html';

    $logoPath = __DIR__ . '/logo.png';
    $b64Logo = file_exists($logoPath) ? 'data:image/png;base64,' . base64_encode(file_get_contents($logoPath)) : '../logo.png';

    $roomInfo = get_room_thumbnail_file($roomType);
    $roomPath = $roomInfo['path'] ?? null;
    $b64Room = ($roomPath && file_exists($roomPath))
      ? 'data:' . $roomInfo['mime'] . ';base64,' . base64_encode(file_get_contents($roomPath))
      : '../images/Standard Room/Nano2.png';

    $previewHtml = str_replace(['cid:oaks_logo', 'cid:oaks_room'], [$b64Logo, $b64Room], $htmlBody);
    @file_put_contents($previewFile, $previewHtml);
  } catch (\Throwable $t) {
    // Ignore file save errors
  }

  if (empty($toEmail) || !filter_var($toEmail, FILTER_VALIDATE_EMAIL)) {
    log_email_diagnostic("ABORTED: Invalid recipient email address '$toEmail'.");
    return false;
  }

  // Attempt SMTP sending if SMTP credentials are provided in config.php / .env
  $smtpHost = defined('SMTP_HOST') ? SMTP_HOST : '';
  $smtpUser = defined('SMTP_USER') ? SMTP_USER : '';

  if (!empty($smtpHost) && !empty($smtpUser)) {
    $smtpLog = '';
    $sent = send_smtp_email($toEmail, $toName, $subject, $htmlBody, $smtpLog, $roomType);
    if ($sent) {
      return true;
    }
  } else {
    log_email_diagnostic("INFO: Live SMTP credentials not set in config.php / .env (SMTP_HOST/SMTP_USER). Falling back to PHP mail() & local HTML previews.");
  }

  // Fallback: standard PHP mail()
  $headers = [];
  $headers[] = 'MIME-Version: 1.0';
  $headers[] = 'Content-Type: text/html; charset=UTF-8';
  $headers[] = 'From: Oaks Residency <oaksresidency@gmail.com>';
  $headers[] = 'Reply-To: Oaks Residency <oaksresidency@gmail.com>';
  $headers[] = 'X-Mailer: PHP/' . phpversion();

  $headerStr = implode("\r\n", $headers);

  $mailResult = @mail($toEmail, $subject, $htmlBody, $headerStr);
  if (!$mailResult) {
    log_email_diagnostic("WARNING: PHP mail() returned false to recipient '$toEmail'. (Note: On local Windows localhost without a local MTA/SMTP server, PHP mail() returns false. Set SMTP_HOST & SMTP_USER in config.php or .env for live inbox delivery).");
  }
  return $mailResult;
}

/**
 * Dispatches Booking Confirmation Email for a given booking ID.
 *
 * @param PDO $pdo
 * @param int $bookingId
 * @return bool
 */
function send_booking_confirmation_email(PDO $pdo, int $bookingId): bool
{
  if ($bookingId <= 0)
    return false;

  try {
    $stmt = $pdo->prepare("
            SELECT b.*, u.mobile AS user_account_mobile 
            FROM bookings b 
            LEFT JOIN users u ON b.user_id = u.id 
            WHERE b.id = ?
        ");
    $stmt->execute([$bookingId]);
    $booking = $stmt->fetch(PDO::FETCH_ASSOC);

    if (!$booking || empty($booking['email'])) {
      return false;
    }

    $refNo = format_booking_ref($booking['id']);
    $booking['booking_reference'] = $booking['booking_reference'] ?? $refNo;
    $roomType = $booking['room_type'] ?? 'Standard';

    $subject = "Booking Confirmation & Invoice - " . $refNo . " | Oaks Residency";
    $htmlBody = build_booking_email_html($booking, 'confirmation');

    return send_html_email($booking['email'], $booking['name'], $subject, $htmlBody, $refNo, $roomType);
  } catch (\Throwable $e) {
    return false;
  }
}

/**
 * Dispatches Room Vacate / Checkout Summary Email for a given booking ID.
 *
 * @param PDO $pdo
 * @param int $bookingId
 * @return bool
 */
function send_room_vacate_email(PDO $pdo, int $bookingId): bool
{
  if ($bookingId <= 0)
    return false;

  try {
    $stmt = $pdo->prepare("
            SELECT b.*, u.mobile AS user_account_mobile 
            FROM bookings b 
            LEFT JOIN users u ON b.user_id = u.id 
            WHERE b.id = ?
        ");
    $stmt->execute([$bookingId]);
    $booking = $stmt->fetch(PDO::FETCH_ASSOC);

    if (!$booking || empty($booking['email'])) {
      return false;
    }

    $refNo = format_booking_ref($booking['id']);
    $booking['booking_reference'] = $booking['booking_reference'] ?? $refNo;
    $roomType = $booking['room_type'] ?? 'Standard';

    $subject = "Room Checkout & Stay Receipt - " . $refNo . " | Oaks Residency";
    $htmlBody = build_booking_email_html($booking, 'vacate');

    return send_html_email($booking['email'], $booking['name'], $subject, $htmlBody, $refNo . '_vacate', $roomType);
  } catch (\Throwable $e) {
    return false;
  }
}

/**
 * Constructs HTML email template for password reset requests.
 *
 * @param array $user User data array
 * @param string $resetUrl Full reset URL link
 * @return string Complete HTML document string
 */
function build_password_reset_email_html(array $user, string $resetUrl): string
{
  $baseUrl = get_email_base_url();
  $logoUrl = get_email_logo_url();
  $guestName = htmlspecialchars($user['name'] ?? 'Member');
  $guestEmail = htmlspecialchars($user['email'] ?? '');

  return <<<HTML
<!DOCTYPE html>
<html lang="en">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1.0">
  <title>Reset Your Password - Oaks Residency</title>
</head>
<body style="margin:0; padding:0; background-color:#f4f6f8; font-family:'Segoe UI', Tahoma, Geneva, Verdana, sans-serif; color:#2d3748; -webkit-font-smoothing:antialiased;">

  <table width="100%" border="0" cellspacing="0" cellpadding="0" style="background-color:#f4f6f8; padding:30px 10px;">
    <tr>
      <td align="center">
        
        <table width="100%" border="0" cellspacing="0" cellpadding="0" style="max-width:600px; background-color:#ffffff; border-radius:24px; box-shadow:0 15px 35px rgba(0,0,0,0.06); overflow:hidden;">
          
          <!-- Header Logo -->
          <tr>
            <td style="padding:28px 36px; border-bottom:1px solid #edf2f7; text-align:left;">
              <table width="100%" border="0" cellspacing="0" cellpadding="0">
                <tr>
                  <td align="left" style="vertical-align:middle;">
                    <img src="{$logoUrl}" alt="Oaks Residency Logo" style="height:64px; width:auto; max-width:180px; display:block;" />
                  </td>
                  <td align="right" style="vertical-align:middle; font-size:13px; font-weight:700; color:#758D1C; letter-spacing:1.5px; text-transform:uppercase;">
                    OAKS RESIDENCY
                  </td>
                </tr>
              </table>
            </td>
          </tr>

          <!-- Hero Body -->
          <tr>
            <td style="padding:36px 36px 20px 36px; text-align:left;">
              <h1 style="margin:0 0 10px 0; font-size:26px; font-weight:800; color:#101828; line-height:1.2;">Password Reset Request</h1>
              <p style="margin:0; font-size:15px; color:#667085; line-height:1.5;">Hi <strong>{$guestName}</strong>, we received a request to reset your password for your Oaks Residency account.</p>
            </td>
          </tr>

          <!-- Card Content -->
          <tr>
            <td style="padding:0 36px 24px 36px;">
              <table width="100%" border="0" cellspacing="0" cellpadding="0" style="background-color:#f8fafc; border-radius:20px; border:1px solid #e2e8f0; padding:24px;">
                <tr>
                  <td style="padding-bottom:16px;">
                    <p style="margin:0 0 16px 0; font-size:14px; color:#475569; line-height:1.6;">Click the button below to update your password. This reset link is secure and valid for <strong>1 hour</strong>.</p>
                    <a href="{$resetUrl}" target="_blank" style="display:block; width:100%; background-color:#758D1C; color:#ffffff; text-align:center; padding:14px 0; border-radius:12px; font-size:15px; font-weight:700; text-decoration:none; box-shadow:0 4px 12px rgba(117,141,28,0.25);">Reset My Password &rarr;</a>
                  </td>
                </tr>
                <tr>
                  <td style="padding-top:16px; border-top:1px dashed #cbd5e1; font-size:12px; color:#64748b; line-height:1.5;">
                    If the button above does not work, copy and paste the following link into your browser:<br>
                    <a href="{$resetUrl}" style="color:#758D1C; word-break:break-all;">{$resetUrl}</a>
                  </td>
                </tr>
              </table>
            </td>
          </tr>

          <!-- Security Note -->
          <tr>
            <td style="padding:0 36px 28px 36px;">
              <div style="background-color:#fef3c7; border-left:4px solid #b45309; padding:14px 18px; border-radius:10px; font-size:13px; color:#78350f;">
                <strong>Didn't request this?</strong> If you did not request a password reset, you can safely ignore this email. Your account password will remain unchanged.
              </div>
            </td>
          </tr>

          <!-- Footer -->
          <tr>
            <td style="padding:24px 36px; background-color:#f8fafc; border-top:1px solid #edf2f7; text-align:center; font-size:12px; color:#94a3b8; line-height:1.6;">
              <p style="margin:0 0 8px 0;">This email was sent to <strong style="color:#475569;">{$guestEmail}</strong>.</p>
              <p style="margin:0; font-size:11px;">&copy; 2026 Oaks Residency. All rights reserved.</p>
            </td>
          </tr>

        </table>
        
      </td>
    </tr>
  </table>

</body>
</html>
HTML;
}

/**
 * Dispatches Password Reset Email for a given user ID and token.
 *
 * @param PDO $pdo
 * @param int $userId
 * @param string $token
 * @return bool
 */
function send_password_reset_email(PDO $pdo, int $userId, string $token): bool
{
  if ($userId <= 0 || empty($token))
    return false;

  try {
    $stmt = $pdo->prepare("SELECT * FROM users WHERE id = ?");
    $stmt->execute([$userId]);
    $user = $stmt->fetch(PDO::FETCH_ASSOC);

    if (!$user || empty($user['email'])) {
      return false;
    }

    $baseUrl = get_email_base_url();
    $resetUrl = $baseUrl . '/reset_password.php?token=' . urlencode($token);

    $subject = "Password Reset Request | Oaks Residency";
    $htmlBody = build_password_reset_email_html($user, $resetUrl);

    return send_html_email($user['email'], $user['name'], $subject, $htmlBody, 'reset_' . $user['id']);
  } catch (\Throwable $e) {
    return false;
  }
}

/**
 * Constructs HTML email template for Account Creation / Welcome Email.
 *
 * @param array $user User record data array ('name', 'email', 'mobile', 'created_at', etc.)
 * @return string Complete HTML document string
 */
function build_welcome_email_html(array $user): string
{
  $baseUrl = get_email_base_url();
  $logoUrl = get_email_logo_url();
  $guestName = htmlspecialchars($user['name'] ?? 'Valued Guest');
  $guestEmail = htmlspecialchars($user['email'] ?? '');
  $guestMobile = htmlspecialchars($user['mobile'] ?? 'N/A');
  $createdDate = !empty($user['created_at']) ? date('M d, Y', strtotime($user['created_at'])) : date('M d, Y');

  $bookingUrl = $baseUrl . '/booking.php';
  $profileUrl = $baseUrl . '/profile.php';
  $contactUrl = $baseUrl . '/contact.php';

  return <<<HTML
<!DOCTYPE html>
<html lang="en">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1.0">
  <title>Welcome to Oaks Residency</title>
</head>
<body style="margin:0; padding:0; background-color:#f4f6f8; font-family:'Segoe UI', Tahoma, Geneva, Verdana, sans-serif; color:#2d3748; -webkit-font-smoothing:antialiased;">

  <!-- Outer Background Table -->
  <table width="100%" border="0" cellspacing="0" cellpadding="0" style="background-color:#f4f6f8; padding:30px 10px;">
    <tr>
      <td align="center">
        
        <!-- Main Container -->
        <table width="100%" border="0" cellspacing="0" cellpadding="0" style="max-width:600px; background-color:#ffffff; border-radius:24px; box-shadow:0 15px 35px rgba(0,0,0,0.06); overflow:hidden;">
          
          <!-- Header Brand Logo Bar -->
          <tr>
            <td style="padding:28px 36px; border-bottom:1px solid #edf2f7; text-align:left;">
              <table width="100%" border="0" cellspacing="0" cellpadding="0">
                <tr>
                  <td align="left" style="vertical-align:middle;">
                    <img src="{$logoUrl}" alt="Oaks Residency Logo" style="height:64px; width:auto; max-width:180px; display:block;" />
                  </td>
                  <td align="right" style="vertical-align:middle; font-size:13px; font-weight:700; color:#758D1C; letter-spacing:1.5px; text-transform:uppercase;">
                    OAKS RESIDENCY
                  </td>
                </tr>
              </table>
            </td>
          </tr>

          <!-- Hero Greeting Section -->
          <tr>
            <td style="padding:36px 36px 20px 36px; text-align:left;">
              <div style="display:inline-block; background-color:#ecfccb; color:#4d7c0f; font-size:12px; font-weight:700; padding:4px 12px; border-radius:20px; text-transform:uppercase; letter-spacing:0.8px; margin-bottom:12px;">
                🎉 Account Successfully Created
              </div>
              <h1 style="margin:0 0 10px 0; font-size:28px; font-weight:800; color:#101828; line-height:1.2;">Welcome to Oaks Residency!</h1>
              <p style="margin:0; font-size:15px; color:#667085; line-height:1.6;">
                Hi <strong>{$guestName}</strong>, thank you for creating your guest account with Oaks Residency. We are thrilled to welcome you to our family of distinguished guests.
              </p>
            </td>
          </tr>

          <!-- Membership & Account Details Summary Card -->
          <tr>
            <td style="padding:0 36px 24px 36px;">
              <table width="100%" border="0" cellspacing="0" cellpadding="0" style="background-color:#f8fafc; border-radius:20px; border:1px solid #e2e8f0; padding:24px;">
                <tr>
                  <td style="padding-bottom:16px; border-bottom:1px solid #e2e8f0;">
                    <table width="100%" border="0" cellspacing="0" cellpadding="0">
                      <tr>
                        <td align="left">
                          <h3 style="margin:0; font-size:17px; font-weight:700; color:#0f172a;">Account Details</h3>
                        </td>
                        <td align="right">
                          <span style="background-color:#dcfce7; color:#15803d; padding:4px 10px; border-radius:12px; font-size:11px; font-weight:700; text-transform:uppercase;">Active Member</span>
                        </td>
                      </tr>
                    </table>
                  </td>
                </tr>
              
                <!-- Details Rows -->
                <tr>
                  <td style="padding:16px 0 6px 0;">
                    <table width="100%" border="0" cellspacing="0" cellpadding="0" style="font-size:14px;">
                      <tr>
                        <td style="color:#64748b; padding:6px 0;">Full Name</td>
                        <td align="right" style="font-weight:700; color:#0f172a; padding:6px 0;">{$guestName}</td>
                      </tr>
                      <tr>
                        <td style="color:#64748b; padding:6px 0;">Login Email</td>
                        <td align="right" style="font-weight:600; color:#0f172a; padding:6px 0;">{$guestEmail}</td>
                      </tr>
                      <tr>
                        <td style="color:#64748b; padding:6px 0;">Mobile Number</td>
                        <td align="right" style="font-weight:600; color:#334155; padding:6px 0;">{$guestMobile}</td>
                      </tr>
                      <tr>
                        <td style="color:#64748b; padding:6px 0;">Member Since</td>
                        <td align="right" style="font-weight:600; color:#334155; padding:6px 0;">{$createdDate}</td>
                      </tr>
                    </table>
                  </td>
                </tr>

                <!-- Primary CTA Button inside card -->
                <tr>
                  <td style="padding-top:18px;">
                    <a href="{$bookingUrl}" target="_blank" style="display:block; width:100%; background-color:#758D1C; color:#ffffff; text-align:center; padding:14px 0; border-radius:12px; font-size:15px; font-weight:700; text-decoration:none; box-shadow:0 4px 14px rgba(117,141,28,0.25);">
                      Book Your Stay Now &rarr;
                    </a>
                  </td>
                </tr>
              </table>
            </td>
          </tr>

          <!-- Exclusive Member Benefits Section -->
          <tr>
            <td style="padding:0 36px 28px 36px;">
              <h3 style="margin:0 0 16px 0; font-size:17px; font-weight:700; color:#0f172a;">What You Can Do With Your Account</h3>
              
              <table width="100%" border="0" cellspacing="0" cellpadding="0">
                <!-- Benefit 1 -->
                <tr>
                  <td width="36" style="vertical-align:top; padding-bottom:14px;">
                    <div style="background-color:#f1f5f9; width:28px; height:28px; border-radius:8px; text-align:center; line-height:28px; font-size:15px;">🏨</div>
                  </td>
                  <td style="vertical-align:top; padding-left:10px; padding-bottom:14px;">
                    <strong style="color:#0f172a; font-size:14px; display:block; margin-bottom:2px;">Instant Online Reservations</strong>
                    <span style="color:#64748b; font-size:13px; line-height:1.5;">Check live room availability, select luxury suites, and book instantly with guaranteed confirmation.</span>
                  </td>
                </tr>

                <!-- Benefit 2 -->
                <tr>
                  <td width="36" style="vertical-align:top; padding-bottom:14px;">
                    <div style="background-color:#f1f5f9; width:28px; height:28px; border-radius:8px; text-align:center; line-height:28px; font-size:15px;">🧾</div>
                  </td>
                  <td style="vertical-align:top; padding-left:10px; padding-bottom:14px;">
                    <strong style="color:#0f172a; font-size:14px; display:block; margin-bottom:2px;">Invoices &amp; Stay History</strong>
                    <span style="color:#64748b; font-size:13px; line-height:1.5;">Access all your booking invoices, payment receipts, and stay summaries anytime in your portal.</span>
                  </td>
                </tr>

                <!-- Benefit 3 -->
                <tr>
                  <td width="36" style="vertical-align:top;">
                    <div style="background-color:#f1f5f9; width:28px; height:28px; border-radius:8px; text-align:center; line-height:28px; font-size:15px;">✨</div>
                  </td>
                  <td style="vertical-align:top; padding-left:10px;">
                    <strong style="color:#0f172a; font-size:14px; display:block; margin-bottom:2px;">Priority Concierge &amp; Direct Support</strong>
                    <span style="color:#64748b; font-size:13px; line-height:1.5;">Enjoy seamless assistance, custom amenities, and dedicated hospitality on every visit.</span>
                  </td>
                </tr>
              </table>
            </td>
          </tr>

          <!-- Dark Luxury Concierge Card -->
          <tr>
            <td style="padding:0 36px 32px 36px;">
              <table width="100%" border="0" cellspacing="0" cellpadding="0" style="background-color:#0f1219; border-radius:18px; padding:26px 24px; text-align:left; background-image:radial-gradient(circle at top right, rgba(117,141,28,0.22) 0%, transparent 65%);">
                <tr>
                  <td>
                    <h3 style="margin:0 0 6px 0; font-size:17px; font-weight:700; color:#ffffff;">Have Questions or Need Assistance?</h3>
                    <p style="margin:0 0 16px 0; font-size:13px; color:#94a3b8; line-height:1.5;">
                      Our 24/7 front desk team and concierge are always ready to assist you with room reservations, special requests, or travel inquiries.
                    </p>
                    <table width="100%" border="0" cellspacing="0" cellpadding="0" style="font-size:12px; color:#cbd5e1;">
                      <tr>
                        <td style="padding:3px 0;">📞 <strong>Phone:</strong> +91 9947534000</td>
                        <td align="right" style="padding:3px 0;">✉️ <strong>Email:</strong> oaksresidency@gmail.com</td>
                      </tr>
                      <tr>
                        <td colspan="2" style="padding-top:6px; color:#94a3b8; font-size:11px;">📍Near Bekal Fort & Beach, Kasargod, Kerala</td>
                      </tr>
                    </table>
                    <div style="margin-top:16px;">
                      <a href="{$profileUrl}" target="_blank" style="display:inline-block; background-color:#758D1C; color:#ffffff; padding:9px 20px; border-radius:30px; font-size:12px; font-weight:700; text-decoration:none;">Go to Guest Portal &rarr;</a>
                      <a href="{$contactUrl}" target="_blank" style="display:inline-block; background-color:rgba(255,255,255,0.1); color:#ffffff; padding:9px 20px; border-radius:30px; font-size:12px; font-weight:600; text-decoration:none; margin-left:8px;">Contact Support</a>
                    </div>
                  </td>
                </tr>
              </table>
            </td>
          </tr>

          <!-- Security Tip -->
          <tr>
            <td style="padding:0 36px 28px 36px;">
              <div style="background-color:#f1f5f9; border-left:4px solid #758D1C; padding:12px 16px; border-radius:10px; font-size:12px; color:#475569; line-height:1.5;">
                🔒 <strong>Account Security Tip:</strong> Always keep your password confidential. Oaks Residency representatives will never ask you for your account password.
              </div>
            </td>
          </tr>

          <!-- Footer & Socials -->
          <tr>
            <td style="padding:28px 36px; background-color:#f8fafc; border-top:1px solid #edf2f7; text-align:center; font-size:12px; color:#94a3b8; line-height:1.6;">
              <p style="margin:0 0 12px 0;">
                <a href="{$baseUrl}/index.php" style="color:#64748b; text-decoration:none; margin:0 8px; font-weight:600;">Home</a> &bull; 
                <a href="{$baseUrl}/booking.php" style="color:#64748b; text-decoration:none; margin:0 8px; font-weight:600;">Bookings</a> &bull; 
                <a href="{$baseUrl}/profile.php" style="color:#64748b; text-decoration:none; margin:0 8px; font-weight:600;">My Profile</a> &bull; 
                <a href="{$baseUrl}/contact.php" style="color:#64748b; text-decoration:none; margin:0 8px; font-weight:600;">Contact Us</a>
              </p>
              <p style="margin:0 0 12px 0;">This email was sent to <strong style="color:#475569;">{$guestEmail}</strong> because you registered for an Oaks Residency account.</p>
              <div style="margin-bottom:12px;">
                <img src="{$logoUrl}" alt="Oaks Residency" style="height:24px; width:auto; opacity:0.7; display:inline-block;" />
              </div>
              <p style="margin:0; font-size:11px;">&copy; 2026 Oaks Residency. All rights reserved. | Luxury Hotel &amp; Suites</p>
            </td>
          </tr>

        </table>
        
      </td>
    </tr>
  </table>

</body>
</html>
HTML;
}

/**
 * Dispatches Welcome / Account Creation Email for a given user ID.
 *
 * @param PDO $pdo
 * @param int $userId
 * @return bool
 */
function send_welcome_email(PDO $pdo, int $userId): bool
{
  if ($userId <= 0) {
    return false;
  }

  try {
    $stmt = $pdo->prepare("SELECT * FROM users WHERE id = ?");
    $stmt->execute([$userId]);
    $user = $stmt->fetch(PDO::FETCH_ASSOC);

    if (!$user || empty($user['email'])) {
      return false;
    }

    $subject = "Welcome to Oaks Residency, " . ($user['name'] ?: 'Valued Guest') . "! ✨";
    $htmlBody = build_welcome_email_html($user);

    return send_html_email($user['email'], $user['name'], $subject, $htmlBody, 'welcome_' . $user['id']);
  } catch (\Throwable $e) {
    log_email_diagnostic("ERROR in send_welcome_email: " . $e->getMessage());
    return false;
  }
}


