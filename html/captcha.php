<?php

use PH7\JustHttp\StatusCode;
use Security\AuthManager;
use Security\Captcha;

require_once 'utility.php';

loadEnvironment();

$siteId = $_ENV[CAPTCHA_SITEID];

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
<form class='text-center' action="captcha-verify.php" method="post">
    <cap-widget required id='cap' data-cap-api-endpoint='<?= $captcha->url ?>/<?= $siteId ?>'></cap-widget>
    <button class='btn btn-primary' type="submit" id="submitbtn" data-cap-floating='#cap'
            data-cap-floating-position='bottom'>Click to continue
    </button>
</form>
<script src='<?= $captcha->widgetUrl ?>' crossorigin='anonymous'></script>
<script src='<?= $captcha->floatingUrl ?>' crossorigin='anonymous'></script>
<?php require_once 'global-footer.php' ?>
</body>
</html>
