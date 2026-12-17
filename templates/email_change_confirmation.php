<?php
declare(strict_types=1);
?>
<h1>Confirm new email address</h1>
<?php if ($result === 'confirmed'): ?>
    <p data-toast="success">Your email address has been updated.</p>
<?php elseif ($result === 'unavailable'): ?>
    <p class="error" data-toast="error">This email address is no longer available. Ask the account owner or administrator to request another address.</p>
<?php elseif ($result === 'invalid'): ?>
    <p class="error" data-toast="error">This email-change link is invalid or has expired.</p>
<?php else: ?>
    <p>Confirm <strong><?= \Inklet\Core\Security::e($email) ?></strong> as the new email address for your Inklet account.</p>
    <form method="post" action="/confirm-email-change">
        <input type="hidden" name="_csrf" value="<?= \Inklet\Core\Security::csrf() ?>">
        <input type="hidden" name="token" value="<?= \Inklet\Core\Security::e($token) ?>">
        <button>Confirm new email address</button>
    </form>
<?php endif; ?>
