<?php
declare(strict_types=1);
$socialCheckCount = filter_var(
    $_GET['count'] ?? '0',
    FILTER_VALIDATE_INT,
    ['options' => ['min_range' => 0]]
);
if (!is_int($socialCheckCount)) {
    $socialCheckCount = 0;
}
?>
<h1>Your dashboard</h1>
<?php if (($_GET['social_check'] ?? '') === 'queued'): ?><p data-toast="success"><?= $socialCheckCount > 0 ? 'Queued checks for ' . number_format($socialCheckCount) . ' social account ' . ($socialCheckCount === 1 ? 'delivery.' : 'deliveries.') : 'There are no sent social posts to check for this blog.' ?> Checks run in the background.</p><?php endif; ?>
<?php if (($_GET['mastodon_queued'] ?? '') === '1'): ?><p data-toast="success">The post has been placed in the Mastodon queue.</p><?php endif; ?>
<?php if (($_GET['mastodon_existing'] ?? '') === '1'): ?><p data-toast="info">For all connected accounts, the post is already in progress or published. Details are available for the respective account.</p><?php endif; ?>
<?php if (($_GET['error'] ?? '') === 'mastodon_not_ready'): ?><p class="error" data-toast="error">The post is not published, or no Mastodon accounts are connected.</p><?php endif; ?>
<?php if (($_GET['bluesky_queued'] ?? '') === '1'): ?><p data-toast="success">The post has been placed in the Bluesky queue.</p><?php endif; ?>
<?php if (($_GET['bluesky_existing'] ?? '') === '1'): ?><p data-toast="info">For all connected Bluesky accounts, the post is already in progress or published.</p><?php endif; ?>
<?php if (($_GET['error'] ?? '') === 'bluesky_not_ready'): ?><p class="error" data-toast="error">The post is not published, or no Bluesky accounts are connected.</p><?php endif; ?>
<?php if (($_GET['error'] ?? '') === 'no_posts_selected'): ?><p class="error" data-toast="error">Select at least one post to delete.</p><?php endif; ?>
<?php if (($_GET['error'] ?? '') === 'invalid_post_selection'): ?><p class="error" data-toast="error">The selected posts could not be verified. Please refresh the dashboard and try again.</p><?php endif; ?>
<p>Logged in as <?= \Inklet\Core\Security::e($user['email']) ?></p>
<?php if (count($blogs) > 1): ?>
    <section class="active-blog-panel" aria-label="Current blog">
        <div class="active-blog-panel__current">
            <p class="active-blog-panel__eyebrow">Currently working in</p>
            <h2><?= \Inklet\Core\Security::e($activeBlog['title']) ?></h2>
        </div>
        <form method="post" action="/settings/blogs/select" class="active-blog-switcher">
            <input type="hidden" name="_csrf" value="<?= \Inklet\Core\Security::csrf() ?>">
            <input type="hidden" name="return_to" value="dashboard">
            <label class="sr-only" for="active-blog-id">Switch blog</label>
            <div>
                <select id="active-blog-id" name="blog_id">
                    <?php foreach ($blogs as $listedBlog): ?>
                        <option value="<?= (int)$listedBlog['id'] ?>" <?= (int)$listedBlog['id'] === (int)$activeBlog['id'] ? 'selected' : '' ?>><?= \Inklet\Core\Security::e($listedBlog['title']) ?></option>
                    <?php endforeach; ?>
                </select>
                <button type="submit">Switch</button>
            </div>
        </form>
        <a class="button active-blog-panel__manage" href="/settings/blogs">Manage blogs <span><?= count($blogs) ?> / <?= (int)$blogLimit ?></span></a>
    </section>
<?php elseif ($blogs === []): ?>
    <section class="post-list__empty">
        <strong>No blog yet</strong>
        <p>Create a blog to start writing and publishing.</p>
        <a class="button" href="/settings/blogs">Create your first blog</a>
    </section>
<?php endif; ?>
<?php if (!empty($blogUrl)): ?><p>Your Blog: <a href="<?= \Inklet\Core\Security::e($blogUrl) ?>"><?= \Inklet\Core\Security::e($blogUrl) ?></a></p><?php endif; ?>
<div class="dashboard-toolbar">
    <?php if ($activeBlog !== false): ?><a class="button" href="/editor">Write a new post in <?= \Inklet\Core\Security::e($activeBlog['title']) ?></a><?php endif; ?>
    <?php if (!empty($activeBlog['id'])): ?><a class="button" href="/settings/blog?blog_id=<?= (int)$activeBlog['id'] ?>">Blog Settings</a><?php endif; ?>
    <a class="button" href="/settings">Account Settings</a>
    <a class="button" href="/messages">Messages<?= !empty($unreadCommunityMessages) ? ' (' . (int)$unreadCommunityMessages . ')' : '' ?></a>
    <?php if ($user['is_admin']): ?><a class="button" href="/admin">Administration</a><a class="button" href="/admin/community">Community</a><?php endif; ?>
    <form method="post" action="/logout" class="post-card__inline-form">
        <input type="hidden" name="_csrf" value="<?= \Inklet\Core\Security::csrf() ?>">
        <button class="button" type="submit">Log out</button>
    </form>
</div>
<?php foreach (($announcements ?? []) as $announcement): ?>
    <aside class="community-announcement-banner<?= $announcement['display_mode'] === 'once' ? ' community-announcement-banner--once' : '' ?>">
        <p class="community-eyebrow"><?= $announcement['display_mode'] === 'once' ? 'Announcement' : 'Important announcement' ?></p>
        <h2><?= \Inklet\Core\Security::e($announcement['title']) ?></h2>
        <div><?= $announcement['body_html'] ?></div>
    </aside>
<?php endforeach; ?>
<section class="writing-stats" aria-labelledby="writing-stats-heading">
    <h2 id="writing-stats-heading">Writing statistics</h2>
    <div class="writing-stats__cards">
        <div class="writing-stats__card">
            <span>Words today</span>
            <strong data-stat="words-today" data-value="<?= (int)$writingStats['words_today'] ?>"><?= number_format((int)$writingStats['words_today']) ?></strong>
        </div>
        <div class="writing-stats__card">
            <span>Words total</span>
            <strong data-stat="words-total" data-value="<?= (int)$writingStats['words_total'] ?>"><?= number_format((int)$writingStats['words_total']) ?></strong>
        </div>
        <div class="writing-stats__card">
            <span>Published articles</span>
            <strong data-stat="published-articles" data-value="<?= (int)$writingStats['published_articles'] ?>"><?= number_format((int)$writingStats['published_articles']) ?></strong>
        </div>
        <div class="writing-stats__card">
            <span>Reading minutes</span>
            <strong data-stat="reading-minutes" data-value="<?= (int)$writingStats['reading_minutes'] ?>"><?= number_format((int)$writingStats['reading_minutes']) ?></strong>
        </div>
    </div>
    <h3>Published words by writing date</h3>
    <p class="writing-stats__description">Editing an article does not move its original publication activity to a different day.</p>
    <div class="writing-heatmap-scroll">
        <div class="writing-heatmap" style="--week-count: <?= count($heatmapWeeks) ?>">
            <div class="writing-heatmap__months" aria-hidden="true">
                <?php foreach ($heatmapMonths as $monthIndex => $month): ?>
                    <?php if ($monthIndex === 0) continue; ?>
                    <span style="grid-column: <?= (int)$month['column'] ?> / span <?= min(4, count($heatmapWeeks) - (int)$month['column'] + 1) ?>"><?= \Inklet\Core\Security::e($month['label']) ?></span>
                <?php endforeach; ?>
            </div>
            <div class="writing-heatmap__grid">
                <?php foreach ($heatmapWeeks as $week): ?>
                    <div class="writing-heatmap__week">
                        <?php foreach ($week as $day): ?>
                            <?php if ($day === null): ?>
                                <span class="writing-heatmap__day writing-heatmap__day--empty" aria-hidden="true"></span>
                            <?php else: ?>
                                <span class="writing-heatmap__day" data-date="<?= \Inklet\Core\Security::e($day['date']) ?>"
                                      data-words="<?= (int)$day['words'] ?>" data-level="<?= (int)$day['level'] ?>"
                                      title="<?= \Inklet\Core\Security::e($day['label'] . ': ' . number_format((int)$day['words']) . ' words') ?>"
                                      aria-label="<?= \Inklet\Core\Security::e($day['label'] . ': ' . number_format((int)$day['words']) . ' words') ?>"></span>
                            <?php endif; ?>
                        <?php endforeach; ?>
                    </div>
                <?php endforeach; ?>
            </div>
        </div>
    </div>
    <p class="writing-stats__legend"><span>Fewer words</span><i data-level="0"></i><i data-level="1"></i><i data-level="2"></i><i data-level="3"></i><i data-level="4"></i><span>More words</span></p>
</section>
<p><a href="/dashboard/transfer">Importing and exporting posts</a></p>
<section class="dashboard-posts" aria-labelledby="dashboard-posts-heading" data-live-feed>
    <div class="dashboard-posts__heading">
        <div>
            <h2 id="dashboard-posts-heading">Your posts</h2>
            <p class="muted">Manage drafts, published articles, and scheduled posts.</p>
        </div>
        <?php if ($mastodonAccounts !== [] || $blueskyAccounts !== []): ?>
            <form method="post" action="/dashboard/social/check" class="dashboard-social-check-form">
                <input type="hidden" name="_csrf" value="<?= \Inklet\Core\Security::csrf() ?>">
                <button type="submit" class="dashboard-social-check">
                    <svg aria-hidden="true" focusable="false" viewBox="0 0 512 512"><path fill="currentColor" d="M479.5 241.1C476 188.8 454.3 137.6 414.4 97.6 370.7 53.9 313.4 32 256 32 194 32 134.8 57.5 92.2 102.6L53.1 144 160 144c8.8 0 16 7.2 16 16s-7.2 16-16 16L16 176c-8.8 0-16-7.2-16-16L0 16C0 7.2 7.2 0 16 0S32 7.2 32 16l0 103.8 37-39.1c48.6-51.5 116.3-80.6 187-80.6 65.5 0 131 25 181 75 45.6 45.6 70.5 104.3 74.4 164 .6 8.8-6.1 16.4-14.9 17s-16.4-6.1-17-14.9zm-447 29.9c3.5 52.3 25.2 103.5 65.1 143.4 43.7 43.7 101 65.6 158.4 65.6 62 0 121.2-25.5 163.8-70.6L458.9 368 352 368c-8.8 0-16-7.2-16-16s7.2-16 16-16l144 0c8.8 0 16 7.2 16 16l0 144c0 8.8-7.2 16-16 16s-16-7.2-16-16l0-103.8-37 39.1c-48.6 51.5-116.3 80.6-187 80.6-65.5 0-131-25-181-75-45.6-45.6-70.4-104.3-74.4-164-.6-8.8 6.1-16.4 14.9-17s16.4 6.1 17 14.9z"/></svg>
                    <span><strong>Check all social posts</strong><small>Review every connected account</small></span>
                </button>
                <small class="dashboard-social-check__schedule">Automatic checks every 12 hours</small>
            </form>
        <?php endif; ?>
    </div>
<div class="dashboard-post-controls">
    <nav class="dashboard-filters" aria-label="Filter posts">
        <?php foreach (['all' => 'All', 'draft' => 'Draft', 'views' => 'Views', 'published' => 'Published'] as $filterKey => $filterLabel): ?>
            <?php $filterParams = $filterKey === 'all' ? [] : ['filter' => $filterKey]; ?>
            <?php if ($searchTerm !== ''): $filterParams['q'] = $searchTerm; endif; ?>
            <?php $filterUrl = '/dashboard' . ($filterParams === [] ? '' : '?' . http_build_query($filterParams)); ?>
            <a href="<?= \Inklet\Core\Security::e($filterUrl) ?>" <?= $filter === $filterKey ? 'aria-current="page"' : '' ?>><?= \Inklet\Core\Security::e($filterLabel) ?></a>
        <?php endforeach; ?>
    </nav>
    <form method="get" action="/dashboard" class="dashboard-search">
        <?php if ($filter !== 'all'): ?><input type="hidden" name="filter" value="<?= \Inklet\Core\Security::e($filter) ?>"><?php endif; ?>
        <label class="sr-only" for="dashboard-search">Search your posts</label>
        <input id="dashboard-search" type="search" name="q" value="<?= \Inklet\Core\Security::e($searchTerm) ?>" maxlength="100" placeholder="Search your posts">
        <button type="submit"><svg class="inline-icon" style="--inline-icon-size: 18px" aria-hidden="true" viewBox="0 0 512 512"><path fill="currentColor" d="M384 208a176 176 0 1 0 -352 0 176 176 0 1 0 352 0zM343.3 366C307 397.2 259.7 416 208 416 93.1 416 0 322.9 0 208S93.1 0 208 0 416 93.1 416 208c0 51.7-18.8 99-50 135.3L507.3 484.7c6.2 6.2 6.2 16.4 0 22.6s-16.4 6.2-22.6 0L343.3 366z"/></svg></button>
        <?php if ($searchTerm !== ''): ?><a href="<?= \Inklet\Core\Security::e('/dashboard' . ($filter === 'all' ? '' : '?filter=' . rawurlencode($filter))) ?>">Clear</a><?php endif; ?>
    </form>
    <form id="bulk-delete-form" method="post" action="/delete-selected" class="dashboard-bulk-delete" hidden
          data-confirm-message="Delete {count} selected posts? This cannot be undone."
          data-no-selection="Select at least one post to delete.">
        <input type="hidden" name="_csrf" value="<?= \Inklet\Core\Security::csrf() ?>">
        <input type="hidden" name="return_filter" value="<?= \Inklet\Core\Security::e($filter) ?>">
        <input type="hidden" name="return_page" value="<?= (int)$page ?>">
        <button class="dashboard-delete-button" type="submit" aria-label="Delete selected posts" title="Delete selected posts">
            <svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 640 640" aria-hidden="true" focusable="false"><path fill="currentColor" d="M262.2 48C248.9 48 236.9 56.3 232.2 68.8L216 112L120 112C106.7 112 96 122.7 96 136C96 149.3 106.7 160 120 160L520 160C533.3 160 544 149.3 544 136C544 122.7 533.3 112 520 112L424 112L407.8 68.8C403.1 56.3 391.2 48 377.8 48L262.2 48zM128 208L128 512C128 547.3 156.7 576 192 576L448 576C483.3 576 512 547.3 512 512L512 208L464 208L464 512C464 520.8 456.8 528 448 528L192 528C183.2 528 176 520.8 176 512L176 208L128 208zM288 280C288 266.7 277.3 256 264 256C250.7 256 240 266.7 240 280L240 456C240 469.3 250.7 480 264 480C277.3 480 288 469.3 288 456L288 280zM400 280C400 266.7 389.3 256 376 256C362.7 256 352 266.7 352 280L352 456C352 469.3 362.7 480 376 480C389.3 480 400 469.3 400 456L400 280z"/></svg>
        </button>
    </form>
</div>
<div class="post-list">
    <?php if ($posts === []): ?>
        <div class="post-list__empty">
            <strong><?= $searchTerm !== '' ? 'No posts found' : 'No posts to show' ?></strong>
            <p><?= $searchTerm !== '' ? 'Try another search or clear the current filters.' : 'Write your first post to get started.' ?></p>
            <?php if ($searchTerm === '' && $filter === 'all'): ?><a class="button" href="/editor">Write a new post</a><?php endif; ?>
        </div>
    <?php endif; ?>
    <?php foreach ($posts as $post): ?>
        <?php
        $mastodonRows = [];
        $blueskyRows = [];
        $postStatus = $post['status'] === 'published' ? 'published' : 'draft';
        if ($post['status'] === 'published') {
            foreach ($mastodonAccounts as $mastodonAccount) {
                $mastodonJob = $mastodonOutbox[(int)$post['id']][(int)$mastodonAccount['id']] ?? null;
                $mastodonStatus = $mastodonJob['status'] ?? 'not sent';
                $mastodonError = (string)($mastodonJob['last_error'] ?? '');
                $mastodonRows[] = [
                    'account' => $mastodonAccount,
                    'status' => $mastodonStatus,
                    'last_error' => $mastodonError,
                    'last_error_is_missing' => str_starts_with($mastodonError, 'This post is no longer available on Mastodon.'),
                    'post_url' => $mastodonJob['post_url'] ?? null,
                    'can_queue' => $mastodonJob === null || in_array($mastodonStatus, ['failed', 'cancelled'], true),
                    'queue_label' => $mastodonStatus === 'failed'
                        && str_starts_with($mastodonError, 'This post is no longer available on Mastodon.')
                            ? 'Send again as Mastodon @' . $mastodonAccount['account_handle']
                            : 'Send as Mastodon @' . $mastodonAccount['account_handle'],
                ];
            }
            foreach ($blueskyAccounts as $blueskyAccount) {
                $blueskyJob = $blueskyOutbox[(int)$post['id']][(int)$blueskyAccount['id']] ?? null;
                $blueskyStatus = $blueskyJob['status'] ?? 'not sent';
                $blueskyError = (string)($blueskyJob['last_error'] ?? '');
                $blueskyRows[] = [
                    'account' => $blueskyAccount,
                    'status' => $blueskyStatus,
                    'last_error' => $blueskyError,
                    'last_error_is_missing' => str_starts_with($blueskyError, 'This post is no longer available on Bluesky.'),
                    'post_url' => $blueskyJob['post_url'] ?? null,
                    'can_queue' => $blueskyJob === null || in_array($blueskyStatus, ['failed', 'cancelled'], true),
                    'queue_label' => $blueskyStatus === 'failed'
                        && str_starts_with($blueskyError, 'This post is no longer available on Bluesky.')
                            ? 'Send again as Bluesky @' . $blueskyAccount['account_handle']
                            : 'Send as Bluesky @' . $blueskyAccount['account_handle'],
                ];
            }
        }
        ?>
        <article class="post-card post-card--<?= $postStatus ?>">
            <header class="post-card__header">
                <div class="post-card__main">
                    <div class="post-card__title-row">
                        <label class="post-card__select">
                            <input type="checkbox" name="post_ids[]" value="<?= (int)$post['id'] ?>" form="bulk-delete-form" aria-label="Select <?= \Inklet\Core\Security::e($post['title']) ?> for deletion">
                        </label>
                        <strong class="post-card__title"><?= \Inklet\Core\Security::e($post['title']) ?></strong>
                    </div>
                    <div class="post-card__facts">
                        <span class="post-card__badge post-card__badge--<?= $postStatus ?>"><?= \Inklet\Core\Security::e($post['status']) ?></span>
                        <?php if (!empty($post['scheduled_at'])): ?><span class="post-card__badge post-card__badge--scheduled">Scheduled</span><?php endif; ?>
                        <span class="post-card__fact"><?= number_format((int)$post['view_count']) ?> <?= (int)$post['view_count'] === 1 ? 'view' : 'views' ?></span>
                        <span class="post-card__fact"><time datetime="<?= \Inklet\Core\Security::e(gmdate(DATE_ATOM, (int)$post['updated_at'])) ?>">Updated <?= \Inklet\Core\Security::e(date('M j, Y', (int)$post['updated_at'])) ?></time></span>
                    </div>
                </div>
                <div class="post-card__actions">
                    <a href="/editor/<?= (int)$post['id'] ?>" class="post-card__link post-card__link--edit" aria-label="Edit post" title="Edit post"><svg class="inline-icon" style="--inline-icon-size: 18px" aria-hidden="true" viewBox="0 0 512 512"><path fill="currentColor" d="M404 32c-10.7 0-20.9 4.2-28.5 11.8l-58.5 58.5 92.7 92.7 58.5-58.5c7.6-7.6 11.8-17.8 11.8-28.5s-4.2-20.9-11.8-28.5L432.5 43.8C424.9 36.2 414.7 32 404 32zM93 326.3L185.7 419 387 217.7 294.3 125 93 326.3zM72 350.6c-2 3.7-3.6 7.7-4.8 11.8L35.5 476.5 149.6 444.8c4.1-1.1 8.1-2.7 11.8-4.8L72 350.6zM352.9 21.2C366.4 7.6 384.8 0 404 0s37.6 7.6 51.1 21.2l35.7 35.7C504.4 70.4 512 88.8 512 108s-7.6 37.6-21.2 51.1l-294 294c-10.7 10.7-24.1 18.5-38.7 22.6L30.4 511.1c-8.3 2.3-17.3 0-23.4-6.2s-8.5-15.1-6.2-23.4L36.4 353.8c4.1-14.6 11.8-27.9 22.6-38.7l294-294z"/></svg></a>
                    <form method="post" action="/delete/<?= (int)$post['id'] ?>" class="post-card__inline-form">
                        <input type="hidden" name="_csrf" value="<?= \Inklet\Core\Security::csrf() ?>">
                        <button type="submit" class="post-card__link post-card__link--danger" aria-label="Delete post" title="Delete post"><svg class="inline-icon" style="--inline-icon-size: 18px" aria-hidden="true" viewBox="0 0 448 512"><path fill="currentColor" d="M160.5 27.4c2-6.8 8.3-11.4 15.3-11.4l96.4 0c7.1 0 13.3 4.6 15.3 11.4l11 36.6-149 0 11-36.6zM116.1 64L16 64C7.2 64 0 71.2 0 80S7.2 96 16 96l416 0c8.8 0 16-7.2 16-16s-7.2-16-16-16l-100.1 0-13.7-45.8C312.1-2.1 293.4-16 272.2-16l-96.4 0c-21.2 0-39.9 13.9-46 34.2L116.1 64zM32 144l0 304c0 35.3 28.7 64 64 64l256 0c35.3 0 64-28.7 64-64l0-304-32 0 0 304c0 17.7-14.3 32-32 32L96 480c-17.7 0-32-14.3-32-32l0-304-32 0zm112 64c0-8.8-7.2-16-16-16s-16 7.2-16 16l0 192c0 8.8 7.2 16 16 16s16-7.2 16-16l0-192zm96 0c0-8.8-7.2-16-16-16s-16 7.2-16 16l0 192c0 8.8 7.2 16 16 16s16-7.2 16-16l0-192zm96 0c0-8.8-7.2-16-16-16s-16 7.2-16 16l0 192c0 8.8 7.2 16 16 16s16-7.2 16-16l0-192z"/></svg></button>
                    </form>
                </div>
            </header>

            <?php if ($mastodonRows !== [] || $blueskyRows !== []): ?>
                <div class="post-card__social-grid" role="group" aria-label="Social account publishing">
                    <?php foreach ($mastodonRows as $row): ?>
                        <div class="post-card__social-card post-card__social-card--mastodon" role="group" aria-label="Mastodon account @<?= \Inklet\Core\Security::e($row['account']['account_handle']) ?>">
                            <span class="post-card__social-account">
                                <?php if (!empty($row['account']['avatar_url'])): ?><img class="post-card__social-avatar" src="<?= \Inklet\Core\Security::e($row['account']['avatar_url']) ?>" alt="" loading="lazy" referrerpolicy="no-referrer"><?php endif; ?>
                                <span><?php if (!empty($row['account']['profile_url'])): ?><a href="<?= \Inklet\Core\Security::e($row['account']['profile_url']) ?>" target="_blank" rel="noopener noreferrer">Mastodon @<?= \Inklet\Core\Security::e($row['account']['account_handle']) ?></a><?php else: ?>Mastodon @<?= \Inklet\Core\Security::e($row['account']['account_handle']) ?><?php endif; ?> <small><?= \Inklet\Core\Security::e($row['account']['instance_url']) ?></small></span>
                            </span>
                            <span class="post-card__status<?= $row['status'] === 'sent' ? ' post-card__status--sent' : '' ?>" data-status="<?= \Inklet\Core\Security::e((string)$row['status']) ?>">
                                <?php if ($row['status'] === 'sent' && !empty($row['post_url'])): ?><a href="<?= \Inklet\Core\Security::e($row['post_url']) ?>" target="_blank" rel="noopener noreferrer">sent · View post</a><?php else: ?><?= \Inklet\Core\Security::e($row['status']) ?><?php endif; ?>
                            </span>
                            <?php if (!empty($row['last_error'])): ?><span class="error<?= $row['last_error_is_missing'] ? ' post-card__social-error--missing' : '' ?>"><?= \Inklet\Core\Security::e($row['last_error']) ?></span><?php endif; ?>
                            <?php if ($row['can_queue']): ?>
                                <form method="post" action="/mastodon/publish/<?= (int)$post['id'] ?>/<?= (int)$row['account']['id'] ?>" class="post-card__queue-form">
                                    <input type="hidden" name="_csrf" value="<?= \Inklet\Core\Security::csrf() ?>">
                                    <button type="submit" class="post-card__btn post-card__btn--social"><?= \Inklet\Core\Security::e($row['queue_label']) ?></button>
                                </form>
                            <?php endif; ?>
                        </div>
                    <?php endforeach; ?>
                    <?php foreach ($blueskyRows as $row): ?>
                        <div class="post-card__social-card post-card__social-card--bluesky" role="group" aria-label="Bluesky account @<?= \Inklet\Core\Security::e($row['account']['account_handle']) ?>">
                            <span class="post-card__social-account">
                                <?php if (!empty($row['account']['avatar_url'])): ?><img class="post-card__social-avatar" src="<?= \Inklet\Core\Security::e($row['account']['avatar_url']) ?>" alt="" loading="lazy" referrerpolicy="no-referrer"><?php endif; ?>
                                <span><a href="<?= \Inklet\Core\Security::e($row['account']['profile_url']) ?>" target="_blank" rel="noopener noreferrer">Bluesky @<?= \Inklet\Core\Security::e($row['account']['account_handle']) ?></a> <small><?= \Inklet\Core\Security::e($row['account']['service_url']) ?></small></span>
                            </span>
                            <span class="post-card__status<?= $row['status'] === 'sent' ? ' post-card__status--sent' : '' ?>" data-status="<?= \Inklet\Core\Security::e((string)$row['status']) ?>">
                                <?php if ($row['status'] === 'sent' && !empty($row['post_url'])): ?><a href="<?= \Inklet\Core\Security::e($row['post_url']) ?>" target="_blank" rel="noopener noreferrer">sent · View post</a><?php else: ?><?= \Inklet\Core\Security::e($row['status']) ?><?php endif; ?>
                            </span>
                            <?php if (!empty($row['last_error'])): ?><span class="error<?= $row['last_error_is_missing'] ? ' post-card__social-error--missing' : '' ?>"><?= \Inklet\Core\Security::e($row['last_error']) ?></span><?php endif; ?>
                            <?php if ($row['can_queue']): ?>
                                <form method="post" action="/bluesky/publish/<?= (int)$post['id'] ?>/<?= (int)$row['account']['id'] ?>" class="post-card__queue-form">
                                    <input type="hidden" name="_csrf" value="<?= \Inklet\Core\Security::csrf() ?>">
                                    <button type="submit" class="post-card__btn post-card__btn--social"><?= \Inklet\Core\Security::e($row['queue_label']) ?></button>
                                </form>
                            <?php endif; ?>
                        </div>
                    <?php endforeach; ?>
                </div>
            <?php endif; ?>
        </article>
    <?php endforeach; ?>
</div>

<?php if ($pages > 1): ?>
    <nav class="dashboard-pagination" aria-label="Post pages">
        <?php $previousParams = ['page' => $page - 1]; ?>
        <?php $nextParams = ['page' => $page + 1]; ?>
        <?php if ($filter !== 'all'): $previousParams['filter'] = $filter; $nextParams['filter'] = $filter; endif; ?>
        <?php if ($searchTerm !== ''): $previousParams['q'] = $searchTerm; $nextParams['q'] = $searchTerm; endif; ?>
        <?php if ($page > 1): ?><a href="/dashboard?<?= \Inklet\Core\Security::e(http_build_query($previousParams)) ?>">← Previous page</a><?php endif; ?>
        <span>Page <?= $page ?> of <?= $pages ?></span>
        <?php if ($page < $pages): ?><a href="/dashboard?<?= \Inklet\Core\Security::e(http_build_query($nextParams)) ?>">Next page →</a><?php endif; ?>
    </nav>
<?php endif; ?>
</section>
<p class="sr-only" id="dashboard-navigation-status" aria-live="polite"></p>