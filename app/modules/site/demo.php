<?php
/** Public site — "Try the demo": pick a role and explore the sandbox school; exit to decide. */
$a = (string) get('a', '');
if (!demo_enabled()) abort(404);

// Background pool refill (called by demo_refill_async; signed hourly key)
if ($a === 'refill') {
    if (!hash_equals(demo_refill_key(), (string) get('k'))) abort(404);
    ignore_user_abort(true);
    @set_time_limit(300);
    session_write_close();
    demo_ensure();
    exit('ok');
}

if (is_post()) {
    csrf_check();
    if ($a === 'exit') {
        audit('demo.exit', 'user', $_SESSION['sms_uid'] ?? null);
        if ($sbx = demo_school_id()) q('UPDATE demo_sandboxes SET last_seen=NOW() - INTERVAL 1 DAY WHERE school_id=?', [$sbx]); // released: removed at the next refill
        demo_end();
        demo_refill_async();
        redirect(url('site/demo', ['done' => 1]));
    }
    if ($a === 'start' || $a === 'switch') {
        if (sms_user() && !demo_active()) { flash('warning', t('You are signed in to your school. Sign out first to try the demo.')); redirect(url('site/demo')); }
        demo_start((string) post('role', 'admin'));
        redirect(url(demo_roles()[role()][1] ?? 'sms/dashboard'));
    }
}

$done = (bool) get('done');
public_layout_start(t('Try the demo'), true);
echo site_page_hero($done ? 'graduation' : 'classroom-students', t('Live demo'), $done ? t('Thanks for exploring CREDORA') : t('Try CREDORA in a real school — no sign-up'), $done
    ? t('Liked what you saw? Choose a plan, or talk to us and we will set up your own school with your data.')
    : t('Step into CREDORA Sandbox College: 50 students, a generated timetable, marks, report cards, fees and messages. Pick a role and click around — you cannot break anything.'));

if ($done): ?>
<section class="section">
  <div class="container-xl">
    <div class="row g-4">
      <?php foreach ([
          ['tags', 'See pricing', 'One flat fee per school from 20 000 FCFA a month. Setup, import and training included.', url('site/pricing'), 'btn-gradient'],
          ['calendar-check', 'Book a guided demo', 'We walk your team through CREDORA with your own classes and fees.', url('site/contact', ['topic' => 'demo']), 'btn-glass'],
          ['arrow-repeat', 'Keep exploring', 'Go back into the sandbox and try another role.', url('site/demo'), 'btn-glass'],
      ] as $n => [$ic, $tt, $d, $href, $cls]): ?>
        <div class="col-md-4"><div class="glass value-card text-center reveal" data-delay="<?= $n + 1 ?>"><span class="icon-chip mx-auto mb-3"><i class="bi bi-<?= $ic ?>"></i></span><h2 class="h5"><?= e(t($tt)) ?></h2><p class="text-muted small"><?= e(t($d)) ?></p><a class="btn <?= $cls ?>" href="<?= e($href) ?>"><?= e(t($tt)) ?></a></div></div>
      <?php endforeach; ?>
    </div>
  </div>
</section>
<?php else: ?>
<section class="section">
  <div class="container-xl">
    <?= flash_html() ?>
    <div class="text-center mb-5">
      <span class="eyebrow light reveal"><?= e(t('Choose who you want to be')) ?></span>
      <h2 class="section-title mt-3 reveal" data-delay="1"><?= e(t('One school, five points of view')) ?></h2>
      <p class="section-lead mx-auto reveal" data-delay="2"><?= e(t('You can switch role at any time from the demo bar at the bottom of the screen.')) ?></p>
    </div>
    <div class="row g-4">
      <?php foreach ([
          ['admin', 'building-gear', 'Administrator', 'Principal / Vice-principal', ['Admissions and student records', 'Generate the timetable', 'Approve marks and publish report cards', 'Print ID cards, transcripts and class lists'], 'classroom-teacher'],
          ['teacher', 'person-video3', 'Teacher', 'Mr. Tabi — Mathematics', ['Take attendance in seconds', 'Enter sequence marks', 'Plan lessons and set assignments', 'Message parents'], 'math-board'],
          ['finance', 'calculator', 'Finance officer', 'Bursar', ['Invoices and fee structures', 'Record cash and Mobile Money payments', 'Print bilingual receipts', 'Payroll and expenses'], 'writing-desk'],
          ['parent', 'house-heart', 'Parent', 'Mrs. Fru — two children', ['Follow attendance and results', 'Open published report cards', 'Pay fees by Mobile Money (simulated)', 'Justify an absence'], 'student-backpack'],
          ['owner', 'graph-up-arrow', 'Owner', 'Proprietor', ['Enrolment and finance dashboards', 'Budgets and expenses', 'Academic performance analytics', 'Staff overview'], 'analytics'],
      ] as $n => [$role, $ic, $tt, $who, $pts, $pic]): ?>
        <div class="col-md-6 col-lg-4"><article class="glass product-card reveal" data-delay="<?= $n % 3 + 1 ?>" data-tilt>
          <div class="pc-img"><img src="assets/img/site/<?= e($pic) ?>.jpg" alt="" loading="lazy"><span class="pc-icon"><i class="bi bi-<?= $ic ?>"></i></span></div>
          <div class="pc-body">
            <h3 class="h5 mb-0"><?= e(t($tt)) ?></h3><div class="small text-muted mb-2"><?= e(t($who)) ?></div>
            <ul class="check-list small mb-3"><?php foreach ($pts as $p): ?><li><?= e(t($p)) ?></li><?php endforeach; ?></ul>
            <form method="post" action="<?= e(url('site/demo', ['a' => 'start'])) ?>"><?= csrf_field() ?><input type="hidden" name="role" value="<?= e($role) ?>"><button class="btn btn-gradient w-100"><i class="bi bi-box-arrow-in-right"></i> <?= e(t('Enter as :r', ['r' => t($tt)])) ?></button></form>
          </div>
        </article></div>
      <?php endforeach; ?>
      <div class="col-md-6 col-lg-4"><div class="glass value-card h-100 reveal" data-delay="3">
        <span class="icon-chip mb-3"><i class="bi bi-shield-check"></i></span>
        <h3 class="h5"><?= e(t('Good to know')) ?></h3>
        <ul class="check-list small mb-0">
          <li><?= e(t('No account needed — you go straight in.')) ?></li>
          <li><?= e(t('You get your own private sandbox — nobody else sees your changes.')) ?></li>
          <li><?= e(t('No real e-mails, SMS or payments are sent.')) ?></li>
          <li><?= e(t('Uploads and password changes are switched off.')) ?></li>
          <li><?= e(t('Your real school data is never involved.')) ?></li>
        </ul>
      </div></div>
    </div>
  </div>
</section>
<?php endif;
public_layout_end();
