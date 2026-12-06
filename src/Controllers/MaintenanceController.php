<?php
declare(strict_types=1);
namespace Inklet\Controllers;

use Inklet\Services\Maintenance;
use Throwable;

final class MaintenanceController {
    public function run(string $token): void {
        header('Cache-Control: no-store');
        header('X-Robots-Tag: noindex, nofollow');
        header('Content-Type: text/plain; charset=utf-8');
        $configured = setting('maintenance_token');
        if ($configured === '' || !hash_equals($configured, $token)) {
            http_response_code(404);
            echo 'Not found.';
            return;
        }
        try {
            $sent = Maintenance::run();
        } catch (Throwable $error) {
            error_log('Inklet maintenance failed (' . get_class($error) . '): ' . $error->getMessage());
            Maintenance::log('error', null);
            http_response_code(500);
            echo 'Maintenance failed. Check the server logs.';
            return;
        }
        Maintenance::log('success', $sent);
        echo 'Inklet maintenance complete. Mastodon posts sent: ' . $sent . ".\n";
    }
}
