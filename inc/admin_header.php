<?php
/** @var string $pageTitle @var string $nav */
$u = current_user();
$items = [
    'today'    => ['admin/index.php', 'Today’s schedule'],
    'list'     => ['admin/appointments.php', 'Bookings'],
    'timeoff'  => ['admin/timeoff.php', 'Days off'],
];
if ($u && $u['role'] === 'admin') {
    $items += [
        'barbers'  => ['admin/barbers.php', 'Barbers'],
        'services' => ['admin/services.php', 'Services'],
        'reports'  => ['admin/reports.php', 'Reports'],
        'feedback' => ['admin/feedback.php', 'Suggestions'],
        'settings' => ['admin/settings.php', 'Settings'],
    ];
}
?>
<!doctype html>
<html lang="en">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<meta name="robots" content="noindex">
<title><?= e($pageTitle ?? 'Panel') ?> — <?= e(setting('shop_name')) ?></title>
<?= head_assets() ?>
</head>
<body class="panel-body">
<?php if ($u): notify_tick(); ?>
<div class="pole"></div>
<header class="panel-head">
  <div class="wrap-wide panel-head-in">
    <a class="brand" href="<?= e(url('admin/index.php')) ?>"><?= e(setting('shop_name')) ?></a>
    <div class="notif" id="notif" data-api="<?= e(url('api/notify.php')) ?>" data-csrf="<?= e(csrf_token()) ?>" data-today="<?= e(url('admin/index.php')) ?>">
      <button type="button" class="notif-btn" aria-haspopup="true" aria-expanded="false" aria-label="Notifications" title="Notifications">
        <svg viewBox="0 0 24 24" width="22" height="22" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M6 8a6 6 0 0 1 12 0c0 7 3 8 3 8H3s3-1 3-8"/><path d="M10.3 20a1.9 1.9 0 0 0 3.4 0"/></svg>
        <span class="notif-badge" hidden>0</span>
      </button>
      <div class="notif-pop" hidden>
        <div class="notif-head">
          <strong>Notifications</strong>
          <button type="button" class="notif-readall">Mark all as read</button>
        </div>
        <div class="notif-perm" hidden>
          <span>Turn on browser notifications to stay informed even when the panel is closed.</span>
          <button type="button" class="btn btn-sm notif-allow">Turn on</button>
        </div>
        <div class="notif-list"><p class="notif-empty">Loading…</p></div>
      </div>
    </div>
    <button type="button" class="nav-toggle" aria-expanded="false" aria-controls="panelMenu" aria-label="Menyu"><?= icon('menu', 22) ?></button>
    <div class="panel-menu" id="panelMenu">
      <nav class="panel-nav">
        <?php foreach ($items as $k => [$href, $label]): ?>
          <a href="<?= e(url($href)) ?>" class="<?= ($nav ?? '') === $k ? 'is-active' : '' ?>"><?= e($label) ?><?php if ($k === 'feedback' && ($fbN = (int)q('SELECT COUNT(*) FROM feedback WHERE read_at IS NULL')->fetchColumn())): ?> <span class="nav-badge"><?= $fbN ?></span><?php endif; ?></a>
        <?php endforeach; ?>
      </nav>
      <div class="panel-user">
        <a href="<?= e(url('')) ?>" target="_blank">Site</a>
        <span class="user-chip" title="<?= e($u['username']) ?>">
          <span class="user-ava"><?= e(mb_strtoupper(mb_substr($u['username'], 0, 1))) ?></span>
          <?= e($u['role'] === 'admin' ? 'Admin' : mb_convert_case($u['username'], MB_CASE_TITLE, 'UTF-8')) ?>
        </span>
        <a class="logout-btn" href="<?= e(url('admin/logout.php')) ?>" data-confirm="Sign out of the panel?" data-confirm-title="Sign out" data-confirm-ok="Yes, sign out"><?= icon('logout', 17) ?> Sign out</a>
      </div>
    </div>
  </div>
</header>
<?php endif; ?>
<main class="wrap-wide panel-main">
<?= render_flash() ?>
