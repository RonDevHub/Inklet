<?php
declare(strict_types=1);
namespace Inklet\Http;
use Inklet\Controllers\InstallController;
final class Router {
    public function dispatch(): void {
        $method = $_SERVER['REQUEST_METHOD'] ?? 'GET';
        $path = parse_url($_SERVER['REQUEST_URI'] ?? '/', PHP_URL_PATH) ?: '/';
        $path = rtrim($path, '/') ?: '/';
        $installer = new InstallController();
        if ($installer->setupRequired() || $path === '/setup') {
            $installer->setup();
            return;
        }
        $routes = require dirname(__DIR__, 2) . '/routes.php';
        foreach ($routes as [$verb, $pattern, $handler]) {
            if ($verb !== $method) continue;
            if (preg_match($pattern, $path, $m)) {
                array_shift($m);
                [$class, $action] = $handler;
                (new $class())->$action(...$m);
                return;
            }
        }
        http_response_code(404); echo '404 – Nicht gefunden';
    }
}