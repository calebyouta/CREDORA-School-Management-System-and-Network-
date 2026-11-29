<?php
require __DIR__ . '/app/bootstrap.php';

$r = (string)($_GET['r'] ?? '');

if ($r === 'file') serve_file();

if ($r === '') {
    require EDV_ROOT . '/app/modules/home.php';
    exit;
}

if (!preg_match('#^(sms|connect|careers|platform|oidc|api|site)/([a-z][a-z0-9_]*)$#', $r, $m)) abort(404);
$file = EDV_ROOT . '/app/modules/' . $m[1] . '/' . $m[2] . '.php';
if (!is_file($file)) abort(404);
if ($m[1] === 'sms') setup_gate($m[2]);

try {
    require $file;
} catch (PDOException $e) {
    log_line('error.log', $r . ' ' . $e->getMessage() . ' @ ' . $e->getFile() . ':' . $e->getLine());
    if (config('env') !== 'production') throw $e;
    abort(500, t('A database error occurred. The team has been notified.'));
}
