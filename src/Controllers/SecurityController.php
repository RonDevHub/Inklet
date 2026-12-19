<?php
declare(strict_types=1);
namespace Inklet\Controllers;

use Inklet\Core\App;
use Inklet\Core\Database;
use Inklet\Core\Security;
use Inklet\Core\View;
use Inklet\Services\Totp;

final class SecurityController {
    public function settings(): void {
        $user = $this->user();
        $pdo = Database::connection();
        if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST') {
            Security::verifyCsrf();
            $action = is_string($_POST['action'] ?? null) ? $_POST['action'] : '';
            $password = is_string($_POST['current_password'] ?? null) ? $_POST['current_password'] : '';
            if (!password_verify($password, $user['password_hash'])) {
                $this->render($user, 'The current password is incorrect.');
                return;
            }
            if ($action === 'begin') {
                $existing = $pdo->prepare('SELECT totp_enabled_at FROM user_security WHERE user_id=?');
                $existing->execute([$user['id']]);
                $enabledAt = $existing->fetchColumn();
                if ($enabledAt !== false && $enabledAt !== null) {
                    $this->render($user, 'Two-factor authentication is already enabled.');
                    return;
                }
                $secret = Totp::generateSecret();
                $driver = $pdo->getAttribute(\PDO::ATTR_DRIVER_NAME);
                $sql = $driver === 'sqlite'
                    ? 'INSERT INTO user_security(user_id,totp_secret,totp_enabled_at) VALUES(?,?,NULL)
                       ON CONFLICT(user_id) DO UPDATE SET totp_secret=excluded.totp_secret,totp_enabled_at=NULL'
                    : 'INSERT INTO user_security(user_id,totp_secret,totp_enabled_at) VALUES(?,?,NULL)
                       ON DUPLICATE KEY UPDATE totp_secret=VALUES(totp_secret),totp_enabled_at=NULL';
                $pdo->prepare($sql)->execute([(int)$user['id'], Security::encrypt($secret)]);
                $this->render($user, null, $secret);
                return;
            }
            if ($action === 'enable') {
                $security = $this->securityRow((int)$user['id']);
                if (!$security || $security['totp_enabled_at'] !== null || $security['totp_secret'] === null) {
                    $this->render($user, 'Start by setting up the authenticator app.');
                    return;
                }
                $secret = Security::decrypt($security['totp_secret']);
                $code = is_string($_POST['code'] ?? null) ? trim($_POST['code']) : '';
                if (!Totp::verify($secret, $code)) {
                    $this->render($user, 'The code is incorrect. Check the time on your device and try again.', $secret);
                    return;
                }
                $recoveryCodes = Totp::recoveryCodes();
                $pdo->beginTransaction();
                try {
                    $pdo->prepare('DELETE FROM recovery_codes WHERE user_id=?')->execute([(int)$user['id']]);
                    $pdo->prepare('UPDATE user_security SET totp_enabled_at=? WHERE user_id=?')
                        ->execute([time(), (int)$user['id']]);
                    $this->saveRecoveryCodes((int)$user['id'], $recoveryCodes, $pdo);
                    $pdo->commit();
                } catch (\Throwable $error) {
                    if ($pdo->inTransaction()) {
                        $pdo->rollBack();
                    }
                    throw $error;
                }
                $this->render($user, null, null, $recoveryCodes);
                return;
            }
            if ($action === 'disable' || $action === 'regenerate') {
                $security = $this->securityRow((int)$user['id']);
                if (!$security || $security['totp_enabled_at'] === null || $security['totp_secret'] === null) {
                    $this->render($user, 'Two-factor authentication is not enabled.');
                    return;
                }
                $code = is_string($_POST['code'] ?? null) ? trim($_POST['code']) : '';
                $secret = Security::decrypt($security['totp_secret']);
                $valid = Totp::verify($secret, $code);
                $pdo->beginTransaction();
                try {
                    if (!$valid) {
                        $valid = $this->consumeRecoveryCode((int)$user['id'], $code, $pdo);
                    }
                    if (!$valid) {
                        $pdo->rollBack();
                        $this->render($user, 'The current authenticator or recovery code is invalid.');
                        return;
                    }
                    if ($action === 'disable') {
                        $pdo->prepare('DELETE FROM recovery_codes WHERE user_id=?')->execute([(int)$user['id']]);
                        $pdo->prepare('DELETE FROM user_security WHERE user_id=?')->execute([(int)$user['id']]);
                        $pdo->commit();
                        $this->render($user, null);
                        return;
                    }
                    $recoveryCodes = Totp::recoveryCodes();
                    $pdo->prepare('DELETE FROM recovery_codes WHERE user_id=?')->execute([(int)$user['id']]);
                    $this->saveRecoveryCodes((int)$user['id'], $recoveryCodes, $pdo);
                    $pdo->commit();
                    $this->render($user, null, null, $recoveryCodes);
                    return;
                } catch (\Throwable $error) {
                    if ($pdo->inTransaction()) {
                        $pdo->rollBack();
                    }
                    throw $error;
                }
            }
            $this->render($user, 'Unknown security action.');
            return;
        }

        $this->render($user);
    }

    private function user(): array {
        if (empty($_SESSION['user_id'])) {
            header('Location: /login');
            exit;
        }
        $query = Database::connection()->prepare(
            'SELECT id,email,password_hash FROM users WHERE id=? AND status=?'
        );
        $query->execute([(int)$_SESSION['user_id'], 'active']);
        $user = $query->fetch();
        if (!$user) {
            session_destroy();
            header('Location: /login');
            exit;
        }
        return $user;
    }

    private function securityRow(int $userId): ?array {
        $query = Database::connection()->prepare('SELECT totp_secret,totp_enabled_at FROM user_security WHERE user_id=?');
        $query->execute([$userId]);
        $row = $query->fetch();
        return $row ?: null;
    }

    private function render(
        array $user,
        ?string $error = null,
        ?string $pendingSecret = null,
        array $recoveryCodes = []
    ): void {
        $security = $this->securityRow((int)$user['id']);
        if ($pendingSecret === null && $security && $security['totp_enabled_at'] === null && $security['totp_secret'] !== null) {
            $pendingSecret = Security::decrypt($security['totp_secret']);
        }
        $uri = $pendingSecret !== null
            ? Totp::provisioningUri($pendingSecret, (string)$user['email'], 'Inklet')
            : null;
        $unusedCodes = Database::connection()->prepare(
            'SELECT COUNT(*) FROM recovery_codes WHERE user_id=? AND used_at IS NULL'
        );
        $unusedCodes->execute([(int)$user['id']]);
        $passkeys = Database::connection()->prepare(
            'SELECT id,name,created_at,last_used_at FROM passkey_credentials WHERE user_id=? ORDER BY created_at,id'
        );
        $passkeys->execute([(int)$user['id']]);
        View::render('security', [
            'error' => $error,
            'enabled' => $security && $security['totp_enabled_at'] !== null,
            'pendingSecret' => $pendingSecret,
            'provisioningUri' => $uri,
            'recoveryCodes' => $recoveryCodes,
            'remainingRecoveryCodes' => (int)$unusedCodes->fetchColumn(),
            'passkeys' => $passkeys->fetchAll(),
        ]);
    }

    private function saveRecoveryCodes(int $userId, array $codes, \PDO $pdo): void {
        $insert = $pdo->prepare(
            'INSERT INTO recovery_codes(user_id,code_hash,used_at,created_at) VALUES(?,?,NULL,?)'
        );
        foreach ($codes as $code) {
            $insert->execute([
                $userId,
                Totp::hashRecoveryCode($code, (string)App::config('key')),
                time(),
            ]);
        }
    }

    private function consumeRecoveryCode(int $userId, string $code, \PDO $pdo): bool {
        $hash = Totp::hashRecoveryCode($code, (string)App::config('key'));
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
}
