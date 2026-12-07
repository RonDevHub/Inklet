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
$headerTitle = is_array($blog ?? null) ? $blog['title'] : setting('service_name', 'Inklet');
$pageTitle = is_string($title ?? null)
    ? $title
    : (is_array($post ?? null)
        ? (string)$post['title'] . ' · ' . $headerTitle
        : $headerTitle);
$metaDescription = is_array($post ?? null) && !empty($post['excerpt'])
    ? (string)$post['excerpt']
    : (is_array($blog ?? null) ? (string)($blog['description'] ?? '') : setting('service_name', 'Inklet'));
$canonicalPath = is_array($post ?? null) && isset($post['blog_slug'], $post['slug'])
    ? '/blog/' . rawurlencode((string)$post['blog_slug']) . '/' . rawurlencode((string)$post['slug'])
    : (is_array($blog ?? null) ? '/blog/' . rawurlencode((string)$blog['slug']) : '/');
if ($name === 'blog' && $page > 1) {
    $canonicalPath .= '?page=' . $page;
}
?>
<!doctype html>
<html lang="de">
<head>
<meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1">
<title><?= \Inklet\Core\Security::e($pageTitle) ?></title>
<meta name="color-scheme" content="light dark">
<link rel="icon" href="<?= \Inklet\Core\Security::e($blogFavicon === null ? '/assets/favicon.svg' : '/media/' . $blogFavicon) ?>"<?= $blogFavicon === null ? ' type="image/svg+xml"' : ' type="image/png"' ?>>
<link rel="canonical" href="<?= \Inklet\Core\Security::e($siteUrl . $canonicalPath) ?>">
<meta name="description" content="<?= \Inklet\Core\Security::e(mb_substr($metaDescription, 0, 300)) ?>">
<meta property="og:type" content="<?= is_array($post ?? null) ? 'article' : 'website' ?>">
<meta property="og:title" content="<?= \Inklet\Core\Security::e($pageTitle) ?>">
<meta property="og:description" content="<?= \Inklet\Core\Security::e(mb_substr($metaDescription, 0, 300)) ?>">
<meta property="og:url" content="<?= \Inklet\Core\Security::e($siteUrl . $canonicalPath) ?>">
<?php if ($ogImage !== null): ?><meta property="og:image" content="<?= \Inklet\Core\Security::e($siteUrl . '/media/' . $ogImage) ?>"><?php endif; ?>
<meta name="twitter:card" content="<?= $ogImage === null ? 'summary' : 'summary_large_image' ?>">
<style>
:root{font-family:ui-serif,Georgia,serif;color:<?= \Inklet\Core\Security::e($palette['text']) ?>;background:<?= \Inklet\Core\Security::e($palette['background']) ?>;line-height:1.7}*{box-sizing:border-box}body{margin:0}a{color:<?= \Inklet\Core\Security::e($palette['accent']) ?>;text-decoration-thickness:1px;text-underline-offset:3px}header,main,footer{max-width:760px;margin:auto;padding:1.25rem}header{display:flex;justify-content:space-between;border-bottom:1px solid #ddd}header a{text-decoration:none}h1,h2{line-height:1.2}h1{font-size:clamp(2rem,6vw,3rem)}article{margin:2.5rem 0}input,textarea,select{width:100%;padding:.75rem;border:1px solid #bbb;border-radius:5px;background:transparent;color:inherit;font:inherit;margin:.25rem 0 1rem}textarea{min-height:320px}button,.button{border:0;border-radius:5px;background:<?= \Inklet\Core\Security::e($palette['accent']) ?>;color:<?= $palette['text'] === '#e8e5df' ? '#171918' : '#fff' ?>;padding:.7rem 1rem;font:inherit;cursor:pointer}small,.muted{color:#777}nav{display:flex;gap:1rem;align-items:center;flex-wrap:wrap}pre,code{font-family:ui-monospace,monospace}pre{overflow:auto;background:#eee;padding:1rem}.error{color:#a22}.post-body img{max-width:100%}.post-body{overflow-wrap:anywhere}footer{border-top:1px solid #ddd;margin-top:4rem;color:#777}.admin-tabs{display:flex;gap:.5rem;flex-wrap:wrap;margin:1.5rem 0}.admin-tabs button[aria-selected="true"]{outline:2px solid currentColor}.admin-tab-panel[hidden]{display:none}.admin-disabled{opacity:.5}.editor-grid{display:grid;grid-template-columns:1fr 1fr;gap:1rem}.editor-grid textarea{min-height:28rem}.editor-grid section{min-width:0}.editor-grid #editor-preview{border:1px solid #bbb;border-radius:5px;padding:1rem;min-height:28rem;overflow-wrap:anywhere}
.editor-grid.preview-hidden{grid-template-columns:1fr}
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
@media(prefers-color-scheme:dark){input,textarea,select{border-color:#555}pre{background:#242827}header,footer{border-color:#444}}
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
.editor-toolbar{position:relative;padding:.6rem clamp(1rem,3vw,2rem);border-bottom:1px solid var(--border)}
.editor-tool-group+.editor-tool-group{border-left:1px solid var(--border);padding-left:.5rem}.editor-options{margin-left:auto}
.writing-editor .editor-icon{display:inline-flex;align-items:center;justify-content:center;width:2.75rem;height:2.75rem;padding:.65rem;border:0;border-radius:6px;cursor:pointer;background:transparent;color:var(--ink)}
.writing-editor[data-theme="dark"] .editor-icon{color:var(--ink)}
.writing-editor .editor-icon:hover,.writing-editor .editor-icon[aria-pressed="true"],.editor-options[open] summary{background:var(--surface)}
.editor-icon svg{width:1.3rem;height:1.3rem}.editor-options summary{list-style:none}.editor-options summary::-webkit-details-marker{display:none}
.editor-options-panel{position:absolute;z-index:2;right:1rem;top:calc(100% + .35rem);width:min(28rem,calc(100vw - 2rem));max-height:calc(100dvh - 5rem);overflow:auto;padding:1.25rem;border:1px solid var(--border);border-radius:8px;background:var(--paper);box-shadow:0 12px 32px #0003}
.editor-options-panel h2{font-size:1.2rem}.editor-options-panel a{color:var(--accent)}
.editor-grid{display:flex;flex:1;min-height:0}.editor-grid textarea,.editor-grid section{width:100%;min-height:calc(100vh - 5rem);min-height:calc(100dvh - 5rem);margin:0;border:0;border-radius:0;padding:clamp(1.5rem,4vw,4rem);font-size:1.1rem;line-height:1.8}
.editor-grid textarea{resize:none}.editor-grid section{background:var(--surface);overflow-wrap:anywhere}
.editor-grid textarea[hidden],.editor-grid section[hidden]{display:none}
.editor-grid #editor-preview{border:0;padding:0;min-height:0}
.writing-editor #editor-status:not(:empty),.writing-editor .error{margin:.5rem 1rem}
.editor-tags{justify-content:flex-start}.editor-tag{font-size:.9rem}.editor-actions{justify-content:flex-start}
.editor-tag[aria-pressed="true"]{outline:2px solid currentColor;outline-offset:2px}
.writing-editor pre{background:var(--surface)}.writing-editor :focus-visible{outline:3px solid var(--accent);outline-offset:3px}
.dashboard-toolbar{ display: flex; flex-wrap: wrap; align-items: center; gap: 0.4rem; margin: 0.75rem 0;}
<?php endif; ?>
</style>
<?= $head_code ?? '' ?>
<style id="admin-custom-css"><?= setting('admin_css', '') ?></style>
<?= setting('admin_head_code', '') ?>
<link rel="alternate" type="application/rss+xml" title="<?= \Inklet\Core\Security::e(setting('service_name', 'Inklet')) ?> RSS" href="<?= \Inklet\Core\Security::e($siteUrl . $rssPath) ?>">
<link rel="alternate" type="application/atom+xml" title="<?= \Inklet\Core\Security::e(setting('service_name', 'Inklet')) ?> Atom" href="<?= \Inklet\Core\Security::e($siteUrl . '/atom.xml') ?>">
</head><body<?= $name === 'editor' ? ' class="editor-page"' : '' ?>>
<header>
    <a href="/" class="site-brand"><?php if ($siteLogo !== null): ?><img src="/media/<?= \Inklet\Core\Security::e($siteLogo) ?>" alt="" style="max-width:3rem;max-height:2.5rem;object-fit:contain;vertical-align:middle"><?php endif; ?> <strong><?= \Inklet\Core\Security::e($headerTitle) ?></strong></a>
    <nav>
        <?php if (empty($setup)): ?>
            <?php if (!empty($_SESSION['user_id'])): ?>
                <a href="/dashboard">Dashboard</a><a href="/settings">Settings</a><a href="/settings/security">Security</a>
            <?php else: ?>
                <a href="/login">Log in</a><?php if (registration_allowed()): ?><a href="/register">Register</a><?php endif; ?>
            <?php endif; ?>
            <a href="<?= \Inklet\Core\Security::e($rssPath) ?>">RSS</a><a href="/atom.xml">Atom</a>
            <a href="/dokumentation">Writing Instructions</a>
        <?php endif; ?>
    </nav>
</header>
<main><?php require __DIR__ . '/' . $name . '.php'; ?></main>
<footer>Published with <a href="https://codeberg.org/RonDevHub/Inklet" target="_blank" noreferrer noopener>Inklet</a> · <a href="/">Homepage</a> · <a href="/dokumentation">Writing Instructions</a> · <a href="<?= \Inklet\Core\Security::e($rssPath) ?>">RSS</a> · <a href="/atom.xml">Atom</a><br><b>Inklet</b> was created with a lot of ♥️ and care by <a href="https://rondev.de/" target="_blank" noreferrer noopener>RonDev</a></footer>
<?= $footer_code ?? '' ?>
<?= setting('admin_footer_code', '') ?>
<?php if ($name === 'admin'): ?><script src="/assets/admin-tabs.js" defer></script><?php endif; ?>
<?php if ($name === 'editor'): ?><script src="/assets/editor.js" defer></script><?php endif; ?>
<?php if ($name === 'blog_settings'): ?><script src="/assets/blog-settings.js" defer></script><?php endif; ?>
</body></html>
