<?php
/** Public site — download the CREDORA mobile apps (Android APKs published by mobile/build.mjs; iPhone uses the web app). */
public_layout_start(t('Mobile apps'), true);
$apps = mobile_apps();
$cards = [
    'parent' => ['P', '#0B1437', 'app-parent', 'For parents', 'Follow your children’s school life: attendance, results, report cards, fees and messages from the school.', ['Attendance and results', 'Published report cards', 'Fees and Mobile Money payments', 'Messages from teachers']],
    'teacher' => ['T', '#0E2A6B', 'app-teacher', 'For teachers', 'Your school day in your pocket — and CREDORA Connect one tap away for your professional network.', ['Take attendance in seconds', 'Enter marks', 'Timetable and lesson plans', 'CREDORA Connect included']],
    'connect' => ['C', '#123B9A', 'app-connect', 'For educators', 'The professional network for teachers and schools: your verified profile, jobs, communities and resources.', ['Verified educator profile', 'Jobs and applications', 'Communities and events', 'AI-powered CV builder']],
];
$ua = (string)($_SERVER['HTTP_USER_AGENT'] ?? '');
$isPhone = (bool)preg_match('/Android|iPhone|iPad|iPod/i', $ua);
echo site_page_hero('student-writing', t('Mobile apps'), t('CREDORA in your pocket'), t('Free Android apps for parents, teachers and educators. On iPhone or a computer, keep using CREDORA on the web — nothing to install.'));
?>
<section class="section">
  <div class="container-xl">
    <div class="row g-4">
      <?php $n = 0; foreach ($cards as $key => [$letter, $color, $img, $aud, $desc, $pts]): $rel = $apps[$key] ?? null; $n++; ?>
        <div class="col-md-6 col-lg-4" id="app-<?= e($key) ?>">
          <article class="glass app-card reveal" data-delay="<?= $n ?>">
            <div class="ac-photo"><img src="assets/img/site/<?= e($img) ?>.jpg" alt="" loading="lazy"></div>
            <div class="position-relative"><span class="ac-icon"><img src="assets/img/logo-192.png" alt=""><b style="background:<?= e($color) ?>"><?= e($letter) ?></b></span></div>
            <div class="ac-body">
              <span class="eyebrow light align-self-start"><?= e(t($aud)) ?></span>
              <h2 class="h4 mt-2 mb-1">CREDORA <?= e(ucfirst($key)) ?></h2>
              <p class="text-muted small"><?= e(t($desc)) ?></p>
              <ul class="check-list small mb-4"><?php foreach ($pts as $p): ?><li><?= e(t($p)) ?></li><?php endforeach; ?></ul>
              <div class="mt-auto">
                <?php if ($rel): ?>
                  <a class="btn btn-gradient w-100" href="<?= e(app_download_url($key)) ?>" download><i class="bi bi-android2"></i> <?= e(t('Download for Android')) ?></a>
                  <div class="ac-meta text-center mt-2"><?= e(t('Version :v', ['v' => $rel['version']])) ?> · <?= e(format_mb((int)$rel['size'])) ?> · Android 7+</div>
                  <?php if (!$isPhone): ?>
                    <div class="text-center mt-3 d-none d-lg-block"><div class="app-qr" data-qr="<?= e(app_download_url($key, true)) ?>" aria-label="<?= e(t('QR code to download on your phone')) ?>"></div><div class="ac-meta mt-1"><?= e(t('Scan with your Android phone')) ?></div></div>
                  <?php endif; ?>
                <?php else: ?>
                  <button class="btn btn-glass w-100" disabled><?= e(t('Coming soon')) ?></button>
                <?php endif; ?>
              </div>
            </div>
          </article>
        </div>
      <?php endforeach; ?>
    </div>
  </div>
</section>

<section class="section pt-0">
  <div class="container-xl">
    <div class="row g-4">
      <div class="col-lg-6" id="android">
        <div class="glass value-card h-100 reveal from-left">
          <span class="icon-chip mb-3"><i class="bi bi-android2"></i></span>
          <h2 class="h4"><?= e(t('Install on Android')) ?></h2>
          <ol class="store-steps mt-3 small">
            <li><?= e(t('Tap “Download for Android” on the app you need.')) ?></li>
            <li><?= e(t('Open the downloaded file. If asked, allow your browser to install apps (“Install unknown apps”).')) ?></li>
            <li><?= e(t('Tap Install, then open the app and sign in with your usual CREDORA account.')) ?></li>
          </ol>
          <p class="small text-muted mb-0"><i class="bi bi-arrow-repeat"></i> <?= e(t('Updates: the app tells you when a new version is ready — tap Update and install it over the old one. Your account and data stay as they are.')) ?></p>
        </div>
      </div>
      <div class="col-lg-6" id="iphone">
        <div class="glass value-card h-100 reveal from-right">
          <span class="icon-chip mb-3"><i class="bi bi-apple"></i></span>
          <h2 class="h4"><?= e(t('On iPhone or iPad')) ?></h2>
          <p class="small text-muted"><?= e(t('Use CREDORA on the web — it works like an app and is always up to date.')) ?></p>
          <ol class="store-steps mt-3 small">
            <li><?= e(t('Open CREDORA in Safari.')) ?></li>
            <li><?= e(t('Tap the Share button, then “Add to Home Screen”.')) ?></li>
            <li><?= e(t('Open CREDORA from your Home Screen and sign in.')) ?></li>
          </ol>
          <div class="d-flex flex-wrap gap-2">
            <a class="btn btn-sm btn-gradient" href="<?= e(url('sms/auth')) ?>"><i class="bi bi-building"></i> <?= e(t('School sign in')) ?></a>
            <a class="btn btn-sm btn-glass" href="<?= e(url('connect/auth')) ?>"><i class="bi bi-person-vcard"></i> <?= e(t('CREDORA Connect')) ?></a>
          </div>
        </div>
      </div>
    </div>
  </div>
</section>

<section class="section section-dark">
  <div class="container-xl">
    <div class="row g-5 align-items-center">
      <div class="col-lg-5 reveal zoom">
        <div class="phone-mock"><img src="assets/img/site/app-teacher.jpg" alt="" loading="lazy"><div class="pm-card"><small><?= e(t('School management')) ?></small><b><?= e(t('Complete School Management')) ?></b></div></div>
      </div>
      <div class="col-lg-7">
        <span class="eyebrow reveal"><?= e(t('Same account, every device')) ?></span>
        <h2 class="section-title mt-3 reveal" data-delay="1"><?= e(t('Start on the app, finish on the computer')) ?></h2>
        <p class="section-lead opacity-75 reveal" data-delay="2"><?= e(t('The apps and the website share the same accounts and data. Teachers who work in a school use the Teacher app for both their school and CREDORA Connect.')) ?></p>
        <div class="row g-3 mt-2">
          <?php foreach ([['shield-check', 'Secure sign-in'], ['translate', 'English · Français'], ['wifi', 'Light on data'], ['arrow-repeat', 'Automatic update alerts']] as $i => [$ic, $l]): ?>
            <div class="col-6 reveal" data-delay="<?= $i + 1 ?>"><div class="d-flex align-items-center gap-2"><span class="icon-chip light"><i class="bi bi-<?= $ic ?>"></i></span><span class="fw-semibold small"><?= e(t($l)) ?></span></div></div>
          <?php endforeach; ?>
        </div>
      </div>
    </div>
  </div>
</section>
<script src="<?= e(asset('vendor/qrcode/qrcode.js')) ?>"></script>
<script>document.addEventListener('DOMContentLoaded', function () { if (!window.qrcode) return; document.querySelectorAll('[data-qr]').forEach(function (el) { var q = qrcode(0, 'M'); q.addData(el.getAttribute('data-qr')); q.make(); el.innerHTML = q.createSvgTag(3, 0); }); });</script>
<?php public_layout_end();
