<?php
declare(strict_types=1);
use Inklet\Core\Security;
use Inklet\Services\BlueskyOutbox;

if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}
require dirname(__DIR__) . '/bootstrap.php';
Security::assertKeyConfigured();
$sent = BlueskyOutbox::processAvailable(20);
echo 'Published ' . $sent . ' Bluesky post(s).' . PHP_EOL;
