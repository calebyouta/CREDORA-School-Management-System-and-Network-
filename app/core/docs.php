<?php
/**
 * Printable documents (report cards, mark sheets, broadsheets, receipts, lists, GCE slips).
 * A4 pages with the official bilingual Cameroon header, rendered as HTML and saved as PDF from the browser.
 */

function doc_layout_start(string $title, bool $landscape = false): void
{
    html_head($title, '<link href="' . asset('css/docs.css') . '" rel="stylesheet">' . school_theme_css() . ($landscape ? '<style>@page { size: A4 landscape; margin: 0; }</style>' : ''));
    echo '<body class="app-doc' . ($landscape ? ' doc-landscape' : '') . '">';
    echo '<div class="doc-toolbar no-print"><div class="doc-toolbar-inner">'
        . '<button type="button" class="btn btn-sm btn-light" onclick="history.length > 1 ? history.back() : window.close()"><i class="bi bi-arrow-left"></i> ' . e(t('Back')) . '</button>'
        . '<div class="doc-toolbar-title"><span class="brand-mark">C</span><span>' . e($title) . '</span></div>'
        . '<button type="button" class="btn btn-sm btn-gradient" onclick="print()"><i class="bi bi-printer"></i> ' . e(t('Print / Save as PDF')) . '</button>'
        . '</div></div><div class="doc-stack">';
}

function doc_layout_end(): void
{
    echo '</div><script src="' . asset('vendor/qrcode/qrcode.js') . '"></script><script>document.querySelectorAll("[data-qr]").forEach(function(el){try{var q=qrcode(0,"M");q.addData(el.getAttribute("data-qr"));q.make();el.innerHTML=q.createSvgTag({cellSize:2,margin:0,scalable:true});}catch(e){}});</script>';
    html_foot();
}

/** One A4 page. Use several for multi-page documents (slips, report cards per student). */
function doc_page_open(string $extra = ''): string
{
    return '<section class="doc-page ' . e($extra) . '">';
}

function doc_page_close(): string
{
    return '</section>';
}

/** School crest: uploaded logo, or a generated shield with the school initials. */
function doc_crest(array $s, int $size = 74): string
{
    if (!empty($s['logo'])) return '<img class="doc-crest" src="' . e(file_url($s['logo'])) . '" alt="" width="' . $size . '" height="' . $size . '">';
    $ini = school_initials((string)$s['name']);
    $id = 'g' . substr(md5($s['name']), 0, 6);
    return '<svg class="doc-crest" width="' . $size . '" height="' . (int)($size * 1.12) . '" viewBox="0 0 100 112" aria-hidden="true">'
        . '<defs><linearGradient id="' . $id . '" x1="0" y1="0" x2="1" y2="1"><stop offset="0" style="stop-color:var(--doc-c2,#1F47C9)"/><stop offset="1" style="stop-color:var(--doc-c3,#D99A00)"/></linearGradient></defs>'
        . '<path d="M50 3 L94 18 V54 C94 82 74 101 50 109 C26 101 6 82 6 54 V18 Z" fill="url(#' . $id . ')"/>'
        . '<path d="M50 11 L86 23 V54 C86 77 70 93 50 100 C30 93 14 77 14 54 V23 Z" fill="none" stroke="rgba(255,255,255,.55)" stroke-width="2"/>'
        . '<text x="50" y="47" text-anchor="middle" font-family="Poppins, sans-serif" font-weight="700" font-size="' . (strlen($ini) > 3 ? 19 : 23) . '" fill="#fff">' . e($ini) . '</text>'
        . '<path d="M30 62 L50 54 L70 62 L50 70 Z" fill="#fff"/><path d="M38 66 V76 C44 81 56 81 62 76 V66 L50 71 Z" fill="#fff" opacity=".9"/>'
        . '</svg>';
}

function school_initials(string $name): string
{
    $skip = ['of', 'the', 'and', 'de', 'du', 'des', 'la', 'le', 'et', '&'];
    $ini = '';
    foreach (preg_split('/\s+/u', trim($name)) as $w) if ($w !== '' && !in_array(mb_strtolower($w), $skip, true)) $ini .= mb_strtoupper(mb_substr($w, 0, 1));
    return mb_substr($ini, 0, 4) ?: 'E';
}

/** Official bilingual header used on every school document. */
function doc_header(array $s, string $title = '', string $subtitle = ''): string
{
    $contact = implode(' · ', array_filter([$s['address'] ?? '', $s['phone'] ?? '', $s['email'] ?? '']));
    $h = '<header class="doc-head">'
        . '<div class="doc-state"><strong>REPUBLIC OF CAMEROON</strong><em>Peace – Work – Fatherland</em><span class="stars">✶ ✶ ✶</span><strong>MINISTRY OF SECONDARY EDUCATION</strong></div>'
        . '<div class="doc-school">' . doc_crest($s) . '<div class="doc-school-name">' . e($s['name']) . '</div>' . (!empty($s['campus_name']) ? '<div class="doc-campus">' . e($s['campus_name']) . '</div>' : '')
        . (!empty($s['motto']) ? '<div class="doc-motto">' . e($s['motto']) . '</div>' : '')
        . ($contact ? '<div class="doc-contact">' . e($contact) . '</div>' : '') . '</div>'
        . '<div class="doc-state"><strong>RÉPUBLIQUE DU CAMEROUN</strong><em>Paix – Travail – Patrie</em><span class="stars">✶ ✶ ✶</span><strong>MINISTÈRE DES ENSEIGNEMENTS SECONDAIRES</strong></div>'
        . '</header><div class="doc-rule"></div>';
    if ($title !== '') $h .= '<div class="doc-title"><h1>' . e($title) . '</h1>' . ($subtitle !== '' ? '<div class="doc-subtitle">' . e($subtitle) . '</div>' : '') . '</div>';
    return $h;
}

/** Label/value grid, e.g. student identity block. $items = [[label, value, wide?], ...] */
function doc_info(array $items, int $cols = 3): string
{
    $h = '<div class="doc-info" style="--cols:' . $cols . '">';
    foreach ($items as $it) $h .= '<div class="doc-info-item' . (!empty($it[2]) ? ' wide' : '') . '"><span>' . e($it[0]) . '</span><strong>' . e((string)$it[1]) . '</strong></div>';
    return $h . '</div>';
}

function doc_signatures(array $labels): string
{
    $h = '<div class="doc-signs" style="--n:' . count($labels) . '">';
    foreach ($labels as $l) $h .= '<div class="doc-sign"><div class="line"></div><span>' . e($l) . '</span></div>';
    return $h . '</div>';
}

/** Signed verification code for a document (type + id), checked by the public page site/verify. */
function verify_code(string $type, int $id): string
{
    return strtoupper(substr(hash_hmac('sha256', $type . '|' . $id, (string) config('app_key')), 0, 10));
}

function verify_url(string $type, int $id): string
{
    return base_url(url('site/verify', ['t' => $type, 'id' => $id, 'c' => verify_code($type, $id)]));
}

/** QR code + code text that anyone can scan to check the document online. */
function doc_qr(string $type, int $id, string $class = ''): string
{
    return '<div class="doc-qr ' . e($class) . '"><div class="qr" data-qr="' . e(verify_url($type, $id)) . '"></div><span><b>' . e(t('Scan to verify')) . '</b>' . e(verify_code($type, $id)) . '</span></div>';
}

function doc_footer(string $ref = '', string $verifyType = '', int $verifyId = 0): string
{
    return ($verifyType ? doc_qr($verifyType, $verifyId, 'in-footer') : '') . '<footer class="doc-foot"><span>' . e(t('Generated on')) . ' ' . e(date('d/m/Y H:i')) . ($ref !== '' ? ' · ' . e(t('Ref.')) . ' ' . e($ref) : '') . '</span>'
        . '<span class="doc-powered"><span class="brand-mark sm">C</span> ' . e(t('Generated with')) . ' <strong>CREDORA</strong> · ' . e(t('School Management System')) . '</span></footer>';
}

function doc_watermark(string $text): string
{
    return '<div class="doc-watermark" aria-hidden="true">' . e($text) . '</div>';
}

/**
 * One ID card (CR80, 85.6 × 54 mm): front and back side by side so the pair can be folded and laminated.
 * $d = kind ('student'|'staff'), name, number, photo (stored path|null), lines [[label, value]], year, valid, emergency, ref
 */
function doc_id_card(array $s, array $d): string
{
    $staff = $d['kind'] === 'staff';
    $title = $staff ? ['STAFF IDENTITY CARD', 'CARTE PROFESSIONNELLE'] : ['STUDENT IDENTITY CARD', 'CARTE D’IDENTITÉ SCOLAIRE'];
    $photo = !empty($d['photo']) ? '<img src="' . e(file_url($d['photo'])) . '" alt="">' : '<span>' . e(initials($d['name'])) . '</span>';
    $lines = '';
    foreach ($d['lines'] as [$l, $v]) $lines .= '<div class="idc-f"><span>' . e($l) . '</span><b>' . e((string)$v) . '</b></div>';
    $front = '<div class="idc idc-front' . ($staff ? ' staff' : '') . '"><div class="idc-mark">' . doc_crest($s, 120) . '</div>'
        . '<div class="idc-head">' . doc_crest($s, 26) . '<div class="idc-hd"><div class="idc-school">' . e($s['name']) . '</div><div class="idc-state">REPUBLIC OF CAMEROON · RÉPUBLIQUE DU CAMEROUN</div></div></div>'
        . '<div class="idc-title"><span>' . e($title[0]) . '</span><i>' . e($title[1]) . '</i></div>'
        . '<div class="idc-body"><div class="idc-photo">' . $photo . '</div><div class="idc-info"><div class="idc-name">' . e(mb_strtoupper($d['name'])) . '</div><div class="idc-no"><span>' . e($staff ? 'Staff no.' : 'Matricule') . '</span>' . e($d['number']) . '</div>' . $lines . '</div></div>'
        . '<div class="idc-foot"><div><span>' . e(t('Academic year')) . '</span><b>' . e($d['year']) . '</b></div><div><span>' . e(t('Valid until')) . '</span><b>' . e($d['valid']) . '</b></div><div class="idc-sig"><div class="line"></div><span>' . e(t('Principal')) . '</span></div></div></div>';
    $back = '<div class="idc idc-back"><div class="idc-mark">' . doc_crest($s, 120) . '</div>'
        . '<div class="idc-bhead">' . doc_crest($s, 18) . '<span>' . e($s['name']) . '</span></div>'
        . '<div class="idc-bbody"><div class="idc-terms"><p>' . e('This card is the property of the school. It must be carried at all times on school premises and shown on request. If found, please return it to the school.') . '</p>'
        . '<p class="fr">' . e('Cette carte est la propriété de l’établissement. Elle doit être portée dans l’enceinte de l’établissement et présentée sur demande. En cas de perte, merci de la retourner à l’établissement.') . '</p>'
        . ($d['emergency'] ? '<div class="idc-f"><span>' . e(t('Emergency contact')) . '</span><b>' . e($d['emergency']) . '</b></div>' : '')
        . '<div class="idc-f"><span>' . e(t('Address')) . '</span><b>' . e(implode(' · ', array_filter([$s['address'] ?? '', $s['phone'] ?? '']))) . '</b></div></div>'
        . (!empty($d['verify']) ? '<div class="idc-qrbox"><div class="idc-qr" data-qr="' . e(verify_url($d['verify'][0], $d['verify'][1])) . '"></div><span>' . e(t('Scan to verify')) . '</span></div>' : '') . '</div>'
        . '<div class="idc-bfoot"><span>' . e($d['ref']) . '</span><span>CREDORA · ' . e(t('School Management System')) . '</span></div></div>';
    return '<div class="idc-pair">' . $front . $back . '</div>';
}

/** Documents a school on the Free plan may generate. Every other document needs a paid plan. */
const FREE_PLAN = 'starter';
const FREE_DOCS = ['staff_list', 'students_list', 'marksheet'];

function doc_allowed(string $doc): bool
{
    $s = function_exists('school') ? school() : null;
    return !$s || $s['plan_code'] !== FREE_PLAN || in_array($doc, FREE_DOCS, true);
}

/** Stop here with an upgrade page when the school's plan does not include this document. */
function require_doc(string $doc, string $label = ''): void
{
    if (doc_allowed($doc)) return;
    audit('documents.upgrade_required', 'document', null, 'denied', ['doc' => $doc]);
    sms_layout_start(t('Upgrade to generate this document'));
    echo '<div class="card shadow-sm" style="max-width:720px"><div class="card-body p-4 text-center">'
        . '<span class="icon-chip mx-auto mb-3"><i class="bi bi-lock"></i></span>'
        . '<h2 class="h4">' . e($label ?: t('This document is part of the paid plans')) . '</h2>'
        . '<p class="text-muted">' . e(t('Your school is on the Free plan: every feature works, and you can print staff lists, student lists and mark sheets. Report cards, transcripts, ID cards, receipts, timetables, certificates and the other official documents are included in Essential and Complete.')) . '</p>'
        . '<div class="d-flex flex-wrap justify-content-center gap-2"><a class="btn btn-primary" href="' . e(url('site/pricing')) . '"><i class="bi bi-stars"></i> ' . e(t('See plans')) . '</a><a class="btn btn-light" href="' . e(url('site/contact', ['topic' => 'plan'])) . '">' . e(t('Talk to us')) . '</a><a class="btn btn-light" href="javascript:history.back()">' . e(t('Back')) . '</a></div>'
        . '</div></div>';
    sms_layout_end();
    exit;
}

/** Human, bilingual-friendly payment method label. */
function pay_method_label(string $m): string
{
    return ['cash' => 'Cash / Espèces', 'mtn_momo' => 'MTN Mobile Money', 'orange_money' => 'Orange Money', 'bank' => 'Bank transfer / Virement', 'bank_transfer' => 'Bank transfer / Virement', 'cheque' => 'Cheque / Chèque'][$m] ?? ucwords(str_replace('_', ' ', $m));
}

/** Mark formatting: 2 decimals, or a dash. */
function fmark($v): string
{
    return $v === null || $v === '' ? '—' : number_format((float)$v, 2, '.', '');
}

/** Rank with ties: [id => value] → [id => position], highest value first. */
function rank_positions(array $values): array
{
    $values = array_filter($values, fn($v) => $v !== null);
    arsort($values);
    $out = []; $pos = 0; $i = 0; $prev = null;
    foreach ($values as $k => $v) { $i++; if ($v !== $prev) $pos = $i; $out[$k] = $pos; $prev = $v; }
    return $out;
}

/** Cameroon O-Level mock grading from a percentage (A–C are passes). */
function gce_grade(?float $pct): array
{
    if ($pct === null) return ['—', t('Absent'), 0];
    foreach ([[85, 'A', 'Outstanding', 3], [70, 'B', 'Very good', 2], [60, 'C', 'Good', 1], [50, 'D', 'Pass', 0], [40, 'E', 'Pass', 0], [30, 'O', 'Subsidiary', 0], [0, 'F', 'Fail', 0]] as [$min, $g, $r, $pts]) {
        if ($pct >= $min) return [$g, t($r), $pts];
    }
    return ['F', t('Fail'), 0];
}

/** Amount in words — English. */
function amount_words_en(int $n): string
{
    if ($n === 0) return 'zero';
    $ones = ['', 'one', 'two', 'three', 'four', 'five', 'six', 'seven', 'eight', 'nine', 'ten', 'eleven', 'twelve', 'thirteen', 'fourteen', 'fifteen', 'sixteen', 'seventeen', 'eighteen', 'nineteen'];
    $tens = ['', '', 'twenty', 'thirty', 'forty', 'fifty', 'sixty', 'seventy', 'eighty', 'ninety'];
    $chunk = function (int $x) use ($ones, $tens): string {
        $w = [];
        if ($x >= 100) { $w[] = $ones[intdiv($x, 100)] . ' hundred'; $x %= 100; }
        if ($x >= 20) { $w[] = $tens[intdiv($x, 10)] . ($x % 10 ? '-' . $ones[$x % 10] : ''); }
        elseif ($x > 0) $w[] = $ones[$x];
        return implode(' ', $w);
    };
    $parts = [];
    foreach ([[1000000000, 'billion'], [1000000, 'million'], [1000, 'thousand'], [1, '']] as [$div, $name]) {
        if ($n >= $div) { $parts[] = trim($chunk(intdiv($n, $div)) . ' ' . $name); $n %= $div; }
    }
    return implode(' ', $parts);
}

/** Amount in words — French (with the usual 70/80/90 and "cent(s)/mille" rules). */
function amount_words_fr(int $n): string
{
    if ($n === 0) return 'zéro';
    $u = ['', 'un', 'deux', 'trois', 'quatre', 'cinq', 'six', 'sept', 'huit', 'neuf', 'dix', 'onze', 'douze', 'treize', 'quatorze', 'quinze', 'seize'];
    $below100 = function (int $x) use ($u): string {
        if ($x <= 16) return $u[$x];
        if ($x < 20) return 'dix-' . $u[$x - 10];
        $t = intdiv($x, 10); $r = $x % 10;
        $names = [2 => 'vingt', 3 => 'trente', 4 => 'quarante', 5 => 'cinquante', 6 => 'soixante'];
        if ($t <= 6) return $names[$t] . ($r === 1 ? ' et un' : ($r ? '-' . $u[$r] : ''));
        if ($t === 7) return 'soixante' . ($r === 1 ? ' et onze' : '-' . ($r + 10 <= 16 ? $u[$r + 10] : 'dix-' . $u[$r]));
        if ($t === 8) return 'quatre-vingt' . ($r ? '-' . $u[$r] : 's');
        return 'quatre-vingt-' . ($r + 10 <= 16 ? $u[$r + 10] : 'dix-' . $u[$r]);
    };
    $below1000 = function (int $x, bool $final) use ($below100, $u): string {
        $c = intdiv($x, 100); $r = $x % 100; $w = '';
        if ($c) $w = ($c > 1 ? $u[$c] . ' cent' . (!$r && $final ? 's' : '') : 'cent');
        if ($r) $w .= ($w ? ' ' : '') . $below100($r);
        return $w;
    };
    $parts = [];
    $billions = intdiv($n, 1000000000); $n %= 1000000000;
    $millions = intdiv($n, 1000000); $n %= 1000000;
    $thousands = intdiv($n, 1000); $rest = $n % 1000;
    if ($billions) $parts[] = $below1000($billions, true) . ' milliard' . ($billions > 1 ? 's' : '');
    if ($millions) $parts[] = $below1000($millions, true) . ' million' . ($millions > 1 ? 's' : '');
    if ($thousands) $parts[] = ($thousands === 1 ? '' : $below1000($thousands, false) . ' ') . 'mille';
    if ($rest) $parts[] = $below1000($rest, true);
    return trim(preg_replace('/\s+/', ' ', implode(' ', $parts)));
}
