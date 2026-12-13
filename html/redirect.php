<?php
require_once 'utility.php';

const DEST_PATTERN = '/^[\\w\\d-]+\\/\\d{6}\\/msg\\d{5}\\.html$/';

if (!isset($_GET[PARM_DEST])) {
    fatalError("Invalid parameters");
}

loadEnvironment();

$baseurl = (string)$_ENV['BASE_URL'];

$scriptName = (string)$_SERVER['SCRIPT_NAME'];

$target = (string)filter_input(INPUT_GET, PARM_DEST);
// Not using this information at the moment.
//$metadataEncoded = (string)filter_input(INPUT_GET, PARM_METADATA) ?? '{}';
//$metadata = decodeMetadata($metadataEncoded);

// Verify the destination is valid.
// Must be in the format of /<list>/<yyyymm>/msg<number>.html
// List names are only valid alphanumeric characters and dashes.
if (!preg_match(DEST_PATTERN, $target)) {
    fatalError("Invalid destination");
}

// log search click
updateCount(LINK_COUNT, $target);

header("Location: $baseurl/$target");
exit;
