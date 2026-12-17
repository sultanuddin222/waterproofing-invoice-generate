<?php
declare(strict_types=1);

define('APP_ROOT', dirname(__DIR__));

$defaults = [
    'db_driver'   => 'sqlite',
    'sqlite_path' => APP_ROOT . '/data/app.sqlite',
    'mysql_host'  => 'localhost',
    'mysql_name'  => '',
    'mysql_user'  => '',
    'mysql_pass'  => '',
    'timezone'    => 'Asia/Karachi',
    'app_name'    => 'Quotation Maker',
];
$CONFIG = $defaults;
if (is_file(APP_ROOT . '/config.php')) {
    $CONFIG = array_merge($defaults, (array) require APP_ROOT . '/config.php');
}
date_default_timezone_set($CONFIG['timezone']);

if (session_status() !== PHP_SESSION_ACTIVE) {
    session_set_cookie_params([
        'lifetime' => 60 * 60 * 24 * 30,
        'httponly' => true,
        'samesite' => 'Lax',
        'secure'   => !empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off',
    ]);
    ini_set('session.gc_maxlifetime', (string) (60 * 60 * 24 * 30));
    session_start();
}

require_once __DIR__ . '/helpers.php';
require_once __DIR__ . '/db.php';
