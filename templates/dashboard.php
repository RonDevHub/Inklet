<?php
declare(strict_types=1);
?>
<h1>Dein Dashboard</h1>
<?php if (($_GET['mastodon_queued'] ?? '') === '1'): ?><p>Der Beitrag wurde in die Mastodon-Warteschlange gestellt.</p><?php endif; ?>
<?php if (($_GET['error'] ?? '') === 'mastodon_not_ready'): ?><p class="error">Beitrag ist nicht veröffentlicht oder es fehlt eine Mastodon-Verbindung.</p><?php endif; ?>
<p>Angemeldet als <?= \Inklet\Core\Security::e($user['email']) ?></p>
<p><a class="button" href="/editor">Neuen Beitrag schreiben</a> <a class="button" href="/settings">Kontoeinstellungen</a></p>
<?php foreach ($posts as $post): ?>
    <article>
        <strong><?= \Inklet\Core\Security::e($post['title']) ?></strong>
        <small><?= \Inklet\Core\Security::e($post['status']) ?></small>
        · <a href="/editor/<?= (int)$post['id'] ?>">Bearbeiten</a>
        <form method="post" action="/delete/<?= (int)$post['id'] ?>" style="display:inline">
            <input type="hidden" name="_csrf" value="<?= \Inklet\Core\Security::csrf() ?>"><button>Löschen</button>
        </form>
        <?php if ($post['status'] === 'published' && (int)$post['mastodon_connected'] === 1): ?>
            <p>Mastodon: <?= \Inklet\Core\Security::e($post['mastodon_status'] ?? 'nicht veröffentlicht') ?></p>
            <?php if (($post['mastodon_status'] ?? '') !== 'sent'): ?>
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