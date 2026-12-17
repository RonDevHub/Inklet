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
        'hr', 'img', 'li', 'ol', 'p', 'pre', 's', 'section', 'span', 'strong', 'sub', 'sup', 'table', 'tbody',
        'td', 'th', 'thead', 'tr', 'ul', 'ins', 'input',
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
            } elseif ($fence === null && preg_match('/^ {0,3}(#{1,4})[ \t]+([^\r\n]+)$/u', $text, $match)) {
                return [$match[2], $offset, strlen($line), strlen($match[1])];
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

    public static function titleHeadingLevel(array $post): int {
        $body = (string)($post['body_markdown'] ?? '');
        $heading = self::firstHeading($body);
        if ($heading === null || self::title($body) !== (string)($post['title'] ?? '')) {
            return 1;
        }
        return $heading[3];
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
        $source = (string)$post['body_markdown'];
        [$before, , $hasMore] = self::splitMore($source);
        if ($hasMore) {
            [, $definitions] = self::extractFootnotes($source);
            foreach ($definitions as $label => $definition) {
                $before .= "\n\n[^" . $label . ']: ' . str_replace("\n", "\n    ", $definition);
            }
            [, $sources] = self::extractSources($source);
            foreach ($sources as $label => $sourceText) {
                $before .= "\n\n[@" . $label . ']: ' . str_replace("\n", "\n    ", $sourceText);
            }
            return [self::render(self::postBody(array_merge($post, ['body_markdown' => $before]))), true];
        }
        if (!empty($post['excerpt'])) {
            return ['<p>' . Security::e((string)$post['excerpt']) . '</p>', true];
        }
        return [self::render(self::postBody($post)), false];
    }

    public static function renderSignature(string $source): string {
        return self::render($source, true, false, ['div'], true);
    }

    public static function render(
        string $source,
        bool $breaksEnabled = false,
        bool $marginNotesEnabled = false,
        array $additionalAllowedTags = [],
        bool $allowCustomClasses = false
    ): string {
        [$before, $after, $hasMore] = self::splitMore($source);
        if ($hasMore) $source = $before . $after;
        if (class_exists(\Parsedown::class)) {
            [$source, $sourceDefinitions] = self::extractSources($source);
            [$source, $footnoteDefinitions] = self::extractFootnotes($source);
            $p = new class($footnoteDefinitions, $marginNotesEnabled, $sourceDefinitions) extends \Parsedown {
                private array $footnoteDefinitions;
                private array $usedFootnotes = [];
                private array $sourceDefinitions;
                private array $usedSources = [];
                private array $nonLinkableMarkup = [];
                private bool $marginNotesEnabled;
                private bool $renderingFootnote = false;
                private bool $renderingSource = false;

                public function __construct(array $footnoteDefinitions, bool $marginNotesEnabled, array $sourceDefinitions) {
                    $this->footnoteDefinitions = $footnoteDefinitions;
                    $this->marginNotesEnabled = $marginNotesEnabled;
                    $this->sourceDefinitions = $sourceDefinitions;
                    $this->InlineTypes['['] = ['SourceCitation', 'Footnote', 'Link'];
                    $this->InlineTypes['+'] = ['Underline'];
                    $this->InlineTypes['#'] = ['Hashtag'];
                    $this->inlineMarkerList .= '[+#';
                }

                protected function inlineSourceCitation($Excerpt) {
                    if ($this->renderingSource
                        || preg_match('/^\[@([A-Za-z0-9][A-Za-z0-9_-]{0,63})\]/', $Excerpt['text'], $matches) !== 1) {
                        return;
                    }
                    $label = strtolower($matches[1]);
                    if (!array_key_exists($label, $this->sourceDefinitions)) {
                        return;
                    }
                    if (!isset($this->usedSources[$label])) {
                        $this->usedSources[$label] = [
                            'number' => count($this->usedSources) + 1,
                            'references' => [],
                        ];
                    }
                    $referenceId = 'srcref-' . $label . '-' . (count($this->usedSources[$label]['references']) + 1);
                    $this->usedSources[$label]['references'][] = $referenceId;
                    return [
                        'extent' => strlen($matches[0]),
                        'element' => [
                            'name' => 'span',
                            'attributes' => [
                                'class' => 'source-reference',
                                'id' => $referenceId,
                            ],
                            'elements' => [[
                                'name' => 'sup',
                                'elements' => [[
                                    'name' => 'a',
                                    'attributes' => [
                                        'class' => 'source-citation',
                                        'href' => '#src-' . $label,
                                    ],
                                    'text' => '[' . $this->usedSources[$label]['number'] . ']',
                                ]],
                            ]],
                        ],
                    ];
                }

                protected function inlineFootnote($Excerpt) {
                    if ($this->renderingFootnote || $this->renderingSource
                        || preg_match('/^\[\^([A-Za-z0-9][A-Za-z0-9_-]{0,63})\]/', $Excerpt['text'], $matches) !== 1) {
                        return;
                    }
                    $label = strtolower($matches[1]);
                    if (!array_key_exists($label, $this->footnoteDefinitions)) {
                        return;
                    }
                    if (!isset($this->usedFootnotes[$label])) {
                        $this->usedFootnotes[$label] = [
                            'number' => count($this->usedFootnotes) + 1,
                            'references' => [],
                        ];
                    }
                    $referenceId = 'fnref-' . $label . '-' . (count($this->usedFootnotes[$label]['references']) + 1);
                    $this->usedFootnotes[$label]['references'][] = $referenceId;
                    $number = (string)$this->usedFootnotes[$label]['number'];
                    $referenceLinks = $this->marginNotesEnabled
                        ? [
                            [
                                'name' => 'a',
                                'attributes' => [
                                    'class' => 'footnote-link-endnote',
                                    'href' => '#fn-' . $label,
                                ],
                                'text' => $number,
                            ],
                            [
                                'name' => 'a',
                                'attributes' => [
                                    'class' => 'footnote-link-sidenote',
                                    'href' => '#fn-margin-' . $label,
                                ],
                                'text' => $number,
                            ],
                        ]
                        : [[
                            'name' => 'a',
                            'attributes' => ['href' => '#fn-' . $label],
                            'text' => $number,
                        ]];
                    $elements = [[
                        'name' => 'sup',
                        'elements' => $referenceLinks,
                    ]];
                    if ($this->marginNotesEnabled) {
                        $sideNoteAttributes = ['class' => 'footnote-sidenote'];
                        if (count($this->usedFootnotes[$label]['references']) === 1) {
                            $sideNoteAttributes['id'] = 'fn-margin-' . $label;
                        }
                        $elements[] = [
                            'name' => 'span',
                            'attributes' => $sideNoteAttributes,
                            'elements' => $this->footnoteTextElements($this->footnoteDefinitions[$label]),
                        ];
                    }
                    return [
                        'extent' => strlen($matches[0]),
                        'element' => [
                            'name' => 'span',
                            'attributes' => [
                                'class' => $this->marginNotesEnabled
                                    ? 'footnote-reference footnote-margin'
                                    : 'footnote-reference',
                                'id' => $referenceId,
                            ],
                            'elements' => $elements,
                        ],
                    ];
                }

                public function renderFootnotes(): string {
                    if ($this->usedFootnotes === []) {
                        return '';
                    }
                    $items = [];
                    foreach ($this->usedFootnotes as $label => $footnote) {
                        $elements = $this->footnoteTextElements($this->footnoteDefinitions[$label]);
                        foreach ($footnote['references'] as $index => $referenceId) {
                            $elements[] = [
                                'name' => 'a',
                                'attributes' => [
                                    'class' => 'footnote-backref',
                                    'href' => '#' . $referenceId,
                                    'title' => 'Return to reference ' . ($index + 1),
                                ],
                                'text' => ' ↩',
                            ];
                        }
                        $items[] = [
                            'name' => 'li',
                            'attributes' => ['id' => 'fn-' . $label],
                            'elements' => $elements,
                        ];
                    }
                    return $this->elements([[
                        'name' => 'section',
                        'attributes' => [
                            'class' => $this->marginNotesEnabled ? 'footnotes footnotes-margin' : 'footnotes',
                        ],
                        'elements' => [[
                            'name' => 'ol',
                            'elements' => $items,
                        ]],
                    ]]);
                }

                public function renderSources(): string {
                    if ($this->sourceDefinitions === []) {
                        return '';
                    }
                    $labels = array_keys($this->usedSources);
                    foreach (array_keys($this->sourceDefinitions) as $label) {
                        if (!isset($this->usedSources[$label])) {
                            $labels[] = $label;
                        }
                    }
                    $items = [];
                    foreach ($labels as $label) {
                        $elements = $this->sourceTextElements($this->sourceDefinitions[$label]);
                        foreach ($this->usedSources[$label]['references'] ?? [] as $index => $referenceId) {
                            $elements[] = [
                                'name' => 'a',
                                'attributes' => [
                                    'class' => 'source-backref',
                                    'href' => '#' . $referenceId,
                                    'title' => 'Return to citation ' . ($index + 1),
                                ],
                                'text' => ' ↩',
                            ];
                        }
                        $items[] = [
                            'name' => 'li',
                            'attributes' => ['id' => 'src-' . $label],
                            'elements' => $elements,
                        ];
                    }
                    return $this->elements([[
                        'name' => 'section',
                        'attributes' => ['class' => 'sources'],
                        'elements' => [
                            ['name' => 'h2', 'text' => 'Sources'],
                            ['name' => 'ol', 'elements' => $items],
                        ],
                    ]]);
                }

                private function footnoteTextElements(string $text): array {
                    $this->renderingFootnote = true;
                    try {
                        return $this->lineElements($text);
                    } finally {
                        $this->renderingFootnote = false;
                    }
                }

                private function sourceTextElements(string $text): array {
                    $this->renderingSource = true;
                    try {
                        return $this->lineElements($text);
                    } finally {
                        $this->renderingSource = false;
                    }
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

                protected function inlineHashtag($Excerpt) {
                    if ($this->nonLinkableMarkup !== []
                        || preg_match('/^#([\p{L}\p{N}][\p{L}\p{M}\p{N}_]{0,63})(?![\p{L}\p{M}\p{N}_])/u', $Excerpt['text'], $matches) !== 1
                        || strlen($matches[1]) > 100) {
                        return;
                    }
                    $contextPosition = strlen($Excerpt['context']) - strlen($Excerpt['text']);
                    $prefix = substr($Excerpt['context'], 0, $contextPosition);
                    if ($prefix !== '' && preg_match('/[\p{L}\p{N}_\/#]\z/u', $prefix) === 1) {
                        return;
                    }
                    $label = $matches[1];
                    $normalized = mb_strtolower($label, 'UTF-8');
                    $slug = \slugify($normalized);
                    return [
                        'extent' => strlen($matches[0]),
                        'element' => [
                            'name' => 'a',
                            'attributes' => [
                                'class' => 'inline-hashtag',
                                'href' => '/tag/' . rawurlencode($slug) . '?name=' . rawurlencode($normalized),
                            ],
                            'text' => '#' . $label,
                        ],
                    ];
                }

                protected function inlineLink($Excerpt) {
                    $inline = parent::inlineLink($Excerpt);
                    if (is_array($inline)) {
                        $inline['element']['nonNestables'][] = 'Hashtag';
                    }
                    return $inline;
                }

                protected function inlineMarkup($Excerpt) {
                    $inline = parent::inlineMarkup($Excerpt);
                    $markup = $inline['element']['rawHtml'] ?? null;
                    if (!is_string($markup)) {
                        return $inline;
                    }
                    if (preg_match('~^<(/?)(a|code|pre)\b[^>]*>$~i', trim($markup), $matches) === 1) {
                        $tag = strtolower($matches[2]);
                        if ($matches[1] === '/') {
                            for ($index = count($this->nonLinkableMarkup) - 1; $index >= 0; $index--) {
                                if ($this->nonLinkableMarkup[$index] === $tag) {
                                    array_splice($this->nonLinkableMarkup, $index);
                                    break;
                                }
                            }
                        } elseif (!str_ends_with(rtrim($markup), '/>')) {
                            $this->nonLinkableMarkup[] = $tag;
                        }
                    }
                    return $inline;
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
            $html = $p->text($source) . $p->renderFootnotes() . $p->renderSources();
        } else {
            $escaped = htmlspecialchars($source, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
            $html = '<p>' . nl2br($escaped) . '</p>';
        }
        return self::sanitize(
            $html,
            array_values(array_unique(array_merge(self::ALLOWED_TAGS, $additionalAllowedTags))),
            $allowCustomClasses
        );
    }

    public static function hashtags(string $source): array {
        $html = self::render($source);
        $document = new DOMDocument('1.0', 'UTF-8');
        $previous = libxml_use_internal_errors(true);
        try {
            $loaded = $document->loadHTML(
                '<!doctype html><html><head><meta charset="UTF-8"></head><body><div id="inklet-hashtag-root">'
                    . $html . '</div></body></html>',
                LIBXML_HTML_NODEFDTD | LIBXML_NONET
            );
            if (!$loaded) {
                throw new RuntimeException('Markdown hashtags could not be processed.');
            }
            $hashtags = [];
            foreach ($document->getElementsByTagName('a') as $link) {
                if (!$link instanceof DOMElement
                    || !in_array('inline-hashtag', preg_split('/\s+/', trim($link->getAttribute('class'))), true)) {
                    continue;
                }
                $text = $link->textContent;
                if (preg_match('/^#([\p{L}\p{N}][\p{L}\p{M}\p{N}_]{0,63})$/u', $text, $matches) !== 1
                    || strlen($matches[1]) > 100) {
                    continue;
                }
                $name = mb_strtolower($matches[1], 'UTF-8');
                $hashtags[$name] = $name;
            }
            return array_values($hashtags);
        } finally {
            libxml_clear_errors();
            libxml_use_internal_errors($previous);
        }
    }

    private static function extractFootnotes(string $source): array {
        $definitions = [];
        $body = [];
        $currentLabel = null;
        $pendingBlankLines = [];
        $fence = null;

        foreach (preg_split('/(?<=\n)/', $source) as $line) {
            $text = rtrim($line, "\r\n");
            if ($currentLabel !== null) {
                if (trim($text) === '') {
                    $pendingBlankLines[] = $line;
                    continue;
                }
                if (preg_match('/^(?: {4}|\t)(.*)$/', $text, $continuation) === 1) {
                    $definitions[$currentLabel] .= str_repeat("\n", count($pendingBlankLines));
                    $pendingBlankLines = [];
                    $definitions[$currentLabel] .= "\n" . $continuation[1];
                    continue;
                }
                if ($pendingBlankLines !== []) {
                    array_push($body, ...$pendingBlankLines);
                }
                $pendingBlankLines = [];
                $currentLabel = null;
            }

            if ($fence === null && preg_match('/^ {0,3}(`{3,}|~{3,})/', $text, $openingFence) === 1) {
                $fence = $openingFence[1];
            } elseif ($fence !== null
                && preg_match('/^ {0,3}' . preg_quote($fence[0], '/') . '{' . strlen($fence) . ',}[ \t]*$/', $text) === 1) {
                $fence = null;
            } elseif ($fence === null
                && preg_match('/^ {0,3}\[\^([A-Za-z0-9][A-Za-z0-9_-]{0,63})\]:[ \t]*(.*)$/', $text, $definition) === 1) {
                $currentLabel = strtolower($definition[1]);
                $definitions[$currentLabel] = $definition[2];
                continue;
            }
            $body[] = $line;
        }
        if ($pendingBlankLines !== []) {
            array_push($body, ...$pendingBlankLines);
        }
        return [implode('', $body), $definitions];
    }

    private static function extractSources(string $source): array {
        $definitions = [];
        $body = [];
        $currentLabel = null;
        $pendingBlankLines = [];
        $fence = null;

        foreach (preg_split('/(?<=\n)/', $source) as $line) {
            $text = rtrim($line, "\r\n");
            if ($currentLabel !== null) {
                if (trim($text) === '') {
                    $pendingBlankLines[] = $line;
                    continue;
                }
                if (preg_match('/^(?: {4}|\t)(.*)$/', $text, $continuation) === 1) {
                    $definitions[$currentLabel] .= str_repeat("\n", count($pendingBlankLines));
                    $pendingBlankLines = [];
                    $definitions[$currentLabel] .= "\n" . $continuation[1];
                    continue;
                }
                if ($pendingBlankLines !== []) {
                    array_push($body, ...$pendingBlankLines);
                }
                $pendingBlankLines = [];
                $currentLabel = null;
            }

            if ($fence === null && preg_match('/^ {0,3}(`{3,}|~{3,})/', $text, $openingFence) === 1) {
                $fence = $openingFence[1];
            } elseif ($fence !== null
                && preg_match('/^ {0,3}' . preg_quote($fence[0], '/') . '{' . strlen($fence) . ',}[ \t]*$/', $text) === 1) {
                $fence = null;
            } elseif ($fence === null
                && preg_match('/^ {0,3}\[@([A-Za-z0-9][A-Za-z0-9_-]{0,63})\]:[ \t]*(.*)$/', $text, $definition) === 1) {
                $currentLabel = strtolower($definition[1]);
                $definitions[$currentLabel] = $definition[2];
                continue;
            }
            $body[] = $line;
        }
        if ($pendingBlankLines !== []) {
            array_push($body, ...$pendingBlankLines);
        }
        return [implode('', $body), $definitions];
    }

    public static function wordCount(string $source): int {
        return self::wordCountFromHtml(self::render($source));
    }

    public static function wordCountFromHtml(string $html): int {
        $text = html_entity_decode(strip_tags($html), ENT_QUOTES | ENT_HTML5, 'UTF-8');
        preg_match_all('/[\p{L}\p{N}]+(?:[\'’][\p{L}\p{N}]+)*/u', $text, $matches);
        return count($matches[0]);
    }

    public static function readingTimeMinutes(string $source): int {
        return max(1, (int)ceil(self::wordCount($source) / 200));
    }

    public static function readingTime(string $source): string {
        $minutes = self::readingTimeMinutes($source);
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

    private static function sanitize(
        string $html,
        ?array $allowedTags = null,
        bool $allowCustomClasses = false
    ): string {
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
            self::sanitizeChildren($root, $allowedTags, $allowCustomClasses);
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

    private static function sanitizeChildren(
        DOMNode $parent,
        array $allowedTags,
        bool $allowCustomClasses = false
    ): void {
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
                self::sanitizeChildren($child, $allowedTags, $allowCustomClasses);
                while ($child->firstChild !== null) {
                    $parent->insertBefore($child->firstChild, $child);
                }
                $parent->removeChild($child);
                continue;
            }
            if ($tag === 'li') {
                self::convertTaskListItem($child);
            }
            self::sanitizeAttributes($child, $tag, $allowCustomClasses);
            self::sanitizeChildren($child, $allowedTags, $allowCustomClasses);
        }
    }

    private static function convertTaskListItem(DOMElement $item): void {
        $content = $item->firstChild;
        if ($content instanceof DOMElement && strtolower($content->tagName) === 'p') {
            $container = $content;
        } else {
            $container = $item;
        }
        $text = $container->firstChild;
        if (!$text instanceof \DOMText
            || preg_match('/^\[([ xX])\](?:[ \t]+|$)/', $text->nodeValue, $match) !== 1) {
            return;
        }

        $checked = strtolower($match[1]) === 'x';
        $text->nodeValue = substr($text->nodeValue, strlen($match[0]));
        if ($text->nodeValue === '') {
            $container->removeChild($text);
        }

        $checkbox = $item->ownerDocument->createElement('input');
        $checkbox->setAttribute('type', 'checkbox');
        $checkbox->setAttribute('class', 'task-list-checkbox');
        $checkbox->setAttribute('aria-label', $checked ? 'Task completed' : 'Mark task complete');
        if ($checked) {
            $checkbox->setAttribute('checked', 'checked');
        }
        $container->insertBefore($checkbox, $container->firstChild);
        if ($container->childNodes->length > 1) {
            $container->insertBefore($item->ownerDocument->createTextNode(' '), $checkbox->nextSibling);
        }
        if ($checked) {
            $contentNode = $checkbox->nextSibling;
            if ($contentNode instanceof \DOMText && $contentNode->nodeValue === ' ') {
                $contentNode = $contentNode->nextSibling;
            }
            $strikethrough = $item->ownerDocument->createElement('del');
            while ($contentNode !== null) {
                if ($contentNode instanceof DOMElement
                    && in_array(strtolower($contentNode->tagName), ['blockquote', 'ol', 'p', 'pre', 'table', 'ul'], true)) {
                    break;
                }
                $nextNode = $contentNode->nextSibling;
                $strikethrough->appendChild($contentNode);
                $contentNode = $nextNode;
            }
            if ($strikethrough->hasChildNodes()) {
                $container->insertBefore($strikethrough, $contentNode);
            }
        }
        $item->setAttribute('class', trim($item->getAttribute('class') . ' task-list-item'));
    }

    private static function sanitizeAttributes(
        DOMElement $element,
        string $tag,
        bool $allowCustomClasses = false
    ): void {
        $allowed = match ($tag) {
            'a' => ['href', 'title', 'class'],
            'audio' => ['controls', 'src'],
            'img' => ['src', 'alt', 'title', 'width', 'height'],
            'input' => ['type', 'checked', 'class', 'aria-label'],
            'li', 'span' => ['class', 'id'],
            'section' => ['class'],
            default => [],
        };
        if ($allowCustomClasses && !in_array('class', $allowed, true)) {
            $allowed[] = 'class';
        }
        foreach (iterator_to_array($element->attributes) as $attribute) {
            $name = strtolower($attribute->name);
            if (!in_array($name, $allowed, true)) {
                $element->removeAttributeNode($attribute);
            }
        }
        if ($element->hasAttribute('class')) {
            $allowedClasses = [
                'footnote-backref', 'footnote-link-endnote', 'footnote-link-sidenote', 'inline-hashtag',
                'footnote-margin', 'footnote-reference', 'footnote-sidenote',
                'footnotes', 'footnotes-margin', 'source-backref', 'source-citation', 'source-reference', 'sources',
                'task-list-checkbox', 'task-list-item',
            ];
            $classes = preg_split('/\s+/', trim($element->getAttribute('class')));
            if ($allowCustomClasses) {
                $classes = array_values(array_filter(
                    $classes,
                    static fn(string $class): bool => preg_match('/^-?[_a-zA-Z][-_a-zA-Z0-9]{0,63}$/D', $class) === 1
                ));
            } else {
                $classes = array_values(array_intersect($classes, $allowedClasses));
            }
            if ($classes === []) {
                $element->removeAttribute('class');
            } else {
                $element->setAttribute('class', implode(' ', $classes));
            }
        }
        if ($element->hasAttribute('id')
            && preg_match('/^(?:fn-(?:margin-)?[a-z0-9][a-z0-9_-]{0,63}|fnref-[a-z0-9][a-z0-9_-]{0,63}-[1-9][0-9]*|src-[a-z0-9][a-z0-9_-]{0,63}|srcref-[a-z0-9][a-z0-9_-]{0,63}-[1-9][0-9]*)$/', $element->getAttribute('id')) !== 1) {
            $element->removeAttribute('id');
        }
        if ($tag === 'a' && $element->hasAttribute('href')
            && !self::isSafeLink($element->getAttribute('href'))) {
            $element->removeAttribute('href');
        }
        if ($tag === 'input' && $element->getAttribute('type') !== 'checkbox') {
            $element->parentNode?->removeChild($element);
            return;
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
            $element->setAttribute('class', 'image-reveal');
            $element->setAttribute('data-image-reveal', '');
            $element->setAttribute('decoding', 'async');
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