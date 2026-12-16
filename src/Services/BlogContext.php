<?php
declare(strict_types=1);
namespace Inklet\Services;

use PDO;

final class BlogContext {
    public static function all(PDO $pdo, int $userId): array {
        $query = $pdo->prepare(
            'SELECT b.id,b.title,b.slug,b.timezone,b.created_at,
                    (SELECT COUNT(*) FROM posts p WHERE p.blog_id=b.id) AS post_count,
                    (SELECT COUNT(*) FROM posts p WHERE p.blog_id=b.id AND p.status=\'published\') AS published_count
             FROM blogs b WHERE b.user_id=? ORDER BY b.created_at,b.id'
        );
        $query->execute([$userId]);
        return $query->fetchAll(PDO::FETCH_ASSOC);
    }

    public static function current(PDO $pdo, int $userId): ?array {
        $activeId = (int)($_SESSION['active_blog_id'] ?? 0);
        $activeOwnerId = (int)($_SESSION['active_blog_owner_id'] ?? 0);
        if ($activeId > 0 && $activeOwnerId === $userId) {
            $query = $pdo->prepare('SELECT * FROM blogs WHERE id=? AND user_id=?');
            $query->execute([$activeId, $userId]);
            $blog = $query->fetch(PDO::FETCH_ASSOC);
            if (is_array($blog)) {
                return $blog;
            }
        }

        $query = $pdo->prepare('SELECT * FROM blogs WHERE user_id=? ORDER BY created_at,id LIMIT 1');
        $query->execute([$userId]);
        $blog = $query->fetch(PDO::FETCH_ASSOC);
        if (!is_array($blog)) {
            unset($_SESSION['active_blog_id'], $_SESSION['active_blog_owner_id']);
            return null;
        }
        self::remember($userId, (int)$blog['id']);
        return $blog;
    }

    public static function select(PDO $pdo, int $userId, int $blogId): ?array {
        $query = $pdo->prepare('SELECT * FROM blogs WHERE id=? AND user_id=?');
        $query->execute([$blogId, $userId]);
        $blog = $query->fetch(PDO::FETCH_ASSOC);
        if (!is_array($blog)) {
            return null;
        }
        self::remember($userId, $blogId);
        return $blog;
    }

    public static function remember(int $userId, int $blogId): void {
        $_SESSION['active_blog_id'] = $blogId;
        $_SESSION['active_blog_owner_id'] = $userId;
    }

    public static function limit(): int {
        return max(1, min(20, (int)setting('blogs_per_user_limit', '1')));
    }
}
