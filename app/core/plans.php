<?php
/** Plan entitlements, verified server-side (SRS 17.1). */

function plan(string $code): ?array
{
    static $c = [];
    if (!array_key_exists($code, $c)) $c[$code] = one('SELECT * FROM plans WHERE code=?', [$code]);
    return $c[$code];
}

function plan_features(string $code): array
{
    $p = plan($code);
    return $p ? array_filter(array_map('trim', explode(',', (string)$p['features']))) : [];
}

/** Estimated yearly fee: flat plan price for up to 500 students, plus each extra student (Essential 200 / Complete 240 FCFA). */
function school_annual_fee(string $planCode, int $students): int
{
    $p = plan($planCode);
    if (!$p || !(int)$p['price_year']) return 0;
    return (int)$p['price_year'] + max(0, $students - 500) * ($planCode === 'complete' ? 240 : 200);
}

/** School feature gate, e.g. school_has('solver'), school_has('payroll'). */
function school_has(string $feature): bool
{
    $s = school();
    if (!$s) return false;
    if ($feature === 'payroll' && !$s['payroll_enabled']) return false;
    return in_array($feature, plan_features($s['plan_code']), true);
}

function require_feature(string $feature): void
{
    if (!school_has($feature)) {
        abort(402, t('This feature is not included in your school plan. Ask the platform team about upgrading.'));
    }
}

/** Teacher monthly AI allowance; -1 = fair-use unlimited */
function teacher_ai_allowance(array $pu): int
{
    $code = $pu['plan_code'];
    if ($pu['plan_expires'] && strtotime($pu['plan_expires']) < strtotime('today')) $code = 'free';
    $p = plan($code) ?? plan('free');
    return (int)($p['ai_credits'] ?? 20);
}

function teacher_plan_has(array $pu, string $feature): bool
{
    $code = $pu['plan_code'];
    if ($pu['plan_expires'] && strtotime($pu['plan_expires']) < strtotime('today')) $code = 'free';
    return in_array($feature, plan_features($code), true);
}
