<?php
/** School token endpoint (OIDC authorization code + PKCE). */
require_once __DIR__ . '/_lib.php';
header('Cache-Control: no-store');
if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') json_out(['error' => 'invalid_request'], 405);
$res = oidc_token_exchange($_POST, (string)get('school', ''));
json_out($res, isset($res['error']) ? 400 : 200);
