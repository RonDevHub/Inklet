<?php
declare(strict_types=1);
namespace Inklet\Controllers;

use Inklet\Core\App;
use Inklet\Core\Database;
use Inklet\Core\Markdown;
use Inklet\Core\PostSearch;
use Inklet\Core\Security;
use Inklet\Core\View;
use Inklet\Services\DraftSharing;
use Inklet\Services\ErrorPages;
use Inklet\Services\Reactions;
use Inklet\Services\Captcha;
use Inklet\Services\BlogEntitlements;
use Inklet\Services\BlogReach;
use Inklet\Services\BlogVisibility;
use PDO;

final class BlogController {
    private function posts(
        ?string $search = null,
        ?string $blogSlug = null,
        ?string $tagSlug = null,
        int $limit = 100,
        int $offset = 0,
        ?string $tagName = null
    ): array {
        $pdo = Database::connection();
        $sql = "SELECT DISTINCT p.*, b.title AS blog_title, b.slug AS blog_slug,
                    b.verified_at AS blog_verified_at
                FROM posts p JOIN blogs b ON b.id = p.blog_id";
        $params = [];
        if ($tagSlug !== null || $tagName !== null) {
            $sql .= ' JOIN post_tags pt ON pt.post_id = p.id JOIN tags t ON t.id = pt.tag_id';
        }
        $sql .= " WHERE p.status = 'published' AND " . BlogReach::publicPostPredicate();
        if ($blogSlug === null) {
            $sql .= " AND b.visibility='public'";
        }
        if ($search !== null && $search !== '') {
            [$searchCondition, $searchParams] = PostSearch::condition($pdo, $search);
            $sql .= $searchCondition;
            array_push($params, ...$searchParams);
        }
        if ($blogSlug !== null) {
            $sql .= ' AND b.slug = ?';
            $params[] = $blogSlug;
        }
        if ($tagSlug !== null) {
            $sql .= ' AND t.slug = ?';
            $params[] = $tagSlug;
        }
        if ($tagName !== null) {
            $sql .= ' AND t.name = ?';
            $params[] = $tagName;
        }
        $sql .= ' ORDER BY p.published_at DESC, p.id DESC LIMIT ? OFFSET ?';
        $params[] = $limit;
        $params[] = $offset;
        $query = $pdo->prepare($sql);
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
                $primaryBlogQuery = Database::connection()->prepare('SELECT * FROM blogs WHERE slug=?');
                $primaryBlogQuery->execute([$primaryBlogSlug]);
                $primaryBlog = $primaryBlogQuery->fetch(PDO::FETCH_ASSOC);
                if (is_array($primaryBlog)) {
                    $mode = BlogVisibility::mode($primaryBlog);
                    $canShowToCurrentVisitor = $mode === 'public'
                        || ($mode === 'unlisted'
                            ? BlogVisibility::isOwner($primaryBlog)
                            : BlogVisibility::canView($primaryBlog));
                    if ($canShowToCurrentVisitor) {
                        $this->blog($primaryBlogSlug);
                        return;
                    }
                }
                ErrorPages::render('empty-instance');
                return;
            }
        }
        $page = max(1, (int)($_GET['page'] ?? 1));
        $limit = 15;
        $posts = $this->posts(null, null, null, $limit, ($page - 1) * $limit);
        if ($posts === []) {
            ErrorPages::render('empty-instance');
            return;
        }
        View::render('home', ['posts' => $posts, 'page' => $page]);
    }

    public function manifest(): void {
        $name = trim(setting('service_name', 'Inklet')) ?: 'Inklet';
        $description = 'A calm, privacy-focused platform for independent blogs.';
        $startUrl = '/';
        $themeColor = '#315f56';
        $privateManifest = false;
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
            $query = Database::connection()->prepare(
                'SELECT id,title,description,accent_color,slug,user_id,visibility,visibility_password_hash
                 FROM blogs WHERE slug=?'
            );
            $query->execute([$blogSlug]);
            $blog = $query->fetch();
            if ($blog !== false
                && BlogVisibility::canView($blog)
                && !BlogReach::isBlogRestricted(Database::connection(), (int)$blog['id'])) {
                $this->setVisibilityHeaders($blog);
                $privateManifest = BlogVisibility::mode($blog) !== 'public';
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
        header('Cache-Control: ' . ($privateManifest
            ? 'private, no-store, max-age=0'
            : 'public, max-age=3600'));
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
        $blogs = Database::connection()->query(
            "SELECT b.slug FROM blogs b
             WHERE b.visibility='public' AND NOT EXISTS (
                 SELECT 1 FROM community_reach_restrictions reach
                 WHERE reach.active=1 AND reach.target_type='blog' AND reach.target_id=b.id
             ) ORDER BY b.id"
        )->fetchAll(PDO::FETCH_COLUMN);
        foreach ($blogs as $slug) {
            $locations[$siteUrl . blog_path((string)$slug)] = null;
        }
        $posts = Database::connection()->query(
            "SELECT p.slug,p.updated_at,b.slug AS blog_slug FROM posts p
             JOIN blogs b ON b.id=p.blog_id
             WHERE p.status='published' AND b.visibility='public' AND "
                . BlogReach::publicPostPredicate() . ' ORDER BY p.id'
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
            "SELECT p.*, b.title AS blog_title, b.slug AS blog_slug,b.user_id,b.visibility,b.visibility_password_hash
             FROM posts p
             JOIN blogs b ON b.id = p.blog_id WHERE p.slug = ? AND p.status = 'published'
             AND " . BlogReach::publicPostPredicate() . ' ORDER BY p.published_at DESC LIMIT 1'
        );
        $query->execute([$slug]);
        $post = $query->fetch();
        if (is_array($post)) {
            $returnTo = '/blog/' . rawurlencode((string)$post['blog_slug'])
                . '/' . rawurlencode((string)$post['slug']);
            if (!$this->requireBlogAccess($post, $returnTo)) {
                return;
            }
        }
        if ($post === false) {
            $restrictedQuery = Database::connection()->prepare(
                "SELECT p.id AS post_id,p.blog_id,b.* FROM posts p JOIN blogs b ON b.id=p.blog_id
                 WHERE p.slug=? AND p.status='published' ORDER BY p.published_at DESC LIMIT 1"
            );
            $restrictedQuery->execute([$slug]);
            $restrictedPost = $restrictedQuery->fetch(PDO::FETCH_ASSOC);
            if (is_array($restrictedPost) && BlogReach::isPostRestricted(
                Database::connection(),
                (int)$restrictedPost['post_id'],
                (int)$restrictedPost['blog_id']
            )) {
                if (!BlogVisibility::canView($restrictedPost)) {
                    ErrorPages::render('blog-not-found');
                    return;
                }
                ErrorPages::render('post-restricted', $restrictedPost);
                return;
            }
        }
        $this->renderPost($post ?: null);
    }

    public function blogPost(string $blogSlug, string $postSlug): void {
        if ($postSlug === 'unlock') {
            header('Location: /blog/' . rawurlencode($blogSlug), true, 303);
            return;
        }
        $blogQuery = Database::connection()->prepare('SELECT * FROM blogs WHERE slug=?');
        $blogQuery->execute([$blogSlug]);
        $blog = $blogQuery->fetch(PDO::FETCH_ASSOC);
        if (!is_array($blog)) {
            ErrorPages::render('blog-not-found');
            return;
        }
        if (BlogReach::isBlogRestricted(Database::connection(), (int)$blog['id'])) {
            $canView = BlogVisibility::canView($blog);
            ErrorPages::render($canView ? 'blog-restricted' : 'blog-not-found', $canView ? $blog : null);
            return;
        }
        $returnTo = '/blog/' . rawurlencode($blogSlug) . '/' . rawurlencode($postSlug);
        if (!$this->requireBlogAccess($blog, $returnTo)) {
            return;
        }
        $query = Database::connection()->prepare(
            "SELECT p.*, b.title AS blog_title, b.slug AS blog_slug,b.user_id,b.visibility,b.visibility_password_hash
             FROM posts p
             JOIN blogs b ON b.id = p.blog_id
             WHERE b.slug = ? AND p.slug = ? AND p.status = 'published'
             AND " . BlogReach::publicPostPredicate() . ' LIMIT 1'
        );
        $query->execute([$blogSlug, $postSlug]);
        $post = $query->fetch();
        if ($post !== false) {
            $this->renderPost($post);
            return;
        }
        $restrictedPostQuery = Database::connection()->prepare(
            "SELECT id,blog_id FROM posts WHERE blog_id=? AND slug=? AND status='published' LIMIT 1"
        );
        $restrictedPostQuery->execute([(int)$blog['id'], $postSlug]);
        $restrictedPost = $restrictedPostQuery->fetch(PDO::FETCH_ASSOC);
        if (is_array($restrictedPost) && BlogReach::isPostRestricted(
            Database::connection(),
            (int)$restrictedPost['id'],
            (int)$restrictedPost['blog_id']
        )) {
            ErrorPages::render('post-restricted', $blog);
            return;
        }
        $this->renderPost(null, false, $blog);
    }

    public function draftPreview(string $token): void {
        header('Cache-Control: private, no-store, max-age=0');
        header('X-Robots-Tag: noindex, nofollow, noarchive');
        header('Referrer-Policy: no-referrer');
        $this->renderPost(DraftSharing::findDraftByToken($token), true);
    }

    private function renderPost(?array $post, bool $isDraftPreview = false, ?array $notFoundBlog = null): void {
        if ($post === null) {
            ErrorPages::render($notFoundBlog === null ? 'page-not-found' : 'post-not-found', $notFoundBlog);
            return;
        }
        if (!$isDraftPreview) {
            $this->setVisibilityHeaders($post);
        }
        $pdo = Database::connection();
        if (BlogReach::isPostRestricted($pdo, (int)$post['id'], (int)$post['blog_id'])) {
            $blogQuery = $pdo->prepare('SELECT * FROM blogs WHERE id=?');
            $blogQuery->execute([(int)$post['blog_id']]);
            $blog = $blogQuery->fetch(PDO::FETCH_ASSOC);
            ErrorPages::render('post-restricted', is_array($blog) ? $blog : null);
            return;
        }
        $viewCount = 0;
        if (!$isDraftPreview) {
            $viewCountSql = $pdo->getAttribute(PDO::ATTR_DRIVER_NAME) === 'sqlite'
                ? 'INSERT INTO post_view_counts(post_id,view_count) VALUES(?,1)
                   ON CONFLICT(post_id) DO UPDATE SET view_count=view_count+1'
                : 'INSERT INTO post_view_counts(post_id,view_count) VALUES(?,1)
                   ON DUPLICATE KEY UPDATE view_count=view_count+1';
            $pdo->prepare($viewCountSql)->execute([(int)$post['id']]);
            $viewCountQuery = $pdo->prepare('SELECT view_count FROM post_view_counts WHERE post_id=?');
            $viewCountQuery->execute([(int)$post['id']]);
            $viewCount = (int)$viewCountQuery->fetchColumn();
        }
        $viewSettingQuery = $pdo->prepare('SELECT show_view_count FROM blog_view_settings WHERE blog_id=?');
        $viewSettingQuery->execute([(int)$post['blog_id']]);
        $showViewCount = !$isDraftPreview && (bool)$viewSettingQuery->fetchColumn();
        $reportEnabled = !$isDraftPreview && setting('community_reports_enabled', '1') === '1';
        if ($reportEnabled) {
            header('Cache-Control: private, no-store, max-age=0');
        }
        $reactionsEnabled = false;
        $reactionCounts = [];
        $currentReaction = null;
        if (!$isDraftPreview) {
            $reactionSettingQuery = $pdo->prepare('SELECT enabled FROM blog_reaction_settings WHERE blog_id=?');
            $reactionSettingQuery->execute([(int)$post['blog_id']]);
            $reactionsEnabled = BlogEntitlements::reactionsEnabled(
                $pdo,
                (int)$post['blog_id'],
                (bool)$reactionSettingQuery->fetchColumn()
            );
            if ($reactionsEnabled) {
                header('Cache-Control: private, no-store, max-age=0');
                $visitorHash = Reactions::visitorHash(true);
                $reactionCounts = Reactions::counts($pdo, (int)$post['id']);
                $currentReaction = Reactions::current($pdo, (int)$post['id'], $visitorHash);
            }
        }

        $tagQuery = Database::connection()->prepare(
            'SELECT t.name,t.slug FROM tags t JOIN post_tags pt ON pt.tag_id=t.id
             WHERE pt.post_id=? ORDER BY t.name'
        );
        $tagQuery->execute([$post['id']]);
        $blogQuery = Database::connection()->prepare('SELECT * FROM blogs WHERE id=?');
        $blogQuery->execute([(int)$post['blog_id']]);
        $blog = $blogQuery->fetch();
        $imageQuery = Database::connection()->prepare('SELECT kind,filename,width,height FROM upload_metadata WHERE blog_id=?');
        $imageQuery->execute([(int)$post['blog_id']]);
        $images = [];
        foreach ($imageQuery->fetchAll() as $image) {
            $images[$image['kind']] = $image;
        }
        $attachmentQuery = Database::connection()->prepare(
            'SELECT m.filename,m.mime_type,m.width,m.height FROM post_media pm JOIN media_assets m ON m.id=pm.media_id
             WHERE pm.post_id=? ORDER BY pm.position'
        );
        $attachmentQuery->execute([(int)$post['id']]);
        $signatureQuery = Database::connection()->prepare(
            'SELECT signature,footnote_margin_notes FROM blog_metadata WHERE blog_id=?'
        );
        $signatureQuery->execute([(int)$post['blog_id']]);
        $blogMetadata = $signatureQuery->fetch() ?: [];
        $signature = (string)($blogMetadata['signature'] ?? '');
        $footnoteMarginNotes = (bool)($blogMetadata['footnote_margin_notes'] ?? false);
        $reportCaptcha = null;
        if ($reportEnabled) {
            $captchaConfiguration = Captcha::configurationFor('report');
            $reportCaptcha = [
                'provider' => $captchaConfiguration['provider'],
                'site_key' => (string)$captchaConfiguration['site_key'],
                'cap_endpoint' => Captcha::capWidgetEndpoint(),
                'cap_assets_base' => Captcha::capAssetsBase(),
                'cap_widget_script_url' => Captcha::capWidgetScriptUrl(),
                'challenge' => Captcha::challenge('report'),
            ];
        }
        View::render('post', [
            'post' => $post,
            'blog' => $blog,
            'images' => $images,
            'attachments' => $attachmentQuery->fetchAll(),
            'blogSignatureHtml' => $signature === '' ? '' : Markdown::renderSignature($signature),
            'html' => Markdown::render(Markdown::postBody($post), false, $footnoteMarginNotes),
            'tags' => $tagQuery->fetchAll(),
            'viewCount' => $viewCount,
            'showViewCount' => $showViewCount,
            'reactionsEnabled' => $reactionsEnabled,
            'reactionCounts' => $reactionCounts,
            'currentReaction' => $currentReaction,
            'reactionOptions' => Reactions::OPTIONS,
            'reportEnabled' => $reportEnabled,
            'reportCaptcha' => $reportCaptcha,
            'isDraftPreview' => $isDraftPreview,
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
            return '<a href="' . Security::e($url) . '" rel="me" target="_blank" style="white-space: nowrap;"><svg style="height: 1.1em; width: auto; display: inline; vertical-align: -0.15em; margin-right: 0.1em;" viewBox="0 0 640 640"><path fill="currentColor" d="M529 243.1C529 145.9 465.3 117.4 465.3 117.4C402.8 88.7 236.7 89 174.8 117.4C174.8 117.4 111.1 145.9 111.1 243.1C111.1 358.8 104.5 502.5 216.7 532.2C257.2 542.9 292 545.2 320 543.6C370.8 540.8 399.3 525.5 399.3 525.5L397.6 488.6C397.6 488.6 361.3 500 320.5 498.7C280.1 497.3 237.5 494.3 230.9 444.7C230.3 440.1 230 435.4 230 430.8C315.6 451.7 388.7 439.9 408.7 437.5C464.8 430.8 513.7 396.2 519.9 364.6C529.7 314.8 528.9 243.1 528.9 243.1zM453.9 368.3L407.3 368.3L407.3 254.1C407.3 204.4 343.3 202.5 343.3 261L343.3 323.5L297 323.5L297 261C297 202.5 233 204.4 233 254.1L233 368.3L186.3 368.3C186.3 246.2 181.1 220.4 204.7 193.3C230.6 164.4 284.5 162.5 308.5 199.4L320.1 218.9L331.7 199.4C355.8 162.3 409.8 164.6 435.5 193.3C459.2 220.6 453.9 246.3 453.9 368.3L453.9 368.3z"/></svg>@' . Security::e($username) . '</a>';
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
            return '<a href="' . Security::e($url) . '" target="_blank" style="white-space: nowrap;"><svg style="height: 1em; width: auto; display: inline; vertical-align: -0.15em; margin-right: 0.1em;" viewBox="0 0 640 640"><path fill="currentColor" d="M439.8 358.7C436.5 358.3 433.1 357.9 429.8 357.4C433.2 357.8 436.5 358.3 439.8 358.7zM320 291.1C293.9 240.4 222.9 145.9 156.9 99.3C93.6 54.6 69.5 62.3 53.6 69.5C35.3 77.8 32 105.9 32 122.4C32 138.9 41.1 258 47 277.9C66.5 343.6 136.1 365.8 200.2 358.6C203.5 358.1 206.8 357.7 210.2 357.2C206.9 357.7 203.6 358.2 200.2 358.6C106.3 372.6 22.9 406.8 132.3 528.5C252.6 653.1 297.1 501.8 320 425.1C342.9 501.8 369.2 647.6 505.6 528.5C608 425.1 533.7 372.5 439.8 358.6C436.5 358.2 433.1 357.8 429.8 357.3C433.2 357.7 436.5 358.2 439.8 358.6C503.9 365.7 573.4 343.5 593 277.9C598.9 258 608 139 608 122.4C608 105.8 604.7 77.7 586.4 69.5C570.6 62.4 546.4 54.6 483.2 99.3C417.1 145.9 346.1 240.4 320 291.1z"/></svg>@' . Security::e($handle) . '</a>';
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
                    "SELECT p.title FROM posts p JOIN blogs b ON b.id=p.blog_id
                     WHERE p.blog_id=? AND p.slug=? AND p.status='published'
                     AND " . BlogReach::publicPostPredicate() . ' LIMIT 1'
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
        $pdo = Database::connection();
        $query = $pdo->prepare('SELECT * FROM blogs WHERE slug = ?');
        $query->execute([$slug]);
        $blog = $query->fetch();
        if (!$blog) {
            ErrorPages::render('blog-not-found');
            return;
        }
        if (BlogReach::isBlogRestricted($pdo, (int)$blog['id'])) {
            $canView = BlogVisibility::canView($blog);
            ErrorPages::render($canView ? 'blog-restricted' : 'blog-not-found', $canView ? $blog : null);
            return;
        }
        if (!$this->requireBlogAccess($blog, '/blog/' . rawurlencode($slug))) {
            return;
        }
        $this->setVisibilityHeaders($blog);
        $imageQuery = Database::connection()->prepare('SELECT kind,filename,width,height FROM upload_metadata WHERE blog_id=?');
        $imageQuery->execute([(int)$blog['id']]);
        $images = [];
        foreach ($imageQuery->fetchAll() as $image) {
            $images[$image['kind']] = $image;
        }
        $count = $pdo->prepare(
            "SELECT COUNT(*) FROM posts p JOIN blogs b ON b.id=p.blog_id
             WHERE p.blog_id=? AND p.status='published' AND " . BlogReach::publicPostPredicate()
        );
        $count->execute([(int)$blog['id']]);
        $limit = 10;
        $pages = max(1, (int)ceil((int)$count->fetchColumn() / $limit));
        $requestedPage = filter_var($_GET['page'] ?? 1, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
        $page = min($pages, $requestedPage === false ? 1 : $requestedPage);
        $posts = $this->posts(null, $slug, null, $limit, ($page - 1) * $limit);
        if ($posts === []) {
            ErrorPages::render('empty-blog', $blog);
            return;
        }
        $tags = Database::connection()->prepare(
            'SELECT DISTINCT t.name, t.slug FROM tags t JOIN post_tags pt ON pt.tag_id = t.id
             JOIN posts p ON p.id = pt.post_id JOIN blogs b ON b.id=p.blog_id
             WHERE t.blog_id = ? AND p.status = ? AND ' . BlogReach::publicPostPredicate() . ' ORDER BY t.name'
        );
        $tags->execute([$blog['id'], 'published']);
        View::render('blog', [
            'blog' => $blog, 'posts' => $posts, 'tags' => $tags->fetchAll(), 'images' => $images,
            'page' => $page, 'pages' => $pages, 'blogDescriptionHtml' => $this->blogDescription($blog),
        ]);
    }

    public function unlock(string $slug): void {
        Security::verifyCsrf();
        header('Cache-Control: no-store');
        $query = Database::connection()->prepare('SELECT * FROM blogs WHERE slug=?');
        $query->execute([$slug]);
        $blog = $query->fetch(PDO::FETCH_ASSOC);
        if (!is_array($blog)) {
            ErrorPages::render('blog-not-found');
            return;
        }

        $returnTo = $this->safeBlogReturnPath($slug, $_POST['return_to'] ?? null);
        if (BlogVisibility::mode($blog) !== 'password') {
            header('Location: ' . $returnTo, true, 303);
            return;
        }
        if (!BlogVisibility::consumePasswordAttempt((int)$blog['id'])) {
            $_SESSION['_blog_visibility_toast'] = [
                'type' => 'error',
                'message' => 'Too many attempts. Please wait a moment before trying again.',
            ];
            header('Location: ' . $returnTo, true, 303);
            return;
        }
        $password = is_string($_POST['password'] ?? null) ? $_POST['password'] : '';
        if (BlogVisibility::verifyAndGrant($blog, $password)) {
            session_regenerate_id(true);
            $_SESSION['_blog_visibility_toast'] = [
                'type' => 'success',
                'message' => 'Password accepted.',
            ];
            header('Location: ' . $returnTo, true, 303);
            return;
        }

        $_SESSION['_blog_visibility_toast'] = [
            'type' => 'error',
            'message' => 'That password is incorrect. Please try again.',
        ];
        header('Location: ' . $returnTo, true, 303);
    }

    private function requireBlogAccess(array $blog, string $returnTo): bool {
        if (BlogVisibility::canView($blog)) {
            return true;
        }
        if (BlogVisibility::mode($blog) === 'password') {
            $this->renderPasswordPrompt($blog, $returnTo);
            return false;
        }

        ErrorPages::render('blog-not-found');
        return false;
    }

    private function renderPasswordPrompt(array $blog, string $returnTo): void {
        header('Cache-Control: no-store');
        header('X-Robots-Tag: noindex, nofollow');
        View::render('blog_password', [
            'blog' => $blog,
            'images' => [],
            'returnTo' => $this->safeBlogReturnPath((string)$blog['slug'], $returnTo),
        ]);
    }

    private function safeBlogReturnPath(string $slug, mixed $candidate): string {
        $base = '/blog/' . rawurlencode($slug);
        if (!is_string($candidate)) {
            return $base;
        }
        if ($candidate === $base
            || (preg_match('~^' . preg_quote($base, '~') . '/[a-z0-9-]+$~', $candidate) === 1
                && !str_ends_with($candidate, '/unlock'))) {
            return $candidate;
        }
        return $base;
    }

    private function setVisibilityHeaders(array $blog): void {
        if (BlogVisibility::mode($blog) !== 'public') {
            header('Cache-Control: private, no-store, max-age=0');
            header('X-Robots-Tag: noindex, nofollow');
        }
    }

    public function search(): void {
        $term = $_GET['q'] ?? '';
        $term = is_string($term) ? mb_substr(trim($term), 0, 100) : '';
        $blogScopeProvided = array_key_exists('blog', $_GET);
        $rawBlogSlug = $_GET['blog'] ?? null;
        $validBlogScope = !$blogScopeProvided
            || (is_string($rawBlogSlug) && preg_match('/^[a-z0-9-]+$/', $rawBlogSlug) === 1);
        if (!$validBlogScope) {
            ErrorPages::render('blog-not-found');
            return;
        }
        $blogSlug = $validBlogScope && is_string($rawBlogSlug) ? $rawBlogSlug : null;
        $viewData = ['posts' => [], 'term' => $term, 'blogSlug' => $blogSlug];
        if ($blogSlug !== null) {
            $query = Database::connection()->prepare('SELECT * FROM blogs WHERE slug=?');
            $query->execute([$blogSlug]);
            $blog = $query->fetch();
            if (!$blog) {
                ErrorPages::render('blog-not-found');
                return;
            }
            if (BlogReach::isBlogRestricted(Database::connection(), (int)$blog['id'])) {
                $canView = BlogVisibility::canView($blog);
                ErrorPages::render($canView ? 'blog-restricted' : 'blog-not-found', $canView ? $blog : null);
                return;
            }
            if (!$this->requireBlogAccess($blog, '/blog/' . rawurlencode($blogSlug))) {
                return;
            }
            $this->setVisibilityHeaders($blog);
            $viewData['posts'] = $term === '' ? [] : $this->posts($term, $blogSlug);
            $imageQuery = Database::connection()->prepare(
                'SELECT kind,filename,width,height FROM upload_metadata WHERE blog_id=?'
            );
            $imageQuery->execute([(int)$blog['id']]);
            $images = [];
            foreach ($imageQuery->fetchAll() as $image) {
                $images[$image['kind']] = $image;
            }
            $viewData['blog'] = $blog;
            $viewData['images'] = $images;
            $viewData['blogDescriptionHtml'] = $this->blogDescription($blog);
            $viewData['title'] = ($term === '' ? 'Search' : 'Search: ' . $term)
                . ' · ' . (string)$blog['title'];
        } else {
            $viewData['posts'] = $term === '' ? [] : $this->posts($term);
        }
        View::render('search', $viewData);
    }

    public function tag(string $slug): void {
        $tagName = $_GET['name'] ?? null;
        if (!is_string($tagName)
            || strlen($tagName) > 100
            || preg_match('/^[\p{L}\p{N}][\p{L}\p{M}\p{N}_]{0,63}$/u', $tagName) !== 1) {
            $tagName = null;
        } else {
            $tagName = mb_strtolower($tagName, 'UTF-8');
            if (\slugify($tagName) !== $slug) {
                $tagName = null;
            }
        }
        View::render('tag', [
            'posts' => $this->posts(null, null, $tagName === null ? $slug : null, 100, 0, $tagName),
            'tag' => $tagName ?? $slug,
            'tagSlug' => $slug,
            'tagName' => $tagName,
        ]);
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
        $privateFeed = false;
        if ($blogSlug !== null) {
            $blogQuery = Database::connection()->prepare('SELECT * FROM blogs WHERE slug=?');
            $blogQuery->execute([$blogSlug]);
            $blog = $blogQuery->fetch(PDO::FETCH_ASSOC);
            if (!is_array($blog)) {
                ErrorPages::render('blog-not-found');
                return;
            }
            if (BlogReach::isBlogRestricted(Database::connection(), (int)$blog['id'])) {
                $canView = BlogVisibility::canView($blog);
                ErrorPages::render($canView ? 'blog-restricted' : 'blog-not-found', $canView ? $blog : null);
                return;
            }
            if (!$this->requireBlogAccess($blog, '/blog/' . rawurlencode($blogSlug))) {
                return;
            }
            $this->setVisibilityHeaders($blog);
            $privateFeed = BlogVisibility::mode($blog) !== 'public';
            $serviceName = (string)$blog['title'];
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
        header('Cache-Control: ' . ($privateFeed ? 'private, no-store, max-age=0' : 'public, max-age=300'));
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
