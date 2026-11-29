<?php
/**
 * Smoke test: signs in as every SMS role and Connect account type, then crawls every
 * navigation link and every same-site GET link found on those pages (one level deep),
 * reporting HTTP errors and PHP warnings/notices.
 * Usage: php tests/smoke.php http://127.0.0.1:8080
 */
define('TMP', rtrim(sys_get_temp_dir(), '/\\')); // cookie jars (works on Windows and Linux)
$base = rtrim($argv[1] ?? 'http://127.0.0.1:8080', '/') . '/';
$fail = 0;
$checked = 0;

function req(string $url, ?array $post = null, string $jar = TMP . '/edv_jar'): array
{
    $ch = curl_init($url);
    curl_setopt_array($ch, [CURLOPT_RETURNTRANSFER => true, CURLOPT_COOKIEJAR => $jar, CURLOPT_COOKIEFILE => $jar, CURLOPT_FOLLOWLOCATION => true, CURLOPT_MAXREDIRS => 5, CURLOPT_TIMEOUT => 60]);
    if ($post !== null) { curl_setopt($ch, CURLOPT_POST, true); curl_setopt($ch, CURLOPT_POSTFIELDS, http_build_query($post)); }
    $body = (string) curl_exec($ch);
    $code = curl_getinfo($ch, CURLINFO_HTTP_CODE);
    $final = curl_getinfo($ch, CURLINFO_EFFECTIVE_URL);
    curl_close($ch);
    return [$code, $body, $final];
}

function csrf(string $html): string
{
    return preg_match('/name="_csrf" value="([a-f0-9]+)"/', $html, $m) ? $m[1] : '';
}

function login(string $base, string $kind, string $email, string $jar): bool
{
    @unlink($jar);
    $page = $kind === 'sms' ? 'sms/auth' : 'connect/auth';
    [, $html] = req($base . 'index.php?r=' . $page, null, $jar);
    [$code, $body, $final] = req($base . 'index.php?r=' . $page . '&a=login', ['_csrf' => csrf($html), 'email' => $email, 'password' => 'Demo@2026'], $jar);
    return !str_contains($final, 'auth');
}

function check(string $label, string $url, string $jar, array &$seen): array
{
    global $fail, $checked;
    if (isset($seen[$url])) return [];
    $seen[$url] = true;
    [$code, $body] = req($url, null, $jar);
    $checked++;
    $bad = preg_match('/(Fatal error|Warning|Notice|Deprecated|Uncaught|Parse error|SQLSTATE)(<\/b>)?:/', $body, $m);
    if ($code >= 500 || $bad || $code === 0) {
        $fail++;
        $snippet = '';
        if ($bad) { $p = strpos($body, $m[1]); $snippet = trim(strip_tags(substr($body, max(0, $p - 20), 400))); }
        echo "  ✗ [$label] $code $url\n     " . preg_replace('/\s+/', ' ', $snippet) . "\n";
    }
    preg_match_all('/href="(index\.php\?r=[^"#]+)"/', $body, $mm);
    return array_unique(array_map(fn($h) => html_entity_decode($h), $mm[1]));
}

$accounts = [
    ['sms', 'admin@demo.cm'], ['sms', 'owner@demo.cm'], ['sms', 'finance@demo.cm'], ['sms', 'tabi@demo.cm'], ['sms', 'parent@demo.cm'],
    ['pu', 'tabi@connect.cm'], ['pu', 'recruit@demo.cm'], ['pu', 'amina@connect.cm'],
];
foreach ($accounts as [$kind, $email]) {
    $jar = TMP . '/edv_' . md5($email);
    if (!login($base, $kind, $email, $jar)) { echo "✗ login failed for $email\n"; $fail++; continue; }
    echo "· $email\n";
    $seen = [];
    $start = $kind === 'sms' ? 'index.php?r=sms/dashboard' : 'index.php?r=connect/feed';
    if ($email === 'admin@eduvora.cm') $start = 'index.php?r=platform/admin';
    $level1 = check($email, $base . $start, $jar, $seen);
    $level2 = [];
    foreach ($level1 as $l) {
        if (preg_match('/a=(logout|delete|export|download|switch_role)|do=delete|export=1|open=|lang=/', $l)) continue;
        $level2 = array_merge($level2, check($email, $base . $l, $jar, $seen));
    }
    foreach (array_slice(array_unique($level2), 0, 150) as $l) {
        if (preg_match('/a=(logout|delete|export|download|switch_role)|export=1|open=|lang=/', $l)) continue;
        check($email, $base . $l, $jar, $seen);
    }
}
// Platform admin
$jar = TMP . '/edv_padmin';
@unlink($jar);
[, $html] = req($base . 'index.php?r=connect/auth', null, $jar);
req($base . 'index.php?r=connect/auth&a=login', ['_csrf' => csrf($html), 'email' => 'admin@eduvora.cm', 'password' => $argv[2] ?? 'Admin@2026'], $jar);
$seen = [];
foreach (['overview', 'verify', 'moderation', 'users', 'schools', 'plans', 'ai', 'integration'] as $tab) check('platform', $base . 'index.php?r=platform/admin&tab=' . $tab, $jar, $seen);
// Public pages
$seen = [];
foreach (['', 'index.php?r=careers/jobs', 'index.php?r=sms/admissions&a=apply&school=DEMO', 'index.php?r=api/v1&endpoint=health', 'index.php?r=api/v1&endpoint=jobs', 'index.php?r=oidc/discovery&school=DEMO', 'index.php?r=careers/institution&slug=credora-demo-college'] as $p) check('public', $base . $p, TMP . '/edv_public', $seen);
echo "\nChecked $checked pages, " . ($fail ? "$fail problem(s)" : 'no problems') . ".\n";
exit($fail ? 1 : 0);
