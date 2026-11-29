// CREDORA Connect: composer dialog (media preview, post type presets), reaction picker on touch.
(function () {
  function ready(fn) { if (document.readyState !== 'loading') fn(); else document.addEventListener('DOMContentLoaded', fn); }
  ready(function () {
    // Composer: buttons on the card preset the dialog (open file picker, poll, achievement)
    document.querySelectorAll('.cx-compose').forEach(function (card) {
      var btn = card.querySelector('[data-bs-target]');
      if (!btn) return;
      var modal = document.querySelector(btn.getAttribute('data-bs-target'));
      if (!modal) return;
      var form = modal.querySelector('form'), kind = form.querySelector('[data-kind-select]'), poll = form.querySelector('.cx-compose-poll');
      var file = form.querySelector('input[type=file][name=media]'), prev = form.querySelector('.cx-compose-preview');
      var pending = null;
      card.querySelectorAll('[data-kind],[data-pick]').forEach(function (b) {
        b.addEventListener('click', function () { pending = b.dataset.kind ? { kind: b.dataset.kind } : { pick: true }; });
      });
      function syncKind() { poll.hidden = kind.value !== 'poll'; }
      kind.addEventListener('change', syncKind);
      modal.addEventListener('shown.bs.modal', function () {
        if (pending && pending.kind) { kind.value = pending.kind; syncKind(); }
        if (pending && pending.pick) file.click();
        pending = null;
        form.querySelector('textarea').focus();
      });
      file.addEventListener('change', function () {
        var f = file.files[0];
        var img = prev.querySelector('img'), vid = prev.querySelector('video'), name = prev.querySelector('.cx-compose-file');
        img.hidden = vid.hidden = true; name.textContent = '';
        if (!f) { prev.hidden = true; return; }
        var u = URL.createObjectURL(f);
        if (/^image\//.test(f.type)) { img.src = u; img.hidden = false; }
        else if (/^video\//.test(f.type)) { vid.src = u; vid.hidden = false; }
        else name.innerHTML = '<i class="bi bi-file-earmark-text"></i> ' + f.name.replace(/[<>&]/g, '');
        prev.hidden = false;
      });
      prev.querySelector('.cx-compose-clear').addEventListener('click', function () { file.value = ''; file.dispatchEvent(new Event('change')); });
      var lt = form.querySelector('[data-toggle-link]');
      if (lt) lt.addEventListener('click', function () { var l = form.querySelector('input[name=link_url]'); l.hidden = !l.hidden; if (!l.hidden) l.focus(); });
      form.addEventListener('submit', function () { var b = form.querySelector('.modal-footer .btn-primary'); b.disabled = true; b.innerHTML = '<span class="spinner-border spinner-border-sm"></span>'; });
      if (card.dataset.autoopen && window.bootstrap) bootstrap.Modal.getOrCreateInstance(modal).show();
    });

    // Reactions: hover opens the picker on desktop; on touch, press and hold the Like button
    document.querySelectorAll('.cx-react-wrap').forEach(function (w) {
      var main = w.querySelector(':scope > form button'), t = 0, opened = false;
      if (!main) return;
      main.addEventListener('touchstart', function () { opened = false; t = setTimeout(function () { opened = true; w.classList.add('open'); }, 380); }, { passive: true });
      main.addEventListener('touchend', function (e) { clearTimeout(t); if (opened) e.preventDefault(); });
      main.addEventListener('touchmove', function () { clearTimeout(t); }, { passive: true });
      main.addEventListener('contextmenu', function (e) { e.preventDefault(); });
    });
    document.addEventListener('click', function (e) { if (!e.target.closest('.cx-react-wrap')) document.querySelectorAll('.cx-react-wrap.open').forEach(function (w) { w.classList.remove('open'); }); });
  });
})();
