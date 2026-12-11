<?php
declare(strict_types=1);
/*
 * Installer. Run once for every new shop:
 * connects to the database, creates the tables, writes the admin account and config.php.
 * After installation this file is locked (while config.php exists).
 */
define('ROOT', __DIR__);

if (is_file(ROOT . '/config.php')) {
    http_response_code(403);
    exit('The system is already installed. Delete config.php to reinstall.');
}

$errors = [];
$v = [
    'db_host' => '127.0.0.1', 'db_port' => '3306', 'db_name' => 'berber', 'db_user' => 'root', 'db_pass' => '',
    'shop_name' => '', 'shop_phone' => '', 'shop_address' => '',
    'admin_user' => 'admin', 'admin_pass' => '', 'sample' => '1', 'demo' => '1',
];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    foreach ($v as $k => $_) {
        $v[$k] = isset($_POST[$k]) ? trim((string)$_POST[$k]) : (in_array($k, ['sample', 'demo'], true) ? '' : $v[$k]);
    }
    if ($v['db_name'] === '' || !preg_match('/^[A-Za-z0-9_]+$/', $v['db_name'])) $errors[] = 'The database name may contain only letters, digits and _.';
    if ($v['shop_name'] === '') $errors[] = 'Enter the shop name.';
    if (!preg_match('/^[A-Za-z0-9_.]{3,50}$/', $v['admin_user'])) $errors[] = 'The username must be 3–50 characters (letters, digits, _ .).';
    if (strlen($v['admin_pass']) < 8) $errors[] = 'The password must be at least 8 characters.';

    if (!$errors) {
        try {
            $pdo = new PDO(
                sprintf('mysql:host=%s;port=%d;charset=utf8mb4', $v['db_host'], (int)$v['db_port']),
                $v['db_user'], $v['db_pass'],
                [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]
            );
            $pdo->exec("CREATE DATABASE IF NOT EXISTS `{$v['db_name']}` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci");
            $pdo->exec("USE `{$v['db_name']}`");

            $sql = file_get_contents(ROOT . '/schema.sql');
            $sql = preg_replace('/^--.*$/m', '', $sql);
            foreach (array_filter(array_map('trim', explode(';', $sql))) as $stmt) {
                $pdo->exec($stmt);
            }

            $set = $pdo->prepare('INSERT INTO settings (`key`,`value`) VALUES (?,?) ON DUPLICATE KEY UPDATE `value`=VALUES(`value`)');
            $set->execute(['shop_name', $v['shop_name']]);
            $set->execute(['shop_phone', $v['shop_phone']]);
            $set->execute(['shop_address', $v['shop_address']]);
            $set->execute(['db_version', '6']);

            $pdo->prepare('INSERT INTO users (username, password_hash, role) VALUES (?,?,\'admin\')')
                ->execute([$v['admin_user'], password_hash($v['admin_pass'], PASSWORD_DEFAULT)]);
            if ($v['demo'] === '1' && $v['admin_user'] !== 'demo') {
                // Demo account (demo / demo-password), shown on the sign-in page; delete it in production
                $pdo->prepare('INSERT INTO users (username, password_hash, role) VALUES (?,?,\'admin\')')
                    ->execute(['demo', password_hash('demo-password', PASSWORD_DEFAULT)]);
            }

            if ($v['sample'] === '1' && !$pdo->query('SELECT COUNT(*) FROM services')->fetchColumn()) {
                $svc = $pdo->prepare('INSERT INTO services (name, description, duration_min, price, sort) VALUES (?,?,?,?,?)');
                $svc->execute(['Haircut', 'Wash and styling included', 40, 15, 1]);
                $svc->execute(['Beard trim', 'Shape, outline, hot towel', 20, 8, 2]);
                $svc->execute(['Hair + beard', 'Full package', 60, 20, 3]);
                $svc->execute(['Kids’ haircut', 'Up to age 12', 30, 10, 4]);

                $b = $pdo->prepare('INSERT INTO barbers (name, bio, sort) VALUES (?,?,?)');
                $b->execute(['Ethan', 'Classic cuts and fades', 1]);
                $b->execute(['Ryan', 'Beard specialist', 2]);

                $pdo->exec('INSERT INTO barber_services (barber_id, service_id) SELECT b.id, s.id FROM barbers b CROSS JOIN services s');
                $wh = $pdo->prepare('INSERT INTO working_hours (barber_id, weekday, start_time, end_time, break_start, break_end) VALUES (?,?,?,?,?,?)');
                foreach ($pdo->query('SELECT id FROM barbers')->fetchAll(PDO::FETCH_COLUMN) as $bid) {
                    for ($d = 1; $d <= 6; $d++) {
                        $wh->execute([$bid, $d, '10:00', '20:00', '14:00', '15:00']);
                    }
                }
            }

            $base = rtrim(str_replace('\\', '/', dirname($_SERVER['SCRIPT_NAME'])), '/');
            $config = "<?php\nreturn " . var_export([
                'db' => [
                    'host' => $v['db_host'], 'port' => (int)$v['db_port'], 'name' => $v['db_name'],
                    'user' => $v['db_user'], 'pass' => $v['db_pass'],
                ],
                'base_url' => $base,
                'timezone' => 'Asia/Baku',
            ], true) . ";\n";

            if (@file_put_contents(ROOT . '/config.php', $config) === false) {
                $errors[] = 'Could not write config.php. Give the folder write permission.';
            } else {
                header('Location: ' . $base . '/admin/login.php?installed=1');
                exit;
            }
        } catch (PDOException $ex) {
            $errors[] = 'Database error: ' . $ex->getMessage();
        }
    }
}

function h($s) { return htmlspecialchars((string)$s, ENT_QUOTES, 'UTF-8'); }
?>
<!doctype html>
<html lang="en">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title>Installation</title>
<link rel="icon" type="image/svg+xml" href="assets/favicon.svg">
<link rel="stylesheet" href="https://fonts.googleapis.com/css2?family=Kaushan+Script&family=Playfair+Display:wght@700&display=swap">
<link rel="stylesheet" href="assets/style.css?v=<?= filemtime(ROOT . "/assets/style.css") ?>">
</head>
<body class="panel-body">
<main class="narrow">
  <h1 class="page-title">Installation</h1>
  <p class="muted">You fill in this form once. Then the system is ready to use.</p>

  <?php foreach ($errors as $er): ?><div class="alert alert-err"><?= h($er) ?></div><?php endforeach; ?>

  <form method="post" class="card form">
    <h2>Database (MySQL)</h2>
    <div class="row">
      <label>Server <input name="db_host" value="<?= h($v['db_host']) ?>"></label>
      <label>Port <input name="db_port" value="<?= h($v['db_port']) ?>" inputmode="numeric"></label>
    </div>
    <label>Database name <input name="db_name" value="<?= h($v['db_name']) ?>"><small>Created if it does not exist.</small></label>
    <div class="row">
      <label>User <input name="db_user" value="<?= h($v['db_user']) ?>"></label>
      <label>Password <input name="db_pass" type="password" value="<?= h($v['db_pass']) ?>"></label>
    </div>

    <h2>Shop</h2>
    <label>Name <input name="shop_name" value="<?= h($v['shop_name']) ?>" required></label>
    <div class="row">
      <label>Phone <input name="shop_phone" value="<?= h($v['shop_phone']) ?>"></label>
      <label>Address <input name="shop_address" value="<?= h($v['shop_address']) ?>"></label>
    </div>

    <h2>Admin account</h2>
    <div class="row">
      <label>Username <input name="admin_user" value="<?= h($v['admin_user']) ?>"></label>
      <label>Password <input name="admin_pass" type="password" minlength="8" required><small>At least 8 characters</small></label>
    </div>

    <label class="check"><input type="checkbox" name="sample" value="1" <?= $v['sample'] === '1' ? 'checked' : '' ?>> Add sample services and 2 barbers (you can change them later)</label>

    <label class="check"><input type="checkbox" name="demo" value="1" <?= $v['demo'] === '1' ? 'checked' : '' ?>> Create a demo account: <code>demo</code> / <code>demo-password</code> (shown on the sign-in page; turn off in production)</label>

    <button class="btn btn-primary">Install</button>
  </form>
</main>
<script src="assets/admin.js?v=<?= filemtime(ROOT . "/assets/admin.js") ?>"></script>
</body>
</html>
