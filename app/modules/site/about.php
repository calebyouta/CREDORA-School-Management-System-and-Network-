<?php
/** Public site — about CREDORA. */
public_layout_start(t('About us'), true);
$img = fn(string $f) => 'assets/img/site/' . $f . '.jpg';
echo site_page_hero('library-aisle', t('About CREDORA'), t('Smarter Schools. Better Management'), t('We build the digital backbone for secondary schools and the educators who make them work.'));
?>
<section class="section">
  <div class="container-xl">
    <div class="row align-items-center g-5">
      <div class="col-lg-6">
        <span class="eyebrow light reveal"><?= e(t('Our mission')) ?></span>
        <h2 class="section-title mt-3 reveal" data-delay="1"><?= e(t('Give every school world-class tools — and every teacher a career that travels with them')) ?></h2>
        <p class="section-lead reveal" data-delay="2"><?= e(t('Too many schools still run on paper registers, spreadsheets and cash books. Too many teachers lose their professional history each time they change school. CREDORA fixes both with one connected platform.')) ?></p>
        <p class="text-muted reveal" data-delay="3"><?= e(t('CREDORA is a CodeRoot Technologies product, engineered by Bime Claude & 3T Tech in Yaoundé, Cameroon.')) ?></p>
      </div>
      <div class="col-lg-6">
        <div class="row g-3">
          <div class="col-7 reveal zoom"><div class="photo-frame"><img src="<?= $img('teens-group') ?>" alt="<?= e(t('Secondary students working together')) ?>" loading="lazy" style="min-height:420px"></div></div>
          <div class="col-5 d-flex flex-column gap-3">
            <div class="photo-frame reveal zoom" data-delay="1"><img src="<?= $img('books-stack') ?>" alt="" loading="lazy" style="min-height:200px"></div>
            <div class="photo-frame reveal zoom" data-delay="2"><img src="<?= $img('love-to-learn') ?>" alt="" loading="lazy" style="min-height:200px"></div>
          </div>
        </div>
      </div>
    </div>
  </div>
</section>

<section class="section section-dark">
  <div class="container-xl">
    <div class="text-center mb-5"><span class="eyebrow reveal"><?= e(t('What we believe')) ?></span><h2 class="section-title mt-3 reveal" data-delay="1"><?= e(t('Our values')) ?></h2></div>
    <div class="row g-4">
      <?php foreach ([
          ['geo-alt', 'Built for Africa', 'Bilingual, priced in XAF, paid by Mobile Money and designed for patchy networks.'],
          ['person-check', 'Teachers first', 'Connect is free forever for every teacher. Their profile belongs to them.'],
          ['shield-check', 'Trust by design', 'Role-based access, verified institutions and an audit log of sensitive actions.'],
          ['lightbulb', 'Honest AI', 'AI drafts are grounded in real data and never invent qualifications or results.'],
      ] as $n => [$ic, $tt, $d]): ?>
        <div class="col-sm-6 col-lg-3"><div class="glass-dark value-card reveal" data-delay="<?= $n + 1 ?>"><span class="icon-chip light mb-3"><i class="bi bi-<?= $ic ?>"></i></span><h3 class="h5"><?= e(t($tt)) ?></h3><p class="small opacity-75 mb-0"><?= e(t($d)) ?></p></div></div>
      <?php endforeach; ?>
    </div>
  </div>
</section>

<section class="section">
  <div class="container-xl">
    <div class="row g-5 align-items-center">
      <div class="col-lg-5 reveal from-left"><div class="photo-frame"><img src="<?= $img('graduation') ?>" alt="<?= e(t('Graduates throwing their caps')) ?>" loading="lazy"></div></div>
      <div class="col-lg-7">
        <span class="eyebrow light reveal"><?= e(t('How we work with schools')) ?></span>
        <h2 class="section-title mt-3 mb-4 reveal" data-delay="1"><?= e(t('From first call to first report card')) ?></h2>
        <div class="timeline">
          <?php foreach ([
              ['Discovery', 'We learn how your school is organised: classes, fees, terms and roles.'],
              ['Setup & import', 'Your data is imported and the first timetable is generated with you.'],
              ['Training', 'Short, hands-on sessions for administrators, finance, teachers and parents.'],
              ['Go live & support', 'We stay close during the first term and keep improving with your feedback.'],
          ] as $n => [$tt, $d]): ?>
            <div class="t-item reveal" data-delay="<?= $n + 1 ?>"><h3 class="h6 mb-1"><?= e(t($tt)) ?></h3><p class="text-muted small mb-0"><?= e(t($d)) ?></p></div>
          <?php endforeach; ?>
        </div>
      </div>
    </div>
  </div>
</section>

<section class="section pt-0">
  <div class="container-xl"><div class="cta-band text-center reveal zoom">
    <h2 class="section-title"><?= e(t('Let’s build the future of your school together')) ?></h2>
    <div class="d-flex flex-wrap justify-content-center gap-3 mt-4"><a href="<?= e(url('site/contact')) ?>" class="btn btn-light btn-lg fw-semibold"><?= e(t('Contact us')) ?></a><a href="<?= e(url('connect/auth', ['a' => 'register_form'])) ?>" class="btn btn-glass-light btn-lg"><?= e(t('Join as a teacher')) ?></a></div>
  </div></div>
</section>
<?php public_layout_end();
