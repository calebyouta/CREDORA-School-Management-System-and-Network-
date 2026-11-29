// CREDORA story viewer (WhatsApp-style): timed progress bars, tap left/right, hold to pause,
// swipe down to close, continue with the next person's unseen stories.
(function () {
  var sv = document.getElementById('sv');
  if (!sv) return;
  var items = [].slice.call(sv.querySelectorAll('.sv-item'));
  var bars = [].slice.call(sv.querySelectorAll('.sv-bars i'));
  var csrf = sv.querySelector('#sv-csrf input[name=_csrf]').value;
  var mine = sv.dataset.mine === '1';
  var DURATION = 5500;
  var i = -1, start = 0, elapsed = 0, dur = DURATION, paused = false, raf = 0, holdTimer = 0, held = false;

  function post(url, data) {
    var body = new URLSearchParams(Object.assign({ _csrf: csrf }, data));
    return fetch(url, { method: 'POST', body: body, credentials: 'same-origin', headers: { 'X-Requested-With': 'fetch' }, redirect: 'manual' }).catch(function () {});
  }
  function close() { location.href = sv.dataset.close; }
  function finish() { if (sv.dataset.next) location.replace(sv.dataset.next); else close(); }

  function show(n) {
    if (n < 0) n = 0;
    if (n >= items.length) return finish();
    var old = items[i];
    if (old) { old.classList.remove('on'); var ov = old.querySelector('video'); if (ov) { ov.pause(); ov.currentTime = 0; } }
    i = n;
    var it = items[i];
    it.classList.add('on');
    bars.forEach(function (b, k) { b.style.width = k < i ? '100%' : '0%'; });
    sv.querySelector('.sv-time').textContent = it.dataset.time;
    elapsed = 0; dur = DURATION;
    var v = it.querySelector('video');
    if (v) {
      dur = 0; // wait for metadata
      v.muted = false;
      var go = function () { dur = Math.min(60000, (v.duration || 15) * 1000); v.play().catch(function () { v.muted = true; v.play(); }); };
      if (v.readyState >= 1) go(); else v.addEventListener('loadedmetadata', go, { once: true });
    }
    // Own story: per-story menu and viewers; others: mark seen, reply bar availability
    if (mine) {
      sv.querySelectorAll('.sv-menu-item').forEach(function (m) { m.hidden = m.dataset.k != i; });
      sv.querySelectorAll('.sv-viewer-list').forEach(function (l) { l.hidden = l.dataset.k != i; if (l.dataset.k == i) sv.querySelector('.sv-view-count').textContent = l.dataset.n; });
    } else {
      post(sv.dataset.seenUrl, { id: it.dataset.id });
      var can = it.dataset.replies === '1';
      sv.querySelector('.sv-reply').hidden = !can; sv.querySelector('.sv-reacts').hidden = !can; sv.querySelector('.sv-noreply').hidden = can;
    }
    start = performance.now();
  }

  function tick(now) {
    if (!paused && dur > 0) {
      elapsed += now - start;
      var p = Math.min(1, elapsed / dur);
      if (bars[i]) bars[i].style.width = (p * 100) + '%';
      if (p >= 1) { start = now; show(i + 1); raf = requestAnimationFrame(tick); return; }
    }
    start = now;
    raf = requestAnimationFrame(tick);
  }

  function setPaused(p) {
    paused = p;
    sv.classList.toggle('paused', p);
    var v = items[i] && items[i].querySelector('video');
    if (v) { if (p) v.pause(); else v.play().catch(function () {}); }
    var pb = sv.querySelector('[data-pause] i'); if (pb) pb.className = p ? 'bi bi-play-fill' : 'bi bi-pause-fill';
  }

  // Tap zones: short tap = previous/next, press and hold = pause
  sv.querySelectorAll('.sv-tap').forEach(function (z) {
    z.addEventListener('pointerdown', function () { held = false; holdTimer = setTimeout(function () { held = true; setPaused(true); }, 220); });
    z.addEventListener('pointerup', function () {
      clearTimeout(holdTimer);
      if (held) { setPaused(false); return; }
      show(z.classList.contains('prev') ? i - 1 : i + 1);
    });
    z.addEventListener('pointerleave', function () { clearTimeout(holdTimer); if (held) { held = false; setPaused(false); } });
    z.addEventListener('contextmenu', function (e) { e.preventDefault(); });
  });
  sv.querySelector('[data-pause]').addEventListener('click', function () { setPaused(!paused); });

  // Swipe down to close
  var y0 = null;
  sv.querySelector('.sv-stage').addEventListener('touchstart', function (e) { y0 = e.touches[0].clientY; }, { passive: true });
  sv.querySelector('.sv-stage').addEventListener('touchend', function (e) { if (y0 !== null && e.changedTouches[0].clientY - y0 > 120) close(); y0 = null; });

  document.addEventListener('keydown', function (e) {
    if (document.activeElement && document.activeElement.tagName === 'INPUT') return;
    if (e.key === 'ArrowRight') show(i + 1);
    if (e.key === 'ArrowLeft') show(i - 1);
    if (e.key === 'Escape') close();
    if (e.key === ' ') { e.preventDefault(); setPaused(!paused); }
  });

  // Replies and reactions are sent without leaving the viewer
  var form = sv.querySelector('.sv-reply');
  function toast() { var t = sv.querySelector('.sv-toast'); t.hidden = false; setTimeout(function () { t.hidden = true; }, 1400); }
  if (form) {
    var input = form.querySelector('input');
    input.addEventListener('focus', function () { setPaused(true); });
    input.addEventListener('blur', function () { if (!input.value) setPaused(false); });
    form.addEventListener('submit', function (e) {
      e.preventDefault();
      if (!input.value.trim()) return;
      post(form.dataset.replyUrl, { id: items[i].dataset.id, body: input.value }).then(toast);
      input.value = ''; input.blur(); setPaused(false);
    });
    sv.querySelectorAll('[data-react]').forEach(function (b) {
      b.addEventListener('click', function () {
        post(form.dataset.reactUrl, { id: items[i].dataset.id, r: b.dataset.react }).then(toast);
        b.classList.remove('pop'); void b.offsetWidth; b.classList.add('pop');
      });
    });
  }
  // Viewer sheet pauses playback while open
  var sheet = document.getElementById('sv-viewers');
  if (sheet) { sheet.addEventListener('show.bs.offcanvas', function () { setPaused(true); }); sheet.addEventListener('hidden.bs.offcanvas', function () { setPaused(false); }); }
  sv.querySelectorAll('[data-bs-toggle=dropdown]').forEach(function (d) { d.addEventListener('show.bs.dropdown', function () { setPaused(true); }); d.addEventListener('hidden.bs.dropdown', function () { setPaused(false); }); });

  show(Math.min(items.length - 1, parseInt(sv.dataset.start, 10) || 0));
  raf = requestAnimationFrame(tick);
})();
