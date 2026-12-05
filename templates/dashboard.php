<?php
declare(strict_types=1);
?>
<h1>Dein Dashboard</h1>
<?php if (($_GET['mastodon_queued'] ?? '') === '1'): ?><p>Der Beitrag wurde in die Mastodon-Warteschlange gestellt.</p><?php endif; ?>
<?php if (($_GET['mastodon_existing'] ?? '') === '1'): ?><p>Für alle verbundenen Konten ist der Beitrag bereits in Bearbeitung oder veröffentlicht. Details stehen beim jeweiligen Konto.</p><?php endif; ?>
<?php if (($_GET['error'] ?? '') === 'mastodon_not_ready'): ?><p class="error">Beitrag ist nicht veröffentlicht oder es fehlt eine Mastodon-Verbindung.</p><?php endif; ?>
<p>Angemeldet als <?= \Inklet\Core\Security::e($user['email']) ?></p>
<?php if (!empty($blogUrl)): ?><p>Dein Blog: <a href="<?= \Inklet\Core\Security::e($blogUrl) ?>"><?= \Inklet\Core\Security::e($blogUrl) ?></a></p><?php endif; ?>
<p><a class="button" href="/editor">Neuen Beitrag schreiben</a> <a class="button" href="/settings">Kontoeinstellungen</a></p>
<p><a href="/dashboard/transfer">Beiträge importieren und exportieren</a></p>
<?php foreach ($posts as $post): ?>
    <article>
        <strong><?= \Inklet\Core\Security::e($post['title']) ?></strong>
        <small><?= \Inklet\Core\Security::e($post['status']) ?></small>
        · <a href="/editor/<?= (int)$post['id'] ?>">Bearbeiten</a>
        <form method="post" action="/delete/<?= (int)$post['id'] ?>" style="display:inline">
            <input type="hidden" name="_csrf" value="<?= \Inklet\Core\Security::csrf() ?>"><button>Löschen</button>
        </form>
        <?php if ($post['status'] === 'published' && $mastodonAccounts !== []): ?>
            <?php $canQueue = false; ?>
            <?php foreach ($mastodonAccounts as $account): ?>
                <?php
                $job = $mastodonOutbox[(int)$post['id']][(int)$account['id']] ?? null;
                $status = $job['status'] ?? 'nicht eingereiht';
                if ($job === null || in_array($status, ['failed', 'cancelled'], true)) $canQueue = true;
                ?>
                <p>Mastodon @<?= \Inklet\Core\Security::e($account['account_handle']) ?> (<?= \Inklet\Core\Security::e($account['instance_url']) ?>): <?= \Inklet\Core\Security::e($status) ?>
                    <?php if (!empty($job['last_error'])): ?><span class="error"> — <?= \Inklet\Core\Security::e($job['last_error']) ?></span><?php endif; ?>
                </p>
            <?php endforeach; ?>
            <?php if ($canQueue): ?>
                <form method="post" action="/mastodon/publish/<?= (int)$post['id'] ?>">
                    <input type="hidden" name="_csrf" value="<?= \Inklet\Core\Security::csrf() ?>">
                    <button>Jetzt an Mastodon senden</button>
                </form>
            <?php endif; ?>
        <?php endif; ?>
    </article>
<?php endforeach; ?>
<form method="post" action="/logout"><input type="hidden" name="_csrf" value="<?= \Inklet\Core\Security::csrf() ?>"><button>Abmelden</button></form>
<?php if ($user['is_admin']): ?><p><a href="/admin">Administration</a></p><?php endif; ?>