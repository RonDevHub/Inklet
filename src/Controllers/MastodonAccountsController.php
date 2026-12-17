<?php
declare(strict_types=1);
namespace Inklet\Controllers;

use Inklet\Core\App;
use Inklet\Core\Database;
use Inklet\Core\Security;
use Inklet\Core\View;
use Inklet\Services\BlogContext;
use Inklet\Services\Mastodon;
use Inklet\Services\MastodonOutbox;
use Inklet\Services\BlogEntitlements;
use Inklet\Services\BlogReach;
use PDO;
use RuntimeException;

final class MastodonAccountsController {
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
            $instance = is_string($_POST['instance_url'] ?? null) ? trim($_POST['instance_url']) : '';
            $token = is_string($_POST['access_token'] ?? null) ? trim($_POST['access_token']) : '';
            $template = trim(is_string($_POST['status_template'] ?? null) ? $_POST['status_template'] : '');
            if ($template === '') {
                $template = '{title} {url}';
            }
            if ($token === '' || strlen($token) > 4096 || mb_strlen($template) > 1000) {
                $this->render($userId, 'Please provide a valid access token and a template with a maximum of 1000 characters.');
                return;
            }
            try {
                $instance = Mastodon::normalizeInstance($instance);
                $capabilities = Mastodon::verify($instance, $token);
                $this->assertAccountCapacity($userId, (int)$blog['id'], $instance, (string)$capabilities['account']);
                $this->saveAccount(
                    $userId,
                    (int)$blog['id'],
                    $instance,
                    (string)$capabilities['account'],
                    $token,
                    $template,
                    isset($_POST['auto_publish']),
                    (string)($capabilities['profile_url'] ?? ''),
                    (string)($capabilities['avatar_url'] ?? '')
                );
                header('Location: /settings/mastodon?saved=1');
            } catch (RuntimeException $error) {
                $this->render($userId, $error->getMessage(), $instance, $template);
            }
            return;
        }
        $this->render($userId, null, null, null, ($_GET['saved'] ?? '') === '1');
    }

    public function oauthStart(): void {
        $userId = $this->userId();
        $blog = BlogContext::current(Database::connection(), $userId);
        if ($blog === null) {
            header('Location: /settings/blogs');
            return;
        }
        Security::verifyCsrf();
        $instance = is_string($_POST['instance_url'] ?? null) ? trim($_POST['instance_url']) : '';
        try {
            $instance = Mastodon::normalizeInstance($instance);
            $redirectUri = rtrim((string)App::config('url'), '/') . '/settings/mastodon/oauth/callback';
            if (parse_url($redirectUri, PHP_URL_SCHEME) !== 'https') {
                throw new RuntimeException('Mastodon OAuth requires a public HTTPS site URL. An administrator can enter it under Administration → General → Public site address.');
            }
            $application = Mastodon::registerOAuthApplication($instance, $redirectUri);
            $state = bin2hex(random_bytes(32));
            $_SESSION['_mastodon_oauth'] = [
                'state' => $state,
                'user_id' => $userId,
                'blog_id' => (int)$blog['id'],
                'instance_url' => $instance,
                'redirect_uri' => $redirectUri,
                'client_id' => $application['client_id'],
                'client_secret' => $application['client_secret'],
                'created_at' => time(),
            ];
            header('Location: ' . Mastodon::authorizationUrl($instance, $application['client_id'], $redirectUri, $state));
        } catch (RuntimeException $error) {
            $this->render($userId, $error->getMessage(), $instance);
        }
    }

    public function oauthCallback(): void {
        $userId = $this->userId();
        $challenge = $_SESSION['_mastodon_oauth'] ?? null;
        unset($_SESSION['_mastodon_oauth']);
        $state = is_string($_GET['state'] ?? null) ? $_GET['state'] : '';
        if (!is_array($challenge) || (int)($challenge['user_id'] ?? 0) !== $userId
            || (int)($challenge['created_at'] ?? 0) < time() - 600
            || !is_string($challenge['state'] ?? null)
            || !hash_equals($challenge['state'], $state)) {
            $this->render($userId, 'The Mastodon authorization is invalid or has expired. Please initiate it again.');
            return;
        }
        $blog = BlogContext::select(
            Database::connection(),
            $userId,
            (int)($challenge['blog_id'] ?? 0)
        );
        if ($blog === null) {
            $this->render($userId, 'The selected blog no longer exists. Choose a blog and authorize again.');
            return;
        }
        if (isset($_GET['error']) || !is_string($_GET['code'] ?? null)) {
            $this->render($userId, 'Mastodon authorization was cancelled.');
            return;
        }
        try {
            $token = Mastodon::exchangeOAuthCode(
                (string)$challenge['instance_url'],
                (string)$challenge['client_id'],
                (string)$challenge['client_secret'],
                $_GET['code'],
                (string)$challenge['redirect_uri']
            );
            $verified = Mastodon::verify((string)$challenge['instance_url'], $token);
            $this->assertAccountCapacity(
                $userId,
                (int)$blog['id'],
                (string)$challenge['instance_url'],
                (string)$verified['account']
            );
            $this->saveAccount(
                $userId,
                (int)$blog['id'],
                (string)$challenge['instance_url'],
                (string)$verified['account'],
                $token,
                '{title} {url}',
                false,
                (string)($verified['profile_url'] ?? ''),
                (string)($verified['avatar_url'] ?? '')
            );
            $this->render($userId, 'Mastodon account @' . $verified['account'] . ' has been connected.');
        } catch (RuntimeException $error) {
            $this->render($userId, $error->getMessage());
        }
    }

    public function account(string $id): void {
        $userId = $this->userId();
        $blog = BlogContext::current(Database::connection(), $userId);
        if ($blog === null) {
            header('Location: /settings/blogs');
            return;
        }
        Security::verifyCsrf();
        $accountId = (int)$id;
        $action = is_string($_POST['action'] ?? null) ? $_POST['action'] : '';
        $pdo = Database::connection();
        $query = $pdo->prepare('SELECT id FROM mastodon_accounts WHERE id=? AND user_id=? AND blog_id=?');
        $query->execute([$accountId, $userId, (int)$blog['id']]);
        if ($query->fetchColumn() === false) {
            $this->render($userId, 'This Mastodon account was not found.');
            return;
        }
        if ($action === 'update') {
            $template = trim(is_string($_POST['status_template'] ?? null) ? $_POST['status_template'] : '');
            if ($template === '') {
                $template = '{title} {url}';
            }
            if (mb_strlen($template) > 1000) {
                $this->render($userId, 'The template may be no longer than 1000 characters.');
                return;
            }
            $update = $pdo->prepare(
                'UPDATE mastodon_accounts SET status_template=?,auto_publish=?,updated_at=?
                 WHERE id=? AND user_id=? AND blog_id=?'
            );
            $update->execute([$template, isset($_POST['auto_publish']) ? 1 : 0, time(), $accountId, $userId, (int)$blog['id']]);
            header('Location: /settings/mastodon?saved=1');
            return;
        }
        if ($action === 'disconnect') {
            $pdo->beginTransaction();
            try {
                $pdo->prepare(
                    "UPDATE mastodon_account_outbox SET status='cancelled',last_error=?,updated_at=?
                     WHERE account_id=? AND status IN ('pending','retry')"
                )->execute(['Mastodon account removed.', time(), $accountId]);
                $pdo->prepare('DELETE FROM mastodon_accounts WHERE id=? AND user_id=? AND blog_id=?')
                    ->execute([$accountId, $userId, (int)$blog['id']]);
                $pdo->commit();
            } catch (\Throwable $error) {
                if ($pdo->inTransaction()) {
                    $pdo->rollBack();
                }
                throw $error;
            }
            header('Location: /settings/mastodon?disconnected=1');
            return;
        }
        $this->render($userId, 'Unknown action.');
    }

    public function test(string $id): void {
        $userId = $this->userId();
        $blog = BlogContext::current(Database::connection(), $userId);
        if ($blog === null) {
            header('Location: /settings/blogs');
            return;
        }
        Security::verifyCsrf();
        $query = Database::connection()->prepare(
            'SELECT instance_url,account_handle,access_token_encrypted FROM mastodon_accounts
             WHERE id=? AND user_id=? AND blog_id=?'
        );
        $query->execute([(int)$id, $userId, (int)$blog['id']]);
        $account = $query->fetch();
        if (!$account) {
            $this->render($userId, 'This Mastodon account was not found.');
            return;
        }
        try {
            $result = Mastodon::verify(
                (string)$account['instance_url'],
                Security::decrypt((string)$account['access_token_encrypted'])
            );
            Database::connection()->prepare(
                'UPDATE mastodon_accounts SET profile_url=?,avatar_url=?,profile_checked_at=?,updated_at=?
                 WHERE id=? AND user_id=? AND blog_id=?'
            )->execute([
                $result['profile_url'],
                $result['avatar_url'],
                time(),
                time(),
                (int)$id,
                $userId,
                (int)$blog['id'],
            ]);
            $this->render(
                $userId,
                'Connection successful: @' . $result['account'] . ' · maximum '
                    . $result['max_characters'] . ' characters.'
            );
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
            header('Location: /dashboard?error=mastodon_not_ready');
            return;
        }
        if ($requestedAccountId !== null) {
            $account = Database::connection()->prepare(
                'SELECT id FROM mastodon_accounts WHERE id=? AND user_id=? AND blog_id=?'
            );
            $account->execute([(int)$requestedAccountId, $userId, (int)$post['blog_id']]);
            if ($account->fetchColumn() === false) {
                header('Location: /dashboard?error=mastodon_not_ready');
                return;
            }
            $queued = MastodonOutbox::enqueue((int)$postId, (int)$requestedAccountId);
            header('Location: /dashboard?' . ($queued ? 'mastodon_queued=1' : 'mastodon_existing=1'));
            return;
        }
        $accounts = Database::connection()->prepare('SELECT id FROM mastodon_accounts WHERE blog_id=? AND user_id=?');
        $accounts->execute([(int)$post['blog_id'], $userId]);
        $accountIds = $accounts->fetchAll(PDO::FETCH_COLUMN);
        if ($accountIds === []) {
            header('Location: /dashboard?error=mastodon_not_ready');
            return;
        }
        $queued = 0;
        foreach ($accountIds as $accountId) {
            if (MastodonOutbox::enqueue((int)$postId, (int)$accountId)) {
                $queued++;
            }
        }
        header('Location: /dashboard?' . ($queued > 0 ? 'mastodon_queued=1' : 'mastodon_existing=1'));
    }

    private function assertAccountCapacity(int $userId, int $blogId, string $instance, string $handle): void {
        $pdo = Database::connection();
        $existing = $pdo->prepare(
            'SELECT COUNT(*) FROM mastodon_accounts WHERE blog_id=? AND instance_url=? AND account_handle=?'
        );
        $existing->execute([$blogId, $instance, mb_substr($handle, 0, 190)]);
        if ((int)$existing->fetchColumn() > 0) {
            return;
        }
        $count = $pdo->prepare('SELECT COUNT(*) FROM mastodon_accounts WHERE blog_id=?');
        $count->execute([$blogId]);
        $limit = BlogEntitlements::accountLimit($pdo, $blogId, 'mastodon');
        if ((int)$count->fetchColumn() >= $limit) {
            throw new RuntimeException('This blog has reached its limit of ' . $limit . ' Mastodon accounts.');
        }
    }

    private function saveAccount(
        int $userId,
        int $blogId,
        string $instance,
        string $handle,
        string $token,
        string $template,
        bool $autoPublish,
        string $profileUrl,
        string $avatarUrl
    ): void {
        $handle = mb_substr($handle, 0, 190);
        $pdo = Database::connection();
        $driver = $pdo->getAttribute(PDO::ATTR_DRIVER_NAME);
        $sql = $driver === 'sqlite'
            ? 'INSERT INTO mastodon_accounts(user_id,blog_id,instance_url,account_handle,access_token_encrypted,status_template,auto_publish,profile_url,avatar_url,profile_checked_at,created_at,updated_at)
               VALUES(?,?,?,?,?,?,?,?,?,?,?,?) ON CONFLICT(blog_id,instance_url,account_handle) DO UPDATE SET
               access_token_encrypted=excluded.access_token_encrypted,status_template=excluded.status_template,
               auto_publish=excluded.auto_publish,profile_url=excluded.profile_url,avatar_url=excluded.avatar_url,
               profile_checked_at=excluded.profile_checked_at,updated_at=excluded.updated_at'
            : 'INSERT INTO mastodon_accounts(user_id,blog_id,instance_url,account_handle,access_token_encrypted,status_template,auto_publish,profile_url,avatar_url,profile_checked_at,created_at,updated_at)
               VALUES(?,?,?,?,?,?,?,?,?,?,?,?) ON DUPLICATE KEY UPDATE access_token_encrypted=VALUES(access_token_encrypted),
               status_template=VALUES(status_template),auto_publish=VALUES(auto_publish),profile_url=VALUES(profile_url),
               avatar_url=VALUES(avatar_url),profile_checked_at=VALUES(profile_checked_at),updated_at=VALUES(updated_at)';
        $pdo->prepare($sql)->execute([
            $userId,
            $blogId,
            $instance,
            $handle,
            Security::encrypt($token),
            $template,
            $autoPublish ? 1 : 0,
            $profileUrl !== '' ? $profileUrl : null,
            $avatarUrl !== '' ? $avatarUrl : null,
            time(),
            time(),
            time(),
        ]);
    }

    private function render(
        int $userId,
        ?string $message = null,
        ?string $instanceInput = null,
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
            'SELECT id,instance_url,account_handle,status_template,auto_publish,updated_at
             FROM mastodon_accounts WHERE blog_id=? AND user_id=? ORDER BY id'
        );
        $accounts->execute([(int)$blog['id'], $userId]);
        $outbox = $pdo->prepare(
            'SELECT o.status,o.last_error,o.updated_at,p.title,p.slug,a.account_handle
             FROM mastodon_account_outbox o JOIN posts p ON p.id=o.post_id
             JOIN mastodon_accounts a ON a.id=o.account_id
             JOIN blogs b ON b.id=p.blog_id
             WHERE b.id=? AND b.user_id=? ORDER BY o.created_at DESC LIMIT 20'
        );
        $outbox->execute([(int)$blog['id'], $userId]);
        $limit = BlogEntitlements::accountLimit($pdo, (int)$blog['id'], 'mastodon');
        $count = $pdo->prepare('SELECT COUNT(*) FROM mastodon_accounts WHERE blog_id=?');
        $count->execute([(int)$blog['id']]);
        View::render('mastodon_settings', [
            'blog' => $blog,
            'accounts' => $accounts->fetchAll(),
            'outbox' => $outbox->fetchAll(),
            'accountCount' => (int)$count->fetchColumn(),
            'accountLimit' => $limit,
            'message' => $message,
            'instanceInput' => $instanceInput,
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
