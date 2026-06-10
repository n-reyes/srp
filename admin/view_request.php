<?php
// Reuse the requestor's view but with admin scope.
$_GET['admin'] = 1;
require __DIR__ . '/../requestor/view_request.php';
