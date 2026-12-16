<?php
declare(strict_types=1);
namespace Inklet\Http;
use Inklet\Controllers\InstallController;
use Inklet\Services\RememberMe;
use Inklet\Services\UnderAttack;
use Inklet\Services\ErrorPages;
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
        RememberMe::restore();
        $underAttackActive = UnderAttack::isActive();
        if ($underAttackActive && !UnderAttack::isExemptPath($path)) {
            header('Cache-Control: private, no-store');
            if (!UnderAttack::isVerified()) {
                UnderAttack::rememberReturnTo((string)($_SERVER['REQUEST_URI'] ?? $path));
                header('Location: /under-attack', true, 303);
                return;
            }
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
        ErrorPages::render('page-not-found');
    }
}