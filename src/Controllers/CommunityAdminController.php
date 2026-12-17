<?php
declare(strict_types=1);
namespace Inklet\Controllers;

use Inklet\Core\Database;
use Inklet\Core\Markdown;
use Inklet\Core\Security;
use Inklet\Core\View;
use Inklet\Services\Community;
use PDO;

final class CommunityAdminController {
    public function index(): void {
        $adminId = $this->adminId();
        header('Cache-Control: private, no-store');
        $pdo = Database::connection();
        $verificationQuery = $pdo->query(
            "SELECT r.id,r.blog_id,r.thread_id,r.reason,r.status,r.created_at,b.title AS blog_title,
                    b.slug AS blog_slug,u.email,p.username
             FROM blog_verification_requests r
             JOIN blogs b ON b.id=r.blog_id JOIN users u ON u.id=r.user_id
             LEFT JOIN user_profiles p ON p.user_id=u.id
             WHERE r.status IN ('pending','needs_info') ORDER BY r.created_at,r.id LIMIT 100"
        );
        $reportQuery = $pdo->query(
            "SELECT r.*,b.title AS blog_title,b.slug AS blog_slug,u.email AS owner_email,
                    p.username AS owner_username,rr.target_type AS reach_target_type,
                    rr.target_id AS reach_target_id,
                    (SELECT COUNT(*) FROM community_reach_restrictions active_reach
                     WHERE active_reach.active=1 AND (
                         (active_reach.target_type='post' AND active_reach.target_id=r.post_id)
                         OR (active_reach.target_type='blog' AND active_reach.target_id=r.blog_id)
                     )) AS active_target_restrictions
             FROM post_reports r LEFT JOIN blogs b ON b.id=r.blog_id
             LEFT JOIN users u ON u.id=r.owner_user_id
             LEFT JOIN user_profiles p ON p.user_id=u.id
             LEFT JOIN community_reach_restrictions rr ON rr.report_id=r.id AND rr.active=1
             WHERE r.status IN ('open','reviewing') OR rr.id IS NOT NULL
             ORDER BY r.created_at,r.id LIMIT 100"
        );
        $threadQuery = $pdo->query(
            "SELECT t.id,t.kind,t.subject,t.status,t.admin_unread,t.updated_at,b.title AS blog_title,
                    u.email,p.username,
                    (SELECT m.body_markdown FROM community_messages m WHERE m.thread_id=t.id ORDER BY m.id DESC LIMIT 1) AS last_message
             FROM community_threads t JOIN users u ON u.id=t.owner_user_id
             LEFT JOIN blogs b ON b.id=t.blog_id LEFT JOIN user_profiles p ON p.user_id=u.id
             WHERE t.status='open' ORDER BY t.admin_unread DESC,t.updated_at DESC,t.id DESC LIMIT 100"
        );
        $announcementQuery = $pdo->query(
            'SELECT id,title,body_markdown,display_mode,status,published_at,expires_at
             FROM community_announcements ORDER BY created_at DESC,id DESC LIMIT 50'
        );
        $verifiedBlogs = [];
        if (setting('community_verification_enabled', '0') === '1') {
            $verifiedBlogQuery = $pdo->query(
                "SELECT b.id,b.title,b.slug,b.verified_at,u.email,p.username
                 FROM blogs b JOIN users u ON u.id=b.user_id LEFT JOIN user_profiles p ON p.user_id=u.id
                 WHERE b.verified_at IS NOT NULL ORDER BY b.verified_at DESC,b.id DESC LIMIT 100"
            );
            $verifiedBlogs = $verifiedBlogQuery->fetchAll(PDO::FETCH_ASSOC);
        }
        $counts = [
            'verification' => (int)$pdo->query("SELECT COUNT(*) FROM blog_verification_requests WHERE status IN ('pending','needs_info')")->fetchColumn(),
            'reports' => (int)$pdo->query(
                "SELECT COUNT(DISTINCT r.id) FROM post_reports r
                 LEFT JOIN community_reach_restrictions rr ON rr.report_id=r.id AND rr.active=1
                 WHERE r.status IN ('open','reviewing') OR rr.id IS NOT NULL"
            )->fetchColumn(),
            'threads' => (int)$pdo->query("SELECT COUNT(*) FROM community_threads WHERE status='open' AND admin_unread=1")->fetchColumn(),
        ];
        View::render('community_admin', [
            'verificationRequests' => $verificationQuery->fetchAll(PDO::FETCH_ASSOC),
            'reports' => $reportQuery->fetchAll(PDO::FETCH_ASSOC),
            'threads' => $threadQuery->fetchAll(PDO::FETCH_ASSOC),
            'announcements' => $announcementQuery->fetchAll(PDO::FETCH_ASSOC),
            'verifiedBlogs' => $verifiedBlogs,
            'counts' => $counts,
            'settings' => all_settings(),
            'currentAdminId' => $adminId,
            'error' => is_string($_GET['error'] ?? null) ? $_GET['error'] : '',
        ]);
    }

    public function showThread(string $threadId): void {
        $this->adminId();
        header('Cache-Control: private, no-store');
        $id = filter_var($threadId, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
        if ($id === false) {
            http_response_code(404);
            return;
        }
        $pdo = Database::connection();
        $query = $pdo->prepare(
            'SELECT t.id,t.kind,t.subject,t.status,t.blog_id,t.source_report_id,t.owner_user_id,
                    b.title AS blog_title,u.email,p.username
             FROM community_threads t JOIN users u ON u.id=t.owner_user_id
             LEFT JOIN blogs b ON b.id=t.blog_id LEFT JOIN user_profiles p ON p.user_id=u.id
             WHERE t.id=?'
        );
        $query->execute([(int)$id]);
        $thread = $query->fetch(PDO::FETCH_ASSOC);
        if (!is_array($thread)) {
            http_response_code(404);
            return;
        }
        $pdo->prepare('UPDATE community_threads SET admin_unread=0 WHERE id=?')->execute([(int)$id]);
        $messages = $this->messages($pdo, (int)$id);
        View::render('messages', [
            'threads' => [],
            'thread' => $thread,
            'messages' => $messages,
            'currentUserId' => (int)$_SESSION['user_id'],
            'isAdmin' => true,
        ]);
    }

    public function reply(string $threadId): void {
        $adminId = $this->adminId();
        Security::verifyCsrf();
        $id = filter_var($threadId, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
        $body = is_string($_POST['body'] ?? null) ? trim($_POST['body']) : '';
        if ($id === false || $body === '' || mb_strlen($body) > 4000) {
            header('Location: /admin/community?error=invalid_message');
            return;
        }
        $pdo = Database::connection();
        $query = $pdo->prepare("SELECT owner_user_id FROM community_threads WHERE id=? AND status='open'");
        $query->execute([(int)$id]);
        $ownerUserId = $query->fetchColumn();
        if ($ownerUserId === false) {
            http_response_code(404);
            return;
        }
        $pdo->beginTransaction();
        try {
            Community::appendMessage($pdo, (int)$id, $adminId, true, $body);
            $pdo->commit();
        } catch (\Throwable $error) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            throw $error;
        }
        Community::notifyUser((int)$ownerUserId, 'Inklet: New message about your blog', 'An administrator replied to your Inklet message.', 'community_admin_reply');
        header('Location: /admin/community/thread/' . (int)$id . '?sent=1');
    }

    public function verificationDecision(string $requestId): void {
        $adminId = $this->adminId();
        Security::verifyCsrf();
        $id = filter_var($requestId, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
        $decision = $_POST['decision'] ?? null;
        $note = is_string($_POST['note'] ?? null) ? trim($_POST['note']) : '';
        if ($id === false || !is_string($decision)
            || !in_array($decision, ['needs_info','approved','rejected'], true)
            || mb_strlen($note) > 3000 || ($decision === 'needs_info' && mb_strlen($note) < 10)) {
            header('Location: /admin/community?tab=verification&error=invalid_decision');
            return;
        }
        if ($decision === 'approved' && setting('community_verification_enabled', '0') !== '1') {
            header('Location: /admin/community?tab=verification&error=verification_disabled');
            return;
        }
        $pdo = Database::connection();
        $query = $pdo->prepare(
            "SELECT r.blog_id,r.thread_id,r.user_id,r.status,b.title
             FROM blog_verification_requests r JOIN blogs b ON b.id=r.blog_id
             WHERE r.id=? AND r.status IN ('pending','needs_info')"
        );
        $query->execute([(int)$id]);
        $request = $query->fetch(PDO::FETCH_ASSOC);
        if (!is_array($request)) {
            http_response_code(404);
            return;
        }
        $defaultMessage = match ($decision) {
            'approved' => 'Your blog verification request was approved.',
            'rejected' => 'Your blog verification request was not approved.',
            default => '',
        };
        $message = $note !== '' ? $note : $defaultMessage;
        $pdo->beginTransaction();
        try {
            $pdo->prepare(
                'UPDATE blog_verification_requests SET status=?,reviewed_by=?,reviewed_at=?,decision_note=?,updated_at=? WHERE id=?'
            )->execute([$decision, $adminId, time(), $note !== '' ? $note : null, time(), (int)$id]);
            if ($decision === 'approved') {
                $pdo->prepare('UPDATE blogs SET verified_at=?,verified_by=? WHERE id=?')
                    ->execute([time(), $adminId, (int)$request['blog_id']]);
            }
            if ($message !== '') {
                Community::appendMessage($pdo, (int)$request['thread_id'], $adminId, true, $message);
            }
            $pdo->commit();
        } catch (\Throwable $error) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            throw $error;
        }
        Community::notifyUser((int)$request['user_id'], 'Inklet: Update on your blog verification', 'There is an update to your blog verification request. Open your Inklet messages.', 'blog_verification_update');
        header('Location: /admin/community?tab=verification&saved=1');
    }

    public function revokeVerification(string $blogId): void {
        $adminId = $this->adminId();
        Security::verifyCsrf();
        $id = filter_var($blogId, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
        if ($id === false) {
            header('Location: /admin/community?tab=verification&error=blog_not_found');
            return;
        }
        $note = is_string($_POST['note'] ?? null) ? trim($_POST['note']) : '';
        if (mb_strlen($note) > 3000) {
            header('Location: /admin/community?tab=verification&error=invalid_revocation_note');
            return;
        }
        $pdo = Database::connection();
        $blogQuery = $pdo->prepare(
            'SELECT id,title,user_id FROM blogs WHERE id=? AND verified_at IS NOT NULL'
        );
        $blogQuery->execute([(int)$id]);
        $blog = $blogQuery->fetch(PDO::FETCH_ASSOC);
        if (!is_array($blog)) {
            http_response_code(404);
            return;
        }
        $requestQuery = $pdo->prepare(
            "SELECT thread_id FROM blog_verification_requests
             WHERE blog_id=? AND status='approved' ORDER BY reviewed_at DESC,id DESC LIMIT 1"
        );
        $requestQuery->execute([(int)$id]);
        $threadId = $requestQuery->fetchColumn();
        $message = $note !== '' ? $note : 'The verified status for your blog has been revoked.';
        $pdo->beginTransaction();
        try {
            $pdo->prepare('UPDATE blogs SET verified_at=NULL,verified_by=NULL WHERE id=?')
                ->execute([(int)$id]);
            if ($threadId !== false) {
                Community::appendMessage($pdo, (int)$threadId, $adminId, true, $message);
            }
            $pdo->commit();
        } catch (\Throwable $error) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            throw $error;
        }
        if ($threadId !== false) {
            Community::notifyUser(
                (int)$blog['user_id'],
                'Inklet: Blog verification update',
                'An administrator updated the verified status of your blog.',
                'blog_verification_revoked'
            );
        }
        header('Location: /admin/community?tab=verification&saved=1');
    }

    public function reportAction(string $reportId): void {
        $adminId = $this->adminId();
        Security::verifyCsrf();
        $id = filter_var($reportId, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
        $action = $_POST['action'] ?? null;
        $body = is_string($_POST['body'] ?? null) ? trim($_POST['body']) : '';
        if ($id === false || !is_string($action)
            || !in_array($action, [
                'reviewing','resolved','dismissed','contact_author',
                'restrict_post','restrict_blog','restore_reach',
            ], true)
            || ($action === 'contact_author' && ($body === '' || mb_strlen($body) > 4000))) {
            header('Location: /admin/community?tab=reports&error=invalid_report_action');
            return;
        }
        $pdo = Database::connection();
        $query = $pdo->prepare(
            'SELECT id,post_id,owner_user_id,blog_id,post_title,contact_thread_id FROM post_reports WHERE id=?'
        );
        $query->execute([(int)$id]);
        $report = $query->fetch(PDO::FETCH_ASSOC);
        if (!is_array($report)) {
            http_response_code(404);
            return;
        }
        if ($action === 'contact_author' && empty($report['owner_user_id'])) {
            header('Location: /admin/community?tab=reports&error=author_unavailable');
            return;
        }
        if ($action === 'restrict_post' && $report['post_id'] === null) {
            header('Location: /admin/community?tab=reports&error=post_unavailable');
            return;
        }
        if (in_array($action, ['restrict_blog','restrict_post'], true) && $report['blog_id'] === null) {
            header('Location: /admin/community?tab=reports&error=blog_unavailable');
            return;
        }
        if ($action === 'restore_reach') {
            $activeRestriction = $pdo->prepare(
                'SELECT id FROM community_reach_restrictions WHERE report_id=? AND active=1'
            );
            $activeRestriction->execute([(int)$id]);
            if ($activeRestriction->fetchColumn() === false) {
                header('Location: /admin/community?tab=reports&error=restriction_not_found');
                return;
            }
        }
        $pdo->beginTransaction();
        try {
            if ($action === 'contact_author') {
                $this->appendReportAuthorMessage($pdo, $report, $adminId, $body);
                $pdo->prepare(
                    'UPDATE post_reports SET status=?,reviewed_by=?,reviewed_at=? WHERE id=?'
                )->execute(['reviewing', $adminId, time(), (int)$id]);
            } elseif (in_array($action, ['restrict_post','restrict_blog'], true)) {
                $targetType = $action === 'restrict_post' ? 'post' : 'blog';
                $targetId = (int)($action === 'restrict_post' ? $report['post_id'] : $report['blog_id']);
                $restrictionQuery = $pdo->prepare(
                    'SELECT id FROM community_reach_restrictions WHERE report_id=?'
                );
                $restrictionQuery->execute([(int)$id]);
                $restrictionId = $restrictionQuery->fetchColumn();
                if ($restrictionId === false) {
                    $pdo->prepare(
                        'INSERT INTO community_reach_restrictions
                            (report_id,target_type,target_id,active,created_by,created_at)
                         VALUES(?,?,?,1,?,?)'
                    )->execute([(int)$id, $targetType, $targetId, $adminId, time()]);
                } else {
                    $pdo->prepare(
                        'UPDATE community_reach_restrictions
                         SET target_type=?,target_id=?,active=1,created_by=?,created_at=?,lifted_by=NULL,lifted_at=NULL
                         WHERE id=?'
                    )->execute([$targetType, $targetId, $adminId, time(), (int)$restrictionId]);
                }
                $pdo->prepare(
                    'UPDATE post_reports SET status=?,reviewed_by=?,reviewed_at=? WHERE id=?'
                )->execute(['reviewing', $adminId, time(), (int)$id]);
                $scope = $targetType === 'blog' ? 'blog' : 'post';
                $this->appendReportAuthorMessage(
                    $pdo,
                    $report,
                    $adminId,
                    'An administrator has temporarily hidden this ' . $scope
                        . ' from public pages and feeds while it is reviewed. The content has not been deleted;'
                        . ' you can still edit it from your dashboard and reply here if you need help.'
                );
            } elseif ($action === 'restore_reach') {
                $pdo->prepare(
                    'UPDATE community_reach_restrictions SET active=0,lifted_by=?,lifted_at=? WHERE report_id=? AND active=1'
                )->execute([$adminId, time(), (int)$id]);
                $this->appendReportAuthorMessage(
                    $pdo,
                    $report,
                    $adminId,
                    'An administrator has restored public reach for this report.'
                );
            } else {
                $pdo->prepare(
                    'UPDATE post_reports SET status=?,reviewed_by=?,reviewed_at=? WHERE id=?'
                )->execute([$action, $adminId, time(), (int)$id]);
            }
            $pdo->commit();
        } catch (\Throwable $error) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            throw $error;
        }
        if (in_array($action, ['contact_author','restrict_post','restrict_blog','restore_reach'], true)
            && !empty($report['owner_user_id'])) {
            $notification = match ($action) {
                'restrict_post', 'restrict_blog' => 'An administrator temporarily restricted the public reach of your reported content.',
                'restore_reach' => 'An administrator restored public reach for your content.',
                default => 'An administrator sent you a private message about one of your posts.',
            };
            Community::notifyUser(
                (int)$report['owner_user_id'],
                'Inklet: Update about reported content',
                $notification,
                'post_report_author_contact'
            );
        }
        header('Location: /admin/community?tab=reports&saved=1');
    }

    private function appendReportAuthorMessage(PDO $pdo, array $report, int $adminId, string $body): void {
        if (empty($report['owner_user_id'])) {
            return;
        }
        if (!empty($report['contact_thread_id'])) {
            Community::appendMessage($pdo, (int)$report['contact_thread_id'], $adminId, true, $body);
            return;
        }
        $threadId = Community::createThread(
            $pdo,
            (int)$report['owner_user_id'],
            $report['blog_id'] === null ? null : (int)$report['blog_id'],
            'report_author_contact',
            'Question about a reported post: ' . mb_substr((string)$report['post_title'], 0, 130),
            $body,
            $adminId,
            (int)$report['id'],
            true
        );
        $pdo->prepare('UPDATE post_reports SET contact_thread_id=? WHERE id=?')
            ->execute([$threadId, (int)$report['id']]);
    }

    public function createAnnouncement(): void {
        $adminId = $this->adminId();
        Security::verifyCsrf();
        $title = is_string($_POST['title'] ?? null) ? trim($_POST['title']) : '';
        $body = is_string($_POST['body'] ?? null) ? trim($_POST['body']) : '';
        $displayMode = $_POST['display_mode'] ?? null;
        $expiryInput = is_string($_POST['expires_at'] ?? null) ? trim($_POST['expires_at']) : '';
        $expiresAt = null;
        if ($expiryInput !== '') {
            $parsedExpiry = strtotime($expiryInput);
            if ($parsedExpiry === false || $parsedExpiry <= time()) {
                header('Location: /admin/community?tab=announcements&error=invalid_expiry');
                return;
            }
            $expiresAt = $parsedExpiry;
        }
        if ($title === '' || mb_strlen($title) > 180 || $body === '' || mb_strlen($body) > 6000
            || !is_string($displayMode) || !in_array($displayMode, ['persistent','once'], true)) {
            header('Location: /admin/community?tab=announcements&error=invalid_announcement');
            return;
        }
        $pdo = Database::connection();
        $pdo->prepare(
            'INSERT INTO community_announcements(title,body_markdown,display_mode,status,published_at,expires_at,created_by,created_at)
             VALUES(?,?,?,?,?,?,?,?)'
        )->execute([$title, $body, $displayMode, 'published', time(), $expiresAt, $adminId, time()]);
        header('Location: /admin/community?tab=announcements&saved=1');
    }

    public function archiveAnnouncement(string $announcementId): void {
        $this->adminId();
        Security::verifyCsrf();
        $id = filter_var($announcementId, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
        if ($id === false) {
            header('Location: /admin/community?tab=announcements');
            return;
        }
        Database::connection()->prepare("UPDATE community_announcements SET status='archived' WHERE id=?")
            ->execute([(int)$id]);
        header('Location: /admin/community?tab=announcements&saved=1');
    }

    public function updateAnnouncement(string $announcementId): void {
        $this->adminId();
        Security::verifyCsrf();
        $id = filter_var($announcementId, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
        $title = is_string($_POST['title'] ?? null) ? trim($_POST['title']) : '';
        $body = is_string($_POST['body'] ?? null) ? trim($_POST['body']) : '';
        $displayMode = $_POST['display_mode'] ?? null;
        $expiryInput = is_string($_POST['expires_at'] ?? null) ? trim($_POST['expires_at']) : '';
        $expiresAt = null;
        if ($expiryInput !== '') {
            $parsedExpiry = strtotime($expiryInput);
            if ($parsedExpiry === false || $parsedExpiry <= time()) {
                header('Location: /admin/community?tab=announcements&error=invalid_expiry');
                return;
            }
            $expiresAt = $parsedExpiry;
        }
        if ($id === false || $title === '' || mb_strlen($title) > 180 || $body === ''
            || mb_strlen($body) > 6000 || !is_string($displayMode)
            || !in_array($displayMode, ['persistent','once'], true)) {
            header('Location: /admin/community?tab=announcements&error=invalid_announcement');
            return;
        }
        $update = Database::connection()->prepare(
            'UPDATE community_announcements SET title=?,body_markdown=?,display_mode=?,expires_at=? WHERE id=?'
        );
        $update->execute([$title, $body, $displayMode, $expiresAt, (int)$id]);
        if ($update->rowCount() === 0) {
            $exists = Database::connection()->prepare('SELECT 1 FROM community_announcements WHERE id=?');
            $exists->execute([(int)$id]);
            if ($exists->fetchColumn() === false) {
                http_response_code(404);
                return;
            }
        }
        header('Location: /admin/community?tab=announcements&saved=1');
    }

    public function deleteAnnouncement(string $announcementId): void {
        $this->adminId();
        Security::verifyCsrf();
        $id = filter_var($announcementId, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
        if ($id === false) {
            header('Location: /admin/community?tab=announcements&error=announcement_not_found');
            return;
        }
        $delete = Database::connection()->prepare('DELETE FROM community_announcements WHERE id=?');
        $delete->execute([(int)$id]);
        if ($delete->rowCount() !== 1) {
            http_response_code(404);
            return;
        }
        header('Location: /admin/community?tab=announcements&saved=1');
    }

    public function saveSettings(): void {
        $this->adminId();
        Security::verifyCsrf();
        $values = [
            'community_verification_enabled' => isset($_POST['community_verification_enabled']) ? '1' : '0',
            'community_reports_enabled' => isset($_POST['community_reports_enabled']) ? '1' : '0',
        ];
        $customCssMode = $_POST['verified_custom_css_mode'] ?? 'all';
        if (!is_string($customCssMode) || !in_array($customCssMode, ['all','verified_only','disabled'], true)) {
            header('Location: /admin/community?tab=benefits&error=invalid_custom_css_policy');
            return;
        }
        $values['verified_custom_css_mode'] = $customCssMode;
        $reactionMode = $_POST['verified_reactions_mode'] ?? 'all';
        if (!is_string($reactionMode) || !in_array($reactionMode, ['all','verified_only'], true)) {
            header('Location: /admin/community?tab=benefits&error=invalid_reaction_policy');
            return;
        }
        $values['verified_reactions_mode'] = $reactionMode;
        $signatureInput = is_string($_POST['verified_blog_signature_max_length'] ?? null)
            ? trim($_POST['verified_blog_signature_max_length'])
            : '';
        if ($signatureInput === '') {
            $values['verified_blog_signature_max_length'] = '';
        } else {
            $signatureLimit = filter_var($signatureInput, FILTER_VALIDATE_INT, [
                'options' => ['min_range' => 2001, 'max_range' => 100000],
            ]);
            if ($signatureLimit === false) {
                header('Location: /admin/community?tab=benefits&error=invalid_signature_limit');
                return;
            }
            $values['verified_blog_signature_max_length'] = (string)$signatureLimit;
        }
        foreach (['mastodon','bluesky'] as $service) {
            $field = 'verified_' . $service . '_account_limit';
            $input = is_string($_POST[$field] ?? null) ? trim($_POST[$field]) : '';
            if ($input === '') {
                $values[$field] = '';
                continue;
            }
            $limit = filter_var($input, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1, 'max_range' => 20]]);
            if ($limit === false) {
                header('Location: /admin/community?tab=benefits&error=invalid_limit');
                return;
            }
            $values[$field] = (string)$limit;
        }
        foreach ($values as $key => $value) {
            set_setting($key, $value);
        }
        header('Location: /admin/community?tab=benefits&saved=1');
    }

    private function messages(PDO $pdo, int $threadId): array {
        $query = $pdo->prepare(
            'SELECT m.id,m.sender_user_id,m.body_markdown,m.created_at,
                    CASE WHEN u.is_admin=1 THEN 1 ELSE 0 END AS from_admin,up.username
             FROM community_messages m LEFT JOIN users u ON u.id=m.sender_user_id
             LEFT JOIN user_profiles up ON up.user_id=m.sender_user_id
             WHERE m.thread_id=? ORDER BY m.id'
        );
        $query->execute([$threadId]);
        return array_map(static function (array $message): array {
            $message['body_html'] = Markdown::render((string)$message['body_markdown']);
            return $message;
        }, $query->fetchAll(PDO::FETCH_ASSOC));
    }

    private function adminId(): int {
        $adminId = filter_var($_SESSION['user_id'] ?? null, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
        if ($adminId === false || !Community::isAdmin(Database::connection(), (int)$adminId)) {
            http_response_code(403);
            exit('Forbidden');
        }
        return (int)$adminId;
    }
}
