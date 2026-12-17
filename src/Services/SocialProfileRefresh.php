<?php
declare(strict_types=1);
namespace Inklet\Services;

use Inklet\Core\Database;
use Inklet\Core\Security;
use RuntimeException;

final class SocialProfileRefresh {
    public static function refreshAvailable(int $limitPerPlatform = 5): void {
        $now = time();
        $cutoff = $now - 86400;
        $limit = max(1, min(5, $limitPerPlatform));
        self::refreshMastodon($cutoff, $now, $limit);
        self::refreshBluesky($cutoff, $now, $limit);
    }

    private static function refreshMastodon(int $cutoff, int $now, int $limit): void {
        $pdo = Database::connection();
        $query = $pdo->prepare(
            'SELECT id,instance_url,access_token_encrypted FROM mastodon_accounts
             WHERE profile_checked_at IS NULL OR profile_checked_at<=?
             ORDER BY COALESCE(profile_checked_at,0),id LIMIT ' . $limit
        );
        $query->execute([$cutoff]);
        foreach ($query->fetchAll() as $account) {
            try {
                $profile = Mastodon::verify(
                    (string)$account['instance_url'],
                    Security::decrypt((string)$account['access_token_encrypted'])
                );
                $pdo->prepare(
                    'UPDATE mastodon_accounts SET profile_url=?,avatar_url=?,profile_checked_at=? WHERE id=?'
                )->execute([$profile['profile_url'], $profile['avatar_url'], $now, (int)$account['id']]);
            } catch (RuntimeException $error) {
                $pdo->prepare('UPDATE mastodon_accounts SET profile_checked_at=? WHERE id=?')
                    ->execute([$now, (int)$account['id']]);
                error_log('Mastodon profile refresh failed: ' . $error->getMessage());
            }
        }
    }

    private static function refreshBluesky(int $cutoff, int $now, int $limit): void {
        $pdo = Database::connection();
        $query = $pdo->prepare(
            'SELECT id,service_url,account_handle,app_password_encrypted FROM bluesky_accounts
             WHERE profile_checked_at IS NULL OR profile_checked_at<=?
             ORDER BY COALESCE(profile_checked_at,0),id LIMIT ' . $limit
        );
        $query->execute([$cutoff]);
        foreach ($query->fetchAll() as $account) {
            try {
                $profile = Bluesky::verify(
                    (string)$account['service_url'],
                    (string)$account['account_handle'],
                    Security::decrypt((string)$account['app_password_encrypted'])
                );
                $pdo->prepare(
                    'UPDATE bluesky_accounts SET profile_url=?,
                     avatar_url=CASE WHEN ?=1 THEN ? ELSE avatar_url END,profile_checked_at=? WHERE id=?'
                )->execute([
                    $profile['profile_url'],
                    !empty($profile['profile_loaded']) ? 1 : 0,
                    $profile['avatar_url'],
                    $now,
                    (int)$account['id'],
                ]);
            } catch (RuntimeException $error) {
                $pdo->prepare('UPDATE bluesky_accounts SET profile_checked_at=? WHERE id=?')
                    ->execute([$now, (int)$account['id']]);
                error_log('Bluesky profile refresh failed: ' . $error->getMessage());
            }
        }
    }
}
