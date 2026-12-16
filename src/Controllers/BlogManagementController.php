<?php
declare(strict_types=1);
namespace Inklet\Controllers;

use Inklet\Core\Database;
use Inklet\Core\Security;
use Inklet\Core\View;
use Inklet\Services\BlogContext;
use Inklet\Services\MediaUploads;
use PDO;
use RuntimeException;

final class BlogManagementController {
    private function user(): array {
        if (empty($_SESSION['user_id'])) {
            header('Location: /login');
            exit;
        }
        $query = Database::connection()->prepare('SELECT * FROM users WHERE id=? AND status=?');
        $query->execute([(int)$_SESSION['user_id'], 'active']);
        $user = $query->fetch(PDO::FETCH_ASSOC);
        if (!is_array($user)) {
            session_destroy();
            header('Location: /login');
            exit;
        }
        return $user;
    }

    public function index(): void {
        $user = $this->user();
        $pdo = Database::connection();
        $blogs = BlogContext::all($pdo, (int)$user['id']);
        $activeBlog = BlogContext::current($pdo, (int)$user['id']);
        View::render('blogs', [
            'blogs' => $blogs,
            'activeBlogId' => (int)($activeBlog['id'] ?? 0),
            'blogLimit' => BlogContext::limit(),
            'error' => is_string($_GET['error'] ?? null) ? $_GET['error'] : '',
            'created' => ($_GET['created'] ?? '') === '1',
            'deleted' => ($_GET['deleted'] ?? '') === '1',
        ]);
    }

    public function create(): void {
        $user = $this->user();
        Security::verifyCsrf();
        $title = is_string($_POST['title'] ?? null) ? trim($_POST['title']) : '';
        if ($title === '' || mb_strlen($title) > 190) {
            header('Location: /settings/blogs?error=invalid_title');
            return;
        }

        $pdo = Database::connection();
        $pdo->beginTransaction();
        try {
            $lock = 'SELECT id FROM users WHERE id=?';
            if ($pdo->getAttribute(PDO::ATTR_DRIVER_NAME) === 'mysql') {
                $lock .= ' FOR UPDATE';
            }
            $pdo->prepare($lock)->execute([(int)$user['id']]);
            $count = $pdo->prepare('SELECT COUNT(*) FROM blogs WHERE user_id=?');
            $count->execute([(int)$user['id']]);
            $blogCount = (int)$count->fetchColumn();
            $limit = BlogContext::limit();
            if ($blogCount >= $limit) {
                $pdo->rollBack();
                header('Location: /settings/blogs?error=limit');
                return;
            }
            $create = $pdo->prepare(
                'INSERT INTO blogs(user_id,title,slug,created_at) VALUES(?,?,?,?)'
            );
            $create->execute([
                (int)$user['id'],
                $title,
                unique_slug($title, $pdo),
                time(),
            ]);
            $blogId = (int)$pdo->lastInsertId();
            $pdo->commit();
            BlogContext::remember((int)$user['id'], $blogId);
            header('Location: /settings/blogs?created=1');
        } catch (\Throwable $error) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            throw $error;
        }
    }

    public function select(): void {
        $user = $this->user();
        Security::verifyCsrf();
        $blogId = filter_var($_POST['blog_id'] ?? null, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
        if ($blogId === false || $blogId === null
            || BlogContext::select(Database::connection(), (int)$user['id'], (int)$blogId) === null) {
            http_response_code(404);
            echo 'Blog not found.';
            return;
        }
        $returnTo = is_string($_POST['return_to'] ?? null) ? $_POST['return_to'] : '';
        header('Location: ' . ($returnTo === 'blogs' ? '/settings/blogs' : '/dashboard'));
    }

    public function delete(string $id): void {
        $user = $this->user();
        Security::verifyCsrf();
        $blogId = filter_var($id, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
        $pdo = Database::connection();
        $query = $pdo->prepare('SELECT id,title FROM blogs WHERE id=? AND user_id=?');
        $query->execute([(int)$blogId, (int)$user['id']]);
        $blog = $query->fetch(PDO::FETCH_ASSOC);
        if (!is_array($blog)) {
            http_response_code(404);
            echo 'Blog not found.';
            return;
        }
        $password = is_string($_POST['current_password'] ?? null) ? $_POST['current_password'] : '';
        $confirmation = is_string($_POST['delete_confirmation'] ?? null)
            ? trim($_POST['delete_confirmation'])
            : '';
        if (!password_verify($password, (string)$user['password_hash'])
            || !hash_equals('DELETE', $confirmation)) {
            header('Location: /settings/blogs?error=delete_confirmation');
            return;
        }

        $pdo->beginTransaction();
        try {
            $mediaQuery = $pdo->prepare(
                'SELECT filename FROM media_assets WHERE blog_id=?
                 UNION SELECT filename FROM upload_metadata WHERE blog_id=?'
            );
            $mediaQuery->execute([(int)$blog['id'], (int)$blog['id']]);
            $filenames = array_column($mediaQuery->fetchAll(PDO::FETCH_ASSOC), 'filename');
            $delete = $pdo->prepare('DELETE FROM blogs WHERE id=? AND user_id=?');
            $delete->execute([(int)$blog['id'], (int)$user['id']]);
            if ($delete->rowCount() !== 1) {
                throw new RuntimeException('The blog could not be deleted.');
            }
            $pdo->commit();
            MediaUploads::removeStored($filenames);
        } catch (\Throwable $error) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            throw $error;
        }

        if ((int)($_SESSION['active_blog_id'] ?? 0) === (int)$blog['id']) {
            unset($_SESSION['active_blog_id'], $_SESSION['active_blog_owner_id']);
        }
        BlogContext::current($pdo, (int)$user['id']);
        header('Location: /settings/blogs?deleted=1');
    }
}
