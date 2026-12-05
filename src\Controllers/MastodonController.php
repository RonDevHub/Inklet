<?php
declare(strict_types=1);
namespace Inklet\Controllers;

use Inklet\Core\Database;
use Inklet\Core\Security;
use Inklet\Core\View;
use Inklet\Services\Mastodon;
use Inklet\Services\MastodonOutbox;
use PDO;
use RuntimeException;

final class MastodonController {
    private function account(): array {
        if (empty($_SESSION['user_id'])) {
            header('Location: /login');
            exit;
        }
        $query = Database::connection()->prepare('SELECT id FROM users WHERE id=? AND status=?');
        $query->execute([(int)$_SESSION['user_id'], 'active']);
        $userId = $query->fetchColumn();
        if ($userId === false) {
            session_destroy();
            header('Location: /login');
            exit;
        }
        return ['id' => (int)$userId];
    }

    public function settings(): void {
        $account = $this->account();
        $pdo = Database::connection();
        $query = $pdo->prepare(
            'SELECT instance_url,status_template,auto_publish,updated_at FROM mastodon_connections WHERE user_id=?'
        );
        $query->execute([$account['id']]);
        $connection = $query->fetch() ?: null;
        if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST') {
            Security::verifyCsrf();
            $instance = is_string($_POST['instance_url'] ?? null) ? trim($_POST['instance_url']) : '';
            $template = is_string($_POST['status_template'] ?? null) ? trim($_POST['status_template']) : '';
            $tokenInput = $_POST['access_token'] ?? '';
            $token = is_string($tokenInput) ? trim($tokenInput) : '';
            if ($template === '') {
                $template = '{title} {url}';
            }
            if (mb_strlen($template) > 1000 || strlen($token) > 4096) {
                $this->render($account, $connection, 'Vorlage oder Zugriffstoken ist zu lang.');
                return;
            }
            try {
                $normalized = Mastodon::normalizeInstance($instance);
                if ($token === '' && $connection && $normalized === $connection['instance_url']) {
                    $stored = $pdo->prepare('SELECT access_token_encrypted FROM mastodon_connections WHERE user_id=?');
                    $stored->execute([$account['id']]);
                    $token = Security::decrypt((string)$stored->fetchColumn());
                }
                if ($token === '') {
                    throw new RuntimeException('Bitte ein persönliches Mastodon-Zugriffstoken eingeben.');
                }
                Mastodon::verify($normalized, $token);
                $driver = $pdo->getAttribute(PDO::ATTR_DRIVER_NAME);
                $sql = $driver === 'sqlite'
                    ? 'INSERT INTO mastodon_connections(user_id,instance_url,access_token_encrypted,status_template,auto_publish,updated_at)
                       VALUES(?,?,?,?,?,?) ON CONFLICT(user_id) DO UPDATE SET instance_url=excluded.instance_url,
                       access_token_encrypted=excluded.access_token_encrypted,status_template=excluded.status_template,
                       auto_publish=excluded.auto_publish,updated_at=excluded.updated_at'
                    : 'INSERT INTO mastodon_connections(user_id,instance_url,access_token_encrypted,status_template,auto_publish,updated_at)
                       VALUES(?,?,?,?,?,?) ON DUPLICATE KEY UPDATE instance_url=VALUES(instance_url),
                       access_token_encrypted=VALUES(access_token_encrypted),status_template=VALUES(status_template),
                       auto_publish=VALUES(auto_publish),updated_at=VALUES(updated_at)';
                $save = $pdo->prepare($sql);
                $save->execute([
                    $account['id'],
                    $normalized,
                    Security::encrypt($token),
                    $template,
                    isset($_POST['auto_publish']) ? 1 : 0,
                    time(),
                ]);
                header('Location: /settings/mastodon?saved=1');
            } catch (RuntimeException $error) {
                $this->render($account, $connection, $error->getMessage(), $instance, $template);
            }
            return;
        }
        $this->render($account, $connection, null, null, null, ($_GET['saved'] ?? '') === '1');
    }

    public function test(): void {
        $account = $this->account();
        Security::verifyCsrf();
        $pdo = Database::connection();
        $query = $pdo->prepare('SELECT instance_url,access_token_encrypted FROM mastodon_connections WHERE user_id=?');
        $query->execute([$account['id']]);
        $connection = $query->fetch() ?: null;
        $instance = is_string($_POST['instance_url'] ?? null) ? trim($_POST['instance_url']) : '';
        $token = is_string($_POST['access_token'] ?? null) ? trim($_POST['access_token']) : '';
        try {
            if ($token === '' && $connection) {
                $token = Security::decrypt($connection['access_token_encrypted']);
            }
            $result = Mastodon::verify($instance, $token);
            $this->render(
                $account,
                $connection,
                'Verbindung erfolgreich: @' . $result['account'] . ' · maximal '
                    . $result['max_characters'] . ' Zeichen.',
                $instance
            );
        } catch (RuntimeException $error) {
            $this->render($account, $connection, $error->getMessage(), $instance);
        }
    }

    public function disconnect(): void {
        $account = $this->account();
        Security::verifyCsrf();
        $pdo = Database::connection();
        $pdo->beginTransaction();
        try {
            $cancel = $pdo->prepare(
                "UPDATE mastodon_outbox SET status='cancelled',last_error=?,updated_at=?
                 WHERE post_id IN (SELECT p.id FROM posts p JOIN blogs b ON b.id=p.blog_id WHERE b.user_id=?)
                 AND status IN ('pending','retry')"
            );
            $cancel->execute(['Mastodon-Verbindung entfernt.', time(), $account['id']]);
            $delete = $pdo->prepare('DELETE FROM mastodon_connections WHERE user_id=?');
            $delete->execute([$account['id']]);
            $pdo->commit();
        } catch (\Throwable $error) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            throw $error;
        }
        header('Location: /settings/mastodon?disconnected=1');
    }

    public function publish(string $postId): void {
        $account = $this->account();
        Security::verifyCsrf();
        $query = Database::connection()->prepare(
            "SELECT p.id FROM posts p JOIN blogs b ON b.id=p.blog_id
             JOIN mastodon_connections c ON c.user_id=b.user_id
             WHERE p.id=? AND b.user_id=? AND p.status='published'"
        );
        $query->execute([(int)$postId, $account['id']]);
        $ownedPostId = $query->fetchColumn();
        if ($ownedPostId === false) {
            header('Location: /dashboard?error=mastodon_not_ready');
            return;
        }
        MastodonOutbox::enqueue((int)$ownedPostId);
        header('Location: /dashboard?mastodon_queued=1');
    }

    private function render(
        array $account,
        ?array $connection,
        ?string $message = null,
        ?string $instanceInput = null,
        ?string $templateInput = null,
        bool $saved = false
    ): void {
        $query = Database::connection()->prepare(
            'SELECT o.status,o.last_error,o.updated_at,p.title,p.slug
             FROM mastodon_outbox o JOIN posts p ON p.id=o.post_id
             JOIN blogs b ON b.id=p.blog_id WHERE b.user_id=? ORDER BY o.created_at DESC LIMIT 10'
        );
        $query->execute([$account['id']]);
        View::render('mastodon_settings', [
            'connection' => $connection,
            'message' => $message,
            'instanceInput' => $instanceInput,
            'templateInput' => $templateInput,
            'saved' => $saved,
            'disconnected' => ($_GET['disconnected'] ?? '') === '1',
            'outbox' => $query->fetchAll(),
        ]);
    }
}
