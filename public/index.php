<?php
declare(strict_types=1);
require dirname(__DIR__).'/bootstrap.php';
use Inklet\Core\App;
use Inklet\Core\Migrator;
use Inklet\Core\Security;
use Inklet\Services\Captcha;
try {
    Migrator::run(App::$basePath);
} catch (Throwable $e) {
    error_log('Inklet database bootstrap failed (' . get_class($e) . ').');
    http_response_code(500);
    exit('Die Datenbank konnte nicht eingerichtet werden. Bitte prüfe die Datenbankverbindung und Dateirechte.');
}
try {
    Security::assertKeyConfigured();
} catch (RuntimeException $e) {
    error_log('Inklet refused to start because APP_KEY is invalid.');
    http_response_code(500);
    exit('Application encryption key is missing, invalid, or cannot be stored securely.');
}
header('X-Content-Type-Options: nosniff');
header('X-Frame-Options: DENY');
header('Referrer-Policy: strict-origin-when-cross-origin');
header('Permissions-Policy: camera=(), microphone=(), geolocation=()');
$captchaSources = Captcha::contentSecurityPolicy();
$scriptSources = array_merge(["'self'"], $captchaSources['script']);
$frameSources = array_merge(["'self'"], $captchaSources['frame']);
$connectSources = array_merge(["'self'"], $captchaSources['connect']);
$imageSources = array_merge(["'self'", 'data:', 'https:'], $captchaSources['img']);
header(
    "Content-Security-Policy: default-src 'self'; img-src " . implode(' ', $imageSources)
    . "; style-src 'self' 'unsafe-inline'; script-src " . implode(' ', $scriptSources)
    . "; frame-src " . implode(' ', $frameSources) . "; connect-src " . implode(' ', $connectSources)
    . "; object-src 'none'; base-uri 'self'; form-action 'self'; frame-ancestors 'none'"
);
(new Inklet\Http\Router())->dispatch();