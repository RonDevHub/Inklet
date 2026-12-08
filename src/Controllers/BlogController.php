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
        if (setting('mode', 'single') === 'single') {
            $primaryBlogSlug = primary_blog_slug();
            if ($primaryBlogSlug !== null) {
                $this->blog($primaryBlogSlug);
                return;
            }
        }
        $page = max(1, (int)($_GET['page'] ?? 1));
        $limit = 15;
        View::render('home', ['posts' => $this->posts(null, null, null, $limit, ($page - 1) * $limit), 'page' => $page]);
    }

    public function manifest(): void {
        $name = trim(setting('service_name', 'Inklet')) ?: 'Inklet';
        $description = 'A calm, privacy-focused platform for independent blogs.';
        $startUrl = '/';
        $themeColor = '#315f56';
        $icons = [
            [
                'src' => '/assets/app-icon-192.png',
                'sizes' => '192x192',
                'type' => 'image/png',
                'purpose' => 'any',
            ],
            [
                'src' => '/assets/app-icon-512.png',
                'sizes' => '512x512',
                'type' => 'image/png',
                'purpose' => 'any',
            ],
        ];
        $blogSlug = $_GET['blog'] ?? null;
        if (is_string($blogSlug) && preg_match('/^[a-z0-9-]+$/', $blogSlug) === 1) {
            $query = Database::connection()->prepare('SELECT id,title,description,accent_color FROM blogs WHERE slug=?');
            $query->execute([$blogSlug]);
            $blog = $query->fetch();
            if ($blog !== false) {
                $name = (string)$blog['title'];
                $blogDescription = trim(strip_tags((string)($blog['description'] ?? '')));
                if ($blogDescription !== '') {
                    $description = mb_substr($blogDescription, 0, 300);
                }
                if (is_string($blog['accent_color']) && preg_match('/^#[0-9a-fA-F]{6}$/', $blog['accent_color']) === 1) {
                    $themeColor = strtolower($blog['accent_color']);
                }
                $faviconQuery = Database::connection()->prepare(
                    "SELECT filename,width,height FROM upload_metadata WHERE blog_id=? AND kind='favicon'"
                );
                $faviconQuery->execute([(int)$blog['id']]);
                $favicon = $faviconQuery->fetch();
                if ($favicon !== false && is_string($favicon['filename'])
                    && preg_match('/^[a-f0-9]{64}\.png$/', $favicon['filename']) === 1
                    && (int)$favicon['width'] > 0 && (int)$favicon['width'] <= 512
                    && (int)$favicon['width'] === (int)$favicon['height']) {
                    array_unshift($icons, [
                        'src' => '/media/' . $favicon['filename'],
                        'sizes' => (int)$favicon['width'] . 'x' . (int)$favicon['height'],
                        'type' => 'image/png',
                        'purpose' => 'any',
                    ]);
                }
                $startUrl = blog_path($blogSlug);
            } else {
                $blogSlug = null;
            }
        } else {
            $blogSlug = null;
        }
        $manifestId = '/manifest.webmanifest'
            . ($blogSlug === null ? '' : '?blog=' . rawurlencode($blogSlug));
        $manifest = [
            'id' => $manifestId,
            'name' => $name,
            'short_name' => mb_substr($name, 0, 12),
            'description' => $description,
            'start_url' => $startUrl,
            'scope' => '/',
            'display' => 'standalone',
            'background_color' => '#faf9f6',
            'theme_color' => $themeColor,
            'icons' => $icons,
        ];
        header('Content-Type: application/manifest+json; charset=utf-8');
        header('Cache-Control: public, max-age=3600');
        echo json_encode(
            $manifest,
            JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP
                | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_THROW_ON_ERROR
        );
    }

    public function robots(): void {
        $siteUrl = rtrim((string)App::config('url'), '/');
        header('Content-Type: text/plain; charset=utf-8');
        header('Cache-Control: public, max-age=3600');
        echo "User-agent: *\n"
            . "Allow: /\n"
            . "Disallow: /admin\n"
            . "Disallow: /dashboard\n"
            . "Disallow: /editor\n"
            . "Disallow: /settings\n"
            . "Disallow: /cron\n"
            . 'Sitemap: ' . $siteUrl . "/sitemap.xml\n";
    }

    public function sitemap(): void {
        $siteUrl = rtrim((string)App::config('url'), '/');
        $locations = [$siteUrl . '/' => null];
        $blogs = Database::connection()->query('SELECT slug FROM blogs ORDER BY id')->fetchAll(PDO::FETCH_COLUMN);
        foreach ($blogs as $slug) {
            $locations[$siteUrl . blog_path((string)$slug)] = null;
        }
        $posts = Database::connection()->query(
            "SELECT p.slug,p.updated_at,b.slug AS blog_slug FROM posts p
             JOIN blogs b ON b.id=p.blog_id WHERE p.status='published' ORDER BY p.id"
        );
        foreach ($posts->fetchAll() as $post) {
            $path = '/blog/' . rawurlencode((string)$post['blog_slug']) . '/' . rawurlencode((string)$post['slug']);
            $locations[$siteUrl . $path] = (int)$post['updated_at'];
        }
        $xml = '<?xml version="1.0" encoding="UTF-8"?>'
            . '<urlset xmlns="http://www.sitemaps.org/schemas/sitemap/0.9">';
        foreach ($locations as $url => $updatedAt) {
            $xml .= '<url><loc>' . htmlspecialchars($url, ENT_XML1 | ENT_QUOTES, 'UTF-8') . '</loc>';
            if (is_int($updatedAt) && $updatedAt > 0) {
                $xml .= '<lastmod>' . gmdate(DATE_ATOM, $updatedAt) . '</lastmod>';
            }
            $xml .= '</url>';
        }
        $xml .= '</urlset>';
        header('Content-Type: application/xml; charset=utf-8');
        header('Cache-Control: public, max-age=3600');
        echo $xml;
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
        $pdo = Database::connection();
        $viewCountSql = $pdo->getAttribute(PDO::ATTR_DRIVER_NAME) === 'sqlite'
            ? 'INSERT INTO post_view_counts(post_id,view_count) VALUES(?,1)
               ON CONFLICT(post_id) DO UPDATE SET view_count=view_count+1'
            : 'INSERT INTO post_view_counts(post_id,view_count) VALUES(?,1)
               ON DUPLICATE KEY UPDATE view_count=view_count+1';
        $pdo->prepare($viewCountSql)->execute([(int)$post['id']]);
        $viewCountQuery = $pdo->prepare('SELECT view_count FROM post_view_counts WHERE post_id=?');
        $viewCountQuery->execute([(int)$post['id']]);
        $viewCount = (int)$viewCountQuery->fetchColumn();
        $viewSettingQuery = $pdo->prepare('SELECT show_view_count FROM blog_view_settings WHERE blog_id=?');
        $viewSettingQuery->execute([(int)$post['blog_id']]);
        $showViewCount = (bool)$viewSettingQuery->fetchColumn();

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
            'viewCount' => $viewCount,
            'showViewCount' => $showViewCount,
        ]);
    }

    private function blogDescription(array $blog): string {
        $html = Markdown::renderInlineFormatting((string)($blog['description'] ?? ''));
        $pdo = Database::connection();
        $mastodonPattern = '/(?<![A-Za-z0-9_])@([A-Za-z0-9_]+)@((?:[A-Za-z0-9](?:[A-Za-z0-9-]{0,61}[A-Za-z0-9])?\\.)+[A-Za-z0-9](?:[A-Za-z0-9-]{0,61}[A-Za-z0-9])?)(?![A-Za-z0-9.-])/';
        $html = preg_replace_callback($mastodonPattern, static function (array $matches): string {
            $username = $matches[1];
            $domain = $matches[2];
            if (filter_var($domain, FILTER_VALIDATE_DOMAIN, FILTER_FLAG_HOSTNAME) === false) {
                return $matches[0];
            }
            $url = 'https://' . $domain . '/@' . rawurlencode($username);
            return '<a href="' . Security::e($url) . '" rel="me" target="_blank">@' . Security::e($username) . '</a>';
        }, $html);
        if (!is_string($html)) {
            throw new \RuntimeException('Mastodon handles in the blog description could not be processed.');
        }

        $blueskyPattern = '/(?<![A-Za-z0-9_])@((?:[A-Za-z0-9](?:[A-Za-z0-9-]{0,61}[A-Za-z0-9])?\\.)+[A-Za-z0-9](?:[A-Za-z0-9-]{0,61}[A-Za-z0-9])?)(?![A-Za-z0-9.-])/';
        $html = preg_replace_callback($blueskyPattern, static function (array $matches): string {
            $handle = $matches[1];
            if (filter_var($handle, FILTER_VALIDATE_DOMAIN, FILTER_FLAG_HOSTNAME) === false) {
                return $matches[0];
            }
            $url = 'https://bsky.app/profile/' . rawurlencode($handle);
            return '<a href="' . Security::e($url) . '" target="_blank">@' . Security::e($handle) . '</a>';
        }, $html);
        if (!is_string($html)) {
            throw new \RuntimeException('Bluesky handles in the blog description could not be processed.');
        }

        $postTitles = [];
        $baseUrl = rtrim((string)App::config('url'), '/');
        $postPattern = '/\\[post=([a-z0-9]+(?:-[a-z0-9]+)*)\\]/';
        $html = preg_replace_callback($postPattern, static function (array $matches) use ($pdo, $blog, $baseUrl, &$postTitles): string {
            $slug = $matches[1];
            if (!array_key_exists($slug, $postTitles)) {
                $query = $pdo->prepare(
                    "SELECT title FROM posts WHERE blog_id=? AND slug=? AND status='published' LIMIT 1"
                );
                $query->execute([(int)$blog['id'], $slug]);
                $title = $query->fetchColumn();
                $postTitles[$slug] = $title === false ? null : (string)$title;
            }
            if ($postTitles[$slug] === null) {
                return $matches[0];
            }
            $url = $baseUrl . '/blog/' . rawurlencode((string)$blog['slug']) . '/' . rawurlencode($slug);
            return '<a href="' . Security::e($url) . '">' . Security::e($postTitles[$slug]) . '</a>';
        }, $html);
        if (!is_string($html)) {
            throw new \RuntimeException('Post placeholders in the blog description could not be processed.');
        }
        return $html;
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
            'page' => $page, 'pages' => $pages, 'blogDescriptionHtml' => $this->blogDescription($blog),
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
