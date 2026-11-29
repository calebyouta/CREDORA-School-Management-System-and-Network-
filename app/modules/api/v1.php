<?php
/**
 * CREDORA REST API v1 (SRS 12.3) — versioned, authenticated, paginated, consistent errors.
 * Authentication: the current session (web/PWA). Endpoints: health, app (public), me, timetable, notifications, jobs.
 * OpenAPI description: docs/openapi.yaml
 */
header('Cache-Control: no-store');
$ep = (string)get('endpoint', 'health');
$err = fn(int $c, string $m) => json_out(['error' => ['code' => $c, 'message' => $m]], $c);
switch ($ep) {
    case 'health':
        json_out(['status' => 'ok', 'version' => EDV_VERSION, 'time' => date(DATE_ATOM)]);
    case 'app':
        // Mobile app update channel (public). The app launcher calls this on every start.
        header('Access-Control-Allow-Origin: *');
        $app = (string)get('app', '');
        if (!in_array($app, MOBILE_APPS, true)) $err(404, 'unknown app');
        json_out(app_update_info($app, max(0, int_in('build', 0))));
    case 'push_subscribe':
        // A browser (Web Push) registers itself for the signed-in user
        if (!is_post()) $err(405, 'POST required');
        if (!sms_user() && !pu()) $err(401, 'unauthenticated');
        csrf_check();
        $sub = json_decode((string) file_get_contents('php://input'), true) ?: [];
        $ep = (string)($sub['endpoint'] ?? '');
        if (!preg_match('#^https://#', $ep) || strlen($ep) > 2000) $err(400, 'invalid subscription');
        push_register('web', $ep, $sub['keys']['p256dh'] ?? null, $sub['keys']['auth'] ?? null);
        json_out(['status' => 'subscribed']);
    case 'push_latest':
        // Service worker: newest notification for whoever is signed in on this browser
        [$kind, $id] = sms_user() ? ['sms', uid()] : (pu() ? ['platform', puid()] : [null, 0]);
        if (!$kind) json_out(['title' => 'CREDORA', 'body' => t('You have a new notification.'), 'link' => 'index.php']);
        $n = one('SELECT title, body, link FROM notifications WHERE user_kind=? AND user_id=? ORDER BY id DESC LIMIT 1', [$kind, $id]);
        json_out($n ?: ['title' => 'CREDORA', 'body' => t('You have a new notification.'), 'link' => 'index.php']);
    case 'me':
        if ($u = sms_user()) json_out(['kind' => 'sms', 'id' => (int)$u['id'], 'name' => $u['name'], 'school_id' => (int)$u['school_id'], 'role' => role(), 'roles' => sms_roles()]);
        if ($p = pu()) json_out(['kind' => 'platform', 'id' => (int)$p['id'], 'name' => $p['name'], 'type' => $p['type'], 'plan' => $p['plan_code']]);
        $err(401, 'unauthenticated');
    case 'timetable':
        if (!sms_user()) $err(401, 'unauthenticated');
        if (!can('timetable.view')) $err(403, 'forbidden');
        $v = one("SELECT id, name, published_at FROM timetable_versions WHERE school_id=? AND status='published' ORDER BY published_at DESC LIMIT 1", [sid()]);
        if (!$v) json_out(['version' => null, 'entries' => []]);
        $where = 'e.version_id=?'; $args = [$v['id']];
        if (role() === 'teacher') { $where .= ' AND e.teacher_id=?'; $args[] = uid(); }
        elseif (role() === 'parent') { $cls = array_column(all('SELECT DISTINCT class_id FROM students WHERE id IN (' . in_list(parent_child_ids()) . ')', parent_child_ids() ?: [0]), 'class_id'); $where .= ' AND e.class_id IN (' . in_list($cls) . ')'; $args = array_merge($args, $cls ?: [0]); }
        json_out(['version' => $v, 'entries' => all("SELECT e.day, p.name period, p.start_time, p.end_time, c.name class, s.name subject, u.name teacher, r.name room FROM timetable_entries e JOIN periods p ON p.id=e.period_id JOIN classes c ON c.id=e.class_id JOIN subjects s ON s.id=e.subject_id LEFT JOIN users u ON u.id=e.teacher_id LEFT JOIN rooms r ON r.id=e.room_id WHERE $where ORDER BY e.day, p.sort", $args)]);
    case 'notifications':
        [$kind, $id] = sms_user() ? ['sms', uid()] : (pu() ? ['platform', puid()] : [null, 0]);
        if (!$kind) $err(401, 'unauthenticated');
        $limit = max(1, min(100, int_in('limit', 20)));
        $offset = max(0, int_in('offset', 0));
        json_out(['data' => all("SELECT id, title, body, link, read_at, created_at FROM notifications WHERE user_kind=? AND user_id=? ORDER BY id DESC LIMIT $limit OFFSET $offset", [$kind, $id]), 'limit' => $limit, 'offset' => $offset]);
    case 'jobs':
        $limit = max(1, min(50, int_in('limit', 20)));
        $offset = max(0, int_in('offset', 0));
        json_out(['data' => all("SELECT j.id, j.title, j.city, j.subject, j.level, j.employment_type, j.deadline, ip.name institution FROM jobs j JOIN institution_pages ip ON ip.id=j.page_id WHERE j.status='published' AND ip.verification='verified' AND (j.deadline IS NULL OR j.deadline>=CURDATE()) ORDER BY j.featured_until>=CURDATE() DESC, j.created_at DESC LIMIT $limit OFFSET $offset"), 'limit' => $limit, 'offset' => $offset]);
}
$err(404, 'unknown endpoint');
