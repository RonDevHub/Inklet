<?php
declare(strict_types=1);
?>
<?php if (!empty($images['cover'])): ?><img src="/media/<?= \Inklet\Core\Security::e($images['cover']['filename']) ?>" alt="" style="width:100%;max-height:24rem;object-fit:cover"><?php endif; ?>
<?php if (!empty($images['logo'])): ?><p><img src="/media/<?= \Inklet\Core\Security::e($images['logo']['filename']) ?>" alt="<?= \Inklet\Core\Security::e($blog['title']) ?>" style="max-width:12rem;max-height:8rem;object-fit:contain"></p><?php endif; ?>
<h1><?= \Inklet\Core\Security::e($blog['title']) ?></h1><p><?= \Inklet\Core\Security::e($blog['description']??'') ?></p>
<p class="muted"><a href="/blog/<?= rawurlencode($blog['slug']) ?>/feed.xml">RSS-Feed dieses Blogs</a></p>
<form method="get" action="/search"><input type="hidden" name="blog" value="<?= \Inklet\Core\Security::e($blog['slug']) ?>"><label>In diesem Blog suchen</label><input type="search" name="q"><button>Suchen</button></form>
<?php if($tags): ?><p>Tags: <?php foreach($tags as $tag): ?><a href="/tag/<?= \Inklet\Core\Security::e($tag['slug']) ?>"><?= \Inklet\Core\Security::e($tag['name']) ?></a> <?php endforeach; ?></p><?php endif; ?>
<?php foreach($posts as $p): ?><article><small><?= date('d.m.Y',(int)$p['published_at']) ?></small><h2><a href="/blog/<?= \Inklet\Core\Security::e($blog['slug']) ?>/<?= \Inklet\Core\Security::e($p['slug']) ?>"><?= \Inklet\Core\Security::e($p['title']) ?></a></h2><?php if($p['excerpt']): ?><p><?= \Inklet\Core\Security::e($p['excerpt']) ?></p><?php endif; ?></article><?php endforeach; ?>