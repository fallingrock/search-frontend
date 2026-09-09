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

const TITLE = "midrange.com Search Term's";

?>
<!DOCTYPE html>
<html lang="en">
<head>
    <title><?= TITLE ?></title>
    <?php include_once 'global-headers.php'; ?>
    <!--suppress CssUnresolvedCustomProperty -->
    <style>
        .term-cloud .term {
            white-space: nowrap;
            color: var(--bs-body-color);
        }

        .term-cloud .term .count {
            font-size: 0.6em;
            font-weight: 400;
            color: var(--bs-secondary-color);
        }
    </style>
    <script async src="https://pagead2.googlesyndication.com/pagead/js/adsbygoogle.js?client=ca-pub-0370687112488491"
            crossorigin="anonymous"></script>
</head>
<body>
<div class="container">
    <h1><?= TITLE ?></h1>
    <hr/>
    <p class="text-secondary">
        <?php if ($totalTermCount > $maxTerms): ?>
            Top <?= count($terms) ?> of <?= $totalTermCount ?> terms, sorted alphabetically &middot; size shows how often each was searched
        <?php else: ?>
            <?= count($terms) ?> terms, sorted alphabetically &middot; size shows how often each was searched
        <?php endif; ?>
    </p>
    <div class="term-cloud d-flex flex-wrap align-items-baseline gap-3 p-4 border rounded bg-body-tertiary">
        <?php foreach ($terms as $term => $count):
            $size = scaleFontSize($count, $minCount, $range, $minFontPx, $maxFontPx);
            $weight = scaleFontWeight($count, $minCount, $range);
            ?>
            <span class="xterm badge xrounded-pill text-bg-info"
                  style="font-size: <?= round($size, 1) ?>px; font-weight: <?= $weight ?>;">
                <?= htmlspecialchars($term) ?>
                <span class="badge rounded-pill xcount text-bg-secondary"><?= (int)$count ?></span>
            </span>
        <?php endforeach; ?>
    </div>
</div>
</body>
</html>
