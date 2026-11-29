<?php
/** OpenID provider metadata for a school (/.well-known/openid-configuration equivalent). */
require_once __DIR__ . '/_lib.php';
$idp = idp_for_school_code((string)get('school', ''));
if (!$idp) json_out(['error' => 'not_found'], 404);
json_out([
    'issuer' => $idp['issuer'], 'authorization_endpoint' => $idp['authorize_url'], 'token_endpoint' => $idp['token_url'],
    'response_types_supported' => ['code'], 'grant_types_supported' => ['authorization_code'], 'code_challenge_methods_supported' => ['S256'],
    'id_token_signing_alg_values_supported' => ['HS256'], 'subject_types_supported' => ['public'], 'scopes_supported' => ['openid', 'profile', 'email', 'school.teacher'],
    'token_endpoint_auth_methods_supported' => ['client_secret_post'], 'eduvora_launch_endpoint' => $idp['launch_url'],
]);
