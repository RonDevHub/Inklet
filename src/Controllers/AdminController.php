<?php
declare(strict_types=1);
namespace Inklet\Controllers;

use Inklet\Core\Database;
use Inklet\Core\Security;
use Inklet\Core\View;

final class AdminController {
    private function admin(): void {
        if (empty($_SESSION['user_id'])) {
            header('Location: /login');
            exit;
        }
        $query = Database::connection()->prepare('SELECT is_admin FROM users WHERE id=? AND status=?');
        $query->execute([(int)$_SESSION['user_id'], 'active']);
        if (!(int)$query->fetchColumn()) {
            http_response_code(403);
            exit('Zugriff verweigert');
        }
    }

    public function index(): void {
        $this->admin();
        $users = Database::connection()->query(
            'SELECT u.id,u.email,p.username,u.status,u.is_admin,u.created_at,u.last_login_at,
                    b.title AS blog_title
             FROM users u LEFT JOIN user_profiles p ON p.user_id=u.id
             LEFT JOIN blogs b ON b.user_id=u.id ORDER BY u.created_at DESC'
        )->fetchAll();
        View::render('admin', [
            'users' => $users,
            'settings' => all_settings(),
            'error' => is_string($_GET['error'] ?? null) ? $_GET['error'] : '',
            'currentUserId' => (int)$_SESSION['user_id'],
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
        $values = [
            'mode' => $mode,
            'registration_enabled' => isset($_POST['registration_enabled']) ? '1' : '0',
            'approval_required' => isset($_POST['approval_required']) ? '1' : '0',
            'service_name' => mb_substr(trim(self::postString('service_name', 'Inklet')), 0, 120),
            'blocked_domains' => mb_substr(trim(self::postString('blocked_domains')), 0, 2000),
            'login_attempts' => (string)max(1, min(100, (int)($_POST['login_attempts'] ?? 5))),
            'login_lock_minutes' => (string)max(1, min(1440, (int)($_POST['login_lock_minutes'] ?? 15))),
            'confirmation_hours' => (string)max(0, min(720, (int)($_POST['confirmation_hours'] ?? 48))),
            'inactivity_reminder_days' => (string)max(0, min(3650, (int)($_POST['inactivity_reminder_days'] ?? 0))),
            'inactivity_delete_days' => (string)max(0, min(3650, (int)($_POST['inactivity_delete_days'] ?? 0))),
            'notify_admin_pending' => isset($_POST['notify_admin_pending']) ? '1' : '0',
            'admin_css' => self::postString('admin_css'),
            'admin_head_code' => self::postString('admin_head_code'),
            'admin_footer_code' => self::postString('admin_footer_code'),
        ];
        if (strlen($values['admin_css']) > 20000 || strlen($values['admin_head_code']) > 10000
            || strlen($values['admin_footer_code']) > 10000) {
            header('Location: /admin?error=custom_code_too_long');
            return;
        }
        $pdo = Database::connection();
        $pdo->beginTransaction();
        try {
            foreach ($values as $key => $value) {
                set_setting($key, $value);
            }
            $pdo->commit();
        } catch (\Throwable $error) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            throw $error;
        }
        header('Location: /admin?saved=1');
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
        if ($duplicate->fetchColumn() !== false) {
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
            $this->lockActiveAdmins($pdo);
            $query = $pdo->prepare('SELECT id,is_admin,status FROM users WHERE id=?');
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
            if ($this->wouldRemoveLastAdmin(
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
                $delete = $pdo->prepare('DELETE FROM users WHERE id=?');
                $delete->execute([$userId]);
                $pdo->commit();
                header('Location: /admin?saved=1');
                return;
            }
            if ($action !== 'update') {
                $update = $pdo->prepare('UPDATE users SET status=? WHERE id=?');
                $update->execute([$status, $userId]);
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
            if ($password === '') {
                $update = $pdo->prepare('UPDATE users SET email=?,status=?,is_admin=? WHERE id=?');
                $update->execute([$email, $status, $isAdmin, $userId]);
            } else {
                $update = $pdo->prepare('UPDATE users SET email=?,status=?,is_admin=?,password_hash=? WHERE id=?');
                $update->execute([$email, $status, $isAdmin, password_hash($password, PASSWORD_DEFAULT), $userId]);
            }
            $profile = $pdo->prepare('UPDATE user_profiles SET username=? WHERE user_id=?');
            $profile->execute([$username, $userId]);
            $pdo->commit();
        } catch (\Throwable $error) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            throw $error;
        }
        header('Location: /admin?saved=1');
    }

    private function lockActiveAdmins(\PDO $pdo): void {
        if ($pdo->getAttribute(\PDO::ATTR_DRIVER_NAME) === 'sqlite') {
            $pdo->exec(
                "UPDATE users SET is_admin=is_admin
                 WHERE id=(SELECT id FROM users WHERE is_admin=1 AND status='active' LIMIT 1)"
            );
            return;
        }
        $pdo->query("SELECT id FROM users WHERE is_admin=1 AND status='active' FOR UPDATE")->fetchAll();
    }

    private static function postString(string $key, string $default = ''): string {
        return is_string($_POST[$key] ?? null) ? $_POST[$key] : $default;
    }

    private function wouldRemoveLastAdmin(\PDO $pdo, array $target, ?string $newStatus, ?int $newAdmin): bool {
        $wasActiveAdmin = (int)$target['is_admin'] === 1 && $target['status'] === 'active';
        if (!$wasActiveAdmin) {
            return false;
        }
        $willRemainActiveAdmin = ($newAdmin ?? (int)$target['is_admin']) === 1
            && ($newStatus ?? $target['status']) === 'active';
        if ($willRemainActiveAdmin) {
            return false;
        }
        return (int)$pdo->query("SELECT COUNT(*) FROM users WHERE is_admin=1 AND status='active'")->fetchColumn() <= 1;
    }
}
