<?php
declare(strict_types=1);
?>
<h1>Tag: <?= \Inklet\Core\Security::e($tag) ?></h1>
<?php if(!$posts): ?><p>Zu diesem Tag gibt es keine veröffentlichten Beiträge.</p><?php endif; ?>
<?php foreach($posts as $post): ?><article><small><a href="/blog/<?= \Inklet\Core\Security::e($post['blog_slug']) ?>"><?= \Inklet\Core\Security::e($post['blog_title']) ?></a></small><h2><a href="/blog/<?= \Inklet\Core\Security::e($post['blog_slug']) ?>/<?= \Inklet\Core\Security::e($post['slug']) ?>"><?= \Inklet\Core\Security::e($post['title']) ?></a></h2><?php if($post['excerpt']): ?><p><?= \Inklet\Core\Security::e($post['excerpt']) ?></p><?php endif; ?></article><?php endforeach; ?>
