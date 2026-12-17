<?php
declare(strict_types=1);
$showPostReactions = !empty($reactionsEnabled) && empty($isDraftPreview);
?>
<div id="reading-progress" class="reading-progress" role="progressbar" aria-label="Reading progress" aria-valuemin="0" aria-valuemax="100" aria-valuenow="0" style="--reading-accent:<?= \Inklet\Core\Security::e($palette['accent']) ?>"><span></span></div>
<article id="post-article"<?= $showPostReactions ? ' class="post-article--with-reactions"' : '' ?>>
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
</article>
<?php if ($showPostReactions): ?>
    <?php $reactionPickerId = 'post-reaction-picker-' . (int)$post['id']; ?>
    <section class="post-reactions" aria-label="Post reactions" data-reactions
             data-endpoint="/posts/<?= (int)$post['id'] ?>/reactions">
        <div class="post-reactions__row">
            <button class="post-reactions__trigger" type="button" data-reaction-trigger
                    aria-label="React to this post" aria-controls="<?= \Inklet\Core\Security::e($reactionPickerId) ?>"
                    aria-expanded="false">
                <span class="post-reactions__thumb-icon" aria-hidden="true"></span>
            </button>
            <div class="post-reactions__totals" role="group" aria-label="Reaction totals" aria-live="polite">
                <?php foreach (($reactionOptions ?? []) as $key => $option): ?>
                    <?php $reactionCount = (int)($reactionCounts[$key] ?? 0); ?>
                    <span class="post-reactions__total<?= ($currentReaction ?? null) === $key ? ' is-mine' : '' ?>"
                          data-reaction-total="<?= \Inklet\Core\Security::e($key) ?>"
                          role="img"
                          aria-label="<?= \Inklet\Core\Security::e($option['label']) ?>, <?= $reactionCount ?> <?= $reactionCount === 1 ? 'reaction' : 'reactions' ?>"
                          title="<?= \Inklet\Core\Security::e($option['label']) ?>"<?= $reactionCount === 0 ? ' hidden' : '' ?>>
                        <span aria-hidden="true"><?= \Inklet\Core\Security::e($option['emoji']) ?></span>
                        <span data-count="<?= \Inklet\Core\Security::e($key) ?>"><?= $reactionCount ?></span>
                    </span>
                <?php endforeach; ?>
            </div>
            <div class="post-reactions__picker" id="<?= \Inklet\Core\Security::e($reactionPickerId) ?>"
                 data-reaction-picker role="group" aria-label="Choose a reaction" hidden>
                <?php foreach (($reactionOptions ?? []) as $key => $option): ?>
                    <button class="post-reactions__option<?= ($currentReaction ?? null) === $key ? ' is-selected' : '' ?>"
                            type="button" data-reaction="<?= \Inklet\Core\Security::e($key) ?>"
                            aria-pressed="<?= ($currentReaction ?? null) === $key ? 'true' : 'false' ?>"
                            data-label="<?= \Inklet\Core\Security::e($option['label']) ?>"
                            aria-label="<?= \Inklet\Core\Security::e($option['label']) ?>" title="<?= \Inklet\Core\Security::e($option['label']) ?>">
                        <span aria-hidden="true"><?= \Inklet\Core\Security::e($option['emoji']) ?></span>
                    </button>
                <?php endforeach; ?>
            </div>
        </div>
        <p class="post-reactions__status sr-only" data-reaction-status role="status" aria-live="polite"></p>
        <p class="sr-only" data-reaction-live-status role="status" aria-live="polite"></p>
        <input type="hidden" data-reaction-csrf value="<?= \Inklet\Core\Security::e(\Inklet\Core\Security::csrf()) ?>">
    </section>
<?php endif; ?>
<?php if (!empty($blogSignatureHtml)): ?>
    <div class="blog-signature<?= $showPostReactions ? ' blog-signature--after-reactions' : '' ?>"><?= $blogSignatureHtml ?></div>
<?php endif; ?>