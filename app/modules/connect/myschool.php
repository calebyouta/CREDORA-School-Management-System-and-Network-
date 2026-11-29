<?php
/**
 * My School (SRS 9): one button into every school where a Connect member is on the staff list.
 * Connecting = school code + staff e-mail; the school's staff list is checked, and the e-mail is proved
 * (verified Connect e-mail, or a one-time 6-digit code sent to the staff address).
 * Opening = short-lived, single-use signed launch token; the school creates its own session with that person's school roles.
 */
require_once EDV_ROOT . '/app/modules/oidc/_lib.php';
$me = require_pu();
$uid = (int)$me['id'];
$a = action();
if ($me['type'] !== 'teacher') { connect_layout_start(t('My School')); echo empty_state(t('My School is available to teacher and staff accounts.'), 'building'); connect_layout_end(); exit; }
native_idp_sync();

/** Post a signed launch token to the school, which opens the school system. */
function ms_open(array $idp, array $link, int $uid): never
{
    $jti = rand_token(16);
    $exp = time() + (int)config('security.launch_token_ttl', 60);
    $token = jwt_encode(['iss' => CONNECT_CLIENT_ID, 'aud' => $idp['issuer'], 'sub' => $link['school_subject'], 'pu' => $uid, 'scope' => 'school.staff', 'jti' => $jti, 'iat' => time(), 'exp' => $exp], $idp['client_secret']);
    insert('federated_session_metadata', ['link_id' => $link['id'], 'jti' => $jti, 'issued_at' => date('Y-m-d H:i:s'), 'expires_at' => date('Y-m-d H:i:s', $exp)]);
    update('teacher_school_links', ['last_launch_at' => date('Y-m-d H:i:s')], 'id=?', [$link['id']]);
    audit('myschool.launch', 'teacher_school_link', $link['id']);
    // Auto-submitting form keeps the token out of URLs, logs and referrers
    public_layout_start(t('Opening school…'));
    echo '<form id="lf" method="post" action="' . e($idp['launch_url']) . '"><input type="hidden" name="token" value="' . e($token) . '"><div class="text-center py-5"><div class="spinner-border text-primary"></div><p class="mt-3">' . e(t('Opening :s…', ['s' => $idp['name']])) . '</p><noscript><button class="btn btn-primary">' . e(t('Continue')) . '</button></noscript></div></form><script>document.getElementById("lf").submit()</script>';
    public_layout_end();
    exit;
}

/** Create (or refresh) the school-side grant and the Connect link, then open the school. */
function ms_link_and_open(array $idp, array $staff, int $uid): never
{
    $g = one('SELECT * FROM sso_grants WHERE school_id=? AND platform_user_id=?', [$idp['school_id'], $uid]);
    if ($g && $g['status'] === 'revoked') { flash('error', t('Your access to this school was revoked by the school. Ask the administrator to restore it.')); redirect(url('connect/myschool')); }
    if ($g) update('sso_grants', ['user_id' => $staff['id'], 'status' => $g['status'] === 'suspended' ? 'suspended' : 'active'], 'id=?', [$g['id']]);
    else insert('sso_grants', ['school_id' => $idp['school_id'], 'user_id' => $staff['id'], 'platform_user_id' => $uid]);
    $role = array_values(array_intersect(sms_roles_for((int)$staff['id']), STAFF_SSO_ROLES))[0] ?? 'teacher';
    $link = one('SELECT * FROM teacher_school_links WHERE platform_user_id=? AND idp_id=?', [$uid, $idp['id']]);
    $row = ['school_subject' => 'u' . $staff['id'], 'school_role' => $role, 'status' => $g && $g['status'] === 'suspended' ? 'suspended' : 'active', 'status_changed_at' => date('Y-m-d H:i:s')];
    if ($link) update('teacher_school_links', $row, 'id=?', [$link['id']]);
    else insert('teacher_school_links', $row + ['platform_user_id' => $uid, 'idp_id' => $idp['id']]);
    $link = one('SELECT * FROM teacher_school_links WHERE platform_user_id=? AND idp_id=?', [$uid, $idp['id']]);
    insert('integration_events', ['link_id' => $link['id'], 'idp_id' => $idp['id'], 'platform_user_id' => $uid, 'event' => 'link', 'detail' => 'school code + staff e-mail']);
    audit('myschool.linked', 'teacher_school_link', $link['id'], 'success', ['school' => $idp['school_id'], 'role' => $role]);
    unset($_SESSION['ms_verify']);
    if ($link['status'] !== 'active') { flash('warning', t('Linked, but your access is currently suspended by the school.')); redirect(url('connect/myschool')); }
    ms_open($idp, $link, $uid);
}

if (is_post()) {
    csrf_check();

    if ($a === 'find') {
        $code = strtoupper(trim((string)post('code')));
        $email = strtolower(trim((string)post('email')));
        $idp = $code !== '' ? idp_for_school_code($code) : null;
        if (!$idp || $idp['_school']['status'] === 'suspended') { flash('error', t('No school found with this code. Check the code with your school administrator.')); redirect(url('connect/myschool')); }
        if ($idp['status'] !== 'active') { flash('error', t(':s has not enabled My School. Ask the administrator to turn it on in Settings.', ['s' => $idp['name']])); redirect(url('connect/myschool')); }
        $staff = one("SELECT u.* FROM users u WHERE u.school_id=? AND LOWER(u.email)=? AND u.status='active' AND EXISTS (SELECT 1 FROM user_roles r WHERE r.user_id=u.id AND r.role IN ('teacher','admin','finance','owner'))", [$idp['school_id'], $email]);
        audit('myschool.lookup', 'school', $idp['school_id'], $staff ? 'success' : 'denied');
        if (!$staff) { flash('error', t('This e-mail is not on the staff list of :s. Ask the school administrator to add you as staff with this e-mail.', ['s' => $idp['name']])); redirect(url('connect/myschool')); }
        // Same verified e-mail as the Connect account: ownership already proven
        if ($me['email_verified'] && strtolower($me['email']) === $email) ms_link_and_open($idp, $staff, $uid);
        // Otherwise prove ownership of the staff e-mail with a one-time code
        $otp = (string) random_int(100000, 999999);
        $_SESSION['ms_verify'] = ['idp' => (int)$idp['id'], 'user' => (int)$staff['id'], 'hash' => password_hash($otp, PASSWORD_DEFAULT), 'exp' => time() + 600, 'tries' => 0, 'email' => $email, 'school' => $idp['name']];
        send_email($email, t('Your CREDORA My School code'), t("Your code to connect your CREDORA Connect account to :s is: :c\nIt expires in 10 minutes. If you did not ask for it, ignore this e-mail.", ['s' => $idp['name'], 'c' => $otp]));
        $msg = t('We sent a 6-digit code to :e. Enter it below.', ['e' => preg_replace('/(?<=.).(?=[^@]*@)/u', '•', $email)]);
        if (config('mail.driver', 'log') === 'log') $msg .= ' ' . t('(Test mode — e-mails are not sent; your code is :c.)', ['c' => $otp]);
        flash('info', $msg);
        redirect(url('connect/myschool'));
    }

    if ($a === 'verify') {
        $v = $_SESSION['ms_verify'] ?? null;
        if (!$v || $v['exp'] < time()) { unset($_SESSION['ms_verify']); flash('error', t('The code expired. Start again.')); redirect(url('connect/myschool')); }
        if (++$_SESSION['ms_verify']['tries'] > 5) { unset($_SESSION['ms_verify']); audit('myschool.code_locked', 'user', $v['user'], 'denied'); flash('error', t('Too many wrong codes. Start again.')); redirect(url('connect/myschool')); }
        if (!password_verify(preg_replace('/\D/', '', (string)post('otp')), $v['hash'])) { flash('error', t('Wrong code. Check the e-mail and try again.')); redirect(url('connect/myschool')); }
        $idp = one('SELECT * FROM school_identity_providers WHERE id=?', [$v['idp']]);
        $staff = one("SELECT * FROM users WHERE id=? AND status='active'", [$v['user']]);
        if (!$idp || !$staff) abort(404);
        ms_link_and_open($idp, $staff, $uid);
    }

    if ($a === 'cancel') { unset($_SESSION['ms_verify']); redirect(url('connect/myschool')); }

    $idp = one("SELECT * FROM school_identity_providers WHERE id=? AND status='active'", [int_in('idp')]);
    if (!$idp) { flash('error', t('This school is not available for My School right now.')); redirect(url('connect/myschool')); }
    $link = one('SELECT * FROM teacher_school_links WHERE platform_user_id=? AND idp_id=?', [$uid, $idp['id']]);
    if (!$link) abort(404);
    if ($a === 'open') {
        if ($link['status'] !== 'active') { flash('error', t('This link is :s. Contact the school.', ['s' => t($link['status'])])); redirect(url('connect/myschool')); }
        ms_open($idp, $link, $uid);
    }
    if ($a === 'unlink') {
        update('teacher_school_links', ['status' => 'unlinked', 'status_changed_at' => date('Y-m-d H:i:s')], 'id=?', [$link['id']]);
        if ($idp['school_id']) q("UPDATE sso_grants SET status='revoked', revoked_at=NOW() WHERE school_id=? AND platform_user_id=?", [$idp['school_id'], $uid]);
        insert('integration_events', ['link_id' => $link['id'], 'idp_id' => $idp['id'], 'platform_user_id' => $uid, 'event' => 'unlink', 'detail' => 'by teacher']);
        audit('myschool.unlink', 'teacher_school_link', $link['id']);
        flash('success', t('Unlinked. Your professional profile is unaffected.'));
        redirect(url('connect/myschool'));
    }
}

// Live status: the school's own grant is authoritative
$links = all('SELECT l.*, i.name, i.city, i.school_id, i.status idp_status, (SELECT g.status FROM sso_grants g WHERE g.school_id=i.school_id AND g.platform_user_id=l.platform_user_id) grant_status FROM teacher_school_links l JOIN school_identity_providers i ON i.id=l.idp_id WHERE l.platform_user_id=? AND l.status<>"unlinked" ORDER BY i.name', [$uid]);
foreach ($links as &$l) {
    if ($l['school_id'] && $l['grant_status'] && $l['grant_status'] !== $l['status']) { update('teacher_school_links', ['status' => $l['grant_status'], 'status_changed_at' => date('Y-m-d H:i:s')], 'id=?', [$l['id']]); $l['status'] = $l['grant_status']; }
}
unset($l);
$pending = $_SESSION['ms_verify'] ?? null;
if ($pending && $pending['exp'] < time()) { unset($_SESSION['ms_verify']); $pending = null; }
$roleNames = ['teacher' => t('Teacher'), 'admin' => t('Administrator'), 'finance' => t('Finance officer'), 'owner' => t('Owner')];
connect_layout_start(t('My School'));
?>
<div class="row g-3">
  <div class="col-lg-7">
    <div class="card shadow-sm h-100"><div class="card-body">
      <h2 class="h5"><i class="bi bi-building-check text-primary"></i> <?= e(t('My schools')) ?></h2>
      <p class="small text-muted"><?= e(t('Open any school where you are on the staff list — with that school’s own permissions.')) ?></p>
      <?php foreach ($links as $l): ?>
        <div class="d-flex flex-wrap align-items-center gap-2 border rounded-4 p-3 mb-2"><div class="me-auto"><strong><?= e($l['name']) ?></strong> <?= badge($l['status']) ?><div class="small text-muted"><?= e($roleNames[$l['school_role']] ?? t('Staff')) ?><?= $l['city'] ? ' · ' . e($l['city']) : '' ?><?= $l['last_launch_at'] ? ' · ' . e(t('last opened')) . ' ' . e(ago($l['last_launch_at'])) : '' ?></div></div>
          <?php if ($l['status'] === 'active' && $l['idp_status'] === 'active'): ?><?= post_button(url('connect/myschool', ['a' => 'open']), '<i class="bi bi-box-arrow-up-right"></i> ' . e(t('Open')), 'btn-primary', '', ['idp' => $l['idp_id']]) ?><?php else: ?><span class="small text-danger"><?= e(t('Access :s by the school', ['s' => t($l['status'])])) ?></span><?php endif; ?>
          <?= post_button(url('connect/myschool', ['a' => 'unlink']), e(t('Unlink')), 'btn-sm btn-light', t('Unlink this school?'), ['idp' => $l['idp_id']]) ?></div>
      <?php endforeach; if (!$links) echo empty_state(t('No school connected yet. Use the form to connect your school.'), 'link-45deg'); ?>
    </div></div>
  </div>
  <div class="col-lg-5">
    <div class="card shadow-sm"><div class="card-body">
      <?php if ($pending): ?>
        <h2 class="h6"><i class="bi bi-shield-lock text-primary"></i> <?= e(t('Check your e-mail')) ?></h2>
        <p class="small text-muted"><?= e(t('Enter the 6-digit code sent to your staff e-mail at :s.', ['s' => $pending['school']])) ?></p>
        <form method="post" action="<?= e(url('connect/myschool', ['a' => 'verify'])) ?>" class="d-flex gap-2 mb-2"><?= csrf_field() ?><input class="form-control text-center fw-bold" name="otp" inputmode="numeric" maxlength="7" required autocomplete="one-time-code" placeholder="••••••" style="letter-spacing:.4em"><button class="btn btn-primary"><?= e(t('Verify')) ?></button></form>
        <form method="post" action="<?= e(url('connect/myschool', ['a' => 'cancel'])) ?>"><?= csrf_field() ?><button class="btn btn-link btn-sm p-0"><?= e(t('Use another school or e-mail')) ?></button></form>
      <?php else: ?>
        <h2 class="h6"><i class="bi bi-plus-circle text-primary"></i> <?= e(t('Connect to my school')) ?></h2>
        <p class="small text-muted"><?= e(t('Enter your school’s code and the e-mail the school has on its staff list. We check the list and sign you in.')) ?></p>
        <form method="post" action="<?= e(url('connect/myschool', ['a' => 'find'])) ?>"><?= csrf_field() ?>
          <label class="form-label small" for="ms-code"><?= e(t('School code')) ?></label><input class="form-control mb-2 text-uppercase" id="ms-code" name="code" required maxlength="20" placeholder="DEMO" autocomplete="off">
          <label class="form-label small" for="ms-email"><?= e(t('Your staff e-mail at this school')) ?></label><input class="form-control mb-3" id="ms-email" type="email" name="email" required value="<?= e($me['email']) ?>">
          <button class="btn btn-primary w-100"><i class="bi bi-box-arrow-in-right"></i> <?= e(t('Sign in to my school')) ?></button>
        </form>
      <?php endif; ?>
      <div class="alert alert-light border small mt-3 mb-0"><i class="bi bi-info-circle"></i> <?= e(t('Not on the staff list yet? Your school administrator adds you under Staff with your e-mail. Your school does not use CREDORA? It can register for free.')) ?> <a href="<?= e(url('site/signup', ['a' => 'school'])) ?>"><?= e(t('Register a school')) ?></a></div>
    </div></div>
  </div>
</div>
<?php connect_layout_end();
