document.addEventListener('DOMContentLoaded', () => {

  const preloader = document.getElementById('preloader');
  window.addEventListener('load', () => {
    setTimeout(() => preloader && preloader.classList.add('hidden'), 1000);
  });
  setTimeout(() => preloader && preloader.classList.add('hidden'), 3000);

  if (preloader) {
    preloader.addEventListener('click', () => {
      preloader.classList.add('hidden');
      turnSoundOn();
    });
  }

  const navbar = document.getElementById('navbar');
  window.addEventListener('scroll', () => {
    navbar.classList.toggle('scrolled', window.scrollY > 60);
  });

  const hamburger = document.getElementById('hamburger');
  const navLinks = document.getElementById('navLinks');
  const navBackdrop = document.getElementById('navBackdrop');

  function closeMobileNav() {
    if (navLinks) navLinks.classList.remove('active');
    if (hamburger) hamburger.classList.remove('active');
    if (navBackdrop) navBackdrop.classList.remove('active');
    document.body.classList.remove('nav-open');
  }

  function toggleMobileNav() {
    const isActive = navLinks ? navLinks.classList.contains('active') : false;
    if (isActive) {
      closeMobileNav();
    } else {
      if (navLinks) navLinks.classList.add('active');
      if (hamburger) hamburger.classList.add('active');
      if (navBackdrop) navBackdrop.classList.add('active');
      document.body.classList.add('nav-open');
    }
  }

  if (hamburger) {
    hamburger.addEventListener('click', toggleMobileNav);
  }
  if (navBackdrop) {
    navBackdrop.addEventListener('click', closeMobileNav);
  }
  if (navLinks) {
    navLinks.querySelectorAll('a').forEach(link => {
      link.addEventListener('click', closeMobileNav);
    });
  }
  document.addEventListener('keydown', (e) => {
    if (e.key === 'Escape') closeMobileNav();
  });

  const revealEls = document.querySelectorAll('.reveal, .reveal-line, .reveal-left, .reveal-right, .reveal-up, .flip-card');
  const observer = new IntersectionObserver((entries) => {
    entries.forEach(entry => {
      if (entry.isIntersecting) {
        entry.target.classList.add('active');
      }
    });
  }, { threshold: 0.15 });
  revealEls.forEach(el => observer.observe(el));

  window.addEventListener('load', () => {
    document.querySelectorAll('.hero .reveal, .hero .reveal-line').forEach(el => {
      setTimeout(() => el.classList.add('active'), 300);
    });
  });

  // Luxury Ambient Resort Background Music & Sound Controller
  const bgAudio = document.getElementById('bgAmbientAudio');
  const soundToggleBtn = document.getElementById('soundToggleBtn');
  const soundIcon = document.getElementById('soundIcon');
  const soundText = document.getElementById('soundText');

  let isSoundOn = true;
  const ambientVolume = 0.5;

  function turnSoundOn() {
    isSoundOn = true;
    if (soundIcon) soundIcon.textContent = '🔊';
    if (soundText) soundText.textContent = 'Sound On';
    if (soundToggleBtn) soundToggleBtn.classList.add('playing');

    if (bgAudio) {
      bgAudio.volume = ambientVolume;
      if (bgAudio.paused) {
        bgAudio.play().catch(err => {
          console.log('Autoplay waiting for user gesture:', err);
        });
      }
    }
  }

  function turnSoundOff() {
    isSoundOn = false;
    if (soundIcon) soundIcon.textContent = '🔇';
    if (soundText) soundText.textContent = 'Sound Off';
    if (soundToggleBtn) soundToggleBtn.classList.remove('playing');

    if (bgAudio) {
      bgAudio.pause();
    }
  }

  // Attempt initial playback directly on load
  function tryAutoPlay() {
    if (!bgAudio) return;
    bgAudio.volume = ambientVolume;
    if (isSoundOn && bgAudio.paused) {
      const promise = bgAudio.play();
      if (promise !== undefined) {
        promise.then(() => {
          turnSoundOn();
          removeAutoPlayTriggers();
        }).catch(() => {
          // Autoplay blocked by browser policy until user gesture
        });
      }
    }
  }

  tryAutoPlay();
  window.addEventListener('load', tryAutoPlay);

  // Broad listeners for any interaction anywhere on the screen
  const autoPlayEvents = [
    'pointerdown', 'mousedown', 'touchstart', 'touchend',
    'click', 'keydown', 'wheel', 'scroll'
  ];

  function triggerAutoPlay() {
    if (!isSoundOn || !bgAudio) return;
    if (bgAudio.paused) {
      bgAudio.volume = ambientVolume;
      bgAudio.play().then(() => {
        turnSoundOn();
        removeAutoPlayTriggers();
      }).catch(() => {});
    } else {
      removeAutoPlayTriggers();
    }
  }

  function removeAutoPlayTriggers() {
    autoPlayEvents.forEach(evt => {
      window.removeEventListener(evt, triggerAutoPlay, { passive: true, capture: true });
      document.removeEventListener(evt, triggerAutoPlay, { passive: true, capture: true });
    });
  }

  autoPlayEvents.forEach(evt => {
    window.addEventListener(evt, triggerAutoPlay, { passive: true, capture: true });
    document.addEventListener(evt, triggerAutoPlay, { passive: true, capture: true });
  });

  // Sound Toggle Button Handler
  if (soundToggleBtn) {
    soundToggleBtn.addEventListener('click', (e) => {
      e.preventDefault();
      e.stopPropagation();
      if (!bgAudio) return;

      if (!bgAudio.paused && isSoundOn) {
        turnSoundOff();
      } else {
        turnSoundOn();
      }
    });
  }

  const heroBg = document.getElementById('heroBg');
  const parallaxBg = document.getElementById('parallaxBg');

  function handleScroll() {
    const scrollY = window.scrollY;
    if (heroBg) heroBg.style.transform = `scale(1.1) translateY(${scrollY * 0.35}px)`;
    if (parallaxBg) {
      const rect = parallaxBg.parentElement.getBoundingClientRect();
      if (rect.top < window.innerHeight && rect.bottom > 0) {
        parallaxBg.style.transform = `translateY(${rect.top * 0.25}px)`;
      }
    }
  }

  window.addEventListener('scroll', handleScroll, { passive: true });
  window.addEventListener('wheel', handleScroll, { passive: true });
  window.addEventListener('touchmove', handleScroll, { passive: true });

  const counters = document.querySelectorAll('.counter');
  const counterObserver = new IntersectionObserver((entries) => {
    entries.forEach(entry => {
      if (entry.isIntersecting) {
        animateCounter(entry.target);
        counterObserver.unobserve(entry.target);
      }
    });
  }, { threshold: 0.3 });
  counters.forEach(c => counterObserver.observe(c));

  function animateCounter(el) {
    const target = parseInt(el.getAttribute('data-target'), 10);
    if (isNaN(target)) return;
    let current = 0;
    const duration = 1600;
    const startTime = performance.now();

    function step(now) {
      const elapsed = now - startTime;
      const progress = Math.min(1, elapsed / duration);
      // Smooth luxury ease-out cubic curve
      const easeProgress = 1 - Math.pow(1 - progress, 3);
      current = Math.floor(easeProgress * target);
      el.textContent = target >= 1000 ? current.toLocaleString() : current;

      if (progress < 1) {
        requestAnimationFrame(step);
      } else {
        el.textContent = target >= 1000 ? target.toLocaleString() : target;
      }
    }

    requestAnimationFrame(step);
  }

  const bookingForm = document.getElementById('bookingForm');
  const formSuccess = document.getElementById('formSuccess');
  if (bookingForm) {
    bookingForm.addEventListener('submit', (e) => {
      // If the form is handled by server-side PHP, allow native submit
      if (bookingForm.dataset.server === 'php') return;
      e.preventDefault();
      if (formSuccess) formSuccess.classList.add('show');
      const formData = new FormData(bookingForm);
      const room = formData.get('roomType') || 'Executive Suite';
      const checkIn = formData.get('checkIn') || '';
      const checkOut = formData.get('checkOut') || '';
      const guests = formData.get('guests') || '2';
      const url = new URL('checkout.html', window.location.href);
      url.searchParams.set('room', room);
      url.searchParams.set('checkIn', checkIn);
      url.searchParams.set('checkOut', checkOut);
      url.searchParams.set('guests', guests);
      setTimeout(() => {
        window.location.href = url.toString();
      }, 900);
    });
  }

  const checkoutForm = document.getElementById('checkoutForm');
  const paymentSuccess = document.getElementById('paymentSuccess');
  if (checkoutForm && !window.location.pathname.endsWith('.php')) {
    const summaryRoom = document.getElementById('summaryRoom');
    const summaryCheckIn = document.getElementById('summaryCheckIn');
    const summaryCheckOut = document.getElementById('summaryCheckOut');
    const summaryGuests = document.getElementById('summaryGuests');
    const summaryTotal = document.getElementById('summaryTotal');

    const params = new URLSearchParams(window.location.search);
    const room = params.get('room') || 'Executive Suite';
    const checkIn = params.get('checkIn') || '2026-08-01';
    const checkOut = params.get('checkOut') || '2026-08-04';
    const guests = parseInt(params.get('guests')) || 2;
    const matrix = window.roomPricingMatrix || {
      'Standard': { price: 2500, max_adults: 2, max_children: 1 },
      'Junior Suite': { price: 2800, max_adults: 2, max_children: 1 },
      'Premium Triple': { price: 3000, max_adults: 3, max_children: 0 },
      'Executive Suite': { price: 3500, max_adults: 2, max_children: 1 }
    };
    const roomData = matrix[room] || { price: 2500, max_adults: 2, max_children: 1 };
    const rate = roomData.price || 0;

    const nights = calculateNights(checkIn, checkOut);
    const total = nights > 0 ? `₹${(rate * nights).toLocaleString('en-IN')}` : `₹${rate.toLocaleString('en-IN')}`;

    if (summaryRoom) summaryRoom.textContent = room;
    if (summaryCheckIn) summaryCheckIn.textContent = checkIn;
    if (summaryCheckOut) summaryCheckOut.textContent = checkOut;
    if (summaryGuests) summaryGuests.textContent = guests;
    if (summaryTotal) summaryTotal.textContent = total;

    checkoutForm.addEventListener('submit', (e) => {
      // If checkout is handled server-side, allow native submit to POST
      if (checkoutForm.dataset.server === 'php') return;
      e.preventDefault();
      if (paymentSuccess) paymentSuccess.classList.add('show');
      checkoutForm.reset();
      setTimeout(() => paymentSuccess.classList.remove('show'), 5000);
    });
  }

  function calculateNights(start, end) {
    const startDate = new Date(start);
    const endDate = new Date(end);
    const diff = (endDate - startDate) / (1000 * 60 * 60 * 24);
    return diff > 0 ? diff : 1;
  }

  const sections = document.querySelectorAll('section');
  const navAnchors = document.querySelectorAll('.nav-links a');
  window.addEventListener('scroll', () => {
    let current = '';
    sections.forEach(sec => {
      const secTop = sec.offsetTop - 100;
      if (window.scrollY >= secTop) current = sec.getAttribute('id');
    });
    navAnchors.forEach(a => {
      a.classList.remove('active-link');
      if (a.getAttribute('href') === `#${current}`) a.classList.add('active-link');
    });
  });

  // Testimonials Mouse Drag & Touch Swipe Controls
  const reviewGrid = document.querySelector('.testimonial-grid');

  if (reviewGrid) {

    let isDown = false;
    let startX;
    let scrollLeft;

    reviewGrid.addEventListener('mousedown', (e) => {
      isDown = true;
      reviewGrid.classList.add('active-drag');
      startX = e.pageX - reviewGrid.offsetLeft;
      scrollLeft = reviewGrid.scrollLeft;
    });

    reviewGrid.addEventListener('mouseleave', () => {
      isDown = false;
      reviewGrid.classList.remove('active-drag');
    });

    reviewGrid.addEventListener('mouseup', () => {
      isDown = false;
      reviewGrid.classList.remove('active-drag');
    });

    reviewGrid.addEventListener('mousemove', (e) => {
      if (!isDown) return;
      e.preventDefault();
      const x = e.pageX - reviewGrid.offsetLeft;
      const walk = (x - startX) * 1.5;
      reviewGrid.scrollLeft = scrollLeft - walk;
    });
  }

});