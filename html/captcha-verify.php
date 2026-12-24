<?php

use PH7\JustHttp\StatusCode;
use Security\AuthManager;
use Security\Captcha;

require_once 'utility.php';

$authManager = new AuthManager();
$authorized = $authManager->isAuthorized();

$captcha = new Captcha();

$token = $_POST[CAP_TOKEN] ?? $_GET[CAP_TOKEN] ?? $_COOKIE[CAP_TOKEN] ?? '';

$sessionId = session_id();

if (!$authorized && $token !== '') {
    $siteKey = $captcha->siteKey;

    $options = [
        'http' => [
            'method' => 'POST',
            'header' => 'Content-Type: application/json',
            'content' => json_encode(['secret' => $siteKey, 'response' => $token]),
        ],
    ];

    $context = stream_context_create($options);
    $res = file_get_contents($captcha->getVerifyUrl(), false, $context);
    $authorized = json_decode($res, true)['success'] ?? false;

    if ($authorized) {
        getLogger()->info("Captcha verification succeeded: $sessionId");
        $authManager->authorize();
        $intendedUrl = $_SESSION[INTENDED_URL];
        unset($_SESSION[INTENDED_URL]);
        header("Location: $intendedUrl");
        exit();
    }
}

error_log("Captcha verification failed: $sessionId");
getLogger()->error("Captcha verification failed: $sessionId");
http_response_code(StatusCode::BAD_REQUEST);
header('Cache-Control: no-cache, no-store, must-revalidate');
header('Pragma: no-cache');
?>
<!DOCTYPE html>
<html lang='en'>
<head>
    <title>Captcha test failed!</title>
    <?php require_once 'global-headers.php'; ?>
</head>
<body>
<div class='text-center'>
    <h1 class='text-bg-danger'>Captcha test failed!</h1>
    <noscript>
        <p class='text-bg-warning'>JavaScript is disabled in your browser. Please enable it to use this site
            properly.</p>
    </noscript>
    <p>If you think this is an error, please contact <?= ADMIN_EMAIL ?></p>
    <p>Please reference this id: <?= $sessionId ?>.</p>
</div>
</body>
</html>
