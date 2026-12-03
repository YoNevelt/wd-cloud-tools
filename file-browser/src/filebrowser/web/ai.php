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

// one file: wget -c into the part file, the progress as it grows; then the part file becomes the file
function fbai_get($url, $final, $size, $hdrs)
{
    global $job, $log;
    $name = basename($final);
    $job['current'] = $name;
    clearstatcache();
    if ($size > 0 && is_file($final) && (float)@filesize($final) === (float)$size) { $job['bytesDone'] += $size; return; }
    $part = dirname($final) . '/.' . $name . '.fb-part';
    $args = array($job['wget'], '-c', '-O', $part, '-T', '60');
    if (!empty($job['gnu'])) { $args[] = '-t'; $args[] = '5'; $args[] = '--progress=dot:mega'; }
    foreach ($hdrs as $h) { $args[] = '--header'; $args[] = $h; }
    $args[] = '--';
    $args[] = $url;
    @unlink($log);
    $before = $job['bytesDone'];
    $proc = proc_open($args, array(0 => array('file', '/dev/null', 'r'), 1 => array('file', $log, 'a'), 2 => array('file', $log, 'a')), $pipes);
    if (!is_resource($proc)) throw new Exception('wget could not be started.');
    $code = -1;
    $last = microtime(true);
    $lastBytes = 0;
    try {
        while (true) {
            $st = proc_get_status($proc);
            if (!$st['running']) { $code = $st['exitcode']; break; }
            usleep(400000);
            clearstatcache();
            $have = (float)@filesize($part);
            $job['bytesDone'] = $before + $have;
            $now = microtime(true);
            if ($now - $last >= 1) { $job['speed'] = (int)max(0, ($have - $lastBytes) / ($now - $last)); $last = $now; $lastBytes = $have; }
            fbj_save();                                 // throws when cancelled
        }
    } catch (Exception $e) {
        @proc_terminate($proc, 15);
        for ($i = 0; $i < 20; $i++) { $s = proc_get_status($proc); if (!$s['running']) break; usleep(100000); }
        if (!empty($s['running'])) @proc_terminate($proc, 9);
        @proc_close($proc);
        throw $e;                                       // the part file stays: started again, it is continued
    }
    proc_close($proc);
    clearstatcache();
    if ($code !== 0) {
        $t = (string)@file_get_contents($log);
        if (preg_match('/40[13]|Authentication Failed|Forbidden|Unauthorized/i', $t)) throw new Exception($name . ': the site refused it (a gated or private model needs an access token, and its terms accepted on the site).');
        if (preg_match('/404/', $t)) throw new Exception($name . ': not found on the site.');
        $lines = array_slice(array_values(array_filter(array_map('trim', preg_split('/[\r\n]+/', $t)), function ($l) {
            return $l !== '' && !preg_match('/^(\d+K|\s*\d+%|Saving to|Length:|Resolving|Connecting|HTTP request sent|--\d{4}-)/', $l) && strpos($l, '...') === false;
        })), -2);
        throw new Exception($name . ': ' . ($lines ? implode(' / ', $lines) : 'wget stopped with an error.'));
    }
    $got = (float)@filesize($part);
    if ($size > 0 && $got !== (float)$size) throw new Exception($name . ': ' . fb_human($got) . ' arrived instead of ' . fb_human($size) . '. Start the download again to continue it.');
    if (file_exists($final) && !is_dir($final)) @unlink($final);
    if (!@rename($part, $final)) throw new Exception($name . ': it could not be put in place.');
    @chmod($final, $job['mode']);
    fbai_own($final);
    $job['bytesDone'] = $before + $got;
    $job['filesDone']++;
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

function fb_human($b)
{
    $u = array('bytes', 'KB', 'MB', 'GB', 'TB');
    $i = 0;
    while ($b >= 1024 && $i < 4) { $b /= 1024; $i++; }
    return ($i ? round($b, 1) : $b) . ' ' . $u[$i];
}

$job['state'] = 'running';
$job['pid'] = getmypid();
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
        foreach ($m['blobs'] as $b) $job['bytes'] += $b['size'];
        fbj_save(true);
        $blobs = fbai_dir('blobs');
        foreach ($m['blobs'] as $b) {
            fbai_get(fb_ai_base('reg') . '/v2/' . $ref . '/blobs/' . $b['digest'], $blobs . '/sha256-' . $b['hex'], $b['size'], array());
            // the part's digest is its checksum: checked before Ollama is given it
            $f = $blobs . '/sha256-' . $b['hex'];
            if (fbai_sha256($f) !== $b['hex']) {
                @unlink($f);
                throw new Exception('sha256-' . substr($b['hex'], 0, 12) . '...: the download is damaged (its checksum does not match). Start it again.');
            }
        }
        $mdir = fbai_dir('manifests/registry.ollama.ai/' . $ref);
        $mf = $mdir . '/' . $job['tag'];
        if (!fb_write_file($mf, $m['text'], $job['mode'])) throw new Exception('The manifest could not be saved.');
        fbai_own($mf);
        $job['filesDone']++;
        $job['current'] = $job['model'] . ':' . $job['tag'];
    } else {
        foreach ($job['dl'] as $it) {
            $d = fbai_dir(dirname($it['rel']) === '.' ? '' : dirname($it['rel']));
            fbai_get($it['url'], $d . '/' . basename($it['rel']), $it['size'], $job['hdrs']);
        }
        $job['current'] = $job['model'];
    }
    $job['state'] = $job['errors'] ? 'failed' : 'done';
} catch (FbJobCancelled $e) {
    $job['state'] = 'cancelled';
} catch (Exception $e) {
    $job['state'] = 'failed';
    $job['errors'][] = $e->getMessage();
}
$job['speed'] = 0;
$job['ended'] = time();
$job['hdrs'] = array();                                 // the access token is not kept
@unlink($log);
@unlink($cancelFile);
fb_write_file($jf, json_encode($job));
