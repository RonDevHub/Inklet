<?php
declare(strict_types=1);
require dirname(__DIR__).'/bootstrap.php';
use Inklet\Core\App;
use Inklet\Core\ContentSecurityPolicy;
use Inklet\Core\Migrator;
use Inklet\Core\Security;
use Inklet\Services\Captcha;
try {
    Migrator::run(App::$basePath);
} catch (Throwable $e) {
    error_log('Inklet database bootstrap failed (' . get_class($e) . ').');
    http_response_code(500);
    exit('The database could not be set up. Please check the database connection and file permissions.');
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
$adminScriptOrigins = ContentSecurityPolicy::parseAllowedOrigins(setting('admin_script_origins', ''));
$scriptSources = array_merge(["'self'"], $captchaSources['script'], $adminScriptOrigins);
$frameSources = array_merge(["'self'"], $captchaSources['frame']);
$connectSources = array_merge(["'self'", 'https://api.klipy.com'], $captchaSources['connect'], $adminScriptOrigins);
$workerSources = array_merge(["'self'"], $captchaSources['worker'] ?? []);
$imageSources = array_merge(["'self'", 'data:', 'https:'], $captchaSources['img']);
if (Captcha::provider() === 'cap') {
    $captchaScriptNonce = base64_encode(random_bytes(18));
    $_SERVER['INKLET_CAPTCHA_SCRIPT_NONCE'] = $captchaScriptNonce;
    $scriptSources[] = "'nonce-" . $captchaScriptNonce . "'";
}
header(
    "Content-Security-Policy: default-src 'self'; img-src " . implode(' ', $imageSources)
    . "; style-src 'self' 'unsafe-inline'; script-src " . implode(' ', $scriptSources)
    . "; frame-src " . implode(' ', $frameSources) . "; connect-src " . implode(' ', $connectSources)
    . "; worker-src " . implode(' ', $workerSources)
    . "; object-src 'none'; base-uri 'self'; form-action 'self'; frame-ancestors 'none'"
);
(new Inklet\Http\Router())->dispatch();