/* CREDORA mobile launcher.
   First launch: 5-screen onboarding. Every launch: check the server for an app update, then open the
   app's entry page on the CREDORA server. If the server can't be reached, show the offline screen. */
(function () {
  'use strict';
  var APP = window.CREDORA_APP || { key: 'parent', name: 'CREDORA', version: '1.0.0', build: 1, server: location.origin, entry: 'index.php', audience: { en: '', fr: '' } };
  var KEY_ONBOARDED = 'credora.onboarded.v1';
  var KEY_LANG = 'credora.lang';
  var $ = function (id) { return document.getElementById(id); };
  var store = {
    get: function (k) { try { return localStorage.getItem(k); } catch (e) { return null; } },
    set: function (k, v) { try { localStorage.setItem(k, v); } catch (e) {} }
  };

  /* ---------- i18n ---------- */
  var I18N = {
    en: {
      connecting: 'Connecting…', skip: 'Skip', next: 'Next', getStarted: 'Get Started', retry: 'Try again',
      offlineTitle: 'Can’t reach CREDORA', offlineText: 'Check your internet or Wi-Fi connection, then try again.',
      updateTitle: 'Update available', updateRequired: 'Update required', updateNow: 'Update now', later: 'Later',
      updateText: 'Version {v} of {app} is ready. Update to get the latest features and fixes.',
      updateTextRequired: 'This version of {app} is no longer supported. Install version {v} to continue.',
      downloading: 'Downloading… When it finishes, tap the download notification to install.',
      slide: 'Slide {n} of 5'
    },
    fr: {
      connecting: 'Connexion…', skip: 'Passer', next: 'Suivant', getStarted: 'Commencer', retry: 'Réessayer',
      offlineTitle: 'CREDORA est injoignable', offlineText: 'Vérifiez votre connexion Internet ou Wi-Fi, puis réessayez.',
      updateTitle: 'Mise à jour disponible', updateRequired: 'Mise à jour requise', updateNow: 'Mettre à jour', later: 'Plus tard',
      updateText: 'La version {v} de {app} est prête. Mettez à jour pour profiter des nouveautés et corrections.',
      updateTextRequired: 'Cette version de {app} n’est plus prise en charge. Installez la version {v} pour continuer.',
      downloading: 'Téléchargement… Une fois terminé, touchez la notification pour installer.',
      slide: 'Diapositive {n} sur 5'
    }
  };
  var ICONS = {
    globe: '<circle cx="12" cy="12" r="9"/><path d="M3 12h18M12 3a14 14 0 0 1 0 18M12 3a14 14 0 0 0 0 18"/>',
    shield: '<path d="M12 3l8 3v6c0 4.5-3.4 8.3-8 9-4.6-.7-8-4.5-8-9V6z"/><path d="M9 12l2 2 4-4"/>',
    signal: '<path d="M4 20v-3M9 20v-7M14 20V9M19 20V4"/>',
    users: '<circle cx="9" cy="8" r="3.5"/><path d="M2.5 20a6.5 6.5 0 0 1 13 0M16 4.5a3.5 3.5 0 0 1 0 7M18 14a6 6 0 0 1 3.5 6"/>',
    badge: '<rect x="4" y="3" width="16" height="18" rx="3"/><circle cx="12" cy="10" r="3"/><path d="M8 17h8"/>',
    calendar: '<rect x="3" y="5" width="18" height="16" rx="3"/><path d="M3 10h18M8 3v4M16 3v4"/>',
    wallet: '<path d="M4 7h14a2 2 0 0 1 2 2v9a2 2 0 0 1-2 2H5a1 1 0 0 1-1-1z"/><path d="M4 7l11-3v3M16 13.5h.01"/>',
    phone: '<rect x="7" y="2.5" width="10" height="19" rx="2.5"/><path d="M11 18h2"/>',
    receipt: '<path d="M6 3h12v18l-3-2-3 2-3-2-3 2z"/><path d="M9 8h6M9 12h6"/>',
    pen: '<path d="M4 20l4-1L19 8l-3-3L5 16z"/><path d="M14 7l3 3"/>',
    chart: '<path d="M4 20V10M10 20V4M16 20v-7M22 20H2"/>',
    award: '<circle cx="12" cy="9" r="6"/><path d="M8.5 14L7 22l5-3 5 3-1.5-8"/>',
    spark: '<path d="M12 3l1.8 5.2L19 10l-5.2 1.8L12 17l-1.8-5.2L5 10l5.2-1.8z"/><path d="M19 17l.8 2.2L22 20l-2.2.8L19 23l-.8-2.2L16 20l2.2-.8z"/>',
    bolt: '<path d="M13 2L4 14h7l-1 8 9-12h-7z"/>',
    trend: '<path d="M3 17l6-6 4 4 8-8"/><path d="M15 7h6v6"/>'
  };
  var SLIDES = [
    { img: 'ob-welcome', icons: ['globe', 'shield', 'signal'],
      en: { kicker: 'Welcome', title: 'Welcome to <b>CREDORA</b>', sub: 'Smarter Schools. Better Futures.', desc: 'One secure platform connecting schools, teachers and families — built in Cameroon for African education.', chips: ['English · Français', 'Secure', 'Light on data'] },
      fr: { kicker: 'Bienvenue', title: 'Bienvenue sur <b>CREDORA</b>', sub: 'Écoles plus intelligentes. Meilleurs avenirs.', desc: 'Une plateforme sécurisée qui relie écoles, enseignants et familles — conçue au Cameroun pour l’éducation africaine.', chips: ['English · Français', 'Sécurisé', 'Économe en données'] } },
    { img: 'ob-school', icons: ['users', 'badge', 'calendar'],
      en: { kicker: 'School management', title: 'Complete <b>School Management</b>', desc: 'Manage students, teachers and school activities — admissions, attendance, timetables and messages in one place.', chips: ['Students', 'Teachers', 'Timetables'] },
      fr: { kicker: 'Gestion scolaire', title: 'Gestion <b>scolaire complète</b>', desc: 'Gérez élèves, enseignants et activités de l’école — admissions, présences, emplois du temps et messages au même endroit.', chips: ['Élèves', 'Enseignants', 'Emplois du temps'] } },
    { img: 'ob-finance', icons: ['wallet', 'phone', 'receipt'],
      en: { kicker: 'Finance', title: '<b>Financial</b> Management', desc: 'Track fees, payments and financial records with live balances, instant receipts and Mobile Money.', chips: ['School fees', 'MTN MoMo · Orange Money', 'Receipts'] },
      fr: { kicker: 'Finances', title: 'Gestion <b>financière</b>', desc: 'Suivez frais, paiements et registres financiers avec soldes en temps réel, reçus instantanés et Mobile Money.', chips: ['Frais de scolarité', 'MTN MoMo · Orange Money', 'Reçus'] } },
    { img: 'ob-academic', icons: ['pen', 'chart', 'award'],
      en: { kicker: 'Academics', title: '<b>Academic</b> Management', desc: 'Handle examinations, marks and academic performance — from sequence marks to ranked report cards.', chips: ['Examinations', 'Marks', 'Report cards'] },
      fr: { kicker: 'Pédagogie', title: 'Gestion <b>académique</b>', desc: 'Gérez examens, notes et résultats scolaires — des notes de séquence aux bulletins avec classement.', chips: ['Examens', 'Notes', 'Bulletins'] } },
    { img: 'ob-future', icons: ['trend', 'bolt', 'spark'],
      en: { kicker: 'The future', title: 'The Future of <b>School Administration</b>', desc: 'Simplify and transform school operations with clear insight, smart automation and AI that works for you.', chips: ['Insights', 'Automation', 'AI assistant'] },
      fr: { kicker: 'L’avenir', title: 'L’avenir de <b>l’administration scolaire</b>', desc: 'Simplifiez et transformez la gestion de l’école grâce à des analyses claires, l’automatisation et une IA à votre service.', chips: ['Analyses', 'Automatisation', 'Assistant IA'] } }
  ];

  var lang = store.get(KEY_LANG) || ((navigator.language || 'en').toLowerCase().indexOf('fr') === 0 ? 'fr' : 'en');
  var T = function (k, vars) { var s = (I18N[lang] || I18N.en)[k] || I18N.en[k] || k; for (var v in (vars || {})) s = s.split('{' + v + '}').join(vars[v]); return s; };
  function applyI18n() {
    document.documentElement.lang = lang;
    document.querySelectorAll('[data-i18n]').forEach(function (el) { el.textContent = T(el.getAttribute('data-i18n')); });
    document.querySelectorAll('[data-app-audience]').forEach(function (el) { el.textContent = (APP.audience && APP.audience[lang]) || ''; });
    var lb = $('lang-btn'); if (lb) lb.textContent = lang === 'en' ? 'FR' : 'EN';
  }

  /* ---------- screens ---------- */
  var current = $('boot');
  function show(id) {
    var next = $(id);
    if (next === current) return;
    next.hidden = false;
    requestAnimationFrame(function () { requestAnimationFrame(function () { next.classList.add('is-active'); }); });
    var prev = current; current = next;
    if (prev) { prev.classList.remove('is-active'); setTimeout(function () { if (prev !== current) prev.hidden = true; }, 460); }
  }

  /* ---------- onboarding ---------- */
  var index = 0, track, dots = [], slides = [];
  function renderSlides() {
    track = $('track'); track.innerHTML = ''; var dotsEl = $('dots'); dotsEl.innerHTML = ''; dots = []; slides = [];
    SLIDES.forEach(function (s, i) {
      var c = s[lang] || s.en;
      var el = document.createElement('article');
      el.className = 'slide'; el.setAttribute('role', 'group'); el.setAttribute('aria-roledescription', 'slide'); el.setAttribute('aria-label', T('slide', { n: i + 1 }));
      el.innerHTML = '<div class="slide-photo"><img src="img/' + s.img + '.jpg" alt="" decoding="async"' + (i ? ' loading="lazy"' : '') + '></div>' +
        '<div class="slide-grid"></div><div class="slide-orb"></div>' +
        '<div class="slide-body glass">' +
          '<span class="slide-kicker rv"><i></i>' + c.kicker + '</span>' +
          '<h2 class="rv">' + c.title + '</h2>' +
          (c.sub ? '<div class="slide-sub rv">' + c.sub + '</div>' : '') +
          '<p class="desc rv">' + c.desc + '</p>' +
          '<div class="chips rv">' + c.chips.map(function (t, j) { return '<span class="chip"><svg viewBox="0 0 24 24">' + ICONS[s.icons[j]] + '</svg>' + t + '</span>'; }).join('') + '</div>' +
        '</div>';
      track.appendChild(el); slides.push(el);
      var d = document.createElement('button');
      d.className = 'dot'; d.type = 'button'; d.setAttribute('role', 'tab'); d.setAttribute('aria-label', T('slide', { n: i + 1 }));
      d.addEventListener('click', function () { go(i); });
      dotsEl.appendChild(d); dots.push(d);
    });
    go(index, true);
  }
  function go(i, instant) {
    index = Math.max(0, Math.min(SLIDES.length - 1, i));
    if (instant) track.classList.add('dragging');
    track.style.transform = 'translate3d(' + (-index * 100) + '%,0,0)';
    if (instant) { track.offsetWidth; track.classList.remove('dragging'); }
    slides.forEach(function (s, j) { s.classList.toggle('is-active', j === index); s.setAttribute('aria-hidden', j === index ? 'false' : 'true'); });
    dots.forEach(function (d, j) { d.classList.toggle('is-active', j === index); d.classList.toggle('done', j < index); d.setAttribute('aria-selected', j === index ? 'true' : 'false'); });
    $('count').textContent = '0' + (index + 1) + ' / 0' + SLIDES.length;
    $('ring').style.strokeDashoffset = String(182.2 * (1 - (index + 1) / SLIDES.length));
    var last = index === SLIDES.length - 1;
    $('onboarding').classList.toggle('is-last', last);
    $('next-btn').setAttribute('aria-label', last ? T('getStarted') : T('next'));
  }
  function finishOnboarding() { store.set(KEY_ONBOARDED, '1'); launch(); }

  function bindOnboarding() {
    $('next-btn').addEventListener('click', function () { index < SLIDES.length - 1 ? go(index + 1) : finishOnboarding(); });
    $('skip-btn').addEventListener('click', finishOnboarding);
    $('lang-btn').addEventListener('click', function () { lang = lang === 'en' ? 'fr' : 'en'; store.set(KEY_LANG, lang); applyI18n(); renderSlides(); });
    document.addEventListener('keydown', function (e) { if (current !== $('onboarding')) return; if (e.key === 'ArrowRight') go(index + 1); if (e.key === 'ArrowLeft') go(index - 1); });

    // Swipe: follow the finger, resist at the ends, settle by distance or flick velocity.
    var vp = $('viewport'), startX = 0, startY = 0, dx = 0, t0 = 0, active = false, horizontal = null;
    vp.addEventListener('pointerdown', function (e) { active = true; horizontal = null; startX = e.clientX; startY = e.clientY; dx = 0; t0 = Date.now(); });
    vp.addEventListener('pointermove', function (e) {
      if (!active) return;
      dx = e.clientX - startX; var dy = e.clientY - startY;
      if (horizontal === null && (Math.abs(dx) > 8 || Math.abs(dy) > 8)) { horizontal = Math.abs(dx) > Math.abs(dy); if (horizontal) { track.classList.add('dragging'); try { vp.setPointerCapture(e.pointerId); } catch (er) {} } }
      if (!horizontal) return;
      var atEdge = (index === 0 && dx > 0) || (index === SLIDES.length - 1 && dx < 0);
      var off = atEdge ? dx * 0.3 : dx;
      track.style.transform = 'translate3d(calc(' + (-index * 100) + '% + ' + off + 'px),0,0)';
    });
    function end() {
      if (!active) return; active = false;
      if (!horizontal) return;
      track.classList.remove('dragging');
      var w = vp.clientWidth || 1, v = Math.abs(dx) / Math.max(1, Date.now() - t0);
      if (dx < -w * 0.2 || (dx < -30 && v > 0.45)) go(index + 1);
      else if (dx > w * 0.2 || (dx > 30 && v > 0.45)) go(index - 1);
      else go(index);
    }
    vp.addEventListener('pointerup', end); vp.addEventListener('pointercancel', end);
  }

  /* ---------- launch: update check, then open the server ---------- */
  function entryUrl() {
    var base = APP.server.replace(/\/+$/, '') + '/' + APP.entry.replace(/^\/+/, '');
    var push = store.get('credora.push');
    return base + (base.indexOf('?') >= 0 ? '&' : '?') + 'lang=' + lang + (push ? '&push_device=' + encodeURIComponent(push) : '');
  }
  function openServer() { show('boot'); pushToken().then(function () { location.replace(entryUrl()); }); }

  /* Push notifications (only in builds that include Firebase): ask once, remember this phone's token.
     The token travels with the first page request; the server links it to whoever signs in. */
  function pushToken() {
    var P = window.Capacitor && window.Capacitor.Plugins && window.Capacitor.Plugins.PushNotifications;
    if (!P) return Promise.resolve(null);
    return new Promise(function (resolve) {
      var done = false;
      function finish(v) { if (!done) { done = true; resolve(v); } }
      setTimeout(function () { finish(store.get('credora.push')); }, 4000);
      try {
        P.addListener('registration', function (t) { if (t && t.value) store.set('credora.push', t.value); finish(t && t.value); });
        P.addListener('registrationError', function () { finish(store.get('credora.push')); });
        if (P.createChannel) P.createChannel({ id: 'credora_alerts', name: 'CREDORA', description: 'School and Connect alerts', importance: 4, visibility: 1, vibration: true }).catch(function () {});
        P.checkPermissions().then(function (s) { return s.receive === 'prompt' || s.receive === 'prompt-with-rationale' ? P.requestPermissions() : s; })
          .then(function (s) { if (s.receive === 'granted') P.register(); else finish(null); }).catch(function () { finish(null); });
      } catch (e) { finish(null); }
    });
  }
  function timeout(ms) { return new Promise(function (_, rej) { setTimeout(function () { rej(new Error('timeout')); }, ms); }); }

  function launch() {
    show('boot');
    var url = APP.server.replace(/\/+$/, '') + '/index.php?r=api/v1&endpoint=app&app=' + encodeURIComponent(APP.key) + '&build=' + APP.build;
    Promise.race([fetch(url, { cache: 'no-store', headers: { Accept: 'application/json' } }), timeout(12000)])
      .then(function (res) {
        if (!res.ok) return openServer(); // server reachable but no update info: carry on
        return res.json().then(function (info) {
          if (info && info.update_available && info.latest) return offerUpdate(info);
          openServer();
        }, openServer);
      })
      .catch(function () { show('offline'); });
  }

  function offerUpdate(info) {
    var required = !!info.update_required, v = info.latest.version;
    $('update-title').textContent = T(required ? 'updateRequired' : 'updateTitle');
    $('update-text').textContent = T(required ? 'updateTextRequired' : 'updateText', { v: v, app: APP.name });
    $('update-notes').textContent = info.latest.notes || '';
    $('later-btn').hidden = required;
    $('update-hint').hidden = true;
    $('update-btn').disabled = false;
    $('update-btn').onclick = function () {
      // The native shell hands file downloads to Android's download manager.
      location.href = info.latest.url;
      $('update-hint').hidden = false;
      $('update-btn').disabled = true;
      setTimeout(function () { $('update-btn').disabled = false; }, 8000);
    };
    $('later-btn').onclick = openServer;
    show('update');
  }

  $('retry-btn').addEventListener('click', launch);

  applyI18n();
  if (location.hash === '#offline') { show('offline'); return; }
  if (store.get(KEY_ONBOARDED) === '1') { launch(); return; }
  renderSlides(); bindOnboarding(); show('onboarding');
})();
