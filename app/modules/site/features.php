<?php
/** Public site — feature tour. */
public_layout_start(t('Features'), true);
$img = fn(string $f) => 'assets/img/site/' . $f . '.jpg';
echo site_page_hero('dashboard-laptop', t('Features'), t('Everything your school runs on — and nothing it does not need'), t('Modules for school management, teacher networking, careers and AI, all sharing one secure, bilingual platform.'));
?>
<section class="section">
  <div class="container-xl">
    <div class="glass p-4 p-lg-5">
      <div class="row align-items-end g-3 mb-4">
        <div class="col-lg-7"><span class="eyebrow light reveal"><?= e(t('School Management')) ?></span><h2 class="section-title mt-3 mb-0 reveal" data-delay="1"><?= e(t('The full school year, end to end')) ?></h2></div>
        <div class="col-lg-5"><p class="section-lead mb-0 reveal" data-delay="2"><?= e(t('From the first admission form to the last report card — each module talks to the others.')) ?></p></div>
      </div>
      <div class="row g-3">
        <?php foreach ([
            ['person-plus', 'Admissions', 'Public online application form, document upload and an approval workflow.'],
            ['people', 'Student records', 'Profiles, guardians, documents, enrolment history and ID numbers.'],
            ['diagram-3', 'Academic setup', 'Years, terms, levels, classes, subjects and coefficients.'],
            ['calendar3-week', 'Timetable solver', 'Clash-free timetables respecting teacher availability and room limits.'],
            ['check2-square', 'Attendance', 'One-tap marking per lesson, justifications and absence alerts to parents.'],
            ['journal-text', 'Lessons & assignments', 'Lesson plans, homework, submissions and feedback.'],
            ['pencil-square', 'Exams & marks', 'Assessment types, grading scales and offline-safe marks entry.'],
            ['award', 'Results & report cards', 'Averages, ranks, remarks and printable report cards.'],
            ['cash-coin', 'Fees & finance', 'Fee structures, invoices, receipts, refunds, expenses and budgets.'],
            ['wallet2', 'Payroll', 'Payroll runs and payslips for every staff member.'],
            ['megaphone', 'Communications', 'Announcements, messages and SMS / email notifications.'],
            ['bar-chart', 'Reports & audit', 'Dashboards, exports and a full audit log of sensitive actions.'],
        ] as $n => [$ic, $tt, $d]): ?>
          <div class="col-sm-6 col-lg-4 col-xl-3"><div class="glass feature-tile reveal" data-delay="<?= $n % 4 + 1 ?>"><div class="ft-icon"><i class="bi bi-<?= $ic ?>"></i></div><h3 class="h6"><?= e(t($tt)) ?></h3><p class="small text-muted mb-0"><?= e(t($d)) ?></p></div></div>
        <?php endforeach; ?>
      </div>
    </div>
  </div>
</section>

<?php foreach ([
    ['students-collab', 'CREDORA Connect', 'A professional home for every educator', 'Teachers build a verified profile that follows them from school to school, share resources and learn from each other.', ['Posts, stories, polls and hashtags', 'Communities and private messaging', 'Educational resource library with ratings', 'Events and training registrations'], false],
    ['team-highfive', 'CREDORA Careers', 'Hiring that respects teachers’ time', 'Verified schools publish vacancies; teachers apply with their CREDORA profile in one click and follow every stage.', ['Job board with alerts and saved jobs', 'Recruitment kanban and interview scheduling', 'Institution pages with followers', 'Application history teachers can trust'], true],
    ['student-laptop', 'CREDORA AI', 'AI that helps — and never invents', 'Drafts are grounded in your real data. Missing information is flagged, not made up, and every output is reviewed by a person.', ['CV builder in four professional styles', 'Lesson plan and remark drafts', 'School insights from attendance and results', 'Usage credits included in every plan'], false],
] as $n => [$pic, $eyebrow, $title, $lead, $points, $rev]): ?>
<section class="section<?= $n ? ' pt-0' : '' ?>">
  <div class="container-xl">
    <div class="row align-items-center g-5<?= $rev ? ' flex-lg-row-reverse' : '' ?>">
      <div class="col-lg-6 reveal <?= $rev ? 'from-right' : 'from-left' ?>"><div class="photo-frame"><img src="<?= $img($pic) ?>" alt="" loading="lazy"></div></div>
      <div class="col-lg-6">
        <span class="eyebrow light reveal"><?= e(t($eyebrow)) ?></span>
        <h2 class="section-title mt-3 reveal" data-delay="1"><?= e(t($title)) ?></h2>
        <p class="section-lead reveal" data-delay="2"><?= e(t($lead)) ?></p>
        <ul class="check-list reveal" data-delay="3"><?php foreach ($points as $p): ?><li><?= e(t($p)) ?></li><?php endforeach; ?></ul>
      </div>
    </div>
  </div>
</section>
<?php endforeach; ?>

<section class="section section-dark">
  <div class="container-xl">
    <div class="text-center mb-5"><span class="eyebrow reveal"><?= e(t('Under the hood')) ?></span><h2 class="section-title mt-3 reveal" data-delay="1"><?= e(t('Secure, fast and made for African connectivity')) ?></h2></div>
    <div class="row g-4">
      <?php foreach ([
          ['shield-lock', 'Role-based access', 'Five school roles and fine-grained permissions; every sensitive action is audited.'],
          ['wifi-off', 'Offline drafts', 'Attendance and marks are saved on the device and submitted when the network returns.'],
          ['phone', 'Mobile Money', 'MTN MoMo and Orange Money payments with automatic receipts.'],
          ['key', 'Single sign-on', 'OpenID Connect gateway: teachers open every school from one account.'],
          ['translate', 'Bilingual', 'Switch between English and French on any page.'],
          ['speedometer2', 'Lightweight', 'Runs on shared hosting and loads quickly on low-end Android phones.'],
      ] as $n => [$ic, $tt, $d]): ?>
        <div class="col-md-6 col-lg-4"><div class="glass-dark feature-tile reveal" data-delay="<?= $n % 3 + 1 ?>"><div class="ft-icon"><i class="bi bi-<?= $ic ?>"></i></div><h3 class="h6"><?= e(t($tt)) ?></h3><p class="small mb-0 opacity-75"><?= e(t($d)) ?></p></div></div>
      <?php endforeach; ?>
    </div>
  </div>
</section>

<section class="section">
  <div class="container-xl"><div class="cta-band text-center reveal zoom">
    <h2 class="section-title"><?= e(t('See it with your own school data')) ?></h2>
    <div class="d-flex flex-wrap justify-content-center gap-3 mt-4"><a href="<?= e(url('site/demo')) ?>" class="btn btn-light btn-lg fw-semibold"><?= e(t('Try the live demo')) ?></a><a href="<?= e(url('site/pricing')) ?>" class="btn btn-glass-light btn-lg"><?= e(t('See pricing')) ?></a></div>
  </div></div>
</section>
<?php public_layout_end();
