<?php

require_once 'vendor/autoload.php';

use Meilisearch\Client;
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

/**
 * Enumerates the possible sources of a click event.
 *
 * @package    ClickSource
 * @since      This enumeration is used to track the source of click events.
 *
 * @method string value() Gets the value of this enumeration.
 * @method static ClickSource[] values() Gets an array of all values in this enumeration.
 * @method static ClickSource|null valueOf(string $name) Gets the enumeration value for the specified name.
 *
 * @var string The string representation of the click source.
 */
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

/**
 * Retrieve boolean parameter value passed on get request
 *
 * @param string $var_name parameter name
 * @return bool true if parameter is set, false otherwise
 */
function getBoolean(string $var_name) : bool {
    return (bool)filter_input(INPUT_GET, $var_name, FILTER_VALIDATE_BOOLEAN);
}

/**
 * Retrieve integer parameter value passed on get request
 *
 * @param string $var_name parameter name
 * @return int integer value of parameter, otherwise default if passed, 0 if not passed.
 */
function getInteger(string $var_name, int $default = 0) : int {
    return (int)filter_input(INPUT_GET, $var_name, FILTER_VALIDATE_INT) ?: $default;
}

/**
 * Retrieve string parameter value passed on get request
 *
 * @param string $var_name parameter name
 * @return string value of parameter
 */
function getString(string $var_name) : string {
    return (string)filter_input(INPUT_GET, $var_name, FILTER_SANITIZE_FULL_SPECIAL_CHARS);
}

/**
 * Returns the provided keyword if the condition is met, otherwise returns an empty string.
 *
 * @param bool $condition The condition to check. If true, the keyword will be returned.
 * @param string $keyword The keyword to return if the condition is met.
 * @return string The keyword if the condition is met, otherwise an empty string.
 */
function condKeyword(bool $condition, string $keyword): string {
    return $condition ? $keyword : EMPTY_STRING;
}

/**
 * Retrieve Meilisearch client, set headers to return metadata and make sure connection is goood
 *
 * @return Client
 */
function getMsClient() : Client {

    loadEnvironment();

    $meilisearch_key = (string)$_ENV['MEILISEARCH_KEY'];
    $meilisearch_url = (string)$_ENV['MEILISEARCH_URL'];

    $httpHeaders = ['Meili-Include-Metadata' => 'true'];

    $guzzleClient = new GuzzleHttp\Client([
            'headers' => $httpHeaders
    ]);

    $msClient = new Meilisearch\Client($meilisearch_url, $meilisearch_key, $guzzleClient);

    if (!$msClient->isHealthy()) {
        fatalError("Meilisearch at $meilisearch_url not healthy");
    }

    return $msClient;
}

/**
 * Load environment from .env filer
 *
 * @return void
 */
function loadEnvironment(): void {
    static $alreadyRun = false;

    if ($alreadyRun) {
        return;
    }

    $alreadyRun = true;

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
 * @param array $metadata metadata to be encoded along with link
 * @return void This method does not return a value, as it outputs directly to the browser.
 */
function renderSearchResult(array $hit, bool $allLists, array $metadata = []): void {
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
        <a class="post-link" href="redirect.php?<?= $urlParms ?>"><?= $subject ?></a>
        &mdash; <span class="post-author"><?= $author ?></span> <?= $allLists ? "($postedTo)" : '' ?> <i><?= $datetime
            ?></i>
        <br>
        <span class="post-body"><?= $body ?></span>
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

/**
 * Handle fatal error by sending message to error log and emitting error message to browser
 *
 * @param string $error error message to log
 * @return void
 */
function fatalError(string $error): never {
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

/**
 * Returns an array of common search parameters used by the search engine.
 *
 * @return array An array containing the common search parameters.
 *               The array contains the following key-value pairs:
 *               - attributesToHighlight: An array of fields to highlight in search results.
 *               - attributesToRetrieve: An array of fields to retrieve from the search engine.
 *               - attributesToCrop: An array of fields to crop in search results.
 *               - cropLength: The length of the cropped field.
 *               - cropMarker: The marker to use when cropping a field.
 *               - highlightPreTag: The tag to use before highlighting a field.
 *               - highlightPostTag: The tag to use after highlighting a field.
 *               - showPerformanceDetails: A boolean indicating whether to show performance details.
 */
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

/**
 * Encodes metadata into a base64-encoded JSON string.
 *
 * @param array $metadata The metadata to be encoded.
 * @return string A base64-encoded JSON string representing the metadata.
 */
function encodeMetadata(array $metadata): string {
    if (empty($metadata)) {
        return '';
    }

    $json = json_encode($metadata, JSON_FORCE_OBJECT);
    return base64_encode($json);
}

/**
 * Decodes metadata from an encoded string.
 *
 * @param string $encoded The encoded metadata string.
 *
 * @return object The decoded metadata as a PHP object.
 */
function decodeMetadata(string $encoded): object {
    $json = base64_decode($encoded);

    return json_decode($json);
}

/**
 * Updates the term count in the specified JSON file.
 *
 * @param string $jsonFile The path to the JSON file to update.
 * @param string $term The term to update the count for.
 * @return void This method does not return a value.
 */
function updateCount(string $jsonFile, string $term): void {
    if (strlen($term) < 2) {
        return;
    }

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

function extractTerms(string $input): array {
    preg_match_all('/"([^"]*)"|(\S+)/', $input, $matches);

    return array_map(
        fn($quoted, $unquoted) => $quoted !== '' || $unquoted === ''
            ? $quoted
            : $unquoted,
        $matches[1],
        $matches[2]
    );
}
