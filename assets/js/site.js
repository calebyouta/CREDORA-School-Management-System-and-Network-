// CREDORA website motion: navbar glass on scroll, scroll reveals, counters, card tilt.
(function () {
  var reduce = window.matchMedia && window.matchMedia('(prefers-reduced-motion: reduce)').matches;

  // "Get the app" banner for phone visitors, until dismissed
  var asb = document.querySelector('.app-smart-banner');
  if (asb) {
    var seen = null;
    try { seen = localStorage.getItem('credora.asb.closed'); } catch (e) {}
    if (!seen) { asb.hidden = false; document.body.classList.add('has-asb'); }
    asb.querySelector('.asb-close').addEventListener('click', function () {
      asb.hidden = true; document.body.classList.remove('has-asb');
      try { localStorage.setItem('credora.asb.closed', '1'); } catch (e) {}
    });
  }

  // Navbar becomes solid glass once the page scrolls
  var nav = document.querySelector('.site-nav');
  if (nav) {
    var onScroll = function () { nav.classList.toggle('scrolled', window.scrollY > 30); };
    onScroll();
    window.addEventListener('scroll', onScroll, { passive: true });
  }

  // Count up: <span data-count="1200" data-suffix="+">
  function countUp(el) {
    var end = parseFloat(el.getAttribute('data-count')) || 0, suffix = el.getAttribute('data-suffix') || '';
    if (reduce) { el.textContent = end.toLocaleString() + suffix; return; }
    var t0 = null, dur = 1600;
    function step(t) {
      if (!t0) t0 = t;
      var p = Math.min((t - t0) / dur, 1), v = Math.round(end * (1 - Math.pow(1 - p, 3)));
      el.textContent = v.toLocaleString() + suffix;
      if (p < 1) requestAnimationFrame(step);
    }
    requestAnimationFrame(step);
  }

  // Reveal on scroll
  var items = document.querySelectorAll('.reveal, [data-count]');
  if ('IntersectionObserver' in window && !reduce) {
    var io = new IntersectionObserver(function (entries) {
      entries.forEach(function (en) {
        if (!en.isIntersecting) return;
        if (en.target.hasAttribute('data-count')) countUp(en.target);
        en.target.classList.add('in');
        io.unobserve(en.target);
      });
    }, { threshold: 0.12, rootMargin: '0px 0px -40px 0px' });
    items.forEach(function (el) { io.observe(el); });
  } else {
    items.forEach(function (el) { el.classList.add('in'); if (el.hasAttribute('data-count')) countUp(el); });
  }

  // Pricing: billing period switch
  document.querySelectorAll('.pricing input[name="bill"]').forEach(function (r) {
    r.addEventListener('change', function () { r.closest('.pricing').setAttribute('data-bill', r.value); });
  });

  // Gentle 3D tilt on cards that opt in with data-tilt (pointer devices only)
  if (!reduce && window.matchMedia('(hover: hover)').matches) {
    document.querySelectorAll('[data-tilt]').forEach(function (el) {
      el.addEventListener('mousemove', function (e) {
        var r = el.getBoundingClientRect(), x = (e.clientX - r.left) / r.width - 0.5, y = (e.clientY - r.top) / r.height - 0.5;
        el.style.transform = 'perspective(900px) rotateY(' + (x * 8) + 'deg) rotateX(' + (-y * 8) + 'deg) translateY(-6px)';
      });
      el.addEventListener('mouseleave', function () { el.style.transform = ''; });
    });

    // Hero floating cards drift with the pointer
    var stack = document.querySelector('.hero-stack');
    if (stack) {
      document.querySelector('.hero-full').addEventListener('mousemove', function (e) {
        var x = e.clientX / window.innerWidth - 0.5, y = e.clientY / window.innerHeight - 0.5;
        stack.style.transform = 'translate(' + (x * -18) + 'px,' + (y * -18) + 'px)';
      });
    }
  }
})();
