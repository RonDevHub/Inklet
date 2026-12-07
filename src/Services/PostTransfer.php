<?php
declare(strict_types=1);
namespace Inklet\Services;

use Inklet\Core\App;
use Inklet\Core\Markdown;
use PDO;
use RuntimeException;
use Throwable;

final class PostTransfer {
    public const MAX_BYTES = 50 * 1024 * 1024;
    private const MAX_POSTS = 10000;
    private const MEDIA_PATTERN = '/^[a-f0-9]{64}\.(?:jpg|png|webp|gif|ogg)$/';
    private const MEDIA_LINK_PATTERN = '~(?<![A-Za-z0-9])(?:https?://[A-Za-z0-9.\-\[\]:]+)?/media/([a-f0-9]{64}\.(?:jpg|png|webp|gif|ogg))~';

    public static function export(PDO $pdo, int $blogId): string {
        $query = $pdo->prepare(
            'SELECT p.*,s.source_hash,auto_title.post_id AS automatic_title_post_id FROM posts p
             LEFT JOIN imported_post_sources s ON s.post_id=p.id
             LEFT JOIN post_automatic_titles auto_title ON auto_title.post_id=p.id
             WHERE p.blog_id=? ORDER BY p.id'
        );
        $query->execute([$blogId]);
        $posts = $query->fetchAll();
        if (count($posts) > self::MAX_POSTS) {
            throw new RuntimeException('The export contains more than 10,000 entries.');
        }
        $tags = $pdo->prepare(
            'SELECT t.name FROM tags t JOIN post_tags pt ON pt.tag_id=t.id WHERE pt.post_id=? ORDER BY t.name'
        );
        $attachments = $pdo->prepare(
            'SELECT m.filename FROM post_media pm JOIN media_assets m ON m.id=pm.media_id
             WHERE pm.post_id=? AND m.blog_id=? ORDER BY pm.position'
        );
        $owned = $pdo->prepare(
            'SELECT filename FROM media_assets WHERE blog_id=? AND filename=?
             UNION ALL SELECT filename FROM upload_metadata WHERE blog_id=? AND filename=? LIMIT 1'
        );
        $media = [];
        $exportPosts = [];
        $mediaBytes = 0;
        foreach ($posts as $post) {
            $postId = (int)$post['id'];
            $tags->execute([$postId]);
            $attachments->execute([$postId, $blogId]);
            $attached = $attachments->fetchAll(PDO::FETCH_COLUMN);
            preg_match_all(self::MEDIA_LINK_PATTERN, (string)$post['body_markdown'], $matches);
            $files = array_unique(array_merge($attached, $matches[1]));
            $localFiles = array_fill_keys($attached, true);
            foreach ($matches[0] as $i => $link) {
                if (str_starts_with($link, '/') || str_starts_with($link, rtrim((string)App::config('url'), '/') . '/media/')) {
                    $localFiles[$matches[1][$i]] = true;
                }
            }
            foreach ($files as $filename) {
                if (isset($media[$filename])) continue;
                $owned->execute([$blogId, $filename, $blogId, $filename]);
                if ($owned->fetchColumn() === false) {
                    if (isset($localFiles[$filename])) {
                        throw new RuntimeException('A linked medium does not belong to this blog and cannot be exported.');
                    }
                    continue;
                }
                $path = App::$basePath . '/storage/uploads/' . $filename;
                $size = is_file($path) ? filesize($path) : false;
                if ($size === false || $size < 1 || $size > 10 * 1024 * 1024) {
                    throw new RuntimeException('A media file is missing or is too large for export.');
                }
                $mediaBytes += (int)ceil($size / 3) * 4;
                if ($mediaBytes > self::MAX_BYTES) {
                    throw new RuntimeException('The export exceeds the 50 MB limit.');
                }
                $data = file_get_contents($path);
                if ($data === false) throw new RuntimeException('A media file could not be read.');
                $media[$filename] = base64_encode($data);
            }
            $exportPosts[] = [
                'source' => $post['source_hash'] ?: self::localSource($blogId, $postId),
                'title' => $post['title'], 'slug' => $post['slug'], 'excerpt' => $post['excerpt'] ?? '',
                'automatic_title' => $post['automatic_title_post_id'] !== null,
                'body' => $post['body_markdown'], 'status' => $post['status'],
                'created' => (int)$post['created_at'], 'updated' => (int)$post['updated_at'],
                'published' => $post['published_at'] === null ? null : (int)$post['published_at'],
                'tags' => $tags->fetchAll(PDO::FETCH_COLUMN), 'attachments' => $attached,
            ];
        }
        $json = json_encode(
            ['format' => 'inklet-posts', 'version' => 1, 'posts' => $exportPosts, 'media' => $media],
            JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR
        );
        if (strlen($json) > self::MAX_BYTES) {
            throw new RuntimeException('The export exceeds the 50 MB limit.');
        }
        return $json;
    }

    public static function import(PDO $pdo, int $blogId, string $path, string $format): array {
        $size = is_file($path) ? filesize($path) : false;
        if ($size === false || $size < 1 || $size > self::MAX_BYTES) {
            throw new RuntimeException('The file is empty or larger than 50 MB.');
        }
        if ($format === 'writefreely') {
            [$posts, $media] = [self::readWriteFreely($path), []];
        } elseif ($format === 'inklet') {
            [$posts, $media] = self::readInklet($path);
        } else {
            throw new RuntimeException('Unknown import format.');
        }
        $known = [];
        $existing = $pdo->prepare('SELECT id FROM posts WHERE blog_id=?');
        $existing->execute([$blogId]);
        foreach ($existing->fetchAll(PDO::FETCH_COLUMN) as $postId) {
            $known[self::localSource($blogId, (int)$postId)] = true;
        }
        $existing = $pdo->prepare('SELECT source_hash FROM imported_post_sources WHERE blog_id=?');
        $existing->execute([$blogId]);
        foreach ($existing->fetchAll(PDO::FETCH_COLUMN) as $source) $known[$source] = true;
        $createdFiles = [];
        $imported = 0;
        $skipped = 0;
        $pdo->beginTransaction();
        try {
            foreach ($posts as $index => $post) {
                self::validatePost($post, $index + 1);
                if (isset($known[$post['source']])) {
                    $skipped++;
                    continue;
                }
                $known[$post['source']] = true;
                $body = $post['body'];
                $attachmentNames = $post['attachments'];
                preg_match_all(self::MEDIA_LINK_PATTERN, $body, $matches);
                $required = array_unique(array_merge($attachmentNames, $matches[1]));
                $localFiles = array_fill_keys($attachmentNames, true);
                foreach ($matches[0] as $i => $link) {
                    if (str_starts_with($link, '/')) $localFiles[$matches[1][$i]] = true;
                }
                $storedMedia = [];
                foreach ($required as $oldName) {
                    if (!array_key_exists($oldName, $media)) {
                        if ($format === 'writefreely' || !isset($localFiles[$oldName])) continue;
                        throw new RuntimeException('A media file referenced in the post is missing from the export.');
                    }
                    $storedMedia[$oldName] = self::restoreMedia($pdo, $blogId, $oldName, $media[$oldName], $createdFiles);
                }
                $body = preg_replace_callback(
                    self::MEDIA_LINK_PATTERN,
                    static fn(array $match): string => isset($storedMedia[$match[1]])
                        ? '/media/' . $storedMedia[$match[1]]['filename']
                        : $match[0],
                    $body
                );
                if ($body === null) throw new RuntimeException('Media links could not be processed.');
                $slug = unique_post_slug($post['slug'] !== '' ? $post['slug'] : $post['title'], $pdo, $blogId);
                $insert = $pdo->prepare(
                    'INSERT INTO posts(blog_id,title,slug,excerpt,body_markdown,status,created_at,updated_at,published_at)
                     VALUES(?,?,?,?,?,?,?,?,?)'
                );
                $insert->execute([
                    $blogId, $post['title'], $slug, $post['excerpt'], $body, $post['status'],
                    $post['created'], $post['updated'], $post['published'],
                ]);
                $postId = (int)$pdo->lastInsertId();
                if ($post['automatic_title'] ?? false) {
                    $pdo->prepare('INSERT INTO post_automatic_titles(post_id) VALUES(?)')->execute([$postId]);
                }
                $pdo->prepare('INSERT INTO imported_post_sources(blog_id,source_hash,post_id) VALUES(?,?,?)')
                    ->execute([$blogId, $post['source'], $postId]);
                foreach ($attachmentNames as $position => $filename) {
                    $pdo->prepare('INSERT INTO post_media(post_id,media_id,position) VALUES(?,?,?)')
                        ->execute([$postId, $storedMedia[$filename]['id'], $position]);
                }
                self::saveTags($pdo, $blogId, $postId, $post['tags']);
                $imported++;
            }
            $pdo->commit();
        } catch (Throwable $error) {
            if ($pdo->inTransaction()) $pdo->rollBack();
            MediaUploads::removeStored($createdFiles);
            throw $error;
        }
        return ['imported' => $imported, 'skipped' => $skipped];
    }

    private static function readWriteFreely(string $path): array {
        $handle = fopen($path, 'rb');
        if ($handle === false) throw new RuntimeException('The CSV file could not be opened.');
        try {
            $headers = fgetcsv($handle, 0, ',', '"', '');
            if (!is_array($headers)) throw new RuntimeException('The CSV file does not have a header row.');
            $headers[0] = preg_replace('/^\xEF\xBB\xBF/', '', (string)$headers[0]);
            if (count($headers) !== count(array_unique($headers))
                || array_diff(['id', 'slug', 'blog', 'url', 'created', 'title', 'body'], $headers) !== []) {
                throw new RuntimeException('The CSV header does not match the WriteFreely export.');
            }
            $posts = [];
            while (($row = fgetcsv($handle, 0, ',', '"', '')) !== false) {
                if ($row === [null]) continue;
                if (count($row) !== count($headers) || count($posts) >= self::MAX_POSTS) {
                    throw new RuntimeException('The CSV contains an invalid row or too many entries.');
                }
                $entry = array_combine($headers, $row);
                if (!is_array($entry)) throw new RuntimeException('The CSV line could not be read.');
                $parts = parse_url((string)$entry['url']);
                if (!is_array($parts) || !isset($parts['host']) || trim((string)$entry['id']) === '') {
                    throw new RuntimeException('The CSV contains an entry without a valid origin address or ID.');
                }
                if (trim((string)$entry['created']) === '') {
                    throw new RuntimeException('The CSV contains an entry with no creation date.');
                }
                try {
                    $created = (new \DateTimeImmutable((string)$entry['created']))->getTimestamp();
                } catch (\Exception $error) {
                    throw new RuntimeException('The CSV contains an invalid creation date.', 0, $error);
                }
                $originalBody = str_replace(["\\r\\n", "\\n", "\r\n", "\r"], "\n", (string)$entry['body']);
                $lines = preg_split('/\n{1,2}/', $originalBody, 2);
                if ($lines === false) throw new RuntimeException('The CSV line breaks could not be processed.');
                $title = trim(html_entity_decode(strip_tags(Markdown::render($lines[0])), ENT_QUOTES | ENT_HTML5, 'UTF-8'));
                if ($title === '') $title = trim((string)$entry['title']);
                if ($title === '') $title = 'Beitrag ' . $entry['id'];
                $title = mb_substr($title, 0, 190);
                $body = $lines[1] ?? '';
                if (trim($body) === '') $body = $originalBody;
                $published = trim((string)$entry['blog']) !== '' && trim((string)$entry['slug']) !== '';
                $posts[] = [
                    'source' => hash('sha256', 'writefreely:' . strtolower((string)$parts['host']) . ':' . $entry['id']),
                    'title' => $title, 'slug' => (string)$entry['slug'], 'excerpt' => '', 'body' => $body,
                    'status' => $published ? 'published' : 'draft',
                    'created' => $created, 'updated' => $created, 'published' => $published ? $created : null,
                    'tags' => [], 'attachments' => [],
                ];
            }
            return $posts;
        } finally {
            fclose($handle);
        }
    }

    private static function readInklet(string $path): array {
        $data = file_get_contents($path);
        if ($data === false) throw new RuntimeException('The export file could not be read.');
        try {
            $decoded = json_decode($data, true, 64, JSON_THROW_ON_ERROR);
        } catch (\JsonException $error) {
            throw new RuntimeException('The Inklet export file contains invalid JSON.', 0, $error);
        }
        if (!is_array($decoded) || ($decoded['format'] ?? null) !== 'inklet-posts'
            || ($decoded['version'] ?? null) !== 1 || !is_array($decoded['posts'] ?? null)
            || !array_is_list($decoded['posts']) || !is_array($decoded['media'] ?? null)
            || count($decoded['posts']) > self::MAX_POSTS) {
            throw new RuntimeException('The file is not a supported Inklet post export.');
        }
        return [$decoded['posts'], $decoded['media']];
    }

    private static function validatePost(mixed $post, int $number): void {
        if (!is_array($post) || (isset($post['automatic_title']) && !is_bool($post['automatic_title']))
            || !is_string($post['source'] ?? null)
            || preg_match('/^[a-f0-9]{64}$/', $post['source']) !== 1
            || !is_string($post['title'] ?? null) || trim($post['title']) === '' || mb_strlen($post['title']) > 190
            || !is_string($post['slug'] ?? null) || strlen($post['slug']) > 190
            || !is_string($post['body'] ?? null) || trim($post['body']) === '' || strlen($post['body']) > self::MAX_BYTES
            || !is_string($post['excerpt'] ?? null) || strlen($post['excerpt']) > 1000
            || !in_array($post['status'] ?? null, ['draft', 'published'], true)
            || !is_int($post['created'] ?? null) || !is_int($post['updated'] ?? null)
            || (($post['status'] === 'published') ? !is_int($post['published'] ?? null)
                : (($post['published'] ?? null) !== null && !is_int($post['published'])))
            || !is_array($post['tags'] ?? null) || count($post['tags']) > 10
            || !is_array($post['attachments'] ?? null) || count($post['attachments']) > 4
            || !array_is_list($post['tags']) || !array_is_list($post['attachments'])) {
            throw new RuntimeException('Entry ' . $number . ' contains invalid or excessively large data.');
        }
        foreach ($post['tags'] as $tag) {
            if (!is_string($tag) || trim($tag) === '' || strlen($tag) > 100) {
                throw new RuntimeException('Post ' . $number . ' contains an invalid tag.');
            }
        }
        foreach ($post['attachments'] as $filename) {
            if (!is_string($filename) || preg_match(self::MEDIA_PATTERN, $filename) !== 1) {
                throw new RuntimeException('Post ' . $number . ' contains an invalid media name.');
            }
        }
        if (count(array_unique($post['attachments'])) !== count($post['attachments'])) {
            throw new RuntimeException('Post ' . $number . ' contains duplicate media attachments.');
        }
    }

    private static function restoreMedia(PDO $pdo, int $blogId, string $oldName, mixed $encoded, array &$createdFiles): array {
        if (preg_match(self::MEDIA_PATTERN, $oldName) !== 1 || !is_string($encoded)
            || strlen($encoded) > 14 * 1024 * 1024) {
            throw new RuntimeException('An exported medium is invalid or too large.');
        }
        $bytes = base64_decode($encoded, true);
        if ($bytes === false || strlen($bytes) < 1 || strlen($bytes) > 10 * 1024 * 1024) {
            throw new RuntimeException('An exported medium could not be decoded.');
        }
        $mime = (new \finfo(FILEINFO_MIME_TYPE))->buffer($bytes);
        $extensions = ['image/jpeg' => 'jpg', 'image/png' => 'png', 'image/webp' => 'webp',
            'image/gif' => 'gif', 'audio/ogg' => 'ogg', 'application/ogg' => 'ogg'];
        if (!is_string($mime) || !isset($extensions[$mime]) || !str_ends_with($oldName, '.' . $extensions[$mime])) {
            throw new RuntimeException('The type of an exported medium is invalid.');
        }
        $width = null;
        $height = null;
        if (str_starts_with($mime, 'image/')) {
            $image = getimagesizefromstring($bytes);
            if ($image === false || $image['mime'] !== $mime || $image[0] < 1 || $image[1] < 1
                || $image[0] > 5000 || $image[1] > 5000 || $image[0] * $image[1] > 16000000) {
                throw new RuntimeException('An exported image is invalid or too large.');
            }
            [$width, $height] = [$image[0], $image[1]];
        } elseif (!str_starts_with($bytes, 'OggS')) {
            throw new RuntimeException('An exported OGG medium is invalid.');
        }
        $directory = App::$basePath . '/storage/uploads';
        if (!is_dir($directory) && !mkdir($directory, 0770, true) && !is_dir($directory)) {
            throw new RuntimeException('The upload folder could not be created.');
        }
        $filename = bin2hex(random_bytes(32)) . '.' . $extensions[$mime];
        $path = $directory . '/' . $filename;
        $handle = fopen($path, 'xb');
        if ($handle === false) throw new RuntimeException('A media file could not be created.');
        $createdFiles[] = $filename;
        try {
            if (fwrite($handle, $bytes) !== strlen($bytes)) {
                throw new RuntimeException('A media file could not be saved completely.');
            }
        } finally {
            fclose($handle);
        }
        $pdo->prepare('INSERT INTO media_assets(blog_id,filename,mime_type,size_bytes,width,height,created_at) VALUES(?,?,?,?,?,?,?)')
            ->execute([$blogId, $filename, $mime, strlen($bytes), $width, $height, time()]);
        return ['id' => (int)$pdo->lastInsertId(), 'filename' => $filename];
    }

    private static function saveTags(PDO $pdo, int $blogId, int $postId, array $tags): void {
        foreach (array_unique($tags) as $name) {
            $base = slugify($name);
            $slug = $base;
            $suffix = 2;
            do {
                $find = $pdo->prepare('SELECT id,name FROM tags WHERE blog_id=? AND slug=?');
                $find->execute([$blogId, $slug]);
                $tag = $find->fetch();
                if (!$tag || $tag['name'] === $name) break;
                $slug = $base . '-' . $suffix++;
            } while (true);
            if ($tag) {
                $id = (int)$tag['id'];
            } else {
                $pdo->prepare('INSERT INTO tags(blog_id,name,slug) VALUES(?,?,?)')->execute([$blogId, $name, $slug]);
                $id = (int)$pdo->lastInsertId();
            }
            $pdo->prepare('INSERT INTO post_tags(post_id,tag_id) VALUES(?,?)')->execute([$postId, $id]);
        }
    }

    private static function localSource(int $blogId, int $postId): string {
        return hash_hmac('sha256', 'inklet-export:' . $blogId . ':' . $postId, (string)App::config('key'));
    }
}
