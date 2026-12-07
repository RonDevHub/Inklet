<?php
declare(strict_types=1);
namespace Inklet\Controllers;

use Inklet\Core\App;
use Inklet\Core\Database;
use Inklet\Core\Markdown;
use Inklet\Core\Security;
use Inklet\Core\View;
use PDO;

final class BlogController {
    private function posts(?string $search = null, ?string $blogSlug = null, ?string $tagSlug = null, int $limit = 100, int $offset = 0): array {
        $sql = "SELECT DISTINCT p.*, b.title AS blog_title, b.slug AS blog_slug
                FROM posts p JOIN blogs b ON b.id = p.blog_id";
        $params = [];
        if ($tagSlug !== null) {
            $sql .= ' JOIN post_tags pt ON pt.post_id = p.id JOIN tags t ON t.id = pt.tag_id';
        }
        $sql .= " WHERE p.status = 'published'";
        if ($search !== null && $search !== '') {
            $sql .= ' AND (p.title LIKE ? OR p.excerpt LIKE ? OR p.body_markdown LIKE ?)';
            $needle = '%' . $search . '%';
            array_push($params, $needle, $needle, $needle);
        }
        if ($blogSlug !== null) {
            $sql .= ' AND b.slug = ?';
            $params[] = $blogSlug;
        }
        if ($tagSlug !== null) {
            $sql .= ' AND t.slug = ?';
            $params[] = $tagSlug;
        }
        $sql .= ' ORDER BY p.published_at DESC, p.id DESC LIMIT ? OFFSET ?';
        $params[] = $limit;
        $params[] = $offset;
        $query = Database::connection()->prepare($sql);
        foreach ($params as $index => $value) {
            $query->bindValue($index + 1, $value, is_int($value) ? PDO::PARAM_INT : PDO::PARAM_STR);
        }
        $query->execute();
        return $query->fetchAll();
    }

    public function home(): void {
        $page = max(1, (int)($_GET['page'] ?? 1));
        $limit = 15;
        View::render('home', ['posts' => $this->posts(null, null, null, $limit, ($page - 1) * $limit), 'page' => $page]);
    }

    public function post(string $slug): void {
        $query = Database::connection()->prepare(
            "SELECT p.*, b.title AS blog_title, b.slug AS blog_slug FROM posts p
             JOIN blogs b ON b.id = p.blog_id WHERE p.slug = ? AND p.status = 'published'
             ORDER BY p.published_at DESC LIMIT 1"
        );
        $query->execute([$slug]);
        $post = $query->fetch();
        $this->renderPost($post ?: null);
    }

    public function blogPost(string $blogSlug, string $postSlug): void {
        $query = Database::connection()->prepare(
            "SELECT p.*, b.title AS blog_title, b.slug AS blog_slug FROM posts p
             JOIN blogs b ON b.id = p.blog_id
             WHERE b.slug = ? AND p.slug = ? AND p.status = 'published' LIMIT 1"
        );
        $query->execute([$blogSlug, $postSlug]);
        $post = $query->fetch();
        $this->renderPost($post ?: null);
    }

    private function renderPost(?array $post): void {
        if ($post === null) {
            http_response_code(404);
            exit('Article not found');
        }
        $tagQuery = Database::connection()->prepare(
            'SELECT t.name,t.slug FROM tags t JOIN post_tags pt ON pt.tag_id=t.id
             WHERE pt.post_id=? ORDER BY t.name'
        );
        $tagQuery->execute([$post['id']]);
        $blogQuery = Database::connection()->prepare('SELECT * FROM blogs WHERE id=?');
        $blogQuery->execute([(int)$post['blog_id']]);
        $blog = $blogQuery->fetch();
        $imageQuery = Database::connection()->prepare('SELECT kind,filename FROM upload_metadata WHERE blog_id=?');
        $imageQuery->execute([(int)$post['blog_id']]);
        $images = [];
        foreach ($imageQuery->fetchAll() as $image) {
            $images[$image['kind']] = $image;
        }
        $attachmentQuery = Database::connection()->prepare(
            'SELECT m.filename,m.mime_type FROM post_media pm JOIN media_assets m ON m.id=pm.media_id
             WHERE pm.post_id=? ORDER BY pm.position'
        );
        $attachmentQuery->execute([(int)$post['id']]);
        $signatureQuery = Database::connection()->prepare('SELECT signature FROM blog_metadata WHERE blog_id=?');
        $signatureQuery->execute([(int)$post['blog_id']]);
        View::render('post', [
            'post' => $post,
            'blog' => $blog,
            'images' => $images,
            'attachments' => $attachmentQuery->fetchAll(),
            'blogSignature' => (string)($signatureQuery->fetchColumn() ?: ''),
            'html' => Markdown::render(Markdown::postBody($post)),
            'tags' => $tagQuery->fetchAll(),
        ]);
    }

    public function blog(string $slug): void {
        $query = Database::connection()->prepare('SELECT * FROM blogs WHERE slug = ?');
        $query->execute([$slug]);
        $blog = $query->fetch();
        if (!$blog) {
            http_response_code(404);
            exit('Blog could not be found');
        }
        $imageQuery = Database::connection()->prepare('SELECT kind,filename FROM upload_metadata WHERE blog_id=?');
        $imageQuery->execute([(int)$blog['id']]);
        $images = [];
        foreach ($imageQuery->fetchAll() as $image) {
            $images[$image['kind']] = $image;
        }
        $count = Database::connection()->prepare("SELECT COUNT(*) FROM posts WHERE blog_id=? AND status='published'");
        $count->execute([(int)$blog['id']]);
        $limit = 10;
        $pages = max(1, (int)ceil((int)$count->fetchColumn() / $limit));
        $requestedPage = filter_var($_GET['page'] ?? 1, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
        $page = min($pages, $requestedPage === false ? 1 : $requestedPage);
        $posts = $this->posts(null, $slug, null, $limit, ($page - 1) * $limit);
        $tags = Database::connection()->prepare(
            'SELECT DISTINCT t.name, t.slug FROM tags t JOIN post_tags pt ON pt.tag_id = t.id
             JOIN posts p ON p.id = pt.post_id WHERE t.blog_id = ? AND p.status = ? ORDER BY t.name'
        );
        $tags->execute([$blog['id'], 'published']);
        View::render('blog', [
            'blog' => $blog, 'posts' => $posts, 'tags' => $tags->fetchAll(), 'images' => $images,
            'page' => $page, 'pages' => $pages,
        ]);
    }

    public function search(): void {
        $term = $_GET['q'] ?? '';
        $term = is_string($term) ? mb_substr(trim($term), 0, 100) : '';
        $blogSlug = $_GET['blog'] ?? null;
        $blogSlug = is_string($blogSlug) && preg_match('/^[a-z0-9-]+$/', $blogSlug) ? $blogSlug : null;
        View::render('search', ['posts' => $this->posts($term, $blogSlug), 'term' => $term, 'blogSlug' => $blogSlug]);
    }

    public function tag(string $slug): void {
        View::render('tag', ['posts' => $this->posts(null, null, $slug), 'tag' => $slug]);
    }

    public function rss(): void {
        $this->feed(false);
    }

    public function blogRss(string $slug): void {
        $this->feed(false, $slug);
    }

    public function atom(): void {
        $this->feed(true);
    }

    private function feed(bool $atom, ?string $blogSlug = null): void {
        $baseUrl = rtrim((string)App::config('url'), '/');
        $homeUrl = $baseUrl;
        $serviceName = setting('service_name', 'Inklet');
        if ($blogSlug !== null) {
            $blogQuery = Database::connection()->prepare('SELECT title FROM blogs WHERE slug=?');
            $blogQuery->execute([$blogSlug]);
            $blogTitle = $blogQuery->fetchColumn();
            if ($blogTitle === false) {
                http_response_code(404);
                exit('Blog could not be found');
            }
            $serviceName = (string)$blogTitle;
            $homeUrl = $baseUrl . '/blog/' . rawurlencode($blogSlug);
        }
        $posts = $this->posts(null, $blogSlug, null, 50);
        $lastModified = 0;
        if ($posts !== []) {
            $lastModified = max(array_map(
                static fn(array $post): int => (int)$post['updated_at'],
                $posts
            ));
        }
        $etag = '"' . hash('sha256', serialize($posts)) . '"';
        header('ETag: ' . $etag);
        header('Last-Modified: ' . gmdate('D, d M Y H:i:s', $lastModified) . ' GMT');
        header('Cache-Control: public, max-age=300');
        if (trim((string)($_SERVER['HTTP_IF_NONE_MATCH'] ?? '')) === $etag) {
            http_response_code(304);
            return;
        }

        $xml = $atom
            ? $this->atomXml($posts, $baseUrl, $serviceName)
            : $this->rssXml($posts, $homeUrl, $serviceName);
        header('Content-Type: application/' . ($atom ? 'atom+xml' : 'rss+xml') . '; charset=utf-8');
        echo $xml;
    }

    private function rssXml(array $posts, string $homeUrl, string $serviceName): string {
        $xml = '<?xml version="1.0" encoding="UTF-8"?>' . "\n";
        $xml .= '<rss version="2.0"><channel><title>' . $this->xml($serviceName)
            . '</title><link>' . $this->xml($homeUrl) . '</link><description>'
            . $this->xml($serviceName) . '</description>';
        foreach ($posts as $post) {
            $url = rtrim((string)App::config('url'), '/') . '/blog/'
                . rawurlencode($post['blog_slug']) . '/' . rawurlencode($post['slug']);
            [$summary] = Markdown::overview($post);
            $description = html_entity_decode(strip_tags($summary), ENT_QUOTES | ENT_HTML5, 'UTF-8');
            $xml .= '<item><title>' . $this->xml($post['title']) . '</title><link>' . $this->xml($url)
                . '</link><guid isPermaLink="true">' . $this->xml($url) . '</guid><pubDate>'
                . gmdate(DATE_RSS, (int)$post['published_at']) . '</pubDate><description>'
                . $this->xml($description) . '</description></item>';
        }
        return $xml . '</channel></rss>';
    }

    private function atomXml(array $posts, string $baseUrl, string $serviceName): string {
        $updated = $posts === [] ? 0 : max(array_map(static fn(array $post): int => (int)$post['updated_at'], $posts));
        $xml = '<?xml version="1.0" encoding="UTF-8"?>' . "\n";
        $xml .= '<feed xmlns="http://www.w3.org/2005/Atom"><title>' . $this->xml($serviceName)
            . '</title><id>' . $this->xml($baseUrl . '/') . '</id><link href="' . $this->xml($baseUrl . '/atom.xml')
            . '" rel="self"/><updated>' . gmdate(DATE_ATOM, $updated) . '</updated>';
        foreach ($posts as $post) {
            $url = $baseUrl . '/blog/' . rawurlencode($post['blog_slug']) . '/' . rawurlencode($post['slug']);
            [$before, $after, $hasMore] = Markdown::splitMore((string)$post['body_markdown']);
            $content = $hasMore ? $before . $after : $before;
            $xml .= '<entry><title>' . $this->xml($post['title']) . '</title><id>' . $this->xml($url)
                . '</id><link href="' . $this->xml($url) . '"/><published>'
                . gmdate(DATE_ATOM, (int)$post['published_at']) . '</published><updated>'
                . gmdate(DATE_ATOM, (int)$post['updated_at']) . '</updated><content type="text">'
                . $this->xml($content) . '</content></entry>';
        }
        return $xml . '</feed>';
    }

    private function xml(string $value): string {
        return htmlspecialchars($value, ENT_XML1 | ENT_QUOTES, 'UTF-8');
    }
}
