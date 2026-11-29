<?php
/** Public site — solutions by audience. */
public_layout_start(t('Solutions'), true);
$img = fn(string $f) => 'assets/img/site/' . $f . '.jpg';
echo site_page_hero('friends-together', t('Solutions'), t('Built for secondary schools — and everyone in them'), t('Anglophone, francophone or bilingual: CREDORA follows your sub-system, your sequences and your exam calendar — and gives administrators, owners, bursars, teachers and parents their own space.'));
?>
<section class="section">
  <div class="container-xl">
    <div class="text-center mb-5"><span class="eyebrow light reveal"><?= e(t('Your sub-system')) ?></span><h2 class="section-title mt-3 reveal" data-delay="1"><?= e(t('Made for the Cameroonian secondary school')) ?></h2></div>
    <div class="row g-4">
      <?php foreach ([
          ['math-board', 'Anglophone schools', 'Form 1 to Upper Sixth, terms and sequences, subject coefficients and preparation for GCE O and A Level.'],
          ['physics-board', 'Francophone schools', 'De la 6e à la Terminale: séquences, trimestres, coefficients, conseils de classe — BEPC, Probatoire et Baccalauréat.'],
          ['teens-group', 'Bilingual schools', 'Both sub-systems side by side in one school, with every screen available in English and French.'],
      ] as $n => [$pic, $tt, $d]): ?>
        <div class="col-md-4"><article class="glass product-card reveal" data-delay="<?= $n + 1 ?>" data-tilt>
          <div class="pc-img"><img src="<?= $img($pic) ?>" alt="" loading="lazy"><span class="pc-icon"><i class="bi bi-<?= ['mortarboard', 'journal-bookmark', 'translate'][$n] ?>"></i></span></div>
          <div class="pc-body"><h2 class="h5"><?= e(t($tt)) ?></h2><p class="small text-muted mb-0"><?= e(t($d)) ?></p></div>
        </article></div>
      <?php endforeach; ?>
    </div>
  </div>
</section>

<section class="section pt-0">
  <div class="container-xl">
    <div class="text-center mb-5"><span class="eyebrow light reveal"><?= e(t('By role')) ?></span><h2 class="section-title mt-3 reveal" data-delay="1"><?= e(t('A dashboard for every person')) ?></h2></div>
    <?php foreach ([
        ['empty-classroom', 'building-gear', 'Administrators', 'Run admissions, classes, staff and the timetable from one place, with an audit trail behind every change.', ['Student and staff records', 'Timetable generation and substitutions', 'Announcements to the whole school']],
        ['analytics', 'graph-up-arrow', 'Owners', 'See enrolment, fee collection, expenses and academic performance across every campus at a glance.', ['Live finance and enrolment dashboards', 'Budgets and expense approval', 'Multi-campus overview']],
        ['writing-desk', 'calculator', 'Finance officers', 'Issue invoices, record payments and reconcile Mobile Money automatically.', ['Fee structures per class', 'Receipts sent to parents instantly', 'Payroll runs and payslips']],
        ['classroom-teacher', 'person-video3', 'Teachers', 'Mark attendance in seconds, enter marks offline and plan lessons — then grow your career on Connect.', ['Personal timetable', 'Offline marks and attendance', 'My School single sign-on']],
        ['student-backpack', 'house-heart', 'Parents', 'Follow attendance, homework, sequence results and fees for each child, from any phone.', ['Absence alerts by SMS or email', 'Report cards and receipts', 'Pay fees by Mobile Money']],
    ] as $n => [$pic, $ic, $tt, $d, $pts]): $rev = $n % 2 === 1; ?>
      <div class="row align-items-center g-5 mb-5<?= $rev ? ' flex-lg-row-reverse' : '' ?>">
        <div class="col-lg-5 reveal <?= $rev ? 'from-right' : 'from-left' ?>"><div class="photo-frame"><img src="<?= $img($pic) ?>" alt="" loading="lazy" style="min-height:300px"></div></div>
        <div class="col-lg-7">
          <div class="glass p-4 p-lg-5 reveal" data-delay="1">
            <span class="icon-chip mb-3"><i class="bi bi-<?= $ic ?>"></i></span>
            <h3 class="h3 fw-bold"><?= e(t($tt)) ?></h3>
            <p class="section-lead"><?= e(t($d)) ?></p>
            <ul class="check-list mb-0"><?php foreach ($pts as $p): ?><li><?= e(t($p)) ?></li><?php endforeach; ?></ul>
          </div>
        </div>
      </div>
    <?php endforeach; ?>
  </div>
</section>

<section class="section pt-0">
  <div class="container-xl"><div class="cta-band text-center reveal zoom">
    <h2 class="section-title"><?= e(t('Tell us about your school')) ?></h2>
    <p class="lead opacity-75"><?= e(t('We will show you the setup that fits it best.')) ?></p>
    <a href="<?= e(url('site/demo')) ?>" class="btn btn-light btn-lg fw-semibold mt-3"><?= e(t('Try the live demo')) ?></a>
  </div></div>
</section>
<?php public_layout_end();
