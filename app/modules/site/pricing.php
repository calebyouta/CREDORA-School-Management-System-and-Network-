<?php
/** Public site — pricing for secondary schools (site_pricing()) and teacher Connect plans (plans table). */
require __DIR__ . '/_pricing.php';
public_layout_start(t('Pricing'), true);
$P = site_pricing();
$teacher = all("SELECT * FROM plans WHERE kind='teacher' ORDER BY sort");
$feats = fn(array $p, int $n) => array_slice(array_filter(array_map('trim', explode(',', (string)$p['features']))), 0, $n);
echo site_page_hero('math-equations', t('Pricing'), t('One simple fee per secondary school'), t('A flat monthly price covering up to 500 students and one campus — with setup, data import, training and support included.'));
?>
<section class="section">
  <div class="container-xl pricing" data-bill="monthly">
    <div class="text-center mb-4">
      <span class="eyebrow light reveal"><?= e(t('For secondary schools')) ?></span>
      <h2 class="section-title mt-3 reveal" data-delay="1"><?= e(t('Choose how you want to pay')) ?></h2>
      <div class="bill-toggle glass d-inline-flex p-1 mt-3 reveal" data-delay="2" role="radiogroup" aria-label="<?= e(t('Billing period')) ?>">
        <?php foreach (['monthly' => t('Monthly'), 'jan_may' => t('January – May'), 'year' => t('School year')] as $k => $l): ?>
          <input type="radio" class="btn-check" name="bill" id="bill-<?= $k ?>" value="<?= $k ?>"<?= $k === 'monthly' ? ' checked' : '' ?>><label class="btn" for="bill-<?= $k ?>"><?= e($l) ?></label>
        <?php endforeach; ?>
      </div>
    </div>
    <div class="row g-4 justify-content-center">
      <?php foreach ($P['plans'] as $n => $p):
          $saveJM = $p['monthly'] * $P['months_jan_may'] - $p['jan_may'];
          $saveY = $p['monthly'] * $P['months_year'] - $p['year']; ?>
        <div class="col-md-6 col-lg-5">
          <div class="glass price-card<?= $p['featured'] ? ' featured' : '' ?> reveal" data-delay="<?= $n + 1 ?>" data-tilt>
            <?php if ($p['featured']): ?><span class="price-ribbon"><?= e(t('Recommended')) ?></span><?php endif; ?>
            <h3 class="h4 mb-1"><?= e(t($p['name'])) ?></h3>
            <p class="small price-sub text-muted mb-3"><?= e(t($p['tagline'])) ?></p>
            <div class="bill bill-monthly"><div class="price"><?= number_format($p['monthly'], 0, ',', ' ') ?> <small>FCFA / <?= e(t('month')) ?></small></div><div class="small price-sub text-muted"><?= e(t('Billed monthly')) ?></div></div>
            <div class="bill bill-jan_may"><div class="price"><?= number_format($p['jan_may'], 0, ',', ' ') ?> <small>FCFA</small></div><div class="small price-sub text-muted"><?= e(t('Prepay January to May')) ?> · <s><?= fcfa($p['monthly'] * $P['months_jan_may']) ?></s> · <?= e(t('save')) ?> <?= fcfa($saveJM) ?></div></div>
            <div class="bill bill-year"><div class="price"><?= number_format($p['year'], 0, ',', ' ') ?> <small>FCFA</small></div><div class="small price-sub text-muted"><?= e(t('Full school year (9 months)')) ?> · <s><?= fcfa($p['monthly'] * $P['months_year']) ?></s> · <?= e(t('save')) ?> <?= fcfa($saveY) ?></div></div>
            <hr class="my-4 opacity-25">
            <ul class="list-unstyled mb-4"><?php foreach ($p['features'] as $f): ?><li><i class="bi bi-check2-circle me-2"></i><?= e(t($f)) ?></li><?php endforeach; ?></ul>
            <a href="<?= e(url('site/contact', ['topic' => 'plan', 'plan' => $p['code']])) ?>" class="btn btn-lg w-100 <?= $p['featured'] ? 'btn-light fw-semibold' : 'btn-gradient' ?>"><?= e(t('Choose :p', ['p' => t($p['name'])])) ?></a>
          </div>
        </div>
      <?php endforeach; ?>
    </div>

    <div class="glass p-4 mt-5 reveal d-flex flex-wrap align-items-center gap-3"><span class="icon-chip"><i class="bi bi-gift"></i></span><div class="flex-grow-1"><h2 class="h5 mb-1"><?= e(t('Start free')) ?></h2><div class="text-muted small"><?= e(t('Register your school for free: every feature works, and you can print staff lists, class lists and mark sheets. Upgrade when you need report cards, receipts, transcripts, ID cards, timetables and certificates.')) ?></div></div><a class="btn btn-gradient" href="<?= e(url('site/signup', ['a' => 'school'])) ?>"><?= e(t('Register my school')) ?></a></div>

    <div class="glass p-4 p-lg-5 mt-5 reveal">
      <div class="row g-4 align-items-center">
        <div class="col-lg-4">
          <h2 class="h3 fw-bold"><?= e(t('Larger schools')) ?></h2>
          <p class="text-muted mb-0"><?= e(t('Both plans include up to 500 students and one campus. Grow beyond that with simple add-ons.')) ?></p>
        </div>
        <div class="col-lg-8">
          <div class="table-responsive"><table class="table addon-table mb-0 align-middle">
            <thead><tr><th></th><th colspan="2" class="text-center"><?= e(t('Essential')) ?></th><th colspan="2" class="text-center"><?= e(t('Complete')) ?></th></tr>
              <tr><th><?= e(t('Add-on')) ?></th><th class="text-end"><?= e(t('Monthly')) ?></th><th class="text-end"><?= e(t('School year')) ?></th><th class="text-end"><?= e(t('Monthly')) ?></th><th class="text-end"><?= e(t('School year')) ?></th></tr></thead>
            <tbody><?php foreach ($P['addons'] as [$l, $em, $ey, $cm, $cy]): ?><tr><td class="fw-semibold"><?= e(t($l)) ?></td><td class="text-end"><?= fcfa($em) ?></td><td class="text-end"><?= fcfa($ey) ?></td><td class="text-end"><?= fcfa($cm) ?></td><td class="text-end"><?= fcfa($cy) ?></td></tr><?php endforeach; ?></tbody>
          </table></div>
        </div>
      </div>
    </div>

    <div class="row g-3 mt-4 text-center">
      <?php foreach ([['gear', 'Setup'], ['cloud-upload', 'Data import'], ['mortarboard', 'Training'], ['headset', 'Support']] as $n => [$ic, $l]): ?>
        <div class="col-6 col-md-3"><div class="glass p-3 reveal" data-delay="<?= $n + 1 ?>"><i class="bi bi-<?= $ic ?> fs-3 text-primary"></i><div class="fw-semibold mt-1"><?= e(t($l)) ?></div><div class="x-small text-muted"><?= e(t('Included at no extra cost')) ?></div></div></div>
      <?php endforeach; ?>
    </div>
  </div>
</section>

<section class="section pt-0">
  <div class="container-xl">
    <div class="glass p-4 p-lg-5 position-relative overflow-hidden">
      <div class="row g-4 align-items-center">
        <div class="col-lg-4">
          <span class="eyebrow light reveal"><?= e(t('For teachers')) ?></span>
          <h2 class="section-title mt-3 reveal" data-delay="1"><?= e(t('CREDORA Connect')) ?></h2>
          <p class="text-muted reveal" data-delay="2"><?= e(t('Free forever for every teacher — even if your school does not use CREDORA')) ?></p>
        </div>
        <div class="col-lg-8"><div class="row g-3">
          <?php foreach ($teacher as $n => $p): ?>
            <div class="col-md-4"><div class="glass price-card p-4 reveal" data-delay="<?= $n + 1 ?>">
              <h3 class="h6"><?= e($p['name']) ?></h3>
              <div class="price fs-3"><?= $p['price'] ? number_format((int)$p['price'], 0, ',', ' ') . ' <small>FCFA / ' . e(t('month')) . '</small>' : e(t('Free')) ?></div>
              <ul class="list-unstyled small mt-2 mb-0"><?php foreach ($feats($p, 5) as $f): ?><li><i class="bi bi-check2-circle me-1"></i><?= e(t(ucfirst(str_replace('_', ' ', $f)))) ?></li><?php endforeach; ?></ul>
            </div></div>
          <?php endforeach; ?>
        </div>
        <div class="text-end mt-3"><a class="btn btn-gradient" href="<?= e(url('connect/auth', ['a' => 'register_form'])) ?>"><?= e(t('Create a free account')) ?></a></div></div>
      </div>
    </div>
  </div>
</section>

<section class="section pt-0">
  <div class="container-xl" style="max-width:860px">
    <div class="text-center mb-4"><span class="eyebrow light reveal"><?= e(t('FAQ')) ?></span><h2 class="section-title mt-3 reveal" data-delay="1"><?= e(t('Questions schools ask')) ?></h2></div>
    <div class="accordion faq" id="faq">
      <?php foreach ([
          ['Which schools is CREDORA for?', 'CREDORA is built only for secondary schools: anglophone (Form 1 to Upper Sixth), francophone (6e to Terminale) and bilingual schools.'],
          ['How is the price calculated?', 'One flat fee per school, not per student. Each plan covers up to 500 students and one campus.'],
          ['What if we have more than 500 students or several campuses?', 'You add only what you need: a small fee for each extra student above 500 and a fixed fee for each extra campus. See the add-ons table above.'],
          ['What is the difference between Essential and Complete?', 'Both include the school web app and the teacher mobile app. Complete adds the parent mobile app, so parents follow attendance, results and fees.'],
          ['Do we pay for setup or training?', 'No. Setup, data import, training and support are included in both plans.'],
          ['How do we pay?', 'By MTN Mobile Money, Orange Money or bank transfer — monthly, for January to May, or for the whole school year.'],
          ['Do parents and teachers pay anything?', 'No. Parents and teachers sign in at no cost. Teachers can optionally upgrade their own Connect account.'],
      ] as $n => [$q, $a]): ?>
        <div class="accordion-item reveal" data-delay="<?= $n % 3 + 1 ?>">
          <h3 class="accordion-header"><button class="accordion-button<?= $n ? ' collapsed' : '' ?>" type="button" data-bs-toggle="collapse" data-bs-target="#q<?= $n ?>" aria-expanded="<?= $n ? 'false' : 'true' ?>" aria-controls="q<?= $n ?>"><?= e(t($q)) ?></button></h3>
          <div id="q<?= $n ?>" class="accordion-collapse collapse<?= $n ? '' : ' show' ?>" data-bs-parent="#faq"><div class="accordion-body text-muted"><?= e(t($a)) ?></div></div>
        </div>
      <?php endforeach; ?>
    </div>
  </div>
</section>
<?php public_layout_end();
