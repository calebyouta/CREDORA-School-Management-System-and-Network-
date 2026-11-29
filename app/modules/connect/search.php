<?php
/** Global search: people, posts & topics, jobs, communities, resources (EC-FR-014, EC-FR-030). */
require_once __DIR__ . '/_lib.php';
$me = require_pu();
$uid = (int)$me['id'];
$q = trim((string)get('q', ''));
connect_layout_start(t('Search'));
echo '<form class="mb-3" action="index.php"><input type="hidden" name="r" value="connect/search"><input class="form-control" name="q" value="' . e($q) . '" placeholder="' . e(t('Search teachers, posts, #topics, jobs…')) . '" autofocus></form>';
if (mb_strlen($q) < 2) { echo empty_state(t('Type at least two characters.'), 'search'); connect_layout_end(); exit; }
$like = '%' . ltrim($q, '#@') . '%';
if ($q[0] === '#') {
    [$vis, $args] = feed_visibility_sql($uid);
    $posts = all("SELECT p.* FROM posts p JOIN post_hashtags ph ON ph.post_id=p.id JOIN hashtags h ON h.id=ph.hashtag_id WHERE h.tag=? AND $vis ORDER BY p.created_at DESC LIMIT 30", array_merge([mb_strtolower(ltrim($q, '#'))], $args));
    echo '<h2 class="h5">#' . e(ltrim($q, '#')) . '</h2>';
    foreach ($posts as $p) echo render_post($p);
    if (!$posts) echo empty_state(t('No posts with this topic yet.'));
    connect_layout_end();
    exit;
}
$people = all("SELECT u.id, u.name, u.type, tp.headline, tp.city, tp.photo FROM platform_users u LEFT JOIN teacher_profiles tp ON tp.user_id=u.id WHERE u.status='active' AND u.type<>'admin' AND (u.name LIKE ? OR tp.headline LIKE ? OR tp.subjects LIKE ?) AND u.id NOT IN (SELECT blocked_id FROM blocks WHERE blocker_id=?) AND u.id NOT IN (SELECT blocker_id FROM blocks WHERE blocked_id=?) LIMIT 12", [$like, $like, $like, $uid, $uid]);
[$vis, $args] = feed_visibility_sql($uid);
$posts = all("SELECT p.* FROM posts p WHERE p.body LIKE ? AND $vis ORDER BY p.created_at DESC LIMIT 10", array_merge([$like], $args));
$jobs = all("SELECT j.id, j.title, j.city, ip.name iname FROM jobs j JOIN institution_pages ip ON ip.id=j.page_id WHERE j.status='published' AND ip.verification='verified' AND (j.title LIKE ? OR j.subject LIKE ? OR j.description LIKE ?) LIMIT 8", [$like, $like, $like]);
$groups = all("SELECT id, name FROM communities WHERE privacy<>'invite' AND (name LIKE ? OR tag LIKE ?) LIMIT 8", [$like, $like]);
$res = all("SELECT id, title, subject FROM educational_resources WHERE status='active' AND (title LIKE ? OR subject LIKE ?) LIMIT 8", [$like, $like]);
echo '<div class="row g-3"><div class="col-lg-7"><h2 class="h6">' . e(t('Posts')) . '</h2>';
foreach ($posts as $p) echo render_post($p);
if (!$posts) echo '<div class="small text-muted mb-3">' . e(t('No posts.')) . '</div>';
echo '</div><div class="col-lg-5"><div class="card shadow-sm mb-3"><div class="card-body"><h2 class="h6">' . e(t('People & institutions')) . '</h2>';
foreach ($people as $u) echo '<a class="d-flex align-items-center gap-2 py-1 text-decoration-none" href="' . e(url('connect/profile', ['id' => $u['id']])) . '">' . avatar($u['photo'], $u['name'], 32) . '<span><span class="d-block">' . e($u['name']) . '</span><span class="x-small text-muted">' . e($u['headline'] ?: t(ucfirst($u['type']))) . '</span></span></a>';
if (!$people) echo '<span class="small text-muted">' . e(t('Nobody found.')) . '</span>';
echo '</div></div>';
foreach ([['Jobs', $jobs, fn($j) => '<a href="' . e(url('careers/jobs', ['a' => 'view', 'id' => $j['id']])) . '">' . e($j['title']) . '</a> <span class="small text-muted">' . e($j['iname']) . ' · ' . e($j['city']) . '</span>'], ['Communities', $groups, fn($g) => '<a href="' . e(url('connect/groups', ['a' => 'view', 'id' => $g['id']])) . '">' . e($g['name']) . '</a>'], ['Resources', $res, fn($r) => '<a href="' . e(url('connect/resources', ['a' => 'view', 'id' => $r['id']])) . '">' . e($r['title']) . '</a> <span class="small text-muted">' . e($r['subject']) . '</span>']] as [$label, $items, $fmt]) {
    if (!$items) continue;
    echo '<div class="card shadow-sm mb-3"><div class="card-body"><h2 class="h6">' . e(t($label)) . '</h2>';
    foreach ($items as $it) echo '<div class="py-1">' . $fmt($it) . '</div>';
    echo '</div></div>';
}
echo '</div></div>';
connect_layout_end();
