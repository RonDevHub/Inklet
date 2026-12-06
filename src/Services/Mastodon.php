<?php
declare(strict_types=1);
namespace Inklet\Services;

use RuntimeException;

final class Mastodon {
    public static function normalizeInstance(string $instance): string {
        $parts = parse_url(trim($instance));
        if (!is_array($parts) || strtolower((string)($parts['scheme'] ?? '')) !== 'https'
            || isset($parts['user']) || isset($parts['pass']) || isset($parts['query']) || isset($parts['fragment'])
            || (isset($parts['port']) && (int)$parts['port'] !== 443)
            || (isset($parts['path']) && !in_array($parts['path'], ['', '/'], true))) {
            throw new RuntimeException('Bitte eine gültige Mastodon-Instanz mit HTTPS und ohne Pfad angeben.');
        }
        $host = strtolower(rtrim((string)($parts['host'] ?? ''), '.'));
        if ($host === '' || filter_var($host, FILTER_VALIDATE_IP)
            || preg_match('/^(?=.{1,253}$)(?:[a-z0-9](?:[a-z0-9-]{0,61}[a-z0-9])?\.)+[a-z]{2,63}$/', $host) !== 1) {
            throw new RuntimeException('Der Mastodon-Host muss ein öffentlicher Domainname sein.');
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
        return [
            'account' => is_string($account['acct'] ?? null) ? $account['acct'] : 'verbunden',
            'max_characters' => $maxCharacters,
        ];
    }

    public static function registerOAuthApplication(string $instance, string $redirectUri): array {
        $instance = self::normalizeInstance($instance);
        $response = self::requestWithToken($instance, null, '/api/v1/apps', 'POST', [
            'client_name' => 'Inklet',
            'redirect_uris' => $redirectUri,
            'scopes' => 'read:accounts write:statuses write:media',
            'website' => rtrim((string)\Inklet\Core\App::config('url'), '/'),
        ]);
        if (!is_string($response['client_id'] ?? null) || !is_string($response['client_secret'] ?? null)) {
            throw new RuntimeException('Die Instanz hat keine OAuth-App-Zugangsdaten zurückgegeben.');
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
            'scope' => 'read:accounts write:statuses write:media',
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
            throw new RuntimeException('Die Mastodon-OAuth-Antwort enthält ungültige Daten.');
        }
        $response = self::requestWithToken($instance, null, '/oauth/token', 'POST', [
            'grant_type' => 'authorization_code',
            'client_id' => $clientId,
            'client_secret' => $clientSecret,
            'redirect_uri' => $redirectUri,
            'code' => $code,
        ]);
        if (!is_string($response['access_token'] ?? null) || $response['access_token'] === '') {
            throw new RuntimeException('Die Instanz hat keinen Zugriffstoken ausgestellt.');
        }
        return $response['access_token'];
    }

    public static function renderStatus(string $template, string $title, string $url): string {
        return trim(strtr($template, ['{title}' => $title, '{url}' => $url]));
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
            throw new RuntimeException('Der Mastodon-Medienanhang ist ungültig oder zu groß.');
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
            throw new RuntimeException('Mastodon hat keine Medienkennung zurückgegeben.');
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
            throw new RuntimeException('Mastodon-Zugangsdaten und Beitragstext dürfen nicht leer sein.');
        }
        $capabilities = self::verify($instance, $token);
        if (mb_strlen($status) > $capabilities['max_characters']) {
            throw new RuntimeException('Der Mastodon-Beitrag überschreitet das Limit von '
                . $capabilities['max_characters'] . ' Zeichen.');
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
            throw new RuntimeException('Mastodon hat keine Beitragskennung zurückgegeben.');
        }
        return ['id' => $response['id']];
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
        array $additionalHeaders = []
    ): array {
        if ($token !== null && preg_match('/[\r\n]/', $token) === 1) {
            throw new RuntimeException('Das Mastodon-Zugriffstoken enthält ungültige Zeichen.');
        }
        $instance = self::normalizeInstance($instance);
        $host = (string)parse_url($instance, PHP_URL_HOST);
        $addresses = self::publicAddresses($host);
        $resolve = [self::pinnedResolution($host, $addresses)];
        $curl = curl_init($instance . $path);
        if ($curl === false) {
            throw new RuntimeException('Mastodon-Verbindung konnte nicht gestartet werden.');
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
            throw new RuntimeException('Mastodon-Verbindung fehlgeschlagen: ' . ($curlError ?: 'Netzwerkfehler'));
        }
        if ($code < 200 || $code >= 300) {
            throw new RuntimeException('Mastodon hat HTTP ' . $code . ' zurückgegeben.');
        }
        $data = json_decode($body, true);
        if (!is_array($data)) {
            throw new RuntimeException('Mastodon hat eine ungültige API-Antwort zurückgegeben.');
        }
        return $data;
    }

    private static function publicAddresses(string $host): array {
        $records = dns_get_record($host, DNS_A | DNS_AAAA);
        if (!is_array($records) || $records === []) {
            throw new RuntimeException('Der Mastodon-Host konnte nicht aufgelöst werden.');
        }
        $addresses = [];
        foreach ($records as $record) {
            $address = $record['ip'] ?? $record['ipv6'] ?? null;
            if (!is_string($address)) {
                continue;
            }
            if (filter_var($address, FILTER_VALIDATE_IP, FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE) === false) {
                throw new RuntimeException('Die Mastodon-Instanz verweist auf eine nicht öffentliche IP-Adresse.');
            }
            $addresses[] = $address;
        }
        if ($addresses === []) {
            throw new RuntimeException('Der Mastodon-Host besitzt keine öffentliche IP-Adresse.');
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
