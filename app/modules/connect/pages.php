<?php
/** Pages: public profiles for tutoring centres, clubs, education blogs, associations… Teachers create them, post as them, others follow them.
 *  Verified schools keep their institution pages (careers/institution), listed here under "Schools". */
require_once __DIR__ . '/_lib.php';
$me = require_pu();
$uid = (int)$me['id'];
$a = action();
const PAGE_CATEGORIES = ['education' => 'Education', 'tutoring' => 'Tutoring centre', 'club' => 'School club', 'blog' => 'Education blog', 'association' => 'Teachers’ association', 'training' => 'Training centre', 'resources' => 'Learning resources', 'ngo' => 'NGO / foundation', 'other' => 'Other'];

function my_page_or_403(int $id, int $uid): array
{
    $p = one("SELECT * FROM pages WHERE id=? AND owner_id=? AND status='active'", [$id, $uid]);
    if (!$p) abort(403);
    return $p;
}

function page_pic(array $p, int $size): string
{
    return $p['avatar'] ? '<img src="' . e(file_url($p['avatar'])) . '" class="rounded-circle object-fit-cover" width="' . $size . '" height="' . $size . '" alt="">' : page_avatar_fallback($p['name'], $size);
}

if (is_post()) {
    csrf_check();
    if ($a === 'create' || $a === 'save') {
        $d = ['name' => mb_substr(trim((string)post('name')), 0, 160), 'category' => array_key_exists((string)post('category'), PAGE_CATEGORIES) ? post('category') : 'education', 'about' => mb_substr((string)post('about'), 0, 3000), 'city' => mb_substr((string)post('city'), 0, 80), 'website' => filter_var(post('website'), FILTER_VALIDATE_URL) ?: null, 'email' => filter_var(post('email'), FILTER_VALIDATE_EMAIL) ?: null, 'phone' => mb_substr((string)post('phone'), 0, 40)];
        if (mb_strlen($d['name']) < 3) { flash('error', t('Give the page a name.')); back(); }
        try {
            if ($up = handle_upload('avatar', 'avatars', ['jpg', 'jpeg', 'png', 'webp'])) $d['avatar'] = $up['path'];
            if ($up = handle_upload('cover', 'covers', ['jpg', 'jpeg', 'png', 'webp'])) $d['cover'] = $up['path'];
        } catch (RuntimeException $e) { flash('error', $e->getMessage()); back(); }
        if ($a === 'create') {
            if ((int) val("SELECT COUNT(*) FROM pages WHERE owner_id=? AND status='active'", [$uid]) >= 10) { flash('error', t('You can manage up to 10 pages.')); back(); }
            $slug = slugify($d['name']);
            while (val('SELECT 1 FROM pages WHERE slug=?', [$slug])) $slug .= '-' . random_int(10, 99);
            $id = insert('pages', $d + ['owner_id' => $uid, 'slug' => $slug]);
            insert('page_followers', ['page_id' => $id, 'user_id' => $uid]);
            audit('connect.page_create', 'page', $id);
            flash('success', t('Your page is ready. Add a profile picture and a first post.'));
        } else {
            $id = (int) my_page_or_403(int_in('id'), $uid)['id'];
            update('pages', $d, 'id=?', [$id]);
            audit('connect.page_update', 'page', $id);
            flash('success', t('Page updated.'));
        }
        redirect(url('connect/pages', ['a' => 'view', 'id' => $id]));
    }
    if ($a === 'follow') {
        $pid = int_in('id');
        $pg = one("SELECT * FROM pages WHERE id=? AND status='active'", [$pid]);
        if (!$pg) abort(404);
        if (val('SELECT 1 FROM page_followers WHERE page_id=? AND user_id=?', [$pid, $uid])) q('DELETE FROM page_followers WHERE page_id=? AND user_id=?', [$pid, $uid]);
        else {
            insert('page_followers', ['page_id' => $pid, 'user_id' => $uid]);
            if ((int)$pg['owner_id'] !== $uid) notify('platform', (int)$pg['owner_id'], t(':n now follows :p', ['n' => $me['name'], 'p' => $pg['name']]), '', url('connect/pages', ['a' => 'view', 'id' => $pid]));
        }
        back();
    }
    if ($a === 'delete') {
        $p = my_page_or_403(int_in('id'), $uid);
        update('pages', ['status' => 'hidden'], 'id=?', [$p['id']]);
        audit('connect.page_delete', 'page', $p['id']);
        flash('success', t('Page deleted.'));
        redirect(url('connect/pages', ['tab' => 'mine']));
    }
}

$catSel = fn($v) => sel(array_map('t', PAGE_CATEGORIES), $v, false);
$form = function (?array $p) use ($catSel): string {
    $p ??= ['id' => 0, 'name' => '', 'category' => 'education', 'about' => '', 'city' => '', 'website' => '', 'email' => '', 'phone' => ''];
    return '<input type="hidden" name="id" value="' . (int)$p['id'] . '"><label class="form-label">' . e(t('Page name')) . '</label><input class="form-control mb-2" name="name" value="' . e($p['name']) . '" required>'
        . '<label class="form-label">' . e(t('Category')) . '</label><select class="form-select mb-2" name="category">' . $catSel($p['category']) . '</select>'
        . '<label class="form-label">' . e(t('About')) . '</label><textarea class="form-control mb-2" name="about" rows="3" placeholder="' . e(t('Tell people what your page is about')) . '">' . e($p['about']) . '</textarea>'
        . '<div class="row g-2 mb-2"><div class="col-6"><input class="form-control" name="city" value="' . e($p['city']) . '" placeholder="' . e(t('City')) . '"></div><div class="col-6"><input class="form-control" name="phone" value="' . e($p['phone']) . '" placeholder="' . e(t('Phone')) . '"></div><div class="col-6"><input class="form-control" type="email" name="email" value="' . e($p['email']) . '" placeholder="' . e(t('Email')) . '"></div><div class="col-6"><input class="form-control" type="url" name="website" value="' . e($p['website']) . '" placeholder="https://"></div></div>'
        . '<div class="row g-2"><div class="col-6"><label class="form-label small">' . e(t('Profile picture')) . '</label><input class="form-control form-control-sm" type="file" name="avatar" accept="image/*"></div><div class="col-6"><label class="form-label small">' . e(t('Cover photo')) . '</label><input class="form-control form-control-sm" type="file" name="cover" accept="image/*"></div></div>';
};

/* ---------- Page ---------- */
if ($a === 'view') {
    $p = one("SELECT * FROM pages WHERE id=? AND status='active'", [int_in('id')]);
    if (!$p) abort(404);
    $owner = (int)$p['owner_id'] === $uid;
    $following = (bool) val('SELECT 1 FROM page_followers WHERE page_id=? AND user_id=?', [$p['id'], $uid]);
    $nf = (int) val('SELECT COUNT(*) FROM page_followers WHERE page_id=?', [$p['id']]);
    $tab = get('tab') === 'about' ? 'about' : 'posts';
    connect_layout_start($p['name']);
    ?>
    <div class="cx-card cx-hero page">
      <div class="cx-hero-cover" style="<?= $p['cover'] ? 'background-image:url(' . e(file_url($p['cover'])) . ')' : 'background:linear-gradient(120deg,#0B1640,hsl(' . (crc32($p['name']) % 360) . ' 65% 40%))' ?>"></div>
      <div class="cx-hero-body with-pic">
        <span class="cx-hero-pic"><?= page_pic($p, 132) ?></span>
        <div class="flex-grow-1">
          <h1 class="cx-hero-title"><?= e($p['name']) ?></h1>
          <div class="cx-hero-meta"><?= e(t(PAGE_CATEGORIES[$p['category']] ?? 'Education')) ?> · <strong><?= $nf ?></strong> <?= e($nf === 1 ? t('follower') : t('followers')) ?><?= $p['city'] ? ' · ' . e($p['city']) : '' ?></div>
        </div>
        <div class="cx-hero-actions">
          <?php if ($owner): ?>
            <button class="btn btn-primary" data-bs-toggle="modal" data-bs-target="#pedit"><i class="bi bi-pencil-fill"></i> <?= e(t('Edit page')) ?></button>
          <?php else: ?>
            <?= post_button(url('connect/pages', ['a' => 'follow']), $following ? '<i class="bi bi-check2"></i> ' . e(t('Following')) : '<i class="bi bi-hand-thumbs-up-fill"></i> ' . e(t('Follow')), $following ? 'cx-btn-grey' : 'btn-primary', '', ['id' => $p['id']]) ?>
            <a class="btn cx-btn-grey" href="<?= e(url('connect/messages', ['a' => 'start', 'to' => $p['owner_id']])) ?>"><i class="bi bi-messenger"></i> <?= e(t('Message')) ?></a>
          <?php endif; ?>
        </div>
      </div>
      <nav class="cx-hero-tabs"><a class="<?= $tab === 'posts' ? 'active' : '' ?>" href="<?= e(url('connect/pages', ['a' => 'view', 'id' => $p['id']])) ?>"><?= e(t('Posts')) ?></a><a class="<?= $tab === 'about' ? 'active' : '' ?>" href="<?= e(url('connect/pages', ['a' => 'view', 'id' => $p['id'], 'tab' => 'about'])) ?>"><?= e(t('About')) ?></a></nav>
    </div>
    <?php
    if ($owner) echo '<div class="modal fade cx-modal" id="pedit" tabindex="-1" aria-hidden="true"><div class="modal-dialog modal-dialog-centered"><form method="post" enctype="multipart/form-data" action="' . e(url('connect/pages', ['a' => 'save'])) . '" class="modal-content">' . csrf_field() . '<div class="modal-header"><h2 class="modal-title h5">' . e(t('Edit page')) . '</h2><button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="' . e(t('Close')) . '"></button></div><div class="modal-body">' . $form($p) . '</div><div class="modal-footer justify-content-between"><button class="btn btn-primary">' . e(t('Save')) . '</button></div></form>'
        . '<form method="post" action="' . e(url('connect/pages', ['a' => 'delete'])) . '" class="text-center mt-2" onsubmit="return confirm(\'' . e(addslashes(t('Delete this page?'))) . '\')">' . csrf_field() . '<input type="hidden" name="id" value="' . (int)$p['id'] . '"><button class="btn btn-link text-white small">' . e(t('Delete page')) . '</button></form></div></div>';
    $about = '<div class="cx-card cx-side-card"><h2 class="h6 fw-bold">' . e(t('About')) . '</h2>' . ($p['about'] ? '<p class="small" style="white-space:pre-wrap">' . e($p['about']) . '</p>' : '<p class="small text-muted">' . e(t('No description yet.')) . '</p>')
        . '<div class="small"><i class="bi bi-tag-fill"></i> ' . e(t(PAGE_CATEGORIES[$p['category']] ?? '')) . '</div>' . ($p['city'] ? '<div class="small"><i class="bi bi-geo-alt-fill"></i> ' . e($p['city']) . '</div>' : '') . ($p['phone'] ? '<div class="small"><i class="bi bi-telephone-fill"></i> ' . e($p['phone']) . '</div>' : '') . ($p['email'] ? '<div class="small"><i class="bi bi-envelope-fill"></i> ' . e($p['email']) . '</div>' : '') . ($p['website'] ? '<div class="small"><i class="bi bi-globe"></i> <a href="' . e($p['website']) . '" target="_blank" rel="noopener nofollow">' . e(parse_url($p['website'], PHP_URL_HOST)) . '</a></div>' : '') . '</div>';
    if ($tab === 'about') { echo '<div class="cx-narrow">' . $about . '</div>'; connect_layout_end(); exit; }
    echo '<div class="cx-feed-grid"><div class="cx-feed">';
    if ($owner) echo cx_composer($me, ['page' => $p['id']], t('Create a post as :p…', ['p' => $p['name']]), $p['name'], page_pic($p, 40));
    $posts = all("SELECT p.* FROM posts p WHERE p.page_id=? AND p.status='active' ORDER BY p.created_at DESC LIMIT 40", [$p['id']]);
    foreach ($posts as $po) echo render_post($po);
    if (!$posts) echo '<div class="cx-card p-3">' . empty_state(t('No posts yet.'), 'flag') . '</div>';
    echo '</div><aside class="cx-rail">' . $about . '</aside></div>';
    connect_layout_end();
    exit;
}

/* ---------- Pages home ---------- */
$tab = in_array(get('tab'), ['discover', 'following', 'mine', 'schools'], true) ? get('tab') : 'discover';
$q = trim((string)get('q', ''));
connect_layout_start(t('Pages'));
echo '<div class="cx-section-head"><h1 class="cx-page-title mb-0">' . e(t('Pages')) . '</h1><button class="btn btn-primary" data-bs-toggle="modal" data-bs-target="#pnew"><i class="bi bi-plus-lg"></i> ' . e(t('Create page')) . '</button></div><nav class="cx-chips">';
foreach (['discover' => 'Discover', 'following' => 'Following', 'mine' => 'Your pages', 'schools' => 'Schools'] as $k => $l) echo '<a class="cx-chip' . ($tab === $k ? ' active' : '') . '" href="' . e(url('connect/pages', ['tab' => $k])) . '">' . e(t($l)) . '</a>';
echo '</nav>';
if ($tab === 'schools') {
    $rows = all("SELECT ip.*, (SELECT COUNT(*) FROM institution_followers f WHERE f.page_id=ip.id) n FROM institution_pages ip WHERE ip.verification='verified'" . ($q !== '' ? ' AND ip.name LIKE ?' : '') . ' ORDER BY n DESC, ip.name LIMIT 60', $q !== '' ? ["%$q%"] : []);
    echo '<div class="cx-grid3">';
    foreach ($rows as $s) echo '<div class="cx-card cx-pcard"><a class="cx-gcard-cover" href="' . e(url('careers/institution', ['slug' => $s['slug']])) . '" style="' . ($s['cover'] ? 'background-image:url(' . e(file_url($s['cover'])) . ')' : 'background:linear-gradient(120deg,#0B1640,#1F47C9)') . '"></a><span class="cx-pcard-pic">' . avatar($s['logo'], $s['name'], 64) . '</span><div class="cx-gcard-body"><a class="fw-bold text-reset" href="' . e(url('careers/institution', ['slug' => $s['slug']])) . '">' . e($s['name']) . ' <i class="bi bi-patch-check-fill text-primary"></i></a><div class="small text-muted">' . e(t('School')) . ($s['city'] ? ' · ' . e($s['city']) : '') . ' · ' . (int)$s['n'] . ' ' . e(t('followers')) . '</div><div class="mt-auto pt-2">' . str_replace('d-inline', 'd-block', post_button(url('careers/institution', ['a' => 'follow']), e(val('SELECT 1 FROM institution_followers WHERE page_id=? AND user_id=?', [$s['id'], $uid]) ? t('Following') : t('Follow')), 'btn-primary-soft w-100', '', ['id' => $s['id']])) . '</div></div></div>';
    echo '</div>';
    if (!$rows) echo '<div class="cx-card p-3">' . empty_state(t('No verified schools yet.'), 'building') . '</div>';
} else {
    $where = "p.status='active'";
    $args = [];
    if ($tab === 'following') { $where .= ' AND p.id IN (SELECT page_id FROM page_followers WHERE user_id=?) AND p.owner_id<>?'; array_push($args, $uid, $uid); }
    if ($tab === 'mine') { $where .= ' AND p.owner_id=?'; $args[] = $uid; }
    if ($q !== '') { $where .= ' AND (p.name LIKE ? OR p.about LIKE ?)'; array_push($args, "%$q%", "%$q%"); }
    $rows = all("SELECT p.*, (SELECT COUNT(*) FROM page_followers f WHERE f.page_id=p.id) n FROM pages p WHERE $where ORDER BY n DESC, p.created_at DESC LIMIT 60", $args);
    if ($tab === 'discover') echo '<form class="cx-filter" action="index.php"><input type="hidden" name="r" value="connect/pages"><div class="cx-search wide"><i class="bi bi-search"></i><input name="q" value="' . e($q) . '" placeholder="' . e(t('Search pages')) . '"></div></form>';
    echo '<div class="cx-grid3">';
    foreach ($rows as $p) {
        $fol = (bool) val('SELECT 1 FROM page_followers WHERE page_id=? AND user_id=?', [$p['id'], $uid]);
        $btn = (int)$p['owner_id'] === $uid ? '<a class="btn cx-btn-grey w-100" href="' . e(url('connect/pages', ['a' => 'view', 'id' => $p['id']])) . '">' . e(t('Manage')) . '</a>' : str_replace('d-inline', 'd-block', post_button(url('connect/pages', ['a' => 'follow']), $fol ? '<i class="bi bi-check2"></i> ' . e(t('Following')) : '<i class="bi bi-hand-thumbs-up"></i> ' . e(t('Follow')), ($fol ? 'cx-btn-grey' : 'btn-primary-soft') . ' w-100', '', ['id' => $p['id']]));
        echo '<div class="cx-card cx-pcard"><a class="cx-gcard-cover" href="' . e(url('connect/pages', ['a' => 'view', 'id' => $p['id']])) . '" style="' . ($p['cover'] ? 'background-image:url(' . e(file_url($p['cover'])) . ')' : 'background:linear-gradient(120deg,#0B1640,hsl(' . (crc32($p['name']) % 360) . ' 65% 40%))') . '"></a><span class="cx-pcard-pic">' . page_pic($p, 64) . '</span><div class="cx-gcard-body"><a class="fw-bold text-reset" href="' . e(url('connect/pages', ['a' => 'view', 'id' => $p['id']])) . '">' . e($p['name']) . '</a><div class="small text-muted">' . e(t(PAGE_CATEGORIES[$p['category']] ?? '')) . ' · ' . (int)$p['n'] . ' ' . e(t('followers')) . '</div>' . ($p['about'] ? '<div class="small mt-1 cx-clamp2">' . e($p['about']) . '</div>' : '') . '<div class="mt-auto pt-2">' . $btn . '</div></div></div>';
    }
    echo '</div>';
    if (!$rows) echo '<div class="cx-card p-4 text-center">' . empty_state($tab === 'mine' ? t('Create a page for your tutoring centre, club or education blog.') : ($tab === 'following' ? t('Pages you follow will appear here.') : t('No pages yet. Be the first to create one!')), 'flag') . '<button class="btn btn-primary" data-bs-toggle="modal" data-bs-target="#pnew">' . e(t('Create page')) . '</button></div>';
}
echo '<div class="modal fade cx-modal" id="pnew" tabindex="-1" aria-hidden="true"><div class="modal-dialog modal-dialog-centered modal-fullscreen-sm-down"><form method="post" enctype="multipart/form-data" action="' . e(url('connect/pages', ['a' => 'create'])) . '" class="modal-content">' . csrf_field() . '<div class="modal-header"><h2 class="modal-title h5 w-100 text-center">' . e(t('Create a page')) . '</h2><button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="' . e(t('Close')) . '"></button></div><div class="modal-body"><p class="small text-muted">' . e(t('Pages are for tutoring centres, school clubs, education blogs, associations and training centres. Schools recruiting teachers use their verified school page.')) . '</p>' . $form(null) . '</div><div class="modal-footer"><button class="btn btn-primary w-100">' . e(t('Create page')) . '</button></div></form></div></div>';
connect_layout_end();
