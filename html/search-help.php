<!DOCTYPE html>
<html lang="en">
<head>
    <title>Search Help</title>
    <?php include_once 'global-headers.php'; ?>
</head>
<body>
<h1>Search Help</h1>
<hr/>
<div class="container">
    <div hx-get='/help-content.php?brief=1' hx-trigger='load'>Loading help &hellip;</div>
    <button class="btn btn-primary btn-sm" onclick="window.close()">Close</button>
</div>
</body>
</html>
