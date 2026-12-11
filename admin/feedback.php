<?php
require __DIR__ . '/../inc/bootstrap.php';
require_login(true);

const FB_ROLES = ['customer' => 'Customer', 'barber' => 'Barber', 'other' => 'Other'];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_check();
    $id = (int)post('id');
    $act = post('action');
    if ($act === 'read_all') {
        q('UPDATE feedback SET read_at = ? WHERE read_at IS NULL', [date('Y-m-d H:i:s')]);
        flash('All suggestions marked as read.');
    } elseif ($act === 'read' && $id) {
        q('UPDATE feedback SET read_at = COALESCE(read_at, ?) WHERE id = ?', [date('Y-m-d H:i:s'), $id]);
    } elseif ($act === 'unread' && $id) {
        q('UPDATE feedback SET read_at = NULL WHERE id = ?', [$id]);
    } elseif ($act === 'delete' && $id) {
        q('DELETE FROM feedback WHERE id = ?', [$id]);
        flash('Suggestion deleted.');
    }
    redirect('admin/feedback.php' . (get('f') ? '?f=' . rawurlencode(get('f')) : ''));
}

$filter = in_array(get('f'), ['unread', 'customer', 'barber', 'other'], true) ? get('f') : '';
$where = '1=1';
if ($filter === 'unread') $where = 'f.read_at IS NULL';
elseif ($filter) $where = "f.role = " . db()->quote($filter);

$rows = q("SELECT f.*, u.username FROM feedback f LEFT JOIN users u ON u.id = f.user_id WHERE $where ORDER BY f.read_at IS NULL DESC, f.id DESC LIMIT 200")->fetchAll();
$counts = q("SELECT COUNT(*) total, SUM(read_at IS NULL) unread, SUM(role='customer') customer, SUM(role='barber') barber, SUM(role='other') other FROM feedback")->fetch();

$pageTitle = 'Suggestions';
$nav = 'feedback';
require ROOT . '/inc/admin_header.php';
?>
<div class="day-head">
  <div>
    <h1 class="page-title">Suggestions</h1>
    <p class="muted small" style="margin:0">Ideas sent by customers and barbers to improve the system.</p>
  </div>
  <?php if ((int)$counts['unread']): ?>
    <form method="post" class="inline"><?= csrf_field() ?><input type="hidden" name="action" value="read_all">
      <button class="btn btn-sm"><?= icon('check', 15) ?> Mark all as read</button></form>
  <?php endif; ?>
</div>

<nav class="tabs" aria-label="Filtr">
  <?php foreach (['' => ['All', $counts['total']], 'unread' => ['Unread', $counts['unread']], 'customer' => ['Customer', $counts['customer']], 'barber' => ['Barber', $counts['barber']], 'other' => ['Other', $counts['other']]] as $k => [$l, $n]): ?>
    <a class="tab<?= $filter === $k ? ' is-active' : '' ?>" href="?<?= $k ? 'f=' . $k : '' ?>"><?= e($l) ?> <span class="tab-n"><?= (int)$n ?></span></a>
  <?php endforeach; ?>
</nav>

<?php if (!$rows): ?>
  <div class="card empty-state">
    <?= icon('inbox', 34) ?>
    <p>No suggestions yet. Anyone can share an idea with the <b>“Send a suggestion”</b> button at the bottom of the site and the panel.</p>
  </div>
<?php else: ?>
<div class="fb-list">
  <?php foreach ($rows as $r): ?>
    <article class="fb<?= $r['read_at'] ? '' : ' is-new' ?>">
      <header class="fb-head">
        <span class="fb-ava fb-<?= e($r['role']) ?>"><?= e(mb_strtoupper(mb_substr($r['name'] ?: FB_ROLES[$r['role']], 0, 1))) ?></span>
        <div class="fb-who">
          <strong><?= e($r['name'] ?: 'Anonymous') ?></strong>
          <span class="muted small">
            <span class="fb-role fb-<?= e($r['role']) ?>"><?= e(FB_ROLES[$r['role']]) ?></span>
            · <?= e(date_az(substr($r['created_at'], 0, 10), false)) ?>, <?= e(substr($r['created_at'], 11, 5)) ?>
            · <?= $r['source'] === 'panel' ? 'from the panel' . ($r['username'] ? ' (' . e($r['username']) . ')' : '') : 'saytdan' ?>
          </span>
        </div>
        <?php if (!$r['read_at']): ?><span class="pill fb-pill">New</span><?php endif; ?>
      </header>
      <p class="fb-msg"><?= nl2br(e($r['message'])) ?></p>
      <footer class="fb-foot">
        <?php if ($r['contact']): ?>
          <span class="fb-contact"><?= icon('phone', 15) ?> <?= e($r['contact']) ?>
            <?php $ph = normalize_phone($r['contact']); if (strlen($ph) >= 12): ?>
              · <a href="<?= e(whatsapp_link($ph, 'Hello! ' . setting('shop_name') . ': thank you for your suggestion.')) ?>" target="_blank" rel="noopener">WhatsApp</a>
            <?php endif; ?>
          </span>
        <?php else: ?><span class="muted small">No contact details given</span><?php endif; ?>
        <form method="post" class="fb-actions">
          <?= csrf_field() ?>
          <input type="hidden" name="id" value="<?= (int)$r['id'] ?>">
          <?php if ($r['read_at']): ?>
            <button name="action" value="unread" class="btn btn-sm btn-link">Mark as unread</button>
          <?php else: ?>
            <button name="action" value="read" class="btn btn-sm"><?= icon('check', 15) ?> Mark as read</button>
          <?php endif; ?>
          <button name="action" value="delete" class="icon-btn icon-btn-danger" title="Delete" aria-label="Delete"
                  data-confirm="Delete this suggestion for good?" data-confirm-ok="Yes, delete"><?= icon('trash', 17) ?></button>
        </form>
      </footer>
    </article>
  <?php endforeach; ?>
</div>
<?php endif; ?>
<?php require ROOT . '/inc/admin_footer.php'; ?>
