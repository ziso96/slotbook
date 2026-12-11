<?php
require __DIR__ . '/../inc/bootstrap.php';
require_login(true);

$month = preg_match('/^\d{4}-\d{2}$/', get('m')) ? get('m') : date('Y-m');
$from = $month . '-01';
$to = date('Y-m-t', strtotime($from));
$prev = date('Y-m', strtotime($from . ' -1 month'));
$next = date('Y-m', strtotime($from . ' +1 month'));

$byBarber = q(
    "SELECT b.name,
       SUM(a.status = 'done') AS done,
       SUM(a.status = 'no_show') AS no_show,
       SUM(a.status = 'cancelled') AS cancelled,
       SUM(a.status = 'booked') AS booked,
       SUM(CASE WHEN a.status = 'done' THEN a.price ELSE 0 END) AS revenue
     FROM appointments a JOIN barbers b ON b.id = a.barber_id
     WHERE DATE(a.start_at) BETWEEN ? AND ?
     GROUP BY b.id, b.name ORDER BY revenue DESC",
    [$from, $to]
)->fetchAll();

$byService = q(
    "SELECT s.name, SUM(i.qty) AS cnt, SUM(i.price * i.qty) AS revenue
     FROM appointment_items i JOIN appointments a ON a.id = i.appointment_id JOIN services s ON s.id = i.service_id
     WHERE a.status = 'done' AND DATE(a.start_at) BETWEEN ? AND ?
     GROUP BY s.id, s.name ORDER BY cnt DESC",
    [$from, $to]
)->fetchAll();

$online = q(
    "SELECT SUM(source = 'online') AS online, SUM(source = 'admin') AS admin, COUNT(DISTINCT customer_phone) AS clients
     FROM appointments WHERE status <> 'cancelled' AND DATE(start_at) BETWEEN ? AND ?",
    [$from, $to]
)->fetch();

$tot = ['done' => 0, 'revenue' => 0, 'no_show' => 0];
foreach ($byBarber as $r) { $tot['done'] += $r['done']; $tot['revenue'] += $r['revenue']; $tot['no_show'] += $r['no_show']; }

$pageTitle = 'Reports';
$nav = 'reports';
require ROOT . '/inc/admin_header.php';
?>
<div class="toolbar">
  <div class="daynav">
    <a class="btn btn-sm" href="?m=<?= $prev ?>">‹</a>
    <h1 class="page-title"><?= e(ucfirst(MONTHS[(int)substr($month, 5, 2)]) . ' ' . substr($month, 0, 4)) ?></h1>
    <a class="btn btn-sm" href="?m=<?= $next ?>">›</a>
  </div>
</div>

<div class="stats">
  <div><span class="stat-n"><?= e(money($tot['revenue'])) ?></span><span class="stat-l">revenue</span></div>
  <div><span class="stat-n"><?= (int)$tot['done'] ?></span><span class="stat-l">services done</span></div>
  <div><span class="stat-n"><?= (int)($online['clients'] ?? 0) ?></span><span class="stat-l">unique customers</span></div>
  <div><span class="stat-n"><?= (int)$tot['no_show'] ?></span><span class="stat-l">no-show</span></div>
</div>

<h2>By barber</h2>
<div class="table-wrap">
<table class="table">
  <thead><tr><th>Barber</th><th>Came</th><th>Upcoming</th><th>No-show</th><th>Cancelled</th><th class="right">Revenue</th></tr></thead>
  <tbody>
  <?php foreach ($byBarber as $r): ?>
    <tr><td><?= e($r['name']) ?></td><td><?= (int)$r['done'] ?></td><td><?= (int)$r['booked'] ?></td><td><?= (int)$r['no_show'] ?></td><td><?= (int)$r['cancelled'] ?></td><td class="right"><?= e(money($r['revenue'])) ?></td></tr>
  <?php endforeach; ?>
  <?php if (!$byBarber): ?><tr><td colspan="6" class="empty">No data this month.</td></tr><?php endif; ?>
  </tbody>
</table>
</div>

<h2>By service</h2>
<div class="table-wrap">
<table class="table">
  <thead><tr><th>Service</th><th>Count</th><th class="right">Revenue</th></tr></thead>
  <tbody>
  <?php foreach ($byService as $r): ?>
    <tr><td><?= e($r['name']) ?></td><td><?= (int)$r['cnt'] ?></td><td class="right"><?= e(money($r['revenue'])) ?></td></tr>
  <?php endforeach; ?>
  <?php if (!$byService): ?><tr><td colspan="3" class="empty">No data this month.</td></tr><?php endif; ?>
  </tbody>
</table>
</div>

<p class="muted small">Booking sources: online <?= (int)($online['online'] ?? 0) ?>, from the panel <?= (int)($online['admin'] ?? 0) ?>.</p>
<?php require ROOT . '/inc/admin_footer.php'; ?>
