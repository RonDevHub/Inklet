<?php
declare(strict_types=1);
namespace Inklet\Services;

use Inklet\Core\App;
use Inklet\Core\Database;
use Inklet\Core\Security;
use PDO;
use RuntimeException;

final class MastodonOutbox {
    public static function enqueue(int $postId): bool {
        $pdo = Database::connection();
        $driver = $pdo->getAttribute(PDO::ATTR_DRIVER_NAME);
        $prefix = $driver === 'sqlite' ? 'INSERT OR IGNORE' : 'INSERT IGNORE';
        $statement = $pdo->prepare(
            $prefix . " INTO mastodon_outbox(post_id,event_key,status,attempts,created_at,updated_at)
             VALUES(?, 'published-v1', 'pending', 0, ?, ?)"
        );
        $now = time();
        $statement->execute([$postId, $now, $now]);
        if ($statement->rowCount() === 1) {
            return true;
        }
        $retry = $pdo->prepare(
            "UPDATE mastodon_outbox SET status='pending',attempts=0,last_error=NULL,updated_at=?
             WHERE post_id=? AND event_key='published-v1' AND status IN ('failed','cancelled')"
        );
        $retry->execute([$now, $postId]);
        return $retry->rowCount() === 1;
    }

    public static function queuePublishedPost(int $postId): bool {
        $query = Database::connection()->prepare(
            "SELECT c.user_id FROM posts p JOIN blogs b ON b.id=p.blog_id
             JOIN mastodon_connections c ON c.user_id=b.user_id
             WHERE p.id=? AND p.status='published' AND c.auto_publish=1"
        );
        $query->execute([$postId]);
        return $query->fetchColumn() !== false && self::enqueue($postId);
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

    private static function claim(): ?int {
        $pdo = Database::connection();
        $driver = $pdo->getAttribute(PDO::ATTR_DRIVER_NAME);
        $now = time();
        $delay = "CASE WHEN attempts <= 1 THEN 30 WHEN attempts = 2 THEN 60
                  WHEN attempts = 3 THEN 120 WHEN attempts = 4 THEN 300 ELSE 3600 END";
        $sql = "SELECT id,status,attempts,updated_at FROM mastodon_outbox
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
                'UPDATE mastodon_outbox SET status=?,attempts=attempts+1,updated_at=? WHERE id=? AND status=? AND updated_at=?'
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
            'SELECT o.id,o.post_id,o.attempts,p.status,p.title,p.slug,b.slug AS blog_slug,
                    c.instance_url,c.access_token_encrypted,c.status_template
             FROM mastodon_outbox o
             JOIN posts p ON p.id=o.post_id
             JOIN blogs b ON b.id=p.blog_id
             LEFT JOIN mastodon_connections c ON c.user_id=b.user_id
             WHERE o.id=?'
        );
        $query->execute([$jobId]);
        $job = $query->fetch();
        if (!$job) {
            return false;
        }
        if ($job['status'] !== 'published') {
            self::finish($jobId, 'cancelled', 'Beitrag ist nicht mehr veröffentlicht.');
            return false;
        }
        if (!is_string($job['instance_url']) || !is_string($job['access_token_encrypted'])
            || $job['access_token_encrypted'] === '') {
            self::finish($jobId, 'failed', 'Mastodon-Verbindung nicht vorhanden.');
            return false;
        }

        try {
            $token = Security::decrypt($job['access_token_encrypted']);
            $url = rtrim((string)App::config('url'), '/') . '/blog/'
                . rawurlencode((string)$job['blog_slug']) . '/' . rawurlencode((string)$job['slug']);
            $status = Mastodon::renderStatus((string)$job['status_template'], (string)$job['title'], $url);
            $published = Mastodon::publish((string)$job['instance_url'], $token, $status, 'inklet-outbox-' . $jobId);
            $now = time();
            $updatePost = $pdo->prepare(
                'UPDATE posts SET mastodon_status_id=?,mastodon_published_at=?,mastodon_error=NULL WHERE id=?'
            );
            $updatePost->execute([$published['id'], $now, $job['post_id']]);
            $updateJob = $pdo->prepare(
                "UPDATE mastodon_outbox SET status='sent',remote_status_id=?,published_at=?,last_error=NULL,updated_at=? WHERE id=?"
            );
            $updateJob->execute([$published['id'], $now, $now, $jobId]);
            return true;
        } catch (RuntimeException $error) {
            self::retry($jobId, (int)$job['attempts'], $error->getMessage());
            return false;
        }
    }

    private static function finish(int $jobId, string $status, string $message): void {
        $query = Database::connection()->prepare(
            'UPDATE mastodon_outbox SET status=?,last_error=?,updated_at=? WHERE id=?'
        );
        $query->execute([$status, mb_substr($message, 0, 500), time(), $jobId]);
    }

    private static function retry(int $jobId, int $attempts, string $message): void {
        $status = $attempts >= 5 ? 'failed' : 'retry';
        $query = Database::connection()->prepare(
            'UPDATE mastodon_outbox SET status=?,last_error=?,updated_at=? WHERE id=?'
        );
        $query->execute([$status, mb_substr($message, 0, 500), time(), $jobId]);
        $post = Database::connection()->prepare(
            'UPDATE posts SET mastodon_error=? WHERE id=(SELECT post_id FROM mastodon_outbox WHERE id=?)'
        );
        $post->execute([mb_substr($message, 0, 500), $jobId]);
    }
}
