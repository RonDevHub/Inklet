<?php
declare(strict_types=1);
?>
<h1>Neues Passwort festlegen</h1>
<?php if (!empty($error)): ?><p class="error"><?= \Inklet\Core\Security::e($error) ?></p><?php endif; ?>
<?php if (!empty($token)): ?>
    <form method="post" action="/reset-password">
        <input type="hidden" name="_csrf" value="<?= \Inklet\Core\Security::csrf() ?>">
        <input type="hidden" name="token" value="<?= \Inklet\Core\Security::e($token) ?>">
        <label for="password">Neues Passwort (mindestens 12 Zeichen)</label><input id="password" type="password" name="password" minlength="12" required autocomplete="new-password">
        <label for="password_confirmation">Neues Passwort wiederholen</label><input id="password_confirmation" type="password" name="password_confirmation" minlength="12" required autocomplete="new-password">
        <button>Passwort speichern</button>
    </form>
<?php endif; ?>
