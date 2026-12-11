<?php
/*
 * Send an improvement suggestion (from the site or the panel). Suggestions land in the admin panel (Panel → Suggestions).
 * POST: _csrf, message, name?, role (customer|barber|other), contact?, website (bot trap, must be empty)
 */
require __DIR__ . '/../inc/bootstrap.php';
header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store');

$fail = function (string $msg, int $code = 400) {
    http_response_code($code);
    echo json_encode(['ok' => false, 'error' => $msg], JSON_UNESCAPED_UNICODE);
    exit;
};

if ($_SERVER['REQUEST_METHOD'] !== 'POST') $fail('POST only.', 405);
if (!hash_equals($_SESSION['csrf'] ?? '', (string)($_POST['_csrf'] ?? ''))) $fail('Session expired. Reload the page.');
if (post('website') !== '') { echo json_encode(['ok' => true]); exit; } // bot

// Rate limit: 3 suggestions per session per hour
$_SESSION['fb_times'] = array_values(array_filter($_SESSION['fb_times'] ?? [], function ($t) { return $t > time() - 3600; }));
if (count($_SESSION['fb_times']) >= 3) $fail('You sent too many suggestions. Try again a bit later.', 429);

$message = trim(mb_substr(post('message'), 0, 2000));
if (mb_strlen($message) < 5) $fail('Please describe your suggestion in a bit more detail (at least 5 characters).');
$role = in_array(post('role'), ['customer', 'barber', 'other'], true) ? post('role') : 'customer';
$u = current_user();

q('INSERT INTO feedback (name, role, contact, message, source, user_id, created_at) VALUES (?,?,?,?,?,?,?)', [
    mb_substr(post('name'), 0, 100) ?: null,
    $role,
    mb_substr(post('contact'), 0, 100) ?: null,
    $message,
    $u ? 'panel' : 'site',
    $u ? (int)$u['id'] : null,
    date('Y-m-d H:i:s'),
]);
$_SESSION['fb_times'][] = time();
echo json_encode(['ok' => true], JSON_UNESCAPED_UNICODE);
