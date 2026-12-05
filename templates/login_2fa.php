<?php
declare(strict_types=1);
?>
<h1>Zwei-Faktor-Anmeldung</h1>
<p>Gib den aktuellen Code aus deiner Authenticator-App oder einen noch unbenutzten Wiederherstellungscode ein.</p>
<?php if (!empty($error)): ?><p class="error"><?= \Inklet\Core\Security::e($error) ?></p><?php endif; ?>
<form method="post" action="/login/2fa">
    <input type="hidden" name="_csrf" value="<?= \Inklet\Core\Security::csrf() ?>">
    <label for="code">Authentifizierungscode oder Wiederherstellungscode</label>
    <input id="code" name="code" autocomplete="one-time-code" required autofocus>
    <button>Bestätigen</button>
</form>
