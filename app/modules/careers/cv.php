<?php
/**
 * CV builder & cover letters (AI-FR-001..009, AC-010).
 * Integrity guardrail (AI-FR-005): CVs are assembled ONLY from the teacher's profile facts.
 * AI may only reword free-text fields; anything it introduces that is not in the profile is flagged.
 * Missing data is flagged for the teacher to complete — never filled in.
 * Output: professional A4 templates with photo, previewed live and downloaded as PDF (app/core/cv_render.php).
 */
require_once EDV_ROOT . '/app/modules/connect/_lib.php';
$a = action();

function cv_from_profile(int $uid, ?array $job = null): array
{
    $u = one('SELECT * FROM platform_users WHERE id=?', [$uid]);
    $p = one('SELECT * FROM teacher_profiles WHERE user_id=?', [$uid]) ?? [];
    $items = all('SELECT * FROM profile_items WHERE user_id=? ORDER BY is_current DESC, start_date DESC', [$uid]);
    $sec = fn($s) => array_values(array_map(fn($i) => ['title' => $i['title'], 'organization' => $i['organization'], 'location' => $i['location'], 'start' => $i['start_date'], 'end' => $i['end_date'], 'current' => (bool)$i['is_current'], 'description' => $i['description'], 'verified' => (bool)$i['verified']], array_filter($items, fn($i) => $i['section'] === $s)));
    $skills = array_column(array_filter($items, fn($i) => $i['section'] === 'skill'), 'title');
    if ($job && $job['skills']) {
        // Tailoring = re-ordering the teacher's OWN skills, never adding new ones
        $req = array_map(fn($s) => mb_strtolower(trim($s)), explode(',', $job['skills']));
        usort($skills, fn($a, $b) => (int)in_array(mb_strtolower($b), $req, true) <=> (int)in_array(mb_strtolower($a), $req, true));
    }
    $cv = [
        'name' => $u['name'], 'headline' => $p['headline'] ?? '', 'email' => $p['public_email'] ?: $u['email'], 'phone' => $p['public_phone'] ?: $u['phone'], 'location' => trim(($p['city'] ?? '') . ', ' . ($p['country'] ?? ''), ', '),
        'summary' => $p['bio'] ?? '', 'subjects' => $p['subjects'] ?? '', 'levels' => $p['levels'] ?? '', 'experience_years' => $p['experience_years'] ?? null,
        'experience' => $sec('experience'), 'education' => $sec('education'), 'certifications' => $sec('certification'), 'workshops' => $sec('workshop'), 'achievements' => $sec('achievement'),
        'publications' => $sec('publication'), 'projects' => $sec('project'), 'references' => [], 'skills' => $skills,
        'languages' => array_map(fn($i) => $i['title'] . ($i['description'] ? ' (' . $i['description'] . ')' : ''), array_filter($items, fn($i) => $i['section'] === 'language')),
        'include_references' => false, 'job' => $job ? ['id' => (int)$job['id'], 'title' => $job['title'], 'institution' => $job['iname'] ?? ''] : null,
        'photo' => $p['photo'] ?? null, 'show_photo' => true, 'accent' => CV_ACCENTS[0],
    ];
    $cv['_references_available'] = count($sec('reference'));
    return $cv;
}

function cv_missing(array $cv): array
{
    $m = [];
    if (empty($cv['photo'])) $m[] = t('Profile photo');
    if (!$cv['summary']) $m[] = t('Professional summary (biography)');
    if (!$cv['experience']) $m[] = t('Work experience');
    if (!$cv['education']) $m[] = t('Education');
    if (!$cv['certifications']) $m[] = t('Certificates / qualifications');
    if (count($cv['skills']) < 3) $m[] = t('At least 3 skills');
    if (!$cv['languages']) $m[] = t('Languages');
    if (!$cv['phone']) $m[] = t('Phone number');
    return $m;
}

/** Flag words/numbers in AI output that do not appear in the profile facts (AI-FR-005 guard). */
function fact_guard(string $out, string $facts): array
{
    $flags = [];
    $f = mb_strtolower($facts);
    preg_match_all('/\b(\d{2,4}|[A-Z][\p{L}]{3,}(?:\s+[A-Z][\p{L}]{2,})*)\b/u', $out, $m);
    $common = ['I', 'The', 'This', 'With', 'Dedicated', 'Experienced', 'Passionate', 'Teacher', 'Committed', 'Skilled', 'Educator', 'English', 'French', 'Cameroon', 'Je', 'Le', 'La', 'Les', 'Enseignant', 'Professeur', 'Fort', 'Doté', 'Dotée', 'Passionné', 'Passionnée'];
    foreach (array_unique($m[1]) as $tok) {
        if (in_array($tok, $common, true)) continue;
        if (!str_contains($f, mb_strtolower($tok))) $flags[] = $tok;
    }
    return array_slice($flags, 0, 12);
}

function cv_facts_text(array $cv): string
{
    $parts = [$cv['name'], $cv['headline'], $cv['summary'], $cv['subjects'], $cv['levels'], (string)$cv['experience_years'], implode(', ', $cv['skills']), implode(', ', $cv['languages'])];
    foreach (['experience', 'education', 'certifications', 'workshops', 'achievements', 'publications', 'projects'] as $s) foreach ($cv[$s] as $i) $parts[] = implode(' ', [$i['title'], $i['organization'], $i['location'], $i['start'], $i['end'], $i['description']]);
    return implode("\n", array_filter($parts));
}

/** Document content + defaults for older documents (photo from the current profile). */
function cv_content(array $doc): array
{
    $cv = json_decode($doc['content'], true) ?: [];
    if (!array_key_exists('photo', $cv)) $cv['photo'] = val('SELECT photo FROM teacher_profiles WHERE user_id=?', [$doc['user_id']]) ?: null;
    $cv += ['show_photo' => true, 'accent' => CV_ACCENTS[0]];
    return $cv;
}

function doc_html(array $doc): string
{
    $cv = cv_content($doc);
    return $doc['doc_type'] === 'cv' ? cv_document_html($cv, $doc['template']) : letter_document_html((string)$doc['content'], cv_from_profile((int)$doc['user_id']));
}

function doc_filename(array $doc): string
{
    $name = (string) val('SELECT name FROM platform_users WHERE id=?', [$doc['user_id']]);
    return ($doc['doc_type'] === 'cv' ? 'CV' : 'Cover-letter') . '-' . trim(preg_replace('/[^A-Za-z0-9]+/', '-', iconv('UTF-8', 'ASCII//TRANSLIT//IGNORE', $name) ?: 'CREDORA'), '-') . '.pdf';
}

/** Scaled A4 preview of a document (iframe, so the page styles never leak into the CV). */
function cv_preview_frame(string $html, string $id = 'cvframe'): string
{
    return '<div class="cv-frame" id="' . $id . '-wrap"><iframe id="' . $id . '" title="' . e(t('CV preview')) . '" srcdoc="' . e($html) . '"></iframe></div>';
}

// Recruiter access to a CV attached to an application
if ($a === 'shared' || $a === 'shared_pdf') {
    $me = require_pu();
    $ap = one('SELECT ap.*, j.page_id FROM applications ap JOIN jobs j ON j.id=ap.job_id WHERE ap.id=?', [int_in('app')]);
    if (!$ap || !val('SELECT 1 FROM institution_managers WHERE page_id=? AND user_id=?', [$ap['page_id'], $me['id']]) || !$ap['cv_document_id']) abort(403);
    $doc = one('SELECT * FROM cv_documents WHERE id=?', [$ap['cv_document_id']]);
    if ($a === 'shared_pdf') pdf_download(doc_html($doc), doc_filename($doc));
    connect_layout_start(t('Candidate CV'));
    echo '<div class="cv-toolbar"><a class="btn btn-primary" href="' . e(url('careers/cv', ['a' => 'shared_pdf', 'app' => $ap['id']])) . '"><i class="bi bi-file-earmark-arrow-down"></i> ' . e(t('Download PDF')) . '</a></div>' . cv_preview_frame(doc_html($doc));
    connect_layout_end();
    exit;
}

// Revocable private share link (AI-FR-009)
if ($a === 'public' || $a === 'public_pdf') {
    $doc = one('SELECT * FROM cv_documents WHERE share_token=? AND share_revoked=0 AND reviewed=1', [(string)get('t', '')]);
    if (!$doc) abort(404, t('This link is no longer available.'));
    if ($a === 'public_pdf') pdf_download(doc_html($doc), doc_filename($doc));
    public_layout_start(t('Curriculum vitae'));
    echo '<div class="container py-4" style="max-width:900px"><div class="text-end mb-2 no-print"><a class="btn btn-primary" href="' . e(url('careers/cv', ['a' => 'public_pdf', 't' => $doc['share_token']])) . '"><i class="bi bi-file-earmark-arrow-down"></i> ' . e(t('Download PDF')) . '</a></div>' . cv_preview_frame(doc_html($doc)) . '</div>';
    echo '<script>' . cv_frame_js() . '</script>';
    public_layout_end();
    exit;
}

$me = require_pu(['teacher']);
$uid = (int)$me['id'];
$isPro = teacher_plan_has($me, 'all_templates');

function my_doc(int $id, int $uid): array
{
    $d = one('SELECT * FROM cv_documents WHERE id=? AND user_id=?', [$id, $uid]);
    if (!$d) abort(404);
    return $d;
}

/** Apply the editable presentation/wording fields from the form to a CV (facts stay from the profile). */
function cv_apply_form(array $cv, array $doc, bool $isPro): array
{
    $cv['headline'] = mb_substr((string)post('headline', $cv['headline']), 0, 200);
    $cv['summary'] = mb_substr((string)post('summary', $cv['summary']), 0, 3000);
    $cv['include_references'] = (bool)post('include_references');
    $cv['show_photo'] = (bool)post('show_photo');
    if (in_array(post('accent'), CV_ACCENTS, true)) $cv['accent'] = post('accent');
    $cv['photo'] = val('SELECT photo FROM teacher_profiles WHERE user_id=?', [$doc['user_id']]) ?: null; // always the current profile photo
    $profilePhone = (string) (val('SELECT public_phone FROM teacher_profiles WHERE user_id=?', [$doc['user_id']]) ?: val('SELECT phone FROM platform_users WHERE id=?', [$doc['user_id']]));
    $cv['phone'] = post('show_phone') ? $profilePhone : '';
    foreach (['experience', 'achievements', 'projects'] as $s) foreach ($cv[$s] as $i => &$it) { $k = $s . '_' . $i; if (isset($_POST['desc'][$k])) $it['description'] = mb_substr((string)$_POST['desc'][$k], 0, 2000); }
    unset($it);
    return $cv;
}

function cv_template_from_post(array $doc, bool $isPro): string
{
    $tpl = array_key_exists((string)post('template'), CV_TEMPLATES) ? post('template') : $doc['template'];
    return in_array($tpl, CV_PRO_TEMPLATES, true) && !$isPro ? $doc['template'] : $tpl;
}

if (is_post()) {
    csrf_check();
    if ($a === 'create') {
        $job = int_in('job') ? one("SELECT j.*, ip.name iname FROM jobs j JOIN institution_pages ip ON ip.id=j.page_id WHERE j.id=? AND j.status='published'", [int_in('job')]) : null;
        $tpl = array_key_exists((string)post('template'), CV_TEMPLATES) ? post('template') : 'modern';
        if (in_array($tpl, CV_PRO_TEMPLATES, true) && !$isPro) { flash('warning', t('This template is part of Connect Pro. The Modern template was used.')); $tpl = 'modern'; }
        if ($job && !teacher_plan_has($me, 'tailored_cv')) { flash('warning', t('Vacancy-tailored CVs are part of Connect Pro. A general CV was created.')); $job = null; }
        $cv = cv_from_profile($uid, $job);
        if (in_array(post('accent'), CV_ACCENTS, true)) $cv['accent'] = post('accent');
        $id = insert('cv_documents', ['user_id' => $uid, 'title' => $job ? t('CV for :j', ['j' => $job['title']]) : t('My CV') . ' — ' . t(CV_TEMPLATES[$tpl]), 'doc_type' => 'cv', 'template' => $tpl, 'job_id' => $job['id'] ?? null, 'content' => json_encode($cv, JSON_UNESCAPED_UNICODE), 'updated_at' => date('Y-m-d H:i:s')]);
        insert('cv_versions', ['cv_id' => $id, 'content' => json_encode($cv, JSON_UNESCAPED_UNICODE), 'note' => 'generated from profile']);
        ai_log('platform', $uid, null, 'cv_generate', ['prompt_key' => 'cv_assemble', 'version' => 1], 0, 0, 0, 'ok');
        redirect(url('careers/cv', ['a' => 'edit', 'id' => $id]));
    }
    if ($a === 'render') {
        // Live preview of unsaved changes (nothing is stored)
        $doc = my_doc(int_in('id'), $uid);
        header('Content-Type: text/html; charset=utf-8');
        if ($doc['doc_type'] !== 'cv') exit(letter_document_html((string)post('letter', $doc['content']), cv_from_profile($uid)));
        exit(cv_document_html(cv_apply_form(cv_content($doc), $doc, $isPro), cv_template_from_post($doc, $isPro)));
    }
    if ($a === 'save' || $a === 'save_download') {
        $doc = my_doc(int_in('id'), $uid);
        if ($doc['doc_type'] === 'cv') {
            $content = json_encode(cv_apply_form(cv_content($doc), $doc, $isPro), JSON_UNESCAPED_UNICODE);
            $tpl = cv_template_from_post($doc, $isPro);
        } else {
            $content = mb_substr((string)post('letter'), 0, 8000);
            $tpl = $doc['template'];
        }
        $reviewed = post('reviewed') ? 1 : 0;
        update('cv_documents', ['content' => $content, 'template' => $tpl, 'reviewed' => $reviewed, 'title' => mb_substr((string)post('title'), 0, 160) ?: $doc['title'], 'updated_at' => date('Y-m-d H:i:s')], 'id=?', [$doc['id']]);
        insert('cv_versions', ['cv_id' => $doc['id'], 'content' => $content, 'note' => $reviewed ? 'reviewed by teacher' : 'edited']);
        if ($a === 'save_download') {
            if (!$reviewed) { flash('error', t('Confirm that your CV is accurate before downloading it.')); redirect(url('careers/cv', ['a' => 'edit', 'id' => $doc['id']])); }
            redirect(url('careers/cv', ['a' => 'pdf', 'id' => $doc['id']]));
        }
        flash('success', $reviewed ? t('Saved. Your CV is ready to download and share.') : t('Draft saved.'));
        redirect(url('careers/cv', ['a' => 'edit', 'id' => $doc['id']]));
    }
    if ($a === 'improve') {
        $doc = my_doc(int_in('id'), $uid);
        $cv = cv_content($doc);
        $field = (string)post('field');
        $text = $field === 'summary' ? $cv['summary'] : '';
        if (preg_match('/^(experience|achievements|projects)_(\d+)$/', $field, $m)) $text = (string)($cv[$m[1]][(int)$m[2]]['description'] ?? '');
        if (trim($text) === '') { flash('error', t('There is no text to improve. Add it to your profile first — CREDORA never invents content.')); back(); }
        $r = ai_run('cv_improve', 'improve_text', ['text' => $text, 'role' => $cv['job']['title'] ?? ($cv['headline'] ?: 'teacher'), 'facts' => cv_facts_text($cv)]);
        if (!$r['ok']) { flash('error', $r['note']); back(); }
        $flags = $r['source'] === 'ai' ? fact_guard($r['text'], cv_facts_text($cv)) : [];
        $_SESSION['cv_suggestion'] = ['doc' => $doc['id'], 'field' => $field, 'text' => $r['text'], 'note' => $r['note'], 'flags' => $flags];
        update('cv_documents', ['reviewed' => 0], 'id=?', [$doc['id']]);
        redirect(url('careers/cv', ['a' => 'edit', 'id' => $doc['id']]) . '#suggestion');
    }
    if ($a === 'accept_suggestion') {
        $s = $_SESSION['cv_suggestion'] ?? null;
        unset($_SESSION['cv_suggestion']);
        $doc = my_doc(int_in('id'), $uid);
        if ($s && (int)$s['doc'] === (int)$doc['id']) {
            $cv = cv_content($doc);
            $text = mb_substr((string)post('text'), 0, 3000);
            if ($s['field'] === 'summary') $cv['summary'] = $text;
            elseif (preg_match('/^(experience|achievements|projects)_(\d+)$/', $s['field'], $m) && isset($cv[$m[1]][(int)$m[2]])) $cv[$m[1]][(int)$m[2]]['description'] = $text;
            update('cv_documents', ['content' => json_encode($cv, JSON_UNESCAPED_UNICODE), 'reviewed' => 0, 'updated_at' => date('Y-m-d H:i:s')], 'id=?', [$doc['id']]);
            insert('cv_versions', ['cv_id' => $doc['id'], 'content' => json_encode($cv, JSON_UNESCAPED_UNICODE), 'note' => 'AI wording accepted: ' . $s['field']]);
        }
        redirect(url('careers/cv', ['a' => 'edit', 'id' => $doc['id']]));
    }
    if ($a === 'refresh') {
        // Pull the latest facts from the profile, keeping the reworded texts and design choices
        $doc = my_doc(int_in('id'), $uid);
        $old = cv_content($doc);
        $cv = cv_from_profile($uid, $doc['job_id'] ? one('SELECT j.*, ip.name iname FROM jobs j JOIN institution_pages ip ON ip.id=j.page_id WHERE j.id=?', [$doc['job_id']]) : null);
        foreach (['accent', 'show_photo', 'include_references'] as $k) $cv[$k] = $old[$k] ?? $cv[$k];
        update('cv_documents', ['content' => json_encode($cv, JSON_UNESCAPED_UNICODE), 'reviewed' => 0, 'updated_at' => date('Y-m-d H:i:s')], 'id=?', [$doc['id']]);
        insert('cv_versions', ['cv_id' => $doc['id'], 'content' => json_encode($cv, JSON_UNESCAPED_UNICODE), 'note' => 'refreshed from profile']);
        flash('success', t('Your CV now uses the latest information from your profile.'));
        redirect(url('careers/cv', ['a' => 'edit', 'id' => $doc['id']]));
    }
    if ($a === 'share' || $a === 'unshare') {
        $doc = my_doc(int_in('id'), $uid);
        if ($a === 'share') {
            if (!$doc['reviewed']) { flash('error', t('Review the document before sharing it.')); back(); }
            update('cv_documents', ['share_token' => $doc['share_token'] ?: rand_token(16), 'share_revoked' => 0], 'id=?', [$doc['id']]);
        } else update('cv_documents', ['share_revoked' => 1], 'id=?', [$doc['id']]);
        back();
    }
    if ($a === 'restore') {
        $doc = my_doc(int_in('id'), $uid);
        $v = one('SELECT * FROM cv_versions WHERE id=? AND cv_id=?', [int_in('version'), $doc['id']]);
        if ($v) { update('cv_documents', ['content' => $v['content'], 'reviewed' => 0, 'updated_at' => date('Y-m-d H:i:s')], 'id=?', [$doc['id']]); insert('cv_versions', ['cv_id' => $doc['id'], 'content' => $v['content'], 'note' => 'restored version #' . $v['id']]); }
        redirect(url('careers/cv', ['a' => 'edit', 'id' => $doc['id']]));
    }
    if ($a === 'delete') {
        $doc = my_doc(int_in('id'), $uid);
        if (val('SELECT 1 FROM applications WHERE cv_document_id=?', [$doc['id']])) { flash('error', t('This CV is attached to an application and is kept for the recruiter.')); back(); }
        q('DELETE FROM cv_versions WHERE cv_id=?', [$doc['id']]);
        q('DELETE FROM cv_documents WHERE id=?', [$doc['id']]);
        redirect(url('careers/cv'));
    }
    if ($a === 'letter_create') {
        $job = one("SELECT j.*, ip.name iname FROM jobs j JOIN institution_pages ip ON ip.id=j.page_id WHERE j.id=?", [int_in('job')]);
        if (!$job) abort(404);
        $cv = cv_from_profile($uid, $job);
        $exp = $cv['experience'][0] ?? null;
        $expLine = $exp ? t('I currently work as :t at :o.', ['t' => $exp['title'], 'o' => $exp['organization']]) : '';
        if ($cv['experience_years']) $expLine .= ' ' . t('I have :n years of teaching experience.', ['n' => (int)$cv['experience_years']]);
        $r = ai_run('cover_letter', 'cover_letter', ['name' => $cv['name'], 'job_title' => $job['title'], 'institution' => $job['iname'], 'experience_line' => $expLine, 'subjects' => $cv['subjects'], 'facts' => cv_facts_text($cv), 'job' => $job['description'] . "\n" . $job['qualifications']]);
        $flags = $r['source'] === 'ai' ? fact_guard($r['text'], cv_facts_text($cv) . ' ' . $job['title'] . ' ' . $job['iname'] . ' ' . $job['description'] . ' ' . $job['qualifications']) : [];
        $id = insert('cv_documents', ['user_id' => $uid, 'title' => t('Cover letter — :j', ['j' => $job['title']]), 'doc_type' => 'cover_letter', 'job_id' => $job['id'], 'content' => $r['text'] ?: '', 'updated_at' => date('Y-m-d H:i:s')]);
        insert('cv_versions', ['cv_id' => $id, 'content' => $r['text'] ?: '', 'note' => $r['source']]);
        $_SESSION['letter_note'] = [$id, $r['note'], $flags];
        redirect(url('careers/cv', ['a' => 'edit', 'id' => $id]));
    }
}

if ($a === 'pdf') {
    $doc = my_doc(int_in('id'), $uid);
    if (!$doc['reviewed']) { flash('error', t('Confirm that your CV is accurate before downloading it.')); redirect(url('careers/cv', ['a' => 'edit', 'id' => $doc['id']])); }
    audit('careers.cv_download', 'cv_document', $doc['id']);
    pdf_download(doc_html($doc), doc_filename($doc));
}

if ($a === 'letter') {
    $job = one("SELECT j.*, ip.name iname FROM jobs j JOIN institution_pages ip ON ip.id=j.page_id WHERE j.id=? AND j.status='published'", [int_in('job')]);
    if (!$job) abort(404);
    connect_layout_start(t('Cover letter'));
    echo '<form method="post" action="' . e(url('careers/cv', ['a' => 'letter_create'])) . '" class="cx-card p-4 cx-narrow">' . csrf_field() . '<input type="hidden" name="job" value="' . (int)$job['id'] . '"><h2 class="h5">' . e(t('Draft a cover letter for :j at :i', ['j' => $job['title'], 'i' => $job['iname']])) . '</h2><p class="text-muted">' . e(t('The draft uses only facts from your profile. You review and edit it before using it.')) . '</p><button class="btn btn-primary"><i class="bi bi-stars"></i> ' . e(t('Generate draft')) . '</button></form>';
    connect_layout_end();
    exit;
}

function cv_frame_js(): string
{
    // Scale the A4 page (794px) to the available width and size the frame to the document
    return "(function(){function fit(f){var w=f.parentNode,s=Math.min(1,w.clientWidth/794);try{var h=f.contentDocument.documentElement.scrollHeight;f.style.height=Math.max(1123,h)+'px';w.style.height=(Math.max(1123,h)*s)+'px';}catch(e){}f.style.transform='scale('+s+')';}document.querySelectorAll('.cv-frame iframe').forEach(function(f){f.addEventListener('load',function(){fit(f)});if(f.contentDocument&&f.contentDocument.readyState==='complete')fit(f);window.addEventListener('resize',function(){fit(f)});});window.cvFit=fit;})();";
}

if ($a === 'edit' || $a === 'preview') {
    $doc = my_doc(int_in('id'), $uid);
    $isCv = $doc['doc_type'] === 'cv';
    $versions = all('SELECT id, note, created_at FROM cv_versions WHERE cv_id=? ORDER BY id DESC LIMIT 10', [$doc['id']]);
    $sugg = ($_SESSION['cv_suggestion']['doc'] ?? 0) == $doc['id'] ? $_SESSION['cv_suggestion'] : null;
    $cv = $isCv ? cv_content($doc) : null;
    connect_layout_start($doc['title']);
    echo '<div class="cv-head"><a class="cx-round sm" href="' . e(url('careers/cv')) . '" aria-label="' . e(t('Back')) . '"><i class="bi bi-arrow-left"></i></a><h1 class="cx-page-title m-0 flex-grow-1">' . e($doc['title']) . '</h1></div>';
    if (!empty($_SESSION['letter_note']) && $_SESSION['letter_note'][0] == $doc['id']) {
        [, $note, $flags] = $_SESSION['letter_note'];
        unset($_SESSION['letter_note']);
        echo '<div class="alert alert-info small"><i class="bi bi-stars"></i> ' . e($note) . ($flags ? '<div class="missing-flag mt-2">' . e(t('Check these terms — they are not in your profile:')) . ' ' . e(implode(', ', $flags)) . '</div>' : '') . '</div>';
    }
    if ($sugg) {
        echo '<div class="cx-card p-3 border border-info" id="suggestion"><h2 class="h6"><i class="bi bi-stars"></i> ' . e(t('Suggested wording')) . '</h2><div class="small text-muted mb-2">' . e($sugg['note']) . '</div>' . ($sugg['flags'] ? '<div class="missing-flag mb-2">' . e(t('Check these terms — they are not in your profile and must be removed if untrue:')) . ' <strong>' . e(implode(', ', $sugg['flags'])) . '</strong></div>' : '') . '<form method="post" action="' . e(url('careers/cv', ['a' => 'accept_suggestion'])) . '">' . csrf_field() . '<input type="hidden" name="id" value="' . (int)$doc['id'] . '"><textarea class="form-control mb-2" name="text" rows="5">' . e($sugg['text']) . '</textarea><button class="btn btn-sm btn-primary">' . e(t('Use this wording')) . '</button> <a class="btn btn-sm cx-btn-grey" href="' . e(url('careers/cv', ['a' => 'edit', 'id' => $doc['id']])) . '">' . e(t('Discard')) . '</a></form></div>';
    }
    echo '<div class="cv-layout"><form method="post" action="' . e(url('careers/cv', ['a' => 'save'])) . '" id="cvform" class="cv-controls" data-render="' . e(url('careers/cv', ['a' => 'render'])) . '">' . csrf_field() . '<input type="hidden" name="id" value="' . (int)$doc['id'] . '">';
    if ($isCv) {
        $missing = cv_missing($cv);
        if ($missing) echo '<div class="cx-card p-3 cv-missing"><i class="bi bi-lightbulb-fill"></i><div><strong>' . e(t('Make your CV stronger')) . '</strong><div class="small">' . e(t('Add to your profile:')) . ' ' . e(implode(', ', $missing)) . '</div><a class="small fw-semibold" href="' . e(url('connect/profile', ['a' => 'edit'])) . '">' . e(t('Complete my profile')) . ' →</a></div></div>';
        echo '<div class="cx-card p-3"><div class="cv-step">1</div><h2 class="h6 fw-bold">' . e(t('Design')) . '</h2><div class="cv-tpls">';
        foreach (CV_TEMPLATES as $k => $l) {
            $locked = in_array($k, CV_PRO_TEMPLATES, true) && !$isPro;
            echo '<label class="cv-tpl' . ($locked ? ' locked' : '') . '"><input type="radio" name="template" value="' . $k . '"' . ($k === $doc['template'] ? ' checked' : '') . ($locked ? ' disabled' : '') . '><span class="cv-tpl-thumb t-' . $k . '"><i></i><b></b><b></b><b></b></span><span class="cv-tpl-name">' . e(t($l)) . ($locked ? ' <em>Pro</em>' : '') . '</span></label>';
        }
        echo '</div><div class="cv-row"><span class="small fw-semibold">' . e(t('Colour')) . '</span><div class="cv-swatches">';
        foreach (CV_ACCENTS as $c) echo '<label><input type="radio" name="accent" value="' . $c . '"' . ($c === $cv['accent'] ? ' checked' : '') . '><span style="background:' . $c . '"></span></label>';
        echo '</div></div><div class="form-check form-switch mt-2"><input class="form-check-input" type="checkbox" role="switch" name="show_photo" value="1" id="sph"' . (!empty($cv['show_photo']) ? ' checked' : '') . (empty($cv['photo']) ? ' disabled' : '') . '><label class="form-check-label" for="sph">' . e(empty($cv['photo']) ? t('Show my photo (add one to your profile first)') : t('Show my photo')) . '</label></div></div>';
        echo '<div class="cx-card p-3"><div class="cv-step">2</div><h2 class="h6 fw-bold">' . e(t('Content')) . '</h2><label class="form-label small fw-semibold">' . e(t('Document name')) . '</label><input class="form-control form-control-sm mb-2" name="title" value="' . e($doc['title']) . '">';
        echo '<label class="form-label small fw-semibold">' . e(t('Headline')) . '</label><input class="form-control mb-2" name="headline" value="' . e($cv['headline']) . '">';
        echo '<label class="form-label small fw-semibold d-flex justify-content-between">' . e(t('Professional summary')) . ' <button class="btn btn-link btn-sm p-0" formnovalidate formaction="' . e(url('careers/cv', ['a' => 'improve'])) . '" name="field" value="summary"><i class="bi bi-stars"></i> ' . e(t('Improve wording')) . '</button></label><textarea class="form-control mb-2" name="summary" rows="5">' . e($cv['summary']) . '</textarea>';
        foreach (['experience', 'achievements', 'projects'] as $s) foreach ($cv[$s] as $i => $it) echo '<label class="form-label small fw-semibold d-flex justify-content-between"><span>' . e($it['title']) . ($it['organization'] ? ' · ' . e($it['organization']) : '') . '</span> <button class="btn btn-link btn-sm p-0" formnovalidate formaction="' . e(url('careers/cv', ['a' => 'improve'])) . '" name="field" value="' . $s . '_' . $i . '" title="' . e(t('Improve wording')) . '"><i class="bi bi-stars"></i></button></label><textarea class="form-control form-control-sm mb-2" name="desc[' . $s . '_' . $i . ']" rows="2">' . e($it['description']) . '</textarea>';
        echo '<div class="form-check"><input class="form-check-input" type="checkbox" name="show_phone" value="1" id="sp"' . ($cv['phone'] ? ' checked' : '') . '><label class="form-check-label small" for="sp">' . e(t('Show my phone number')) . '</label></div>';
        if ($cv['_references_available'] ?? 0) echo '<div class="form-check"><input class="form-check-input" type="checkbox" name="include_references" value="1" id="ir"' . (!empty($cv['include_references']) ? ' checked' : '') . '><label class="form-check-label small" for="ir">' . e(t('Mention “References available on request”')) . '</label></div>';
        echo '<p class="x-small text-muted mt-2 mb-0"><i class="bi bi-shield-check"></i> ' . e(t('Dates, employers, qualifications and skills come from your profile — edit your profile to change them.')) . ' <button class="btn btn-link btn-sm p-0 x-small" formnovalidate formaction="' . e(url('careers/cv', ['a' => 'refresh'])) . '">' . e(t('Update from profile')) . '</button></p></div>';
    } else {
        echo '<div class="cx-card p-3"><input class="form-control form-control-sm mb-2" name="title" value="' . e($doc['title']) . '"><textarea class="form-control" name="letter" rows="18">' . e($doc['content']) . '</textarea></div>';
    }
    echo '<div class="cx-card p-3"><div class="cv-step">' . ($isCv ? '3' : '2') . '</div><h2 class="h6 fw-bold">' . e(t('Download')) . '</h2><div class="form-check mb-3"><input class="form-check-input" type="checkbox" name="reviewed" value="1" id="rv"' . ($doc['reviewed'] ? ' checked' : '') . ' required form="cvform"><label class="form-check-label fw-semibold" for="rv">' . e(t('I have checked this document and confirm it is accurate.')) . '</label></div>'
        . '<div class="d-grid gap-2"><button class="btn btn-primary btn-lg" formaction="' . e(url('careers/cv', ['a' => 'save_download'])) . '"><i class="bi bi-file-earmark-arrow-down-fill"></i> ' . e(t('Download PDF')) . '</button><button class="btn cx-btn-grey" formnovalidate><i class="bi bi-floppy"></i> ' . e(t('Save draft')) . '</button></div></div></form>';
    echo '<div class="cv-preview"><div class="cv-preview-bar"><span><i class="bi bi-eye"></i> ' . e(t('Live preview')) . '</span><span class="cv-saving" hidden><span class="spinner-border spinner-border-sm"></span></span></div>' . cv_preview_frame(doc_html($doc));
    echo '<div class="cx-card p-3 mt-3"><h2 class="h6 fw-bold">' . e(t('Share')) . '</h2><div class="d-flex flex-wrap gap-2">';
    if ($doc['reviewed']) {
        if ($doc['share_token'] && !$doc['share_revoked']) {
            $link = request_base_url() . '/' . url('careers/cv', ['a' => 'public', 't' => $doc['share_token']]);
            echo '<button class="btn btn-sm cx-btn-grey" data-copy="' . e($link) . '"><i class="bi bi-link-45deg"></i> ' . e(t('Copy private link')) . '</button><a class="btn btn-sm cx-btn-grey" target="_blank" rel="noopener" href="https://wa.me/?text=' . rawurlencode($link) . '"><i class="bi bi-whatsapp"></i> WhatsApp</a>' . post_button(url('careers/cv', ['a' => 'unshare']), e(t('Revoke link')), 'btn-sm btn-outline-danger', '', ['id' => $doc['id']]);
        } else echo post_button(url('careers/cv', ['a' => 'share']), '<i class="bi bi-share"></i> ' . e(t('Create private link')), 'btn-sm cx-btn-grey', '', ['id' => $doc['id']]);
    } else echo '<span class="small text-muted">' . e(t('Confirm your CV is accurate to share it.')) . '</span>';
    echo post_button(url('careers/cv', ['a' => 'delete']), '<i class="bi bi-trash"></i> ' . e(t('Delete')), 'btn-sm btn-link text-danger ms-auto', t('Delete this document?'), ['id' => $doc['id']]) . '</div>';
    echo '<details class="mt-3"><summary class="small fw-semibold">' . e(t('Version history')) . '</summary>';
    foreach ($versions as $v) echo '<div class="d-flex justify-content-between small border-bottom py-1"><span>#' . (int)$v['id'] . ' · ' . e(fdate($v['created_at'], true)) . ' · ' . e($v['note']) . '</span>' . post_button(url('careers/cv', ['a' => 'restore']), e(t('Restore')), 'btn-link btn-sm p-0', '', ['id' => $doc['id'], 'version' => $v['id']]) . '</div>';
    echo '</details></div></div></div>';
    ?>
<script>
<?= cv_frame_js() ?>
(function () {
  var f = document.getElementById('cvform'), frame = document.getElementById('cvframe'), t = 0, busy = document.querySelector('.cv-saving');
  function render() {
    var d = new FormData(f); busy.hidden = false;
    fetch(f.dataset.render, { method: 'POST', body: d, credentials: 'same-origin' }).then(function (r) { return r.text(); }).then(function (h) { frame.srcdoc = h; busy.hidden = true; }).catch(function () { busy.hidden = true; });
  }
  f.addEventListener('change', function (e) { if (e.target.name !== 'reviewed') { clearTimeout(t); t = setTimeout(render, 150); } });
  f.addEventListener('input', function (e) { if (e.target.tagName === 'TEXTAREA' || e.target.type === 'text') { clearTimeout(t); t = setTimeout(render, 700); } });
})();
</script>
<?php
    connect_layout_end();
    exit;
}

// Index: start a CV, documents list
$docs = all('SELECT d.*, j.title jtitle FROM cv_documents d LEFT JOIN jobs j ON j.id=d.job_id WHERE d.user_id=? ORDER BY d.updated_at DESC', [$uid]);
$comp = profile_completeness($uid);
$jobs = pairs("SELECT j.id, CONCAT(j.title, ' — ', ip.name) FROM jobs j JOIN institution_pages ip ON ip.id=j.page_id WHERE j.status='published' AND ip.verification='verified' ORDER BY j.created_at DESC LIMIT 50");
$sample = cv_from_profile($uid);
connect_layout_start(t('CV Builder'));
?>
<div class="cv-hero cx-card">
  <div>
    <h1 class="cx-page-title mb-1"><?= e(t('CV Builder')) ?></h1>
    <p class="mb-2 text-muted"><?= e(t('A professional CV with your photo, made from your CREDORA profile in one minute. Pick a design, check it, download the PDF.')) ?></p>
    <div class="d-flex align-items-center gap-2 small"><span class="fw-semibold"><?= e(t('Profile strength')) ?> <?= $comp['percent'] ?>%</span><div class="cx-meter flex-grow-1" style="max-width:220px"><span style="width:<?= $comp['percent'] ?>%"></span></div><a class="fw-semibold" href="<?= e(url('connect/profile', ['a' => 'edit'])) ?>"><?= e(t('Improve')) ?></a></div>
    <?php if ($comp['missing']): ?><div class="small text-muted mt-1"><?= e(t('Missing')) ?>: <?= e(implode(', ', array_map('t', array_slice($comp['missing'], 0, 5)))) ?></div><?php endif; ?>
  </div>
</div>
<form method="post" action="<?= e(url('careers/cv', ['a' => 'create'])) ?>" class="cx-card p-3"><?= csrf_field() ?>
  <h2 class="h5 fw-bold mb-3"><?= e(t('1. Choose a design')) ?></h2>
  <div class="cv-gallery">
    <?php $n = 0; foreach (CV_TEMPLATES as $k => $l): $locked = in_array($k, CV_PRO_TEMPLATES, true) && !$isPro; ?>
      <label class="cv-gal<?= $locked ? ' locked' : '' ?>">
        <input type="radio" name="template" value="<?= $k ?>"<?= $n++ === 0 ? ' checked' : '' ?><?= $locked ? ' disabled' : '' ?>>
        <span class="cv-gal-frame"><iframe tabindex="-1" loading="lazy" title="<?= e(t($l)) ?>" srcdoc="<?= e(cv_document_html($sample, $k)) ?>"></iframe></span>
        <span class="cv-gal-name"><?= e(t($l)) ?><?= $locked ? ' <em>Pro</em>' : '' ?></span>
      </label>
    <?php endforeach; ?>
  </div>
  <h2 class="h5 fw-bold mt-3 mb-2"><?= e(t('2. Pick a colour')) ?></h2>
  <div class="cv-swatches big"><?php foreach (CV_ACCENTS as $i => $c): ?><label><input type="radio" name="accent" value="<?= $c ?>"<?= $i === 0 ? ' checked' : '' ?>><span style="background:<?= $c ?>"></span></label><?php endforeach; ?></div>
  <div class="row g-2 align-items-end mt-2">
    <div class="col-md-7"><label class="form-label small fw-semibold"><?= e(t('Tailor to a vacancy (optional)')) ?><?= teacher_plan_has($me, 'tailored_cv') ? '' : ' — Pro' ?></label><select class="form-select" name="job"<?= teacher_plan_has($me, 'tailored_cv') ? '' : ' disabled' ?>><?= sel($jobs, int_in('job'), true, t('General CV')) ?></select></div>
    <div class="col-md-5"><button class="btn btn-primary btn-lg w-100"><i class="bi bi-magic"></i> <?= e(t('Create my CV')) ?></button></div>
  </div>
</form>
<div class="cx-card">
  <h2 class="h6 fw-bold p-3 pb-0"><?= e(t('My documents')) ?></h2>
  <?php foreach ($docs as $d): ?>
    <a class="cx-rail-item mx-2" href="<?= e(url('careers/cv', ['a' => 'edit', 'id' => $d['id']])) ?>"><?= cx_icon($d['doc_type'] === 'cv' ? 'file-earmark-person-fill' : 'envelope-paper-fill', $d['doc_type'] === 'cv' ? '#16A34A' : '#0EA5E9', 40) ?><span><strong><?= e($d['title']) ?></strong><small><?= e(t(CV_TEMPLATES[$d['template']] ?? '')) ?> · <?= e(ago($d['updated_at'] ?? $d['created_at'])) ?></small></span><?= $d['reviewed'] ? '<span class="badge text-bg-success">' . e(t('Ready')) . '</span>' : '<span class="badge text-bg-secondary">' . e(t('Draft')) . '</span>' ?></a>
  <?php endforeach; ?>
  <?php if (!$docs): ?><div class="p-3 pt-0"><?= empty_state(t('No CVs or cover letters yet.'), 'file-earmark-person') ?></div><?php endif; ?>
</div>
<script>(function () { function fit() { document.querySelectorAll('.cv-gal-frame').forEach(function (f) { f.querySelector('iframe').style.transform = 'scale(' + (f.clientWidth / 794) + ')'; }); } fit(); window.addEventListener('resize', fit); })();</script>
<?php connect_layout_end();
