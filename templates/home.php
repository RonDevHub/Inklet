<?php
declare(strict_types=1);
$showVerifiedBadges = setting('community_verification_enabled', '0') === '1';
?>
<h1>Thoughts. In peace.</h1><p class="muted">A place for texts, ideas, and stories.</p>
<form method="get" action="/search"><label for="q">Browse posts</label><input id="q" name="q" type="search"><button>Search</button></form>
<p class="muted"><a href="/feed.xml">RSS</a> · <a href="/atom.xml">Atom</a></p>
<div class="blog-post-feed" data-live-feed>
<?php foreach($posts as $p): ?><article><small><?= date('d.m.Y', (int)$p['published_at']) ?> · <?= \Inklet\Core\Security::e(\Inklet\Core\Markdown::readingTime(\Inklet\Core\Markdown::postBody($p))) ?> · <a href="<?= \Inklet\Core\Security::e(blog_path((string)$p['blog_slug'])) ?>"><?= \Inklet\Core\Security::e($p['blog_title']) ?></a><?php if ($showVerifiedBadges && !empty($p['blog_verified_at'])): ?> <img class="verified-blog-badge image-reveal" data-image-reveal src="/assets/svg/verified-writing-badge.svg" alt="Verified blog" title="Verified blog"><?php endif; ?></small><h2><a href="/blog/<?= \Inklet\Core\Security::e($p['blog_slug']) ?>/<?= \Inklet\Core\Security::e($p['slug']) ?>"><?= \Inklet\Core\Security::e($p['title']) ?></a></h2><?php $summaryPost = $p; require __DIR__ . '/post_summary.php'; ?></article><?php endforeach; ?>
<?php if($page>1): ?><a href="/?page=<?= $page-1 ?>">← Recent posts</a><?php endif; ?> <a href="/?page=<?= $page+1 ?>">Older posts →</a>
</div>