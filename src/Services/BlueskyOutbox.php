<?php
declare(strict_types=1);
namespace Inklet\Services;

use Inklet\Core\App;
use Inklet\Core\Database;
use Inklet\Core\Security;
use PDO;
use RuntimeException;

final class BlueskyOutbox {
    private const REMOTE_CHECK_INTERVAL = 43200;
    private const REMOTE_CHECK_RETRY_INTERVAL = 3600;
    private const REMOTE_CHECK_LEASE = 300;

    public static function enqueue(int $postId, ?int $accountId = null): bool {
        $pdo = Database::connection();
        if ($accountId === null) {
            $accounts = $pdo->prepare(
                'SELECT a.id FROM bluesky_accounts a JOIN blogs b ON b.id=a.blog_id AND b.user_id=a.user_id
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
            'SELECT b.id,b.visibility FROM bluesky_accounts a JOIN blogs b ON b.id=a.blog_id AND b.user_id=a.user_id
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
            $prefix . " INTO bluesky_account_outbox(post_id,account_id,event_key,status,attempts,created_at,updated_at)
             VALUES(?, ?, 'published-v1', 'pending', 0, ?, ?)"
        );
        $now = time();
        $statement->execute([$postId, $accountId, $now, $now]);
        if ($statement->rowCount() === 1) {
            return true;
        }
        $retry = $pdo->prepare(
            "UPDATE bluesky_account_outbox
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
             JOIN bluesky_accounts c ON c.blog_id=b.id AND c.user_id=b.user_id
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
                $exists = Bluesky::postExists(
                    (string)$job['service_url'],
                    (string)$job['account_handle'],
                    (string)$job['account_did'],
                    Security::decrypt((string)$job['app_password_encrypted']),
                    (string)$job['remote_status_id']
                );
                if ($exists) {
                    Database::connection()->prepare(
                        'UPDATE bluesky_account_outbox SET remote_checked_at=?,last_error=NULL WHERE id=?'
                    )->execute([time(), (int)$job['id']]);
                } else {
                    Database::connection()->prepare(
                        "UPDATE bluesky_account_outbox
                         SET status='failed',last_error=? WHERE id=?"
                    )->execute([
                        'This post is no longer available on Bluesky. You can send it again.',
                        (int)$job['id'],
                    ]);
                }
            } catch (RuntimeException $error) {
                $message = 'Could not verify the Bluesky post: ' . $error->getMessage();
                $retryAt = time() - self::REMOTE_CHECK_INTERVAL + self::REMOTE_CHECK_RETRY_INTERVAL;
                Database::connection()->prepare(
                    'UPDATE bluesky_account_outbox SET remote_checked_at=?,last_error=? WHERE id=?'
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
        $sql = "SELECT o.id,o.remote_status_id,a.service_url,a.account_handle,a.account_did,a.app_password_encrypted
                FROM bluesky_account_outbox o
                JOIN bluesky_accounts a ON a.id=o.account_id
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
                "UPDATE bluesky_account_outbox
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
        $sql = "SELECT id,status,attempts,updated_at FROM bluesky_account_outbox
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
                'UPDATE bluesky_account_outbox SET status=?,attempts=attempts+1,updated_at=? WHERE id=? AND status=? AND updated_at=?'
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
            'SELECT o.id,o.post_id,o.attempts,p.status,p.title,p.slug,p.excerpt,
                    b.id AS blog_id,b.slug AS blog_slug,b.title AS blog_title,b.visibility,
                    c.id AS account_id,c.service_url,c.account_handle,c.account_did,
                    c.app_password_encrypted,c.status_template
             FROM bluesky_account_outbox o
             JOIN posts p ON p.id=o.post_id
             JOIN blogs b ON b.id=p.blog_id
             LEFT JOIN bluesky_accounts c ON c.id=o.account_id AND c.blog_id=b.id AND c.user_id=b.user_id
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
        if (!is_string($job['service_url']) || !is_string($job['app_password_encrypted'])) {
            self::finish($jobId, 'failed', 'Bluesky connection not available.');
            return false;
        }
        try {
            $password = Security::decrypt($job['app_password_encrypted']);
            $url = rtrim((string)App::config('url'), '/') . '/blog/'
                . rawurlencode((string)$job['blog_slug']) . '/' . rawurlencode((string)$job['slug']);
            $text = Bluesky::renderPost((string)$job['status_template'], (string)$job['title'], $url);
            $attachments = $pdo->prepare(
                'SELECT m.filename,m.mime_type,m.size_bytes FROM post_media pm
                 JOIN media_assets m ON m.id=pm.media_id WHERE pm.post_id=? ORDER BY pm.position LIMIT 4'
            );
            $attachments->execute([(int)$job['post_id']]);
            $media = [];
            foreach ($attachments->fetchAll() as $attachment) {
                $filename = (string)$attachment['filename'];
                if (preg_match('/^[a-f0-9]{64}\.(?:jpg|png|webp)$/', $filename) !== 1) {
                    continue;
                }
                $path = App::$basePath . '/storage/uploads/' . $filename;
                if (!is_file($path) || (int)filesize($path) !== (int)$attachment['size_bytes']) {
                    throw new RuntimeException('A local Bluesky attachment is no longer available.');
                }
                $media[] = ['path' => $path, 'mime_type' => (string)$attachment['mime_type']];
            }
            $externalCard = $media === [] ? self::externalCard($pdo, $job, $url) : null;
            $published = Bluesky::publish(
                (string)$job['service_url'],
                (string)$job['account_handle'],
                (string)$job['account_did'],
                $password,
                $text,
                $media,
                $externalCard
            );
            $now = time();
            $pdo->prepare(
                "UPDATE bluesky_account_outbox SET status='sent',remote_status_id=?,remote_status_url=?,published_at=?,last_error=NULL,updated_at=? WHERE id=?"
            )->execute([$published['id'], $published['url'], $now, $now, $jobId]);
            return true;
        } catch (RuntimeException $error) {
            self::retry($jobId, (int)$job['attempts'], $error->getMessage());
            return false;
        }
    }

    private static function externalCard(PDO $pdo, array $job, string $url): array {
        $description = html_entity_decode(
            strip_tags((string)($job['excerpt'] ?? '')),
            ENT_QUOTES | ENT_HTML5,
            'UTF-8'
        );
        $description = preg_replace('/\s+/u', ' ', trim($description)) ?? '';
        if ($description === '') {
            $description = 'Read "' . (string)$job['title'] . '" on ' . (string)$job['blog_title'] . '.';
        }
        return [
            'uri' => $url,
            'title' => mb_substr((string)$job['title'], 0, 300),
            'description' => mb_substr($description, 0, 300),
            'thumbnail' => self::openGraphThumbnail($pdo, (int)$job['blog_id']),
        ];
    }

    private static function openGraphThumbnail(PDO $pdo, int $blogId): array {
        $blogImageQuery = $pdo->prepare(
            "SELECT filename,mime_type FROM upload_metadata WHERE blog_id=? AND kind='og_image'"
        );
        $blogImageQuery->execute([$blogId]);
        $siteImageQuery = $pdo->prepare("SELECT filename,mime_type FROM site_assets WHERE kind='og_image'");
        $siteImageQuery->execute();
        $candidates = array_merge(
            $blogImageQuery->fetchAll(PDO::FETCH_ASSOC),
            $siteImageQuery->fetchAll(PDO::FETCH_ASSOC),
            [['filename' => 'default-og.png', 'mime_type' => 'image/png', 'is_default' => true]]
        );
        foreach ($candidates as $candidate) {
            $filename = (string)($candidate['filename'] ?? '');
            $mimeType = (string)($candidate['mime_type'] ?? '');
            $isDefault = !empty($candidate['is_default']);
            if ($isDefault) {
                $path = App::$basePath . '/public/assets/default-og.png';
                $validFilename = $filename === 'default-og.png';
            } else {
                $path = App::$basePath . '/storage/uploads/' . $filename;
                $validFilename = preg_match('/^[a-f0-9]{64}\.(?:jpg|png|webp)$/', $filename) === 1;
            }
            if (!$validFilename || !in_array($mimeType, ['image/jpeg', 'image/png', 'image/webp'], true)
                || !is_file($path)) {
                continue;
            }
            $size = filesize($path);
            $imageInfo = @getimagesize($path);
            if ($size === false || $size < 1 || $size > 1 * 1024 * 1024
                || !is_array($imageInfo) || ($imageInfo['mime'] ?? null) !== $mimeType) {
                continue;
            }
            return ['path' => $path, 'mime_type' => $mimeType];
        }
        throw new RuntimeException('No suitable Open Graph image is available for the Bluesky link preview.');
    }

    private static function finish(int $jobId, string $status, string $message): void {
        Database::connection()->prepare(
            'UPDATE bluesky_account_outbox SET status=?,last_error=?,updated_at=? WHERE id=?'
        )->execute([$status, mb_substr($message, 0, 500), time(), $jobId]);
    }

    private static function retry(int $jobId, int $attempts, string $message): void {
        $status = $attempts >= 5 ? 'failed' : 'retry';
        Database::connection()->prepare(
            'UPDATE bluesky_account_outbox SET status=?,last_error=?,updated_at=? WHERE id=?'
        )->execute([$status, mb_substr($message, 0, 500), time(), $jobId]);
    }
}
