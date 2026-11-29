<?php
/** Professional profile: view with field-level privacy, edit, sections, export, share (EC-FR-003..008). */
require_once __DIR__ . '/_lib.php';
$me = pu();
$uid = (int)($me['id'] ?? 0);
$a = action();
$sections = ['experience' => 'Work experience', 'education' => 'Education', 'certification' => 'Certificates & qualifications', 'workshop' => 'Workshops & training', 'achievement' => 'Achievements', 'publication' => 'Publications', 'project' => 'Projects', 'reference' => 'References', 'skill' => 'Skills', 'language' => 'Languages', 'portfolio' => 'Portfolio'];

if (is_post()) {
    require_pu(['teacher']);
    csrf_check();
    if ($a === 'save') {
        $vis = [];
        foreach (['public_email', 'public_phone', 'bio', 'experience', 'education', 'reference', 'city'] as $f) $vis[$f] = in_array(post('vis_' . $f), ['public', 'connections', 'private'], true) ? post('vis_' . $f) : 'public';
        $d = ['headline' => mb_substr((string)post('headline'), 0, 200), 'bio' => mb_substr((string)post('bio'), 0, 3000), 'city' => post('city'), 'country' => post('country') ?: 'Cameroon', 'subjects' => mb_substr((string)post('subjects'), 0, 255), 'levels' => mb_substr((string)post('levels'), 0, 255),
            'experience_years' => post('experience_years') === '' ? null : max(0, min(60, (int)post('experience_years'))), 'employment_status' => in_array(post('employment_status'), ['employed', 'seeking', 'freelance', 'student', 'retired'], true) ? post('employment_status') : null,
            'open_to_work' => post('open_to_work') ? 1 : 0, 'website' => filter_var(post('website'), FILTER_VALIDATE_URL) ?: null, 'public_email' => filter_var(post('public_email'), FILTER_VALIDATE_EMAIL) ?: null, 'public_phone' => post('public_phone'), 'visibility' => json_encode($vis)];
        try {
            if ($up = handle_upload('photo', 'avatars', ['jpg', 'jpeg', 'png', 'webp'])) $d['photo'] = $up['path'];
            if ($up = handle_upload('cover', 'covers', ['jpg', 'jpeg', 'png', 'webp'])) $d['cover'] = $up['path'];
        } catch (RuntimeException $e) { flash('error', $e->getMessage()); back(); }
        if (val('SELECT 1 FROM teacher_profiles WHERE user_id=?', [$uid])) update('teacher_profiles', $d, 'user_id=?', [$uid]);
        else insert('teacher_profiles', $d + ['user_id' => $uid]);
        update('platform_users', ['name' => mb_substr((string)post('name'), 0, 160) ?: $me['name']], 'id=?', [$uid]);
        audit('connect.profile_update', 'platform_user', $uid);
        flash('success', t('Profile saved.'));
        redirect(url('connect/profile', ['a' => 'edit']));
    }
    if ($a === 'item_save') {
        $sec = post('section');
        if (!isset($sections[$sec])) abort(400);
        $id = int_in('item_id');
        if ($id && !val('SELECT 1 FROM profile_items WHERE id=? AND user_id=?', [$id, $uid])) abort(403);
        $d = ['section' => $sec, 'title' => mb_substr((string)post('title'), 0, 200), 'organization' => mb_substr((string)post('organization'), 0, 200), 'location' => post('location'), 'start_date' => post('start_date') ?: null, 'end_date' => post('end_date') ?: null, 'is_current' => post('is_current') ? 1 : 0, 'description' => mb_substr((string)post('description'), 0, 3000)];
        if (!$d['title']) { flash('error', t('Title is required.')); back(); }
        try { if ($up = handle_upload('file', 'portfolio')) $d['file_path'] = $up['path']; } catch (RuntimeException $e) { flash('error', $e->getMessage()); back(); }
        if ($id) { $d['verified'] = 0; update('profile_items', $d, 'id=? AND user_id=? AND verified_school_id IS NULL', [$id, $uid]); }
        else insert('profile_items', $d + ['user_id' => $uid]);
        flash('success', t('Saved.'));
        redirect(url('connect/profile', ['a' => 'edit']) . '#sec-' . $sec);
    }
    if ($a === 'item_delete') {
        q('DELETE FROM profile_items WHERE id=? AND user_id=?', [int_in('item_id'), $uid]);
        back();
    }
    if ($a === 'endorse') {
        // Connections can endorse each other's skills (toggle)
        $it = one("SELECT * FROM profile_items WHERE id=? AND section='skill'", [int_in('item_id')]);
        if (!$it || (int)$it['user_id'] === $uid || !is_connected($uid, (int)$it['user_id'])) abort(403);
        if (val('SELECT 1 FROM skill_endorsements WHERE item_id=? AND endorser_id=?', [$it['id'], $uid])) q('DELETE FROM skill_endorsements WHERE item_id=? AND endorser_id=?', [$it['id'], $uid]);
        else {
            insert('skill_endorsements', ['item_id' => $it['id'], 'endorser_id' => $uid]);
            notify('platform', (int)$it['user_id'], t(':n endorsed you for :s', ['n' => $me['name'], 's' => $it['title']]), '', url('connect/profile', ['id' => $it['user_id']]));
        }
        redirect(url('connect/profile', ['id' => $it['user_id']]) . '#sec-skill');
    }
}

if ($a === 'export') {
    $me = require_pu(['teacher']);
    $data = ['account' => ['name' => $me['name'], 'email' => $me['email'], 'phone' => $me['phone'], 'created_at' => $me['created_at']], 'profile' => one('SELECT * FROM teacher_profiles WHERE user_id=?', [$uid]), 'items' => all('SELECT section, title, organization, location, start_date, end_date, is_current, description, verified FROM profile_items WHERE user_id=? ORDER BY section, start_date DESC', [$uid]), 'exported_at' => date(DATE_ATOM)];
    audit('connect.profile_export', 'platform_user', $uid);
    header('Content-Type: application/json; charset=utf-8');
    header('Content-Disposition: attachment; filename="credora-profile.json"');
    echo json_encode($data, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE);
    exit;
}

if ($a === 'edit') {
    $me = require_pu(['teacher']);
    $p = one('SELECT * FROM teacher_profiles WHERE user_id=?', [$uid]) ?? [];
    $vis = json_decode((string)($p['visibility'] ?? ''), true) ?: [];
    $items = all('SELECT * FROM profile_items WHERE user_id=? ORDER BY section, is_current DESC, start_date DESC', [$uid]);
    $comp = profile_completeness($uid);
    $editItem = int_in('item') ? one('SELECT * FROM profile_items WHERE id=? AND user_id=?', [int_in('item'), $uid]) : null;
    connect_layout_start(t('Edit profile'));
    $vsel = fn($f) => '<select class="form-select form-select-sm w-auto" name="vis_' . $f . '" aria-label="' . e(t('Who can see this')) . '">' . sel(['public' => t('Public'), 'connections' => t('Connections'), 'private' => t('Only me')], $vis[$f] ?? (in_array($f, ['public_email', 'public_phone'], true) ? 'connections' : 'public'), false) . '</select>';
    ?>
    <div class="alert alert-light border d-flex justify-content-between align-items-center"><span><?= e(t('Profile strength')) ?>: <strong><?= $comp['percent'] ?>%</strong><?= $comp['missing'] ? ' — ' . e(t('Missing')) . ': ' . e(implode(', ', array_map('t', array_slice($comp['missing'], 0, 4)))) : '' ?></span><a class="btn btn-sm btn-light" href="<?= e(url('connect/profile', ['id' => $uid])) ?>"><?= e(t('View public profile')) ?></a></div>
    <form method="post" enctype="multipart/form-data" action="<?= e(url('connect/profile', ['a' => 'save'])) ?>" class="card shadow-sm mb-3"><div class="card-body row g-3"><?= csrf_field() ?>
      <div class="col-md-6"><label class="form-label"><?= e(t('Full name')) ?></label><input class="form-control" name="name" value="<?= e($me['name']) ?>" required></div>
      <div class="col-md-6"><label class="form-label"><?= e(t('Headline')) ?></label><input class="form-control" name="headline" value="<?= e($p['headline'] ?? '') ?>" placeholder="<?= e(t('e.g. Mathematics teacher · GCE A Level examiner')) ?>"></div>
      <div class="col-12"><label class="form-label d-flex justify-content-between"><?= e(t('Biography')) ?> <?= $vsel('bio') ?></label><textarea class="form-control" name="bio" rows="4"><?= e($p['bio'] ?? '') ?></textarea></div>
      <div class="col-md-4"><label class="form-label d-flex justify-content-between"><?= e(t('City')) ?> <?= $vsel('city') ?></label><input class="form-control" name="city" value="<?= e($p['city'] ?? '') ?>"></div>
      <div class="col-md-4"><label class="form-label"><?= e(t('Country')) ?></label><input class="form-control" name="country" value="<?= e($p['country'] ?? 'Cameroon') ?>"></div>
      <div class="col-md-4"><label class="form-label"><?= e(t('Years of experience')) ?></label><input class="form-control" type="number" min="0" name="experience_years" value="<?= e($p['experience_years'] ?? '') ?>"></div>
      <div class="col-md-6"><label class="form-label"><?= e(t('Subjects (comma separated)')) ?></label><input class="form-control" name="subjects" value="<?= e($p['subjects'] ?? '') ?>"></div>
      <div class="col-md-6"><label class="form-label"><?= e(t('Teaching levels')) ?></label><input class="form-control" name="levels" value="<?= e($p['levels'] ?? '') ?>" placeholder="<?= e(t('e.g. Secondary, High school, University')) ?>"></div>
      <div class="col-md-4"><label class="form-label"><?= e(t('Employment status')) ?></label><select class="form-select" name="employment_status"><?= sel(['employed' => t('Employed'), 'seeking' => t('Seeking a position'), 'freelance' => t('Freelance / tutor'), 'student' => t('Student teacher'), 'retired' => t('Retired')], $p['employment_status'] ?? '') ?></select></div>
      <div class="col-md-4"><div class="form-check mt-4"><input class="form-check-input" type="checkbox" name="open_to_work" value="1" id="otw"<?= !empty($p['open_to_work']) ? ' checked' : '' ?>><label class="form-check-label" for="otw"><?= e(t('Open to work')) ?></label></div></div>
      <div class="col-md-4"><label class="form-label"><?= e(t('Website')) ?></label><input class="form-control" name="website" value="<?= e($p['website'] ?? '') ?>"></div>
      <div class="col-md-6"><label class="form-label d-flex justify-content-between"><?= e(t('Contact email')) ?> <?= $vsel('public_email') ?></label><input class="form-control" type="email" name="public_email" value="<?= e($p['public_email'] ?? '') ?>"></div>
      <div class="col-md-6"><label class="form-label d-flex justify-content-between"><?= e(t('Contact phone')) ?> <?= $vsel('public_phone') ?></label><input class="form-control" name="public_phone" value="<?= e($p['public_phone'] ?? '') ?>"></div>
      <div class="col-md-6"><label class="form-label"><?= e(t('Profile photo')) ?></label><input class="form-control" type="file" name="photo" accept="image/*"></div>
      <div class="col-md-6"><label class="form-label"><?= e(t('Cover image')) ?></label><input class="form-control" type="file" name="cover" accept="image/*"></div>
      <div class="col-12 small text-muted"><?= e(t('Section visibility:')) ?> <?= e(t('Experience')) ?> <?= $vsel('experience') ?> <?= e(t('Education')) ?> <?= $vsel('education') ?> <?= e(t('References')) ?> <?= $vsel('reference') ?></div>
      <div class="col-12"><button class="btn btn-primary"><?= e(t('Save profile')) ?></button></div>
    </div></form>
    <?php foreach ($sections as $sec => $label): $its = array_filter($items, fn($i) => $i['section'] === $sec); ?>
      <div class="card shadow-sm mb-3" id="sec-<?= $sec ?>"><div class="card-body"><h2 class="h6"><?= e(t($label)) ?></h2>
        <?php foreach ($its as $i): ?><div class="d-flex justify-content-between border-bottom py-1"><span><strong><?= e($i['title']) ?></strong><?= $i['organization'] ? ' · ' . e($i['organization']) : '' ?><?= $i['verified'] ? ' <span class="badge badge-verified"><i class="bi bi-patch-check"></i> ' . e(t('Verified by school')) . '</span>' : '' ?><span class="small text-muted"> <?= e($i['start_date'] ? date('Y', strtotime($i['start_date'])) : '') ?><?= $i['is_current'] ? '–' . e(t('present')) : ($i['end_date'] ? '–' . date('Y', strtotime($i['end_date'])) : '') ?></span></span>
          <span class="text-nowrap"><?php if (!$i['verified_school_id']): ?><a class="btn btn-sm btn-light" href="<?= e(url('connect/profile', ['a' => 'edit', 'item' => $i['id']])) ?>#sec-<?= $sec ?>"><i class="bi bi-pencil"></i></a><?php endif; ?> <?= post_button(url('connect/profile', ['a' => 'item_delete']), '<i class="bi bi-trash"></i>', 'btn-sm btn-light text-danger', t('Delete?'), ['item_id' => $i['id']]) ?></span></div><?php endforeach; ?>
        <?php $ei = $editItem && $editItem['section'] === $sec ? $editItem : []; ?>
        <form method="post" enctype="multipart/form-data" action="<?= e(url('connect/profile', ['a' => 'item_save'])) ?>" class="row g-2 mt-1"><?= csrf_field() ?><input type="hidden" name="section" value="<?= $sec ?>"><input type="hidden" name="item_id" value="<?= (int)($ei['id'] ?? 0) ?>">
          <div class="col-md-4"><input class="form-control form-control-sm" name="title" placeholder="<?= e(in_array($sec, ['skill', 'language'], true) ? t('Name') : t('Title / role / degree')) ?>" value="<?= e($ei['title'] ?? '') ?>" required></div>
          <?php if (!in_array($sec, ['skill', 'language'], true)): ?>
          <div class="col-md-4"><input class="form-control form-control-sm" name="organization" placeholder="<?= e(t('Institution / organisation')) ?>" value="<?= e($ei['organization'] ?? '') ?>"></div>
          <div class="col-md-2"><input class="form-control form-control-sm" type="date" name="start_date" value="<?= e($ei['start_date'] ?? '') ?>" aria-label="<?= e(t('Start date')) ?>"></div>
          <div class="col-md-2"><input class="form-control form-control-sm" type="date" name="end_date" value="<?= e($ei['end_date'] ?? '') ?>" aria-label="<?= e(t('End date')) ?>"></div>
          <div class="col-md-8"><textarea class="form-control form-control-sm" name="description" rows="1" placeholder="<?= e(t('Description')) ?>"><?= e($ei['description'] ?? '') ?></textarea></div>
          <div class="col-md-2"><input class="form-control form-control-sm" type="file" name="file" aria-label="<?= e(t('Evidence file')) ?>"></div>
          <div class="col-md-1"><div class="form-check"><input class="form-check-input" type="checkbox" name="is_current" value="1" id="c<?= $sec ?>"<?= !empty($ei['is_current']) ? ' checked' : '' ?>><label class="form-check-label small" for="c<?= $sec ?>"><?= e(t('Current')) ?></label></div></div>
          <?php else: ?><div class="col-md-6"><input class="form-control form-control-sm" name="description" placeholder="<?= e($sec === 'language' ? t('Level, e.g. Fluent') : t('Level (optional)')) ?>" value="<?= e($ei['description'] ?? '') ?>"></div><?php endif; ?>
          <div class="col-md-1"><button class="btn btn-sm btn-outline-primary w-100"><?= $ei ? '<i class="bi bi-check"></i>' : '<i class="bi bi-plus"></i>' ?></button></div>
        </form>
      </div></div>
    <?php endforeach; ?>
    <div class="d-flex gap-2"><a class="btn btn-light" href="<?= e(url('connect/profile', ['a' => 'export'])) ?>"><i class="bi bi-download"></i> <?= e(t('Export my data (JSON)')) ?></a><a class="btn btn-light" href="<?= e(url('careers/cv')) ?>"><i class="bi bi-file-earmark-person"></i> <?= e(t('Generate a CV')) ?></a></div>
    <?php
    connect_layout_end();
    exit;
}

// View profile
$id = int_in('id') ?: $uid;
$user = one('SELECT * FROM platform_users WHERE id=? AND status="active"', [$id]);
if (!$user) abort(404);
if ($user['type'] === 'institution') { $pg = one('SELECT slug FROM institution_pages WHERE owner_id=?', [$id]); redirect(url('careers/institution', ['slug' => $pg['slug'] ?? ''])); }
if ($uid && $uid !== $id && is_blocked_between($uid, $id)) abort(404);
$p = one('SELECT * FROM teacher_profiles WHERE user_id=?', [$id]) ?? ['user_id' => $id];
if ($uid !== $id) {
    q('UPDATE teacher_profiles SET profile_views=profile_views+1 WHERE user_id=?', [$id]);
    if ($uid) insert('profile_view_log', ['profile_id' => $id, 'viewer_id' => $uid]);
}
$items = all('SELECT * FROM profile_items WHERE user_id=? ORDER BY section, is_current DESC, start_date DESC', [$id]);
$posts = $uid ? all('SELECT p.* FROM posts p WHERE p.user_id=? AND p.group_id IS NULL AND p.status="active" AND (p.visibility="public" OR ?=p.user_id OR ?) ORDER BY p.created_at DESC LIMIT 5', [$id, $uid, $uid && is_connected($uid, $id) ? 1 : 0]) : [];
$nConn = count(connection_ids($id));
$nFollowers = (int) val('SELECT COUNT(*) FROM follows WHERE followee_id=?', [$id]);
$req = $uid ? one('SELECT * FROM connection_requests WHERE (from_id=? AND to_id=?) OR (from_id=? AND to_id=?) ORDER BY id DESC LIMIT 1', [$uid, $id, $id, $uid]) : null;
connect_layout_start($user['name']);
?>
<div class="card shadow-sm mb-3"><div class="profile-cover" style="<?= !empty($p['cover']) ? 'background-image:url(' . e(file_url($p['cover'])) . ')' : '' ?>"></div><div class="card-body pt-0">
  <span class="profile-avatar"><?= avatar($p['photo'] ?? null, $user['name'], 96) ?></span>
  <div class="d-flex flex-wrap justify-content-between gap-2">
    <div><h1 class="h4 mb-0"><?= e($user['name']) ?><?= user_badge($user) ?></h1><div><?= e($p['headline'] ?? '') ?></div>
      <div class="small text-muted"><?= can_view_field($p, 'city', $uid) ? e(trim(($p['city'] ?? '') . ', ' . ($p['country'] ?? ''), ', ')) . ' · ' : '' ?><?= $nConn ?> <?= e(t('connections')) ?> · <?= $nFollowers ?> <?= e(t('followers')) ?><?= !empty($p['open_to_work']) ? ' · <span class="text-success fw-semibold">' . e(t('Open to work')) . '</span>' : '' ?></div></div>
    <div class="d-flex flex-wrap gap-2 align-items-start">
      <?php if ($uid === $id): ?>
        <a class="btn btn-sm btn-primary" href="<?= e(url('connect/profile', ['a' => 'edit'])) ?>"><i class="bi bi-pencil"></i> <?= e(t('Edit profile')) ?></a>
        <button class="btn btn-sm btn-light" data-copy="<?= e(base_url(url('connect/profile', ['id' => $id]))) ?>"><i class="bi bi-share"></i> <?= e(t('Copy link')) ?></button>
        <button class="btn btn-sm btn-light" onclick="print()"><i class="bi bi-printer"></i></button>
      <?php elseif ($uid): ?>
        <?php if (!$req || in_array($req['status'], ['rejected', 'removed'], true)): ?><?= post_button(url('connect/network', ['a' => 'connect']), '<i class="bi bi-person-plus"></i> ' . e(t('Connect')), 'btn-sm btn-primary', '', ['id' => $id]) ?>
        <?php elseif ($req['status'] === 'pending' && (int)$req['to_id'] === $uid): ?><?= post_button(url('connect/network', ['a' => 'accept']), e(t('Accept request')), 'btn-sm btn-success', '', ['req' => $req['id']]) ?>
        <?php elseif ($req['status'] === 'pending'): ?><span class="btn btn-sm btn-light disabled"><?= e(t('Request sent')) ?></span>
        <?php else: ?><span class="btn btn-sm btn-light disabled"><i class="bi bi-people"></i> <?= e(t('Connected')) ?></span><?php endif; ?>
        <?= post_button(url('connect/network', ['a' => 'follow']), e(is_following($uid, $id) ? t('Unfollow') : t('Follow')), 'btn-sm btn-outline-primary', '', ['id' => $id]) ?>
        <a class="btn btn-sm btn-outline-primary" href="<?= e(url('connect/messages', ['a' => 'start', 'to' => $id])) ?>"><i class="bi bi-chat-dots"></i> <?= e(t('Message')) ?></a>
        <div class="dropdown"><button class="btn btn-sm btn-light" data-bs-toggle="dropdown" aria-label="<?= e(t('More')) ?>"><i class="bi bi-three-dots"></i></button><ul class="dropdown-menu dropdown-menu-end"><li><?= post_button(url('connect/network', ['a' => 'block']), e(t('Block')), 'dropdown-item text-danger', t('Block this account?'), ['id' => $id]) ?></li><li><a class="dropdown-item" href="<?= e(url('connect/post', ['a' => 'report', 'type' => 'user', 'id' => $id])) ?>"><?= e(t('Report')) ?></a></li></ul></div>
      <?php else: ?><a class="btn btn-sm btn-primary" href="<?= e(url('connect/auth')) ?>"><?= e(t('Sign in to connect')) ?></a><?php endif; ?>
    </div>
  </div>
  <?php if (!empty($p['subjects'])): ?><div class="mt-2"><?php foreach (array_filter(array_map('trim', explode(',', $p['subjects']))) as $s): ?><span class="chip"><?= e($s) ?></span><?php endforeach; ?><?php foreach (array_filter(array_map('trim', explode(',', (string)($p['levels'] ?? '')))) as $s): ?><span class="chip bg-teal text-white"><?= e($s) ?></span><?php endforeach; ?></div><?php endif; ?>
  <?php $contact = []; if (!empty($p['public_email']) && can_view_field($p, 'public_email', $uid)) $contact[] = '<i class="bi bi-envelope"></i> ' . e($p['public_email']); if (!empty($p['public_phone']) && can_view_field($p, 'public_phone', $uid)) $contact[] = '<i class="bi bi-telephone"></i> ' . e($p['public_phone']); if (!empty($p['website'])) $contact[] = '<a href="' . e($p['website']) . '" rel="nofollow noopener" target="_blank"><i class="bi bi-globe"></i> ' . e(parse_url($p['website'], PHP_URL_HOST)) . '</a>'; ?>
  <?php if ($contact): ?><div class="small mt-2"><?= implode(' · ', $contact) ?></div><?php endif; ?>
</div></div>
<?php if (!empty($p['bio']) && can_view_field($p, 'bio', $uid)): ?><div class="card shadow-sm mb-3"><div class="card-body"><h2 class="h6"><?= e(t('About')) ?></h2><div style="white-space:pre-wrap"><?= e($p['bio']) ?></div></div></div><?php endif; ?>
<?php foreach ($sections as $sec => $label):
    $its = array_filter($items, fn($i) => $i['section'] === $sec);
    if (!$its) continue;
    if (in_array($sec, ['experience', 'education', 'reference'], true) && !can_view_field($p, $sec, $uid)) continue; ?>
  <div class="card shadow-sm mb-3" id="sec-<?= $sec ?>"><div class="card-body"><h2 class="h6"><?= e(t($label)) ?></h2>
  <?php if ($sec === 'skill'): $canEndorse = $uid && $uid !== $id && is_connected($uid, $id); ?>
    <div class="cx-skills"><?php foreach ($its as $i): $ends = all('SELECT u.id, u.name FROM skill_endorsements se JOIN platform_users u ON u.id=se.endorser_id WHERE se.item_id=? ORDER BY se.created_at DESC', [$i['id']]); $mineE = in_array($uid, array_map('intval', array_column($ends, 'id')), true); ?>
      <div class="cx-skill"><div><strong><?= e($i['title']) ?></strong><?= $i['description'] ? ' <span class="text-muted small">· ' . e($i['description']) . '</span>' : '' ?>
        <?php if ($ends): ?><div class="x-small text-muted" title="<?= e(implode(', ', array_column($ends, 'name'))) ?>"><i class="bi bi-hand-thumbs-up-fill text-primary"></i> <?= e(t(':n endorsement(s)', ['n' => count($ends)])) ?> · <?= e(implode(', ', array_slice(array_map(fn($x) => explode(' ', $x)[0], array_column($ends, 'name')), 0, 3))) ?></div><?php endif; ?></div>
        <?php if ($canEndorse): ?><?= post_button(url('connect/profile', ['a' => 'endorse']), $mineE ? '<i class="bi bi-check2"></i> ' . e(t('Endorsed')) : '<i class="bi bi-plus-lg"></i> ' . e(t('Endorse')), 'btn-sm ' . ($mineE ? 'cx-btn-grey' : 'btn-outline-primary'), '', ['item_id' => $i['id']]) ?><?php endif; ?>
      </div>
    <?php endforeach; ?></div>
  <?php elseif ($sec === 'language'): foreach ($its as $i): ?><span class="chip"><?= e($i['title']) ?><?= $i['description'] ? ' · ' . e($i['description']) : '' ?></span><?php endforeach; else: foreach ($its as $i): ?>
    <div class="border-bottom py-2"><strong><?= e($i['title']) ?></strong><?= $i['verified'] ? ' <span class="badge badge-verified"><i class="bi bi-patch-check"></i> ' . e(t('Verified by school')) . '</span>' : ($sec === 'experience' ? ' <span class="badge text-bg-light">' . e(t('Self-declared')) . '</span>' : '') ?><div class="small"><?= e($i['organization']) ?><?= $i['location'] ? ' · ' . e($i['location']) : '' ?></div><div class="small text-muted"><?= e($i['start_date'] ? fdate($i['start_date']) : '') ?><?= $i['is_current'] ? ' – ' . e(t('present')) : ($i['end_date'] ? ' – ' . e(fdate($i['end_date'])) : '') ?></div><?php if ($i['description']): ?><div class="small" style="white-space:pre-wrap"><?= e($i['description']) ?></div><?php endif; ?><?php if ($i['file_path'] && $uid): ?><a class="small" href="<?= e(file_url($i['file_path'])) ?>"><i class="bi bi-paperclip"></i> <?= e(t('Evidence')) ?></a><?php endif; ?></div>
  <?php endforeach; endif; ?></div></div>
<?php endforeach; ?>
<?php if ($uid === $id && teacher_plan_has($user, 'who_viewed')): $viewers = all('SELECT DISTINCT u.id, u.name, MAX(l.created_at) t FROM profile_view_log l JOIN platform_users u ON u.id=l.viewer_id WHERE l.profile_id=? GROUP BY u.id ORDER BY t DESC LIMIT 10', [$id]); ?>
  <div class="card shadow-sm mb-3"><div class="card-body"><h2 class="h6"><?= e(t('Who viewed your profile')) ?></h2><?php foreach ($viewers as $v): ?><a class="chip" href="<?= e(url('connect/profile', ['id' => $v['id']])) ?>"><?= e($v['name']) ?></a><?php endforeach; if (!$viewers) echo '<span class="small text-muted">' . e(t('No visits yet.')) . '</span>'; ?></div></div>
<?php elseif ($uid === $id): ?>
  <div class="alert alert-light border small"><?= e(t(':n profile views.', ['n' => (int)($p['profile_views'] ?? 0)])) ?> <a href="<?= e(url('connect/billing')) ?>"><?= e(t('See who viewed your profile with Connect Pro')) ?></a></div>
<?php endif; ?>
<?php if ($posts): ?><h2 class="h6 mt-3"><?= e(t('Recent activity')) ?></h2><?php foreach ($posts as $po) echo render_post($po); endif; ?>
<?php connect_layout_end();
