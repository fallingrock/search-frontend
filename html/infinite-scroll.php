<?php

if (!isset($_GET['query']) || !isset($_GET['listname']) || !isset($_GET['page'])) {
    die("Invalid parameters, please report to david (at) midrange.com");
}

$query = trim($_GET['query']);
$listname = $_GET['listname'];
$page = (int)$_GET['page'];
$fromPager = (bool)($_GET['fromPager'] ?? false);

const HITS_PER_PAGE = 30;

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
$token = $properties->get('search_key');
$url = $properties->get('search_url');

$baseurl = $properties->get('base_url');

$allLists = ($listname == "all");

$listTitle = $allLists ? "" : strtoupper($listname) . " ";

const LOG_FILE = "../querylog.csv";

if ($page == 1 && !$fromPager) {
    // first page, log query
    $userAgent = $_SERVER['HTTP_USER_AGENT'] ?? 'Unknown';
    $remoteHost = $_SERVER['REMOTE_HOST'] ?? '';
    $text = sprintf("%s,%s,%s,%s", date('Y-m-d H:i:s'), $query, $remoteHost, $userAgent);
    file_put_contents(LOG_FILE, $text, FILE_APPEND | LOCK_EX);
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <title><?= $listTitle ?>List Search</title>
    <?php include_once 'global-headers.php'; ?>
    <script src="https://unpkg.com/infinite-scroll@5/dist/infinite-scroll.pkgd.js"></script>
</head>
<body>
<div class="container text-center">
    <div class="row justify-content-center">
        <div class="col-auto">
            <h1>midrange.com <?= $listTitle ?>archive search</h1>
        </div>
    </div>
</div>
<?php include_once 'search-form.php'; ?>
<div class="container">
    <hr>
    <h1>Search Results</h1>

    <?php
    $client = new Client($url, $token);

    if (!$client->isHealthy()) {
        die("The search engine is temporarily unavailable, please try again later");
    }

    # An index is where the documents are stored.
    $index = $client->index('lists');

    $queryParms = array(
            'attributesToHighlight' => array('body', 'subject'),
            'highlightPreTag' => '<mark>', //''<strong class="highlight">',
            'highlightPostTag' => '</mark>', // '</strong>',
            'attributesToRetrieve' => array('body', 'subject', 'url', 'author', 'listname'),
            'showPerformanceDetails' => false,
            'attributesToCrop' => array('body'),
            'cropLength' => 20,
            'hitsPerPage' => HITS_PER_PAGE,
            'page' => $page,
            'sort' => array('sequence:desc'),
    );

    if (!$allLists) {
        $queryParms['filter'] = "listname = $listname";
    }

    $search_results = $index->search($query, $queryParms);

    $totalPages = $search_results->getTotalPages();
    $currentPage = $search_results->getPage();
    $encodedQuery = htmlspecialchars($query);

    if ($totalPages == 0) {
        ?>
        <strong>No results found</strong>
    <?php
    } else {
    $isPath = "{$_SERVER['SCRIPT_NAME']}?listname=$listname&query=$query&page={{#}}";
    ?>
        <script>
            $(document).ready(function () {
                    $('#post-list').infiniteScroll({
                        path: "<?= $isPath ?>",
                        append: '.post',
                        status: '.page-load-status',
                        history: 'replace',
                    })
                }
            );
        </script>
        <div>
            <ul class="container" id="post-list">
                <?php
                $hits = $search_results->getHits();
                foreach ($hits as $hit) {
                    // all values are trusted, meilisearch is providing the content
                    $subject = $hit['subject'];
                    $url = $hit['url'];
                    $author = $hit['author'];
                    $postedTo = $hit['listname'];
                    $body = $hit['_formatted']['body'];
                    ?>
                    <li class="post">
                        <a href="<?= $baseurl ?>/<?= $url; ?>"><?= $subject ?></a> &mdash; <?= $author ?>
                        <?= $allLists ? " ($postedTo)" : "" ?>
                        <br>
                        <?= $body ?>
                    </li>
                    <?php
                }
                ?>
            </ul>
        </div>

        <div class="container page-load-status text-center" style="display: none">
            <!--            <p class="infinite-scroll-request">Loading...</p>-->
            <div class="position-fixed top-0 start-0 w-100 h-100 d-flex align-items-center justify-content-center"
                 style="z-index: 9999;">
                <div class="infinite-scroll-request spinner-border" role="status">
                    <span class="visually-hidden">Loading...</span>
                </div>
            </div>
            <p class="infinite-scroll-last">End of content</p>
            <p class="infinite-scroll-error">No more pages to load</p>
        </div>

        <?php
    }
    ?>
    <div class="container text-center">
        <?php
        if (!$allLists) {
            ?>
            <a href="<?= "$baseurl/$listname" ?>">Return to <span
                        class="text-uppercase"><?= $listname ?></span></a>
            <?php
        } else {
            ?>
            <a href="<?= $baseurl ?>">Return to archive</a>
            <?php
        }
        ?>
    </div>
    <div class="container">
        <p class="fs-6 fw-lighter"><em>Processing time: <?= $search_results->getProcessingTimeMs() ?> ms</em></p>
    </div>
</div>
<?php include_once 'scroll-top.html'; ?>
</body>
</html>
