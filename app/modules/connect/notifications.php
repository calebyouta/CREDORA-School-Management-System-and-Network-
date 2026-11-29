<?php
/** Connect notifications. */
$me = require_pu();
if (is_post()) { csrf_check(); q('UPDATE notifications SET read_at=NOW() WHERE user_kind="platform" AND user_id=? AND read_at IS NULL', [$me['id']]); redirect(url('connect/notifications')); }
if ($id = int_in('open')) {
    $n = one('SELECT * FROM notifications WHERE id=? AND user_kind="platform" AND user_id=?', [$id, $me['id']]);
    if ($n) { q('UPDATE notifications SET read_at=COALESCE(read_at, NOW()) WHERE id=?', [$id]); if ($n['link'] && str_starts_with($n['link'], 'index.php')) redirect($n['link']); }
    redirect(url('connect/notifications'));
}
$rows = all('SELECT * FROM notifications WHERE user_kind="platform" AND user_id=? ORDER BY created_at DESC LIMIT 100', [$me['id']]);
connect_layout_start(t('Notifications'));
echo '<div class="text-end mb-2">' . post_button(url('connect/notifications'), e(t('Mark all as read')), 'btn-sm btn-light') . '</div><div class="card shadow-sm"><div class="list-group list-group-flush">';
foreach ($rows as $n) echo '<a class="list-group-item list-group-item-action' . ($n['read_at'] ? '' : ' fw-semibold') . '" href="' . e(url('connect/notifications', ['open' => $n['id']])) . '"><div class="d-flex justify-content-between"><span>' . e($n['title']) . '</span><span class="small text-muted fw-normal">' . e(ago($n['created_at'])) . '</span></div><div class="small text-muted fw-normal">' . e($n['body']) . '</div></a>';
if (!$rows) echo empty_state(t('You are all caught up.'), 'bell');
echo '</div></div>';
connect_layout_end();
