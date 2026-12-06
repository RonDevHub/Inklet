<?php
declare(strict_types=1);
?>
<h1>Reset password</h1>
<p>If an active account exists at the address, we will send a one-time link.</p>
<form method="post" action="/forgot-password">
    <input type="hidden" name="_csrf" value="<?= \Inklet\Core\Security::csrf() ?>">
    <label for="email">Email address</label><input id="email" type="email" name="email" required maxlength="254">
    <button>Request link</button>
</form>
