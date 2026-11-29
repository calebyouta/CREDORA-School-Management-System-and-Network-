<?php
/** Mobile apps: detect the CREDORA Android apps, publish their versions and signal updates.
 *  The apps (mobile/) identify themselves in the User-Agent as "CredoraApp/<app>/<version> (<build>)".
 *  mobile/build.mjs publishes each APK to downloads/ and records it in downloads/apps.json. */

const MOBILE_APPS = ['parent', 'teacher', 'connect'];

/** The CREDORA app making this request: ['app' => 'parent', 'version' => '1.0.0', 'build' => 1], or null in a browser. */
function app_client(): ?array
{
    static $c = false;
    if ($c === false) {
        $c = null;
        if (preg_match('#CredoraApp/(parent|teacher|connect)/([0-9][0-9.]*) \((\d+)\)#', (string)($_SERVER['HTTP_USER_AGENT'] ?? ''), $m)) {
            $c = ['app' => $m[1], 'version' => $m[2], 'build' => (int)$m[3]];
        }
    }
    return $c;
}

function in_app(): bool
{
    return app_client() !== null;
}

/** Published app releases from downloads/apps.json, keyed by app. */
function mobile_apps(): array
{
    static $apps = null;
    if ($apps === null) {
        $f = EDV_ROOT . '/downloads/apps.json';
        $apps = is_file($f) ? (json_decode((string)file_get_contents($f), true)['apps'] ?? []) : [];
    }
    return $apps;
}

/** Absolute URL of this installation as seen by the current request (works on LAN IPs and real domains). */
function request_base_url(): string
{
    $https = !empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off';
    $dir = rtrim(str_replace('\\', '/', dirname($_SERVER['SCRIPT_NAME'] ?? '/')), '/');
    return ($https ? 'https' : 'http') . '://' . ($_SERVER['HTTP_HOST'] ?? 'localhost') . $dir;
}

function app_download_url(string $app, bool $absolute = false): ?string
{
    $rel = mobile_apps()[$app]['file'] ?? null;
    if (!$rel) return null;
    return ($absolute ? request_base_url() . '/' : '') . 'downloads/' . rawurlencode($rel);
}

/** Update status for an installed build of an app. */
function app_update_info(string $app, int $build): array
{
    $rel = mobile_apps()[$app] ?? null;
    if (!$rel) return ['app' => $app, 'update_available' => false, 'update_required' => false, 'latest' => null];
    return [
        'app' => $app,
        'installed_build' => $build,
        'update_available' => $build < (int)$rel['build'],
        'update_required' => $build < (int)($rel['min_build'] ?? 1),
        'latest' => ['version' => $rel['version'], 'build' => (int)$rel['build'], 'url' => app_download_url($app, true), 'size' => (int)($rel['size'] ?? 0), 'notes' => (string)($rel['notes'] ?? ''), 'released' => $rel['released'] ?? null],
    ];
}

function format_mb(int $bytes): string
{
    return number_format($bytes / 1048576, 1) . ' MB';
}

/** In-app banner (or blocking screen) when the installed app is older than the published release. */
function app_update_banner(): string
{
    $c = app_client();
    if (!$c) return '';
    $u = app_update_info($c['app'], $c['build']);
    if (!$u['update_available']) return '';
    $name = mobile_apps()[$c['app']]['name'] ?? 'CREDORA';
    $btn = '<a class="btn btn-sm btn-light fw-semibold" href="' . e($u['latest']['url']) . '" data-app-update><i class="bi bi-download"></i> ' . e(t('Update')) . '</a>';
    if ($u['update_required']) {
        return '<div class="app-update-wall" role="alertdialog" aria-modal="true" aria-labelledby="auw-t"><div class="auw-card"><i class="bi bi-arrow-down-circle"></i><h2 id="auw-t" class="h5">' . e(t('Update required')) . '</h2><p>' . e(t('This version of :app is no longer supported. Install version :v to continue.', ['app' => $name, 'v' => $u['latest']['version']])) . '</p>' . $btn . '<p class="small mt-3 mb-0 auw-hint d-none">' . e(t('Downloading… When it finishes, tap the download notification to install.')) . '</p></div></div>';
    }
    return '<div class="app-update-bar" role="status" data-build="' . (int)$u['latest']['build'] . '"><i class="bi bi-stars"></i><span>' . e(t(':app :v is available.', ['app' => $name, 'v' => $u['latest']['version']])) . '</span>' . $btn . '<button type="button" class="btn-close btn-close-white" aria-label="' . e(t('Close')) . '" data-dismiss-update></button></div>';
}

/** Slim "get the app" banner for phone visitors on the public website (dismissible; revealed by site.js). */
function app_smart_banner(): string
{
    if (in_app() || (string)get('r', '') === 'site/apps') return '';
    $ua = (string)($_SERVER['HTTP_USER_AGENT'] ?? '');
    if (preg_match('/Android/i', $ua) && mobile_apps()) {
        [$title, $text, $cta, $href] = [t('CREDORA apps for Android'), t('Parent · Teacher · Connect — free'), t('Get'), url('site/apps')];
    } elseif (preg_match('/iPhone|iPad|iPod/i', $ua)) {
        [$title, $text, $cta, $href] = [t('Use CREDORA like an app'), t('Add it to your Home Screen from Safari'), t('How'), url('site/apps') . '#iphone'];
    } else {
        return '';
    }
    return '<div class="app-smart-banner no-print" hidden><button type="button" class="asb-close" aria-label="' . e(t('Close')) . '"><i class="bi bi-x-lg"></i></button>'
        . '<img src="assets/img/logo-192.png" alt="" width="40" height="40"><div class="asb-text"><strong>' . e($title) . '</strong><span>' . e($text) . '</span></div>'
        . '<a class="btn btn-sm btn-gradient" href="' . e($href) . '">' . e($cta) . '</a></div>';
}

/** Bottom tab bar for school (SMS) pages on phones — in the apps and in the mobile browser. */
function sms_app_tabbar(): string
{
    if (!sms_user()) return '';
    $T = fn($label, $route, $icon, $params = []) => [t($label), url($route, $params), $icon, $route, $params['a'] ?? ''];
    switch (role()) {
        case 'parent':
            $tabs = [$T('Home', 'sms/dashboard', 'house-door'), $T('Results', 'sms/parent', 'award', ['a' => 'results']), $T('Fees', 'sms/parent', 'receipt', ['a' => 'fees']), $T('Messages', 'sms/messages', 'chat-dots')];
            break;
        case 'teacher':
            $tabs = [$T('Home', 'sms/dashboard', 'house-door'), $T('Attendance', 'sms/attendance', 'check2-square'), $T('Marks', 'sms/marks', '123'), ['Connect', url('connect/feed'), 'people', 'connect/feed', '']]; // product name, not translated
            break;
        default:
            $tabs = [$T('Home', 'sms/dashboard', 'house-door'), $T('Messages', 'sms/messages', 'chat-dots'), $T('Notifications', 'sms/notifications', 'bell')];
    }
    $cur = (string)get('r', ''); $curA = (string)get('a', '');
    $h = '<nav class="mobile-tabbar app-tabbar d-lg-none" aria-label="' . e(t('App navigation')) . '">';
    foreach ($tabs as [$label, $href, $icon, $route, $a]) {
        $on = $cur === $route && $curA === $a;
        $h .= '<a href="' . e($href) . '"' . ($on ? ' class="active" aria-current="page"' : '') . '><i class="bi bi-' . $icon . '"></i><span>' . e($label) . '</span></a>';
    }
    return $h . '<a href="#mnav" data-bs-toggle="offcanvas" data-bs-target="#mnav" role="button"><i class="bi bi-grid"></i><span>' . e(t('Menu')) . '</span></a></nav>';
}
