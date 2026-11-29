<?php
/** Public landing page — five products, one ecosystem. */
public_layout_start(t('Smarter Schools. Better Management'), true);
require __DIR__ . '/site/_pricing.php';
$pricing = site_pricing();
$openJobs = (int) val("SELECT COUNT(*) FROM jobs WHERE status='published'");
$img = fn(string $f) => 'assets/img/site/' . $f . '.jpg';
?>
<section class="hero-full">
  <div class="hero-photo" role="img" aria-label="<?= e(t('A school campus')) ?>"></div>
  <div class="container-xl">
    <div class="row align-items-center g-5">
      <div class="col-lg-7">
        <span class="eyebrow anim-up"><span class="dot"></span><?= e(t('For secondary schools · Bilingual · Mobile Money')) ?></span>
        <h1 class="mt-4 anim-up" style="--d:1"><?= e(t('Run your school.')) ?><br><?= e(t('Grow your career.')) ?><br><span class="text-gradient"><?= e(t('One connected platform.')) ?></span></h1>
        <p class="hero-lead mt-4 anim-up" style="--d:2"><?= e(t('Admissions, timetables, attendance, results, fees and parent communication — plus a portable professional network, job marketplace and AI CV builder for teachers.')) ?></p>
        <div class="d-flex flex-wrap gap-3 mt-4 anim-up" style="--d:3">
          <a href="<?= e(url('site/demo')) ?>" class="btn btn-gradient btn-lg"><i class="bi bi-play-circle"></i> <?= e(t('Try the live demo')) ?></a>
          <a href="<?= e(url('site/contact', ['topic' => 'demo'])) ?>" class="btn btn-glass-light btn-lg"><i class="bi bi-calendar-check"></i> <?= e(t('Book a guided demo')) ?></a>
          <a href="<?= e(url('connect/auth', ['a' => 'register_form'])) ?>" class="btn btn-glass-light btn-lg"><i class="bi bi-person-vcard"></i> <?= e(t('Join as a teacher')) ?></a>
        </div>
        <div class="hero-trust mt-5 anim-up" style="--d:4">
          <span><i class="bi bi-check-circle-fill"></i> <?= e(t('Free for every teacher')) ?></span>
          <span><i class="bi bi-wifi-off"></i> <?= e(t('Works offline')) ?></span>
          <span><i class="bi bi-shield-check"></i> <?= e(t('Role-based security')) ?></span>
        </div>
      </div>
      <div class="col-lg-5 d-none d-lg-block">
        <div class="hero-stack" aria-hidden="true">
          <div class="float-card glass-dark fc-1">
            <div class="d-flex align-items-center gap-3 mb-3"><span class="fc-icon"><i class="bi bi-check2-square"></i></span><div><div class="small opacity-75"><?= e(t('Attendance today')) ?></div><div class="fw-bold fs-5">94%</div></div></div>
            <div class="bar mb-2"><span style="width:94%"></span></div>
            <div class="d-flex justify-content-between x-small opacity-75"><span>Form 3A</span><span>38 / 40</span></div>
          </div>
          <div class="float-card glass-dark fc-2">
            <div class="small opacity-75 mb-2"><i class="bi bi-calendar3-week"></i> <?= e(t('Timetable generated')) ?></div>
            <div class="mini-tt"><span class="a"></span><span class="b"></span><span></span><span class="c"></span><span class="a"></span><span class="b"></span><span class="c"></span><span class="a"></span><span></span><span class="b"></span><span class="c"></span><span></span><span class="a"></span><span class="b"></span><span class="a"></span></div>
            <div class="x-small mt-2 opacity-75"><?= e(t('160 lessons · 0 clashes · 0.34 s')) ?></div>
          </div>
          <div class="float-card glass-dark fc-3">
            <div class="d-flex align-items-center gap-3"><span class="fc-icon"><i class="bi bi-phone"></i></span><div><div class="small opacity-75"><?= e(t('Fee payment received')) ?></div><div class="fw-bold">75 000 XAF</div><div class="x-small opacity-75">MTN MoMo · <?= e(t('receipt sent to parent')) ?></div></div></div>
          </div>
        </div>
      </div>
    </div>
  </div>
  <a href="#products" class="scroll-cue" aria-label="<?= e(t('Scroll down')) ?>"></a>
</section>

<div class="container-xl stats-strip">
  <div class="glass p-4 reveal zoom">
    <div class="row row-cols-2 row-cols-md-4 text-center g-3">
      <div class="col"><div class="stat-big text-gradient"><span data-count="5">5</span></div><div class="small text-muted mt-1"><?= e(t('products, one login')) ?></div></div>
      <div class="col"><div class="stat-big text-gradient"><span data-count="5">5</span></div><div class="small text-muted mt-1"><?= e(t('school roles with their own dashboard')) ?></div></div>
      <div class="col"><div class="stat-big text-gradient"><span data-count="160">160</span></div><div class="small text-muted mt-1"><?= e(t('lessons timetabled in under a second')) ?></div></div>
      <div class="col"><div class="stat-big text-gradient">EN · FR</div><div class="small text-muted mt-1"><?= e(t('fully bilingual interface')) ?></div></div>
    </div>
  </div>
</div>

<section class="section-sm">
  <div class="marquee">
    <div class="marquee-track">
      <?php $caps = [['person-plus', 'Online admissions'], ['calendar3-week', 'Automatic timetables'], ['check2-square', 'Attendance'], ['award', 'Report cards'], ['cash-coin', 'Fees & receipts'], ['phone', 'Mobile Money'], ['megaphone', 'Parent SMS & email'], ['wallet2', 'Payroll'], ['people', 'Teacher network'], ['briefcase', 'Job board'], ['stars', 'AI CV builder'], ['translate', 'English & French']];
      for ($k = 0; $k < 2; $k++) foreach ($caps as [$i, $l]): ?>
        <span class="pill glass"<?= $k ? ' aria-hidden="true"' : '' ?>><i class="bi bi-<?= $i ?>"></i><?= e(t($l)) ?></span>
      <?php endforeach; ?>
    </div>
  </div>
</section>

<section class="section pt-4" id="products">
  <div class="container-xl">
    <div class="text-center mb-5">
      <span class="eyebrow light reveal"><?= e(t('The ecosystem')) ?></span>
      <h2 class="section-title mt-3 reveal" data-delay="1"><?= e(t('Five products.')) ?> <span class="text-gradient"><?= e(t('One connected platform.')) ?></span></h2>
      <p class="section-lead mx-auto reveal" data-delay="2"><?= e(t('Everything a school runs on, and everything a teacher needs to grow — sharing one secure identity.')) ?></p>
    </div>
    <div class="row g-4">
      <?php foreach ([
          ['classroom-teacher', 'building', 'School Management', 'Admissions, academics, timetable, attendance, exams, results, finance and payroll for 5 roles.', 'sms/auth'],
          ['students-collab', 'people', 'CREDORA Connect', 'A professional network for teachers: profiles, posts, communities, resources and events.', 'connect/auth'],
          ['team-highfive', 'briefcase', 'CREDORA Careers', 'Verified school vacancies, one-click applications and a recruitment pipeline for schools.', 'careers/jobs'],
          ['students-coding', 'stars', 'CREDORA AI', 'Honest CV writing, lesson plan drafts and school insights — always reviewed by a human.', 'site/features'],
          ['laptop-pointing', 'box-arrow-in-right', 'My School', 'Single sign-on: one button takes a teacher into every school they work for.', 'site/solutions'],
          ['student-online', 'phone', 'Mobile-first PWA', 'Installs like an app, works on low-end Android phones and keeps drafts when offline.', 'site/features'],
      ] as $n => [$pic, $ic, $tt, $d, $r]): ?>
        <div class="col-md-6 col-lg-4">
          <a href="<?= e(url($r)) ?>" class="text-reset text-decoration-none d-block h-100 reveal" data-delay="<?= $n % 3 + 1 ?>">
            <article class="glass product-card" data-tilt>
              <div class="pc-img"><img src="<?= $img($pic) ?>" alt="" loading="lazy"><span class="pc-icon"><i class="bi bi-<?= $ic ?>"></i></span></div>
              <div class="pc-body"><h3 class="h5 mb-2"><?= e(t($tt)) ?></h3><p class="text-muted small mb-0"><?= e(t($d)) ?></p></div>
            </article>
          </a>
        </div>
      <?php endforeach; ?>
    </div>
  </div>
</section>

<section class="section pt-0">
  <div class="container-xl">
    <div class="row align-items-center g-5">
      <div class="col-lg-6 reveal from-left">
        <div class="photo-wrap">
          <div class="photo-frame"><img src="<?= $img('teens-group') ?>" alt="<?= e(t('Secondary students working together')) ?>" loading="lazy"></div>
          <div class="glass glass-badge gb-bl"><div class="d-flex align-items-center gap-2"><i class="bi bi-award fs-4 text-primary"></i><div><div class="fw-bold"><?= e(t('Report cards')) ?></div><div class="x-small text-muted"><?= e(t('ranks, averages & remarks — automatic')) ?></div></div></div></div>
          <div class="glass glass-badge gb-tr"><div class="d-flex align-items-center gap-2"><i class="bi bi-bell fs-4 text-teal"></i><div><div class="fw-bold"><?= e(t('Parent alert sent')) ?></div><div class="x-small text-muted">SMS · email</div></div></div></div>
        </div>
      </div>
      <div class="col-lg-6">
        <span class="eyebrow light reveal"><?= e(t('For schools')) ?></span>
        <h2 class="section-title mt-3 reveal" data-delay="1"><?= e(t('Every office of your school, in one calm place')) ?></h2>
        <p class="section-lead reveal" data-delay="2"><?= e(t('Administrators, owners, finance officers, teachers and parents each get a dashboard designed for their job — nothing more, nothing less.')) ?></p>
        <ul class="check-list mt-3 reveal" data-delay="3">
          <li><?= e(t('Clash-free timetables generated by a constraint solver')) ?></li>
          <li><?= e(t('Marks entry with offline drafts, automatic averages and ranks')) ?></li>
          <li><?= e(t('Invoices, receipts and Mobile Money payments in XAF')) ?></li>
          <li><?= e(t('Audit log of every sensitive action')) ?></li>
        </ul>
        <a href="<?= e(url('site/features')) ?>" class="btn btn-gradient mt-3 reveal" data-delay="4"><?= e(t('Explore all features')) ?> <i class="bi bi-arrow-right"></i></a>
      </div>
    </div>
  </div>
</section>

<section class="section pt-0">
  <div class="container-xl">
    <div class="row align-items-center g-5 flex-lg-row-reverse">
      <div class="col-lg-6 reveal from-right">
        <div class="photo-wrap">
          <div class="photo-frame"><img src="<?= $img('classroom-students') ?>" alt="<?= e(t('A teacher walking between students in class')) ?>" loading="lazy"></div>
          <div class="glass glass-badge gb-bl"><div class="d-flex align-items-center gap-2"><i class="bi bi-patch-check-fill fs-4 text-teal"></i><div><div class="fw-bold"><?= e(t('Verified educator')) ?></div><div class="x-small text-muted"><?= e(t('portable profile')) ?></div></div></div></div>
          <div class="glass glass-badge gb-tr"><div class="d-flex align-items-center gap-2"><i class="bi bi-briefcase fs-4 text-primary"></i><div><div class="fw-bold"><?= $openJobs ?> <?= e(t('open positions')) ?></div><div class="x-small text-muted"><?= e(t('on CREDORA Careers now')) ?></div></div></div></div>
        </div>
      </div>
      <div class="col-lg-6">
        <span class="eyebrow light reveal"><?= e(t('For teachers')) ?></span>
        <h2 class="section-title mt-3 reveal" data-delay="1"><?= e(t('Your professional identity — portable, verified, yours')) ?></h2>
        <p class="section-lead reveal" data-delay="2"><?= e(t('CREDORA Connect is free forever for every teacher, even if your school does not use CREDORA.')) ?></p>
        <ul class="check-list mt-3 reveal" data-delay="3">
          <li><?= e(t('Network, communities, resources and training')) ?></li>
          <li><?= e(t('Verified school vacancies and an honest AI CV builder')) ?></li>
          <li><?= e(t('My School: one button into every school you work for')) ?></li>
        </ul>
        <div class="d-flex flex-wrap gap-2 mt-3 reveal" data-delay="4">
          <a href="<?= e(url('connect/auth', ['a' => 'register_form'])) ?>" class="btn btn-gradient"><?= e(t('Create a free account')) ?></a>
          <a href="<?= e(url('careers/jobs')) ?>" class="btn btn-glass"><i class="bi bi-briefcase"></i> <?= e(t('Browse jobs')) ?></a>
        </div>
      </div>
    </div>
  </div>
</section>

<section class="section section-dark">
  <div class="container-xl">
    <div class="text-center mb-5">
      <span class="eyebrow reveal"><?= e(t('Go live in days, not months')) ?></span>
      <h2 class="section-title mt-3 reveal" data-delay="1"><?= e(t('How it works')) ?></h2>
    </div>
    <div class="row g-4">
      <?php foreach ([
          ['Book a demo', 'We walk your team through CREDORA with your own classes and fees.'],
          ['Import your school', 'Upload students, staff and subjects from a spreadsheet — or start fresh.'],
          ['Generate the timetable', 'Set your constraints; the solver builds a clash-free week in seconds.'],
          ['Invite parents & teachers', 'Everyone signs in on their phone, in English or French.'],
      ] as $n => [$tt, $d]): ?>
        <div class="col-sm-6 col-lg-3"><div class="glass-dark step reveal" data-delay="<?= $n + 1 ?>"><div class="step-n">0<?= $n + 1 ?></div><h3 class="h5 mt-3"><?= e(t($tt)) ?></h3><p class="small mb-0 opacity-75"><?= e(t($d)) ?></p></div></div>
      <?php endforeach; ?>
    </div>
  </div>
</section>

<section class="section">
  <div class="container-xl">
    <div class="d-flex flex-wrap justify-content-between align-items-end gap-3 mb-4">
      <div><span class="eyebrow light reveal"><?= e(t('Life at school')) ?></span><h2 class="section-title mt-3 mb-0 reveal" data-delay="1"><?= e(t('Built for real classrooms')) ?></h2></div>
      <p class="section-lead mb-0 reveal" data-delay="2" style="max-width:440px"><?= e(t('From Form 1 to Upper Sixth, from 6e to Terminale — CREDORA is built for secondary schools.')) ?></p>
    </div>
    <div class="mosaic">
      <?php foreach ([['friends-together', 'w2 h2', 'Every student accounted for'], ['science-lab', '', 'Science practicals'], ['library-shelves', '', 'Libraries & resources'], ['student-writing', '', 'Homework & assignments'], ['graduation', '', 'GCE & Baccalauréat results'], ['exam-sheet', 'w2', 'Sequences & exams'], ['math-board', 'w2', 'Every subject, every coefficient']] as $n => [$pic, $cls, $cap]): ?>
        <figure class="<?= $cls ?> reveal zoom" data-delay="<?= $n % 4 + 1 ?>"><img src="<?= $img($pic) ?>" alt="<?= e(t($cap)) ?>" loading="lazy"><figcaption class="glass"><?= e(t($cap)) ?></figcaption></figure>
      <?php endforeach; ?>
    </div>
  </div>
</section>

<section class="section pt-0">
  <div class="container-xl">
    <div class="text-center mb-5">
      <span class="eyebrow light reveal"><?= e(t('Simple pricing')) ?></span>
      <h2 class="section-title mt-3 reveal" data-delay="1"><?= e(t('One flat fee per school')) ?></h2>
      <p class="section-lead mx-auto reveal" data-delay="2"><?= e(t('Up to 500 students and one campus. Setup, data import, training and support included. Teachers always use Connect for free.')) ?></p>
    </div>
    <div class="row g-4 justify-content-center">
      <?php foreach ($pricing['plans'] as $n => $p): ?>
        <div class="col-md-6 col-lg-5">
          <div class="glass price-card<?= $p['featured'] ? ' featured' : '' ?> reveal" data-delay="<?= $n + 1 ?>" data-tilt>
            <?php if ($p['featured']): ?><span class="price-ribbon"><?= e(t('Recommended')) ?></span><?php endif; ?>
            <h3 class="h5"><?= e(t($p['name'])) ?></h3>
            <div class="price mt-3"><?= number_format($p['monthly'], 0, ',', ' ') ?> <small>FCFA / <?= e(t('month')) ?></small></div>
            <div class="small price-sub text-muted mb-3"><?= e(t('or')) ?> <?= fcfa($p['year']) ?> <?= e(t('for the full school year')) ?></div>
            <ul class="list-unstyled small mb-0"><?php foreach (array_slice($p['features'], 0, 4) as $f): ?><li><i class="bi bi-check2-circle me-1"></i><?= e(t($f)) ?></li><?php endforeach; ?></ul>
          </div>
        </div>
      <?php endforeach; ?>
    </div>
    <div class="text-center mt-4 reveal"><a href="<?= e(url('site/pricing')) ?>" class="btn btn-glass"><?= e(t('See full pricing & add-ons')) ?> <i class="bi bi-arrow-right"></i></a></div>
  </div>
</section>

<section class="section pt-0" id="apps">
  <div class="container-xl">
    <div class="glass value-card p-4 p-lg-5 reveal">
      <div class="row g-4 align-items-center">
        <div class="col-lg-6">
          <span class="eyebrow light"><i class="bi bi-phone"></i> <?= e(t('Mobile apps')) ?></span>
          <h2 class="section-title mt-3"><?= e(t('Take CREDORA with you')) ?></h2>
          <p class="section-lead mb-4"><?= e(t('Free Android apps for parents, teachers and educators. On iPhone or a computer, keep using CREDORA on the web — nothing to install.')) ?></p>
          <div class="d-flex flex-wrap gap-2">
            <a href="<?= e(url('site/apps')) ?>" class="btn btn-gradient"><i class="bi bi-android2"></i> <?= e(t('Download for Android')) ?></a>
            <a href="<?= e(url('site/apps')) ?>#iphone" class="btn btn-glass"><i class="bi bi-apple"></i> <?= e(t('iPhone: use the web app')) ?></a>
          </div>
        </div>
        <div class="col-lg-6">
          <div class="row g-3">
            <?php foreach ([['parent', 'P', '#0B1437', 'For parents'], ['teacher', 'T', '#0E2A6B', 'For teachers'], ['connect', 'C', '#123B9A', 'For educators']] as [$k, $l, $c, $a]): ?>
              <div class="col-4"><a class="d-block text-center text-decoration-none text-reset" href="<?= e(url('site/apps')) ?>#app-<?= $k ?>">
                <span class="position-relative d-inline-grid bg-white rounded-4 shadow-sm p-2" style="place-items:center"><img src="assets/img/logo-192.png" alt="" width="56" height="56"><b class="position-absolute rounded-circle text-white d-grid small border border-3 border-white" style="width:26px;height:26px;right:-6px;bottom:-6px;place-items:center;background:<?= $c ?>"><?= $l ?></b></span>
                <span class="d-block fw-semibold mt-2 small">CREDORA <?= e(ucfirst($k)) ?></span><span class="d-block x-small text-muted"><?= e(t($a)) ?></span>
              </a></div>
            <?php endforeach; ?>
          </div>
        </div>
      </div>
    </div>
  </div>
</section>

<section class="section pt-0">
  <div class="container-xl">
    <div class="cta-band text-center reveal zoom">
      <h2 class="section-title"><?= e(t('Ready to bring your school online?')) ?></h2>
      <p class="lead opacity-75 mx-auto" style="max-width:640px"><?= e(t('See CREDORA with your own classes, fees and timetable. A demo takes 30 minutes.')) ?></p>
      <div class="d-flex flex-wrap justify-content-center gap-3 mt-4">
        <a href="<?= e(url('site/demo')) ?>" class="btn btn-light btn-lg fw-semibold"><?= e(t('Try the live demo')) ?></a>
        <a href="<?= e(url('site/pricing')) ?>" class="btn btn-glass-light btn-lg"><?= e(t('See pricing')) ?></a>
      </div>
    </div>
  </div>
</section>
<?php public_layout_end();
