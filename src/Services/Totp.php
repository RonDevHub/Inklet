<?php
declare(strict_types=1);
namespace Inklet\Services;

use RuntimeException;

final class Totp {
    private const ALPHABET = 'ABCDEFGHIJKLMNOPQRSTUVWXYZ234567';

    public static function generateSecret(int $bytes = 20): string {
        return self::base32Encode(random_bytes(max(10, min(64, $bytes))));
    }

    public static function provisioningUri(string $secret, string $account, string $issuer): string {
        $label = rawurlencode($issuer . ':' . $account);
        return 'otpauth://totp/' . $label . '?secret=' . rawurlencode($secret)
            . '&issuer=' . rawurlencode($issuer) . '&algorithm=SHA1&digits=6&period=30';
    }

    public static function verify(string $secret, string $code, ?int $timestamp = null, int $window = 1): bool {
        $normalized = preg_replace('/\s+/', '', $code) ?? '';
        if (preg_match('/^\d{6}$/', $normalized) !== 1) {
            return false;
        }
        $key = self::base32Decode($secret);
        $timeStep = intdiv($timestamp ?? time(), 30);
        for ($offset = -max(0, min(2, $window)); $offset <= max(0, min(2, $window)); $offset++) {
            $counter = $timeStep + $offset;
            $high = intdiv($counter, 0x100000000);
            $low = $counter % 0x100000000;
            $message = pack('N2', $high, $low);
            $hash = hash_hmac('sha1', $message, $key, true);
            $index = ord($hash[strlen($hash) - 1]) & 0x0f;
            $binary = ((ord($hash[$index]) & 0x7f) << 24)
                | ((ord($hash[$index + 1]) & 0xff) << 16)
                | ((ord($hash[$index + 2]) & 0xff) << 8)
                | (ord($hash[$index + 3]) & 0xff);
            if (hash_equals(str_pad((string)($binary % 1000000), 6, '0', STR_PAD_LEFT), $normalized)) {
                return true;
            }
        }
        return false;
    }

    public static function recoveryCodes(int $count = 10): array {
        $codes = [];
        for ($i = 0; $i < max(1, min(20, $count)); $i++) {
            $raw = strtoupper(bin2hex(random_bytes(6)));
            $codes[] = implode('-', str_split($raw, 4));
        }
        return $codes;
    }

    public static function hashRecoveryCode(string $code, string $key): string {
        $normalized = strtoupper(preg_replace('/[^A-Z0-9]/i', '', $code) ?? '');
        return hash_hmac('sha256', $normalized, $key);
    }

    private static function base32Encode(string $data): string {
        $bits = '';
        foreach (str_split($data) as $character) {
            $bits .= str_pad(decbin(ord($character)), 8, '0', STR_PAD_LEFT);
        }
        $encoded = '';
        foreach (str_split($bits, 5) as $chunk) {
            if (strlen($chunk) < 5) {
                $chunk = str_pad($chunk, 5, '0');
            }
            $encoded .= self::ALPHABET[bindec($chunk)];
        }
        return $encoded;
    }

    private static function base32Decode(string $encoded): string {
        $encoded = strtoupper(rtrim($encoded, '='));
        if ($encoded === '' || preg_match('/^[A-Z2-7]+$/', $encoded) !== 1) {
            throw new RuntimeException('Ungültiges TOTP-Geheimnis.');
        }
        $bits = '';
        foreach (str_split($encoded) as $character) {
            $position = strpos(self::ALPHABET, $character);
            if ($position === false) {
                throw new RuntimeException('Ungültiges TOTP-Geheimnis.');
            }
            $bits .= str_pad(decbin($position), 5, '0', STR_PAD_LEFT);
        }
        $decoded = '';
        foreach (str_split($bits, 8) as $chunk) {
            if (strlen($chunk) === 8) {
                $decoded .= chr(bindec($chunk));
            }
        }
        return $decoded;
    }
}
