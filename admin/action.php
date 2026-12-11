<?php
require __DIR__ . '/../inc/bootstrap.php';
$u = require_login();
if ($_SERVER['REQUEST_METHOD'] !== 'POST') redirect('admin/index.php');
csrf_check();

$id = (int)post('id');
$status = post('status');
$back = post('back');
// Only return to a path on our own site
if ($back === '' || $back[0] !== '/' || strpos($back, '//') === 0) $back = url('admin/index.php');

$a = q('SELECT * FROM appointments WHERE id = ?', [$id])->fetch();
if (!$a || (!isset(STATUS_LABELS[$status]) && $status !== 'finish')) redirect($back);
if ($u['role'] === 'barber' && (int)$a['barber_id'] !== (int)$u['barber_id']) {
    http_response_code(403);
    exit('Access denied.');
}

// When restoring a cancelled booking, warn if the slot is already taken
if ($status === 'booked' && $a['status'] === 'cancelled') {
    $clash = q(
        "SELECT 1 FROM appointments WHERE barber_id = ? AND id <> ? AND status IN ('booked','done') AND start_at < ? AND end_at > ? LIMIT 1",
        [$a['barber_id'], $a['id'], $a['end_at'], $a['start_at']]
    )->fetchColumn();
    if ($clash) {
        flash('Another booking already has this slot, so it cannot be restored.', 'err');
        redirect($back);
    }
}

$now = date('Y-m-d H:i:s');
if ($status === 'finish') {
    // "Finished" only for bookings marked "Came"
    if ($a['status'] !== 'done') { flash('First mark the booking as "Came".', 'err'); redirect($back); }
    q('UPDATE appointments SET finished_at = ? WHERE id = ?', [$now, $id]);
    flash('Finished: ' . $a['customer_name'] . ' (' . substr($now, 11, 5) . ')');
    redirect($back);
}
if ($status === 'done') {
    q('UPDATE appointments SET status = ?, arrived_at = COALESCE(arrived_at, ?), finished_at = NULL WHERE id = ?', [$status, $now, $id]);
} elseif ($status === 'booked') {
    q('UPDATE appointments SET status = ?, arrived_at = NULL, finished_at = NULL WHERE id = ?', [$status, $id]);
} else {
    q('UPDATE appointments SET status = ? WHERE id = ?', [$status, $id]);
}
// This booking's notifications are resolved, so mark them read
q('INSERT IGNORE INTO notification_reads (notification_id, user_id) SELECT id, ? FROM notifications WHERE appointment_id = ?', [$u['id'], $id]);
flash('Status updated: ' . STATUS_LABELS[$status]);
redirect($back);
