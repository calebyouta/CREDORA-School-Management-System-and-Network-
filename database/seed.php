<?php
/**
 * CREDORA seeder: reference data (plans, AI prompts, platform admin) and optional demo data
 * that exercises every module and acceptance scenario.
 * Demo password for every demo account: Demo@2026
 */

function edv_seed_reference(string $adminEmail, string $adminPassword, string $adminName = 'Platform Administrator'): void
{
    $plans = [
        ['starter', 'Free', 'school', 0, 0, 0, 0, 200, 'five_roles,admissions,student_records,attendance,calendar,report_cards,manual_timetable,solver,finance,mobile_money,messaging,sms_alerts,payroll,owner_analytics,documents,parent_portal', 0],
        ['essential', 'Essential', 'school', 20000, 160000, 0, 0, 2000, 'five_roles,admissions,student_records,attendance,calendar,report_cards,manual_timetable,solver,finance,mobile_money,messaging,sms_alerts,payroll,owner_analytics,documents', 1],
        ['complete', 'Complete', 'school', 30000, 240000, 0, 0, 6000, 'five_roles,admissions,student_records,attendance,calendar,report_cards,manual_timetable,solver,finance,mobile_money,messaging,sms_alerts,payroll,owner_analytics,documents,parent_portal', 2],
        ['free', 'Free', 'teacher', 0, 0, 0, 0, 20, 'professional_profile,network,posts_stories_groups,apply_unlimited_jobs,one_cv_template,my_school', 1],
        ['connect_pro', 'Connect Pro', 'teacher', 1000, 10000, 0, 0, 300, 'professional_profile,network,posts_stories_groups,apply_unlimited_jobs,my_school,all_templates,tailored_cv,profile_badge,search_boost,who_viewed,sell_resources', 2],
        ['career_boost', 'Career Boost', 'teacher', 2500, 25000, 0, 0, -1, 'professional_profile,network,posts_stories_groups,apply_unlimited_jobs,my_school,all_templates,tailored_cv,profile_badge,search_boost,who_viewed,sell_resources,featured_candidate,executive_templates,priority_messaging,certificates_archive', 3],
    ];
    foreach ($plans as [$code, $name, $kind, $price, $py, $min, $onb, $ai, $features, $sort]) {
        q('INSERT INTO plans (code, name, kind, price, price_year, min_annual, onboarding_fee, ai_credits, features, sort) VALUES (?,?,?,?,?,?,?,?,?,?) ON DUPLICATE KEY UPDATE name=VALUES(name), features=VALUES(features)', [$code, $name, $kind, $price, $py, $min, $onb, $ai, $features, $sort]);
    }
    $prompts = [
        'lesson_plan' => "Write a structured lesson plan for a {duration}-minute lesson.\nSubject: {subject}\nClass/level: {class}\nTopic: {topic}\nCurriculum context: {curriculum} (Cameroon)\nInclude: learning objectives, prior knowledge, teaching aids, introduction, development with learner activities, conclusion, evaluation questions and homework. Keep it practical for a classroom with limited resources.",
        'explain' => "Explain the topic \"{topic}\" for a {level} learner in {language}. Use a simple definition, an everyday Cameroonian example, key points, common mistakes and one check-for-understanding question.",
        'summarize' => "Summarise the following educational material in clear bullet points for a teacher. Do not add facts that are not in the text.\n\n{text}",
        'post_draft' => "Draft a short professional social post for teachers about: {topic}. Tone: {tone}. Maximum 120 words, 2-3 relevant hashtags. Do not invent statistics.",
        'announcement' => "Draft a clear, polite school announcement for parents and staff of {school} about: {topic}. Maximum 150 words. Leave placeholders like [date] where details are unknown — never invent dates or amounts.",
        'cover_letter' => "Write a concise cover letter (max 250 words) for {name} applying for the position of {job_title} at {institution}.\nUse ONLY these facts about the candidate:\n{facts}\nJob information:\n{job}\nNever invent qualifications, employers, dates, results, skills or achievements. If a requirement is not supported by the facts, do not claim it.",
        'improve_text' => "Improve the wording of this CV text for a {role} position. Keep every fact exactly as given; do not add qualifications, employers, numbers, dates, awards or skills that are not present. Return only the improved text.\n\nText:\n{text}\n\nAll known facts (for reference only, do not add new ones):\n{facts}",
        'timetable_explain' => "A school timetable solver reported these diagnostics. Explain in plain language what is causing each problem and suggest which constraint an administrator could relax or which resource to add. Do not invent data.\n\n{diagnostics}",
        'progress_explain' => "A parent wants to understand their child's published results. Explain the pattern (strengths, subjects needing attention) kindly and practically, with 3 suggestions for support at home. Only use these published marks:\n{marks}",
        'school_insights' => "Write a short executive insight summary for a school owner using ONLY these authorised figures. Highlight 3 observations and 3 suggested actions. Do not invent figures.\n\n{figures}",
        'evidence_summary' => "Summarise how the candidate's evidence relates to the published criteria. Neutral tone. Do not rank, score, recommend hiring or rejection.\n\nCriteria:\n{criteria}\n\nEvidence:\n{evidence}",
    ];
    foreach ($prompts as $k => $tpl) q('INSERT IGNORE INTO ai_prompts (prompt_key, version, template, active) VALUES (?,1,?,1)', [$k, $tpl]);
    if (!val('SELECT 1 FROM platform_users WHERE email=?', [strtolower($adminEmail)])) {
        insert('platform_users', ['type' => 'admin', 'name' => $adminName, 'email' => strtolower($adminEmail), 'password_hash' => hash_password($adminPassword), 'email_verified' => 1]);
    }
}

function edv_seed_demo(): array
{
    $pw = hash_password('Demo@2026');
    $log = [];
    $r = edv_seed_school(['name' => 'CREDORA Demo College', 'code' => 'DEMO', 'motto' => 'Knowledge · Discipline · Service', 'address' => 'Bastos, Yaoundé', 'city' => 'Yaoundé', 'phone' => '+237 6 70 00 00 00', 'email' => 'info@demo.cm'], 'demo.cm', $log);
    ['school' => $demo, 'T' => $T, 'ayStart' => $ayStart] = $r;
    $csm = insert('schools', ['name' => 'Collège Saint Michel', 'code' => 'CSM', 'city' => 'Douala', 'plan_code' => 'essential', 'language' => 'fr', 'subsystem' => 'francophone', 'sso_secret' => rand_token(32)]);
    $csmAdmin = insert('users', ['school_id' => $csm, 'name' => 'M. Essomba Jean', 'email' => 'admin@csm.cm', 'password_hash' => $pw]);
    insert('user_roles', ['user_id' => $csmAdmin, 'role' => 'admin']);
    edv_seed_connect($demo, $T, $ayStart, $pw);
    unset($_SESSION['sms_school'], $_SESSION['sms_uid']);
    return $log;
}

/** One private "Try the demo" sandbox school: same data as the demo college, its own accounts, no Connect links. */
function edv_seed_sandbox(string $code = 'SANDBOX'): int
{
    $log = [];
    $r = edv_seed_school(['name' => 'CREDORA Sandbox College', 'code' => $code, 'motto' => 'Try everything · Break nothing', 'address' => 'Bastos, Yaoundé', 'city' => 'Yaoundé', 'phone' => '+237 6 00 00 00 00', 'email' => 'sandbox@eduvora.cm'], 'sandbox.eduvora', $log);
    unset($_SESSION['sms_school'], $_SESSION['sms_uid']);
    return $r['school'];
}

/** A complete, realistic secondary school (structure, staff, students, timetable, marks, finance, communications). */
function edv_seed_school(array $info, string $dom, array &$log): array
{
    $pw = hash_password('Demo@2026');
    mt_srand(2026);
    $year = (int)date('Y');
    $ayStart = date('m') >= 9 ? "$year-09-01" : ($year - 1) . '-09-01';
    $ayEnd = date('Y-07-31', strtotime($ayStart . ' +1 year'));

    $demo = insert('schools', $info + ['plan_code' => 'complete', 'payroll_enabled' => 1, 'subsystem' => 'bilingual', 'sso_secret' => rand_token(32)]);
    $_SESSION['sms_school'] = $demo;

    $mkUser = function (int $school, string $name, string $email, array $roles, ?string $phone = null) use ($pw) {
        $id = insert('users', ['school_id' => $school, 'name' => $name, 'email' => $email, 'phone' => $phone, 'password_hash' => $pw]);
        foreach ($roles as $r) insert('user_roles', ['user_id' => $id, 'role' => $r]);
        return $id;
    };
    $admin = $mkUser($demo, 'Mrs. Bih Florence', 'admin@' . $dom, ['admin'], '677000001');
    $owner = $mkUser($demo, 'Dr. Mbah Ernest', 'owner@' . $dom, ['owner'], '677000002');
    $fin = $mkUser($demo, 'Mr. Kamga Paul', 'finance@' . $dom, ['finance'], '677000003');
    $_SESSION['sms_uid'] = $admin;

    // Academic structure
    $ay = insert('academic_years', ['school_id' => $demo, 'name' => substr($ayStart, 0, 4) . '/' . substr($ayEnd, 0, 4), 'start_date' => $ayStart, 'end_date' => $ayEnd, 'is_current' => 1]);
    $t1End = date('Y-12-20', strtotime($ayStart));
    $term1 = insert('terms', ['school_id' => $demo, 'academic_year_id' => $ay, 'name' => 'First Term', 'start_date' => $ayStart, 'end_date' => $t1End, 'is_current' => 1]);
    insert('terms', ['school_id' => $demo, 'academic_year_id' => $ay, 'name' => 'Second Term', 'start_date' => date('Y-01-05', strtotime($ayEnd)), 'end_date' => date('Y-03-31', strtotime($ayEnd))]);
    insert('terms', ['school_id' => $demo, 'academic_year_id' => $ay, 'name' => 'Third Term', 'start_date' => date('Y-04-10', strtotime($ayEnd)), 'end_date' => $ayEnd]);
    foreach ([['P1', '07:30', '08:25', 1, 0], ['P2', '08:25', '09:20', 2, 0], ['P3', '09:20', '10:15', 3, 0], ['Break', '10:15', '10:35', 4, 1], ['P4', '10:35', '11:30', 5, 0], ['P5', '11:30', '12:25', 6, 0], ['Lunch', '12:25', '13:00', 7, 1], ['P6', '13:00', '13:55', 8, 0], ['P7', '13:55', '14:50', 9, 0]] as [$n, $s, $e, $o, $b]) {
        insert('periods', ['school_id' => $demo, 'name' => $n, 'start_time' => $s, 'end_time' => $e, 'sort' => $o, 'is_break' => $b]);
    }
    $rooms = [];
    foreach (['B1', 'B2', 'B3', 'B4', 'B5'] as $r) $rooms[$r] = insert('rooms', ['school_id' => $demo, 'name' => $r, 'capacity' => 50, 'room_type' => 'classroom']);
    insert('rooms', ['school_id' => $demo, 'name' => 'Science Lab', 'capacity' => 45, 'room_type' => 'laboratory']);
    insert('rooms', ['school_id' => $demo, 'name' => 'Computer Room', 'capacity' => 45, 'room_type' => 'computer_lab']);
    insert('rooms', ['school_id' => $demo, 'name' => 'Sports Field', 'capacity' => 200, 'room_type' => 'sports']);
    $subjects = [];
    foreach ([['English Language', 'ENG', 4, 'classroom'], ['French', 'FRE', 3, 'classroom'], ['Mathematics', 'MAT', 4, 'classroom'], ['Physics', 'PHY', 3, 'classroom'], ['Chemistry', 'CHE', 3, 'laboratory'], ['Biology', 'BIO', 3, 'classroom'], ['History', 'HIS', 2, 'classroom'], ['Geography', 'GEO', 2, 'classroom'], ['Computer Science', 'CSC', 2, 'computer_lab'], ['Literature in English', 'LIT', 2, 'classroom'], ['Physical Education', 'PE', 1, 'sports']] as [$n, $c, $co, $rt]) {
        $subjects[$c] = insert('subjects', ['school_id' => $demo, 'name' => $n, 'code' => $c, 'coefficient' => $co, 'room_type' => $rt]);
    }
    $classes = [];
    foreach (['Form 1A' => 'B1', 'Form 2A' => 'B2', 'Form 3A' => 'B3', 'Form 4A' => 'B4', 'Form 5A' => 'B5'] as $cn => $room) {
        $lv = insert('levels', ['school_id' => $demo, 'name' => substr($cn, 0, 6), 'sort' => (int)$cn[5]]);
        $classes[$cn] = insert('classes', ['school_id' => $demo, 'level_id' => $lv, 'name' => $cn, 'capacity' => 50, 'home_room_id' => $rooms[$room]]);
    }
    $ppw = ['ENG' => [5, 0], 'FRE' => [4, 0], 'MAT' => [5, 0], 'PHY' => [3, 0], 'CHE' => [2, 1], 'BIO' => [3, 0], 'HIS' => [2, 0], 'GEO' => [2, 0], 'CSC' => [2, 0], 'LIT' => [2, 0], 'PE' => [2, 1]];
    foreach ($classes as $cid) foreach ($ppw as $code => [$n, $d]) insert('class_subjects', ['school_id' => $demo, 'class_id' => $cid, 'subject_id' => $subjects[$code], 'periods_per_week' => $n, 'double_periods' => $d]);
    foreach ([[16, 20, 'A', 'Excellent'], [14, 15.99, 'B', 'Very good'], [12, 13.99, 'C', 'Good'], [10, 11.99, 'D', 'Fair'], [8, 9.99, 'E', 'Weak'], [0, 7.99, 'F', 'Fail']] as [$mn, $mx, $g, $r]) insert('grading_scales', ['school_id' => $demo, 'min_score' => $mn, 'max_score' => $mx, 'grade' => $g, 'remark' => $r]);
    $seqType = insert('assessment_types', ['school_id' => $demo, 'name' => 'Sequence', 'weight' => 1]);

    // Teachers (9) with balanced loads (160 periods)
    $T = [];
    foreach ([
        ['tabi', 'Mr. Tabi Emmanuel', 'Mathematics', 'B.Sc Mathematics (UB), DIPES II'], ['ngwa', 'Mrs. Ngwa Grace', 'English Language', 'B.A English (UY1), DIPES II'],
        ['atanga', 'Mrs. Atanga Doris', 'Literature in English, English Language', 'M.A Literature (UB), DIPES II'], ['mbarga', 'Mme Mbarga Odile', 'French', 'Licence Lettres Modernes (UY1), DIPES I'],
        ['nkwenti', 'Mr. Nkwenti Joseph', 'Physics, Computer Science', 'B.Sc Physics (UBa)'], ['fon', 'Mr. Fon Peter', 'Chemistry, Biology', 'B.Sc Chemistry (UB), DIPES II'],
        ['ebai', 'Mrs. Ebai Comfort', 'Biology, Computer Science', 'B.Sc Biochemistry (UB)'], ['ayuk', 'Mr. Ayuk Daniel', 'History, Geography', 'B.A History (UB), DIPES II'], ['tchoupo', 'M. Tchoupo Alain', 'Physical Education, Geography', 'INJS Diploma'],
    ] as $i => [$key, $name, $spec, $qual]) {
        $T[$key] = $mkUser($demo, $name, $key . '@' . $dom, ['teacher'], '6780000' . str_pad((string)($i + 10), 2, '0', STR_PAD_LEFT));
        insert('staff_profiles', ['school_id' => $demo, 'user_id' => $T[$key], 'staff_no' => 'STF-' . str_pad((string)($i + 1), 3, '0', STR_PAD_LEFT), 'position' => 'Teacher', 'department' => explode(',', $spec)[0], 'qualifications' => $qual, 'specialties' => $spec, 'hire_date' => date('Y-m-d', strtotime('-' . (2 + $i) . ' years')), 'base_salary' => 180000 + 15000 * ($i % 4), 'max_periods_day' => 6]);
    }
    foreach ([$admin, $owner, $fin] as $i => $u) insert('staff_profiles', ['school_id' => $demo, 'user_id' => $u, 'staff_no' => 'ADM-00' . ($i + 1), 'position' => ['Principal', 'Proprietor', 'Bursar'][$i], 'department' => 'Administration', 'base_salary' => [350000, 0, 250000][$i]]);
    // Payroll: last month approved, with allowances and CNPS
    $month = date('Y-m', strtotime('first day of last month'));
    $run = insert('payroll_runs', ['school_id' => $demo, 'month' => $month, 'status' => 'approved', 'created_by' => $fin, 'approved_by' => $owner]);
    foreach (all('SELECT * FROM staff_profiles WHERE school_id=? AND base_salary>0', [$demo]) as $k => $sp) {
        $basic = (int)$sp['base_salary'];
        $allow = $k % 3 === 0 ? 15000 : 0;
        $cnps = (int)round($basic * 0.042);
        $items = array_values(array_filter([$allow ? ['label' => 'Transport allowance', 'amount' => $allow] : null, ['label' => 'CNPS (employee 4.2%)', 'amount' => -$cnps]]));
        insert('payslips', ['school_id' => $demo, 'run_id' => $run, 'user_id' => $sp['user_id'], 'basic' => $basic, 'allowances' => $allow, 'deductions' => $cnps, 'net' => $basic + $allow - $cnps, 'items' => json_encode($items, JSON_UNESCAPED_UNICODE), 'status' => 'paid']);
    }
    $plan = [
        'ENG' => ['Form 1A' => 'ngwa', 'Form 2A' => 'ngwa', 'Form 3A' => 'ngwa', 'Form 4A' => 'atanga', 'Form 5A' => 'atanga'], 'LIT' => array_fill_keys(array_keys($classes), 'atanga'),
        'FRE' => array_fill_keys(array_keys($classes), 'mbarga'), 'MAT' => array_fill_keys(array_keys($classes), 'tabi'), 'PHY' => array_fill_keys(array_keys($classes), 'nkwenti'),
        'CSC' => ['Form 1A' => 'nkwenti', 'Form 2A' => 'nkwenti', 'Form 3A' => 'ebai', 'Form 4A' => 'ebai', 'Form 5A' => 'ebai'], 'CHE' => array_fill_keys(array_keys($classes), 'fon'),
        'BIO' => ['Form 1A' => 'fon', 'Form 2A' => 'fon', 'Form 3A' => 'ebai', 'Form 4A' => 'ebai', 'Form 5A' => 'ebai'], 'HIS' => array_fill_keys(array_keys($classes), 'ayuk'),
        'GEO' => ['Form 1A' => 'ayuk', 'Form 2A' => 'ayuk', 'Form 3A' => 'ayuk', 'Form 4A' => 'tchoupo', 'Form 5A' => 'tchoupo'], 'PE' => array_fill_keys(array_keys($classes), 'tchoupo'),
    ];
    foreach ($plan as $code => $byClass) foreach ($byClass as $cn => $tk) insert('teacher_assignments', ['school_id' => $demo, 'teacher_id' => $T[$tk], 'class_id' => $classes[$cn], 'subject_id' => $subjects[$code], 'start_date' => $ayStart, 'created_by' => $admin]);
    $masters = ['Form 1A' => 'ngwa', 'Form 2A' => 'tabi', 'Form 3A' => 'ayuk', 'Form 4A' => 'fon', 'Form 5A' => 'atanga'];
    foreach ($masters as $cn => $tk) update('classes', ['class_master_id' => $T[$tk]], 'id=?', [$classes[$cn]]);
    $p6 = (int) val("SELECT id FROM periods WHERE school_id=? AND name='P6'", [$demo]);
    $p7 = (int) val("SELECT id FROM periods WHERE school_id=? AND name='P7'", [$demo]);
    insert('teacher_unavailability', ['school_id' => $demo, 'teacher_id' => $T['tchoupo'], 'day' => 5, 'period_id' => $p6]);
    insert('teacher_unavailability', ['school_id' => $demo, 'teacher_id' => $T['tchoupo'], 'day' => 5, 'period_id' => $p7]);
    insert('timetable_constraints', ['school_id' => $demo, 'kind' => 'subject_morning', 'params' => json_encode(['subject_id' => $subjects['MAT']]), 'hard' => 0, 'weight' => 2, 'note' => 'Prefer Mathematics in the morning.']);

    // Students
    $firstF = ['Bih', 'Ngozi', 'Brenda', 'Precious', 'Clarisse', 'Mirabelle', 'Divine', 'Loveline', 'Gloria', 'Nadège', 'Vanessa', 'Ndi'];
    $firstM = ['Kevin', 'Junior', 'Emmanuel', 'Boris', 'Franck', 'Arnaud', 'Cyril', 'Prosper', 'Brice', 'Yannick'];
    $last = ['Fru', 'Achu', 'Mbah', 'Tchinda', 'Nfor', 'Ewane', 'Fomba', 'Ngum', 'Tanyi', 'Ekane', 'Ndip', 'Wirba', 'Ateh', 'Chi', 'Manga', 'Nguimfack', 'Abena', 'Takang', 'Enow', 'Kum'];
    $used = [];
    $students = [];
    require_once EDV_ROOT . '/app/modules/sms/_student_helpers.php';
    $n = 0;
    foreach ($classes as $cn => $cid) {
        for ($i = 0; $i < 10; $i++) {
            $n++;
            // Unique, gender-consistent names: first names match the gender, no first+last pair repeats
            $g = $n % 2 ? 'F' : 'M';
            $pool = $g === 'F' ? $firstF : $firstM;
            $fn = $pool[intdiv($n, 2) % count($pool)];
            $k = ($n * 7 + intdiv($n, 20)) % count($last);
            while (isset($used[$fn . '|' . $last[$k]])) $k = ($k + 1) % count($last);
            $ln = $last[$k];
            $used[$fn . '|' . $ln] = true;
            $sid = create_student(['first_name' => $fn, 'last_name' => $ln, 'gender' => $g, 'dob' => date('Y-m-d', strtotime((2014 - (int)$cn[5]) . '-' . str_pad((string)(1 + $n % 12), 2, '0', STR_PAD_LEFT) . '-' . str_pad((string)(1 + $n % 27), 2, '0', STR_PAD_LEFT))), 'place_of_birth' => ['Yaoundé', 'Bamenda', 'Buea', 'Douala', 'Limbe'][$n % 5], 'nationality' => 'Cameroonian', 'class_id' => $cid, 'admission_no' => '', 'emergency_contact' => 'Guardian', 'emergency_phone' => '699' . str_pad((string)$n, 6, '0', STR_PAD_LEFT)]);
            $students[$cn][] = $sid;
        }
    }
    // Parents: parent@demo.cm has two verified children (AC-005); parent2 waits for verification
    $parent = $mkUser($demo, 'Mrs. Fru Rose', 'parent@' . $dom, ['parent'], '670112233');
    insert('student_guardians', ['school_id' => $demo, 'student_id' => $students['Form 2A'][0], 'user_id' => $parent, 'relationship' => 'Mother', 'is_primary' => 1, 'verified' => 1, 'verified_by' => $admin, 'verified_at' => date('Y-m-d H:i:s')]);
    insert('student_guardians', ['school_id' => $demo, 'student_id' => $students['Form 4A'][3], 'user_id' => $parent, 'relationship' => 'Mother', 'is_primary' => 1, 'verified' => 1, 'verified_by' => $admin, 'verified_at' => date('Y-m-d H:i:s')]);
    $parent2 = $mkUser($demo, 'Mr. Achu Bernard', 'parent2@' . $dom, ['parent'], '670445566');
    insert('student_guardians', ['school_id' => $demo, 'student_id' => $students['Form 1A'][1], 'user_id' => $parent2, 'relationship' => 'Father', 'verified' => 0]);
    foreach ($students as $cn => $ids) foreach ($ids as $k => $sid) if ($k > 3) {
        $g = $mkUser($demo, 'Guardian of ' . val('SELECT first_name FROM students WHERE id=?', [$sid]), 'guardian' . $sid . '@' . $dom, ['parent']);
        insert('student_guardians', ['school_id' => $demo, 'student_id' => $sid, 'user_id' => $g, 'verified' => 1, 'verified_by' => $admin, 'verified_at' => date('Y-m-d H:i:s')]);
    }
    insert('admissions', ['school_id' => $demo, 'first_name' => 'Kelly', 'last_name' => 'Nkeng', 'gender' => 'F', 'dob' => '2014-05-12', 'class_applied_id' => $classes['Form 1A'], 'previous_school' => 'GS Bastos', 'guardian_name' => 'Mrs. Nkeng', 'guardian_phone' => '677889900', 'guardian_email' => 'nkeng@example.cm']);
    insert('admissions', ['school_id' => $demo, 'first_name' => 'Ivan', 'last_name' => 'Tchakounte', 'gender' => 'M', 'class_applied_id' => $classes['Form 3A'], 'previous_school' => 'Collège Vogt', 'guardian_phone' => '699112233', 'status' => 'under_review']);

    // Timetable: generate with the solver and publish
    $P = tt_build_problem($demo);
    $res = tt_solve_php($P);
    $vid = tt_store_result($demo, $P, $res, 'First Term v1', $term1, $admin);
    if (!tt_conflicts($vid)) update('timetable_versions', ['status' => 'published', 'published_by' => $admin, 'published_at' => date('Y-m-d H:i:s')], 'id=?', [$vid]);
    $log[] = 'Timetable: ' . $res['status'] . ', ' . count($res['entries']) . ' lessons, ' . $res['stats']['seconds'] . 's, unplaced ' . count($res['unplaced']);

    // Attendance: last 10 school days, daily register
    $d = new DateTime();
    $days = 0;
    while ($days < 10) {
        $d->modify('-1 day');
        if ((int)$d->format('N') > 5 || $d->format('Y-m-d') < $ayStart) { if ($d->format('Y-m-d') < $ayStart) break; continue; }
        $days++;
        foreach ($classes as $cn => $cid) {
            $taker = $T[$masters[$cn]];
            $sess = insert('attendance_sessions', ['school_id' => $demo, 'class_id' => $cid, 'date' => $d->format('Y-m-d'), 'period_id' => 0, 'taken_by' => $taker]);
            foreach ($students[$cn] as $k => $sid) {
                $r = mt_rand(1, 100);
                insert('attendance_records', ['school_id' => $demo, 'session_id' => $sess, 'student_id' => $sid, 'status' => $r <= 88 ? 'present' : ($r <= 94 ? 'late' : 'absent'), 'updated_by' => $taker]);
            }
        }
    }
    insert('absence_justifications', ['school_id' => $demo, 'student_id' => $students['Form 2A'][0], 'parent_id' => $parent, 'date_from' => date('Y-m-d', strtotime('-3 days')), 'date_to' => date('Y-m-d', strtotime('-3 days')), 'reason' => 'Medical appointment at Hôpital Central.']);

    // Exams, marks, approvals, report cards
    $seq1 = insert('exams', ['school_id' => $demo, 'term_id' => $term1, 'assessment_type_id' => $seqType, 'name' => '1st Sequence', 'max_mark' => 20, 'weight' => 1, 'start_date' => date('Y-m-d', strtotime($ayStart . ' +5 weeks'))]);
    $seq2 = insert('exams', ['school_id' => $demo, 'term_id' => $term1, 'assessment_type_id' => $seqType, 'name' => '2nd Sequence', 'max_mark' => 20, 'weight' => 1, 'start_date' => date('Y-m-d', strtotime($ayStart . ' +10 weeks'))]);
    foreach ($classes as $cn => $cid) {
        foreach ($plan as $code => $byClass) {
            $tid = $T[$byClass[$cn]];
            foreach ([$seq1, $seq2] as $ex) {
                if ($ex === $seq2 && !in_array($cn, ['Form 2A', 'Form 4A'], true)) continue;
                foreach ($students[$cn] as $k => $sid) {
                    $base = 9 + (($sid * 7 + $subjects[$code] * 3) % 9);
                    insert('marks', ['school_id' => $demo, 'exam_id' => $ex, 'student_id' => $sid, 'subject_id' => $subjects[$code], 'score' => min(20, round($base + mt_rand(-20, 25) / 10, 2)), 'entered_by' => $tid]);
                }
                $status = $ex === $seq1 ? (in_array($cn, ['Form 2A', 'Form 4A'], true) ? 'published' : ($cn === 'Form 5A' ? 'submitted' : 'approved')) : 'approved';
                insert('result_submissions', ['school_id' => $demo, 'exam_id' => $ex, 'class_id' => $cid, 'subject_id' => $subjects[$code], 'status' => $status, 'submitted_by' => $tid, 'submitted_at' => date('Y-m-d H:i:s', strtotime('-20 days')), 'reviewed_by' => $status !== 'submitted' ? $admin : null, 'reviewed_at' => $status !== 'submitted' ? date('Y-m-d H:i:s', strtotime('-18 days')) : null]);
            }
        }
    }
    require_once EDV_ROOT . '/app/modules/sms/_results_lib.php';
    foreach (['Form 2A', 'Form 4A', 'Form 1A'] as $cn) compute_report_cards($term1, $classes[$cn]);
    q("UPDATE report_cards SET status='published', principal_remark='Keep up the effort.' WHERE class_id IN (?,?)", [$classes['Form 2A'], $classes['Form 4A']]);

    // Lessons & assignments
    insert('lesson_plans', ['school_id' => $demo, 'teacher_id' => $T['tabi'], 'class_id' => $classes['Form 2A'], 'subject_id' => $subjects['MAT'], 'kind' => 'lesson_plan', 'title' => 'Simultaneous linear equations', 'week' => 'Week 9', 'objectives' => 'Solve two linear equations by substitution and elimination.', 'content' => "Introduction (10 min): market problem with oranges and mangoes.\nDevelopment (35 min): substitution method, elimination method, worked examples.\nActivity: pairs solve 4 problems.\nConclusion (10 min): exit ticket.", 'share_with_parents' => 1]);
    insert('lesson_plans', ['school_id' => $demo, 'teacher_id' => $T['ngwa'], 'class_id' => $classes['Form 1A'], 'subject_id' => $subjects['ENG'], 'kind' => 'scheme_of_work', 'title' => 'First term scheme of work — English Language Form 1', 'content' => "Weeks 1-3: Parts of speech\nWeeks 4-6: Tenses\nWeeks 7-9: Paragraph writing\nWeeks 10-12: Comprehension and summary"]);
    $asg = insert('assignments', ['school_id' => $demo, 'teacher_id' => $T['tabi'], 'class_id' => $classes['Form 2A'], 'subject_id' => $subjects['MAT'], 'title' => 'Exercise 4.2 — Linear equations', 'instructions' => 'Solve questions 1 to 10 on page 64. Show all working.', 'due_at' => date('Y-m-d 17:00:00', strtotime('+3 days')), 'max_score' => 20]);
    foreach ($students['Form 2A'] as $k => $sid) insert('submissions', ['school_id' => $demo, 'assignment_id' => $asg, 'student_id' => $sid, 'status' => $k < 4 ? 'submitted' : 'pending', 'submitted_at' => $k < 4 ? date('Y-m-d H:i:s', strtotime('-1 day')) : null]);

    // Finance
    $ft = [];
    foreach ([['Tuition', 'tuition'], ['Registration', 'registration'], ['PTA levy', 'pta'], ['Exam fees', 'exams'], ['School bus', 'transport']] as [$n2, $c]) $ft[$c] = insert('fee_types', ['school_id' => $demo, 'name' => $n2, 'category' => $c]);
    insert('fee_structures', ['school_id' => $demo, 'fee_type_id' => $ft['tuition'], 'term_id' => $term1, 'amount' => 75000, 'due_date' => date('Y-m-d', strtotime($ayStart . ' +6 weeks')), 'installments' => 3]);
    insert('fee_structures', ['school_id' => $demo, 'fee_type_id' => $ft['registration'], 'term_id' => $term1, 'amount' => 10000, 'due_date' => $ayStart]);
    insert('fee_structures', ['school_id' => $demo, 'fee_type_id' => $ft['pta'], 'term_id' => $term1, 'amount' => 5000, 'due_date' => date('Y-m-d', strtotime($ayStart . ' +6 weeks'))]);
    insert('fee_structures', ['school_id' => $demo, 'fee_type_id' => $ft['exams'], 'class_id' => $classes['Form 5A'], 'term_id' => $term1, 'amount' => 15000, 'due_date' => date('Y-m-d', strtotime($ayStart . ' +8 weeks'))]);
    insert('fee_structures', ['school_id' => $demo, 'fee_type_id' => $ft['transport'], 'term_id' => $term1, 'amount' => 30000, 'optional' => 1]);
    $methods = ['cash', 'mtn_momo', 'orange_money', 'bank'];
    foreach ($classes as $cn => $cid) foreach ($students[$cn] as $k => $sid) {
        $total = 90000 + ($cn === 'Form 5A' ? 15000 : 0);
        $inv = insert('invoices', ['school_id' => $demo, 'invoice_no' => next_number('invoice', $demo), 'student_id' => $sid, 'term_id' => $term1, 'issue_date' => $ayStart, 'due_date' => date('Y-m-d', strtotime($ayStart . ' +6 weeks')), 'created_by' => $fin]);
        insert('invoice_items', ['school_id' => $demo, 'invoice_id' => $inv, 'fee_type_id' => $ft['tuition'], 'description' => 'Tuition', 'amount' => 75000]);
        insert('invoice_items', ['school_id' => $demo, 'invoice_id' => $inv, 'fee_type_id' => $ft['registration'], 'description' => 'Registration', 'amount' => 10000]);
        insert('invoice_items', ['school_id' => $demo, 'invoice_id' => $inv, 'fee_type_id' => $ft['pta'], 'description' => 'PTA levy', 'amount' => 5000]);
        if ($cn === 'Form 5A') insert('invoice_items', ['school_id' => $demo, 'invoice_id' => $inv, 'fee_type_id' => $ft['exams'], 'description' => 'Exam fees', 'amount' => 15000]);
        if ($k === 2) insert('invoice_items', ['school_id' => $demo, 'invoice_id' => $inv, 'kind' => 'scholarship', 'description' => 'Merit scholarship', 'amount' => -25000, 'reason' => 'Top of class previous year', 'created_by' => $fin]);
        invoice_recalc($inv);
        $r = ($sid * 13) % 10;
        $paid = $r < 4 ? $total : ($r < 8 ? 50000 : 0);
        if ($k === 2) $paid = min($paid, $total - 25000);
        if ($paid > 0) record_payment(['school_id' => $demo, 'student_id' => $sid, 'invoice_id' => $inv, 'amount' => $paid, 'method' => $methods[$sid % 4], 'reference' => $sid % 4 ? 'TX' . (100000 + $sid) : null, 'payer_name' => 'Parent', 'paid_at' => date('Y-m-d H:i:s', strtotime('-' . (5 + $sid % 40) . ' days')), 'recorded_by' => $fin, 'verified_by' => $fin, 'idempotency_key' => 'SEED-' . $sid]);
    }
    // Give the demo parent an outstanding balance (school bus) so Mobile Money can be tried
    $pInv = (int) val('SELECT id FROM invoices WHERE student_id=? ORDER BY id LIMIT 1', [$students['Form 2A'][0]]);
    insert('invoice_items', ['school_id' => $demo, 'invoice_id' => $pInv, 'fee_type_id' => $ft['transport'], 'description' => 'School bus', 'amount' => 30000, 'created_by' => $fin]);
    invoice_recalc($pInv);
    $sup = insert('suppliers', ['school_id' => $demo, 'name' => 'Librairie du Peuple', 'phone' => '222000111']);
    foreach ([['Supplies', 'Chalk, markers and exercise books', 85000, $sup], ['Utilities', 'ENEO electricity bill', 120000, null], ['Utilities', 'CAMWATER bill', 45000, null], ['Maintenance', 'Roof repair Block B', 250000, null]] as $i => [$c, $desc, $amt, $s]) {
        insert('expenses', ['school_id' => $demo, 'supplier_id' => $s, 'category' => $c, 'description' => $desc, 'amount' => $amt, 'expense_date' => date('Y-m-d', strtotime('-' . (10 + $i * 9) . ' days')), 'method' => 'cash', 'recorded_by' => $fin]);
    }
    foreach ([['Salaries', 30000000], ['Utilities', 2000000], ['Supplies', 1500000], ['Maintenance', 3000000]] as [$c, $a]) insert('budgets', ['school_id' => $demo, 'academic_year_id' => $ay, 'category' => $c, 'amount' => $a, 'status' => $c === 'Maintenance' ? 'draft' : 'approved', 'approved_by' => $c === 'Maintenance' ? null : $owner]);

    // Communications
    insert('announcements', ['school_id' => $demo, 'title' => 'PTA General Assembly', 'body' => "Dear parents,\nThe PTA General Assembly holds on Saturday at 10:00 in the school hall. Your presence is important.\nThe Principal", 'audience' => 'parents', 'created_by' => $admin]);
    insert('announcements', ['school_id' => $demo, 'title' => 'Staff meeting', 'body' => 'All teachers are invited to a staff meeting on Friday at 15:00 in the staff room.', 'audience' => 'staff', 'created_by' => $admin]);
    insert('calendar_events', ['school_id' => $demo, 'title' => 'Second sequence examinations', 'type' => 'exam', 'start_date' => date('Y-m-d', strtotime('+10 days')), 'end_date' => date('Y-m-d', strtotime('+14 days')), 'audience' => 'all', 'created_by' => $admin]);
    insert('calendar_events', ['school_id' => $demo, 'title' => 'Youth Day holiday', 'type' => 'holiday', 'start_date' => date('Y') . '-02-11', 'audience' => 'all', 'created_by' => $admin]);
    $conv = insert('conversations', ['school_id' => $demo, 'subject' => 'Ndi’s progress in Mathematics', 'student_id' => $students['Form 2A'][0], 'created_by' => $parent]);
    insert('conversation_members', ['conversation_id' => $conv, 'user_id' => $parent, 'last_read_at' => date('Y-m-d H:i:s')]);
    insert('conversation_members', ['conversation_id' => $conv, 'user_id' => $T['tabi']]);
    insert('messages', ['conversation_id' => $conv, 'user_id' => $parent, 'body' => 'Good morning Sir, how can I help my child improve in Mathematics?']);
    return ['school' => $demo, 'T' => $T, 'ayStart' => $ayStart, 'admin' => $admin];
}

/** CREDORA Connect & Careers demo content, linked to the demo college. */
function edv_seed_connect(int $demo, array $T, string $ayStart, string $pw): void
{
    // ------------------------------------------------------------------ CREDORA Connect
    $pu = function (string $type, string $name, string $email, array $profile = []) use ($pw) {
        $id = insert('platform_users', ['type' => $type, 'name' => $name, 'email' => $email, 'password_hash' => $pw, 'email_verified' => 1, 'phone' => $profile['phone'] ?? null]);
        if ($type === 'teacher') insert('teacher_profiles', ['user_id' => $id, 'setup_completed_at' => date('Y-m-d H:i:s'), 'headline' => $profile['headline'] ?? null, 'bio' => $profile['bio'] ?? null, 'city' => $profile['city'] ?? 'Yaoundé', 'country' => 'Cameroon', 'subjects' => $profile['subjects'] ?? null, 'levels' => $profile['levels'] ?? 'Secondary', 'experience_years' => $profile['exp'] ?? null, 'employment_status' => $profile['status'] ?? 'employed', 'open_to_work' => $profile['otw'] ?? 0, 'visibility' => json_encode(['public_email' => 'connections', 'public_phone' => 'private'])]);
        return $id;
    };
    $tabiC = $pu('teacher', 'Emmanuel Tabi', 'tabi@connect.cm', ['headline' => 'Mathematics teacher · GCE O/A Level examiner', 'bio' => 'I teach Mathematics at secondary level and love making algebra concrete with everyday market examples. Examiner for GCE O Level Mathematics.', 'subjects' => 'Mathematics, Further Mathematics', 'exp' => 9, 'phone' => '678000010']);
    $graceC = $pu('teacher', 'Grace Ngwa', 'grace@connect.cm', ['headline' => 'English Language teacher', 'bio' => 'English Language teacher passionate about reading clubs and writing workshops for young learners.', 'subjects' => 'English Language', 'exp' => 6]);
    $aminaC = $pu('teacher', 'Amina Bello', 'amina@connect.cm', ['headline' => 'Physics teacher · open to new opportunities', 'bio' => 'Physics teacher with six years of experience in public secondary schools in the Far North and Centre regions.', 'subjects' => 'Physics, Chemistry', 'city' => 'Garoua', 'exp' => 6, 'status' => 'seeking', 'otw' => 1]);
    $ericC = $pu('teacher', 'Eric Nchang', 'eric@connect.cm', ['headline' => 'Computer Science & ICT teacher', 'subjects' => 'Computer Science, ICT', 'city' => 'Bamenda', 'exp' => 4, 'status' => 'seeking', 'otw' => 1]);
    $soniaC = $pu('teacher', 'Sonia Mvondo', 'sonia@connect.cm', ['headline' => 'Professeure de Français', 'bio' => 'Professeure de français au lycée, animatrice d’un club de lecture.', 'subjects' => 'French', 'city' => 'Douala', 'exp' => 11]);
    $paulC = $pu('teacher', 'Paul Ewang', 'paul@connect.cm', ['headline' => 'Literature in English · A Level', 'subjects' => 'Literature in English, English Language', 'city' => 'Buea', 'exp' => 13]);
    foreach ([[$tabiC, 'education', 'B.Sc Mathematics', 'University of Buea', '2011-10-01', '2014-07-01'], [$tabiC, 'education', 'DIPES II Mathematics', 'ENS Yaoundé', '2014-10-01', '2016-07-01'], [$tabiC, 'certification', 'GCE Board Examiner — O Level Mathematics', 'Cameroon GCE Board', '2019-06-01', null], [$tabiC, 'skill', 'Algebra', null, null, null], [$tabiC, 'skill', 'Exam preparation', null, null, null], [$tabiC, 'skill', 'GeoGebra', null, null, null], [$tabiC, 'language', 'English', null, null, null], [$tabiC, 'language', 'French', null, null, null], [$tabiC, 'achievement', '92% GCE O Level Mathematics pass rate (Form 5, 2024)', null, '2024-08-01', null],
        [$aminaC, 'education', 'B.Sc Physics', 'University of Maroua', '2012-10-01', '2015-07-01'], [$aminaC, 'experience', 'Physics teacher', 'GBHS Garoua', '2018-09-01', null], [$aminaC, 'skill', 'Laboratory practicals', null, null, null], [$aminaC, 'skill', 'Physics', null, null, null], [$aminaC, 'skill', 'Classroom management', null, null, null], [$aminaC, 'language', 'French', null, null, null], [$aminaC, 'language', 'English', null, null, null],
        [$ericC, 'education', 'HND Software Engineering', 'HIBMAT Bamenda', '2016-10-01', '2018-07-01'], [$ericC, 'skill', 'Python', null, null, null], [$ericC, 'skill', 'Networking', null, null, null], [$ericC, 'experience', 'ICT teacher (part time)', 'CCAS Kumba', '2020-09-01', '2023-06-30']] as [$u, $sec, $title, $org, $s, $e]) {
        insert('profile_items', ['user_id' => $u, 'section' => $sec, 'title' => $title, 'organization' => $org, 'start_date' => $s, 'end_date' => $e, 'is_current' => $e === null && in_array($sec, ['experience'], true) ? 1 : 0]);
    }
    // Tabi's Connect account is already linked to his DEMO teacher account (My School)
    require_once EDV_ROOT . '/app/modules/oidc/_lib.php';
    native_idp_sync();
    $idpDemo = (int) val('SELECT id FROM school_identity_providers WHERE school_id=?', [$demo]);
    insert('sso_grants', ['school_id' => $demo, 'user_id' => $T['tabi'], 'platform_user_id' => $tabiC]);
    $link = insert('teacher_school_links', ['platform_user_id' => $tabiC, 'idp_id' => $idpDemo, 'school_subject' => 'u' . $T['tabi'], 'school_role' => 'teacher']);
    insert('integration_events', ['link_id' => $link, 'idp_id' => $idpDemo, 'platform_user_id' => $tabiC, 'event' => 'link', 'detail' => 'demo seed']);
    insert('profile_items', ['user_id' => $tabiC, 'section' => 'experience', 'title' => 'Mathematics teacher', 'organization' => 'CREDORA Demo College', 'start_date' => $ayStart, 'is_current' => 1, 'verified' => 1, 'verified_school_id' => $demo]);
    insert('profile_items', ['user_id' => $graceC, 'section' => 'experience', 'title' => 'English teacher', 'organization' => 'CREDORA Demo College', 'start_date' => $ayStart, 'is_current' => 1]);

    // Institutions
    $recruit = $pu('institution', 'CREDORA Demo College', 'recruit@demo.cm');
    $page1 = insert('institution_pages', ['owner_id' => $recruit, 'school_id' => $demo, 'name' => 'CREDORA Demo College', 'slug' => 'credora-demo-college', 'description' => 'A bilingual secondary school in Bastos, Yaoundé, committed to academic excellence and character formation.', 'type' => 'Private bilingual', 'levels' => 'Secondary (Forms 1–5), High School', 'subjects' => 'Sciences, Languages, Humanities', 'city' => 'Yaoundé', 'website' => 'https://demo.credora.cm', 'email' => 'recruit@demo.cm', 'phone' => '+237 670 000 000', 'verification' => 'verified', 'plan_code' => 'recruiter_pack', 'plan_expires' => date('Y-m-d', strtotime('+80 days'))]);
    insert('institution_managers', ['page_id' => $page1, 'user_id' => $recruit, 'role' => 'owner']);
    insert('verification_cases', ['page_id' => $page1, 'submitted_by' => $recruit, 'evidence' => 'MINESEC authorisation and phone confirmation.', 'status' => 'approved']);
    $bfa = $pu('institution', 'Bright Future Academy', 'hr@brightfuture.cm');
    $page2 = insert('institution_pages', ['owner_id' => $bfa, 'name' => 'Bright Future Academy', 'slug' => 'bright-future-academy', 'description' => 'Mission secondary school in Buea.', 'type' => 'Mission', 'city' => 'Buea', 'verification' => 'verified']);
    insert('institution_managers', ['page_id' => $page2, 'user_id' => $bfa, 'role' => 'owner']);
    $hor = $pu('institution', 'Horizon International School', 'admin@horizon.cm');
    $page3 = insert('institution_pages', ['owner_id' => $hor, 'name' => 'Horizon International School', 'slug' => 'horizon-international-school', 'city' => 'Douala', 'verification' => 'pending']);
    insert('institution_managers', ['page_id' => $page3, 'user_id' => $hor, 'role' => 'owner']);
    insert('verification_cases', ['page_id' => $page3, 'submitted_by' => $hor, 'evidence' => 'Authorisation N° 123/MINESEC/2021. Contact: principal 699 00 11 22.']);
    $jobs = [];
    foreach ([[$page1, $recruit, 'Physics Teacher (Forms 3–5)', 'Yaoundé', 'Physics', 'Secondary', 3, 'Physics, Laboratory practicals, Classroom management', 200000, 260000, 'B.Sc Physics; DIPES II is an advantage.', 1],
        [$page1, $recruit, 'Computer Science Teacher', 'Yaoundé', 'Computer Science', 'Secondary', 2, 'Python, Networking', 180000, 230000, 'Degree or HND in Computer Science.', 0],
        [$page2, $bfa, 'Literature in English Teacher (A Level)', 'Buea', 'Literature in English', 'High School', 5, 'Literary criticism, Exam preparation', null, null, 'M.A or B.A Literature in English.', 0],
        [$page2, $bfa, 'French Teacher', 'Buea', 'French', 'Secondary', 2, 'French grammar', 150000, 190000, 'Licence or DIPES in French.', 0]] as [$pg, $by, $title, $city, $subj, $lvl, $exp, $skills, $smin, $smax, $qual, $feat]) {
        $jobs[] = insert('jobs', ['page_id' => $pg, 'posted_by' => $by, 'title' => $title, 'city' => $city, 'subject' => $subj, 'level' => $lvl, 'experience_years' => $exp, 'skills' => $skills, 'salary_min' => $smin, 'salary_max' => $smax, 'qualifications' => $qual, 'description' => "We are recruiting a dedicated $subj teacher to join our team for the current academic year.", 'responsibilities' => "Plan and deliver lessons\nAssess learners and report progress\nTake part in departmental meetings", 'instructions' => 'Apply through CREDORA with your CV and certificates.', 'deadline' => date('Y-m-d', strtotime('+30 days')), 'status' => 'published', 'featured_until' => $feat ? date('Y-m-d', strtotime('+20 days')) : null]);
    }
    foreach ([[$jobs[0], $aminaC, 'shortlisted'], [$jobs[1], $ericC, 'under_review'], [$jobs[2], $paulC, 'interview']] as [$j, $u, $stage]) {
        $ap = insert('applications', ['job_id' => $j, 'user_id' => $u, 'cv_kind' => 'profile', 'cover_letter' => 'Please find my application for this position. My profile details my experience and qualifications.', 'stage' => $stage]);
        $prev = null;
        foreach (array_slice(['submitted', 'received', 'under_review', 'shortlisted', 'interview'], 0, array_search($stage, ['submitted', 'received', 'under_review', 'shortlisted', 'interview'], true) + 1) as $i => $s) {
            insert('application_stage_history', ['application_id' => $ap, 'from_stage' => $prev, 'to_stage' => $s, 'changed_by' => $s === 'submitted' ? $u : null, 'created_at' => date('Y-m-d H:i:s', strtotime('-' . (8 - $i) . ' days'))]);
            $prev = $s;
        }
        if ($stage === 'interview') insert('interviews', ['application_id' => $ap, 'scheduled_at' => date('Y-m-d 10:00:00', strtotime('+4 days')), 'mode' => 'in_person', 'location' => 'Principal’s office, Buea']);
    }
    insert('job_alerts', ['user_id' => $aminaC, 'subject' => 'Physics']);

    // Network & social
    foreach ([[$tabiC, $graceC], [$tabiC, $aminaC], [$graceC, $paulC], [$soniaC, $graceC], [$ericC, $tabiC]] as [$a, $b]) {
        insert('connection_requests', ['from_id' => $a, 'to_id' => $b, 'status' => 'accepted', 'responded_at' => date('Y-m-d H:i:s')]);
        q('INSERT IGNORE INTO follows (follower_id, followee_id) VALUES (?,?),(?,?)', [$a, $b, $b, $a]);
    }
    insert('connection_requests', ['from_id' => $paulC, 'to_id' => $tabiC, 'message' => 'Hello Emmanuel, let us connect — I mark A Level papers too.']);
    require_once EDV_ROOT . '/app/modules/connect/_lib.php';
    $posts = [
        [$tabiC, 'text', "Today Form 2 discovered simultaneous equations by pricing oranges and mangoes at Mokolo market. Real-life contexts change everything! #Mathematics #Pedagogy"],
        [$graceC, 'discussion', "How do you build a reading culture when books are scarce? Our class library started with 12 donated novels. Ideas welcome! #Reading #EnglishLanguage"],
        [$aminaC, 'achievement', "Proud: my Upper Sixth students built a working electroscope from recycled materials for the regional science fair. #Physics #STEM"],
        [$soniaC, 'text', "Club de lecture : cette semaine nous avons lu « Une vie de boy ». Les élèves ont adoré le débat ! #Français #Lecture"],
        [$recruit, 'text', "We are hiring! Physics and Computer Science teachers — apply directly on CREDORA Careers. #Jobs #Teaching"],
    ];
    $pids = [];
    foreach ($posts as $i => [$u, $kind, $body]) {
        $pids[] = $id = insert('posts', ['user_id' => $u, 'kind' => $kind, 'body' => $body, 'created_at' => date('Y-m-d H:i:s', strtotime('-' . (30 - $i * 5) . ' hours'))]);
        save_hashtags($id, $body);
    }
    $poll = insert('posts', ['user_id' => $paulC, 'kind' => 'poll', 'body' => 'Which A Level Literature text do your students find most challenging?']);
    foreach (['Hamlet', 'Things Fall Apart', 'The Lion and the Jewel', 'Poetry anthology'] as $o) insert('poll_options', ['post_id' => $poll, 'label' => $o]);
    foreach ([[$pids[0], $graceC, 'celebrate'], [$pids[0], $aminaC, 'insightful'], [$pids[1], $tabiC, 'support'], [$pids[2], $tabiC, 'celebrate'], [$pids[2], $ericC, 'like']] as [$p, $u, $t]) insert('reactions', ['post_id' => $p, 'user_id' => $u, 'type' => $t]);
    insert('comments', ['post_id' => $pids[0], 'user_id' => $graceC, 'body' => 'Brilliant idea! I will try a similar approach with word problems.']);
    insert('comments', ['post_id' => $pids[1], 'user_id' => $paulC, 'body' => 'Start a book exchange with parents — it worked in Buea.']);
    insert('stories', ['user_id' => $graceC, 'kind' => 'text', 'caption' => 'Reading club day! 📚', 'bg_color' => '#0E9F8F', 'expires_at' => date('Y-m-d H:i:s', strtotime('+20 hours'))]);
    insert('stories', ['user_id' => $tabiC, 'kind' => 'text', 'caption' => 'Mock exam marking done ✅', 'bg_color' => '#3B3FD8', 'expires_at' => date('Y-m-d H:i:s', strtotime('+10 hours'))]);
    $g1 = insert('communities', ['name' => 'Mathematics Teachers Cameroon', 'slug' => 'mathematics-teachers-cameroon', 'description' => 'Share lesson ideas, past papers and marking tips for Mathematics.', 'privacy' => 'public', 'category' => 'subject', 'tag' => 'Mathematics', 'owner_id' => $tabiC]);
    $g2 = insert('communities', ['name' => 'GCE Literature Circle', 'slug' => 'gce-literature-circle', 'description' => 'A Level Literature teachers — texts, criticism and exam preparation.', 'privacy' => 'private', 'category' => 'subject', 'tag' => 'Literature', 'owner_id' => $paulC]);
    foreach ([[$g1, $tabiC, 'owner'], [$g1, $ericC, 'member'], [$g1, $aminaC, 'member'], [$g2, $paulC, 'owner'], [$g2, $graceC, 'moderator']] as [$g, $u, $r]) insert('community_members', ['community_id' => $g, 'user_id' => $u, 'role' => $r]);
    $gp = insert('posts', ['user_id' => $tabiC, 'group_id' => $g1, 'kind' => 'discussion', 'body' => 'Share your favourite way to introduce quadratic equations.']);
    // Resources (files are small text placeholders)
    $dir = EDV_ROOT . '/storage/uploads/resources/demo';
    if (!is_dir($dir)) mkdir($dir, 0775, true);
    foreach ([[$tabiC, 'Form 2 Linear equations worksheet', 'worksheet', 'Mathematics', 'Form 2', 0, 'cc_by'], [$paulC, 'Hamlet — key themes revision notes', 'notes', 'Literature in English', 'Upper Sixth', 1500, 'all_rights'], [$graceC, 'Paragraph writing scheme of work', 'scheme_of_work', 'English Language', 'Form 1', 0, 'cc_by_sa'], [$soniaC, 'Fiche : le passé composé', 'lesson_plan', 'French', '6ème', 0, 'cc_by_nc']] as $i => [$u, $title, $type, $subj, $lvl, $price, $lic]) {
        $f = 'resources/demo/resource' . ($i + 1) . '.txt';
        file_put_contents(EDV_ROOT . '/storage/uploads/' . $f, $title . "\n\nDemo resource file generated by the CREDORA installer.\n");
        insert('educational_resources', ['user_id' => $u, 'title' => $title, 'description' => 'Ready-to-use ' . str_replace('_', ' ', $type) . ' for ' . $lvl . '.', 'type' => $type, 'subject' => $subj, 'level' => $lvl, 'language' => $subj === 'French' ? 'fr' : 'en', 'curriculum' => 'GCE', 'license' => $lic, 'price' => $price, 'file_path' => $f, 'file_mime' => 'text/plain', 'downloads' => 10 + $i * 7]);
    }
    if ($paulC) update('platform_users', ['plan_code' => 'connect_pro', 'plan_expires' => date('Y-m-d', strtotime('+25 days'))], 'id=?', [$paulC]);
    $ev = insert('events', ['organizer_id' => $recruit, 'page_id' => $page1, 'title' => 'Workshop: Formative assessment that works', 'kind' => 'workshop', 'description' => 'A practical half-day workshop on exit tickets, peer assessment and feedback.', 'starts_at' => date('Y-m-d 09:00:00', strtotime('+12 days')), 'ends_at' => date('Y-m-d 13:00:00', strtotime('+12 days')), 'venue' => 'CREDORA Demo College hall, Bastos', 'capacity' => 60, 'eligibility' => 'Secondary school teachers', 'sponsored' => 1]);
    insert('event_registrations', ['event_id' => $ev, 'user_id' => $graceC]);
    insert('events', ['organizer_id' => $tabiC, 'title' => 'Webinar: GeoGebra for Form 4', 'kind' => 'webinar', 'description' => 'Online session for Mathematics teachers.', 'starts_at' => date('Y-m-d 18:00:00', strtotime('+5 days')), 'meeting_link' => 'https://meet.example.org/eduvora-geogebra']);
    insert('content_reports', ['reporter_id' => $graceC, 'target_type' => 'post', 'target_id' => $gp, 'reason' => 'other', 'details' => 'Demo report for the moderation queue.']);
}
