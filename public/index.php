<?php
declare(strict_types=1);
use Inklet\Core\App;
use Inklet\Core\ContentSecurityPolicy;
use Inklet\Core\Migrator;
use Inklet\Core\Security;
use Inklet\Services\Captcha;

function inkletStaticErrorPage(string $title, string $message): void {
    http_response_code(500);
    header('Content-Type: text/html; charset=utf-8');
    header('Cache-Control: no-store');
    header('X-Robots-Tag: noindex, nofollow');
    $safeTitle = htmlspecialchars($title, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
    $safeMessage = htmlspecialchars($message, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
    echo '<!doctype html><html lang="en"><head><meta charset="utf-8">'
        . '<meta name="viewport" content="width=device-width"><title>' . $safeTitle . ' · Inklet</title>'
        . '<style>@font-face{font-family:"Inklet SF Pro";src:url("/assets/fonts/SF-Pro.ttf") format("truetype");font-style:normal;'
        . 'font-weight:400;font-display:swap}body{margin:0;min-height:100vh;display:grid;place-items:center;background:#f4f1eb;color:#222a28;'
        . 'font:16px/1.6 "Inklet SF Pro",Arial,sans-serif}.card{width:min(90%,38rem);padding:2rem;border:1px solid #d5d9d3;'
        . 'border-radius:1.25rem;background:#fff;box-shadow:0 1.5rem 4rem #26372e14}.orbit{display:grid;place-items:center;'
        . 'width:6rem;height:6rem;margin:0 auto 1.5rem;border:1px dashed #568b71;border-radius:50%;color:#38664f;'
        . 'font-weight:750;animation:turn 18s linear infinite}.card{text-align:center}h1{line-height:1.15}'
        . 'a{display:inline-block;margin-top:1rem;padding:.65rem 1rem;border-radius:.5rem;background:#38664f;color:white;'
        . 'text-decoration:none}@keyframes turn{to{rotate:1turn}}@media(prefers-reduced-motion:reduce){.orbit{animation:none}}'
        . '</style></head><body><main class="card"><div class="orbit" aria-hidden="true">INKLET</div><h1>'
        . $safeTitle . '</h1><p>' . $safeMessage . '</p><a href="/">Try again</a></main></body></html>';
}

function inkletLogUnlockError(Throwable $error): void {
    $path = parse_url($_SERVER['REQUEST_URI'] ?? '/', PHP_URL_PATH);
    if (!is_string($path) || preg_match('~^/blog/[a-z0-9-]+/unlock$~', $path) !== 1) {
        return;
    }

    $storagePath = dirname(__DIR__) . '/storage';
    $logPath = $storagePath . '/blog-unlock-error.log';
    if (!is_dir($storagePath) || is_link($logPath)) {
        error_log('Inklet could not write the private blog unlock diagnostic log.');
        return;
    }

    $record = json_encode([
        'time' => gmdate(DATE_ATOM),
        'method' => (string)($_SERVER['REQUEST_METHOD'] ?? 'GET'),
        'type' => get_class($error),
        'message' => $error->getMessage(),
    ], JSON_INVALID_UTF8_SUBSTITUTE | JSON_UNESCAPED_SLASHES);
    if (!is_string($record)) {
        error_log('Inklet could not encode the private blog unlock diagnostic log.');
        return;
    }

    $previousMask = umask(0077);
    try {
        $written = file_put_contents($logPath, $record . PHP_EOL, LOCK_EX);
    } finally {
        umask($previousMask);
    }
    if ($written === false) {
        error_log('Inklet could not write the private blog unlock diagnostic log.');
        return;
    }
    if (DIRECTORY_SEPARATOR === '/' && !chmod($logPath, 0600)) {
        error_log('Inklet could not restrict access to the private blog unlock diagnostic log.');
    }
}

function inkletLogPasskeyError(Throwable $error): void {
    $path = parse_url($_SERVER['REQUEST_URI'] ?? '/', PHP_URL_PATH);
    if (!is_string($path)
        || preg_match('~^/(?:passkeys/login(?:/options)?|settings/security/passkeys(?:/options)?|settings/security/passkeys/[0-9]+/delete)$~', $path) !== 1) {
        return;
    }

    $storagePath = dirname(__DIR__) . '/storage';
    $logPath = $storagePath . '/passkey-error.log';
    if (!is_dir($storagePath) || is_link($logPath)) {
        error_log('Inklet could not write the private passkey diagnostic log.');
        return;
    }

    $record = json_encode([
        'time' => gmdate(DATE_ATOM),
        'method' => (string)($_SERVER['REQUEST_METHOD'] ?? 'GET'),
        'type' => get_class($error),
        'code' => $error->getCode(),
        'file' => basename($error->getFile()),
        'line' => $error->getLine(),
    ], JSON_INVALID_UTF8_SUBSTITUTE | JSON_UNESCAPED_SLASHES);
    if (!is_string($record)) {
        error_log('Inklet could not encode the private passkey diagnostic log.');
        return;
    }

    $previousMask = umask(0077);
    try {
        $written = file_put_contents($logPath, $record . PHP_EOL, FILE_APPEND | LOCK_EX);
    } finally {
        umask($previousMask);
    }
    if ($written === false) {
        error_log('Inklet could not write the private passkey diagnostic log.');
        return;
    }
    if (DIRECTORY_SEPARATOR === '/' && !chmod($logPath, 0600)) {
        error_log('Inklet could not restrict access to the private passkey diagnostic log.');
    }
}

set_exception_handler(static function (Throwable $error): void {
    error_log('Inklet request failed (' . get_class($error) . '): ' . $error->getMessage());
    inkletLogUnlockError($error);
    inkletLogPasskeyError($error);
    if (headers_sent()) {
        return;
    }
    try {
        \Inklet\Services\ErrorPages::render('server-error');
    } catch (Throwable $renderError) {
        error_log('Inklet server-error page rendering failed (' . get_class($renderError) . ').');
        inkletStaticErrorPage(
            'Something went wrong.',
            'Inklet could not complete this request. Please try again in a moment.'
        );
    }
});

require dirname(__DIR__).'/bootstrap.php';

try {
    Migrator::run(App::$basePath);
} catch (Throwable $e) {
    error_log('Inklet database bootstrap failed (' . get_class($e) . ').');
    inkletStaticErrorPage(
        'Inklet is unavailable.',
        'The database could not be set up. Please check the database connection and file permissions.'
    );
    exit;
}
try {
    Security::assertKeyConfigured();
} catch (RuntimeException $e) {
    error_log('Inklet refused to start because APP_KEY is invalid.');
    inkletStaticErrorPage(
        'Inklet is unavailable.',
        'The application encryption key is missing, invalid, or cannot be stored securely.'
    );
    exit;
}
header('X-Content-Type-Options: nosniff');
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
    . "; object-src 'none'; base-uri 'self'; form-action 'self'; frame-ancestors *"
);
(new Inklet\Http\Router())->dispatch();