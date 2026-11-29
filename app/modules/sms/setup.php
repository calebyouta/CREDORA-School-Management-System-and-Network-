<?php
/** First-login school setup checklist (required before the school system opens for a new school). */
require_sms();
$sid = sid();
$s = school();
$canAcademic = can('academic.manage');
$canSettings = can('settings.manage');

if (is_post()) {
    csrf_check();
    $step = (string) post('step');
    $need = fn(bool $ok) => $ok ?: abort(403);
    switch ($step) {
        case 'profile':
            $need($canSettings);
            update('schools', [
                'name' => mb_substr(trim((string) post('name')) ?: $s['name'], 0, 160), 'motto' => mb_substr((string) post('motto'), 0, 160),
                'address' => mb_substr(trim((string) post('address')), 0, 255), 'city' => mb_substr((string) post('city'), 0, 80),
                'phone' => mb_substr(trim((string) post('phone')), 0, 40), 'email' => filter_var(post('email'), FILTER_VALIDATE_EMAIL) ? post('email') : null,
                'subsystem' => in_array(post('subsystem'), ['anglophone', 'francophone', 'bilingual'], true) ? post('subsystem') : 'anglophone',
                'language' => post('language') === 'fr' ? 'fr' : 'en',
            ], 'id=?', [$sid]);
            if (trim((string) post('address')) === '' || trim((string) post('phone')) === '') { flash('error', t('Address and phone are required — they appear on official documents.')); redirect(url('sms/setup')); }
            audit('setup.profile', 'school', $sid);
            break;

        case 'year':
            $need($canAcademic);
            $start = (string) post('start_date'); $end = (string) post('end_date');
            if (!strtotime($start) || !strtotime($end) || $end <= $start) { flash('error', t('End date must be after start date.')); redirect(url('sms/setup')); }
            tx(function () use ($sid, $start, $end) {
                q('UPDATE academic_years SET is_current=0 WHERE school_id=?', [$sid]);
                q('UPDATE terms SET is_current=0 WHERE school_id=?', [$sid]);
                $y = insert('academic_years', ['school_id' => $sid, 'name' => mb_substr(trim((string) post('name')) ?: date('Y', strtotime($start)) . '/' . date('Y', strtotime($end)), 0, 40), 'start_date' => $start, 'end_date' => $end, 'is_current' => 1]);
                $sy = (int) date('Y', strtotime($start)); $ey = (int) date('Y', strtotime($end));
                $fr = school()['language'] === 'fr';
                $terms = (int) post('terms') === 2
                    ? [[$fr ? 'Premier semestre' : 'First Semester', $start, "$ey-01-31"], [$fr ? 'Second semestre' : 'Second Semester', "$ey-02-01", $end]]
                    : [[$fr ? 'Premier trimestre' : 'First Term', $start, "$sy-12-20"], [$fr ? 'Deuxième trimestre' : 'Second Term', "$ey-01-05", "$ey-03-31"], [$fr ? 'Troisième trimestre' : 'Third Term', "$ey-04-10", $end]];
                $today = date('Y-m-d');
                $currentSet = false;
                foreach ($terms as $i => [$n, $a, $b]) {
                    $cur = !$currentSet && ($today <= $b || $i === count($terms) - 1);
                    if ($cur) $currentSet = true;
                    insert('terms', ['school_id' => $sid, 'academic_year_id' => $y, 'name' => $n, 'start_date' => $a, 'end_date' => $b, 'is_current' => $cur ? 1 : 0]);
                }
            });
            audit('setup.year', 'school', $sid);
            break;

        case 'classes':
            $need($canAcademic);
            $levels = array_values(array_intersect((array) ($_POST['levels'] ?? []), setup_presets($s['subsystem'])['levels']));
            $sections = max(1, min(6, (int) post('sections', 1)));
            if (!$levels) { flash('error', t('Choose at least one level.')); redirect(url('sms/setup')); }
            $n = 0;
            tx(function () use ($sid, $levels, $sections, &$n) {
                foreach ($levels as $i => $lv) {
                    $lid = (int) val('SELECT id FROM levels WHERE school_id=? AND name=?', [$sid, $lv]) ?: insert('levels', ['school_id' => $sid, 'name' => $lv, 'sort' => $i + 1]);
                    for ($k = 0; $k < $sections; $k++) {
                        $name = $lv . ($sections > 1 ? (ctype_digit(substr($lv, -1)) ? '' : ' ') . chr(65 + $k) : '');
                        if (val('SELECT 1 FROM classes WHERE school_id=? AND name=?', [$sid, $name])) continue;
                        $room = insert('rooms', ['school_id' => $sid, 'name' => t('Room') . ' ' . $name, 'capacity' => 60, 'room_type' => 'classroom']);
                        insert('classes', ['school_id' => $sid, 'level_id' => $lid, 'name' => $name, 'capacity' => 60, 'home_room_id' => $room]);
                        $n++;
                    }
                }
            });
            audit('setup.classes', 'school', $sid, 'success', ['created' => $n]);
            flash('success', t(':n class(es) created.', ['n' => $n]));
            redirect(url('sms/setup'));

        case 'subjects':
            $need($canAcademic);
            $pick = (array) ($_POST['subjects'] ?? []);
            $preset = array_filter(setup_presets($s['subsystem'])['subjects'], fn($x) => in_array($x[1], $pick, true));
            if (!$preset) { flash('error', t('Choose at least one subject.')); redirect(url('sms/setup')); }
            $classes = array_column(all('SELECT id FROM classes WHERE school_id=?', [$sid]), 'id');
            tx(function () use ($sid, $preset, $classes) {
                foreach ($preset as [$name, $code, $coef]) {
                    $subId = (int) val('SELECT id FROM subjects WHERE school_id=? AND (code=? OR name=?)', [$sid, $code, $name]) ?: insert('subjects', ['school_id' => $sid, 'name' => $name, 'code' => $code, 'coefficient' => $coef, 'room_type' => 'classroom']);
                    foreach ($classes as $cid) {
                        if (!val('SELECT 1 FROM class_subjects WHERE class_id=? AND subject_id=?', [$cid, $subId])) insert('class_subjects', ['school_id' => $sid, 'class_id' => $cid, 'subject_id' => $subId, 'periods_per_week' => max(2, $coef + 1), 'double_periods' => 0]);
                    }
                }
            });
            audit('setup.subjects', 'school', $sid, 'success', ['subjects' => count($preset)]);
            break;

        case 'grading':
            $need($canAcademic && $canSettings);
            tx(function () use ($sid) {
                update('schools', ['mark_max' => 20, 'pass_mark' => 10], 'id=?', [$sid]);
                q('DELETE FROM grading_scales WHERE school_id=?', [$sid]);
                foreach ([[16, 20, 'A', 'Excellent'], [14, 15.99, 'B', 'Very good'], [12, 13.99, 'C', 'Good'], [10, 11.99, 'D', 'Fair'], [8, 9.99, 'E', 'Weak'], [0, 7.99, 'F', 'Fail']] as [$mn, $mx, $g, $r]) insert('grading_scales', ['school_id' => $sid, 'min_score' => $mn, 'max_score' => $mx, 'grade' => $g, 'remark' => $r]);
                if (!val('SELECT 1 FROM assessment_types WHERE school_id=?', [$sid])) insert('assessment_types', ['school_id' => $sid, 'name' => school()['language'] === 'fr' ? 'Séquence' : 'Sequence', 'weight' => 1]);
            });
            audit('setup.grading', 'school', $sid);
            break;

        case 'periods':
            $need($canAcademic);
            if ($err = setup_bell_schedule($sid, $_POST, (bool) post('reset'))) { flash('error', $err); redirect(url('sms/setup')); }
            break;

        default:
            abort(400);
    }
    flash('success', t('Saved.'));
    redirect(url('sms/setup'));
}

$steps = setup_steps();
$required = array_filter($steps, fn($x) => $x['required']);
$doneReq = count(array_filter($required, fn($x) => $x['done']));
$doneAll = count(array_filter($steps, fn($x) => $x['done']));
$pct = (int) round($doneAll / count($steps) * 100);
$complete = $doneReq === count($required);
$preset = setup_presets($s['subsystem']);
$sy = (int) date('m') >= 8 ? (int) date('Y') : (int) date('Y') - 1;

sms_layout_start(t('School setup'), $complete ? t('Your school is ready') : t('Complete the required steps to open your school system'));
?>
<div class="setup-hero card shadow-sm mb-3"><div class="card-body d-flex flex-wrap align-items-center gap-4">
  <div class="setup-ring" style="--p:<?= $pct ?>"><span><?= $pct ?>%</span></div>
  <div class="flex-grow-1">
    <h2 class="h4 mb-1"><?= $complete ? e(t('All required steps are done 🎉')) : e(t('Welcome! Let’s set up :s', ['s' => $s['name']])) ?></h2>
    <p class="text-muted mb-2"><?= $complete ? e(t('Your school system is open. Finish the recommended steps whenever you are ready.')) : e(t(':d of :n required steps completed. Each step takes about a minute — presets follow the Cameroonian secondary system.', ['d' => $doneReq, 'n' => count($required)])) ?></p>
    <div class="small mb-2"><span class="chip"><i class="bi bi-key"></i> <?= e(t('School code')) ?>: <strong><?= e($s['code']) ?></strong></span> <span class="text-muted"><?= e(t('Staff sign in with this code, and teachers use it in CREDORA Connect → My School.')) ?></span><?php if ($s['plan_code'] === FREE_PLAN): ?> <span class="chip"><?= e(t('Free plan')) ?></span><?php endif; ?></div>
    <?php if ($complete): ?><a class="btn btn-primary" href="<?= e(url('sms/dashboard')) ?>"><i class="bi bi-speedometer2"></i> <?= e(t('Go to the dashboard')) ?></a><?php endif; ?>
    <?php if (!$canAcademic): ?><div class="alert alert-info small mb-0 mt-2"><?= e(t('Your school administrator is completing this setup. You will have full access once it is done.')) ?></div><?php endif; ?>
  </div>
</div></div>

<div class="setup-steps">
<?php $i = 0; foreach ($steps as $key => $st): $i++; ?>
  <div class="card shadow-sm setup-step<?= $st['done'] ? ' done' : '' ?>" id="step-<?= e($key) ?>"><div class="card-body">
    <div class="d-flex align-items-start gap-3">
      <div class="setup-num"><?= $st['done'] ? '<i class="bi bi-check-lg"></i>' : $i ?></div>
      <div class="flex-grow-1 min-vw-0">
        <div class="d-flex flex-wrap align-items-center gap-2 mb-1"><h3 class="h6 mb-0"><i class="bi bi-<?= e($st['icon']) ?> text-primary"></i> <?= e(t($st['title'])) ?></h3>
          <?= $st['required'] ? '<span class="badge text-bg-' . ($st['done'] ? 'success' : 'danger') . '">' . e($st['done'] ? t('Done') : t('Required')) . '</span>' : '<span class="badge text-bg-' . ($st['done'] ? 'success' : 'secondary') . '">' . e($st['done'] ? t('Done') : t('Recommended')) . '</span>' ?>
          <?php if (!empty($st['info']) && $st['done']): ?><span class="small text-muted"><?= e($st['info']) ?></span><?php endif; ?></div>
        <p class="small text-muted mb-2"><?= e(t($st['desc'])) ?></p>

        <?php if ($key === 'profile' && $canSettings && !$st['done']): ?>
          <form method="post" class="row g-2"><?= csrf_field() ?><input type="hidden" name="step" value="profile">
            <div class="col-md-6"><label class="form-label small"><?= e(t('School name')) ?></label><input class="form-control form-control-sm" name="name" value="<?= e($s['name']) ?>" required></div>
            <div class="col-md-6"><label class="form-label small"><?= e(t('Motto')) ?></label><input class="form-control form-control-sm" name="motto" value="<?= e($s['motto']) ?>"></div>
            <div class="col-md-6"><label class="form-label small"><?= e(t('Address')) ?> *</label><input class="form-control form-control-sm" name="address" value="<?= e($s['address']) ?>" required placeholder="Bastos, Yaoundé"></div>
            <div class="col-md-3"><label class="form-label small"><?= e(t('City')) ?></label><input class="form-control form-control-sm" name="city" value="<?= e($s['city']) ?>"></div>
            <div class="col-md-3"><label class="form-label small"><?= e(t('Phone')) ?> *</label><input class="form-control form-control-sm" name="phone" value="<?= e($s['phone']) ?>" required placeholder="+237 6…"></div>
            <div class="col-md-4"><label class="form-label small"><?= e(t('Email')) ?></label><input class="form-control form-control-sm" type="email" name="email" value="<?= e($s['email']) ?>"></div>
            <div class="col-md-4"><label class="form-label small"><?= e(t('Sub-system')) ?></label><select class="form-select form-select-sm" name="subsystem"><?= sel(['anglophone' => t('Anglophone (GCE)'), 'francophone' => t('Francophone (BEPC / Bac)'), 'bilingual' => t('Bilingual')], $s['subsystem'], false) ?></select></div>
            <div class="col-md-4"><label class="form-label small"><?= e(t('Main language')) ?></label><select class="form-select form-select-sm" name="language"><?= sel(['en' => 'English', 'fr' => 'Français'], $s['language'], false) ?></select></div>
            <div class="col-12"><button class="btn btn-sm btn-primary"><?= e(t('Save profile')) ?></button> <span class="x-small text-muted ms-2"><?= e(t('Add your logo later in Settings.')) ?></span></div>
          </form>
        <?php elseif ($key === 'year' && $canAcademic && !$st['done']): ?>
          <form method="post" class="row g-2 align-items-end"><?= csrf_field() ?><input type="hidden" name="step" value="year">
            <div class="col-md-3"><label class="form-label small"><?= e(t('Name')) ?></label><input class="form-control form-control-sm" name="name" value="<?= $sy . '/' . ($sy + 1) ?>"></div>
            <div class="col-md-3"><label class="form-label small"><?= e(t('Start date')) ?></label><input class="form-control form-control-sm" type="date" name="start_date" value="<?= $sy ?>-09-01" required></div>
            <div class="col-md-3"><label class="form-label small"><?= e(t('End date')) ?></label><input class="form-control form-control-sm" type="date" name="end_date" value="<?= $sy + 1 ?>-06-30" required></div>
            <div class="col-md-3"><label class="form-label small"><?= e(t('Divided into')) ?></label><select class="form-select form-select-sm" name="terms"><option value="3"><?= e(t('3 terms (trimesters)')) ?></option><option value="2"><?= e(t('2 semesters')) ?></option></select></div>
            <div class="col-12"><button class="btn btn-sm btn-primary"><?= e(t('Create year and terms')) ?></button> <span class="x-small text-muted ms-2"><?= e(t('Term dates follow the usual Cameroonian calendar; adjust them any time in Academic Setup.')) ?></span></div>
          </form>
        <?php elseif ($key === 'classes' && $canAcademic && !$st['done']): ?>
          <form method="post"><?= csrf_field() ?><input type="hidden" name="step" value="classes">
            <div class="d-flex flex-wrap gap-2 mb-2"><?php foreach ($preset['levels'] as $k => $lv): ?><input type="checkbox" class="btn-check" name="levels[]" value="<?= e($lv) ?>" id="lv<?= $k ?>" <?= $k < 5 ? 'checked' : '' ?>><label class="btn btn-sm btn-outline-primary" for="lv<?= $k ?>"><?= e($lv) ?></label><?php endforeach; ?></div>
            <div class="d-flex flex-wrap align-items-center gap-2"><label class="small" for="sec"><?= e(t('Classes per level')) ?></label><select class="form-select form-select-sm w-auto" name="sections" id="sec"><?php for ($k = 1; $k <= 6; $k++): ?><option value="<?= $k ?>"<?= $k === 2 ? ' selected' : '' ?>><?= $k ?><?= $k > 1 ? ' (A–' . chr(64 + $k) . ')' : '' ?></option><?php endfor; ?></select>
              <button class="btn btn-sm btn-primary"><?= e(t('Create classes')) ?></button><span class="x-small text-muted"><?= e(t('A classroom is created for each class. Add streams (Science / Arts) later in Academic Setup.')) ?></span></div>
          </form>
        <?php elseif ($key === 'subjects' && $canAcademic && !$st['done']): ?>
          <?php if (!$steps['classes']['done']): ?><div class="small text-warning"><i class="bi bi-arrow-up"></i> <?= e(t('Create your classes first, so subjects can be assigned to them.')) ?></div><?php else: ?>
          <form method="post"><?= csrf_field() ?><input type="hidden" name="step" value="subjects">
            <div class="d-flex flex-wrap gap-2 mb-2"><?php foreach ($preset['subjects'] as $k => [$n, $code, $coef]): ?><input type="checkbox" class="btn-check" name="subjects[]" value="<?= e($code) ?>" id="sb<?= $k ?>" checked><label class="btn btn-sm btn-outline-primary" for="sb<?= $k ?>"><?= e($n) ?> <span class="opacity-75">×<?= $coef ?></span></label><?php endforeach; ?></div>
            <button class="btn btn-sm btn-primary"><?= e(t('Add subjects to all classes')) ?></button> <span class="x-small text-muted ms-2"><?= e(t('×n is the coefficient. Fine-tune coefficients and periods per class in Academic Setup → Curriculum.')) ?></span>
          </form><?php endif; ?>
        <?php elseif ($key === 'grading' && $canAcademic && !$st['done']): ?>
          <form method="post"><?= csrf_field() ?><input type="hidden" name="step" value="grading">
            <div class="small mb-2"><?php foreach ([['A', '16–20', 'Excellent'], ['B', '14–15.99', 'Very good'], ['C', '12–13.99', 'Good'], ['D', '10–11.99', 'Fair'], ['E', '8–9.99', 'Weak'], ['F', '0–7.99', 'Fail']] as [$g, $r, $l]): ?><span class="chip"><?= $g ?> · <?= $r ?> · <?= e(t($l)) ?></span><?php endforeach; ?></div>
            <button class="btn btn-sm btn-primary"><?= e(t('Use marks /20, pass mark 10 and these grades')) ?></button>
          </form>
        <?php elseif ($key === 'periods' && $canAcademic && !$st['done']): ?>
          <?= bell_schedule_form(url('sms/setup'), (bool) val('SELECT 1 FROM timetable_entries WHERE school_id=? LIMIT 1', [$sid])) ?>
        <?php elseif (!empty($st['link']) && !$st['done']): ?>
          <a class="btn btn-sm btn-outline-primary" href="<?= e($st['link']) ?>"><?= e(t('Open')) ?> <i class="bi bi-arrow-right"></i></a>
        <?php endif; ?>
      </div>
    </div>
  </div></div>
<?php endforeach; ?>
</div>
<?php sms_layout_end();
