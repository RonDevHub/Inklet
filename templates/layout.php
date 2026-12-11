<?php
declare(strict_types=1);
$siteUrl = rtrim((string)\Inklet\Core\App::config('url'), '/');
$siteAssetsProvided = isset($siteAssets) && is_array($siteAssets);
$siteAssets = $siteAssetsProvided ? $siteAssets : [];
if (!$siteAssetsProvided) {
    foreach (\Inklet\Core\Database::connection()->query('SELECT kind,filename,mime_type FROM site_assets')->fetchAll() as $asset) {
        $siteAssets[$asset['kind']] = $asset;
    }
}
$blogImages = isset($images) && is_array($images) ? $images : [];
$blogFavicon = $blogImages['favicon']['filename'] ?? null;
if (!is_string($blogFavicon) || preg_match('/^[a-f0-9]{64}\.png$/', $blogFavicon) !== 1) {
    $blogFavicon = null;
}
$siteLogo = $siteAssets['logo']['filename'] ?? null;
if (!is_string($siteLogo) || preg_match('/^[a-f0-9]{64}\.(?:jpg|png|webp|gif)$/', $siteLogo) !== 1) {
    $siteLogo = null;
}
$blogLogo = $blogImages['logo']['filename'] ?? null;
if (!is_string($blogLogo) || preg_match('/^[a-f0-9]{64}\.(?:jpg|png|webp|gif)$/', $blogLogo) !== 1) {
    $blogLogo = null;
}
$headerLogo = $blogLogo ?? $siteLogo;
$headerLogoUrl = $headerLogo === null ? '/assets/favicon.svg' : '/media/' . $headerLogo;
$ogImage = $blogImages['og_image']['filename'] ?? $siteAssets['og_image']['filename'] ?? null;
if (!is_string($ogImage) || preg_match('/^[a-f0-9]{64}\.(?:jpg|png|webp|gif)$/', $ogImage) !== 1) {
    $ogImage = null;
}
$feedSlug = $blog['slug'] ?? $post['blog_slug'] ?? null;
$rssPath = is_string($feedSlug) && $feedSlug !== ''
    ? '/blog/' . rawurlencode($feedSlug) . '/feed.xml'
    : '/feed.xml';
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
$palette = $palettes[$blog['theme'] ?? 'paper'] ?? $palettes['paper'];
foreach (['accent' => 'accent_color', 'background' => 'background_color', 'text' => 'text_color'] as $color => $field) {
    if (isset($blog[$field]) && is_string($blog[$field]) && preg_match('/^#[0-9a-fA-F]{6}$/', $blog[$field]) === 1) {
        $palette[$color] = strtolower($blog[$field]);
    }
}
$siteName = trim(setting('service_name', 'Inklet')) ?: 'Inklet';
$headerTitle = is_array($blog ?? null) ? (string)$blog['title'] : $siteName;
$brandUrl = is_array($blog ?? null) && isset($blog['slug'])
    ? blog_path((string)$blog['slug'])
    : '/';
$pageTitle = is_string($title ?? null)
    ? $title
    : (is_array($post ?? null)
        ? (string)$post['title'] . ' · ' . $headerTitle
        : (is_array($blog ?? null)
            ? $headerTitle . ' · ' . $siteName
            : ($name === 'tag' && is_string($tag ?? null) ? 'Tag: #' . $tag . ' · ' . $siteName : $siteName)));
$descriptionSource = 'A calm, privacy-focused platform for independent blogs.';
if (is_array($post ?? null)) {
    $descriptionSource = !empty($post['excerpt'])
        ? html_entity_decode(strip_tags((string)$post['excerpt']), ENT_QUOTES | ENT_HTML5, 'UTF-8')
        : (is_string($html ?? null) ? html_entity_decode(strip_tags($html), ENT_QUOTES | ENT_HTML5, 'UTF-8') : '');
} elseif (is_array($blog ?? null)) {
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
if (is_array($blog ?? null) && isset($blog['slug'])) {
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
<html lang="de">
<head>
<meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1">
<title><?= \Inklet\Core\Security::e($pageTitle) ?></title>
<meta name="color-scheme" content="light dark">
<link rel="icon" href="<?= \Inklet\Core\Security::e($blogFavicon === null ? '/assets/favicon.svg' : '/media/' . $blogFavicon) ?>"<?= $blogFavicon === null ? ' type="image/svg+xml"' : ' type="image/png"' ?>>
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
:root{font-family:ui-serif,Georgia,serif;color:<?= \Inklet\Core\Security::e($palette['text']) ?>;background:<?= \Inklet\Core\Security::e($palette['background']) ?>;line-height:1.7}*{box-sizing:border-box}body{margin:0}a{color:<?= \Inklet\Core\Security::e($palette['accent']) ?>;text-decoration-thickness:1px;text-underline-offset:3px}header,main,footer{max-width:760px;margin:auto;padding:1.25rem}header{display:flex;justify-content:space-between;border-bottom:1px solid #ddd}header a{text-decoration:none}h1,h2{line-height:1.2}h1{font-size:clamp(2rem,6vw,3rem)}article{margin:2.5rem 0}input,textarea,select{width:100%;padding:.75rem;border:1px solid #bbb;border-radius:5px;background:transparent;color:inherit;font:inherit;margin:.25rem 0 1rem}textarea{min-height:320px}button,.button{border:0;border-radius:5px;background:<?= \Inklet\Core\Security::e($palette['accent']) ?>;color:<?= $palette['text'] === '#e8e5df' ? '#171918' : '#fff' ?>;padding:.7rem 1rem;font:inherit;cursor:pointer}small,.muted{color:#777}nav{display:flex;gap:1rem;align-items:center;flex-wrap:wrap}pre,code{font-family:ui-monospace,monospace}pre{overflow:auto;background:#eee;padding:1rem}.error{color:#a22}.post-body img,.post-body audio{max-width:100%}.post-body{overflow-wrap:anywhere}footer{border-top:1px solid #ddd;margin-top:4rem;color:#777}.reading-progress{position:fixed;inset:0 0 auto;height:3px;z-index:9999;background:rgba(128,128,128,.25);pointer-events:none}.reading-progress>span{display:block;width:0;height:100%;background:var(--reading-accent);transition:width .1s linear}@media(prefers-reduced-motion:reduce){.reading-progress>span{transition:none}}.admin-tabs{display:flex;gap:.5rem;flex-wrap:wrap;margin:1.5rem 0}.admin-tabs button[aria-selected="true"]{outline:2px solid currentColor}.admin-tab-panel[hidden]{display:none}.admin-disabled{opacity:.5}.editor-grid{display:grid;grid-template-columns:1fr 1fr;gap:1rem}.editor-grid textarea{min-height:28rem}.editor-grid section{min-width:0}.editor-grid #editor-preview{border:1px solid #bbb;border-radius:5px;padding:1rem;min-height:28rem;overflow-wrap:anywhere}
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
.post-body .task-list-checkbox{width:auto;margin:0 .5rem 0 0;vertical-align:middle;accent-color:<?= \Inklet\Core\Security::e($palette['accent']) ?>;cursor:pointer}
.post-body .footnote-link-sidenote{display:none}
.post-body .footnote-sidenote{display:none}
@media(min-width:1280px){
    .post-body .footnotes.footnotes-margin{display:none}
    .post-body .footnote-reference.footnote-margin{position:relative;display:inline-block}
    .post-body .footnote-link-endnote{display:none}
    .post-body .footnote-link-sidenote{display:inline}
    .post-body .footnote-sidenote{display:block;position:absolute;z-index:1;top:-.5rem;left:calc(100% + 1.5rem);width:14rem;padding:.55rem .75rem;border-left:2px solid <?= \Inklet\Core\Security::e($palette['accent']) ?>;border-radius:0 4px 4px 0;background:color-mix(in srgb, <?= \Inklet\Core\Security::e($palette['accent']) ?> 8%, <?= \Inklet\Core\Security::e($palette['background']) ?>);font-size:.82rem;line-height:1.45;white-space:normal}
}
.post-body blockquote,.editor-grid #editor-preview blockquote{margin:1.75rem 0;padding:.75rem 1.25rem;border-inline-start:4px solid <?= \Inklet\Core\Security::e($palette['accent']) ?>;border-radius:0 6px 6px 0;background:color-mix(in srgb, <?= \Inklet\Core\Security::e($palette['accent']) ?> 10%, transparent);font-style:italic}
.post-body blockquote > :first-child,.editor-grid #editor-preview blockquote > :first-child{margin-top:0}
.post-body blockquote > :last-child,.editor-grid #editor-preview blockquote > :last-child{margin-bottom:0}
.post-list{ display: flex; flex-direction: column; gap: 0.35rem;}
.post-card{ margin: 0; border: 1px solid rgba(128, 128, 128, 0.25); border-radius: 5px; padding: 0.55rem 0.85rem; background: rgba(128, 128, 128, 0.03); transition: border-color 0.15s ease;}
.post-card:hover{ border-color: rgba(128, 128, 128, 0.5);}
.post-card__header{ display: flex; justify-content: space-between; align-items: center; gap: 0.75rem;}
.post-card__title-group{ display: flex; align-items: center; gap: 0.45rem; flex-wrap: wrap; min-width: 0;}
.post-card__title{ font-size: 0.98rem;}
.post-card__badge{ font-size: 0.7rem; text-transform: uppercase; letter-spacing: 0.04em; padding: 0.08rem 0.38rem; border-radius: 3px; border: 1px solid rgba(128, 128, 128, 0.3); opacity: 0.8;}
.post-card__actions{ display: flex; align-items: center; gap: 0.65rem; font-size: 0.86rem; flex-shrink: 0;}
.post-card__inline-form{ display: inline; margin: 0;}
.post-card__link{ background: none; border: none; padding: 0; font: inherit; color: inherit; text-decoration: underline; cursor: pointer; opacity: 0.8;}
.post-card__link:hover{ opacity: 1;}
.post-card__link--danger:hover{ color: #e5484d;}
.post-card__meta{ margin-top: 0.5rem; padding-top: 0.45rem; border-top: 1px solid rgba(128, 128, 128, 0.18); font-size: 0.84rem;}
.post-card__mastodon-row{ margin: 0.15rem 0;}
.post-card__status{ font-family: monospace; opacity: 0.85;}
.post-card__queue-form{ margin-top: 0.4rem;}
.post-card__btn{ font-size: 0.78rem; padding: 0.2rem 0.5rem; border-radius: 4px; border: 1px solid rgba(128, 128, 128, 0.4); background: transparent; color: inherit; cursor: pointer;}
.post-card__btn:hover{ background: rgba(128, 128, 128, 0.15);}
@media(max-width:700px){.editor-grid{grid-template-columns:1fr}}
@media(prefers-color-scheme:dark){input,textarea,select{border-color:#555}pre{background:#242827;color:#f1f1f1}header,footer{border-color:#444}}
.dashboard-toolbar{display:flex;flex-wrap:wrap;align-items:center;gap:.4rem;margin:.75rem 0}
.dashboard-post-controls{display:flex;justify-content:space-between;align-items:center;gap:1rem;margin:.75rem 0}
.dashboard-post-controls nav{margin:0}
.dashboard-search{display:flex;align-items:center;gap:.4rem;flex:1;max-width:28rem;margin:0}
.dashboard-search input{min-width:0;margin:0;padding:.45rem .65rem}
.dashboard-search button{padding:.45rem .75rem;white-space:nowrap}
.sr-only{position:absolute;width:1px;height:1px;padding:0;margin:-1px;overflow:hidden;clip:rect(0,0,0,0);white-space:nowrap;border:0}
.dashboard-bulk-delete{display:flex;margin:0}
.dashboard-bulk-delete[hidden]{display:none}
.dashboard-delete-button{display:inline-flex;align-items:center;justify-content:center;width:2.5rem;height:2.5rem;padding:.45rem;border:1px solid rgba(128,128,128,.5);border-radius:5px;background:transparent;color:inherit;cursor:pointer}
.dashboard-delete-button:hover{background:#e5484d;color:#fff}
.dashboard-delete-button svg{display:block;width:1.35rem;height:1.35rem}
@media(max-width:700px){.dashboard-post-controls{align-items:stretch;flex-wrap:wrap}.dashboard-search{order:3;flex-basis:100%;max-width:none}.dashboard-bulk-delete{margin-left:auto}}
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
@media(max-width:700px){.editor-publish-menu{position:fixed;top:50%;right:auto;left:50%;transform:translate(-50%,-50%);max-height:calc(100vh - 2rem);max-height:calc(100dvh - 2rem);overflow-y:auto}}
.editor-schedule-status{margin:.5rem 1rem;font-size:.85rem}
.editor-grid{display:flex;flex:1;min-height:0}.editor-grid textarea,.editor-grid section{width:100%;min-height:calc(100vh - 5rem);min-height:calc(100dvh - 5rem);margin:0;border:0;border-radius:0;padding:clamp(1.5rem,4vw,4rem);font-size:1.1rem;line-height:1.8}
.editor-grid textarea{resize:none}.editor-grid section{padding:1.25rem;background:var(--surface);overflow-wrap:anywhere}
.editor-grid textarea[hidden],.editor-grid section[hidden]{display:none}
.editor-grid #editor-preview{border:0;padding:0;min-height:0;width:100%;max-width:720px;margin-inline:auto}
.writing-editor #editor-status:not(:empty),.writing-editor .error{margin:.5rem 1rem}
.editor-tags{justify-content:flex-start}.editor-tag{font-size:.9rem}.editor-actions{justify-content:flex-start}
.editor-tag[aria-pressed="true"]{outline:2px solid currentColor;outline-offset:2px}
.writing-editor pre{background:var(--surface)}.writing-editor :focus-visible{outline:3px solid var(--accent);outline-offset:3px}
<?php endif; ?>
</style>
<?= $head_code ?? '' ?>
<style id="admin-custom-css"><?= setting('admin_css', '') ?></style>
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
</head><body<?= $name === 'editor' ? ' class="editor-page"' : '' ?>>
<header>
    <a href="<?= \Inklet\Core\Security::e($brandUrl) ?>" class="site-brand"><img src="<?= \Inklet\Core\Security::e($headerLogoUrl) ?>" alt="" style="max-width:3rem;max-height:2.5rem;object-fit:contain;vertical-align:middle"> <strong><?= \Inklet\Core\Security::e($headerTitle) ?></strong></a>
    <nav>
        <?php if (empty($setup)): ?>
            <?php if (!empty($_SESSION['user_id'])): ?>
                <a href="/dashboard">Dashboard</a><a href="/settings">Settings</a><a href="/settings/security">Security</a>
            <?php else: ?>
                <a href="/login">Log in</a><?php if (registration_allowed()): ?><a href="/register">Register</a><?php endif; ?>
            <?php endif; ?>
            <a href="<?= \Inklet\Core\Security::e($rssPath) ?>">RSS</a><a href="/atom.xml">Atom</a>
            
        <?php endif; ?>
    </nav>
</header>
<main><?php require __DIR__ . '/' . $name . '.php'; ?></main>
<footer>Published with <a href="https://codeberg.org/RonDevHub/Inklet" target="_blank" noreferrer noopener>Inklet</a> · <a href="/">Homepage</a> · <a href="/dokumentation">Writing Instructions</a> · <a href="<?= \Inklet\Core\Security::e($rssPath) ?>">RSS</a> · <a href="/atom.xml">Atom</a><br><b>Inklet</b> was created with a lot of ♥️ and care by <a href="https://rondev.de/" target="_blank" rel="noreferrer noopener">RonDev</a> · <a href="https://rondev.de/donate" target="_blank" rel="noreferrer noopener">Donate</a></footer>
<?= $footer_code ?? '' ?>
<?= setting('admin_footer_code', '') ?>
<?php if ($name === 'admin'): ?><script src="/assets/admin-tabs.js" defer></script><?php endif; ?>
<?php if ($name === 'editor'): ?><script src="/assets/editor.js" defer></script><?php endif; ?>
<?php if ($name === 'blog_settings'): ?><script src="/assets/blog-settings.js" defer></script><?php endif; ?>
<?php if ($name === 'dashboard'): ?><script src="/assets/dashboard.js" defer></script><?php endif; ?>
<?php if ($name === 'post'): ?><script src="/assets/reading-progress.js" defer></script><?php endif; ?>
</body></html>
