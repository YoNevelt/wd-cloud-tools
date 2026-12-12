<?php
// File Browser - downloads a local AI model in the background (run by job.php):
//  - Hugging Face: the ticked files of a model, each to its path (in a folder named after the model if asked);
//  - Ollama: the model's parts to blobs/sha256-<digest> and its manifest to
//    manifests/registry.ollama.ai/<namespace>/<model>/<tag>, the layout Ollama keeps its models in, so the folder
//    can be used as OLLAMA_MODELS.
// Each file is fetched by wget into a hidden part file next to it and continued (-c) if the download is started
// again after a stop; a file already there with the right size is skipped. New folders and files belong to the
// user who started it (or the chosen owner).
if (PHP_SAPI !== 'cli' || !function_exists('fbj_save')) exit;

$log = fb_paths()['jobs'] . '/' . $job['id'] . '.log';

// a line in the list's log (when a download list started it)
function fbai_log($msg)
{
    global $job;
    if (!empty($job['list'])) fb_dl_log($job['list'], $msg, isset($job['listTz']) ? $job['listTz'] : '');
}

// the files of this download, each with its progress (the page shows them in "Current progress")
function fbai_flist($list)
{
    global $job;
    $job['flist'] = array();
    foreach ($list as $f) $job['flist'][] = array('n' => $f[0], 's' => (float)$f[1], 'd' => 0, 'st' => 'wait', 'e' => '', 't' => 0);
}

function fbai_fset($i, $k)
{
    global $job;
    if (isset($job['flist'][$i])) foreach ($k as $kk => $v) $job['flist'][$i][$kk] = $v;
}

// the folders on the way to a file: made where missing, given to the owner; never through a link out of the location
function fbai_dir($rel)
{
    global $job;
    $d = $job['dir'];
    foreach (array_filter(explode('/', $rel), 'strlen') as $seg) {
        $d .= '/' . $seg;
        if (is_link($d)) {
            $t = realpath($d);
            if ($t === false || !fb_inside($t, $job['root'])) throw new Exception('"' . $seg . '" leads outside the location.');
        }
        if (is_dir($d) && !fb_unix_here($job['user'], $d, 'wx')) throw new Exception('Linux does not let ' . $job['user'] . ' add to "' . $seg . '" (' . fb_unix_desc($d) . ').');
        if (!is_dir($d)) {
            if (file_exists($d)) throw new Exception('"' . $seg . '" is a file, not a folder.');
            if (!@mkdir($d, $job['dmode'])) throw new Exception('The folder "' . $seg . '" could not be made.');
            @chmod($d, $job['dmode']);
            fbai_own($d);
        }
    }
    return $d;
}

function fbai_own($p)
{
    global $job;
    if (!empty($job['own'])) { @lchown($p, $job['own'][0]); @lchgrp($p, $job['own'][1]); }
    else fb_give($p, $job['user']);
}

// one file (number $i of the list): wget -c into the part file, the progress as it grows; then the part file
// becomes the file. Sizes are read with fb_fsize(): exact over 2 GB also on the NAS's 32-bit PHP.
function fbai_get($i, $url, $final, $size, $hdrs)
{
    global $job, $log;
    $name = basename($final);
    $shown = isset($job['flist'][$i]) ? $job['flist'][$i]['n'] : $name;
    $tag = '[' . ($i + 1) . '/' . count($job['flist']) . '] ' . $shown;
    $job['current'] = $name;
    $have = $size > 0 && is_file($final) ? fb_fsize($final) : -1;
    if ($size > 0 && $have === (float)$size) {
        $job['bytesDone'] += $size;
        $job['filesDone']++;
        fbai_fset($i, array('d' => (float)$size, 'st' => 'skip'));
        fbai_log($tag . ': already there with the right size (' . fb_human_bytes($size) . '), not downloaded again.');
        return;
    }
    $part = dirname($final) . '/.' . $name . '.fb-part';
    $from = is_file($part) ? fb_fsize($part) : 0;
    fbai_fset($i, array('st' => 'run', 'd' => $from));
    fbai_log($tag . ($size > 0 ? ' (' . fb_human_bytes($size) . ')' : '') . ': ' . ($from > 0 ? 'continuing from ' . fb_human_bytes($from) : 'started') . '.');
    $args = array_merge(array($job['wget'], '-c', '-O', $part, '-T', '60'), isset($job['ca']) ? $job['ca'] : array());
    if (!empty($job['gnu'])) { $args[] = '-t'; $args[] = '5'; $args[] = '--progress=dot:mega'; }
    foreach ($hdrs as $h) { $args[] = '--header'; $args[] = $h; }
    $args[] = '--';
    $args[] = $url;
    @unlink($log);
    $before = $job['bytesDone'];
    $t0 = microtime(true);
    $proc = proc_open($args, array(0 => array('file', '/dev/null', 'r'), 1 => array('file', $log, 'a'), 2 => array('file', $log, 'a')), $pipes);
    if (!is_resource($proc)) throw new Exception('wget could not be started.');
    $code = -1;
    $last = 0;
    $lastBytes = $from;
    $got = $from;
    try {
        while (true) {
            $st = proc_get_status($proc);
            if (!$st['running']) { $code = $st['exitcode']; break; }
            usleep(400000);
            $now = microtime(true);
            if ($now - $last >= 1) {                    // the size once a second (on a 32-bit PHP it may be asked of stat)
                $got = fb_fsize($part);
                if ($last > 0) $job['speed'] = (int)max(0, ($got - $lastBytes) / ($now - $last));
                $last = $now;
                $lastBytes = $got;
                $job['bytesDone'] = $before + $got;
                fbai_fset($i, array('d' => $got));
            }
            fbj_save();                                 // throws when cancelled
        }
    } catch (Exception $e) {
        @proc_terminate($proc, 15);
        for ($k = 0; $k < 20; $k++) { $s = proc_get_status($proc); if (!$s['running']) break; usleep(100000); }
        if (!empty($s['running'])) @proc_terminate($proc, 9);
        @proc_close($proc);
        $got = fb_fsize($part);
        fbai_fset($i, array('d' => $got, 'st' => 'stop', 't' => (int)(microtime(true) - $t0)));
        if ($e instanceof FbJobCancelled) fbai_log($tag . ': stopped at ' . fb_human_bytes($got) . ($size > 0 ? ' of ' . fb_human_bytes($size) : '') . ' (the part file stays, to be continued).');
        throw $e;                                       // the part file stays: started again, it is continued
    }
    proc_close($proc);
    $text = (string)@file_get_contents($log);
    $got = fb_fsize($part);
    $sec = microtime(true) - $t0;
    if ($code !== 0) {
        $why = $name . ': ' . fb_wget_why($text, 'wget stopped with an error (exit code ' . $code . ')');
        fbai_fset($i, array('d' => $got, 'st' => 'err', 'e' => $why, 't' => (int)$sec));
        $GLOBALS['fbai_logged'] = true;
        fbai_log($tag . ': FAILED after ' . fb_dl_rate($got - $from, $sec) . ' - ' . $why . "\n" . 'wget said:' . "\n  " . implode("\n  ", fb_wget_tail($text)));
        throw new Exception($why);
    }
    if ($size > 0 && $got !== (float)$size) {
        $why = $name . ': ' . fb_human_bytes($got) . ' arrived instead of ' . fb_human_bytes($size) . '. Start the download again to continue it.';
        fbai_fset($i, array('d' => $got, 'st' => 'err', 'e' => $why, 't' => (int)$sec));
        $GLOBALS['fbai_logged'] = true;
        fbai_log($tag . ': FAILED - ' . $why . ' (' . sprintf('%.0f', $got) . ' bytes instead of ' . sprintf('%.0f', $size) . ')' . "\n" . 'wget said:' . "\n  " . implode("\n  ", fb_wget_tail($text)));
        throw new Exception($why);
    }
    if (file_exists($final) && !is_dir($final)) @unlink($final);
    if (!@rename($part, $final)) {
        $why = $name . ': it could not be put in place.';
        fbai_fset($i, array('st' => 'err', 'e' => $why));
        $GLOBALS['fbai_logged'] = true;
        fbai_log($tag . ': FAILED - ' . $why);
        throw new Exception($why);
    }
    @chmod($final, $job['mode']);
    fbai_own($final);
    $job['bytesDone'] = $before + $got;
    $job['filesDone']++;
    fbai_fset($i, array('d' => $got, 'st' => 'ok', 't' => (int)$sec));
    fbai_log($tag . ': done, ' . fb_dl_rate($got - $from, $sec) . '.');
}

// the checksum of a big file, a piece at a time (the job still shows it is alive, and can be cancelled)
function fbai_sha256($f)
{
    global $job;
    $job['current'] = 'checking ' . basename($f);
    $h = hash_init('sha256');
    $fp = @fopen($f, 'rb');
    if (!$fp) return '';
    while (!feof($fp)) {
        $chunk = fread($fp, 4 << 20);
        if ($chunk === false) break;
        hash_update($h, $chunk);
        fbj_save();
    }
    fclose($fp);
    return hash_final($h);
}

$job['state'] = 'running';
$job['pid'] = getmypid();
$t0 = microtime(true);
try {
    fbj_save(true);
    if ($job['service'] === 'ollama') {
        // the manifest says which parts the model has; it is saved last, so Ollama only sees a complete model
        $err = '';
        $m = fb_ollama_manifest($job['model'], $job['tag'], $err);
        if ($m === null) throw new Exception($err);
        $ref = fb_ollama_ref($job['model']);
        $job['files'] = count($m['blobs']) + 1;
        $job['bytes'] = 0;
        $fl = array();
        foreach ($m['blobs'] as $b) { $job['bytes'] += $b['size']; $fl[] = array('blobs/sha256-' . $b['hex'], $b['size']); }
        $fl[] = array('manifests/registry.ollama.ai/' . $ref . '/' . $job['tag'], strlen($m['text']));
        fbai_flist($fl);
        fbai_log('Ollama ' . $job['model'] . ':' . $job['tag'] . ': ' . count($m['blobs']) . ' parts and the manifest, ' . fb_human_bytes($job['bytes']) . ', into ' . $job['dir'] . '.');
        fbj_save(true);
        $blobs = fbai_dir('blobs');
        foreach ($m['blobs'] as $i => $b) {
            fbai_get($i, fb_ai_base('reg') . '/v2/' . $ref . '/blobs/' . $b['digest'], $blobs . '/sha256-' . $b['hex'], $b['size'], array());
            // the part's digest is its checksum: checked before Ollama is given it
            $f = $blobs . '/sha256-' . $b['hex'];
            if (fbai_sha256($f) !== $b['hex']) {
                @unlink($f);
                $why = 'sha256-' . substr($b['hex'], 0, 12) . '...: the download is damaged (its checksum does not match). Start it again.';
                fbai_fset($i, array('st' => 'err', 'e' => $why));
                $GLOBALS['fbai_logged'] = true;
                fbai_log('[' . ($i + 1) . '/' . count($job['flist']) . '] ' . $why);
                throw new Exception($why);
            }
        }
        $mdir = fbai_dir('manifests/registry.ollama.ai/' . $ref);
        $mf = $mdir . '/' . $job['tag'];
        if (!fb_write_file($mf, $m['text'], $job['mode'])) throw new Exception('The manifest could not be saved.');
        fbai_own($mf);
        $job['filesDone']++;
        fbai_fset(count($m['blobs']), array('d' => (float)strlen($m['text']), 'st' => 'ok'));
        $job['current'] = $job['model'] . ':' . $job['tag'];
    } else {
        $fl = array();
        foreach ($job['dl'] as $it) $fl[] = array($it['rel'], $it['size']);
        fbai_flist($fl);
        fbai_log(preg_replace('/^.*?: (Hugging Face)/', '$1', $job['label']) . ': ' . count($fl) . ' file' . (count($fl) === 1 ? '' : 's') . ', ' . fb_human_bytes($job['bytes']) . ', into ' . $job['dir'] . '.');
        foreach ($job['dl'] as $i => $it) {
            $d = fbai_dir(dirname($it['rel']) === '.' ? '' : dirname($it['rel']));
            fbai_get($i, $it['url'], $d . '/' . basename($it['rel']), $it['size'], $job['hdrs']);
        }
        $job['current'] = $job['model'];
    }
    $job['state'] = $job['errors'] ? 'failed' : 'done';
} catch (FbJobCancelled $e) {
    $job['state'] = 'cancelled';
} catch (Exception $e) {
    $job['state'] = 'failed';
    $job['errors'][] = $e->getMessage();
    if (empty($GLOBALS['fbai_logged'])) fbai_log('Stopped with an error: ' . $e->getMessage());
}
$sec = microtime(true) - $t0;
if ($job['state'] === 'done') fbai_log('All ' . $job['files'] . ' file' . ($job['files'] === 1 ? '' : 's') . ' are there: ' . fb_dl_rate($job['bytesDone'], $sec) . ' (with the files that were already there).');
$job['speed'] = 0;
$job['ended'] = time();
$job['hdrs'] = array();                                 // the access token is not kept
@unlink($log);
@unlink($cancelFile);
fb_write_file($jf, json_encode($job));
