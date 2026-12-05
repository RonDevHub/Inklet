<?php
declare(strict_types=1);
namespace Inklet\Core;
final class Security {
    public static function assertKeyConfigured(): void {
        $key = App::config('key');
        if ($key === '') {
            $key = self::initializeKeyForFreshInstall();
            $GLOBALS['config']['key'] = $key;
        }
        if (!is_string($key) || strlen($key) < 32 || str_contains(strtolower($key), 'replace-with')) {
            throw new \RuntimeException('APP_KEY must contain at least 32 non-placeholder characters.');
        }
    }
    private static function initializeKeyForFreshInstall(): string {
        $path = App::$basePath . '/storage/app.key';
        $directory = dirname($path);
        if (!is_dir($directory) && !mkdir($directory, 0700, true) && !is_dir($directory)) {
            throw new \RuntimeException('Unable to create private key storage.');
        }
        if (is_link($path)) {
            throw new \RuntimeException('The stored application key path must not be a symbolic link.');
        }
        if (is_file($path)) {
            if (DIRECTORY_SEPARATOR === '/' && !chmod($path, 0600)) {
                throw new \RuntimeException('Unable to secure the stored application key file.');
            }
            return self::readStoredKey($path);
        }
        if (file_exists($path)) {
            throw new \RuntimeException('The stored application key path is not a regular file.');
        }

        $pdo = Database::connection();
        $state = $pdo->query('SELECT completed_at FROM installation_state WHERE id = 1')->fetchColumn();
        $users = (int)$pdo->query('SELECT COUNT(*) FROM users')->fetchColumn();
        if ($state === false || $state !== null || $users !== 0) {
            throw new \RuntimeException('APP_KEY is required for an existing Inklet installation.');
        }

        $key = bin2hex(random_bytes(32));
        $previousMask = umask(0077);
        try {
            $handle = fopen($path, 'x');
        } finally {
            umask($previousMask);
        }
        if ($handle === false) {
            for ($attempt = 0; $attempt < 50; $attempt++) {
                if (is_file($path) && !is_link($path)) {
                    try {
                        return self::readStoredKey($path);
                    } catch (\RuntimeException $e) {
                        usleep(10000);
                    }
                }
                usleep(10000);
            }
            throw new \RuntimeException('Unable to create the initial application key.');
        }

        try {
            if (!flock($handle, LOCK_EX) || fwrite($handle, $key) !== strlen($key) || !fflush($handle)) {
                throw new \RuntimeException('Unable to persist the initial application key.');
            }
            if (DIRECTORY_SEPARATOR === '/' && !chmod($path, 0600)) {
                throw new \RuntimeException('Unable to secure the initial application key file.');
            }
        } catch (\Throwable $e) {
            fclose($handle);
            unlink($path);
            throw $e;
        }
        flock($handle, LOCK_UN);
        fclose($handle);
        return $key;
    }
    private static function readStoredKey(string $path): string {
        if (is_link($path)) {
            throw new \RuntimeException('The stored application key path must not be a symbolic link.');
        }
        $handle = fopen($path, 'r');
        if ($handle === false) {
            throw new \RuntimeException('Unable to read the stored application key.');
        }
        try {
            if (!flock($handle, LOCK_SH)) {
                throw new \RuntimeException('Unable to lock the stored application key.');
            }
            $key = stream_get_contents($handle);
        } finally {
            flock($handle, LOCK_UN);
            fclose($handle);
        }
        if (!is_string($key) || strlen($key) < 32 || str_contains(strtolower($key), 'replace-with')) {
            throw new \RuntimeException('The stored application key is invalid.');
        }
        return $key;
    }
    private static function encryptionKey(): string {
        self::assertKeyConfigured();
        return hash('sha256', (string)App::config('key'), true);
    }
    public static function csrf(): string {
        if (empty($_SESSION['_csrf'])) $_SESSION['_csrf'] = bin2hex(random_bytes(32));
        return $_SESSION['_csrf'];
    }
    public static function verifyCsrf(): void {
        $token = $_POST['_csrf'] ?? '';
        $expected = $_SESSION['_csrf'] ?? null;
        if (!is_string($token) || !is_string($expected) || !hash_equals($expected, $token)) {
            http_response_code(419); exit('Ungültiges oder abgelaufenes Formular-Token.');
        }
    }
    public static function e(?string $v): string { return htmlspecialchars($v ?? '', ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8'); }
    public static function encrypt(string $plain): string {
        $key = self::encryptionKey();
        $iv = random_bytes(12); $tag = '';
        $cipher = openssl_encrypt($plain, 'aes-256-gcm', $key, OPENSSL_RAW_DATA, $iv, $tag);
        if ($cipher === false) throw new \RuntimeException('Encryption failed');
        return base64_encode($iv . $tag . $cipher);
    }
    public static function decrypt(string $encoded): string {
        $raw = base64_decode($encoded, true);
        if ($raw === false || strlen($raw) < 28) throw new \RuntimeException('Invalid encrypted value');
        $plain = openssl_decrypt(substr($raw, 28), 'aes-256-gcm', self::encryptionKey(), OPENSSL_RAW_DATA, substr($raw, 0, 12), substr($raw, 12, 16));
        if ($plain === false) throw new \RuntimeException('Unable to decrypt value');
        return $plain;
    }
}