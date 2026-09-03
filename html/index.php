<?php
require_once 'utility.php';

require_once 'vendor/autoload.php';

loadEnvironment();

$baseurl = (string)$_ENV['BASE_URL'];

header("Location: $baseurl");
exit;

