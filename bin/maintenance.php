<?php
declare(strict_types=1);
use Inklet\Core\Database;
use Inklet\Core\Security;
use Inklet\Services\MastodonOutbox;
if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}
require dirname(__DIR__).'/bootstrap.php';
Security::assertKeyConfigured();
$pdo=Database::connection();
$now=time();

$expiredUsers=$pdo->prepare(
    "DELETE FROM users WHERE status = 'unconfirmed'
     AND EXISTS (SELECT 1 FROM confirmation_tokens WHERE user_id = users.id AND expires_at < ?)
     AND NOT EXISTS (SELECT 1 FROM confirmation_tokens WHERE user_id = users.id AND expires_at >= ?)"
);
$expiredUsers->execute([$now,$now]);
$expiredConfirmations=$pdo->prepare(
    'DELETE FROM confirmation_tokens WHERE expires_at < ?
     AND user_id NOT IN (SELECT user_id FROM confirmation_tokens WHERE expires_at >= ?)'
);
$expiredConfirmations->execute([$now,$now]);
$expiredResets=$pdo->prepare('DELETE FROM password_reset_tokens WHERE expires_at < ?');
$expiredResets->execute([$now]);
$expiredAttempts=$pdo->prepare('DELETE FROM login_attempts WHERE attempted_at < ?');
$expiredAttempts->execute([$now-86400]);
$expiredBuckets=$pdo->prepare('DELETE FROM rate_limit_buckets WHERE locked_until < ? AND window_started_at < ?');
$expiredBuckets->execute([$now,$now-86400]);
$oldJobs=$pdo->prepare("DELETE FROM mastodon_outbox WHERE status IN ('sent','cancelled') AND updated_at < ?");
$oldJobs->execute([$now-30*86400]);
$mastodonSent = MastodonOutbox::processAvailable(20);

$deleteDays=(int)setting('inactivity_delete_days','0');
if($deleteDays>0){
    $inactive=$pdo->prepare(
        "DELETE FROM users WHERE is_admin = 0 AND status = 'active'
         AND COALESCE(last_login_at,created_at) < ?"
    );
    $inactive->execute([$now-$deleteDays*86400]);
}

$state=$pdo->prepare(
    $pdo->getAttribute(PDO::ATTR_DRIVER_NAME)==='sqlite'
        ? 'INSERT INTO maintenance_state(key,value) VALUES(?,?) ON CONFLICT(key) DO UPDATE SET value=excluded.value'
        : 'INSERT INTO maintenance_state(`key`,`value`) VALUES(?,?) ON DUPLICATE KEY UPDATE `value`=VALUES(`value`)'
);
$state->execute(['last_run_at',(string)$now]);
echo 'Inklet maintenance complete. Mastodon posts sent: ' . $mastodonSent . ".\n";