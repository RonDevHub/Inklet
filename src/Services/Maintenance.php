<?php
declare(strict_types=1);
namespace Inklet\Services;

use Inklet\Core\App;
use Inklet\Core\Database;
use PDO;
use RuntimeException;

final class Maintenance {
    public static function run(): int {
        $lock = fopen(App::$basePath . '/storage/maintenance.lock', 'c');
        if ($lock === false) {
            throw new RuntimeException('Unable to open the maintenance lock.');
        }
        try {
            if (!flock($lock, LOCK_EX | LOCK_NB)) {
                throw new RuntimeException('Maintenance is already running.');
            }
            $pdo = Database::connection();
            $now = time();
            $expiredUsers = $pdo->prepare(
                "DELETE FROM users WHERE status = 'unconfirmed'
                 AND EXISTS (SELECT 1 FROM confirmation_tokens WHERE user_id = users.id AND expires_at < ?)
                 AND NOT EXISTS (SELECT 1 FROM confirmation_tokens WHERE user_id = users.id AND expires_at >= ?)"
            );
            $expiredUsers->execute([$now, $now]);
            $expiredConfirmations = $pdo->prepare(
                'DELETE FROM confirmation_tokens WHERE expires_at < ?
                 AND user_id NOT IN (SELECT user_id FROM confirmation_tokens WHERE expires_at >= ?)'
            );
            $expiredConfirmations->execute([$now, $now]);
            $pdo->prepare('DELETE FROM password_reset_tokens WHERE expires_at < ?')->execute([$now]);
            $pdo->prepare('DELETE FROM email_change_tokens WHERE expires_at < ?')->execute([$now]);
            $pdo->prepare('DELETE FROM remember_tokens WHERE expires_at < ?')->execute([$now]);
            $pdo->prepare('DELETE FROM login_attempts WHERE attempted_at < ?')->execute([$now - 86400]);
            $pdo->prepare('DELETE FROM rate_limit_buckets WHERE locked_until < ? AND window_started_at < ?')->execute([$now, $now - 86400]);
            $pdo->prepare("DELETE FROM mastodon_account_outbox WHERE status='cancelled' AND updated_at < ?")->execute([$now - 30 * 86400]);
            $orphanCutoff = $now - 30 * 86400;
            $orphanMedia = $pdo->prepare(
                'SELECT m.id,m.filename FROM media_assets m
                 JOIN editor_media_uploads e ON e.media_id=m.id
                 WHERE e.created_at < ?
                 AND NOT EXISTS (SELECT 1 FROM post_media pm WHERE pm.media_id=m.id)'
            );
            $orphanMedia->execute([$orphanCutoff]);
            $orphanRows = $orphanMedia->fetchAll();
            if ($orphanRows !== []) {
                $orphanIds = array_map('intval', array_column($orphanRows, 'id'));
                $placeholders = implode(',', array_fill(0, count($orphanIds), '?'));
                $pdo->prepare('DELETE FROM media_assets WHERE id IN (' . $placeholders . ')')
                    ->execute($orphanIds);
                MediaUploads::removeStored(array_column($orphanRows, 'filename'));
            }
            PostScheduler::publishDue($now, 20);
            SocialProfileRefresh::refreshAvailable();
            $sent = MastodonOutbox::processAvailable(20);
            $sent += BlueskyOutbox::processAvailable(20);
            MastodonOutbox::checkRemotePosts(5);
            BlueskyOutbox::checkRemotePosts(5);

            $deleteDays = (int)setting('inactivity_delete_days', '0');
            if ($deleteDays > 0) {
                $inactive = $pdo->prepare(
                    "DELETE FROM users WHERE is_admin = 0 AND status = 'active'
                     AND COALESCE(last_login_at,created_at) < ?"
                );
                $inactive->execute([$now - $deleteDays * 86400]);
            }
            $state = $pdo->prepare(
                $pdo->getAttribute(PDO::ATTR_DRIVER_NAME) === 'sqlite'
                    ? 'INSERT INTO maintenance_state(key,value) VALUES(?,?) ON CONFLICT(key) DO UPDATE SET value=excluded.value'
                    : 'INSERT INTO maintenance_state(`key`,`value`) VALUES(?,?) ON DUPLICATE KEY UPDATE `value`=VALUES(`value`)'
            );
            $state->execute(['last_run_at', (string)$now]);
            return $sent;
        } finally {
            fclose($lock);
        }
    }

    public static function token(): string {
        $pdo = Database::connection();
        $prefix = $pdo->getAttribute(PDO::ATTR_DRIVER_NAME) === 'sqlite' ? 'INSERT OR IGNORE' : 'INSERT IGNORE';
        $key = $pdo->getAttribute(PDO::ATTR_DRIVER_NAME) === 'sqlite' ? 'key' : '`key`';
        $insert = $pdo->prepare($prefix . ' INTO settings(' . $key . ',value) VALUES(?,?)');
        $insert->execute(['maintenance_token', bin2hex(random_bytes(32))]);
        return setting('maintenance_token');
    }

    public static function log(string $status, ?int $sent): void {
        $pdo = Database::connection();
        $insert = $pdo->prepare('INSERT INTO maintenance_calls(called_at,status,mastodon_sent) VALUES(?,?,?)');
        $insert->execute([time(), $status, $sent]);
        $cutoff = $pdo->query('SELECT id FROM maintenance_calls ORDER BY id DESC LIMIT 1 OFFSET 4')->fetchColumn();
        if ($cutoff !== false) {
            $pdo->prepare('DELETE FROM maintenance_calls WHERE id < ?')->execute([(int)$cutoff]);
        }
    }
}
