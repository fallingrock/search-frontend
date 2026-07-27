<?php

require_once 'utility.php';

const HITS_PER_PAGE = 20;

$scriptName = (string)$_SERVER['SCRIPT_NAME'];
$const = 'constant';

$query = (string)filter_input(INPUT_GET, PARM_QUERY);
$selectedLists = filter_input(INPUT_GET, PARM_LISTS, FILTER_SANITIZE_FULL_SPECIAL_CHARS, FILTER_REQUIRE_ARRAY) ?: [];
$selectedYears = filter_input(INPUT_GET, PARM_YEARS, FILTER_VALIDATE_INT, FILTER_REQUIRE_ARRAY) ?: [];
$selectedYears = array_values(array_filter($selectedYears, fn($year) => is_int($year)));
$page = (int)max(filter_input(INPUT_GET, PARM_PAGE, FILTER_VALIDATE_INT), 1);
$fromPager = (bool)filter_input(INPUT_GET, PARM_FROM_PAGER, FILTER_VALIDATE_BOOLEAN);

require_once 'vendor/autoload.php';

use Meilisearch\Client;
use PH7\JustHttp\StatusCode;

loadEnvironment();

$meilisearch_key = (string)$_ENV['MEILISEARCH_KEY'];
$meilisearch_url = (string)$_ENV['MEILISEARCH_URL'];
$baseurl = (string)$_ENV['BASE_URL'];

// facet options come from the configured list of valid lists (minus the "all" pseudo-list) and a fixed year range
$allLists = array_values(array_diff(explode(",", (string)$_ENV['VALID_LISTS']), ['all']));
sort($allLists);
$allYears = range((int)idate('Y'), LAST_YEAR);

// only keep selections that are actually valid facet values
$selectedLists = array_values(array_intersect($selectedLists, $allLists));
$selectedYears = array_values(array_intersect($selectedYears, $allYears));

$msClient = new Client($meilisearch_url, $meilisearch_key);

if (!$msClient->isHealthy()) {
    http_response_code(StatusCode::SERVICE_UNAVAILABLE);
    ?>
    <h1><?= StatusCode::SERVICE_UNAVAILABLE ?> Service Unavailable</h1>
    <p>The search engine is temporarily unavailable, please try again later.</p>
    <p>If this continues, please contact david (at) midrange.com.</p>
    <?php
    exit;
}

$listname = 'supersearch';
logSearch();

$dateFormatter = getDateFormatter();

$index = $msClient->index('lists');

$filterParts = array_filter([
        $selectedLists ? '(' . implode(' OR ', array_map(fn($list) => "{$const('FIELD_LISTNAME')} = $list", $selectedLists)) . ')' : null,
        $selectedYears ? '(' . implode(' OR ', array_map(fn($year) => "{$const('FIELD_YEAR')} = $year", $selectedYears)) . ')' : null,
]);

$searchParams = getCommonSearchParms();
$searchParams[MS_PAGE] = $page;
$searchParams[MS_SORT] = ["{$const('FIELD_DATETIME')}:{$const('SORTED_DESC')}"];
$searchParams[MS_FILTER] = implode(' AND ', $filterParts);
$searchParams[MS_FACETS] = [FIELD_LISTNAME, FIELD_YEAR];
$searchParams[MS_HITS_PER_PAGE] = HITS_PER_PAGE;

$search_results = $index->search($query, $searchParams);

$totalPages = (int)$search_results->getTotalPages();
$currentPage = (int)$search_results->getPage();
$facetDistribution = $search_results->getFacetDistribution();
$listCounts = $facetDistribution[FIELD_LISTNAME] ?? [];
$yearCounts = $facetDistribution[FIELD_YEAR] ?? [];

$urlParms = [
        PARM_QUERY => $query,
        PARM_LISTS => $selectedLists,
        PARM_YEARS => $selectedYears,
        PARM_FROM_PAGER => true,
];
$urlPattern = "$scriptName?{$const('PARM_PAGE')}={page}&" . http_build_query($urlParms);

// size the facet boxes to fit the single longest label across both lists and years, so both boxes share one width
$listLabels = array_map(fn($list) => $list . ' (' . ($listCounts[$list] ?? 0) . ')', $allLists);
$yearLabels = array_map(fn($year) => $year . ' (' . ($yearCounts[(string)$year] ?? 0) . ')', $allYears);
$longestLabelChars = max(array_map('strlen', array_merge($listLabels, $yearLabels)));
$facetBoxWidth = "calc({$longestLabelChars}ch + 3.5rem)";

?>
<!DOCTYPE html>
<html lang="en">
<head>
    <title>Super Search &mdash; midrange.com archive</title>

    <?php include_once 'global-headers.php'; ?>

    <style>
        #facet-sidebar {
            max-height: calc(100vh - 1rem);
            overflow-y: auto;
            position: sticky;
            top: 0.5rem;
        }

        .facet-list {
            max-height: 300px;
            overflow-y: auto;
        }

        .facet-count {
            color: #6c757d;
        }

        .facet-toggle {
            cursor: pointer;
        }

        .facet-toggle .bi-chevron-up {
            transition: transform 0.2s ease;
        }

        .facet-toggle.collapsed .bi-chevron-up {
            transform: rotate(180deg);
        }
    </style>
</head>
<body>
<header class="text-center py-3">
    <h1>midrange.com super search <sup class="fs-6 text-muted badge bg-info"
                                       title="This function is in active development. It may break at any moment.">Beta</sup>
    </h1>
</header>
<div class="container-fluid">
    <form action="<?= $scriptName ?>" method="get" id="search-form">
        <input type="hidden" name="page" value="1">
        <div class="row justify-content-center">
            <div class="col-auto" style="min-width: 320px;">
                <div class="input-group">
                    <div class="col-auto d-none d-lg-inline">
                        <label for="search-input" class="col-form-label"></label>
                    </div>
                    <input id="search-input" class="form-control" type="search" name="query"
                           value="<?= htmlspecialchars($query) ?>"
                           placeholder="Search all lists&hellip;" autocomplete="off" required>
                    <button class="btn btn-primary btn-block" type="submit">
                        <i class="bi bi-search"></i>&nbsp;<span
                                class="d-none d-lg-inline">&nbsp;Search</span>
                    </button>
                    &nbsp;
                    <i id="help-button" class="align-middle bi bi-question-circle" data-bs-toggle="modal"
                       data-bs-target="#helpButtonModal" title="Search Help"></i>
                </div>
                <div class="modal fade" id="helpButtonModal" tabindex="-1" aria-labelledby="helpButtonModalLabel"
                     aria-hidden="true">
                    <div class="modal-dialog">
                        <div class="modal-content">
                            <div class="modal-header">
                                <h1 class="modal-title fs-5" id="helpButtonModalLabel">Search Help</h1>
                                <button type="button" class="btn-close" data-bs-dismiss="modal"
                                        aria-label="Close"></button>
                            </div>
                            <div class="modal-body">
                                <?php include_once 'help-content.php' ?>
                            </div>
                        </div>
                    </div>
                </div>

            </div>
        </div>

        <div class="row mt-3">
            <div class="col-12 col-md-auto text-start" id="facet-sidebar">
                <div class="card mb-3" style="width: <?= $facetBoxWidth ?>; max-width: 100%;">
                    <div class="card-header p-0">
                        <a href="#lists-collapse"
                           class="facet-toggle d-flex justify-content-between align-items-center text-decoration-none text-body p-2"
                           data-bs-toggle="collapse" role="button" aria-expanded="true"
                           aria-controls="lists-collapse">
                            Lists <i class="bi bi-chevron-up"></i>
                        </a>
                    </div>
                    <div class="collapse show" id="lists-collapse">
                        <div class="card-body facet-list">
                            <?php foreach ($allLists as $list): ?>
                                <div class="form-check">
                                    <input class="form-check-input facet-checkbox" type="checkbox"
                                           name="lists[]"
                                           value="<?= htmlspecialchars($list) ?>"
                                           id="list-<?= htmlspecialchars($list) ?>"
                                            <?= in_array($list, $selectedLists, true) ? 'checked' : '' ?>>
                                    <label class="form-check-label" for="list-<?= htmlspecialchars($list) ?>">
                                        <?= htmlspecialchars($list) ?>
                                        <span class="facet-count">(<?= (int)($listCounts[$list] ?? 0) ?>)</span>
                                    </label>
                                </div>
                            <?php endforeach; ?>
                        </div>
                    </div>
                </div>
                <div class="card mb-3" style="width: <?= $facetBoxWidth ?>; max-width: 100%;">
                    <div class="card-header p-0">
                        <a href="#years-collapse"
                           class="facet-toggle d-flex justify-content-between align-items-center text-decoration-none text-body p-2"
                           data-bs-toggle="collapse" role="button" aria-expanded="true"
                           aria-controls="years-collapse">
                            Years <i class="bi bi-chevron-up"></i>
                        </a>
                    </div>
                    <div class="collapse show" id="years-collapse">
                        <div class="card-body facet-list">
                            <?php foreach ($allYears as $year): ?>
                                <div class="form-check">
                                    <input class="form-check-input facet-checkbox" type="checkbox"
                                           name="years[]"
                                           value="<?= $year ?>" id="year-<?= $year ?>"
                                            <?= in_array($year, $selectedYears, true) ? 'checked' : '' ?>>
                                    <label class="form-check-label" for="year-<?= $year ?>">
                                        <?= $year ?>
                                        <span class="facet-count">(<?= (int)($yearCounts[(string)$year] ?? 0) ?>)</span>
                                    </label>
                                </div>
                            <?php endforeach; ?>
                        </div>
                    </div>
                </div>
            </div>

            <div class="col-12 col-md-9 text-start">
                <?php if ($totalPages == 0): ?>
                    <strong>No results found</strong>
                <?php else: ?>
                    <ul>
                        <?php foreach ($search_results->getHits() as $hit) {
                            renderSearchResult($hit);
                        } ?>
                    </ul>
                    <div class="text-center">
                        <?= renderPagination($currentPage, $totalPages, MAX_LINKS_ON_PAGER, $urlPattern) ?>
                    </div>
                    <p class="fs-6 fw-lighter text-center">
                        <em>Processing time: <?= $search_results->getProcessingTimeMs() ?> ms</em>
                    </p>
                <?php endif; ?>
            </div>
        </div>
    </form>
</div>
<script>
    $(() => {
        // re-run the search as soon as a facet checkbox changes, resetting back to page 1
        $('.facet-checkbox').on('change', () => {
            $('#search-form input[name="page"]').val(1);
            $('#search-form').trigger('submit');
        });
    });
</script>
</body>
</html>
