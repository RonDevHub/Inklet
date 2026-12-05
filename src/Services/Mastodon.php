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

    public static function renderStatus(string $template, string $title, string $url): string {
        return trim(strtr($template, ['{title}' => $title, '{url}' => $url]));
    }

    public static function publish(string $instance, string $token, string $status, string $idempotencyKey): array {
        $instance = self::normalizeInstance($instance);
        if (trim($token) === '' || trim($status) === '') {
            throw new RuntimeException('Mastodon-Zugangsdaten und Beitragstext dürfen nicht leer sein.');
        }
        $capabilities = self::verify($instance, $token);
        if (mb_strlen($status) > $capabilities['max_characters']) {
            throw new RuntimeException('Der Mastodon-Beitrag überschreitet das Limit von '
                . $capabilities['max_characters'] . ' Zeichen.');
        }
        $response = self::request(
            $instance,
            $token,
            '/api/v1/statuses',
            'POST',
            ['status' => $status],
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
        if (preg_match('/[\r\n]/', $token) === 1) {
            throw new RuntimeException('Das Mastodon-Zugriffstoken enthält ungültige Zeichen.');
        }
        $host = (string)parse_url($instance, PHP_URL_HOST);
        $addresses = self::publicAddresses($host);
        $resolve = array_map(
            static fn(string $address): string => $host . ':443:' . (str_contains($address, ':') ? '[' . $address . ']' : $address),
            $addresses
        );
        $curl = curl_init($instance . $path);
        if ($curl === false) {
            throw new RuntimeException('Mastodon-Verbindung konnte nicht gestartet werden.');
        }
        $headers = array_merge(
            ['Authorization: Bearer ' . $token, 'Accept: application/json'],
            $additionalHeaders
        );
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
            $options[CURLOPT_POSTFIELDS] = http_build_query($fields);
            $options[CURLOPT_HTTPHEADER][] = 'Content-Type: application/x-www-form-urlencoded';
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
}
