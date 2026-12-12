<?php
// File Browser - download lists: downloads (wget, Hugging Face, Ollama) collected in named lists that run on the
// NAS one item after the other, now or on a schedule like Windows' Task Scheduler (one time, daily, weekly,
// monthly; repeated within a duration; expiring). Each list belongs to the user who made it and runs with that
// user's rights: an item is started through fb_wget_start() / fb_ai_start(), with all their checks, as a job.
//
// Lists live in Nas_Prog/custom/filebrowser/lists/<id>.json (readable by root only: an item may keep a site's
// login or a Hugging Face token). dlrun.php is the runner: started at boot and when the app is turned on
// (init.sh / start.sh), and by the page whenever it is not running. It sleeps until something is due; the page
// wakes it (lists/.wake) after every change. lists/.lock keeps the page and the runner from writing at once.
// A list's times are kept as the wall-clock times the page shows, in the browser's time zone.
if (!defined('FB_PKG')) exit;

define('FB_DL_MAX_LISTS', 200);
define('FB_DL_MAX_ITEMS', 500);

function fb_dl_now()
{
    $t = fb_test_env('FB_NOW');                         // the tests set the clock
    return $t !== false ? (int)$t : time();
}

function fb_dl_dir()
{
    return fb_paths()['data'] . '/lists';
}

function fb_dl_lock()
{
    $p = fb_paths();
    fb_mkdir_private($p['data']);
    fb_mkdir_private(fb_dl_dir());
    $fp = @fopen(fb_dl_dir() . '/.lock', 'c');
    if ($fp) flock($fp, LOCK_EX);
    return $fp;
}

function fb_dl_unlock($fp)
{
    if (!$fp) return;
    flock($fp, LOCK_UN);
    fclose($fp);
}

function fb_dl_id_ok($id)
{
    return is_string($id) && preg_match('/^[a-f0-9]{16}$/', $id);
}

function fb_dl_file($id)
{
    return fb_dl_dir() . '/' . $id . '.json';
}

function fb_dl_load($id)
{
    if (!fb_dl_id_ok($id)) return null;
    $l = fb_read_json(fb_dl_file($id));
    return is_array($l) && isset($l['id'], $l['user'], $l['items']) ? $l : null;
}

function fb_dl_save($l)
{
    return fb_write_file(fb_dl_file($l['id']), json_encode($l));
}

function fb_dl_all($user = null)
{
    $out = array();
    foreach (glob(fb_dl_dir() . '/*.json') ?: array() as $f) {
        $l = fb_read_json($f);
        if (!is_array($l) || !isset($l['id'], $l['user'], $l['items'])) continue;
        if ($user !== null && $l['user'] !== $user) continue;
        $out[] = $l;
    }
    return $out;
}

function fb_dl_wake()
{
    @file_put_contents(fb_dl_dir() . '/.wake', microtime(true) . ' ' . mt_rand());
}

function fb_dl_human($b)
{
    $u = array('bytes', 'KB', 'MB', 'GB', 'TB');
    $i = 0;
    while ($b >= 1024 && $i < 4) { $b /= 1024; $i++; }
    return ($i ? round($b, 1) : $b) . ' ' . $u[$i];
}

// a line in the list's log, with the list's time zone
function fb_dl_l($l, $msg)
{
    fb_dl_log($l['id'], $msg, isset($l['sched']['tz']) ? $l['sched']['tz'] : '');
}

function fb_dl_place($it)
{
    $loc = isset($it['req']['loc']) ? (string)$it['req']['loc'] : '';
    $path = isset($it['req']['path']) ? trim((string)$it['req']['path'], '/') : '';
    return (preg_match('/^s:(.+)$/', $loc, $m) ? $m[1] : $loc) . ($path !== '' ? '/' . $path : '');
}

// "item 2 of 5 "label""
function fb_dl_iname($l, $it)
{
    $n = 0;
    foreach ($l['items'] as $k => $x) if ($x['id'] === $it['id']) $n = $k + 1;
    return 'Item ' . $n . ' of ' . count($l['items']) . ' "' . $it['label'] . '"';
}

// ---------------------------------------------------------------------------------------------
// The runner: started when it is not running (its pid in lists/.runner.pid)

function fb_dl_runner_alive()
{
    $pid = (int)@file_get_contents(fb_dl_dir() . '/.runner.pid');
    return $pid > 0 && strpos((string)@file_get_contents('/proc/' . $pid . '/cmdline'), 'dlrun.php') !== false;
}

function fb_dl_ensure_runner()
{
    if (fb_test_env('FB_NO_RUNNER') !== false || !fb_can_exec() || fb_dl_runner_alive()) return;
    $php = 'php';
    foreach (array(PHP_BINDIR . '/php', '/usr/bin/php', '/usr/local/bin/php', '/usr/sbin/php') as $c) {
        if (@is_executable($c)) { $php = $c; break; }
    }
    exec('nohup ' . escapeshellarg($php) . ' -f ' . escapeshellarg(__DIR__ . '/dlrun.php') . ' > /dev/null 2>&1 &');
}

// ---------------------------------------------------------------------------------------------
// A new list, its schedule and settings

function fb_dl_default_sched()
{
    return array('type' => 'none', 'start' => '', 'every' => 1, 'days' => array(), 'months' => range(1, 12), 'mdays' => array(),
        'rep' => array('on' => false, 'every' => 3600, 'dur' => 86400, 'stop' => false), 'expire' => array('on' => false, 'at' => ''), 'tz' => 'UTC');
}

function fb_dl_default_set()
{
    return array('missed' => true, 'retry' => array('on' => false, 'every' => 600, 'times' => 3),
        'limit' => array('on' => true, 'sec' => 259200), 'del' => array('on' => false, 'sec' => 2592000));
}

function fb_dl_new($user, $name)
{
    return array('id' => bin2hex(random_bytes(8)), 'user' => $user, 'name' => $name, 'created' => fb_dl_now(),
        'sched' => fb_dl_default_sched(), 'set' => fb_dl_default_set(), 'state' => 'new', 'want' => '', 'note' => '',
        'next' => 0, 'base' => 0, 'runStart' => 0, 'runUntil' => 0, 'retries' => 0, 'retryAt' => 0, 'ended' => 0,
        'moving' => '', 'appOff' => false, 'items' => array());
}

function fb_dl_name($v, &$error)
{
    $v = trim(is_string($v) ? $v : '');
    if ($v === '') { $error = 'Give the list a name.'; return null; }
    if (strlen($v) > 100 || preg_match('/[\x00-\x1f\x7f]/', $v)) { $error = 'A list name is at most 100 characters, without control characters.'; return null; }
    return $v;
}

function fb_dl_tz($sc)
{
    try {
        return new DateTimeZone(isset($sc['tz']) && is_string($sc['tz']) && $sc['tz'] !== '' ? $sc['tz'] : 'UTC');
    } catch (Exception $e) {
        return new DateTimeZone('UTC');
    }
}

// "2026-12-24T18:30" in the list's time zone -> a timestamp (null when it is not such a time)
function fb_dl_ts($s, $tz)
{
    if (!is_string($s) || !preg_match('/^(\d{4})-(\d{2})-(\d{2})T(\d{2}):(\d{2})$/', $s, $m)) return null;
    $d = new DateTime('now', $tz);
    $d->setDate((int)$m[1], (int)$m[2], (int)$m[3]);
    $d->setTime((int)$m[4], (int)$m[5], 0);
    return $d->getTimestamp();
}

function fb_dl_when($ts, $sc)
{
    $d = new DateTime('now', fb_dl_tz($sc));
    $d->setTimestamp($ts);
    return $d->format('j M Y H:i');
}

function fb_dl_ints($v, $min, $max)
{
    $out = array();
    foreach (is_array($v) ? $v : array() as $x) {
        if (is_int($x) || (is_string($x) && preg_match('/^\d+$/', $x))) { $x = (int)$x; if ($x >= $min && $x <= $max) $out[$x] = $x; }
    }
    sort($out);
    return array_values($out);
}

function fb_dl_clean_sched($in, $old, &$error)
{
    if (!is_array($in)) { $error = 'Bad schedule.'; return null; }
    $g = function ($k, $d) use ($in) { return isset($in[$k]) ? $in[$k] : $d; };
    $sc = fb_dl_default_sched();
    $type = (string)$g('type', 'none');
    if (!in_array($type, array('none', 'once', 'daily', 'weekly', 'monthly'), true)) { $error = 'Bad schedule.'; return null; }
    $sc['type'] = $type;
    $sc['tz'] = fb_dl_tz($in)->getName();
    $tz = fb_dl_tz($sc);
    $sc['start'] = is_string($g('start', '')) ? $g('start', '') : '';
    if ($type === 'none') { if (fb_dl_ts($sc['start'], $tz) === null) $sc['start'] = ''; }
    elseif (fb_dl_ts($sc['start'], $tz) === null) { $error = 'Choose the date and time the list starts.'; return null; }
    $sc['every'] = max(1, min(365, (int)$g('every', 1)));
    $sc['days'] = fb_dl_ints($g('days', array()), 1, 7);
    $sc['months'] = fb_dl_ints($g('months', array()), 1, 12);
    $md = fb_dl_ints($g('mdays', array()), 1, 31);
    if (in_array('last', is_array($g('mdays', array())) ? $g('mdays', array()) : array(), true)) $md[] = 'last';
    $sc['mdays'] = $md;
    if ($type === 'weekly' && !$sc['days']) { $error = 'Tick at least one day of the week.'; return null; }
    if ($type === 'monthly' && !$sc['months']) { $error = 'Tick at least one month.'; return null; }
    if ($type === 'monthly' && !$sc['mdays']) { $error = 'Tick at least one day of the month.'; return null; }
    $rep = is_array($g('rep', null)) ? $in['rep'] : array();
    $sc['rep'] = array('on' => !empty($rep['on']), 'every' => max(60, min(2678400, (int)(isset($rep['every']) ? $rep['every'] : 3600))),
        'dur' => max(0, min(31536000, (int)(isset($rep['dur']) ? $rep['dur'] : 86400))), 'stop' => !empty($rep['stop']));
    if ($sc['rep']['on'] && $sc['rep']['dur'] > 0 && $sc['rep']['dur'] <= $sc['rep']['every']) { $error = 'The repetition duration must be longer than the time between repeats.'; return null; }
    $ex = is_array($g('expire', null)) ? $in['expire'] : array();
    $sc['expire'] = array('on' => !empty($ex['on']), 'at' => isset($ex['at']) && is_string($ex['at']) ? $ex['at'] : '');
    if ($sc['expire']['on'] && $type !== 'none') {
        $e = fb_dl_ts($sc['expire']['at'], $tz);
        if ($e === null) { $error = 'Choose when the schedule expires.'; return null; }
        if ($e <= fb_dl_ts($sc['start'], $tz)) { $error = 'The schedule must expire after it starts.'; return null; }
    }
    // a one-time start that has passed would never run (a start missed while the NAS was off is another thing)
    $changed = !is_array($old) || $old['type'] !== $sc['type'] || $old['start'] !== $sc['start'];
    if ($type === 'once' && $changed && !$sc['rep']['on'] && fb_dl_ts($sc['start'], $tz) < fb_dl_now() - 60) {
        $error = 'That time has passed: choose a later one, or use Start now.'; return null;
    }
    return $sc;
}

function fb_dl_clean_set($in)
{
    $s = fb_dl_default_set();
    if (!is_array($in)) return $s;
    $s['missed'] = !empty($in['missed']);
    $r = isset($in['retry']) && is_array($in['retry']) ? $in['retry'] : array();
    $s['retry'] = array('on' => !empty($r['on']), 'every' => max(60, min(86400, (int)(isset($r['every']) ? $r['every'] : 600))),
        'times' => max(1, min(99, (int)(isset($r['times']) ? $r['times'] : 3))));
    $t = isset($in['limit']) && is_array($in['limit']) ? $in['limit'] : array();
    $s['limit'] = array('on' => !empty($t['on']), 'sec' => max(60, min(2678400, (int)(isset($t['sec']) ? $t['sec'] : 259200))));
    $d = isset($in['del']) && is_array($in['del']) ? $in['del'] : array();
    $s['del'] = array('on' => !empty($d['on']), 'sec' => max(0, min(31536000, (int)(isset($d['sec']) ? $d['sec'] : 2592000))));
    return $s;
}

// ---------------------------------------------------------------------------------------------
// When a schedule starts the list next

function fb_dl_day($y, $m, $d)
{
    return (int)floor(gmmktime(0, 0, 0, $m, $d, $y) / 86400);
}

function fb_dl_matches($sc, $dn, $sdn)
{
    if ($dn < $sdn) return false;
    $p = explode('-', gmdate('Y-n-j-N-t', $dn * 86400));
    $every = max(1, (int)$sc['every']);
    switch ($sc['type']) {
        case 'once':
            return $dn === $sdn;
        case 'daily':
            return ($dn - $sdn) % $every === 0;
        case 'weekly':                                   // weeks start on Monday; "every 2 weeks" counts from the start's week
            if (!in_array((int)$p[3], $sc['days'], true)) return false;
            $w0 = $sdn - (int)gmdate('N', $sdn * 86400) + 1;
            $w = $dn - (int)$p[3] + 1;
            return ((int)(($w - $w0) / 7)) % $every === 0;
        case 'monthly':
            if (!in_array((int)$p[1], $sc['months'], true)) return false;
            return in_array((int)$p[2], $sc['mdays'], true) || (in_array('last', $sc['mdays'], true) && $p[2] === $p[4]);
    }
    return false;
}

function fb_dl_at($dn, $hh, $mi, $tz)
{
    $p = explode('-', gmdate('Y-n-j', $dn * 86400));
    $d = new DateTime('now', $tz);
    $d->setDate((int)$p[0], (int)$p[1], (int)$p[2]);
    $d->setTime($hh, $mi, 0);
    return $d->getTimestamp();
}

// the first start after $after: array(time, start of its repetition window), or null when there is none
function fb_dl_next($sc, $after)
{
    if (!is_array($sc) || empty($sc['type']) || $sc['type'] === 'none') return null;
    if (!preg_match('/^(\d{4})-(\d{2})-(\d{2})T(\d{2}):(\d{2})$/', (string)$sc['start'], $m)) return null;
    $tz = fb_dl_tz($sc);
    $sdn = fb_dl_day((int)$m[1], (int)$m[2], (int)$m[3]);
    $hh = (int)$m[4];
    $mi = (int)$m[5];
    $exp = !empty($sc['expire']['on']) ? fb_dl_ts($sc['expire']['at'], $tz) : null;
    $rep = !empty($sc['rep']['on']);
    $every = $rep ? max(60, (int)$sc['rep']['every']) : 0;
    $dur = $rep ? (int)$sc['rep']['dur'] : 0;
    $adn = (int)floor($after / 86400);
    $from = $sc['type'] === 'once' ? $sdn : max($sdn, $adn - ($rep ? ($dur > 0 ? (int)ceil($dur / 86400) + 1 : 400) : 1));
    $best = null;
    $bestBase = null;
    for ($dn = $from; $dn <= $adn + 800; $dn++) {
        if ($sc['type'] === 'once' && $dn > $sdn) break;
        if (!fb_dl_matches($sc, $dn, $sdn)) continue;
        $base = fb_dl_at($dn, $hh, $mi, $tz);
        if ($best !== null && $base > $best) break;
        if ($exp !== null && $base > $exp) break;
        $t = null;
        if ($base > $after) $t = $base;
        elseif ($rep) {
            $c = $base + ((int)floor(($after - $base) / $every) + 1) * $every;
            if ($dur === 0 || $c < $base + $dur) $t = $c;
        }
        if ($t === null || ($exp !== null && $t > $exp)) continue;
        if ($best === null || $t < $best) { $best = $t; $bestBase = $base; }
    }
    return $best === null ? null : array($best, $bestBase);
}

function fb_dl_plan(&$l, $after)
{
    $n = fb_dl_next($l['sched'], $after);
    $l['next'] = $n ? $n[0] : 0;
    $l['base'] = $n ? $n[1] : 0;
}

// ---------------------------------------------------------------------------------------------
// Items

// an item from the Download from URL window: checked as if it were started now; only the fields it needs are kept
function fb_dl_check_item($user, $x, &$error)
{
    if (!is_array($x) || !isset($x['kind'], $x['req']) || !is_array($x['req'])) { $error = 'Bad item.'; return null; }
    $req = $x['req'];
    if ($x['kind'] === 'wget') {
        $keys = array('loc', 'path', 'url', 'name', 'policy', 'cont', 'nocert', 'agent', 'login', 'password', 'header', 'timeout', 'tries', 'rate', 'owner');
        $r = fb_wget_start($user, $req, $error, array('dry' => true));
    } elseif ($x['kind'] === 'ai') {
        $keys = array('service', 'id', 'loc', 'path', 'owner', 'token', 'sub', 'rev', 'tag', 'size', 'bucket', 'prefix');
        $r = fb_ai_start($user, $req, $error, array('dry' => true));
    } else { $error = 'Bad item.'; return null; }
    if ($r === null) return null;
    $clean = array();
    foreach ($keys as $k) if (isset($req[$k]) && is_scalar($req[$k])) $clean[$k] = $req[$k];
    if ($x['kind'] === 'ai' && isset($req['files']) && is_array($req['files'])) {
        $clean['files'] = array();
        foreach ($req['files'] as $f) if (is_array($f) && isset($f['path'])) $clean['files'][] = array('path' => (string)$f['path'], 'size' => isset($f['size']) ? (float)$f['size'] : 0);
    }
    return array('id' => bin2hex(random_bytes(4)), 'kind' => $r['kind'], 'req' => $clean, 'label' => $r['label'], 'size' => (float)$r['size'],
        'state' => 'wait', 'done' => 0, 'err' => '', 'speed' => 0, 'job' => '', 'file' => '');
}

function fb_dl_part_name($it)
{
    return '.fb-wget-L' . $it['id'] . '.part';
}

// what an item has downloaded so far: array(path, path inside the target folder, partial?, bytes)
// (an Ollama model shares its parts with the other models in its folder, so it is never moved)
function fb_dl_item_files($user, $it, $all = false)
{
    $e = '';
    $dir = fb_resolve($user, isset($it['req']['loc']) ? (string)$it['req']['loc'] : '', isset($it['req']['path']) ? (string)$it['req']['path'] : '', $e);
    if ($dir === null || !is_dir($dir)) return array();
    $out = array();
    clearstatcache();
    if ($it['kind'] === 'url') {
        $name = $it['file'] !== '' ? $it['file'] : (string)$it['req']['name'];
        if ($it['state'] === 'ok' && fb_valid_name($name) && is_file($dir . '/' . $name)) $out[] = array($dir . '/' . $name, $name, false, fb_fsize($dir . '/' . $name));
        $p = fb_dl_part_name($it);
        if (is_file($dir . '/' . $p)) $out[] = array($dir . '/' . $p, $p, true, fb_fsize($dir . '/' . $p));
    } elseif ($it['kind'] === 'hf' && isset($it['req']['files']) && ($all || $it['done'] > 0 || $it['state'] === 'ok')) {
        $id = (string)$it['req']['id'];
        $base = !empty($it['req']['sub']) && strpos($id, '/') !== false ? substr($id, strpos($id, '/') + 1) . '/' : '';
        foreach ($it['req']['files'] as $f) {
            if (!fb_ai_path_ok($f['path'])) continue;
            $rel = $base . $f['path'];
            if (is_file($dir . '/' . $rel)) $out[] = array($dir . '/' . $rel, $rel, false, fb_fsize($dir . '/' . $rel));
            $pr = (dirname($rel) === '.' ? '' : dirname($rel) . '/') . '.' . basename($rel) . '.fb-part';
            if (is_file($dir . '/' . $pr)) $out[] = array($dir . '/' . $pr, $pr, true, fb_fsize($dir . '/' . $pr));
        }
    }
    return $out;
}

// the target folder and the path of an HF item's file in it
function fb_dl_hf_rel($it, $path)
{
    $id = (string)$it['req']['id'];
    return (!empty($it['req']['sub']) && strpos($id, '/') !== false ? substr($id, strpos($id, '/') + 1) . '/' : '') . $path;
}

// partly downloaded files of an item are removed (its finished files stay)
function fb_dl_drop_parts($user, &$it)
{
    foreach (fb_dl_item_files($user, $it) as $f) if ($f[2]) @unlink($f[0]);
    if ($it['state'] !== 'ok') $it['done'] = 0;
}

function fb_dl_cancel_running($l)
{
    foreach ($l['items'] as $it) if ($it['state'] === 'run' && $it['job'] !== '') @touch(fb_paths()['jobs'] . '/' . $it['job'] . '.cancel');
}

// ---------------------------------------------------------------------------------------------
// Running

// a run downloads the items that are not finished; when all are, all of them again
function fb_dl_begin(&$l, $now, $note)
{
    $todo = false;
    foreach ($l['items'] as $it) if ($it['state'] !== 'ok') $todo = true;
    foreach ($l['items'] as &$it) {
        if ($todo && $it['state'] === 'ok') continue;
        if (!$todo) $it['done'] = 0;
        $it['state'] = 'wait';
        $it['err'] = '';
        $it['speed'] = 0;
    }
    unset($it);
    $l['state'] = 'run';
    $l['want'] = '';
    $l['note'] = $note;
    $l['runStart'] = $now;
    $l['runBytes'] = 0;
    $n = 0;
    foreach ($l['items'] as $it) if ($it['state'] === 'wait') $n++;
    fb_dl_l($l, '=== Started' . ($note === 'manual' ? ' with Start now' : ($note !== '' ? ': ' . $note : ' as scheduled')) . ': ' . $n . ' of ' . count($l['items']) . ' item' . (count($l['items']) === 1 ? '' : 's') . ' to download' . ($n < count($l['items']) ? ' (the others are finished)' : '') . '.');
    $l['retries'] = 0;
    $l['retryAt'] = 0;
    $l['runUntil'] = 0;
    $rep = $l['sched']['rep'];
    if ($note !== 'manual' && !empty($rep['on']) && !empty($rep['stop']) && $rep['dur'] > 0 && $l['base'] > 0) $l['runUntil'] = $l['base'] + $rep['dur'];
    if ($note === 'manual') $l['note'] = '';
}

function fb_dl_start_item(&$l, &$it)
{
    $e = '';
    $dir = fb_resolve($l['user'], isset($it['req']['loc']) ? (string)$it['req']['loc'] : '', isset($it['req']['path']) ? (string)$it['req']['path'] : '', $e);
    if ($dir === null) { $it['state'] = 'err'; $it['err'] = $e; return; }
    $need = $it['size'] > 0 ? $it['size'] - $it['done'] : 0;
    $free = @disk_free_space($dir);
    if ($need > 0 && $free !== false && $free < $need + 33554432) {
        $l['state'] = 'pause';
        $l['ended'] = fb_dl_now();
        $l['note'] = 'Paused: not enough free space for "' . $it['label'] . '" (it needs ' . fb_dl_human($need) . ', ' . fb_dl_human($free) . ' is free).';
        fb_dl_l($l, $l['note']);
        return;
    }
    $opts = array('list' => $l['id'], 'listName' => $l['name'], 'tz' => isset($l['sched']['tz']) ? $l['sched']['tz'] : '');
    fb_dl_l($l, '--- ' . fb_dl_iname($l, $it) . ': starting, into ' . fb_dl_place($it) . ($it['size'] > 0 ? ' (' . fb_dl_human($it['size']) . ($it['done'] > 0 ? ', ' . fb_dl_human($it['done']) . ' already there' : '') . ')' : '') . '.');
    $it['d0'] = $it['done'];
    $it['t0'] = fb_dl_now();
    $err = '';
    if ($it['kind'] === 'url') {
        $opts['part'] = fb_dl_part_name($it);
        $r = fb_wget_start($l['user'], $it['req'], $err, $opts);
    } else {
        $r = fb_ai_start($l['user'], $it['req'], $err, $opts);
    }
    if ($r === null) { $it['state'] = 'err'; $it['err'] = $err; fb_dl_l($l, fb_dl_iname($l, $it) . ': FAILED to start - ' . $err); return; }
    if (!empty($r['skipped'])) { $it['state'] = 'ok'; $it['err'] = 'It was already there, so it was skipped.'; fb_dl_l($l, fb_dl_iname($l, $it) . ': it was already there, so it was skipped.'); return; }
    $it['state'] = 'run';
    $it['job'] = $r['id'];
    $it['speed'] = 0;
}

// one look at a list: follows its running item, starts the next one, and what the schedule and settings say.
// Returns true when the list changed, 'delete' when it is to be deleted.
function fb_dl_tick(&$l, $now)
{
    $before = json_encode($l);
    $jobs = fb_paths()['jobs'];
    if ($l['moving'] !== '') {
        $j = fb_read_json(fb_job_file($l['moving']));
        $pid = $j && isset($j['pid']) ? (int)$j['pid'] : 0;
        $dead = $j && $j['state'] === 'running' && $pid > 0 && !file_exists('/proc/' . $pid) && time() - (int)@filemtime(fb_job_file($l['moving'])) > 5;
        if (!$j || !in_array($j['state'], array('queued', 'running'), true) || $dead) {
            if ($j && $j['state'] !== 'done') $l['note'] = 'Moving the downloaded files did not finish: ' . ($j['errors'] ? implode(' / ', array_slice($j['errors'], 0, 3)) : 'it stopped') . '.';
            $l['moving'] = '';
        }
    }
    $running = false;
    foreach ($l['items'] as &$it) {
        if ($it['state'] !== 'run') continue;
        $j = $it['job'] !== '' ? fb_read_json(fb_job_file($it['job'])) : null;
        if (!$j) { $it['state'] = 'wait'; $it['job'] = ''; fb_dl_l($l, fb_dl_iname($l, $it) . ': its download is gone; it starts again.'); continue; }       // the job is gone: started again
        $it['done'] = (float)$j['bytesDone'];
        if ($j['bytes'] > $it['size']) $it['size'] = (float)$j['bytes'];
        $it['speed'] = isset($j['speed']) ? (int)$j['speed'] : 0;
        if (in_array($j['state'], array('queued', 'running'), true)) {
            $pid = isset($j['pid']) ? (int)$j['pid'] : 0;
            $age = time() - (int)@filemtime(fb_job_file($it['job']));
            if (($j['state'] === 'queued' && $age > 60) || ($j['state'] === 'running' && $pid > 0 && !file_exists('/proc/' . $pid) && $age > 5)) {
                $it['state'] = 'wait';                  // the NAS was restarted (or the job was killed): carried on
                $it['job'] = '';
                $it['speed'] = 0;
                if (!empty($j['flist'])) $it['flist'] = $j['flist'];
                fb_dl_l($l, fb_dl_iname($l, $it) . ': its download ' . ($j['state'] === 'queued' ? 'did not start' : 'is no longer running (the NAS was restarted, or it was ended)') . '; it starts again and continues what it has.');
                continue;
            }
            $running = true;
            if ($l['want'] !== '' && !file_exists($jobs . '/' . $it['job'] . '.cancel')) @touch($jobs . '/' . $it['job'] . '.cancel');
            continue;
        }
        if (!empty($j['flist'])) $it['flist'] = $j['flist'];
        $got = max(0, $it['done'] - (isset($it['d0']) ? $it['d0'] : 0));
        $l['runBytes'] = (isset($l['runBytes']) ? $l['runBytes'] : 0) + $got;
        $took = fb_dl_rate($got, isset($it['t0']) && $it['t0'] > 0 ? $now - $it['t0'] : 0);
        if ($j['state'] === 'done') {
            $it['state'] = 'ok';
            $it['err'] = '';
            if ($it['kind'] === 'url' && !empty($j['current'])) $it['file'] = (string)$j['current'];
            if ($it['done'] > $it['size']) $it['size'] = $it['done'];
            fb_dl_l($l, fb_dl_iname($l, $it) . ': finished (' . $took . ' downloaded this time).');
        } elseif ($j['state'] === 'cancelled') {
            if ($l['want'] === '') {                    // cancelled in the jobs line: the list stops (it would only start it again)
                $l['want'] = 'stop';
                $l['note'] = 'Stopped: the download of "' . $it['label'] . '" was cancelled.';
            }
            $it['state'] = $l['want'] === 'stop' ? 'stop' : 'pause';
            fb_dl_l($l, fb_dl_iname($l, $it) . ': ' . ($it['state'] === 'stop' ? 'stopped' : 'paused') . ' (' . $took . ' downloaded this time).');
        } else {
            $it['state'] = 'err';
            $it['err'] = $j['errors'] ? implode(' / ', array_slice($j['errors'], 0, 3)) : 'It stopped with an error.';
            fb_dl_l($l, fb_dl_iname($l, $it) . ': FAILED - ' . $it['err'] . ' (' . $took . ' downloaded this time).');
        }
        unset($it['d0'], $it['t0']);
        $it['job'] = '';
        $it['speed'] = 0;
    }
    unset($it);
    if ($l['want'] !== '' && !$running) {
        $l['state'] = $l['want'];
        foreach ($l['items'] as &$it) if ($l['want'] === 'stop' && $it['state'] === 'pause') $it['state'] = 'stop';
        unset($it);
        $l['want'] = '';
        $l['ended'] = $now;
        fb_dl_l($l, '=== ' . ($l['note'] !== '' ? $l['note'] : ($l['state'] === 'stop' ? 'Stopped.' : 'Paused.')) . ' ' . fb_dl_stats($l, $now));
    }
    if ($l['state'] === 'run' && $l['want'] === '') {
        $lim = $l['set']['limit'];
        if (!empty($lim['on']) && $l['runStart'] > 0 && $now - $l['runStart'] > $lim['sec']) {
            $l['want'] = 'stop';
            $l['note'] = 'Stopped: it ran longer than ' . fb_dl_span($lim['sec']) . '.';
        } elseif ($l['runUntil'] > 0 && $now >= $l['runUntil']) {
            $l['want'] = 'stop';
            $l['note'] = 'Stopped at the end of the repetition duration.';
        }
        if ($l['want'] !== '') {
            fb_dl_cancel_running($l);
            if (!$running) { $l['state'] = 'stop'; $l['want'] = ''; $l['ended'] = $now; fb_dl_l($l, '=== ' . $l['note'] . ' ' . fb_dl_stats($l, $now)); }
        }
    }
    // the next item, one at a time, in the list's order
    if ($l['state'] === 'run' && $l['want'] === '' && !$running && $l['moving'] === '') {
        $next = null;
        foreach ($l['items'] as $k => $it) {
            if (in_array($it['state'], array('wait', 'pause', 'stop'), true)) { $next = $k; break; }
        }
        if ($next !== null) fb_dl_start_item($l, $l['items'][$next]);
        else {
            $err = false;
            foreach ($l['items'] as $it) if ($it['state'] === 'err') $err = true;
            $l['state'] = $err ? 'err' : 'ok';
            $l['ended'] = $now;
            $r = $l['set']['retry'];
            if ($err && !empty($r['on']) && $l['retries'] < $r['times']) $l['retryAt'] = $now + $r['every'];
            else $l['retryAt'] = 0;
            fb_dl_l($l, '=== Finished' . ($err ? ' with errors' : '') . '. ' . fb_dl_stats($l, $now) . ($l['retryAt'] ? ' The failed items are tried again at ' . fb_dl_when($l['retryAt'], $l['sched']) . '.' : ''));
            if ($l['note'] !== '' && strpos($l['note'], 'Trying') === 0) $l['note'] = '';
        }
    }
    // the failed items again, as the settings say
    if ($l['state'] === 'err' && $l['retryAt'] > 0 && $now >= $l['retryAt']) {
        $l['retries']++;
        $l['retryAt'] = 0;
        foreach ($l['items'] as &$it) if ($it['state'] === 'err') { $it['state'] = 'wait'; $it['err'] = ''; }
        unset($it);
        $l['state'] = 'run';
        $l['note'] = 'Trying the failed items again (' . $l['retries'] . ' of ' . $l['set']['retry']['times'] . ').';
        $l['runBytes'] = 0;
        $l['runStart'] = $now;
        fb_dl_l($l, '=== ' . $l['note']);
    }
    // the schedule
    if ($l['next'] > 0 && $now >= $l['next']) {
        $due = $l['next'];
        $late = $now - $due > 90;
        if (in_array($l['state'], array('run', 'pause'), true) || $l['want'] !== '' || $l['moving'] !== '' || !$l['items']) {
            // still running (or paused): this start is left out, as Task Scheduler does
            if ($l['items']) fb_dl_l($l, 'The start at ' . fb_dl_when($due, $l['sched']) . ' was left out: the list was still ' . ($l['state'] === 'pause' ? 'paused' : 'running') . '.');
        } elseif ($late && empty($l['set']['missed'])) {
            $l['note'] = 'The start at ' . fb_dl_when($due, $l['sched']) . ' was missed.';
            fb_dl_l($l, $l['note'] . ' (the settings say not to run it late)');
        } else {
            fb_dl_begin($l, $now, $late ? 'Started late: it was due at ' . fb_dl_when($due, $l['sched']) . '.' : '');
        }
        fb_dl_plan($l, max($now, $due));
    }
    // a list that will not run again is deleted after a while, if the settings say so (its files stay)
    $d = $l['set']['del'];
    if (!empty($d['on']) && $l['sched']['type'] !== 'none' && !$l['next'] && $l['ended'] > 0 && in_array($l['state'], array('ok', 'err', 'stop'), true)
        && $now - $l['ended'] >= $d['sec']) return 'delete';
    return json_encode($l) !== $before;
}

function fb_dl_span($s)
{
    if ($s % 86400 === 0) return ($s / 86400) . ' day' . ($s === 86400 ? '' : 's');
    if ($s % 3600 === 0) return ($s / 3600) . ' hour' . ($s === 3600 ? '' : 's');
    return round($s / 60) . ' minutes';
}

// "3 of 5 items finished, 1 failed, 1 not yet; 12.3 GB downloaded in 2 h 3 min (1.7 MB/s)"
function fb_dl_stats($l, $now)
{
    $c = array('ok' => 0, 'err' => 0);
    $left = 0;
    foreach ($l['items'] as $it) { if (isset($c[$it['state']])) $c[$it['state']]++; else $left++; }
    $t = $c['ok'] . ' of ' . count($l['items']) . ' item' . (count($l['items']) === 1 ? '' : 's') . ' finished' . ($c['err'] ? ', ' . $c['err'] . ' failed' : '') . ($left ? ', ' . $left . ' not finished' : '');
    $b = isset($l['runBytes']) ? $l['runBytes'] : 0;
    return $t . '; this run: ' . fb_dl_rate($b, $l['runStart'] > 0 ? $now - $l['runStart'] : 0) . '.';
}

// every list once (the runner): array(something running?, the next time something is due)
function fb_dl_tick_all()
{
    $lk = fb_dl_lock();
    $now = fb_dl_now();
    $busy = false;
    $due = null;
    foreach (fb_dl_all() as $l) {
        $r = fb_dl_tick($l, $now);
        if ($r === 'delete') {
            foreach ($l['items'] as $it) fb_dl_drop_parts($l['user'], $it);
            @unlink(fb_dl_file($l['id']));
            @unlink(fb_dl_log_file($l['id']));
            continue;
        }
        if ($r) fb_dl_save($l);
        if ($l['state'] === 'run' || $l['want'] !== '' || $l['moving'] !== '') $busy = true;
        foreach (array($l['next'], $l['retryAt']) as $t) if ($t > 0 && ($due === null || $t < $due)) $due = $t;
        if ($l['set']['del']['on'] && $l['ended'] > 0 && !$l['next']) {
            $t = $l['ended'] + $l['set']['del']['sec'];
            if ($due === null || $t < $due) $due = $t;
        }
    }
    fb_dl_unlock($lk);
    return array($busy, $due);
}

// the app is turned off: running lists pause (and carry on when it is turned on again)
function fb_dl_app_off()
{
    $lk = fb_dl_lock();
    foreach (fb_dl_all() as $l) {
        if ($l['state'] !== 'run') continue;
        $l['want'] = 'pause';
        $l['appOff'] = true;
        $l['note'] = 'Paused while the File Browser was turned off.';
        fb_dl_l($l, 'The File Browser is being turned off (or updated): the list pauses.');
        fb_dl_cancel_running($l);
        fb_dl_save($l);
    }
    fb_dl_unlock($lk);
}

function fb_dl_app_on()
{
    $lk = fb_dl_lock();
    foreach (fb_dl_all() as $l) {
        if (empty($l['appOff'])) continue;
        $l['appOff'] = false;
        if (in_array($l['state'], array('run', 'pause'), true)) { $l['state'] = 'run'; $l['want'] = ''; $l['note'] = ''; fb_dl_l($l, 'The File Browser is on again: the list carries on.'); }
        fb_dl_save($l);
    }
    fb_dl_unlock($lk);
}

// ---------------------------------------------------------------------------------------------
// What the page sees, and what it may do

function fb_dl_public($l)
{
    $items = array();
    foreach ($l['items'] as $it) {
        $items[] = array('id' => $it['id'], 'kind' => $it['kind'], 'label' => $it['label'], 'loc' => (string)$it['req']['loc'], 'path' => (string)$it['req']['path'],
            'size' => $it['size'], 'done' => $it['done'], 'state' => $it['state'], 'err' => $it['err'], 'speed' => $it['speed'],
            'url' => $it['kind'] === 'url' ? (string)$it['req']['url'] : '', 'login' => !empty($it['req']['login']) || !empty($it['req']['token']),
            'files' => $it['kind'] === 'hf' && isset($it['req']['files']) ? count($it['req']['files']) : ($it['kind'] === 'ollama' && !empty($it['flist']) ? count($it['flist']) : 1));
    }
    $state = $l['state'];
    if ($state === 'new') $state = $l['next'] ? 'sch' : 'wait';
    if ($l['want'] !== '') $state = $l['want'] === 'pause' ? 'pausing' : 'stopping';
    return array('id' => $l['id'], 'name' => $l['name'], 'state' => $state, 'note' => $l['note'], 'next' => $l['next'], 'sched' => $l['sched'],
        'set' => $l['set'], 'ended' => $l['ended'], 'runStart' => $l['runStart'], 'moving' => $l['moving'] !== '', 'retryAt' => $l['retryAt'], 'items' => $items);
}

function fb_dl_lists($user)
{
    fb_dl_ensure_runner();
    $out = array();
    foreach (fb_dl_all($user) as $l) $out[] = fb_dl_public($l);
    usort($out, function ($a, $b) { return strcasecmp($a['name'], $b['name']); });
    return $out;
}

// how many lists are in which state (the badge on the Download manager button)
function fb_dl_counts($user)
{
    fb_dl_ensure_runner();
    $c = array('total' => 0, 'stop' => 0, 'ok' => 0, 'err' => 0, 'run' => 0, 'pause' => 0, 'sch' => 0, 'wait' => 0);
    foreach (fb_dl_all($user) as $l) {
        $st = fb_dl_public($l)['state'];
        if ($st === 'pausing' || $st === 'stopping') $st = 'run';
        $c['total']++;
        if (isset($c[$st])) $c[$st]++;
    }
    return $c;
}

function fb_dl_own($user, $id, &$error)
{
    $l = fb_dl_load($id);
    if (!$l || $l['user'] !== $user) { $error = 'That list is not there any more.'; return null; }
    return $l;
}

function fb_dl_busy($l)
{
    return in_array($l['state'], array('run', 'pause'), true) || $l['want'] !== '' || $l['moving'] !== '';
}

// adds an item to a list (a new one when 'newName' is given)
function fb_dl_add($user, $in, &$error)
{
    $item = fb_dl_check_item($user, isset($in['item']) ? $in['item'] : null, $error);
    if ($item === null) return null;
    $lk = fb_dl_lock();
    $r = null;
    if (isset($in['list']) && $in['list'] !== '') {
        $l = fb_dl_own($user, (string)$in['list'], $error);
    } else {
        $name = fb_dl_name(isset($in['newName']) ? $in['newName'] : '', $error);
        $l = $name === null ? null : fb_dl_new($user, $name);
        if ($l && count(fb_dl_all($user)) >= FB_DL_MAX_LISTS) { $error = 'You have ' . FB_DL_MAX_LISTS . ' lists already.'; $l = null; }
        if ($l) $l['sched']['tz'] = fb_dl_tz(array('tz' => isset($in['tz']) ? $in['tz'] : 'UTC'))->getName();
    }
    if ($l && count($l['items']) >= FB_DL_MAX_ITEMS) { $error = 'A list holds at most ' . FB_DL_MAX_ITEMS . ' items.'; $l = null; }
    if ($l) {
        $l['items'][] = $item;
        if (fb_dl_save($l)) { $r = array('id' => $l['id'], 'name' => $l['name']); fb_dl_l($l, 'Added: "' . $item['label'] . '", into ' . fb_dl_place($item) . '.'); }
        else $error = 'The list could not be saved.';
    }
    fb_dl_unlock($lk);
    if ($r) { fb_dl_wake(); fb_dl_ensure_runner(); }
    return $r;
}

// what changing the target folder of some items would mean: may the user write there, is there room, what is moved
function fb_dl_target_check($user, $in, &$error)
{
    $l = fb_dl_own($user, isset($in['id']) ? (string)$in['id'] : '', $error);
    if ($l === null) return null;
    $e = '';
    $loc = null;
    $dir = fb_resolve_writable($user, isset($in['loc']) ? (string)$in['loc'] : '', isset($in['path']) ? (string)$in['path'] : '', $e, $loc);
    if ($dir !== null && fb_root_top($loc, $dir)) { $dir = null; $e = FB_ROOT_TOP; }
    if ($dir === null) return array('write' => false, 'why' => $e);
    $st = @stat($dir);
    $free = @disk_free_space($dir);
    $ids = isset($in['items']) && is_array($in['items']) ? $in['items'] : array();
    $move = !empty($in['move']);
    $r = array('write' => true, 'free' => $free === false ? -1 : (float)$free, 'need' => max(0, (float)(isset($in['more']) ? $in['more'] : 0)), 'unknown' => 0,
        'moveFinished' => 0, 'movePartial' => 0, 'moveBytes' => 0, 'cross' => false, 'conflicts' => array(), 'ollama' => 0);
    foreach ($l['items'] as $it) {
        if (!in_array($it['id'], $ids, true)) continue;
        $moveIt = $move && $it['kind'] !== 'ollama';
        if ($it['kind'] === 'ollama' && ($it['done'] > 0 || $it['state'] === 'ok')) $r['ollama']++;
        foreach (fb_dl_item_files($user, $it) as $f) {
            if (dirname($f[0]) . '/' === $dir . '/' . (dirname($f[1]) === '.' ? '' : dirname($f[1]) . '/')) continue;    // already there
            if ($it['kind'] === 'ollama') continue;
            if (!$f[2] && (file_exists($dir . '/' . $f[1]) || is_link($dir . '/' . $f[1]))) $r['conflicts'][] = $f[1];
            $r[$f[2] ? 'movePartial' : 'moveFinished']++;               // what could be moved (counted either way)
            $r['moveBytes'] += $f[3];
            $fs = @stat($f[0]);
            if ($fs && $st && $fs['dev'] !== $st['dev']) { $r['cross'] = true; if ($moveIt) $r['need'] += $f[3]; }
        }
        if ($it['state'] !== 'ok') {
            if ($it['size'] > 0) $r['need'] += max(0, $it['size'] - ($moveIt ? $it['done'] : 0));
            else $r['unknown']++;
        }
        if ($it['kind'] === 'url' && $it['state'] !== 'ok' && fb_valid_name((string)$it['req']['name']) && file_exists($dir . '/' . $it['req']['name'])) $r['conflicts'][] = (string)$it['req']['name'];
    }
    $r['conflicts'] = array_values(array_unique($r['conflicts']));
    return $r;
}

// saves what the page changed: name, schedule, settings, items (their order, new ones, removed ones, target folders)
function fb_dl_save_page($user, $in, &$error)
{
    $lk = fb_dl_lock();
    $r = fb_dl_save_page_locked($user, $in, $error);
    fb_dl_unlock($lk);
    if ($r) { fb_dl_wake(); fb_dl_ensure_runner(); }
    return $r;
}

function fb_dl_save_page_locked($user, $in, &$error)
{
    $now = fb_dl_now();
    if (isset($in['id']) && $in['id'] !== '') {
        $l = fb_dl_own($user, (string)$in['id'], $error);
        if ($l === null) return null;
    } else {
        $name = fb_dl_name(isset($in['name']) ? $in['name'] : '', $error);
        if ($name === null) return null;
        if (count(fb_dl_all($user)) >= FB_DL_MAX_LISTS) { $error = 'You have ' . FB_DL_MAX_LISTS . ' lists already.'; return null; }
        $l = fb_dl_new($user, $name);
    }
    if (isset($in['name'])) {
        $n = fb_dl_name($in['name'], $error);
        if ($n === null) return null;
        $l['name'] = $n;
    }
    if (isset($in['sched'])) {
        $sc = fb_dl_clean_sched($in['sched'], $l['sched'], $error);
        if ($sc === null) return null;
        $l['sched'] = $sc;
        fb_dl_plan($l, $now);
    }
    if (isset($in['set'])) $l['set'] = fb_dl_clean_set($in['set']);
    if (isset($in['items']) && is_array($in['items'])) {
        if (count($in['items']) > FB_DL_MAX_ITEMS) { $error = 'A list holds at most ' . FB_DL_MAX_ITEMS . ' items.'; return null; }
        $old = array();
        foreach ($l['items'] as $it) $old[$it['id']] = $it;
        $items = array();
        $changes = array();
        foreach ($in['items'] as $x) {
            if (!is_array($x)) continue;
            if (isset($x['id']) && is_string($x['id']) && isset($old[$x['id']])) { $it = $old[$x['id']]; unset($old[$x['id']]); }
            elseif (isset($x['new'])) { $it = fb_dl_check_item($user, $x['new'], $error); if ($it === null) return null; }
            else continue;
            if (isset($x['loc'], $x['path']) && ((string)$x['loc'] !== (string)$it['req']['loc'] || (string)$x['path'] !== (string)$it['req']['path'])) {
                // only an item that is downloading keeps its target folder (and none while files are being moved)
                if (isset($x['id']) && ($it['state'] === 'run' || $l['moving'] !== '')) { $error = $l['moving'] !== '' ? 'The files of the list are still being moved.' : '"' . $it['label'] . '" is downloading: its target folder can be changed once it is paused, stopped or finished.'; return null; }
                $e = '';
                $loc = null;
                $d = fb_resolve_writable($user, (string)$x['loc'], (string)$x['path'], $e, $loc);
                if ($d !== null && fb_root_top($loc, $d)) { $d = null; $e = FB_ROOT_TOP; }
                if ($d === null) { $error = $it['label'] . ': ' . $e; return null; }
                $changes[] = array(count($items), $d, (string)$x['loc'], (string)$x['path'], !empty($x['move']));
            }
            $items[] = $it;
        }
        foreach ($old as $it) if ($it['state'] === 'run') { $error = '"' . $it['label'] . '" is downloading: pause or stop the list first.'; return null; }
        foreach ($old as $it) fb_dl_drop_parts($user, $it);     // removed items
        $moves = array();
        $rmdirs = array();
        foreach ($changes as $c) {
            $it = &$items[$c[0]];
            if ($c[4] && $it['kind'] !== 'ollama') {
                $files = fb_dl_item_files($user, $it);
                foreach ($files as $f) {
                    $to = $c[1] . '/' . $f[1];
                    if ($to !== $f[0]) $moves[] = array($f[0], $to);
                    for ($p = dirname($f[1]); $p !== '.' && $p !== '/' && $p !== ''; $p = dirname($p)) $rmdirs[substr($f[0], 0, strlen($f[0]) - strlen($f[1])) . $p] = 1;
                }
            } else {
                fb_dl_drop_parts($user, $it);
            }
            $it['req']['loc'] = $c[2];
            $it['req']['path'] = $c[3];
            if ($it['state'] !== 'ok') $it['state'] = 'wait';
            unset($it);
        }
        $l['items'] = $items;
        if ($moves) {
            $dirs = array_keys($rmdirs);
            usort($dirs, function ($a, $b) { return strlen($b) - strlen($a); });
            $p = fb_paths();
            fb_mkdir_private($p['jobs']);
            $id = bin2hex(random_bytes(8));
            $job = array('id' => $id, 'user' => $user, 'op' => 'relocate', 'label' => 'Moving the downloads of "' . $l['name'] . '"', 'moves' => $moves, 'rmdirs' => $dirs,
                'state' => 'queued', 'started' => time(), 'files' => 0, 'filesDone' => 0, 'bytes' => 0, 'bytesDone' => 0, 'current' => '', 'errors' => array(), 'items' => array());
            if (!fb_write_file(fb_job_file($id), json_encode($job))) { $error = 'The files could not be moved.'; return null; }
            $l['moving'] = $id;
            fb_job_spawn($id);
        }
    }
    if (!fb_dl_save($l)) { $error = 'The list could not be saved.'; return null; }
    return fb_dl_public($l);
}

// Start now / Resume, Pause, Stop for some lists
function fb_dl_cmd($user, $in, &$error)
{
    $cmd = isset($in['cmd']) ? (string)$in['cmd'] : '';
    if (!in_array($cmd, array('start', 'pause', 'stop'), true)) { $error = 'Unknown action.'; return false; }
    $ids = isset($in['ids']) && is_array($in['ids']) ? $in['ids'] : array();
    $lk = fb_dl_lock();
    $now = fb_dl_now();
    $msgs = array();
    foreach ($ids as $id) {
        $l = fb_dl_own($user, (string)$id, $e);
        if ($l === null) { $msgs[] = $e; continue; }
        if ($cmd === 'start') {
            if ($l['moving'] !== '') { $msgs[] = 'The files of "' . $l['name'] . '" are still being moved.'; continue; }
            if (!$l['items']) { $msgs[] = '"' . $l['name'] . '" has no items.'; continue; }
            if ($l['want'] !== '') { $msgs[] = '"' . $l['name'] . '" is still ' . ($l['want'] === 'pause' ? 'pausing' : 'stopping') . '.'; continue; }
            if ($l['state'] === 'pause') { $l['state'] = 'run'; $l['note'] = ''; fb_dl_l($l, '=== Resumed with the Resume button.'); }
            elseif ($l['state'] !== 'run') fb_dl_begin($l, $now, 'manual');
        } elseif ($cmd === 'pause') {
            if ($l['state'] !== 'run' || $l['want'] !== '') continue;
            $l['want'] = 'pause';
            $l['note'] = 'Paused with the Pause button at ' . fb_dl_when($now, $l['sched']) . '.';
            fb_dl_l($l, 'The Pause button was pressed.');
            fb_dl_cancel_running($l);
        } else {
            $l['note'] = 'Stopped with the Stop button at ' . fb_dl_when($now, $l['sched']) . '.';
            if ($l['state'] === 'run' || $l['state'] === 'pause') fb_dl_l($l, 'The Stop button was pressed.');
            if ($l['state'] === 'run' && $l['want'] !== 'stop') { $l['want'] = 'stop'; fb_dl_cancel_running($l); }
            elseif ($l['state'] === 'pause') {
                $l['state'] = 'stop';
                $l['want'] = '';
                $l['ended'] = $now;
                foreach ($l['items'] as &$it) if ($it['state'] === 'pause') $it['state'] = 'stop';
                unset($it);
            } else continue;
        }
        fb_dl_save($l);
    }
    fb_dl_unlock($lk);
    fb_dl_wake();
    fb_dl_ensure_runner();
    $error = implode("\n", $msgs);
    return true;
}

// deletes lists that are not running; what they downloaded stays (partly downloaded files are removed)
function fb_dl_delete($user, $in, &$error)
{
    $ids = isset($in['ids']) && is_array($in['ids']) ? $in['ids'] : array();
    $lk = fb_dl_lock();
    $msgs = array();
    foreach ($ids as $id) {
        $l = fb_dl_own($user, (string)$id, $e);
        if ($l === null) continue;
        if ($l['state'] === 'run' || $l['want'] !== '' || $l['moving'] !== '') { $msgs[] = '"' . $l['name'] . '" is running: stop it first.'; continue; }
        foreach ($l['items'] as $it) fb_dl_drop_parts($user, $it);
        @unlink(fb_dl_file($l['id']));
        @unlink(fb_dl_log_file($l['id']));
    }
    fb_dl_unlock($lk);
    $error = implode("\n", $msgs);
    return true;
}

// ---------------------------------------------------------------------------------------------
// One item: its details and its files with what each has downloaded (the page's item window and "Current
// progress"), changes to it, and the list's log

// what the page may see of an item (no password, no token)
function fb_dl_item_info($l, $it)
{
    $r = $it['req'];
    $g = function ($k, $d = '') use ($r) { return isset($r[$k]) && is_scalar($r[$k]) ? $r[$k] : $d; };
    $o = array('id' => $it['id'], 'kind' => $it['kind'], 'label' => $it['label'], 'state' => $it['state'], 'err' => $it['err'], 'size' => $it['size'],
        'done' => $it['done'], 'loc' => (string)$g('loc'), 'path' => (string)$g('path'), 'owner' => (string)$g('owner'), 'listState' => $l['state'], 'moving' => $l['moving'] !== '');
    if ($it['kind'] === 'url') {
        foreach (array('url', 'name', 'policy', 'header', 'login') as $k) $o[$k] = (string)$g($k);
        $o['agent'] = !empty($r['agent']);
        foreach (array('timeout', 'tries', 'rate') as $k) $o[$k] = $g($k, '');
        $o['cont'] = !empty($r['cont']);
        $o['nocert'] = !empty($r['nocert']);
        $o['hasPassword'] = (string)$g('password') !== '';
        $o['file'] = (string)$it['file'];
    } else {
        $o['model'] = (string)$g('id');
        $o['bucket'] = !empty($r['bucket']);
        $o['prefix'] = (string)$g('prefix');
        $o['rev'] = (string)$g('rev');
        $o['tag'] = (string)$g('tag');
        $o['sub'] = !empty($r['sub']);
        $o['hasToken'] = (string)$g('token') !== '';
        $o['files'] = isset($r['files']) ? $r['files'] : array();
    }
    return $o;
}

// the files of an item from the disk (when it is not downloading): name, size, downloaded, state, error
function fb_dl_item_disk($user, $it)
{
    $e = '';
    $dir = fb_resolve($user, isset($it['req']['loc']) ? (string)$it['req']['loc'] : '', isset($it['req']['path']) ? (string)$it['req']['path'] : '', $e);
    $errs = array();
    if (!empty($it['flist'])) foreach ($it['flist'] as $f) if ($f['e'] !== '') $errs[$f['n']] = $f['e'];
    $one = function ($rel, $size, $part) use ($dir, $errs, $it) {
        $f = array('n' => $rel, 's' => (float)$size, 'd' => 0.0, 'st' => 'wait', 'e' => isset($errs[$rel]) ? $errs[$rel] : '');
        if ($dir === null) return $f;
        $final = $dir . '/' . $rel;
        if (is_file($final) && ($it['kind'] !== 'url' || $it['state'] === 'ok')) {
            $have = fb_fsize($final);
            if ($size <= 0 || $have === (float)$size) { $f['d'] = $have; $f['s'] = $have; $f['st'] = 'ok'; $f['e'] = ''; return $f; }
        }
        if ($part !== '' && is_file($dir . '/' . $part)) { $f['d'] = fb_fsize($dir . '/' . $part); $f['st'] = 'part'; }
        if ($f['e'] !== '') $f['st'] = 'err';
        return $f;
    };
    $out = array();
    if ($it['kind'] === 'url') {
        $name = $it['file'] !== '' ? $it['file'] : (string)$it['req']['name'];
        $f = $one($name, $it['size'], fb_dl_part_name($it));
        if ($it['state'] === 'err' && $f['e'] === '') { $f['e'] = $it['err']; $f['st'] = 'err'; }
        $out[] = $f;
    } elseif ($it['kind'] === 'hf') {
        foreach (isset($it['req']['files']) ? $it['req']['files'] : array() as $x) {
            if (!fb_ai_path_ok($x['path'])) continue;
            $rel = fb_dl_hf_rel($it, $x['path']);
            $out[] = $one($rel, $x['size'], (dirname($rel) === '.' ? '' : dirname($rel) . '/') . '.' . basename($rel) . '.fb-part');
        }
    } elseif (!empty($it['flist'])) {                   // Ollama: the parts its last download found in the manifest
        foreach ($it['flist'] as $x) $out[] = $one($x['n'], $x['s'], (dirname($x['n']) === '.' ? '' : dirname($x['n']) . '/') . '.' . basename($x['n']) . '.fb-part');
    }
    return $out;
}

function fb_dl_find_item(&$l, $id)
{
    foreach ($l['items'] as $k => $it) if ($it['id'] === $id) return $k;
    return null;
}

// an item's window: its details, and its files with their progress (from the running download, or the disk)
function fb_dl_item_get($user, $in, &$error)
{
    $l = fb_dl_own($user, isset($in['id']) ? (string)$in['id'] : '', $error);
    if ($l === null) return null;
    $k = fb_dl_find_item($l, isset($in['item']) ? (string)$in['item'] : '');
    if ($k === null) { $error = 'That item is not in the list any more.'; return null; }
    $it = $l['items'][$k];
    $r = array('item' => fb_dl_item_info($l, $it), 'files' => array(), 'running' => false, 'current' => '', 'speed' => 0, 'started' => 0, 'bytes' => 0, 'bytesDone' => 0);
    if ($it['state'] === 'run' && $it['job'] !== '') {
        $j = fb_read_json(fb_job_file($it['job']));
        if ($j) {
            $r['running'] = in_array($j['state'], array('queued', 'running'), true);
            $r['current'] = (string)$j['current'];
            $r['speed'] = isset($j['speed']) ? (int)$j['speed'] : 0;
            $r['started'] = (int)$j['started'];
            $r['bytes'] = (float)$j['bytes'];
            $r['bytesDone'] = (float)$j['bytesDone'];
            if (!empty($j['flist'])) $r['files'] = $j['flist'];
            elseif ($j['op'] === 'wget') $r['files'] = array(array('n' => (string)$j['name'], 's' => (float)$j['bytes'], 'd' => (float)$j['bytesDone'], 'st' => 'run', 'e' => ''));
        }
    }
    if (!$r['files']) $r['files'] = fb_dl_item_disk($user, $it);
    return $r;
}

// an item changed in its window: the same checks as a new one; its password or token stays unless a new one is given.
// A new target folder goes the way the list's editor does it (the files can be moved).
function fb_dl_item_save($user, $in, &$error)
{
    $lk = fb_dl_lock();
    $r = fb_dl_item_save_locked($user, $in, $error);
    fb_dl_unlock($lk);
    if ($r) { fb_dl_wake(); fb_dl_ensure_runner(); }
    return $r;
}

function fb_dl_item_save_locked($user, $in, &$error)
{
    $l = fb_dl_own($user, isset($in['id']) ? (string)$in['id'] : '', $error);
    if ($l === null) return null;
    $k = fb_dl_find_item($l, isset($in['item']) ? (string)$in['item'] : '');
    if ($k === null) { $error = 'That item is not in the list any more.'; return null; }
    $old = $l['items'][$k];
    if ($old['state'] === 'run') { $error = 'It is downloading: pause or stop the list to change it.'; return null; }
    if ($l['moving'] !== '') { $error = 'The files of the list are still being moved.'; return null; }
    $spec = isset($in['spec']) && is_array($in['spec']) && isset($in['spec']['req']) && is_array($in['spec']['req']) ? $in['spec'] : null;
    if ($spec === null) { $error = 'Bad item.'; return null; }
    $kindOk = $old['kind'] === 'url' ? 'wget' : 'ai';
    if (!isset($spec['kind']) || $spec['kind'] !== $kindOk) { $error = 'An item keeps its kind.'; return null; }
    foreach (array('password' => 'keepPassword', 'token' => 'keepToken') as $sk => $flag) {
        if (!empty($in[$flag]) && (!isset($spec['req'][$sk]) || $spec['req'][$sk] === '') && isset($old['req'][$sk])) $spec['req'][$sk] = $old['req'][$sk];
    }
    $newLoc = isset($spec['req']['loc']) ? (string)$spec['req']['loc'] : (string)$old['req']['loc'];
    $newPath = isset($spec['req']['path']) ? (string)$spec['req']['path'] : (string)$old['req']['path'];
    $moveTarget = $newLoc !== (string)$old['req']['loc'] || $newPath !== (string)$old['req']['path'];
    $new = fb_dl_check_item($user, $spec, $error);
    if ($new === null) return null;
    $new['id'] = $old['id'];
    if ($old['kind'] === 'url' && (string)$old['req']['url'] === (string)$new['req']['url']) $new['size'] = $old['size'];       // known once it downloaded
    $new['req']['loc'] = $old['req']['loc'];            // a new target folder is applied below
    $new['req']['path'] = $old['req']['path'];
    $strip = function ($req) { unset($req['password'], $req['token']); ksort($req); return json_encode($req); };
    $sameWhat = $strip($old['req']) === $strip($new['req']);
    // partly downloaded files that the item no longer downloads are removed
    $keep = array();
    foreach (fb_dl_item_files($user, $new, true) as $f) if ($f[2]) $keep[$f[0]] = 1;
    $urlChanged = $old['kind'] === 'url' && ((string)$old['req']['url'] !== (string)$new['req']['url'] || (string)$old['req']['name'] !== (string)$new['req']['name']);
    foreach (fb_dl_item_files($user, $old, true) as $f) if ($f[2] && ($urlChanged || !isset($keep[$f[0]]))) @unlink($f[0]);
    if ($sameWhat && $old['state'] !== 'err') {
        $new['state'] = $old['state'];
        $new['err'] = $old['err'];
        $new['file'] = $old['file'];
        if (isset($old['flist'])) $new['flist'] = $old['flist'];
    } else {
        $new['state'] = 'wait';
        if ($old['kind'] === 'hf' && isset($old['flist'])) $new['flist'] = $old['flist'];
    }
    $done = 0;
    foreach (fb_dl_item_files($user, $new, true) as $f) $done += $f[3];
    $new['done'] = $new['state'] === 'ok' ? max($done, $new['size']) : $done;
    $l['items'][$k] = $new;
    $what = array();
    foreach ($new['req'] as $kk => $v) if (!isset($old['req'][$kk]) || json_encode($old['req'][$kk]) !== json_encode($v)) $what[] = $kk === 'password' || $kk === 'token' ? 'its ' . $kk : $kk;
    foreach ($old['req'] as $kk => $v) if (!isset($new['req'][$kk])) $what[] = $kk;
    if ($moveTarget) $what[] = 'target folder';
    fb_dl_l($l, fb_dl_iname($l, $new) . ': changed in its window' . ($what ? ' (' . implode(', ', array_unique($what)) . ')' : '') . ($new['state'] === 'wait' && $old['state'] !== 'wait' ? '; it downloads again at the next start' : '') . '.');
    if (!fb_dl_save($l)) { $error = 'The list could not be saved.'; return null; }
    if ($moveTarget) {
        $items = array();
        foreach ($l['items'] as $it) $items[] = $it['id'] === $new['id'] ? array('id' => $it['id'], 'loc' => $newLoc, 'path' => $newPath, 'move' => !empty($in['move'])) : array('id' => $it['id']);
        return fb_dl_save_page_locked($user, array('id' => $l['id'], 'items' => $items), $error);
    }
    return fb_dl_public($l);
}

// the list's log (its last 512 KB), or cleared
function fb_dl_log_get($user, $in, &$error)
{
    $l = fb_dl_own($user, isset($in['id']) ? (string)$in['id'] : '', $error);
    if ($l === null) return null;
    $f = fb_dl_log_file($l['id']);
    if (!empty($in['clear'])) {
        if (fb_dl_busy($l) && $l['state'] !== 'pause') { $error = 'The list is running: its log is cleared once it stops.'; return null; }
        @unlink($f);
        fb_dl_l($l, 'The log was cleared.');
    }
    $size = is_file($f) ? fb_fsize($f) : 0;
    $t = $size > 0 ? (string)@file_get_contents($f, false, null, (int)max(0, $size - 524288)) : '';
    if ($size > 524288) $t = '(the beginning is left out: ' . fb_human_bytes($size) . ' in all)' . "\n" . substr($t, strpos($t, "\n") + 1);
    if (!preg_match('//u', $t)) $t = utf8_encode_fallback($t);
    return array('text' => $t, 'size' => $size, 'state' => $l['state'], 'name' => $l['name']);
}
