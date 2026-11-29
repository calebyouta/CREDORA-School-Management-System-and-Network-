<?php
/** Conduct & discipline: incidents (teachers for their classes, admins for all), parent alerts, conduct grade per term. */
$u = require_sms();
$a = action();
$sid = sid();
$r = role();
if (!in_array($r, ['admin', 'owner', 'teacher', 'parent'], true)) abort(403);
$term = current_term();
$from = (string) get('from', $term['start_date'] ?? date('Y-01-01'));
$to = (string) get('to', date('Y-m-d'));
if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $from)) $from = date('Y-01-01');
if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $to)) $to = date('Y-m-d');

/** Students the current user may see in this module. */
function conduct_scope(): array
{
    return match (role()) {
        'admin', 'owner' => array_map('intval', array_column(all("SELECT id FROM students WHERE school_id=? AND status='active'", [sid()]), 'id')),
        'teacher' => ($c = teacher_class_ids()) ? array_map('intval', array_column(all("SELECT id FROM students WHERE school_id=? AND status='active' AND class_id IN (" . in_list($c) . ')', array_merge([sid()], $c)), 'id')) : [],
        'parent' => parent_child_ids(),
        default => [],
    };
}

if (is_post()) {
    csrf_check();
    if (!in_array($r, ['admin', 'teacher'], true)) abort(403);
    if ($a === 'save') {
        $st = guard_student(int_in('student'));
        $cat = array_key_exists((string)post('category'), CONDUCT_CATEGORIES) ? post('category') : 'other';
        $sev = in_array(post('severity'), ['minor', 'moderate', 'serious'], true) ? post('severity') : CONDUCT_CATEGORIES[$cat][1];
        $date = preg_match('/^\d{4}-\d{2}-\d{2}$/', (string)post('date')) && post('date') <= date('Y-m-d') ? post('date') : date('Y-m-d');
        $points = max(0, min(20, post('points') === '' || post('points') === null ? CONDUCT_POINTS[$sev] : int_in('points')));
        $notify = (bool) post('notify');
        $id = insert('conduct_incidents', ['school_id' => $sid, 'student_id' => $st['id'], 'date' => $date, 'category' => $cat, 'severity' => $sev, 'points' => $points,
            'description' => mb_substr(trim((string)post('description')), 0, 2000), 'action_taken' => mb_substr(trim((string)post('action_taken')), 0, 255), 'reported_by' => uid(), 'parent_notified' => $notify ? 1 : 0]);
        audit('conduct.create', 'conduct_incident', $id, 'success', ['student' => $st['id'], 'severity' => $sev]);
        if ($notify) {
            $body = t(':n — :c on :d.', ['n' => $st['first_name'], 'c' => t(CONDUCT_CATEGORIES[$cat][0]), 'd' => fdate($date)]) . (post('action_taken') ? ' ' . t('Action') . ': ' . mb_substr((string)post('action_taken'), 0, 120) : '');
            notify_guardians((int)$st['id'], $sev === 'minor' ? t('Conduct note') : t('Conduct incident'), $body, url('sms/conduct', ['student' => $st['id']]), $sev === 'minor' ? [] : ['sms']);
        }
        flash('success', t('Incident recorded.') . ($notify ? ' ' . t('Parents were notified.') : ''));
        redirect(url('sms/conduct', ['student' => $st['id']]));
    }
    if ($a === 'delete') {
        $i = tfind('conduct_incidents', int_in('id'));
        if ($r !== 'admin' && (int)$i['reported_by'] !== uid()) abort(403);
        q('DELETE FROM conduct_incidents WHERE id=? AND school_id=?', [$i['id'], $sid]);
        audit('conduct.delete', 'conduct_incident', $i['id']);
        back();
    }
}

$scope = conduct_scope();
$studentId = int_in('student');
if ($studentId && !in_array($studentId, $scope, true)) abort(403);
$classF = int_in('class');
$where = 'ci.school_id=? AND ci.date BETWEEN ? AND ?';
$args = [$sid, $from, $to];
if ($studentId) { $where .= ' AND ci.student_id=?'; $args[] = $studentId; }
elseif ($classF) { $where .= ' AND st.class_id=?'; $args[] = $classF; }
$where .= ' AND ci.student_id IN (' . in_list($scope ?: [0]) . ')';
$args = array_merge($args, $scope ?: [0]);
$rows = all("SELECT ci.*, st.first_name, st.last_name, c.name cname, u.name reporter FROM conduct_incidents ci JOIN students st ON st.id=ci.student_id LEFT JOIN classes c ON c.id=st.class_id LEFT JOIN users u ON u.id=ci.reported_by WHERE $where ORDER BY ci.date DESC, ci.id DESC LIMIT 300", $args);
$top = $studentId ? [] : all("SELECT st.id, st.first_name, st.last_name, c.name cname, SUM(ci.points) pts, COUNT(*) n FROM conduct_incidents ci JOIN students st ON st.id=ci.student_id LEFT JOIN classes c ON c.id=st.class_id WHERE $where GROUP BY st.id ORDER BY pts DESC LIMIT 10", $args);

sms_layout_start($r === 'parent' ? t('Conduct') : t('Conduct & discipline'), t(':f to :t', ['f' => fdate($from), 't' => fdate($to)]));
if ($studentId) {
    $st = guard_student($studentId);
    $sum = conduct_summary($studentId, $from, $to);
    echo '<div class="card shadow-sm mb-3"><div class="card-body d-flex flex-wrap gap-3 align-items-center">' . avatar($st['photo'] ? $st['photo'] : null, $st['first_name'] . ' ' . $st['last_name'], 48) . '<div class="flex-grow-1"><h2 class="h5 mb-0">' . e($st['first_name'] . ' ' . $st['last_name']) . '</h2><div class="small text-muted">' . e(t('Conduct this period')) . ': <strong>' . e(t($sum['grade'])) . '</strong> · ' . (int)$sum['points'] . ' ' . e(t('points')) . ' · ' . (int)$sum['count'] . ' ' . e(t('incident(s)')) . '</div></div>'
        . ($r !== 'parent' ? '<a class="btn btn-sm btn-light" href="' . e(url('sms/conduct')) . '">' . e(t('All students')) . '</a>' : '') . '</div></div>';
}
echo '<div class="row g-3"><div class="col-lg-' . (in_array($r, ['admin', 'teacher'], true) ? '8' : '12') . '">';
echo '<form class="d-flex flex-wrap gap-2 mb-3" action="index.php"><input type="hidden" name="r" value="sms/conduct">' . ($studentId ? '<input type="hidden" name="student" value="' . $studentId . '">' : ($r !== 'parent' ? '<select class="form-select form-select-sm w-auto" name="class">' . sel($r === 'teacher' ? array_intersect_key(classes_list(), array_flip(teacher_class_ids())) : classes_list(), $classF, true, t('All classes')) . '</select>' : ''))
    . '<input class="form-control form-control-sm w-auto" type="date" name="from" value="' . e($from) . '"><input class="form-control form-control-sm w-auto" type="date" name="to" value="' . e($to) . '"><button class="btn btn-sm btn-outline-primary">' . e(t('Filter')) . '</button></form>';
if ($top) {
    echo '<div class="card shadow-sm mb-3"><div class="card-body"><h2 class="h6">' . e(t('Students with the most conduct points')) . '</h2><div class="d-flex flex-wrap gap-2">';
    foreach ($top as $t) echo '<a class="chip text-decoration-none" href="' . e(url('sms/conduct', ['student' => $t['id'], 'from' => $from, 'to' => $to])) . '">' . e($t['last_name'] . ' ' . $t['first_name']) . ' · ' . e($t['cname']) . ' · <strong>' . (int)$t['pts'] . '</strong></a>';
    echo '</div></div></div>';
}
echo '<div class="card shadow-sm"><div class="table-responsive"><table class="table table-sm align-middle mb-0"><thead><tr><th>' . e(t('Date')) . '</th>' . ($studentId ? '' : '<th>' . e(t('Student')) . '</th>') . '<th>' . e(t('Incident')) . '</th><th>' . e(t('Points')) . '</th><th>' . e(t('Action taken')) . '</th><th></th></tr></thead><tbody>';
foreach ($rows as $i) {
    $sevCls = ['minor' => 'secondary', 'moderate' => 'warning', 'serious' => 'danger'][$i['severity']];
    echo '<tr><td class="small text-nowrap">' . e(fdate($i['date'])) . '</td>' . ($studentId ? '' : '<td><a href="' . e(url('sms/conduct', ['student' => $i['student_id'], 'from' => $from, 'to' => $to])) . '">' . e($i['last_name'] . ' ' . $i['first_name']) . '</a><div class="x-small text-muted">' . e($i['cname']) . '</div></td>')
        . '<td><span class="badge text-bg-' . $sevCls . '">' . e(t(ucfirst($i['severity']))) . '</span> ' . e(t(CONDUCT_CATEGORIES[$i['category']][0] ?? $i['category'])) . ($i['description'] ? '<div class="small text-muted">' . e($i['description']) . '</div>' : '') . ($r !== 'parent' ? '<div class="x-small text-muted">' . e(t('By :n', ['n' => $i['reporter']])) . ($i['parent_notified'] ? ' · ' . e(t('parents notified')) : '') . '</div>' : '') . '</td>'
        . '<td>' . (int)$i['points'] . '</td><td class="small">' . e($i['action_taken'] ?: '—') . '</td><td class="text-end">' . (($r === 'admin' || ($r === 'teacher' && (int)$i['reported_by'] === uid())) ? post_button(url('sms/conduct', ['a' => 'delete']), '<i class="bi bi-trash"></i>', 'btn-sm btn-light text-danger', t('Delete this incident?'), ['id' => $i['id']]) : '') . '</td></tr>';
}
if (!$rows) echo '<tr><td colspan="6">' . empty_state(t('No incidents recorded for this period.'), 'emoji-smile') . '</td></tr>';
echo '</tbody></table></div></div></div>';

if (in_array($r, ['admin', 'teacher'], true)) {
    $students = $scope ? all('SELECT st.id, st.first_name, st.last_name, c.name cname FROM students st LEFT JOIN classes c ON c.id=st.class_id WHERE st.id IN (' . in_list($scope) . ') ORDER BY c.name, st.last_name, st.first_name', $scope) : [];
    $opts = '';
    $grp = null;
    foreach ($students as $s2) {
        if ($s2['cname'] !== $grp) { $opts .= ($grp !== null ? '</optgroup>' : '') . '<optgroup label="' . e($s2['cname'] ?: '—') . '">'; $grp = $s2['cname']; }
        $opts .= '<option value="' . (int)$s2['id'] . '"' . ($studentId === (int)$s2['id'] ? ' selected' : '') . '>' . e($s2['last_name'] . ' ' . $s2['first_name']) . '</option>';
    }
    if ($grp !== null) $opts .= '</optgroup>';
    $cats = '';
    foreach (CONDUCT_CATEGORIES as $k => [$label, $sev]) $cats .= '<option value="' . $k . '" data-sev="' . $sev . '">' . e(t($label)) . '</option>';
    echo '<div class="col-lg-4"><form method="post" action="' . e(url('sms/conduct', ['a' => 'save'])) . '" class="card shadow-sm" id="ci-form"><div class="card-body">' . csrf_field() . '<h2 class="h6">' . e(t('Record an incident')) . '</h2>'
        . '<label class="form-label small">' . e(t('Student')) . '</label><select class="form-select mb-2" name="student" required><option value="">' . e(t('Choose…')) . '</option>' . $opts . '</select>'
        . '<div class="row g-2 mb-2"><div class="col-7"><label class="form-label small">' . e(t('Category')) . '</label><select class="form-select" name="category" id="ci-cat">' . $cats . '</select></div><div class="col-5"><label class="form-label small">' . e(t('Date')) . '</label><input class="form-control" type="date" name="date" value="' . date('Y-m-d') . '" max="' . date('Y-m-d') . '"></div></div>'
        . '<div class="row g-2 mb-2"><div class="col-7"><label class="form-label small">' . e(t('Severity')) . '</label><select class="form-select" name="severity" id="ci-sev">' . sel(['minor' => t('Minor'), 'moderate' => t('Moderate'), 'serious' => t('Serious')], 'minor', false) . '</select></div><div class="col-5"><label class="form-label small">' . e(t('Points')) . '</label><input class="form-control" type="number" min="0" max="20" name="points" id="ci-pts" value="1"></div></div>'
        . '<label class="form-label small">' . e(t('What happened')) . '</label><textarea class="form-control mb-2" name="description" rows="2" maxlength="2000"></textarea>'
        . '<label class="form-label small">' . e(t('Action taken')) . '</label><input class="form-control mb-2" name="action_taken" maxlength="255" placeholder="' . e(t('e.g. Warning, detention, parents called')) . '">'
        . '<div class="form-check mb-3"><input class="form-check-input" type="checkbox" name="notify" value="1" id="ci-nt" checked><label class="form-check-label small" for="ci-nt">' . e(t('Notify parents (moderate and serious incidents also by SMS/WhatsApp)')) . '</label></div>'
        . '<button class="btn btn-primary w-100">' . e(t('Record')) . '</button></div></form></div>';
    echo '<script>(function(){var c=document.getElementById("ci-cat"),s=document.getElementById("ci-sev"),p=document.getElementById("ci-pts"),pts={minor:1,moderate:3,serious:5};function sync(){s.value=c.selectedOptions[0].dataset.sev;p.value=pts[s.value];}c.addEventListener("change",sync);s.addEventListener("change",function(){p.value=pts[s.value];});sync();})();</script>';
}
echo '</div>';
sms_layout_end();
