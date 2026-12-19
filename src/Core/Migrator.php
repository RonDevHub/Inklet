<?php
declare(strict_types=1);
namespace Inklet\Core;

use PDO;
use RuntimeException;
use Throwable;

final class Migrator {
    public static function run(string $basePath): array {
        $pdo = Database::connection();
        $driver = $pdo->getAttribute(PDO::ATTR_DRIVER_NAME);
        $suffix = $driver === 'sqlite' ? 'sqlite' : 'mysql';
        $pdo->exec(
            $driver === 'sqlite'
                ? 'CREATE TABLE IF NOT EXISTS schema_migrations (version TEXT PRIMARY KEY, applied_at INTEGER NOT NULL)'
                : 'CREATE TABLE IF NOT EXISTS schema_migrations (version VARCHAR(190) PRIMARY KEY, applied_at BIGINT NOT NULL) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4'
        );

        $files = glob($basePath . '/database/migrations/*.' . $suffix . '.sql') ?: [];
        sort($files, SORT_STRING);
        if ($files === []) {
            return [];
        }
        if (!self::hasPendingMigrations($pdo, $files)) {
            return [];
        }

        $lockAcquired = false;
        if ($driver === 'mysql') {
            $lock = $pdo->prepare('SELECT GET_LOCK(?, 30)');
            $lock->execute(['inklet_schema_migrations']);
            if ((int)$lock->fetchColumn() !== 1) {
                throw new RuntimeException('Unable to acquire the database migration lock.');
            }
            $lockAcquired = true;
        }

        try {
            if (!self::hasPendingMigrations($pdo, $files)) {
                return [];
            }
            $applied = [];
            foreach ($files as $file) {
                $version = basename($file);
                $sql = file_get_contents($file);
                if ($sql === false) {
                    throw new RuntimeException('Unable to read database migration: ' . $version);
                }
                $sqliteTransaction = $driver === 'sqlite';
                $foreignKeysDisabled = $sqliteTransaction
                    && str_contains($sql, '-- inklet:foreign-keys-off');
                if ($foreignKeysDisabled) {
                    $pdo->exec('PRAGMA foreign_keys=OFF');
                }
                if ($sqliteTransaction) {
                    $pdo->exec('BEGIN IMMEDIATE');
                }

                try {
                    $check = $pdo->prepare('SELECT 1 FROM schema_migrations WHERE version = ?');
                    $check->execute([$version]);
                    if ($check->fetchColumn()) {
                        if ($sqliteTransaction) {
                            $pdo->exec('COMMIT');
                        }
                        continue;
                    }

                    foreach (self::splitStatements($sql) as $statement) {
                        $pdo->exec($statement);
                    }
                    if ($foreignKeysDisabled && $pdo->query('PRAGMA foreign_key_check')->fetchAll() !== []) {
                        throw new RuntimeException('Migration left invalid foreign-key references: ' . $version);
                    }
                    $record = $pdo->prepare('INSERT INTO schema_migrations(version, applied_at) VALUES(?, ?)');
                    $record->execute([$version, time()]);
                    if ($sqliteTransaction) {
                        $pdo->exec('COMMIT');
                    }
                    $applied[] = $version;
                } catch (Throwable $e) {
                    if ($sqliteTransaction) {
                        $pdo->exec('ROLLBACK');
                    }
                    throw $e;
                } finally {
                    if ($foreignKeysDisabled) {
                        $pdo->exec('PRAGMA foreign_keys=ON');
                    }
                }
            }
            return $applied;
        } finally {
            if ($lockAcquired) {
                $release = $pdo->prepare('SELECT RELEASE_LOCK(?)');
                $release->execute(['inklet_schema_migrations']);
            }
        }
    }

    private static function hasPendingMigrations(PDO $pdo, array $files): bool {
        $applied = $pdo->query('SELECT version FROM schema_migrations')->fetchAll(PDO::FETCH_COLUMN);
        $appliedVersions = array_fill_keys($applied, true);
        foreach ($files as $file) {
            if (!isset($appliedVersions[basename($file)])) {
                return true;
            }
        }
        return false;
    }

    private static function splitStatements(string $sql): array {
        $statements = [];
        $buffer = '';
        $inTrigger = false;
        foreach (explode(';', $sql) as $part) {
            $buffer .= $part;
            if (!$inTrigger && preg_match('/^\s*CREATE\s+(?:TEMP(?:ORARY)?\s+)?TRIGGER\b/i', $buffer) === 1) {
                $inTrigger = true;
            }
            if ($inTrigger) {
                if (preg_match('/\bEND\s*$/i', trim($part)) === 1) {
                    $statements[] = trim($buffer);
                    $buffer = '';
                    $inTrigger = false;
                } else {
                    $buffer .= ';';
                }
                continue;
            }
            if (trim($buffer) !== '') {
                $statements[] = trim($buffer);
            }
            $buffer = '';
        }
        if (trim($buffer) !== '') {
            $statements[] = trim($buffer);
        }
        return $statements;
    }
}
