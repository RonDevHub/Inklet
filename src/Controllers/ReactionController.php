<?php
declare(strict_types=1);
namespace Inklet\Controllers;

use Inklet\Core\App;
use Inklet\Core\Database;
use Inklet\Core\Security;
use Inklet\Services\Reactions;
use Inklet\Services\BlogEntitlements;
use Inklet\Services\BlogReach;
use Inklet\Services\BlogVisibility;
use PDO;

final class ReactionController {
    public function counts(string $postId): void {
        $this->jsonHeaders();
        if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'GET') {
            header('Allow: GET');
            $this->respond(405, ['error' => 'Request method not allowed.']);
            return;
        }

        $id = filter_var($postId, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
        if ($id === false) {
            $this->respond(404, ['error' => 'Post not found.']);
            return;
        }
        $pdo = Database::connection();
        if (!$this->postAllowsReactions($pdo, (int)$id)) {
            $this->respond(404, ['error' => 'Reactions are not available for this post.']);
            return;
        }
        if (!Reactions::consumePollRateLimit($pdo)) {
            header('Retry-After: ' . Reactions::rateLimitRetryAfter());
            $this->respond(429, ['error' => 'Reaction totals are being refreshed too often.']);
            return;
        }

        $visitorHash = Reactions::visitorHash();
        $this->respond(200, [
            'counts' => Reactions::counts($pdo, (int)$id),
            'current' => Reactions::current($pdo, (int)$id, $visitorHash),
        ]);
    }

    public function update(string $postId): void {
        $this->jsonHeaders();
        if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST' || !$this->sameOrigin()) {
            header('Allow: POST');
            $this->respond(403, ['error' => 'Request not allowed.']);
            return;
        }
        Security::verifyCsrf();

        $id = filter_var($postId, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
        if ($id === false) {
            $this->respond(404, ['error' => 'Post not found.']);
            return;
        }
        $pdo = Database::connection();
        if (!$this->postAllowsReactions($pdo, (int)$id)) {
            $this->respond(404, ['error' => 'Reactions are not available for this post.']);
            return;
        }
        if (!Reactions::consumeRateLimit($pdo)) {
            header('Retry-After: ' . Reactions::rateLimitRetryAfter());
            $this->respond(429, ['error' => 'Please wait a little before reacting again.']);
            return;
        }
        $reaction = $_POST['reaction'] ?? null;
        if (!is_string($reaction) || ($reaction !== '' && !array_key_exists($reaction, Reactions::OPTIONS))) {
            $this->respond(422, ['error' => 'Choose a reaction from the list.']);
            return;
        }

        $visitorHash = Reactions::visitorHash();
        if ($visitorHash === null) {
            $this->respond(400, ['error' => 'Reload the page before reacting.']);
            return;
        }

        if ($reaction === '') {
            $delete = $pdo->prepare('DELETE FROM post_reactions WHERE post_id=? AND visitor_hash=?');
            $delete->execute([(int)$id, $visitorHash]);
        } else {
            $now = time();
            $sql = $pdo->getAttribute(PDO::ATTR_DRIVER_NAME) === 'sqlite'
                ? 'INSERT INTO post_reactions(post_id,visitor_hash,reaction,created_at,updated_at) VALUES(?,?,?,?,?)
                   ON CONFLICT(post_id,visitor_hash) DO UPDATE SET reaction=excluded.reaction,updated_at=excluded.updated_at'
                : 'INSERT INTO post_reactions(post_id,visitor_hash,reaction,created_at,updated_at) VALUES(?,?,?,?,?)
                   ON DUPLICATE KEY UPDATE reaction=VALUES(reaction),updated_at=VALUES(updated_at)';
            $pdo->prepare($sql)->execute([(int)$id, $visitorHash, $reaction, $now, $now]);
        }

        $this->respond(200, [
            'counts' => Reactions::counts($pdo, (int)$id),
            'current' => $reaction === '' ? null : $reaction,
        ]);
    }

    private function postAllowsReactions(PDO $pdo, int $postId): bool {
        $query = $pdo->prepare(
            "SELECT p.blog_id,s.enabled,b.user_id,b.visibility,b.visibility_password_hash FROM posts p
             JOIN blogs b ON b.id=p.blog_id
             JOIN blog_reaction_settings s ON s.blog_id=p.blog_id
             WHERE p.id=? AND p.status='published' AND s.enabled=1"
        );
        $query->execute([$postId]);
        $post = $query->fetch(PDO::FETCH_ASSOC);
        return is_array($post)
            && BlogVisibility::canView($post)
            && !BlogReach::isPostRestricted($pdo, $postId, (int)$post['blog_id'])
            && BlogEntitlements::reactionsEnabled($pdo, (int)$post['blog_id'], (bool)$post['enabled']);
    }

    private function jsonHeaders(): void {
        header('Content-Type: application/json; charset=utf-8');
        header('Cache-Control: no-store');
        header('X-Content-Type-Options: nosniff');
    }

    private function sameOrigin(): bool {
        $origin = $_SERVER['HTTP_ORIGIN'] ?? '';
        if (!is_string($origin) || $origin === '') {
            return false;
        }
        $configured = parse_url((string)App::config('url'));
        $requestOrigin = parse_url($origin);
        if (!is_array($configured) || !is_array($requestOrigin)
            || !isset($configured['scheme'], $configured['host'], $requestOrigin['scheme'], $requestOrigin['host'])) {
            return false;
        }
        $configuredPort = $configured['port'] ?? (strtolower($configured['scheme']) === 'https' ? 443 : 80);
        $originPort = $requestOrigin['port'] ?? (strtolower($requestOrigin['scheme']) === 'https' ? 443 : 80);
        return strtolower((string)$configured['scheme']) === strtolower((string)$requestOrigin['scheme'])
            && strtolower((string)$configured['host']) === strtolower((string)$requestOrigin['host'])
            && (int)$configuredPort === (int)$originPort
            && !isset($requestOrigin['user'])
            && !isset($requestOrigin['pass'])
            && !isset($requestOrigin['path'])
            && !isset($requestOrigin['query'])
            && !isset($requestOrigin['fragment']);
    }

    private function respond(int $status, array $body): void {
        http_response_code($status);
        echo json_encode($body, JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR);
    }
}
