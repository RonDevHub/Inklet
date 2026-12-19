<?php
declare(strict_types=1);
namespace Inklet\Services;

use Inklet\Core\App;
use lbuchs\WebAuthn\WebAuthn;
use RuntimeException;
use stdClass;

final class Passkeys {
    public static function webAuthn(): WebAuthn {
        [, $rpId] = self::relyingParty();
        return new WebAuthn(
            trim((string)setting('service_name', 'Inklet')) ?: 'Inklet',
            $rpId,
            ['none'],
            true
        );
    }

    public static function expectedOrigin(): string {
        [$origin] = self::relyingParty();
        return $origin;
    }

    public static function userHandle(int $userId): string {
        return hash_hmac('sha256', 'passkey-user:' . $userId, (string)App::config('key'), true);
    }

    public static function decodeBase64Url(string $value): string {
        if ($value === '' || preg_match('/^[A-Za-z0-9_-]+$/', $value) !== 1) {
            throw new \InvalidArgumentException('Invalid base64url value.');
        }
        $decoded = base64_decode(
            strtr($value, '-_', '+/') . str_repeat('=', (4 - strlen($value) % 4) % 4),
            true
        );
        if (!is_string($decoded) || $decoded === '') {
            throw new \InvalidArgumentException('Invalid base64url value.');
        }
        return $decoded;
    }

    public static function encodeBase64Url(string $value): string {
        return rtrim(strtr(base64_encode($value), '+/', '-_'), '=');
    }

    public static function assertExactOrigin(string $clientDataJson): void {
        $clientData = json_decode($clientDataJson, false, 512, JSON_THROW_ON_ERROR);
        if (!$clientData instanceof stdClass
            || !is_string($clientData->origin ?? null)
            || !hash_equals(self::expectedOrigin(), $clientData->origin)
            || ($clientData->crossOrigin ?? false) === true) {
            throw new \InvalidArgumentException('Invalid WebAuthn origin.');
        }
    }

    private static function relyingParty(): array {
        $url = App::config('url');
        if (!is_string($url) || !App::validPublicUrl($url)) {
            throw new RuntimeException('Passkeys require a valid HTTPS public URL.');
        }
        $parts = parse_url($url);
        if (!is_array($parts) || !is_string($parts['scheme'] ?? null) || !is_string($parts['host'] ?? null)) {
            throw new RuntimeException('Passkeys require a valid public origin.');
        }
        $scheme = strtolower($parts['scheme']);
        $host = strtolower($parts['host']);
        $origin = $scheme . '://' . $host;
        $port = $parts['port'] ?? null;
        if (is_int($port) && !(($scheme === 'https' && $port === 443) || ($scheme === 'http' && $port === 80))) {
            $origin .= ':' . $port;
        }
        return [$origin, $host];
    }
}
