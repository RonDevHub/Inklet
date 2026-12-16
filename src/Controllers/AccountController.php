<?php
declare(strict_types=1);
namespace Inklet\Controllers;

use Inklet\Core\Database;
use Inklet\Core\Security;
use Inklet\Core\View;
use Inklet\Services\ActiveAdministratorGuard;
use Inklet\Services\EmailChange;
use Inklet\Services\Mailer;
use Inklet\Services\MediaUploads;
use Inklet\Services\RememberMe;

final class AccountController {
    private function account(): array {
        if (empty($_SESSION['user_id'])) {
            header('Location: /login');
            exit;
        }
        $query = Database::connection()->prepare(
            'SELECT u.id,u.email,u.password_hash,u.is_admin,u.status,p.username FROM users u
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
        $pendingEmail = EmailChange::pendingForUser($pdo, (int)$account['id']);
        $blogQuery = $pdo->prepare('SELECT id,title,description,slug,theme,accent_color FROM blogs WHERE user_id=?');
        $blogQuery->execute([$account['id']]);
        $blog = $blogQuery->fetch() ?: null;
        $lastActiveAdministrator = ActiveAdministratorGuard::wouldRemoveLast(
            $pdo,
            $account,
            'deleted',
            0
        );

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
                $error = 'Please check your username and email and enter your current password to confirm.';
            } elseif ($newPassword !== '' && (strlen($newPassword) < 12 || !hash_equals($newPassword, $passwordConfirmation))) {
                $error = 'The new password must be at least 12 characters long and both entries must match.';
            } else {
                $duplicate = $pdo->prepare(
                    'SELECT u.id FROM users u LEFT JOIN user_profiles p ON p.user_id=u.id
                     WHERE (u.email=? OR p.username=?) AND u.id<>? LIMIT 1'
                );
                $duplicate->execute([$email, $username, $account['id']]);
                if ($duplicate->fetchColumn() !== false) {
                    $error = 'This email address or username is already in use.';
                }
            }

            if ($error !== null) {
                http_response_code(422);
                View::render('account', compact('account', 'blog', 'error', 'lastActiveAdministrator', 'pendingEmail'));
                return;
            }

            $emailChanged = mb_strtolower((string)$account['email']) !== $email;
            if ($emailChanged && !Mailer::isConfigured()) {
                http_response_code(422);
                $error = 'Configure email delivery before changing your email address.';
                View::render('account', compact('account', 'blog', 'error', 'lastActiveAdministrator', 'pendingEmail'));
                return;
            }

            $emailChangeToken = null;
            $passwordHash = $newPassword === '' ? $account['password_hash'] : password_hash($newPassword, PASSWORD_DEFAULT);
            $pdo->beginTransaction();
            try {
                if ($emailChanged) {
                    $emailChangeToken = EmailChange::queue($pdo, (int)$account['id'], $email);
                } elseif (isset($_POST['cancel_pending_email'])) {
                    $pdo->prepare('DELETE FROM email_change_tokens WHERE user_id=?')->execute([(int)$account['id']]);
                }
                $updateAccount = $pdo->prepare('UPDATE users SET password_hash=? WHERE id=?');
                $updateAccount->execute([$passwordHash, $account['id']]);
                $updateProfile = $pdo->prepare('UPDATE user_profiles SET username=? WHERE user_id=?');
                $updateProfile->execute([$username, $account['id']]);
                if ($newPassword !== '') {
                    $pdo->prepare('DELETE FROM remember_tokens WHERE user_id=?')->execute([(int)$account['id']]);
                }
                $pdo->commit();
            } catch (\InvalidArgumentException $exception) {
                if ($pdo->inTransaction()) {
                    $pdo->rollBack();
                }
                http_response_code(422);
                $error = 'That email address is already in use or awaiting confirmation.';
                View::render('account', compact('account', 'blog', 'error', 'lastActiveAdministrator', 'pendingEmail'));
                return;
            } catch (\Throwable $exception) {
                if ($pdo->inTransaction()) {
                    $pdo->rollBack();
                }
                throw $exception;
            }
            if ($newPassword !== '') {
                RememberMe::clearCookie();
                session_regenerate_id(true);
                unset($_SESSION['_csrf']);
            }
            $account['username'] = $username;
            $account['password_hash'] = $passwordHash;
            if ($emailChangeToken !== null) {
                try {
                    EmailChange::send($email, $emailChangeToken);
                } catch (\RuntimeException $deliveryError) {
                    http_response_code(502);
                    $pendingEmail = EmailChange::pendingForUser($pdo, (int)$account['id']);
                    $error = 'The new address is pending, but its confirmation email could not be sent. Re-enter it and save to retry.';
                    View::render('account', compact('account', 'blog', 'error', 'lastActiveAdministrator', 'pendingEmail'));
                    return;
                }
            }
            header('Location: /settings?saved=1');
            return;
        }

        View::render('account', [
            'account' => $account,
            'blog' => $blog,
            'pendingEmail' => $pendingEmail,
            'saved' => ($_GET['saved'] ?? '') === '1',
            'blogDeleted' => ($_GET['blog_deleted'] ?? '') === '1',
            'lastActiveAdministrator' => $lastActiveAdministrator,
        ]);
    }

    public function deleteBlog(): void {
        $account = $this->account();
        Security::verifyCsrf();

        $pdo = Database::connection();
        $blogQuery = $pdo->prepare('SELECT id,title FROM blogs WHERE user_id=?');
        $blogQuery->execute([(int)$account['id']]);
        $blog = $blogQuery->fetch() ?: null;
        if ($blog === null) {
            header('Location: /settings');
            return;
        }

        $currentPassword = is_string($_POST['current_password'] ?? null) ? $_POST['current_password'] : '';
        $confirmation = is_string($_POST['delete_confirmation'] ?? null)
            ? trim($_POST['delete_confirmation'])
            : '';
        if (!password_verify($currentPassword, $account['password_hash'])
            || !hash_equals('DELETE', $confirmation)) {
            http_response_code(422);
            View::render('account', [
                'account' => $account,
                'blog' => $blog,
                'lastActiveAdministrator' => ActiveAdministratorGuard::wouldRemoveLast(
                    $pdo,
                    $account,
                    'deleted',
                    0
                ),
                'deleteBlogError' => 'The password or confirmation text was incorrect. Please try again.',
            ]);
            return;
        }

        $pdo->beginTransaction();
        try {
            $mediaQuery = $pdo->prepare(
                'SELECT filename FROM media_assets WHERE blog_id=?
                 UNION SELECT filename FROM upload_metadata WHERE blog_id=?'
            );
            $mediaQuery->execute([(int)$blog['id'], (int)$blog['id']]);
            $filenames = array_column($mediaQuery->fetchAll(), 'filename');

            $delete = $pdo->prepare('DELETE FROM blogs WHERE id=? AND user_id=?');
            $delete->execute([(int)$blog['id'], (int)$account['id']]);
            if ($delete->rowCount() !== 1) {
                throw new \RuntimeException('The blog could not be deleted.');
            }
            $pdo->commit();
        } catch (\Throwable $error) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            throw $error;
        }

        MediaUploads::removeStored($filenames);
        header('Location: /settings?blog_deleted=1');
    }

    public function deleteAccount(): void {
        $account = $this->account();
        Security::verifyCsrf();

        $pdo = Database::connection();
        $blogQuery = $pdo->prepare('SELECT id,title FROM blogs WHERE user_id=?');
        $blogQuery->execute([(int)$account['id']]);
        $blog = $blogQuery->fetch() ?: null;

        $currentPassword = is_string($_POST['current_password'] ?? null) ? $_POST['current_password'] : '';
        $confirmation = is_string($_POST['delete_confirmation'] ?? null)
            ? trim($_POST['delete_confirmation'])
            : '';
        $lastActiveAdministrator = ActiveAdministratorGuard::wouldRemoveLast(
            $pdo,
            $account,
            'deleted',
            0
        );
        if (!password_verify($currentPassword, $account['password_hash'])
            || !hash_equals('DELETE ACCOUNT', $confirmation)) {
            http_response_code(422);
            $viewData = [
                'account' => $account,
                'blog' => $blog,
                'lastActiveAdministrator' => $lastActiveAdministrator,
            ];
            if ($lastActiveAdministrator) {
                $viewData['error'] = 'The password or confirmation text was incorrect. Please try again.';
            } else {
                $viewData['deleteAccountError'] = 'The password or confirmation text was incorrect. Please try again.';
            }
            View::render('account', $viewData);
            return;
        }

        $pdo->beginTransaction();
        try {
            ActiveAdministratorGuard::lockActive($pdo);
            $targetQuery = $pdo->prepare('SELECT id,is_admin,status FROM users WHERE id=?');
            $targetQuery->execute([(int)$account['id']]);
            $target = $targetQuery->fetch();
            if (!$target) {
                throw new \RuntimeException('The account could not be found during deletion.');
            }
            if (ActiveAdministratorGuard::wouldRemoveLast($pdo, $target, 'deleted', 0)) {
                $pdo->rollBack();
                http_response_code(409);
                View::render('account', [
                    'account' => $account,
                    'blog' => $blog,
                    'lastActiveAdministrator' => true,
                    'error' => 'The last active administrator cannot delete this account. Promote another active administrator first.',
                ]);
                return;
            }

            $mediaQuery = $pdo->prepare(
                'SELECT filename FROM media_assets
                 WHERE blog_id IN (SELECT id FROM blogs WHERE user_id=?)
                 UNION SELECT filename FROM upload_metadata
                 WHERE blog_id IN (SELECT id FROM blogs WHERE user_id=?)'
            );
            $mediaQuery->execute([(int)$account['id'], (int)$account['id']]);
            $filenames = array_column($mediaQuery->fetchAll(), 'filename');

            $delete = $pdo->prepare('DELETE FROM users WHERE id=?');
            $delete->execute([(int)$account['id']]);
            if ($delete->rowCount() !== 1) {
                throw new \RuntimeException('The account could not be deleted.');
            }
            $pdo->commit();
        } catch (\Throwable $error) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            throw $error;
        }

        MediaUploads::removeStored($filenames);
        RememberMe::clearCookie();
        $_SESSION = [];
        session_regenerate_id(true);
        header('Location: /');
    }
}
