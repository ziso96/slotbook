<?php
declare(strict_types=1);
require_once __DIR__ . '/version.php';

/* ---------- Baza ---------- */

function db(): PDO
{
    static $pdo = null;
    if ($pdo === null) {
        $c = $GLOBALS['config']['db'];
        $dsn = sprintf('mysql:host=%s;port=%d;dbname=%s;charset=utf8mb4', $c['host'], (int)$c['port'], $c['name']);
        $pdo = new PDO($dsn, $c['user'], $c['pass'], [
            PDO::ATTR_ERRMODE            => PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
            PDO::ATTR_EMULATE_PREPARES   => false,
        ]);
    }
    return $pdo;
}

function q(string $sql, array $params = []): PDOStatement
{
    $st = db()->prepare($sql);
    $st->execute($params);
    return $st;
}

/* ---------- Settings ---------- */

const SETTING_DEFAULTS = [
    'shop_name'    => 'Shop',
    'shop_tagline' => '',
    'shop_address' => '',
    'shop_phone'   => '',
    'shop_instagram' => '',
    'map_link'     => '',
    'accent'       => '#b3322a',
    'currency'     => '₼',
    'slot_step'    => '15',   // minutes
    'booking_days' => '21',   // how many days ahead bookings are allowed
    'min_notice'   => '60',   // minimum notice in minutes
    'cancel_hours' => '2',    // hours before the booking until which customers can cancel
    'max_active_per_phone' => '2',
    'booking_note' => '',     // note shown on the booking page
    'show_prices'  => '1',    // show prices to customers
    'logo_font'    => 'kaushan',
];

function setting(string $key): string
{
    static $cache = null;
    if ($cache === null) {
        $cache = [];
        foreach (q('SELECT `key`, `value` FROM settings')->fetchAll() as $r) {
            $cache[$r['key']] = (string)$r['value'];
        }
    }
    return $cache[$key] ?? (SETTING_DEFAULTS[$key] ?? '');
}

function save_setting(string $key, string $value): void
{
    q('INSERT INTO settings (`key`,`value`) VALUES (?,?) ON DUPLICATE KEY UPDATE `value`=VALUES(`value`)', [$key, $value]);
}

/* ---------- Helpers ---------- */

function e($s): string
{
    return htmlspecialchars((string)$s, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}

function url(string $path = ''): string
{
    $base = rtrim($GLOBALS['config']['base_url'] ?? '', '/');
    return $base . '/' . ltrim($path, '/');
}

function redirect(string $path): void
{
    // "/..." is already a full path (e.g. REQUEST_URI); others are relative to the site base
    header('Location: ' . (preg_match('~^(https?://|/)~', $path) ? $path : url($path)));
    exit;
}

function money($v): string
{
    $n = (float)$v;
    $s = (floor($n) == $n) ? number_format($n, 0, '.', ' ') : number_format($n, 2, '.', ' ');
    return $s . ' ' . setting('currency');
}

function flash(?string $msg = null, string $type = 'ok')
{
    if ($msg !== null) {
        $_SESSION['flash'][] = [$type, $msg];
        return null;
    }
    $all = $_SESSION['flash'] ?? [];
    unset($_SESSION['flash']);
    return $all;
}

function render_flash(): string
{
    $out = '';
    foreach (flash() as [$type, $msg]) {
        $out .= '<div class="alert alert-' . e($type) . '">' . e($msg) . '</div>';
    }
    return $out;
}

function post(string $k, string $default = ''): string
{
    return isset($_POST[$k]) && is_string($_POST[$k]) ? trim($_POST[$k]) : $default;
}

function get(string $k, string $default = ''): string
{
    return isset($_GET[$k]) && is_string($_GET[$k]) ? trim($_GET[$k]) : $default;
}

function normalize_phone(string $p): string
{
    $d = preg_replace('/\D+/', '', $p);
    if ($d === '') return '';
    if (strlen($d) === 9) $d = '994' . $d;             // 501234567
    if (strlen($d) === 10 && $d[0] === '0') $d = '994' . substr($d, 1); // 0501234567
    return '+' . $d;
}

function format_phone(string $p): string
{
    // +994501234567 -> +994 50 123 45 67
    if (preg_match('/^\+994(\d{2})(\d{3})(\d{2})(\d{2})$/', $p, $m)) {
        return "+994 {$m[1]} {$m[2]} {$m[3]} {$m[4]}";
    }
    return $p;
}

function whatsapp_link(string $phone, string $text = ''): string
{
    $d = preg_replace('/\D+/', '', $phone);
    return 'https://wa.me/' . $d . ($text !== '' ? '?text=' . rawurlencode($text) : '');
}

function random_code(int $len = 6): string
{
    $alphabet = 'ABCDEFGHJKLMNPQRSTUVWXYZ23456789'; // no confusable characters (0/O, 1/I)
    $s = '';
    for ($i = 0; $i < $len; $i++) {
        $s .= $alphabet[random_int(0, strlen($alphabet) - 1)];
    }
    return $s;
}

const WEEKDAYS = [1 => 'Monday', 2 => 'Tuesday', 3 => 'Wednesday', 4 => 'Thursday', 5 => 'Friday', 6 => 'Saturday', 7 => 'Sunday'];
const WEEKDAYS_SHORT = [1 => 'Mon', 2 => 'Tue', 3 => 'Wed', 4 => 'Thu', 5 => 'Fri', 6 => 'Sat', 7 => 'Sun'];
const MONTHS = [1 => 'January', 'February', 'March', 'April', 'May', 'June', 'July', 'August', 'September', 'October', 'November', 'December'];

/** Status tabs: [key => [label, count]]; $base: the tab link's other parameters */
function status_tabs(array $counts, string $current, array $base): string
{
    $tabs = ['' => 'All'] + STATUS_LABELS;
    $out = '<nav class="tabs" aria-label="Status">';
    foreach ($tabs as $k => $label) {
        $n = $k === '' ? array_sum($counts) : ($counts[$k] ?? 0);
        $href = '?' . http_build_query(array_filter($base + ['status' => $k], function ($v) { return $v !== '' && $v !== null; }));
        $out .= '<a href="' . e($href) . '" class="tab tab-' . ($k ?: 'all') . ($current === $k ? ' is-active' : '') . '"'
              . ($current === $k ? ' aria-current="page"' : '') . '>'
              . e($label) . ' <span class="tab-n">' . (int)$n . '</span></a>';
    }
    return $out . '</nav>';
}

/** Pagination: ‹ 1 … 4 5 [6] 7 8 … 20 › */
function pager(int $page, int $pages, array $base): string
{
    if ($pages <= 1) return '';
    $link = function (int $p, string $label, string $cls = '', string $aria = '') use ($base) {
        $href = '?' . http_build_query(array_filter($base + ['page' => $p > 1 ? $p : null], function ($v) { return $v !== '' && $v !== null; }));
        return '<a class="pg ' . $cls . '" href="' . e($href) . '"' . ($aria ? ' aria-label="' . e($aria) . '"' : '') . '>' . $label . '</a>';
    };
    $out = '<nav class="pager" aria-label="Pages">';
    $out .= $page > 1 ? $link($page - 1, icon('chev-left', 18), 'pg-arrow', 'Previous page') : '<span class="pg pg-arrow is-dis">' . icon('chev-left', 18) . '</span>';
    $nums = array_unique(array_filter([1, 2, $page - 1, $page, $page + 1, $pages - 1, $pages], function ($n) use ($pages) { return $n >= 1 && $n <= $pages; }));
    sort($nums);
    $prev = 0;
    foreach ($nums as $n) {
        if ($n - $prev > 1) $out .= '<span class="pg pg-gap">…</span>';
        $out .= $n === $page ? '<span class="pg is-cur" aria-current="page">' . $n . '</span>' : $link($n, (string)$n);
        $prev = $n;
    }
    $out .= $page < $pages ? $link($page + 1, icon('chev-right', 18), 'pg-arrow', 'Next page') : '<span class="pg pg-arrow is-dis">' . icon('chev-right', 18) . '</span>';
    return $out . '</nav>';
}

/** Small SVG icons */
function icon(string $name, int $size = 18): string
{
    $paths = [
        'chev-left'  => '<path d="M15 18l-6-6 6-6"/>',
        'chev-right' => '<path d="M9 18l6-6-6-6"/>',
        'search'     => '<circle cx="11" cy="11" r="7"/><path d="M20 20l-3.5-3.5"/>',
        'plus'       => '<path d="M12 5v14M5 12h14"/>',
        'today'      => '<rect x="3" y="5" width="18" height="16" rx="2"/><path d="M3 10h18M8 3v4M16 3v4"/><circle cx="12" cy="15" r="1.6" fill="currentColor"/>',
        'menu'       => '<path d="M4 7h16M4 12h16M4 17h16"/>',
        'filter'     => '<path d="M4 5h16l-6 8v5l-4 2v-7z"/>',
        'edit'       => '<path d="M4 20h4L19 9l-4-4L4 16v4z"/><path d="M13.5 6.5l4 4"/>',
        'trash'      => '<path d="M4 7h16M10 11v6M14 11v6M6 7l1 13h10l1-13M9 7V4h6v3"/>',
        'check'      => '<path d="M5 12l5 5 9-10"/>',
        'x'          => '<path d="M6 6l12 12M18 6L6 18"/>',
        'clock'      => '<circle cx="12" cy="12" r="9"/><path d="M12 7v5l3 2"/>',
        'user'       => '<circle cx="12" cy="8" r="4"/><path d="M4 21c0-4 4-6 8-6s8 2 8 6"/>',
        'phone'      => '<path d="M5 4h4l2 5-2.5 1.5a11 11 0 0 0 5 5L15 13l5 2v4a2 2 0 0 1-2 2A16 16 0 0 1 3 6a2 2 0 0 1 2-2"/>',
        'scissors'   => '<circle cx="6" cy="6" r="3"/><circle cx="6" cy="18" r="3"/><path d="M8.1 8.1L20 20M8.1 15.9L20 4"/>',
        'note'       => '<path d="M5 4h14v16H5z"/><path d="M9 9h6M9 13h6M9 17h3"/>',
        'pin'        => '<path d="M12 21s-7-6.3-7-12a7 7 0 0 1 14 0c0 5.7-7 12-7 12z"/><circle cx="12" cy="9" r="2.5"/>',
        'cal'        => '<rect x="3" y="5" width="18" height="16" rx="2"/><path d="M3 10h18M8 3v4M16 3v4"/>',
        'lock'       => '<rect x="4" y="11" width="16" height="10" rx="2"/><path d="M8 11V7a4 4 0 0 1 8 0v4"/>',
        'arrow-right'=> '<path d="M5 12h14M13 6l6 6-6 6"/>',
        'logout'     => '<path d="M15 4h3a2 2 0 0 1 2 2v12a2 2 0 0 1-2 2h-3"/><path d="M10 17l-5-5 5-5M5 12h11"/>',
        'bulb'       => '<path d="M9 18h6M10 21h4"/><path d="M12 3a6 6 0 0 0-3.5 10.9c.6.5 1 1.2 1 2.1h5c0-.9.4-1.6 1-2.1A6 6 0 0 0 12 3z"/>',
        'send'       => '<path d="M21 3L10 14"/><path d="M21 3l-7 18-4-7-7-4z"/>',
        'inbox'      => '<path d="M3 13h5l2 3h4l2-3h5"/><path d="M5 5h14l2 8v6H3v-6z"/>',
        'shield'     => '<path d="M12 3l8 3v6c0 5-3.5 8-8 9-4.5-1-8-4-8-9V6z"/><path d="M9 12l2 2 4-4"/>',
        'tag'        => '<path d="M3 12V4h8l10 10-8 8z"/><circle cx="7.5" cy="8.5" r="1.5"/>',
    ];
    return '<svg class="ico" viewBox="0 0 24 24" width="' . $size . '" height="' . $size . '" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">' . ($paths[$name] ?? '') . '</svg>';
}

/** Status order: upcoming on top, then came, no-show, cancelled */
const STATUS_ORDER_SQL = "FIELD(a.status, 'booked', 'done', 'no_show', 'cancelled')";

const STATUS_LABELS = [
    'booked'    => 'Upcoming',
    'done'      => 'Came',
    'no_show'   => 'No-show',
    'cancelled' => 'Cancelled',
];

function date_az(string $ymd, bool $withWeekday = true): string
{
    $t = strtotime($ymd);
    $s = (int)date('j', $t) . ' ' . MONTHS[(int)date('n', $t)];
    if ((int)date('Y', $t) !== (int)date('Y')) $s .= ' ' . date('Y', $t);
    return $withWeekday ? $s . ', ' . WEEKDAYS[(int)date('N', $t)] : $s;
}

function valid_date(string $d): bool
{
    $dt = DateTime::createFromFormat('Y-m-d', $d);
    return $dt && $dt->format('Y-m-d') === $d;
}

function valid_time(string $t): bool
{
    return (bool)preg_match('/^([01]\d|2[0-3]):[0-5]\d$/', $t);
}

/* ---------- CSRF ---------- */

function csrf_token(): string
{
    if (empty($_SESSION['csrf'])) $_SESSION['csrf'] = bin2hex(random_bytes(16));
    return $_SESSION['csrf'];
}

function csrf_field(): string
{
    return '<input type="hidden" name="_csrf" value="' . e(csrf_token()) . '">';
}

function csrf_check(): void
{
    if (!hash_equals($_SESSION['csrf'] ?? '', (string)($_POST['_csrf'] ?? ''))) {
        http_response_code(400);
        exit('Session expired. Reload the page and try again.');
    }
}

/* ---------- Sign-in ---------- */

function current_user(): ?array
{
    static $u = false;
    if ($u === false) {
        $u = null;
        if (!empty($_SESSION['uid'])) {
            $u = q('SELECT id, username, role, barber_id FROM users WHERE id = ?', [$_SESSION['uid']])->fetch() ?: null;
        }
    }
    return $u;
}

function require_login(bool $adminOnly = false): array
{
    $u = current_user();
    if (!$u) redirect('admin/login.php');
    if ($adminOnly && $u['role'] !== 'admin') {
        http_response_code(403);
        exit('Only admins can open this section.');
    }
    return $u;
}

function is_admin(): bool
{
    $u = current_user();
    return $u && $u['role'] === 'admin';
}

function initials(string $name): string
{
    $parts = preg_split('/\s+/u', trim($name));
    $s = '';
    foreach (array_slice($parts, 0, 2) as $p) $s .= mb_strtoupper(mb_substr($p, 0, 1));
    return $s;
}

function barber_avatar(array $b, string $cls = 'avatar'): string
{
    if (!empty($b['photo'])) {
        return '<img class="' . $cls . '" src="' . e(url('uploads/' . $b['photo'])) . '" alt="">';
    }
    return '<span class="' . $cls . ' avatar-text">' . e(initials($b['name'])) . '</span>';
}

/* Demo account: created if ticked in the installer, shown on the sign-in page.
 * Once its password is changed or the account is deleted, it no longer shows on the sign-in page. */
const DEMO_USER = 'demo';
const DEMO_PASS = 'demo-password';

function demo_available(): bool
{
    static $ok = null;
    if ($ok === null) {
        $hash = q('SELECT password_hash FROM users WHERE username = ?', [DEMO_USER])->fetchColumn();
        $ok = $hash !== false && password_verify(DEMO_PASS, (string)$hash);
    }
    return $ok;
}

require __DIR__ . '/booking_core.php';
require __DIR__ . '/migrate.php';
require __DIR__ . '/fonts.php';
require __DIR__ . '/notify.php';
