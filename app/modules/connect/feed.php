<?php
/** Home feed with views: For You, Following, Connections, Trending, Discussions, Career Opportunities (EC-FR-013). */
require_once __DIR__ . '/_lib.php';
$me = require_pu();
$uid = (int)$me['id'];
$view = in_array(get('view'), ['for_you', 'following', 'connections', 'trending', 'discussions', 'careers', 'saved'], true) ? get('view') : 'for_you';
[$vis, $vargs] = feed_visibility_sql($uid);
[$off, $lim, $page] = pager(15);
$where = $vis;
$args = $vargs;
$order = 'p.created_at DESC';
switch ($view) {
    case 'following': $where .= ' AND (p.user_id IN (SELECT followee_id FROM follows WHERE follower_id=?) OR p.user_id=? OR p.page_id IN (SELECT page_id FROM page_followers WHERE user_id=?))'; array_push($args, $uid, $uid, $uid); break;
    case 'connections': $conn = connection_ids($uid) ?: [0]; $where .= ' AND p.page_id IS NULL AND p.user_id IN (' . in_list($conn) . ')'; $args = array_merge($args, $conn); break;
    case 'trending': $where .= ' AND p.created_at > NOW() - INTERVAL 14 DAY'; $order = '((SELECT COUNT(*) FROM reactions r WHERE r.post_id=p.id) + 2*(SELECT COUNT(*) FROM comments c WHERE c.post_id=p.id) + 3*(SELECT COUNT(*) FROM posts rp WHERE rp.repost_of=p.id)) DESC, p.created_at DESC'; break;
    case 'discussions': $where .= " AND p.kind IN ('discussion','poll')"; break;
    case 'saved': $where .= ' AND p.id IN (SELECT post_id FROM bookmarks WHERE user_id=?)'; $args[] = $uid; break;
    case 'for_you':
        // Explainable ranking: people and pages you follow first, then recency
        $order = '(p.user_id IN (SELECT followee_id FROM follows WHERE follower_id=' . $uid . ') OR p.page_id IN (SELECT page_id FROM page_followers WHERE user_id=' . $uid . ')) DESC, p.created_at DESC';
        break;
}
$posts = $view === 'careers' ? [] : all("SELECT p.* FROM posts p WHERE $where AND p.group_id IS NULL ORDER BY $order LIMIT $lim OFFSET $off", $args);
if ($posts) q('UPDATE posts SET views=views+1 WHERE id IN (' . in_list(array_column($posts, 'id')) . ')', array_column($posts, 'id'));
$jobs = all("SELECT j.*, ip.name iname, ip.logo FROM jobs j JOIN institution_pages ip ON ip.id=j.page_id WHERE j.status='published' AND ip.verification='verified' AND (j.deadline IS NULL OR j.deadline>=CURDATE()) ORDER BY j.featured_until>=CURDATE() DESC, j.created_at DESC LIMIT " . ($view === 'careers' ? 20 : 3));
$stories = story_tray($uid, 10);
$comp = $me['type'] === 'teacher' ? profile_completeness($uid) : null;
$conn = connection_ids($uid);
$contacts = $conn ? all('SELECT u.id, u.name FROM platform_users u WHERE u.id IN (' . in_list($conn) . ') ORDER BY u.last_login DESC LIMIT 12', $conn) : [];
$mySubjects = array_filter(array_map('trim', explode(',', (string) val('SELECT subjects FROM teacher_profiles WHERE user_id=?', [$uid]))));
$exclude = array_merge([$uid], $conn, array_map('intval', array_column(all('SELECT to_id FROM connection_requests WHERE from_id=? AND status="pending"', [$uid]), 'to_id')));
$suggest = all("SELECT u.id, u.name, tp.headline, tp.subjects FROM platform_users u JOIN teacher_profiles tp ON tp.user_id=u.id WHERE u.type='teacher' AND u.status='active' AND tp.setup_completed_at IS NOT NULL AND u.id NOT IN (" . in_list($exclude) . ") AND u.id NOT IN (SELECT blocked_id FROM blocks WHERE blocker_id=?) ORDER BY " . ($mySubjects ? '(' . implode(' OR ', array_fill(0, min(5, count($mySubjects)), 'tp.subjects LIKE ?')) . ') DESC, ' : '') . 'u.last_login DESC LIMIT 4', array_merge($exclude, [$uid], array_map(fn($s) => "%$s%", array_slice($mySubjects, 0, 5))));

connect_layout_start(t('Home'));
?>
<div class="cx-feed-grid">
 <div class="cx-feed">
  <div class="cx-stories" aria-label="<?= e(t('Stories')) ?>">
    <a class="cx-story-card create" href="<?= e(url('connect/stories', ['a' => 'new'])) ?>">
      <span class="cx-story-bg" style="<?= ($ph = user_photo($uid)) ? 'background-image:url(' . e(file_url($ph)) . ')' : '' ?>"></span>
      <span class="cx-story-plus"><i class="bi bi-plus-lg"></i></span>
      <span class="cx-story-name"><?= e(t('Create story')) ?></span>
    </a>
    <?php foreach ($stories as $s): ?>
      <a class="cx-story-card" href="<?= e(url('connect/stories', ['a' => 'view', 'user' => $s['user_id']])) ?>">
        <span class="cx-story-bg" style="<?= story_card_bg($s) ?>"><?= $s['kind'] === 'text' ? '<em>' . e(mb_strimwidth((string)$s['caption'], 0, 60, '…')) . '</em>' : '' ?></span>
        <span class="cx-story-ring<?= $s['unseen'] ? '' : ' seen' ?>"><?= avatar(user_photo((int)$s['user_id']), $s['name'], 34) ?></span>
        <span class="cx-story-name"><?= (int)$s['user_id'] === $uid ? e(t('Your story')) : e($s['name']) ?></span>
      </a>
    <?php endforeach; ?>
    <?php if (!$stories): ?><div class="cx-story-empty"><i class="bi bi-record-circle"></i><span><?= e(t('Share a photo or a thought with your colleagues — stories disappear after 24 hours.')) ?></span></div><?php endif; ?>
  </div>

  <?= cx_composer($me) ?>

  <nav class="cx-chips" aria-label="<?= e(t('Feed')) ?>">
    <?php foreach (['for_you' => 'For You', 'following' => 'Following', 'connections' => 'Connections', 'trending' => 'Trending', 'discussions' => 'Discussions', 'careers' => 'Jobs', 'saved' => 'Saved'] as $k => $l): ?>
      <a class="cx-chip<?= $view === $k ? ' active' : '' ?>" href="<?= e(url('connect/feed', ['view' => $k])) ?>"><?= e(t($l)) ?></a>
    <?php endforeach; ?>
  </nav>

  <?php if ($view === 'careers'): foreach ($jobs as $j): ?>
    <a class="cx-card cx-job" href="<?= e(url('careers/jobs', ['a' => 'view', 'id' => $j['id']])) ?>"><?= avatar($j['logo'], $j['iname'], 48) ?><span><strong><?= e($j['title']) ?></strong><?= $j['featured_until'] >= date('Y-m-d') ? ' <span class="badge text-bg-warning">' . e(t('Featured')) . '</span>' : '' ?><small><?= e($j['iname']) ?> · <?= e($j['city']) ?> · <?= e(t(ucfirst(str_replace('_', ' ', $j['employment_type'])))) ?></small></span></a>
  <?php endforeach; if (!$jobs) echo '<div class="cx-card p-3">' . empty_state(t('No open vacancies right now.'), 'briefcase') . '</div>'; endif; ?>
  <?php foreach ($posts as $p) echo render_post($p); ?>
  <?php if ($view !== 'careers' && !$posts) echo '<div class="cx-card p-3">' . empty_state($view === 'following' ? t('Follow educators and pages to see their posts here.') : t('Nothing to show yet. Start the conversation!'), 'chat-square-heart') . '</div>'; ?>
  <?php if (count($posts) === $lim): ?><a class="btn cx-btn-grey w-100 mb-3" href="<?= e(url('connect/feed', ['view' => $view, 'p' => $page + 1])) ?>"><?= e(t('See more posts')) ?></a><?php endif; ?>
 </div>

 <aside class="cx-rail" aria-label="<?= e(t('Suggestions')) ?>">
  <?php if ($comp && $comp['percent'] < 100): ?>
  <div class="cx-rail-block">
    <div class="cx-rail-h"><?= e(t('Profile strength')) ?> <span><?= $comp['percent'] ?>%</span></div>
    <div class="cx-meter"><span style="width:<?= $comp['percent'] ?>%"></span></div>
    <?php foreach (array_slice($comp['missing'], 0, 2) as $m): ?><div class="small text-muted mt-1"><i class="bi bi-plus-circle"></i> <?= e(t($m)) ?></div><?php endforeach; ?>
    <a class="small fw-semibold" href="<?= e(url('connect/profile', ['a' => 'edit'])) ?>"><?= e(t('Improve profile')) ?></a>
  </div>
  <?php endif; ?>
  <?php if ($jobs && $view !== 'careers'): ?>
  <div class="cx-rail-block">
    <div class="cx-rail-h"><?= e(t('Jobs for you')) ?> <a href="<?= e(url('careers/jobs')) ?>"><?= e(t('See all')) ?></a></div>
    <?php foreach ($jobs as $j): ?><a class="cx-rail-item" href="<?= e(url('careers/jobs', ['a' => 'view', 'id' => $j['id']])) ?>"><?= avatar($j['logo'], $j['iname'], 40) ?><span><strong><?= e($j['title']) ?></strong><small><?= e($j['iname']) ?> · <?= e($j['city']) ?></small></span></a><?php endforeach; ?>
  </div>
  <?php endif; ?>
  <?php if ($suggest): ?>
  <div class="cx-rail-block">
    <div class="cx-rail-h"><?= e(t('People you may know')) ?> <a href="<?= e(url('connect/network', ['a' => 'discover'])) ?>"><?= e(t('See all')) ?></a></div>
    <?php foreach ($suggest as $s): ?>
      <div class="cx-rail-item"><a href="<?= e(url('connect/profile', ['id' => $s['id']])) ?>"><?= avatar(user_photo((int)$s['id']), $s['name'], 40) ?></a><span><a class="text-reset" href="<?= e(url('connect/profile', ['id' => $s['id']])) ?>"><strong><?= e($s['name']) ?></strong></a><small><?= e(mb_strimwidth((string)$s['headline'], 0, 46, '…')) ?></small></span>
        <?= post_button(url('connect/network', ['a' => 'connect']), '<i class="bi bi-person-plus-fill"></i>', 'cx-round sm blue', '', ['id' => $s['id']]) ?></div>
    <?php endforeach; ?>
  </div>
  <?php endif; ?>
  <?php if ($contacts): ?>
  <div class="cx-rail-block">
    <div class="cx-rail-h"><?= e(t('Contacts')) ?></div>
    <?php foreach ($contacts as $c): ?><a class="cx-rail-item compact" href="<?= e(url('connect/messages', ['a' => 'start', 'to' => $c['id']])) ?>"><?= avatar(user_photo((int)$c['id']), $c['name'], 32) ?><span><?= e($c['name']) ?></span></a><?php endforeach; ?>
  </div>
  <?php endif; ?>
  <div class="cx-rail-block">
    <div class="cx-rail-h"><?= e(t('Trending topics')) ?></div>
    <?php $tags = all('SELECT h.tag, COUNT(*) n FROM post_hashtags ph JOIN hashtags h ON h.id=ph.hashtag_id JOIN posts p ON p.id=ph.post_id WHERE p.created_at > NOW() - INTERVAL 30 DAY AND p.status="active" GROUP BY h.id ORDER BY n DESC LIMIT 8'); foreach ($tags as $h): ?><a class="chip" href="<?= e(url('connect/search', ['q' => '#' . $h['tag']])) ?>">#<?= e($h['tag']) ?></a><?php endforeach; if (!$tags) echo '<span class="small text-muted">' . e(t('Use #hashtags in your posts to start a topic.')) . '</span>'; ?>
  </div>
 </aside>
</div>
<?php connect_layout_end();
