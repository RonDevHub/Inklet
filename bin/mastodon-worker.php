<?php
declare(strict_types=1);
use Inklet\Core\Security;
use Inklet\Services\MastodonOutbox;

if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}
require dirname(__DIR__) . '/bootstrap.php';
Security::assertKeyConfigured();

while (true) {
    $sent = MastodonOutbox::processAvailable(20);
    if ($sent > 0) {
        echo 'Published ' . $sent . ' Mastodon post(s).' . PHP_EOL;
    }
    sleep(20);
}
