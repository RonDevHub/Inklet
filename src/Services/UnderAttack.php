<?php
declare(strict_types=1);
namespace Inklet\Services;

use Inklet\Core\App;
use Inklet\Core\Database;
use RuntimeException;

final class UnderAttack {
    public const COOKIE_NAME = 'inklet_under_attack';
    public const COOKIE_HOURS = [1, 6, 12, 24, 48, 72, 168];

    public static function cookieName(): string {
        return \Inklet\Core\Env::cookieName('under_attack');
    }

    public static function configuration(): array {
        $query = Database::connection()->query(
            'SELECT enabled,cookie_hours FROM under_attack_configuration WHERE id=1'
        );
        return $query->fetch() ?: ['enabled' => 0, 'cookie_hours' => 24];
    }

    public static function isActive(): bool {
        return (int)self::configuration()['enabled'] === 1 && Captcha::isConfigured();
    }

    public static function isVerified(): bool {
        $value = $_COOKIE[self::cookieName()] ?? '';
        if (!is_string($value) || preg_match('/^(\d+)\.([a-f0-9]{64})$/D', $value, $parts) !== 1) {
            return false;
        }
        $expiresAt = (int)$parts[1];
        if ($expiresAt <= time()) {
            return false;
        }
        $expected = hash_hmac('sha256', 'inklet-under-attack:' . $expiresAt, (string)App::config('key'));
        return hash_equals($expected, $parts[2]);
    }

    public static function isExemptPath(string $path): bool {
        return in_array($path, ['/feed.xml', '/atom.xml', '/manifest.webmanifest', '/under-attack', '/under-attack/verify', '/setup'], true)
            || preg_match('~^/blog/[a-z0-9-]+/feed\.xml$~', $path) === 1
            || preg_match('~^/cron/[a-f0-9]{64}$~', $path) === 1
            || preg_match('~\.(?:css|js|mjs|map|svg|ico|png|jpe?g|webp|gif|woff2?|ttf|eot|txt|xml)$~i', $path) === 1;
    }

    public static function rememberReturnTo(string $requestUri): void {
        $_SESSION['_under_attack_return_to'] = self::safeLocalTarget($requestUri);
    }

    public static function returnTo(): string {
        $target = $_SESSION['_under_attack_return_to'] ?? '/';
        unset($_SESSION['_under_attack_return_to']);
        return is_string($target) ? self::safeLocalTarget($target) : '/';
    }

    public static function issueCookie(): void {
        $configuration = self::configuration();
        $hours = (int)$configuration['cookie_hours'];
        if (!in_array($hours, self::COOKIE_HOURS, true)) {
            $hours = 24;
        }
        $expiresAt = time() + ($hours * 3600);
        $signature = hash_hmac('sha256', 'inklet-under-attack:' . $expiresAt, (string)App::config('key'));
        $secure = \Inklet\Core\Env::secureCookies();
        if (!setcookie(self::cookieName(), $expiresAt . '.' . $signature, [
            'expires' => $expiresAt,
            'path' => '/',
            'secure' => $secure,
            'httponly' => true,
            'samesite' => 'Lax',
        ])) {
            throw new RuntimeException('Unable to set the Under Attack verification cookie.');
        }
    }

    private static function safeLocalTarget(string $target): string {
        if (strlen($target) > 4096 || str_contains($target, '\\') || preg_match('/[\r\n]/', $target) === 1) {
            return '/';
        }
        $parts = parse_url($target);
        $path = is_array($parts) ? ($parts['path'] ?? '') : '';
        if (!is_string($path) || $path === '' || $path[0] !== '/' || str_starts_with($path, '//')
            || isset($parts['host']) || isset($parts['scheme'])) {
            return '/';
        }
        return $target;
    }
}
