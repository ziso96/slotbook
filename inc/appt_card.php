<?php
/** One booking card. @var array $a */
$time = substr($a['start_at'], 11, 5) . '–' . substr($a['end_at'], 11, 5);
$remind = 'Salam, ' . $a['customer_name'] . '! ' . setting('shop_name') . ': '
    . date_az(substr($a['start_at'], 0, 10), false) . ' hours ' . substr($a['start_at'], 11, 5)
    . ' for ' . $a['service_name'] . '. Booking code: ' . $a['code'];
$back = $_SERVER['REQUEST_URI'] ?? '';
$state = appt_state($a);
?>
<div class="appt appt-<?= e($a['status']) ?><?= $state ? ' st-' . $state : '' ?>"
     data-start="<?= strtotime($a['start_at']) ?>" data-end="<?= strtotime($a['end_at']) ?>"
     data-status="<?= e($a['status']) ?>" data-finished="<?= $a['finished_at'] ? 1 : 0 ?>">
  <div class="appt-state"<?= $state ? '' : ' hidden' ?>>
    <span class="appt-state-dot"></span><span class="appt-state-text"><?= $state ? e(STATE_LABELS[$state]) : '' ?></span>
  </div>
  <div class="appt-time"><?= e($time) ?></div>
  <div class="appt-body">
    <div class="appt-name">
      <?= e($a['customer_name']) ?><?php if (!empty($a['is_demo'])): ?> <span class="tag tag-demo">sample</span><?php endif; ?>
      <?php if (!empty($a['visits'])): ?><span class="tag" title="Previous visits"><?= (int)$a['visits'] ?>× visits</span><?php endif; ?>
      <?php if (!empty($a['noshows'])): ?><span class="tag tag-warn" title="Missed bookings"><?= (int)$a['noshows'] ?>× no-show</span><?php endif; ?>
    </div>
    <div class="appt-meta">
      <?= e($a['service_name']) ?> · <?= e(money($a['price'])) ?>
      <?php if (!empty($showBarber)): ?> · <?= e($a['barber_name']) ?><?php endif; ?>
      <?php if ($a['source'] === 'admin'): ?> · <span class="muted">from the panel</span><?php endif; ?>
    </div>
    <?php if ($a['note']): ?><div class="appt-note">“<?= e($a['note']) ?>”</div><?php endif; ?>
    <?php if ($a['status'] === 'done' && ($a['arrived_at'] || $a['finished_at'])): ?>
      <div class="appt-times">
        <?php if ($a['arrived_at']): ?><span><?= icon('check', 14) ?> Came <?= e(substr($a['arrived_at'], 11, 5)) ?></span><?php endif; ?>
        <?php if ($a['finished_at']): ?><span><?= icon('scissors', 14) ?> Finished <?= e(substr($a['finished_at'], 11, 5)) ?></span><?php endif; ?>
      </div>
    <?php endif; ?>
    <div class="appt-links">
      <a href="tel:<?= e($a['customer_phone']) ?>"><?= e(format_phone($a['customer_phone'])) ?></a>
      <a href="<?= e(whatsapp_link($a['customer_phone'], $remind)) ?>" target="_blank" rel="noopener">WhatsApp</a>
      <a href="<?= e(url('admin/appointments.php?q=' . rawurlencode($a['customer_phone']))) ?>">History</a>
    </div>
  </div>
  <div class="appt-side">
    <span class="badge badge-<?= e($a['status']) ?>"><?= e(STATUS_LABELS[$a['status']]) ?></span>
    <form method="post" action="<?= e(url('admin/action.php')) ?>" class="appt-actions">
      <?= csrf_field() ?>
      <input type="hidden" name="id" value="<?= (int)$a['id'] ?>">
      <input type="hidden" name="back" value="<?= e($back) ?>">
      <?php if ($a['status'] === 'done' && !$a['finished_at']): ?>
        <button name="status" value="finish" class="btn btn-sm btn-finish"><?= icon('scissors', 15) ?> Finished</button>
      <?php endif; ?>
      <?php if ($a['status'] !== 'done'): ?><button name="status" value="done" class="btn btn-sm btn-came"><?= icon('check', 15) ?> Came</button><?php endif; ?>
      <?php if ($a['status'] === 'booked'): ?>
        <button name="status" value="no_show" class="btn btn-sm">No-show</button>
        <button name="status" value="cancelled" class="btn btn-sm btn-ghost-danger" data-confirm="Cancel the booking?">Cancelled</button>
      <?php else: ?>
        <button name="status" value="booked" class="btn btn-sm btn-link">Undo</button>
      <?php endif; ?>
    </form>
  </div>
</div>
