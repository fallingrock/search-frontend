<?php

use Model\Config;

require_once 'utility.php';

require_once 'vendor/autoload.php';

$config = Config::load();

$baseurl = $config->getString(Config::BASE_URL);

header("Location: $baseurl");
exit;
