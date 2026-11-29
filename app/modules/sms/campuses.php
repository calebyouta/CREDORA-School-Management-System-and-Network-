<?php
/**
 * Multi-campus schools: each campus is its own school with its own administration, linked in a school group.
 * Owners and administrators see every campus of the group side by side, and can switch to a campus where they
 * hold an account with the same e-mail (owner or administrator there).
 */
require_sms(['admin', 'owner']);
$s = school();
if (empty($s['group_id'])) {
    sms_layout_start(t('Campuses'));
    echo empty_state(t('This school is not part of a multi-campus group. The CREDORA team links your campuses on request — each campus keeps its own administration.'), 'buildings');
    sms_layout_end();
    exit;
}
$group = one('SELECT * FROM school_groups WHERE id=?', [$s['group_id']]);
$me = sms_user();

if (is_post() && action() === 'switch') {
    csrf_check();
    $target = one('SELECT * FROM schools WHERE id=? AND group_id=?', [int_in('school'), $s['group_id']]) ?: abort(404);
    $uid = (int) val("SELECT u.id FROM users u JOIN user_roles r ON r.user_id=u.id AND r.role IN ('admin','owner') WHERE u.school_id=? AND LOWER(u.email)=LOWER(?) AND u.status='active' LIMIT 1", [$target['id'], $me['email']]);
    if (!$uid) { flash('error', t('You have no owner or administrator account at :c with this e-mail.', ['c' => $target['campus_name'] ?: $target['name']])); redirect(url('sms/campuses')); }
    audit('campus.switch', 'school', $target['id'], 'success', ['from' => $s['id']]);
    sms_start_session($uid, false);
    audit('campus.switch_in', 'user', $uid, 'success', ['from_school' => $s['id']], (int)$target['id']);
    redirect(url('sms/dashboard'));
}

$rows = all("SELECT sc.*,
    (SELECT COUNT(*) FROM students st WHERE st.school_id=sc.id AND st.status='active') students,
    (SELECT COUNT(DISTINCT u.id) FROM users u JOIN user_roles r ON r.user_id=u.id AND r.role IN ('admin','owner','finance','teacher') WHERE u.school_id=sc.id) staff,
    (SELECT COUNT(*) FROM classes c WHERE c.school_id=sc.id) classes,
    (SELECT ROUND(AVG(ar.status IN ('present','late'))*100) FROM attendance_records ar JOIN attendance_sessions se ON se.id=ar.session_id WHERE se.school_id=sc.id AND se.date >= CURDATE() - INTERVAL 30 DAY) att,
    (SELECT ROUND(AVG(rc.average),2) FROM report_cards rc WHERE rc.school_id=sc.id AND rc.status='published') avg_mark,
    (SELECT COALESCE(SUM(i.total),0) FROM invoices i WHERE i.school_id=sc.id AND i.status<>'void') invoiced,
    (SELECT COALESCE(SUM(i.paid),0) FROM invoices i WHERE i.school_id=sc.id AND i.status<>'void') collected,
    (SELECT u.name FROM users u JOIN user_roles r ON r.user_id=u.id AND r.role='admin' WHERE u.school_id=sc.id ORDER BY u.id LIMIT 1) admin_name,
    (SELECT u.id FROM users u JOIN user_roles r ON r.user_id=u.id AND r.role IN ('admin','owner') WHERE u.school_id=sc.id AND LOWER(u.email)=LOWER(?) AND u.status='active' LIMIT 1) my_account
    FROM schools sc WHERE sc.group_id=? ORDER BY sc.campus_name, sc.name", [$me['email'], $s['group_id']]);
$tot = fn(string $k) => array_sum(array_map(fn($r) => (float)$r[$k], $rows));
sms_layout_start(t('Campuses'), $group['name'] . ' · ' . count($rows) . ' ' . t('campus(es)'));
echo '<div class="row g-3 mb-3">' . stat_tile(t('Campuses'), count($rows), 'buildings') . stat_tile(t('Students (all campuses)'), (int)$tot('students'), 'people', 'info') . stat_tile(t('Staff (all campuses)'), (int)$tot('staff'), 'person-badge', 'success') . stat_tile(t('Fees collected (all campuses)'), money($tot('collected')), 'cash-coin', 'warning') . '</div>';
echo '<div class="alert alert-light border small"><i class="bi bi-info-circle"></i> ' . e(t('Each campus has its own administration, staff, students, timetable, finances and documents. This page only brings their figures together.')) . '</div>';
echo '<div class="row g-3">';
foreach ($rows as $r) {
    $rate = (int)$r['invoiced'] ? round($r['collected'] / $r['invoiced'] * 100) : null;
    $here = (int)$r['id'] === (int)$s['id'];
    echo '<div class="col-md-6 col-xl-4"><div class="card shadow-sm h-100' . ($here ? ' border-primary' : '') . '"><div class="card-body">'
        . '<div class="d-flex justify-content-between align-items-start mb-2"><div><h2 class="h6 mb-0">' . e($r['campus_name'] ?: $r['name']) . '</h2><div class="x-small text-muted">' . e($r['name']) . ' · ' . e($r['code']) . ($r['city'] ? ' · ' . e($r['city']) : '') . '</div></div>' . ($here ? '<span class="badge text-bg-primary">' . e(t('You are here')) . '</span>' : '') . '</div>'
        . '<div class="row g-2 text-center small mb-2"><div class="col-4"><div class="fw-bold fs-5">' . (int)$r['students'] . '</div><div class="text-muted x-small">' . e(t('Students')) . '</div></div><div class="col-4"><div class="fw-bold fs-5">' . (int)$r['staff'] . '</div><div class="text-muted x-small">' . e(t('Staff')) . '</div></div><div class="col-4"><div class="fw-bold fs-5">' . (int)$r['classes'] . '</div><div class="text-muted x-small">' . e(t('Classes')) . '</div></div></div>'
        . '<table class="table table-sm small mb-2"><tbody><tr><td class="text-muted">' . e(t('Attendance 30 d')) . '</td><td class="text-end">' . ($r['att'] !== null ? (int)$r['att'] . '%' : '—') . '</td></tr><tr><td class="text-muted">' . e(t('Average (published)')) . '</td><td class="text-end">' . e($r['avg_mark'] ?? '—') . '</td></tr><tr><td class="text-muted">' . e(t('Fees collected')) . '</td><td class="text-end">' . money($r['collected']) . ($rate !== null ? ' <span class="text-muted">(' . $rate . '%)</span>' : '') . '</td></tr><tr><td class="text-muted">' . e(t('Administrator')) . '</td><td class="text-end">' . e($r['admin_name'] ?: '—') . '</td></tr></tbody></table>'
        . (!$here ? ($r['my_account'] ? '<form method="post" action="' . e(url('sms/campuses', ['a' => 'switch'])) . '">' . csrf_field() . '<input type="hidden" name="school" value="' . (int)$r['id'] . '"><button class="btn btn-sm btn-primary w-100"><i class="bi bi-arrow-left-right"></i> ' . e(t('Switch to this campus')) . '</button></form>' : '<div class="x-small text-muted">' . e(t('Separate administration — you have no account on this campus.')) . '</div>') : '')
        . '</div></div></div>';
}
echo '</div>';
sms_layout_end();
