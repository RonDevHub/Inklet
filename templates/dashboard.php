<?php
declare(strict_types=1);
?>
<h1>Your dashboard</h1>
<?php if (($_GET['mastodon_queued'] ?? '') === '1'): ?><p>The post has been placed in the Mastodon queue.</p><?php endif; ?>
<?php if (($_GET['mastodon_existing'] ?? '') === '1'): ?><p>For all connected accounts, the post is already in progress or published. Details are available for the respective account.</p><?php endif; ?>
<?php if (($_GET['error'] ?? '') === 'mastodon_not_ready'): ?><p class="error">Post is not published or a Mastodon compound is missing.</p><?php endif; ?>
<p>Logged in as <?= \Inklet\Core\Security::e($user['email']) ?></p>
<?php if (!empty($blogUrl)): ?><p>Your Blog: <a href="<?= \Inklet\Core\Security::e($blogUrl) ?>"><?= \Inklet\Core\Security::e($blogUrl) ?></a></p><?php endif; ?>
<div class="dashboard-toolbar">
    <a class="button" href="/editor">Write a new post</a>
    <a class="button" href="/settings">Account Settings</a>
    <?php if ($user['is_admin']): ?><a class="button" href="/admin">Administration</a><?php endif; ?>
    <form method="post" action="/logout" class="post-card__inline-form">
        <input type="hidden" name="_csrf" value="<?= \Inklet\Core\Security::csrf() ?>">
        <button type="submit">Log out</button>
    </form>
</div>
<p><a href="/dashboard/transfer">Importing and exporting posts</a></p>
<div class="post-list">
    <?php foreach ($posts as $post): ?>
        <?php
        $mastodonRows = [];
        $canQueue = false;
        if ($post['status'] === 'published' && $mastodonAccounts !== []) {
            foreach ($mastodonAccounts as $account) {
                $job = $mastodonOutbox[(int)$post['id']][(int)$account['id']] ?? null;
                $status = $job['status'] ?? 'not classified';
                if ($job === null || in_array($status, ['failed', 'cancelled'], true)) {
                    $canQueue = true;
                }
                if ($job !== null) {
                    $mastodonRows[] = [
                        'account' => $account,
                        'status' => $status,
                        'last_error' => $job['last_error'] ?? '',
                    ];
                }
            }
        }
        ?>
        <article class="post-card">
            <header class="post-card__header">
                <div class="post-card__title-group">
                    <strong class="post-card__title"><?= \Inklet\Core\Security::e($post['title']) ?></strong>
                    <span class="post-card__badge"><?= \Inklet\Core\Security::e($post['status']) ?></span>
                </div>

                <div class="post-card__actions">
                    <a href="/editor/<?= (int)$post['id'] ?>" class="post-card__link">Edit</a>
                    <form method="post" action="/delete/<?= (int)$post['id'] ?>" class="post-card__inline-form">
                        <input type="hidden" name="_csrf" value="<?= \Inklet\Core\Security::csrf() ?>">
                        <button type="submit" class="post-card__link post-card__link--danger">Delete</button>
                    </form>
                </div>
            </header>

            <?php if ($mastodonRows !== [] || $canQueue): ?>
                <div class="post-card__meta">
                    <?php foreach ($mastodonRows as $row): ?>
                        <p class="post-card__mastodon-row">
                            <span>Mastodon @<?= \Inklet\Core\Security::e($row['account']['account_handle']) ?> <small>(<?= \Inklet\Core\Security::e($row['account']['instance_url']) ?>)</small></span>
                            <span class="post-card__status"><?= \Inklet\Core\Security::e($row['status']) ?></span>
                            <?php if (!empty($row['last_error'])): ?>
                                <span class="error"> — <?= \Inklet\Core\Security::e($row['last_error']) ?></span>
                            <?php endif; ?>
                        </p>
                    <?php endforeach; ?>

                    <?php if ($canQueue): ?>
                        <form method="post" action="/mastodon/publish/<?= (int)$post['id'] ?>" class="post-card__queue-form">
                            <input type="hidden" name="_csrf" value="<?= \Inklet\Core\Security::csrf() ?>">
                            <button type="submit" class="post-card__btn">Send now to Mastodon</button>
                        </form>
                    <?php endif; ?>
                </div>
            <?php endif; ?>
        </article>
    <?php endforeach; ?>
</div>

<?php if ($pages > 1): ?>
    <nav aria-label="Beitragsseiten" style="margin-top: 0.75rem;">
        <?php if ($page > 1): ?><a href="/dashboard?page=<?= $page - 1 ?>">← Previous page</a><?php endif; ?>
        <span>Seite <?= $page ?> von <?= $pages ?></span>
        <?php if ($page < $pages): ?><a href="/dashboard?page=<?= $page + 1 ?>">Next page →</a><?php endif; ?>
    </nav>
<?php endif; ?>