<?php
declare(strict_types=1);
return [
    'name' => \Inklet\Core\env('APP_NAME', 'Inklet'),
    'url' => rtrim(\Inklet\Core\env('APP_URL', 'http://localhost'), '/'),
    'key' => \Inklet\Core\env('APP_KEY', ''),
    'debug' => filter_var(\Inklet\Core\env('APP_DEBUG', 'false'), FILTER_VALIDATE_BOOL),
    'db' => [
        'connection' => \Inklet\Core\env('DB_CONNECTION', 'sqlite'),
        'database' => \Inklet\Core\env('DB_DATABASE', 'storage/inklet.sqlite'),
        'host' => \Inklet\Core\env('DB_HOST', '127.0.0.1'),
        'port' => \Inklet\Core\env('DB_PORT', '3306'),
        'name' => \Inklet\Core\env('DB_NAME', 'inklet'),
        'username' => \Inklet\Core\env('DB_USERNAME', ''),
        'password' => \Inklet\Core\env('DB_PASSWORD', ''),
    ],
];