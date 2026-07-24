<?php
if (!isset($_GET['query']) || !isset($_GET['listname'])) {
    fatalError("Invalid parameters");
}

const MAX_LINKS_ON_PAGER = 10;
const LAST_YEAR = 1997;
const SORTED_ASC = 'asc';
const SORTED_DESC = 'desc';

$scriptName = (string)$_SERVER['SCRIPT_NAME'];

$query = (string)filter_input(INPUT_GET, 'query');
$listname = (string)filter_input(INPUT_GET, 'listname', FILTER_SANITIZE_FULL_SPECIAL_CHARS);
$page = (int)max(filter_input(INPUT_GET, 'page', FILTER_VALIDATE_INT), 1);
$fromPager = (bool)filter_input(INPUT_GET, 'fromPager', FILTER_VALIDATE_BOOLEAN);
$infiniteScroll = (bool)filter_input(INPUT_GET, 'infiniteScroll', FILTER_VALIDATE_BOOLEAN);
$dateLimit = (int)filter_input(INPUT_GET, 'dateLimit', FILTER_VALIDATE_INT) ?: LAST_YEAR;
$dateSort = filter_input(INPUT_GET, 'dateSort', FILTER_SANITIZE_FULL_SPECIAL_CHARS);
$dateSort = in_array($dateSort, [SORTED_ASC, SORTED_DESC], true) ? $dateSort : SORTED_DESC;
$showAdvanced = (bool)filter_input(INPUT_GET, 'showAdvanced', FILTER_VALIDATE_BOOLEAN);
$requireAll = filter_input(INPUT_GET, 'requireAll', FILTER_VALIDATE_BOOLEAN) ?: true;

// if we're doing infinite scroll, we want to show more results per page that can logically fit on the screen.
$hitsPerPage = $infiniteScroll ? 40 : 20;

require_once 'vendor/autoload.php';

use Meilisearch\Client;
use PH7\JustHttp\StatusCode;

require_once 'utility.php';

loadEnvironment();

$meilisearch_key = (string)$_ENV['MEILISEARCH_KEY'];
$meilisearch_url = (string)$_ENV['MEILISEARCH_URL'];

// make sure the listname is valid
$validLists = explode(",", (string)$_ENV['VALID_LISTS']);

if (!in_array($listname, $validLists)) {
    fatalError("Invalid listname: $listname");
}

$baseurl = (string)$_ENV['BASE_URL'];

$allLists = ($listname == "all");

$listTitle = (!$allLists ? strtoupper($listname) : '') . " ";

$msClient = new Client($meilisearch_url, $meilisearch_key);

if (!$msClient->isHealthy()) {
    logSearch("Meilisearch at $meilisearch_url not healthy");
    http_response_code(StatusCode::SERVICE_UNAVAILABLE);
    ?>
    <h1><?= StatusCode::SERVICE_UNAVAILABLE ?> Service Unavalable</h1>
    <p>The search engine is temporarily unavailable, please try again later.</p>
    <p>If this continues, please contact david (at) midrange.com.</p>
    <?php

    exit;
}

logSearch();

$dateFormatter = getDateFormatter();

?>
<!DOCTYPE html>
<html lang="en">
<head>
    <title><?= $listTitle ?>List Search</title>
    <?php include_once 'global-headers.php'; ?>
    <script src="https://cdn.jsdelivr.net/npm/infinite-scroll@5.0.0/dist/infinite-scroll.pkgd.min.js"></script>

    <!--suppress CssUnusedSymbol -->
    <style>
        .disabled:hover {
            cursor: not-allowed;
        }

        #scrollup {
            width: 50px;
            height: 50px;
            position: fixed;
            bottom: 10px;
            right: 10px;
            display: none;
        }

        #returnToList {
            width: 50px;
            height: 50px;
            position: fixed;
            bottom: 10px;
            left: 10px;
            display: none;
        }

        html {
            scrollbar-gutter: stable;
        }
    </style>
</head>
<body>
<header>
    <div class="container text-center">
        <div class="row justify-content-center">
            <div class="col-auto">
                <h1>midrange.com <?= $listTitle ?><span class="d-none d-lg-inline">archive</span> search</h1>
            </div>
        </div>
        <div class="row align-middle justify-content-center">
            <search class="col-auto">
                <form action="<?= $scriptName ?>" method="get">
                    <div class="row align-items-center">
                        <div class="col-auto d-none d-lg-inline">
                            <label for="search-input" class="col-form-label">Search <?= $listname ?>:</label>
                        </div>
                        <div class="col-auto">
                            <input class="form-control" type="search" id="search-input" name="query"
                                   value="<?= htmlspecialchars($query) ?>" placeholder="Search..." autocomplete="off"
                                   required>
                        </div>
                        <div class="col-auto">
                            <button class="btn btn-primary btn-block" id="search-button" type="submit"><i
                                        class="bi bi-search"></i><span
                                        class="d-none d-lg-inline">&nbsp;Search</span>
                            </button>
                        </div>
                        <div class="col-auto">
                            <i id="help-button" class="bi bi-question-circle" data-bs-toggle="modal"
                               data-bs-target="#helpButtonModal" title="Search Help"></i>
                        </div>
                        <div class="form-check form-switch col-auto">
                            <input class="form-check-input" type="checkbox" role="switch" name="infiniteScroll"
                                   id="useInfiniteScroll" <?= $infiniteScroll ? 'checked' : '' ?>>
                            <label class="form-check-label" for="useInfiniteScroll">Inf<span
                                        class="d-none d-lg-inline">inite</span> Scroll</label>
                        </div>
                        <div class="col-auto">
                            <input type="checkbox" name="showAdvanced" class="btn-check" id="btn-check"
                                   autocomplete="off" data-bs-toggle="collapse" data-bs-target="#advancedOptions"
                                   aria-expanded="false"
                                   aria-controls="advancedOptions" <?= $showAdvanced ? 'checked' : '' ?>>
                            <label class="btn" for="btn-check"><i title="Advanced Options"
                                                                  class="bi bi-gear"></i></label>
                        </div>
                    </div>
                    <div class="collapse <?= $showAdvanced ? 'show' : '' ?>"
                         id="advancedOptions">
                        <div class="card card-body">
                            <div class="row align-items-center ">
                                <div class="col-auto">
                                    <label for="date-limit" class="col-auto col-form-label">Search through<span
                                                class="d-none d-lg-inline"> (year)</span>:</label>
                                </div>
                                <div class="col-auto">
                                    <select class="form-control" name="dateLimit" id="date-limit">
                                        <option value="<?= LAST_YEAR ?>" <?= $dateLimit == LAST_YEAR ? 'selected' : '' ?>>
                                            All
                                        </option>
                                        <?php
                                        for ($year = idate('Y'); $year >= LAST_YEAR; $year--) {
                                            ?>
                                            <option value="<?= $year ?>" <?= $dateLimit == $year && $year !== LAST_YEAR ? 'selected' : '' ?>><?= $year ?></option>
                                            <?php
                                        }
                                        ?>
                                    </select>
                                </div>
                                <div class="col-auto">
                                    <span class="col-form-label">Date sort:</span>
                                    <div class="btn-group" role="group" aria-label="Date sort">
                                        <input type="radio" class="btn-check" name="dateSort"
                                               value="<?= SORTED_ASC ?>" id="sortAsc"
                                               autocomplete="off" <?= $dateSort === SORTED_ASC ? 'checked' : '' ?>>
                                        <label class="btn btn-outline-primary btn-sm"
                                               for="sortAsc">Asc<span
                                                    class="d-none d-lg-inline">ending</span></label>
                                        <input type="radio" class="btn-check" name="dateSort"
                                               value="<?= SORTED_DESC ?>" id="sortDesc"
                                               autocomplete="off" <?= $dateSort === SORTED_DESC ? 'checked' : '' ?>>
                                        <label class="btn btn-outline-primary btn-sm"
                                               for="sortDesc">Desc<span
                                                    class="d-none d-lg-inline">ending</span></label>
                                    </div>
                                </div>
                                <div class="col-auto">
                                    <div class="form-check form-switch" role="group" aria-label="Require All Terms">
                                        <input type="hidden" name="requireAll" value="false">
                                        <input class="form-check-input" type="checkbox" value="true"
                                               name="requireAll"
                                               id="requireAll" <?= $requireAll ? 'checked' : '' ?>>
                                        <label class="form-check-label" for="requireAll">
                                            Require All<span
                                                    class="d-none d-lg-inline"> Terms</span>
                                        </label>
                                    </div>
                                </div>
                            </div>
                        </div>
                        <input type="hidden" name="listname" value="<?= $listname ?>">
                        <input type="hidden" name="page" value=1>
                </form>
                <script>
                    $(document).ready(() => {
                        $('#useInfiniteScroll').on('change', () => {
                            let url = new URL(window.location.href);
                            // toggle infinite scroll
                            url.searchParams.set('infiniteScroll', $('#useInfiniteScroll').is(':checked'));
                            // start back at page 1
                            url.searchParams.set('page', '1');
                            window.location.href = url.href;
                        });
                    });
                </script>
            </search>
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
</header>
<div class="container">
    <hr>
    <h1>Search Results</h1>

    <?php
    # An index is where the documents are stored.
    $index = $msClient->index('lists');

    $filter = implode(' AND ', array_filter([
            $allLists ? null : "listname = $listname",
            "year >= $dateLimit"
    ]));

    $queryParms = [
            'filter' => $filter,
            'attributesToHighlight' => ['body', 'subject'],
            'attributesToRetrieve' => ['url', 'author', 'listname', 'datetime'],
            'attributesToCrop' => ['body'],
            'cropLength' => 20,
            'cropMarker' => '&hellip;',
            'highlightPreTag' => '<mark>',
            'highlightPostTag' => '</mark>',
            'showPerformanceDetails' => false,
            'matchingStrategy' => $requireAll ? 'all' : 'last',
            'hitsPerPage' => $hitsPerPage,
            'page' => $page,
            'sort' => ["datetime:$dateSort"],
    ];

    $search_results = $index->search($query, $queryParms);

    $totalPages = (int)$search_results->getTotalPages();
    $currentPage = (int)$search_results->getPage();
    $encodedQuery = htmlspecialchars($query);

    if ($totalPages == 0) {
        ?>
        <strong>No results found</strong>
        <?php
    } else {
    ?>
    <script>
        if ($('#useInfiniteScroll').is(':checked')) {
            $(document).ready(() => {
                $('#post-list').infiniteScroll({
                    path: '.pagination__next',
                    append: '.post',
                    status: '.page-load-status',
                    history: 'replace',
                    hideNav: '.navigation-bar',
                    debug: false,
                });
            });
        }
    </script>
    <ul class="container" id="post-list">
        <?php
        foreach ($search_results->getHits() as $hit) {
            renderSearchResult($hit);
        }
        ?>
    </ul>
</div>
<?php
$urlParms = [
        'query' => $query, //encodedQuery,
        'listname' => $listname,
        'fromPager' => true,
        'showAdvanced' => $showAdvanced,
        'dateLimit' => $dateLimit,
        'dateSort' => $dateSort,
        'requireAll' => $requireAll,
];

$urlPattern = "$scriptName?page={page}&" . http_build_query($urlParms);
?>
<div class="container navigation-bar text-center">
    <div class="row justify-content-center">
        <div class="col-auto">
            <?= renderPagination($currentPage, $totalPages, MAX_LINKS_ON_PAGER, $urlPattern) ?>
        </div>
    </div>
</div>
<div class="container page-load-status text-center" style="display: none">
    <p class="infinite-scroll-request text-bg-info">Loading&hellip;</p>
    <p class="infinite-scroll-last text-bg-success"><strong>No more results</strong></p>
    <p class="infinite-scroll-error text-bg-warning">No more pages to load</p>
</div>
<?php
}

$returnUrl = $baseurl . !$allLists ? "/$listname" : '';
?>
<footer class="container <?= $infiniteScroll ? "d-none" : '' ?>">
    <div class="container text-center hidden-print">
        <a href="<?= $returnUrl ?>">Return to <?= $allLists ? "archive" : $listTitle ?></a>
    </div>
    <div class="container hidden-print">
        <p class="fs-6 fw-lighter"><em>Processing time: <?= $search_results->getProcessingTimeMs() ?> ms</em></p>
    </div>
</footer>
<div class="hidden-print">
    <a id="scrollup"><i class="bi bi-arrow-up-circle" title="Return to top" style="font-size: 2rem;"></i></a>
    <a id="returnToList" href='<?= $returnUrl ?>'
       class="text-body"><i class="bi bi-skip-backward" title="Return to list" style="font-size: 2rem;"></i></a>
</div>
<script>
    $(() => {
        //When distance from top = 250px fade button in/out
        if ($('#useInfiniteScroll').is(':checked')) {
            $(window).scroll(() => {
                if ($(this).scrollTop() > 250) {
                    $('#scrollup').fadeIn(300);
                    $('#returnToList').fadeIn(300);
                } else {
                    $('#scrollup').fadeOut(300);
                    $('#returnToList').fadeOut(300);
                }
            });
        }

        //On click scroll to top of page t = 1000ms
        $('#scrollup').click(() => {
            $("html, body").animate({scrollTop: 0}, 1000);
            return false;
        });
    });
</script>
</body>
</html>
