<?php
declare(strict_types=1);
namespace Inklet\Controllers;

use Inklet\Core\Database;
use Inklet\Core\Markdown;
use Inklet\Core\Security;
use Inklet\Core\View;
use Inklet\Services\Community;
use PDO;

final class CommunityController {
    public function unreadCount(): void {
        $userId = $this->userId();
        header('Cache-Control: private, no-store');
        header('Content-Type: application/json; charset=utf-8');
        echo json_encode(
            ['count' => Community::headerUnreadCount(Database::connection(), $userId)],
            JSON_THROW_ON_ERROR
        );
    }

    public function index(): void {
        $userId = $this->userId();
        header('Cache-Control: private, no-store');
        $query = Database::connection()->prepare(
            'SELECT t.id,t.kind,t.subject,t.status,t.user_unread,t.updated_at,b.title AS blog_title,
                    (SELECT m.body_markdown FROM community_messages m WHERE m.thread_id=t.id ORDER BY m.id DESC LIMIT 1) AS last_message
             FROM community_threads t LEFT JOIN blogs b ON b.id=t.blog_id
             WHERE t.owner_user_id=? ORDER BY t.updated_at DESC,t.id DESC'
        );
        $query->execute([$userId]);
        View::render('messages', [
            'threads' => $query->fetchAll(PDO::FETCH_ASSOC),
            'thread' => null,
            'messages' => [],
            'currentUserId' => $userId,
        ]);
    }

    public function show(string $threadId): void {
        $userId = $this->userId();
        header('Cache-Control: private, no-store');
        $id = filter_var($threadId, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
        if ($id === false) {
            http_response_code(404);
            return;
        }
        $pdo = Database::connection();
        $threadQuery = $pdo->prepare(
            'SELECT t.id,t.kind,t.subject,t.status,t.blog_id,t.updated_at,b.title AS blog_title
             FROM community_threads t LEFT JOIN blogs b ON b.id=t.blog_id
             WHERE t.id=? AND t.owner_user_id=?'
        );
        $threadQuery->execute([(int)$id, $userId]);
        $thread = $threadQuery->fetch(PDO::FETCH_ASSOC);
        if (!is_array($thread)) {
            http_response_code(404);
            return;
        }
        $pdo->prepare('UPDATE community_threads SET user_unread=0 WHERE id=? AND owner_user_id=?')
            ->execute([(int)$id, $userId]);
        $messagesQuery = $pdo->prepare(
            'SELECT m.id,m.sender_user_id,m.body_markdown,m.created_at,
                    CASE WHEN u.is_admin=1 THEN 1 ELSE 0 END AS from_admin,
                    up.username
             FROM community_messages m LEFT JOIN users u ON u.id=m.sender_user_id
             LEFT JOIN user_profiles up ON up.user_id=m.sender_user_id
             WHERE m.thread_id=? ORDER BY m.id'
        );
        $messagesQuery->execute([(int)$id]);
        $messages = array_map(static function (array $message): array {
            $message['body_html'] = Markdown::render((string)$message['body_markdown']);
            return $message;
        }, $messagesQuery->fetchAll(PDO::FETCH_ASSOC));
        View::render('messages', [
            'threads' => [],
            'thread' => $thread,
            'messages' => $messages,
            'currentUserId' => $userId,
        ]);
    }

    public function reply(string $threadId): void {
        $userId = $this->userId();
        Security::verifyCsrf();
        $id = filter_var($threadId, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
        $body = is_string($_POST['body'] ?? null) ? trim($_POST['body']) : '';
        if ($id === false || $body === '' || mb_strlen($body) > 4000) {
            header('Location: /messages?error=invalid_message');
            return;
        }
        $pdo = Database::connection();
        $threadQuery = $pdo->prepare(
            "SELECT id FROM community_threads WHERE id=? AND owner_user_id=? AND status='open'"
        );
        $threadQuery->execute([(int)$id, $userId]);
        if ($threadQuery->fetchColumn() === false) {
            http_response_code(404);
            return;
        }
        $pdo->beginTransaction();
        try {
            Community::appendMessage($pdo, (int)$id, $userId, false, $body);
            $pdo->commit();
        } catch (\Throwable $error) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            throw $error;
        }
        Community::notifyAdmins('Inklet: New message in a community case', 'A user replied to a community case.', 'community_user_reply');
        header('Location: /messages/' . (int)$id . '?sent=1');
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
