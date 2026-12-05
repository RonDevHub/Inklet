<?php
declare(strict_types=1);
?>
<h1>Inklet einrichten</h1>
<p>Lege das erste Administratorkonto und deinen Blog an. Diese Einrichtung ist nur einmal möglich.</p>
<?php if(!empty($error)): ?><p class="error"><?= \Inklet\Core\Security::e($error) ?></p><?php endif; ?>
<form method="post" action="/setup">
<input type="hidden" name="_csrf" value="<?= \Inklet\Core\Security::csrf() ?>">
<label for="blog_name">Blogname</label>
<input id="blog_name" name="blog_name" required maxlength="120" autocomplete="organization">
<label for="username">Benutzername</label>
<input id="username" name="username" required minlength="3" maxlength="30" pattern="[a-zA-Z0-9][a-zA-Z0-9._-]{2,29}" autocomplete="username">
<label for="email">Administrator-E-Mail</label>
<input id="email" type="email" name="email" required maxlength="254" autocomplete="username">
<label for="password">Passwort (mindestens 12 Zeichen)</label>
<input id="password" type="password" name="password" required minlength="12" autocomplete="new-password">
<label for="password_confirmation">Passwort wiederholen</label>
<input id="password_confirmation" type="password" name="password_confirmation" required minlength="12" autocomplete="new-password">
<button>Administratorkonto erstellen</button>
</form>
