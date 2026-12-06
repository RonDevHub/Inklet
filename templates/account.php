<?php
declare(strict_types=1);
?>
<h1>Account Settings</h1>
<?php if (!empty($error)): ?><p class="error"><?= \Inklet\Core\Security::e($error) ?></p><?php endif; ?>
<?php if (!empty($saved)): ?><p>Your settings have been saved.</p><?php endif; ?>
<form method="post" action="/settings">
    <input type="hidden" name="_csrf" value="<?= \Inklet\Core\Security::csrf() ?>">
    <label for="username">Username</label>
    <input id="username" name="username" minlength="3" maxlength="30" pattern="[a-zA-Z0-9._-]+" required value="<?= \Inklet\Core\Security::e($account['username']) ?>">
    <label for="email">Email address</label>
    <input id="email" name="email" type="email" maxlength="254" required value="<?= \Inklet\Core\Security::e($account['email']) ?>">
    <h2>Change password (optional)</h2>
    <label for="new_password">New password</label>
    <input id="new_password" name="new_password" type="password" minlength="12" autocomplete="new-password">
    <label for="password_confirmation">Retry new password</label>
    <input id="password_confirmation" name="password_confirmation" type="password" minlength="12" autocomplete="new-password">
    <label for="current_password">Current password for confirmation</label>
    <input id="current_password" name="current_password" type="password" required autocomplete="current-password">
    <button>Save changes</button>
</form>
<?php if ($blog): ?>
    <h2>Blog-Design</h2>
    <p>Manage blog titles, color schemes, and images.</p>
    <p><a class="button" href="/settings/blog">Manage blog design</a></p>
    <h2>Mastodon</h2>
    <p>Connect your blog to your Mastodon account to publish posts automatically or manually.</p>
    <p><a class="button" href="/settings/mastodon">Manage Mastodon connection</a></p>
<?php endif; ?>
