<?php
if (session_status() === PHP_SESSION_NONE)
  session_start();

// ── Per-page SEO / Schema defaults (pages can set these before including header) ──
$pageTitle = $pageTitle ?? 'Oaks Residency | Luxury Hotel Booking';
$pageDescription = $pageDescription ?? 'Experience unmatched elegance and world-class hospitality at Oaks Residency. Book luxury rooms — Standard, Executive Suite, Junior Suite & Premium Triple — in the heart of the city.';
$pageCanonical = $pageCanonical ?? 'https://www.oaksresidency.com/';
$pageSchema = $pageSchema ?? null; // JSON-LD array or null
$pageNoIndex = $pageNoIndex ?? false; // set true on admin/private pages
?>
<!DOCTYPE html>
<html lang="en">

<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1.0">

  <!-- ── Primary SEO Meta ── -->
  <title><?php echo htmlspecialchars($pageTitle); ?></title>
  <meta name="description" content="<?php echo htmlspecialchars($pageDescription); ?>">
  <link rel="canonical" href="<?php echo htmlspecialchars($pageCanonical); ?>">
  <meta name="robots" content="<?php echo $pageNoIndex ? 'noindex, nofollow' : 'index, follow'; ?>">

  <!-- ── Open Graph ── -->
  <meta property="og:type" content="website">
  <meta property="og:title" content="<?php echo htmlspecialchars($pageTitle); ?>">
  <meta property="og:description" content="<?php echo htmlspecialchars($pageDescription); ?>">
  <meta property="og:url" content="<?php echo htmlspecialchars($pageCanonical); ?>">
  <meta property="og:image" content="https://www.oaksresidency.com/logo.png">
  <meta property="og:site_name" content="Oaks Residency">

  <!-- ── Twitter Card ── -->
  <meta name="twitter:card" content="summary_large_image">
  <meta name="twitter:title" content="<?php echo htmlspecialchars($pageTitle); ?>">
  <meta name="twitter:description" content="<?php echo htmlspecialchars($pageDescription); ?>">
  <meta name="twitter:image" content="https://www.oaksresidency.com/logo.png">

  <!-- ── JSON-LD Structured Data ── -->
  <?php if (!empty($pageSchema)): ?>
    <script type="application/ld+json">
            <?php echo json_encode($pageSchema, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT); ?>
            </script>
  <?php endif; ?>

  <link rel="preconnect" href="https://fonts.googleapis.com">
  <link
    href="https://fonts.googleapis.com/css2?family=Cormorant+Garamond:ital,wght@0,300;0,400;0,600;1,300&family=Playfair+Display:ital,wght@0,300;0,400;0,600;1,300&family=Poppins:wght@300;400;500;600&display=swap"
    rel="stylesheet">
  <link rel="stylesheet" href="style.css">
  <style>
    .flip-card {
      opacity: 0;
      transform: perspective(1200px) rotateY(90deg) translateY(40px);
      transform-style: preserve-3d;
      transition: transform 0.9s ease, opacity 0.9s ease;
      will-change: transform, opacity;
    }

    .flip-card.visible,
    .flip-card.active {
      opacity: 1;
      transform: perspective(1200px) rotateY(0deg) translateY(0);
    }

    .preloader {
      position: fixed;
      inset: 0;
      display: flex;
      align-items: center;
      justify-content: center;
      flex-direction: column;
      padding: 2rem;
      background: #f0f1f4;
      color: #f8fafc;
      text-align: center;
      z-index: 9999;
      overflow: hidden;
      transition: opacity 0.5s ease, visibility 0.5s ease;
    }

    .preloader.hidden {
      opacity: 0;
      pointer-events: none;
      visibility: hidden;
    }

    .preloader::before {
      content: '';
      position: absolute;
      inset: 0;
      background: rgba(232, 232, 237, 0.938);
    }

    .preloader>* {
      position: relative;
      z-index: 1;
    }

    .preloader-logo,
    .hero-logo {
      max-width: 140px;
      width: 100%;
      display: block;
      margin: 0 auto 18px;
    }

    .loader-text {
      display: flex;
      flex-direction: column;
      align-items: center;
      gap: 1rem;
      margin-top: 1rem;
    }

    .loader-ring {
      width: 60px;
      height: 60px;
      border: 5.5px solid rgba(117, 141, 28, 0.18);
      border-top-color: #758D1C;
      border-radius: 50%;
      animation: spin 2.1s linear infinite;
      box-shadow: 0 0 45px rgba(248, 250, 252, 0.18);
    }

    @keyframes spin {
      100% {
        transform: rotate(360deg);
      }
    }

    @keyframes slide {
      0% {
        left: -40%;
      }

      100% {
        left: 100%;
      }
    }
  </style>
</head>

<body class="<?php echo htmlspecialchars($bodyClass ?? ''); ?>">

  <div class="preloader" id="preloader">
    <img src="logo.png" alt="Oaks Residency logo" class="preloader-logo">
    <div class="loader-text">
      <div class="loader-ring"></div>
    </div>
  </div>

  <header class="navbar" id="navbar">
    <div class="nav-container">
      <a href="index.php" class="logo-brand" aria-label="Oaks Homepage">
        <img src="images/ic4.png" alt="OAKS" class="navbar-logo-img">
      </a>
      <nav class="nav-links" id="navLinks">
        <?php if (basename($_SERVER['PHP_SELF']) !== 'index.php'): ?>
          <a href="index.php">Home</a>
        <?php endif; ?>
        <a href="index.php#about">About</a>
        <a href="index.php#rooms">Rooms</a>
        <a href="index.php#regera">Convention Centre</a>
        <a href="index.php#amenities">Facilities</a>
        <a href="contact.php">Contact</a>
        <?php if (isset($_SESSION['user'])): ?>
          <?php if ($_SESSION['user']['role'] === 'admin'): ?>
            <a href="admin_dashboard.php" class="nav-admin-link">⚙️ Admin Panel</a>
          <?php else: ?>
            <a href="profile.php" class="nav-user-badge" title="<?php echo htmlspecialchars($_SESSION['user']['name']); ?>">
              <span class="user-avatar-circle">
                <?php echo strtoupper(mb_substr($_SESSION['user']['name'], 0, 1)); ?>
              </span>
              <span class="user-name-text"><?php echo htmlspecialchars($_SESSION['user']['name']); ?></span>
            </a>
          <?php endif; ?>
          <a href="logout.php" class="nav-auth-link">Logout</a>
        <?php else: ?>
          <a href="login.php" class="nav-auth-link">Login</a>
          <a href="register.php" class="nav-auth-link">Register</a>
        <?php endif; ?>
        <a href="booking.php" class="nav-btn">Book Now</a>
      </nav>
      <div class="hamburger" id="hamburger" aria-label="Toggle navigation menu"><span></span><span></span><span></span>
      </div>
    </div>
  </header>
  <div class="nav-backdrop" id="navBackdrop"></div>