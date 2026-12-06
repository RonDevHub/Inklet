<?php
declare(strict_types=1);
namespace Inklet\Controllers;

use Inklet\Core\App;
use Inklet\Core\Database;

final class MediaController {
    public function show(string $filename): void {
        if (preg_match('/^[a-f0-9]{64}\.(?:jpg|png|webp|gif|ogg)$/', $filename) !== 1) {
            http_response_code(404);
            return;
        }
        $query = Database::connection()->prepare(
            'SELECT mime_type,size_bytes FROM media_assets WHERE filename=?
             UNION ALL SELECT mime_type,size_bytes FROM upload_metadata WHERE filename=?
             UNION ALL SELECT mime_type,size_bytes FROM site_assets WHERE filename=? LIMIT 1'
        );
        $query->execute([$filename, $filename, $filename]);
        $metadata = $query->fetch();
        if (!$metadata || !in_array($metadata['mime_type'], [
            'image/jpeg', 'image/png', 'image/webp', 'image/gif', 'audio/ogg', 'application/ogg',
        ], true)) {
            http_response_code(404);
            return;
        }
        $path = App::$basePath . '/storage/uploads/' . $filename;
        if (!is_file($path) || (int)filesize($path) !== (int)$metadata['size_bytes']) {
            http_response_code(404);
            return;
        }
        header('Content-Type: ' . $metadata['mime_type']);
        header('Content-Length: ' . (int)$metadata['size_bytes']);
        header('X-Content-Type-Options: nosniff');
        header('Cache-Control: public, max-age=31536000, immutable');
        readfile($path);
    }
}
