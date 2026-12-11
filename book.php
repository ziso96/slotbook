<?php
require __DIR__ . '/inc/bootstrap.php';

if ($_SERVER['REQUEST_METHOD'] !== 'POST') redirect('');
csrf_check();

$qty = [];
foreach ((array)($_POST['qty'] ?? []) as $sid => $n) $qty[(int)$sid] = max(0, min(MAX_ITEMS_PER_BOOKING, (int)$n));

$back = function (string $msg) use ($qty) {
    $_SESSION['old'] = ['qty' => $qty, 'name' => post('name'), 'phone' => post('phone'), 'note' => post('note')];
    flash($msg, 'err');
    redirect('');
};

// Bot protection: if the hidden field is filled
if (post('website') !== '') redirect('');

// Simple rate limit: 3 bookings per session per 10 minutes
$_SESSION['bk_times'] = array_values(array_filter($_SESSION['bk_times'] ?? [], function ($t) { return $t > time() - 600; }));
if (count($_SESSION['bk_times']) >= 3) $back('Too many attempts. Try again a bit later.');

$cart = build_cart($qty);
$barberId = (int)post('barber');
$date = post('date');
$time = post('time');
$name = mb_substr(post('name'), 0, 100);
$phone = normalize_phone(post('phone'));
$note = mb_substr(post('note'), 0, 255);

if (!$cart['items']) $back('Choose at least one service.');
if (!valid_date($date) || !valid_time($time)) $back('Choose a day and time.');
if (mb_strlen($name) < 2) $back('Enter your name.');
if (strlen($phone) < 11 || strlen($phone) > 16) $back('Enter a valid phone number.');

$active = (int)q("SELECT COUNT(*) FROM appointments WHERE customer_phone = ? AND status = 'booked' AND start_at > ?", [$phone, date('Y-m-d H:i:s')])->fetchColumn();
if ($active >= (int)setting('max_active_per_phone')) {
    $back('This number already has ' . $active . ' active booking(s). Cancel the old one to make a new one, or give us a call.');
}

// "Any barber": among those free at that time, pick the one with the fewest customers that day
if ($barberId === 0) {
    $barberId = pick_free_barber($cart, $date, $time);
    if (!$barberId) $back('Sorry, this time has just been taken. Choose another time.');
}

$res = create_appointment($barberId, $cart, $date, $time, $name, $phone, $note);
if (is_string($res)) $back($res);

$_SESSION['bk_times'][] = time();
redirect('booking.php?t=' . $res['token'] . '&new=1');
