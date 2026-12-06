<?php
declare(strict_types=1);
use Inklet\Core\Security;
use Inklet\Services\Maintenance;
if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}
require dirname(__DIR__).'/bootstrap.php';
Security::assertKeyConfigured();
$mastodonSent = Maintenance::run();
echo 'Inklet maintenance complete. Mastodon posts sent: ' . $mastodonSent . ".\n";
