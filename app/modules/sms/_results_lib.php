<?php
/** Grading and report-card computation (SMS-FR-064/065). Shared by the results module and the demo seeder. */

function grade_for(float $score): array
{
    static $scale = null;
    $scale ??= all('SELECT * FROM grading_scales WHERE school_id=? ORDER BY min_score DESC', [sid()]);
    foreach ($scale as $g) if ($score >= (float)$g['min_score'] && $score <= (float)$g['max_score'] + 0.0001) return [$g['grade'], $g['remark']];
    return ['—', ''];
}

/**
 * Marks matrix for one exam (sequence) and class, from approved/published mark sheets only.
 * Returns students (alphabetical) with per-subject marks on the school scale, average, rank, plus subject stats.
 */
function exam_class_matrix(int $examId, int $classId): array
{
    $scale = (float) school()['mark_max'];
    $exam = one('SELECT e.*, t.name tname, y.name yname FROM exams e JOIN terms t ON t.id=e.term_id JOIN academic_years y ON y.id=t.academic_year_id WHERE e.id=? AND e.school_id=?', [$examId, sid()]);
    $subjects = all('SELECT cs.subject_id id, COALESCE(cs.coefficient, sb.coefficient) coef, sb.name, sb.code FROM class_subjects cs JOIN subjects sb ON sb.id=cs.subject_id WHERE cs.class_id=? ORDER BY sb.name', [$classId]);
    $students = all("SELECT * FROM students WHERE school_id=? AND class_id=? AND status='active' ORDER BY last_name, first_name", [sid(), $classId]);
    $ok = [];
    foreach (all("SELECT subject_id FROM result_submissions WHERE exam_id=? AND class_id=? AND status IN ('approved','published')", [$examId, $classId]) as $r) $ok[$r['subject_id']] = true;
    $marks = [];
    if ($students) foreach (all('SELECT student_id, subject_id, score, comment FROM marks WHERE exam_id=? AND student_id IN (' . in_list(array_column($students, 'id')) . ')', array_merge([$examId], array_column($students, 'id'))) as $m) {
        if (empty($ok[$m['subject_id']])) continue;
        $marks[$m['student_id']][$m['subject_id']] = $m['score'] === null ? ($m['comment'] === 'ABS' ? 'ABS' : null) : round((float)$m['score'] / (float)$exam['max_mark'] * $scale, 2);
    }
    $rows = []; $avgs = []; $subjVals = [];
    foreach ($students as $st) {
        $pts = 0; $coefs = 0; $cells = [];
        foreach ($subjects as $sb) {
            $v = $marks[$st['id']][$sb['id']] ?? null;
            $cells[$sb['id']] = $v;
            if (is_float($v)) { $pts += $v * (float)$sb['coef']; $coefs += (float)$sb['coef']; $subjVals[$sb['id']][] = $v; }
        }
        $avg = $coefs > 0 ? round($pts / $coefs, 2) : null;
        $avgs[$st['id']] = $avg;
        $rows[$st['id']] = ['student' => $st, 'cells' => $cells, 'points' => round($pts, 2), 'coefs' => $coefs, 'avg' => $avg];
    }
    $ranks = rank_positions($avgs);
    foreach ($rows as $id => &$r) $r['rank'] = $ranks[$id] ?? null;
    unset($r);
    $stats = [];
    foreach ($subjects as $sb) {
        $v = $subjVals[$sb['id']] ?? [];
        $stats[$sb['id']] = $v ? ['avg' => round(array_sum($v) / count($v), 2), 'max' => max($v), 'min' => min($v), 'pass' => round(count(array_filter($v, fn($x) => $x >= (float)school()['pass_mark'])) / count($v) * 100)] : null;
    }
    $ranked = array_filter($avgs, fn($v) => $v !== null);
    return ['exam' => $exam, 'subjects' => $subjects, 'rows' => $rows, 'stats' => $stats, 'published' => count($ok),
        'class_avg' => $ranked ? round(array_sum($ranked) / count($ranked), 2) : null, 'max' => $ranked ? max($ranked) : null, 'min' => $ranked ? min($ranked) : null,
        'passed' => count(array_filter($ranked, fn($v) => $v >= (float)school()['pass_mark'])), 'ranked' => count($ranked)];
}

/** Context shared by every report card of a class/term: term, class, class master, subject ranks. */
function report_card_context(int $termId, int $classId): array
{
    $term = one('SELECT t.*, y.name yname FROM terms t JOIN academic_years y ON y.id=t.academic_year_id WHERE t.id=?', [$termId]);
    $cls = one('SELECT c.*, u.name master FROM classes c LEFT JOIN users u ON u.id=c.class_master_id WHERE c.id=?', [$classId]);
    $bySubject = [];
    foreach (all('SELECT student_id, data FROM report_cards WHERE term_id=? AND class_id=?', [$termId, $classId]) as $r) {
        foreach (json_decode($r['data'], true)['rows'] ?? [] as $row) $bySubject[$row['subject_id']][$r['student_id']] = $row['avg'];
    }
    $ranks = [];
    foreach ($bySubject as $subj => $vals) $ranks[$subj] = rank_positions($vals);
    return ['term' => $term, 'cls' => $cls, 'ranks' => $ranks, 'school' => school()];
}

/** One A4 report card page in the official format. */
function report_card_page(array $rc, array $st, array $ctx): string
{
    $s = $ctx['school']; $d = json_decode($rc['data'], true); $pass = (float)$s['pass_mark']; $max = (float)$s['mark_max'];
    $name = mb_strtoupper($st['last_name']) . ' ' . $st['first_name'];
    $h = doc_page_open();
    if ($rc['status'] !== 'published') $h .= doc_watermark(t('DRAFT'));
    $h .= doc_header($s, t('Academic report card'), $ctx['term']['name'] . ' · ' . t('Academic year') . ' ' . $ctx['term']['yname']);
    $h .= doc_info([
        [t('Name'), $name, true], [t('Matricule'), $st['admission_no']],
        [t('Class'), $ctx['cls']['name']], [t('Class master'), $ctx['cls']['master'] ?: '—'], [t('Class size'), (int)$rc['class_size']],
        [t('Date of birth'), ($st['dob'] ? fdate($st['dob']) : '—') . ($st['place_of_birth'] ? ' · ' . $st['place_of_birth'] : ''), true], [t('Gender'), $st['gender'] ?: '—'],
    ]);
    $ex = $d['exams'] ?? [];
    $h .= '<table class="doc-table"><thead><tr><th class="l">' . e(t('Subjects')) . '</th>';
    foreach ($ex as $x) $h .= '<th>' . e($x) . '</th>';
    $h .= '<th>' . e(t('Average')) . '<small>/' . (float)$max . '</small></th><th>' . e(t('Coef')) . '</th><th>' . e(t('Points')) . '</th><th>' . e(t('Class avg')) . '</th><th>' . e(t('Rank')) . '</th><th>' . e(t('Remark')) . '</th></tr></thead><tbody>';
    foreach ($d['rows'] as $r) {
        $low = $r['avg'] !== null && $r['avg'] < $pass;
        $rk = $ctx['ranks'][$r['subject_id']][$st['id']] ?? null;
        $h .= '<tr' . ($low ? ' class="low"' : '') . '><td class="subj">' . e($r['subject']) . ($r['teacher'] ? '<small>' . e($r['teacher']) . '</small>' : '') . '</td>';
        foreach ($ex as $x) { $v = $r['scores'][$x] ?? null; $h .= '<td>' . ($v === 'ABS' ? '<span class="fail">ABS</span>' : e(fmark($v))) . '</td>'; }
        $h .= '<td class="strong' . ($low ? ' fail' : '') . '">' . e(fmark($r['avg'])) . '</td><td>' . e((float)$r['coef']) . '</td><td>' . e(fmark($r['weighted'])) . '</td><td>' . e(fmark($r['class_avg'])) . '</td><td>' . ($rk ? $rk . '/' . (int)$rc['class_size'] : '—') . '</td>'
            . '<td>' . ($r['avg'] !== null ? '<span class="chip-r g-' . e($r['grade']) . '">' . e($r['grade']) . '</span> <span class="x-small">' . e(t($r['remark'])) . '</span>' : '—') . '</td></tr>';
    }
    $low = $rc['average'] !== null && (float)$rc['average'] < $pass;
    $h .= '</tbody><tfoot><tr><td class="l">' . e(t('Totals / averages')) . '</td><td colspan="' . count($ex) . '"></td><td class="' . ($low ? 'fail' : 'pass') . '">' . e(fmark($rc['average'])) . '</td><td>' . e((float)$d['coef_sum']) . '</td><td>' . e(fmark($d['weighted_sum'])) . '</td><td>' . e(fmark($d['class_avg'])) . '</td><td>' . ($rc['rank_pos'] ? (int)$rc['rank_pos'] . '/' . (int)$rc['class_size'] : '—') . '</td><td><span class="chip-r g-' . e($d['grade']) . '">' . e($d['grade']) . '</span></td></tr></tfoot></table>';
    $h .= '<div class="doc-section">' . e(t('Performance summary')) . '</div><div class="doc-kpis" style="--n:6">'
        . '<div class="doc-kpi"><b>' . e(fmark($d['weighted_sum'])) . '</b><span>' . e(t('Total points')) . '</span></div>'
        . '<div class="doc-kpi hl"><b>' . e(fmark($rc['average'])) . '</b><span>' . e(t('Term average')) . '</span></div>'
        . '<div class="doc-kpi' . ($low ? ' bad' : '') . '"><b>' . ($rc['rank_pos'] ? (int)$rc['rank_pos'] . '/' . (int)$rc['class_size'] : '—') . '</b><span>' . e(t('Rank')) . '</span></div>'
        . '<div class="doc-kpi"><b>' . e(fmark($d['class_avg'])) . '</b><span>' . e(t('Class average')) . '</span></div>'
        . '<div class="doc-kpi"><b>' . e(fmark($d['class_max'])) . '</b><span>' . e(t('Highest')) . '</span></div>'
        . '<div class="doc-kpi"><b>' . e(fmark($d['class_min'])) . '</b><span>' . e(t('Lowest')) . '</span></div></div>';
    $weak = array_column(array_filter($d['rows'], fn($r) => $r['avg'] !== null && $r['avg'] < $pass), 'subject');
    $cs = conduct_summary((int)$st['id'], $ctx['term']['start_date'], $ctx['term']['end_date']);
    $h .= '<div class="doc-grid2"><div class="doc-box"><h3>' . e(t('Discipline record')) . '</h3><table class="doc-table compact mb-0"><thead><tr><th>' . e(t('Absences')) . '</th><th>' . e(t('Late')) . '</th><th>' . e(t('Excused')) . '</th><th>' . e(t('Conduct')) . '</th></tr></thead><tbody><tr><td>' . (int)$d['attendance']['absent'] . '</td><td>' . (int)$d['attendance']['late'] . '</td><td>' . (int)$d['attendance']['excused'] . '</td><td><strong>' . e(t($cs['grade'])) . '</strong>' . ($cs['count'] ? '<div class="x-small">' . $cs['count'] . ' ' . e(t('incident(s)')) . ' · ' . $cs['points'] . ' ' . e(t('pts')) . '</div>' : '') . '</td></tr></tbody></table></div>'
        . '<div class="doc-box"><h3>' . e(t('Overall appreciation')) . '</h3><div><span class="chip-r g-' . e($d['grade']) . '">' . e($d['grade']) . '</span> <strong>' . e(t($d['remark'])) . '</strong></div>'
        . ($weak ? '<div class="x-small mt-1">' . e(t('Needs special attention in')) . ': ' . e(implode(', ', $weak)) . '</div>' : '<div class="x-small mt-1">' . e(t('All subjects at or above the pass mark.')) . '</div>') . '</div></div>';
    $h .= '<div class="doc-grid2"><div class="doc-box"><h3>' . e(t('Class master’s remark')) . '</h3>' . e($rc['teacher_remark']) . '</div><div class="doc-box"><h3>' . e(t('Principal’s remark')) . '</h3>' . e($rc['principal_remark']) . '</div></div>';
    $verdict = $rc['average'] === null ? '' : ((float)$rc['average'] >= $pass ? '<div class="doc-verdict ok">' . e(t('Term passed')) . ' — ' . e(t($d['remark'])) . '</div>' : '<div class="doc-verdict ko">' . e(t('Below the pass mark')) . ' — ' . e(t('needs improvement')) . '</div>');
    $h .= $verdict . doc_signatures([t('Class master'), t('Principal'), t('Parent / guardian')]) . doc_footer($st['admission_no'] . '-' . $ctx['term']['id'], $rc['status'] === 'published' ? 'report_card' : '', (int)($rc['id'] ?? 0)) . doc_page_close();
    return $h;
}

/**
 * Compute term report cards for a class from APPROVED or PUBLISHED marks only.
 * Subject average (on the school scale) = Σ(score/max × scale × weight) / Σ weight.
 * Overall average = Σ(subject average × coefficient) / Σ coefficients. Ties share a rank.
 */
function compute_report_cards(int $termId, int $classId): int
{
    $s = school();
    $scale = (float)$s['mark_max'];
    $exams = all('SELECT * FROM exams WHERE school_id=? AND term_id=? ORDER BY start_date, id', [sid(), $termId]);
    $subjects = all('SELECT cs.subject_id, COALESCE(cs.coefficient, sb.coefficient) coef, sb.name FROM class_subjects cs JOIN subjects sb ON sb.id=cs.subject_id WHERE cs.class_id=? ORDER BY sb.name', [$classId]);
    $students = all("SELECT * FROM students WHERE school_id=? AND class_id=? AND status='active'", [sid(), $classId]);
    $term = one('SELECT * FROM terms WHERE id=?', [$termId]);
    $approved = [];
    foreach (all("SELECT exam_id, subject_id FROM result_submissions WHERE class_id=? AND status IN ('approved','published')", [$classId]) as $r) $approved[$r['exam_id'] . ':' . $r['subject_id']] = true;
    $teacherOf = pairs('SELECT ta.subject_id, u.name FROM teacher_assignments ta JOIN users u ON u.id=ta.teacher_id WHERE ta.class_id=? AND (ta.end_date IS NULL OR ta.end_date>=CURDATE())', [$classId]);
    $cards = [];
    $subjAvgs = [];
    foreach ($students as $st) {
        $rows = [];
        $sumW = 0; $sumC = 0;
        foreach ($subjects as $sb) {
            $num = 0; $den = 0; $scores = [];
            foreach ($exams as $ex) {
                if (empty($approved[$ex['id'] . ':' . $sb['subject_id']])) continue;
                $m = one('SELECT score, comment FROM marks WHERE exam_id=? AND student_id=? AND subject_id=?', [$ex['id'], $st['id'], $sb['subject_id']]);
                if (!$m || $m['score'] === null) { $scores[$ex['name']] = $m && $m['comment'] === 'ABS' ? 'ABS' : null; continue; }
                $v = (float)$m['score'] / (float)$ex['max_mark'] * $scale;
                $scores[$ex['name']] = round($v, 2);
                $num += $v * (float)$ex['weight'];
                $den += (float)$ex['weight'];
            }
            $avg = $den > 0 ? round($num / $den, 2) : null;
            if ($avg !== null) { $sumW += $avg * (float)$sb['coef']; $sumC += (float)$sb['coef']; $subjAvgs[$sb['subject_id']][] = $avg; }
            [$g, $rem] = $avg !== null ? grade_for($avg) : ['—', ''];
            $rows[] = ['subject_id' => (int)$sb['subject_id'], 'subject' => $sb['name'], 'coef' => (float)$sb['coef'], 'scores' => $scores, 'avg' => $avg, 'weighted' => $avg !== null ? round($avg * $sb['coef'], 2) : null, 'grade' => $g, 'remark' => $rem, 'teacher' => $teacherOf[$sb['subject_id']] ?? ''];
        }
        $overall = $sumC > 0 ? round($sumW / $sumC, 2) : null;
        $abs = one("SELECT SUM(ar.status='absent') ab, SUM(ar.status='late') l, SUM(ar.status='excused') ex FROM attendance_records ar JOIN attendance_sessions se ON se.id=ar.session_id WHERE ar.student_id=? AND se.date BETWEEN ? AND ?", [$st['id'], $term['start_date'], $term['end_date']]);
        $cards[$st['id']] = ['avg' => $overall, 'rows' => $rows, 'coef_sum' => $sumC, 'weighted_sum' => round($sumW, 2), 'attendance' => ['absent' => (int)$abs['ab'], 'late' => (int)$abs['l'], 'excused' => (int)$abs['ex']]];
    }
    // Ranking with ties
    $avgs = array_filter(array_map(fn($c) => $c['avg'], $cards), fn($v) => $v !== null);
    arsort($avgs);
    $rank = []; $pos = 0; $prev = null; $i = 0;
    foreach ($avgs as $stId => $v) { $i++; if ($v !== $prev) $pos = $i; $rank[$stId] = $pos; $prev = $v; }
    $classAvg = $avgs ? round(array_sum($avgs) / count($avgs), 2) : null;
    $n = 0;
    foreach ($cards as $stId => $c) {
        foreach ($c['rows'] as &$row) $row['class_avg'] = !empty($subjAvgs[$row['subject_id']]) ? round(array_sum($subjAvgs[$row['subject_id']]) / count($subjAvgs[$row['subject_id']]), 2) : null;
        unset($row);
        [$g, $rem] = $c['avg'] !== null ? grade_for($c['avg']) : ['—', ''];
        $data = json_encode(['rows' => $c['rows'], 'coef_sum' => $c['coef_sum'], 'weighted_sum' => $c['weighted_sum'], 'class_avg' => $classAvg, 'class_max' => $avgs ? max($avgs) : null, 'class_min' => $avgs ? min($avgs) : null, 'grade' => $g, 'remark' => $rem, 'attendance' => $c['attendance'], 'exams' => array_column($exams, 'name')], JSON_UNESCAPED_UNICODE);
        $existing = one('SELECT id, status FROM report_cards WHERE term_id=? AND student_id=?', [$termId, $stId]);
        if ($existing && $existing['status'] === 'published') continue; // published cards are never silently overwritten (BR-05)
        q('INSERT INTO report_cards (school_id, term_id, student_id, class_id, average, rank_pos, class_size, data, status, generated_at) VALUES (?,?,?,?,?,?,?,?,"draft",NOW()) ON DUPLICATE KEY UPDATE class_id=VALUES(class_id), average=VALUES(average), rank_pos=VALUES(rank_pos), class_size=VALUES(class_size), data=VALUES(data), generated_at=NOW()',
            [sid(), $termId, $stId, $classId, $c['avg'], $rank[$stId] ?? null, count($students), $data]);
        $n++;
    }
    return $n;
}
