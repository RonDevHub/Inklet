<?php
declare(strict_types=1);
?>
<h1><?= $post?'Edit post':'New post' ?></h1>
<?php if(!empty($error)): ?><p class="error"><?= \Inklet\Core\Security::e($error) ?></p><?php endif; ?>
<p id="editor-status" class="muted" role="status" aria-live="polite"></p>
<button id="restore-draft" type="button" hidden>Restore local draft</button>
<form id="editor-form" method="post" enctype="multipart/form-data" data-user-id="<?= (int)($_SESSION['user_id'] ?? 0) ?>">
    <input type="hidden" name="_csrf" value="<?= \Inklet\Core\Security::csrf() ?>">
    <label for="editor-title">Titel</label>
    <input id="editor-title" name="title" required value="<?= \Inklet\Core\Security::e($post['title']??'') ?>">
    <label for="editor-excerpt">Excerpt (max. 1000 characters)</label>
    <textarea id="editor-excerpt" name="excerpt" maxlength="1000" style="min-height:6rem"><?= \Inklet\Core\Security::e($post['excerpt']??'') ?></textarea>
    <label for="editor-tags">Tags (comma-separated, maximum 10)</label>
    <input id="editor-tags" name="tags" value="<?= \Inklet\Core\Security::e(implode(', ',$postTags??[])) ?>">
    <h2>Media Attachments</h2>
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
    <label for="editor-body">Markdown</label>
    <button id="preview-toggle" type="button" aria-expanded="true" aria-controls="preview-panel">Hide live preview</button>
    <div class="editor-grid" id="editor-grid">
        <textarea id="editor-body" name="body_markdown" required><?= \Inklet\Core\Security::e($post['body_markdown']??'') ?></textarea>
        <section id="preview-panel"><h2>Preview</h2><div id="editor-preview" class="post-body" aria-live="polite"></div></section>
    </div>
    <label for="editor-status-select">Status</label>
    <select id="editor-status-select" name="status"><option value="draft" <?= ($post['status']??'draft')==='draft'?'selected':'' ?>>Draft</option><option value="published" <?= ($post['status']??'')==='published'?'selected':'' ?>>Published</option></select>
    <button>Save</button>
</form>