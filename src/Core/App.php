<?php
declare(strict_types=1);
namespace Inklet\Core;
use Inklet\Http\Router;
final class App {
    public static string $basePath;
    public static function boot(string $path): void { self::$basePath = $path; }
    public static function config(string $key): mixed {
        if ($key === 'url') {
            $configured = setting('public_url', '');
            if ($configured !== '') return $configured;
        }
        $v = $GLOBALS['config'];
        foreach (explode('.', $key) as $part) $v = $v[$part] ?? null;
        return $v;
    }
    public static function validPublicUrl(string $url): bool {
        if (strlen($url) > 500 || filter_var($url, FILTER_VALIDATE_URL) === false
            || preg_match('/[\x00-\x20\x7f\\\\]/', $url) === 1) return false;
        $parts = parse_url($url);
        if (!is_array($parts) || !isset($parts['scheme'], $parts['host'])
            || isset($parts['user']) || isset($parts['pass']) || isset($parts['query']) || isset($parts['fragment'])
            || (isset($parts['path']) && !in_array($parts['path'], ['', '/'], true))) return false;
        $scheme = strtolower($parts['scheme']);
        return $scheme === 'https' || ($scheme === 'http'
            && in_array(strtolower($parts['host']), ['localhost', '127.0.0.1', '[::1]'], true));
    }
}