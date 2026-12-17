<?php
declare(strict_types=1);
namespace Inklet\Services;

use PDO;

final class BlogEntitlements {
    public static function isVerified(PDO $pdo, int $blogId): bool {
        if (setting('community_verification_enabled', '0') !== '1') {
            return false;
        }
        $query = $pdo->prepare('SELECT verified_at FROM blogs WHERE id=?');
        $query->execute([$blogId]);
        $verifiedAt = $query->fetchColumn();
        return $verifiedAt !== false && $verifiedAt !== null;
    }

    public static function accountLimit(PDO $pdo, int $blogId, string $service): int {
        $settings = [
            'mastodon' => ['mastodon_account_limit', 'verified_mastodon_account_limit'],
            'bluesky' => ['bluesky_account_limit', 'verified_bluesky_account_limit'],
        ];
        if (!isset($settings[$service])) {
            throw new \InvalidArgumentException('Unsupported social service.');
        }
        [$baseKey, $verifiedKey] = $settings[$service];
        $baseLimit = max(1, min(20, (int)setting($baseKey, '3')));
        $verifiedLimit = filter_var(setting($verifiedKey), FILTER_VALIDATE_INT, [
            'options' => ['min_range' => 1, 'max_range' => 20],
        ]);
        if ($verifiedLimit === false || !self::isVerified($pdo, $blogId)) {
            return $baseLimit;
        }
        return max($baseLimit, $verifiedLimit);
    }

    public static function signatureMaxLength(PDO $pdo, int $blogId): int {
        $baseLimit = max(2001, min(100000, (int)setting('blog_signature_max_length', '10000')));
        $verifiedLimit = filter_var(setting('verified_blog_signature_max_length'), FILTER_VALIDATE_INT, [
            'options' => ['min_range' => 2001, 'max_range' => 100000],
        ]);
        if ($verifiedLimit === false || !self::isVerified($pdo, $blogId)) {
            return $baseLimit;
        }
        return max($baseLimit, $verifiedLimit);
    }

    public static function canUseCustomCss(PDO $pdo, int $blogId): bool {
        $mode = setting('verified_custom_css_mode', 'all');
        if ($mode === 'all') {
            return true;
        }
        return $mode === 'verified_only' && self::isVerified($pdo, $blogId);
    }

    public static function canUseReactions(PDO $pdo, int $blogId): bool {
        return setting('verified_reactions_mode', 'all') !== 'verified_only'
            || self::isVerified($pdo, $blogId);
    }

    public static function reactionsEnabled(PDO $pdo, int $blogId, bool $localSetting): bool {
        return $localSetting && self::canUseReactions($pdo, $blogId);
    }
}
