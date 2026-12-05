<?php
declare(strict_types=1);
?>
<h1>Anmeldesicherheit</h1>
<?php if (!empty($error)): ?><p class="error"><?= \Inklet\Core\Security::e($error) ?></p><?php endif; ?>
<?php if (!empty($recoveryCodes)): ?>
    <h2>Wiederherstellungscodes</h2>
    <p>Speichere diese Codes jetzt an einem sicheren Ort. Jeder Code funktioniert genau einmal und wird danach nicht erneut angezeigt.</p>
    <ul><?php foreach ($recoveryCodes as $code): ?><li><code><?= \Inklet\Core\Security::e($code) ?></code></li><?php endforeach; ?></ul>
<?php endif; ?>
<?php if (!empty($enabled)): ?>
    <h2>Zwei-Faktor-Anmeldung ist aktiviert</h2>
    <p>Verbleibende Wiederherstellungscodes: <?= (int)$remainingRecoveryCodes ?></p>
    <form method="post" action="/settings/security">
        <input type="hidden" name="_csrf" value="<?= \Inklet\Core\Security::csrf() ?>">
        <input type="hidden" name="action" value="regenerate">
        <label for="regenerate_password">Aktuelles Passwort</label><input id="regenerate_password" type="password" name="current_password" required autocomplete="current-password">
        <label for="regenerate_code">Authenticator- oder Wiederherstellungscode</label><input id="regenerate_code" name="code" required autocomplete="one-time-code">
        <button>Wiederherstellungscodes erneuern</button>
    </form>
    <form method="post" action="/settings/security" onsubmit="return confirm('Zwei-Faktor-Anmeldung deaktivieren?')">
        <input type="hidden" name="_csrf" value="<?= \Inklet\Core\Security::csrf() ?>">
        <input type="hidden" name="action" value="disable">
        <label for="disable_password">Aktuelles Passwort</label><input id="disable_password" type="password" name="current_password" required autocomplete="current-password">
        <label for="disable_code">Authenticator- oder Wiederherstellungscode</label><input id="disable_code" name="code" required autocomplete="one-time-code">
        <button>Zwei-Faktor-Anmeldung deaktivieren</button>
    </form>
<?php elseif (!empty($pendingSecret)): ?>
    <h2>Authenticator-App verbinden</h2>
    <p>Füge diesen Schlüssel manuell in deiner Authenticator-App hinzu:</p>
    <p><code><?= \Inklet\Core\Security::e($pendingSecret) ?></code></p>
    <p>Provisioning-URI: <code><?= \Inklet\Core\Security::e($provisioningUri) ?></code></p>
    <form method="post" action="/settings/security">
        <input type="hidden" name="_csrf" value="<?= \Inklet\Core\Security::csrf() ?>">
        <input type="hidden" name="action" value="enable">
        <label for="enable_password">Aktuelles Passwort</label><input id="enable_password" type="password" name="current_password" required autocomplete="current-password">
        <label for="enable_code">6-stelliger App-Code</label><input id="enable_code" name="code" pattern="[0-9]{6}" inputmode="numeric" autocomplete="one-time-code" required>
        <button>Zwei-Faktor-Anmeldung aktivieren</button>
    </form>
<?php else: ?>
    <h2>Zwei-Faktor-Anmeldung aktivieren</h2>
    <p>Eine Authenticator-App wird zusätzlich zu deinem Passwort beim Anmelden benötigt.</p>
    <form method="post" action="/settings/security">
        <input type="hidden" name="_csrf" value="<?= \Inklet\Core\Security::csrf() ?>">
        <input type="hidden" name="action" value="begin">
        <label for="begin_password">Aktuelles Passwort</label><input id="begin_password" type="password" name="current_password" required autocomplete="current-password">
        <button>Einrichtung starten</button>
    </form>
<?php endif; ?>
