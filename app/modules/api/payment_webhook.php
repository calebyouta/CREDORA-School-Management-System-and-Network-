<?php
/**
 * Payment provider callback (Campay). Verifies the signed payload, then processes idempotently:
 * a duplicate callback acknowledges without creating a second payment or receipt (AC-013).
 * Campay sends: status, reference, amount, external_reference, signature (JWT signed with the webhook key).
 */
$data = array_merge($_GET, $_POST);
$raw = json_encode($data);
$sig = (string)($data['signature'] ?? '');
try {
    $claims = jwt_decode($sig, (string)config('payments.webhook_secret'), null, null, 600);
} catch (Throwable $e) {
    audit('payments.callback_rejected', 'webhook', $data['reference'] ?? null, 'denied', ['why' => $e->getMessage()]);
    json_out(['ok' => false, 'error' => 'invalid signature'], 401);
}
// Bind the signature to the fields (replay protection: iat window + event uniqueness)
if (isset($claims['ref']) && ($claims['ref'] !== ($data['reference'] ?? null) || ($claims['ext'] ?? null) !== ($data['external_reference'] ?? null) || ($claims['st'] ?? null) !== ($data['status'] ?? null))) {
    audit('payments.callback_mismatch', 'webhook', $data['reference'] ?? null, 'denied');
    json_out(['ok' => false, 'error' => 'payload mismatch'], 400);
}
if (isset($claims['iat']) && abs(time() - (int)$claims['iat']) > 3600) json_out(['ok' => false, 'error' => 'stale'], 400);
$result = process_payment_callback('campay', (string)($data['reference'] ?? ''), (string)($data['status'] ?? ''), (string)($data['external_reference'] ?? ''), (int)($data['amount'] ?? 0), $raw);
json_out(['ok' => true, 'result' => $result]);
