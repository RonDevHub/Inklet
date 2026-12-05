<?php
declare(strict_types=1);
?>
<h1>Gedanken. In Ruhe.</h1><p class="muted">Ein Ort für Texte, Ideen und Geschichten.</p>
<form method="get" action="/search"><label for="q">Beiträge durchsuchen</label><input id="q" name="q" type="search"><button>Suchen</button></form>
<p class="muted"><a href="/feed.xml">RSS</a> · <a href="/atom.xml">Atom</a></p>
<?php foreach($posts as $p): ?><article><small><?= date('d.m.Y', (int)$p['published_at']) ?> · <a href="/blog/<?= \Inklet\Core\Security::e($p['blog_slug']) ?>"><?= \Inklet\Core\Security::e($p['blog_title']) ?></a></small><h2><a href="/blog/<?= \Inklet\Core\Security::e($p['blog_slug']) ?>/<?= \Inklet\Core\Security::e($p['slug']) ?>"><?= \Inklet\Core\Security::e($p['title']) ?></a></h2><?php if($p['excerpt']): ?><p><?= \Inklet\Core\Security::e($p['excerpt']) ?></p><?php endif; ?></article><?php endforeach; ?>
<?php if($page>1): ?><a href="/?page=<?= $page-1 ?>">← Neuere Beiträge</a><?php endif; ?> <a href="/?page=<?= $page+1 ?>">Ältere Beiträge →</a>