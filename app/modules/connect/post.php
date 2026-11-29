<?php
/** Post actions: create, edit, delete, react, comment, repost, bookmark, vote, report (EC-FR-010..012, 032). */
require_once __DIR__ . '/_lib.php';
$me = require_pu();
$uid = (int)$me['id'];
$a = action();

function visible_post(int $id, int $uid): array
{
    [$vis, $args] = feed_visibility_sql($uid);
    $p = one("SELECT p.* FROM posts p WHERE p.id=? AND $vis", array_merge([$id], $args));
    if (!$p) abort(404, t('This post is not available.'));
    return $p;
}

if (is_post()) {
    csrf_check();
    switch ($a) {
        case 'create':
            $body = trim((string)post('body'));
            $kind = in_array(post('kind'), ['text', 'discussion', 'achievement', 'poll', 'link'], true) ? post('kind') : 'text';
            $group = int_in('group') ?: null;
            if ($group && !val("SELECT 1 FROM community_members WHERE community_id=? AND user_id=? AND status='active'", [$group, $uid])) abort(403);
            if ($group && post('kind') === 'announcement' && val("SELECT 1 FROM community_members WHERE community_id=? AND user_id=? AND status='active' AND role IN ('owner','moderator')", [$group, $uid])) $kind = 'announcement';
            $page = int_in('page') ?: null; // post as a Page the user owns
            if ($page && !val("SELECT 1 FROM pages WHERE id=? AND owner_id=? AND status='active'", [$page, $uid])) abort(403);
            $media = null;
            try { $media = handle_upload('media', 'posts'); } catch (RuntimeException $e) { flash('error', $e->getMessage()); back(); }
            $link = filter_var(post('link_url'), FILTER_VALIDATE_URL) && preg_match('#^https?://#', (string)post('link_url')) ? post('link_url') : null;
            if ($body === '' && !$media && !$link) { flash('error', t('Write something or attach a file.')); back(); }
            if ($media) $kind = $kind === 'text' ? (str_starts_with($media['mime'], 'image/') ? 'photo' : (str_starts_with($media['mime'], 'video/') ? 'video' : 'document')) : $kind;
            $opts = $kind === 'poll' ? array_values(array_filter(array_map('trim', explode('|', (string)post('poll_options'))))) : [];
            if ($kind === 'poll' && count($opts) < 2) { flash('error', t('A poll needs at least two options separated by |.')); back(); }
            $id = tx(function () use ($uid, $body, $kind, $group, $page, $media, $link, $opts) {
                $id = insert('posts', ['user_id' => $uid, 'group_id' => $group, 'page_id' => $page, 'kind' => $kind, 'body' => mb_substr($body, 0, 5000), 'media_path' => $media['path'] ?? null, 'media_mime' => $media['mime'] ?? null, 'link_url' => $link, 'visibility' => post('visibility') === 'connections' ? 'connections' : 'public']);
                foreach (array_slice($opts, 0, 6) as $o) insert('poll_options', ['post_id' => $id, 'label' => mb_substr($o, 0, 160)]);
                save_hashtags($id, $body);
                return $id;
            });
            if ($flags = moderation_flags($body)) {
                // AI-FR-028: flag for human review, never auto-remove
                insert('content_reports', ['reporter_id' => $uid, 'target_type' => 'post', 'target_id' => $id, 'reason' => 'spam', 'details' => 'Automatic flag: ' . implode(', ', $flags), 'source' => 'ai']);
            }
            // Mentions → notifications
            preg_match_all('/@([\p{L}\p{N}_.]{2,40})/u', $body, $mm);
            foreach (array_unique($mm[1]) as $handle) {
                $u = one('SELECT id FROM platform_users WHERE REPLACE(LOWER(name)," ","")=LOWER(?) OR LOWER(SUBSTRING_INDEX(email,"@",1))=LOWER(?) LIMIT 1', [$handle, $handle]);
                if ($u && (int)$u['id'] !== $uid) notify('platform', (int)$u['id'], t(':n mentioned you', ['n' => $me['name']]), mb_strimwidth($body, 0, 120, '…'), url('connect/post', ['id' => $id]));
            }
            audit('connect.post_create', 'post', $id);
            flash('success', t('Posted.'));
            redirect($group ? url('connect/groups', ['a' => 'view', 'id' => $group]) : ($page ? url('connect/pages', ['a' => 'view', 'id' => $page]) : url('connect/feed')));
        case 'update':
            $p = one('SELECT * FROM posts WHERE id=? AND user_id=? AND status="active"', [int_in('id'), $uid]);
            if (!$p) abort(404);
            update('posts', ['body' => mb_substr((string)post('body'), 0, 5000), 'updated_at' => date('Y-m-d H:i:s'), 'visibility' => post('visibility') === 'connections' ? 'connections' : 'public'], 'id=?', [$p['id']]);
            q('DELETE FROM post_hashtags WHERE post_id=?', [$p['id']]);
            save_hashtags((int)$p['id'], (string)post('body'));
            redirect(url('connect/post', ['id' => $p['id']]));
        case 'delete':
            $p = one('SELECT * FROM posts WHERE id=? AND user_id=?', [int_in('id'), $uid]);
            if (!$p) abort(404);
            update('posts', ['status' => 'deleted'], 'id=?', [$p['id']]); // retained per moderation/retention policy (EC-FR-012)
            audit('connect.post_delete', 'post', $p['id']);
            flash('success', t('Post deleted.'));
            redirect(url('connect/feed'));
        case 'react':
            $p = visible_post(int_in('id'), $uid);
            $type = in_array(post('type'), ['like', 'insightful', 'celebrate', 'support'], true) ? post('type') : 'like';
            $cur = val('SELECT type FROM reactions WHERE post_id=? AND user_id=?', [$p['id'], $uid]);
            if ($cur === $type) q('DELETE FROM reactions WHERE post_id=? AND user_id=?', [$p['id'], $uid]);
            else {
                q('INSERT INTO reactions (post_id, user_id, type) VALUES (?,?,?) ON DUPLICATE KEY UPDATE type=VALUES(type)', [$p['id'], $uid, $type]);
                if ((int)$p['user_id'] !== $uid && !$cur) notify('platform', (int)$p['user_id'], t(':n reacted to your post', ['n' => $me['name']]), '', url('connect/post', ['id' => $p['id']]));
            }
            redirect((back_url() ?: url('connect/feed')) . '#post-' . (int)$p['id']);
        case 'comment':
            $p = visible_post(int_in('id'), $uid);
            $body = trim((string)post('body'));
            if ($body === '') back();
            $parent = int_in('parent') ?: null;
            if ($parent && !val('SELECT 1 FROM comments WHERE id=? AND post_id=?', [$parent, $p['id']])) $parent = null;
            $cid = insert('comments', ['post_id' => $p['id'], 'user_id' => $uid, 'parent_id' => $parent, 'body' => mb_substr($body, 0, 2000)]);
            if ((int)$p['user_id'] !== $uid) notify('platform', (int)$p['user_id'], t(':n commented on your post', ['n' => $me['name']]), mb_strimwidth($body, 0, 100, '…'), url('connect/post', ['id' => $p['id']]));
            if ($flags = moderation_flags($body)) insert('content_reports', ['reporter_id' => $uid, 'target_type' => 'comment', 'target_id' => $cid, 'reason' => 'spam', 'details' => 'Automatic flag: ' . implode(', ', $flags), 'source' => 'ai']);
            redirect(url('connect/post', ['id' => $p['id']]) . '#comments');
        case 'comment_delete':
            $c = one('SELECT c.*, p.user_id owner FROM comments c JOIN posts p ON p.id=c.post_id WHERE c.id=?', [int_in('id')]);
            if (!$c || ((int)$c['user_id'] !== $uid && (int)$c['owner'] !== $uid)) abort(403);
            update('comments', ['status' => 'deleted'], 'id=?', [$c['id']]);
            back();
        case 'repost':
            $p = visible_post(int_in('id'), $uid);
            if ($p['visibility'] !== 'public') { flash('error', t('Only public posts can be reposted.')); back(); }
            if (!val('SELECT 1 FROM posts WHERE repost_of=? AND user_id=? AND status="active"', [$p['id'], $uid])) {
                insert('posts', ['user_id' => $uid, 'kind' => 'text', 'body' => mb_substr((string)post('body'), 0, 1000), 'repost_of' => $p['id']]);
                if ((int)$p['user_id'] !== $uid) notify('platform', (int)$p['user_id'], t(':n reposted your post', ['n' => $me['name']]), '', url('connect/post', ['id' => $p['id']]));
                flash('success', t('Reposted to your network.'));
            }
            back();
        case 'bookmark':
            $p = visible_post(int_in('id'), $uid);
            if (val('SELECT 1 FROM bookmarks WHERE post_id=? AND user_id=?', [$p['id'], $uid])) q('DELETE FROM bookmarks WHERE post_id=? AND user_id=?', [$p['id'], $uid]);
            else insert('bookmarks', ['post_id' => $p['id'], 'user_id' => $uid]);
            redirect((back_url() ?: url('connect/feed')) . '#post-' . (int)$p['id']);
        case 'vote':
            $p = visible_post(int_in('id'), $uid);
            if (val('SELECT 1 FROM poll_options WHERE id=? AND post_id=?', [int_in('option'), $p['id']])) q('INSERT IGNORE INTO poll_votes (post_id, user_id, option_id) VALUES (?,?,?)', [$p['id'], $uid, int_in('option')]);
            redirect((back_url() ?: url('connect/feed')) . '#post-' . (int)$p['id']);
        case 'report':
            $type = post('type');
            if (!in_array($type, ['post', 'comment', 'user', 'resource', 'message', 'job', 'group', 'story'], true)) abort(400);
            $reason = in_array(post('reason'), ['spam', 'harassment', 'inappropriate', 'misinformation', 'copyright', 'fake', 'other'], true) ? post('reason') : 'other';
            $rid = insert('content_reports', ['reporter_id' => $uid, 'target_type' => $type, 'target_id' => int_in('id'), 'reason' => $reason, 'details' => mb_substr((string)post('details'), 0, 2000)]);
            audit('connect.report', $type, int_in('id'), 'success', ['report' => $rid, 'reason' => $reason]);
            flash('success', t('Thank you. Our moderators will review this report.'));
            redirect(url('connect/feed'));
    }
}

function back_url(): ?string
{
    $ref = $_SERVER['HTTP_REFERER'] ?? '';
    return $ref && parse_url($ref, PHP_URL_HOST) === ($_SERVER['HTTP_HOST'] ?? '') ? preg_replace('/#.*$/', '', $ref) : null;
}

if ($a === 'report') {
    connect_layout_start(t('Report'));
    echo '<form method="post" action="' . e(url('connect/post', ['a' => 'report'])) . '" class="card shadow-sm" style="max-width:560px"><div class="card-body">' . csrf_field() . '<input type="hidden" name="type" value="' . e(get('type')) . '"><input type="hidden" name="id" value="' . int_in('id') . '"><h2 class="h6">' . e(t('Why are you reporting this?')) . '</h2><select class="form-select mb-2" name="reason">' . sel(['spam' => t('Spam or scam'), 'harassment' => t('Harassment'), 'inappropriate' => t('Inappropriate content'), 'misinformation' => t('Misinformation'), 'copyright' => t('Copyright infringement'), 'fake' => t('Fake account or credentials'), 'other' => t('Other')], 'spam', false) . '</select><textarea class="form-control mb-2" name="details" rows="3" placeholder="' . e(t('Details (optional)')) . '"></textarea><button class="btn btn-danger">' . e(t('Send report')) . '</button></div></form>';
    connect_layout_end();
    exit;
}

if ($a === 'edit') {
    $p = one('SELECT * FROM posts WHERE id=? AND user_id=? AND status="active"', [int_in('id'), $uid]);
    if (!$p) abort(404);
    connect_layout_start(t('Edit post'));
    echo '<form method="post" action="' . e(url('connect/post', ['a' => 'update'])) . '" class="card shadow-sm"><div class="card-body">' . csrf_field() . '<input type="hidden" name="id" value="' . (int)$p['id'] . '"><textarea class="form-control mb-2" name="body" rows="6">' . e($p['body']) . '</textarea><select class="form-select form-select-sm mb-2 w-auto" name="visibility">' . sel(['public' => t('Anyone'), 'connections' => t('Connections only')], $p['visibility'], false) . '</select><button class="btn btn-primary">' . e(t('Save')) . '</button></div></form>';
    connect_layout_end();
    exit;
}

$p = visible_post(int_in('id'), $uid);
connect_layout_start(t('Post'));
echo render_post($p, true);
connect_layout_end();
