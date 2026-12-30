<?php
declare(strict_types=1);
?>
<?php if (!empty($images['cover'])): ?><img src="/media/<?= \Inklet\Core\Security::e($images['cover']['filename']) ?>" alt="" width="<?= max(1, (int)($images['cover']['width'] ?? 1)) ?>" height="<?= max(1, (int)($images['cover']['height'] ?? 1)) ?>" decoding="async" fetchpriority="high" style="width:100%;max-height:24rem;object-fit:cover"><?php endif; ?>
<?php if (!empty($images['logo'])): ?><p><img src="/media/<?= \Inklet\Core\Security::e($images['logo']['filename']) ?>" alt="<?= \Inklet\Core\Security::e($blog['title']) ?>" width="<?= max(1, (int)($images['logo']['width'] ?? 1)) ?>" height="<?= max(1, (int)($images['logo']['height'] ?? 1)) ?>" decoding="async" fetchpriority="high" style="max-width:12rem;max-height:8rem;object-fit:contain"></p><?php endif; ?>
<h1 data-user-content><?= \Inklet\Core\Security::e($blog['title']) ?><?php if ($showVerifiedBlogBadge): ?><img class="verified-blog-badge verified-blog-badge--title" src="/assets/svg/verified-writing-badge.svg" alt="Verified blog" title="Verified blog"><?php endif; ?></h1><?php if ($blogDescriptionHtml !== ''): ?><p class="blog-description"><?= $blogDescriptionHtml ?></p><?php endif; ?>
<p class="muted"><a href="/blog/<?= rawurlencode($blog['slug']) ?>/feed.xml">RSS feed of this blog</a></p>
<form method="get" action="/search" class="blog-search">
    <input type="hidden" name="blog" value="<?= \Inklet\Core\Security::e($blog['slug']) ?>">
    <label for="blog-search">Find a post</label>
    <div class="blog-search__controls">
        <input id="blog-search" type="search" name="q" maxlength="100" placeholder="Search this blog..." required>
        <button type="submit"><span aria-hidden="true">⌕</span> Search</button>
    </div>
</form>
<?php if($tags): ?><p>Tags: <?php foreach($tags as $tag): ?><a href="/tag/<?= \Inklet\Core\Security::e($tag['slug']) ?>">#<?= \Inklet\Core\Security::e($tag['name']) ?></a> <?php endforeach; ?></p><?php endif; ?>
    <?php if (!empty($_SESSION['user_id'])): ?><p><a class="button" href="/editor">Write a new post</a></p><?php endif; ?>
<div class="blog-post-feed" data-live-feed>
<?php foreach($posts as $p): ?><article><small><?= date('d.m.Y',(int)$p['published_at']) ?> · <?= \Inklet\Core\Security::e(\Inklet\Core\Markdown::readingTime(\Inklet\Core\Markdown::postBody($p))) ?><?php if (!empty($_SESSION['user_id'])): ?> · <a class="inline-icon-link" href="/editor/<?= (int)$p['id'] ?>" aria-label="Edit post" title="Edit post"><svg class="inline-icon" style="--inline-icon-size: 18px" aria-hidden="true" viewBox="0 0 512 512"><path fill="currentColor" d="M404 32c-10.7 0-20.9 4.2-28.5 11.8l-58.5 58.5 92.7 92.7 58.5-58.5c7.6-7.6 11.8-17.8 11.8-28.5s-4.2-20.9-11.8-28.5L432.5 43.8C424.9 36.2 414.7 32 404 32zM93 326.3L185.7 419 387 217.7 294.3 125 93 326.3zM72 350.6c-2 3.7-3.6 7.7-4.8 11.8L35.5 476.5 149.6 444.8c4.1-1.1 8.1-2.7 11.8-4.8L72 350.6zM352.9 21.2C366.4 7.6 384.8 0 404 0s37.6 7.6 51.1 21.2l35.7 35.7C504.4 70.4 512 88.8 512 108s-7.6 37.6-21.2 51.1l-294 294c-10.7 10.7-24.1 18.5-38.7 22.6L30.4 511.1c-8.3 2.3-17.3 0-23.4-6.2s-8.5-15.1-6.2-23.4L36.4 353.8c4.1-14.6 11.8-27.9 22.6-38.7l294-294z"/></svg></a><?php endif; ?></small><h2><a href="/blog/<?= \Inklet\Core\Security::e($blog['slug']) ?>/<?= \Inklet\Core\Security::e($p['slug']) ?>"><?= \Inklet\Core\Security::e($p['title']) ?></a></h2><?php $summaryPost = $p; require __DIR__ . '/post_summary.php'; ?></article><?php endforeach; ?>
<?php if ($pages > 1): ?>
    <nav aria-label="Blog pages">
        <?php if ($page > 1): ?><a href="<?= \Inklet\Core\Security::e(blog_path((string)$blog['slug'])) ?>?page=<?= $page - 1 ?>">← Previous page</a><?php endif; ?>
        <span>Page <?= $page ?> of <?= $pages ?></span>
        <?php if ($page < $pages): ?><a href="<?= \Inklet\Core\Security::e(blog_path((string)$blog['slug'])) ?>?page=<?= $page + 1 ?>">Next page →</a><?php endif; ?>
    </nav>
<?php endif; ?>
</div>