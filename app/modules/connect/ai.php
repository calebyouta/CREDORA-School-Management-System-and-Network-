<?php
/** CREDORA AI assistant for educators (AI-FR-020..028, SRS 8.2/8.3). */
require_once __DIR__ . '/_lib.php';
$me = require_pu();
$uid = (int)$me['id'];
$tool = in_array(get('tool', post('tool')), ['lesson', 'explain', 'summarize', 'post', 'jobs', 'feedback'], true) ? get('tool', post('tool')) : 'lesson';
$result = null;
if (is_post()) {
    csrf_check();
    if ($tool === 'feedback') {
        insert('ai_feedback', ['usage_id' => int_in('usage') ?: null, 'user_kind' => 'platform', 'user_id' => $uid, 'feature' => mb_substr((string)post('feature'), 0, 60), 'note' => mb_substr((string)post('note'), 0, 2000)]);
        flash('success', t('Thank you — inaccurate AI output reports are reviewed by the team.'));
        redirect(url('connect/ai'));
    }
    if ($tool === 'lesson') $result = ai_run('lesson_plan', 'lesson_plan', ['topic' => post('topic'), 'class' => post('level'), 'subject' => post('subject'), 'duration' => (int)post('duration', 55), 'curriculum' => post('curriculum')]);
    if ($tool === 'explain') $result = ai_run('explain', 'explain', ['topic' => post('topic'), 'level' => post('level'), 'language' => post('language') === 'fr' ? 'French' : 'English']);
    if ($tool === 'summarize') {
        $text = (string)post('text');
        try {
            if ($up = handle_upload('file', 'ai_tmp', ['txt', 'md'])) $text .= "\n" . file_get_contents(EDV_ROOT . '/storage/uploads/' . $up['path']);
        } catch (RuntimeException $e) { flash('error', $e->getMessage()); }
        if (!post('rights')) { flash('error', t('Confirm you are allowed to process this material.')); redirect(url('connect/ai', ['tool' => 'summarize'])); }
        $text = mb_substr($text, 0, 12000);
        $result = ai_run('summarize', 'summarize', ['text' => $text]);
        if ($result['source'] === 'template') $result['text'] = t('Offline mode: first lines of your material:') . "\n\n" . mb_substr(trim($text), 0, 800);
    }
    if ($tool === 'post') $result = ai_run('post_draft', 'post_draft', ['topic' => post('topic'), 'tone' => post('tone')]);
}
$jobs = [];
if ($tool === 'jobs') {
    // AI-FR-026: transparent scoring from the teacher's own preferences and profile evidence
    $p = one('SELECT * FROM teacher_profiles WHERE user_id=?', [$uid]) ?? [];
    $subjects = array_filter(array_map(fn($s) => mb_strtolower(trim($s)), explode(',', (string)($p['subjects'] ?? ''))));
    $skills = array_map('mb_strtolower', array_column(all("SELECT title FROM profile_items WHERE user_id=? AND section='skill'", [$uid]), 'title'));
    foreach (all("SELECT j.*, ip.name iname FROM jobs j JOIN institution_pages ip ON ip.id=j.page_id WHERE j.status='published' AND ip.verification='verified' AND (j.deadline IS NULL OR j.deadline>=CURDATE())") as $j) {
        $score = 0; $why = [];
        if ($j['subject'] && in_array(mb_strtolower($j['subject']), $subjects, true)) { $score += 5; $why[] = t('matches your subject :s', ['s' => $j['subject']]); }
        if (!empty($p['city']) && mb_strtolower((string)$j['city']) === mb_strtolower($p['city'])) { $score += 2; $why[] = t('in your city'); }
        if ((int)($p['experience_years'] ?? 0) >= (int)$j['experience_years']) { $score += 2; $why[] = t('you meet the experience requirement'); }
        elseif ($j['experience_years']) $why[] = t('requires :n years', ['n' => $j['experience_years']]);
        $common = array_intersect($skills, array_map(fn($s) => mb_strtolower(trim($s)), explode(',', (string)$j['skills'])));
        if ($common) { $score += count($common); $why[] = t('shared skills: :s', ['s' => implode(', ', $common)]); }
        if ($score > 0) $jobs[] = $j + ['score' => $score, 'why' => $why];
    }
    usort($jobs, fn($a, $b) => $b['score'] <=> $a['score']);
}
$remaining = ai_remaining('platform', $uid);
connect_layout_start(t('AI Assistant'));
?>
<div class="alert alert-light border small d-flex flex-wrap gap-2"><i class="bi bi-stars text-primary"></i> <?= e(t('CREDORA AI drafts and explains — you decide. Outputs are suggestions, never verified facts.')) ?> <span class="ms-auto"><?= e(t('Credits left')) ?>: <strong><?= $remaining < 0 ? '∞' : $remaining ?></strong> · <a href="<?= e(url('connect/billing')) ?>"><?= e(t('Top up')) ?></a></span></div>
<ul class="nav nav-pills mb-3 small">
<?php foreach (['lesson' => 'Lesson plan', 'explain' => 'Explain a topic', 'summarize' => 'Summarise material', 'post' => 'Draft a post', 'jobs' => 'Job recommendations'] as $k => $l): ?><li class="nav-item"><a class="nav-link<?= $tool === $k ? ' active' : '' ?>" href="<?= e(url('connect/ai', ['tool' => $k])) ?>"><?= e(t($l)) ?></a></li><?php endforeach; ?>
</ul>
<div class="row g-3"><div class="col-lg-5">
<?php if ($tool !== 'jobs'): ?>
<form method="post" enctype="multipart/form-data" class="card shadow-sm"><div class="card-body"><?= csrf_field() ?><input type="hidden" name="tool" value="<?= e($tool) ?>">
  <?php if ($tool === 'lesson'): ?>
    <input class="form-control mb-2" name="topic" placeholder="<?= e(t('Topic')) ?>" required value="<?= e(post('topic', '')) ?>"><input class="form-control mb-2" name="subject" placeholder="<?= e(t('Subject')) ?>" value="<?= e(post('subject', '')) ?>"><input class="form-control mb-2" name="level" placeholder="<?= e(t('Class / level')) ?>" value="<?= e(post('level', '')) ?>"><div class="d-flex gap-2 mb-2"><input class="form-control" type="number" name="duration" value="55" aria-label="<?= e(t('Minutes')) ?>"><input class="form-control" name="curriculum" placeholder="<?= e(t('Curriculum')) ?>" value="GCE"></div>
  <?php elseif ($tool === 'explain'): ?>
    <input class="form-control mb-2" name="topic" placeholder="<?= e(t('Concept to explain')) ?>" required><select class="form-select mb-2" name="level"><?= sel(['beginner' => t('Beginner / primary'), 'secondary' => t('Secondary'), 'advanced' => t('Advanced / A Level')], 'secondary', false) ?></select><select class="form-select mb-2" name="language"><?= sel(['en' => 'English', 'fr' => 'Français'], lang(), false) ?></select>
  <?php elseif ($tool === 'summarize'): ?>
    <textarea class="form-control mb-2" name="text" rows="6" placeholder="<?= e(t('Paste text to summarise')) ?>"></textarea><input class="form-control mb-2" type="file" name="file" accept=".txt,.md"><div class="form-check small mb-2"><input class="form-check-input" type="checkbox" name="rights" value="1" id="rt" required><label class="form-check-label" for="rt"><?= e(t('I have the right to use this material (copyright and access permissions).')) ?></label></div>
  <?php elseif ($tool === 'post'): ?>
    <input class="form-control mb-2" name="topic" placeholder="<?= e(t('What do you want to share?')) ?>" required><select class="form-select mb-2" name="tone"><?= sel(['professional' => t('Professional'), 'warm' => t('Warm'), 'inspiring' => t('Inspiring')], 'professional', false) ?></select>
  <?php endif; ?>
  <button class="btn btn-primary w-100"><i class="bi bi-stars"></i> <?= e(t('Generate')) ?></button>
</div></form>
<?php else: ?><div class="card shadow-sm"><div class="card-body small"><?= e(t('Recommendations use only your stated subjects, city, experience and skills. Update your profile to improve them.')) ?> <a href="<?= e(url('connect/profile', ['a' => 'edit'])) ?>"><?= e(t('Edit profile')) ?></a></div></div><?php endif; ?>
</div><div class="col-lg-7">
<?php if ($result): ?>
  <div class="card shadow-sm"><div class="card-body"><?= ai_note($result) ?><?php if ($result['ok']): ?><textarea class="form-control font-monospace small" rows="16"><?= e($result['text']) ?></textarea>
    <div class="d-flex gap-2 mt-2"><button class="btn btn-sm btn-light" data-copy="<?= e($result['text']) ?>"><i class="bi bi-clipboard"></i> <?= e(t('Copy')) ?></button><?php if ($tool === 'post'): ?><a class="btn btn-sm btn-outline-primary" href="<?= e(url('connect/feed', ['compose' => 1])) ?>"><?= e(t('Go to composer')) ?></a><?php endif; ?></div>
    <form method="post" class="d-flex gap-2 mt-3"><?= csrf_field() ?><input type="hidden" name="tool" value="feedback"><input type="hidden" name="usage" value="<?= (int)$result['usage_id'] ?>"><input type="hidden" name="feature" value="<?= e($tool) ?>"><input class="form-control form-control-sm" name="note" placeholder="<?= e(t('Report inaccurate output')) ?>" required><button class="btn btn-sm btn-outline-danger text-nowrap"><?= e(t('Report')) ?></button></form><?php endif; ?></div></div>
<?php elseif ($tool === 'jobs'): ?>
  <?php foreach (array_slice($jobs, 0, 15) as $j): ?><div class="card shadow-sm mb-2"><div class="card-body"><a class="fw-semibold" href="<?= e(url('careers/jobs', ['a' => 'view', 'id' => $j['id']])) ?>"><?= e($j['title']) ?></a> <span class="small text-muted"><?= e($j['iname']) ?> · <?= e($j['city']) ?></span><div class="small text-primary"><i class="bi bi-lightbulb"></i> <?= e(implode(' · ', $j['why'])) ?></div></div></div><?php endforeach; ?>
  <?php if (!$jobs) echo empty_state(t('No matching vacancies right now. Complete your subjects and skills to get better matches.'), 'briefcase'); ?>
<?php else: echo empty_state(t('Your draft will appear here.'), 'stars'); endif; ?>
</div></div>
<?php connect_layout_end();
