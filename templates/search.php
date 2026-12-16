<?php
declare(strict_types=1);
$isBlogSearch = is_array($blog ?? null);
?>
<section class="search-page">
    <p class="search-page__eyebrow"><?= $isBlogSearch ? 'Searching in' : 'Discover something new' ?></p>
    <h1><?= $isBlogSearch ? \Inklet\Core\Security::e($blog['title']) : 'Search' ?></h1>
    <?php if ($isBlogSearch): ?><p class="search-page__back"><a href="<?= \Inklet\Core\Security::e(blog_path((string)$blog['slug'])) ?>">← Back to the blog</a></p><?php endif; ?>
    <form method="get" action="/search" class="search-form">
        <?php if ($isBlogSearch): ?><input type="hidden" name="blog" value="<?= \Inklet\Core\Security::e($blog['slug']) ?>"><?php endif; ?>
        <label for="q">What are you looking for?</label>
        <div class="search-form__controls">
            <input id="q" name="q" type="search" value="<?= \Inklet\Core\Security::e($term) ?>" maxlength="100" placeholder="Try a title, topic, or phrase..." autocomplete="off">
            <button type="submit"><span aria-hidden="true">⌕</span> Search</button>
        </div>
    </form>

    <?php if ($term !== ''): ?>
        <section class="search-results" aria-live="polite">
            <div class="search-results__heading">
                <h2>Results</h2>
                <span><?= count($posts) ?> <?= count($posts) === 1 ? 'post' : 'posts' ?></span>
            </div>
            <?php if (!$posts): ?>
                <div class="search-empty">
                    <span class="search-empty__icon" aria-hidden="true">⌕</span>
                    <h3>No matching posts</h3>
                    <p>Try a different word or a shorter phrase.</p>
                </div>
            <?php else: ?>
                <?php foreach ($posts as $post): ?>
                    <article class="search-result">
                        <small class="search-result__meta">
                            <?php if (!$isBlogSearch): ?><a href="<?= \Inklet\Core\Security::e(blog_path((string)$post['blog_slug'])) ?>"><?= \Inklet\Core\Security::e($post['blog_title']) ?></a><span aria-hidden="true">·</span><?php endif; ?>
                            <time datetime="<?= gmdate('Y-m-d', (int)$post['published_at']) ?>"><?= date('d.m.Y', (int)$post['published_at']) ?></time>
                            <span aria-hidden="true">·</span>
                            <?= \Inklet\Core\Security::e(\Inklet\Core\Markdown::readingTime(\Inklet\Core\Markdown::postBody($post))) ?>
                        </small>
                        <h3><a href="/blog/<?= rawurlencode((string)$post['blog_slug']) ?>/<?= rawurlencode((string)$post['slug']) ?>"><?= \Inklet\Core\Security::e($post['title']) ?></a></h3>
                        <?php $summaryPost = $post; require __DIR__ . '/post_summary.php'; ?>
                    </article>
                <?php endforeach; ?>
            <?php endif; ?>
        </section>
    <?php else: ?>
        <p class="search-hint">Enter a search term to find published posts<?= $isBlogSearch ? ' in this blog' : '' ?>.</p>
    <?php endif; ?>
</section>
