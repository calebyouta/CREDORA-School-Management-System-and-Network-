<?php
/** Recruiter dashboard: vacancies, pipeline, stages, interviews, AI evidence summaries (CAREER-FR-003, 013..017). */
require_once EDV_ROOT . '/app/modules/connect/_lib.php';
require_once EDV_ROOT . '/app/modules/connect/_messaging.php';
$me = require_pu();
$uid = (int)$me['id'];
$a = action();
$page = one('SELECT ip.*, im.role mrole FROM institution_pages ip JOIN institution_managers im ON im.page_id=ip.id AND im.user_id=? ORDER BY im.role="owner" DESC LIMIT 1', [$uid]);
if (!$page) { connect_layout_start(t('Recruitment')); echo empty_state(t('You do not manage any institution page.'), 'building'); connect_layout_end(); exit; }
$pid = (int)$page['id'];
$planActive = $page['plan_expires'] && $page['plan_expires'] >= date('Y-m-d') ? (string)$page['plan_code'] : '';
$limit = ['recruiter_pack' => 10, 'hiring_partner' => PHP_INT_MAX][$planActive] ?? 1;
$stages = ['submitted', 'received', 'under_review', 'shortlisted', 'interview', 'rejected', 'accepted'];

function my_job(int $id, int $pid): array
{
    $j = one('SELECT * FROM jobs WHERE id=? AND page_id=?', [$id, $pid]);
    if (!$j) { audit('security.job_denied', 'job', $id, 'denied'); abort(404); }
    return $j;
}

function my_application(int $id, int $pid): array
{
    $ap = one('SELECT ap.*, j.title, j.page_id, j.qualifications, j.skills, j.experience_years, j.subject, j.level FROM applications ap JOIN jobs j ON j.id=ap.job_id WHERE ap.id=? AND j.page_id=?', [$id, $pid]);
    if (!$ap) { audit('security.application_denied', 'application', $id, 'denied'); abort(404); }
    return $ap;
}

/** Evidence summary against published criteria (CAREER-FR-017): transparent, no decision, no score-based rejection. */
function evidence_summary(array $ap): string
{
    $uid = (int)$ap['user_id'];
    $p = one('SELECT * FROM teacher_profiles WHERE user_id=?', [$uid]) ?? [];
    $items = all('SELECT section, title, organization, verified FROM profile_items WHERE user_id=?', [$uid]);
    $lines = [];
    $lines[] = t('Subject sought') . ': ' . ($ap['subject'] ?: '—') . ' → ' . t('candidate subjects') . ': ' . ($p['subjects'] ?? '—');
    $lines[] = t('Experience required') . ': ' . (int)$ap['experience_years'] . ' → ' . t('declared') . ': ' . ($p['experience_years'] ?? '—');
    $quals = array_filter(array_map(fn($i) => $i['title'] . ($i['organization'] ? ' (' . $i['organization'] . ')' : ''), array_filter($items, fn($i) => in_array($i['section'], ['education', 'certification'], true))));
    $lines[] = t('Qualifications on profile') . ': ' . ($quals ? implode('; ', $quals) : t('none listed'));
    $skills = array_map('mb_strtolower', array_column(array_filter($items, fn($i) => $i['section'] === 'skill'), 'title'));
    $req = array_filter(array_map(fn($s) => mb_strtolower(trim($s)), explode(',', (string)$ap['skills'])));
    $lines[] = t('Required skills evidenced') . ': ' . (array_intersect($req, $skills) ? implode(', ', array_intersect($req, $skills)) : t('none matched')) . ($req ? ' / ' . implode(', ', $req) : '');
    $verified = count(array_filter($items, fn($i) => $i['verified']));
    $lines[] = t('School-verified records') . ': ' . $verified;
    return implode("\n", $lines) . "\n\n" . t('This summary only lists evidence against the published criteria. It is not a recommendation; the hiring decision is made by your team.');
}

if (is_post()) {
    csrf_check();
    if ($a === 'job_save') {
        $id = int_in('id');
        $d = ['title' => mb_substr((string)post('title'), 0, 200), 'city' => post('city'), 'subject' => post('subject'), 'level' => post('level'), 'employment_type' => in_array(post('employment_type'), ['full_time', 'part_time', 'contract', 'temporary', 'internship'], true) ? post('employment_type') : 'full_time',
            'qualifications' => post('qualifications'), 'experience_years' => max(0, (int)post('experience_years')), 'skills' => mb_substr((string)post('skills'), 0, 255), 'responsibilities' => post('responsibilities'), 'description' => post('description'), 'instructions' => post('instructions'),
            'deadline' => preg_match('/^\d{4}-\d{2}-\d{2}$/', (string)post('deadline')) ? post('deadline') : null, 'salary_min' => post('salary_min') === '' ? null : (int)post('salary_min'), 'salary_max' => post('salary_max') === '' ? null : (int)post('salary_max'), 'allow_resubmission' => post('allow_resubmission') ? 1 : 0, 'updated_at' => date('Y-m-d H:i:s')];
        if (!$d['title'] || !$d['description']) { flash('error', t('Title and description are required.')); back(); }
        if ($id) { my_job($id, $pid); update('jobs', $d, 'id=?', [$id]); }
        else $id = insert('jobs', $d + ['page_id' => $pid, 'posted_by' => $uid, 'status' => 'draft']);
        audit('careers.job_save', 'job', $id);
        flash('success', t('Vacancy saved as draft. Publish it when ready.'));
        redirect(url('careers/manage', ['a' => 'job', 'id' => $id]));
    }
    if ($a === 'job_status') {
        $j = my_job(int_in('id'), $pid);
        $to = post('to');
        if (!in_array($to, ['published', 'paused', 'closed', 'archived'], true)) abort(400);
        if ($to === 'published') {
            if ($page['verification'] !== 'verified') { flash('error', t('Your institution must be verified before publishing vacancies.')); back(); }
            $active = (int) val("SELECT COUNT(*) FROM jobs WHERE page_id=? AND status='published' AND id<>?", [$pid, $j['id']]);
            if ($active >= $limit) { flash('error', t('Your plan allows :n active vacancy(ies). Close one or upgrade to a Recruiter Pack.', ['n' => $limit])); back(); }
        }
        update('jobs', ['status' => $to, 'updated_at' => date('Y-m-d H:i:s')], 'id=?', [$j['id']]);
        audit('careers.job_' . $to, 'job', $j['id']);
        if ($to === 'published' && $j['status'] === 'draft') {
            // Career alerts (CAREER-FR-006)
            foreach (all('SELECT * FROM job_alerts') as $al) {
                $hay = mb_strtolower($j['title'] . ' ' . $j['description'] . ' ' . $j['subject'] . ' ' . $j['city']);
                if (($al['keywords'] && !str_contains($hay, mb_strtolower($al['keywords']))) || ($al['subject'] && !str_contains(mb_strtolower((string)$j['subject']), mb_strtolower($al['subject']))) || ($al['city'] && !str_contains(mb_strtolower((string)$j['city']), mb_strtolower($al['city'])))) continue;
                notify('platform', (int)$al['user_id'], t('New vacancy matching your alert'), $j['title'] . ' — ' . $page['name'], url('careers/jobs', ['a' => 'view', 'id' => $j['id']]), ['email']);
            }
        }
        flash('success', t('Vacancy :s.', ['s' => t($to)]));
        back();
    }
    if ($a === 'feature') {
        $j = my_job(int_in('id'), $pid);
        try { $pp = start_platform_payment($uid, 'featured_job:' . $j['id'], 10000, (string)post('phone')); } catch (Throwable $e) { flash('error', $e->getMessage()); back(); }
        redirect(url('connect/billing', ['a' => 'wait', 'id' => $pp['id']]));
    }
    if ($a === 'stage') {
        $ap = my_application(int_in('id'), $pid);
        $to = post('to');
        if (!in_array($to, $stages, true) || $ap['stage'] === 'withdrawn') abort(400);
        if ($to !== $ap['stage']) {
            $note = mb_substr((string)post('note'), 0, 500);
            tx(function () use ($ap, $to, $note, $uid) {
                update('applications', ['stage' => $to, 'updated_at' => date('Y-m-d H:i:s')], 'id=?', [$ap['id']]);
                insert('application_stage_history', ['application_id' => $ap['id'], 'from_stage' => $ap['stage'], 'to_stage' => $to, 'note' => $note ?: null, 'changed_by' => $uid]);
            });
            // Human decision recorded and the applicant notified according to preferences (CAREER-FR-016)
            notify('platform', (int)$ap['user_id'], t('Application update: :s', ['s' => t(ucfirst(str_replace('_', ' ', $to)))]), $ap['title'] . ($note ? ' — ' . $note : ''), url('careers/applications', ['a' => 'view', 'id' => $ap['id']]), ['email']);
            audit('careers.stage_change', 'application', $ap['id'], 'success', ['from' => $ap['stage'], 'to' => $to]);
        }
        back();
    }
    if ($a === 'interview') {
        $ap = my_application(int_in('id'), $pid);
        $at = strtotime(str_replace('T', ' ', (string)post('scheduled_at')));
        if (!$at) { flash('error', t('Choose a date and time.')); back(); }
        insert('interviews', ['application_id' => $ap['id'], 'scheduled_at' => date('Y-m-d H:i:s', $at), 'timezone' => in_array(post('timezone'), timezone_identifiers_list(), true) ? post('timezone') : 'Africa/Douala', 'mode' => in_array(post('mode'), ['in_person', 'video', 'phone'], true) ? post('mode') : 'in_person', 'location' => mb_substr((string)post('location'), 0, 300), 'notes' => mb_substr((string)post('notes'), 0, 2000), 'created_by' => $uid]);
        if ($ap['stage'] !== 'interview') {
            update('applications', ['stage' => 'interview', 'updated_at' => date('Y-m-d H:i:s')], 'id=?', [$ap['id']]);
            insert('application_stage_history', ['application_id' => $ap['id'], 'from_stage' => $ap['stage'], 'to_stage' => 'interview', 'note' => t('Interview scheduled'), 'changed_by' => $uid]);
        }
        notify('platform', (int)$ap['user_id'], t('Interview invitation'), $ap['title'] . ' — ' . fdate(date('Y-m-d H:i:s', $at), true) . ' (' . post('timezone') . ')', url('careers/applications', ['a' => 'view', 'id' => $ap['id']]), ['email']);
        flash('success', t('Interview scheduled and the applicant was invited.'));
        back();
    }
    if ($a === 'summary') {
        $ap = my_application(int_in('id'), $pid);
        $base = evidence_summary($ap);
        $text = $base;
        if (in_array($planActive, ['recruiter_pack', 'hiring_partner'], true) && ai_enabled()) {
            $r = ai_run('evidence_summary', 'evidence_summary', ['criteria' => $ap['qualifications'] . "\n" . $ap['skills'], 'evidence' => $base, 'summary' => $base], [(string) val('SELECT name FROM platform_users WHERE id=?', [$ap['user_id']])]);
            if ($r['ok']) $text = $r['text'] . "\n\n— " . $r['note'];
        }
        update('applications', ['ai_summary' => $text], 'id=?', [$ap['id']]);
        back();
    }
    if ($a === 'message') {
        $ap = my_application(int_in('id'), $pid);
        $cid = dm_conversation($uid, (int)$ap['user_id'], 'recruitment', (int)$ap['id']);
        if ($body = trim((string)post('body'))) {
            insert('p_messages', ['conversation_id' => $cid, 'user_id' => $uid, 'body' => mb_substr($body, 0, 5000)]);
            update('p_conversations', ['updated_at' => date('Y-m-d H:i:s')], 'id=?', [$cid]);
            notify('platform', (int)$ap['user_id'], t('Message from :p', ['p' => $page['name']]), mb_strimwidth($body, 0, 100, '…'), url('connect/messages', ['a' => 'view', 'id' => $cid]));
        }
        redirect(url('connect/messages', ['a' => 'view', 'id' => $cid]));
    }
}

if ($a === 'form') {
    $j = int_in('id') ? my_job(int_in('id'), $pid) : ['employment_type' => 'full_time', 'city' => $page['city'], 'experience_years' => 0, 'allow_resubmission' => 0];
    connect_layout_start(empty($j['id']) ? t('New vacancy') : t('Edit vacancy'));
    $v = fn($k) => e($j[$k] ?? '');
    ?>
    <form method="post" action="<?= e(url('careers/manage', ['a' => 'job_save'])) ?>" class="card shadow-sm"><div class="card-body row g-3"><?= csrf_field() ?><input type="hidden" name="id" value="<?= (int)($j['id'] ?? 0) ?>">
      <div class="col-md-8"><label class="form-label"><?= e(t('Job title')) ?> *</label><input class="form-control" name="title" required value="<?= $v('title') ?>"></div>
      <div class="col-md-4"><label class="form-label"><?= e(t('Employment type')) ?></label><select class="form-select" name="employment_type"><?= sel(['full_time' => t('Full time'), 'part_time' => t('Part time'), 'contract' => t('Contract'), 'temporary' => t('Temporary'), 'internship' => t('Internship')], $j['employment_type'], false) ?></select></div>
      <div class="col-md-4"><label class="form-label"><?= e(t('Location')) ?></label><input class="form-control" name="city" value="<?= $v('city') ?>"></div>
      <div class="col-md-4"><label class="form-label"><?= e(t('Subject')) ?></label><input class="form-control" name="subject" value="<?= $v('subject') ?>"></div>
      <div class="col-md-4"><label class="form-label"><?= e(t('Level')) ?></label><input class="form-control" name="level" value="<?= $v('level') ?>"></div>
      <div class="col-12"><label class="form-label"><?= e(t('Description')) ?> *</label><textarea class="form-control" name="description" rows="4" required><?= $v('description') ?></textarea></div>
      <div class="col-md-6"><label class="form-label"><?= e(t('Responsibilities')) ?></label><textarea class="form-control" name="responsibilities" rows="3"><?= $v('responsibilities') ?></textarea></div>
      <div class="col-md-6"><label class="form-label"><?= e(t('Qualifications')) ?></label><textarea class="form-control" name="qualifications" rows="3"><?= $v('qualifications') ?></textarea></div>
      <div class="col-md-4"><label class="form-label"><?= e(t('Minimum years of experience')) ?></label><input class="form-control" type="number" min="0" name="experience_years" value="<?= $v('experience_years') ?>"></div>
      <div class="col-md-8"><label class="form-label"><?= e(t('Skills (comma separated)')) ?></label><input class="form-control" name="skills" value="<?= $v('skills') ?>"></div>
      <div class="col-md-4"><label class="form-label"><?= e(t('Salary from (optional, XAF/month)')) ?></label><input class="form-control" type="number" name="salary_min" value="<?= $v('salary_min') ?>"></div>
      <div class="col-md-4"><label class="form-label"><?= e(t('Salary to (optional)')) ?></label><input class="form-control" type="number" name="salary_max" value="<?= $v('salary_max') ?>"></div>
      <div class="col-md-4"><label class="form-label"><?= e(t('Application deadline')) ?></label><input class="form-control" type="date" name="deadline" value="<?= $v('deadline') ?>"></div>
      <div class="col-12"><label class="form-label"><?= e(t('Application instructions')) ?></label><textarea class="form-control" name="instructions" rows="2"><?= $v('instructions') ?></textarea></div>
      <div class="col-12"><div class="form-check"><input class="form-check-input" type="checkbox" name="allow_resubmission" value="1" id="rs"<?= $j['allow_resubmission'] ? ' checked' : '' ?>><label class="form-check-label" for="rs"><?= e(t('Allow candidates to re-apply after rejection or withdrawal')) ?></label></div></div>
      <div class="col-12"><button class="btn btn-primary"><?= e(t('Save')) ?></button></div>
    </div></form>
    <?php
    connect_layout_end();
    exit;
}

if ($a === 'applicant') {
    $ap = my_application(int_in('id'), $pid);
    $cand = one('SELECT u.*, tp.headline, tp.city, tp.photo, tp.subjects, tp.experience_years FROM platform_users u LEFT JOIN teacher_profiles tp ON tp.user_id=u.id WHERE u.id=?', [$ap['user_id']]);
    $hist = all('SELECT h.*, u.name FROM application_stage_history h LEFT JOIN platform_users u ON u.id=h.changed_by WHERE h.application_id=? ORDER BY h.id', [$ap['id']]);
    $iv = all('SELECT * FROM interviews WHERE application_id=? ORDER BY scheduled_at', [$ap['id']]);
    audit('careers.applicant_view', 'application', $ap['id']);
    connect_layout_start($cand['name']);
    echo '<div class="row g-3"><div class="col-lg-7"><div class="card shadow-sm mb-3"><div class="card-body d-flex gap-3">' . avatar($cand['photo'], $cand['name'], 64) . '<div><h1 class="h5 mb-0"><a href="' . e(url('connect/profile', ['id' => $cand['id']])) . '" target="_blank">' . e($cand['name']) . '</a></h1><div>' . e($cand['headline']) . '</div><div class="small text-muted">' . e($cand['city']) . ' · ' . e($cand['subjects']) . ' · ' . e((string)$cand['experience_years']) . ' ' . e(t('years')) . '</div><div class="small">' . e(t('Applied for')) . ' <strong>' . e($ap['title']) . '</strong> · ' . e(fdate($ap['created_at'])) . '</div></div></div></div>';
    echo '<div class="card shadow-sm mb-3"><div class="card-body"><h2 class="h6">' . e(t('Application documents')) . '</h2>';
    if ($ap['cv_kind'] === 'upload' && $ap['cv_file']) echo '<a href="' . e(file_url($ap['cv_file'], 900)) . '"><i class="bi bi-file-earmark-pdf"></i> ' . e(t('Uploaded CV')) . '</a>';
    elseif ($ap['cv_kind'] === 'generated' && $ap['cv_document_id']) echo '<a href="' . e(url('careers/cv', ['a' => 'shared', 'app' => $ap['id']])) . '" target="_blank"><i class="bi bi-file-earmark-person"></i> ' . e(t('CREDORA CV (reviewed by the candidate)')) . '</a>';
    else echo '<a href="' . e(url('connect/profile', ['id' => $cand['id']])) . '" target="_blank"><i class="bi bi-person-vcard"></i> ' . e(t('Professional profile')) . '</a>';
    foreach (json_decode((string)$ap['extra_docs'], true) ?: [] as $d) echo '<div><a href="' . e(file_url($d['path'], 900)) . '"><i class="bi bi-paperclip"></i> ' . e($d['name']) . '</a></div>';
    echo $ap['cover_letter'] ? '<h3 class="h6 mt-3">' . e(t('Cover letter')) . '</h3><div class="small" style="white-space:pre-wrap">' . e($ap['cover_letter']) . '</div>' : '';
    echo '</div></div><div class="card shadow-sm"><div class="card-body"><h2 class="h6"><i class="bi bi-stars"></i> ' . e(t('Evidence summary against published criteria')) . '</h2>' . ($ap['ai_summary'] ? '<div class="small" style="white-space:pre-wrap">' . e($ap['ai_summary']) . '</div>' : '<p class="small text-muted">' . e(t('Generate a neutral summary of the candidate’s evidence against your criteria. It never ranks, rejects or decides.')) . '</p>') . post_button(url('careers/manage', ['a' => 'summary']), e($ap['ai_summary'] ? t('Refresh') : t('Generate summary')), 'btn-sm btn-outline-primary mt-2', '', ['id' => $ap['id']]) . '</div></div></div>';
    echo '<div class="col-lg-5"><div class="card shadow-sm mb-3"><div class="card-body"><h2 class="h6">' . e(t('Stage')) . ' ' . badge($ap['stage']) . '</h2>' . ($ap['stage'] === 'withdrawn' ? '<p class="small text-muted">' . e(t('The candidate withdrew this application.')) . '</p>' : '<form method="post" action="' . e(url('careers/manage', ['a' => 'stage'])) . '">' . csrf_field() . '<input type="hidden" name="id" value="' . (int)$ap['id'] . '"><select class="form-select form-select-sm mb-2" name="to">' . sel(array_combine($stages, array_map(fn($s) => t(ucfirst(str_replace('_', ' ', $s))), $stages)), $ap['stage'], false) . '</select><input class="form-control form-control-sm mb-2" name="note" placeholder="' . e(t('Note to the candidate (optional)')) . '"><button class="btn btn-sm btn-primary w-100">' . e(t('Update stage & notify')) . '</button><div class="x-small text-muted mt-1">' . e(t('Final decisions (accepted / rejected) are always recorded by a person.')) . '</div></form>') . '</div></div>';
    echo '<form method="post" action="' . e(url('careers/manage', ['a' => 'interview'])) . '" class="card shadow-sm mb-3"><div class="card-body">' . csrf_field() . '<input type="hidden" name="id" value="' . (int)$ap['id'] . '"><h2 class="h6">' . e(t('Schedule interview')) . '</h2>';
    foreach ($iv as $x) echo '<div class="small border-bottom py-1">' . e(fdate($x['scheduled_at'], true)) . ' · ' . e(t(ucfirst(str_replace('_', ' ', $x['mode'])))) . ' · ' . e($x['location']) . '</div>';
    echo '<input class="form-control form-control-sm mb-2 mt-2" type="datetime-local" name="scheduled_at" required><div class="d-flex gap-2 mb-2"><select class="form-select form-select-sm" name="mode">' . sel(['in_person' => t('In person'), 'video' => t('Video'), 'phone' => t('Phone')], 'in_person', false) . '</select><input class="form-control form-control-sm" name="timezone" value="Africa/Douala"></div><input class="form-control form-control-sm mb-2" name="location" placeholder="' . e(t('Place or meeting link')) . '"><textarea class="form-control form-control-sm mb-2" name="notes" rows="2" placeholder="' . e(t('Notes for the candidate')) . '"></textarea><button class="btn btn-sm btn-outline-primary w-100">' . e(t('Invite')) . '</button></div></form>';
    echo '<form method="post" action="' . e(url('careers/manage', ['a' => 'message'])) . '" class="card shadow-sm mb-3"><div class="card-body">' . csrf_field() . '<input type="hidden" name="id" value="' . (int)$ap['id'] . '"><h2 class="h6">' . e(t('Message the candidate')) . '</h2><textarea class="form-control form-control-sm mb-2" name="body" rows="2"></textarea><button class="btn btn-sm btn-light w-100"><i class="bi bi-chat-dots"></i> ' . e(t('Send in recruitment context')) . '</button></div></form>';
    echo '<div class="card shadow-sm"><div class="card-body"><h2 class="h6">' . e(t('Stage history')) . '</h2>';
    foreach ($hist as $h) echo '<div class="small border-bottom py-1">' . e(fdate($h['created_at'], true)) . ' · ' . e(t(ucfirst(str_replace('_', ' ', (string)$h['from_stage'])))) . ' → <strong>' . e(t(ucfirst(str_replace('_', ' ', $h['to_stage'])))) . '</strong> · ' . e($h['name'] ?? t('System')) . ($h['note'] ? '<div>' . e($h['note']) . '</div>' : '') . '</div>';
    echo '</div></div></div></div>';
    connect_layout_end();
    exit;
}

if ($a === 'job') {
    $j = my_job(int_in('id'), $pid);
    $f = ['q' => (string)get('q', ''), 'stage' => (string)get('stage', '')];
    $where = 'ap.job_id=?';
    $args = [$j['id']];
    if ($f['q'] !== '') { $where .= ' AND (u.name LIKE ? OR tp.headline LIKE ? OR tp.subjects LIKE ?)'; array_push($args, "%{$f['q']}%", "%{$f['q']}%", "%{$f['q']}%"); }
    $apps = all("SELECT ap.*, u.name, tp.headline, tp.experience_years, tp.photo FROM applications ap JOIN platform_users u ON u.id=ap.user_id LEFT JOIN teacher_profiles tp ON tp.user_id=u.id WHERE $where ORDER BY ap.created_at", $args);
    connect_layout_start($j['title']);
    echo '<div class="d-flex flex-wrap gap-2 align-items-center mb-3">' . badge($j['status']) . '<span class="small text-muted">' . (int)$j['views'] . ' ' . e(t('views')) . ' · ' . count($apps) . ' ' . e(t('applications')) . ($j['featured_until'] >= date('Y-m-d') ? ' · ' . e(t('Featured until')) . ' ' . e(fdate($j['featured_until'])) : '') . '</span><span class="ms-auto d-flex flex-wrap gap-2">';
    echo '<a class="btn btn-sm btn-light" href="' . e(url('careers/manage', ['a' => 'form', 'id' => $j['id']])) . '">' . e(t('Edit')) . '</a>';
    foreach (['published' => 'Publish', 'paused' => 'Pause', 'closed' => 'Close', 'archived' => 'Archive'] as $to => $l) if ($j['status'] !== $to) echo post_button(url('careers/manage', ['a' => 'job_status']), e(t($l)), 'btn-sm ' . ($to === 'published' ? 'btn-success' : 'btn-light'), '', ['id' => $j['id'], 'to' => $to]);
    echo '<a class="btn btn-sm btn-light" href="' . e(url('careers/jobs', ['a' => 'view', 'id' => $j['id']])) . '" target="_blank">' . e(t('Preview')) . '</a></span></div>';
    if ($j['status'] === 'published') echo '<form method="post" action="' . e(url('careers/manage', ['a' => 'feature'])) . '" class="alert alert-warning d-flex flex-wrap gap-2 align-items-center small">' . csrf_field() . '<input type="hidden" name="id" value="' . (int)$j['id'] . '"><i class="bi bi-star"></i> ' . e(t('Feature this vacancy for 30 days (top of search + alert push): 10 000 XAF')) . '<input class="form-control form-control-sm w-auto" name="phone" placeholder="6XXXXXXXX" required value="' . e($me['phone']) . '"><button class="btn btn-sm btn-warning">' . e(t('Feature')) . '</button></form>';
    echo '<form class="d-flex gap-2 mb-3" action="index.php"><input type="hidden" name="r" value="careers/manage"><input type="hidden" name="a" value="job"><input type="hidden" name="id" value="' . (int)$j['id'] . '"><input class="form-control form-control-sm" name="q" value="' . e($f['q']) . '" placeholder="' . e(t('Search applicants by name, headline, subject')) . '"><button class="btn btn-sm btn-outline-primary">' . e(t('Filter')) . '</button></form>';
    echo '<div class="kanban">';
    foreach ($stages as $s) {
        $col = array_filter($apps, fn($x) => $x['stage'] === $s);
        echo '<div class="kanban-col"><div class="small fw-semibold mb-2">' . e(t(ucfirst(str_replace('_', ' ', $s)))) . ' <span class="badge text-bg-light">' . count($col) . '</span></div>';
        foreach ($col as $x) echo '<a class="kanban-card d-block text-decoration-none text-dark" href="' . e(url('careers/manage', ['a' => 'applicant', 'id' => $x['id']])) . '"><div class="d-flex gap-2 align-items-center">' . avatar($x['photo'], $x['name'], 28) . '<strong>' . e($x['name']) . '</strong></div><div class="x-small text-muted text-truncate">' . e($x['headline']) . '</div><div class="x-small">' . e((string)$x['experience_years']) . ' ' . e(t('yrs')) . ' · ' . e(t(ucfirst($x['cv_kind']))) . ' · ' . e(ago($x['created_at'])) . '</div></a>';
        echo '</div>';
    }
    echo '</div>';
    connect_layout_end();
    exit;
}

$jobs = all("SELECT j.*, (SELECT COUNT(*) FROM applications a WHERE a.job_id=j.id) n, (SELECT COUNT(*) FROM applications a WHERE a.job_id=j.id AND a.stage IN ('submitted','received')) new_n FROM jobs j WHERE j.page_id=? AND j.status<>'archived' ORDER BY j.created_at DESC", [$pid]);
$median = val("SELECT AVG(DATEDIFF(h.created_at, a.created_at)) FROM application_stage_history h JOIN applications a ON a.id=h.application_id JOIN jobs j ON j.id=a.job_id WHERE j.page_id=? AND h.to_stage='shortlisted'", [$pid]);
connect_layout_start(t('Recruitment'));
if ($page['verification'] !== 'verified') echo '<div class="alert alert-warning">' . e(t('Your institution is not verified yet. You can prepare drafts; publishing requires verification.')) . ' <a href="' . e(url('careers/institution', ['a' => 'edit'])) . '">' . e(t('Request verification')) . '</a></div>';
echo '<div class="row g-3 mb-3">' . stat_tile(t('Open vacancies'), count(array_filter($jobs, fn($j) => $j['status'] === 'published')) . ' / ' . ($limit === PHP_INT_MAX ? '∞' : $limit), 'briefcase') . stat_tile(t('Applications'), array_sum(array_column($jobs, 'n')), 'people', 'success') . stat_tile(t('New to review'), array_sum(array_column($jobs, 'new_n')), 'inbox', 'warning') . stat_tile(t('Avg. days to shortlist'), $median !== null ? round((float)$median, 1) : '—', 'stopwatch', 'info') . '</div>';
echo '<div class="d-flex justify-content-between mb-2"><span class="small text-muted">' . e(t('Plan')) . ': ' . e($planActive ? t(ucwords(str_replace('_', ' ', $planActive))) : t('Basic (1 active vacancy)')) . ' · <a href="' . e(url('connect/billing')) . '">' . e(t('Upgrade')) . '</a></span><a class="btn btn-sm btn-primary" href="' . e(url('careers/manage', ['a' => 'form'])) . '"><i class="bi bi-plus-lg"></i> ' . e(t('New vacancy')) . '</a></div>';
echo '<div class="card shadow-sm"><div class="list-group list-group-flush">';
foreach ($jobs as $j) echo '<a class="list-group-item list-group-item-action d-flex justify-content-between" href="' . e(url('careers/manage', ['a' => 'job', 'id' => $j['id']])) . '"><span><strong>' . e($j['title']) . '</strong><span class="d-block small text-muted">' . e($j['city']) . ' · ' . e(t('Deadline')) . ' ' . e(fdate($j['deadline'])) . '</span></span><span>' . badge($j['status']) . ' <span class="badge text-bg-light">' . (int)$j['n'] . '</span>' . ($j['new_n'] ? ' <span class="badge text-bg-warning">' . (int)$j['new_n'] . ' ' . e(t('new')) . '</span>' : '') . '</span></a>';
if (!$jobs) echo empty_state(t('No vacancies yet.'), 'briefcase');
echo '</div></div>';
connect_layout_end();
