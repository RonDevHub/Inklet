<?php
declare(strict_types=1);
?>
<h1>Passwort zurücksetzen</h1>
<p>Wenn ein aktives Konto zu der Adresse besteht, senden wir einen einmaligen Link.</p>
<form method="post" action="/forgot-password">
    <input type="hidden" name="_csrf" value="<?= \Inklet\Core\Security::csrf() ?>">
    <label for="email">E-Mail-Adresse</label><input id="email" type="email" name="email" required maxlength="254">
    <button>Link anfordern</button>
</form>
