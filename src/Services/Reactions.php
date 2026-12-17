<?php
declare(strict_types=1);
namespace Inklet\Services;

use Inklet\Core\App;
use Inklet\Core\Env;
use PDO;
use RuntimeException;

final class Reactions {
    public const OPTIONS = [
        'love' => ['emoji' => '❤️', 'label' => 'Love'],
        'insightful' => ['emoji' => '💡', 'label' => 'Insightful'],
        'thoughtful' => ['emoji' => '💭', 'label' => 'Thoughtful'],
        'celebrate' => ['emoji' => '🎉', 'label' => 'Celebrate'],
        'thanks' => ['emoji' => '🙏', 'label' => 'Thank you'],
    ];
    private const COOKIE_LIFETIME = 31536000;
    private const RATE_WINDOW = 600;
    private const RATE_LIMIT = 12;
    private const POLL_RATE_LIMIT = 1200;

    public static function cookieName(): string {
        return Env::cookieName('reaction');
    }

    public static function visitorHash(bool $issueCookie = false): ?string {
        $cookieName = self::cookieName();
        $token = $_COOKIE[$cookieName] ?? null;
        if (!is_string($token) || preg_match('/^[a-f0-9]{64}$/D', $token) !== 1) {
            if (!$issueCookie) {
                return null;
            }
            $token = bin2hex(random_bytes(32));
            if (!setcookie($cookieName, $token, [
                'expires' => time() + self::COOKIE_LIFETIME,
                'path' => '/',
                'secure' => Env::secureCookies(),
                'httponly' => true,
                'samesite' => 'Lax',
            ])) {
                throw new RuntimeException('Unable to set the reaction cookie.');
            }
            $_COOKIE[$cookieName] = $token;
        }
        return hash_hmac('sha256', 'reaction-visitor:' . $token, self::key());
    }

    public static function counts(PDO $pdo, int $postId): array {
        $query = $pdo->prepare('SELECT reaction,COUNT(*) AS total FROM post_reactions WHERE post_id=? GROUP BY reaction');
        $query->execute([$postId]);
        $counts = array_fill_keys(array_keys(self::OPTIONS), 0);
        foreach ($query->fetchAll() as $row) {
            if (array_key_exists($row['reaction'], $counts)) {
                $counts[$row['reaction']] = (int)$row['total'];
            }
        }
        return $counts;
    }

    public static function current(PDO $pdo, int $postId, ?string $visitorHash): ?string {
        if ($visitorHash === null) {
            return null;
        }
        $query = $pdo->prepare('SELECT reaction FROM post_reactions WHERE post_id=? AND visitor_hash=?');
        $query->execute([$postId, $visitorHash]);
        $reaction = $query->fetchColumn();
        return is_string($reaction) && array_key_exists($reaction, self::OPTIONS) ? $reaction : null;
    }

    public static function consumeRateLimit(PDO $pdo): bool {
        return self::consumeAddressRateLimit($pdo, 'reaction-rate', self::RATE_LIMIT);
    }

    public static function consumePollRateLimit(PDO $pdo): bool {
        return self::consumeAddressRateLimit($pdo, 'reaction-poll', self::POLL_RATE_LIMIT);
    }

    public static function rateLimitRetryAfter(): int {
        return self::RATE_WINDOW - (time() % self::RATE_WINDOW);
    }

    private static function consumeAddressRateLimit(PDO $pdo, string $scope, int $limit): bool {
        $address = (string)($_SERVER['REMOTE_ADDR'] ?? '');
        $addressHash = hash_hmac('sha256', $scope . ':' . $address, self::key());
        $window = intdiv(time(), self::RATE_WINDOW) * self::RATE_WINDOW;
        $sql = $pdo->getAttribute(PDO::ATTR_DRIVER_NAME) === 'sqlite'
            ? 'INSERT INTO reaction_rate_limits(address_hash,window_start,request_count) VALUES(?,?,1)
               ON CONFLICT(address_hash,window_start) DO UPDATE SET request_count=request_count+1'
            : 'INSERT INTO reaction_rate_limits(address_hash,window_start,request_count) VALUES(?,?,1)
               ON DUPLICATE KEY UPDATE request_count=request_count+1';
        $pdo->prepare($sql)->execute([$addressHash, $window]);
        $query = $pdo->prepare('SELECT request_count FROM reaction_rate_limits WHERE address_hash=? AND window_start=?');
        $query->execute([$addressHash, $window]);
        $count = (int)$query->fetchColumn();
        $pdo->prepare('DELETE FROM reaction_rate_limits WHERE window_start < ?')->execute([$window - self::RATE_WINDOW]);
        return $count <= $limit;
    }

    private static function key(): string {
        $configured = App::config('key');
        if (!is_string($configured) || strlen($configured) < 32) {
            throw new RuntimeException('A valid application key is required for reactions.');
        }
        return hash_hmac('sha256', 'inklet-reactions-v1', $configured, true);
    }
}
