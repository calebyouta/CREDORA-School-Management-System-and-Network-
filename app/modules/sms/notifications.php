<?php
/** In-app notifications for SMS users. */
require_sms();
if (is_post()) {
    csrf_check();
    q('UPDATE notifications SET read_at=NOW() WHERE user_kind="sms" AND user_id=? AND read_at IS NULL', [uid()]);
    redirect(url('sms/notifications'));
}
if ($id = int_in('open')) {
    $n = one('SELECT * FROM notifications WHERE id=? AND user_kind="sms" AND user_id=?', [$id, uid()]);
    if ($n) {
        q('UPDATE notifications SET read_at=COALESCE(read_at, NOW()) WHERE id=?', [$id]);
        if ($n['link'] && str_starts_with($n['link'], 'index.php')) redirect($n['link']);
    }
    redirect(url('sms/notifications'));
}
$rows = all('SELECT * FROM notifications WHERE user_kind="sms" AND user_id=? ORDER BY created_at DESC LIMIT 100', [uid()]);
sms_layout_start(t('Notifications'));
echo '<div class="text-end mb-2">' . post_button(url('sms/notifications'), e(t('Mark all as read')), 'btn-sm btn-light') . '</div><div class="card shadow-sm"><div class="list-group list-group-flush">';
foreach ($rows as $n) echo '<a class="list-group-item list-group-item-action' . ($n['read_at'] ? '' : ' fw-semibold') . '" href="' . e(url('sms/notifications', ['open' => $n['id']])) . '"><div class="d-flex justify-content-between"><span>' . e($n['title']) . '</span><span class="small text-muted fw-normal">' . e(ago($n['created_at'])) . '</span></div><div class="small text-muted fw-normal">' . e($n['body']) . '</div></a>';
if (!$rows) echo empty_state(t('You are all caught up.'), 'bell');
echo '</div></div>';
sms_layout_end();
