<?php
/**
 * Payments (SRS 4.8, 10.3, 12.3):
 *  - receipt/invoice numbering inside transactions
 *  - invoice balance recalculation from items and verified payments
 *  - Mobile Money via Campay (MTN MoMo + Orange Money) or offline simulator
 *  - idempotent, signature-verified callbacks (AC-013)
 */

function next_number(string $kind, int $schoolId): string
{
    $s = one('SELECT code, receipt_prefix, invoice_prefix FROM schools WHERE id=? FOR UPDATE', [$schoolId]);
    $prefix = $kind === 'receipt' ? $s['receipt_prefix'] : $s['invoice_prefix'];
    $year = date('Y');
    $like = $prefix . '-' . $year . '-%';
    if ($kind === 'receipt') {
        $last = val('SELECT receipt_no FROM payments WHERE school_id=? AND receipt_no LIKE ? ORDER BY id DESC LIMIT 1', [$schoolId, $like]);
    } else {
        $last = val('SELECT invoice_no FROM invoices WHERE school_id=? AND invoice_no LIKE ? ORDER BY id DESC LIMIT 1', [$schoolId, $like]);
    }
    $seq = $last ? ((int)substr($last, strrpos($last, '-') + 1)) + 1 : 1;
    return sprintf('%s-%s-%06d', $prefix, $year, $seq);
}

function invoice_recalc(int $invoiceId): void
{
    $total = (int) val('SELECT COALESCE(SUM(amount),0) FROM invoice_items WHERE invoice_id=?', [$invoiceId]);
    $paid = (int) val("SELECT COALESCE(SUM(amount),0) FROM payments WHERE invoice_id=? AND status IN ('verified','reversed')", [$invoiceId]);
    $inv = one('SELECT status FROM invoices WHERE id=?', [$invoiceId]);
    if (!$inv) return;
    $status = $inv['status'] === 'void' ? 'void' : ($paid <= 0 ? 'unpaid' : ($paid >= $total ? 'paid' : 'partial'));
    update('invoices', ['total' => max(0, $total), 'paid' => $paid, 'status' => $status], 'id=?', [$invoiceId]);
}

function student_balance(int $studentId): int
{
    $billed = (int) val("SELECT COALESCE(SUM(total),0) FROM invoices WHERE student_id=? AND status<>'void'", [$studentId]);
    $paid = (int) val("SELECT COALESCE(SUM(amount),0) FROM payments WHERE student_id=? AND status IN ('verified','reversed')", [$studentId]);
    return $billed - $paid;
}

/**
 * Record a verified (manual) payment. Returns payment id.
 * Payments are append-only: corrections happen through reversal entries (BR-05).
 */
function record_payment(array $d): int
{
    return tx(function () use ($d) {
        $d['school_id'] = $d['school_id'] ?? sid();
        $d['paid_at'] = $d['paid_at'] ?? date('Y-m-d H:i:s');
        $d['status'] = $d['status'] ?? 'verified';
        if ($d['status'] === 'verified' && empty($d['receipt_no'])) $d['receipt_no'] = next_number('receipt', (int)$d['school_id']);
        $id = insert('payments', $d);
        if (!empty($d['invoice_id'])) invoice_recalc((int)$d['invoice_id']);
        audit('finance.payment_recorded', 'payment', $id, 'success', ['amount' => $d['amount'], 'method' => $d['method'], 'receipt' => $d['receipt_no'] ?? null], (int)$d['school_id']);
        return $id;
    });
}

// ---------------------------------------------------------------------
// Mobile Money provider (Campay aggregator)
// ---------------------------------------------------------------------

function campay_token(): string
{
    $r = http_json('POST', rtrim(config('payments.campay_base'), '/') . '/token/', ['username' => config('payments.campay_user'), 'password' => config('payments.campay_pass')]);
    if (empty($r['token'])) throw new RuntimeException('Payment provider authentication failed');
    return $r['token'];
}

/** Initiate a collection request on the payer's phone. Returns provider reference. */
function momo_initiate(string $phone, int $amount, string $description, string $externalRef): array
{
    $phone = preg_replace('/\D/', '', $phone);
    if (strlen($phone) === 9) $phone = '237' . $phone;
    if (!preg_match('/^2376\d{8}$/', $phone)) throw new RuntimeException(t('Enter a valid Cameroon mobile number (6XXXXXXXX).'));
    $mode = config('payments.mode', 'simulate');
    if ($mode === 'simulate') {
        return ['reference' => 'SIM-' . strtoupper(rand_token(6)), 'operator' => preg_match('/^2376(5[5-9]|9)/', $phone) ? 'orange_money' : 'mtn_momo', 'simulated' => true];
    }
    $token = campay_token();
    $r = http_json('POST', rtrim(config('payments.campay_base'), '/') . '/collect/', [
        'amount' => (string)$amount, 'currency' => 'XAF', 'from' => $phone,
        'description' => mb_substr($description, 0, 100), 'external_reference' => $externalRef,
    ], ['Authorization: Token ' . $token]);
    if (empty($r['reference'])) throw new RuntimeException(t('The payment provider rejected the request.'));
    return ['reference' => $r['reference'], 'operator' => strtolower($r['operator'] ?? '') === 'orange' ? 'orange_money' : 'mtn_momo', 'ussd' => $r['ussd_code'] ?? null];
}

function http_json(string $method, string $url, array $body = [], array $headers = []): array
{
    $ch = curl_init($url);
    curl_setopt_array($ch, [
        CURLOPT_RETURNTRANSFER => true, CURLOPT_TIMEOUT => 30, CURLOPT_CUSTOMREQUEST => $method,
        CURLOPT_HTTPHEADER => array_merge(['Content-Type: application/json', 'Accept: application/json'], $headers),
    ]);
    if ($method !== 'GET') curl_setopt($ch, CURLOPT_POSTFIELDS, json_encode($body));
    $res = curl_exec($ch);
    $err = curl_error($ch);
    curl_close($ch);
    if ($res === false) throw new RuntimeException('HTTP error: ' . $err);
    return json_decode($res, true) ?: [];
}

/**
 * Process a provider callback idempotently. Duplicate callbacks are acknowledged without
 * creating a second payment or receipt (AC-013). External failures never corrupt local state (NFR-012).
 * Returns one of: verified | duplicate | failed | unknown
 */
function process_payment_callback(string $provider, string $providerRef, string $status, string $externalRef, int $amount, string $rawPayload = ''): string
{
    $eventId = $providerRef . ':' . strtoupper($status);
    try {
        insert('webhook_events', ['provider' => $provider, 'event_id' => $eventId, 'payload' => mb_substr($rawPayload, 0, 60000)]);
    } catch (PDOException $e) {
        audit('payments.callback_duplicate', 'webhook', $eventId, 'success', null, null);
        return 'duplicate';
    }
    $result = tx(function () use ($provider, $providerRef, $status, $externalRef, $amount) {
        // School fee payment?
        $p = one('SELECT * FROM payments WHERE idempotency_key=? FOR UPDATE', [$externalRef]);
        if ($p) {
            if ($p['status'] === 'verified') return 'duplicate';
            if (strtoupper($status) === 'SUCCESSFUL') {
                if ((int)$p['amount'] !== $amount && $amount > 0) {
                    audit('payments.amount_mismatch', 'payment', $p['id'], 'failure', ['expected' => $p['amount'], 'got' => $amount], (int)$p['school_id']);
                    return 'failed';
                }
                $receipt = next_number('receipt', (int)$p['school_id']);
                update('payments', ['status' => 'verified', 'provider_ref' => $providerRef, 'receipt_no' => $receipt, 'paid_at' => date('Y-m-d H:i:s')], 'id=?', [$p['id']]);
                if ($p['invoice_id']) invoice_recalc((int)$p['invoice_id']);
                audit('finance.payment_verified', 'payment', $p['id'], 'success', ['receipt' => $receipt, 'provider' => $provider], (int)$p['school_id']);
                notify_guardians((int)$p['student_id'], t('Payment received'), t('Receipt :r for :a.', ['r' => $receipt, 'a' => money($p['amount'], 'XAF')]), url('sms/finance', ['a' => 'receipt', 'id' => $p['id']]), ['email', 'sms']);
                return 'verified';
            }
            update('payments', ['status' => 'failed', 'provider_ref' => $providerRef], 'id=?', [$p['id']]);
            return 'failed';
        }
        // Platform purchase (Connect plans, AI packs, featured jobs, resources)?
        $pp = one('SELECT * FROM platform_payments WHERE idempotency_key=? FOR UPDATE', [$externalRef]);
        if ($pp) {
            if ($pp['status'] === 'paid') return 'duplicate';
            if (strtoupper($status) === 'SUCCESSFUL') {
                update('platform_payments', ['status' => 'paid', 'provider_ref' => $providerRef], 'id=?', [$pp['id']]);
                fulfil_platform_purchase($pp);
                return 'verified';
            }
            update('platform_payments', ['status' => 'failed', 'provider_ref' => $providerRef], 'id=?', [$pp['id']]);
            return 'failed';
        }
        return 'unknown';
    });
    q('UPDATE webhook_events SET result=? WHERE provider=? AND event_id=?', [$result, $provider, $eventId]);
    return $result;
}

/** Grant entitlements after a verified platform payment (server-side, SRS 17.1). */
function fulfil_platform_purchase(array $pp): void
{
    $uid = (int)$pp['user_id'];
    $purpose = $pp['purpose'];
    if (preg_match('/^plan:(connect_pro|career_boost):(month|year)$/', $purpose, $m)) {
        $u = one('SELECT plan_code, plan_expires FROM platform_users WHERE id=?', [$uid]);
        $start = ($u['plan_code'] === $m[1] && $u['plan_expires'] && strtotime($u['plan_expires']) > time()) ? $u['plan_expires'] : date('Y-m-d');
        $end = date('Y-m-d', strtotime($start . ($m[2] === 'month' ? ' +1 month' : ' +1 year')));
        update('platform_users', ['plan_code' => $m[1], 'plan_expires' => $end], 'id=?', [$uid]);
        insert('subscriptions', ['subject_kind' => 'teacher', 'subject_id' => $uid, 'plan_code' => $m[1], 'billing' => $m[2] === 'month' ? 'monthly' : 'annual', 'starts_at' => $start, 'ends_at' => $end, 'amount' => $pp['amount']]);
        notify('platform', $uid, t('Plan activated'), t('Your plan is active until :d.', ['d' => fdate($end)]), url('connect/billing'));
    } elseif (preg_match('/^inst_plan:(recruiter_pack|hiring_partner)$/', $purpose, $m)) {
        $page = one('SELECT * FROM institution_pages WHERE owner_id=?', [$uid]);
        if ($page) {
            $start = ($page['plan_code'] === $m[1] && $page['plan_expires'] && strtotime($page['plan_expires']) > time()) ? $page['plan_expires'] : date('Y-m-d');
            $end = date('Y-m-d', strtotime($start . ($m[1] === 'recruiter_pack' ? ' +3 months' : ' +1 year')));
            update('institution_pages', ['plan_code' => $m[1], 'plan_expires' => $end], 'id=?', [$page['id']]);
            insert('subscriptions', ['subject_kind' => 'institution', 'subject_id' => $page['id'], 'plan_code' => $m[1], 'billing' => $m[1] === 'recruiter_pack' ? 'termly' : 'annual', 'starts_at' => $start, 'ends_at' => $end, 'amount' => $pp['amount']]);
            notify('platform', $uid, t('Recruitment plan activated'), t('Active until :d.', ['d' => fdate($end)]), url('careers/manage'));
        }
    } elseif (preg_match('/^ai_pack:(\d+)$/', $purpose, $m)) {
        q('UPDATE platform_users SET ai_credits_bonus = ai_credits_bonus + ? WHERE id=?', [(int)$m[1], $uid]);
        notify('platform', $uid, t('AI credits added'), (int)$m[1] . ' ' . t('credits'), url('connect/billing'));
    } elseif (preg_match('/^featured_job:(\d+)$/', $purpose, $m)) {
        q('UPDATE jobs SET featured_until = DATE_ADD(GREATEST(COALESCE(featured_until, CURDATE()), CURDATE()), INTERVAL 30 DAY) WHERE id=?', [(int)$m[1]]);
        notify('platform', $uid, t('Vacancy featured'), t('Your vacancy is featured for 30 days.'), url('careers/manage'));
    } elseif (preg_match('/^resource:(\d+)$/', $purpose, $m)) {
        q("UPDATE resource_purchases SET status='paid', reference=? WHERE resource_id=? AND user_id=?", [$pp['idempotency_key'], (int)$m[1], $uid]);
        notify('platform', $uid, t('Purchase complete'), t('You can now download the resource.'), url('connect/resources', ['a' => 'view', 'id' => $m[1]]));
    }
    audit('billing.fulfilled', 'platform_payment', $pp['id'], 'success', ['purpose' => $purpose]);
}

/** Create a pending platform payment and send a MoMo prompt. */
function start_platform_payment(int $userId, string $purpose, int $amount, string $phone): array
{
    $key = 'PP-' . strtoupper(rand_token(10));
    $init = momo_initiate($phone, $amount, 'CREDORA ' . $purpose, $key);
    $id = insert('platform_payments', ['user_id' => $userId, 'purpose' => $purpose, 'amount' => $amount, 'phone' => $phone, 'provider' => 'campay', 'provider_ref' => $init['reference'], 'idempotency_key' => $key]);
    return ['id' => $id, 'key' => $key] + $init;
}

/** Signature for simulated / provider callbacks. */
function callback_signature(array $fields): string
{
    return jwt_encode(['ref' => $fields['reference'], 'ext' => $fields['external_reference'], 'st' => $fields['status'], 'amt' => (int)$fields['amount'], 'iat' => time()], (string)config('payments.webhook_secret'));
}
