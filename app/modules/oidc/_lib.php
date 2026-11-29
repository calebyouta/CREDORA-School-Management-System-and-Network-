<?php
/**
 * My School federation library (SRS 9).
 * Each CREDORA school tenant acts as its own OpenID Connect provider (authorization code + PKCE);
 * CREDORA Connect is the relying party. Passwords never cross between products.
 */

const CONNECT_CLIENT_ID = 'eduvora-connect';

function school_issuer(string $code): string
{
    return rtrim((string)config('base_url'), '/') . '/oidc/' . strtoupper($code);
}

/** Create/refresh IdP records for CREDORA-native schools (keeps URLs in sync with base_url). */
function native_idp_sync(): void
{
    foreach (all('SELECT * FROM schools WHERE status<>"suspended"') as $s) {
        if (!$s['sso_secret']) { $s['sso_secret'] = rand_token(32); update('schools', ['sso_secret' => $s['sso_secret']], 'id=?', [$s['id']]); }
        $row = [
            'school_id' => $s['id'], 'name' => $s['name'], 'city' => $s['city'], 'issuer' => school_issuer($s['code']), 'client_id' => CONNECT_CLIENT_ID, 'client_secret' => $s['sso_secret'],
            'authorize_url' => base_url(url('oidc/authorize', ['school' => $s['code']])), 'token_url' => base_url(url('oidc/token', ['school' => $s['code']])),
            'launch_url' => base_url(url('oidc/launch', ['school' => $s['code']])), 'redirect_uri' => base_url(url('oidc/callback')), 'status' => $s['sso_enabled'] ? 'active' : 'disabled',
        ];
        $ex = one('SELECT id FROM school_identity_providers WHERE school_id=?', [$s['id']]);
        if ($ex) update('school_identity_providers', $row, 'id=?', [$ex['id']]); else insert('school_identity_providers', $row);
    }
}

function idp_for_school_code(string $code): ?array
{
    $s = one('SELECT * FROM schools WHERE code=?', [strtoupper($code)]);
    if (!$s) return null;
    $idp = one('SELECT * FROM school_identity_providers WHERE school_id=?', [$s['id']]);
    return $idp ? $idp + ['_school' => $s] : null;
}

/**
 * Token endpoint logic (school side). Validates client, redirect URI, one-time code, expiry and PKCE (S256).
 * Returns token response array or ['error' => ...].
 */
function oidc_token_exchange(array $p, string $schoolCode): array
{
    $idp = idp_for_school_code($schoolCode);
    if (!$idp || $idp['status'] !== 'active') return ['error' => 'invalid_client'];
    if (($p['grant_type'] ?? '') !== 'authorization_code') return ['error' => 'unsupported_grant_type'];
    if (($p['client_id'] ?? '') !== $idp['client_id'] || !hash_equals($idp['client_secret'], (string)($p['client_secret'] ?? ''))) return ['error' => 'invalid_client'];
    $row = one('SELECT * FROM oidc_codes WHERE code_hash=? AND school_id=?', [hash('sha256', (string)($p['code'] ?? '')), $idp['school_id']]);
    if (!$row || $row['used'] || strtotime($row['expires_at']) < time()) {
        if ($row && $row['used']) audit('sso.code_replay', 'oidc_code', $row['id'], 'denied', null, (int)$idp['school_id']);
        return ['error' => 'invalid_grant'];
    }
    if ($row['redirect_uri'] !== ($p['redirect_uri'] ?? '') || $row['client_id'] !== $p['client_id']) return ['error' => 'invalid_grant'];
    if (!hash_equals($row['code_challenge'], pkce_challenge((string)($p['code_verifier'] ?? '')))) {
        audit('sso.pkce_failed', 'oidc_code', $row['id'], 'denied', null, (int)$idp['school_id']);
        return ['error' => 'invalid_grant'];
    }
    update('oidc_codes', ['used' => 1], 'id=?', [$row['id']]);
    $u = one('SELECT * FROM users WHERE id=? AND school_id=?', [$row['user_id'], $idp['school_id']]);
    if (!$u || $u['status'] !== 'active' || !is_school_staff((int)$u['id'])) return ['error' => 'access_denied'];
    $now = time();
    $claims = [
        'iss' => $idp['issuer'], 'aud' => $idp['client_id'], 'sub' => 'u' . $u['id'], 'iat' => $now, 'exp' => $now + 300, 'nonce' => $row['nonce'],
        'name' => $u['name'], 'email' => $u['email'], 'school_code' => $idp['_school']['code'], 'school_name' => $idp['_school']['name'], 'roles' => ['teacher'],
    ];
    return [
        'token_type' => 'Bearer', 'expires_in' => 300,
        'access_token' => jwt_encode(['iss' => $idp['issuer'], 'aud' => $idp['client_id'], 'sub' => 'u' . $u['id'], 'scope' => $row['scope'], 'iat' => $now, 'exp' => $now + 300], $idp['client_secret']),
        'id_token' => jwt_encode($claims, $idp['client_secret']),
    ];
}
