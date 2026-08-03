<?php
require_once 'utility.php';

if (!isset($_GET[PARM_DEST])) {
    fatalError("Invalid parameters");
}

loadEnvironment();

$baseurl = (string)$_ENV['BASE_URL'];

$scriptName = (string)$_SERVER['SCRIPT_NAME'];

$target = (string)filter_input(INPUT_GET, PARM_DEST);
$metadataEncoded = (string)filter_input(INPUT_GET, PARM_METADATA) ?? '{}';

$metadata = decodeMetadata($metadataEncoded); // json_decode(urldecode($metadataEncoded));

// log information

header("Location: $baseurl/$target");
exit;

