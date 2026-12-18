<?php
declare(strict_types=1);
namespace Inklet\Services;

use Inklet\Core\App;
use Inklet\Core\Database;
use Inklet\Core\Env;
use Inklet\Core\Markdown;
use Inklet\Core\Security;
use PDO;
use RuntimeException;

final class Community {
    public static function createThread(
        PDO $pdo,
        int $ownerUserId,
        ?int $blogId,
        string $kind,
        string $subject,
        string $body,
        int $senderUserId,
        ?int $sourceReportId = null,
        bool $fromAdmin = false
    ): int {
        $now = time();
        $query = $pdo->prepare(
            'INSERT INTO community_threads
                (owner_user_id,blog_id,kind,subject,status,admin_unread,user_unread,source_report_id,created_at,updated_at)
             VALUES(?,?,?,?,?,?,?,?,?,?)'
        );
        $query->execute([
            $ownerUserId,
            $blogId,
            $kind,
            $subject,
            'open',
            $fromAdmin ? 0 : 1,
            $fromAdmin ? 1 : 0,
            $sourceReportId,
            $now,
            $now,
        ]);
        $threadId = (int)$pdo->lastInsertId();
        $pdo->prepare(
            'INSERT INTO community_messages(thread_id,sender_user_id,body_markdown,created_at) VALUES(?,?,?,?)'
        )->execute([$threadId, $senderUserId, $body, $now]);
        return $threadId;
    }

    public static function appendMessage(
        PDO $pdo,
        int $threadId,
        int $senderUserId,
        bool $fromAdmin,
        string $body
    ): void {
        $now = time();
        $pdo->prepare(
            'INSERT INTO community_messages(thread_id,sender_user_id,body_markdown,created_at) VALUES(?,?,?,?)'
        )->execute([$threadId, $senderUserId, $body, $now]);
        $pdo->prepare(
            'UPDATE community_threads SET status=?,admin_unread=?,user_unread=?,updated_at=? WHERE id=?'
        )->execute(['open', $fromAdmin ? 0 : 1, $fromAdmin ? 1 : 0, $now, $threadId]);
    }

    public static function unreadCount(PDO $pdo, int $userId): int {
        $query = $pdo->prepare('SELECT COUNT(*) FROM community_threads WHERE owner_user_id=? AND user_unread=1');
        $query->execute([$userId]);
        return (int)$query->fetchColumn();
    }

    public static function headerUnreadCount(PDO $pdo, int $userId): int {
        if (!self::isAdmin($pdo, $userId)) {
            return self::unreadCount($pdo, $userId);
        }
        $query = $pdo->prepare(
            "SELECT COUNT(*) FROM (
                SELECT id FROM community_threads WHERE owner_user_id=? AND user_unread=1
                UNION
                SELECT id FROM community_threads WHERE admin_unread=1
            ) AS unread_threads"
        );
        $query->execute([$userId]);
        return (int)$query->fetchColumn();
    }

    public static function activeAnnouncements(PDO $pdo): array {
        $now = time();
        $query = $pdo->prepare(
            "SELECT id,title,body_markdown,display_mode,expires_at
             FROM community_announcements
             WHERE status='published' AND published_at<=? AND (expires_at IS NULL OR expires_at>?)
             ORDER BY published_at DESC,id DESC LIMIT 20"
        );
        $query->execute([$now, $now]);
        $announcements = [];
        foreach ($query->fetchAll(PDO::FETCH_ASSOC) as $announcement) {
            if ($announcement['display_mode'] === 'once') {
                $cookieName = Env::cookieName('announcement') . '_' . (int)$announcement['id'];
                if (isset($_COOKIE[$cookieName])) {
                    continue;
                }
                $expiresAt = $announcement['expires_at'] === null
                    ? $now + 31536000
                    : max($now + 86400, (int)$announcement['expires_at']);
                if (!setcookie($cookieName, '1', [
                    'expires' => $expiresAt,
                    'path' => '/',
                    'secure' => Env::secureCookies(),
                    'httponly' => true,
                    'samesite' => 'Lax',
                ])) {
                    throw new RuntimeException('Unable to set the announcement cookie.');
                }
                $_COOKIE[$cookieName] = '1';
            }
            $announcement['body_html'] = Markdown::render((string)$announcement['body_markdown']);
            $announcements[] = $announcement;
        }
        return $announcements;
    }

    public static function isAdmin(PDO $pdo, int $userId): bool {
        $query = $pdo->prepare("SELECT is_admin FROM users WHERE id=? AND status='active'");
        $query->execute([$userId]);
        return (int)$query->fetchColumn() === 1;
    }

    public static function notifyAdmins(string $subject, string $text, string $template): void {
        if (!Mailer::isConfigured()) {
            return;
        }
        $admins = Database::connection()->query(
            "SELECT email FROM users WHERE is_admin=1 AND status='active' ORDER BY id"
        )->fetchAll(PDO::FETCH_COLUMN);
        foreach ($admins as $email) {
            try {
                Mailer::send(
                    (string)$email,
                    $subject,
                    $text,
                    '<p>' . Security::e($text) . '</p><p><a href="'
                        . Security::e(rtrim((string)App::config('url'), '/') . '/admin/community')
                        . '">Open the Inklet community inbox</a></p>',
                    $template
                );
            } catch (RuntimeException $error) {
                error_log('Inklet community email notification failed (' . get_class($error) . ').');
            }
        }
    }

    public static function notifyUser(int $userId, string $subject, string $text, string $template): void {
        if (!Mailer::isConfigured()) {
            return;
        }
        $query = Database::connection()->prepare("SELECT email FROM users WHERE id=? AND status='active'");
        $query->execute([$userId]);
        $email = $query->fetchColumn();
        if (!is_string($email)) {
            return;
        }
        try {
            Mailer::send(
                $email,
                $subject,
                $text,
                '<p>' . Security::e($text) . '</p><p><a href="'
                    . Security::e(rtrim((string)App::config('url'), '/') . '/messages')
                    . '">Open your Inklet messages</a></p>',
                $template
            );
        } catch (RuntimeException $error) {
            error_log('Inklet community email notification failed (' . get_class($error) . ').');
        }
    }

    public static function consumeReportRateLimit(PDO $pdo): bool {
        $addressHash = self::reportAddressHash('community-post-report');
        $window = intdiv(time(), 3600) * 3600;
        $sql = $pdo->getAttribute(PDO::ATTR_DRIVER_NAME) === 'sqlite'
            ? 'INSERT INTO community_rate_limits(scope,address_hash,window_start,request_count) VALUES(?,?,?,1)
               ON CONFLICT(scope,address_hash,window_start) DO UPDATE SET request_count=request_count+1'
            : 'INSERT INTO community_rate_limits(scope,address_hash,window_start,request_count) VALUES(?,?,?,1)
               ON DUPLICATE KEY UPDATE request_count=request_count+1';
        $pdo->prepare($sql)->execute(['report', $addressHash, $window]);
        $query = $pdo->prepare(
            'SELECT request_count FROM community_rate_limits WHERE scope=? AND address_hash=? AND window_start=?'
        );
        $query->execute(['report', $addressHash, $window]);
        $count = (int)$query->fetchColumn();
        $pdo->prepare('DELETE FROM community_rate_limits WHERE scope=? AND window_start<?')
            ->execute(['report', $window - 3600]);
        return $count <= 5;
    }

    public static function consumePostReportRateLimit(PDO $pdo, int $postId): bool {
        if ($postId < 1) {
            throw new \InvalidArgumentException('A valid post ID is required for report rate limiting.');
        }
        $addressHash = self::reportAddressHash('community-post-report-post:' . $postId);
        $now = time();
        $pdo->prepare('DELETE FROM post_report_rate_limits WHERE reported_at<?')
            ->execute([$now - 2592000]);
        $sql = $pdo->getAttribute(PDO::ATTR_DRIVER_NAME) === 'sqlite'
            ? 'INSERT OR IGNORE INTO post_report_rate_limits(post_id,address_hash,reported_at) VALUES(?,?,?)'
            : 'INSERT IGNORE INTO post_report_rate_limits(post_id,address_hash,reported_at) VALUES(?,?,?)';
        $insert = $pdo->prepare($sql);
        $insert->execute([$postId, $addressHash, $now]);
        if ($insert->rowCount() === 1) {
            return true;
        }
        $update = $pdo->prepare(
            'UPDATE post_report_rate_limits SET reported_at=?
             WHERE post_id=? AND address_hash=? AND reported_at<=?'
        );
        $update->execute([$now, $postId, $addressHash, $now - 86400]);
        return $update->rowCount() === 1;
    }

    private static function reportAddressHash(string $scope): string {
        $address = (string)($_SERVER['REMOTE_ADDR'] ?? '');
        $key = App::config('key');
        if (!is_string($key) || strlen($key) < 32) {
            throw new RuntimeException('A valid application key is required for community rate limiting.');
        }
        return hash_hmac('sha256', $scope . ':' . $address, $key);
    }
}
