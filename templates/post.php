<?php
declare(strict_types=1);
?>
<div id="reading-progress" class="reading-progress" role="progressbar" aria-label="Reading progress" aria-valuemin="0" aria-valuemax="100" aria-valuenow="0" style="--reading-accent:<?= \Inklet\Core\Security::e($palette['accent']) ?>"><span></span></div>
<article id="post-article">
    <?php if (!empty($isDraftPreview)): ?>
        <p class="muted">Unpublished draft preview · Anyone with this link can read this draft.</p>
        <small>Last updated <?= date('d.m.Y', (int)$post['updated_at']) ?> · <?= \Inklet\Core\Security::e(\Inklet\Core\Markdown::readingTime(\Inklet\Core\Markdown::postBody($post))) ?> · <a href="<?= \Inklet\Core\Security::e(blog_path((string)$post['blog_slug'])) ?>"><?= \Inklet\Core\Security::e($post['blog_title']) ?></a></small>
    <?php else: ?>
        <small><?= date('d.m.Y',(int)$post['published_at']) ?> · <?= \Inklet\Core\Security::e(\Inklet\Core\Markdown::readingTime(\Inklet\Core\Markdown::postBody($post))) ?><?php if (!empty($showViewCount)): ?> · <?= (int)$viewCount ?> <?= (int)$viewCount === 1 ? 'view' : 'views' ?><?php endif; ?> · <a href="<?= \Inklet\Core\Security::e(blog_path((string)$post['blog_slug'])) ?>"><?= \Inklet\Core\Security::e($post['blog_title']) ?></a></small>
    <?php endif; ?>
    <?php $postTitleLevel = \Inklet\Core\Markdown::titleHeadingLevel($post); ?>
    <h<?= $postTitleLevel ?>><?= \Inklet\Core\Security::e($post['title']) ?></h<?= $postTitleLevel ?>>
    <?php if (!empty($tags)): ?>
        <p class="post-tags" aria-label="Tags">
            <?php foreach ($tags as $tag): ?><a href="/tag/<?= rawurlencode($tag['slug']) ?>">#<?= \Inklet\Core\Security::e($tag['name']) ?></a> <?php endforeach; ?>
        </p>
    <?php endif; ?>
    <div class="post-body"><?= $html ?></div>
    <?php
    $unplacedAttachments = array_values(array_filter(
        $attachments ?? [],
        static fn(array $attachment): bool => !str_contains($html, 'src="/media/' . $attachment['filename'] . '"')
    ));
    ?>
    <?php if ($unplacedAttachments !== []): ?>
        <section class="post-attachments" aria-label="Media attachments">
            <?php foreach ($unplacedAttachments as $attachment): ?>
                <?php if (str_starts_with($attachment['mime_type'], 'image/')): ?>
                    <p><img src="/media/<?= \Inklet\Core\Security::e($attachment['filename']) ?>" alt=""></p>
                <?php else: ?>
                    <audio controls src="/media/<?= \Inklet\Core\Security::e($attachment['filename']) ?>"></audio>
                <?php endif; ?>
            <?php endforeach; ?>
        </section>
    <?php endif; ?>
    <?php if (!empty($blogSignatureHtml)): ?><footer class="blog-signature"><?= $blogSignatureHtml ?></footer><?php endif; ?>
</article>