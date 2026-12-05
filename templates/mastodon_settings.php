<?php
declare(strict_types=1);
?>
<h1>Mastodon-Verbindung</h1>
<p>Verwende einen persönlichen Zugriffstoken deiner Instanz mit Berechtigung zum Lesen des Kontos und Veröffentlichen von Beiträgen. Das Token wird verschlüsselt gespeichert und nie erneut angezeigt.</p>
<?php if (!empty($saved)): ?><p>Die Verbindung wurde gespeichert.</p><?php endif; ?>
<?php if (!empty($disconnected)): ?><p>Die Verbindung wurde getrennt.</p><?php endif; ?>
<?php if (!empty($message)): ?><p class="<?= str_starts_with($message, 'Verbindung erfolgreich:') ? '' : 'error' ?>"><?= \Inklet\Core\Security::e($message) ?></p><?php endif; ?>
<form method="post" action="/settings/mastodon">
    <input type="hidden" name="_csrf" value="<?= \Inklet\Core\Security::csrf() ?>">
    <label for="instance_url">Mastodon-Instanz (HTTPS)</label>
    <input id="instance_url" name="instance_url" type="url" required placeholder="https://mastodon.social" value="<?= \Inklet\Core\Security::e($instanceInput ?? $connection['instance_url'] ?? '') ?>">
    <label for="access_token">Persönlicher Zugriffstoken</label>
    <input id="access_token" name="access_token" type="password" autocomplete="new-password" <?= empty($connection) ? 'required' : '' ?>>
    <small>Leer lassen, um den bereits gespeicherten Token beizubehalten.</small>
    <label for="status_template">Beitragstext-Vorlage</label>
    <textarea id="status_template" name="status_template" maxlength="1000" style="min-height:8rem"><?= \Inklet\Core\Security::e($templateInput ?? $connection['status_template'] ?? '{title} {url}') ?></textarea>
    <small>Platzhalter: <code>{title}</code> und <code>{url}</code>.</small>
    <label><input style="width:auto" type="checkbox" name="auto_publish" value="1" <?= !empty($connection['auto_publish']) ? 'checked' : '' ?>> Neue veröffentlichte Beiträge automatisch in die Mastodon-Warteschlange stellen</label>
    <button>Verbindung prüfen und speichern</button>
</form>
<?php if (!empty($connection)): ?>
    <form method="post" action="/settings/mastodon/test">
        <input type="hidden" name="_csrf" value="<?= \Inklet\Core\Security::csrf() ?>">
        <input type="hidden" name="instance_url" value="<?= \Inklet\Core\Security::e($instanceInput ?? $connection['instance_url'] ?? '') ?>">
        <button>Gespeicherte Verbindung testen</button>
    </form>
    <form method="post" action="/settings/mastodon/disconnect" onsubmit="return confirm('Mastodon-Verbindung trennen?')">
        <input type="hidden" name="_csrf" value="<?= \Inklet\Core\Security::csrf() ?>">
        <button>Verbindung trennen</button>
    </form>
<?php endif; ?>
<h2>Letzte Veröffentlichungen</h2>
<?php if ($outbox === []): ?><p>Noch keine Mastodon-Veröffentlichungen.</p><?php endif; ?>
<?php foreach ($outbox as $item): ?>
    <article>
        <strong><?= \Inklet\Core\Security::e($item['title']) ?></strong>
        · <?= \Inklet\Core\Security::e($item['status']) ?>
        <?php if (!empty($item['last_error'])): ?><p class="error"><?= \Inklet\Core\Security::e($item['last_error']) ?></p><?php endif; ?>
        <small>Aktualisiert <?= date('d.m.Y H:i', (int)$item['updated_at']) ?></small>
    </article>
<?php endforeach; ?>
