<?php
/**
 * Documents centre: every printable document in one place, plus the administrative documents —
 * certificates of enrollment, leaving/transfer certificates, admission letters, fee defaulters and reminder letters,
 * attendance register and absence report, exam timetable and seating lists, honour roll, merit certificates and
 * class council minutes. All use the official A4 layout (app/core/docs.php).
 */
require_sms();
$a = action();
$sid = sid();
$s = school();
$year = one('SELECT * FROM academic_years WHERE school_id=? AND is_current=1 LIMIT 1', [$sid]) ?: ['id' => 0, 'name' => date('Y'), 'start_date' => date('Y-m-d'), 'end_date' => date('Y-m-d')];
$principal = (string) val("SELECT u.name FROM users u JOIN user_roles r ON r.user_id=u.id AND r.role='admin' LEFT JOIN staff_profiles sp ON sp.user_id=u.id WHERE u.school_id=? ORDER BY sp.position='Principal' DESC, u.id LIMIT 1", [$sid]) ?: t('The Principal');
$place = $s['city'] ?: 'Yaoundé';
$d = fn(?string $x) => $x ? date('d/m/Y', strtotime($x)) : '—';
$fullName = fn(array $st) => mb_strtoupper($st['last_name']) . ' ' . $st['first_name'];
$need = fn(string $perm) => can($perm) ?: abort(403);
$dateLine = fn() => '<p class="ltr-place">' . e(t('Done at :p, on :d', ['p' => $place, 'd' => date('d/m/Y')])) . ' / <i>' . e('Fait à ' . $place . ', le ' . date('d/m/Y')) . '</i></p>';
$principalSign = fn() => '<div class="ltr-sign"><div class="doc-seal">' . e(t('School seal')) . '</div><div><div class="line"></div><b>' . e($principal) . '</b><span>' . e(t('Principal')) . ' / Le Proviseur</span></div></div>';

// ---------------------------------------------------------------- Certificate of enrollment (certificat de scolarité)
if ($a === 'enrollment') {
    $need('students.view'); require_doc('enrollment_certificate');
    $st = guard_student(int_in('student'));
    $cls = (string) val('SELECT name FROM classes WHERE id=?', [$st['class_id']]);
    audit('documents.enrollment_certificate', 'student', $st['id']);
    doc_layout_start(t('Certificate of enrollment') . ' — ' . $st['last_name']);
    echo doc_page_open('letter') . doc_header($s, 'Certificate of enrollment / Certificat de scolarité', t('Ref.') . ' CS/' . date('Y') . '/' . str_pad((string)$st['id'], 4, '0', STR_PAD_LEFT));
    echo '<div class="ltr-body"><p>' . e(t('I, the undersigned, :p, Principal of :s, hereby certify that', ['p' => $principal, 's' => $s['name']])) . '</p>'
        . '<div class="ltr-name">' . e($fullName($st)) . '</div>'
        . doc_info([[t('Matricule'), $st['admission_no']], [t('Date of birth'), $d($st['dob'])], [t('Place of birth'), $st['place_of_birth'] ?: '—'], [t('Nationality'), $st['nationality'] ?: '—'], [t('Class'), $cls ?: '—'], [t('Academic year'), $year['name']]], 3)
        . '<p>' . e(t('is duly enrolled in this institution as a student of :c for the :y academic year, and attends classes regularly.', ['c' => $cls, 'y' => $year['name']])) . '</p>'
        . '<p class="fr">Je soussigné(e), ' . e($principal) . ', Chef d’établissement de ' . e($s['name']) . ', certifie que l’élève ' . e($fullName($st)) . ', matricule ' . e($st['admission_no']) . ', est régulièrement inscrit(e) en classe de ' . e($cls) . ' au titre de l’année scolaire ' . e($year['name']) . '.</p>'
        . '<p>' . e(t('This certificate is issued to serve where and when necessary.')) . ' <i>En foi de quoi le présent certificat lui est délivré pour servir et valoir ce que de droit.</i></p>'
        . $dateLine() . $principalSign() . '</div>' . doc_footer('CS-' . $st['admission_no'], 'student', (int)$st['id']) . doc_page_close();
    doc_layout_end();
    exit;
}

// ---------------------------------------------------------------- School leaving / transfer certificate
if ($a === 'leaving') {
    $need('students.manage'); require_doc('leaving_certificate');
    $st = guard_student(int_in('student'));
    $cls = (string) val('SELECT name FROM classes WHERE id=?', [$st['class_id']]);
    $reason = ['transfer' => ['Transfer to another school', 'Transfert vers un autre établissement'], 'withdrawal' => ['Withdrawal by parents', 'Retrait par les parents'], 'completed' => ['Completion of studies', 'Fin de cycle']][get('reason', 'transfer')] ?? ['Transfer to another school', 'Transfert vers un autre établissement'];
    $left = preg_match('/^\d{4}-\d{2}-\d{2}$/', (string)get('date')) ? get('date') : date('Y-m-d');
    $since = (string) val("SELECT MIN(created_at) FROM enrolments WHERE student_id=?", [$st['id']]) ?: $st['created_at'];
    $bal = student_balance((int)$st['id']);
    $conduct = mb_substr((string) get('conduct', 'Good'), 0, 40);
    audit('documents.leaving_certificate', 'student', $st['id'], 'success', ['reason' => get('reason')]);
    doc_layout_start(t('Leaving certificate') . ' — ' . $st['last_name']);
    echo doc_page_open('letter') . doc_header($s, 'School leaving certificate / Certificat de départ', t('Ref.') . ' CD/' . date('Y') . '/' . str_pad((string)$st['id'], 4, '0', STR_PAD_LEFT));
    echo '<div class="ltr-body"><p>' . e(t('I, the undersigned, :p, Principal of :s, certify that', ['p' => $principal, 's' => $s['name']])) . '</p><div class="ltr-name">' . e($fullName($st)) . '</div>'
        . doc_info([[t('Matricule'), $st['admission_no']], [t('Date of birth'), $d($st['dob'])], [t('Place of birth'), $st['place_of_birth'] ?: '—'], [t('Enrolled since'), $d($since)], [t('Date of leaving'), $d($left)], [t('Last class attended'), $cls ?: '—'], [t('Reason'), $reason[0] . ' / ' . $reason[1], true], [t('Conduct'), t($conduct)]], 3)
        . (get('destination') ? '<p>' . e(t('Destination school:')) . ' <b>' . e(mb_substr((string)get('destination'), 0, 160)) . '</b></p>' : '')
        . '<p>' . e(t('was a student of this institution and leaves it free of any disciplinary sanction in progress.')) . ' <i>a fréquenté notre établissement et le quitte libre de tout engagement disciplinaire.</i></p>'
        . '<div class="doc-verdict ' . ($bal > 0 ? 'mid' : 'ok') . '">' . ($bal > 0 ? e(t('Outstanding school fees')) . ': ' . money($bal) : e(t('All school fees settled')) . ' / Frais scolaires soldés') . '</div>'
        . (get('notes') ? '<div class="doc-box"><h3>' . e(t('Observations')) . '</h3>' . e(mb_substr((string)get('notes'), 0, 400)) . '</div>' : '')
        . $dateLine() . $principalSign() . '</div>' . doc_footer('CD-' . $st['admission_no'], 'student', (int)$st['id']) . doc_page_close();
    doc_layout_end();
    exit;
}

// ---------------------------------------------------------------- Admission letter
if ($a === 'admission') {
    $need('admissions.manage'); require_doc('admission_letter');
    $ad = tfind('admissions', int_in('id'));
    if (!in_array($ad['status'], ['approved', 'enrolled'], true)) abort(400, t('Only approved admissions get an admission letter.'));
    $cls = one('SELECT * FROM classes WHERE id=?', [$ad['class_applied_id']]);
    $term = one('SELECT * FROM terms WHERE school_id=? AND start_date>=CURDATE() ORDER BY start_date LIMIT 1', [$sid]) ?: current_term();
    $fees = $cls ? all('SELECT ft.name, fs.amount, fs.optional, fs.due_date FROM fee_structures fs JOIN fee_types ft ON ft.id=fs.fee_type_id WHERE fs.school_id=? AND (fs.class_id IS NULL OR fs.class_id=?) AND fs.term_id=(SELECT id FROM terms WHERE school_id=? AND is_current=1 LIMIT 1) ORDER BY fs.optional, ft.name', [$sid, $cls['id'], $sid]) : [];
    $report = preg_match('/^\d{4}-\d{2}-\d{2}$/', (string)get('report')) ? get('report') : ($term['start_date'] ?? date('Y-m-d', strtotime('+7 days')));
    audit('documents.admission_letter', 'admission', $ad['id']);
    doc_layout_start(t('Admission letter') . ' — ' . $ad['last_name']);
    echo doc_page_open('letter') . doc_header($s) . '<div class="ltr-body">';
    echo '<div class="ltr-meta"><div>' . e(t('Ref.')) . ' AD/' . date('Y') . '/' . str_pad((string)$ad['id'], 4, '0', STR_PAD_LEFT) . '</div><div>' . e($place) . ', ' . e(date('d/m/Y')) . '</div></div>';
    echo '<div class="ltr-to">' . e(t('To')) . ': <b>' . e($ad['guardian_name'] ?: t('The parent / guardian of :n', ['n' => $ad['first_name'] . ' ' . $ad['last_name']])) . '</b>' . ($ad['guardian_phone'] ? '<br>' . e($ad['guardian_phone']) : '') . '</div>';
    echo '<div class="ltr-subject">' . e(t('Subject: Admission of :n into :c — academic year :y', ['n' => mb_strtoupper($ad['last_name']) . ' ' . $ad['first_name'], 'c' => $cls['name'] ?? '—', 'y' => $year['name']])) . '</div>';
    echo '<p>' . e(t('Dear Parent / Guardian,')) . '</p><p>' . e(t('We are pleased to inform you that, following the review of the application, :n has been admitted into :c at :s for the :y academic year.', ['n' => $ad['first_name'] . ' ' . $ad['last_name'], 'c' => $cls['name'] ?? '—', 's' => $s['name'], 'y' => $year['name']])) . '</p>';
    echo '<p>' . e(t('The student is expected to report on :d at 7:30 a.m. with the following:', ['d' => $d($report)])) . '</p><ul class="ltr-list"><li>' . e(t('This admission letter and a copy of the birth certificate')) . '</li><li>' . e(t('The last report card from the previous school')) . '</li><li>' . e(t('Four (4) passport photographs')) . '</li><li>' . e(t('The complete school uniform')) . '</li></ul>';
    if ($fees) {
        echo '<div class="doc-section">' . e(t('School fees for the term')) . '</div><table class="doc-table compact"><thead><tr><th class="l">' . e(t('Fee')) . '</th><th>' . e(t('Due date')) . '</th><th class="r">' . e(t('Amount')) . '</th></tr></thead><tbody>';
        $tot = 0;
        foreach ($fees as $f) { if (!$f['optional']) $tot += (int)$f['amount']; echo '<tr><td class="l">' . e($f['name']) . ($f['optional'] ? ' <small>(' . e(t('optional')) . ')</small>' : '') . '</td><td>' . e($d($f['due_date'])) . '</td><td class="r">' . money($f['amount']) . '</td></tr>'; }
        echo '</tbody><tfoot><tr><td class="l" colspan="2">' . e(t('Total required')) . '</td><td class="r">' . money($tot) . '</td></tr></tfoot></table>';
    }
    echo '<p>' . e(t('Fees can be paid at the bursary or by MTN Mobile Money / Orange Money through the parent portal. We look forward to welcoming your child.')) . '</p><p>' . e(t('Yours faithfully,')) . '</p>';
    echo $principalSign() . '</div>' . doc_footer('AD-' . $ad['id']) . doc_page_close();
    doc_layout_end();
    exit;
}

// ---------------------------------------------------------------- Fee defaulters list & reminder letters
$defaulters = function () use ($sid) {
    $min = max(1, int_in('min', 1));
    $args = [$sid];
    $w = '';
    if (int_in('class')) { $w = ' AND s.class_id=?'; $args[] = int_in('class'); }
    $args[] = $min;
    return all("SELECT s.*, c.name cname, SUM(i.total) due, SUM(i.paid) paid, SUM(i.total - i.paid) bal,
        (SELECT u.name FROM student_guardians g JOIN users u ON u.id=g.user_id WHERE g.student_id=s.id AND g.verified=1 ORDER BY g.is_primary DESC LIMIT 1) guardian,
        (SELECT u.phone FROM student_guardians g JOIN users u ON u.id=g.user_id WHERE g.student_id=s.id AND g.verified=1 ORDER BY g.is_primary DESC LIMIT 1) gphone
        FROM students s JOIN invoices i ON i.student_id=s.id AND i.status<>'void' LEFT JOIN classes c ON c.id=s.class_id
        WHERE s.school_id=? AND s.status='active'$w GROUP BY s.id HAVING bal >= ? ORDER BY c.name, s.last_name, s.first_name", $args);
};
if ($a === 'defaulters') {
    $need('finance.oversight'); require_doc('defaulters');
    $rows = $defaulters();
    audit('documents.defaulters', 'school', $sid, 'success', ['count' => count($rows)]);
    doc_layout_start(t('Fee defaulters'), true);
    echo doc_page_open() . doc_header($s, t('Fee defaulters list'), t('Balances as at :d', ['d' => date('d/m/Y')]) . (int_in('class') ? ' · ' . val('SELECT name FROM classes WHERE id=?', [int_in('class')]) : ''));
    $tot = array_sum(array_column($rows, 'bal'));
    echo '<div class="doc-kpis" style="--n:3"><div class="doc-kpi"><b>' . count($rows) . '</b><span>' . e(t('Students with a balance')) . '</span></div><div class="doc-kpi hl"><b>' . money($tot) . '</b><span>' . e(t('Total outstanding')) . '</span></div><div class="doc-kpi"><b>' . money(array_sum(array_column($rows, 'paid'))) . '</b><span>' . e(t('Already paid')) . '</span></div></div>';
    echo '<table class="doc-table compact"><thead><tr><th>#</th><th class="l">' . e(t('Student')) . '</th><th>' . e(t('Matricule')) . '</th><th>' . e(t('Class')) . '</th><th class="r">' . e(t('Total due')) . '</th><th class="r">' . e(t('Paid')) . '</th><th class="r">' . e(t('Balance')) . '</th><th class="l">' . e(t('Parent / guardian')) . '</th></tr></thead><tbody>';
    foreach ($rows as $i => $r) echo '<tr><td>' . ($i + 1) . '</td><td class="l strong">' . e($fullName($r)) . '</td><td>' . e($r['admission_no']) . '</td><td>' . e($r['cname']) . '</td><td class="r">' . money($r['due']) . '</td><td class="r pass">' . money($r['paid']) . '</td><td class="r fail">' . money($r['bal']) . '</td><td class="l">' . e(trim(($r['guardian'] ?? '') . ' ' . ($r['gphone'] ?? '')) ?: '—') . '</td></tr>';
    if (!$rows) echo '<tr><td colspan="8">' . e(t('No outstanding balances. Well done!')) . '</td></tr>';
    echo '</tbody><tfoot><tr><td></td><td class="l" colspan="5">' . e(t('Total outstanding')) . '</td><td class="r">' . money($tot) . '</td><td></td></tr></tfoot></table>';
    echo doc_signatures([t('Bursar'), t('Principal')]) . doc_footer('DEF-' . date('Ymd')) . doc_page_close();
    doc_layout_end();
    exit;
}
if ($a === 'reminders') {
    $need('finance.oversight'); require_doc('reminders');
    $rows = $defaulters();
    $deadline = preg_match('/^\d{4}-\d{2}-\d{2}$/', (string)get('deadline')) ? get('deadline') : date('Y-m-d', strtotime('+14 days'));
    $bursar = (string) val("SELECT u.name FROM users u JOIN user_roles r ON r.user_id=u.id AND r.role='finance' WHERE u.school_id=? LIMIT 1", [$sid]) ?: t('The Bursar');
    audit('documents.reminders', 'school', $sid, 'success', ['count' => count($rows)]);
    doc_layout_start(t('Fee reminder letters') . ' (' . count($rows) . ')');
    foreach ($rows as $r) {
        $items = all("SELECT ii.description, ii.amount FROM invoice_items ii JOIN invoices i ON i.id=ii.invoice_id WHERE i.student_id=? AND i.status<>'void' ORDER BY ii.id", [$r['id']]);
        echo doc_page_open('letter') . doc_header($s) . '<div class="ltr-body">';
        echo '<div class="ltr-meta"><div>' . e(t('Ref.')) . ' REM/' . date('Ymd') . '/' . (int)$r['id'] . '</div><div>' . e($place) . ', ' . e(date('d/m/Y')) . '</div></div>';
        echo '<div class="ltr-to">' . e(t('To')) . ': <b>' . e($r['guardian'] ?: t('The parent / guardian of :n', ['n' => $r['first_name'] . ' ' . $r['last_name']])) . '</b>' . ($r['gphone'] ? '<br>' . e($r['gphone']) : '') . '</div>';
        echo '<div class="ltr-subject">' . e(t('Subject: Reminder of outstanding school fees — :n (:c)', ['n' => $fullName($r), 'c' => $r['cname']])) . '<br><i>Objet : Rappel de frais de scolarité impayés</i></div>';
        echo '<p>' . e(t('Dear Parent / Guardian,')) . '</p><p>' . e(t('Our records show that the school fees of your child :n, matricule :m, in :c, are not yet fully paid. The details are as follows:', ['n' => $r['first_name'] . ' ' . $r['last_name'], 'm' => $r['admission_no'], 'c' => $r['cname']])) . '</p>';
        echo '<table class="doc-table compact"><thead><tr><th class="l">' . e(t('Description')) . '</th><th class="r">' . e(t('Amount')) . '</th></tr></thead><tbody>';
        foreach ($items as $it) echo '<tr><td class="l">' . e($it['description']) . '</td><td class="r">' . money($it['amount']) . '</td></tr>';
        echo '</tbody></table><div class="rc-totals"><div><span>' . e(t('Total due')) . ' / Total dû</span><b>' . money($r['due']) . '</b></div><div class="hl"><span>' . e(t('Paid')) . ' / Payé</span><b>' . money($r['paid']) . '</b></div><div class="big"><span>' . e(t('Balance to pay')) . ' / Reste à payer</span><b>' . money($r['bal']) . '</b></div></div>';
        echo '<p class="mt-3">' . e(t('We kindly ask you to settle this balance on or before :d, at the bursary or by MTN Mobile Money / Orange Money through the parent portal. If you have already paid, please ignore this letter and bring your receipt to the bursary.', ['d' => $d($deadline)])) . '</p>';
        echo '<p><i>Nous vous prions de bien vouloir régulariser cette situation avant le ' . e($d($deadline)) . '. Si le paiement a déjà été effectué, veuillez ne pas tenir compte de ce rappel.</i></p><p>' . e(t('Yours faithfully,')) . '</p>';
        echo '<div class="doc-signs" style="--n:2"><div class="doc-sign"><div class="line"></div><span>' . e($bursar) . ' — ' . e(t('Bursar')) . '</span></div><div class="doc-sign"><div class="line"></div><span>' . e($principal) . ' — ' . e(t('Principal')) . '</span></div></div>';
        echo '</div>' . doc_footer('REM-' . $r['admission_no']) . doc_page_close();
    }
    if (!$rows) echo doc_page_open() . doc_header($s, t('Fee reminder letters')) . empty_state(t('No outstanding balances. Well done!')) . doc_page_close();
    doc_layout_end();
    exit;
}

// ---------------------------------------------------------------- Attendance register (month) & absence report (term)
if ($a === 'register') {
    $need('attendance.reports'); require_doc('attendance_register');
    $cls = tfind('classes', int_in('class'));
    $month = preg_match('/^\d{4}-\d{2}$/', (string)get('month')) ? get('month') : date('Y-m');
    $days = array_map('intval', explode(',', $s['school_days'] ?: '1,2,3,4,5'));
    $dates = [];
    for ($t = strtotime($month . '-01'); date('Y-m', $t) === $month; $t = strtotime('+1 day', $t)) if (in_array((int)date('N', $t), $days, true)) $dates[] = date('Y-m-d', $t);
    $students = all("SELECT * FROM students WHERE school_id=? AND class_id=? AND status='active' ORDER BY last_name, first_name", [$sid, $cls['id']]);
    $rank = ['absent' => 4, 'late' => 3, 'excused' => 2, 'present' => 1];
    $grid = [];
    foreach (all("SELECT ar.student_id, se.date, ar.status FROM attendance_records ar JOIN attendance_sessions se ON se.id=ar.session_id WHERE se.class_id=? AND se.date BETWEEN ? AND ?", [$cls['id'], $month . '-01', date('Y-m-t', strtotime($month . '-01'))]) as $r) {
        $cur = $grid[$r['student_id']][$r['date']] ?? null;
        if (!$cur || $rank[$r['status']] > $rank[$cur]) $grid[$r['student_id']][$r['date']] = $r['status'];
    }
    $code = ['present' => 'P', 'absent' => 'A', 'late' => 'L', 'excused' => 'E'];
    audit('documents.attendance_register', 'class', $cls['id'], 'success', ['month' => $month]);
    doc_layout_start(t('Attendance register') . ' — ' . $cls['name'], true);
    echo doc_page_open() . doc_header($s, t('Attendance register'), $cls['name'] . ' · ' . date('F Y', strtotime($month . '-01')));
    echo '<table class="doc-table dense att-reg"><thead><tr><th>#</th><th class="l">' . e(t('Student')) . '</th>';
    foreach ($dates as $dt) echo '<th>' . date('d', strtotime($dt)) . '<small>' . e(mb_substr(day_name((int)date('N', strtotime($dt))), 0, 2)) . '</small></th>';
    echo '<th>A</th><th>L</th><th>E</th></tr></thead><tbody>';
    foreach ($students as $i => $st) {
        $cnt = ['absent' => 0, 'late' => 0, 'excused' => 0];
        echo '<tr><td>' . ($i + 1) . '</td><td class="l strong">' . e($fullName($st)) . '</td>';
        foreach ($dates as $dt) { $v = $grid[$st['id']][$dt] ?? null; if ($v && isset($cnt[$v])) $cnt[$v]++; echo '<td class="att-' . e($v ?? 'none') . '">' . ($v ? $code[$v] : '') . '</td>'; }
        echo '<td class="' . ($cnt['absent'] ? 'fail' : '') . '">' . $cnt['absent'] . '</td><td>' . $cnt['late'] . '</td><td>' . $cnt['excused'] . '</td></tr>';
    }
    echo '</tbody></table><div class="doc-key"><b>P</b> ' . e(t('present')) . ' · <b>A</b> ' . e(t('absent')) . ' · <b>L</b> ' . e(t('late')) . ' · <b>E</b> ' . e(t('excused')) . ' · ' . e(t('blank = no register taken that day')) . '</div>';
    echo doc_signatures([t('Class master'), t('Discipline master'), t('Principal')]) . doc_footer('REG-' . $cls['id'] . '-' . $month) . doc_page_close();
    doc_layout_end();
    exit;
}
if ($a === 'absences') {
    $need('attendance.reports'); require_doc('absence_report');
    $term = int_in('term') ? tfind('terms', int_in('term')) : current_term();
    if (!$term) abort(404);
    $args = [$sid, $term['start_date'], $term['end_date'], $sid];
    $w = '';
    if (int_in('class')) { $w = ' AND s.class_id=?'; $args[] = int_in('class'); }
    // One status per student per day (worst of the day), within the term
    $rows = all("SELECT s.*, c.name cname, COALESCE(SUM(x.st='absent'),0) ab, COALESCE(SUM(x.st='late'),0) la, COALESCE(SUM(x.st='excused'),0) ex, COUNT(x.st) days FROM students s LEFT JOIN classes c ON c.id=s.class_id
        LEFT JOIN (SELECT ar.student_id, se.date, ELT(MAX(FIELD(ar.status,'present','excused','late','absent')),'present','excused','late','absent') st FROM attendance_records ar JOIN attendance_sessions se ON se.id=ar.session_id WHERE se.school_id=? AND se.date BETWEEN ? AND ? GROUP BY ar.student_id, se.date) x ON x.student_id=s.id
        WHERE s.school_id=? AND s.status='active'$w GROUP BY s.id ORDER BY ab DESC, la DESC, s.last_name", $args);
    $limit = max(1, int_in('flag', 3));
    audit('documents.absence_report', 'term', $term['id']);
    doc_layout_start(t('Absence report'));
    echo doc_page_open() . doc_header($s, t('Absence report'), $term['name'] . (int_in('class') ? ' · ' . val('SELECT name FROM classes WHERE id=?', [int_in('class')]) : ' · ' . t('All classes')));
    $flagged = count(array_filter($rows, fn($r) => (int)$r['ab'] >= $limit));
    echo '<div class="doc-kpis" style="--n:3"><div class="doc-kpi"><b>' . array_sum(array_column($rows, 'ab')) . '</b><span>' . e(t('Days absent (total)')) . '</span></div><div class="doc-kpi"><b>' . array_sum(array_column($rows, 'la')) . '</b><span>' . e(t('Late arrivals')) . '</span></div><div class="doc-kpi' . ($flagged ? ' bad' : '') . '"><b>' . $flagged . '</b><span>' . e(t('Students with :n+ absences', ['n' => $limit])) . '</span></div></div>';
    echo '<table class="doc-table compact"><thead><tr><th>#</th><th class="l">' . e(t('Student')) . '</th><th>' . e(t('Class')) . '</th><th>' . e(t('Days recorded')) . '</th><th>' . e(t('Absent')) . '</th><th>' . e(t('Late')) . '</th><th>' . e(t('Excused')) . '</th><th>' . e(t('Attendance')) . '</th></tr></thead><tbody>';
    foreach ($rows as $i => $r) { $rate = $r['days'] ? round(((int)$r['days'] - (int)$r['ab']) / (int)$r['days'] * 100) : null; echo '<tr' . ((int)$r['ab'] >= $limit ? ' class="low"' : '') . '><td>' . ($i + 1) . '</td><td class="l strong">' . e($fullName($r)) . '</td><td>' . e($r['cname']) . '</td><td>' . (int)$r['days'] . '</td><td class="fail">' . (int)$r['ab'] . '</td><td>' . (int)$r['la'] . '</td><td>' . (int)$r['ex'] . '</td><td>' . ($rate === null ? '—' : $rate . '%') . '</td></tr>'; }
    echo '</tbody></table>' . doc_signatures([t('Discipline master'), t('Principal')]) . doc_footer('ABS-' . $term['id']) . doc_page_close();
    doc_layout_end();
    exit;
}

// ---------------------------------------------------------------- Exam timetable & seating lists
$examClasses = function () use ($sid) {
    $ids = array_values(array_filter(array_map('intval', (array)($_GET['classes'] ?? []))));
    return $ids ? all('SELECT * FROM classes WHERE school_id=? AND id IN (' . in_list($ids) . ') ORDER BY name', array_merge([$sid], $ids)) : all('SELECT * FROM classes WHERE school_id=? ORDER BY name', [$sid]);
};
if ($a === 'exam_timetable') {
    $need('results.approve'); require_doc('exam_timetable');
    $exam = tfind('exams', int_in('exam'));
    $classes = $examClasses();
    $start = preg_match('/^\d{4}-\d{2}-\d{2}$/', (string)get('start')) ? get('start') : ($exam['start_date'] ?: date('Y-m-d'));
    $perDay = max(1, min(4, int_in('per_day', 2))); $dur = max(30, min(240, int_in('duration', 120))); $gap = max(0, min(120, int_in('gap', 30)));
    $first = preg_match('/^\d{2}:\d{2}$/', (string)get('first')) ? get('first') : '08:00';
    $days = array_map('intval', explode(',', $s['school_days'] ?: '1,2,3,4,5'));
    $subjects = $classes ? all('SELECT sb.id, sb.name, MAX(COALESCE(cs.coefficient, sb.coefficient)) coef, GROUP_CONCAT(DISTINCT c.name ORDER BY c.name SEPARATOR ", ") cls FROM class_subjects cs JOIN subjects sb ON sb.id=cs.subject_id JOIN classes c ON c.id=cs.class_id WHERE cs.class_id IN (' . in_list(array_column($classes, 'id')) . ') GROUP BY sb.id ORDER BY coef DESC, sb.name', array_column($classes, 'id')) : [];
    $slots = []; $t = strtotime($start);
    while (count($slots) < count($subjects)) {
        if (in_array((int)date('N', $t), $days, true)) {
            $tm = strtotime(date('Y-m-d', $t) . ' ' . $first);
            for ($k = 0; $k < $perDay && count($slots) < count($subjects); $k++) { $slots[] = [$tm, $tm + $dur * 60]; $tm += ($dur + $gap) * 60; }
        }
        $t = strtotime('+1 day', $t);
    }
    audit('documents.exam_timetable', 'exam', $exam['id']);
    doc_layout_start(t('Exam timetable') . ' — ' . $exam['name']);
    echo doc_page_open() . doc_header($s, t('Examination timetable'), $exam['name'] . ' · ' . t('Academic year') . ' ' . $year['name']);
    echo '<table class="doc-table"><thead><tr><th>' . e(t('Day')) . '</th><th>' . e(t('Date')) . '</th><th>' . e(t('Time')) . '</th><th class="l">' . e(t('Subject')) . '</th><th>' . e(t('Duration')) . '</th><th class="l">' . e(t('Classes')) . '</th></tr></thead><tbody>';
    $prev = '';
    foreach ($subjects as $i => $sb) {
        [$a1, $b1] = $slots[$i]; $day = date('Y-m-d', $a1);
        echo '<tr' . ($day !== $prev && $prev !== '' ? ' class="ex-newday"' : '') . '><td class="strong">' . ($day !== $prev ? e(day_name((int)date('N', $a1))) : '') . '</td><td>' . ($day !== $prev ? e(date('d/m/Y', $a1)) : '') . '</td><td>' . date('H:i', $a1) . ' – ' . date('H:i', $b1) . '</td><td class="l strong">' . e($sb['name']) . '</td><td>' . (int)($dur / 60) . 'h' . str_pad((string)($dur % 60), 2, '0', STR_PAD_LEFT) . '</td><td class="l small">' . e(count($classes) === count(array_unique(explode(', ', $sb['cls']))) && count($classes) > 3 ? t('All classes') : $sb['cls']) . '</td></tr>';
        $prev = $day;
    }
    if (!$subjects) echo '<tr><td colspan="6">' . e(t('No subjects are assigned to these classes.')) . '</td></tr>';
    echo '</tbody></table><div class="doc-key">' . e(t('Students must be seated 15 minutes before each paper with their ID card. Phones and unauthorised documents are forbidden in the examination hall.')) . '</div>';
    echo doc_signatures([t('Examinations officer'), t('Principal')]) . doc_footer('EXT-' . $exam['id']) . doc_page_close();
    doc_layout_end();
    exit;
}
if ($a === 'seating') {
    $need('results.approve'); require_doc('seating_list');
    $exam = tfind('exams', int_in('exam'));
    $classes = $examClasses();
    $perRoom = max(5, min(200, int_in('per_room', 40)));
    // Interleave classes so neighbours come from different classes
    $queues = [];
    foreach ($classes as $c) $queues[] = all("SELECT s.*, ? cname FROM students s WHERE s.school_id=? AND s.class_id=? AND s.status='active' ORDER BY s.last_name, s.first_name", [$c['name'], $sid, $c['id']]);
    $all = [];
    if (get('mix', '1')) { while (array_filter($queues)) foreach ($queues as &$q) if ($q) $all[] = array_shift($q); unset($q); }
    else foreach ($queues as $q) $all = array_merge($all, $q);
    $rooms = all("SELECT * FROM rooms WHERE school_id=? AND room_type IN ('classroom','hall') ORDER BY room_type='hall' DESC, name", [$sid]);
    $prefix = strtoupper(preg_replace('/[^A-Z0-9]/i', '', (string)$s['code'])) . '-' . str_pad((string)$exam['id'], 2, '0', STR_PAD_LEFT) . '-';
    audit('documents.seating', 'exam', $exam['id'], 'success', ['students' => count($all)]);
    doc_layout_start(t('Seating lists') . ' — ' . $exam['name']);
    foreach (array_chunk($all, $perRoom) as $n => $chunk) {
        $room = $rooms[$n]['name'] ?? (t('Hall') . ' ' . ($n + 1));
        echo doc_page_open() . doc_header($s, t('Seating list') . ' — ' . $room, $exam['name'] . ' · ' . t('Academic year') . ' ' . $year['name']);
        echo doc_info([[t('Examination room'), $room], [t('Candidates'), count($chunk)], [t('Seats'), ($n * $perRoom + 1) . ' – ' . ($n * $perRoom + count($chunk))]], 3);
        echo '<table class="doc-table compact"><thead><tr><th>' . e(t('Seat')) . '</th><th>' . e(t('Candidate no.')) . '</th><th class="l">' . e(t('Name')) . '</th><th>' . e(t('Class')) . '</th><th class="l" style="width:28%">' . e(t('Signature')) . '</th></tr></thead><tbody>';
        foreach ($chunk as $i => $st) { $no = $n * $perRoom + $i + 1; echo '<tr><td class="strong">' . $no . '</td><td>' . e($prefix . str_pad((string)$no, 4, '0', STR_PAD_LEFT)) . '</td><td class="l strong">' . e($fullName($st)) . '</td><td>' . e($st['cname']) . '</td><td></td></tr>'; }
        echo '</tbody></table>' . doc_signatures([t('Invigilator 1'), t('Invigilator 2'), t('Examinations officer')]) . doc_footer('SEAT-' . $exam['id'] . '-' . ($n + 1)) . doc_page_close();
    }
    if (!$all) echo doc_page_open() . doc_header($s, t('Seating list')) . empty_state(t('No students in the selected classes.')) . doc_page_close();
    doc_layout_end();
    exit;
}

// ---------------------------------------------------------------- Honour roll, merit certificates, class council minutes
$mention = fn(float $avg) => $avg >= 16 ? [t('Congratulations'), 'Félicitations', 'A'] : ($avg >= 14 ? [t('Encouragement'), 'Encouragements', 'B'] : [t('Honour roll'), 'Tableau d’honneur', 'C']);
$honourRows = function (int $termId) use ($sid) {
    $min = (float) (get('min') !== null && get('min') !== '' ? get('min') : 12);
    $args = [$sid, $termId, $min];
    $w = '';
    if (int_in('class')) { $w = ' AND rc.class_id=?'; $args[] = int_in('class'); }
    return all("SELECT rc.*, s.first_name, s.last_name, s.admission_no, s.gender, c.name cname FROM report_cards rc JOIN students s ON s.id=rc.student_id JOIN classes c ON c.id=rc.class_id WHERE rc.school_id=? AND rc.term_id=? AND rc.status='published' AND rc.average >= ?$w ORDER BY c.name, rc.rank_pos", $args);
};
if ($a === 'honour') {
    $need('results.approve'); require_doc('honour_roll');
    $term = tfind('terms', int_in('term'));
    $rows = $honourRows((int)$term['id']);
    audit('documents.honour_roll', 'term', $term['id']);
    doc_layout_start(t('Honour roll') . ' — ' . $term['name']);
    echo doc_page_open() . doc_header($s, t('Honour roll') . ' / Tableau d’honneur', $term['name'] . ' · ' . t('Academic year') . ' ' . $year['name']);
    $byClass = [];
    foreach ($rows as $r) $byClass[$r['cname']][] = $r;
    foreach ($byClass as $cn => $list) {
        echo '<div class="doc-section">' . e($cn) . '</div><table class="doc-table compact"><thead><tr><th>' . e(t('Rank')) . '</th><th class="l">' . e(t('Student')) . '</th><th>' . e(t('Average')) . '</th><th class="l">' . e(t('Mention')) . '</th></tr></thead><tbody>';
        foreach ($list as $r) { $m = $mention((float)$r['average']); echo '<tr><td class="strong">' . (int)$r['rank_pos'] . '/' . (int)$r['class_size'] . '</td><td class="l strong">' . e($fullName($r)) . '</td><td class="pass">' . fmark($r['average']) . '</td><td class="l"><span class="chip-r g-' . $m[2] . '">' . e($m[0]) . '</span> <i class="x-small">' . e($m[1]) . '</i></td></tr>'; }
        echo '</tbody></table>';
    }
    if (!$rows) echo '<div class="doc-box">' . e(t('No published report card reaches the threshold for this term.')) . '</div>';
    echo '<div class="doc-key"><b>' . e(t('Congratulations')) . '</b> ≥ 16 · <b>' . e(t('Encouragement')) . '</b> ≥ 14 · <b>' . e(t('Honour roll')) . '</b> ≥ ' . fmark((float)(get('min') ?: 12)) . ' — ' . e(t('published report cards only')) . '</div>';
    echo doc_signatures([t('Principal')]) . doc_footer('HON-' . $term['id']) . doc_page_close();
    doc_layout_end();
    exit;
}
if ($a === 'merit') {
    $need('results.approve'); require_doc('merit_certificates');
    $term = tfind('terms', int_in('term'));
    $rows = $honourRows((int)$term['id']);
    audit('documents.merit_certificates', 'term', $term['id'], 'success', ['count' => count($rows)]);
    doc_layout_start(t('Merit certificates') . ' (' . count($rows) . ')', true);
    $corner = '<svg viewBox="0 0 120 120" aria-hidden="true"><g fill="none" stroke="currentColor" stroke-width="1.6" stroke-linecap="round"><path d="M6 114V40C6 20 20 6 40 6h74"/><path d="M16 114V48c0-18 14-32 32-32h66" opacity=".55"/><path d="M40 6c0 18 -16 34 -34 34"/><circle cx="40" cy="40" r="7"/><path d="M40 33c10-14 26-18 40-14M33 40c-14 10-18 26-14 40"/><path d="M58 22c6 4 14 4 20 0M22 58c4 6 4 14 0 20" opacity=".7"/></g></svg>';
    $seal = function (string $mark) {
        $rays = '';
        for ($i = 0; $i < 36; $i++) { $a = deg2rad($i * 10); $rays .= sprintf('<path d="M%.1f %.1fL%.1f %.1fL%.1f %.1fZ"/>', 60 + 46 * cos($a - .09), 60 + 46 * sin($a - .09), 60 + 56 * cos($a), 60 + 56 * sin($a), 60 + 46 * cos($a + .09), 60 + 46 * sin($a + .09)); }
        return '<svg class="merit-seal" viewBox="0 0 120 150" aria-hidden="true"><defs><radialGradient id="sg" cx="40%" cy="35%"><stop offset="0" stop-color="#FFE9A3"/><stop offset=".55" stop-color="#E0A100"/><stop offset="1" stop-color="#9A6A00"/></radialGradient>'
            . '<path id="sarc" d="M60 60 m-34 0 a34 34 0 1 1 68 0 a34 34 0 1 1 -68 0"/></defs>'
            . '<path d="M38 100 L28 146 L44 136 L52 150 L58 104Z" fill="var(--doc-c2)"/><path d="M82 100 L92 146 L76 136 L68 150 L62 104Z" fill="var(--doc-c1)"/>'
            . '<g fill="url(#sg)">' . $rays . '</g><circle cx="60" cy="60" r="46" fill="url(#sg)"/><circle cx="60" cy="60" r="41" fill="none" stroke="#FFF3C4" stroke-width="1.2"/><circle cx="60" cy="60" r="27" fill="none" stroke="#FFF3C4" stroke-width=".8"/>'
            . '<text font-family="Poppins, sans-serif" font-size="7.2" font-weight="700" letter-spacing="1.6" fill="#5A3E00"><textPath href="#sarc" startOffset="0">EXCELLENCE · MÉRITE · EXCELLENCE · MÉRITE ·</textPath></text>'
            . '<text x="60" y="66" text-anchor="middle" font-family="Georgia, serif" font-size="17" font-weight="700" fill="#4A3300">' . e($mark) . '</text></svg>';
    };
    foreach ($rows as $r) {
        $m = $mention((float)$r['average']);
        $serial = 'MC-' . date('Y') . '-' . str_pad((string)$r['id'], 6, '0', STR_PAD_LEFT);
        echo doc_page_open('merit') . '<div class="merit-sheet">'
            . '<div class="merit-guilloche"></div><div class="merit-border">'
            . '<span class="merit-corner tl">' . $corner . '</span><span class="merit-corner tr">' . $corner . '</span><span class="merit-corner bl">' . $corner . '</span><span class="merit-corner br">' . $corner . '</span>'
            . '<div class="merit-rosette"></div><div class="merit-wm">' . doc_crest($s, 260) . '</div>'
            . '<div class="merit-content">'
            . '<div class="merit-state">REPUBLIC OF CAMEROON · Peace – Work – Fatherland · RÉPUBLIQUE DU CAMEROUN</div>'
            . '<div class="merit-top">' . doc_crest($s, 58) . '<div><div class="merit-school">' . e($s['name']) . '</div><div class="merit-motto">' . e($s['motto'] ?: t('Academic year') . ' ' . $year['name']) . '</div></div></div>'
            . '<div class="merit-title">' . e(t('Certificate of Merit')) . '</div><div class="merit-sub">Certificat de mérite</div>'
            . '<div class="merit-ribbon"><span>' . e($m[0]) . ' · ' . e($m[1]) . '</span></div>'
            . '<div class="merit-text">' . e(t('is proudly awarded to')) . '</div>'
            . '<div class="merit-name">' . e($r['first_name'] . ' ' . mb_strtoupper($r['last_name'])) . '</div>'
            . '<div class="merit-text">' . e(t('for outstanding academic performance in :c during the :t, with an average of :a/20 and a rank of :r out of :n.', ['c' => $r['cname'], 't' => $term['name'], 'a' => fmark($r['average']), 'r' => (int)$r['rank_pos'], 'n' => (int)$r['class_size']])) . '</div>'
            . '<div class="merit-stats"><div><b>' . fmark($r['average']) . '</b><span>' . e(t('Average')) . ' /20</span></div><div><b>' . (int)$r['rank_pos'] . '<sup>' . ((int)$r['rank_pos'] === 1 ? 'st' : ((int)$r['rank_pos'] === 2 ? 'nd' : ((int)$r['rank_pos'] === 3 ? 'rd' : 'th'))) . '</sup>/' . (int)$r['class_size'] . '</b><span>' . e(t('Rank')) . '</span></div><div><b>' . e($r['cname']) . '</b><span>' . e(t('Class')) . '</span></div><div><b>' . e($term['name']) . '</b><span>' . e($year['name']) . '</span></div></div>'
            . '<div class="merit-foot"><div class="merit-sign"><div class="line"></div><b>' . e((string) val('SELECT u.name FROM classes c JOIN users u ON u.id=c.class_master_id WHERE c.id=?', [$r['class_id']]) ?: '—') . '</b><span>' . e(t('Class master')) . '</span></div>'
            . $seal($m[2] === 'A' ? '★★★' : ($m[2] === 'B' ? '★★' : '★'))
            . '<div class="merit-sign"><div class="line"></div><b>' . e($principal) . '</b><span>' . e(t('Principal')) . '</span></div></div>'
            . '<div class="merit-meta"><span>' . e($place) . ', ' . date('d/m/Y') . '</span><span>N° ' . e($serial) . '</span>' . doc_qr('student', (int)$r['student_id'], 'merit-qr') . '</div>'
            . '</div></div></div>' . doc_page_close();
    }
    if (!$rows) echo doc_page_open() . doc_header($s, t('Merit certificates')) . empty_state(t('No published report card reaches the threshold for this term.')) . doc_page_close();
    doc_layout_end();
    exit;
}
if ($a === 'council') {
    $need('results.approve'); require_doc('council_minutes');
    $term = tfind('terms', int_in('term'));
    $cls = one('SELECT c.*, u.name master FROM classes c LEFT JOIN users u ON u.id=c.class_master_id WHERE c.id=? AND c.school_id=?', [int_in('class'), $sid]) ?: abort(404);
    $cards = all('SELECT rc.*, s.first_name, s.last_name FROM report_cards rc JOIN students s ON s.id=rc.student_id WHERE rc.term_id=? AND rc.class_id=? ORDER BY rc.rank_pos IS NULL, rc.rank_pos', [$term['id'], $cls['id']]);
    $teachers = all('SELECT DISTINCT u.name, sb.name subject FROM teacher_assignments ta JOIN users u ON u.id=ta.teacher_id JOIN subjects sb ON sb.id=ta.subject_id WHERE ta.class_id=? AND (ta.end_date IS NULL OR ta.end_date>=CURDATE()) ORDER BY sb.name', [$cls['id']]);
    $pass = (float)$s['pass_mark'];
    $avgs = array_filter(array_map(fn($c) => $c['average'], $cards), fn($v) => $v !== null);
    $subj = [];
    foreach ($cards as $c) foreach (json_decode($c['data'], true)['rows'] ?? [] as $r) if ($r['avg'] !== null) $subj[$r['subject']][] = $r['avg'];
    ksort($subj);
    $abs = [];
    foreach ($cards as $c) { $att = json_decode($c['data'], true)['attendance'] ?? []; if (($att['absent'] ?? 0) > 0) $abs[] = [$c, (int)$att['absent']]; }
    usort($abs, fn($x, $y) => $y[1] <=> $x[1]);
    audit('documents.council_minutes', 'class', $cls['id'], 'success', ['term' => $term['id']]);
    doc_layout_start(t('Class council minutes') . ' — ' . $cls['name']);
    echo doc_page_open() . doc_header($s, t('Class council minutes') . ' / Procès-verbal du conseil de classe', $cls['name'] . ' · ' . $term['name'] . ' · ' . $year['name']);
    echo doc_info([[t('Class'), $cls['name']], [t('Class master'), $cls['master'] ?: '—'], [t('Date of meeting'), '……/……/' . date('Y')], [t('Chaired by'), $principal], [t('Venue'), '…………………………'], [t('Students'), count($cards)]], 3);
    echo '<div class="doc-section">' . e(t('1. Results of the class')) . '</div><div class="doc-kpis" style="--n:5"><div class="doc-kpi hl"><b>' . fmark($avgs ? array_sum($avgs) / count($avgs) : null) . '</b><span>' . e(t('Class average')) . '</span></div><div class="doc-kpi"><b>' . fmark($avgs ? max($avgs) : null) . '</b><span>' . e(t('Highest')) . '</span></div><div class="doc-kpi"><b>' . fmark($avgs ? min($avgs) : null) . '</b><span>' . e(t('Lowest')) . '</span></div><div class="doc-kpi"><b>' . count(array_filter($avgs, fn($v) => $v >= $pass)) . '/' . count($avgs) . '</b><span>' . e(t('Passed')) . '</span></div><div class="doc-kpi"><b>' . ($avgs ? round(count(array_filter($avgs, fn($v) => $v >= $pass)) / count($avgs) * 100) : 0) . '%</b><span>' . e(t('Pass rate')) . '</span></div></div>';
    echo '<div class="doc-grid2"><div><div class="doc-section">' . e(t('2. Subject averages')) . '</div><table class="doc-table compact"><tbody>';
    foreach ($subj as $n => $v) { $m = array_sum($v) / count($v); echo '<tr><td class="l">' . e($n) . '</td><td class="' . ($m < $pass ? 'fail' : 'pass') . '">' . fmark($m) . '</td></tr>'; }
    echo '</tbody></table></div><div><div class="doc-section">' . e(t('3. Best students')) . '</div><table class="doc-table compact"><tbody>';
    foreach (array_slice(array_filter($cards, fn($c) => $c['average'] !== null), 0, 5) as $c) echo '<tr><td>' . (int)$c['rank_pos'] . '</td><td class="l strong">' . e($fullName($c)) . '</td><td class="pass">' . fmark($c['average']) . '</td></tr>';
    echo '</tbody></table><div class="doc-section">' . e(t('5. Attendance')) . '</div><table class="doc-table compact"><tbody>';
    foreach (array_slice($abs, 0, 5) as [$c, $n]) echo '<tr><td class="l">' . e($fullName($c)) . '</td><td class="fail">' . $n . ' ' . e(t('absence(s)')) . '</td></tr>';
    if (!$abs) echo '<tr><td>' . e(t('No absences recorded.')) . '</td></tr>';
    echo '</tbody></table></div></div>';
    echo '<div class="doc-section">' . e(t('4. Students below the pass mark — decisions')) . '</div><table class="doc-table compact"><thead><tr><th class="l">' . e(t('Student')) . '</th><th>' . e(t('Average')) . '</th><th>' . e(t('Rank')) . '</th><th class="l" style="width:45%">' . e(t('Decision (warning, encouragement, follow-up…)')) . '</th></tr></thead><tbody>';
    $low = array_filter($cards, fn($c) => $c['average'] !== null && (float)$c['average'] < $pass);
    foreach ($low as $c) echo '<tr><td class="l strong">' . e($fullName($c)) . '</td><td class="fail">' . fmark($c['average']) . '</td><td>' . (int)$c['rank_pos'] . '</td><td></td></tr>';
    if (!$low) echo '<tr><td colspan="4">' . e(t('Every student reached the pass mark.')) . '</td></tr>';
    echo '</tbody></table><div class="doc-section">' . e(t('6. General observations and recommendations')) . '</div><div class="doc-box council-lines"></div>';
    echo '<div class="doc-section">' . e(t('7. Members present')) . '</div><table class="doc-table compact"><thead><tr><th class="l">' . e(t('Name')) . '</th><th class="l">' . e(t('Subject / role')) . '</th><th style="width:30%">' . e(t('Signature')) . '</th></tr></thead><tbody>';
    foreach (array_merge([['name' => $principal, 'subject' => t('Chair')], ['name' => $cls['master'] ?: '—', 'subject' => t('Class master')]], $teachers) as $tch) echo '<tr><td class="l">' . e($tch['name']) . '</td><td class="l">' . e($tch['subject']) . '</td><td></td></tr>';
    echo '</tbody></table>' . doc_signatures([t('Secretary'), t('Class master'), t('Chair / Principal')]) . doc_footer('PV-' . $cls['id'] . '-' . $term['id']) . doc_page_close();
    doc_layout_end();
    exit;
}

// ---------------------------------------------------------------- Documents centre (hub)
$terms = terms_list();
$exams = pairs('SELECT e.id, CONCAT(e.name, " · ", t.name) FROM exams e JOIN terms t ON t.id=e.term_id WHERE e.school_id=? ORDER BY t.start_date DESC, e.start_date, e.id', [$sid]);
$classes = classes_list();
$studentOpts = '';
$curCls = null;
foreach (all("SELECT s.id, s.first_name, s.last_name, s.admission_no, c.name cname FROM students s LEFT JOIN classes c ON c.id=s.class_id WHERE s.school_id=? AND s.status='active' ORDER BY c.name, s.last_name, s.first_name", [$sid]) as $st) {
    if ($st['cname'] !== $curCls) { $studentOpts .= ($curCls !== null ? '</optgroup>' : '') . '<optgroup label="' . e($st['cname'] ?: t('No class')) . '">'; $curCls = $st['cname']; }
    $studentOpts .= '<option value="' . (int)$st['id'] . '">' . e(mb_strtoupper($st['last_name']) . ' ' . $st['first_name'] . ' · ' . $st['admission_no']) . '</option>';
}
$studentOpts .= $curCls !== null ? '</optgroup>' : '';
$approved = pairs("SELECT id, CONCAT(last_name, ' ', first_name) FROM admissions WHERE school_id=? AND status IN ('approved','enrolled') ORDER BY created_at DESC", [$sid]);
$lock = fn(string $doc) => doc_allowed($doc) ? '' : ' <span class="badge text-bg-secondary"><i class="bi bi-lock"></i> ' . e(t('Paid plans')) . '</span>';
$card = function (string $icon, string $title, string $desc, string $body, string $doc = '') use ($lock) {
    return '<div class="col-md-6 col-xl-4"><div class="card shadow-sm h-100 doc-card"><div class="card-body"><div class="d-flex gap-2 align-items-start mb-2"><span class="doc-card-ic"><i class="bi bi-' . $icon . '"></i></span><div><h3 class="h6 mb-0">' . e($title) . ($doc ? $lock($doc) : '') . '</h3><div class="small text-muted">' . e($desc) . '</div></div></div>' . $body . '</div></div></div>';
};
$form = fn(string $a, string $fields, string $btn, string $extra = '') => '<form action="index.php" target="_blank" class="d-flex flex-column gap-2"><input type="hidden" name="r" value="sms/documents"><input type="hidden" name="a" value="' . $a . '">' . $fields . '<button class="btn btn-sm btn-primary align-self-start"><i class="bi bi-printer"></i> ' . e($btn) . '</button>' . $extra . '</form>';
$selC = fn(string $name = 'class', bool $all = true) => '<select class="form-select form-select-sm" name="' . $name . '"' . ($all ? '' : ' required') . '>' . sel($classes, '', $all, t('All classes')) . '</select>';
$selClasses = '<select class="form-select form-select-sm" name="classes[]" multiple size="4" aria-label="' . e(t('Classes')) . '">' . sel($classes, '', false) . '</select><div class="x-small text-muted">' . e(t('None selected = all classes (Ctrl/Cmd+click for several)')) . '</div>';

sms_layout_start(t('Documents'), t('Every printable document of the school, in one place'));
if ($s['plan_code'] === FREE_PLAN) echo '<div class="alert alert-info d-flex flex-wrap align-items-center gap-2"><i class="bi bi-info-circle"></i> ' . e(t('Free plan: staff lists, class lists and mark sheets are included. Documents marked “Paid plans” need Essential or Complete.')) . ' <a class="ms-auto btn btn-sm btn-primary" href="' . e(url('site/pricing')) . '">' . e(t('See plans')) . '</a></div>';
echo '<h2 class="h6 text-muted text-uppercase mt-2 mb-2">' . e(t('Students')) . '</h2><div class="row g-3 mb-4">';
if (can('students.view')) {
    echo $card('patch-check', t('Certificate of enrollment'), t('Certificat de scolarité, bilingual, for one student.'), $form('enrollment', '<select class="form-select form-select-sm" name="student" required>' . $studentOpts . '</select>', t('Generate')), 'enrollment_certificate');
    echo $card('list-ol', t('Class lists'), t('Names, matricules, dates and places of birth.'), '<a class="btn btn-sm btn-primary" target="_blank" href="' . e(url('sms/students', ['a' => 'print_list'])) . '"><i class="bi bi-printer"></i> ' . e(t('All students')) . '</a> <span class="small text-muted">' . e(t('or filter a class on the Students page')) . '</span>', 'students_list');
    echo $card('person-badge', t('Student ID cards'), t('Front and back, 5 cards per A4 page.'), '<form action="index.php" target="_blank" class="d-flex flex-column gap-2"><input type="hidden" name="r" value="sms/students"><input type="hidden" name="a" value="id_cards"><input type="hidden" name="status" value="active">' . $selC() . '<button class="btn btn-sm btn-primary align-self-start"><i class="bi bi-printer"></i> ' . e(t('Generate')) . '</button></form>', 'id_card');
}
if (can('students.manage')) echo $card('box-arrow-right', t('Leaving / transfer certificate'), t('Certificat de départ with fees status.'), $form('leaving', '<select class="form-select form-select-sm" name="student" required>' . $studentOpts . '</select><div class="d-flex gap-2"><select class="form-select form-select-sm" name="reason"><option value="transfer">' . e(t('Transfer')) . '</option><option value="withdrawal">' . e(t('Withdrawal')) . '</option><option value="completed">' . e(t('Completion of studies')) . '</option></select><input class="form-control form-control-sm" type="date" name="date" value="' . date('Y-m-d') . '"></div><input class="form-control form-control-sm" name="destination" placeholder="' . e(t('Destination school (optional)')) . '"><select class="form-select form-select-sm" name="conduct"><option>Excellent</option><option selected>Good</option><option>Fair</option></select>', t('Generate')), 'leaving_certificate');
if (can('admissions.manage')) echo $card('envelope-paper', t('Admission letter'), t('For approved applications, with the term’s fees.'), $approved ? $form('admission', '<select class="form-select form-select-sm" name="id" required>' . sel($approved, '', false) . '</select><label class="small">' . e(t('Reporting date')) . '<input class="form-control form-control-sm" type="date" name="report"></label>', t('Generate')) : '<div class="small text-muted">' . e(t('No approved admission yet.')) . '</div>', 'admission_letter');
echo '</div>';

if (can('finance.oversight')) {
    echo '<h2 class="h6 text-muted text-uppercase mb-2">' . e(t('Finance')) . '</h2><div class="row g-3 mb-4">';
    echo $card('exclamation-diamond', t('Fee defaulters list'), t('Students with an outstanding balance, with parents’ contacts.'), $form('defaulters', $selC() . '<label class="small">' . e(t('Minimum balance (FCFA)')) . '<input class="form-control form-control-sm" type="number" name="min" value="1" min="1"></label>', t('Generate')), 'defaulters');
    echo $card('envelope-exclamation', t('Reminder letters'), t('One bilingual letter per defaulter, with the details.'), $form('reminders', $selC() . '<div class="d-flex gap-2"><label class="small flex-fill">' . e(t('Minimum balance')) . '<input class="form-control form-control-sm" type="number" name="min" value="1" min="1"></label><label class="small flex-fill">' . e(t('Pay before')) . '<input class="form-control form-control-sm" type="date" name="deadline" value="' . date('Y-m-d', strtotime('+14 days')) . '"></label></div>', t('Generate letters')), 'reminders');
    echo $card('receipt', t('Receipts, invoices & statements'), t('Open a payment, invoice or student in Finance to print it.'), '<a class="btn btn-sm btn-light" href="' . e(url('sms/finance', ['a' => 'payments'])) . '">' . e(t('Open Finance')) . '</a>', 'receipt');
    echo '</div>';
}

if (can('attendance.reports')) {
    echo '<h2 class="h6 text-muted text-uppercase mb-2">' . e(t('Attendance')) . '</h2><div class="row g-3 mb-4">';
    echo $card('calendar3', t('Attendance register'), t('Monthly class register (P / A / L / E per day).'), $form('register', $selC('class', false) . '<input class="form-control form-control-sm" type="month" name="month" value="' . date('Y-m') . '">', t('Generate')), 'attendance_register');
    echo $card('person-x', t('Absence report'), t('Absences, lateness and attendance rate per student for a term.'), $form('absences', '<select class="form-select form-select-sm" name="term">' . sel($terms, current_term()['id'] ?? '', false) . '</select>' . $selC() . '<label class="small">' . e(t('Flag students with at least … absences')) . '<input class="form-control form-control-sm" type="number" name="flag" value="3" min="1"></label>', t('Generate')), 'absence_report');
    echo '</div>';
}

if (can('results.approve')) {
    echo '<h2 class="h6 text-muted text-uppercase mb-2">' . e(t('Exams & results')) . '</h2><div class="row g-3 mb-4">';
    echo $card('files', t('All mark sheets'), t('Every subject of every class for a sequence — filled or blank.'), '<form action="index.php" target="_blank" class="d-flex flex-column gap-2"><input type="hidden" name="r" value="sms/marks"><input type="hidden" name="a" value="print_all"><select class="form-select form-select-sm" name="exam">' . sel($exams, '', false) . '</select>' . $selC() . '<div class="d-flex gap-2"><button class="btn btn-sm btn-primary"><i class="bi bi-printer"></i> ' . e(t('Filled')) . '</button><button class="btn btn-sm btn-outline-primary" name="blank" value="1">' . e(t('Blank')) . '</button></div></form>', 'marksheet');
    echo $card('calendar-week', t('Exam timetable'), t('Generated from the subjects of the selected classes (heaviest coefficients first).'), $form('exam_timetable', '<select class="form-select form-select-sm" name="exam">' . sel($exams, '', false) . '</select>' . $selClasses . '<div class="d-flex gap-2"><label class="small flex-fill">' . e(t('First day')) . '<input class="form-control form-control-sm" type="date" name="start" value="' . date('Y-m-d', strtotime('next monday')) . '"></label><label class="small">' . e(t('Starts')) . '<input class="form-control form-control-sm" type="time" name="first" value="08:00"></label></div><div class="d-flex gap-2"><label class="small flex-fill">' . e(t('Papers/day')) . '<input class="form-control form-control-sm" type="number" name="per_day" value="2" min="1" max="4"></label><label class="small flex-fill">' . e(t('Minutes')) . '<input class="form-control form-control-sm" type="number" name="duration" value="120" min="30" max="240"></label><label class="small flex-fill">' . e(t('Gap')) . '<input class="form-control form-control-sm" type="number" name="gap" value="30" min="0" max="120"></label></div>', t('Generate')), 'exam_timetable');
    echo $card('grid-3x3-gap', t('Seating lists'), t('Candidates numbered and spread across rooms; classes are mixed so neighbours differ.'), $form('seating', '<select class="form-select form-select-sm" name="exam">' . sel($exams, '', false) . '</select>' . $selClasses . '<div class="d-flex gap-2 align-items-end"><label class="small flex-fill">' . e(t('Candidates per room')) . '<input class="form-control form-control-sm" type="number" name="per_room" value="40" min="5" max="200"></label><label class="small"><input type="checkbox" name="mix" value="1" checked> ' . e(t('Mix classes')) . '</label></div>', t('Generate')), 'seating_list');
    echo $card('trophy', t('Honour roll'), t('Congratulations, Encouragement and Honour roll per class.'), $form('honour', '<select class="form-select form-select-sm" name="term">' . sel($terms, current_term()['id'] ?? '', false) . '</select>' . $selC() . '<label class="small">' . e(t('Minimum average')) . '<input class="form-control form-control-sm" type="number" step="0.5" name="min" value="12"></label>', t('Generate')), 'honour_roll');
    echo $card('award', t('Merit certificates'), t('A landscape certificate for each student on the honour roll.'), $form('merit', '<select class="form-select form-select-sm" name="term">' . sel($terms, current_term()['id'] ?? '', false) . '</select>' . $selC() . '<label class="small">' . e(t('Minimum average')) . '<input class="form-control form-control-sm" type="number" step="0.5" name="min" value="14"></label>', t('Generate')), 'merit_certificates');
    echo $card('people', t('Class council minutes'), t('Pre-filled procès-verbal: results, subjects, best students, decisions, attendance.'), $form('council', '<select class="form-select form-select-sm" name="term">' . sel($terms, current_term()['id'] ?? '', false) . '</select>' . $selC('class', false), t('Generate')), 'council_minutes');
    echo $card('journal-richtext', t('Report cards, summaries & Mock GCE'), t('Report cards per class, class result summary, Mock GCE slips and summary, transcripts.'), '<a class="btn btn-sm btn-light" href="' . e(url('sms/results', ['a' => 'cards'])) . '">' . e(t('Open report cards')) . '</a>', 'report_card');
    echo '</div>';
}
if (can('staff.view') || can('timetable.manage')) {
    echo '<h2 class="h6 text-muted text-uppercase mb-2">' . e(t('Staff & timetable')) . '</h2><div class="row g-3 mb-4">';
    if (can('staff.view')) {
        echo $card('person-lines-fill', t('Staff list'), t('All staff with roles, contacts and subjects.'), '<a class="btn btn-sm btn-primary" target="_blank" href="' . e(url('sms/staff', ['a' => 'print_list', 'role' => 'staff'])) . '"><i class="bi bi-printer"></i> ' . e(t('Staff list')) . '</a> <a class="btn btn-sm btn-outline-primary" target="_blank" href="' . e(url('sms/staff', ['a' => 'print_list', 'role' => 'teacher'])) . '">' . e(t('Teachers only')) . '</a>', 'staff_list');
        echo $card('person-vcard', t('Staff ID cards'), t('Professional cards for every staff member.'), '<a class="btn btn-sm btn-primary" target="_blank" href="' . e(url('sms/staff', ['a' => 'id_cards', 'role' => 'staff'])) . '"><i class="bi bi-printer"></i> ' . e(t('Generate')) . '</a>', 'id_card');
    }
    if (can('timetable.manage')) echo $card('calendar3-week', t('Timetables'), t('Class, personal (teacher) and room timetables of the published version.'), '<div class="d-flex flex-wrap gap-2"><a class="btn btn-sm btn-primary" target="_blank" href="' . e(url('sms/timetable', ['a' => 'pdf', 'mode' => 'class', 'all' => 1])) . '">' . e(t('Classes')) . '</a><a class="btn btn-sm btn-outline-primary" target="_blank" href="' . e(url('sms/timetable', ['a' => 'pdf', 'mode' => 'teacher', 'all' => 1])) . '">' . e(t('Teachers')) . '</a><a class="btn btn-sm btn-outline-primary" target="_blank" href="' . e(url('sms/timetable', ['a' => 'pdf', 'mode' => 'room', 'all' => 1])) . '">' . e(t('Rooms')) . '</a></div>', 'timetable');
    echo '</div>';
}
sms_layout_end();
