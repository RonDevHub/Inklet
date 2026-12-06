<?php
declare(strict_types=1);
?>
<article>
    <?php if (!empty($images['cover'])): ?><img src="/media/<?= \Inklet\Core\Security::e($images['cover']['filename']) ?>" alt="" style="width:100%;max-height:24rem;object-fit:cover"><?php endif; ?>
    <?php if (!empty($images['logo'])): ?><p><img src="/media/<?= \Inklet\Core\Security::e($images['logo']['filename']) ?>" alt="<?= \Inklet\Core\Security::e($blog['title']) ?>" style="max-width:12rem;max-height:8rem;object-fit:contain"></p><?php endif; ?>
    <small><?= date('d.m.Y',(int)$post['published_at']) ?> · <a href="/blog/<?= \Inklet\Core\Security::e($post['blog_slug']) ?>"><?= \Inklet\Core\Security::e($post['blog_title']) ?></a></small>
    <h1><?= \Inklet\Core\Security::e($post['title']) ?></h1>
    <?php if (!empty($tags)): ?>
        <p class="post-tags" aria-label="Tags">
            <?php foreach ($tags as $tag): ?><a href="/tag/<?= rawurlencode($tag['slug']) ?>">#<?= \Inklet\Core\Security::e($tag['name']) ?></a> <?php endforeach; ?>
        </p>
    <?php endif; ?>
    <div class="post-body"><?= $html ?></div>
    <?php if (!empty($attachments)): ?>
        <section class="post-attachments" aria-label="Medienanhänge">
            <?php foreach ($attachments as $attachment): ?>
                <?php if (str_starts_with($attachment['mime_type'], 'image/')): ?>
                    <p><img src="/media/<?= \Inklet\Core\Security::e($attachment['filename']) ?>" alt=""></p>
                <?php else: ?>
                    <audio controls src="/media/<?= \Inklet\Core\Security::e($attachment['filename']) ?>"></audio>
                <?php endif; ?>
            <?php endforeach; ?>
        </section>
    <?php endif; ?>
    <?php if (!empty($blogSignature)): ?><footer class="blog-signature"><?= nl2br(\Inklet\Core\Security::e($blogSignature)) ?></footer><?php endif; ?>
</article>