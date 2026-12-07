<?php
declare(strict_types=1);

require_once 'utility.php';
require_once 'TermCloudService.php';
require_once 'TermCloudItem.php';
require_once 'ClickSource.php';

const TITLE = 'midrange.com Search Terms';
const MIN_FONT_PX = 20;
const MAX_FONT_PX = 60;
const CACHE_DURATION = 3600; // 1 hour

$lastUpdated = date("Y-m-d H:i:s", filemtime(SEARCH_TERM_COUNT));

// Prepare view data
$cloudTerms = TermCloudService::loadTerms();

$ts = gmdate('D, d M Y H:i:s', time() + CACHE_DURATION) . ' GMT';

header("Expires: $ts");
header('Pragma: cache');
header("Cache-Control: max-age=" . CACHE_DURATION . ", public");
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <title><?= TITLE ?></title>
    <?php include_once 'global-headers.php'; ?>
    <script async src="https://pagead2.googlesyndication.com/pagead/js/adsbygoogle.js?client=ca-pub-0370687112488491"
            crossorigin="anonymous"></script>
    <style>
        .term-cloud-word {
            word-break: break-word;
            overflow-wrap: anywhere;
            max-width: 100%;
            line-height: 1.2;
            text-decoration: none;
        }

        .term-cloud-word:hover,
        .term-cloud-word:focus {
            text-decoration: underline;
        }
    </style>
</head>
<body>
<header class="container">
    <div class="row">
        <h1><?= TITLE ?></h1>
        <hr/>
    </div>
    <div class="row">
        <p class="text-secondary">
            Top <?= count($cloudTerms) ?> search terms, sorted alphabetically &middot; size shows how often each was
            searched
            <i id='help-button'
               class='bi bi-question-circle'
               data-bs-toggle='modal'
               data-bs-target='#helpButtonModal'
               title='Term Cloud Help'></i>
        </p>
    </div>
</header>
<div class="container">
    <div class="d-flex flex-wrap align-items-baseline gap-3 p-4 border rounded bg-body-tertiary">
        <?php foreach ($cloudTerms as $item): ?>
            <a class="term-cloud-word link-underline link-underline-opacity-0 link-underline-opacity-75-hover"
               href="<?= $item->getLink() ?>"
               style="<?= $item->getStyle() ?>;"
               title="<?= $item->getTooltip() ?>"
               data-bs-toggle='tooltip'><?= $item->getTerm() ?></a>
        <?php endforeach; ?>
    </div>
</div>
<footer class="container mt-3">
    <p class="text-secondary">Last updated: <?= $lastUpdated ?></p>
</footer>
<!--suppress JSUnresolvedReference -->
<script>
    const tooltipProps = {
        placement: 'auto',
        delay: {'show': 500, 'hide': 100}
    };
    const tooltipTriggerList = document.querySelectorAll('[data-bs-toggle="tooltip"]');
    [...tooltipTriggerList].map(tooltipTriggerEl => new bootstrap.Tooltip(tooltipTriggerEl, tooltipProps));
</script>
<div class='modal fade' id='helpButtonModal' tabindex='-1' aria-labelledby='helpButtonModalLabel'
     aria-hidden='true'>
    <div class='modal-dialog'>
        <div class='modal-content'>
            <div class='modal-header'>
                <h1 class='modal-title fs-5' id='helpButtonModalLabel'>Search Term Cloud Help</h1>
                <button type='button' class='btn-close' data-bs-dismiss='modal'
                        aria-label='Close'></button>
            </div>
            <div class='modal-body' id='help-content-body'>
                <p><i class='bi bi-info-circle'></i>&nbsp;This page shows the top search terms, sorted
                    alphabetically. The size of the term shows
                    how often
                    it was searched. Only terms with more than one search are included.</p>
                <p><i class='bi bi-search'></i>&nbsp;When searching, each term is recorded individually except when
                    the
                    term is quoted, in which case the quoted text is considered the search term.</p>
                <p><i class='bi bi-cursor'></i>&nbsp;Hover over a search term to see how many times it was searched
                    .</p>
                <p><i class='bi bi-search'></i>&nbsp;Click on a term to search for it.</p>
                <p><i class='bi bi-envelope'></i>&nbsp;If you have questions or comments about this page, please
                    contact
                    david (at) midrange.com.</p>
            </div>
        </div>
    </div>
</div>
</body>
</html>
