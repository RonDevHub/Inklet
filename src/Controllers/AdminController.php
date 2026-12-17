<?php
declare(strict_types=1);
namespace Inklet\Controllers;

use Inklet\Core\App;
use Inklet\Core\ContentSecurityPolicy;
use Inklet\Core\Database;
use Inklet\Core\Security;
use Inklet\Core\View;
use Inklet\Services\Captcha;
use Inklet\Services\EmailChange;
use Inklet\Services\Mailer;
use Inklet\Services\MediaUploads;
use Inklet\Services\Maintenance;
use Inklet\Services\UnderAttack;
use Inklet\Services\ActiveAdministratorGuard;
use Inklet\Services\ErrorPages;
use PDO;
use RuntimeException;

final class AdminController {
    private function admin(): void {
        if (empty($_SESSION['user_id'])) {
            header('Location: /login');
            exit;
        }
        $query = Database::connection()->prepare('SELECT is_admin FROM users WHERE id=? AND status=?');
        $query->execute([(int)$_SESSION['user_id'], 'active']);
        if (!(int)$query->fetchColumn()) {
            ErrorPages::render('forbidden');
            exit;
        }
    }

    public function index(): void {
        $this->admin();
        header('Cache-Control: no-store');
        header('Referrer-Policy: no-referrer');
        $userQuery = Database::connection()->prepare(
            'SELECT u.id,u.email,p.username,u.status,u.is_admin,u.created_at,u.last_login_at,
                    (SELECT b.title FROM blogs b WHERE b.user_id=u.id ORDER BY b.id LIMIT 1) AS blog_title,
                    (SELECT COUNT(*) FROM blogs b WHERE b.user_id=u.id) AS blog_count,
                    ect.pending_email
             FROM users u LEFT JOIN user_profiles p ON p.user_id=u.id
             LEFT JOIN email_change_tokens ect ON ect.user_id=u.id AND ect.expires_at>=?
             ORDER BY u.created_at DESC'
        );
        $userQuery->execute([time()]);
        $users = $userQuery->fetchAll();
        View::render('admin', [
            'users' => $users,
            'settings' => all_settings(),
            'klipyConfigured' => setting('klipy_api_key_encrypted') !== '',
            'smtp' => Mailer::publicConfiguration(),
            'captcha' => $this->publicCaptchaConfiguration(),
            'siteAssets' => $this->siteAssets(),
            'error' => is_string($_GET['error'] ?? null) ? $_GET['error'] : '',
            'currentUserId' => (int)$_SESSION['user_id'],
            'cronUrl' => rtrim((string)App::config('url'), '/') . '/cron/' . Maintenance::token(),
            'cronCalls' => Database::connection()->query(
                'SELECT called_at,status,mastodon_sent FROM maintenance_calls ORDER BY id DESC LIMIT 5'
            )->fetchAll(),
        ]);
    }

    public function save(): void {
        $this->admin();
        Security::verifyCsrf();
        $mode = self::postString('mode', 'single');
        if (!in_array($mode, ['single', 'multi'], true)) {
            header('Location: /admin?error=invalid_settings');
            return;
        }
        $publicUrl = rtrim(trim(self::postString('public_url')), '/');
        if ($publicUrl !== '' && !App::validPublicUrl($publicUrl)) {
            header('Location: /admin?error=invalid_public_url');
            return;
        }
        try {
            $scriptOrigins = ContentSecurityPolicy::parseAllowedOrigins(self::postString('admin_script_origins'));
        } catch (\InvalidArgumentException $error) {
            header('Location: /admin?error=invalid_csp_origins');
            return;
        }
        $klipyApiKey = trim(self::postString('klipy_api_key'));
        if (strlen($klipyApiKey) > 512 || preg_match('/[\r\n\x00]/', $klipyApiKey) === 1) {
            header('Location: /admin?error=invalid_klipy_key');
            return;
        }
        $encryptedKlipyApiKey = setting('klipy_api_key_encrypted');
        if ($klipyApiKey !== '') {
            $encryptedKlipyApiKey = Security::encrypt($klipyApiKey);
        } elseif (isset($_POST['clear_klipy_api_key'])) {
            $encryptedKlipyApiKey = '';
        }
        $values = [
            'mode' => $mode,
            'public_url' => $publicUrl,
            'klipy_api_key_encrypted' => $encryptedKlipyApiKey,
            'registration_enabled' => $mode === 'multi' && isset($_POST['registration_enabled']) ? '1' : '0',
            'approval_required' => $mode === 'multi' && isset($_POST['approval_required']) ? '1' : '0',
            'service_name' => mb_substr(trim(self::postString('service_name', 'Inklet')), 0, 120),
            'legal_privacy' => self::postString('legal_privacy'),
            'legal_imprint' => self::postString('legal_imprint'),
            'blogging_rules' => self::postString('blogging_rules'),
            'blocked_domains' => mb_substr(trim(self::postString('blocked_domains')), 0, 2000),
            'login_attempts' => (string)max(1, min(100, (int)($_POST['login_attempts'] ?? 5))),
            'login_lock_minutes' => (string)max(1, min(1440, (int)($_POST['login_lock_minutes'] ?? 15))),
            'confirmation_hours' => (string)max(0, min(720, (int)($_POST['confirmation_hours'] ?? 48))),
            'inactivity_reminder_days' => (string)max(0, min(3650, (int)($_POST['inactivity_reminder_days'] ?? 0))),
            'inactivity_delete_days' => (string)max(0, min(3650, (int)($_POST['inactivity_delete_days'] ?? 0))),
            'mastodon_account_limit' => (string)max(1, min(20, (int)($_POST['mastodon_account_limit'] ?? 3))),
            'bluesky_account_limit' => (string)max(1, min(20, (int)($_POST['bluesky_account_limit'] ?? 3))),
            'blogs_per_user_limit' => (string)max(1, min(20, (int)($_POST['blogs_per_user_limit'] ?? 1))),
            'blog_signature_max_length' => (string)max(2001, min(100000, (int)($_POST['blog_signature_max_length'] ?? 10000))),
            'notify_admin_pending' => $mode === 'multi' && isset($_POST['notify_admin_pending']) ? '1' : '0',
            'admin_css' => self::postString('admin_css'),
            'admin_head_code' => self::postString('admin_head_code'),
            'admin_script_origins' => implode(', ', $scriptOrigins),
            'admin_footer_code' => self::postString('admin_footer_code'),
        ];
        if (mb_strlen($values['legal_privacy']) > 30000
            || mb_strlen($values['legal_imprint']) > 30000
            || mb_strlen($values['blogging_rules']) > 30000) {
            header('Location: /admin?error=legal_text_too_long');
            return;
        }
        if (strlen($values['admin_css']) > 20000 || strlen($values['admin_head_code']) > 10000
            || strlen($values['admin_footer_code']) > 10000) {
            header('Location: /admin?error=custom_code_too_long');
            return;
        }
        $pdo = Database::connection();
        $newAssetFiles = [];
        $oldAssetFiles = [];
        $pdo->beginTransaction();
        try {
            foreach ($values as $key => $value) {
                set_setting($key, $value);
            }
            $this->saveSiteAssets($pdo, $newAssetFiles, $oldAssetFiles);
            $pdo->commit();
        } catch (\InvalidArgumentException $error) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            MediaUploads::removeStored($newAssetFiles);
            header('Location: /admin?error=invalid_site_asset');
            return;
        } catch (\Throwable $error) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            MediaUploads::removeStored($newAssetFiles);
            throw $error;
        }
        MediaUploads::removeStored($oldAssetFiles);
        header('Location: /admin?saved=1');
    }

    public function saveSmtp(): void {
        $this->admin();
        Security::verifyCsrf();
        $host = trim(self::postString('host'));
        $portText = self::postString('port', '587');
        $encryption = self::postString('encryption', 'starttls');
        $username = trim(self::postString('username'));
        $password = self::postString('password');
        $senderName = trim(self::postString('sender_name'));
        $senderEmail = mb_strtolower(trim(self::postString('sender_email')));
        $replyTo = mb_strtolower(trim(self::postString('reply_to')));
        if ($host === '' || strlen($host) > 255 || preg_match('/[\r\n\s]/', $host) === 1
            || preg_match('/^\d{1,5}$/', $portText) !== 1 || (int)$portText < 1 || (int)$portText > 65535
            || !in_array($encryption, ['starttls', 'ssl', 'none'], true)
            || strlen($username) > 255 || strlen($password) > 4096 || mb_strlen($senderName) > 190
            || !filter_var($senderEmail, FILTER_VALIDATE_EMAIL)
            || ($replyTo !== '' && !filter_var($replyTo, FILTER_VALIDATE_EMAIL))
            || preg_match('/[\r\n]/', $senderName) === 1) {
            header('Location: /admin?error=invalid_smtp');
            return;
        }
        $existing = Mailer::configuration();
        $encryptedPassword = $existing['password_encrypted'] ?? '';
        if (isset($_POST['clear_smtp_password'])) {
            $encryptedPassword = '';
        } elseif ($password !== '') {
            $encryptedPassword = Security::encrypt($password);
        }
        $pdo = Database::connection();
        $driver = $pdo->getAttribute(\PDO::ATTR_DRIVER_NAME);
        $sql = $driver === 'sqlite'
            ? 'INSERT INTO smtp_configuration(id,host,port,encryption,username,password_encrypted,sender_name,sender_email,reply_to)
               VALUES(1,?,?,?,?,?,?,?,?) ON CONFLICT(id) DO UPDATE SET host=excluded.host,port=excluded.port,
               encryption=excluded.encryption,username=excluded.username,password_encrypted=excluded.password_encrypted,
               sender_name=excluded.sender_name,sender_email=excluded.sender_email,reply_to=excluded.reply_to'
            : 'INSERT INTO smtp_configuration(id,host,port,encryption,username,password_encrypted,sender_name,sender_email,reply_to)
               VALUES(1,?,?,?,?,?,?,?,?) ON DUPLICATE KEY UPDATE host=VALUES(host),port=VALUES(port),
               encryption=VALUES(encryption),username=VALUES(username),password_encrypted=VALUES(password_encrypted),
               sender_name=VALUES(sender_name),sender_email=VALUES(sender_email),reply_to=VALUES(reply_to)';
        $save = $pdo->prepare($sql);
        $save->execute([$host, (int)$portText, $encryption, $username, $encryptedPassword, $senderName, $senderEmail, $replyTo]);
        header('Location: /admin?smtp_saved=1');
    }

    public function testSmtp(): void {
        $this->admin();
        Security::verifyCsrf();
        $query = Database::connection()->prepare('SELECT email FROM users WHERE id=? AND status=?');
        $query->execute([(int)$_SESSION['user_id'], 'active']);
        $email = $query->fetchColumn();
        if (!is_string($email)) {
            header('Location: /admin?error=smtp_test_failed');
            return;
        }
        try {
            Mailer::send(
                $email,
                'Inklet SMTP-Test',
                'The test shipment via Inklet was successful.',
                '<p>The test shipment via Inklet was successful.</p>',
                'smtp_test'
            );
            header('Location: /admin?smtp_test=sent');
        } catch (\RuntimeException) {
            header('Location: /admin?error=smtp_test_failed');
        }
    }

    public function saveCaptcha(): void {
        $this->admin();
        Security::verifyCsrf();
        $provider = self::postString('provider', 'none');
        $siteKey = trim(self::postString('site_key'));
        $secret = self::postString('secret');
        $capEndpoint = rtrim(trim(self::postString('cap_endpoint')), '/');
        if (!in_array($provider, ['none', 'turnstile', 'hcaptcha', 'self_hosted', 'cap'], true)) {
            header('Location: /admin?error=invalid_captcha');
            return;
        }
        if (strlen($siteKey) > 512 || strlen($secret) > 4096 || strlen($capEndpoint) > 1000
            || ($capEndpoint !== '' && !self::validCapEndpoint($capEndpoint))) {
            header('Location: /admin?error=invalid_captcha');
            return;
        }
        $current = Captcha::configuration();
        $secretEncrypted = $current['secret_encrypted'];
        if (isset($_POST['clear_captcha_secret'])) {
            $secretEncrypted = '';
        } elseif ($secret !== '') {
            $secretEncrypted = Security::encrypt($secret);
        }
        if (in_array($provider, ['none', 'self_hosted'], true)) {
            $siteKey = '';
            $secretEncrypted = '';
            $capEndpoint = '';
        }
        $loginEnabled = $provider !== 'none' && isset($_POST['login_enabled']) ? 1 : 0;
        $registrationEnabled = $provider !== 'none' && isset($_POST['registration_enabled']) ? 1 : 0;
        if (($loginEnabled || $registrationEnabled)
            && !in_array($provider, ['none', 'self_hosted'], true)
            && ($siteKey === '' || $secretEncrypted === '' || ($provider === 'cap' && $capEndpoint === ''))) {
            header('Location: /admin?error=captcha_keys_required');
            return;
        }
        $underAttackEnabled = isset($_POST['under_attack_enabled']);
        $currentUnderAttack = UnderAttack::configuration();
        $cookieHoursInput = self::postString(
            'under_attack_cookie_hours',
            (string)$currentUnderAttack['cookie_hours']
        );
        $cookieHours = filter_var($cookieHoursInput, FILTER_VALIDATE_INT);
        if ($cookieHours === false || !in_array($cookieHours, UnderAttack::COOKIE_HOURS, true)) {
            header('Location: /admin?error=invalid_under_attack');
            return;
        }
        $captchaConfigured = Captcha::hasRequiredConfiguration([
            'provider' => $provider,
            'site_key' => $siteKey,
            'secret_encrypted' => $secretEncrypted,
            'cap_endpoint' => $provider === 'cap' ? $capEndpoint : '',
        ]);
        if ($underAttackEnabled && !$captchaConfigured && $provider !== 'none') {
            header('Location: /admin?error=captcha_keys_required');
            return;
        }
        $underAttackEnabled = $underAttackEnabled && $captchaConfigured;
        $pdo = Database::connection();
        $driver = $pdo->getAttribute(\PDO::ATTR_DRIVER_NAME);
        $sql = $driver === 'sqlite'
            ? 'INSERT INTO captcha_configuration(id,provider,site_key,secret_encrypted,login_enabled,registration_enabled)
               VALUES(1,?,?,?,?,?) ON CONFLICT(id) DO UPDATE SET provider=excluded.provider,site_key=excluded.site_key,
               secret_encrypted=excluded.secret_encrypted,login_enabled=excluded.login_enabled,
               registration_enabled=excluded.registration_enabled'
            : 'INSERT INTO captcha_configuration(id,provider,site_key,secret_encrypted,login_enabled,registration_enabled)
               VALUES(1,?,?,?,?,?) ON DUPLICATE KEY UPDATE provider=VALUES(provider),site_key=VALUES(site_key),
               secret_encrypted=VALUES(secret_encrypted),login_enabled=VALUES(login_enabled),
               registration_enabled=VALUES(registration_enabled)';
        $endpointSql = $driver === 'sqlite'
            ? 'INSERT INTO captcha_provider_settings(id,cap_endpoint) VALUES(1,?)
               ON CONFLICT(id) DO UPDATE SET cap_endpoint=excluded.cap_endpoint'
            : 'INSERT INTO captcha_provider_settings(id,cap_endpoint) VALUES(1,?)
               ON DUPLICATE KEY UPDATE cap_endpoint=VALUES(cap_endpoint)';
        $underAttackSql = $driver === 'sqlite'
            ? 'INSERT INTO under_attack_configuration(id,enabled,cookie_hours) VALUES(1,?,?)
               ON CONFLICT(id) DO UPDATE SET enabled=excluded.enabled,cookie_hours=excluded.cookie_hours'
            : 'INSERT INTO under_attack_configuration(id,enabled,cookie_hours) VALUES(1,?,?)
               ON DUPLICATE KEY UPDATE enabled=VALUES(enabled),cookie_hours=VALUES(cookie_hours)';
        $pdo->beginTransaction();
        try {
            $save = $pdo->prepare($sql);
            $save->execute([$provider, $siteKey, $secretEncrypted, $loginEnabled, $registrationEnabled]);
            $pdo->prepare($endpointSql)->execute([$provider === 'cap' ? $capEndpoint : '']);
            $pdo->prepare($underAttackSql)->execute([$underAttackEnabled ? 1 : 0, $cookieHours]);
            $pdo->commit();
        } catch (\Throwable $error) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            throw $error;
        }
        header('Location: /admin?captcha_saved=1');
    }

    public function testCaptcha(): void {
        $this->admin();
        $success = null;
        if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST') {
            Security::verifyCsrf();
            try {
                $success = Captcha::provider() !== 'none' && Captcha::verify('admin_test');
            } catch (RuntimeException $error) {
                error_log('Inklet CAPTCHA test could not complete (' . get_class($error) . ').');
                $success = false;
            }
        }
        $provider = Captcha::provider();
        View::render('captcha_test', [
            'provider' => $provider,
            'siteKey' => Captcha::siteKey(),
            'capEndpoint' => Captcha::capWidgetEndpoint(),
            'capAssetsBase' => Captcha::capAssetsBase(),
            'capWidgetScriptUrl' => Captcha::capWidgetScriptUrl(),
            'challenge' => Captcha::challenge('admin_test'),
            'success' => $success,
        ]);
    }

    public function createUser(): void {
        $this->admin();
        Security::verifyCsrf();
        $email = mb_strtolower(trim(self::postString('email')));
        $username = strtolower(trim(self::postString('username')));
        $blogName = trim(self::postString('blog_name'));
        $password = is_string($_POST['password'] ?? null) ? $_POST['password'] : '';
        $status = self::postString('status', 'active');
        $isAdmin = isset($_POST['is_admin']) ? 1 : 0;
        if (!filter_var($email, FILTER_VALIDATE_EMAIL) || mb_strlen($email) > 254 || !valid_username($username)
            || $blogName === '' || mb_strlen($blogName) > 120 || strlen($password) < 12
            || !in_array($status, ['active', 'pending', 'suspended'], true)) {
            header('Location: /admin?error=invalid_user');
            return;
        }
        $pdo = Database::connection();
        $duplicate = $pdo->prepare(
            'SELECT u.id FROM users u LEFT JOIN user_profiles p ON p.user_id=u.id
             WHERE u.email=? OR p.username=? LIMIT 1'
        );
        $duplicate->execute([$email, $username]);
        $reservedEmail = $pdo->prepare(
            'SELECT user_id FROM email_change_tokens WHERE pending_email=? AND expires_at>=? LIMIT 1'
        );
        $reservedEmail->execute([$email, time()]);
        if ($duplicate->fetchColumn() !== false || $reservedEmail->fetchColumn() !== false) {
            header('Location: /admin?error=duplicate_user');
            return;
        }
        $pdo->beginTransaction();
        try {
            $create = $pdo->prepare('INSERT INTO users(email,password_hash,status,is_admin,created_at) VALUES(?,?,?,?,?)');
            $create->execute([$email, password_hash($password, PASSWORD_DEFAULT), $status, $isAdmin, time()]);
            $userId = (int)$pdo->lastInsertId();
            $profile = $pdo->prepare('INSERT INTO user_profiles(user_id,username) VALUES(?,?)');
            $profile->execute([$userId, $username]);
            $blog = $pdo->prepare('INSERT INTO blogs(user_id,title,slug,created_at) VALUES(?,?,?,?)');
            $blog->execute([$userId, $blogName, unique_slug($blogName, $pdo), time()]);
            $pdo->commit();
        } catch (\Throwable $error) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            throw $error;
        }
        header('Location: /admin?saved=1');
    }

    public function user(string $id): void {
        $this->admin();
        Security::verifyCsrf();
        $action = is_string($_POST['action'] ?? null) ? $_POST['action'] : '';
        $userId = (int)$id;
        $pdo = Database::connection();
        $statusAction = ['activate' => 'active', 'suspend' => 'suspended', 'pending' => 'pending'];
        if ($action !== 'delete' && $action !== 'update' && !isset($statusAction[$action])) {
            header('Location: /admin?error=invalid_action');
            return;
        }
        $deleteConfirmation = is_string($_POST['delete_confirmation'] ?? null)
            ? trim($_POST['delete_confirmation'])
            : '';
        if ($action === 'delete' && !hash_equals('DELETE', $deleteConfirmation)) {
            header('Location: /admin?error=delete_confirmation');
            return;
        }

        $email = '';
        $username = '';
        $password = '';
        $status = isset($statusAction[$action]) ? $statusAction[$action] : null;
        $isAdmin = null;
        if ($action === 'update') {
            $email = mb_strtolower(trim(self::postString('email')));
            $username = strtolower(trim(self::postString('username')));
            $status = self::postString('status');
            $isAdmin = isset($_POST['is_admin']) ? 1 : 0;
            $password = is_string($_POST['password'] ?? null) ? $_POST['password'] : '';
            if (!filter_var($email, FILTER_VALIDATE_EMAIL) || mb_strlen($email) > 254
                || !valid_username($username) || !in_array($status, ['active', 'pending', 'suspended'], true)
                || ($password !== '' && strlen($password) < 12)) {
                header('Location: /admin?error=invalid_user');
                return;
            }
        }

        $pdo->beginTransaction();
        try {
            ActiveAdministratorGuard::lockActive($pdo);
            $query = $pdo->prepare('SELECT id,email,is_admin,status FROM users WHERE id=?');
            $query->execute([$userId]);
            $target = $query->fetch();
            if (!$target) {
                $pdo->rollBack();
                header('Location: /admin');
                return;
            }

            if ($userId === (int)$_SESSION['user_id']
                && ($action === 'delete' || ($status !== null && $status !== 'active')
                    || ($action === 'update' && $isAdmin !== 1))) {
                $pdo->rollBack();
                header('Location: /admin?error=self_change');
                return;
            }
            if (ActiveAdministratorGuard::wouldRemoveLast(
                $pdo,
                $target,
                $action === 'delete' ? 'deleted' : $status,
                $action === 'delete' ? 0 : $isAdmin
            )) {
                $pdo->rollBack();
                header('Location: /admin?error=last_admin');
                return;
            }

            if ($action === 'delete') {
                $mediaQuery = $pdo->prepare(
                    'SELECT filename FROM media_assets
                     WHERE blog_id IN (SELECT id FROM blogs WHERE user_id=?)
                     UNION SELECT filename FROM upload_metadata
                     WHERE blog_id IN (SELECT id FROM blogs WHERE user_id=?)'
                );
                $mediaQuery->execute([$userId, $userId]);
                $filenames = array_column($mediaQuery->fetchAll(), 'filename');

                $delete = $pdo->prepare('DELETE FROM users WHERE id=?');
                $delete->execute([$userId]);
                $pdo->commit();
                MediaUploads::removeStored($filenames);
                header('Location: /admin?saved=1');
                return;
            }
            if ($action !== 'update') {
                $update = $pdo->prepare('UPDATE users SET status=? WHERE id=?');
                $update->execute([$status, $userId]);
                if ($status !== 'active') {
                    $pdo->prepare('DELETE FROM remember_tokens WHERE user_id=?')->execute([$userId]);
                }
                $pdo->commit();
                header('Location: /admin?saved=1');
                return;
            }

            $duplicate = $pdo->prepare(
                'SELECT u.id FROM users u LEFT JOIN user_profiles p ON p.user_id=u.id
                 WHERE (u.email=? OR p.username=?) AND u.id<>? LIMIT 1'
            );
            $duplicate->execute([$email, $username, $userId]);
            if ($duplicate->fetchColumn() !== false) {
                $pdo->rollBack();
                header('Location: /admin?error=duplicate_user');
                return;
            }
            $emailChanged = mb_strtolower((string)$target['email']) !== $email;
            if ($emailChanged && !Mailer::isConfigured()) {
                $pdo->rollBack();
                header('Location: /admin?error=email_change_smtp_unavailable');
                return;
            }
            $emailChangeToken = null;
            if ($emailChanged) {
                $emailChangeToken = EmailChange::queue($pdo, $userId, $email);
            } elseif (isset($_POST['cancel_pending_email'])) {
                $pdo->prepare('DELETE FROM email_change_tokens WHERE user_id=?')->execute([$userId]);
            }
            if ($password === '') {
                $update = $pdo->prepare('UPDATE users SET status=?,is_admin=? WHERE id=?');
                $update->execute([$status, $isAdmin, $userId]);
            } else {
                $update = $pdo->prepare('UPDATE users SET status=?,is_admin=?,password_hash=? WHERE id=?');
                $update->execute([$status, $isAdmin, password_hash($password, PASSWORD_DEFAULT), $userId]);
            }
            $profile = $pdo->prepare('UPDATE user_profiles SET username=? WHERE user_id=?');
            $profile->execute([$username, $userId]);
            if ($status !== 'active' || $password !== '') {
                $pdo->prepare('DELETE FROM remember_tokens WHERE user_id=?')->execute([$userId]);
            }
            $pdo->commit();
        } catch (\InvalidArgumentException $error) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            header('Location: /admin?error=email_change_unavailable');
            return;
        } catch (\Throwable $error) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            throw $error;
        }
        if ($emailChangeToken !== null) {
            try {
                EmailChange::send($email, $emailChangeToken);
            } catch (\RuntimeException $error) {
                header('Location: /admin?error=email_confirmation_failed');
                return;
            }
        }
        header('Location: /admin?saved=1');
    }

    private static function postString(string $key, string $default = ''): string {
        return is_string($_POST[$key] ?? null) ? $_POST[$key] : $default;
    }

    private static function validCapEndpoint(string $endpoint): bool {
        if (filter_var($endpoint, FILTER_VALIDATE_URL) === false) {
            return false;
        }
        $parts = parse_url($endpoint);
        return is_array($parts)
            && strtolower((string)($parts['scheme'] ?? '')) === 'https'
            && isset($parts['host'])
            && !isset($parts['user'])
            && !isset($parts['pass'])
            && !isset($parts['query'])
            && !isset($parts['fragment']);
    }

    private function publicCaptchaConfiguration(): array {
        $configuration = Captcha::configuration();
        $underAttack = UnderAttack::configuration();
        return [
            'provider' => $configuration['provider'],
            'site_key' => $configuration['site_key'],
            'cap_endpoint' => $configuration['cap_endpoint'],
            'has_secret' => $configuration['secret_encrypted'] !== '',
            'login_enabled' => (int)$configuration['login_enabled'],
            'registration_enabled' => (int)$configuration['registration_enabled'],
            'can_enable_under_attack' => Captcha::hasRequiredConfiguration($configuration),
            'under_attack_enabled' => (int)$underAttack['enabled'],
            'under_attack_cookie_hours' => (int)$underAttack['cookie_hours'],
        ];
    }

    private function siteAssets(): array {
        $assets = [];
        foreach (Database::connection()->query('SELECT kind,filename,mime_type,width,height FROM site_assets')->fetchAll() as $asset) {
            $assets[$asset['kind']] = $asset;
        }
        return $assets;
    }

    private function saveSiteAssets(PDO $pdo, array &$newFiles, array &$oldFiles): void {
        foreach (['logo', 'og_image'] as $kind) {
            $file = $_FILES['site_' . $kind] ?? null;
            $hasUpload = is_array($file) && (int)($file['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_NO_FILE;
            $remove = isset($_POST['remove_site_' . $kind]);
            if (!$hasUpload && !$remove) {
                continue;
            }
            $existingQuery = $pdo->prepare('SELECT filename FROM site_assets WHERE kind=?');
            $existingQuery->execute([$kind]);
            $oldFilename = $existingQuery->fetchColumn();
            if ($remove && !$hasUpload) {
                $pdo->prepare('DELETE FROM site_assets WHERE kind=?')->execute([$kind]);
                if ($oldFilename !== false) {
                    $oldFiles[] = (string)$oldFilename;
                }
                continue;
            }
            if (!is_array($file)) {
                throw new \InvalidArgumentException('Invalid image upload.');
            }
            try {
                $upload = MediaUploads::storeImageUpload($file);
            } catch (RuntimeException $error) {
                throw new \InvalidArgumentException('Invalid image upload.', 0, $error);
            }
            $filename = $upload['filename'];
            $newFiles[] = $filename;
            $driver = $pdo->getAttribute(PDO::ATTR_DRIVER_NAME);
            $sql = $driver === 'sqlite'
                ? 'INSERT INTO site_assets(kind,filename,mime_type,size_bytes,width,height,updated_at)
                   VALUES(?,?,?,?,?,?,?) ON CONFLICT(kind) DO UPDATE SET filename=excluded.filename,
                   mime_type=excluded.mime_type,size_bytes=excluded.size_bytes,width=excluded.width,
                   height=excluded.height,updated_at=excluded.updated_at'
                : 'INSERT INTO site_assets(kind,filename,mime_type,size_bytes,width,height,updated_at)
                   VALUES(?,?,?,?,?,?,?) ON DUPLICATE KEY UPDATE filename=VALUES(filename),mime_type=VALUES(mime_type),
                   size_bytes=VALUES(size_bytes),width=VALUES(width),height=VALUES(height),updated_at=VALUES(updated_at)';
            $save = $pdo->prepare($sql);
            $save->execute([
                $kind, $filename, $upload['mime_type'], $upload['size_bytes'],
                $upload['width'], $upload['height'], time(),
            ]);
            if ($oldFilename !== false) {
                $oldFiles[] = (string)$oldFilename;
            }
        }
    }

}
