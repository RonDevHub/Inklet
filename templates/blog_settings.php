<?php
declare(strict_types=1);
$themeColors = [
    'system' => ['accent' => '#315f56', 'background' => '#faf9f6', 'text' => '#252525'],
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
$defaults = $themeColors[$blog['theme'] ?? 'paper'] ?? $themeColors['paper'];
$themeDefaultColors = [
    'accent_color' => array_column($themeColors, 'accent'),
    'background_color' => array_column($themeColors, 'background'),
    'text_color' => array_column($themeColors, 'text'),
];
$hasCustomColors = [];
foreach ($themeDefaultColors as $field => $themeValues) {
    $value = $blog[$field] ?? null;
    $hasCustomColors[$field] = is_string($value)
        && $value !== ''
        && !in_array(strtolower($value), $themeValues, true);
}
?>
<h1>Blog Design</h1>
<?php require __DIR__ . '/settings_tabs.php'; ?>
<?php if (!empty($error)): ?><p class="error"><?= \Inklet\Core\Security::e($error) ?></p><?php endif; ?>
<?php if (!empty($saved)): ?><p>The blog settings have been saved.</p><?php endif; ?>
<form method="post" action="/settings/blog" enctype="multipart/form-data">
    <input type="hidden" name="_csrf" value="<?= \Inklet\Core\Security::csrf() ?>">
    <label for="blog_title">Blog title</label>
    <input id="blog_title" name="title" maxlength="190" required value="<?= \Inklet\Core\Security::e($blog['title']) ?>">
    <label for="blog_description">Description</label>
    <textarea id="blog_description" name="description" maxlength="1000"><?= \Inklet\Core\Security::e($blog['description'] ?? '') ?></textarea>
    <small>Use **bold**, *italic*, ++underline++, and ~~strikethrough~~. Add Mastodon handles as @name@instance and Bluesky handles as @handle.bsky.social. Link a published post with [post=slug].</small><br>
    <label for="blog_signature">Blog signature under each post (max. 2000 characters)</label>
    <textarea id="blog_signature" name="signature" maxlength="2000"><?= \Inklet\Core\Security::e($blogSignature ?? '') ?></textarea>
    <label><input style="width:auto" type="checkbox" name="show_view_count" value="1" <?= !empty($showViewCount) ? 'checked' : '' ?>> Show post view counts publicly</label>
    <label><input style="width:auto" type="checkbox" name="footnote_margin_notes" value="1" <?= !empty($footnoteMarginNotes) ? 'checked' : '' ?>> Show Markdown footnotes as side notes on wide screens</label>
    <label for="post_word_goal">Word goal per post (optional)</label>
    <input id="post_word_goal" name="post_word_goal" type="number" min="0" max="100000" step="1" value="<?= (int)($postWordGoal ?? 0) ?: '' ?>">
    <small>Leave blank or set 0 to show only the current word count in the editor.</small>
    <label for="blog_theme">Color scheme</label>
    <select id="blog_theme" name="theme">
        <?php foreach (['system' => 'System', 'paper' => 'Paper', 'midnight' => 'Midnight', 'forest' => 'Forest', 'rose' => 'Rose', 'ocean' => 'Ocean', 'arctic' => 'Arctic', 'nord' => 'Nord', 'sunset' => 'Sunset', 'volcano' => 'Volcano', 'lavender' => 'Lavender', 'dracula' => 'Dracula', 'emerald' => 'Emerald', 'matrix' => 'Matrix', 'gold' => 'Gold', 'gruvbox' => 'Gruvbox', 'monokai' => 'Monokai', 'tokyonight' => 'Tokyonight', 'cyberpunk' => 'Cyberpunk', 'neon' => 'Neon', 'parchment' => 'Parchment', 'carbon' => 'Carbon'] as $theme => $label): ?>
            <option value="<?= \Inklet\Core\Security::e($theme) ?>" <?= ($blog['theme'] ?? 'paper') === $theme ? 'selected' : '' ?>><?= \Inklet\Core\Security::e($label) ?></option>
        <?php endforeach; ?>
    </select>
    <small>System follows the visitor's light/dark preference and uses the instance colors. Custom blog colors apply only to fixed schemes.</small>
    <label for="accent_color">Accent color (empty = default)</label>
    <input type="hidden" name="accent_color_custom" value="<?= $hasCustomColors['accent_color'] ? '1' : '0' ?>">
    <input id="accent_color" name="accent_color" type="color" data-color="accent" data-has-custom="<?= $hasCustomColors['accent_color'] ? '1' : '0' ?>" value="<?= \Inklet\Core\Security::e($blog['accent_color'] ?: $defaults['accent']) ?>">
    <label><input style="width:auto" type="checkbox" name="clear_accent_color" data-reset-color="accent" value="1"> Reset accent color to default</label>
    <label for="background_color">Background color (empty = default)</label>
    <input type="hidden" name="background_color_custom" value="<?= $hasCustomColors['background_color'] ? '1' : '0' ?>">
    <input id="background_color" name="background_color" type="color" data-color="background" data-has-custom="<?= $hasCustomColors['background_color'] ? '1' : '0' ?>" value="<?= \Inklet\Core\Security::e($blog['background_color'] ?: $defaults['background']) ?>">
    <label><input style="width:auto" type="checkbox" name="clear_background_color" data-reset-color="background" value="1"> Reset background color to default</label>
    <label for="text_color">Text color (empty = default)</label>
    <input type="hidden" name="text_color_custom" value="<?= $hasCustomColors['text_color'] ? '1' : '0' ?>">
    <input id="text_color" name="text_color" type="color" data-color="text" data-has-custom="<?= $hasCustomColors['text_color'] ? '1' : '0' ?>" value="<?= \Inklet\Core\Security::e($blog['text_color'] ?: $defaults['text']) ?>">
    <label><input style="width:auto" type="checkbox" name="clear_text_color" data-reset-color="text" value="1"> Reset text color to default</label>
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
        <?php if (!empty($images[$kind])): ?><label><input style="width:auto" type="checkbox" name="remove_<?= \Inklet\Core\Security::e($kind) ?>" value="1"> Remove existing image</label><?php endif; ?>
    <?php endforeach; ?>
    <button>Save blog settings</button>
</form>
<p><a href="<?= \Inklet\Core\Security::e(blog_path((string)$blog['slug'])) ?>">View blog</a></p>
