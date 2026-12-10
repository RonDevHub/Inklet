<?php
declare(strict_types=1);
namespace Inklet\Services;

use Inklet\Core\Database;
use RuntimeException;

final class DraftSharing {
    public static function createForDraft(int $postId): string {
        $pdo = Database::connection();
        $statusQuery = $pdo->prepare('SELECT status FROM posts WHERE id=?');
        $statusQuery->execute([$postId]);
        if ($statusQuery->fetchColumn() !== 'draft') {
            throw new RuntimeException('Draft sharing is only available for unpublished drafts.');
        }

        $token = bin2hex(random_bytes(32));
        $pdo->prepare('DELETE FROM draft_shares WHERE post_id=?')->execute([$postId]);
        $pdo->prepare('INSERT INTO draft_shares(post_id,token_hash,created_at) VALUES(?,?,?)')
            ->execute([$postId, hash('sha256', $token), time()]);
        return $token;
    }

    public static function revoke(int $postId): void {
        Database::connection()->prepare('DELETE FROM draft_shares WHERE post_id=?')->execute([$postId]);
    }

    public static function hasActiveLink(int $postId): bool {
        $query = Database::connection()->prepare(
            "SELECT 1 FROM draft_shares d JOIN posts p ON p.id=d.post_id
             WHERE d.post_id=? AND p.status='draft'"
        );
        $query->execute([$postId]);
        return $query->fetchColumn() !== false;
    }

    public static function findDraftByToken(string $token): ?array {
        if (preg_match('/^[a-f0-9]{64}$/D', $token) !== 1) {
            return null;
        }
        $query = Database::connection()->prepare(
            "SELECT p.*,b.title AS blog_title,b.slug AS blog_slug
             FROM draft_shares d
             JOIN posts p ON p.id=d.post_id
             JOIN blogs b ON b.id=p.blog_id
             WHERE d.token_hash=? AND p.status='draft'
             LIMIT 1"
        );
        $query->execute([hash('sha256', $token)]);
        $post = $query->fetch();
        return $post === false ? null : $post;
    }
}
