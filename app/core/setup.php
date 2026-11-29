<?php
/**
 * First-login school setup. A new school must complete the required steps (profile, academic year & terms,
 * classes, subjects & curriculum, grading) before the rest of the school system opens. Status is computed
 * from the data itself, so schools that already have these records are never interrupted.
 */

/** Modules an administrator may use while setup is incomplete. */
const SETUP_OPEN_MODULES = ['setup', 'academic', 'settings', 'profile', 'auth', 'staff', 'students', 'finance', 'notifications', 'messages', 'documents'];

function setup_steps(?int $schoolId = null): array
{
    $sid = $schoolId ?? sid();
    $s = one('SELECT * FROM schools WHERE id=?', [$sid]);
    $c = fn(string $sql) => (int) val($sql, [$sid]);
    $year = one('SELECT * FROM academic_years WHERE school_id=? AND is_current=1 LIMIT 1', [$sid]);
    return [
        'profile' => ['title' => 'School profile', 'icon' => 'building', 'required' => true,
            'desc' => 'Name, address, phone, sub-system and language — they appear on every report card, receipt and ID card.',
            'done' => trim((string)$s['address']) !== '' && trim((string)$s['phone']) !== ''],
        'year' => ['title' => 'Academic year & terms', 'icon' => 'calendar-range', 'required' => true,
            'desc' => 'The current school year and its terms. Sequences, report cards and fees are organised by term.',
            'done' => $year && (int) val('SELECT COUNT(*) FROM terms WHERE academic_year_id=?', [$year['id']]) > 0,
            'info' => $year ? $year['name'] . ' · ' . (int) val('SELECT COUNT(*) FROM terms WHERE academic_year_id=?', [$year['id']]) . ' ' . t('term(s)') : ''],
        'classes' => ['title' => 'Classes', 'icon' => 'diagram-3', 'required' => true,
            'desc' => 'Your levels and classes (e.g. Form 1A, Form 1B … Upper Sixth, or 6ème A … Terminale).',
            'done' => $c('SELECT COUNT(*) FROM classes WHERE school_id=?') > 0, 'info' => $c('SELECT COUNT(*) FROM classes WHERE school_id=?') . ' ' . t('class(es)')],
        'subjects' => ['title' => 'Subjects & curriculum', 'icon' => 'journal-bookmark', 'required' => true,
            'desc' => 'Subjects with their coefficients, and which subjects each class takes.',
            'done' => $c('SELECT COUNT(*) FROM subjects WHERE school_id=?') > 0 && $c('SELECT COUNT(*) FROM class_subjects WHERE school_id=?') > 0,
            'info' => $c('SELECT COUNT(*) FROM subjects WHERE school_id=?') . ' ' . t('subject(s)') . ' · ' . $c('SELECT COUNT(*) FROM class_subjects WHERE school_id=?') . ' ' . t('class assignments')],
        'grading' => ['title' => 'Grading & assessment', 'icon' => 'award', 'required' => true,
            'desc' => 'Marks out of 20, the pass mark, grade bands and the assessment type used for sequences.',
            'done' => $c('SELECT COUNT(*) FROM grading_scales WHERE school_id=?') > 0 && $c('SELECT COUNT(*) FROM assessment_types WHERE school_id=?') > 0],
        'periods' => ['title' => 'Bell schedule', 'icon' => 'clock', 'required' => false,
            'desc' => 'Daily periods and breaks — needed to generate the timetable.',
            'done' => $c('SELECT COUNT(*) FROM periods WHERE school_id=?') > 0],
        'staff' => ['title' => 'Staff & teachers', 'icon' => 'person-badge', 'required' => false, 'link' => url('sms/staff', ['a' => 'form']),
            'desc' => 'Add teachers, the bursar and other staff, then assign teachers to classes and subjects.',
            'done' => (int) val("SELECT COUNT(*) FROM users u JOIN user_roles r ON r.user_id=u.id AND r.role='teacher' WHERE u.school_id=?", [$sid]) > 0],
        'fees' => ['title' => 'Fees', 'icon' => 'cash-coin', 'required' => false, 'link' => url('sms/finance', ['a' => 'fees']),
            'desc' => 'Fee types and amounts per term (tuition, registration, PTA…), so invoices can be issued.',
            'done' => $c('SELECT COUNT(*) FROM fee_structures WHERE school_id=?') > 0],
        'students' => ['title' => 'Students', 'icon' => 'people', 'required' => false, 'link' => url('sms/students'),
            'desc' => 'Enrol students one by one or import them from a spreadsheet (CSV).',
            'done' => $c('SELECT COUNT(*) FROM students WHERE school_id=?') > 0],
    ];
}

function setup_complete(): bool
{
    static $done = null;
    if ($done === null) $done = !array_filter(setup_steps(), fn($st) => $st['required'] && !$st['done']);
    return $done;
}

/** Keep administrators on the setup checklist until the required steps are complete. */
function setup_gate(string $module): void
{
    if (!sms_user() || in_array($module, SETUP_OPEN_MODULES, true) || setup_complete()) return;
    redirect(url('sms/setup'));
}

/**
 * Build the school day: N lessons of L minutes from a start time, with a short break and a long break.
 * Existing timetables use the old periods, so replacing them requires $reset (clears timetables, availability and substitutions).
 * Returns null on success or an error message.
 */
function setup_bell_schedule(int $sid, array $o, bool $reset = false): ?string
{
    $start = preg_match('/^\d{2}:\d{2}$/', (string)($o['start'] ?? '')) ? $o['start'] : null;
    $len = (int)($o['length'] ?? 0); $n = (int)($o['count'] ?? 0);
    $sAfter = (int)($o['short_after'] ?? 0); $sLen = (int)($o['short_len'] ?? 0);
    $lAfter = (int)($o['long_after'] ?? 0); $lLen = (int)($o['long_len'] ?? 0);
    if (!$start || $len < 20 || $len > 120 || $n < 2 || $n > 12) return t('Enter a start time, lessons of 20–120 minutes and 2–12 lessons per day.');
    if ($sAfter && $lAfter && $sAfter === $lAfter) return t('The short break and the long break must come after different lessons.');
    foreach ([[$sAfter, $sLen], [$lAfter, $lLen]] as [$after, $blen]) if ($after && ($after >= $n || $blen < 5 || $blen > 120)) return t('Each break must come after a lesson before the last one and last 5–120 minutes.');
    if (val('SELECT 1 FROM timetable_entries WHERE school_id=? LIMIT 1', [$sid]) && !$reset) return t('A timetable already uses the current periods. Tick “replace the existing timetable” to rebuild the day (you will regenerate the timetable afterwards).');
    tx(function () use ($sid, $start, $len, $n, $sAfter, $sLen, $lAfter, $lLen) {
        $entries = array_column(all('SELECT id FROM timetable_entries WHERE school_id=?', [$sid]), 'id');
        if ($entries) q('DELETE FROM substitute_assignments WHERE school_id=?', [$sid]);
        foreach (['timetable_entries', 'timetable_versions', 'teacher_unavailability', 'periods'] as $tb) q("DELETE FROM `$tb` WHERE school_id=?", [$sid]);
        $fr = school()['language'] === 'fr';
        $t = strtotime('2000-01-01 ' . $start); $sort = 0;
        for ($i = 1; $i <= $n; $i++) {
            insert('periods', ['school_id' => $sid, 'name' => ($fr ? 'H' : 'P') . $i, 'start_time' => date('H:i', $t), 'end_time' => date('H:i', $t + $len * 60), 'sort' => ++$sort, 'is_break' => 0]);
            $t += $len * 60;
            foreach ([[$sAfter, $sLen, $fr ? 'Petite pause' : 'Short break'], [$lAfter, $lLen, $fr ? 'Grande pause' : 'Long break']] as [$after, $blen, $name]) {
                if ($after === $i && $blen) { insert('periods', ['school_id' => $sid, 'name' => $name, 'start_time' => date('H:i', $t), 'end_time' => date('H:i', $t + $blen * 60), 'sort' => ++$sort, 'is_break' => 1]); $t += $blen * 60; }
            }
        }
    });
    audit('timetable.bell_schedule', 'school', $sid, 'success', $o + ['reset' => $reset]);
    return null;
}

/** The bell schedule form (used in setup and on the timetable page). */
function bell_schedule_form(string $action, bool $hasTimetable): string
{
    $f = fn(string $n, string $label, string $val, string $type = 'number', string $extra = '') => '<div class="col-6 col-md-2"><label class="form-label small">' . e($label) . '</label><input class="form-control form-control-sm" type="' . $type . '" name="' . $n . '" value="' . e($val) . '" required ' . $extra . '></div>';
    return '<form method="post" action="' . e($action) . '" class="row g-2 align-items-end">' . csrf_field() . '<input type="hidden" name="step" value="periods">'
        . $f('start', t('Day starts at'), '07:30', 'time') . $f('length', t('Lesson length (min)'), '55', 'number', 'min="20" max="120"') . $f('count', t('Lessons per day'), '8', 'number', 'min="2" max="12"')
        . '<div class="col-12 col-md-6"></div>'
        . '<div class="col-12"><div class="bell-breaks"><div><span class="bell-dot short"></span><strong>' . e(t('Short break')) . '</strong> ' . e(t('after lesson')) . ' <input class="form-control form-control-sm d-inline-block" style="width:70px" type="number" name="short_after" value="2" min="1" max="11"> ' . e(t('for')) . ' <input class="form-control form-control-sm d-inline-block" style="width:70px" type="number" name="short_len" value="15" min="5" max="120"> ' . e(t('min')) . '</div>'
        . '<div><span class="bell-dot long"></span><strong>' . e(t('Long break')) . '</strong> ' . e(t('after lesson')) . ' <input class="form-control form-control-sm d-inline-block" style="width:70px" type="number" name="long_after" value="5" min="1" max="11"> ' . e(t('for')) . ' <input class="form-control form-control-sm d-inline-block" style="width:70px" type="number" name="long_len" value="40" min="5" max="120"> ' . e(t('min')) . '</div></div></div>'
        . ($hasTimetable ? '<div class="col-12"><div class="form-check small"><input class="form-check-input" type="checkbox" name="reset" value="1" id="bell-reset"><label class="form-check-label text-danger" for="bell-reset">' . e(t('Replace the existing timetable (it must be generated again afterwards)')) . '</label></div></div>' : '')
        . '<div class="col-12"><button class="btn btn-sm btn-primary"><i class="bi bi-clock-history"></i> ' . e(t('Build the school day')) . '</button></div></form>';
}

/** Standard secondary-school presets by sub-system. */
function setup_presets(string $subsystem): array
{
    if ($subsystem === 'francophone') {
        return [
            'levels' => ['6ème', '5ème', '4ème', '3ème', '2nde', '1ère', 'Terminale'],
            'subjects' => [['Français', 'FRA', 4], ['Anglais', 'ANG', 3], ['Mathématiques', 'MAT', 4], ['Physique-Chimie', 'PCT', 3], ['Sciences de la Vie et de la Terre', 'SVT', 3], ['Histoire', 'HIS', 2], ['Géographie', 'GEO', 2], ['Éducation à la citoyenneté', 'ECM', 1], ['Informatique', 'INF', 2], ['Langues et cultures nationales', 'LCN', 1], ['Philosophie', 'PHI', 2], ['Espagnol / Allemand', 'LV2', 2], ['Éducation physique et sportive', 'EPS', 1]],
        ];
    }
    return [
        'levels' => ['Form 1', 'Form 2', 'Form 3', 'Form 4', 'Form 5', 'Lower Sixth', 'Upper Sixth'],
        'subjects' => [['English Language', 'ENG', 4], ['French', 'FRE', 3], ['Mathematics', 'MAT', 4], ['Physics', 'PHY', 3], ['Chemistry', 'CHE', 3], ['Biology', 'BIO', 3], ['History', 'HIS', 2], ['Geography', 'GEO', 2], ['Literature in English', 'LIT', 2], ['Economics', 'ECO', 2], ['Computer Science', 'CSC', 2], ['Religious Studies', 'REL', 1], ['Citizenship', 'CIT', 1], ['Physical Education', 'PE', 1]],
    ];
}
