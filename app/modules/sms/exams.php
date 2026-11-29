<?php
/** Exam periods / assessments per term (SMS-FR-060). */
require_sms();
$c = [
    'table' => 'exams', 'title' => 'Exams & assessments', 'singular' => 'Exam', 'route' => 'sms/exams', 'order' => 'term_id DESC, start_date',
    'perm_view' => 'academic.view', 'perm_manage' => 'exams.manage',
    'fields' => [
        'term_id' => ['label' => 'Term', 'type' => 'select', 'required' => true, 'options' => fn() => terms_list()],
        'name' => ['label' => 'Name', 'required' => true, 'help' => 'e.g. 1st Sequence / 1ère Séquence'],
        'assessment_type_id' => ['label' => 'Assessment type', 'type' => 'select', 'options' => fn() => pairs('SELECT id, name FROM assessment_types WHERE school_id=?', [sid()])],
        'max_mark' => ['label' => 'Marked out of', 'type' => 'number', 'default' => 20, 'min' => 1, 'required' => true],
        'weight' => ['label' => 'Weight in term average', 'type' => 'number', 'default' => 1, 'min' => 0, 'required' => true],
        'start_date' => ['label' => 'Start date', 'type' => 'date'], 'end_date' => ['label' => 'End date', 'type' => 'date'],
    ],
    'list' => ['name', 'term_id', 'assessment_type_id', 'max_mark', 'weight', 'start_date'],
    'can_delete' => fn($r) => val('SELECT 1 FROM marks WHERE exam_id=? LIMIT 1', [$r['id']]) ? t('Marks exist for this exam; it cannot be deleted.') : null,
];
crud_post($c);
require_perm('academic.view');
sms_layout_start(t('Exams'));
echo '<div class="mb-3 d-flex gap-2"><a class="btn btn-sm btn-light" href="' . e(url('sms/academic', ['a' => 'assessment'])) . '">' . e(t('Assessment types')) . '</a><a class="btn btn-sm btn-light" href="' . e(url('sms/academic', ['a' => 'grading'])) . '">' . e(t('Grading scale')) . '</a><a class="btn btn-sm btn-light" href="' . e(url('sms/results')) . '">' . e(t('Results workflow')) . '</a></div>';
crud_render($c);
sms_layout_end();
