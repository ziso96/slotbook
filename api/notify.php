<?php
/*
 * Panel notifications (signed-in users only).
 * GET              -> {"unread": 3, "items": [...], "last_id": 42}  (also creates new notifications)
 * POST action=read [id=N] -> mark all / one as read
 */
require __DIR__ . '/../inc/bootstrap.php';
header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store');

$u = current_user();
if (!$u) {
    http_response_code(401);
    echo json_encode(['error' => 'login']);
    exit;
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_check();
    if (post('action') === 'read') notifications_mark_read($u, (int)post('id') ?: null);
}

notify_tick();
$items = notifications_for($u);
echo json_encode([
    'unread'  => notifications_unread($u),
    'items'   => $items,
    'last_id' => $items ? $items[0]['id'] : 0,
], JSON_UNESCAPED_UNICODE);
