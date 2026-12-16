<?php
declare(strict_types=1);
namespace Inklet\Services;

use Inklet\Core\App;
use Inklet\Core\Database;
use Inklet\Core\Security;
use PDO;
use PDOException;

final class EmailChange {
    public static function pendingForUser(PDO $pdo, int $userId): ?string {
        $query = $pdo->prepare(
            'SELECT pending_email FROM email_change_tokens WHERE user_id=? AND expires_at>=?'
        );
        $query->execute([$userId, time()]);
        $email = $query->fetchColumn();
        return is_string($email) ? $email : null;
    }

    public static function detailsForToken(string $token): ?array {
        if (preg_match('/^[a-f0-9]{64}$/', $token) !== 1) {
            return null;
        }
        $query = Database::connection()->prepare(
            'SELECT pending_email FROM email_change_tokens WHERE token_hash=? AND expires_at>=?'
        );
        $query->execute([hash('sha256', $token), time()]);
        $email = $query->fetchColumn();
        return is_string($email) ? ['email' => $email] : null;
    }

    public static function queue(PDO $pdo, int $userId, string $email): string {
        $pdo->prepare('DELETE FROM email_change_tokens WHERE expires_at<?')->execute([time()]);
        $existing = $pdo->prepare('SELECT id FROM users WHERE email=? AND id<>? LIMIT 1');
        $existing->execute([$email, $userId]);
        if ($existing->fetchColumn() !== false) {
            throw new \InvalidArgumentException('That email address is already in use.');
        }
        $pending = $pdo->prepare(
            'SELECT user_id FROM email_change_tokens WHERE pending_email=? AND user_id<>? LIMIT 1'
        );
        $pending->execute([$email, $userId]);
        if ($pending->fetchColumn() !== false) {
            throw new \InvalidArgumentException('That email address is already awaiting confirmation.');
        }

        $token = bin2hex(random_bytes(32));
        $values = [mb_strtolower($email), hash('sha256', $token), time() + 86400, time(), $userId];
        $update = $pdo->prepare(
            'UPDATE email_change_tokens SET pending_email=?,token_hash=?,expires_at=?,created_at=? WHERE user_id=?'
        );
        try {
            $update->execute($values);
            if ($update->rowCount() === 0) {
                $insert = $pdo->prepare(
                    'INSERT INTO email_change_tokens(pending_email,token_hash,expires_at,created_at,user_id) VALUES(?,?,?,?,?)'
                );
                $insert->execute($values);
            }
        } catch (PDOException $error) {
            if (in_array((string)$error->getCode(), ['23000', '23505'], true)) {
                throw new \InvalidArgumentException('That email address is already awaiting confirmation.', 0, $error);
            }
            throw $error;
        }
        return $token;
    }

    public static function send(string $email, string $token): void {
        $url = rtrim((string)App::config('url'), '/') . '/confirm-email-change?token=' . rawurlencode($token);
        $escapedUrl = Security::e($url);
        Mailer::send(
            $email,
            'Confirm your new Inklet email address',
            "Confirm this email address within 24 hours to change your Inklet account email:\n$url\n",
            '<p>Confirm this email address within 24 hours to change your Inklet account email.</p>'
                . '<p><a href="' . $escapedUrl . '">Confirm new email address</a></p>',
            'email_change_confirmation'
        );
    }

    public static function confirm(string $token): string {
        if (preg_match('/^[a-f0-9]{64}$/', $token) !== 1) {
            return 'invalid';
        }
        $pdo = Database::connection();
        $pdo->beginTransaction();
        try {
            $sql = 'SELECT user_id,pending_email FROM email_change_tokens WHERE token_hash=? AND expires_at>=?';
            if ($pdo->getAttribute(PDO::ATTR_DRIVER_NAME) === 'mysql') {
                $sql .= ' FOR UPDATE';
            }
            $query = $pdo->prepare($sql);
            $query->execute([hash('sha256', $token), time()]);
            $change = $query->fetch(PDO::FETCH_ASSOC);
            if (!is_array($change)) {
                $pdo->rollBack();
                return 'invalid';
            }

            $duplicate = $pdo->prepare('SELECT id FROM users WHERE email=? AND id<>? LIMIT 1');
            $duplicate->execute([(string)$change['pending_email'], (int)$change['user_id']]);
            if ($duplicate->fetchColumn() !== false) {
                $pdo->prepare('DELETE FROM email_change_tokens WHERE user_id=?')->execute([(int)$change['user_id']]);
                $pdo->commit();
                return 'unavailable';
            }

            $update = $pdo->prepare('UPDATE users SET email=? WHERE id=?');
            $update->execute([(string)$change['pending_email'], (int)$change['user_id']]);
            $pdo->prepare('DELETE FROM email_change_tokens WHERE user_id=?')->execute([(int)$change['user_id']]);
            $pdo->prepare('DELETE FROM password_reset_tokens WHERE user_id=?')->execute([(int)$change['user_id']]);
            $pdo->commit();
            return 'confirmed';
        } catch (PDOException $error) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            if (in_array((string)$error->getCode(), ['23000', '23505'], true)) {
                return 'unavailable';
            }
            throw $error;
        } catch (\Throwable $error) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            throw $error;
        }
    }
}
