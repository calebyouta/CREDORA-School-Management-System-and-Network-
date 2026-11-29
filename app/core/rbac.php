<?php
/**
 * RBAC + tenant scope + ownership checks (SRS 4.3, 4.4, 14.2).
 * Access is denied by default; every check runs server-side.
 */

const SMS_ROLES = ['admin', 'owner', 'finance', 'parent', 'teacher'];

function role_label(string $r): string
{
    return t(['admin' => 'School Administrator', 'owner' => 'School Owner', 'finance' => 'Finance', 'parent' => 'Parent', 'teacher' => 'Teacher'][$r] ?? $r);
}

/** Permission matrix. Each permission lists the roles that hold it by default. */
function permission_matrix(): array
{
    return [
        'students.view'        => ['admin', 'owner', 'finance'],
        'students.manage'      => ['admin'],
        'admissions.manage'    => ['admin'],
        'guardians.verify'     => ['admin'],
        'staff.view'           => ['admin', 'owner'],
        'staff.manage'         => ['admin'],
        'users.manage'         => ['admin'],
        'academic.manage'      => ['admin'],
        'academic.view'        => ['admin', 'owner', 'finance', 'teacher'],
        'timetable.manage'     => ['admin'],
        'timetable.view'       => ['admin', 'owner', 'teacher', 'parent'],
        'attendance.take'      => ['teacher', 'admin'],
        'attendance.manage'    => ['admin'],
        'attendance.reports'   => ['admin', 'owner'],
        'calendar.manage'      => ['admin'],
        'lessons.manage'       => ['teacher'],
        'lessons.view'         => ['admin', 'owner'],
        'assignments.manage'   => ['teacher'],
        'exams.manage'         => ['admin'],
        'marks.enter'          => ['teacher'],
        'results.approve'      => ['admin'],
        'results.analytics'    => ['admin', 'owner'],
        'finance.manage'       => ['finance'],
        'finance.view'         => ['finance', 'owner'],
        'finance.oversight'    => ['admin', 'owner', 'finance'],
        'finance.approve'      => ['owner'],
        'payroll.manage'       => ['finance'],
        'payroll.approve'      => ['owner'],
        'budgets.manage'       => ['finance', 'owner'],
        'budgets.approve'      => ['owner'],
        'comms.announce'       => ['admin', 'owner', 'finance'],
        'reports.view'         => ['admin', 'owner', 'finance'],
        'audit.view'           => ['admin', 'owner'],
        'settings.manage'      => ['admin'],
        'sso.manage'           => ['admin'],
        'leave.request'        => ['teacher'],
        'leave.approve'        => ['admin'],
        'governance.view'      => ['owner'],
        'operations.manage'    => ['admin', 'finance'],
        'operations.view'      => ['admin', 'finance', 'owner'],
    ];
}

function user_grants(int $userId): array
{
    static $cache = [];
    if (!isset($cache[$userId])) $cache[$userId] = array_column(all('SELECT perm FROM user_permissions WHERE user_id=?', [$userId]), 'perm');
    return $cache[$userId];
}

function can(string $perm): bool
{
    $r = role();
    if (!$r) return false;
    $m = permission_matrix();
    if (in_array($r, $m[$perm] ?? [], true)) return true;
    // Explicit grants (e.g. owner granted finance editing). SSO sessions never receive grants.
    if (!empty($_SESSION['sms_via_sso'])) return false;
    return in_array($perm, user_grants(uid()), true);
}

function require_perm(string $perm): void
{
    require_sms();
    if (!can($perm)) {
        audit('security.permission_denied', 'permission', $perm, 'denied', ['role' => role(), 'route' => get('r')]);
        abort(403, t('You do not have permission for this action.'));
    }
}

/**
 * Tenant-scoped fetch. If the id exists in another tenant this is treated as an IDOR attempt:
 * denied and logged as a security event (AC-012).
 */
function tfind(string $table, $id): array
{
    $row = one('SELECT * FROM ' . qi($table) . ' WHERE id=? AND school_id=?', [(int)$id, sid()]);
    if (!$row) {
        $exists = one('SELECT school_id FROM ' . qi($table) . ' WHERE id=?', [(int)$id]);
        if ($exists) {
            audit('security.cross_tenant_access', $table, $id, 'denied', ['owner_school' => $exists['school_id']]);
        }
        abort(404, t('Record not found.'));
    }
    return $row;
}

/** Active teacher assignments for current teacher (date-stamped, SMS-FR-023). */
function teacher_assignments(?int $teacherId = null): array
{
    $tid = $teacherId ?? uid();
    return all("SELECT ta.*, c.name AS class_name, s.name AS subject_name FROM teacher_assignments ta
        JOIN classes c ON c.id=ta.class_id JOIN subjects s ON s.id=ta.subject_id
        WHERE ta.school_id=? AND ta.teacher_id=? AND ta.start_date <= CURDATE() AND (ta.end_date IS NULL OR ta.end_date >= CURDATE())
        ORDER BY c.name, s.name", [sid(), $tid]);
}

function teacher_class_ids(?int $teacherId = null): array
{
    return array_values(array_unique(array_map('intval', array_column(teacher_assignments($teacherId), 'class_id'))));
}

function teacher_has(int $classId, ?int $subjectId = null): bool
{
    foreach (teacher_assignments() as $a) {
        if ((int)$a['class_id'] === $classId && ($subjectId === null || (int)$a['subject_id'] === $subjectId)) return true;
    }
    return false;
}

/** Verified children of the current parent (SMS-FR-091). */
function parent_child_ids(?int $parentId = null): array
{
    return array_map('intval', array_column(all('SELECT student_id FROM student_guardians WHERE school_id=? AND user_id=? AND verified=1', [sid(), $parentId ?? uid()]), 'student_id'));
}

/** Can the current user see this student? Checks tenant + role + assignment/ownership. */
function can_see_student(array $student): bool
{
    if ((int)$student['school_id'] !== sid()) return false;
    switch (role()) {
        case 'admin': case 'owner': case 'finance': return true;
        case 'teacher': return $student['class_id'] && in_array((int)$student['class_id'], teacher_class_ids(), true);
        case 'parent': return in_array((int)$student['id'], parent_child_ids(), true);
    }
    return false;
}

function guard_student(int $studentId): array
{
    $s = tfind('students', $studentId);
    if (!can_see_student($s)) {
        audit('security.student_access_denied', 'student', $studentId, 'denied', ['role' => role()]);
        abort(403, t('You cannot access this student.'));
    }
    return $s;
}

function current_term(): ?array
{
    static $t = false;
    if ($t === false) $t = one('SELECT * FROM terms WHERE school_id=? ORDER BY is_current DESC, start_date DESC LIMIT 1', [sid()]);
    return $t;
}

function current_year(): ?array
{
    static $y = false;
    if ($y === false) $y = one('SELECT * FROM academic_years WHERE school_id=? ORDER BY is_current DESC, start_date DESC LIMIT 1', [sid()]);
    return $y;
}

function classes_list(): array
{
    return pairs('SELECT id, name FROM classes WHERE school_id=? ORDER BY name', [sid()]);
}

function subjects_list(): array
{
    return pairs('SELECT id, name FROM subjects WHERE school_id=? ORDER BY name', [sid()]);
}

function teachers_list(): array
{
    return pairs("SELECT u.id, u.name FROM users u JOIN user_roles r ON r.user_id=u.id AND r.role='teacher' WHERE u.school_id=? AND u.status='active' ORDER BY u.name", [sid()]);
}

function terms_list(): array
{
    return pairs('SELECT t.id, CONCAT(y.name, " — ", t.name) FROM terms t JOIN academic_years y ON y.id=t.academic_year_id WHERE t.school_id=? ORDER BY t.start_date DESC', [sid()]);
}
