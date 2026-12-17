<?php
declare(strict_types=1);
$blogErrors = [
    'invalid_title' => 'Enter a blog name with no more than 190 characters.',
    'limit' => 'You have reached the maximum number of blogs allowed for your account.',
    'delete_confirmation' => 'The password or confirmation text was incorrect. No blog was deleted.',
];
?>
<h1>My Blogs</h1>
<?php require __DIR__ . '/settings_tabs.php'; ?>
<p class="settings-intro">Keep each publication separate, with its own design, posts, and Mastodon/Bluesky accounts.</p>
<?php if (!empty($created)): ?><p class="success" data-toast="success">Your new blog is ready. It is now selected.</p><?php endif; ?>
<?php if (!empty($deleted)): ?><p class="success" data-toast="success">The blog and its posts have been deleted.</p><?php endif; ?>
<?php if (isset($blogErrors[$error])): ?><p class="error" data-toast="error"><?= \Inklet\Core\Security::e($blogErrors[$error]) ?></p><?php endif; ?>

<div class="blog-manager-summary">
    <span class="blog-manager-summary__count"><?= count($blogs) ?> of <?= (int)$blogLimit ?> blogs</span>
    <span>Each blog has its own settings and social connections.</span>
</div>
<section class="blog-manager-grid" aria-label="Your blogs">
    <?php foreach ($blogs as $managedBlog): ?>
        <?php $isActive = (int)$managedBlog['id'] === (int)$activeBlogId; ?>
        <article class="blog-manager-card<?= $isActive ? ' blog-manager-card--active' : '' ?>">
            <div class="blog-manager-card__top">
                <span class="blog-manager-card__mark" aria-hidden="true"><?= \Inklet\Core\Security::e(mb_strtoupper(mb_substr((string)$managedBlog['title'], 0, 1))) ?></span>
                <?php if ($isActive): ?><span class="settings-status settings-status--ready">Currently selected</span><?php endif; ?>
            </div>
            <h2><?= \Inklet\Core\Security::e($managedBlog['title']) ?></h2>
            <a class="blog-manager-card__url" href="<?= \Inklet\Core\Security::e(blog_path((string)$managedBlog['slug'])) ?>">
                <?= \Inklet\Core\Security::e(rtrim((string)\Inklet\Core\App::config('url'), '/') . blog_path((string)$managedBlog['slug'])) ?>
            </a>
            <p class="blog-manager-card__stats">
                <?= (int)$managedBlog['post_count'] ?> <?= (int)$managedBlog['post_count'] === 1 ? 'post' : 'posts' ?>
                · <?= (int)$managedBlog['published_count'] ?> published
            </p>
            <div class="blog-manager-card__actions">
                <?php if (!$isActive): ?>
                    <form method="post" action="/settings/blogs/select">
                        <input type="hidden" name="_csrf" value="<?= \Inklet\Core\Security::csrf() ?>">
                        <input type="hidden" name="blog_id" value="<?= (int)$managedBlog['id'] ?>">
                        <input type="hidden" name="return_to" value="blogs">
                        <button type="submit">Switch to this blog</button>
                    </form>
                <?php else: ?>
                    <a class="button" href="/dashboard">Open dashboard</a>
                <?php endif; ?>
                <a class="button blog-manager-card__secondary" href="/settings/blog?blog_id=<?= (int)$managedBlog['id'] ?>">Blog &amp; Design</a>
                <a class="button blog-manager-card__secondary" href="/settings/mastodon?blog_id=<?= (int)$managedBlog['id'] ?>">Mastodon</a>
                <a class="button blog-manager-card__secondary" href="/settings/bluesky?blog_id=<?= (int)$managedBlog['id'] ?>">Bluesky</a>
                <button type="button" class="danger-button" data-confirm-open="delete-blog-<?= (int)$managedBlog['id'] ?>" aria-haspopup="dialog" aria-controls="delete-blog-<?= (int)$managedBlog['id'] ?>">Delete</button>
            </div>
            <dialog class="confirm-dialog" id="delete-blog-<?= (int)$managedBlog['id'] ?>" aria-labelledby="delete-blog-title-<?= (int)$managedBlog['id'] ?>">
                <form method="post" action="/settings/blogs/delete/<?= (int)$managedBlog['id'] ?>">
                    <input type="hidden" name="_csrf" value="<?= \Inklet\Core\Security::csrf() ?>">
                    <h2 id="delete-blog-title-<?= (int)$managedBlog['id'] ?>">Delete this blog permanently?</h2>
                    <p><strong><?= \Inklet\Core\Security::e($managedBlog['title']) ?></strong>, its posts, media, and Mastodon/Bluesky connections will be deleted. Your account and other blogs will remain.</p>
                    <label for="delete-password-<?= (int)$managedBlog['id'] ?>">Current password</label>
                    <input id="delete-password-<?= (int)$managedBlog['id'] ?>" name="current_password" type="password" required autocomplete="current-password">
                    <label for="delete-confirmation-<?= (int)$managedBlog['id'] ?>">Type <code>DELETE</code> to confirm</label>
                    <input id="delete-confirmation-<?= (int)$managedBlog['id'] ?>" name="delete_confirmation" required pattern="DELETE" title="Type DELETE exactly" autocomplete="off">
                    <div class="confirm-dialog-actions">
                        <button class="danger-button">Delete blog and its content</button>
                        <button type="button" data-confirm-close>Cancel</button>
                    </div>
                </form>
            </dialog>
        </article>
    <?php endforeach; ?>
</section>

<?php if (count($blogs) < $blogLimit): ?>
    <section class="settings-card blog-manager-create">
        <div class="settings-card__heading">
            <h2>Create another blog</h2>
            <p><?= (int)$blogLimit - count($blogs) ?> <?= (int)$blogLimit - count($blogs) === 1 ? 'blog slot is' : 'blog slots are' ?> available.</p>
        </div>
        <form method="post" action="/settings/blogs/create">
            <input type="hidden" name="_csrf" value="<?= \Inklet\Core\Security::csrf() ?>">
            <label for="new-blog-title">Blog name</label>
            <input id="new-blog-title" name="title" maxlength="190" required placeholder="e.g. Field Notes">
            <button type="submit">Create blog</button>
        </form>
    </section>
<?php else: ?>
    <p class="muted">You have reached the blog limit set by the administrator.</p>
<?php endif; ?>
