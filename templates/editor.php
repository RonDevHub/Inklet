<?php
declare(strict_types=1);
?>
<div class="writing-editor" id="writing-editor" data-theme="light">
    <form id="editor-form" method="post" enctype="multipart/form-data" data-user-id="<?= (int)($_SESSION['user_id'] ?? 0) ?>" data-saved="<?= ($_GET['saved'] ?? '') === '1' ? '1' : '0' ?>">
        <input type="hidden" name="_csrf" value="<?= \Inklet\Core\Security::csrf() ?>">
        <input type="hidden" name="status" value="<?= \Inklet\Core\Security::e($post['status'] ?? 'draft') ?>">
        <div class="editor-toolbar" aria-label="Editor Tools">
            <div class="editor-tool-group" role="group" aria-label="Depiction">
                <button id="editor-theme-light" class="editor-icon" type="button" aria-label="Bright Editor" title="Bright Editor" aria-pressed="true"><svg aria-hidden="true" viewBox="0 -32 576 576"><path fill="currentColor" d="M288 432c13.3 0 24 10.7 24 24l0 64c0 13.3-10.7 24-24 24s-24-10.7-24-24l0-64c0-13.3 10.7-24 24-24zM129.6 380.4c9.4-9.4 24.6-9.4 34 0s9.4 24.6 0 34l-45.3 45.3c-9.4 9.4-24.6 9.4-33.9 0s-9.4-24.6 0-33.9l45.2-45.3zm282.8 0c9.4-9.4 24.6-9.4 34 0l45.3 45.3c9.4 9.4 9.4 24.6 0 33.9s-24.6 9.4-33.9 0l-45.3-45.3c-9.4-9.4-9.4-24.6 0-34zM288 384a128 128 0 1 1 0-256 128 128 0 1 1 0 256zm0-208a80 80 0 1 0 0 160 80 80 0 1 0 0-160zM88 232c13.3 0 24 10.7 24 24s-10.7 24-24 24l-64 0c-13.3 0-24-10.7-24-24s10.7-24 24-24l64 0zm464 0c13.3 0 24 10.7 24 24s-10.7 24-24 24l-64 0c-13.3 0-24-10.7-24-24s10.7-24 24-24l64 0zM84.3 52.3c9.4-9.4 24.6-9.4 33.9 0l45.3 45.2c9.4 9.4 9.4 24.6 0 34s-24.6 9.4-34 0L84.3 86.3c-9.4-9.4-9.4-24.6 0-33.9zm373.4 0c9.4-9.4 24.6-9.4 33.9 0s9.4 24.6 0 33.9l-45.3 45.3c-9.4 9.4-24.6 9.4-34 0s-9.4-24.6 0-34l45.3-45.2zM288-32c13.3 0 24 10.7 24 24l0 64c0 13.3-10.7 24-24 24s-24-10.7-24-24l0-64c0-13.3 10.7-24 24-24z"/></svg></button>
                <button id="editor-theme-dark" class="editor-icon" type="button" aria-label="Dark Editor" title="Dark Editor" aria-pressed="false"><svg aria-hidden="true" viewBox="0 0 512 512"><path fill="currentColor" d="M239.3 48.7c-107.1 8.5-191.3 98.1-191.3 207.3 0 114.9 93.1 208 208 208 33.3 0 64.7-7.8 92.6-21.7-103.4-23.4-180.6-115.8-180.6-226.3 0-65.8 27.4-125.1 71.3-167.3zM0 256c0-141.4 114.6-256 256-256 19.4 0 38.4 2.2 56.7 6.3 9.9 2.2 17.3 10.5 18.5 20.5s-4 19.8-13.1 24.4c-60.6 30.2-102.1 92.7-102.1 164.8 0 101.6 82.4 184 184 184 5 0 9.9-.2 14.8-.6 10.1-.8 19.6 4.8 23.8 14.1s2 20.1-5.3 27.1C387.3 484.8 324.8 512 256 512 114.6 512 0 397.4 0 256z"/></svg></button>
            </div>
            <div class="editor-tool-group" role="group" aria-label="View Options">
                <button id="write-mode" class="editor-icon" type="button" aria-label="Writing mode" title="Writing mode" aria-pressed="true"><svg aria-hidden="true" viewBox="0 0 576 512"><path fill="currentColor" d="M58.9 315.1c-10.7 10.7-18.5 24.1-22.6 38.7L.9 481.6c-2.3 8.3 0 17.3 6.2 23.4s15.1 8.5 23.4 6.2l127.8-35.5c14.6-4.1 27.9-11.8 38.7-22.6l294-294C504.4 145.6 512 127.2 512 108s-7.6-37.6-21.2-51.1L455.1 21.2C441.6 7.6 423.2 0 404 0s-37.6 7.6-51.1 21.2l-294 294zM404 48c6.4 0 12.6 2.6 17.2 7.1l35.7 35.7c4.6 4.6 7.1 10.7 7.1 17.2s-2.6 12.6-7.1 17.2L404 178.1 333.9 108 386.8 55.1c4.6-4.6 10.7-7.1 17.2-7.1zM92.9 349.1L300 141.9 370.1 212 162.9 419.1c-4.9 4.9-10.9 8.4-17.6 10.3l-86.9 24.1 24.1-86.9c1.8-6.6 4.6-12.7 10.3-17.6zM280 464c-13.3 0-24 10.7-24 24s10.7 24 24 24l272 0c13.3 0 24-10.7 24-24s-10.7-24-24-24l-272 0z"/></svg></button>
                <button id="preview-toggle" class="editor-icon" type="button" aria-label="Preview mode" title="Preview mode" aria-pressed="false" aria-controls="preview-panel"><svg aria-hidden="true" viewBox="0 0 512 512"><path fill="currentColor" d="M232 114l-19.6-8.2C171.5 88.8 127.6 80 83.2 80l-35.2 0 0 352 35.2 0c50.8 0 101.2 9 148.8 26.4L232 114zm48 344.4C327.6 441 378 432 428.8 432l35.2 0 0-352-35.2 0c-44.4 0-88.3 8.8-129.2 25.8L280 114 280 458.4zM230.9 61.5L256 72 281.1 61.5C327.9 42 378.1 32 428.8 32L464 32c26.5 0 48 21.5 48 48l0 352c0 26.5-21.5 48-48 48l-35.2 0c-50.7 0-100.9 10-147.7 29.5l-12.8 5.3c-7.9 3.3-16.7 3.3-24.6 0l-12.8-5.3C184.1 490 133.9 480 83.2 480L48 480c-26.5 0-48-21.5-48-48L0 80C0 53.5 21.5 32 48 32l35.2 0c50.7 0 100.9 10 147.7 29.5z"/></svg></button>
            </div>
            <details class="editor-options"<?= !empty($error) ? ' open' : '' ?>>
                <summary class="editor-icon" aria-label="Post options" title="Post options"><svg aria-hidden="true" viewBox="0 0 448 512"><path fill="currentColor" d="M0 88C0 74.7 10.7 64 24 64l400 0c13.3 0 24 10.7 24 24s-10.7 24-24 24L24 112C10.7 112 0 101.3 0 88zM0 256c0-13.3 10.7-24 24-24l400 0c13.3 0 24 10.7 24 24s-10.7 24-24 24L24 280c-13.3 0-24-10.7-24-24s10.7-24 24-24zM448 424c0 13.3-10.7 24-24 24L24 448c-13.3 0-24-10.7-24-24s10.7-24 24-24l400 0c13.3 0 24 10.7 24 24z"/></svg></summary>
                <div class="editor-options-panel">
                    <h2>Post options</h2>
                    <div class="editor-actions">
                        <?php if (($post['status'] ?? 'draft') === 'published'): ?>
                        <button type="submit" name="action" value="published">Publish</button>
                        <button type="submit" name="action" value="draft">Draft</button>
                        <?php else: ?>
                        <button type="submit" name="action" value="draft">Draft</button>
                        <button type="submit" name="action" value="published">Publish</button>
                        <?php endif; ?>
                    </div>
                    <p><a href="/dashboard">Go to dashboard</a></p>
                    <label for="editor-title">Custom title (optional)</label>
                    <input id="editor-title" name="title" value="<?= \Inklet\Core\Security::e($automaticTitle ? '' : ($post['title'] ?? '')) ?>" placeholder="Automatically generated from the heading">
                    <label for="editor-excerpt">Separate pull-out (optional)</label>
                    <textarea id="editor-excerpt" name="excerpt" maxlength="1000" style="min-height:6rem"><?= \Inklet\Core\Security::e($post['excerpt']??'') ?></textarea>
                    <label for="editor-tags">Tags (separated by commas, maximum 10)</label>
                    <input id="editor-tags" name="tags" value="<?= \Inklet\Core\Security::e(implode(', ',$postTags??[])) ?>">
                    <?php if (!empty($availableTags)): ?>
                        <p>Tags already used:</p>
                        <div class="editor-tags">
                            <?php foreach ($availableTags as $tag): ?><button type="button" class="editor-tag" data-tag="<?= \Inklet\Core\Security::e($tag) ?>">#<?= \Inklet\Core\Security::e($tag) ?></button><?php endforeach; ?>
                        </div>
                    <?php endif; ?>
                    <h2>Media attachments</h2>
                    <p>Up to four images (JPEG, PNG, WebP, GIF) or OGG audio files; maximum 10 MB per file.</p>
                    <?php foreach (($attachments ?? []) as $attachment): ?>
                        <div>
                            <?php if (str_starts_with($attachment['mime_type'], 'image/')): ?>
                                <img src="/media/<?= \Inklet\Core\Security::e($attachment['filename']) ?>" alt="" style="max-width:16rem;max-height:12rem">
                            <?php else: ?>
                                <audio controls src="/media/<?= \Inklet\Core\Security::e($attachment['filename']) ?>"></audio>
                            <?php endif; ?>
                            <label><input style="width:auto" type="checkbox" name="remove_media[]" value="<?= (int)$attachment['id'] ?>"> Remove attachment</label>
                        </div>
                    <?php endforeach; ?>
                    <label for="editor-attachments">Attach files</label>
                    <input id="editor-attachments" name="attachments[]" type="file" accept="image/jpeg,image/png,image/webp,image/gif,audio/ogg,.ogg" multiple>
                </div>
            </details>
        </div>
        <?php if(!empty($error)): ?><p class="error" role="alert"><?= \Inklet\Core\Security::e($error) ?></p><?php endif; ?>
        <button id="restore-draft" type="button" hidden>Restore local draft</button>
        <div class="editor-grid" id="editor-grid">
            <textarea id="editor-body" name="body_markdown" aria-label="Post in Markdown" required autofocus placeholder="Just start writing… &#10;&#10;The first heading (# to ####) becomes the title.&#10;Use &lt;!--more--&gt; to determine where the preview ends in the overview."><?= \Inklet\Core\Security::e($post['body_markdown']??'') ?></textarea>
            <section id="preview-panel" aria-label="Post preview" hidden><div id="editor-preview" class="post-body" aria-live="polite"></div></section>
        </div>
        <p id="editor-status" class="muted" role="status" aria-live="polite"></p>
    </form>
</div>
