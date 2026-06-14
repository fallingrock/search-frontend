<?php
if (basename(__FILE__) === basename($_SERVER['SCRIPT_FILENAME'])) {
    header('HTTP/1.1 403 Forbidden');
    die('Direct access not allowed.');
}

if ($_SERVER['SCRIPT_NAME'] === '/search-help.php') {
    $advancedClass = 'visually-hidden';
} else {
    $advancedClass = '';
}
?>
<ul class="text-start">
    <li>To search for a phrase, surround in double quotes. Example: "rpg procedure".
    </li>
    <li>To exclude a term or phrase from a search, preface with a minus sign. Example:
        rpg -procedure.
    </li>
    <li class="<?= $advancedClass; ?>">Infinite scroll allows you to scroll down to load new content without having to
        use the navigation buttons at
        the bottom.
    </li>
    <li class="<?= $advancedClass; ?>">To control advanced search options, click on the gear button <i
            class="bi bi-gear"></i> &hellip;
        <ul>
            <li>Limit the year content will searched through.</li>
            <li>Sort by date ascending or descending.</li>
        </ul>
    </li>
</ul>
