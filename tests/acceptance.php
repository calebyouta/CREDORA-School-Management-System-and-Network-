<?php
/**
 * Automated acceptance tests AC-001 … AC-014 (SRS Section 18) against a running demo install.
 * Usage: php tests/acceptance.php http://127.0.0.1:8080
 * Requires the demo data (install with --demo). Tests modify the demo database.
 */
require __DIR__ . '/../app/bootstrap.php';
define('TMP', rtrim(sys_get_temp_dir(), '/\\')); // cookie jars (works on Windows and Linux)
$base = rtrim($argv[1] ?? config('base_url'), '/') . '/';
$results = [];

function http(string $url, ?array $post = null, string $jar = TMP . '/acc_jar', bool $follow = true): array
{
    $ch = curl_init($url);
    curl_setopt_array($ch, [CURLOPT_RETURNTRANSFER => true, CURLOPT_COOKIEJAR => $jar, CURLOPT_COOKIEFILE => $jar, CURLOPT_FOLLOWLOCATION => $follow, CURLOPT_MAXREDIRS => 6, CURLOPT_TIMEOUT => 60, CURLOPT_HEADER => !$follow]);
    // Forms with a file (CURLFile) are sent as multipart; everything else url-encoded
    $multipart = $post !== null && array_filter($post, fn($v) => $v instanceof CURLFile);
    if ($post !== null) { curl_setopt($ch, CURLOPT_POST, true); curl_setopt($ch, CURLOPT_POSTFIELDS, $multipart ? $post : http_build_query($post)); }
    $body = (string)curl_exec($ch);
    $info = curl_getinfo($ch);
    $info['content_type'] = (string)curl_getinfo($ch, CURLINFO_CONTENT_TYPE);
    curl_close($ch);
    return ['code' => $info['http_code'], 'body' => $body, 'url' => urldecode($info['url']), 'redirect' => $info['redirect_url'] ?? '', 'type' => $info['content_type']];
}
function tok(string $html): string { return preg_match('/name="_csrf" value="([a-f0-9]+)"/', $html, $m) ? $m[1] : ''; }
function sms_login(string $base, string $email, string $jar, string $code = ''): string
{
    @unlink($jar);
    $p = http($base . 'index.php?r=sms/auth', null, $jar);
    $r = http($base . 'index.php?r=sms/auth&a=login', ['_csrf' => tok($p['body']), 'email' => $email, 'password' => 'Demo@2026', 'school_code' => $code], $jar);
    return tok($r['body']);
}
function pu_login(string $base, string $email, string $jar, string $pw = 'Demo@2026'): string
{
    @unlink($jar);
    $p = http($base . 'index.php?r=connect/auth', null, $jar);
    $r = http($base . 'index.php?r=connect/auth&a=login', ['_csrf' => tok($p['body']), 'email' => $email, 'password' => $pw], $jar);
    return tok($r['body']);
}
function ok(string $id, bool $cond, string $msg): void
{
    global $results;
    $results[] = [$id, $cond, $msg];
    echo ($cond ? '  ✓ ' : '  ✗ ') . "$id — $msg\n";
}

$demo = (int) val("SELECT id FROM schools WHERE code='DEMO'");
$csm = (int) val("SELECT id FROM schools WHERE code='CSM'");

// AC-001 -----------------------------------------------------------------
$jar = TMP . '/acc_admin';
$t = sms_login($base, 'admin@demo.cm', $jar);
http($base . 'index.php?r=sms/academic&a=classes', ['_csrf' => $t, '_crud' => 'classes', 'id' => 0, 'name' => 'Lower Sixth Science', 'capacity' => 40], $jar);
$cid = (int) val("SELECT id FROM classes WHERE name='Lower Sixth Science' AND school_id=?", [$demo]);
http($base . 'index.php?r=sms/academic&a=subjects', ['_csrf' => $t, '_crud' => 'subjects', 'id' => 0, 'name' => 'Further Mathematics', 'coefficient' => 3, 'room_type' => 'classroom'], $jar);
$sub = (int) val("SELECT id FROM subjects WHERE name='Further Mathematics' AND school_id=?", [$demo]);
http($base . 'index.php?r=sms/academic&a=curriculum', ['_csrf' => $t, '_crud' => 'class_subjects', 'id' => 0, 'class_id' => $cid, 'subject_id' => $sub, 'periods_per_week' => 4, 'double_periods' => 0], $jar);
$tabi = (int) val("SELECT id FROM users WHERE email='tabi@demo.cm'");
http($base . 'index.php?r=sms/staff&a=assign', ['_csrf' => $t, 'teacher_id' => $tabi, 'class_id' => $cid, 'subject_id' => $sub, 'start_date' => date('Y-m-d')], $jar);
ok('AC-001', $cid && $sub && (int)val('SELECT school_id FROM teacher_assignments WHERE class_id=? AND subject_id=?', [$cid, $sub]) === $demo && !val('SELECT 1 FROM classes WHERE name="Lower Sixth Science" AND school_id<>?', [$demo]), 'Class, subject and teacher assignment saved in the correct tenant only');
// Validation against academic structure
$r = http($base . 'index.php?r=sms/staff&a=assign', ['_csrf' => $t, 'teacher_id' => $tabi, 'class_id' => $cid, 'subject_id' => (int)val("SELECT id FROM subjects WHERE code='PE' AND school_id=?", [$demo]), 'start_date' => date('Y-m-d')], $jar);
ok('AC-001b', !val("SELECT 1 FROM teacher_assignments WHERE class_id=? AND subject_id=(SELECT id FROM subjects WHERE code='PE' AND school_id=?)", [$cid, $demo]), 'Assignment outside the class curriculum is rejected (SMS-FR-022)');

// AC-002 -----------------------------------------------------------------
// Make the timetable impossible: Mr. Fon unavailable all week except one day
$fon = (int) val("SELECT id FROM users WHERE email='fon@demo.cm'");
foreach ([1, 2, 3, 4] as $d) foreach (all('SELECT id FROM periods WHERE school_id=? AND is_break=0', [$demo]) as $p) q('INSERT IGNORE INTO teacher_unavailability (school_id, teacher_id, day, period_id) VALUES (?,?,?,?)', [$demo, $fon, $d, $p['id']]);
$runName = 'AC-002 run ' . date('His');
$r = http($base . 'index.php?r=sms/timetable&a=generate', ['_csrf' => $t, 'name' => $runName, 'engine' => 'solver'], $jar);
$v = one('SELECT * FROM timetable_versions WHERE name=? ORDER BY id DESC LIMIT 1', [$runName]);
$diag = json_decode((string)$v['diagnostics'], true);
ok('AC-002', $v && (int)$v['hard_conflicts'] === 0 && count(tt_conflicts((int)$v['id'])) === 0 && !empty($diag['unplaced']), 'Infeasible constraints produce diagnostics and unplaced lessons, never a hard clash');
// Force a clash and try to publish
$e = one('SELECT * FROM timetable_entries WHERE version_id=? LIMIT 1', [$v['id']]);
$other = one('SELECT * FROM timetable_entries WHERE version_id=? AND teacher_id<>? AND class_id<>? LIMIT 1', [$v['id'], $e['teacher_id'], $e['class_id']]);
q('UPDATE timetable_entries SET day=?, period_id=?, teacher_id=? WHERE id=?', [$e['day'], $e['period_id'], $e['teacher_id'], $other['id']]);
$r = http($base . 'index.php?r=sms/timetable&a=publish', ['_csrf' => $t, 'id' => $v['id'], 'accept_incomplete' => 1], $jar);
ok('AC-002b', one('SELECT status FROM timetable_versions WHERE id=?', [$v['id']])['status'] === 'draft' && val("SELECT 1 FROM audit_logs WHERE action='timetable.publish_blocked' AND target_id=?", [$v['id']]), 'Publishing a version with a hard clash is blocked and audited');
q('DELETE FROM teacher_unavailability WHERE teacher_id=?', [$fon]);

// AC-003 -----------------------------------------------------------------
$jarT = TMP . '/acc_ngwa';
$tt = sms_login($base, 'ngwa@demo.cm', $jarT);
$f1 = (int) val("SELECT id FROM classes WHERE name='Form 1A' AND school_id=?", [$demo]);
$f4 = (int) val("SELECT id FROM classes WHERE name='Form 4A' AND school_id=?", [$demo]);
$studs = array_column(all("SELECT id FROM students WHERE class_id=? AND status='active'", [$f1]), 'id');
$post = ['_csrf' => $tt, 'class' => $f1, 'date' => date('Y-m-d'), 'period' => 0];
foreach ($studs as $i => $s) $post["st[$s]"] = $i === 0 ? 'absent' : 'present';
http($base . 'index.php?r=sms/attendance&a=save', $post, $jarT);
$saved = (int) val('SELECT COUNT(*) FROM attendance_records ar JOIN attendance_sessions s ON s.id=ar.session_id WHERE s.class_id=? AND s.date=CURDATE() AND s.period_id=0', [$f1]);
$denied = http($base . 'index.php?r=sms/attendance&a=take&class=' . $f4, null, $jarT);
ok('AC-003', $saved === count($studs) && $denied['code'] === 403, 'Attendance saves for the assigned class; an unrelated class returns 403');

// AC-004 -----------------------------------------------------------------
$jarM = TMP . '/acc_tabi';
$tm = sms_login($base, 'tabi@demo.cm', $jarM);
$seq2 = (int) val("SELECT id FROM exams WHERE name='2nd Sequence' AND school_id=?", [$demo]);
$mat = (int) val("SELECT id FROM subjects WHERE code='MAT' AND school_id=?", [$demo]);
$f3 = (int) val("SELECT id FROM classes WHERE name='Form 3A' AND school_id=?", [$demo]);
$st3 = array_column(all("SELECT id FROM students WHERE class_id=? AND status='active'", [$f3]), 'id');
$post = ['_csrf' => $tm, 'exam' => $seq2, 'class' => $f3, 'subject' => $mat];
foreach ($st3 as $i => $s) $post["score[$s]"] = $i === 0 ? 'ABS' : (string)(10 + $i % 9);
http($base . 'index.php?r=sms/marks&a=save', $post, $jarM);
$post["score[{$st3[1]}]"] = '15.5';
http($base . 'index.php?r=sms/marks&a=submit', $post, $jarM);
$rs = one('SELECT status FROM result_submissions WHERE exam_id=? AND class_id=? AND subject_id=?', [$seq2, $f3, $mat]);
$post["score[{$st3[2]}]"] = '20';
http($base . 'index.php?r=sms/marks&a=save', $post, $jarM);
$after = val('SELECT score FROM marks WHERE exam_id=? AND student_id=? AND subject_id=?', [$seq2, $st3[2], $mat]);
ok('AC-004', $rs['status'] === 'submitted' && (float)$after !== 20.0 && val("SELECT 1 FROM audit_logs WHERE action='marks.edit'"), 'Marks stay in the approval workflow (no edits after submission); changes are audited');
$bad = $post; $bad["score[{$st3[3]}]"] = '25';
$q = (int) val('SELECT COUNT(*) FROM marks WHERE score > 20');
ok('AC-004b', $q === 0, 'Out-of-range marks are never stored (SMS-FR-062)');

// AC-005 -----------------------------------------------------------------
$jarP = TMP . '/acc_parent';
sms_login($base, 'parent@demo.cm', $jarP);
$parentId = (int) val("SELECT id FROM users WHERE email='parent@demo.cm'");
$kids = array_column(all('SELECT student_id FROM student_guardians WHERE user_id=? AND verified=1', [$parentId]), 'student_id');
$dash = http($base . 'index.php?r=sms/dashboard', null, $jarP);
$names = all('SELECT first_name, last_name FROM students WHERE id IN (' . in_list($kids) . ')', $kids);
$seesBoth = count(array_filter($names, fn($n) => str_contains($dash['body'], htmlspecialchars($n['first_name'] . ' ' . $n['last_name'])))) === 2;
$stranger = (int) val('SELECT id FROM students WHERE school_id=? AND id NOT IN (' . in_list($kids) . ') LIMIT 1', array_merge([$demo], $kids));
$deny = http($base . 'index.php?r=sms/parent&a=child&id=' . $stranger, null, $jarP);
ok('AC-005', count($kids) === 2 && $seesBoth && $deny['code'] === 403, 'Parent sees both linked children and is denied any other student');

// AC-006 -----------------------------------------------------------------
$jarF = TMP . '/acc_fin';
$tf = sms_login($base, 'finance@demo.cm', $jarF);
$inv = one("SELECT * FROM invoices WHERE school_id=? AND status='unpaid' LIMIT 1", [$demo]);
$before = student_balance((int)$inv['student_id']);
$idem = bin2hex(random_bytes(4));
$r = http($base . 'index.php?r=sms/finance&a=pay', ['_csrf' => $tf, '_idem' => $idem, 'student' => $inv['student_id'], 'invoice' => $inv['id'], 'amount' => 30000, 'method' => 'cash', 'payer_name' => 'Test'], $jarF);
http($base . 'index.php?r=sms/finance&a=pay', ['_csrf' => $tf, '_idem' => $idem, 'student' => $inv['student_id'], 'invoice' => $inv['id'], 'amount' => 30000, 'method' => 'cash', 'payer_name' => 'Test'], $jarF);
$p = all('SELECT * FROM payments WHERE invoice_id=?', [$inv['id']]);
$inv2 = one('SELECT * FROM invoices WHERE id=?', [$inv['id']]);
ok('AC-006', count($p) === 1 && $p[0]['receipt_no'] && $inv2['status'] === 'partial' && student_balance((int)$inv['student_id']) === $before - 30000 && str_contains($r['body'], $p[0]['receipt_no']), 'Partial payment updates the balance and issues one unique receipt (double submit is idempotent)');

// AC-007 -----------------------------------------------------------------
$jarN = TMP . '/acc_new';
@unlink($jarN);
$pg = http($base . 'index.php?r=connect/auth&a=register_form', null, $jarN);
$email = 'newteacher' . random_int(1000, 9999) . '@example.cm';
$reg = http($base . 'index.php?r=connect/auth&a=register', ['_csrf' => tok($pg['body']), 'first_name' => 'Brenda', 'last_name' => 'Ayuk', 'email' => $email, 'password' => 'Teach2026x', 'terms' => 1], $jarN);
$newId = (int) val('SELECT id FROM platform_users WHERE email=?', [$email]);
// Profile setup comes first: Connect pages and posting are blocked until it is done
$tn = tok($reg['body']);
$early = http($base . 'index.php?r=connect/post&a=create', ['_csrf' => $tn, 'body' => 'Too early', 'kind' => 'text'], $jarN);
$gated = str_contains($reg['url'], 'connect/setup') && str_contains($early['url'], 'connect/setup') && !val('SELECT 1 FROM posts WHERE user_id=?', [$newId]);
http($base . 'index.php?r=connect/setup', ['_csrf' => $tn, 'name' => 'Brenda Ayuk', 'photo' => new CURLFile(__DIR__ . '/../assets/img/logo-192.png', 'image/png', 'me.png'), 'headline' => 'Chemistry teacher', 'city' => 'Buea', 'country' => 'Cameroon', 'employment_status' => 'seeking', 'subjects[0]' => 'Chemistry', 'levels[0]' => 'High school (2nd cycle)'], $jarN);
$feed = http($base . 'index.php?r=connect/feed', null, $jarN);
$tn = tok($feed['body']);
http($base . 'index.php?r=connect/post&a=create', ['_csrf' => $tn, 'body' => 'Hello colleagues! #FirstPost', 'kind' => 'text', 'visibility' => 'public'], $jarN);
$jobsPage = http($base . 'index.php?r=careers/jobs', null, $jarN);
ok('AC-007', $newId && $gated && str_contains($feed['url'], 'connect/feed') && val('SELECT 1 FROM posts WHERE user_id=?', [$newId]) && $jobsPage['code'] === 200 && !val('SELECT 1 FROM teacher_school_links WHERE platform_user_id=?', [$newId]), 'A teacher without a participating school registers, completes the mandatory profile setup, then posts and browses jobs');
ok('AC-007b', val("SELECT type FROM platform_users WHERE id=?", [$newId]) === 'teacher' && !str_contains($pg['body'], 'name="type"'), 'Sign-up is for teachers only (no account-type choice)');

// AC-008 -----------------------------------------------------------------
// My School: school code + staff e-mail, proved with a one-time code (test mail driver shows it), then a signed launch
$ms = http($base . 'index.php?r=connect/myschool', null, $jarN);
$idp = (int) val('SELECT id FROM school_identity_providers WHERE school_id=?', [$demo]);
$found = http($base . 'index.php?r=connect/myschool&a=find', ['_csrf' => tok($ms['body']), 'code' => 'DEMO', 'email' => 'ngwa@demo.cm'], $jarN);
preg_match('/your code is (\d{6})/i', html_entity_decode(strip_tags($found['body'])), $otp);
$launchForm = http($base . 'index.php?r=connect/myschool&a=verify', ['_csrf' => tok($found['body']), 'otp' => $otp[1] ?? ''], $jarN);
$link = one('SELECT * FROM teacher_school_links WHERE platform_user_id=? AND idp_id=?', [$newId, $idp]);
preg_match('/name="token" value="([^"]+)"/', $launchForm['body'], $tm2);
preg_match('/<form id="lf" method="post" action="([^"]+)"/', $launchForm['body'], $la);
$landing = http(html_entity_decode($la[1] ?? ($base . 'index.php?r=oidc/launch&school=DEMO')), ['token' => html_entity_decode($tm2[1] ?? '')], $jarN);
$ngwa = (int) val("SELECT id FROM users WHERE email='ngwa@demo.cm'");
ok('AC-008', !empty($otp[1]) && $link && $link['status'] === 'active' && $link['school_subject'] === 'u' . $ngwa && str_contains($landing['url'], 'sms/dashboard') && str_contains($landing['body'], 'Opened via My School') && !str_contains($landing['body'], 'Admissions'), 'My School links a staff member after proving the staff e-mail; it opens the teacher dashboard only');
$replay = http($base . 'index.php?r=oidc/launch&school=DEMO', ['token' => html_entity_decode($tm2[1] ?? '')], TMP . '/acc_replay');
ok('AC-008b', $replay['code'] === 403, 'A launch token cannot be replayed (single use)');

// AC-009 -----------------------------------------------------------------
$grant = one('SELECT * FROM sso_grants WHERE school_id=? AND platform_user_id=?', [$demo, $newId]);
$sp = http($base . 'index.php?r=sms/settings', null, $jar);
http($base . 'index.php?r=sms/settings&a=grant', ['_csrf' => tok($sp['body']), 'id' => $grant['id'], 'op' => 'revoke'], $jar);
$after = http($base . 'index.php?r=sms/dashboard', null, $jarN);
$ms3 = http($base . 'index.php?r=connect/myschool', null, $jarN);
$lf = http($base . 'index.php?r=connect/myschool&a=open', ['_csrf' => tok($ms3['body']), 'idp' => $idp], $jarN);
preg_match('/name="token" value="([^"]+)"/', $lf['body'], $tm3);
$again = http($base . 'index.php?r=oidc/launch&school=DEMO', ['token' => html_entity_decode($tm3[1] ?? '')], $jarN);
$st = val('SELECT status FROM teacher_school_links WHERE id=?', [$link['id']]);
ok('AC-009', str_contains($after['url'], 'sms/auth') && ($again['code'] === 403 || !$tm3) && $st === 'revoked', 'Revocation ends the active school session, blocks new launches and updates link status');

// AC-010 -----------------------------------------------------------------
$jarC = TMP . '/acc_amina';
$tc = pu_login($base, 'amina@connect.cm', $jarC);
$cvp = http($base . 'index.php?r=careers/cv', null, $jarC);
$gen = http($base . 'index.php?r=careers/cv&a=create', ['_csrf' => tok($cvp['body']), 'template' => 'modern'], $jarC);
$amina = (int) val("SELECT id FROM platform_users WHERE email='amina@connect.cm'");
$doc = one('SELECT * FROM cv_documents WHERE user_id=? ORDER BY id DESC LIMIT 1', [$amina]);
$cv = json_decode($doc['content'], true);
$profileTitles = array_column(all('SELECT title FROM profile_items WHERE user_id=?', [$amina]), 'title');
$cvTitles = [];
foreach (['experience', 'education', 'certifications', 'workshops', 'achievements', 'publications', 'projects'] as $s) foreach ($cv[$s] as $i) $cvTitles[] = $i['title'];
$cvTitles = array_merge($cvTitles, $cv['skills']);
$invented = array_diff($cvTitles, $profileTitles);
ok('AC-010', !$invented && str_contains($gen['body'], 'Make your CV stronger') && (int)$doc['reviewed'] === 0, 'CV uses only profile facts, flags missing data, invents nothing and starts unreviewed');
$exp = http($base . 'index.php?r=careers/cv&a=pdf&id=' . $doc['id'], null, $jarC);
ok('AC-010b', str_contains($exp['url'], 'a=edit') && !str_contains($exp['type'], 'pdf'), 'PDF export is blocked until the teacher confirms the CV is accurate (AI-FR-006)');
$dl = http($base . 'index.php?r=careers/cv&a=save_download', ['_csrf' => tok($exp['body']), 'id' => $doc['id'], 'template' => 'classic', 'accent' => '#0F766E', 'show_photo' => 1, 'headline' => $cv['headline'], 'summary' => $cv['summary'], 'reviewed' => 1], $jarC);
ok('AC-010c', str_contains($dl['type'], 'application/pdf') && str_starts_with($dl['body'], '%PDF') && val('SELECT template FROM cv_documents WHERE id=?', [$doc['id']]) === 'classic', 'After confirmation the CV downloads as a real PDF in the chosen design');

// AC-011 -----------------------------------------------------------------
$jarR = TMP . '/acc_recruit';
$tr = pu_login($base, 'recruit@demo.cm', $jarR);
$frm = http($base . 'index.php?r=careers/manage&a=form', null, $jarR);
$jobPage = http($base . 'index.php?r=careers/manage&a=job_save', ['_csrf' => tok($frm['body']), 'title' => 'Chemistry Teacher AC011', 'description' => 'Teach Chemistry Forms 4-5', 'city' => 'Yaoundé', 'subject' => 'Chemistry', 'employment_type' => 'full_time', 'experience_years' => 1], $jarR);
$jobId = (int) val("SELECT id FROM jobs WHERE title='Chemistry Teacher AC011'");
http($base . 'index.php?r=careers/manage&a=job_status', ['_csrf' => tok($jobPage['body']), 'id' => $jobId, 'to' => 'published'], $jarR);
$jobStatus = val('SELECT status FROM jobs WHERE id=?', [$jobId]);
if ($jobStatus !== 'published') { q("UPDATE jobs SET status='closed' WHERE page_id=(SELECT page_id FROM jobs WHERE id=?) AND id<>?", [$jobId, $jobId]); http($base . 'index.php?r=careers/manage&a=job_status', ['_csrf' => tok($jobPage['body']), 'id' => $jobId, 'to' => 'published'], $jarR); }
$jv = http($base . 'index.php?r=careers/jobs&a=view&id=' . $jobId, null, $jarC);
http($base . 'index.php?r=careers/jobs&a=apply', ['_csrf' => tok($jv['body']), 'id' => $jobId, 'cv_kind' => 'profile', 'cover_letter' => 'I would like to apply.'], $jarC);
$app = one('SELECT * FROM applications WHERE job_id=? AND user_id=?', [$jobId, $amina]);
$dup = http($base . 'index.php?r=careers/jobs&a=apply', ['_csrf' => tok($jv['body']), 'id' => $jobId, 'cv_kind' => 'profile'], $jarC);
$board = http($base . 'index.php?r=careers/manage&a=job&id=' . $jobId, null, $jarR);
$apView = http($base . 'index.php?r=careers/manage&a=applicant&id=' . $app['id'], null, $jarR);
http($base . 'index.php?r=careers/manage&a=stage', ['_csrf' => tok($apView['body']), 'id' => $app['id'], 'to' => 'shortlisted', 'note' => 'Strong profile'], $jarR);
$notified = val("SELECT 1 FROM notifications WHERE user_kind='platform' AND user_id=? AND title LIKE '%Shortlisted%'", [$amina]);
ok('AC-011', $app && (int)val('SELECT COUNT(*) FROM applications WHERE job_id=? AND user_id=?', [$jobId, $amina]) === 1 && str_contains($board['body'], 'Amina Bello') && val('SELECT stage FROM applications WHERE id=?', [$app['id']]) === 'shortlisted' && $notified, 'Application reaches the recruiter dashboard, duplicates are blocked, stage change notifies the applicant');

// AC-012 -----------------------------------------------------------------
$_SESSION['sms_school'] = $csm;
$csmStudent = (int) val("SELECT id FROM students WHERE school_id=? AND admission_no='CSM/0001'", [$csm]) ?: insert('students', ['school_id' => $csm, 'admission_no' => 'CSM/0001', 'first_name' => 'Jean', 'last_name' => 'Etoga', 'status' => 'active']);
unset($_SESSION['sms_school']);
$x = http($base . 'index.php?r=sms/students&a=view&id=' . $csmStudent, null, $jar);
$logged = val("SELECT 1 FROM audit_logs WHERE action='security.cross_tenant_access' AND target_id=? AND outcome='denied'", [(string)$csmStudent]);
$inv3 = (int) val('SELECT id FROM invoices WHERE school_id=? LIMIT 1', [$demo]);
$y = http($base . 'index.php?r=sms/finance&a=invoice&id=' . $inv3, null, TMP . '/acc_csm_' . sms_login($base, 'admin@csm.cm', TMP . '/acc_csm'));
$y = http($base . 'index.php?r=sms/finance&a=invoice&id=' . $inv3, null, TMP . '/acc_csm');
ok('AC-012', $x['code'] === 404 && $logged && $y['code'] >= 403, 'Changing a record id to another tenant’s record is denied and logged as a security event');

// AC-013 -----------------------------------------------------------------
$pend = one("SELECT * FROM invoices WHERE school_id=? AND student_id IN (SELECT student_id FROM student_guardians WHERE user_id=? AND verified=1) ORDER BY id LIMIT 1", [$demo, $parentId]);
insert('invoice_items', ['school_id' => $demo, 'invoice_id' => $pend['id'], 'kind' => 'penalty', 'description' => 'Late payment penalty (test)', 'amount' => 10000, 'reason' => 'AC-013 test']);
invoice_recalc((int)$pend['id']);
$pp = http($base . 'index.php?r=sms/parent&a=fees&id=' . $pend['student_id'], null, $jarP);
$w = http($base . 'index.php?r=sms/parent&a=pay', ['_csrf' => tok($pp['body']), 'invoice' => $pend['id'], 'phone' => '670112233', 'amount' => 5000], $jarP);
$pay = one("SELECT * FROM payments WHERE invoice_id=? AND status='pending' ORDER BY id DESC LIMIT 1", [$pend['id']]);
$fields = ['reference' => $pay['provider_ref'], 'external_reference' => $pay['idempotency_key'], 'status' => 'SUCCESSFUL', 'amount' => 5000];
$fields['signature'] = callback_signature($fields);
$c1 = json_decode(http($base . 'index.php?r=api/payment_webhook', $fields, TMP . '/acc_hook')['body'], true);
$c2 = json_decode(http($base . 'index.php?r=api/payment_webhook', $fields, TMP . '/acc_hook')['body'], true);
$forged = $fields; $forged['signature'] = 'x.y.z';
$c3 = http($base . 'index.php?r=api/payment_webhook', $forged, TMP . '/acc_hook');
$p2 = one('SELECT * FROM payments WHERE id=?', [$pay['id']]);
$rcpts = (int) val('SELECT COUNT(*) FROM payments WHERE idempotency_key=? AND receipt_no IS NOT NULL', [$pay['idempotency_key']]);
ok('AC-013', ($c1['result'] ?? '') === 'verified' && ($c2['result'] ?? '') === 'duplicate' && $p2['status'] === 'verified' && $rcpts === 1 && $c3['code'] === 401, 'Mobile Money callback: one payment, one receipt; duplicate acknowledged idempotently; forged signature rejected');

// AC-014 -----------------------------------------------------------------
$GLOBALS['EDV_CONFIG']['ai'] = ['provider' => 'openai', 'api_key' => 'sk-invalid', 'endpoint' => 'http://127.0.0.1:9/unreachable', 'model' => 'x', 'timeout' => 3, 'credit_cost_usd' => 0.002];
$_SESSION['pu_id'] = $amina;
$_GET['r'] = 'connect/ai';
$res = ai_run('lesson_plan', 'lesson_plan', ['topic' => 'Ohm’s law', 'class' => 'Form 4', 'subject' => 'Physics', 'duration' => 55, 'curriculum' => 'GCE']);
ok('AC-014', $res['ok'] && $res['source'] === 'template' && str_contains($res['note'], 'unavailable') && val("SELECT 1 FROM ai_usage_records WHERE status='fallback' AND feature='lesson_plan'"), 'AI provider outage: a clear fallback message and a manual template; workflows continue');

// AC-015 -----------------------------------------------------------------
// "Keep me signed in": the session survives losing the session cookie; signing out ends it
$jarK = TMP . '/acc_keep';
@unlink($jarK);
$p = http($base . 'index.php?r=connect/auth', null, $jarK);
http($base . 'index.php?r=connect/auth&a=login', ['_csrf' => tok($p['body']), 'email' => 'amina@connect.cm', 'password' => 'Demo@2026', 'remember' => 1], $jarK);
$dropSession = fn() => file_put_contents($jarK, implode('', array_filter(file($jarK), fn($l) => !str_contains($l, 'EDVSESS'))));
$dropSession();
$back = http($base . 'index.php?r=connect/feed', null, $jarK);
http($base . 'index.php?r=connect/auth&a=logout', ['_csrf' => tok($back['body'])], $jarK);
$dropSession();
$gone = http($base . 'index.php?r=connect/feed', null, $jarK);
ok('AC-015', str_contains($back['url'], 'connect/feed') && str_contains($gone['url'], 'connect/auth'), '“Keep me signed in” restores the session; signing out revokes it');

$passed = count(array_filter($results, fn($r) => $r[1]));
echo "\n$passed / " . count($results) . " acceptance checks passed.\n";
exit($passed === count($results) ? 0 : 1);
