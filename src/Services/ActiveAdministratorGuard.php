<?php
declare(strict_types=1);
namespace Inklet\Services;

use PDO;

final class ActiveAdministratorGuard {
    public static function lockActive(PDO $pdo): void {
        if ($pdo->getAttribute(PDO::ATTR_DRIVER_NAME) === 'sqlite') {
            $pdo->exec(
                "UPDATE users SET is_admin=is_admin
                 WHERE id=(SELECT id FROM users WHERE is_admin=1 AND status='active' LIMIT 1)"
            );
            return;
        }
        $pdo->query("SELECT id FROM users WHERE is_admin=1 AND status='active' FOR UPDATE")->fetchAll();
    }

    public static function wouldRemoveLast(
        PDO $pdo,
        array $target,
        ?string $newStatus,
        ?int $newAdmin
    ): bool {
        $wasActiveAdmin = (int)$target['is_admin'] === 1 && $target['status'] === 'active';
        if (!$wasActiveAdmin) {
            return false;
        }
        $willRemainActiveAdmin = ($newAdmin ?? (int)$target['is_admin']) === 1
            && ($newStatus ?? $target['status']) === 'active';
        if ($willRemainActiveAdmin) {
            return false;
        }
        return (int)$pdo->query("SELECT COUNT(*) FROM users WHERE is_admin=1 AND status='active'")->fetchColumn() <= 1;
    }
}
