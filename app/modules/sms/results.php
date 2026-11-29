<?php
/** Results workflow, report cards, analytics (SMS-FR-063..067). */
require_sms();
$a = action();
$sid = sid();

require_once __DIR__ . '/_results_lib.php';

if (is_post()) {
    csrf_check();
    if (in_array($a, ['approve', 'return', 'publish', 'reopen'], true)) {
        require_perm('results.approve');
        $ids = array_map('intval', (array)($_POST['ids'] ?? [int_in('id')]));
        $n = 0;
        foreach ($ids as $id) {
            $rs = one('SELECT * FROM result_submissions WHERE id=? AND school_id=?', [$id, $sid]);
            if (!$rs) continue;
            $from = $rs['status'];
            $allowed = ['approve' => ['submitted'], 'return' => ['submitted'], 'publish' => ['approved'], 'reopen' => ['approved', 'published']][$a];
            if (!in_array($from, $allowed, true)) continue;
            $to = ['approve' => 'approved', 'return' => 'returned', 'publish' => 'published', 'reopen' => 'returned'][$a];
            $note = trim((string)post('note'));
            if (in_array($a, ['return', 'reopen'], true) && $note === '') { flash('error', t('A reason is required.')); back(); }
            update('result_submissions', ['status' => $to, 'reviewed_by' => uid(), 'reviewed_at' => date('Y-m-d H:i:s'), 'note' => $note ?: $rs['note']], 'id=?', [$id]);
            audit('results.' . $a, 'result_submission', $id, 'success', ['from' => $from, 'to' => $to, 'reason' => $note ?: null]);
            if (in_array($a, ['return', 'reopen'], true) && $rs['submitted_by']) notify('sms', (int)$rs['submitted_by'], t('Mark sheet returned'), $note, url('sms/marks', ['a' => 'enter', 'exam' => $rs['exam_id'], 'class' => $rs['class_id'], 'subject' => $rs['subject_id']]), ['email']);
            $n++;
        }
        flash('success', t(':n sheet(s) updated.', ['n' => $n]));
        back();
    }
    if ($a === 'generate') {
        require_perm('results.approve');
        $term = tfind('terms', int_in('term'));
        $classes = int_in('class') ? [tfind('classes', int_in('class'))] : all('SELECT * FROM classes WHERE school_id=?', [$sid]);
        $n = 0;
        foreach ($classes as $c) $n += compute_report_cards((int)$term['id'], (int)$c['id']);
        audit('results.report_cards_generated', 'term', $term['id'], 'success', ['count' => $n]);
        flash('success', t(':n report cards generated (drafts). Published cards are never overwritten.', ['n' => $n]));
        redirect(url('sms/results', ['a' => 'cards', 'term' => $term['id'], 'class' => int_in('class')]));
    }
    if ($a === 'cards_publish' || $a === 'cards_unpublish') {
        require_perm('results.approve');
        $term = tfind('terms', int_in('term'));
        $cls = tfind('classes', int_in('class'));
        if ($a === 'cards_unpublish' && trim((string)post('note')) === '') { flash('error', t('A reason is required.')); back(); }
        $to = $a === 'cards_publish' ? 'published' : 'draft';
        $n = q('UPDATE report_cards SET status=?, principal_remark=COALESCE(NULLIF(?, ""), principal_remark) WHERE school_id=? AND term_id=? AND class_id=?', [$to, (string)post('principal_remark'), $sid, $term['id'], $cls['id']])->rowCount();
        audit('results.report_cards_' . ($to === 'published' ? 'published' : 'withdrawn'), 'class', $cls['id'], 'success', ['term' => $term['id'], 'count' => $n, 'reason' => post('note')]);
        if ($to === 'published') {
            foreach (all('SELECT student_id FROM report_cards WHERE term_id=? AND class_id=?', [$term['id'], $cls['id']]) as $rc) notify_guardians((int)$rc['student_id'], t('Report card available'), $term['name'], url('sms/parent', ['a' => 'results', 'id' => $rc['student_id']]), ['email', 'sms']);
        }
        flash('success', t('Report cards updated.'));
        back();
    }
    if ($a === 'remark') {
        require_perm('results.approve');
        $rc = tfind('report_cards', int_in('id'));
        if ($rc['status'] === 'published') { flash('error', t('Withdraw publication first to edit remarks.')); back(); }
        update('report_cards', ['teacher_remark' => mb_substr((string)post('teacher_remark'), 0, 255), 'principal_remark' => mb_substr((string)post('principal_remark'), 0, 255)], 'id=?', [$rc['id']]);
        audit('results.remark', 'report_card', $rc['id']);
        back();
    }
}

if ($a === 'sheet') {
    require_perm('results.approve');
    $rs = tfind('result_submissions', int_in('id'));
    redirect(url('sms/marks', ['a' => 'enter', 'exam' => $rs['exam_id'], 'class' => $rs['class_id'], 'subject' => $rs['subject_id']]));
}

if ($a === 'card') {
    $st = guard_student(int_in('student'));
    $rc = one('SELECT * FROM report_cards WHERE term_id=? AND student_id=? AND school_id=?', [int_in('term'), $st['id'], $sid]);
    if (!$rc) abort(404, t('Report card not generated yet.'));
    if (role() === 'parent' && $rc['status'] !== 'published') abort(403, t('This report card is not published yet.'));
    if (role() === 'teacher') abort(403);
    audit('results.report_card_view', 'report_card', $rc['id']);
    require_doc('report_card');
    doc_layout_start(t('Report card') . ' — ' . $st['last_name'] . ' ' . $st['first_name']);
    echo report_card_page($rc, $st, report_card_context((int)$rc['term_id'], (int)$rc['class_id']));
    if (can('results.approve') && $rc['status'] !== 'published'): ?>
      <form method="post" action="<?= e(url('sms/results', ['a' => 'remark'])) ?>" class="card shadow-sm no-print" style="width:210mm;max-width:100%"><div class="card-body row g-2"><?= csrf_field() ?><input type="hidden" name="id" value="<?= (int)$rc['id'] ?>">
        <div class="col-md-6"><input class="form-control" name="teacher_remark" placeholder="<?= e(t('Class master’s remark')) ?>" value="<?= e($rc['teacher_remark']) ?>"></div><div class="col-md-6"><input class="form-control" name="principal_remark" placeholder="<?= e(t('Principal’s remark')) ?>" value="<?= e($rc['principal_remark']) ?>"></div><div class="col-12"><button class="btn btn-sm btn-primary"><?= e(t('Save remarks')) ?></button></div></div></form>
    <?php endif;
    doc_layout_end();
    exit;
}

if ($a === 'transcript') {
    require_perm('results.approve');
    $st = guard_student(int_in('student'));
    $s = school();
    $pass = (float)$s['pass_mark'];
    $cards = all("SELECT rc.*, t.name tname, t.start_date, y.id yid, y.name yname, c.name cname FROM report_cards rc JOIN terms t ON t.id=rc.term_id JOIN academic_years y ON y.id=t.academic_year_id LEFT JOIN classes c ON c.id=rc.class_id WHERE rc.student_id=? AND rc.school_id=? AND rc.status='published' ORDER BY y.start_date, t.start_date", [$st['id'], $sid]);
    $years = [];
    foreach ($cards as $c) $years[$c['yid']][] = $c;
    $cls = one('SELECT name FROM classes WHERE id=?', [$st['class_id']]);
    audit('results.transcript_print', 'student', $st['id'], 'success', ['terms' => count($cards)]);
    require_doc('transcript');
    doc_layout_start(t('Transcript') . ' — ' . $st['last_name'] . ' ' . $st['first_name']);
    echo doc_page_open() . doc_header($s, t('Academic transcript'), t('Official record of published results'));
    echo doc_info([[t('Name'), mb_strtoupper($st['last_name']) . ' ' . $st['first_name'], true], [t('Matricule'), $st['admission_no']],
        [t('Date of birth'), ($st['dob'] ? fdate($st['dob']) : '—') . ($st['place_of_birth'] ? ' · ' . $st['place_of_birth'] : ''), true], [t('Gender'), $st['gender'] ?: '—'],
        [t('Nationality'), $st['nationality'] ?: '—'], [t('Current class'), $cls['name'] ?? '—'], [t('Status'), t(ucfirst($st['status']))]], 3);
    $annuals = [];
    foreach ($years as $terms) {
        $subjects = []; $byTerm = [];
        foreach ($terms as $c) {
            $d = json_decode($c['data'], true);
            foreach ($d['rows'] as $r) { $subjects[$r['subject']] = $r['coef']; $byTerm[$c['id']][$r['subject']] = $r['avg']; }
        }
        ksort($subjects);
        $termAvgs = array_filter(array_map(fn($c) => $c['average'], $terms), fn($v) => $v !== null);
        $annual = $termAvgs ? round(array_sum($termAvgs) / count($termAvgs), 2) : null;
        $annuals[] = $annual;
        echo '<div class="tr-year"><h2>' . e(t('Academic year')) . ' ' . e($terms[0]['yname']) . ' <small>' . e(t('Class')) . ': ' . e($terms[0]['cname']) . '</small></h2>';
        echo '<table class="doc-table compact"><thead><tr><th class="l">' . e(t('Subject')) . '</th><th>' . e(t('Coef')) . '</th>';
        foreach ($terms as $c) echo '<th>' . e($c['tname']) . '</th>';
        echo '<th>' . e(t('Annual')) . '</th></tr></thead><tbody>';
        foreach ($subjects as $name => $coef) {
            $vals = array_filter(array_map(fn($c) => $byTerm[$c['id']][$name] ?? null, $terms), fn($v) => $v !== null);
            $ann = $vals ? round(array_sum($vals) / count($vals), 2) : null;
            echo '<tr' . ($ann !== null && $ann < $pass ? ' class="low"' : '') . '><td class="subj">' . e($name) . '</td><td>' . e((float)$coef) . '</td>';
            foreach ($terms as $c) echo '<td>' . e(fmark($byTerm[$c['id']][$name] ?? null)) . '</td>';
            echo '<td class="strong">' . e(fmark($ann)) . '</td></tr>';
        }
        echo '</tbody><tfoot><tr><td class="l">' . e(t('Term average · rank')) . '</td><td></td>';
        foreach ($terms as $c) echo '<td>' . e(fmark($c['average'])) . ($c['rank_pos'] ? '<div class="x-small">' . (int)$c['rank_pos'] . '/' . (int)$c['class_size'] . '</div>' : '') . '</td>';
        echo '<td class="' . ($annual !== null && $annual < $pass ? 'fail' : 'pass') . '">' . e(fmark($annual)) . '</td></tr></tfoot></table></div>';
    }
    if (!$cards) echo '<div class="doc-box">' . e(t('No published report cards yet for this student.')) . '</div>';
    $overall = array_filter($annuals, fn($v) => $v !== null);
    if ($overall) {
        $cum = round(array_sum($overall) / count($overall), 2);
        [$g, $rem] = grade_for($cum);
        echo '<div class="doc-kpis mt-2" style="--n:4"><div class="doc-kpi"><b>' . count($years) . '</b><span>' . e(t('Academic years')) . '</span></div><div class="doc-kpi"><b>' . count($cards) . '</b><span>' . e(t('Terms on record')) . '</span></div><div class="doc-kpi hl"><b>' . fmark($cum) . '</b><span>' . e(t('Cumulative average')) . '</span></div><div class="doc-kpi"><b><span class="chip-r g-' . e($g) . '">' . e($g) . '</span></b><span>' . e(t($rem)) . '</span></div></div>';
    }
    echo '<div class="doc-key">' . e(t('Averages are on :m. Annual average = mean of the published term averages. Rows in pink are below the pass mark (:p). Only published report cards appear on this transcript.', ['m' => (float)$s['mark_max'], 'p' => $pass])) . '</div>';
    echo '<div class="d-flex justify-content-between align-items-end mt-auto pt-3"><div class="doc-seal">' . e(t('School seal')) . '</div><div style="flex:1;margin-left:20px">' . doc_signatures([t('Registrar'), t('Principal')]) . '</div></div>';
    echo doc_footer('TR-' . $st['admission_no'], 'transcript', (int)$st['id']) . doc_page_close();
    doc_layout_end();
    exit;
}

if ($a === 'cards_print') {
    require_perm('results.approve');
    $termId = int_in('term');
    $cls = tfind('classes', int_in('class'));
    $cards = all('SELECT rc.*, s.first_name, s.last_name, s.admission_no, s.dob, s.place_of_birth, s.gender FROM report_cards rc JOIN students s ON s.id=rc.student_id WHERE rc.school_id=? AND rc.term_id=? AND rc.class_id=? ORDER BY s.last_name, s.first_name', [$sid, $termId, $cls['id']]);
    if (!$cards) abort(404, t('Report card not generated yet.'));
    audit('results.report_cards_print', 'class', $cls['id'], 'success', ['term' => $termId, 'count' => count($cards)]);
    $ctx = report_card_context($termId, (int)$cls['id']);
    require_doc('report_card');
    doc_layout_start(t('Report cards') . ' — ' . $cls['name'] . ' · ' . $ctx['term']['name']);
    foreach ($cards as $c) echo report_card_page($c, ['id' => $c['student_id']] + $c, $ctx);
    doc_layout_end();
    exit;
}

if ($a === 'broadsheet' || $a === 'gce_slips' || $a === 'gce_summary') {
    require_perm('results.approve');
    $cls = tfind('classes', int_in('class'));
    $m = exam_class_matrix(int_in('exam'), (int)$cls['id']);
    if (!$m['exam']) abort(404);
    $s = school();
    $ex = $m['exam'];
    $sub = $cls['name'] . ' · ' . $ex['name'] . ' · ' . $ex['tname'] . ' · ' . t('Academic year') . ' ' . $ex['yname'];
    audit('results.' . $a . '_print', 'class', $cls['id'], 'success', ['exam' => $ex['id']]);
    $short = fn(string $n) => mb_strlen($n) > 11 ? mb_strtoupper(mb_substr($n, 0, 10)) . '.' : mb_strtoupper($n);

    if ($a === 'broadsheet') {
        require_doc('class_summary');
        doc_layout_start(t('Class result summary') . ' — ' . $cls['name'], true);
        echo doc_page_open() . doc_header($s, t('Class result summary'), $sub);
        echo doc_info([[t('Class'), $cls['name']], [t('Sequence'), $ex['name']], [t('Term'), $ex['tname']], [t('Students'), count($m['rows'])], [t('Subjects'), count($m['subjects'])], [t('Pass mark'), (float)$s['pass_mark'] . '/' . (float)$s['mark_max']]], 6);
        echo '<table class="doc-table dense"><thead><tr><th>#</th><th class="l">' . e(t('Name')) . '</th>';
        foreach ($m['subjects'] as $sb) echo '<th>' . e($short($sb['name'])) . '<small>(' . e((float)$sb['coef']) . ')</small></th>';
        echo '<th>' . e(t('Points')) . '</th><th>' . e(t('Avg')) . '</th><th>' . e(t('Rank')) . '</th></tr></thead><tbody>';
        $n = 0;
        foreach ($m['rows'] as $r) {
            $n++;
            echo '<tr><td>' . $n . '</td><td class="l strong">' . e(mb_strtoupper($r['student']['last_name']) . ' ' . $r['student']['first_name']) . '</td>';
            foreach ($m['subjects'] as $sb) { $v = $r['cells'][$sb['id']]; echo '<td class="' . (is_float($v) ? ($v < (float)$s['pass_mark'] ? 'fail' : '') : '') . '">' . ($v === 'ABS' ? 'ABS' : e(fmark($v))) . '</td>'; }
            echo '<td>' . e(fmark($r['avg'] === null ? null : $r['points'])) . '</td><td class="' . ($r['avg'] !== null && $r['avg'] < (float)$s['pass_mark'] ? 'fail' : 'pass') . '">' . e(fmark($r['avg'])) . '</td><td class="strong">' . ($r['rank'] ?: '—') . '</td></tr>';
        }
        echo '</tbody><tfoot><tr><td></td><td class="l">' . e(t('Subject average')) . '</td>';
        foreach ($m['subjects'] as $sb) echo '<td>' . e(fmark($m['stats'][$sb['id']]['avg'] ?? null)) . '</td>';
        echo '<td></td><td>' . e(fmark($m['class_avg'])) . '</td><td></td></tr></tfoot></table>';
        echo '<div class="doc-kpis" style="--n:5"><div class="doc-kpi hl"><b>' . e(fmark($m['class_avg'])) . '</b><span>' . e(t('Class average')) . '</span></div><div class="doc-kpi"><b>' . e(fmark($m['max'])) . '</b><span>' . e(t('Highest')) . '</span></div><div class="doc-kpi"><b>' . e(fmark($m['min'])) . '</b><span>' . e(t('Lowest')) . '</span></div><div class="doc-kpi"><b>' . $m['passed'] . '/' . $m['ranked'] . '</b><span>' . e(t('Passed')) . '</span></div><div class="doc-kpi"><b>' . ($m['ranked'] ? round($m['passed'] / $m['ranked'] * 100) : 0) . '%</b><span>' . e(t('Pass rate')) . '</span></div></div>';
        echo '<div class="doc-key"><b>' . e(t('Note')) . ':</b> ' . e(t('Numbers in brackets are subject coefficients. Average = total points ÷ total coefficients. Marks in red are below the pass mark. Only approved or published mark sheets are included.')) . '</div>';
        echo doc_signatures([t('Class master'), t('Examinations officer'), t('Principal')]) . doc_footer($cls['name'] . '-' . $ex['id']) . doc_page_close();
        doc_layout_end();
        exit;
    }

    // Mock GCE O-Level (percentages, A–C are passes, 4 passes needed; points A=3 B=2 C=1)
    $gce = [];
    foreach ($m['rows'] as $id => $r) {
        $subs = []; $passes = 0; $points = 0; $entered = 0;
        foreach ($m['subjects'] as $sb) {
            $v = $r['cells'][$sb['id']];
            if ($v === null) continue;
            $entered++;
            $pct = is_float($v) ? round($v / (float)$s['mark_max'] * 100, 1) : null;
            [$g, $rem, $pts] = gce_grade($pct);
            if ($pts > 0) { $passes++; $points += $pts; }
            $subs[$sb['id']] = ['name' => $sb['name'], 'pct' => $pct, 'grade' => $g, 'remark' => $rem];
        }
        $gce[$id] = ['subs' => $subs, 'entered' => $entered, 'passes' => $passes, 'points' => $points, 'failed' => $entered - $passes, 'ok' => $passes >= 4];
    }
    $key = '<div class="doc-key"><b>' . e(t('Grade key')) . ':</b> A — ' . e(t('Outstanding')) . ' (≥85%) · B — ' . e(t('Very good')) . ' (≥70%) · C — ' . e(t('Good')) . ' (≥60%) · D — ' . e(t('Pass')) . ' (≥50%) · E — ' . e(t('Pass')) . ' (≥40%) · O — ' . e(t('Subsidiary')) . ' (≥30%) · F — ' . e(t('Fail')) . ' (&lt;30%)<br><b>O-Level:</b> ' . e(t('A, B or C count as passes; at least 4 passes are needed. Points: A = 3, B = 2, C = 1.')) . '</div>';
    $disclaimer = '<div class="doc-note">' . e(t('Internal mock evaluation modelled on the Cameroon GCE Board format — not an official GCE Board result.')) . '</div>';

    if ($a === 'gce_summary') {
        require_doc('gce_summary');
        doc_layout_start(t('Mock GCE summary') . ' — ' . $cls['name'], true);
        echo doc_page_open() . doc_header($s, t('Mock GCE O-Level — result summary'), $sub);
        echo '<table class="doc-table dense"><thead><tr><th>#</th><th class="l">' . e(t('Candidate')) . '</th>';
        foreach ($m['subjects'] as $sb) echo '<th>' . e($short($sb['name'])) . '</th>';
        echo '<th>' . e(t('Papers')) . '</th><th>' . e(t('Passes')) . '</th><th>' . e(t('Points')) . '</th><th>' . e(t('Result')) . '</th></tr></thead><tbody>';
        $n = 0; $pass = 0;
        foreach ($m['rows'] as $id => $r) {
            $n++; $g = $gce[$id]; if ($g['ok']) $pass++;
            echo '<tr><td>' . $n . '</td><td class="l strong">' . e(mb_strtoupper($r['student']['last_name']) . ' ' . $r['student']['first_name']) . '</td>';
            foreach ($m['subjects'] as $sb) { $x = $g['subs'][$sb['id']] ?? null; echo '<td>' . ($x ? '<span class="chip-r g-' . e($x['grade']) . '">' . e($x['grade']) . '</span>' : '—') . '</td>'; }
            echo '<td>' . $g['entered'] . '</td><td>' . $g['passes'] . '</td><td class="strong">' . $g['points'] . '</td><td class="' . ($g['ok'] ? 'pass' : 'fail') . '">' . e($g['ok'] ? t('PASS') : t('FAIL')) . '</td></tr>';
        }
        echo '</tbody></table><div class="doc-kpis" style="--n:3"><div class="doc-kpi"><b>' . $n . '</b><span>' . e(t('Candidates')) . '</span></div><div class="doc-kpi hl"><b>' . $pass . '</b><span>' . e(t('Passed (4+ papers)')) . '</span></div><div class="doc-kpi"><b>' . ($n ? round($pass / $n * 100) : 0) . '%</b><span>' . e(t('Pass rate')) . '</span></div></div>';
        echo $key . doc_signatures([t('Class master'), t('Examinations officer'), t('Principal')]) . $disclaimer . doc_footer($cls['name'] . '-GCE-' . $ex['id']) . doc_page_close();
        doc_layout_end();
        exit;
    }

    require_doc('gce_slips');
    doc_layout_start(t('Mock GCE result slips') . ' — ' . $cls['name']);
    foreach ($m['rows'] as $id => $r) {
        $st = $r['student']; $g = $gce[$id];
        echo doc_page_open() . doc_header($s) . '<div class="gce-frame"><div class="gce-title">' . e(t('CAMEROON GCE BOARD — MOCK EXAMINATION')) . '</div><span class="gce-band">' . e(t('ORDINARY LEVEL MOCK RESULT SLIP')) . '</span>';
        echo doc_info([[t('Centre'), $s['name'], true], [t('Class'), $cls['name']], [t('Candidate'), mb_strtoupper($st['last_name']) . ' ' . $st['first_name'], true], [t('Index no.'), $st['admission_no']], [t('Date of birth'), $st['dob'] ? fdate($st['dob']) : '—'], [t('Place of birth'), $st['place_of_birth'] ?: '—'], [t('Examination'), t('Mock GCE O-Level') . ' ' . $ex['yname']]], 3);
        echo '<table class="doc-table"><thead><tr><th>#</th><th class="l">' . e(t('Subject')) . '</th><th>' . e(t('Score (%)')) . '</th><th>' . e(t('Grade')) . '</th><th>' . e(t('Remark')) . '</th></tr></thead><tbody>';
        $i = 0;
        foreach ($g['subs'] as $x) { $i++; echo '<tr><td>' . $i . '</td><td class="subj">' . e($x['name']) . '</td><td>' . ($x['pct'] === null ? 'ABS' : e(number_format($x['pct'], 1))) . '</td><td><span class="chip-r g-' . e($x['grade']) . '">' . e($x['grade']) . '</span></td><td>' . e($x['remark']) . '</td></tr>'; }
        if (!$g['subs']) echo '<tr><td colspan="5">' . e(t('No subjects recorded for this candidate.')) . '</td></tr>';
        echo '</tbody></table><div class="doc-kpis" style="--n:4"><div class="doc-kpi"><b>' . $g['entered'] . '</b><span>' . e(t('Subjects entered')) . '</span></div><div class="doc-kpi"><b>' . $g['passes'] . '</b><span>' . e(t('Papers passed')) . '</span></div><div class="doc-kpi hl"><b>' . $g['points'] . '</b><span>' . e(t('Total points')) . '</span></div><div class="doc-kpi' . ($g['failed'] ? ' bad' : '') . '"><b>' . $g['failed'] . '</b><span>' . e(t('Failed')) . '</span></div></div>';
        echo '<div class="doc-verdict ' . ($g['ok'] ? 'ok' : 'ko') . '">' . e($g['ok'] ? t('Passed — :n papers', ['n' => $g['passes']]) : t('Failed')) . '</div>' . $key . '</div>';
        echo doc_signatures([t('Class master'), t('Examinations officer'), t('Principal')]) . $disclaimer . doc_footer($st['admission_no'] . '-GCE') . doc_page_close();
    }
    if (!$m['rows']) echo doc_page_open() . doc_header($s, t('Mock GCE result slips')) . empty_state(t('No students in this class.')) . doc_page_close();
    doc_layout_end();
    exit;
}

if ($a === 'cards') {
    require_perm('results.approve');
    $termId = int_in('term') ?: (current_term()['id'] ?? 0);
    $cls = int_in('class');
    $rows = $termId ? all('SELECT rc.*, s.first_name, s.last_name, s.admission_no, c.name cname FROM report_cards rc JOIN students s ON s.id=rc.student_id JOIN classes c ON c.id=rc.class_id WHERE rc.school_id=? AND rc.term_id=?' . ($cls ? ' AND rc.class_id=' . (int)$cls : '') . ' ORDER BY c.name, rc.rank_pos IS NULL, rc.rank_pos', [$sid, $termId]) : [];
    if (get('export')) { audit('export.report_cards', 'term', $termId); csv_download('report_cards.csv', [t('Class'), t('Admission no'), t('Student'), t('Average'), t('Rank'), t('Status')], array_map(fn($r) => [$r['cname'], $r['admission_no'], $r['last_name'] . ' ' . $r['first_name'], $r['average'], $r['rank_pos'] . '/' . $r['class_size'], $r['status']], $rows)); }
    sms_layout_start(t('Report cards'));
    echo '<form class="row g-2 mb-3" action="index.php"><input type="hidden" name="r" value="sms/results"><input type="hidden" name="a" value="cards"><div class="col-auto"><select class="form-select form-select-sm" name="term">' . sel(terms_list(), $termId, false) . '</select></div><div class="col-auto"><select class="form-select form-select-sm" name="class">' . sel(classes_list(), $cls, true, t('All classes')) . '</select></div><div class="col-auto"><button class="btn btn-sm btn-light">' . e(t('Show')) . '</button> <button class="btn btn-sm btn-light" name="export" value="1"><i class="bi bi-download"></i> CSV</button></div></form>';
    echo '<div class="card shadow-sm mb-3"><div class="card-body d-flex flex-wrap gap-2 align-items-center"><form method="post" action="' . e(url('sms/results', ['a' => 'generate'])) . '" class="d-flex gap-2">' . csrf_field() . '<input type="hidden" name="term" value="' . (int)$termId . '"><input type="hidden" name="class" value="' . (int)$cls . '"><button class="btn btn-sm btn-primary"><i class="bi bi-calculator"></i> ' . e(t('Generate / refresh drafts')) . '</button></form>';
    if ($cls) {
        echo '<form method="post" action="' . e(url('sms/results', ['a' => 'cards_publish'])) . '" class="d-flex gap-2">' . csrf_field() . '<input type="hidden" name="term" value="' . (int)$termId . '"><input type="hidden" name="class" value="' . (int)$cls . '"><button class="btn btn-sm btn-success" onclick="return confirm(\'' . e(t('Publish report cards to parents?')) . '\')"><i class="bi bi-send"></i> ' . e(t('Publish class report cards')) . '</button></form>';
        echo '<form method="post" action="' . e(url('sms/results', ['a' => 'cards_unpublish'])) . '" class="d-flex gap-2">' . csrf_field() . '<input type="hidden" name="term" value="' . (int)$termId . '"><input type="hidden" name="class" value="' . (int)$cls . '"><input class="form-control form-control-sm" name="note" placeholder="' . e(t('Reason to withdraw')) . '"><button class="btn btn-sm btn-outline-danger">' . e(t('Withdraw publication')) . '</button></form>';
    }
    if ($cls && $rows) echo '<a class="btn btn-sm btn-outline-primary" target="_blank" href="' . e(url('sms/results', ['a' => 'cards_print', 'term' => $termId, 'class' => $cls])) . '"><i class="bi bi-printer"></i> ' . e(t('Print all class report cards')) . '</a>';
    echo '<span class="small text-muted">' . e(t('Only approved or published mark sheets are used.')) . '</span></div></div>';
    // Sequence documents: class result summary and mock GCE
    $exams = pairs('SELECT e.id, CONCAT(e.name, " · ", t.name) FROM exams e JOIN terms t ON t.id=e.term_id WHERE e.school_id=? ORDER BY t.start_date DESC, e.start_date, e.id', [$sid]);
    echo '<div class="card shadow-sm mb-3"><div class="card-body"><h2 class="h6 mb-2"><i class="bi bi-file-earmark-richtext text-primary"></i> ' . e(t('Sequence documents')) . '</h2><form class="row g-2 align-items-end" action="index.php" target="_blank"><input type="hidden" name="r" value="sms/results">'
        . '<div class="col-sm-4"><label class="form-label small">' . e(t('Sequence')) . '</label><select class="form-select form-select-sm" name="exam">' . sel($exams, int_in('exam'), false) . '</select></div>'
        . '<div class="col-sm-3"><label class="form-label small">' . e(t('Class')) . '</label><select class="form-select form-select-sm" name="class" required>' . sel(classes_list(), $cls, false) . '</select></div>'
        . '<div class="col-sm-5 d-flex flex-wrap gap-2"><button class="btn btn-sm btn-primary" name="a" value="broadsheet"><i class="bi bi-table"></i> ' . e(t('Class result summary')) . '</button><button class="btn btn-sm btn-outline-primary" name="a" value="gce_slips"><i class="bi bi-mortarboard"></i> ' . e(t('Mock GCE slips')) . '</button><button class="btn btn-sm btn-outline-primary" name="a" value="gce_summary"><i class="bi bi-list-columns"></i> ' . e(t('Mock GCE summary')) . '</button></div></form>'
        . '<hr class="my-3"><form class="row g-2 align-items-end" action="index.php" target="_blank"><input type="hidden" name="r" value="sms/marks"><input type="hidden" name="a" value="print_all">'
        . '<div class="col-sm-4"><label class="form-label small">' . e(t('Mark sheets for')) . '</label><select class="form-select form-select-sm" name="exam">' . sel($exams, int_in('exam'), false) . '</select></div>'
        . '<div class="col-sm-3"><label class="form-label small">' . e(t('Class')) . '</label><select class="form-select form-select-sm" name="class">' . sel(classes_list(), '', true, t('All classes')) . '</select></div>'
        . '<div class="col-sm-5 d-flex flex-wrap gap-2"><button class="btn btn-sm btn-primary"><i class="bi bi-files"></i> ' . e(t('Generate all mark sheets')) . '</button><button class="btn btn-sm btn-outline-primary" name="blank" value="1"><i class="bi bi-file-earmark"></i> ' . e(t('All blank sheets')) . '</button></div></form></div></div>';
    echo '<div class="card shadow-sm"><div class="table-responsive"><table class="table table-sm align-middle mb-0"><thead><tr><th>' . e(t('Class')) . '</th><th>' . e(t('Rank')) . '</th><th>' . e(t('Student')) . '</th><th>' . e(t('Average')) . '</th><th>' . e(t('Status')) . '</th><th></th></tr></thead><tbody>';
    foreach ($rows as $r) echo '<tr><td>' . e($r['cname']) . '</td><td>' . ($r['rank_pos'] ? (int)$r['rank_pos'] . '/' . (int)$r['class_size'] : '—') . '</td><td>' . e($r['last_name'] . ' ' . $r['first_name']) . '</td><td>' . e($r['average'] ?? '—') . '</td><td>' . badge($r['status']) . '</td><td><a href="' . e(url('sms/results', ['a' => 'card', 'term' => $termId, 'student' => $r['student_id']])) . '">' . e(t('Open')) . '</a> · <a target="_blank" href="' . e(url('sms/results', ['a' => 'transcript', 'student' => $r['student_id']])) . '">' . e(t('Transcript')) . '</a></td></tr>';
    if (!$rows) echo '<tr><td colspan="6">' . empty_state(t('No report cards for this selection yet.')) . '</td></tr>';
    echo '</tbody></table></div></div>';
    sms_layout_end();
    exit;
}

if ($a === 'analytics') {
    require_perm('results.analytics');
    $termId = int_in('term') ?: (current_term()['id'] ?? 0);
    $pass = (float) school()['pass_mark'];
    $byClass = all("SELECT c.name, ROUND(AVG(rc.average),2) avg, ROUND(AVG(rc.average >= ?)*100,1) pass, COUNT(*) n FROM report_cards rc JOIN classes c ON c.id=rc.class_id WHERE rc.school_id=? AND rc.term_id=? AND rc.average IS NOT NULL GROUP BY c.id ORDER BY c.name", [$pass, $sid, $termId]);
    // Subject performance from approved/published marks
    $bySubject = all("SELECT sb.name, ROUND(AVG(m.score / e.max_mark * ?),2) avg, ROUND(AVG(m.score / e.max_mark * ? >= ?)*100,1) pass FROM marks m JOIN exams e ON e.id=m.exam_id JOIN subjects sb ON sb.id=m.subject_id JOIN students st ON st.id=m.student_id JOIN result_submissions rs ON rs.exam_id=m.exam_id AND rs.subject_id=m.subject_id AND rs.class_id=st.class_id AND rs.status IN ('approved','published') WHERE m.school_id=? AND e.term_id=? AND m.score IS NOT NULL GROUP BY sb.id ORDER BY avg DESC", [(float)school()['mark_max'], (float)school()['mark_max'], $pass, $sid, $termId]);
    $dist = array_fill(0, 5, 0);
    foreach (all('SELECT average FROM report_cards WHERE school_id=? AND term_id=? AND average IS NOT NULL', [$sid, $termId]) as $r) $dist[min(4, (int)floor((float)$r['average'] / ((float)school()['mark_max'] / 5)))]++;
    if (get('export')) csv_download('subject_performance.csv', [t('Subject'), t('Average'), t('Pass rate %')], $bySubject);
    sms_layout_start(t('Academic Performance'));
    echo '<form class="mb-3 d-flex gap-2" action="index.php"><input type="hidden" name="r" value="sms/results"><input type="hidden" name="a" value="analytics"><select class="form-select form-select-sm w-auto" name="term" onchange="this.form.submit()">' . sel(terms_list(), $termId, false) . '</select><button class="btn btn-sm btn-light" name="export" value="1"><i class="bi bi-download"></i> CSV</button></form>';
    $mm = (float) school()['mark_max'];
    echo '<div class="row g-3"><div class="col-lg-6"><div class="card shadow-sm"><div class="card-body"><h2 class="h6">' . e(t('Average & pass rate by class')) . '</h2>' . ($byClass ? '<div style="height:280px"><canvas data-chart="' . e(json_encode(['type' => 'bar', 'labels' => array_column($byClass, 'name'), 'datasets' => [['label' => t('Average'), 'data' => array_map('floatval', array_column($byClass, 'avg'))], ['label' => t('Pass rate %'), 'data' => array_map('floatval', array_column($byClass, 'pass'))]]])) . '"></canvas></div>' : empty_state(t('Generate report cards to see class analytics.'))) . '</div></div></div>';
    echo '<div class="col-lg-6"><div class="card shadow-sm"><div class="card-body"><h2 class="h6">' . e(t('Distribution of term averages')) . '</h2><div style="height:280px"><canvas data-chart="' . e(json_encode(['type' => 'bar', 'labels' => ['0–' . $mm * .2, $mm * .2 . '–' . $mm * .4, $mm * .4 . '–' . $mm * .6, $mm * .6 . '–' . $mm * .8, $mm * .8 . '–' . $mm], 'datasets' => [['label' => t('Students'), 'data' => $dist]]])) . '"></canvas></div></div></div></div></div>';
    echo '<div class="card shadow-sm mt-3"><div class="card-body"><h2 class="h6">' . e(t('Subject performance (approved marks)')) . '</h2><table class="table table-sm"><thead><tr><th>' . e(t('Subject')) . '</th><th>' . e(t('Average')) . '</th><th>' . e(t('Pass rate')) . '</th></tr></thead><tbody>';
    foreach ($bySubject as $r) echo '<tr><td>' . e($r['name']) . '</td><td>' . e($r['avg']) . '</td><td>' . e($r['pass']) . '%</td></tr>';
    echo '</tbody></table></div></div>';
    sms_layout_end();
    exit;
}

// Workflow index
require_perm('results.approve');
$status = get('status', 'submitted');
$termId = int_in('term') ?: (current_term()['id'] ?? 0);
$rows = all('SELECT rs.*, e.name ename, c.name cname, sb.name sname, u.name by_name, (SELECT COUNT(*) FROM marks m JOIN students st ON st.id=m.student_id WHERE m.exam_id=rs.exam_id AND m.subject_id=rs.subject_id AND st.class_id=rs.class_id) n, (SELECT ROUND(AVG(m.score),2) FROM marks m JOIN students st ON st.id=m.student_id WHERE m.exam_id=rs.exam_id AND m.subject_id=rs.subject_id AND st.class_id=rs.class_id) avg
    FROM result_submissions rs JOIN exams e ON e.id=rs.exam_id JOIN classes c ON c.id=rs.class_id JOIN subjects sb ON sb.id=rs.subject_id LEFT JOIN users u ON u.id=rs.submitted_by WHERE rs.school_id=? AND e.term_id=?' . ($status !== 'all' ? ' AND rs.status=' . db()->quote(in_array($status, ['draft', 'submitted', 'returned', 'approved', 'published'], true) ? $status : 'submitted') : '') . ' ORDER BY e.id, c.name, sb.name', [$sid, $termId]);
sms_layout_start(t('Results'), t('Approval and publication workflow'));
echo '<div class="d-flex flex-wrap gap-2 mb-3"><div class="btn-group btn-group-sm flex-wrap">';
foreach (['submitted' => 'To approve', 'approved' => 'Approved', 'published' => 'Published', 'returned' => 'Returned', 'draft' => 'Draft', 'all' => 'All'] as $k => $l) echo '<a class="btn ' . ($status === $k ? 'btn-primary' : 'btn-light') . '" href="' . e(url('sms/results', ['status' => $k, 'term' => $termId])) . '">' . e(t($l)) . '</a>';
echo '</div><form action="index.php" class="ms-auto d-flex gap-2"><input type="hidden" name="r" value="sms/results"><input type="hidden" name="status" value="' . e($status) . '"><select class="form-select form-select-sm" name="term" onchange="this.form.submit()">' . sel(terms_list(), $termId, false) . '</select></form><a class="btn btn-sm btn-outline-primary" href="' . e(url('sms/results', ['a' => 'cards', 'term' => $termId])) . '"><i class="bi bi-file-earmark-text"></i> ' . e(t('Report cards')) . '</a><a class="btn btn-sm btn-outline-primary" href="' . e(url('sms/results', ['a' => 'analytics', 'term' => $termId])) . '"><i class="bi bi-graph-up"></i> ' . e(t('Analytics')) . '</a></div>';
echo '<form method="post">' . csrf_field() . '<div class="card shadow-sm"><div class="table-responsive"><table class="table align-middle mb-0"><thead><tr><th><input type="checkbox" class="form-check-input" onclick="document.querySelectorAll(\'.rsck\').forEach(c=>c.checked=this.checked)" aria-label="' . e(t('Select all')) . '"></th><th>' . e(t('Exam')) . '</th><th>' . e(t('Class')) . '</th><th>' . e(t('Subject')) . '</th><th>' . e(t('Marks')) . '</th><th>' . e(t('Avg')) . '</th><th>' . e(t('By')) . '</th><th>' . e(t('Status')) . '</th><th></th></tr></thead><tbody>';
foreach ($rows as $r) echo '<tr><td><input type="checkbox" class="form-check-input rsck" name="ids[]" value="' . (int)$r['id'] . '"></td><td>' . e($r['ename']) . '</td><td>' . e($r['cname']) . '</td><td>' . e($r['sname']) . '</td><td>' . (int)$r['n'] . '</td><td>' . e($r['avg'] ?? '—') . '</td><td class="small">' . e($r['by_name']) . '<br>' . e(fdate($r['submitted_at'], true)) . '</td><td>' . badge($r['status']) . '</td><td><a href="' . e(url('sms/marks', ['a' => 'enter', 'exam' => $r['exam_id'], 'class' => $r['class_id'], 'subject' => $r['subject_id']])) . '">' . e(t('View')) . '</a></td></tr>';
if (!$rows) echo '<tr><td colspan="9">' . empty_state(t('Nothing in this state.')) . '</td></tr>';
echo '</tbody></table></div></div>';
echo '<div class="d-flex flex-wrap gap-2 mt-2"><input class="form-control form-control-sm" style="max-width:280px" name="note" placeholder="' . e(t('Reason (required to return or reopen)')) . '">';
echo '<button class="btn btn-sm btn-success" formaction="' . e(url('sms/results', ['a' => 'approve'])) . '">' . e(t('Approve')) . '</button>';
echo '<button class="btn btn-sm btn-outline-warning" formaction="' . e(url('sms/results', ['a' => 'return'])) . '">' . e(t('Return to teacher')) . '</button>';
echo '<button class="btn btn-sm btn-primary" formaction="' . e(url('sms/results', ['a' => 'publish'])) . '">' . e(t('Publish')) . '</button>';
echo '<button class="btn btn-sm btn-outline-danger" formaction="' . e(url('sms/results', ['a' => 'reopen'])) . '" onclick="return confirm(\'' . e(t('Reopening approved/published results is audited. Continue?')) . '\')">' . e(t('Reopen')) . '</button></div></form>';
sms_layout_end();
