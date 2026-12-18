<?php
declare(strict_types=1);
$siteUrl = rtrim((string)\Inklet\Core\App::config('url'), '/');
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
<html lang="en" data-design="<?= !$usesBlogDesign ? 'instance' : ($usesSystemBlogTheme ? 'system' : 'blog') ?>"<?= $usesBlogDesign ? ' data-blog-style="' . \Inklet\Core\Security::e($blogVisualTheme) . '"' : '' ?>>
<head>
<meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1">
<title><?= \Inklet\Core\Security::e($pageTitle) ?></title>
<meta name="color-scheme" content="light dark">
<link rel="icon" href="<?= \Inklet\Core\Security::e($blogFavicon === null ? '/assets/favicon.svg' : '/media/' . $blogFavicon) ?>"<?= $blogFavicon === null ? ' type="image/svg+xml"' : ' type="image/png"' ?>>
<?php if ($headerLogo !== null): ?><link rel="preload" as="image" href="<?= \Inklet\Core\Security::e($headerLogoUrl) ?>" fetchpriority="high"><?php endif; ?>
<?php if ($showVerifiedBlogBadge): ?><link rel="preload" as="image" href="/assets/verified-writing-badge.svg" fetchpriority="high"><?php endif; ?>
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
:root{--accent:<?= \Inklet\Core\Security::e($palette['accent']) ?>;--background:<?= \Inklet\Core\Security::e($palette['background']) ?>;--text:<?= \Inklet\Core\Security::e($palette['text']) ?>;--button-text:<?= $palette['text'] === '#e8e5df' ? '#171918' : '#fff' ?>;--surface:color-mix(in srgb,var(--background) 94%,var(--text));--border:color-mix(in srgb,var(--text) 24%,transparent);font-family:<?= $usesBlogDesign ? 'ui-serif,Georgia,serif' : '"Inklet SF Pro",Arial,sans-serif' ?>;color:var(--text);background:var(--background);line-height:1.7;color-scheme:light<?php if ($usesBlogDesign): ?>;--blog-title-font:<?= $blogTitleFont ?>;--blog-article-font:<?= $blogArticleFont ?>;--blog-code-font:<?= $blogCodeFont ?><?php endif; ?>}*{box-sizing:border-box}body{margin:0;font-family:var(--blog-article-font,inherit)}a{color:var(--accent);text-decoration-thickness:1px;text-underline-offset:3px}header,main,footer{max-width:760px;margin:auto;padding:1.25rem}header{display:flex;justify-content:space-between;border-bottom:1px solid var(--border)}header a{text-decoration:none}h1,h2,h3,h4,h5,h6,.site-brand strong{font-family:var(--blog-title-font,inherit);line-height:1.2}h1{font-size:clamp(2rem,6vw,3rem)}article{margin:2.5rem 0}input,textarea,select{width:100%;padding:.75rem;border:1px solid var(--border);border-radius:5px;background:transparent;color:inherit;font:inherit;margin:.25rem 0 1rem}textarea{min-height:320px}button,.button{border:0;border-radius:5px;background:var(--accent);color:var(--button-text);padding:.7rem 1rem;font:inherit;cursor:pointer}small,.muted{color:color-mix(in srgb,var(--text) 62%,var(--background))}nav{display:flex;gap:1rem;align-items:center;flex-wrap:wrap}pre,code{font-family:var(--blog-code-font,ui-monospace,monospace)}pre{overflow:auto;background:var(--surface);padding:1rem}.error{color:#a22}.post-body img,.post-body audio{max-width:100%}.post-body{overflow-wrap:anywhere}footer{border-top:1px solid var(--border);margin-top:4rem;color:color-mix(in srgb,var(--text) 62%,var(--background))}.reading-progress{position:fixed;inset:0 0 auto;height:3px;z-index:9999;background:rgba(128,128,128,.25);pointer-events:none}.reading-progress>span{display:block;width:0;height:100%;background:var(--reading-accent);transition:width .1s linear}@media(prefers-reduced-motion:reduce){.reading-progress>span{transition:none}}.admin-tabs{display:flex;gap:.5rem;flex-wrap:wrap;margin:1.5rem 0}.admin-tabs button[aria-selected="true"]{outline:2px solid currentColor}.admin-tab-panel[hidden]{display:none}.admin-disabled{opacity:.5}.editor-grid{display:grid;grid-template-columns:1fr 1fr;gap:1rem}.editor-grid textarea{min-height:28rem}.editor-grid section{min-width:0}.editor-grid #editor-preview{border:1px solid var(--border);border-radius:5px;padding:1rem;min-height:28rem;overflow-wrap:anywhere}
.active-blog-panel{display:grid;grid-template-columns:minmax(0,1fr) minmax(12rem,18rem) auto;align-items:center;gap:.65rem;margin:.55rem 0;padding:.55rem .75rem;border:1px solid color-mix(in srgb,var(--accent) 25%,var(--border));border-radius:10px;background:color-mix(in srgb,var(--accent) 5%,var(--background))}
.active-blog-panel__current{min-width:0}
.active-blog-panel__eyebrow{margin:0;color:var(--accent);font-size:.72rem;font-weight:750;letter-spacing:.1em;text-transform:uppercase}
.active-blog-panel h2{margin:.05rem 0 0;overflow:hidden;font-size:1rem;text-overflow:ellipsis;white-space:nowrap}
.active-blog-switcher{min-width:0;margin:0}
.active-blog-switcher>div{display:grid;grid-template-columns:minmax(0,1fr) auto;gap:.35rem}
.active-blog-switcher select{min-width:0;margin:0;padding:.4rem .55rem}
.active-blog-switcher button{padding:.4rem .6rem}
.active-blog-panel__manage{display:flex;align-items:center;gap:.45rem;padding:.5rem .7rem;white-space:nowrap}
.active-blog-panel__manage span{padding:.1rem .42rem;border-radius:999px;background:#ffffff30;font-size:.75rem}
.blog-manager-summary{display:flex;align-items:center;gap:.75rem;flex-wrap:wrap;margin:1rem 0;padding:.9rem 1rem;border:1px solid var(--border);border-radius:12px;background:color-mix(in srgb,var(--text) 2%,var(--background));color:color-mix(in srgb,var(--text) 70%,var(--background))}
.blog-manager-summary__count{padding:.25rem .7rem;border-radius:999px;background:color-mix(in srgb,var(--accent) 12%,var(--background));color:var(--accent);font-weight:750}
.blog-manager-grid{display:grid;grid-template-columns:repeat(auto-fit,minmax(min(100%,19rem),1fr));gap:1rem;margin:1rem 0}
.blog-manager-card{min-width:0;padding:1.1rem;border:1px solid var(--border);border-radius:14px;background:color-mix(in srgb,var(--text) 2%,var(--background));box-shadow:0 5px 18px color-mix(in srgb,var(--text) 5%,transparent)}
.blog-manager-card--active{border-color:color-mix(in srgb,var(--accent) 55%,var(--border));box-shadow:0 0 0 2px color-mix(in srgb,var(--accent) 12%,transparent),0 5px 18px color-mix(in srgb,var(--text) 5%,transparent)}
.blog-manager-card__top{display:flex;align-items:center;justify-content:space-between;gap:.6rem;min-height:2.6rem}
.blog-manager-card__mark{display:grid;place-items:center;width:2.6rem;height:2.6rem;border-radius:12px;background:color-mix(in srgb,var(--accent) 14%,var(--background));color:var(--accent);font-size:1.2rem;font-weight:800}
.blog-manager-card h2{margin:.8rem 0 .1rem;font-size:1.35rem}
.blog-manager-card__url{display:block;overflow-wrap:anywhere;font-size:.86rem}
.blog-manager-card__stats{margin:.65rem 0;color:color-mix(in srgb,var(--text) 65%,var(--background));font-size:.84rem}
.blog-manager-card__actions{display:flex;flex-wrap:wrap;gap:.45rem;margin-top:1rem}
.blog-manager-card__actions form{margin:0}
.blog-manager-card__actions .button,.blog-manager-card__actions button{display:inline-flex;align-items:center;min-height:2.5rem;padding:.5rem .7rem;font-size:.84rem;text-decoration:none}
.blog-manager-card__secondary{border:1px solid var(--border);background:transparent;color:inherit}
.blog-manager-create{max-width:38rem}
.blog-manager-create form{margin:0}
@media(max-width:720px){.active-blog-panel{grid-template-columns:minmax(0,1fr) auto}.active-blog-switcher{grid-column:1/-1;grid-row:2}.active-blog-panel__manage{grid-column:2;grid-row:1}}
@media(max-width:420px){.active-blog-panel{grid-template-columns:1fr}.active-blog-panel__manage{grid-column:1;grid-row:auto;justify-content:center}.active-blog-switcher{grid-column:1;grid-row:auto}}
.blog-search,.search-form{max-width:42rem;margin:1.5rem 0;padding:1.15rem 1.25rem;border:1px solid color-mix(in srgb,var(--accent) 22%,var(--border));border-radius:16px;background:color-mix(in srgb,var(--accent) 4%,var(--background));box-shadow:0 8px 26px color-mix(in srgb,var(--text) 6%,transparent)}
.blog-search>label,.search-form>label{display:block;margin:0 0 .45rem;font-size:.88rem;font-weight:700;letter-spacing:.015em}
.blog-search__controls,.search-form__controls{display:grid;grid-template-columns:minmax(0,1fr) auto;gap:.55rem;align-items:center}
.blog-search input,.search-form input{min-width:0;margin:0;padding:.75rem .9rem;border-color:color-mix(in srgb,var(--text) 18%,transparent);border-radius:10px;background:var(--background)}
.blog-search input:focus,.search-form input:focus{border-color:var(--accent);outline:3px solid color-mix(in srgb,var(--accent) 18%,transparent);outline-offset:1px}
.blog-search button,.search-form button{display:inline-flex;align-items:center;justify-content:center;gap:.35rem;min-height:2.9rem;padding:.65rem 1rem;border-radius:10px;font-weight:700}
.blog-search button span,.search-form button span{font-size:1.35rem;line-height:1}
.search-page{max-width:44rem;margin:1.5rem auto 3rem}
.search-page__eyebrow{margin:0;color:var(--accent);font-size:.78rem;font-weight:750;letter-spacing:.12em;text-transform:uppercase}
.search-page>h1{margin:.25rem 0 .1rem}
.search-page__back{margin:.35rem 0 1.2rem;font-size:.9rem}
.search-page__back a{text-decoration:none}
.search-page .search-form{max-width:none;margin:1.3rem 0 2rem;padding:1.2rem 1.3rem}
.search-results__heading{display:flex;align-items:center;justify-content:space-between;gap:1rem;margin:0 0 .6rem;padding-bottom:.65rem;border-bottom:1px solid var(--border)}
.search-results__heading h2{margin:0;font-size:1.25rem}
.search-results__heading>span{padding:.2rem .65rem;border:1px solid var(--border);border-radius:999px;font-size:.82rem;font-weight:650}
.search-result{margin:0;padding:1.2rem .15rem 1.35rem;border-bottom:1px solid var(--border)}
.search-result__meta{display:flex;align-items:center;gap:.45rem;flex-wrap:wrap;font-size:.82rem}
.search-result__meta a{text-decoration:none;font-weight:700}
.search-result h3{margin:.35rem 0 .45rem;font-size:1.35rem}
.search-result h3 a{text-decoration:none}
.search-result h3 a:hover,.search-page__back a:hover{text-decoration:underline;text-decoration-color:var(--accent);text-underline-offset:4px}
.search-result .post-body{font-size:.96rem;line-height:1.65}
.search-result .post-body p{margin:.35rem 0}
.search-result>p a{font-weight:650}
.search-hint{margin:1rem .2rem;color:color-mix(in srgb,var(--text) 68%,var(--background))}
.search-empty{margin:1rem 0;padding:2rem 1.25rem;border:1px dashed color-mix(in srgb,var(--text) 22%,transparent);border-radius:14px;text-align:center;background:color-mix(in srgb,var(--text) 2%,var(--background))}
.search-empty__icon{display:grid;place-items:center;width:2.7rem;height:2.7rem;margin:0 auto .65rem;border-radius:50%;background:color-mix(in srgb,var(--accent) 12%,var(--background));color:var(--accent);font-size:1.65rem}
.search-empty h3{margin:.25rem 0;font-size:1.12rem}
.search-empty p{margin:.25rem 0;color:color-mix(in srgb,var(--text) 68%,var(--background))}
@media(max-width:520px){.blog-search,.search-form{padding:.9rem}.blog-search__controls,.search-form__controls{grid-template-columns:1fr}.blog-search button,.search-form button{width:100%}.search-result{padding-block:1rem}.search-result h3{font-size:1.2rem}}
html[data-blog-style="paper"] main{border-radius:12px;background-image:radial-gradient(color-mix(in srgb,var(--text) 7%,transparent) .45px,transparent .7px);background-size:5px 5px}
html[data-blog-style="notebook"] main{border-inline-start:2px solid color-mix(in srgb,var(--accent) 30%,transparent);background-image:repeating-linear-gradient(to bottom,transparent 0,transparent calc(1.7rem - 1px),color-mix(in srgb,var(--accent) 12%,transparent) calc(1.7rem - 1px),color-mix(in srgb,var(--accent) 12%,transparent) 1.7rem)}
html[data-blog-style="glass"]{background-image:radial-gradient(ellipse at 12% 8%,color-mix(in srgb,var(--accent) 24%,transparent),transparent 38%),radial-gradient(ellipse at 88% 82%,color-mix(in srgb,var(--text) 10%,transparent),transparent 34%);background-attachment:fixed}
html[data-blog-style="glass"] header,html[data-blog-style="glass"] main,html[data-blog-style="glass"] footer{border:1px solid color-mix(in srgb,var(--text) 16%,transparent);border-radius:18px;background:color-mix(in srgb,var(--background) 80%,transparent);box-shadow:0 12px 36px rgba(0,0,0,.07);backdrop-filter:blur(16px);-webkit-backdrop-filter:blur(16px)}
html[data-blog-style="glass"] header{margin-top:1rem}
html[data-blog-style="glass"] main{margin:1rem auto}
html[data-blog-style="glass"] footer{margin-bottom:1rem}
html[data-blog-style="editorial"] main{max-width:820px}
html[data-blog-style="editorial"] main>h1{font-family:Georgia,"Times New Roman",serif;font-weight:500;letter-spacing:-.035em}
html[data-blog-style="editorial"] main>article{padding-top:1rem;border-top:1px solid color-mix(in srgb,var(--accent) 24%,transparent)}
html[data-blog-style="editorial"] main>article h1,html[data-blog-style="editorial"] main>article h2{font-family:Georgia,"Times New Roman",serif}
html[data-blog-style="linen"] body{background-image:repeating-linear-gradient(45deg,color-mix(in srgb,var(--text) 2%,transparent) 0 1px,transparent 1px 6px),repeating-linear-gradient(-45deg,color-mix(in srgb,var(--text) 2%,transparent) 0 1px,transparent 1px 6px);background-attachment:fixed}
html[data-blog-style="linen"] main{border-radius:12px;background-color:color-mix(in srgb,var(--background) 94%,var(--text))}
html[data-blog-style="focus"] main{max-width:680px}
html[data-blog-style="focus"] main>article{max-width:66ch;margin-inline:auto}
html[data-blog-style="focus"] .post-body{font-size:1.06rem;line-height:1.85}
.settings-navigation{display:grid;grid-template-columns:minmax(12rem,.8fr) minmax(0,2fr);gap:1rem;align-items:center;margin:1.2rem 0 1.6rem;padding:1rem 1.1rem;border:1px solid color-mix(in srgb,var(--accent) 24%,var(--border));border-radius:14px;background:linear-gradient(115deg,color-mix(in srgb,var(--accent) 9%,var(--background)),color-mix(in srgb,var(--text) 2%,var(--background)))}
.settings-navigation__intro strong{display:block;color:var(--accent);font-size:.77rem;letter-spacing:.08em;text-transform:uppercase}
.settings-navigation__intro p{margin:.25rem 0 0;color:color-mix(in srgb,var(--text) 68%,var(--background));font-size:.88rem;line-height:1.45}
.settings-navigation .settings-tabs{justify-content:flex-end;gap:.45rem;margin:0}
.settings-tabs a{display:inline-flex;align-items:center;justify-content:center;min-height:2.5rem;padding:.4rem .8rem;border:1px solid var(--border);border-radius:8px;color:inherit;text-decoration:none}
.settings-tabs button{display:inline-flex;align-items:center;min-height:2.5rem;padding:.4rem .8rem;border:1px solid var(--border);border-radius:8px;background:transparent;color:inherit;font:inherit;cursor:pointer}
.settings-tabs a[aria-current="page"],.settings-tabs button[aria-selected="true"]{border-color:color-mix(in srgb,var(--accent) 45%,transparent);background:color-mix(in srgb,var(--accent) 12%,transparent);color:var(--accent);font-weight:700;outline:none}
.settings-tabs a:focus-visible,.settings-tabs button:focus-visible{outline:2px solid var(--accent);outline-offset:2px}
.settings-intro{margin:-.6rem 0 1.2rem;color:color-mix(in srgb,var(--text) 68%,var(--background))}
.settings-card,.settings-panel,.admin-settings-group{border:1px solid color-mix(in srgb,var(--text) 14%,transparent);border-radius:12px;background:color-mix(in srgb,var(--text) 2%,var(--background));box-shadow:0 3px 12px rgba(0,0,0,.035)}
.settings-card{margin:.85rem 0;padding:1.15rem}
.settings-card__heading{margin-bottom:.8rem}
.settings-card__heading h2{margin:.1rem 0;font-size:1.3rem}
.settings-card__heading p{margin:.25rem 0 0;color:color-mix(in srgb,var(--text) 65%,var(--background));font-size:.9rem}
.settings-field-grid{display:grid;grid-template-columns:repeat(2,minmax(0,1fr));gap:0 1rem}
.settings-form{margin:0}
.settings-form-actions{display:flex;justify-content:flex-end;margin:1rem 0}
.settings-danger-zone{margin:2.5rem 0 1rem;padding:1.1rem;border:1px solid color-mix(in srgb,#a22 32%,var(--border));border-radius:14px;background:color-mix(in srgb,#a22 2%,var(--background))}
.settings-danger-zone__heading h2{margin:.1rem 0;font-size:1.35rem}
.settings-danger-zone__heading p{margin:.25rem 0 .8rem;color:color-mix(in srgb,var(--text) 65%,var(--background));font-size:.9rem}
.settings-danger-card h3{margin:.1rem 0 .35rem;font-size:1.05rem}
.settings-panel{margin:.8rem 0;padding:1.2rem}
.settings-panel>h2{margin:.1rem 0 .9rem;font-size:1.45rem}
.settings-panel>p{margin:.25rem 0 1rem}
.admin-settings-group{margin:1rem 0;padding:1rem}
.admin-settings-group>h3{margin:.1rem 0 .75rem;font-size:1.08rem}
.admin-settings-group>h3:not(:first-child){margin-top:1.2rem}
.admin-settings-group>form{margin:0}
.settings-status{display:inline-flex;align-items:center;gap:.45rem;padding:.28rem .7rem;border:1px solid;border-radius:999px;font-size:.86rem;font-weight:650}
.settings-status--ready{border-color:color-mix(in srgb,#26834a 34%,transparent);background:color-mix(in srgb,#26834a 10%,transparent);color:color-mix(in srgb,#176b38 80%,var(--text))}
.settings-status--pending{border-color:color-mix(in srgb,#c88716 38%,transparent);background:color-mix(in srgb,#c88716 12%,transparent);color:color-mix(in srgb,#7c510b 82%,var(--text))}
.blog-color-controls{display:grid;grid-template-columns:repeat(auto-fit,minmax(min(100%,15rem),1fr));gap:.7rem;margin:1rem 0}
.blog-font-controls{display:grid;grid-template-columns:repeat(auto-fit,minmax(min(100%,15rem),1fr));gap:.7rem;margin:1rem 0}
.blog-color-control{display:grid;grid-template-columns:minmax(0,1fr) auto;align-items:center;gap:.35rem .7rem;min-width:0;padding:.8rem;border:1px solid color-mix(in srgb,var(--text) 14%,transparent);border-radius:10px;background:color-mix(in srgb,var(--text) 2%,var(--background))}
.blog-font-control{display:grid;gap:.5rem;min-width:0;padding:.8rem;border:1px solid color-mix(in srgb,var(--text) 14%,transparent);border-radius:10px;background:color-mix(in srgb,var(--text) 2%,var(--background))}
.blog-font-control__copy{display:grid;gap:.12rem;min-width:0}
.blog-font-control__copy label{margin:0;font-weight:650}
.blog-font-control__copy small{font-size:.76rem}
.blog-font-control select{margin:0}
.blog-color-control__copy{display:grid;gap:.12rem;min-width:0}
.blog-color-control__copy label{margin:0;font-weight:650}
.blog-color-control__copy small{font-size:.76rem}
.blog-color-picker{flex:0 0 3.2rem;width:3.2rem!important;height:2.8rem;margin:0;padding:.22rem;border:1px solid var(--border);border-radius:9px;background:var(--background);cursor:pointer}
.blog-color-picker:focus-visible{outline:2px solid var(--accent);outline-offset:2px}
.blog-color-picker::-webkit-color-swatch-wrapper{padding:0}
.blog-color-picker::-webkit-color-swatch{border:0;border-radius:6px}
.blog-color-picker::-moz-color-swatch{border:0;border-radius:6px}
.blog-color-control>.toggle-option{grid-column:1/-1;margin:.2rem 0 0}
.blog-theme-preview{margin:1rem 0 0;padding:1rem;border:1px solid color-mix(in srgb,var(--text) 14%,transparent);border-radius:12px;background:color-mix(in srgb,var(--text) 2%,var(--background))}
.blog-theme-preview__heading{display:flex;align-items:center;justify-content:space-between;gap:.75rem;margin-bottom:.65rem}
.blog-theme-preview__heading>span{padding:.15rem .55rem;border:1px solid var(--border);border-radius:999px;font-size:.76rem}
.blog-theme-preview__surface{overflow:hidden;border:1px solid color-mix(in srgb,var(--preview-text,#252525) 18%,transparent);border-radius:10px;background:var(--preview-background,#faf9f6);color:var(--preview-text,#252525);transition:background-color .18s ease,color .18s ease}
@media(prefers-reduced-motion:reduce){.blog-theme-preview__surface{transition:none}}
.blog-theme-preview__topline{display:flex;align-items:center;gap:.45rem;padding:.55rem .8rem;border-bottom:1px solid color-mix(in srgb,var(--preview-text,#252525) 14%,transparent);font-size:.74rem;opacity:.76}
.blog-theme-preview__topline>span:first-child{width:.6rem;height:.6rem;border-radius:50%;background:var(--preview-accent,#315f56)}
.blog-theme-preview__content{max-width:34rem;margin:auto;padding:1.15rem}
.blog-theme-preview__content>small{color:var(--preview-accent,#315f56);font-size:.68rem;font-weight:700;letter-spacing:.08em}
.blog-theme-preview__content h3{margin:.4rem 0;font-family:var(--preview-title-font,Georgia,serif);font-size:1.4rem;line-height:1.25}
.blog-theme-preview__content p{margin:.45rem 0 .7rem;font-family:var(--preview-article-font,Georgia,serif);opacity:.78}
.blog-theme-preview__content pre{margin:.5rem 0;padding:.5rem .65rem;border:1px solid color-mix(in srgb,var(--preview-text,#252525) 18%,transparent);background:color-mix(in srgb,var(--preview-text,#252525) 8%,var(--preview-background,#faf9f6));color:var(--preview-text,#252525);font-size:.85rem}
.blog-theme-preview__content code{font-family:var(--preview-code-font,ui-monospace,monospace)}
.post-body pre{font-size:.9em;line-height:1.55}
.post-body code{padding:.12em .32em;border-radius:.3em;background:color-mix(in srgb,var(--text) 9%,var(--background));font-size:.9em}
.post-body pre code{padding:0;border-radius:0;background:transparent;font-size:inherit}
.blog-theme-preview__link{display:inline-block;padding-bottom:.1rem;border-bottom:1px solid var(--preview-accent,#315f56);color:var(--preview-accent,#315f56);font-weight:650}
.blog-theme-preview__swatches{display:grid;grid-template-columns:repeat(auto-fit,minmax(9rem,1fr));gap:.45rem .8rem;margin-top:.75rem}
.blog-theme-preview__swatches>span{display:flex;align-items:center;gap:.4rem;min-width:0;font-size:.76rem}
.blog-theme-preview__swatches i{width:.85rem;height:.85rem;flex:none;border:1px solid color-mix(in srgb,var(--text) 24%,transparent);border-radius:50%}
.blog-theme-preview__swatches code{margin-left:auto;font-size:.68rem;opacity:.72}
.toggle-option{display:flex;align-items:center;gap:.7rem;width:fit-content;max-width:100%;margin:.45rem 0 1rem;cursor:pointer}
.toggle-switch{appearance:none;flex:0 0 auto;width:2.65rem!important;height:1.5rem;margin:0;padding:0;border:1px solid color-mix(in srgb,var(--text) 22%,transparent);border-radius:999px;background-color:color-mix(in srgb,var(--text) 18%,var(--background));background-image:radial-gradient(circle,#fff 62%,transparent 67%);background-repeat:no-repeat;background-size:1.12rem 1.12rem;background-position:.16rem center;cursor:pointer;transition:background-color .16s ease,background-position .16s ease,border-color .16s ease}
.toggle-switch:checked{border-color:var(--accent);background-color:var(--accent);background-position:calc(100% - .16rem) center}
.toggle-switch:focus-visible{outline:2px solid var(--accent);outline-offset:3px}
.toggle-switch:disabled{cursor:not-allowed;opacity:.55}
input[type=file]{display:block;width:100%;margin:.5rem 0 1.1rem;padding:.65rem;border:1px dashed color-mix(in srgb,var(--text) 26%,transparent);border-radius:10px;background:color-mix(in srgb,var(--text) 2%,var(--background));color:inherit;font:inherit;font-size:.92rem;cursor:pointer}
input[type=file]:hover{border-color:var(--accent)}
input[type=file]:focus-visible{outline:2px solid var(--accent);outline-offset:2px}
input[type=file]::file-selector-button{margin-right:.75rem;padding:.42rem .75rem;border:1px solid var(--border);border-radius:7px;background:var(--background);color:inherit;font:inherit;font-weight:650;cursor:pointer}
.settings-image-preview{position:relative;display:inline-flex;align-items:center;justify-content:center;max-width:100%;margin:.5rem 0 1rem;padding:.25rem;overflow:hidden;border:1px solid var(--border);border-radius:10px;background:color-mix(in srgb,var(--text) 2%,var(--background))}
.settings-image-preview>img{display:block;max-width:100%;max-height:12rem;object-fit:contain;border-radius:7px;transition:opacity .15s ease,filter .15s ease}
.settings-image-delete-input{position:absolute;width:1px;height:1px;margin:-1px;padding:0;overflow:hidden;clip:rect(0,0,0,0);white-space:nowrap;border:0}
.settings-image-delete-badge{position:absolute;top:.5rem;right:.5rem;display:inline-flex;align-items:center;justify-content:center;width:2.25rem;height:2.25rem;border-radius:50%;background:#a62323;color:#fff;cursor:pointer}
.settings-image-delete-badge svg{width:1rem;height:1rem;pointer-events:none}
.settings-image-delete-input:focus-visible~.settings-image-delete-badge{outline:2px solid var(--accent);outline-offset:2px}
.settings-image-delete-input:checked~img{opacity:.35;filter:grayscale(1)}
.settings-image-delete-input:checked~.settings-image-delete-badge{background:#555}
.settings-image-remove-status{position:absolute;bottom:.5rem;left:.5rem;display:none;padding:.22rem .5rem;border-radius:6px;background:#000b;color:#fff;font-size:.75rem;line-height:1.4;pointer-events:none}
.settings-image-delete-input:checked~.settings-image-remove-status{display:block}
.settings-secondary-action{margin:1rem 0}
.settings-secondary-action form{margin:0}
.settings-secondary-actions{display:flex;flex-wrap:wrap;gap:.55rem;margin-top:.75rem}
.settings-secondary-actions form{margin:0}
.admin-user-card{margin:.7rem 0;padding:.85rem 1rem;border:1px solid var(--border);border-radius:10px;background:color-mix(in srgb,var(--text) 2%,var(--background))}
.admin-user-card summary{font-weight:650;cursor:pointer}
.admin-user-card[open] summary{margin-bottom:.65rem}
.danger-button{background:#a22;color:#fff}
.destructive-actions{margin-top:3rem;padding:1rem;border:1px solid color-mix(in srgb,#a22 45%,var(--border));border-radius:8px}
.settings-danger-zone .settings-danger-card{margin:.8rem 0 0;padding:1rem;border-color:color-mix(in srgb,#a22 28%,var(--border));background:color-mix(in srgb,var(--background) 94%,#a22)}
.settings-disclosure{padding:.95rem 1.1rem}
.settings-disclosure>summary{font-weight:650;cursor:pointer}
.settings-disclosure[open]>summary{margin-bottom:.75rem}
.settings-disclosure>form{margin:.75rem 0 0}
.settings-list{margin:1.75rem 0}
.settings-list>h2{margin:.1rem 0 .75rem;font-size:1.4rem}
.settings-empty{padding:1rem;border:1px dashed color-mix(in srgb,var(--text) 20%,transparent);border-radius:10px}
.settings-publication{display:grid;gap:.1rem;margin:.75rem 0}
.settings-publication__meta{color:color-mix(in srgb,var(--text) 65%,var(--background))}
.settings-security-grid{display:grid;grid-template-columns:repeat(auto-fit,minmax(min(100%,17rem),1fr));gap:.8rem}
.settings-subcard{min-width:0;padding:.9rem;border:1px solid color-mix(in srgb,var(--text) 14%,transparent);border-radius:10px}
.settings-subcard h3{margin:.1rem 0 .65rem;font-size:1.05rem}
.settings-recovery-card ul{display:grid;grid-template-columns:repeat(auto-fit,minmax(12rem,1fr));gap:.5rem;list-style:none;padding:0}
.settings-recovery-card li{padding:.45rem .65rem;border:1px solid color-mix(in srgb,var(--text) 14%,transparent);border-radius:7px}
.settings-security-uri code{overflow-wrap:anywhere}
.confirm-dialog{width:min(34rem,calc(100vw - 2rem));max-height:calc(100vh - 2rem);max-height:calc(100dvh - 2rem);overflow:auto;padding:1.5rem;border:1px solid var(--border);border-radius:12px;background:var(--background);color:var(--text);box-shadow:0 16px 48px #0005}
.confirm-dialog--fallback-open{position:fixed;inset:0;margin:auto;z-index:1000;box-shadow:0 0 0 100vmax #0009,0 16px 48px #0005}
.confirm-dialog::backdrop{background:#0009}
.confirm-dialog form{margin:0}
.confirm-dialog-actions{display:flex;justify-content:flex-end;gap:.75rem;flex-wrap:wrap;margin-top:1.25rem}
.error-page{display:grid;grid-template-columns:minmax(12rem,.8fr) minmax(0,1.2fr);align-items:center;gap:clamp(1.5rem,5vw,4rem);max-width:62rem;min-height:clamp(25rem,60vh,38rem);margin:1rem auto;padding:clamp(1rem,4vw,2.5rem)}
.error-page__copy{max-width:34rem}
.error-page__code{margin:0 0 .45rem;color:var(--accent);font-size:.78rem;font-weight:750;letter-spacing:.14em}
.error-page__copy h1{margin:.1rem 0 .65rem;font-size:clamp(2rem,4vw,3.2rem);line-height:1.08;letter-spacing:-.035em}
.error-page__copy>p:not(.error-page__code){max-width:42ch;color:color-mix(in srgb,var(--text) 72%,var(--background));line-height:1.7}
.error-page__actions{display:flex;align-items:center;flex-wrap:wrap;gap:.9rem;margin-top:1.5rem}
.error-page__actions>a:not(.button){color:var(--accent);font-weight:650}
.error-illustration{position:relative;display:grid;place-items:center;width:min(100%,18rem);aspect-ratio:1;margin:auto;color:var(--accent);isolation:isolate}
.error-illustration__orbit{position:absolute;inset:10%;border:1px dashed color-mix(in srgb,var(--accent) 35%,transparent);border-radius:50%;animation:inklet-error-orbit 28s linear infinite}
.error-illustration__object{position:relative;display:grid;align-content:center;justify-items:center;gap:.7rem;width:8rem;height:9.5rem;border:1px solid color-mix(in srgb,var(--accent) 38%,var(--border));border-radius:1rem;background:color-mix(in srgb,var(--accent) 8%,var(--background));box-shadow:0 1.4rem 3rem color-mix(in srgb,var(--accent) 13%,transparent);transform:rotate(-7deg);animation:inklet-error-float 5s ease-in-out infinite}
.error-illustration__object::before{position:absolute;top:-.5rem;right:-.5rem;width:1.65rem;height:1.65rem;border:1px solid color-mix(in srgb,var(--accent) 38%,var(--border));border-radius:.5rem;background:var(--background);content:""}
.error-illustration__object-mark{display:grid;place-items:center;min-height:2.2rem;color:var(--accent);font-size:.85rem;font-weight:800;letter-spacing:.08em}
.error-illustration__object-line{width:58%;height:.38rem;border-radius:999px;background:color-mix(in srgb,var(--accent) 22%,var(--background))}
.error-illustration__object-line:last-child{width:40%;margin-left:-18%}
.error-illustration__satellite{position:absolute;right:13%;bottom:18%;width:2.3rem;height:2.3rem;border:1px solid color-mix(in srgb,var(--accent) 36%,var(--border));border-radius:50%;background:color-mix(in srgb,var(--accent) 12%,var(--background));animation:inklet-error-float 4s ease-in-out -1.2s infinite}
.error-illustration__spark{position:absolute;width:.55rem;height:.55rem;border-radius:50%;background:var(--accent);opacity:.7;animation:inklet-error-twinkle 2.8s ease-in-out infinite}
.error-illustration__spark--one{top:17%;left:23%}
.error-illustration__spark--two{right:18%;top:30%;width:.35rem;height:.35rem;animation-delay:-1s}
.error-page[data-error-kind="post-not-found"] .error-illustration__object{clip-path:polygon(0 0,100% 0,100% 100%,78% 94%,58% 100%,38% 94%,18% 100%,0 94%)}
.error-page[data-error-kind="blog-not-found"] .error-illustration__object{width:10rem;height:7rem;border-radius:1rem;transform:rotate(0)}
.error-page[data-error-kind="blog-not-found"] .error-illustration__object::after{position:absolute;top:0;bottom:0;left:50%;width:1px;background:color-mix(in srgb,var(--accent) 28%,transparent);content:""}
.error-page[data-error-kind="no-blog"] .error-illustration__object{border-style:dashed;background:transparent;transform:rotate(0)}
.error-page[data-error-kind="empty-instance"] .error-illustration__object,.error-page[data-error-kind="empty-blog"] .error-illustration__object{border-style:dashed;background:color-mix(in srgb,var(--background) 94%,var(--accent));transform:rotate(0)}
.error-page[data-error-kind="forbidden"] .error-illustration__object{width:7.5rem;height:6.2rem;margin-top:2rem;border-radius:.9rem;transform:rotate(0)}
.error-page[data-error-kind="forbidden"] .error-illustration__object::before{top:-2rem;right:auto;width:3.2rem;height:3rem;border:4px solid color-mix(in srgb,var(--accent) 60%,var(--text));border-bottom:0;border-radius:2rem 2rem 0 0;background:transparent}
@keyframes inklet-error-float{0%,100%{translate:0 0}50%{translate:0 -.65rem}}
@keyframes inklet-error-orbit{to{rotate:1turn}}
@keyframes inklet-error-twinkle{0%,100%{scale:.75;opacity:.35}50%{scale:1.2;opacity:.9}}
@media(max-width:680px){.error-page{grid-template-columns:1fr;gap:1rem;min-height:0;padding:2rem 1rem 3rem;text-align:center}.error-illustration{width:min(60vw,14rem)}.error-page__copy{margin:auto}.error-page__actions{justify-content:center}}
@media(prefers-reduced-motion:reduce){.error-illustration__orbit,.error-illustration__object,.error-illustration__satellite,.error-illustration__spark{animation:none}}
html[data-design="instance"] cap-widget{--cap-background:#fff;--cap-color:#18181b;--cap-border-color:#18181b1f;--cap-checkbox-background:#18181b0d;--cap-spinner-color:#18181b;--cap-spinner-background-color:#18181b26;--cap-focus-ring:#3b82f6}
@media(prefers-color-scheme:dark){html[data-design="instance"],html[data-design="system"]{--accent:#a9d2bf;--background:#1b2223;--text:#e7eee9;--button-text:#273634;--surface:#252f31;--border:#536361;color-scheme:dark}html[data-design="instance"] cap-widget{--cap-background:#18181b;--cap-color:#f4f4f5;--cap-border-color:#ffffff1f;--cap-checkbox-background:#ffffff0d;--cap-spinner-color:#f4f4f5;--cap-spinner-background-color:#ffffff26;--cap-focus-ring:#60a5fa}}
.editor-grid.preview-hidden{grid-template-columns:1fr}
.post-body .footnotes{margin-top:2rem;padding-top:1rem;border-top:1px solid rgba(128,128,128,.35);font-size:.95rem}
.post-body .footnotes ol{padding-left:1.5rem}
.post-body .footnotes li{margin:.5rem 0}
.post-body .sources{margin-top:2rem;padding-top:1rem;border-top:1px solid rgba(128,128,128,.35);font-size:.95rem}
.post-body .sources h2{font-size:1.25rem}
.post-body .sources ol{padding-left:1.5rem}
.post-body .sources li{margin:.5rem 0}
.post-body .footnote-reference{white-space:nowrap}
.post-body .footnote-backref{margin-left:.25rem;text-decoration:none}
.post-body .source-reference{white-space:nowrap}
.post-body .source-backref{margin-left:.25rem;text-decoration:none}
.post-body .task-list-item{list-style:none}
.post-body .task-list-checkbox{width:auto;margin:0 .5rem 0 0;vertical-align:middle;accent-color:var(--accent);cursor:pointer}
.post-body .footnote-link-sidenote{display:none}
.post-body .footnote-sidenote{display:none}
@media(min-width:1280px){
    .post-body .footnotes.footnotes-margin{display:none}
    .post-body .footnote-reference.footnote-margin{position:relative;display:inline-block}
    .post-body .footnote-link-endnote{display:none}
    .post-body .footnote-link-sidenote{display:inline}
    .post-body .footnote-sidenote{display:block;position:absolute;z-index:1;top:-.5rem;left:calc(100% + 1.5rem);width:14rem;padding:.55rem .75rem;border-left:2px solid var(--accent);border-radius:0 4px 4px 0;background:color-mix(in srgb,var(--accent) 8%,var(--background));font-size:.82rem;line-height:1.45;white-space:normal}
}
.post-body blockquote,.editor-grid #editor-preview blockquote{margin:1.75rem 0;padding:.75rem 1.25rem;border-inline-start:4px solid var(--accent);border-radius:0 6px 6px 0;background:color-mix(in srgb,var(--accent) 10%,transparent);font-style:italic}
.post-body blockquote > :first-child,.editor-grid #editor-preview blockquote > :first-child{margin-top:0}
.post-body blockquote > :last-child,.editor-grid #editor-preview blockquote > :last-child{margin-bottom:0}
.dashboard-page>main{padding:1.25rem}
.dashboard-page>main>h1{margin:.25rem 0 1rem}
.dashboard-posts{margin:2rem 0}
.dashboard-posts__heading{display:flex;justify-content:space-between;align-items:end;gap:1rem;margin:0 0 .75rem}
.dashboard-posts__heading h2{margin:0;font-size:1.55rem}
.dashboard-posts__heading p{margin:.2rem 0 0;font-size:.9rem}
.dashboard-social-check-form{display:grid;justify-items:end;gap:.3rem;flex:none;margin:0}
.dashboard-social-check{display:inline-flex;align-items:center;gap:.65rem;min-height:2.7rem;padding:.45rem .8rem;border:1px solid color-mix(in srgb,var(--accent) 32%,var(--border));border-radius:12px;background:linear-gradient(135deg,color-mix(in srgb,var(--accent) 13%,var(--background)),color-mix(in srgb,var(--accent) 4%,var(--background)));color:var(--text);text-align:left;box-shadow:0 3px 12px color-mix(in srgb,var(--accent) 9%,transparent);cursor:pointer;transition:transform .16s ease,border-color .16s ease,box-shadow .16s ease}
.dashboard-social-check:hover{transform:translateY(-1px);border-color:color-mix(in srgb,var(--accent) 55%,var(--border));box-shadow:0 6px 16px color-mix(in srgb,var(--accent) 15%,transparent)}
.dashboard-social-check:focus-visible{outline:2px solid var(--accent);outline-offset:3px}
.dashboard-social-check svg{width:1.35rem;height:1.35rem;flex:none;fill:none;stroke:var(--accent);stroke-linecap:round;stroke-linejoin:round;stroke-width:1.8}
.dashboard-social-check span{display:grid;gap:.05rem}
.dashboard-social-check strong{font-size:.78rem;line-height:1.2}
.dashboard-social-check small{font-size:.67rem;line-height:1.2;opacity:.75}
.dashboard-social-check__schedule{font-size:.66rem;opacity:.7}
.post-list{display:grid;grid-template-columns:minmax(0,1fr);gap:.9rem}
.post-card{display:flex;flex-direction:column;justify-content:space-between;gap:.85rem;min-width:0;margin:0;padding:1rem;border:1px solid var(--border);border-radius:12px;background:color-mix(in srgb,var(--text) 2%,var(--background));box-shadow:0 3px 12px rgba(0,0,0,.035);transition:border-color .15s ease,box-shadow .15s ease,transform .15s ease}
.post-card:hover{border-color:color-mix(in srgb,var(--accent) 45%,transparent);box-shadow:0 7px 20px rgba(0,0,0,.07);transform:translateY(-1px)}
.post-card__header{display:flex;justify-content:space-between;align-items:flex-start;gap:.85rem;max-width:none;margin:0;padding:0;border:0}
.post-card__main{min-width:0;flex:1}
.post-card__title-row{display:flex;align-items:flex-start;gap:.65rem}
.post-card__select{display:flex;flex-shrink:0;align-items:center;margin:.13rem 0 0}
.post-card__select input{width:1rem;height:1rem;margin:0;accent-color:var(--accent)}
.post-card__title{font-size:1.08rem;line-height:1.35;overflow-wrap:anywhere}
.post-card__facts{display:flex;align-items:center;flex-wrap:wrap;gap:.4rem .8rem;margin:.7rem 0 0 1.65rem;font-size:.78rem}
.post-card__badge{display:inline-flex;align-items:center;padding:.12rem .52rem;border:1px solid rgba(128,128,128,.24);border-radius:999px;font-size:.68rem;font-weight:700;letter-spacing:.045em;text-transform:uppercase}
.post-card__badge--published{border-color:color-mix(in srgb,#26834a 30%,transparent);background:color-mix(in srgb,#26834a 12%,transparent);color:color-mix(in srgb,#176b38 80%,var(--text))}
.post-card__badge--draft{border-color:rgba(128,128,128,.28);background:rgba(128,128,128,.08)}
.post-card__badge--scheduled{border-color:color-mix(in srgb,#c88716 32%,transparent);background:color-mix(in srgb,#c88716 13%,transparent)}
.post-card__fact{opacity:.76}
.post-card__actions{display:flex;align-items:center;gap:.65rem;flex-shrink:0;font-size:.86rem}
.post-card__inline-form{ display: inline; margin: 0;}
.post-card__link{display:inline-flex;align-items:center;justify-content:center;min-height:2.2rem;padding:.38rem .72rem;border:1px solid transparent;border-radius:7px;background:none;font:inherit;color:inherit;text-decoration:none;cursor:pointer;opacity:.82}
.post-card__link:hover{opacity:1}
.post-card__link--edit{border-color:color-mix(in srgb,var(--accent) 26%,transparent);background:color-mix(in srgb,var(--accent) 9%,transparent);color:var(--accent);font-weight:650}
.post-card__link--danger{padding-inline:.4rem}
.post-card__link--danger:hover{color:#e5484d}
.post-card__social-grid{display:grid;grid-template-columns:repeat(auto-fit,minmax(min(100%,14rem),1fr));gap:.55rem;margin-top:auto;padding:.1rem 0 0}
.post-card__social-card{--social-color:var(--accent);display:grid;grid-template-columns:minmax(0,1fr) auto;align-items:center;gap:.45rem .6rem;min-width:0;margin:0;padding:.6rem;border:1px solid color-mix(in srgb,var(--social-color) 24%,var(--border));border-left:3px solid var(--social-color);border-radius:11px;background:linear-gradient(135deg,color-mix(in srgb,var(--social-color) 7%,var(--background)),var(--background));box-shadow:0 2px 7px color-mix(in srgb,var(--social-color) 7%,transparent);transition:border-color .15s ease,box-shadow .15s ease,transform .15s ease}
.post-card__social-card--mastodon{--social-color:#6364ff}
.post-card__social-card--bluesky{--social-color:#1185fe}
.post-card__social-card:hover{border-color:color-mix(in srgb,var(--social-color) 48%,var(--border));box-shadow:0 5px 13px color-mix(in srgb,var(--social-color) 12%,transparent);transform:translateY(-1px)}
.post-card__social-account{display:flex;align-items:center;gap:.5rem;min-width:0}
.post-card__social-account>span{min-width:0;overflow-wrap:anywhere}
.post-card__social-account small{display:block;overflow:hidden;text-overflow:ellipsis;white-space:nowrap}
.post-card__social-avatar{width:2rem;height:2rem;border:2px solid color-mix(in srgb,var(--social-color,var(--accent)) 25%,var(--background));border-radius:50%;object-fit:cover;flex:none}
.post-card__social-account a{font-weight:700;text-decoration:none}
.post-card__social-account a:hover{text-decoration:underline}
.post-card__social-account a::before{display:inline-block;width:.42rem;height:.42rem;margin:0 .35rem .08rem 0;border-radius:50%;background:var(--social-color,var(--accent));content:""}
.post-card__btn--social{display:inline-flex;align-items:center;gap:.5rem;text-align:left}
.post-card__btn--social .post-card__social-avatar{width:1.4rem;height:1.4rem}
.post-card__status{justify-self:end;max-width:100%;padding:.17rem .48rem;border:1px solid color-mix(in srgb,var(--text) 13%,transparent);border-radius:999px;background:color-mix(in srgb,var(--text) 4%,var(--background));font-family:ui-monospace,monospace;font-size:.7rem;line-height:1.35;opacity:.85}
.post-card__status--sent{border-color:color-mix(in srgb,#26834a 30%,transparent);background:color-mix(in srgb,#26834a 10%,var(--background));color:color-mix(in srgb,#176b38 80%,var(--text))}
.post-card__status[data-status="failed"]{border-color:color-mix(in srgb,#c33434 34%,transparent);background:color-mix(in srgb,#c33434 9%,var(--background));color:color-mix(in srgb,#a12222 76%,var(--text))}
.post-card__status[data-status="retry"]{border-color:color-mix(in srgb,#c88716 36%,transparent);background:color-mix(in srgb,#c88716 10%,var(--background));color:color-mix(in srgb,#80540e 78%,var(--text))}
.post-card__queue-form{grid-column:1/-1;margin-top:.4rem}
.post-card__social-card .post-card__queue-form,.post-card__social-card .error{grid-column:1/-1;width:100%;margin:0}
.post-card__social-card .post-card__social-error--missing{font-size:.72rem;line-height:1.35;opacity:.72}
.post-card__social-card .post-card__btn--social{width:100%;min-height:2rem;justify-content:center;padding:.3rem .5rem;border:1px solid color-mix(in srgb,var(--social-color) 30%,transparent);border-radius:8px;background:color-mix(in srgb,var(--social-color) 9%,var(--background));color:var(--text);font-size:.74rem;font-weight:650;transition:background .15s ease,border-color .15s ease}
.post-card__social-card .post-card__btn--social:hover{border-color:color-mix(in srgb,var(--social-color) 55%,transparent);background:color-mix(in srgb,var(--social-color) 16%,var(--background))}
.post-card__social-card .error,.post-card__social-card .post-card__status{overflow-wrap:anywhere}
.post-card__btn{min-height:2.25rem;padding:.35rem .7rem;border:1px solid color-mix(in srgb,var(--accent) 32%,transparent);border-radius:6px;background:color-mix(in srgb,var(--accent) 8%,transparent);color:inherit;font:inherit;font-size:.8rem;cursor:pointer}
.post-card__btn:hover{background:color-mix(in srgb,var(--accent) 16%,transparent)}
.post-list__empty{grid-column:1/-1;padding:2rem 1rem;border:1px dashed rgba(128,128,128,.35);border-radius:12px;text-align:center}
.post-list__empty p{margin:.25rem 0 1rem;color:#777}
.dashboard-pagination{justify-content:center;margin-top:1rem;padding:.75rem;border-top:1px solid rgba(128,128,128,.2)}
.post-card__link:focus-visible,.post-card__btn:focus-visible,.post-card__select input:focus-visible{outline:2px solid var(--accent);outline-offset:2px}
@media(max-width:540px){.post-card{padding:.8rem}.post-card__header{flex-wrap:wrap}.post-card__actions{width:100%;justify-content:flex-end}.post-card__facts{margin-left:1.55rem}}
@media(max-width:540px){.dashboard-posts__heading{align-items:flex-start;flex-direction:column}.dashboard-social-check-form{justify-items:stretch;width:100%}.dashboard-social-check{width:100%}}
@media(prefers-reduced-motion:reduce){.dashboard-social-check{transition:none}.dashboard-social-check:hover{transform:none}}
@media(max-width:540px){.post-card__social-card{grid-template-columns:minmax(0,1fr)}.post-card__social-card .post-card__status{justify-self:start}}
@media(max-width:700px){.editor-grid{grid-template-columns:1fr}}
@media(max-width:560px){.settings-navigation{grid-template-columns:1fr;padding:.85rem}.settings-navigation .settings-tabs{justify-content:flex-start}.settings-field-grid{grid-template-columns:1fr}.settings-panel{padding:.85rem}.admin-settings-group,.settings-card{padding:.85rem}.settings-danger-zone{padding:.8rem}}
.dashboard-toolbar{display:flex;flex-wrap:wrap;align-items:center;gap:.4rem;margin:.75rem 0}
.dashboard-post-controls{display:flex;justify-content:space-between;align-items:center;gap:.75rem;margin:.75rem 0}
.dashboard-filters{display:flex;flex-wrap:wrap;gap:.2rem;margin:0;padding:.25rem;border:1px solid rgba(128,128,128,.22);border-radius:999px;background:rgba(128,128,128,.045)}
.dashboard-filters a{display:inline-flex;align-items:center;justify-content:center;min-height:2.25rem;padding:.35rem .8rem;border-radius:999px;color:inherit;font-size:.88rem;text-decoration:none;transition:background .15s ease,color .15s ease}
.dashboard-filters a:hover{background:rgba(128,128,128,.12)}
.dashboard-filters a[aria-current="page"]{background:color-mix(in srgb,var(--accent) 13%,transparent);color:var(--accent);font-weight:700}
.dashboard-filters a:focus-visible{outline:2px solid var(--accent);outline-offset:1px}
.dashboard-search{display:flex;align-items:center;gap:.4rem;flex:1;max-width:28rem;margin:0;padding:.25rem;border:1px solid rgba(128,128,128,.25);border-radius:9px;background:rgba(128,128,128,.035)}
.dashboard-search:focus-within{border-color:var(--accent);box-shadow:0 0 0 2px color-mix(in srgb,var(--accent) 14%,transparent)}
.dashboard-search input{min-width:0;margin:0;padding:.4rem .55rem;border:0;background:transparent}
.dashboard-search input:focus{outline:none}
.dashboard-search button{padding:.42rem .75rem;white-space:nowrap}
.dashboard-search>a{padding:.25rem .4rem;font-size:.86rem}
.sr-only{position:absolute;width:1px;height:1px;padding:0;margin:-1px;overflow:hidden;clip:rect(0,0,0,0);white-space:nowrap;border:0}
.dashboard-bulk-delete{display:flex;margin:0}
.dashboard-bulk-delete[hidden]{display:none}
.dashboard-delete-button{display:inline-flex;align-items:center;justify-content:center;width:2.5rem;height:2.5rem;padding:.45rem;border:1px solid rgba(128,128,128,.5);border-radius:5px;background:transparent;color:inherit;cursor:pointer}
.dashboard-delete-button:hover{background:#e5484d;color:#fff}
.dashboard-delete-button svg{display:block;width:1.35rem;height:1.35rem}
@media(max-width:700px){.dashboard-post-controls{align-items:stretch;flex-wrap:wrap}.dashboard-filters{flex-basis:100%;border-radius:12px}.dashboard-filters a{flex:1 1 auto}.dashboard-search{order:3;flex-basis:100%;max-width:none}.dashboard-bulk-delete{margin-left:auto}}
.writing-stats{margin:1.5rem 0 2rem;padding:1rem;border:1px solid rgba(128,128,128,.25);border-radius:8px;background:rgba(128,128,128,.03)}
.writing-stats h2{margin:.1rem 0 1rem;font-size:1.45rem}
.writing-stats h3{margin:1.5rem 0 .25rem;font-size:1rem}
.writing-stats__cards{display:grid;grid-template-columns:repeat(auto-fit,minmax(130px,1fr));gap:.6rem}
.writing-stats__card{display:flex;flex-direction:column;gap:.15rem;padding:.7rem;border:1px solid rgba(128,128,128,.2);border-radius:6px}
.writing-stats__card span,.writing-stats__description,.writing-stats__legend{font-size:.82rem;opacity:.8}
.writing-stats__card strong{font-size:1.5rem;line-height:1.25}
.writing-stats__description{margin:.2rem 0 .75rem}
.writing-heatmap-scroll{overflow-x:auto;padding:.25rem 0 .5rem}
.writing-heatmap{width:max-content}
.writing-heatmap__months,.writing-heatmap__grid{display:grid;grid-template-columns:repeat(var(--week-count),10px);gap:3px}
.writing-heatmap__months{height:1.3rem;font-size:.68rem;line-height:1}
.writing-heatmap__months span{white-space:nowrap}
.writing-heatmap__week{display:grid;grid-template-rows:repeat(7,10px);gap:3px}
.writing-heatmap__day,.writing-stats__legend i{display:block;width:10px;height:10px;border:1px solid rgba(128,128,128,.14);border-radius:2px;background:rgba(128,128,128,.12)}
.writing-heatmap__day[data-level="1"],.writing-stats__legend i[data-level="1"]{background:#e5f2e3}
.writing-heatmap__day[data-level="2"],.writing-stats__legend i[data-level="2"]{background:#cde5c9}
.writing-heatmap__day[data-level="3"],.writing-stats__legend i[data-level="3"]{background:#afd3a9}
.writing-heatmap__day[data-level="4"],.writing-stats__legend i[data-level="4"]{background:#91bf8c}
.writing-heatmap__day--empty{visibility:hidden}
.writing-stats__legend{display:flex;align-items:center;gap:.3rem;margin:.5rem 0 0}
.writing-stats__legend span:first-child{margin-right:.15rem}
.writing-stats__legend span:last-child{margin-left:.15rem}
@media(prefers-color-scheme:dark){.writing-heatmap__day[data-level="0"],.writing-stats__legend i[data-level="0"]{background:rgba(255,255,255,.12)}}
<?php if ($name === 'editor'): ?>
body.editor-page>header,body.editor-page>footer{display:none}body.editor-page>main{max-width:none;padding:0}
.writing-editor{--paper:#f6f3eb;--surface:#fffdf7;--ink:#353b39;--border:#b8c2ba;--accent:#35685a;background:var(--paper);color:var(--ink);min-height:100vh;min-height:100dvh}
.writing-editor[data-theme="dark"]{--paper:#303a3b;--surface:#3b4747;--ink:#e7e9df;--border:#758783;--accent:#b4d7c6;color-scheme:dark}
.writing-editor form{min-height:100vh;min-height:100dvh;display:flex;flex-direction:column}
.writing-editor input,.writing-editor textarea,.writing-editor select{background:var(--surface);color:var(--ink);border-color:var(--border)}
.writing-editor button{background:var(--accent);color:#fff}.writing-editor[data-theme="dark"] button{color:#273634}
.writing-editor input::placeholder,.writing-editor textarea::placeholder{color:var(--ink);opacity:.65}
.writing-editor .muted{color:inherit;opacity:.8}.writing-editor .error{color:#a62323}.writing-editor[data-theme="dark"] .error{color:#ffb8ae}
.editor-toolbar,.editor-tool-group,.editor-actions,.editor-tags{display:flex;align-items:center;gap:.5rem;flex-wrap:wrap}
.editor-toolbar{position:relative;z-index:3;overflow:visible;padding:.6rem clamp(1rem,3vw,2rem);border-bottom:1px solid var(--border)}
.editor-tool-group+.editor-tool-group{border-left:1px solid var(--border);padding-left:.5rem}.editor-options{margin-left:auto}
.writing-editor .editor-icon{display:inline-flex;align-items:center;justify-content:center;width:2.75rem;height:4rem;padding:.65rem;border:0;border-radius:6px;cursor:pointer;background:transparent;color:var(--ink)}
.writing-editor[data-theme="dark"] .editor-icon{color:var(--ink)}
.writing-editor .editor-icon:hover,.writing-editor .editor-icon[aria-pressed="true"],.editor-options[open] summary,.editor-hashtag-options[open] summary,.editor-media-options[open] summary,.editor-gif-options[open] summary,.editor-draft-share-options[open] summary{background:var(--surface)}
.writing-editor .editor-icon svg[hidden]{display:none}
.editor-icon svg{width:1.3rem;height:1.3rem}.editor-options summary,.editor-hashtag-options summary,.editor-media-options summary,.editor-gif-options summary,.editor-draft-share-options summary{list-style:none}.editor-options summary::-webkit-details-marker,.editor-hashtag-options summary::-webkit-details-marker,.editor-media-options summary::-webkit-details-marker,.editor-gif-options summary::-webkit-details-marker,.editor-draft-share-options summary::-webkit-details-marker{display:none}
.editor-options-panel{position:absolute;z-index:2;right:1rem;top:calc(100% + .35rem);width:min(28rem,calc(100vw - 2rem));max-height:calc(100vh - 7rem);max-height:calc(100dvh - 7rem);overflow:auto;padding:1.25rem;border:1px solid var(--border);border-radius:8px;background:var(--paper);box-shadow:0 12px 32px #0003}
.editor-hashtag-panel,.editor-media-panel,.editor-gif-panel,.editor-draft-share-panel{left:50%;right:auto;transform:translateX(-50%)}
.editor-options-panel h2{font-size:1.2rem}.editor-options-panel a{color:var(--accent)}
.editor-gif-tabs{display:flex;gap:.45rem;margin:.65rem 0}
.writing-editor .editor-gif-tab{padding:.35rem .75rem;border:1px solid var(--border);border-radius:999px;background:var(--surface);color:var(--ink);cursor:pointer}
.writing-editor .editor-gif-tab[aria-pressed="true"]{background:var(--accent);color:#fff}
.editor-gif-results{display:grid;grid-template-columns:repeat(auto-fill,minmax(6rem,1fr));gap:.5rem;margin:.75rem 0}
.writing-editor .editor-gif-result{aspect-ratio:1;overflow:hidden;padding:0;border:1px solid var(--border);border-radius:6px;background:var(--surface);cursor:pointer}
.editor-gif-result img{display:block;width:100%;height:100%;object-fit:cover}
.editor-gif-more[hidden]{display:none}
.editor-gif-credit{margin:.75rem 0 0;text-align:right;font-size:.8rem}
.editor-media-list{display:grid;grid-template-columns:repeat(auto-fit,minmax(12rem,1fr));gap:.75rem;margin:.75rem 0}
.editor-media-item{min-width:0;display:grid;gap:.45rem;padding:.65rem;border:1px solid var(--border);border-radius:8px}
.editor-media-preview{position:relative;display:flex;align-items:center;justify-content:center;min-height:3rem;max-width:100%;overflow:hidden}
.editor-media-preview img{display:block;max-width:100%!important;max-height:12rem;object-fit:contain}
.editor-media-preview audio{max-width:100%}
.editor-media-link{overflow-wrap:anywhere;font-size:.8rem}
.writing-editor .editor-media-delete-badge{position:absolute;top:.35rem;right:.35rem;display:inline-flex;align-items:center;justify-content:center;width:2.25rem;height:2.25rem;padding:.5rem;border:0;border-radius:50%;background:#a62323;color:#fff!important;cursor:pointer}
.editor-media-delete-badge svg{width:1rem;height:1rem}
.editor-upload-progress{display:grid;grid-template-columns:minmax(5rem,1fr) auto;align-items:center;gap:.5rem;margin:.5rem 0;font-size:.72rem;opacity:.8}
.editor-upload-progress[hidden]{display:none}
.editor-upload-progress-track{height:3px;overflow:hidden;border-radius:2px;background:var(--border)}
.editor-upload-progress-bar{display:block;width:0;height:100%;border-radius:inherit;background:var(--accent);transition:width .18s ease}
.editor-upload-progress.is-converting .editor-upload-progress-bar{width:24%!important;animation:editor-upload-progress-slide 1.1s ease-in-out infinite}
@keyframes editor-upload-progress-slide{from{transform:translateX(-110%)}to{transform:translateX(430%)}}
@media(prefers-reduced-motion:reduce){.editor-upload-progress-bar{transition:none}.editor-upload-progress.is-converting .editor-upload-progress-bar{animation:none;width:70%!important}}
.editor-save-actions{display:flex;align-items:center;gap:.45rem;flex-wrap:wrap}
.editor-default-submit{position:absolute;width:1px;height:1px;padding:0;margin:-1px;overflow:hidden;clip:rect(0,0,0,0);white-space:nowrap;border:0}
.editor-save-draft-group{display:flex;flex-direction:column;align-items:flex-start;gap:.1rem}
.editor-toolbar-action{display:inline-flex;flex-direction:column;align-items:center;justify-content:center;gap:.08rem;height:4rem;min-height:4rem;padding:.3rem .7rem;line-height:1.05;font-size:.82rem;white-space:nowrap}
.editor-toolbar-action svg{width:1.3rem;height:1.3rem;flex:none}
.editor-last-saved{font-size:.68rem;line-height:1;opacity:.8}
.editor-publish-control{position:relative}
.editor-publish-menu{position:absolute;z-index:5;top:calc(100% + .5rem);right:0;width:min(22rem,calc(100vw - 2rem));padding:1rem;border:1px solid var(--border);border-radius:8px;background:var(--paper);box-shadow:0 12px 32px #0003}
.editor-publish-menu[hidden]{display:none}
.editor-publish-menu h2{margin:.1rem 0 .75rem;font-size:1.05rem}
.editor-publish-menu label{display:block;font-size:.78rem}
.editor-publish-menu input[type=datetime-local]{width:100%;margin:.35rem 0 .25rem;padding:.55rem;border:1px solid var(--border);border-radius:5px;background:var(--surface);color:var(--ink);font:inherit}
.editor-publish-timezone{margin:.1rem 0 .75rem;font-size:.72rem;opacity:.75}
.editor-publish-options{display:flex;justify-content:flex-end;gap:.45rem}
.editor-publish-option{padding:.45rem .7rem;font-size:.78rem}
@media(max-width:700px){.editor-publish-menu{position:fixed;top:1rem;right:1rem;left:1rem;width:auto;max-height:calc(100vh - 2rem);max-height:calc(100dvh - 2rem);transform:none;overflow-y:auto}}
.editor-schedule-status{margin:.5rem 1rem;font-size:.85rem}
.editor-grid{display:flex;flex:1;min-height:0}
.editor-grid .editor-writing-panel,.editor-grid section{width:100%;min-height:calc(100vh - 5rem);min-height:calc(100dvh - 5rem);margin:0}
.editor-grid .editor-writing-panel{position:relative;display:flex;flex:1;min-width:0}
.editor-grid textarea,.editor-grid section{min-height:calc(100vh - 5rem);min-height:calc(100dvh - 5rem);border:0;border-radius:0;padding:clamp(1.5rem,4vw,4rem);font-size:1.1rem;line-height:1.8}
.editor-grid textarea{width:100%;flex:1;margin:0;padding-bottom:5rem;resize:none}
.editor-grid section{flex:1;padding:1.25rem;background:var(--surface);overflow-wrap:anywhere}
.editor-grid .editor-writing-panel[hidden],.editor-grid textarea[hidden],.editor-grid section[hidden]{display:none}
.editor-word-counter{position:absolute;right:clamp(1.5rem,4vw,4rem);bottom:.75rem;margin:0;padding:.2rem .55rem;border:1px solid var(--border);border-radius:999px;background:color-mix(in srgb,var(--paper) 90%,transparent);font-size:.76rem;line-height:1.35;opacity:.72;pointer-events:none}
.editor-word-goal{white-space:nowrap}
.editor-grid #editor-preview{border:0;padding:0;min-height:0;width:100%;max-width:720px;margin-inline:auto}
.writing-editor #editor-status:not(:empty),.writing-editor .error{margin:.5rem 1rem}
.editor-tags{justify-content:flex-start}.editor-tag{font-size:.9rem}.editor-actions{justify-content:flex-start}
.editor-tag[aria-pressed="true"]{outline:2px solid currentColor;outline-offset:2px}
.writing-editor pre{background:var(--surface)}.writing-editor :focus-visible{outline:3px solid var(--accent);outline-offset:3px}
.writing-editor{--paper:#f1f5f1;--surface:#fffefa;--ink:#293732;--border:#d4dfd8;--accent:#3f7565;background:var(--paper)}
.writing-editor[data-theme="dark"]{--paper:#252f31;--surface:#303b3d;--ink:#e7eee9;--border:#536361;--accent:#a9d2bf}
.writing-editor form{min-height:100vh;min-height:100dvh}
.editor-toolbar{position:sticky;top:0;z-index:20;gap:.25rem;padding:.35rem clamp(.65rem,2vw,1.4rem);border-bottom-color:color-mix(in srgb,var(--border) 78%,transparent);background:color-mix(in srgb,var(--paper) 91%,transparent);backdrop-filter:blur(14px)}
.editor-toolbar-tools{display:flex;align-items:center;gap:.25rem;flex:1;min-width:0;flex-wrap:wrap}
.editor-toolbar.is-collapsed .editor-toolbar-tools{display:none}
.editor-toolbar-toggle{display:inline-flex;align-items:center;justify-content:center;gap:.35rem;flex:none;min-height:2.55rem;padding:.35rem .65rem;border:1px solid var(--border);border-radius:9px;background:var(--surface);color:var(--ink);font:inherit;font-size:.75rem;cursor:pointer}
.editor-toolbar-toggle svg{width:1rem;height:1rem;transition:transform .15s ease}
.editor-toolbar-toggle[aria-expanded="true"] svg{transform:rotate(180deg)}
.editor-toolbar-toggle:hover{background:color-mix(in srgb,var(--accent) 10%,var(--surface))}
.editor-tool-group{gap:.2rem}
.editor-tool-group+.editor-tool-group{padding-left:.3rem}
.writing-editor .editor-icon{width:2.55rem;height:2.55rem;padding:.55rem;border-radius:9px}
.editor-icon svg{width:1.2rem;height:1.2rem}
.writing-editor .editor-icon:hover,.writing-editor .editor-icon[aria-pressed="true"],.editor-options[open] summary,.editor-hashtag-options[open] summary,.editor-media-options[open] summary,.editor-gif-options[open] summary,.editor-draft-share-options[open] summary{background:color-mix(in srgb,var(--accent) 10%,var(--surface))}
.editor-options-panel{max-height:calc(100vh - 4.5rem);max-height:calc(100dvh - 4.5rem);padding:1rem;border-radius:12px;box-shadow:0 16px 40px #0003}
.editor-save-actions{gap:.25rem}
.editor-toolbar-action{height:2.55rem;min-height:2.55rem;flex-direction:row;gap:.38rem;padding:.35rem .62rem;border-radius:9px;font-size:.78rem}
.editor-toolbar-action svg{width:1.15rem;height:1.15rem}
.editor-save-draft-action{display:grid;grid-template-columns:1.1rem auto;grid-template-rows:auto auto;justify-items:start;column-gap:.4rem;height:auto;min-height:2.55rem;line-height:1.05}
.editor-save-draft-action svg{grid-row:1 / span 2}
.editor-last-saved{grid-column:2;grid-row:2;margin:0;font-size:.58rem;line-height:1}
.editor-publish-menu{border-radius:12px}
.editor-grid{align-items:stretch;background:var(--paper)}
.editor-grid .editor-writing-panel,.editor-grid section{width:100%;min-height:calc(100vh - 5rem);min-height:calc(100dvh - 5rem);margin-inline:auto}
.editor-grid .editor-writing-panel{max-width:none;padding:0}
.editor-grid textarea,.editor-grid section{padding:clamp(1.1rem,4vh,2.4rem) clamp(.85rem,4vw,2rem);font-size:clamp(1rem,1.25vw,1.08rem);line-height:1.85}
.editor-grid textarea{min-height:calc(100vh - 5rem);min-height:calc(100dvh - 5rem);padding-bottom:4.5rem;border:1px solid var(--border);border-radius:14px;background:var(--surface);box-shadow:0 6px 24px rgba(27,48,38,.055);resize:none}
.editor-grid textarea:focus-visible{outline:2px solid color-mix(in srgb,var(--accent) 55%,transparent);outline-offset:1px}
.editor-grid section{max-width:84ch;border:1px solid var(--border);border-radius:14px;background:var(--surface);box-shadow:0 6px 24px rgba(27,48,38,.055)}
.editor-grid .editor-writing-panel[hidden],.editor-grid textarea[hidden],.editor-grid section[hidden]{display:none}
.editor-word-counter{right:.9rem;bottom:.85rem;padding:.22rem .58rem;border-color:color-mix(in srgb,var(--border) 90%,transparent);background:color-mix(in srgb,var(--surface) 92%,transparent);font-size:.72rem;opacity:.78}
.writing-editor #editor-status:not(:empty),.writing-editor .error,.editor-schedule-status{max-width:84ch;margin:.4rem auto;padding-inline:.75rem}
.writing-editor #editor-status:empty{display:none}
.editor-schedule-status{font-size:.78rem}
.editor-local-draft-notice{display:flex;align-items:center;justify-content:space-between;gap:.7rem;width:min(84ch,calc(100% - 1.5rem));margin:.45rem auto;padding:.45rem .6rem;border:1px solid var(--border);border-radius:10px;background:color-mix(in srgb,var(--accent) 7%,var(--surface));font-size:.8rem}
.editor-local-draft-notice[hidden]{display:none}
.editor-local-draft-actions{display:flex;align-items:center;gap:.35rem;flex:none}
.writing-editor .editor-local-draft-actions button{min-height:2.1rem;padding:.3rem .6rem;border-radius:7px;font-size:.75rem}
.writing-editor .editor-local-draft-actions .editor-dismiss-local-draft{display:inline-flex;align-items:center;justify-content:center;width:2.1rem;padding:.35rem;border:1px solid var(--border);background:transparent;color:var(--ink)}
.editor-dismiss-local-draft svg{width:1rem;height:1rem}
@media(max-width:700px){
    .editor-toolbar{gap:.15rem;padding:.35rem .5rem}
    .editor-toolbar-toggle{min-height:2.3rem;padding:.3rem .55rem}
    .editor-toolbar-toggle{order:0}
    .editor-save-actions{order:1;margin-left:auto}
    .editor-dashboard-icon{order:2}
    .editor-toolbar-tools{order:3;flex:1 0 100%;width:100%;flex-wrap:nowrap;gap:.2rem;overflow-x:auto;padding:.2rem .35rem .35rem;border:1px solid var(--border);border-radius:11px;background:color-mix(in srgb,var(--surface) 88%,transparent);scrollbar-width:thin}
    .editor-toolbar-tools>*{flex:0 0 auto}
    .editor-toolbar-tools .editor-options{margin-left:0}
    .editor-toolbar-tools::-webkit-scrollbar{height:4px}
    .editor-toolbar-tools::-webkit-scrollbar-thumb{border-radius:4px;background:var(--border)}
    .editor-tool-group+.editor-tool-group{border-left:0;padding-left:0}
    .writing-editor .editor-icon{width:2.3rem;height:2.3rem;padding:.45rem}
    .editor-toolbar-action{height:2.3rem;min-height:2.3rem;padding:.3rem .48rem;font-size:.72rem}
    .editor-save-draft-action{height:auto;min-height:2.3rem}
    .editor-options{margin-left:0}
    .editor-grid .editor-writing-panel,.editor-grid section{min-height:calc(100vh - 5rem);min-height:calc(100dvh - 5rem)}
    .editor-grid textarea{min-height:calc(100vh - 5rem);min-height:calc(100dvh - 5rem);padding:1.1rem .9rem 4rem;font-size:1rem;line-height:1.75}
    .editor-grid section{padding:1rem}
    .editor-word-counter{right:.65rem;bottom:.65rem}
    .editor-local-draft-notice{align-items:flex-start;flex-direction:column}
    .editor-local-draft-actions{align-self:flex-end}
}
@media(prefers-reduced-motion:reduce){.editor-toolbar-toggle svg{transition:none}}
<?php endif; ?>
.post-article--with-reactions{margin-bottom:.55rem}
.post-actions{margin:.4rem 0 .65rem}
.post-actions__bar{display:flex;align-items:center;justify-content:space-between;gap:.45rem;min-height:2.7rem}
.post-reactions{margin:.4rem 0 .65rem;color:var(--text);font-family:var(--blog-article-font,inherit)}
.post-actions__bar .post-reactions{margin:0}
.post-reactions__row{position:relative;display:flex;align-items:center;flex-wrap:wrap;gap:.45rem;min-height:2.7rem}
.post-reactions__trigger{display:inline-grid;place-items:center;flex:0 0 2.65rem;width:2.65rem;height:2.65rem;margin:0;padding:0;border:1px solid color-mix(in srgb,var(--accent) 26%,var(--border));border-radius:50%;background:color-mix(in srgb,var(--surface) 94%,transparent);color:var(--accent);box-shadow:0 2px 8px color-mix(in srgb,var(--accent) 9%,transparent);cursor:pointer;transition:transform .16s ease,background .16s ease,border-color .16s ease,box-shadow .16s ease}
.post-reactions__trigger:hover,.post-reactions__trigger[aria-expanded="true"]{transform:translateY(-1px);border-color:var(--accent);background:color-mix(in srgb,var(--accent) 10%,var(--surface));box-shadow:0 4px 12px color-mix(in srgb,var(--accent) 16%,transparent)}
.post-reactions__trigger:focus-visible,.post-reactions__option:focus-visible,.post-report__trigger:focus-visible{outline:3px solid color-mix(in srgb,var(--accent) 48%,transparent);outline-offset:2px}
.post-reactions__thumb-icon{display:block;width:1.2rem;height:1.2rem;background:currentColor;-webkit-mask:url("/assets/svg/thumbs-up.svg") center/contain no-repeat;mask:url("/assets/svg/thumbs-up.svg") center/contain no-repeat}
.post-report__trigger{display:inline-grid;place-items:center;flex:0 0 2.65rem;width:2.65rem;height:2.65rem;margin:0 0 0 auto;padding:0;border:1px solid color-mix(in srgb,var(--accent) 26%,var(--border));border-radius:50%;background:color-mix(in srgb,var(--surface) 94%,transparent);color:var(--accent);box-shadow:0 2px 8px color-mix(in srgb,var(--accent) 9%,transparent);cursor:pointer;transition:transform .16s ease,background .16s ease,border-color .16s ease,box-shadow .16s ease}
.post-report__trigger:hover,.post-report__trigger[aria-expanded="true"]{transform:translateY(-1px);border-color:var(--accent);background:color-mix(in srgb,var(--accent) 10%,var(--surface));box-shadow:0 4px 12px color-mix(in srgb,var(--accent) 16%,transparent)}
.post-report__icon{display:block;width:1.05rem;height:1.2rem;background:currentColor;-webkit-mask:url("/assets/svg/flag.svg") center/contain no-repeat;mask:url("/assets/svg/flag.svg") center/contain no-repeat}
.post-reactions__totals{display:flex;align-items:center;flex-wrap:wrap;gap:.38rem}
.post-reactions__total{display:inline-flex;align-items:center;gap:.32rem;min-height:2rem;padding:.28rem .56rem;border:1px solid color-mix(in srgb,var(--accent) 15%,var(--border));border-radius:999px;background:color-mix(in srgb,var(--accent) 6%,var(--surface));color:color-mix(in srgb,var(--text) 82%,var(--accent));font-size:.8rem;font-variant-numeric:tabular-nums;line-height:1}
.post-reactions__total.is-mine{border-color:color-mix(in srgb,var(--accent) 55%,var(--border));background:color-mix(in srgb,var(--accent) 14%,var(--surface));color:var(--accent)}
.post-reactions__total[hidden],.post-reactions__picker[hidden]{display:none}
.post-reactions__picker{position:absolute;z-index:10;top:calc(100% + .45rem);left:0;display:flex;align-items:center;gap:.25rem;padding:.35rem;border:1px solid color-mix(in srgb,var(--accent) 24%,var(--border));border-radius:1rem;background:var(--surface);box-shadow:0 10px 28px rgba(0,0,0,.16);animation:reaction-picker-in .14s ease-out}
.post-reactions__option{display:grid;place-items:center;width:2.55rem;height:2.55rem;margin:0;padding:0;border:0;border-radius:.72rem;background:transparent;color:var(--text);font-size:1.3rem;line-height:1;cursor:pointer;transition:transform .14s ease,background .14s ease}
.post-reactions__option:hover{transform:translateY(-2px);background:color-mix(in srgb,var(--accent) 11%,var(--surface))}
.post-reactions__option.is-selected{background:color-mix(in srgb,var(--accent) 16%,var(--surface));box-shadow:inset 0 0 0 1px color-mix(in srgb,var(--accent) 42%,transparent)}
.post-reactions__option:disabled,.post-reactions__trigger:disabled{cursor:wait;opacity:.65}
.post-reactions[aria-busy="true"] .post-reactions__row{opacity:.72}
.post-reactions__status{margin:0}
.blog-signature{margin:4rem 0 0;padding-top:1rem;border-top:1px solid var(--border);color:color-mix(in srgb,var(--text) 62%,var(--background))}
.blog-signature--after-reactions{margin-top:.4rem}
.community-nav-badge{display:inline-grid;place-items:center;min-width:1.35rem;height:1.35rem;padding:0 .25rem;border-radius:999px;background:var(--accent);color:var(--button-text);font-size:.72rem;font-weight:750;line-height:1}
.community-nav-badge[hidden]{display:none}
.community-messages-link{position:relative;display:inline-flex;align-items:center;justify-content:center;min-width:2rem;min-height:2rem;color:inherit}
.community-messages-link__icon{display:block;width:1.3rem;height:1.3rem;background:currentColor;-webkit-mask:url("/assets/svg/envelope.svg") center/contain no-repeat;mask:url("/assets/svg/envelope.svg") center/contain no-repeat}
.community-messages-link .community-nav-badge{position:absolute;top:-.35rem;right:-.45rem;min-width:1.2rem;height:1.2rem;padding:0 .22rem;border:2px solid var(--background);font-size:.68rem}
.verified-blog-badge{display:inline-block;width:1.12em;height:1.12em;margin-inline-start:.22em;vertical-align:-.16em}
.verified-blog-badge--title{width:.68em;height:.68em;margin-inline-start:.18em;vertical-align:-.02em}
.community-nav{display:flex;flex-wrap:wrap;gap:.45rem;margin:1rem 0 1.4rem}
.community-nav a{display:inline-flex;align-items:center;gap:.4rem;padding:.45rem .72rem;border:1px solid var(--border);border-radius:999px;color:inherit;text-decoration:none;font-size:.88rem}
.community-nav a:hover,.community-thread-card:hover{border-color:color-mix(in srgb,var(--accent) 48%,var(--border));background:color-mix(in srgb,var(--accent) 5%,var(--background))}
.community-nav a span{display:grid;place-items:center;min-width:1.35rem;height:1.35rem;padding:0 .25rem;border-radius:999px;background:color-mix(in srgb,var(--accent) 13%,var(--background));color:var(--accent);font-size:.72rem;font-weight:750}
.community-admin-section,.community-conversation{margin:1rem 0 1.4rem;padding:1.1rem;border:1px solid var(--border);border-radius:14px;background:color-mix(in srgb,var(--text) 2%,var(--background))}
.community-section-heading,.community-conversation__heading{display:flex;align-items:center;justify-content:space-between;gap:1rem}
.community-section-heading h2,.community-conversation__heading h2{margin:.1rem 0;font-size:1.35rem}
.community-section-heading h3{margin:.1rem 0}
.community-eyebrow{margin:0;color:var(--accent);font-size:.73rem;font-weight:750;letter-spacing:.09em;text-transform:uppercase}
.community-status{display:inline-flex;align-items:center;gap:.25rem;padding:.2rem .62rem;border:1px solid var(--border);border-radius:999px;font-size:.78rem;font-weight:650;white-space:nowrap}
.community-thread-list{display:grid;gap:.3rem;margin:.5rem 0}
.community-thread-card{display:grid;gap:.22rem;padding:.55rem .7rem;border:1px solid var(--border);border-radius:11px;color:inherit;text-decoration:none;transition:background .15s,border-color .15s}
.community-thread-card--unread{border-inline-start:3px solid var(--accent)}
.community-thread-card__top{display:flex;align-items:center;justify-content:space-between;gap:.6rem}
.community-thread-card__preview{overflow:hidden;color:color-mix(in srgb,var(--text) 70%,var(--background));font-size:.88rem;text-overflow:ellipsis;white-space:nowrap}
.community-unread{padding:.12rem .48rem;border-radius:999px;background:color-mix(in srgb,var(--accent) 13%,var(--background));color:var(--accent);font-size:.72rem;font-weight:700}
.community-case{margin:.65rem 0;padding:.85rem;border:1px solid var(--border);border-radius:11px;background:var(--background)}
.community-case>summary{display:flex;align-items:center;justify-content:space-between;gap:1rem;cursor:pointer;list-style:none}
.community-case>summary::-webkit-details-marker{display:none}
.community-case>summary>span:first-child{display:grid;gap:.12rem}
.community-case>summary small,.community-announcement small{font-size:.8rem}
.community-case__form,.community-form,.community-reply{display:grid;gap:.45rem;margin:1rem 0 0}
.community-case__form textarea,.community-form textarea,.community-reply textarea{min-height:6rem}
.community-case__form button,.community-form button,.community-reply button{justify-self:start}
.community-case__inline-form{display:grid;grid-template-columns:minmax(0,1fr) auto;gap:.45rem;align-items:end;margin:1rem 0}
.community-case__inline-form label{grid-column:1/-1}
.community-case__inline-form select{margin:0}
.community-case__inline-form button{white-space:nowrap}
.community-verified-list{display:grid;gap:.25rem;padding:0;list-style:none}
.community-verified-list li{display:flex;align-items:center;justify-content:space-between;gap:.55rem;padding:.4rem 0;border-bottom:1px solid var(--border)}
.community-verified-list li span{display:grid;gap:.1rem}
.community-verified-list__actions{display:flex!important;align-items:center;justify-content:flex-end;gap:.45rem!important}
.community-verified-list__actions form{display:flex;align-items:center;gap:.35rem}
.community-verified-list__actions input{width:min(14rem,30vw);margin:0;padding:.4rem .55rem}
.community-verified-list__actions button,.community-announcement__actions button{padding:.42rem .65rem;font-size:.8rem}
.community-announcement-list{display:grid;gap:.35rem;margin-top:.45rem}
.community-announcement{display:grid;grid-template-columns:minmax(0,1fr) auto;align-items:center;gap:.55rem;margin:0;padding:.5rem .65rem;border:1px solid var(--border);border-radius:9px}
.community-announcement>div:first-child{display:grid;gap:.1rem}
.community-announcement__actions{display:flex;align-items:center;justify-content:flex-end;flex-wrap:nowrap;gap:.4rem}
.community-announcement__actions>form,.community-announcement__actions>details{flex:0 0 auto;margin:0}
.community-announcement__actions form{display:flex;align-items:center;gap:.3rem;width:auto}
.community-announcement__editor{position:relative}
.community-announcement__editor>summary{padding:.38rem .6rem;border:1px solid var(--border);border-radius:7px;cursor:pointer;font-size:.8rem;list-style:none}
.community-announcement__editor>summary::-webkit-details-marker{display:none}
.community-announcement__editor[open]>form{position:absolute;z-index:5;top:calc(100% + .35rem);right:0;display:grid;gap:.4rem;width:min(28rem,calc(100vw - 3rem));max-height:70vh;overflow:auto;padding:.8rem;border:1px solid var(--border);border-radius:11px;background:var(--background);box-shadow:0 12px 32px rgba(0,0,0,.18)}
.community-announcement__editor textarea{min-height:6rem}
.community-announcement__editor button{justify-self:start}
.community-reach-actions,.community-reach-state{display:flex;align-items:center;flex-wrap:wrap;gap:.4rem;margin:.65rem 0}
.community-reach-actions form,.community-reach-state form{margin:0}
.community-reach-state{justify-content:space-between;padding:.5rem .65rem;border:1px solid color-mix(in srgb,#b5772b 36%,var(--border));border-radius:8px;background:color-mix(in srgb,#d9a14b 8%,var(--background));font-size:.88rem}
.community-reach-hint{display:block;margin:-.35rem 0 .7rem;color:color-mix(in srgb,var(--text) 68%,var(--background))}
@media(max-width:700px){.community-announcement{grid-template-columns:1fr}.community-announcement__actions{justify-content:flex-start;flex-wrap:wrap}.community-verified-list li{align-items:flex-start;flex-direction:column}.community-verified-list__actions{flex-wrap:wrap;justify-content:flex-start}}
.community-announcement-banner{margin:1rem 0;padding:1rem 1.1rem;border:1px solid color-mix(in srgb,var(--accent) 35%,var(--border));border-inline-start:4px solid var(--accent);border-radius:12px;background:color-mix(in srgb,var(--accent) 7%,var(--background))}
.community-announcement-banner h2{margin:.2rem 0 .45rem;font-size:1.22rem}
.community-announcement-banner p:last-child{margin-bottom:0}
.community-message-list{display:grid;gap:.45rem;margin:.65rem 0}
.community-message{margin:0;padding:.65rem .75rem;border:1px solid var(--border);border-radius:11px;background:var(--background)}
.community-message--admin{border-inline-start:3px solid var(--accent)}
.community-message>header{display:flex;align-items:center;justify-content:space-between;gap:.75rem;margin:-.65rem -.75rem .4rem;padding:.45rem .75rem;border:0;border-bottom:1px solid var(--border);font-size:.85rem}
.community-message time{color:color-mix(in srgb,var(--text) 60%,var(--background));font-size:.76rem}
.community-message__body p{margin:.35rem 0}
.community-message__body>:first-child{margin-top:0}
.community-message__body>:last-child{margin-bottom:0}
.community-reply{padding-top:1rem;border-top:1px solid var(--border)}
.verified-blog-status{display:flex;align-items:center;gap:.55rem;padding:.7rem .8rem;border:1px solid color-mix(in srgb,var(--accent) 27%,var(--border));border-radius:10px;background:color-mix(in srgb,var(--accent) 5%,var(--background))}
.post-report{margin:.65rem 0 1rem;padding:.8rem 1rem;border:1px solid var(--border);border-radius:11px;background:color-mix(in srgb,var(--text) 2%,var(--background))}
.post-report[hidden]{display:none}
.post-report>p{margin:.65rem 0;color:color-mix(in srgb,var(--text) 70%,var(--background));font-size:.88rem}
.post-report form{display:grid;gap:.4rem;margin:.75rem 0 0}
.post-report form textarea{min-height:6rem}
.post-report form button{justify-self:start}
@media(max-width:520px){.community-admin-section,.community-conversation{padding:.8rem}.community-case>summary{align-items:flex-start}.community-case__inline-form{grid-template-columns:1fr}.community-case__inline-form label{grid-column:auto}.community-case__inline-form button{justify-self:start}.community-section-heading,.community-conversation__heading{align-items:flex-start}}
@keyframes reaction-picker-in{from{opacity:0;transform:translateY(-.25rem) scale(.98)}to{opacity:1;transform:translateY(0) scale(1)}}
.editor-reactions-note{padding:.7rem .8rem;border-left:3px solid var(--accent);border-radius:.35rem;background:color-mix(in srgb,var(--accent) 8%,var(--surface));font-size:.82rem}
@media(max-width:360px){.post-reactions__picker{gap:.12rem;padding:.28rem}.post-reactions__option{width:2.35rem;height:2.4rem}}
@media(prefers-reduced-motion:reduce){.post-reactions__trigger,.post-reactions__option,.post-report__trigger{transition:none}.post-reactions__trigger:hover,.post-reactions__option:hover,.post-report__trigger:hover{transform:none}.post-reactions__picker{animation:none}}
.image-reveal{opacity:0;background-color:color-mix(in srgb,var(--text) 7%,var(--background));background-image:linear-gradient(100deg,transparent 30%,color-mix(in srgb,var(--text) 14%,var(--background)) 50%,transparent 70%);background-size:200% 100%;animation:image-reveal-shimmer 1.25s ease-in-out infinite;transition:opacity .2s ease-out}
.image-reveal--ready{opacity:1;animation:none;background:none}
.image-reveal--error{opacity:0;animation:none;background-image:none}
@keyframes image-reveal-shimmer{to{background-position:-200% 0}}
@media(prefers-reduced-motion:reduce){.image-reveal{animation:none;background-image:none}.image-reveal--ready{transition:none}}
.dashboard-link__icon{display:block;width:1.3rem;height:1.3rem;background:currentColor;-webkit-mask:url("/assets/svg/display.svg") center/contain no-repeat;mask:url("/assets/svg/display.svg") center/contain no-repeat}
.settings-link__icon{display:block;width:1.3rem;height:1.3rem;background:currentColor;-webkit-mask:url("/assets/svg/gear.svg") center/contain no-repeat;mask:url("/assets/svg/gear.svg") center/contain no-repeat}
</style>
<noscript><style>.image-reveal{opacity:1!important;animation:none!important;background:none!important}</style></noscript>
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
<link rel="stylesheet" href="/assets/toasts.css?v=<?= (int)filemtime(__DIR__ . '/../public/assets/toasts.css') ?>">
</head><body<?= $name === 'editor' ? ' class="editor-page"' : ($name === 'dashboard' ? ' class="dashboard-page"' : '') ?>>
<div id="toast-stack" class="toast-stack" role="region" aria-label="Notifications" aria-live="polite"></div>
<header>
    <a href="<?= \Inklet\Core\Security::e($brandUrl) ?>" class="site-brand"><img class="image-reveal" data-image-reveal src="<?= \Inklet\Core\Security::e($headerLogoUrl) ?>" alt="" width="<?= $headerLogoWidth ?>" height="<?= $headerLogoHeight ?>" decoding="async" fetchpriority="high" style="max-width:3rem;max-height:2.5rem;object-fit:contain;vertical-align:middle"> <strong><?= \Inklet\Core\Security::e($headerTitle) ?></strong><?php if ($showVerifiedBlogBadge): ?><img class="verified-blog-badge image-reveal" data-image-reveal src="/assets/svg/verified-writing-badge.svg" alt="Verified blog" title="Verified blog"><?php endif; ?></a>
    <nav>
        <?php if (empty($setup)): ?>
            <?php if (!empty($_SESSION['user_id'])): ?>
                <a href="/dashboard" aria-label="Dashboard" title="Dashboard"><span class="dashboard-link__icon" aria-hidden="true"></span></a><a href="/messages" aria-label="<?= $communityUnreadCount > 0 ? 'Messages, ' . $communityUnreadCount . ' unread' : 'Messages' ?>" title="<?= $communityUnreadCount > 0 ? $communityUnreadCount . ' unread' : 'Messages' ?>"><span class="community-messages-link__icon" aria-hidden="true"></span><span class="community-nav-badge" data-unread-count aria-hidden="true" <?= $communityUnreadCount > 0 ? '' : 'hidden' ?>><?= $communityUnreadCount > 99 ? '99+' : $communityUnreadCount ?></span></a><a href="/settings" aria-label="Settings" title="Settings"><span class="settings-link__icon" aria-hidden="true"></a>
            <?php else: ?>
                <a href="/login">Log in</a><?php if (registration_allowed()): ?><a href="/register">Register</a><?php endif; ?>
            <?php endif; ?>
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
<?php if ($name === 'admin'): ?><script src="/assets/admin-tabs.js" defer></script><?php endif; ?>
<?php if (in_array($name, ['admin', 'account', 'blogs'], true)): ?><script src="/assets/confirm-dialog.js" defer></script><?php endif; ?>
<?php if ($name === 'editor'): ?><script src="/assets/editor.js?v=<?= (int)filemtime(__DIR__ . '/../public/assets/editor.js') ?>" defer></script><?php endif; ?>
<?php if ($name === 'blog_settings'): ?><script src="/assets/blog-settings.js" defer></script><?php endif; ?>
<?php if ($name === 'dashboard'): ?><script src="/assets/dashboard.js" defer></script><?php endif; ?>
<?php if (!empty($_SESSION['user_id'])): ?><script src="/assets/community-nav.js?v=<?= (int)filemtime(__DIR__ . '/../public/assets/community-nav.js') ?>" defer></script><?php endif; ?>
<?php if (in_array($name, ['blog', 'home'], true)
    || ($name === 'error' && in_array($errorKind ?? '', ['empty-blog', 'empty-instance'], true))): ?><script src="/assets/blog-live.js" defer></script><?php endif; ?>
<?php if ($name === 'post'): ?><script src="/assets/reading-progress.js" defer></script><?php if (!empty($reactionsEnabled) && empty($isDraftPreview)): ?><script src="/assets/reactions.js?v=<?= (int)filemtime(__DIR__ . '/../public/assets/reactions.js') ?>" defer></script><?php endif; ?><?php if (!empty($reportEnabled) && empty($isDraftPreview)): ?><script src="/assets/post-report.js?v=<?= (int)filemtime(__DIR__ . '/../public/assets/post-report.js') ?>" defer></script><?php endif; ?><?php endif; ?>
<script src="/assets/toasts.js?v=<?= (int)filemtime(__DIR__ . '/../public/assets/toasts.js') ?>" defer></script>
<script src="/assets/image-reveal.js?v=<?= (int)filemtime(__DIR__ . '/../public/assets/image-reveal.js') ?>" defer></script>
</body></html>
