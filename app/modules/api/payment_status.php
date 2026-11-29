<?php
/** Poll endpoint for the waiting page. */
if (int_in('id') && !empty($_SESSION['sms_uid'])) {
    require_sms();
    $p = one('SELECT id, student_id, status FROM payments WHERE id=? AND school_id=?', [int_in('id'), sid()]);
    if (!$p || !can_see_student(one('SELECT * FROM students WHERE id=?', [$p['student_id']]) ?? [])) json_out(['error' => 'not found'], 404);
    json_out(['status' => $p['status']]);
}
if (int_in('pp')) {
    require_pu();
    $p = one('SELECT status FROM platform_payments WHERE id=? AND user_id=?', [int_in('pp'), puid()]);
    json_out(['status' => $p['status'] ?? 'unknown']);
}
json_out(['error' => 'bad request'], 400);
