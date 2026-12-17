<?php
declare(strict_types=1);
use Inklet\Core\Security;
use Inklet\Services\PostScheduler;
use Inklet\Services\MastodonOutbox;
use Inklet\Services\BlueskyOutbox;

if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}
require dirname(__DIR__) . '/bootstrap.php';
Security::assertKeyConfigured();

while (true) {
    $scheduled = PostScheduler::publishDue(time(), 20);
    if ($scheduled > 0) {
        echo 'Published ' . $scheduled . ' scheduled post(s).' . PHP_EOL;
    }
    $sent = MastodonOutbox::processAvailable(20);
    if ($sent > 0) {
        echo 'Published ' . $sent . ' Mastodon post(s).' . PHP_EOL;
    }
    $sent = BlueskyOutbox::processAvailable(20);
    if ($sent > 0) {
        echo 'Published ' . $sent . ' Bluesky post(s).' . PHP_EOL;
    }
    MastodonOutbox::checkRemotePosts(2);
    BlueskyOutbox::checkRemotePosts(2);
    sleep(20);
}
