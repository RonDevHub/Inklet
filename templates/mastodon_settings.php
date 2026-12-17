<?php
declare(strict_types=1);
?>
<h1>Mastodon accounts</h1>
<?php require __DIR__ . '/settings_tabs.php'; ?>
<p class="settings-intro">Connections for <strong><?= \Inklet\Core\Security::e($blog['title'] ?? 'this blog') ?></strong> are separate from your other blogs.</p>
<p class="settings-status">This blog: <?= (int)$accountCount ?> of <?= (int)$accountLimit ?> Mastodon accounts</p>
<p class="settings-intro">Connect accounts to publish this blog's posts. OAuth requires a valid public HTTPS site URL.</p>
<p class="settings-intro">Profile pictures refresh when you test a connection and are periodically updated by maintenance.</p>
<?php if (!empty($saved)): ?><p data-toast="success">The Mastodon settings have been saved.</p><?php endif; ?>
<?php if (!empty($disconnected)): ?><p data-toast="success">The account has been disconnected.</p><?php endif; ?>
<?php if (!empty($message)): ?><p class="<?= str_starts_with($message, 'Connection successful:') || str_starts_with($message, 'Mastodon account @') ? '' : 'error' ?>" data-toast="<?= str_starts_with($message, 'Connection successful:') || str_starts_with($message, 'Mastodon account @') ? 'success' : 'error' ?>"><?= \Inklet\Core\Security::e($message) ?></p><?php endif; ?>

<section class="settings-card">
    <div class="settings-card__heading">
        <h2>Connect with Mastodon (OAuth)</h2>
        <p>Authorize Inklet through your Mastodon instance without sharing your password.</p>
    </div>
    <form method="post" action="/settings/mastodon/oauth/start">
        <input type="hidden" name="_csrf" value="<?= \Inklet\Core\Security::csrf() ?>">
        <label for="oauth_instance">Mastodon instance (HTTPS)</label>
        <input id="oauth_instance" name="instance_url" type="url" required placeholder="https://mastodon.social" value="<?= \Inklet\Core\Security::e($instanceInput ?? '') ?>">
        <button>Start OAuth authorization</button>
    </form>
</section>

<details class="settings-card settings-disclosure">
    <summary>Manually add personal access tokens</summary>
    <form method="post" action="/settings/mastodon">
        <input type="hidden" name="_csrf" value="<?= \Inklet\Core\Security::csrf() ?>">
        <label for="manual_instance">Mastodon instance (HTTPS)</label>
        <input id="manual_instance" name="instance_url" type="url" required placeholder="https://mastodon.social" value="<?= \Inklet\Core\Security::e($instanceInput ?? '') ?>">
        <label for="manual_token">Personal access token</label>
        <input id="manual_token" name="access_token" type="password" autocomplete="new-password" required>
        <label for="manual_template">Post text template</label>
        <textarea id="manual_template" name="status_template" maxlength="1000" style="min-height:8rem"><?= \Inklet\Core\Security::e($templateInput ?? '{title} {url}') ?></textarea>
        <small>Available placeholders: <code>{title}</code> and <code>{url}</code>.</small>
        <label class="toggle-option"><input class="toggle-switch" type="checkbox" name="auto_publish" value="1"><span>Automatically send newly published posts</span></label>
        <button>Check tokens and add account</button>
    </form>
</details>

<section class="settings-list">
    <h2>Linked accounts</h2>
    <?php if ($accounts === []): ?><p class="settings-empty">No Mastodon account is connected yet.</p><?php endif; ?>
    <?php foreach ($accounts as $account): ?>
    <details class="settings-card settings-disclosure">
        <summary>@<?= \Inklet\Core\Security::e($account['account_handle']) ?> · <?= \Inklet\Core\Security::e($account['instance_url']) ?></summary>
        <form method="post" action="/settings/mastodon/account/<?= (int)$account['id'] ?>">
            <input type="hidden" name="_csrf" value="<?= \Inklet\Core\Security::csrf() ?>">
            <input type="hidden" name="action" value="update">
            <label for="template_<?= (int)$account['id'] ?>">Post text template</label>
            <textarea id="template_<?= (int)$account['id'] ?>" name="status_template" maxlength="1000" style="min-height:8rem"><?= \Inklet\Core\Security::e($account['status_template']) ?></textarea>
            <small>Available placeholders: <code>{title}</code> and <code>{url}</code>.</small>
            <label class="toggle-option"><input class="toggle-switch" type="checkbox" name="auto_publish" value="1" <?= !empty($account['auto_publish']) ? 'checked' : '' ?>><span>Automatically send newly published posts</span></label>
            <button>Save settings</button>
        </form>
        <div class="settings-secondary-actions">
            <form method="post" action="/settings/mastodon/test/<?= (int)$account['id'] ?>">
                <input type="hidden" name="_csrf" value="<?= \Inklet\Core\Security::csrf() ?>">
                <button>Test connection</button>
            </form>
            <form method="post" action="/settings/mastodon/account/<?= (int)$account['id'] ?>" onsubmit="return confirm('Disconnect this Mastodon account?')">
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
    <?php if ($outbox === []): ?><p class="settings-empty">No Mastodon releases yet.</p><?php endif; ?>
    <?php foreach ($outbox as $item): ?>
        <article class="settings-card settings-publication">
            <strong><?= \Inklet\Core\Security::e($item['title']) ?></strong>
            <span class="settings-publication__meta"> · @<?= \Inklet\Core\Security::e($item['account_handle']) ?> · <?= \Inklet\Core\Security::e($item['status']) ?></span>
            <?php if (!empty($item['last_error'])): ?><p class="error"><?= \Inklet\Core\Security::e($item['last_error']) ?></p><?php endif; ?>
            <small>Updated <?= date('d.m.Y H:i', (int)$item['updated_at']) ?></small>
        </article>
    <?php endforeach; ?>
</section>
