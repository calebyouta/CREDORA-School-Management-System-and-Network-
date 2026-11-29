<?php
/** Per-school colour theme (schools.primary_color): recolours the school system and its printed documents. */

function theme_presets(): array
{
    return [
        '#1F47C9' => 'CREDORA blue', '#3B3FD8' => 'Indigo', '#0E9F8F' => 'Teal', '#15803D' => 'Forest green',
        '#9F1239' => 'Maroon', '#7C3AED' => 'Purple', '#C2410C' => 'Burnt orange', '#334155' => 'Slate',
    ];
}

function theme_valid(?string $hex): ?string
{
    $hex = strtoupper(trim((string)$hex));
    return preg_match('/^#[0-9A-F]{6}$/', $hex) ? $hex : null;
}

/** Mix a colour with another (ratio 0..1 of $with). */
function theme_mix(string $hex, string $with, float $ratio): string
{
    $a = sscanf($hex, '#%02x%02x%02x'); $b = sscanf($with, '#%02x%02x%02x');
    $c = array_map(fn($i) => (int) round($a[$i] * (1 - $ratio) + $b[$i] * $ratio), [0, 1, 2]);
    return sprintf('#%02X%02X%02X', ...$c);
}

/** CSS variables for the current school's colour, or '' to keep the default CREDORA theme. */
function theme_css(?string $hex): string
{
    $c = theme_valid($hex);
    if (!$c) return '';
    [$r, $g, $b] = sscanf($c, '#%02x%02x%02x');
    $dark = theme_mix($c, '#000000', .28); $light = theme_mix($c, '#FFFFFF', .28);
    return '<style>:root{--bs-primary:' . $c . ';--bs-primary-rgb:' . "$r,$g,$b" . ';--bs-link-color:' . $c . ';--bs-link-color-rgb:' . "$r,$g,$b" . ';--bs-link-hover-color:' . $dark
        . ';--edv-indigo:' . $c . ';--edv-indigo-dark:' . $dark . ';--grad:linear-gradient(120deg,' . $dark . ' 0%,' . $c . ' 55%,' . $light . ' 100%)'
        . ';--edv-side1:' . theme_mix($c, '#000000', .55) . ';--edv-side2:' . theme_mix($c, '#000000', .32) . ';--edv-side3:' . theme_mix($c, '#000000', .45)
        . ';--doc-indigo:' . $c . ';--doc-c1:' . $c . ';--doc-c2:' . $dark . ';--doc-c3:' . $light . '}</style><meta name="theme-color" content="' . $c . '">';
}

function school_theme_css(): string
{
    $s = function_exists('school') ? school() : null;
    return $s ? theme_css($s['primary_color'] ?? null) : '';
}
