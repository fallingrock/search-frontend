<?php

// This page should only be loaded if the user has not already been authorized.

use Model\Config;
use PH7\JustHttp\StatusCode;
use Security\AuthManager;
use Security\Captcha;

require_once 'utility.php';

$config = Config::load();
$siteId = $config->getString(Config::CAPTCHA_SITEID);

$authManager = new AuthManager();
$captcha = new Captcha();

getLogger()->debug('Captcha page loaded');

http_response_code(StatusCode::FORBIDDEN);
header('Cache-Control: no-cache, no-store, must-revalidate');
header('Pragma: no-cache');
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <title>Verifying you are human</title>
    <?php require_once 'global-headers.php' ?>
    <?php $captcha->insertJavascript() ?>
</head>
<body>
<div class="text-center">
    <h1>Verifying you are human</h1>
    <p>Due to bot scraping, we have to verify you are human.</p>
    <p>This verification should happen (at most) every <?= $authManager->getAuthLifetime() / (60 * 60) ?> hours.</p>
    <p>If you think this is an error, please contact <?= ADMIN_EMAIL ?>.</p>
    <noscript>
        <p class='text-bg-warning'>JavaScript is disabled in your browser. Please enable it to use this site
            properly.</p>
    </noscript>
</div>
<div class="card w-50 mx-auto">
    <div class="card-body mx-auto">Progress</div>
    <div class='card-body' id="progressContainer">
        <div class='progress'>
            <div id='progressBar'
                 class='progress-bar'
                 role='progressbar'
                 style='width: 0'
                 aria-valuenow='0'
                 aria-valuemin='0'
                 aria-valuemax='100'>
                0%
            </div>
        </div>
        <div id='error' class='alert alert-danger text-center' role='alert' style='display: none;'></div>
    </div>
</div>

<script>
    function updateProgress(percentage) {
        // Clamp value between 0 and 100
        const percent = Math.max(0, Math.min(100, percentage));

        const precentValue = percent + "%";
        $('#progressBar').width(precentValue)
                         .attr('aria-valuenow', percent)
                         .text(precentValue);
    }
</script>
<!--suppress JSUnresolvedReference -->
<script type='module'>
    const cap = new Cap({apiEndpoint: '<?= "$captcha->url/$captcha->siteId" ?>'});

    cap.addEventListener('progress', (e) => updateProgress(e.detail.progress));

    try {
        const {token} = await cap.solve();

        const url = new URL(window.location.href);
        url.pathname = 'captcha-verify.php';
        url.searchParams.set('<?= CAP_TOKEN ?>', token);

        window.location.href = url.toString();
    } catch (err) {
        console.error(err.code, err.message);
        $('#error').text(err.message)
                   .show();
    }
</script>
</body>
</html>
