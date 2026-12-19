<?php
declare(strict_types=1);
namespace Inklet\Services;

use Inklet\Core\App;
use Inklet\Core\Database;
use PDO;

final class BlogVisibility {
    public const MODES = ['unlisted', 'public', 'private', 'password'];
    private const PASSWORD_ATTEMPT_WINDOW = 900;
    private const PASSWORD_ATTEMPT_LIMIT = 10;

    public static function mode(array $blog): string {
        $mode = $blog['visibility'] ?? 'unlisted';
        return is_string($mode) && in_array($mode, self::MODES, true) ? $mode : 'private';
    }

    public static function isOwner(array $blog): bool {
        $userId = filter_var($_SESSION['user_id'] ?? null, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
        if ($userId === false || !isset($blog['user_id']) || (int)$blog['user_id'] !== (int)$userId) {
            return false;
        }
        $query = Database::connection()->prepare('SELECT 1 FROM users WHERE id=? AND status=?');
        $query->execute([(int)$userId, 'active']);
        return $query->fetchColumn() !== false;
    }

    public static function canView(array $blog): bool {
        if (self::isOwner($blog)) {
            return true;
        }

        return match (self::mode($blog)) {
            'unlisted', 'public' => true,
            'private' => false,
            'password' => self::hasSessionAccess($blog),
        };
    }

    public static function verifyAndGrant(array $blog, string $password): bool {
        $hash = $blog['visibility_password_hash'] ?? null;
        if (self::mode($blog) !== 'password'
            || !is_string($hash)
            || $hash === ''
            || !password_verify($password, $hash)) {
            return false;
        }

        if (!is_array($_SESSION['_unlocked_blogs'] ?? null)) {
            $_SESSION['_unlocked_blogs'] = [];
        }
        $_SESSION['_unlocked_blogs'][(int)$blog['id']] = hash('sha256', $hash);
        return true;
    }

    public static function consumePasswordAttempt(int $blogId): bool {
        $pdo = Database::connection();
        $window = intdiv(time(), self::PASSWORD_ATTEMPT_WINDOW) * self::PASSWORD_ATTEMPT_WINDOW;
        $address = (string)($_SERVER['REMOTE_ADDR'] ?? 'unknown');
        $key = App::config('key');
        if (!is_string($key) || strlen($key) < 32) {
            throw new \RuntimeException('The application key is not available for password rate limiting.');
        }
        $addressHash = hash_hmac('sha256', 'blog-password:' . $blogId . ':' . $address, $key);
        $sql = $pdo->getAttribute(PDO::ATTR_DRIVER_NAME) === 'sqlite'
            ? 'INSERT INTO blog_password_attempts(blog_id,address_hash,window_start,request_count)
               VALUES(?,?,?,1)
               ON CONFLICT(blog_id,address_hash,window_start)
               DO UPDATE SET request_count=request_count+1'
            : 'INSERT INTO blog_password_attempts(blog_id,address_hash,window_start,request_count)
               VALUES(?,?,?,1)
               ON DUPLICATE KEY UPDATE request_count=request_count+1';
        $pdo->prepare($sql)->execute([$blogId, $addressHash, $window]);
        $query = $pdo->prepare(
            'SELECT request_count FROM blog_password_attempts
             WHERE blog_id=? AND address_hash=? AND window_start=?'
        );
        $query->execute([$blogId, $addressHash, $window]);
        $count = (int)$query->fetchColumn();
        $pdo->prepare('DELETE FROM blog_password_attempts WHERE window_start<?')
            ->execute([$window - self::PASSWORD_ATTEMPT_WINDOW]);
        return $count <= self::PASSWORD_ATTEMPT_LIMIT;
    }

    public static function passwordRetryAfter(): int {
        return self::PASSWORD_ATTEMPT_WINDOW - (time() % self::PASSWORD_ATTEMPT_WINDOW);
    }

    private static function hasSessionAccess(array $blog): bool {
        $hash = $blog['visibility_password_hash'] ?? null;
        $blogId = filter_var(
            $blog['blog_id'] ?? $blog['id'] ?? null,
            FILTER_VALIDATE_INT,
            ['options' => ['min_range' => 1]]
        );
        if ($blogId === false || !is_array($_SESSION['_unlocked_blogs'] ?? null)) {
            return false;
        }
        $unlocked = $_SESSION['_unlocked_blogs'][$blogId] ?? null;
        return is_string($hash)
            && $hash !== ''
            && is_string($unlocked)
            && hash_equals(hash('sha256', $hash), $unlocked);
    }
}
