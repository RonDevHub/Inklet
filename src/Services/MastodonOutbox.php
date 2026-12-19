<?php
declare(strict_types=1);
namespace Inklet\Services;

use Inklet\Core\App;
use Inklet\Core\Database;
use Inklet\Core\Security;
use PDO;
use RuntimeException;

final class MastodonOutbox {
    private const REMOTE_CHECK_INTERVAL = 43200;
    private const REMOTE_CHECK_RETRY_INTERVAL = 3600;
    private const REMOTE_CHECK_LEASE = 300;

    public static function enqueue(int $postId, ?int $accountId = null): bool {
        $pdo = Database::connection();
        if ($accountId === null) {
            $accounts = $pdo->prepare(
                'SELECT a.id FROM mastodon_accounts a
                 JOIN blogs b ON b.id=a.blog_id AND b.user_id=a.user_id
                 JOIN posts p ON p.blog_id=b.id WHERE p.id=?'
            );
            $accounts->execute([$postId]);
            $queued = false;
            foreach ($accounts->fetchAll(PDO::FETCH_COLUMN) as $id) {
                $queued = self::enqueue($postId, (int)$id) || $queued;
            }
            return $queued;
        }
        $owned = $pdo->prepare(
            'SELECT b.id,b.visibility FROM mastodon_accounts a JOIN blogs b ON b.id=a.blog_id AND b.user_id=a.user_id
             JOIN posts p ON p.blog_id=b.id WHERE p.id=? AND a.id=?'
        );
        $owned->execute([$postId, $accountId]);
        $blog = $owned->fetch(PDO::FETCH_ASSOC);
        if (!is_array($blog)
            || in_array(BlogVisibility::mode($blog), ['private', 'password'], true)
            || BlogReach::isPostRestricted($pdo, $postId, (int)$blog['id'])) {
            return false;
        }
        $driver = $pdo->getAttribute(PDO::ATTR_DRIVER_NAME);
        $prefix = $driver === 'sqlite' ? 'INSERT OR IGNORE' : 'INSERT IGNORE';
        $statement = $pdo->prepare(
            $prefix . " INTO mastodon_account_outbox(post_id,account_id,event_key,status,attempts,created_at,updated_at)
             VALUES(?, ?, 'published-v1', 'pending', 0, ?, ?)"
        );
        $now = time();
        $statement->execute([$postId, $accountId, $now, $now]);
        if ($statement->rowCount() === 1) {
            return true;
        }
        $retry = $pdo->prepare(
            "UPDATE mastodon_account_outbox
             SET status='pending',attempts=0,last_error=NULL,remote_status_id=NULL,remote_status_url=NULL,
                 published_at=NULL,remote_checked_at=NULL,remote_check_requested=0,updated_at=?
             WHERE post_id=? AND account_id=? AND event_key='published-v1' AND status IN ('failed','cancelled')"
        );
        $retry->execute([$now, $postId, $accountId]);
        return $retry->rowCount() === 1;
    }

    public static function queuePublishedPost(int $postId): bool {
        $query = Database::connection()->prepare(
            "SELECT c.id FROM posts p JOIN blogs b ON b.id=p.blog_id
             JOIN mastodon_accounts c ON c.blog_id=b.id AND c.user_id=b.user_id
             WHERE p.id=? AND p.status='published' AND c.auto_publish=1"
        );
        $query->execute([$postId]);
        $queued = false;
        foreach ($query->fetchAll(PDO::FETCH_COLUMN) as $accountId) {
            $queued = self::enqueue($postId, (int)$accountId) || $queued;
        }
        return $queued;
    }

    public static function processAvailable(int $limit = 10): int {
        $sent = 0;
        for ($i = 0; $i < max(1, min(100, $limit)); $i++) {
            $jobId = self::claim();
            if ($jobId === null) {
                break;
            }
            if (self::send($jobId)) {
                $sent++;
            }
        }
        return $sent;
    }

    public static function checkRemotePosts(int $limit = 5): int {
        $checked = 0;
        foreach (self::claimRemoteChecks($limit) as $job) {
            try {
                $exists = Mastodon::statusExists(
                    (string)$job['instance_url'],
                    Security::decrypt((string)$job['access_token_encrypted']),
                    (string)$job['remote_status_id']
                );
                if ($exists) {
                    Database::connection()->prepare(
                        'UPDATE mastodon_account_outbox SET remote_checked_at=?,last_error=NULL WHERE id=?'
                    )->execute([time(), (int)$job['id']]);
                } else {
                    Database::connection()->prepare(
                        "UPDATE mastodon_account_outbox
                         SET status='failed',last_error=? WHERE id=?"
                    )->execute([
                        'This post is no longer available on Mastodon. You can send it again.',
                        (int)$job['id'],
                    ]);
                }
            } catch (RuntimeException $error) {
                $message = $error->getMessage();
                if (str_contains($message, 'HTTP 401') || str_contains($message, 'HTTP 403')) {
                    $message = 'Mastodon post checks need read:statuses access. Reconnect this account to enable checks.';
                } else {
                    $message = 'Could not verify the Mastodon post: ' . $message;
                }
                $retryAt = time() - self::REMOTE_CHECK_INTERVAL + self::REMOTE_CHECK_RETRY_INTERVAL;
                Database::connection()->prepare(
                    'UPDATE mastodon_account_outbox SET remote_checked_at=?,last_error=? WHERE id=?'
                )->execute([$retryAt, mb_substr($message, 0, 500), (int)$job['id']]);
            }
            $checked++;
        }
        return $checked;
    }

    private static function claimRemoteChecks(int $limit): array {
        $pdo = Database::connection();
        $limit = max(1, min(100, $limit));
        $dueBefore = time() - self::REMOTE_CHECK_INTERVAL;
        $sql = "SELECT o.id,o.remote_status_id,a.instance_url,a.access_token_encrypted
                FROM mastodon_account_outbox o
                JOIN mastodon_accounts a ON a.id=o.account_id
                WHERE o.status='sent' AND o.remote_status_id IS NOT NULL
                  AND (o.remote_check_requested=1 OR o.remote_checked_at IS NULL OR o.remote_checked_at<=?)
                ORDER BY o.remote_check_requested DESC,COALESCE(o.remote_checked_at,0),o.id
                LIMIT $limit";
        if ($pdo->getAttribute(PDO::ATTR_DRIVER_NAME) === 'mysql') {
            $sql .= ' FOR UPDATE';
        }
        $pdo->beginTransaction();
        try {
            $query = $pdo->prepare($sql);
            $query->execute([$dueBefore]);
            $jobs = $query->fetchAll();
            $claim = $pdo->prepare(
                "UPDATE mastodon_account_outbox
                 SET remote_check_requested=0,remote_checked_at=?
                 WHERE id=? AND status='sent'
                   AND (remote_check_requested=1 OR remote_checked_at IS NULL OR remote_checked_at<=?)"
            );
            $now = time() - self::REMOTE_CHECK_INTERVAL + self::REMOTE_CHECK_LEASE;
            $claimed = [];
            foreach ($jobs as $job) {
                $claim->execute([$now, (int)$job['id'], $dueBefore]);
                if ($claim->rowCount() === 1) {
                    $claimed[] = $job;
                }
            }
            $pdo->commit();
            return $claimed;
        } catch (\Throwable $error) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            throw $error;
        }
    }

    private static function claim(): ?int {
        $pdo = Database::connection();
        $driver = $pdo->getAttribute(PDO::ATTR_DRIVER_NAME);
        $now = time();
        $delay = "CASE WHEN attempts <= 1 THEN 30 WHEN attempts = 2 THEN 60
                  WHEN attempts = 3 THEN 120 WHEN attempts = 4 THEN 300 ELSE 3600 END";
        $sql = "SELECT id,status,attempts,updated_at FROM mastodon_account_outbox
                WHERE (status='pending' AND updated_at<=?)
                   OR (status='retry' AND updated_at <= ? - $delay)
                   OR (status='sending' AND updated_at <= ? - 300)
                ORDER BY id LIMIT 1";
        if ($driver === 'mysql') {
            $sql .= ' FOR UPDATE';
        }
        $pdo->beginTransaction();
        try {
            $query = $pdo->prepare($sql);
            $query->execute([$now, $now, $now]);
            $row = $query->fetch();
            if (!$row) {
                $pdo->commit();
                return null;
            }
            $update = $pdo->prepare(
                'UPDATE mastodon_account_outbox SET status=?,attempts=attempts+1,updated_at=? WHERE id=? AND status=? AND updated_at=?'
            );
            $update->execute(['sending', $now, $row['id'], $row['status'], $row['updated_at']]);
            if ($update->rowCount() !== 1) {
                $pdo->rollBack();
                return null;
            }
            $pdo->commit();
            return (int)$row['id'];
        } catch (\Throwable $error) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            throw $error;
        }
    }

    private static function send(int $jobId): bool {
        $pdo = Database::connection();
        $query = $pdo->prepare(
            'SELECT o.id,o.post_id,o.attempts,p.status,p.title,p.slug,b.id AS blog_id,b.slug AS blog_slug,b.visibility,
                    c.id AS account_id,c.instance_url,c.account_handle,c.access_token_encrypted,c.status_template
             FROM mastodon_account_outbox o
             JOIN posts p ON p.id=o.post_id
             JOIN blogs b ON b.id=p.blog_id
             LEFT JOIN mastodon_accounts c ON c.id=o.account_id AND c.blog_id=b.id AND c.user_id=b.user_id
             WHERE o.id=?'
        );
        $query->execute([$jobId]);
        $job = $query->fetch();
        if (!$job) {
            return false;
        }
        if ($job['status'] !== 'published') {
            self::finish($jobId, 'cancelled', 'The post is no longer published.');
            return false;
        }
        if (in_array(BlogVisibility::mode($job), ['private', 'password'], true)) {
            self::finish($jobId, 'cancelled', 'The blog is no longer publicly accessible.');
            return false;
        }
        if (BlogReach::isPostRestricted($pdo, (int)$job['post_id'], (int)$job['blog_id'])) {
            self::finish($jobId, 'cancelled', 'The post is temporarily unavailable.');
            return false;
        }
        if (!is_string($job['instance_url']) || !is_string($job['access_token_encrypted'])
            || $job['access_token_encrypted'] === '') {
            self::finish($jobId, 'failed', 'Mastodon connection not available.');
            return false;
        }

        try {
            $token = Security::decrypt($job['access_token_encrypted']);
            $url = rtrim((string)App::config('url'), '/') . '/blog/'
                . rawurlencode((string)$job['blog_slug']) . '/' . rawurlencode((string)$job['slug']);
            $status = Mastodon::renderStatus((string)$job['status_template'], (string)$job['title'], $url);
            $attachments = $pdo->prepare(
                'SELECT m.filename,m.mime_type,m.size_bytes FROM post_media pm
                 JOIN media_assets m ON m.id=pm.media_id WHERE pm.post_id=? ORDER BY pm.position LIMIT 4'
            );
            $attachments->execute([(int)$job['post_id']]);
            $mediaIds = [];
            foreach ($attachments->fetchAll() as $attachment) {
                $filename = (string)$attachment['filename'];
                if (preg_match('/^[a-f0-9]{64}\.(?:jpg|png|webp|gif|ogg)$/', $filename) !== 1) {
                    throw new RuntimeException('A local Mastodon attachment has an invalid filename.');
                }
                $path = App::$basePath . '/storage/uploads/' . $filename;
                if (!is_file($path) || (int)filesize($path) !== (int)$attachment['size_bytes']) {
                    throw new RuntimeException('A local Mastodon attachment is no longer available.');
                }
                $mediaIds[] = Mastodon::uploadMedia(
                    (string)$job['instance_url'],
                    $token,
                    $path,
                    (string)$attachment['mime_type']
                );
            }
            $published = Mastodon::publish(
                (string)$job['instance_url'],
                $token,
                $status,
                'inklet-outbox-' . $jobId,
                $mediaIds
            );
            $now = time();
            $remoteUrl = $published['url'] ?? null;
            if (!is_string($remoteUrl) || $remoteUrl === '') {
                $remoteUrl = Mastodon::statusUrl(
                    (string)$job['instance_url'],
                    (string)$job['account_handle'],
                    (string)$published['id']
                );
            }
            $updatePost = $pdo->prepare(
                'UPDATE posts SET mastodon_status_id=?,mastodon_published_at=?,mastodon_error=NULL WHERE id=?'
            );
            $updatePost->execute([$published['id'], $now, $job['post_id']]);
            $updateJob = $pdo->prepare(
                "UPDATE mastodon_account_outbox SET status='sent',remote_status_id=?,remote_status_url=?,published_at=?,last_error=NULL,updated_at=? WHERE id=?"
            );
            $updateJob->execute([$published['id'], $remoteUrl, $now, $now, $jobId]);
            return true;
        } catch (RuntimeException $error) {
            self::retry($jobId, (int)$job['attempts'], $error->getMessage());
            return false;
        }
    }

    private static function finish(int $jobId, string $status, string $message): void {
        $query = Database::connection()->prepare(
            'UPDATE mastodon_account_outbox SET status=?,last_error=?,updated_at=? WHERE id=?'
        );
        $query->execute([$status, mb_substr($message, 0, 500), time(), $jobId]);
    }

    private static function retry(int $jobId, int $attempts, string $message): void {
        $status = $attempts >= 5 ? 'failed' : 'retry';
        $query = Database::connection()->prepare(
            'UPDATE mastodon_account_outbox SET status=?,last_error=?,updated_at=? WHERE id=?'
        );
        $query->execute([$status, mb_substr($message, 0, 500), time(), $jobId]);
        $post = Database::connection()->prepare(
            'UPDATE posts SET mastodon_error=? WHERE id=(SELECT post_id FROM mastodon_account_outbox WHERE id=?)'
        );
        $post->execute([mb_substr($message, 0, 500), $jobId]);
    }
}
