<?php
/** Lesson plans, schemes of work, notes and resources with AI drafting assistance (SMS-FR-051, AI-FR-020). */
require_sms();
$a = action();
$sid = sid();
if (!can('lessons.manage') && !can('lessons.view')) abort(403);
$kinds = ['lesson_plan' => t('Lesson plan'), 'scheme_of_work' => t('Scheme of work'), 'note' => t('Notes'), 'resource' => t('Resource')];

function guard_lesson(int $id): array
{
    $l = tfind('lesson_plans', $id);
    if (role() === 'teacher' && (int)$l['teacher_id'] !== uid()) { audit('security.lesson_denied', 'lesson_plan', $id, 'denied'); abort(403); }
    return $l;
}

if (is_post()) {
    csrf_check();
    if (!can('lessons.manage')) abort(403);
    if ($a === 'save') {
        $id = int_in('id');
        if ($id) guard_lesson($id);
        $cls = int_in('class_id') ?: null;
        $sub = int_in('subject_id') ?: null;
        if ($cls && !teacher_has($cls, $sub)) { flash('error', t('Choose one of your assigned classes and subjects.')); back(); }
        $d = ['class_id' => $cls, 'subject_id' => $sub, 'kind' => array_key_exists(post('kind'), $kinds) ? post('kind') : 'lesson_plan', 'title' => mb_substr((string)post('title'), 0, 200), 'week' => post('week'), 'objectives' => post('objectives'), 'content' => post('content'), 'share_with_parents' => post('share_with_parents') ? 1 : 0];
        if (!$d['title']) { flash('error', t('Title is required.')); back(); }
        try { if ($up = handle_upload('file', 'lessons')) $d['file_path'] = $up['path']; } catch (RuntimeException $e) { flash('error', $e->getMessage()); back(); }
        if ($id) update('lesson_plans', $d, 'id=?', [$id]);
        else $id = insert('lesson_plans', $d + ['school_id' => $sid, 'teacher_id' => uid()]);
        audit('lessons.save', 'lesson_plan', $id);
        flash('success', t('Saved.'));
        redirect(url('sms/lessons', ['a' => 'view', 'id' => $id]));
    }
    if ($a === 'delete') {
        $l = guard_lesson(int_in('id'));
        q('DELETE FROM lesson_plans WHERE id=?', [$l['id']]);
        flash('success', t('Deleted.'));
        redirect(url('sms/lessons'));
    }
}

if ($a === 'form') {
    if (!can('lessons.manage')) abort(403);
    $l = int_in('id') ? guard_lesson(int_in('id')) : ['kind' => get('kind', 'lesson_plan'), 'class_id' => int_in('class'), 'subject_id' => int_in('subject')];
    $assign = teacher_assignments();
    $cls = [];
    $subs = [];
    foreach ($assign as $x) { $cls[$x['class_id']] = $x['class_name']; $subs[$x['subject_id']] = $x['subject_name']; }
    $draft = null;
    if (get('ai') && get('topic')) {
        $draft = ai_run('lesson_plan', 'lesson_plan', ['topic' => get('topic'), 'class' => $cls[int_in('class')] ?? '', 'subject' => $subs[int_in('subject')] ?? '', 'duration' => int_in('duration', 55), 'curriculum' => school()['subsystem']]);
        if ($draft['ok']) { $l['content'] = $draft['text']; $l['title'] = $l['title'] ?? get('topic'); }
    }
    sms_layout_start(empty($l['id']) ? t('New lesson document') : t('Edit lesson document'));
    ?>
    <div class="row g-3"><div class="col-lg-8">
    <?php if ($draft): ?><?= ai_note($draft) ?><?php endif; ?>
    <form method="post" enctype="multipart/form-data" action="<?= e(url('sms/lessons', ['a' => 'save'])) ?>" class="card shadow-sm" data-draft="lesson-<?= (int)($l['id'] ?? 0) ?>"><div class="card-body row g-3"><?= csrf_field() ?><input type="hidden" name="id" value="<?= (int)($l['id'] ?? 0) ?>">
      <div class="col-md-4"><label class="form-label"><?= e(t('Type')) ?></label><select class="form-select" name="kind"><?= sel($kinds, $l['kind'] ?? 'lesson_plan', false) ?></select></div>
      <div class="col-md-4"><label class="form-label"><?= e(t('Class')) ?></label><select class="form-select" name="class_id"><?= sel($cls, $l['class_id'] ?? '') ?></select></div>
      <div class="col-md-4"><label class="form-label"><?= e(t('Subject')) ?></label><select class="form-select" name="subject_id"><?= sel($subs, $l['subject_id'] ?? '') ?></select></div>
      <div class="col-md-8"><label class="form-label"><?= e(t('Title')) ?> *</label><input class="form-control" name="title" required value="<?= e($l['title'] ?? '') ?>"></div>
      <div class="col-md-4"><label class="form-label"><?= e(t('Week / date')) ?></label><input class="form-control" name="week" value="<?= e($l['week'] ?? '') ?>"></div>
      <div class="col-12"><label class="form-label"><?= e(t('Objectives')) ?></label><textarea class="form-control" name="objectives" rows="2"><?= e($l['objectives'] ?? '') ?></textarea></div>
      <div class="col-12"><label class="form-label"><?= e(t('Content')) ?></label><textarea class="form-control font-monospace small" name="content" rows="16"><?= e($l['content'] ?? '') ?></textarea></div>
      <div class="col-md-6"><label class="form-label"><?= e(t('Attachment')) ?></label><input class="form-control" type="file" name="file"></div>
      <div class="col-md-6"><div class="form-check mt-4"><input class="form-check-input" type="checkbox" name="share_with_parents" value="1" id="sp"<?= !empty($l['share_with_parents']) ? ' checked' : '' ?>><label class="form-check-label" for="sp"><?= e(t('Visible to parents of the class')) ?></label></div></div>
      <div class="col-12"><button class="btn btn-primary"><?= e(t('Save')) ?></button></div>
    </div></form></div>
    <div class="col-lg-4"><form class="card shadow-sm" action="index.php"><div class="card-body"><input type="hidden" name="r" value="sms/lessons"><input type="hidden" name="a" value="form"><input type="hidden" name="ai" value="1"><input type="hidden" name="id" value="<?= (int)($l['id'] ?? 0) ?>">
      <h2 class="h6"><i class="bi bi-stars"></i> <?= e(t('Draft with CREDORA AI')) ?></h2>
      <input class="form-control mb-2" name="topic" placeholder="<?= e(t('Topic, e.g. Photosynthesis')) ?>" required value="<?= e(get('topic', '')) ?>">
      <select class="form-select mb-2" name="class"><?= sel($cls, int_in('class') ?: ($l['class_id'] ?? '')) ?></select>
      <select class="form-select mb-2" name="subject"><?= sel($subs, int_in('subject') ?: ($l['subject_id'] ?? '')) ?></select>
      <input class="form-control mb-2" type="number" name="duration" value="55" min="20" max="180" aria-label="<?= e(t('Duration (minutes)')) ?>">
      <button class="btn btn-outline-primary w-100"><?= e(t('Generate draft')) ?></button>
      <div class="small text-muted mt-2"><?= e(t('The draft replaces the content box. Always review it — AI output is a suggestion, not verified fact.')) ?></div>
    </div></form></div></div>
    <?php
    sms_layout_end();
    exit;
}

if ($a === 'view') {
    $l = guard_lesson(int_in('id'));
    sms_layout_start($l['title'], $kinds[$l['kind']] ?? '');
    echo '<div class="doc-sheet"><div class="d-flex justify-content-between no-print mb-3">' . (role() === 'teacher' ? '<a class="btn btn-sm btn-outline-primary" href="' . e(url('sms/lessons', ['a' => 'form', 'id' => $l['id']])) . '">' . e(t('Edit')) . '</a> ' . post_button(url('sms/lessons', ['a' => 'delete']), e(t('Delete')), 'btn-sm btn-outline-danger', t('Delete?'), ['id' => $l['id']]) : '') . '<button class="btn btn-sm btn-light" onclick="print()"><i class="bi bi-printer"></i></button></div>';
    echo '<h1>' . e($l['title']) . '</h1><div class="small text-muted mb-3">' . e((string)val('SELECT name FROM classes WHERE id=?', [$l['class_id']])) . ' · ' . e((string)val('SELECT name FROM subjects WHERE id=?', [$l['subject_id']])) . ' · ' . e($l['week']) . ' · ' . e((string)val('SELECT name FROM users WHERE id=?', [$l['teacher_id']])) . '</div>';
    if ($l['objectives']) echo '<h2 class="h6">' . e(t('Objectives')) . '</h2><p>' . nl2br(e($l['objectives'])) . '</p>';
    echo '<div style="white-space:pre-wrap">' . e($l['content']) . '</div>';
    if ($l['file_path']) echo '<p class="mt-3"><a href="' . e(file_url($l['file_path'])) . '"><i class="bi bi-paperclip"></i> ' . e(t('Attachment')) . '</a></p>';
    echo '</div>';
    sms_layout_end();
    exit;
}

$kind = array_key_exists((string)get('kind'), $kinds) ? get('kind') : '';
$where = 'l.school_id=?';
$args = [$sid];
if (role() === 'teacher') { $where .= ' AND l.teacher_id=?'; $args[] = uid(); }
if ($kind) { $where .= ' AND l.kind=?'; $args[] = $kind; }
$rows = all("SELECT l.*, c.name cname, s.name sname, u.name tname FROM lesson_plans l LEFT JOIN classes c ON c.id=l.class_id LEFT JOIN subjects s ON s.id=l.subject_id LEFT JOIN users u ON u.id=l.teacher_id WHERE $where ORDER BY l.created_at DESC LIMIT 200", $args);
sms_layout_start($kind === 'resource' ? t('Resources') : t('Lesson Plans'));
echo '<div class="d-flex flex-wrap gap-2 mb-3"><div class="btn-group btn-group-sm me-auto"><a class="btn ' . (!$kind ? 'btn-primary' : 'btn-light') . '" href="' . e(url('sms/lessons')) . '">' . e(t('All')) . '</a>';
foreach ($kinds as $k => $l) echo '<a class="btn ' . ($kind === $k ? 'btn-primary' : 'btn-light') . '" href="' . e(url('sms/lessons', ['kind' => $k])) . '">' . e($l) . '</a>';
echo '</div>' . (can('lessons.manage') ? '<a class="btn btn-sm btn-primary" href="' . e(url('sms/lessons', ['a' => 'form', 'kind' => $kind ?: 'lesson_plan'])) . '"><i class="bi bi-plus-lg"></i> ' . e(t('New')) . '</a>' : '') . '</div>';
echo '<div class="card shadow-sm"><div class="list-group list-group-flush">';
foreach ($rows as $r) echo '<a class="list-group-item list-group-item-action" href="' . e(url('sms/lessons', ['a' => 'view', 'id' => $r['id']])) . '"><div class="d-flex justify-content-between"><strong>' . e($r['title']) . '</strong><span class="chip">' . e($kinds[$r['kind']]) . '</span></div><div class="small text-muted">' . e($r['cname']) . ' · ' . e($r['sname']) . (role() !== 'teacher' ? ' · ' . e($r['tname']) : '') . ' · ' . e(fdate($r['created_at'])) . '</div></a>';
if (!$rows) echo empty_state(t('Nothing here yet.'), 'journal');
echo '</div></div>';
sms_layout_end();
