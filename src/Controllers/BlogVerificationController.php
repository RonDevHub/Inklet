<?php
declare(strict_types=1);
namespace Inklet\Controllers;

use Inklet\Core\Database;
use Inklet\Core\Security;
use Inklet\Services\BlogContext;
use Inklet\Services\Community;
use PDO;

final class BlogVerificationController {
    public function request(): void {
        $userId = $this->userId();
        Security::verifyCsrf();
        if (setting('community_verification_enabled', '0') !== '1') {
            header('Location: /settings/blog?error=verification_disabled');
            return;
        }
        $pdo = Database::connection();
        $blog = BlogContext::current($pdo, $userId);
        if ($blog === null) {
            header('Location: /settings/blogs');
            return;
        }
        $blogId = (int)$blog['id'];
        if (!empty($blog['verified_at'])) {
            header('Location: /settings/blog?blog_id=' . $blogId . '&verified=1');
            return;
        }
        $existing = $pdo->prepare(
            "SELECT id FROM blog_verification_requests WHERE blog_id=? AND status IN ('pending','needs_info') LIMIT 1"
        );
        $existing->execute([$blogId]);
        if ($existing->fetchColumn() !== false) {
            header('Location: /settings/blog?blog_id=' . $blogId . '&verification_pending=1');
            return;
        }
        $reason = is_string($_POST['reason'] ?? null) ? trim($_POST['reason']) : '';
        if (mb_strlen($reason) < 30 || mb_strlen($reason) > 3000) {
            header('Location: /settings/blog?blog_id=' . $blogId . '&error=verification_reason');
            return;
        }
        $now = time();
        $pdo->beginTransaction();
        try {
            $threadId = Community::createThread(
                $pdo,
                $userId,
                $blogId,
                'verification',
                'Verification request: ' . mb_substr((string)$blog['title'], 0, 150),
                $reason,
                $userId
            );
            $pdo->prepare(
                'INSERT INTO blog_verification_requests(blog_id,user_id,thread_id,reason,status,created_at,updated_at)
                 VALUES(?,?,?,?,?,?,?)'
            )->execute([$blogId, $userId, $threadId, $reason, 'pending', $now, $now]);
            $pdo->commit();
        } catch (\Throwable $error) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            throw $error;
        }
        Community::notifyAdmins(
            'Inklet: Blog verification request',
            'A blog owner submitted a verification request.',
            'blog_verification_request'
        );
        header('Location: /settings/blog?blog_id=' . $blogId . '&verification_requested=1');
    }

    private function userId(): int {
        $userId = filter_var($_SESSION['user_id'] ?? null, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
        if ($userId === false) {
            header('Location: /login');
            exit;
        }
        $query = Database::connection()->prepare("SELECT id FROM users WHERE id=? AND status='active'");
        $query->execute([(int)$userId]);
        $activeUserId = $query->fetchColumn();
        if ($activeUserId === false) {
            session_destroy();
            header('Location: /login');
            exit;
        }
        return (int)$activeUserId;
    }
}
