<?php
/** Admissions: online application, review, approve, enrol (SMS-FR-010). */
$a = action();

// Public application form (no login) — scoped to the school code in the URL.
if ($a === 'apply') {
    $school = one('SELECT * FROM schools WHERE code=? AND status<>"suspended"', [strtoupper((string)input('school', ''))]);
    if (!$school) abort(404, t('School not found.'));
    if (is_post()) {
        csrf_check();
        if (too_many_attempts('apply:' . client_ip())) abort(429, t('Too many submissions. Try later.'));
        record_attempt('apply:' . client_ip(), false);
        $d = ['school_id' => $school['id'], 'first_name' => mb_substr((string)post('first_name'), 0, 80), 'last_name' => mb_substr((string)post('last_name'), 0, 80), 'gender' => in_array(post('gender'), ['M', 'F'], true) ? post('gender') : null,
            'dob' => preg_match('/^\d{4}-\d{2}-\d{2}$/', (string)post('dob')) ? post('dob') : null, 'previous_school' => mb_substr((string)post('previous_school'), 0, 160),
            'guardian_name' => mb_substr((string)post('guardian_name'), 0, 160), 'guardian_phone' => mb_substr((string)post('guardian_phone'), 0, 40), 'guardian_email' => filter_var(post('guardian_email'), FILTER_VALIDATE_EMAIL) ?: null, 'notes' => mb_substr((string)post('notes'), 0, 1000)];
        $cls = (int)post('class_applied_id');
        if ($cls && val('SELECT 1 FROM classes WHERE id=? AND school_id=?', [$cls, $school['id']])) $d['class_applied_id'] = $cls;
        if (!$d['first_name'] || !$d['last_name'] || !$d['guardian_phone']) { flash('error', t('Please fill the required fields.')); back(); }
        $id = insert('admissions', $d);
        audit('admissions.public_apply', 'admission', $id, 'success', null, (int)$school['id']);
        if ($d['guardian_email']) send_email($d['guardian_email'], t('Application received'), t('We received the application for :n at :s. Reference: ADM-:id.', ['n' => $d['first_name'] . ' ' . $d['last_name'], 's' => $school['name'], 'id' => $id]));
        flash('success', t('Application submitted. Reference: ADM-:id. The school will contact you.', ['id' => $id]));
        redirect(url('sms/admissions', ['a' => 'apply', 'school' => $school['code']]));
    }
    public_layout_start(t('Apply for admission'));
    $classes = pairs('SELECT id, name FROM classes WHERE school_id=? ORDER BY name', [$school['id']]);
    ?>
    <div class="container py-5" style="max-width:760px">
      <h1 class="h3"><?= e($school['name']) ?></h1><p class="text-muted"><?= e(t('Online admission application')) ?></p>
      <?= flash_html() ?>
      <form method="post" class="card shadow-sm"><div class="card-body row g-3"><?= csrf_field() ?><input type="hidden" name="school" value="<?= e($school['code']) ?>">
        <div class="col-md-6"><label class="form-label"><?= e(t('Last name')) ?> *</label><input class="form-control" name="last_name" required></div>
        <div class="col-md-6"><label class="form-label"><?= e(t('First name')) ?> *</label><input class="form-control" name="first_name" required></div>
        <div class="col-md-4"><label class="form-label"><?= e(t('Gender')) ?></label><select class="form-select" name="gender"><?= sel(['M' => t('Male'), 'F' => t('Female')], '') ?></select></div>
        <div class="col-md-4"><label class="form-label"><?= e(t('Date of birth')) ?></label><input class="form-control" type="date" name="dob"></div>
        <div class="col-md-4"><label class="form-label"><?= e(t('Class applied for')) ?></label><select class="form-select" name="class_applied_id"><?= sel($classes, '') ?></select></div>
        <div class="col-12"><label class="form-label"><?= e(t('Previous school')) ?></label><input class="form-control" name="previous_school"></div>
        <div class="col-md-4"><label class="form-label"><?= e(t('Parent / guardian name')) ?></label><input class="form-control" name="guardian_name"></div>
        <div class="col-md-4"><label class="form-label"><?= e(t('Phone')) ?> *</label><input class="form-control" name="guardian_phone" required></div>
        <div class="col-md-4"><label class="form-label"><?= e(t('Email')) ?></label><input class="form-control" type="email" name="guardian_email"></div>
        <div class="col-12"><label class="form-label"><?= e(t('Notes')) ?></label><textarea class="form-control" name="notes" rows="2"></textarea></div>
        <div class="col-12 small text-muted"><?= e(t('Your data is used only to process this application, in line with Cameroon’s 2024 personal data protection law.')) ?></div>
        <div class="col-12"><button class="btn btn-primary"><?= e(t('Submit application')) ?></button></div>
      </div></form>
    </div>
    <?php
    public_layout_end();
    exit;
}

require_perm('admissions.manage');
$sid = sid();

if (is_post()) {
    csrf_check();
    if ($a === 'save') {
        $d = ['first_name' => post('first_name'), 'last_name' => post('last_name'), 'gender' => in_array(post('gender'), ['M', 'F'], true) ? post('gender') : null, 'dob' => post('dob') ?: null,
            'class_applied_id' => int_in('class_applied_id') ?: null, 'previous_school' => post('previous_school'), 'guardian_name' => post('guardian_name'), 'guardian_phone' => post('guardian_phone'), 'guardian_email' => post('guardian_email') ?: null, 'notes' => post('notes')];
        if ($d['class_applied_id']) tfind('classes', $d['class_applied_id']);
        $d['school_id'] = $sid;
        $id = insert('admissions', $d);
        audit('admissions.create', 'admission', $id);
        flash('success', t('Application recorded.'));
        redirect(url('sms/admissions'));
    }
    if ($a === 'decide') {
        $ad = tfind('admissions', int_in('id'));
        $to = post('status');
        if (!in_array($to, ['under_review', 'approved', 'rejected'], true)) abort(400);
        update('admissions', ['status' => $to, 'reviewed_by' => uid(), 'reviewed_at' => date('Y-m-d H:i:s'), 'notes' => trim(($ad['notes'] ?? '') . "\n" . date('d/m/Y') . ': ' . post('note'))], 'id=?', [$ad['id']]);
        audit('admissions.' . $to, 'admission', $ad['id']);
        if ($ad['guardian_email'] && in_array($to, ['approved', 'rejected'], true)) send_email($ad['guardian_email'], t('Admission decision'), t('The application for :n is :s.', ['n' => $ad['first_name'] . ' ' . $ad['last_name'], 's' => t($to)]));
        flash('success', t('Status updated.'));
        redirect(url('sms/admissions'));
    }
    if ($a === 'enrol') {
        $ad = tfind('admissions', int_in('id'));
        if ($ad['status'] !== 'approved') { flash('error', t('Only approved applications can be enrolled.')); back(); }
        require_once EDV_ROOT . '/app/modules/sms/_student_helpers.php';
        $cls = int_in('class_id') ?: $ad['class_applied_id'];
        $stId = enrol_from_admission($ad, $cls ? (int)$cls : null);
        flash('success', t('Student enrolled.'));
        redirect(url('sms/students', ['a' => 'view', 'id' => $stId]));
    }
}

$status = get('status', 'open');
$where = 'a.school_id=?' . ($status === 'open' ? " AND a.status IN ('pending','under_review','approved')" : ($status === 'all' ? '' : ' AND a.status=' . db()->quote($status)));
$rows = all("SELECT a.*, c.name cname FROM admissions a LEFT JOIN classes c ON c.id=a.class_applied_id WHERE $where ORDER BY a.created_at DESC LIMIT 200", [$sid]);
sms_layout_start(t('Admissions'));
$link = base_url(url('sms/admissions', ['a' => 'apply', 'school' => school()['code']]));
?>
<div class="alert alert-light border small d-flex flex-wrap align-items-center gap-2"><i class="bi bi-link-45deg"></i> <?= e(t('Public application link:')) ?> <code><?= e($link) ?></code> <button class="btn btn-sm btn-light" data-copy="<?= e($link) ?>"><i class="bi bi-clipboard"></i></button></div>
<div class="row g-3">
<div class="col-lg-8">
  <div class="d-flex gap-2 mb-2"><?php foreach (['open' => 'Open', 'enrolled' => 'Enrolled', 'rejected' => 'Rejected', 'all' => 'All'] as $k => $l): ?><a class="btn btn-sm <?= $status === $k ? 'btn-primary' : 'btn-light' ?>" href="<?= e(url('sms/admissions', ['status' => $k])) ?>"><?= e(t($l)) ?></a><?php endforeach; ?></div>
  <div class="card shadow-sm"><div class="table-responsive"><table class="table align-middle mb-0"><thead><tr><th><?= e(t('Applicant')) ?></th><th><?= e(t('Class')) ?></th><th><?= e(t('Guardian')) ?></th><th><?= e(t('Status')) ?></th><th></th></tr></thead><tbody>
  <?php foreach ($rows as $r): ?>
    <tr><td><strong><?= e($r['last_name'] . ' ' . $r['first_name']) ?></strong><div class="small text-muted">ADM-<?= (int)$r['id'] ?> · <?= e(fdate($r['created_at'])) ?> · <?= e($r['previous_school']) ?></div></td>
    <td><?= e($r['cname']) ?></td><td class="small"><?= e($r['guardian_name']) ?><br><?= e($r['guardian_phone']) ?></td><td><?= badge($r['status']) ?></td>
    <td class="text-end text-nowrap">
      <?php if (in_array($r['status'], ['pending', 'under_review'], true)): ?>
        <form method="post" action="<?= e(url('sms/admissions', ['a' => 'decide'])) ?>" class="d-inline-flex gap-1"><?= csrf_field() ?><input type="hidden" name="id" value="<?= (int)$r['id'] ?>"><input class="form-control form-control-sm" name="note" placeholder="<?= e(t('Note')) ?>" style="width:110px">
          <?php if ($r['status'] === 'pending'): ?><button name="status" value="under_review" class="btn btn-sm btn-light"><?= e(t('Review')) ?></button><?php endif; ?>
          <button name="status" value="approved" class="btn btn-sm btn-success"><?= e(t('Approve')) ?></button><button name="status" value="rejected" class="btn btn-sm btn-outline-danger"><?= e(t('Reject')) ?></button></form>
      <?php elseif ($r['status'] === 'approved'): ?>
        <form method="post" action="<?= e(url('sms/admissions', ['a' => 'enrol'])) ?>" class="d-inline-flex gap-1"><?= csrf_field() ?><input type="hidden" name="id" value="<?= (int)$r['id'] ?>"><select class="form-select form-select-sm" name="class_id"><?= sel(classes_list(), $r['class_applied_id']) ?></select><button class="btn btn-sm btn-primary"><?= e(t('Enrol')) ?></button></form>
      <?php elseif ($r['student_id']): ?><a href="<?= e(url('sms/students', ['a' => 'view', 'id' => $r['student_id']])) ?>"><?= e(t('Student record')) ?></a><?php endif; ?>
    </td></tr>
  <?php endforeach; if (!$rows): ?><tr><td colspan="5"><?= empty_state(t('No applications.')) ?></td></tr><?php endif; ?>
  </tbody></table></div></div>
</div>
<div class="col-lg-4"><form method="post" action="<?= e(url('sms/admissions', ['a' => 'save'])) ?>" class="card shadow-sm"><div class="card-body"><?= csrf_field() ?>
  <h2 class="h6"><?= e(t('Record an application')) ?></h2>
  <input class="form-control mb-2" name="last_name" placeholder="<?= e(t('Last name')) ?>" required>
  <input class="form-control mb-2" name="first_name" placeholder="<?= e(t('First name')) ?>" required>
  <div class="d-flex gap-2 mb-2"><select class="form-select" name="gender"><?= sel(['M' => t('Male'), 'F' => t('Female')], '', true, t('Gender')) ?></select><input class="form-control" type="date" name="dob"></div>
  <select class="form-select mb-2" name="class_applied_id"><?= sel(classes_list(), '', true, t('Class applied for')) ?></select>
  <input class="form-control mb-2" name="previous_school" placeholder="<?= e(t('Previous school')) ?>">
  <input class="form-control mb-2" name="guardian_name" placeholder="<?= e(t('Guardian name')) ?>">
  <input class="form-control mb-2" name="guardian_phone" placeholder="<?= e(t('Guardian phone')) ?>">
  <input class="form-control mb-2" type="email" name="guardian_email" placeholder="<?= e(t('Guardian email')) ?>">
  <textarea class="form-control mb-2" name="notes" placeholder="<?= e(t('Notes')) ?>"></textarea>
  <button class="btn btn-primary w-100"><?= e(t('Save')) ?></button>
</div></form></div>
</div>
<?php sms_layout_end();
