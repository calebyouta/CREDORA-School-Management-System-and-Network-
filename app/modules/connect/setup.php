<?php
/** First-run profile setup: every teacher completes the essentials before using CREDORA Connect. */
require_once __DIR__ . '/_lib.php';
$me = require_pu(['teacher']);
$uid = (int)$me['id'];
$p = one('SELECT * FROM teacher_profiles WHERE user_id=?', [$uid]) ?? [];
$subjectList = ['Mathematics', 'Physics', 'Chemistry', 'Biology', 'English Language', 'French', 'Literature', 'History', 'Geography', 'Economics', 'Computer Science', 'ICT', 'Philosophy', 'Citizenship', 'Physical Education', 'Religious Studies', 'Further Mathematics', 'Accounting', 'Commerce', 'German', 'Spanish', 'Arts', 'Music', 'Technical Drawing'];
$levelList = ['Nursery', 'Primary', 'Secondary (1st cycle)', 'High school (2nd cycle)', 'Technical education', 'University', 'Vocational training'];

if (is_post()) {
    csrf_check();
    $subjects = array_values(array_unique(array_filter(array_map(fn($s) => mb_substr(trim($s), 0, 60), array_merge((array)($_POST['subjects'] ?? []), explode(',', (string)post('subjects_other')))))));
    $levels = array_values(array_intersect((array)($_POST['levels'] ?? []), $levelList));
    $d = [
        'headline' => mb_substr(trim((string)post('headline')), 0, 200),
        'city' => mb_substr(trim((string)post('city')), 0, 80),
        'country' => mb_substr(trim((string)post('country')), 0, 80) ?: 'Cameroon',
        'experience_years' => post('experience_years') === '' ? null : max(0, min(60, (int)post('experience_years'))),
        'employment_status' => in_array(post('employment_status'), ['employed', 'seeking', 'freelance', 'student', 'retired'], true) ? post('employment_status') : null,
        'open_to_work' => post('open_to_work') ? 1 : 0,
        'subjects' => mb_substr(implode(', ', $subjects), 0, 255),
        'levels' => mb_substr(implode(', ', $levels), 0, 255),
        'bio' => mb_substr(trim((string)post('bio')), 0, 3000),
    ];
    try {
        if ($up = handle_upload('photo', 'avatars', ['jpg', 'jpeg', 'png', 'webp'])) $d['photo'] = $up['path'];
        if ($up = handle_upload('cover', 'covers', ['jpg', 'jpeg', 'png', 'webp'])) $d['cover'] = $up['path'];
    } catch (RuntimeException $e) { flash('error', $e->getMessage()); redirect(url('connect/setup')); }
    $missing = [];
    if (empty($d['photo']) && empty($p['photo'])) $missing[] = t('Profile photo');
    if ($d['headline'] === '') $missing[] = t('Headline');
    if ($d['city'] === '') $missing[] = t('City');
    if (!$subjects) $missing[] = t('Subjects taught');
    if (!$levels) $missing[] = t('Teaching levels');
    // Keep what was entered even when something is missing
    if ($p) update('teacher_profiles', $d, 'user_id=?', [$uid]); else insert('teacher_profiles', $d + ['user_id' => $uid]);
    if ($missing) { flash('error', t('Please complete: :f', ['f' => implode(', ', $missing)])); redirect(url('connect/setup')); }
    $role = mb_substr(trim((string)post('job_title')), 0, 200);
    if ($role !== '' && !val("SELECT 1 FROM profile_items WHERE user_id=? AND section='experience'", [$uid])) {
        insert('profile_items', ['user_id' => $uid, 'section' => 'experience', 'title' => $role, 'organization' => mb_substr(trim((string)post('job_org')), 0, 200), 'location' => $d['city'], 'is_current' => 1, 'start_date' => post('job_since') ? post('job_since') . '-01' : null]);
    }
    update('teacher_profiles', ['setup_completed_at' => date('Y-m-d H:i:s')], 'user_id=?', [$uid]);
    if ($n = mb_substr(trim((string)post('name')), 0, 160)) update('platform_users', ['name' => $n], 'id=?', [$uid]);
    audit('connect.profile_setup', 'platform_user', $uid);
    flash('success', t('Welcome to CREDORA Connect, :n! Your profile is ready.', ['n' => explode(' ', $n ?: $me['name'])[0]]));
    redirect(url('connect/feed'));
}

$mySubjects = array_filter(array_map('trim', explode(',', (string)($p['subjects'] ?? ''))));
$myLevels = array_filter(array_map('trim', explode(',', (string)($p['levels'] ?? ''))));
$exp = one("SELECT * FROM profile_items WHERE user_id=? AND section='experience' ORDER BY is_current DESC, start_date DESC LIMIT 1", [$uid]);
html_head(t('Set up your profile'), cx_head());
?>
<body class="app-connect cx-setup-page">
<div class="cx-setup">
  <header class="cx-setup-top">
    <div class="cx-auth-logo small-logo"><span class="brand-mark"></span><span>CREDORA <b>Connect</b></span></div>
    <div class="d-flex align-items-center gap-2"><?= lang_toggle() ?><form method="post" action="<?= e(url('connect/auth', ['a' => 'logout'])) ?>"><?= csrf_field() ?><button class="btn btn-sm btn-light"><?= e(t('Sign out')) ?></button></form></div>
  </header>
  <div class="cx-setup-card">
    <?= flash_html() ?>
    <div class="cx-steps" aria-hidden="true"><span class="on"></span><span></span><span></span><span></span></div>
    <form method="post" enctype="multipart/form-data" id="setup" novalidate><?= csrf_field() ?>

      <section class="cx-step is-active" data-step="1">
        <h1 class="h4"><?= e(t('Welcome, :n! Let’s set up your profile', ['n' => explode(' ', $me['name'])[0]])) ?></h1>
        <p class="text-muted"><?= e(t('Teachers and schools recognise you by your photo. Use a clear, friendly picture of your face.')) ?></p>
        <div class="cx-cover-pick" id="coverPrev" style="<?= !empty($p['cover']) ? 'background-image:url(' . e(file_url($p['cover'])) . ')' : '' ?>">
          <label class="btn btn-sm btn-light cx-cover-btn"><i class="bi bi-camera"></i> <?= e(t('Add cover photo')) ?><input type="file" name="cover" accept="image/*" hidden data-resize="1600x600"></label>
          <label class="cx-avatar-pick" id="photoPrev"<?= !empty($p['photo']) ? ' style="background-image:url(' . e(file_url($p['photo'])) . ')"' : '' ?>>
            <span class="cx-avatar-empty"<?= !empty($p['photo']) ? ' hidden' : '' ?>><i class="bi bi-person-bounding-box"></i><?= e(t('Add photo')) ?></span>
            <span class="cx-avatar-cam"><i class="bi bi-camera-fill"></i></span>
            <input type="file" name="photo" accept="image/*" hidden data-resize="720x720" data-required="<?= empty($p['photo']) ? '1' : '0' ?>">
          </label>
        </div>
        <div class="mt-5 pt-3"><label class="form-label fw-semibold" for="nm"><?= e(t('Your name as teachers will see it')) ?></label><input class="form-control" id="nm" name="name" value="<?= e($me['name']) ?>" required></div>
        <div class="cx-step-error text-danger small mt-2" hidden><?= e(t('Add your profile photo to continue.')) ?></div>
      </section>

      <section class="cx-step" data-step="2">
        <h2 class="h4"><?= e(t('About you')) ?></h2>
        <p class="text-muted"><?= e(t('Your headline appears under your name everywhere on CREDORA.')) ?></p>
        <label class="form-label fw-semibold" for="hl"><?= e(t('Headline')) ?></label>
        <input class="form-control mb-1" id="hl" name="headline" value="<?= e($p['headline'] ?? '') ?>" maxlength="200" required placeholder="<?= e(t('e.g. Mathematics teacher · GCE A Level examiner')) ?>">
        <div class="cx-suggest mb-3" data-target="hl"><?php foreach (['Mathematics teacher', 'English Language teacher', 'Physics & Chemistry teacher', 'Head of Department', 'Primary school teacher', 'Student teacher (ENS)'] as $s): ?><button type="button" class="chip"><?= e(t($s)) ?></button><?php endforeach; ?></div>
        <div class="row g-3">
          <div class="col-7"><label class="form-label fw-semibold" for="ct"><?= e(t('City')) ?></label><input class="form-control" id="ct" name="city" value="<?= e($p['city'] ?? '') ?>" required list="cities" autocomplete="address-level2"><datalist id="cities"><?php foreach (['Yaoundé', 'Douala', 'Bamenda', 'Buea', 'Bafoussam', 'Garoua', 'Maroua', 'Ngaoundéré', 'Bertoua', 'Ebolowa', 'Kumba', 'Limbe', 'Dschang', 'Kribi'] as $c): ?><option value="<?= e($c) ?>"><?php endforeach; ?></datalist></div>
          <div class="col-5"><label class="form-label fw-semibold" for="co"><?= e(t('Country')) ?></label><input class="form-control" id="co" name="country" value="<?= e($p['country'] ?? 'Cameroon') ?>"></div>
          <div class="col-6"><label class="form-label fw-semibold" for="ey"><?= e(t('Years of experience')) ?></label><input class="form-control" id="ey" type="number" min="0" max="60" inputmode="numeric" name="experience_years" value="<?= e($p['experience_years'] ?? '') ?>"></div>
          <div class="col-6"><label class="form-label fw-semibold" for="es"><?= e(t('Status')) ?></label><select class="form-select" id="es" name="employment_status"><?= sel(['employed' => t('Employed'), 'seeking' => t('Seeking a position'), 'freelance' => t('Freelance / tutor'), 'student' => t('Student teacher'), 'retired' => t('Retired')], $p['employment_status'] ?? 'employed', false) ?></select></div>
          <div class="col-12"><div class="form-check form-switch"><input class="form-check-input" type="checkbox" role="switch" name="open_to_work" value="1" id="otw"<?= !empty($p['open_to_work']) ? ' checked' : '' ?>><label class="form-check-label" for="otw"><?= e(t('I’m open to new teaching opportunities')) ?></label></div></div>
        </div>
        <div class="cx-step-error text-danger small mt-2" hidden><?= e(t('Add a headline and your city to continue.')) ?></div>
      </section>

      <section class="cx-step" data-step="3">
        <h2 class="h4"><?= e(t('What do you teach?')) ?></h2>
        <p class="text-muted"><?= e(t('Pick everything that applies. This helps us show you the right groups, colleagues and jobs.')) ?></p>
        <div class="fw-semibold mb-2"><?= e(t('Subjects')) ?></div>
        <div class="cx-pills mb-2"><?php foreach (array_unique(array_merge($subjectList, $mySubjects)) as $s): ?><label class="cx-pill"><input type="checkbox" name="subjects[]" value="<?= e($s) ?>"<?= in_array($s, $mySubjects, true) ? ' checked' : '' ?>><span><?= e(t($s)) ?></span></label><?php endforeach; ?></div>
        <input class="form-control form-control-sm mb-3" name="subjects_other" placeholder="<?= e(t('Other subjects, separated by commas')) ?>">
        <div class="fw-semibold mb-2"><?= e(t('Levels')) ?></div>
        <div class="cx-pills"><?php foreach ($levelList as $l): ?><label class="cx-pill"><input type="checkbox" name="levels[]" value="<?= e($l) ?>"<?= in_array($l, $myLevels, true) ? ' checked' : '' ?>><span><?= e(t($l)) ?></span></label><?php endforeach; ?></div>
        <div class="cx-step-error text-danger small mt-2" hidden><?= e(t('Choose at least one subject and one level.')) ?></div>
      </section>

      <section class="cx-step" data-step="4">
        <h2 class="h4"><?= e(t('Where do you teach now?')) ?></h2>
        <p class="text-muted"><?= e(t('Optional — you can add your full experience and education later.')) ?></p>
        <div class="row g-3">
          <div class="col-md-6"><label class="form-label fw-semibold" for="jt"><?= e(t('Position')) ?></label><input class="form-control" id="jt" name="job_title" value="<?= e($exp['title'] ?? '') ?>" placeholder="<?= e(t('e.g. Mathematics teacher')) ?>"<?= $exp ? ' readonly' : '' ?>></div>
          <div class="col-md-6"><label class="form-label fw-semibold" for="jo"><?= e(t('School')) ?></label><input class="form-control" id="jo" name="job_org" value="<?= e($exp['organization'] ?? '') ?>" placeholder="<?= e(t('e.g. GBHS Bamenda')) ?>"<?= $exp ? ' readonly' : '' ?>></div>
          <div class="col-md-6"><label class="form-label fw-semibold" for="js"><?= e(t('Since')) ?></label><input class="form-control" id="js" type="month" name="job_since" value="<?= e(!empty($exp['start_date']) ? substr($exp['start_date'], 0, 7) : '') ?>"<?= $exp ? ' readonly' : '' ?>></div>
          <div class="col-12"><label class="form-label fw-semibold" for="bio"><?= e(t('About you (optional)')) ?></label><textarea class="form-control" id="bio" name="bio" rows="4" maxlength="3000" placeholder="<?= e(t('A few lines about your teaching: what you love, what your students achieve, what you’re looking for.')) ?>"><?= e($p['bio'] ?? '') ?></textarea></div>
        </div>
      </section>

      <div class="cx-setup-nav">
        <button type="button" class="btn btn-light" id="back" hidden><i class="bi bi-arrow-left"></i> <?= e(t('Back')) ?></button>
        <span class="cx-step-count ms-auto" id="count">1 / 4</span>
        <button type="button" class="btn btn-primary px-4" id="next"><?= e(t('Next')) ?> <i class="bi bi-arrow-right"></i></button>
        <button type="submit" class="btn btn-cx-green px-4" id="finish" hidden><i class="bi bi-check2"></i> <?= e(t('Finish')) ?></button>
      </div>
    </form>
  </div>
</div>
<script>
(function () {
  var steps = [].slice.call(document.querySelectorAll('.cx-step')), dots = [].slice.call(document.querySelectorAll('.cx-steps span')), i = 0;
  var $ = function (id) { return document.getElementById(id); };
  function show(n) {
    i = n;
    steps.forEach(function (s, k) { s.classList.toggle('is-active', k === i); });
    dots.forEach(function (d, k) { d.classList.toggle('on', k <= i); });
    $('back').hidden = i === 0; $('next').hidden = i === steps.length - 1; $('finish').hidden = i !== steps.length - 1;
    $('count').textContent = (i + 1) + ' / ' + steps.length;
    window.scrollTo({ top: 0, behavior: 'smooth' });
  }
  function valid(n) {
    var s = steps[n], ok = true;
    if (n === 0) { var f = s.querySelector('input[name=photo]'); ok = f.dataset.required !== '1' || f.files.length > 0; ok = ok && $('nm').value.trim().length > 2; }
    if (n === 1) ok = $('hl').value.trim() !== '' && $('ct').value.trim() !== '';
    if (n === 2) ok = (s.querySelector('input[name="subjects[]"]:checked') || s.querySelector('input[name=subjects_other]').value.trim()) && s.querySelector('input[name="levels[]"]:checked');
    var err = s.querySelector('.cx-step-error'); if (err) err.hidden = !!ok;
    return !!ok;
  }
  $('next').addEventListener('click', function () { if (valid(i)) show(i + 1); });
  $('back').addEventListener('click', function () { show(i - 1); });
  $('setup').addEventListener('submit', function (e) { for (var k = 0; k < 3; k++) if (!valid(k)) { e.preventDefault(); show(k); return; } $('finish').disabled = true; $('finish').innerHTML = '<span class="spinner-border spinner-border-sm"></span>'; });
  document.querySelectorAll('.cx-suggest .chip').forEach(function (c) { c.addEventListener('click', function () { $(c.parentNode.dataset.target).value = c.textContent; }); });

  // Shrink photos on the device before upload (fast on mobile data), centre-cropped to the target shape
  document.querySelectorAll('input[type=file][data-resize]').forEach(function (inp) {
    inp.addEventListener('change', function () {
      var f = inp.files[0]; if (!f || !/^image\//.test(f.type)) return;
      var wh = inp.dataset.resize.split('x').map(Number), img = new Image(), url = URL.createObjectURL(f);
      img.onload = function () {
        var tw = wh[0], th = wh[1], r = Math.max(tw / img.width, th / img.height), sw = tw / r, sh = th / r;
        var cv = document.createElement('canvas'); cv.width = tw; cv.height = th;
        cv.getContext('2d').drawImage(img, (img.width - sw) / 2, (img.height - sh) / 2, sw, sh, 0, 0, tw, th);
        cv.toBlob(function (b) {
          try { var dt = new DataTransfer(); dt.items.add(new File([b], 'photo.jpg', { type: 'image/jpeg' })); inp.files = dt.files; } catch (e) {}
          var prev = inp.name === 'photo' ? $('photoPrev') : $('coverPrev');
          prev.style.backgroundImage = 'url(' + URL.createObjectURL(b) + ')';
          if (inp.name === 'photo') { prev.querySelector('.cx-avatar-empty').hidden = true; steps[0].querySelector('.cx-step-error').hidden = true; }
          URL.revokeObjectURL(url);
        }, 'image/jpeg', 0.88);
      };
      img.src = url;
    });
  });
})();
</script>
<?php html_foot();
