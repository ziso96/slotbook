<footer class="site-foot">
  <div class="wrap site-foot-in">
    <div>
    <strong><?= e(setting('shop_name')) ?></strong>
    <?php if (setting('shop_address') !== ''): ?>
      · <?php if (setting('map_link') !== ''): ?><a href="<?= e(setting('map_link')) ?>" target="_blank" rel="noopener"><?= e(setting('shop_address')) ?></a><?php else: ?><?= e(setting('shop_address')) ?><?php endif; ?>
    <?php endif; ?>
    <?php if (setting('shop_phone') !== ''): ?> · <a href="tel:<?= e(preg_replace('/[^\d+]/', '', setting('shop_phone'))) ?>"><?= e(setting('shop_phone')) ?></a><?php endif; ?>
    <?php if (setting('shop_instagram') !== ''): ?> · <a href="https://instagram.com/<?= e(ltrim(setting('shop_instagram'), '@')) ?>" target="_blank" rel="noopener">Instagram</a><?php endif; ?>
    </div>
    <span class="foot-meta">
      <span class="made-by">Created by <a href="https://bulud.site" target="_blank" rel="noopener">Z!SO</a></span>
      <span class="ver" title="<?= e(APP_NAME) ?>">v<?= e(APP_VERSION) ?></span>
    </span>
  </div>
</footer>
</body>
</html>
