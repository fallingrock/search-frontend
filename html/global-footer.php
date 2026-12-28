<?php

use Model\Config;

require_once 'utility.php';

const COOKIE_NAME_PREFIX = 'user_message_displayed-';

$config = Config::load();

$cookieId = $config->getString(Config::USER_MESSAGE_COOKIE_ID);
$cookieName = COOKIE_NAME_PREFIX . $cookieId;
$userMessage = $config->getString(Config::USER_MESSAGE_TEXT);

if ($cookieId === '' || $userMessage === '' || isset($_COOKIE[$cookieName])):
    echo('<!-- User message displayed cookie already exists. -->');
    return;
endif;

?>
<div class='toast-container position-fixed top-0 end-0 p-3'
     style='z-index: 1100;'>

    <div id='userMessageToast' class='toast show' role='alert'>
        <div class='toast-header'>
            <strong class='me-auto'>Notification</strong>
            <button type='button'
                    class='btn-close'
                    data-bs-dismiss='toast'></button>
        </div>

        <div class='toast-body'>
            <?= $userMessage ?>
        </div>
    </div>
</div>
<script src='https://cdn.jsdelivr.net/npm/js-cookie@3.0.8/dist/js.cookie.js'></script>
<script>
    $(function () {
        const cookieName = '<?= $cookieName ?>';

        // Remove obsolete cookies using the same prefix.
        const cookies = Cookies.get();
        $.each(cookies, removeCookie);

        function removeCookie(name, _) {
            if (name.startsWith('<?= COOKIE_NAME_PREFIX ?>') && name !== cookieName) {
                console.log(`Removing ${name}`);
                document.cookie =
                    `${name}=; max-age=0; path=/; SameSite=Lax`;
            }
        }

        // Set cookie for 1 days.
        Cookies.set(cookieName, true, {expires: 1});
    });
</script>
