<?php
/**
 * Official exams (GCE, BEPC, Probatoire, BAC, CAP, mock exams): candidate registration, paper timetable,
 * seating plans and hall tickets (PDF). Admin only.
 */
require_perm('exams.manage');
$a = action();
$sid = sid();
$s = school();
const OFF_BOARDS = ['gce_ol' => 'GCE O Level', 'gce_al' => 'GCE A Level', 'bepc' => 'BEPC', 'probatoire' => 'Probatoire', 'bac' => 'Baccalauréat', 'cap' => 'CAP', 'fslc' => 'FSLC / CEP', 'mock' => 'Mock exam', 'other' => 'Other'];

function off_exam(int $id): array { return tfind('off_exams', $id); }
function off_candidates(int $examId, string $order = 'name'): array
{
    $ord = $order === 'number' ? 'oc.candidate_no IS NULL, oc.candidate_no' : ($order === 'seat' ? 'r.name, oc.seat_no' : 'st.last_name, st.first_name');
    return all("SELECT oc.*, st.first_name, st.last_name, st.gender, st.dob, st.place_of_birth, st.photo, st.admission_no, c.name cname, r.name room
        FROM off_candidates oc JOIN students st ON st.id=oc.student_id LEFT JOIN classes c ON c.id=st.class_id LEFT JOIN rooms r ON r.id=oc.room_id
        WHERE oc.off_exam_id=? AND oc.school_id=? ORDER BY $ord", [$examId, sid()]);
}
function off_subject_names(?string $json): array
{
    $ids = array_map('intval', json_decode((string)$json, true) ?: []);
    return $ids ? array_column(all('SELECT name FROM subjects WHERE id IN (' . in_list($ids) . ') ORDER BY name', $ids), 'name') : [];
}

/** Printable document shell (Dompdf): school header + content. */
function off_doc(string $title, string $sub, string $body, bool $landscape = false): string
{
    $s = school();
    $logo = !empty($s['logo']) ? cv_photo_data($s['logo'], false, 160) : null;
    return '<!doctype html><html><head><meta charset="utf-8"><style>@page{margin:28px 30px}body{font-family:"DejaVu Sans",sans-serif;font-size:9.5pt;color:#1c1e3a}
      .hd{width:100%;border-collapse:collapse;border-bottom:2px solid #1F47C9;margin-bottom:10px}.hd td{vertical-align:middle;padding-bottom:8px}.hd h1{font-size:14pt;margin:0}.hd .s{color:#555;font-size:9pt}
      table.t{width:100%;border-collapse:collapse;margin-top:6px}.t th{background:#EEF1F8;text-align:left;font-size:8.5pt;padding:5px 6px;border:1px solid #d5dae6}.t td{padding:4px 6px;border:1px solid #d5dae6;font-size:9pt}
      .pb{page-break-after:always}.muted{color:#666}.big{font-size:12pt;font-weight:bold}</style></head><body>'
      . '<table class="hd"><tr>' . ($logo ? '<td style="width:60px"><img src="' . $logo . '" width="52" height="52"></td>' : '') . '<td><h1>' . e($s['name']) . '</h1><div class="s">' . e($title) . ' · ' . e($sub) . '</div></td><td style="text-align:right" class="s">' . e(date('d/m/Y')) . '</td></tr></table>'
      . $body . '</body></html>';
}

if (is_post()) {
    csrf_check();
    if ($a === 'create' || $a === 'update') {
        $d = ['name' => mb_substr(trim((string)post('name')), 0, 160), 'board' => array_key_exists((string)post('board'), OFF_BOARDS) ? post('board') : 'other', 'session_year' => max(2000, min(2100, int_in('session_year') ?: (int)date('Y'))),
              'centre_name' => mb_substr((string)post('centre_name'), 0, 160), 'centre_no' => mb_substr(preg_replace('/\s+/', '', (string)post('centre_no')), 0, 40), 'instructions' => mb_substr((string)post('instructions'), 0, 3000)];
        if ($d['name'] === '') $d['name'] = OFF_BOARDS[$d['board']] . ' ' . $d['session_year'];
        if ($a === 'create') { $id = insert('off_exams', $d + ['school_id' => $sid]); audit('official.create', 'off_exam', $id); }
        else { $id = (int) off_exam(int_in('id'))['id']; update('off_exams', $d, 'id=? AND school_id=?', [$id, $sid]); }
        flash('success', t('Saved.'));
        redirect(url('sms/official', ['a' => 'view', 'id' => $id]));
    }
    $x = off_exam(int_in('id'));
    $xid = (int)$x['id'];
    $back = fn($tab) => redirect(url('sms/official', ['a' => 'view', 'id' => $xid, 'tab' => $tab]));
    switch ($a) {
        case 'add_class':
            $cls = tfind('classes', int_in('class'));
            $subjects = array_map('intval', array_column(all('SELECT subject_id FROM class_subjects WHERE class_id=?', [$cls['id']]), 'subject_id'));
            $n = 0;
            foreach (all("SELECT id FROM students WHERE school_id=? AND class_id=? AND status='active'", [$sid, $cls['id']]) as $st) {
                if (val('SELECT 1 FROM off_candidates WHERE off_exam_id=? AND student_id=?', [$xid, $st['id']])) continue;
                insert('off_candidates', ['school_id' => $sid, 'off_exam_id' => $xid, 'student_id' => $st['id'], 'subjects' => json_encode($subjects)]);
                $n++;
            }
            audit('official.register_class', 'off_exam', $xid, 'success', ['class' => $cls['id'], 'added' => $n]);
            flash('success', t(':n candidate(s) registered from :c.', ['n' => $n, 'c' => $cls['name']]));
            $back('candidates');
        case 'number':
            $prefix = $x['centre_no'] ?: $s['code'];
            $i = 0;
            foreach (off_candidates($xid) as $c) update('off_candidates', ['candidate_no' => $prefix . '-' . str_pad((string)++$i, 4, '0', STR_PAD_LEFT)], 'id=?', [$c['id']]);
            flash('success', t('Candidate numbers assigned in alphabetical order.'));
            $back('candidates');
        case 'subjects':
            $c = one('SELECT * FROM off_candidates WHERE id=? AND off_exam_id=? AND school_id=?', [int_in('cand'), $xid, $sid]);
            if (!$c) abort(404);
            $ids = array_values(array_intersect(array_map('intval', (array)($_POST['subjects'] ?? [])), array_map('intval', array_keys(subjects_list()))));
            update('off_candidates', ['subjects' => json_encode($ids), 'candidate_no' => mb_substr((string)post('candidate_no'), 0, 40) ?: null], 'id=?', [$c['id']]);
            flash('success', t('Saved.'));
            $back('candidates');
        case 'remove':
            q('DELETE FROM off_candidates WHERE id=? AND off_exam_id=? AND school_id=?', [int_in('cand'), $xid, $sid]);
            $back('candidates');
        case 'paper':
            $date = (string)post('date');
            if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $date) || !preg_match('/^\d{2}:\d{2}/', (string)post('start_time')) || !preg_match('/^\d{2}:\d{2}/', (string)post('end_time'))) { flash('error', t('Enter a date and start/end times.')); $back('papers'); }
            $subj = int_in('subject_id') ?: null;
            $name = trim((string)post('paper')) ?: ($subj ? (string) val('SELECT name FROM subjects WHERE id=? AND school_id=?', [$subj, $sid]) : '');
            if ($name === '') { flash('error', t('Name the paper or choose a subject.')); $back('papers'); }
            insert('off_papers', ['school_id' => $sid, 'off_exam_id' => $xid, 'subject_id' => $subj, 'paper' => mb_substr($name, 0, 160), 'date' => $date, 'start_time' => post('start_time'), 'end_time' => post('end_time')]);
            $back('papers');
        case 'paper_delete':
            q('DELETE FROM off_papers WHERE id=? AND off_exam_id=? AND school_id=?', [int_in('paper'), $xid, $sid]);
            $back('papers');
        case 'seat':
            $rooms = all('SELECT * FROM rooms WHERE school_id=? AND id IN (' . in_list(array_map('intval', (array)($_POST['rooms'] ?? [0]))) . ') ORDER BY name', array_merge([$sid], array_map('intval', (array)($_POST['rooms'] ?? [0]))));
            $cands = off_candidates($xid, post('order') === 'number' ? 'number' : 'name');
            if (post('order') === 'mix') {
                // Alternate classes so neighbours are from different classes
                $byClass = [];
                foreach ($cands as $c) $byClass[$c['cname'] ?? ''][] = $c;
                $cands = [];
                while ($byClass) foreach ($byClass as $k => &$list) { $cands[] = array_shift($list); if (!$list) unset($byClass[$k]); }
                unset($list);
            }
            $cap = array_sum(array_column($rooms, 'capacity'));
            if (!$rooms || $cap < count($cands)) { flash('error', t('Not enough seats: :c seats for :n candidates. Select more rooms.', ['c' => $cap, 'n' => count($cands)])); $back('seating'); }
            $ri = 0; $seat = 0;
            foreach ($cands as $c) {
                if ($seat >= (int)$rooms[$ri]['capacity']) { $ri++; $seat = 0; }
                update('off_candidates', ['room_id' => $rooms[$ri]['id'], 'seat_no' => ++$seat], 'id=?', [$c['id']]);
            }
            audit('official.seating', 'off_exam', $xid, 'success', ['rooms' => count($rooms), 'candidates' => count($cands)]);
            flash('success', t(':n candidates seated in :r room(s).', ['n' => count($cands), 'r' => $ri + 1]));
            $back('seating');
    }
}

/* ---------- Documents (PDF / CSV) ---------- */
if (in_array($a, ['csv', 'pdf_list', 'pdf_seating', 'pdf_timetable', 'pdf_tickets'], true)) {
    $x = off_exam(int_in('id'));
    $title = $x['name'];
    $papers = all('SELECT * FROM off_papers WHERE off_exam_id=? ORDER BY date, start_time', [$x['id']]);
    if ($a === 'csv') {
        csv_download('candidates-' . slugify($x['name']) . '.csv', [t('Candidate no.'), t('Surname'), t('First names'), t('Gender'), t('Date of birth'), t('Place of birth'), t('Class'), t('Matricule'), t('Subjects')],
            array_map(fn($c) => [$c['candidate_no'], mb_strtoupper($c['last_name']), $c['first_name'], $c['gender'], $c['dob'] ? date('d/m/Y', strtotime($c['dob'])) : '', $c['place_of_birth'], $c['cname'], $c['admission_no'], implode('; ', off_subject_names($c['subjects']))], off_candidates($x['id'], 'number')));
    }
    if ($a === 'pdf_list') {
        $rows = '';
        foreach (off_candidates($x['id'], 'number') as $i => $c) $rows .= '<tr><td>' . ($i + 1) . '</td><td>' . e($c['candidate_no'] ?: '—') . '</td><td><b>' . e(mb_strtoupper($c['last_name'])) . '</b> ' . e($c['first_name']) . '</td><td>' . e($c['gender']) . '</td><td>' . e($c['dob'] ? date('d/m/Y', strtotime($c['dob'])) : '') . '</td><td>' . e($c['place_of_birth']) . '</td><td>' . e($c['cname']) . '</td><td>' . count(json_decode((string)$c['subjects'], true) ?: []) . '</td></tr>';
        pdf_download(off_doc(t('Registration list'), $title . ($x['centre_no'] ? ' · ' . t('Centre') . ' ' . $x['centre_no'] : ''), '<table class="t"><thead><tr><th>#</th><th>' . e(t('Candidate no.')) . '</th><th>' . e(t('Name')) . '</th><th>' . e(t('Sex')) . '</th><th>' . e(t('Date of birth')) . '</th><th>' . e(t('Place of birth')) . '</th><th>' . e(t('Class')) . '</th><th>' . e(t('Subjects')) . '</th></tr></thead><tbody>' . $rows . '</tbody></table>'), 'registration-' . slugify($x['name']) . '.pdf');
    }
    if ($a === 'pdf_timetable') {
        $rows = '';
        foreach ($papers as $p) $rows .= '<tr><td>' . e(day_name((int)date('N', strtotime($p['date']))) . ' ' . date('d/m/Y', strtotime($p['date']))) . '</td><td>' . e(substr($p['start_time'], 0, 5) . ' – ' . substr($p['end_time'], 0, 5)) . '</td><td><b>' . e($p['paper']) . '</b></td></tr>';
        pdf_download(off_doc(t('Exam timetable'), $title, '<table class="t"><thead><tr><th>' . e(t('Date')) . '</th><th>' . e(t('Time')) . '</th><th>' . e(t('Paper')) . '</th></tr></thead><tbody>' . ($rows ?: '<tr><td colspan="3">—</td></tr>') . '</tbody></table>'), 'timetable-' . slugify($x['name']) . '.pdf');
    }
    if ($a === 'pdf_seating') {
        $byRoom = [];
        foreach (off_candidates($x['id'], 'seat') as $c) if ($c['room']) $byRoom[$c['room']][] = $c;
        $body = '';
        $n = count($byRoom); $i = 0;
        foreach ($byRoom as $room => $list) {
            $rows = '';
            foreach ($list as $c) $rows .= '<tr><td class="big">' . (int)$c['seat_no'] . '</td><td>' . e($c['candidate_no'] ?: '—') . '</td><td><b>' . e(mb_strtoupper($c['last_name'])) . '</b> ' . e($c['first_name']) . '</td><td>' . e($c['cname']) . '</td><td style="width:90px"></td></tr>';
            $body .= '<div class="' . (++$i < $n ? 'pb' : '') . '"><div class="big">' . e(t('Room')) . ': ' . e($room) . ' · ' . count($list) . ' ' . e(t('candidates')) . '</div><table class="t"><thead><tr><th>' . e(t('Seat')) . '</th><th>' . e(t('Candidate no.')) . '</th><th>' . e(t('Name')) . '</th><th>' . e(t('Class')) . '</th><th>' . e(t('Signature')) . '</th></tr></thead><tbody>' . $rows . '</tbody></table></div>';
        }
        pdf_download(off_doc(t('Seating plan'), $title, $body ?: '<p>' . e(t('Seats have not been assigned yet.')) . '</p>'), 'seating-' . slugify($x['name']) . '.pdf');
    }
    if ($a === 'pdf_tickets') {
        $cands = off_candidates($x['id'], 'number');
        if (int_in('class')) $cands = array_values(array_filter($cands, fn($c) => (int) val('SELECT class_id FROM students WHERE id=?', [$c['student_id']]) === int_in('class')));
        if (int_in('cand')) $cands = array_values(array_filter($cands, fn($c) => (int)$c['id'] === int_in('cand')));
        $logo = !empty($s['logo']) ? cv_photo_data($s['logo'], false, 140) : null;
        $body = '';
        foreach ($cands as $i => $c) {
            $photo = $c['photo'] ? cv_photo_data($c['photo'], false, 260) : null;
            $mine = array_map('intval', json_decode((string)$c['subjects'], true) ?: []);
            $rows = '';
            foreach ($papers as $p) if (!$p['subject_id'] || in_array((int)$p['subject_id'], $mine, true)) $rows .= '<tr><td>' . e(date('d/m/Y', strtotime($p['date']))) . '</td><td>' . e(substr($p['start_time'], 0, 5) . '–' . substr($p['end_time'], 0, 5)) . '</td><td>' . e($p['paper']) . '</td></tr>';
            $verify = request_base_url() . '/' . url('site/verify', ['t' => 'ticket', 'id' => $c['id'], 'c' => verify_code('ticket', (int)$c['id'])]);
            $body .= '<div style="border:2px solid #1F47C9;border-radius:10px;padding:14px 16px;margin-bottom:14px;page-break-inside:avoid">'
                . '<table style="width:100%;border-collapse:collapse"><tr>' . ($logo ? '<td style="width:56px"><img src="' . $logo . '" width="48" height="48"></td>' : '') . '<td><div class="big">' . e(t('HALL TICKET')) . ' — ' . e($x['name']) . '</div><div class="muted">' . e($s['name']) . ($x['centre_name'] ? ' · ' . t('Centre') . ': ' . e($x['centre_name']) : '') . ($x['centre_no'] ? ' (' . e($x['centre_no']) . ')' : '') . '</div></td></tr></table>'
                . '<table style="width:100%;border-collapse:collapse;margin-top:10px"><tr><td style="width:110px;vertical-align:top">' . ($photo ? '<img src="' . $photo . '" width="100" height="100" style="border:1px solid #ccc">' : '<div style="width:100px;height:100px;border:1px dashed #999;text-align:center;line-height:100px;color:#999">' . e(t('Photo')) . '</div>') . '</td>'
                . '<td style="vertical-align:top"><table class="t" style="margin-top:0"><tr><th style="width:34%">' . e(t('Candidate no.')) . '</th><td class="big">' . e($c['candidate_no'] ?: '—') . '</td></tr><tr><th>' . e(t('Name')) . '</th><td><b>' . e(mb_strtoupper($c['last_name'])) . '</b> ' . e($c['first_name']) . '</td></tr>'
                . '<tr><th>' . e(t('Date & place of birth')) . '</th><td>' . e(($c['dob'] ? date('d/m/Y', strtotime($c['dob'])) : '—') . ($c['place_of_birth'] ? ', ' . $c['place_of_birth'] : '')) . '</td></tr><tr><th>' . e(t('Class')) . '</th><td>' . e($c['cname']) . '</td></tr>'
                . '<tr><th>' . e(t('Room / seat')) . '</th><td class="big">' . e($c['room'] ? $c['room'] . ' · ' . t('Seat') . ' ' . $c['seat_no'] : '—') . '</td></tr></table></td></tr></table>'
                . ($rows ? '<table class="t"><thead><tr><th>' . e(t('Date')) . '</th><th>' . e(t('Time')) . '</th><th>' . e(t('Paper')) . '</th></tr></thead><tbody>' . $rows . '</tbody></table>' : '')
                . '<div class="muted" style="margin-top:8px;font-size:8pt">' . e($x['instructions'] ?: t('Arrive 30 minutes before each paper with this ticket and an identity document. Phones are not allowed in the examination room.')) . '</div>'
                . '<table style="width:100%;margin-top:14px"><tr><td class="muted" style="font-size:7.5pt">' . e(t('Verify')) . ': ' . e($verify) . '</td><td style="text-align:right;width:40%">' . e(t('Principal')) . ' ____________________</td></tr></table></div>'
                . (($i + 1) % 2 === 0 && $i + 1 < count($cands) ? '<div class="pb"></div>' : '');
        }
        pdf_download(off_doc(t('Hall tickets'), $title, $body ?: '<p>' . e(t('No candidates.')) . '</p>'), 'hall-tickets-' . slugify($x['name']) . '.pdf');
    }
}

/* ---------- Exam session page ---------- */
if ($a === 'view') {
    $x = off_exam(int_in('id'));
    $tab = in_array(get('tab'), ['candidates', 'papers', 'seating', 'documents', 'settings'], true) ? get('tab') : 'candidates';
    $cands = off_candidates($x['id'], $tab === 'seating' ? 'seat' : 'name');
    $papers = all('SELECT * FROM off_papers WHERE off_exam_id=? ORDER BY date, start_time', [$x['id']]);
    sms_layout_start($x['name'], t(OFF_BOARDS[$x['board']] ?? '') . ' · ' . $x['session_year'] . ($x['centre_no'] ? ' · ' . t('Centre') . ' ' . $x['centre_no'] : ''));
    echo '<div class="row g-3 mb-3">' . stat_tile(t('Candidates'), count($cands), 'people', 'primary') . stat_tile(t('Numbered'), count(array_filter($cands, fn($c) => $c['candidate_no'])), '123', 'info') . stat_tile(t('Seated'), count(array_filter($cands, fn($c) => $c['room_id'])), 'grid-3x3', 'success') . stat_tile(t('Papers'), count($papers), 'calendar-event', 'warning') . '</div>';
    echo '<ul class="nav nav-tabs mb-3 flex-nowrap overflow-auto">';
    foreach (['candidates' => 'Candidates', 'papers' => 'Timetable', 'seating' => 'Seating', 'documents' => 'Documents', 'settings' => 'Settings'] as $k => $l) echo '<li class="nav-item"><a class="nav-link text-nowrap' . ($tab === $k ? ' active' : '') . '" href="' . e(url('sms/official', ['a' => 'view', 'id' => $x['id'], 'tab' => $k])) . '">' . e(t($l)) . '</a></li>';
    echo '</ul>';
    $hidden = csrf_field() . '<input type="hidden" name="id" value="' . (int)$x['id'] . '">';
    if ($tab === 'candidates') {
        echo '<div class="card shadow-sm mb-3"><div class="card-body d-flex flex-wrap gap-2 align-items-end"><form method="post" action="' . e(url('sms/official', ['a' => 'add_class'])) . '" class="d-flex gap-2 align-items-end flex-grow-1">' . $hidden . '<div class="flex-grow-1"><label class="form-label small">' . e(t('Register a whole class')) . '</label><select class="form-select" name="class" required>' . sel(classes_list(), null, true, t('Choose a class')) . '</select></div><button class="btn btn-primary"><i class="bi bi-person-plus"></i> ' . e(t('Register')) . '</button></form>'
            . '<form method="post" action="' . e(url('sms/official', ['a' => 'number'])) . '" onsubmit="return confirm(\'' . e(t('Renumber all candidates in alphabetical order?')) . '\')">' . $hidden . '<button class="btn btn-outline-primary"><i class="bi bi-123"></i> ' . e(t('Assign candidate numbers')) . '</button></form></div></div>';
        $subj = subjects_list();
        echo '<div class="card shadow-sm"><div class="table-responsive"><table class="table table-sm align-middle mb-0"><thead><tr><th>' . e(t('Candidate no.')) . '</th><th>' . e(t('Name')) . '</th><th>' . e(t('Class')) . '</th><th>' . e(t('Date of birth')) . '</th><th>' . e(t('Subjects')) . '</th><th></th></tr></thead><tbody>';
        foreach ($cands as $c) {
            $mine = array_map('intval', json_decode((string)$c['subjects'], true) ?: []);
            echo '<tr><td>' . e($c['candidate_no'] ?: '—') . '</td><td><strong>' . e(mb_strtoupper($c['last_name'])) . '</strong> ' . e($c['first_name']) . (!$c['dob'] || !$c['place_of_birth'] ? ' <span class="badge text-bg-warning" title="' . e(t('Date and place of birth are required by exam boards')) . '">' . e(t('Missing birth details')) . '</span>' : '') . '</td><td>' . e($c['cname']) . '</td><td class="small">' . e($c['dob'] ? fdate($c['dob']) : '—') . '</td><td><span class="chip">' . count($mine) . '</span></td>'
                . '<td class="text-end text-nowrap"><button class="btn btn-sm btn-light" data-bs-toggle="collapse" data-bs-target="#cs' . (int)$c['id'] . '" aria-label="' . e(t('Edit')) . '"><i class="bi bi-pencil"></i></button> ' . post_button(url('sms/official', ['a' => 'remove']), '<i class="bi bi-x-lg"></i>', 'btn-sm btn-light text-danger', t('Remove this candidate?'), ['id' => $x['id'], 'cand' => $c['id']]) . '</td></tr>'
                . '<tr class="collapse" id="cs' . (int)$c['id'] . '"><td colspan="6"><form method="post" action="' . e(url('sms/official', ['a' => 'subjects'])) . '">' . $hidden . '<input type="hidden" name="cand" value="' . (int)$c['id'] . '"><div class="d-flex flex-wrap gap-2 mb-2">';
            foreach ($subj as $k => $l) echo '<label class="form-check form-check-inline small m-0"><input class="form-check-input" type="checkbox" name="subjects[]" value="' . (int)$k . '"' . (in_array((int)$k, $mine, true) ? ' checked' : '') . '> ' . e($l) . '</label>';
            echo '</div><div class="d-flex gap-2"><input class="form-control form-control-sm w-auto" name="candidate_no" value="' . e($c['candidate_no']) . '" placeholder="' . e(t('Candidate no.')) . '"><button class="btn btn-sm btn-primary">' . e(t('Save')) . '</button></div></form></td></tr>';
        }
        if (!$cands) echo '<tr><td colspan="6">' . empty_state(t('No candidates yet. Register a class above.'), 'people') . '</td></tr>';
        echo '</tbody></table></div></div>';
    } elseif ($tab === 'papers') {
        echo '<form method="post" action="' . e(url('sms/official', ['a' => 'paper'])) . '" class="card shadow-sm mb-3"><div class="card-body row g-2 align-items-end">' . $hidden
            . '<div class="col-md-3"><label class="form-label small">' . e(t('Subject')) . '</label><select class="form-select" name="subject_id">' . sel(subjects_list(), null, true, t('— (all candidates)')) . '</select></div>'
            . '<div class="col-md-3"><label class="form-label small">' . e(t('Paper')) . '</label><input class="form-control" name="paper" placeholder="' . e(t('e.g. Mathematics Paper 2')) . '"></div>'
            . '<div class="col-md-2"><label class="form-label small">' . e(t('Date')) . '</label><input class="form-control" type="date" name="date" required></div>'
            . '<div class="col-md-1"><label class="form-label small">' . e(t('Start')) . '</label><input class="form-control" type="time" name="start_time" value="08:00" required></div>'
            . '<div class="col-md-1"><label class="form-label small">' . e(t('End')) . '</label><input class="form-control" type="time" name="end_time" value="10:00" required></div>'
            . '<div class="col-md-2"><button class="btn btn-primary w-100"><i class="bi bi-plus-lg"></i> ' . e(t('Add paper')) . '</button></div></div></form>';
        echo '<div class="card shadow-sm"><div class="table-responsive"><table class="table table-sm align-middle mb-0"><thead><tr><th>' . e(t('Date')) . '</th><th>' . e(t('Time')) . '</th><th>' . e(t('Paper')) . '</th><th></th></tr></thead><tbody>';
        foreach ($papers as $p) echo '<tr><td>' . e(day_name((int)date('N', strtotime($p['date']))) . ' ' . fdate($p['date'])) . '</td><td>' . e(substr($p['start_time'], 0, 5) . ' – ' . substr($p['end_time'], 0, 5)) . '</td><td>' . e($p['paper']) . '</td><td class="text-end">' . post_button(url('sms/official', ['a' => 'paper_delete']), '<i class="bi bi-trash"></i>', 'btn-sm btn-light text-danger', t('Delete?'), ['id' => $x['id'], 'paper' => $p['id']]) . '</td></tr>';
        if (!$papers) echo '<tr><td colspan="4">' . empty_state(t('No papers scheduled yet.'), 'calendar') . '</td></tr>';
        echo '</tbody></table></div></div>';
    } elseif ($tab === 'seating') {
        $rooms = all('SELECT * FROM rooms WHERE school_id=? ORDER BY name', [$sid]);
        echo '<form method="post" action="' . e(url('sms/official', ['a' => 'seat'])) . '" class="card shadow-sm mb-3"><div class="card-body">' . $hidden . '<h2 class="h6">' . e(t('Assign seats automatically')) . '</h2><div class="d-flex flex-wrap gap-2 mb-2">';
        foreach ($rooms as $r) echo '<label class="form-check form-check-inline m-0 border rounded px-2 py-1"><input class="form-check-input" type="checkbox" name="rooms[]" value="' . (int)$r['id'] . '" checked> ' . e($r['name']) . ' <span class="text-muted small">(' . (int)$r['capacity'] . ')</span></label>';
        if (!$rooms) echo '<span class="small text-muted">' . e(t('Add rooms in Academic setup first.')) . '</span>';
        echo '</div><div class="d-flex flex-wrap gap-2 align-items-center"><select class="form-select w-auto" name="order">' . sel(['name' => t('Alphabetical'), 'number' => t('By candidate number'), 'mix' => t('Mix classes (neighbours from different classes)')], 'mix', false) . '</select><button class="btn btn-primary"><i class="bi bi-grid-3x3"></i> ' . e(t('Assign seats')) . '</button><span class="small text-muted">' . e(t(':n candidates · :c seats selected', ['n' => count($cands), 'c' => array_sum(array_column($rooms, 'capacity'))])) . '</span></div></div></form>';
        $byRoom = [];
        foreach ($cands as $c) $byRoom[$c['room'] ?: t('Not seated')][] = $c;
        echo '<div class="row g-3">';
        foreach ($byRoom as $room => $list) {
            echo '<div class="col-md-6 col-xl-4"><div class="card shadow-sm h-100"><div class="card-body"><h3 class="h6">' . e($room) . ' <span class="chip">' . count($list) . '</span></h3><div class="small" style="max-height:260px;overflow:auto">';
            foreach ($list as $c) echo '<div class="d-flex gap-2 border-bottom py-1"><strong style="min-width:2rem">' . ($c['seat_no'] ?: '—') . '</strong><span>' . e(mb_strtoupper($c['last_name']) . ' ' . $c['first_name']) . '</span><span class="ms-auto text-muted">' . e($c['cname']) . '</span></div>';
            echo '</div></div></div></div>';
        }
        echo '</div>';
    } elseif ($tab === 'documents') {
        $doc = fn($act, $ic, $label, $desc, $extra = []) => '<div class="col-md-6 col-xl-3"><a class="card shadow-sm h-100 text-decoration-none" href="' . e(url('sms/official', ['a' => $act, 'id' => $x['id']] + $extra)) . '"><div class="card-body"><i class="bi bi-' . $ic . ' fs-3 text-primary"></i><h3 class="h6 mt-2">' . e($label) . '</h3><div class="small text-muted">' . e($desc) . '</div></div></a></div>';
        echo '<div class="row g-3 mb-3">' . $doc('pdf_list', 'file-earmark-text', t('Registration list (PDF)'), t('All candidates with birth details and subjects, for the exam board.'))
            . $doc('csv', 'filetype-csv', t('Registration list (CSV)'), t('For upload or retyping into the board’s registration system.'))
            . $doc('pdf_timetable', 'calendar-week', t('Exam timetable (PDF)'), t('Dates and times of every paper.'))
            . $doc('pdf_seating', 'grid-3x3', t('Seating plans (PDF)'), t('One page per room for the door and invigilators.')) . '</div>';
        echo '<div class="card shadow-sm"><div class="card-body"><h2 class="h6"><i class="bi bi-person-badge"></i> ' . e(t('Hall tickets (PDF)')) . '</h2><p class="small text-muted">' . e(t('Two tickets per page with photo, candidate number, room, seat and the candidate’s papers. Each ticket carries a verification link.')) . '</p><form class="d-flex flex-wrap gap-2" action="index.php"><input type="hidden" name="r" value="sms/official"><input type="hidden" name="a" value="pdf_tickets"><input type="hidden" name="id" value="' . (int)$x['id'] . '"><select class="form-select w-auto" name="class">' . sel(classes_list(), null, true, t('All candidates')) . '</select><button class="btn btn-primary"><i class="bi bi-download"></i> ' . e(t('Download hall tickets')) . '</button></form></div></div>';
    } else {
        echo '<form method="post" action="' . e(url('sms/official', ['a' => 'update'])) . '" class="card shadow-sm"><div class="card-body row g-3">' . $hidden . off_form_fields($x) . '<div class="col-12"><button class="btn btn-primary">' . e(t('Save')) . '</button></div></div></form>';
    }
    sms_layout_end();
    exit;
}

function off_form_fields(array $x): string
{
    return '<div class="col-md-6"><label class="form-label">' . e(t('Name')) . '</label><input class="form-control" name="name" value="' . e($x['name'] ?? '') . '" placeholder="' . e(t('e.g. GCE O Level June 2027')) . '"></div>'
        . '<div class="col-md-3"><label class="form-label">' . e(t('Exam')) . '</label><select class="form-select" name="board">' . sel(array_map('t', OFF_BOARDS), $x['board'] ?? 'gce_ol', false) . '</select></div>'
        . '<div class="col-md-3"><label class="form-label">' . e(t('Session year')) . '</label><input class="form-control" type="number" name="session_year" value="' . e($x['session_year'] ?? date('Y')) . '"></div>'
        . '<div class="col-md-6"><label class="form-label">' . e(t('Examination centre')) . '</label><input class="form-control" name="centre_name" value="' . e($x['centre_name'] ?? '') . '"></div>'
        . '<div class="col-md-6"><label class="form-label">' . e(t('Centre number')) . '</label><input class="form-control" name="centre_no" value="' . e($x['centre_no'] ?? '') . '"></div>'
        . '<div class="col-12"><label class="form-label">' . e(t('Instructions printed on hall tickets')) . '</label><textarea class="form-control" name="instructions" rows="2">' . e($x['instructions'] ?? '') . '</textarea></div>';
}

/* ---------- List ---------- */
$list = all('SELECT x.*, (SELECT COUNT(*) FROM off_candidates c WHERE c.off_exam_id=x.id) n FROM off_exams x WHERE x.school_id=? ORDER BY x.session_year DESC, x.id DESC', [$sid]);
sms_layout_start(t('Official exams'), t('GCE, BEPC, Probatoire, BAC — registration, seating and hall tickets'));
echo '<div class="row g-3"><div class="col-lg-7">';
foreach ($list as $x) echo '<a class="card shadow-sm mb-2 text-decoration-none" href="' . e(url('sms/official', ['a' => 'view', 'id' => $x['id']])) . '"><div class="card-body d-flex align-items-center gap-3"><i class="bi bi-journal-check fs-3 text-primary"></i><div class="flex-grow-1"><strong>' . e($x['name']) . '</strong><div class="small text-muted">' . e(t(OFF_BOARDS[$x['board']] ?? '')) . ' · ' . (int)$x['session_year'] . ($x['centre_name'] ? ' · ' . e($x['centre_name']) : '') . '</div></div><span class="chip">' . (int)$x['n'] . ' ' . e(t('candidates')) . '</span></div></a>';
if (!$list) echo '<div class="card shadow-sm"><div class="card-body">' . empty_state(t('No official exam sessions yet.'), 'journal-check') . '</div></div>';
echo '</div><div class="col-lg-5"><form method="post" action="' . e(url('sms/official', ['a' => 'create'])) . '" class="card shadow-sm"><div class="card-body row g-3">' . csrf_field() . '<h2 class="h6 mb-0">' . e(t('New exam session')) . '</h2>' . off_form_fields([]) . '<div class="col-12"><button class="btn btn-primary w-100">' . e(t('Create')) . '</button></div></div></form></div></div>';
sms_layout_end();
