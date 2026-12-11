<?php
require __DIR__ . '/../inc/bootstrap.php';
$u = require_login();
$isAdmin = $u['role'] === 'admin';

/* ---------- Filters ---------- */
$src = $_SERVER['REQUEST_METHOD'] === 'POST' ? $_POST : $_GET;
$f = function ($k) use ($src) { return isset($src[$k]) && is_string($src[$k]) ? trim($src[$k]) : ''; };

$from = valid_date($f('from')) ? $f('from') : date('Y-m-d');
$to = valid_date($f('to')) ? $f('to') : date('Y-m-d', strtotime('+14 days'));
if ($to < $from) [$from, $to] = [$to, $from];
$status = isset(STATUS_LABELS[$f('status')]) ? $f('status') : '';
$barber = (int)$f('barber');
$qtext = $f('q');
$perPage = in_array((int)$f('per'), [25, 50, 100], true) ? (int)$f('per') : 25;
$page = max(1, (int)$f('page'));

$where = ['1=1'];
$params = [];
if ($qtext !== '') {
    // Search ignores the date filter: the customer’s whole history
    $digits = preg_replace('/\D+/', '', $qtext);
    $cond = ['a.customer_name LIKE ?'];
    $params[] = '%' . $qtext . '%';
    if ($digits !== '' && strlen($digits) <= 7) { $cond[] = 'a.code = ?'; $params[] = normalize_booking_code($digits); }
    if (strlen($digits) >= 4) { $cond[] = 'a.customer_phone LIKE ?'; $params[] = '%' . substr($digits, -9) . '%'; }
    $where[] = '(' . implode(' OR ', $cond) . ')';
} else {
    $where[] = 'DATE(a.start_at) BETWEEN ? AND ?';
    $params[] = $from;
    $params[] = $to;
}
if (!$isAdmin) { $where[] = 'a.barber_id = ?'; $params[] = $u['barber_id']; }
elseif ($barber) { $where[] = 'a.barber_id = ?'; $params[] = $barber; }

$listWhere = $where;
$listParams = $params;
if ($status !== '') { $listWhere[] = 'a.status = ?'; $listParams[] = $status; }
$whereSql = implode(' AND ', $listWhere);

$base = ['q' => $qtext ?: null, 'from' => $qtext ? null : $from, 'to' => $qtext ? null : $to,
         'barber' => $barber ?: null, 'status' => $status ?: null, 'per' => $perPage !== 25 ? $perPage : null];

/* ---------- Deleting (admin only) ---------- */
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_check();
    if (!$isAdmin) { http_response_code(403); exit('Deleting needs admin rights.'); }
    if (post('scope') === 'filter') {
        // ALL bookings matching the filter (all pages)
        $ids = q("SELECT a.id FROM appointments a WHERE $whereSql", $listParams)->fetchAll(PDO::FETCH_COLUMN);
    } else {
        $ids = array_values(array_filter(array_map('intval', (array)($_POST['ids'] ?? []))));
    }
    if ($ids) {
        $n = q('DELETE FROM appointments WHERE id IN (' . implode(',', array_map('intval', $ids)) . ')')->rowCount();
        flash($n . ' bookings deleted.');
    } else {
        flash('No bookings selected to delete.', 'err');
    }
    redirect('admin/appointments.php?' . http_build_query(array_filter($base + ['page' => $page > 1 ? $page : null])));
}

/* ---------- List ---------- */
$counts = array_fill_keys(array_keys(STATUS_LABELS), 0);
foreach (q('SELECT a.status, COUNT(*) n FROM appointments a WHERE ' . implode(' AND ', $where) . ' GROUP BY a.status', $params)->fetchAll() as $c) {
    $counts[$c['status']] = (int)$c['n'];
}
$total = $status !== '' ? $counts[$status] : array_sum($counts);
$pages = max(1, (int)ceil($total / $perPage));
$page = min($page, $pages);
$offset = ($page - 1) * $perPage;

// Order: upcoming nearest first; came/no-show/cancelled below, newest first
$rows = q(
    "SELECT a.*, COALESCE(a.summary, s.name) AS service_name, b.name AS barber_name
     FROM appointments a JOIN services s ON s.id = a.service_id JOIN barbers b ON b.id = a.barber_id
     WHERE $whereSql
     ORDER BY " . STATUS_ORDER_SQL . ",
              CASE WHEN a.status = 'booked' THEN a.start_at END ASC,
              a.start_at DESC, a.id DESC
     LIMIT $perPage OFFSET $offset",
    $listParams
)->fetchAll();

$barbers = q('SELECT id, name FROM barbers ORDER BY sort, name')->fetchAll();
$cols = $isAdmin ? 11 : 9;

$pageTitle = 'Bookings';
$nav = 'list';
require ROOT . '/inc/admin_header.php';
?>
<div class="day-head">
  <h1 class="page-title">Bookings</h1>
  <a class="btn btn-primary" href="<?= e(url('admin/new.php')) ?>"><?= icon('plus', 16) ?> <span class="hide-xs">New booking</span><span class="show-xs">New</span></a>
</div>

<form method="get" class="filter-card">
  <?php if ($status): ?><input type="hidden" name="status" value="<?= e($status) ?>"><?php endif; ?>
  <?php if ($perPage !== 25): ?><input type="hidden" name="per" value="<?= $perPage ?>"><?php endif; ?>
  <label class="f-search">
    <span class="f-label">Search</span>
    <span class="search-box"><?= icon('search', 18) ?><input type="search" name="q" value="<?= e($qtext) ?>" placeholder="Name, phone or code (e.g. 000123)"></span>
  </label>
  <label class="f-date"><span class="f-label">From</span><input type="date" name="from" value="<?= e($from) ?>" <?= $qtext ? 'disabled' : '' ?>></label>
  <label class="f-date"><span class="f-label">To</span><input type="date" name="to" value="<?= e($to) ?>" <?= $qtext ? 'disabled' : '' ?>></label>
  <?php if ($isAdmin): ?>
  <label class="f-barber"><span class="f-label">Barber</span>
    <select name="barber">
      <option value="0">All barbers</option>
      <?php foreach ($barbers as $b): ?><option value="<?= (int)$b['id'] ?>" <?= $barber === (int)$b['id'] ? 'selected' : '' ?>><?= e($b['name']) ?></option><?php endforeach; ?>
    </select>
  </label>
  <?php endif; ?>
  <div class="f-actions">
    <button class="btn btn-primary"><?= icon('filter', 16) ?> Show</button>
    <?php if ($qtext !== '' || $barber || get('from') || get('to')): ?><a class="btn btn-link" href="?">Clear</a><?php endif; ?>
  </div>
  <?php if ($qtext !== ''): ?><p class="f-note small muted">Search covers all dates: the date filter is not applied.</p><?php endif; ?>
</form>

<?= status_tabs($counts, $status, array_diff_key($base, ['status' => 1])) ?>

<?php if (!$rows): ?>
  <p class="empty card">No bookings match this filter.</p>
<?php else: ?>

<form method="post" id="bulkForm">
  <?= csrf_field() ?>
  <?php foreach (array_filter($base) as $k => $v): ?><input type="hidden" name="<?= e($k) ?>" value="<?= e($v) ?>"><?php endforeach; ?>
  <input type="hidden" name="page" value="<?= $page ?>">
  <input type="hidden" name="scope" value="ids" id="bulkScope">

  <div class="list-bar">
    <span class="list-info"><strong><?= $offset + 1 ?>–<?= $offset + count($rows) ?></strong> / <?= $total ?> bookings</span>
    <?php if ($isAdmin): ?>
    <div class="bulk" id="bulkBar" hidden>
      <span class="bulk-count"><b id="bulkN">0</b> selected</span>
      <?php if ($total > count($rows)): ?>
        <button type="button" class="btn btn-sm btn-link" id="bulkAllFilter" data-total="<?= $total ?>">Select all matching the filter (<?= $total ?>)</button>
      <?php endif; ?>
      <button type="submit" class="btn btn-sm btn-danger" id="bulkDelete"><?= icon('trash', 15) ?> Delete selected</button>
      <button type="button" class="btn btn-sm btn-link" id="bulkClear">Cancel</button>
    </div>
    <?php endif; ?>
    <label class="per">
      <span>Per page</span>
      <select name="per" form="perForm" data-autosubmit>
        <?php foreach ([25, 50, 100] as $p): ?><option value="<?= $p ?>" <?= $p === $perPage ? 'selected' : '' ?>><?= $p ?></option><?php endforeach; ?>
      </select>
    </label>
  </div>

  <div class="table-wrap">
  <table class="table table-resp">
    <thead><tr>
      <?php if ($isAdmin): ?><th class="col-check"><input type="checkbox" id="checkAll" aria-label="Select all on this page"></th><?php endif; ?>
      <th>Date</th><th>Time</th><th>Customer</th><th>Phone</th><th>Service</th><th>Barber</th><th>Price</th><th>Status</th><th>Code</th>
      <?php if ($isAdmin): ?><th class="col-act"></th><?php endif; ?>
    </tr></thead>
    <tbody>
    <?php $prevStatus = null; foreach ($rows as $r): ?>
      <?php if ($status === '' && $prevStatus !== null && $r['status'] !== $prevStatus): ?>
        <tr class="row-sep"><td colspan="<?= $cols ?>"><?= e(STATUS_LABELS[$r['status']]) ?></td></tr>
      <?php endif; $prevStatus = $r['status']; ?>
      <tr class="row-<?= e($r['status']) ?><?= ($st = appt_state($r)) ? ' st-' . $st : '' ?>">
        <?php if ($isAdmin): ?><td class="col-check"><input type="checkbox" name="ids[]" value="<?= (int)$r['id'] ?>" class="row-check" aria-label="Select: <?= e($r['customer_name']) ?>"></td><?php endif; ?>
        <td data-label="Date" class="nowrap"><a href="<?= e(url('admin/index.php?d=' . substr($r['start_at'], 0, 10))) ?>"><?= e(date_az(substr($r['start_at'], 0, 10), false)) ?></a></td>
        <td data-label="Time" class="nowrap"><?= e(substr($r['start_at'], 11, 5)) ?></td>
        <td data-label="Customer" class="cell-main"><span><?= e($r['customer_name']) ?><?php if ($r['is_demo']): ?> <span class="tag tag-demo">sample</span><?php endif; ?></span></td>
        <td data-label="Phone" class="nowrap"><a href="?q=<?= e(rawurlencode($r['customer_phone'])) ?>"><?= e(format_phone($r['customer_phone'])) ?></a></td>
        <td data-label="Service"><?= e($r['service_name']) ?></td>
        <td data-label="Barber"><?= e($r['barber_name']) ?></td>
        <td data-label="Price" class="nowrap"><?= e(money($r['price'])) ?></td>
        <td data-label="Status"><span class="badge badge-<?= e($r['status']) ?>"><?= e(STATUS_LABELS[$r['status']]) ?></span><?php if ($st && $st !== 'finished'): ?><span class="state-chip st-<?= $st ?>"><?= e(STATE_LABELS[$st]) ?></span><?php endif; ?></td>
        <td data-label="Code" class="mono"><?= e($r['code']) ?></td>
        <?php if ($isAdmin): ?>
        <td class="col-act">
          <button type="button" class="icon-btn icon-btn-danger" data-delete-one="<?= (int)$r['id'] ?>"
                  data-label="<?= e($r['code'] . ' — ' . $r['customer_name']) ?>" title="Delete" aria-label="Delete">
            <?= icon('trash', 17) ?>
          </button>
        </td>
        <?php endif; ?>
      </tr>
    <?php endforeach; ?>
    </tbody>
  </table>
  </div>
</form>
<form method="get" id="perForm" hidden>
  <?php foreach (array_diff_key(array_filter($base), ['per' => 1]) as $k => $v): ?><input type="hidden" name="<?= e($k) ?>" value="<?= e($v) ?>"><?php endforeach; ?>
</form>

<?= pager($page, $pages, $base) ?>
<?php endif; ?>
<?php require ROOT . '/inc/admin_footer.php'; ?>
