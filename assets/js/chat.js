// CREDORA Connect live chat: send without reloading, fetch new messages, typing indicator, presence.
(function () {
  var box = document.querySelector('.cx-chat');
  if (!box) return;
  var body = document.getElementById('chat-body'), form = document.getElementById('composer');
  var ta = form.querySelector('textarea'), file = form.querySelector('input[type=file]'), csrf = form.querySelector('input[name=_csrf]').value;
  var last = parseInt(box.dataset.last, 10) || 0, busy = false, timer = 0, typingSent = 0;
  var typingLabel = box.querySelector('[data-typing-label]'), seen = box.querySelector('[data-seen]'), presence = box.querySelector('[data-presence]');

  function atBottom() { return body.scrollHeight - body.scrollTop - body.clientHeight < 80; }
  function toBottom() { body.scrollTop = body.scrollHeight; }
  toBottom();

  function poll() {
    if (busy) return;
    busy = true;
    var stick = atBottom();
    fetch(box.dataset.poll + '&after=' + last, { credentials: 'same-origin', headers: { 'X-Requested-With': 'fetch' }, cache: 'no-store' })
      .then(function (r) { return r.json(); })
      .then(function (j) {
        if (j.html) {
          var empty = body.querySelector('.cx-chat-empty'); if (empty) empty.remove();
          var tmp = document.createElement('div'); tmp.innerHTML = j.html;
          Array.prototype.forEach.call(tmp.children, function (n) { if (!body.querySelector('.cx-msg[data-id="' + n.dataset.id + '"]')) body.appendChild(n); });
          if (stick) toBottom();
        }
        last = Math.max(last, j.last || 0);
        typingLabel.textContent = j.typing || '';
        if (seen) seen.hidden = !j.seen;
        if (presence && j.presence) presence.textContent = j.presence;
      }).catch(function () {}).then(function () { busy = false; });
  }
  function schedule() { clearInterval(timer); timer = setInterval(poll, document.hidden ? 15000 : 3000); }
  document.addEventListener('visibilitychange', function () { schedule(); if (!document.hidden) poll(); });
  schedule();

  // Grow the textarea; Enter sends, Shift+Enter adds a line
  function grow() { ta.style.height = 'auto'; ta.style.height = Math.min(140, ta.scrollHeight) + 'px'; }
  ta.addEventListener('input', function () {
    grow();
    if (Date.now() - typingSent > 3000 && ta.value.trim()) {
      typingSent = Date.now();
      var fd = new FormData(); fd.append('_csrf', csrf); fd.append('id', box.dataset.id);
      fetch(box.dataset.typing, { method: 'POST', body: fd, credentials: 'same-origin', headers: { 'X-Requested-With': 'fetch' } }).catch(function () {});
    }
  });
  ta.addEventListener('keydown', function (e) {
    if (e.key === 'Enter' && !e.shiftKey && !e.isComposing && window.matchMedia('(pointer:fine)').matches) { e.preventDefault(); form.requestSubmit(); }
  });

  form.addEventListener('submit', function (e) {
    if (file.files.length) return; // attachments: normal upload
    e.preventDefault();
    var text = ta.value.trim();
    if (!text) return;
    var fd = new FormData(form);
    ta.value = ''; grow(); ta.focus();
    // Show it straight away; the poll brings the stored copy
    var tmp = document.createElement('div');
    tmp.className = 'cx-msg mine pending';
    var b = document.createElement('div'); b.className = 'cx-msg-b'; var t = document.createElement('div'); t.className = 'cx-msg-t'; t.textContent = text; b.appendChild(t); tmp.appendChild(b);
    body.appendChild(tmp); toBottom();
    fetch(box.dataset.send, { method: 'POST', body: fd, credentials: 'same-origin', headers: { 'X-Requested-With': 'fetch' } })
      .then(function (r) { return r.json(); })
      .then(function (j) { if (j && j.id) tmp.dataset.id = j.id; tmp.classList.remove('pending'); if (j && j.id) { tmp.remove(); } poll(); })
      .catch(function () { tmp.classList.add('failed'); tmp.title = 'Not sent — tap Send again'; ta.value = text; });
    var r = form.querySelector('.cx-chat-reply'); if (r) { r.remove(); form.querySelector('input[name=reply_to]').value = 0; }
  });
  file.addEventListener('change', function () { if (file.files.length) form.submit(); });
})();
