<?php
declare(strict_types=1);
?>
<h1>Kontoeinstellungen</h1>
<?php if (!empty($error)): ?><p class="error"><?= \Inklet\Core\Security::e($error) ?></p><?php endif; ?>
<?php if (!empty($saved)): ?><p>Deine Einstellungen wurden gespeichert.</p><?php endif; ?>
<form method="post" action="/settings">
    <input type="hidden" name="_csrf" value="<?= \Inklet\Core\Security::csrf() ?>">
    <label for="username">Benutzername</label>
    <input id="username" name="username" minlength="3" maxlength="30" pattern="[a-zA-Z0-9._-]+" required value="<?= \Inklet\Core\Security::e($account['username']) ?>">
    <label for="email">E-Mail-Adresse</label>
    <input id="email" name="email" type="email" maxlength="254" required value="<?= \Inklet\Core\Security::e($account['email']) ?>">
    <h2>Passwort ändern (optional)</h2>
    <label for="new_password">Neues Passwort</label>
    <input id="new_password" name="new_password" type="password" minlength="12" autocomplete="new-password">
    <label for="password_confirmation">Neues Passwort wiederholen</label>
    <input id="password_confirmation" name="password_confirmation" type="password" minlength="12" autocomplete="new-password">
    <label for="current_password">Aktuelles Passwort zur Bestätigung</label>
    <input id="current_password" name="current_password" type="password" required autocomplete="current-password">
    <button>Änderungen speichern</button>
</form>
<?php if ($blog): ?>
    <h2>Blog-Design</h2>
    <p>Blogtitel, Farbschema und Bilder verwalten.</p>
    <p><a class="button" href="/settings/blog">Blog-Design verwalten</a></p>
    <h2>Mastodon</h2>
    <p>Verbinde deinen Blog mit deinem Mastodon-Konto, um Beiträge automatisch oder manuell zu veröffentlichen.</p>
    <p><a class="button" href="/settings/mastodon">Mastodon-Verbindung verwalten</a></p>
<?php endif; ?>
