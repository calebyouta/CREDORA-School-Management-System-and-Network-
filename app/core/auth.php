<?php
/**
 * Authentication for the two identity domains (SRS 4, 14.1):
 *  - School Management users (tenant-scoped, five roles)      -> $_SESSION['sms_*']
 *  - CREDORA Connect platform accounts (teacher/institution/admin) -> $_SESSION['pu_*']
 * Connect identity never grants access to private school data.
 */

function hash_password(string $p): string
{
    return defined('PASSWORD_ARGON2ID') ? password_hash($p, PASSWORD_ARGON2ID) : password_hash($p, PASSWORD_BCRYPT, ['cost' => 12]);
}

/** School roles that may be opened from CREDORA Connect → My School. */
const STAFF_SSO_ROLES = ['teacher', 'admin', 'finance', 'owner'];

function is_school_staff(int $userId): bool
{
    return (bool) array_intersect(sms_roles_for($userId), STAFF_SSO_ROLES);
}

function password_ok(string $p): ?string
{
    if (mb_strlen($p) < 8) return t('Password must be at least 8 characters.');
    if (!preg_match('/[A-Za-z]/', $p) || !preg_match('/\d/', $p)) return t('Password must contain letters and numbers.');
    return null;
}

/** Rate limiting / credential-stuffing protection. */
function too_many_attempts(string $ident): bool
{
    $win = (int)config('security.lockout_minutes', 15);
    $max = (int)config('security.max_login_attempts', 5);
    $byIdent = (int)val('SELECT COUNT(*) FROM login_attempts WHERE ident=? AND success=0 AND created_at > (NOW() - INTERVAL ? MINUTE)', [$ident, $win]);
    $byIp = (int)val('SELECT COUNT(*) FROM login_attempts WHERE ip=? AND success=0 AND created_at > (NOW() - INTERVAL ? MINUTE)', [client_ip(), $win]);
    return $byIdent >= $max || $byIp >= $max * 4;
}

function record_attempt(string $ident, bool $ok): void
{
    insert('login_attempts', ['ident' => substr($ident, 0, 160), 'ip' => client_ip(), 'success' => $ok ? 1 : 0]);
}

// ---------------------------------------------------------------------
// School Management (SMS)
// ---------------------------------------------------------------------

/** Returns [ok(bool), message(string), candidates(array)] */
function sms_attempt_login(string $email, string $password, string $schoolCode = ''): array
{
    $email = strtolower(trim($email));
    $ident = 'sms:' . $email;
    if (too_many_attempts($ident)) {
        audit('auth.login_throttled', 'user', $email, 'denied');
        return [false, t('Too many failed attempts. Try again in a few minutes.')];
    }
    $sql = 'SELECT u.*, s.code AS school_code, s.status AS school_status FROM users u JOIN schools s ON s.id=u.school_id WHERE u.email=?';
    $params = [$email];
    if ($schoolCode !== '') { $sql .= ' AND s.code=?'; $params[] = strtoupper($schoolCode); }
    $rows = all($sql, $params);
    $match = null;
    foreach ($rows as $u) {
        if (password_verify($password, $u['password_hash'])) {
            if ($match) return [false, t('This email belongs to accounts in several schools. Please enter your school code.')];
            $match = $u;
        }
    }
    if (!$match) {
        record_attempt($ident, false);
        audit('auth.login_failed', 'user', $email, 'failure', null, $rows[0]['school_id'] ?? null);
        return [false, t('Invalid email or password.')];
    }
    if ($match['status'] !== 'active' || $match['school_status'] === 'suspended') {
        record_attempt($ident, false);
        audit('auth.login_blocked', 'user', $match['id'], 'denied', null, (int)$match['school_id']);
        return [false, t('This account is suspended. Contact your school administrator.')];
    }
    if ($match['locked_until'] && strtotime($match['locked_until']) > time()) {
        return [false, t('Account temporarily locked. Try again later.')];
    }
    record_attempt($ident, true);
    if (password_needs_rehash($match['password_hash'], defined('PASSWORD_ARGON2ID') ? PASSWORD_ARGON2ID : PASSWORD_BCRYPT)) {
        update('users', ['password_hash' => hash_password($password)], 'id=?', [$match['id']]);
    }
    if (!empty($match['totp_enabled'])) {
        // Correct password: the second step (authenticator code) completes the sign-in
        $_SESSION['tfa_pending'] = ['kind' => 'sms', 'id' => (int)$match['id'], 'exp' => time() + 300, 'tries' => 0];
        return [true, '2fa'];
    }
    sms_start_session((int)$match['id'], false);
    return [true, ''];
}

function sms_start_session(int $userId, bool $viaSso, ?int $grantId = null): void
{
    $u = one('SELECT * FROM users WHERE id=?', [$userId]);
    session_regenerate_id(true); // rotate on login (SRS 14.1)
    $_SESSION['sms_uid'] = $u['id'];
    $_SESSION['sms_school'] = (int)$u['school_id'];
    $_SESSION['sms_epoch'] = (int)$u['session_epoch'];
    $_SESSION['sms_via_sso'] = $viaSso;
    $_SESSION['sms_grant'] = $grantId;
    $roles = sms_roles_for($userId);
    if ($viaSso) $roles = array_values(array_intersect($roles, STAFF_SSO_ROLES)); // My School opens staff roles only, never parent access
    $_SESSION['sms_role'] = $roles[0] ?? null;
    update('users', ['last_login' => date('Y-m-d H:i:s'), 'failed_logins' => 0], 'id=?', [$userId]);
    if (!empty($u['language'])) set_lang($u['language']);
    else set_lang(one('SELECT language FROM schools WHERE id=?', [$u['school_id']])['language'] ?? 'en');
    audit($viaSso ? 'auth.sso_login' : 'auth.login', 'user', $userId, 'success', null, (int)$u['school_id']);
}

function sms_roles_for(int $userId): array
{
    $order = ['admin', 'owner', 'finance', 'teacher', 'parent'];
    $r = array_column(all('SELECT role FROM user_roles WHERE user_id=?', [$userId]), 'role');
    usort($r, fn($a, $b) => array_search($a, $order) <=> array_search($b, $order));
    return $r;
}

/** Current SMS user (validated each request: status, tenant, session epoch, SSO grant). */
function sms_user(): ?array
{
    static $cache = false;
    if ($cache !== false) return $cache;
    $cache = null;
    if (empty($_SESSION['sms_uid'])) return null;
    $u = one('SELECT * FROM users WHERE id=? AND school_id=?', [$_SESSION['sms_uid'], $_SESSION['sms_school'] ?? 0]);
    $invalid = !$u || $u['status'] !== 'active' || (int)$u['session_epoch'] !== (int)($_SESSION['sms_epoch'] ?? -1);
    if (!$invalid && !empty($_SESSION['sms_via_sso'])) {
        // School remains the authority: a revoked grant blocks further access immediately (INT-FR-008)
        $g = one('SELECT status FROM sso_grants WHERE id=? AND school_id=?', [$_SESSION['sms_grant'] ?? 0, $u['school_id']]);
        if (!$g || $g['status'] !== 'active') $invalid = true;
    }
    if ($invalid) {
        foreach (['sms_uid', 'sms_school', 'sms_role', 'sms_epoch', 'sms_via_sso', 'sms_grant'] as $k) unset($_SESSION[$k]);
        return null;
    }
    $cache = $u;
    return $u;
}

function sms_roles(): array
{
    $u = sms_user();
    if (!$u) return [];
    $r = sms_roles_for((int)$u['id']);
    if (!empty($_SESSION['sms_via_sso'])) $r = array_values(array_intersect($r, ['teacher']));
    return $r;
}

function role(): ?string
{
    $r = $_SESSION['sms_role'] ?? null;
    return in_array($r, sms_roles(), true) ? $r : (sms_roles()[0] ?? null);
}

function school(): ?array
{
    static $s = false;
    if ($s !== false) return $s;
    $s = !empty($_SESSION['sms_school']) ? one('SELECT * FROM schools WHERE id=?', [$_SESSION['sms_school']]) : null;
    return $s;
}

function sid(): int
{
    return (int)($_SESSION['sms_school'] ?? 0);
}

function uid(): int
{
    return (int)($_SESSION['sms_uid'] ?? 0);
}

function require_sms(?array $roles = null): array
{
    $u = sms_user();
    if (!$u) {
        $_SESSION['after_login'] = $_SERVER['REQUEST_URI'] ?? null;
        redirect(url('sms/auth'));
    }
    if ($roles !== null && !in_array(role(), $roles, true)) {
        audit('security.role_denied', 'route', get('r'), 'denied', ['role' => role(), 'need' => $roles]);
        abort(403, t('Your current role cannot open this page.'));
    }
    // School requires two-step sign-in for admin/owner/finance: set it up before anything else
    if (empty($u['totp_enabled']) && empty($_SESSION['sms_via_sso']) && !demo_active() && !in_array(get('r'), ['sms/profile', 'sms/auth'], true) && totp_required_sms((int)$u['id'])) {
        flash('warning', t('Your school requires two-step sign-in for your role. Set it up to continue.'));
        redirect(url('sms/profile') . '#tfa');
    }
    return $u;
}

function sms_logout(): void
{
    audit('auth.logout', 'user', uid());
    remember_forget('sms');
    foreach (['sms_uid', 'sms_school', 'sms_role', 'sms_epoch', 'sms_via_sso', 'sms_grant'] as $k) unset($_SESSION[$k]);
    session_regenerate_id(true);
}

/** Invalidate all sessions of a user (privilege change, revocation). */
function bump_epoch(int $userId): void
{
    q('UPDATE users SET session_epoch = session_epoch + 1 WHERE id=?', [$userId]);
}

// ---------------------------------------------------------------------
// CREDORA Connect platform accounts
// ---------------------------------------------------------------------

function pu_attempt_login(string $email, string $password): array
{
    $email = strtolower(trim($email));
    $ident = 'pu:' . $email;
    if (too_many_attempts($ident)) return [false, t('Too many failed attempts. Try again in a few minutes.')];
    $u = one('SELECT * FROM platform_users WHERE email=?', [$email]);
    if (!$u || !password_verify($password, $u['password_hash'])) {
        record_attempt($ident, false);
        audit('connect.login_failed', 'platform_user', $email, 'failure');
        return [false, t('Invalid email or password.')];
    }
    if ($u['status'] !== 'active') return [false, t('This account is suspended.')];
    record_attempt($ident, true);
    if (!empty($u['totp_enabled'])) {
        $_SESSION['tfa_pending'] = ['kind' => 'pu', 'id' => (int)$u['id'], 'exp' => time() + 300, 'tries' => 0];
        return [true, '2fa'];
    }
    pu_start_session((int)$u['id']);
    return [true, ''];
}

function pu_start_session(int $id): void
{
    $u = one('SELECT * FROM platform_users WHERE id=?', [$id]);
    session_regenerate_id(true);
    $_SESSION['pu_id'] = $id;
    $_SESSION['pu_epoch'] = (int)$u['session_epoch'];
    update('platform_users', ['last_login' => date('Y-m-d H:i:s')], 'id=?', [$id]);
    set_lang($u['language'] ?: 'en');
    audit('connect.login', 'platform_user', $id);
}

function pu(): ?array
{
    static $cache = false;
    if ($cache !== false) return $cache;
    $cache = null;
    if (empty($_SESSION['pu_id'])) return null;
    $u = one('SELECT * FROM platform_users WHERE id=?', [$_SESSION['pu_id']]);
    if (!$u || $u['status'] !== 'active' || (int)$u['session_epoch'] !== (int)($_SESSION['pu_epoch'] ?? -1)) {
        unset($_SESSION['pu_id'], $_SESSION['pu_epoch']);
        return null;
    }
    // Presence for chat ("online" / "last seen"), refreshed at most once a minute
    if (empty($u['last_seen_at']) || strtotime($u['last_seen_at']) < time() - 60) q('UPDATE platform_users SET last_seen_at=NOW() WHERE id=?', [$u['id']]);
    $cache = $u;
    return $u;
}

function puid(): int
{
    return (int)($_SESSION['pu_id'] ?? 0);
}

function require_pu(?array $types = null): array
{
    $u = pu();
    if (!$u) {
        $_SESSION['after_login_pu'] = $_SERVER['REQUEST_URI'] ?? null;
        redirect(url('connect/auth'));
    }
    if ($types !== null && !in_array($u['type'], $types, true)) abort(403, t('This area is not available for your account type.'));
    // Every teacher sets up their profile before using Connect
    if ($u['type'] === 'teacher' && get('r') !== 'connect/setup' && !val('SELECT setup_completed_at IS NOT NULL FROM teacher_profiles WHERE user_id=?', [$u['id']])) {
        redirect(url('connect/setup'));
    }
    return $u;
}

function pu_logout(): void
{
    audit('connect.logout', 'platform_user', puid());
    remember_forget('pu');
    unset($_SESSION['pu_id'], $_SESSION['pu_epoch'], $_SESSION['oidc']);
    session_regenerate_id(true);
}

// ---------------------------------------------------------------------
// "Keep me signed in" (Connect and school accounts)
// Cookie = selector:validator. Only a hash of the validator is stored; it is rotated on every use.
// Tokens die after 30 days, on sign-out, and when the account's session epoch changes (password reset, revocation).
// ---------------------------------------------------------------------

const REMEMBER_DAYS = 30;

function remember_cookie_name(string $kind): string
{
    return $kind === 'pu' ? 'EDVREM_C' : 'EDVREM_S';
}

function remember_set_cookie(string $kind, string $value, int $expires): void
{
    setcookie(remember_cookie_name($kind), $value, ['expires' => $expires, 'path' => '/', 'secure' => !empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off', 'httponly' => true, 'samesite' => 'Lax']);
}

/** Issue a long-lived login token for the account that just signed in. */
function remember_issue(string $kind, int $userId): void
{
    $epoch = (int) val($kind === 'pu' ? 'SELECT session_epoch FROM platform_users WHERE id=?' : 'SELECT session_epoch FROM users WHERE id=?', [$userId]);
    $selector = bin2hex(random_bytes(12));
    $validator = bin2hex(random_bytes(32));
    $expires = time() + REMEMBER_DAYS * 86400;
    insert('remember_tokens', ['kind' => $kind, 'user_id' => $userId, 'selector' => $selector, 'validator_hash' => hash('sha256', $validator), 'epoch' => $epoch, 'user_agent' => mb_substr((string)($_SERVER['HTTP_USER_AGENT'] ?? ''), 0, 255), 'expires_at' => date('Y-m-d H:i:s', $expires)]);
    remember_set_cookie($kind, $selector . ':' . $validator, $expires);
}

/** Forget this device for one account kind (sign-out). */
function remember_forget(string $kind): void
{
    $c = (string)($_COOKIE[remember_cookie_name($kind)] ?? '');
    if ($c !== '') {
        q('DELETE FROM remember_tokens WHERE kind=? AND selector=?', [$kind, substr(explode(':', $c)[0], 0, 24)]);
        remember_set_cookie($kind, '', time() - 3600);
    }
}

/** Restore a signed-in session from a remember cookie (runs on every request without a session). */
function remember_boot(): void
{
    foreach (['pu', 'sms'] as $kind) {
        if ($kind === 'pu' && !empty($_SESSION['pu_id'])) continue;
        if ($kind === 'sms' && (!empty($_SESSION['sms_uid']) || demo_active())) continue;
        $c = (string)($_COOKIE[remember_cookie_name($kind)] ?? '');
        if (!preg_match('/^([a-f0-9]{24}):([a-f0-9]{64})$/', $c, $m)) continue;
        $t = one('SELECT * FROM remember_tokens WHERE kind=? AND selector=?', [$kind, $m[1]]);
        if (!$t || strtotime($t['expires_at']) < time() || !hash_equals($t['validator_hash'], hash('sha256', $m[2]))) {
            if ($t) q('DELETE FROM remember_tokens WHERE id=?', [$t['id']]); // expired, or a stolen-and-used token: drop it
            remember_set_cookie($kind, '', time() - 3600);
            continue;
        }
        $u = $kind === 'pu'
            ? one("SELECT id, session_epoch FROM platform_users WHERE id=? AND status='active'", [$t['user_id']])
            : one("SELECT u.id, u.session_epoch FROM users u JOIN schools s ON s.id=u.school_id WHERE u.id=? AND u.status='active' AND s.status<>'suspended'", [$t['user_id']]);
        if (!$u || (int)$u['session_epoch'] !== (int)$t['epoch']) {
            q('DELETE FROM remember_tokens WHERE id=?', [$t['id']]);
            remember_set_cookie($kind, '', time() - 3600);
            continue;
        }
        // Rotate the validator so a copied cookie stops working after the next legitimate use
        $validator = bin2hex(random_bytes(32));
        $expires = time() + REMEMBER_DAYS * 86400;
        update('remember_tokens', ['validator_hash' => hash('sha256', $validator), 'expires_at' => date('Y-m-d H:i:s', $expires), 'last_used_at' => date('Y-m-d H:i:s')], 'id=?', [$t['id']]);
        remember_set_cookie($kind, $m[1] . ':' . $validator, $expires);
        if ($kind === 'pu') pu_start_session((int)$u['id']);
        else sms_start_session((int)$u['id'], false);
        audit($kind === 'pu' ? 'connect.remembered_login' : 'auth.remembered_login', $kind === 'pu' ? 'platform_user' : 'user', $u['id']);
    }
}

// ---------------------------------------------------------------------
// Password reset via verified channel (SMS-FR-001)
// ---------------------------------------------------------------------

function create_reset(string $kind, int $userId, string $email): void
{
    $token = rand_token(32);
    insert('password_resets', [
        'user_kind' => $kind, 'user_id' => $userId,
        'token_hash' => hash('sha256', $token),
        'expires_at' => date('Y-m-d H:i:s', time() + 3600),
    ]);
    $link = base_url(url($kind === 'sms' ? 'sms/auth' : 'connect/auth', ['a' => 'reset', 'token' => $token]));
    send_email($email, t('Reset your CREDORA password'), t('Use this link within 60 minutes to set a new password:') . "\n\n" . $link . "\n\n" . t('If you did not request this, ignore this message.'));
}

function consume_reset(string $kind, string $token): ?array
{
    return one('SELECT * FROM password_resets WHERE user_kind=? AND token_hash=? AND used_at IS NULL AND expires_at > NOW()', [$kind, hash('sha256', $token)]);
}
