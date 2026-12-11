<?php
declare(strict_types=1);
namespace Inklet\Services;

use Inklet\Core\Markdown;
use PDO;
use RuntimeException;

final class WritingActivity {
    public static function trackingStartDate(PDO $pdo, \DateTimeZone $timezone): string {
        $driver = $pdo->getAttribute(PDO::ATTR_DRIVER_NAME);
        $migration = '018_writing_totals.' . ($driver === 'sqlite' ? 'sqlite' : 'mysql') . '.sql';
        $query = $pdo->prepare('SELECT applied_at FROM schema_migrations WHERE version=?');
        $query->execute([$migration]);
        $appliedAt = $query->fetchColumn();
        if ($appliedAt === false) {
            throw new RuntimeException('Writing activity migration timestamp is missing.');
        }
        return (new \DateTimeImmutable('@' . (int)$appliedAt))
            ->setTimezone($timezone)
            ->format('Y-m-d');
    }

    public static function publishedWordCount(PDO $pdo, int $blogId): int {
        $query = $pdo->prepare(
            "SELECT title,body_markdown FROM posts WHERE blog_id=? AND status='published'"
        );
        $query->execute([$blogId]);
        $words = 0;
        foreach ($query->fetchAll() as $post) {
            $words += Markdown::wordCount(Markdown::postBody($post));
        }
        return $words;
    }

    public static function ensureDailyBaseline(PDO $pdo, int $blogId, string $date, int $publishedWords): int {
        if ($pdo->getAttribute(PDO::ATTR_DRIVER_NAME) === 'sqlite') {
            $insert = $pdo->prepare(
                'INSERT INTO writing_daily_totals(blog_id,activity_date,starting_words,words_written)
                 VALUES(?,?,?,0) ON CONFLICT(blog_id,activity_date) DO NOTHING'
            );
        } else {
            $insert = $pdo->prepare(
                'INSERT IGNORE INTO writing_daily_totals(blog_id,activity_date,starting_words,words_written)
                 VALUES(?,?,?,0)'
            );
        }
        $insert->execute([$blogId, $date, $publishedWords]);
        $query = $pdo->prepare(
            'SELECT starting_words FROM writing_daily_totals WHERE blog_id=? AND activity_date=?'
        );
        $query->execute([$blogId, $date]);
        $startingWords = $query->fetchColumn();
        if ($startingWords === false) {
            throw new RuntimeException('Unable to initialize the daily writing baseline.');
        }
        return (int)$startingWords;
    }

    public static function recordPublishedWords(PDO $pdo, int $blogId, string $date, int $publishedWords): int {
        $startingWords = self::ensureDailyBaseline($pdo, $blogId, $date, $publishedWords);
        $wordsWritten = max(0, $publishedWords - $startingWords);
        $update = $pdo->prepare(
            'UPDATE writing_daily_totals SET words_written=? WHERE blog_id=? AND activity_date=?'
        );
        $update->execute([$wordsWritten, $blogId, $date]);
        return $wordsWritten;
    }

    public static function addHistoricalWords(PDO $pdo, int $blogId, string $date, int $words): void {
        if ($words <= 0) {
            return;
        }
        if ($pdo->getAttribute(PDO::ATTR_DRIVER_NAME) === 'sqlite') {
            $query = $pdo->prepare(
                'INSERT INTO writing_daily_totals(blog_id,activity_date,starting_words,words_written)
                 VALUES(?,?,0,?) ON CONFLICT(blog_id,activity_date)
                 DO UPDATE SET words_written=words_written+excluded.words_written'
            );
        } else {
            $query = $pdo->prepare(
                'INSERT INTO writing_daily_totals(blog_id,activity_date,starting_words,words_written)
                 VALUES(?,?,0,?) ON DUPLICATE KEY UPDATE words_written=words_written+VALUES(words_written)'
            );
        }
        $query->execute([$blogId, $date, $words]);
    }
}
