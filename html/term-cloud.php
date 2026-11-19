<?php
declare(strict_types=1);

require_once 'utility.php';

const TITLE = 'midrange.com Search Terms';
const MIN_FONT_PX = 20;
const MAX_FONT_PX = 60;

/**
 * Data transfer object representing a rendered term in the cloud,
 * maintaining global term boundaries statically to dynamically scale styles.
 */
class TermCloudItem {
    private static int $minCount = PHP_INT_MAX;
    private static int $maxCount = PHP_INT_MIN;
    private static int $range = 0;
    private readonly string $term;
    private readonly int $count;

    public function __construct(string $term, int $count) {
        $this->count = $count;
        $this->term = $term;

        self::$minCount = min(self::$minCount, $this->count);
        self::$maxCount = max(self::$maxCount, $this->count);
        self::$range = self::$maxCount - self::$minCount;
    }

    public function getTerm(): string {
        return htmlspecialchars($this->term);
    }

    private function getFontSize(): float {
        return round(self::scaleFontSize($this->count - 1), 1);
    }

    private function getFontWeight(): int {
        return self::scaleFontWeight($this->count - 1);
    }

    private function getColor(): string {
        return self::scaleColor($this->count - 1);
    }

    public function getStyle(): string {
        return "font-size:{$this->getFontSize()}px; font-weight:{$this->getFontWeight()}; color: {$this->getColor()};";
    }

    public function getLink(): string {
        $query = http_build_query([
                                      PARM_LISTNAME => LISTNAME_ALL,
                                      PARM_QUERY => $this->term,
                                      PARM_SOURCE => ClickSource::CLOUD->value,
                                  ]);

        return "results.php?$query";
    }

    public function getTooltip(): string {
        $searchTerm = ngettext('search', 'searches', $this->count);

        return "$this->count $searchTerm";
    }

    /**
     * Square-root scaling so high-frequency terms don't dwarf others.
     */
    private static function scaleFontSize(int $count): float {
        if (self::$range <= 0) {
            return (MIN_FONT_PX + MAX_FONT_PX) / 2;
        }

        $weight = log($count) / log(self::$maxCount);
//        $weight = sqrt($count) / sqrt(self::$maxCount);
        $size = MIN_FONT_PX + ((MAX_FONT_PX - MIN_FONT_PX) * $weight);

        return round($size, 1);
    }

    private static function scaleFontWeight(int $count): int {
        if (self::$range <= 0) {
            return 500;
        }
        $t = ($count - self::$minCount) / self::$range;
        return 400 + (int)round($t * 300); // 400 (normal) .. 700 (bold)
    }

    /**
     * Lighter blue for low search counts, darker navy for popular terms.
     */
    private static function scaleColor(int $count): string {
        $t = self::$range > 0 ? ($count - self::$minCount) / self::$range : 0.5;
        $lightness = 58 - $t * 38; // 58% (light) down to 20% (dark)
        return "hsl(210, 70%, $lightness%)";
    }
}

/**
 * Service responsible for loading, ranking, and organizing search terms.
 */
class TermCloudService {
    /**
     * @return TermCloudItem[]
     */
    public static function loadTerms(): array {
        $rawTerms = self::readJsonTerms();
        if (empty($rawTerms)) {
            return [];
        }

        // 1. Keep only top N most-searched terms
        if (count($rawTerms) > MAX_CLOUD_SEARCH_TERMS) {
            arsort($rawTerms);
            $rawTerms = array_slice($rawTerms, 0, MAX_CLOUD_SEARCH_TERMS, true);
        }

        // 2. Sort alphabetically (case-insensitive, ignoring leading quotes/punctuation)
        $normalize = static fn(string $s): string => ltrim(mb_strtolower($s), "\"'“”‘’ \t");
        uksort($rawTerms, static fn(string $a, string $b): int => strcmp($normalize($a), $normalize($b)));

        // 3. Transform into view models
        $items = [];
        foreach ($rawTerms as $term => $count) {
            if ($count > 1) {
                $items[] = new TermCloudItem((string)$term, (int)$count);
            }
        }

        return $items;
    }

    private static function readJsonTerms(): array {
        $raw = file_get_contents(SEARCH_TERM_COUNT);
        if ($raw === false) {
            fatalError("Failed to read search term count file: " . SEARCH_TERM_COUNT);
        }

        $terms = json_decode($raw, true);
        if (json_last_error() !== JSON_ERROR_NONE || !is_array($terms)) {
            fatalError('The search term count file is not valid JSON: ' . json_last_error_msg());
        }

        return $terms;
    }
}

$lastUpdated = date("Y-m-d H:i:s", filemtime(SEARCH_TERM_COUNT));

// Prepare view data
$cloudTerms = TermCloudService::loadTerms();

$cache_duration = 3600; // 1 hour
$ts = gmdate('D, d M Y H:i:s', time() + $cache_duration) . ' GMT';

header("Expires: $ts");
header('Pragma: cache');
header("Cache-Control: max-age=$cache_duration, public");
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
<header class="container">
    <div class="row">
        <h1><?= TITLE ?></h1>
        <hr/>
    </div>
    <div class="row">
        <p class="text-secondary">
            Top <?= count($cloudTerms) ?> search terms, sorted alphabetically &middot; size shows how often each was
            searched
            <i id='help-button'
               class='bi bi-question-circle'
               data-bs-toggle='modal'
               data-bs-target='#helpButtonModal'
               title='Term Cloud Help'></i>
        </p>
    </div>
    <div class='modal fade' id='helpButtonModal' tabindex='-1' aria-labelledby='helpButtonModalLabel'
         aria-hidden='true'>
        <div class='modal-dialog'>
            <div class='modal-content'>
                <div class='modal-header'>
                    <h1 class='modal-title fs-5' id='helpButtonModalLabel'>Search Term Cloud Help</h1>
                    <button type='button' class='btn-close' data-bs-dismiss='modal'
                            aria-label='Close'></button>
                </div>
                <div class='modal-body' id='help-content-body'>
                    <p><i class="bi bi-info-circle"></i>&nbsp;This page shows the top search terms, sorted
                        alphabetically. The size of the term shows
                        how often
                        it was searched. Only terms with more than one search are included.</p>
                    <p><i class="bi bi-search"></i>&nbsp;When searching, each term is recorded individually except when
                        the
                        term is quoted, in which case the quoted text is considered the search term.</p>
                    <p><i class='bi bi-cursor'></i>&nbsp;Hover over a search term to see how many times it was searched
                        .</p>
                    <p><i class='bi bi-search'></i>&nbsp;Click on a term to search for it.</p>
                    <p><i class='bi bi-envelope'></i>&nbsp;If you have questions or comments about this page, please
                        contact
                        david (at) midrange.com.</p>
                </div>
            </div>
        </div>
    </div>

</header>
<div class="container">
    <div class="d-flex flex-wrap align-items-baseline gap-3 p-4 border rounded bg-body-tertiary">
        <?php foreach ($cloudTerms as $item): ?>
            <a class="term-cloud-word link-underline link-underline-opacity-0 link-underline-opacity-75-hover"
               href="<?= $item->getLink() ?>"
               style="<?= $item->getStyle() ?>;"
               title="<?= $item->getTooltip() ?>"
               data-bs-toggle='tooltip'><?= $item->getTerm() ?></a>
        <?php endforeach; ?>
    </div>
</div>
<footer class="container">
    <p class="text-secondary">Last updated: <?= $lastUpdated ?></p>
</footer>
<!--suppress JSUnresolvedReference -->
<script>
    const tooltipProps = {
        placement: 'auto',
        delay: {'show': 500, 'hide': 100}
    };
    const tooltipTriggerList = document.querySelectorAll('[data-bs-toggle="tooltip"]');
    [...tooltipTriggerList].map(tooltipTriggerEl => new bootstrap.Tooltip(tooltipTriggerEl, tooltipProps));
</script>
</body>
</html>
