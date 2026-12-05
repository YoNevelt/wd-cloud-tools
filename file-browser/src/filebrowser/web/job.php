<?php
// File Browser - runs one copy / move / delete job in the background: php job.php <id>
// The job file (Nas_Prog/custom/filebrowser/jobs/<id>.json) was written by fb_job_start() after every check.
// Progress is written back to it about once a second; <id>.cancel stops it. Links are copied as links,
// never followed. New files and folders belong to the user who started the job.
if (PHP_SAPI !== 'cli') { http_response_code(404); exit; }
require __DIR__ . '/lib.php';
@set_time_limit(0);
ignore_user_abort(true);

$id = isset($argv[1]) ? $argv[1] : '';
if (!preg_match('/^[a-f0-9]{16}$/', $id)) exit(2);
$jf = fb_job_file($id);
$cancelFile = fb_paths()['jobs'] . '/' . $id . '.cancel';
$job = fb_read_json($jf);
if (!$job || $job['state'] !== 'queued') exit(2);

class FbJobCancelled extends Exception {}

$lastSave = 0;
function fbj_save($force = false)
{
    global $job, $jf, $lastSave, $cancelFile;
    if (file_exists($cancelFile)) throw new FbJobCancelled();
    if (!$force && microtime(true) - $lastSave < 1) return;
    $lastSave = microtime(true);
    fb_write_file($jf, json_encode($job));
}

function fbj_error($msg)
{
    global $job;
    if (count($job['errors']) < 50) $job['errors'][] = $msg;
}

if ($job['op'] === 'search') { require __DIR__ . '/search.php'; exit(0); }
if ($job['op'] === 'wget') { require __DIR__ . '/wget.php'; exit(0); }
if ($job['op'] === 'ai') { require __DIR__ . '/ai.php'; exit(0); }
if ($job['op'] === 'relocate') { require __DIR__ . '/relocate.php'; exit(0); }

function fbj_rel($p)
{
    global $job;
    foreach ($job['items'] as $i) {
        $base = dirname($i);
        if (strpos($p, $base . '/') === 0) return substr($p, strlen($base) + 1);
    }
    return basename($p);
}

// counts files and bytes first, for the progress bar
function fbj_count($p)
{
    global $job;
    if (is_link($p) || !is_dir($p)) { $job['files']++; $job['bytes'] += is_link($p) ? 0 : (int)@filesize($p); return; }
    $job['files']++;
    $d = @scandir($p);
    if ($d) foreach ($d as $n) if ($n !== '.' && $n !== '..') fbj_count($p . '/' . $n);
}

function fbj_copy_file($src, $dst)
{
    global $job;
    $in = @fopen($src, 'rb');
    if (!$in) { fbj_error('Cannot read ' . fbj_rel($src)); return false; }
    $tmp = dirname($dst) . '/.fb-copy-' . bin2hex(random_bytes(6));
    $out = @fopen($tmp, 'wb');
    if (!$out) { fclose($in); fbj_error('Cannot write in ' . basename(dirname($dst))); return false; }
    $ok = true;
    while (!feof($in)) {
        $buf = fread($in, 1048576);
        if ($buf === false) { $ok = false; break; }
        if ($buf === '') continue;
        if (fwrite($out, $buf) !== strlen($buf)) { $ok = false; break; }
        $job['bytesDone'] += strlen($buf);
        fbj_save();
    }
    fclose($in);
    fclose($out);
    if (!$ok) { @unlink($tmp); fbj_error('Could not copy ' . fbj_rel($src) . ' (disk full?)'); return false; }
    $st = @stat($src);
    if ($st) @touch($tmp, $st['mtime']);
    fbj_owner($tmp, $st, false);
    if (is_dir($dst) && !is_link($dst)) { @unlink($tmp); fbj_error('A folder called ' . basename($dst) . ' is in the way'); return false; }
    if (!@rename($tmp, $dst)) { @unlink($tmp); fbj_error('Could not put ' . basename($dst) . ' in place'); return false; }
    return true;
}

function fbj_delete($p)
{
    global $job;
    if (is_dir($p) && !is_link($p)) {
        if (!fb_unix_here($job['user'], $p, 'rwx', $why)) { fbj_error(fbj_rel($p) . ': ' . ($why ? $why : 'Linux does not let ' . $job['user'] . ' remove what is inside (' . fb_unix_desc($p) . ')')); return false; }
        $d = @scandir($p);
        if ($d) foreach ($d as $n) if ($n !== '.' && $n !== '..') fbj_delete($p . '/' . $n);
        $job['current'] = fbj_rel($p);
        if (!@rmdir($p)) { fbj_error('Could not delete the folder ' . fbj_rel($p)); return false; }
    } else {
        $job['current'] = fbj_rel($p);
        if (!@unlink($p)) { fbj_error('Could not delete ' . fbj_rel($p)); return false; }
    }
    $job['filesDone']++;
    fbj_save();
    return true;
}

// permissions and owner of a copy: into the system (Root) as the original (like cp -p),
// elsewhere as Samba makes them (0777, the user's)
function fbj_owner($p, $st, $isLink)
{
    global $job;
    if (!empty($job['keep']) && $st) {
        if (!$isLink) @chmod($p, $st['mode'] & 07777);
        $o = !empty($job['own']) ? $job['own'] : array($st['uid'], $st['gid']);
        @lchown($p, $o[0]);
        @lchgrp($p, $o[1]);
        return;
    }
    if (!$isLink) @chmod($p, 0777);
    if (!empty($job['own'])) { @lchown($p, $job['own'][0]); @lchgrp($p, $job['own'][1]); }
    else fb_give($p, $job['user']);
}

// copies $src to $dst (which may exist: merge folders, policy for files)
function fbj_copy($src, $dst, $top)
{
    global $job;
    $job['current'] = fbj_rel($src);
    fbj_save();
    $exists = file_exists($dst) || is_link($dst);
    $bothDirs = $exists && is_dir($src) && !is_link($src) && is_dir($dst) && !is_link($dst);
    if ($exists && $top && !($bothDirs && $job['policy'] !== 'rename')) {        // folders are merged; the choice is for files
        if ($job['policy'] === 'skip') { $job['skipped']++; fbj_skip($src); return true; }
        if ($job['policy'] === 'rename') { $dst = dirname($dst) . '/' . fb_free_name(dirname($dst), basename($dst)); $exists = false; }
    }
    if (is_link($src)) {
        if ($exists) {
            if ($job['policy'] !== 'overwrite') { $job['skipped']++; $job['filesDone']++; return true; }
            if (is_dir($dst) && !is_link($dst)) { fbj_error(basename($dst) . ' is a folder; the link was not copied'); return false; }
            @unlink($dst);
        }
        $ok = @symlink(readlink($src), $dst);
        if ($ok) fbj_owner($dst, @lstat($src), true); else fbj_error('Could not copy the link ' . fbj_rel($src));
        $job['filesDone']++;
        return $ok;
    }
    if (!fb_unix_here($job['user'], $src, is_dir($src) ? 'rx' : 'r', $why)) {
        fbj_error(fbj_rel($src) . ': ' . ($why ? $why : 'Linux does not let ' . $job['user'] . ' read it (' . fb_unix_desc($src) . ')'));
        $job['filesDone']++;
        return false;
    }
    if (is_dir($src)) {
        if ($exists && !(is_dir($dst) && !is_link($dst))) { fbj_error(basename($dst) . ' exists and is not a folder'); return false; }
        if (!$exists) {
            if (!@mkdir($dst, 0700)) { fbj_error('Could not create the folder ' . basename($dst)); return false; }
            fbj_owner($dst, @stat($src), false);
        }
        $job['filesDone']++;
        $ok = true;
        $d = @scandir($src);
        if ($d === false) { fbj_error('Cannot read the folder ' . fbj_rel($src)); return false; }
        foreach ($d as $n) if ($n !== '.' && $n !== '..') $ok = fbj_copy($src . '/' . $n, $dst . '/' . $n, false) && $ok;
        $st = @stat($src);
        if ($st) @touch($dst, $st['mtime']);
        return $ok;
    }
    $l = @lstat($src);
    if ($l && ($l['mode'] & 0170000) !== 0100000) {                 // devices, pipes, sockets: not copied
        fbj_error(fbj_rel($src) . ' is a special file (device, pipe or socket) and was left out');
        $job['filesDone']++;
        return false;
    }
    if ($exists && !$top && $job['policy'] !== 'overwrite') {
        if ($job['policy'] === 'rename') $dst = dirname($dst) . '/' . fb_free_name(dirname($dst), basename($dst));
        else { $job['skipped']++; $job['filesDone']++; $job['bytesDone'] += (int)@filesize($src); return true; }
    }
    $ok = fbj_copy_file($src, $dst);
    $job['filesDone']++;
    return $ok;
}

// a moved item gets the owner an administrator chose (it keeps its rights)
function fbj_chown_tree($p, $own)
{
    @lchown($p, $own[0]);
    @lchgrp($p, $own[1]);
    if (is_dir($p) && !is_link($p)) {
        $d = @scandir($p);
        if ($d) foreach ($d as $n) if ($n !== '.' && $n !== '..') fbj_chown_tree($p . '/' . $n, $own);
    }
}

function fbj_skip($p)
{
    global $job;
    $before = $job['files'];
    $job['files'] = 0;
    $b = $job['bytes'];
    $job['bytes'] = 0;
    fbj_count($p);
    $job['filesDone'] += $job['files'];
    $job['bytesDone'] += $job['bytes'];
    $job['files'] = $before;
    $job['bytes'] = $b;
}

$job['state'] = 'running';
$job['pid'] = getmypid();
try {
    fbj_save(true);
    foreach ($job['items'] as $p) fbj_count($p);
    fbj_save(true);
    foreach ($job['items'] as $src) {
        if (!file_exists($src) && !is_link($src)) { fbj_error(basename($src) . ' is not there any more'); continue; }
        if ($job['op'] === 'delete') {
            fbj_delete($src);
            continue;
        }
        $dst = $job['dest'] . '/' . basename($src);
        if ($job['op'] === 'move') {
            $exists = file_exists($dst) || is_link($dst);
            $bothDirs = $exists && is_dir($src) && !is_link($src) && is_dir($dst) && !is_link($dst);
            if ($exists && $job['policy'] === 'skip' && !$bothDirs) { $job['skipped']++; fbj_skip($src); continue; }
            if ($exists && $job['policy'] === 'rename') { $dst = $job['dest'] . '/' . fb_free_name($job['dest'], basename($src)); $exists = false; }
            if (!$exists || (!is_dir($dst) || is_link($dst)) && (!is_dir($src) || is_link($src))) {
                if ($exists) @unlink($dst);
                $job['current'] = basename($src);
                if (@rename($src, $dst)) {                            // same disk: instant
                    $before = $job['filesDone'];
                    if (!empty($job['own'])) fbj_chown_tree($dst, $job['own']);
                    fbj_skip($dst);
                    continue;
                }
            }
            // another disk, or a folder merged into an existing one: copy, then delete what was copied
            $errs = count($job['errors']);
            $ok = fbj_copy($src, $dst, false);
            if ($ok && count($job['errors']) === $errs) {
                $f = $job['filesDone'];
                fbj_delete($src);
                $job['filesDone'] = $f;
            } else {
                fbj_error('"' . basename($src) . '" was copied but not removed, because of the errors above');
            }
            continue;
        }
        fbj_copy($src, $dst, true);
    }
    $job['state'] = $job['errors'] ? 'failed' : 'done';
    $job['current'] = '';
    $job['filesDone'] = max($job['filesDone'], $job['op'] === 'delete' ? $job['filesDone'] : $job['files']);
} catch (FbJobCancelled $e) {
    $job['state'] = 'cancelled';
    $job['current'] = '';
    foreach (glob($job['dest'] . '/.fb-copy-*') ?: array() as $t) @unlink($t);
}
$job['ended'] = time();
@unlink($cancelFile);
fb_write_file($jf, json_encode($job));
exit($job['state'] === 'done' ? 0 : 1);
