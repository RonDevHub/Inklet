<?php
declare(strict_types=1);
namespace Inklet\Core;

use InvalidArgumentException;

final class ContentSecurityPolicy {
    public static function parseAllowedOrigins(string $value): array {
        if (strlen($value) > 2000) {
            throw new InvalidArgumentException('CSP origin list is too long.');
        }
        $origins = [];
        foreach (explode(',', $value) as $entry) {
            $entry = trim($entry);
            if ($entry === '') {
                continue;
            }
            $parts = parse_url($entry);
            if (filter_var($entry, FILTER_VALIDATE_URL) === false || !is_array($parts)
                || strtolower((string)($parts['scheme'] ?? '')) !== 'https'
                || empty($parts['host']) || isset($parts['user']) || isset($parts['pass'])
                || isset($parts['query']) || isset($parts['fragment'])
                || (isset($parts['path']) && !in_array($parts['path'], ['', '/'], true))
                || (isset($parts['port']) && ((int)$parts['port'] < 1 || (int)$parts['port'] > 65535))) {
                throw new InvalidArgumentException('CSP sources must be HTTPS origins without paths or credentials.');
            }
            $origin = 'https://' . strtolower((string)$parts['host']);
            if (isset($parts['port'])) {
                $origin .= ':' . (int)$parts['port'];
            }
            $origins[] = $origin;
        }
        return array_values(array_unique($origins));
    }
}
