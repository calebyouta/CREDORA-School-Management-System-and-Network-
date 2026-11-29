<?php
/** Early warning: students whose attendance, marks or conduct are slipping — so the school acts before the end of term. */
$u = require_sms();
$r = role();
if (!in_array($r, ['admin', 'owner', 'teacher'], true)) abort(403);
$a = action();
$classIds = $r === 'teacher' ? teacher_class_ids() : null;

if (is_post() && $a === 'alert') {
    csrf_check();
    $st = guard_student(int_in('student'));
    if ($classIds !== null && !in_array((int)$st['class_id'], $classIds, true)) abort(403);
    $msg = mb_substr(trim((string)post('message')), 0, 500) ?: t('We would like to discuss :n’s progress with you. Please book a meeting or contact the school.', ['n' => $st['first_name']]);
    notify_guardians((int)$st['id'], t('Message from the school about :n', ['n' => $st['first_name']]), $msg, url('sms/meetings'), ['sms']);
    audit('risk.parent_alert', 'student', $st['id']);
    flash('success', t('Parents of :n were notified.', ['n' => $st['first_name'] . ' ' . $st['last_name']]));
    back();
}

$rows = risk_scan($classIds, $r !== 'teacher');
$classF = int_in('class');
$level = in_array(get('level'), ['high', 'medium', 'low'], true) ? get('level') : '';
$all = $rows;
if ($classF) $rows = array_values(array_filter($rows, fn($x) => (int)$x['class_id'] === $classF));
if ($level) $rows = array_values(array_filter($rows, fn($x) => $x['level'] === $level));
$count = fn($l) => count(array_filter($all, fn($x) => $x['level'] === $l));
$classes = $classIds === null ? classes_list() : array_intersect_key(classes_list(), array_flip($classIds));

sms_layout_start(t('Early warning'), t('Students who may need support — attendance, marks and conduct over the last weeks'));
echo '<div class="row g-3 mb-3">' . stat_tile(t('High risk'), $count('high'), 'exclamation-octagon', 'danger') . stat_tile(t('Medium risk'), $count('medium'), 'exclamation-triangle', 'warning') . stat_tile(t('Watch'), $count('low'), 'eye', 'info') . stat_tile(t('Students checked'), (int) val("SELECT COUNT(*) FROM students WHERE school_id=? AND status='active'" . ($classIds !== null ? ' AND class_id IN (' . in_list($classIds ?: [0]) . ')' : ''), array_merge([sid()], $classIds ?? [])), 'people', 'primary') . '</div>';
echo '<form class="d-flex flex-wrap gap-2 mb-3" action="index.php"><input type="hidden" name="r" value="sms/risk"><select class="form-select form-select-sm w-auto" name="class" onchange="this.form.submit()">' . sel($classes, $classF, true, t('All classes')) . '</select><select class="form-select form-select-sm w-auto" name="level" onchange="this.form.submit()">' . sel(['high' => t('High risk'), 'medium' => t('Medium risk'), 'low' => t('Watch')], $level, true, t('All levels')) . '</select></form>';
echo '<div class="card shadow-sm"><div class="table-responsive"><table class="table align-middle mb-0"><thead><tr><th>' . e(t('Student')) . '</th><th>' . e(t('Risk')) . '</th><th>' . e(t('Attendance (30 days)')) . '</th><th>' . e(t('Average')) . '</th><th>' . e(t('Why')) . '</th><th class="text-end">' . e(t('Act')) . '</th></tr></thead><tbody>';
foreach ($rows as $x) {
    $lv = ['high' => ['danger', t('High')], 'medium' => ['warning', t('Medium')], 'low' => ['info', t('Watch')]][$x['level']];
    $trend = $x['avg'] !== null && $x['prev'] !== null ? ($x['avg'] < $x['prev'] - 0.25 ? ' <i class="bi bi-arrow-down-right text-danger" title="' . e(t('Previous')) . ': ' . e(fmark($x['prev'])) . '"></i>' : ($x['avg'] > $x['prev'] + 0.25 ? ' <i class="bi bi-arrow-up-right text-success"></i>' : '')) : '';
    echo '<tr><td><div class="d-flex align-items-center gap-2">' . avatar($x['photo'] ?: null, $x['first_name'] . ' ' . $x['last_name'], 34) . '<div><a class="fw-semibold" href="' . e(url('sms/students', ['a' => 'view', 'id' => $x['id']])) . '">' . e($x['last_name'] . ' ' . $x['first_name']) . '</a><div class="x-small text-muted">' . e($x['cname']) . '</div></div></div></td>'
        . '<td><span class="badge text-bg-' . $lv[0] . '">' . e($lv[1]) . '</span></td><td>' . ($x['attendance'] !== null ? '<div class="progress" style="height:6px;width:80px" role="progressbar" aria-valuenow="' . (int)$x['attendance'] . '" aria-valuemin="0" aria-valuemax="100"><div class="progress-bar ' . ($x['attendance'] < 85 ? 'bg-danger' : 'bg-success') . '" style="width:' . (int)$x['attendance'] . '%"></div></div><span class="small">' . (int)$x['attendance'] . '%</span>' : '<span class="text-muted">—</span>') . '</td>'
        . '<td>' . ($x['avg'] !== null ? '<strong>' . e(fmark($x['avg'])) . '</strong>' . $trend : '<span class="text-muted">—</span>') . '</td><td>' . implode(' ', array_map(fn($w) => '<span class="chip">' . e($w) . '</span>', $x['reasons'])) . '</td>'
        . '<td class="text-end text-nowrap"><button class="btn btn-sm btn-outline-primary" data-bs-toggle="collapse" data-bs-target="#ra' . (int)$x['id'] . '"><i class="bi bi-chat-dots"></i> ' . e(t('Alert parents')) . '</button> <a class="btn btn-sm btn-light" href="' . e(url('sms/conduct', ['student' => $x['id']])) . '" title="' . e(t('Conduct')) . '"><i class="bi bi-flag"></i></a></td></tr>'
        . '<tr class="collapse" id="ra' . (int)$x['id'] . '"><td colspan="6"><form method="post" action="' . e(url('sms/risk', ['a' => 'alert'])) . '" class="d-flex flex-wrap gap-2">' . csrf_field() . '<input type="hidden" name="student" value="' . (int)$x['id'] . '"><textarea class="form-control" name="message" rows="2" maxlength="500">' . e(t('We would like to discuss :n’s progress with you. Please book a meeting or contact the school.', ['n' => $x['first_name']])) . '</textarea><button class="btn btn-primary">' . e(t('Send to parents')) . '</button></form></td></tr>';
}
if (!$rows) echo '<tr><td colspan="6">' . empty_state(t('No student currently shows warning signs. 🎉'), 'emoji-smile') . '</td></tr>';
echo '</tbody></table></div></div><p class="small text-muted mt-2">' . e(t('Signals: attendance under 85% in the last 30 days, average under the pass mark in the latest exam, a drop of 2 points or more since the previous exam, 4+ conduct points in 30 days' . ($r !== 'teacher' ? ', overdue fees' : '') . '.')) . '</p>';
sms_layout_end();
