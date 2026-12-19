<?php
declare(strict_types=1);
namespace Inklet\Controllers;

use Inklet\Core\App;
use Inklet\Core\Database;
use Inklet\Services\BlogVisibility;

final class MediaController {
    public function show(string $filename): void {
        if (preg_match('/^[a-f0-9]{64}\.(?:jpg|png|webp|gif|ogg)$/', $filename) !== 1) {
            http_response_code(404);
            return;
        }
        $query = Database::connection()->prepare(
            'SELECT m.mime_type,m.size_bytes,b.id AS blog_id,b.user_id,b.visibility,b.visibility_password_hash
             FROM media_assets m JOIN blogs b ON b.id=m.blog_id WHERE m.filename=?
             UNION ALL
             SELECT u.mime_type,u.size_bytes,b.id AS blog_id,b.user_id,b.visibility,b.visibility_password_hash
             FROM upload_metadata u JOIN blogs b ON b.id=u.blog_id WHERE u.filename=?
             UNION ALL
             SELECT mime_type,size_bytes,NULL AS blog_id,NULL AS user_id,NULL AS visibility,
                    NULL AS visibility_password_hash FROM site_assets WHERE filename=?'
        );
        $query->execute([$filename, $filename, $filename]);
        $metadata = null;
        foreach ($query->fetchAll() as $candidate) {
            if ($candidate['blog_id'] === null || BlogVisibility::canView($candidate)) {
                $metadata = $candidate;
                break;
            }
        }
        if (!$metadata || !in_array($metadata['mime_type'], [
            'image/jpeg', 'image/png', 'image/webp', 'image/gif', 'audio/ogg', 'application/ogg',
        ], true)) {
            header('Cache-Control: no-store');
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
        header('Cache-Control: ' . ($metadata['blog_id'] !== null
            && BlogVisibility::mode($metadata) !== 'public'
            ? 'private, no-store, max-age=0'
            : 'public, max-age=31536000, immutable'));
        readfile($path);
    }
}
