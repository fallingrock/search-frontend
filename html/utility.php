<?php

require_once 'vendor/autoload.php';

use Dotenv\Dotenv;
use PH7\JustHttp\StatusCode;

const QUERY_PARAM = 'query';
const LISTS_PARM = 'lists';
const YEARS_PARM = 'years';
const FROM_PAGER_PARM = 'fromPager';
const LISTNAME_PARM = 'listname';
const PAGE_PARM = 'page';
const INFINITE_SCROLL_PARM = 'infiniteScroll';
const DATE_LIMIT_PARM = 'dateLimit';
const DATE_SORT_PARM = 'dateSort';
const SHOW_ADVANCED_PARM = 'showAdvanced';
const REQUIRE_ALL_PARAM = 'requireAll';

const MAX_LINKS_ON_PAGER = 10;
const LAST_YEAR = 1997;
const SORTED_ASC = 'asc';
const SORTED_DESC = 'desc';

function loadEnvironment(): void {
    $dotenv = Dotenv::createImmutable(__DIR__ . '/../');
    try {
        $dotenv->load();
        $dotenv->required(['MEILISEARCH_KEY', 'MEILISEARCH_URL', 'VALID_LISTS', 'BASE_URL']);
    } catch (Exception $e) {
        fatalError("Error loading environment variables: {$e->getMessage()}");
    }
}

function renderSearchResult(array $hit): void {
    global $baseurl, $dateFormatter;

    // all values are trusted, meilisearch is providing the content
    $post_url = (string)$hit['url'];
    $author = htmlspecialchars(trim($hit['author']));
    $postedTo = htmlspecialchars($hit['listname']);
    $formatted = $hit['_formatted'];
    $subject = trim($formatted['subject']);
    $body = trim($formatted['body']);

    try {
        $datetime = $dateFormatter->format(new DateTime($hit['datetime']));
    } catch (Exception) {
        $datetime = '';
    }
    ?>
    <li class="post">
        <a href="<?= $baseurl ?>/<?= $post_url; ?>"><?= $subject ?></a>
        &mdash; <?= $author ?> (<?= $postedTo ?>) <i><?= $datetime ?></i>
        <br>
        <?= $body ?>
    </li>
    <?php
}

function logSearch(string $message = ''): void {
    global $listname, $page, $fromPager, $query;

    if (strlen($query) === 0 || $page > 1 || $fromPager) {
        return;
    }

    // first page, log query
    $userAgent = $_SERVER['HTTP_USER_AGENT'] ?? 'Unknown';
    $remoteHost = $_SERVER['REMOTE_HOST'] ?? $_SERVER['REMOTE_ADDR'];
    $currentDate = date('Y-m-d H:i:s');
    $text = sprintf("%s,%s,\"%s\",%s,\"%s\",%s\n", $currentDate, $listname, $query, $remoteHost, $userAgent,
        $message);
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
