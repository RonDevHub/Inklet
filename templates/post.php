<?php
declare(strict_types=1);
?>
<article><small><?= date('d.m.Y',(int)$post['published_at']) ?> · <a href="/blog/<?= \Inklet\Core\Security::e($post['blog_slug']) ?>"><?= \Inklet\Core\Security::e($post['blog_title']) ?></a></small><h1><?= \Inklet\Core\Security::e($post['title']) ?></h1><div class="post-body"><?= $html ?></div></article>