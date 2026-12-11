<?php
declare(strict_types=1);
namespace Inklet\Core;

use PDO;

final class PostSearch {
    public static function condition(PDO $pdo, string $search): array {
        $matchCount = preg_match_all('/[\p{L}\p{N}_]+/u', mb_substr($search, 0, 100), $matches);
        if ($matchCount === false || $matchCount === 0) {
            return [' AND 0=1', []];
        }
        $terms = array_values(array_unique(array_map(
            static fn(string $term): string => mb_strtolower($term, 'UTF-8'),
            $matches[0] ?? []
        )));
        if ($terms === []) {
            return [' AND 0=1', []];
        }

        if ($pdo->getAttribute(PDO::ATTR_DRIVER_NAME) === 'sqlite') {
            $query = implode(' OR ', array_map(
                static fn(string $term): string => '"' . $term . '"*',
                $terms
            ));
            return [' AND p.id IN (SELECT rowid FROM posts_fts WHERE posts_fts MATCH ?)', [$query]];
        }

        $fullTextTerms = [];
        $shortTerms = [];
        foreach ($terms as $term) {
            $length = mb_strlen($term, 'UTF-8');
            if ($length >= 4 && $length <= 84) {
                $fullTextTerms[] = $term . '*';
            } else {
                $shortTerms[] = $term;
            }
        }

        $conditions = [];
        $params = [];
        if ($fullTextTerms !== []) {
            $conditions[] = 'MATCH(p.title,p.excerpt,p.body_markdown) AGAINST (? IN BOOLEAN MODE)';
            $params[] = implode(' ', $fullTextTerms);
        }
        foreach ($shortTerms as $term) {
            $conditions[] = "(p.title LIKE ? OR COALESCE(p.excerpt,'') LIKE ? OR p.body_markdown LIKE ?)";
            $needle = '%' . $term . '%';
            array_push($params, $needle, $needle, $needle);
        }

        return [' AND (' . implode(' AND ', $conditions) . ')', $params];
    }
}
