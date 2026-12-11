<?php
require __DIR__ . '/../inc/bootstrap.php';

if (current_user()) redirect('admin/index.php');

$error = '';
$username = '';
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_check();
    $username = post('username');
    $password = post('password');
    if (post('demo') === '1' && demo_available()) { $username = DEMO_USER; $password = DEMO_PASS; }
    // Simple protection: a 5-minute wait after 5 failed attempts
    $fails = array_filter($_SESSION['login_fails'] ?? [], function ($t) { return $t > time() - 300; });
    if (count($fails) >= 5) {
        $error = 'Too many failed attempts. Try again in 5 minutes.';
    } else {
        $user = q('SELECT * FROM users WHERE username = ?', [$username])->fetch();
        if ($user && password_verify($password, $user['password_hash'])) {
            session_regenerate_id(true);
            $_SESSION['uid'] = (int)$user['id'];
            unset($_SESSION['login_fails']);
            redirect('admin/index.php');
        }
        $fails[] = time();
        $_SESSION['login_fails'] = $fails;
        $left = 5 - count($fails);
        $error = 'Wrong username or password.' . ($left > 0 && $left < 3 ? " Attempts left: $left." : '');
    }
}
?>
<!doctype html>
<html lang="en">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<meta name="robots" content="noindex">
<title>Sign in: <?= e(setting('shop_name')) ?></title>
<?= head_assets() ?>
</head>
<body class="login-body">
<div class="pole"></div>
<main class="login-wrap">
  <section class="login-brand" aria-hidden="true">
    <div class="login-brand-in">
      <span class="login-pole"></span>
      <div class="brand login-logo"><?= e(setting('shop_name')) ?></div>
      <p class="login-tag"><?= e(setting('shop_tagline') !== '' ? setting('shop_tagline') : 'Booking panel') ?></p>
      <ul class="login-points">
        <li><?= icon('cal', 18) ?> All of the day’s bookings at a glance</li>
        <li><?= icon('scissors', 18) ?> Barbers, services and schedules</li>
        <li><?= icon('phone', 18) ?> One-click WhatsApp reminders for customers</li>
      </ul>
    </div>
  </section>

  <section class="login-panel">
    <form method="post" class="login-card" novalidate>
      <?= csrf_field() ?>
      <div class="login-head">
        <span class="login-ico"><?= icon('lock', 22) ?></span>
        <div>
          <h1>Panel access</h1>
          <p class="muted">Sign in with your admin or barber account.</p>
        </div>
      </div>

      <?php if (get('installed') === '1'): ?><div class="alert alert-ok">Installation complete. Sign in now.</div><?php endif; ?>
      <?php if ($error): ?><div class="alert alert-err" role="alert"><?= e($error) ?></div><?php endif; ?>

      <label class="login-field">Username
        <span class="input-ico"><?= icon('user', 18) ?>
          <input name="username" value="<?= e($username) ?>" required autocomplete="username" autocapitalize="none" spellcheck="false" <?= $username === '' ? 'autofocus' : '' ?>>
        </span>
      </label>
      <label class="login-field">Password
        <span class="input-ico"><?= icon('lock', 18) ?>
          <input name="password" type="password" required autocomplete="current-password" <?= $username !== '' ? 'autofocus' : '' ?>>
        </span>
      </label>

      <button class="btn btn-primary btn-wide login-btn">Sign in <?= icon('arrow-right', 18) ?></button>

      <?php if (demo_available()): ?>
      <div class="login-demo" aria-label="Demo account">
        <div class="login-demo-h"><b>Demo account</b> <span>to try it out</span></div>
        <dl>
          <dt>Username</dt><dd><code><?= e(DEMO_USER) ?></code></dd>
          <dt>Password</dt><dd><code><?= e(DEMO_PASS) ?></code></dd>
        </dl>
        <button type="submit" name="demo" value="1" class="btn btn-wide login-demo-btn" formnovalidate>Sign in as demo</button>
      </div>
      <?php endif; ?>

      <div class="login-foot">
        <span><?= icon('shield', 16) ?> Authorised users only</span>
        <a href="<?= e(url('')) ?>">‹ Back to the site</a>
        <span class="login-sig"><span class="made-by">Created by <a href="https://bulud.site" target="_blank" rel="noopener">Z!SO</a></span> <span class="ver">v<?= e(APP_VERSION) ?></span></span>
      </div>
    </form>
  </section>
</main>
<script src="<?= e(url('assets/admin.js')) ?>?v=<?= filemtime(ROOT . '/assets/admin.js') ?>"></script>
</body>
</html>
