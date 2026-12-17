<?php declare(strict_types=1); ?>
<h1>Bluesky accounts</h1>
<?php require __DIR__ . '/settings_tabs.php'; ?>
<p class="settings-intro">Connections for <strong><?= \Inklet\Core\Security::e($blog['title'] ?? 'this blog') ?></strong> are separate from your other blogs.</p>
<p class="settings-status">This blog: <?= (int)$accountCount ?> of <?= (int)$accountLimit ?> Bluesky accounts</p>
<p class="settings-intro">Connect a Bluesky account with an app password. Do not use your main Bluesky account password.</p>
<p class="settings-intro">Profile pictures refresh when you test a connection and are periodically updated by maintenance.</p>
<?php if (!empty($saved)): ?><p data-toast="success">The Bluesky settings have been saved.</p><?php endif; ?>
<?php if (!empty($disconnected)): ?><p data-toast="success">The account has been disconnected.</p><?php endif; ?>
<?php if (!empty($message)): ?><p class="<?= str_starts_with($message, 'Connection successful:') ? '' : 'error' ?>" data-toast="<?= str_starts_with($message, 'Connection successful:') ? 'success' : 'error' ?>"><?= \Inklet\Core\Security::e($message) ?></p><?php endif; ?>

<details class="settings-card settings-disclosure" open>
    <summary>Connect a Bluesky account</summary>
    <form method="post" action="/settings/bluesky">
        <input type="hidden" name="_csrf" value="<?= \Inklet\Core\Security::csrf() ?>">
        <label for="bluesky_handle">Bluesky handle</label>
        <input id="bluesky_handle" name="account_handle" required placeholder="name.bsky.social" value="<?= \Inklet\Core\Security::e($handleInput ?? '') ?>">
        <label for="bluesky_app_password">App password</label>
        <input id="bluesky_app_password" name="app_password" type="password" autocomplete="new-password" required>
        <label for="bluesky_service">PDS address (optional)</label>
        <input id="bluesky_service" name="service_url" type="url" placeholder="https://bsky.social" value="<?= \Inklet\Core\Security::e($serviceInput ?? 'https://bsky.social') ?>">
        <label for="bluesky_template">Post text template</label>
        <textarea id="bluesky_template" name="status_template" maxlength="1000" style="min-height:8rem"><?= \Inklet\Core\Security::e($templateInput ?? '{title} {url}') ?></textarea>
        <small>Available placeholders: <code>{title}</code> and <code>{url}</code>. Bluesky posts are limited to 300 characters.</small>
        <label class="toggle-option"><input class="toggle-switch" type="checkbox" name="auto_publish" value="1"><span>Automatically send newly published posts</span></label>
        <button>Check credentials and add account</button>
    </form>
</details>

<section class="settings-list">
    <h2>Linked accounts</h2>
    <?php if ($accounts === []): ?><p class="settings-empty">No Bluesky account is connected yet.</p><?php endif; ?>
    <?php foreach ($accounts as $account): ?>
    <details class="settings-card settings-disclosure">
        <summary>@<?= \Inklet\Core\Security::e($account['account_handle']) ?> · <?= \Inklet\Core\Security::e($account['service_url']) ?></summary>
        <form method="post" action="/settings/bluesky/account/<?= (int)$account['id'] ?>">
            <input type="hidden" name="_csrf" value="<?= \Inklet\Core\Security::csrf() ?>">
            <input type="hidden" name="action" value="update">
            <label for="bluesky_template_<?= (int)$account['id'] ?>">Post text template</label>
            <textarea id="bluesky_template_<?= (int)$account['id'] ?>" name="status_template" maxlength="1000" style="min-height:8rem"><?= \Inklet\Core\Security::e($account['status_template']) ?></textarea>
            <small>Available placeholders: <code>{title}</code> and <code>{url}</code>. Bluesky posts are limited to 300 characters.</small>
            <label class="toggle-option"><input class="toggle-switch" type="checkbox" name="auto_publish" value="1" <?= !empty($account['auto_publish']) ? 'checked' : '' ?>><span>Automatically send newly published posts</span></label>
            <button>Save settings</button>
        </form>
        <div class="settings-secondary-actions">
            <form method="post" action="/settings/bluesky/test/<?= (int)$account['id'] ?>">
                <input type="hidden" name="_csrf" value="<?= \Inklet\Core\Security::csrf() ?>">
                <button>Test connection</button>
            </form>
            <form method="post" action="/settings/bluesky/account/<?= (int)$account['id'] ?>" onsubmit="return confirm('Disconnect this Bluesky account?')">
                <input type="hidden" name="_csrf" value="<?= \Inklet\Core\Security::csrf() ?>">
                <input type="hidden" name="action" value="disconnect">
                <button class="danger-button">Disconnect account</button>
            </form>
        </div>
    </details>
    <?php endforeach; ?>
</section>

<section class="settings-list">
    <h2>Recent Publications</h2>
    <?php if ($outbox === []): ?><p class="settings-empty">No Bluesky releases yet.</p><?php endif; ?>
    <?php foreach ($outbox as $item): ?>
        <article class="settings-card settings-publication">
            <strong><?= \Inklet\Core\Security::e($item['title']) ?></strong>
            <span class="settings-publication__meta"> · @<?= \Inklet\Core\Security::e($item['account_handle']) ?> · <?= \Inklet\Core\Security::e($item['status']) ?></span>
            <?php if (!empty($item['last_error'])): ?><p class="error"><?= \Inklet\Core\Security::e($item['last_error']) ?></p><?php endif; ?>
            <small>Updated <?= date('d.m.Y H:i', (int)$item['updated_at']) ?></small>
        </article>
    <?php endforeach; ?>
</section>
