<?php
declare(strict_types=1);
namespace Inklet\Controllers;

use Inklet\Core\Database;
use Inklet\Core\Security;
use Inklet\Services\Captcha;
use Inklet\Services\Community;
use Inklet\Services\BlogVisibility;
use PDO;

final class PostReportController {
    private const REASONS = ['copyright', 'privacy', 'harassment', 'spam', 'other'];

    public function submit(string $postId): void {
        Security::verifyCsrf();
        $id = filter_var($postId, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
        if ($id === false || setting('community_reports_enabled', '1') !== '1') {
            http_response_code(404);
            return;
        }
        $pdo = Database::connection();
        $query = $pdo->prepare(
            "SELECT p.id,p.title,p.slug,b.id AS blog_id,b.slug AS blog_slug,b.user_id,b.visibility,b.visibility_password_hash
             FROM posts p JOIN blogs b ON b.id=p.blog_id
             WHERE p.id=? AND p.status='published'"
        );
        $query->execute([(int)$id]);
        $post = $query->fetch(PDO::FETCH_ASSOC);
        if (!is_array($post) || !BlogVisibility::canView($post)) {
            http_response_code(404);
            return;
        }
        $reason = $_POST['reason'] ?? null;
        $details = is_string($_POST['details'] ?? null) ? trim($_POST['details']) : '';
        if (!is_string($reason) || !in_array($reason, self::REASONS, true)
            || mb_strlen($details) < 10 || mb_strlen($details) > 2000) {
            header('Location: ' . $this->postUrl($post) . '?report_error=invalid#report-post');
            return;
        }
        if (!Captcha::verify('report')) {
            header('Location: ' . $this->postUrl($post) . '?report_error=captcha#report-post');
            return;
        }
        $reporterId = filter_var($_SESSION['user_id'] ?? null, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
        if ($reporterId === false) {
            $reporterId = null;
        } else {
            $active = $pdo->prepare("SELECT id FROM users WHERE id=? AND status='active'");
            $active->execute([(int)$reporterId]);
            $reporterId = $active->fetchColumn() === false ? null : (int)$reporterId;
        }
        $url = $this->postUrl($post);
        $pdo->beginTransaction();
        try {
            if (!Community::consumeReportRateLimit($pdo)) {
                $pdo->rollBack();
                header('Location: ' . $url . '?report_error=rate_limit#report-post');
                return;
            }
            if (!Community::consumePostReportRateLimit($pdo, (int)$post['id'])) {
                $pdo->rollBack();
                header('Location: ' . $url . '?report_error=duplicate#report-post');
                return;
            }
            $insert = $pdo->prepare(
                'INSERT INTO post_reports
                    (post_id,blog_id,owner_user_id,reporter_user_id,reason,details,post_title,post_url,status,created_at)
                 VALUES(?,?,?,?,?,?,?,?,?,?)'
            );
            $insert->execute([
                (int)$post['id'],
                (int)$post['blog_id'],
                (int)$post['user_id'],
                $reporterId,
                $reason,
                $details,
                mb_substr((string)$post['title'], 0, 190),
                $url,
                'open',
                time(),
            ]);
            $pdo->commit();
        } finally {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
        }
        Community::notifyAdmins(
            'Inklet: New post report',
            'A reader reported a published post. Open the private moderation queue to review it.',
            'post_report'
        );
        header('Location: ' . $url . '?reported=1#report-post');
    }

    private function postUrl(array $post): string {
        $postSlug = rawurlencode((string)$post['slug']);
        if (setting('mode', 'single') === 'single'
            && \primary_blog_slug() === (string)$post['blog_slug']) {
            return '/p/' . $postSlug;
        }
        return '/blog/' . rawurlencode((string)$post['blog_slug']) . '/' . $postSlug;
    }
}
