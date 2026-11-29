<?php
/** Audit log viewer (SMS-FR-112, SRS 14.4). */
require_perm('audit.view');
$sid = sid();
$where = 'a.school_id=?';
$args = [$sid];
if ($q = get('q')) { $where .= ' AND (a.action LIKE ? OR a.target_type LIKE ? OR a.target_id=?)'; array_push($args, "%$q%", "%$q%", $q); }
if (in_array(get('outcome'), ['success', 'denied', 'failure'], true)) { $where .= ' AND a.outcome=?'; $args[] = get('outcome'); }
if ($from = get('from')) { $where .= ' AND a.created_at >= ?'; $args[] = $from; }
[$off, $lim, $page] = pager(50);
$total = (int) val("SELECT COUNT(*) FROM audit_logs a WHERE $where", $args);
$rows = all("SELECT a.*, u.name FROM audit_logs a LEFT JOIN users u ON u.id=a.actor_id AND a.actor_kind='sms' WHERE $where ORDER BY a.id DESC LIMIT $lim OFFSET $off", $args);
if (get('export')) {
    audit('export.audit', 'audit_logs', null);
    csv_download('audit.csv', [t('Time'), t('Actor'), t('Action'), t('Target'), t('Outcome'), t('IP'), t('Details')], array_map(fn($r) => [$r['created_at'], $r['name'] ?? $r['actor_kind'], $r['action'], $r['target_type'] . ' ' . $r['target_id'], $r['outcome'], $r['ip'], $r['details']], all("SELECT a.*, u.name FROM audit_logs a LEFT JOIN users u ON u.id=a.actor_id AND a.actor_kind='sms' WHERE $where ORDER BY a.id DESC LIMIT 5000", $args)));
}
sms_layout_start(t('Audit'), $total . ' ' . t('events'));
echo '<form class="d-flex flex-wrap gap-2 mb-3" action="index.php"><input type="hidden" name="r" value="sms/audit"><input class="form-control form-control-sm w-auto" name="q" value="' . e(get('q', '')) . '" placeholder="' . e(t('Action, target or id')) . '"><select class="form-select form-select-sm w-auto" name="outcome">' . sel(['success' => t('Success'), 'denied' => t('Denied'), 'failure' => t('Failure')], get('outcome', ''), true, t('Any outcome')) . '</select><input class="form-control form-control-sm w-auto" type="date" name="from" value="' . e(get('from', '')) . '"><button class="btn btn-sm btn-outline-primary">' . e(t('Filter')) . '</button><button class="btn btn-sm btn-light" name="export" value="1"><i class="bi bi-download"></i> CSV</button></form>';
echo '<div class="card shadow-sm"><div class="table-responsive"><table class="table table-sm align-middle mb-0 small"><thead><tr><th>' . e(t('Time')) . '</th><th>' . e(t('Actor')) . '</th><th>' . e(t('Action')) . '</th><th>' . e(t('Target')) . '</th><th>' . e(t('Outcome')) . '</th><th>' . e(t('Details')) . '</th></tr></thead><tbody>';
foreach ($rows as $r) echo '<tr><td class="text-nowrap">' . e(fdate($r['created_at'], true)) . '</td><td>' . e($r['name'] ?? t(ucfirst($r['actor_kind']))) . '<div class="x-small text-muted">' . e($r['ip']) . '</div></td><td><code>' . e($r['action']) . '</code></td><td>' . e($r['target_type']) . ' ' . e($r['target_id']) . '</td><td>' . badge($r['outcome'] === 'success' ? 'ok' : ($r['outcome'] === 'denied' ? 'rejected' : 'failed')) . '</td><td class="text-truncate" style="max-width:320px" title="' . e($r['details']) . '">' . e($r['details']) . '</td></tr>';
echo '</tbody></table></div></div>' . pager_links($total, $lim, $page);
sms_layout_end();
