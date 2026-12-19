<?php
declare(strict_types=1);
namespace Inklet\Services;

use RuntimeException;

final class BlueskyRecordNotFound extends RuntimeException {}

final class Bluesky {
    public static function normalizeServiceUrl(string $value): string {
        $value = trim($value);
        if ($value === '') {
            $value = 'https://bsky.social';
        }
        $parts = parse_url($value);
        if (!is_array($parts) || strtolower((string)($parts['scheme'] ?? '')) !== 'https'
            || isset($parts['user']) || isset($parts['pass']) || isset($parts['query']) || isset($parts['fragment'])
            || (isset($parts['port']) && (int)$parts['port'] !== 443)
            || (isset($parts['path']) && !in_array($parts['path'], ['', '/'], true))) {
            throw new RuntimeException('Please provide a valid Bluesky PDS address using HTTPS and without a path.');
        }
        $host = strtolower(rtrim((string)($parts['host'] ?? ''), '.'));
        if ($host === '' || filter_var($host, FILTER_VALIDATE_IP)
            || preg_match('/^(?=.{1,253}$)(?:[a-z0-9](?:[a-z0-9-]{0,61}[a-z0-9])?\.)+[a-z]{2,63}$/', $host) !== 1) {
            throw new RuntimeException('The Bluesky PDS host must be a public domain name.');
        }
        return 'https://' . $host;
    }

    public static function normalizeHandle(string $handle): string {
        $handle = strtolower(trim($handle));
        $handle = ltrim($handle, '@');
        if (preg_match('/^(?=.{3,253}$)(?:[a-z0-9](?:[a-z0-9-]{0,61}[a-z0-9])?\.)+[a-z](?:[a-z0-9-]{0,61}[a-z0-9])?$/', $handle) !== 1) {
            throw new RuntimeException('Please provide a valid Bluesky handle, such as name.bsky.social.');
        }
        return $handle;
    }

    public static function renderPost(string $template, string $title, string $url): string {
        return trim(strtr($template, ['{title}' => $title, '{url}' => $url]));
    }

    public static function linkFacets(string $text): array {
        if (preg_match_all('~https?://[^\s<>"\']+~u', $text, $matches, PREG_OFFSET_CAPTURE) === false) {
            return [];
        }
        $facets = [];
        foreach ($matches[0] as [$candidate, $byteStart]) {
            $url = rtrim($candidate, '.,!?;:');
            while (str_ends_with($url, ')') && substr_count($url, '(') < substr_count($url, ')')) {
                $url = substr($url, 0, -1);
            }
            if ($url === '' || strlen($url) > 2048) {
                continue;
            }
            $parts = parse_url($url);
            if (!is_array($parts) || !in_array(strtolower((string)($parts['scheme'] ?? '')), ['http', 'https'], true)
                || empty($parts['host'])) {
                continue;
            }
            $facets[] = [
                'index' => [
                    'byteStart' => $byteStart,
                    'byteEnd' => $byteStart + strlen($url),
                ],
                'features' => [[
                    '$type' => 'app.bsky.richtext.facet#link',
                    'uri' => $url,
                ]],
            ];
        }
        return $facets;
    }

    public static function profileUrl(string $handle): string {
        return 'https://bsky.app/profile/' . rawurlencode(self::normalizeHandle($handle));
    }

    public static function postUrl(string $uri): ?string {
        if (preg_match(
            '~^at://(did:[a-z0-9]+:[A-Za-z0-9._:%-]+)/app\.bsky\.feed\.post/([A-Za-z0-9._-]+)$~',
            $uri,
            $matches
        ) !== 1) {
            return null;
        }
        return 'https://bsky.app/profile/' . $matches[1] . '/post/' . rawurlencode($matches[2]);
    }

    public static function verify(string $serviceUrl, string $handle, string $appPassword): array {
        $handle = self::normalizeHandle($handle);
        $session = self::createSession($serviceUrl, $handle, $appPassword);
        $avatarUrl = null;
        $profileLoaded = false;
        $profileError = null;
        $profileServices = [
            ['https://public.api.bsky.app', null],
            ['https://bsky.social', (string)$session['accessJwt']],
            [self::normalizeServiceUrl($serviceUrl), (string)$session['accessJwt']],
        ];
        $seenProfileServices = [];
        foreach ($profileServices as [$profileService, $profileToken]) {
            if (isset($seenProfileServices[$profileService])) {
                continue;
            }
            $seenProfileServices[$profileService] = true;
            try {
                $profile = self::request(
                    $profileService,
                    $profileToken,
                    '/xrpc/app.bsky.actor.getProfile?actor=' . rawurlencode((string)$session['did']),
                    'GET'
                );
                $avatarUrl = self::safeHttpsUrl($profile['avatar'] ?? null);
                $profileLoaded = true;
                break;
            } catch (RuntimeException $error) {
                $profileError = $error;
            }
        }
        if (!$profileLoaded && $profileError !== null) {
            error_log('Bluesky profile metadata could not be loaded: ' . $profileError->getMessage());
        }
        return [
            'handle' => $handle,
            'did' => (string)$session['did'],
            'accessJwt' => (string)$session['accessJwt'],
            'profile_url' => self::profileUrl($handle),
            'avatar_url' => $avatarUrl,
            'profile_loaded' => $profileLoaded,
        ];
    }

    public static function publish(
        string $serviceUrl,
        string $handle,
        string $did,
        string $appPassword,
        string $text,
        array $mediaPaths = [],
        ?array $externalCard = null
    ): array {
        $handle = self::normalizeHandle($handle);
        $session = self::createSession($serviceUrl, $handle, $appPassword);
        $sessionDid = (string)$session['did'];
        if ($did !== '' && $did !== $sessionDid) {
            throw new RuntimeException('The Bluesky account did not match the saved account.');
        }
        $text = trim($text);
        if ($text === '' || mb_strlen($text) > 300) {
            throw new RuntimeException('A Bluesky post must contain between 1 and 300 characters.');
        }
        $images = [];
        foreach (array_slice($mediaPaths, 0, 4) as $media) {
            if (!is_array($media) || !isset($media['path'], $media['mime_type'])) {
                continue;
            }
            $path = (string)$media['path'];
            $mimeType = (string)$media['mime_type'];
            $images[] = [
                'alt' => '',
                'image' => self::uploadImageBlob(
                    $serviceUrl,
                    (string)$session['accessJwt'],
                    $path,
                    $mimeType
                ),
            ];
        }
        $record = [
            '$type' => 'app.bsky.feed.post',
            'text' => $text,
            'createdAt' => gmdate('Y-m-d\TH:i:s\Z'),
        ];
        $facets = self::linkFacets($text);
        if ($facets !== []) {
            $record['facets'] = $facets;
        }
        if ($images !== []) {
            $record['embed'] = ['$type' => 'app.bsky.embed.images', 'images' => $images];
        } elseif ($externalCard !== null) {
            $thumbnail = $externalCard['thumbnail'] ?? null;
            if (!is_array($thumbnail) || !isset($thumbnail['path'], $thumbnail['mime_type'])) {
                throw new RuntimeException('The Bluesky link preview image is unavailable.');
            }
            $thumbBlob = self::uploadImageBlob(
                $serviceUrl,
                (string)$session['accessJwt'],
                (string)$thumbnail['path'],
                (string)$thumbnail['mime_type']
            );
            $record['embed'] = self::externalEmbed(
                (string)($externalCard['uri'] ?? ''),
                (string)($externalCard['title'] ?? ''),
                (string)($externalCard['description'] ?? ''),
                $thumbBlob
            );
        }
        $response = self::request(
            $serviceUrl,
            (string)$session['accessJwt'],
            '/xrpc/com.atproto.repo.createRecord',
            'POST',
            json_encode([
                'repo' => $sessionDid,
                'collection' => 'app.bsky.feed.post',
                'record' => $record,
            ], JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE)
        );
        if (!is_string($response['uri'] ?? null) || $response['uri'] === '') {
            throw new RuntimeException('Bluesky did not return a post identifier.');
        }
        return ['id' => $response['uri'], 'url' => self::postUrl($response['uri'])];
    }

    public static function externalEmbed(string $uri, string $title, string $description, array $thumb): array {
        $parts = parse_url($uri);
        if (strlen($uri) > 2048 || filter_var($uri, FILTER_VALIDATE_URL) === false
            || !is_array($parts) || !in_array(strtolower((string)($parts['scheme'] ?? '')), ['http', 'https'], true)
            || empty($parts['host']) || mb_strlen($title) > 300 || mb_strlen($description) > 300) {
            throw new RuntimeException('The Bluesky link preview is invalid.');
        }
        return [
            '$type' => 'app.bsky.embed.external',
            'external' => [
                'uri' => $uri,
                'title' => $title,
                'description' => $description,
                'thumb' => $thumb,
            ],
        ];
    }

    private static function uploadImageBlob(
        string $serviceUrl,
        string $accessJwt,
        string $path,
        string $mimeType
    ): array {
        $size = is_file($path) ? filesize($path) : false;
        if ($size === false || $size < 1 || $size > 1 * 1024 * 1024) {
            throw new RuntimeException('A Bluesky image attachment is invalid or larger than 1 MB.');
        }
        if (!in_array($mimeType, ['image/jpeg', 'image/png', 'image/webp'], true)) {
            throw new RuntimeException('Bluesky supports JPEG, PNG, and WebP image attachments.');
        }
        $contents = file_get_contents($path);
        if (!is_string($contents)) {
            throw new RuntimeException('The Bluesky image attachment could not be read.');
        }
        $response = self::request(
            $serviceUrl,
            $accessJwt,
            '/xrpc/com.atproto.repo.uploadBlob',
            'POST',
            $contents,
            $mimeType
        );
        if (!is_array($response['blob'] ?? null)) {
            throw new RuntimeException('Bluesky did not return an image blob.');
        }
        return $response['blob'];
    }

    public static function postExists(
        string $serviceUrl,
        string $handle,
        string $did,
        string $appPassword,
        string $uri
    ): bool {
        if (preg_match(
            '~^at://(did:[a-z0-9]+:[A-Za-z0-9._:%-]+)/app\.bsky\.feed\.post/([A-Za-z0-9._-]+)$~',
            $uri,
            $matches
        ) !== 1 || $matches[1] !== $did) {
            throw new RuntimeException('The saved Bluesky post identifier is invalid.');
        }
        $session = self::createSession($serviceUrl, self::normalizeHandle($handle), $appPassword);
        if ((string)$session['did'] !== $did) {
            throw new RuntimeException('The Bluesky account did not match the saved account.');
        }
        $query = http_build_query([
            'repo' => $did,
            'collection' => 'app.bsky.feed.post',
            'rkey' => $matches[2],
        ], '', '&', PHP_QUERY_RFC3986);
        try {
            self::request(
                $serviceUrl,
                (string)$session['accessJwt'],
                '/xrpc/com.atproto.repo.getRecord?' . $query,
                'GET'
            );
        } catch (BlueskyRecordNotFound) {
            return false;
        }
        return true;
    }

    private static function createSession(string $serviceUrl, string $handle, string $appPassword): array {
        if (strlen($appPassword) > 4096 || preg_match('/[\r\n]/', $appPassword) === 1) {
            throw new RuntimeException('The Bluesky app password is invalid.');
        }
        $response = self::request(
            $serviceUrl,
            null,
            '/xrpc/com.atproto.server.createSession',
            'POST',
            json_encode(['identifier' => $handle, 'password' => $appPassword], JSON_UNESCAPED_SLASHES)
        );
        if (!is_string($response['did'] ?? null) || !is_string($response['accessJwt'] ?? null)
            || $response['did'] === '' || $response['accessJwt'] === '') {
            throw new RuntimeException('Bluesky could not establish a session.');
        }
        return $response;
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

    private static function request(
        string $serviceUrl,
        ?string $accessJwt,
        string $path,
        string $method,
        string|false|null $body = null,
        ?string $contentType = null
    ): array {
        $serviceUrl = self::normalizeServiceUrl($serviceUrl);
        $host = (string)parse_url($serviceUrl, PHP_URL_HOST);
        $records = dns_get_record($host, DNS_A | DNS_AAAA);
        if (!is_array($records) || $records === []) {
            throw new RuntimeException('The Bluesky PDS host could not be resolved.');
        }
        $addresses = [];
        foreach ($records as $record) {
            $address = $record['ip'] ?? $record['ipv6'] ?? null;
            if (!is_string($address)) {
                continue;
            }
            if (filter_var($address, FILTER_VALIDATE_IP, FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE) === false) {
                throw new RuntimeException('The Bluesky PDS points to a non-public IP address.');
            }
            $addresses[] = $address;
        }
        if ($addresses === []) {
            throw new RuntimeException('The Bluesky PDS host does not have a public IP address.');
        }
        $resolve = [];
        foreach (array_values(array_unique($addresses)) as $address) {
            $resolve[] = $host . ':443:' . (str_contains($address, ':') ? '[' . $address . ']' : $address);
        }
        $curl = curl_init($serviceUrl . $path);
        if ($curl === false) {
            throw new RuntimeException('Could not establish a connection to Bluesky.');
        }
        $headers = ['Accept: application/json'];
        if ($accessJwt !== null) {
            $headers[] = 'Authorization: Bearer ' . $accessJwt;
        }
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
            $headers[] = 'Content-Type: ' . ($contentType ?? 'application/json');
            $options[CURLOPT_HTTPHEADER] = $headers;
            $options[CURLOPT_POST] = true;
            $options[CURLOPT_POSTFIELDS] = $body ?? '';
        } elseif ($method === 'GET') {
            $options[CURLOPT_HTTPGET] = true;
        } else {
            throw new RuntimeException('Unsupported Bluesky request method.');
        }
        curl_setopt_array($curl, $options);
        $raw = curl_exec($curl);
        $code = (int)curl_getinfo($curl, CURLINFO_RESPONSE_CODE);
        $error = curl_error($curl);
        curl_close($curl);
        if ($raw === false) {
            throw new RuntimeException('Bluesky connection failed: ' . ($error ?: 'Network error'));
        }
        $data = json_decode((string)$raw, true);
        if ($code < 200 || $code >= 300) {
            if (str_starts_with($path, '/xrpc/com.atproto.repo.getRecord?')
                && (($data['error'] ?? null) === 'RecordNotFound' || $code === 404)) {
                throw new BlueskyRecordNotFound('Bluesky post not found.');
            }
            throw new RuntimeException(is_array($data) && is_string($data['error'] ?? null)
                ? 'Bluesky returned ' . $data['error'] . '.'
                : 'Bluesky returned HTTP ' . $code . '.');
        }
        if (!is_array($data)) {
            throw new RuntimeException('Bluesky returned an invalid API response.');
        }
        return $data;
    }
}
