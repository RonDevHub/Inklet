<?php
declare(strict_types=1);
?>
<h1>Mastodon-Konten</h1>
<p>Verknüpft: <?= (int)$accountCount ?> von <?= (int)$accountLimit ?> erlaubten Konten. OAuth benötigt eine gültige öffentliche HTTPS-Site-URL.</p>
<?php if (!empty($saved)): ?><p>Die Mastodon-Einstellungen wurden gespeichert.</p><?php endif; ?>
<?php if (!empty($disconnected)): ?><p>Das Konto wurde getrennt.</p><?php endif; ?>
<?php if (!empty($message)): ?><p class="<?= str_starts_with($message, 'Verbindung erfolgreich:') || str_starts_with($message, 'Mastodon-Konto @') ? '' : 'error' ?>"><?= \Inklet\Core\Security::e($message) ?></p><?php endif; ?>

<section>
    <h2>Mit Mastodon verbinden (OAuth)</h2>
    <form method="post" action="/settings/mastodon/oauth/start">
        <input type="hidden" name="_csrf" value="<?= \Inklet\Core\Security::csrf() ?>">
        <label for="oauth_instance">Mastodon-Instanz (HTTPS)</label>
        <input id="oauth_instance" name="instance_url" type="url" required placeholder="https://mastodon.social" value="<?= \Inklet\Core\Security::e($instanceInput ?? '') ?>">
        <button>OAuth-Autorisierung starten</button>
    </form>
</section>

<details>
    <summary>Persönlichen Zugriffstoken manuell hinzufügen</summary>
    <form method="post" action="/settings/mastodon">
        <input type="hidden" name="_csrf" value="<?= \Inklet\Core\Security::csrf() ?>">
        <label for="manual_instance">Mastodon-Instanz (HTTPS)</label>
        <input id="manual_instance" name="instance_url" type="url" required placeholder="https://mastodon.social" value="<?= \Inklet\Core\Security::e($instanceInput ?? '') ?>">
        <label for="manual_token">Persönlicher Zugriffstoken</label>
        <input id="manual_token" name="access_token" type="password" autocomplete="new-password" required>
        <label for="manual_template">Beitragstext-Vorlage</label>
        <textarea id="manual_template" name="status_template" maxlength="1000" style="min-height:8rem"><?= \Inklet\Core\Security::e($templateInput ?? '{title} {url}') ?></textarea>
        <small>Platzhalter: <code>{title}</code> und <code>{url}</code>.</small>
        <label><input style="width:auto" type="checkbox" name="auto_publish" value="1"> Neue veröffentlichte Beiträge automatisch senden</label>
        <button>Token prüfen und Konto hinzufügen</button>
    </form>
</details>

<h2>Verbundene Konten</h2>
<?php if ($accounts === []): ?><p>Es ist noch kein Mastodon-Konto verbunden.</p><?php endif; ?>
<?php foreach ($accounts as $account): ?>
    <details>
        <summary>@<?= \Inklet\Core\Security::e($account['account_handle']) ?> · <?= \Inklet\Core\Security::e($account['instance_url']) ?></summary>
        <form method="post" action="/settings/mastodon/account/<?= (int)$account['id'] ?>">
            <input type="hidden" name="_csrf" value="<?= \Inklet\Core\Security::csrf() ?>">
            <input type="hidden" name="action" value="update">
            <label for="template_<?= (int)$account['id'] ?>">Beitragstext-Vorlage</label>
            <textarea id="template_<?= (int)$account['id'] ?>" name="status_template" maxlength="1000" style="min-height:8rem"><?= \Inklet\Core\Security::e($account['status_template']) ?></textarea>
            <small>Platzhalter: <code>{title}</code> und <code>{url}</code>.</small>
            <label><input style="width:auto" type="checkbox" name="auto_publish" value="1" <?= !empty($account['auto_publish']) ? 'checked' : '' ?>> Neue veröffentlichte Beiträge automatisch senden</label>
            <button>Einstellungen speichern</button>
        </form>
        <form method="post" action="/settings/mastodon/test/<?= (int)$account['id'] ?>">
            <input type="hidden" name="_csrf" value="<?= \Inklet\Core\Security::csrf() ?>">
            <button>Verbindung testen</button>
        </form>
        <form method="post" action="/settings/mastodon/account/<?= (int)$account['id'] ?>" onsubmit="return confirm('Dieses Mastodon-Konto trennen?')">
            <input type="hidden" name="_csrf" value="<?= \Inklet\Core\Security::csrf() ?>">
            <input type="hidden" name="action" value="disconnect">
            <button>Konto trennen</button>
        </form>
    </details>
<?php endforeach; ?>

<h2>Letzte Veröffentlichungen</h2>
<?php if ($outbox === []): ?><p>Noch keine Mastodon-Veröffentlichungen.</p><?php endif; ?>
<?php foreach ($outbox as $item): ?>
    <article>
        <strong><?= \Inklet\Core\Security::e($item['title']) ?></strong>
        · @<?= \Inklet\Core\Security::e($item['account_handle']) ?>
        · <?= \Inklet\Core\Security::e($item['status']) ?>
        <?php if (!empty($item['last_error'])): ?><p class="error"><?= \Inklet\Core\Security::e($item['last_error']) ?></p><?php endif; ?>
        <small>Aktualisiert <?= date('d.m.Y H:i', (int)$item['updated_at']) ?></small>
    </article>
<?php endforeach; ?>
