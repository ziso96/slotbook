<?php
require __DIR__ . '/inc/bootstrap.php';

$services = q('SELECT * FROM services WHERE active = 1 ORDER BY sort, name')->fetchAll();
$barbers = q('SELECT * FROM barbers WHERE active = 1 ORDER BY sort, name')->fetchAll();
$map = [];
foreach (q('SELECT barber_id, service_id FROM barber_services')->fetchAll() as $r) {
    $map[$r['barber_id']][] = (int)$r['service_id'];
}

$old = $_SESSION['old'] ?? [];
unset($_SESSION['old']);

$pageTitle = 'Book a slot';
$withIntro = true; // intro animation (home page only)
require ROOT . '/inc/public_header.php';
?>
<main class="wrap">
  <section class="intro">
    <span class="eyebrow">Online booking</span>
    <h1><?= e(setting('shop_name')) ?></h1>
    <?php if (setting('shop_tagline') !== ''): ?><p class="lead"><?= e(setting('shop_tagline')) ?></p><?php endif; ?>
    <?php if (setting('booking_note') !== ''): ?><p class="note"><?= nl2br(e(setting('booking_note'))) ?></p><?php endif; ?>
  </section>

  <?= render_flash() ?>

  <?php if (!$services || !$barbers): ?>
    <div class="card"><p>Online booking is not active yet. Please give us a call<?= setting('shop_phone') !== '' ? ': <a href="tel:' . e(setting('shop_phone')) . '">' . e(setting('shop_phone')) . '</a>' : '' ?>.</p></div>
  <?php else: ?>

  <form id="booking" method="post" action="<?= e(url('book.php')) ?>" novalidate
        data-api="<?= e(url('api/slots.php')) ?>" data-prices="<?= setting('show_prices') === '0' ? '0' : '1' ?>">
    <?= csrf_field() ?>
    <input type="text" name="website" class="hp" tabindex="-1" autocomplete="off" aria-hidden="true">

    <fieldset class="step" data-step="service">
      <legend><span class="num">1</span> Choose a service</legend>
      <div class="step-hint">
        <svg viewBox="0 0 24 24" width="20" height="20" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" aria-hidden="true"><circle cx="9" cy="8" r="3.2"/><path d="M3 20c0-3.3 2.7-6 6-6s6 2.7 6 6"/><circle cx="17.5" cy="9.5" r="2.4"/><path d="M16 14.2c3 .2 5 2.6 5 5.8"/></svg>
        <span><b>Coming with someone?</b> After choosing a service, increase the <b>number of people</b>. For example, if you and your son both want a haircut, choose <b>2 people</b> for “Haircut”. You can also combine different services. The same barber will serve you one after another.</span>
      </div>
      <div class="opts">
        <?php foreach ($services as $s): $q = (int)($old['qty'][$s['id']] ?? 0); ?>
          <div class="opt svc<?= $q ? ' is-checked' : '' ?>" data-id="<?= (int)$s['id'] ?>" data-name="<?= e($s['name']) ?>"
               data-price="<?= e((float)$s['price']) ?>" data-duration="<?= (int)$s['duration_min'] ?>" tabindex="0" role="button" aria-pressed="<?= $q ? 'true' : 'false' ?>">
            <input type="hidden" name="qty[<?= (int)$s['id'] ?>]" value="<?= $q ?>">
            <span class="opt-main">
              <span class="opt-title"><?= e($s['name']) ?></span>
              <span class="opt-sub"><?= $s['description'] ? e($s['description']) . ' · ' : '' ?><?= (int)$s['duration_min'] ?> min</span>
            </span>
            <span class="opt-side">
              <?php if (setting('show_prices') !== '0'): ?><span class="price"><?= e(money($s['price'])) ?></span><?php endif; ?>
              <span class="people">
                <span class="people-label">How many people?</span>
                <span class="stepper" aria-label="Number of people">
                  <button type="button" class="step-btn" data-d="-1" aria-label="One person less">−</button>
                  <span class="step-n"><?= max(1, $q) ?></span>
                  <button type="button" class="step-btn" data-d="1" aria-label="One person more">+</button>
                </span>
              </span>
            </span>
          </div>
        <?php endforeach; ?>
      </div>
      <div class="cart-total" id="cartTotal" hidden></div>
    </fieldset>

    <fieldset class="step is-locked" data-step="barber">
      <legend><span class="num">2</span> Choose a barber</legend>
      <div class="opts opts-barbers">
        <?php if (count($barbers) > 1): ?>
        <label class="opt">
          <input type="radio" name="barber" value="0" data-name="First available barber">
          <span class="avatar avatar-text avatar-any">?</span>
          <span class="opt-main">
            <span class="opt-title">Any barber</span>
            <span class="opt-sub">First available barber</span>
          </span>
        </label>
        <?php endif; ?>
        <?php foreach ($barbers as $b): ?>
          <label class="opt" data-services="<?= e(implode(',', $map[$b['id']] ?? [])) ?>">
            <input type="radio" name="barber" value="<?= (int)$b['id'] ?>" data-name="<?= e($b['name']) ?>">
            <?= barber_avatar($b) ?>
            <span class="opt-main">
              <span class="opt-title"><?= e($b['name']) ?></span>
              <?php if ($b['bio']): ?><span class="opt-sub"><?= e($b['bio']) ?></span><?php endif; ?>
            </span>
          </label>
        <?php endforeach; ?>
      </div>
    </fieldset>

    <fieldset class="step is-locked" data-step="time">
      <legend><span class="num">3</span> Day and time</legend>
      <div class="days-nav">
        <button type="button" class="days-arrow" data-dir="-1" aria-label="Previous days" disabled>‹</button>
        <div class="days" id="days" role="listbox" aria-label="Day">
          <?php for ($i = 0; $i <= (int)setting('booking_days'); $i++):
              $t = strtotime("+$i days"); $d = date('Y-m-d', $t); ?>
            <button type="button" class="day" data-date="<?= $d ?>" disabled>
              <span class="day-w"><?= $i === 0 ? 'Today' : ($i === 1 ? 'Tomorrow' : WEEKDAYS_SHORT[(int)date('N', $t)]) ?></span>
              <span class="day-n"><?= date('j', $t) ?></span>
              <span class="day-m"><?= mb_substr(MONTHS[(int)date('n', $t)], 0, 3) ?></span>
              <span class="day-tag"></span>
              <span class="day-load" aria-hidden="true"><i></i></span>
            </button>
          <?php endfor; ?>
        </div>
        <button type="button" class="days-arrow" data-dir="1" aria-label="Next days">›</button>
      </div>
      <input type="hidden" name="date" id="date">
      <div class="slots" id="slots"><p class="muted">Choose a day first.</p></div>
      <div class="slot-legend" id="slotLegend" hidden>
        <span><i class="lg lg-free"></i> Free</span>
        <span><i class="lg lg-busy"></i> Taken</span>
        <span><i class="lg lg-sel"></i> Selected</span>
      </div>
    </fieldset>

    <fieldset class="step is-locked" data-step="contact">
      <legend><span class="num">4</span> Your details</legend>
      <div class="summary" id="summary"></div>
      <div class="row">
        <label>Your name
          <input name="name" required maxlength="100" autocomplete="name" value="<?= e($old['name'] ?? '') ?>">
        </label>
        <label>Phone
          <input name="phone" type="tel" required maxlength="30" autocomplete="tel" inputmode="tel" placeholder="050 123 45 67" value="<?= e($old['phone'] ?? '') ?>">
        </label>
      </div>
      <label>Note (optional)
        <input name="note" maxlength="255" value="<?= e($old['note'] ?? '') ?>">
      </label>
      <button class="btn btn-primary btn-wide" type="submit">Confirm booking</button>
    </fieldset>
  </form>
  <?php endif; ?>

  <section class="idea-card">
    <span class="idea-ico"><?= icon('bulb', 26) ?></span>
    <div class="idea-text">
      <strong>Let’s improve the system together</strong>
      <span>Was booking easy? What should we add or change? Customers and barbers can both share their thoughts.</span>
    </div>
    <button type="button" class="btn btn-primary" data-feedback><?= icon('send', 16) ?> Send a suggestion</button>
  </section>
</main>
<script src="<?= e(url('assets/booking.js')) ?>?v=<?= filemtime(ROOT . '/assets/booking.js') ?>"></script>
<?php require ROOT . '/inc/public_footer.php'; ?>
