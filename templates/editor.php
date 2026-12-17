<?php
declare(strict_types=1);
$editorBody = is_array($post ?? null) && is_string($post['body_markdown'] ?? null)
    ? $post['body_markdown']
    : '';
$editorWordCount = \Inklet\Core\Markdown::wordCount($editorBody);
$postWordGoal = max(0, min(100000, (int)($postWordGoal ?? 0)));
?>
<?php if (($_GET['saved'] ?? '') === '1'): ?><p data-toast="success"><?= ($_GET['scheduled'] ?? '') === '1' ? 'Post scheduled successfully.' : 'Post saved successfully.' ?></p><?php endif; ?>
<div class="writing-editor" id="writing-editor" data-theme="light">
    <form id="editor-form" method="post" enctype="multipart/form-data" data-user-id="<?= (int)($_SESSION['user_id'] ?? 0) ?>" data-post-id="<?= (int)($post['id'] ?? 0) ?>" data-saved="<?= ($_GET['saved'] ?? '') === '1' ? '1' : '0' ?>">
        <input type="hidden" name="_csrf" value="<?= \Inklet\Core\Security::csrf() ?>">
        <input type="hidden" name="editor_token" value="<?= \Inklet\Core\Security::e($editorToken ?? '') ?>">
        <input type="hidden" id="editor-media-ids" name="editor_media_ids" value="<?= \Inklet\Core\Security::e($editorMediaIds ?? '') ?>">
        <input type="hidden" id="editor-media-data" name="editor_media_data" value="<?= \Inklet\Core\Security::e($editorMediaData ?? '') ?>">
        <input type="hidden" name="status" value="<?= \Inklet\Core\Security::e($post['status'] ?? 'draft') ?>">
        <div class="editor-toolbar" id="editor-toolbar" aria-label="Editor Tools">
            <button id="editor-toolbar-toggle" class="editor-toolbar-toggle" type="button" aria-expanded="true" aria-controls="editor-toolbar-tools" aria-label="Hide editing tools" title="Hide editing tools">
                <svg aria-hidden="true" viewBox="0 0 24 24"><path d="m6 9 6 6 6-6" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"/></svg>
                <span>Tools</span>
            </button>
            <div class="editor-toolbar-tools" id="editor-toolbar-tools">
            <div class="editor-tool-group" role="group" aria-label="Editor theme">
                <button id="editor-theme-toggle" class="editor-icon" type="button" aria-label="Switch to dark editor theme" title="Switch to dark editor theme" aria-pressed="false">
                    <svg id="editor-theme-icon-light" aria-hidden="true" viewBox="0 0 24 24"><circle cx="12" cy="12" r="4" fill="none" stroke="currentColor" stroke-width="2"/><path d="M12 2v2m0 16v2M4.93 4.93l1.42 1.42m11.3 11.3 1.42 1.42M2 12h2m16 0h2M4.93 19.07l1.42-1.42m11.3-11.3 1.42-1.42" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round"/></svg>
                    <svg id="editor-theme-icon-dark" aria-hidden="true" viewBox="0 0 24 24" hidden><path fill="currentColor" d="M20.2 15.1A8.8 8.8 0 0 1 8.9 3.8 9 9 0 1 0 20.2 15.1Z"/></svg>
                </button>
            </div>
            <div class="editor-tool-group" role="group" aria-label="View Options">
                <button id="editor-mode-toggle" class="editor-icon" type="button" aria-label="Switch to preview mode" title="Switch to preview mode" aria-pressed="false" aria-controls="preview-panel">
                    <svg id="editor-mode-icon-write" aria-hidden="true" viewBox="0 0 24 24"><path fill="currentColor" d="M3 17.25V21h3.75L17.81 9.94l-3.75-3.75L3 17.25zM20.71 7.04a1 1 0 0 0 0-1.41l-2.34-2.34a1 1 0 0 0-1.41 0l-1.83 1.83 3.75 3.75 1.83-1.83z"/></svg>
                    <svg id="editor-mode-icon-preview" aria-hidden="true" viewBox="0 0 24 24" hidden><path d="M12 6.5C9.5 4.8 6.5 4.3 2.5 5v14c4-.7 7-.2 9.5 1.5m0-14c2.5-1.7 5.5-2.2 9.5-1.5v14c-4-.7-7-.2-9.5 1.5m0-14v14" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linejoin="round" stroke-linecap="round"/></svg>
                </button>
            </div>
            <details class="editor-hashtag-options" name="editor-toolbar-menus">
                <summary class="editor-icon" aria-label="Hashtags" title="Hashtags"><svg aria-hidden="true" viewBox="0 0 512 512"><path fill="currentColor" d="M226.9 29c2.8-13-5.5-25.7-18.4-28.5S182.7 6 180 18.9L156.6 128 68.5 128c-13.3 0-24 10.7-24 24s10.7 24 24 24l77.8 0-34.3 160-88 0c-13.3 0-24 10.7-24 24s10.7 24 24 24l77.7 0-21.2 99c-2.8 13 5.5 25.7 18.4 28.5s25.7-5.5 28.5-18.4l23.4-109 155.4 0-21.2 99c-2.8 13 5.5 25.7 18.4 28.5s25.7-5.5 28.5-18.4l23.4-109 88 0c13.3 0 24-10.7 24-24s-10.7-24-24-24l-77.7 0 34.3-160 88.1 0c13.3 0 24-10.7 24-24s-10.7-24-24-24l-77.8 0 21.2-99c2.8-13-5.5-25.7-18.4-28.5S387.2 6 384.4 18.9l-23.4 109.1-155.4 0 21.2-99zM195.4 176l155.4 0-34.3 160-155.4 0 34.3-160z"/></svg></summary>
                <div class="editor-options-panel editor-hashtag-panel">
                    <h2>Hashtags</h2>
                    <label for="editor-tags">Manual tags (comma-separated, maximum 10; inline hashtags are added automatically)</label>
                    <input id="editor-tags" name="tags" value="<?= \Inklet\Core\Security::e(implode(', ',$postTags??[])) ?>">
                    <?php if (!empty($availableTags)): ?>
                        <p>Tags already used:</p>
                        <div class="editor-tags">
                            <?php foreach ($availableTags as $tag): ?><button type="button" class="editor-tag" data-tag="<?= \Inklet\Core\Security::e($tag) ?>">#<?= \Inklet\Core\Security::e($tag) ?></button><?php endforeach; ?>
                        </div>
                    <?php endif; ?>
                </div>
            </details>
            <details class="editor-media-options" name="editor-toolbar-menus">
                <summary class="editor-icon" aria-label="Media attachments" title="Media attachments"><svg aria-hidden="true" viewBox="0 0 512 512"><path fill="currentColor" d="M241.4 18.4c53.1-53.1 139.2-53.1 192.3 0s53.1 139.2 0 192.3L264 380.5c-34.4 34.4-90.1 34.4-124.5 0s-34.4-90.1 0-124.5L298 97.6c9.4-9.4 24.6-9.4 33.9 0s9.4 24.6 0 33.9L173.5 289.9c-15.6 15.6-15.6 40.9 0 56.6s40.9 15.6 56.6 0L399.8 176.8c34.4-34.4 34.4-90.1 0-124.5s-90.1-34.4-124.4 0l-181 181c-53.1 53.1-53.1 139.2 0 192.3s139.2 53.1 192.3 0L428.1 284.3c9.4-9.4 24.6-9.4 33.9 0s9.4 24.6 0 33.9L320.6 459.6c-71.9 71.9-188.4 71.9-260.2 0s-71.9-188.4 0-260.2l181-181z"/></svg></summary>
                <div class="editor-options-panel editor-media-panel">
                    <h2>Media attachments</h2>
                    <p>Up to four images (JPEG, PNG, WebP, GIF) or OGG audio files; maximum 10 MB per file and 25 MB total.</p>
                    <p>Uploads are saved immediately and inserted at the current cursor position. Use the trash icon to delete media immediately.</p>
                    <p>Set image size in Markdown with <code>=640x360</code> (width × height), <code>=640</code> (width), <code>=x360</code> (height), or <code>=50%</code> (width percentage). For example: <code>![Alt](/media/file.png =640x360)</code>.</p>
                    <div class="editor-media-list" id="editor-media-list">
                    <?php foreach (($attachments ?? []) as $attachment): ?>
                        <?php $mediaUrl = '/media/' . \Inklet\Core\Security::e($attachment['filename']); ?>
                        <article class="editor-media-item" data-media-id="<?= (int)$attachment['id'] ?>" data-media-filename="<?= \Inklet\Core\Security::e($attachment['filename']) ?>">
                            <div class="editor-media-preview">
                            <?php if (str_starts_with($attachment['mime_type'], 'image/')): ?>
                                <img class="image-reveal" data-image-reveal src="<?= $mediaUrl ?>" alt="" width="<?= max(1, (int)($attachment['width'] ?? 1)) ?>" height="<?= max(1, (int)($attachment['height'] ?? 1)) ?>" decoding="async" style="max-width:16rem;max-height:12rem">
                            <?php else: ?>
                                <audio controls src="<?= $mediaUrl ?>"></audio>
                            <?php endif; ?>
                                <button class="editor-media-delete-badge" type="button" data-media-id="<?= (int)$attachment['id'] ?>" aria-label="Delete media <?= \Inklet\Core\Security::e($attachment['filename']) ?>" title="Delete media">
                                    <svg aria-hidden="true" viewBox="0 0 448 512"><path fill="currentColor" d="M166.2-16c-13.3 0-25.3 8.3-30 20.8L120 48 24 48C10.7 48 0 58.7 0 72S10.7 96 24 96l400 0c13.3 0 24-10.7 24-24S437.3 48 424 48l-96 0-16.2-43.2C307.1-7.7 295.2-16 281.8-16L166.2-16zM32 144l0 304c0 35.3 28.7 64 64 64l256 0c35.3 0 64-28.7 64-64l0-304-48 0 0 304c0 8.8-7.2 16-16 16L96 464c-8.8 0-16-7.2-16-16l0-304-48 0zm160 72c0-13.3-10.7-24-24-24s-24 10.7-24 24l0 176c0 13.3 10.7 24 24 24s24-10.7 24-24l0-176zm112 0c0-13.3-10.7-24-24-24s-24 10.7-24 24l0 176c0 13.3 10.7 24 24 24s24-10.7 24-24l0-176z"/></svg>
                                </button>
                            </div>
                            <a class="editor-media-link" href="<?= $mediaUrl ?>"><?= $mediaUrl ?></a>
                        </article>
                    <?php endforeach; ?>
                    </div>
                    <label for="editor-attachments">Upload media</label>
                    <input id="editor-attachments" type="file" accept="image/jpeg,image/png,image/webp,image/gif,audio/ogg,.ogg" multiple>
                    <div class="editor-upload-progress" id="editor-upload-progress" hidden>
                        <div class="editor-upload-progress-track" id="editor-upload-progress-track" role="progressbar" aria-label="Media upload and conversion progress" aria-valuemin="0" aria-valuemax="100" aria-valuenow="0">
                            <span class="editor-upload-progress-bar" id="editor-upload-progress-bar"></span>
                        </div>
                        <span id="editor-upload-progress-label" aria-live="polite"></span>
                    </div>
                </div>
            </details>
            <?php if (!empty($klipyEnabled)): ?>
            <details class="editor-gif-options" id="editor-gif-options" name="editor-toolbar-menus" data-api-key="<?= \Inklet\Core\Security::e($klipyAppKey ?? '') ?>">
                <summary class="editor-icon" id="editor-gif-summary" aria-label="Search GIFs and stickers" title="Search GIFs and stickers">
                    <svg aria-hidden="true" viewBox="0 0 576 512"><path fill="currentColor" d="M80 112c-8.8 0-16 7.2-16 16l0 256c0 8.8 7.2 16 16 16l416 0c8.8 0 16-7.2 16-16l0-256c0-8.8-7.2-16-16-16L80 112zM16 128c0-35.3 28.7-64 64-64l416 0c35.3 0 64 28.7 64 64l0 256c0 35.3-28.7 64-64 64L80 448c-35.3 0-64-28.7-64-64l0-256zm136 88l0 80c0 4.4 3.6 8 8 8l16 0c4.4 0 8-3.6 8-8l0-32c0-13.3 10.7-24 24-24s24 10.7 24 24l0 32c0 30.9-25.1 56-56 56l-16 0c-30.9 0-56-25.1-56-56l0-80c0-30.9 25.1-56 56-56l40 0c13.3 0 24 10.7 24 24s-10.7 24-24 24l-40 0c-4.4 0-8 3.6-8 8zm144-56c13.3 0 24 10.7 24 24l0 144c0 13.3-10.7 24-24 24s-24-10.7-24-24l0-144c0-13.3 10.7-24 24-24zm88 0l80 0c13.3 0 24 10.7 24 24s-10.7 24-24 24l-56 0 0 32 40 0c13.3 0 24 10.7 24 24s-10.7 24-24 24l-40 0 0 40c0 13.3-10.7 24-24 24s-24-10.7-24-24l0-144c0-13.3 10.7-24 24-24z"/></svg>
                </summary>
                <div class="editor-options-panel editor-gif-panel">
                    <h2 id="editor-gif-heading">Trending GIFs</h2>
                    <div class="editor-gif-tabs" role="group" aria-label="KLIPY media type">
                        <button class="editor-gif-tab" id="editor-gif-tab-gifs" type="button" data-gif-type="gifs" aria-pressed="true">GIFs</button>
                        <button class="editor-gif-tab" id="editor-gif-tab-stickers" type="button" data-gif-type="stickers" aria-pressed="false">Stickers</button>
                    </div>
                    <label for="editor-gif-search">Search GIFs or stickers</label>
                    <input id="editor-gif-search" type="search" maxlength="100" autocomplete="off" placeholder="Search KLIPY">
                    <p id="editor-gif-status" role="status" aria-live="polite">Trending GIFs from KLIPY.</p>
                    <div class="editor-gif-results" id="editor-gif-results"></div>
                    <button class="editor-gif-more" id="editor-gif-more" type="button" hidden>Load more</button>
                    <p class="editor-gif-credit"><a href="https://klipy.com/" target="_blank" rel="noopener noreferrer">Powered by KLIPY</a></p>
                </div>
            </details>
            <?php endif; ?>
            <?php if (is_array($post) && isset($post['id']) && ($post['status'] ?? '') === 'draft'): ?>
            <details class="editor-draft-share-options" id="editor-draft-share" name="editor-toolbar-menus"<?= is_string($draftShareToken ?? null) || is_string($draftShareMessage ?? null) ? ' open' : '' ?>>
                <summary class="editor-icon" aria-label="Share draft for proofreading" title="Share draft for proofreading">
                    <svg aria-hidden="true" viewBox="0 0 640 512"><path fill="currentColor" d="M582.5 64.3C614.8 67.6 640 94.9 640 128l0 256-.3 6.5c-3.1 30.1-27 54.1-57.1 57.1l-6.5 .3-512 0-6.5-.3c-30.1-3.1-54.1-27-57.1-57.1L0 384 0 128C0 94.9 25.2 67.6 57.5 64.3l6.5-.3 512 0 6.5 .3zM64 112c-8.8 0-16 7.2-16 16l0 256c0 8.8 7.2 16 16 16l512 0c8.8 0 16-7.2 16-16l0-256c0-8.8-7.2-16-16-16L64 112zm80 64c26.5 0 48 21.5 48 48 0 10.3-3.3 19.8-8.8 27.6 10.2 8.8 16.8 21.8 16.8 36.4 0 26.5-21.5 48-48 48l-40 0c-7.7 0-14.2-5.5-15.7-12.8L96 320 96 192c0-8.8 7.2-16 16-16l32 0zm160 0c8.8 0 16 7.2 16 16s-7.2 16-16 16l-48 0 0 32 32 0c8.8 0 16 7.2 16 16s-7.2 16-16 16l-32 0 0 32 48 0c8.8 0 16 7.2 16 16s-7.2 16-16 16l-64 0c-8.8 0-16-7.2-16-16l0-128 .3-3.2c1.5-7.3 8-12.8 15.7-12.8l64 0zm112 0c8.8 0 16 7.2 16 16s-7.2 16-16 16l-16 0 0 112c0 8.8-7.2 16-16 16s-16-7.2-16-16l0-112-16 0c-8.8 0-16-7.2-16-16s7.2-16 16-16l64 0zm88 0c22.1 0 40 17.9 40 40l0 104c0 8.8-7.2 16-16 16s-16-7.2-16-16l0-32-32 0 0 32c0 8.8-7.2 16-16 16s-16-7.2-16-16l0-104c0-22.1 17.9-40 40-40l16 0zM128 304l24 0c8.8 0 16-7.2 16-16s-7.2-16-16-16l-24 0 0 32zm360-96c-4.4 0-8 3.6-8 8l0 40 32 0 0-40c0-4.4-3.6-8-8-8l-16 0zM128 240l16 0c8.8 0 16-7.2 16-16s-7.2-16-16-16l-16 0 0 32z"/></svg>
                </summary>
                <div class="editor-options-panel editor-draft-share-panel" aria-labelledby="editor-draft-share-title">
                    <h2 id="editor-draft-share-title">Share draft for proofreading</h2>
                    <p>Anyone with the private link can read this unpublished draft. The link stops working when the post is published or you revoke it.</p>
                    <?php if (is_string($draftShareMessage ?? null)): ?><p data-toast="success" role="status"><?= \Inklet\Core\Security::e($draftShareMessage) ?></p><?php endif; ?>
                    <?php if (is_string($draftShareToken ?? null)): ?>
                        <?php $draftShareUrl = rtrim((string)\Inklet\Core\App::config('url'), '/') . '/draft-preview/' . $draftShareToken; ?>
                        <label for="draft-share-link">New private link (shown only once)</label>
                        <input id="draft-share-link" type="url" readonly value="<?= \Inklet\Core\Security::e($draftShareUrl) ?>">
                    <?php elseif (!empty($draftShareActive)): ?>
                        <p>A private link is active. Generating a new one will invalidate the previous link.</p>
                    <?php endif; ?>
                    <button type="submit" form="draft-share-create-form">
                        <?= !empty($draftShareActive) ? 'Generate a new link' : 'Generate private link' ?>
                    </button>
                    <?php if (!empty($draftShareActive)): ?>
                        <button type="submit" form="draft-share-revoke-form">Revoke link</button>
                    <?php endif; ?>
                </div>
            </details>
            <?php endif; ?>
            <details class="editor-options" name="editor-toolbar-menus"<?= !empty($error) ? ' open' : '' ?>>
                <summary class="editor-icon" aria-label="Post options" title="Post options"><svg aria-hidden="true" viewBox="0 0 512 512"><path fill="currentColor" d="M205.5 92.7l13.7-60.7 73.6 0 13.7 60.7c1.7 7.4 6.8 13.6 13.8 16.7 10.8 4.8 21 10.7 30.4 17.6 6.1 4.5 14.1 5.9 21.4 3.6l59.5-18.5 36.8 63.8-45.8 42.3c-5.6 5.2-8.4 12.7-7.6 20.2 1.3 11.5 1.3 23.7 0 35.2-.8 7.6 2 15.1 7.6 20.2l45.8 42.3-36.8 63.8-59.5-18.5c-7.3-2.3-15.2-.9-21.4 3.6-9.4 6.9-19.6 12.9-30.4 17.6-7 3.1-12.1 9.3-13.8 16.7l-13.7 60.7-73.6 0-13.7-60.7c-1.7-7.4-6.8-13.6-13.8-16.7-10.8-4.8-21-10.7-30.4-17.6-6.1-4.5-14.1-5.9-21.4-3.6l-59.5 18.5-36.8-63.8 45.8-42.3c5.6-5.2 8.4-12.7 7.6-20.2-1.3-11.5-1.3-23.7 0-35.2 .8-7.6-2-15.1-7.6-20.2l-45.8-42.3 36.8-63.8 59.5 18.5c7.3 2.3 15.2 .9 21.4-3.6 9.4-6.9 19.6-12.9 30.4-17.6 7-3.1 12.1-9.3 13.8-16.7zM212.8-16c-18.7 0-34.9 13-39 31.2L161.2 70.8c-6.3 3.2-12.3 6.7-18.2 10.5L88.6 64.4c-17.9-5.6-37.2 2-46.5 18.2L-1.1 157.4c-9.3 16.2-6.2 36.7 7.5 49.4l41.9 38.7c-.3 6.9-.3 14 0 21L6.4 305.2c-13.7 12.7-16.9 33.2-7.5 49.4l43.2 74.8c9.3 16.2 28.7 23.7 46.5 18.2l54.5-16.9c5.9 3.8 11.9 7.3 18.2 10.5l12.6 55.6c4.1 18.2 20.3 31.2 39 31.2l86.4 0c18.7 0 34.9-13 39-31.2l12.6-55.6c6.3-3.2 12.3-6.7 18.2-10.5l54.5 16.9c17.9 5.6 37.2-2 46.5-18.2l43.2-74.8c9.3-16.2 6.2-36.7-7.5-49.4l-41.9-38.7c.3-6.9 .3-14 0-21l41.9-38.7c13.7-12.7 16.8-33.2 7.5-49.4L470 82.6c-9.4-16.2-28.7-23.7-46.5-18.2L369 81.3c-5.9-3.8-11.9-7.3-18.2-10.5L338.3 15.2C334.1-3 317.9-16 299.2-16l-86.4 0zM304 256a48 48 0 1 1 -96 0 48 48 0 1 1 96 0zm-48-96a96 96 0 1 0 0 192 96 96 0 1 0 0-192z"/></svg></summary>
                <div class="editor-options-panel">
                    <h2>Post options</h2>
                    <p class="editor-reactions-note">Anonymous reactions are <strong><?= !empty($allowReactions) ? 'enabled' : 'disabled' ?></strong> for this blog’s published posts. <a href="/settings/blog">Manage in Blog &amp; Design → Reading and editor</a>.</p>
                    <label for="editor-title">Custom title (optional)</label>
                    <input id="editor-title" name="title" value="<?= \Inklet\Core\Security::e($automaticTitle ? '' : ($post['title'] ?? '')) ?>" placeholder="Automatically generated from the heading">
                    <label for="editor-excerpt">Separate pull-out (optional)</label>
                    <textarea id="editor-excerpt" name="excerpt" maxlength="1000" style="min-height:6rem"><?= \Inklet\Core\Security::e($post['excerpt']??'') ?></textarea>
                </div>
            </details>
            </div>
            <div class="editor-save-actions" role="group" aria-label="Post actions">
                <?php $defaultAction = !empty($post['scheduled_at']) ? 'schedule' : (($post['status'] ?? 'draft') === 'published' ? 'published' : 'draft'); ?>
                <button class="editor-default-submit" type="submit" name="action" value="<?= \Inklet\Core\Security::e($defaultAction) ?>" aria-hidden="true" tabindex="-1"></button>
                <button class="editor-toolbar-action editor-save-draft-action" id="editor-save-draft" type="submit" name="action" value="draft" aria-label="Save as draft" title="Save as draft">
                    <svg aria-hidden="true" viewBox="0 0 448 512"><path fill="currentColor" d="M64 80c-8.8 0-16 7.2-16 16l0 320c0 8.8 7.2 16 16 16l320 0c8.8 0 16-7.2 16-16l0-242.7c0-4.2-1.7-8.3-4.7-11.3L320 86.6 320 176c0 17.7-14.3 32-32 32l-160 0c-17.7 0-32-14.3-32-32l0-96-32 0zm80 0l0 80 128 0 0-80-128 0zM0 96C0 60.7 28.7 32 64 32l242.7 0c17 0 33.3 6.7 45.3 18.7L429.3 128c12 12 18.7 28.3 18.7 45.3L448 416c0 35.3-28.7 64-64 64L64 480c-35.3 0-64-28.7-64-64L0 96zM160 320a64 64 0 1 1 128 0 64 64 0 1 1 -128 0z"/></svg>
                    <span>Save draft</span>
                    <span class="editor-last-saved" id="editor-last-saved" aria-live="polite" aria-atomic="true">
                        Last saved: <?= isset($post['updated_at']) ? date('d.m.Y H:i:s', (int)$post['updated_at']) : 'Not saved yet' ?>
                    </span>
                </button>
                <div class="editor-publish-control">
                    <button class="editor-toolbar-action" id="editor-publish" type="button" aria-label="Publish options" title="Publish options" aria-expanded="false" aria-controls="editor-publish-menu">
                        <svg aria-hidden="true" viewBox="0 0 576 512"><path fill="currentColor" d="M169.9 280L94.9 448.6 461.2 280 169.9 280zm291.3-48L94.9 63.4 169.9 232 461.2 232zM34.8 465.6L128 256 34.8 46.4C33 42.2 32 37.6 32 33 32 14.8 46.7 0 64.8 0 69.5 0 74.2 1 78.5 3L554.2 222c13.3 6.1 21.8 19.4 21.8 34s-8.5 27.9-21.8 34L78.5 509c-4.3 2-9 3-13.7 3-18.1 0-32.8-14.8-32.8-33 0-4.6 1-9.2 2.8-13.4z"/></svg>
                        <span>Publish</span>
                    </button>
                    <div class="editor-publish-menu" id="editor-publish-menu" hidden role="group" aria-labelledby="editor-publish-menu-title">
                        <h2 id="editor-publish-menu-title">Publish options</h2>
                        <label for="editor-publish-at">Schedule date and time</label>
                        <input id="editor-publish-at" name="publish_at" type="datetime-local" step="60" value="<?= \Inklet\Core\Security::e(is_string($_POST['publish_at'] ?? null) ? $_POST['publish_at'] : '') ?>" data-scheduled-at="<?= (int)($post['scheduled_at'] ?? 0) ?>" aria-describedby="editor-publish-timezone-note">
                        <input id="editor-publish-timezone" name="publish_timezone" type="hidden" value="<?= \Inklet\Core\Security::e(is_string($_POST['publish_timezone'] ?? null) ? $_POST['publish_timezone'] : 'UTC') ?>">
                        <p class="editor-publish-timezone" id="editor-publish-timezone-note">Times use your local time zone.</p>
                        <div class="editor-publish-options">
                            <button class="editor-publish-option" id="editor-publish-now" type="submit" name="action" value="published">Publish now</button>
                            <button class="editor-publish-option" type="submit" name="action" value="schedule">Schedule</button>
                        </div>
                    </div>
                </div>
                <a class="editor-icon editor-dashboard-icon" href="/dashboard" aria-label="Back to dashboard" title="Back to dashboard">
                    <svg aria-hidden="true" viewBox="0 0 384 512"><path fill="currentColor" d="M7.5 105c-9.4-9.4-9.4-24.6 0-33.9s24.6-9.4 33.9 0l151 151 151-151c9.4-9.4 24.6-9.4 33.9 0s9.4 24.6 0 33.9l-151 151 151 151c9.4 9.4 9.4 24.6 0 33.9s-24.6 9.4-33.9 0l-151-151-151 151c-9.4 9.4-24.6 9.4-33.9 0s-9.4-24.6 0-33.9l151-151-151-151z"/></svg>
                </a>
            </div>
        </div>
        <?php if(!empty($error)): ?><p class="error" data-toast="error" role="alert"><?= \Inklet\Core\Security::e($error) ?></p><?php endif; ?>
        <p class="editor-schedule-status" id="editor-schedule-status" data-scheduled-at="<?= (int)($post['scheduled_at'] ?? 0) ?>" role="status" aria-live="polite" hidden></p>
        <div class="editor-local-draft-notice" id="editor-local-draft-notice" role="region" aria-label="Local draft recovery" hidden>
            <span>Unsaved changes from an earlier session are available.</span>
            <div class="editor-local-draft-actions">
                <button id="restore-draft" type="button">Restore local draft</button>
                <button id="dismiss-local-draft" class="editor-dismiss-local-draft" type="button" aria-label="Discard local draft" title="Discard local draft">
                    <svg aria-hidden="true" viewBox="0 0 24 24"><path d="m6 6 12 12M18 6 6 18" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round"/></svg>
                </button>
            </div>
        </div>
        <div class="editor-grid" id="editor-grid">
            <div class="editor-writing-panel" id="editor-writing-panel">
                <textarea id="editor-body" name="body_markdown" aria-label="Post in Markdown" required autofocus placeholder="Just start writing… &#10;&#10;The first heading (# to ####) becomes the title.&#10;Use &lt;!--more--&gt; to determine where the preview ends in the overview."><?= \Inklet\Core\Security::e($editorBody) ?></textarea>
                <p class="editor-word-counter muted" id="editor-word-counter" aria-live="off">
                    <span id="editor-word-count-value"><?= number_format($editorWordCount) ?></span> words
                    <?php if ($postWordGoal > 0): ?><span class="editor-word-goal"> · target <?= number_format($postWordGoal) ?></span><?php endif; ?>
                </p>
            </div>
            <section id="preview-panel" aria-label="Post preview" hidden><div id="editor-preview" class="post-body" aria-live="polite"></div></section>
        </div>
        <p id="editor-status" class="muted" role="status" aria-live="polite"></p>
    </form>
</div>
<?php if (is_array($post) && isset($post['id']) && ($post['status'] ?? '') === 'draft'): ?>
<form id="draft-share-create-form" method="post" action="/editor/<?= (int)$post['id'] ?>/draft-share" hidden>
    <input type="hidden" name="_csrf" value="<?= \Inklet\Core\Security::csrf() ?>">
    <input type="hidden" name="action" value="create">
</form>
<?php if (!empty($draftShareActive)): ?>
    <form id="draft-share-revoke-form" method="post" action="/editor/<?= (int)$post['id'] ?>/draft-share" hidden>
        <input type="hidden" name="_csrf" value="<?= \Inklet\Core\Security::csrf() ?>">
        <input type="hidden" name="action" value="revoke">
    </form>
<?php endif; ?>
<?php endif; ?>
