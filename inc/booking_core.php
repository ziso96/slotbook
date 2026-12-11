<?php
declare(strict_types=1);
/*
 * Booking core: service cart, free-time calculation, creating bookings, sample data.
 */

const MAX_ITEMS_PER_BOOKING = 6; // max services (people) per booking
const SLOT_STEPS = [10, 15, 20, 30, 40, 45, 60, 90];   // slot interval options (min)
const BUFFER_STEPS = [0, 5, 10, 15, 20, 30];          // break-between-customers options (min)

/* ---------- Time helpers ---------- */

function to_min(string $hhmm): int
{
    [$h, $m] = array_map('intval', explode(':', substr($hhmm, 0, 5)));
    return $h * 60 + $m;
}

function from_min(int $m): string
{
    return sprintf('%02d:%02d', intdiv($m, 60), $m % 60);
}

/** <option> list: 06:00 – 23:45, step 15 min */
function time_options(?string $selected, int $step = 15, string $from = '06:00', string $to = '23:45'): string
{
    $sel = $selected ? substr($selected, 0, 5) : '';
    $out = '';
    for ($m = to_min($from); $m <= to_min($to); $m += $step) {
        $t = from_min($m);
        $out .= '<option value="' . $t . '"' . ($t === $sel ? ' selected' : '') . '>' . $t . '</option>';
    }
    return $out;
}

/* ---------- Service cart ---------- */

/** "1:2,3:1" → [1 => 2, 3 => 1] */
function parse_items_param(string $s): array
{
    $out = [];
    foreach (explode(',', $s) as $part) {
        if (preg_match('/^(\d+):(\d+)$/', trim($part), $m)) $out[(int)$m[1]] = (int)$m[2];
    }
    return $out;
}

/**
 * [service_id => count] → cart.
 * @return array{items: array, ids: int[], count: int, duration: int, price: float, summary: string}
 */
function build_cart(array $qtys, bool $onlyActive = true): array
{
    $cart = ['items' => [], 'ids' => [], 'count' => 0, 'duration' => 0, 'price' => 0.0, 'summary' => ''];
    $qtys = array_filter(array_map('intval', $qtys), function ($q) { return $q > 0; });
    if (!$qtys) return $cart;

    $ids = array_map('intval', array_keys($qtys));
    $rows = q(
        'SELECT * FROM services WHERE id IN (' . implode(',', $ids) . ')' . ($onlyActive ? ' AND active = 1' : '') . ' ORDER BY sort, name'
    )->fetchAll();

    $labels = [];
    foreach ($rows as $s) {
        $qty = min(MAX_ITEMS_PER_BOOKING, $qtys[(int)$s['id']]);
        if ($cart['count'] + $qty > MAX_ITEMS_PER_BOOKING) $qty = MAX_ITEMS_PER_BOOKING - $cart['count'];
        if ($qty <= 0) break;
        $cart['items'][] = ['id' => (int)$s['id'], 'name' => $s['name'], 'qty' => $qty, 'price' => (float)$s['price'], 'duration_min' => (int)$s['duration_min']];
        $cart['ids'][] = (int)$s['id'];
        $cart['count'] += $qty;
        $cart['duration'] += (int)$s['duration_min'] * $qty;
        $cart['price'] += (float)$s['price'] * $qty;
        $labels[] = $s['name'] . ($qty > 1 ? ' ×' . $qty : '');
    }
    $cart['summary'] = mb_substr(implode(', ', $labels), 0, 255);
    return $cart;
}

/** Active barbers who offer every service in the cart */
function barbers_for_services(array $ids): array
{
    $ids = array_values(array_unique(array_map('intval', $ids)));
    if (!$ids) return [];
    return q(
        'SELECT b.* FROM barbers b
         WHERE b.active = 1 AND (
           SELECT COUNT(DISTINCT bs.service_id) FROM barber_services bs
           WHERE bs.barber_id = b.id AND bs.service_id IN (' . implode(',', $ids) . ')
         ) = ' . count($ids) . '
         ORDER BY b.sort, b.name'
    )->fetchAll();
}

/* ---------- Free times ---------- */

/**
 * All possible start times for the barber that day and whether each is free or taken.
 * Times in a break or in the past are left out.
 * $ignoreRules: for admins, the booking window and the "at least X min ahead" rules are not applied.
 * $allowPast: for sample data, past times are returned too.
 * @return array<string,bool> ['10:00' => true, '10:30' => false, ...]
 */
function barber_day_slots(int $barberId, int $duration, string $date, bool $ignoreRules = false, int $excludeId = 0, bool $allowPast = false): array
{
    if (!valid_date($date) || $duration <= 0) return [];

    $today = date('Y-m-d');
    if (!$ignoreRules) {
        $last = date('Y-m-d', strtotime('+' . (int)setting('booking_days') . ' days'));
        if ($date < $today || $date > $last) return [];
    }

    $barber = q('SELECT slot_step, buffer_min FROM barbers WHERE id = ?', [$barberId])->fetch();
    if (!$barber) return [];
    $wh = q('SELECT * FROM working_hours WHERE barber_id = ? AND weekday = ?', [$barberId, (int)date('N', strtotime($date))])->fetch();
    if (!$wh) return [];
    $off = time_off_for($barberId, $date);
    if ($off['full']) return [];

    $step = max(5, (int)($barber['slot_step'] ?: setting('slot_step')));
    $buffer = max(0, (int)$barber['buffer_min']);
    $start = to_min($wh['start_time']);
    $end = to_min($wh['end_time']);
    $break = ($wh['break_start'] && $wh['break_end']) ? [to_min($wh['break_start']), to_min($wh['break_end'])] : null;

    $busy = [];
    $rows = q(
        "SELECT start_at, end_at FROM appointments
         WHERE barber_id = ? AND status IN ('booked','done') AND DATE(start_at) = ? AND id <> ?",
        [$barberId, $date, $excludeId]
    )->fetchAll();
    foreach ($rows as $r) {
        $busy[] = [to_min(substr($r['start_at'], 11, 5)), to_min(substr($r['end_at'], 11, 5))];
    }

    $earliest = -1;
    if ($date < $today && !$allowPast) return [];
    if ($date === $today && !$allowPast) {
        $earliest = (int)date('G') * 60 + (int)date('i') + ($ignoreRules ? 0 : (int)setting('min_notice'));
    }

    $slots = [];
    for ($t = $start; $t + $duration <= $end; $t += $step) {
        if ($t < $earliest) continue;
        if ($break && $t < $break[1] && $t + $duration > $break[0]) continue;
        foreach ($off['ranges'] as [$os, $oe]) {
            if ($t < $oe && $t + $duration > $os) continue 2; // hourly time off
        }
        $free = true;
        foreach ($busy as [$bs, $be]) {
            // the break between customers is kept on both sides
            if ($t < $be + $buffer && $t + $duration + $buffer > $bs) { $free = false; break; }
        }
        $slots[from_min($t)] = $free;
    }
    return $slots;
}

/**
 * The barber’s time off that day (one-off, weekly, monthly; whole day or a time range).
 * @return array{full: bool, ranges: array, notes: string[]}
 */
function time_off_for(int $barberId, string $date): array
{
    $res = ['full' => false, 'ranges' => [], 'notes' => []];
    $rows = q(
        'SELECT * FROM time_off WHERE barber_id = ? AND date_from <= ? AND (date_to IS NULL OR date_to >= ?)',
        [$barberId, $date, $date]
    )->fetchAll();
    $ts = strtotime($date);
    foreach ($rows as $r) {
        $from = strtotime($r['date_from']);
        $match = $r['repeat_rule'] === 'weekly' ? date('N', $ts) === date('N', $from)
            : ($r['repeat_rule'] === 'monthly' ? date('j', $ts) === date('j', $from)
            : ($r['date_to'] !== null || $date === $r['date_from']));
        if (!$match) continue;
        if ($r['note']) $res['notes'][] = $r['note'];
        if ($r['time_from'] && $r['time_to']) {
            $res['ranges'][] = [to_min($r['time_from']), to_min($r['time_to'])];
        } else {
            $res['full'] = true;
        }
    }
    return $res;
}

/** Does the barber work that day at all (schedule + full-day time off) */
function barber_works_on(int $barberId, string $date): bool
{
    $wh = q('SELECT 1 FROM working_hours WHERE barber_id = ? AND weekday = ?', [$barberId, (int)date('N', strtotime($date))])->fetchColumn();
    return $wh && !time_off_for($barberId, $date)['full'];
}

/** A readable description of a time-off rule */
function time_off_label(array $r): string
{
    $ts = strtotime($r['date_from']);
    if ($r['repeat_rule'] === 'weekly') {
        $s = 'Every ' . WEEKDAYS[(int)date('N', $ts)];
    } elseif ($r['repeat_rule'] === 'monthly') {
        $s = 'Monthly on day ' . date('j', $ts);
    } else {
        $s = date_az($r['date_from'], false) . ($r['date_to'] && $r['date_to'] !== $r['date_from'] ? ' — ' . date_az($r['date_to'], false) : '');
    }
    $s .= $r['time_from'] && $r['time_to'] ? ', ' . substr($r['time_from'], 0, 5) . '–' . substr($r['time_to'], 0, 5) : ', all day';
    if ($r['repeat_rule'] !== 'none') {
        $s .= ' · from ' . date_az($r['date_from'], false) . ($r['date_to'] ? ' to ' . date_az($r['date_to'], false) : ', no end date');
    }
    return $s;
}

/** Free times only */
function available_slots(int $barberId, int $duration, string $date, bool $ignoreRules = false, int $excludeId = 0): array
{
    return array_keys(array_filter(barber_day_slots($barberId, $duration, $date, $ignoreRules, $excludeId)));
}

/**
 * A merged schedule for several barbers (the"any barber" option):
 * a time counts as free if at least one barber is free.
 */
function merged_day_slots(array $barberIds, int $duration, string $date, bool $ignoreRules = false): array
{
    $all = [];
    foreach ($barberIds as $id) {
        foreach (barber_day_slots((int)$id, $duration, $date, $ignoreRules) as $t => $free) {
            $all[$t] = ($all[$t] ?? false) || $free;
        }
    }
    ksort($all);
    return $all;
}

/** "Any barber": among those free at that time, pick the one with the fewest customers that day */
function pick_free_barber(array $cart, string $date, string $time): int
{
    $candidates = [];
    foreach (barbers_for_services($cart['ids']) as $b) {
        if (in_array($time, available_slots((int)$b['id'], $cart['duration'], $date), true)) {
            $load = (int)q("SELECT COUNT(*) FROM appointments WHERE barber_id = ? AND DATE(start_at) = ? AND status IN ('booked','done')", [$b['id'], $date])->fetchColumn();
            $candidates[] = [$load, (int)$b['sort'], (int)$b['id']];
        }
    }
    if (!$candidates) return 0;
    sort($candidates);
    return $candidates[0][2];
}

/* ---------- Booking ---------- */

/**
 * Creates a booking. To stop two people booking the same time,
 * the barber’s row is locked inside a transaction and the time is checked again.
 * @return array|string  the booking row on success, otherwise an error message
 */
function create_appointment(int $barberId, array $cart, string $date, string $time, string $name, string $phone, string $note, string $source = 'online', bool $force = false)
{
    if (!$cart['items']) return 'Choose at least one service.';

    $pdo = db();
    $pdo->beginTransaction();
    try {
        $barber = q('SELECT * FROM barbers WHERE id = ? AND active = 1 FOR UPDATE', [$barberId])->fetch();
        if (!$barber) { $pdo->rollBack(); return 'Barber not found.'; }

        if (!$force) {
            $ok = array_column(barbers_for_services($cart['ids']), 'id');
            if (!in_array($barberId, array_map('intval', $ok), true)) { $pdo->rollBack(); return 'This barber does not offer all the selected services.'; }
            if (!in_array($time, available_slots($barberId, $cart['duration'], $date, $source === 'admin'), true)) {
                $pdo->rollBack();
                return 'Sorry, this time has just been taken. Choose another time.';
            }
        }
        $id = insert_appointment($barberId, $cart, $date, $time, $name, $phone, $note, $source);
        $pdo->commit();
    } catch (Throwable $ex) {
        if ($pdo->inTransaction()) $pdo->rollBack();
        throw $ex;
    }
    return q('SELECT * FROM appointments WHERE id = ?', [$id])->fetch();
}

/* ---------- Booking code: 000001, 000002 … 999999, 1000000 … ---------- */

function format_booking_code(int $n): string
{
    return str_pad((string)$n, 6, '0', STR_PAD_LEFT); // not truncated past 6 digits: 1000000
}

/**
 * The next sequential code. UPDATE … LAST_INSERT_ID(last + 1) is atomic:
 * even if two bookings arrive at once, the same number is never given twice.
 */
function next_booking_code(): string
{
    q('UPDATE code_counter SET last = LAST_INSERT_ID(last + 1) WHERE id = 1');
    return format_booking_code((int)q('SELECT LAST_INSERT_ID()')->fetchColumn());
}

/** Normalises the code the user typed: "12" → "000012", " 001 234 " → "001234" */
function normalize_booking_code(string $s): string
{
    $d = preg_replace('/\D+/', '', $s);
    return $d === '' ? '' : format_booking_code((int)$d);
}

/** Insert without checks (for create_appointment and sample data) */
function insert_appointment(int $barberId, array $cart, string $date, string $time, string $name, string $phone, string $note, string $source, string $status = 'booked', bool $demo = false): int
{
    $start = $date . ' ' . $time . ':00';
    $end = date('Y-m-d H:i:s', strtotime($start) + $cart['duration'] * 60);
    $code = next_booking_code();

    q(
        'INSERT INTO appointments (code, token, barber_id, service_id, summary, customer_name, customer_phone, note, start_at, end_at, price, status, source, is_demo, arrived_at, finished_at)
         VALUES (?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?)',
        [$code, bin2hex(random_bytes(16)), $barberId, $cart['items'][0]['id'], $cart['summary'], $name, $phone,
         $note !== '' ? $note : null, $start, $end, $cart['price'], $status, $source, $demo ? 1 : 0,
         $status === 'done' ? $start : null, $status === 'done' ? $end : null]
    );
    $id = (int)db()->lastInsertId();
    foreach ($cart['items'] as $it) {
        q('INSERT INTO appointment_items (appointment_id, service_id, qty, price, duration_min) VALUES (?,?,?,?,?)',
          [$id, $it['id'], $it['qty'], $it['price'], $it['duration_min']]);
    }
    return $id;
}

function appointment_full(string $where, array $params): ?array
{
    $r = q(
        "SELECT a.*, b.name AS barber_name, b.phone AS barber_phone,
                COALESCE(a.summary, s.name) AS service_name,
                TIMESTAMPDIFF(MINUTE, a.start_at, a.end_at) AS duration_min
         FROM appointments a JOIN barbers b ON b.id = a.barber_id JOIN services s ON s.id = a.service_id
         WHERE $where LIMIT 1",
        $params
    )->fetch();
    return $r ?: null;
}

function appointment_items(int $appointmentId): array
{
    return q(
        'SELECT i.*, s.name FROM appointment_items i JOIN services s ON s.id = i.service_id WHERE i.appointment_id = ? ORDER BY i.id',
        [$appointmentId]
    )->fetchAll();
}

/* ---------- Sample (demo) data ---------- */

/**
 * Fills active barbers' schedules to about half for the past 7 days and the next $days days.
 * Every created row is marked is_demo = 1 and can be removed with one button.
 * @return int the number of bookings created
 */
function demo_seed(int $days = 7, array $onlyBarbers = []): int
{
    $names = ['Jack', 'James', 'Thomas', 'Oliver', 'Harry', 'Lucas', 'Daniel', 'George', 'Max', 'Sam', 'Henry', 'Alex',
              'Emil', 'Mark', 'Chris', 'Liam', 'Ethan', 'Mason', 'Noah', 'Leo', 'Adam', 'Owen', 'Emma', 'Ryan'];
    $initials = ['M.', 'B.', 'Q.', 'H.', 'K.', 'S.', 'R.', 'N.', 'C.', 'S.'];
    $prefix = ['50', '51', '55', '70', '77', '99', '10'];
    $notes = ['', '', '', '', 'Fade, short on the sides', 'Keep the beard shape', 'I might be a bit late', 'Coming with my son'];

    $services = q('SELECT * FROM services WHERE active = 1 ORDER BY sort')->fetchAll();
    $barbers = q('SELECT * FROM barbers WHERE active = 1' . ($onlyBarbers ? ' AND id IN (' . implode(',', array_map('intval', $onlyBarbers)) . ')' : ''))->fetchAll();
    if (!$services || !$barbers) return 0;

    $created = 0;
    $now = time();
    for ($d = -7; $d <= $days; $d++) {
        $date = date('Y-m-d', strtotime("$d days"));
        foreach ($barbers as $b) {
            $own = array_map('intval', q('SELECT service_id FROM barber_services WHERE barber_id = ?', [$b['id']])->fetchAll(PDO::FETCH_COLUMN));
            $svc = array_values(array_filter($services, function ($s) use ($own) { return in_array((int)$s['id'], $own, true); }));
            if (!$svc) continue;

            $target = mt_rand(45, 70) / 100; // doluluq faizi
            $all = barber_day_slots((int)$b['id'], 15, $date, true, 0, true);
            if (!$all) continue;
            $capacity = count($all) * max(5, (int)($b['slot_step'] ?: setting('slot_step')));
            $usedMin = 0;

            for ($try = 0; $try < 40 && $usedMin < $capacity * $target; $try++) {
                // usually one service, sometimes two people / two services
                $qty = [];
                $first = $svc[array_rand($svc)];
                $qty[(int)$first['id']] = 1;
                if (mt_rand(1, 100) <= 18) {
                    $second = $svc[array_rand($svc)];
                    $qty[(int)$second['id']] = ($qty[(int)$second['id']] ?? 0) + 1;
                }
                $cart = build_cart($qty);
                if (!$cart['items']) continue;

                $free = array_keys(array_filter(barber_day_slots((int)$b['id'], $cart['duration'], $date, true, 0, true)));
                if (!$free) break;
                $time = $free[array_rand($free)];

                $startTs = strtotime("$date $time");
                if ($startTs + $cart['duration'] * 60 < $now) {
                    $r = mt_rand(1, 100);
                    $status = $r <= 84 ? 'done' : ($r <= 92 ? 'no_show' : 'cancelled');
                } else {
                    $status = mt_rand(1, 100) <= 92 ? 'booked' : 'cancelled';
                }
                $name = $names[array_rand($names)] . ' ' . $initials[array_rand($initials)];
                $phone = '+994' . $prefix[array_rand($prefix)] . mt_rand(2000000, 9999999);
                insert_appointment((int)$b['id'], $cart, $date, $time, $name, $phone, $notes[array_rand($notes)],
                    mt_rand(1, 100) <= 75 ? 'online' : 'admin', $status, true);
                $created++;
                if ($status !== 'cancelled') $usedMin += $cart['duration'];
            }
        }
    }
    return $created;
}

function demo_clear(): int
{
    return q('DELETE FROM appointments WHERE is_demo = 1')->rowCount();
}
