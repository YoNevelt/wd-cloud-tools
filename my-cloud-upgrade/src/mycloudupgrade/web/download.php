<?php
// My Cloud Upgrade - downloads the SSH key file or the profile as a file (the "Download" buttons).
// Only for a logged-in dashboard administrator, and only when the link is followed from this
// NAS's own pages (a plain GET cannot carry the API's X-MyCloudUpgrade header).
require __DIR__ . '/lib.php';

header('Cache-Control: no-store');
header('X-Content-Type-Options: nosniff');

$user = '';
$denied = mcu_check_admin($user);
if ($denied !== '' || !isset($_SERVER['REQUEST_METHOD']) || $_SERVER['REQUEST_METHOD'] !== 'GET' || !mcu_same_origin()) {
    http_response_code(403);
    header('Content-Type: text/plain; charset=utf-8');
    echo $denied !== '' ? $denied : 'Request refused.';
    exit;
}

$f = mcu_download_file(isset($_GET['what']) ? (string)$_GET['what'] : '');
if ($f === null) {
    http_response_code(404);
    header('Content-Type: text/plain; charset=utf-8');
    echo 'There is no such file yet.';
    exit;
}
header('Content-Type: application/octet-stream');
header('Content-Disposition: attachment; filename="' . $f['name'] . '"');
header('Content-Length: ' . strlen($f['text']));
echo $f['text'];
