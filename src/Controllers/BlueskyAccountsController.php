<?php
declare(strict_types=1);
namespace Inklet\Controllers;

use Inklet\Core\Database;
use Inklet\Core\Security;
use Inklet\Core\View;
use Inklet\Services\BlogContext;
use Inklet\Services\Bluesky;
use Inklet\Services\BlueskyOutbox;
use Inklet\Services\BlogEntitlements;
use Inklet\Services\BlogReach;
use PDO;
use RuntimeException;

final class BlueskyAccountsController {
    private function userId(): int {
        if (empty($_SESSION['user_id'])) {
            header('Location: /login');
            exit;
        }
        $query = Database::connection()->prepare('SELECT id FROM users WHERE id=? AND status=?');
        $query->execute([(int)$_SESSION['user_id'], 'active']);
        $id = $query->fetchColumn();
        if ($id === false) {
            session_destroy();
            header('Location: /login');
            exit;
        }
        return (int)$id;
    }

    public function settings(): void {
        $userId = $this->userId();
        $blog = $this->blog($userId);
        if ($blog === null) {
            header('Location: /settings/blogs');
            return;
        }
        if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST') {
            Security::verifyCsrf();
            $serviceUrl = is_string($_POST['service_url'] ?? null) ? trim($_POST['service_url']) : '';
            $handle = is_string($_POST['account_handle'] ?? null) ? trim($_POST['account_handle']) : '';
            $password = is_string($_POST['app_password'] ?? null) ? trim($_POST['app_password']) : '';
            $template = trim(is_string($_POST['status_template'] ?? null) ? $_POST['status_template'] : '');
            if ($template === '') {
                $template = '{title} {url}';
            }
            if ($password === '' || mb_strlen($template) > 1000) {
                $this->render($userId, 'Please provide a valid app password and a template with a maximum of 1000 characters.');
                return;
            }
            try {
                $serviceUrl = Bluesky::normalizeServiceUrl($serviceUrl);
                $handle = Bluesky::normalizeHandle($handle);
                $verified = Bluesky::verify($serviceUrl, $handle, $password);
                $this->assertAccountCapacity($userId, (int)$blog['id'], $serviceUrl, $handle);
                $this->saveAccount(
                    $userId,
                    (int)$blog['id'],
                    $serviceUrl,
                    $handle,
                    (string)$verified['did'],
                    $password,
                    $template,
                    isset($_POST['auto_publish']),
                    (string)$verified['profile_url'],
                    (string)($verified['avatar_url'] ?? ''),
                    (bool)$verified['profile_loaded']
                );
                header('Location: /settings/bluesky?saved=1');
            } catch (RuntimeException $error) {
                $this->render($userId, $error->getMessage(), $serviceUrl, $handle, $template);
            }
            return;
        }
        $this->render($userId, null, null, null, null, ($_GET['saved'] ?? '') === '1');
    }

    public function account(string $id): void {
        $userId = $this->userId();
        $blog = $this->blog($userId);
        if ($blog === null) {
            header('Location: /settings/blogs');
            return;
        }
        Security::verifyCsrf();
        $pdo = Database::connection();
        $accountId = (int)$id;
        $query = $pdo->prepare('SELECT id FROM bluesky_accounts WHERE id=? AND user_id=? AND blog_id=?');
        $query->execute([$accountId, $userId, (int)$blog['id']]);
        if ($query->fetchColumn() === false) {
            $this->render($userId, 'This Bluesky account was not found.');
            return;
        }
        $action = is_string($_POST['action'] ?? null) ? $_POST['action'] : '';
        if ($action === 'update') {
            $template = trim(is_string($_POST['status_template'] ?? null) ? $_POST['status_template'] : '');
            if ($template === '') {
                $template = '{title} {url}';
            }
            if (mb_strlen($template) > 1000) {
                $this->render($userId, 'The template may be no longer than 1000 characters.');
                return;
            }
            $pdo->prepare(
                'UPDATE bluesky_accounts SET status_template=?,auto_publish=?,updated_at=? WHERE id=? AND user_id=? AND blog_id=?'
            )->execute([$template, isset($_POST['auto_publish']) ? 1 : 0, time(), $accountId, $userId, (int)$blog['id']]);
            header('Location: /settings/bluesky?saved=1');
            return;
        }
        if ($action === 'disconnect') {
            $pdo->beginTransaction();
            try {
                $pdo->prepare(
                    "UPDATE bluesky_account_outbox SET status='cancelled',last_error=?,updated_at=? 
                     WHERE account_id=? AND status IN ('pending','retry','sending')"
                )->execute(['Bluesky account removed.', time(), $accountId]);
                $pdo->prepare('DELETE FROM bluesky_accounts WHERE id=? AND user_id=? AND blog_id=?')
                    ->execute([$accountId, $userId, (int)$blog['id']]);
                $pdo->commit();
            } catch (\Throwable $error) {
                if ($pdo->inTransaction()) {
                    $pdo->rollBack();
                }
                throw $error;
            }
            header('Location: /settings/bluesky?disconnected=1');
            return;
        }
        $this->render($userId, 'Unknown action.');
    }

    public function test(string $id): void {
        $userId = $this->userId();
        $blog = $this->blog($userId);
        if ($blog === null) {
            header('Location: /settings/blogs');
            return;
        }
        Security::verifyCsrf();
        $query = Database::connection()->prepare(
            'SELECT id,service_url,account_handle,app_password_encrypted FROM bluesky_accounts
             WHERE id=? AND user_id=? AND blog_id=?'
        );
        $query->execute([(int)$id, $userId, (int)$blog['id']]);
        $account = $query->fetch();
        if (!$account) {
            $this->render($userId, 'This Bluesky account was not found.');
            return;
        }
        try {
            $result = Bluesky::verify(
                (string)$account['service_url'],
                (string)$account['account_handle'],
                Security::decrypt((string)$account['app_password_encrypted'])
            );
            Database::connection()->prepare(
                'UPDATE bluesky_accounts SET profile_url=?,
                 avatar_url=CASE WHEN ?=1 THEN ? ELSE avatar_url END,
                 profile_checked_at=?,updated_at=? WHERE id=? AND user_id=? AND blog_id=?'
            )->execute([
                $result['profile_url'],
                !empty($result['profile_loaded']) ? 1 : 0,
                $result['avatar_url'],
                time(),
                time(),
                (int)$id,
                $userId,
                (int)$blog['id'],
            ]);
            $message = 'Connection successful: @' . $result['handle'] . ' · 300-character limit.';
            if (empty($result['profile_loaded'])) {
                $message .= ' Profile details could not be refreshed; maintenance will retry.';
            } elseif (empty($result['avatar_url'])) {
                $message .= ' No public profile image was found.';
            } else {
                $message .= ' Profile image refreshed.';
            }
            $this->render($userId, $message);
        } catch (RuntimeException $error) {
            $this->render($userId, $error->getMessage());
        }
    }

    public function publish(string $postId, ?string $requestedAccountId = null): void {
        $userId = $this->userId();
        Security::verifyCsrf();
        $query = Database::connection()->prepare(
            "SELECT p.id,p.blog_id FROM posts p JOIN blogs b ON b.id=p.blog_id
             WHERE p.id=? AND b.user_id=? AND p.status='published'"
        );
        $query->execute([(int)$postId, $userId]);
        $post = $query->fetch(PDO::FETCH_ASSOC);
        if (!is_array($post) || BlogReach::isPostRestricted(
            Database::connection(),
            (int)$postId,
            (int)$post['blog_id']
        )) {
            header('Location: /dashboard?error=bluesky_not_ready');
            return;
        }
        if ($requestedAccountId !== null) {
            $account = Database::connection()->prepare(
                'SELECT id FROM bluesky_accounts WHERE id=? AND user_id=? AND blog_id=?'
            );
            $account->execute([(int)$requestedAccountId, $userId, (int)$post['blog_id']]);
            if ($account->fetchColumn() === false) {
                header('Location: /dashboard?error=bluesky_not_ready');
                return;
            }
            $queued = BlueskyOutbox::enqueue((int)$postId, (int)$requestedAccountId);
            header('Location: /dashboard?' . ($queued ? 'bluesky_queued=1' : 'bluesky_existing=1'));
            return;
        }
        $accounts = Database::connection()->prepare(
            'SELECT id FROM bluesky_accounts WHERE blog_id=? AND user_id=?'
        );
        $accounts->execute([(int)$post['blog_id'], $userId]);
        $accountIds = $accounts->fetchAll(PDO::FETCH_COLUMN);
        if ($accountIds === []) {
            header('Location: /dashboard?error=bluesky_not_ready');
            return;
        }
        $queued = 0;
        foreach ($accountIds as $accountId) {
            if (BlueskyOutbox::enqueue((int)$postId, (int)$accountId)) {
                $queued++;
            }
        }
        header('Location: /dashboard?' . ($queued > 0 ? 'bluesky_queued=1' : 'bluesky_existing=1'));
    }

    private function assertAccountCapacity(int $userId, int $blogId, string $serviceUrl, string $handle): void {
        $pdo = Database::connection();
        $existing = $pdo->prepare(
            'SELECT COUNT(*) FROM bluesky_accounts WHERE blog_id=? AND service_url=? AND account_handle=?'
        );
        $existing->execute([$blogId, $serviceUrl, mb_substr($handle, 0, 190)]);
        if ((int)$existing->fetchColumn() > 0) {
            return;
        }
        $count = $pdo->prepare('SELECT COUNT(*) FROM bluesky_accounts WHERE blog_id=?');
        $count->execute([$blogId]);
        $limit = BlogEntitlements::accountLimit($pdo, $blogId, 'bluesky');
        if ((int)$count->fetchColumn() >= $limit) {
            throw new RuntimeException('This blog has reached its limit of ' . $limit . ' Bluesky accounts.');
        }
    }

    private function saveAccount(
        int $userId,
        int $blogId,
        string $serviceUrl,
        string $handle,
        string $did,
        string $password,
        string $template,
        bool $autoPublish,
        string $profileUrl,
        string $avatarUrl,
        bool $profileLoaded
    ): void {
        $pdo = Database::connection();
        $driver = $pdo->getAttribute(PDO::ATTR_DRIVER_NAME);
        $sql = $driver === 'sqlite'
            ? 'INSERT INTO bluesky_accounts(user_id,blog_id,service_url,account_handle,account_did,app_password_encrypted,status_template,auto_publish,profile_url,avatar_url,profile_checked_at,created_at,updated_at)
               VALUES(?,?,?,?,?,?,?,?,?,?,?,?,?) ON CONFLICT(blog_id,service_url,account_handle) DO UPDATE SET
               account_did=excluded.account_did,app_password_encrypted=excluded.app_password_encrypted,status_template=excluded.status_template,
               auto_publish=excluded.auto_publish,profile_url=excluded.profile_url,
               avatar_url=CASE WHEN ?=1 THEN excluded.avatar_url ELSE bluesky_accounts.avatar_url END,
               profile_checked_at=excluded.profile_checked_at,updated_at=excluded.updated_at'
            : 'INSERT INTO bluesky_accounts(user_id,blog_id,service_url,account_handle,account_did,app_password_encrypted,status_template,auto_publish,profile_url,avatar_url,profile_checked_at,created_at,updated_at)
               VALUES(?,?,?,?,?,?,?,?,?,?,?,?,?) ON DUPLICATE KEY UPDATE account_did=VALUES(account_did),
               app_password_encrypted=VALUES(app_password_encrypted),status_template=VALUES(status_template),
               auto_publish=VALUES(auto_publish),profile_url=VALUES(profile_url),
               avatar_url=IF(?=1,VALUES(avatar_url),avatar_url),profile_checked_at=VALUES(profile_checked_at),updated_at=VALUES(updated_at)';
        $pdo->prepare($sql)->execute([
            $userId,$blogId,$serviceUrl,mb_substr($handle,0,190),mb_substr($did,0,255),
            Security::encrypt($password),$template,$autoPublish ? 1 : 0,
            $profileUrl !== '' ? $profileUrl : null,$avatarUrl !== '' ? $avatarUrl : null,time(),
            time(),time(),$profileLoaded ? 1 : 0
        ]);
    }

    private function render(
        int $userId,
        ?string $message = null,
        ?string $serviceInput = null,
        ?string $handleInput = null,
        ?string $templateInput = null,
        bool $saved = false
    ): void {
        $pdo = Database::connection();
        $blog = $this->blog($userId);
        if ($blog === null) {
            header('Location: /settings/blogs');
            return;
        }
        $accounts = $pdo->prepare(
            'SELECT id,service_url,account_handle,account_did,status_template,auto_publish,updated_at
             FROM bluesky_accounts WHERE blog_id=? AND user_id=? ORDER BY id'
        );
        $accounts->execute([(int)$blog['id'], $userId]);
        $outbox = $pdo->prepare(
            'SELECT o.status,o.last_error,o.updated_at,p.title,p.slug,a.account_handle
             FROM bluesky_account_outbox o JOIN posts p ON p.id=o.post_id
             JOIN bluesky_accounts a ON a.id=o.account_id JOIN blogs b ON b.id=p.blog_id
             WHERE b.id=? AND b.user_id=? ORDER BY o.created_at DESC LIMIT 20'
        );
        $outbox->execute([(int)$blog['id'], $userId]);
        $limit = BlogEntitlements::accountLimit($pdo, (int)$blog['id'], 'bluesky');
        $count = $pdo->prepare('SELECT COUNT(*) FROM bluesky_accounts WHERE blog_id=?');
        $count->execute([(int)$blog['id']]);
        View::render('bluesky_settings', [
            'blog' => $blog,
            'accounts' => $accounts->fetchAll(),
            'outbox' => $outbox->fetchAll(),
            'accountCount' => (int)$count->fetchColumn(),
            'accountLimit' => $limit,
            'message' => $message,
            'serviceInput' => $serviceInput,
            'handleInput' => $handleInput,
            'templateInput' => $templateInput,
            'saved' => $saved,
            'disconnected' => ($_GET['disconnected'] ?? '') === '1',
        ]);
    }

    private function blog(int $userId): ?array {
        $requestedBlogId = filter_var(
            $_GET['blog_id'] ?? null,
            FILTER_VALIDATE_INT,
            ['options' => ['min_range' => 1]]
        );
        if ($requestedBlogId !== false && $requestedBlogId !== null) {
            return BlogContext::select(Database::connection(), $userId, (int)$requestedBlogId);
        }
        return BlogContext::current(Database::connection(), $userId);
    }
}
