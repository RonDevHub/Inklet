<?php
declare(strict_types=1);
?>
<h1>Setting up Inklet</h1>
<p>Create the first administrator account and your blog. This setup is only possible once.</p>
<?php if(!empty($error)): ?><p class="error" data-toast="error"><?= \Inklet\Core\Security::e($error) ?></p><?php endif; ?>
<?php if (!empty($setupTokenConfigured)): ?>
<form method="post" action="/setup">
<input type="hidden" name="_csrf" value="<?= \Inklet\Core\Security::csrf() ?>">
<label for="setup_token">One-time setup token</label>
<input id="setup_token" type="password" name="setup_token" required minlength="64" maxlength="64" pattern="[a-f0-9]{64}" autocomplete="off">
<label for="blog_name">Blogname</label>
<input id="blog_name" name="blog_name" required maxlength="120" autocomplete="organization">
<label for="username">Username</label>
<input id="username" name="username" required minlength="3" maxlength="30" pattern="[a-zA-Z0-9][a-zA-Z0-9._-]{2,29}" autocomplete="username">
<label for="email">Administrator email</label>
<input id="email" type="email" name="email" required maxlength="254" autocomplete="username">
<label for="password">Password (at least 12 characters)</label>
<input id="password" type="password" name="password" required minlength="12" autocomplete="new-password">
<label for="password_confirmation">Repeat password</label>
<input id="password_confirmation" type="password" name="password_confirmation" required minlength="12" autocomplete="new-password">
<button>Create administrator account</button>
</form>
<?php endif; ?>
