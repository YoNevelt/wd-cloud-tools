<?php
// File Browser - one search (Alt+F7), run in the background by job.php. Walks the folders from the start folder
// (as deep as asked), with the same visibility rules as the list: users never see hidden (veto) names or follow
// links out of the location. Results are written to jobs/<id>.found, one JSON line each: p (folder, relative to
// the location), n (name), d (folder?), s (size), m (modified). At most 10 000.
if (PHP_SAPI !== 'cli' || !function_exists('fbj_save')) exit;

$q = $job['q'];
$root = $job['root'];
$admin = !empty($job['admin']);
$foundFile = fb_paths()['jobs'] . '/' . $job['id'] . '.found';
$out = array();
$uids = fb_uid_names();

function fbs_masks($s, $part)
{
    $r = array();
    foreach (explode(';', $s) as $m) {
        $m = trim($m);
        if ($m === '') continue;
        if ($part && strpbrk($m, '*?[') === false) $m = '*' . $m . '*';    // "search for part of file name"
        $r[] = $m;
    }
    return $r;
}

function fbs_any($masks, $name)
{
    foreach ($masks as $m) if (fb_wildcard($m, $name)) return true;
    return false;
}

function fbs_rel($dir)
{
    global $root;
    if ($dir === $root) return '';
    return $root === '/' ? ltrim($dir, '/') : substr($dir, strlen(rtrim($root, '/')) + 1);
}

function fbs_flush()
{
    global $out, $foundFile;
    if ($out) { file_put_contents($foundFile, implode("\n", $out) . "\n", FILE_APPEND); $out = array(); }
}

$masks = fbs_masks($q['mask'], $q['part']);
$maskRe = $q['re'] ? '/' . str_replace('/', '\/', $q['mask']) . '/i' : null;
$xfiles = fbs_masks($q['xfiles'], false);
$xdirs = fbs_masks($q['xdirs'], false);
$needle = null;
$textRe = null;
if ($q['text'] !== '') {
    if ($q['hex']) $needle = hex2bin(preg_replace('/[\s:,-]/', '', $q['text']));
    elseif ($q['tre']) $textRe = fb_search_text_re($q);
    else $needle = $q['cs'] ? $q['text'] : strtolower($q['text']);
}

// is the text in the file? (read in 1 MB pieces, overlapping, so a match across two pieces is found)
function fbs_contains($p)
{
    global $q, $needle, $textRe;
    global $job;
    if (!fb_unix_here($job['user'], $p, 'r')) return null;
    $fh = @fopen($p, 'rb');
    if (!$fh) return null;
    $keep = $textRe !== null ? 4096 : max(0, strlen($needle) - 1);
    $tail = '';
    $hit = false;
    while (!feof($fh)) {
        $b = fread($fh, 1048576);
        if ($b === false || $b === '') break;
        $buf = $tail . $b;
        if ($textRe !== null) $hit = preg_match($textRe, $buf) === 1;
        elseif ($q['hex'] || $q['cs']) $hit = strpos($buf, $needle) !== false;
        else $hit = strpos(strtolower($buf), $needle) !== false;
        if ($hit) break;
        $tail = $keep ? substr($buf, -$keep) : '';
        fbj_save();
    }
    fclose($fh);
    return $hit;
}

function fbs_match($p, $name, $s, $isDir)
{
    global $q, $masks, $maskRe, $xfiles, $uids;
    if ($q['type'] === 'files' && $isDir) return false;
    if ($q['type'] === 'dirs' && !$isDir) return false;
    if ($maskRe !== null) { if (!preg_match($maskRe, $name)) return false; }
    elseif ($masks && !fbs_any($masks, $name)) return false;
    if ($xfiles && fbs_any($xfiles, $name)) return false;
    if ($q['from'] && $s['mtime'] < $q['from']) return false;
    if ($q['to'] && $s['mtime'] > $q['to']) return false;
    if ($q['newer'] && $s['mtime'] < time() - $q['newer']) return false;
    if (($q['smin'] >= 0 || $q['smax'] >= 0) && $isDir) return false;              // a size is asked: files only
    if ($q['smin'] >= 0 && $s['size'] < $q['smin']) return false;
    if ($q['smax'] >= 0 && $s['size'] > $q['smax']) return false;
    if ($q['rights'] !== '') {
        $r = fb_perms($s['mode']);
        for ($i = 0, $n = strlen($q['rights']); $i < $n; $i++) if ($q['rights'][$i] !== '?' && (!isset($r[$i]) || $q['rights'][$i] !== $r[$i])) return false;
    }
    if ($q['owner'] !== '') {
        $o = isset($uids[$s['uid']]) ? $uids[$s['uid']] : (string)$s['uid'];
        if (strcasecmp($o, $q['owner']) !== 0) return false;
    }
    if ($q['text'] !== '') {
        if ($isDir || ($s['mode'] & 0170000) !== 0100000) return false;
        $has = fbs_contains($p);
        if ($has === null || $has === !empty($q['notc'])) return false;
    }
    return true;
}

$job['state'] = 'running';
$job['pid'] = getmypid();
$visited = array();
$stack = array(array($job['start'], 0));
$n = 0;
try {
    @unlink($foundFile);
    fbj_save(true);
    while ($stack && !$job['limit']) {
        list($dir, $depth) = array_pop($stack);
        $real = realpath($dir);
        if ($real === false || isset($visited[$real])) continue;            // a link back up: not twice
        $visited[$real] = 1;
        if (!$admin && !fb_unix_here($job['user'], $dir, 'rx')) continue;           // Linux does not let the user look inside
        $h = @opendir($dir);
        if (!$h) continue;
        $job['dirs']++;
        $job['current'] = fbs_rel($dir);
        $subs = array();
        while (($e = readdir($h)) !== false) {
            if ($e === '.' || $e === '..') continue;
            if (!$admin && fb_is_vetoed($e)) continue;
            $p = $dir . '/' . $e;
            $l = @lstat($p);
            if ($l === false) continue;
            $s = $l;
            $isLink = ($l['mode'] & 0170000) === 0120000;
            $inside = true;
            if ($isLink) {
                $t = realpath($p);
                $inside = $t !== false && fb_inside($t, $root);
                if (!$inside && !$admin) continue;                              // users: links out of the location are not there
                $s2 = $t !== false ? @stat($p) : false;
                if ($s2) $s = $s2;
            }
            $isDir = ($s['mode'] & 0170000) === 0040000;
            if (!$isDir && ($s['mode'] & 0170000) === 0100000) $s['size'] = fb_stat_size($s, $p);     // over 2 GB on a 32-bit PHP
            if ($isDir && (!$isLink || ($q['links'] && $inside)) && !fbs_any($xdirs, $e) && ($q['depth'] < 0 || $depth < $q['depth'])) $subs[] = $p;
            if (!$isDir) $job['files']++;
            if (fbs_match($p, $e, $s, $isDir)) {
                $out[] = json_encode(array('p' => fbs_rel($dir), 'n' => $e, 'd' => $isDir, 's' => $isDir ? 0 : $s['size'], 'm' => $s['mtime']),
                    JSON_PARTIAL_OUTPUT_ON_ERROR | JSON_INVALID_UTF8_SUBSTITUTE);
                if (++$job['found'] >= 10000) { $job['limit'] = true; break; }
            }
            if (++$n % 200 === 0) { fbs_flush(); fbj_save(); }
        }
        closedir($h);
        rsort($subs, SORT_NATURAL | SORT_FLAG_CASE);                           // the stack takes them a-z
        foreach ($subs as $sd) $stack[] = array($sd, $depth + 1);
        fbs_flush();
        fbj_save();
    }
    fbs_flush();
    $job['state'] = 'done';
} catch (FbJobCancelled $e) {
    fbs_flush();
    $job['state'] = 'cancelled';
}
$job['current'] = '';
$job['ended'] = time();
@unlink($cancelFile);
fb_write_file($jf, json_encode($job));
