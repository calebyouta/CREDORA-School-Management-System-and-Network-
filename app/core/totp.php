<?php
/**
 * Two-step sign-in with an authenticator app (TOTP, RFC 6238: 6 digits, 30 s, SHA-1) plus one-time recovery codes.
 * Used by school staff (users) and the platform administrator (platform_users).
 * Schools can require it for administrators, owners and finance staff (schools.require_2fa).
 */

const TOTP_ROLES = ['admin', 'owner', 'finance'];

function base32_encode(string $bin): string
{
    $alpha = 'ABCDEFGHIJKLMNOPQRSTUVWXYZ234567';
    $bits = '';
    foreach (str_split($bin) as $c) $bits .= str_pad(decbin(ord($c)), 8, '0', STR_PAD_LEFT);
    $out = '';
    foreach (str_split($bits, 5) as $chunk) $out .= $alpha[bindec(str_pad($chunk, 5, '0'))];
    return $out;
}

function base32_decode(string $s): string
{
    $alpha = 'ABCDEFGHIJKLMNOPQRSTUVWXYZ234567';
    $bits = '';
    foreach (str_split(strtoupper(preg_replace('/[^A-Za-z2-7]/', '', $s))) as $c) $bits .= str_pad(decbin(strpos($alpha, $c)), 5, '0', STR_PAD_LEFT);
    $out = '';
    foreach (str_split($bits, 8) as $byte) if (strlen($byte) === 8) $out .= chr(bindec($byte));
    return $out;
}

function totp_new_secret(): string
{
    return base32_encode(random_bytes(20));
}

function totp_code(string $secret, int $step): string
{
    $h = hash_hmac('sha1', pack('J', $step), base32_decode($secret), true);
    $o = ord($h[19]) & 0xf;
    $n = ((ord($h[$o]) & 0x7f) << 24) | (ord($h[$o + 1]) << 16) | (ord($h[$o + 2]) << 8) | ord($h[$o + 3]);
    return str_pad((string)($n % 1000000), 6, '0', STR_PAD_LEFT);
}

/** Accepts the current code and one step either side (clock drift). */
function totp_verify(string $secret, string $code): bool
{
    $code = preg_replace('/\D/', '', $code);
    if (strlen($code) !== 6) return false;
    $now = intdiv(time(), 30);
    foreach ([0, -1, 1] as $d) if (hash_equals(totp_code($secret, $now + $d), $code)) return true;
    return false;
}

function totp_uri(string $secret, string $account): string
{
    return 'otpauth://totp/' . rawurlencode('CREDORA:' . $account) . '?secret=' . $secret . '&issuer=CREDORA&digits=6&period=30';
}

/** Eight one-time recovery codes: returns [plain codes, JSON of hashes]. */
function totp_recovery_codes(): array
{
    $codes = [];
    for ($i = 0; $i < 8; $i++) $codes[] = strtoupper(bin2hex(random_bytes(2)) . '-' . bin2hex(random_bytes(2)));
    return [$codes, json_encode(array_map(fn($c) => password_hash($c, PASSWORD_DEFAULT), $codes))];
}

/** Check a code against an account (authenticator code, or a recovery code which is then used up). */
function totp_check_account(string $table, array $u, string $code): bool
{
    if (empty($u['totp_enabled']) || empty($u['totp_secret'])) return false;
    if (totp_verify($u['totp_secret'], $code)) return true;
    $code = strtoupper(trim($code));
    $hashes = json_decode((string)$u['totp_recovery'], true) ?: [];
    foreach ($hashes as $i => $h) {
        if (password_verify($code, $h)) {
            unset($hashes[$i]);
            q("UPDATE `$table` SET totp_recovery=? WHERE id=?", [json_encode(array_values($hashes)), $u['id']]);
            audit('auth.2fa_recovery_used', $table === 'users' ? 'user' : 'platform_user', $u['id']);
            return true;
        }
    }
    return false;
}

/** Does this school account have to use two-step sign-in? (school setting, for admin/owner/finance roles) */
function totp_required_sms(int $userId): bool
{
    $u = one('SELECT u.school_id, s.require_2fa FROM users u JOIN schools s ON s.id=u.school_id WHERE u.id=?', [$userId]);
    if (!$u || empty($u['require_2fa'])) return false;
    return (bool) array_intersect(sms_roles_for($userId), TOTP_ROLES);
}

/** Pending second step after a correct password: kept in the session for 5 minutes. */
function tfa_pending(): ?array
{
    $p = $_SESSION['tfa_pending'] ?? null;
    if (!$p || $p['exp'] < time()) { unset($_SESSION['tfa_pending']); return null; }
    return $p;
}

/** Enrolment form (QR code + manual key) for the account page. $action: form URL; $secret: pending secret. */
function totp_enrol_html(string $action, string $secret, string $account): string
{
    $uri = totp_uri($secret, $account);
    return '<ol class="small ps-3"><li>' . e(t('Install an authenticator app on your phone (Google Authenticator, Microsoft Authenticator, Authy…).')) . '</li><li>' . e(t('Scan this QR code with the app, or type the key.')) . '</li><li>' . e(t('Enter the 6-digit code the app shows.')) . '</li></ol>'
        . '<div class="d-flex flex-wrap gap-3 align-items-center mb-3"><div class="app-qr" data-qr="' . e($uri) . '"></div><div><div class="small text-muted">' . e(t('Key')) . '</div><code class="fs-6 user-select-all">' . e(trim(chunk_split($secret, 4, ' '))) . '</code></div></div>'
        . '<form method="post" action="' . e($action) . '" class="d-flex gap-2" autocomplete="off">' . csrf_field() . '<input type="hidden" name="form" value="2fa_enable"><input class="form-control" name="code" inputmode="numeric" pattern="[0-9 ]{6,7}" maxlength="7" placeholder="123456" required aria-label="' . e(t('6-digit code')) . '"><button class="btn btn-primary text-nowrap">' . e(t('Turn on')) . '</button></form>'
        . '<script src="' . e(asset('vendor/qrcode/qrcode.js')) . '"></script><script>document.querySelectorAll("[data-qr]").forEach(function(el){if(!window.qrcode)return;var q=qrcode(0,"M");q.addData(el.dataset.qr);q.make();el.innerHTML=q.createSvgTag(4,2);});</script>';
}

/** Shown once after enrolment: the recovery codes. */
function totp_codes_html(array $codes): string
{
    return '<div class="alert alert-warning"><strong>' . e(t('Save your recovery codes')) . '</strong><div class="small">' . e(t('Each code works once if you lose your phone. Keep them somewhere safe — they will not be shown again.')) . '</div><div class="row row-cols-2 g-1 mt-2 font-monospace">'
        . implode('', array_map(fn($c) => '<div class="col">' . e($c) . '</div>', $codes)) . '</div></div>';
}
