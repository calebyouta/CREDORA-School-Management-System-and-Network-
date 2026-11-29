<?php
/**
 * Public website pricing for secondary schools (FCFA). One flat school fee covering up to
 * 500 students and one campus; add-ons beyond that. Monthly and school-year prices are read from
 * the `plans` table (the same figures the app bills with); the January–May price, add-ons and
 * texts are defined here. The home page and site/pricing both use this list.
 */
function site_pricing(): array
{
    $P = [
        'included_students' => 500,
        'included_campuses' => 1,
        'plans' => [
            [
                'code' => 'essential', 'name' => 'Essential', 'featured' => false,
                'tagline' => 'Run the school and equip every teacher.',
                'monthly' => 20000, 'jan_may' => 90000, 'year' => 160000,
                'features' => ['School web app for administration and finance', 'Teacher mobile app', 'Up to 500 students', 'One campus', 'Setup, data import, training and support included'],
            ],
            [
                'code' => 'complete', 'name' => 'Complete', 'featured' => true,
                'tagline' => 'Bring parents into the loop as well.',
                'monthly' => 30000, 'jan_may' => 135000, 'year' => 240000,
                'features' => ['Everything in Essential', 'Parent mobile app', 'Attendance, results and fees visible to parents', 'Up to 500 students', 'One campus', 'Setup, data import, training and support included'],
            ],
        ],
        // [label, Essential monthly, Essential school year, Complete monthly, Complete school year]
        'addons' => [
            ['Each extra student above 500', 25, 200, 30, 240],
            ['Each extra campus', 10000, 80000, 10000, 80000],
        ],
        'months_jan_may' => 5,
        'months_year' => 9,
    ];
    // Monthly and school-year prices come from the plans table (the same figures the app bills with)
    foreach ($P['plans'] as &$pl) {
        $db = plan($pl['code']);
        if ($db && (int)$db['price']) { $pl['monthly'] = (int)$db['price']; $pl['year'] = (int)$db['price_year'] ?: $pl['year']; }
    }
    unset($pl);
    return $P;
}

function fcfa(int $v): string
{
    return number_format($v, 0, ',', ' ') . ' FCFA';
}
