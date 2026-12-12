<?php
// File Browser - one wget download, run in the background by job.php. wget writes to a hidden part file in the
// target folder (or, with "continue", to the file itself); the progress is its size against the length wget
// reports. When it is done the file gets its name (as the policy says), its rights and its owner. Cancelled or
// failed: the part file is removed (a file being continued is kept, so it can be continued again). Run by a download
// list, the part file has a fixed name and is kept: started again, wget continues it (-c).
if (PHP_SAPI !== 'cli' || !function_exists('fbj_save')) exit;

$part = !empty($job['part']) ? $job['part'] : $job['dir'] . '/.fb-wget-' . $job['id'] . '.part';
$final = $job['final'];
$resume = !empty($job['cont']) && is_file($final);
$out = $resume ? $final : $part;
$keep = !empty($job['keepPart']);
if (!$resume && $keep && is_file($part) && fb_fsize($part) > 0) {
    $resume = true;                                     // a list's download that was paused or stopped: continued
    if (!in_array('-c', $job['args'], true)) $job['args'][] = '-c';
}
$log = fb_paths()['jobs'] . '/' . $job['id'] . '.log';
$args = $job['args'];
$args[] = '-O';
$args[] = $out;
$args[] = '--';                                         // the address can never be read as an option
$args[] = $job['url'];
$startSize = $resume ? fb_fsize($out) : 0;

// the length and the last percentage from wget's output (GNU: "Length: 123" - the whole file; BusyBox with -S:
// the server's "Content-Length: 123" - what is left to send; and "  45% |***")
function fbw_progress($log)
{
    $t = (string)@file_get_contents($log, false, null, max(0, (int)@filesize($log) - 65536));
    $len = 0;
    $pct = -1;
    if (preg_match_all('/(?:^|\n)\s*(?:Content-)?Length: (\d+)/i', $t, $m)) $len = (float)end($m[1]);
    if (preg_match_all('/(\d{1,3})%/', $t, $m)) $pct = (int)end($m[1]);
    return array($len, $pct);
}

function fbw_errors($log)
{
    $lines = array_filter(array_map('trim', preg_split('/[\r\n]+/', (string)@file_get_contents($log))), function ($l) {
        return $l !== '' && !preg_match('/^(\d+K|\s*\d+%|Saving to|Length:|Resolving|Connecting|HTTP request sent|--\d{4}-)/', $l) && strpos($l, '...') === false;
    });
    $lines = array_map(function ($l) { return preg_replace('/^\d{4}-\d\d-\d\d \d\d:\d\d:\d\d /', '', $l); }, array_slice(array_values($lines), -3));
    return $lines ? $lines : array('wget stopped with an error.');
}

// a line in the list's log (when a download list started it)
function fbw_log($msg)
{
    global $job;
    if (!empty($job['list'])) fb_dl_log($job['list'], $msg, isset($job['listTz']) ? $job['listTz'] : '');
}

$job['state'] = 'running';
$job['pid'] = getmypid();
$proc = null;
$t0 = microtime(true);
fbw_log($job['url'] . ': ' . ($resume && $startSize > 0 ? 'continuing "' . $job['name'] . '" from ' . fb_human_bytes($startSize) : 'downloading as "' . $job['name'] . '"') . ', into ' . $job['dir'] . '.');
try {
    @unlink($log);
    fbj_save(true);
    $proc = proc_open($args, array(0 => array('file', '/dev/null', 'r'), 1 => array('file', $log, 'a'), 2 => array('file', $log, 'a')), $pipes);
    if (!is_resource($proc)) throw new Exception('wget could not be started.');
    $code = -1;
    $last = microtime(true);
    $lastBytes = 0;
    while (true) {
        $st = proc_get_status($proc);
        if (!$st['running']) { $code = $st['exitcode']; break; }
        usleep(300000);
        clearstatcache();
        $have = fb_fsize($out);
        list($len, $pct) = fbw_progress($log);
        $job['bytesDone'] = $have;
        if ($len > 0) $job['bytes'] = $len + ($resume && empty($job['gnu']) ? $startSize : 0);
        elseif ($pct > 0 && $have > 0) $job['bytes'] = round($have * 100 / $pct);
        $now = microtime(true);
        if ($now - $last >= 1) { $job['speed'] = (int)(($have - $lastBytes) / ($now - $last)); $last = $now; $lastBytes = $have; }
        fbj_save();                                     // throws when cancelled
    }
    proc_close($proc);
    $proc = null;
    clearstatcache();
    if ($code !== 0) {
        $why = implode(' / ', fbw_errors($log));
        fbw_log($job['name'] . ': FAILED after ' . fb_dl_rate(fb_fsize($out) - $startSize, microtime(true) - $t0) . ' - ' . $why . ' (wget exit code ' . $code . ')' . "\n" . 'wget said:' . "\n  " . implode("\n  ", fb_wget_tail((string)@file_get_contents($log))));
        $job['logged'] = true;
        throw new Exception($why);
    }
    $job['bytesDone'] = fb_fsize($out);
    if ($job['bytes'] < $job['bytesDone']) $job['bytes'] = $job['bytesDone'];
    if ($out === $part) {
        $exists = file_exists($final) || is_link($final);
        if ($exists && $job['policy'] === 'skip') { @unlink($part); fbj_error('"' . $job['name'] . '" is already there, so the download was not kept'); }
        else {
            if ($exists && $job['policy'] === 'rename') $final = $job['dir'] . '/' . fb_free_name($job['dir'], $job['name']);
            if ($exists && $job['policy'] === 'overwrite' && is_dir($final)) throw new Exception('"' . $job['name'] . '" is a folder.');
            if (!@rename($part, $final)) throw new Exception('The file could not be put in place.');
        }
    }
    if (file_exists($final)) {
        @chmod($final, $job['mode']);
        if (!empty($job['own'])) { @lchown($final, $job['own'][0]); @lchgrp($final, $job['own'][1]); }
        else fb_give($final, $job['user']);
        $job['current'] = basename($final);
    }
    $job['filesDone'] = 1;
    $job['state'] = $job['errors'] ? 'failed' : 'done';
} catch (FbJobCancelled $e) {
    $job['state'] = 'cancelled';
    fbw_log($job['name'] . ': stopped at ' . fb_human_bytes(fb_fsize($out)) . ($job['bytes'] > 0 ? ' of ' . fb_human_bytes($job['bytes']) : '') . ($keep ? ' (the part file stays, to be continued)' : '') . '.');
} catch (Exception $e) {
    $job['state'] = 'failed';
    $job['errors'][] = $e->getMessage();
    if (empty($job['logged'])) fbw_log($job['name'] . ': FAILED - ' . $e->getMessage());
}
unset($job['logged']);
if ($job['state'] === 'done') fbw_log('"' . $job['current'] . '": done, ' . fb_dl_rate($job['bytesDone'] - $startSize, microtime(true) - $t0) . ($job['errors'] ? ' - ' . implode(' / ', $job['errors']) : '') . '.');
if ($proc) {                                            // cancelled: stop wget
    @proc_terminate($proc, 15);
    for ($i = 0; $i < 20; $i++) { $st = proc_get_status($proc); if (!$st['running']) break; usleep(100000); }
    if ($st['running']) @proc_terminate($proc, 9);
    @proc_close($proc);
}
if ($job['state'] !== 'done' && (!$keep || fb_fsize($part) == 0)) @unlink($part);   // nothing half-done is left (a continued file, a list's part file stay)
$job['speed'] = 0;
$job['ended'] = time();
@unlink($log);
@unlink($cancelFile);
fb_write_file($jf, json_encode($job));
