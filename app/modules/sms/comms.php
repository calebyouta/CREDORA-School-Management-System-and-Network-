<?php
/** Announcements to all users or selected audiences (SMS-FR-100, 095). */
require_sms();
$a = action();
$sid = sid();

function visible_audiences(): array
{
    return ['admin' => ['all', 'staff', 'teachers', 'parents', 'finance', 'class'], 'owner' => ['all', 'staff', 'teachers', 'parents', 'finance', 'class'], 'finance' => ['all', 'staff', 'finance'], 'teacher' => ['all', 'staff', 'teachers'], 'parent' => ['all', 'parents']][role()] ?? ['all'];
}

if (is_post() && $a === 'post') {
    csrf_check();
    require_perm('comms.announce');
    $aud = post('audience');
    $allowed = role() === 'finance' ? ['parents', 'all', 'staff'] : ['all', 'staff', 'teachers', 'parents', 'finance', 'class'];
    if (!in_array($aud, $allowed, true)) abort(400);
    $cls = $aud === 'class' ? (int)tfind('classes', int_in('class_id'))['id'] : null;
    $title = mb_substr((string)post('title'), 0, 200);
    $body = (string)post('body');
    if (!$title || !$body) { flash('error', t('Title and message are required.')); back(); }
    $id = insert('announcements', ['school_id' => $sid, 'title' => $title, 'body' => $body, 'audience' => $aud, 'class_id' => $cls, 'created_by' => uid()]);
    // Recipients
    $roleMap = ['all' => SMS_ROLES, 'staff' => ['admin', 'owner', 'finance', 'teacher'], 'teachers' => ['teacher'], 'parents' => ['parent'], 'finance' => ['finance']];
    if ($aud === 'class') {
        $ids = array_merge(
            array_column(all('SELECT DISTINCT g.user_id FROM student_guardians g JOIN students s ON s.id=g.student_id WHERE s.class_id=? AND g.verified=1', [$cls]), 'user_id'),
            array_column(all('SELECT DISTINCT teacher_id FROM teacher_assignments WHERE class_id=? AND (end_date IS NULL OR end_date>=CURDATE())', [$cls]), 'teacher_id'));
    } else {
        $roles = $roleMap[$aud];
        $ids = array_column(all('SELECT DISTINCT u.id FROM users u JOIN user_roles r ON r.user_id=u.id WHERE u.school_id=? AND u.status="active" AND r.role IN (' . in_list($roles) . ')', array_merge([$sid], $roles)), 'id');
    }
    $channels = array_values(array_intersect((array)($_POST['channels'] ?? []), ['email', 'sms']));
    if (in_array('sms', $channels, true) && !school_has('sms_alerts')) $channels = array_diff($channels, ['sms']);
    notify_many('sms', $ids, $title, mb_strimwidth($body, 0, 300, '…'), url('sms/comms', ['a' => 'view', 'id' => $id]), $channels);
    audit('comms.announcement', 'announcement', $id, 'success', ['audience' => $aud, 'recipients' => count($ids), 'channels' => $channels]);
    flash('success', t('Announcement published to :n recipient(s).', ['n' => count($ids)]));
    redirect(url('sms/comms'));
}

// Delivery log: every SMS / WhatsApp / push / e-mail the school sent, with its status
if ($a === 'log') {
    require_perm('settings.manage');
    $ch = in_array(get('ch'), ['sms', 'whatsapp', 'push', 'email'], true) ? get('ch') : '';
    $rows = all('SELECT * FROM notification_outbox WHERE school_id=?' . ($ch ? ' AND channel=?' : '') . ' ORDER BY id DESC LIMIT 200', $ch ? [$sid, $ch] : [$sid]);
    $stats = pairs("SELECT status, COUNT(*) FROM notification_outbox WHERE school_id=? AND created_at > NOW() - INTERVAL 30 DAY AND channel IN ('sms','whatsapp','push') GROUP BY status", [$sid]);
    sms_layout_start(t('Delivery log'), t('Text messages, WhatsApp and push notifications sent by the school'));
    echo '<div class="row g-3 mb-3">' . stat_tile(t('Sent (30 days)'), (int)($stats['sent'] ?? 0), 'send-check', 'success') . stat_tile(t('Test mode (logged)'), (int)($stats['logged'] ?? 0), 'journal-text', 'info') . stat_tile(t('Waiting'), (int)($stats['queued'] ?? 0) + (int)($stats['sending'] ?? 0), 'hourglass-split', 'warning') . stat_tile(t('Failed'), (int)($stats['failed'] ?? 0), 'x-octagon', 'danger') . '</div>';
    echo '<div class="d-flex flex-wrap gap-1 mb-2">';
    foreach (['' => t('All'), 'sms' => 'SMS', 'whatsapp' => 'WhatsApp', 'push' => t('Push'), 'email' => t('Email')] as $k => $l) echo '<a class="btn btn-sm ' . ($ch === $k ? 'btn-primary' : 'btn-light') . '" href="' . e(url('sms/comms', array_filter(['a' => 'log', 'ch' => $k]))) . '">' . e($l) . '</a>';
    echo '</div><div class="card shadow-sm"><div class="table-responsive"><table class="table table-sm align-middle mb-0"><thead><tr><th>' . e(t('Time')) . '</th><th>' . e(t('Channel')) . '</th><th>' . e(t('To')) . '</th><th>' . e(t('Message')) . '</th><th>' . e(t('Status')) . '</th></tr></thead><tbody>';
    foreach ($rows as $m) {
        $to = $m['channel'] === 'push' ? (string) val('SELECT name FROM users WHERE id=?', [$m['user_id']]) : preg_replace('/(?<=\d{3})\d(?=\d{2})/', '•', (string)$m['recipient']);
        echo '<tr><td class="small text-nowrap">' . e(fdate($m['created_at'], true)) . '</td><td><span class="chip">' . e($m['channel'] === 'whatsapp' ? 'WhatsApp' : strtoupper($m['channel'])) . '</span></td><td class="small">' . e($to) . '</td><td class="small">' . e(mb_strimwidth(trim($m['subject'] . ': ' . $m['body'], ': '), 0, 90, '…')) . '</td><td>' . badge($m['status'] === 'logged' ? 'draft' : $m['status']) . ($m['error'] ? '<div class="x-small text-danger">' . e($m['error']) . '</div>' : '') . '</td></tr>';
    }
    if (!$rows) echo '<tr><td colspan="5">' . empty_state(t('Nothing sent yet.'), 'send') . '</td></tr>';
    echo '</tbody></table></div></div>';
    sms_layout_end();
    exit;
}

$aud = visible_audiences();
$extra = '';
$args = array_merge([$sid], $aud);
if (role() === 'parent') {
    $classIds = array_column(all('SELECT DISTINCT class_id FROM students WHERE id IN (' . in_list(parent_child_ids()) . ')', parent_child_ids() ?: [0]), 'class_id');
    $extra = $classIds ? ' OR (audience="class" AND class_id IN (' . in_list($classIds) . '))' : '';
    $args = array_merge($args, $classIds);
    $aud = array_diff($aud, ['class']);
    $args = array_merge([$sid], $aud, $classIds);
} elseif (role() === 'teacher') {
    $classIds = teacher_class_ids();
    $extra = $classIds ? ' OR (audience="class" AND class_id IN (' . in_list($classIds) . '))' : '';
    $args = array_merge([$sid], $aud, $classIds);
}
if ($a === 'view') {
    $n = tfind('announcements', int_in('id'));
    if (!val('SELECT 1 FROM announcements WHERE id=' . (int)$n['id'] . ' AND school_id=? AND (audience IN (' . in_list($aud) . ')' . $extra . ')', $args)) {
        audit('security.announcement_denied', 'announcement', $n['id'], 'denied');
        abort(403);
    }
    sms_layout_start($n['title'], fdate($n['created_at'], true));
    echo '<div class="card shadow-sm"><div class="card-body"><div style="white-space:pre-wrap">' . e($n['body']) . '</div><div class="small text-muted mt-3">' . e((string)val('SELECT name FROM users WHERE id=?', [$n['created_by']])) . '</div></div></div>';
    sms_layout_end();
    exit;
}
$rows = all('SELECT n.*, u.name by_name, c.name cname FROM announcements n LEFT JOIN users u ON u.id=n.created_by LEFT JOIN classes c ON c.id=n.class_id WHERE n.school_id=? AND (audience IN (' . in_list($aud) . ')' . $extra . ') ORDER BY n.created_at DESC LIMIT 100', $args);
$draft = '';
if (can('comms.announce') && get('ai_topic')) {
    $r = ai_run('announcement', 'announcement', ['topic' => get('ai_topic'), 'school' => school()['name']]);
    $draft = $r['text'];
}
sms_layout_start(role() === 'parent' ? t('Notices') : t('Communications'));
echo '<div class="row g-3"><div class="' . (can('comms.announce') ? 'col-lg-7' : 'col-12') . '"><div class="card shadow-sm"><div class="list-group list-group-flush">';
foreach ($rows as $n) echo '<a class="list-group-item list-group-item-action" href="' . e(url('sms/comms', ['a' => 'view', 'id' => $n['id']])) . '"><div class="d-flex justify-content-between"><strong>' . e($n['title']) . '</strong><span class="small text-muted">' . e(ago($n['created_at'])) . '</span></div><div class="small text-muted">' . e(t(ucfirst($n['audience']))) . ($n['cname'] ? ' · ' . e($n['cname']) : '') . ' · ' . e($n['by_name']) . '</div><div class="small">' . e(mb_strimwidth($n['body'], 0, 160, '…')) . '</div></a>';
if (!$rows) echo empty_state(t('No announcements yet.'), 'megaphone');
echo '</div></div></div>';
if (can('comms.announce')) {
    $opts = role() === 'finance' ? ['parents' => t('Parents'), 'staff' => t('Staff'), 'all' => t('Everyone')] : ['all' => t('Everyone'), 'staff' => t('All staff'), 'teachers' => t('Teachers'), 'parents' => t('Parents'), 'finance' => t('Finance'), 'class' => t('One class (parents & teachers)')];
    echo '<div class="col-lg-5"><form method="post" action="' . e(url('sms/comms', ['a' => 'post'])) . '" class="card shadow-sm"><div class="card-body">' . csrf_field() . '<h2 class="h6">' . e(t('New announcement')) . '</h2><input class="form-control mb-2" name="title" placeholder="' . e(t('Title')) . '" required value="' . e(get('ai_topic', '')) . '"><textarea class="form-control mb-2" name="body" rows="6" placeholder="' . e(t('Message')) . '" required>' . e($draft) . '</textarea><div class="d-flex gap-2 mb-2"><select class="form-select form-select-sm" name="audience">' . sel($opts, 'all', false) . '</select><select class="form-select form-select-sm" name="class_id">' . sel(classes_list(), '', true, t('Class (if one class)')) . '</select></div><div class="mb-2 small"><label class="me-3"><input type="checkbox" name="channels[]" value="email" checked> ' . e(t('Email')) . '</label><label><input type="checkbox" name="channels[]" value="sms"' . (school_has('sms_alerts') ? '' : ' disabled') . '> SMS' . (school_has('sms_alerts') ? '' : ' (' . e(t('Professional plan')) . ')') . '</label></div><button class="btn btn-primary w-100">' . e(t('Publish')) . '</button></div></form>';
    echo '<form class="card shadow-sm mt-3" action="index.php"><div class="card-body d-flex gap-2"><input type="hidden" name="r" value="sms/comms"><input class="form-control form-control-sm" name="ai_topic" placeholder="' . e(t('Topic for an AI draft, e.g. PTA meeting Saturday')) . '"><button class="btn btn-sm btn-outline-primary text-nowrap"><i class="bi bi-stars"></i> ' . e(t('Draft')) . '</button></div></form></div>';
}
echo '</div>';
sms_layout_end();
