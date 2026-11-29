<?php
/** CV documents: professional A4 templates with photo, rendered as one HTML document that serves both the
 *  on-screen preview and the downloadable PDF (Dompdf). Layout uses floats/tables only (Dompdf-safe). */

const CV_TEMPLATES = ['modern' => 'Modern', 'classic' => 'Classic', 'executive' => 'Executive', 'academic' => 'Academic', 'ats' => 'ATS-friendly'];
const CV_PRO_TEMPLATES = ['executive', 'academic'];
const CV_ACCENTS = ['#1F47C9', '#0F2A5F', '#0F766E', '#15803D', '#9F1239', '#334155', '#B7791F', '#6D28D9'];

/** Photo prepared for print: centre-cropped square (or circle with transparency) as a data URI. */
function cv_photo_data(?string $path, bool $circle, int $size = 360): ?string
{
    if (!$path || !function_exists('imagecreatetruecolor')) return null;
    $full = realpath(EDV_ROOT . '/storage/uploads/' . $path);
    $base = realpath(EDV_ROOT . '/storage/uploads');
    if (!$full || !$base || !str_starts_with($full, $base) || !is_file($full)) return null;
    $src = @imagecreatefromstring((string)file_get_contents($full));
    if (!$src) return null;
    $w = imagesx($src); $h = imagesy($src); $s = min($w, $h);
    $dst = imagecreatetruecolor($size, $size);
    imagealphablending($dst, false); imagesavealpha($dst, true);
    imagefill($dst, 0, 0, imagecolorallocatealpha($dst, 0, 0, 0, 127));
    imagecopyresampled($dst, $src, 0, 0, (int)(($w - $s) / 2), (int)(($h - $s) / 4), $size, $size, $s, $s); // bias upwards: keep the face
    if ($circle) {
        $r = $size / 2; $clear = imagecolorallocatealpha($dst, 0, 0, 0, 127);
        for ($y = 0; $y < $size; $y++) for ($x = 0; $x < $size; $x++) {
            if ((($x - $r + .5) ** 2 + ($y - $r + .5) ** 2) > $r * $r) imagesetpixel($dst, $x, $y, $clear);
        }
    }
    ob_start(); $circle ? imagepng($dst, null, 6) : imagejpeg($dst, null, 88); $bin = (string)ob_get_clean();
    return 'data:image/' . ($circle ? 'png' : 'jpeg') . ';base64,' . base64_encode($bin);
}

function cv_period(array $i): string
{
    $d = fn($x) => $x ? date('m/Y', strtotime($x)) : '';
    $a = $d($i['start'] ?? null);
    $b = !empty($i['current']) ? t('Present') : $d($i['end'] ?? null);
    return trim($a . ($a && $b ? ' – ' : '') . $b);
}

/** Complete HTML document for a CV (A4, 794px wide at 96 dpi). */
function cv_document_html(array $cv, string $tpl): string
{
    $tpl = array_key_exists($tpl, CV_TEMPLATES) ? $tpl : 'modern';
    $acc = in_array($cv['accent'] ?? '', CV_ACCENTS, true) ? $cv['accent'] : '#1F47C9';
    $showPhoto = $tpl !== 'ats' && ($cv['show_photo'] ?? true) && !empty($cv['photo']);
    $photo = $showPhoto ? cv_photo_data($cv['photo'], in_array($tpl, ['modern', 'executive'], true)) : null;
    $E = fn($s) => htmlspecialchars((string)$s, ENT_QUOTES, 'UTF-8');
    $nl = fn($s) => nl2br($E($s));
    $sections = ['experience' => 'Professional experience', 'education' => 'Education', 'certifications' => 'Certificates & qualifications', 'workshops' => 'Training & workshops', 'achievements' => 'Achievements', 'publications' => 'Publications', 'projects' => 'Projects'];
    $entries = function (string $k) use ($cv, $E, $nl): string {
        $h = '';
        foreach ($cv[$k] ?? [] as $i) {
            $h .= '<div class="entry"><table class="eh"><tr><td class="et">' . $E($i['title']) . '</td><td class="ed">' . $E(cv_period($i)) . '</td></tr></table>'
                . ($i['organization'] ? '<div class="eo">' . $E($i['organization']) . ($i['location'] ? ', ' . $E($i['location']) : '') . (!empty($i['verified']) ? ' <span class="ver">✓ ' . $E(t('verified')) . '</span>' : '') . '</div>' : '')
                . ($i['description'] ? '<div class="edesc">' . $nl($i['description']) . '</div>' : '') . '</div>';
        }
        return $h;
    };
    $main = '';
    if (!empty($cv['summary'])) $main .= '<h2>' . $E(t('Profile')) . '</h2><p class="summary">' . $nl($cv['summary']) . '</p>';
    foreach ($sections as $k => $label) if (!empty($cv[$k])) $main .= '<h2>' . $E(t($label)) . '</h2>' . $entries($k);
    if (!empty($cv['include_references'])) $main .= '<h2>' . $E(t('References')) . '</h2><p>' . $E(t('Available on request.')) . '</p>';
    $contact = array_filter(['email' => $cv['email'] ?? '', 'phone' => $cv['phone'] ?? '', 'location' => $cv['location'] ?? '']);
    $labels = ['email' => t('Email'), 'phone' => t('Phone'), 'location' => t('Location')];
    $teach = array_filter([t('Subjects') => $cv['subjects'] ?? '', t('Levels') => $cv['levels'] ?? '', t('Experience') => ($cv['experience_years'] ?? '') !== '' && ($cv['experience_years'] ?? null) !== null ? (int)$cv['experience_years'] . ' ' . t('years') : '']);
    $skills = $cv['skills'] ?? []; $langs = $cv['languages'] ?? [];
    $foot = '<div class="foot">' . $E(t('Generated with CREDORA from the candidate’s own profile.')) . '</div>';

    $css = '@page { margin: 0; } * { box-sizing: border-box; } body { margin: 0; font-family: "DejaVu Sans", Arial, sans-serif; font-size: 10pt; color: #222831; line-height: 1.36; }
      h1 { margin: 0; line-height: 1.15; } h2 { font-size: 10.5pt; text-transform: uppercase; letter-spacing: 1.4px; margin: 13px 0 6px; color: ' . $acc . '; }
      p { margin: 0 0 5px; } .entry { margin-bottom: 7px; page-break-inside: avoid; } .ver { font-family: "DejaVu Sans", sans-serif; } table.eh { width: 100%; border-collapse: collapse; } .et { font-weight: bold; font-size: 10.2pt; padding: 0; } .ed { text-align: right; white-space: nowrap; color: #5b6170; font-size: 8.8pt; padding: 0 0 0 8px; vertical-align: top; }
      .eo { color: #3d4452; font-style: italic; font-size: 9.3pt; } .edesc { margin-top: 2px; font-size: 9.3pt; color: #333a46; } .ver { color: #15803D; font-style: normal; font-size: 8pt; } .summary { font-size: 9.8pt; }
      .foot { margin-top: 18px; font-size: 7pt; color: #9aa0ab; } .tag { display: inline-block; padding: 2px 7px; margin: 0 4px 4px 0; border-radius: 9px; font-size: 8.4pt; }';
    switch ($tpl) {
        case 'modern':
            $css .= '.sidebg { position: fixed; top: 0; left: 0; bottom: 0; width: 250px; background: ' . $acc . '; } .side { position: absolute; top: 0; left: 0; width: 250px; padding: 34px 24px; color: #fff; } .main { margin-left: 250px; padding: 34px 34px 30px 30px; }
              .side h3 { font-size: 9pt; text-transform: uppercase; letter-spacing: 1.6px; margin: 18px 0 6px; padding-bottom: 4px; border-bottom: 1px solid rgba(255,255,255,.35); color: #fff; } .side .k { font-size: 7.6pt; text-transform: uppercase; letter-spacing: 1px; opacity: .75; margin-top: 6px; } .side .v { font-size: 9pt; word-wrap: break-word; }
              .photo { width: 150px; height: 150px; display: block; margin: 0 auto 8px; } .side .tag { background: rgba(255,255,255,.18); color: #fff; } .main h1 { font-size: 25pt; color: #151a24; } .headline { font-size: 11.5pt; color: ' . $acc . '; margin: 3px 0 4px; font-weight: bold; } .main h2 { border-bottom: 2px solid ' . $acc . '; padding-bottom: 3px; }';
            $side = ($photo ? '<img class="photo" src="' . $photo . '" alt="">' : '')
                . ($contact ? '<h3>' . $E(t('Contact')) . '</h3>' . implode('', array_map(fn($k, $v) => '<div class="k">' . $E($labels[$k]) . '</div><div class="v">' . $E($v) . '</div>', array_keys($contact), $contact)) : '')
                . ($teach ? '<h3>' . $E(t('Teaching')) . '</h3>' . implode('', array_map(fn($k, $v) => '<div class="k">' . $E($k) . '</div><div class="v">' . $E($v) . '</div>', array_keys($teach), $teach)) : '')
                . ($skills ? '<h3>' . $E(t('Skills')) . '</h3>' . implode('', array_map(fn($s) => '<span class="tag">' . $E($s) . '</span>', $skills)) : '')
                . ($langs ? '<h3>' . $E(t('Languages')) . '</h3>' . implode('', array_map(fn($s) => '<div class="v">' . $E($s) . '</div>', $langs)) : '');
            $body = '<div class="sidebg"></div><div class="side">' . $side . '</div><div class="main"><h1>' . $E($cv['name']) . '</h1><div class="headline">' . $E($cv['headline']) . '</div>' . $main . $foot . '</div>';
            break;
        case 'executive':
            $css .= '.band { background: #151A2E; color: #fff; padding: 30px 40px 26px; } .band table { width: 100%; border-collapse: collapse; } .band h1 { font-size: 26pt; letter-spacing: .5px; } .band .headline { color: #DCE3F7; font-size: 12pt; font-weight: bold; margin-top: 4px; }
              .band .bar { height: 4px; width: 60px; background: ' . $acc . '; margin: 10px 0; } .band .c { font-size: 8.8pt; color: #d9dce6; } .photo { width: 120px; height: 120px; } .cols { padding: 6px 40px 30px; } .right { float: right; width: 30%; } .left { margin-right: 34%; }
              .right h3 { font-size: 9pt; text-transform: uppercase; letter-spacing: 1.4px; color: #151A2E; margin: 16px 0 6px; padding-bottom: 3px; border-bottom: 2px solid ' . $acc . '; } .right .v { font-size: 9pt; margin-bottom: 3px; } .right .tag { background: #EEF1F8; color: #151A2E; } h2 { color: #151A2E; border-left: 4px solid ' . $acc . '; padding-left: 8px; }';
            $body = '<div class="band"><table><tr>' . ($photo ? '<td style="width:140px"><img class="photo" src="' . $photo . '" alt=""></td>' : '') . '<td><h1>' . $E($cv['name']) . '</h1><div class="headline">' . $E($cv['headline']) . '</div><div class="bar"></div><div class="c">' . $E(implode('   ·   ', $contact)) . '</div></td></tr></table></div>'
                . '<div class="cols"><div class="right">'
                . ($teach ? '<h3>' . $E(t('Teaching')) . '</h3>' . implode('', array_map(fn($k, $v) => '<div class="v"><b>' . $E($k) . ':</b> ' . $E($v) . '</div>', array_keys($teach), $teach)) : '')
                . ($skills ? '<h3>' . $E(t('Skills')) . '</h3>' . implode('', array_map(fn($s) => '<span class="tag">' . $E($s) . '</span>', $skills)) : '')
                . ($langs ? '<h3>' . $E(t('Languages')) . '</h3>' . implode('', array_map(fn($s) => '<div class="v">' . $E($s) . '</div>', $langs)) : '')
                . '</div><div class="left">' . $main . '</div><div style="clear:both"></div>' . $foot . '</div>';
            break;
        case 'academic':
            $css .= 'body { font-family: "DejaVu Serif", Georgia, serif; } .wrap { padding: 30px 50px 24px; } .head { text-align: center; border-bottom: 1px solid #222; padding-bottom: 8px; } .head h1 { font-size: 23pt; font-weight: normal; letter-spacing: 1px; } .head .headline { font-style: italic; font-size: 11pt; margin-top: 3px; } .head .c { font-size: 9pt; color: #444; margin-top: 5px; }
              .photo { width: 96px; height: 96px; display: block; margin: 0 auto 8px; border: 1px solid #ccc; } h2 { color: #111; font-size: 10.5pt; letter-spacing: 2px; border-bottom: 1px solid ' . $acc . '; padding-bottom: 2px; } .grid td { padding: 1px 10px 1px 0; vertical-align: top; font-size: 9.4pt; }';
            $extra = ($teach ? '<h2>' . $E(t('Teaching')) . '</h2><table class="grid">' . implode('', array_map(fn($k, $v) => '<tr><td><b>' . $E($k) . '</b></td><td>' . $E($v) . '</td></tr>', array_keys($teach), $teach)) . '</table>' : '')
                . ($skills ? '<h2>' . $E(t('Skills')) . '</h2><p>' . $E(implode(' · ', $skills)) . '</p>' : '') . ($langs ? '<h2>' . $E(t('Languages')) . '</h2><p>' . $E(implode(' · ', $langs)) . '</p>' : '');
            $body = '<div class="wrap"><div class="head">' . ($photo ? '<img class="photo" src="' . $photo . '" alt="">' : '') . '<h1>' . $E($cv['name']) . '</h1><div class="headline">' . $E($cv['headline']) . '</div><div class="c">' . $E(implode('  ·  ', $contact)) . '</div></div>' . $main . $extra . $foot . '</div>';
            break;
        case 'ats':
            $css .= '.wrap { padding: 40px 50px 30px; } h1 { font-size: 20pt; } .headline { font-size: 11pt; margin: 2px 0 4px; } .c { font-size: 9.5pt; } h2 { color: #000; border-bottom: 1px solid #000; letter-spacing: 1px; }';
            $extra = ($teach ? '<h2>' . $E(t('Teaching')) . '</h2>' . implode('', array_map(fn($k, $v) => '<p><b>' . $E($k) . ':</b> ' . $E($v) . '</p>', array_keys($teach), $teach)) : '')
                . ($skills ? '<h2>' . $E(t('Skills')) . '</h2><p>' . $E(implode(', ', $skills)) . '</p>' : '') . ($langs ? '<h2>' . $E(t('Languages')) . '</h2><p>' . $E(implode(', ', $langs)) . '</p>' : '');
            $body = '<div class="wrap"><h1>' . $E($cv['name']) . '</h1><div class="headline">' . $E($cv['headline']) . '</div><div class="c">' . $E(implode(' | ', $contact)) . '</div>' . $main . $extra . $foot . '</div>';
            break;
        default: // classic
            $css .= '.wrap { padding: 30px 46px 24px; } .head { width: 100%; border-collapse: collapse; border-bottom: 3px solid ' . $acc . '; } .head td { vertical-align: middle; padding-bottom: 12px; } .head h1 { font-size: 24pt; color: #151a24; } .headline { font-size: 11.5pt; color: ' . $acc . '; font-weight: bold; margin: 3px 0 6px; }
              .c { font-size: 9pt; color: #444b58; } .photo { width: 112px; height: 132px; border-radius: 6px; } h2 { border-bottom: 1px solid #d7dbe3; padding-bottom: 3px; } .two { width: 100%; border-collapse: collapse; margin-top: 4px; } .two td { vertical-align: top; width: 50%; padding-right: 14px; } .tag { background: #EEF1F8; color: #222831; }';
            $extra = ($teach ? '<h2>' . $E(t('Teaching')) . '</h2>' . implode('', array_map(fn($k, $v) => '<p><b>' . $E($k) . ':</b> ' . $E($v) . '</p>', array_keys($teach), $teach)) : '')
                . ($skills ? '<h2>' . $E(t('Skills')) . '</h2><div>' . implode('', array_map(fn($s) => '<span class="tag">' . $E($s) . '</span>', $skills)) . '</div>' : '')
                . ($langs ? '<h2>' . $E(t('Languages')) . '</h2><p>' . $E(implode(' · ', $langs)) . '</p>' : '');
            $body = '<div class="wrap"><table class="head"><tr><td><h1>' . $E($cv['name']) . '</h1><div class="headline">' . $E($cv['headline']) . '</div><div class="c">' . $E(implode('   ·   ', $contact)) . '</div></td>' . ($photo ? '<td style="width:120px;text-align:right"><img class="photo" src="' . $photo . '" alt=""></td>' : '') . '</tr></table>' . $main . $extra . $foot . '</div>';
    }
    return '<!doctype html><html lang="' . $E(lang()) . '"><head><meta charset="utf-8"><title>' . $E($cv['name']) . ' — CV</title><style>' . $css . '</style></head><body>' . $body . '</body></html>';
}

/** Plain letter document (cover letters). */
function letter_document_html(string $text, array $cv): string
{
    $E = fn($s) => htmlspecialchars((string)$s, ENT_QUOTES, 'UTF-8');
    $acc = in_array($cv['accent'] ?? '', CV_ACCENTS, true) ? $cv['accent'] : '#1F47C9';
    return '<!doctype html><html><head><meta charset="utf-8"><style>@page{margin:0} body{margin:0;font-family:"DejaVu Sans",Arial,sans-serif;font-size:10.5pt;color:#222831;line-height:1.55} .wrap{padding:48px 60px} .h{border-bottom:3px solid ' . $acc . ';padding-bottom:10px;margin-bottom:26px} h1{margin:0;font-size:20pt} .c{font-size:9pt;color:#555}</style></head><body><div class="wrap"><div class="h"><h1>' . $E($cv['name'] ?? '') . '</h1><div class="c">' . $E(implode('  ·  ', array_filter([$cv['email'] ?? '', $cv['phone'] ?? '', $cv['location'] ?? '']))) . '</div></div>' . nl2br($E($text)) . '</div></body></html>';
}

/** Stream an HTML document as a PDF download. */
function pdf_download(string $html, string $filename): never
{
    require_once EDV_ROOT . '/app/vendor/autoload.php';
    $opt = new \Dompdf\Options();
    $opt->set('isRemoteEnabled', false);
    $opt->set('isHtml5ParserEnabled', true);
    $opt->set('dpi', 96);
    $opt->set('defaultFont', 'DejaVu Sans');
    $opt->set('chroot', EDV_ROOT);
    $tmp = EDV_ROOT . '/storage/tmp';
    if (!is_dir($tmp)) @mkdir($tmp, 0775, true);
    $opt->set('tempDir', $tmp);
    $pdf = new \Dompdf\Dompdf($opt);
    $pdf->loadHtml($html, 'UTF-8');
    $pdf->setPaper('A4');
    $pdf->render();
    $out = $pdf->output();
    header('Content-Type: application/pdf');
    header('Content-Disposition: attachment; filename="' . preg_replace('/[^A-Za-z0-9._-]+/', '-', $filename) . '"');
    header('Content-Length: ' . strlen($out));
    header('Cache-Control: private, no-store');
    echo $out;
    exit;
}
