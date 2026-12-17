<?php
declare(strict_types=1);
$adminErrors = [
    'last_admin' => 'The last active administrator cannot be locked, demoted, or deleted.',
    'self_change' => 'Your own administrator account cannot be locked, downgraded, or deleted here.',
    'invalid_user' => 'User data is invalid. Passwords must be at least 12 characters long.',
    'duplicate_user' => 'Email address or username has already been assigned.',
    'legal_text_too_long' => 'Legal page content must not exceed 30,000 characters per page.',
    'email_change_smtp_unavailable' => 'Configure SMTP before changing a user email address.',
    'email_change_unavailable' => 'That email address is already in use or awaiting confirmation.',
    'email_confirmation_failed' => 'The new email is pending, but its confirmation message could not be sent. Save the user again to retry.',
    'invalid_settings' => 'The service settings are invalid.',
    'custom_code_too_long' => 'CSS and additional code must not exceed the allowed length.',
    'invalid_smtp' => 'The SMTP settings are invalid.',
    'smtp_test_failed' => 'The test shipment failed. Check SMTP configuration and server logs.',
    'invalid_captcha' => 'The CAPTCHA settings are invalid.',
    'captcha_keys_required' => 'The endpoint and public and secret keys are required to enable this CAPTCHA provider.',
    'invalid_under_attack' => 'The Under Attack cookie lifetime is invalid.',
    'invalid_site_asset' => 'The image could not be saved. Check file type, size, and image dimensions.',
    'invalid_public_url' => 'The public page address must be a valid HTTPS address without a path (HTTP only for localhost).',
    'invalid_klipy_key' => 'The KLIPY API key is invalid. Check its length and remove any line breaks.',
    'invalid_csp_origins' => 'External script sources must be comma-separated HTTPS origins without paths, credentials, queries, or fragments.',
    'delete_confirmation' => 'Type DELETE exactly to confirm permanently deleting this user and their blogs.',
];
$singleMode = ($settings['mode'] ?? 'single') === 'single';
?>
<h1>Administration</h1>
<p class="settings-intro">Manage the service, accounts, delivery, and security from one place.</p>
<p><a class="button" href="/admin/community">Community workspace</a></p>
<?php if (!empty($error) && isset($adminErrors[$error])): ?><p class="error" data-toast="error"><?= \Inklet\Core\Security::e($adminErrors[$error]) ?></p><?php endif; ?>
<?php if (($_GET['saved'] ?? '') === '1'): ?><p data-toast="success">Changes saved.</p><?php endif; ?>
<?php if (($_GET['smtp_saved'] ?? '') === '1'): ?><p data-toast="success">SMTP settings saved.</p><?php endif; ?>
<?php if (($_GET['smtp_test'] ?? '') === 'sent'): ?><p data-toast="success">Test email sent successfully.</p><?php endif; ?>
<?php if (($_GET['captcha_saved'] ?? '') === '1'): ?><p data-toast="success">Bot protection settings saved.</p><?php endif; ?>

<div class="admin-tabs settings-tabs" role="tablist" aria-label="Administrationsbereiche">
    <button type="button" role="tab" id="tab-general" aria-controls="panel-general" aria-selected="true" data-tab="panel-general">General</button>
    <button type="button" role="tab" id="tab-registration" aria-controls="panel-registration" aria-selected="false" data-tab="panel-registration">Registration</button>
    <button type="button" role="tab" id="tab-design" aria-controls="panel-design" aria-selected="false" data-tab="panel-design">Design &amp; Code</button>
    <button type="button" role="tab" id="tab-email" aria-controls="panel-email" aria-selected="false" data-tab="panel-email">E-Mail</button>
    <button type="button" role="tab" id="tab-captcha" aria-controls="panel-captcha" aria-selected="false" data-tab="panel-captcha">Bot protection</button>
    <button type="button" role="tab" id="tab-users" aria-controls="panel-users" aria-selected="false" data-tab="panel-users">Users</button>
</div>

<form method="post" action="/admin/settings" enctype="multipart/form-data">
    <input type="hidden" name="_csrf" value="<?= \Inklet\Core\Security::csrf() ?>">
    <section class="admin-tab-panel settings-panel" id="panel-general" role="tabpanel" aria-labelledby="tab-general">
        <h2>General Settings</h2>
        <section class="admin-settings-group">
        <h3>Site identity</h3>
        <label for="service_name">Service-Name</label>
        <input id="service_name" name="service_name" maxlength="120" value="<?= \Inklet\Core\Security::e($settings['service_name'] ?? 'Inklet') ?>">
        <label for="public_url">Public page address (HTTPS)</label>
        <input id="public_url" name="public_url" type="url" maxlength="500" placeholder="https://blog.example.org" value="<?= \Inklet\Core\Security::e($settings['public_url'] ?? (string)\Inklet\Core\App::config('url')) ?>">
        <small>The external address without a path; it is used, among other things, for blog links, emails, feeds, and Mastodon OAuth. For local tests, HTTP is allowed on localhost.</small>
        <h3>Legal pages</h3>
        <p>Leave a page blank to keep it unpublished. Content supports sanitized Markdown.</p>
        <label for="legal_privacy">Privacy policy</label>
        <textarea id="legal_privacy" name="legal_privacy" maxlength="30000" rows="8"><?= \Inklet\Core\Security::e($settings['legal_privacy'] ?? '') ?></textarea>
        <label for="legal_imprint">Imprint</label>
        <textarea id="legal_imprint" name="legal_imprint" maxlength="30000" rows="8"><?= \Inklet\Core\Security::e($settings['legal_imprint'] ?? '') ?></textarea>
        <label for="blogging_rules">Blogging rules (required for registration when provided)</label>
        <textarea id="blogging_rules" name="blogging_rules" maxlength="30000" rows="8"><?= \Inklet\Core\Security::e($settings['blogging_rules'] ?? '') ?></textarea>
        </section>
        <section class="admin-settings-group">
        <h3>GIF search in the editor</h3>
        <p>Save a KLIPY API key to enable GIF and sticker search in the editor. The key is encrypted at rest and sent directly from the editor browser to KLIPY, so it is visible to signed-in editors.</p>
        <label for="klipy_api_key">KLIPY API key <?= $klipyConfigured ? '(configured; leave blank to keep)' : '' ?></label>
        <input id="klipy_api_key" name="klipy_api_key" type="password" maxlength="512" autocomplete="new-password">
        <?php if ($klipyConfigured): ?>
            <label class="toggle-option"><input class="toggle-switch" type="checkbox" name="clear_klipy_api_key" value="1"><span>Clear saved KLIPY API key when saving</span></label>
        <?php endif; ?>
        </section>
        <section class="admin-settings-group">
        <h3>Account access and limits</h3>
        <label for="blocked_domains">Blocked email domains (comma-separated)</label>
        <input id="blocked_domains" name="blocked_domains" maxlength="20000" value="<?= \Inklet\Core\Security::e($settings['blocked_domains'] ?? '') ?>">
        <label for="login_attempts">Failed attempts up to suspension</label>
        <input id="login_attempts" name="login_attempts" type="number" min="1" max="100" value="<?= \Inklet\Core\Security::e($settings['login_attempts'] ?? '5') ?>">
        <label for="login_lock_minutes">Block time in minutes</label>
        <input id="login_lock_minutes" name="login_lock_minutes" type="number" min="1" max="1440" value="<?= \Inklet\Core\Security::e($settings['login_lock_minutes'] ?? '15') ?>">
        <label for="blogs_per_user_limit">Maximum blogs per account (1 disables additional blogs)</label>
        <input id="blogs_per_user_limit" name="blogs_per_user_limit" type="number" min="1" max="20" value="<?= \Inklet\Core\Security::e($settings['blogs_per_user_limit'] ?? '1') ?>">
        <label for="mastodon_account_limit">Maximum Mastodon accounts per blog</label>
        <input id="mastodon_account_limit" name="mastodon_account_limit" type="number" min="1" max="20" value="<?= \Inklet\Core\Security::e($settings['mastodon_account_limit'] ?? '3') ?>">
        <small>This limit applies separately to each blog.</small>
        <label for="bluesky_account_limit">Maximum Bluesky accounts per blog</label>
        <input id="bluesky_account_limit" name="bluesky_account_limit" type="number" min="1" max="20" value="<?= \Inklet\Core\Security::e($settings['bluesky_account_limit'] ?? '3') ?>">
        <small>This limit applies separately to each blog.</small>
        <label for="blog_signature_max_length">Maximum blog signature length (characters)</label>
        <input id="blog_signature_max_length" name="blog_signature_max_length" type="number" min="2001" max="100000" value="<?= \Inklet\Core\Security::e($settings['blog_signature_max_length'] ?? '10000') ?>">
        </section>
        <section class="admin-settings-group">
        <h3>External Cronjob</h3>
        <label for="cron_url">Secret cron link</label>
        <input id="cron_url" type="text" readonly value="<?= \Inklet\Core\Security::e($cronUrl) ?>">
        <small>This link triggers maintenance. Treat it like a password and share it only with trusted cron providers over HTTPS.</small>
        <h4>Last five runs (UTC)</h4>
        <?php if ($cronCalls === []): ?><p>No views yet.</p><?php else: ?>
            <ul>
                <?php foreach ($cronCalls as $call): ?>
                    <li><?= \Inklet\Core\Security::e(gmdate('d.m.Y H:i:s', (int)$call['called_at'])) ?> -
                        <?= $call['status'] === 'success' ? 'Success: Mastodon posts sent: ' . (int)$call['mastodon_sent'] : 'Failed: see the server log for details.' ?></li>
                <?php endforeach; ?>
            </ul>
        <?php endif; ?>
        </section>
        <div class="settings-form-actions"><button type="submit">Save settings</button></div>
    </section>

    <section class="admin-tab-panel settings-panel" id="panel-registration" role="tabpanel" aria-labelledby="tab-registration" hidden>
        <h2>Registration and Accounts</h2>
        <section class="admin-settings-group">
        <h3>Registration options</h3>
        <label for="mode">Operating modes</label>
        <select id="mode" name="mode">
            <option value="single" <?= $singleMode ? 'selected' : '' ?>>Single-user</option>
            <option value="multi" <?= !$singleMode ? 'selected' : '' ?>>Multi-user</option>
        </select>
        <p>Registration options are disabled on a single basis and are disabled when saving.</p>
        <?php foreach ([
            'registration_enabled' => 'Allow registrations',
            'approval_required' => 'Manually unlock new accounts',
            'notify_admin_pending' => 'Notify admin of pending accounts',
        ] as $key => $label): ?>
            <label class="toggle-option <?= $singleMode ? 'admin-disabled' : '' ?>" data-multi-only>
                <input class="toggle-switch" type="checkbox" name="<?= \Inklet\Core\Security::e($key) ?>" value="1"
                    <?= ($settings[$key] ?? '0') === '1' ? 'checked' : '' ?> <?= $singleMode ? 'disabled' : '' ?>>
                <span><?= \Inklet\Core\Security::e($label) ?></span>
            </label>
        <?php endforeach; ?>
        <label for="confirmation_hours">Confirmation period in hours (0 = off)</label>
        <input id="confirmation_hours" name="confirmation_hours" type="number" min="0" max="720" value="<?= \Inklet\Core\Security::e($settings['confirmation_hours'] ?? '48') ?>">
        <div class="settings-form-actions"><button type="submit">Save settings</button></div>
        </section>
    </section>

    <section class="admin-tab-panel settings-panel" id="panel-design" role="tabpanel" aria-labelledby="tab-design" hidden>
        <h2>Administrator design and code</h2>
        <p>Reserved for trusted administrators only: additional code can be executed on all pages.</p>
        <section class="admin-settings-group">
        <h3>Global Media</h3>
        <?php foreach (['logo' => 'Globales Logo', 'og_image' => 'Standard-Open-Graph-Bild'] as $kind => $label): ?>
            <?php if (!empty($siteAssets[$kind]['filename'])): ?>
                <div class="settings-image-preview">
                    <input class="settings-image-delete-input" type="checkbox" id="remove_site_<?= \Inklet\Core\Security::e($kind) ?>" name="remove_site_<?= \Inklet\Core\Security::e($kind) ?>" value="1">
                    <img class="image-reveal" data-image-reveal src="/media/<?= \Inklet\Core\Security::e($siteAssets[$kind]['filename']) ?>" alt="<?= \Inklet\Core\Security::e($label) ?>" width="<?= max(1, (int)($siteAssets[$kind]['width'] ?? 1)) ?>" height="<?= max(1, (int)($siteAssets[$kind]['height'] ?? 1)) ?>" decoding="async" style="max-width:16rem;max-height:8rem">
                    <label class="settings-image-delete-badge" for="remove_site_<?= \Inklet\Core\Security::e($kind) ?>" title="Remove image when saving">
                        <svg aria-hidden="true" viewBox="0 0 448 512"><path fill="currentColor" d="M166.2-16c-13.3 0-25.3 8.3-30 20.8L120 48 24 48C10.7 48 0 58.7 0 72S10.7 96 24 96l400 0c13.3 0 24-10.7 24-24S437.3 48 424 48l-96 0-16.2-43.2C307.1-7.7 295.2-16 281.8-16L166.2-16zM32 144l0 304c0 35.3 28.7 64 64 64l256 0c35.3 0 64-28.7 64-64l0-304-48 0 0 304c0 8.8-7.2 16-16 16L96 464c-8.8 0-16-7.2-16-16l0-304-48 0zm160 72c0-13.3-10.7-24-24-24s-24 10.7-24 24l0 176c0 13.3 10.7 24 24 24s24-10.7 24-24l0-176zm112 0c0-13.3-10.7-24-24-24s-24 10.7-24 24l0 176c0 13.3 10.7 24 24 24s24-10.7 24-24l0-176z"/></svg>
                        <span class="sr-only">Remove <?= \Inklet\Core\Security::e(mb_strtolower($label)) ?> when saving</span>
                    </label>
                    <span class="settings-image-remove-status" aria-live="polite">Marked for removal when saving</span>
                </div>
            <?php endif; ?>
            <label for="site_<?= \Inklet\Core\Security::e($kind) ?>"><?= \Inklet\Core\Security::e($label) ?> (JPEG, PNG, WebP or GIF; max. 5 MB)</label>
            <input id="site_<?= \Inklet\Core\Security::e($kind) ?>" name="site_<?= \Inklet\Core\Security::e($kind) ?>" type="file" accept="image/jpeg,image/png,image/webp,image/gif">
        <?php endforeach; ?><br>
        </section>
        <section class="admin-settings-group">
        <h3>Custom code</h3>
        <label for="admin_css">Additional CSS</label>
        <textarea id="admin_css" name="admin_css" maxlength="10000"><?= \Inklet\Core\Security::e($settings['admin_css'] ?? '') ?></textarea>
        <label for="admin_head_code">HTML-Code Head</label>
        <textarea id="admin_head_code" name="admin_head_code" maxlength="10000"><?= \Inklet\Core\Security::e($settings['admin_head_code'] ?? '') ?></textarea>
        <label for="admin_script_origins">External script and connection origins (comma-separated)</label>
        <input id="admin_script_origins" name="admin_script_origins" type="text" maxlength="2000" placeholder="https://pixel.org, https://analytics.example.org" value="<?= \Inklet\Core\Security::e($settings['admin_script_origins'] ?? '') ?>">
        <small>These HTTPS origins are allowed for scripts and their network requests in the Content Security Policy. Enter origins only, without paths (for example, omit <code>/metrics</code>). Only add services you trust; their scripts can run on every page.</small>
        <label for="admin_footer_code">HTML code before the end of the page</label>
        <textarea id="admin_footer_code" name="admin_footer_code" maxlength="10000"><?= \Inklet\Core\Security::e($settings['admin_footer_code'] ?? '') ?></textarea>
        <div class="settings-form-actions"><button type="submit">Save settings</button></div>
        </section>
    </section>
    
</form>

<section class="admin-tab-panel settings-panel" id="panel-email" role="tabpanel" aria-labelledby="tab-email" hidden>
    <h2>SMTP Shipping</h2>
    <p class="settings-status <?= $smtp['configured'] ? 'settings-status--ready' : 'settings-status--pending' ?>">
        <span aria-hidden="true"><?= $smtp['configured'] ? '✓' : '!' ?></span>
        <?= $smtp['configured'] ? 'SMTP is configured' : 'SMTP is not configured' ?>
    </p>
    <section class="admin-settings-group">
    <h3>Connection details</h3>
    <form method="post" action="/admin/smtp">
        <input type="hidden" name="_csrf" value="<?= \Inklet\Core\Security::csrf() ?>">
        <label for="smtp_host">SMTP-Host</label><input id="smtp_host" name="host" maxlength="255" required value="<?= \Inklet\Core\Security::e($smtp['host']) ?>">
        <label for="smtp_port">Port</label><input id="smtp_port" type="number" name="port" min="1" max="65535" required value="<?= \Inklet\Core\Security::e((string)$smtp['port']) ?>">
        <label for="smtp_encryption">Encryption</label>
        <select id="smtp_encryption" name="encryption">
            <?php foreach (['starttls' => 'STARTTLS', 'ssl' => 'SSL/TLS', 'none' => 'None (only trusted networks)'] as $value => $label): ?>
                <option value="<?= $value ?>" <?= $smtp['encryption'] === $value ? 'selected' : '' ?>><?= $label ?></option>
            <?php endforeach; ?>
        </select>
        <label for="smtp_username">SMTP username (optional)</label><input id="smtp_username" name="username" maxlength="255" value="<?= \Inklet\Core\Security::e($smtp['username']) ?>">
        <label for="smtp_password">SMTP-Password <?= $smtp['has_password'] ? '(saved; leave blank to keep)' : '' ?></label>
        <input id="smtp_password" type="password" name="password" maxlength="4096" autocomplete="new-password">
        <?php if ($smtp['has_password']): ?><label class="toggle-option"><input class="toggle-switch" type="checkbox" name="clear_smtp_password" value="1"><span>Delete saved password when saving</span></label><?php endif; ?>
        <label for="smtp_sender_name">Sender name</label><input id="smtp_sender_name" name="sender_name" maxlength="190" value="<?= \Inklet\Core\Security::e($smtp['sender_name']) ?>">
        <label for="smtp_sender_email">Sender-E-Mail</label><input id="smtp_sender_email" name="sender_email" type="email" required value="<?= \Inklet\Core\Security::e($smtp['sender_email']) ?>">
        <label for="smtp_reply_to">Reply address (optional)</label><input id="smtp_reply_to" name="reply_to" type="email" value="<?= \Inklet\Core\Security::e($smtp['reply_to']) ?>">
        <button>Save SMTP</button>
    </form>
    </section>
    <div class="settings-secondary-action">
    <form method="post" action="/admin/smtp/test">
        <input type="hidden" name="_csrf" value="<?= \Inklet\Core\Security::csrf() ?>">
        <button>Send test email to my admin account</button>
    </form>
    </div>
</section>

<section class="admin-tab-panel settings-panel" id="panel-captcha" role="tabpanel" aria-labelledby="tab-captcha" hidden>
    <h2>Server-side bot protection</h2>
    <p>"No CAPTCHA" only uses the existing rate cap. The arithmetic challenge is self-hosted but simpler than a specialized provider. Cap is a self-hosted CAPTCHA option; enable “Serve widget files from this server” in your Cap instance to serve its widget and WebAssembly files locally. <a href="https://trycap.dev/de/" rel="noopener noreferrer" target="_blank">Learn more about Cap</a>. Provider secrets are stored encrypted.</p>
    <section class="admin-settings-group">
    <h3>Challenge provider</h3>
    <form method="post" action="/admin/captcha">
        <input type="hidden" name="_csrf" value="<?= \Inklet\Core\Security::csrf() ?>">
        <label for="captcha_provider">Provider</label>
        <select id="captcha_provider" name="provider">
            <?php foreach (['none' => 'No CAPTCHA (rate cap only)', 'self_hosted' => 'Self-hosted calculation CAPTCHA', 'cap' => 'Cap (self-hosted)', 'turnstile' => 'Cloudflare Turnstile', 'hcaptcha' => 'hCaptcha'] as $value => $label): ?>
                <option value="<?= $value ?>" <?= $captcha['provider'] === $value ? 'selected' : '' ?>><?= $label ?></option>
            <?php endforeach; ?>
        </select>
        <label for="captcha_cap_endpoint">Cap server endpoint</label>
        <input id="captcha_cap_endpoint" name="cap_endpoint" type="url" maxlength="1000" placeholder="https://cap.example.com" value="<?= \Inklet\Core\Security::e($captcha['cap_endpoint']) ?>">
        <small>Enter the HTTPS base URL of your Cap instance. Create a site key and secret in its dashboard; only your server verifies challenge tokens.</small>
        <label for="captcha_site_key">Public site key</label><input id="captcha_site_key" name="site_key" maxlength="512" value="<?= \Inklet\Core\Security::e($captcha['site_key']) ?>">
        <label for="captcha_secret">Secret Key <?= $captcha['has_secret'] ? '(saved; leave blank to keep it)' : '' ?></label>
        <input id="captcha_secret" type="password" name="secret" maxlength="4096" autocomplete="new-password">
        <?php if ($captcha['has_secret']): ?><label class="toggle-option"><input class="toggle-switch" type="checkbox" name="clear_captcha_secret" value="1"><span>Delete stored key when saving</span></label><?php endif; ?>
        <label class="toggle-option"><input class="toggle-switch" type="checkbox" name="login_enabled" value="1" <?= $captcha['login_enabled'] ? 'checked' : '' ?>><span>Protect sign-in</span></label>
        <label class="toggle-option"><input class="toggle-switch" type="checkbox" name="registration_enabled" value="1" <?= $captcha['registration_enabled'] ? 'checked' : '' ?>><span>Protect registration</span></label>
        <h3>Under Attack mode</h3>
        <label class="toggle-option <?= $captcha['can_enable_under_attack'] ? '' : 'admin-disabled' ?>">
            <input class="toggle-switch" type="checkbox" name="under_attack_enabled" value="1"
                <?= $captcha['under_attack_enabled'] ? 'checked' : '' ?>
                <?= $captcha['can_enable_under_attack'] ? '' : 'disabled' ?>>
            <span>Enable Under Attack mode</span>
        </label>
        <label for="under_attack_cookie_hours" class="<?= $captcha['can_enable_under_attack'] ? '' : 'admin-disabled' ?>">Keep visitors verified for</label>
        <select id="under_attack_cookie_hours" name="under_attack_cookie_hours" <?= $captcha['can_enable_under_attack'] ? '' : 'disabled' ?>>
            <?php foreach ([1 => '1 hour', 6 => '6 hours', 12 => '12 hours', 24 => '24 hours (default)', 48 => '2 days', 72 => '3 days', 168 => '7 days'] as $hours => $label): ?>
                <option value="<?= $hours ?>" <?= $captcha['under_attack_cookie_hours'] === $hours ? 'selected' : '' ?>><?= $label ?></option>
            <?php endforeach; ?>
        </select>
        <small>When enabled, protected pages show only a CAPTCHA until it is solved. Static assets, scheduled maintenance, and RSS/Atom feeds remain available. A signed HttpOnly cookie prevents repeat challenges until it expires. Choose a provider and configure its required keys to enable this option.</small>
        <p><button>Save bot protection</button></p>
    </form>
    <p><a class="button" href="/admin/captcha/test">Test stored CAPTCHA service</a></p>
    </section>
</section>

<section class="admin-tab-panel settings-panel" id="panel-users" role="tabpanel" aria-labelledby="tab-users" hidden>
    <h2>Create user account</h2>
    <section class="admin-settings-group">
    <h3>Account details</h3>
    <form method="post" action="/admin/user/create">
        <input type="hidden" name="_csrf" value="<?= \Inklet\Core\Security::csrf() ?>">
        <label for="new_username">Username</label><input id="new_username" name="username" minlength="3" maxlength="30" required>
        <label for="new_email">E-Mail</label><input id="new_email" type="email" name="email" maxlength="254" required>
        <label for="new_blog_name">Blogname</label><input id="new_blog_name" name="blog_name" maxlength="120" required>
        <label for="new_password">Start password (minimum 12 characters)</label><input id="new_password" type="password" name="password" minlength="12" required autocomplete="new-password">
        <label for="new_status">Status</label>
        <select id="new_status" name="status"><option value="active">Aktiv</option><option value="pending">Waiting</option><option value="suspended">Blocked</option></select>
        <label class="toggle-option"><input class="toggle-switch" type="checkbox" name="is_admin" value="1"><span>Administrator rights</span></label>
        <button>Create user</button>
    </form>
    </section>

    <h2>Manage users</h2>
    <?php foreach ($users as $user): ?>
        <details class="admin-user-card">
            <summary><?= \Inklet\Core\Security::e($user['username'] ?? '') ?> · <?= \Inklet\Core\Security::e($user['email']) ?> · <?= \Inklet\Core\Security::e($user['status']) ?><?= (int)$user['is_admin'] === 1 ? ' · Administrator' : '' ?></summary>
            <p>Blog: <?= \Inklet\Core\Security::e($user['blog_title'] ?? 'Kein Blog') ?><?= (int)($user['blog_count'] ?? 0) > 1 ? ' · ' . (int)$user['blog_count'] . ' blogs total' : '' ?> · Registered: <?= date('d.m.Y', (int)$user['created_at']) ?> · Last log in: <?= $user['last_login_at'] ? date('d.m.Y', (int)$user['last_login_at']) : 'nie' ?></p>
            <form method="post" action="/admin/user/<?= (int)$user['id'] ?>">
                <input type="hidden" name="_csrf" value="<?= \Inklet\Core\Security::csrf() ?>">
                <input type="hidden" name="action" value="update">
                <label for="user_email_<?= (int)$user['id'] ?>">E-Mail</label>
                <input id="user_email_<?= (int)$user['id'] ?>" type="email" name="email" value="<?= \Inklet\Core\Security::e($user['email']) ?>" required>
                <?php if (!empty($user['pending_email'])): ?>
                    <small>Pending confirmation: <?= \Inklet\Core\Security::e($user['pending_email']) ?>. The current address remains active. Re-enter the pending address to resend.</small>
                    <label class="toggle-option"><input class="toggle-switch" type="checkbox" name="cancel_pending_email" value="1"><span>Cancel pending email change</span></label>
                <?php endif; ?>
                <label for="user_name_<?= (int)$user['id'] ?>">Username</label>
                <input id="user_name_<?= (int)$user['id'] ?>" name="username" value="<?= \Inklet\Core\Security::e($user['username'] ?? '') ?>" required>
                <label for="user_status_<?= (int)$user['id'] ?>">Status</label>
                <select id="user_status_<?= (int)$user['id'] ?>" name="status">
                    <?php foreach (['active' => 'Aktiv', 'pending' => 'Pending', 'suspended' => 'Blocked'] as $value => $label): ?>
                        <option value="<?= $value ?>" <?= $user['status'] === $value ? 'selected' : '' ?>><?= $label ?></option>
                    <?php endforeach; ?>
                </select>
                <label class="toggle-option"><input class="toggle-switch" type="checkbox" name="is_admin" value="1" <?= (int)$user['is_admin'] === 1 ? 'checked' : '' ?> <?= (int)$user['id'] === $currentUserId ? 'disabled' : '' ?>><span>Administrator</span></label>
                <?php if ((int)$user['id'] === $currentUserId): ?><input type="hidden" name="is_admin" value="1"><?php endif; ?>
                <label for="user_password_<?= (int)$user['id'] ?>">New password (leave blank to keep it)</label>
                <input id="user_password_<?= (int)$user['id'] ?>" type="password" name="password" minlength="12" autocomplete="new-password">
                <button>Save user data</button>
            </form>
            <?php if ((int)$user['id'] !== $currentUserId): ?>
                <button type="button" class="danger-button" data-confirm-open="delete-user-dialog-<?= (int)$user['id'] ?>" aria-haspopup="dialog" aria-controls="delete-user-dialog-<?= (int)$user['id'] ?>">Delete account</button>
                <dialog class="confirm-dialog" id="delete-user-dialog-<?= (int)$user['id'] ?>" aria-labelledby="delete-user-title-<?= (int)$user['id'] ?>">
                    <form method="post" action="/admin/user/<?= (int)$user['id'] ?>">
                        <input type="hidden" name="_csrf" value="<?= \Inklet\Core\Security::csrf() ?>">
                        <input type="hidden" name="action" value="delete">
                        <h2 id="delete-user-title-<?= (int)$user['id'] ?>">Delete this user?</h2>
                        <p>This permanently deletes <?= \Inklet\Core\Security::e($user['username'] ?? $user['email']) ?>, all their blogs, posts, Mastodon/Bluesky connections, and associated uploads. This cannot be undone.</p>
                        <label for="delete-user-confirmation-<?= (int)$user['id'] ?>">Type <code>DELETE</code> to confirm</label>
                        <input id="delete-user-confirmation-<?= (int)$user['id'] ?>" name="delete_confirmation" required pattern="DELETE" title="Type DELETE exactly" autocomplete="off">
                        <div class="confirm-dialog-actions">
                            <button class="danger-button">Delete user and blog</button>
                            <button type="button" data-confirm-close>Cancel</button>
                        </div>
                    </form>
                </dialog>
            <?php endif; ?>
        </details>
    <?php endforeach; ?>
</section>
