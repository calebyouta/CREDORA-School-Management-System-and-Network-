<?php
/**
 * One-time migration to the flat school pricing (Free / Essential / Complete).
 * Old per-student plans (essential, professional, premium, enterprise) are replaced; schools on
 * professional/premium/enterprise move to Complete. Safe to run more than once.
 * Usage: php database/migrate_pricing_2026.php
 */
if (PHP_SAPI !== 'cli') { http_response_code(404); exit; }
require __DIR__ . '/../app/bootstrap.php';
$all = 'five_roles,admissions,student_records,attendance,calendar,report_cards,manual_timetable,solver,finance,mobile_money,messaging,sms_alerts,payroll,owner_analytics,documents';
$plans = [
    ['starter', 'Free', 0, 0, 200, $all . ',parent_portal', 0],
    ['essential', 'Essential', 20000, 160000, 2000, $all, 1],
    ['complete', 'Complete', 30000, 240000, 6000, $all . ',parent_portal', 2],
];
foreach ($plans as [$code, $name, $price, $year, $ai, $features, $sort]) {
    q('INSERT INTO plans (code, name, kind, price, price_year, min_annual, onboarding_fee, ai_credits, features, sort) VALUES (?,?,\'school\',?,?,0,0,?,?,?)
       ON DUPLICATE KEY UPDATE name=VALUES(name), price=VALUES(price), price_year=VALUES(price_year), min_annual=0, onboarding_fee=0, ai_credits=VALUES(ai_credits), features=VALUES(features), sort=VALUES(sort)',
        [$code, $name, $price, $year, $ai, $features, $sort]);
}
$moved = q("UPDATE schools SET plan_code='complete' WHERE plan_code IN ('professional','premium','enterprise')")->rowCount();
q("UPDATE subscriptions SET plan_code='complete' WHERE subject_kind='school' AND plan_code IN ('professional','premium','enterprise')");
$removed = q("DELETE FROM plans WHERE kind='school' AND code IN ('professional','premium','enterprise')")->rowCount();
echo "Plans: Free, Essential, Complete. Schools moved to Complete: $moved. Old plans removed: $removed.\n";
