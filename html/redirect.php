<?php
require_once 'utility.php';

const SEARCH_TERM_COUNT = '../search-term-count.json';
const LINK_COUNT = '../link-count.json';

if (!isset($_GET[PARM_DEST])) {
    fatalError("Invalid parameters");
}

loadEnvironment();

$baseurl = (string)$_ENV['BASE_URL'];

$scriptName = (string)$_SERVER['SCRIPT_NAME'];

$target = (string)filter_input(INPUT_GET, PARM_DEST);
$metadataEncoded = (string)filter_input(INPUT_GET, PARM_METADATA) ?? '{}';

$metadata = decodeMetadata($metadataEncoded);

// log search term
updateCount(SEARCH_TERM_COUNT, $metadata->query);
updateCount(LINK_COUNT, $target);

header("Location: $baseurl/$target");
exit;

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
