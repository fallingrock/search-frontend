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

use Dotenv\Dotenv;
use Meilisearch\Client;
use PH7\JustHttp\StatusCode;

// Load our environment variables from the .env file:
$dotenv = Dotenv::createImmutable(__DIR__ . '/../');
try {
    $dotenv->load();
    $dotenv->required(['MEILISEARCH_KEY', 'MEILISEARCH_URL', 'VALID_LISTS', 'BASE_URL']);
} catch (Exception $e) {
    fatalError("Error loading environment variables: {$e->getMessage()}");
}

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
    <h1>503 Service Unavalable</h1>
    <p>The search engine is temporarily unavailable, please try again later.</p>
    <p>If this continues, please contact david (at) midrange.com.</p>
    <?php

    exit;
}


logSearch();

$locale = $_SERVER['HTTP_ACCEPT_LANGUAGE'] ?? 'en-US';
// e.g. "en-US,en;q=0.9,fr;q=0.8"

// Grab the primary locale
$primaryLocale = explode(',', $locale)[0]; // "en-US"

$dateFormatter = new IntlDateFormatter(
        $primaryLocale,
        IntlDateFormatter::SHORT, // date style
        IntlDateFormatter::NONE   // time style
);

?>
<!DOCTYPE html>
<html lang="en">
<head>
    <title><?= $listTitle ?>List Search</title>
    <?php include_once 'global-headers.php'; ?>
    <script src="https://cdn.jsdelivr.net/npm/infinite-scroll@5.0.0/dist/infinite-scroll.pkgd.min.js"></script>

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
<?php
/**
 * Render search result hit
 *
 * @param $hit array result hit
 * @return void
 */
function renderSearchResult(array $hit): void {
    global $baseurl, $allLists;

    // all values are trusted, meilisearch is providing the content
    $post_url = (string)$hit['url'];
    $author = htmlspecialchars(trim($hit['author']));
    $postedTo = htmlspecialchars($hit['listname']);
    $formatted = $hit['_formatted'];
    $subject = trim($formatted['subject']);
    $body = trim($formatted['body']);
    $datetime = formatDate($hit['datetime']);
    ?>
    <li class="post">
        <a href="<?= $baseurl ?>/<?= $post_url; ?>"><?= $subject ?></a>
        &mdash; <?= $author ?> <?= $allLists ? " ($postedTo)" : "" ?> <i><?= $datetime ?></i>
        <br>
        <?= $body ?>
    </li>
    <?php
}

/*
 * Format a date string into a human-readable format.
 *
 * @param string $timestamp The date string to format.
 * @return string The formatted date string.
 */
function formatDate(string $timestamp): string {
    global $dateFormatter;

    try {
        $datetime = $dateFormatter->format(new DateTime($timestamp));
    } catch (Exception) {
        $datetime = "";
    }

    return $datetime;
}

/**
 * Renders a pagination bar.
 *
 * @param int $currentPage The active page (1-based)
 * @param int $totalPages Total number of pages
 * @param int $maxLinks Max page number buttons to show (e.g. 7)
 * @param string $urlPattern URL with {page} placeholder, e.g. '/items?page={page}'
 */
function renderPagination(int $currentPage, int $totalPages, int $maxLinks, string $urlPattern): string {
    $responsive = 'd-none d-sm-block';

    // Calculate the window of page numbers to display
    $half = (int)floor($maxLinks / 2);
    $start = max(1, $currentPage - $half);
    $end = min($totalPages, $start + $maxLinks - 1);

    // Shift window left if it's too close to the end
    if (($end - $start + 1) < $maxLinks) {
        $start = max(1, $end - $maxLinks + 1);
    }

    $url = fn(int $page) => str_replace('{page}', $page, $urlPattern);

    $html = <<<BEGIN
<nav aria-label="Page navigation">
<ul class="pagination">
BEGIN;

    // Previous button
    if ($currentPage <= 1) {
        $html .= '<li class="page-item disabled"><span class="page-link">&laquo;&nbsp;Prev</span></li>';
    } else {
        $html .= "<li class='page-item'><a rel='noreferrer' class='page-link pagination__prev' href=\"{$url($currentPage - 1)}\">&laquo;&nbsp;Prev</a></li>";
    }

    // First page + ellipsis
    if ($start > 1) {
        $html .= "<li class='page-item $responsive'><a rel='noreferrer' class='page-link' href=\"{$url(1)}\">1</a></li>";
        if ($start > 2) {
            $html .= "<li class='ellipsis $responsive'><span class='page-link'>&hellip;</span></li>";
        }
    }

    // Page number buttons
    for ($i = $start; $i <= $end; $i++) {
        if ($i === $currentPage) {
            $html .= "<li class=\"page-item active pagination__current\"><span class=\"page-link\">$i</span></li>";
        } else {
            $html .= "<li class='page-item $responsive'><a rel='noreferrer' class='page-link' href=\"{$url($i)}\">$i</a></li>";
        }
    }

    // Ellipsis + last page
    if ($end < $totalPages) {
        if ($end < $totalPages - 1) {
            $html .= "<li class='ellipsis $responsive'><span class='page-link'>&hellip;</span></li>";
        }
        $html .= "<li class='page-item $responsive'><a rel='noreferrer' class='page-link' href=\"{$url($totalPages)}\">$totalPages</a></li>";
    }

    // Next button
    if ($currentPage >= $totalPages) {
        $html .= '<li class="page-item disabled"><span class="page-link">Next&nbsp;&raquo;</span></li>';
    } else {
        $html .= "<li class='page-item'><a rel='noreferrer' class='page-link pagination__next' href=\"{$url($currentPage + 1)}\">Next&nbsp;&raquo;</a></li>";
    }

    $html .= <<<END
</ul>
</nav>
END;

    return $html;
}

/**
 * Log a search event with optional message
 *
 * @param string $message
 * @return void
 */
function logSearch(string $message = ''): void {
    global $listname, $page, $fromPager, $query;

    if ($page == 1 && !$fromPager) {
        // first page, log query
        $userAgent = $_SERVER['HTTP_USER_AGENT'] ?? 'Unknown';
        $remoteHost = $_SERVER['REMOTE_HOST'] ?? $_SERVER['REMOTE_ADDR'];
        $currentDate = date('Y-m-d H:i:s');
        $text = sprintf("%s,%s,\"%s\",%s,\"%s\",%s\n", $currentDate, $listname, $query, $remoteHost, $userAgent,
                $message);
        file_put_contents("../querylog.csv", $text, FILE_APPEND);
    }
}

function fatalError(string $error): void {
    error_log($error);
    logSearch("Fatal error: $error");

    if (ob_get_level()) {
        ob_end_clean();
    }

    http_response_code(StatusCode::INTERNAL_SERVER_ERROR);
    ?>
    <h1>500 Internal Server Error</h1>
    <p>Something went wrong on our end. Please try again later.</p>
    <p>If this continues, please contact david (at) midrange.com.</p>
    <?php

    exit;
}

?>

