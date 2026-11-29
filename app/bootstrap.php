<?php
/**
 * CREDORA bootstrap — loads configuration, session, database and core services.
 */
declare(strict_types=1);

define('EDV_ROOT', dirname(__DIR__));
define('EDV_VERSION', '2.7.0');

$cfgFile = EDV_ROOT . '/config/config.php';
if (!is_file($cfgFile)) {
    if (PHP_SAPI !== 'cli' && basename($_SERVER['SCRIPT_NAME'] ?? '') !== 'install.php') {
        header('Location: install.php');
        exit;
    }
    $cfgFile = EDV_ROOT . '/config/config.sample.php';
}
$GLOBALS['EDV_CONFIG'] = require $cfgFile;

function config(string $key, $default = null)
{
    $val = $GLOBALS['EDV_CONFIG'];
    foreach (explode('.', $key) as $k) {
        if (!is_array($val) || !array_key_exists($k, $val)) return $default;
        $val = $val[$k];
    }
    return $val;
}

date_default_timezone_set(config('timezone', 'Africa/Douala'));

if (config('env') === 'production') {
    ini_set('display_errors', '0');
} else {
    ini_set('display_errors', '1');
    error_reporting(E_ALL);
}

foreach (['db', 'helpers', 'i18n', 'audit', 'auth', 'rbac', 'notify', 'view', 'crud', 'upload', 'jwt', 'ai', 'payments', 'solver', 'plans', 'docs', 'demo', 'setup', 'theme', 'mobile', 'connect_ui', 'cv_render', 'alerts', 'totp', 'jobs', 'schoollife'] as $f) {
    require_once EDV_ROOT . '/app/core/' . $f . '.php';
}

if (PHP_SAPI !== 'cli' && session_status() === PHP_SESSION_NONE) {
    $secure = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off');
    session_name('EDVSESS');
    session_set_cookie_params([
        'lifetime' => 0,
        'path'     => '/',
        'secure'   => $secure,
        'httponly' => true,
        'samesite' => 'Lax',
    ]);
    session_start();
    // Idle timeout
    $idle = (int) config('security.session_idle_minutes', 120) * 60;
    if (isset($_SESSION['_last']) && time() - $_SESSION['_last'] > $idle) {
        session_unset();
        session_regenerate_id(true);
    }
    $_SESSION['_last'] = time();
    // Security headers
    header('X-Frame-Options: SAMEORIGIN');
    header('X-Content-Type-Options: nosniff');
    header('Referrer-Policy: strict-origin-when-cross-origin');
    header("Permissions-Policy: camera=(), microphone=(), geolocation=()");
}

i18n_boot();
if (PHP_SAPI !== 'cli') demo_boot();
if (PHP_SAPI !== 'cli' && (!empty($_COOKIE['EDVREM_C']) || !empty($_COOKIE['EDVREM_S']))) remember_boot();
if (PHP_SAPI !== 'cli') {
    push_link_device();                                // Android apps: link this phone's push token to the signed-in user
    register_shutdown_function('alerts_dispatch_async'); // deliver queued SMS/WhatsApp/push in the background
}
