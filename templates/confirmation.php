<?php
declare(strict_types=1);
?>
<h1>Confirm email address</h1>
<?php if (!empty($error)): ?>
    <p class="error" data-toast="error"><?= \Inklet\Core\Security::e($error) ?></p>
    <p><a href="/resend-confirmation">Request confirmation email again</a></p>
<?php else: ?>
    <p>Your email address will be verified with the confirmation. If manual activation is required, your account will remain blocked for the time being.</p>
    <form method="post" action="/confirm">
        <input type="hidden" name="_csrf" value="<?= \Inklet\Core\Security::csrf() ?>">
        <input type="hidden" name="token" value="<?= \Inklet\Core\Security::e($token ?? '') ?>">
        <button>Confirm email address</button>
    </form>
<?php endif; ?>
