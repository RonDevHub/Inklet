<?php
declare(strict_types=1);
?>
<h1><?= \Inklet\Core\Security::e($blog['title']) ?></h1><p><?= \Inklet\Core\Security::e($blog['description']??'') ?></p>
<form method="get" action="/search"><input type="hidden" name="blog" value="<?= \Inklet\Core\Security::e($blog['slug']) ?>"><label>In diesem Blog suchen</label><input type="search" name="q"><button>Suchen</button></form>
<?php if($tags): ?><p>Tags: <?php foreach($tags as $tag): ?><a href="/tag/<?= \Inklet\Core\Security::e($tag['slug']) ?>"><?= \Inklet\Core\Security::e($tag['name']) ?></a> <?php endforeach; ?></p><?php endif; ?>
<?php foreach($posts as $p): ?><article><small><?= date('d.m.Y',(int)$p['published_at']) ?></small><h2><a href="/blog/<?= \Inklet\Core\Security::e($blog['slug']) ?>/<?= \Inklet\Core\Security::e($p['slug']) ?>"><?= \Inklet\Core\Security::e($p['title']) ?></a></h2><?php if($p['excerpt']): ?><p><?= \Inklet\Core\Security::e($p['excerpt']) ?></p><?php endif; ?></article><?php endforeach; ?>