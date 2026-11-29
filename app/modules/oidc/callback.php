<?php
/**
 * Relying-party callback (CREDORA Connect). Validates state, exchanges the code with PKCE,
 * verifies issuer, audience, signature, nonce and expiry, then stores the federated identity
 * reference (never a password) — INT-FR-003.
 */
require_once __DIR__ . '/_lib.php';
$pu = require_pu(['teacher']);
$state = (string)get('state', '');
$flow = $_SESSION['oidc'][$state] ?? null;
unset($_SESSION['oidc'][$state]);
$fail = function (string $msg, ?int $idpId = null) use ($pu) {
    insert('integration_events', ['idp_id' => $idpId, 'platform_user_id' => $pu['id'], 'event' => 'handoff_failed', 'detail' => mb_substr($msg, 0, 500)]);
    audit('myschool.link_failed', 'platform_user', $pu['id'], 'failure', ['why' => $msg]);
    flash('error', t('Linking failed: :m', ['m' => $msg]));
    redirect(url('connect/myschool'));
};
if (!$flow || strlen($state) < 16 || time() - $flow['t'] > 600) $fail(t('invalid or expired state'));
$idp = one('SELECT * FROM school_identity_providers WHERE id=?', [$flow['idp']]);
if (!$idp || $idp['status'] !== 'active') $fail(t('school not available'), $flow['idp']);
if (get('error')) $fail(t('the school declined (:e)', ['e' => get('error')]), (int)$idp['id']);

$params = ['grant_type' => 'authorization_code', 'code' => (string)get('code'), 'redirect_uri' => $idp['redirect_uri'], 'client_id' => $idp['client_id'], 'client_secret' => $idp['client_secret'], 'code_verifier' => $flow['verifier']];
if ($idp['school_id']) {
    // Native CREDORA school: in-process call to the school's token service (same contract as HTTP)
    $code = (string) val('SELECT code FROM schools WHERE id=?', [$idp['school_id']]);
    $tok = oidc_token_exchange($params, $code);
} else {
    $ch = curl_init($idp['token_url']);
    curl_setopt_array($ch, [CURLOPT_RETURNTRANSFER => true, CURLOPT_POST => true, CURLOPT_POSTFIELDS => http_build_query($params), CURLOPT_TIMEOUT => 15]);
    $tok = json_decode((string)curl_exec($ch), true) ?: ['error' => 'unreachable'];
    curl_close($ch);
}
if (!empty($tok['error'])) $fail(t('token exchange error (:e)', ['e' => $tok['error']]), (int)$idp['id']);
try {
    $c = jwt_decode((string)$tok['id_token'], $idp['client_secret'], $idp['issuer'], $idp['client_id']);
} catch (Throwable $e) {
    $fail(t('ID token rejected: :e', ['e' => $e->getMessage()]), (int)$idp['id']);
}
if (!hash_equals($flow['nonce'], (string)($c['nonce'] ?? ''))) $fail(t('nonce mismatch'), (int)$idp['id']);
if (!in_array('teacher', (array)($c['roles'] ?? []), true)) $fail(t('the school did not confirm an active teacher role'), (int)$idp['id']);

$ex = one('SELECT * FROM teacher_school_links WHERE platform_user_id=? AND idp_id=?', [$pu['id'], $idp['id']]);
if ($ex) update('teacher_school_links', ['school_subject' => $c['sub'], 'school_role' => 'teacher', 'status' => 'active', 'status_changed_at' => date('Y-m-d H:i:s')], 'id=?', [$ex['id']]);
else insert('teacher_school_links', ['platform_user_id' => $pu['id'], 'idp_id' => $idp['id'], 'school_subject' => $c['sub'], 'school_role' => 'teacher']);
$linkId = $ex['id'] ?? (int) db()->lastInsertId();
insert('integration_events', ['link_id' => $linkId, 'idp_id' => $idp['id'], 'platform_user_id' => $pu['id'], 'event' => 'link', 'detail' => $c['school_name'] ?? '']);
// Verified affiliation on the professional profile (distinguished from self-declared employment)
if ($idp['school_id'] && !val('SELECT 1 FROM profile_items WHERE user_id=? AND section="experience" AND verified_school_id=?', [$pu['id'], $idp['school_id']])) {
    insert('profile_items', ['user_id' => $pu['id'], 'section' => 'experience', 'title' => t('Teacher'), 'organization' => $c['school_name'] ?? $idp['name'], 'is_current' => 1, 'verified' => 1, 'verified_school_id' => $idp['school_id'], 'start_date' => date('Y-m-d')]);
}
audit('myschool.linked', 'teacher_school_link', $linkId, 'success', ['idp' => $idp['id']]);
// The linking login created a school session in this browser; end it so access always goes through Launch.
foreach (['sms_uid', 'sms_school', 'sms_role', 'sms_epoch', 'sms_via_sso', 'sms_grant'] as $k) unset($_SESSION[$k]);
flash('success', t(':s is now linked. Use “Open” to launch it any time.', ['s' => $c['school_name'] ?? $idp['name']]));
redirect(url('connect/myschool'));
