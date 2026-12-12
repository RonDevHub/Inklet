<?php
declare(strict_types=1);
?>
<h1>Login security</h1>
<?php require __DIR__ . '/settings_tabs.php'; ?>
<?php if (!empty($error)): ?><p class="error"><?= \Inklet\Core\Security::e($error) ?></p><?php endif; ?>
<?php if (!empty($recoveryCodes)): ?>
    <h2>Recovery Codes</h2>
    <p>Now store these codes in a safe place. Each code works exactly once and will not appear again afterwards.</p>
    <ul><?php foreach ($recoveryCodes as $code): ?><li><code><?= \Inklet\Core\Security::e($code) ?></code></li><?php endforeach; ?></ul>
<?php endif; ?>
<?php if (!empty($enabled)): ?>
    <h2>Two-factor authentication is enabled</h2>
    <p>Remaining recovery codes: <?= (int)$remainingRecoveryCodes ?></p>
    <form method="post" action="/settings/security">
        <input type="hidden" name="_csrf" value="<?= \Inklet\Core\Security::csrf() ?>">
        <input type="hidden" name="action" value="regenerate">
        <label for="regenerate_password">Current password</label><input id="regenerate_password" type="password" name="current_password" required autocomplete="current-password">
        <label for="regenerate_code">Authenticator or recovery code</label><input id="regenerate_code" name="code" required autocomplete="one-time-code">
        <button>Renew recovery codes</button>
    </form>
    <form method="post" action="/settings/security" onsubmit="return confirm('Disable two-factor authentication?')">
        <input type="hidden" name="_csrf" value="<?= \Inklet\Core\Security::csrf() ?>">
        <input type="hidden" name="action" value="disable">
        <label for="disable_password">Current password</label><input id="disable_password" type="password" name="current_password" required autocomplete="current-password">
        <label for="disable_code">Authenticator or recovery code</label><input id="disable_code" name="code" required autocomplete="one-time-code">
        <button>Disable two-factor authentication</button>
    </form>
<?php elseif (!empty($pendingSecret)): ?>
    <h2>Connect Authenticator app</h2>
    <p>Add this key manually in your Authenticator app:</p>
    <p><code><?= \Inklet\Core\Security::e($pendingSecret) ?></code></p>
    <p>Provisioning-URI: <code><?= \Inklet\Core\Security::e($provisioningUri) ?></code></p>
    <form method="post" action="/settings/security">
        <input type="hidden" name="_csrf" value="<?= \Inklet\Core\Security::csrf() ?>">
        <input type="hidden" name="action" value="enable">
        <label for="enable_password">Current password</label><input id="enable_password" type="password" name="current_password" required autocomplete="current-password">
        <label for="enable_code">6-digit app code</label><input id="enable_code" name="code" pattern="[0-9]{6}" inputmode="numeric" autocomplete="one-time-code" required>
        <button>Enable two-factor authentication</button>
    </form>
<?php else: ?>
    <h2>Enable two-factor authentication</h2>
    <p>An authenticator app is required in addition to your password when signing in.</p>
    <form method="post" action="/settings/security">
        <input type="hidden" name="_csrf" value="<?= \Inklet\Core\Security::csrf() ?>">
        <input type="hidden" name="action" value="begin">
        <label for="begin_password">Current password</label><input id="begin_password" type="password" name="current_password" required autocomplete="current-password">
        <button>Start setup</button>
    </form>
<?php endif; ?>
