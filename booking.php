<?php
/*
 * The customer’s booking page: confirmation, view, cancel, add to calendar.
 * ?t=TOKEN: direct link
 * POST code+phone: look up by code and phone
 */
require __DIR__ . '/inc/bootstrap.php';

$token = get('t');
$a = null;

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_check();
    $action = post('action');

    if ($action === 'find') {
        $found = appointment_full('a.code = ? AND a.customer_phone = ?', [normalize_booking_code(post('code')), normalize_phone(post('phone'))]);
        if ($found) redirect('booking.php?t=' . $found['token']);
        flash('No booking found with this code and phone.', 'err');
        redirect('booking.php');
    }

    if ($action === 'cancel' && preg_match('/^[a-f0-9]{32}$/', post('t'))) {
        $a = appointment_full('a.token = ?', [post('t')]);
        if ($a && $a['status'] === 'booked') {
            $limit = strtotime($a['start_at']) - (int)setting('cancel_hours') * 3600;
            if (time() <= $limit) {
                q("UPDATE appointments SET status = 'cancelled' WHERE id = ?", [$a['id']]);
                flash('Booking cancelled.');
            } else {
                flash('Online cancellation has closed. Please give us a call.', 'err');
            }
        }
        redirect('booking.php?t=' . post('t'));
    }
}

// Calendar file (.ics)
if ($token !== '' && get('ics') === '1') {
    $a = appointment_full('a.token = ?', [$token]);
    if (!$a) { http_response_code(404); exit; }
    $fmt = function ($dt) { return gmdate('Ymd\THis\Z', strtotime($dt)); };
    $esc = function ($s) { return addcslashes((string)$s, ",;\\"); };
    header('Content-Type: text/calendar; charset=utf-8');
    header('Content-Disposition: attachment; filename="booking-' . $a['code'] . '.ics"');
    echo "BEGIN:VCALENDAR\r\nVERSION:2.0\r\nPRODID:-//berber//az\r\nBEGIN:VEVENT\r\n";
    echo 'UID:' . $a['token'] . "@berber\r\n";
    echo 'DTSTAMP:' . gmdate('Ymd\THis\Z') . "\r\n";
    echo 'DTSTART:' . $fmt($a['start_at']) . "\r\nDTEND:" . $fmt($a['end_at']) . "\r\n";
    echo 'SUMMARY:' . $esc($a['service_name'] . ' — ' . setting('shop_name')) . "\r\n";
    echo 'DESCRIPTION:' . $esc('Barber: ' . $a['barber_name'] . '. Kod: ' . $a['code']) . "\r\n";
    if (setting('shop_address') !== '') echo 'LOCATION:' . $esc(setting('shop_address')) . "\r\n";
    echo "BEGIN:VALARM\r\nTRIGGER:-PT1H\r\nACTION:DISPLAY\r\nDESCRIPTION:Barber\r\nEND:VALARM\r\n";
    echo "END:VEVENT\r\nEND:VCALENDAR\r\n";
    exit;
}

if ($token !== '') {
    $a = appointment_full('a.token = ?', [$token]);
}

$pageTitle = 'My booking';
require ROOT . '/inc/public_header.php';
?>
<main class="wrap narrow">
  <?= render_flash() ?>

  <?php if ($a):
      $items = appointment_items((int)$a['id']);
      $showPrices = setting('show_prices') !== '0';
      $cancelUntil = strtotime($a['start_at']) - (int)setting('cancel_hours') * 3600;
      $canCancel = $a['status'] === 'booked' && time() <= $cancelUntil;
  ?>
    <?php if (get('new') === '1' && $a['status'] === 'booked'): ?>
      <div class="confirm-head">
        <span class="confirm-ico"><?= icon('check', 26) ?></span>
        <div>
          <h1>You are booked</h1>
          <p class="muted">Bookmark this page or note down your booking code.</p>
        </div>
      </div>
    <?php else: ?>
      <h1 class="page-title">Booking</h1>
    <?php endif; ?>

    <div class="card ticket">
      <div class="ticket-when">
        <div>
          <span class="ticket-label">Date</span>
          <span class="ticket-date"><?= e(date_az(substr($a['start_at'], 0, 10))) ?></span>
        </div>
        <div class="ticket-right">
          <span class="ticket-time"><?= e(substr($a['start_at'], 11, 5)) ?></span>
          <span class="ticket-range"><?= e(substr($a['start_at'], 11, 5)) ?>–<?= e(substr($a['end_at'], 11, 5)) ?> · <?= (int)$a['duration_min'] ?> min</span>
        </div>
      </div>

      <div class="ticket-code">
        <span>Booking code</span>
        <strong class="code"><?= e($a['code']) ?></strong>
        <span class="badge badge-<?= e($a['status']) ?>"><?= e(STATUS_LABELS[$a['status']]) ?></span>
      </div>

      <div class="ticket-sec">
        <h3><?= icon('scissors', 16) ?> Services</h3>
        <ul class="ticket-items">
          <?php foreach ($items as $it): ?>
            <li>
              <span><?= e($it['name']) ?> <span class="muted">· <?= (int)$it['qty'] ?> people · <?= (int)$it['duration_min'] * (int)$it['qty'] ?> min</span></span>
              <?php if ($showPrices): ?><span><?= e(money($it['price'] * $it['qty'])) ?></span><?php endif; ?>
            </li>
          <?php endforeach; ?>
        </ul>
        <?php if ($showPrices): ?><div class="ticket-total"><span>Total</span><strong><?= e(money($a['price'])) ?></strong></div><?php endif; ?>
      </div>

      <div class="ticket-sec">
        <dl class="ticket-list">
          <dt><?= icon('user', 16) ?> Barber</dt><dd><?= e($a['barber_name']) ?></dd>
          <dt><?= icon('user', 16) ?> Customer</dt><dd><?= e($a['customer_name']) ?></dd>
          <dt><?= icon('phone', 16) ?> Phone</dt><dd><?= e(format_phone($a['customer_phone'])) ?></dd>
          <dt><?= icon('note', 16) ?> Note</dt><dd><?= $a['note'] ? e($a['note']) : '<span class="muted">—</span>' ?></dd>
          <?php if (setting('shop_address') !== ''): ?><dt><?= icon('pin', 16) ?> Address</dt><dd><?= e(setting('shop_name')) ?>, <?= e(setting('shop_address')) ?></dd><?php endif; ?>
          <dt><?= icon('cal', 16) ?> Booked</dt><dd><?= e(date_az(substr($a['created_at'], 0, 10), false)) ?>, <?= e(substr($a['created_at'], 11, 5)) ?></dd>
        </dl>
      </div>

      <?php if ($a['status'] === 'booked' && strtotime($a['end_at']) > time()):
          $hrs = (int)setting('cancel_hours');
          $phone = setting('shop_phone');
      ?>
      <div class="ticket-actions">
        <a class="btn" href="<?= e(url('booking.php?t=' . $a['token'] . '&ics=1')) ?>"><?= icon('cal', 16) ?> Add to calendar</a>
        <?php if (setting('map_link') !== ''): ?><a class="btn" href="<?= e(setting('map_link')) ?>" target="_blank" rel="noopener"><?= icon('pin', 16) ?> View on map</a><?php endif; ?>
      </div>

      <div class="cancel-box<?= $canCancel ? '' : ' is-locked' ?>">
        <div class="cancel-text">
          <strong>Cancel the booking</strong>
          <?php if ($canCancel): ?>
            <span>If you cannot come, you can cancel online until <b><?= e(date_az(date('Y-m-d', $cancelUntil), false)) ?>, <?= date('H:i', $cancelUntil) ?></b>.</span>
          <?php else: ?>
            <span class="cancel-reason"><?= icon('lock', 15) ?>
              Online cancellation has closed: less than <?= $hrs ?> hours are left before the booking
              (the deadline was <?= e(date_az(date('Y-m-d', $cancelUntil), false)) ?>, <?= date('H:i', $cancelUntil) ?>).
              <?= $phone !== '' ? 'Call the shop to cancel.' : 'Contact the shop to cancel.' ?>
            </span>
          <?php endif; ?>
        </div>
        <div class="cancel-actions">
          <?php if ($canCancel): ?>
            <form method="post" data-confirm="Cancel your booking? The time will open up for other customers.">
              <?= csrf_field() ?>
              <input type="hidden" name="action" value="cancel">
              <input type="hidden" name="t" value="<?= e($a['token']) ?>">
              <button class="btn btn-danger"><?= icon('x', 16) ?> Cancel booking</button>
            </form>
          <?php else: ?>
            <button type="button" class="btn btn-danger" disabled aria-disabled="true" title="Online cancellation has closed"><?= icon('lock', 16) ?> Cannot be cancelled</button>
            <?php if ($phone !== ''): ?>
              <a class="btn" href="tel:<?= e(preg_replace('/[^\d+]/', '', $phone)) ?>"><?= icon('phone', 16) ?> Call</a>
            <?php endif; ?>
          <?php endif; ?>
        </div>
      </div>
      <?php endif; ?>
    </div>

    <p class="center"><a href="<?= e(url('')) ?>">New booking</a></p>

  <?php else: ?>
    <h1 class="page-title">Find my booking</h1>
    <form method="post" class="card form">
      <?= csrf_field() ?>
      <input type="hidden" name="action" value="find">
      <label>Booking code <input name="code" maxlength="10" required inputmode="numeric" pattern="[0-9 ]*" placeholder="e.g. 000123"></label>
      <label>Phone <input name="phone" type="tel" required placeholder="050 123 45 67"></label>
      <button class="btn btn-primary">Search</button>
    </form>
  <?php endif; ?>
</main>
<?php require ROOT . '/inc/public_footer.php'; ?>
