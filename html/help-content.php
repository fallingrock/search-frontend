<?php
$advancedClass = isset($_GET["brief"]) ? 'visually-hidden' : '';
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
                    <li>On: Return only pages that contain ALL of the terms.</li>
                </ul>
            </li>
        </ul>
    </li>
</ul>
<div class="text-start alert alert-info fw-lighter" role="alert">
    <p>Please note:</p>
    <p>The search engine is still under development. If you observe any issues, or have specific suggestions, please
        contact search-help (at) midrange.com.</p>
</div>
<p class="fw-lighter"><i class='bi bi-github'></i> The source for this site can be found on
    <a href="https://github.com/fallingrock/search-frontend" target="_blank">GitHub</a>
</p>
