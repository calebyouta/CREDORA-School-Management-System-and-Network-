<?php
/**
 * CREDORA AI gateway (SRS 8): quotas, credit metering, prompt registry, data minimisation,
 * provider abstraction and graceful fallback. AI output is always a labelled draft.
 */

function ai_prompt(string $key): array
{
    $p = one('SELECT * FROM ai_prompts WHERE prompt_key=? AND active=1 ORDER BY version DESC LIMIT 1', [$key]);
    return $p ?: ['prompt_key' => $key, 'version' => 0, 'template' => '{input}'];
}

function ai_enabled(): bool
{
    return config('ai.provider', 'none') !== 'none' && config('ai.api_key', '') !== '';
}

/** Remaining credits. Returns -1 for unlimited. */
function ai_remaining(string $kind, int $userId, ?int $schoolId = null): int
{
    if ($kind === 'platform') {
        $u = one('SELECT * FROM platform_users WHERE id=?', [$userId]);
        if (!$u) return 0;
        if ($u['ai_period'] !== date('Y-m')) {
            update('platform_users', ['ai_period' => date('Y-m'), 'ai_credits_used' => 0], 'id=?', [$userId]);
            $u['ai_credits_used'] = 0;
        }
        if ($u['type'] === 'admin') return -1;
        $allow = teacher_ai_allowance($u);
        if ($allow < 0) return -1;
        return max(0, $allow + (int)$u['ai_credits_bonus'] - (int)$u['ai_credits_used']);
    }
    $s = one('SELECT plan_code FROM schools WHERE id=?', [$schoolId]);
    $allow = (int)(plan($s['plan_code'] ?? 'essential')['ai_credits'] ?? 0);
    $yearStart = val('SELECT start_date FROM academic_years WHERE school_id=? AND is_current=1', [$schoolId]) ?: date('Y-01-01');
    $used = (int) val('SELECT COALESCE(SUM(credits),0) FROM ai_usage_records WHERE school_id=? AND status IN ("ok") AND created_at >= ?', [$schoolId, $yearStart]);
    return max(0, $allow - $used);
}

/**
 * Run an AI task.
 * $vars: values for the prompt template. $pii: real strings to pseudonymise before leaving CREDORA.
 * Returns ['ok'=>bool, 'text'=>string, 'source'=>'ai'|'template', 'note'=>string, 'usage_id'=>int]
 */
function ai_run(string $feature, string $promptKey, array $vars, array $pii = [], int $credits = 1): array
{
    $kind = !empty($_SESSION['sms_uid']) && str_starts_with((string)get('r', ''), 'sms/') ? 'sms' : 'platform';
    $userId = $kind === 'sms' ? uid() : puid();
    $schoolId = $kind === 'sms' ? sid() : null;
    $prompt = ai_prompt($promptKey);
    $fallback = fn(string $why) => [
        'ok' => true, 'source' => 'template', 'note' => $why,
        'text' => ai_template_fallback($promptKey, $vars),
        'usage_id' => ai_log($kind, $userId, $schoolId, $feature, $prompt, 0, 0, 0, 'fallback'),
    ];
    if (!ai_enabled()) return $fallback(t('AI provider not configured — offline drafting template used. Review before use.'));

    $remaining = ai_remaining($kind, $userId, $schoolId);
    if ($remaining !== -1 && $remaining < $credits) {
        ai_log($kind, $userId, $schoolId, $feature, $prompt, 0, 0, 0, 'quota');
        return ['ok' => false, 'source' => 'none', 'note' => t('You have used all your AI credits for this period. Buy an AI credit pack or wait for the monthly reset.'), 'text' => '', 'usage_id' => 0];
    }

    // Data minimisation: pseudonymise identifiers (SRS 8.3)
    $map = [];
    $i = 1;
    foreach ($pii as $real) {
        $real = trim((string)$real);
        if ($real === '' || isset($map[$real])) continue;
        $map[$real] = 'PERSON_' . $i++;
    }
    $text = $prompt['template'];
    foreach ($vars as $k => $v) $text = str_replace('{' . $k . '}', is_array($v) ? json_encode($v, JSON_UNESCAPED_UNICODE) : (string)$v, $text);
    if ($map) $text = strtr($text, $map);
    $system = 'You are CREDORA AI, an assistant for schools and teachers in Cameroon. Respond in ' . (lang() === 'fr' ? 'French' : 'English') . '. Your output is a draft that a human will review. Never invent facts, qualifications, results, attendance, payments, dates or employers that are not in the provided data. If information is missing, say so.';

    try {
        [$out, $tin, $tout] = ai_provider_call($system, $text);
        if ($map) $out = strtr($out, array_flip($map));
        $cost = ($tin + $tout) / 1000 * (float)config('ai.credit_cost_usd', 0.002);
        $uidLog = ai_log($kind, $userId, $schoolId, $feature, $prompt, $tin, $tout, $credits, 'ok', $cost);
        if ($kind === 'platform') q('UPDATE platform_users SET ai_credits_used = ai_credits_used + ? WHERE id=?', [$credits, $userId]);
        return ['ok' => true, 'source' => 'ai', 'note' => t('AI draft — prompt :k v:v. Review and edit before use.', ['k' => $promptKey, 'v' => $prompt['version']]), 'text' => trim($out), 'usage_id' => $uidLog];
    } catch (Throwable $e) {
        log_line('ai.log', $feature . ': ' . $e->getMessage());
        // AC-014: provider unavailable -> workflow continues manually with clear message
        return $fallback(t('The AI service is unavailable right now. A basic template was produced instead; you can continue manually.'));
    }
}

function ai_provider_call(string $system, string $user): array
{
    $provider = config('ai.provider');
    $key = config('ai.api_key');
    $timeout = (int)config('ai.timeout', 30);
    if ($provider === 'anthropic') {
        $url = 'https://api.anthropic.com/v1/messages';
        $body = ['model' => config('ai.model'), 'max_tokens' => 1500, 'system' => $system, 'messages' => [['role' => 'user', 'content' => $user]]];
        $headers = ['x-api-key: ' . $key, 'anthropic-version: 2023-06-01', 'content-type: application/json'];
    } else {
        $url = config('ai.endpoint');
        $body = ['model' => config('ai.model'), 'messages' => [['role' => 'system', 'content' => $system], ['role' => 'user', 'content' => $user]], 'temperature' => 0.4];
        $headers = ['Authorization: Bearer ' . $key, 'Content-Type: application/json'];
    }
    $ch = curl_init($url);
    curl_setopt_array($ch, [CURLOPT_RETURNTRANSFER => true, CURLOPT_POST => true, CURLOPT_POSTFIELDS => json_encode($body), CURLOPT_HTTPHEADER => $headers, CURLOPT_TIMEOUT => $timeout]);
    $res = curl_exec($ch);
    $code = curl_getinfo($ch, CURLINFO_HTTP_CODE);
    curl_close($ch);
    if ($res === false || $code >= 400) throw new RuntimeException('provider HTTP ' . $code);
    $j = json_decode($res, true);
    if ($provider === 'anthropic') {
        $txt = $j['content'][0]['text'] ?? '';
        return [$txt, (int)($j['usage']['input_tokens'] ?? 0), (int)($j['usage']['output_tokens'] ?? 0)];
    }
    $txt = $j['choices'][0]['message']['content'] ?? '';
    return [$txt, (int)($j['usage']['prompt_tokens'] ?? 0), (int)($j['usage']['completion_tokens'] ?? 0)];
}

function ai_log(string $kind, int $userId, ?int $schoolId, string $feature, array $prompt, int $tin, int $tout, int $credits, string $status, float $cost = 0): int
{
    try {
        return insert('ai_usage_records', [
            'user_kind' => $kind, 'user_id' => $userId, 'school_id' => $schoolId, 'feature' => $feature,
            'prompt_key' => $prompt['prompt_key'], 'prompt_version' => (int)$prompt['version'], 'provider' => config('ai.provider'),
            'tokens_in' => $tin, 'tokens_out' => $tout, 'credits' => $status === 'ok' ? $credits : 0, 'cost_usd' => $cost, 'status' => $status,
        ]);
    } catch (Throwable $e) { return 0; }
}

/** Offline drafting templates so every AI workflow still works without a provider (SRS 8.3 Fallback). */
function ai_template_fallback(string $key, array $v): string
{
    $fr = lang() === 'fr';
    switch ($key) {
        case 'lesson_plan':
            $topic = $v['topic'] ?? 'Topic'; $cls = $v['class'] ?? ''; $sub = $v['subject'] ?? ''; $dur = $v['duration'] ?? '60';
            return ($fr ? "FICHE DE PRÉPARATION" : "LESSON PLAN") . "\n"
                . ($fr ? "Matière" : "Subject") . ": $sub   " . ($fr ? "Classe" : "Class") . ": $cls   " . ($fr ? "Durée" : "Duration") . ": $dur min\n"
                . ($fr ? "Thème" : "Topic") . ": $topic\n\n"
                . ($fr ? "1. Objectifs pédagogiques" : "1. Learning objectives") . "\n   - " . ($fr ? "À la fin de la leçon, l'élève sera capable de :" : "By the end of the lesson, learners should be able to:") . "\n     a) …\n     b) …\n\n"
                . ($fr ? "2. Prérequis" : "2. Prior knowledge") . "\n   - …\n\n"
                . ($fr ? "3. Matériel didactique" : "3. Teaching aids") . "\n   - …\n\n"
                . ($fr ? "4. Déroulement" : "4. Lesson development") . "\n"
                . "   " . ($fr ? "Introduction (10 min)" : "Introduction (10 min)") . ": …\n"
                . "   " . ($fr ? "Développement (35 min)" : "Development (35 min)") . ": …\n"
                . "   " . ($fr ? "Activité des élèves" : "Learner activity") . ": …\n"
                . "   " . ($fr ? "Conclusion (10 min)" : "Conclusion (10 min)") . ": …\n\n"
                . ($fr ? "5. Évaluation" : "5. Evaluation") . "\n   - …\n\n"
                . ($fr ? "6. Devoir" : "6. Homework") . "\n   - …\n\n"
                . ($fr ? "[Modèle hors ligne — complétez chaque section.]" : "[Offline template — complete each section.]");
        case 'explain':
            return ($fr ? "Explication de « " : "Explanation of “") . ($v['topic'] ?? '') . ($fr ? " » — niveau " : "” — level ") . ($v['level'] ?? '') . "\n\n"
                . ($fr ? "Le service IA n'est pas disponible. Structure suggérée :\n1. Définition simple\n2. Exemple de la vie courante\n3. Points clés\n4. Erreurs fréquentes\n5. Question de vérification" : "The AI service is not available. Suggested structure:\n1. Simple definition\n2. Everyday example\n3. Key points\n4. Common mistakes\n5. Check-for-understanding question");
        case 'cover_letter':
            $name = $v['name'] ?? ''; $job = $v['job_title'] ?? ''; $inst = $v['institution'] ?? '';
            $exp = $v['experience_line'] ?? ''; $subj = $v['subjects'] ?? '';
            return $fr
                ? "Madame, Monsieur,\n\nJe souhaite présenter ma candidature au poste de $job au sein de $inst.\n\n" . ($subj ? "J'enseigne $subj. " : '') . ($exp ? "$exp\n\n" : "\n") . "Je serais heureux(se) de vous rencontrer afin de vous exposer ma motivation.\n\nVeuillez agréer, Madame, Monsieur, l'expression de mes salutations distinguées.\n\n$name"
                : "Dear Hiring Committee,\n\nI am writing to apply for the position of $job at $inst.\n\n" . ($subj ? "I teach $subj. " : '') . ($exp ? "$exp\n\n" : "\n") . "I would welcome the opportunity to discuss how I can contribute to your school.\n\nYours faithfully,\n\n$name";
        case 'cv_polish':
        case 'improve_text':
            return (string)($v['text'] ?? '');
        case 'post_draft':
        case 'announcement':
            return ($v['topic'] ?? '') . "\n\n" . ($fr ? "[Rédigez votre message ici — l'assistant IA n'est pas configuré.]" : "[Write your message here — the AI assistant is not configured.]");
        case 'timetable_explain':
            return (string)($v['diagnostics'] ?? '');
        case 'progress_explain':
            return (string)($v['summary'] ?? '');
        case 'school_insights':
            return (string)($v['summary'] ?? '');
        case 'evidence_summary':
            return (string)($v['summary'] ?? '');
        case 'constraint_parse':
            return '';
    }
    return '';
}

/** Rule-based moderation flags for human review (AI-FR-028). */
function moderation_flags(string $text): array
{
    $flags = [];
    $t = mb_strtolower($text);
    foreach (['scam', 'arnaque', 'western union', 'send money', 'envoyez de l\'argent', 'bitcoin', 'whatsapp me for', 'leaked exam', 'épreuve fuitée', 'fuite', 'sujets du gce', 'buy marks'] as $w) {
        if (str_contains($t, $w)) $flags[] = $w;
    }
    if (preg_match_all('/https?:\/\//', $t) > 3) $flags[] = 'many links';
    return $flags;
}
