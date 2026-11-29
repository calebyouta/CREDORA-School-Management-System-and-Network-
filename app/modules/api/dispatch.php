<?php
/** Background worker: deliver queued SMS/WhatsApp/push alerts and run hourly jobs. Called by alerts_dispatch_async() (signed key). */
if (!hash_equals(alerts_key(), (string) get('k', ''))) abort(404);
ignore_user_abort(true);
@set_time_limit(120);
session_write_close();
[$sent, $failed] = alerts_dispatch();
scheduled_jobs_maybe();
alerts_dispatch(); // anything the jobs just queued
header('Content-Type: text/plain');
echo "ok $sent/$failed";
