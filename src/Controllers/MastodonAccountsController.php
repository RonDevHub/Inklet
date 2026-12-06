<?php
declare(strict_types=1);
namespace Inklet\Controllers;

use Inklet\Core\App;
use Inklet\Core\Database;
use Inklet\Core\Security;
use Inklet\Core\View;
use Inklet\Services\Mastodon;
use Inklet\Services\MastodonOutbox;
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
        if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST') {
            Security::verifyCsrf();
            $instance = is_string($_POST['instance_url'] ?? null) ? trim($_POST['instance_url']) : '';
            $token = is_string($_POST['access_token'] ?? null) ? trim($_POST['access_token']) : '';
            $template = trim(is_string($_POST['status_template'] ?? null) ? $_POST['status_template'] : '');
            if ($template === '') {
                $template = '{title} {url}';
            }
            if ($token === '' || strlen($token) > 4096 || mb_strlen($template) > 1000) {
                $this->render($userId, 'Bitte gib einen gültigen Zugriffstoken und eine Vorlage mit höchstens 1000 Zeichen an.');
                return;
            }
            try {
                $instance = Mastodon::normalizeInstance($instance);
                $capabilities = Mastodon::verify($instance, $token);
                $this->assertAccountCapacity($userId, $instance, (string)$capabilities['account']);
                $this->saveAccount(
                    $userId,
                    $instance,
                    (string)$capabilities['account'],
                    $token,
                    $template,
                    isset($_POST['auto_publish'])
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
        Security::verifyCsrf();
        $instance = is_string($_POST['instance_url'] ?? null) ? trim($_POST['instance_url']) : '';
        try {
            $instance = Mastodon::normalizeInstance($instance);
            $redirectUri = rtrim((string)App::config('url'), '/') . '/settings/mastodon/oauth/callback';
            if (parse_url($redirectUri, PHP_URL_SCHEME) !== 'https') {
                throw new RuntimeException('Mastodon-OAuth benötigt eine öffentliche HTTPS-Site-URL. Ein Administrator kann sie unter Administration → Allgemein → Öffentliche Seitenadresse eintragen.');
            }
            $application = Mastodon::registerOAuthApplication($instance, $redirectUri);
            $state = bin2hex(random_bytes(32));
            $_SESSION['_mastodon_oauth'] = [
                'state' => $state,
                'user_id' => $userId,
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
            $this->render($userId, 'Die Mastodon-Autorisierung ist ungültig oder abgelaufen. Bitte starte sie erneut.');
            return;
        }
        if (isset($_GET['error']) || !is_string($_GET['code'] ?? null)) {
            $this->render($userId, 'Die Mastodon-Autorisierung wurde abgebrochen.');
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
            $this->assertAccountCapacity($userId, (string)$challenge['instance_url'], (string)$verified['account']);
            $this->saveAccount(
                $userId,
                (string)$challenge['instance_url'],
                (string)$verified['account'],
                $token,
                '{title} {url}',
                false
            );
            $this->render($userId, 'Mastodon-Konto @' . $verified['account'] . ' wurde verbunden.');
        } catch (RuntimeException $error) {
            $this->render($userId, $error->getMessage());
        }
    }

    public function account(string $id): void {
        $userId = $this->userId();
        Security::verifyCsrf();
        $accountId = (int)$id;
        $action = is_string($_POST['action'] ?? null) ? $_POST['action'] : '';
        $pdo = Database::connection();
        $query = $pdo->prepare('SELECT id FROM mastodon_accounts WHERE id=? AND user_id=?');
        $query->execute([$accountId, $userId]);
        if ($query->fetchColumn() === false) {
            $this->render($userId, 'Dieses Mastodon-Konto wurde nicht gefunden.');
            return;
        }
        if ($action === 'update') {
            $template = trim(is_string($_POST['status_template'] ?? null) ? $_POST['status_template'] : '');
            if ($template === '') {
                $template = '{title} {url}';
            }
            if (mb_strlen($template) > 1000) {
                $this->render($userId, 'Die Vorlage darf höchstens 1000 Zeichen lang sein.');
                return;
            }
            $update = $pdo->prepare(
                'UPDATE mastodon_accounts SET status_template=?,auto_publish=?,updated_at=? WHERE id=? AND user_id=?'
            );
            $update->execute([$template, isset($_POST['auto_publish']) ? 1 : 0, time(), $accountId, $userId]);
            header('Location: /settings/mastodon?saved=1');
            return;
        }
        if ($action === 'disconnect') {
            $pdo->beginTransaction();
            try {
                $pdo->prepare(
                    "UPDATE mastodon_account_outbox SET status='cancelled',last_error=?,updated_at=?
                     WHERE account_id=? AND status IN ('pending','retry')"
                )->execute(['Mastodon-Konto entfernt.', time(), $accountId]);
                $pdo->prepare('DELETE FROM mastodon_accounts WHERE id=? AND user_id=?')->execute([$accountId, $userId]);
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
        $this->render($userId, 'Unbekannte Aktion.');
    }

    public function test(string $id): void {
        $userId = $this->userId();
        Security::verifyCsrf();
        $query = Database::connection()->prepare(
            'SELECT instance_url,account_handle,access_token_encrypted FROM mastodon_accounts WHERE id=? AND user_id=?'
        );
        $query->execute([(int)$id, $userId]);
        $account = $query->fetch();
        if (!$account) {
            $this->render($userId, 'Dieses Mastodon-Konto wurde nicht gefunden.');
            return;
        }
        try {
            $result = Mastodon::verify(
                (string)$account['instance_url'],
                Security::decrypt((string)$account['access_token_encrypted'])
            );
            $this->render(
                $userId,
                'Verbindung erfolgreich: @' . $result['account'] . ' · maximal '
                    . $result['max_characters'] . ' Zeichen.'
            );
        } catch (RuntimeException $error) {
            $this->render($userId, $error->getMessage());
        }
    }

    public function publish(string $postId): void {
        $userId = $this->userId();
        Security::verifyCsrf();
        $query = Database::connection()->prepare(
            "SELECT p.id FROM posts p JOIN blogs b ON b.id=p.blog_id
             WHERE p.id=? AND b.user_id=? AND p.status='published'"
        );
        $query->execute([(int)$postId, $userId]);
        if ($query->fetchColumn() === false) {
            header('Location: /dashboard?error=mastodon_not_ready');
            return;
        }
        $accounts = Database::connection()->prepare('SELECT id FROM mastodon_accounts WHERE user_id=?');
        $accounts->execute([$userId]);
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

    private function assertAccountCapacity(int $userId, string $instance, string $handle): void {
        $pdo = Database::connection();
        $existing = $pdo->prepare(
            'SELECT COUNT(*) FROM mastodon_accounts WHERE user_id=? AND instance_url=? AND account_handle=?'
        );
        $existing->execute([$userId, $instance, mb_substr($handle, 0, 190)]);
        if ((int)$existing->fetchColumn() > 0) {
            return;
        }
        $count = $pdo->prepare('SELECT COUNT(*) FROM mastodon_accounts WHERE user_id=?');
        $count->execute([$userId]);
        $limit = max(1, min(20, (int)setting('mastodon_account_limit', '3')));
        if ((int)$count->fetchColumn() >= $limit) {
            throw new RuntimeException('Das Administrationslimit von ' . $limit . ' Mastodon-Konten ist erreicht.');
        }
    }

    private function saveAccount(
        int $userId,
        string $instance,
        string $handle,
        string $token,
        string $template,
        bool $autoPublish
    ): void {
        $handle = mb_substr($handle, 0, 190);
        $pdo = Database::connection();
        $driver = $pdo->getAttribute(PDO::ATTR_DRIVER_NAME);
        $sql = $driver === 'sqlite'
            ? 'INSERT INTO mastodon_accounts(user_id,instance_url,account_handle,access_token_encrypted,status_template,auto_publish,created_at,updated_at)
               VALUES(?,?,?,?,?,?,?,?) ON CONFLICT(user_id,instance_url,account_handle) DO UPDATE SET
               access_token_encrypted=excluded.access_token_encrypted,status_template=excluded.status_template,
               auto_publish=excluded.auto_publish,updated_at=excluded.updated_at'
            : 'INSERT INTO mastodon_accounts(user_id,instance_url,account_handle,access_token_encrypted,status_template,auto_publish,created_at,updated_at)
               VALUES(?,?,?,?,?,?,?,?) ON DUPLICATE KEY UPDATE access_token_encrypted=VALUES(access_token_encrypted),
               status_template=VALUES(status_template),auto_publish=VALUES(auto_publish),updated_at=VALUES(updated_at)';
        $pdo->prepare($sql)->execute([
            $userId,
            $instance,
            $handle,
            Security::encrypt($token),
            $template,
            $autoPublish ? 1 : 0,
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
        $accounts = $pdo->prepare(
            'SELECT id,instance_url,account_handle,status_template,auto_publish,updated_at
             FROM mastodon_accounts WHERE user_id=? ORDER BY id'
        );
        $accounts->execute([$userId]);
        $outbox = $pdo->prepare(
            'SELECT o.status,o.last_error,o.updated_at,p.title,p.slug,a.account_handle
             FROM mastodon_account_outbox o JOIN posts p ON p.id=o.post_id
             JOIN mastodon_accounts a ON a.id=o.account_id
             JOIN blogs b ON b.id=p.blog_id WHERE b.user_id=? ORDER BY o.created_at DESC LIMIT 20'
        );
        $outbox->execute([$userId]);
        $limit = max(1, min(20, (int)setting('mastodon_account_limit', '3')));
        $count = $pdo->prepare('SELECT COUNT(*) FROM mastodon_accounts WHERE user_id=?');
        $count->execute([$userId]);
        View::render('mastodon_settings', [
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
}
