<?php
/**
 * School launch endpoint (school side). Accepts a short-lived, single-use, signed launch token
 * from CREDORA Connect, re-checks the school's own grant and the teacher's current status/role,
 * then creates the school's OWN session with teacher permissions only (SRS 9.1 step 6, 9.4).
 */
require_once __DIR__ . '/_lib.php';
$idp = idp_for_school_code((string)input('school', ''));
if (!$idp) abort(404);
$school = $idp['_school'];
$deny = function (string $why, ?int $puId = null) use ($idp, $school) {
    insert('integration_events', ['idp_id' => $idp['id'], 'platform_user_id' => $puId, 'event' => 'launch_denied', 'detail' => $why]);
    audit('sso.launch_denied', 'school', $school['id'], 'denied', ['why' => $why], (int)$school['id']);
    abort(403, t('Access to :s through My School was refused: :w', ['s' => $school['name'], 'w' => t($why)]));
};
if (!$school['sso_enabled'] || $idp['status'] !== 'active') $deny('school has disabled My School');
try {
    $c = jwt_decode((string)input('token', ''), $idp['client_secret'], CONNECT_CLIENT_ID, $idp['issuer'], 5);
} catch (Throwable $e) {
    $deny('invalid launch token');
}
// Single use (replay protection)
q('DELETE FROM oidc_jti WHERE expires_at < NOW()');
try { insert('oidc_jti', ['jti' => substr((string)($c['jti'] ?? ''), 0, 32), 'expires_at' => date('Y-m-d H:i:s', (int)$c['exp'] + 60)]); }
catch (PDOException $e) { $deny('launch token already used', (int)($c['pu'] ?? 0)); }
$userId = (int) ltrim((string)($c['sub'] ?? ''), 'u');
$g = one('SELECT * FROM sso_grants WHERE school_id=? AND platform_user_id=? AND user_id=?', [$school['id'], (int)$c['pu'], $userId]);
if (!$g) $deny('no link exists', (int)$c['pu']);
if ($g['status'] !== 'active') $deny('access ' . $g['status'] . ' by the school', (int)$c['pu']);
$u = one('SELECT * FROM users WHERE id=? AND school_id=?', [$userId, $school['id']]);
if (!$u || $u['status'] !== 'active') $deny('school account inactive', (int)$c['pu']);
if (!is_school_staff($userId)) $deny('staff role removed', (int)$c['pu']);
sms_start_session($userId, true, (int)$g['id']);
insert('integration_events', ['idp_id' => $idp['id'], 'platform_user_id' => (int)$c['pu'], 'event' => 'launch', 'detail' => 'ok']);
redirect(url('sms/dashboard'));
