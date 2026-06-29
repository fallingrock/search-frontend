<?php
if (basename(__FILE__) === basename($_SERVER['SCRIPT_FILENAME'])) {
    // reject if the user is trying to access the search page directly,
    http_response_code(404);
    exit(0);
}

if ($_SERVER['SCRIPT_NAME'] === '/search-help.php') {
    // if loaded from the stand alone help page, hide advanced options
    $advancedClass = 'visually-hidden';
} else {
    $advancedClass = '';
}
?>
<ul class="text-start">
    <li>To search for a phrase, surround in double quotes. Example: <code>"rpg procedure"</code>.</li>
    <li>To exclude a term or phrase from a search, preface with a minus sign. Example: <code>rpg -procedure</code>.</li>
    <li class="<?= $advancedClass; ?>">Infinite scroll allows you to scroll down to load new content without having to
        use the navigation buttons at the bottom.
    </li>
    <li class="<?= $advancedClass; ?>">To control advanced search options, click on the gear button <i
                class="bi bi-gear"></i> &hellip;
        <ul>
            <li>Limit the year content will searched through.</li>
            <li>Sort by date ascending or descending.</li>
            <li>Require All Terms
                <ul>
                    <li>Off: Return pages that contain ANY of the terms.</li>
                    <li>On: Return only pages that contain ALL of the terms.
                    </li>
                </ul>
            </li>
        </ul>
    </li>
</ul>
<div class="text-start alert alert-info" role="alert">
    <h4 class="alert-heading">NOTE:</h4>
    The search engine is still under development. If you observe any issues, or have specific suggestions, please
    contact david (at) midrange.com.
</div>
