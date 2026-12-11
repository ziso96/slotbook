<?php
declare(strict_types=1);
/*
 * Live booking state and panel notifications.
 *
 * States (only for status "booked" or "done" ):
 *   due        : start time reached, but Came / No-show / Cancelled not chosen        → 1st notification (start)
 *   overdue    : the service time is over too, and still no status                  → 2nd notification (end)
 *   progress   — "Came" pressed, service in progress
 *   finish_due — "Came" pressed, service time over, "Finished" not pressed        → notification (finish)
 *   finished   — "Finished" pressed
 */

/** Notifications are created only for bookings in the last 12 hours (no noise for old records) */
const NOTIFY_WINDOW_HOURS = 12;

function appt_state(array $a, ?int $now = null): string
{
    $now = $now ?? time();
    $start = strtotime($a['start_at']);
    $end = strtotime($a['end_at']);
    if ($a['status'] === 'booked') {
        if ($now >= $end) return 'overdue';
        if ($now >= $start) return 'due';
        return '';
    }
    if ($a['status'] === 'done') {
        if (!empty($a['finished_at'])) return 'finished';
        return $now >= $end ? 'finish_due' : 'progress';
    }
    return '';
}

const STATE_LABELS = [
    'due'        => 'Time to start: choose a status',
    'overdue'    => 'Time is up: no status chosen',
    'progress'   => 'In progress',
    'finish_due' => 'Time is up: press "Finished"',
    'finished'   => 'Finished',
];

/**
 * Creates notifications for bookings whose time has come. Safe to call repeatedly
 * (one notification per booking + type: a UNIQUE key).
 */
function notify_tick(): void
{
    static $ran = false;
    if ($ran) return;
    $ran = true;

    $now = date('Y-m-d H:i:s');
    $from = date('Y-m-d H:i:s', time() - NOTIFY_WINDOW_HOURS * 3600);
    q("INSERT IGNORE INTO notifications (appointment_id, barber_id, type, created_at)
       SELECT id, barber_id, 'start', ? FROM appointments
       WHERE status = 'booked' AND start_at <= ? AND start_at >= ?", [$now, $now, $from]);
    q("INSERT IGNORE INTO notifications (appointment_id, barber_id, type, created_at)
       SELECT id, barber_id, 'end', ? FROM appointments
       WHERE status = 'booked' AND end_at <= ? AND end_at >= ?", [$now, $now, $from]);
    q("INSERT IGNORE INTO notifications (appointment_id, barber_id, type, created_at)
       SELECT id, barber_id, 'finish', ? FROM appointments
       WHERE status = 'done' AND finished_at IS NULL AND end_at <= ? AND end_at >= ?", [$now, $now, $from]);
}

/** The user's notifications: admins see all, barbers only their own */
function notifications_for(array $u, int $limit = 30): array
{
    $where = $u['role'] === 'barber' ? 'n.barber_id = ' . (int)$u['barber_id'] : '1=1';
    $rows = q(
        "SELECT n.*, a.customer_name, a.start_at, a.end_at, a.status, a.finished_at, a.code,
                COALESCE(a.summary, s.name) AS service_name, b.name AS barber_name,
                (r.user_id IS NOT NULL) AS is_read
         FROM notifications n
         JOIN appointments a ON a.id = n.appointment_id
         JOIN services s ON s.id = a.service_id
         JOIN barbers b ON b.id = n.barber_id
         LEFT JOIN notification_reads r ON r.notification_id = n.id AND r.user_id = ?
         WHERE $where
         ORDER BY n.id DESC LIMIT " . (int)$limit,
        [$u['id']]
    )->fetchAll();

    $out = [];
    foreach ($rows as $r) {
        $t = substr($r['start_at'], 11, 5);
        $dur = (int)round((strtotime($r['end_at']) - strtotime($r['start_at'])) / 60);
        if ($r['type'] === 'start') {
            $title = 'Time to start: ' . $r['customer_name'];
            $text = "$t — {$r['service_name']} ({$r['barber_name']}). Came, No-show or Cancelled has not been chosen.";
            $resolved = $r['status'] !== 'booked';
        } elseif ($r['type'] === 'end') {
            $title = 'Time is up: ' . $r['customer_name'];
            $text = "{$r['service_name']}: $dur minutes have passed ({$r['barber_name']}), but there is still no status.";
            $resolved = $r['status'] !== 'booked';
        } else {
            $title = 'Finished? ' . $r['customer_name'];
            $text = "{$r['service_name']} time ($dur min) is up ({$r['barber_name']}). Press \"Finished\".";
            $resolved = $r['status'] !== 'done' || $r['finished_at'];
        }
        $out[] = [
            'id' => (int)$r['id'], 'type' => $r['type'], 'title' => $title, 'text' => $text,
            'time' => substr($r['created_at'], 11, 5), 'date' => substr($r['start_at'], 0, 10),
            'read' => (bool)$r['is_read'], 'resolved' => (bool)$resolved,
        ];
    }
    return $out;
}

function notifications_unread(array $u): int
{
    $where = $u['role'] === 'barber' ? 'n.barber_id = ' . (int)$u['barber_id'] : '1=1';
    return (int)q(
        "SELECT COUNT(*) FROM notifications n
         LEFT JOIN notification_reads r ON r.notification_id = n.id AND r.user_id = ?
         WHERE r.user_id IS NULL AND $where",
        [$u['id']]
    )->fetchColumn();
}

function notifications_mark_read(array $u, ?int $id = null): void
{
    $where = $u['role'] === 'barber' ? 'barber_id = ' . (int)$u['barber_id'] : '1=1';
    if ($id) $where .= ' AND id = ' . (int)$id;
    q("INSERT IGNORE INTO notification_reads (notification_id, user_id) SELECT id, ? FROM notifications WHERE $where", [$u['id']]);
}
