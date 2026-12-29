<?php

use Model\ClickSource;
use Model\Config;
use Model\CountFile;
use Model\InputParms;
use Security\AuthManager;

require_once 'utility.php';

checkVisitorBlocked();

if (!isset($_GET[PARM_DEST])) {
    fatalError("Invalid parameters");
}

$config = Config::load();

$authManager = new AuthManager();
$authManager->checkAuthorization();

$baseurl = $config->getString(Config::BASE_URL);

$scriptName = (string)$_SERVER['SCRIPT_NAME'];

$inputParms = new InputParms(INPUT_GET);
$target = $inputParms->getString(PARM_DEST);
// Not using this information at the moment.
//$metadataEncoded = (string)filter_input(INPUT_GET, PARM_METADATA) ?? '{}';
//$metadata = decodeMetadata($metadataEncoded);

validateDestination($target);

// log search click
CountFile::LINKS()->update($target);

$dest = "$baseurl/$target?" . http_build_query([PARM_SOURCE => ClickSource::SEARCH->value]);

header("Location: $dest");
exit;
