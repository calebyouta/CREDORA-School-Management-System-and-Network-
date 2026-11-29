<?php
/** Institution pages, managers and verification (CAREER-FR-001/002, EC-FR-002). */
require_once EDV_ROOT . '/app/modules/connect/_lib.php';
$me = pu();
$uid = (int)($me['id'] ?? 0);
$a = action();

function my_page(int $uid): ?array
{
    return one('SELECT ip.*, im.role mrole FROM institution_pages ip JOIN institution_managers im ON im.page_id=ip.id AND im.user_id=? ORDER BY im.role="owner" DESC LIMIT 1', [$uid]);
}

if (is_post()) {
    require_pu();
    csrf_check();
    if ($a === 'follow') {
        $pid = int_in('id');
        if (val('SELECT 1 FROM institution_followers WHERE page_id=? AND user_id=?', [$pid, $uid])) q('DELETE FROM institution_followers WHERE page_id=? AND user_id=?', [$pid, $uid]);
        else insert('institution_followers', ['page_id' => $pid, 'user_id' => $uid]);
        back();
    }
    $page = my_page($uid);
    if (!$page) abort(403);
    if ($a === 'save') {
        $d = ['name' => mb_substr((string)post('name'), 0, 160), 'description' => mb_substr((string)post('description'), 0, 5000), 'type' => mb_substr((string)post('type'), 0, 60), 'levels' => mb_substr((string)post('levels'), 0, 255), 'subjects' => mb_substr((string)post('subjects'), 0, 255), 'city' => post('city'), 'address' => post('address'), 'website' => filter_var(post('website'), FILTER_VALIDATE_URL) ?: null, 'email' => filter_var(post('email'), FILTER_VALIDATE_EMAIL) ?: null, 'phone' => post('phone')];
        try {
            if ($up = handle_upload('logo', 'logos', ['png', 'jpg', 'jpeg', 'webp'])) $d['logo'] = $up['path'];
            if ($up = handle_upload('cover', 'covers', ['png', 'jpg', 'jpeg', 'webp'])) $d['cover'] = $up['path'];
        } catch (RuntimeException $e) { flash('error', $e->getMessage()); back(); }
        // Material identity changes on a verified page require re-verification
        if ($page['verification'] === 'verified' && mb_strtolower($d['name']) !== mb_strtolower($page['name'])) { $d['verification'] = 'pending'; insert('verification_cases', ['page_id' => $page['id'], 'submitted_by' => $uid, 'evidence' => 'Name changed from "' . $page['name'] . '" to "' . $d['name'] . '"']); }
        update('institution_pages', $d, 'id=?', [$page['id']]);
        update('platform_users', ['name' => $d['name']], 'id=?', [$page['owner_id']]);
        audit('careers.institution_update', 'institution_page', $page['id']);
        flash('success', t('Institution page saved.'));
        redirect(url('careers/institution', ['a' => 'edit']));
    }
    if ($a === 'verify') {
        if (in_array($page['verification'], ['pending', 'verified'], true)) back();
        $file = null;
        try { $up = handle_upload('evidence_file', 'verification', ['pdf', 'jpg', 'jpeg', 'png']); $file = $up['path'] ?? null; } catch (RuntimeException $e) { flash('error', $e->getMessage()); back(); }
        if (!$file || !post('evidence')) { flash('error', t('Describe your evidence and attach a document (authorisation, registration certificate…).')); back(); }
        $cid = insert('verification_cases', ['page_id' => $page['id'], 'submitted_by' => $uid, 'evidence' => mb_substr((string)post('evidence'), 0, 3000), 'file_path' => $file]);
        update('institution_pages', ['verification' => 'pending'], 'id=?', [$page['id']]);
        audit('careers.verification_requested', 'verification_case', $cid);
        flash('success', t('Verification request submitted. You will be notified of the decision.'));
        back();
    }
    if ($a === 'manager_add' || $a === 'manager_remove') {
        if ($page['mrole'] !== 'owner') abort(403);
        if ($a === 'manager_remove') { q('DELETE FROM institution_managers WHERE page_id=? AND user_id=? AND role<>"owner"', [$page['id'], int_in('user')]); back(); }
        $u = one('SELECT * FROM platform_users WHERE email=? AND status="active"', [strtolower((string)post('email'))]);
        if (!$u) { flash('error', t('No CREDORA account with that email.')); back(); }
        $seats = ['recruiter_pack' => 3, 'hiring_partner' => 50][$page['plan_expires'] && $page['plan_expires'] >= date('Y-m-d') ? (string)$page['plan_code'] : ''] ?? 1;
        if ((int) val("SELECT COUNT(*) FROM institution_managers WHERE page_id=? AND role='recruiter'", [$page['id']]) >= $seats) { flash('error', t('Your plan includes :n recruiter seat(s). Upgrade for more.', ['n' => $seats])); back(); }
        q('INSERT IGNORE INTO institution_managers (page_id, user_id, role) VALUES (?,?,?)', [$page['id'], $u['id'], post('role') === 'manager' ? 'manager' : 'recruiter']);
        notify('platform', (int)$u['id'], t('You were added to :p', ['p' => $page['name']]), '', url('careers/manage'));
        audit('careers.manager_added', 'institution_page', $page['id'], 'success', ['user' => $u['id']]);
        back();
    }
}

if ($a === 'edit') {
    $me = require_pu();
    $page = my_page($uid);
    if (!$page) { connect_layout_start(t('Institution Page')); echo empty_state(t('This account does not manage a school page. Schools recruit through a school account created by CREDORA — contact us to set one up.'), 'building'); connect_layout_end(); exit; }
    $cases = all('SELECT * FROM verification_cases WHERE page_id=? ORDER BY created_at DESC', [$page['id']]);
    $managers = all('SELECT im.*, u.name, u.email FROM institution_managers im JOIN platform_users u ON u.id=im.user_id WHERE im.page_id=?', [$page['id']]);
    connect_layout_start(t('Institution Page'));
    ?>
    <div class="alert <?= $page['verification'] === 'verified' ? 'alert-success' : 'alert-warning' ?> d-flex justify-content-between align-items-center"><span><?= e(t('Verification')) ?>: <strong><?= e(t(ucfirst($page['verification']))) ?></strong><?= $page['verification'] !== 'verified' ? ' — ' . e(t('Only verified schools can publish vacancies.')) : '' ?></span><a class="btn btn-sm btn-light" href="<?= e(url('careers/institution', ['slug' => $page['slug']])) ?>"><?= e(t('View public page')) ?></a></div>
    <div class="row g-3"><div class="col-lg-8"><form method="post" enctype="multipart/form-data" action="<?= e(url('careers/institution', ['a' => 'save'])) ?>" class="card shadow-sm"><div class="card-body row g-3"><?= csrf_field() ?>
      <div class="col-md-8"><label class="form-label"><?= e(t('Institution name')) ?></label><input class="form-control" name="name" value="<?= e($page['name']) ?>" required></div>
      <div class="col-md-4"><label class="form-label"><?= e(t('Type')) ?></label><input class="form-control" name="type" value="<?= e($page['type']) ?>" placeholder="<?= e(t('Private, mission, public…')) ?>"></div>
      <div class="col-12"><label class="form-label"><?= e(t('Description')) ?></label><textarea class="form-control" name="description" rows="4"><?= e($page['description']) ?></textarea></div>
      <div class="col-md-6"><label class="form-label"><?= e(t('Levels')) ?></label><input class="form-control" name="levels" value="<?= e($page['levels']) ?>"></div>
      <div class="col-md-6"><label class="form-label"><?= e(t('Subjects')) ?></label><input class="form-control" name="subjects" value="<?= e($page['subjects']) ?>"></div>
      <div class="col-md-4"><label class="form-label"><?= e(t('City')) ?></label><input class="form-control" name="city" value="<?= e($page['city']) ?>"></div>
      <div class="col-md-8"><label class="form-label"><?= e(t('Address')) ?></label><input class="form-control" name="address" value="<?= e($page['address']) ?>"></div>
      <div class="col-md-4"><label class="form-label"><?= e(t('Website')) ?></label><input class="form-control" name="website" value="<?= e($page['website']) ?>"></div>
      <div class="col-md-4"><label class="form-label"><?= e(t('Email')) ?></label><input class="form-control" name="email" value="<?= e($page['email']) ?>"></div>
      <div class="col-md-4"><label class="form-label"><?= e(t('Phone')) ?></label><input class="form-control" name="phone" value="<?= e($page['phone']) ?>"></div>
      <div class="col-md-6"><label class="form-label"><?= e(t('Logo')) ?></label><input class="form-control" type="file" name="logo" accept="image/*"></div>
      <div class="col-md-6"><label class="form-label"><?= e(t('Cover image')) ?></label><input class="form-control" type="file" name="cover" accept="image/*"></div>
      <div class="col-12"><button class="btn btn-primary"><?= e(t('Save')) ?></button></div></div></form></div>
    <div class="col-lg-4">
      <?php if (in_array($page['verification'], ['unverified', 'rejected'], true)): ?>
      <form method="post" enctype="multipart/form-data" action="<?= e(url('careers/institution', ['a' => 'verify'])) ?>" class="card shadow-sm mb-3"><div class="card-body"><?= csrf_field() ?><h2 class="h6"><?= e(t('Request verification')) ?></h2><textarea class="form-control form-control-sm mb-2" name="evidence" rows="3" placeholder="<?= e(t('Authorisation number, ministry, contact for confirmation…')) ?>" required></textarea><input class="form-control form-control-sm mb-2" type="file" name="evidence_file" required><button class="btn btn-sm btn-primary w-100"><?= e(t('Submit evidence')) ?></button></div></form>
      <?php endif; ?>
      <div class="card shadow-sm mb-3"><div class="card-body"><h2 class="h6"><?= e(t('Verification history')) ?></h2><?php foreach ($cases as $c): ?><div class="small border-bottom py-1"><?= e(fdate($c['created_at'])) ?> <?= badge($c['status']) ?> <?= e($c['review_note']) ?></div><?php endforeach; if (!$cases) echo '<span class="small text-muted">—</span>'; ?></div></div>
      <div class="card shadow-sm"><div class="card-body"><h2 class="h6"><?= e(t('Page managers & recruiters')) ?></h2>
        <?php foreach ($managers as $m): ?><div class="d-flex justify-content-between small py-1"><span><?= e($m['name']) ?> <span class="chip"><?= e(t(ucfirst($m['role']))) ?></span></span><?php if ($m['role'] !== 'owner' && $page['mrole'] === 'owner'): ?><?= post_button(url('careers/institution', ['a' => 'manager_remove']), '×', 'btn-link btn-sm p-0 text-danger', '', ['user' => $m['user_id']]) ?><?php endif; ?></div><?php endforeach; ?>
        <?php if ($page['mrole'] === 'owner'): ?><form method="post" action="<?= e(url('careers/institution', ['a' => 'manager_add'])) ?>" class="mt-2"><?= csrf_field() ?><input class="form-control form-control-sm mb-2" type="email" name="email" placeholder="<?= e(t('Email of an CREDORA account')) ?>" required><div class="d-flex gap-2"><select class="form-select form-select-sm" name="role"><option value="recruiter"><?= e(t('Recruiter')) ?></option><option value="manager"><?= e(t('Page manager')) ?></option></select><button class="btn btn-sm btn-outline-primary"><?= e(t('Add')) ?></button></div></form><?php endif; ?>
      </div></div>
    </div></div>
    <?php
    connect_layout_end();
    exit;
}

$slug = (string)get('slug', '');
$page = $slug !== '' ? one('SELECT * FROM institution_pages WHERE slug=?', [$slug]) : ($uid ? my_page($uid) : null);
if (!$page) { if ($uid && $me['type'] === 'institution') redirect(url('careers/institution', ['a' => 'edit'])); abort(404); }
$jobs = all("SELECT * FROM jobs WHERE page_id=? AND status='published' AND (deadline IS NULL OR deadline>=CURDATE()) ORDER BY created_at DESC", [$page['id']]);
$followers = (int) val('SELECT COUNT(*) FROM institution_followers WHERE page_id=?', [$page['id']]);
$posts = all("SELECT p.* FROM posts p WHERE p.user_id=? AND p.status='active' AND p.visibility='public' AND p.group_id IS NULL ORDER BY p.created_at DESC LIMIT 5", [$page['owner_id']]);
$me ? connect_layout_start($page['name']) : public_layout_start($page['name']);
if (!$me) echo '<div class="container py-4">';
echo '<div class="card shadow-sm mb-3"><div class="profile-cover" style="' . ($page['cover'] ? 'background-image:url(' . e(file_url($page['cover'])) . ')' : '') . '"></div><div class="card-body pt-0"><span class="profile-avatar">' . avatar($page['logo'], $page['name'], 96) . '</span><div class="d-flex flex-wrap justify-content-between gap-2"><div><h1 class="h4 mb-0">' . e($page['name']) . ($page['verification'] === 'verified' ? ' <span class="badge badge-verified"><i class="bi bi-patch-check"></i> ' . e(t('Verified school')) . '</span>' : '') . '</h1><div class="small text-muted">' . e($page['type']) . ' · ' . e($page['city']) . ' · ' . $followers . ' ' . e(t('followers')) . '</div></div>';
if ($me) echo '<div>' . post_button(url('careers/institution', ['a' => 'follow']), e(val('SELECT 1 FROM institution_followers WHERE page_id=? AND user_id=?', [$page['id'], $uid]) ? t('Following') : t('Follow')), 'btn-sm btn-outline-primary', '', ['id' => $page['id']]) . '</div>';
echo '</div><p class="mt-2" style="white-space:pre-wrap">' . e($page['description']) . '</p><div class="small">' . ($page['levels'] ? '<strong>' . e(t('Levels')) . ':</strong> ' . e($page['levels']) . ' · ' : '') . ($page['subjects'] ? '<strong>' . e(t('Subjects')) . ':</strong> ' . e($page['subjects']) : '') . '</div><div class="small mt-1">' . ($page['website'] ? '<a href="' . e($page['website']) . '" target="_blank" rel="noopener nofollow"><i class="bi bi-globe"></i> ' . e(parse_url($page['website'], PHP_URL_HOST)) . '</a> · ' : '') . ($page['email'] ? '<i class="bi bi-envelope"></i> ' . e($page['email']) . ' · ' : '') . ($page['phone'] ? '<i class="bi bi-telephone"></i> ' . e($page['phone']) : '') . '</div></div></div>';
echo '<div class="card shadow-sm mb-3"><div class="card-body"><h2 class="h6">' . e(t('Open vacancies')) . '</h2>';
foreach ($jobs as $j) echo '<div class="border-bottom py-2"><a href="' . e(url('careers/jobs', ['a' => 'view', 'id' => $j['id']])) . '">' . e($j['title']) . '</a> <span class="small text-muted">' . e($j['city']) . ' · ' . e(t(ucfirst(str_replace('_', ' ', $j['employment_type'])))) . '</span></div>';
if (!$jobs) echo '<span class="small text-muted">' . e(t('No open vacancies.')) . '</span>';
echo '</div></div>';
if ($me) foreach ($posts as $p) echo render_post($p);
if (!$me) { echo '</div>'; public_layout_end(); } else connect_layout_end();
