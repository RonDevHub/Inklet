<?php
declare(strict_types=1);
$pageLanguage = current_language();
$siteUrl = rtrim((string)\Inklet\Core\App::config('url'), '/');
$blogVisibilityToast = $_SESSION['_blog_visibility_toast'] ?? null;
unset($_SESSION['_blog_visibility_toast']);
if (!is_array($blogVisibilityToast)
    || !in_array($blogVisibilityToast['type'] ?? null, ['success', 'error', 'info'], true)
    || !is_string($blogVisibilityToast['message'] ?? null)) {
    $blogVisibilityToast = null;
}
$communityUnreadCount = 0;
$sessionUserId = filter_var($_SESSION['user_id'] ?? null, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
if ($sessionUserId !== false) {
    $communityUnreadCount = \Inklet\Services\Community::headerUnreadCount(
        \Inklet\Core\Database::connection(),
        (int)$sessionUserId
    );
}
$siteAssetsProvided = isset($siteAssets) && is_array($siteAssets);
$siteAssets = $siteAssetsProvided ? $siteAssets : [];
if (!$siteAssetsProvided) {
    foreach (\Inklet\Core\Database::connection()->query('SELECT kind,filename,mime_type,width,height FROM site_assets')->fetchAll() as $asset) {
        $siteAssets[$asset['kind']] = $asset;
    }
}
$usesBlogDesign = in_array($name, ['blog', 'post', 'search', 'error'], true) && is_array($blog ?? null);
$blogImages = $usesBlogDesign && isset($images) && is_array($images) ? $images : [];
$blogFavicon = $blogImages['favicon']['filename'] ?? null;
if (!is_string($blogFavicon) || preg_match('/^[a-f0-9]{64}\.png$/', $blogFavicon) !== 1) {
    $blogFavicon = null;
}
$siteLogo = $siteAssets['logo']['filename'] ?? null;
if (!is_string($siteLogo) || preg_match('/^[a-f0-9]{64}\.(?:jpg|png|webp|gif)$/', $siteLogo) !== 1) {
    $siteLogo = null;
}
$blogLogo = $usesBlogDesign ? ($blogImages['logo']['filename'] ?? null) : null;
if (!is_string($blogLogo) || preg_match('/^[a-f0-9]{64}\.(?:jpg|png|webp|gif)$/', $blogLogo) !== 1) {
    $blogLogo = null;
}
$showVerifiedBlogBadge = $usesBlogDesign
    && !empty($blog['id'])
    && \Inklet\Services\BlogEntitlements::isVerified(
        \Inklet\Core\Database::connection(),
        (int)$blog['id']
    );
$headerLogo = $blogLogo ?? $siteLogo;
$headerLogoUrl = $headerLogo === null ? '/assets/favicon.svg' : '/media/' . $headerLogo;
$headerLogoData = $blogLogo !== null
    ? ($blogImages['logo'] ?? [])
    : ($siteLogo !== null ? ($siteAssets['logo'] ?? []) : []);
$headerLogoWidth = (int)($headerLogoData['width'] ?? 48);
$headerLogoHeight = (int)($headerLogoData['height'] ?? 40);
if ($headerLogoWidth < 1 || $headerLogoWidth > 10000 || $headerLogoHeight < 1 || $headerLogoHeight > 10000) {
    $headerLogoWidth = 48;
    $headerLogoHeight = 40;
}
$ogImage = $blogImages['og_image']['filename'] ?? $siteAssets['og_image']['filename'] ?? null;
if (!is_string($ogImage) || preg_match('/^[a-f0-9]{64}\.(?:jpg|png|webp|gif)$/', $ogImage) !== 1) {
    $ogImage = null;
}
$feedSlug = $blog['slug'] ?? $post['blog_slug'] ?? null;
$rssPath = is_string($feedSlug) && $feedSlug !== ''
    ? '/blog/' . rawurlencode($feedSlug) . '/feed.xml'
    : '/feed.xml';
$legalLinks = [];
foreach ([
    'legal_privacy' => ['/legal/privacy', 'Privacy'],
    'legal_imprint' => ['/legal/imprint', 'Imprint'],
    'blogging_rules' => ['/legal/blogging-rules', 'Blogging rules'],
] as $settingKey => [$legalPath, $legalLabel]) {
    if (trim(setting($settingKey)) !== '') {
        $legalLinks[] = [$legalPath, $legalLabel];
    }
}
$usesSystemBlogTheme = $usesBlogDesign && ($blog['theme'] ?? null) === 'system';
$blogVisualTheme = $usesBlogDesign ? (string)($blog['visual_theme'] ?? 'paper') : '';
$blogTitleFont = $usesBlogDesign ? \Inklet\Services\BlogFonts::stack($blog['title_font'] ?? null, 'title') : '';
$blogArticleFont = $usesBlogDesign ? \Inklet\Services\BlogFonts::stack($blog['article_font'] ?? null, 'article') : '';
$blogCodeFont = $usesBlogDesign ? \Inklet\Services\BlogFonts::stack($blog['code_font'] ?? null, 'code') : '';
if ($usesBlogDesign && !in_array($blogVisualTheme, ['paper', 'notebook', 'glass', 'editorial', 'linen', 'focus'], true)) {
    $blogVisualTheme = 'paper';
}
$palettes = [
    'paper' => ['accent' => '#315f56', 'background' => '#faf9f6', 'text' => '#252525'],
    'midnight' => ['accent' => '#9bc9bb', 'background' => '#171918', 'text' => '#e8e5df'],
    'forest' => ['accent' => '#315b3c', 'background' => '#f0f3ec', 'text' => '#202820'],
    'rose' => ['accent' => '#9b4d69', 'background' => '#fff5f7', 'text' => '#30232a'],
    'ocean' => ['accent' => '#255cb4', 'background' => '#edf5ff', 'text' => '#182d46'],
    'arctic' => ['accent' => '#5bbad5', 'background' => '#f4fcff', 'text' => '#203640'],
    'nord' => ['accent' => '#5e81ac', 'background' => '#eceff4', 'text' => '#2e3440'],
    'sunset' => ['accent' => '#ff6b35', 'background' => '#fff4ee', 'text' => '#4a2a1f'],
    'volcano' => ['accent' => '#d63b2f', 'background' => '#fff1ef', 'text' => '#3e1a17'],
    'lavender' => ['accent' => '#8b5cf6', 'background' => '#f7f4ff', 'text' => '#30244a'],
    'dracula' => ['accent' => '#bd93f9', 'background' => '#282a36', 'text' => '#f8f8f2'],
    'emerald' => ['accent' => '#10b981', 'background' => '#f0fdf8', 'text' => '#1f4035'],
    'matrix' => ['accent' => '#00ff66', 'background' => '#0d1117', 'text' => '#c9ffd8'],
    'gold' => ['accent' => '#d4a017', 'background' => '#fffbea', 'text' => '#4a3b12'],
    'parchment' => ['accent' => '#865426', 'background' => '#f9f2e3', 'text' => '#403325'],
    'carbon' => ['accent' => '#6b7280', 'background' => '#1f2937', 'text' => '#f3f4f6'],
    'graphite' => ['accent' => '#8a8f98', 'background' => '#2b2f36', 'text' => '#e4e7eb'],
    'gruvbox' => ['accent' => '#d79921', 'background' => '#282828', 'text' => '#ebdbb2'],
    'monokai' => ['accent' => '#a6e22e', 'background' => '#272822', 'text' => '#f8f8f2'],
    'tokyonight' => ['accent' => '#7aa2f7', 'background' => '#1a1b26', 'text' => '#c0caf5'],
    'cyberpunk'=> ['accent' => '#ff00aa', 'background' => '#14091f', 'text' => '#f5dfff'],
    'neon' => ['accent' => '#00ff88', 'background' => '#111827', 'text' => '#e5fff4'],
];
$palette = $usesBlogDesign && !$usesSystemBlogTheme
    ? ($palettes[$blog['theme'] ?? 'paper'] ?? $palettes['paper'])
    : $palettes['paper'];
foreach (['accent' => 'accent_color', 'background' => 'background_color', 'text' => 'text_color'] as $color => $field) {
    if ($usesBlogDesign && !$usesSystemBlogTheme && isset($blog[$field]) && is_string($blog[$field])
        && preg_match('/^#[0-9a-fA-F]{6}$/', $blog[$field]) === 1) {
        $palette[$color] = strtolower($blog[$field]);
    }
}
$siteName = trim(setting('service_name', 'Inklet')) ?: 'Inklet';
$headerTitle = $usesBlogDesign ? (string)$blog['title'] : $siteName;
$brandUrl = $usesBlogDesign && isset($blog['slug'])
    ? blog_path((string)$blog['slug'])
    : '/';
$pageTitle = is_string($title ?? null)
    ? $title
    : (is_array($post ?? null)
        ? (string)$post['title'] . ' · ' . $headerTitle
        : ($usesBlogDesign
            ? $headerTitle . ' · ' . $siteName
            : ($name === 'tag' && is_string($tag ?? null) ? 'Tag: #' . $tag . ' · ' . $siteName : $siteName)));
$descriptionSource = 'A calm, privacy-focused platform for independent blogs.';
if (is_array($post ?? null)) {
    $descriptionSource = !empty($post['excerpt'])
        ? html_entity_decode(strip_tags((string)$post['excerpt']), ENT_QUOTES | ENT_HTML5, 'UTF-8')
        : (is_string($html ?? null) ? html_entity_decode(strip_tags($html), ENT_QUOTES | ENT_HTML5, 'UTF-8') : '');
} elseif ($usesBlogDesign) {
    $descriptionSource = is_string($blogDescriptionHtml ?? null)
        ? html_entity_decode(strip_tags($blogDescriptionHtml), ENT_QUOTES | ENT_HTML5, 'UTF-8')
        : (string)($blog['description'] ?? '');
} elseif ($name === 'tag' && is_string($tag ?? null)) {
    $descriptionSource = 'Published posts tagged #' . $tag . ' on ' . $siteName . '.';
}
$descriptionSource = preg_replace('/\s+/u', ' ', trim($descriptionSource)) ?? '';
$metaDescription = $descriptionSource !== ''
    ? mb_substr($descriptionSource, 0, 300)
    : 'A calm, privacy-focused platform for independent blogs.';
$canonicalPath = null;
if ($name === 'home') {
    $canonicalPath = '/';
    if (isset($page) && (int)$page > 1) {
        $canonicalPath .= '?page=' . (int)$page;
    }
} elseif ($name === 'blog' && is_array($blog ?? null)) {
    $canonicalPath = blog_path((string)$blog['slug']);
    if (isset($page) && (int)$page > 1) {
        $canonicalPath .= '?page=' . (int)$page;
    }
} elseif ($name === 'post' && empty($isDraftPreview)
    && is_array($post ?? null) && isset($post['blog_slug'], $post['slug'])) {
    $canonicalPath = '/blog/' . rawurlencode((string)$post['blog_slug']) . '/' . rawurlencode((string)$post['slug']);
} elseif ($name === 'tag' && is_string($tag ?? null)) {
    $canonicalPath = '/tag/' . rawurlencode((string)($tagSlug ?? $tag));
    if (is_string($tagName ?? null)) {
        $canonicalPath .= '?name=' . rawurlencode($tagName);
    }
}
$canonicalUrl = $canonicalPath === null ? null : $siteUrl . $canonicalPath;
$robotsContent = $canonicalUrl === null ? 'noindex,nofollow' : 'index,follow';
$ogImageUrl = $ogImage === null ? $siteUrl . '/assets/default-og.png' : $siteUrl . '/media/' . $ogImage;
$ogImageAlt = $headerTitle;
$hasPostImage = false;
if ($name === 'post' && is_string($html ?? null)
    && preg_match('~<img\b[^>]*\bsrc=(["\'])(.*?)\1[^>]*>~is', $html, $postImageMatch) === 1) {
    $postImageSource = html_entity_decode($postImageMatch[2], ENT_QUOTES | ENT_HTML5, 'UTF-8');
    preg_match('/\balt=(["\'])(.*?)\1/is', $postImageMatch[0], $postImageAltMatch);
    if (isset($postImageAltMatch[2]) && trim($postImageAltMatch[2]) !== '') {
        $ogImageAlt = html_entity_decode($postImageAltMatch[2], ENT_QUOTES | ENT_HTML5, 'UTF-8');
    }
    if (preg_match('~^/media/[a-f0-9]{64}\.(?:jpg|png|webp|gif)$~', $postImageSource) === 1) {
        $ogImageUrl = $siteUrl . $postImageSource;
        $hasPostImage = true;
    } else {
        $imageParts = parse_url($postImageSource);
        if (is_array($imageParts) && strtolower((string)($imageParts['scheme'] ?? '')) === 'https'
            && isset($imageParts['host']) && !isset($imageParts['user']) && !isset($imageParts['pass'])) {
            $ogImageUrl = $postImageSource;
            $hasPostImage = true;
        }
    }
}
if ($name === 'post' && !$hasPostImage && is_array($attachments ?? null)) {
    foreach ($attachments as $attachment) {
        $filename = $attachment['filename'] ?? null;
        if (is_string($filename) && str_starts_with((string)($attachment['mime_type'] ?? ''), 'image/')
            && preg_match('/^[a-f0-9]{64}\.(?:jpg|png|webp|gif)$/', $filename) === 1) {
            $ogImageUrl = $siteUrl . '/media/' . $filename;
            $ogImageAlt = (string)($post['title'] ?? $headerTitle);
            break;
        }
    }
}
$ogImagePath = (string)(parse_url($ogImageUrl, PHP_URL_PATH) ?? '');
$ogImageExtension = strtolower(pathinfo($ogImagePath, PATHINFO_EXTENSION));
$ogImageType = match ($ogImageExtension) {
    'jpg', 'jpeg' => 'image/jpeg',
    'gif' => 'image/gif',
    'webp' => 'image/webp',
    'png' => 'image/png',
    default => null,
};
$manifestPath = '/manifest.webmanifest';
if ($usesBlogDesign && isset($blog['slug'])) {
    $manifestPath .= '?blog=' . rawurlencode((string)$blog['slug']);
}
$structuredData = null;
if ($canonicalUrl !== null && $name === 'post' && is_array($post ?? null)) {
    $structuredData = [
        '@context' => 'https://schema.org',
        '@type' => 'BlogPosting',
        'headline' => (string)$post['title'],
        'description' => $metaDescription,
        'mainEntityOfPage' => ['@type' => 'WebPage', '@id' => $canonicalUrl],
        'isPartOf' => [
            '@type' => 'Blog',
            'name' => $headerTitle,
            'url' => $siteUrl . blog_path((string)$post['blog_slug']),
        ],
        'publisher' => ['@type' => 'Organization', 'name' => $siteName, 'url' => $siteUrl . '/'],
        'image' => $ogImageUrl,
    ];
    if ((int)($post['published_at'] ?? 0) > 0) {
        $structuredData['datePublished'] = gmdate(DATE_ATOM, (int)$post['published_at']);
    }
    if ((int)($post['updated_at'] ?? 0) > 0) {
        $structuredData['dateModified'] = gmdate(DATE_ATOM, (int)$post['updated_at']);
    }
} elseif ($canonicalUrl !== null && $name === 'blog') {
    $structuredData = [
        '@context' => 'https://schema.org',
        '@type' => 'Blog',
        'name' => $headerTitle,
        'description' => $metaDescription,
        'url' => $canonicalUrl,
        'publisher' => ['@type' => 'Organization', 'name' => $siteName, 'url' => $siteUrl . '/'],
    ];
} elseif ($canonicalUrl !== null && $name === 'home') {
    $structuredData = [
        '@context' => 'https://schema.org',
        '@type' => 'WebSite',
        'name' => $siteName,
        'description' => $metaDescription,
        'url' => $canonicalUrl,
    ];
}
$structuredDataJson = $structuredData === null ? null : json_encode(
    $structuredData,
    JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP
        | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_THROW_ON_ERROR
);
?>
<!doctype html>
<html lang="<?= \Inklet\Core\Security::e($pageLanguage) ?>"<?= $pageLanguage !== 'en' ? ' data-localization-pending' : '' ?> data-design="<?= !$usesBlogDesign ? 'instance' : ($usesSystemBlogTheme ? 'system' : 'blog') ?>"<?= $usesBlogDesign ? ' data-blog-style="' . \Inklet\Core\Security::e($blogVisualTheme) . '"' : '' ?>>
<head>
<meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1">
<title><?= \Inklet\Core\Security::e($pageTitle) ?></title>
<meta name="color-scheme" content="light dark">
<?php if ($pageLanguage !== 'en'): ?>
<style>html[data-localization-pending] body{visibility:hidden}</style>
<script>window.setTimeout(() => document.documentElement.removeAttribute('data-localization-pending'), 10000);</script>
<noscript><style>html[data-localization-pending] body{visibility:visible}</style></noscript>
<?php endif; ?>
<link rel="icon" href="<?= \Inklet\Core\Security::e($blogFavicon === null ? '/assets/favicon.svg' : '/media/' . $blogFavicon) ?>"<?= $blogFavicon === null ? ' type="image/svg+xml"' : ' type="image/png"' ?>>
<?php if ($headerLogo !== null): ?><link rel="preload" as="image" href="<?= \Inklet\Core\Security::e($headerLogoUrl) ?>" fetchpriority="high"><?php endif; ?>
<?php if ($showVerifiedBlogBadge): ?><link rel="preload" as="image" href="/assets/svg/verified-writing-badge.svg" fetchpriority="high"><?php endif; ?>
<?php if ($sessionUserId !== false): ?><link rel="preload" as="image" href="/assets/envelope.svg" fetchpriority="high"><?php endif; ?>
<?php if ($name === 'post' && !empty($reactionsEnabled) && empty($isDraftPreview)): ?><link rel="preload" as="image" href="/assets/thumbs-up.svg" fetchpriority="high"><?php endif; ?>
<link rel="manifest" href="<?= \Inklet\Core\Security::e($manifestPath) ?>">
<link rel="apple-touch-icon" sizes="180x180" href="/assets/app-icon-180.png">
<meta name="application-name" content="<?= \Inklet\Core\Security::e($headerTitle) ?>">
<meta name="apple-mobile-web-app-capable" content="yes">
<meta name="apple-mobile-web-app-title" content="<?= \Inklet\Core\Security::e(mb_substr($headerTitle, 0, 12)) ?>">
<meta name="mobile-web-app-capable" content="yes">
<meta name="theme-color" content="<?= \Inklet\Core\Security::e($palette['accent']) ?>">
<?php if ($canonicalUrl !== null): ?><link rel="canonical" href="<?= \Inklet\Core\Security::e($canonicalUrl) ?>"><?php endif; ?>
<meta name="robots" content="<?= \Inklet\Core\Security::e($robotsContent) ?>">
<meta name="description" content="<?= \Inklet\Core\Security::e(mb_substr($metaDescription, 0, 160)) ?>">
<?php if ($canonicalUrl !== null): ?>
<meta property="og:type" content="<?= $name === 'post' ? 'article' : 'website' ?>">
<meta property="og:site_name" content="<?= \Inklet\Core\Security::e($siteName) ?>">
<meta property="og:title" content="<?= \Inklet\Core\Security::e($pageTitle) ?>">
<meta property="og:description" content="<?= \Inklet\Core\Security::e(mb_substr($metaDescription, 0, 300)) ?>">
<meta property="og:url" content="<?= \Inklet\Core\Security::e($canonicalUrl) ?>">
<meta property="og:image" content="<?= \Inklet\Core\Security::e($ogImageUrl) ?>">
<meta property="og:image:alt" content="<?= \Inklet\Core\Security::e($ogImageAlt) ?>">
<?php if ($ogImageType !== null): ?><meta property="og:image:type" content="<?= $ogImageType ?>"><?php endif; ?>
<?php if ($name === 'post' && (int)($post['published_at'] ?? 0) > 0): ?>
<meta property="article:published_time" content="<?= gmdate(DATE_ATOM, (int)$post['published_at']) ?>">
<?php endif; ?>
<?php if ($name === 'post' && (int)($post['updated_at'] ?? 0) > 0): ?>
<meta property="article:modified_time" content="<?= gmdate(DATE_ATOM, (int)$post['updated_at']) ?>">
<?php endif; ?>
<meta name="twitter:card" content="summary_large_image">
<meta name="twitter:title" content="<?= \Inklet\Core\Security::e($pageTitle) ?>">
<meta name="twitter:description" content="<?= \Inklet\Core\Security::e(mb_substr($metaDescription, 0, 300)) ?>">
<meta name="twitter:image" content="<?= \Inklet\Core\Security::e($ogImageUrl) ?>">
<meta name="twitter:image:alt" content="<?= \Inklet\Core\Security::e($ogImageAlt) ?>">
<?php if ($structuredDataJson !== null): ?><script type="application/ld+json"><?= $structuredDataJson ?></script><?php endif; ?>
<?php endif; ?>
<style>
<?php foreach (\Inklet\Services\BlogFonts::assets() as $font): ?>@font-face{font-family:<?= json_encode($font['family'], JSON_THROW_ON_ERROR) ?>;src:url("/assets/fonts/<?= \Inklet\Core\Security::e($font['file']) ?>") format("<?= str_ends_with($font['file'], '.woff2') ? 'woff2' : 'truetype' ?>");font-style:normal;font-weight:400;font-display:swap}<?php endforeach; ?>
:root{--accent:<?= \Inklet\Core\Security::e($palette['accent']) ?>;--background:<?= \Inklet\Core\Security::e($palette['background']) ?>;--text:<?= \Inklet\Core\Security::e($palette['text']) ?>;--button-text:<?= $palette['text'] === '#e8e5df' ? '#171918' : '#fff' ?>;--surface:color-mix(in srgb,var(--background) 94%,var(--text));--border:color-mix(in srgb,var(--text) 24%,transparent);font-family:<?= $usesBlogDesign ? 'ui-serif,Georgia,serif' : '"Inklet SF Pro",Arial,sans-serif' ?>;color:var(--text);background:var(--background);line-height:1.7;color-scheme:light<?php if ($usesBlogDesign): ?>;--blog-title-font:<?= $blogTitleFont ?>;--blog-article-font:<?= $blogArticleFont ?>;--blog-code-font:<?= $blogCodeFont ?><?php endif; ?>}
</style>
<link rel="stylesheet" href="/assets/css/layout.css?v=<?= (int)filemtime(__DIR__ . '/../public/assets/css/layout.css') ?>">
<?php if ($name === 'editor'): ?>
<link rel="stylesheet" href="/assets/css/editor.css?v=<?= (int)filemtime(__DIR__ . '/../public/assets/css/editor.css') ?>">
<?php endif; ?>
<?= $head_code ?? '' ?>
<style id="admin-custom-css"><?= setting('admin_css', '') ?></style>
<?php if ($usesBlogDesign && !empty($blog['id'])
    && \Inklet\Services\BlogEntitlements::canUseCustomCss(
        \Inklet\Core\Database::connection(),
        (int)$blog['id']
    ) && trim((string)($blog['custom_css'] ?? '')) !== ''): ?>
<style id="blog-custom-css"><?= \Inklet\Services\BlogCustomCss::scope((string)$blog['custom_css']) ?></style>
<?php endif; ?>
<?= setting('admin_head_code', '') ?>
<link rel="alternate" type="application/rss+xml" title="<?= \Inklet\Core\Security::e(setting('service_name', 'Inklet')) ?> RSS" href="<?= \Inklet\Core\Security::e($siteUrl . $rssPath) ?>">
<link rel="alternate" type="application/atom+xml" title="<?= \Inklet\Core\Security::e(setting('service_name', 'Inklet')) ?> Atom" href="<?= \Inklet\Core\Security::e($siteUrl . '/atom.xml') ?>">
<svg width="0" height="0" style="position:absolute;pointer-events:none" aria-hidden="true">
  <defs>
    <filter id="fineliner-edge" x="-5%" y="-5%" width="110%" height="110%">
      <feTurbulence type="fractalNoise" baseFrequency="0.035" numOctaves="2" seed="4" result="noise"/>
      <feDisplacementMap in="SourceGraphic" in2="noise" scale="1.6" xChannelSelector="R" yChannelSelector="G"/>
    </filter>
  </defs>
</svg>
<link rel="stylesheet" href="/assets/css/toasts.css?v=<?= (int)filemtime(__DIR__ . '/../public/assets/css/toasts.css') ?>">
</head><body<?= $name === 'editor' ? ' class="editor-page"' : ($name === 'dashboard' ? ' class="dashboard-page"' : '') ?>>
<div id="toast-stack" class="toast-stack" role="region" aria-label="Notifications" aria-live="polite"></div>
<?php if ($blogVisibilityToast !== null): ?><p class="sr-only" data-toast="<?= \Inklet\Core\Security::e($blogVisibilityToast['type']) ?>"><?= \Inklet\Core\Security::e($blogVisibilityToast['message']) ?></p><?php endif; ?>
<header>
    <a href="<?= \Inklet\Core\Security::e($brandUrl) ?>" class="site-brand"><img src="<?= \Inklet\Core\Security::e($headerLogoUrl) ?>" alt="" width="<?= $headerLogoWidth ?>" height="<?= $headerLogoHeight ?>" decoding="async" fetchpriority="high" style="max-width:3rem;max-height:2.5rem;object-fit:contain;vertical-align:middle"> <strong><?= \Inklet\Core\Security::e($headerTitle) ?></strong><?php if ($showVerifiedBlogBadge): ?><img class="verified-blog-badge" src="/assets/svg/verified-writing-badge.svg" alt="Verified blog" title="Verified blog"><?php endif; ?></a>
    <nav>
        <?php if (empty($setup)): ?>
            <?php if (!empty($_SESSION['user_id'])): ?>
                <a href="/dashboard" aria-label="Dashboard" title="Dashboard"><span class="dashboard-link__icon" aria-hidden="true"></span></a><a href="/messages" class="community-messages-link" aria-label="<?= $communityUnreadCount > 0 ? 'Messages, ' . $communityUnreadCount . ' unread' : 'Messages' ?>" title="<?= $communityUnreadCount > 0 ? $communityUnreadCount . ' unread' : 'Messages' ?>"><span class="community-messages-link__icon" aria-hidden="true"></span><span class="community-nav-badge" data-unread-count aria-hidden="true" <?= $communityUnreadCount > 0 ? '' : 'hidden' ?>><?= $communityUnreadCount > 99 ? '99+' : $communityUnreadCount ?></span></a><a href="/settings" aria-label="Settings" title="Settings"><span class="settings-link__icon" aria-hidden="true"></a>
            <?php else: ?>
                <a href="/login">Log in</a><?php if (registration_allowed()): ?><a href="/register">Register</a><?php endif; ?>
            <?php endif; ?>
            
            <details class="language-picker">
                <summary aria-label="<?= \Inklet\Core\Security::e(translate('Language')) ?>" title="<?= \Inklet\Core\Security::e(translate('Language')) ?>">
                    <svg aria-hidden="true" focusable="false" viewBox="0 0 576 512"><path fill="currentColor" d="M144 0c8.8 0 16 7.2 16 16l0 80 176 0c8.8 0 16 7.2 16 16s-7.2 16-16 16l-21.4 0-15.7 36.6c-22 51.3-55.2 96.6-96.7 132.7 14 9.5 28.8 18.1 44.2 25.5l.1 0 70.6 34.1 84.3-187.4c2.6-5.7 8.3-9.4 14.6-9.4s12 3.7 14.6 9.4l144 320c3.6 8.1 0 17.5-8 21.2s-17.5 0-21.2-8l-39-86.6-180.9 0-39 86.6c-3.6 8.1-13.1 11.7-21.2 8s-11.7-13.1-8-21.2l46.5-103.4-71.4-34.4 0 0c-19.9-9.5-38.9-20.8-56.6-33.6-17.7 12.8-36.6 24-56.6 33.6L54.9 382.4c-8 3.8-17.5 .4-21.3-7.5s-.4-17.5 7.5-21.3l64.5-30.9c15.5-7.4 30.2-15.9 44.2-25.5-31.7-27.6-58.6-60.5-79.3-97.4-4.3-7.7-1.6-17.5 6.1-21.8s17.5-1.6 21.8 6.1c20 35.7 46.4 67.3 77.6 93.3 40.3-33.7 72.5-76.6 93.5-125.5l10.3-24-263.7 0c-8.8 0-16-7.2-16-16S7.2 96 16 96l112 0 0-80c0-8.8 7.2-16 16-16zM492.1 384L416 215 340 384 492.1 384z"/></svg>
                </summary>
                <div class="language-picker__menu">
                    <label for="language-choice"><?= \Inklet\Core\Security::e(translate('Language')) ?></label>
                    <select id="language-choice" data-language-selector aria-label="<?= \Inklet\Core\Security::e(translate('Language')) ?>">
                    <?php foreach (available_languages() as $languageCode => $languageCatalog): ?>
                        <option value="<?= \Inklet\Core\Security::e($languageCode) ?>"<?= $pageLanguage === $languageCode ? ' selected' : '' ?>><?= \Inklet\Core\Security::e($languageCatalog['label']) ?></option>
                    <?php endforeach; ?>
                    </select>
                </div>
            </details>
            <a href="<?= \Inklet\Core\Security::e($rssPath) ?>">RSS</a><a href="/atom.xml">Atom</a>
            
        <?php endif; ?>
    </nav>
</header>
<?php if ($name === 'post'): ?>
<div id="reading-progress" class="reading-progress" role="progressbar" aria-label="Reading progress" aria-valuemin="0" aria-valuemax="100" aria-valuenow="0" style="--reading-accent:<?= \Inklet\Core\Security::e($palette['accent']) ?>"><span></span></div>
<?php endif; ?>
<main><?php require __DIR__ . '/' . $name . '.php'; ?></main>
<footer>Published with <a href="https://codeberg.org/RonDevHub/Inklet" target="_blank" noreferrer noopener>Inklet</a> · <a href="/">Homepage</a> · <a href="/dokumentation">Writing Instructions</a> · <a href="<?= \Inklet\Core\Security::e($rssPath) ?>">RSS</a> · <a href="/atom.xml">Atom</a><?php foreach ($legalLinks as [$legalPath, $legalLabel]): ?> · <a href="<?= \Inklet\Core\Security::e($legalPath) ?>"><?= \Inklet\Core\Security::e($legalLabel) ?></a><?php endforeach; ?><br><b>Inklet</b> was created with a lot of ♥️ and care by <a href="https://rondev.de/" target="_blank" rel="noreferrer noopener">RonDev</a> · <a href="https://rondev.de/donate" target="_blank" rel="noreferrer noopener">Donate</a></footer>
<?= $footer_code ?? '' ?>
<?= setting('admin_footer_code', '') ?>
<script type="application/json" id="inklet-localization-data"><?= json_encode(
    language_translations(),
    JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP
        | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_THROW_ON_ERROR
) ?></script>
<script src="/assets/js/localization.js?v=<?= (int)filemtime(__DIR__ . '/../public/assets/js/localization.js') ?>" defer></script>
<?php if ($name === 'admin'): ?><script src="/assets/js/admin-tabs.js" defer></script><?php endif; ?>
<?php if (in_array($name, ['admin', 'account', 'blogs'], true)): ?><script src="/assets/js/confirm-dialog.js" defer></script><?php endif; ?>
<?php if ($name === 'editor'): ?><script src="/assets/js/editor.js?v=<?= (int)filemtime(__DIR__ . '/../public/assets/js/editor.js') ?>" defer></script><?php endif; ?>
<?php if ($name === 'blog_settings'): ?><script src="/assets/js/blog-settings.js?v=<?= (int)filemtime(__DIR__ . '/../public/assets/js/blog-settings.js') ?>" defer></script><?php endif; ?>
<?php if ($name === 'dashboard'): ?><script src="/assets/js/dashboard.js" defer></script><?php endif; ?>
<?php if (in_array($name, ['login', 'security'], true)): ?><script src="/assets/js/passkeys.js?v=<?= (int)filemtime(__DIR__ . '/../public/assets/js/passkeys.js') ?>" defer></script><?php endif; ?>
<?php if (!empty($_SESSION['user_id'])): ?><script src="/assets/js/community-nav.js?v=<?= (int)filemtime(__DIR__ . '/../public/assets/js/community-nav.js') ?>" defer></script><?php endif; ?>
<?php if (in_array($name, ['blog', 'home'], true)
    || ($name === 'error' && in_array($errorKind ?? '', ['empty-blog', 'empty-instance'], true))): ?><script src="/assets/js/blog-live.js" defer></script><?php endif; ?>
<?php if ($name === 'post'): ?><script src="/assets/js/reading-progress.js" defer></script><?php if (!empty($reactionsEnabled) && empty($isDraftPreview)): ?><script src="/assets/js/reactions.js?v=<?= (int)filemtime(__DIR__ . '/../public/assets/js/reactions.js') ?>" defer></script><?php endif; ?><?php if (!empty($reportEnabled) && empty($isDraftPreview)): ?><script src="/assets/js/post-report.js?v=<?= (int)filemtime(__DIR__ . '/../public/assets/js/post-report.js') ?>" defer></script><?php endif; ?><?php endif; ?>
<script src="/assets/js/toasts.js?v=<?= (int)filemtime(__DIR__ . '/../public/assets/js/toasts.js') ?>" defer></script>
</body></html>
