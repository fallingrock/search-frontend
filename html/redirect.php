<?php

use Model\InputParms;

require_once 'utility.php';

const DEST_PATTERN = '/^[\\w\\d-]+\\/\\d{6}\\/msg\\d{5}\\.html$/';

if (!isset($_GET[PARM_DEST])) {
    fatalError("Invalid parameters");
}

loadEnvironment();

$baseurl = (string)$_ENV['BASE_URL'];

$scriptName = (string)$_SERVER['SCRIPT_NAME'];

$inputParms = new InputParms(INPUT_GET);
$target = $inputParms->getString(PARM_DEST);
// Not using this information at the moment.
//$metadataEncoded = (string)filter_input(INPUT_GET, PARM_METADATA) ?? '{}';
//$metadata = decodeMetadata($metadataEncoded);

validateDestination($target);

// log search click
updateCount(LINK_COUNT, $target);

header("Location: $baseurl/$target");
exit;
