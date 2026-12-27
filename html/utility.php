<?php

require_once 'vendor/autoload.php';

use GuzzleHttp\Psr7\Response;
use Meilisearch\Client;
use Meilisearch\Endpoints\Indexes;
use Model\Config;
use Monolog\Handler\StreamHandler;
use Monolog\Level;
use Monolog\Logger;
use PH7\JustHttp\StatusCode;
use Psr\Log\LoggerInterface;

const ADMIN_KEY = 'ADMIN_KEY';
const MEILISEARCH_KEY = 'MEILISEARCH_KEY';
const MEILISEARCH_URL = 'MEILISEARCH_URL';

const FIELD_SUBJECT = 'subject';
const FIELD_BODY = 'body';
const FIELD_URL = 'url';
const FIELD_ID = 'id';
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
const PARM_CAPTCHA_TEST = 'auth_test';

const MAX_LINKS_ON_PAGER = 10;
const LAST_YEAR = 1997;
const SORTED_ASC = 'asc';
const SORTED_DESC = 'desc';

const EMPTY_STRING = '';

const SEARCH_TERM_COUNT = '../search-term-count.json';
const LINK_COUNT = '../link-count.json';

const MAX_CLOUD_SEARCH_TERMS = 100;

const LISTNAME_ALL = 'all';

const ARCHIVE_BASE = 'https://archive.midrange.com/';

const DEST_PATTERN = '/^[\\w\\d-]+\\/\\d{6}\\/msg\\d{5}\\.html$/';

const AUTH_LIFETIME = 'AUTH_LIFETIME';
const AUTHORIZED = 'authorized';
const CAP_TOKEN = 'cap-token';
const INTENDED_URL = 'intended-url';
const ADMIN_EMAIL = 'search-help (at) midrange.com';

const CAPTCHA_ENABLED = 'CAPTCHA_ENABLED';
const CAPTCHA_SITEKEY = 'CAPTCHA_SITEKEY';
const CAPTCHA_SITEID = 'CAPTCHA_SITEID';
const CAPTCHA_URL = 'CAPTCHA_URL';
const CAPTCHA_WIDGET_URL = 'CAPTCHA_WIDGET_URL';
const CAPTCHA_FLOATING_URL = 'CAPTCHA_FLOATING_URL';

const CAPTCHA_USE_GATE = 'CAPTCHA_USE_GATE';

const USER_MESSAGE_COOKIE_ID = 'USER_MESSAGE_COOKIE_ID';
const USER_MESSAGE_TEXT = 'USER_MESSAGE_TEXT';

startSession();

function startSession(): void {
    $lifetime = getAuthLifetime();

    // 1. Set server-side garbage collection lifetime
    ini_set('session.gc_maxlifetime', $lifetime);
    ini_set('session.save_path', __DIR__ . '/../sessions');

    // 2. Start the session
    session_start();

    // 3. Manually refresh the browser cookie's expiration time
    $sessionName = session_name();
    $sessionID = session_id();
    $cookieOpts = [
        'expires' => time() + $lifetime,
        'path' => '/',
        'secure' => isset($_SERVER['HTTPS']),
        'httponly' => true,    // Recommended: prevent JS access
        'samesite' => 'Lax'    // Recommended: CSRF protection
    ];
    $result = setcookie($sessionName, $sessionID, $cookieOpts);

    if (!$result) {
        error_log('Failed to set cookie');
    }
}

/**
 * Retrieve the authentication lifetime from the configuration.
 *
 * @return int The authentication lifetime in seconds.
 */
function getAuthLifetime(): int {
    $config = Config::load();
    return $config->getInt(AUTH_LIFETIME) ?: 86400;
}

/**
 * Verify the destination is valid.
 * Must be in the format of <pre>/<list>/<yyyymm>/msg<number>.html</pre>
 * List names are only valid alphanumeric characters and dashes.
 * @param string $dest destination path
 * @return void
 */
function validateDestination(string $dest): void {
    if (!preg_match(DEST_PATTERN, $dest)) {
        fatalError("Invalid destination $dest");
    }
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
 * Returns the Meilisearch index for lists.
 *
 * @param string $key optional api key to use instead of the one configured
 *
 * @return Indexes
 */
function getListIndex(string $key = ''): Indexes {
    return getMsClient($key)->index('lists');
}

/**
 * Retrieve Meilisearch client, set headers to return metadata and make sure connection is good
 *
 * @param string $key optional api key to use instead of the one configured
 *
 * @return Client
 */
function getMsClient(string $key = ''): Client {

    $config = Config::load();

    $meilisearch_key = $key ?: $config->getString(MEILISEARCH_KEY);
    $meilisearch_url = $config->getString(MEILISEARCH_URL);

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
 * @return void This method does not return a value, as it outputs directly to the browser.
 */
function renderSearchResult(array $hit, bool $allLists): void {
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
//            PARM_METADATA => encodeMetadata($metadata),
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

    $url = fn(int $page) => str_replace('{page}', (string)$page, $urlPattern);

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
 * @param int $statusCode optional status code to emit to browser, defaults to INTERNAL_SERVER_ERROR
 * @return never
 */
function fatalError(string $error, int $statusCode = StatusCode::INTERNAL_SERVER_ERROR): never {
    error_log($error);
    getLogger()->error("$statusCode - $error");

    if (ob_get_level()) {
        ob_end_clean();
    }

    http_response_code($statusCode);
    $message = new Response($statusCode)->getReasonPhrase();
    ?>
    <h1><?= "$statusCode $message" ?></h1>
    <?php if ($statusCode === StatusCode::INTERNAL_SERVER_ERROR) : ?>
        <p>Something went wrong, probably on our end. Please try again later.</p>
        <p>If this continues, please contact <?= ADMIN_EMAIL ?>.</p>
    <?php
    endif;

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
        'attributesToRetrieve' => [FIELD_ID, FIELD_URL, FIELD_AUTHOR, FIELD_LISTNAME, FIELD_DATETIME],
            'attributesToCrop' => [FIELD_BODY],
            'cropLength' => 30,
            'cropMarker' => '&hellip;',
            'highlightPreTag' => '<mark>',
            'highlightPostTag' => '</mark>',
            'showPerformanceDetails' => false,
    ];
}

function insertAdsense(): void {
    $config = Config::load();
    $adsenseId = $config->getString('ADSENSE_ID');
    if (strlen($adsenseId) > 0) {
        ?>
        <script async
                src="https://pagead2.googlesyndication.com/pagead/js/adsbygoogle.js?client=<?= $adsenseId ?>"
                crossorigin="anonymous"></script>
        <?php
    }
}

/**
 * Encodes metadata into a base64-encoded JSON string.
 *
 * @param array $metadata The metadata to be encoded.
 * @return string A base64-encoded JSON string representing the metadata.
 * @noinspection PhpUnused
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
 * @noinspection PhpUnused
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

/**
 * Extracts search terms from the given input string, preserving quoted phrases as single terms.
 *
 * @param string $input The input string to parse for terms. Text enclosed in double quotes is treated as
 *                      a single term, while unquoted text is split by whitespace.
 * @return array An array of extracted terms.
 */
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

function getLogger(): LoggerInterface {
    static $logger;

    if ($logger === null) {
        $handler = new StreamHandler(__DIR__ . '/../logs/search_log', Level::Info);
        $logger = new Logger(name: 'search', handlers: [$handler]);
    }

    return $logger;
}
