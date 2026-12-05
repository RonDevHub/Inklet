<?php
declare(strict_types=1);
namespace Inklet\Controllers;

use Inklet\Core\Database;
use Inklet\Core\Security;
use Inklet\Core\View;

final class AccountController {
    private function account(): array {
        if (empty($_SESSION['user_id'])) {
            header('Location: /login');
            exit;
        }
        $query = Database::connection()->prepare(
            'SELECT u.id,u.email,u.password_hash,p.username FROM users u
             JOIN user_profiles p ON p.user_id=u.id WHERE u.id=? AND u.status=?'
        );
        $query->execute([(int)$_SESSION['user_id'], 'active']);
        $account = $query->fetch();
        if (!$account) {
            session_destroy();
            header('Location: /login');
            exit;
        }
        return $account;
    }

    public function settings(): void {
        $account = $this->account();
        $pdo = Database::connection();
        $blogQuery = $pdo->prepare('SELECT id,title,description,slug,theme,accent_color FROM blogs WHERE user_id=?');
        $blogQuery->execute([$account['id']]);
        $blog = $blogQuery->fetch() ?: null;

        if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST') {
            Security::verifyCsrf();
            $usernameInput = $_POST['username'] ?? '';
            $emailInput = $_POST['email'] ?? '';
            $currentPasswordInput = $_POST['current_password'] ?? '';
            $newPasswordInput = $_POST['new_password'] ?? '';
            $passwordConfirmationInput = $_POST['password_confirmation'] ?? '';
            $username = is_string($usernameInput) ? strtolower(trim($usernameInput)) : '';
            $email = is_string($emailInput) ? mb_strtolower(trim($emailInput)) : '';
            $currentPassword = is_string($currentPasswordInput) ? $currentPasswordInput : '';
            $newPassword = is_string($newPasswordInput) ? $newPasswordInput : '';
            $passwordConfirmation = is_string($passwordConfirmationInput) ? $passwordConfirmationInput : '';
            $error = null;

            if (!valid_username($username) || !filter_var($email, FILTER_VALIDATE_EMAIL)
                || mb_strlen($email) > 254 || !password_verify($currentPassword, $account['password_hash'])) {
                $error = 'Bitte prüfe Benutzername und E-Mail und gib zur Bestätigung dein aktuelles Passwort ein.';
            } elseif ($newPassword !== '' && (strlen($newPassword) < 12 || !hash_equals($newPassword, $passwordConfirmation))) {
                $error = 'Das neue Passwort muss mindestens 12 Zeichen lang sein und beide Eingaben müssen übereinstimmen.';
            } else {
                $duplicate = $pdo->prepare(
                    'SELECT u.id FROM users u LEFT JOIN user_profiles p ON p.user_id=u.id
                     WHERE (u.email=? OR p.username=?) AND u.id<>? LIMIT 1'
                );
                $duplicate->execute([$email, $username, $account['id']]);
                if ($duplicate->fetchColumn() !== false) {
                    $error = 'Diese E-Mail-Adresse oder dieser Benutzername wird bereits verwendet.';
                }
            }

            if ($error !== null) {
                http_response_code(422);
                View::render('account', compact('account', 'blog', 'error'));
                return;
            }

            $pdo->beginTransaction();
            try {
                $updateAccount = $pdo->prepare('UPDATE users SET email=?,password_hash=? WHERE id=?');
                $passwordHash = $newPassword === '' ? $account['password_hash'] : password_hash($newPassword, PASSWORD_DEFAULT);
                $updateAccount->execute([$email, $passwordHash, $account['id']]);
                $updateProfile = $pdo->prepare('UPDATE user_profiles SET username=? WHERE user_id=?');
                $updateProfile->execute([$username, $account['id']]);
                $pdo->commit();
                if ($newPassword !== '') {
                    session_regenerate_id(true);
                    unset($_SESSION['_csrf']);
                }
                header('Location: /settings?saved=1');
            } catch (\Throwable $error) {
                if ($pdo->inTransaction()) {
                    $pdo->rollBack();
                }
                throw $error;
            }
            return;
        }

        View::render('account', [
            'account' => $account,
            'blog' => $blog,
            'saved' => ($_GET['saved'] ?? '') === '1',
        ]);
    }
}
