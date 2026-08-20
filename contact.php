<?php
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

$pageTitle       = 'Contact Us & REGERA Convention Centre | Oaks Residency';
$pageDescription = 'Get in touch with Oaks Residency Kasargod or book The REGERA Convention Centre for parties, business meetings, and special events.';
$pageCanonical   = 'https://www.oaksresidency.com/contact.php';

include __DIR__ . '/inc/header.php';

$messageSent = false;
$errorMessage = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $contactName    = trim($_POST['name'] ?? '');
    $contactEmail   = trim($_POST['email'] ?? '');
    $contactMobile  = trim($_POST['mobile'] ?? '');
    $eventType      = trim($_POST['event_type'] ?? 'General Inquiry');
    $contactMsg     = trim($_POST['message'] ?? '');

    if (!empty($contactName) && !empty($contactEmail) && !empty($contactMobile)) {
        $messageSent = true;
    } else {
        $errorMessage = 'Please fill in all required fields to submit your inquiry.';
    }
}
?>

<section class="page-hero page-hero-small" style="background: #0f1219;">
  <div class="page-hero-bg"></div>
  <div class="page-hero-overlay"></div>
  <div class="page-hero-content reveal">
    <p class="hero-sub" style="color: var(--gold);">GET IN TOUCH</p>
    <h1>Contact Us & Event Reservations</h1>
    <p>Reach out for hotel bookings, room inquiries, or reserving The REGERA Convention Centre.</p>
  </div>
</section>

<section class="contact-section" style="padding: 80px 0; background: var(--light);">
  <div class="container">

    <!-- REGERA Convention Centre Highlight Banner -->
    <div class="contact-regera-banner">
      <p style="color: var(--gold); letter-spacing: 3px; font-weight: 600; font-size: 0.8rem; text-transform: uppercase; margin-bottom: 8px;">SPECIAL EVENT VENUE</p>
      <h2 style="font-family: var(--font-heading); font-size: clamp(1.6rem, 3vw, 2.2rem); color: #fff; font-weight: 300; margin-bottom: 14px;">The REGERA Convention Centre</h2>
      <p style="font-size: 1.05rem; color: #d8d8de; max-width: 750px; margin: 0 auto 24px; line-height: 1.7;">
        A fully air-conditioned convention hall with seating for up to 100 guests, perfect for parties, meetings, and all your special events.
      </p>
      <div style="display: flex; flex-wrap: wrap; justify-content: center; gap: 12px; margin-top: 10px;">
        <span style="background: rgba(255,255,255,0.08); border: 1px solid rgba(117,141,28,0.4); padding: 8px 18px; border-radius: 20px; font-size: 0.88rem; color: #fff;">❄️ Fully Air-Conditioned</span>
        <span style="background: rgba(255,255,255,0.08); border: 1px solid rgba(117,141,28,0.4); padding: 8px 18px; border-radius: 20px; font-size: 0.88rem; color: #fff;">👥 Seating for 100 Guests</span>
        <span style="background: rgba(255,255,255,0.08); border: 1px solid rgba(117,141,28,0.4); padding: 8px 18px; border-radius: 20px; font-size: 0.88rem; color: #fff;">🎉 Parties & Special Events</span>
        <span style="background: rgba(255,255,255,0.08); border: 1px solid rgba(117,141,28,0.4); padding: 8px 18px; border-radius: 20px; font-size: 0.88rem; color: #fff;">💼 Corporate Meetings</span>
      </div>
    </div>

    <div class="contact-grid">
      
      <!-- Contact Details Information -->
      <div>
        <h2 style="font-family: var(--font-heading); font-size: clamp(1.5rem, 3vw, 2rem); color: var(--dark); margin-bottom: 24px; font-weight: 300;">Hotel & Venue Contact Details</h2>
        <p style="color: #555; line-height: 1.7; margin-bottom: 30px;">
          Our front desk and event management team are available 24/7 to assist with room reservations, venue walkthroughs, and custom event planning.
        </p>

        <div style="display: flex; flex-direction: column; gap: 20px;">
          <div style="display: flex; gap: 16px; align-items: flex-start; background: #fff; padding: 20px; border-radius: 12px; box-shadow: 0 4px 15px rgba(0,0,0,0.03); border: 1px solid rgba(0,0,0,0.05);">
            <div style="width: 44px; height: 44px; background: #fdf6ea; color: var(--gold); border-radius: 10px; display: flex; align-items: center; justify-content: center; font-size: 1.3rem; flex-shrink: 0;">📍</div>
            <div>
              <strong style="color: var(--dark); display: block; font-size: 1rem; margin-bottom: 4px;">Address & Location</strong>
              <span style="color: #666; font-size: 0.9rem; line-height: 1.5; display: block;">
                Oaks Residency, Near Bekal Fort & Bekal Beach, Kasargod Neighborhood, Kerala, India
              </span>
            </div>
          </div>

          <div style="display: flex; gap: 16px; align-items: flex-start; background: #fff; padding: 20px; border-radius: 12px; box-shadow: 0 4px 15px rgba(0,0,0,0.03); border: 1px solid rgba(0,0,0,0.05);">
            <div style="width: 44px; height: 44px; background: #e0f2fe; color: #0284c7; border-radius: 10px; display: flex; align-items: center; justify-content: center; font-size: 1.3rem; flex-shrink: 0;">📞</div>
            <div>
              <strong style="color: var(--dark); display: block; font-size: 1rem; margin-bottom: 4px;">Direct Phone & WhatsApp</strong>
              <span style="color: #666; font-size: 0.9rem; display: block;">Phone / WhatsApp: <a href="tel:+919947534000" style="color: #1e293b; text-decoration: none; font-weight: 500;">+91 99475 34000</a></span>
            </div>
          </div>

          <div style="display: flex; gap: 16px; align-items: flex-start; background: #fff; padding: 20px; border-radius: 12px; box-shadow: 0 4px 15px rgba(0,0,0,0.03); border: 1px solid rgba(0,0,0,0.05);">
            <div style="width: 44px; height: 44px; background: #dcfce7; color: #16a34a; border-radius: 10px; display: flex; align-items: center; justify-content: center; font-size: 1.3rem; flex-shrink: 0;">✉️</div>
            <div>
              <strong style="color: var(--dark); display: block; font-size: 1rem; margin-bottom: 4px;">Email Inquiries</strong>
              <span style="color: #666; font-size: 0.9rem; display: block;">General & Reservations: <a href="mailto:oaksresidency@gmail.com" style="color: #1e293b; text-decoration: none; font-weight: 500;">oaksresidency@gmail.com</a></span>
            </div>
          </div>
        </div>
      </div>

      <!-- Contact / Event Booking Form -->
      <div id="contactForm" class="contact-form-card">
        <h3 style="font-family: var(--font-heading); font-size: 1.6rem; color: var(--dark); margin-bottom: 8px; font-weight: 300;">Send Us a Message</h3>
        <p style="color: #666; font-size: 0.88rem; margin-bottom: 24px;">Inquire about room bookings or reserve The REGERA Convention Centre.</p>

        <?php if ($messageSent): ?>
          <div style="background: #e6f6ec; border-left: 4px solid #2a7a4d; color: #1e5636; padding: 16px; border-radius: 10px; margin-bottom: 20px; font-weight: 600;">
            🎉 Thank you, <?php echo htmlspecialchars($contactName); ?>! Your inquiry has been received. Our team will contact you shortly.
          </div>
        <?php endif; ?>

        <?php if ($errorMessage): ?>
          <div style="background: #fdf2f2; border-left: 4px solid #9b1c1c; color: #9b1c1c; padding: 16px; border-radius: 10px; margin-bottom: 20px; font-weight: 600;">
            ⚠️ <?php echo htmlspecialchars($errorMessage); ?>
          </div>
        <?php endif; ?>

        <form action="contact.php#contactForm" method="POST" style="display: flex; flex-direction: column; gap: 16px;">
          <div>
            <label style="font-size: 0.8rem; font-weight: 600; color: #555; display: block; margin-bottom: 4px;">Full Name *</label>
            <input type="text" name="name" required placeholder="John Doe" style="width: 100%; padding: 11px 14px; border: 1px solid #ddd; border-radius: 8px; font-size: 0.9rem; outline: none;">
          </div>

          <div>
            <label style="font-size: 0.8rem; font-weight: 600; color: #555; display: block; margin-bottom: 4px;">Email Address *</label>
            <input type="email" name="email" required placeholder="john@example.com" style="width: 100%; padding: 11px 14px; border: 1px solid #ddd; border-radius: 8px; font-size: 0.9rem; outline: none;">
          </div>

          <div>
            <label style="font-size: 0.8rem; font-weight: 600; color: #555; display: block; margin-bottom: 4px;">Mobile / WhatsApp Number *</label>
            <input type="text" name="mobile" required placeholder="+91 99475 34000" style="width: 100%; padding: 11px 14px; border: 1px solid #ddd; border-radius: 8px; font-size: 0.9rem; outline: none;">
          </div>

          <div>
            <label style="font-size: 0.8rem; font-weight: 600; color: #555; display: block; margin-bottom: 4px;">Inquiry Type</label>
            <select name="event_type" style="width: 100%; padding: 11px 14px; border: 1px solid #ddd; border-radius: 8px; font-size: 0.9rem; outline: none;">
              <option value="REGERA Convention Centre Booking">The REGERA Convention Centre Booking</option>
              <option value="Hotel Room Booking">Hotel Room Booking</option>
              <option value="General Inquiry">General Inquiry</option>
            </select>
          </div>

          <div>
            <label style="font-size: 0.8rem; font-weight: 600; color: #555; display: block; margin-bottom: 4px;">Your Message / Event Details</label>
            <textarea name="message" rows="4" placeholder="Tell us about your planned event, date, or room requirements..." style="width: 100%; padding: 11px 14px; border: 1px solid #ddd; border-radius: 8px; font-size: 0.9rem; outline: none; resize: vertical;"></textarea>
          </div>

          <button type="submit" class="btn-primary" style="width: 100%; padding: 14px; font-size: 0.95rem; border-radius: 10px; margin-top: 10px;">Submit Inquiry</button>
        </form>
      </div>

    </div>
  </div>
</section>

<?php include __DIR__ . '/inc/footer.php'; ?>
