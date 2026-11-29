<?php
/** Offline payment simulator (payments.mode = simulate): emits a correctly signed provider callback. */
if (config('payments.mode') !== 'simulate') abort(404);
require_post();
$p = null;
if (int_in('id') && !empty($_SESSION['sms_uid'])) {
    $p = one('SELECT * FROM payments WHERE id=? AND school_id=?', [int_in('id'), sid()]);
    if ($p) { guard_student((int)$p['student_id']); }
    $fields = $p ? ['reference' => $p['provider_ref'], 'external_reference' => $p['idempotency_key'], 'amount' => (int)$p['amount']] : null;
    $back = url('sms/parent', ['a' => 'pay_wait', 'pid' => int_in('id')]);
} elseif (int_in('pp') && pu()) {
    $p = one('SELECT * FROM platform_payments WHERE id=? AND user_id=?', [int_in('pp'), puid()]);
    $fields = $p ? ['reference' => $p['provider_ref'], 'external_reference' => $p['idempotency_key'], 'amount' => (int)$p['amount']] : null;
    $back = url('connect/billing', ['a' => 'wait', 'id' => int_in('pp')]);
}
if (!$p || empty($fields)) abort(404);
$fields['status'] = post('status') === 'FAILED' ? 'FAILED' : 'SUCCESSFUL';
$fields['signature'] = callback_signature($fields);
$_POST = $fields; $_GET = [];
$res = process_payment_callback('campay', $fields['reference'], $fields['status'], $fields['external_reference'], $fields['amount'], json_encode($fields));
flash($res === 'duplicate' ? 'info' : ($res === 'verified' ? 'success' : 'warning'), t('Simulated provider callback result: :r', ['r' => $res]));
redirect($back);
