<?php
/** Plans & billing for teachers and institutions; AI credit packs (SRS 17.3, 17.4). Entitlements are granted server-side only after a verified payment. */
$me = require_pu();
$uid = (int)$me['id'];
$a = action();
$catalog = [
    'plan:connect_pro:month' => [1000, 'Connect Pro — 1 month'], 'plan:connect_pro:year' => [10000, 'Connect Pro — 1 year'],
    'plan:career_boost:month' => [2500, 'Career Boost — 1 month'], 'plan:career_boost:year' => [25000, 'Career Boost — 1 year'],
    'ai_pack:100' => [2000, 'AI credit pack — 100 credits'], 'ai_pack:500' => [8000, 'AI credit pack — 500 credits'],
    'inst_plan:recruiter_pack' => [75000, 'Recruiter Pack — 1 quarter'], 'inst_plan:hiring_partner' => [250000, 'Hiring Partner — 1 year'],
];
if (is_post() && $a === 'buy') {
    csrf_check();
    $item = (string)post('item');
    if (!isset($catalog[$item])) abort(400);
    if (str_starts_with($item, 'inst_plan:') && $me['type'] !== 'institution') abort(403);
    if (str_starts_with($item, 'plan:') && $me['type'] !== 'teacher') abort(403);
    try { $pp = start_platform_payment($uid, $item, $catalog[$item][0], (string)post('phone')); }
    catch (Throwable $e) { flash('error', $e->getMessage()); back(); }
    audit('billing.payment_started', 'platform_payment', $pp['id'], 'success', ['item' => $item]);
    redirect(url('connect/billing', ['a' => 'wait', 'id' => $pp['id']]));
}
if ($a === 'wait') {
    $pp = one('SELECT * FROM platform_payments WHERE id=? AND user_id=?', [int_in('id'), $uid]);
    if (!$pp) abort(404);
    connect_layout_start(t('Mobile Money payment'));
    echo '<div class="card shadow-sm mx-auto" style="max-width:520px"><div class="card-body text-center p-4">';
    if ($pp['status'] === 'pending') {
        echo '<div data-poll="' . e(url('api/payment_status', ['pp' => $pp['id']])) . '"></div><div class="spinner-border text-primary mb-3"></div><h2 class="h5">' . e(t('Confirm on your phone')) . '</h2><p>' . e(t('A payment request of :a was sent to :p. Enter your PIN on your phone to approve it. Never share your PIN.', ['a' => money($pp['amount'], 'XAF'), 'p' => $pp['phone']])) . '</p>';
        if (config('payments.mode') === 'simulate') {
            echo '<div class="alert alert-warning small">' . e(t('Simulation mode: no real money moves.')) . '</div><div class="d-flex justify-content-center gap-2">';
            foreach (['SUCCESSFUL' => ['btn-success', t('Simulate success')], 'FAILED' => ['btn-outline-danger', t('Simulate failure')]] as $st => [$c, $l]) echo '<form method="post" action="' . e(url('api/payment_simulator')) . '">' . csrf_field() . '<input type="hidden" name="pp" value="' . (int)$pp['id'] . '"><input type="hidden" name="status" value="' . $st . '"><button class="btn btn-sm ' . $c . '">' . e($l) . '</button></form>';
            echo '</div>';
        }
    } elseif ($pp['status'] === 'paid') {
        echo '<i class="bi bi-check-circle-fill text-success display-4"></i><h2 class="h5 mt-2">' . e(t('Payment confirmed')) . '</h2><p>' . e(t($catalog[$pp['purpose']][1] ?? $pp['purpose'])) . '</p><a class="btn btn-primary" href="' . e(str_starts_with($pp['purpose'], 'resource:') ? url('connect/resources', ['a' => 'view', 'id' => substr($pp['purpose'], 9)]) : (str_starts_with($pp['purpose'], 'featured_job:') || str_starts_with($pp['purpose'], 'inst_plan:') ? url('careers/manage') : url('connect/billing'))) . '">' . e(t('Continue')) . '</a>';
    } else {
        echo '<i class="bi bi-x-circle-fill text-danger display-4"></i><h2 class="h5 mt-2">' . e(t('Payment not completed')) . '</h2><a class="btn btn-primary" href="' . e(url('connect/billing')) . '">' . e(t('Back')) . '</a>';
    }
    echo '</div></div>';
    connect_layout_end();
    exit;
}
$remaining = ai_remaining('platform', $uid);
$plans = all("SELECT * FROM plans WHERE kind='teacher' ORDER BY sort");
$history = all('SELECT * FROM platform_payments WHERE user_id=? ORDER BY created_at DESC LIMIT 20', [$uid]);
connect_layout_start(t('Plans & billing'));
$active = $me['plan_expires'] && strtotime($me['plan_expires']) >= strtotime('today') ? $me['plan_code'] : 'free';
echo '<div class="alert alert-light border">' . e(t('Current plan')) . ': <strong>' . e(plan($active)['name'] ?? 'Free') . '</strong>' . ($active !== 'free' ? ' · ' . e(t('until')) . ' ' . e(fdate($me['plan_expires'])) : '') . ' · ' . e(t('AI credits left this month')) . ': <strong>' . ($remaining < 0 ? e(t('Unlimited (fair use)')) : $remaining) . '</strong></div>';
$buy = function (string $item, string $label, string $cls = 'btn-primary') use ($me) {
    return '<form method="post" action="' . e(url('connect/billing', ['a' => 'buy'])) . '" class="d-flex gap-2 mt-2">' . csrf_field() . '<input type="hidden" name="item" value="' . e($item) . '"><input class="form-control form-control-sm" name="phone" placeholder="6XXXXXXXX" required value="' . e($me['phone']) . '" aria-label="' . e(t('Mobile Money number')) . '"><button class="btn btn-sm ' . $cls . ' text-nowrap">' . e($label) . '</button></form>';
};
if ($me['type'] === 'teacher') {
    echo '<div class="row g-3 mb-3">';
    foreach ($plans as $p) {
        echo '<div class="col-md-4"><div class="card shadow-sm h-100' . ($p['code'] === 'connect_pro' ? ' border-primary' : '') . '"><div class="card-body"><h2 class="h5">' . e($p['name']) . '</h2><div class="fs-4 fw-bold">' . number_format((int)$p['price'], 0, ',', ' ') . ' XAF</div><div class="small text-muted">' . ($p['price'] ? e(t('per month · or :y XAF/yr', ['y' => number_format((int)$p['price_year'], 0, ',', ' ')])) : e(t('forever'))) . '</div><ul class="small mt-2">';
        foreach (explode(',', (string)$p['features']) as $f) echo '<li>' . e(t(ucfirst(str_replace('_', ' ', trim($f))))) . '</li>';
        echo '</ul>';
        if ($p['price']) echo $buy('plan:' . $p['code'] . ':month', t('Pay 1 month')) . $buy('plan:' . $p['code'] . ':year', t('Pay 1 year'), 'btn-outline-primary');
        echo '</div></div></div>';
    }
    echo '</div>';
}
if ($me['type'] === 'institution') {
    $page = one('SELECT * FROM institution_pages WHERE owner_id=?', [$uid]);
    echo '<div class="row g-3 mb-3"><div class="col-md-6"><div class="card shadow-sm h-100"><div class="card-body"><h2 class="h6">' . e(t('Recruiter Pack')) . ' — 75 000 XAF / ' . e(t('quarter')) . '</h2><p class="small">' . e(t('10 vacancies, 3 recruiter seats, AI evidence summaries, interview scheduling.')) . '</p>' . $buy('inst_plan:recruiter_pack', t('Buy')) . '</div></div></div><div class="col-md-6"><div class="card shadow-sm h-100"><div class="card-body"><h2 class="h6">' . e(t('Hiring Partner')) . ' — 250 000 XAF / ' . e(t('year')) . '</h2><p class="small">' . e(t('Unlimited vacancies, employer branding page, analytics.')) . '</p>' . $buy('inst_plan:hiring_partner', t('Buy')) . '</div></div></div></div>';
    if ($page && $page['plan_code']) echo '<div class="alert alert-info small">' . e(t('Active recruitment plan')) . ': ' . e(t(ucwords(str_replace('_', ' ', $page['plan_code'])))) . ' · ' . e(t('until')) . ' ' . e(fdate($page['plan_expires'])) . '</div>';
}
echo '<div class="card shadow-sm mb-3"><div class="card-body"><h2 class="h6">' . e(t('AI credit packs')) . '</h2><div class="row g-2"><div class="col-md-6">100 ' . e(t('credits')) . ' — 2 000 XAF' . $buy('ai_pack:100', t('Buy')) . '</div><div class="col-md-6">500 ' . e(t('credits')) . ' — 8 000 XAF' . $buy('ai_pack:500', t('Buy')) . '</div></div></div></div>';
echo '<div class="card shadow-sm"><div class="card-body"><h2 class="h6">' . e(t('Payment history')) . '</h2><table class="table table-sm"><tbody>';
foreach ($history as $h) echo '<tr><td class="small">' . e(fdate($h['created_at'], true)) . '</td><td>' . e(t($catalog[$h['purpose']][1] ?? $h['purpose'])) . '</td><td>' . money($h['amount'], 'XAF') . '</td><td>' . badge($h['status']) . '</td></tr>';
if (!$history) echo '<tr><td class="text-muted small">' . e(t('No payments yet.')) . '</td></tr>';
echo '</tbody></table><div class="x-small text-muted">' . e(t('Prices exclude VAT where applicable. Renewal is manual; plans expire at the end of the paid period with no automatic charge.')) . '</div></div></div>';
connect_layout_end();
