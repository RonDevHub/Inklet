<?php
declare(strict_types=1);
?>
<h1>Set a new password</h1>
<?php if (!empty($error)): ?><p class="error" data-toast="error"><?= \Inklet\Core\Security::e($error) ?></p><?php endif; ?>
<?php if (!empty($token)): ?>
    <form method="post" action="/reset-password">
        <input type="hidden" name="_csrf" value="<?= \Inklet\Core\Security::csrf() ?>">
        <input type="hidden" name="token" value="<?= \Inklet\Core\Security::e($token) ?>">
        <label for="password">New password (at least 12 characters)</label><input id="password" type="password" name="password" minlength="12" required autocomplete="new-password">
        <label for="password_confirmation">Retry new password</label><input id="password_confirmation" type="password" name="password_confirmation" minlength="12" required autocomplete="new-password">
        <button>Save password</button>
    </form>
<?php endif; ?>
