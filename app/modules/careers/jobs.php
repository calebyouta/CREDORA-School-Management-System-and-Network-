<?php
/** Job marketplace: search, view, save, share, alerts, apply (CAREER-FR-004..006, 010..012). */
require_once EDV_ROOT . '/app/modules/connect/_lib.php';
$me = pu();
$uid = (int)($me['id'] ?? 0);
$a = action();

function open_job(int $id): array
{
    $j = one("SELECT j.*, ip.name iname, ip.logo, ip.city icity, ip.slug, ip.verification, ip.owner_id FROM jobs j JOIN institution_pages ip ON ip.id=j.page_id WHERE j.id=?", [$id]);
    if (!$j || ($j['status'] !== 'published' && !(pu() && val('SELECT 1 FROM institution_managers WHERE page_id=? AND user_id=?', [$j['page_id'], puid()])))) abort(404, t('This vacancy is not available.'));
    return $j;
}

if (is_post()) {
    $me = require_pu();
    csrf_check();
    if ($a === 'save') {
        $j = open_job(int_in('id'));
        if (val('SELECT 1 FROM saved_jobs WHERE user_id=? AND job_id=?', [$uid, $j['id']])) q('DELETE FROM saved_jobs WHERE user_id=? AND job_id=?', [$uid, $j['id']]);
        else insert('saved_jobs', ['user_id' => $uid, 'job_id' => $j['id']]);
        back();
    }
    if ($a === 'alert') {
        insert('job_alerts', ['user_id' => $uid, 'keywords' => mb_substr((string)post('keywords'), 0, 160), 'subject' => mb_substr((string)post('subject'), 0, 80), 'city' => mb_substr((string)post('city'), 0, 80)]);
        flash('success', t('Alert created. You will be notified of matching vacancies.'));
        back();
    }
    if ($a === 'alert_delete') { q('DELETE FROM job_alerts WHERE id=? AND user_id=?', [int_in('id'), $uid]); back(); }
    if ($a === 'apply') {
        require_pu(['teacher']);
        $j = open_job(int_in('id'));
        if ($j['status'] !== 'published' || $j['verification'] !== 'verified' || ($j['deadline'] && $j['deadline'] < date('Y-m-d'))) { flash('error', t('Applications are closed for this vacancy.')); back(); }
        $prev = one("SELECT * FROM applications WHERE job_id=? AND user_id=? ORDER BY attempt DESC LIMIT 1", [$j['id'], $uid]);
        // CAREER-FR-011: no duplicates unless the employer allows resubmission (and the previous one is closed)
        if ($prev && (!$j['allow_resubmission'] || !in_array($prev['stage'], ['rejected', 'withdrawn'], true))) { flash('error', t('You have already applied to this vacancy.')); redirect(url('careers/applications', ['a' => 'view', 'id' => $prev['id']])); }
        $kind = in_array(post('cv_kind'), ['profile', 'upload', 'generated'], true) ? post('cv_kind') : 'profile';
        $d = ['job_id' => $j['id'], 'user_id' => $uid, 'cv_kind' => $kind, 'cover_letter' => mb_substr((string)post('cover_letter'), 0, 8000), 'attempt' => ($prev['attempt'] ?? 0) + 1];
        try {
            if ($kind === 'upload') { $up = handle_upload('cv_file', 'applications', ['pdf', 'doc', 'docx']); if (!$up) throw new RuntimeException(t('Upload your CV.')); $d['cv_file'] = $up['path']; }
            $extra = [];
            foreach ((array)($_FILES['docs']['name'] ?? []) as $i => $n) {
                if (!$n) continue;
                $_FILES['_doc'] = ['name' => $n, 'type' => $_FILES['docs']['type'][$i], 'tmp_name' => $_FILES['docs']['tmp_name'][$i], 'error' => $_FILES['docs']['error'][$i], 'size' => $_FILES['docs']['size'][$i]];
                if ($u2 = handle_upload('_doc', 'applications', ['pdf', 'jpg', 'jpeg', 'png', 'doc', 'docx'])) $extra[] = ['name' => $n, 'path' => $u2['path']];
            }
            $d['extra_docs'] = $extra ? json_encode($extra) : null;
        } catch (RuntimeException $e) { flash('error', $e->getMessage()); back(); }
        if ($kind === 'generated') {
            $cv = one('SELECT * FROM cv_documents WHERE id=? AND user_id=? AND doc_type="cv"', [int_in('cv_id'), $uid]);
            if (!$cv) { flash('error', t('Choose one of your generated CVs.')); back(); }
            if (!$cv['reviewed']) { flash('error', t('Review and confirm your generated CV before submitting it (AI-FR-006).')); redirect(url('careers/cv', ['a' => 'edit', 'id' => $cv['id']])); }
            $d['cv_document_id'] = $cv['id'];
        }
        $aid = tx(function () use ($d, $j) {
            $aid = insert('applications', $d);
            insert('application_stage_history', ['application_id' => $aid, 'from_stage' => null, 'to_stage' => 'submitted', 'changed_by' => $d['user_id']]);
            // Auto-acknowledgement (pipeline: Received)
            update('applications', ['stage' => 'received', 'updated_at' => date('Y-m-d H:i:s')], 'id=?', [$aid]);
            insert('application_stage_history', ['application_id' => $aid, 'from_stage' => 'submitted', 'to_stage' => 'received', 'note' => t('Automatically acknowledged'), 'changed_by' => null]);
            return $aid;
        });
        notify('platform', $uid, t('Application received'), $j['title'] . ' — ' . $j['iname'], url('careers/applications', ['a' => 'view', 'id' => $aid]), ['email']);
        $managers = array_column(all('SELECT user_id FROM institution_managers WHERE page_id=?', [$j['page_id']]), 'user_id');
        notify_many('platform', $managers, t('New application'), $me['name'] . ' → ' . $j['title'], url('careers/manage', ['a' => 'applicant', 'id' => $aid]));
        audit('careers.apply', 'application', $aid, 'success', ['job' => $j['id']]);
        flash('success', t('Application submitted. You can follow its status here.'));
        redirect(url('careers/applications', ['a' => 'view', 'id' => $aid]));
    }
}

if ($a === 'view') {
    $j = open_job(int_in('id'));
    q('UPDATE jobs SET views=views+1 WHERE id=?', [$j['id']]);
    $applied = $uid ? one('SELECT id, stage FROM applications WHERE job_id=? AND user_id=? ORDER BY attempt DESC LIMIT 1', [$j['id'], $uid]) : null;
    $saved = $uid && val('SELECT 1 FROM saved_jobs WHERE user_id=? AND job_id=?', [$uid, $j['id']]);
    $closed = $j['status'] !== 'published' || ($j['deadline'] && $j['deadline'] < date('Y-m-d'));
    $me ? connect_layout_start($j['title']) : public_layout_start($j['title']);
    if (!$me) echo '<div class="container py-4">';
    ?>
    <div class="card shadow-sm mb-3"><div class="card-body">
      <div class="d-flex gap-3 align-items-start"><?= avatar($j['logo'], $j['iname'], 60) ?><div class="flex-grow-1"><h1 class="h4 mb-1"><?= e($j['title']) ?></h1><div><a href="<?= e(url('careers/institution', ['slug' => $j['slug']])) ?>"><?= e($j['iname']) ?></a><?= $j['verification'] === 'verified' ? ' <span class="badge badge-verified"><i class="bi bi-patch-check"></i> ' . e(t('Verified school')) . '</span>' : '' ?></div>
        <div class="small text-muted"><?= e($j['city']) ?> · <?= e(t(ucfirst(str_replace('_', ' ', $j['employment_type'])))) ?> · <?= e($j['subject']) ?> · <?= e($j['level']) ?><?= $j['deadline'] ? ' · ' . e(t('Deadline')) . ' ' . e(fdate($j['deadline'])) : '' ?></div>
        <?php if ($j['salary_min'] || $j['salary_max']): ?><div class="small fw-semibold"><?= e(t('Salary')) ?>: <?= $j['salary_min'] ? money($j['salary_min'], 'XAF') : '' ?><?= $j['salary_max'] ? ' – ' . money($j['salary_max'], 'XAF') : '' ?> / <?= e(t('month')) ?></div><?php endif; ?></div></div>
      <div class="d-flex flex-wrap gap-2 mt-3">
        <?php if ($closed): ?><span class="badge text-bg-secondary align-self-center"><?= e(t('Applications closed')) ?></span>
        <?php elseif ($applied && !in_array($applied['stage'], ['rejected', 'withdrawn'], true)): ?><a class="btn btn-success" href="<?= e(url('careers/applications', ['a' => 'view', 'id' => $applied['id']])) ?>"><i class="bi bi-check2"></i> <?= e(t('Applied')) ?> · <?= e(t(ucfirst(str_replace('_', ' ', $applied['stage'])))) ?></a>
        <?php elseif ($me && $me['type'] === 'teacher'): ?><a class="btn btn-primary" href="#apply"><?= e(t('Apply now')) ?></a>
        <?php elseif (!$me): ?><a class="btn btn-primary" href="<?= e(url('connect/auth')) ?>"><?= e(t('Sign in to apply')) ?></a><?php endif; ?>
        <?php if ($me): ?><?= post_button(url('careers/jobs', ['a' => 'save']), '<i class="bi bi-bookmark' . ($saved ? '-fill' : '') . '"></i> ' . e($saved ? t('Saved') : t('Save')), 'btn-light', '', ['id' => $j['id']]) ?><?php endif; ?>
        <button class="btn btn-light" data-copy="<?= e(base_url(url('careers/jobs', ['a' => 'view', 'id' => $j['id']]))) ?>"><i class="bi bi-share"></i> <?= e(t('Copy link')) ?></button>
        <a class="btn btn-light" target="_blank" rel="noopener" href="https://wa.me/?text=<?= rawurlencode($j['title'] . ' — ' . $j['iname'] . ' ' . base_url(url('careers/jobs', ['a' => 'view', 'id' => $j['id']]))) ?>"><i class="bi bi-whatsapp"></i></a>
      </div>
    </div></div>
    <div class="card shadow-sm mb-3"><div class="card-body">
      <?php foreach (['description' => 'Description', 'responsibilities' => 'Responsibilities', 'qualifications' => 'Qualifications', 'instructions' => 'How to apply'] as $k => $l): if (!$j[$k]) continue; ?><h2 class="h6 mt-2"><?= e(t($l)) ?></h2><div style="white-space:pre-wrap"><?= e($j[$k]) ?></div><?php endforeach; ?>
      <?php if ($j['experience_years']): ?><h2 class="h6 mt-2"><?= e(t('Experience')) ?></h2><div><?= (int)$j['experience_years'] ?> <?= e(t('years minimum')) ?></div><?php endif; ?>
      <?php if ($j['skills']): ?><h2 class="h6 mt-2"><?= e(t('Skills')) ?></h2><?php foreach (array_filter(array_map('trim', explode(',', $j['skills']))) as $s): ?><span class="chip"><?= e($s) ?></span><?php endforeach; endif; ?>
    </div></div>
    <?php if ($me && $me['type'] === 'teacher' && !$closed && (!$applied || (in_array($applied['stage'], ['rejected', 'withdrawn'], true) && $j['allow_resubmission']))):
        $cvs = pairs("SELECT id, CONCAT(title, IF(reviewed, '', ' (" . t('not reviewed') . ")')) FROM cv_documents WHERE user_id=? AND doc_type='cv' ORDER BY updated_at DESC", [$uid]);
        $comp = profile_completeness($uid); ?>
    <form method="post" enctype="multipart/form-data" action="<?= e(url('careers/jobs', ['a' => 'apply'])) ?>" class="card shadow-sm" id="apply"><div class="card-body"><?= csrf_field() ?><input type="hidden" name="id" value="<?= (int)$j['id'] ?>">
      <h2 class="h6"><?= e(t('Apply for this position')) ?></h2>
      <div class="mb-2"><div class="form-check"><input class="form-check-input" type="radio" name="cv_kind" value="profile" id="k1" checked><label class="form-check-label" for="k1"><?= e(t('Use my CREDORA professional profile')) ?> <span class="small text-muted">(<?= $comp['percent'] ?>% <?= e(t('complete')) ?>)</span></label></div>
        <div class="form-check"><input class="form-check-input" type="radio" name="cv_kind" value="generated" id="k2"<?= $cvs ? '' : ' disabled' ?>><label class="form-check-label" for="k2"><?= e(t('Use an CREDORA-generated CV')) ?></label> <select class="form-select form-select-sm d-inline-block w-auto" name="cv_id"><?= sel($cvs, '', false) ?></select> <a class="small" href="<?= e(url('careers/cv', ['a' => 'new', 'job' => $j['id']])) ?>"><?= e(t('Tailor a CV for this vacancy')) ?></a></div>
        <div class="form-check"><input class="form-check-input" type="radio" name="cv_kind" value="upload" id="k3"><label class="form-check-label" for="k3"><?= e(t('Upload a CV (PDF/Word)')) ?></label> <input class="form-control form-control-sm d-inline-block w-auto" type="file" name="cv_file" accept=".pdf,.doc,.docx"></div></div>
      <label class="form-label"><?= e(t('Cover letter')) ?> <a class="small" href="<?= e(url('careers/cv', ['a' => 'letter', 'job' => $j['id']])) ?>"><i class="bi bi-stars"></i> <?= e(t('Draft one from my profile')) ?></a></label>
      <textarea class="form-control mb-2" name="cover_letter" rows="6"><?= e((string)val("SELECT content FROM cv_documents WHERE user_id=? AND doc_type='cover_letter' AND job_id=? ORDER BY updated_at DESC LIMIT 1", [$uid, $j['id']])) ?></textarea>
      <label class="form-label"><?= e(t('Supporting documents (certificates, diplomas)')) ?></label><input class="form-control mb-3" type="file" name="docs[]" multiple accept=".pdf,.jpg,.jpeg,.png,.doc,.docx">
      <button class="btn btn-primary"><?= e(t('Submit application')) ?></button>
      <div class="small text-muted mt-2"><?= e(t('The school sees your profile and documents only for this application. Decisions are made by people, not AI.')) ?></div>
    </div></form>
    <?php endif;
    if (!$me) { echo '</div>'; public_layout_end(); } else connect_layout_end();
    exit;
}

// Search / list (public)
$f = ['q' => (string)get('q', ''), 'subject' => (string)get('subject', ''), 'city' => (string)get('city', ''), 'type' => (string)get('type', ''), 'min_salary' => int_in('min_salary'), 'max_exp' => get('max_exp', '') === '' ? null : int_in('max_exp'), 'qualification' => (string)get('qualification', '')];
$where = "j.status='published' AND ip.verification='verified' AND (j.deadline IS NULL OR j.deadline>=CURDATE())";
$args = [];
if ($f['q'] !== '') { $where .= ' AND (j.title LIKE ? OR j.description LIKE ? OR ip.name LIKE ?)'; array_push($args, "%{$f['q']}%", "%{$f['q']}%", "%{$f['q']}%"); }
if ($f['subject'] !== '') { $where .= ' AND j.subject LIKE ?'; $args[] = "%{$f['subject']}%"; }
if ($f['city'] !== '') { $where .= ' AND j.city LIKE ?'; $args[] = "%{$f['city']}%"; }
if (in_array($f['type'], ['full_time', 'part_time', 'contract', 'temporary', 'internship'], true)) { $where .= ' AND j.employment_type=?'; $args[] = $f['type']; }
if ($f['min_salary']) { $where .= ' AND COALESCE(j.salary_max, j.salary_min) >= ?'; $args[] = $f['min_salary']; }
if ($f['max_exp'] !== null) { $where .= ' AND j.experience_years <= ?'; $args[] = $f['max_exp']; }
if ($f['qualification'] !== '') { $where .= ' AND j.qualifications LIKE ?'; $args[] = "%{$f['qualification']}%"; }
if ($uid && get('saved')) { $where .= ' AND j.id IN (SELECT job_id FROM saved_jobs WHERE user_id=?)'; $args[] = $uid; }
[$off, $lim, $page] = pager(20);
$rows = all("SELECT j.*, ip.name iname, ip.logo FROM jobs j JOIN institution_pages ip ON ip.id=j.page_id WHERE $where ORDER BY (j.featured_until >= CURDATE()) DESC, j.created_at DESC LIMIT $lim OFFSET $off", $args);
$alerts = $uid ? all('SELECT * FROM job_alerts WHERE user_id=?', [$uid]) : [];
$me ? connect_layout_start(t('Jobs & Opportunities')) : public_layout_start(t('Jobs & Opportunities'));
if (!$me) echo '<div class="container py-4"><h1 class="h4 mb-3">' . e(t('Teaching jobs at verified schools')) . '</h1>';
?>
<form class="card shadow-sm mb-3" action="index.php"><div class="card-body row g-2"><input type="hidden" name="r" value="careers/jobs">
  <div class="col-md-4"><input class="form-control form-control-sm" name="q" value="<?= e($f['q']) ?>" placeholder="<?= e(t('Keywords')) ?>"></div>
  <div class="col-md-3"><input class="form-control form-control-sm" name="subject" value="<?= e($f['subject']) ?>" placeholder="<?= e(t('Subject')) ?>"></div>
  <div class="col-md-3"><input class="form-control form-control-sm" name="city" value="<?= e($f['city']) ?>" placeholder="<?= e(t('City')) ?>"></div>
  <div class="col-md-2"><select class="form-select form-select-sm" name="type"><?= sel(['full_time' => t('Full time'), 'part_time' => t('Part time'), 'contract' => t('Contract'), 'temporary' => t('Temporary'), 'internship' => t('Internship')], $f['type'], true, t('Any type')) ?></select></div>
  <div class="col-md-3"><input class="form-control form-control-sm" type="number" name="min_salary" value="<?= $f['min_salary'] ?: '' ?>" placeholder="<?= e(t('Minimum salary (where supplied)')) ?>"></div>
  <div class="col-md-3"><input class="form-control form-control-sm" type="number" name="max_exp" value="<?= e($f['max_exp'] ?? '') ?>" placeholder="<?= e(t('My years of experience')) ?>"></div>
  <div class="col-md-3"><input class="form-control form-control-sm" name="qualification" value="<?= e($f['qualification']) ?>" placeholder="<?= e(t('Qualification, e.g. DIPES')) ?>"></div>
  <div class="col-md-3 d-flex gap-2"><button class="btn btn-sm btn-primary flex-fill"><?= e(t('Search')) ?></button><?php if ($uid): ?><a class="btn btn-sm btn-light" href="<?= e(url('careers/jobs', ['saved' => 1])) ?>" title="<?= e(t('Saved jobs')) ?>"><i class="bi bi-bookmark"></i></a><?php endif; ?></div>
</div></form>
<div class="row g-3"><div class="<?= $uid ? 'col-lg-8' : 'col-12' ?>">
<?php foreach ($rows as $j): ?>
  <div class="card shadow-sm mb-2<?= $j['featured_until'] >= date('Y-m-d') ? ' border-warning' : '' ?>"><div class="card-body d-flex gap-3"><?= avatar($j['logo'], $j['iname'], 48) ?><div class="flex-grow-1"><a class="fw-semibold" href="<?= e(url('careers/jobs', ['a' => 'view', 'id' => $j['id']])) ?>"><?= e($j['title']) ?></a><?= $j['featured_until'] >= date('Y-m-d') ? ' <span class="badge text-bg-warning">' . e(t('Featured')) . '</span>' : '' ?>
    <div class="small text-muted"><?= e($j['iname']) ?> · <?= e($j['city']) ?> · <?= e(t(ucfirst(str_replace('_', ' ', $j['employment_type'])))) ?><?= $j['salary_max'] ? ' · ' . e(t('up to')) . ' ' . money($j['salary_max'], 'XAF') : '' ?></div><div class="x-small text-muted"><?= e(t('Posted')) ?> <?= e(ago($j['created_at'])) ?><?= $j['deadline'] ? ' · ' . e(t('Deadline')) . ' ' . e(fdate($j['deadline'])) : '' ?></div></div></div></div>
<?php endforeach; if (!$rows) echo empty_state(t('No vacancies match your search.'), 'briefcase'); ?>
<?php if (count($rows) === $lim): ?><a class="btn btn-light w-100" href="<?= e(url('careers/jobs', ['p' => $page + 1] + array_filter($f, fn($v) => $v !== '' && $v !== null))) ?>"><?= e(t('More')) ?></a><?php endif; ?>
</div>
<?php if ($uid): ?><div class="col-lg-4"><form method="post" action="<?= e(url('careers/jobs', ['a' => 'alert'])) ?>" class="card shadow-sm"><div class="card-body"><?= csrf_field() ?><h2 class="h6"><i class="bi bi-bell"></i> <?= e(t('Job alerts')) ?></h2>
  <?php foreach ($alerts as $al): ?><div class="d-flex justify-content-between small border-bottom py-1"><span><?= e(trim($al['keywords'] . ' ' . $al['subject'] . ' ' . $al['city'])) ?></span><?= post_button(url('careers/jobs', ['a' => 'alert_delete']), '×', 'btn-link btn-sm p-0 text-danger', '', ['id' => $al['id']]) ?></div><?php endforeach; ?>
  <input class="form-control form-control-sm mt-2 mb-2" name="keywords" placeholder="<?= e(t('Keywords')) ?>" value="<?= e($f['q']) ?>"><div class="d-flex gap-2 mb-2"><input class="form-control form-control-sm" name="subject" placeholder="<?= e(t('Subject')) ?>" value="<?= e($f['subject']) ?>"><input class="form-control form-control-sm" name="city" placeholder="<?= e(t('City')) ?>" value="<?= e($f['city']) ?>"></div><button class="btn btn-sm btn-outline-primary w-100"><?= e(t('Create alert')) ?></button></div></form></div><?php endif; ?>
</div>
<?php if (!$me) { echo '</div>'; public_layout_end(); } else connect_layout_end();
