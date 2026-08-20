<?php
if (session_status() === PHP_SESSION_NONE)
  session_start();
require_once __DIR__ . '/db.php';

try {
  $stmt = $pdo->query("SELECT room_name, price_single, price_double, price_triple, max_adults, max_children FROM rooms");
  $dbRooms = [];
  while ($row = $stmt->fetch(PDO::FETCH_ASSOC)) {
    $dbRooms[$row['room_name']] = [
      'price' => (float) ($row['price_single'] ?? $row['price_double'] ?? $row['price_triple'] ?? 0),
      'max_adults' => (int) ($row['max_adults'] ?? 2),
      'max_children' => (int) ($row['max_children'] ?? 1),
    ];
  }
} catch (PDOException $e) {
  $dbRooms = [
    'Standard' => ['price' => 2500.00, 'max_adults' => 2, 'max_children' => 1],
    'Junior Suite' => ['price' => 2800.00, 'max_adults' => 2, 'max_children' => 1],
    'Premium Triple' => ['price' => 3000.00, 'max_adults' => 3, 'max_children' => 0],
    'Executive Suite' => ['price' => 3500.00, 'max_adults' => 2, 'max_children' => 1],
  ];
}
?>
<?php
$pageTitle = 'Oaks Residency – A Family-Friendly Hotel in the Heart of Kasaragod';
$pageDescription = 'Stay at Oaks Residency, a comfortable hotel in Kasaragod near Bekal Fort. Spacious rooms, parking, family stays, meeting hall, and easy access to local attractions.';
$pageCanonical = 'https://www.oaksresidency.com/';
$pageSchema = [
  '@context' => 'https://schema.org',
  '@graph' => [
    [
      '@type' => 'Hotel',
      '@id' => 'https://www.oaksresidency.com/#hotel',
      'name' => 'Oaks Residency',
      'description' => 'A sanctuary of comfort offering luxury accommodation with Standard, Executive Suite, Junior Suite and Premium Triple rooms.',
      'url' => 'https://www.oaksresidency.com/',
      'telephone' => '+91 99475 34000',
      'email' => 'oaksresidency@gmail.com',
      'logo' => 'https://www.oaksresidency.com/logo.png',
      'image' => 'https://www.oaksresidency.com/logo.png',
      'priceRange' => '₹₹₹',
      'starRating' => ['@type' => 'Rating', 'ratingValue' => '5'],
      'aggregateRating' => [
        '@type' => 'AggregateRating',
        'ratingValue' => '5.0',
        'reviewCount' => '6',
        'bestRating' => '5',
      ],
      'hasMap' => 'https://www.oaksresidency.com/#location',
      'potentialAction' => [
        '@type' => 'ReserveAction',
        'target' => 'https://www.oaksresidency.com/booking.php',
        'name' => 'Book a Room',
      ],
    ],
    [
      '@type' => 'WebSite',
      '@id' => 'https://www.oaksresidency.com/#website',
      'url' => 'https://www.oaksresidency.com/',
      'name' => 'Oaks Residency',
      'description' => 'Official website of Oaks Residency luxury hotel.',
      'potentialAction' => [
        '@type' => 'SearchAction',
        'target' => [
          '@type' => 'EntryPoint',
          'urlTemplate' => 'https://www.oaksresidency.com/booking.php?q={search_term_string}',
        ],
        'query-input' => 'required name=search_term_string',
      ],
    ],
  ],
];
include __DIR__ . '/inc/header.php';
?>

<section class="hero" id="home">
  <video class="hero-video" id="heroVideo" autoplay loop playsinline muted preload="auto">
    <source src="video/BG video Header.mp4" type="video/mp4">
  </video>
  <audio id="bgAmbientAudio" loop preload="auto">
    <source src="Audio/freesound_community-birds-at-the-seaside-25013.mp3" type="audio/mpeg">
  </audio>
  <div class="hero-overlay"></div>

  <button id="soundToggleBtn" class="sound-toggle-btn playing" aria-label="Toggle Background Music"
    title="Play or Pause Background Music">
    <span class="sound-wave-bars">
      <span class="bar bar-1"></span>
      <span class="bar bar-2"></span>
      <span class="bar bar-3"></span>
      <span class="bar bar-4"></span>
    </span>
    <span id="soundIcon" class="sound-icon">🔊</span>
    <span id="soundText" class="sound-text">Sound On</span>
  </button>

  <div class="hero-content">
    <img src="logo.png" alt="Oaks Residency logo" class="hero-logo">
    <p class="hero-sub reveal">WELCOME</p>
    <h1 class="hero-title">
      <span class="reveal-line">Oaks Residency Kasargod | Comfortable Stays Near Bekal Fort</span>
    </h1>
    <a href="booking.php#bookingSection" class="btn-primary reveal delay-3">BOOK YOUR STAY</a>
  </div>
  <div class="scroll-indicator">
    <span></span>
    <p>Scroll</p>
  </div>
</section>

<!-- About Section -->
<section class="about" id="about">
  <div class="container about-grid">
    <div class="about-img reveal-left">
      <img src="images/002.jpeg" alt="Oaks Residency Kasargod Hotel Building" loading="lazy">
    </div>
    <div class="about-text reveal-right">
      <h2>We’ve been expecting you! </h2>
      <p>We know what it means to come from a long and tiring trip and to seek a warm, genuine
        welcome accompanied by the option to have quiet and comfortable dining, free wifi to catch up
        with loved ones, the option for quiet and comfortable in-room dining, and a comfortable,
        premium room to truly relax in.
        If you enjoy being pampered with luxury, you have come to the right place. Families love our
        family-friendly rooms and amenities, frequent travelers appreciate our free on-site parking and
        reliable comforts, and business people trust us for a seamless, connected stay with a well
        equipped meeting room and a spacious convention center and meeting hall on hand for events,
        parties, and business gatherings alike.
        We’ve been grateful enough to be hosts for several important personalities. Our appeal to such
        a wide range of clientele might have to do with our attention to detail, our keenness on keeping
        luxuriousness consistent throughout our property, and our unbeatable location.
        Being situated right between the infamous Bekal fort and Bekal beach, in Kasargod
        neighborhood, you wont find a better hotel than ours.
        Come on in! We’re here to make you feel at home and to introduce you to luxury.</p>
      <div class="about-stats">
        <div class="stat-card">
          <div class="stat-number-wrap">
            <span class="counter stat-number" data-target="9">9</span><span class="stat-suffix">+</span>
          </div>
          <div class="stat-label">Rooms & Suites</div>
          <div class="stat-sub">Luxury Living</div>
        </div>

        <div class="stat-card">
          <div class="stat-number-wrap">
            <span class="counter stat-number" data-target="4800">4,800</span><span class="stat-suffix">+</span>
          </div>
          <div class="stat-label">Happy Guests</div>
          <div class="stat-sub">Trusted Stays</div>
        </div>

        <div class="stat-card">
          <div class="stat-number-wrap">
            <span class="counter stat-number" data-target="98">98</span><span class="stat-suffix">%</span>
          </div>
          <div class="stat-label">Satisfaction</div>
          <div class="stat-sub">5-Star Rated</div>
        </div>
      </div>
    </div>
  </div>
</section>

<!-- Rooms Section -->
<section class="rooms" id="rooms">
  <div class="container">
    <p class="section-tag center reveal">Accommodations</p>
    <h2 class="section-title center reveal">Our Signature Rooms</h2>
    <div class="room-grid">
      <!-- Room cards -->
      <div class="room-card reveal-up flip-card">
        <div class="room-img"><img src="images/Standard Room/Nano2.png" alt="Standard Room"></div>
        <div class="room-info">
          <h3>Standard</h3>
          <p>Compact yet complete 130 sq. ft. of ergonomic design with a queen-size bed for a restful stay.</p>
          <div class="room-footer"><span class="price">From
              ₹<?php echo htmlspecialchars(number_format($dbRooms['Standard']['price'] ?? 2500)); ?> /
              night</span><a href="booking.php#bookingSection" class="btn-outline">Book</a></div>
        </div>
      </div>
      <div class="room-card reveal-up delay-1 flip-card">
        <div class="room-img"><img src="images/Premium Triple Suite/PT4.png" alt="Premium Triple Room"></div>
        <div class="room-info">
          <h3>Premium Triple</h3>
          <p>Perfect for groups, this 170 sq. ft. room with three beds gives you space to stay together without
            sacrificing comfort.</p>
          <div class="room-footer"><span
              class="price">₹<?php echo htmlspecialchars(number_format($dbRooms['Premium Triple']['price'] ?? 3000)); ?>
              / night</span><a href="booking.php#bookingSection" class="btn-outline">Book</a></div>
        </div>
      </div>
      <div class="room-card reveal-up delay-2 flip-card">
        <div class="room-img"><img src="images/Executive/ES3.png" alt="Executive Suite"></div>
        <div class="room-info">
          <h3>Executive Suite</h3>
          <p>Enjoy 200 sq. ft. of well-designed space, complete with a refrigerator, toiletries, and laundry
            facilities for extra convenience. </p>
          <div class="room-footer"><span class="price">From
              ₹<?php echo htmlspecialchars(number_format($dbRooms['Executive Suite']['price'] ?? 3500)); ?> /
              night</span><a href="booking.php#bookingSection" class="btn-outline">Book</a></div>
        </div>
      </div>
      <div class="room-card reveal-up delay-3 flip-card">
        <div class="room-img"><img src="images/Grand/GS4.png" alt="Junior Suite"></div>
        <div class="room-info">
          <h3>Junior Suite</h3>
          <p>Experience the ultimate stay in our 230 sq. ft, Junior Suite, complete with modern comforts like
            laundry facilities, a refrigerator, and curator toiletries.</p>
          <div class="room-footer"><span class="price">From
              ₹<?php echo htmlspecialchars(number_format($dbRooms['Junior Suite']['price'] ?? 2800)); ?> /
              night</span><a href="booking.php#bookingSection" class="btn-outline">Book</a></div>
        </div>
      </div>
    </div>
  </div>
</section>

<!-- Amenities Section -->
<!-- Facilities Section -->
<section class="amenities" id="amenities">
  <div class="container">
    <p class="section-tag center reveal">What We Offer</p>
    <h2 class="section-title center reveal">Facilities</h2>
    <div class="amenity-grid">
      <div class="amenity-card reveal-up flip-card">
        <div class="icon">
          <svg viewBox="0 0 64 64" fill="none" xmlns="http://www.w3.org/2000/svg" class="bed-icon bed-standard"
            aria-label="Standard Room Bed">
            <path d="M12 16C12 13.7909 13.7909 12 16 12H48C50.2091 12 52 13.7909 52 16V40H12V16Z" stroke="currentColor"
              stroke-width="2.5" stroke-linecap="round" stroke-linejoin="round" />
            <path d="M12 24H52" stroke="currentColor" stroke-width="1.5" stroke-dasharray="3 3" />
            <rect x="18" y="18" width="28" height="10" rx="3" fill="currentColor" fill-opacity="0.15"
              stroke="currentColor" stroke-width="2" />
            <rect x="10" y="32" width="44" height="18" rx="4" stroke="currentColor" stroke-width="2.5" />
            <path d="M10 40H54" stroke="currentColor" stroke-width="2" stroke-linecap="round" />
            <path d="M14 50V56M50 50V56" stroke="currentColor" stroke-width="2.5" stroke-linecap="round" />
          </svg>
        </div>
        <h3>Standard</h3>
        <p>AC room, 130 sqft, Tea maker, Toiletries, Hairdryer, Laundry Service</p>
      </div>
      <div class="amenity-card reveal-up delay-1 flip-card">
        <div class="icon">
          <svg viewBox="0 0 64 64" fill="none" xmlns="http://www.w3.org/2000/svg" class="bed-icon bed-triple"
            aria-label="Premium Triple Room Beds">
            <rect x="4" y="18" width="16" height="28" rx="3" stroke="currentColor" stroke-width="2" />
            <rect x="6" y="22" width="12" height="6" rx="1.5" fill="currentColor" fill-opacity="0.2"
              stroke="currentColor" stroke-width="1.2" />
            <path d="M4 32H20" stroke="currentColor" stroke-width="1.5" />
            <path d="M6 46V52M18 46V52" stroke="currentColor" stroke-width="2" stroke-linecap="round" />

            <rect x="24" y="18" width="16" height="28" rx="3" stroke="currentColor" stroke-width="2" />
            <rect x="26" y="22" width="12" height="6" rx="1.5" fill="currentColor" fill-opacity="0.2"
              stroke="currentColor" stroke-width="1.2" />
            <path d="M24 32H40" stroke="currentColor" stroke-width="1.5" />
            <path d="M26 46V52M38 46V52" stroke="currentColor" stroke-width="2" stroke-linecap="round" />

            <rect x="44" y="18" width="16" height="28" rx="3" stroke="currentColor" stroke-width="2" />
            <rect x="46" y="22" width="12" height="6" rx="1.5" fill="currentColor" fill-opacity="0.2"
              stroke="currentColor" stroke-width="1.2" />
            <path d="M44 32H60" stroke="currentColor" stroke-width="1.5" />
            <path d="M46 46V52M58 46V52" stroke="currentColor" stroke-width="2" stroke-linecap="round" />
          </svg>
        </div>
        <h3>Premium Triple</h3>
        <p>AC room, 170 sqft, Tea maker, Toiletries, Hairdryer, Laundry Service</p>
      </div>
      <div class="amenity-card reveal-up delay-2 flip-card">
        <div class="icon">
          <svg viewBox="0 0 64 64" fill="none" xmlns="http://www.w3.org/2000/svg" class="bed-icon bed-executive"
            aria-label="Executive Suite Bed">
            <path d="M10 12C10 10.3431 11.3431 9 13 9H51C52.6569 9 54 10.3431 54 12V36H10V12Z" stroke="currentColor"
              stroke-width="2.5" stroke-linejoin="round" />
            <path d="M10 20H54M24 9V36M40 9V36" stroke="currentColor" stroke-width="1.2" stroke-dasharray="2 2" />
            <rect x="14" y="22" width="15" height="9" rx="2.5" fill="currentColor" fill-opacity="0.2"
              stroke="currentColor" stroke-width="1.8" />
            <rect x="35" y="22" width="15" height="9" rx="2.5" fill="currentColor" fill-opacity="0.2"
              stroke="currentColor" stroke-width="1.8" />
            <rect x="8" y="34" width="48" height="18" rx="3.5" stroke="currentColor" stroke-width="2.5" />
            <path d="M8 42H56" stroke="currentColor" stroke-width="2" />
            <path d="M12 52V57M52 52V57" stroke="currentColor" stroke-width="2.5" stroke-linecap="round" />
            <path d="M4 22H10M54 22H60" stroke="currentColor" stroke-width="2" stroke-linecap="round" />
            <circle cx="4" cy="22" r="1.5" fill="currentColor" />
            <circle cx="60" cy="22" r="1.5" fill="currentColor" />
          </svg>
        </div>
        <h3>Executive Suite</h3>
        <p>AC room, 200 sqft, Tea maker, Refrigerator, Toiletries, Hairdryer, Laundry Service</p>
      </div>
      <div class="amenity-card reveal-up delay-3 flip-card">
        <div class="icon">
          <svg viewBox="0 0 64 64" fill="none" xmlns="http://www.w3.org/2000/svg" class="bed-icon bed-grand"
            aria-label="Grand Suite Bed">
            <path d="M26 9L28.5 13.5L32 8L35.5 13.5L38 9L36.5 15H27.5L26 9Z" fill="currentColor" stroke="currentColor"
              stroke-width="1" stroke-linejoin="round" />
            <path d="M10 20C10 16.6863 12.6863 14 16 14H48C51.3137 14 54 16.6863 54 20V36H10V20Z" stroke="currentColor"
              stroke-width="2.5" stroke-linejoin="round" />
            <path d="M18 14V36M46 14V36" stroke="currentColor" stroke-width="1.5" stroke-dasharray="2 2" />
            <rect x="14" y="23" width="15" height="9" rx="3" fill="currentColor" fill-opacity="0.25"
              stroke="currentColor" stroke-width="1.8" />
            <rect x="35" y="23" width="15" height="9" rx="3" fill="currentColor" fill-opacity="0.25"
              stroke="currentColor" stroke-width="1.8" />
            <rect x="8" y="34" width="48" height="18" rx="4" stroke="currentColor" stroke-width="2.5" />
            <path d="M8 43C20 45 44 45 56 43" stroke="currentColor" stroke-width="2" stroke-linecap="round" />
            <path d="M12 52V57M52 52V57" stroke="currentColor" stroke-width="2.5" stroke-linecap="round" />
          </svg>
        </div>
        <h3>Grand Suite</h3>
        <p>AC room, 230 sqft, Tea maker, Refrigerator, Toiletries, Hairdryer, Laundry Service</p>
      </div>
    </div>

    <div class="restaurant-facility-card reveal-up delay-1 flip-card">
      <div class="icon">🍽️</div>
      <div class="restaurant-facility-info">
        <h3 style="color: #eed91fff;">In-Building Restaurant</h3>
        <p>Restaurant is available in the building, so all types of cuisines are available for our guests.</p>
      </div>
    </div>
  </div>
</section>

<!-- The REGERA Convention Centre Section -->
<section class="regera-section" id="regera">
  <div class="container">
    <div class="regera-card reveal-up">
      <p class="section-tag center reveal" style="color: var(--gold); margin-bottom: 8px;">EXCLUSIVE EVENT VENUE</p>
      <h2 class="regera-title">The REGERA Convention Centre</h2>
      <p class="regera-desc">
        A fully air-conditioned convention hall with seating for up to 100 guests, perfect for
        parties, meetings, and all your special events.
      </p>
      <div class="regera-features">
        <div class="regera-feature-item">
          <span class="icon">❄️</span>
          <span>Fully Air-Conditioned</span>
        </div>
        <div class="regera-feature-item">
          <span class="icon">👥</span>
          <span>Seating up to 100 Guests</span>
        </div>
        <div class="regera-feature-item">
          <span class="icon">🎉</span>
          <span>Parties & Celebrations</span>
        </div>
        <div class="regera-feature-item">
          <span class="icon">💼</span>
          <span>Meetings & Special Events</span>
        </div>
      </div>
      <div class="regera-action">
        <a href="contact.php" class="btn-primary">CONTACT NOW</a>
      </div>
    </div>
  </div>
</section>

<section class="parallax-cta">
  <div class="parallax-bg" id="parallaxBg"></div>
  <div class="parallax-overlay"></div>
  <div class="parallax-content reveal">
    <h2>Unwind. Reconnect. Indulge.</h2>
    <p>Your dream getaway starts at Oaks Residency.</p>
    <a href="booking.php#bookingSection" class="btn-primary">Plan Your Escape</a>
  </div>
</section>

<section class="testimonials" id="testimonials">
  <div class="container">
    <div class="reviews-header-block reveal">
      <p class="section-tag center">Verified Guest Experiences</p>
      <h2 class="section-title center">What Our Guests Say</h2>
      <div class="google-badge-container">
        <div class="google-badge">
          <svg class="google-icon" viewBox="0 0 24 24" width="26" height="26">
            <path fill="#4285F4"
              d="M22.56 12.25c0-.78-.07-1.53-.2-2.25H12v4.26h5.92c-.26 1.37-1.04 2.53-2.21 3.31v2.77h3.57c2.08-1.92 3.28-4.74 3.28-8.09z" />
            <path fill="#34A853"
              d="M12 23c2.97 0 5.46-.98 7.28-2.66l-3.57-2.77c-.98.66-2.23 1.06-3.71 1.06-2.86 0-5.29-1.93-6.16-4.53H2.18v2.84C3.99 20.53 7.7 23 12 23z" />
            <path fill="#FBBC05"
              d="M5.84 14.09c-.22-.66-.35-1.36-.35-2.09s.13-1.43.35-2.09V7.06H2.18C1.43 8.55 1 10.22 1 12s.43 3.45 1.18 4.94l2.85-2.22.81-.63z" />
            <path fill="#EA4335"
              d="M12 5.38c1.62 0 3.06.56 4.21 1.64l3.15-3.15C17.45 2.09 14.97 1 12 1 7.7 1 3.99 3.47 2.18 7.06l3.66 2.84c.87-2.6 3.3-4.52 6.16-4.52z" />
          </svg>
          <div class="google-rating-info">
            <div class="rating-score">
              <span class="score-num">5.0</span>
              <div class="stars-gold">★★★★★</div>
            </div>
            <span class="rating-label">Verified Google Reviews</span>
          </div>
        </div>
      </div>
    </div>

    <div class="testimonial-grid" style="scrollbar-width: none; -ms-overflow-style: none;">

      <!-- Review 1 -->
      <div class="testimonial-card reveal-up flip-card">
        <div>
          <div class="testimonial-card-header">
            <div class="reviewer-profile">
              <div class="avatar-circle gradient-1">AC</div>
              <div class="reviewer-meta">
                <h4>Aneesh Chandran</h4>
                <span class="review-time">7 months ago</span>
              </div>
            </div>
            <span class="g-verified-pill" title="Verified Google Review">
              <svg viewBox="0 0 24 24" width="13" height="13">
                <path fill="#4285F4"
                  d="M22.56 12.25c0-.78-.07-1.53-.2-2.25H12v4.26h5.92c-.26 1.37-1.04 2.53-2.21 3.31v2.77h3.57c2.08-1.92 3.28-4.74 3.28-8.09z" />
                <path fill="#34A853"
                  d="M12 23c2.97 0 5.46-.98 7.28-2.66l-3.57-2.77c-.98.66-2.23 1.06-3.71 1.06-2.86 0-5.29-1.93-6.16-4.53H2.18v2.84C3.99 20.53 7.7 23 12 23z" />
                <path fill="#FBBC05"
                  d="M5.84 14.09c-.22-.66-.35-1.36-.35-2.09s.13-1.43.35-2.09V7.06H2.18C1.43 8.55 1 10.22 1 12s.43 3.45 1.18 4.94l2.85-2.22.81-.63z" />
                <path fill="#EA4335"
                  d="M12 5.38c1.62 0 3.06.56 4.21 1.64l3.15-3.15C17.45 2.09 14.97 1 12 1 7.7 1 3.99 3.47 2.18 7.06l3.66 2.84c.87-2.6 3.3-4.52 6.16-4.52z" />
              </svg>
              Google
            </span>
          </div>
          <div class="card-stars">★★★★★</div>
          <p class="review-text">"Stayed in Oaks residency for a day in Premium room. Rooms were spacious enough and
            very clean. Location is highlight and its walkable distance from Bekkal fort. Staff is very courteous and
            welcomes with a smiling face. They suggested nearby places and better timings to visit. Overall absolutely
            value for money and comfortable stay."</p>
        </div>
        <a href="https://maps.app.goo.gl/wHi8mMyF9kHiZYoh7" target="_blank" rel="noopener noreferrer"
          class="google-review-link">
          Read on Google ↗
        </a>
      </div>

      <!-- Review 3 -->
      <div class="testimonial-card reveal-up delay-2 flip-card">
        <div>
          <div class="testimonial-card-header">
            <div class="reviewer-profile">
              <div class="avatar-circle gradient-3">FY</div>
              <div class="reviewer-meta">
                <h4>Faizal Yousuf</h4>
                <span class="review-time">3 months ago</span>
              </div>
            </div>
            <span class="g-verified-pill" title="Verified Google Review">
              <svg viewBox="0 0 24 24" width="13" height="13">
                <path fill="#4285F4"
                  d="M22.56 12.25c0-.78-.07-1.53-.2-2.25H12v4.26h5.92c-.26 1.37-1.04 2.53-2.21 3.31v2.77h3.57c2.08-1.92 3.28-4.74 3.28-8.09z" />
                <path fill="#34A853"
                  d="M12 23c2.97 0 5.46-.98 7.28-2.66l-3.57-2.77c-.98.66-2.23 1.06-3.71 1.06-2.86 0-5.29-1.93-6.16-4.53H2.18v2.84C3.99 20.53 7.7 23 12 23z" />
                <path fill="#FBBC05"
                  d="M5.84 14.09c-.22-.66-.35-1.36-.35-2.09s.13-1.43.35-2.09V7.06H2.18C1.43 8.55 1 10.22 1 12s.43 3.45 1.18 4.94l2.85-2.22.81-.63z" />
                <path fill="#EA4335"
                  d="M12 5.38c1.62 0 3.06.56 4.21 1.64l3.15-3.15C17.45 2.09 14.97 1 12 1 7.7 1 3.99 3.47 2.18 7.06l3.66 2.84c.87-2.6 3.3-4.52 6.16-4.52z" />
              </svg>
              Google
            </span>
          </div>
          <div class="card-stars">★★★★★</div>
          <p class="review-text">"The room was very neat and very affordable. For the first time even the washrooms were
            neat plus they got good parking also."</p>
        </div>
        <a href="https://maps.app.goo.gl/Bh74eZaKucjymu1B9" target="_blank" rel="noopener noreferrer"
          class="google-review-link">
          Read on Google ↗
        </a>
      </div>

      <!-- Review 4 -->
      <div class="testimonial-card reveal-up delay-3 flip-card">
        <div>
          <div class="testimonial-card-header">
            <div class="reviewer-profile">
              <div class="avatar-circle gradient-4">SS</div>
              <div class="reviewer-meta">
                <h4>Sujith Suji</h4>
                <span class="review-time">3 months ago</span>
              </div>
            </div>
            <span class="g-verified-pill" title="Verified Google Review">
              <svg viewBox="0 0 24 24" width="13" height="13">
                <path fill="#4285F4"
                  d="M22.56 12.25c0-.78-.07-1.53-.2-2.25H12v4.26h5.92c-.26 1.37-1.04 2.53-2.21 3.31v2.77h3.57c2.08-1.92 3.28-4.74 3.28-8.09z" />
                <path fill="#34A853"
                  d="M12 23c2.97 0 5.46-.98 7.28-2.66l-3.57-2.77c-.98.66-2.23 1.06-3.71 1.06-2.86 0-5.29-1.93-6.16-4.53H2.18v2.84C3.99 20.53 7.7 23 12 23z" />
                <path fill="#FBBC05"
                  d="M5.84 14.09c-.22-.66-.35-1.36-.35-2.09s.13-1.43.35-2.09V7.06H2.18C1.43 8.55 1 10.22 1 12s.43 3.45 1.18 4.94l2.85-2.22.81-.63z" />
                <path fill="#EA4335"
                  d="M12 5.38c1.62 0 3.06.56 4.21 1.64l3.15-3.15C17.45 2.09 14.97 1 12 1 7.7 1 3.99 3.47 2.18 7.06l3.66 2.84c.87-2.6 3.3-4.52 6.16-4.52z" />
              </svg>
              Google
            </span>
          </div>
          <div class="card-stars">★★★★★</div>
          <p class="review-text">"This is my first time going to Kasaragod with my family. I was very happy to see Bekal
            Fort and the beach. I also got to go to the boat house. The charges here are cheaper than in Alappuzha. And
            the service is also good. Thank you very much Team Oaks especially Abhijith."</p>
        </div>
        <a href="https://maps.app.goo.gl/HvrBRXZ19kwK82GZ7" target="_blank" rel="noopener noreferrer"
          class="google-review-link">
          Read on Google ↗
        </a>
      </div>

      <!-- Review 5 -->
      <div class="testimonial-card reveal-up delay-4 flip-card">
        <div>
          <div class="testimonial-card-header">
            <div class="reviewer-profile">
              <div class="avatar-circle gradient-5">SL</div>
              <div class="reviewer-meta">
                <h4>Syam Lal</h4>
                <span class="review-time">3 months ago</span>
              </div>
            </div>
            <span class="g-verified-pill" title="Verified Google Review">
              <svg viewBox="0 0 24 24" width="13" height="13">
                <path fill="#4285F4"
                  d="M22.56 12.25c0-.78-.07-1.53-.2-2.25H12v4.26h5.92c-.26 1.37-1.04 2.53-2.21 3.31v2.77h3.57c2.08-1.92 3.28-4.74 3.28-8.09z" />
                <path fill="#34A853"
                  d="M12 23c2.97 0 5.46-.98 7.28-2.66l-3.57-2.77c-.98.66-2.23 1.06-3.71 1.06-2.86 0-5.29-1.93-6.16-4.53H2.18v2.84C3.99 20.53 7.7 23 12 23z" />
                <path fill="#FBBC05"
                  d="M5.84 14.09c-.22-.66-.35-1.36-.35-2.09s.13-1.43.35-2.09V7.06H2.18C1.43 8.55 1 10.22 1 12s.43 3.45 1.18 4.94l2.85-2.22.81-.63z" />
                <path fill="#EA4335"
                  d="M12 5.38c1.62 0 3.06.56 4.21 1.64l3.15-3.15C17.45 2.09 14.97 1 12 1 7.7 1 3.99 3.47 2.18 7.06l3.66 2.84c.87-2.6 3.3-4.52 6.16-4.52z" />
              </svg>
              Google
            </span>
          </div>
          <div class="card-stars">★★★★★</div>
          <p class="review-text">"Clean and neat rooms. The staff were attentive, friendly, and went out of their way to
            ensure we were comfortable—nothing was too much trouble. Thanks!"</p>
        </div>
        <a href="https://maps.app.goo.gl/JcNdfEQyM9ChgZPj8" target="_blank" rel="noopener noreferrer"
          class="google-review-link">
          Read on Google ↗
        </a>
      </div>

      <!-- Review 6 -->
      <div class="testimonial-card reveal-up delay-5 flip-card">
        <div>
          <div class="testimonial-card-header">
            <div class="reviewer-profile">
              <div class="avatar-circle gradient-6">CM</div>
              <div class="reviewer-meta">
                <h4>Chandra Mohan</h4>
                <span class="review-time">5 months ago</span>
              </div>
            </div>
            <span class="g-verified-pill" title="Verified Google Review">
              <svg viewBox="0 0 24 24" width="13" height="13">
                <path fill="#4285F4"
                  d="M22.56 12.25c0-.78-.07-1.53-.2-2.25H12v4.26h5.92c-.26 1.37-1.04 2.53-2.21 3.31v2.77h3.57c2.08-1.92 3.28-4.74 3.28-8.09z" />
                <path fill="#34A853"
                  d="M12 23c2.97 0 5.46-.98 7.28-2.66l-3.57-2.77c-.98.66-2.23 1.06-3.71 1.06-2.86 0-5.29-1.93-6.16-4.53H2.18v2.84C3.99 20.53 7.7 23 12 23z" />
                <path fill="#FBBC05"
                  d="M5.84 14.09c-.22-.66-.35-1.36-.35-2.09s.13-1.43.35-2.09V7.06H2.18C1.43 8.55 1 10.22 1 12s.43 3.45 1.18 4.94l2.85-2.22.81-.63z" />
                <path fill="#EA4335"
                  d="M12 5.38c1.62 0 3.06.56 4.21 1.64l3.15-3.15C17.45 2.09 14.97 1 12 1 7.7 1 3.99 3.47 2.18 7.06l3.66 2.84c.87-2.6 3.3-4.52 6.16-4.52z" />
              </svg>
              Google
            </span>
          </div>
          <div class="card-stars">★★★★★</div>
          <p class="review-text">"Excellent and very prompt response by the staff. I am thoroughly impressed by the
            professional approach shown by this hotel and will have no hesitation to book rooms there when the next
            occasion arise."</p>
        </div>
        <a href="https://maps.app.goo.gl/9xhZ8trX1oQN2GLY7" target="_blank" rel="noopener noreferrer"
          class="google-review-link">
          Read on Google ↗
        </a>
      </div>

    </div>
  </div>
</section>


<script>
  window.roomPricingMatrix = <?php echo json_encode($dbRooms); ?>;
</script>

<section class="booking" id="booking">
  <div class="container booking-grid">
    <div class="booking-text reveal-left">
      <p class="section-tag">Reservation</p>
      <h2>Book Your Perfect Stay</h2>
      <p>Fill in your details below and our team will confirm your reservation within minutes.</p>
    </div>
    <form class="booking-form" id="bookingForm" action="booking.php" method="post" data-server="php">
      <div class="form-row">
        <input name="name" type="text" placeholder="Full Name" required>
        <input name="email" type="email" placeholder="Email Address" required>
      </div>
      <div class="form-row">
        <input name="checkIn" id="checkInInput" type="date" required>
        <input name="checkOut" id="checkOutInput" type="date" required>
      </div>
      <div class="form-row">
        <select id="roomTypeSelect" name="roomType" required>
          <option value="">Select Room Type</option>
          <?php foreach ($dbRooms as $name => $room): ?>
            <option value="<?php echo htmlspecialchars($name); ?>"><?php echo htmlspecialchars($name); ?></option>
          <?php endforeach; ?>
        </select>
      </div>
      <div class="form-row guests-counter-row">
        <div class="guest-counter-group">
          <label>Adults</label>
          <div class="counter-control">
            <button type="button" class="counter-btn" id="adultsMinusBtn">−</button>
            <input type="number" id="adultsInput" name="adults" value="1" min="1" max="3" readonly>
            <button type="button" class="counter-btn" id="adultsPlusBtn">+</button>
          </div>
          <span class="counter-hint" id="adultsHint">Max 2</span>
        </div>
        <div class="guest-counter-group">
          <label>Children</label>
          <div class="counter-control">
            <button type="button" class="counter-btn" id="childrenMinusBtn">−</button>
            <input type="number" id="childrenInput" name="children" value="0" min="0" max="1" readonly>
            <button type="button" class="counter-btn" id="childrenPlusBtn">+</button>
          </div>
          <span class="counter-hint" id="childrenHint">Max 1</span>
        </div>
        <input type="hidden" name="guests" id="totalGuestsHidden" value="1">
      </div>
      <div class="form-row">
        <input type="text" id="priceDisplay" readonly placeholder="Price (Select Room Type)"
          class="price-display-field">
      </div>
      <button type="submit" class="btn-primary full">CONFIRM BOOKING</button>
      <p class="form-success" id="formSuccess">🎉 Booking details saved. Redirecting to checkout...</p>
    </form>
  </div>
</section>

<script>
  document.addEventListener('DOMContentLoaded', () => {
    const roomTypeSelect = document.getElementById('roomTypeSelect');
    const checkInInput = document.getElementById('checkInInput');
    const checkOutInput = document.getElementById('checkOutInput');
    const priceDisplay = document.getElementById('priceDisplay');
    const adultsInput = document.getElementById('adultsInput');
    const childrenInput = document.getElementById('childrenInput');
    const totalGuestsHidden = document.getElementById('totalGuestsHidden');
    const adultsHint = document.getElementById('adultsHint');
    const childrenHint = document.getElementById('childrenHint');
    const matrix = window.roomPricingMatrix || {};

    if (checkInInput) {
      const today = new Date().toISOString().split('T')[0];
      checkInInput.min = today;
      checkInInput.addEventListener('change', () => {
        if (checkOutInput) {
          checkOutInput.min = checkInInput.value;
          if (checkOutInput.value && checkOutInput.value < checkInInput.value) {
            checkOutInput.value = checkInInput.value;
          }
        }
        updatePriceDisplay();
      });
    }
    if (checkOutInput) checkOutInput.addEventListener('change', updatePriceDisplay);

    function calculateNights(startVal, endVal) {
      if (!startVal || !endVal) return 1;
      const start = new Date(startVal);
      const end = new Date(endVal);
      if (isNaN(start.getTime()) || isNaN(end.getTime())) return 1;
      const diffDays = Math.ceil((end - start) / (1000 * 60 * 60 * 24));
      return diffDays > 0 ? diffDays : 1;
    }

    function updateGuestLimits() {
      const roomName = roomTypeSelect ? roomTypeSelect.value : '';
      const room = matrix[roomName];
      const maxAdults = room ? room.max_adults : 2;
      const maxChildren = room ? room.max_children : 1;

      adultsInput.max = maxAdults;
      childrenInput.max = maxChildren;
      if (adultsHint) adultsHint.textContent = `Max ${maxAdults}`;
      if (childrenHint) childrenHint.textContent = maxChildren > 0 ? `Max ${maxChildren}` : 'Not available';

      // Clamp values
      if (parseInt(adultsInput.value) > maxAdults) adultsInput.value = maxAdults;
      if (parseInt(childrenInput.value) > maxChildren) childrenInput.value = maxChildren;

      const totalGuests = parseInt(adultsInput.value || 1) + parseInt(childrenInput.value || 0);
      if (totalGuestsHidden) totalGuestsHidden.value = totalGuests;

      // Disable children if not allowed
      document.getElementById('childrenPlusBtn').disabled = maxChildren === 0;
      document.getElementById('childrenMinusBtn').disabled = maxChildren === 0;
    }

    function updatePriceDisplay() {
      if (!priceDisplay) return;
      const roomName = roomTypeSelect ? roomTypeSelect.value : '';
      const room = matrix[roomName];

      if (!room) {
        priceDisplay.value = '';
        priceDisplay.placeholder = 'Price (Select Room Type)';
        return;
      }

      const ratePerNight = room.price;
      const checkIn = checkInInput ? checkInInput.value : '';
      const checkOut = checkOutInput ? checkOutInput.value : '';

      if (checkIn && checkOut) {
        const nights = calculateNights(checkIn, checkOut);
        const total = ratePerNight * nights;
        priceDisplay.value = `₹${total.toLocaleString('en-IN')} total (${nights} ${nights === 1 ? 'night' : 'nights'} @ ₹${ratePerNight.toLocaleString('en-IN')}/night)`;
      } else {
        priceDisplay.value = `₹${ratePerNight.toLocaleString('en-IN')} / night`;
      }
    }

    function setupCounter(minusId, plusId, inputId, onChanged) {
      const minusBtn = document.getElementById(minusId);
      const plusBtn = document.getElementById(plusId);
      const inp = document.getElementById(inputId);
      if (!minusBtn || !plusBtn || !inp) return;
      minusBtn.addEventListener('click', () => {
        const min = parseInt(inp.min) || 0;
        const val = parseInt(inp.value) || 0;
        if (val > min) { inp.value = val - 1; if (onChanged) onChanged(); }
      });
      plusBtn.addEventListener('click', () => {
        const max = parseInt(inp.max);
        const val = parseInt(inp.value) || 0;
        if (val < max) { inp.value = val + 1; if (onChanged) onChanged(); }
      });
    }

    setupCounter('adultsMinusBtn', 'adultsPlusBtn', 'adultsInput', () => { updateGuestLimits(); updatePriceDisplay(); });
    setupCounter('childrenMinusBtn', 'childrenPlusBtn', 'childrenInput', () => { updateGuestLimits(); updatePriceDisplay(); });

    if (roomTypeSelect) {
      roomTypeSelect.addEventListener('change', () => { updateGuestLimits(); updatePriceDisplay(); });
    }

    updateGuestLimits();
    updatePriceDisplay();
  });
</script>

<?php include __DIR__ . '/inc/footer.php'; ?>