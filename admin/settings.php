<?php
require __DIR__ . '/../inc/bootstrap.php';
$u = require_login(true);

$fields = [
    'shop_name'      => ['Shop name', 'text'],
    'shop_tagline'   => ['Tagline', 'text'],
    'shop_address'   => ['Address', 'text'],
    'map_link'       => ['Map link (Google/Apple Maps)', 'url'],
    'shop_phone'     => ['Phone', 'text'],
    'shop_instagram' => ['Instagram username', 'text'],
    'booking_note'   => ['Note on the booking page', 'textarea'],
    'logo_font'      => ['Logo font', 'font'],
    'accent'         => ['Brand colour', 'color'],
    'currency'       => ['Currency symbol', 'text'],
    'show_prices'    => ['Show prices on the site', 'check'],
    'slot_step'      => ['Default slot interval (min); can also be set per barber', 'number'],
    'booking_days'   => ['How many days ahead customers can book', 'number'],
    'min_notice'     => ['Minimum notice in minutes', 'number'],
    'cancel_hours'   => ['Hours before the booking until which customers can cancel', 'number'],
    'max_active_per_phone' => ['Maximum active bookings per phone number', 'number'],
];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_check();

    if (post('action') === 'demo_seed') {
        $n = demo_seed();
        flash($n ? "$n sample bookings created (the past 7 days and the next 7 days)." : 'Sample data needs an active barber and service.', $n ? 'ok' : 'err');
        redirect('admin/index.php');
    }
    if (post('action') === 'demo_clear') {
        flash(demo_clear() . ' sample bookings deleted.');
        redirect('admin/settings.php');
    }

    if (post('action') === 'password') {
        $me = q('SELECT * FROM users WHERE id = ?', [$u['id']])->fetch();
        if (!password_verify(post('current'), $me['password_hash'])) {
            flash('Wrong current password.', 'err');
        } elseif (strlen(post('new')) < 8) {
            flash('The new password must be at least 8 characters.', 'err');
        } else {
            q('UPDATE users SET password_hash = ? WHERE id = ?', [password_hash(post('new'), PASSWORD_DEFAULT), $u['id']]);
            flash('Password changed.');
        }
        redirect('admin/settings.php');
    }

    foreach ($fields as $k => [$label, $type]) {
        $val = post($k);
        if ($type === 'number') $val = (string)max(0, (int)$val);
        if ($type === 'check') $val = post($k) === '1' ? '1' : '0';
        if ($type === 'font' && !isset(LOGO_FONTS[$val])) $val = LOGO_FONT_DEFAULT;
        if ($type === 'color' && !preg_match('/^#[0-9a-fA-F]{6}$/', $val)) $val = SETTING_DEFAULTS['accent'];
        if ($type === 'url' && $val !== '' && !preg_match('~^https?://~i', $val)) $val = '';
        if ($k === 'slot_step') $val = (string)max(5, min(120, (int)$val));
        if ($k === 'booking_days') $val = (string)max(1, min(120, (int)$val));
        if ($k === 'shop_name' && $val === '') continue;
        save_setting($k, mb_substr($val, 0, 1000));
    }
    flash('Settings saved.');
    redirect('admin/settings.php');
}

$pageTitle = 'Settings';
$nav = 'settings';
require ROOT . '/inc/admin_header.php';
?>
<h1 class="page-title">Settings</h1>

<form method="post" class="card form">
  <?= csrf_field() ?>
  <h2>Shop</h2>
  <?php foreach ($fields as $k => [$label, $type]): if ($type === 'number') continue; ?>
    <?php if ($type === 'check'): $on = setting($k) !== '0'; ?>
      <label class="toggle-card<?= $on ? ' is-on' : '' ?>">
        <span class="toggle-ico"><?= icon('tag', 22) ?></span>
        <span class="toggle-text">
          <strong><?= e($label) ?></strong>
          <span class="toggle-state" data-on="On: customers see service prices" data-off="Off: customers do not see prices">
            <?= $on ? 'On: customers see service prices' : 'Off: customers do not see prices' ?>
          </span>
          <small>Prices are always visible in the panel.</small>
        </span>
        <span class="switch switch-lg"><input type="checkbox" name="<?= $k ?>" value="1" <?= $on ? 'checked' : '' ?>><span></span></span>
      </label>
    <?php elseif ($type === 'font'): ?>
      <label><?= e($label) ?>
        <select name="<?= $k ?>" id="logoFont">
          <?php foreach (LOGO_FONTS as $fk => $fd): ?>
            <option value="<?= $fk ?>" data-family="<?= e($fd[1]) ?>" data-css="<?= e($fd[3]) ?>" data-gf="<?= e($fd[2]) ?>" data-scale="<?= e($fd[4] ?? 1) ?>" <?= (setting($k) ?: LOGO_FONT_DEFAULT) === $fk ? 'selected' : '' ?>><?= e($fd[0]) ?></option>
          <?php endforeach; ?>
        </select>
        <small>Every option renders accented letters (Ə, Ğ, Ş, İ, Ö, Ü, Ç) correctly.</small>
      </label>
      <div class="logo-preview" id="logoPreview"><span><?= e(setting('shop_name')) ?></span></div>
    <?php else: ?>
    <label><?= e($label) ?>
      <?php if ($type === 'textarea'): ?>
        <textarea name="<?= $k ?>" rows="3"><?= e(setting($k)) ?></textarea>
      <?php else: ?>
        <input type="<?= $type ?>" name="<?= $k ?>" value="<?= e(setting($k)) ?>">
      <?php endif; ?>
    </label>
    <?php endif; ?>
  <?php endforeach; ?>

  <h2>Booking rules</h2>
  <?php
    $ruleMeta = [
      'slot_step'            => ['Slot interval', 'min', 'The step between free times (can also be set per barber)', 5, 120, 5],
      'booking_days'         => ['Booking window', 'days', 'How many days ahead customers can book', 1, 120, 1],
      'min_notice'           => ['Minimum notice', 'min', 'How many minutes from now the earliest booking can be', 0, 1440, 5],
      'cancel_hours'         => ['Online cancellation', 'hours', 'Up to how many hours before the booking customers can cancel themselves', 0, 168, 1],
      'max_active_per_phone' => ['Limit per number', 'bookings', 'Maximum active bookings per phone number at a time', 1, 20, 1],
    ];
  ?>
  <div class="rules">
    <?php foreach ($ruleMeta as $k => [$title, $unit, $hint, $min, $max, $step]): ?>
      <label class="rule">
        <span class="rule-title"><?= e($title) ?></span>
        <span class="unit-input">
          <input type="number" name="<?= $k ?>" value="<?= e(setting($k)) ?>" min="<?= $min ?>" max="<?= $max ?>" step="<?= $step ?>" inputmode="numeric">
          <span class="unit"><?= e($unit) ?></span>
        </span>
        <span class="rule-hint"><?= e($hint) ?></span>
      </label>
    <?php endforeach; ?>
  </div>
  <button class="btn btn-primary">Save</button>
</form>

<form method="post" class="card form">
  <?= csrf_field() ?>
  <input type="hidden" name="action" value="password">
  <h2>Change password</h2>
  <div class="row">
    <label>Current password <input type="password" name="current" required autocomplete="current-password"></label>
    <label>New password <input type="password" name="new" required minlength="8" autocomplete="new-password"></label>
  </div>
  <button class="btn">Change</button>
</form>

<?php $demoCount = (int)q('SELECT COUNT(*) FROM appointments WHERE is_demo = 1')->fetchColumn(); ?>
<div class="card">
  <h2>Sample data</h2>
  <p class="small muted">Creates fake bookings for the past 7 days and the next 7 days, to demo or test the system: schedules fill up to about half, and the site shows both taken and free times.
     Sample bookings are marked and removed with one button; real bookings are not touched.</p>
  <div class="form-actions">
    <form method="post" class="inline"><?= csrf_field() ?><input type="hidden" name="action" value="demo_seed">
      <button class="btn">Create sample bookings</button></form>
    <?php if ($demoCount): ?>
    <form method="post" class="inline"><?= csrf_field() ?><input type="hidden" name="action" value="demo_clear">
      <button class="btn btn-ghost-danger" data-confirm="Delete <?= $demoCount ?> sample bookings?">Delete samples (<?= $demoCount ?>)</button></form>
    <?php endif; ?>
  </div>
</div>

<div class="card">
  <h2>Link for customers</h2>
  <p>Put this link in your Instagram bio, WhatsApp status or Google Maps profile:</p>
  <?php $public = (isset($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off' ? 'https' : 'http') . '://' . ($_SERVER['HTTP_HOST'] ?? 'localhost') . url(''); ?>
  <p><input readonly value="<?= e($public) ?>" onclick="this.select()" class="mono"></p>
</div>
<?php require ROOT . '/inc/admin_footer.php'; ?>
