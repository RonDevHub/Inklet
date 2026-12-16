<?php
declare(strict_types=1);
namespace Inklet\Controllers;

use Inklet\Core\Database;
use Inklet\Core\Security;
use Inklet\Core\View;
use Inklet\Services\BlogContext;
use Inklet\Services\PostTransfer;
use PDOException;
use RuntimeException;

final class PostTransferController {
    private function blogId(): int {
        if (empty($_SESSION['user_id'])) {
            header('Location: /login');
            exit;
        }
        $pdo = Database::connection();
        $userQuery = $pdo->prepare("SELECT id FROM users WHERE id=? AND status='active'");
        $userQuery->execute([(int)$_SESSION['user_id']]);
        if ($userQuery->fetchColumn() === false) {
            http_response_code(403);
            exit('No active account exists.');
        }
        $blog = BlogContext::current($pdo, (int)$_SESSION['user_id']);
        if ($blog === null) {
            http_response_code(403);
            exit('No active account with a blog exists.');
        }
        return (int)$blog['id'];
    }

    public function index(): void {
        $this->blogId();
        View::render('post_transfer', []);
    }

    public function export(): void {
        $blogId = $this->blogId();
        try {
            $json = PostTransfer::export(Database::connection(), $blogId);
        } catch (PDOException $error) {
            throw $error;
        } catch (RuntimeException $error) {
            http_response_code(400);
            View::render('post_transfer', ['error' => $error->getMessage()]);
            return;
        }
        header('Content-Type: application/json; charset=utf-8');
        header('Content-Disposition: attachment; filename="inklet-contributions-' . gmdate('Y-m-d') . '.json"');
        header('Cache-Control: private, no-store');
        header('X-Content-Type-Options: nosniff');
        echo $json;
    }

    public function import(): void {
        $blogId = $this->blogId();
        Security::verifyCsrf();
        $file = $_FILES['file'] ?? null;
        if (!is_array($file) || (int)($file['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_OK
            || !is_string($file['tmp_name'] ?? null) || !is_uploaded_file($file['tmp_name'])) {
            http_response_code(400);
            View::render('post_transfer', ['error' => 'The upload failed. Check the file size and PHP upload limits.']);
            return;
        }
        $format = is_string($_POST['format'] ?? null) ? $_POST['format'] : '';
        try {
            $result = PostTransfer::import(Database::connection(), $blogId, $file['tmp_name'], $format);
            View::render('post_transfer', ['result' => $result]);
        } catch (PDOException $error) {
            throw $error;
        } catch (RuntimeException $error) {
            http_response_code(400);
            View::render('post_transfer', ['error' => $error->getMessage()]);
        }
    }
}
