<?php
// File Browser - the download lists' runner (see dllists.php). One of it runs at a time (lists/.runner is locked);
// it looks at the lists every 2 seconds while one is running, otherwise when the next one is due (at least every
// 30 seconds), or at once when the page changed something. When the app is updated or removed it ends; the new
// one is started by the App Server's scripts or by the page.
//   php dlrun.php            the runner
//   php dlrun.php -- --once  one look at every list
//   php dlrun.php -- --app-off  running lists pause (stop.sh); -- --app-on: they carry on, and the runner starts
if (PHP_SAPI !== 'cli') { http_response_code(404); exit; }
require __DIR__ . '/lib.php';
@set_time_limit(0);
ignore_user_abort(true);

$arg = isset($argv[1]) ? $argv[1] : '';
if ($arg === '--once') { fb_dl_tick_all(); exit(0); }
if ($arg === '--app-off') { fb_dl_app_off(); exit(0); }
if ($arg === '--app-on') fb_dl_app_on();

$p = fb_paths();
fb_mkdir_private($p['data']);
fb_mkdir_private(fb_dl_dir());
$lk = @fopen(fb_dl_dir() . '/.runner', 'c');
if (!$lk) exit(1);
// another runner: it may be an older one that is about to end (after an update), so wait a little for it
for ($i = 0; !flock($lk, LOCK_EX | LOCK_NB); $i++) {
    if ($i >= 60) exit(0);
    sleep(1);
}
fb_write_file(fb_dl_dir() . '/.runner.pid', (string)getmypid());

$mine = array();
foreach (array(__FILE__, __DIR__ . '/dllists.php', __DIR__ . '/lib.php', __DIR__ . '/job.php') as $f) $mine[$f] = @filemtime($f);
$wakeFile = fb_dl_dir() . '/.wake';
while (true) {
    clearstatcache();
    foreach ($mine as $f => $t) if (@filemtime($f) !== $t) exit(0);       // updated or removed
    $wake = @file_get_contents($wakeFile);           // read before the look, so a change made during it is not missed
    list($busy, $due) = fb_dl_tick_all();
    $wait = $busy ? 2 : 30;
    if ($due !== null) $wait = max(1, min($wait, $due - fb_dl_now()));
    for ($i = 0; $i < $wait; $i++) {
        sleep(1);
        if (@file_get_contents($wakeFile) !== $wake) break;
    }
}
