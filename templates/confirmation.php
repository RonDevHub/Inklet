<?php
declare(strict_types=1);
?>
<h1>E-Mail-Adresse bestätigen</h1>
<?php if (!empty($error)): ?>
    <p class="error"><?= \Inklet\Core\Security::e($error) ?></p>
    <p><a href="/resend-confirmation">Bestätigungs-E-Mail erneut anfordern</a></p>
<?php else: ?>
    <p>Mit der Bestätigung wird deine E-Mail-Adresse verifiziert. Falls eine manuelle Freischaltung nötig ist, bleibt dein Konto anschließend zunächst gesperrt.</p>
    <form method="post" action="/confirm">
        <input type="hidden" name="_csrf" value="<?= \Inklet\Core\Security::csrf() ?>">
        <input type="hidden" name="token" value="<?= \Inklet\Core\Security::e($token ?? '') ?>">
        <button>E-Mail-Adresse bestätigen</button>
    </form>
<?php endif; ?>
