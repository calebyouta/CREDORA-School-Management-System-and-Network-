<?php
/** Timetable: constraints, generation, conflicts, locks, versions, publication, substitutes (SMS-FR-030..038). */
require_perm('timetable.view');
$a = action();
$sid = sid();

function tt_grid(int $versionId, string $mode, int $key, bool $editable, array $clashIds = []): string
{
    $sid = sid();
    $days = tt_days($sid);
    $periods = all('SELECT * FROM periods WHERE school_id=? ORDER BY sort, start_time', [$sid]);
    $col = ['class' => 'e.class_id', 'teacher' => 'e.teacher_id', 'room' => 'e.room_id'][$mode];
    $entries = all("SELECT e.*, c.name cname, s.name sname, u.name tname, r.name rname FROM timetable_entries e JOIN classes c ON c.id=e.class_id JOIN subjects s ON s.id=e.subject_id LEFT JOIN users u ON u.id=e.teacher_id LEFT JOIN rooms r ON r.id=e.room_id WHERE e.version_id=? AND e.school_id=? AND $col=?", [$versionId, $sid, $key]);
    $map = [];
    foreach ($entries as $en) $map[$en['day']][$en['period_id']][] = $en;
    $h = '<div class="table-responsive"><table class="table table-bordered tt-grid"><thead><tr><th style="width:110px"></th>';
    foreach ($days as $d) $h .= '<th class="text-center">' . e(day_name($d)) . '</th>';
    $h .= '</tr></thead><tbody>';
    foreach ($periods as $p) {
        if ($p['is_break']) { $h .= '<tr class="tt-break"><td colspan="' . (count($days) + 1) . '">' . e($p['name']) . ' · ' . e(substr($p['start_time'], 0, 5)) . '–' . e(substr($p['end_time'], 0, 5)) . '</td></tr>'; continue; }
        $h .= '<tr><th class="small">' . e($p['name']) . '<div class="text-muted fw-normal">' . e(substr($p['start_time'], 0, 5)) . '–' . e(substr($p['end_time'], 0, 5)) . '</div></th>';
        foreach ($days as $d) {
            $h .= '<td>';
            foreach ($map[$d][$p['id']] ?? [] as $en) {
                $cls = in_array((int)$en['id'], $clashIds, true) ? ' clash' : ($en['locked'] ? ' locked' : '');
                $h .= '<div class="tt-cell' . $cls . '"><strong>' . e($en['sname']) . '</strong><br>' . e($mode === 'class' ? ($en['tname'] ?? '—') : $en['cname']) . ($en['rname'] && $mode !== 'room' ? ' · ' . e($en['rname']) : '') . ($en['locked'] ? ' <i class="bi bi-lock-fill" title="' . e(t('Locked')) . '"></i>' : '');
                if ($editable) $h .= '<div class="mt-1 no-print"><a class="small" href="' . e(url('sms/timetable', ['a' => 'entry', 'id' => $en['id']])) . '">' . e(t('Edit')) . '</a></div>';
                $h .= '</div>';
            }
            if ($editable && empty($map[$d][$p['id']])) $h .= '<a class="small text-muted no-print" href="' . e(url('sms/timetable', ['a' => 'entry', 'version' => $versionId, 'day' => $d, 'period' => $p['id'], $mode => $key])) . '">+</a>';
            $h .= '</td>';
        }
        $h .= '</tr>';
    }
    return $h . '</tbody></table></div>';
}

function latest_published(): ?array
{
    return one("SELECT * FROM timetable_versions WHERE school_id=? AND status='published' ORDER BY published_at DESC LIMIT 1", [sid()]);
}

/** One landscape A4 timetable (class, teacher or room) in the official document format. */
function tt_doc_page(array $v, string $mode, int $key): string
{
    $sid = sid();
    $days = tt_days($sid);
    $periods = all('SELECT * FROM periods WHERE school_id=? ORDER BY sort, start_time', [$sid]);
    $col = ['class' => 'e.class_id', 'teacher' => 'e.teacher_id', 'room' => 'e.room_id'][$mode];
    $entries = all("SELECT e.*, c.name cname, s.name sname, s.code scode, u.name tname, r.name rname FROM timetable_entries e JOIN classes c ON c.id=e.class_id JOIN subjects s ON s.id=e.subject_id LEFT JOIN users u ON u.id=e.teacher_id LEFT JOIN rooms r ON r.id=e.room_id WHERE e.version_id=? AND e.school_id=? AND $col=?", [$v['id'], $sid, $key]);
    $map = [];
    foreach ($entries as $en) $map[$en['day']][$en['period_id']][] = $en;
    $palette = ['#E8EDFF', '#DDF5EC', '#FFF1D6', '#FDE3E3', '#EDE4FF', '#DDF1FB', '#EAF7D9', '#FCE7F3', '#E6F4F1', '#FFF7CC', '#E9ECF2', '#FFE8D6'];
    $tone = fn(array $en) => $palette[($mode === 'teacher' ? (int)$en['class_id'] * 5 : (int)$en['subject_id']) % count($palette)];
    $breaks = array_filter($periods, fn($p) => $p['is_break']);
    $dur = fn($p) => strtotime($p['end_time']) - strtotime($p['start_time']);
    $longId = $breaks ? array_reduce($breaks, fn($c, $p) => $c === null || $dur($p) > $dur($c) ? $p : $c)['id'] : 0;
    if ($mode === 'class') {
        $c = one('SELECT c.*, u.name master FROM classes c LEFT JOIN users u ON u.id=c.class_master_id WHERE c.id=?', [$key]);
        [$title, $info] = [t('Class timetable') . ' — ' . $c['name'], [[t('Class'), $c['name']], [t('Class master'), $c['master'] ?: '—'], [t('Lessons per week'), count($entries)], [t('Version'), $v['name']]]];
    } elseif ($mode === 'teacher') {
        $u = one('SELECT u.name, sp.staff_no FROM users u LEFT JOIN staff_profiles sp ON sp.user_id=u.id WHERE u.id=?', [$key]);
        $cls = array_unique(array_column($entries, 'cname')); sort($cls);
        [$title, $info] = [t('Personal timetable') . ' — ' . $u['name'], [[t('Teacher'), $u['name']], [t('Lessons per week'), count($entries)], [t('Classes'), implode(', ', $cls) ?: '—'], [t('Version'), $v['name']]]];
    } else {
        $r = one('SELECT * FROM rooms WHERE id=?', [$key]);
        [$title, $info] = [t('Room timetable') . ' — ' . $r['name'], [[t('Room'), $r['name']], [t('Capacity'), $r['capacity']], [t('Lessons per week'), count($entries)], [t('Version'), $v['name']]]];
    }
    $term = current_term();
    $h = doc_page_open() . doc_header(school(), $title, ($term['name'] ?? '') . ' · ' . t('Academic year') . ' ' . (string) val('SELECT name FROM academic_years WHERE school_id=? AND is_current=1', [$sid]));
    $h .= doc_info($info, 4);
    $h .= '<table class="tt-doc"><thead><tr><th class="tt-time">' . e(t('Time')) . '</th>';
    foreach ($days as $d) $h .= '<th>' . e(day_name($d)) . '</th>';
    $h .= '</tr></thead><tbody>';
    foreach ($periods as $p) {
        $time = substr($p['start_time'], 0, 5) . ' – ' . substr($p['end_time'], 0, 5);
        if ($p['is_break']) {
            $long = (int)$p['id'] === (int)$longId && count($breaks) > 1;
            $h .= '<tr class="tt-break ' . ($long ? 'long' : 'short') . '"><td class="tt-time">' . e($time) . '</td><td colspan="' . count($days) . '"><i class="bi bi-' . ($long ? 'cup-hot' : 'cup-straw') . '"></i> ' . e($p['name']) . ' · ' . (int)($dur($p) / 60) . ' min</td></tr>';
            continue;
        }
        $h .= '<tr><td class="tt-time"><b>' . e($p['name']) . '</b>' . e($time) . '</td>';
        foreach ($days as $d) {
            $cell = $map[$d][$p['id']] ?? [];
            if (!$cell) { $h .= '<td class="tt-free"></td>'; continue; }
            $h .= '<td>';
            foreach ($cell as $en) $h .= '<div class="tt-lesson" style="background:' . $tone($en) . '"><b>' . e($en['sname']) . '</b><span>' . e($mode === 'class' ? ($en['tname'] ?? '—') : $en['cname']) . ($en['rname'] && $mode !== 'room' ? ' · ' . e($en['rname']) : '') . '</span></div>';
            $h .= '</td>';
        }
        $h .= '</tr>';
    }
    $h .= '</tbody></table>';
    if (!$entries) $h .= '<div class="doc-box mt-2">' . e(t('No lessons in this timetable.')) . '</div>';
    return $h . doc_signatures($mode === 'teacher' ? [t('Teacher'), t('Principal')] : [t('Class master'), t('Principal')]) . doc_footer('TT-' . $v['id'] . '-' . $mode . $key) . doc_page_close();
}

// Printable timetables (landscape PDF): one class/teacher/room, or all of them
if ($a === 'pdf') {
    require_doc('timetable');
    $mode = in_array(get('mode'), ['class', 'teacher', 'room'], true) ? get('mode') : 'class';
    $manage = can('timetable.manage');
    $v = $manage && int_in('version') ? tfind('timetable_versions', int_in('version')) : latest_published();
    if (!$v) abort(404, t('No timetable has been published yet.'));
    if (role() === 'teacher' && !$manage) { $mode = 'teacher'; $keys = [uid()]; }
    elseif (get('all')) $keys = array_map('intval', array_keys(['class' => classes_list(), 'teacher' => teachers_list(), 'room' => pairs('SELECT id, name FROM rooms WHERE school_id=? ORDER BY name', [$sid])][$mode]));
    else $keys = [int_in('key') ?: abort(400)];
    if ($mode === 'teacher' && get('all')) $keys = array_map('intval', array_column(all('SELECT DISTINCT e.teacher_id FROM timetable_entries e JOIN users u ON u.id=e.teacher_id WHERE e.version_id=? AND e.teacher_id IS NOT NULL ORDER BY u.name', [$v['id']]), 'teacher_id'));
    audit('timetable.pdf', 'timetable_version', $v['id'], 'success', ['mode' => $mode, 'count' => count($keys)]);
    doc_layout_start(t('Timetable') . ' — ' . $v['name'], true);
    foreach ($keys as $k) echo tt_doc_page($v, $mode, $k);
    doc_layout_end();
    exit;
}

// Teacher: own timetable
if ($a === 'mine') {
    require_sms(['teacher']);
    $v = latest_published();
    sms_layout_start(t('My timetable'), $v ? $v['name'] : '');
    echo $v ? '<div class="text-end mb-2 no-print"><a class="btn btn-sm btn-primary" target="_blank" href="' . e(url('sms/timetable', ['a' => 'pdf', 'mode' => 'teacher', 'key' => uid()])) . '"><i class="bi bi-file-earmark-pdf"></i> ' . e(t('My timetable (PDF)')) . '</a></div>' . tt_grid((int)$v['id'], 'teacher', uid(), false) : empty_state(t('No timetable has been published yet.'), 'calendar');
    $subs = all('SELECT sa.*, e.day, p.name pname, c.name cname, s.name sname FROM substitute_assignments sa JOIN timetable_entries e ON e.id=sa.entry_id JOIN periods p ON p.id=e.period_id JOIN classes c ON c.id=e.class_id JOIN subjects s ON s.id=e.subject_id WHERE sa.substitute_id=? AND sa.date>=CURDATE() ORDER BY sa.date', [uid()]);
    if ($subs) {
        echo '<div class="card shadow-sm mt-3"><div class="card-body"><h2 class="h6">' . e(t('Substitution duties')) . '</h2>';
        foreach ($subs as $s) echo '<div class="border-bottom py-1">' . e(fdate($s['date'])) . ' · ' . e($s['pname']) . ' · ' . e($s['cname']) . ' · ' . e($s['sname']) . '</div>';
        echo '</div></div>';
    }
    sms_layout_end();
    exit;
}

if (!can('timetable.manage')) {
    // Owners (view) see the published timetable by class
    $v = latest_published();
    $cls = int_in('class') ?: (int) val('SELECT id FROM classes WHERE school_id=? ORDER BY name LIMIT 1', [$sid]);
    sms_layout_start(t('Timetable'), $v ? $v['name'] : '');
    echo '<form class="mb-3" action="index.php"><input type="hidden" name="r" value="sms/timetable"><select class="form-select form-select-sm w-auto" name="class" onchange="this.form.submit()">' . sel(classes_list(), $cls, false) . '</select></form>';
    if ($v) echo '<div class="mb-2"><a class="btn btn-sm btn-light" target="_blank" href="' . e(url('sms/timetable', ['a' => 'pdf', 'mode' => 'class', 'key' => $cls])) . '"><i class="bi bi-file-earmark-pdf"></i> PDF</a></div>';
    echo $v && $cls ? tt_grid((int)$v['id'], 'class', $cls, false) : empty_state(t('No timetable has been published yet.'), 'calendar');
    sms_layout_end();
    exit;
}

// ----------------------------------------------------------------- Admin actions
if (is_post()) {
    csrf_check();
    if ($a === 'generate') {
        $lockFrom = int_in('lock_from') ?: null;
        if ($lockFrom) tfind('timetable_versions', $lockFrom);
        if (!school_has('solver') && post('engine') !== 'manual') {
            flash('warning', t('The automatic solver is part of the Professional plan. A blank draft was created for manual timetabling.'));
            $vid = insert('timetable_versions', ['school_id' => $sid, 'term_id' => current_term()['id'] ?? null, 'name' => post('name') ?: t('Manual timetable'), 'solver' => 'manual', 'created_by' => uid()]);
            redirect(url('sms/timetable', ['a' => 'version', 'id' => $vid]));
        }
        if (post('engine') === 'manual') {
            $vid = insert('timetable_versions', ['school_id' => $sid, 'term_id' => current_term()['id'] ?? null, 'name' => post('name') ?: t('Manual timetable'), 'solver' => 'manual', 'created_by' => uid()]);
            audit('timetable.create_manual', 'timetable_version', $vid);
            redirect(url('sms/timetable', ['a' => 'version', 'id' => $vid]));
        }
        @set_time_limit(120);
        $P = tt_build_problem($sid, $lockFrom);
        try {
            $res = config('solver.engine') === 'ortools' ? tt_solve_ortools($P) : tt_solve_php($P);
        } catch (Throwable $e) {
            log_line('solver.log', $e->getMessage());
            flash('warning', t('The OR-Tools service is unavailable; the built-in solver was used.'));
            $res = tt_solve_php($P);
        }
        $vid = tt_store_result($sid, $P, $res, post('name') ?: (t('Generated') . ' ' . date('d/m H:i')), current_term()['id'] ?? null, uid());
        audit('timetable.generate', 'timetable_version', $vid, $res['status'] === 'ok' ? 'success' : 'failure', ['status' => $res['status'], 'stats' => $res['stats']]);
        flash($res['status'] === 'ok' ? 'success' : 'warning', $res['status'] === 'ok' ? t('A valid timetable was generated with no hard conflicts.') : t('The constraints cannot all be satisfied. Nothing clashes, but some lessons are unplaced — see diagnostics.'));
        redirect(url('sms/timetable', ['a' => 'version', 'id' => $vid]));
    }
    if ($a === 'bell') {
        if ($err = setup_bell_schedule($sid, $_POST, (bool) post('reset'))) { flash('error', $err); redirect(url('sms/timetable')); }
        flash('success', t('School day rebuilt. Generate the timetable again to use the new periods.'));
        redirect(url('sms/timetable'));
    }
    if ($a === 'constraint_add') {
        $kind = post('kind');
        $params = json_decode((string)post('params', '{}'), true) ?: [];
        if ($kind === 'teacher_max_day' && int_in('teacher_id')) {
            $tch = tfind('users', int_in('teacher_id'));
            $params = ['teacher_id' => (int)$tch['id'], 'max' => max(1, min(12, int_in('mx', 5)))];
            $_POST['note'] = t(':t teaches at most :n periods a day.', ['t' => $tch['name'], 'n' => $params['max']]);
        }
        if (!in_array($kind, ['teacher_unavailable', 'teacher_max_day', 'subject_morning'], true)) abort(400);
        insert('timetable_constraints', ['school_id' => $sid, 'kind' => $kind, 'params' => json_encode($params), 'hard' => (int)post('hard'), 'weight' => max(1, (int)post('weight', 1)), 'note' => mb_substr((string)post('note'), 0, 255), 'source' => post('source') === 'ai' ? 'ai' : 'admin']);
        if ($kind === 'teacher_unavailable' && !empty($params['teacher_id'])) {
            // Also reflect on the teacher availability grid for hard unavailability
            foreach (tt_teaching_periods($sid) as $p) {
                if ($params['part'] === 'all' || ($params['part'] === 'morning' && $p['start_time'] < '12:00:00') || ($params['part'] === 'afternoon' && $p['start_time'] >= '12:00:00')) {
                    q('INSERT IGNORE INTO teacher_unavailability (school_id, teacher_id, day, period_id) VALUES (?,?,?,?)', [$sid, (int)$params['teacher_id'], (int)$params['day'], $p['id']]);
                }
            }
        }
        audit('timetable.constraint_add', 'timetable_constraint', null, 'success', ['kind' => $kind]);
        flash('success', t('Constraint added.'));
        redirect(url('sms/timetable'));
    }
    if ($a === 'constraint_del') {
        $c = tfind('timetable_constraints', int_in('id'));
        q('DELETE FROM timetable_constraints WHERE id=?', [$c['id']]);
        flash('success', t('Constraint removed.'));
        redirect(url('sms/timetable'));
    }
    if ($a === 'entry_save') {
        $id = int_in('id');
        $vid = $id ? (int)tfind('timetable_entries', $id)['version_id'] : int_in('version');
        $v = tfind('timetable_versions', $vid);
        if ($v['status'] !== 'draft') { flash('error', t('Only draft versions can be edited. Duplicate the published version first.')); back(); }
        $d = ['class_id' => (int)tfind('classes', int_in('class_id'))['id'], 'subject_id' => (int)tfind('subjects', int_in('subject_id'))['id'], 'teacher_id' => int_in('teacher_id') ?: null, 'room_id' => int_in('room_id') ?: null, 'day' => int_in('day'), 'period_id' => (int)tfind('periods', int_in('period_id'))['id'], 'locked' => post('locked') ? 1 : 0];
        if ($d['teacher_id']) tfind('users', $d['teacher_id']);
        if ($d['room_id']) tfind('rooms', $d['room_id']);
        // Conflict check before saving (SMS-FR-034)
        $clash = [];
        $base = 'SELECT COUNT(*) FROM timetable_entries WHERE version_id=? AND day=? AND period_id=? AND id<>?';
        $args = [$vid, $d['day'], $d['period_id'], $id];
        if (val($base . ' AND class_id=?', array_merge($args, [$d['class_id']]))) $clash[] = t('class already has a lesson');
        if ($d['teacher_id'] && val($base . ' AND teacher_id=?', array_merge($args, [$d['teacher_id']]))) $clash[] = t('teacher is already teaching');
        if ($d['room_id'] && val($base . ' AND room_id=?', array_merge($args, [$d['room_id']]))) $clash[] = t('room is occupied');
        if ($d['teacher_id'] && val('SELECT 1 FROM teacher_unavailability WHERE teacher_id=? AND day=? AND period_id=?', [$d['teacher_id'], $d['day'], $d['period_id']])) $clash[] = t('teacher is unavailable');
        if ($clash && !post('force')) {
            flash('error', t('Hard conflict: :c. Choose another slot (or save as a draft clash to resolve later).', ['c' => implode(', ', $clash)]));
            back();
        }
        if ($id) update('timetable_entries', $d, 'id=? AND school_id=?', [$id, $sid]);
        else $id = insert('timetable_entries', $d + ['school_id' => $sid, 'version_id' => $vid]);
        update('timetable_versions', ['hard_conflicts' => count(tt_conflicts($vid))], 'id=?', [$vid]);
        audit('timetable.entry_save', 'timetable_entry', $id, 'success', ['version' => $vid, 'clash' => $clash]);
        flash($clash ? 'warning' : 'success', $clash ? t('Saved with a conflict — this version cannot be published until it is resolved.') : t('Saved.'));
        redirect(url('sms/timetable', ['a' => 'version', 'id' => $vid, 'mode' => 'class', 'key' => $d['class_id']]));
    }
    if ($a === 'entry_delete' || $a === 'entry_lock') {
        $en = tfind('timetable_entries', int_in('id'));
        $v = tfind('timetable_versions', $en['version_id']);
        if ($v['status'] !== 'draft') abort(403);
        if ($a === 'entry_delete') q('DELETE FROM timetable_entries WHERE id=?', [$en['id']]);
        else update('timetable_entries', ['locked' => $en['locked'] ? 0 : 1], 'id=?', [$en['id']]);
        update('timetable_versions', ['hard_conflicts' => count(tt_conflicts((int)$v['id']))], 'id=?', [$v['id']]);
        redirect(url('sms/timetable', ['a' => 'version', 'id' => $v['id'], 'mode' => 'class', 'key' => $en['class_id']]));
    }
    if ($a === 'lock_class') {
        $v = tfind('timetable_versions', int_in('id'));
        q('UPDATE timetable_entries SET locked=? WHERE version_id=? AND class_id=? AND school_id=?', [post('lock') ? 1 : 0, $v['id'], int_in('class'), $sid]);
        flash('success', t('Updated locks.'));
        back();
    }
    if ($a === 'publish') {
        $v = tfind('timetable_versions', int_in('id'));
        $conf = tt_conflicts((int)$v['id']);
        if ($conf) {
            audit('timetable.publish_blocked', 'timetable_version', $v['id'], 'denied', ['conflicts' => count($conf)]);
            flash('error', t('Publication blocked: :n hard conflict(s) must be resolved first.', ['n' => count($conf)]));
            back();
        }
        $diag = json_decode((string)$v['diagnostics'], true) ?: [];
        if (!empty($diag['unplaced']) && !post('accept_incomplete')) { flash('error', t('Some lessons are unplaced. Tick “Publish incomplete timetable” to confirm.')); back(); }
        tx(function () use ($v, $sid) {
            q("UPDATE timetable_versions SET status='archived' WHERE school_id=? AND status='published'", [$sid]);
            update('timetable_versions', ['status' => 'published', 'published_by' => uid(), 'published_at' => date('Y-m-d H:i:s'), 'hard_conflicts' => 0], 'id=?', [$v['id']]);
        });
        audit('timetable.publish', 'timetable_version', $v['id']);
        $teachers = array_column(all('SELECT DISTINCT teacher_id FROM timetable_entries WHERE version_id=? AND teacher_id IS NOT NULL', [$v['id']]), 'teacher_id');
        notify_many('sms', $teachers, t('New timetable published'), $v['name'], url('sms/timetable', ['a' => 'mine']));
        flash('success', t('Timetable published. Teachers have been notified.'));
        redirect(url('sms/timetable', ['a' => 'version', 'id' => $v['id']]));
    }
    if ($a === 'duplicate' || $a === 'archive') {
        $v = tfind('timetable_versions', int_in('id'));
        if ($a === 'archive') {
            update('timetable_versions', ['status' => 'archived'], 'id=?', [$v['id']]);
            audit('timetable.archive', 'timetable_version', $v['id']);
            redirect(url('sms/timetable'));
        }
        $nid = tx(function () use ($v, $sid) {
            $nid = insert('timetable_versions', ['school_id' => $sid, 'term_id' => $v['term_id'], 'name' => $v['name'] . ' (' . t('copy') . ')', 'solver' => 'manual', 'diagnostics' => $v['diagnostics'], 'created_by' => uid()]);
            q('INSERT INTO timetable_entries (school_id, version_id, class_id, subject_id, teacher_id, room_id, day, period_id, locked) SELECT school_id, ?, class_id, subject_id, teacher_id, room_id, day, period_id, locked FROM timetable_entries WHERE version_id=?', [$nid, $v['id']]);
            return $nid;
        });
        audit('timetable.duplicate', 'timetable_version', $nid, 'success', ['from' => $v['id']]);
        redirect(url('sms/timetable', ['a' => 'version', 'id' => $nid]));
    }
    if ($a === 'substitute') {
        $en = tfind('timetable_entries', int_in('entry'));
        $sub = tfind('users', int_in('substitute'));
        $date = preg_match('/^\d{4}-\d{2}-\d{2}$/', (string)post('date')) ? post('date') : date('Y-m-d');
        $id = insert('substitute_assignments', ['school_id' => $sid, 'entry_id' => $en['id'], 'date' => $date, 'original_teacher_id' => (int)$en['teacher_id'], 'substitute_id' => $sub['id'], 'created_by' => uid()]);
        notify('sms', (int)$sub['id'], t('Substitution request'), t('Please cover a lesson on :d.', ['d' => fdate($date)]), url('sms/timetable', ['a' => 'mine']), ['email']);
        audit('timetable.substitute', 'substitute_assignment', $id);
        flash('success', t('Substitute assigned and notified.'));
        redirect(url('sms/timetable', ['a' => 'substitutes']));
    }
}

if ($a === 'entry') {
    $id = int_in('id');
    $en = $id ? tfind('timetable_entries', $id) : ['version_id' => int_in('version'), 'day' => int_in('day'), 'period_id' => int_in('period'), 'class_id' => int_in('class'), 'teacher_id' => int_in('teacher'), 'room_id' => int_in('room'), 'subject_id' => 0, 'locked' => 0];
    $v = tfind('timetable_versions', $en['version_id']);
    sms_layout_start($id ? t('Edit lesson') : t('Add lesson'), $v['name']);
    $periods = pairs('SELECT id, CONCAT(name, " (", TIME_FORMAT(start_time, "%H:%i"), ")") FROM periods WHERE school_id=? AND is_break=0 ORDER BY sort', [$sid]);
    $dayOpts = [];
    foreach (tt_days($sid) as $d) $dayOpts[$d] = day_name($d);
    ?>
    <form method="post" action="<?= e(url('sms/timetable', ['a' => 'entry_save'])) ?>" class="card shadow-sm" style="max-width:720px"><div class="card-body row g-3"><?= csrf_field() ?>
      <input type="hidden" name="id" value="<?= (int)$id ?>"><input type="hidden" name="version" value="<?= (int)$v['id'] ?>">
      <div class="col-md-6"><label class="form-label"><?= e(t('Class')) ?></label><select class="form-select" name="class_id" required><?= sel(classes_list(), $en['class_id']) ?></select></div>
      <div class="col-md-6"><label class="form-label"><?= e(t('Subject')) ?></label><select class="form-select" name="subject_id" required><?= sel(subjects_list(), $en['subject_id']) ?></select></div>
      <div class="col-md-6"><label class="form-label"><?= e(t('Teacher')) ?></label><select class="form-select" name="teacher_id"><?= sel(teachers_list(), $en['teacher_id']) ?></select></div>
      <div class="col-md-6"><label class="form-label"><?= e(t('Room')) ?></label><select class="form-select" name="room_id"><?= sel(pairs('SELECT id, name FROM rooms WHERE school_id=? ORDER BY name', [$sid]), $en['room_id']) ?></select></div>
      <div class="col-md-6"><label class="form-label"><?= e(t('Day')) ?></label><select class="form-select" name="day" required><?= sel($dayOpts, $en['day'], false) ?></select></div>
      <div class="col-md-6"><label class="form-label"><?= e(t('Period')) ?></label><select class="form-select" name="period_id" required><?= sel($periods, $en['period_id'], false) ?></select></div>
      <div class="col-12"><div class="form-check"><input class="form-check-input" type="checkbox" name="locked" value="1" id="lk"<?= $en['locked'] ? ' checked' : '' ?>><label class="form-check-label" for="lk"><?= e(t('Lock this lesson (kept when regenerating)')) ?></label></div>
        <div class="form-check"><input class="form-check-input" type="checkbox" name="force" value="1" id="fc"><label class="form-check-label text-danger" for="fc"><?= e(t('Save even if it clashes (blocks publication until resolved)')) ?></label></div></div>
      <div class="col-12 d-flex gap-2"><button class="btn btn-primary"><?= e(t('Save')) ?></button><a class="btn btn-light" href="<?= e(url('sms/timetable', ['a' => 'version', 'id' => $v['id']])) ?>"><?= e(t('Cancel')) ?></a>
    </div></div></form>
    <?php if ($id): ?>
      <div class="mt-2 d-flex gap-2"><?= post_button(url('sms/timetable', ['a' => 'entry_lock']), e($en['locked'] ? t('Unlock') : t('Lock')), 'btn-sm btn-outline-secondary', '', ['id' => $id]) ?> <?= post_button(url('sms/timetable', ['a' => 'entry_delete']), e(t('Delete lesson')), 'btn-sm btn-outline-danger', t('Delete this lesson?'), ['id' => $id]) ?></div>
    <?php endif;
    sms_layout_end();
    exit;
}

if ($a === 'version') {
    $v = tfind('timetable_versions', int_in('id'));
    $mode = in_array(get('mode'), ['class', 'teacher', 'room'], true) ? get('mode') : 'class';
    $opts = ['class' => classes_list(), 'teacher' => teachers_list(), 'room' => pairs('SELECT id, name FROM rooms WHERE school_id=? ORDER BY name', [$sid])][$mode];
    $key = int_in('key') ?: (int) array_key_first($opts);
    $conf = tt_conflicts((int)$v['id']);
    $clashIds = [];
    foreach ($conf as $c) $clashIds = array_merge($clashIds, $c['entry_ids']);
    $diag = json_decode((string)$v['diagnostics'], true) ?: [];
    sms_layout_start($v['name'], t('Status') . ': ' . t(ucfirst($v['status'])) . ' · ' . t('Solver') . ': ' . ($v['solver'] ?? '—'));
    echo '<div class="d-flex flex-wrap gap-2 mb-3 no-print"><div class="btn-group btn-group-sm">';
    foreach (['class' => 'By class', 'teacher' => 'By teacher', 'room' => 'By room'] as $m => $l) echo '<a class="btn ' . ($m === $mode ? 'btn-primary' : 'btn-light') . '" href="' . e(url('sms/timetable', ['a' => 'version', 'id' => $v['id'], 'mode' => $m])) . '">' . e(t($l)) . '</a>';
    echo '</div><form action="index.php"><input type="hidden" name="r" value="sms/timetable"><input type="hidden" name="a" value="version"><input type="hidden" name="id" value="' . (int)$v['id'] . '"><input type="hidden" name="mode" value="' . e($mode) . '"><select class="form-select form-select-sm" name="key" onchange="this.form.submit()">' . sel($opts, $key, false) . '</select></form>';
    echo '<div class="ms-auto d-flex gap-2">';
    if ($v['status'] === 'draft') {
        echo '<form method="post" action="' . e(url('sms/timetable', ['a' => 'publish'])) . '" class="d-flex gap-2 align-items-center">' . csrf_field() . '<input type="hidden" name="id" value="' . (int)$v['id'] . '">' . (!empty($diag['unplaced']) ? '<label class="small"><input type="checkbox" name="accept_incomplete" value="1"> ' . e(t('Publish incomplete timetable')) . '</label>' : '') . '<button class="btn btn-sm btn-success"' . ($conf ? ' disabled title="' . e(t('Resolve conflicts first')) . '"' : '') . '><i class="bi bi-send"></i> ' . e(t('Publish')) . '</button></form>';
        if ($mode === 'class') echo post_button(url('sms/timetable', ['a' => 'lock_class']), '<i class="bi bi-lock"></i> ' . e(t('Lock class')), 'btn-sm btn-outline-secondary', '', ['id' => $v['id'], 'class' => $key, 'lock' => 1]);
    }
    echo post_button(url('sms/timetable', ['a' => 'duplicate']), '<i class="bi bi-files"></i> ' . e(t('Duplicate')), 'btn-sm btn-light', '', ['id' => $v['id']]);
    if ($v['status'] !== 'archived') echo post_button(url('sms/timetable', ['a' => 'archive']), e(t('Archive')), 'btn-sm btn-light', t('Archive this version?'), ['id' => $v['id']]);
    echo '<a class="btn btn-sm btn-light" target="_blank" href="' . e(url('sms/timetable', ['a' => 'pdf', 'version' => $v['id'], 'mode' => $mode, 'key' => $key])) . '"><i class="bi bi-file-earmark-pdf"></i> PDF</a><a class="btn btn-sm btn-light" target="_blank" href="' . e(url('sms/timetable', ['a' => 'pdf', 'version' => $v['id'], 'mode' => $mode, 'all' => 1])) . '"><i class="bi bi-files"></i> ' . e(t('All (PDF)')) . '</a></div></div>';
    if ($conf) {
        echo '<div class="alert alert-danger"><strong>' . e(t(':n hard conflict(s) detected', ['n' => count($conf)])) . '</strong><ul class="mb-0 small">';
        foreach ($conf as $c) echo '<li>' . e(t(ucfirst($c['type']))) . ' · ' . e(day_name($c['day'])) . ' · ' . e((string)val('SELECT name FROM periods WHERE id=?', [$c['period_id']])) . ' · ' . e(t('entries')) . ' #' . e(implode(', #', $c['entry_ids'])) . '</li>';
        echo '</ul></div>';
    }
    echo '<div class="card shadow-sm"><div class="card-body">' . tt_grid((int)$v['id'], $mode, $key, $v['status'] === 'draft', $clashIds) . '</div></div>';
    if ($diag) {
        echo '<div class="card shadow-sm mt-3 no-print"><div class="card-body"><h2 class="h6">' . e(t('Solver diagnostics')) . '</h2>';
        if (!empty($diag['stats'])) echo '<div class="small text-muted mb-2">' . e(t('Engine')) . ': ' . e($diag['stats']['engine'] ?? '') . ' · ' . e(t('lesson units')) . ': ' . (int)($diag['stats']['units'] ?? 0) . ' · ' . e(t('teacher gaps')) . ': ' . (int)($diag['stats']['teacher_gaps'] ?? 0) . ' · ' . e($diag['stats']['seconds'] ?? '') . 's</div>';
        foreach ($diag['diagnostics'] ?? [] as $d) echo '<div class="small"><span class="badge text-bg-' . ($d['level'] === 'error' ? 'danger' : 'warning') . '">' . e(t($d['level'])) . '</span> ' . e($d['msg']) . '</div>';
        if (empty($diag['diagnostics'])) echo '<div class="small text-success"><i class="bi bi-check-circle"></i> ' . e(t('All hard constraints satisfied.')) . '</div>';
        if (!empty($diag['diagnostics'])) {
            if (get('explain')) {
                $txt = implode("\n", array_map(fn($d) => '- ' . $d['msg'], $diag['diagnostics']));
                $r = ai_run('timetable_explain', 'timetable_explain', ['diagnostics' => $txt]);
                echo '<div class="mt-3">' . ai_note($r) . '<div style="white-space:pre-wrap" class="small">' . e($r['text']) . '</div></div>';
            } else echo '<a class="btn btn-sm btn-outline-primary mt-2" href="' . e(url('sms/timetable', ['a' => 'version', 'id' => $v['id'], 'mode' => $mode, 'key' => $key, 'explain' => 1])) . '"><i class="bi bi-stars"></i> ' . e(t('Explain with AI')) . '</a>';
        }
        echo '</div></div>';
    }
    sms_layout_end();
    exit;
}

if ($a === 'substitutes') {
    $v = latest_published();
    $date = preg_match('/^\d{4}-\d{2}-\d{2}$/', (string)get('date')) ? get('date') : date('Y-m-d');
    $teacher = int_in('teacher');
    sms_layout_start(t('Substitute teachers'));
    echo '<form class="row g-2 mb-3" action="index.php"><input type="hidden" name="r" value="sms/timetable"><input type="hidden" name="a" value="substitutes"><div class="col-md-3"><input class="form-control" type="date" name="date" value="' . e($date) . '"></div><div class="col-md-4"><select class="form-select" name="teacher">' . sel(teachers_list(), $teacher, true, t('Absent teacher')) . '</select></div><div class="col-md-2"><button class="btn btn-primary w-100">' . e(t('Find lessons')) . '</button></div></form>';
    if (!$v) echo empty_state(t('Publish a timetable first.'));
    elseif ($teacher) {
        $dow = (int)date('N', strtotime($date));
        $lessons = all('SELECT e.*, p.name pname, c.name cname, s.name sname FROM timetable_entries e JOIN periods p ON p.id=e.period_id JOIN classes c ON c.id=e.class_id JOIN subjects s ON s.id=e.subject_id WHERE e.version_id=? AND e.teacher_id=? AND e.day=? ORDER BY p.sort', [$v['id'], $teacher, $dow]);
        if (!$lessons) echo empty_state(t('This teacher has no lessons that day.'));
        foreach ($lessons as $l) {
            $cands = tt_substitutes($l, $date);
            echo '<div class="card shadow-sm mb-2"><div class="card-body"><strong>' . e($l['pname']) . '</strong> · ' . e($l['cname']) . ' · ' . e($l['sname']) . '<div class="mt-2">';
            if (!$cands) echo '<span class="text-muted small">' . e(t('No free teacher in this period.')) . '</span>';
            foreach ($cands as $c) echo '<form method="post" action="' . e(url('sms/timetable', ['a' => 'substitute'])) . '" class="d-flex justify-content-between align-items-center border-bottom py-1">' . csrf_field() . '<input type="hidden" name="entry" value="' . (int)$l['id'] . '"><input type="hidden" name="substitute" value="' . (int)$c['id'] . '"><input type="hidden" name="date" value="' . e($date) . '"><span>' . e($c['name']) . ' <span class="small text-muted">' . e($c['why']) . '</span></span><button class="btn btn-sm btn-outline-primary">' . e(t('Assign')) . '</button></form>';
            echo '</div></div></div>';
        }
    }
    sms_layout_end();
    exit;
}

// ----------------------------------------------------------------- Index (admin)
$versions = all('SELECT v.*, u.name by_name, (SELECT COUNT(*) FROM timetable_entries e WHERE e.version_id=v.id) n FROM timetable_versions v LEFT JOIN users u ON u.id=v.created_by WHERE v.school_id=? ORDER BY v.created_at DESC LIMIT 30', [$sid]);
$constraints = all('SELECT * FROM timetable_constraints WHERE school_id=? ORDER BY created_at DESC', [$sid]);
$proposal = null;
if (get('nl')) {
    $proposal = tt_parse_preference((string)get('nl'), $sid);
}
sms_layout_start(t('Timetable'), t('Constraint solver · versions · publication'));
$teachersMap = teachers_list();
$subjectsMap = subjects_list();
?>
<div class="row g-3">
  <div class="col-lg-7">
    <div class="card shadow-sm"><div class="card-body">
      <h2 class="h6"><?= e(t('Generate a timetable')) ?></h2>
      <p class="small text-muted"><?= e(t('The solver uses classes, curriculum (periods per week, double periods), teacher assignments, availability, rooms and the constraints on the right. Hard rules are never broken; if they cannot all be met you get diagnostics instead of clashes.')) ?></p>
      <form method="post" action="<?= e(url('sms/timetable', ['a' => 'generate'])) ?>" class="row g-2"><?= csrf_field() ?>
        <div class="col-md-5"><input class="form-control" name="name" placeholder="<?= e(t('Version name')) ?>" value="<?= e((current_term()['name'] ?? '') . ' v' . (count($versions) + 1)) ?>"></div>
        <div class="col-md-4"><select class="form-select" name="lock_from"><?= sel(pairs('SELECT id, name FROM timetable_versions WHERE school_id=? ORDER BY created_at DESC', [$sid]), '', true, t('Keep locked lessons from…')) ?></select></div>
        <div class="col-md-3"><select class="form-select" name="engine"><option value="solver"><?= e(t('Auto-generate')) ?></option><option value="manual"><?= e(t('Blank (manual)')) ?></option></select></div>
        <div class="col-12"><button class="btn btn-primary"><i class="bi bi-cpu"></i> <?= e(t('Generate')) ?></button> <a class="btn btn-light" href="<?= e(url('sms/timetable', ['a' => 'substitutes'])) ?>"><i class="bi bi-person-check"></i> <?= e(t('Substitutes')) ?></a>
          <?php if (!school_has('solver')): ?><span class="badge text-bg-warning ms-2"><?= e(t('The timetable solver is not included in your plan')) ?></span><?php endif; ?></div>
      </form>
    </div></div>
    <div class="card shadow-sm mt-3"><div class="card-body">
      <h2 class="h6"><?= e(t('Versions')) ?></h2>
      <div class="table-responsive"><table class="table table-sm align-middle"><thead><tr><th><?= e(t('Name')) ?></th><th><?= e(t('Status')) ?></th><th><?= e(t('Lessons')) ?></th><th><?= e(t('Conflicts')) ?></th><th><?= e(t('Created')) ?></th></tr></thead><tbody>
      <?php foreach ($versions as $v): ?><tr><td><a href="<?= e(url('sms/timetable', ['a' => 'version', 'id' => $v['id']])) ?>"><?= e($v['name']) ?></a><div class="x-small text-muted"><?= e($v['solver']) ?></div></td><td><?= badge($v['status']) ?></td><td><?= (int)$v['n'] ?></td><td><?= $v['hard_conflicts'] ? '<span class="text-danger">' . (int)$v['hard_conflicts'] . '</span>' : '0' ?></td><td class="small"><?= e(fdate($v['created_at'], true)) ?><br><?= e($v['by_name']) ?></td></tr><?php endforeach; ?>
      <?php if (!$versions): ?><tr><td colspan="5"><?= empty_state(t('No timetable versions yet.')) ?></td></tr><?php endif; ?>
      </tbody></table></div>
    </div></div>
  </div>
  <div class="col-lg-5">
    <?php $pub = latest_published(); $periodsNow = all('SELECT * FROM periods WHERE school_id=? ORDER BY sort, start_time', [$sid]); ?>
    <div class="card shadow-sm mb-3"><div class="card-body">
      <h2 class="h6"><i class="bi bi-file-earmark-pdf text-primary"></i> <?= e(t('Print timetables')) ?></h2>
      <?php if ($pub): ?>
        <p class="small text-muted mb-2"><?= e(t('Published version:')) ?> <strong><?= e($pub['name']) ?></strong></p>
        <div class="d-flex flex-wrap gap-2">
          <a class="btn btn-sm btn-primary" target="_blank" href="<?= e(url('sms/timetable', ['a' => 'pdf', 'mode' => 'class', 'all' => 1])) ?>"><i class="bi bi-people"></i> <?= e(t('All class timetables')) ?></a>
          <a class="btn btn-sm btn-outline-primary" target="_blank" href="<?= e(url('sms/timetable', ['a' => 'pdf', 'mode' => 'teacher', 'all' => 1])) ?>"><i class="bi bi-person-video3"></i> <?= e(t('All teachers’ personal timetables')) ?></a>
          <a class="btn btn-sm btn-outline-primary" target="_blank" href="<?= e(url('sms/timetable', ['a' => 'pdf', 'mode' => 'room', 'all' => 1])) ?>"><i class="bi bi-door-open"></i> <?= e(t('Room timetables')) ?></a>
        </div>
      <?php else: ?><div class="small text-muted"><?= e(t('Publish a timetable version to print class and personal timetables.')) ?></div><?php endif; ?>
    </div></div>
    <div class="card shadow-sm mb-3"><div class="card-body">
      <h2 class="h6"><i class="bi bi-bell text-primary"></i> <?= e(t('Bell schedule')) ?></h2>
      <?php if ($periodsNow): ?><div class="d-flex flex-wrap gap-1 mb-2"><?php foreach ($periodsNow as $p): ?><span class="chip"<?= $p['is_break'] ? ' style="background:#FFF1D6;color:#9A6200"' : '' ?>><?= e($p['name']) ?> <?= e(substr($p['start_time'], 0, 5)) ?>–<?= e(substr($p['end_time'], 0, 5)) ?></span><?php endforeach; ?></div><?php endif; ?>
      <details<?= $periodsNow ? '' : ' open' ?>><summary class="small text-primary mb-2"><?= e($periodsNow ? t('Rebuild the school day (short and long break)') : t('Build the school day')) ?></summary>
        <?= bell_schedule_form(url('sms/timetable', ['a' => 'bell']), (bool) val('SELECT 1 FROM timetable_entries WHERE school_id=? LIMIT 1', [$sid])) ?>
      </details>
    </div></div>
    <div class="card shadow-sm"><div class="card-body">
      <h2 class="h6"><i class="bi bi-stars"></i> <?= e(t('Describe a preference')) ?></h2>
      <form action="index.php" class="d-flex gap-2"><input type="hidden" name="r" value="sms/timetable"><input class="form-control form-control-sm" name="nl" value="<?= e(get('nl', '')) ?>" placeholder="<?= e(t('e.g. Mr Tabi is not available on Friday afternoon')) ?>"><button class="btn btn-sm btn-outline-primary"><?= e(t('Propose')) ?></button></form>
      <?php if (get('nl')): ?>
        <?php if ($proposal): ?>
          <div class="alert alert-info small mt-2 mb-0"><?= e(t('Proposed rule:')) ?> <strong><?= e($proposal['summary']) ?></strong> (<?= e($proposal['hard'] ? t('hard') : t('soft')) ?>)
            <form method="post" action="<?= e(url('sms/timetable', ['a' => 'constraint_add'])) ?>" class="mt-2"><?= csrf_field() ?><input type="hidden" name="kind" value="<?= e($proposal['kind']) ?>"><input type="hidden" name="params" value="<?= e(json_encode($proposal['params'])) ?>"><input type="hidden" name="hard" value="<?= (int)$proposal['hard'] ?>"><input type="hidden" name="note" value="<?= e($proposal['summary']) ?>"><input type="hidden" name="source" value="ai"><button class="btn btn-sm btn-primary"><?= e(t('Accept rule')) ?></button></form></div>
        <?php else: ?><div class="alert alert-warning small mt-2 mb-0"><?= e(t('Could not turn that into a rule. Mention a teacher and day, a maximum number of periods, or a subject in the morning.')) ?></div><?php endif; ?>
      <?php endif; ?>
      <hr>
      <h2 class="h6"><?= e(t('Constraints')) ?></h2>
      <?php foreach ($constraints as $c): $p = json_decode($c['params'], true) ?: []; ?>
        <div class="d-flex justify-content-between align-items-center border-bottom py-1 small"><span><span class="badge text-bg-<?= $c['hard'] ? 'danger' : 'secondary' ?>"><?= e($c['hard'] ? t('hard') : t('soft')) ?></span> <?= e($c['note'] ?: $c['kind']) ?><?= $c['source'] === 'ai' ? ' <i class="bi bi-stars text-primary" title="AI"></i>' : '' ?></span><?= post_button(url('sms/timetable', ['a' => 'constraint_del']), '<i class="bi bi-x"></i>', 'btn-sm btn-link text-danger', '', ['id' => $c['id']]) ?></div>
      <?php endforeach; if (!$constraints) echo '<div class="small text-muted">' . e(t('Built-in hard rules always apply: no class, teacher or room clash; teacher availability; daily maximums; weekly periods; double periods.')) . '</div>'; ?>
      <form method="post" action="<?= e(url('sms/timetable', ['a' => 'constraint_add'])) ?>" class="row g-2 mt-2"><?= csrf_field() ?>
        <input type="hidden" name="kind" value="teacher_max_day"><input type="hidden" name="hard" value="1">
        <div class="col-7"><select class="form-select form-select-sm" name="teacher_id" required><?= sel($teachersMap, '', true, t('Teacher max/day')) ?></select></div>
        <div class="col-2"><input class="form-control form-control-sm" name="mx" type="number" value="5" min="1" max="10"></div>
        <div class="col-3"><button class="btn btn-sm btn-outline-primary w-100"><?= e(t('Add')) ?></button></div>
      </form>
    </div></div>
  </div>
</div>
<?php sms_layout_end();
