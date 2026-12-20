<?php
declare(strict_types=1);
?>
<h1>Login security</h1>
<?php require __DIR__ . '/settings_tabs.php'; ?>
<?php if (!empty($error)): ?><p class="error" data-toast="error"><?= \Inklet\Core\Security::e($error) ?></p><?php endif; ?>
<?php if (($_GET['passkey_deleted'] ?? '') === '1'): ?><p data-toast="success">The passkey has been removed.</p><?php endif; ?>
<?php if (($_GET['passkey_added'] ?? '') === '1'): ?><p data-toast="success">Your passkey has been added.</p><?php endif; ?>
<?php if (($_GET['error'] ?? '') === 'passkey_password'): ?><p class="error" data-toast="error">The current password is incorrect. The passkey was not removed.</p><?php endif; ?>
<?php if (($_GET['error'] ?? '') === 'passkey_missing'): ?><p class="error" data-toast="error">That passkey could not be found.</p><?php endif; ?>
<?php if (!empty($recoveryCodes)): ?>
    <section class="settings-card settings-recovery-card">
        <div class="settings-card__heading">
            <h2>Recovery Codes</h2>
            <p>Store these codes somewhere safe. Each code works once and will not appear again afterwards.</p>
        </div>
        <ul><?php foreach ($recoveryCodes as $code): ?><li><code><?= \Inklet\Core\Security::e($code) ?></code></li><?php endforeach; ?></ul>
    </section>
<?php endif; ?>
<?php if (!empty($enabled)): ?>
    <section class="settings-card">
        <div class="settings-card__heading">
            <h2>Two-factor authentication</h2>
            <p><span class="settings-status settings-status--ready">Enabled</span> · Remaining recovery codes: <?= (int)$remainingRecoveryCodes ?></p>
        </div>
        <div class="settings-security-grid">
            <section class="settings-subcard">
                <h3>Renew recovery codes</h3>
                <form method="post" action="/settings/security">
                    <input type="hidden" name="_csrf" value="<?= \Inklet\Core\Security::csrf() ?>">
                    <input type="hidden" name="action" value="regenerate">
                    <label for="regenerate_password">Current password</label><input id="regenerate_password" type="password" name="current_password" required autocomplete="current-password">
                    <label for="regenerate_code">Authenticator or recovery code</label><input id="regenerate_code" name="code" required autocomplete="one-time-code">
                    <button>Renew recovery codes</button>
                </form>
            </section>
            <section class="settings-subcard">
                <h3>Turn off two-factor authentication</h3>
                <form method="post" action="/settings/security" onsubmit="return confirm('Disable two-factor authentication?')">
                    <input type="hidden" name="_csrf" value="<?= \Inklet\Core\Security::csrf() ?>">
                    <input type="hidden" name="action" value="disable">
                    <label for="disable_password">Current password</label><input id="disable_password" type="password" name="current_password" required autocomplete="current-password">
                    <label for="disable_code">Authenticator or recovery code</label><input id="disable_code" name="code" required autocomplete="one-time-code">
                    <button class="danger-button">Disable two-factor authentication</button>
                </form>
            </section>
        </div>
    </section>
<?php elseif (!empty($pendingSecret)): ?>
    <section class="settings-card">
        <div class="settings-card__heading">
            <h2>Connect Authenticator app</h2>
            <p>Add this key manually in your Authenticator app, then confirm with the current six-digit code.</p>
        </div>
        <p><code><?= \Inklet\Core\Security::e($pendingSecret) ?></code></p>
        <p class="settings-security-uri"><strong>Provisioning URI:</strong> <code><?= \Inklet\Core\Security::e($provisioningUri) ?></code></p>
        <form method="post" action="/settings/security">
            <input type="hidden" name="_csrf" value="<?= \Inklet\Core\Security::csrf() ?>">
            <input type="hidden" name="action" value="enable">
            <label for="enable_password">Current password</label><input id="enable_password" type="password" name="current_password" required autocomplete="current-password">
            <label for="enable_code">6-digit app code</label><input id="enable_code" name="code" pattern="[0-9]{6}" inputmode="numeric" autocomplete="one-time-code" required>
            <button>Enable two-factor authentication</button>
        </form>
    </section>
<?php else: ?>
    <section class="settings-card">
        <div class="settings-card__heading">
            <h2>Enable two-factor authentication</h2>
            <p>An authenticator app will be required in addition to your password when signing in.</p>
        </div>
        <form method="post" action="/settings/security">
            <input type="hidden" name="_csrf" value="<?= \Inklet\Core\Security::csrf() ?>">
            <input type="hidden" name="action" value="begin">
            <label for="begin_password">Current password</label><input id="begin_password" type="password" name="current_password" required autocomplete="current-password">
            <button>Start setup</button>
        </form>
    </section>
<?php endif; ?>
<section class="settings-card" id="passkey-settings">
    <div class="settings-card__heading">
        <h2>Passkeys</h2>
        <p>Sign in without a password or authenticator code using a passkey saved on your device or security key. Password sign-ins still require your authenticator app when two-factor authentication is enabled.</p>
    </div>
    <?php if (empty($passkeys)): ?>
        <p class="settings-empty">You have not added a passkey yet.</p>
    <?php else: ?>
        <ul class="passkey-list">
            <?php foreach ($passkeys as $passkey): ?>
                <li class="passkey-list__item">
                    <span class="passkey-list__icon" aria-hidden="true">
                        <svg viewBox="0 0 512 512"><path fill="currentColor" d="M243.6 37.3c8-3.4 17-3.4 25 0l176.7 75c11.3 4.8 18.9 15.5 18.8 27.6-.5 94-39.4 259.8-195.5 334.5-7.9 3.8-17.2 3.8-25.1 0-156.1-74.7-195-240.4-195.4-334.5-.1-12.1 7.5-22.8 18.8-27.6l176.7-75zM281.1 7.8c-16-6.8-34-6.8-50 0L54.3 82.8c-22 9.3-38.4 31-38.3 57.2 .5 99.2 41.3 280.7 213.6 363.2 16.7 8 36.1 8 52.8 0 172.4-82.5 213.2-264 213.6-363.2 .1-26.2-16.3-47.9-38.3-57.2L281.1 7.8zM256 184a24 24 0 1 1 0 48 24 24 0 1 1 0-48zm56 24c0-30.9-25.1-56-56-56s-56 25.1-56 56c0 25.4 16.9 46.8 40 53.7l0 74.3c0 8.8 7.2 16 16 16s16-7.2 16-16l0-74.3c23.1-6.9 40-28.3 40-53.7z"/></svg>
                    </span>
                    <div class="passkey-list__details">
                        <strong><?= \Inklet\Core\Security::e((string)$passkey['name']) ?></strong>
                        <div class="passkey-list__metadata">
                            <span>Added <?= date('M j, Y', (int)$passkey['created_at']) ?></span>
                            <?php if (!empty($passkey['last_used_at'])): ?>
                                <span>Last used <?= date('M j, Y', (int)$passkey['last_used_at']) ?></span>
                            <?php else: ?>
                                <span>Not used yet</span>
                            <?php endif; ?>
                        </div>
                    </div>
                    <details class="passkey-list__remove">
                        <summary>Remove</summary>
                        <form method="post" action="/settings/security/passkeys/<?= (int)$passkey['id'] ?>/delete" onsubmit="return confirm('Remove this passkey?')">
                            <input type="hidden" name="_csrf" value="<?= \Inklet\Core\Security::csrf() ?>">
                            <label for="passkey-delete-password-<?= (int)$passkey['id'] ?>">Confirm with your current password</label>
                            <input id="passkey-delete-password-<?= (int)$passkey['id'] ?>" type="password" name="current_password" required autocomplete="current-password">
                            <button class="danger-button">Remove passkey</button>
                        </form>
                    </details>
                </li>
            <?php endforeach; ?>
        </ul>
    <?php endif; ?>
    <form class="passkey-add-form" id="passkey-registration-form" method="post" action="/settings/security/passkeys">
        <input type="hidden" name="_csrf" value="<?= \Inklet\Core\Security::csrf() ?>">
        <label for="passkey-name">Passkey name</label>
        <input id="passkey-name" name="name" maxlength="80" placeholder="e.g. Laptop or Security key" autocomplete="off">
        <label for="passkey-current-password">Current password</label>
        <input id="passkey-current-password" type="password" name="current_password" required autocomplete="current-password">
        <button id="passkey-register-button" type="button" hidden>Add a passkey</button>
        <p id="passkey-register-unsupported" class="muted" hidden>This browser does not support passkeys.</p>
    </form>
</section>
