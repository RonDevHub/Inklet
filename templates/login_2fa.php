<?php
declare(strict_types=1);
?>
<h1>Two-Factor Login</h1>
<p>Enter the current code from your Authenticator app or an unused recovery code.</p>
<?php if (!empty($error)): ?><p class="error" data-toast="error"><?= \Inklet\Core\Security::e($error) ?></p><?php endif; ?>
<form method="post" action="/login/2fa">
    <input type="hidden" name="_csrf" value="<?= \Inklet\Core\Security::csrf() ?>">
    <label for="code">Authentication code or recovery code</label>
    <input id="code" name="code" autocomplete="one-time-code" required autofocus>
    <button>Confirm</button>
</form>
