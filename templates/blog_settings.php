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
<h1>Blog & Design</h1>
<?php require __DIR__ . '/settings_tabs.php'; ?>
<?php if (!empty($error)): ?><p class="error" data-toast="error"><?= \Inklet\Core\Security::e($error) ?></p><?php endif; ?>
<?php if (!empty($saved)): ?><p data-toast="success">The blog settings have been saved.</p><?php endif; ?>
<?php if (!empty($_GET['verified'])): ?><p data-toast="success">This blog is verified.</p><?php endif; ?>
<?php if (!empty($_GET['verification_pending'])): ?><p data-toast="info">A verification request is already being reviewed.</p><?php endif; ?>
<?php if (!empty($_GET['verification_requested'])): ?><p data-toast="success">Your verification request was sent to the administrators.</p><?php endif; ?>
<?php if (($_GET['error'] ?? '') === 'verification_reason'): ?><p class="error" data-toast="error">Please explain your request in at least 30 characters.</p><?php endif; ?>
<section class="settings-card">
    <div class="settings-card__heading">
        <h2>Blog verification</h2>
        <p>Request a verification review for this blog. Questions and decisions stay in your private Inklet messages.</p>
    </div>
    <?php if (!empty($isVerified)): ?>
        <p class="verified-blog-status"><img class="verified-blog-badge" src="/assets/svg/verified-writing-badge.svg" alt="Verified blog"> <strong>This blog is verified.</strong></p>
    <?php elseif (empty($verificationEnabled) && !empty($blog['verified_at'])): ?>
        <p class="muted">Verification is currently paused. This approval is preserved, but its badge and benefits are inactive until verification is re-enabled.</p>
    <?php elseif (!empty($verificationRequest) && in_array($verificationRequest['status'], ['pending','needs_info'], true)): ?>
        <p class="verified-blog-status"><strong>Request <?= $verificationRequest['status'] === 'needs_info' ? 'needs your reply' : 'under review' ?></strong>
            <a href="/messages/<?= (int)$verificationRequest['thread_id'] ?>">Open private conversation</a></p>
    <?php elseif (!empty($verificationEnabled)): ?>
        <form method="post" action="/settings/blog/verify" class="community-form">
            <input type="hidden" name="_csrf" value="<?= \Inklet\Core\Security::csrf() ?>">
            <label for="verification-reason">Why should this blog be verified?</label>
            <textarea id="verification-reason" name="reason" minlength="30" maxlength="3000" required></textarea>
            <small>Include relevant public links or context. Do not send passwords, app passwords, or other secrets.</small>
            <button type="submit">Request verification</button>
        </form>
    <?php else: ?>
        <p class="muted">Verification requests are not currently open.</p>
    <?php endif; ?>
</section>
<form method="post" action="/settings/blog" enctype="multipart/form-data" class="settings-form">
    <input type="hidden" name="_csrf" value="<?= \Inklet\Core\Security::csrf() ?>">
    <section class="settings-card">
        <div class="settings-card__heading">
            <h2>Blog details</h2>
            <p>Set the name, description, and signature readers see on your blog.</p>
        </div>
        <label for="blog_title">Blog title</label>
        <input id="blog_title" name="title" maxlength="190" required value="<?= \Inklet\Core\Security::e($blog['title']) ?>">
        <label for="blog_description">Description</label>
        <textarea id="blog_description" name="description" maxlength="1000"><?= \Inklet\Core\Security::e($blog['description'] ?? '') ?></textarea>
        <small>Use **bold**, *italic*, ++underline++, and ~~strikethrough~~. Add Mastodon handles as @name@instance and Bluesky handles as @handle.bsky.social. Link a published post with [post=slug].</small><br>
        <label for="blog_signature">Blog signature under each post (max. <?= (int)($blogSignatureMaxLength ?? 10000) ?> characters)</label>
        <textarea id="blog_signature" name="signature" maxlength="<?= (int)($blogSignatureMaxLength ?? 10000) ?>"><?= \Inklet\Core\Security::e($blogSignature ?? '') ?></textarea>
        <label for="blog_custom_css">Custom CSS</label>
        <?php if (!empty($canUseCustomCss)): ?>
            <textarea id="blog_custom_css" name="custom_css" maxlength="10000"><?= \Inklet\Core\Security::e($customCss ?? '') ?></textarea>
            <small>CSS is limited to the public blog content. For example: <code>h1 { color: #315f56; }</code></small>
        <?php else: ?>
            <textarea id="blog_custom_css" maxlength="10000" disabled><?= \Inklet\Core\Security::e($customCss ?? '') ?></textarea>
            <small>Custom CSS is not currently available for this blog under the administrator's access policy. Any saved stylesheet is preserved but inactive.</small>
        <?php endif; ?>
    </section>
    <section class="settings-card blog-visibility">
        <div class="settings-card__heading">
            <h2>Visibility</h2>
            <p>Choose who can access your blog and its posts.</p>
        </div>
        <fieldset class="blog-visibility__options">
            <legend class="sr-only">Blog visibility</legend>
            <?php foreach ([
                'unlisted' => ['Unlisted', 'Anyone with the link can read your posts. They will not appear on the homepage.'],
                'public' => ['Public', 'Like unlisted, but your posts will also appear on the homepage.'],
                'private' => ['Private', 'Only you can access the blog while signed in.'],
                'password' => ['Password protected', 'Readers need the password to access your blog and posts.'],
            ] as $visibilityOption => [$visibilityLabel, $visibilityDescription]): ?>
                <label class="blog-visibility-option">
                    <input type="radio" name="visibility" value="<?= \Inklet\Core\Security::e($visibilityOption) ?>" <?= ($visibility ?? 'unlisted') === $visibilityOption ? 'checked' : '' ?>>
                    <span><strong><?= \Inklet\Core\Security::e($visibilityLabel) ?></strong><small><?= \Inklet\Core\Security::e($visibilityDescription) ?></small></span>
                </label>
            <?php endforeach; ?>
        </fieldset>
        <div class="blog-visibility-password" data-visibility-password <?= ($visibility ?? 'unlisted') === 'password' ? '' : 'hidden' ?>>
            <label for="visibility_password">Blog password</label>
            <div class="blog-visibility-password__field">
                <input id="visibility_password" name="visibility_password" type="password" minlength="12" maxlength="72" autocomplete="new-password" placeholder="Set a new password">
                <button class="blog-visibility-password__action" type="button" data-generate-password aria-label="Generate a secure password" title="Generate a secure password">
                    <svg aria-hidden="true" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"><path d="M20 7v5h-5"/><path d="M4.93 9A8 8 0 0 1 18.5 5.5L20 7M4 17v-5h5"/><path d="M19.07 15A8 8 0 0 1 5.5 18.5L4 17"/></svg>
                </button>
                <button class="blog-visibility-password__action" type="button" data-copy-password aria-label="Copy password from field" title="Copy password from field">
                    <svg aria-hidden="true" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"><rect x="8" y="8" width="12" height="12" rx="2"/><path d="M16 8V5a2 2 0 0 0-2-2H5a2 2 0 0 0-2 2v9a2 2 0 0 0 2 2h3"/></svg>
                </button>
            </div>
            <small>Use 12 to 72 bytes. Leave this blank to keep the current password. For security, an existing password cannot be displayed.</small>
            <small class="blog-visibility-password__status" data-password-status aria-live="polite"></small>
        </div>
    </section>
    <section class="settings-card">
        <div class="settings-card__heading">
            <h2>Reading and editor</h2>
            <p>Choose which details appear on posts and in the writing editor.</p>
        </div>
    <label class="toggle-option"><input class="toggle-switch" type="checkbox" name="show_view_count" value="1" <?= !empty($showViewCount) ? 'checked' : '' ?>><span>Show post view counts publicly</span></label>
    <label class="toggle-option <?= empty($canUseReactions) ? 'admin-disabled' : '' ?>"><input class="toggle-switch" type="checkbox" name="allow_reactions" value="1" <?= !empty($allowReactions) ? 'checked' : '' ?> <?= empty($canUseReactions) ? 'disabled' : '' ?>><span>Allow anonymous reactions on published posts</span></label>
    <small><?php if (empty($canUseReactions)): ?>Only verified blogs may enable reactions under the current administrator policy; your saved preference is preserved.<?php else: ?>Readers can choose one reaction per browser, change it, or remove it. Only aggregate counts are shown; reactions are off by default and never appear on draft previews.<?php endif; ?></small>
    <label class="toggle-option"><input class="toggle-switch" type="checkbox" name="footnote_margin_notes" value="1" <?= !empty($footnoteMarginNotes) ? 'checked' : '' ?>><span>Show Markdown footnotes as side notes on wide screens</span></label>
    <label for="post_word_goal">Word goal per post (optional)</label>
    <input id="post_word_goal" name="post_word_goal" type="number" min="0" max="100000" step="1" value="<?= (int)($postWordGoal ?? 0) ?: '' ?>">
    <small>Leave blank or set 0 to show only the current word count in the editor.</small>
    </section>
    <section class="settings-card">
        <div class="settings-card__heading">
            <h2>Colors and theme</h2>
            <p>Choose your fonts, a color scheme, and a separate reading style, then adjust the accent, background, and text colors.</p>
        </div>
    <label for="blog_theme">Color scheme</label>
    <select id="blog_theme" name="theme">
        <?php foreach (['system' => 'System', 'paper' => 'Paper', 'midnight' => 'Midnight', 'forest' => 'Forest', 'rose' => 'Rose', 'ocean' => 'Ocean', 'arctic' => 'Arctic', 'nord' => 'Nord', 'sunset' => 'Sunset', 'volcano' => 'Volcano', 'lavender' => 'Lavender', 'dracula' => 'Dracula', 'emerald' => 'Emerald', 'matrix' => 'Matrix', 'gold' => 'Gold', 'gruvbox' => 'Gruvbox', 'monokai' => 'Monokai', 'tokyonight' => 'Tokyonight', 'cyberpunk' => 'Cyberpunk', 'neon' => 'Neon', 'parchment' => 'Parchment', 'carbon' => 'Carbon'] as $theme => $label): ?>
            <option value="<?= \Inklet\Core\Security::e($theme) ?>" <?= ($blog['theme'] ?? 'paper') === $theme ? 'selected' : '' ?>><?= \Inklet\Core\Security::e($label) ?></option>
        <?php endforeach; ?>
    </select>
    <small>System follows the visitor's light/dark preference and uses the instance colors. Custom blog colors apply only to fixed schemes.</small><br>
    <label for="visual_theme">Reading style</label>
    <select id="visual_theme" name="visual_theme">
        <?php foreach (($visualThemes ?? []) as $style => $styleLabel): ?>
            <option value="<?= \Inklet\Core\Security::e($style) ?>" <?= ($blog['visual_theme'] ?? 'paper') === $style ? 'selected' : '' ?>><?= \Inklet\Core\Security::e($styleLabel) ?></option>
        <?php endforeach; ?>
    </select>
    <small>These styles are shown on your public blog and post pages only.</small>
    <div class="blog-font-controls">
        <?php foreach ([
            'title' => ['Title font', 'Blog name and headings'],
            'article' => ['Article font', 'Post text and descriptions'],
            'code' => ['Code font', 'Inline and block code'],
        ] as $fontRole => [$fontLabel, $fontDescription]): ?>
            <div class="blog-font-control">
                <div class="blog-font-control__copy">
                    <label for="<?= \Inklet\Core\Security::e($fontRole) ?>_font"><?= \Inklet\Core\Security::e($fontLabel) ?></label>
                    <small><?= \Inklet\Core\Security::e($fontDescription) ?></small>
                </div>
                <select id="<?= \Inklet\Core\Security::e($fontRole) ?>_font" name="<?= \Inklet\Core\Security::e($fontRole) ?>_font" data-preview-font="<?= \Inklet\Core\Security::e($fontRole) ?>">
                    <?php foreach (($fontOptions[$fontRole] ?? []) as $font => $fontName): ?>
                        <?php $fontStack = \Inklet\Services\BlogFonts::stack($font, $fontRole); ?>
                        <option value="<?= \Inklet\Core\Security::e($font) ?>" data-font-stack="<?= \Inklet\Core\Security::e($fontStack) ?>" <?= ($blog[$fontRole . '_font'] ?? 'system') === $font ? 'selected' : '' ?>><?= \Inklet\Core\Security::e($fontName) ?></option>
                    <?php endforeach; ?>
                </select>
            </div>
        <?php endforeach; ?>
    </div>
    <div class="blog-color-controls">
        <div class="blog-color-control">
            <div class="blog-color-control__copy">
                <label for="accent_color">Accent color</label>
                <small>Links and highlights</small>
            </div>
            <input type="hidden" name="accent_color_custom" value="<?= $hasCustomColors['accent_color'] ? '1' : '0' ?>">
            <input class="blog-color-picker" id="accent_color" name="accent_color" type="color" data-color="accent" data-has-custom="<?= $hasCustomColors['accent_color'] ? '1' : '0' ?>" value="<?= \Inklet\Core\Security::e($blog['accent_color'] ?: $defaults['accent']) ?>">
        </div>
        <div class="blog-color-control">
            <div class="blog-color-control__copy">
                <label for="background_color">Background color</label>
                <small>Page and card surfaces</small>
            </div>
            <input type="hidden" name="background_color_custom" value="<?= $hasCustomColors['background_color'] ? '1' : '0' ?>">
            <input class="blog-color-picker" id="background_color" name="background_color" type="color" data-color="background" data-has-custom="<?= $hasCustomColors['background_color'] ? '1' : '0' ?>" value="<?= \Inklet\Core\Security::e($blog['background_color'] ?: $defaults['background']) ?>">            
        </div>
        <div class="blog-color-control">
            <div class="blog-color-control__copy">
                <label for="text_color">Text color</label>
                <small>Headings and body text</small>
            </div>
            <input type="hidden" name="text_color_custom" value="<?= $hasCustomColors['text_color'] ? '1' : '0' ?>">
            <input class="blog-color-picker" id="text_color" name="text_color" type="color" data-color="text" data-has-custom="<?= $hasCustomColors['text_color'] ? '1' : '0' ?>" value="<?= \Inklet\Core\Security::e($blog['text_color'] ?: $defaults['text']) ?>">
        </div>
    </div>
    <section class="blog-theme-preview" data-theme-preview aria-label="Live preview of the selected color scheme">
        <div class="blog-theme-preview__heading">
            <strong>Live preview</strong>
            <span data-theme-preview-name></span>
        </div>
        <div class="blog-theme-preview__surface">
            <div class="blog-theme-preview__topline"><span></span><span>your-blog.example</span></div>
            <div class="blog-theme-preview__content">
                <small>YOUR BLOG</small>
                <h3>A little space for your thoughts</h3>
                <p>See how your selected colors work together on a real page.</p>
                <pre><code>const idea = "hello";</code></pre>
                <span class="blog-theme-preview__link">Read the latest post</span>
            </div>
        </div>
        <div class="blog-theme-preview__swatches" aria-label="Preview color values">
            <span><i data-theme-preview-swatch="accent"></i> Accent <code data-theme-preview-value="accent"></code></span>
            <span><i data-theme-preview-swatch="background"></i> Background <code data-theme-preview-value="background"></code></span>
            <span><i data-theme-preview-swatch="text"></i> Text <code data-theme-preview-value="text"></code></span>
        </div>
    </section>
    </section>
    <section class="settings-card">
        <div class="settings-card__heading">
            <h2>Blog images</h2>
            <p>Upload or replace the images used by your blog and shared links.</p>
        </div>
    <?php foreach ([
        'logo' => 'Blog logo',
        'cover' => 'Cover image',
        'favicon' => 'Favicon (PNG, max. 512 × 512 pixels)',
        'og_image' => 'Open Graph image for shared links',
    ] as $kind => $label): ?>
        <h3><?= \Inklet\Core\Security::e($label) ?></h3>
        <?php if (!empty($images[$kind])): ?>
            <div class="settings-image-preview">
                <input class="settings-image-delete-input" type="checkbox" id="remove_<?= \Inklet\Core\Security::e($kind) ?>" name="remove_<?= \Inklet\Core\Security::e($kind) ?>" value="1">
                <img src="/media/<?= \Inklet\Core\Security::e($images[$kind]['filename']) ?>" alt="Current <?= \Inklet\Core\Security::e(mb_strtolower($label)) ?>" width="<?= max(1, (int)($images[$kind]['width'] ?? 1)) ?>" height="<?= max(1, (int)($images[$kind]['height'] ?? 1)) ?>" decoding="async" style="max-width:100%;max-height:12rem">
                <label class="settings-image-delete-badge" for="remove_<?= \Inklet\Core\Security::e($kind) ?>" title="Remove image when saving">
                    <svg aria-hidden="true" viewBox="0 0 448 512"><path fill="currentColor" d="M166.2-16c-13.3 0-25.3 8.3-30 20.8L120 48 24 48C10.7 48 0 58.7 0 72S10.7 96 24 96l400 0c13.3 0 24-10.7 24-24S437.3 48 424 48l-96 0-16.2-43.2C307.1-7.7 295.2-16 281.8-16L166.2-16zM32 144l0 304c0 35.3 28.7 64 64 64l256 0c35.3 0 64-28.7 64-64l0-304-48 0 0 304c0 8.8-7.2 16-16 16L96 464c-8.8 0-16-7.2-16-16l0-304-48 0zm160 72c0-13.3-10.7-24-24-24s-24 10.7-24 24l0 176c0 13.3 10.7 24 24 24s24-10.7 24-24l0-176zm112 0c0-13.3-10.7-24-24-24s-24 10.7-24 24l0 176c0 13.3 10.7 24 24 24s24-10.7 24-24l0-176z"/></svg>
                    <span class="sr-only">Remove <?= \Inklet\Core\Security::e(mb_strtolower($label)) ?> when saving</span>
                </label>
                <span class="settings-image-remove-status" aria-live="polite">Marked for removal when saving</span>
            </div>
            <p>Image address for Markdown: <code>/media/<?= \Inklet\Core\Security::e($images[$kind]['filename']) ?></code></p>
        <?php endif; ?>
        <label for="<?= \Inklet\Core\Security::e($kind) ?>"><?= \Inklet\Core\Security::e($label) ?> upload (max. 5 MB)</label>
        <input id="<?= \Inklet\Core\Security::e($kind) ?>" name="<?= \Inklet\Core\Security::e($kind) ?>" type="file" accept="<?= $kind === 'favicon' ? 'image/png' : 'image/jpeg,image/png,image/webp,image/gif' ?>">
    <?php endforeach; ?>
    </section>
    <div class="settings-form-actions"><button>Save blog settings</button></div>
</form>
<p><a href="<?= \Inklet\Core\Security::e(blog_path((string)$blog['slug'])) ?>">View blog</a></p>
