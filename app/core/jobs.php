<?php
/**
 * Scheduled jobs: meeting reminders, overdue library books, low stock.
 * Run hourly by the background alert worker (no server cron needed) or by `php cron.php`.
 */

/** Run the jobs if they have not run in the last hour. */
function scheduled_jobs_maybe(): void
{
    $stamp = EDV_ROOT . '/storage/logs/.jobs_last_run';
    if (is_file($stamp) && filemtime($stamp) > time() - 3600) return;
    @touch($stamp);
    scheduled_jobs();
}

function scheduled_jobs(): array
{
    $done = [];
    // Parent–teacher meetings: remind both sides the day before
    foreach (all("SELECT b.*, s.starts_at, s.teacher_id, s.mode, s.location, s.school_id sid2, st.first_name, st.last_name, u.name tname
                  FROM meeting_bookings b JOIN meeting_slots s ON s.id=b.slot_id JOIN students st ON st.id=b.student_id JOIN users u ON u.id=s.teacher_id
                  WHERE b.status='booked' AND b.reminded=0 AND s.status='open' AND s.starts_at BETWEEN NOW() AND NOW() + INTERVAL 24 HOUR") as $b) {
        $when = fdate($b['starts_at'], true);
        $where = $b['mode'] === 'in_person' ? ($b['location'] ?: t('at school')) : t(ucfirst(str_replace('_', ' ', $b['mode'])));
        notify('sms', (int)$b['parent_id'], t('Reminder: meeting with :t', ['t' => $b['tname']]), $when . ' · ' . $where . ' · ' . $b['first_name'] . ' ' . $b['last_name'], url('sms/meetings'), ['sms']);
        notify('sms', (int)$b['teacher_id'], t('Reminder: parent meeting'), $when . ' · ' . $b['first_name'] . ' ' . $b['last_name'], url('sms/meetings'));
        update('meeting_bookings', ['reminded' => 1], 'id=?', [$b['id']]);
        $done[] = 'meeting ' . $b['id'];
    }
    // Library: tell parents once when a book is overdue
    foreach (all("SELECT l.*, b.title, st.first_name FROM library_loans l JOIN library_books b ON b.id=l.book_id LEFT JOIN students st ON st.id=l.student_id
                  WHERE l.returned_at IS NULL AND l.reminded=0 AND l.due_at < CURDATE()") as $l) {
        if ($l['student_id']) notify_guardians((int)$l['student_id'], t('Library book overdue'), t(':n has not returned “:b” (due :d).', ['n' => $l['first_name'], 'b' => $l['title'], 'd' => fdate($l['due_at'])]), url('sms/dashboard'), ['sms']);
        elseif ($l['user_id']) notify('sms', (int)$l['user_id'], t('Library book overdue'), t('“:b” was due :d.', ['b' => $l['title'], 'd' => fdate($l['due_at'])]), url('sms/operations', ['tab' => 'library']));
        update('library_loans', ['reminded' => 1], 'id=?', [$l['id']]);
        $done[] = 'loan ' . $l['id'];
    }
    // Inventory: one low-stock summary per school per day
    $flag = EDV_ROOT . '/storage/logs/.stock_' . date('Ymd');
    if (!is_file($flag)) {
        @touch($flag);
        foreach (all('SELECT school_id, COUNT(*) n, GROUP_CONCAT(name ORDER BY name SEPARATOR ", ") names FROM inventory_items WHERE min_quantity > 0 AND quantity <= min_quantity GROUP BY school_id') as $s) {
            $admins = array_column(all("SELECT u.id FROM users u JOIN user_roles r ON r.user_id=u.id AND r.role='admin' WHERE u.school_id=? AND u.status='active'", [$s['school_id']]), 'id');
            notify_many('sms', $admins, t('Low stock: :n item(s)', ['n' => $s['n']]), mb_strimwidth($s['names'], 0, 200, '…'), url('sms/operations', ['tab' => 'inventory']));
            $done[] = 'stock ' . $s['school_id'];
        }
    }
    return $done;
}
