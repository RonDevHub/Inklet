<?php
declare(strict_types=1);
namespace Inklet\Controllers;

use Inklet\Core\Database;
use Inklet\Core\Security;
use Inklet\Core\View;
use PDOException;

final class InstallController {
    private function configuredSetupToken(): ?string {
        $token = \Inklet\Core\env('SETUP_TOKEN', '');
        return is_string($token) && preg_match('/^[a-f0-9]{64}$/D', $token) === 1 ? $token : null;
    }

    public function setupRequired(): bool {
        $pdo = Database::connection();
        $state = $pdo->query('SELECT completed_at FROM installation_state WHERE id = 1')->fetchColumn();
        if ($state === false) {
            throw new \RuntimeException('Installation state is missing; run database migrations first.');
        }
        if ($state !== null) {
            return false;
        }

        $admins = (int)$pdo->query('SELECT COUNT(*) FROM users WHERE is_admin = 1')->fetchColumn();
        if ($admins > 0) {
            $mark = $pdo->prepare('UPDATE installation_state SET completed_at = ? WHERE id = 1 AND completed_at IS NULL');
            $mark->execute([time()]);
            return false;
        }
        return true;
    }

    public function setup(): void {
        if (!$this->setupRequired()) {
            header('Location: /login');
            return;
        }
        $setupToken = $this->configuredSetupToken();
        if ($setupToken === null) {
            $error = 'Initial setup is locked. Configure SETUP_TOKEN as 64 lowercase hexadecimal characters on the server.';
            View::render('install', compact('error') + ['setup' => true, 'setupTokenConfigured' => false]);
            return;
        }
        $setupViewData = ['setup' => true, 'setupTokenConfigured' => true];
        if (($_SERVER['REQUEST_METHOD'] ?? 'GET') !== 'POST') {
            View::render('install', $setupViewData);
            return;
        }

        Security::verifyCsrf();
        $providedSetupToken = $_POST['setup_token'] ?? null;
        if (!is_string($providedSetupToken)
            || preg_match('/^[a-f0-9]{64}$/D', $providedSetupToken) !== 1
            || !hash_equals($setupToken, $providedSetupToken)) {
            $error = 'The setup token is invalid. Check SETUP_TOKEN in the server configuration.';
            View::render('install', compact('error') + $setupViewData);
            return;
        }
        $emailInput = $_POST['email'] ?? '';
        $blogInput = $_POST['blog_name'] ?? '';
        $usernameInput = $_POST['username'] ?? '';
        $passwordInput = $_POST['password'] ?? '';
        $confirmationInput = $_POST['password_confirmation'] ?? '';
        $email = is_string($emailInput) ? mb_strtolower(trim($emailInput)) : '';
        $blogName = is_string($blogInput) ? trim($blogInput) : '';
        $username = is_string($usernameInput) ? strtolower(trim($usernameInput)) : '';
        $password = is_string($passwordInput) ? $passwordInput : '';
        $confirmation = is_string($confirmationInput) ? $confirmationInput : '';

        if (!filter_var($email, FILTER_VALIDATE_EMAIL)
            || $blogName === ''
            || mb_strlen($blogName) > 120
            || !valid_username($username)
            || strlen($password) < 12
            || !hash_equals($password, $confirmation)) {
            $error = 'Please check the blog name, email, username (3-30 characters: a-z, 0-9, dot, hyphen, underscore), and ensure both passwords match (at least 12 characters).';
            View::render('install', compact('error') + $setupViewData);
            return;
        }

        $pdo = Database::connection();
        try {
            $pdo->beginTransaction();
            if ($pdo->getAttribute(\PDO::ATTR_DRIVER_NAME) === 'sqlite') {
                $pdo->exec('UPDATE installation_state SET completed_at = completed_at WHERE id = 1');
            } else {
                $pdo->query('SELECT completed_at FROM installation_state WHERE id = 1 FOR UPDATE')->fetchColumn();
            }

            $state = $pdo->query('SELECT completed_at FROM installation_state WHERE id = 1')->fetchColumn();
            $admins = (int)$pdo->query('SELECT COUNT(*) FROM users WHERE is_admin = 1')->fetchColumn();
            if ($state !== null || $admins > 0) {
                $pdo->rollBack();
                header('Location: /login');
                return;
            }

            $existing = $pdo->prepare('SELECT COUNT(*) FROM users WHERE email = ?');
            $existing->execute([$email]);
            if ((int)$existing->fetchColumn() > 0) {
                $pdo->rollBack();
                $error = 'This email address is already in use.';
                View::render('install', compact('error') + $setupViewData);
                return;
            }
            $existingUsername = $pdo->prepare('SELECT COUNT(*) FROM user_profiles WHERE username = ?');
            $existingUsername->execute([$username]);
            if ((int)$existingUsername->fetchColumn() > 0) {
                $pdo->rollBack();
                $error = 'This username is already taken.';
                View::render('install', compact('error') + $setupViewData);
                return;
            }

            $createUser = $pdo->prepare(
                'INSERT INTO users(email,password_hash,status,is_admin,created_at) VALUES(?,?,?,?,?)'
            );
            $createUser->execute([$email, password_hash($password, PASSWORD_DEFAULT), 'active', 1, time()]);
            $userId = (int)$pdo->lastInsertId();
            $createProfile = $pdo->prepare('INSERT INTO user_profiles(user_id,username) VALUES(?,?)');
            $createProfile->execute([$userId, $username]);

            $createBlog = $pdo->prepare('INSERT INTO blogs(user_id,title,slug,created_at) VALUES(?,?,?,?)');
            $createBlog->execute([$userId, $blogName, unique_slug($blogName, $pdo), time()]);

            $complete = $pdo->prepare('UPDATE installation_state SET completed_at = ? WHERE id = 1 AND completed_at IS NULL');
            $complete->execute([time()]);
            if ($complete->rowCount() !== 1) {
                throw new \RuntimeException('Initial administrator setup could not be claimed.');
            }
            $pdo->commit();

            session_regenerate_id(true);
            unset($_SESSION['_csrf']);
            $_SESSION['user_id'] = $userId;
            header('Location: /dashboard');
        } catch (PDOException $e) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            error_log('Initial administrator setup failed due to a database error.');
            $error = 'The setup could not be completed. Please check the database and try again.';
            View::render('install', compact('error') + $setupViewData);
        } catch (\Throwable $e) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            throw $e;
        }
    }
}
