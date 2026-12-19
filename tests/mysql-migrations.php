<?php
declare(strict_types=1);

require dirname(__DIR__) . '/vendor/autoload.php';

use Inklet\Core\Database;
use Inklet\Core\Migrator;

$host = getenv('MYSQL_TEST_HOST');
$port = getenv('MYSQL_TEST_PORT') ?: '3306';
$username = getenv('MYSQL_TEST_USER');
$password = getenv('MYSQL_TEST_PASSWORD');
if (!is_string($host) || $host === '' || !is_string($username) || $username === ''
    || !is_string($password)) {
    throw new RuntimeException('Set MYSQL_TEST_HOST, MYSQL_TEST_USER and MYSQL_TEST_PASSWORD to run MariaDB migration tests.');
}
if (preg_match('/^[A-Za-z0-9.:-]+$/', $host) !== 1) {
    throw new RuntimeException('MYSQL_TEST_HOST must be a hostname or IP address without DSN options.');
}
if (preg_match('/^\d{1,5}$/', $port) !== 1 || (int)$port < 1 || (int)$port > 65535) {
    throw new RuntimeException('MYSQL_TEST_PORT must be a valid TCP port.');
}

$dsn = 'mysql:host=' . $host . ';port=' . $port . ';charset=utf8mb4';
$admin = new PDO($dsn, $username, $password, [
    PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
    PDO::ATTR_EMULATE_PREPARES => false,
]);
$databaseName = 'inklet_migration_test_' . bin2hex(random_bytes(8));
$databaseCreated = false;
$databaseConnection = new ReflectionProperty(Database::class, 'pdo');

try {
    $admin->exec('CREATE DATABASE `' . $databaseName . '` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci');
    $databaseCreated = true;
    $pdo = new PDO($dsn . ';dbname=' . $databaseName, $username, $password, [
        PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
        PDO::ATTR_EMULATE_PREPARES => false,
    ]);
    $databaseConnection->setValue(null, $pdo);

    $migrationFiles = glob(dirname(__DIR__) . '/database/migrations/*.mysql.sql') ?: [];
    sort($migrationFiles, SORT_STRING);
    $expectedVersions = array_map('basename', $migrationFiles);
    $applied = Migrator::run(dirname(__DIR__));
    $reapplied = Migrator::run(dirname(__DIR__));
    $versions = $pdo->query('SELECT version FROM schema_migrations ORDER BY version')->fetchAll(PDO::FETCH_COLUMN);
    if ($expectedVersions === [] || $applied !== $expectedVersions || $reapplied !== [] || $versions !== $expectedVersions) {
        throw new RuntimeException('MariaDB migrations did not apply exactly once in version order.');
    }

    $tables = $pdo->query(
        'SELECT table_name FROM information_schema.tables WHERE table_schema=DATABASE()'
    )->fetchAll(PDO::FETCH_COLUMN);
    foreach (['users', 'posts', 'remember_tokens', 'post_schedules', 'mastodon_account_outbox', 'writing_daily_totals', 'post_reactions', 'reaction_rate_limits', 'post_report_rate_limits', 'blog_password_attempts'] as $requiredTable) {
        if (!in_array($requiredTable, $tables, true)) {
            throw new RuntimeException('MariaDB migrations did not create required table: ' . $requiredTable);
        }
    }
    $blogVisibilityColumns = $pdo->query(
        "SELECT column_name FROM information_schema.columns
         WHERE table_schema=DATABASE() AND table_name='blogs'"
    )->fetchAll(PDO::FETCH_COLUMN);
    if (!in_array('visibility', $blogVisibilityColumns, true)
        || !in_array('visibility_password_hash', $blogVisibilityColumns, true)) {
        throw new RuntimeException('MariaDB blog visibility columns are missing.');
    }
    $foreignKeys = $pdo->query(
        "SELECT COUNT(*) FROM information_schema.key_column_usage
         WHERE table_schema=DATABASE() AND table_name='remember_tokens'
           AND column_name='user_id' AND referenced_table_name='users'"
    )->fetchColumn();
    if ((int)$foreignKeys !== 1) {
        throw new RuntimeException('MariaDB remember-token ownership foreign key is missing.');
    }

    echo "PASS: MariaDB migrations apply once, create required tables and preserve foreign keys." . PHP_EOL;
} finally {
    $databaseConnection->setValue(null, null);
    if ($databaseCreated) {
        $admin->exec('DROP DATABASE `' . $databaseName . '`');
    }
}
