<?php
declare(strict_types=1);
namespace Inklet\Services;

use Inklet\Core\App;
use PDO;
use RuntimeException;

final class MediaUploadException extends RuntimeException {}

final class MediaUploads {
    private const TYPES = [
        'image/jpeg' => 'jpg',
        'image/png' => 'png',
        'image/webp' => 'webp',
        'image/gif' => 'gif',
        'audio/ogg' => 'ogg',
        'application/ogg' => 'ogg',
    ];

    public static function storeImageUpload(array $file, bool $favicon = false): array {
        if ((int)($file['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_OK) {
            throw new MediaUploadException('The image upload failed.');
        }
        $path = is_string($file['tmp_name'] ?? null) ? $file['tmp_name'] : '';
        $size = is_file($path) ? (int)filesize($path) : 0;
        if ($size < 1 || $size > 5 * 1024 * 1024 || !is_uploaded_file($path)) {
            throw new MediaUploadException('Images must be valid uploads and cannot exceed 5 MB in size.');
        }
        $finfo = new \finfo(FILEINFO_MIME_TYPE);
        $mime = $finfo->file($path);
        if (!is_string($mime) || !in_array($mime, ['image/jpeg', 'image/png', 'image/webp', 'image/gif'], true)) {
            throw new MediaUploadException('JPEG, PNG, WebP, and GIF images are permitted.');
        }
        if ($favicon && $mime !== 'image/png') {
            throw new MediaUploadException('Favicons must be uploaded as PNG files.');
        }
        $image = getimagesize($path);
        if ($image === false || $image['mime'] !== $mime) {
            throw new MediaUploadException('The image file could not be read securely.');
        }
        $width = (int)$image[0];
        $height = (int)$image[1];
        if ($width < 1 || $height < 1 || $width > 5000 || $height > 5000 || $width * $height > 16000000
            || ($favicon && ($width > 512 || $height > 512))) {
            throw new MediaUploadException('Images may have a maximum size of 5000 × 5000 pixels and 16 megapixels; favicons may have a maximum size of 512 × 512 pixels.');
        }
        return self::moveUpload($path, self::TYPES[$mime], [
            'mime_type' => $mime,
            'size_bytes' => $size,
            'width' => $width,
            'height' => $height,
        ]);
    }

    public static function storeForPost(int $blogId, int $postId, PDO $pdo): array {
        $files = $_FILES['attachments'] ?? null;
        if (!is_array($files) || !is_array($files['name'] ?? null)) {
            return [];
        }
        $count = count($files['name']);
        $selected = 0;
        for ($index = 0; $index < $count; $index++) {
            if ((int)($files['error'][$index] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_NO_FILE) {
                $selected++;
            }
        }
        if ($selected > 4) {
            throw new MediaUploadException('A maximum of four media attachments is permitted per post.');
        }
        $existing = $pdo->prepare('SELECT COUNT(*) FROM post_media WHERE post_id=?');
        $existing->execute([$postId]);
        if ((int)$existing->fetchColumn() + $selected > 4) {
            throw new MediaUploadException('A maximum of four media attachments is permitted per post.');
        }
        $stored = [];
        $totalBytes = 0;
        try {
        for ($index = 0; $index < $count; $index++) {
            $error = (int)($files['error'][$index] ?? UPLOAD_ERR_NO_FILE);
            if ($error === UPLOAD_ERR_NO_FILE) {
                continue;
            }
            if ($error !== UPLOAD_ERR_OK) {
                throw new MediaUploadException('A media attachment could not be uploaded.');
            }
            $path = is_string($files['tmp_name'][$index] ?? null) ? $files['tmp_name'][$index] : '';
            $size = is_file($path) ? (int)filesize($path) : 0;
            if ($size < 1 || $size > 10 * 1024 * 1024 || !is_uploaded_file($path)) {
                throw new MediaUploadException('Media attachments must be valid uploads, and each one may be no larger than 10 MB.');
            }
            $totalBytes += $size;
            if ($totalBytes > 25 * 1024 * 1024) {
                throw new MediaUploadException('The total size of all media attachments must not exceed 25 MB.');
            }
            $finfo = new \finfo(FILEINFO_MIME_TYPE);
            $mime = $finfo->file($path);
            if (!is_string($mime) || !isset(self::TYPES[$mime])) {
                throw new MediaUploadException('JPEG, PNG, WebP, GIF, and OGG audio are permitted.');
            }
            $width = null;
            $height = null;
            if (str_starts_with($mime, 'image/')) {
                $image = getimagesize($path);
                if ($image === false || $image['mime'] !== $mime) {
                    throw new MediaUploadException('An image attachment could not be read securely.');
                }
                $width = (int)$image[0];
                $height = (int)$image[1];
                if ($width < 1 || $height < 1 || $width > 5000 || $height > 5000 || $width * $height > 16000000) {
                    throw new MediaUploadException('Images may have a maximum size of 5000 × 5000 pixels and 16 megapixels.');
                }
            } elseif (file_get_contents($path, false, null, 0, 4) !== 'OggS') {
                throw new MediaUploadException('The OGG file does not have a valid container header.');
            }

            $upload = self::moveUpload($path, self::TYPES[$mime], [
                'mime_type' => $mime,
                'size_bytes' => $size,
                'width' => $width,
                'height' => $height,
            ]);
            $filename = $upload['filename'];
            $destination = $upload['path'];
            try {
                $save = $pdo->prepare(
                    'INSERT INTO media_assets(blog_id,filename,mime_type,size_bytes,width,height,created_at)
                     VALUES(?,?,?,?,?,?,?)'
                );
                $save->execute([$blogId, $filename, $mime, $size, $width, $height, time()]);
                $mediaId = (int)$pdo->lastInsertId();
                $link = $pdo->prepare('INSERT INTO post_media(post_id,media_id,position) VALUES(?,?,?)');
                $link->execute([$postId, $mediaId, $index]);
            } catch (\Throwable $error) {
                self::removeStored([$filename]);
                throw $error;
            }
            $stored[] = $filename;
        }
        } catch (\Throwable $error) {
            self::removeStored($stored);
            throw $error;
        }
        return $stored;
    }

    public static function removeStored(array $filenames): void {
        foreach ($filenames as $filename) {
            if (!is_string($filename) || preg_match('/^[a-f0-9]{64}\.(?:jpg|png|webp|gif|ogg)$/', $filename) !== 1) {
                continue;
            }
            $path = App::$basePath . '/storage/uploads/' . $filename;
            if (is_file($path) && !unlink($path)) {
                error_log('Inklet could not remove a deleted private media file.');
            }
        }
    }

    private static function moveUpload(string $temporaryPath, string $extension, array $metadata): array {
        $directory = App::$basePath . '/storage/uploads';
        if (!is_dir($directory) && !mkdir($directory, 0770, true) && !is_dir($directory)) {
            throw new MediaUploadException('The private upload folder could not be created.');
        }
        $filename = bin2hex(random_bytes(32)) . '.' . $extension;
        $destination = $directory . '/' . $filename;
        if (!move_uploaded_file($temporaryPath, $destination)) {
            throw new MediaUploadException('The file could not be saved securely.');
        }
        return $metadata + ['filename' => $filename, 'path' => $destination];
    }
}
