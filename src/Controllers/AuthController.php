<?php
declare(strict_types=1);
namespace Inklet\Controllers;

use Inklet\Core\App;
use Inklet\Core\Database;
use Inklet\Core\Security;
use Inklet\Core\View;
use Inklet\Services\Captcha;
use Inklet\Services\Mailer;
use Inklet\Services\RememberMe;
use Inklet\Services\Totp;
use Inklet\Services\UnderAttack;
use PDO;
use RuntimeException;

final class AuthController {
    public function login(): void {
        if (($_SERVER['REQUEST_METHOD'] ?? 'GET') !== 'POST') {
            $this->renderLogin();
            return;
        }
        Security::verifyCsrf();
        $pdo = Database::connection();
        $identityInput = $_POST['email'] ?? '';
        $identity = is_string($identityInput) ? mb_strtolower(trim($identityInput)) : '';
        $ipHash = $this->hashIdentity('ip', (string)($_SERVER['REMOTE_ADDR'] ?? 'unknown'));
        $emailHash = $this->hashIdentity('email', $identity);
        $window = max(60, (int)setting('login_lock_minutes', '15') * 60);
        $limit = max(1, (int)setting('login_attempts', '5'));
        $attempts = $pdo->prepare(
            'SELECT COUNT(*) FROM login_attempts WHERE (ip_hash=? OR email_hash=?) AND attempted_at>=?'
        );
        $attempts->execute([$ipHash, $emailHash, time() - $window]);
        if ((int)$attempts->fetchColumn() >= $limit) {
            http_response_code(429);
            $this->renderLogin('Too many login attempts. Please wait and try again.');
            return;
        }
        if (!$this->verifyCaptcha('login')) {
            $this->recordAttempt($ipHash, $emailHash);
            $this->renderLogin('The bot check failed. Please try again.');
            return;
        }
        $query = $pdo->prepare(
            'SELECT u.* FROM users u LEFT JOIN user_profiles p ON p.user_id=u.id
             WHERE u.email=? OR p.username=? LIMIT 1'
        );
        $query->execute([$identity, $identity]);
        $user = $query->fetch();
        $passwordInput = $_POST['password'] ?? '';
        $password = is_string($passwordInput) ? $passwordInput : '';
        if (!$user || !password_verify($password, $user['password_hash']) || $user['status'] !== 'active') {
            $this->recordAttempt($ipHash, $emailHash);
            $this->renderLogin('Login failed or account not yet activated.');
            return;
        }
        $rememberMe = ($_POST['remember_me'] ?? '') === '1';

        $security = $pdo->prepare('SELECT totp_secret,totp_enabled_at FROM user_security WHERE user_id=?');
        $security->execute([(int)$user['id']]);
        $twoFactor = $security->fetch();
        if ($twoFactor && $twoFactor['totp_enabled_at'] !== null && $twoFactor['totp_secret'] !== null) {
            session_regenerate_id(true);
            unset($_SESSION['_csrf']);
            unset($_SESSION['user_id']);
            $_SESSION['_2fa_user_id'] = (int)$user['id'];
            $_SESSION['_2fa_expires_at'] = time() + 300;
            $_SESSION['_2fa_ip_hash'] = $ipHash;
            $_SESSION['_2fa_email_hash'] = $emailHash;
            $_SESSION['_2fa_remember_me'] = $rememberMe;
            header('Location: /login/2fa');
            return;
        }
        $this->finishLogin((int)$user['id'], $ipHash, $emailHash, $rememberMe);
    }

    public function loginTwoFactor(): void {
        $userId = (int)($_SESSION['_2fa_user_id'] ?? 0);
        if ($userId < 1 || (int)($_SESSION['_2fa_expires_at'] ?? 0) < time()) {
            $this->clearTwoFactorChallenge();
            header('Location: /login');
            return;
        }
        if (($_SERVER['REQUEST_METHOD'] ?? 'GET') !== 'POST') {
            View::render('login_2fa');
            return;
        }
        Security::verifyCsrf();
        $ipHash = (string)($_SESSION['_2fa_ip_hash'] ?? '');
        $emailHash = (string)($_SESSION['_2fa_email_hash'] ?? '');
        if ($ipHash === '' || $emailHash === '') {
            $this->clearTwoFactorChallenge();
            header('Location: /login');
            return;
        }
        $window = max(60, (int)setting('login_lock_minutes', '15') * 60);
        $limit = max(1, (int)setting('login_attempts', '5'));
        $attempts = Database::connection()->prepare(
            'SELECT COUNT(*) FROM login_attempts WHERE (ip_hash=? OR email_hash=?) AND attempted_at>=?'
        );
        $attempts->execute([$ipHash, $emailHash, time() - $window]);
        if ((int)$attempts->fetchColumn() >= $limit) {
            $this->clearTwoFactorChallenge();
            http_response_code(429);
            $this->renderLogin('Too many login attempts. Please log in again.');
            return;
        }
        $codeInput = $_POST['code'] ?? '';
        $code = is_string($codeInput) ? trim($codeInput) : '';
        $pdo = Database::connection();
        $query = $pdo->prepare(
            'SELECT u.status,s.totp_secret,s.totp_enabled_at FROM users u
             JOIN user_security s ON s.user_id=u.id WHERE u.id=?'
        );
        $query->execute([$userId]);
        $user = $query->fetch();
        $valid = false;
        if ($user && $user['status'] === 'active' && $user['totp_enabled_at'] !== null) {
            $secret = Security::decrypt((string)$user['totp_secret']);
            $valid = Totp::verify($secret, $code);
            if (!$valid) {
                $valid = $this->consumeRecoveryCode($userId, $code);
            }
        }
        if (!$valid) {
            $this->recordAttempt(
                $ipHash,
                $emailHash
            );
            View::render('login_2fa', ['error' => 'The code is invalid or has already been used.']);
            return;
        }
        $this->finishLogin($userId, $ipHash, $emailHash, !empty($_SESSION['_2fa_remember_me']));
    }

    public function register(): void {
        if (!registration_allowed()) {
            http_response_code(403);
            echo 'Registration is disabled.';
            return;
        }
        if (($_SERVER['REQUEST_METHOD'] ?? 'GET') !== 'POST') {
            $this->renderRegister();
            return;
        }
        Security::verifyCsrf();
        $bloggingRules = setting('blogging_rules');
        $bloggingRulesConfigured = trim($bloggingRules) !== '';
        $bloggingRulesHash = $bloggingRulesConfigured ? hash('sha256', $bloggingRules) : '';
        if ($bloggingRulesConfigured && ($this->postString('accept_blog_rules') !== '1'
            || !hash_equals($bloggingRulesHash, $this->postString('blogging_rules_hash')))) {
            $this->renderRegister('You must accept the blogging rules to create an account.');
            return;
        }
        if (!$this->verifyCaptcha('registration')) {
            $emailInput = is_string($_POST['email'] ?? null)
                ? mb_substr(mb_strtolower(trim($_POST['email'])), 0, 254)
                : '';
            if (!$this->consumeAuthRateLimit('registration-captcha', $emailInput, 10, 3600)) {
                http_response_code(429);
            }
            $this->renderRegister('The bot check failed. Please try again.');
            return;
        }
        $email = mb_strtolower(trim($this->postString('email')));
        $name = trim($this->postString('blog_name'));
        $username = strtolower(trim($this->postString('username')));
        $password = $this->postString('password');
        if (!filter_var($email, FILTER_VALIDATE_EMAIL) || mb_strlen($email) > 254
            || !valid_username($username) || strlen($password) < 12
            || $name === '' || mb_strlen($name) > 120) {
            $this->renderRegister('Please check the blog name, email, username, and password (at least 12 characters).');
            return;
        }
        if (!$this->consumeAuthRateLimit('registration', $email, 5, 3600)) {
            http_response_code(429);
            $this->renderRegister('Too many registration attempts. Please try again later.');
            return;
        }
        $blocked = array_filter(array_map('trim', explode(',', setting('blocked_domains', ''))));
        $domain = strtolower(substr(strrchr($email, '@') ?: '', 1));
        if (in_array($domain, array_map('strtolower', $blocked), true)) {
            $this->renderRegister('This email domain is not allowed.');
            return;
        }
        $confirmationHours = max(0, min(720, (int)setting('confirmation_hours', '0')));
        if ($confirmationHours > 0 && !Mailer::isConfigured()) {
            $this->renderRegister('Registration is temporarily unavailable because email delivery is not set up.');
            return;
        }
        $approvalRequired = setting('approval_required', '1') === '1';
        $status = $confirmationHours > 0 ? 'unconfirmed' : ($approvalRequired ? 'pending' : 'active');
        $pdo = Database::connection();
        try {
            $pdo->beginTransaction();
            $reservedEmail = $pdo->prepare(
                'SELECT user_id FROM email_change_tokens WHERE pending_email=? AND expires_at>=? LIMIT 1'
            );
            $reservedEmail->execute([$email, time()]);
            if ($reservedEmail->fetchColumn() !== false) {
                $pdo->rollBack();
                $this->renderRegister('Registration not possible (email or username may already be assigned).');
                return;
            }
            $existingUsername = $pdo->prepare(
                'SELECT COUNT(*) FROM user_profiles WHERE username=?'
            );
            $existingUsername->execute([$username]);
            if ((int)$existingUsername->fetchColumn() > 0) {
                $pdo->rollBack();
                $this->renderRegister('This username is already taken.');
                return;
            }
            $create = $pdo->prepare(
                'INSERT INTO users(email,password_hash,status,is_admin,created_at,blogging_rules_accepted_at,blogging_rules_hash)
                 VALUES(?,?,?,?,?,?,?)'
            );
            $create->execute([
                $email,
                password_hash($password, PASSWORD_DEFAULT),
                $status,
                0,
                time(),
                $bloggingRulesConfigured ? time() : null,
                $bloggingRulesConfigured ? hash('sha256', $bloggingRules) : null,
            ]);
            $userId = (int)$pdo->lastInsertId();
            $profile = $pdo->prepare('INSERT INTO user_profiles(user_id,username) VALUES(?,?)');
            $profile->execute([$userId, $username]);
            $blog = $pdo->prepare('INSERT INTO blogs(user_id,title,slug,created_at) VALUES(?,?,?,?)');
            $blog->execute([$userId, $name, unique_slug($name, $pdo), time()]);
            $confirmationToken = null;
            if ($status === 'unconfirmed') {
                $confirmationToken = bin2hex(random_bytes(32));
                $token = $pdo->prepare(
                    'INSERT INTO confirmation_tokens(user_id,token_hash,expires_at,created_at) VALUES(?,?,?,?)'
                );
                $token->execute([$userId, hash('sha256', $confirmationToken), time() + $confirmationHours * 3600, time()]);
            }
            $pdo->commit();
        } catch (\PDOException $error) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            if ($error->getCode() === '23000' || $error->getCode() === '23505') {
                $this->renderRegister('Registration not possible (email or username may already be assigned).');
                return;
            }
            throw $error;
        } catch (\Throwable $error) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            throw $error;
        }

        if ($confirmationToken !== null) {
            try {
                $this->sendConfirmation($email, $username, $confirmationToken);
                $msg = 'Account created. Please confirm your email address via the link in your inbox.';
            } catch (RuntimeException) {
                $msg = 'Account created, but the confirmation email could not be sent. You can request it again.';
            }
        } else {
            if ($status === 'pending') {
                $this->notifyAdminsPending($email, $username);
                $msg = 'Your account is waiting to be activated by an administrator.';
            } else {
                $msg = 'Account created. You can sign in now.';
            }
        }
        View::render('message', compact('msg'));
    }

    public function confirmEmail(): void {
        $token = $this->postString('token', $this->queryString('token'));
        if (preg_match('/^[a-f0-9]{64}$/', $token) !== 1) {
            View::render('confirmation', ['error' => 'The confirmation link is invalid or has expired.']);
            return;
        }
        if (($_SERVER['REQUEST_METHOD'] ?? 'GET') !== 'POST') {
            $query = Database::connection()->prepare(
                'SELECT user_id FROM confirmation_tokens WHERE token_hash=? AND expires_at>=?'
            );
            $query->execute([hash('sha256', $token), time()]);
            if ($query->fetchColumn() === false) {
                View::render('confirmation', ['error' => 'The confirmation link is invalid or has expired.']);
                return;
            }
            View::render('confirmation', ['token' => $token]);
            return;
        }
        Security::verifyCsrf();
        $pdo = Database::connection();
        $pdo->beginTransaction();
        try {
            $sql = 'SELECT user_id FROM confirmation_tokens WHERE token_hash=? AND expires_at>=?';
            if ($pdo->getAttribute(PDO::ATTR_DRIVER_NAME) === 'mysql') {
                $sql .= ' FOR UPDATE';
            }
            $query = $pdo->prepare($sql);
            $query->execute([hash('sha256', $token), time()]);
            $userId = $query->fetchColumn();
            if ($userId === false) {
                $pdo->rollBack();
                View::render('confirmation', ['error' => 'The confirmation link is invalid or has expired.']);
                return;
            }
            $status = setting('approval_required', '1') === '1' ? 'pending' : 'active';
            $update = $pdo->prepare("UPDATE users SET status=? WHERE id=? AND status='unconfirmed'");
            $update->execute([$status, (int)$userId]);
            $delete = $pdo->prepare('DELETE FROM confirmation_tokens WHERE user_id=?');
            $delete->execute([(int)$userId]);
            $pdo->commit();
        } catch (\Throwable $error) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            throw $error;
        }
        if ($status === 'pending') {
            $emailQuery = $pdo->prepare('SELECT email FROM users WHERE id=?');
            $emailQuery->execute([(int)$userId]);
            $this->notifyAdminsPending((string)$emailQuery->fetchColumn(), '');
            $msg = 'Email confirmed. Your account is now waiting to be activated by an administrator.';
        } else {
            $msg = 'Email confirmed. Your account is activated and you can log in.';
        }
        View::render('message', compact('msg'));
    }

    public function resendConfirmation(): void {
        if (($_SERVER['REQUEST_METHOD'] ?? 'GET') !== 'POST') {
            View::render('resend_confirmation');
            return;
        }
        Security::verifyCsrf();
        $email = mb_strtolower(trim($this->postString('email')));
        if (filter_var($email, FILTER_VALIDATE_EMAIL)
            && $this->consumeAuthRateLimit('resend-confirmation', $email, 3, 3600)) {
            $query = Database::connection()->prepare("SELECT id,p.username FROM users u LEFT JOIN user_profiles p ON p.user_id=u.id WHERE u.email=? AND u.status='unconfirmed'");
            $query->execute([$email]);
            $user = $query->fetch();
            if ($user && Mailer::isConfigured()) {
                $tokenValue = bin2hex(random_bytes(32));
                $hours = max(1, min(720, (int)setting('confirmation_hours', '48')));
                $pdo = Database::connection();
                $pdo->beginTransaction();
                try {
                    $pdo->prepare('DELETE FROM confirmation_tokens WHERE user_id=?')->execute([(int)$user['id']]);
                    $insert = $pdo->prepare(
                        'INSERT INTO confirmation_tokens(user_id,token_hash,expires_at,created_at) VALUES(?,?,?,?)'
                    );
                    $insert->execute([(int)$user['id'], hash('sha256', $tokenValue), time() + $hours * 3600, time()]);
                    $pdo->commit();
                    $this->sendConfirmation($email, (string)($user['username'] ?? ''), $tokenValue);
                } catch (\Throwable $error) {
                    if ($pdo->inTransaction()) {
                        $pdo->rollBack();
                    }
                    error_log('Inklet confirmation resend failed (' . get_class($error) . ').');
                }
            }
        }
        $msg = 'If there is an unconfirmed registration for this address, a new email has been sent.';
        View::render('message', compact('msg'));
    }

    public function forgotPassword(): void {
        if (($_SERVER['REQUEST_METHOD'] ?? 'GET') !== 'POST') {
            View::render('forgot_password');
            return;
        }
        Security::verifyCsrf();
        $email = mb_strtolower(trim($this->postString('email')));
        if (filter_var($email, FILTER_VALIDATE_EMAIL)
            && $this->consumeAuthRateLimit('password-reset', $email, 3, 3600)) {
            $query = Database::connection()->prepare("SELECT id FROM users WHERE email=? AND status='active'");
            $query->execute([$email]);
            $userId = $query->fetchColumn();
            if ($userId !== false && Mailer::isConfigured()) {
                $tokenValue = bin2hex(random_bytes(32));
                $pdo = Database::connection();
                $pdo->beginTransaction();
                try {
                    $pdo->prepare('DELETE FROM password_reset_tokens WHERE user_id=?')->execute([(int)$userId]);
                    $insert = $pdo->prepare(
                        'INSERT INTO password_reset_tokens(user_id,token_hash,expires_at,created_at) VALUES(?,?,?,?)'
                    );
                    $insert->execute([(int)$userId, hash('sha256', $tokenValue), time() + 3600, time()]);
                    $pdo->commit();
                    $this->sendPasswordReset($email, $tokenValue);
                } catch (\Throwable $error) {
                    if ($pdo->inTransaction()) {
                        $pdo->rollBack();
                    }
                    error_log('Inklet password reset request failed (' . get_class($error) . ').');
                }
            }
        }
        $msg = 'If an active account exists at this address, you will receive an email with further steps.';
        View::render('message', compact('msg'));
    }

    public function resetPassword(): void {
        $token = $this->postString('token', $this->queryString('token'));
        $validToken = preg_match('/^[a-f0-9]{64}$/', $token) === 1;
        if (($_SERVER['REQUEST_METHOD'] ?? 'GET') !== 'POST') {
            $this->renderReset($validToken ? $token : null, $validToken ? null : 'This link is invalid or has expired.');
            return;
        }
        Security::verifyCsrf();
        $password = $this->postString('password');
        $confirmation = $this->postString('password_confirmation');
        if (!$validToken || strlen($password) < 12 || !hash_equals($password, $confirmation)) {
            $this->renderReset($validToken ? $token : null, 'The link is invalid or expired, or the passwords do not match.');
            return;
        }
        $pdo = Database::connection();
        $pdo->beginTransaction();
        try {
            $sql = 'SELECT user_id FROM password_reset_tokens WHERE token_hash=? AND expires_at>=?';
            if ($pdo->getAttribute(PDO::ATTR_DRIVER_NAME) === 'mysql') {
                $sql .= ' FOR UPDATE';
            }
            $query = $pdo->prepare($sql);
            $query->execute([hash('sha256', $token), time()]);
            $userId = $query->fetchColumn();
            if ($userId === false) {
                $pdo->rollBack();
                $this->renderReset(null, 'The link is invalid or expired.');
                return;
            }
            $update = $pdo->prepare('UPDATE users SET password_hash=? WHERE id=?');
            $update->execute([password_hash($password, PASSWORD_DEFAULT), (int)$userId]);
            $pdo->prepare('DELETE FROM password_reset_tokens WHERE user_id=?')->execute([(int)$userId]);
            $pdo->prepare('DELETE FROM remember_tokens WHERE user_id=?')->execute([(int)$userId]);
            $pdo->commit();
        } catch (\Throwable $error) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            throw $error;
        }
        $msg = 'Your password has been changed. You can now sign in.';
        View::render('message', compact('msg'));
    }

    public function logout(): void {
        Security::verifyCsrf();
        RememberMe::revokeCurrent();
        $_SESSION = [];
        session_regenerate_id(true);
        header('Location: /');
    }

    public function finishPasskeyLogin(int $userId, bool $rememberMe, string $ipHash): string {
        $query = Database::connection()->prepare(
            'SELECT s.totp_secret,s.totp_enabled_at FROM users u
             LEFT JOIN user_security s ON s.user_id=u.id WHERE u.id=? AND u.status=?'
        );
        $query->execute([$userId, 'active']);
        $security = $query->fetch();
        if (!$security) {
            return '/login';
        }
        if ($security['totp_enabled_at'] !== null && $security['totp_secret'] !== null) {
            session_regenerate_id(true);
            unset($_SESSION['_csrf'], $_SESSION['user_id']);
            $this->clearTwoFactorChallenge();
            $_SESSION['_2fa_user_id'] = $userId;
            $_SESSION['_2fa_expires_at'] = time() + 300;
            $_SESSION['_2fa_ip_hash'] = $ipHash;
            $_SESSION['_2fa_email_hash'] = $ipHash;
            $_SESSION['_2fa_remember_me'] = $rememberMe;
            return '/login/2fa';
        }
        return $this->establishLogin($userId, $ipHash, $ipHash, $rememberMe);
    }

    private function finishLogin(int $userId, string $ipHash, string $emailHash, bool $rememberMe): void {
        header('Location: ' . $this->establishLogin($userId, $ipHash, $emailHash, $rememberMe));
    }

    private function establishLogin(int $userId, string $ipHash, string $emailHash, bool $rememberMe): string {
        $pdo = Database::connection();
        $query = $pdo->prepare('SELECT status FROM users WHERE id=?');
        $query->execute([$userId]);
        if ($query->fetchColumn() !== 'active') {
            $this->clearTwoFactorChallenge();
            return '/login';
        }
        session_regenerate_id(true);
        unset($_SESSION['_csrf']);
        $this->clearTwoFactorChallenge();
        $_SESSION['user_id'] = $userId;
        if ($rememberMe) {
            RememberMe::issue($userId);
        } elseif (array_key_exists(RememberMe::cookieName(), $_COOKIE)) {
            RememberMe::revokeCurrent();
        }
        $pdo->prepare('UPDATE users SET last_login_at=? WHERE id=?')->execute([time(), $userId]);
        $pdo->prepare('DELETE FROM login_attempts WHERE ip_hash=? AND email_hash=?')->execute([$ipHash, $emailHash]);
        return '/dashboard';
    }

    private function consumeRecoveryCode(int $userId, string $code): bool {
        $normalized = strtoupper(preg_replace('/[^A-Z0-9]/i', '', $code) ?? '');
        if ($normalized === '') {
            return false;
        }
        $hash = hash_hmac('sha256', $normalized, (string)App::config('key'));
        $pdo = Database::connection();
        $query = $pdo->prepare(
            'SELECT id FROM recovery_codes WHERE user_id=? AND code_hash=? AND used_at IS NULL LIMIT 1'
        );
        $query->execute([$userId, $hash]);
        $id = $query->fetchColumn();
        if ($id === false) {
            return false;
        }
        $update = $pdo->prepare('UPDATE recovery_codes SET used_at=? WHERE id=? AND used_at IS NULL');
        $update->execute([time(), (int)$id]);
        return $update->rowCount() === 1;
    }

    private function clearTwoFactorChallenge(): void {
        unset(
            $_SESSION['_2fa_user_id'],
            $_SESSION['_2fa_expires_at'],
            $_SESSION['_2fa_ip_hash'],
            $_SESSION['_2fa_email_hash'],
            $_SESSION['_2fa_remember_me']
        );
    }

    private function recordAttempt(string $ipHash, string $emailHash): void {
        Database::connection()->prepare(
            'INSERT INTO login_attempts(ip_hash,email_hash,attempted_at) VALUES(?,?,?)'
        )->execute([$ipHash, $emailHash, time()]);
    }

    private function hashIdentity(string $type, string $value): string {
        return hash_hmac('sha256', $type . ':' . $value, (string)App::config('key'));
    }

    private function consumeAuthRateLimit(string $scope, string $email, int $limit, int $window): bool {
        $pdo = Database::connection();
        $ip = (string)($_SERVER['REMOTE_ADDR'] ?? 'unknown');
        $ipHash = $this->hashIdentity($scope . ':ip', $ip);
        $emailHash = $this->hashIdentity($scope . ':email', $email);
        $query = $pdo->prepare(
            'SELECT COUNT(*) FROM login_attempts WHERE (ip_hash=? OR email_hash=?) AND attempted_at>=?'
        );
        $query->execute([$ipHash, $emailHash, time() - $window]);
        if ((int)$query->fetchColumn() >= $limit) {
            return false;
        }
        $this->recordAttempt($ipHash, $emailHash);
        return true;
    }

    private function verifyCaptcha(string $context): bool {
        try {
            return Captcha::verify($context);
        } catch (RuntimeException $error) {
            error_log('Inklet CAPTCHA verification could not complete (' . get_class($error) . ').');
            return false;
        }
    }

    private function renderLogin(?string $error = null): void {
        View::render('login', ['error' => $error, 'captcha' => $this->captchaView('login')]);
    }

    private function renderRegister(?string $error = null): void {
        $bloggingRules = setting('blogging_rules');
        $bloggingRulesConfigured = trim($bloggingRules) !== '';
        View::render('register', [
            'error' => $error,
            'captcha' => $this->captchaView('registration'),
            'bloggingRulesConfigured' => $bloggingRulesConfigured,
            'bloggingRulesHash' => $bloggingRulesConfigured ? hash('sha256', $bloggingRules) : '',
        ]);
    }

    private function captchaView(string $context): array {
        return [
            'enabled' => Captcha::enabledFor($context)
                && !(UnderAttack::isActive() && UnderAttack::isVerified()),
            'provider' => Captcha::provider(),
            'site_key' => Captcha::siteKey(),
            'cap_endpoint' => Captcha::capWidgetEndpoint(),
            'cap_assets_base' => Captcha::capAssetsBase(),
            'cap_widget_script_url' => Captcha::capWidgetScriptUrl(),
            'challenge' => Captcha::challenge($context),
        ];
    }

    private function sendConfirmation(string $email, string $username, string $token): void {
        $url = rtrim((string)App::config('url'), '/') . '/confirm?token=' . rawurlencode($token);
        $escapedUrl = Security::e($url);
        $escapedUsername = Security::e($username);
        Mailer::send(
            $email,
            'Please confirm your Inlet registration',
            "Hello $username,\n\nconfirm your email address within the deadline via this link:\n$url\n",
            '<p>Hello ' . $escapedUsername . ',</p><p>Confirm your email address via this link:</p>'
                . '<p><a href="' . $escapedUrl . '">Confirm email address</a></p>',
            'registration_confirmation'
        );
    }

    private function sendPasswordReset(string $email, string $token): void {
        $url = rtrim((string)App::config('url'), '/') . '/reset-password?token=' . rawurlencode($token);
        $escapedUrl = Security::e($url);
        Mailer::send(
            $email,
            'Reset Inklet Password',
            "You have requested to reset your Inklet password. The link is valid for one hour:\n$url\n",
            '<p>You have requested to reset your Inklet password. The link is valid for one hour.</p>'
                . '<p><a href="' . $escapedUrl . '">Reset password</a></p>',
            'password_reset'
        );
    }

    private function notifyAdminsPending(string $email, string $username): void {
        if (setting('notify_admin_pending', '0') !== '1' || !Mailer::isConfigured()) {
            return;
        }
        $admins = Database::connection()->query(
            "SELECT email FROM users WHERE is_admin=1 AND status='active'"
        )->fetchAll(PDO::FETCH_COLUMN);
        foreach ($admins as $adminEmail) {
            try {
                $message = 'A new account is waiting to be activated: ' . $username . ' (' . $email . ').';
                Mailer::send(
                    (string)$adminEmail,
                    'Inklet: New account awaiting activation',
                    $message,
                    '<p>' . Security::e($message) . '</p><p><a href="'
                        . Security::e(rtrim((string)App::config('url'), '/') . '/admin')
                        . '">Open administration</a></p>',
                    'pending_user_notification'
                );
            } catch (RuntimeException $error) {
                error_log('Inklet pending-user notification failed (' . get_class($error) . ').');
            }
        }
    }

    private function renderReset(?string $token, ?string $error): void {
        View::render('reset_password', compact('token', 'error'));
    }

    private function postString(string $key, string $default = ''): string {
        return is_string($_POST[$key] ?? null) ? $_POST[$key] : $default;
    }

    private function queryString(string $key): string {
        return is_string($_GET[$key] ?? null) ? $_GET[$key] : '';
    }
}
