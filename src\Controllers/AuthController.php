<?php
declare(strict_types=1);
namespace Inklet\Controllers;
use Inklet\Core\Database;
use Inklet\Core\Security;
use Inklet\Core\View;
final class AuthController {
    public function login(): void {
        if ($_SERVER['REQUEST_METHOD'] === 'POST') {
            Security::verifyCsrf();
            $pdo = Database::connection();
            $emailInput = $_POST['email'] ?? '';
            $email = is_string($emailInput) ? mb_strtolower(trim($emailInput)) : '';
            $ip = (string)($_SERVER['REMOTE_ADDR'] ?? 'unknown');
            $ipHash = hash_hmac('sha256', $ip, (string)\Inklet\Core\App::config('key'));
            $emailHash = hash_hmac('sha256', $email, (string)\Inklet\Core\App::config('key'));
            $window = max(60, (int)setting('login_lock_minutes', '15') * 60);
            $limit = max(1, (int)setting('login_attempts', '5'));
            $attempts = $pdo->prepare('SELECT COUNT(*) FROM login_attempts WHERE (ip_hash = ? OR email_hash = ?) AND attempted_at >= ?');
            $attempts->execute([$ipHash, $emailHash, time() - $window]);
            if ((int)$attempts->fetchColumn() >= $limit) {
                http_response_code(429);
                $error = 'Zu viele Anmeldeversuche. Bitte warte und versuche es erneut.';
                View::render('login', compact('error')); return;
            }
            $q = $pdo->prepare(
                'SELECT u.* FROM users u LEFT JOIN user_profiles p ON p.user_id = u.id
                 WHERE u.email = ? OR p.username = ? LIMIT 1'
            );
            $q->execute([$email, $email]);
            $u = $q->fetch();
            $passwordInput = $_POST['password'] ?? '';
            $password = is_string($passwordInput) ? $passwordInput : '';
            if ($u && password_verify($password, $u['password_hash']) && $u['status'] === 'active') {
                session_regenerate_id(true);
                unset($_SESSION['_csrf']);
                $_SESSION['user_id'] = (int)$u['id'];
                $update = $pdo->prepare('UPDATE users SET last_login_at = ? WHERE id = ?');
                $update->execute([time(), $u['id']]);
                $clear = $pdo->prepare('DELETE FROM login_attempts WHERE ip_hash = ? AND email_hash = ?');
                $clear->execute([$ipHash, $emailHash]);
                header('Location: /dashboard'); return;
            }
            $record = $pdo->prepare('INSERT INTO login_attempts(ip_hash,email_hash,attempted_at) VALUES(?,?,?)');
            $record->execute([$ipHash, $emailHash, time()]);
            $error = 'Anmeldung fehlgeschlagen oder Konto noch nicht freigeschaltet.';
            View::render('login', compact('error')); return;
        }
        View::render('login');
    }
    public function register(): void {
        if ($_SERVER['REQUEST_METHOD'] === 'POST') {
            Security::verifyCsrf();
            $emailInput = $_POST['email'] ?? '';
            $nameInput = $_POST['blog_name'] ?? '';
            $usernameInput = $_POST['username'] ?? '';
            $email = is_string($emailInput) ? mb_strtolower(trim($emailInput)) : '';
            $name = is_string($nameInput) ? trim($nameInput) : '';
            $username = is_string($usernameInput) ? strtolower(trim($usernameInput)) : '';
            $passwordInput = $_POST['password'] ?? '';
            $pass = is_string($passwordInput) ? $passwordInput : '';
            if (!filter_var($email, FILTER_VALIDATE_EMAIL) || !valid_username($username) || strlen($pass) < 12 || $name === '') {
                $error = 'Bitte gültige E-Mail, Blogname, Benutzernamen (3–30 Zeichen) und ein Passwort mit mindestens 12 Zeichen angeben.';
                View::render('register', compact('error')); return;
            }
            $pdo = Database::connection();
            $count = (int)$pdo->query("SELECT COUNT(*) FROM users")->fetchColumn();
            $mode = setting('mode', 'single'); $enabled = setting('registration_enabled', '0') === '1';
            if ($mode === 'single' || !$enabled) { http_response_code(403); exit('Registrierung ist deaktiviert.'); }
            $blocked = array_filter(array_map('trim', explode(',', setting('blocked_domains', ''))));
            if (in_array(strtolower(substr(strrchr($email, '@'), 1)), array_map('strtolower', $blocked), true)) {
                $error = 'Diese E-Mail-Domain ist nicht zugelassen.'; View::render('register', compact('error')); return;
            }
            $status = setting('approval_required', '1') === '1' ? 'pending' : 'active';
            try {
                $pdo->beginTransaction();
                $existingUsername = $pdo->prepare('SELECT COUNT(*) FROM user_profiles WHERE username = ?');
                $existingUsername->execute([$username]);
                if ((int)$existingUsername->fetchColumn() > 0) {
                    $pdo->rollBack();
                    $error = 'Dieser Benutzername ist bereits vergeben.';
                    View::render('register', compact('error')); return;
                }
                $s = $pdo->prepare('INSERT INTO users(email,password_hash,status,is_admin,created_at) VALUES(?,?,?,?,?)');
                $s->execute([$email, password_hash($pass, PASSWORD_DEFAULT), $status, 0, time()]);
                $uid = (int)$pdo->lastInsertId();
                $profile = $pdo->prepare('INSERT INTO user_profiles(user_id,username) VALUES(?,?)');
                $profile->execute([$uid, $username]);
                $slug = unique_slug($name, $pdo);
                $b = $pdo->prepare('INSERT INTO blogs(user_id,title,slug,created_at) VALUES(?,?,?,?)');
                $b->execute([$uid, $name, $slug, time()]);
                $pdo->commit();
                $msg = $status === 'pending' ? 'Dein Konto wartet auf die Freischaltung.' : 'Konto erstellt. Du kannst dich anmelden.';
                View::render('message', compact('msg')); return;
            } catch (\Throwable $e) { if ($pdo->inTransaction()) $pdo->rollBack(); $error = 'Registrierung nicht möglich (E-Mail oder Benutzername möglicherweise bereits vergeben).'; }
            View::render('register', compact('error')); return;
        }
        View::render('register');
    }
    public function logout(): void { Security::verifyCsrf(); $_SESSION = []; session_regenerate_id(true); header('Location: /'); }
}