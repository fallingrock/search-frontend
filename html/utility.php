<?php

require_once 'vendor/autoload.php';

use PH7\JustHttp\StatusCode;

const FIELD_SUBJECT = 'subject';
const FIELD_BODY = 'body';
const FIELD_URL = 'url';
const FIELD_AUTHOR = 'author';
const FIELD_LISTNAME = 'listname';
const FIELD_DATETIME = 'datetime';
const FIELD_YEAR = 'year';
const FIELD_FORMATTED = '_formatted';

const MS_SORT = 'sort';
const MS_FILTER = 'filter';
const MS_FACETS = 'facets';
const MS_HITS_PER_PAGE = 'hitsPerPage';
const MS_PAGE = 'page';
const MS_MATCHING_STRATEGY = 'matchingStrategy';

const PARM_QUERY = 'query';
const PARM_LISTS = 'lists';
const PARM_YEARS = 'years';
const PARM_FROM_PAGER = 'fromPager';
const PARM_LISTNAME = 'listname';
const PARM_PAGE = 'page';
const PARM_INFINITE_SCROLL = 'infiniteScroll';
const PARM_DATE_LIMIT = 'dateLimit';
const PARM_DATE_SORT = 'dateSort';
const PARM_SHOW_ADVANCED = 'showAdvanced';
const PARM_REQUIRE_ALL = 'requireAll';
const PARM_DEST = 'dest';
const PARM_METADATA = 'metadata';
const PARM_SOURCE = 'src';
const PARM_NO_COUNT = 'nocount';

const MAX_LINKS_ON_PAGER = 10;
const LAST_YEAR = 1997;
const SORTED_ASC = 'asc';
const SORTED_DESC = 'desc';

const EMPTY_STRING = '';

const SEARCH_TERM_COUNT = '../search-term-count.json';
const LINK_COUNT = '../link-count.json';

const MAX_CLOUD_SEARCH_TERMS = 100;

const LISTNAME_ALL = 'all';

enum ClickSource: string {
    case PAGER = "pager";
    case CLOUD = "cloud";
    case INFSCROLL = "infscroll";
    case TOP = "top";
    case LIST = "list";
    case LIST_INDEX = "list-index";
    case SEARCH_ALL = "search-all";
    case SUPER_SEARCH = "super-search";
    case UNKNOWN = "unknown";

    private const array EXCLUDED_FROM_LOGGING = [self::PAGER, self::INFSCROLL];

    private static function isCountingDisabled(): bool {
        return isset($_GET[PARM_NO_COUNT]);
    }

    public function isLogged(): bool {
        return !self::isCountingDisabled() && !in_array($this, self::EXCLUDED_FROM_LOGGING);
    }
}

function condKeyword(bool $condition, string $keyword): string {
    return $condition ? $keyword : EMPTY_STRING;
}

function getMsClient() {

    loadEnvironment();

    $meilisearch_key = (string)$_ENV['MEILISEARCH_KEY'];
    $meilisearch_url = (string)$_ENV['MEILISEARCH_URL'];

    $httpHeaders = ['Meili-Include-Metadata' => 'true'];

    $guzzleClient = new GuzzleHttp\Client([
        'headers' => $httpHeaders
    ]);

    $msClient = new Meilisearch\Client($meilisearch_url, $meilisearch_key, $guzzleClient);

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

    return $msClient;
}

function loadEnvironment(): void {
    $dotenv = Dotenv\Dotenv::createImmutable(__DIR__ . '/../');
    try {
        $dotenv->load();
        $dotenv->required(['MEILISEARCH_KEY', 'MEILISEARCH_URL', 'VALID_LISTS', 'BASE_URL']);
    } catch (Exception $e) {
        fatalError("Error loading environment variables: {$e->getMessage()}");
    }
}

/**
 * Renders a search result item as an HTML list element.
 *
 * @param array $hit An associative array representing a single search result.
 *                   The array is expected to contain the following keys:
 *                   - FIELD_URL: The URL of the post (string).
 *                   - FIELD_AUTHOR: The author of the post (string).
 *                   - FIELD_LISTNAME: The name of the list or category the post belongs to (string).
 *                   - FIELD_SUBJECT: The subject or title of the post (string).
 *                   - FIELD_BODY: The body or content of the post (string).
 *                   - FIELD_DATETIME: The datetime of when the post was made (string).
 *
 * @return void This method does not return a value, as it outputs directly to the browser.
 */
function renderSearchResult(array $hit, array $metadata = []): void {
    global $dateFormatter;

    // all values are trusted, meilisearch is providing the content
    $post_url = (string)$hit[FIELD_URL];
    $author = htmlspecialchars(trim($hit[FIELD_AUTHOR]));
    $postedTo = htmlspecialchars($hit[FIELD_LISTNAME]);
    $formatted = $hit[FIELD_FORMATTED];
    $subject = trim($formatted[FIELD_SUBJECT]);
    $body = trim($formatted[FIELD_BODY]);

    try {
        $datetime = $dateFormatter->format(new DateTime($hit[FIELD_DATETIME]));
    } catch (Exception) {
        $datetime = '';
    }

    $urlParms = http_build_query([
        PARM_DEST => $post_url,
        PARM_METADATA => encodeMetadata($metadata),
    ]);

    ?>
    <li class="post">
        <a href="redirect.php?<?= $urlParms ?>"><?= $subject ?></a>
        &mdash; <?= $author ?> (<?= $postedTo ?>) <i><?= $datetime ?></i>
        <br>
        <?= $body ?>
    </li>
    <?php
}

/**
 * Logs the search query details to a CSV file if certain conditions are met.
 *
 * @param string $message An optional message to include in the log entry.
 * @return void This method does not return a value.
 */
function logSearch(string $message = ''): void {
    global $listname, $page, $source, $query;

    if (strlen($query) === 0 || $page > 1 || !$source->isLogged()) {
        return;
    }

    // first page, log query
    $location = $_SERVER['HTTP_CF_IPCOUNTRY'] ?? '';
    $language = $_SERVER['HTTP_ACCEPT_LANGUAGE'] ?? '';
    $userAgent = $_SERVER['HTTP_USER_AGENT'] ?? 'Unknown';
    $remoteHost = $_SERVER['REMOTE_HOST'] ?? $_SERVER['REMOTE_ADDR'];
    $currentDate = date('Y-m-d H:i:s');
    $text = sprintf("%s,%s,\"%s\",%s,\"%s\",%s,%s,%s\n", $currentDate, $listname, $query, $remoteHost, $userAgent,
        $message, $location, $language);
    file_put_contents("../querylog.csv", $text, FILE_APPEND);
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

    $half = (int)floor($maxLinks / 2);
    $start = max(1, $currentPage - $half);
    $end = min($totalPages, $start + $maxLinks - 1);

    if (($end - $start + 1) < $maxLinks) {
        $start = max(1, $end - $maxLinks + 1);
    }

    $url = fn(int $page) => str_replace('{page}', $page, $urlPattern);

    $html = <<<BEGIN
<nav aria-label="Page navigation">
<ul class="pagination justify-content-center">
BEGIN;

    if ($currentPage <= 1) {
        $html .= '<li class="page-item disabled"><span class="page-link">&laquo;&nbsp;Prev</span></li>';
    } else {
        $html .= "<li class='page-item'><a rel='noreferrer' class='page-link' href=\"{$url($currentPage - 1)}\">&laquo;&nbsp;Prev</a></li>";
    }

    if ($start > 1) {
        $html .= "<li class='page-item $responsive'><a rel='noreferrer' class='page-link' href=\"{$url(1)}\">1</a></li>";
        if ($start > 2) {
            $html .= "<li class='ellipsis $responsive'><span class='page-link'>&hellip;</span></li>";
        }
    }

    for ($i = $start; $i <= $end; $i++) {
        if ($i === $currentPage) {
            $html .= "<li class=\"page-item active\"><span class=\"page-link\">$i</span></li>";
        } else {
            $html .= "<li class='page-item $responsive'><a rel='noreferrer' class='page-link' href=\"{$url($i)}\">$i</a></li>";
        }
    }

    if ($end < $totalPages) {
        if ($end < $totalPages - 1) {
            $html .= "<li class='ellipsis $responsive'><span class='page-link'>&hellip;</span></li>";
        }
        $html .= "<li class='page-item $responsive'><a rel='noreferrer' class='page-link' href=\"{$url($totalPages)}\">$totalPages</a></li>";
    }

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

function fatalError(string $error): void {
    error_log($error);

    if (ob_get_level()) {
        ob_end_clean();
    }

    http_response_code(StatusCode::INTERNAL_SERVER_ERROR);
    ?>
    <h1><?= StatusCode::INTERNAL_SERVER_ERROR ?> Internal Server Error</h1>
    <p>Something went wrong on our end. Please try again later.</p>
    <p>If this continues, please contact david (at) midrange.com.</p>
    <?php
    exit;
}

function getDateFormatter(): IntlDateFormatter {
    $locale = $_SERVER['HTTP_ACCEPT_LANGUAGE'] ?? 'en-US';
// e.g. "en-US,en;q=0.9,fr;q=0.8"

// Grab the primary locale
    $primaryLocale = explode(',', $locale)[0]; // "en-US"

    return new IntlDateFormatter(
        $primaryLocale,
        IntlDateFormatter::SHORT, // date style
        IntlDateFormatter::NONE   // time style
    );
}

function getCommonSearchParms(): array {
    return [
        'attributesToHighlight' => [FIELD_SUBJECT, FIELD_BODY],
        'attributesToRetrieve' => [FIELD_URL, FIELD_AUTHOR, FIELD_LISTNAME, FIELD_DATETIME],
        'attributesToCrop' => [FIELD_BODY],
        'cropLength' => 30,
        'cropMarker' => '&hellip;',
        'highlightPreTag' => '<mark>',
        'highlightPostTag' => '</mark>',
        'showPerformanceDetails' => false,
    ];
}

function encodeMetadata(array $metadata): string {
    if (empty($metadata)) {
        return '';
    }

    $json = json_encode($metadata, JSON_FORCE_OBJECT);
    return base64_encode($json);
}

function decodeMetadata(string $encoded) {
    $json = base64_decode($encoded);

    return json_decode($json);
}

function updateCount(string $jsonFile, string $term): void {
    $term = mb_strtolower(trim($term));
    if (strlen($term) === 0) {
        return;
    }

    $fp = fopen($jsonFile, 'c+');
    if ($fp === false) {
        throw new RuntimeException("Unable to open $jsonFile");
    }

    try {
        if (!flock($fp, LOCK_EX)) {
            throw new RuntimeException("Unable to lock $jsonFile");
        }

        $size = filesize($jsonFile);
        $raw = $size > 0 ? fread($fp, $size) : EMPTY_STRING;
        $terms = strlen($raw) > 0 ? json_decode($raw, true) : [];

        if (!is_array($terms)) {
            $terms = [];
        }

        $terms[$term] = ($terms[$term] ?? 0) + 1;

        ksort($terms);

        $encoded = json_encode($terms, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES);

        ftruncate($fp, 0);
        rewind($fp);
        fwrite($fp, $encoded);
        fflush($fp);
    } finally {
        flock($fp, LOCK_UN);
        fclose($fp);
    }
}
