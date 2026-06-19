<?php
if (!isset($_GET['query']) || !isset($_GET['listname'])) {
    die("Invalid parameters, please report to david (at) midrange.com");
}

const MAX_LINKS_ON_PAGER = 10;
const LAST_YEAR = 1997;
$scriptName = (string)$_SERVER['SCRIPT_NAME'];

$query = (string)filter_input(INPUT_GET, 'query');
$listname = (string)filter_input(INPUT_GET, 'listname', FILTER_SANITIZE_FULL_SPECIAL_CHARS);
$page = (int)max(filter_input(INPUT_GET, 'page', FILTER_VALIDATE_INT), 1);
$fromPager = (bool)filter_input(INPUT_GET, 'fromPager', FILTER_VALIDATE_BOOLEAN);
$infiniteScroll = (bool)filter_input(INPUT_GET, 'infiniteScroll', FILTER_VALIDATE_BOOLEAN);
$dateLimit = (int)filter_input(INPUT_GET, 'dateLimit', FILTER_VALIDATE_INT) ?: LAST_YEAR;
$dateSort = filter_input(INPUT_GET, 'dateSort', FILTER_SANITIZE_FULL_SPECIAL_CHARS);
$dateSort = in_array($dateSort, ['asc', 'desc'], true) ? $dateSort : 'desc';
$showAdvanced = (bool)filter_input(INPUT_GET, 'showAdvanced', FILTER_VALIDATE_BOOLEAN);
$requireAll = (bool)filter_input(INPUT_GET, 'requireAll', FILTER_VALIDATE_BOOLEAN) ?? true;

// if we're doing infinite scroll, we want to show more results per page that can logically fit on the screen.
$hitsPerPage = $infiniteScroll ? 40 : 20;

require_once 'vendor/autoload.php';

use Jelix\PropertiesFile\Parser;
use Jelix\PropertiesFile\Properties;
use Meilisearch\Client;

$properties = new Properties();
$reader = new Parser();
try {
    $reader->parseFromFile('../ms-config.properties', $properties);
} catch (Exception $e) {
    die('could not parse config file, please report to david (at) midrange.com');
}

$meilisearch_key = $properties->get('meilisearch_key');
$meilisearch_url = $properties->get('meilisearch_url');

// make sure the listname is valid
$validLists = explode(",", $properties->get('valid_lists'));

if (!in_array($listname, $validLists)) {
    die('Invalid listname');
}

$baseurl = $properties->get('base_url');

$allLists = ($listname == "all");

$listTitle = translateBoolean(!$allLists, strtoupper($listname)) . " ";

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


/**
 * Translate boolean value to content
 * @param $boolValue boolean value to be translated
 * @param $content string to be returned if $boolValue is true
 * @return string content if boolValue is true, otherwise an empty string
 */
function translateBoolean(bool $boolValue, string $content): string {
    return $boolValue ? $content : "";
}

?>
<!DOCTYPE html>
<html lang="en">
<head>
    <title><?= $listTitle ?>List Search</title>
    <?php include_once 'global-headers.php'; ?>
    <script src="https://unpkg.com/infinite-scroll@5/dist/infinite-scroll.pkgd.js"></script>

    <!--suppress CssUnusedSymbol -->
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

        body.modal-open {
            padding-right: 0 !important;
        }
    </style>
</head>
<body>
<header class="xis-sticky">
    <div class="container text-center">
        <div class="row justify-content-center">
            <div class="col-auto">
                <h1>midrange.com <?= $listTitle ?>archive search</h1>
            </div>
        </div>
        <div class="row align-middle justify-content-center">
            <div class="col-auto">
                <search>
                    <form action="<?= $scriptName ?>" method="get">
                        <div class="row align-items-center">
                            <div class="col-auto">
                                <label for="search-input" class="col-form-label">Search <?= $listname ?>:</label>
                            </div>
                            <div class="col-auto">
                                <input class="form-control" type="search" id="search-input" name="query"
                                       value="<?= htmlspecialchars($query) ?>" placeholder="Search...">
                            </div>
                            <div class="col-auto">
                                <button class="btn btn-primary" id="search-button" type="submit" disabled><i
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
                                       id="useInfiniteScroll" <?= translateBoolean($infiniteScroll, 'checked') ?>>
                                <label class="form-check-label" for="useInfiniteScroll">
                                    Infinite Scroll
                                </label>
                            </div>
                            <div class="col-auto">
                                <input type="checkbox" name="showAdvanced" class="btn-check" id="btn-check"
                                       autocomplete="off" data-bs-toggle="collapse" data-bs-target="#advancedOptions"
                                       aria-expanded="false"
                                       aria-controls="advancedOptions" <?= translateBoolean($showAdvanced, 'checked') ?>>
                                <label class="btn" for="btn-check"><i title="Advanced Options"
                                                                      class="bi bi-gear"></i></label>
                            </div>
                        </div>
                        <div class="collapse <?= translateBoolean($showAdvanced, 'show') ?>" id="advancedOptions">
                            <div class="card card-body">
                                <div class="row">
                                    <div class="col-auto">
                                        <label for="date-limit" class="col-form-label">Search through<span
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
                                                   value="asc" id="sortAsc"
                                                   autocomplete="off" <?= translateBoolean($dateSort === 'asc', 'checked') ?>>
                                            <label class="btn btn-outline-primary btn-sm"
                                                   for="sortAsc">Asc<span
                                                        class="d-none d-lg-inline">ending</span></label>
                                            <input type="radio" class="btn-check" name="dateSort"
                                                   value="desc" id="sortDesc"
                                                   autocomplete="off" <?= translateBoolean($dateSort === 'desc', 'checked') ?>>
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
                                                   id="requireAll" <?= translateBoolean($requireAll, 'checked') ?>>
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
                        $(document).ready(function () {
                            $('#useInfiniteScroll').on('change', () => {
                                let url = new URL(window.location.href);
                                // toggle infinite scroll
                                url.searchParams.set('infiniteScroll', <?= $infiniteScroll ? 'false' : 'true' ?>);
                                // start back at page 1
                                url.searchParams.set('page', '1');
                                window.location.href = url.href;
                            });

                            const searchInput = $('#search-input');

                            searchInput.on('input', updateSearchButton);

                            function updateSearchButton() {
                                // Check if the input is not empty
                                let isEmpty = searchInput.val().trim() === "";

                                // Set the 'disabled' property based on that condition
                                $('#search-button').prop('disabled', isEmpty);
                            }

                            updateSearchButton();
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
    </div>
</header>
<div class="container">
    <hr>
    <h1>Search Results</h1>

    <?php
    $client = new Client($meilisearch_url, $meilisearch_key);

    if (!$client->isHealthy()) {
        die("The search engine is temporarily unavailable, please try again later.");
    }

    # An index is where the documents are stored.
    $index = $client->index('lists');

    $filter = $allLists ? null : "listname = $listname";
    $filter = implode(' AND ', array_filter([$filter, "year >= $dateLimit"]));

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

    $totalPages = $search_results->getTotalPages();
    $currentPage = $search_results->getPage();
    $encodedQuery = htmlspecialchars($query);

    if ($totalPages == 0) {
        ?>
        <strong>No results found</strong>
        <?php
    } else {
    ?>
    <script>
        $(document).ready(function () {
                if (<?= $infiniteScroll ? 'true' : 'false' ?>) {
                    $('#post-list').infiniteScroll({
                        path: '.pagination__next',
                        append: '.post',
                        status: '.page-load-status',
                        history: 'replace',
                        hideNav: '.navigation-bar',
                        debug: true,
                    });
                }
            }
        );
    </script>
    <ul class="container" id="post-list">
        <?php
        $hits = $search_results->getHits();
        foreach ($hits as $hit) {
            // all values are trusted, meilisearch is providing the content
            $post_url = $hit['url'];
            $author = htmlspecialchars(trim($hit['author']));
            $postedTo = htmlspecialchars($hit['listname']);
            $subject = trim($hit['_formatted']['subject']);
            $body = trim($hit['_formatted']['body']);
            try {
                $datetime = $dateFormatter->format(new DateTime($hit['datetime']));
            } catch (Exception $e) {
                $datetime = "";
            }
            ?>
            <li class="post">
                <a href="<?= $baseurl ?>/<?= $post_url; ?>"><?= $subject ?></a>
                &mdash; <?= $author ?> <?= $allLists ? " ($postedTo)" : "" ?> <i><?= $datetime ?></i>
                <br>
                <?= $body ?>
            </li>
            <?php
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

$urlPattern = $scriptName . '?page={page}&' . http_build_query($urlParms);
?>
<div class="container navigation-bar text-center">
    <div class="row justify-content-center">
        <div class="col-auto">
            <?= renderPagination($currentPage, $totalPages, MAX_LINKS_ON_PAGER, $urlPattern) ?>
        </div>
    </div>
</div>
<div class="container page-load-status text-center" style="display: none">
    <div class="position-fixed top-0 start-0 w-100 h-100 d-flex align-items-center justify-content-center"
         style="z-index: 9999;">
        <div class="infinite-scroll-request spinner-border" role="status">
            <span class="visually-hidden">Loading&hellip;</span>
        </div>
    </div>
    <p class="infinite-scroll-last text-bg-success"><strong>No more results</strong></p>
    <p class="infinite-scroll-error text-bg-warning">No more pages to load</p>
</div>
<?php
}
?>
<?php
if (!$infiniteScroll) {
    ?>
    <div class="container text-center hidden-print">
        <?php
        if (!$allLists) {
            ?>
            <a href="<?= "$baseurl/$listname" ?>">Return to <?= $listTitle ?></a>
            <?php
        } else {
            ?>
            <a href="<?= $baseurl ?>">Return to archive</a>
            <?php
        }
        ?>
    </div>
    <div class="container hidden-print">
        <p class="fs-6 fw-lighter"><em>Processing time: <?= $search_results->getProcessingTimeMs() ?> ms</em></p>
    </div>
    <?php
}
?>
<div class="hidden-print">
    <a id="scrollup"><i class="bi bi-arrow-up-circle" title="Return to top" style="font-size: 2rem;"></i></a>
    <a id="returnToList" href='https://archive.midrange.com/<?= translateBoolean(!$allLists, $listname) ?>'
       class="text-body"><i
                class="bi bi-skip-backward" title="Return to list" style="font-size: 2rem;"></i></a>
</div>
<script>
    $(function () {
        //When distance from top = 250px fade button in/out
        if (<?= $infiniteScroll ? 'true' : 'false' ?>) {
            $(window).scroll(function () {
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
        $('#scrollup').click(function () {
            $("html, body").animate({scrollTop: 0}, 1000);
            return false;
        });
    });
</script>

<?php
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

    $html = '<nav aria-label="Page navigation">';
    $html .= '<ul class="pagination">';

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

    $html .= '</ul></nav>';

    return $html;
}

function logSearch(): void {
    global $listname, $page, $fromPager, $query;

    if ($page == 1 && !$fromPager) {
        // first page, log query
        $userAgent = $_SERVER['HTTP_USER_AGENT'] ?? 'Unknown';
        $remoteHost = $_SERVER['REMOTE_HOST'] ?? '';
        $currentDate = date('Y-m-d H:i:s');
        $text = sprintf("%s,%s,\"%s\",%s,\"%s\"\n", $currentDate, $listname, $query, $remoteHost, $userAgent);
        file_put_contents("../querylog.csv", $text, FILE_APPEND | LOCK_EX);
    }
}

?>
</body>
</html>
