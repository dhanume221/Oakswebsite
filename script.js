document.addEventListener('DOMContentLoaded', () => {

  const preloader = document.getElementById('preloader');
  window.addEventListener('load', () => {
    setTimeout(() => preloader.classList.add('hidden'), 1000);
  });
  setTimeout(() => preloader.classList.add('hidden'), 3000);

  const navbar = document.getElementById('navbar');
  window.addEventListener('scroll', () => {
    navbar.classList.toggle('scrolled', window.scrollY > 60);
  });

  const hamburger = document.getElementById('hamburger');
  const navLinks = document.getElementById('navLinks');
  hamburger.addEventListener('click', () => {
    navLinks.classList.toggle('active');
    hamburger.classList.toggle('active');
  });
  navLinks.querySelectorAll('a').forEach(link => {
    link.addEventListener('click', () => navLinks.classList.remove('active'));
  });

  const revealEls = document.querySelectorAll('.reveal, .reveal-line, .reveal-left, .reveal-right, .reveal-up');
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

  const heroBg = document.getElementById('heroBg');
  const parallaxBg = document.getElementById('parallaxBg');
  window.addEventListener('scroll', () => {
    const scrollY = window.scrollY;
    if (heroBg) heroBg.style.transform = `scale(1.1) translateY(${scrollY * 0.35}px)`;
    if (parallaxBg) {
      const rect = parallaxBg.parentElement.getBoundingClientRect();
      if (rect.top < window.innerHeight && rect.bottom > 0) {
        parallaxBg.style.transform = `translateY(${rect.top * 0.25}px)`;
      }
    }
  });

  const counters = document.querySelectorAll('.counter');
  const counterObserver = new IntersectionObserver((entries) => {
    entries.forEach(entry => {
      if (entry.isIntersecting) {
        animateCounter(entry.target);
        counterObserver.unobserve(entry.target);
      }
    });
  }, { threshold: 0.5 });
  counters.forEach(c => counterObserver.observe(c));

  function animateCounter(el) {
    const target = parseInt(el.getAttribute('data-target'), 10);
    let current = 0;
    const duration = 1500;
    const stepTime = 16;
    const steps = duration / stepTime;
    const increment = target / steps;
    const update = () => {
      current += increment;
      if (current < target) {
        el.textContent = Math.floor(current);
        requestAnimationFrame(update);
      } else {
        el.textContent = target;
      }
    };
    update();
  }

  const bookingForm = document.getElementById('bookingForm');
  const formSuccess = document.getElementById('formSuccess');
  if (bookingForm) {
    bookingForm.addEventListener('submit', (e) => {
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
  if (checkoutForm) {
    const summaryRoom = document.getElementById('summaryRoom');
    const summaryCheckIn = document.getElementById('summaryCheckIn');
    const summaryCheckOut = document.getElementById('summaryCheckOut');
    const summaryGuests = document.getElementById('summaryGuests');
    const summaryTotal = document.getElementById('summaryTotal');

    const params = new URLSearchParams(window.location.search);
    const room = params.get('room') || 'Executive Suite';
    const checkIn = params.get('checkIn') || '2026-08-01';
    const checkOut = params.get('checkOut') || '2026-08-04';
    const guests = params.get('guests') || '2';
    const priceMap = {
      'Deluxe Room': 120,
      'Executive Suite': 220,
      'Presidential Suite': 450,
    };
    const nights = calculateNights(checkIn, checkOut);
    const rate = priceMap[room] || 220;
    const total = nights > 0 ? `$${rate * nights}` : `$${rate}`;

    if (summaryRoom) summaryRoom.textContent = room;
    if (summaryCheckIn) summaryCheckIn.textContent = checkIn;
    if (summaryCheckOut) summaryCheckOut.textContent = checkOut;
    if (summaryGuests) summaryGuests.textContent = guests;
    if (summaryTotal) summaryTotal.textContent = total;

    checkoutForm.addEventListener('submit', (e) => {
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

});