<?php
declare(strict_types=1);
?>
<h1>Account Settings</h1>
<?php require __DIR__ . '/settings_tabs.php'; ?>
<?php if (!empty($error)): ?><p class="error" data-toast="error"><?= \Inklet\Core\Security::e($error) ?></p><?php endif; ?>
<?php if (!empty($saved)): ?><p data-toast="success">Your settings have been saved.</p><?php endif; ?>
<?php if (!empty($blogDeleted)): ?><p class="success" data-toast="success">Your blog, posts, and associated uploads have been deleted. Your account is still active.</p><?php endif; ?>
<form method="post" action="/settings" class="settings-form">
    <input type="hidden" name="_csrf" value="<?= \Inklet\Core\Security::csrf() ?>">
    <section class="settings-card">
        <div class="settings-card__heading">
            <h2>Profile</h2>
            <p>Update the name and email address associated with your account.</p>
        </div>
        <div class="settings-field-grid">
            <div>
                <label for="username">Username</label>
                <input id="username" name="username" minlength="3" maxlength="30" pattern="[a-zA-Z0-9._-]+" required value="<?= \Inklet\Core\Security::e($account['username']) ?>">
            </div>
            <div>
                <label for="email">Email address</label>
                <input id="email" name="email" type="email" maxlength="254" required value="<?= \Inklet\Core\Security::e($account['email']) ?>">
            </div>
        </div>
        <?php if (!empty($pendingEmail)): ?>
            <p data-toast="info">Confirmation is pending for <?= \Inklet\Core\Security::e($pendingEmail) ?>. Your current address remains active until it is confirmed. Enter that address again to resend the confirmation.</p>
            <label class="toggle-option"><input class="toggle-switch" type="checkbox" name="cancel_pending_email" value="1"><span>Cancel this pending email change</span></label>
        <?php endif; ?>
    </section>
    <section class="settings-card">
        <div class="settings-card__heading">
            <h2>Password</h2>
            <p>Leave the new password fields blank to keep your current password.</p>
        </div>
        <div class="settings-field-grid">
            <div>
                <label for="new_password">New password</label>
                <input id="new_password" name="new_password" type="password" minlength="12" autocomplete="new-password">
            </div>
            <div>
                <label for="password_confirmation">Repeat new password</label>
                <input id="password_confirmation" name="password_confirmation" type="password" minlength="12" autocomplete="new-password">
            </div>
        </div>
        <label for="current_password">Current password for confirmation</label>
        <input id="current_password" name="current_password" type="password" required autocomplete="current-password">
    </section>
    <div class="settings-form-actions">
        <button>Save changes</button>
    </div>
</form>
<section class="settings-danger-zone" aria-labelledby="settings-danger-heading">
    <div class="settings-danger-zone__heading">
        <h2 id="settings-danger-heading">Danger zone</h2>
        <p>These actions permanently remove content and cannot be undone.</p>
    </div>
    <?php if ($blog): ?>
        <section class="destructive-actions settings-danger-card">
            <h3>Manage your blogs</h3>
            <p>Currently selected: <?= \Inklet\Core\Security::e($blog['title']) ?>. Manage all your blogs, switch between them, or create another one.</p>
            <a class="button" href="/settings/blogs">Manage blogs</a>
            <button type="button" class="danger-button" data-confirm-open="delete-blog-dialog" aria-haspopup="dialog" aria-controls="delete-blog-dialog">Delete blog</button>
        </section>
        <dialog class="confirm-dialog" id="delete-blog-dialog" aria-labelledby="delete-blog-title"<?= !empty($deleteBlogError) ? ' data-confirm-autoshow' : '' ?>>
            <form method="post" action="/settings/delete-blog">
                <input type="hidden" name="_csrf" value="<?= \Inklet\Core\Security::csrf() ?>">
                <input type="hidden" name="blog_id" value="<?= (int)$blog['id'] ?>">
                <h2 id="delete-blog-title">Permanently delete this blog?</h2>
                <p>This deletes <?= \Inklet\Core\Security::e($blog['title']) ?>, its posts, media, and Mastodon/Bluesky connections. Your account and other blogs will remain.</p>
                <?php if (!empty($deleteBlogError)): ?><p class="error" data-toast="error"><?= \Inklet\Core\Security::e($deleteBlogError) ?></p><?php endif; ?>
                <label for="delete-blog-password">Current password</label>
                <input id="delete-blog-password" name="current_password" type="password" required autocomplete="current-password">
                <label for="delete-blog-confirmation">Type <code>DELETE</code> to confirm</label>
                <input id="delete-blog-confirmation" name="delete_confirmation" required pattern="DELETE" title="Type DELETE exactly" autocomplete="off">
                <div class="confirm-dialog-actions">
                    <button class="danger-button">Delete blog and posts</button>
                    <button type="button" data-confirm-close>Cancel</button>
                </div>
            </form>
        </dialog>
    <?php endif; ?>
    <section class="destructive-actions settings-danger-card">
        <h3>Delete your account</h3>
        <p>This permanently deletes your user account, all blogs, posts, Mastodon/Bluesky connections, and associated uploads. You will be signed out and this cannot be undone.</p>
        <?php if (!empty($lastActiveAdministrator)): ?>
            <p class="error">The last active administrator cannot delete this account. Promote another active administrator first.</p>
        <?php else: ?>
            <button type="button" class="danger-button" data-confirm-open="delete-account-dialog" aria-haspopup="dialog" aria-controls="delete-account-dialog">Delete account and all blogs</button>
            <dialog class="confirm-dialog" id="delete-account-dialog" aria-labelledby="delete-account-title"<?= !empty($deleteAccountError) ? ' data-confirm-autoshow' : '' ?>>
                <form method="post" action="/settings/delete-account">
                    <input type="hidden" name="_csrf" value="<?= \Inklet\Core\Security::csrf() ?>">
                    <h2 id="delete-account-title">Permanently delete your account?</h2>
                    <p>Your account, all blogs, posts, settings, Mastodon/Bluesky connections, and associated uploads will be deleted permanently. This does not remove copies already published to Mastodon or Bluesky.</p>
                    <?php if (!empty($deleteAccountError)): ?><p class="error" data-toast="error"><?= \Inklet\Core\Security::e($deleteAccountError) ?></p><?php endif; ?>
                    <label for="delete-account-password">Current password</label>
                    <input id="delete-account-password" name="current_password" type="password" required autocomplete="current-password">
                    <label for="delete-account-confirmation">Type <code>DELETE ACCOUNT</code> to confirm</label>
                    <input id="delete-account-confirmation" name="delete_confirmation" required pattern="DELETE ACCOUNT" title="Type DELETE ACCOUNT exactly" autocomplete="off">
                    <div class="confirm-dialog-actions">
                        <button class="danger-button">Delete account and all blogs</button>
                        <button type="button" data-confirm-close>Cancel</button>
                    </div>
                </form>
            </dialog>
        <?php endif; ?>
    </section>
</section>
