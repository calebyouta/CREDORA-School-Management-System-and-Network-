<?php
/** School configuration and My School access management (SMS-FR-004, INT-FR-004/007/008). */
require_perm('settings.manage');
$a = action();
$sid = sid();
$s = school();

if (is_post()) {
    csrf_check();
    if ($a === 'save') {
        $d = [
            'name' => mb_substr((string)post('name'), 0, 160), 'motto' => post('motto'), 'address' => post('address'), 'city' => post('city'), 'phone' => post('phone'), 'email' => post('email'), 'website' => post('website'),
            'currency' => preg_match('/^[A-Z]{3}$/', (string)post('currency')) ? post('currency') : 'XAF', 'language' => post('language') === 'fr' ? 'fr' : 'en',
            'timezone' => in_array(post('timezone'), timezone_identifiers_list(), true) ? post('timezone') : 'Africa/Douala',
            'subsystem' => in_array(post('subsystem'), ['anglophone', 'francophone', 'bilingual'], true) ? post('subsystem') : 'anglophone',
            'mark_max' => max(1, (float)post('mark_max', 20)), 'pass_mark' => max(0, (float)post('pass_mark', 10)),
            'school_days' => implode(',', array_values(array_intersect(array_map('strval', (array)($_POST['days'] ?? [])), ['1', '2', '3', '4', '5', '6', '7']))) ?: '1,2,3,4,5',
            'admission_format' => str_contains((string)post('admission_format'), '{SEQ}') ? mb_substr((string)post('admission_format'), 0, 60) : '{CODE}/{YEAR}/{SEQ}',
            'receipt_prefix' => preg_replace('/[^A-Z0-9]/', '', strtoupper((string)post('receipt_prefix'))) ?: 'RCP',
            'invoice_prefix' => preg_replace('/[^A-Z0-9]/', '', strtoupper((string)post('invoice_prefix'))) ?: 'INV',
            'payroll_enabled' => post('payroll_enabled') && in_array('payroll', plan_features($s['plan_code']), true) ? 1 : 0,
            'sso_enabled' => post('sso_enabled') ? 1 : 0,
            'primary_color' => theme_valid((string)post('primary_color')),
            'alert_sms' => post('alert_sms') ? 1 : 0,
            'alert_whatsapp' => post('alert_whatsapp') ? 1 : 0,
            'require_2fa' => post('require_2fa') ? 1 : 0,
        ];
        if ($d['pass_mark'] > $d['mark_max']) { flash('error', t('Pass mark cannot exceed the maximum mark.')); back(); }
        try { if ($up = handle_upload('logo', 'logos', ['png', 'jpg', 'jpeg', 'webp'])) $d['logo'] = $up['path']; } catch (RuntimeException $e) { flash('error', $e->getMessage()); back(); }
        update('schools', $d, 'id=?', [$sid]);
        audit('settings.update', 'school', $sid, 'success', array_diff_assoc(array_intersect_key($d, $s), array_intersect_key($s, $d)));
        if (!$d['sso_enabled'] && $s['sso_enabled']) q("UPDATE sso_grants SET status='suspended' WHERE school_id=? AND status='active'", [$sid]);
        flash('success', t('Settings saved.'));
        redirect(url('sms/settings'));
    }
    if ($a === 'grant') {
        require_perm('sso.manage');
        $g = tfind('sso_grants', int_in('id'));
        $to = ['revoke' => 'revoked', 'suspend' => 'suspended', 'reactivate' => 'active'][post('op')] ?? null;
        if (!$to) abort(400);
        if ($to === 'active' && !is_school_staff((int)$g['user_id'])) { flash('error', t('The account no longer has the Teacher role.')); back(); }
        update('sso_grants', ['status' => $to, 'revoked_at' => $to === 'active' ? null : date('Y-m-d H:i:s'), 'revoked_by' => $to === 'active' ? null : uid()], 'id=?', [$g['id']]);
        // Prompt revocation: SSO-created sessions re-check the grant on every request; also invalidate local sessions
        if ($to !== 'active') bump_epoch((int)$g['user_id']);
        $idp = one('SELECT id FROM school_identity_providers WHERE school_id=?', [$sid]);
        if ($idp) {
            q('UPDATE teacher_school_links SET status=?, status_changed_at=NOW() WHERE idp_id=? AND platform_user_id=?', [$to === 'active' ? 'active' : $to, $idp['id'], $g['platform_user_id']]);
            insert('integration_events', ['idp_id' => $idp['id'], 'platform_user_id' => $g['platform_user_id'], 'event' => $to === 'active' ? 'reactivated' : ($to === 'revoked' ? 'revoked' : 'suspended'), 'detail' => 'by school admin']);
        }
        audit('sso.grant_' . $to, 'sso_grant', $g['id'], 'success', ['user' => $g['user_id']]);
        notify('platform', (int)$g['platform_user_id'], t('My School access updated'), t(':s access is now :t.', ['s' => $s['name'], 't' => t($to)]), url('connect/myschool'));
        flash('success', t('Access updated. Any active session for this teacher has been invalidated.'));
        back();
    }
    if ($a === 'rotate_secret') {
        require_perm('sso.manage');
        $secret = rand_token(32);
        update('schools', ['sso_secret' => $secret], 'id=?', [$sid]);
        q('UPDATE school_identity_providers SET client_secret=? WHERE school_id=?', [$secret, $sid]);
        audit('sso.secret_rotated', 'school', $sid);
        flash('success', t('Federation secret rotated.'));
        back();
    }
}

sms_layout_start(t('Settings'));
$days = array_map('intval', explode(',', $s['school_days']));
$plan = plan($s['plan_code']);
?>
<div class="row g-3"><div class="col-lg-8">
<form method="post" enctype="multipart/form-data" action="<?= e(url('sms/settings', ['a' => 'save'])) ?>" class="card shadow-sm"><div class="card-body row g-3"><?= csrf_field() ?>
  <h2 class="h6 col-12 mb-0"><?= e(t('School profile & branding')) ?></h2>
  <div class="col-md-8"><label class="form-label"><?= e(t('School name')) ?></label><input class="form-control" name="name" required value="<?= e($s['name']) ?>"></div>
  <div class="col-md-4"><label class="form-label"><?= e(t('School code')) ?></label><input class="form-control" value="<?= e($s['code']) ?>" disabled></div>
  <div class="col-md-8"><label class="form-label"><?= e(t('Motto')) ?></label><input class="form-control" name="motto" value="<?= e($s['motto']) ?>"></div>
  <div class="col-md-4"><label class="form-label"><?= e(t('Logo')) ?></label><input class="form-control" type="file" name="logo" accept="image/*"></div>
  <div class="col-md-6"><label class="form-label"><?= e(t('Address')) ?></label><input class="form-control" name="address" value="<?= e($s['address']) ?>"></div>
  <div class="col-md-3"><label class="form-label"><?= e(t('City')) ?></label><input class="form-control" name="city" value="<?= e($s['city']) ?>"></div>
  <div class="col-md-3"><label class="form-label"><?= e(t('Phone')) ?></label><input class="form-control" name="phone" value="<?= e($s['phone']) ?>"></div>
  <div class="col-md-6"><label class="form-label"><?= e(t('Email')) ?></label><input class="form-control" type="email" name="email" value="<?= e($s['email']) ?>"></div>
  <div class="col-md-6"><label class="form-label"><?= e(t('Website')) ?></label><input class="form-control" name="website" value="<?= e($s['website']) ?>"></div>
  <div class="col-12"><label class="form-label d-block"><?= e(t('System colour')) ?></label>
    <div class="theme-picker">
      <?php $cur = theme_valid($s['primary_color']); ?>
      <label class="theme-swatch" title="<?= e(t('Default')) ?>"><input type="radio" name="primary_color" value=""<?= $cur ? '' : ' checked' ?>><span style="background:linear-gradient(135deg,#1F47C9,#FFB400)"></span><small><?= e(t('Default')) ?></small></label>
      <?php foreach (theme_presets() as $hex => $label): ?><label class="theme-swatch" title="<?= e(t($label)) ?>"><input type="radio" name="primary_color" value="<?= e($hex) ?>"<?= $cur === $hex ? ' checked' : '' ?>><span style="background:<?= e($hex) ?>"></span><small><?= e(t($label)) ?></small></label><?php endforeach; ?>
      <label class="theme-swatch" title="<?= e(t('Custom colour')) ?>"><input type="radio" name="primary_color" value="<?= e($cur && !isset(theme_presets()[$cur]) ? $cur : '#1F47C9') ?>" id="pc-custom"<?= $cur && !isset(theme_presets()[$cur]) ? ' checked' : '' ?>><input type="color" value="<?= e($cur ?: '#1F47C9') ?>" aria-label="<?= e(t('Custom colour')) ?>" oninput="var r=document.getElementById('pc-custom');r.value=this.value.toUpperCase();r.checked=true;"><small><?= e(t('Custom')) ?></small></label>
    </div>
    <div class="form-text"><?= e(t('Used for the sidebar, buttons and the headers of your printed documents (report cards, receipts, ID cards…).')) ?></div></div>
  <h2 class="h6 col-12 mb-0 mt-3"><?= e(t('Localisation & academic rules')) ?></h2>
  <div class="col-md-3"><label class="form-label"><?= e(t('Default language')) ?></label><select class="form-select" name="language"><?= sel(['en' => 'English', 'fr' => 'Français'], $s['language'], false) ?></select></div>
  <div class="col-md-3"><label class="form-label"><?= e(t('Currency')) ?></label><input class="form-control" name="currency" value="<?= e($s['currency']) ?>" maxlength="3"></div>
  <div class="col-md-3"><label class="form-label"><?= e(t('Time zone')) ?></label><input class="form-control" name="timezone" value="<?= e($s['timezone']) ?>"></div>
  <div class="col-md-3"><label class="form-label"><?= e(t('Subsystem')) ?></label><select class="form-select" name="subsystem"><?= sel(['anglophone' => t('Anglophone'), 'francophone' => t('Francophone'), 'bilingual' => t('Bilingual')], $s['subsystem'], false) ?></select></div>
  <div class="col-md-3"><label class="form-label"><?= e(t('Marks out of')) ?></label><input class="form-control" type="number" step="0.5" name="mark_max" value="<?= e($s['mark_max']) ?>"></div>
  <div class="col-md-3"><label class="form-label"><?= e(t('Pass mark')) ?></label><input class="form-control" type="number" step="0.5" name="pass_mark" value="<?= e($s['pass_mark']) ?>"></div>
  <div class="col-md-6"><label class="form-label d-block"><?= e(t('School days')) ?></label><?php for ($d = 1; $d <= 6; $d++): ?><label class="me-2 small"><input type="checkbox" name="days[]" value="<?= $d ?>"<?= in_array($d, $days, true) ? ' checked' : '' ?>> <?= e(mb_substr(day_name($d), 0, 3)) ?></label><?php endfor; ?></div>
  <div class="col-md-6"><label class="form-label"><?= e(t('Admission number format')) ?></label><input class="form-control" name="admission_format" value="<?= e($s['admission_format']) ?>"><div class="form-text">{CODE} {YEAR} {SEQ}</div></div>
  <div class="col-md-3"><label class="form-label"><?= e(t('Receipt prefix')) ?></label><input class="form-control" name="receipt_prefix" value="<?= e($s['receipt_prefix']) ?>"></div>
  <div class="col-md-3"><label class="form-label"><?= e(t('Invoice prefix')) ?></label><input class="form-control" name="invoice_prefix" value="<?= e($s['invoice_prefix']) ?>"></div>
  <div class="col-12"><div class="form-check"><input class="form-check-input" type="checkbox" name="payroll_enabled" value="1" id="pe"<?= $s['payroll_enabled'] ? ' checked' : '' ?><?= in_array('payroll', plan_features($s['plan_code']), true) ? '' : ' disabled' ?>><label class="form-check-label" for="pe"><?= e(t('Enable payroll module')) ?><?= in_array('payroll', plan_features($s['plan_code']), true) ? '' : ' (' . e(t('Not included in your plan')) . ')' ?></label></div>
    <div class="form-check"><input class="form-check-input" type="checkbox" name="sso_enabled" value="1" id="se"<?= $s['sso_enabled'] ? ' checked' : '' ?>><label class="form-check-label" for="se"><?= e(t('Allow teachers to link CREDORA Connect via My School')) ?></label></div></div>
  <div class="col-12"><h3 class="h6 mt-2 mb-1"><?= e(t('Alerts to parents by text message')) ?></h3><div class="small text-muted mb-1"><?= e(t('Absences, payments, report cards, fee reminders, meetings and conduct. Parents can choose SMS or WhatsApp in their account; text messages are billed by your SMS provider.')) ?></div>
    <div class="form-check form-switch"><input class="form-check-input" type="checkbox" role="switch" name="alert_sms" value="1" id="as"<?= !empty($s['alert_sms']) ? ' checked' : '' ?>><label class="form-check-label" for="as"><?= e(t('Send SMS alerts')) ?></label></div>
    <div class="form-check form-switch"><input class="form-check-input" type="checkbox" role="switch" name="alert_whatsapp" value="1" id="aw"<?= !empty($s['alert_whatsapp']) ? ' checked' : '' ?>><label class="form-check-label" for="aw"><?= e(t('Send WhatsApp alerts to parents who prefer WhatsApp')) ?></label></div>
    <?php if (config('sms.driver', 'log') === 'log'): ?><div class="small text-warning-emphasis mt-1"><i class="bi bi-info-circle"></i> <?= e(t('Test mode: messages are written to the delivery log, not sent. Configure an SMS provider in config.php to send real messages.')) ?></div><?php endif; ?>
    <a class="small" href="<?= e(url('sms/comms', ['a' => 'log'])) ?>"><?= e(t('View the delivery log')) ?></a></div>
  <div class="col-12"><h3 class="h6 mt-2 mb-1"><?= e(t('Security')) ?></h3>
    <div class="form-check form-switch"><input class="form-check-input" type="checkbox" role="switch" name="require_2fa" value="1" id="r2"<?= !empty($s['require_2fa']) ? ' checked' : '' ?>><label class="form-check-label" for="r2"><?= e(t('Require two-step sign-in for administrators, owners and finance staff')) ?></label></div></div>
  <div class="col-12"><button class="btn btn-primary"><?= e(t('Save settings')) ?></button></div>
</div></form>
</div>
<div class="col-lg-4">
  <div class="card shadow-sm mb-3"><div class="card-body"><h2 class="h6"><?= e(t('Plan')) ?></h2><div class="fs-5 fw-semibold"><?= e($plan['name'] ?? $s['plan_code']) ?></div><div class="small text-muted"><?= $plan && $plan['price'] ? number_format((int)$plan['price'], 0, ',', ' ') . ' XAF ' . e(t('per student / year')) : '' ?></div><div class="mt-2"><?php foreach (plan_features($s['plan_code']) as $f): ?><span class="chip"><?= e(t(ucfirst(str_replace('_', ' ', $f)))) ?></span><?php endforeach; ?></div><div class="small mt-2"><?= e(t('AI credits remaining this year')) ?>: <strong><?= ai_remaining('sms', uid(), $sid) ?></strong></div></div></div>
  <div class="card shadow-sm"><div class="card-body"><h2 class="h6"><?= e(t('Public admission link')) ?></h2><code class="small"><?= e(base_url(url('sms/admissions', ['a' => 'apply', 'school' => $s['code']]))) ?></code></div></div>
</div></div>

<?php if (can('sso.manage')):
    $grants = all('SELECT g.*, u.name, u.email, pu.name pname, pu.email pemail FROM sso_grants g JOIN users u ON u.id=g.user_id JOIN platform_users pu ON pu.id=g.platform_user_id WHERE g.school_id=? ORDER BY g.status, u.name', [$sid]);
?>
<div class="card shadow-sm mt-3"><div class="card-body">
  <div class="d-flex justify-content-between align-items-center"><h2 class="h6 mb-0"><i class="bi bi-box-arrow-in-right"></i> <?= e(t('My School — linked CREDORA Connect accounts')) ?></h2><?= post_button(url('sms/settings', ['a' => 'rotate_secret']), e(t('Rotate federation secret')), 'btn-sm btn-light', t('Rotating the secret invalidates in-flight launches. Continue?')) ?></div>
  <p class="small text-muted mt-2"><?= e(t('This school is the authority for access. Revoking or suspending a link blocks the next launch and ends any session opened through My School immediately. Passwords are never shared with CREDORA Connect.')) ?></p>
  <div class="table-responsive"><table class="table table-sm align-middle"><thead><tr><th><?= e(t('School account')) ?></th><th><?= e(t('Connect account')) ?></th><th><?= e(t('Linked')) ?></th><th><?= e(t('Status')) ?></th><th></th></tr></thead><tbody>
  <?php foreach ($grants as $g): ?><tr><td><?= e($g['name']) ?><div class="x-small text-muted"><?= e($g['email']) ?></div></td><td><?= e($g['pname']) ?><div class="x-small text-muted"><?= e($g['pemail']) ?></div></td><td class="small"><?= e(fdate($g['created_at'])) ?></td><td><?= badge($g['status']) ?></td>
    <td class="text-end"><form method="post" action="<?= e(url('sms/settings', ['a' => 'grant'])) ?>" class="d-inline-flex gap-1"><?= csrf_field() ?><input type="hidden" name="id" value="<?= (int)$g['id'] ?>">
      <?php if ($g['status'] === 'active'): ?><button class="btn btn-sm btn-outline-warning" name="op" value="suspend"><?= e(t('Suspend')) ?></button><button class="btn btn-sm btn-outline-danger" name="op" value="revoke" onclick="return confirm('<?= e(t('Revoke this teacher’s My School access?')) ?>')"><?= e(t('Revoke')) ?></button>
      <?php else: ?><button class="btn btn-sm btn-outline-success" name="op" value="reactivate"><?= e(t('Reactivate')) ?></button><?php endif; ?></form></td></tr>
  <?php endforeach; if (!$grants): ?><tr><td colspan="5"><?= empty_state(t('No teacher has linked their CREDORA Connect account yet.'), 'link') ?></td></tr><?php endif; ?>
  </tbody></table></div>
</div></div>
<?php endif;
sms_layout_end();
