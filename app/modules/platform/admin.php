<?php
/** Platform administration: verification, moderation, users, school tenants, plans, AI governance, integration health (SRS 4.2, 14.4, 15). */
require_once EDV_ROOT . '/app/modules/oidc/_lib.php';
require_once __DIR__ . '/_lib.php';
$me = require_pu(['admin']);
$uid = (int)$me['id'];
$tab = get('tab', 'overview');

if (is_post()) {
    csrf_check();
    $a = action();
    switch ($a) {
        case 'school_save':
            $sc = one('SELECT * FROM schools WHERE id=?', [int_in('id')]) ?: abort(404);
            $code = strtoupper(preg_replace('/[^A-Za-z0-9]/', '', (string) post('code')));
            if ($code === '' || val('SELECT 1 FROM schools WHERE code=? AND id<>?', [$code, $sc['id']])) { flash('error', t('This school code is empty or already used.')); redirect(url('platform/admin', ['tab' => 'school', 'id' => $sc['id']])); }
            $d = ['name' => mb_substr(trim((string) post('name')), 0, 160) ?: $sc['name'], 'code' => $code, 'city' => mb_substr((string) post('city'), 0, 80), 'address' => mb_substr((string) post('address'), 0, 255), 'phone' => mb_substr((string) post('phone'), 0, 40),
                'email' => filter_var(post('email'), FILTER_VALIDATE_EMAIL) ? post('email') : null, 'motto' => mb_substr((string) post('motto'), 0, 160),
                'plan_code' => plan((string) post('plan')) ? post('plan') : $sc['plan_code'], 'status' => in_array(post('status'), ['active', 'trial', 'suspended'], true) ? post('status') : $sc['status'],
                'subsystem' => in_array(post('subsystem'), ['anglophone', 'francophone', 'bilingual'], true) ? post('subsystem') : $sc['subsystem'], 'language' => post('language') === 'fr' ? 'fr' : 'en',
                'group_id' => int_in('group_id') ?: null, 'campus_name' => mb_substr(trim((string) post('campus_name')), 0, 120) ?: null, 'sso_enabled' => post('sso_enabled') ? 1 : 0];
            update('schools', $d, 'id=?', [$sc['id']]);
            if ($pw = (string) post('admin_password')) {
                if ($err = password_ok($pw)) { flash('error', $err); redirect(url('platform/admin', ['tab' => 'school', 'id' => $sc['id']])); }
                $adm = (int) val("SELECT u.id FROM users u JOIN user_roles r ON r.user_id=u.id AND r.role='admin' WHERE u.school_id=? ORDER BY u.id LIMIT 1", [$sc['id']]);
                if ($adm) { update('users', ['password_hash' => hash_password($pw), 'failed_logins' => 0, 'locked_until' => null], 'id=?', [$adm]); bump_epoch($adm); audit('platform.school_admin_password', 'user', $adm, 'success', null, (int)$sc['id']); }
            }
            audit('platform.school_edit', 'school', $sc['id'], 'success', array_diff_assoc(array_map('strval', array_intersect_key($d, $sc)), array_map('strval', array_intersect_key($sc, $d))));
            flash('success', t('School saved.'));
            redirect(url('platform/admin', ['tab' => 'school', 'id' => $sc['id']]));
        case 'user_save':
            $u = one('SELECT * FROM platform_users WHERE id=?', [int_in('id')]) ?: abort(404);
            $email = strtolower(trim((string) post('email')));
            if (!filter_var($email, FILTER_VALIDATE_EMAIL) || val('SELECT 1 FROM platform_users WHERE email=? AND id<>?', [$email, $u['id']])) { flash('error', t('Enter a valid e-mail that no other account uses.')); redirect(url('platform/admin', ['tab' => 'user', 'id' => $u['id']])); }
            $d = ['name' => mb_substr(trim((string) post('name')), 0, 160) ?: $u['name'], 'email' => $email, 'phone' => mb_substr((string) post('phone'), 0, 40) ?: null,
                'status' => in_array(post('status'), ['active', 'suspended'], true) && (int)$u['id'] !== $uid ? post('status') : $u['status'], 'email_verified' => post('email_verified') ? 1 : 0,
                'plan_code' => plan((string) post('plan')) ? post('plan') : $u['plan_code'], 'plan_expires' => preg_match('/^\d{4}-\d{2}-\d{2}$/', (string) post('plan_expires')) ? post('plan_expires') : null];
            update('platform_users', $d, 'id=?', [$u['id']]);
            if ($d['status'] === 'suspended' && $u['status'] !== 'suspended') q('UPDATE platform_users SET session_epoch=session_epoch+1 WHERE id=?', [$u['id']]);
            if ($u['type'] === 'teacher' && is_array($_POST['profile'] ?? null)) {
                $p = $_POST['profile'];
                q('UPDATE teacher_profiles SET headline=?, city=?, subjects=?, bio=? WHERE user_id=?', [mb_substr((string)($p['headline'] ?? ''), 0, 160), mb_substr((string)($p['city'] ?? ''), 0, 80), mb_substr((string)($p['subjects'] ?? ''), 0, 255), mb_substr((string)($p['bio'] ?? ''), 0, 2000), $u['id']]);
            }
            audit('platform.user_edit', 'platform_user', $u['id']);
            flash('success', t('Account saved.'));
            redirect(url('platform/admin', ['tab' => 'user', 'id' => $u['id']]));
        case 'group_create':
            $name = mb_substr(trim((string) post('name')), 0, 160);
            if ($name === '') { flash('error', t('Give the group a name.')); redirect(url('platform/admin', ['tab' => 'groups'])); }
            $gid = insert('school_groups', ['name' => $name]);
            foreach (array_map('intval', (array)($_POST['schools'] ?? [])) as $sid) update('schools', ['group_id' => $gid], 'id=?', [$sid]);
            audit('platform.group_create', 'school_group', $gid);
            flash('success', t('Group created. Set each campus name in the school’s page.'));
            redirect(url('platform/admin', ['tab' => 'groups']));
        case 'group_rename':
            q('UPDATE school_groups SET name=? WHERE id=?', [mb_substr(trim((string) post('name')), 0, 160), int_in('id')]);
            audit('platform.group_rename', 'school_group', int_in('id'));
            redirect(url('platform/admin', ['tab' => 'groups']));
        case 'job_set':
            $to = in_array(post('status'), ['draft', 'published', 'paused', 'closed', 'archived'], true) ? post('status') : 'closed';
            update('jobs', ['status' => $to, 'featured_until' => post('featured') ? date('Y-m-d', strtotime('+30 days')) : null], 'id=?', [int_in('id')]);
            audit('platform.job_set', 'job', int_in('id'), 'success', ['status' => $to]);
            redirect(url('platform/admin', ['tab' => 'jobs']));
        case 'post_status':
            $op = (string) post('op');
            $to = ['hide' => 'hidden', 'restore' => 'active', 'delete' => 'deleted'][$op] ?? null;
            if (!$to) abort(400);
            q('UPDATE posts SET status=? WHERE id=?', [$to, int_in('id')]);
            audit('platform.post_' . $op, 'post', int_in('id'), 'success', ['note' => mb_substr((string) post('note'), 0, 200)]);
            break;
        case 'job_status':
            $to = post('op') === 'close' ? 'closed' : 'published';
            q('UPDATE jobs SET status=? WHERE id=?', [$to, int_in('id')]);
            audit('platform.job_' . $to, 'job', int_in('id'));
            break;
        case 'support_enter':
            // Audited support access: open a school as its administrator (reason required)
            $sc = one('SELECT * FROM schools WHERE id=?', [int_in('school')]);
            $reason = trim((string) post('reason'));
            if (!$sc || mb_strlen($reason) < 5) { flash('error', t('Choose a school and give the reason for the support session.')); redirect(url('platform/admin', ['tab' => 'schools'])); }
            $adm = (int) val("SELECT u.id FROM users u JOIN user_roles r ON r.user_id=u.id AND r.role='admin' WHERE u.school_id=? AND u.status='active' ORDER BY u.id LIMIT 1", [$sc['id']]);
            if (!$adm) { flash('error', t('This school has no active administrator account.')); redirect(url('platform/admin', ['tab' => 'school', 'id' => $sc['id']])); }
            audit('platform.support_enter', 'school', $sc['id'], 'success', ['reason' => mb_substr($reason, 0, 255)]);
            audit('support.session_started', 'user', $adm, 'success', ['by_platform_admin' => $uid, 'reason' => mb_substr($reason, 0, 255)], (int)$sc['id']);
            sms_start_session($adm, false);
            $_SESSION['support'] = ['pu' => $uid, 'name' => $me['name'], 'school' => (int)$sc['id'], 'reason' => mb_substr($reason, 0, 255)];
            redirect(url('sms/dashboard'));
        case 'support_exit':
            if (!empty($_SESSION['support'])) audit('support.session_ended', 'school', $_SESSION['support']['school'], 'success', null, (int)$_SESSION['support']['school']);
            $back = (int)($_SESSION['support']['school'] ?? 0);
            unset($_SESSION['support'], $_SESSION['sms_uid'], $_SESSION['sms_school'], $_SESSION['sms_role'], $_SESSION['sms_epoch']);
            redirect(url('platform/admin', $back ? ['tab' => 'school', 'id' => $back] : ['tab' => 'schools']));
        case 'demo_reset':
            $id = demo_ensure(true);
            audit('demo.reset', 'school', $id);
            flash('success', t('The demo pool was rebuilt.'));
            redirect(url('platform/admin', ['tab' => 'schools']));
        case 'verify':
            $c = one('SELECT * FROM verification_cases WHERE id=?', [int_in('id')]);
            if (!$c) abort(404);
            $ok = post('decision') === 'approve';
            update('verification_cases', ['status' => $ok ? 'approved' : 'rejected', 'reviewed_by' => $uid, 'review_note' => mb_substr((string)post('note'), 0, 255)], 'id=?', [$c['id']]);
            update('institution_pages', ['verification' => $ok ? 'verified' : 'rejected'], 'id=?', [$c['page_id']]);
            $owner = (int) val('SELECT owner_id FROM institution_pages WHERE id=?', [$c['page_id']]);
            notify('platform', $owner, $ok ? t('Your institution is verified') : t('Verification not approved'), (string)post('note'), url('careers/institution', ['a' => 'edit']), ['email']);
            audit('platform.verification_' . ($ok ? 'approved' : 'rejected'), 'institution_page', $c['page_id']);
            break;
        case 'moderate':
            $r = one('SELECT * FROM content_reports WHERE id=?', [int_in('id')]);
            if (!$r) abort(404);
            $op = post('op');
            if ($op === 'action') {
                $map = ['post' => "UPDATE posts SET status='hidden' WHERE id=?", 'comment' => "UPDATE comments SET status='hidden' WHERE id=?", 'story' => 'DELETE FROM stories WHERE id=?', 'resource' => "UPDATE educational_resources SET status='taken_down' WHERE id=?", 'job' => "UPDATE jobs SET status='closed' WHERE id=?", 'user' => "UPDATE platform_users SET status='suspended', session_epoch=session_epoch+1 WHERE id=? AND type<>'admin'"];
                if (isset($map[$r['target_type']])) q($map[$r['target_type']], [$r['target_id']]);
                if ($r['target_type'] === 'group') q("UPDATE communities SET privacy='invite' WHERE id=?", [$r['target_id']]);
            } elseif ($op === 'restore' && $r['target_type'] === 'resource') {
                q("UPDATE educational_resources SET status='active' WHERE id=?", [$r['target_id']]);
            }
            update('content_reports', ['status' => $op === 'action' ? 'actioned' : 'dismissed', 'handled_by' => $uid, 'resolution' => mb_substr((string)post('note'), 0, 255)], 'id=?', [$r['id']]);
            audit('platform.moderation_' . $op, $r['target_type'], $r['target_id'], 'success', ['report' => $r['id']]);
            break;
        case 'user':
            $u = one('SELECT * FROM platform_users WHERE id=?', [int_in('id')]);
            if (!$u || (int)$u['id'] === $uid) abort(400);
            if (post('op') === 'toggle') update('platform_users', ['status' => $u['status'] === 'active' ? 'suspended' : 'active', 'session_epoch' => (int)$u['session_epoch'] + 1], 'id=?', [$u['id']]);
            if (post('op') === 'plan' && plan((string)post('plan'))) update('platform_users', ['plan_code' => post('plan'), 'plan_expires' => post('plan') === 'free' ? null : (post('expires') ?: date('Y-m-d', strtotime('+1 month')))], 'id=?', [$u['id']]);
            audit('platform.user_' . post('op'), 'platform_user', $u['id']);
            break;
        case 'school_create':
            $code = strtoupper(preg_replace('/[^A-Z0-9]/i', '', (string)post('code')));
            $email = strtolower((string)post('admin_email'));
            if (!$code || !post('name') || !filter_var($email, FILTER_VALIDATE_EMAIL) || val('SELECT 1 FROM schools WHERE code=?', [$code])) { flash('error', t('Enter a unique school code, a name and a valid administrator email.')); back(); }
            $tmp = 'Edv' . random_int(100000, 999999) . 'x';
            $sid = tx(function () use ($code, $email, $tmp) {
                $sid = insert('schools', ['name' => mb_substr((string)post('name'), 0, 160), 'code' => $code, 'city' => post('city'), 'plan_code' => plan((string)post('plan')) ? post('plan') : 'essential', 'language' => post('language') === 'fr' ? 'fr' : 'en', 'subsystem' => in_array(post('subsystem'), ['anglophone', 'francophone', 'bilingual'], true) ? post('subsystem') : 'anglophone', 'sso_secret' => rand_token(32)]);
                $u = insert('users', ['school_id' => $sid, 'name' => mb_substr((string)post('admin_name'), 0, 160) ?: 'Administrator', 'email' => $email, 'password_hash' => hash_password($tmp)]);
                insert('user_roles', ['user_id' => $u, 'role' => 'admin']);
                // Sensible presets (Anglophone / Francophone)
                foreach ([[16, 20, 'A', 'Excellent'], [14, 15.99, 'B', 'Very good'], [12, 13.99, 'C', 'Good'], [10, 11.99, 'D', 'Fair'], [0, 9.99, 'F', 'Fail']] as [$mn, $mx, $g, $r]) insert('grading_scales', ['school_id' => $sid, 'min_score' => $mn, 'max_score' => $mx, 'grade' => $g, 'remark' => $r]);
                insert('subscriptions', ['subject_kind' => 'school', 'subject_id' => $sid, 'plan_code' => post('plan') ?: 'essential', 'starts_at' => date('Y-m-d'), 'ends_at' => date('Y-m-d', strtotime('+1 year')), 'amount' => 0]);
                return $sid;
            });
            native_idp_sync();
            send_email($email, t('Your CREDORA school is ready'), t('School code') . ": $code\n" . t('Email') . ": $email\n" . t('Temporary password') . ": $tmp\n" . base_url(url('sms/auth')));
            audit('platform.school_created', 'school', $sid);
            flash('success', t('School created. Administrator login details were emailed.'));
            break;
        case 'school_update':
            $s = one('SELECT * FROM schools WHERE id=?', [int_in('id')]);
            if (!$s) abort(404);
            update('schools', ['plan_code' => plan((string)post('plan')) ? post('plan') : $s['plan_code'], 'status' => in_array(post('status'), ['active', 'suspended', 'trial'], true) ? post('status') : $s['status']], 'id=?', [$s['id']]);
            audit('platform.school_updated', 'school', $s['id'], 'success', ['plan' => post('plan'), 'status' => post('status')]);
            native_idp_sync();
            break;
        case 'plan':
            $p = one('SELECT * FROM plans WHERE id=?', [int_in('id')]);
            if (!$p) abort(404);
            update('plans', ['price' => (int)post('price'), 'price_year' => (int)post('price_year'), 'min_annual' => (int)post('min_annual'), 'ai_credits' => (int)post('ai_credits'), 'features' => mb_substr((string)post('features'), 0, 1000)], 'id=?', [$p['id']]);
            audit('platform.plan_updated', 'plan', $p['code']);
            break;
        case 'prompt':
            $key = preg_replace('/[^a-z_]/', '', (string)post('prompt_key'));
            $ver = (int) val('SELECT COALESCE(MAX(version),0)+1 FROM ai_prompts WHERE prompt_key=?', [$key]);
            q('UPDATE ai_prompts SET active=0 WHERE prompt_key=?', [$key]);
            insert('ai_prompts', ['prompt_key' => $key, 'version' => $ver, 'template' => (string)post('template'), 'active' => 1]);
            audit('platform.prompt_version', 'ai_prompt', $key . ' v' . $ver);
            break;
        case 'prompt_activate':
            $pr = one('SELECT * FROM ai_prompts WHERE id=?', [int_in('id')]);
            if ($pr) { q('UPDATE ai_prompts SET active=0 WHERE prompt_key=?', [$pr['prompt_key']]); q('UPDATE ai_prompts SET active=1 WHERE id=?', [$pr['id']]); audit('platform.prompt_rollback', 'ai_prompt', $pr['prompt_key'] . ' v' . $pr['version']); }
            break;
    }
    flash('success', t('Done.'));
    redirect(url('platform/admin', ['tab' => $tab]));
}

// Platform PDF reports (A4, CREDORA header)
if ($tab === 'pdf') {
    $doc = (string) get('doc', 'summary');
    audit('platform.report_pdf', 'report', $doc);
    $c = fn(string $sql) => (int) val($sql);
    $land = in_array($doc, ['schools', 'audit', 'profiles'], true);
    doc_layout_start(t('Platform report'), $land);
    echo doc_page_open();
    if ($doc === 'summary') {
        echo platform_doc_header(t('Platform summary'), t('As at :d', ['d' => date('d/m/Y H:i')]));
        $k = [[t('Schools'), $c("SELECT COUNT(*) FROM schools WHERE code NOT LIKE 'SBX%'")], [t('Active students'), $c("SELECT COUNT(*) FROM students s JOIN schools sc ON sc.id=s.school_id WHERE s.status='active' AND sc.code NOT LIKE 'SBX%'")], [t('Staff accounts'), $c("SELECT COUNT(DISTINCT u.id) FROM users u JOIN user_roles r ON r.user_id=u.id AND r.role IN ('admin','owner','finance','teacher') JOIN schools sc ON sc.id=u.school_id WHERE sc.code NOT LIKE 'SBX%'")],
            [t('Connect teachers'), $c("SELECT COUNT(*) FROM platform_users WHERE type='teacher'")], [t('Institutions'), $c('SELECT COUNT(*) FROM institution_pages')], [t('Published jobs'), $c("SELECT COUNT(*) FROM jobs WHERE status='published'")],
            [t('Applications (30 d)'), $c('SELECT COUNT(*) FROM applications WHERE created_at > NOW() - INTERVAL 30 DAY')], [t('Posts (30 d)'), $c('SELECT COUNT(*) FROM posts WHERE created_at > NOW() - INTERVAL 30 DAY')], [t('Open reports'), $c("SELECT COUNT(*) FROM content_reports WHERE status='open'")]];
        echo '<div class="doc-kpis" style="--n:3">';
        foreach ($k as $i => [$l, $v]) echo '<div class="doc-kpi' . ($i === 0 ? ' hl' : '') . '"><b>' . number_format($v, 0, ',', ' ') . '</b><span>' . e($l) . '</span></div>';
        echo '</div>';
        $byPlan = all("SELECT p.name, COUNT(s.id) n FROM plans p LEFT JOIN schools s ON s.plan_code=p.code AND s.code NOT LIKE 'SBX%' WHERE p.kind='school' GROUP BY p.code ORDER BY p.sort");
        $fees = array_sum(array_map(fn($s) => school_annual_fee($s['plan_code'], (int)$s['n']), all("SELECT s.plan_code, (SELECT COUNT(*) FROM students st WHERE st.school_id=s.id AND st.status='active') n FROM schools s WHERE s.code NOT LIKE 'SBX%'")));
        echo '<div class="doc-grid2"><div><div class="doc-section">' . e(t('Schools by plan')) . '</div><table class="doc-table compact"><tbody>';
        foreach ($byPlan as $p) echo '<tr><td class="l">' . e($p['name']) . '</td><td class="strong">' . (int)$p['n'] . '</td></tr>';
        echo '</tbody></table></div><div><div class="doc-section">' . e(t('Revenue')) . '</div><table class="doc-table compact"><tbody><tr><td class="l">' . e(t('Est. yearly subscriptions')) . '</td><td class="strong">' . money($fees, 'XAF') . '</td></tr><tr><td class="l">' . e(t('Platform payments (30 d)')) . '</td><td class="strong">' . money($c("SELECT COALESCE(SUM(amount),0) FROM platform_payments WHERE status='paid' AND created_at > NOW() - INTERVAL 30 DAY"), 'XAF') . '</td></tr><tr><td class="l">' . e(t('Paying teachers')) . '</td><td class="strong">' . $c("SELECT COUNT(*) FROM platform_users WHERE plan_code NOT IN ('free','') AND plan_expires>=CURDATE()") . '</td></tr></tbody></table></div></div>';
    } elseif ($doc === 'schools') {
        echo platform_doc_header(t('Schools report'), t('As at :d', ['d' => date('d/m/Y')]));
        $rows = all("SELECT s.*, g.name gname, (SELECT COUNT(*) FROM students st WHERE st.school_id=s.id AND st.status='active') n, (SELECT COUNT(DISTINCT u.id) FROM users u JOIN user_roles r ON r.user_id=u.id AND r.role IN ('admin','owner','finance','teacher') WHERE u.school_id=s.id) staff, (SELECT COALESCE(SUM(i.paid),0) FROM invoices i WHERE i.school_id=s.id AND i.status<>'void') collected FROM schools s LEFT JOIN school_groups g ON g.id=s.group_id WHERE s.code NOT LIKE 'SBX%' ORDER BY s.name");
        echo '<table class="doc-table compact"><thead><tr><th>#</th><th class="l">' . e(t('School')) . '</th><th>' . e(t('Code')) . '</th><th class="l">' . e(t('Group / campus')) . '</th><th>' . e(t('City')) . '</th><th>' . e(t('Plan')) . '</th><th>' . e(t('Students')) . '</th><th>' . e(t('Staff')) . '</th><th class="r">' . e(t('Fees collected')) . '</th><th class="r">' . e(t('Est. yearly fee')) . '</th><th>' . e(t('Status')) . '</th></tr></thead><tbody>';
        foreach ($rows as $i => $s) echo '<tr><td>' . ($i + 1) . '</td><td class="l strong">' . e($s['name']) . '</td><td>' . e($s['code']) . '</td><td class="l">' . e(trim(($s['gname'] ?? '') . ($s['campus_name'] ? ' · ' . $s['campus_name'] : ''), ' ·') ?: '—') . '</td><td>' . e($s['city'] ?: '—') . '</td><td>' . e(plan($s['plan_code'])['name'] ?? $s['plan_code']) . '</td><td>' . (int)$s['n'] . '</td><td>' . (int)$s['staff'] . '</td><td class="r">' . money($s['collected'], 'XAF') . '</td><td class="r">' . money(school_annual_fee($s['plan_code'], (int)$s['n']), 'XAF') . '</td><td>' . e(t(ucfirst($s['status']))) . '</td></tr>';
        echo '</tbody></table>';
    } elseif ($doc === 'users') {
        echo platform_doc_header(t('CREDORA Connect members'), t('As at :d', ['d' => date('d/m/Y')]));
        $rows = all('SELECT u.*, tp.city, tp.subjects FROM platform_users u LEFT JOIN teacher_profiles tp ON tp.user_id=u.id ORDER BY u.type, u.name LIMIT 2000');
        echo '<table class="doc-table compact"><thead><tr><th>#</th><th class="l">' . e(t('Name')) . '</th><th class="l">' . e(t('Email')) . '</th><th>' . e(t('Type')) . '</th><th>' . e(t('City')) . '</th><th>' . e(t('Plan')) . '</th><th>' . e(t('Joined')) . '</th><th>' . e(t('Status')) . '</th></tr></thead><tbody>';
        foreach ($rows as $i => $u) echo '<tr><td>' . ($i + 1) . '</td><td class="l strong">' . e($u['name']) . '</td><td class="l">' . e($u['email']) . '</td><td>' . e(t(ucfirst($u['type']))) . '</td><td>' . e($u['city'] ?: '—') . '</td><td>' . e(plan((string)$u['plan_code'])['name'] ?? ($u['plan_code'] ?: '—')) . '</td><td>' . e(fdate($u['created_at'])) . '</td><td>' . e(t(ucfirst($u['status']))) . '</td></tr>';
        echo '</tbody></table>';
    } elseif ($doc === 'profiles') {
        $f = ['subject' => trim((string) get('subject', '')), 'city' => trim((string) get('city', '')), 'open' => (bool) get('open')];
        echo platform_doc_header(t('Best CREDORA profiles'), trim(t('Top 50 educators by profile score') . ($f['subject'] ? ' · ' . $f['subject'] : '') . ($f['city'] ? ' · ' . $f['city'] : '')));
        echo '<table class="doc-table compact"><thead><tr><th>#</th><th>' . e(t('Score')) . '</th><th class="l">' . e(t('Educator')) . '</th><th class="l">' . e(t('Subjects')) . '</th><th>' . e(t('City')) . '</th><th>' . e(t('Profile')) . '</th><th>' . e(t('Verified')) . '</th><th>' . e(t('Connections')) . '</th><th>' . e(t('Engagement')) . '</th><th>' . e(t('Open to work')) . '</th></tr></thead><tbody>';
        foreach (platform_profile_scores($f, 50) as $i => $r) echo '<tr><td>' . ($i + 1) . '</td><td class="strong pass">' . (int)$r['score'] . '</td><td class="l strong">' . e($r['name']) . '<div class="x-small text-muted fw-normal">' . e($r['headline']) . '</div></td><td class="l">' . e($r['subjects']) . '</td><td>' . e($r['city'] ?: '—') . '</td><td>' . (int)$r['complete'] . '%</td><td>' . (int)$r['verified'] . '</td><td>' . (int)$r['connections'] . '</td><td>' . (int)$r['engagement'] . '</td><td>' . ($r['open_to_work'] ? '✓' : '') . '</td></tr>';
        echo '</tbody></table><div class="doc-key">' . e(t('Score out of 100: profile completeness 35 · verified experience 18 · network 14 · followers 8 · engagement on posts (90 days) 15 · activity 10.')) . '</div>';
    } elseif ($doc === 'jobs') {
        echo platform_doc_header(t('Jobs report'), t('As at :d', ['d' => date('d/m/Y')]));
        echo '<table class="doc-table compact"><thead><tr><th>#</th><th class="l">' . e(t('Job')) . '</th><th class="l">' . e(t('Institution')) . '</th><th>' . e(t('City')) . '</th><th>' . e(t('Applications')) . '</th><th>' . e(t('Deadline')) . '</th><th>' . e(t('Status')) . '</th></tr></thead><tbody>';
        foreach (all('SELECT j.*, ip.name page, (SELECT COUNT(*) FROM applications a WHERE a.job_id=j.id) apps FROM jobs j JOIN institution_pages ip ON ip.id=j.page_id ORDER BY j.created_at DESC LIMIT 500') as $i => $j) echo '<tr><td>' . ($i + 1) . '</td><td class="l strong">' . e($j['title']) . '</td><td class="l">' . e($j['page']) . '</td><td>' . e($j['city']) . '</td><td>' . (int)$j['apps'] . '</td><td>' . e($j['deadline'] ? fdate($j['deadline']) : '—') . '</td><td>' . e(t(ucfirst($j['status']))) . '</td></tr>';
        echo '</tbody></table>';
    } else {
        $sch = int_in('school'); $act = trim((string) get('q', '')); $w = '1=1'; $args = [];
        if ($sch) { $w .= ' AND a.school_id=?'; $args[] = $sch; }
        if ($act !== '') { $w .= ' AND a.action LIKE ?'; $args[] = "%$act%"; }
        echo platform_doc_header(t('Audit log'), t('Latest 200 actions') . ($sch ? ' · ' . val('SELECT name FROM schools WHERE id=?', [$sch]) : ''));
        echo '<table class="doc-table compact dense"><thead><tr><th>' . e(t('When')) . '</th><th class="l">' . e(t('School')) . '</th><th>' . e(t('Actor')) . '</th><th class="l">' . e(t('Action')) . '</th><th>' . e(t('Target')) . '</th><th>' . e(t('Outcome')) . '</th></tr></thead><tbody>';
        foreach (all("SELECT a.*, s.name sname FROM audit_logs a LEFT JOIN schools s ON s.id=a.school_id WHERE $w ORDER BY a.id DESC LIMIT 200", $args) as $l) echo '<tr><td>' . e(fdate($l['created_at'], true)) . '</td><td class="l">' . e($l['sname'] ?: t('Platform')) . '</td><td>' . e($l['actor_kind']) . ' #' . (int)$l['actor_id'] . '</td><td class="l">' . e($l['action']) . '</td><td>' . e($l['target_type'] . ' ' . $l['target_id']) . '</td><td>' . e($l['outcome']) . '</td></tr>';
        echo '</tbody></table>';
    }
    echo doc_signatures([t('Platform administrator')]) . doc_footer('PF-' . strtoupper($doc) . '-' . date('Ymd')) . doc_page_close();
    doc_layout_end();
    exit;
}

$titles = ['overview' => 'Dashboard', 'analytics' => 'Schools analytics', 'reports' => 'Reports (PDF)', 'schools' => 'Schools', 'school' => 'School', 'groups' => 'Groups & campuses', 'verify' => 'Verification', 'users' => 'Members', 'user' => 'Member', 'profiles' => 'Best profiles', 'content' => 'Posts', 'jobs' => 'Jobs', 'moderation' => 'Reports & moderation', 'plans' => 'Plans & prices', 'audit' => 'Audit log', 'ai' => 'AI governance', 'integration' => 'Integration'];
$active = ['school' => 'schools', 'user' => 'users'][$tab] ?? $tab;
platform_layout_start(t($titles[$tab] ?? 'Platform'), $active, t('CREDORA platform console — every school, member and setting'));

if ($tab === 'overview') {
    $c = fn($sql) => (int) val($sql);
    echo '<div class="row g-3 mb-3">' . stat_tile(t('Teachers'), $c("SELECT COUNT(*) FROM platform_users WHERE type='teacher'"), 'person') . stat_tile(t('Institutions'), $c("SELECT COUNT(*) FROM institution_pages"), 'building', 'info') . stat_tile(t('School tenants'), $c("SELECT COUNT(*) FROM schools WHERE code NOT LIKE 'SBX%'"), 'diagram-3', 'success') . stat_tile(t('Students managed'), $c("SELECT COUNT(*) FROM students s JOIN schools sc ON sc.id=s.school_id WHERE s.status='active' AND sc.code NOT LIKE 'SBX%'"), 'people', 'warning') . '</div>';
    echo '<div class="row g-3 mb-3">' . stat_tile(t('Open vacancies'), $c("SELECT COUNT(*) FROM jobs WHERE status='published'"), 'briefcase') . stat_tile(t('Applications (30 d)'), $c("SELECT COUNT(*) FROM applications WHERE created_at > NOW() - INTERVAL 30 DAY"), 'send', 'info') . stat_tile(t('Open reports'), $c("SELECT COUNT(*) FROM content_reports WHERE status='open'"), 'flag', 'danger') . stat_tile(t('Pending verifications'), $c("SELECT COUNT(*) FROM verification_cases WHERE status='pending'"), 'patch-question', 'warning') . '</div>';
    $completion = all("SELECT tp.user_id FROM teacher_profiles tp LIMIT 500");
    require_once EDV_ROOT . '/app/modules/connect/_lib.php';
    $over80 = count(array_filter($completion, fn($r) => profile_completeness((int)$r['user_id'])['percent'] >= 80));
    $rev = (int) val("SELECT COALESCE(SUM(amount),0) FROM platform_payments WHERE status='paid' AND created_at > NOW() - INTERVAL 30 DAY");
    $pro = $c("SELECT COUNT(*) FROM platform_users WHERE plan_code<>'free' AND plan_expires>=CURDATE()");
    echo '<div class="row g-3">' . stat_tile(t('Profiles ≥ 80% complete'), $completion ? round($over80 * 100 / count($completion)) . '%' : '—', 'person-check', 'success', t('KPI target ≥ 50%')) . stat_tile(t('Paying teachers'), $pro, 'patch-check', 'primary') . stat_tile(t('Platform revenue (30 d)'), money($rev, 'XAF'), 'cash-coin', 'success') . stat_tile(t('SSO launches (30 d)'), $c("SELECT COUNT(*) FROM integration_events WHERE event='launch' AND created_at > NOW() - INTERVAL 30 DAY"), 'box-arrow-in-right', 'info') . '</div>';
    $latestSchools = all("SELECT * FROM schools WHERE code NOT LIKE 'SBX%' ORDER BY created_at DESC LIMIT 6");
    $latestUsers = all('SELECT * FROM platform_users ORDER BY created_at DESC LIMIT 6');
    $latestActions = all("SELECT * FROM audit_logs WHERE action LIKE 'platform.%' OR action LIKE 'school.self%' ORDER BY id DESC LIMIT 8");
    echo '<div class="row g-3 mt-1"><div class="col-lg-4"><div class="card shadow-sm h-100"><div class="card-body"><h2 class="h6">' . e(t('Latest schools')) . '</h2>';
    foreach ($latestSchools as $x) echo '<a class="d-flex justify-content-between border-bottom py-2 text-reset" href="' . e(url('platform/admin', ['tab' => 'school', 'id' => $x['id']])) . '"><span>' . e($x['name']) . '<span class="x-small text-muted d-block">' . e($x['code']) . ' · ' . e(plan($x['plan_code'])['name'] ?? $x['plan_code']) . '</span></span><span class="x-small text-muted">' . e(ago($x['created_at'])) . '</span></a>';
    echo '</div></div></div><div class="col-lg-4"><div class="card shadow-sm h-100"><div class="card-body"><h2 class="h6">' . e(t('Newest Connect members')) . '</h2>';
    foreach ($latestUsers as $x) echo '<a class="d-flex justify-content-between border-bottom py-2 text-reset" href="' . e(url('platform/admin', ['tab' => 'user', 'id' => $x['id']])) . '"><span>' . e($x['name']) . '<span class="x-small text-muted d-block">' . e(t(ucfirst($x['type']))) . '</span></span><span class="x-small text-muted">' . e(ago($x['created_at'])) . '</span></a>';
    echo '</div></div></div><div class="col-lg-4"><div class="card shadow-sm h-100"><div class="card-body"><h2 class="h6">' . e(t('Latest platform actions')) . '</h2>';
    foreach ($latestActions as $x) echo '<div class="d-flex justify-content-between border-bottom py-2 small"><code>' . e($x['action']) . '</code><span class="text-muted">' . e(ago($x['created_at'])) . '</span></div>';
    if (!$latestActions) echo '<div class="small text-muted">' . e(t('Nothing yet.')) . '</div>';
    echo '<a class="btn btn-sm btn-light mt-2" href="' . e(url('platform/admin', ['tab' => 'audit'])) . '">' . e(t('Full audit log')) . '</a></div></div></div></div>';
}

if ($tab === 'verify') {
    $rows = all("SELECT c.*, ip.name, ip.city, ip.type, u.name by_name FROM verification_cases c JOIN institution_pages ip ON ip.id=c.page_id JOIN platform_users u ON u.id=c.submitted_by ORDER BY c.status='pending' DESC, c.created_at DESC LIMIT 100");
    echo '<div class="card shadow-sm"><div class="list-group list-group-flush">';
    foreach ($rows as $r) {
        echo '<div class="list-group-item"><div class="d-flex justify-content-between"><strong>' . e($r['name']) . '</strong>' . badge($r['status']) . '</div><div class="small text-muted">' . e($r['type']) . ' · ' . e($r['city']) . ' · ' . e($r['by_name']) . ' · ' . e(fdate($r['created_at'])) . '</div><div class="small" style="white-space:pre-wrap">' . e($r['evidence']) . '</div>' . ($r['file_path'] ? '<a class="small" href="' . e(file_url($r['file_path'], 900)) . '"><i class="bi bi-paperclip"></i> ' . e(t('Evidence file')) . '</a>' : '');
        if ($r['status'] === 'pending') echo '<form method="post" action="' . e(url('platform/admin', ['a' => 'verify', 'tab' => 'verify'])) . '" class="d-flex gap-2 mt-2">' . csrf_field() . '<input type="hidden" name="id" value="' . (int)$r['id'] . '"><input class="form-control form-control-sm" name="note" placeholder="' . e(t('Note (e.g. confirmed by phone with the principal)')) . '"><button class="btn btn-sm btn-success" name="decision" value="approve">' . e(t('Approve')) . '</button><button class="btn btn-sm btn-outline-danger" name="decision" value="reject">' . e(t('Reject')) . '</button></form>';
        echo '</div>';
    }
    if (!$rows) echo empty_state(t('No verification requests.'));
    echo '</div></div>';
}

if ($tab === 'moderation') {
    $rows = all("SELECT r.*, u.name reporter FROM content_reports r JOIN platform_users u ON u.id=r.reporter_id ORDER BY r.status='open' DESC, r.source='ai' DESC, r.created_at DESC LIMIT 100");
    echo '<div class="alert alert-light border small">' . e(t('Automatic flags are suggestions for human review; nothing is removed without a moderator decision. Never open private message content unless it was reported.')) . '</div><div class="card shadow-sm"><div class="list-group list-group-flush">';
    foreach ($rows as $r) {
        $preview = match ($r['target_type']) {
            'post' => (string) val('SELECT body FROM posts WHERE id=?', [$r['target_id']]),
            'comment' => (string) val('SELECT body FROM comments WHERE id=?', [$r['target_id']]),
            'resource' => (string) val('SELECT title FROM educational_resources WHERE id=?', [$r['target_id']]),
            'user' => (string) val('SELECT CONCAT(name, " <", email, ">") FROM platform_users WHERE id=?', [$r['target_id']]),
            'job' => (string) val('SELECT title FROM jobs WHERE id=?', [$r['target_id']]),
            default => '#' . $r['target_id'],
        };
        echo '<div class="list-group-item"><div class="d-flex justify-content-between"><span><span class="chip">' . e(t(ucfirst($r['target_type']))) . '</span> <strong>' . e(t(ucfirst($r['reason']))) . '</strong>' . ($r['source'] === 'ai' ? ' <span class="badge text-bg-info"><i class="bi bi-stars"></i> ' . e(t('auto-flag')) . '</span>' : '') . '</span>' . badge($r['status'] === 'open' ? 'pending' : ($r['status'] === 'actioned' ? 'approved' : 'closed')) . '</div><div class="small text-muted">' . e(t('by')) . ' ' . e($r['reporter']) . ' · ' . e(fdate($r['created_at'], true)) . '</div><div class="small border rounded p-2 my-1 bg-light">' . e(mb_strimwidth($preview, 0, 400, '…')) . '</div><div class="small">' . nl2br(e($r['details'])) . '</div>';
        if ($r['status'] === 'open') echo '<form method="post" action="' . e(url('platform/admin', ['a' => 'moderate', 'tab' => 'moderation'])) . '" class="d-flex gap-2 mt-2">' . csrf_field() . '<input type="hidden" name="id" value="' . (int)$r['id'] . '"><input class="form-control form-control-sm" name="note" placeholder="' . e(t('Resolution note')) . '"><button class="btn btn-sm btn-danger" name="op" value="action">' . e(t('Take action')) . '</button>' . ($r['target_type'] === 'resource' ? '<button class="btn btn-sm btn-outline-success" name="op" value="restore">' . e(t('Reinstate')) . '</button>' : '') . '<button class="btn btn-sm btn-light" name="op" value="dismiss">' . e(t('Dismiss')) . '</button></form>';
        elseif ($r['resolution']) echo '<div class="x-small text-muted">' . e($r['resolution']) . '</div>';
        echo '</div>';
    }
    if (!$rows) echo empty_state(t('No reports.'), 'flag');
    echo '</div></div>';
}

if ($tab === 'users') {
    $q = trim((string)get('q', ''));
    $rows = all('SELECT * FROM platform_users WHERE (? = "" OR name LIKE ? OR email LIKE ?) ORDER BY created_at DESC LIMIT 100', [$q, "%$q%", "%$q%"]);
    $plans = pairs("SELECT code, name FROM plans WHERE kind='teacher'");
    echo '<form class="mb-3" action="index.php"><input type="hidden" name="r" value="platform/admin"><input type="hidden" name="tab" value="users"><input class="form-control form-control-sm" name="q" value="' . e($q) . '" placeholder="' . e(t('Search name or email')) . '"></form><div class="card shadow-sm"><div class="table-responsive"><table class="table table-sm align-middle mb-0"><thead><tr><th>' . e(t('Name')) . '</th><th>' . e(t('Type')) . '</th><th>' . e(t('Plan')) . '</th><th>' . e(t('Status')) . '</th><th></th></tr></thead><tbody>';
    foreach ($rows as $u) {
        echo '<tr><td>' . e($u['name']) . '<div class="x-small text-muted">' . e($u['email']) . '</div></td><td>' . e(t(ucfirst($u['type']))) . '</td><td>';
        if ($u['type'] === 'teacher') echo '<form method="post" action="' . e(url('platform/admin', ['a' => 'user', 'tab' => 'users'])) . '" class="d-flex gap-1">' . csrf_field() . '<input type="hidden" name="id" value="' . (int)$u['id'] . '"><input type="hidden" name="op" value="plan"><select class="form-select form-select-sm" name="plan">' . sel($plans, $u['plan_code'], false) . '</select><input class="form-control form-control-sm" type="date" name="expires" value="' . e($u['plan_expires']) . '"><button class="btn btn-sm btn-light"><i class="bi bi-check"></i></button></form>';
        echo '</td><td>' . badge($u['status']) . '</td><td class="text-nowrap"><a class="btn btn-sm btn-light" href="' . e(url('platform/admin', ['tab' => 'user', 'id' => $u['id']])) . '"><i class="bi bi-pencil"></i></a> ' . ((int)$u['id'] !== $uid ? post_button(url('platform/admin', ['a' => 'user', 'tab' => 'users']), e($u['status'] === 'active' ? t('Suspend') : t('Reactivate')), 'btn-sm btn-light', t('Are you sure?'), ['id' => $u['id'], 'op' => 'toggle']) : '') . '</td></tr>';
    }
    echo '</tbody></table></div></div>';
}

if ($tab === 'schools') {
    $rows = all("SELECT s.*, (SELECT COUNT(*) FROM students st WHERE st.school_id=s.id AND st.status='active') n, (SELECT COUNT(*) FROM users u WHERE u.school_id=s.id) users FROM schools s WHERE s.code NOT LIKE 'SBX%' ORDER BY s.name");
    $plans = pairs("SELECT code, name FROM plans WHERE kind='school' ORDER BY sort");
    echo '<div class="row g-3"><div class="col-lg-8"><div class="card shadow-sm"><div class="table-responsive"><table class="table table-sm align-middle mb-0"><thead><tr><th>' . e(t('School')) . '</th><th>' . e(t('Students')) . '</th><th>' . e(t('Est. annual')) . '</th><th>' . e(t('Plan & status')) . '</th></tr></thead><tbody>';
    foreach ($rows as $s) {
        $p = plan($s['plan_code']);
        $annual = school_annual_fee($s['plan_code'], (int)$s['n']);
        echo '<tr><td><a class="fw-semibold" href="' . e(url('platform/admin', ['tab' => 'school', 'id' => $s['id']])) . '">' . e($s['name']) . '</a><div class="x-small text-muted">' . e($s['code']) . ' · ' . e($s['city']) . ' · ' . (int)$s['users'] . ' ' . e(t('accounts')) . '</div></td><td>' . (int)$s['n'] . '</td><td>' . ($annual ? money($annual, 'XAF') : '—') . '</td><td><form method="post" action="' . e(url('platform/admin', ['a' => 'school_update', 'tab' => 'schools'])) . '" class="d-flex gap-1">' . csrf_field() . '<input type="hidden" name="id" value="' . (int)$s['id'] . '"><select class="form-select form-select-sm" name="plan">' . sel($plans, $s['plan_code'], false) . '</select><select class="form-select form-select-sm" name="status">' . sel(['active' => t('Active'), 'trial' => t('Trial'), 'suspended' => t('Suspended')], $s['status'], false) . '</select><button class="btn btn-sm btn-light"><i class="bi bi-check"></i></button></form></td></tr>';
    }
    echo '</tbody></table></div></div></div><div class="col-lg-4"><form method="post" action="' . e(url('platform/admin', ['a' => 'school_create', 'tab' => 'schools'])) . '" class="card shadow-sm"><div class="card-body">' . csrf_field() . '<h2 class="h6">' . e(t('Onboard a new school (tenant)')) . '</h2><input class="form-control form-control-sm mb-2" name="name" placeholder="' . e(t('School name')) . '" required><div class="d-flex gap-2 mb-2"><input class="form-control form-control-sm" name="code" placeholder="' . e(t('Code, e.g. LBY')) . '" required><input class="form-control form-control-sm" name="city" placeholder="' . e(t('City')) . '"></div><div class="d-flex gap-2 mb-2"><select class="form-select form-select-sm" name="plan">' . sel($plans, 'essential', false) . '</select><select class="form-select form-select-sm" name="language"><option value="en">EN</option><option value="fr">FR</option></select><select class="form-select form-select-sm" name="subsystem">' . sel(['anglophone' => t('Anglophone'), 'francophone' => t('Francophone'), 'bilingual' => t('Bilingual')], 'anglophone', false) . '</select></div><input class="form-control form-control-sm mb-2" name="admin_name" placeholder="' . e(t('Administrator name')) . '"><input class="form-control form-control-sm mb-2" type="email" name="admin_email" placeholder="' . e(t('Administrator email')) . '" required><button class="btn btn-sm btn-primary w-100">' . e(t('Create school')) . '</button><div class="x-small text-muted mt-2">' . e(t('Each school is an isolated tenant. A grading preset is added; the administrator completes setup.')) . '</div></div></form>';
    $pool = demo_pool_stats();
    echo '<form method="post" action="' . e(url('platform/admin', ['a' => 'demo_reset', 'tab' => 'schools'])) . '" class="card shadow-sm mt-3"><div class="card-body">' . csrf_field() . '<h2 class="h6"><i class="bi bi-play-circle text-primary"></i> ' . e(t('Public demo sandboxes')) . '</h2><p class="small text-muted mb-2">' . e(t('Each visitor of “Try the demo” gets a private sandbox school from a pool that refills itself in the background. Idle sandboxes are removed after :i hours.', ['i' => (int) config('demo.idle_hours', 3)])) . '</p><div class="d-flex gap-2 mb-2"><span class="chip">' . e(t('Ready')) . ': ' . (int)$pool['ready'] . '</span><span class="chip">' . e(t('In use')) . ': ' . (int)$pool['claimed'] . '</span></div><button class="btn btn-sm btn-outline-primary w-100" onclick="return confirm(\x27' . e(t('Rebuild the ready sandboxes now? Sandboxes in use are not touched.')) . '\x27)"><i class="bi bi-arrow-repeat"></i> ' . e(t('Rebuild demo pool')) . '</button></div></form></div></div>';
}

if ($tab === 'plans') {
    foreach (all('SELECT * FROM plans ORDER BY kind, sort') as $p) {
        echo '<form method="post" action="' . e(url('platform/admin', ['a' => 'plan', 'tab' => 'plans'])) . '" class="card shadow-sm mb-2"><div class="card-body row g-2 align-items-end">' . csrf_field() . '<input type="hidden" name="id" value="' . (int)$p['id'] . '"><div class="col-md-2"><strong>' . e($p['name']) . '</strong><div class="x-small text-muted">' . e($p['kind']) . ' · ' . e($p['code']) . '</div></div>';
        foreach (['price' => 'XAF/month', 'price_year' => 'XAF/yr', 'min_annual' => 'Min annual', 'ai_credits' => 'AI credits'] as $k => $l) echo '<div class="col-md-1"><label class="x-small">' . e(t($l)) . '</label><input class="form-control form-control-sm" type="number" name="' . $k . '" value="' . (int)$p[$k] . '"></div>';
        echo '<div class="col-md-5"><label class="x-small">' . e(t('Feature flags')) . '</label><input class="form-control form-control-sm" name="features" value="' . e($p['features']) . '"></div><div class="col-md-1"><button class="btn btn-sm btn-primary w-100">' . e(t('Save')) . '</button></div></div></form>';
    }
}

if ($tab === 'ai') {
    $usage = all('SELECT feature, status, COUNT(*) n, SUM(credits) credits, SUM(tokens_in+tokens_out) tokens, ROUND(SUM(cost_usd),4) cost FROM ai_usage_records WHERE created_at > NOW() - INTERVAL 30 DAY GROUP BY feature, status ORDER BY n DESC');
    $prompts = all('SELECT * FROM ai_prompts ORDER BY prompt_key, version DESC');
    $fb = all('SELECT f.*, COALESCE(pu.name, u.name) who FROM ai_feedback f LEFT JOIN platform_users pu ON pu.id=f.user_id AND f.user_kind="platform" LEFT JOIN users u ON u.id=f.user_id AND f.user_kind="sms" ORDER BY f.created_at DESC LIMIT 20');
    echo '<div class="alert alert-light border small">' . e(t('Provider')) . ': <strong>' . e(config('ai.provider')) . '</strong> · ' . e(t('Every call is metered; prompts are versioned; outputs carry their prompt version; workflows continue manually if the provider fails.')) . '</div>';
    echo '<div class="card shadow-sm mb-3"><div class="card-body"><h2 class="h6">' . e(t('Usage — last 30 days')) . '</h2><table class="table table-sm"><thead><tr><th>' . e(t('Feature')) . '</th><th>' . e(t('Status')) . '</th><th>' . e(t('Calls')) . '</th><th>' . e(t('Credits')) . '</th><th>' . e(t('Tokens')) . '</th><th>USD</th></tr></thead><tbody>';
    foreach ($usage as $u) echo '<tr><td>' . e($u['feature']) . '</td><td>' . e($u['status']) . '</td><td>' . (int)$u['n'] . '</td><td>' . (int)$u['credits'] . '</td><td>' . (int)$u['tokens'] . '</td><td>' . e($u['cost']) . '</td></tr>';
    echo '</tbody></table></div></div><div class="card shadow-sm mb-3"><div class="card-body"><h2 class="h6">' . e(t('Prompt registry')) . '</h2>';
    foreach ($prompts as $p) echo '<details class="border-bottom py-1"><summary class="small"><code>' . e($p['prompt_key']) . '</code> v' . (int)$p['version'] . ' ' . ($p['active'] ? badge('active') : post_button(url('platform/admin', ['a' => 'prompt_activate', 'tab' => 'ai']), e(t('Roll back to this version')), 'btn-link btn-sm p-0', '', ['id' => $p['id']])) . '</summary><pre class="small bg-light p-2 mb-0" style="white-space:pre-wrap">' . e($p['template']) . '</pre></details>';
    echo '<form method="post" action="' . e(url('platform/admin', ['a' => 'prompt', 'tab' => 'ai'])) . '" class="mt-3">' . csrf_field() . '<div class="d-flex gap-2 mb-2"><select class="form-select form-select-sm w-auto" name="prompt_key">' . sel(array_combine(array_unique(array_column($prompts, 'prompt_key')), array_unique(array_column($prompts, 'prompt_key'))), '', false) . '</select><span class="small text-muted align-self-center">' . e(t('New version (becomes active)')) . '</span></div><textarea class="form-control form-control-sm mb-2" name="template" rows="4" required></textarea><button class="btn btn-sm btn-primary">' . e(t('Publish version')) . '</button></form></div></div>';
    echo '<div class="card shadow-sm"><div class="card-body"><h2 class="h6">' . e(t('Reports of inaccurate AI output')) . '</h2>';
    foreach ($fb as $f) echo '<div class="small border-bottom py-1"><strong>' . e($f['feature']) . '</strong> · ' . e($f['who']) . ' · ' . e(fdate($f['created_at'])) . '<div>' . e($f['note']) . '</div></div>';
    if (!$fb) echo '<span class="small text-muted">—</span>';
    echo '</div></div>';
}

if ($tab === 'integration') {
    native_idp_sync();
    $stats = pairs("SELECT event, COUNT(*) FROM integration_events WHERE created_at > NOW() - INTERVAL 30 DAY GROUP BY event");
    $launch = (int)($stats['launch'] ?? 0);
    $denied = (int)($stats['launch_denied'] ?? 0) + (int)($stats['handoff_failed'] ?? 0);
    echo '<div class="row g-3 mb-3">' . stat_tile(t('Active links'), (int)val("SELECT COUNT(*) FROM teacher_school_links WHERE status='active'"), 'link') . stat_tile(t('Launches (30 d)'), $launch, 'box-arrow-in-right', 'success') . stat_tile(t('SSO success rate'), $launch + $denied ? round($launch * 100 / ($launch + $denied), 1) . '%' : '—', 'speedometer', 'info', t('KPI target ≥ 99%')) . stat_tile(t('Revocations (30 d)'), (int)($stats['revoked'] ?? 0) + (int)($stats['suspended'] ?? 0), 'x-octagon', 'danger') . '</div>';
    $idps = all('SELECT i.*, (SELECT COUNT(*) FROM teacher_school_links l WHERE l.idp_id=i.id AND l.status="active") links FROM school_identity_providers i ORDER BY i.name');
    echo '<div class="card shadow-sm mb-3"><div class="card-body"><h2 class="h6">' . e(t('Identity providers (participating schools)')) . '</h2><table class="table table-sm small"><thead><tr><th>' . e(t('School')) . '</th><th>' . e(t('Issuer')) . '</th><th>' . e(t('Links')) . '</th><th>' . e(t('Status')) . '</th></tr></thead><tbody>';
    foreach ($idps as $i) echo '<tr><td>' . e($i['name']) . '</td><td><code>' . e($i['issuer']) . '</code></td><td>' . (int)$i['links'] . '</td><td>' . badge($i['status']) . '</td></tr>';
    echo '</tbody></table></div></div><div class="card shadow-sm"><div class="card-body"><h2 class="h6">' . e(t('Recent integration events')) . '</h2>';
    foreach (all('SELECT e.*, u.name FROM integration_events e LEFT JOIN platform_users u ON u.id=e.platform_user_id ORDER BY e.id DESC LIMIT 30') as $ev) echo '<div class="small border-bottom py-1">' . e(fdate($ev['created_at'], true)) . ' · <code>' . e($ev['event']) . '</code> · ' . e($ev['name']) . ' · ' . e($ev['detail']) . '</div>';
    echo '</div></div>';
}
if ($tab === 'analytics') {
    // Cross-school analytics (every tenant). Demo sandboxes are excluded.
    $rows = all("SELECT s.*,
        (SELECT COUNT(*) FROM students st WHERE st.school_id=s.id AND st.status='active') students,
        (SELECT COUNT(DISTINCT u.id) FROM users u JOIN user_roles r ON r.user_id=u.id AND r.role IN ('admin','owner','finance','teacher') WHERE u.school_id=s.id) staff,
        (SELECT COUNT(*) FROM classes c WHERE c.school_id=s.id) classes,
        (SELECT ROUND(AVG(ar.status IN ('present','late'))*100) FROM attendance_records ar JOIN attendance_sessions se ON se.id=ar.session_id WHERE se.school_id=s.id AND se.date >= CURDATE() - INTERVAL 30 DAY) att,
        (SELECT ROUND(AVG(rc.average),2) FROM report_cards rc WHERE rc.school_id=s.id) avg_mark,
        (SELECT COALESCE(SUM(i.total),0) FROM invoices i WHERE i.school_id=s.id AND i.status<>'void') invoiced,
        (SELECT COALESCE(SUM(i.paid),0) FROM invoices i WHERE i.school_id=s.id AND i.status<>'void') collected,
        (SELECT MAX(a.created_at) FROM audit_logs a WHERE a.school_id=s.id) last_activity
        FROM schools s WHERE s.code NOT LIKE 'SBX%' AND s.code<>'SANDBOX' ORDER BY students DESC, s.name");
    $tot = fn(string $k) => array_sum(array_column($rows, $k));
    $fees = array_sum(array_map(fn($r) => school_annual_fee($r['plan_code'], (int)$r['students']), $rows));
    echo '<div class="row g-3 mb-3">' . stat_tile(t('Schools'), count($rows), 'building') . stat_tile(t('Students'), number_format($tot('students'), 0, ',', ' '), 'people', 'info') . stat_tile(t('Staff accounts'), $tot('staff'), 'person-badge', 'success') . stat_tile(t('Est. yearly subscriptions'), money($fees, 'XAF'), 'cash-coin', 'warning') . '</div>';
    $top = array_slice($rows, 0, 15);
    echo '<div class="row g-3 mb-3"><div class="col-lg-7"><div class="card shadow-sm h-100"><div class="card-body"><h2 class="h6">' . e(t('Students per school')) . '</h2><div style="height:260px"><canvas data-chart="' . e(json_encode(['type' => 'bar', 'labels' => array_column($top, 'code'), 'datasets' => [['label' => t('Students'), 'data' => array_map('intval', array_column($top, 'students'))]]])) . '"></canvas></div></div></div></div>';
    $byPlan = [];
    foreach ($rows as $r) { $pn = plan($r['plan_code'])['name'] ?? $r['plan_code']; $byPlan[$pn] = ($byPlan[$pn] ?? 0) + 1; }
    echo '<div class="col-lg-5"><div class="card shadow-sm h-100"><div class="card-body"><h2 class="h6">' . e(t('Schools by plan')) . '</h2><div style="height:260px"><canvas data-chart="' . e(json_encode(['type' => 'doughnut', 'labels' => array_keys($byPlan), 'datasets' => [['data' => array_values($byPlan)]]])) . '"></canvas></div></div></div></div></div>';
    $weeks = [];
    for ($w = 11; $w >= 0; $w--) $weeks[date('o-W', strtotime("-$w week"))] = 0;
    $signups = $weeks;
    foreach (all("SELECT DATE_FORMAT(created_at, '%x-%v') wk, COUNT(*) n FROM platform_users WHERE created_at >= CURDATE() - INTERVAL 12 WEEK GROUP BY wk") as $r) if (isset($signups[$r['wk']])) $signups[$r['wk']] = (int)$r['n'];
    $postsW = $weeks;
    foreach (all("SELECT DATE_FORMAT(created_at, '%x-%v') wk, COUNT(*) n FROM posts WHERE created_at >= CURDATE() - INTERVAL 12 WEEK GROUP BY wk") as $r) if (isset($postsW[$r['wk']])) $postsW[$r['wk']] = (int)$r['n'];
    echo '<div class="card shadow-sm mb-3"><div class="card-body"><h2 class="h6">' . e(t('CREDORA Connect activity — last 12 weeks')) . '</h2><div style="height:230px"><canvas data-chart="' . e(json_encode(['type' => 'line', 'labels' => array_map(fn($k) => 'W' . substr($k, 5), array_keys($weeks)), 'datasets' => [['label' => t('New accounts'), 'data' => array_values($signups)], ['label' => t('Posts'), 'data' => array_values($postsW)]]])) . '"></canvas></div></div></div>';
    echo '<div class="card shadow-sm"><div class="table-responsive"><table class="table table-sm align-middle mb-0"><thead><tr><th>' . e(t('School')) . '</th><th>' . e(t('Plan')) . '</th><th>' . e(t('Students')) . '</th><th>' . e(t('Staff')) . '</th><th>' . e(t('Attendance 30 d')) . '</th><th>' . e(t('Avg mark')) . '</th><th>' . e(t('Fees collected')) . '</th><th>' . e(t('Last activity')) . '</th><th></th></tr></thead><tbody>';
    foreach ($rows as $r) {
        $rate = (int)$r['invoiced'] ? round($r['collected'] / $r['invoiced'] * 100) : null;
        echo '<tr><td><strong>' . e($r['name']) . '</strong><div class="x-small text-muted">' . e($r['code']) . ' · ' . e($r['city']) . ' · ' . badge($r['status']) . '</div></td><td>' . e(plan($r['plan_code'])['name'] ?? $r['plan_code']) . '</td><td>' . (int)$r['students'] . '</td><td>' . (int)$r['staff'] . '</td><td>' . ($r['att'] !== null ? (int)$r['att'] . '%' : '—') . '</td><td>' . e($r['avg_mark'] ?? '—') . '</td><td>' . money($r['collected'], 'XAF') . ($rate !== null ? '<div class="x-small text-muted">' . $rate . '% ' . e(t('of invoiced')) . '</div>' : '') . '</td><td class="small">' . ($r['last_activity'] ? e(ago($r['last_activity'])) : '—') . '</td><td><a class="btn btn-sm btn-light" href="' . e(url('platform/admin', ['tab' => 'school', 'id' => $r['id']])) . '">' . e(t('Open')) . '</a></td></tr>';
    }
    echo '</tbody></table></div></div>';
}

if ($tab === 'school') {
    $sc = one('SELECT * FROM schools WHERE id=?', [int_in('id')]) ?: abort(404);
    $c = fn(string $sql) => (int) val($sql, [$sc['id']]);
    echo '<div class="d-flex flex-wrap align-items-center gap-2 mb-3"><a class="btn btn-sm btn-light" href="' . e(url('platform/admin', ['tab' => 'analytics'])) . '"><i class="bi bi-arrow-left"></i></a><h2 class="h5 mb-0">' . e($sc['name']) . '</h2><span class="chip">' . e($sc['code']) . '</span>' . badge($sc['status']) . '<span class="chip">' . e(plan($sc['plan_code'])['name'] ?? $sc['plan_code']) . '</span></div>';
    echo '<div class="row g-3 mb-3">' . stat_tile(t('Students'), $c("SELECT COUNT(*) FROM students WHERE school_id=? AND status='active'"), 'people') . stat_tile(t('Classes'), $c('SELECT COUNT(*) FROM classes WHERE school_id=?'), 'diagram-3', 'info') . stat_tile(t('Report cards'), $c('SELECT COUNT(*) FROM report_cards WHERE school_id=?'), 'award', 'success') . stat_tile(t('Fees collected'), money($c("SELECT COALESCE(SUM(paid),0) FROM invoices WHERE school_id=? AND status<>'void'"), 'XAF'), 'cash-coin', 'warning') . '</div>';
    $roles = pairs('SELECT r.role, COUNT(*) FROM user_roles r JOIN users u ON u.id=r.user_id WHERE u.school_id=? GROUP BY r.role', [$sc['id']]);
    echo '<div class="row g-3"><div class="col-lg-7"><div class="card shadow-sm"><div class="card-body"><h2 class="h6">' . e(t('Recent activity')) . '</h2><table class="table table-sm small mb-0"><tbody>';
    foreach (all('SELECT * FROM audit_logs WHERE school_id=? ORDER BY id DESC LIMIT 15', [$sc['id']]) as $l) echo '<tr><td class="text-muted">' . e(ago($l['created_at'])) . '</td><td>' . e($l['action']) . '</td><td>' . badge($l['outcome'] === 'success' ? 'ok' : 'failed') . '</td></tr>';
    echo '</tbody></table></div></div></div><div class="col-lg-5"><div class="card shadow-sm mb-3"><div class="card-body"><h2 class="h6">' . e(t('Accounts by role')) . '</h2>';
    foreach ($roles as $r => $n) echo '<span class="chip">' . e(role_label($r)) . ': ' . (int)$n . '</span>';
    echo '<div class="small text-muted mt-2">' . e(t('Created')) . ' ' . e(fdate($sc['created_at'])) . ' · ' . e(t('Est. yearly fee')) . ': ' . money(school_annual_fee($sc['plan_code'], $c("SELECT COUNT(*) FROM students WHERE school_id=? AND status='active'")), 'XAF') . '</div></div></div>';
    echo '<form method="post" action="' . e(url('platform/admin', ['a' => 'support_enter', 'tab' => 'school', 'id' => $sc['id']])) . '" class="card shadow-sm"><div class="card-body">' . csrf_field() . '<input type="hidden" name="school" value="' . (int)$sc['id'] . '"><h2 class="h6"><i class="bi bi-life-preserver text-primary"></i> ' . e(t('Support access')) . '</h2><p class="small text-muted">' . e(t('Open this school as its administrator to help them. The session is recorded in the school’s audit log and a banner is shown while it lasts.')) . '</p><input class="form-control form-control-sm mb-2" name="reason" required minlength="5" placeholder="' . e(t('Reason (e.g. ticket #123 — fix report card setup)')) . '"><button class="btn btn-sm btn-primary w-100"><i class="bi bi-box-arrow-in-right"></i> ' . e(t('Open as administrator')) . '</button></div></form></div></div>';
}

if ($tab === 'content') {
    $q = trim((string) get('q', ''));
    $st = in_array(get('status'), ['active', 'hidden', 'deleted'], true) ? get('status') : '';
    $args = [];
    $w = '1=1';
    if ($q !== '') { $w .= ' AND (p.body LIKE ? OR u.name LIKE ?)'; $args[] = "%$q%"; $args[] = "%$q%"; }
    if ($st) { $w .= ' AND p.status=?'; $args[] = $st; }
    $posts = all("SELECT p.*, u.name author, u.type utype, (SELECT COUNT(*) FROM comments c WHERE c.post_id=p.id) nc, (SELECT COUNT(*) FROM reactions r WHERE r.post_id=p.id) nr FROM posts p JOIN platform_users u ON u.id=p.user_id WHERE $w ORDER BY p.created_at DESC LIMIT 60", $args);
    $c = fn($sql) => (int) val($sql);
    echo '<div class="row g-3 mb-3">' . stat_tile(t('Posts (7 days)'), $c('SELECT COUNT(*) FROM posts WHERE created_at > NOW() - INTERVAL 7 DAY'), 'chat-square-text') . stat_tile(t('Hidden posts'), $c("SELECT COUNT(*) FROM posts WHERE status='hidden'"), 'eye-slash', 'warning') . stat_tile(t('Open reports'), $c("SELECT COUNT(*) FROM content_reports WHERE status='open'"), 'flag', 'danger') . stat_tile(t('Published jobs'), $c("SELECT COUNT(*) FROM jobs WHERE status='published'"), 'briefcase', 'info') . '</div>';
    echo '<form class="d-flex gap-2 mb-3" action="index.php"><input type="hidden" name="r" value="platform/admin"><input type="hidden" name="tab" value="content"><input class="form-control form-control-sm" name="q" value="' . e($q) . '" placeholder="' . e(t('Search posts or authors')) . '"><select class="form-select form-select-sm w-auto" name="status">' . sel(['active' => t('Active'), 'hidden' => t('Hidden'), 'deleted' => t('Deleted')], $st, true, t('All statuses')) . '</select><button class="btn btn-sm btn-primary">' . e(t('Filter')) . '</button></form>';
    echo '<div class="card shadow-sm mb-3"><div class="list-group list-group-flush">';
    foreach ($posts as $p) {
        $btn = fn(string $op, string $label, string $cls) => '<form method="post" action="' . e(url('platform/admin', ['a' => 'post_status', 'tab' => 'content'])) . '" class="d-inline">' . csrf_field() . '<input type="hidden" name="id" value="' . (int)$p['id'] . '"><input type="hidden" name="op" value="' . $op . '"><button class="btn btn-sm ' . $cls . '"' . ($op === 'delete' ? ' onclick="return confirm(\'' . e(t('Delete this post?')) . '\')"' : '') . '>' . e($label) . '</button></form>';
        echo '<div class="list-group-item"><div class="d-flex flex-wrap justify-content-between gap-2"><div><strong>' . e($p['author']) . '</strong> <span class="x-small text-muted">' . e(t(ucfirst($p['utype']))) . ' · ' . e(ago($p['created_at'])) . ' · ' . (int)$p['nr'] . ' ' . e(t('reactions')) . ' · ' . (int)$p['nc'] . ' ' . e(t('comments')) . '</span> ' . badge($p['status'] === 'active' ? 'active' : ($p['status'] === 'hidden' ? 'paused' : 'archived')) . '</div><div class="d-flex gap-1">'
            . ($p['status'] === 'active' ? $btn('hide', t('Hide'), 'btn-outline-warning') : $btn('restore', t('Restore'), 'btn-outline-success')) . ($p['status'] !== 'deleted' ? $btn('delete', t('Delete'), 'btn-outline-danger') : '') . '</div></div><div class="small mt-1">' . e(mb_strimwidth((string)$p['body'], 0, 260, '…')) . '</div></div>';
    }
    if (!$posts) echo '<div class="list-group-item">' . empty_state(t('No posts match.')) . '</div>';
    echo '</div></div><div class="card shadow-sm"><div class="card-body"><h2 class="h6">' . e(t('Job postings')) . '</h2><table class="table table-sm align-middle mb-0"><tbody>';
    foreach (all('SELECT j.*, ip.name page FROM jobs j JOIN institution_pages ip ON ip.id=j.page_id ORDER BY j.created_at DESC LIMIT 30') as $j) echo '<tr><td><strong>' . e($j['title']) . '</strong><div class="x-small text-muted">' . e($j['page']) . ' · ' . e($j['city']) . '</div></td><td>' . badge($j['status']) . '</td><td class="text-end">' . post_button(url('platform/admin', ['a' => 'job_status', 'tab' => 'content']), e($j['status'] === 'published' ? t('Close') : t('Re-publish')), 'btn-sm btn-light', '', ['id' => $j['id'], 'op' => $j['status'] === 'published' ? 'close' : 'open']) . '</td></tr>';
    echo '</tbody></table></div></div>';
}
if ($tab === 'school') {
    $sc = one('SELECT * FROM schools WHERE id=?', [int_in('id')]) ?: abort(404);
    $plans = pairs("SELECT code, name FROM plans WHERE kind='school' ORDER BY sort");
    $groupsList = pairs('SELECT id, name FROM school_groups ORDER BY name');
    $in = fn(string $n, string $l, $v, string $type = 'text', string $col = 'col-md-4') => '<div class="' . $col . '"><label class="form-label small">' . e($l) . '</label><input class="form-control form-control-sm" type="' . $type . '" name="' . $n . '" value="' . e((string)$v) . '"></div>';
    echo '<form method="post" action="' . e(url('platform/admin', ['a' => 'school_save', 'tab' => 'school', 'id' => $sc['id']])) . '" class="card shadow-sm mt-3"><div class="card-body row g-2">' . csrf_field() . '<input type="hidden" name="id" value="' . (int)$sc['id'] . '">'
        . '<div class="col-12"><h2 class="h6"><i class="bi bi-pencil-square text-primary"></i> ' . e(t('Edit school')) . '</h2></div>'
        . $in('name', t('School name'), $sc['name'], 'text', 'col-md-6') . $in('code', t('School code'), $sc['code'], 'text', 'col-md-2') . $in('city', t('City'), $sc['city'], 'text', 'col-md-4')
        . $in('address', t('Address'), $sc['address'], 'text', 'col-md-6') . $in('phone', t('Phone'), $sc['phone'], 'text', 'col-md-3') . $in('email', t('Email'), $sc['email'], 'email', 'col-md-3')
        . $in('motto', t('Motto'), $sc['motto'], 'text', 'col-md-6')
        . '<div class="col-md-3"><label class="form-label small">' . e(t('Plan')) . '</label><select class="form-select form-select-sm" name="plan">' . sel($plans, $sc['plan_code'], false) . '</select></div>'
        . '<div class="col-md-3"><label class="form-label small">' . e(t('Status')) . '</label><select class="form-select form-select-sm" name="status">' . sel(['active' => t('Active'), 'trial' => t('Trial'), 'suspended' => t('Suspended')], $sc['status'], false) . '</select></div>'
        . '<div class="col-md-3"><label class="form-label small">' . e(t('Sub-system')) . '</label><select class="form-select form-select-sm" name="subsystem">' . sel(['anglophone' => t('Anglophone'), 'francophone' => t('Francophone'), 'bilingual' => t('Bilingual')], $sc['subsystem'], false) . '</select></div>'
        . '<div class="col-md-3"><label class="form-label small">' . e(t('Main language')) . '</label><select class="form-select form-select-sm" name="language">' . sel(['en' => 'English', 'fr' => 'Français'], $sc['language'], false) . '</select></div>'
        . '<div class="col-md-3"><label class="form-label small">' . e(t('Multi-campus group')) . '</label><select class="form-select form-select-sm" name="group_id">' . sel($groupsList, $sc['group_id'], true, t('None')) . '</select></div>'
        . $in('campus_name', t('Campus name'), $sc['campus_name'], 'text', 'col-md-3')
        . '<div class="col-md-6"><label class="form-label small">' . e(t('New password for the school administrator (optional)')) . '</label><input class="form-control form-control-sm" type="password" name="admin_password" autocomplete="new-password" placeholder="' . e(t('Leave empty to keep the current password')) . '"></div>'
        . '<div class="col-md-6 d-flex align-items-end"><div class="form-check"><input class="form-check-input" type="checkbox" name="sso_enabled" value="1" id="sso"' . ($sc['sso_enabled'] ? ' checked' : '') . '><label class="form-check-label small" for="sso">' . e(t('Allow teachers to link CREDORA Connect via My School')) . '</label></div></div>'
        . '<div class="col-12"><button class="btn btn-primary btn-sm"><i class="bi bi-check-lg"></i> ' . e(t('Save school')) . '</button></div></div></form>';
}

if ($tab === 'user') {
    $u = one('SELECT * FROM platform_users WHERE id=?', [int_in('id')]) ?: abort(404);
    $tp = one('SELECT * FROM teacher_profiles WHERE user_id=?', [$u['id']]) ?: [];
    $plans = pairs("SELECT code, name FROM plans WHERE kind='teacher' ORDER BY sort") + ['recruiter_pack' => 'Recruiter pack', 'hiring_partner' => 'Hiring partner'];
    $c = fn(string $sql) => (int) val($sql, [$u['id']]);
    echo '<div class="d-flex flex-wrap align-items-center gap-2 mb-3"><a class="btn btn-sm btn-light" href="' . e(url('platform/admin', ['tab' => 'users'])) . '"><i class="bi bi-arrow-left"></i></a><h2 class="h5 mb-0">' . e($u['name']) . '</h2>' . badge($u['status']) . '<span class="chip">' . e(t(ucfirst($u['type']))) . '</span><a class="btn btn-sm btn-light ms-auto" target="_blank" href="' . e(url('connect/profile', ['id' => $u['id']])) . '"><i class="bi bi-box-arrow-up-right"></i> ' . e(t('View profile')) . '</a></div>';
    echo '<div class="row g-3 mb-3">' . stat_tile(t('Posts'), $c("SELECT COUNT(*) FROM posts WHERE user_id=?"), 'chat-square-text') . stat_tile(t('Connections'), (int) val("SELECT COUNT(*) FROM connection_requests WHERE (from_id=? OR to_id=?) AND status='accepted'", [$u['id'], $u['id']]), 'people', 'info') . stat_tile(t('Applications'), $c('SELECT COUNT(*) FROM applications WHERE user_id=?'), 'send', 'success') . stat_tile(t('Reports against'), (int) val("SELECT COUNT(*) FROM content_reports WHERE target_type='user' AND target_id=?", [$u['id']]), 'flag', 'danger') . '</div>';
    echo '<form method="post" action="' . e(url('platform/admin', ['a' => 'user_save', 'tab' => 'user', 'id' => $u['id']])) . '" class="card shadow-sm"><div class="card-body row g-3">' . csrf_field() . '<input type="hidden" name="id" value="' . (int)$u['id'] . '">'
        . '<div class="col-md-6"><label class="form-label">' . e(t('Name')) . '</label><input class="form-control" name="name" value="' . e($u['name']) . '" required></div>'
        . '<div class="col-md-6"><label class="form-label">' . e(t('Email')) . '</label><input class="form-control" type="email" name="email" value="' . e($u['email']) . '" required></div>'
        . '<div class="col-md-4"><label class="form-label">' . e(t('Phone')) . '</label><input class="form-control" name="phone" value="' . e($u['phone']) . '"></div>'
        . '<div class="col-md-4"><label class="form-label">' . e(t('Status')) . '</label><select class="form-select" name="status"' . ((int)$u['id'] === $uid ? ' disabled' : '') . '>' . sel(['active' => t('Active'), 'suspended' => t('Suspended')], $u['status'], false) . '</select></div>'
        . '<div class="col-md-4 d-flex align-items-end"><div class="form-check"><input class="form-check-input" type="checkbox" name="email_verified" value="1" id="ev"' . ($u['email_verified'] ? ' checked' : '') . '><label class="form-check-label" for="ev">' . e(t('E-mail verified')) . '</label></div></div>'
        . '<div class="col-md-6"><label class="form-label">' . e(t('Plan')) . '</label><select class="form-select" name="plan">' . sel($plans, $u['plan_code'], false) . '</select></div>'
        . '<div class="col-md-6"><label class="form-label">' . e(t('Plan expires')) . '</label><input class="form-control" type="date" name="plan_expires" value="' . e($u['plan_expires']) . '"></div>'
        . ($u['type'] === 'teacher' ? '<div class="col-12"><hr class="my-1"><h3 class="h6">' . e(t('Public profile')) . '</h3></div><div class="col-md-6"><label class="form-label">' . e(t('Headline')) . '</label><input class="form-control" name="profile[headline]" value="' . e($tp['headline'] ?? '') . '"></div><div class="col-md-3"><label class="form-label">' . e(t('City')) . '</label><input class="form-control" name="profile[city]" value="' . e($tp['city'] ?? '') . '"></div><div class="col-md-3"><label class="form-label">' . e(t('Subjects')) . '</label><input class="form-control" name="profile[subjects]" value="' . e($tp['subjects'] ?? '') . '"></div><div class="col-12"><label class="form-label">' . e(t('Bio')) . '</label><textarea class="form-control" name="profile[bio]" rows="3">' . e($tp['bio'] ?? '') . '</textarea></div>' : '')
        . '<div class="col-12"><button class="btn btn-primary"><i class="bi bi-check-lg"></i> ' . e(t('Save account')) . '</button></div></div></form>';
}

if ($tab === 'profiles') {
    $f = ['subject' => trim((string) get('subject', '')), 'city' => trim((string) get('city', '')), 'open' => (bool) get('open')];
    $rows = platform_profile_scores($f, 50);
    echo '<form class="row g-2 mb-3" action="index.php"><input type="hidden" name="r" value="platform/admin"><input type="hidden" name="tab" value="profiles"><div class="col-md-3"><input class="form-control form-control-sm" name="subject" value="' . e($f['subject']) . '" placeholder="' . e(t('Subject, e.g. Physics')) . '"></div><div class="col-md-3"><input class="form-control form-control-sm" name="city" value="' . e($f['city']) . '" placeholder="' . e(t('City')) . '"></div><div class="col-md-3 d-flex align-items-center"><label class="small"><input type="checkbox" name="open" value="1"' . ($f['open'] ? ' checked' : '') . '> ' . e(t('Open to work only')) . '</label></div><div class="col-md-3 d-flex gap-2"><button class="btn btn-sm btn-primary">' . e(t('Filter')) . '</button><a class="btn btn-sm btn-light" target="_blank" href="' . e(url('platform/admin', ['tab' => 'pdf', 'doc' => 'profiles'] + array_filter($f))) . '"><i class="bi bi-file-earmark-pdf"></i> PDF</a></div></form>';
    echo '<div class="alert alert-light border small"><i class="bi bi-info-circle"></i> ' . e(t('Score out of 100: profile completeness 35 · verified experience 18 · network 14 · followers 8 · engagement on posts (90 days) 15 · activity 10.')) . '</div>';
    echo '<div class="card shadow-sm"><div class="table-responsive"><table class="table align-middle mb-0"><thead><tr><th>#</th><th>' . e(t('Score')) . '</th><th>' . e(t('Educator')) . '</th><th>' . e(t('Subjects')) . '</th><th>' . e(t('Profile')) . '</th><th>' . e(t('Verified')) . '</th><th>' . e(t('Network')) . '</th><th>' . e(t('Engagement')) . '</th><th></th></tr></thead><tbody>';
    foreach ($rows as $i => $r) {
        echo '<tr><td class="fw-bold">' . ($i + 1) . '</td><td><span class="pf-score" style="--p:' . (int)$r['score'] . '" data-v="' . (int)$r['score'] . '"></span></td><td><strong>' . e($r['name']) . '</strong>' . ($r['open_to_work'] ? ' <span class="badge text-bg-success">' . e(t('Open to work')) . '</span>' : '') . '<div class="x-small text-muted">' . e($r['headline']) . ($r['city'] ? ' · ' . e($r['city']) : '') . '</div></td><td class="small">' . e($r['subjects']) . '</td><td>' . (int)$r['complete'] . '%</td><td>' . (int)$r['verified'] . '</td><td>' . (int)$r['connections'] . ' · ' . (int)$r['followers'] . ' ' . e(t('followers')) . '</td><td>' . (int)$r['engagement'] . ' · ' . (int)$r['posts'] . ' ' . e(t('posts')) . '</td><td class="text-nowrap"><a class="btn btn-sm btn-light" target="_blank" href="' . e(url('connect/profile', ['id' => $r['id']])) . '">' . e(t('Profile')) . '</a> <a class="btn btn-sm btn-light" href="' . e(url('platform/admin', ['tab' => 'user', 'id' => $r['id']])) . '"><i class="bi bi-pencil"></i></a></td></tr>';
    }
    if (!$rows) echo '<tr><td colspan="9">' . empty_state(t('No profile matches.')) . '</td></tr>';
    echo '</tbody></table></div></div>';
}

if ($tab === 'jobs') {
    $rows = all('SELECT j.*, ip.name page, (SELECT COUNT(*) FROM applications a WHERE a.job_id=j.id) apps FROM jobs j JOIN institution_pages ip ON ip.id=j.page_id ORDER BY j.created_at DESC LIMIT 200');
    echo '<div class="card shadow-sm"><div class="table-responsive"><table class="table align-middle mb-0"><thead><tr><th>' . e(t('Job')) . '</th><th>' . e(t('Applications')) . '</th><th>' . e(t('Deadline')) . '</th><th>' . e(t('Status & featured')) . '</th></tr></thead><tbody>';
    foreach ($rows as $j) echo '<tr><td><strong>' . e($j['title']) . '</strong><div class="x-small text-muted">' . e($j['page']) . ' · ' . e($j['city']) . ' · ' . e(ago($j['created_at'])) . '</div></td><td>' . (int)$j['apps'] . '</td><td class="small">' . e($j['deadline'] ? fdate($j['deadline']) : '—') . '</td><td><form method="post" action="' . e(url('platform/admin', ['a' => 'job_set', 'tab' => 'jobs'])) . '" class="d-flex gap-2 align-items-center">' . csrf_field() . '<input type="hidden" name="id" value="' . (int)$j['id'] . '"><select class="form-select form-select-sm" name="status">' . sel(['draft' => t('Draft'), 'published' => t('Published'), 'paused' => t('Paused'), 'closed' => t('Closed'), 'archived' => t('Archived')], $j['status'], false) . '</select><label class="small text-nowrap"><input type="checkbox" name="featured" value="1"' . ($j['featured_until'] >= date('Y-m-d') ? ' checked' : '') . '> ' . e(t('Featured')) . '</label><button class="btn btn-sm btn-light"><i class="bi bi-check"></i></button></form></td></tr>';
    echo '</tbody></table></div></div>';
}

if ($tab === 'groups') {
    $groups = all('SELECT g.*, (SELECT COUNT(*) FROM schools s WHERE s.group_id=g.id) n FROM school_groups g ORDER BY g.name');
    echo '<div class="row g-3"><div class="col-lg-7">';
    foreach ($groups as $g) {
        echo '<div class="card shadow-sm mb-3"><div class="card-body"><form method="post" action="' . e(url('platform/admin', ['a' => 'group_rename', 'tab' => 'groups'])) . '" class="d-flex gap-2 mb-2">' . csrf_field() . '<input type="hidden" name="id" value="' . (int)$g['id'] . '"><input class="form-control form-control-sm fw-semibold" name="name" value="' . e($g['name']) . '"><button class="btn btn-sm btn-light">' . e(t('Rename')) . '</button></form><table class="table table-sm mb-0"><tbody>';
        foreach (all('SELECT s.*, (SELECT COUNT(*) FROM students st WHERE st.school_id=s.id AND st.status=\'active\') n, (SELECT u.name FROM users u JOIN user_roles r ON r.user_id=u.id AND r.role=\'admin\' WHERE u.school_id=s.id ORDER BY u.id LIMIT 1) adm FROM schools s WHERE s.group_id=? ORDER BY s.campus_name', [$g['id']]) as $s) echo '<tr><td><a href="' . e(url('platform/admin', ['tab' => 'school', 'id' => $s['id']])) . '">' . e($s['campus_name'] ?: $s['name']) . '</a><div class="x-small text-muted">' . e($s['code']) . '</div></td><td>' . (int)$s['n'] . ' ' . e(t('students')) . '</td><td class="small">' . e(t('Administrator')) . ': ' . e($s['adm'] ?: '—') . '</td></tr>';
        echo '</tbody></table></div></div>';
    }
    if (!$groups) echo '<div class="card shadow-sm"><div class="card-body">' . empty_state(t('No multi-campus group yet.'), 'buildings') . '</div></div>';
    $free = pairs("SELECT id, CONCAT(name, ' (', code, ')') FROM schools WHERE group_id IS NULL AND code NOT LIKE 'SBX%' ORDER BY name");
    echo '</div><div class="col-lg-5"><form method="post" action="' . e(url('platform/admin', ['a' => 'group_create', 'tab' => 'groups'])) . '" class="card shadow-sm"><div class="card-body">' . csrf_field() . '<h2 class="h6"><i class="bi bi-buildings text-primary"></i> ' . e(t('New multi-campus group')) . '</h2><p class="small text-muted">' . e(t('Each campus stays a separate school with its own administration, staff, students and documents. The group lets owners and administrators compare campuses and switch between those where they have an account.')) . '</p><input class="form-control form-control-sm mb-2" name="name" required placeholder="' . e(t('Group name, e.g. Collège Saint Michel')) . '"><label class="form-label small">' . e(t('Campuses (schools)')) . '</label><select class="form-select form-select-sm mb-2" name="schools[]" multiple size="6">' . sel($free, '', false) . '</select><button class="btn btn-sm btn-primary w-100">' . e(t('Create group')) . '</button><div class="x-small text-muted mt-2">' . e(t('To add a new campus, create it as a school (Schools page), then pick the group and campus name on its page.')) . '</div></div></form></div></div>';
}

if ($tab === 'audit') {
    $sch = int_in('school'); $act = trim((string) get('q', ''));
    $w = '1=1'; $args = [];
    if ($sch) { $w .= ' AND a.school_id=?'; $args[] = $sch; }
    if ($act !== '') { $w .= ' AND a.action LIKE ?'; $args[] = "%$act%"; }
    $rows = all("SELECT a.*, s.name sname FROM audit_logs a LEFT JOIN schools s ON s.id=a.school_id WHERE $w ORDER BY a.id DESC LIMIT 200", $args);
    echo '<form class="row g-2 mb-3" action="index.php"><input type="hidden" name="r" value="platform/admin"><input type="hidden" name="tab" value="audit"><div class="col-md-4"><select class="form-select form-select-sm" name="school">' . sel(pairs("SELECT id, name FROM schools WHERE code NOT LIKE 'SBX%' ORDER BY name"), $sch, true, t('All schools and platform')) . '</select></div><div class="col-md-4"><input class="form-control form-control-sm" name="q" value="' . e($act) . '" placeholder="' . e(t('Action, e.g. login, results, platform')) . '"></div><div class="col-md-4 d-flex gap-2"><button class="btn btn-sm btn-primary">' . e(t('Filter')) . '</button><a class="btn btn-sm btn-light" target="_blank" href="' . e(url('platform/admin', ['tab' => 'pdf', 'doc' => 'audit', 'school' => $sch ?: null, 'q' => $act ?: null])) . '"><i class="bi bi-file-earmark-pdf"></i> PDF</a></div></form>';
    echo '<div class="card shadow-sm"><div class="table-responsive"><table class="table table-sm align-middle mb-0"><thead><tr><th>' . e(t('When')) . '</th><th>' . e(t('School')) . '</th><th>' . e(t('Actor')) . '</th><th>' . e(t('Action')) . '</th><th>' . e(t('Target')) . '</th><th>' . e(t('Outcome')) . '</th><th>IP</th></tr></thead><tbody>';
    foreach ($rows as $l) echo '<tr><td class="small text-nowrap">' . e(fdate($l['created_at'], true)) . '</td><td class="small">' . e($l['sname'] ?: t('Platform')) . '</td><td class="small">' . e($l['actor_kind']) . ' #' . (int)$l['actor_id'] . '</td><td><code class="small">' . e($l['action']) . '</code></td><td class="small">' . e($l['target_type']) . ' ' . e($l['target_id']) . '</td><td>' . badge($l['outcome'] === 'success' ? 'ok' : ($l['outcome'] === 'denied' ? 'rejected' : 'failed')) . '</td><td class="x-small text-muted">' . e($l['ip']) . '</td></tr>';
    echo '</tbody></table></div></div>';
}

if ($tab === 'reports') {
    $card = fn(string $ic, string $title, string $desc, string $doc, array $extra = []) => '<div class="col-md-6 col-xl-4"><div class="card shadow-sm h-100"><div class="card-body"><div class="d-flex gap-2 mb-2"><span class="icon-chip" style="width:42px;height:42px;font-size:1.1rem"><i class="bi bi-' . $ic . '"></i></span><div><h2 class="h6 mb-0">' . e($title) . '</h2><div class="small text-muted">' . e($desc) . '</div></div></div><a class="btn btn-sm btn-primary" target="_blank" href="' . e(url('platform/admin', ['tab' => 'pdf', 'doc' => $doc] + $extra)) . '"><i class="bi bi-file-earmark-pdf"></i> ' . e(t('Generate PDF')) . '</a></div></div></div>';
    echo '<div class="row g-3">' . $card('speedometer2', t('Platform summary'), t('Key figures for schools, students, Connect, careers and revenue.'), 'summary')
        . $card('building', t('Schools report'), t('Every school with plan, students, staff, fees collected and status.'), 'schools')
        . $card('people', t('Connect members'), t('All CREDORA Connect accounts with type, plan and status.'), 'users')
        . $card('trophy', t('Best CREDORA profiles'), t('Top 50 educators by profile score.'), 'profiles')
        . $card('briefcase', t('Jobs report'), t('Every job posting with applications and status.'), 'jobs')
        . $card('shield-check', t('Audit log'), t('The latest 200 audited actions across the platform.'), 'audit') . '</div>';
}
platform_layout_end();
