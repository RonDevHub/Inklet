<?php
declare(strict_types=1);
?>
<h1>Search</h1>
<?php if($blogSlug): ?><p class="muted">Search in the blog <?= \Inklet\Core\Security::e($blogSlug) ?></p><?php endif; ?>
<form method="get" action="/search">
<?php if($blogSlug): ?><input type="hidden" name="blog" value="<?= \Inklet\Core\Security::e($blogSlug) ?>"><?php endif; ?>
<label for="q">Search term</label><input id="q" name="q" type="search" value="<?= \Inklet\Core\Security::e($term) ?>" maxlength="100"><button>Search</button>
</form>
<?php if($term === ''): ?><p>Please enter a search term.</p><?php elseif(!$posts): ?><p>No posts found.</p><?php endif; ?>
<?php foreach($posts as $post): ?><article><small><a href="<?= \Inklet\Core\Security::e(blog_path((string)$post['blog_slug'])) ?>"><?= \Inklet\Core\Security::e($post['blog_title']) ?></a></small><h2><a href="/blog/<?= \Inklet\Core\Security::e($post['blog_slug']) ?>/<?= \Inklet\Core\Security::e($post['slug']) ?>"><?= \Inklet\Core\Security::e($post['title']) ?></a></h2><?php $summaryPost = $post; require __DIR__ . '/post_summary.php'; ?></article><?php endforeach; ?>
