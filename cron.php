<?php
// Optional cron entry point (production): delivers queued alerts and runs scheduled jobs.
// Example crontab line (every 5 minutes):   0-59/5 * * * *  php /path/to/eduvora/cron.php
// Without cron, the same work runs in the background after page requests.
if (PHP_SAPI !== 'cli') { http_response_code(404); exit; }
require __DIR__ . '/app/bootstrap.php';
$jobs = scheduled_jobs();
[$sent, $failed] = alerts_dispatch(500);
echo date('c') . ' jobs: ' . count($jobs) . " · alerts sent: $sent · failed: $failed\n";
