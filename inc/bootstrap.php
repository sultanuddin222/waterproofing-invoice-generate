<?php
declare(strict_types=1);

define('APP_ROOT', dirname(__DIR__));

/** Show a short, readable error instead of a blank "500" page, and keep details in data/error.log. */
function app_fail(string $msg): void
{
    $msg = str_replace(APP_ROOT, '', $msg);
    @file_put_contents(APP_ROOT . '/data/error.log', date('c') . ' ' . $msg . "\n", FILE_APPEND);
    if (!headers_sent()) {
        http_response_code(500);
        header('Content-Type: text/html; charset=utf-8');
    }
    echo '<div style="font:16px system-ui,sans-serif;max-width:640px;margin:3rem auto;padding:1rem;border:1px solid #f5c2c0;background:#fdecea;color:#8e1c1c;border-radius:10px">'
        . '<b>Something went wrong.</b><br>' . htmlspecialchars($msg, ENT_QUOTES, 'UTF-8') . '</div>';
}
set_exception_handler(function (Throwable $e): void {
    app_fail(get_class($e) . ': ' . $e->getMessage() . ' (' . basename($e->getFile()) . ':' . $e->getLine() . ')');
});
register_shutdown_function(function (): void {
    $e = error_get_last();
    if ($e && in_array($e['type'], [E_ERROR, E_PARSE, E_CORE_ERROR, E_COMPILE_ERROR], true)) {
        app_fail($e['message'] . ' (' . basename($e['file']) . ':' . $e['line'] . ')');
    }
});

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
