<?php
declare(strict_types=1);

use Inklet\Core\App;
use Inklet\Core\Env;

require __DIR__ . '/vendor/autoload.php';
Env::load(__DIR__ . '/.env');
$GLOBALS['config'] = require __DIR__ . '/config/app.php';
date_default_timezone_set('UTC');
if (PHP_SAPI !== 'cli' && session_status() !== PHP_SESSION_ACTIVE) {
    session_name('inklet_session');
    ini_set('session.use_strict_mode', '1');
    ini_set('session.use_only_cookies', '1');
    session_set_cookie_params([
        'httponly' => true, 'secure' => filter_var(\Inklet\Core\env('SESSION_SECURE_COOKIE', 'false'), FILTER_VALIDATE_BOOL),
        'samesite' => 'Lax', 'path' => '/',
    ]);
    session_start();
}
App::boot(__DIR__);
require __DIR__ . '/src/Support/helpers.php';