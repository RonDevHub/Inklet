<?php
declare(strict_types=1);
?>
<h1>Resend confirmation email</h1>
<p>Enter the email address used during registration. The answer does not reveal whether an account exists for this.</p>
<form method="post" action="/resend-confirmation">
    <input type="hidden" name="_csrf" value="<?= \Inklet\Core\Security::csrf() ?>">
    <label for="email">Email address</label><input id="email" type="email" name="email" required maxlength="254">
    <button>Resend email</button>
</form>
