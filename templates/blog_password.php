<section class="blog-password-prompt">
    <p class="muted">Password-protected blog</p>
    <h1><?= \Inklet\Core\Security::e($blog['title']) ?></h1>
    <p>Enter the password shared with you for this blog.</p>
    <form method="post" action="/blog/<?= rawurlencode((string)$blog['slug']) ?>/unlock" class="blog-password-prompt__form">
        <input type="hidden" name="_csrf" value="<?= \Inklet\Core\Security::csrf() ?>">
        <input type="hidden" name="return_to" value="<?= \Inklet\Core\Security::e($returnTo) ?>">
        <label for="blog-access-password">Password</label>
        <input id="blog-access-password" type="password" name="password" autocomplete="current-password" required>
        <button type="submit">Open blog</button>
    </form>
</section>
