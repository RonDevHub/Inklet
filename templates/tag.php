<?php
declare(strict_types=1);
?>
<h1>Tag: #<?= \Inklet\Core\Security::e($tag) ?></h1>
<?php if(!$posts): ?><p>There are no published posts for this day.</p><?php endif; ?>
<?php foreach($posts as $post): ?><article><small><a href="<?= \Inklet\Core\Security::e(blog_path((string)$post['blog_slug'])) ?>"><?= \Inklet\Core\Security::e($post['blog_title']) ?></a></small><h2><a href="/blog/<?= \Inklet\Core\Security::e($post['blog_slug']) ?>/<?= \Inklet\Core\Security::e($post['slug']) ?>"><?= \Inklet\Core\Security::e($post['title']) ?></a></h2><?php $summaryPost = $post; require __DIR__ . '/post_summary.php'; ?></article><?php endforeach; ?>
