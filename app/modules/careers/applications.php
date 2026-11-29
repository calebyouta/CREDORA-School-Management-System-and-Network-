<?php
/** Applicant view: my applications, status, stage history, employer communications (CAREER-FR-012). */
$me = require_pu(['teacher']);
$uid = (int)$me['id'];
$a = action();
if (is_post() && $a === 'withdraw') {
    csrf_check();
    $ap = one('SELECT * FROM applications WHERE id=? AND user_id=?', [int_in('id'), $uid]);
    if (!$ap || in_array($ap['stage'], ['accepted', 'rejected', 'withdrawn'], true)) back();
    update('applications', ['stage' => 'withdrawn', 'updated_at' => date('Y-m-d H:i:s')], 'id=?', [$ap['id']]);
    insert('application_stage_history', ['application_id' => $ap['id'], 'from_stage' => $ap['stage'], 'to_stage' => 'withdrawn', 'changed_by' => $uid]);
    flash('success', t('Application withdrawn.'));
    back();
}
$stages = ['submitted', 'received', 'under_review', 'shortlisted', 'interview', 'accepted'];
if ($a === 'view') {
    $ap = one('SELECT ap.*, j.title, j.id job_id, ip.name iname FROM applications ap JOIN jobs j ON j.id=ap.job_id JOIN institution_pages ip ON ip.id=j.page_id WHERE ap.id=? AND ap.user_id=?', [int_in('id'), $uid]);
    if (!$ap) abort(404);
    $hist = all('SELECT * FROM application_stage_history WHERE application_id=? ORDER BY id', [$ap['id']]);
    $iv = all('SELECT * FROM interviews WHERE application_id=? ORDER BY scheduled_at', [$ap['id']]);
    $conv = val("SELECT c.id FROM p_conversations c JOIN p_conversation_members m ON m.conversation_id=c.id AND m.user_id=? WHERE c.context='recruitment' AND c.application_id=?", [$uid, $ap['id']]);
    connect_layout_start($ap['title']);
    echo '<div class="card shadow-sm mb-3"><div class="card-body"><h1 class="h5"><a href="' . e(url('careers/jobs', ['a' => 'view', 'id' => $ap['job_id']])) . '">' . e($ap['title']) . '</a></h1><div class="small text-muted">' . e($ap['iname']) . ' · ' . e(t('Applied')) . ' ' . e(fdate($ap['created_at'])) . '</div>';
    $cur = array_search($ap['stage'], $stages, true);
    echo '<div class="d-flex flex-wrap gap-1 my-3">';
    foreach ($stages as $i => $s) echo '<span class="badge ' . ($ap['stage'] === 'rejected' || $ap['stage'] === 'withdrawn' ? 'text-bg-light' : ($cur !== false && $i <= $cur ? 'text-bg-primary' : 'text-bg-light')) . '">' . e(t(ucfirst(str_replace('_', ' ', $s)))) . '</span>' . ($i < count($stages) - 1 ? '<i class="bi bi-chevron-right small text-muted"></i>' : '');
    echo '</div><div>' . e(t('Current status')) . ': ' . badge($ap['stage']) . '</div>';
    if (!in_array($ap['stage'], ['accepted', 'rejected', 'withdrawn'], true)) echo '<div class="mt-2">' . post_button(url('careers/applications', ['a' => 'withdraw']), e(t('Withdraw application')), 'btn-sm btn-outline-danger', t('Withdraw this application?'), ['id' => $ap['id']]) . '</div>';
    echo '</div></div>';
    if ($iv) { echo '<div class="card shadow-sm mb-3"><div class="card-body"><h2 class="h6">' . e(t('Interview')) . '</h2>'; foreach ($iv as $x) echo '<div><i class="bi bi-calendar-event"></i> ' . e(fdate($x['scheduled_at'], true)) . ' (' . e($x['timezone']) . ') · ' . e(t(ucfirst(str_replace('_', ' ', $x['mode'])))) . ' · ' . e($x['location']) . '<div class="small">' . e($x['notes']) . '</div></div>'; echo '</div></div>'; }
    echo '<div class="card shadow-sm mb-3"><div class="card-body"><h2 class="h6">' . e(t('History')) . '</h2>';
    foreach ($hist as $h) echo '<div class="small border-bottom py-1">' . e(fdate($h['created_at'], true)) . ' — ' . e(t(ucfirst(str_replace('_', ' ', $h['to_stage'])))) . ($h['note'] ? ' · ' . e($h['note']) : '') . '</div>';
    echo '</div></div>' . ($conv ? '<a class="btn btn-outline-primary" href="' . e(url('connect/messages', ['a' => 'view', 'id' => $conv])) . '"><i class="bi bi-chat-dots"></i> ' . e(t('Messages from the recruiter')) . '</a>' : '');
    connect_layout_end();
    exit;
}
$rows = all('SELECT ap.*, j.title, ip.name iname FROM applications ap JOIN jobs j ON j.id=ap.job_id JOIN institution_pages ip ON ip.id=j.page_id WHERE ap.user_id=? ORDER BY ap.created_at DESC', [$uid]);
connect_layout_start(t('My Applications'));
echo '<div class="card shadow-sm"><div class="list-group list-group-flush">';
foreach ($rows as $r) echo '<a class="list-group-item list-group-item-action d-flex justify-content-between" href="' . e(url('careers/applications', ['a' => 'view', 'id' => $r['id']])) . '"><span><strong>' . e($r['title']) . '</strong><span class="d-block small text-muted">' . e($r['iname']) . ' · ' . e(fdate($r['created_at'])) . '</span></span>' . badge($r['stage']) . '</a>';
if (!$rows) echo empty_state(t('You have not applied to any vacancy yet.'), 'send');
echo '</div></div><a class="btn btn-primary mt-3" href="' . e(url('careers/jobs')) . '">' . e(t('Browse jobs')) . '</a>';
connect_layout_end();
