<?php
/** Parent–teacher meetings: teachers publish slots, parents book one per child; both are reminded the day before. */
$u = require_sms();
$r = role();
$a = action();
$sid = sid();
$host = in_array($r, ['teacher', 'admin'], true);
if (!$host && $r !== 'parent') abort(403);

/** Teachers of the parent's children (by class assignment), with the child names. */
function parent_teachers(): array
{
    $kids = parent_child_ids();
    if (!$kids) return [];
    $rows = all("SELECT DISTINCT ta.teacher_id, u.name, sb.name subject, st.id student_id, st.first_name FROM students st JOIN teacher_assignments ta ON ta.class_id=st.class_id AND ta.school_id=st.school_id AND (ta.end_date IS NULL OR ta.end_date>=CURDATE())
        JOIN users u ON u.id=ta.teacher_id JOIN subjects sb ON sb.id=ta.subject_id WHERE st.id IN (" . in_list($kids) . ') ORDER BY u.name', $kids);
    $out = [];
    foreach ($rows as $x) { $out[$x['teacher_id']]['name'] = $x['name']; $out[$x['teacher_id']]['subjects'][$x['subject']] = true; $out[$x['teacher_id']]['kids'][$x['student_id']] = $x['first_name']; }
    // Class masters and admins can also be met
    foreach (all('SELECT DISTINCT c.class_master_id tid, u.name, st.id student_id, st.first_name FROM students st JOIN classes c ON c.id=st.class_id JOIN users u ON u.id=c.class_master_id WHERE st.id IN (' . in_list($kids) . ')', $kids) as $x) {
        $out[$x['tid']]['name'] = $x['name']; $out[$x['tid']]['subjects'][t('Class master')] = true; $out[$x['tid']]['kids'][$x['student_id']] = $x['first_name'];
    }
    return $out;
}

if (is_post()) {
    csrf_check();
    if ($a === 'slots' && $host) {
        $date = (string)post('date');
        if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $date) || $date < date('Y-m-d') || !preg_match('/^\d{2}:\d{2}$/', (string)post('start')) || !preg_match('/^\d{2}:\d{2}$/', (string)post('end'))) { flash('error', t('Choose a future date and a start and end time.')); back(); }
        $dur = in_array(int_in('duration'), [10, 15, 20, 30, 45, 60], true) ? int_in('duration') : 15;
        $mode = in_array(post('mode'), ['in_person', 'online', 'phone'], true) ? post('mode') : 'in_person';
        $t = strtotime("$date " . post('start'));
        $end = strtotime("$date " . post('end'));
        $n = 0;
        while ($t + $dur * 60 <= $end && $n < 40) {
            if (!val("SELECT 1 FROM meeting_slots WHERE teacher_id=? AND status='open' AND starts_at=?", [uid(), date('Y-m-d H:i:s', $t)])) {
                insert('meeting_slots', ['school_id' => $sid, 'teacher_id' => uid(), 'starts_at' => date('Y-m-d H:i:s', $t), 'duration_min' => $dur, 'mode' => $mode, 'location' => mb_substr((string)post('location'), 0, 160)]);
                $n++;
            }
            $t += $dur * 60;
        }
        flash('success', t(':n meeting slot(s) published.', ['n' => $n]));
        redirect(url('sms/meetings'));
    }
    if ($a === 'cancel_slot' && $host) {
        $sl = tfind('meeting_slots', int_in('id'));
        if ((int)$sl['teacher_id'] !== uid() && $r !== 'admin') abort(403);
        update('meeting_slots', ['status' => 'cancelled'], 'id=?', [$sl['id']]);
        foreach (all("SELECT * FROM meeting_bookings WHERE slot_id=? AND status='booked'", [$sl['id']]) as $b) {
            update('meeting_bookings', ['status' => 'cancelled'], 'id=?', [$b['id']]);
            notify('sms', (int)$b['parent_id'], t('Meeting cancelled'), t(':t cancelled the meeting of :d. Please choose another time.', ['t' => sms_user()['name'], 'd' => fdate($sl['starts_at'], true)]), url('sms/meetings'), ['sms']);
        }
        back();
    }
    if ($a === 'done' && $host) {
        $b = tfind('meeting_bookings', int_in('id'));
        $sl = tfind('meeting_slots', $b['slot_id']);
        if ((int)$sl['teacher_id'] !== uid() && $r !== 'admin') abort(403);
        update('meeting_bookings', ['status' => 'done'], 'id=?', [$b['id']]);
        back();
    }
    if ($a === 'book' && $r === 'parent') {
        $sl = tfind('meeting_slots', int_in('slot'));
        $kid = int_in('student');
        $teachers = parent_teachers();
        if ($sl['status'] !== 'open' || $sl['starts_at'] < date('Y-m-d H:i:s') || !isset($teachers[$sl['teacher_id']]['kids'][$kid])) { flash('error', t('This time is no longer available.')); back(); }
        $ok = tx(function () use ($sl, $kid, $sid) {
            if (val("SELECT 1 FROM meeting_bookings WHERE slot_id=? AND status='booked' FOR UPDATE", [$sl['id']])) return false;
            insert('meeting_bookings', ['school_id' => $sid, 'slot_id' => $sl['id'], 'parent_id' => uid(), 'student_id' => $kid, 'note' => mb_substr(trim((string)post('note')), 0, 500)]);
            return true;
        });
        if (!$ok) { flash('error', t('Someone just booked this time. Please choose another one.')); back(); }
        $child = (string) val('SELECT CONCAT(first_name, " ", last_name) FROM students WHERE id=?', [$kid]);
        notify('sms', (int)$sl['teacher_id'], t('Meeting booked'), t(':p · :c · :d', ['p' => sms_user()['name'], 'c' => $child, 'd' => fdate($sl['starts_at'], true)]) . (post('note') ? ' — ' . mb_strimwidth((string)post('note'), 0, 120, '…') : ''), url('sms/meetings'));
        flash('success', t('Meeting booked for :d. You will get a reminder the day before.', ['d' => fdate($sl['starts_at'], true)]));
        redirect(url('sms/meetings'));
    }
    if ($a === 'cancel' && $r === 'parent') {
        $b = tfind('meeting_bookings', int_in('id'));
        if ((int)$b['parent_id'] !== uid()) abort(403);
        update('meeting_bookings', ['status' => 'cancelled'], 'id=?', [$b['id']]);
        $sl = one('SELECT * FROM meeting_slots WHERE id=?', [$b['slot_id']]);
        notify('sms', (int)$sl['teacher_id'], t('Meeting cancelled by the parent'), sms_user()['name'] . ' · ' . fdate($sl['starts_at'], true), url('sms/meetings'));
        back();
    }
    abort(400);
}

$modeLabel = fn($m) => ['in_person' => '<i class="bi bi-building"></i> ' . e(t('At school')), 'online' => '<i class="bi bi-camera-video"></i> ' . e(t('Online')), 'phone' => '<i class="bi bi-telephone"></i> ' . e(t('Phone call'))][$m] ?? '';
sms_layout_start(t('Parent–teacher meetings'));

if ($host) {
    $slots = all("SELECT s.*, b.id bid, b.status bstatus, b.note, p.name parent, p.phone pphone, st.first_name, st.last_name FROM meeting_slots s
        LEFT JOIN meeting_bookings b ON b.slot_id=s.id AND b.status IN ('booked','done') LEFT JOIN users p ON p.id=b.parent_id LEFT JOIN students st ON st.id=b.student_id
        WHERE s.school_id=? AND s.teacher_id=? AND s.status='open' AND s.starts_at >= CURDATE() ORDER BY s.starts_at LIMIT 200", [$sid, uid()]);
    $booked = count(array_filter($slots, fn($s) => $s['bid']));
    echo '<div class="row g-3"><div class="col-lg-8"><div class="card shadow-sm"><div class="card-body"><h2 class="h6">' . e(t('My upcoming slots')) . ' <span class="chip">' . $booked . ' / ' . count($slots) . ' ' . e(t('booked')) . '</span></h2>';
    $day = null;
    foreach ($slots as $s) {
        $d = substr($s['starts_at'], 0, 10);
        if ($d !== $day) { echo '<div class="fw-semibold mt-3 mb-1">' . e(day_name((int)date('N', strtotime($d))) . ' ' . fdate($d)) . '</div>'; $day = $d; }
        echo '<div class="d-flex flex-wrap align-items-center gap-2 border-bottom py-2"><strong style="min-width:3.5rem">' . e(date('H:i', strtotime($s['starts_at']))) . '</strong><span class="small text-muted">' . (int)$s['duration_min'] . ' min · ' . $modeLabel($s['mode']) . ($s['location'] ? ' · ' . e($s['location']) : '') . '</span>';
        if ($s['bid']) echo '<span class="ms-auto"><span class="badge text-bg-' . ($s['bstatus'] === 'done' ? 'secondary' : 'success') . '">' . e($s['bstatus'] === 'done' ? t('Done') : t('Booked')) . '</span> <strong>' . e($s['parent']) . '</strong> · ' . e($s['first_name'] . ' ' . $s['last_name']) . ($s['pphone'] ? ' · <a href="tel:' . e($s['pphone']) . '">' . e($s['pphone']) . '</a>' : '') . ($s['note'] ? '<div class="small text-muted">' . e($s['note']) . '</div>' : '') . '</span>' . ($s['bstatus'] === 'booked' ? post_button(url('sms/meetings', ['a' => 'done']), '<i class="bi bi-check2"></i>', 'btn-sm btn-light', '', ['id' => $s['bid']]) : '');
        else echo '<span class="ms-auto badge text-bg-light">' . e(t('Free')) . '</span>';
        echo post_button(url('sms/meetings', ['a' => 'cancel_slot']), '<i class="bi bi-x-lg"></i>', 'btn-sm btn-light text-danger', $s['bid'] ? t('Cancel this booked meeting? The parent will be told.') : t('Remove this slot?'), ['id' => $s['id']]) . '</div>';
    }
    if (!$slots) echo empty_state(t('No upcoming slots. Publish some times when parents can meet you.'), 'calendar-plus');
    echo '</div></div></div><div class="col-lg-4"><form method="post" action="' . e(url('sms/meetings', ['a' => 'slots'])) . '" class="card shadow-sm"><div class="card-body">' . csrf_field() . '<h2 class="h6">' . e(t('Publish meeting times')) . '</h2>'
        . '<label class="form-label small">' . e(t('Date')) . '</label><input class="form-control mb-2" type="date" name="date" min="' . date('Y-m-d') . '" required>'
        . '<div class="row g-2 mb-2"><div class="col-6"><label class="form-label small">' . e(t('From')) . '</label><input class="form-control" type="time" name="start" value="14:00" required></div><div class="col-6"><label class="form-label small">' . e(t('To')) . '</label><input class="form-control" type="time" name="end" value="16:00" required></div></div>'
        . '<label class="form-label small">' . e(t('Length of each meeting')) . '</label><select class="form-select mb-2" name="duration">' . sel([10 => '10 min', 15 => '15 min', 20 => '20 min', 30 => '30 min', 45 => '45 min', 60 => '1 h'], 15, false) . '</select>'
        . '<label class="form-label small">' . e(t('How')) . '</label><select class="form-select mb-2" name="mode">' . sel(['in_person' => t('At school'), 'online' => t('Online'), 'phone' => t('Phone call')], 'in_person', false) . '</select>'
        . '<input class="form-control mb-3" name="location" maxlength="160" placeholder="' . e(t('Room, or the video link')) . '"><button class="btn btn-primary w-100">' . e(t('Publish')) . '</button></div></form></div></div>';
} else {
    $teachers = parent_teachers();
    $mine = all("SELECT b.*, s.starts_at, s.duration_min, s.mode, s.location, u.name tname, st.first_name FROM meeting_bookings b JOIN meeting_slots s ON s.id=b.slot_id JOIN users u ON u.id=s.teacher_id JOIN students st ON st.id=b.student_id WHERE b.school_id=? AND b.parent_id=? AND b.status='booked' AND s.starts_at >= NOW() ORDER BY s.starts_at", [$sid, uid()]);
    if ($mine) {
        echo '<div class="card shadow-sm mb-3 border-success"><div class="card-body"><h2 class="h6"><i class="bi bi-calendar-check text-success"></i> ' . e(t('My meetings')) . '</h2>';
        foreach ($mine as $b) echo '<div class="d-flex flex-wrap align-items-center gap-2 border-bottom py-2"><strong>' . e(fdate($b['starts_at'], true)) . '</strong><span>' . e($b['tname']) . ' · ' . e($b['first_name']) . '</span><span class="small text-muted">' . $modeLabel($b['mode']) . ($b['location'] ? ' · ' . e($b['location']) : '') . '</span><span class="ms-auto">' . post_button(url('sms/meetings', ['a' => 'cancel']), e(t('Cancel')), 'btn-sm btn-outline-danger', t('Cancel this meeting?'), ['id' => $b['id']]) . '</span></div>';
        echo '</div></div>';
    }
    if (!$teachers) echo '<div class="card shadow-sm"><div class="card-body">' . empty_state(t('Your children’s teachers will appear here once they are assigned to classes.'), 'people') . '</div></div>';
    $slots = $teachers ? all("SELECT s.* FROM meeting_slots s WHERE s.school_id=? AND s.status='open' AND s.starts_at > NOW() AND s.teacher_id IN (" . in_list(array_keys($teachers)) . ") AND NOT EXISTS (SELECT 1 FROM meeting_bookings b WHERE b.slot_id=s.id AND b.status IN ('booked','done')) ORDER BY s.starts_at", array_merge([$sid], array_keys($teachers))) : [];
    $byT = [];
    foreach ($slots as $s) $byT[$s['teacher_id']][] = $s;
    echo '<div class="row g-3">';
    foreach ($teachers as $tid => $tch) {
        echo '<div class="col-md-6"><div class="card shadow-sm h-100"><div class="card-body"><div class="d-flex align-items-center gap-2 mb-2">' . avatar(null, $tch['name'], 40) . '<div><strong>' . e($tch['name']) . '</strong><div class="small text-muted">' . e(implode(', ', array_keys($tch['subjects']))) . ' · ' . e(implode(', ', $tch['kids'])) . '</div></div></div>';
        if (empty($byT[$tid])) echo '<div class="small text-muted">' . e(t('No free times published yet.')) . ' <a href="' . e(url('sms/messages')) . '">' . e(t('Send a message')) . '</a></div>';
        else {
            echo '<form method="post" action="' . e(url('sms/meetings', ['a' => 'book'])) . '">' . csrf_field() . '<div class="d-flex flex-wrap gap-1 mb-2">';
            foreach (array_slice($byT[$tid], 0, 24) as $i => $s) echo '<input type="radio" class="btn-check" name="slot" value="' . (int)$s['id'] . '" id="sl' . (int)$s['id'] . '"' . ($i === 0 ? ' required' : '') . '><label class="btn btn-sm btn-outline-primary" for="sl' . (int)$s['id'] . '">' . e(date('d/m H:i', strtotime($s['starts_at']))) . '</label>';
            echo '</div><div class="d-flex flex-wrap gap-2">' . (count($tch['kids']) > 1 ? '<select class="form-select form-select-sm w-auto" name="student">' . sel($tch['kids'], null, false) . '</select>' : '<input type="hidden" name="student" value="' . (int)array_key_first($tch['kids']) . '">')
                . '<input class="form-control form-control-sm" name="note" maxlength="500" placeholder="' . e(t('What would you like to discuss? (optional)')) . '"><button class="btn btn-sm btn-primary">' . e(t('Book this time')) . '</button></div></form>';
        }
        echo '</div></div></div>';
    }
    echo '</div>';
}
sms_layout_end();
