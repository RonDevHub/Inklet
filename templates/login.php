<?php
declare(strict_types=1);
?>
<h1>Anmelden</h1><?php if(!empty($error)): ?><p class="error"><?= \Inklet\Core\Security::e($error) ?></p><?php endif; ?><form method="post"><input type="hidden" name="_csrf" value="<?= \Inklet\Core\Security::csrf() ?>"><label>E-Mail oder Benutzername</label><input type="text" name="email" required autocomplete="username"><label>Passwort</label><input type="password" name="password" required autocomplete="current-password"><button>Anmelden</button></form>