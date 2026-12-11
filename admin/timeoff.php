<?php
require __DIR__ . '/../inc/bootstrap.php';
$u = require_login();
$own = $u['role'] === 'barber';

const REPEAT_LABELS = ['none' => 'One-off', 'weekly' => 'Weekly', 'monthly' => 'Monthly'];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_check();
    if (post('action') === 'delete') {
        $sql = 'DELETE FROM time_off WHERE id = ?' . ($own ? ' AND barber_id = ?' : '');
        q($sql, $own ? [(int)post('id'), $u['barber_id']] : [(int)post('id')]);
        flash('Deleted.');
        redirect('admin/timeoff.php');
    }

    $repeat = isset(REPEAT_LABELS[post('repeat_rule')]) ? post('repeat_rule') : 'none';
    $from = post('date_from');
    $to = post('date_to');
    if ($repeat === 'none' && $to === '') $to = $from;          // a single day
    $allDay = post('all_day') === '1';
    $tFrom = $allDay ? null : post('time_from');
    $tTo = $allDay ? null : post('time_to');
    $note = mb_substr(post('note'), 0, 150);
    $targets = $own ? [(int)$u['barber_id']] : (post('barber') === 'all'
        ? q('SELECT id FROM barbers WHERE active = 1')->fetchAll(PDO::FETCH_COLUMN)
        : [(int)post('barber')]);

    $err = '';
    if (!valid_date($from)) $err = 'Choose the start date.';
    elseif ($to !== '' && (!valid_date($to) || $to < $from)) $err = 'The end date cannot be before the start date.';
    elseif (!$allDay && (!valid_time((string)$tFrom) || !valid_time((string)$tTo) || $tFrom >= $tTo)) $err = 'Choose a valid time range.';

    if ($err) {
        flash($err, 'err');
    } else {
        foreach ($targets as $bid) {
            q('INSERT INTO time_off (barber_id, date_from, date_to, repeat_rule, time_from, time_to, note) VALUES (?,?,?,?,?,?,?)',
              [$bid, $from, $to !== '' ? $to : null, $repeat, $tFrom, $tTo, $note ?: null]);
        }
        // Active bookings in the next 90 days that fall into this time off
        $clash = 0;
        $end = $to !== '' ? min($to, date('Y-m-d', strtotime('+90 days'))) : date('Y-m-d', strtotime('+90 days'));
        foreach ($targets as $bid) {
            $appts = q("SELECT start_at, end_at FROM appointments WHERE barber_id = ? AND status = 'booked' AND DATE(start_at) BETWEEN ? AND ?",
                       [$bid, max($from, date('Y-m-d')), $end])->fetchAll();
            foreach ($appts as $a) {
                $off = time_off_for((int)$bid, substr($a['start_at'], 0, 10));
                if ($off['full']) { $clash++; continue; }
                $s = to_min(substr($a['start_at'], 11, 5)); $e = to_min(substr($a['end_at'], 11, 5));
                foreach ($off['ranges'] as [$os, $oe]) if ($s < $oe && $e > $os) { $clash++; break; }
            }
        }
        flash('Added.' . ($clash ? " Note: $clash active booking(s) fall into this time off. Contact those customers." : ''), $clash ? 'warn' : 'ok');
    }
    redirect('admin/timeoff.php');
}

$barbers = $own ? [] : q('SELECT id, name FROM barbers WHERE active = 1 ORDER BY sort, name')->fetchAll();
$rows = q(
    'SELECT t.*, b.name AS barber_name FROM time_off t JOIN barbers b ON b.id = t.barber_id
     WHERE (t.date_to IS NULL OR t.date_to >= ?)' . ($own ? ' AND t.barber_id = ?' : '') . ' ORDER BY t.repeat_rule <> \'none\' DESC, t.date_from',
    $own ? [date('Y-m-d'), $u['barber_id']] : [date('Y-m-d')]
)->fetchAll();

$pageTitle = 'Days off';
$nav = 'timeoff';
require ROOT . '/inc/admin_header.php';
?>
<h1 class="page-title">Days off</h1>
<p class="muted">Holidays, public holidays, a doctor’s visit or a weekly day off. Online booking is closed at these times.</p>

<form method="post" class="card form" id="offForm">
  <?= csrf_field() ?>

  <div class="seg" role="radiogroup" aria-label="Repeat">
    <?php foreach (REPEAT_LABELS as $k => $l): ?>
      <label class="seg-item"><input type="radio" name="repeat_rule" value="<?= $k ?>" <?= $k === 'none' ? 'checked' : '' ?>><span><?= e($l) ?></span></label>
    <?php endforeach; ?>
  </div>

  <div class="row row-4">
    <?php if (!$own): ?>
    <label>Barber
      <select name="barber">
        <option value="all">Everyone (the shop is closed)</option>
        <?php foreach ($barbers as $b): ?><option value="<?= (int)$b['id'] ?>"><?= e($b['name']) ?></option><?php endforeach; ?>
      </select>
    </label>
    <?php endif; ?>
    <label><span data-label-from>Date</span> <input type="date" name="date_from" required min="<?= date('Y-m-d') ?>" value="<?= date('Y-m-d') ?>">
      <small data-hint-from>For a single day, choose only this</small></label>
    <label><span data-label-to>End date</span> <input type="date" name="date_to" min="<?= date('Y-m-d') ?>">
      <small data-hint-to>If it lasts several days</small></label>
  </div>

  <div class="row row-4">
    <label class="check"><input type="checkbox" name="all_day" value="1" checked id="allDay"> All day</label>
    <label class="time-range" hidden>Starts <select name="time_from"><?= time_options('13:00') ?></select></label>
    <label class="time-range" hidden>Ends <select name="time_to"><?= time_options('15:00') ?></select></label>
    <label class="grow">Note <input name="note" maxlength="150" placeholder="e.g. Holiday, Friday prayer"></label>
  </div>
  <p class="small muted" id="offPreview"></p>
  <button class="btn btn-primary">Add</button>
</form>

<?php if (!$rows): ?>
  <p class="empty">No upcoming time off.</p>
<?php else: ?>
<div class="table-wrap">
<table class="table">
  <thead><tr><th>Barber</th><th>Type</th><th>When</th><th>Note</th><th></th></tr></thead>
  <tbody>
  <?php foreach ($rows as $r): ?>
    <tr>
      <td><?= e($r['barber_name']) ?></td>
      <td><span class="badge <?= $r['repeat_rule'] === 'none' ? 'badge-cancelled' : 'badge-booked' ?>"><?= e(REPEAT_LABELS[$r['repeat_rule']]) ?></span></td>
      <td><?= e(time_off_label($r)) ?></td>
      <td><?= e($r['note']) ?></td>
      <td class="right">
        <form method="post" class="inline">
          <?= csrf_field() ?>
          <input type="hidden" name="action" value="delete">
          <input type="hidden" name="id" value="<?= (int)$r['id'] ?>">
          <button class="icon-btn icon-btn-danger" data-confirm="Delete?" title="Delete" aria-label="Delete"><?= icon('trash', 17) ?></button>
        </form>
      </td>
    </tr>
  <?php endforeach; ?>
  </tbody>
</table>
</div>
<?php endif; ?>
<?php require ROOT . '/inc/admin_footer.php'; ?>
