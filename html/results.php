<?php

use Model\ClickSource;
use Model\InputParms;
use Security\AuthManager;

require_once 'utility.php';

if (!isset($_GET[PARM_QUERY]) || !isset($_GET[PARM_LISTNAME])) {
    fatalError("Invalid parameters");
}

$authManager = new AuthManager();
$authManager->checkAuthorization();

$userAgent = $_SERVER['HTTP_USER_AGENT'] ?? 'Unknown';
if (stripos($userAgent, "curl")) {
    fatalError("User agent $userAgent not allowd");
}

define('SCRIPT_NAME',(string)$_SERVER['SCRIPT_NAME'] );

$inputParms = new InputParms(INPUT_GET);
$query = $inputParms->getString(PARM_QUERY);
$listname = $inputParms->getString(PARM_LISTNAME);
$page = (int)max($inputParms->getInt(PARM_PAGE, 1), 1);
$source = ClickSource::tryFrom($inputParms->getString(PARM_SOURCE)) ?? ClickSource::UNKNOWN;
$infiniteScroll = $inputParms->getBoolean(PARM_INFINITE_SCROLL);
$dateLimit = $inputParms->getInt(PARM_DATE_LIMIT, LAST_YEAR);
$dateSort = $inputParms->getString(PARM_DATE_SORT);
$dateSort = in_array($dateSort, [SORTED_ASC, SORTED_DESC], true) ? $dateSort : SORTED_DESC;
$showAdvanced = $inputParms->getBoolean(PARM_SHOW_ADVANCED);
$requireAll = $inputParms->getBoolean(PARM_REQUIRE_ALL);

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

if ($source->isLogged() && $page == 1) {
    foreach (extractTerms($query) as $term) {
        updateCount(SEARCH_TERM_COUNT, $term);
    }
}

logSearch();

$dateFormatter = getDateFormatter();

?>
<!DOCTYPE html>
<html lang="en">
<head>
    <title><?= $listTitle ?>List Search</title>
    <?php
    include_once 'global-headers.php';

    if ($infiniteScroll) {
    ?>
    <script src="https://cdn.jsdelivr.net/npm/infinite-scroll@5.0.0/dist/infinite-scroll.pkgd.min.js"></script>
    <?php
    }
    ?>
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
        <div class="row">
            <search class="col-12">
                <form action="<?= SCRIPT_NAME ?>" method="get">
                    <div class="row justify-content-center align-items-center">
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
                            <i id="help-button"
                               class="bi bi-question-circle"
                               data-bs-toggle="modal"
                               data-bs-target="#helpButtonModal"
                               hx-get='/help-content.php'
                               hx-target='#help-content-body'
                               hx-trigger='click'
                               title="Search Help"></i>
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
                    <div class="row justify-content-center collapse <?= condKeyword($showAdvanced, 'show') ?>"
                         id="advancedOptions">
                        <div class="col-auto mt-2">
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
                    </div>
                </form>
                <script>
                    $(() => {
                        const infScrollControl = $('#useInfiniteScroll');
                        infScrollControl.on('change', () => {
                            const url = new URL(window.location.href);
                            // toggle infinite scroll
                            url.searchParams.set('<?= PARM_INFINITE_SCROLL ?>', infScrollControl.is(':checked'));
                            // start back at page 1
                            url.searchParams.set('<?= PARM_PAGE ?>', '1');
                            url.searchParams.set('<?= PARM_SOURCE ?>', '<?= ClickSource::INFSCROLL->value ?>');
                            <?php
                            if (!$source->isLogged()) {
                            ?>
                            url.searchParams.set('<?= PARM_NO_COUNT ?>', '1');
                            <?php
                            }
                            ?>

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
                        <div class="modal-body" id="help-content-body">
                            <p>Loading help &hellip;</p>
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

    $index = getListIndex();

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

    // replicate all the existing parameters, adding or replacing the ones we need
    $urlParms = $_GET;
    $urlParms[PARM_QUERY] = $query; //encodedQuery
    $urlParms[PARM_LISTNAME] = $listname;
    $urlParms[PARM_SOURCE] = ClickSource::PAGER->value;
    $urlParms[PARM_SHOW_ADVANCED] = $showAdvanced;
    $urlParms[PARM_DATE_LIMIT] = $dateLimit;
    $urlParms[PARM_DATE_SORT] = $dateSort;
    $urlParms[PARM_REQUIRE_ALL] = $requireAll;
    unset($urlParms[PARM_PAGE]);
    unset($urlParms[PARM_NO_COUNT]);

    if (!$source->isLogged()) {
        $urlParms[PARM_NO_COUNT] = true;
    }

    $urlPattern = sprintf("%s?%s={page}&%s", SCRIPT_NAME, PARM_PAGE, http_build_query($urlParms));

    if ($totalPages == 0) {
        ?>
        <strong>No results found</strong>
    <?php } else { ?>
    <!--suppress JSUnresolvedReference -->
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
            renderSearchResult($hit, $allLists, $search_results->getRaw()['metadata']);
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
<?php include_once 'global-footer.php' ?>
</body>
</html>
