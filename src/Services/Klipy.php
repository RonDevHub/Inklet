<?php
declare(strict_types=1);
namespace Inklet\Services;

use Inklet\Core\Security;

final class Klipy {
    private const API_KEY_SETTING = 'klipy_api_key_encrypted';

    public static function isConfigured(): bool {
        return setting(self::API_KEY_SETTING) !== '';
    }

    public static function clientKey(): ?string {
        $encryptedKey = setting(self::API_KEY_SETTING);
        return $encryptedKey === '' ? null : Security::decrypt($encryptedKey);
    }
}
