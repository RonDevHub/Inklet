<?php
declare(strict_types=1);
[$summaryHtml, $hasMore] = \Inklet\Core\Markdown::overview($summaryPost);
$summaryUrl = '/blog/' . rawurlencode((string)$summaryPost['blog_slug']) . '/' . rawurlencode((string)$summaryPost['slug']);
?>
<div class="post-body"><?= $summaryHtml ?></div>
<?php if ($hasMore): ?><p><a href="<?= \Inklet\Core\Security::e($summaryUrl) ?>">Weiterlesen</a></p><?php endif; ?>
