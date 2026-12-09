<?php
declare(strict_types=1);
namespace Inklet\Core;

use DOMDocument;
use DOMElement;
use DOMNode;
use RuntimeException;

final class Markdown {
    private const ALLOWED_TAGS = [
        'a', 'audio', 'blockquote', 'br', 'code', 'del', 'em', 'h1', 'h2', 'h3', 'h4', 'h5', 'h6',
        'hr', 'img', 'li', 'ol', 'p', 'pre', 's', 'strong', 'sub', 'sup', 'table', 'tbody',
        'td', 'th', 'thead', 'tr', 'ul', 'ins',
    ];

    public static function splitMore(string $source): array {
        $lines = preg_split('/(?<=\n)/', $source);
        $fence = null;
        $paragraph = '';
        $paragraphOffset = 0;
        $offset = 0;
        $findMarker = static function (string $text): ?int {
            preg_match_all('/`+|<!--more-->/', $text, $matches, PREG_OFFSET_CAPTURE);
            $tokens = $matches[0];
            $next = [];
            $nextByLength = [];
            for ($i = count($tokens) - 1; $i >= 0; $i--) {
                if ($tokens[$i][0][0] !== '`') continue;
                $length = strlen($tokens[$i][0]);
                $next[$i] = $nextByLength[$length] ?? null;
                $nextByLength[$length] = $i;
            }
            for ($index = 0; $index < count($tokens); $index++) {
                [$token, $position] = $tokens[$index];
                $slashes = 0;
                for ($i = $position - 1; $i >= 0 && $text[$i] === '\\'; $i--) $slashes++;
                if ($slashes % 2 !== 0) continue;
                if ($token === '<!--more-->') return $position;
                if ($next[$index] !== null) $index = $next[$index];
            }
            return null;
        };
        $flush = static function () use (&$paragraph, &$paragraphOffset, $findMarker): ?int {
            $position = $findMarker($paragraph);
            $paragraph = '';
            return $position === null ? null : $paragraphOffset + $position;
        };
        $inParagraph = false;
        $listIndent = null;
        foreach ($lines as $line) {
            $text = rtrim($line, "\r\n");
            $wasFenced = $fence !== null;
            $indent = strspn($text, ' ');
            if ($fence === null && preg_match('/^( *)(?:[-+*]|\d+[.)])[ \t]+/', $text, $listMatch)
                && (strlen($listMatch[1]) <= 3 || $listIndent !== null)) {
                $listIndent = strlen($listMatch[0]);
            } elseif ($fence === null && trim($text) !== ''
                && ($listIndent === null || $indent < $listIndent) && !preg_match('/^(?: {4}|\t)/', $text)) {
                $listIndent = null;
            }
            $fenceText = $listIndent !== null && $indent >= $listIndent ? substr($text, $listIndent) : $text;
            $isFence = $fence === null && preg_match('/^ {0,3}(`{3,}|~{3,})/', $fenceText, $match);
            $listContinuation = $listIndent !== null && $indent >= $listIndent && $indent < $listIndent + 4;
            $isCode = preg_match('/^(?: {4}|\t)/', $text) && !$inParagraph && !$listContinuation;
            if ($fence !== null || $isFence || $isCode || trim($text) === '') {
                $position = $flush();
                if ($position !== null) {
                    return [substr($source, 0, $position), substr($source, $position + 11), true];
                }
            }
            if ($isFence) {
                $fence = $match[1];
            } elseif ($fence !== null && preg_match('/^ {0,3}' . preg_quote($fence[0], '/') . '{' . strlen($fence) . ',}[ \t]*$/', $fenceText)) {
                $fence = null;
            } elseif ($fence === null && !$isCode && trim($text) !== '') {
                if ($paragraph === '') $paragraphOffset = $offset;
                $paragraph .= $line;
            }
            $inParagraph = !$wasFenced && !$isFence && !$isCode && trim($text) !== '';
            $offset += strlen($line);
        }
        $position = $flush();
        if ($position !== null) {
            return [substr($source, 0, $position), substr($source, $position + 11), true];
        }
        return [$source, '', false];
    }

    private static function firstHeading(string $source): ?array {
        $offset = 0;
        $fence = null;
        foreach (preg_split('/(?<=\n)/', $source) as $line) {
            $text = rtrim($line, "\r\n");
            if ($fence === null && preg_match('/^ {0,3}(`{3,}|~{3,})/', $text, $match)) {
                $fence = $match[1];
            } elseif ($fence !== null && preg_match('/^ {0,3}' . preg_quote($fence[0], '/') . '{' . strlen($fence) . ',}[ \t]*$/', $text)) {
                $fence = null;
            } elseif ($fence === null && preg_match('/^ {0,3}#{1,4}[ \t]+([^\r\n]+)$/u', $text, $match)) {
                return [$match[1], $offset, strlen($line)];
            }
            $offset += strlen($line);
        }
        return null;
    }

    public static function title(string $source): string {
        $match = self::firstHeading($source);
        if ($match === null) return '';
        $heading = preg_replace('/[ \t]+#+[ \t]*$/', '', $match[0]);
        return mb_substr(trim(html_entity_decode(strip_tags(self::render($heading)), ENT_QUOTES | ENT_HTML5, 'UTF-8')), 0, 190);
    }

    public static function postBody(array $post): string {
        $body = (string)$post['body_markdown'];
        $heading = self::firstHeading($body);
        if ($heading !== null && self::title($body) !== '' && self::title($body) === (string)$post['title']) {
            return substr_replace($body, '', $heading[1], $heading[2]);
        }
        return $body;
    }

    public static function overview(array $post): array {
        [$before, , $hasMore] = self::splitMore((string)$post['body_markdown']);
        if ($hasMore) {
            return [self::render(self::postBody(array_merge($post, ['body_markdown' => $before]))), true];
        }
        if (!empty($post['excerpt'])) {
            return ['<p>' . Security::e((string)$post['excerpt']) . '</p>', true];
        }
        return [self::render(self::postBody($post)), false];
    }

    public static function render(string $source, bool $breaksEnabled = false): string {
        [$before, $after, $hasMore] = self::splitMore($source);
        if ($hasMore) $source = $before . $after;
        if (class_exists(\Parsedown::class)) {
            $p = new class extends \Parsedown {
                public function __construct() {
                    $this->InlineTypes['+'] = ['Underline'];
                    $this->inlineMarkerList .= '+';
                }

                protected function inlineUnderline($Excerpt) {
                    if (preg_match('/^\+\+(?=\S)(.+?)(?<=\S)\+\+/s', $Excerpt['text'], $matches) !== 1) {
                        return;
                    }
                    return [
                        'extent' => strlen($matches[0]),
                        'element' => [
                            'name' => 'ins',
                            'handler' => [
                                'function' => 'lineElements',
                                'argument' => $matches[1],
                                'destination' => 'elements',
                            ],
                        ],
                    ];
                }

                protected function inlineImage($Excerpt) {
                    if (preg_match(
                        '~^!\[([^\]\r\n]*)\]\((/media/[a-f0-9]{64}\.(?:jpg|png|webp|gif)|/image/(?:[A-Za-z0-9_-]+/)*[A-Za-z0-9_-][A-Za-z0-9._-]*\.(?:jpe?g|png|webp|gif)|https://[^\s)]+)\s+=((?:[1-9][0-9]{0,3}%?(?:x[1-9][0-9]{0,3})?)|x[1-9][0-9]{0,3})\)~i',
                        $Excerpt['text'],
                        $match
                    ) === 1) {
                        $width = null;
                        $height = null;
                        $size = $match[3];
                        if ($size[0] === 'x') {
                            $height = substr($size, 1);
                        } elseif (str_contains($size, 'x')) {
                            [$width, $height] = explode('x', $size, 2);
                        } else {
                            $width = $size;
                        }
                        if (($width === null || self::isDimensionAllowed($width, true))
                            && ($height === null || self::isDimensionAllowed($height, false))) {
                            $attributes = ['src' => $match[2], 'alt' => $match[1]];
                            if ($width !== null) $attributes['width'] = $width;
                            if ($height !== null) $attributes['height'] = $height;
                            return [
                                'extent' => strlen($match[0]),
                                'element' => [
                                    'name' => 'img',
                                    'attributes' => $attributes,
                                    'autobreak' => true,
                                ],
                            ];
                        }
                    }
                    return parent::inlineImage($Excerpt);
                }

                private static function isDimensionAllowed(string $value, bool $allowPercent): bool {
                    if ($allowPercent && preg_match('/^(?:[1-9][0-9]?|100)%$/', $value) === 1) {
                        return true;
                    }
                    return preg_match('/^[1-9][0-9]{0,3}$/', $value) === 1 && (int)$value <= 5000;
                }
            };
            $p->setSafeMode(false);
            $p->setMarkupEscaped(false);
            $p->setBreaksEnabled($breaksEnabled);
            $html = $p->text($source);
        } else {
            $escaped = htmlspecialchars($source, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
            $html = '<p>' . nl2br($escaped) . '</p>';
        }
        return self::sanitize($html);
    }

    public static function readingTime(string $source): string {
        $text = html_entity_decode(strip_tags(self::render($source)), ENT_QUOTES | ENT_HTML5, 'UTF-8');
        preg_match_all('/[\p{L}\p{N}]+(?:[\'’][\p{L}\p{N}]+)*/u', $text, $matches);
        $minutes = max(1, (int)ceil(count($matches[0]) / 200));
        return '≈ ' . $minutes . ($minutes === 1 ? ' Minute' : ' Minuten');
    }

    public static function renderInlineFormatting(string $source): string {
        $source = str_replace(["\r\n", "\r", "\n"], ' ', $source);
        if (class_exists(\Parsedown::class)) {
            $parsedown = new \Parsedown();
            $parsedown->setSafeMode(false);
            $parsedown->setMarkupEscaped(true);
            $html = $parsedown->line($source);
        } else {
            $html = htmlspecialchars($source, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
        }
        $html = preg_replace('/\+\+(.+?)\+\+/s', '<ins>$1</ins>', $html);
        if (!is_string($html)) {
            throw new RuntimeException('Blog description formatting could not be processed.');
        }
        return self::sanitize($html, ['del', 'em', 'ins', 's', 'strong']);
    }

    private static function sanitize(string $html, ?array $allowedTags = null): string {
        $allowedTags ??= self::ALLOWED_TAGS;
        if (!class_exists(DOMDocument::class)) {
            throw new RuntimeException('Secure Markdown output requires the PHP DOM extension.');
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
                throw new RuntimeException('Markdown could not be processed securely.');
            }
            $root = $document->getElementById('inklet-markdown-root');
            if (!$root instanceof DOMElement) {
                throw new RuntimeException('Markdown could not be processed securely.');
            }
            self::sanitizeChildren($root, $allowedTags);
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

    private static function sanitizeChildren(DOMNode $parent, array $allowedTags): void {
        foreach (iterator_to_array($parent->childNodes) as $child) {
            if (!$child instanceof DOMElement) {
                if ($child->nodeType !== XML_TEXT_NODE) {
                    $parent->removeChild($child);
                }
                continue;
            }
            $tag = strtolower($child->tagName);
            if (!in_array($tag, $allowedTags, true)) {
                if (in_array($tag, ['script', 'style', 'iframe', 'object', 'embed', 'svg', 'math', 'template'], true)) {
                    $parent->removeChild($child);
                    continue;
                }
                self::sanitizeChildren($child, $allowedTags);
                while ($child->firstChild !== null) {
                    $parent->insertBefore($child->firstChild, $child);
                }
                $parent->removeChild($child);
                continue;
            }
            self::sanitizeAttributes($child, $tag);
            self::sanitizeChildren($child, $allowedTags);
        }
    }

    private static function sanitizeAttributes(DOMElement $element, string $tag): void {
        $allowed = match ($tag) {
            'a' => ['href', 'title'],
            'audio' => ['controls', 'src'],
            'img' => ['src', 'alt', 'title', 'width', 'height'],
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
        if ($tag === 'img') {
            foreach (['width' => true, 'height' => false] as $attribute => $allowPercent) {
                if ($element->hasAttribute($attribute)
                    && !self::isValidImageDimension($element->getAttribute($attribute), $allowPercent)) {
                    $element->removeAttribute($attribute);
                }
            }
        }
        if ($tag === 'audio' && (!$element->hasAttribute('src')
            || !self::isSafeAudioSource($element->getAttribute('src')))) {
            $element->parentNode?->removeChild($element);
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
        if (preg_match('~^/image/(?:[A-Za-z0-9_-]+/)*[A-Za-z0-9_-][A-Za-z0-9._-]*\.(?:jpe?g|png|webp|gif)$~i', $url) === 1) {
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

    private static function isValidImageDimension(string $value, bool $allowPercent): bool {
        if ($allowPercent && preg_match('/^(?:[1-9][0-9]?|100)%$/', $value) === 1) {
            return true;
        }
        if (preg_match('/^[1-9][0-9]{0,3}$/', $value) !== 1) {
            return false;
        }
        return (int)$value <= 5000;
    }

    private static function isSafeAudioSource(string $url): bool {
        return preg_match('~^/media/[a-f0-9]{64}\.ogg$~', trim($url)) === 1;
    }
}