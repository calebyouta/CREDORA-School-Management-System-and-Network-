<?php
/**
 * School authorization endpoint (school = identity authority, INT-FR-002/004).
 * The teacher authenticates directly with the school; CREDORA Connect never sees the password.
 */
require_once __DIR__ . '/_lib.php';
$code = strtoupper((string)input('school', ''));
$idp = idp_for_school_code($code);
if (!$idp || $idp['status'] !== 'active' || !$idp['_school']['sso_enabled']) abort(400, t('This school does not accept My School links.'));
$school = $idp['_school'];

$req = [
    'response_type' => (string)input('response_type'), 'client_id' => (string)input('client_id'), 'redirect_uri' => (string)input('redirect_uri'),
    'scope' => (string)input('scope', 'openid'), 'state' => (string)input('state'), 'nonce' => (string)input('nonce'),
    'code_challenge' => (string)input('code_challenge'), 'code_challenge_method' => (string)input('code_challenge_method'), 'request' => (string)input('request'),
];
// Strict validation: allow-listed redirect URI, PKCE S256, state and nonce required
if ($req['client_id'] !== $idp['client_id'] || $req['redirect_uri'] !== $idp['redirect_uri']) {
    audit('sso.bad_redirect', 'school', $school['id'], 'denied', ['redirect' => mb_substr($req['redirect_uri'], 0, 200)], (int)$school['id']);
    abort(400, t('Invalid client or redirect URI.'));
}
$fail = function (string $err) use ($req) {
    redirect($req['redirect_uri'] . (str_contains($req['redirect_uri'], '?') ? '&' : '?') . http_build_query(['error' => $err, 'state' => $req['state']]));
};
if ($req['response_type'] !== 'code' || $req['code_challenge_method'] !== 'S256' || strlen($req['code_challenge']) < 43 || strlen($req['state']) < 16 || strlen($req['nonce']) < 16 || !str_contains($req['scope'], 'openid')) $fail('invalid_request');
// Signed request object identifies the Connect account being linked
try {
    $ro = jwt_decode($req['request'], $idp['client_secret'], CONNECT_CLIENT_ID, $idp['issuer']);
} catch (Throwable $e) {
    $fail('invalid_request_object');
}
$pu = one('SELECT id, name, email FROM platform_users WHERE id=?', [(int)($ro['pu'] ?? 0)]);
if (!$pu) $fail('invalid_request_object');

$session = sms_user();
$isTeacherHere = $session && (int)$session['school_id'] === (int)$school['id'] && is_school_staff((int)$session['id']);

if (is_post()) {
    csrf_check();
    if (post('step') === 'login') {
        [$ok, $msg] = sms_attempt_login((string)post('email'), (string)post('password'), $school['code']);
        if (!$ok) { flash('error', $msg); redirect(url('oidc/authorize', $req + ['school' => $code])); }
        if ($msg === '2fa') { $_SESSION['tfa_return'] = url('oidc/authorize', $req + ['school' => $code]); redirect(url('sms/auth', ['a' => 'tfa'])); }
        redirect(url('oidc/authorize', $req + ['school' => $code]));
    }
    if (post('step') === 'consent' && $isTeacherHere) {
        if (post('decision') !== 'allow') { audit('sso.consent_denied', 'user', $session['id'], 'success', null, (int)$school['id']); $fail('access_denied'); }
        // School-side grant (authority for future launches)
        $g = one('SELECT * FROM sso_grants WHERE school_id=? AND platform_user_id=?', [$school['id'], $pu['id']]);
        if ($g && $g['status'] === 'revoked' && (int)$g['user_id'] === (int)$session['id']) {
            // A revoked link may only be re-established by a school administrator
            audit('sso.relink_blocked', 'sso_grant', $g['id'], 'denied', null, (int)$school['id']);
            $fail('access_denied');
        }
        if ($g) update('sso_grants', ['user_id' => $session['id'], 'status' => $g['status'] === 'suspended' ? 'suspended' : 'active'], 'id=?', [$g['id']]);
        else insert('sso_grants', ['school_id' => $school['id'], 'user_id' => $session['id'], 'platform_user_id' => $pu['id']]);
        $c = rand_token(32);
        insert('oidc_codes', ['school_id' => $school['id'], 'code_hash' => hash('sha256', $c), 'user_id' => $session['id'], 'client_id' => $req['client_id'], 'redirect_uri' => $req['redirect_uri'], 'code_challenge' => $req['code_challenge'], 'nonce' => $req['nonce'], 'scope' => mb_substr($req['scope'], 0, 160), 'expires_at' => date('Y-m-d H:i:s', time() + 60)]);
        audit('sso.code_issued', 'user', $session['id'], 'success', ['platform_user' => $pu['id']], (int)$school['id']);
        redirect($req['redirect_uri'] . (str_contains($req['redirect_uri'], '?') ? '&' : '?') . http_build_query(['code' => $c, 'state' => $req['state']]));
    }
}

public_layout_start(t('Sign in to :s', ['s' => $school['name']]));
?>
<div class="auth-card px-3">
  <div class="text-center mb-3"><span class="brand-mark">C</span><h1 class="h5 mt-3 mb-0"><?= e($school['name']) ?></h1><div class="small text-muted"><?= e(t('School identity check for My School')) ?></div></div>
  <?= flash_html() ?>
  <div class="card shadow-sm"><div class="card-body p-4">
  <?php if (!$isTeacherHere): ?>
    <p class="small"><?= e(t('Sign in with your account at this school. Your school password stays with the school — CREDORA Connect never receives it.')) ?></p>
    <?php if ($session): ?><div class="alert alert-warning small"><?= e(t('You are signed in with an account that is not a teacher at this school.')) ?></div><?php endif; ?>
    <form method="post"><?= csrf_field() ?><input type="hidden" name="step" value="login">
      <?php foreach ($req as $k => $v): ?><input type="hidden" name="<?= e($k) ?>" value="<?= e($v) ?>"><?php endforeach; ?><input type="hidden" name="school" value="<?= e($code) ?>">
      <label class="form-label" for="em"><?= e(t('School email')) ?></label><input class="form-control mb-3" type="email" name="email" id="em" required>
      <label class="form-label" for="pw"><?= e(t('School password')) ?></label><input class="form-control mb-3" type="password" name="password" id="pw" required>
      <button class="btn btn-primary w-100"><?= e(t('Sign in')) ?></button>
    </form>
  <?php else: ?>
    <p><?= e(t(':t, link your CREDORA Connect account', ['t' => $session['name']])) ?> <strong><?= e($pu['name']) ?></strong> (<?= e($pu['email']) ?>)?</p>
    <ul class="small text-muted"><li><?= e(t('You will be able to open this school from My School with your teacher permissions only.')) ?></li><li><?= e(t('The school can suspend or revoke this link at any time.')) ?></li><li><?= e(t('Shared: your name, school email and teacher role. Never your password.')) ?></li></ul>
    <form method="post" class="d-flex gap-2"><?= csrf_field() ?><input type="hidden" name="step" value="consent">
      <?php foreach ($req as $k => $v): ?><input type="hidden" name="<?= e($k) ?>" value="<?= e($v) ?>"><?php endforeach; ?><input type="hidden" name="school" value="<?= e($code) ?>">
      <button class="btn btn-primary flex-fill" name="decision" value="allow"><?= e(t('Allow')) ?></button><button class="btn btn-light flex-fill" name="decision" value="deny"><?= e(t('Cancel')) ?></button>
    </form>
  <?php endif; ?>
  </div></div>
</div>
<?php public_layout_end();
