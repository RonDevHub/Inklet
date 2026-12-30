<?php
declare(strict_types=1);
$showPostReactions = !empty($reactionsEnabled) && empty($isDraftPreview);
?>
<article id="post-article"<?= $showPostReactions ? ' class="post-article--with-reactions"' : '' ?>>
    <?php if (!empty($isDraftPreview)): ?>
        <p class="muted">Unpublished draft preview · Anyone with this link can read this draft.</p>
        <small>Last updated <?= date('d.m.Y', (int)$post['updated_at']) ?> · <?= \Inklet\Core\Security::e(\Inklet\Core\Markdown::readingTime(\Inklet\Core\Markdown::postBody($post))) ?> · <a href="<?= \Inklet\Core\Security::e(blog_path((string)$post['blog_slug'])) ?>"><?= \Inklet\Core\Security::e($post['blog_title']) ?></a></small>
    <?php else: ?>
        <small><?= date('d.m.Y',(int)$post['published_at']) ?> · <?= \Inklet\Core\Security::e(\Inklet\Core\Markdown::readingTime(\Inklet\Core\Markdown::postBody($post))) ?><?php if (!empty($showViewCount)): ?> · <?= (int)$viewCount ?> <?= (int)$viewCount === 1 ? 'view' : 'views' ?><?php endif; ?> · <a href="<?= \Inklet\Core\Security::e(blog_path((string)$post['blog_slug'])) ?>"><?= \Inklet\Core\Security::e($post['blog_title']) ?></a><?php if (!empty($_SESSION['user_id'])): ?> · <a class="inline-icon-link" href="/editor/<?= (int)$post['id'] ?>" aria-label="Edit post" title="Edit post"><svg class="inline-icon" style="--inline-icon-size: 18px" aria-hidden="true" viewBox="0 0 512 512"><path fill="currentColor" d="M404 32c-10.7 0-20.9 4.2-28.5 11.8l-58.5 58.5 92.7 92.7 58.5-58.5c7.6-7.6 11.8-17.8 11.8-28.5s-4.2-20.9-11.8-28.5L432.5 43.8C424.9 36.2 414.7 32 404 32zM93 326.3L185.7 419 387 217.7 294.3 125 93 326.3zM72 350.6c-2 3.7-3.6 7.7-4.8 11.8L35.5 476.5 149.6 444.8c4.1-1.1 8.1-2.7 11.8-4.8L72 350.6zM352.9 21.2C366.4 7.6 384.8 0 404 0s37.6 7.6 51.1 21.2l35.7 35.7C504.4 70.4 512 88.8 512 108s-7.6 37.6-21.2 51.1l-294 294c-10.7 10.7-24.1 18.5-38.7 22.6L30.4 511.1c-8.3 2.3-17.3 0-23.4-6.2s-8.5-15.1-6.2-23.4L36.4 353.8c4.1-14.6 11.8-27.9 22.6-38.7l294-294z"/></svg></a><?php endif; ?></small>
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
                    <p><img src="/media/<?= \Inklet\Core\Security::e($attachment['filename']) ?>" alt="" width="<?= max(1, (int)($attachment['width'] ?? 1)) ?>" height="<?= max(1, (int)($attachment['height'] ?? 1)) ?>" decoding="async"></p>
                <?php else: ?>
                    <audio controls src="/media/<?= \Inklet\Core\Security::e($attachment['filename']) ?>"></audio>
                <?php endif; ?>
            <?php endforeach; ?>
        </section>
    <?php endif; ?>
</article>
<?php if ($showPostReactions || (!empty($reportEnabled) && empty($isDraftPreview))): ?>
    <div class="post-actions" data-post-actions>
        <div class="post-actions__bar">
<?php if ($showPostReactions): ?>
    <?php $reactionPickerId = 'post-reaction-picker-' . (int)$post['id']; ?>
    <section class="post-reactions" aria-label="Post reactions" data-reactions
             data-endpoint="/posts/<?= (int)$post['id'] ?>/reactions">
        <div class="post-reactions__row">
            <button class="post-reactions__trigger" type="button" data-reaction-trigger
                    aria-label="React to this post" aria-controls="<?= \Inklet\Core\Security::e($reactionPickerId) ?>"
                    aria-expanded="false">
                <svg class="inline-icon" style="--inline-icon-size: 19px" viewBox="0 0 512 512"><path fill="currentColor" d="M378.9 64c-32.4 0-62.9 15.6-81.9 41.9l-28 38.7c-3 4.2-7.8 6.6-13 6.6s-10-2.5-13-6.6l-28-38.7 0 0c-19-26.3-49.5-41.9-81.9-41.9-55.9 0-101.1 45.3-101.1 101.1 0 55 34.4 107.1 71.8 152.5 42.1 51.2 93.4 96 128.5 122.9 6.2 4.8 14.4 7.5 23.7 7.5s17.4-2.7 23.7-7.5c35.1-26.8 86.4-71.7 128.5-122.9 37.3-45.4 71.8-97.5 71.8-152.5 0-55.9-45.3-101.1-101.1-101.1zM271 87.1c25-34.6 65.2-55.1 107.9-55.1 73.5 0 133.1 59.6 133.1 133.1 0 67.4-41.6 127.3-79.1 172.8-44.1 53.6-97.3 100.1-133.8 127.9-12.4 9.4-27.6 14.1-43.1 14.1s-30.8-4.6-43.1-14.1C176.4 438 123.2 391.5 79.1 338 41.6 292.4 0 232.5 0 165.1 0 91.6 59.6 32 133.1 32 175.8 32 216 52.5 241 87.1l15 20.7 15-20.7z"/></svg>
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
<?php if (!empty($reportEnabled) && empty($isDraftPreview)): ?>
    <?php $reportFormOpen = in_array($_GET['report_error'] ?? '', ['invalid', 'rate_limit', 'duplicate', 'captcha'], true); ?>
            <button class="post-report__trigger" type="button" data-report-trigger
                    aria-label="Report this post" title="Report this post"
                    aria-controls="report-post" aria-expanded="<?= $reportFormOpen ? 'true' : 'false' ?>">
                <span class="post-report__icon" aria-hidden="true"></span>
            </button>
<?php endif; ?>
        </div>
<?php if (!empty($reportEnabled) && empty($isDraftPreview)): ?>
        <section class="post-report" id="report-post" data-report-panel<?= $reportFormOpen ? '' : ' hidden' ?>>
            <p>Use this form to privately notify the administrators about a possible rights or safety issue.</p>
            <form method="post" action="/posts/<?= (int)$post['id'] ?>/report">
                <input type="hidden" name="_csrf" value="<?= \Inklet\Core\Security::e(\Inklet\Core\Security::csrf()) ?>">
                <label for="post-report-reason">Reason</label>
                <select id="post-report-reason" name="reason" required>
                    <option value="">Choose a reason</option>
                    <option value="copyright">Copyright or other rights</option>
                    <option value="privacy">Privacy or personal information</option>
                    <option value="harassment">Harassment or harmful content</option>
                    <option value="spam">Spam or misleading content</option>
                    <option value="other">Other concern</option>
                </select>
                <label for="post-report-details">What should the administrators review?</label>
                <textarea id="post-report-details" name="details" minlength="10" maxlength="2000" required></textarea>
                <?php if (($reportCaptcha['provider'] ?? '') === 'turnstile'): ?>
                    <div class="cf-turnstile" data-sitekey="<?= \Inklet\Core\Security::e($reportCaptcha['site_key']) ?>"></div>
                    <script src="https://challenges.cloudflare.com/turnstile/v0/api.js" async defer></script>
                <?php elseif (($reportCaptcha['provider'] ?? '') === 'hcaptcha'): ?>
                    <div class="h-captcha" data-sitekey="<?= \Inklet\Core\Security::e($reportCaptcha['site_key']) ?>"></div>
                    <script src="https://js.hcaptcha.com/1/api.js" async defer></script>
                <?php elseif (($reportCaptcha['provider'] ?? '') === 'cap'): ?>
                    <cap-widget data-cap-api-endpoint="<?= \Inklet\Core\Security::e($reportCaptcha['cap_endpoint']) ?>"></cap-widget>
                    <script src="/assets/js/cap-widget-init.js" data-csp-nonce="<?= \Inklet\Core\Security::e((string)($_SERVER['INKLET_CAPTCHA_SCRIPT_NONCE'] ?? '')) ?>" data-cap-assets-base="<?= \Inklet\Core\Security::e($reportCaptcha['cap_assets_base']) ?>" defer></script>
                    <script src="<?= \Inklet\Core\Security::e($reportCaptcha['cap_widget_script_url']) ?>" defer></script>
                <?php elseif (($reportCaptcha['provider'] ?? '') === 'self_hosted' && !empty($reportCaptcha['challenge'])): ?>
                    <label for="report-captcha-answer">Security question: <?= \Inklet\Core\Security::e($reportCaptcha['challenge']['question']) ?></label>
                    <input type="hidden" name="captcha_nonce" value="<?= \Inklet\Core\Security::e($reportCaptcha['challenge']['nonce']) ?>">
                    <input id="report-captcha-answer" type="number" name="captcha_answer" min="4" max="18" required inputmode="numeric">
                <?php endif; ?>
                <small>Reports are private. Your name is not shown to the blog owner automatically.</small>
                <button type="submit">Send private report</button>
            </form>
        </section>
<?php endif; ?>
    </div>
<?php endif; ?>
<?php if (!empty($blogSignatureHtml)): ?>
    <div class="blog-signature<?= $showPostReactions ? ' blog-signature--after-reactions' : '' ?>"><?= $blogSignatureHtml ?></div>
<?php endif; ?>
<?php if (!empty($reportEnabled) && empty($isDraftPreview)): ?>
    <?php if (($_GET['reported'] ?? '') === '1'): ?><p data-toast="success">Thank you. Your report was sent privately to the administrators.</p><?php endif; ?>
    <?php if (($_GET['report_error'] ?? '') === 'invalid'): ?><p class="error" data-toast="error">Choose a reason and provide at least 10 characters of detail.</p><?php endif; ?>
    <?php if (($_GET['report_error'] ?? '') === 'rate_limit'): ?><p class="error" data-toast="error">Too many reports were sent from this connection. Please try again later.</p><?php endif; ?>
    <?php if (($_GET['report_error'] ?? '') === 'duplicate'): ?><p class="error" data-toast="error">You have already reported this post recently. Please wait before reporting it again.</p><?php endif; ?>
    <?php if (($_GET['report_error'] ?? '') === 'captcha'): ?><p class="error" data-toast="error">The bot check failed. Please try again.</p><?php endif; ?>
<?php endif; ?>