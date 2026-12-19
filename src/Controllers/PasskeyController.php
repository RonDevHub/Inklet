<?php
declare(strict_types=1);
namespace Inklet\Controllers;

use Inklet\Core\Database;
use Inklet\Core\Security;
use Inklet\Services\Passkeys;
use lbuchs\WebAuthn\WebAuthnException;
use PDO;
use RuntimeException;

final class PasskeyController {
    public function registrationOptions(): void {
        Security::verifyCsrf();
        $user = $this->currentUser();
        if ($user === null) {
            $this->respond(['error' => 'Please sign in again.'], 401);
            return;
        }
        $password = is_string($_POST['current_password'] ?? null) ? $_POST['current_password'] : '';
        if (!password_verify($password, (string)$user['password_hash'])) {
            $this->respond(['error' => 'The current password is incorrect.'], 403);
            return;
        }

        $pdo = Database::connection();
        $query = $pdo->prepare('SELECT credential_id FROM passkey_credentials WHERE user_id=?');
        $query->execute([(int)$user['id']]);
        $credentialIds = array_map(
            static fn (string $credentialId): string => Passkeys::decodeBase64Url($credentialId),
            $query->fetchAll(PDO::FETCH_COLUMN)
        );
        $webAuthn = Passkeys::webAuthn();
        $options = $webAuthn->getCreateArgs(
            Passkeys::userHandle((int)$user['id']),
            (string)$user['email'],
            (string)$user['email'],
            60,
            true,
            true,
            null,
            $credentialIds
        );
        $_SESSION['_passkey_registration'] = [
            'user_id' => (int)$user['id'],
            'challenge' => $options->publicKey->challenge->getBinaryString(),
            'expires_at' => time() + 300,
        ];
        $this->respond(['publicKey' => $options->publicKey]);
    }

    public function register(): void {
        Security::verifyCsrf();
        $user = $this->currentUser();
        if ($user === null) {
            $this->respond(['error' => 'Please sign in again.'], 401);
            return;
        }
        $registration = $_SESSION['_passkey_registration'] ?? null;
        unset($_SESSION['_passkey_registration']);
        if (!is_array($registration)
            || (int)($registration['user_id'] ?? 0) !== (int)$user['id']
            || (int)($registration['expires_at'] ?? 0) < time()
            || !is_string($registration['challenge'] ?? null)) {
            $this->respond(['error' => 'The passkey request expired. Please try again.'], 400);
            return;
        }
        $credential = $this->credentialPayload();
        if ($credential === null) {
            $this->respond(['error' => 'The passkey response was invalid. Please try again.'], 400);
            return;
        }
        try {
            if (($credential['type'] ?? null) !== 'public-key' || !is_string($credential['id'] ?? null)) {
                throw new \InvalidArgumentException('Invalid credential type.');
            }
            $rawId = Passkeys::decodeBase64Url((string)($credential['rawId'] ?? ''));
            if (strlen($rawId) > 1024 || !hash_equals(
                Passkeys::encodeBase64Url($rawId),
                $credential['id']
            )) {
                throw new \InvalidArgumentException('Invalid credential identifier.');
            }
            $response = $credential['response'] ?? null;
            if (!is_array($response)) {
                throw new \InvalidArgumentException('Invalid credential response.');
            }
            $clientDataJson = Passkeys::decodeBase64Url((string)($response['clientDataJSON'] ?? ''));
            Passkeys::assertExactOrigin($clientDataJson);
            $attestationObject = Passkeys::decodeBase64Url((string)($response['attestationObject'] ?? ''));
            $webAuthn = Passkeys::webAuthn();
            $data = $webAuthn->processCreate(
                $clientDataJson,
                $attestationObject,
                $registration['challenge'],
                true,
                true
            );
        } catch (WebAuthnException|\InvalidArgumentException|\JsonException $error) {
            $this->respond(['error' => 'The passkey could not be verified. Please try again.'], 400);
            return;
        }

        if (!is_string($data->credentialId)) {
            throw new RuntimeException('The WebAuthn library returned an invalid credential identifier.');
        }
        $credentialId = Passkeys::encodeBase64Url($data->credentialId);
        $nameInput = is_string($_POST['name'] ?? null) ? $_POST['name'] : '';
        $name = preg_replace('/[\x00-\x1F\x7F]/', '', trim($nameInput)) ?? '';
        $name = mb_substr($name, 0, 80);
        if ($name === '') {
            $name = 'Passkey';
        }
        $pdo = Database::connection();
        $existing = $pdo->prepare('SELECT 1 FROM passkey_credentials WHERE credential_id=?');
        $existing->execute([$credentialId]);
        if ($existing->fetchColumn() !== false) {
            $this->respond(['error' => 'This passkey is already registered.'], 409);
            return;
        }
        $pdo->prepare(
            'INSERT INTO passkey_credentials(user_id,credential_id,public_key,sign_count,name,created_at)
             VALUES(?,?,?,?,?,?)'
        )->execute([
            (int)$user['id'],
            $credentialId,
            (string)$data->credentialPublicKey,
            (int)($data->signatureCounter ?? 0),
            $name,
            time(),
        ]);
        $this->respond(['success' => true]);
    }

    public function loginOptions(): void {
        Security::verifyCsrf();
        if (!empty($_SESSION['user_id'])) {
            $this->respond(['error' => 'You are already signed in.'], 409);
            return;
        }
        $ipHash = $this->ipHash();
        if ($this->isRateLimited($ipHash)) {
            $this->respond(['error' => 'Too many sign-in attempts. Please wait and try again.'], 429);
            return;
        }
        $webAuthn = Passkeys::webAuthn();
        $options = $webAuthn->getGetArgs([], 60, true, true, true, true, true, true);
        $_SESSION['_passkey_login'] = [
            'challenge' => $options->publicKey->challenge->getBinaryString(),
            'expires_at' => time() + 300,
            'remember_me' => ($_POST['remember_me'] ?? '') === '1',
        ];
        $this->respond(['publicKey' => $options->publicKey]);
    }

    public function login(): void {
        Security::verifyCsrf();
        $login = $_SESSION['_passkey_login'] ?? null;
        unset($_SESSION['_passkey_login']);
        if (!is_array($login)
            || (int)($login['expires_at'] ?? 0) < time()
            || !is_string($login['challenge'] ?? null)) {
            $this->respond(['error' => 'The passkey request expired. Please try again.'], 400);
            return;
        }
        $ipHash = $this->ipHash();
        if ($this->isRateLimited($ipHash)) {
            $this->respond(['error' => 'Too many sign-in attempts. Please wait and try again.'], 429);
            return;
        }
        $credential = $this->credentialPayload();
        if ($credential === null) {
            $this->failLogin($ipHash);
            return;
        }
        try {
            if (($credential['type'] ?? null) !== 'public-key' || !is_string($credential['id'] ?? null)) {
                throw new \InvalidArgumentException('Invalid credential type.');
            }
            $rawId = Passkeys::decodeBase64Url((string)($credential['rawId'] ?? ''));
            if (strlen($rawId) > 1024 || !hash_equals(
                Passkeys::encodeBase64Url($rawId),
                $credential['id']
            )) {
                throw new \InvalidArgumentException('Invalid credential identifier.');
            }
            $response = $credential['response'] ?? null;
            if (!is_array($response)) {
                throw new \InvalidArgumentException('Invalid credential response.');
            }
            $userHandleValue = $response['userHandle'] ?? null;
            if (!is_string($userHandleValue)) {
                throw new \InvalidArgumentException('Missing discoverable credential user handle.');
            }
            $userHandle = Passkeys::decodeBase64Url($userHandleValue);
            $clientDataJson = Passkeys::decodeBase64Url((string)($response['clientDataJSON'] ?? ''));
            Passkeys::assertExactOrigin($clientDataJson);
            $authenticatorData = Passkeys::decodeBase64Url((string)($response['authenticatorData'] ?? ''));
            $signature = Passkeys::decodeBase64Url((string)($response['signature'] ?? ''));
        } catch (\InvalidArgumentException|\JsonException $error) {
            $this->failLogin($ipHash);
            return;
        }

        $pdo = Database::connection();
        $query = $pdo->prepare(
            'SELECT c.*,u.status FROM passkey_credentials c
             JOIN users u ON u.id=c.user_id WHERE c.credential_id=? LIMIT 1'
        );
        $query->execute([Passkeys::encodeBase64Url($rawId)]);
        $row = $query->fetch();
        if (!$row || $row['status'] !== 'active'
            || !hash_equals(Passkeys::userHandle((int)$row['user_id']), $userHandle)) {
            $this->failLogin($ipHash);
            return;
        }

        try {
            $webAuthn = Passkeys::webAuthn();
            $webAuthn->processGet(
                $clientDataJson,
                $authenticatorData,
                $signature,
                (string)$row['public_key'],
                $login['challenge'],
                (int)$row['sign_count'],
                true,
                true
            );
        } catch (WebAuthnException $error) {
            $this->failLogin($ipHash);
            return;
        }

        $newCount = $webAuthn->getSignatureCounter();
        $pdo->prepare('UPDATE passkey_credentials SET sign_count=?,last_used_at=? WHERE id=?')
            ->execute([$newCount ?? (int)$row['sign_count'], time(), (int)$row['id']]);
        $redirect = (new AuthController())->finishPasskeyLogin(
            (int)$row['user_id'],
            !empty($login['remember_me']),
            $ipHash
        );
        $this->respond(['success' => true, 'redirect' => $redirect]);
    }

    public function delete(string $id): void {
        Security::verifyCsrf();
        $user = $this->currentUser();
        if ($user === null) {
            header('Location: /login');
            return;
        }
        $password = is_string($_POST['current_password'] ?? null) ? $_POST['current_password'] : '';
        if (!password_verify($password, (string)$user['password_hash'])) {
            header('Location: /settings/security?error=passkey_password');
            return;
        }
        $credentialId = filter_var($id, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
        if ($credentialId === false) {
            header('Location: /settings/security?error=passkey_missing');
            return;
        }
        $delete = Database::connection()->prepare('DELETE FROM passkey_credentials WHERE id=? AND user_id=?');
        $delete->execute([$credentialId, (int)$user['id']]);
        if ($delete->rowCount() !== 1) {
            header('Location: /settings/security?error=passkey_missing');
            return;
        }
        header('Location: /settings/security?passkey_deleted=1');
    }

    private function currentUser(): ?array {
        if (empty($_SESSION['user_id'])) {
            return null;
        }
        $query = Database::connection()->prepare(
            'SELECT id,email,password_hash FROM users WHERE id=? AND status=?'
        );
        $query->execute([(int)$_SESSION['user_id'], 'active']);
        $user = $query->fetch();
        if (!$user) {
            session_destroy();
            return null;
        }
        return $user;
    }

    private function credentialPayload(): ?array {
        $json = $_POST['credential'] ?? null;
        if (!is_string($json) || $json === '' || strlen($json) > 32768) {
            return null;
        }
        try {
            $credential = json_decode($json, true, 16, JSON_THROW_ON_ERROR);
        } catch (\JsonException $error) {
            return null;
        }
        return is_array($credential) ? $credential : null;
    }

    private function isRateLimited(string $ipHash): bool {
        $window = max(60, (int)setting('login_lock_minutes', '15') * 60);
        $limit = max(1, (int)setting('login_attempts', '5'));
        $query = Database::connection()->prepare(
            'SELECT COUNT(*) FROM login_attempts WHERE (ip_hash=? OR email_hash=?) AND attempted_at>=?'
        );
        $query->execute([$ipHash, $ipHash, time() - $window]);
        return (int)$query->fetchColumn() >= $limit;
    }

    private function failLogin(string $ipHash): void {
        $this->recordAttempt($ipHash);
        $this->respond(['error' => 'Passkey sign-in failed. Check your passkey and try again.'], 401);
    }

    private function recordAttempt(string $ipHash): void {
        Database::connection()->prepare(
            'INSERT INTO login_attempts(ip_hash,email_hash,attempted_at) VALUES(?,?,?)'
        )->execute([$ipHash, $ipHash, time()]);
    }

    private function ipHash(): string {
        return hash_hmac(
            'sha256',
            'ip:' . (string)($_SERVER['REMOTE_ADDR'] ?? 'unknown'),
            (string)\Inklet\Core\App::config('key')
        );
    }

    private function respond(array $data, int $status = 200): void {
        if (ob_get_level() > 0) {
            $bufferedOutput = ob_get_contents();
            if (is_string($bufferedOutput) && $bufferedOutput !== '') {
                error_log('Inklet passkey endpoint cleared unexpected buffered output (' . strlen($bufferedOutput) . ' bytes).');
                if (!ob_clean()) {
                    error_log('Inklet could not clear the passkey response output buffer.');
                }
            }
        }
        http_response_code($status);
        header('Content-Type: application/json; charset=utf-8');
        header('Cache-Control: no-store');
        echo json_encode($data, JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES);
    }
}
