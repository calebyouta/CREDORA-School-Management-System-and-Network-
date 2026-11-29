<?php
/** School operations: library, transport, canteen and inventory. Admin & finance manage; owners view. */
require_perm('operations.view');
$a = action();
$sid = sid();
$tab = in_array(get('tab'), ['library', 'transport', 'canteen', 'inventory'], true) ? get('tab') : 'library';
$manage = can('operations.manage');
$studentOpts = fn() => pairs("SELECT st.id, CONCAT(st.last_name, ' ', st.first_name, ' · ', COALESCE(c.name, '')) FROM students st LEFT JOIN classes c ON c.id=st.class_id WHERE st.school_id=? AND st.status='active' ORDER BY c.name, st.last_name", [sid()]);
$routeOpts = fn() => pairs('SELECT id, name FROM transport_routes WHERE school_id=? ORDER BY name', [sid()]);

$books = ['table' => 'library_books', 'title' => 'Library catalogue', 'singular' => 'Book', 'route' => 'sms/operations', 'params' => ['tab' => 'library'], 'perm_manage' => 'operations.manage', 'order' => 'title', 'search' => ['title', 'author', 'isbn', 'category'],
    'fields' => ['title' => ['label' => 'Title', 'required' => true], 'author' => ['label' => 'Author'], 'isbn' => ['label' => 'ISBN', 'col' => 3], 'category' => ['label' => 'Category', 'col' => 3], 'copies' => ['label' => 'Copies', 'type' => 'number', 'min' => 1, 'default' => 1, 'col' => 3, 'step' => 1], 'shelf' => ['label' => 'Shelf', 'col' => 3]],
    'list' => ['title', 'author', 'category', 'copies', 'shelf'],
    'display' => ['copies' => fn($v, $r) => (int)$v - (int) val('SELECT COUNT(*) FROM library_loans WHERE book_id=? AND returned_at IS NULL', [$r['id']]) . ' / ' . (int)$v . ' ' . e(t('available'))]];
$routes = ['table' => 'transport_routes', 'title' => 'Bus routes', 'singular' => 'Route', 'route' => 'sms/operations', 'params' => ['tab' => 'transport'], 'perm_manage' => 'operations.manage', 'order' => 'name',
    'fields' => ['name' => ['label' => 'Route name', 'required' => true], 'vehicle' => ['label' => 'Vehicle / plate'], 'driver_name' => ['label' => 'Driver'], 'driver_phone' => ['label' => 'Driver phone'], 'capacity' => ['label' => 'Seats', 'type' => 'number', 'min' => 1, 'default' => 30, 'step' => 1, 'col' => 3], 'fee' => ['label' => 'Fee per term', 'type' => 'number', 'min' => 0, 'money' => true, 'col' => 3], 'notes' => ['label' => 'Notes', 'col' => 12]],
    'list' => ['name', 'vehicle', 'driver_name', 'driver_phone', 'capacity', 'fee'],
    'display' => ['capacity' => fn($v, $r) => (int) val('SELECT COUNT(*) FROM transport_assignments WHERE route_id=?', [$r['id']]) . ' / ' . (int)$v]];
$stops = ['table' => 'transport_stops', 'title' => 'Stops', 'singular' => 'Stop', 'route' => 'sms/operations', 'params' => ['tab' => 'transport', 'v' => 'stops'], 'perm_manage' => 'operations.manage', 'order' => 'route_id, sort, pickup_time',
    'fields' => ['route_id' => ['label' => 'Route', 'type' => 'select', 'required' => true, 'options' => $routeOpts], 'name' => ['label' => 'Stop', 'required' => true], 'pickup_time' => ['label' => 'Morning pick-up', 'type' => 'time', 'col' => 3], 'dropoff_time' => ['label' => 'Afternoon drop-off', 'type' => 'time', 'col' => 3], 'sort' => ['label' => 'Order', 'type' => 'number', 'default' => 0, 'step' => 1, 'col' => 3]],
    'list' => ['route_id', 'name', 'pickup_time', 'dropoff_time']];
$menus = ['table' => 'canteen_menus', 'title' => 'Menu', 'singular' => 'Meal', 'route' => 'sms/operations', 'params' => ['tab' => 'canteen'], 'perm_manage' => 'operations.manage', 'order' => 'date DESC, meal', 'where' => ['date >= CURDATE() - INTERVAL 7 DAY', []],
    'fields' => ['date' => ['label' => 'Date', 'type' => 'date', 'required' => true, 'col' => 3], 'meal' => ['label' => 'Meal', 'type' => 'select', 'required' => true, 'options' => ['breakfast' => 'Breakfast', 'lunch' => 'Lunch', 'snack' => 'Snack'], 'col' => 3], 'description' => ['label' => 'Dish', 'required' => true], 'price' => ['label' => 'Price', 'type' => 'number', 'min' => 0, 'money' => true, 'col' => 3]],
    'list' => ['date', 'meal', 'description', 'price']];
$plans = ['table' => 'canteen_subscriptions', 'title' => 'Meal plans', 'singular' => 'Meal plan', 'route' => 'sms/operations', 'params' => ['tab' => 'canteen', 'v' => 'plans'], 'perm_manage' => 'operations.manage', 'order' => 'end_date DESC',
    'fields' => ['student_id' => ['label' => 'Student', 'type' => 'select', 'required' => true, 'options' => $studentOpts], 'plan' => ['label' => 'Plan', 'required' => true, 'help' => 'e.g. Lunch Mon–Fri'], 'start_date' => ['label' => 'From', 'type' => 'date', 'required' => true, 'col' => 3], 'end_date' => ['label' => 'To', 'type' => 'date', 'required' => true, 'col' => 3], 'fee' => ['label' => 'Fee', 'type' => 'number', 'min' => 0, 'money' => true, 'col' => 3], 'notes' => ['label' => 'Notes (allergies, diet)', 'col' => 12]],
    'list' => ['student_id', 'plan', 'start_date', 'end_date', 'fee']];
$items = ['table' => 'inventory_items', 'title' => 'Stock', 'singular' => 'Item', 'route' => 'sms/operations', 'params' => ['tab' => 'inventory'], 'perm_manage' => 'operations.manage', 'order' => 'name', 'search' => ['name', 'category', 'location'],
    'fields' => ['name' => ['label' => 'Item', 'required' => true], 'category' => ['label' => 'Category', 'col' => 3], 'unit' => ['label' => 'Unit', 'default' => 'pcs', 'col' => 3], 'quantity' => ['label' => 'Quantity in stock', 'type' => 'number', 'min' => 0, 'default' => 0, 'col' => 3, 'help' => 'Later changes: use stock in / out'], 'min_quantity' => ['label' => 'Alert below', 'type' => 'number', 'min' => 0, 'default' => 0, 'col' => 3], 'location' => ['label' => 'Location'], 'notes' => ['label' => 'Notes']],
    'list' => ['name', 'category', 'quantity', 'location'],
    'display' => ['quantity' => fn($v, $r) => '<span class="' . ((float)$r['min_quantity'] > 0 && (float)$v <= (float)$r['min_quantity'] ? 'text-danger fw-semibold' : '') . '">' . e(rtrim(rtrim(number_format((float)$v, 2, '.', ' '), '0'), '.')) . ' ' . e($r['unit']) . '</span>' . ((float)$r['min_quantity'] > 0 && (float)$v <= (float)$r['min_quantity'] ? ' <span class="badge text-bg-danger">' . e(t('Low')) . '</span>' : '')]];

foreach ([$books, $routes, $stops, $menus, $plans, $items] as $c) crud_post($c);

if (is_post()) {
    csrf_check();
    require_perm('operations.manage');
    switch ($a) {
        case 'issue':
            $b = tfind('library_books', int_in('book'));
            $out = (int) val('SELECT COUNT(*) FROM library_loans WHERE book_id=? AND returned_at IS NULL', [$b['id']]);
            if ($out >= (int)$b['copies']) { flash('error', t('All copies of this book are on loan.')); break; }
            $st = int_in('student') ? tfind('students', int_in('student')) : null;
            $staff = !$st && int_in('staff') ? tfind('users', int_in('staff')) : null;
            if (!$st && !$staff) { flash('error', t('Choose a student or a staff member.')); break; }
            $due = preg_match('/^\d{4}-\d{2}-\d{2}$/', (string)post('due')) ? post('due') : date('Y-m-d', strtotime('+14 days'));
            insert('library_loans', ['school_id' => $sid, 'book_id' => $b['id'], 'student_id' => $st['id'] ?? null, 'user_id' => $staff['id'] ?? null, 'issued_at' => date('Y-m-d'), 'due_at' => $due, 'issued_by' => uid()]);
            flash('success', t('“:b” issued until :d.', ['b' => $b['title'], 'd' => fdate($due)]));
            break;
        case 'return':
            $l = tfind('library_loans', int_in('id'));
            update('library_loans', ['returned_at' => date('Y-m-d')], 'id=?', [$l['id']]);
            flash('success', t('Book returned.'));
            break;
        case 'assign':
            $st = tfind('students', int_in('student'));
            $route = tfind('transport_routes', int_in('route'));
            $stop = int_in('stop') ? tfind('transport_stops', int_in('stop')) : null;
            if ($stop && (int)$stop['route_id'] !== (int)$route['id']) $stop = null;
            if (!val('SELECT 1 FROM transport_assignments WHERE student_id=? AND school_id=?', [$st['id'], $sid]) && (int) val('SELECT COUNT(*) FROM transport_assignments WHERE route_id=?', [$route['id']]) >= (int)$route['capacity']) { flash('error', t('This bus is full.')); break; }
            q('INSERT INTO transport_assignments (school_id, student_id, route_id, stop_id) VALUES (?,?,?,?) ON DUPLICATE KEY UPDATE route_id=VALUES(route_id), stop_id=VALUES(stop_id)', [$sid, $st['id'], $route['id'], $stop['id'] ?? null]);
            notify_guardians((int)$st['id'], t('School bus: :r', ['r' => $route['name']]), ($stop ? t('Stop: :s', ['s' => $stop['name']]) . ($stop['pickup_time'] ? ' · ' . t('pick-up :t', ['t' => substr($stop['pickup_time'], 0, 5)]) : '') : '') . ($route['driver_phone'] ? ' · ' . t('Driver') . ': ' . $route['driver_phone'] : ''), url('sms/dashboard'));
            flash('success', t('Saved.'));
            break;
        case 'unassign':
            q('DELETE FROM transport_assignments WHERE id=? AND school_id=?', [int_in('id'), $sid]);
            break;
        case 'move':
            $it = tfind('inventory_items', int_in('item'));
            $type = in_array(post('type'), ['in', 'out', 'adjust'], true) ? post('type') : 'in';
            $qty = abs((float)post('quantity'));
            if ($qty <= 0 && $type !== 'adjust') { flash('error', t('Enter a quantity.')); break; }
            $new = $type === 'in' ? $it['quantity'] + $qty : ($type === 'out' ? $it['quantity'] - $qty : $qty);
            if ($new < 0) { flash('error', t('Only :q :u in stock.', ['q' => (float)$it['quantity'], 'u' => $it['unit']])); break; }
            tx(function () use ($it, $type, $qty, $new, $sid) {
                insert('inventory_movements', ['school_id' => $sid, 'item_id' => $it['id'], 'type' => $type, 'quantity' => $qty, 'note' => mb_substr((string)post('note'), 0, 255), 'user_id' => uid()]);
                update('inventory_items', ['quantity' => $new], 'id=?', [$it['id']]);
            });
            audit('inventory.' . $type, 'inventory_item', $it['id'], 'success', ['qty' => $qty, 'new' => $new]);
            flash('success', t('Stock updated: :n :u.', ['n' => (float)$new, 'u' => $it['unit']]));
            break;
    }
    redirect(url('sms/operations', ['tab' => $tab]));
}

sms_layout_start(t('School operations'), t('Library, transport, canteen and inventory'));
echo '<ul class="nav nav-pills mb-3 flex-nowrap overflow-auto">';
foreach (['library' => ['book', 'Library'], 'transport' => ['bus-front', 'Transport'], 'canteen' => ['cup-hot', 'Canteen'], 'inventory' => ['box-seam', 'Inventory']] as $k => [$ic, $l]) echo '<li class="nav-item"><a class="nav-link text-nowrap' . ($tab === $k ? ' active' : '') . '" href="' . e(url('sms/operations', ['tab' => $k])) . '"><i class="bi bi-' . $ic . '"></i> ' . e(t($l)) . '</a></li>';
echo '</ul>';
$sub = (string) get('v', '');
$editing = in_array(get('do'), ['new', 'edit'], true);

if ($tab === 'library') {
    $loans = all('SELECT l.*, b.title, st.first_name, st.last_name, c.name cname, u.name staff FROM library_loans l JOIN library_books b ON b.id=l.book_id LEFT JOIN students st ON st.id=l.student_id LEFT JOIN classes c ON c.id=st.class_id LEFT JOIN users u ON u.id=l.user_id WHERE l.school_id=? AND l.returned_at IS NULL ORDER BY l.due_at', [$sid]);
    $overdue = count(array_filter($loans, fn($l) => $l['due_at'] < date('Y-m-d')));
    if (!$editing) echo '<div class="row g-3 mb-3">' . stat_tile(t('Titles'), (int) val('SELECT COUNT(*) FROM library_books WHERE school_id=?', [$sid]), 'book', 'primary') . stat_tile(t('Copies'), (int) val('SELECT COALESCE(SUM(copies),0) FROM library_books WHERE school_id=?', [$sid]), 'collection', 'info') . stat_tile(t('On loan'), count($loans), 'arrow-left-right', 'warning') . stat_tile(t('Overdue'), $overdue, 'alarm', 'danger') . '</div>';
    if ($manage && !$editing) {
        echo '<form method="post" action="' . e(url('sms/operations', ['a' => 'issue', 'tab' => 'library'])) . '" class="card shadow-sm mb-3"><div class="card-body row g-2 align-items-end">' . csrf_field() . '<h2 class="h6 col-12 mb-0">' . e(t('Issue a book')) . '</h2>'
            . '<div class="col-md-4"><label class="form-label small">' . e(t('Book')) . '</label><select class="form-select" name="book" required>' . sel(pairs('SELECT id, title FROM library_books WHERE school_id=? ORDER BY title', [$sid]), null, true, t('Choose…')) . '</select></div>'
            . '<div class="col-md-3"><label class="form-label small">' . e(t('Student')) . '</label><select class="form-select" name="student">' . sel($studentOpts(), null, true, '—') . '</select></div>'
            . '<div class="col-md-2"><label class="form-label small">' . e(t('or staff')) . '</label><select class="form-select" name="staff">' . sel(teachers_list(), null, true, '—') . '</select></div>'
            . '<div class="col-md-2"><label class="form-label small">' . e(t('Due')) . '</label><input class="form-control" type="date" name="due" value="' . date('Y-m-d', strtotime('+14 days')) . '"></div>'
            . '<div class="col-md-1"><button class="btn btn-primary w-100">' . e(t('Issue')) . '</button></div></div></form>';
    }
    if ($loans && !$editing) {
        echo '<div class="card shadow-sm mb-3"><div class="card-body"><h2 class="h6">' . e(t('Books on loan')) . '</h2><div class="table-responsive"><table class="table table-sm align-middle mb-0"><tbody>';
        foreach ($loans as $l) echo '<tr><td><strong>' . e($l['title']) . '</strong></td><td>' . e($l['student_id'] ? $l['last_name'] . ' ' . $l['first_name'] . ' · ' . $l['cname'] : $l['staff']) . '</td><td class="' . ($l['due_at'] < date('Y-m-d') ? 'text-danger fw-semibold' : '') . '">' . e(t('Due :d', ['d' => fdate($l['due_at'])])) . '</td><td class="text-end">' . ($manage ? post_button(url('sms/operations', ['a' => 'return', 'tab' => 'library']), '<i class="bi bi-box-arrow-in-left"></i> ' . e(t('Returned')), 'btn-sm btn-outline-success', '', ['id' => $l['id']]) : '') . '</td></tr>';
        echo '</tbody></table></div></div></div>';
    }
    crud_render($books);
} elseif ($tab === 'transport') {
    echo '<div class="btn-group btn-group-sm mb-3"><a class="btn ' . ($sub === '' ? 'btn-primary' : 'btn-light') . '" href="' . e(url('sms/operations', ['tab' => 'transport'])) . '">' . e(t('Routes & riders')) . '</a><a class="btn ' . ($sub === 'stops' ? 'btn-primary' : 'btn-light') . '" href="' . e(url('sms/operations', ['tab' => 'transport', 'v' => 'stops'])) . '">' . e(t('Stops')) . '</a></div>';
    if ($sub === 'stops') { crud_render($stops); }
    else {
        crud_render($routes);
        if (!$editing) {
            $riders = all('SELECT ta.*, st.first_name, st.last_name, c.name cname, r.name rname, s.name sname, s.pickup_time FROM transport_assignments ta JOIN students st ON st.id=ta.student_id LEFT JOIN classes c ON c.id=st.class_id JOIN transport_routes r ON r.id=ta.route_id LEFT JOIN transport_stops s ON s.id=ta.stop_id WHERE ta.school_id=? ORDER BY r.name, s.sort, s.pickup_time, st.last_name', [$sid]);
            if ($manage) {
                $stopOpts = [];
                foreach (all('SELECT s.id, s.name, r.name rn FROM transport_stops s JOIN transport_routes r ON r.id=s.route_id WHERE s.school_id=? ORDER BY r.name, s.sort', [$sid]) as $s) $stopOpts[$s['id']] = $s['rn'] . ' — ' . $s['name'];
                echo '<form method="post" action="' . e(url('sms/operations', ['a' => 'assign', 'tab' => 'transport'])) . '" class="card shadow-sm mt-3"><div class="card-body row g-2 align-items-end">' . csrf_field() . '<h2 class="h6 col-12 mb-0">' . e(t('Add a rider')) . '</h2>'
                    . '<div class="col-md-4"><label class="form-label small">' . e(t('Student')) . '</label><select class="form-select" name="student" required>' . sel($studentOpts(), null, true, t('Choose…')) . '</select></div>'
                    . '<div class="col-md-3"><label class="form-label small">' . e(t('Route')) . '</label><select class="form-select" name="route" required>' . sel($routeOpts(), null, true, t('Choose…')) . '</select></div>'
                    . '<div class="col-md-3"><label class="form-label small">' . e(t('Stop')) . '</label><select class="form-select" name="stop">' . sel($stopOpts, null, true, '—') . '</select></div><div class="col-md-2"><button class="btn btn-primary w-100">' . e(t('Save')) . '</button></div></div></form>';
            }
            echo '<div class="card shadow-sm mt-3"><div class="card-body"><h2 class="h6">' . e(t('Riders')) . ' <span class="chip">' . count($riders) . '</span></h2>';
            $cur = null;
            foreach ($riders as $x) {
                if ($x['rname'] !== $cur) { echo '<div class="fw-semibold mt-2">' . e($x['rname']) . '</div>'; $cur = $x['rname']; }
                echo '<div class="d-flex gap-2 border-bottom py-1 small"><span>' . e($x['last_name'] . ' ' . $x['first_name']) . ' · ' . e($x['cname']) . '</span><span class="text-muted ms-auto">' . e($x['sname'] ? $x['sname'] . ($x['pickup_time'] ? ' · ' . substr($x['pickup_time'], 0, 5) : '') : '—') . '</span>' . ($manage ? post_button(url('sms/operations', ['a' => 'unassign', 'tab' => 'transport']), '<i class="bi bi-x"></i>', 'btn-sm btn-link text-danger p-0', '', ['id' => $x['id']]) : '') . '</div>';
            }
            if (!$riders) echo empty_state(t('No riders yet.'), 'bus-front');
            echo '</div></div>';
        }
    }
} elseif ($tab === 'canteen') {
    echo '<div class="btn-group btn-group-sm mb-3"><a class="btn ' . ($sub === '' ? 'btn-primary' : 'btn-light') . '" href="' . e(url('sms/operations', ['tab' => 'canteen'])) . '">' . e(t('Menu')) . '</a><a class="btn ' . ($sub === 'plans' ? 'btn-primary' : 'btn-light') . '" href="' . e(url('sms/operations', ['tab' => 'canteen', 'v' => 'plans'])) . '">' . e(t('Meal plans')) . '</a></div>';
    crud_render($sub === 'plans' ? $plans : $menus);
} else {
    if ($manage && !$editing) {
        echo '<form method="post" action="' . e(url('sms/operations', ['a' => 'move', 'tab' => 'inventory'])) . '" class="card shadow-sm mb-3"><div class="card-body row g-2 align-items-end">' . csrf_field() . '<h2 class="h6 col-12 mb-0">' . e(t('Stock in / out')) . '</h2>'
            . '<div class="col-md-4"><label class="form-label small">' . e(t('Item')) . '</label><select class="form-select" name="item" required>' . sel(pairs('SELECT id, CONCAT(name, " (", quantity + 0, " ", unit, ")") FROM inventory_items WHERE school_id=? ORDER BY name', [$sid]), null, true, t('Choose…')) . '</select></div>'
            . '<div class="col-md-2"><label class="form-label small">' . e(t('Movement')) . '</label><select class="form-select" name="type">' . sel(['in' => t('In (received)'), 'out' => t('Out (used / issued)'), 'adjust' => t('Set count')], 'out', false) . '</select></div>'
            . '<div class="col-md-2"><label class="form-label small">' . e(t('Quantity')) . '</label><input class="form-control" type="number" step="any" min="0" name="quantity" required></div>'
            . '<div class="col-md-3"><label class="form-label small">' . e(t('Note')) . '</label><input class="form-control" name="note" placeholder="' . e(t('e.g. Issued to Form 3A')) . '"></div><div class="col-md-1"><button class="btn btn-primary w-100">' . e(t('Save')) . '</button></div></div></form>';
    }
    crud_render($items);
    if (!$editing) {
        $moves = all('SELECT m.*, i.name, i.unit, u.name uname FROM inventory_movements m JOIN inventory_items i ON i.id=m.item_id LEFT JOIN users u ON u.id=m.user_id WHERE m.school_id=? ORDER BY m.id DESC LIMIT 20', [$sid]);
        if ($moves) {
            echo '<div class="card shadow-sm mt-3"><div class="card-body"><h2 class="h6">' . e(t('Recent movements')) . '</h2>';
            foreach ($moves as $m) echo '<div class="d-flex gap-2 border-bottom py-1 small"><span class="badge text-bg-' . ['in' => 'success', 'out' => 'warning', 'adjust' => 'secondary'][$m['type']] . '">' . e(t(['in' => 'In', 'out' => 'Out', 'adjust' => 'Count'][$m['type']])) . '</span><span>' . e($m['name']) . ' · ' . e((float)$m['quantity'] . ' ' . $m['unit']) . ($m['note'] ? ' · ' . e($m['note']) : '') . '</span><span class="ms-auto text-muted">' . e($m['uname']) . ' · ' . e(fdate($m['created_at'], true)) . '</span></div>';
            echo '</div></div>';
        }
    }
}
sms_layout_end();
