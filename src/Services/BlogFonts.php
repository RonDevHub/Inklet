<?php
declare(strict_types=1);
namespace Inklet\Services;

final class BlogFonts {
    private const FONTS = [
        'system' => [
            'label' => 'System standard',
            'roles' => ['title', 'article', 'code'],
            'stacks' => [
                'title' => 'ui-serif, Georgia, serif',
                'article' => 'ui-serif, Georgia, serif',
                'code' => 'ui-monospace, monospace',
            ],
        ],
        'new-york' => [
            'label' => 'New York',
            'file' => 'NewYork.ttf',
            'family' => 'Inklet New York',
            'roles' => ['title', 'article'],
            'stacks' => ['title' => '"Inklet New York", Georgia, serif', 'article' => '"Inklet New York", Georgia, serif'],
        ],
        'sf-pro' => [
            'label' => 'SF Pro',
            'file' => 'SF-Pro.ttf',
            'family' => 'Inklet SF Pro',
            'roles' => ['title', 'article'],
            'stacks' => ['title' => '"Inklet SF Pro", Arial, sans-serif', 'article' => '"Inklet SF Pro", Arial, sans-serif'],
        ],
        'fraunces' => [
            'label' => 'Fraunces',
            'file' => 'fraunces-v40-latin-regular.woff2',
            'family' => 'Inklet Fraunces',
            'roles' => ['title', 'article'],
            'stacks' => ['title' => '"Inklet Fraunces", Georgia, serif', 'article' => '"Inklet Fraunces", Georgia, serif'],
        ],
        'ibm-plex-sans' => [
            'label' => 'IBM Plex Sans',
            'file' => 'ibm-plex-sans-v23-latin-regular.woff2',
            'family' => 'Inklet IBM Plex Sans',
            'roles' => ['title', 'article'],
            'stacks' => ['title' => '"Inklet IBM Plex Sans", Arial, sans-serif', 'article' => '"Inklet IBM Plex Sans", Arial, sans-serif'],
        ],
        'inter' => [
            'label' => 'Inter',
            'file' => 'inter-v21-latin-regular.woff2',
            'family' => 'Inklet Inter',
            'roles' => ['title', 'article'],
            'stacks' => ['title' => '"Inklet Inter", Arial, sans-serif', 'article' => '"Inklet Inter", Arial, sans-serif'],
        ],
        'lora' => [
            'label' => 'Lora',
            'file' => 'lora-v37-latin-regular.woff2',
            'family' => 'Inklet Lora',
            'roles' => ['title', 'article'],
            'stacks' => ['title' => '"Inklet Lora", Georgia, serif', 'article' => '"Inklet Lora", Georgia, serif'],
        ],
        'newsreader' => [
            'label' => 'Newsreader',
            'file' => 'newsreader-v26-latin-regular.woff2',
            'family' => 'Inklet Newsreader',
            'roles' => ['title', 'article'],
            'stacks' => ['title' => '"Inklet Newsreader", Georgia, serif', 'article' => '"Inklet Newsreader", Georgia, serif'],
        ],
        'nunito' => [
            'label' => 'Nunito',
            'file' => 'nunito-v32-latin-regular.woff2',
            'family' => 'Inklet Nunito',
            'roles' => ['title', 'article'],
            'stacks' => ['title' => '"Inklet Nunito", Arial, sans-serif', 'article' => '"Inklet Nunito", Arial, sans-serif'],
        ],
        'playfair-display' => [
            'label' => 'Playfair Display',
            'file' => 'playfair-display-v40-latin-regular.woff2',
            'family' => 'Inklet Playfair Display',
            'roles' => ['title', 'article'],
            'stacks' => ['title' => '"Inklet Playfair Display", Georgia, serif', 'article' => '"Inklet Playfair Display", Georgia, serif'],
        ],
        'plus-jakarta-sans' => [
            'label' => 'Plus Jakarta Sans',
            'file' => 'plus-jakarta-sans-v12-latin-regular.woff2',
            'family' => 'Inklet Plus Jakarta Sans',
            'roles' => ['title', 'article'],
            'stacks' => ['title' => '"Inklet Plus Jakarta Sans", Arial, sans-serif', 'article' => '"Inklet Plus Jakarta Sans", Arial, sans-serif'],
        ],
        'source-sans-3' => [
            'label' => 'Source Sans 3',
            'file' => 'source-sans-3-v20-latin-regular.woff2',
            'family' => 'Inklet Source Sans 3',
            'roles' => ['title', 'article'],
            'stacks' => ['title' => '"Inklet Source Sans 3", Arial, sans-serif', 'article' => '"Inklet Source Sans 3", Arial, sans-serif'],
        ],
        'space-grotesk' => [
            'label' => 'Space Grotesk',
            'file' => 'space-grotesk-v22-latin-regular.woff2',
            'family' => 'Inklet Space Grotesk',
            'roles' => ['title', 'article'],
            'stacks' => ['title' => '"Inklet Space Grotesk", Arial, sans-serif', 'article' => '"Inklet Space Grotesk", Arial, sans-serif'],
        ],
        'ubuntu-sans' => [
            'label' => 'Ubuntu Sans',
            'file' => 'ubuntu-sans-v4-latin-regular.woff2',
            'family' => 'Inklet Ubuntu Sans',
            'roles' => ['title', 'article'],
            'stacks' => ['title' => '"Inklet Ubuntu Sans", Arial, sans-serif', 'article' => '"Inklet Ubuntu Sans", Arial, sans-serif'],
        ],
        'ubuntu' => [
            'label' => 'Ubuntu',
            'file' => 'ubuntu-v21-latin-regular.woff2',
            'family' => 'Inklet Ubuntu',
            'roles' => ['title', 'article'],
            'stacks' => ['title' => '"Inklet Ubuntu", Arial, sans-serif', 'article' => '"Inklet Ubuntu", Arial, sans-serif'],
        ],
        'work-sans' => [
            'label' => 'Work Sans',
            'file' => 'work-sans-v24-latin-regular.woff2',
            'family' => 'Inklet Work Sans',
            'roles' => ['title', 'article'],
            'stacks' => ['title' => '"Inklet Work Sans", Arial, sans-serif', 'article' => '"Inklet Work Sans", Arial, sans-serif'],
        ],
        'fira-code' => [
            'label' => 'Fira Code',
            'file' => 'fira-code-v27-latin-regular.woff2',
            'family' => 'Inklet Fira Code',
            'roles' => ['code'],
            'stacks' => ['code' => '"Inklet Fira Code", monospace'],
        ],
        'ibm-plex-mono' => [
            'label' => 'IBM Plex Mono',
            'file' => 'ibm-plex-mono-v23-latin-regular.woff2',
            'family' => 'Inklet IBM Plex Mono',
            'roles' => ['code'],
            'stacks' => ['code' => '"Inklet IBM Plex Mono", monospace'],
        ],
        'jetbrains-mono' => [
            'label' => 'JetBrains Mono',
            'file' => 'jetbrains-mono-v24-latin-regular.woff2',
            'family' => 'Inklet JetBrains Mono',
            'roles' => ['code'],
            'stacks' => ['code' => '"Inklet JetBrains Mono", monospace'],
        ],
    ];

    public static function options(string $role): array {
        $options = [];
        foreach (self::FONTS as $key => $font) {
            if (in_array($role, $font['roles'], true)) {
                $options[$key] = $font['label'];
            }
        }
        return $options;
    }

    public static function isValid(string $font, string $role): bool {
        return array_key_exists($font, self::options($role));
    }

    public static function stack(?string $font, string $role): string {
        if (!self::isValid((string)$font, $role)) {
            $font = 'system';
        }
        return self::FONTS[$font]['stacks'][$role];
    }

    public static function assets(): array {
        return array_filter(self::FONTS, static fn(array $font): bool => isset($font['file']));
    }
}
