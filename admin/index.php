<?php
require __DIR__ . '/../inc/bootstrap.php';
$u = require_login();

$date = get('d');
if (!valid_date($date)) $date = date('Y-m-d');
$prev = date('Y-m-d', strtotime($date . ' -1 day'));
$next = date('Y-m-d', strtotime($date . ' +1 day'));
$status = isset(STATUS_LABELS[get('status')]) ? get('status') : '';

if ($u['role'] === 'barber') {
    $barbers = q('SELECT * FROM barbers WHERE id = ?', [$u['barber_id']])->fetchAll();
} else {
    $barbers = q('SELECT * FROM barbers WHERE active = 1 ORDER BY sort, name')->fetchAll();
}
$ids = array_map(function ($b) { return (int)$b['id']; }, $barbers) ?: [0];
$in = implode(',', $ids);

// All: upcoming first (by time), then came / no-show / cancelled
$rows = q(
    "SELECT a.*, COALESCE(a.summary, s.name) AS service_name, b.name AS barber_name,
       (SELECT COUNT(*) FROM appointments x WHERE x.customer_phone = a.customer_phone AND x.id <> a.id AND x.status = 'done') AS visits,
       (SELECT COUNT(*) FROM appointments x WHERE x.customer_phone = a.customer_phone AND x.status = 'no_show') AS noshows
     FROM appointments a JOIN services s ON s.id = a.service_id JOIN barbers b ON b.id = a.barber_id
     WHERE DATE(a.start_at) = ? AND a.barber_id IN ($in)
     ORDER BY " . STATUS_ORDER_SQL . ", (a.status = 'done' AND a.finished_at IS NULL) DESC, a.start_at",
    [$date]
)->fetchAll();

$byBarber = [];
$counts = array_fill_keys(array_keys(STATUS_LABELS), 0);
$stats = ['count' => 0, 'done' => 0, 'revenue' => 0.0, 'expected' => 0.0];
foreach ($rows as $r) {
    $counts[$r['status']]++;
    if ($status === '' || $r['status'] === $status) $byBarber[$r['barber_id']][] = $r;
    if ($r['status'] === 'cancelled') continue;
    $stats['count']++;
    if ($r['status'] === 'done') { $stats['done']++; $stats['revenue'] += (float)$r['price']; }
    if ($r['status'] !== 'no_show') $stats['expected'] += (float)$r['price'];
}

$wd = (int)date('N', strtotime($date));
$hours = [];
foreach (q("SELECT * FROM working_hours WHERE weekday = ? AND barber_id IN ($in)", [$wd])->fetchAll() as $h) $hours[$h['barber_id']] = $h;
$offs = [];
foreach ($barbers as $b) $offs[$b['id']] = time_off_for((int)$b['id'], $date);

$isToday = $date === date('Y-m-d');
$pageTitle = 'Today’s schedule';
$nav = 'today';
require ROOT . '/inc/admin_header.php';
?>
<div class="day-head">
  <div class="day-head-title">
    <h1 class="page-title"><?= e(date_az($date)) ?></h1>
    <?php if ($isToday): ?><span class="pill">Today</span><?php endif; ?>
  </div>
  <div class="day-head-actions">
    <div class="datenav" role="group" aria-label="Date">
      <a class="datenav-btn" href="?<?= e(http_build_query(['d' => $prev, 'status' => $status ?: null])) ?>" aria-label="Previous day" title="Previous day"><?= icon('chev-left', 20) ?></a>
      <form method="get" class="datenav-date">
        <?php if ($status): ?><input type="hidden" name="status" value="<?= e($status) ?>"><?php endif; ?>
        <input type="date" name="d" value="<?= e($date) ?>" onchange="this.form.submit()" aria-label="Pick a date">
      </form>
      <a class="datenav-btn" href="?<?= e(http_build_query(['d' => $next, 'status' => $status ?: null])) ?>" aria-label="Next day" title="Next day"><?= icon('chev-right', 20) ?></a>
    </div>
    <?php if (!$isToday): ?><a class="btn btn-sm" href="?<?= e(http_build_query(['status' => $status ?: null])) ?>"><?= icon('today', 16) ?> Today</a><?php endif; ?>
    <a class="btn btn-primary" href="<?= e(url('admin/new.php?d=' . $date)) ?>"><?= icon('plus', 16) ?> <span class="hide-xs">New booking</span><span class="show-xs">New</span></a>
  </div>
</div>

<div class="stats">
  <div><span class="stat-n"><?= $stats['count'] ?></span><span class="stat-l">bookings</span></div>
  <div><span class="stat-n"><?= $stats['done'] ?></span><span class="stat-l">came</span></div>
  <div><span class="stat-n"><?= e(money($stats['revenue'])) ?></span><span class="stat-l">revenue</span></div>
  <div><span class="stat-n"><?= e(money($stats['expected'])) ?></span><span class="stat-l">upcoming</span></div>
</div>

<?= status_tabs($counts, $status, ['d' => $date]) ?>

<?php if (!$barbers): ?>
  <p class="empty">No barbers added yet. <?php if (is_admin()): ?><a href="<?= e(url('admin/barbers.php')) ?>">Add a barber</a><?php endif; ?></p>
<?php else: ?>
<div class="board<?= count($barbers) > 2 ? ' board-scroll' : '' ?><?= count($barbers) === 1 ? ' board-single' : '' ?>">
  <button type="button" class="board-arrow" data-dir="-1" aria-label="Previous barbers" hidden><?= icon('chev-left', 22) ?></button>
  <div class="columns" id="board">
  <?php foreach ($barbers as $b): ?>
    <section class="column">
      <header class="column-head">
        <?= barber_avatar($b, 'avatar avatar-sm') ?>
        <div class="column-title">
          <strong><?= e($b['name']) ?></strong>
          <div class="small muted">
            <?php $o = $offs[$b['id']]; if ($o['full']): ?>
              <span class="off-label">Day off<?= $o['notes'] ? ' · ' . e(implode(', ', $o['notes'])) : '' ?></span>
            <?php elseif (isset($hours[$b['id']])): $h = $hours[$b['id']]; ?>
              <?= e(substr($h['start_time'], 0, 5) . '–' . substr($h['end_time'], 0, 5)) ?>
              <?php if ($h['break_start']): ?> · break <?= e(substr($h['break_start'], 0, 5) . '–' . substr($h['break_end'], 0, 5)) ?><?php endif; ?>
              <?php foreach ($o['ranges'] as [$os, $oe]): ?> · <span class="off-label">day off <?= from_min($os) ?>–<?= from_min($oe) ?></span><?php endforeach; ?>
            <?php else: ?>
              <span class="off-label">Day off</span>
            <?php endif; ?>
          </div>
        </div>
        <span class="column-count" title="Bookings shown"><?= count($byBarber[$b['id']] ?? []) ?></span>
      </header>
      <?php
        $list = $byBarber[$b['id']] ?? [];
        if (!$list): ?>
        <p class="empty"><?= $status ? 'No bookings with this status' : 'No bookings' ?></p>
      <?php else:
          $prevStatus = null;
          foreach ($list as $a) {
              // "All" view, a divider heading between statuses
              if ($status === '' && $a['status'] !== $prevStatus && $prevStatus !== null) {
                  echo '<div class="appt-sep">' . e(STATUS_LABELS[$a['status']]) . '</div>';
              }
              $prevStatus = $a['status'];
              include ROOT . '/inc/appt_card.php';
          }
        endif; ?>
    </section>
  <?php endforeach; ?>
  </div>
  <button type="button" class="board-arrow" data-dir="1" aria-label="Next barbers" hidden><?= icon('chev-right', 22) ?></button>
</div>
<?php if (count($barbers) > 2): ?><p class="board-hint small muted">Swipe sideways or use the arrows to see the other barbers.</p><?php endif; ?>
<?php endif; ?>
<?php require ROOT . '/inc/admin_footer.php'; ?>
