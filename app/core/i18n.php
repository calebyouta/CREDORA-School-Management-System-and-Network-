<?php
/** Localization — English source strings, French dictionary in lang/fr.php (SRS 13.5). */

function i18n_boot(): void
{
    if (PHP_SAPI !== 'cli' && isset($_GET['lang']) && in_array($_GET['lang'], ['en', 'fr'], true)) {
        $_SESSION['lang'] = $_GET['lang'];
    }
    $GLOBALS['EDV_LANG'] = $_SESSION['lang'] ?? config('default_language', 'en');
    $GLOBALS['EDV_DICT'] = [];
    if ($GLOBALS['EDV_LANG'] === 'fr') {
        $GLOBALS['EDV_DICT'] = require EDV_ROOT . '/lang/fr.php';
        // Additional strings (website, documents, setup, demo, platform) live in lang/fr_more.php
        if (is_file(EDV_ROOT . '/lang/fr_more.php')) $GLOBALS['EDV_DICT'] = (require EDV_ROOT . '/lang/fr_more.php') + $GLOBALS['EDV_DICT'];
        // Translator aid: when storage/i18n_collect.flag exists, untranslated strings are logged
        $GLOBALS['EDV_COLLECT'] = is_file(EDV_ROOT . '/storage/i18n_collect.flag');
    }
}

function lang(): string
{
    return $GLOBALS['EDV_LANG'] ?? 'en';
}

function set_lang(string $l): void
{
    if (in_array($l, ['en', 'fr'], true)) {
        $_SESSION['lang'] = $l;
        i18n_boot();
    }
}

/** Translate an English source string; supports :placeholders. */
function t(string $s, array $vars = []): string
{
    $out = $GLOBALS['EDV_DICT'][$s] ?? $s;
    if (!empty($GLOBALS['EDV_COLLECT']) && $out === $s && $s !== '' && preg_match('/[a-z]/', $s)) @file_put_contents(EDV_ROOT . '/storage/logs/missing_fr.txt', $s . "
", FILE_APPEND | LOCK_EX);
    foreach ($vars as $k => $v) $out = str_replace(':' . $k, (string)$v, $out);
    return $out;
}

function lang_switch_url(string $l): string
{
    $qs = $_GET;
    $qs['lang'] = $l;
    return 'index.php?' . http_build_query($qs);
}
