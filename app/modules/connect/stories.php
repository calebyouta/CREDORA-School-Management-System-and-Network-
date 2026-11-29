<?php
/** Stories: 24-hour photo/video/text status, viewers, replies (EC-FR-020..023). Full-screen viewer in the style of WhatsApp status. */
require_once __DIR__ . '/_lib.php';
$me = require_pu();
$uid = (int)$me['id'];
$a = action();
const STORY_COLOURS = ['#1F47C9', '#0F766E', '#7C3AED', '#BE123C', '#C2410C', '#15803D', '#0E7490', '#334155', '#A16207', '#DB2777'];

function story_visible(array $s, int $uid): bool
{
    if ((int)$s['user_id'] === $uid) return true;
    if (is_blocked_between($uid, (int)$s['user_id'])) return false;
    if (!$s['is_highlight'] && strtotime($s['expires_at']) < time()) return false;
    if ($s['audience'] === 'public') return true;
    return is_connected($uid, (int)$s['user_id']);
}

if (is_post()) {
    csrf_check();
    if ($a === 'create') {
        $media = null;
        try { $media = handle_upload('media', 'stories', ['jpg', 'jpeg', 'png', 'webp', 'gif', 'mp4', 'webm']); } catch (RuntimeException $e) { flash('error', $e->getMessage()); back(); }
        $caption = mb_substr(trim((string)post('caption')), 0, 300);
        if (!$media && $caption === '') { flash('error', t('Add a photo, a video or some text.')); back(); }
        $bg = in_array(post('bg'), STORY_COLOURS, true) ? post('bg') : '#1F47C9';
        $id = insert('stories', ['user_id' => $uid, 'kind' => $media ? (str_starts_with($media['mime'], 'video/') ? 'video' : 'photo') : 'text', 'media_path' => $media['path'] ?? null, 'caption' => $caption, 'bg_color' => $bg, 'audience' => post('audience') === 'connections' ? 'connections' : 'public', 'allow_replies' => post('allow_replies') === '0' ? 0 : 1, 'expires_at' => date('Y-m-d H:i:s', time() + 86400)]);
        audit('connect.story_create', 'story', $id);
        redirect(url('connect/stories'));
    }
    $s = one('SELECT * FROM stories WHERE id=?', [int_in('id')]);
    if (!$s) abort(404);
    if ($a === 'seen') {
        if (story_visible($s, $uid) && (int)$s['user_id'] !== $uid) q('INSERT IGNORE INTO story_views (story_id, user_id) VALUES (?,?)', [$s['id'], $uid]);
        http_response_code(204);
        exit;
    }
    if ($a === 'highlight' || $a === 'delete') {
        if ((int)$s['user_id'] !== $uid) abort(403);
        if ($a === 'delete') { q('DELETE FROM story_views WHERE story_id=?', [$s['id']]); q('DELETE FROM stories WHERE id=?', [$s['id']]); redirect(url('connect/stories')); }
        update('stories', ['is_highlight' => $s['is_highlight'] ? 0 : 1], 'id=?', [$s['id']]);
        back();
    }
    if ($a === 'reply' || $a === 'react') {
        if (!story_visible($s, $uid) || !$s['allow_replies']) abort(403);
        if ($a === 'react') {
            $r = mb_substr((string)post('r'), 0, 4);
            q('INSERT INTO story_views (story_id, user_id, reaction) VALUES (?,?,?) ON DUPLICATE KEY UPDATE reaction=VALUES(reaction)', [$s['id'], $uid, $r]);
            notify('platform', (int)$s['user_id'], t(':n reacted to your story', ['n' => $me['name']]), $r, url('connect/stories', ['a' => 'view', 'user' => $s['user_id']]));
        } else {
            $body = trim((string)post('body'));
            if ($body !== '') {
                require_once __DIR__ . '/_messaging.php';
                $cid = dm_conversation($uid, (int)$s['user_id']);
                insert('p_messages', ['conversation_id' => $cid, 'user_id' => $uid, 'body' => '↪ ' . t('Story reply') . ': ' . mb_substr($body, 0, 2000)]);
                update('p_conversations', ['updated_at' => date('Y-m-d H:i:s')], 'id=?', [$cid]);
            }
        }
        if (($_SERVER['HTTP_X_REQUESTED_WITH'] ?? '') === 'fetch') { http_response_code(204); exit; }
        back();
    }
}

/* ---------- Create (full screen, text or photo/video) ---------- */
if ($a === 'new') {
    html_head(t('New story'), cx_head());
    ?>
<body class="cx-story-page">
<form method="post" enctype="multipart/form-data" action="<?= e(url('connect/stories', ['a' => 'create'])) ?>" class="sc" id="sc" style="--bg:<?= STORY_COLOURS[0] ?>"><?= csrf_field() ?>
  <input type="hidden" name="bg" value="<?= STORY_COLOURS[0] ?>">
  <header class="sc-top">
    <a class="sv-icon" href="<?= e(url('connect/stories')) ?>" aria-label="<?= e(t('Close')) ?>"><i class="bi bi-x-lg"></i></a>
    <div class="sc-modes" role="tablist">
      <button type="button" class="on" data-mode="text" role="tab"><i class="bi bi-fonts"></i> <?= e(t('Text')) ?></button>
      <label class="sc-mode-photo" role="tab"><i class="bi bi-camera-fill"></i> <?= e(t('Photo/video')) ?><input type="file" name="media" accept="image/*,video/mp4,video/webm" hidden></label>
    </div>
    <button type="button" class="sv-icon" id="sc-colour" aria-label="<?= e(t('Change colour')) ?>"><i class="bi bi-palette-fill"></i></button>
  </header>
  <div class="sc-stage">
    <textarea class="sc-text" name="caption" maxlength="300" placeholder="<?= e(t('Type a status')) ?>" aria-label="<?= e(t('Type a status')) ?>"></textarea>
    <div class="sc-media" hidden><img alt=""><video playsinline muted loop></video></div>
  </div>
  <footer class="sc-bottom">
    <input class="sc-caption" type="text" maxlength="300" placeholder="<?= e(t('Add a caption…')) ?>" hidden>
    <div class="sc-opts">
      <select name="audience" aria-label="<?= e(t('Who can see this')) ?>"><option value="public">🌐 <?= e(t('Everyone')) ?></option><option value="connections">👥 <?= e(t('My connections')) ?></option></select>
      <select name="allow_replies" aria-label="<?= e(t('Replies')) ?>"><option value="1">💬 <?= e(t('Replies on')) ?></option><option value="0">🔕 <?= e(t('Replies off')) ?></option></select>
    </div>
    <button class="sc-send" aria-label="<?= e(t('Share story')) ?>"><i class="bi bi-send-fill"></i></button>
  </footer>
</form>
<script>
(function () {
  var f = document.getElementById('sc'), colours = <?= json_encode(STORY_COLOURS) ?>, ci = 0;
  var text = f.querySelector('.sc-text'), cap = f.querySelector('.sc-caption'), media = f.querySelector('.sc-media'), file = f.querySelector('input[type=file]');
  document.getElementById('sc-colour').addEventListener('click', function () { ci = (ci + 1) % colours.length; f.style.setProperty('--bg', colours[ci]); f.bg.value = colours[ci]; });
  function fit() { var n = text.value.length; text.style.fontSize = n < 40 ? '2.1rem' : n < 90 ? '1.6rem' : n < 160 ? '1.3rem' : '1.05rem'; }
  text.addEventListener('input', fit);
  f.querySelector('[data-mode=text]').addEventListener('click', function () { file.value = ''; f.classList.remove('photo'); media.hidden = true; text.hidden = false; cap.hidden = true; this.classList.add('on'); text.focus(); });
  file.addEventListener('change', function () {
    var x = file.files[0]; if (!x) return;
    var u = URL.createObjectURL(x), isV = /^video\//.test(x.type);
    media.querySelector('img').hidden = isV; media.querySelector('video').hidden = !isV;
    if (isV) { media.querySelector('video').src = u; media.querySelector('video').play(); } else media.querySelector('img').src = u;
    f.classList.add('photo'); media.hidden = false; text.hidden = true; cap.hidden = false; cap.value = text.value; f.querySelector('[data-mode=text]').classList.remove('on'); cap.focus();
  });
  f.addEventListener('submit', function (e) {
    if (f.classList.contains('photo')) text.value = cap.value;
    if (!text.value.trim() && !file.files.length) { e.preventDefault(); text.focus(); return; }
    f.querySelector('.sc-send').disabled = true; f.querySelector('.sc-send').innerHTML = '<span class="spinner-border spinner-border-sm"></span>';
  });
  text.focus();
})();
</script>
<?php html_foot(); exit;
}

/* ---------- Viewer (full screen) ---------- */
if ($a === 'view') {
    $owner = one('SELECT * FROM platform_users WHERE id=?', [int_in('user')]);
    if (!$owner) abort(404);
    $list = array_values(array_filter(all('SELECT * FROM stories WHERE user_id=? AND (expires_at>NOW() OR is_highlight=1) ORDER BY created_at', [$owner['id']]), fn($s) => story_visible($s, $uid)));
    if (!$list) { flash('info', t('No active stories.')); redirect(url('connect/stories')); }
    $mine = (int)$owner['id'] === $uid;
    $seen = $mine ? [] : array_map('intval', array_column(all('SELECT story_id FROM story_views WHERE user_id=? AND story_id IN (' . in_list(array_column($list, 'id')) . ')', array_merge([$uid], array_column($list, 'id'))), 'story_id'));
    $start = 0;
    foreach ($list as $k => $s) if (!in_array((int)$s['id'], $seen, true)) { $start = $k; break; }
    if (get('i') !== null) $start = max(0, min(count($list) - 1, int_in('i')));
    // Continue with the next person who has unseen stories, as WhatsApp does
    $next = null;
    $tray = story_tray($uid, 50);
    $pos = array_search((int)$owner['id'], array_map('intval', array_column($tray, 'user_id')), true);
    foreach (array_slice($tray, $pos === false ? 0 : $pos + 1) as $t) if ($t['unseen'] > 0 && (int)$t['user_id'] !== $uid) { $next = url('connect/stories', ['a' => 'view', 'user' => $t['user_id']]); break; }
    $photo = user_photo((int)$owner['id']);
    html_head(t('Stories'), cx_head());
    ?>
<body class="cx-story-page">
<div class="sv" id="sv" data-start="<?= $start ?>" data-next="<?= e($next ?? '') ?>" data-close="<?= e(url('connect/stories')) ?>" data-seen-url="<?= e(url('connect/stories', ['a' => 'seen'])) ?>" data-mine="<?= $mine ? 1 : 0 ?>">
  <form id="sv-csrf" hidden><?= csrf_field() ?></form>
  <div class="sv-bars"><?php foreach ($list as $s): ?><span><i></i></span><?php endforeach; ?></div>
  <header class="sv-head">
    <a class="sv-icon" href="<?= e(url('connect/stories')) ?>" aria-label="<?= e(t('Back')) ?>" data-close><i class="bi bi-arrow-left"></i></a>
    <a href="<?= e(url('connect/profile', ['id' => $owner['id']])) ?>"><?= avatar($photo, $owner['name'], 38) ?></a>
    <div class="sv-who"><strong><?= $mine ? e(t('My status')) : e($owner['name']) ?></strong><small class="sv-time"></small></div>
    <button type="button" class="sv-icon" data-pause aria-label="<?= e(t('Pause')) ?>"><i class="bi bi-pause-fill"></i></button>
    <?php if ($mine): ?>
    <div class="dropdown"><button class="sv-icon" data-bs-toggle="dropdown" aria-label="<?= e(t('More')) ?>"><i class="bi bi-three-dots-vertical"></i></button>
      <ul class="dropdown-menu dropdown-menu-end"><?php foreach ($list as $k => $s): ?><li class="sv-menu-item" data-k="<?= $k ?>" hidden><?= post_button(url('connect/stories', ['a' => 'highlight']), '<i class="bi bi-star me-2"></i>' . e($s['is_highlight'] ? t('Remove highlight') : t('Save as highlight')), 'dropdown-item', '', ['id' => $s['id']]) ?></li><li class="sv-menu-item" data-k="<?= $k ?>" hidden><?= post_button(url('connect/stories', ['a' => 'delete']), '<i class="bi bi-trash me-2"></i>' . e(t('Delete')), 'dropdown-item text-danger', t('Delete this story?'), ['id' => $s['id']]) ?></li><?php endforeach; ?></ul></div>
    <?php else: ?>
    <div class="dropdown"><button class="sv-icon" data-bs-toggle="dropdown" aria-label="<?= e(t('More')) ?>"><i class="bi bi-three-dots-vertical"></i></button>
      <ul class="dropdown-menu dropdown-menu-end"><li><a class="dropdown-item" href="<?= e(url('connect/profile', ['id' => $owner['id']])) ?>"><i class="bi bi-person me-2"></i><?= e(t('View profile')) ?></a></li><li><?= post_button(url('connect/network', ['a' => 'mute']), '<i class="bi bi-eye-slash me-2"></i>' . e(t('Mute')), 'dropdown-item', '', ['id' => $owner['id']]) ?></li></ul></div>
    <?php endif; ?>
  </header>

  <div class="sv-stage">
    <?php foreach ($list as $k => $s): ?>
      <div class="sv-item" data-id="<?= (int)$s['id'] ?>" data-kind="<?= e($s['kind']) ?>" data-time="<?= e(ago($s['created_at'])) ?>" data-replies="<?= (int)$s['allow_replies'] ?>">
        <?php if ($s['kind'] === 'photo'): ?>
          <div class="sv-blur" style="background-image:url(<?= e(file_url($s['media_path'])) ?>)"></div><img src="<?= e(file_url($s['media_path'])) ?>" alt="" <?= $k === $start ? '' : 'loading="lazy"' ?>>
        <?php elseif ($s['kind'] === 'video'): ?>
          <video src="<?= e(file_url($s['media_path'])) ?>" playsinline preload="metadata"></video>
        <?php else: ?>
          <div class="sv-text" style="background:<?= e($s['bg_color'] ?: '#1F47C9') ?>"><p style="font-size:<?= mb_strlen((string)$s['caption']) < 40 ? '2rem' : (mb_strlen((string)$s['caption']) < 120 ? '1.5rem' : '1.15rem') ?>"><?= nl2br(e($s['caption'])) ?></p></div>
        <?php endif; ?>
        <?php if ($s['kind'] !== 'text' && $s['caption']): ?><div class="sv-caption"><?= e($s['caption']) ?></div><?php endif; ?>
      </div>
    <?php endforeach; ?>
    <button type="button" class="sv-tap prev" aria-label="<?= e(t('Previous')) ?>"></button>
    <button type="button" class="sv-tap next" aria-label="<?= e(t('Next')) ?>"></button>
  </div>

  <footer class="sv-foot">
    <?php if ($mine): ?>
      <button type="button" class="sv-views" data-bs-toggle="offcanvas" data-bs-target="#sv-viewers"><i class="bi bi-eye-fill"></i> <span class="sv-view-count">0</span></button>
    <?php else: ?>
      <div class="sv-reacts"><?php foreach (['❤️', '👏', '😂', '😮', '🙏', '🔥'] as $r): ?><button type="button" data-react="<?= $r ?>"><?= $r ?></button><?php endforeach; ?></div>
      <form class="sv-reply" data-reply-url="<?= e(url('connect/stories', ['a' => 'reply'])) ?>" data-react-url="<?= e(url('connect/stories', ['a' => 'react'])) ?>">
        <input name="body" placeholder="<?= e(t('Reply…')) ?>" autocomplete="off" aria-label="<?= e(t('Reply')) ?>"><button aria-label="<?= e(t('Send')) ?>"><i class="bi bi-send-fill"></i></button>
      </form>
      <div class="sv-noreply" hidden><?= e(t('Replies are turned off for this story.')) ?></div>
    <?php endif; ?>
    <div class="sv-toast" hidden><?= e(t('Sent')) ?></div>
  </footer>

  <?php if ($mine): ?>
  <div class="offcanvas offcanvas-bottom sv-sheet" tabindex="-1" id="sv-viewers" aria-labelledby="sv-vt">
    <div class="offcanvas-header"><h2 class="offcanvas-title h6" id="sv-vt"><?= e(t('Viewed by')) ?></h2><button type="button" class="btn-close" data-bs-dismiss="offcanvas" aria-label="<?= e(t('Close')) ?>"></button></div>
    <div class="offcanvas-body pt-0">
      <?php foreach ($list as $k => $s): $vw = all('SELECT v.*, u.name FROM story_views v JOIN platform_users u ON u.id=v.user_id WHERE v.story_id=? ORDER BY v.viewed_at DESC', [$s['id']]); ?>
        <div class="sv-viewer-list" data-k="<?= $k ?>" data-n="<?= count($vw) ?>" hidden>
          <?php foreach ($vw as $v): ?><a class="cx-rail-item" href="<?= e(url('connect/profile', ['id' => $v['user_id']])) ?>"><?= avatar(user_photo((int)$v['user_id']), $v['name'], 40) ?><span><strong><?= e($v['name']) ?></strong><small><?= e(ago($v['viewed_at'])) ?></small></span><span class="fs-4 ms-auto"><?= e($v['reaction']) ?></span></a><?php endforeach; ?>
          <?php if (!$vw): ?><p class="text-muted small"><?= e(t('No views yet.')) ?></p><?php endif; ?>
        </div>
      <?php endforeach; ?>
    </div>
  </div>
  <?php endif; ?>
</div>
<script src="<?= e(asset('js/stories.js')) ?>" defer></script>
<?php html_foot(); exit;
}

/* ---------- Status list ---------- */
$tray = story_tray($uid, 60);
$mineRow = null; $recent = []; $viewed = [];
foreach ($tray as $t) {
    if ((int)$t['user_id'] === $uid) $mineRow = $t;
    elseif ($t['unseen'] > 0) $recent[] = $t;
    else $viewed[] = $t;
}
$ring = function (array $t): string {
    // Segmented ring like WhatsApp: one arc per story, grey once seen
    $n = max(1, (int)$t['n']); $unseen = (int)$t['unseen']; $gap = $n > 1 ? 4 : 0; $seg = 360 / $n; $stops = [];
    for ($k = 0; $k < $n; $k++) { $c = $k >= $n - $unseen ? 'var(--cx-ring)' : '#B0B3B8'; $a0 = round($k * $seg + $gap / 2, 2); $a1 = round(($k + 1) * $seg - $gap / 2, 2); $stops[] = "transparent " . round($k * $seg, 2) . "deg {$a0}deg, $c {$a0}deg {$a1}deg"; }
    return 'background:conic-gradient(' . implode(', ', $stops) . ', transparent ' . round(360 - $gap / 2, 2) . 'deg 360deg)';
};
connect_layout_start(t('Stories'));
?>
<div class="cx-narrow">
  <h1 class="cx-page-title"><?= e(t('Stories')) ?></h1>
  <div class="cx-card cx-status">
    <div class="cx-status-row">
      <a class="cx-status-av" href="<?= e($mineRow ? url('connect/stories', ['a' => 'view', 'user' => $uid]) : url('connect/stories', ['a' => 'new'])) ?>">
        <span class="cx-status-ring"<?= $mineRow ? ' style="' . $ring($mineRow) . '"' : '' ?>><?= avatar(user_photo($uid), $me['name'], 52) ?></span>
        <?php if (!$mineRow): ?><span class="cx-status-plus"><i class="bi bi-plus"></i></span><?php endif; ?>
      </a>
      <a class="cx-status-txt" href="<?= e($mineRow ? url('connect/stories', ['a' => 'view', 'user' => $uid]) : url('connect/stories', ['a' => 'new'])) ?>"><strong><?= e(t('My status')) ?></strong><small><?= $mineRow ? e(t(':n updates · :t', ['n' => $mineRow['n'], 't' => ago($mineRow['created_at'])])) : e(t('Tap to add a status update')) ?></small></a>
      <a class="cx-round" href="<?= e(url('connect/stories', ['a' => 'new'])) ?>" aria-label="<?= e(t('New story')) ?>"><i class="bi bi-pencil-fill"></i></a>
      <a class="cx-round" href="<?= e(url('connect/stories', ['a' => 'new'])) ?>#photo" aria-label="<?= e(t('Photo/video')) ?>"><i class="bi bi-camera-fill"></i></a>
    </div>
    <?php foreach ([[t('Recent updates'), $recent], [t('Viewed updates'), $viewed]] as [$h, $rows]): if (!$rows) continue; ?>
      <div class="cx-status-h"><?= e($h) ?></div>
      <?php foreach ($rows as $t): ?>
        <a class="cx-status-row" href="<?= e(url('connect/stories', ['a' => 'view', 'user' => $t['user_id']])) ?>">
          <span class="cx-status-av"><span class="cx-status-ring" style="<?= $ring($t) ?>"><?= avatar(user_photo((int)$t['user_id']), $t['name'], 52) ?></span></span>
          <span class="cx-status-txt"><strong><?= e($t['name']) ?></strong><small><?= e(ago($t['created_at'])) ?></small></span>
        </a>
      <?php endforeach; ?>
    <?php endforeach; ?>
    <?php if (!$recent && !$viewed): ?><p class="text-muted small px-3 pb-3 mb-0"><?= e(t('No updates from your network yet. Connect with more teachers to see their stories.')) ?></p><?php endif; ?>
  </div>
</div>
<?php connect_layout_end();
