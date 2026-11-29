<?php
/** Optional payroll: components, payslips, approval, payment status (SMS-FR-080). */
require_sms();
$a = action();
$sid = sid();

// Teachers can see their own payslips when payroll is enabled
if ($a === 'mine' || role() === 'teacher') {
    require_sms(['teacher', 'admin', 'finance', 'owner']);
    if (!school_has('payroll')) abort(402, t('Payroll is not enabled for this school.'));
    if ($a === 'slip') { /* handled below */ } else {
        $rows = all("SELECT ps.*, pr.month FROM payslips ps JOIN payroll_runs pr ON pr.id=ps.run_id WHERE ps.user_id=? AND pr.status IN ('approved','paid') ORDER BY pr.month DESC", [uid()]);
        sms_layout_start(t('My payslips'));
        echo '<div class="card shadow-sm"><div class="list-group list-group-flush">';
        foreach ($rows as $r) echo '<a class="list-group-item list-group-item-action d-flex justify-content-between" href="' . e(url('sms/payroll', ['a' => 'slip', 'id' => $r['id']])) . '"><span>' . e($r['month']) . '</span><span>' . money($r['net']) . ' ' . badge($r['status']) . '</span></a>';
        if (!$rows) echo empty_state(t('No payslips yet.'));
        echo '</div></div>';
        sms_layout_end();
        exit;
    }
}

if ($a === 'slip') {
    $ps = tfind('payslips', int_in('id'));
    if ((int)$ps['user_id'] !== uid() && !can('payroll.manage') && !can('payroll.approve')) abort(403);
    $run = one('SELECT * FROM payroll_runs WHERE id=?', [$ps['run_id']]);
    if ((int)$ps['user_id'] === uid() && !in_array($run['status'], ['approved', 'paid'], true) && !can('payroll.manage')) abort(403);
    $u = one('SELECT u.name, sp.staff_no, sp.position FROM users u LEFT JOIN staff_profiles sp ON sp.user_id=u.id WHERE u.id=?', [$ps['user_id']]);
    $items = json_decode((string)$ps['items'], true) ?: [];
    $gains = array_filter($items, fn($it) => $it['amount'] >= 0);
    $deds = array_filter($items, fn($it) => $it['amount'] < 0);
    $gross = (int)$ps['basic'] + array_sum(array_column($gains, 'amount'));
    require_doc('payslip');
    doc_layout_start(t('Payslip') . ' ' . $run['month'] . ' — ' . $u['name']);
    echo doc_page_open() . doc_header(school(), t('Payslip'), t('Pay period') . ' ' . $run['month']);
    echo doc_info([[t('Employee'), $u['name'], true], [t('Staff no.'), $u['staff_no'] ?: '—'], [t('Position'), $u['position'] ?: '—'], [t('Pay period'), $run['month']], [t('Status'), t(ucfirst($ps['status']))]], 3);
    echo '<div class="doc-grid2"><div><div class="doc-section">' . e(t('Earnings')) . '</div><table class="doc-table compact"><tbody><tr><td class="l">' . e(t('Basic salary')) . '</td><td class="r strong">' . money($ps['basic']) . '</td></tr>';
    foreach ($gains as $it) echo '<tr><td class="l">' . e($it['label']) . '</td><td class="r">' . money($it['amount']) . '</td></tr>';
    echo '</tbody><tfoot><tr><td class="l">' . e(t('Gross pay')) . '</td><td class="r">' . money($gross) . '</td></tr></tfoot></table></div>';
    echo '<div><div class="doc-section">' . e(t('Deductions')) . '</div><table class="doc-table compact"><tbody>';
    foreach ($deds as $it) echo '<tr><td class="l">' . e($it['label']) . '</td><td class="r fail">' . money($it['amount']) . '</td></tr>';
    if (!$deds) echo '<tr><td class="l" colspan="2">' . e(t('No deductions')) . '</td></tr>';
    echo '</tbody><tfoot><tr><td class="l">' . e(t('Total deductions')) . '</td><td class="r">' . money(array_sum(array_column($deds, 'amount'))) . '</td></tr></tfoot></table></div></div>';
    echo '<div class="doc-kpis" style="--n:3"><div class="doc-kpi"><b>' . money($gross) . '</b><span>' . e(t('Gross pay')) . '</span></div><div class="doc-kpi"><b>' . money(-array_sum(array_column($deds, 'amount'))) . '</b><span>' . e(t('Deductions')) . '</span></div><div class="doc-kpi hl"><b>' . money($ps['net']) . '</b><span>' . e(t('Net pay')) . '</span></div></div>';
    echo '<div class="rc-words"><b>' . e(t('Net pay in words')) . ':</b> ' . e(ucfirst(amount_words_en(max(0, (int)$ps['net'])))) . ' CFA francs / ' . e(ucfirst(amount_words_fr(max(0, (int)$ps['net'])))) . ' francs CFA</div>';
    echo doc_signatures([t('Employee'), t('Bursar'), t('Principal')]) . doc_footer('PAY-' . $run['month'] . '-' . $ps['id']) . doc_page_close();
    doc_layout_end();
    exit;
}

if (!can('payroll.manage') && !can('payroll.approve')) abort(403);
if (!school_has('payroll')) {
    sms_layout_start(t('Payroll'));
    echo '<div class="alert alert-info">' . e(t('Payroll is an optional module (Premium plan). An administrator can enable it in Settings once the plan includes it.')) . '</div>';
    sms_layout_end();
    exit;
}

if (is_post()) {
    csrf_check();
    if ($a === 'create') {
        require_perm('payroll.manage');
        $month = preg_match('/^\d{4}-\d{2}$/', (string)post('month')) ? post('month') : date('Y-m');
        if (val('SELECT 1 FROM payroll_runs WHERE school_id=? AND month=?', [$sid, $month])) { flash('error', t('A payroll run already exists for this month.')); back(); }
        $rid = tx(function () use ($sid, $month) {
            $rid = insert('payroll_runs', ['school_id' => $sid, 'month' => $month, 'created_by' => uid()]);
            foreach (all("SELECT sp.* FROM staff_profiles sp JOIN users u ON u.id=sp.user_id WHERE sp.school_id=? AND sp.employment_status<>'left' AND u.status='active' AND sp.base_salary>0", [$sid]) as $sp) {
                $basic = (int)$sp['base_salary'];
                $cnps = -(int)round($basic * 0.042); // employee social insurance (CNPS 4.2%) — configurable per school during Discovery
                $items = [['label' => t('CNPS (employee 4.2%)'), 'amount' => $cnps]];
                insert('payslips', ['school_id' => $sid, 'run_id' => $rid, 'user_id' => $sp['user_id'], 'basic' => $basic, 'allowances' => 0, 'deductions' => -$cnps, 'net' => $basic + $cnps, 'items' => json_encode($items, JSON_UNESCAPED_UNICODE)]);
            }
            return $rid;
        });
        audit('payroll.run_created', 'payroll_run', $rid);
        redirect(url('sms/payroll', ['a' => 'run', 'id' => $rid]));
    }
    if ($a === 'line') {
        require_perm('payroll.manage');
        $ps = tfind('payslips', int_in('id'));
        $run = tfind('payroll_runs', $ps['run_id']);
        if ($run['status'] !== 'draft') abort(403);
        $items = json_decode((string)$ps['items'], true) ?: [];
        $amt = (int)post('amount');
        if (post('type') === 'deduction') $amt = -abs($amt); else $amt = abs($amt);
        $items[] = ['label' => mb_substr((string)post('label'), 0, 80) ?: t('Adjustment'), 'amount' => $amt];
        $allow = array_sum(array_filter(array_column($items, 'amount'), fn($x) => $x > 0));
        $ded = -array_sum(array_filter(array_column($items, 'amount'), fn($x) => $x < 0));
        update('payslips', ['items' => json_encode($items, JSON_UNESCAPED_UNICODE), 'allowances' => $allow, 'deductions' => $ded, 'net' => (int)$ps['basic'] + $allow - $ded], 'id=?', [$ps['id']]);
        audit('payroll.line_added', 'payslip', $ps['id'], 'success', ['amount' => $amt]);
        back();
    }
    if ($a === 'approve') {
        require_perm('payroll.approve');
        $run = tfind('payroll_runs', int_in('id'));
        if ($run['status'] !== 'draft') back();
        update('payroll_runs', ['status' => 'approved', 'approved_by' => uid()], 'id=?', [$run['id']]);
        audit('payroll.approved', 'payroll_run', $run['id']);
        flash('success', t('Payroll approved.'));
        back();
    }
    if ($a === 'paid') {
        require_perm('payroll.manage');
        $run = tfind('payroll_runs', int_in('id'));
        if ($run['status'] !== 'approved') { flash('error', t('The owner must approve the payroll first.')); back(); }
        tx(function () use ($run, $sid) {
            update('payroll_runs', ['status' => 'paid'], 'id=?', [$run['id']]);
            q("UPDATE payslips SET status='paid' WHERE run_id=?", [$run['id']]);
            $total = (int) val('SELECT SUM(net) FROM payslips WHERE run_id=?', [$run['id']]);
            insert('expenses', ['school_id' => $sid, 'category' => 'Salaries', 'description' => t('Payroll') . ' ' . $run['month'], 'amount' => $total, 'expense_date' => date('Y-m-d'), 'method' => 'bank', 'reference' => 'PAYROLL-' . $run['month'], 'recorded_by' => uid()]);
        });
        foreach (all('SELECT user_id FROM payslips WHERE run_id=?', [$run['id']]) as $p) notify('sms', (int)$p['user_id'], t('Payslip available'), $run['month'], url('sms/payroll', ['a' => 'mine']));
        audit('payroll.paid', 'payroll_run', $run['id']);
        flash('success', t('Marked as paid and posted to expenses.'));
        back();
    }
}

if ($a === 'run') {
    $run = tfind('payroll_runs', int_in('id'));
    $slips = all('SELECT ps.*, u.name FROM payslips ps JOIN users u ON u.id=ps.user_id WHERE ps.run_id=? ORDER BY u.name', [$run['id']]);
    sms_layout_start(t('Payroll') . ' ' . $run['month'], t(ucfirst($run['status'])));
    echo '<div class="d-flex gap-2 mb-3">' . badge($run['status']);
    if ($run['status'] === 'draft' && can('payroll.approve')) echo post_button(url('sms/payroll', ['a' => 'approve']), e(t('Approve payroll')), 'btn-sm btn-success', t('Approve?'), ['id' => $run['id']]);
    if ($run['status'] === 'approved' && can('payroll.manage')) echo post_button(url('sms/payroll', ['a' => 'paid']), e(t('Mark as paid')), 'btn-sm btn-primary', t('Confirm salaries were paid?'), ['id' => $run['id']]);
    echo '</div><div class="card shadow-sm"><div class="table-responsive"><table class="table table-sm align-middle mb-0"><thead><tr><th>' . e(t('Staff')) . '</th><th class="text-end">' . e(t('Basic')) . '</th><th class="text-end">' . e(t('Allowances')) . '</th><th class="text-end">' . e(t('Deductions')) . '</th><th class="text-end">' . e(t('Net')) . '</th><th></th></tr></thead><tbody>';
    foreach ($slips as $s) {
        echo '<tr><td><a href="' . e(url('sms/payroll', ['a' => 'slip', 'id' => $s['id']])) . '">' . e($s['name']) . '</a></td><td class="text-end">' . money($s['basic']) . '</td><td class="text-end">' . money($s['allowances']) . '</td><td class="text-end">' . money($s['deductions']) . '</td><td class="text-end fw-semibold">' . money($s['net']) . '</td><td>';
        if ($run['status'] === 'draft' && can('payroll.manage')) echo '<form method="post" action="' . e(url('sms/payroll', ['a' => 'line'])) . '" class="d-flex gap-1">' . csrf_field() . '<input type="hidden" name="id" value="' . (int)$s['id'] . '"><select class="form-select form-select-sm" name="type"><option value="allowance">+</option><option value="deduction">−</option></select><input class="form-control form-control-sm" name="label" placeholder="' . e(t('Label')) . '" style="width:110px"><input class="form-control form-control-sm" type="number" name="amount" style="width:100px"><button class="btn btn-sm btn-light"><i class="bi bi-plus"></i></button></form>';
        echo '</td></tr>';
    }
    echo '</tbody><tfoot><tr class="fw-bold"><td>' . e(t('Total')) . '</td><td colspan="3"></td><td class="text-end">' . money(array_sum(array_column($slips, 'net'))) . '</td><td></td></tr></tfoot></table></div></div>';
    sms_layout_end();
    exit;
}

$runs = all('SELECT pr.*, (SELECT SUM(net) FROM payslips ps WHERE ps.run_id=pr.id) total, (SELECT COUNT(*) FROM payslips ps WHERE ps.run_id=pr.id) n FROM payroll_runs pr WHERE pr.school_id=? ORDER BY pr.month DESC', [$sid]);
sms_layout_start(t('Payroll'));
if (can('payroll.manage')) echo '<form method="post" action="' . e(url('sms/payroll', ['a' => 'create'])) . '" class="d-flex gap-2 mb-3">' . csrf_field() . '<input class="form-control form-control-sm w-auto" type="month" name="month" value="' . date('Y-m') . '"><button class="btn btn-sm btn-primary">' . e(t('Prepare payroll run')) . '</button><span class="small text-muted align-self-center">' . e(t('Uses each staff member’s base salary; add allowances and deductions per payslip.')) . '</span></form>';
echo '<div class="card shadow-sm"><div class="list-group list-group-flush">';
foreach ($runs as $r) echo '<a class="list-group-item list-group-item-action d-flex justify-content-between" href="' . e(url('sms/payroll', ['a' => 'run', 'id' => $r['id']])) . '"><span>' . e($r['month']) . ' · ' . (int)$r['n'] . ' ' . e(t('staff')) . '</span><span>' . money($r['total']) . ' ' . badge($r['status']) . '</span></a>';
if (!$runs) echo empty_state(t('No payroll runs yet.'));
echo '</div></div>';
sms_layout_end();
