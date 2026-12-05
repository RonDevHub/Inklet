<?php
declare(strict_types=1);
use Inklet\Core\Migrator;
if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}
require dirname(__DIR__).'/bootstrap.php';

foreach (Migrator::run(dirname(__DIR__)) as $version) {
    echo 'Applied ' . $version . PHP_EOL;
}
echo "Inklet database schema ready.\n";