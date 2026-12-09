<?php
declare(strict_types=1);
namespace Inklet\Core;
final class Env {
    public static function load(string $file): void {
        if (!is_file($file)) return;
        foreach (file($file, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES) ?: [] as $line) {
            $line = trim($line);
            if ($line === '' || str_starts_with($line, '#') || !str_contains($line, '=')) continue;
            [$key, $value] = explode('=', $line, 2);
            $value = trim(trim($value), "\"'");
            $_ENV[trim($key)] = $value;
        }
    }

    public static function cookieName(string $purpose): string {
        $prefix = env('INKLET_COOKIE_PREFIX', 'inklet') ?? 'inklet';
        if (preg_match('/^[A-Za-z][A-Za-z0-9_-]{0,47}$/D', $prefix) !== 1) {
            throw new \InvalidArgumentException('INKLET_COOKIE_PREFIX must start with a letter and contain only letters, numbers, underscores, or hyphens (maximum 48 characters).');
        }
        if (preg_match('/^[a-z][a-z0-9_]{0,31}$/D', $purpose) !== 1) {
            throw new \InvalidArgumentException('Invalid cookie purpose.');
        }
        return $prefix . '_' . $purpose;
    }

    public static function secureCookies(): bool {
        $configured = strtolower(trim(env('SESSION_SECURE_COOKIE', 'auto') ?? 'auto'));
        $secure = filter_var($configured, FILTER_VALIDATE_BOOL, FILTER_NULL_ON_FAILURE);
        if ($secure !== null) {
            return $secure;
        }
        if ($configured !== 'auto') {
            throw new \InvalidArgumentException('SESSION_SECURE_COOKIE must be true, false, or auto.');
        }
        if (!empty($_SERVER['HTTPS']) && strtolower((string)$_SERVER['HTTPS']) !== 'off') {
            return true;
        }

        $appUrl = env('APP_URL', 'http://localhost') ?? 'http://localhost';
        $url = parse_url($appUrl);
        if (!is_array($url)) {
            return true;
        }
        if (strtolower((string)($url['scheme'] ?? '')) === 'https') {
            return true;
        }
        $host = strtolower(trim((string)($url['host'] ?? ''), '[]'));
        return !in_array($host, ['localhost', '127.0.0.1', '::1'], true)
            && !str_ends_with($host, '.localhost');
    }
}
function env(string $key, ?string $default = null): ?string {
    if (isset($_ENV[$key])) return (string)$_ENV[$key];
    if (isset($_SERVER[$key])) return (string)$_SERVER[$key];
    $value = getenv($key);
    return $value === false ? $default : $value;
}