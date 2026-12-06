<?php
declare(strict_types=1);
namespace Inklet\Services;

use Inklet\Core\App;
use Inklet\Core\Database;
use Inklet\Core\Security;
use PHPMailer\PHPMailer\Exception as MailException;
use PHPMailer\PHPMailer\PHPMailer;
use RuntimeException;

final class Mailer {
    public static function configuration(): ?array {
        return Database::connection()->query('SELECT * FROM smtp_configuration WHERE id=1')->fetch() ?: null;
    }

    public static function publicConfiguration(): array {
        $configuration = self::configuration();
        return [
            'host' => $configuration['host'] ?? '',
            'port' => $configuration['port'] ?? 587,
            'encryption' => $configuration['encryption'] ?? 'starttls',
            'username' => $configuration['username'] ?? '',
            'sender_name' => $configuration['sender_name'] ?? '',
            'sender_email' => $configuration['sender_email'] ?? '',
            'reply_to' => $configuration['reply_to'] ?? '',
            'has_password' => !empty($configuration['password_encrypted']),
            'configured' => self::isConfigured(),
        ];
    }

    public static function isConfigured(): bool {
        $configuration = self::configuration();
        return $configuration !== null
            && trim((string)$configuration['host']) !== ''
            && filter_var((string)$configuration['sender_email'], FILTER_VALIDATE_EMAIL) !== false;
    }

    public static function send(string $recipient, string $subject, string $text, string $html, string $template): void {
        $configuration = self::configuration();
        if ($configuration === null || !self::isConfigured()) {
            throw new RuntimeException('Der SMTP-Versand ist nicht eingerichtet.');
        }
        if (filter_var($recipient, FILTER_VALIDATE_EMAIL) === false
            || preg_match('/[\r\n]/', $subject) === 1
            || strlen($subject) > 200) {
            throw new RuntimeException('Ungültige E-Mail-Adresse oder Betreffzeile.');
        }

        $pdo = Database::connection();
        $recipientHash = hash_hmac('sha256', mb_strtolower($recipient), (string)App::config('key'));
        $log = $pdo->prepare(
            "INSERT INTO email_delivery_log(recipient_hash,template,status,error_code,created_at)
             VALUES(?,?,'sending',NULL,?)"
        );
        $log->execute([$recipientHash, mb_substr($template, 0, 60), time()]);
        $logId = (int)$pdo->lastInsertId();

        try {
            $mailer = new PHPMailer(true);
            $mailer->isSMTP();
            $mailer->Host = (string)$configuration['host'];
            $mailer->Port = (int)$configuration['port'];
            $mailer->SMTPAuth = (string)$configuration['username'] !== '';
            $mailer->Username = (string)$configuration['username'];
            $mailer->Password = $configuration['password_encrypted'] !== ''
                ? Security::decrypt((string)$configuration['password_encrypted'])
                : '';
            $mailer->SMTPAutoTLS = $configuration['encryption'] === 'starttls';
            $mailer->SMTPSecure = match ($configuration['encryption']) {
                'ssl' => PHPMailer::ENCRYPTION_SMTPS,
                'starttls' => PHPMailer::ENCRYPTION_STARTTLS,
                default => '',
            };
            $mailer->Timeout = 15;
            $mailer->CharSet = PHPMailer::CHARSET_UTF8;
            $mailer->Encoding = PHPMailer::ENCODING_BASE64;
            $mailer->setFrom((string)$configuration['sender_email'], (string)$configuration['sender_name']);
            if ((string)$configuration['reply_to'] !== '') {
                $mailer->addReplyTo((string)$configuration['reply_to']);
            }
            $mailer->addAddress($recipient);
            $mailer->Subject = $subject;
            $mailer->isHTML(true);
            $mailer->Body = $html;
            $mailer->AltBody = $text;
            $mailer->send();
            $update = $pdo->prepare("UPDATE email_delivery_log SET status='sent' WHERE id=?");
            $update->execute([$logId]);
        } catch (MailException | RuntimeException $error) {
            $update = $pdo->prepare("UPDATE email_delivery_log SET status='failed',error_code=? WHERE id=?");
            $update->execute([mb_substr(strtolower((new \ReflectionClass($error))->getShortName()), 0, 80), $logId]);
            error_log('Inklet SMTP delivery failed (' . get_class($error) . ').');
            throw new RuntimeException('Der E-Mail-Versand ist fehlgeschlagen.', 0, $error);
        }
    }
}
