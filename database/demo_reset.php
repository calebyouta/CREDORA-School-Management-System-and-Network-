<?php
/**
 * Rebuild the pool of private demo sandboxes (removes idle ones, rebuilds unclaimed ones).
 * Usage: php database/demo_reset.php        — e.g. from a nightly cron job
 */
if (PHP_SAPI !== 'cli') { http_response_code(404); exit; }
require __DIR__ . '/../app/bootstrap.php';
$t = microtime(true);
$id = demo_ensure(true);
echo 'Demo pool rebuilt: ' . $id . ' sandbox(es) built in ' . round(microtime(true) - $t, 2) . "s\n";
