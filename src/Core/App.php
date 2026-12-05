<?php
declare(strict_types=1);
namespace Inklet\Core;
use Inklet\Http\Router;
final class App {
    public static string $basePath;
    public static function boot(string $path): void { self::$basePath = $path; }
    public static function config(string $key): mixed {
        $v = $GLOBALS['config'];
        foreach (explode('.', $key) as $part) $v = $v[$part] ?? null;
        return $v;
    }
}