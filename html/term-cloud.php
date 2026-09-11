<?php
declare(strict_types=1);

require_once 'utility.php';

const TITLE = 'midrange.com Search Terms';
const MIN_FONT_PX = 14;
const MAX_FONT_PX = 56;

/**
 * Data transfer object representing a rendered term in the cloud.
 */
readonly class TermCloudItem {
    private string $term;
    private int $count;
    private float $fontSize;
    private int $fontWeight;
    private string $color;

    public function __construct(
        string $term,
        int    $count,
        float  $fontSize,
        int    $fontWeight,
        string $color
    ) {
        $this->term = $term;
        $this->count = $count;
        $this->fontSize = $fontSize;
        $this->fontWeight = $fontWeight;
        $this->color = $color;
    }

    public function getTerm(): string {
        return $this->term;
    }

    public function getCount(): int {
        return $this->count;
    }

    public function getFontSize(): float {
        return $this->fontSize;
    }

    public function getFontWeight(): int {
        return $this->fontWeight;
    }

    public function getColor(): string {
        return $this->color;
    }

    public function getUrl(): string {
        return 'results.php?' . http_build_query([
                PARM_LISTNAME => LISTNAME_ALL,
                PARM_QUERY => $this->term,
            ]);
    }

    public function getTooltip(): string {
        return sprintf('%d %s', $this->count, ngettext('search', 'searches', $this->count));
    }
}

/**
 * Service responsible for loading, ranking, and styling search terms.
 */
class TermCloudService {
    /**
     * @return TermCloudItem[]
     */
    public static function loadTerms(
        string $filePath,
        int    $maxTerms,
        int    $minFontPx = MIN_FONT_PX,
        int    $maxFontPx = MAX_FONT_PX
    ): array {
        $rawTerms = self::readJsonTerms($filePath);
        if (empty($rawTerms)) {
            return [];
        }

        // 1. Keep only top N most-searched terms
        if (count($rawTerms) > $maxTerms) {
            arsort($rawTerms);
            $rawTerms = array_slice($rawTerms, 0, $maxTerms, true);
        }

        // 2. Sort alphabetically (case-insensitive, ignoring leading quotes/punctuation)
        $normalize = static fn(string $s): string => ltrim(mb_strtolower($s), "\"'“”‘’ \t");
        uksort($rawTerms, static fn(string $a, string $b): int => strcmp($normalize($a), $normalize($b)));

        // 3. Compute ranges for scaling
        $counts = array_values($rawTerms);
        $minCount = min($counts);
        $maxCount = max($counts);
        $range = $maxCount - $minCount;

        // 4. Transform into view models
        $items = [];
        foreach ($rawTerms as $term => $count) {
            $count = (int)$count;
            $items[] = new TermCloudItem(
                term: $term,
                count: $count,
                fontSize: round(self::scaleFontSize($count, $minCount, $range, $minFontPx, $maxFontPx), 1),
                fontWeight: self::scaleFontWeight($count, $minCount, $range),
                color: self::scaleColor($count, $minCount, $range)
            );
        }

        return $items;
    }

    private static function readJsonTerms(string $filePath): array {
        if (!is_file($filePath) || !is_readable($filePath)) {
            fatalError("Couldn't find or read the search term count file: $filePath");
        }

        $raw = file_get_contents($filePath);
        if ($raw === false) {
            fatalError("Failed to read search term count file: $filePath");
        }

        $terms = json_decode($raw, true);
        if (json_last_error() !== JSON_ERROR_NONE || !is_array($terms)) {
            fatalError('The search term count file is not valid JSON: ' . json_last_error_msg());
        }

        return $terms;
    }

    /**
     * Square-root scaling so high-frequency terms don't dwarf others.
     */
    private static function scaleFontSize(int $count, int $minCount, int $range, int $minFontPx, int $maxFontPx): float {
        if ($range <= 0) {
            return ($minFontPx + $maxFontPx) / 2;
        }
        $t = sqrt(($count - $minCount) / $range);
        return $minFontPx + $t * ($maxFontPx - $minFontPx);
    }

    private static function scaleFontWeight(int $count, int $minCount, int $range): int {
        if ($range <= 0) {
            return 500;
        }
        $t = ($count - $minCount) / $range;
        return 400 + (int)round($t * 300); // 400 (normal) .. 700 (bold)
    }

    /**
     * Lighter blue for low search counts, darker navy for popular terms.
     */
    private static function scaleColor(int $count, int $minCount, int $range): string {
        $t = $range > 0 ? ($count - $minCount) / $range : 0.5;
        $lightness = 58 - $t * 38; // 58% (light) down to 20% (dark)
        return "hsl(210, 70%, $lightness%)";
    }
}

// Prepare view data
$cloudTerms = TermCloudService::loadTerms(SEARCH_TERM_COUNT, MAX_CLOUD_SEARCH_TERMS);
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <title><?= TITLE ?></title>
    <?php include_once 'global-headers.php'; ?>
    <script async src="https://pagead2.googlesyndication.com/pagead/js/adsbygoogle.js?client=ca-pub-0370687112488491"
            crossorigin="anonymous"></script>
    <style>
        .term-cloud-word {
            word-break: break-word;
            overflow-wrap: anywhere;
            max-width: 100%;
            line-height: 1.2;
            text-decoration: none;
        }

        .term-cloud-word:hover,
        .term-cloud-word:focus {
            text-decoration: underline;
        }
    </style>
</head>
<body>
<div class="container">
    <div class="row">
        <h1><?= TITLE ?></h1>
        <hr/>
    </div>
    <p class="row text-secondary">
        Top <?= count($cloudTerms) ?> search terms, sorted alphabetically &middot; size shows how often each was
        searched
    </p>
    <div class="row">
        <div class="d-flex flex-wrap align-items-baseline gap-3 p-4 border rounded bg-body-tertiary">
            <?php foreach ($cloudTerms as $item): ?>
                <a class="term-cloud-word"
                   href="<?= htmlspecialchars($item->getUrl()) ?>"
                   style="font-size: <?= $item->getFontSize() ?>px; font-weight: <?= $item->getFontWeight() ?>; color: <?= $item->getColor() ?>;"
                   title="<?= htmlspecialchars($item->getTooltip()) ?>">
                    <?= htmlspecialchars($item->getTerm()) ?>
                </a>
            <?php endforeach; ?>
        </div>
    </div>
</div>
</body>
</html>
