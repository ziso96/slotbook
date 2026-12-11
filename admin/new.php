<?php
/* A booking from the panel for a phone or walk-in customer */
require __DIR__ . '/../inc/bootstrap.php';
$u = require_login();
$own = $u['role'] === 'barber';

$barbers = $own
    ? q('SELECT * FROM barbers WHERE id = ?', [$u['barber_id']])->fetchAll()
    : q('SELECT * FROM barbers WHERE active = 1 ORDER BY sort, name')->fetchAll();
$services = q('SELECT * FROM services WHERE active = 1 ORDER BY sort, name')->fetchAll();
$map = [];
foreach (q('SELECT barber_id, service_id FROM barber_services')->fetchAll() as $r) $map[$r['barber_id']][] = (int)$r['service_id'];

$v = [
    'barber' => (string)($barbers[0]['id'] ?? ''),
    'date' => valid_date(get('d')) && get('d') >= date('Y-m-d') ? get('d') : date('Y-m-d'), 'time' => '',
    'name' => '', 'phone' => '', 'note' => '', 'force' => '',
];
$qty = [];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_check();
    foreach ($v as $k => $_) $v[$k] = post($k);
    foreach ((array)($_POST['qty'] ?? []) as $sid => $n) $qty[(int)$sid] = max(0, min(MAX_ITEMS_PER_BOOKING, (int)$n));
    $barberId = $own ? (int)$u['barber_id'] : (int)$v['barber'];
    $phone = normalize_phone($v['phone']);
    $cart = build_cart($qty);

    $err = '';
    if (!$barberId) $err = 'Choose a barber.';
    elseif (!$cart['items']) $err = 'Choose at least one service.';
    elseif (!valid_date($v['date']) || !valid_time($v['time'])) $err = 'Choose a day and time.';
    elseif (mb_strlen($v['name']) < 2) $err = 'Enter the customer’s name.';
    elseif (strlen($phone) < 11) $err = 'Enter a valid phone number.';

    if (!$err) {
        $res = create_appointment($barberId, $cart, $v['date'], $v['time'], mb_substr($v['name'], 0, 100), $phone, mb_substr($v['note'], 0, 255), 'admin', $v['force'] === '1');
        if (is_array($res)) {
            flash('Booking added. Code: ' . $res['code']);
            redirect('admin/index.php?d=' . $v['date']);
        }
        $err = $res;
    }
    flash($err, 'err');
}

$pageTitle = 'New booking';
$nav = 'today';
require ROOT . '/inc/admin_header.php';
?>
<div class="day-head">
  <div>
    <a class="back-link" href="<?= e(url('admin/index.php?d=' . $v['date'])) ?>"><?= icon('chev-left', 16) ?> Back to the schedule</a>
    <h1 class="page-title">New booking</h1>
  </div>
</div>

<?php if (!$barbers || !$services): ?>
  <p class="empty card">Add at least one barber and one service first.</p>
<?php else: ?>
<form method="post" class="nb" id="adminBooking" data-api="<?= e(url('api/slots.php')) ?>" data-currency="<?= e(setting('currency')) ?>" novalidate>
  <?= csrf_field() ?>
  <div class="nb-main">

    <section class="nb-sec">
      <h2 class="nb-h"><span class="num">1</span> Barber</h2>
      <div class="pick-grid">
        <?php foreach ($barbers as $b): ?>
          <label class="pick" data-services="<?= e(implode(',', $map[$b['id']] ?? [])) ?>">
            <input type="radio" name="barber" value="<?= (int)$b['id'] ?>" data-name="<?= e($b['name']) ?>" <?= (string)$b['id'] === (string)$v['barber'] ? 'checked' : '' ?>>
            <?= barber_avatar($b, 'avatar avatar-sm') ?>
            <span class="pick-text"><strong><?= e($b['name']) ?></strong><?php if ($b['bio']): ?><small><?= e($b['bio']) ?></small><?php endif; ?></span>
          </label>
        <?php endforeach; ?>
      </div>
    </section>

    <section class="nb-sec">
      <h2 class="nb-h"><span class="num">2</span> Services <small>For several people, increase the number</small></h2>
      <div class="qty-list">
        <?php foreach ($services as $s): $n = (int)($qty[(int)$s['id']] ?? 0); ?>
          <div class="qty-row<?= $n ? ' is-on' : '' ?>" data-id="<?= (int)$s['id'] ?>">
            <span class="qty-name"><strong><?= e($s['name']) ?></strong> <span class="muted small"><?= (int)$s['duration_min'] ?> min · <?= e(money($s['price'])) ?></span></span>
            <span class="stepper">
              <button type="button" class="step-btn" data-d="-1" aria-label="Azalt">−</button>
              <input class="step-n" type="number" name="qty[<?= (int)$s['id'] ?>]" value="<?= $n ?>" min="0" max="<?= MAX_ITEMS_PER_BOOKING ?>"
                     data-name="<?= e($s['name']) ?>" data-duration="<?= (int)$s['duration_min'] ?>" data-price="<?= e((float)$s['price']) ?>" aria-label="<?= e($s['name']) ?> — say">
              <button type="button" class="step-btn" data-d="1" aria-label="Increase">+</button>
            </span>
          </div>
        <?php endforeach; ?>
      </div>
      <p class="small nb-warn" id="svcWarn" hidden>The selected barber does not offer some of these services.</p>
    </section>

    <section class="nb-sec">
      <h2 class="nb-h"><span class="num">3</span> Day and time</h2>
      <div class="row">
        <label>Day <input type="date" name="date" value="<?= e($v['date']) ?>" min="<?= date('Y-m-d') ?>" required></label>
        <div class="field">
          <span class="field-label-plain">Selected time</span>
          <div class="time-pick" id="timePick">
            <span class="time-pick-ico"><?= icon('clock', 20) ?></span>
            <span class="time-pick-val" id="timeShow"><?= $v['time'] !== '' ? e($v['time']) : 'Pick a time below' ?></span>
            <input type="time" name="time" value="<?= e($v['time']) ?>" step="300" id="timeInput" aria-label="Time">
          </div>
        </div>
      </div>
      <div class="slots slots-compact" id="adminSlots"><p class="muted small">Choose a service: free times will appear here.</p></div>
      <label class="check force-check"><input type="checkbox" name="force" value="1" id="forceTime" <?= $v['force'] === '1' ? 'checked' : '' ?>>
        Enter the time by hand (outside the schedule, e.g. after hours)</label>
    </section>

    <section class="nb-sec">
      <h2 class="nb-h"><span class="num">4</span> Customer</h2>
      <div class="row">
        <label>Name <input name="name" value="<?= e($v['name']) ?>" required maxlength="100" autocomplete="off" placeholder="e.g. John Smith"></label>
        <label>Phone <input name="phone" type="tel" value="<?= e($v['phone']) ?>" required placeholder="050 123 45 67" inputmode="tel"></label>
      </div>
      <label>Note (optional) <input name="note" value="<?= e($v['note']) ?>" maxlength="255" placeholder="e.g. Fade, short on the sides"></label>
    </section>
  </div>

  <aside class="nb-side">
    <div class="nb-sum card">
      <h2>Summary</h2>
      <dl class="sum-list">
        <dt><?= icon('user', 16) ?> Barber</dt><dd data-sum="barber">—</dd>
        <dt><?= icon('scissors', 16) ?> Service</dt><dd data-sum="services">—</dd>
        <dt><?= icon('cal', 16) ?> Time</dt><dd data-sum="when">—</dd>
        <dt><?= icon('clock', 16) ?> Duration</dt><dd data-sum="duration">—</dd>
      </dl>
      <div class="sum-total"><span>Total</span><strong data-sum="total">0 <?= e(setting('currency')) ?></strong></div>
      <button class="btn btn-primary btn-wide" id="nbSubmit"><?= icon('check', 18) ?> Add booking</button>
      <a class="btn btn-link btn-wide" href="<?= e(url('admin/index.php?d=' . $v['date'])) ?>">Cancel</a>
    </div>
  </aside>
</form>
<?php endif; ?>
<?php require ROOT . '/inc/admin_footer.php'; ?>
