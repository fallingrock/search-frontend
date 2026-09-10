<?php

require_once 'utility.php';

$jsonFile = SEARCH_TERM_COUNT;

$minFontPx = 14;   // font size for the least-searched term
$maxFontPx = 56;   // font size for the most-searched term

if (!is_file($jsonFile) || !is_readable($jsonFile)) {
    fatalError("Couldn't find or read the search term count file: $jsonFile");
}

$raw = file_get_contents($jsonFile);
$terms = json_decode($raw, true);

if (json_last_error() !== JSON_ERROR_NONE || !is_array($terms)) {
    fatalError('The search term count file is not valid JSON: ' . json_last_error_msg());
}

$maxTerms = MAX_CLOUD_SEARCH_TERMS;
$totalTermCount = count($terms);

if ($totalTermCount > $maxTerms) {
    // Keep only the most-searched terms, then fall through to the
    // alphabetical sort below for display order.
    arsort($terms);
    $terms = array_slice($terms, 0, $maxTerms, true);
}

// Alphabetical order, case-insensitive, ignoring leading punctuation/quotes.
uksort($terms, function ($a, $b) {
    $normalize = fn($s) => ltrim(mb_strtolower($s), "\"'“”‘’ \t");
    return strcmp($normalize($a), $normalize($b));
});

$counts = array_values($terms);
$minCount = $counts ? min($counts) : 0;
$maxCount = $counts ? max($counts) : 0;
$range = $maxCount - $minCount;

/**
 * Square-root scaling so a handful of very popular terms don't completely
 * dwarf everything else.
 */
function scaleFontSize(int $count, int $minCount, int $range, int $minFontPx, int $maxFontPx): float {
    if ($range <= 0) {
        return ($minFontPx + $maxFontPx) / 2;
    }

    $t = sqrt(($count - $minCount) / $range);
    return $minFontPx + $t * ($maxFontPx - $minFontPx);
}

function scaleFontWeight(int $count, int $minCount, int $range): int {
    if ($range <= 0) {
        return 500;
    }

    $t = ($count - $minCount) / $range;
    return 400 + (int)round($t * 300); // 400 (normal) .. 700 (bold)
}

/**
 * Lighter blue for rarely-searched terms, darker navy for popular ones, so
 * color reinforces size/weight instead of every term looking identical.
 */
function scaleColor(int $count, int $minCount, int $range): string {
    $t = $range > 0 ? ($count - $minCount) / $range : 0.5;
    $lightness = 58 - $t * 38; // 58% (light) down to 20% (dark)
    return "hsl(210, 70%, {$lightness}%)";
}

const TITLE = "midrange.com Search Term's";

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
        Top <?= count($terms) ?> terms, sorted alphabetically &middot; size shows how often each was searched
    </p>
    <div class="row">
        <div class="d-flex flex-wrap align-items-baseline gap-3 p-4 border rounded bg-body-tertiary">
            <?php
            foreach ($terms as $term => $count) {
                $size = scaleFontSize($count, $minCount, $range, $minFontPx, $maxFontPx);
                $weight = scaleFontWeight($count, $minCount, $range);
                $color = scaleColor($count, $minCount, $range);
                $searchLabel = ngettext('search', 'searches', $count);
                $urlParms = http_build_query([
                    PARM_LISTNAME => 'all',
                    PARM_QUERY => $term,
                ]);
                ?>
                <a class="term-cloud-word"
                   href="results.php?<?= $urlParms ?>"
                   style="font-size: <?= round($size, 1) ?>px; font-weight: <?= $weight ?>; color: <?= $color ?>;"
                   title="<?= (int)$count ?> <?= $searchLabel ?>"><?= htmlspecialchars($term) ?></a>
                <?php
            }
            ?>
        </div>
    </div>
</div>
</body>
</html>
