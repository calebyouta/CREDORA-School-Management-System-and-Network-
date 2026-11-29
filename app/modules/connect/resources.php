<?php
/** Educational resource library & marketplace with licensing and takedown (EC-FR-090..094). */
require_once __DIR__ . '/_lib.php';
$me = require_pu();
$uid = (int)$me['id'];
$a = action();
$types = ['lesson_plan' => 'Lesson plan', 'notes' => 'Notes', 'scheme_of_work' => 'Scheme of work', 'exam' => 'Exam paper', 'marking_guide' => 'Marking guide', 'worksheet' => 'Worksheet', 'presentation' => 'Presentation', 'video' => 'Video', 'other' => 'Other'];
$licenses = ['cc_by' => 'CC BY (credit the author)', 'cc_by_sa' => 'CC BY-SA', 'cc_by_nc' => 'CC BY-NC (non-commercial)', 'public_domain' => 'Public domain', 'all_rights' => 'All rights reserved (personal classroom use)'];

function can_download(array $r, int $uid): bool
{
    return (int)$r['user_id'] === $uid || (int)$r['price'] === 0 || (bool) val("SELECT 1 FROM resource_purchases WHERE resource_id=? AND user_id=? AND status='paid'", [$r['id'], $uid]);
}

if (is_post()) {
    csrf_check();
    if ($a === 'upload') {
        try { $up = handle_upload('file', 'resources'); } catch (RuntimeException $e) { flash('error', $e->getMessage()); back(); }
        if (!$up) { flash('error', t('Choose a file.')); back(); }
        $price = max(0, (int)post('price'));
        if ($price > 0 && !teacher_plan_has($me, 'sell_resources')) { flash('error', t('Selling resources is available with Connect Pro. The resource was not saved.')); back(); }
        if (!post('rights')) { flash('error', t('Confirm that you own the rights to share this resource.')); back(); }
        $id = insert('educational_resources', ['user_id' => $uid, 'title' => mb_substr((string)post('title'), 0, 200), 'description' => mb_substr((string)post('description'), 0, 3000), 'type' => array_key_exists(post('type'), $types) ? post('type') : 'other', 'subject' => mb_substr((string)post('subject'), 0, 80), 'level' => mb_substr((string)post('level'), 0, 80), 'language' => in_array(post('language'), ['en', 'fr', 'bilingual'], true) ? post('language') : 'en', 'curriculum' => mb_substr((string)post('curriculum'), 0, 80), 'license' => array_key_exists(post('license'), $licenses) ? post('license') : 'cc_by', 'price' => $price, 'file_path' => $up['path'], 'file_mime' => $up['mime']]);
        audit('connect.resource_upload', 'resource', $id);
        flash('success', t('Resource published.'));
        redirect(url('connect/resources', ['a' => 'view', 'id' => $id]));
    }
    $r = one("SELECT * FROM educational_resources WHERE id=? AND status<>'taken_down'", [int_in('id')]);
    if (!$r) abort(404);
    if ($a === 'rate') {
        $rating = max(1, min(5, (int)post('rating')));
        if (!can_download($r, $uid) || (int)$r['user_id'] === $uid) abort(403);
        q('INSERT INTO resource_ratings (resource_id, user_id, rating, comment) VALUES (?,?,?,?) ON DUPLICATE KEY UPDATE rating=VALUES(rating), comment=VALUES(comment)', [$r['id'], $uid, $rating, mb_substr((string)post('comment'), 0, 500)]);
        back();
    }
    if ($a === 'save') {
        if (val('SELECT 1 FROM resource_saves WHERE resource_id=? AND user_id=?', [$r['id'], $uid])) q('DELETE FROM resource_saves WHERE resource_id=? AND user_id=?', [$r['id'], $uid]);
        else insert('resource_saves', ['resource_id' => $r['id'], 'user_id' => $uid]);
        back();
    }
    if ($a === 'buy') {
        if (can_download($r, $uid)) back();
        try {
            q('INSERT IGNORE INTO resource_purchases (resource_id, user_id, amount, creator_share) VALUES (?,?,?,?)', [$r['id'], $uid, $r['price'], (int) floor($r['price'] * 0.85)]);
            $pp = start_platform_payment($uid, 'resource:' . $r['id'], (int)$r['price'], (string)post('phone'));
        } catch (Throwable $e) { flash('error', $e->getMessage()); back(); }
        redirect(url('connect/billing', ['a' => 'wait', 'id' => $pp['id']]));
    }
    if ($a === 'takedown_request') {
        // Copyright complaint (EC-FR-094): resource goes under review; platform admins decide
        $rid = insert('content_reports', ['reporter_id' => $uid, 'target_type' => 'resource', 'target_id' => $r['id'], 'reason' => 'copyright', 'details' => mb_substr('Claimant: ' . post('claimant') . "\nOriginal work: " . post('original') . "\nStatement: " . post('statement'), 0, 3000)]);
        if (post('good_faith')) update('educational_resources', ['status' => 'under_review'], 'id=?', [$r['id']]);
        notify('platform', (int)$r['user_id'], t('Copyright complaint received'), t('Your resource ":t" is under review.', ['t' => $r['title']]), url('connect/resources', ['a' => 'view', 'id' => $r['id']]));
        audit('connect.copyright_complaint', 'resource', $r['id'], 'success', ['report' => $rid]);
        flash('success', t('Complaint received. The resource is under review.'));
        redirect(url('connect/resources'));
    }
    if ($a === 'delete' && (int)$r['user_id'] === $uid) {
        update('educational_resources', ['status' => 'taken_down'], 'id=?', [$r['id']]);
        redirect(url('connect/resources'));
    }
}

if ($a === 'download') {
    $r = one("SELECT * FROM educational_resources WHERE id=? AND status='active'", [int_in('id')]);
    if (!$r || !can_download($r, $uid)) abort(403, t('Purchase this resource to download it.'));
    q('UPDATE educational_resources SET downloads=downloads+1 WHERE id=?', [$r['id']]);
    redirect(file_url($r['file_path'], 300));
}

if ($a === 'view') {
    $r = one('SELECT r.*, u.name FROM educational_resources r JOIN platform_users u ON u.id=r.user_id WHERE r.id=?', [int_in('id')]);
    if (!$r || ($r['status'] === 'taken_down' && (int)$r['user_id'] !== $uid)) abort(404);
    $ratings = all('SELECT rr.*, u.name FROM resource_ratings rr JOIN platform_users u ON u.id=rr.user_id WHERE rr.resource_id=? ORDER BY rr.created_at DESC', [$r['id']]);
    $avg = $ratings ? round(array_sum(array_column($ratings, 'rating')) / count($ratings), 1) : null;
    connect_layout_start($r['title']);
    echo '<div class="card shadow-sm mb-3"><div class="card-body"><div class="d-flex flex-wrap justify-content-between gap-2"><div><h1 class="h4">' . e($r['title']) . '</h1><div class="small text-muted">' . e(t($types[$r['type']] ?? $r['type'])) . ' · ' . e($r['subject']) . ' · ' . e($r['level']) . ' · ' . strtoupper(e($r['language'])) . ' · ' . e(t('by')) . ' <a href="' . e(url('connect/profile', ['id' => $r['user_id']])) . '">' . e($r['name']) . '</a></div><div class="small">' . e(t('License')) . ': ' . e(t($licenses[$r['license']] ?? $r['license'])) . ' · ' . (int)$r['downloads'] . ' ' . e(t('downloads')) . ($avg ? ' · ★ ' . $avg : '') . '</div></div><div class="text-end">';
    if ($r['status'] !== 'active') echo badge($r['status'] === 'under_review' ? 'pending' : 'rejected') . ' <span class="small">' . e(t($r['status'] === 'under_review' ? 'Under copyright review' : 'Taken down')) . '</span>';
    elseif (can_download($r, $uid)) echo '<a class="btn btn-primary" href="' . e(url('connect/resources', ['a' => 'download', 'id' => $r['id']])) . '"><i class="bi bi-download"></i> ' . e(t('Download')) . '</a>';
    else echo '<div class="fs-5 fw-bold">' . money($r['price'], 'XAF') . '</div><form method="post" action="' . e(url('connect/resources', ['a' => 'buy'])) . '" class="d-flex gap-2 mt-1">' . csrf_field() . '<input type="hidden" name="id" value="' . (int)$r['id'] . '"><input class="form-control form-control-sm" name="phone" placeholder="6XXXXXXXX" required value="' . e($me['phone']) . '"><button class="btn btn-sm btn-primary text-nowrap">' . e(t('Buy with MoMo')) . '</button></form>';
    echo '<div class="mt-2">' . post_button(url('connect/resources', ['a' => 'save']), '<i class="bi bi-bookmark"></i> ' . e(t('Save')), 'btn-sm btn-light', '', ['id' => $r['id']]) . ((int)$r['user_id'] === $uid ? ' ' . post_button(url('connect/resources', ['a' => 'delete']), e(t('Remove')), 'btn-sm btn-outline-danger', t('Remove this resource?'), ['id' => $r['id']]) : '') . '</div></div></div><p class="mt-3" style="white-space:pre-wrap">' . e($r['description']) . '</p></div></div>';
    echo '<div class="card shadow-sm mb-3"><div class="card-body"><h2 class="h6">' . e(t('Ratings & comments')) . '</h2>';
    foreach ($ratings as $x) echo '<div class="border-bottom py-1 small"><strong>' . e($x['name']) . '</strong> ' . str_repeat('★', (int)$x['rating']) . ' ' . e($x['comment']) . '</div>';
    if (can_download($r, $uid) && (int)$r['user_id'] !== $uid) echo '<form method="post" action="' . e(url('connect/resources', ['a' => 'rate'])) . '" class="d-flex gap-2 mt-2">' . csrf_field() . '<input type="hidden" name="id" value="' . (int)$r['id'] . '"><select class="form-select form-select-sm w-auto" name="rating">' . sel([5 => '★★★★★', 4 => '★★★★', 3 => '★★★', 2 => '★★', 1 => '★'], 5, false) . '</select><input class="form-control form-control-sm" name="comment" placeholder="' . e(t('Comment')) . '"><button class="btn btn-sm btn-primary">' . e(t('Rate')) . '</button></form>';
    echo '</div></div>';
    if ((int)$r['user_id'] !== $uid) echo '<details class="small"><summary>' . e(t('Report a copyright problem')) . '</summary><form method="post" action="' . e(url('connect/resources', ['a' => 'takedown_request'])) . '" class="card card-body mt-2">' . csrf_field() . '<input type="hidden" name="id" value="' . (int)$r['id'] . '"><input class="form-control form-control-sm mb-2" name="claimant" placeholder="' . e(t('Your name / organisation (rights holder)')) . '" required><input class="form-control form-control-sm mb-2" name="original" placeholder="' . e(t('Original work (title, link)')) . '" required><textarea class="form-control form-control-sm mb-2" name="statement" rows="2" placeholder="' . e(t('Explain the infringement')) . '" required></textarea><div class="form-check mb-2"><input class="form-check-input" type="checkbox" name="good_faith" value="1" id="gf" required><label class="form-check-label" for="gf">' . e(t('I declare in good faith that this use is not authorised by the rights holder.')) . '</label></div><button class="btn btn-sm btn-danger">' . e(t('Send takedown request')) . '</button></form></details>';
    connect_layout_end();
    exit;
}

$f = ['q' => (string)get('q', ''), 'type' => (string)get('type', ''), 'subject' => (string)get('subject', ''), 'level' => (string)get('level', ''), 'language' => (string)get('language', ''), 'price' => (string)get('price', '')];
$where = "r.status='active'";
$args = [];
if ($f['q'] !== '') { $where .= ' AND (r.title LIKE ? OR r.description LIKE ?)'; array_push($args, "%{$f['q']}%", "%{$f['q']}%"); }
foreach (['type', 'subject', 'level', 'language'] as $k) if ($f[$k] !== '') { $where .= " AND r.$k " . ($k === 'subject' || $k === 'level' ? 'LIKE ?' : '= ?'); $args[] = in_array($k, ['subject', 'level'], true) ? "%{$f[$k]}%" : $f[$k]; }
if ($f['price'] === 'free') $where .= ' AND r.price=0';
if ($f['price'] === 'paid') $where .= ' AND r.price>0';
if (get('mine')) { $where = 'r.user_id=?'; $args = [$uid]; }
if (get('saved')) { $where .= ' AND r.id IN (SELECT resource_id FROM resource_saves WHERE user_id=?)'; $args[] = $uid; }
$rows = all("SELECT r.*, u.name, (SELECT ROUND(AVG(rating),1) FROM resource_ratings x WHERE x.resource_id=r.id) avg FROM educational_resources r JOIN platform_users u ON u.id=r.user_id WHERE $where ORDER BY r.created_at DESC LIMIT 60", $args);
connect_layout_start(t('Educational Resources'));
echo '<div class="row g-3"><div class="col-lg-8"><form class="card shadow-sm mb-3" action="index.php"><div class="card-body row g-2"><input type="hidden" name="r" value="connect/resources"><div class="col-md-6"><input class="form-control form-control-sm" name="q" value="' . e($f['q']) . '" placeholder="' . e(t('Search resources')) . '"></div><div class="col-md-3"><select class="form-select form-select-sm" name="type">' . sel(array_map('t', $types), $f['type'], true, t('Any type')) . '</select></div><div class="col-md-3"><select class="form-select form-select-sm" name="price">' . sel(['free' => t('Free'), 'paid' => t('Paid')], $f['price'], true, t('Free & paid')) . '</select></div><div class="col-md-4"><input class="form-control form-control-sm" name="subject" value="' . e($f['subject']) . '" placeholder="' . e(t('Subject')) . '"></div><div class="col-md-3"><input class="form-control form-control-sm" name="level" value="' . e($f['level']) . '" placeholder="' . e(t('Level')) . '"></div><div class="col-md-3"><select class="form-select form-select-sm" name="language">' . sel(['en' => 'English', 'fr' => 'Français', 'bilingual' => t('Bilingual')], $f['language'], true, t('Any language')) . '</select></div><div class="col-md-2"><button class="btn btn-sm btn-primary w-100">' . e(t('Filter')) . '</button></div></div></form>';
echo '<div class="d-flex gap-2 mb-2 small"><a href="' . e(url('connect/resources', ['mine' => 1])) . '">' . e(t('My uploads')) . '</a> · <a href="' . e(url('connect/resources', ['saved' => 1])) . '">' . e(t('Saved')) . '</a></div><div class="row g-3">';
foreach ($rows as $r) echo '<div class="col-md-6"><div class="card shadow-sm h-100"><div class="card-body"><div class="d-flex justify-content-between"><span class="chip">' . e(t($types[$r['type']] ?? '')) . '</span><strong>' . ($r['price'] ? money($r['price'], 'XAF') : '<span class="text-success">' . e(t('Free')) . '</span>') . '</strong></div><h2 class="h6 mt-2"><a href="' . e(url('connect/resources', ['a' => 'view', 'id' => $r['id']])) . '">' . e($r['title']) . '</a></h2><div class="small text-muted">' . e($r['subject']) . ' · ' . e($r['level']) . ' · ' . e($r['name']) . ($r['avg'] ? ' · ★ ' . e($r['avg']) : '') . ' · ' . (int)$r['downloads'] . ' ↓</div></div></div></div>';
if (!$rows) echo '<div class="col-12">' . empty_state(t('No resources found.'), 'folder2-open') . '</div>';
echo '</div></div><div class="col-lg-4"><form method="post" enctype="multipart/form-data" action="' . e(url('connect/resources', ['a' => 'upload'])) . '" class="card shadow-sm"><div class="card-body">' . csrf_field() . '<h2 class="h6">' . e(t('Share a resource')) . '</h2><input class="form-control form-control-sm mb-2" name="title" placeholder="' . e(t('Title')) . '" required><textarea class="form-control form-control-sm mb-2" name="description" rows="2" placeholder="' . e(t('Description')) . '"></textarea><select class="form-select form-select-sm mb-2" name="type">' . sel(array_map('t', $types), 'notes', false) . '</select><div class="d-flex gap-2 mb-2"><input class="form-control form-control-sm" name="subject" placeholder="' . e(t('Subject')) . '"><input class="form-control form-control-sm" name="level" placeholder="' . e(t('Level')) . '"></div><div class="d-flex gap-2 mb-2"><select class="form-select form-select-sm" name="language">' . sel(['en' => 'English', 'fr' => 'Français', 'bilingual' => t('Bilingual')], 'en', false) . '</select><input class="form-control form-control-sm" name="curriculum" placeholder="' . e(t('Curriculum (e.g. GCE)')) . '"></div><select class="form-select form-select-sm mb-2" name="license">' . sel(array_map('t', $licenses), 'cc_by', false) . '</select><input class="form-control form-control-sm mb-2" type="number" name="price" min="0" value="0" placeholder="' . e(t('Price (XAF, 0 = free)')) . '"><input class="form-control form-control-sm mb-2" type="file" name="file" required><div class="form-check small mb-2"><input class="form-check-input" type="checkbox" name="rights" value="1" id="rg" required><label class="form-check-label" for="rg">' . e(t('I created this resource or have the right to share it.')) . '</label></div><button class="btn btn-sm btn-primary w-100">' . e(t('Publish')) . '</button><div class="x-small text-muted mt-2">' . e(t('Paid resources: you receive 85% of each sale (Connect Pro).')) . '</div></div></form></div></div>';
connect_layout_end();
