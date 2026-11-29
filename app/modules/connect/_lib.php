<?php
/** CREDORA Connect shared helpers: privacy, relationships, post rendering, profile completeness. */

function is_blocked_between(int $a, int $b): bool
{
    return (bool) val('SELECT 1 FROM blocks WHERE (blocker_id=? AND blocked_id=?) OR (blocker_id=? AND blocked_id=?)', [$a, $b, $b, $a]);
}

function is_connected(int $a, int $b): bool
{
    return (bool) val("SELECT 1 FROM connection_requests WHERE status='accepted' AND ((from_id=? AND to_id=?) OR (from_id=? AND to_id=?))", [$a, $b, $b, $a]);
}

function is_following(int $a, int $b): bool
{
    return (bool) val('SELECT 1 FROM follows WHERE follower_id=? AND followee_id=?', [$a, $b]);
}

function connection_ids(int $u): array
{
    return array_map('intval', array_column(all("SELECT IF(from_id=?, to_id, from_id) id FROM connection_requests WHERE status='accepted' AND (from_id=? OR to_id=?)", [$u, $u, $u]), 'id'));
}

/** Field-level privacy (EC-FR-005): public | connections | private */
function can_view_field(array $profile, string $field, int $viewer): bool
{
    if ((int)$profile['user_id'] === $viewer) return true;
    $vis = json_decode((string)($profile['visibility'] ?? ''), true) ?: [];
    $level = $vis[$field] ?? (in_array($field, ['public_email', 'public_phone'], true) ? 'connections' : 'public');
    if ($level === 'public') return true;
    if ($level === 'connections') return $viewer && is_connected((int)$profile['user_id'], $viewer);
    return false;
}

function profile_completeness(int $uid): array
{
    $p = one('SELECT * FROM teacher_profiles WHERE user_id=?', [$uid]) ?? [];
    $counts = pairs('SELECT section, COUNT(*) FROM profile_items WHERE user_id=? GROUP BY section', [$uid]);
    $checks = [
        'photo' => [!empty($p['photo']), 'Profile photo'], 'headline' => [!empty($p['headline']), 'Headline'], 'bio' => [!empty($p['bio']) && mb_strlen($p['bio']) > 60, 'Biography (60+ characters)'],
        'location' => [!empty($p['city']), 'Location'], 'subjects' => [!empty($p['subjects']), 'Subjects taught'], 'levels' => [!empty($p['levels']), 'Teaching levels'],
        'experience' => [!empty($counts['experience']), 'Work experience'], 'education' => [!empty($counts['education']), 'Education'], 'certification' => [!empty($counts['certification']), 'Certificates / qualifications'],
        'skill' => [($counts['skill'] ?? 0) >= 3, 'At least 3 skills'], 'language' => [!empty($counts['language']), 'Languages'],
    ];
    $done = count(array_filter($checks, fn($c) => $c[0]));
    return ['percent' => (int) round($done * 100 / count($checks)), 'missing' => array_values(array_map(fn($c) => $c[1], array_filter($checks, fn($c) => !$c[0])))];
}

function linkify(string $text): string
{
    $h = e($text);
    $h = preg_replace('~(https?://[^\s<]+)~', '<a href="$1" target="_blank" rel="noopener nofollow ugc">$1</a>', $h);
    $h = preg_replace_callback('/(^|\s)#([\p{L}\p{N}_]{2,40})/u', fn($m) => $m[1] . '<a href="' . e(url('connect/search', ['q' => '#' . $m[2]])) . '">#' . $m[2] . '</a>', $h);
    $h = preg_replace_callback('/(^|\s)@([\p{L}\p{N}_.]{2,40})/u', fn($m) => $m[1] . '<a href="' . e(url('connect/search', ['q' => $m[2]])) . '">@' . $m[2] . '</a>', $h);
    return $h;
}

function save_hashtags(int $postId, string $body): void
{
    preg_match_all('/#([\p{L}\p{N}_]{2,40})/u', $body, $m);
    foreach (array_unique(array_map('mb_strtolower', $m[1])) as $tag) {
        q('INSERT IGNORE INTO hashtags (tag) VALUES (?)', [$tag]);
        $hid = (int) val('SELECT id FROM hashtags WHERE tag=?', [$tag]);
        q('INSERT IGNORE INTO post_hashtags (post_id, hashtag_id) VALUES (?,?)', [$postId, $hid]);
    }
}

function user_photo(int $uid): ?string
{
    static $c = [];
    return $c[$uid] ??= (val('SELECT photo FROM teacher_profiles WHERE user_id=?', [$uid]) ?: (val('SELECT logo FROM institution_pages WHERE owner_id=? LIMIT 1', [$uid]) ?: null));
}

function user_badge(array $u): string
{
    $h = '';
    if (in_array($u['plan_code'] ?? '', ['connect_pro', 'career_boost'], true) && (empty($u['plan_expires']) || strtotime($u['plan_expires']) >= strtotime('today'))) $h .= ' <i class="bi bi-patch-check-fill text-primary" title="' . e(t('Pro member')) . '"></i>';
    if (($u['type'] ?? '') === 'institution' && val("SELECT 1 FROM institution_pages WHERE owner_id=? AND verification='verified'", [$u['id']])) $h .= ' <span class="badge badge-verified">' . e(t('Verified school')) . '</span>';
    return $h;
}

/** Render a post card (EC-FR-010/011). Social-style card: author, body, media, reaction summary, action bar. */
function render_post(array $p, bool $full = false): string
{
    $me = puid();
    $author = one('SELECT id, name, type, plan_code, plan_expires FROM platform_users WHERE id=?', [$p['user_id']]);
    $page = !empty($p['page_id']) ? one('SELECT id, name, slug, avatar, category FROM pages WHERE id=?', [$p['page_id']]) : null;
    $headline = $page ? t(ucfirst((string)$page['category'])) : (string) val('SELECT headline FROM teacher_profiles WHERE user_id=?', [$p['user_id']]);
    $who = $page ? ['href' => url('connect/pages', ['a' => 'view', 'id' => $page['id']]), 'name' => $page['name'], 'avatar' => $page['avatar'] ? '<img src="' . e(file_url($page['avatar'])) . '" class="rounded-circle object-fit-cover" width="40" height="40" alt="">' : page_avatar_fallback($page['name'], 40), 'badge' => '']
        : ['href' => url('connect/profile', ['id' => $author['id']]), 'name' => $author['name'], 'avatar' => avatar(user_photo((int)$author['id']), $author['name'], 40), 'badge' => user_badge($author)];
    $h = '<article class="cx-card cx-post" id="post-' . (int)$p['id'] . '">';
    if (!empty($p['repost_of'])) {
        $orig = one("SELECT * FROM posts WHERE id=? AND status='active'", [$p['repost_of']]);
        $h .= '<div class="cx-post-head"><a href="' . e($who['href']) . '">' . $who['avatar'] . '</a><div class="cx-post-who"><a href="' . e($who['href']) . '">' . e($who['name']) . '</a> <span class="text-muted fw-normal">' . e(t('shared a post')) . '</span><div class="cx-post-meta">' . e(ago($p['created_at'])) . ' · <i class="bi bi-globe-americas"></i></div></div></div>';
        if ($p['body']) $h .= '<div class="cx-post-body">' . linkify($p['body']) . '</div>';
        if ($orig) { $orig['_inner'] = true; $h .= '<div class="cx-post-inner">' . render_post($orig) . '</div>'; }
        else $h .= '<div class="cx-post-body text-muted small">' . e(t('The original post is no longer available.')) . '</div>';
        return $h . cx_post_actions($p, $full, $me) . '</article>';
    }
    $groupLink = $p['group_id'] ? ' <i class="bi bi-caret-right-fill x-small text-muted"></i> <a href="' . e(url('connect/groups', ['a' => 'view', 'id' => $p['group_id']])) . '">' . e((string)val('SELECT name FROM communities WHERE id=?', [$p['group_id']])) . '</a>' : '';
    $aud = $p['visibility'] === 'connections' ? '<i class="bi bi-people-fill" title="' . e(t('Connections only')) . '"></i>' : '<i class="bi bi-globe-americas" title="' . e(t('Anyone')) . '"></i>';
    $h .= '<div class="cx-post-head"><a href="' . e($who['href']) . '">' . $who['avatar'] . '</a><div class="cx-post-who"><a href="' . e($who['href']) . '">' . e($who['name']) . '</a>' . $who['badge'] . $groupLink . '<div class="cx-post-meta">' . ($headline ? e(mb_strimwidth($headline, 0, 60, '…')) . ' · ' : '') . '<a href="' . e(url('connect/post', ['id' => $p['id']])) . '">' . e(ago($p['created_at'])) . '</a>' . ($p['updated_at'] ? ' · ' . e(t('edited')) : '') . ' · ' . $aud . '</div></div>';
    if ($me && empty($p['_inner'])) {
        $h .= '<div class="dropdown"><button class="cx-round sm" data-bs-toggle="dropdown" aria-label="' . e(t('Post options')) . '"><i class="bi bi-three-dots"></i></button><ul class="dropdown-menu dropdown-menu-end">';
        if ((int)$p['user_id'] === $me) {
            $h .= '<li><a class="dropdown-item" href="' . e(url('connect/post', ['a' => 'edit', 'id' => $p['id']])) . '"><i class="bi bi-pencil me-2"></i>' . e(t('Edit post')) . '</a></li><li>' . post_button(url('connect/post', ['a' => 'delete']), '<i class="bi bi-trash me-2"></i>' . e(t('Delete')), 'dropdown-item text-danger', t('Delete this post?'), ['id' => $p['id']]) . '</li>';
        } else {
            $h .= '<li>' . post_button(url('connect/network', ['a' => 'mute']), '<i class="bi bi-eye-slash me-2"></i>' . e(t('Hide posts from :n', ['n' => explode(' ', $author['name'])[0]])), 'dropdown-item', '', ['id' => $p['user_id']]) . '</li><li><a class="dropdown-item" href="' . e(url('connect/post', ['a' => 'report', 'type' => 'post', 'id' => $p['id']])) . '"><i class="bi bi-flag me-2"></i>' . e(t('Report post')) . '</a></li>';
        }
        $h .= '</ul></div>';
    }
    $h .= '</div>';
    if ($p['kind'] === 'achievement') $h .= '<div class="cx-post-tag gold"><i class="bi bi-trophy-fill"></i> ' . e(t('Achievement')) . '</div>';
    if ($p['kind'] === 'discussion') $h .= '<div class="cx-post-tag"><i class="bi bi-chat-square-text-fill"></i> ' . e(t('Discussion')) . '</div>';
    if ($p['kind'] === 'announcement') $h .= '<div class="cx-post-tag red"><i class="bi bi-megaphone-fill"></i> ' . e(t('Announcement')) . '</div>';
    $body = (string)$p['body'];
    $short = !$full && mb_strlen($body) > 400;
    // Short text-only posts get the large "status" style
    $big = !$p['media_path'] && !$p['link_url'] && $p['kind'] !== 'poll' && mb_strlen($body) <= 90 && !str_contains($body, "\n");
    if ($body !== '') $h .= '<div class="cx-post-body' . ($big ? ' big' : '') . '">' . linkify($short ? mb_substr($body, 0, 400) . '…' : $body) . ($short ? ' <a class="fw-semibold" href="' . e(url('connect/post', ['id' => $p['id']])) . '">' . e(t('See more')) . '</a>' : '') . '</div>';
    if ($p['media_path']) {
        if (str_starts_with((string)$p['media_mime'], 'image/')) $h .= '<a class="cx-post-media" href="' . e(url('connect/post', ['id' => $p['id']])) . '"><img loading="lazy" src="' . e(file_url($p['media_path'])) . '" alt=""></a>';
        elseif (str_starts_with((string)$p['media_mime'], 'video/')) $h .= '<div class="cx-post-media"><video controls preload="metadata" playsinline src="' . e(file_url($p['media_path'])) . '"></video></div>';
        else $h .= '<a class="cx-post-file" href="' . e(file_url($p['media_path'])) . '"><i class="bi bi-file-earmark-text-fill"></i><span>' . e(t('Open document')) . '<small>' . e(strtoupper(pathinfo((string)$p['media_path'], PATHINFO_EXTENSION))) . '</small></span></a>';
    }
    if ($p['link_url']) $h .= '<a class="cx-post-link" href="' . e($p['link_url']) . '" target="_blank" rel="noopener nofollow ugc"><i class="bi bi-link-45deg"></i><span>' . e(parse_url($p['link_url'], PHP_URL_HOST)) . '<small>' . e(mb_strimwidth($p['link_url'], 0, 80, '…')) . '</small></span></a>';
    if ($p['kind'] === 'poll') {
        $opts = all('SELECT o.*, (SELECT COUNT(*) FROM poll_votes v WHERE v.option_id=o.id) n FROM poll_options o WHERE o.post_id=?', [$p['id']]);
        $total = max(1, array_sum(array_column($opts, 'n')));
        $mine = $me ? val('SELECT option_id FROM poll_votes WHERE post_id=? AND user_id=?', [$p['id'], $me]) : null;
        $h .= '<div class="cx-poll">';
        foreach ($opts as $o) {
            $pct = round($o['n'] * 100 / $total);
            $h .= $mine || !$me ? '<div class="cx-poll-row' . ((int)$mine === (int)$o['id'] ? ' mine' : '') . '"><span class="bar" style="width:' . $pct . '%"></span><span class="lbl">' . e($o['label']) . ((int)$mine === (int)$o['id'] ? ' <i class="bi bi-check-circle-fill"></i>' : '') . '</span><span class="pct">' . $pct . '%</span></div>'
                : post_button(url('connect/post', ['a' => 'vote']), e($o['label']), 'cx-poll-btn', '', ['id' => $p['id'], 'option' => $o['id']]);
        }
        $h .= '<div class="x-small text-muted">' . array_sum(array_column($opts, 'n')) . ' ' . e(t('votes')) . '</div></div>';
    }
    if (!empty($p['_inner'])) return $h . '</article>';
    return $h . cx_post_actions($p, $full, $me) . '</article>';
}

const CX_REACTIONS = ['like' => ['👍', 'Like'], 'celebrate' => ['🎉', 'Celebrate'], 'insightful' => ['💡', 'Insightful'], 'support' => ['🤝', 'Support']];

/** Reaction summary, action bar (react / comment / share / save) and, on the post page, the comment thread. */
function cx_post_actions(array $p, bool $full, int $me): string
{
    $rc = pairs('SELECT type, COUNT(*) FROM reactions WHERE post_id=? GROUP BY type ORDER BY COUNT(*) DESC', [$p['id']]);
    $mineR = $me ? val('SELECT type FROM reactions WHERE post_id=? AND user_id=?', [$p['id'], $me]) : null;
    $nc = (int) val("SELECT COUNT(*) FROM comments WHERE post_id=? AND status='active'", [$p['id']]);
    $nr = (int) val("SELECT COUNT(*) FROM posts WHERE repost_of=? AND status='active'", [$p['id']]);
    $saved = $me ? (bool) val('SELECT 1 FROM bookmarks WHERE post_id=? AND user_id=?', [$p['id'], $me]) : false;
    $total = array_sum($rc);
    $h = '';
    if ($total || $nc || $nr) {
        $h .= '<div class="cx-post-stats"><span class="cx-reacts">';
        foreach (array_slice(array_keys($rc), 0, 3) as $k) $h .= '<i>' . (CX_REACTIONS[$k][0] ?? '') . '</i>';
        $h .= $total ? ' ' . $total : '';
        $h .= '</span><span>' . ($nc ? '<a href="' . e(url('connect/post', ['id' => $p['id']])) . '#comments">' . $nc . ' ' . e($nc === 1 ? t('comment') : t('comments')) . '</a>' : '') . ($nc && $nr ? ' · ' : '') . ($nr ? $nr . ' ' . e($nr === 1 ? t('share') : t('shares')) : '') . '</span></div>';
    }
    if ($me) {
        $cur = $mineR ? CX_REACTIONS[$mineR] ?? CX_REACTIONS['like'] : null;
        $h .= '<div class="cx-post-bar"><div class="cx-react-wrap">';
        $h .= post_button(url('connect/post', ['a' => 'react']), $cur ? '<span class="cx-r-emoji">' . $cur[0] . '</span> ' . e(t($cur[1])) : '<i class="bi bi-hand-thumbs-up"></i> ' . e(t('Like')), 'cx-act' . ($cur ? ' on' : ''), '', ['id' => $p['id'], 'type' => $mineR ?: 'like']);
        $h .= '<div class="cx-react-pick" role="group" aria-label="' . e(t('Reactions')) . '">';
        foreach (CX_REACTIONS as $k => [$emo, $label]) $h .= post_button(url('connect/post', ['a' => 'react']), '<span title="' . e(t($label)) . '">' . $emo . '</span>', 'cx-r', '', ['id' => $p['id'], 'type' => $k]);
        $h .= '</div></div>';
        $h .= '<a class="cx-act" href="' . e(url('connect/post', ['id' => $p['id']])) . '#comment-box"><i class="bi bi-chat"></i> ' . e(t('Comment')) . '</a>';
        $h .= post_button(url('connect/post', ['a' => 'repost']), '<i class="bi bi-share"></i> ' . e(t('Share')), 'cx-act', '', ['id' => $p['id']]);
        $h .= post_button(url('connect/post', ['a' => 'bookmark']), '<i class="bi bi-bookmark' . ($saved ? '-fill' : '') . '"></i> <span class="d-none d-sm-inline">' . e($saved ? t('Saved') : t('Save')) . '</span>', 'cx-act' . ($saved ? ' on' : ''), '', ['id' => $p['id']]);
        $h .= '</div>';
    }
    if ($full) {
        $comments = all("SELECT c.*, u.name FROM comments c JOIN platform_users u ON u.id=c.user_id WHERE c.post_id=? AND c.status='active' ORDER BY COALESCE(c.parent_id, c.id), c.id", [$p['id']]);
        $h .= '<div id="comments" class="cx-comments">';
        foreach ($comments as $c) {
            if ($me && is_blocked_between($me, (int)$c['user_id'])) continue;
            $h .= '<div class="cx-comment' . ($c['parent_id'] ? ' reply' : '') . '"><a href="' . e(url('connect/profile', ['id' => $c['user_id']])) . '">' . avatar(user_photo((int)$c['user_id']), $c['name'], $c['parent_id'] ? 26 : 32) . '</a><div><div class="cx-bubble"><a class="fw-semibold" href="' . e(url('connect/profile', ['id' => $c['user_id']])) . '">' . e($c['name']) . '</a><div>' . linkify($c['body']) . '</div></div><div class="cx-comment-meta">' . e(ago($c['created_at']));
            if ($me) {
                $h .= ' · <a href="#" onclick="var f=this.closest(\'.cx-comment\').nextElementSibling;f.classList.toggle(\'d-none\');f.querySelector(\'input[name=body]\').focus();return false">' . e(t('Reply')) . '</a>';
                if ((int)$c['user_id'] === $me || (int)$p['user_id'] === $me) $h .= ' · ' . post_button(url('connect/post', ['a' => 'comment_delete']), e(t('Delete')), 'btn-link p-0 border-0 x-small text-danger', '', ['id' => $c['id']]);
                else $h .= ' · <a href="' . e(url('connect/post', ['a' => 'report', 'type' => 'comment', 'id' => $c['id']])) . '">' . e(t('Report')) . '</a>';
            }
            $h .= '</div></div></div>';
            if ($me) $h .= '<form method="post" action="' . e(url('connect/post', ['a' => 'comment'])) . '" class="cx-comment-form reply d-none">' . csrf_field() . '<input type="hidden" name="id" value="' . (int)$p['id'] . '"><input type="hidden" name="parent" value="' . (int)($c['parent_id'] ?: $c['id']) . '"><input name="body" required placeholder="' . e(t('Write a reply…')) . '" autocomplete="off"><button aria-label="' . e(t('Reply')) . '"><i class="bi bi-send-fill"></i></button></form>';
        }
        if ($me) $h .= '<form method="post" action="' . e(url('connect/post', ['a' => 'comment'])) . '" class="cx-comment-form" id="comment-box">' . csrf_field() . avatar(user_photo($me), '', 32) . '<input type="hidden" name="id" value="' . (int)$p['id'] . '"><input name="body" required placeholder="' . e(t('Write a comment…')) . '" autocomplete="off"><button aria-label="' . e(t('Comment')) . '"><i class="bi bi-send-fill"></i></button></form>';
        $h .= '</div>';
    }
    return $h;
}

/** SQL condition: story $a is visible to viewer ? (public, own, or a connection's; never from a blocked account). */
function story_visible_sql(string $a = 's'): string
{
    return "$a.expires_at>NOW() AND ($a.audience='public' OR $a.user_id=? OR ($a.audience='connections' AND EXISTS (SELECT 1 FROM connection_requests cr WHERE cr.status='accepted' AND ((cr.from_id=$a.user_id AND cr.to_id=?) OR (cr.to_id=$a.user_id AND cr.from_id=?))))) AND $a.user_id NOT IN (SELECT blocked_id FROM blocks WHERE blocker_id=?) AND $a.user_id NOT IN (SELECT blocker_id FROM blocks WHERE blocked_id=?)";
}

/** One entry per person with active stories: their newest story plus how many the viewer has not seen. Own first, then unseen, then newest. */
function story_tray(int $uid, int $limit = 30): array
{
    return all('SELECT s.*, u.name, x.unseen, x.n FROM stories s JOIN platform_users u ON u.id=s.user_id
        JOIN (SELECT s1.user_id, MAX(s1.id) last_id, COUNT(*) n, SUM(s1.user_id<>? AND NOT EXISTS (SELECT 1 FROM story_views v WHERE v.story_id=s1.id AND v.user_id=?)) unseen
              FROM stories s1 WHERE ' . story_visible_sql('s1') . ' GROUP BY s1.user_id) x ON x.last_id=s.id
        ORDER BY s.user_id=? DESC, x.unseen>0 DESC, s.created_at DESC LIMIT ' . (int)$limit, [$uid, $uid, $uid, $uid, $uid, $uid, $uid, $uid]);
}

function story_card_bg(array $s): string
{
    if ($s['kind'] === 'photo' && $s['media_path']) return 'background-image:url(' . e(file_url($s['media_path'])) . ')';
    return 'background:' . e(preg_match('/^#[0-9a-fA-F]{6}$/', (string)$s['bg_color']) ? $s['bg_color'] : '#1F47C9');
}

/** "What's on your mind?" card that opens the full composer. $hidden: extra fields (group / page). */
function cx_composer(array $me, array $hidden = [], ?string $placeholder = null, ?string $asName = null, ?string $asAvatar = null): string
{
    $uid = (int)$me['id'];
    $first = explode(' ', $me['name'])[0];
    $placeholder ??= t('What’s on your mind, :n?', ['n' => $first]);
    $av = $asAvatar ?? avatar(user_photo($uid), $me['name'], 40);
    $id = 'cmp' . substr(md5(json_encode($hidden)), 0, 6);
    $open = get('compose') ? ' data-autoopen="1"' : '';
    $h = '<div class="cx-card cx-compose"' . $open . '><div class="cx-compose-row">' . $av . '<button type="button" class="cx-compose-input" data-bs-toggle="modal" data-bs-target="#' . $id . '">' . e($placeholder) . '</button></div>'
        . '<div class="cx-compose-acts"><button type="button" data-bs-toggle="modal" data-bs-target="#' . $id . '" data-pick="media"><i class="bi bi-images" style="color:#45BD62"></i> ' . e(t('Photo/video')) . '</button>'
        . '<button type="button" data-bs-toggle="modal" data-bs-target="#' . $id . '" data-kind="poll"><i class="bi bi-bar-chart-fill" style="color:#1877F2"></i> ' . e(t('Poll')) . '</button>'
        . '<button type="button" data-bs-toggle="modal" data-bs-target="#' . $id . '" data-kind="achievement"><i class="bi bi-trophy-fill" style="color:#F7B928"></i> ' . e(t('Achievement')) . '</button></div></div>';
    $kinds = ['text' => t('Post'), 'discussion' => t('Discussion'), 'achievement' => t('Achievement'), 'poll' => t('Poll')];
    if (!empty($hidden['group']) && val("SELECT 1 FROM community_members WHERE community_id=? AND user_id=? AND status='active' AND role IN ('owner','moderator')", [$hidden['group'], $uid])) $kinds['announcement'] = t('Announcement');
    $h .= '<div class="modal fade cx-modal" id="' . $id . '" tabindex="-1" aria-labelledby="' . $id . 't" aria-hidden="true"><div class="modal-dialog modal-dialog-centered modal-fullscreen-sm-down"><form method="post" enctype="multipart/form-data" action="' . e(url('connect/post', ['a' => 'create'])) . '" class="modal-content">' . csrf_field();
    foreach ($hidden as $k => $v) $h .= '<input type="hidden" name="' . e($k) . '" value="' . e($v) . '">';
    $h .= '<div class="modal-header"><h2 class="modal-title h5 w-100 text-center" id="' . $id . 't">' . e(t('Create post')) . '</h2><button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="' . e(t('Close')) . '"></button></div>'
        . '<div class="modal-body"><div class="cx-compose-who">' . $av . '<div><strong>' . e($asName ?? $me['name']) . '</strong><div class="d-flex gap-1 mt-1">'
        . (empty($hidden) ? '<select class="cx-mini-select" name="visibility" aria-label="' . e(t('Audience')) . '">' . sel(['public' => '🌐 ' . t('Anyone'), 'connections' => '👥 ' . t('Connections only')], 'public', false) . '</select>' : '')
        . '<select class="cx-mini-select" name="kind" data-kind-select aria-label="' . e(t('Post type')) . '">' . sel($kinds, !empty($hidden['group']) ? 'discussion' : 'text', false) . '</select></div></div></div>'
        . '<textarea class="cx-compose-text" name="body" rows="4" placeholder="' . e($placeholder) . '"></textarea>'
        . '<div class="cx-compose-preview" hidden><img alt=""><video controls playsinline></video><span class="cx-compose-file"></span><button type="button" class="cx-round sm cx-compose-clear" aria-label="' . e(t('Remove')) . '"><i class="bi bi-x-lg"></i></button></div>'
        . '<div class="cx-compose-poll" hidden><input class="form-control form-control-sm mb-1" name="poll_options" placeholder="' . e(t('Options separated by | e.g. Yes|No|Not sure')) . '"></div>'
        . '<div class="cx-compose-addbar"><span>' . e(t('Add to your post')) . '</span><label class="cx-round sm" title="' . e(t('Photo/video')) . '"><i class="bi bi-images" style="color:#45BD62"></i><input type="file" name="media" accept="image/*,video/*,.pdf,.doc,.docx,.ppt,.pptx" hidden></label>'
        . '<button type="button" class="cx-round sm" data-toggle-link title="' . e(t('Link')) . '"><i class="bi bi-link-45deg" style="color:#1877F2"></i></button></div>'
        . '<input class="form-control form-control-sm mt-2" name="link_url" type="url" placeholder="https://…" hidden>'
        . '</div><div class="modal-footer border-0 pt-0"><button class="btn btn-primary w-100 fw-semibold">' . e(t('Post')) . '</button><a class="small text-center w-100" href="' . e(url('connect/ai', ['tool' => 'post'])) . '"><i class="bi bi-stars"></i> ' . e(t('Help me write')) . '</a></div></form></div></div>';
    return $h;
}

function page_avatar_fallback(string $name, int $size): string
{
    $hue = crc32($name) % 360;
    return '<span class="avatar-fallback text-white" style="width:' . $size . 'px;height:' . $size . 'px;font-size:' . (int)($size / 2.6) . 'px;background:hsl(' . $hue . ' 65% 45%)">' . e(initials($name)) . '</span>';
}

/** Posts visible to the viewer: public, or connections-only from a connection; never from blocked/muted accounts. */
function feed_visibility_sql(int $me): array
{
    return [
        "p.status='active' AND p.user_id NOT IN (SELECT blocked_id FROM blocks WHERE blocker_id=?) AND p.user_id NOT IN (SELECT blocker_id FROM blocks WHERE blocked_id=?) AND p.user_id NOT IN (SELECT muted_id FROM mutes WHERE muter_id=?)
         AND (p.visibility='public' OR p.user_id=? OR EXISTS (SELECT 1 FROM connection_requests cr WHERE cr.status='accepted' AND ((cr.from_id=p.user_id AND cr.to_id=?) OR (cr.to_id=p.user_id AND cr.from_id=?))))
         AND (p.group_id IS NULL OR EXISTS (SELECT 1 FROM communities g WHERE g.id=p.group_id AND g.privacy='public') OR EXISTS (SELECT 1 FROM community_members gm WHERE gm.community_id=p.group_id AND gm.user_id=? AND gm.status='active'))",
        [$me, $me, $me, $me, $me, $me, $me],
    ];
}
