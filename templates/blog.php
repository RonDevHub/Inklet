<?php
declare(strict_types=1);
?>
<?php if (!empty($images['cover'])): ?><img src="/media/<?= \Inklet\Core\Security::e($images['cover']['filename']) ?>" alt="" style="width:100%;max-height:24rem;object-fit:cover"><?php endif; ?>
<?php if (!empty($images['logo'])): ?><p><img src="/media/<?= \Inklet\Core\Security::e($images['logo']['filename']) ?>" alt="<?= \Inklet\Core\Security::e($blog['title']) ?>" style="max-width:12rem;max-height:8rem;object-fit:contain"></p><?php endif; ?>
<h1><?= \Inklet\Core\Security::e($blog['title']) ?></h1><?php if ($blogDescriptionHtml !== ''): ?><p><?= $blogDescriptionHtml ?></p><?php endif; ?>
<p class="muted"><a href="/blog/<?= rawurlencode($blog['slug']) ?>/feed.xml">RSS feed of this blog</a></p>
<form method="get" action="/search"><input type="hidden" name="blog" value="<?= \Inklet\Core\Security::e($blog['slug']) ?>"><label>Search in this blog</label><input type="search" name="q"><button>Search</button></form>
<?php if($tags): ?><p>Tags: <?php foreach($tags as $tag): ?><a href="/tag/<?= \Inklet\Core\Security::e($tag['slug']) ?>">#<?= \Inklet\Core\Security::e($tag['name']) ?></a> <?php endforeach; ?></p><?php endif; ?>
    <?php if (!empty($_SESSION['user_id'])): ?><p><a class="button" href="/editor">Write a new post</a></p><?php endif; ?>
<?php foreach($posts as $p): ?><article><small><?= date('d.m.Y',(int)$p['published_at']) ?> · <?= \Inklet\Core\Security::e(\Inklet\Core\Markdown::readingTime(\Inklet\Core\Markdown::postBody($p))) ?><?php if (!empty($_SESSION['user_id'])): ?> · <a href="/editor/<?= (int)$p['id'] ?>">Edit</a><?php endif; ?></small><h2><a href="/blog/<?= \Inklet\Core\Security::e($blog['slug']) ?>/<?= \Inklet\Core\Security::e($p['slug']) ?>"><?= \Inklet\Core\Security::e($p['title']) ?></a></h2><?php $summaryPost = $p; require __DIR__ . '/post_summary.php'; ?></article><?php endforeach; ?>
<?php if ($pages > 1): ?>
    <nav aria-label="Beitragsseiten">
        <?php if ($page > 1): ?><a href="<?= \Inklet\Core\Security::e(blog_path((string)$blog['slug'])) ?>?page=<?= $page - 1 ?>">← Previous page</a><?php endif; ?>
        <span>Seite <?= $page ?> von <?= $pages ?></span>
        <?php if ($page < $pages): ?><a href="<?= \Inklet\Core\Security::e(blog_path((string)$blog['slug'])) ?>?page=<?= $page + 1 ?>">Next page →</a><?php endif; ?>
    </nav>
<?php endif; ?>