<?php
/**
 * Public sign-up: teachers join CREDORA Connect; schools register for free (Free plan: every feature,
 * documents limited to staff lists, student lists and mark sheets). The new administrator lands on the setup checklist.
 */
$a = (string) get('a', '');

if (is_post() && $a === 'school') {
    csrf_check();
    $d = ['school' => trim((string) post('school')), 'city' => trim((string) post('city')), 'phone' => trim((string) post('phone')), 'subsystem' => (string) post('subsystem'), 'language' => post('language') === 'fr' ? 'fr' : 'en',
        'name' => trim((string) post('name')), 'email' => strtolower(trim((string) post('email')))];
    $_SESSION['_signup_old'] = $d;
    if ((string) post('website') !== '') redirect(url('site/signup')); // honeypot
    if (time() - (int) ($_SESSION['_signup_at'] ?? 0) < 600) { flash('warning', t('A school was just registered from this browser. Please wait a few minutes before registering another one.')); redirect(url('site/signup', ['a' => 'school'])); }
    $err = null;
    if (mb_strlen($d['school']) < 3) $err = t('Enter the full name of your school.');
    elseif ($d['name'] === '' || !filter_var($d['email'], FILTER_VALIDATE_EMAIL)) $err = t('Enter your name and a valid email address.');
    elseif ($d['phone'] === '') $err = t('Enter a phone number for the school.');
    elseif ($e = password_ok((string) post('password'))) $err = $e;
    elseif (post('password') !== post('password2')) $err = t('Passwords do not match.');
    elseif (!post('terms')) $err = t('Please accept the terms of use.');
    if ($err) { flash('error', $err); redirect(url('site/signup', ['a' => 'school'])); }

    // Unique school code from the initials, e.g. "Government Bilingual High School Etoug-Ebe" → GBHSEE + digits
    $base = preg_replace('/[^A-Z]/', '', strtoupper(iconv('UTF-8', 'ASCII//TRANSLIT', school_initials($d['school'])))) ?: 'SCH';
    $code = $base;
    for ($i = 0; val('SELECT 1 FROM schools WHERE code=?', [$code]); $i++) $code = substr($base, 0, 6) . random_int(10, 99) . ($i > 20 ? random_int(0, 9) : '');

    [$schoolId, $uid] = tx(function () use ($d, $code) {
        $sid = insert('schools', ['name' => mb_substr($d['school'], 0, 160), 'code' => $code, 'city' => mb_substr($d['city'], 0, 80), 'phone' => mb_substr($d['phone'], 0, 40), 'email' => $d['email'],
            'language' => $d['language'], 'subsystem' => in_array($d['subsystem'], ['anglophone', 'francophone', 'bilingual'], true) ? $d['subsystem'] : 'anglophone',
            'plan_code' => FREE_PLAN, 'status' => 'active', 'sso_enabled' => 1, 'sso_secret' => rand_token(32)]);
        $uid = insert('users', ['school_id' => $sid, 'name' => mb_substr($d['name'], 0, 160), 'email' => $d['email'], 'phone' => mb_substr($d['phone'], 0, 40), 'password_hash' => hash_password((string) post('password')), 'language' => $d['language']]);
        insert('user_roles', ['user_id' => $uid, 'role' => 'admin']);
        insert('staff_profiles', ['school_id' => $sid, 'user_id' => $uid, 'staff_no' => 'ADM-001', 'position' => 'Principal', 'department' => 'Administration']);
        insert('subscriptions', ['subject_kind' => 'school', 'subject_id' => $sid, 'plan_code' => FREE_PLAN, 'starts_at' => date('Y-m-d'), 'ends_at' => date('Y-m-d', strtotime('+10 years')), 'amount' => 0]);
        return [$sid, $uid];
    });
    require_once EDV_ROOT . '/app/modules/oidc/_lib.php';
    native_idp_sync();
    audit('school.self_registered', 'school', $schoolId, 'success', ['code' => $code], $schoolId);
    foreach (all("SELECT id FROM platform_users WHERE type='admin'") as $pa) notify('platform', (int) $pa['id'], t('New school registered (Free plan)'), $d['school'] . ' · ' . $code . ' · ' . $d['email']);
    unset($_SESSION['_signup_old']);
    $_SESSION['_signup_at'] = time();
    if (demo_active()) demo_end();
    sms_start_session($uid, false);
    flash('success', t('Welcome to CREDORA! Your school code is :c — staff use it to sign in and to connect from My School.', ['c' => $code]));
    redirect(url('sms/setup'));
}

$old = $_SESSION['_signup_old'] ?? [];
unset($_SESSION['_signup_old']);
public_layout_start(t('Sign up'), true);
echo site_page_hero('students-collab', t('Sign up'), $a === 'school' ? t('Register your school — free') : t('Join CREDORA'), $a === 'school'
    ? t('Every feature, for free. Upgrade only when you want official documents such as report cards, transcripts, receipts and ID cards.')
    : t('Teachers join CREDORA Connect. Schools get their own management system. Both are free to start.'));
?>
<section class="section">
  <div class="container-xl">
  <?php if ($a !== 'school'): ?>
    <div class="row g-4 justify-content-center">
      <div class="col-md-6 col-lg-5"><div class="glass price-card reveal" data-delay="1" data-tilt>
        <span class="icon-chip mb-3"><i class="bi bi-person-vcard"></i></span>
        <h2 class="h4"><?= e(t('I am a teacher')) ?></h2>
        <p class="text-muted"><?= e(t('Create your free CREDORA Connect account — whether or not your school uses CREDORA.')) ?></p>
        <ul class="check-list small mb-4"><li><?= e(t('Professional profile, network and resources')) ?></li><li><?= e(t('Job board and AI CV builder')) ?></li><li><?= e(t('My School: enter your school code and staff email to open your school system')) ?></li></ul>
        <a class="btn btn-gradient btn-lg w-100" href="<?= e(url('connect/auth', ['a' => 'register_form'])) ?>"><?= e(t('Join CREDORA Connect')) ?></a>
      </div></div>
      <div class="col-md-6 col-lg-5"><div class="glass price-card featured reveal" data-delay="2" data-tilt>
        <span class="price-ribbon"><?= e(t('Free')) ?></span>
        <span class="icon-chip light mb-3"><i class="bi bi-building-add"></i></span>
        <h2 class="h4"><?= e(t('I run a school')) ?></h2>
        <p class="price-sub"><?= e(t('Register your school and use the whole system for free.')) ?></p>
        <ul class="list-unstyled small mb-4"><li><i class="bi bi-check2-circle me-2"></i><?= e(t('Students, staff, timetable, attendance, marks, fees, messages')) ?></li><li><i class="bi bi-check2-circle me-2"></i><?= e(t('Print staff lists, class lists and mark sheets')) ?></li><li><i class="bi bi-check2-circle me-2"></i><?= e(t('Upgrade any time for report cards, receipts, ID cards and more')) ?></li></ul>
        <a class="btn btn-light btn-lg w-100 fw-semibold" href="<?= e(url('site/signup', ['a' => 'school'])) ?>"><?= e(t('Register my school')) ?></a>
      </div></div>
    </div>
    <p class="text-center mt-4 small"><?= e(t('Already have an account?')) ?> <a href="<?= e(url('sms/auth')) ?>"><?= e(t('School sign in')) ?></a> · <a href="<?= e(url('connect/auth')) ?>"><?= e(t('CREDORA Connect sign in')) ?></a></p>
  <?php else: ?>
    <div class="row g-4">
      <div class="col-lg-7"><div class="glass p-4 p-lg-5 reveal">
        <h2 class="h4 fw-bold mb-1"><?= e(t('Register your school')) ?></h2>
        <p class="text-muted small mb-4"><?= e(t('Takes two minutes. You will then be guided through the school setup.')) ?></p>
        <?= flash_html() ?>
        <form method="post" action="<?= e(url('site/signup', ['a' => 'school'])) ?>" class="row g-3"><?= csrf_field() ?>
          <div class="d-none" aria-hidden="true"><label>Website <input name="website" tabindex="-1" autocomplete="off"></label></div>
          <div class="col-12"><label class="form-label" for="ss"><?= e(t('School name')) ?> *</label><input class="form-control" id="ss" name="school" required maxlength="160" value="<?= e($old['school'] ?? '') ?>" placeholder="Government Bilingual High School …"></div>
          <div class="col-md-6"><label class="form-label" for="sc"><?= e(t('City')) ?></label><input class="form-control" id="sc" name="city" maxlength="80" value="<?= e($old['city'] ?? '') ?>"></div>
          <div class="col-md-6"><label class="form-label" for="sp"><?= e(t('School phone')) ?> *</label><input class="form-control" id="sp" name="phone" required maxlength="40" value="<?= e($old['phone'] ?? '') ?>" placeholder="+237 6…"></div>
          <div class="col-md-6"><label class="form-label" for="sb"><?= e(t('Sub-system')) ?></label><select class="form-select" id="sb" name="subsystem"><?= sel(['anglophone' => t('Anglophone (GCE)'), 'francophone' => t('Francophone (BEPC / Bac)'), 'bilingual' => t('Bilingual')], $old['subsystem'] ?? 'anglophone', false) ?></select></div>
          <div class="col-md-6"><label class="form-label" for="sl"><?= e(t('Main language')) ?></label><select class="form-select" id="sl" name="language"><?= sel(['en' => 'English', 'fr' => 'Français'], $old['language'] ?? 'en', false) ?></select></div>
          <div class="col-12"><hr class="my-1"><div class="small fw-semibold text-muted"><?= e(t('Administrator account (you)')) ?></div></div>
          <div class="col-md-6"><label class="form-label" for="an"><?= e(t('Full name')) ?> *</label><input class="form-control" id="an" name="name" required maxlength="160" autocomplete="name" value="<?= e($old['name'] ?? '') ?>"></div>
          <div class="col-md-6"><label class="form-label" for="ae"><?= e(t('Email')) ?> *</label><input class="form-control" id="ae" type="email" name="email" required autocomplete="email" value="<?= e($old['email'] ?? '') ?>"></div>
          <div class="col-md-6"><label class="form-label" for="ap"><?= e(t('Password')) ?> *</label><input class="form-control" id="ap" type="password" name="password" required minlength="8" autocomplete="new-password"></div>
          <div class="col-md-6"><label class="form-label" for="ap2"><?= e(t('Confirm password')) ?> *</label><input class="form-control" id="ap2" type="password" name="password2" required minlength="8" autocomplete="new-password"></div>
          <div class="col-12"><div class="form-check"><input class="form-check-input" type="checkbox" name="terms" value="1" id="tm" required><label class="form-check-label small" for="tm"><?= e(t('I accept the terms of use and the privacy policy, and I am authorised to register this school.')) ?></label></div></div>
          <div class="col-12"><button class="btn btn-gradient btn-lg"><i class="bi bi-building-add"></i> <?= e(t('Create my school — free')) ?></button></div>
        </form>
      </div></div>
      <div class="col-lg-5 d-flex flex-column gap-3">
        <?php foreach ([['check2-all', 'Everything works on Free', 'Students, staff, timetable generator, attendance, marks, fees, parent portal and messages.'], ['printer', 'Documents on Free', 'Staff lists, class lists and mark sheets. Official documents (report cards, receipts, ID cards, transcripts, certificates…) come with Essential or Complete.'], ['key', 'Your school code', 'You receive a school code. Staff sign in with it, and teachers use it in CREDORA Connect → My School.']] as $n => [$ic, $tt, $tx]): ?>
          <div class="glass contact-tile reveal from-right" data-delay="<?= $n + 1 ?>"><span class="ct-icon"><i class="bi bi-<?= $ic ?>"></i></span><div><div class="fw-semibold"><?= e(t($tt)) ?></div><div class="small text-muted"><?= e(t($tx)) ?></div></div></div>
        <?php endforeach; ?>
      </div>
    </div>
  <?php endif; ?>
  </div>
</section>
<?php public_layout_end();
