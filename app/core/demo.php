<?php
/**
 * Public "Try the demo": every visitor gets a PRIVATE sandbox school, claimed instantly from a pool of
 * ready-built sandboxes. The pool is refilled in the background (non-blocking request to site/demo&a=refill),
 * so nobody waits for a build. Sandboxes idle for demo.idle_hours (default 3) are deleted; unclaimed ones
 * older than demo.reset_hours (default 24) are rebuilt so dates stay current.
 * Inside a demo session real e-mails, SMS, payments, uploads and password changes are disabled.
 */

const DEMO_DOMAIN = 'sandbox.eduvora';

/** Role => [demo account e-mail local part, landing route]. */
function demo_roles(): array
{
    return [
        'admin' => ['admin', 'sms/dashboard'], 'owner' => ['owner', 'sms/dashboard'], 'finance' => ['finance', 'sms/dashboard'],
        'teacher' => ['tabi', 'sms/dashboard'], 'parent' => ['parent', 'sms/dashboard'],
    ];
}

function demo_enabled(): bool
{
    return (bool) config('demo.enabled', true);
}

function demo_active(): bool
{
    return !empty($_SESSION['demo']) && !empty($_SESSION['sms_uid']) && !empty($_SESSION['demo_school']);
}

/** The visitor's own sandbox school, if any. */
function demo_school_id(): ?int
{
    return !empty($_SESSION['demo_school']) ? (int) $_SESSION['demo_school'] : null;
}

function demo_table(): void
{
    static $done = false;
    if ($done) return;
    q("CREATE TABLE IF NOT EXISTS demo_sandboxes (
        school_id INT NOT NULL PRIMARY KEY,
        status ENUM('building','ready','claimed') NOT NULL DEFAULT 'building',
        created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
        claimed_at DATETIME NULL, last_seen DATETIME NULL, claim_key VARCHAR(64) NULL,
        KEY ix_status (status, created_at)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
    $done = true;
}

/** Called on every request: inside a demo session nothing leaves the server, and the sandbox must still exist. */
function demo_boot(): void
{
    if (empty($_SESSION['demo'])) return;
    $sid = demo_school_id();
    if (!$sid || (int)($_SESSION['sms_school'] ?? 0) !== $sid || !val("SELECT 1 FROM demo_sandboxes WHERE school_id=? AND status='claimed'", [$sid])) { demo_end(); return; }
    $GLOBALS['EDV_CONFIG']['mail']['driver'] = 'log';
    $GLOBALS['EDV_CONFIG']['sms']['driver'] = 'log';
    $GLOBALS['EDV_CONFIG']['payments']['mode'] = 'simulate';
    if (time() - (int)($_SESSION['demo_seen'] ?? 0) > 300) {
        q('UPDATE demo_sandboxes SET last_seen=NOW() WHERE school_id=?', [$sid]);
        $_SESSION['demo_seen'] = time();
    }
}

/** Block an action that is disabled in the demo (password changes, uploads...). */
function demo_block(string $what = ''): void
{
    if (!demo_active()) return;
    flash('warning', t('This action is disabled in the demo:') . ' ' . ($what ?: t('it would change real accounts.')) . ' ' . t('Everything else works — try it!'));
    back();
}

/** Build one sandbox school and add it to the pool as ready. */
function demo_build(): int
{
    demo_table();
    require_once EDV_ROOT . '/database/seed.php';
    $keep = [$_SESSION['sms_school'] ?? null, $_SESSION['sms_uid'] ?? null];
    do { $code = 'SBX' . strtoupper(substr(bin2hex(random_bytes(4)), 0, 6)); } while (val('SELECT 1 FROM schools WHERE code=?', [$code]));
    $id = edv_seed_sandbox($code);
    q("INSERT INTO demo_sandboxes (school_id, status, created_at) VALUES (?, 'ready', NOW()) ON DUPLICATE KEY UPDATE status='ready'", [$id]);
    [$_SESSION['sms_school'], $_SESSION['sms_uid']] = $keep;
    if ($_SESSION['sms_school'] === null) unset($_SESSION['sms_school'], $_SESSION['sms_uid']);
    return $id;
}

/**
 * Housekeeping + refill (runs in the background or from cron/CLI):
 * delete idle claimed sandboxes and stale unclaimed ones, then build until demo.pool are ready.
 * $force rebuilds every unclaimed sandbox. Returns the number of sandboxes built.
 */
function demo_ensure(bool $force = false): int
{
    demo_table();
    if (!(int) val("SELECT GET_LOCK('edv_demo_pool', 1)")) return 0; // another request is already refilling
    $built = 0;
    try {
        // Legacy single shared sandbox from earlier versions
        foreach (all("SELECT id FROM schools WHERE code='SANDBOX'") as $old) demo_wipe((int)$old['id']);
        $idle = (int) config('demo.idle_hours', 3); $stale = (int) config('demo.reset_hours', 24);
        $gone = all("SELECT school_id FROM demo_sandboxes WHERE (status='claimed' AND COALESCE(last_seen, claimed_at) < NOW() - INTERVAL $idle HOUR)
            OR (status='ready' AND (created_at < NOW() - INTERVAL $stale HOUR" . ($force ? ' OR 1=1' : '') . "))
            OR (status='building' AND created_at < NOW() - INTERVAL 30 MINUTE)");
        foreach ($gone as $g) { demo_wipe((int)$g['school_id']); q('DELETE FROM demo_sandboxes WHERE school_id=?', [$g['school_id']]); }
        $want = max(1, (int) config('demo.pool', 2));
        while ((int) val("SELECT COUNT(*) FROM demo_sandboxes WHERE status='ready'") < $want && $built < 5) { demo_build(); $built++; }
        if ($built || $gone) log_line('demo.log', 'Pool: built ' . $built . ', removed ' . count($gone));
    } finally {
        val("SELECT RELEASE_LOCK('edv_demo_pool')");
    }
    return $built;
}

/** Ask the server to refill the pool without making the visitor wait (fire-and-forget request). */
function demo_refill_async(): void
{
    $u = parse_url(base_url(url('site/demo', ['a' => 'refill', 'k' => demo_refill_key()])));
    if (empty($u['host'])) return;
    $ssl = ($u['scheme'] ?? 'http') === 'https';
    $fp = @fsockopen(($ssl ? 'ssl://' : '') . $u['host'], (int)($u['port'] ?? ($ssl ? 443 : 80)), $errno, $errstr, 2);
    if (!$fp) return;
    fwrite($fp, 'GET ' . ($u['path'] ?? '/') . '?' . ($u['query'] ?? '') . " HTTP/1.1\r\nHost: " . $u['host'] . "\r\nConnection: Close\r\n\r\n");
    fclose($fp);
}

function demo_refill_key(): string
{
    return substr(hash_hmac('sha256', 'demo-refill|' . date('YmdH'), (string) config('app_key')), 0, 24);
}

/** Delete every row that belongs to a sandbox school. */
function demo_wipe(int $schoolId): void
{
    $users = array_column(all('SELECT id FROM users WHERE school_id=?', [$schoolId]), 'id');
    $convs = array_column(all('SELECT id FROM conversations WHERE school_id=?', [$schoolId]), 'id');
    $tables = array_column(all("SELECT table_name t FROM information_schema.columns WHERE table_schema=DATABASE() AND column_name='school_id' AND table_name NOT IN ('schools','institution_pages')"), 't');
    q('SET FOREIGN_KEY_CHECKS=0');
    try {
        if ($convs) {
            q('DELETE FROM messages WHERE conversation_id IN (' . in_list($convs) . ')', $convs);
            q('DELETE FROM conversation_members WHERE conversation_id IN (' . in_list($convs) . ')', $convs);
        }
        if ($users) {
            foreach (['user_roles', 'user_permissions', 'password_resets'] as $tb) q("DELETE FROM `$tb` WHERE user_id IN (" . in_list($users) . ')', $users);
            q("DELETE FROM notification_preferences WHERE user_kind='sms' AND user_id IN (" . in_list($users) . ')', $users);
        }
        foreach ($tables as $tb) q("DELETE FROM `$tb` WHERE school_id=?", [$schoolId]);
        q('DELETE FROM schools WHERE id=?', [$schoolId]);
    } finally {
        q('SET FOREIGN_KEY_CHECKS=1');
    }
}

/** Sign the visitor into their own sandbox as $role (claiming one from the pool on first entry). */
function demo_start(string $role): void
{
    demo_table();
    $roles = demo_roles();
    if (!isset($roles[$role])) $role = 'admin';
    $school = demo_school_id();
    if (!$school || !val("SELECT 1 FROM demo_sandboxes WHERE school_id=? AND status='claimed'", [$school])) {
        $key = rand_token(16);
        q("UPDATE demo_sandboxes SET status='claimed', claimed_at=NOW(), last_seen=NOW(), claim_key=? WHERE status='ready' ORDER BY created_at LIMIT 1", [$key]);
        $school = (int) val('SELECT school_id FROM demo_sandboxes WHERE claim_key=?', [$key]);
        if (!$school) { // pool empty: build one now (first visit, or very busy)
            $school = demo_build();
            q("UPDATE demo_sandboxes SET status='claimed', claimed_at=NOW(), last_seen=NOW(), claim_key=? WHERE school_id=?", [$key, $school]);
        }
        demo_refill_async();
    }
    $uid = (int) val('SELECT id FROM users WHERE school_id=? AND email=?', [$school, $roles[$role][0] . '@' . DEMO_DOMAIN]);
    if (!$uid) abort(503, t('The demo school is being prepared. Please try again in a minute.'));
    sms_start_session($uid, false);
    $_SESSION['sms_role'] = $role;
    $_SESSION['demo'] = true;
    $_SESSION['demo_school'] = $school;
    $_SESSION['demo_seen'] = time();
    audit('demo.start', 'user', $uid, 'success', ['role' => $role]);
}

function demo_end(): void
{
    unset($_SESSION['demo'], $_SESSION['demo_school'], $_SESSION['demo_seen'], $_SESSION['sms_uid'], $_SESSION['sms_school'], $_SESSION['sms_role'], $_SESSION['sms_epoch'], $_SESSION['sms_via_sso'], $_SESSION['sms_grant']);
}

/** Pool status for the platform admin. */
function demo_pool_stats(): array
{
    demo_table();
    return pairs("SELECT status, COUNT(*) FROM demo_sandboxes GROUP BY status") + ['ready' => 0, 'claimed' => 0, 'building' => 0];
}

/** Floating banner shown on every demo page. */
function demo_banner(): string
{
    if (!demo_active()) return '';
    $labels = ['admin' => t('Administrator'), 'owner' => t('Owner'), 'finance' => t('Finance officer'), 'teacher' => t('Teacher'), 'parent' => t('Parent')];
    $opts = '';
    foreach ($labels as $k => $l) $opts .= '<option value="' . e($k) . '"' . (role() === $k ? ' selected' : '') . '>' . e($l) . '</option>';
    return '<div class="demo-bar no-print" role="region" aria-label="' . e(t('Demo mode')) . '"><span class="demo-pill"><span class="dot"></span>' . e(t('DEMO')) . '</span>'
        . '<span class="demo-text">' . e(t('Your private sandbox school — try anything, nobody else sees your changes.')) . '</span>'
        . '<form method="post" action="' . e(url('site/demo', ['a' => 'switch'])) . '" class="demo-switch">' . csrf_field() . '<label class="visually-hidden" for="demo-role">' . e(t('View as')) . '</label><select id="demo-role" name="role" onchange="this.form.submit()">' . $opts . '</select></form>'
        . '<a class="demo-btn gold" href="' . e(url('site/pricing')) . '">' . e(t('Get CREDORA')) . '</a>'
        . '<form method="post" action="' . e(url('site/demo', ['a' => 'exit'])) . '">' . csrf_field() . '<button class="demo-btn">' . e(t('Exit demo')) . '</button></form></div>';
}
