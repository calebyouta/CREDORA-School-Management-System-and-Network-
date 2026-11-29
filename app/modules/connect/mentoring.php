<?php
/** Mentoring: experienced teachers offer mentoring; newer teachers request it; accepted pairs get a private chat. */
require_once __DIR__ . '/_lib.php';
require_once __DIR__ . '/_messaging.php';
$me = require_pu(['teacher']);
$uid = (int)$me['id'];
$a = action();

if (is_post()) {
    csrf_check();
    if ($a === 'offer') {
        update('teacher_profiles', ['is_mentor' => post('is_mentor') ? 1 : 0, 'mentor_topics' => mb_substr(trim((string)post('mentor_topics')), 0, 255) ?: null], 'user_id=?', [$uid]);
        flash('success', post('is_mentor') ? t('You are now listed as a mentor. Thank you!') : t('You are no longer listed as a mentor.'));
        redirect(url('connect/mentoring', ['tab' => 'mine']));
    }
    if ($a === 'request') {
        $mentor = int_in('mentor');
        if ($mentor === $uid || !val('SELECT is_mentor FROM teacher_profiles WHERE user_id=?', [$mentor]) || is_blocked_between($uid, $mentor)) abort(403);
        $msg = mb_substr(trim((string)post('message')), 0, 500);
        $ex = one('SELECT * FROM mentorships WHERE mentor_id=? AND mentee_id=?', [$mentor, $uid]);
        if ($ex && in_array($ex['status'], ['pending', 'accepted'], true)) { flash('info', t('You already asked this mentor.')); back(); }
        if ($ex) update('mentorships', ['status' => 'pending', 'message' => $msg, 'created_at' => date('Y-m-d H:i:s'), 'responded_at' => null], 'id=?', [$ex['id']]);
        else insert('mentorships', ['mentor_id' => $mentor, 'mentee_id' => $uid, 'message' => $msg]);
        notify('platform', $mentor, t(':n asks you to be their mentor', ['n' => $me['name']]), mb_strimwidth($msg, 0, 140, '…'), url('connect/mentoring', ['tab' => 'requests']), ['email']);
        flash('success', t('Request sent. You will be notified when they answer.'));
        redirect(url('connect/mentoring', ['tab' => 'mine']));
    }
    $m = one('SELECT * FROM mentorships WHERE id=?', [int_in('id')]);
    if (!$m) abort(404);
    if ($a === 'answer') {
        if ((int)$m['mentor_id'] !== $uid || $m['status'] !== 'pending') abort(403);
        $yes = post('decision') === 'accept';
        update('mentorships', ['status' => $yes ? 'accepted' : 'declined', 'responded_at' => date('Y-m-d H:i:s')], 'id=?', [$m['id']]);
        if ($yes) {
            $cid = dm_conversation($uid, (int)$m['mentee_id']);
            insert('p_messages', ['conversation_id' => $cid, 'user_id' => $uid, 'body' => t('Hello! I am happy to be your mentor. What would you like to work on first?')]);
            update('p_conversations', ['updated_at' => date('Y-m-d H:i:s')], 'id=?', [$cid]);
            notify('platform', (int)$m['mentee_id'], t(':n accepted to mentor you', ['n' => $me['name']]), '', url('connect/messages', ['a' => 'view', 'id' => $cid]));
            redirect(url('connect/messages', ['a' => 'view', 'id' => $cid]));
        }
        back();
    }
    if ($a === 'end') {
        if (!in_array($uid, [(int)$m['mentor_id'], (int)$m['mentee_id']], true)) abort(403);
        update('mentorships', ['status' => 'ended', 'responded_at' => date('Y-m-d H:i:s')], 'id=?', [$m['id']]);
        back();
    }
}

$tab = in_array(get('tab'), ['find', 'mine', 'requests'], true) ? get('tab') : 'find';
$p = one('SELECT * FROM teacher_profiles WHERE user_id=?', [$uid]) ?? [];
$incoming = all("SELECT m.*, u.name, tp.headline FROM mentorships m JOIN platform_users u ON u.id=m.mentee_id LEFT JOIN teacher_profiles tp ON tp.user_id=u.id WHERE m.mentor_id=? AND m.status='pending' ORDER BY m.created_at DESC", [$uid]);
connect_layout_start(t('Mentoring'));
echo '<div class="cx-section-head"><h1 class="cx-page-title mb-0">' . e(t('Mentoring')) . '</h1></div><nav class="cx-chips">';
foreach (['find' => 'Find a mentor', 'mine' => 'My mentoring', 'requests' => 'Requests'] as $k => $l) echo '<a class="cx-chip' . ($tab === $k ? ' active' : '') . '" href="' . e(url('connect/mentoring', ['tab' => $k])) . '">' . e(t($l)) . ($k === 'requests' && $incoming ? ' <span class="badge text-bg-danger">' . count($incoming) . '</span>' : '') . '</a>';
echo '</nav>';

if ($tab === 'find') {
    $q = trim((string)get('q', ''));
    $args = [$uid];
    $where = "tp.is_mentor=1 AND u.status='active' AND u.id<>? AND u.id NOT IN (SELECT blocked_id FROM blocks WHERE blocker_id=" . $uid . ')';
    if ($q !== '') { $where .= ' AND (tp.subjects LIKE ? OR tp.mentor_topics LIKE ? OR tp.headline LIKE ? OR tp.city LIKE ?)'; array_push($args, "%$q%", "%$q%", "%$q%", "%$q%"); }
    $mentors = all("SELECT u.id, u.name, tp.headline, tp.subjects, tp.city, tp.experience_years, tp.mentor_topics, (SELECT COUNT(*) FROM mentorships x WHERE x.mentor_id=u.id AND x.status='accepted') mentees, (SELECT status FROM mentorships x WHERE x.mentor_id=u.id AND x.mentee_id=$uid) mystatus FROM platform_users u JOIN teacher_profiles tp ON tp.user_id=u.id WHERE $where ORDER BY tp.experience_years DESC LIMIT 60", $args);
    echo '<form class="cx-filter" action="index.php"><input type="hidden" name="r" value="connect/mentoring"><div class="cx-search wide"><i class="bi bi-search"></i><input name="q" value="' . e($q) . '" placeholder="' . e(t('Subject, topic or city — e.g. Physics, classroom management')) . '"></div></form><div class="cx-grid3">';
    foreach ($mentors as $m) {
        echo '<div class="cx-card cx-gcard p-3"><div class="d-flex gap-2 align-items-center mb-2"><a href="' . e(url('connect/profile', ['id' => $m['id']])) . '">' . avatar(user_photo((int)$m['id']), $m['name'], 52) . '</a><div class="min-vw-0"><a class="fw-bold text-reset" href="' . e(url('connect/profile', ['id' => $m['id']])) . '">' . e($m['name']) . '</a><div class="small text-muted cx-clamp2">' . e($m['headline']) . '</div></div></div>'
            . '<div class="small mb-1"><i class="bi bi-mortarboard"></i> ' . e($m['subjects']) . ($m['experience_years'] ? ' · ' . (int)$m['experience_years'] . ' ' . e(t('years')) : '') . ($m['city'] ? ' · ' . e($m['city']) : '') . '</div>'
            . ($m['mentor_topics'] ? '<div class="small mb-2"><strong>' . e(t('Can help with')) . ':</strong> ' . e($m['mentor_topics']) . '</div>' : '') . '<div class="x-small text-muted mb-2">' . e(t(':n mentee(s)', ['n' => (int)$m['mentees']])) . '</div><div class="mt-auto">';
        if (in_array($m['mystatus'], ['pending', 'accepted'], true)) echo '<span class="btn cx-btn-grey w-100 disabled">' . e($m['mystatus'] === 'accepted' ? t('Your mentor') : t('Request sent')) . '</span>';
        else echo '<button class="btn btn-primary-soft w-100" data-bs-toggle="collapse" data-bs-target="#mr' . (int)$m['id'] . '">' . e(t('Ask for mentoring')) . '</button><form method="post" action="' . e(url('connect/mentoring', ['a' => 'request'])) . '" class="collapse mt-2" id="mr' . (int)$m['id'] . '">' . csrf_field() . '<input type="hidden" name="mentor" value="' . (int)$m['id'] . '"><textarea class="form-control form-control-sm mb-2" name="message" rows="3" maxlength="500" required placeholder="' . e(t('Introduce yourself and say what you would like help with.')) . '"></textarea><button class="btn btn-sm btn-primary w-100">' . e(t('Send request')) . '</button></form>';
        echo '</div></div>';
    }
    echo '</div>';
    if (!$mentors) echo '<div class="cx-card p-3">' . empty_state(t('No mentors found yet. Experienced teachers can offer mentoring under “My mentoring”.'), 'mortarboard') . '</div>';
} elseif ($tab === 'requests') {
    echo '<div class="cx-narrow">';
    foreach ($incoming as $m) echo '<div class="cx-card p-3"><div class="d-flex gap-2 align-items-center">' . avatar(user_photo((int)$m['mentee_id']), $m['name'], 48) . '<div><a class="fw-bold text-reset" href="' . e(url('connect/profile', ['id' => $m['mentee_id']])) . '">' . e($m['name']) . '</a><div class="small text-muted">' . e($m['headline']) . ' · ' . e(ago($m['created_at'])) . '</div></div></div>' . ($m['message'] ? '<p class="mt-2 mb-2" style="white-space:pre-wrap">' . e($m['message']) . '</p>' : '')
        . '<form method="post" action="' . e(url('connect/mentoring', ['a' => 'answer'])) . '" class="d-flex gap-2">' . csrf_field() . '<input type="hidden" name="id" value="' . (int)$m['id'] . '"><button class="btn btn-primary" name="decision" value="accept">' . e(t('Accept')) . '</button><button class="btn cx-btn-grey" name="decision" value="decline">' . e(t('Decline')) . '</button></form></div>';
    if (!$incoming) echo '<div class="cx-card p-3">' . empty_state(t('No mentoring requests.'), 'inbox') . '</div>';
    echo '</div>';
} else {
    $rel = all("SELECT m.*, IF(m.mentor_id=?, 'mentee', 'mentor') role, u.id other, u.name FROM mentorships m JOIN platform_users u ON u.id=IF(m.mentor_id=?, m.mentee_id, m.mentor_id) WHERE (m.mentor_id=? OR m.mentee_id=?) AND m.status IN ('accepted','pending') ORDER BY m.status, m.created_at DESC", [$uid, $uid, $uid, $uid]);
    echo '<div class="row g-3"><div class="col-lg-7">';
    foreach ($rel as $m) echo '<div class="cx-card p-3 d-flex flex-wrap align-items-center gap-2">' . avatar(user_photo((int)$m['other']), $m['name'], 44) . '<div class="flex-grow-1"><strong>' . e($m['name']) . '</strong><div class="small text-muted">' . e($m['role'] === 'mentor' ? t('Your mentor') : t('Your mentee')) . ($m['status'] === 'pending' ? ' · ' . e(t('Waiting for an answer')) : '') . '</div></div>'
        . ($m['status'] === 'accepted' ? '<a class="btn btn-sm btn-primary" href="' . e(url('connect/messages', ['a' => 'start', 'to' => $m['other']])) . '"><i class="bi bi-chat-dots"></i> ' . e(t('Message')) . '</a>' : '') . post_button(url('connect/mentoring', ['a' => 'end']), e($m['status'] === 'pending' ? t('Withdraw') : t('End')), 'btn-sm cx-btn-grey', t('Are you sure?'), ['id' => $m['id']]) . '</div>';
    if (!$rel) echo '<div class="cx-card p-3">' . empty_state(t('No mentoring yet. Find a mentor, or offer to mentor others.'), 'mortarboard') . '</div>';
    echo '</div><div class="col-lg-5"><form method="post" action="' . e(url('connect/mentoring', ['a' => 'offer'])) . '" class="cx-card p-3">' . csrf_field() . '<h2 class="h6 fw-bold">' . e(t('Offer mentoring')) . '</h2><p class="small text-muted">' . e(t('Share your experience with teachers starting out. You choose whom you accept.')) . '</p>'
        . '<div class="form-check form-switch mb-2"><input class="form-check-input" type="checkbox" role="switch" name="is_mentor" value="1" id="im"' . (!empty($p['is_mentor']) ? ' checked' : '') . '><label class="form-check-label" for="im">' . e(t('List me as a mentor')) . '</label></div>'
        . '<input class="form-control mb-2" name="mentor_topics" maxlength="255" value="' . e($p['mentor_topics'] ?? '') . '" placeholder="' . e(t('I can help with… e.g. lesson planning, GCE marking, classroom management')) . '"><button class="btn btn-primary w-100">' . e(t('Save')) . '</button></form></div></div>';
}
connect_layout_end();
