<?php
/** Public site — contact / demo request. Requests go to platform admins' notifications and storage/logs/contact.log. */
$topics = ['demo' => t('Book a demo'), 'plan' => t('Pricing & plans'), 'support' => t('Support'), 'partnership' => t('Partnership'), 'other' => t('Something else')];

if (is_post()) {
    csrf_check();
    $d = ['name' => trim((string) post('name', '')), 'email' => trim((string) post('email', '')), 'phone' => trim((string) post('phone', '')), 'school' => trim((string) post('school', '')), 'topic' => (string) post('topic', 'other'), 'message' => trim((string) post('message', ''))];
    $_SESSION['_contact_old'] = $d;
    if ((string) post('website', '') !== '') redirect(url('site/contact', ['sent' => 1])); // honeypot
    if (time() - (int) ($_SESSION['_contact_at'] ?? 0) < 60) { flash('warning', t('Please wait a minute before sending another message.')); redirect(url('site/contact')); }
    if ($d['name'] === '' || !filter_var($d['email'], FILTER_VALIDATE_EMAIL) || mb_strlen($d['message']) < 10) {
        flash('error', t('Please enter your name, a valid email and a message of at least 10 characters.'));
        redirect(url('site/contact', ['topic' => $d['topic']]));
    }
    $d['topic'] = isset($topics[$d['topic']]) ? $d['topic'] : 'other';
    foreach ($d as $k => $v) $d[$k] = mb_substr(preg_replace('/[\r\n]+/', ' ', $v), 0, $k === 'message' ? 3000 : 160);
    log_line('contact.log', json_encode($d, JSON_UNESCAPED_UNICODE));
    $title = t('Website enquiry') . ': ' . $topics[$d['topic']] . ' — ' . $d['name'];
    $body = $d['email'] . ($d['phone'] ? ' · ' . $d['phone'] : '') . ($d['school'] ? ' · ' . $d['school'] : '') . "\n" . $d['message'];
    foreach (all("SELECT id FROM platform_users WHERE type='admin'") as $a) notify('platform', (int) $a['id'], $title, $body);
    $_SESSION['_contact_at'] = time();
    unset($_SESSION['_contact_old']);
    redirect(url('site/contact', ['sent' => 1]));
}

$old = $_SESSION['_contact_old'] ?? [];
unset($_SESSION['_contact_old']);
$topic = (string) ($old['topic'] ?? get('topic', 'demo'));
$plan = in_array(get('plan', ''), ['essential', 'complete'], true) ? (string) get('plan') : '';
public_layout_start(t('Contact'), true);
echo site_page_hero('students-collab', t('Contact'), t('Let’s talk about your school'), t('Book a demo, ask about pricing or get help — send us a message and the CREDORA team will reply by email.'));
?>
<section class="section">
  <div class="container-xl">
    <div class="row g-4">
      <div class="col-lg-7">
        <div class="glass p-4 p-lg-5 reveal">
          <?php if (get('sent')): ?>
            <div class="text-center py-5">
              <div class="contact-tile justify-content-center p-0 mb-3"><span class="ct-icon" style="width:72px;height:72px;font-size:2rem"><i class="bi bi-send-check"></i></span></div>
              <h2 class="h3 fw-bold"><?= e(t('Thank you — message received')) ?></h2>
              <p class="text-muted"><?= e(t('Our team will get back to you by email.')) ?></p>
              <a class="btn btn-gradient mt-2" href="index.php"><?= e(t('Back to home')) ?></a>
            </div>
          <?php else: ?>
            <h2 class="h4 fw-bold mb-1"><?= e(t('Send us a message')) ?></h2>
            <p class="text-muted small mb-4"><?= e(t('Fields marked * are required.')) ?></p>
            <?= flash_html() ?>
            <form method="post" action="<?= e(url('site/contact')) ?>" class="row g-3"><?= csrf_field() ?>
              <div class="d-none" aria-hidden="true"><label>Website <input name="website" tabindex="-1" autocomplete="off"></label></div>
              <div class="col-md-6"><label class="form-label" for="cn"><?= e(t('Full name')) ?> *</label><input class="form-control" id="cn" name="name" required maxlength="160" autocomplete="name" value="<?= e($old['name'] ?? '') ?>"></div>
              <div class="col-md-6"><label class="form-label" for="ce"><?= e(t('Email')) ?> *</label><input class="form-control" id="ce" type="email" name="email" required maxlength="160" autocomplete="email" value="<?= e($old['email'] ?? '') ?>"></div>
              <div class="col-md-6"><label class="form-label" for="cp"><?= e(t('Phone')) ?></label><input class="form-control" id="cp" name="phone" maxlength="40" autocomplete="tel" placeholder="+237 …" value="<?= e($old['phone'] ?? '') ?>"></div>
              <div class="col-md-6"><label class="form-label" for="cs"><?= e(t('School / institution')) ?></label><input class="form-control" id="cs" name="school" maxlength="160" autocomplete="organization" value="<?= e($old['school'] ?? '') ?>"></div>
              <div class="col-12"><label class="form-label" for="ct"><?= e(t('Topic')) ?></label><select class="form-select" id="ct" name="topic"><?php foreach ($topics as $k => $l): ?><option value="<?= e($k) ?>"<?= $k === $topic ? ' selected' : '' ?>><?= e($l) ?></option><?php endforeach; ?></select></div>
              <div class="col-12"><label class="form-label" for="cm"><?= e(t('Message')) ?> *</label><textarea class="form-control" id="cm" name="message" rows="5" required minlength="10" maxlength="3000" placeholder="<?= e(t('Tell us about your school: number of students, campuses, what you need…')) ?>"><?= e($old['message'] ?? ($plan !== '' ? t('I am interested in the :p plan.', ['p' => ucfirst($plan)]) : '')) ?></textarea></div>
              <div class="col-12"><button class="btn btn-gradient btn-lg"><i class="bi bi-send"></i> <?= e(t('Send message')) ?></button></div>
            </form>
          <?php endif; ?>
        </div>
      </div>
      <div class="col-lg-5 d-flex flex-column gap-3">
        <?php foreach ([
            ['calendar-check', 'Book a demo', '30 minutes, with your own classes and fees.'],
            ['geo-alt', 'Yaoundé, Cameroon', 'Built in Cameroon for African schools.'],
            ['translate', 'English & French', 'Talk to us in the language you prefer.'],
        ] as $n => [$ic, $tt, $d]): ?>
          <div class="glass contact-tile reveal from-right" data-delay="<?= $n + 1 ?>"><span class="ct-icon"><i class="bi bi-<?= $ic ?>"></i></span><div><div class="fw-semibold"><?= e(t($tt)) ?></div><div class="small text-muted"><?= e(t($d)) ?></div></div></div>
        <?php endforeach; ?>
        <div class="photo-frame flex-grow-1 reveal zoom" data-delay="4"><img src="assets/img/site/team-highfive.jpg" alt="" loading="lazy" style="min-height:220px"></div>
      </div>
    </div>
  </div>
</section>
<?php public_layout_end();
