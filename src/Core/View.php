<?php
declare(strict_types=1);
namespace Inklet\Core;
final class View {
    public static function render(string $name, array $data = []): void {
        extract($data, EXTR_SKIP);
        require App::$basePath . '/templates/layout.php';
    }
}