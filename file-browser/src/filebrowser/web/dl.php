<?php
// File Browser - downloads and previews.
//   dl.php?loc=<id>&path=<folder>&name=<file>[&inline=1]   one file, streamed, with resume (Range)
//   dl.php?loc=<id>&path=<folder>&names[]=a&names[]=b        several items (or a folder) as one .tar, streamed
//   &as=<user>: an administrator working as that user (with that user's rights)
// Only for the signed-in user, only inside their locations. Shown in the browser (inline) only for kinds that
// cannot run scripts on this site; everything else is a download.
ini_set('display_errors', '0');
require __DIR__ . '/lib.php';
// PHP may still have older copies of these files in its cache right after an update: then drop them
if (!defined('FB_BUILD') || FB_BUILD !== 28) {
    if (function_exists('opcache_invalidate')) foreach (glob(__DIR__ . '/*.php') ?: array() as $f) @opcache_invalidate($f, true);
    http_response_code(503);
    header('Content-Type: text/plain; charset=utf-8');
    echo 'The File Browser was just updated. Please reload the page.';
    exit;
}

function fb_dl_fail($code, $msg)
{
    http_response_code($code);
    header('Content-Type: text/plain; charset=utf-8');
    header('X-Content-Type-Options: nosniff');
    echo $msg;
    exit;
}

$how = '';
$user = fb_current_user($how);
if ($user === '') fb_dl_fail(403, 'Please sign in to the File Browser first.');
if (isset($_GET['as']) && $_GET['as'] !== '') {                    // an administrator working as another user
    $error = '';
    $user = fb_act_as($user, (string)$_GET['as'], $error);
    if ($user === '') fb_dl_fail(403, $error);
}
@set_time_limit(0);
$loc = isset($_GET['loc']) ? (string)$_GET['loc'] : '';
$path = isset($_GET['path']) ? (string)$_GET['path'] : '';
$error = '';
$why = '';
$locInfo = null;
$dir = fb_resolve($user, $loc, $path, $error, $locInfo);
if ($dir === null) fb_dl_fail(404, $error);

$names = isset($_GET['names']) && is_array($_GET['names']) ? array_values($_GET['names']) : array();
if (isset($_GET['name'])) {
    $p = fb_child($user, $dir, (string)$_GET['name'], $locInfo, $error);
    if ($p === null) fb_dl_fail(404, $error);
    $real = realpath($p);
    if ($real === false || !fb_inside($real, $locInfo['path'])) fb_dl_fail(404, 'Not found.');
    if (is_dir($real)) $names = array((string)$_GET['name']);
    elseif (!fb_unix_can($user, $real, 'r', $why)) fb_dl_fail(403, fb_unix_msg($user, $why));
}

if ($names) {
    // several items, or a folder: one tar, made on the fly (links are stored as links)
    foreach ($names as $n) {
        $p = fb_child($user, $dir, (string)$n, $locInfo, $error);
        if ($p === null || (!file_exists($p) && !is_link($p))) fb_dl_fail(404, $error !== '' ? $error : 'Not found: ' . $n);
    }
    $tarName = count($names) === 1 ? $names[0] . '.tar' : ($path === '' ? $locInfo['label'] : basename($dir)) . '.tar';
    header('Content-Type: application/x-tar');
    header("Content-Disposition: attachment; filename*=UTF-8''" . rawurlencode($tarName));
    header('X-Content-Type-Options: nosniff');
    header('Cache-Control: no-store');
    while (ob_get_level()) ob_end_flush();
    $admin = $user;                                     // (the walk checks Linux's rights for this user)
    // list everything first, so the exact size is known: the browser then shows the total and the time left.
    // Nothing is written on the NAS - the tar is made while it downloads; cancelling the download stops it.
    $list = array();
    $total = 0;
    $ok = true;
    foreach ($names as $n) if ($ok) $ok = fb_tar_collect($dir . '/' . $n, $n, $admin, $list, $total);
    if ($ok) {
        header('Content-Length: ' . ($total + 1024));
        foreach ($list as $e) fb_tar_send($e);
    } else {
        foreach ($names as $n) fb_tar_add($dir . '/' . $n, $n, $admin);       // very many files: without a size
    }
    echo str_repeat("\0", 1024);
    exit;
}

// --- tar (ustar with GNU long names and sizes over 8 GB), written as it goes --------------------
function fb_tar_num($v, $len)
{
    $v = (float)$v;                                     // floats: sizes over 2 GB on a 32-bit PHP
    $o = '';
    if ($v < pow(8, $len - 1)) {
        for ($i = 0; $i < $len - 1; $i++) { $o = chr(48 + fb_bmod($v, 8)) . $o; $v = floor($v / 8); }
        return $o . "\0";
    }
    for ($i = 0; $i < $len - 1; $i++) { $o = chr(fb_bmod($v, 256)) . $o; $v = floor($v / 256); }   // base-256 for large sizes
    return "\x80" . $o;
}

function fb_tar_header($name, $type, $size, $mtime, $mode, $link)
{
    $h = str_pad(substr($name, 0, 100), 100, "\0") . fb_tar_num($mode & 07777, 8) . fb_tar_num(0, 8) . fb_tar_num(0, 8)
        . fb_tar_num($size, 12) . fb_tar_num($mtime, 12) . '        ' . $type . str_pad(substr($link, 0, 100), 100, "\0")
        . "ustar\0" . '00' . str_pad('', 32, "\0") . str_pad('', 32, "\0") . str_pad('', 16, "\0") . str_pad('', 155, "\0");
    $h = str_pad($h, 512, "\0");
    $sum = 0;
    for ($i = 0; $i < 512; $i++) $sum += ord($h[$i]);
    return substr_replace($h, str_pad(decoct($sum), 6, '0', STR_PAD_LEFT) . "\0 ", 148, 8);
}

function fb_tar_long($kind, $s)
{
    $d = $s . "\0";
    echo fb_tar_header('././@LongLink', $kind, strlen($d), 0, 0644, '');
    echo str_pad($d, (int)ceil(strlen($d) / 512) * 512, "\0");
}

// what goes into the tar, and its size; false when there are too many entries to keep in memory
function fb_tar_collect($p, $name, $user, &$list, &$total)
{
    if (count($list) >= 200000) return false;
    $admin = fb_user_is_admin($user);
    if (!$admin && fb_is_vetoed(basename($p))) return true;
    $l = @lstat($p);
    if ($l === false) return true;
    // what Linux does not let the user read is left out (as when they copy it themselves)
    if (!$admin && ($l['mode'] & 0170000) !== 0120000 && !fb_unix_here($user, $p, ($l['mode'] & 0170000) === 0040000 ? 'rx' : 'r')) return true;
    $t = $l['mode'] & 0170000;
    if ($t === 0120000) {
        $e = array('k' => '2', 'n' => $name, 'link' => (string)@readlink($p), 'm' => $l['mtime'], 'mode' => 0777, 's' => 0);
    } elseif ($t === 0040000) {
        $e = array('k' => '5', 'n' => $name . '/', 'link' => '', 'm' => $l['mtime'], 'mode' => $l['mode'], 's' => 0);
    } elseif ($t === 0100000) {
        $e = array('k' => '0', 'n' => $name, 'p' => $p, 'link' => '', 'm' => $l['mtime'], 'mode' => $l['mode'], 's' => fb_stat_size($l, $p));
    } else {
        return true;                                    // devices, pipes, sockets: left out
    }
    $list[] = $e;
    $total += fb_tar_long_size($e['n']) + fb_tar_long_size($e['link']) + 512 + ceil($e['s'] / 512) * 512;
    if ($e['k'] === '5') {
        $d = @scandir($p);
        if ($d) foreach ($d as $n) if ($n !== '.' && $n !== '..' && !fb_tar_collect($p . '/' . $n, $name . '/' . $n, $user, $list, $total)) return false;
    }
    return true;
}

// one entry, exactly as counted: a file that changed size meanwhile is cut or padded
function fb_tar_send($e)
{
    if (connection_aborted()) exit;
    if (strlen($e['n']) > 100) fb_tar_long('L', $e['n']);
    if (strlen($e['link']) > 100) fb_tar_long('K', $e['link']);
    echo fb_tar_header($e['n'], $e['k'], $e['s'], $e['m'], $e['mode'], $e['link']);
    if ($e['k'] !== '0') return;
    $left = $e['s'];
    $fh = @fopen($e['p'], 'rb');
    while ($fh && $left > 0) {
        $b = fread($fh, (int)min(262144, $left));
        if ($b === false || $b === '') break;
        echo $b;
        $left -= strlen($b);
        flush();
        if (connection_aborted()) exit;
    }
    if ($fh) fclose($fh);
    if ($left > 0) echo str_repeat("\0", $left);
    if (fb_bmod($e['s'], 512)) echo str_repeat("\0", 512 - fb_bmod($e['s'], 512));
}

function fb_tar_add($p, $name, $admin)
{
    if (connection_aborted()) exit;
    if (!$admin && fb_is_vetoed(basename($p))) return;
    $l = @lstat($p);
    if ($l === false) return;
    $isLink = ($l['mode'] & 0170000) === 0120000;
    $isDir = !$isLink && ($l['mode'] & 0170000) === 0040000;
    $tname = $isDir ? $name . '/' : $name;
    $link = $isLink ? (string)@readlink($p) : '';
    if (strlen($tname) > 100) fb_tar_long('L', $tname);
    if (strlen($link) > 100) fb_tar_long('K', $link);
    if ($isLink) { echo fb_tar_header($tname, '2', 0, $l['mtime'], 0777, $link); return; }
    if ($isDir) {
        echo fb_tar_header($tname, '5', 0, $l['mtime'], $l['mode'], '');
        $d = @scandir($p);
        if ($d) foreach ($d as $n) if ($n !== '.' && $n !== '..') fb_tar_add($p . '/' . $n, $name . '/' . $n, $admin);
        return;
    }
    if (($l['mode'] & 0170000) !== 0100000) return;    // devices, sockets: left out
    $fh = @fopen($p, 'rb');
    if (!$fh) return;
    $size = fb_stat_size($l, $p);
    echo fb_tar_header($tname, '0', $size, $l['mtime'], $l['mode'], '');
    $left = $size;
    while ($left > 0) {
        $b = fread($fh, (int)min(262144, $left));
        if ($b === false || $b === '') break;
        echo $b;
        $left -= strlen($b);
        flush();
        if (connection_aborted()) exit;
    }
    fclose($fh);
    if ($left > 0) echo str_repeat("\0", $left);          // file shrank meanwhile: keep the archive readable
    if (fb_bmod($size, 512)) echo str_repeat("\0", 512 - fb_bmod($size, 512));
}

if (!isset($_GET['name'])) fb_dl_fail(400, 'No file named.');
if (!is_file($real)) fb_dl_fail(404, 'Not a file.');
$name = (string)$_GET['name'];
$size = fb_fsize($real);
$ext = strtolower(pathinfo($name, PATHINFO_EXTENSION));
// kinds the browser shows without running anything from this site
$safe = array('jpg' => 'image/jpeg', 'jpeg' => 'image/jpeg', 'png' => 'image/png', 'gif' => 'image/gif', 'webp' => 'image/webp',
    'bmp' => 'image/bmp', 'ico' => 'image/x-icon', 'avif' => 'image/avif',
    'mp3' => 'audio/mpeg', 'm4a' => 'audio/mp4', 'aac' => 'audio/aac', 'wav' => 'audio/wav', 'ogg' => 'audio/ogg', 'oga' => 'audio/ogg', 'opus' => 'audio/ogg', 'flac' => 'audio/flac',
    'mp4' => 'video/mp4', 'm4v' => 'video/mp4', 'webm' => 'video/webm', 'ogv' => 'video/ogg', 'mov' => 'video/quicktime',
    'pdf' => 'application/pdf',
    'txt' => 'text/plain', 'log' => 'text/plain', 'md' => 'text/plain', 'csv' => 'text/plain', 'json' => 'text/plain', 'xml' => 'text/plain',
    'ini' => 'text/plain', 'conf' => 'text/plain', 'cfg' => 'text/plain', 'sh' => 'text/plain', 'php' => 'text/plain', 'js' => 'text/plain',
    'css' => 'text/plain', 'html' => 'text/plain', 'htm' => 'text/plain', 'svg' => 'text/plain', 'py' => 'text/plain', 'yml' => 'text/plain', 'yaml' => 'text/plain');
$inline = !empty($_GET['inline']) && isset($safe[$ext]);
$type = $inline ? $safe[$ext] : 'application/octet-stream';
if ($type === 'text/plain') $type .= '; charset=utf-8';

$start = 0;
$end = $size - 1;
$partial = false;
if ($size > 0 && isset($_SERVER['HTTP_RANGE']) && preg_match('/^bytes=(\d*)-(\d*)$/', trim($_SERVER['HTTP_RANGE']), $m) && ($m[1] !== '' || $m[2] !== '')) {
    if ($m[1] === '') { $start = max(0, $size - (float)$m[2]); }
    else { $start = (float)$m[1]; if ($m[2] !== '') $end = min($end, (float)$m[2]); }
    if ($start > $end || $start >= $size) {
        http_response_code(416);
        header('Content-Range: bytes */' . $size);
        exit;
    }
    $partial = true;
}
$fh = @fopen($real, 'rb');
if (!$fh) fb_dl_fail(403, 'The file cannot be read.');
if ($partial) {
    http_response_code(206);
    header('Content-Range: bytes ' . $start . '-' . $end . '/' . $size);
}
header('Content-Type: ' . $type);
header('Content-Length: ' . ($end - $start + 1));
header('Accept-Ranges: bytes');
header('Last-Modified: ' . gmdate('D, d M Y H:i:s', filemtime($real)) . ' GMT');
header('Content-Disposition: ' . ($inline ? 'inline' : 'attachment') . "; filename*=UTF-8''" . rawurlencode($name));
header('X-Content-Type-Options: nosniff');
if ($ext !== 'pdf') header("Content-Security-Policy: default-src 'none'; img-src 'self'; media-src 'self'; style-src 'unsafe-inline'; sandbox");
header('Cache-Control: private, no-cache');
while (ob_get_level()) ob_end_flush();
if ($_SERVER['REQUEST_METHOD'] === 'HEAD') exit;
if ($start > 0 && !fb_seek($fh, $start)) exit;
$left = $end - $start + 1;
while ($left > 0 && !feof($fh)) {
    $b = fread($fh, (int)min(262144, $left));
    if ($b === false || $b === '') break;
    echo $b;
    $left -= strlen($b);
    flush();
    if (connection_aborted()) break;
}
fclose($fh);
