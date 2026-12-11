<?php
require __DIR__ . '/../inc/bootstrap.php';
require_login(true);

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_check();
    $id = (int)post('id');

    if (post('action') === 'delete' && $id) {
        if ((int)q('SELECT COUNT(*) FROM appointments WHERE service_id = ?', [$id])->fetchColumn()) {
            q('UPDATE services SET active = 0 WHERE id = ?', [$id]);
            flash('The service has bookings, so it was deactivated instead of deleted.');
        } else {
            q('DELETE FROM services WHERE id = ?', [$id]);
            flash('Service deleted.');
        }
        redirect('admin/services.php');
    }

    $name = mb_substr(post('name'), 0, 100);
    $dur = max(5, min(600, (int)post('duration_min')));
    $price = max(0, (float)str_replace(',', '.', post('price')));
    if (mb_strlen($name) < 2) {
        flash('Enter the service name.', 'err');
        redirect('admin/services.php');
    }
    $data = [$name, mb_substr(post('description'), 0, 255) ?: null, $dur, $price, post('active') === '1' ? 1 : 0, (int)post('sort')];
    if ($id) {
        q('UPDATE services SET name=?, description=?, duration_min=?, price=?, active=?, sort=? WHERE id=?', array_merge($data, [$id]));
    } else {
        q('INSERT INTO services (name, description, duration_min, price, active, sort) VALUES (?,?,?,?,?,?)', $data);
        $newId = (int)db()->lastInsertId();
        // Link a new service to all active barbers automatically
        q('INSERT IGNORE INTO barber_services (barber_id, service_id) SELECT id, ? FROM barbers WHERE active = 1', [$newId]);
    }
    flash('Saved.');
    redirect('admin/services.php');
}

$list = q('SELECT * FROM services ORDER BY active DESC, sort, name')->fetchAll();
$edit = (int)get('id');

$pageTitle = 'Services';
$nav = 'services';
require ROOT . '/inc/admin_header.php';

$form = function (array $s) {
    ?>
    <form method="post" class="card form service-form">
      <?= csrf_field() ?>
      <input type="hidden" name="id" value="<?= (int)$s['id'] ?>">
      <div class="row row-4">
        <label class="grow">Name <input name="name" value="<?= e($s['name']) ?>" required maxlength="100"></label>
        <label>Duration (min) <input type="number" name="duration_min" min="5" max="600" step="5" value="<?= (int)$s['duration_min'] ?>"></label>
        <label>Price <input name="price" inputmode="decimal" value="<?= e(rtrim(rtrim(number_format((float)$s['price'], 2, '.', ''), '0'), '.')) ?>"></label>
        <label>Order <input type="number" name="sort" value="<?= (int)$s['sort'] ?>"></label>
      </div>
      <label>Description <input name="description" value="<?= e($s['description']) ?>" maxlength="255"></label>
      <div class="form-actions">
        <label class="check"><input type="checkbox" name="active" value="1" <?= $s['active'] ? 'checked' : '' ?>> Active</label>
        <button class="btn btn-primary"><?= $s['id'] ? 'Save' : 'Add' ?></button>
        <?php if ($s['id']): ?>
          <a class="btn btn-link" href="?">Cancel</a>
          <button class="btn btn-ghost-danger" name="action" value="delete" data-confirm="Delete the service?" formnovalidate><?= icon('trash', 15) ?> Delete</button>
        <?php endif; ?>
      </div>
    </form>
    <?php
};
?>
<h1 class="page-title">Services</h1>

<div class="table-wrap">
<table class="table">
  <thead><tr><th>Service</th><th>Duration</th><th>Price</th><th>Status</th><th></th></tr></thead>
  <tbody>
  <?php foreach ($list as $s): ?>
    <?php if ($edit === (int)$s['id']): ?>
      <tr><td colspan="5"><?php $form($s); ?></td></tr>
    <?php else: ?>
    <tr class="<?= $s['active'] ? '' : 'is-off' ?>">
      <td><strong><?= e($s['name']) ?></strong><?php if ($s['description']): ?><div class="small muted"><?= e($s['description']) ?></div><?php endif; ?></td>
      <td><?= (int)$s['duration_min'] ?> min</td>
      <td><?= e(money($s['price'])) ?></td>
      <td><?= $s['active'] ? 'Active' : '<span class="muted">Inactive</span>' ?></td>
      <td class="right"><a class="btn btn-sm btn-edit" href="?id=<?= (int)$s['id'] ?>" title="Edit"><?= icon('edit', 15) ?> <span>Edit</span></a></td>
    </tr>
    <?php endif; ?>
  <?php endforeach; ?>
  <?php if (!$list): ?><tr><td colspan="5" class="empty">No services yet.</td></tr><?php endif; ?>
  </tbody>
</table>
</div>

<h2>New service</h2>
<?php $form(['id' => 0, 'name' => '', 'description' => '', 'duration_min' => 30, 'price' => 0, 'active' => 1, 'sort' => count($list) + 1]); ?>

<?php require ROOT . '/inc/admin_footer.php'; ?>
