<?php

use Model\Config;
use PH7\JustHttp\StatusCode;
use Security\AuthManager;
use Security\Captcha;

require_once 'utility.php';

$config = Config::load();
$siteId = $config->getString(CAPTCHA_SITEID);

$authManager = new AuthManager();
$captcha = new Captcha();

http_response_code(StatusCode::FORBIDDEN);
header('Cache-Control: no-cache, no-store, must-revalidate');
header('Pragma: no-cache');
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <title>Verifying you are human</title>
    <?php require_once 'global-headers.php' ?>
    <script>
        window.CAP_CUSTOM_WASM_URL = '<?= $captcha->url ?>/assets/cap_wasm_bg.wasm';
        window.CAP_CUSTOM_HASHWX_URL = '<?= $captcha->url ?>/assets/hashwx.wasm';
    </script>
    <script src='<?= $captcha->widgetUrl ?>' crossorigin='anonymous'></script>
</head>
<body>
<div class="text-center">
    <h1>Verifying you are human</h1>
    <p>Due to apparent bot scraping, we have to verify you are human.</p>
    <p>This verification should happen (at most) every <?= getAuthLifetime() / (60 * 60) ?> hours.</p>
    <p>If you think this is an error, please contact <?= ADMIN_EMAIL ?>.</p>
    <noscript>
        <p class='text-bg-warning'>JavaScript is disabled in your browser. Please enable it to use this site
            properly.</p>
    </noscript>
</div>
<div class="card w-50 mx-auto">
    <div class="card-body mx-auto">Progress</div>
    <div class='card-body' id="progressContainer">
        <div id='progress'
             class='progress'
             role='progressbar'
             aria-valuenow='0'
             aria-valuemin='0'
             aria-valuemax='100'>
            <div class='progress-bar'></div>
        </div>
        <div id='error' class='alert alert-danger' role='alert' style='display: none;'></div>
    </div>
</div>

<script>
    function updateProgress(percentage) {
        // Clamp value between 0 and 100
        const value = String(Math.min(100, Math.max(0, percentage)));

        const container = document.getElementById('progress');
        const bar = container.querySelector('.progress-bar');

        // Update accessibility attribute on outer container
        container.setAttribute('aria-valuenow', value);

        // Update visual width and text label on inner bar
        bar.style.width = `${value}%`;
        bar.textContent = `${value}%`;
    }
</script>
<!--suppress JSUnresolvedReference -->
<script type='module'>
    const cap = new Cap({apiEndpoint: '<?= "$captcha->url/$captcha->siteId" ?>'});

    cap.addEventListener('progress', (e) => updateProgress(e.detail.progress));

    const options = {};
    const progressModal = $('#progressBar');
    // const progressModal = new bootstrap.Modal(document.getElementById('progressModal'), options);
    // progressModal.show();
    try {
        const {token} = await cap.solve();
        // progressModal.hide();

        const url = new URL(window.location.href);
        url.pathname = 'captcha-verify.php';
        url.searchParams.set('<?= CAP_TOKEN ?>', token);

        window.location.href = url.toString();
    } catch (err) {
        console.error(err.code, err.message);
        $('#error').text(err.message).show();
    }

</script>
<?php require_once 'global-footer.php' ?>
</body>
</html>
