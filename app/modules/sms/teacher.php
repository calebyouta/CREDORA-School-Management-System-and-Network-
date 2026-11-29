<?php
/** Teacher workspace: classes, rosters, leave requests (SMS-FR-050); leave approval for admins. */
require_sms();
$a = action();
$sid = sid();

if (is_post()) {
    csrf_check();
    if ($a === 'leave_request') {
        require_perm('leave.request');
        $from = (string)post('start_date'); $to = (string)post('end_date');
        if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $from) || !preg_match('/^\d{4}-\d{2}-\d{2}$/', $to) || $to < $from || !post('reason')) { flash('error', t('Enter valid dates and a reason.')); back(); }
        $id = insert('leave_requests', ['school_id' => $sid, 'user_id' => uid(), 'start_date' => $from, 'end_date' => $to, 'reason' => mb_substr((string)post('reason'), 0, 255)]);
        audit('leave.requested', 'leave_request', $id);
        $admins = array_column(all("SELECT u.id FROM users u JOIN user_roles r ON r.user_id=u.id AND r.role='admin' WHERE u.school_id=?", [$sid]), 'id');
        notify_many('sms', $admins, t('Leave request'), sms_user()['name'] . ': ' . fdate($from) . ' → ' . fdate($to), url('sms/teacher', ['a' => 'leave']));
        flash('success', t('Leave request sent.'));
        back();
    }
    if ($a === 'leave_decide') {
        require_perm('leave.approve');
        $l = tfind('leave_requests', int_in('id'));
        $to = post('decision') === 'approved' ? 'approved' : 'rejected';
        update('leave_requests', ['status' => $to, 'reviewed_by' => uid()], 'id=?', [$l['id']]);
        audit('leave.' . $to, 'leave_request', $l['id']);
        notify('sms', (int)$l['user_id'], t('Leave request :s', ['s' => t($to)]), fdate($l['start_date']) . ' → ' . fdate($l['end_date']), url('sms/teacher', ['a' => 'leave']), ['email']);
        if ($to === 'approved') flash('info', t('Approved. Use Timetable → Substitutes to cover the lessons.'));
        back();
    }
}

if ($a === 'leave') {
    sms_layout_start(t('Leave Requests'));
    if (can('leave.approve')) {
        $rows = all('SELECT l.*, u.name FROM leave_requests l JOIN users u ON u.id=l.user_id WHERE l.school_id=? ORDER BY l.status="pending" DESC, l.created_at DESC LIMIT 100', [$sid]);
        echo '<div class="card shadow-sm"><div class="list-group list-group-flush">';
        foreach ($rows as $l) echo '<div class="list-group-item d-flex flex-wrap justify-content-between gap-2"><span><strong>' . e($l['name']) . '</strong> · ' . e(fdate($l['start_date'])) . ' → ' . e(fdate($l['end_date'])) . '<div class="small">' . e($l['reason']) . '</div></span><span>' . badge($l['status']) . ($l['status'] === 'pending' ? ' <form method="post" action="' . e(url('sms/teacher', ['a' => 'leave_decide'])) . '" class="d-inline">' . csrf_field() . '<input type="hidden" name="id" value="' . (int)$l['id'] . '"><button class="btn btn-sm btn-success" name="decision" value="approved">' . e(t('Approve')) . '</button> <button class="btn btn-sm btn-outline-danger" name="decision" value="rejected">' . e(t('Reject')) . '</button></form>' : '') . '</span></div>';
        if (!$rows) echo empty_state(t('No leave requests.'));
        echo '</div></div>';
    } else {
        require_perm('leave.request');
        $rows = all('SELECT * FROM leave_requests WHERE user_id=? ORDER BY created_at DESC', [uid()]);
        echo '<div class="row g-3"><div class="col-lg-5"><form method="post" action="' . e(url('sms/teacher', ['a' => 'leave_request'])) . '" class="card shadow-sm"><div class="card-body">' . csrf_field() . '<h2 class="h6">' . e(t('Request leave')) . '</h2><div class="d-flex gap-2 mb-2"><input class="form-control" type="date" name="start_date" required aria-label="' . e(t('From')) . '"><input class="form-control" type="date" name="end_date" required aria-label="' . e(t('To')) . '"></div><input class="form-control mb-2" name="reason" placeholder="' . e(t('Reason')) . '" required><button class="btn btn-primary w-100">' . e(t('Send request')) . '</button></div></form></div><div class="col-lg-7"><div class="card shadow-sm"><div class="list-group list-group-flush">';
        foreach ($rows as $l) echo '<div class="list-group-item d-flex justify-content-between"><span>' . e(fdate($l['start_date'])) . ' → ' . e(fdate($l['end_date'])) . ' · ' . e($l['reason']) . '</span>' . badge($l['status']) . '</div>';
        if (!$rows) echo empty_state(t('No requests yet.'));
        echo '</div></div></div></div>';
    }
    sms_layout_end();
    exit;
}

require_sms(['teacher']);
if ($a === 'class') {
    $cid = int_in('class');
    if (!teacher_has($cid)) { audit('security.class_denied', 'class', $cid, 'denied'); abort(403, t('This class is not assigned to you.')); }
    $cls = tfind('classes', $cid);
    $students = all("SELECT * FROM students WHERE school_id=? AND class_id=? AND status='active' ORDER BY last_name, first_name", [$sid, $cid]);
    $mySubjects = array_filter(teacher_assignments(), fn($x) => (int)$x['class_id'] === $cid);
    sms_layout_start($cls['name'], count($students) . ' ' . t('students'));
    echo '<div class="d-flex flex-wrap gap-2 mb-3"><a class="btn btn-sm btn-primary" href="' . e(url('sms/attendance', ['a' => 'take', 'class' => $cid])) . '"><i class="bi bi-check2-square"></i> ' . e(t('Take attendance')) . '</a>';
    foreach ($mySubjects as $s) echo '<a class="btn btn-sm btn-light" href="' . e(url('sms/lessons', ['a' => 'form', 'class' => $cid, 'subject' => $s['subject_id']])) . '"><i class="bi bi-journal-plus"></i> ' . e($s['subject_name']) . '</a>';
    echo '<a class="btn btn-sm btn-light" href="' . e(url('sms/attendance', ['a' => 'report', 'class' => $cid])) . '">' . e(t('Attendance report')) . '</a></div>';
    echo '<div class="card shadow-sm"><div class="list-group list-group-flush">';
    foreach ($students as $s) echo '<div class="list-group-item d-flex align-items-center gap-2">' . avatar($s['photo'], $s['first_name'] . ' ' . $s['last_name'], 32) . '<span class="me-auto">' . e($s['last_name'] . ' ' . $s['first_name']) . ' <span class="small text-muted">' . e($s['admission_no']) . '</span></span><a class="btn btn-sm btn-light" href="' . e(url('sms/messages', ['a' => 'new', 'student' => $s['id']])) . '" title="' . e(t('Message parents')) . '"><i class="bi bi-chat-dots"></i></a></div>';
    echo '</div></div>';
    sms_layout_end();
    exit;
}

$assign = teacher_assignments();
sms_layout_start(t('My Classes'));
echo '<div class="row g-3">';
$byClass = [];
foreach ($assign as $x) $byClass[$x['class_id']][] = $x;
foreach ($byClass as $cid => $rows) {
    $n = (int) val("SELECT COUNT(*) FROM students WHERE class_id=? AND status='active'", [$cid]);
    echo '<div class="col-md-6 col-xl-4"><div class="card shadow-sm h-100"><div class="card-body"><h2 class="h5"><a href="' . e(url('sms/teacher', ['a' => 'class', 'class' => $cid])) . '">' . e($rows[0]['class_name']) . '</a></h2><div class="small text-muted mb-2">' . $n . ' ' . e(t('students')) . '</div>';
    foreach ($rows as $r) echo '<span class="chip">' . e($r['subject_name']) . '</span>';
    echo '</div></div></div>';
}
if (!$byClass) echo '<div class="col-12">' . empty_state(t('You have no class assignments yet.'), 'easel') . '</div>';
echo '</div>';
if (school_has('payroll')) echo '<a class="btn btn-sm btn-light mt-3" href="' . e(url('sms/payroll', ['a' => 'mine'])) . '"><i class="bi bi-file-earmark-text"></i> ' . e(t('My payslips')) . '</a>';
sms_layout_end();
