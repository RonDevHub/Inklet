<?php
declare(strict_types=1);
namespace Inklet\Services;

use Inklet\Core\Database;
use Inklet\Core\Env;
use RuntimeException;

final class RememberMe {
    public const COOKIE_NAME = 'inklet_remember';
    private const LIFETIME = 30 * 86400;

    public static function issue(int $userId): void {
        $pdo = Database::connection();
        $now = time();
        $selector = bin2hex(random_bytes(16));
        $validator = bin2hex(random_bytes(32));
        $expiresAt = $now + self::LIFETIME;
        $pdo->prepare('DELETE FROM remember_tokens WHERE expires_at < ?')->execute([$now]);
        $existingCookie = $_COOKIE[self::COOKIE_NAME] ?? null;
        if (is_string($existingCookie)
            && preg_match('/^([a-f0-9]{32})\.[a-f0-9]{64}$/', $existingCookie, $matches) === 1) {
            $pdo->prepare('DELETE FROM remember_tokens WHERE selector=?')->execute([$matches[1]]);
        }
        $pdo->prepare(
            'INSERT INTO remember_tokens(user_id,selector,token_hash,expires_at,created_at) VALUES(?,?,?,?,?)'
        )->execute([$userId, $selector, hash('sha256', $validator), $expiresAt, $now]);
        if (!setcookie(self::COOKIE_NAME, $selector . '.' . $validator, self::cookieOptions($expiresAt))) {
            $pdo->prepare('DELETE FROM remember_tokens WHERE selector=?')->execute([$selector]);
            throw new RuntimeException('Unable to set the remember-me cookie.');
        }
    }

    public static function restore(): void {
        if (!empty($_SESSION['user_id']) || !empty($_SESSION['_2fa_user_id'])
            || !array_key_exists(self::COOKIE_NAME, $_COOKIE)) {
            return;
        }
        $cookie = $_COOKIE[self::COOKIE_NAME];
        if (!is_string($cookie) || preg_match('/^([a-f0-9]{32})\.([a-f0-9]{64})$/', $cookie, $matches) !== 1) {
            self::clearCookie();
            return;
        }

        $pdo = Database::connection();
        $query = $pdo->prepare(
            'SELECT t.user_id,t.token_hash,t.expires_at,u.status
             FROM remember_tokens t JOIN users u ON u.id=t.user_id WHERE t.selector=?'
        );
        $query->execute([$matches[1]]);
        $token = $query->fetch();
        if (!$token || (int)$token['expires_at'] <= time() || $token['status'] !== 'active'
            || !hash_equals((string)$token['token_hash'], hash('sha256', $matches[2]))) {
            $pdo->prepare('DELETE FROM remember_tokens WHERE selector=?')->execute([$matches[1]]);
            self::clearCookie();
            return;
        }

        if (session_status() === PHP_SESSION_ACTIVE) {
            session_regenerate_id(true);
            unset($_SESSION['_csrf']);
        }
        $_SESSION['user_id'] = (int)$token['user_id'];
    }

    public static function revokeCurrent(): void {
        $cookie = $_COOKIE[self::COOKIE_NAME] ?? null;
        if (is_string($cookie) && preg_match('/^([a-f0-9]{32})\.[a-f0-9]{64}$/', $cookie, $matches) === 1) {
            Database::connection()->prepare('DELETE FROM remember_tokens WHERE selector=?')->execute([$matches[1]]);
        }
        self::clearCookie();
    }

    public static function clearCookie(): void {
        if (!setcookie(self::COOKIE_NAME, '', self::cookieOptions(time() - 3600))) {
            throw new RuntimeException('Unable to clear the remember-me cookie.');
        }
        unset($_COOKIE[self::COOKIE_NAME]);
    }

    private static function cookieOptions(int $expires): array {
        return [
            'expires' => $expires,
            'path' => '/',
            'secure' => Env::secureCookies(),
            'httponly' => true,
            'samesite' => 'Lax',
        ];
    }
}
