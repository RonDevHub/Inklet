<?php
declare(strict_types=1);
namespace Inklet\Services;

final class BlogCustomCss {
    public static function isWellFormed(string $css): bool {
        $depth = 0;
        $quote = null;
        $escaped = false;
        $comment = false;
        $length = strlen($css);

        for ($index = 0; $index < $length; $index++) {
            $character = $css[$index];
            $next = $css[$index + 1] ?? '';

            if ($comment) {
                if ($character === '*' && $next === '/') {
                    $comment = false;
                    $index++;
                }
                continue;
            }
            if ($quote !== null) {
                if ($escaped) {
                    $escaped = false;
                } elseif ($character === '\\') {
                    $escaped = true;
                } elseif ($character === $quote) {
                    $quote = null;
                }
                continue;
            }
            if ($character === '/' && $next === '*') {
                $comment = true;
                $index++;
            } elseif ($character === '"' || $character === "'") {
                $quote = $character;
            } elseif ($character === '{') {
                $depth++;
            } elseif ($character === '}') {
                if ($depth === 0) {
                    return false;
                }
                $depth--;
            }
        }

        return !$comment && $quote === null && $depth === 0;
    }

    public static function scope(string $css): string {
        if (!self::isWellFormed($css)) {
            throw new \InvalidArgumentException('Custom CSS contains an unclosed string, comment, or rule.');
        }

        return "@scope (body) {\n" . str_replace('<', '\\3C ', $css) . "\n}";
    }
}
