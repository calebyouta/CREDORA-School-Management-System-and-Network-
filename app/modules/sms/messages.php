<?php
/** Secure one-to-one and group messaging within role boundaries (SMS-FR-094, 101). */
require_sms();
$a = action();
$sid = sid();

/** Users the current user may contact, with labels. */
function contactable(): array
{
    $sid = sid();
    $r = role();
    $staff = fn(array $roles) => pairs('SELECT DISTINCT u.id, CONCAT(u.name, " — ", GROUP_CONCAT(r.role)) FROM users u JOIN user_roles r ON r.user_id=u.id WHERE u.school_id=? AND u.status="active" AND u.id<>? AND r.role IN (' . in_list($roles) . ') GROUP BY u.id ORDER BY u.name', array_merge([$sid, uid()], $roles));
    if ($r === 'parent') {
        $kids = parent_child_ids();
        $teachers = $kids ? pairs('SELECT DISTINCT u.id, CONCAT(u.name, " — ", s.name) FROM teacher_assignments ta JOIN users u ON u.id=ta.teacher_id JOIN subjects s ON s.id=ta.subject_id WHERE ta.school_id=? AND (ta.end_date IS NULL OR ta.end_date>=CURDATE()) AND ta.class_id IN (SELECT class_id FROM students WHERE id IN (' . in_list($kids) . '))', array_merge([$sid], $kids)) : [];
        return $teachers + $staff(['admin', 'finance']);
    }
    if ($r === 'teacher') {
        $cls = teacher_class_ids();
        $parents = $cls ? pairs('SELECT DISTINCT u.id, CONCAT(u.name, " — ", ?, " ", st.first_name) FROM student_guardians g JOIN users u ON u.id=g.user_id JOIN students st ON st.id=g.student_id WHERE g.verified=1 AND st.class_id IN (' . in_list($cls) . ')', array_merge([t('parent of')], $cls)) : [];
        return $staff(['admin', 'owner', 'finance', 'teacher']) + $parents;
    }
    if ($r === 'admin') return $staff(['admin', 'owner', 'finance', 'teacher', 'parent']);
    if ($r === 'finance') return $staff(['admin', 'owner', 'finance', 'parent']);
    return $staff(['admin', 'owner', 'finance', 'teacher']);
}

function guard_conversation(int $id): array
{
    $c = tfind('conversations', $id);
    if (!val('SELECT 1 FROM conversation_members WHERE conversation_id=? AND user_id=?', [$id, uid()])) { audit('security.conversation_denied', 'conversation', $id, 'denied'); abort(403); }
    return $c;
}

if (is_post()) {
    csrf_check();
    if ($a === 'send') {
        $allowed = contactable();
        $to = array_values(array_filter(array_map('intval', (array)($_POST['to'] ?? [])), fn($x) => isset($allowed[$x])));
        $body = trim((string)post('body'));
        if (!$to || $body === '') { flash('error', t('Choose at least one permitted recipient and write a message.')); back(); }
        $student = int_in('student') ?: null;
        if ($student) guard_student($student);
        $subject = mb_substr((string)post('subject'), 0, 200);
        if (post('appointment')) $subject = '[' . t('Appointment request') . '] ' . $subject;
        $cid = tx(function () use ($sid, $to, $body, $student, $subject) {
            $cid = insert('conversations', ['school_id' => $sid, 'subject' => $subject ?: null, 'is_group' => count($to) > 1 ? 1 : 0, 'student_id' => $student, 'created_by' => uid()]);
            insert('conversation_members', ['conversation_id' => $cid, 'user_id' => uid(), 'last_read_at' => date('Y-m-d H:i:s')]);
            foreach ($to as $u) insert('conversation_members', ['conversation_id' => $cid, 'user_id' => $u]);
            insert('messages', ['conversation_id' => $cid, 'user_id' => uid(), 'body' => mb_substr($body, 0, 5000)]);
            return $cid;
        });
        notify_many('sms', $to, t('New message from :n', ['n' => sms_user()['name']]), $subject ?: mb_strimwidth($body, 0, 80, '…'), url('sms/messages', ['a' => 'view', 'id' => $cid]));
        audit('messages.conversation_started', 'conversation', $cid, 'success', ['recipients' => count($to)]); // content never logged
        redirect(url('sms/messages', ['a' => 'view', 'id' => $cid]));
    }
    if ($a === 'reply') {
        $c = guard_conversation(int_in('id'));
        $body = trim((string)post('body'));
        if ($body === '') back();
        $file = null;
        try { $up = handle_upload('file', 'messages'); $file = $up['path'] ?? null; } catch (RuntimeException $e) { flash('error', $e->getMessage()); back(); }
        insert('messages', ['conversation_id' => $c['id'], 'user_id' => uid(), 'body' => mb_substr($body, 0, 5000), 'file_path' => $file]);
        update('conversations', ['updated_at' => date('Y-m-d H:i:s')], 'id=?', [$c['id']]);
        $others = array_column(all('SELECT user_id FROM conversation_members WHERE conversation_id=? AND user_id<>?', [$c['id'], uid()]), 'user_id');
        notify_many('sms', $others, t('New message from :n', ['n' => sms_user()['name']]), $c['subject'] ?: '', url('sms/messages', ['a' => 'view', 'id' => $c['id']]));
        redirect(url('sms/messages', ['a' => 'view', 'id' => $c['id']]) . '#bottom');
    }
}

if ($a === 'view') {
    $c = guard_conversation(int_in('id'));
    update('conversation_members', ['last_read_at' => date('Y-m-d H:i:s')], 'conversation_id=? AND user_id=?', [$c['id'], uid()]);
    $msgs = all('SELECT m.*, u.name FROM messages m JOIN users u ON u.id=m.user_id WHERE m.conversation_id=? ORDER BY m.created_at', [$c['id']]);
    $members = all('SELECT u.name FROM conversation_members cm JOIN users u ON u.id=cm.user_id WHERE cm.conversation_id=?', [$c['id']]);
    sms_layout_start($c['subject'] ?: t('Conversation'), implode(', ', array_column($members, 'name')));
    echo '<div class="card shadow-sm"><div class="card-body" style="max-height:60vh;overflow:auto">';
    foreach ($msgs as $m) {
        $mine = (int)$m['user_id'] === uid();
        echo '<div class="d-flex ' . ($mine ? 'justify-content-end' : '') . ' mb-2"><div class="p-2 rounded-3 ' . ($mine ? 'bg-primary text-white' : 'bg-light') . '" style="max-width:75%"><div class="x-small ' . ($mine ? 'text-white-50' : 'text-muted') . '">' . e($m['name']) . ' · ' . e(fdate($m['created_at'], true)) . '</div><div style="white-space:pre-wrap">' . e($m['body']) . '</div>' . ($m['file_path'] ? '<a class="' . ($mine ? 'text-white' : '') . ' small" href="' . e(file_url($m['file_path'])) . '"><i class="bi bi-paperclip"></i> ' . e(t('Attachment')) . '</a>' : '') . '</div></div>';
    }
    echo '<div id="bottom"></div></div><div class="card-footer bg-white"><form method="post" enctype="multipart/form-data" action="' . e(url('sms/messages', ['a' => 'reply'])) . '" class="d-flex gap-2">' . csrf_field() . '<input type="hidden" name="id" value="' . (int)$c['id'] . '"><textarea class="form-control" name="body" rows="2" required placeholder="' . e(t('Write a reply…')) . '"></textarea><input type="file" name="file" class="form-control" style="max-width:200px"><button class="btn btn-primary"><i class="bi bi-send"></i></button></form></div></div>';
    sms_layout_end();
    exit;
}

if ($a === 'new') {
    $allowed = contactable();
    $pre = [];
    if (int_in('to') && isset($allowed[int_in('to')])) $pre[] = int_in('to');
    $student = int_in('student');
    if ($student) {
        $st = guard_student($student);
        if (role() === 'teacher') $pre = array_merge($pre, array_map('intval', array_column(all('SELECT user_id FROM student_guardians WHERE student_id=? AND verified=1', [$student]), 'user_id')));
    }
    if (int_in('class') && role() === 'teacher' && teacher_has(int_in('class'))) $pre = array_merge($pre, array_map('intval', array_column(all('SELECT DISTINCT g.user_id FROM student_guardians g JOIN students s ON s.id=g.student_id WHERE s.class_id=? AND g.verified=1', [int_in('class')]), 'user_id')));
    sms_layout_start(t('New message'));
    echo '<form method="post" action="' . e(url('sms/messages', ['a' => 'send'])) . '" class="card shadow-sm" style="max-width:760px"><div class="card-body">' . csrf_field() . '<input type="hidden" name="student" value="' . (int)$student . '">';
    echo '<label class="form-label">' . e(t('To')) . '</label><select class="form-select mb-2" name="to[]" multiple size="8" required>';
    foreach ($allowed as $id => $label) echo '<option value="' . (int)$id . '"' . (in_array((int)$id, $pre, true) ? ' selected' : '') . '>' . e($label) . '</option>';
    echo '</select><div class="form-text mb-2">' . e(t('Only people you are allowed to contact are listed. Hold Ctrl/Cmd to select several.')) . '</div>';
    if (role() === 'teacher') { echo '<div class="mb-2 small">' . e(t('Message all parents of a class:')) . ' '; foreach (teacher_assignments() as $x) echo '<a class="chip" href="' . e(url('sms/messages', ['a' => 'new', 'class' => $x['class_id']])) . '">' . e($x['class_name']) . '</a>'; echo '</div>'; }
    echo '<input class="form-control mb-2" name="subject" placeholder="' . e(t('Subject')) . '"><textarea class="form-control mb-2" name="body" rows="6" required placeholder="' . e(t('Message')) . '"></textarea>';
    if (role() === 'parent') echo '<div class="form-check mb-2"><input class="form-check-input" type="checkbox" name="appointment" value="1" id="ap"><label class="form-check-label" for="ap">' . e(t('This is an appointment request')) . '</label></div>';
    echo '<button class="btn btn-primary">' . e(t('Send')) . '</button></div></form>';
    sms_layout_end();
    exit;
}

$rows = all('SELECT c.*, (SELECT body FROM messages m WHERE m.conversation_id=c.id ORDER BY m.id DESC LIMIT 1) last_body, (SELECT GROUP_CONCAT(u.name SEPARATOR ", ") FROM conversation_members x JOIN users u ON u.id=x.user_id WHERE x.conversation_id=c.id AND x.user_id<>?) others, (SELECT COUNT(*) FROM messages m WHERE m.conversation_id=c.id AND m.user_id<>? AND (cm.last_read_at IS NULL OR m.created_at>cm.last_read_at)) unread FROM conversations c JOIN conversation_members cm ON cm.conversation_id=c.id AND cm.user_id=? WHERE c.school_id=? ORDER BY c.updated_at DESC LIMIT 100', [uid(), uid(), uid(), $sid]);
sms_layout_start(t('Messages'));
echo '<div class="text-end mb-3"><a class="btn btn-sm btn-primary" href="' . e(url('sms/messages', ['a' => 'new'])) . '"><i class="bi bi-pencil-square"></i> ' . e(t('New message')) . '</a></div><div class="card shadow-sm"><div class="list-group list-group-flush">';
foreach ($rows as $r) echo '<a class="list-group-item list-group-item-action" href="' . e(url('sms/messages', ['a' => 'view', 'id' => $r['id']])) . '"><div class="d-flex justify-content-between"><strong>' . e($r['others']) . '</strong><span class="small text-muted">' . e(ago($r['updated_at'])) . ($r['unread'] ? ' <span class="badge text-bg-danger">' . (int)$r['unread'] . '</span>' : '') . '</span></div><div class="small">' . e($r['subject']) . '</div><div class="small text-muted text-truncate">' . e($r['last_body']) . '</div></a>';
if (!$rows) echo empty_state(t('No conversations yet.'), 'chat-dots');
echo '</div></div>';
sms_layout_end();
