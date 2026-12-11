<?php
/*
 * GET ?items=1:2,3:1&barber=ID|0            -> {"days": {"2026-11-24": {"free": 12, "total": 30}, ...}, "duration": 80}
 * GET ?items=1:2,3:1&barber=ID|0&date=Y-m-d -> {"slots": [{"t": "10:00", "free": true}, ...], "duration": 80}
 * items: service:count pairs (several people / several services). The old ?service=ID is still accepted.
 * barber=0 — "any barber": a time counts as free if at least one matching barber is free.
 * admin=1 (signed-in users only): the minimum notice rule is not applied.
 */
require __DIR__ . '/../inc/bootstrap.php';
header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store');

$admin = get('admin') === '1' && current_user() !== null;
$qty = get('items') !== '' ? parse_items_param(get('items')) : [(int)get('service') => 1];
$cart = build_cart($qty, !$admin);
if (!$cart['items']) {
    echo json_encode(['error' => 'Choose a service']);
    exit;
}

$barberId = (int)get('barber');
$ids = $barberId > 0 ? [$barberId] : array_map(function ($b) { return (int)$b['id']; }, barbers_for_services($cart['ids']));
$date = get('date');

if ($date !== '') {
    $slots = [];
    $works = false;
    if (valid_date($date)) {
        foreach (merged_day_slots($ids, $cart['duration'], $date, $admin) as $t => $free) {
            $slots[] = ['t' => $t, 'free' => $free];
        }
        foreach ($ids as $id) if (barber_works_on($id, $date)) { $works = true; break; }
    }
    echo json_encode(['slots' => $slots, 'duration' => $cart['duration'], 'status' => !$works ? 'off' : 'open']);
    exit;
}

$days = [];
for ($i = 0, $n = (int)setting('booking_days'); $i <= $n; $i++) {
    $d = date('Y-m-d', strtotime("+$i days"));
    $all = merged_day_slots($ids, $cart['duration'], $d, $admin);
    $free = count(array_filter($all));
    $works = false;
    foreach ($ids as $id) if (barber_works_on($id, $d)) { $works = true; break; }
    // off: a day off (not a working day, or a full-day time off)
    // full: a working day with no free times left
    $days[$d] = ['free' => $free, 'total' => count($all), 'status' => !$works ? 'off' : ($free ? 'open' : 'full')];
}
echo json_encode(['days' => $days, 'duration' => $cart['duration']]);
