<?php

require_once 'utility.php';

if (!isset($_GET[PARM_QUERY]) || !isset($_GET[PARM_LISTNAME])) {
    fatalError("Invalid parameters");
}

$userAgent = $_SERVER['HTTP_USER_AGENT'] ?? 'Unknown';
if (stripos($userAgent, "curl")) {
    fatalError("User agent $userAgent not allowd");
}

$scriptName = (string)$_SERVER['SCRIPT_NAME'];

$query = (string)filter_input(INPUT_GET, PARM_QUERY);
$listname = (string)filter_input(INPUT_GET, PARM_LISTNAME, FILTER_SANITIZE_FULL_SPECIAL_CHARS);
$page = (int)max(filter_input(INPUT_GET, PARM_PAGE, FILTER_VALIDATE_INT), 1);
$source = ClickSource::tryFrom((string)filter_input(INPUT_GET, PARM_SOURCE, FILTER_SANITIZE_FULL_SPECIAL_CHARS)) ?? ClickSource::UNKNOWN;
$infiniteScroll = (bool)filter_input(INPUT_GET, PARM_INFINITE_SCROLL, FILTER_VALIDATE_BOOLEAN);
$dateLimit = (int)filter_input(INPUT_GET, PARM_DATE_LIMIT, FILTER_VALIDATE_INT) ?: LAST_YEAR;
$dateSort = filter_input(INPUT_GET, PARM_DATE_SORT, FILTER_SANITIZE_FULL_SPECIAL_CHARS);
$dateSort = in_array($dateSort, [SORTED_ASC, SORTED_DESC], true) ? $dateSort : SORTED_DESC;
$showAdvanced = (bool)filter_input(INPUT_GET, PARM_SHOW_ADVANCED, FILTER_VALIDATE_BOOLEAN);
$requireAll = (bool)filter_input(INPUT_GET, PARM_REQUIRE_ALL, FILTER_VALIDATE_BOOLEAN);

// if we're doing infinite scroll, we want to show more results per page that can logically fit on the screen.
$hitsPerPage = $infiniteScroll ? 40 : 20;

require_once 'vendor/autoload.php';

loadEnvironment();

// make sure the listname is valid
if (!in_array($listname, explode(',', $_ENV['VALID_LISTS']))) {
    fatalError("Invalid listname: $listname");
}

$baseurl = (string)$_ENV['BASE_URL'];

$allLists = ($listname == LISTNAME_ALL);

$listTitle = condKeyword(!$allLists, strtoupper($listname) . " ");

$msClient = getMsClient();

if ($source->isLogged() && $page == 1) {
    updateCount(SEARCH_TERM_COUNT, $query);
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

    <style>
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
                            <input class="form-control" type="search" id="search-input" name="<?= PARM_QUERY ?>"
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
                            <input class="form-check-input" type="checkbox" role="switch"
                                   name="<?= PARM_INFINITE_SCROLL ?>"
                                   id="useInfiniteScroll" <?= condKeyword($infiniteScroll, 'checked') ?>>
                            <label class="form-check-label" for="useInfiniteScroll">Inf<span
                                        class="d-none d-lg-inline">inite</span> Scroll</label>
                        </div>
                        <div class="col-auto">
                            <input type="checkbox" name="<?= PARM_SHOW_ADVANCED ?>" class="btn-check" id="btn-check"
                                   autocomplete="off" data-bs-toggle="collapse" data-bs-target="#advancedOptions"
                                   aria-expanded="false"
                                   aria-controls="advancedOptions" <?= condKeyword($showAdvanced, 'checked') ?>>
                            <label class="btn" for="btn-check"><i title="Advanced Options"
                                                                  class="bi bi-gear"></i></label>
                        </div>
                    </div>
                    <div class="collapse <?= condKeyword($showAdvanced, 'show') ?>"
                         id="advancedOptions">
                        <div class="card card-body">
                            <div class="row align-items-center ">
                                <div class="col-auto">
                                    <label for="date-limit" class="col-auto col-form-label">Search through<span
                                                class="d-none d-lg-inline"> (year)</span>:</label>
                                </div>
                                <div class="col-auto">
                                    <select class="form-control" name="<?= PARM_DATE_LIMIT ?>" id="date-limit">
                                        <option value="<?= LAST_YEAR ?>" <?= condKeyword($dateLimit == LAST_YEAR, 'selected') ?>>
                                            All
                                        </option>
                                        <?php
                                        for ($year = idate('Y'); $year >= LAST_YEAR; $year--) {
                                            ?>
                                            <option value="<?= $year ?>" <?= condKeyword($dateLimit == $year && $year !== LAST_YEAR, 'selected') ?>><?= $year ?></option>
                                            <?php
                                        }
                                        ?>
                                    </select>
                                </div>
                                <div class="col-auto">
                                    <span class="col-form-label">Date sort:</span>
                                    <div class="btn-group" role="group" aria-label="Date sort">
                                        <input type="radio" class="btn-check" name="<?= PARM_DATE_SORT ?>"
                                               value="<?= SORTED_ASC ?>" id="sortAsc"
                                               autocomplete="off" <?= condKeyword($dateSort === SORTED_ASC, 'checked') ?>>
                                        <label class="btn btn-outline-primary btn-sm"
                                               for="sortAsc">Asc<span
                                                    class="d-none d-lg-inline">ending</span></label>
                                        <input type="radio" class="btn-check" name="<?= PARM_DATE_SORT ?>"
                                               value="<?= SORTED_DESC ?>" id="sortDesc"
                                               autocomplete="off" <?= condKeyword($dateSort === SORTED_DESC, 'checked') ?>>
                                        <label class="btn btn-outline-primary btn-sm"
                                               for="sortDesc">Desc<span
                                                    class="d-none d-lg-inline">ending</span></label>
                                    </div>
                                </div>
                                <div class="col-auto">
                                    <div class="form-check form-switch" role="group" aria-label="Require All Terms">
                                        <input type="hidden" name="<?= PARM_REQUIRE_ALL ?>" value="false">
                                        <input class="form-check-input" type="checkbox" value="true"
                                               name="<?= PARM_REQUIRE_ALL ?>"
                                               id="requireAll" <?= condKeyword($requireAll, 'checked') ?>>
                                        <label class="form-check-label" for="requireAll">
                                            Require All<span
                                                    class="d-none d-lg-inline"> Terms</span>
                                        </label>
                                    </div>
                                </div>
                            </div>
                        </div>
                        <input type="hidden" name="<?= PARM_LISTNAME ?>" value="<?= $listname ?>">
                        <input type="hidden" name="<?= PARM_PAGE ?>" value=1>
                        <input type="hidden" name="<?= PARM_SOURCE ?>" value="<?= ClickSource::TOP->value ?>">
                        <?php
                        if (!$source->isLogged()) {
                            ?>
                        <input type="hidden" name="<?= PARM_NO_COUNT ?>" value="1">
                        <?php
                        }
                        ?>
                </form>
                <script>
                    $(document).ready(() => {
                        $('#useInfiniteScroll').on('change', () => {
                            let url = new URL(window.location.href);
                            // toggle infinite scroll
                            url.searchParams.set('infiniteScroll', $('#useInfiniteScroll').is(':checked'));
                            // start back at page 1
                            url.searchParams.set('page', '1');
                            url.searchParams.set('<?= PARM_SOURCE ?>', '<?= ClickSource::INFSCROLL->value ?>');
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
                            <?php include 'help-content.php' ?>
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
            $allLists ? null : FIELD_LISTNAME . " = $listname",
            FIELD_YEAR . " >= $dateLimit"
    ]));

    $queryParms = getCommonSearchParms();
    $queryParms[MS_FILTER] = $filter;
    $queryParms[MS_MATCHING_STRATEGY] = $requireAll ? 'all' : 'last';
    $queryParms[MS_HITS_PER_PAGE] = $hitsPerPage;
    $queryParms[MS_PAGE] = $page;
    $queryParms[MS_SORT] = [FIELD_DATETIME . ':' . $dateSort];

    $search_results = $index->search($query, $queryParms);

    $totalPages = (int)$search_results->getTotalPages();
    $currentPage = (int)$search_results->getPage();
    $encodedQuery = htmlspecialchars($query);

    $urlParms = [
            PARM_QUERY => $query, //encodedQuery,
            PARM_LISTNAME => $listname,
            PARM_SOURCE => ClickSource::PAGER->value,
            PARM_SHOW_ADVANCED => $showAdvanced,
            PARM_DATE_LIMIT => $dateLimit,
            PARM_DATE_SORT => $dateSort,
            PARM_REQUIRE_ALL => $requireAll,
    ];

    if (!$source->isLogged()) {
        $urlParms[PARM_NO_COUNT] = true;
    }

    $urlPattern = sprintf("%s?%s={page}&%s", $scriptName, PARM_PAGE, http_build_query($urlParms));

    if ($totalPages == 0) {
        ?>
        <strong>No results found</strong>
    <?php } else { ?>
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
            renderSearchResult($hit, $search_results->getRaw()['metadata']);
        }
        ?>
    </ul>
</div>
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

$returnUrl = $baseurl . condKeyword(!$allLists, "/$listname");
?>
<footer class="container <?= condKeyword($infiniteScroll, "d-none") ?>">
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
