<?php
/** Connect messaging: 1:1 & groups, attachments, replies, search, requests, read receipts (EC-FR-070..073).
 *  Live chat: messages appear without reloading (short polling), with typing indicator and online status. */
require_once __DIR__ . '/_lib.php';
require_once __DIR__ . '/_messaging.php';
$me = require_pu();
$uid = (int)$me['id'];
$a = action();
$ajax = ($_SERVER['HTTP_X_REQUESTED_WITH'] ?? '') === 'fetch';

function guard_pconv(int $id, int $uid): array
{
    $m = one('SELECT c.*, cm.status mstatus, cm.last_read_at FROM p_conversations c JOIN p_conversation_members cm ON cm.conversation_id=c.id AND cm.user_id=? WHERE c.id=?', [$uid, $id]);
    if (!$m || $m['mstatus'] === 'left') abort(404);
    return $m;
}

/** "Online" (seen in the last 2 minutes) or "Last seen …". */
function presence(?string $lastSeen): string
{
    if (!$lastSeen) return '';
    return strtotime($lastSeen) > time() - 120 ? t('Online') : t('Last seen :t', ['t' => ago($lastSeen)]);
}

function msg_bubble(array $m, int $uid, bool $group, int $cid): string
{
    $mine = (int)$m['user_id'] === $uid;
    return '<div class="cx-msg' . ($mine ? ' mine' : '') . '" data-id="' . (int)$m['id'] . '">' . (!$mine && $group ? avatar(user_photo((int)$m['user_id']), $m['name'], 28) : '')
        . '<div class="cx-msg-b">' . ($group && !$mine ? '<div class="cx-msg-n">' . e($m['name']) . '</div>' : '')
        . ($m['reply_body'] ? '<div class="cx-msg-q">' . e(mb_strimwidth($m['reply_body'], 0, 80, '…')) . '</div>' : '')
        . '<div class="cx-msg-t">' . linkify($m['body']) . '</div>'
        . ($m['file_path'] ? '<a class="cx-msg-f" href="' . e(file_url($m['file_path'])) . '"><i class="bi bi-paperclip"></i> ' . e(t('Attachment')) . '</a>' : '')
        . '<div class="cx-msg-m">' . e(date('H:i', strtotime($m['created_at']))) . ' · <a href="' . e(url('connect/messages', ['a' => 'view', 'id' => $cid, 'reply' => $m['id']])) . '#composer">' . e(t('Reply')) . '</a></div></div></div>';
}

if (is_post()) {
    csrf_check();
    if ($a === 'send') {
        $c = guard_pconv(int_in('id'), $uid);
        if ($c['mstatus'] === 'declined') abort(403);
        if ($c['mstatus'] === 'request') update('p_conversation_members', ['status' => 'active'], 'conversation_id=? AND user_id=?', [$c['id'], $uid]); // replying accepts
        $others = array_map('intval', array_column(all('SELECT user_id FROM p_conversation_members WHERE conversation_id=? AND user_id<>?', [$c['id'], $uid]), 'user_id'));
        foreach ($others as $o) if (!$c['is_group'] && is_blocked_between($uid, $o)) abort(403);
        $body = trim((string)post('body'));
        $file = null;
        try { $up = handle_upload('file', 'pmessages'); $file = $up['path'] ?? null; } catch (RuntimeException $e) { if ($ajax) json_out(['error' => $e->getMessage()], 400); flash('error', $e->getMessage()); back(); }
        if ($body === '' && !$file) { if ($ajax) json_out(['ok' => false]); back(); }
        $reply = int_in('reply_to') && val('SELECT 1 FROM p_messages WHERE id=? AND conversation_id=?', [int_in('reply_to'), $c['id']]) ? int_in('reply_to') : null;
        $mid = insert('p_messages', ['conversation_id' => $c['id'], 'user_id' => $uid, 'body' => mb_substr($body ?: '📎', 0, 5000), 'reply_to' => $reply, 'file_path' => $file]);
        update('p_conversations', ['updated_at' => date('Y-m-d H:i:s')], 'id=?', [$c['id']]);
        update('p_conversation_members', ['last_read_at' => date('Y-m-d H:i:s'), 'typing_at' => null], 'conversation_id=? AND user_id=?', [$c['id'], $uid]);
        // Push to people who are not looking at the chat right now
        foreach ($others as $o) if (!val('SELECT 1 FROM p_conversation_members WHERE conversation_id=? AND user_id=? AND last_read_at > NOW() - INTERVAL 20 SECOND', [$c['id'], $o])) {
            if (val('SELECT 1 FROM push_subscriptions WHERE user_kind="platform" AND user_id=? LIMIT 1', [$o])) alert_queue('push', "platform:$o", $c['is_group'] ? $c['title'] . ' · ' . $me['name'] : $me['name'], mb_strimwidth($body ?: '📎', 0, 120, '…'), url('connect/messages', ['a' => 'view', 'id' => $c['id']]), 'platform', $o);
        }
        if ($ajax) json_out(['ok' => true, 'id' => $mid]);
        redirect(url('connect/messages', ['a' => 'view', 'id' => $c['id']]) . '#end');
    }
    if ($a === 'typing') {
        $c = guard_pconv(int_in('id'), $uid);
        update('p_conversation_members', ['typing_at' => date('Y-m-d H:i:s')], 'conversation_id=? AND user_id=?', [$c['id'], $uid]);
        json_out(['ok' => true]);
    }
    if ($a === 'request') {
        $c = guard_pconv(int_in('id'), $uid);
        update('p_conversation_members', ['status' => post('decision') === 'accept' ? 'active' : 'declined'], 'conversation_id=? AND user_id=?', [$c['id'], $uid]);
        redirect(url('connect/messages'));
    }
    if ($a === 'group_create') {
        $ids = array_values(array_intersect(array_map('intval', (array)($_POST['members'] ?? [])), connection_ids($uid)));
        if (count($ids) < 2) { flash('error', t('Choose at least two connections.')); back(); }
        $cid = insert('p_conversations', ['title' => mb_substr((string)post('title'), 0, 160) ?: t('Group'), 'is_group' => 1, 'context' => 'group', 'created_by' => $uid]);
        insert('p_conversation_members', ['conversation_id' => $cid, 'user_id' => $uid, 'last_read_at' => date('Y-m-d H:i:s')]);
        foreach ($ids as $i) insert('p_conversation_members', ['conversation_id' => $cid, 'user_id' => $i]);
        redirect(url('connect/messages', ['a' => 'view', 'id' => $cid]));
    }
    if ($a === 'leave') {
        $c = guard_pconv(int_in('id'), $uid);
        update('p_conversation_members', ['status' => 'left'], 'conversation_id=? AND user_id=?', [$c['id'], $uid]);
        redirect(url('connect/messages'));
    }
}

if ($a === 'start') {
    $to = int_in('to');
    if (!$to || $to === $uid || !val('SELECT 1 FROM platform_users WHERE id=?', [$to])) abort(404);
    redirect(url('connect/messages', ['a' => 'view', 'id' => dm_conversation($uid, $to)]));
}

if ($a === 'view' || $a === 'poll') {
    $c = guard_pconv(int_in('id'), $uid);
    $members = all('SELECT u.id, u.name, u.last_seen_at, cm.status, cm.last_read_at, cm.typing_at FROM p_conversation_members cm JOIN platform_users u ON u.id=cm.user_id WHERE cm.conversation_id=?', [$c['id']]);
    $other = array_values(array_filter($members, fn($m) => (int)$m['id'] !== $uid));
    $receiptsOn = !$c['is_group'] && $other && empty(json_decode((string)val('SELECT visibility FROM teacher_profiles WHERE user_id=?', [$other[0]['id']]), true)['_no_read_receipts']);
    $after = int_in('after');
    $msgs = $a === 'poll'
        ? all('SELECT m.*, u.name, r.body reply_body FROM p_messages m JOIN platform_users u ON u.id=m.user_id LEFT JOIN p_messages r ON r.id=m.reply_to WHERE m.conversation_id=? AND m.id>? ORDER BY m.id LIMIT 100', [$c['id'], $after])
        : array_reverse(all('SELECT m.*, u.name, r.body reply_body FROM p_messages m JOIN platform_users u ON u.id=m.user_id LEFT JOIN p_messages r ON r.id=m.reply_to WHERE m.conversation_id=? ORDER BY m.id DESC LIMIT 200', [$c['id']]));
    update('p_conversation_members', ['last_read_at' => date('Y-m-d H:i:s')], 'conversation_id=? AND user_id=?', [$c['id'], $uid]);
    $typing = array_values(array_filter($other, fn($m) => $m['typing_at'] && strtotime($m['typing_at']) > time() - 6));
    $lastMine = val('SELECT MAX(created_at) FROM p_messages WHERE conversation_id=? AND user_id=?', [$c['id'], $uid]);
    $seen = $receiptsOn && $lastMine && $other[0]['last_read_at'] && $other[0]['last_read_at'] >= $lastMine && (int) val('SELECT user_id FROM p_messages WHERE conversation_id=? ORDER BY id DESC LIMIT 1', [$c['id']]) === $uid;
    if ($a === 'poll') {
        json_out(['html' => implode('', array_map(fn($m) => msg_bubble($m, $uid, (bool)$c['is_group'], (int)$c['id']), $msgs)), 'last' => $msgs ? (int) end($msgs)['id'] : $after,
            'typing' => $typing ? ($c['is_group'] ? t(':n is typing…', ['n' => explode(' ', $typing[0]['name'])[0]]) : t('typing…')) : '', 'presence' => $c['is_group'] ? '' : presence($other[0]['last_seen_at'] ?? null), 'seen' => $seen]);
    }
    $title = $c['is_group'] ? $c['title'] : ($other[0]['name'] ?? t('Conversation'));
    connect_layout_start($title);
    $peer = !$c['is_group'] && $other ? $other[0] : null;
    echo '<div class="cx-card cx-chat" data-poll="' . e(url('connect/messages', ['a' => 'poll', 'id' => $c['id']])) . '" data-typing="' . e(url('connect/messages', ['a' => 'typing'])) . '" data-send="' . e(url('connect/messages', ['a' => 'send'])) . '" data-last="' . ($msgs ? (int) end($msgs)['id'] : 0) . '" data-id="' . (int)$c['id'] . '">';
    echo '<header class="cx-chat-h"><a class="cx-round sm" href="' . e(url('connect/messages')) . '" aria-label="' . e(t('Back')) . '"><i class="bi bi-arrow-left"></i></a>'
        . ($peer ? '<a href="' . e(url('connect/profile', ['id' => $peer['id']])) . '" class="cx-chat-av">' . avatar(user_photo((int)$peer['id']), $peer['name'], 40) . (strtotime((string)$peer['last_seen_at']) > time() - 120 ? '<i class="cx-dot"></i>' : '') . '</a>' : '<span class="cx-chat-av">' . group_thumb(['name' => $title, 'cover' => null], 40) . '</span>')
        . '<div class="cx-chat-who"><strong>' . e($title) . '</strong><small data-presence>' . ($c['is_group'] ? e(implode(', ', array_column($other, 'name'))) : e(presence($peer['last_seen_at'] ?? null))) . '</small></div>'
        . ($c['context'] === 'recruitment' ? '<span class="badge text-bg-info">' . e(t('Recruitment')) . '</span>' : '')
        . '<div class="dropdown ms-auto"><button class="cx-round sm" data-bs-toggle="dropdown" aria-label="' . e(t('More')) . '"><i class="bi bi-three-dots"></i></button><ul class="dropdown-menu dropdown-menu-end">'
        . ($c['is_group'] ? '<li>' . post_button(url('connect/messages', ['a' => 'leave']), e(t('Leave group')), 'dropdown-item', t('Leave this group?'), ['id' => $c['id']]) . '</li>'
            : ($peer ? '<li><a class="dropdown-item" href="' . e(url('connect/profile', ['id' => $peer['id']])) . '">' . e(t('View profile')) . '</a></li><li>' . post_button(url('connect/network', ['a' => 'block']), e(t('Block')), 'dropdown-item text-danger', t('Block this account?'), ['id' => $peer['id']]) . '</li><li><a class="dropdown-item" href="' . e(url('connect/post', ['a' => 'report', 'type' => 'user', 'id' => $peer['id']])) . '">' . e(t('Report')) . '</a></li>' : ''))
        . '</ul></div></header>';
    if ($c['mstatus'] === 'request') echo '<div class="alert alert-info m-3">' . e(t('This is a message request from someone you are not connected with.')) . ' <form method="post" action="' . e(url('connect/messages', ['a' => 'request'])) . '" class="d-inline">' . csrf_field() . '<input type="hidden" name="id" value="' . (int)$c['id'] . '"><button class="btn btn-sm btn-primary" name="decision" value="accept">' . e(t('Accept')) . '</button> <button class="btn btn-sm btn-light" name="decision" value="decline">' . e(t('Decline')) . '</button></form></div>';
    echo '<div class="cx-chat-body" id="chat-body">';
    $day = null;
    foreach ($msgs as $m) {
        $d = substr($m['created_at'], 0, 10);
        if ($d !== $day) { echo '<div class="cx-chat-day">' . e($d === date('Y-m-d') ? t('Today') : fdate($d)) . '</div>'; $day = $d; }
        echo msg_bubble($m, $uid, (bool)$c['is_group'], (int)$c['id']);
    }
    if (!$msgs) echo '<div class="cx-chat-empty">' . ($peer ? avatar(user_photo((int)$peer['id']), $peer['name'], 72) : '') . '<div>' . e(t('Say hello 👋')) . '</div></div>';
    echo '</div><div class="cx-chat-status"><span data-typing-label></span><span data-seen' . ($seen ? '' : ' hidden') . '><i class="bi bi-check2-all"></i> ' . e(t('Seen')) . '</span></div><span id="end"></span>';
    echo '<form method="post" enctype="multipart/form-data" action="' . e(url('connect/messages', ['a' => 'send'])) . '" class="cx-chat-f" id="composer">' . csrf_field() . '<input type="hidden" name="id" value="' . (int)$c['id'] . '"><input type="hidden" name="reply_to" value="' . int_in('reply') . '">'
        . (int_in('reply') ? '<div class="cx-chat-reply"><i class="bi bi-reply"></i> ' . e(mb_strimwidth((string)val('SELECT body FROM p_messages WHERE id=? AND conversation_id=?', [int_in('reply'), $c['id']]), 0, 80, '…')) . ' <a href="' . e(url('connect/messages', ['a' => 'view', 'id' => $c['id']])) . '" aria-label="' . e(t('Cancel')) . '">×</a></div>' : '')
        . '<label class="cx-round sm" title="' . e(t('Attach')) . '"><i class="bi bi-paperclip"></i><input type="file" name="file" hidden></label><textarea name="body" rows="1" placeholder="' . e(t('Aa')) . '" aria-label="' . e(t('Write a message…')) . '"></textarea><button class="cx-round sm blue" aria-label="' . e(t('Send')) . '"><i class="bi bi-send-fill"></i></button></form>';
    echo '</div><script src="' . e(asset('js/chat.js')) . '" defer></script>';
    connect_layout_end();
    exit;
}

$q = trim((string)get('q', ''));
$args = [$uid, $uid, $uid];
$extra = '';
if ($q !== '') { $extra = ' AND EXISTS (SELECT 1 FROM p_messages sm WHERE sm.conversation_id=c.id AND sm.body LIKE ?)'; $args[] = "%$q%"; }
$rows = all("SELECT c.*, cm.status mstatus, (SELECT body FROM p_messages m WHERE m.conversation_id=c.id ORDER BY m.id DESC LIMIT 1) last_body,
    (SELECT GROUP_CONCAT(u.name SEPARATOR ', ') FROM p_conversation_members x JOIN platform_users u ON u.id=x.user_id WHERE x.conversation_id=c.id AND x.user_id<>?) others,
    (SELECT x.user_id FROM p_conversation_members x WHERE x.conversation_id=c.id AND x.user_id<>? LIMIT 1) other_id,
    (SELECT COUNT(*) FROM p_messages m WHERE m.conversation_id=c.id AND m.user_id<>cm.user_id AND (cm.last_read_at IS NULL OR m.created_at>cm.last_read_at)) unread
    FROM p_conversations c JOIN p_conversation_members cm ON cm.conversation_id=c.id AND cm.user_id=? WHERE cm.status IN ('active','request') $extra ORDER BY cm.status='request' DESC, c.updated_at DESC LIMIT 100", $args);
connect_layout_start(t('Messages'));
echo '<div class="cx-narrow"><div class="cx-section-head"><h1 class="cx-page-title mb-0">' . e(t('Chats')) . '</h1><button class="cx-round" data-bs-toggle="collapse" data-bs-target="#grp" aria-label="' . e(t('New group')) . '"><i class="bi bi-pencil-square"></i></button></div>';
echo '<form class="cx-search wide mb-2" action="index.php"><input type="hidden" name="r" value="connect/messages"><i class="bi bi-search"></i><input name="q" value="' . e($q) . '" placeholder="' . e(t('Search messages')) . '"></form>';
$conns = connection_ids($uid);
echo '<form method="post" action="' . e(url('connect/messages', ['a' => 'group_create'])) . '" class="collapse cx-card p-3" id="grp">' . csrf_field() . '<h2 class="h6">' . e(t('New group')) . '</h2><input class="form-control form-control-sm mb-2" name="title" placeholder="' . e(t('Group name')) . '"><select class="form-select form-select-sm mb-2" name="members[]" multiple size="6">' . ($conns ? sel(pairs('SELECT id, name FROM platform_users WHERE id IN (' . in_list($conns) . ') ORDER BY name', $conns), '', false) : '') . '</select><button class="btn btn-sm btn-primary">' . e(t('Create group')) . '</button></form>';
echo '<div class="cx-card py-1">';
foreach ($rows as $r) {
    $name = $r['is_group'] ? $r['title'] : $r['others'];
    $seen = !$r['is_group'] && $r['other_id'] ? (string) val('SELECT last_seen_at FROM platform_users WHERE id=?', [$r['other_id']]) : '';
    echo '<a class="cx-conv' . ($r['unread'] ? ' unread' : '') . '" href="' . e(url('connect/messages', ['a' => 'view', 'id' => $r['id']])) . '"><span class="cx-chat-av">' . ($r['is_group'] ? group_thumb(['name' => (string)$name, 'cover' => null], 52) : avatar(user_photo((int)$r['other_id']), (string)$name, 52)) . ($seen && strtotime($seen) > time() - 120 ? '<i class="cx-dot"></i>' : '') . '</span>'
        . '<span class="cx-conv-t"><strong>' . e($name) . '</strong><small>' . ($r['mstatus'] === 'request' ? '<span class="badge text-bg-info">' . e(t('Request')) . '</span> ' : '') . e(mb_strimwidth((string)$r['last_body'], 0, 60, '…')) . ' · ' . e(ago($r['updated_at'])) . '</small></span>' . ($r['unread'] ? '<b class="cx-conv-n">' . (int)$r['unread'] . '</b>' : '') . '</a>';
}
if (!$rows) echo '<div class="p-3">' . empty_state(t('No messages yet.'), 'chat-dots') . '</div>';
echo '</div></div>';
connect_layout_end();
