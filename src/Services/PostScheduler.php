<?php
declare(strict_types=1);
namespace Inklet\Services;

use Inklet\Core\Database;
use Inklet\Services\MastodonOutbox;
use Inklet\Services\BlueskyOutbox;
use PDO;
use Throwable;

final class PostScheduler {
    public static function publishDue(int $now, int $limit = 20): int {
        $pdo = Database::connection();
        $query = $pdo->prepare(
            'SELECT p.id,p.published_at,s.scheduled_at
             FROM post_schedules s JOIN posts p ON p.id=s.post_id
             WHERE p.status=\'draft\' AND s.scheduled_at<=?
             ORDER BY s.scheduled_at,p.id LIMIT ?'
        );
        $query->bindValue(1, $now, PDO::PARAM_INT);
        $query->bindValue(2, max(1, min(100, $limit)), PDO::PARAM_INT);
        $query->execute();
        $duePosts = $query->fetchAll();
        $published = 0;
        foreach ($duePosts as $post) {
            $postId = (int)$post['id'];
            $scheduledAt = (int)$post['scheduled_at'];
            $pdo->beginTransaction();
            try {
                $update = $pdo->prepare(
                    'UPDATE posts SET status=\'published\',published_at=COALESCE(published_at,?),updated_at=?
                     WHERE id=? AND status=\'draft\'
                     AND EXISTS (
                         SELECT 1 FROM post_schedules
                         WHERE post_id=? AND scheduled_at=? AND scheduled_at<=?
                     )'
                );
                $update->execute([$scheduledAt, $now, $postId, $postId, $scheduledAt, $now]);
                if ($update->rowCount() === 1) {
                    $pdo->prepare('DELETE FROM post_schedules WHERE post_id=? AND scheduled_at=?')
                        ->execute([$postId, $scheduledAt]);
                    $pdo->prepare('DELETE FROM draft_shares WHERE post_id=?')->execute([$postId]);
                    if ($post['published_at'] === null) {
                        MastodonOutbox::queuePublishedPost($postId);
                        BlueskyOutbox::queuePublishedPost($postId);
                    }
                    $published++;
                }
                $pdo->commit();
            } catch (Throwable $error) {
                if ($pdo->inTransaction()) {
                    $pdo->rollBack();
                }
                throw $error;
            }
        }
        return $published;
    }
}
