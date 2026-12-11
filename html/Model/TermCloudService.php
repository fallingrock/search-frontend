<?php

namespace Model;

/**
 * Service responsible for loading, ranking, and organizing search terms.
 */
class TermCloudService {
    /**
     * @return TermCloudItem[]
     */
    public static function loadTerms(CountFile $countFile): array {
        $rawTerms = self::readJsonTerms($countFile);
        if (empty($rawTerms)) {
            return [];
        }

        // 1. Keep only top N most-searched terms
        if (count($rawTerms) > MAX_CLOUD_SEARCH_TERMS) {
            arsort($rawTerms);
            $rawTerms = array_slice($rawTerms, 0, MAX_CLOUD_SEARCH_TERMS, true);
        }

        // 2. Sort alphabetically (case-insensitive, ignoring leading quotes/punctuation)
        $normalize = static fn(string $s): string => trim($countFile->format($s), "\"'“”‘’ \t");
        uksort($rawTerms, static fn(string $a, string $b): int => strcmp($normalize($a), $normalize($b)));

        // 3. Transform into view models
        $items = [];
        foreach ($rawTerms as $term => $count) {
            if ($count > 1) {
                $items[] = new TermCloudItem((string)$term, (int)$count, $countFile);
            }
        }

        return $items;
    }

    private static function readJsonTerms(CountFile $countFile): array {
        $raw = file_get_contents($countFile->file);
        if ($raw === false) {
            fatalError("Failed to read search term count file: $countFile->file");
        }

        $terms = json_decode($raw, true);
        if (json_last_error() !== JSON_ERROR_NONE || !is_array($terms)) {
            fatalError('The search term count file is not valid JSON: ' . json_last_error_msg());
        }

        return $terms;
    }
}
