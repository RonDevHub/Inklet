<?php
declare(strict_types=1);
?>
<h1>Suche</h1>
<?php if($blogSlug): ?><p class="muted">Suche im Blog <?= \Inklet\Core\Security::e($blogSlug) ?></p><?php endif; ?>
<form method="get" action="/search">
<?php if($blogSlug): ?><input type="hidden" name="blog" value="<?= \Inklet\Core\Security::e($blogSlug) ?>"><?php endif; ?>
<label for="q">Suchbegriff</label><input id="q" name="q" type="search" value="<?= \Inklet\Core\Security::e($term) ?>" maxlength="100"><button>Suchen</button>
</form>
<?php if($term === ''): ?><p>Bitte gib einen Suchbegriff ein.</p><?php elseif(!$posts): ?><p>Keine Beiträge gefunden.</p><?php endif; ?>
<?php foreach($posts as $post): ?><article><small><a href="/blog/<?= \Inklet\Core\Security::e($post['blog_slug']) ?>"><?= \Inklet\Core\Security::e($post['blog_title']) ?></a></small><h2><a href="/blog/<?= \Inklet\Core\Security::e($post['blog_slug']) ?>/<?= \Inklet\Core\Security::e($post['slug']) ?>"><?= \Inklet\Core\Security::e($post['title']) ?></a></h2><?php if($post['excerpt']): ?><p><?= \Inklet\Core\Security::e($post['excerpt']) ?></p><?php endif; ?></article><?php endforeach; ?>
