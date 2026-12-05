<?php
declare(strict_types=1);
namespace Inklet\Core;
use PDO;
use RuntimeException;
final class Database {
    private static ?PDO $pdo = null;
    public static function connection(): PDO {
        if (self::$pdo) return self::$pdo;
        $c = $GLOBALS['config']['db'];
        if ($c['connection'] === 'sqlite') {
            $path = $c['database'];
            if (!str_starts_with($path, '/')) $path = dirname(__DIR__, 2) . '/' . $path;
            if (!is_dir(dirname($path))) mkdir(dirname($path), 0770, true);
            self::$pdo = new PDO('sqlite:' . $path);
            self::$pdo->exec('PRAGMA foreign_keys=ON');
            self::$pdo->exec('PRAGMA journal_mode=WAL');
            self::$pdo->exec('PRAGMA busy_timeout=10000');
        } elseif (in_array($c['connection'], ['mysql', 'mariadb'], true)) {
            self::$pdo = new PDO(
                "mysql:host={$c['host']};port={$c['port']};dbname={$c['name']};charset=utf8mb4",
                $c['username'], $c['password'], [PDO::ATTR_EMULATE_PREPARES => false]
            );
        } else throw new RuntimeException('Unsupported DB_CONNECTION');
        self::$pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
        self::$pdo->setAttribute(PDO::ATTR_DEFAULT_FETCH_MODE, PDO::FETCH_ASSOC);
        return self::$pdo;
    }
}