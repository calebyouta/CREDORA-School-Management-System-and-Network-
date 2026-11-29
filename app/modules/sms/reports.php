<?php
/** Report centre with filters and permission-checked exports (SMS-FR-103..105, SRS 15). */
require_perm('reports.view');
$sid = sid();
$type = get('type', '');
$term = int_in('term') ?: (current_term()['id'] ?? 0);
$cls = int_in('class');
$subject = int_in('subject');
$from = preg_match('/^\d{4}-\d{2}-\d{2}$/', (string)get('from')) ? get('from') : (current_term()['start_date'] ?? date('Y-01-01'));
$to = preg_match('/^\d{4}-\d{2}-\d{2}$/', (string)get('to')) ? get('to') : date('Y-m-d');
$finance = can('finance.view') || can('finance.manage');
$academic = can('results.analytics') || role() === 'admin';

$catalog = [
    'enrollment' => ['Enrollment by class & gender', 'Academic', $academic || role() === 'finance'],
    'attendance' => ['Attendance summary by class', 'Academic', $academic],
    'performance' => ['Subject performance by class', 'Academic', $academic],
    'admissions' => ['Admissions pipeline', 'Operations', $academic],
    'staff_load' => ['Teacher allocation & load', 'Operations', $academic],
    'rooms' => ['Room utilisation (published timetable)', 'Operations', $academic],
    'collections' => ['Fee collection by category', 'Finance', $finance],
    'arrears' => ['Arrears by student', 'Finance', $finance],
    'expenses' => ['Expenses by category', 'Finance', $finance],
];

function report_data(string $type, array $f): array
{
    $sid = sid();
    [$term, $cls, $subject, $from, $to] = [$f['term'], $f['class'], $f['subject'], $f['from'], $f['to']];
    $cw = $cls ? ' AND c.id=' . (int)$cls : '';
    switch ($type) {
        case 'enrollment':
            return [[t('Class'), t('Boys'), t('Girls'), t('Total')], all("SELECT c.name, SUM(s.gender='M'), SUM(s.gender='F'), COUNT(s.id) FROM classes c LEFT JOIN students s ON s.class_id=c.id AND s.status='active' WHERE c.school_id=? $cw GROUP BY c.id ORDER BY c.name", [$sid])];
        case 'attendance':
            return [[t('Class'), t('Records'), t('Present'), t('Absent'), t('Late'), t('Rate %')], all("SELECT c.name, COUNT(ar.id), SUM(ar.status='present'), SUM(ar.status='absent'), SUM(ar.status='late'), ROUND(SUM(ar.status IN ('present','late'))*100/NULLIF(COUNT(ar.id),0),1) FROM classes c LEFT JOIN attendance_sessions se ON se.class_id=c.id AND se.date BETWEEN ? AND ? LEFT JOIN attendance_records ar ON ar.session_id=se.id WHERE c.school_id=? $cw GROUP BY c.id ORDER BY c.name", [$from, $to, $sid])];
        case 'performance':
            $sw = $subject ? ' AND m.subject_id=' . (int)$subject : '';
            return [[t('Class'), t('Subject'), t('Marks'), t('Average /20'), t('Pass rate %')], all("SELECT c.name, sb.name, COUNT(m.id), ROUND(AVG(m.score/e.max_mark*20),2), ROUND(AVG(m.score/e.max_mark*20 >= 10)*100,1) FROM marks m JOIN exams e ON e.id=m.exam_id JOIN students st ON st.id=m.student_id JOIN classes c ON c.id=st.class_id JOIN subjects sb ON sb.id=m.subject_id JOIN result_submissions rs ON rs.exam_id=m.exam_id AND rs.class_id=st.class_id AND rs.subject_id=m.subject_id AND rs.status IN ('approved','published') WHERE m.school_id=? AND e.term_id=? AND m.score IS NOT NULL $cw $sw GROUP BY c.id, sb.id ORDER BY c.name, sb.name", [$sid, $term])];
        case 'admissions':
            return [[t('Status'), t('Applications')], all("SELECT status, COUNT(*) FROM admissions WHERE school_id=? AND DATE(created_at) BETWEEN ? AND ? GROUP BY status", [$sid, $from, $to])];
        case 'staff_load':
            $v = val("SELECT id FROM timetable_versions WHERE school_id=? AND status='published' ORDER BY published_at DESC LIMIT 1", [$sid]) ?: 0;
            return [[t('Teacher'), t('Classes'), t('Subjects'), t('Weekly periods (published)')], all("SELECT u.name, COUNT(DISTINCT ta.class_id), COUNT(DISTINCT ta.subject_id), (SELECT COUNT(*) FROM timetable_entries e WHERE e.version_id=? AND e.teacher_id=u.id) FROM users u JOIN user_roles r ON r.user_id=u.id AND r.role='teacher' LEFT JOIN teacher_assignments ta ON ta.teacher_id=u.id AND (ta.end_date IS NULL OR ta.end_date>=CURDATE()) WHERE u.school_id=? GROUP BY u.id ORDER BY u.name", [$v, $sid])];
        case 'rooms':
            $v = val("SELECT id FROM timetable_versions WHERE school_id=? AND status='published' ORDER BY published_at DESC LIMIT 1", [$sid]) ?: 0;
            $slots = count(tt_days($sid)) * count(tt_teaching_periods($sid));
            return [[t('Room'), t('Type'), t('Periods used'), t('Utilisation %')], all("SELECT r.name, r.room_type, COUNT(e.id), ROUND(COUNT(e.id)*100/?,1) FROM rooms r LEFT JOIN timetable_entries e ON e.room_id=r.id AND e.version_id=? WHERE r.school_id=? GROUP BY r.id ORDER BY r.name", [max(1, $slots), $v, $sid])];
        case 'collections':
            return [[t('Fee category'), t('Billed'), t('Collected (allocated pro rata)')], all("SELECT ft.category, SUM(ii.amount), ROUND(SUM(ii.amount * i.paid / NULLIF(i.total,0))) FROM invoice_items ii JOIN invoices i ON i.id=ii.invoice_id JOIN fee_types ft ON ft.id=ii.fee_type_id JOIN students st ON st.id=i.student_id LEFT JOIN classes c ON c.id=st.class_id WHERE i.school_id=? AND i.status<>'void' AND ii.kind='charge'" . ($term ? ' AND i.term_id=' . (int)$term : '') . " $cw GROUP BY ft.category", [$sid])];
        case 'arrears':
            return [[t('Student'), t('Admission no'), t('Class'), t('Balance'), t('Oldest due date')], all("SELECT CONCAT(st.last_name,' ',st.first_name), st.admission_no, c.name, SUM(i.total-i.paid), MIN(i.due_date) FROM invoices i JOIN students st ON st.id=i.student_id LEFT JOIN classes c ON c.id=st.class_id WHERE i.school_id=? AND i.status IN ('unpaid','partial') $cw GROUP BY st.id HAVING SUM(i.total-i.paid)>0 ORDER BY 4 DESC", [$sid])];
        case 'expenses':
            return [[t('Category'), t('Count'), t('Total')], all('SELECT category, COUNT(*), SUM(amount) FROM expenses WHERE school_id=? AND expense_date BETWEEN ? AND ? GROUP BY category ORDER BY 3 DESC', [$sid, $from, $to])];
    }
    return [[], []];
}

if ($type && (!isset($catalog[$type]) || !$catalog[$type][2])) {
    audit('security.report_denied', 'report', $type, 'denied', ['role' => role()]);
    abort(403, t('This report is not available for your role.'));
}
$filters = ['term' => $term, 'class' => $cls, 'subject' => $subject, 'from' => $from, 'to' => $to];
if ($type && get('export')) {
    [$head, $rows] = report_data($type, $filters);
    audit('export.report', 'report', $type, 'success', $filters); // same permission rules as on screen (SMS-FR-105)
    csv_download($type . '_' . date('Ymd') . '.csv', $head, array_map('array_values', $rows));
}
sms_layout_start(t('Reports'));
echo '<div class="row g-3"><div class="col-lg-3"><div class="card shadow-sm"><div class="list-group list-group-flush">';
$group = '';
foreach ($catalog as $k => [$label, $grp, $ok]) {
    if (!$ok) continue;
    if ($grp !== $group) { echo '<div class="list-group-item small text-uppercase text-muted fw-semibold bg-light">' . e(t($grp)) . '</div>'; $group = $grp; }
    echo '<a class="list-group-item list-group-item-action' . ($type === $k ? ' active' : '') . '" href="' . e(url('sms/reports', ['type' => $k] + $filters)) . '">' . e(t($label)) . '</a>';
}
echo '</div></div></div><div class="col-lg-9">';
if (!$type) echo '<div class="card shadow-sm"><div class="card-body">' . empty_state(t('Choose a report on the left. Every report can be filtered and exported, and respects your role.'), 'bar-chart') . '</div></div>';
else {
    [$head, $rows] = report_data($type, $filters);
    echo '<form class="card shadow-sm mb-3 no-print" action="index.php"><div class="card-body row g-2"><input type="hidden" name="r" value="sms/reports"><input type="hidden" name="type" value="' . e($type) . '">';
    echo '<div class="col-md-3"><select class="form-select form-select-sm" name="term">' . sel(terms_list(), $term, true, t('Term')) . '</select></div><div class="col-md-3"><select class="form-select form-select-sm" name="class">' . sel(classes_list(), $cls, true, t('All classes')) . '</select></div>';
    if ($type === 'performance') echo '<div class="col-md-2"><select class="form-select form-select-sm" name="subject">' . sel(subjects_list(), $subject, true, t('All subjects')) . '</select></div>';
    echo '<div class="col-md-2"><input class="form-control form-control-sm" type="date" name="from" value="' . e($from) . '"></div><div class="col-md-2"><input class="form-control form-control-sm" type="date" name="to" value="' . e($to) . '"></div>';
    echo '<div class="col-12 d-flex gap-2"><button class="btn btn-sm btn-primary">' . e(t('Apply')) . '</button><button class="btn btn-sm btn-light" name="export" value="1"><i class="bi bi-file-earmark-spreadsheet"></i> ' . e(t('Export spreadsheet (CSV)')) . '</button><button type="button" class="btn btn-sm btn-light" onclick="print()"><i class="bi bi-file-earmark-pdf"></i> ' . e(t('Print / PDF')) . '</button></div></div></form>';
    echo '<div class="card shadow-sm"><div class="card-body"><h2 class="h6">' . e(t($catalog[$type][0])) . '</h2><div class="small text-muted mb-2">' . e(school()['name']) . ' · ' . e(fdate($from)) . ' – ' . e(fdate($to)) . '</div><div class="table-responsive"><table class="table table-sm"><thead><tr>';
    foreach ($head as $h) echo '<th>' . e($h) . '</th>';
    echo '</tr></thead><tbody>';
    foreach ($rows as $r) { echo '<tr>'; foreach (array_values($r) as $i => $v) echo '<td>' . (in_array($i, ['collections' => [1, 2], 'arrears' => [3], 'expenses' => [2]][$type] ?? [], true) && is_numeric($v) ? e(money($v)) : e($v ?? '—')) . '</td>'; echo '</tr>'; }
    if (!$rows) echo '<tr><td colspan="' . count($head) . '">' . empty_state(t('No data for these filters.')) . '</td></tr>';
    echo '</tbody></table></div></div></div>';
}
echo '</div></div>';
sms_layout_end();
