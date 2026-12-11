<?php /** @var string $pageTitle */ ?>
<!doctype html>
<html lang="en">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title><?= e(($pageTitle ?? '') !== '' ? $pageTitle . ' — ' . setting('shop_name') : setting('shop_name')) ?></title>
<?= head_assets() ?>
</head>
<body>
<?php if (!empty($withIntro)) require ROOT . '/inc/intro.php'; ?>
<div class="pole"></div>
<header class="site-head">
  <div class="wrap site-head-in">
    <a class="brand" href="<?= e(url('')) ?>"><?= e(setting('shop_name')) ?></a>
    <a class="head-link" href="<?= e(url('booking.php')) ?>">My booking</a>
  </div>
</header>
