<?php
declare(strict_types=1);
$adminErrors = [
    'last_admin' => 'Der letzte aktive Administrator kann nicht gesperrt, herabgestuft oder gelöscht werden.',
    'self_change' => 'Das eigene Administratorkonto kann hier nicht gesperrt, herabgestuft oder gelöscht werden.',
    'invalid_user' => 'Die Benutzerdaten sind ungültig. Passwörter müssen mindestens 12 Zeichen lang sein.',
    'duplicate_user' => 'E-Mail-Adresse oder Benutzername sind bereits vergeben.',
    'invalid_settings' => 'Die Service-Einstellungen sind ungültig.',
    'custom_code_too_long' => 'CSS und Zusatzcode dürfen die zulässige Länge nicht überschreiten.',
    'invalid_smtp' => 'Die SMTP-Einstellungen sind ungültig.',
    'smtp_test_failed' => 'Der Testversand ist fehlgeschlagen. Prüfe SMTP-Konfiguration und Serverlogs.',
    'invalid_captcha' => 'Die CAPTCHA-Einstellungen sind ungültig.',
    'captcha_keys_required' => 'Für aktivierten CAPTCHA-Schutz sind öffentlicher und geheimer Schlüssel erforderlich.',
    'invalid_site_asset' => 'Das Bild konnte nicht gespeichert werden. Prüfe Dateityp, Größe und Bildabmessungen.',
    'invalid_public_url' => 'Die öffentliche Seitenadresse muss eine gültige HTTPS-Adresse ohne Pfad sein (HTTP nur für localhost).',
];
$singleMode = ($settings['mode'] ?? 'single') === 'single';
?>
<h1>Administration</h1>
<?php if (!empty($error) && isset($adminErrors[$error])): ?><p class="error"><?= \Inklet\Core\Security::e($adminErrors[$error]) ?></p><?php endif; ?>
<?php if (($_GET['saved'] ?? '') === '1'): ?><p>Änderungen gespeichert.</p><?php endif; ?>
<?php if (($_GET['smtp_saved'] ?? '') === '1'): ?><p>SMTP-Einstellungen gespeichert.</p><?php endif; ?>
<?php if (($_GET['smtp_test'] ?? '') === 'sent'): ?><p>Test-E-Mail erfolgreich versendet.</p><?php endif; ?>
<?php if (($_GET['captcha_saved'] ?? '') === '1'): ?><p>Bot-Schutz-Einstellungen gespeichert.</p><?php endif; ?>

<div class="admin-tabs" role="tablist" aria-label="Administrationsbereiche">
    <button type="button" role="tab" id="tab-general" aria-controls="panel-general" aria-selected="true" data-tab="panel-general">Allgemein</button>
    <button type="button" role="tab" id="tab-registration" aria-controls="panel-registration" aria-selected="false" data-tab="panel-registration">Registrierung</button>
    <button type="button" role="tab" id="tab-design" aria-controls="panel-design" aria-selected="false" data-tab="panel-design">Design &amp; Code</button>
    <button type="button" role="tab" id="tab-email" aria-controls="panel-email" aria-selected="false" data-tab="panel-email">E-Mail</button>
    <button type="button" role="tab" id="tab-captcha" aria-controls="panel-captcha" aria-selected="false" data-tab="panel-captcha">Bot-Schutz</button>
    <button type="button" role="tab" id="tab-users" aria-controls="panel-users" aria-selected="false" data-tab="panel-users">Benutzer</button>
</div>

<form method="post" action="/admin/settings" enctype="multipart/form-data">
    <input type="hidden" name="_csrf" value="<?= \Inklet\Core\Security::csrf() ?>">
    <section class="admin-tab-panel" id="panel-general" role="tabpanel" aria-labelledby="tab-general">
        <h2>Allgemeine Einstellungen</h2>
        <label for="service_name">Service-Name</label>
        <input id="service_name" name="service_name" maxlength="120" value="<?= \Inklet\Core\Security::e($settings['service_name'] ?? 'Inklet') ?>">
        <label for="public_url">Öffentliche Seitenadresse (HTTPS)</label>
        <input id="public_url" name="public_url" type="url" maxlength="500" placeholder="https://blog.example.org" value="<?= \Inklet\Core\Security::e($settings['public_url'] ?? (string)\Inklet\Core\App::config('url')) ?>">
        <small>Die externe Adresse ohne Pfad; sie wird unter anderem für Bloglinks, E-Mails, Feeds und Mastodon-OAuth verwendet. Für lokale Tests ist HTTP auf localhost erlaubt.</small>
        <label for="blocked_domains">Gesperrte E-Mail-Domains (kommagetrennt)</label>
        <input id="blocked_domains" name="blocked_domains" maxlength="2000" value="<?= \Inklet\Core\Security::e($settings['blocked_domains'] ?? '') ?>">
        <label for="login_attempts">Fehlversuche bis zur Sperre</label>
        <input id="login_attempts" name="login_attempts" type="number" min="1" max="100" value="<?= \Inklet\Core\Security::e($settings['login_attempts'] ?? '5') ?>">
        <label for="login_lock_minutes">Sperrzeit in Minuten</label>
        <input id="login_lock_minutes" name="login_lock_minutes" type="number" min="1" max="1440" value="<?= \Inklet\Core\Security::e($settings['login_lock_minutes'] ?? '15') ?>">
        <label for="mastodon_account_limit">Maximale Mastodon-Konten je Benutzer</label>
        <input id="mastodon_account_limit" name="mastodon_account_limit" type="number" min="1" max="20" value="<?= \Inklet\Core\Security::e($settings['mastodon_account_limit'] ?? '3') ?>">
    </section>

    <section class="admin-tab-panel" id="panel-registration" role="tabpanel" aria-labelledby="tab-registration" hidden>
        <h2>Registrierung und Konten</h2>
        <label for="mode">Betriebsart</label>
        <select id="mode" name="mode">
            <option value="single" <?= $singleMode ? 'selected' : '' ?>>Einzelbetrieb</option>
            <option value="multi" <?= !$singleMode ? 'selected' : '' ?>>Mehrbenutzerbetrieb</option>
        </select>
        <p>Registrierungsoptionen sind im Einzelbetrieb deaktiviert und werden beim Speichern ausgeschaltet.</p>
        <?php foreach ([
            'registration_enabled' => 'Registrierungen erlauben',
            'approval_required' => 'Neue Konten manuell freischalten',
            'notify_admin_pending' => 'Admin bei wartenden Konten benachrichtigen',
        ] as $key => $label): ?>
            <label class="<?= $singleMode ? 'admin-disabled' : '' ?>" data-multi-only>
                <input style="width:auto" type="checkbox" name="<?= \Inklet\Core\Security::e($key) ?>" value="1"
                    <?= ($settings[$key] ?? '0') === '1' ? 'checked' : '' ?> <?= $singleMode ? 'disabled' : '' ?>>
                <?= \Inklet\Core\Security::e($label) ?>
            </label>
        <?php endforeach; ?>
        <label for="confirmation_hours">Bestätigungsfrist in Stunden (0 = aus)</label>
        <input id="confirmation_hours" name="confirmation_hours" type="number" min="0" max="720" value="<?= \Inklet\Core\Security::e($settings['confirmation_hours'] ?? '48') ?>">
    </section>

    <section class="admin-tab-panel" id="panel-design" role="tabpanel" aria-labelledby="tab-design" hidden>
        <h2>Administrator-Design und Code</h2>
        <p>Nur vertrauenswürdigen Administratoren vorbehalten: zusätzlicher Code kann auf allen Seiten ausgeführt werden.</p>
        <h3>Globale Medien</h3>
        <?php foreach (['logo' => 'Globales Logo', 'og_image' => 'Standard-Open-Graph-Bild'] as $kind => $label): ?>
            <?php if (!empty($siteAssets[$kind]['filename'])): ?>
                <p><img src="/media/<?= \Inklet\Core\Security::e($siteAssets[$kind]['filename']) ?>" alt="<?= \Inklet\Core\Security::e($label) ?>" style="max-width:16rem;max-height:8rem"></p>
            <?php endif; ?>
            <label for="site_<?= \Inklet\Core\Security::e($kind) ?>"><?= \Inklet\Core\Security::e($label) ?> (JPEG, PNG, WebP oder GIF; max. 5 MB)</label>
            <input id="site_<?= \Inklet\Core\Security::e($kind) ?>" name="site_<?= \Inklet\Core\Security::e($kind) ?>" type="file" accept="image/jpeg,image/png,image/webp,image/gif">
            <?php if (!empty($siteAssets[$kind]['filename'])): ?>
                <label><input style="width:auto" type="checkbox" name="remove_site_<?= \Inklet\Core\Security::e($kind) ?>" value="1"> Vorhandenes Bild entfernen</label>
            <?php endif; ?>
        <?php endforeach; ?>
        <label for="admin_css">Zusätzliches CSS</label>
        <textarea id="admin_css" name="admin_css" maxlength="20000"><?= \Inklet\Core\Security::e($settings['admin_css'] ?? '') ?></textarea>
        <label for="admin_head_code">HTML-Code im Head</label>
        <textarea id="admin_head_code" name="admin_head_code" maxlength="10000"><?= \Inklet\Core\Security::e($settings['admin_head_code'] ?? '') ?></textarea>
        <label for="admin_footer_code">HTML-Code vor dem Seitenende</label>
        <textarea id="admin_footer_code" name="admin_footer_code" maxlength="10000"><?= \Inklet\Core\Security::e($settings['admin_footer_code'] ?? '') ?></textarea>
    </section>
    <button type="submit">Einstellungen speichern</button>
</form>

<section class="admin-tab-panel" id="panel-email" role="tabpanel" aria-labelledby="tab-email" hidden>
    <h2>SMTP-Versand</h2>
    <p>Status: <?= $smtp['configured'] ? 'konfiguriert' : 'nicht konfiguriert' ?></p>
    <form method="post" action="/admin/smtp">
        <input type="hidden" name="_csrf" value="<?= \Inklet\Core\Security::csrf() ?>">
        <label for="smtp_host">SMTP-Host</label><input id="smtp_host" name="host" maxlength="255" required value="<?= \Inklet\Core\Security::e($smtp['host']) ?>">
        <label for="smtp_port">Port</label><input id="smtp_port" type="number" name="port" min="1" max="65535" required value="<?= \Inklet\Core\Security::e((string)$smtp['port']) ?>">
        <label for="smtp_encryption">Verschlüsselung</label>
        <select id="smtp_encryption" name="encryption">
            <?php foreach (['starttls' => 'STARTTLS', 'ssl' => 'SSL/TLS', 'none' => 'Keine (nur vertrauenswürdige Netze)'] as $value => $label): ?>
                <option value="<?= $value ?>" <?= $smtp['encryption'] === $value ? 'selected' : '' ?>><?= $label ?></option>
            <?php endforeach; ?>
        </select>
        <label for="smtp_username">SMTP-Benutzername (optional)</label><input id="smtp_username" name="username" maxlength="255" value="<?= \Inklet\Core\Security::e($smtp['username']) ?>">
        <label for="smtp_password">SMTP-Passwort <?= $smtp['has_password'] ? '(gespeichert; leer lassen, um es beizubehalten)' : '' ?></label>
        <input id="smtp_password" type="password" name="password" maxlength="4096" autocomplete="new-password">
        <?php if ($smtp['has_password']): ?><label><input style="width:auto" type="checkbox" name="clear_smtp_password" value="1"> Gespeichertes Passwort löschen</label><?php endif; ?>
        <label for="smtp_sender_name">Absendername</label><input id="smtp_sender_name" name="sender_name" maxlength="190" value="<?= \Inklet\Core\Security::e($smtp['sender_name']) ?>">
        <label for="smtp_sender_email">Absender-E-Mail</label><input id="smtp_sender_email" name="sender_email" type="email" required value="<?= \Inklet\Core\Security::e($smtp['sender_email']) ?>">
        <label for="smtp_reply_to">Antwortadresse (optional)</label><input id="smtp_reply_to" name="reply_to" type="email" value="<?= \Inklet\Core\Security::e($smtp['reply_to']) ?>">
        <button>SMTP speichern</button>
    </form>
    <form method="post" action="/admin/smtp/test">
        <input type="hidden" name="_csrf" value="<?= \Inklet\Core\Security::csrf() ?>">
        <button>Test-E-Mail an mein Admin-Konto senden</button>
    </form>
</section>

<section class="admin-tab-panel" id="panel-captcha" role="tabpanel" aria-labelledby="tab-captcha" hidden>
    <h2>Serverseitiger Bot-Schutz</h2>
    <p>„Kein CAPTCHA“ nutzt nur die vorhandene Ratenbegrenzung. Das selbstgehostete Rechen-CAPTCHA benötigt keine externen Dienste; es ist einfacher als ein spezialisierter CAPTCHA-Anbieter. Anbieter-Schlüssel werden verschlüsselt gespeichert.</p>
    <form method="post" action="/admin/captcha">
        <input type="hidden" name="_csrf" value="<?= \Inklet\Core\Security::csrf() ?>">
        <label for="captcha_provider">Anbieter</label>
        <select id="captcha_provider" name="provider">
            <?php foreach (['none' => 'Kein CAPTCHA (nur Ratenbegrenzung)', 'self_hosted' => 'Selbstgehostetes Rechen-CAPTCHA', 'turnstile' => 'Cloudflare Turnstile', 'hcaptcha' => 'hCaptcha'] as $value => $label): ?>
                <option value="<?= $value ?>" <?= $captcha['provider'] === $value ? 'selected' : '' ?>><?= $label ?></option>
            <?php endforeach; ?>
        </select>
        <label for="captcha_site_key">Öffentlicher Site-Key</label><input id="captcha_site_key" name="site_key" maxlength="512" value="<?= \Inklet\Core\Security::e($captcha['site_key']) ?>">
        <label for="captcha_secret">Geheimer Schlüssel <?= $captcha['has_secret'] ? '(gespeichert; leer lassen, um ihn beizubehalten)' : '' ?></label>
        <input id="captcha_secret" type="password" name="secret" maxlength="4096" autocomplete="new-password">
        <?php if ($captcha['has_secret']): ?><label><input style="width:auto" type="checkbox" name="clear_captcha_secret" value="1"> Gespeicherten Schlüssel löschen</label><?php endif; ?>
        <label><input style="width:auto" type="checkbox" name="login_enabled" value="1" <?= $captcha['login_enabled'] ? 'checked' : '' ?>> Anmeldung schützen</label>
        <label><input style="width:auto" type="checkbox" name="registration_enabled" value="1" <?= $captcha['registration_enabled'] ? 'checked' : '' ?>> Registrierung schützen</label>
        <button>Bot-Schutz speichern</button>
    </form>
    <p><a class="button" href="/admin/captcha/test">Gespeicherten CAPTCHA-Dienst testen</a></p>
</section>

<section class="admin-tab-panel" id="panel-users" role="tabpanel" aria-labelledby="tab-users" hidden>
    <h2>Benutzerkonto anlegen</h2>
    <form method="post" action="/admin/user/create">
        <input type="hidden" name="_csrf" value="<?= \Inklet\Core\Security::csrf() ?>">
        <label for="new_username">Benutzername</label><input id="new_username" name="username" minlength="3" maxlength="30" required>
        <label for="new_email">E-Mail</label><input id="new_email" type="email" name="email" maxlength="254" required>
        <label for="new_blog_name">Blogname</label><input id="new_blog_name" name="blog_name" maxlength="120" required>
        <label for="new_password">Startpasswort (mindestens 12 Zeichen)</label><input id="new_password" type="password" name="password" minlength="12" required autocomplete="new-password">
        <label for="new_status">Status</label>
        <select id="new_status" name="status"><option value="active">Aktiv</option><option value="pending">Wartend</option><option value="suspended">Gesperrt</option></select>
        <label><input style="width:auto" type="checkbox" name="is_admin" value="1"> Administratorrechte</label>
        <button>Benutzer anlegen</button>
    </form>

    <h2>Benutzer verwalten</h2>
    <?php foreach ($users as $user): ?>
        <details>
            <summary><?= \Inklet\Core\Security::e($user['username'] ?? '') ?> · <?= \Inklet\Core\Security::e($user['email']) ?> · <?= \Inklet\Core\Security::e($user['status']) ?><?= (int)$user['is_admin'] === 1 ? ' · Administrator' : '' ?></summary>
            <p>Blog: <?= \Inklet\Core\Security::e($user['blog_title'] ?? 'Kein Blog') ?> · Registriert: <?= date('d.m.Y', (int)$user['created_at']) ?> · Letzte Anmeldung: <?= $user['last_login_at'] ? date('d.m.Y', (int)$user['last_login_at']) : 'nie' ?></p>
            <form method="post" action="/admin/user/<?= (int)$user['id'] ?>">
                <input type="hidden" name="_csrf" value="<?= \Inklet\Core\Security::csrf() ?>">
                <input type="hidden" name="action" value="update">
                <label for="user_email_<?= (int)$user['id'] ?>">E-Mail</label>
                <input id="user_email_<?= (int)$user['id'] ?>" type="email" name="email" value="<?= \Inklet\Core\Security::e($user['email']) ?>" required>
                <label for="user_name_<?= (int)$user['id'] ?>">Benutzername</label>
                <input id="user_name_<?= (int)$user['id'] ?>" name="username" value="<?= \Inklet\Core\Security::e($user['username'] ?? '') ?>" required>
                <label for="user_status_<?= (int)$user['id'] ?>">Status</label>
                <select id="user_status_<?= (int)$user['id'] ?>" name="status">
                    <?php foreach (['active' => 'Aktiv', 'pending' => 'Wartend', 'suspended' => 'Gesperrt'] as $value => $label): ?>
                        <option value="<?= $value ?>" <?= $user['status'] === $value ? 'selected' : '' ?>><?= $label ?></option>
                    <?php endforeach; ?>
                </select>
                <label><input style="width:auto" type="checkbox" name="is_admin" value="1" <?= (int)$user['is_admin'] === 1 ? 'checked' : '' ?> <?= (int)$user['id'] === $currentUserId ? 'disabled' : '' ?>> Administrator</label>
                <?php if ((int)$user['id'] === $currentUserId): ?><input type="hidden" name="is_admin" value="1"><?php endif; ?>
                <label for="user_password_<?= (int)$user['id'] ?>">Neues Passwort (leer lassen, um es beizubehalten)</label>
                <input id="user_password_<?= (int)$user['id'] ?>" type="password" name="password" minlength="12" autocomplete="new-password">
                <button>Benutzerdaten speichern</button>
            </form>
            <?php if ((int)$user['id'] !== $currentUserId): ?>
                <form method="post" action="/admin/user/<?= (int)$user['id'] ?>" onsubmit="return confirm('Konto und Blog samt Beiträgen endgültig löschen?')">
                    <input type="hidden" name="_csrf" value="<?= \Inklet\Core\Security::csrf() ?>">
                    <button name="action" value="delete">Konto löschen</button>
                </form>
            <?php endif; ?>
        </details>
    <?php endforeach; ?>
</section>
