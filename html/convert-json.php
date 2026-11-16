<?php

require_once 'utility.php';

$jsonString = file_get_contents('../search-term-count-1.json');

// 2. Decode the JSON string into an associative array
$data = json_decode($jsonString, true);

unlink(SEARCH_TERM_COUNT);

foreach ($data as $term => $count) {
    foreach (extractTerms($term) as $extractedTerm) {
        updateCount(SEARCH_TERM_COUNT, $extractedTerm);
    }
}
