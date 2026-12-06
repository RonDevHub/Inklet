<?php
declare(strict_types=1);
$themeColors = [
    'paper' => ['accent' => '#315f56', 'background' => '#faf9f6', 'text' => '#252525'],
    'midnight' => ['accent' => '#9bc9bb', 'background' => '#171918', 'text' => '#e8e5df'],
    'forest' => ['accent' => '#315b3c', 'background' => '#f0f3ec', 'text' => '#202820'],
    'rose' => ['accent' => '#9b4d69', 'background' => '#fff5f7', 'text' => '#30232a'],
];
$defaults = $themeColors[$blog['theme'] ?? 'paper'] ?? $themeColors['paper'];
?>
<h1>Blog-Design</h1>
<?php if (!empty($error)): ?><p class="error"><?= \Inklet\Core\Security::e($error) ?></p><?php endif; ?>
<?php if (!empty($saved)): ?><p>The blog settings have been saved.</p><?php endif; ?>
<form method="post" action="/settings/blog" enctype="multipart/form-data">
    <input type="hidden" name="_csrf" value="<?= \Inklet\Core\Security::csrf() ?>">
    <label for="blog_title">Blog title</label>
    <input id="blog_title" name="title" maxlength="190" required value="<?= \Inklet\Core\Security::e($blog['title']) ?>">
    <label for="blog_description">Description</label>
    <textarea id="blog_description" name="description" maxlength="1000"><?= \Inklet\Core\Security::e($blog['description'] ?? '') ?></textarea>
    <label for="blog_signature">Blog signature under each post (max. 2000 characters)</label>
    <textarea id="blog_signature" name="signature" maxlength="2000"><?= \Inklet\Core\Security::e($blogSignature ?? '') ?></textarea>
    <label for="blog_theme">Color scheme</label>
    <select id="blog_theme" name="theme">
        <?php foreach (['paper' => 'Paper', 'midnight' => 'Midnight', 'forest' => 'Forest', 'rose' => 'Rose'] as $theme => $label): ?>
            <option value="<?= \Inklet\Core\Security::e($theme) ?>" <?= ($blog['theme'] ?? 'paper') === $theme ? 'selected' : '' ?>><?= \Inklet\Core\Security::e($label) ?></option>
        <?php endforeach; ?>
    </select>
    <label for="accent_color">Accent color (empty = default)</label>
    <input id="accent_color" name="accent_color" type="color" data-color="accent" data-has-custom="<?= $blog['accent_color'] ? '1' : '0' ?>" value="<?= \Inklet\Core\Security::e($blog['accent_color'] ?: $defaults['accent']) ?>">
    <label><input type="checkbox" name="clear_accent_color" data-reset-color="accent" value="1"> Reset accent color to default</label>
    <label for="background_color">Background color (empty = default)</label>
    <input id="background_color" name="background_color" type="color" data-color="background" data-has-custom="<?= $blog['background_color'] ? '1' : '0' ?>" value="<?= \Inklet\Core\Security::e($blog['background_color'] ?: $defaults['background']) ?>">
    <label><input type="checkbox" name="clear_background_color" data-reset-color="background" value="1"> Reset background color to default</label>
    <label for="text_color">Text color (empty = default)</label>
    <input id="text_color" name="text_color" type="color" data-color="text" data-has-custom="<?= $blog['text_color'] ? '1' : '0' ?>" value="<?= \Inklet\Core\Security::e($blog['text_color'] ?: $defaults['text']) ?>">
    <label><input type="checkbox" name="clear_text_color" data-reset-color="text" value="1"> Reset text color to default</label>
    <?php foreach ([
        'logo' => 'Blog-Logo',
        'cover' => 'Cover image',
        'favicon' => 'Favicon (PNG, max 512 × 512 Pixel)',
        'og_image' => 'Open graph image for split links',
    ] as $kind => $label): ?>
        <h2><?= \Inklet\Core\Security::e($label) ?></h2>
        <?php if (!empty($images[$kind])): ?>
            <p><img src="/media/<?= \Inklet\Core\Security::e($images[$kind]['filename']) ?>" alt="Aktuelles <?= \Inklet\Core\Security::e(mb_strtolower($label)) ?>" style="max-width:100%;max-height:12rem"></p>
            <p>Image address for Markdown: <code>/media/<?= \Inklet\Core\Security::e($images[$kind]['filename']) ?></code></p>
        <?php endif; ?>
        <label for="<?= \Inklet\Core\Security::e($kind) ?>"><?= \Inklet\Core\Security::e($label) ?> upload (max. 5 MB)</label>
        <input id="<?= \Inklet\Core\Security::e($kind) ?>" name="<?= \Inklet\Core\Security::e($kind) ?>" type="file" accept="<?= $kind === 'favicon' ? 'image/png' : 'image/jpeg,image/png,image/webp,image/gif' ?>">
        <?php if (!empty($images[$kind])): ?><label><input type="checkbox" name="remove_<?= \Inklet\Core\Security::e($kind) ?>" value="1"> Remove existing image</label><?php endif; ?>
    <?php endforeach; ?>
    <button>Save blog settings</button>
</form>
<p><a href="/blog/<?= rawurlencode($blog['slug']) ?>">View blog</a></p>
