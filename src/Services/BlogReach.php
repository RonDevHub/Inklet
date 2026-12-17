<?php
declare(strict_types=1);
namespace Inklet\Services;

use PDO;

final class BlogReach {
    public static function isBlogRestricted(PDO $pdo, int $blogId): bool {
        $query = $pdo->prepare(
            "SELECT 1 FROM community_reach_restrictions
             WHERE active=1 AND target_type='blog' AND target_id=? LIMIT 1"
        );
        $query->execute([$blogId]);
        return $query->fetchColumn() !== false;
    }

    public static function isPostRestricted(PDO $pdo, int $postId, int $blogId): bool {
        $query = $pdo->prepare(
            "SELECT 1 FROM community_reach_restrictions
             WHERE active=1 AND ((target_type='post' AND target_id=?) OR (target_type='blog' AND target_id=?))
             LIMIT 1"
        );
        $query->execute([$postId, $blogId]);
        return $query->fetchColumn() !== false;
    }

    public static function publicPostPredicate(): string {
        return "NOT EXISTS (
            SELECT 1 FROM community_reach_restrictions reach
            WHERE reach.active=1 AND (
                (reach.target_type='post' AND reach.target_id=p.id)
                OR (reach.target_type='blog' AND reach.target_id=b.id)
            )
        )";
    }
}
