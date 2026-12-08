<?php
declare(strict_types=1);
namespace Inklet\Services;

use Inklet\Core\App;
use PDO;
use RuntimeException;

final class MediaUploadException extends RuntimeException {}

final class MediaUploads {
    private const WEBP_QUALITY = 82;
    private const MAX_ANIMATION_FRAMES = 100;
    private const MAX_ANIMATION_PIXELS = 24000000;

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

    public static function storeEditorUpload(
        int $blogId,
        string $token,
        array $file,
        int $existingBytes,
        PDO $pdo
    ): array {
        if (preg_match('/^[a-f0-9]{64}$/', $token) !== 1) {
            throw new MediaUploadException('The editor upload session is invalid. Reload the editor and try again.');
        }
        $upload = self::storeMediaFile($file);
        if ($existingBytes + $upload['size_bytes'] > 25 * 1024 * 1024) {
            self::removeStored([$upload['filename']]);
            throw new MediaUploadException('The total size of all media attachments must not exceed 25 MB.');
        }
        try {
            $pdo->beginTransaction();
            $save = $pdo->prepare(
                'INSERT INTO media_assets(blog_id,filename,mime_type,size_bytes,width,height,created_at)
                 VALUES(?,?,?,?,?,?,?)'
            );
            $save->execute([
                $blogId,
                $upload['filename'],
                $upload['mime_type'],
                $upload['size_bytes'],
                $upload['width'],
                $upload['height'],
                time(),
            ]);
            $mediaId = (int)$pdo->lastInsertId();
            $pending = $pdo->prepare(
                'INSERT INTO editor_media_uploads(media_id,token,created_at) VALUES(?,?,?)'
            );
            $pending->execute([$mediaId, $token, time()]);
            $pdo->commit();
        } catch (\Throwable $error) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            self::removeStored([$upload['filename']]);
            throw $error;
        }
        return [
            'id' => $mediaId,
            'filename' => $upload['filename'],
            'mime_type' => $upload['mime_type'],
            'size_bytes' => $upload['size_bytes'],
            'width' => $upload['width'],
            'height' => $upload['height'],
            'url' => '/media/' . $upload['filename'],
            'converted' => $upload['converted'],
            'conversion_warning' => $upload['conversion_warning'],
        ];
    }

    public static function attachPendingToPost(
        int $blogId,
        int $postId,
        string $token,
        array $mediaIds,
        PDO $pdo
    ): void {
        if ($mediaIds === []) {
            return;
        }
        if (preg_match('/^[a-f0-9]{64}$/', $token) !== 1
            || count($mediaIds) > 4
            || count(array_unique($mediaIds)) !== count($mediaIds)
            || count(array_filter($mediaIds, static fn($id): bool => is_int($id) && $id > 0)) !== count($mediaIds)) {
            throw new MediaUploadException('The selected media could not be verified. Please upload it again.');
        }
        $existing = $pdo->prepare(
            'SELECT COUNT(*),COALESCE(SUM(m.size_bytes),0) FROM post_media pm
             JOIN media_assets m ON m.id=pm.media_id WHERE pm.post_id=?'
        );
        $existing->execute([$postId]);
        $existingRow = $existing->fetch(PDO::FETCH_NUM);
        $position = (int)$existingRow[0];
        $existingBytes = (int)$existingRow[1];
        if ($position + count($mediaIds) > 4) {
            throw new MediaUploadException('A maximum of four media attachments is permitted per post.');
        }
        $placeholders = implode(',', array_fill(0, count($mediaIds), '?'));
        $find = $pdo->prepare(
            'SELECT m.id,m.size_bytes FROM media_assets m
             JOIN editor_media_uploads e ON e.media_id=m.id
             WHERE m.blog_id=? AND e.token=? AND m.id IN (' . $placeholders . ')
             AND NOT EXISTS (SELECT 1 FROM post_media pm WHERE pm.media_id=m.id)'
        );
        $find->execute(array_merge([$blogId, $token], $mediaIds));
        $availableRows = $find->fetchAll(PDO::FETCH_ASSOC);
        if (count($availableRows) !== count($mediaIds)) {
            throw new MediaUploadException('Some uploaded media is no longer available. Please upload it again.');
        }
        $newBytes = array_sum(array_map(static fn(array $row): int => (int)$row['size_bytes'], $availableRows));
        if ($existingBytes + $newBytes > 25 * 1024 * 1024) {
            throw new MediaUploadException('The total size of all media attachments must not exceed 25 MB.');
        }
        $link = $pdo->prepare('INSERT INTO post_media(post_id,media_id,position) VALUES(?,?,?)');
        $removePending = $pdo->prepare('DELETE FROM editor_media_uploads WHERE media_id=? AND token=?');
        foreach ($mediaIds as $index => $mediaId) {
            $link->execute([$postId, $mediaId, $position + $index]);
            $removePending->execute([$mediaId, $token]);
        }
    }

    public static function removePendingMarkers(string $markdown): string {
        $clean = preg_replace('/<!--inklet-(?:media-upload:\d+|media-pending:[^>]*)-->/', '', $markdown);
        if (!is_string($clean)) {
            throw new RuntimeException('Pending media markers could not be removed from the post.');
        }
        return $clean;
    }

    public static function removeFromMarkdown(string $markdown, string $filename): string {
        if (preg_match('/^[a-f0-9]{64}\.(?:jpg|png|webp|gif|ogg)$/', $filename) !== 1) {
            throw new RuntimeException('The media filename could not be verified.');
        }
        $url = '/media/' . $filename;
        $clean = preg_replace(
            '~!\[[^\r\n]*?\]\(' . preg_quote($url, '~') . '(?:\s+=[^)]+)?\)~',
            '',
            $markdown
        );
        if (!is_string($clean)) {
            throw new RuntimeException('Media references could not be removed from the post.');
        }
        return str_replace('<audio controls src="' . $url . '"></audio>', '', $clean);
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

    private static function storeMediaFile(array $file): array {
        if ((int)($file['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_OK) {
            throw new MediaUploadException('The media upload failed.');
        }
        $path = is_string($file['tmp_name'] ?? null) ? $file['tmp_name'] : '';
        $size = is_file($path) ? (int)filesize($path) : 0;
        if ($size < 1 || $size > 10 * 1024 * 1024 || !is_uploaded_file($path)) {
            throw new MediaUploadException('Media attachments must be valid uploads, and each one may be no larger than 10 MB.');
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
        $metadata = [
            'mime_type' => $mime,
            'size_bytes' => $size,
            'width' => $width,
            'height' => $height,
            'converted' => false,
            'conversion_warning' => null,
        ];
        if ($mime === 'image/jpeg' || $mime === 'image/png') {
            $warning = null;
            if ($mime === 'image/png' && self::isAnimatedPng($path)) {
                $warning = 'Animated PNG was kept in its original format to preserve its animation.';
            } else {
                $temporaryWebp = self::writeStillWebp($path, $mime);
                if ($temporaryWebp !== null) {
                    try {
                        $converted = self::storeConvertedWebp($temporaryWebp, $size);
                        if ($converted !== null) {
                            return $converted;
                        }
                        $warning = 'The original image was kept because WebP did not reduce its file size.';
                    } finally {
                        if (is_file($temporaryWebp)) {
                            unlink($temporaryWebp);
                        }
                    }
                } else {
                    $warning = 'The original image was kept because WebP conversion is unavailable on this server.';
                }
            }
            $metadata['conversion_warning'] = $warning;
        } elseif ($mime === 'image/gif') {
            $warning = null;
            $temporaryWebp = self::writeGifWebp($path, $width, $height, $warning);
            if ($temporaryWebp !== null) {
                try {
                    $converted = self::storeConvertedWebp($temporaryWebp, $size);
                    if ($converted !== null) {
                        return $converted;
                    }
                    $warning = 'The original GIF was kept because WebP did not reduce its file size.';
                } finally {
                    if (is_file($temporaryWebp)) {
                        unlink($temporaryWebp);
                    }
                }
            }
            $metadata['conversion_warning'] = $warning
                ?? 'The original GIF was kept because WebP conversion is unavailable on this server.';
        }
        return self::moveUpload($path, self::TYPES[$mime], $metadata);
    }

    private static function writeStillWebp(string $path, string $mime): ?string {
        $hasGd = function_exists('imagewebp')
            && ($mime === 'image/jpeg' ? function_exists('imagecreatefromjpeg') : function_exists('imagecreatefrompng'));
        if ($hasGd) {
            $image = $mime === 'image/jpeg' ? @imagecreatefromjpeg($path) : @imagecreatefrompng($path);
            if ($image === false) {
                throw new MediaUploadException('The image could not be decoded for WebP conversion.');
            }
            $temporaryPath = self::temporaryPath();
            try {
                if ($mime === 'image/png') {
                    if (function_exists('imagepalettetotruecolor')) {
                        imagepalettetotruecolor($image);
                    }
                    imagealphablending($image, false);
                    imagesavealpha($image, true);
                }
                if (!imagewebp($image, $temporaryPath, self::WEBP_QUALITY)) {
                    throw new MediaUploadException('The image could not be converted to WebP.');
                }
                return $temporaryPath;
            } catch (\Throwable $error) {
                if (is_file($temporaryPath)) {
                    unlink($temporaryPath);
                }
                throw $error;
            } finally {
                imagedestroy($image);
            }
        }
        return self::writeImagickWebp($path, false, 0);
    }

    private static function writeGifWebp(string $path, int $width, int $height, ?string &$warning): ?string {
        if (!self::imagickSupportsWebp()) {
            $warning = 'The original GIF was kept because animated WebP conversion is unavailable on this server.';
            return null;
        }
        $probe = new \Imagick();
        try {
            $probe->pingImage($path);
            $frames = $probe->getNumberImages();
            if ($frames < 1 || $frames > self::MAX_ANIMATION_FRAMES
                || $width * $height * $frames > self::MAX_ANIMATION_PIXELS) {
                $warning = 'The original GIF was kept because its animation exceeds the WebP conversion limits.';
                return null;
            }
            $iterations = $probe->getImageIterations();
        } catch (\ImagickException $error) {
            throw new MediaUploadException('The GIF animation could not be inspected.', 0, $error);
        } finally {
            $probe->clear();
        }
        return self::writeImagickWebp($path, true, $iterations);
    }

    private static function writeImagickWebp(string $path, bool $animation, int $iterations): ?string {
        if (!self::imagickSupportsWebp()) {
            return null;
        }
        $image = new \Imagick();
        $sequence = null;
        $temporaryPath = null;
        try {
            $image->readImage($path);
            if ($animation) {
                $sequence = $image->coalesceImages();
                $sequence->setImageIterations($iterations);
                foreach ($sequence as $frame) {
                    $frame->setImageFormat('webp');
                    $frame->setImageCompressionQuality(self::WEBP_QUALITY);
                    $frame->setOption('webp:method', '4');
                    $frame->setOption('webp:alpha-quality', '100');
                }
            } else {
                $image->setImageFormat('webp');
                $image->setImageCompressionQuality(self::WEBP_QUALITY);
                $image->setOption('webp:method', '4');
                $image->setOption('webp:alpha-quality', '100');
                $sequence = $image;
            }
            $temporaryPath = self::temporaryPath();
            $written = $animation
                ? $sequence->writeImages($temporaryPath, true)
                : $sequence->writeImage($temporaryPath);
            if (!$written) {
                throw new MediaUploadException('The image could not be converted to WebP.');
            }
            return $temporaryPath;
        } catch (\ImagickException $error) {
            if ($temporaryPath !== null && is_file($temporaryPath)) {
                unlink($temporaryPath);
            }
            throw new MediaUploadException('The image could not be converted to WebP.', 0, $error);
        } catch (\Throwable $error) {
            if ($temporaryPath !== null && is_file($temporaryPath)) {
                unlink($temporaryPath);
            }
            throw $error;
        } finally {
            if ($sequence instanceof \Imagick && $sequence !== $image) {
                $sequence->clear();
            }
            $image->clear();
        }
    }

    private static function imagickSupportsWebp(): bool {
        if (!class_exists(\Imagick::class)) {
            return false;
        }
        return in_array('WEBP', array_map('strtoupper', \Imagick::queryFormats('WEBP')), true);
    }

    private static function isAnimatedPng(string $path): bool {
        $stream = fopen($path, 'rb');
        if ($stream === false) {
            throw new MediaUploadException('The PNG image could not be read.');
        }
        try {
            if (fread($stream, 8) !== "\x89PNG\r\n\x1a\n") {
                return false;
            }
            while (!feof($stream)) {
                $chunkHeader = fread($stream, 8);
                if (!is_string($chunkHeader) || strlen($chunkHeader) !== 8) {
                    break;
                }
                $chunkLength = unpack('Nlength', substr($chunkHeader, 0, 4))['length'];
                if (substr($chunkHeader, 4, 4) === 'acTL') {
                    return true;
                }
                if ($chunkLength > 10 * 1024 * 1024 || fseek($stream, $chunkLength + 4, SEEK_CUR) !== 0) {
                    break;
                }
            }
            return false;
        } finally {
            fclose($stream);
        }
    }

    private static function storeConvertedWebp(string $path, int $originalSize): ?array {
        $size = is_file($path) ? (int)filesize($path) : 0;
        if ($size < 1 || $size >= $originalSize || $size > 10 * 1024 * 1024) {
            return null;
        }
        $image = getimagesize($path);
        if ($image === false || $image['mime'] !== 'image/webp') {
            throw new MediaUploadException('The converted image is not a valid WebP file.');
        }
        $width = (int)$image[0];
        $height = (int)$image[1];
        if ($width < 1 || $height < 1 || $width > 5000 || $height > 5000 || $width * $height > 16000000) {
            throw new MediaUploadException('The converted image exceeds the permitted dimensions.');
        }
        return self::moveGeneratedFile($path, 'webp', [
            'mime_type' => 'image/webp',
            'size_bytes' => $size,
            'width' => $width,
            'height' => $height,
            'converted' => true,
            'conversion_warning' => null,
        ]);
    }

    private static function temporaryPath(): string {
        $path = tempnam(self::uploadDirectory(), '.webp-');
        if ($path === false) {
            throw new MediaUploadException('A temporary file for image conversion could not be created.');
        }
        return $path;
    }

    private static function moveGeneratedFile(string $temporaryPath, string $extension, array $metadata): array {
        $directory = self::uploadDirectory();
        $filename = bin2hex(random_bytes(32)) . '.' . $extension;
        $destination = $directory . DIRECTORY_SEPARATOR . $filename;
        if (!rename($temporaryPath, $destination)) {
            throw new MediaUploadException('The converted image could not be saved securely.');
        }
        return $metadata + ['filename' => $filename, 'path' => $destination];
    }

    private static function uploadDirectory(): string {
        $directory = App::$basePath . DIRECTORY_SEPARATOR . 'storage' . DIRECTORY_SEPARATOR . 'uploads';
        if (!is_dir($directory) && !mkdir($directory, 0770, true) && !is_dir($directory)) {
            throw new MediaUploadException('The private upload folder could not be created.');
        }
        return $directory;
    }
}
