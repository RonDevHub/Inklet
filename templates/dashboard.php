<?php
declare(strict_types=1);
?>
<h1>Dein Dashboard</h1>
<?php if (($_GET['mastodon_queued'] ?? '') === '1'): ?><p>The post has been placed in the Mastodon queue.</p><?php endif; ?>
<?php if (($_GET['mastodon_existing'] ?? '') === '1'): ?><p>For all connected accounts, the post is already in progress or published. Details are available for the respective account.</p><?php endif; ?>
<?php if (($_GET['error'] ?? '') === 'mastodon_not_ready'): ?><p class="error">Post is not published or a Mastodon compound is missing.</p><?php endif; ?>
<p>Logged in as <?= \Inklet\Core\Security::e($user['email']) ?></p>
<?php if (!empty($blogUrl)): ?><p>Your Blog: <a href="<?= \Inklet\Core\Security::e($blogUrl) ?>"><?= \Inklet\Core\Security::e($blogUrl) ?></a></p><?php endif; ?>
<p><a class="button" href="/editor">Write a new post</a> <a class="button" href="/settings">Account Settings</a> <?php if ($user['is_admin']): ?> <a class="button" href="/admin">Administration</a></p><?php endif; ?> <form method="post" action="/logout"><input type="hidden" name="_csrf" value="<?= \Inklet\Core\Security::csrf() ?>"><button>Log out</button></form></p>
<p><a href="/dashboard/transfer">Importing and exporting posts</a></p>
<?php foreach ($posts as $post): ?>
    <article>
        <strong><?= \Inklet\Core\Security::e($post['title']) ?></strong>
        <small><?= \Inklet\Core\Security::e($post['status']) ?></small>
        · <a href="/editor/<?= (int)$post['id'] ?>">Edit</a>
        <form method="post" action="/delete/<?= (int)$post['id'] ?>" style="display:inline">
            <input type="hidden" name="_csrf" value="<?= \Inklet\Core\Security::csrf() ?>"><button>Delete</button>
        </form>
        <?php if ($post['status'] === 'published' && $mastodonAccounts !== []): ?>
            <?php $canQueue = false; ?>
            <?php foreach ($mastodonAccounts as $account): ?>
                <?php
                $job = $mastodonOutbox[(int)$post['id']][(int)$account['id']] ?? null;
                $status = $job['status'] ?? 'not classified';
                if ($job === null || in_array($status, ['failed', 'cancelled'], true)) $canQueue = true;
                ?>
                <p>Mastodon @<?= \Inklet\Core\Security::e($account['account_handle']) ?> (<?= \Inklet\Core\Security::e($account['instance_url']) ?>): <?= \Inklet\Core\Security::e($status) ?>
                    <?php if (!empty($job['last_error'])): ?><span class="error"> — <?= \Inklet\Core\Security::e($job['last_error']) ?></span><?php endif; ?>
                </p>
            <?php endforeach; ?>
            <?php if ($canQueue): ?>
                <form method="post" action="/mastodon/publish/<?= (int)$post['id'] ?>">
                    <input type="hidden" name="_csrf" value="<?= \Inklet\Core\Security::csrf() ?>">
                    <button>Send now to Mastodon</button>
                </form>
            <?php endif; ?>
        <?php endif; ?>
    </article>
<?php endforeach; ?>
<?php if ($pages > 1): ?>
    <nav aria-label="Beitragsseiten">
        <?php if ($page > 1): ?><a href="/dashboard?page=<?= $page - 1 ?>">← Vorherige Seite</a><?php endif; ?>
        <span>Seite <?= $page ?> von <?= $pages ?></span>
        <?php if ($page < $pages): ?><a href="/dashboard?page=<?= $page + 1 ?>">Nächste Seite →</a><?php endif; ?>
    </nav>
<?php endif; ?>