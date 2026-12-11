<?php
require __DIR__ . '/../inc/bootstrap.php';
require_login(true);

$services = q('SELECT * FROM services ORDER BY sort, name')->fetchAll();
$editId = (int)get('id');
$isNew = get('new') === '1';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_check();
    $id = (int)post('id');

    if (post('action') === 'delete' && $id) {
        $has = (int)q('SELECT COUNT(*) FROM appointments WHERE barber_id = ?', [$id])->fetchColumn();
        if ($has) {
            q('UPDATE barbers SET active = 0 WHERE id = ?', [$id]);
            flash('The barber has booking history, so they were deactivated instead of deleted.');
        } else {
            q('DELETE FROM barbers WHERE id = ?', [$id]);
            flash('Barber deleted.');
        }
        redirect('admin/barbers.php');
    }

    $name = mb_substr(post('name'), 0, 100);
    if (mb_strlen($name) < 2) {
        flash('Enter a name.', 'err');
        redirect('admin/barbers.php?' . ($id ? 'id=' . $id : 'new=1'));
    }
    $step = (int)post('slot_step');
    $step = in_array($step, SLOT_STEPS, true) ? $step : null;              // null = global setting
    $buffer = in_array((int)post('buffer_min'), BUFFER_STEPS, true) ? (int)post('buffer_min') : 0;
    $data = [$name, mb_substr(post('phone'), 0, 30) ?: null, mb_substr(post('bio'), 0, 255) ?: null, post('active') === '1' ? 1 : 0, (int)post('sort'), $step, $buffer];

    $pdo = db();
    $pdo->beginTransaction();
    if ($id) {
        q('UPDATE barbers SET name=?, phone=?, bio=?, active=?, sort=?, slot_step=?, buffer_min=? WHERE id=?', array_merge($data, [$id]));
    } else {
        q('INSERT INTO barbers (name, phone, bio, active, sort, slot_step, buffer_min) VALUES (?,?,?,?,?,?,?)', $data);
        $id = (int)$pdo->lastInsertId();
    }

    // Services
    q('DELETE FROM barber_services WHERE barber_id = ?', [$id]);
    foreach ((array)($_POST['services'] ?? []) as $sid) {
        q('INSERT IGNORE INTO barber_services (barber_id, service_id) VALUES (?,?)', [$id, (int)$sid]);
    }

    // Weekly schedule
    q('DELETE FROM working_hours WHERE barber_id = ?', [$id]);
    foreach (WEEKDAYS as $d => $_) {
        $h = $_POST['hours'][$d] ?? [];
        if (empty($h['on'])) continue;
        $s = (string)($h['start'] ?? ''); $en = (string)($h['end'] ?? '');
        $bs = (string)($h['bstart'] ?? ''); $be = (string)($h['bend'] ?? '');
        if (!valid_time($s) || !valid_time($en) || $s >= $en) continue;
        if (!valid_time($bs) || !valid_time($be) || $bs >= $be) { $bs = null; $be = null; }
        q('INSERT INTO working_hours (barber_id, weekday, start_time, end_time, break_start, break_end) VALUES (?,?,?,?,?,?)', [$id, $d, $s, $en, $bs, $be]);
    }

    // Photo
    if (!empty($_FILES['photo']['tmp_name']) && is_uploaded_file($_FILES['photo']['tmp_name'])) {
        $info = @getimagesize($_FILES['photo']['tmp_name']);
        $ext = [IMAGETYPE_JPEG => 'jpg', IMAGETYPE_PNG => 'png', IMAGETYPE_WEBP => 'webp'][$info[2] ?? 0] ?? null;
        if ($ext && $_FILES['photo']['size'] <= 3 * 1024 * 1024) {
            if (!is_dir(ROOT . '/uploads')) mkdir(ROOT . '/uploads', 0755, true);
            $fname = 'b' . $id . '_' . bin2hex(random_bytes(4)) . '.' . $ext;
            if (move_uploaded_file($_FILES['photo']['tmp_name'], ROOT . '/uploads/' . $fname)) {
                $old = q('SELECT photo FROM barbers WHERE id = ?', [$id])->fetchColumn();
                if ($old && is_file(ROOT . '/uploads/' . basename($old))) @unlink(ROOT . '/uploads/' . basename($old));
                q('UPDATE barbers SET photo = ? WHERE id = ?', [$fname, $id]);
            }
        } else {
            flash('The photo must be JPG/PNG/WEBP and under 3 MB.', 'err');
        }
    }
    if (post('remove_photo') === '1') q('UPDATE barbers SET photo = NULL WHERE id = ?', [$id]);

    // Panel access (optional)
    $login = post('login');
    $pass = post('password');
    $existing = q("SELECT * FROM users WHERE barber_id = ? AND role = 'barber'", [$id])->fetch();
    if ($login !== '') {
        $taken = q('SELECT id FROM users WHERE username = ? AND id <> ?', [$login, $existing['id'] ?? 0])->fetchColumn();
        if ($taken || !preg_match('/^[A-Za-z0-9_.]{3,50}$/', $login)) {
            flash('The login is taken or invalid (3–50 characters: letters, digits, _ .).', 'err');
        } elseif ($existing) {
            q('UPDATE users SET username = ? WHERE id = ?', [$login, $existing['id']]);
            if ($pass !== '') {
                if (strlen($pass) >= 8) q('UPDATE users SET password_hash = ? WHERE id = ?', [password_hash($pass, PASSWORD_DEFAULT), $existing['id']]);
                else flash('The password must be at least 8 characters, so it was not changed.', 'err');
            }
        } elseif (strlen($pass) >= 8) {
            q("INSERT INTO users (username, password_hash, role, barber_id) VALUES (?,?,'barber',?)", [$login, password_hash($pass, PASSWORD_DEFAULT), $id]);
        } else {
            flash('Enter a password of at least 8 characters to give the barber access.', 'err');
        }
    } elseif ($existing && post('remove_login') === '1') {
        q('DELETE FROM users WHERE id = ?', [$existing['id']]);
    }

    $pdo->commit();
    flash('Saved.');
    redirect('admin/barbers.php?id=' . $id);
}

$pageTitle = 'Barbers';
$nav = 'barbers';
require ROOT . '/inc/admin_header.php';

if ($editId || $isNew):
    $b = $editId ? q('SELECT * FROM barbers WHERE id = ?', [$editId])->fetch() : null;
    if ($editId && !$b) { echo '<p class="empty">Not found.</p>'; require ROOT . '/inc/admin_footer.php'; exit; }
    $b = $b ?: ['id' => 0, 'name' => '', 'phone' => '', 'bio' => '', 'photo' => null, 'active' => 1, 'sort' => 0, 'slot_step' => null, 'buffer_min' => 0];
    $mine = $b['id'] ? q('SELECT service_id FROM barber_services WHERE barber_id = ?', [$b['id']])->fetchAll(PDO::FETCH_COLUMN) : array_column($services, 'id');
    $hours = [];
    if ($b['id']) {
        foreach (q('SELECT * FROM working_hours WHERE barber_id = ?', [$b['id']])->fetchAll() as $h) $hours[$h['weekday']] = $h;
    } else {
        for ($d = 1; $d <= 6; $d++) $hours[$d] = ['start_time' => '10:00', 'end_time' => '20:00', 'break_start' => '14:00', 'break_end' => '15:00'];
    }
    $acc = $b['id'] ? q("SELECT username FROM users WHERE barber_id = ? AND role = 'barber'", [$b['id']])->fetchColumn() : false;
?>
  <p><a href="<?= e(url('admin/barbers.php')) ?>">‹ All barbers</a></p>
  <h1 class="page-title"><?= $b['id'] ? e($b['name']) : 'New barber' ?></h1>

  <form method="post" enctype="multipart/form-data" class="form">
    <?= csrf_field() ?>
    <input type="hidden" name="id" value="<?= (int)$b['id'] ?>">

    <div class="card">
      <h2>Details</h2>
      <div class="row">
        <label>Name <input name="name" value="<?= e($b['name']) ?>" required maxlength="100"></label>
        <label>Phone <input name="phone" value="<?= e($b['phone']) ?>" maxlength="30"></label>
      </div>
      <label>Short description <input name="bio" value="<?= e($b['bio']) ?>" maxlength="255" placeholder="e.g. Fades and classic cuts"></label>
      <div class="row">
        <label>Photo <input type="file" name="photo" accept="image/jpeg,image/png,image/webp"></label>
        <label>Order <input type="number" name="sort" value="<?= (int)$b['sort'] ?>"><small>Lower numbers are shown first</small></label>
      </div>
      <?php if ($b['photo']): ?>
        <div class="photo-row"><?= barber_avatar($b) ?> <label class="check"><input type="checkbox" name="remove_photo" value="1"> Remove photo</label></div>
      <?php endif; ?>
      <label class="check"><input type="checkbox" name="active" value="1" <?= $b['active'] ? 'checked' : '' ?>> Active (shown on the site)</label>
    </div>

    <div class="card">
      <h2>Services</h2>
      <?php if (!$services): ?><p class="muted">Add a service first.</p><?php endif; ?>
      <div class="checks">
        <?php foreach ($services as $s): ?>
          <label class="check"><input type="checkbox" name="services[]" value="<?= (int)$s['id'] ?>" <?= in_array($s['id'], $mine) ? 'checked' : '' ?>> <?= e($s['name']) ?></label>
        <?php endforeach; ?>
      </div>
    </div>

    <div class="card">
      <h2>Appointments</h2>
      <div class="row">
        <label>Slot interval
          <select name="slot_step">
            <option value="0">Global setting (<?= (int)setting('slot_step') ?> min)</option>
            <?php foreach (SLOT_STEPS as $st): ?>
              <option value="<?= $st ?>" <?= (int)($b['slot_step'] ?? 0) === $st ? 'selected' : '' ?>>every <?= $st ?> minutes</option>
            <?php endforeach; ?>
          </select>
          <small>The step between bookable times: choose 30 for 10:00, 10:30, 11:00…</small>
        </label>
        <label>Break between customers
          <select name="buffer_min">
            <?php foreach (BUFFER_STEPS as $bf): ?>
              <option value="<?= $bf ?>" <?= (int)($b['buffer_min'] ?? 0) === $bf ? 'selected' : '' ?>><?= $bf ? $bf . ' minutes' : 'No break' ?></option>
            <?php endforeach; ?>
          </select>
          <small>Free time after each customer for cleaning / preparing.</small>
        </label>
      </div>
      <p class="small muted">The time spent on a customer is the service’s duration; you can change it in <a href="<?= e(url('admin/services.php')) ?>">Services</a>.</p>
    </div>

    <div class="card">
      <div class="card-head">
        <h2>Weekly working hours</h2>
        <button type="button" class="btn btn-sm" id="copyHours">Apply the first working day to all</button>
      </div>
      <div class="table-wrap">
      <table class="table hours">
        <thead><tr><th>Day</th><th>Works</th><th>Starts</th><th>Ends</th><th>Break starts</th><th>Break ends</th></tr></thead>
        <tbody>
        <?php foreach (WEEKDAYS as $d => $label): $h = $hours[$d] ?? null; ?>
          <tr class="<?= $h ? '' : 'is-off' ?>">
            <td><strong><?= e($label) ?></strong></td>
            <td><label class="switch"><input type="checkbox" name="hours[<?= $d ?>][on]" value="1" <?= $h ? 'checked' : '' ?>><span></span></label></td>
            <td><select name="hours[<?= $d ?>][start]"><?= time_options($h['start_time'] ?? '10:00') ?></select></td>
            <td><select name="hours[<?= $d ?>][end]"><?= time_options($h['end_time'] ?? '20:00') ?></select></td>
            <td><select name="hours[<?= $d ?>][bstart]"><option value="">—</option><?= time_options($h['break_start'] ?? null) ?></select></td>
            <td><select name="hours[<?= $d ?>][bend]"><option value="">—</option><?= time_options($h['break_end'] ?? null) ?></select></td>
          </tr>
        <?php endforeach; ?>
        </tbody>
      </table>
      </div>
      <p class="small muted">If the break stays “—”, there is no break. Use “Days off” for holidays.</p>
    </div>

    <div class="card">
      <h2>Panel access</h2>
      <p class="small muted">You can give the barber their own login to see their schedule and customers. They cannot see other barbers or the settings.</p>
      <div class="row">
        <label>Login <input name="login" value="<?= e($acc ?: '') ?>" autocomplete="off"></label>
        <label>Password <input name="password" type="password" autocomplete="new-password" placeholder="<?= $acc ? 'Type to change' : '' ?>"></label>
      </div>
      <?php if ($acc): ?><label class="check"><input type="checkbox" name="remove_login" value="1"> Remove access (the login must be cleared)</label><?php endif; ?>
    </div>

    <div class="form-actions">
      <button class="btn btn-primary">Save</button>
    </div>
  </form>

  <?php if ($b['id']): ?>
  <form method="post" class="danger-zone">
    <?= csrf_field() ?>
    <input type="hidden" name="id" value="<?= (int)$b['id'] ?>">
    <input type="hidden" name="action" value="delete">
    <button class="btn btn-ghost-danger" data-confirm="Delete the barber?">Delete barber</button>
  </form>
  <?php endif; ?>

<?php else:
    $list = q('SELECT b.*, (SELECT COUNT(*) FROM barber_services bs WHERE bs.barber_id = b.id) AS svc,
                (SELECT username FROM users u WHERE u.barber_id = b.id LIMIT 1) AS login
              FROM barbers b ORDER BY b.active DESC, b.sort, b.name')->fetchAll();
?>
  <div class="toolbar">
    <h1 class="page-title">Barbers</h1>
    <a class="btn btn-primary" href="?new=1">+ Add a barber</a>
  </div>
  <?php if (!$list): ?><p class="empty">No barbers yet.</p><?php endif; ?>
  <div class="list">
    <?php foreach ($list as $b): ?>
      <a class="list-item <?= $b['active'] ? '' : 'is-off' ?>" href="?id=<?= (int)$b['id'] ?>">
        <?= barber_avatar($b) ?>
        <span class="opt-main">
          <span class="opt-title"><?= e($b['name']) ?> <?= $b['active'] ? '' : '<span class="tag">inactive</span>' ?></span>
          <span class="opt-sub"><?= (int)$b['svc'] ?> services · every <?= (int)($b['slot_step'] ?: setting('slot_step')) ?> min<?= $b['buffer_min'] ? ' + ' . (int)$b['buffer_min'] . ' min break' : '' ?><?= $b['login'] ? ' · login: ' . e($b['login']) : '' ?></span>
        </span>
        <span class="btn btn-sm btn-edit"><?= icon('edit', 15) ?> <span>Edit</span></span>
      </a>
    <?php endforeach; ?>
  </div>
<?php endif; ?>
<?php require ROOT . '/inc/admin_footer.php'; ?>
