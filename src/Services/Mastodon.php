<?php
declare(strict_types=1);
namespace Inklet\Services;

use RuntimeException;

final class MastodonStatusNotFound extends RuntimeException {}

final class Mastodon {
    public static function normalizeInstance(string $instance): string {
        $parts = parse_url(trim($instance));
        if (!is_array($parts) || strtolower((string)($parts['scheme'] ?? '')) !== 'https'
            || isset($parts['user']) || isset($parts['pass']) || isset($parts['query']) || isset($parts['fragment'])
            || (isset($parts['port']) && (int)$parts['port'] !== 443)
            || (isset($parts['path']) && !in_array($parts['path'], ['', '/'], true))) {
            throw new RuntimeException('Please provide a valid Mastodon instance using HTTPS and without a path.');
        }
        $host = strtolower(rtrim((string)($parts['host'] ?? ''), '.'));
        if ($host === '' || filter_var($host, FILTER_VALIDATE_IP)
            || preg_match('/^(?=.{1,253}$)(?:[a-z0-9](?:[a-z0-9-]{0,61}[a-z0-9])?\.)+[a-z]{2,63}$/', $host) !== 1) {
            throw new RuntimeException('The Mastodon host must be a public domain name.');
        }
        return 'https://' . $host;
    }

    public static function verify(string $instance, string $token): array {
        $instance = self::normalizeInstance($instance);
        $account = self::request($instance, $token, '/api/v1/accounts/verify_credentials');
        $maxCharacters = 500;
        try {
            $metadata = self::request($instance, $token, '/api/v2/instance');
            $configuredLimit = $metadata['configuration']['statuses']['max_characters'] ?? null;
            if (is_int($configuredLimit) && $configuredLimit > 0) {
                $maxCharacters = $configuredLimit;
            }
        } catch (RuntimeException) {
            // Older compatible instances may not expose the v2 instance endpoint.
        }
        $profileUrl = self::safeHttpsUrl($account['url'] ?? null);
        if ($profileUrl !== null
            && strtolower((string)parse_url($profileUrl, PHP_URL_HOST))
                !== strtolower((string)parse_url($instance, PHP_URL_HOST))) {
            $profileUrl = null;
        }
        return [
            'account' => is_string($account['acct'] ?? null) ? $account['acct'] : 'verbunden',
            'max_characters' => $maxCharacters,
            'profile_url' => $profileUrl,
            'avatar_url' => self::safeHttpsUrl($account['avatar'] ?? null),
        ];
    }

    public static function profileUrl(string $instance, string $handle): string {
        $instance = self::normalizeInstance($instance);
        $localHandle = explode('@', ltrim($handle, '@'), 2)[0];
        return $instance . '/@' . rawurlencode($localHandle);
    }

    public static function safeProfileUrl(string $instance, string $handle, mixed $storedUrl = null): ?string {
        try {
            $instance = self::normalizeInstance($instance);
        } catch (RuntimeException) {
            return null;
        }
        $storedUrl = self::safeHttpsUrl($storedUrl);
        if ($storedUrl !== null
            && strtolower((string)parse_url($storedUrl, PHP_URL_HOST))
                === strtolower((string)parse_url($instance, PHP_URL_HOST))) {
            return $storedUrl;
        }
        return self::profileUrl($instance, $handle);
    }

    public static function statusUrl(string $instance, string $handle, string $statusId): ?string {
        if ($statusId === '' || preg_match('/^[a-zA-Z0-9_-]{1,200}$/', $statusId) !== 1) {
            return null;
        }
        return self::profileUrl($instance, $handle) . '/' . rawurlencode($statusId);
    }

    public static function safeStatusUrl(string $instance, string $handle, string $statusId): ?string {
        try {
            return self::statusUrl($instance, $handle, $statusId);
        } catch (RuntimeException) {
            return null;
        }
    }

    public static function safeHttpsUrl(mixed $value): ?string {
        if (!is_string($value) || strlen($value) > 2000 || filter_var($value, FILTER_VALIDATE_URL) === false) {
            return null;
        }
        $parts = parse_url($value);
        if (!is_array($parts) || strtolower((string)($parts['scheme'] ?? '')) !== 'https'
            || empty($parts['host']) || isset($parts['user']) || isset($parts['pass'])) {
            return null;
        }
        return $value;
    }

    public static function registerOAuthApplication(string $instance, string $redirectUri): array {
        $instance = self::normalizeInstance($instance);
        $response = self::requestWithToken($instance, null, '/api/v1/apps', 'POST', [
            'client_name' => 'Inklet',
            'redirect_uris' => $redirectUri,
            'scopes' => 'read:accounts read:statuses write:statuses write:media',
            'website' => rtrim((string)\Inklet\Core\App::config('url'), '/'),
        ]);
        if (!is_string($response['client_id'] ?? null) || !is_string($response['client_secret'] ?? null)) {
            throw new RuntimeException('The instance did not return any OAuth app credentials.');
        }
        return ['client_id' => $response['client_id'], 'client_secret' => $response['client_secret']];
    }

    public static function authorizationUrl(
        string $instance,
        string $clientId,
        string $redirectUri,
        string $state
    ): string {
        $instance = self::normalizeInstance($instance);
        return $instance . '/oauth/authorize?' . http_build_query([
            'response_type' => 'code',
            'client_id' => $clientId,
            'redirect_uri' => $redirectUri,
            'scope' => 'read:accounts read:statuses write:statuses write:media',
            'state' => $state,
        ], '', '&', PHP_QUERY_RFC3986);
    }

    public static function exchangeOAuthCode(
        string $instance,
        string $clientId,
        string $clientSecret,
        string $code,
        string $redirectUri
    ): string {
        $instance = self::normalizeInstance($instance);
        if (strlen($code) > 2048 || preg_match('/[\r\n]/', $clientId . $clientSecret . $code) === 1) {
            throw new RuntimeException('The Mastodon OAuth response contains invalid data.');
        }
        $response = self::requestWithToken($instance, null, '/oauth/token', 'POST', [
            'grant_type' => 'authorization_code',
            'client_id' => $clientId,
            'client_secret' => $clientSecret,
            'redirect_uri' => $redirectUri,
            'code' => $code,
        ]);
        if (!is_string($response['access_token'] ?? null) || $response['access_token'] === '') {
            throw new RuntimeException('The instance has not issued an access token.');
        }
        return $response['access_token'];
    }

    public static function renderStatus(string $template, string $title, string $url): string {
        return trim(strtr($template, ['{title}' => $title, '{url}' => $url]));
    }

    public static function statusExists(string $instance, string $token, string $statusId): bool {
        if (preg_match('/^[a-zA-Z0-9_-]{1,200}$/', $statusId) !== 1) {
            throw new RuntimeException('The saved Mastodon post ID is invalid.');
        }
        try {
            $status = self::requestWithToken(
                self::normalizeInstance($instance),
                $token,
                '/api/v1/statuses/' . rawurlencode($statusId),
                'GET',
                [],
                [],
                true
            );
        } catch (MastodonStatusNotFound) {
            return false;
        }
        if (!is_string($status['id'] ?? null) || $status['id'] !== $statusId) {
            throw new RuntimeException('Mastodon returned a different post than requested.');
        }
        return true;
    }

    public static function uploadMedia(
        string $instance,
        string $token,
        string $filePath,
        string $mimeType,
        string $description = ''
    ): string {
        if (!is_file($filePath) || filesize($filePath) === false
            || (int)filesize($filePath) > 25 * 1024 * 1024
            || !in_array($mimeType, ['image/jpeg', 'image/png', 'image/webp', 'image/gif', 'audio/ogg', 'application/ogg'], true)
            || mb_strlen($description) > 1500) {
            throw new RuntimeException('The Mastodon media attachment is invalid or too large.');
        }
        $response = self::request(
            self::normalizeInstance($instance),
            $token,
            '/api/v2/media',
            'POST',
            [
                'file' => new \CURLFile($filePath, $mimeType, basename($filePath)),
                'description' => $description,
            ]
        );
        if (!is_string($response['id'] ?? null) || $response['id'] === '') {
            throw new RuntimeException('Mastodon did not return a media identifier.');
        }
        return $response['id'];
    }

    public static function publish(
        string $instance,
        string $token,
        string $status,
        string $idempotencyKey,
        array $mediaIds = []
    ): array {
        $instance = self::normalizeInstance($instance);
        if (trim($token) === '' || trim($status) === '') {
            throw new RuntimeException('Mastodon access credentials and post text must not be empty.');
        }
        $capabilities = self::verify($instance, $token);
        if (mb_strlen($status) > $capabilities['max_characters']) {
            throw new RuntimeException('The Mastodon post exceeds the limit of '
            . $capabilities['max_characters'] . ' characters.');
        }
        $fields = ['status' => $status];
        foreach (array_slice($mediaIds, 0, 4) as $index => $mediaId) {
            if (is_string($mediaId) && $mediaId !== '') {
                $fields['media_ids[' . $index . ']'] = $mediaId;
            }
        }
        $response = self::request(
            $instance,
            $token,
            '/api/v1/statuses',
            'POST',
            $fields,
            ['Idempotency-Key: ' . hash('sha256', $idempotencyKey)]
        );
        if (!is_string($response['id'] ?? null) || $response['id'] === '') {
            throw new RuntimeException('Mastodon did not return a post identifier.');
        }
        $statusUrl = self::safeHttpsUrl($response['url'] ?? null);
        if ($statusUrl !== null
            && strtolower((string)parse_url($statusUrl, PHP_URL_HOST))
                !== strtolower((string)parse_url($instance, PHP_URL_HOST))) {
            $statusUrl = null;
        }
        return [
            'id' => $response['id'],
            'url' => $statusUrl,
        ];
    }

    private static function request(
        string $instance,
        string $token,
        string $path,
        string $method = 'GET',
        array $fields = [],
        array $additionalHeaders = []
    ): array {
        return self::requestWithToken($instance, $token, $path, $method, $fields, $additionalHeaders);
    }

    private static function requestWithToken(
        string $instance,
        ?string $token,
        string $path,
        string $method = 'GET',
        array $fields = [],
        array $additionalHeaders = [],
        bool $statusNotFoundIsExpected = false
    ): array {
        if ($token !== null && preg_match('/[\r\n]/', $token) === 1) {
            throw new RuntimeException('The Mastodon access token contains invalid characters.');
        }
        $instance = self::normalizeInstance($instance);
        $host = (string)parse_url($instance, PHP_URL_HOST);
        $addresses = self::publicAddresses($host);
        $resolve = [self::pinnedResolution($host, $addresses)];
        $curl = curl_init($instance . $path);
        if ($curl === false) {
            throw new RuntimeException('Could not establish a connection to Mastodon.');
        }
        $headers = ['Accept: application/json'];
        if ($token !== null) {
            $headers[] = 'Authorization: Bearer ' . $token;
        }
        $headers = array_merge($headers, $additionalHeaders);
        $options = [
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_CONNECTTIMEOUT => 8,
            CURLOPT_TIMEOUT => 20,
            CURLOPT_FOLLOWLOCATION => false,
            CURLOPT_PROTOCOLS => CURLPROTO_HTTPS,
            CURLOPT_SSL_VERIFYPEER => true,
            CURLOPT_SSL_VERIFYHOST => 2,
            CURLOPT_PROXY => '',
            CURLOPT_RESOLVE => $resolve,
            CURLOPT_HTTPHEADER => $headers,
        ];
        if ($method === 'POST') {
            $options[CURLOPT_POST] = true;
            $multipart = count(array_filter($fields, static fn(mixed $value): bool => $value instanceof \CURLFile)) > 0;
            $options[CURLOPT_POSTFIELDS] = $multipart ? $fields : http_build_query($fields);
            if (!$multipart) {
                $options[CURLOPT_HTTPHEADER][] = 'Content-Type: application/x-www-form-urlencoded';
            }
        }
        curl_setopt_array($curl, $options);
        $body = curl_exec($curl);
        $code = (int)curl_getinfo($curl, CURLINFO_RESPONSE_CODE);
        $curlError = curl_error($curl);
        curl_close($curl);
        if ($body === false) {
            throw new RuntimeException('Mastodon connection failed: ' . ($curlError ?: 'Network error'));
        }
        if ($code === 404 && $statusNotFoundIsExpected) {
            throw new MastodonStatusNotFound('Mastodon post not found.');
        }
        if ($code < 200 || $code >= 300) {
            throw new RuntimeException('Mastodon returned HTTP ' . $code . '.');
        }
        $data = json_decode($body, true);
        if (!is_array($data)) {
            throw new RuntimeException('Mastodon returned an invalid API response.');
        }
        return $data;
    }

    private static function publicAddresses(string $host): array {
        $records = dns_get_record($host, DNS_A | DNS_AAAA);
        if (!is_array($records) || $records === []) {
            throw new RuntimeException('The Mastodon host could not be resolved.');
        }
        $addresses = [];
        foreach ($records as $record) {
            $address = $record['ip'] ?? $record['ipv6'] ?? null;
            if (!is_string($address)) {
                continue;
            }
            if (filter_var($address, FILTER_VALIDATE_IP, FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE) === false) {
                throw new RuntimeException('The Mastodon instance points to a non-public IP address.');
            }
            $addresses[] = $address;
        }
        if ($addresses === []) {
            throw new RuntimeException('The Mastodon host does not have a public IP address.');
        }
        return array_values(array_unique($addresses));
    }

    private static function pinnedResolution(string $host, array $addresses): string {
        return $host . ':443:' . implode(',', array_map(
            static fn(string $address): string => str_contains($address, ':') ? '[' . $address . ']' : $address,
            $addresses
        ));
    }
}
