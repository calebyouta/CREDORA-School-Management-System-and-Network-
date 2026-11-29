<?php
/** Shared student helpers (admission numbers, duplicates, enrolment, parent linking). */

function next_admission_no(): string
{
    $s = school();
    $year = date('Y');
    $prefix = strtr($s['admission_format'], ['{CODE}' => $s['code'], '{YEAR}' => $year, '{SEQ}' => '']);
    $n = (int) val('SELECT COUNT(*) FROM students WHERE school_id=? AND admission_no LIKE ?', [sid(), $prefix . '%']);
    do {
        $n++;
        $no = strtr($s['admission_format'], ['{CODE}' => $s['code'], '{YEAR}' => $year, '{SEQ}' => sprintf('%04d', $n)]);
    } while (val('SELECT 1 FROM students WHERE school_id=? AND admission_no=?', [sid(), $no]));
    return $no;
}

function find_duplicates(string $first, string $last, ?string $dob, int $exceptId = 0): array
{
    return all("SELECT s.*, c.name cname FROM students s LEFT JOIN classes c ON c.id=s.class_id WHERE s.school_id=? AND s.id<>? AND ((LOWER(s.first_name)=LOWER(?) AND LOWER(s.last_name)=LOWER(?)) OR (s.dob IS NOT NULL AND s.dob=? AND (LOWER(s.last_name)=LOWER(?) OR LOWER(s.first_name)=LOWER(?))))", [sid(), $exceptId, $first, $last, $dob ?: '1000-01-01', $last, $first]);
}

function create_student(array $d): int
{
    $d['school_id'] = sid();
    $d['admission_no'] = $d['admission_no'] ?: next_admission_no();
    return tx(function () use ($d) {
        $id = insert('students', $d);
        insert('enrolments', ['school_id' => sid(), 'student_id' => $id, 'academic_year_id' => current_year()['id'] ?? null, 'class_id' => $d['class_id'] ?? null, 'action' => 'enrol', 'created_by' => uid()]);
        audit('students.create', 'student', $id, 'success', ['admission_no' => $d['admission_no']]);
        return $id;
    });
}

/** Link (or create) a parent account and attach to a student. */
function link_parent(int $studentId, string $name, string $email, string $phone, string $relationship, bool $verify): array
{
    $email = strtolower(trim($email));
    $u = one('SELECT * FROM users WHERE school_id=? AND email=?', [sid(), $email]);
    $tmp = null;
    if (!$u) {
        $tmp = 'Edv' . random_int(100000, 999999) . 'x';
        $uid = insert('users', ['school_id' => sid(), 'name' => $name, 'email' => $email, 'phone' => $phone, 'password_hash' => hash_password($tmp)]);
        insert('user_roles', ['user_id' => $uid, 'role' => 'parent']);
        $u = one('SELECT * FROM users WHERE id=?', [$uid]);
        $s = school();
        send_email($email, t('Your CREDORA parent account'), t('An CREDORA parent account was created for you by :s.', ['s' => $s['name']]) . "\n" . t('Email') . ": $email\n" . t('Temporary password') . ": $tmp\n" . base_url(url('sms/auth')) . "\n" . t('Please change your password after signing in.'));
    } elseif (!in_array('parent', sms_roles_for((int)$u['id']), true)) {
        q('INSERT IGNORE INTO user_roles (user_id, role) VALUES (?, "parent")', [$u['id']]);
    }
    q('INSERT INTO student_guardians (school_id, student_id, user_id, relationship, verified, verified_by, verified_at) VALUES (?,?,?,?,?,?,?) ON DUPLICATE KEY UPDATE relationship=VALUES(relationship)',
        [sid(), $studentId, $u['id'], $relationship ?: 'Parent', $verify ? 1 : 0, $verify ? uid() : null, $verify ? date('Y-m-d H:i:s') : null]);
    audit('guardians.link', 'student', $studentId, 'success', ['parent' => $u['id'], 'verified' => $verify]);
    return [$u, $tmp];
}

/** Enrol an approved admission as a student (SMS-FR-010/011). */
function enrol_from_admission(array $ad, ?int $classId): int
{
    if ($classId) tfind('classes', $classId);
    $stId = create_student(['first_name' => $ad['first_name'], 'last_name' => $ad['last_name'], 'gender' => $ad['gender'], 'dob' => $ad['dob'], 'class_id' => $classId, 'admission_no' => '']);
    update('admissions', ['status' => 'enrolled', 'student_id' => $stId], 'id=?', [$ad['id']]);
    if ($ad['guardian_email']) link_parent($stId, $ad['guardian_name'] ?: 'Parent', $ad['guardian_email'], (string)$ad['guardian_phone'], 'Parent', true);
    audit('admissions.enrolled', 'admission', $ad['id'], 'success', ['student' => $stId]);
    return $stId;
}
