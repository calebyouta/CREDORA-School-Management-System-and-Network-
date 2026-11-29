<?php
/** School calendar: holidays, events, exams, meetings, notices (SMS-FR-044). */
require_sms();
$c = [
    'table' => 'calendar_events', 'title' => 'Calendar', 'singular' => 'Calendar entry', 'route' => 'sms/calendar', 'order' => 'start_date DESC',
    'perm_view' => 'academic.view', 'perm_manage' => 'calendar.manage',
    'fields' => [
        'title' => ['label' => 'Title', 'required' => true], 'type' => ['label' => 'Type', 'type' => 'select', 'required' => true, 'options' => ['holiday' => t('Holiday'), 'event' => t('Event'), 'exam' => t('Exam'), 'meeting' => t('Meeting'), 'notice' => t('Notice')]],
        'start_date' => ['label' => 'Start date', 'type' => 'date', 'required' => true], 'end_date' => ['label' => 'End date', 'type' => 'date'],
        'audience' => ['label' => 'Audience', 'type' => 'select', 'required' => true, 'options' => ['all' => t('Everyone'), 'staff' => t('Staff'), 'parents' => t('Parents'), 'teachers' => t('Teachers')]],
        'description' => ['label' => 'Description', 'type' => 'textarea'],
    ],
    'list' => ['start_date', 'end_date', 'title', 'type', 'audience'],
    'after_save' => function ($id, $d) {
        if (!empty($_POST['notify'])) {
            $roles = ['all' => SMS_ROLES, 'staff' => ['admin', 'owner', 'finance', 'teacher'], 'parents' => ['parent'], 'teachers' => ['teacher']][$d['audience']] ?? [];
            $ids = array_column(all('SELECT DISTINCT u.id FROM users u JOIN user_roles r ON r.user_id=u.id WHERE u.school_id=? AND u.status="active" AND r.role IN (' . in_list($roles) . ')', array_merge([sid()], $roles)), 'id');
            notify_many('sms', $ids, $d['title'], fdate($d['start_date']) . ' — ' . mb_strimwidth((string)$d['description'], 0, 200, '…'), url('sms/calendar'));
        }
    },
];
crud_post($c);
sms_layout_start(t('Calendar'));
if (can('calendar.manage') && in_array(get('do'), ['new', 'edit'], true)) {
    crud_render($c);
    echo '<script>document.addEventListener("DOMContentLoaded",function(){var f=document.querySelector("form[method=post]");if(f){var d=document.createElement("div");d.className="form-check mt-2";d.innerHTML=\'<input class="form-check-input" type="checkbox" name="notify" value="1" id="nt"><label class="form-check-label" for="nt">' . e(t('Notify the audience')) . '</label>\';f.querySelector(".col-12.d-flex").before(d);}});</script>';
} elseif (can('calendar.manage')) {
    crud_render($c);
} else {
    $aud = ['parent' => ['all', 'parents'], 'teacher' => ['all', 'staff', 'teachers'], 'finance' => ['all', 'staff'], 'owner' => ['all', 'staff', 'parents', 'teachers']][role()] ?? ['all'];
    $rows = all('SELECT * FROM calendar_events WHERE school_id=? AND audience IN (' . in_list($aud) . ') AND COALESCE(end_date, start_date) >= CURDATE() - INTERVAL 30 DAY ORDER BY start_date', array_merge([sid()], $aud));
    echo '<div class="card shadow-sm"><div class="card-body">';
    if (!$rows) echo empty_state(t('No calendar entries.'), 'calendar');
    $month = '';
    foreach ($rows as $r) {
        $m = date('F Y', strtotime($r['start_date']));
        if ($m !== $month) { echo '<h2 class="h6 mt-3 text-primary">' . e(t(date('F', strtotime($r['start_date'])))) . ' ' . date('Y', strtotime($r['start_date'])) . '</h2>'; $month = $m; }
        echo '<div class="d-flex gap-3 border-bottom py-2"><div class="text-center" style="width:56px"><div class="fs-5 fw-bold">' . date('d', strtotime($r['start_date'])) . '</div><div class="x-small text-muted">' . e(mb_substr(day_name((int)date('N', strtotime($r['start_date']))), 0, 3)) . '</div></div><div><strong>' . e($r['title']) . '</strong> ' . badge($r['type']) . ($r['end_date'] && $r['end_date'] !== $r['start_date'] ? ' <span class="small text-muted">→ ' . e(fdate($r['end_date'])) . '</span>' : '') . '<div class="small">' . nl2br(e($r['description'])) . '</div></div></div>';
    }
    echo '</div></div>';
}
sms_layout_end();
