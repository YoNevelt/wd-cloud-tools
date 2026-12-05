<?php
// File Browser - moves what a download list already downloaded to the items' new target folder (run by job.php):
// $job['moves'] holds pairs of absolute paths (from, to). On the same volume a file is renamed (instant), to
// another volume it is copied and then removed. A name already taken in the new folder gets a free one ("x (2)").
// New folders on the way belong to the list's user. Folders left empty below the old target are removed.
if (PHP_SAPI !== 'cli' || !function_exists('fbj_save')) exit;

function fbr_dirs($d, $user)
{
    if (is_dir($d)) return true;
    if (!fbr_dirs(dirname($d), $user)) return false;
    if (!@mkdir($d, 0777)) return false;
    @chmod($d, 0777);
    fb_give($d, $user);
    return true;
}

function fbr_copy($src, $dst)
{
    global $job;
    $in = @fopen($src, 'rb');
    if (!$in) return false;
    $tmp = dirname($dst) . '/.fb-copy-' . bin2hex(random_bytes(6));
    $out = @fopen($tmp, 'wb');
    if (!$out) { fclose($in); return false; }
    $ok = true;
    try {
        while (!feof($in)) {
            $buf = fread($in, 1048576);
            if ($buf === false) { $ok = false; break; }
            if ($buf === '') continue;
            if (fwrite($out, $buf) !== strlen($buf)) { $ok = false; break; }
            $job['bytesDone'] += strlen($buf);
            fbj_save();                                 // throws when cancelled
        }
    } catch (Exception $e) {
        fclose($in); fclose($out); @unlink($tmp);
        throw $e;
    }
    fclose($in);
    fclose($out);
    $st = @stat($src);
    if (!$ok || !$st || !@rename($tmp, $dst)) { @unlink($tmp); return false; }
    @touch($dst, $st['mtime']);
    @chmod($dst, $st['mode'] & 07777);
    @chown($dst, $st['uid']);
    @chgrp($dst, $st['gid']);
    return true;
}

$job['state'] = 'running';
$job['pid'] = getmypid();
try {
    $job['files'] = count($job['moves']);
    foreach ($job['moves'] as $mv) $job['bytes'] += (float)@filesize($mv[0]);
    fbj_save(true);
    foreach ($job['moves'] as $mv) {
        list($src, $dst) = $mv;
        $job['current'] = basename($src);
        clearstatcache();
        if (!is_file($src)) { $job['filesDone']++; continue; }
        if (!fbr_dirs(dirname($dst), $job['user'])) { fbj_error('The folder for ' . basename($dst) . ' could not be made.'); continue; }
        if (file_exists($dst) || is_link($dst)) $dst = dirname($dst) . '/' . fb_free_name(dirname($dst), basename($dst));
        $size = (float)@filesize($src);
        if (@rename($src, $dst)) { $job['bytesDone'] += $size; $job['filesDone']++; fbj_save(); continue; }
        if (fbr_copy($src, $dst)) { @unlink($src); $job['filesDone']++; continue; }
        fbj_error('Could not move ' . basename($src) . ' (disk full?)');
    }
    foreach ($job['rmdirs'] as $d) @rmdir($d);          // only those left empty
    $job['state'] = $job['errors'] ? 'failed' : 'done';
    $job['current'] = '';
} catch (FbJobCancelled $e) {
    $job['state'] = 'cancelled';
}
$job['ended'] = time();
@unlink($cancelFile);
fb_write_file($jf, json_encode($job));
