<?php
/** Assignments: create, track submissions, grade, feedback (SMS-FR-052..055). */
require_sms();
$a = action();
$sid = sid();
if (!can('assignments.manage') && !in_array(role(), ['admin', 'owner'], true)) abort(403);

function guard_assignment(int $id): array
{
    $as = tfind('assignments', $id);
    if (role() === 'teacher' && ((int)$as['teacher_id'] !== uid() && !teacher_has((int)$as['class_id'], (int)$as['subject_id']))) { audit('security.assignment_denied', 'assignment', $id, 'denied'); abort(403); }
    return $as;
}

if (is_post()) {
    csrf_check();
    if (!can('assignments.manage')) abort(403);
    if ($a === 'save') {
        $cls = int_in('class_id');
        $sub = int_in('subject_id');
        if (!teacher_has($cls, $sub)) { audit('security.assignment_denied', 'class', $cls, 'denied'); flash('error', t('Choose one of your assigned classes and subjects.')); back(); }
        $due = str_replace('T', ' ', (string)post('due_at'));
        if (!strtotime($due)) { flash('error', t('Enter a valid deadline.')); back(); }
        $d = ['class_id' => $cls, 'subject_id' => $sub, 'title' => mb_substr((string)post('title'), 0, 200), 'instructions' => post('instructions'), 'due_at' => date('Y-m-d H:i:s', strtotime($due)), 'max_score' => max(1, (float)post('max_score', 20)), 'allow_late' => post('allow_late') ? 1 : 0, 'visible_to_parents' => post('visible_to_parents') ? 1 : 0];
        try { if ($up = handle_upload('file', 'assignments')) $d['file_path'] = $up['path']; } catch (RuntimeException $e) { flash('error', $e->getMessage()); back(); }
        $id = int_in('id');
        if ($id) { guard_assignment($id); update('assignments', $d, 'id=?', [$id]); }
        else {
            $id = insert('assignments', $d + ['school_id' => $sid, 'teacher_id' => uid()]);
            foreach (all("SELECT id FROM students WHERE school_id=? AND class_id=? AND status='active'", [$sid, $cls]) as $st) insert('submissions', ['school_id' => $sid, 'assignment_id' => $id, 'student_id' => $st['id']]);
            if ($d['visible_to_parents']) {
                $parents = array_column(all("SELECT DISTINCT g.user_id FROM student_guardians g JOIN students s ON s.id=g.student_id WHERE s.class_id=? AND g.verified=1", [$cls]), 'user_id');
                notify_many('sms', $parents, t('New assignment'), $d['title'] . ' — ' . t('due') . ' ' . fdate($d['due_at'], true), url('sms/parent', ['a' => 'assignments']));
            }
        }
        audit('assignments.save', 'assignment', $id);
        flash('success', t('Assignment saved.'));
        redirect(url('sms/assignments', ['a' => 'view', 'id' => $id]));
    }
    if ($a === 'grade') {
        $as = guard_assignment(int_in('id'));
        foreach ((array)($_POST['sub'] ?? []) as $subId => $row) {
            $s = one('SELECT * FROM submissions WHERE id=? AND assignment_id=?', [(int)$subId, $as['id']]);
            if (!$s) continue;
            $status = in_array($row['status'] ?? '', ['pending', 'submitted', 'late', 'graded', 'missing'], true) ? $row['status'] : $s['status'];
            $score = ($row['score'] ?? '') === '' ? null : max(0, min((float)$as['max_score'], (float)$row['score']));
            if ($score !== null) $status = 'graded';
            $upd = ['status' => $status, 'score' => $score, 'feedback' => mb_substr((string)($row['feedback'] ?? ''), 0, 2000)];
            if (in_array($status, ['submitted', 'late'], true) && !$s['submitted_at']) $upd['submitted_at'] = date('Y-m-d H:i:s');
            if ($status === 'submitted' && !$s['submitted_at'] && strtotime($as['due_at']) < time()) $upd['status'] = 'late';
            if ($score !== null && (string)$score !== (string)$s['score']) { $upd['graded_by'] = uid(); $upd['graded_at'] = date('Y-m-d H:i:s'); }
            if ($upd['status'] !== $s['status'] || (string)$upd['score'] !== (string)$s['score'] || $upd['feedback'] !== (string)$s['feedback']) update('submissions', $upd, 'id=?', [$s['id']]);
        }
        audit('assignments.grade', 'assignment', $as['id']);
        flash('success', t('Submissions updated.'));
        back();
    }
}

if ($a === 'form') {
    if (!can('assignments.manage')) abort(403);
    $as = int_in('id') ? guard_assignment(int_in('id')) : ['due_at' => date('Y-m-d 17:00', strtotime('+7 days')), 'max_score' => 20, 'allow_late' => 1, 'visible_to_parents' => 1];
    $assign = teacher_assignments();
    $cls = [];
    $subs = [];
    foreach ($assign as $x) { $cls[$x['class_id']] = $x['class_name']; $subs[$x['subject_id']] = $x['subject_name']; }
    sms_layout_start(empty($as['id']) ? t('New assignment') : t('Edit assignment'));
    ?>
    <form method="post" enctype="multipart/form-data" action="<?= e(url('sms/assignments', ['a' => 'save'])) ?>" class="card shadow-sm" style="max-width:820px"><div class="card-body row g-3"><?= csrf_field() ?><input type="hidden" name="id" value="<?= (int)($as['id'] ?? 0) ?>">
      <div class="col-md-6"><label class="form-label"><?= e(t('Class')) ?></label><select class="form-select" name="class_id" required><?= sel($cls, $as['class_id'] ?? '') ?></select></div>
      <div class="col-md-6"><label class="form-label"><?= e(t('Subject')) ?></label><select class="form-select" name="subject_id" required><?= sel($subs, $as['subject_id'] ?? '') ?></select></div>
      <div class="col-12"><label class="form-label"><?= e(t('Title')) ?></label><input class="form-control" name="title" required value="<?= e($as['title'] ?? '') ?>"></div>
      <div class="col-12"><label class="form-label"><?= e(t('Instructions')) ?></label><textarea class="form-control" name="instructions" rows="5"><?= e($as['instructions'] ?? '') ?></textarea></div>
      <div class="col-md-4"><label class="form-label"><?= e(t('Deadline')) ?></label><input class="form-control" type="datetime-local" name="due_at" required value="<?= e(date('Y-m-d\TH:i', strtotime($as['due_at']))) ?>"></div>
      <div class="col-md-4"><label class="form-label"><?= e(t('Maximum score')) ?></label><input class="form-control" type="number" step="0.5" name="max_score" value="<?= e($as['max_score']) ?>"></div>
      <div class="col-md-4"><label class="form-label"><?= e(t('Attachment')) ?></label><input class="form-control" type="file" name="file"></div>
      <div class="col-12"><div class="form-check form-check-inline"><input class="form-check-input" type="checkbox" name="allow_late" value="1" id="al"<?= $as['allow_late'] ? ' checked' : '' ?>><label class="form-check-label" for="al"><?= e(t('Accept late submissions')) ?></label></div>
        <div class="form-check form-check-inline"><input class="form-check-input" type="checkbox" name="visible_to_parents" value="1" id="vp"<?= $as['visible_to_parents'] ? ' checked' : '' ?>><label class="form-check-label" for="vp"><?= e(t('Visible to parents')) ?></label></div></div>
      <div class="col-12"><button class="btn btn-primary"><?= e(t('Save')) ?></button></div>
    </div></form>
    <?php
    sms_layout_end();
    exit;
}

if ($a === 'view') {
    $as = guard_assignment(int_in('id'));
    $subs = all('SELECT sb.*, s.first_name, s.last_name FROM submissions sb JOIN students s ON s.id=sb.student_id WHERE sb.assignment_id=? ORDER BY s.last_name', [$as['id']]);
    $late = strtotime($as['due_at']) < time();
    sms_layout_start($as['title'], t('Due') . ' ' . fdate($as['due_at'], true));
    echo '<div class="card shadow-sm mb-3"><div class="card-body"><div style="white-space:pre-wrap">' . e($as['instructions']) . '</div>' . ($as['file_path'] ? '<a href="' . e(file_url($as['file_path'])) . '"><i class="bi bi-paperclip"></i> ' . e(t('Attachment')) . '</a>' : '') . (role() === 'teacher' ? '<div class="mt-2"><a class="btn btn-sm btn-light" href="' . e(url('sms/assignments', ['a' => 'form', 'id' => $as['id']])) . '">' . e(t('Edit')) . '</a></div>' : '') . '</div></div>';
    $counts = array_count_values(array_column($subs, 'status'));
    echo '<div class="d-flex gap-2 mb-2 small">';
    foreach (['pending', 'submitted', 'late', 'graded', 'missing'] as $k) echo badge($k) . ' ' . (int)($counts[$k] ?? 0) . ' ';
    echo '</div>';
    $ro = role() !== 'teacher';
    echo '<form method="post" action="' . e(url('sms/assignments', ['a' => 'grade'])) . '">' . csrf_field() . '<input type="hidden" name="id" value="' . (int)$as['id'] . '"><div class="card shadow-sm"><div class="table-responsive"><table class="table align-middle mb-0"><thead><tr><th>' . e(t('Student')) . '</th><th>' . e(t('Status')) . '</th><th>' . e(t('Score')) . ' /' . e((float)$as['max_score']) . '</th><th>' . e(t('Feedback')) . '</th></tr></thead><tbody>';
    foreach ($subs as $s) {
        echo '<tr><td>' . e($s['last_name'] . ' ' . $s['first_name']) . ($s['submitted_at'] ? '<div class="x-small text-muted">' . e(fdate($s['submitted_at'], true)) . '</div>' : '') . '</td>';
        echo '<td><select class="form-select form-select-sm" name="sub[' . (int)$s['id'] . '][status]"' . ($ro ? ' disabled' : '') . '>' . sel(['pending' => t('Pending'), 'submitted' => t('Submitted'), 'late' => t('Late'), 'graded' => t('Graded'), 'missing' => t('Missing')], $s['status'], false) . '</select></td>';
        echo '<td style="width:110px"><input class="form-control form-control-sm" type="number" step="0.25" min="0" max="' . e($as['max_score']) . '" name="sub[' . (int)$s['id'] . '][score]" value="' . e($s['score']) . '"' . ($ro ? ' disabled' : '') . '></td>';
        echo '<td><input class="form-control form-control-sm" name="sub[' . (int)$s['id'] . '][feedback]" value="' . e($s['feedback']) . '"' . ($ro ? ' disabled' : '') . '></td></tr>';
    }
    echo '</tbody></table></div></div>' . ($ro ? '' : '<button class="btn btn-primary mt-2">' . e(t('Save')) . '</button>') . '</form>';
    sms_layout_end();
    exit;
}

$where = 'a.school_id=?';
$args = [$sid];
if (role() === 'teacher') { $where .= ' AND a.teacher_id=?'; $args[] = uid(); }
$rows = all("SELECT a.*, c.name cname, s.name sname, u.name tname, (SELECT COUNT(*) FROM submissions sb WHERE sb.assignment_id=a.id AND sb.status IN ('submitted','late')) to_grade, (SELECT COUNT(*) FROM submissions sb WHERE sb.assignment_id=a.id AND sb.status='graded') graded, (SELECT COUNT(*) FROM submissions sb WHERE sb.assignment_id=a.id) total FROM assignments a JOIN classes c ON c.id=a.class_id JOIN subjects s ON s.id=a.subject_id JOIN users u ON u.id=a.teacher_id WHERE $where ORDER BY a.due_at DESC LIMIT 200", $args);
sms_layout_start(t('Assignments'));
if (can('assignments.manage')) echo '<div class="text-end mb-3"><a class="btn btn-sm btn-primary" href="' . e(url('sms/assignments', ['a' => 'form'])) . '"><i class="bi bi-plus-lg"></i> ' . e(t('New assignment')) . '</a></div>';
echo '<div class="card shadow-sm"><div class="table-responsive"><table class="table align-middle mb-0"><thead><tr><th>' . e(t('Title')) . '</th><th>' . e(t('Class')) . '</th><th>' . e(t('Due')) . '</th><th>' . e(t('To grade')) . '</th><th>' . e(t('Graded')) . '</th></tr></thead><tbody>';
foreach ($rows as $r) echo '<tr><td><a href="' . e(url('sms/assignments', ['a' => 'view', 'id' => $r['id']])) . '">' . e($r['title']) . '</a><div class="small text-muted">' . e($r['sname']) . (role() !== 'teacher' ? ' · ' . e($r['tname']) : '') . '</div></td><td>' . e($r['cname']) . '</td><td class="' . (strtotime($r['due_at']) < time() ? 'text-muted' : '') . '">' . e(fdate($r['due_at'], true)) . '</td><td>' . ($r['to_grade'] ? '<span class="badge text-bg-warning">' . (int)$r['to_grade'] . '</span>' : '0') . '</td><td>' . (int)$r['graded'] . '/' . (int)$r['total'] . '</td></tr>';
if (!$rows) echo '<tr><td colspan="5">' . empty_state(t('No assignments yet.')) . '</td></tr>';
echo '</tbody></table></div></div>';
sms_layout_end();
