<?php
declare(strict_types=1);
namespace Inklet\Core;

use DOMDocument;
use DOMElement;
use DOMNode;
use RuntimeException;

final class Markdown {
    private const ALLOWED_TAGS = [
        'a', 'blockquote', 'br', 'code', 'del', 'em', 'h1', 'h2', 'h3', 'h4', 'h5', 'h6',
        'hr', 'img', 'li', 'ol', 'p', 'pre', 's', 'strong', 'sub', 'sup', 'table', 'tbody',
        'td', 'th', 'thead', 'tr', 'ul', 'ins',
    ];

    public static function render(string $source): string {
        if (class_exists(\Parsedown::class)) {
            $p = new \Parsedown();
            $p->setSafeMode(false);
            $p->setMarkupEscaped(false);
            $html = $p->text($source);
        } else {
            $escaped = htmlspecialchars($source, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
            $html = '<p>' . nl2br($escaped) . '</p>';
        }
        return self::sanitize($html);
    }

    private static function sanitize(string $html): string {
        if (!class_exists(DOMDocument::class)) {
            throw new RuntimeException('Die sichere Markdown-Ausgabe benötigt die PHP-DOM-Erweiterung.');
        }
        $document = new DOMDocument('1.0', 'UTF-8');
        $previous = libxml_use_internal_errors(true);
        try {
            $loaded = $document->loadHTML(
                '<!doctype html><html><head><meta charset="UTF-8"></head><body><div id="inklet-markdown-root">'
                    . $html . '</div></body></html>',
                LIBXML_HTML_NODEFDTD | LIBXML_NONET
            );
            if (!$loaded) {
                throw new RuntimeException('Markdown konnte nicht sicher verarbeitet werden.');
            }
            $root = $document->getElementById('inklet-markdown-root');
            if (!$root instanceof DOMElement) {
                throw new RuntimeException('Markdown-Ausgabe konnte nicht sicher verarbeitet werden.');
            }
            self::sanitizeChildren($root);
            $output = '';
            foreach ($root->childNodes as $child) {
                $serialized = $document->saveHTML($child);
                if ($serialized !== false) {
                    $output .= $serialized;
                }
            }
            return $output;
        } finally {
            libxml_clear_errors();
            libxml_use_internal_errors($previous);
        }
    }

    private static function sanitizeChildren(DOMNode $parent): void {
        foreach (iterator_to_array($parent->childNodes) as $child) {
            if (!$child instanceof DOMElement) {
                if ($child->nodeType !== XML_TEXT_NODE) {
                    $parent->removeChild($child);
                }
                continue;
            }
            $tag = strtolower($child->tagName);
            if (!in_array($tag, self::ALLOWED_TAGS, true)) {
                if (in_array($tag, ['script', 'style', 'iframe', 'object', 'embed', 'svg', 'math', 'template'], true)) {
                    $parent->removeChild($child);
                    continue;
                }
                self::sanitizeChildren($child);
                while ($child->firstChild !== null) {
                    $parent->insertBefore($child->firstChild, $child);
                }
                $parent->removeChild($child);
                continue;
            }
            self::sanitizeAttributes($child, $tag);
            self::sanitizeChildren($child);
        }
    }

    private static function sanitizeAttributes(DOMElement $element, string $tag): void {
        $allowed = match ($tag) {
            'a' => ['href', 'title'],
            'img' => ['src', 'alt', 'title'],
            default => [],
        };
        foreach (iterator_to_array($element->attributes) as $attribute) {
            $name = strtolower($attribute->name);
            if (!in_array($name, $allowed, true)) {
                $element->removeAttributeNode($attribute);
            }
        }
        if ($tag === 'a' && $element->hasAttribute('href')
            && !self::isSafeLink($element->getAttribute('href'))) {
            $element->removeAttribute('href');
        }
        if ($tag === 'img' && (!$element->hasAttribute('src')
            || !self::isSafeImageSource($element->getAttribute('src')))) {
            $element->parentNode?->removeChild($element);
            return;
        }
    }

    private static function isSafeLink(string $url): bool {
        $url = trim($url);
        if ($url === '' || preg_match('/[\x00-\x20\x7f\\\\]/', $url) === 1 || str_starts_with($url, '//')) {
            return false;
        }
        $scheme = parse_url($url, PHP_URL_SCHEME);
        if ($scheme === null) {
            return true;
        }
        if (!is_string($scheme) || !in_array(strtolower($scheme), ['http', 'https', 'mailto'], true)) {
            return false;
        }
        if (strtolower($scheme) === 'mailto') {
            return filter_var(substr($url, 7), FILTER_VALIDATE_EMAIL) !== false;
        }
        $parts = parse_url($url);
        return is_array($parts) && isset($parts['host']) && !isset($parts['user']) && !isset($parts['pass']);
    }

    private static function isSafeImageSource(string $url): bool {
        $url = trim($url);
        if (preg_match('~^/media/[a-f0-9]{64}\.(?:jpg|png|webp|gif)$~', $url) === 1) {
            return true;
        }
        if (preg_match('/[\x00-\x20\x7f\\\\]/', $url) === 1) {
            return false;
        }
        $parts = parse_url($url);
        return is_array($parts)
            && strtolower((string)($parts['scheme'] ?? '')) === 'https'
            && isset($parts['host'])
            && !isset($parts['user'])
            && !isset($parts['pass']);
    }
}