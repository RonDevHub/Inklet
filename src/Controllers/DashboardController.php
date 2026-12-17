<?php
declare(strict_types=1);
namespace Inklet\Controllers;
use Inklet\Core\Database;
use Inklet\Core\Markdown;
use Inklet\Core\PostSearch;
use Inklet\Core\Security;
use Inklet\Core\View;
use Inklet\Services\DraftSharing;
use Inklet\Services\BlogContext;
use Inklet\Services\ErrorPages;
use Inklet\Services\MastodonOutbox;
use Inklet\Services\BlueskyOutbox;
use Inklet\Services\Mastodon;
use Inklet\Services\Bluesky;
use Inklet\Services\Klipy;
use Inklet\Services\MediaUploadException;
use Inklet\Services\MediaUploads;
use Inklet\Services\WritingActivity;
use Inklet\Services\Community;
use PDO;
final class DashboardController {
    private function user(): array {
        if (empty($_SESSION['user_id'])) { header('Location: /login'); exit; }
        $q=Database::connection()->prepare('SELECT * FROM users WHERE id=?'); $q->execute([$_SESSION['user_id']]); $u=$q->fetch();
        if(!$u || $u['status']!=='active'){session_destroy();header('Location: /login');exit;} return $u;
    }

    public function index(): void {
        $u=$this->user();
        $pdo = Database::connection();
        $blogs = BlogContext::all($pdo, (int)$u['id']);
        $blog = BlogContext::current($pdo, (int)$u['id']) ?? false;
        $blogId = $blog === false ? 0 : (int)$blog['id'];
        $filter = $_GET['filter'] ?? 'all';
        if (!is_string($filter) || !in_array($filter, ['all', 'draft', 'views', 'published'], true)) {
            $filter = 'all';
        }
        $searchTerm = $_GET['q'] ?? '';
        $searchTerm = is_string($searchTerm) ? mb_substr(trim($searchTerm), 0, 100) : '';
        $countSql = 'SELECT COUNT(*) FROM posts p JOIN blogs b ON b.id=p.blog_id WHERE b.user_id=? AND b.id=?';
        $countParams = [(int)$u['id'], $blogId];
        if ($searchTerm !== '') {
            [$searchCondition, $searchParams] = PostSearch::condition($pdo, $searchTerm);
            $countSql .= $searchCondition;
            array_push($countParams, ...$searchParams);
        }
        if ($filter === 'draft' || $filter === 'published') {
            $countSql .= ' AND p.status=?';
            $countParams[] = $filter;
        }
        $count = $pdo->prepare($countSql);
        $count->execute($countParams);
        $pages = max(1, (int)ceil((int)$count->fetchColumn() / 10));
        $requestedPage = filter_var($_GET['page'] ?? 1, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
        $page = min($pages, $requestedPage === false ? 1 : $requestedPage);
        $offset = ($page - 1) * 10;
        $postSql = 'SELECT p.*,ps.scheduled_at,COALESCE(pvc.view_count,0) AS view_count FROM posts p
                    LEFT JOIN post_schedules ps ON ps.post_id=p.id
                    LEFT JOIN post_view_counts pvc ON pvc.post_id=p.id
                    JOIN blogs b ON b.id=p.blog_id WHERE b.user_id=? AND b.id=?';
        $postParams = [(int)$u['id'], $blogId];
        if ($searchTerm !== '') {
            $postSql .= $searchCondition;
            array_push($postParams, ...$searchParams);
        }
        if ($filter === 'draft' || $filter === 'published') {
            $postSql .= ' AND p.status=?';
            $postParams[] = $filter;
        }
        $postSql .= $filter === 'views'
            ? ' ORDER BY COALESCE(pvc.view_count,0) DESC,p.updated_at DESC,p.id DESC'
            : ' ORDER BY p.updated_at DESC,p.id DESC';
        $q=$pdo->prepare(
            $postSql . ' LIMIT 10 OFFSET ' . $offset
        );
        $q->execute($postParams);
        $posts = $q->fetchAll();
        $accountsQuery = Database::connection()->prepare(
            'SELECT id,blog_id,account_handle,instance_url,profile_url,avatar_url FROM mastodon_accounts
             WHERE user_id=? AND blog_id=? ORDER BY id'
        );
        $accountsQuery->execute([(int)$u['id'], $blogId]);
        $accounts = $accountsQuery->fetchAll();
        foreach ($accounts as &$account) {
            $account['profile_url'] = Mastodon::safeProfileUrl(
                (string)$account['instance_url'],
                (string)$account['account_handle'],
                $account['profile_url'] ?? null
            );
            $account['avatar_url'] = Mastodon::safeHttpsUrl($account['avatar_url'] ?? null);
        }
        unset($account);
        $blueskyAccountsQuery = Database::connection()->prepare(
            'SELECT id,blog_id,account_handle,service_url,profile_url,avatar_url FROM bluesky_accounts
             WHERE user_id=? AND blog_id=? ORDER BY id'
        );
        $blueskyAccountsQuery->execute([(int)$u['id'], $blogId]);
        $blueskyAccounts = $blueskyAccountsQuery->fetchAll();
        foreach ($blueskyAccounts as &$account) {
            $account['profile_url'] = Bluesky::safeHttpsUrl($account['profile_url'] ?? null)
                ?? Bluesky::profileUrl((string)$account['account_handle']);
            $account['avatar_url'] = Bluesky::safeHttpsUrl($account['avatar_url'] ?? null);
        }
        unset($account);
        $outbox = [];
        $blueskyOutbox = [];
        if ($posts !== []) {
            $ids = array_column($posts, 'id');
            $outboxQuery = $pdo->prepare(
                'SELECT o.post_id,o.account_id,o.status,o.last_error,o.remote_status_id,o.remote_status_url,
                        a.instance_url,a.account_handle
                 FROM mastodon_account_outbox o
                 JOIN mastodon_accounts a ON a.id=o.account_id
                 JOIN posts p ON p.id=o.post_id JOIN blogs b ON b.id=p.blog_id
                 WHERE b.user_id=? AND b.id=? AND o.event_key=? AND p.id IN (' . implode(',', array_fill(0, count($ids), '?')) . ')'
            );
            $outboxQuery->execute(array_merge([(int)$u['id'], $blogId, 'published-v1'], $ids));
            foreach ($outboxQuery->fetchAll() as $item) {
                $storedUrl = Mastodon::safeHttpsUrl($item['remote_status_url'] ?? null);
                $instanceHost = strtolower((string)parse_url((string)$item['instance_url'], PHP_URL_HOST));
                if ($storedUrl !== null
                    && strtolower((string)parse_url($storedUrl, PHP_URL_HOST)) !== $instanceHost) {
                    $storedUrl = null;
                }
                $item['post_url'] = $storedUrl ?? Mastodon::safeStatusUrl(
                    (string)$item['instance_url'],
                    (string)$item['account_handle'],
                    (string)($item['remote_status_id'] ?? '')
                );
                $outbox[(int)$item['post_id']][(int)$item['account_id']] = $item;
            }
            $blueskyOutboxQuery = $pdo->prepare(
                'SELECT o.post_id,o.account_id,o.status,o.last_error,o.remote_status_id,o.remote_status_url
                 FROM bluesky_account_outbox o
                 JOIN posts p ON p.id=o.post_id JOIN blogs b ON b.id=p.blog_id
                 WHERE b.user_id=? AND b.id=? AND o.event_key=? AND p.id IN (' . implode(',', array_fill(0, count($ids), '?')) . ')'
            );
            $blueskyOutboxQuery->execute(array_merge([(int)$u['id'], $blogId, 'published-v1'], $ids));
            foreach ($blueskyOutboxQuery->fetchAll() as $item) {
                $storedUrl = Bluesky::safeHttpsUrl($item['remote_status_url'] ?? null);
                if ($storedUrl !== null && strtolower((string)parse_url($storedUrl, PHP_URL_HOST)) !== 'bsky.app') {
                    $storedUrl = null;
                }
                $item['post_url'] = $storedUrl ?? Bluesky::postUrl((string)($item['remote_status_id'] ?? ''));
                $blueskyOutbox[(int)$item['post_id']][(int)$item['account_id']] = $item;
            }
        }
        $blogSlug = $blog === false ? null : $blog['slug'];
        if (strtolower((string)($_SERVER['HTTP_X_REQUESTED_WITH'] ?? '')) === 'xmlhttprequest') {
            header('Cache-Control: no-store');
            View::render('dashboard', [
                'user' => $u,
                'blogs' => $blogs,
                'activeBlog' => $blog,
                'blogLimit' => BlogContext::limit(),
                'posts' => $posts,
                'page' => $page,
                'pages' => $pages,
                'filter' => $filter,
                'searchTerm' => $searchTerm,
                'mastodonAccounts' => $accounts,
                'mastodonOutbox' => $outbox,
                'blueskyAccounts' => $blueskyAccounts,
                'blueskyOutbox' => $blueskyOutbox,
                'writingStats' => [
                    'words_today' => 0,
                    'words_total' => 0,
                    'published_articles' => 0,
                    'reading_minutes' => 0,
                ],
                'heatmapWeeks' => [],
                'heatmapMonths' => [],
                'announcements' => [],
                'unreadCommunityMessages' => Community::unreadCount($pdo, (int)$u['id']),
                'blogUrl' => $blogSlug === null ? null : rtrim((string)\Inklet\Core\App::config('url'), '/')
                    . '/blog/' . rawurlencode((string)$blogSlug),
            ]);
            return;
        }
        $blogTimezone = new \DateTimeZone($blog === false ? 'UTC' : (string)$blog['timezone']);
        $today = new \DateTimeImmutable('today', $blogTimezone);
        $writingActivityStartDate = $blog === false
            ? null
            : WritingActivity::trackingStartDate($pdo, $blogTimezone);
        $rangeStart = $today->modify('-12 months');
        $calendarStart = $rangeStart->modify('-' . (int)$rangeStart->format('w') . ' days');
        $writingStats = [
            'words_today' => 0,
            'words_total' => 0,
            'published_articles' => 0,
            'reading_minutes' => 0,
        ];
        $dailyWordCounts = [];
        if ($blog !== false) {
            $publishedPostsQuery = $pdo->prepare(
                'SELECT title,body_markdown,updated_at,published_at FROM posts WHERE blog_id=? AND status=\'published\''
            );
            $publishedPostsQuery->execute([(int)$blog['id']]);
            foreach ($publishedPostsQuery->fetchAll() as $publishedPost) {
                $body = Markdown::postBody($publishedPost);
                $words = Markdown::wordCount($body);
                $writingStats['words_total'] += $words;
                $writingStats['published_articles']++;
                $writingStats['reading_minutes'] += Markdown::readingTimeMinutes($body);

                $publicationTimestamp = (int)($publishedPost['published_at'] ?? 0);
                if ($publicationTimestamp <= 0) {
                    $publicationTimestamp = (int)$publishedPost['updated_at'];
                }
                $publicationDate = (new \DateTimeImmutable('@' . $publicationTimestamp))
                    ->setTimezone($blogTimezone);
                $dateKey = $publicationDate->format('Y-m-d');
                $lastUpdatedDate = (new \DateTimeImmutable('@' . (int)$publishedPost['updated_at']))
                    ->setTimezone($blogTimezone)
                    ->format('Y-m-d');
                if ($dateKey >= $rangeStart->format('Y-m-d') && $dateKey <= $today->format('Y-m-d')
                    && $dateKey < $writingActivityStartDate && $lastUpdatedDate < $writingActivityStartDate) {
                    $dailyWordCounts[$dateKey] = ($dailyWordCounts[$dateKey] ?? 0) + $words;
                }
            }
            $activityQuery = $pdo->prepare(
                'SELECT activity_date,words_written FROM writing_daily_totals
                 WHERE blog_id=? AND activity_date>=? AND activity_date<=?'
            );
            $activityQuery->execute([
                (int)$blog['id'],
                $rangeStart->format('Y-m-d'),
                $today->format('Y-m-d'),
            ]);
            foreach ($activityQuery->fetchAll() as $activity) {
                $dateKey = (string)$activity['activity_date'];
                $dailyWordCounts[$dateKey] = ($dailyWordCounts[$dateKey] ?? 0) + (int)$activity['words_written'];
            }
            $todayKey = $today->format('Y-m-d');
            $todayWords = WritingActivity::recordPublishedWords(
                $pdo,
                (int)$blog['id'],
                $todayKey,
                $writingStats['words_total']
            );
            $dailyWordCounts[$todayKey] = $todayWords;
        }
        $writingStats['words_today'] = $dailyWordCounts[$today->format('Y-m-d')] ?? 0;
        $heatmapWeeks = [];
        $heatmapMonths = [];
        $previousMonth = null;
        $lastCalendarDay = $today->modify('+' . (6 - (int)$today->format('w')) . ' days');
        for ($weekStart = $calendarStart; $weekStart <= $lastCalendarDay; $weekStart = $weekStart->modify('+7 days')) {
            $week = [];
            $weekColumn = count($heatmapWeeks) + 1;
            for ($weekday = 0; $weekday < 7; $weekday++) {
                $date = $weekStart->modify('+' . $weekday . ' days');
                if ($date > $today) {
                    $week[] = null;
                    continue;
                }
                $dateKey = $date->format('Y-m-d');
                $monthKey = $date->format('Y-m');
                if ($monthKey !== $previousMonth) {
                    $heatmapMonths[] = ['label' => $date->format('M'), 'column' => $weekColumn];
                    $previousMonth = $monthKey;
                }
                $words = $dailyWordCounts[$dateKey] ?? 0;
                $level = $words === 0 ? 0 : ($words < 50 ? 1 : ($words < 200 ? 2 : ($words < 500 ? 3 : 4)));
                $week[] = [
                    'date' => $dateKey,
                    'label' => $date->format('D, M j, Y'),
                    'words' => $words,
                    'level' => $level,
                ];
            }
            $heatmapWeeks[] = $week;
        }
        $announcements = Community::activeAnnouncements($pdo);
        View::render('dashboard', [
            'user' => $u,
            'blogs' => $blogs,
            'activeBlog' => $blog,
            'blogLimit' => BlogContext::limit(),
            'posts' => $posts,
            'page' => $page,
            'pages' => $pages,
            'filter' => $filter,
            'searchTerm' => $searchTerm,
            'mastodonAccounts' => $accounts,
            'mastodonOutbox' => $outbox,
            'blueskyAccounts' => $blueskyAccounts,
            'blueskyOutbox' => $blueskyOutbox,
            'writingStats' => $writingStats,
            'heatmapWeeks' => $heatmapWeeks,
            'heatmapMonths' => $heatmapMonths,
            'announcements' => $announcements,
            'unreadCommunityMessages' => Community::unreadCount($pdo, (int)$u['id']),
            'blogUrl' => $blogSlug === null ? null : rtrim((string)\Inklet\Core\App::config('url'), '/')
                . '/blog/' . rawurlencode((string)$blogSlug),
        ]);
    }

    public function checkSocialPosts(): void {
        $user = $this->user();
        if (($_SERVER['REQUEST_METHOD'] ?? 'GET') !== 'POST') {
            header('Allow: POST');
            ErrorPages::render('method-not-allowed');
            return;
        }
        Security::verifyCsrf();
        $pdo = Database::connection();
        $blog = BlogContext::current($pdo, (int)$user['id']);
        if ($blog === null) {
            ErrorPages::render('no-blog');
            return;
        }
        $blogId = (int)$blog['id'];
        $userId = (int)$user['id'];
        $pdo->beginTransaction();
        try {
            foreach (['mastodon', 'bluesky'] as $network) {
                $pdo->prepare(
                    "UPDATE {$network}_account_outbox
                     SET remote_check_requested=1
                     WHERE status='sent' AND remote_status_id IS NOT NULL
                       AND account_id IN (
                           SELECT id FROM {$network}_accounts WHERE user_id=? AND blog_id=?
                       )
                       AND post_id IN (SELECT id FROM posts WHERE blog_id=?)"
                )->execute([$userId, $blogId, $blogId]);
            }
            $count = 0;
            foreach (['mastodon', 'bluesky'] as $network) {
                $query = $pdo->prepare(
                    "SELECT COUNT(*) FROM {$network}_account_outbox o
                     JOIN posts p ON p.id=o.post_id
                     JOIN {$network}_accounts a ON a.id=o.account_id
                     WHERE o.status='sent' AND o.remote_status_id IS NOT NULL
                       AND p.blog_id=? AND a.user_id=? AND a.blog_id=?"
                );
                $query->execute([$blogId, $userId, $blogId]);
                $count += (int)$query->fetchColumn();
            }
            $pdo->commit();
        } catch (\Throwable $error) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            throw $error;
        }
        header('Location: /dashboard?social_check=queued&count=' . $count);
    }

    public function edit(string $id='0'): void {
        $u=$this->user(); $pdo=Database::connection();
        $tokenInput = $_POST['editor_token'] ?? null;
        $editorToken = is_string($tokenInput) && preg_match('/^[a-f0-9]{64}$/', $tokenInput) === 1
            ? $tokenInput
            : bin2hex(random_bytes(32));
        $mediaIdsInput = $_POST['editor_media_ids'] ?? '';
        $editorMediaIds = is_string($mediaIdsInput) ? $mediaIdsInput : '';
        $mediaDataInput = $_POST['editor_media_data'] ?? '';
        $editorMediaData = is_string($mediaDataInput) ? $mediaDataInput : '';
        if ((int)$id > 0) {
            $b = $pdo->prepare(
                'SELECT b.* FROM posts p JOIN blogs b ON b.id=p.blog_id
                 WHERE p.id=? AND b.user_id=?'
            );
            $b->execute([(int)$id, (int)$u['id']]);
            $blog = $b->fetch(PDO::FETCH_ASSOC);
            if (!is_array($blog)) {
                ErrorPages::render('page-not-found');
                return;
            }
            BlogContext::remember((int)$u['id'], (int)$blog['id']);
        } else {
            $blog = BlogContext::current($pdo, (int)$u['id']);
        }
        if (!is_array($blog)) {
            ErrorPages::render('no-blog');
            return;
        }
        $post=null;
        $postTags = [];
        $attachments = [];
        $draftShareActive = false;
        $draftShareToken = null;
        $draftShareMessage = null;
        $klipyAppKey = Klipy::clientKey();
        $klipyEnabled = $klipyAppKey !== null;
        $automaticTitle = true;
        $availableTagsQuery = $pdo->prepare('SELECT name FROM tags WHERE blog_id=? ORDER BY name');
        $availableTagsQuery->execute([(int)$blog['id']]);
        $availableTags = $availableTagsQuery->fetchAll(\PDO::FETCH_COLUMN);
        $blogMetadata = $pdo->prepare('SELECT signature,post_word_goal FROM blog_metadata WHERE blog_id=?');
        $blogMetadata->execute([(int)$blog['id']]);
        $blogMetadataRow = $blogMetadata->fetch(PDO::FETCH_ASSOC) ?: [];
        $blogSignature = $blogMetadataRow['signature'] ?? false;
        $postWordGoal = max(0, min(100000, (int)($blogMetadataRow['post_word_goal'] ?? 0)));
        $reactionSetting = $pdo->prepare('SELECT enabled FROM blog_reaction_settings WHERE blog_id=?');
        $reactionSetting->execute([(int)$blog['id']]);
        $allowReactions = (bool)$reactionSetting->fetchColumn();
        if((int)$id>0){
            $q=$pdo->prepare('SELECT p.*,ps.scheduled_at FROM posts p LEFT JOIN post_schedules ps ON ps.post_id=p.id WHERE p.id=? AND p.blog_id=?');$q->execute([(int)$id,$blog['id']]);$post=$q->fetch();if(!$post){ErrorPages::render('post-not-found',$blog);return;}
            $draftShareActive = $post['status'] === 'draft' && DraftSharing::hasActiveLink((int)$post['id']);
            $draftShareFlash = $_SESSION['_draft_share_flash'] ?? null;
            if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'GET'
                && is_array($draftShareFlash)
                && (int)($draftShareFlash['post_id'] ?? 0) === (int)$post['id']) {
                unset($_SESSION['_draft_share_flash']);
                $draftShareMessage = is_string($draftShareFlash['message'] ?? null)
                    ? $draftShareFlash['message']
                    : null;
                if ($draftShareActive && is_string($draftShareFlash['token'] ?? null)
                    && preg_match('/^[a-f0-9]{64}$/D', $draftShareFlash['token']) === 1) {
                    $draftShareToken = $draftShareFlash['token'];
                }
            }
            $titleModeQuery = $pdo->prepare('SELECT 1 FROM post_automatic_titles WHERE post_id=?');
            $titleModeQuery->execute([(int)$post['id']]);
            $automaticTitle = $titleModeQuery->fetchColumn() !== false;
            $tagQuery=$pdo->prepare('SELECT t.name FROM tags t JOIN post_tags pt ON pt.tag_id=t.id WHERE pt.post_id=? ORDER BY t.name');
            $tagQuery->execute([$post['id']]);$postTags=array_column($tagQuery->fetchAll(),'name');
            $mediaQuery = $pdo->prepare(
                'SELECT m.id,m.filename,m.mime_type,m.size_bytes,m.width,m.height FROM media_assets m
                 JOIN post_media pm ON pm.media_id=m.id WHERE pm.post_id=? AND m.blog_id=? ORDER BY pm.position'
            );
            $mediaQuery->execute([(int)$post['id'], (int)$blog['id']]);
            $attachments = $mediaQuery->fetchAll();
        }
        if($_SERVER['REQUEST_METHOD']==='POST'){
            Security::verifyCsrf();
            $titleInput=$_POST['title']??'';$bodyInput=$_POST['body_markdown']??'';$excerptInput=$_POST['excerpt']??'';$tagInput=$_POST['tags']??'';
            $title=is_string($titleInput)?str_replace("\u{2013}", '-', trim($titleInput)):'';
            $body=str_replace(
                "\u{2013}",
                '-',
                MediaUploads::removePendingMarkers(is_string($bodyInput)?$bodyInput:'')
            );
            $automaticTitle = $title === '';
            if ($automaticTitle) {
                $title = Markdown::title($body) ?: 'Untitled';
            }
            $excerpt=is_string($excerptInput)?str_replace("\u{2013}", '-', trim($excerptInput)):'';
            $manualTags=is_string($tagInput)?array_values(array_unique(array_filter(array_map('trim',explode(',',$tagInput))))):[];
            $tags=array_values(array_unique(array_merge($manualTags, Markdown::hashtags($body))));
            $action = $_POST['action'] ?? $_POST['status'] ?? 'draft';
            $isAutosave = $action === 'autosave';
            $respondAutosaveError = static function (string $message, int $statusCode = 422): void {
                http_response_code($statusCode);
                header('Content-Type: application/json; charset=utf-8');
                echo json_encode(['error' => $message], JSON_THROW_ON_ERROR);
            };
            if ($isAutosave && $post !== null
                && ($post['status'] !== 'draft' || !empty($post['scheduled_at']))) {
                $respondAutosaveError('Automatic saving is only available for unscheduled drafts.', 409);
                return;
            }
            $status = $action === 'published' ? 'published' : 'draft';
            $scheduledAt = null;
            $now = time();
            if ($action === 'schedule') {
                try {
                    $scheduledAt = self::parseScheduledAt(
                        $_POST['publish_at'] ?? null,
                        $_POST['publish_timezone'] ?? null,
                        $now
                    );
                } catch (\InvalidArgumentException $error) {
                    $error = $error->getMessage();
                    $post = array_merge($post ?? [], [
                        'title' => $title,
                        'excerpt' => $excerpt,
                        'body_markdown' => $body,
                        'status' => 'draft',
                    ]);
                    $postTags = $tags;
                    View::render('editor', compact('post','blog','allowReactions','error','postTags','attachments','blogSignature','postWordGoal','automaticTitle','availableTags','editorToken','editorMediaIds','editorMediaData','klipyEnabled','klipyAppKey','draftShareActive','draftShareToken','draftShareMessage'));
                    return;
                }
            }
            $firstPublication = $post === null || $post['published_at'] === null;
            try {
                $mediaIds = self::parseEditorMediaIds($editorMediaIds);
            } catch (MediaUploadException $e) {
                if ($isAutosave) {
                    $respondAutosaveError($e->getMessage());
                    return;
                }
                $error=$e->getMessage();
                $post = array_merge($post ?? [], ['title' => $title, 'body_markdown' => $body, 'excerpt' => $excerpt, 'status' => $status]);
                $postTags = $tags;
                View::render('editor',compact('post','blog','allowReactions','error','postTags','attachments','blogSignature','postWordGoal','automaticTitle','availableTags','editorToken','editorMediaIds','editorMediaData','klipyEnabled','klipyAppKey','draftShareActive','draftShareToken','draftShareMessage'));return;
            }
            if (count($attachments) + count($mediaIds) > 4) {
                if ($isAutosave) {
                    $respondAutosaveError('Invalid media selection.');
                    return;
                }
                $error='Invalid media selection.';
                $post = array_merge($post ?? [], ['title' => $title, 'body_markdown' => $body, 'excerpt' => $excerpt, 'status' => $status]);
                $postTags = $tags;
                View::render('editor',compact('post','blog','allowReactions','error','postTags','attachments','blogSignature','postWordGoal','automaticTitle','availableTags','editorToken','editorMediaIds','editorMediaData','klipyEnabled','klipyAppKey','draftShareActive','draftShareToken','draftShareMessage'));return;
            }
            if(strlen($excerpt)>1000 || count($manualTags)>10 || count(array_filter($tags,static fn(string $tag):bool=>strlen($tag)>100))>0){
                if ($isAutosave) {
                    $respondAutosaveError('The excerpt, tags, or tag count exceeds the allowed limits.');
                    return;
                }
                $error='The excerpt must be no longer than 1,000 characters, each tag may contain up to 100 characters, and you may use no more than 10 tags.';
                $post = array_merge($post ?? [], ['title' => $title, 'body_markdown' => $body, 'excerpt' => $excerpt, 'status' => $status]);
                $postTags = $tags;
                View::render('editor',compact('post','blog','allowReactions','error','postTags','attachments','blogSignature','postWordGoal','automaticTitle','availableTags','editorToken','editorMediaIds','editorMediaData','klipyEnabled','klipyAppKey','draftShareActive','draftShareToken','draftShareMessage'));return;
            }
            if(trim($body)===''){
                if ($isAutosave) {
                    $respondAutosaveError('Please write a post first.');
                    return;
                }
                $error='Please write a post first.';$post = array_merge($post ?? [], ['title' => $title, 'body_markdown' => $body, 'excerpt' => $excerpt, 'status' => $status]);$postTags = $tags;View::render('editor',compact('post','blog','allowReactions','error','postTags','attachments','blogSignature','postWordGoal','automaticTitle','availableTags','editorToken','editorMediaIds','editorMediaData','klipyEnabled','klipyAppKey','draftShareActive','draftShareToken','draftShareMessage'));return;
            }
            $blogTimezone = new \DateTimeZone((string)$blog['timezone']);
            $activityStartDate = WritingActivity::trackingStartDate($pdo, $blogTimezone);
            $oldPublishedWords = $post !== null && $post['status'] === 'published'
                ? Markdown::wordCount(Markdown::postBody($post))
                : 0;
            $newPublishedWords = $status === 'published'
                ? Markdown::wordCount(Markdown::postBody(['title' => $title, 'body_markdown' => $body]))
                : 0;
            $legacyActivityDate = null;
            if ($post !== null && $post['status'] === 'published') {
                $lastUpdatedDate = (new \DateTimeImmutable('@' . (int)$post['updated_at']))
                    ->setTimezone($blogTimezone)
                    ->format('Y-m-d');
                if ($lastUpdatedDate < $activityStartDate && $oldPublishedWords > 0) {
                    $publicationTimestamp = (int)($post['published_at'] ?? 0);
                    if ($publicationTimestamp <= 0) {
                        $publicationTimestamp = (int)$post['updated_at'];
                    }
                    $publicationDate = (new \DateTimeImmutable('@' . $publicationTimestamp))
                        ->setTimezone($blogTimezone)
                        ->format('Y-m-d');
                    if ($publicationDate < $activityStartDate) {
                        $legacyActivityDate = $publicationDate;
                    }
                }
            }
            $slug=$post
                ? (string)$post['slug']
                : unique_post_slug($title,$pdo,(int)$blog['id'],$post?(int)$post['id']:null);
            try{
                $pdo->beginTransaction();
                $publishedWordsBefore = WritingActivity::publishedWordCount($pdo, (int)$blog['id']);
                $activityDate = (new \DateTimeImmutable('@' . $now))
                    ->setTimezone($blogTimezone)
                    ->format('Y-m-d');
                WritingActivity::ensureDailyBaseline($pdo, (int)$blog['id'], $activityDate, $publishedWordsBefore);
                if($post){
                    $s=$pdo->prepare('UPDATE posts SET title=?,slug=?,excerpt=?,body_markdown=?,status=?,updated_at=?,published_at=CASE WHEN ? = \'published\' AND published_at IS NULL THEN ? ELSE published_at END WHERE id=? AND blog_id=?');
                    $s->execute([$title,$slug,$excerpt,$body,$status,$now,$status,$now,$post['id'],$blog['id']]);
                    $postId=(int)$post['id'];
                }else{
                    $s=$pdo->prepare('INSERT INTO posts(blog_id,title,slug,excerpt,body_markdown,status,created_at,updated_at,published_at) VALUES(?,?,?,?,?,?,?,?,?)');
                    $s->execute([$blog['id'],$title,$slug,$excerpt,$body,$status,$now,$now,$status==='published'?$now:null]);
                    $postId=(int)$pdo->lastInsertId();
                }
                $pdo->prepare('DELETE FROM post_schedules WHERE post_id=?')->execute([$postId]);
                if ($scheduledAt !== null) {
                    $pdo->prepare('INSERT INTO post_schedules(post_id,scheduled_at,created_at) VALUES(?,?,?)')
                        ->execute([$postId, $scheduledAt, $now]);
                }
                $pdo->prepare('DELETE FROM post_automatic_titles WHERE post_id=?')->execute([$postId]);
                if ($automaticTitle) {
                    $pdo->prepare('INSERT INTO post_automatic_titles(post_id) VALUES(?)')->execute([$postId]);
                }
                MediaUploads::attachPendingToPost((int)$blog['id'], $postId, $editorToken, $mediaIds, $pdo);
                $removeTags=$pdo->prepare('DELETE FROM post_tags WHERE post_id=?');
                $removeTags->execute([$postId]);
                foreach($tags as $tagName){
                    $baseTagSlug=slugify($tagName);$tagSlug=$baseTagSlug;$suffix=2;$tagId=false;
                    do{
                        $findTag=$pdo->prepare('SELECT id,name FROM tags WHERE blog_id=? AND slug=?');
                        $findTag->execute([$blog['id'],$tagSlug]);$existingTag=$findTag->fetch();
                        if(!$existingTag)break;
                        if($existingTag['name']===$tagName){$tagId=$existingTag['id'];break;}
                        $tagSlug=$baseTagSlug.'-'.$suffix++;
                    }while(true);
                    if($tagId===false){
                        $createTag=$pdo->prepare('INSERT INTO tags(blog_id,name,slug) VALUES(?,?,?)');
                        $createTag->execute([$blog['id'],$tagName,$tagSlug]);$tagId=$pdo->lastInsertId();
                    }
                    $link=$pdo->prepare('INSERT INTO post_tags(post_id,tag_id) VALUES(?,?)');
                    $link->execute([$postId,(int)$tagId]);
                }
                if ($status === 'published' && $firstPublication) {
                    MastodonOutbox::queuePublishedPost($postId);
                    BlueskyOutbox::queuePublishedPost($postId);
                }
                if ($status === 'published') {
                    DraftSharing::revoke($postId);
                }
                if ($legacyActivityDate !== null) {
                    WritingActivity::addHistoricalWords(
                        $pdo,
                        (int)$blog['id'],
                        $legacyActivityDate,
                        $oldPublishedWords
                    );
                }
                $publishedWordsAfter = max(
                    0,
                    $publishedWordsBefore - $oldPublishedWords + $newPublishedWords
                );
                WritingActivity::recordPublishedWords($pdo, (int)$blog['id'], $activityDate, $publishedWordsAfter);
                $pdo->commit();
            }catch(MediaUploadException $e){
                if($pdo->inTransaction())$pdo->rollBack();
                if ($isAutosave) {
                    $respondAutosaveError($e->getMessage());
                    return;
                }
                $post = array_merge($post ?? [], [
                    'title' => $title,
                    'excerpt' => $excerpt,
                    'body_markdown' => $body,
                    'status' => $status,
                ]);
                $postTags = $tags;
                $error = $e->getMessage();
                View::render('editor',compact('post','blog','allowReactions','error','postTags','attachments','blogSignature','postWordGoal','automaticTitle','availableTags','editorToken','editorMediaIds','editorMediaData','klipyEnabled','klipyAppKey','draftShareActive','draftShareToken','draftShareMessage'));
                return;
            }catch(\Throwable $e){
                if($pdo->inTransaction())$pdo->rollBack();
                if ($isAutosave) {
                    error_log('Editor autosave failed (' . get_class($e) . '): ' . $e->getMessage());
                    $respondAutosaveError('The draft could not be saved because of a server error.', 500);
                    return;
                }
                throw $e;
            }
            if ($isAutosave) {
                header('Content-Type: application/json; charset=utf-8');
                echo json_encode(['post_id' => $postId, 'updated_at' => $now], JSON_THROW_ON_ERROR);
                return;
            }
            header('Location: /editor/'.$postId.'?saved=1' . ($scheduledAt === null ? '' : '&scheduled=1'));return;
        }
        View::render('editor',compact('post','blog','allowReactions','postTags','attachments','blogSignature','postWordGoal','automaticTitle','availableTags','editorToken','editorMediaIds','editorMediaData','klipyEnabled','klipyAppKey','draftShareActive','draftShareToken','draftShareMessage'));
    }

    public function draftShare(string $id): void {
        $user = $this->user();
        if (($_SERVER['REQUEST_METHOD'] ?? 'GET') !== 'POST') {
            header('Allow: POST');
            ErrorPages::render('method-not-allowed');
            return;
        }
        Security::verifyCsrf();
        $postId = filter_var($id, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
        if ($postId === false) {
            ErrorPages::render('bad-request');
            return;
        }
        $action = $_POST['action'] ?? '';
        if (!is_string($action) || !in_array($action, ['create', 'revoke'], true)) {
            ErrorPages::render('bad-request');
            return;
        }

        $pdo = Database::connection();
        $activeBlog = BlogContext::current($pdo, (int)$user['id']);
        if ($activeBlog === null) {
            ErrorPages::render('no-blog');
            return;
        }
        $ownerQuery = $pdo->prepare(
            'SELECT p.status FROM posts p JOIN blogs b ON b.id=p.blog_id
             WHERE p.id=? AND b.user_id=? AND b.id=?'
        );
        if ($action === 'create') {
            $pdo->beginTransaction();
            try {
                if ($pdo->getAttribute(PDO::ATTR_DRIVER_NAME) === 'mysql') {
                    $ownerQuery = $pdo->prepare(
                        'SELECT p.status FROM posts p JOIN blogs b ON b.id=p.blog_id
                         WHERE p.id=? AND b.user_id=? AND b.id=? FOR UPDATE'
                    );
                }
                $ownerQuery->execute([$postId, (int)$user['id'], (int)$activeBlog['id']]);
                $status = $ownerQuery->fetchColumn();
                if ($status === false) {
                    $pdo->rollBack();
                    ErrorPages::render('post-not-found', $activeBlog);
                    return;
                }
                if ($status !== 'draft') {
                    $pdo->rollBack();
                    ErrorPages::render('conflict');
                    return;
                }
                $token = DraftSharing::createForDraft((int)$postId);
                $pdo->commit();
            } catch (\Throwable $error) {
                if ($pdo->inTransaction()) {
                    $pdo->rollBack();
                }
                throw $error;
            }
            $_SESSION['_draft_share_flash'] = ['post_id' => (int)$postId, 'token' => $token];
        } else {
            $ownerQuery->execute([$postId, (int)$user['id'], (int)$activeBlog['id']]);
            if ($ownerQuery->fetchColumn() === false) {
                ErrorPages::render('post-not-found', $activeBlog);
                return;
            }
            DraftSharing::revoke((int)$postId);
            $_SESSION['_draft_share_flash'] = [
                'post_id' => (int)$postId,
                'message' => 'The draft sharing link has been revoked.',
            ];
        }
        header('Location: /editor/' . (int)$postId, true, 303);
    }

    public function uploadMedia(): void {
        $user = $this->user();
        if (($_SERVER['REQUEST_METHOD'] ?? 'GET') !== 'POST') {
            header('Allow: POST');
            $this->jsonResponse(['error' => 'Method not allowed.'], 405);
            return;
        }
        Security::verifyCsrf();
        $token = $_POST['editor_token'] ?? null;
        if (!is_string($token) || preg_match('/^[a-f0-9]{64}$/', $token) !== 1) {
            $this->jsonResponse(['error' => 'The editor upload session is invalid. Reload the editor and try again.'], 400);
            return;
        }
        $postId = filter_var($_POST['post_id'] ?? '0', FILTER_VALIDATE_INT, ['options' => ['min_range' => 0]]);
        if ($postId === false) {
            $this->jsonResponse(['error' => 'The post selection is invalid.'], 400);
            return;
        }
        $pdo = Database::connection();
        $blog = BlogContext::current($pdo, (int)$user['id']);
        if ($blog === null) {
            $this->jsonResponse(['error' => 'No blog has been set up for this account.'], 409);
            return;
        }
        $blogId = (int)$blog['id'];
        if ((int)$postId > 0) {
            $ownedPost = $pdo->prepare('SELECT 1 FROM posts WHERE id=? AND blog_id=?');
            $ownedPost->execute([(int)$postId, $blogId]);
            if ($ownedPost->fetchColumn() === false) {
                $this->jsonResponse(['error' => 'The post could not be found.'], 404);
                return;
            }
            $current = $pdo->prepare(
                'SELECT COUNT(*) AS media_count,COALESCE(SUM(m.size_bytes),0) AS media_bytes
                 FROM post_media pm JOIN media_assets m ON m.id=pm.media_id WHERE pm.post_id=?'
            );
            $current->execute([(int)$postId]);
            $currentMedia = $current->fetch(PDO::FETCH_ASSOC);
        } else {
            $currentMedia = ['media_count' => 0, 'media_bytes' => 0];
        }
        $pending = $pdo->prepare(
            'SELECT COUNT(*) AS media_count,COALESCE(SUM(m.size_bytes),0) AS media_bytes
             FROM editor_media_uploads e JOIN media_assets m ON m.id=e.media_id
             WHERE e.token=? AND m.blog_id=?'
        );
        $pending->execute([$token, $blogId]);
        $pendingMedia = $pending->fetch(PDO::FETCH_ASSOC);
        if ((int)$currentMedia['media_count'] + (int)$pendingMedia['media_count'] >= 4) {
            $this->jsonResponse(['error' => 'A maximum of four media attachments is permitted per post.'], 422);
            return;
        }
        $file = $_FILES['attachment'] ?? null;
        if (!is_array($file)) {
            $this->jsonResponse(['error' => 'Choose a media file to upload.'], 422);
            return;
        }
        try {
            $media = MediaUploads::storeEditorUpload(
                $blogId,
                $token,
                $file,
                (int)$currentMedia['media_bytes'] + (int)$pendingMedia['media_bytes'],
                $pdo
            );
        } catch (MediaUploadException $error) {
            $this->jsonResponse(['error' => $error->getMessage()], 422);
            return;
        }
        $name = is_string($file['name'] ?? null) ? basename(str_replace('\\', '/', $file['name'])) : $media['filename'];
        $name = preg_replace('/[\x00-\x1f\x7f]/', '', $name);
        $media['name'] = is_string($name) ? mb_substr($name, 0, 255) : $media['filename'];
        $this->jsonResponse(['media' => $media]);
    }

    public function deleteEditorMedia(): void {
        $user = $this->user();
        if (($_SERVER['REQUEST_METHOD'] ?? 'GET') !== 'POST') {
            header('Allow: POST');
            $this->jsonResponse(['error' => 'Method not allowed.'], 405);
            return;
        }
        Security::verifyCsrf();
        $mediaId = filter_var($_POST['media_id'] ?? null, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
        $postId = filter_var($_POST['post_id'] ?? '0', FILTER_VALIDATE_INT, ['options' => ['min_range' => 0]]);
        $token = $_POST['editor_token'] ?? '';
        if ($mediaId === false || $postId === false || !is_string($token)) {
            $this->jsonResponse(['error' => 'The media selection is invalid.'], 400);
            return;
        }
        $pdo = Database::connection();
        $blog = BlogContext::current($pdo, (int)$user['id']);
        if ($blog === null) {
            $this->jsonResponse(['error' => 'No blog has been set up for this account.'], 409);
            return;
        }
        $blogId = (int)$blog['id'];
        $filename = null;
        $deleteAsset = false;
        $lastSaved = null;
        $pdo->beginTransaction();
        try {
            if ((int)$postId > 0) {
                $attached = $pdo->prepare(
                    'SELECT m.filename,p.body_markdown FROM media_assets m
                     JOIN post_media pm ON pm.media_id=m.id
                     JOIN posts p ON p.id=pm.post_id
                     WHERE m.id=? AND m.blog_id=? AND p.id=?'
                );
                $attached->execute([(int)$mediaId, (int)$blogId, (int)$postId]);
                $row = $attached->fetch(PDO::FETCH_ASSOC);
                if ($row) {
                    $filename = (string)$row['filename'];
                    $deleteLink = $pdo->prepare('DELETE FROM post_media WHERE post_id=? AND media_id=?');
                    $deleteLink->execute([(int)$postId, (int)$mediaId]);
                    $body = MediaUploads::removeFromMarkdown((string)$row['body_markdown'], $filename);
                    $lastSaved = time();
                    $update = $pdo->prepare('UPDATE posts SET body_markdown=?,updated_at=? WHERE id=? AND blog_id=?');
                    $update->execute([$body, $lastSaved, (int)$postId, (int)$blogId]);
                    $remaining = $pdo->prepare('SELECT COUNT(*) FROM post_media WHERE media_id=?');
                    $remaining->execute([(int)$mediaId]);
                    $deleteAsset = (int)$remaining->fetchColumn() === 0;
                    if ($deleteAsset) {
                        $pdo->prepare('DELETE FROM media_assets WHERE id=? AND blog_id=?')
                            ->execute([(int)$mediaId, (int)$blogId]);
                    }
                }
            }
            if ($filename === null && preg_match('/^[a-f0-9]{64}$/', $token) === 1) {
                $pending = $pdo->prepare(
                    'SELECT m.filename FROM media_assets m
                     JOIN editor_media_uploads e ON e.media_id=m.id
                     WHERE m.id=? AND m.blog_id=? AND e.token=?'
                );
                $pending->execute([(int)$mediaId, (int)$blogId, $token]);
                $pendingFilename = $pending->fetchColumn();
                if ($pendingFilename !== false) {
                    $filename = (string)$pendingFilename;
                    $deleteAsset = true;
                    $pdo->prepare('DELETE FROM media_assets WHERE id=? AND blog_id=?')
                        ->execute([(int)$mediaId, (int)$blogId]);
                }
            }
            if ($filename === null) {
                $pdo->rollBack();
                $this->jsonResponse(['error' => 'The media could not be found for this editor.'], 404);
                return;
            }
            $pdo->commit();
        } catch (\Throwable $error) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            throw $error;
        }
        if ($deleteAsset) {
            MediaUploads::removeStored([$filename]);
        }
        $this->jsonResponse([
            'deleted' => true,
            'media_id' => (int)$mediaId,
            'last_saved' => $lastSaved === null ? null : date('d.m.Y H:i', $lastSaved),
        ]);
    }

    public function delete(string $id): void {
        $u=$this->user();Security::verifyCsrf();
        $pdo = Database::connection();
        $blog = BlogContext::current($pdo, (int)$u['id']);
        if ($blog === null) {
            ErrorPages::render('no-blog');
            return;
        }
        $blogId = (int)$blog['id'];
        $media = $pdo->prepare(
            'SELECT m.filename FROM media_assets m JOIN post_media pm ON pm.media_id=m.id
             JOIN posts p ON p.id=pm.post_id JOIN blogs b ON b.id=p.blog_id
             WHERE p.id=? AND b.user_id=? AND b.id=?'
        );
        $media->execute([(int)$id, (int)$u['id'], $blogId]);
        $filenames = array_column($media->fetchAll(), 'filename');
        $q=$pdo->prepare('DELETE FROM posts WHERE id=? AND blog_id=?');$q->execute([(int)$id,$blogId]);
        MediaUploads::removeStored($filenames);
        header('Location: /dashboard');
    }

    public function deleteSelected(): void {
        $user = $this->user();
        Security::verifyCsrf();
        $rawIds = $_POST['post_ids'] ?? null;
        if (!is_array($rawIds) || $rawIds === [] || count($rawIds) > 100) {
            header('Location: ' . $this->dashboardLocation('no_posts_selected'));
            return;
        }
        $ids = [];
        foreach ($rawIds as $rawId) {
            if (!is_string($rawId) && !is_int($rawId)) {
                header('Location: ' . $this->dashboardLocation('invalid_post_selection'));
                return;
            }
            $id = filter_var($rawId, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
            if ($id === false) {
                header('Location: ' . $this->dashboardLocation('invalid_post_selection'));
                return;
            }
            $ids[(int)$id] = (int)$id;
        }
        $ids = array_values($ids);

        $pdo = Database::connection();
        $blog = BlogContext::current($pdo, (int)$user['id']);
        if ($blog === null) {
            header('Location: ' . $this->dashboardLocation('invalid_post_selection'));
            return;
        }
        $blogId = (int)$blog['id'];
        $placeholders = implode(',', array_fill(0, count($ids), '?'));
        $parameters = array_merge([(int)$user['id'], $blogId], $ids);
        $pdo->beginTransaction();
        try {
            $owned = $pdo->prepare(
                'SELECT p.id FROM posts p JOIN blogs b ON b.id=p.blog_id
                 WHERE b.user_id=? AND b.id=? AND p.id IN (' . $placeholders . ')'
            );
            $owned->execute($parameters);
            if (count($owned->fetchAll(PDO::FETCH_COLUMN)) !== count($ids)) {
                $pdo->rollBack();
                header('Location: ' . $this->dashboardLocation('invalid_post_selection'));
                return;
            }

            $media = $pdo->prepare(
                'SELECT DISTINCT m.id FROM media_assets m
                 JOIN post_media pm ON pm.media_id=m.id
                 JOIN posts p ON p.id=pm.post_id
                 JOIN blogs b ON b.id=p.blog_id
                 WHERE b.user_id=? AND b.id=? AND p.id IN (' . $placeholders . ')'
            );
            $media->execute($parameters);
            $mediaIds = array_map('intval', $media->fetchAll(PDO::FETCH_COLUMN));

            $delete = $pdo->prepare(
                'DELETE FROM posts WHERE blog_id=? AND id IN (' . $placeholders . ')'
            );
            $delete->execute(array_merge([$blogId], $ids));
            if ($delete->rowCount() !== count($ids)) {
                throw new \RuntimeException('Not all selected posts could be deleted.');
            }

            $filenames = [];
            if ($mediaIds !== []) {
                $mediaPlaceholders = implode(',', array_fill(0, count($mediaIds), '?'));
                $unusedMedia = $pdo->prepare(
                    'SELECT id,filename FROM media_assets WHERE id IN (' . $mediaPlaceholders . ')
                     AND NOT EXISTS (SELECT 1 FROM post_media WHERE post_media.media_id=media_assets.id)'
                );
                $unusedMedia->execute($mediaIds);
                $unusedMediaRows = $unusedMedia->fetchAll();
                $unusedIds = array_map('intval', array_column($unusedMediaRows, 'id'));
                $filenames = array_column($unusedMediaRows, 'filename');
                if ($unusedIds !== []) {
                    $unusedPlaceholders = implode(',', array_fill(0, count($unusedIds), '?'));
                    $pdo->prepare('DELETE FROM media_assets WHERE id IN (' . $unusedPlaceholders . ')')
                        ->execute($unusedIds);
                }
            }
            $pdo->commit();
        } catch (\Throwable $error) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            throw $error;
        }
        MediaUploads::removeStored($filenames);
        header('Location: ' . $this->dashboardLocation());
    }

    private function dashboardLocation(?string $error = null): string {
        $query = [];
        $filter = $_POST['return_filter'] ?? 'all';
        if (is_string($filter) && in_array($filter, ['draft', 'views', 'published'], true)) {
            $query['filter'] = $filter;
        }
        $page = filter_var($_POST['return_page'] ?? 1, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
        if ($page !== false && $page > 1) {
            $query['page'] = $page;
        }
        if ($error !== null) {
            $query['error'] = $error;
        }
        return '/dashboard' . ($query === [] ? '' : '?' . http_build_query($query));
    }

    private static function parseEditorMediaIds(string $value): array {
        if ($value === '') {
            return [];
        }
        $parts = explode(',', $value);
        if (count($parts) > 4) {
            throw new MediaUploadException('A maximum of four media attachments is permitted per post.');
        }
        $ids = [];
        foreach ($parts as $part) {
            $id = filter_var($part, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
            if ($id === false || isset($ids[(int)$id])) {
                throw new MediaUploadException('The selected media could not be verified. Please upload it again.');
            }
            $ids[(int)$id] = (int)$id;
        }
        return array_values($ids);
    }

    private static function parseScheduledAt(mixed $localDateTime, mixed $timeZone, int $now): int {
        if (!is_string($localDateTime) || preg_match('/^\d{4}-\d{2}-\d{2}T\d{2}:\d{2}$/', $localDateTime) !== 1
            || !is_string($timeZone)
            || ($timeZone !== 'UTC' && !in_array($timeZone, \DateTimeZone::listIdentifiers(\DateTimeZone::ALL_WITH_BC), true))) {
            throw new \InvalidArgumentException('Choose a valid future date and time.');
        }
        $dateTime = \DateTimeImmutable::createFromFormat(
            '!Y-m-d\TH:i',
            $localDateTime,
            new \DateTimeZone($timeZone)
        );
        $errors = \DateTimeImmutable::getLastErrors();
        if (!$dateTime || ($errors !== false && ($errors['warning_count'] > 0 || $errors['error_count'] > 0))
            || $dateTime->format('Y-m-d\TH:i') !== $localDateTime) {
            throw new \InvalidArgumentException('Choose a valid future date and time.');
        }
        $timestamp = $dateTime->getTimestamp();
        if ($timestamp <= $now) {
            throw new \InvalidArgumentException('The scheduled time must be in the future.');
        }
        return $timestamp;
    }

    private function jsonResponse(array $data, int $status = 200): void {
        http_response_code($status);
        header('Content-Type: application/json; charset=utf-8');
        header('Cache-Control: no-store');
        echo json_encode($data, JSON_HEX_TAG | JSON_INVALID_UTF8_SUBSTITUTE | JSON_THROW_ON_ERROR);
    }

    public function preview(): void {
        $user = $this->user();
        if (($_SERVER['REQUEST_METHOD'] ?? 'GET') !== 'POST') {
            http_response_code(405);
            header('Allow: POST');
            return;
        }
        Security::verifyCsrf();
        $source = is_string($_POST['body_markdown'] ?? null) ? $_POST['body_markdown'] : '';
        if (strlen($source) > 100000) {
            http_response_code(413);
            header('Content-Type: application/json; charset=utf-8');
            echo json_encode(['error' => 'The text is too long for the preview.'], JSON_THROW_ON_ERROR);
            return;
        }
        $blog = BlogContext::current(Database::connection(), (int)$user['id']);
        $marginNotes = false;
        if ($blog !== null) {
            $marginNotesQuery = Database::connection()->prepare(
                'SELECT COALESCE(bm.footnote_margin_notes,0)
                 FROM blogs b LEFT JOIN blog_metadata bm ON bm.blog_id=b.id
                 WHERE b.id=? AND b.user_id=?'
            );
            $marginNotesQuery->execute([(int)$blog['id'], (int)$user['id']]);
            $marginNotes = (bool)$marginNotesQuery->fetchColumn();
        }
        $html = Markdown::render($source, false, $marginNotes);
        $response = ['word_count' => Markdown::wordCount($source)];
        if (($_POST['word_count_only'] ?? '') !== '1') {
            $response['html'] = $html;
        }
        header('Content-Type: application/json; charset=utf-8');
        echo json_encode($response, JSON_HEX_TAG | JSON_THROW_ON_ERROR);
    }

}