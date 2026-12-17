<?php
declare(strict_types=1);
$errorKind = in_array($errorKind, [
    'page-not-found',
    'blog-not-found',
    'post-not-found',
    'blog-restricted',
    'post-restricted',
    'no-blog',
    'empty-instance',
    'empty-blog',
    'forbidden',
    'bad-request',
    'method-not-allowed',
    'conflict',
    'rate-limited',
    'server-error',
    'service-unavailable',
], true) ? $errorKind : 'page-not-found';
?>
<section class="error-page" data-error-kind="<?= \Inklet\Core\Security::e($errorKind) ?>"<?= in_array($errorKind, ['empty-blog', 'empty-instance'], true) ? ' data-live-feed' : '' ?>>
    <div class="error-illustration" aria-hidden="true">
        <span class="error-illustration__orbit"></span>
        <span class="error-illustration__spark error-illustration__spark--one"></span>
        <span class="error-illustration__spark error-illustration__spark--two"></span>
        <span class="error-illustration__object">
            <span class="error-illustration__object-mark"><?= \Inklet\Core\Security::e($errorCode) ?></span>
            <span class="error-illustration__object-line"></span>
            <span class="error-illustration__object-line"></span>
        </span>
        <span class="error-illustration__satellite"></span>
    </div>
    <div class="error-page__copy">
        <p class="error-page__code"><?= \Inklet\Core\Security::e($errorCode) ?></p>
        <h1><?= \Inklet\Core\Security::e($errorTitle) ?></h1>
        <p><?= \Inklet\Core\Security::e($errorMessage) ?></p>
        <?php if ($errorKind === 'empty-blog' && is_array($blog) && isset($blog['slug'])): ?>
            <form method="get" action="/search" class="blog-search">
                <input type="hidden" name="blog" value="<?= \Inklet\Core\Security::e($blog['slug']) ?>">
                <label for="empty-blog-search">Find a post</label>
                <div class="blog-search__controls">
                    <input id="empty-blog-search" type="search" name="q" maxlength="100" placeholder="Search this blog..." required>
                    <button type="submit"><span aria-hidden="true">⌕</span> Search</button>
                </div>
            </form>
        <?php endif; ?>
        <nav class="error-page__actions" aria-label="Error page navigation">
            <a class="button" href="<?= \Inklet\Core\Security::e($errorActionUrl) ?>"><?= \Inklet\Core\Security::e($errorActionLabel) ?></a>
            <?php if ($errorActionUrl !== '/'): ?><a href="/">Go to the homepage</a><?php endif; ?>
        </nav>
    </div>
</section>
