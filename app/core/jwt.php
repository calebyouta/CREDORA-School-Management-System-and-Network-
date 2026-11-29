<?php
/** Minimal JWT (HS256) for OIDC id_tokens and My School launch tokens. */

function b64url(string $d): string
{
    return rtrim(strtr(base64_encode($d), '+/', '-_'), '=');
}

function b64url_dec(string $d): string
{
    return base64_decode(strtr($d, '-_', '+/') . str_repeat('=', (4 - strlen($d) % 4) % 4)) ?: '';
}

function jwt_encode(array $claims, string $secret): string
{
    $h = b64url(json_encode(['alg' => 'HS256', 'typ' => 'JWT']));
    $p = b64url(json_encode($claims));
    return $h . '.' . $p . '.' . b64url(hash_hmac('sha256', $h . '.' . $p, $secret, true));
}

/**
 * Verify signature, algorithm, expiry, issuer and audience. Returns claims or throws.
 */
function jwt_decode(string $jwt, string $secret, ?string $iss = null, ?string $aud = null, int $leeway = 30): array
{
    $parts = explode('.', $jwt);
    if (count($parts) !== 3) throw new RuntimeException('malformed token');
    [$h, $p, $s] = $parts;
    $hdr = json_decode(b64url_dec($h), true);
    if (($hdr['alg'] ?? '') !== 'HS256') throw new RuntimeException('unexpected alg');
    if (!hash_equals(b64url(hash_hmac('sha256', $h . '.' . $p, $secret, true)), $s)) throw new RuntimeException('bad signature');
    $c = json_decode(b64url_dec($p), true);
    if (!is_array($c)) throw new RuntimeException('bad payload');
    $now = time();
    if (isset($c['exp']) && $now > $c['exp'] + $leeway) throw new RuntimeException('expired');
    if (isset($c['nbf']) && $now + $leeway < $c['nbf']) throw new RuntimeException('not yet valid');
    if ($iss !== null && ($c['iss'] ?? null) !== $iss) throw new RuntimeException('issuer mismatch');
    if ($aud !== null) {
        $a = (array)($c['aud'] ?? []);
        if (!in_array($aud, $a, true)) throw new RuntimeException('audience mismatch');
    }
    return $c;
}

function pkce_challenge(string $verifier): string
{
    return b64url(hash('sha256', $verifier, true));
}
