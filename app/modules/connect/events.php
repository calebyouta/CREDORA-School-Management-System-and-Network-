<?php
/** Events & professional development: publish, register, cancel, attendance, certificates (EC-FR-100..103). */
require_once __DIR__ . '/_lib.php';
$me = require_pu();
$uid = (int)$me['id'];
$a = action();
$kinds = ['workshop' => 'Workshop', 'webinar' => 'Webinar', 'seminar' => 'Seminar', 'conference' => 'Conference', 'training' => 'Training', 'competition' => 'Competition', 'school_event' => 'School event'];

if (is_post()) {
    csrf_check();
    if ($a === 'create') {
        $start = strtotime(str_replace('T', ' ', (string)post('starts_at')));
        if (!$start || !post('title')) { flash('error', t('Title and start time are required.')); back(); }
        $end = post('ends_at') ? strtotime(str_replace('T', ' ', (string)post('ends_at'))) : null;
        $page = $me['type'] === 'institution' ? val('SELECT id FROM institution_pages WHERE owner_id=?', [$uid]) : null;
        $id = insert('events', ['organizer_id' => $uid, 'page_id' => $page ?: null, 'title' => mb_substr((string)post('title'), 0, 200), 'kind' => array_key_exists(post('kind'), $kinds) ? post('kind') : 'workshop', 'description' => mb_substr((string)post('description'), 0, 5000), 'starts_at' => date('Y-m-d H:i:s', $start), 'ends_at' => $end ? date('Y-m-d H:i:s', $end) : null, 'timezone' => in_array(post('timezone'), timezone_identifiers_list(), true) ? post('timezone') : 'Africa/Douala', 'venue' => mb_substr((string)post('venue'), 0, 200), 'meeting_link' => filter_var(post('meeting_link'), FILTER_VALIDATE_URL) ?: null, 'eligibility' => mb_substr((string)post('eligibility'), 0, 255), 'capacity' => post('capacity') ? max(1, (int)post('capacity')) : null, 'allow_cancel' => post('allow_cancel') ? 1 : 0]);
        audit('connect.event_create', 'event', $id);
        redirect(url('connect/events', ['a' => 'view', 'id' => $id]));
    }
    $ev = one('SELECT * FROM events WHERE id=?', [int_in('id')]);
    if (!$ev) abort(404);
    $org = (int)$ev['organizer_id'] === $uid;
    switch ($a) {
        case 'register':
            if ($ev['status'] !== 'published' || strtotime($ev['starts_at']) < time()) { flash('error', t('Registration is closed.')); back(); }
            $n = (int) val("SELECT COUNT(*) FROM event_registrations WHERE event_id=? AND status='registered'", [$ev['id']]);
            if ($ev['capacity'] && $n >= $ev['capacity']) { flash('error', t('This event is full.')); back(); }
            q("INSERT INTO event_registrations (event_id, user_id, status) VALUES (?,?,'registered') ON DUPLICATE KEY UPDATE status='registered'", [$ev['id'], $uid]);
            notify('platform', $uid, t('Registered: :t', ['t' => $ev['title']]), fdate($ev['starts_at'], true) . ' (' . $ev['timezone'] . ')', url('connect/events', ['a' => 'view', 'id' => $ev['id']]), ['email']);
            flash('success', t('You are registered. A reminder has been sent.'));
            break;
        case 'cancel':
            if (!$ev['allow_cancel']) { flash('error', t('Cancellation is not allowed for this event.')); back(); }
            q("UPDATE event_registrations SET status='cancelled' WHERE event_id=? AND user_id=?", [$ev['id'], $uid]);
            break;
        case 'attendance':
            if (!$org) abort(403);
            $present = array_map('intval', (array)($_POST['present'] ?? []));
            q('UPDATE event_registrations SET attended=0 WHERE event_id=?', [$ev['id']]);
            if ($present) q('UPDATE event_registrations SET attended=1 WHERE event_id=? AND user_id IN (' . in_list($present) . ')', array_merge([$ev['id']], $present));
            flash('success', t('Attendance saved.'));
            break;
        case 'certificates':
            if (!$org) abort(403);
            foreach (all('SELECT * FROM event_registrations WHERE event_id=? AND attended=1 AND certificate_no IS NULL', [$ev['id']]) as $r) {
                $no = 'EDV-CERT-' . $ev['id'] . '-' . strtoupper(rand_token(4));
                update('event_registrations', ['certificate_no' => $no], 'event_id=? AND user_id=?', [$ev['id'], $r['user_id']]);
                notify('platform', (int)$r['user_id'], t('Certificate issued'), $ev['title'], url('connect/events', ['a' => 'certificate', 'id' => $ev['id']]));
            }
            audit('connect.certificates_issued', 'event', $ev['id']);
            flash('success', t('Certificates issued to attendees.'));
            break;
        case 'cancel_event':
            if (!$org) abort(403);
            update('events', ['status' => 'cancelled'], 'id=?', [$ev['id']]);
            foreach (all("SELECT user_id FROM event_registrations WHERE event_id=? AND status='registered'", [$ev['id']]) as $r) notify('platform', (int)$r['user_id'], t('Event cancelled'), $ev['title'], url('connect/events'), ['email']);
            break;
    }
    redirect(url('connect/events', ['a' => 'view', 'id' => $ev['id']]));
}

if ($a === 'certificate') {
    $ev = one('SELECT e.*, u.name org FROM events e JOIN platform_users u ON u.id=e.organizer_id WHERE e.id=?', [int_in('id')]);
    $reg = $ev ? one('SELECT * FROM event_registrations WHERE event_id=? AND user_id=? AND certificate_no IS NOT NULL', [$ev['id'], $uid]) : null;
    if (!$reg) abort(404);
    connect_layout_start(t('Certificate'));
    echo '<div class="text-end mb-2 no-print"><button class="btn btn-sm btn-primary" onclick="print()"><i class="bi bi-printer"></i> ' . e(t('Print / PDF')) . '</button></div><div class="doc-sheet text-center" style="border:8px double #1F47C9"><div class="brand-mark mx-auto mb-3">E</div><div class="text-uppercase small text-muted">' . e(t('Certificate of participation')) . '</div><h1 class="display-6 my-3">' . e($me['name']) . '</h1><p>' . e(t('has participated in')) . '</p><h2 class="h4">' . e($ev['title']) . '</h2><p class="text-muted">' . e(t(ucfirst(str_replace('_', ' ', $ev['kind'])))) . ' · ' . e(fdate($ev['starts_at'])) . ' · ' . e($ev['venue'] ?: t('Online')) . '</p><p class="mt-4">' . e(t('Organised by')) . ' <strong>' . e($ev['org']) . '</strong></p><div class="small text-muted mt-4">' . e(t('Certificate no.')) . ' ' . e($reg['certificate_no']) . ' · CREDORA</div></div>';
    connect_layout_end();
    exit;
}

if ($a === 'view') {
    $ev = one('SELECT e.*, u.name org FROM events e JOIN platform_users u ON u.id=e.organizer_id WHERE e.id=?', [int_in('id')]);
    if (!$ev) abort(404);
    $reg = one('SELECT * FROM event_registrations WHERE event_id=? AND user_id=?', [$ev['id'], $uid]);
    $n = (int) val("SELECT COUNT(*) FROM event_registrations WHERE event_id=? AND status='registered'", [$ev['id']]);
    connect_layout_start($ev['title']);
    echo '<div class="card shadow-sm mb-3"><div class="card-body"><span class="chip">' . e(t($kinds[$ev['kind']] ?? $ev['kind'])) . '</span>' . ($ev['status'] === 'cancelled' ? badge('rejected') . ' ' . e(t('Cancelled')) : '') . '<h1 class="h4 mt-2">' . e($ev['title']) . '</h1><div class="small"><i class="bi bi-calendar-event"></i> ' . e(fdate($ev['starts_at'], true)) . ($ev['ends_at'] ? ' – ' . e(fdate($ev['ends_at'], true)) : '') . ' (' . e($ev['timezone']) . ')</div><div class="small"><i class="bi bi-geo-alt"></i> ' . e($ev['venue'] ?: t('Online')) . '</div>' . ($reg && $reg['status'] === 'registered' && $ev['meeting_link'] ? '<div class="small"><i class="bi bi-camera-video"></i> <a href="' . e($ev['meeting_link']) . '" target="_blank" rel="noopener">' . e(t('Join link')) . '</a></div>' : '') . '<div class="small text-muted">' . e(t('Organised by')) . ' ' . e($ev['org']) . ' · ' . $n . ($ev['capacity'] ? '/' . (int)$ev['capacity'] : '') . ' ' . e(t('registered')) . '</div>' . ($ev['eligibility'] ? '<div class="small mt-1"><strong>' . e(t('Eligibility')) . ':</strong> ' . e($ev['eligibility']) . '</div>' : '') . '<p class="mt-3" style="white-space:pre-wrap">' . e($ev['description']) . '</p><div class="d-flex gap-2">';
    if ($ev['status'] === 'published' && (!$reg || $reg['status'] === 'cancelled')) echo post_button(url('connect/events', ['a' => 'register']), e(t('Register')), 'btn-primary', '', ['id' => $ev['id']]);
    elseif ($reg && $reg['status'] === 'registered') echo '<span class="badge text-bg-success align-self-center">' . e(t('You are registered')) . '</span>' . ($ev['allow_cancel'] ? post_button(url('connect/events', ['a' => 'cancel']), e(t('Cancel registration')), 'btn-sm btn-light', '', ['id' => $ev['id']]) : '');
    if ($reg && $reg['certificate_no']) echo '<a class="btn btn-sm btn-outline-primary" href="' . e(url('connect/events', ['a' => 'certificate', 'id' => $ev['id']])) . '"><i class="bi bi-award"></i> ' . e(t('My certificate')) . '</a>';
    echo '</div></div></div>';
    if ((int)$ev['organizer_id'] === $uid) {
        $regs = all('SELECT r.*, u.name FROM event_registrations r JOIN platform_users u ON u.id=r.user_id WHERE r.event_id=? ORDER BY u.name', [$ev['id']]);
        echo '<form method="post" action="' . e(url('connect/events', ['a' => 'attendance'])) . '" class="card shadow-sm"><div class="card-body">' . csrf_field() . '<input type="hidden" name="id" value="' . (int)$ev['id'] . '"><h2 class="h6">' . e(t('Registrations & attendance')) . '</h2>';
        foreach ($regs as $r) echo '<div class="form-check"><input class="form-check-input" type="checkbox" name="present[]" value="' . (int)$r['user_id'] . '" id="at' . (int)$r['user_id'] . '"' . ($r['attended'] ? ' checked' : '') . ($r['status'] !== 'registered' ? ' disabled' : '') . '><label class="form-check-label" for="at' . (int)$r['user_id'] . '">' . e($r['name']) . ' ' . ($r['status'] !== 'registered' ? badge('withdrawn') : '') . ($r['certificate_no'] ? ' <span class="small text-muted">' . e($r['certificate_no']) . '</span>' : '') . '</label></div>';
        if (!$regs) echo '<span class="small text-muted">' . e(t('No registrations yet.')) . '</span>';
        echo '<div class="d-flex gap-2 mt-2"><button class="btn btn-sm btn-primary">' . e(t('Save attendance')) . '</button><button class="btn btn-sm btn-outline-primary" formaction="' . e(url('connect/events', ['a' => 'certificates'])) . '">' . e(t('Issue certificates to attendees')) . '</button>' . ($ev['status'] === 'published' ? '<button class="btn btn-sm btn-outline-danger ms-auto" formaction="' . e(url('connect/events', ['a' => 'cancel_event'])) . '" onclick="return confirm(\'' . e(t('Cancel this event and notify registrants?')) . '\')">' . e(t('Cancel event')) . '</button>' : '') . '</div></div></form>';
    }
    connect_layout_end();
    exit;
}

$rows = all("SELECT e.*, u.name org, (SELECT COUNT(*) FROM event_registrations r WHERE r.event_id=e.id AND r.status='registered') n, (SELECT status FROM event_registrations r WHERE r.event_id=e.id AND r.user_id=?) mine FROM events e JOIN platform_users u ON u.id=e.organizer_id WHERE e.status='published' AND COALESCE(e.ends_at, e.starts_at) >= NOW() - INTERVAL 1 DAY ORDER BY e.sponsored DESC, e.starts_at LIMIT 60", [$uid]);
connect_layout_start(t('Events & Training'));
echo '<div class="row g-3"><div class="col-lg-8"><div class="list-group shadow-sm">';
foreach ($rows as $ev) echo '<a class="list-group-item list-group-item-action d-flex gap-3" href="' . e(url('connect/events', ['a' => 'view', 'id' => $ev['id']])) . '"><div class="text-center" style="width:54px"><div class="fs-5 fw-bold">' . date('d', strtotime($ev['starts_at'])) . '</div><div class="x-small text-uppercase">' . e(mb_substr(t(date('F', strtotime($ev['starts_at']))), 0, 3)) . '</div></div><div class="flex-grow-1"><strong>' . e($ev['title']) . '</strong>' . ($ev['sponsored'] ? ' <span class="badge text-bg-warning">' . e(t('Sponsored')) . '</span>' : '') . '<div class="small text-muted">' . e(t($kinds[$ev['kind']] ?? '')) . ' · ' . e(date('H:i', strtotime($ev['starts_at']))) . ' · ' . e($ev['venue'] ?: t('Online')) . ' · ' . e($ev['org']) . '</div></div><span class="small">' . (int)$ev['n'] . ' ' . ($ev['mine'] === 'registered' ? badge('active') : '') . '</span></a>';
if (!$rows) echo '<div class="list-group-item">' . empty_state(t('No upcoming events.'), 'calendar-event') . '</div>';
echo '</div></div><div class="col-lg-4"><form method="post" action="' . e(url('connect/events', ['a' => 'create'])) . '" class="card shadow-sm"><div class="card-body">' . csrf_field() . '<h2 class="h6">' . e(t('Publish an event')) . '</h2><input class="form-control form-control-sm mb-2" name="title" placeholder="' . e(t('Title')) . '" required><select class="form-select form-select-sm mb-2" name="kind">' . sel(array_map('t', $kinds), 'workshop', false) . '</select><label class="small">' . e(t('Starts')) . '</label><input class="form-control form-control-sm mb-2" type="datetime-local" name="starts_at" required><label class="small">' . e(t('Ends')) . '</label><input class="form-control form-control-sm mb-2" type="datetime-local" name="ends_at"><input class="form-control form-control-sm mb-2" name="timezone" value="Africa/Douala"><input class="form-control form-control-sm mb-2" name="venue" placeholder="' . e(t('Venue (leave empty if online)')) . '"><input class="form-control form-control-sm mb-2" name="meeting_link" type="url" placeholder="' . e(t('Meeting link (shown to registrants)')) . '"><input class="form-control form-control-sm mb-2" name="eligibility" placeholder="' . e(t('Eligibility')) . '"><input class="form-control form-control-sm mb-2" type="number" name="capacity" placeholder="' . e(t('Capacity')) . '"><textarea class="form-control form-control-sm mb-2" name="description" rows="3" placeholder="' . e(t('Description & registration details')) . '"></textarea><div class="form-check small mb-2"><input class="form-check-input" type="checkbox" name="allow_cancel" value="1" id="ac" checked><label class="form-check-label" for="ac">' . e(t('Allow cancellation')) . '</label></div><button class="btn btn-sm btn-primary w-100">' . e(t('Publish')) . '</button></div></form></div></div>';
connect_layout_end();
