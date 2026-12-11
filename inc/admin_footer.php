</main>
<?php if (current_user()): ?>
<footer class="panel-foot">
  <div class="wrap-wide panel-foot-in">
    <span><?= e(setting('shop_name')) ?> · <?= e(APP_NAME) ?></span>
    <span class="foot-meta">
      <span class="made-by">Created by <a href="https://bulud.site" target="_blank" rel="noopener">Z!SO</a></span>
      <span class="ver" title="Release: <?= e(date_az(APP_RELEASED, false)) ?> · DB schema: v<?= (int)DB_VERSION ?>">v<?= e(APP_VERSION) ?></span>
    </span>
  </div>
</footer>
<?php endif; ?>
<script src="<?= e(url('assets/admin.js')) ?>?v=<?= filemtime(ROOT . '/assets/admin.js') ?>"></script>
</body>
</html>
