<?php
declare(strict_types=1);
?>
<h1>Bestätigungs-E-Mail erneut senden</h1>
<p>Gib die bei der Registrierung verwendete E-Mail-Adresse ein. Die Antwort verrät nicht, ob ein Konto dazu existiert.</p>
<form method="post" action="/resend-confirmation">
    <input type="hidden" name="_csrf" value="<?= \Inklet\Core\Security::csrf() ?>">
    <label for="email">E-Mail-Adresse</label><input id="email" type="email" name="email" required maxlength="254">
    <button>E-Mail erneut senden</button>
</form>
