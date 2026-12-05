<?php
declare(strict_types=1);
$adminErrors = [
    'last_admin' => 'Der letzte aktive Administrator kann nicht gesperrt, herabgestuft oder gelöscht werden.',
    'self_change' => 'Das eigene Administratorkonto kann hier nicht gesperrt, herabgestuft oder gelöscht werden.',
    'invalid_user' => 'Die Benutzerdaten sind ungültig. Passwörter müssen mindestens 12 Zeichen lang sein.',
    'duplicate_user' => 'E-Mail-Adresse oder Benutzername sind bereits vergeben.',
    'invalid_settings' => 'Die Service-Einstellungen sind ungültig.',
    'custom_code_too_long' => 'CSS und Zusatzcode dürfen die zulässige Länge nicht überschreiten.',
];
?>
<h1>Administration</h1>
<?php if (!empty($error) && isset($adminErrors[$error])): ?><p class="error"><?= \Inklet\Core\Security::e($adminErrors[$error]) ?></p><?php endif; ?>
<?php if (($_GET['saved'] ?? '') === '1'): ?><p>Änderungen gespeichert.</p><?php endif; ?>

<h2>Service-Einstellungen</h2>
<form method="post" action="/admin/settings">
    <input type="hidden" name="_csrf" value="<?= \Inklet\Core\Security::csrf() ?>">
    <label for="mode">Betriebsart</label>
    <select id="mode" name="mode">
        <option value="single" <?= ($settings['mode'] ?? 'single') === 'single' ? 'selected' : '' ?>>Einzelbetrieb</option>
        <option value="multi" <?= ($settings['mode'] ?? '') === 'multi' ? 'selected' : '' ?>>Mehrbenutzerbetrieb</option>
    </select>
    <?php foreach ([
        'service_name' => 'Service-Name',
        'blocked_domains' => 'Gesperrte E-Mail-Domains (kommagetrennt)',
        'login_attempts' => 'Fehlversuche bis zur Sperre',
        'login_lock_minutes' => 'Sperrzeit in Minuten',
        'confirmation_hours' => 'Bestätigungsfrist in Stunden (0 = aus)',
        'inactivity_reminder_days' => 'Inaktivitätserinnerung nach Tagen (0 = aus)',
        'inactivity_delete_days' => 'Löschung inaktiver Konten nach Tagen (0 = aus)',
    ] as $key => $label): ?>
        <label for="<?= \Inklet\Core\Security::e($key) ?>"><?= \Inklet\Core\Security::e($label) ?></label>
        <input id="<?= \Inklet\Core\Security::e($key) ?>" name="<?= \Inklet\Core\Security::e($key) ?>" value="<?= \Inklet\Core\Security::e($settings[$key] ?? '') ?>">
    <?php endforeach; ?>
    <?php foreach ([
        'registration_enabled' => 'Registrierungen erlauben',
        'approval_required' => 'Neue Konten manuell freischalten',
        'notify_admin_pending' => 'Admin bei wartenden Konten benachrichtigen',
    ] as $key => $label): ?>
        <label><input style="width:auto" type="checkbox" name="<?= \Inklet\Core\Security::e($key) ?>" value="1" <?= ($settings[$key] ?? '0') === '1' ? 'checked' : '' ?>> <?= \Inklet\Core\Security::e($label) ?></label>
    <?php endforeach; ?>
    <h3>Zusätzliche Gestaltung und Code</h3>
    <p>Nur vertrauenswürdigen Administratoren vorbehalten: eingebundener Code kann auf allen Seiten ausgeführt werden.</p>
    <label for="admin_css">Zusätzliches CSS</label>
    <textarea id="admin_css" name="admin_css" maxlength="20000"><?= \Inklet\Core\Security::e($settings['admin_css'] ?? '') ?></textarea>
    <label for="admin_head_code">HTML-Code im Head</label>
    <textarea id="admin_head_code" name="admin_head_code" maxlength="10000"><?= \Inklet\Core\Security::e($settings['admin_head_code'] ?? '') ?></textarea>
    <label for="admin_footer_code">HTML-Code vor dem Seitenende</label>
    <textarea id="admin_footer_code" name="admin_footer_code" maxlength="10000"><?= \Inklet\Core\Security::e($settings['admin_footer_code'] ?? '') ?></textarea>
    <button>Einstellungen speichern</button>
</form>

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
    <article>
        <h3><?= \Inklet\Core\Security::e($user['username'] ?? '') ?> · <?= \Inklet\Core\Security::e($user['email']) ?></h3>
        <p><?= \Inklet\Core\Security::e($user['status']) ?><?= (int)$user['is_admin'] === 1 ? ' · Administrator' : '' ?> · Blog: <?= \Inklet\Core\Security::e($user['blog_title'] ?? 'Kein Blog') ?></p>
        <p>Registriert: <?= date('d.m.Y', (int)$user['created_at']) ?> · Letzte Anmeldung: <?= $user['last_login_at'] ? date('d.m.Y', (int)$user['last_login_at']) : 'nie' ?></p>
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
    </article>
<?php endforeach; ?>
