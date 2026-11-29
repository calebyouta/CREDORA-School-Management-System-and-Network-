<?php
/** Network: connections, requests, follow, block/mute, discovery & explainable suggestions (EC-FR-030..034). */
require_once __DIR__ . '/_lib.php';
$me = require_pu();
$uid = (int)$me['id'];
$a = action();

if (is_post()) {
    csrf_check();
    $target = int_in('id');
    if ($target && ($target === $uid || !val('SELECT 1 FROM platform_users WHERE id=? AND status="active"', [$target]))) abort(400);
    switch ($a) {
        case 'connect':
            if (is_blocked_between($uid, $target)) abort(403);
            $ex = one('SELECT * FROM connection_requests WHERE (from_id=? AND to_id=?) OR (from_id=? AND to_id=?)', [$uid, $target, $target, $uid]);
            if ($ex && $ex['status'] === 'pending' && (int)$ex['to_id'] === $uid) { update('connection_requests', ['status' => 'accepted', 'responded_at' => date('Y-m-d H:i:s')], 'id=?', [$ex['id']]); flash('success', t('You are now connected.')); back(); }
            if ($ex && in_array($ex['status'], ['pending', 'accepted'], true)) back();
            if ($ex) update('connection_requests', ['from_id' => $uid, 'to_id' => $target, 'status' => 'pending', 'message' => mb_substr((string)post('message'), 0, 300), 'created_at' => date('Y-m-d H:i:s')], 'id=?', [$ex['id']]);
            else insert('connection_requests', ['from_id' => $uid, 'to_id' => $target, 'message' => mb_substr((string)post('message'), 0, 300)]);
            q('INSERT IGNORE INTO follows (follower_id, followee_id) VALUES (?,?)', [$uid, $target]);
            notify('platform', $target, t(':n wants to connect', ['n' => $me['name']]), (string)post('message'), url('connect/network'));
            flash('success', t('Connection request sent.'));
            back();
        case 'accept':
        case 'reject':
            $r = one('SELECT * FROM connection_requests WHERE id=? AND to_id=? AND status="pending"', [int_in('req'), $uid]);
            if (!$r) back();
            update('connection_requests', ['status' => $a === 'accept' ? 'accepted' : 'rejected', 'responded_at' => date('Y-m-d H:i:s')], 'id=?', [$r['id']]);
            if ($a === 'accept') { q('INSERT IGNORE INTO follows (follower_id, followee_id) VALUES (?,?)', [$uid, $r['from_id']]); notify('platform', (int)$r['from_id'], t(':n accepted your request', ['n' => $me['name']]), '', url('connect/profile', ['id' => $uid])); }
            back();
        case 'remove':
            q("UPDATE connection_requests SET status='removed' WHERE status='accepted' AND ((from_id=? AND to_id=?) OR (from_id=? AND to_id=?))", [$uid, $target, $target, $uid]);
            back();
        case 'follow':
            if (is_blocked_between($uid, $target)) abort(403);
            if (is_following($uid, $target)) q('DELETE FROM follows WHERE follower_id=? AND followee_id=?', [$uid, $target]);
            else { insert('follows', ['follower_id' => $uid, 'followee_id' => $target]); notify('platform', $target, t(':n started following you', ['n' => $me['name']]), '', url('connect/profile', ['id' => $uid])); }
            back();
        case 'block':
            q('INSERT IGNORE INTO blocks (blocker_id, blocked_id) VALUES (?,?)', [$uid, $target]);
            q('DELETE FROM follows WHERE (follower_id=? AND followee_id=?) OR (follower_id=? AND followee_id=?)', [$uid, $target, $target, $uid]);
            q("UPDATE connection_requests SET status='removed' WHERE (from_id=? AND to_id=?) OR (from_id=? AND to_id=?)", [$uid, $target, $target, $uid]);
            audit('connect.block', 'platform_user', $target);
            flash('success', t('Blocked. They can no longer see or contact you.'));
            redirect(url('connect/network', ['a' => 'blocked']));
        case 'unblock':
            q('DELETE FROM blocks WHERE blocker_id=? AND blocked_id=?', [$uid, $target]);
            back();
        case 'mute':
            if (val('SELECT 1 FROM mutes WHERE muter_id=? AND muted_id=?', [$uid, $target])) q('DELETE FROM mutes WHERE muter_id=? AND muted_id=?', [$uid, $target]);
            else insert('mutes', ['muter_id' => $uid, 'muted_id' => $target]);
            flash('success', t('Updated. Muted accounts do not appear in your feed.'));
            back();
        case 'suggestions':
            $s = one('SELECT visibility FROM teacher_profiles WHERE user_id=?', [$uid]);
            $v = json_decode((string)($s['visibility'] ?? ''), true) ?: [];
            $v['_suggestions_off'] = !empty(post('off'));
            q('UPDATE teacher_profiles SET visibility=? WHERE user_id=?', [json_encode($v), $uid]);
            back();
    }
}

function person_card(array $u, string $why = ''): string
{
    return '<div class="col-md-6 col-xl-4"><div class="card shadow-sm h-100"><div class="card-body text-center">' . avatar($u['photo'] ?? null, $u['name'], 64) . '<h3 class="h6 mt-2 mb-0"><a href="' . e(url('connect/profile', ['id' => $u['id']])) . '">' . e($u['name']) . '</a></h3><div class="small text-muted text-truncate">' . e($u['headline'] ?? '') . '</div><div class="x-small text-muted">' . e($u['city'] ?? '') . '</div>' . ($why ? '<div class="x-small text-primary mt-1"><i class="bi bi-lightbulb"></i> ' . e($why) . '</div>' : '') . '<div class="mt-2">' . post_button(url('connect/network', ['a' => 'connect']), '<i class="bi bi-person-plus"></i> ' . e(t('Connect')), 'btn-sm btn-outline-primary', '', ['id' => $u['id']]) . '</div></div></div></div>';
}

if ($a === 'discover') {
    $f = ['q' => (string)get('q', ''), 'city' => (string)get('city', ''), 'subject' => (string)get('subject', ''), 'level' => (string)get('level', ''), 'qualification' => (string)get('qualification', ''), 'min_exp' => int_in('min_exp'), 'institution' => (string)get('institution', '')];
    $where = "u.type='teacher' AND u.status='active' AND u.id<>? AND u.id NOT IN (SELECT blocked_id FROM blocks WHERE blocker_id=?) AND u.id NOT IN (SELECT blocker_id FROM blocks WHERE blocked_id=?)";
    $args = [$uid, $uid, $uid];
    if ($f['q'] !== '') { $where .= ' AND (u.name LIKE ? OR tp.headline LIKE ?)'; array_push($args, "%{$f['q']}%", "%{$f['q']}%"); }
    if ($f['city'] !== '') { $where .= ' AND (tp.city LIKE ? OR tp.country LIKE ?)'; array_push($args, "%{$f['city']}%", "%{$f['city']}%"); }
    if ($f['subject'] !== '') { $where .= ' AND tp.subjects LIKE ?'; $args[] = "%{$f['subject']}%"; }
    if ($f['level'] !== '') { $where .= ' AND tp.levels LIKE ?'; $args[] = "%{$f['level']}%"; }
    if ($f['min_exp']) { $where .= ' AND tp.experience_years >= ?'; $args[] = $f['min_exp']; }
    if ($f['qualification'] !== '') { $where .= " AND EXISTS (SELECT 1 FROM profile_items pi WHERE pi.user_id=u.id AND pi.section IN ('education','certification') AND (pi.title LIKE ? OR pi.organization LIKE ?))"; array_push($args, "%{$f['qualification']}%", "%{$f['qualification']}%"); }
    if ($f['institution'] !== '') { $where .= " AND EXISTS (SELECT 1 FROM profile_items pi WHERE pi.user_id=u.id AND pi.section='experience' AND pi.organization LIKE ?)"; $args[] = "%{$f['institution']}%"; }
    [$off, $lim, $page] = pager(24);
    $rows = all("SELECT u.id, u.name, tp.headline, tp.city, tp.photo FROM platform_users u LEFT JOIN teacher_profiles tp ON tp.user_id=u.id WHERE $where ORDER BY tp.open_to_work DESC, u.plan_code<>'free' DESC, u.name LIMIT $lim OFFSET $off", $args);
    connect_layout_start(t('Discover Teachers'));
    echo '<form class="card shadow-sm mb-3" action="index.php"><div class="card-body row g-2"><input type="hidden" name="r" value="connect/network"><input type="hidden" name="a" value="discover">';
    foreach (['q' => 'Name or headline', 'city' => 'City / country', 'subject' => 'Subject', 'level' => 'Level', 'qualification' => 'Qualification', 'institution' => 'Institution'] as $k => $l) echo '<div class="col-md-4"><input class="form-control form-control-sm" name="' . $k . '" value="' . e($f[$k]) . '" placeholder="' . e(t($l)) . '"></div>';
    echo '<div class="col-md-4"><input class="form-control form-control-sm" type="number" name="min_exp" min="0" value="' . ($f['min_exp'] ?: '') . '" placeholder="' . e(t('Minimum years of experience')) . '"></div><div class="col-md-2"><button class="btn btn-sm btn-primary w-100">' . e(t('Search')) . '</button></div></div></form>';
    echo '<div class="small text-muted mb-2">' . e(t('Includes educators whose schools do not use CREDORA.')) . '</div><div class="row g-3">';
    foreach ($rows as $u) echo person_card($u);
    if (!$rows) echo '<div class="col-12">' . empty_state(t('No educators match these filters.'), 'search') . '</div>';
    echo '</div>' . (count($rows) === $lim ? '<a class="btn btn-light w-100 mt-3" href="' . e(url('connect/network', ['a' => 'discover', 'p' => $page + 1] + $f)) . '">' . e(t('More')) . '</a>' : '');
    connect_layout_end();
    exit;
}

if ($a === 'blocked') {
    $rows = all('SELECT u.id, u.name FROM blocks b JOIN platform_users u ON u.id=b.blocked_id WHERE b.blocker_id=?', [$uid]);
    $muted = all('SELECT u.id, u.name FROM mutes m JOIN platform_users u ON u.id=m.muted_id WHERE m.muter_id=?', [$uid]);
    connect_layout_start(t('Blocked & muted'));
    echo '<div class="card shadow-sm mb-3"><div class="card-body"><h2 class="h6">' . e(t('Blocked')) . '</h2>';
    foreach ($rows as $r) echo '<div class="d-flex justify-content-between border-bottom py-1"><span>' . e($r['name']) . '</span>' . post_button(url('connect/network', ['a' => 'unblock']), e(t('Unblock')), 'btn-sm btn-light', '', ['id' => $r['id']]) . '</div>';
    if (!$rows) echo '<span class="small text-muted">' . e(t('Nobody.')) . '</span>';
    echo '</div></div><div class="card shadow-sm"><div class="card-body"><h2 class="h6">' . e(t('Muted')) . '</h2>';
    foreach ($muted as $r) echo '<div class="d-flex justify-content-between border-bottom py-1"><span>' . e($r['name']) . '</span>' . post_button(url('connect/network', ['a' => 'mute']), e(t('Unmute')), 'btn-sm btn-light', '', ['id' => $r['id']]) . '</div>';
    if (!$muted) echo '<span class="small text-muted">' . e(t('Nobody.')) . '</span>';
    echo '</div></div>';
    connect_layout_end();
    exit;
}

// Index: requests, connections, suggestions
$incoming = all("SELECT r.*, u.name, tp.headline, tp.photo FROM connection_requests r JOIN platform_users u ON u.id=r.from_id LEFT JOIN teacher_profiles tp ON tp.user_id=u.id WHERE r.to_id=? AND r.status='pending' ORDER BY r.created_at DESC", [$uid]);
$outgoing = all("SELECT r.*, u.name FROM connection_requests r JOIN platform_users u ON u.id=r.to_id WHERE r.from_id=? AND r.status='pending'", [$uid]);
$conns = connection_ids($uid);
$people = $conns ? all('SELECT u.id, u.name, tp.headline, tp.city, tp.photo FROM platform_users u LEFT JOIN teacher_profiles tp ON tp.user_id=u.id WHERE u.id IN (' . in_list($conns) . ') ORDER BY u.name', $conns) : [];
$myp = one('SELECT * FROM teacher_profiles WHERE user_id=?', [$uid]) ?? [];
$vis = json_decode((string)($myp['visibility'] ?? ''), true) ?: [];
$sugg = [];
if (empty($vis['_suggestions_off'])) {
    // Explainable, controllable signals (EC-FR-033): shared subject, same city, mutual connections
    $exclude = array_merge([$uid], $conns, array_map('intval', array_column(all('SELECT to_id FROM connection_requests WHERE from_id=? UNION SELECT from_id FROM connection_requests WHERE to_id=? UNION SELECT blocked_id FROM blocks WHERE blocker_id=? UNION SELECT blocker_id FROM blocks WHERE blocked_id=?', [$uid, $uid, $uid, $uid]), 'to_id')));
    $cands = all("SELECT u.id, u.name, tp.headline, tp.city, tp.photo, tp.subjects FROM platform_users u JOIN teacher_profiles tp ON tp.user_id=u.id WHERE u.type='teacher' AND u.status='active' AND u.id NOT IN (" . in_list($exclude) . ') LIMIT 300', $exclude);
    $mySubjects = array_filter(array_map(fn($s) => mb_strtolower(trim($s)), explode(',', (string)($myp['subjects'] ?? ''))));
    foreach ($cands as $c) {
        $score = 0; $why = [];
        $common = array_intersect($mySubjects, array_map(fn($s) => mb_strtolower(trim($s)), explode(',', (string)$c['subjects'])));
        if ($common) { $score += 3 * count($common); $why[] = t('Also teaches :s', ['s' => implode(', ', $common)]); }
        if (!empty($myp['city']) && mb_strtolower((string)$c['city']) === mb_strtolower($myp['city'])) { $score += 2; $why[] = t('Also in :c', ['c' => $c['city']]); }
        $mutual = $conns ? (int) val("SELECT COUNT(*) FROM connection_requests WHERE status='accepted' AND ((from_id=? AND to_id IN (" . in_list($conns) . ")) OR (to_id=? AND from_id IN (" . in_list($conns) . ")))", array_merge([$c['id']], $conns, [$c['id']], $conns)) : 0;
        if ($mutual) { $score += 2 * $mutual; $why[] = t(':n mutual connection(s)', ['n' => $mutual]); }
        if ($score > 0) $sugg[] = $c + ['score' => $score, 'why' => implode(' · ', $why)];
    }
    usort($sugg, fn($x, $y) => $y['score'] <=> $x['score']);
    $sugg = array_slice($sugg, 0, 9);
}
connect_layout_start(t('My Network'));
echo '<div class="d-flex gap-2 mb-3"><a class="btn btn-sm btn-primary" href="' . e(url('connect/network', ['a' => 'discover'])) . '"><i class="bi bi-search"></i> ' . e(t('Discover Teachers')) . '</a><a class="btn btn-sm btn-light" href="' . e(url('connect/network', ['a' => 'blocked'])) . '">' . e(t('Blocked & muted')) . '</a></div>';
if ($incoming) {
    echo '<div class="card shadow-sm mb-3"><div class="card-body"><h2 class="h6">' . e(t('Invitations')) . ' (' . count($incoming) . ')</h2>';
    foreach ($incoming as $r) echo '<div class="d-flex align-items-center gap-2 border-bottom py-2">' . avatar($r['photo'], $r['name'], 40) . '<div class="flex-grow-1"><a href="' . e(url('connect/profile', ['id' => $r['from_id']])) . '">' . e($r['name']) . '</a><div class="small text-muted">' . e($r['headline']) . '</div>' . ($r['message'] ? '<div class="small">“' . e($r['message']) . '”</div>' : '') . '</div>' . post_button(url('connect/network', ['a' => 'accept']), e(t('Accept')), 'btn-sm btn-primary', '', ['req' => $r['id']]) . post_button(url('connect/network', ['a' => 'reject']), e(t('Ignore')), 'btn-sm btn-light', '', ['req' => $r['id']]) . '</div>';
    echo '</div></div>';
}
if ($sugg) {
    echo '<div class="d-flex justify-content-between align-items-center"><h2 class="h6">' . e(t('People you may know')) . '</h2>' . post_button(url('connect/network', ['a' => 'suggestions']), e(t('Turn off suggestions')), 'btn-sm btn-link', '', ['off' => 1]) . '</div><div class="row g-3 mb-3">';
    foreach ($sugg as $u) echo person_card($u, $u['why']);
    echo '</div>';
} elseif (!empty($vis['_suggestions_off'])) echo '<div class="small text-muted mb-3">' . e(t('Suggestions are off.')) . ' ' . post_button(url('connect/network', ['a' => 'suggestions']), e(t('Turn on')), 'btn-sm btn-link p-0', '', ['off' => 0]) . '</div>';
echo '<div class="card shadow-sm"><div class="card-body"><h2 class="h6">' . e(t('Connections')) . ' (' . count($people) . ')</h2>';
foreach ($people as $p) echo '<div class="d-flex align-items-center gap-2 border-bottom py-2">' . avatar($p['photo'], $p['name'], 36) . '<div class="flex-grow-1"><a href="' . e(url('connect/profile', ['id' => $p['id']])) . '">' . e($p['name']) . '</a><div class="small text-muted">' . e($p['headline']) . '</div></div><a class="btn btn-sm btn-light" href="' . e(url('connect/messages', ['a' => 'start', 'to' => $p['id']])) . '"><i class="bi bi-chat-dots"></i></a>' . post_button(url('connect/network', ['a' => 'remove']), '<i class="bi bi-person-dash"></i>', 'btn-sm btn-light', t('Remove this connection?'), ['id' => $p['id']]) . '</div>';
if (!$people) echo empty_state(t('No connections yet. Discover educators who share your subjects.'), 'people');
if ($outgoing) { echo '<h3 class="h6 mt-3">' . e(t('Sent requests')) . '</h3>'; foreach ($outgoing as $o) echo '<span class="chip">' . e($o['name']) . '</span>'; }
echo '</div></div>';
connect_layout_end();
