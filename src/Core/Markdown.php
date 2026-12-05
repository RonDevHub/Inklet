<?php
declare(strict_types=1);
namespace Inklet\Core;
final class Markdown {
    public static function render(string $source): string {
        if (class_exists(\Parsedown::class)) {
            $p = new \Parsedown();
            $p->setSafeMode(true);
            $p->setMarkupEscaped(true);
            return $p->text($source);
        }
        $escaped = htmlspecialchars($source, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
        return '<p>' . nl2br($escaped) . '</p>';
    }
}