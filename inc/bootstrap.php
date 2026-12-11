<?php
declare(strict_types=1);

define('ROOT', dirname(__DIR__));

if (!is_file(ROOT . '/config.php')) {
    // Not installed yet
    $script = basename($_SERVER['SCRIPT_NAME'] ?? '');
    $depth = (strpos(str_replace('\\', '/', $_SERVER['SCRIPT_FILENAME'] ?? ''), '/admin/') !== false
        || strpos(str_replace('\\', '/', $_SERVER['SCRIPT_FILENAME'] ?? ''), '/api/') !== false) ? '../' : '';
    header('Location: ' . $depth . 'install.php');
    exit;
}

$GLOBALS['config'] = require ROOT . '/config.php';
date_default_timezone_set($GLOBALS['config']['timezone'] ?? 'Asia/Baku');

session_name('brbsess');
session_set_cookie_params([
    'lifetime' => 0,
    'path'     => '/',
    'httponly' => true,
    'samesite' => 'Lax',
    'secure'   => !empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off',
]);
session_start();

require ROOT . '/inc/functions.php';
run_migrations();
