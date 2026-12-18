<?php
declare(strict_types=1);
namespace Inklet\Services;

use Inklet\Core\App;
use Inklet\Core\Database;
use Inklet\Core\Security;
use RuntimeException;

final class Captcha {
    public static function configuration(): array {
        $query = Database::connection()->query('SELECT * FROM captcha_configuration WHERE id=1');
        $configuration = $query->fetch() ?: [
            'provider' => 'none',
            'site_key' => '',
            'secret_encrypted' => '',
            'login_enabled' => 0,
            'registration_enabled' => 0,
        ];
        $endpointQuery = Database::connection()->query(
            'SELECT cap_endpoint FROM captcha_provider_settings WHERE id=1'
        );
        $configuration['cap_endpoint'] = (string)($endpointQuery->fetchColumn() ?: '');
        return $configuration;
    }

    public static function configurationFor(string $context): array {
        $configuration = self::configuration();
        if ($context === 'report' && !self::hasRequiredConfiguration($configuration)) {
            $configuration['provider'] = 'self_hosted';
        }
        return $configuration;
    }

    public static function enabledFor(string $context): bool {
        if ($context === 'report') {
            return true;
        }
        if ($context === 'under_attack') {
            return UnderAttack::isActive();
        }
        $configuration = self::configuration();
        $flag = $context === 'registration' ? 'registration_enabled' : 'login_enabled';
        return $configuration['provider'] !== 'none'
            && (int)$configuration[$flag] === 1;
    }

    public static function isConfigured(): bool {
        return self::hasRequiredConfiguration(self::configuration());
    }

    public static function hasRequiredConfiguration(array $configuration): bool {
        return match ($configuration['provider'] ?? 'none') {
            'self_hosted' => true,
            'turnstile', 'hcaptcha' => (string)($configuration['site_key'] ?? '') !== ''
                && (string)($configuration['secret_encrypted'] ?? '') !== '',
            'cap' => (string)($configuration['site_key'] ?? '') !== ''
                && (string)($configuration['secret_encrypted'] ?? '') !== ''
                && (string)($configuration['cap_endpoint'] ?? '') !== '',
            default => false,
        };
    }

    public static function provider(): string {
        return (string)self::configuration()['provider'];
    }

    public static function siteKey(): string {
        return (string)self::configuration()['site_key'];
    }

    public static function capWidgetEndpoint(): string {
        $configuration = self::configuration();
        if ($configuration['cap_endpoint'] === '' || $configuration['site_key'] === '') {
            return '';
        }
        return rtrim((string)$configuration['cap_endpoint'], '/') . '/'
            . rawurlencode((string)$configuration['site_key']) . '/';
    }

    public static function capAssetsBase(): string {
        $endpoint = (string)self::configuration()['cap_endpoint'];
        return $endpoint === '' ? '' : rtrim($endpoint, '/') . '/assets';
    }

    public static function capWidgetScriptUrl(): string {
        $assetsBase = self::capAssetsBase();
        return $assetsBase === '' ? '' : $assetsBase . '/widget.js';
    }

    public static function challenge(string $context): ?array {
        $configuration = self::configurationFor($context);
        $enabled = $context === 'report' || ($context === 'admin_test'
            ? $configuration['provider'] !== 'none'
            : self::enabledFor($context));
        if (!$enabled || $configuration['provider'] !== 'self_hosted') {
            return null;
        }
        $left = random_int(2, 9);
        $right = random_int(2, 9);
        $nonce = bin2hex(random_bytes(24));
        $_SESSION['_captcha_challenges'][$context] = [
            'nonce' => $nonce,
            'answer_hash' => hash_hmac('sha256', $nonce . ':' . ($left + $right), (string)App::config('key')),
            'expires_at' => time() + 300,
        ];
        return ['question' => $left . ' + ' . $right . ' = ?', 'nonce' => $nonce];
    }

    public static function verify(string $context): bool {
        if (in_array($context, ['login', 'registration'], true)
            && UnderAttack::isActive() && UnderAttack::isVerified()) {
            return true;
        }
        $configuration = self::configurationFor($context);
        $enabled = $context === 'report' || ($context === 'admin_test'
            ? $configuration['provider'] !== 'none'
            : self::enabledFor($context));
        if (!$enabled) {
            return true;
        }
        if ($configuration['provider'] === 'self_hosted') {
            $challenge = $_SESSION['_captcha_challenges'][$context] ?? null;
            unset($_SESSION['_captcha_challenges'][$context]);
            $nonce = $_POST['captcha_nonce'] ?? '';
            $answer = $_POST['captcha_answer'] ?? '';
            if (!is_array($challenge) || (int)($challenge['expires_at'] ?? 0) < time()
                || !is_string($nonce) || !is_string($answer)
                || !is_string($challenge['nonce'] ?? null) || !is_string($challenge['answer_hash'] ?? null)
                || !hash_equals($challenge['nonce'], $nonce)
                || preg_match('/^\d{1,2}$/', trim($answer)) !== 1) {
                return false;
            }
            $candidate = hash_hmac('sha256', $nonce . ':' . trim($answer), (string)App::config('key'));
            return hash_equals($challenge['answer_hash'], $candidate);
        }
        if ($configuration['site_key'] === '' || $configuration['secret_encrypted'] === ''
            || ($configuration['provider'] === 'cap' && $configuration['cap_endpoint'] === '')) {
            return false;
        }
        $field = match ($configuration['provider']) {
            'turnstile' => 'cf-turnstile-response',
            'hcaptcha' => 'h-captcha-response',
            'cap' => 'cap-token',
            default => '',
        };
        if ($field === '') {
            throw new RuntimeException('Unknown CAPTCHA provider.');
        }
        $response = $_POST[$field] ?? '';
        if (!is_string($response) || $response === '' || strlen($response) > 4096) {
            return false;
        }
        $endpoint = match ($configuration['provider']) {
            'turnstile' => 'https://challenges.cloudflare.com/turnstile/v0/siteverify',
            'hcaptcha' => 'https://api.hcaptcha.com/siteverify',
            'cap' => rtrim((string)$configuration['cap_endpoint'], '/') . '/'
                . rawurlencode((string)$configuration['site_key']) . '/siteverify',
            default => throw new RuntimeException('Unknown CAPTCHA provider.'),
        };
        $isCap = $configuration['provider'] === 'cap';
        $postBody = $isCap
            ? json_encode([
                'secret' => Security::decrypt((string)$configuration['secret_encrypted']),
                'response' => $response,
            ])
            : http_build_query([
                'secret' => Security::decrypt((string)$configuration['secret_encrypted']),
                'response' => $response,
                'remoteip' => (string)($_SERVER['REMOTE_ADDR'] ?? ''),
            ]);
        if ($postBody === false) {
            return false;
        }
        $curl = curl_init($endpoint);
        if ($curl === false) {
            throw new RuntimeException('CAPTCHA check could not be started.');
        }
        $options = [
            CURLOPT_POST => true,
            CURLOPT_POSTFIELDS => $postBody,
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_CONNECTTIMEOUT => 5,
            CURLOPT_TIMEOUT => 10,
            CURLOPT_FOLLOWLOCATION => false,
            CURLOPT_PROTOCOLS => CURLPROTO_HTTPS,
            CURLOPT_SSL_VERIFYPEER => true,
            CURLOPT_SSL_VERIFYHOST => 2,
            CURLOPT_HTTPHEADER => [
                'Content-Type: ' . ($isCap ? 'application/json' : 'application/x-www-form-urlencoded'),
            ],
        ];
        curl_setopt_array($curl, $options);
        $body = curl_exec($curl);
        $code = (int)curl_getinfo($curl, CURLINFO_RESPONSE_CODE);
        $curlError = curl_error($curl);
        curl_close($curl);
        if ($body === false || $code < 200 || $code >= 300) {
            error_log('Inklet CAPTCHA verification failed (' . ($body === false ? 'network' : 'HTTP ' . $code) . ').');
            if ($body === false && $curlError === '') {
                error_log('Inklet CAPTCHA verification returned no response body.');
            }
            return false;
        }
        $result = json_decode($body, true);
        if (!is_array($result) || ($result['success'] ?? false) !== true) {
            return false;
        }
        if ($isCap) {
            return true;
        }
        $expectedHost = parse_url((string)App::config('url'), PHP_URL_HOST);
        $verifiedHost = $result['hostname'] ?? null;
        return is_string($expectedHost) && is_string($verifiedHost)
            && hash_equals(strtolower($expectedHost), strtolower($verifiedHost));
    }

    public static function contentSecurityPolicy(): array {
        return match (self::provider()) {
            'turnstile' => [
                'img' => ['https://challenges.cloudflare.com'],
                'script' => ['https://challenges.cloudflare.com'],
                'frame' => ['https://challenges.cloudflare.com'],
                'connect' => ['https://challenges.cloudflare.com'],
            ],
            'hcaptcha' => [
                'img' => ['https://hcaptcha.com', 'https://*.hcaptcha.com'],
                'script' => ['https://js.hcaptcha.com', 'https://hcaptcha.com', 'https://*.hcaptcha.com'],
                'frame' => ['https://hcaptcha.com', 'https://*.hcaptcha.com'],
                'connect' => ['https://hcaptcha.com', 'https://*.hcaptcha.com'],
            ],
            'cap' => [
                'img' => [],
                'script' => [self::capEndpointOrigin(), "'wasm-unsafe-eval'"],
                'frame' => [],
                'connect' => [self::capEndpointOrigin()],
                'worker' => ['blob:'],
            ],
            'self_hosted' => ['img' => [], 'script' => [], 'frame' => [], 'connect' => []],
            default => ['img' => [], 'script' => [], 'frame' => [], 'connect' => [], 'worker' => []],
        };
    }

    private static function capEndpointOrigin(): string {
        $endpoint = (string)self::configuration()['cap_endpoint'];
        $parts = parse_url($endpoint);
        if (!is_array($parts) || !isset($parts['scheme'], $parts['host'])) {
            return "'self'";
        }
        return $parts['scheme'] . '://' . $parts['host']
            . (isset($parts['port']) ? ':' . $parts['port'] : '');
    }
}
