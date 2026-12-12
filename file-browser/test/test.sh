#!/usr/bin/env bash
# Tests of the File Browser's server side (web/lib.php, job.php, dl.php's tar) against a fake NAS folder:
# users, groups and SHA-512 passwords as OS 5 keeps them, smb.conf shares written the way the dashboard writes
# them (the "test" share is a copy of a real one with Read/Write, Read only and Deny users).
# Needs: bash, php (CLI), python3, tar. As root it also checks file ownership. Usage: ./test/test.sh
set -u
HERE=$(cd "$(dirname "$0")/.." && pwd)
APP="$HERE/src/filebrowser"
T=$(mktemp -d)
chmod 755 "$T"                                          # like /mnt on the NAS: every account may pass
WEB=
trap '[ -n "$WEB" ] && kill $WEB 2>/dev/null; rm -rf "$T"' EXIT
# a small web server for wget
mkdir -p "$T/www"
head -c 300000 /dev/urandom > "$T/www/big.bin"
printf 'hello wget\n' > "$T/www/hello.txt"
cat > "$T/www/auth.php" <<'PHPEOF'
<?php
if (($_SERVER['PHP_AUTH_USER'] ?? '') !== 'joe' || ($_SERVER['PHP_AUTH_PW'] ?? '') !== 'p@ss:w') { header('WWW-Authenticate: Basic realm="x"'); http_response_code(401); exit; }
echo 'secret ' . ($_SERVER['HTTP_X_TEST'] ?? '');
PHPEOF
php -S 127.0.0.1:8097 -t "$T/www" "$HERE/test/ai_fake.php" > /dev/null 2>&1 & WEB=$!
printf '#!/bin/sh\nexec busybox wget "$@"\n' > "$T/bbwget"; chmod 755 "$T/bbwget"
sleep 0.5
R="$T/root"
mkdir -p "$R/etc/samba" "$R/mnt/HD/HD_a2" "$T/np/custom"

hash() { php -r 'echo crypt($argv[1], "\$6\$" . bin2hex(random_bytes(8)) . "\$");' "$1"; }
cat > "$R/etc/passwd" <<'EOF'
root:x:0:0:root:/home/root:/bin/sh
sshd:x:0:0::/home/sshd:/bin/sh
admin:x:500:1000::/home/admin:/bin/sh
nobody:x:65534:65534::/:/bin/false
yonevelt:x:1001:2002::/home/yonevelt:/bin/sh
fbtest:x:1007:2003::/home/fbtest:/bin/sh
fbtest2:x:1008:2003::/home/fbtest2:/bin/sh
nopass:x:1009:2003::/home/nopass:/bin/sh
messagebus:x:501:501::/var/run/dbus:/bin/false
EOF
cat > "$R/etc/group" <<'EOF'
root:x:0:
share:x:1000:admin,yonevelt,fbtest,fbtest2
users:x:2003:
admins:x:2002:
administrators:x:30002:admin,yonevelt
restsdk:x:999:
EOF
{
    echo "root:$(hash rootpw):19000:0:99999:7:::"
    echo "sshd:$(hash sshdpw):19000:0:99999:7:::"
    echo "admin:$(hash adminpw):19000:0:99999:7:::"
    echo "nobody:!:19000:0:99999:7:::"
    echo "yonevelt:$(hash yonpw):19000:0:99999:7:::"
    echo "fbtest:$(hash 'read only pw'):19000:0:99999:7:::"
    echo "fbtest2:$(hash 't2'):19000:0:99999:7:::"
    echo "nopass:!:19000:0:99999:7:::"
} > "$R/etc/shadow"
cat > "$R/etc/samba/smb.conf" <<'EOF'
[global]
netbios name = YN-Cloud-20TB
veto files = /:2eDS_Store/.bin/Network Trash Folder/.systemfile/lost+found/Nas_Prog/mirrored/uploaded/.wdmc/.wdtmp/.AppleDouble/
security = user

[Public]
comment =
path = /mnt/HD/HD_a2/Public
browseable = yes
public = yes
available = yes
guest ok = yes
writable = yes

[test]
comment =
path = /mnt/HD/HD_a2/test
browseable = yes
public = no
available = yes
read list = "@users","fbtest2","fbtest"
write list = "@admins","admin","yonevelt"
invalid users = "nobody","restsdk","@restsdk"
valid users = "@users","fbtest2","fbtest","@admins","admin","yonevelt"

[fbtest]
path = /mnt/HD/HD_a2/fbtest
public = no
available = yes
read list = "fbtest2x"
write list = "@admins","admin","yonevelt","fbtest"
invalid users = "nobody","restsdk","@restsdk","fbtest2"
valid users = "@admins","admin","yonevelt","fbtest"

[Offline]
path = /mnt/HD/HD_a2/offline
available = no
public = yes
writable = yes
EOF
V="$R/mnt/HD/HD_a2"
mkdir -p "$V/Public/Docs/Deep" "$V/Public/.wdmc" "$V/test" "$V/fbtest" "$V/offline" "$V/Nas_Prog/app" "$V/lost+found" "$V/Private"
echo "hello" > "$V/Public/readme.txt"
printf 'line1\nline2\n' > "$V/Public/Docs/notes.txt"
head -c 3000000 /dev/urandom > "$V/Public/Docs/big.bin"
echo "deep" > "$V/Public/Docs/Deep/x.txt"
echo "thumb" > "$V/Public/.wdmc/t.jpg"
echo "dot" > "$V/Public/.hidden"
echo "secret" > "$V/Private/secret.txt"
echo "t" > "$V/test/t.txt"
ln -s "$V/Private/secret.txt" "$V/Public/escape-link"
ln -s "Docs/notes.txt" "$V/Public/inside-link"
printf '\x00\x01binary' > "$V/Public/blob.dat"
chmod -R a+rwX "$V"                                     # as Samba keeps the shares (0777)
chmod 755 "$R" "$R/mnt" "$R/mnt/HD" "$V"

cat > "$T/t.php" <<'EOF'
<?php
umask(0);                                               // new files 0666 / folders 0777, as Samba makes them on the NAS
require getenv('APP') . '/web/lib.php';
$fails = 0;
function ok($c, $what) { global $fails; echo ($c ? "  ok    " : "  FAIL  ") . $what . "\n"; if (!$c) $fails++; }
function fake_bytes_t($seed, $n) { $out = ''; $h = $seed; while (strlen($out) < $n) { $h = md5($h, true); $out .= $h; } return substr($out, 0, $n); }
$e = '';
$V = getenv('V');
$root = function_exists('posix_geteuid') && posix_geteuid() === 0;

echo "who is an administrator\n";
ok(fb_user_is_admin('yonevelt') && fb_user_is_admin('admin') && fb_user_is_admin('root'), 'yonevelt, admin (group), root');
ok(!fb_user_is_admin('fbtest') && !fb_user_is_admin('nobody') && !fb_user_is_admin('ghost'), 'fbtest, nobody, unknown: not');

echo "signing in (SHA-512 passwords from /etc/shadow)\n";
ok(fb_check_password('fbtest', 'read only pw') && !fb_check_password('fbtest', 'wrong'), 'password checked');
ok(!fb_check_password('nopass', '') && !fb_check_password('nopass', '!'), 'locked account refused');
$tok = fb_sign_in('fbtest', 'read only pw', $e);
ok(strlen($tok) === 64 && is_file(fb_session_file($tok)), 'session made');
ok((fileperms(fb_paths()['sessions']) & 0777) === 0700 && (fileperms(fb_session_file($tok)) & 0777) === 0600, 'sessions are private');
$_COOKIE[FB_COOKIE] = $tok;
ok(fb_app_user() === 'fbtest', 'cookie -> user');
fb_sign_out();
ok(fb_app_user() === '', 'signed out');
ok(fb_sign_in('root', 'rootpw', $e) === '' && fb_sign_in('sshd', 'sshdpw', $e) === '', 'root and sshd cannot sign in here');
for ($i = 0; $i < 6; $i++) fb_sign_in('fbtest2', 'bad', $e);
ok(fb_sign_in('fbtest2', 't2', $e) === '' && strpos($e, 'Too many') === 0, 'repeated failures: locked for a while (' . $e . ')');
@unlink(fb_paths()['data'] . '/signin-failures.json');
ok(fb_sign_in('fbtest2', 't2', $e) !== '', 'after the wait: works');

echo "shares, exactly as Samba decides\n";
ok(array_keys(fb_shares()) === array('fbtest', 'Public', 'test'), 'shares (disabled one left out): ' . implode(',', array_keys(fb_shares())));
ok(fb_share_access('yonevelt', 'test') === 'rw' && fb_share_access('admin', 'test') === 'rw', 'test: administrators read/write');
ok(fb_share_access('fbtest', 'test') === 'ro' && fb_share_access('fbtest2', 'test') === 'ro', 'test: fbtest, fbtest2 read only (read list)');
ok(fb_share_access('nobody', 'test') === '' && fb_share_access('nopass', 'test') === 'ro', 'test: nobody denied; any @users member read only');
ok(fb_share_access('fbtest', 'fbtest') === 'rw' && fb_share_access('fbtest2', 'fbtest') === '', 'own share read/write; others denied (invalid users)');
ok(fb_share_access('fbtest2', 'Public') === 'rw', 'Public (guest ok, writable): read/write');
ok(fb_smb_list('"@users","fbtest2", fbtest +grp') === array('@users', 'fbtest2', 'fbtest', '+grp'), 'list parsing');
fb_save_app_config(array('others' => 'shares'));              // the tests up to "Linux rights" expect shares only
$l = fb_locations('fbtest2');
ok(array_keys($l) === array('s:Public', 's:test'), 'fbtest2 sees Public and test only');
ok(array_keys(fb_locations('yonevelt')) === array('r:', 'v:HD_a2', 's:fbtest', 's:Public', 's:test') && fb_locations('yonevelt')['v:HD_a2']['label'] === 'Volume_1', 'administrator: Root, Volume_1 and every share');
ok(fb_locations('yonevelt')['r:']['path'] === realpath(getenv('R')) && !isset(fb_locations('fbtest')['r:']), 'Root: the whole system, administrators only');

echo "paths stay inside\n";
ok(fb_resolve('fbtest', 's:Public', 'Docs', $e) === realpath("$V/Public/Docs"), 'folder resolved');
ok(fb_resolve('fbtest', 's:Public', '../Private', $e) === null, '.. refused');
ok(fb_resolve('fbtest', 's:Public', 'escape-link', $e) === null && strpos($e, 'outside') !== false, 'link out of the share refused');
ok(fb_resolve('fbtest', 's:Public', 'inside-link', $e) !== null, 'link inside the share works');
ok(fb_resolve('fbtest', 's:Public', '.wdmc', $e) === null, 'hidden by veto files: refused for users');
ok(fb_resolve('yonevelt', 's:Public', '.wdmc', $e) !== null, '... but not for administrators');
ok(fb_resolve('fbtest2', 's:fbtest', '', $e) === null, 'share without access refused');
ok(fb_resolve('fbtest', 'v:HD_a2', '', $e) === null, 'volume refused for users');
ok(fb_resolve('yonevelt', 'v:HD_a2', 'Nas_Prog/app', $e) !== null, 'administrator: anywhere on the volume');
ok(fb_resolve('fbtest', 's:Public', "a\0b", $e) === null, 'NUL refused');

echo "listing\n";
$r = fb_list('fbtest', 's:Public', '', $e);
$names = array_map(function ($i) { return $i['n']; }, $r['items']);
sort($names);
ok($names === array('.hidden', 'Docs', 'blob.dat', 'inside-link', 'readme.txt'), 'user: veto and outside links left out: ' . implode(',', $names));
ok($r['access'] === 'rw' && $r['real'] === '' && $r['free'] > 0, 'access, no real path for users, free space');
$r = fb_list('yonevelt', 's:Public', '', $e);
$a = array();
foreach ($r['items'] as $i) $a[$i['n']] = $i;
ok(isset($a['.wdmc']) && $a['escape-link']['b'] && $r['real'] === realpath("$V/Public"), 'administrator: everything, outside link marked, real path');
ok($a['Docs']['d'] && !$a['readme.txt']['d'] && $a['readme.txt']['s'] == 6 && $a['readme.txt']['p'][0] === '-', 'kinds, sizes, rights');
$t = fb_tree('fbtest', 's:Public', '', $e);
ok($t['dirs'] === array('Docs'), 'tree: folders only');

echo "changes\n";
ok(!fb_mkdir('fbtest', 's:test', '', 'new', $e) && strpos($e, 'only read') !== false, 'read-only share: no new folder');
ok(fb_mkdir('fbtest', 's:Public', '', 'New folder', $e), 'new folder');
ok(!fb_mkdir('fbtest', 's:Public', '', 'New folder', $e), 'exists: refused');
ok(!fb_mkdir('fbtest', 's:Public', '', '../x', $e) && !fb_mkdir('fbtest', 's:Public', '', '.wdmc', $e), 'bad and hidden names refused');
if ($root) ok(fileowner("$V/Public/New folder") === 1007 && filegroup("$V/Public/New folder") === 2003, 'given to the user (1007:2003)');
ok(fb_rename('fbtest', 's:Public', '', 'New folder', 'Renamed', $e) && is_dir("$V/Public/Renamed"), 'rename');
ok(!fb_rename('fbtest', 's:Public', '', 'Renamed', 'Docs', $e), 'rename onto existing refused');
ok(fb_rename('fbtest', 's:Public', '', 'Renamed', 'renamed', $e) && is_dir("$V/Public/renamed"), 'case-only rename works');
$f = fb_read_text('fbtest', 's:Public', 'Docs', 'notes.txt', FB_TEXT_EDIT_MAX, $e);
ok($f && $f['text'] === "line1\nline2\n" && $f['writable'], 'read text');
ok(fb_read_text('fbtest', 's:Public', '', 'blob.dat', FB_TEXT_EDIT_MAX, $e) === null && strpos($e, 'not a text') !== false, 'binary refused');
ok(fb_read_text('fbtest', 's:Public', 'Docs', 'big.bin', FB_TEXT_EDIT_MAX, $e) === null, 'too big refused');
$m = fb_save_text('fbtest', 's:Public', 'Docs', 'notes.txt', "changed\n", $f['mtime'], $e);
ok($m && file_get_contents("$V/Public/Docs/notes.txt") === "changed\n", 'save text');
ok(fb_save_text('fbtest', 's:Public', 'Docs', 'notes.txt', "x", $f['mtime'] - 100, $e) === false && strpos($e, 'changed by someone') !== false, 'changed meanwhile: refused');
ok(fb_save_text('fbtest', 's:test', '', 't.txt', "x", null, $e) === false, 'read-only share: no save');
ok(fb_free_name("$V/Public", 'readme.txt') === 'readme (2).txt', 'free name');

echo "uploads in pieces\n";
$u = fb_upload_start('fbtest', 's:Public', 'Docs', 'up.bin', 10, '', $e);
ok($u && strlen($u['id']) === 32, 'started');
$part = "$V/Public/Docs/.fb-upload-" . $u['id'] . '.part';
$s1 = fopen('php://memory', 'r+'); fwrite($s1, 'abcdef'); rewind($s1);
ok(fb_upload_chunk('fbtest', $u['id'], 0, $s1, $e) == array('have' => 6), 'piece 1');
$s2 = fopen('php://memory', 'r+'); fwrite($s2, 'XYZ'); rewind($s2);
$r = fb_upload_chunk('fbtest', $u['id'], 3, $s2, $e);
ok($e === 'out of step' && $r['have'] == 6, 'wrong offset: tells where to go on');
$e = '';
$s3 = fopen('php://memory', 'r+'); fwrite($s3, 'ghij'); rewind($s3);
ok(fb_upload_chunk('fbtest2', $u['id'], 6, $s3, $e) === false, "someone else's upload refused");
rewind($s3);
ok(fb_upload_chunk('fbtest', $u['id'], 6, $s3, $e) == array('have' => 10), 'piece 2');
ok(fb_upload_finish('fbtest', $u['id'], $e) && file_get_contents("$V/Public/Docs/up.bin") === 'abcdefghij' && !file_exists($part), 'finished: in place, no part file');
if ($root) ok(fileowner("$V/Public/Docs/up.bin") === 1007, 'uploaded file belongs to the user');
ok(fb_upload_start('fbtest', 's:Public', 'Docs', 'up.bin', 3, '', $e) === null && $e === 'exists', 'exists: asks');
ok(fb_upload_start('fbtest', 's:Public', 'Docs', 'up.bin', 3, 'skip', $e)['skipped'], 'skip');
$u2 = fb_upload_start('fbtest', 's:Public', 'Docs', 'up.bin', 3, 'rename', $e);
ok($u2['name'] === 'up (2).bin', 'keep both: new name');
fb_upload_abort('fbtest', $u2['id']);
ok(!file_exists("$V/Public/Docs/.fb-upload-" . $u2['id'] . '.part'), 'stopped: part file removed');
ok(fb_upload_start('fbtest', 's:test', '', 'x', 1, '', $e) === null, 'read-only share: no upload');
$u3 = fb_upload_start('fbtest', 's:Public', 'Docs', 'over.bin', 2, '', $e);
$s4 = fopen('php://memory', 'r+'); fwrite($s4, 'toolong'); rewind($s4);
ok(fb_upload_chunk('fbtest', $u3['id'], 0, $s4, $e) === false, 'more data than announced: refused');

echo "copy, move, delete (background jobs)\n";
$j = fb_job_start('fbtest', array('op' => 'copy', 'loc' => 's:Public', 'path' => '', 'names' => array('Docs', 'readme.txt'), 'dest_loc' => 's:Public', 'dest_path' => 'renamed'), $e);
ok($j !== null, 'copy started ' . $e);
$d = fb_read_json(fb_job_file($j['id']));
ok($d['state'] === 'done' && $d['files'] >= 6 && $d['filesDone'] === $d['files'] && $d['bytesDone'] === $d['bytes'], 'copy done: ' . $d['filesDone'] . '/' . $d['files'] . ' files, ' . $d['bytesDone'] . ' bytes');
ok(file_get_contents("$V/Public/renamed/Docs/Deep/x.txt") === "deep\n" && filesize("$V/Public/renamed/Docs/big.bin") === 3000000, 'tree copied');
ok(filemtime("$V/Public/renamed/readme.txt") === filemtime("$V/Public/readme.txt"), 'dates kept');
if ($root) ok(fileowner("$V/Public/renamed/Docs/Deep/x.txt") === 1007, 'copies belong to the user');
$j = fb_job_start('fbtest', array('op' => 'copy', 'loc' => 's:Public', 'path' => '', 'names' => array('readme.txt'), 'dest_loc' => 's:Public', 'dest_path' => 'renamed', 'policy' => 'rename'), $e);
ok(is_file("$V/Public/renamed/readme (2).txt"), 'exists + keep both');
file_put_contents("$V/Public/readme.txt", "new text\n");
fb_job_start('fbtest', array('op' => 'copy', 'loc' => 's:Public', 'path' => '', 'names' => array('readme.txt'), 'dest_loc' => 's:Public', 'dest_path' => 'renamed', 'policy' => 'skip'), $e);
ok(file_get_contents("$V/Public/renamed/readme.txt") === "hello\n", 'exists + skip');
fb_job_start('fbtest', array('op' => 'copy', 'loc' => 's:Public', 'path' => '', 'names' => array('readme.txt'), 'dest_loc' => 's:Public', 'dest_path' => 'renamed', 'policy' => 'overwrite'), $e);
ok(file_get_contents("$V/Public/renamed/readme.txt") === "new text\n", 'exists + overwrite');
ok(fb_conflicts('fbtest', 's:Public', 'renamed', array('readme.txt', 'nope.txt'), $e) === array('readme.txt'), 'conflict check');
ok(fb_job_start('fbtest', array('op' => 'copy', 'loc' => 's:Public', 'path' => '', 'names' => array('renamed'), 'dest_loc' => 's:Public', 'dest_path' => 'renamed/Docs'), $e) === null && strpos($e, 'into itself') !== false, 'into itself: refused');
ok(fb_job_start('fbtest', array('op' => 'copy', 'loc' => 's:test', 'path' => '', 'names' => array('t.txt'), 'dest_loc' => 's:Public', 'dest_path' => ''), $e) !== null && is_file("$V/Public/t.txt"), 'copy from a read-only share works');
ok(fb_job_start('fbtest', array('op' => 'move', 'loc' => 's:test', 'path' => '', 'names' => array('t.txt'), 'dest_loc' => 's:Public', 'dest_path' => 'renamed'), $e) === null, 'move out of a read-only share: refused');
ok(fb_job_start('fbtest', array('op' => 'copy', 'loc' => 's:Public', 'path' => '', 'names' => array('readme.txt'), 'dest_loc' => 's:test', 'dest_path' => ''), $e) === null, 'copy into a read-only share: refused');
ok(fb_job_start('fbtest2', array('op' => 'copy', 'loc' => 's:Public', 'path' => '', 'names' => array('readme.txt'), 'dest_loc' => 's:fbtest', 'dest_path' => ''), $e) === null, 'copy into a share without access: refused');
ok(fb_job_start('fbtest', array('op' => 'copy', 'loc' => 's:Public', 'path' => '', 'names' => array('escape-link'), 'dest_loc' => 's:Public', 'dest_path' => 'renamed'), $e) === null, 'link out of the share: refused');
$j = fb_job_start('fbtest', array('op' => 'move', 'loc' => 's:Public', 'path' => 'renamed', 'names' => array('Docs'), 'dest_loc' => 's:Public', 'dest_path' => ''), $e);
$d = fb_read_json(fb_job_file($j['id']));
ok($d['state'] === 'done', 'move onto an existing folder: merged (' . $d['state'] . ' ' . json_encode($d['errors']) . ')');
ok(!is_dir("$V/Public/renamed/Docs") && is_file("$V/Public/Docs/Deep/x.txt"), 'merged, source removed');
ok(file_get_contents("$V/Public/Docs/notes.txt") === "changed\n" && $d['skipped'] >= 3, 'existing files inside kept (skip): ' . $d['skipped'] . ' skipped');
fb_job_start('fbtest', array('op' => 'move', 'loc' => 's:Public', 'path' => 'renamed', 'names' => array('readme (2).txt'), 'dest_loc' => 's:Public', 'dest_path' => 'Docs'), $e);
ok(is_file("$V/Public/Docs/readme (2).txt") && !is_file("$V/Public/renamed/readme (2).txt"), 'move a file');
$j = fb_job_start('fbtest', array('op' => 'delete', 'loc' => 's:Public', 'path' => '', 'names' => array('renamed', 't.txt')), $e);
$d = fb_read_json(fb_job_file($j['id']));
ok($d['state'] === 'done' && !file_exists("$V/Public/renamed") && !file_exists("$V/Public/t.txt"), 'delete a folder tree and a file');
ok(fb_job_start('fbtest', array('op' => 'delete', 'loc' => 's:test', 'path' => '', 'names' => array('t.txt')), $e) === null, 'delete in a read-only share: refused');
$jobs = fb_jobs('fbtest');
ok(count($jobs) >= 8 && !isset($jobs[0]['items']) && fb_jobs('fbtest2') === array(), "jobs list: own only, without paths");

echo "settings\n";
$s = fb_save_settings('fbtest', array('columns' => array('owner' => false), 'sizes' => 'exact', 'window' => 'floating', 'float' => array('w' => 50), 'evil' => 1, 'dates' => 'bad'));
ok($s && !$s['columns']['owner'] && $s['columns']['size'] && $s['sizes'] === 'exact' && $s['float']['w'] === 480 && !isset($s['evil']) && $s['dates'] === 'iso', 'cleaned and saved');
ok(fb_settings('fbtest')['window'] === 'floating' && fb_settings('nobody-yet')['window'] === 'docked', 'read back; defaults for others');
$s = fb_save_settings('fbtest', array('font' => array('family' => 'Consolas', 'style' => 'bold', 'size' => 99), 'colors' => false, 'start' => 'r:'));
ok($s['font'] === array('family' => 'Consolas', 'style' => 'bold', 'size' => 24) && $s['colors'] === false && $s['start'] === 'r:', 'font, colours, start in Root');
$s = fb_save_settings('fbtest', array('font' => array('family' => 'x"; } body { y', 'style' => 'wild')));
ok($s['font']['family'] === '' && $s['font']['style'] === 'regular', 'bad font values refused');
$s = fb_save_settings('fbtest', array('theme' => array('bg' => '#000080', 'text' => 'red; x', 'mark' => '#FFFF00', 'kDoc' => '#008080', 'evil' => '#123456', 'frame' => 0, 'dim' => 5)));
ok($s['theme'] === array('bg' => '#000080', 'mark' => '#ffff00', 'kDoc' => '#008080', 'frame' => false, 'dim' => 40), 'colours: only #rrggbb kept, switches as true/false, brightness 40-100');
$s = fb_save_settings('fbtest', array('warn' => array('bigtar' => 0, 'top' => true, 'evil' => false), 'warnAll' => 0));
ok($s['warn'] === array('top' => true, 'bigtar' => false) && $s['warnAll'] === false && fb_settings('nobody-yet')['warnAll'] === true, 'warnings: known names only, all on by default');

echo "administrators working as another user
";
ok(fb_act_as('yonevelt', 'fbtest', $e) === 'fbtest' && fb_act_as('yonevelt', '', $e) === 'yonevelt', 'administrator works as fbtest');
ok(fb_act_as('fbtest', 'yonevelt', $e) === '' && strpos($e, 'Only administrators') === 0, 'users cannot');
ok(fb_act_as('yonevelt', 'root', $e) === '' && fb_act_as('yonevelt', 'nobody', $e) === '' && fb_act_as('yonevelt', 'ghost', $e) === '', 'not as root, system accounts or unknown users');
ok(fb_sign_in_users() === array('admin', 'fbtest', 'fbtest2', 'nopass', 'yonevelt'), 'user list, without system accounts (messagebus): ' . implode(',', fb_sign_in_users()));
ok(fb_user_level('fbtest') === array('admin' => false, 'rw' => 2, 'ro' => 1, 'fs' => 0) && fb_user_level('yonevelt')['admin'], 'levels: fbtest 2 read/write, 1 read only; yonevelt administrator');
ok(fb_owner_choices()[0] === 'root' && in_array('fbtest2', fb_owner_choices(), true), 'owners an administrator can choose');

echo "Root (the whole system)
";
$R = getenv('R');
mkdir("$R/srv/conf.d", 0755, true);
file_put_contents("$R/srv/app.conf", "a=1\n");
chmod("$R/srv/app.conf", 0640);
posix_mkfifo("$R/srv/pipe", 0600);
$r = fb_list('yonevelt', 'r:', 'srv', $e);
$names = array_map(function ($i) { return $i['n']; }, $r['items']); sort($names);
ok($names === array('app.conf', 'conf.d', 'pipe'), 'Root: lists system folders: ' . implode(',', $names));
ok(fb_list('yonevelt', 'r:', 'mnt/HD/HD_a2/Public', $e) !== null, 'Root reaches the volumes too');
ok(fb_mkdir('yonevelt', 'r:', 'srv', 'made', $e) && (fileperms("$R/srv/made") & 0777) === 0755, 'new folder in the system: 0755 (not 0777)');
$j = fb_job_start('yonevelt', array('op' => 'copy', 'loc' => 'r:', 'path' => 'srv', 'names' => array('app.conf', 'pipe'), 'dest_loc' => 'r:', 'dest_path' => 'srv/conf.d'), $e);
$d = fb_read_json(fb_job_file($j['id']));
ok(is_file("$R/srv/conf.d/app.conf") && (fileperms("$R/srv/conf.d/app.conf") & 0777) === 0640, 'copy into the system keeps the rights (0640)');
ok(!file_exists("$R/srv/conf.d/pipe") && $d['state'] === 'failed' && strpos(json_encode($d['errors']), 'special file') !== false, 'a pipe is not copied (it would wait for ever)');
ok(fb_read_text('yonevelt', 'r:', 'srv', 'pipe', FB_TEXT_VIEW_MAX, $e) === null, 'a pipe is not read');
ok(fb_job_start('yonevelt', array('op' => 'delete', 'loc' => 'r:', 'path' => '', 'names' => array('srv')), $e) === null && strpos($e, 'protected') !== false && is_dir("$R/srv"), 'top of the system: no delete (even for administrators)');
ok(!fb_rename('yonevelt', 'r:', '', 'srv', 'srv2', $e) && is_dir("$R/srv"), '... no rename');
ok(fb_job_start('yonevelt', array('op' => 'move', 'loc' => 'r:', 'path' => '', 'names' => array('srv'), 'dest_loc' => 'r:', 'dest_path' => 'mnt'), $e) === null, '... no move out');
ok(fb_job_start('yonevelt', array('op' => 'copy', 'loc' => 'r:', 'path' => 'srv', 'names' => array('app.conf'), 'dest_loc' => 'r:', 'dest_path' => ''), $e) === null, '... nothing copied into it');
ok(fb_upload_start('yonevelt', 'r:', '', 'x.bin', 1, '', $e) === null && strpos($e, 'protected') !== false, '... no uploads');
ok(!fb_chattr('yonevelt', 'r:', '', 'srv', '0700', '', '', false, $e) && fb_info('yonevelt', 'r:', '', 'srv', $e)['canChange'] === false, '... no rights changes (info only)');
ok(fb_save_text('yonevelt', 'r:', '', 'new.txt', 'x', null, $e) === false, '... no text files saved');
ok(fb_mkdir('yonevelt', 'r:', '', 'newdir', $e) && is_dir("$R/newdir"), '... a new folder is fine');
ok(fb_rename('yonevelt', 'r:', 'srv', 'made', 'made2', $e), 'one level down: changes work as usual');

echo "properties and rights (Alt+Enter)\n";
$i = fb_info('fbtest', 's:Public', 'Docs', 'notes.txt', $e);
ok($i && $i['kind'] === 'file' && $i['size'] == 8 && $i['disk'] >= 0 && $i['real'] === '' && !$i['canChange'] && !isset($i['owners']), 'user: info, no changes, no real path');
$i = fb_info('yonevelt', 's:Public', '', 'Docs', $e);
ok($i['kind'] === 'folder' && $i['inside']['files'] >= 4 && $i['inside']['folders'] >= 1 && $i['inside']['size'] >= 3000000 && !$i['inside']['partial'] && $i['canChange'], 'administrator: folder contents counted: ' . json_encode($i['inside']));
$i = fb_info('yonevelt', 's:Public', '', 'inside-link', $e);
ok($i && $i['kind'] === 'link' && $i['target'] === 'Docs/notes.txt' && $i['targetKind'] === 'file', 'a link and where it points');
ok(!fb_chattr('fbtest', 's:Public', 'Docs', 'notes.txt', '0600', '', '', false, $e) && strpos($e, 'Only administrators') === 0, 'users cannot change rights');
ok(!fb_chattr('yonevelt', 's:Public', 'Docs', 'notes.txt', '999', '', '', false, $e), 'bad rights refused');
ok(fb_chattr('yonevelt', 's:Public', 'Docs', 'notes.txt', '0640', '', '', false, $e) && (fileperms("$V/Public/Docs/notes.txt") & 07777) === 0640, 'rights changed (0640)');
ok(fb_chattr('yonevelt', 's:Public', '', 'Docs', '0750', '', '', true, $e) && (fileperms("$V/Public/Docs/Deep/x.txt") & 0777) === 0750, 'rights changed inside too');
if ($root) {
    ok(fb_chattr('yonevelt', 's:Public', '', 'Docs', null, 'fbtest2', 'users', true, $e) && fileowner("$V/Public/Docs/Deep/x.txt") === 1008 && filegroup("$V/Public/Docs") === 2003, 'owner and group changed, inside too');
    ok(!fb_chattr('yonevelt', 's:Public', '', 'Docs', null, 'ghost', '', false, $e), 'unknown owner refused');
}
fb_chattr('yonevelt', 's:Public', '', 'Docs', '0777', '', '', true, $e);

echo "uploads: an administrator chooses the owner\n";
ok(fb_upload_start('fbtest', 's:Public', '', 'o.bin', 1, '', $e, 'fbtest2') === null && strpos($e, 'Only administrators') === 0, 'users cannot choose');
$u = fb_upload_start('yonevelt', 's:Public', '', 'o.bin', 1, '', $e, 'fbtest2');
$s5 = fopen('php://memory', 'r+'); fwrite($s5, 'z'); rewind($s5);
fb_upload_chunk('yonevelt', $u['id'], 0, $s5, $e);
ok(fb_upload_finish('yonevelt', $u['id'], $e) && (fileperms("$V/Public/o.bin") & 0777) === 0777, 'uploaded into a share: 0777');
if ($root) ok(fileowner("$V/Public/o.bin") === 1008, '... and belongs to fbtest2');
$u = fb_upload_start('yonevelt', 'r:', 'srv', 'up.conf', 1, '', $e, 'root');
$s6 = fopen('php://memory', 'r+'); fwrite($s6, 'z'); rewind($s6);
fb_upload_chunk('yonevelt', $u['id'], 0, $s6, $e);
ok(fb_upload_finish('yonevelt', $u['id'], $e) && (fileperms("$R/srv/up.conf") & 0777) === 0644, 'uploaded into the system: 0644');
if ($root) ok(fileowner("$R/srv/up.conf") === 0, '... and belongs to root');

echo "search (Alt+F7)\n";
$find = function ($u, $q) use (&$e) {
    $r = fb_search_start($u, $q + array('loc' => 's:Public', 'path' => ''), $e);
    if ($r === null) return $e;
    $st = fb_search_status($u, $r['id'], 0, $e);
    $n = array_map(function ($x) { return ($x['p'] !== '' ? $x['p'] . '/' : '') . $x['n']; }, $st['results']);
    sort($n);
    return $st['state'] . ':' . implode(',', $n);
};
file_put_contents("$V/Public/Docs/Deep/needle.bin", "\x00\x01Some Needle here\xff");
ok($find('fbtest', array('mask' => 'notes', 'part' => 1)) === 'done:Docs/notes.txt', 'part of the name, in subfolders: ' . $find('fbtest', array('mask' => 'notes', 'part' => 1)));
ok($find('fbtest', array('mask' => '*.txt;*.bin', 'depth' => 0)) === 'done:o.bin,readme.txt', 'masks, current folder only: ' . $find('fbtest', array('mask' => '*.txt;*.bin', 'depth' => 0)));
ok($find('fbtest', array('mask' => '*', 'depth' => 1, 'type' => 'dirs')) === 'done:Docs,Docs/Deep', 'folders only, one level: ' . $find('fbtest', array('mask' => '*', 'depth' => 1, 'type' => 'dirs')));
ok(strpos($find('fbtest', array('mask' => '*')), 'wdmc') === false && strpos($find('fbtest', array('mask' => '*')), 'secret') === false, 'users: hidden names and links out of the share are not searched');
ok(strpos($find('yonevelt', array('mask' => 't.jpg')), '.wdmc/t.jpg') !== false, 'administrators: hidden names too');
ok($find('fbtest', array('mask' => '*', 'text' => 'some needle')) === 'done:Docs/Deep/needle.bin', 'text in files (no case)');
ok($find('fbtest', array('mask' => '*', 'text' => 'some needle', 'cs' => 1)) === 'done:', 'text, case sensitive: none');
ok($find('fbtest', array('mask' => '*', 'text' => '4e 65 65 64 6c 65', 'hex' => 1)) === 'done:Docs/Deep/needle.bin', 'hexadecimal');
ok($find('fbtest', array('mask' => '*', 'text' => 'N[e]+dle', 'tre' => 1)) === 'done:Docs/Deep/needle.bin', 'regular expression in the text');
ok(strpos($find('fbtest', array('mask' => '*.bin', 'text' => 'Needle', 'notc' => 1)), 'needle.bin') === false, 'NOT containing');
ok($find('fbtest', array('mask' => '*', 'smin' => 2000000, 'smax' => -1)) === 'done:Docs/big.bin', 'size from 2 MB');
ok($find('fbtest', array('mask' => 'read*', 'xfiles' => '*(2)*', 'depth' => -1)) === 'done:readme.txt', 'exclude files');
ok($find('fbtest', array('mask' => '*.txt', 'xdirs' => 'Docs')) === 'done:readme.txt', 'exclude subfolders');
ok($find('fbtest', array('mask' => '^read', 're' => 1, 'depth' => 0)) === 'done:readme.txt', 'regular expression mask');
ok(strpos($find('fbtest', array('mask' => '[', 're' => 1)), 'not a valid') !== false && strpos($find('fbtest', array('mask' => '*', 'text' => 'zz', 'hex' => 1)), 'Hexadecimal') !== false, 'bad patterns refused');
ok(fb_search_status('fbtest2', 'abcdefabcdefabcd', 0, $e) === null, "someone else's search: no");
ok(fb_jobs('fbtest') === array_values(array_filter(fb_jobs('fbtest'), function ($j) { return $j['op'] !== 'search'; })), 'searches are not in the jobs list');

echo "copies for an owner the administrator chose\n";
mkdir("$V/Public/own");
$j = fb_job_start('yonevelt', array('op' => 'copy', 'loc' => 's:Public', 'path' => '', 'names' => array('readme.txt'), 'dest_loc' => 's:Public', 'dest_path' => 'own', 'owner' => 'fbtest2'), $e);
ok($j !== null && is_file("$V/Public/own/readme.txt"), 'copied ' . $e);
if ($root) ok(fileowner("$V/Public/own/readme.txt") === 1008, '... belongs to fbtest2');
ok(fb_job_start('fbtest', array('op' => 'copy', 'loc' => 's:Public', 'path' => '', 'names' => array('readme.txt'), 'dest_loc' => 's:Public', 'dest_path' => 'own', 'owner' => 'fbtest2', 'policy' => 'rename'), $e) === null && strpos($e, 'Only administrators') === 0, 'users cannot choose');
if ($root) {
    chown("$V/Public/own", 1009);
    fb_job_start('yonevelt', array('op' => 'copy', 'loc' => 's:Public', 'path' => '', 'names' => array('readme.txt'), 'dest_loc' => 's:Public', 'dest_path' => 'own', 'owner' => ':target', 'policy' => 'rename'), $e);
    ok(fileowner("$V/Public/own/readme (2).txt") === 1009, 'as the target folder\'s owner');
    file_put_contents("$V/Public/mv.txt", 'm');
    fb_job_start('yonevelt', array('op' => 'move', 'loc' => 's:Public', 'path' => '', 'names' => array('mv.txt'), 'dest_loc' => 's:Public', 'dest_path' => 'own', 'owner' => 'fbtest'), $e);
    ok(fileowner("$V/Public/own/mv.txt") === 1007, 'moved (same disk) and given to fbtest');
}

echo "tar size\n";
$t = fb_tar_size('fbtest', 's:Public', '', array('Docs', 'readme.txt'), $e);
ok($t && $t['files'] >= 5 && $t['size'] % 512 === 0 && $t['size'] > 3000000 && !$t['partial'], 'size of a tar (' . json_encode($t) . ')');

echo "wget\n";
$W = 'http://127.0.0.1:8097';
$wg = function ($u, $q) use (&$e) {
    $r = fb_wget_start($u, $q + array('loc' => 's:Public', 'path' => 'own'), $e);
    if ($r === null) return 'refused: ' . $e;
    $j = fb_read_json(fb_job_file($r['id']));
    return $j['state'] . ($j['errors'] ? ': ' . implode(' / ', $j['errors']) : '');
};
ok(fb_wget_info() !== null && fb_wget_info()['gnu'], 'GNU wget found: ' . json_encode(fb_wget_info()));
ok($wg('fbtest', array('url' => "$W/big.bin", 'name' => 'big.bin')) === 'done' && md5_file("$V/Public/own/big.bin") === md5_file(getenv('T') . '/www/big.bin'), 'downloaded into the folder');
ok((fileperms("$V/Public/own/big.bin") & 0777) === 0777 && !glob("$V/Public/own/.fb-wget-*"), 'rights as Samba gives them, no part file left');
if ($root) ok(fileowner("$V/Public/own/big.bin") === 1007, '... and it belongs to fbtest');
ok($wg('fbtest', array('url' => "$W/big.bin", 'name' => 'big.bin')) === 'done' && is_file("$V/Public/own/big (2).bin"), 'the name exists: keep both');
ok(strpos($wg('fbtest', array('url' => "$W/big.bin", 'name' => 'big.bin', 'policy' => 'skip')), 'already there') !== false, 'skip: refused at once');
ok($wg('fbtest', array('url' => "$W/hello.txt", 'name' => 'big.bin', 'policy' => 'overwrite')) === 'done' && file_get_contents("$V/Public/own/big.bin") === "hello wget\n", 'overwrite');
file_put_contents("$V/Public/own/part.bin", substr(file_get_contents(getenv('T') . '/www/big.bin'), 0, 100000));
ok($wg('fbtest', array('url' => "$W/big.bin", 'name' => 'part.bin', 'cont' => 1)) === 'done' && md5_file("$V/Public/own/part.bin") === md5_file(getenv('T') . '/www/big.bin'), 'continue a partly downloaded file (-c)');
ok($wg('fbtest', array('url' => "$W/auth.php", 'name' => 'auth.txt', 'login' => 'joe', 'password' => 'p@ss:w', 'header' => 'X-Test: yes')) === 'done' && file_get_contents("$V/Public/own/auth.txt") === 'secret yes', 'login and an extra header');
ok(strpos($wg('fbtest', array('url' => "$W/nothing-here", 'name' => 'nf.txt')), 'failed') === 0 && !file_exists("$V/Public/own/nf.txt") && !glob("$V/Public/own/.fb-wget-*"), 'an error (404): told, nothing left behind');
ok(strpos($wg('fbtest', array('url' => 'file:///etc/passwd', 'name' => 'x')), 'refused') === 0 && strpos($wg('fbtest', array('url' => "$W/a b", 'name' => 'x')), 'refused') === 0, 'only http, https and ftp addresses');
ok(strpos($wg('fbtest', array('url' => "$W/hello.txt", 'name' => '../x')), 'refused') === 0 && strpos($wg('fbtest', array('url' => "$W/hello.txt", 'name' => 'x', 'header' => "A: b\nC: d")), 'refused') === 0, 'bad names and headers refused');
ok(strpos($wg('fbtest', array('url' => "$W/hello.txt", 'name' => 'x', 'loc' => 's:test', 'path' => '')), 'refused: You can only read') === 0, 'not into a read-only share');
ok(strpos($wg('yonevelt', array('url' => "$W/hello.txt", 'name' => 'x', 'loc' => 'r:', 'path' => '')), 'protected') !== false, 'not into the top of the system');
ok(strpos($wg('fbtest', array('url' => "$W/hello.txt", 'name' => 'o.txt', 'owner' => 'fbtest2')), 'Only administrators') !== false, 'users cannot choose the owner');
if ($root) ok($wg('yonevelt', array('url' => "$W/hello.txt", 'name' => 'o.txt', 'owner' => 'fbtest2')) === 'done' && fileowner("$V/Public/own/o.txt") === 1008, 'administrator: for fbtest2');
ok(!array_filter(fb_jobs('fbtest'), function ($j) { return isset($j['url']) || isset($j['args']); }), 'the jobs list does not show the address (a login could be in it)');
$r = fb_wget_start('fbtest', array('loc' => 's:Public', 'path' => 'own', 'url' => "$W/hello.txt", 'name' => 'ca.txt'), $e);
$j = fb_read_json(fb_job_file($r['id']));
ok(in_array('--ca-certificate=' . dirname(getenv('APP') . '/web') . '/cacert.pem', $j['args'], true) && is_file(getenv('APP') . '/cacert.pem'), 'GNU Wget checks certificates with the app\'s own list (cacert.pem)');
ok(strpos(fb_wget_why("Location: https://x/a404b [following]\nERROR: cannot verify hf.co's certificate, issued by 'CN=Amazon': Unable to locally verify the issuer's authority.", 'x'), 'certificate of hf.co') !== false
    && fb_wget_why("HTTP request sent, awaiting response... 404 Not Found\n2026-12-03 ERROR 404: Not Found.", 'x') === 'Not found on the site.'
    && strpos(fb_wget_why("wget: server returned error: HTTP/1.1 403 Forbidden", 'x'), 'refused') !== false, 'wget\'s errors told as they are (a 404 in an address is not "not found")');

echo "Linux rights: users outside their shares\n";
ok(fb_app_config()['others'] === 'shares' && !isset(fb_locations('fbtest2')['v:HD_a2']), 'only shares: no volume for users');
fb_save_app_config(array('others' => 'volumes'));
ok(array_keys(fb_locations('fbtest2')) === array('v:HD_a2', 's:Public', 's:test') && fb_user_level('fbtest2')['fs'] === 1, 'volumes: users also get the volume');
if ($root) {
    @mkdir("$V/priv7", 0700); chmod("$V/priv7", 0700); file_put_contents("$V/priv7/s.txt", 'secret');
    @mkdir("$V/own2", 0755); chmod("$V/own2", 0755); chown("$V/own2", 1008); chgrp("$V/own2", 2003);
    file_put_contents("$V/own2/mine.txt", 'only fbtest2'); chmod("$V/own2/mine.txt", 0600); chown("$V/own2/mine.txt", 1008);
    file_put_contents("$V/own2/open.txt", 'for the group'); chmod("$V/own2/open.txt", 0640); chown("$V/own2/open.txt", 1008); chgrp("$V/own2/open.txt", 2003);
    @mkdir("$V/sticky", 01777); chmod("$V/sticky", 01777);
    file_put_contents("$V/sticky/theirs.txt", 'x'); chown("$V/sticky/theirs.txt", 1008); chmod("$V/sticky/theirs.txt", 0666);
    $names = function ($u, $p) { $e = ''; $r = fb_list($u, 'v:HD_a2', $p, $e); return $r === null ? 'refused: ' . $e : implode(',', array_column($r['items'], 'n')); };
    ok(strpos($names('fbtest2', ''), 'own2') !== false, 'the volume\'s folders listed');
    $r = $names('fbtest2', 'priv7');
    ok(strpos($r, 'refused: Linux does not let fbtest2') === 0 && strpos($r, 'drwx------ root') !== false, 'a folder Linux keeps from the user: refused, with the reason: ' . $r);
    $srt = function ($t) { $a = explode(',', $t); sort($a); return implode(',', $a); };
    ok($srt($names('fbtest2', 'own2')) === 'mine.txt,open.txt' && $srt($names('fbtest', 'own2')) === 'mine.txt,open.txt', 'the owner and the group may look inside: ' . $names('fbtest2', 'own2') . ' / ' . $names('fbtest', 'own2'));
    ok(fb_mkdir('fbtest2', 'v:HD_a2', 'own2', 'new', $e) && !fb_mkdir('fbtest', 'v:HD_a2', 'own2', 'new2', $e) && strpos($e, 'nothing may be added') !== false, 'only the owner may add (drwxr-xr-x): ' . $e);
    ok(fb_read_text('fbtest', 'v:HD_a2', 'own2', 'open.txt', 1 << 20, $e)['text'] === 'for the group' && fb_read_text('fbtest', 'v:HD_a2', 'own2', 'mine.txt', 1 << 20, $e) === null && strpos($e, 'may not be read') !== false, 'read by the group rights; a private file refused: ' . $e);
    ok(fb_read_text('fbtest2', 'v:HD_a2', 'own2', 'mine.txt', 1 << 20, $e)['writable'] && !fb_read_text('fbtest', 'v:HD_a2', 'own2', 'open.txt', 1 << 20, $e)['writable'], 'editable only with write rights');
    ok(!fb_rename('fbtest', 'v:HD_a2', 'sticky', 'theirs.txt', 'mine.txt', $e) && strpos($e, 'sticky') !== false && fb_rename('fbtest2', 'v:HD_a2', 'sticky', 'theirs.txt', 'theirs2.txt', $e), 'a sticky folder: only their own things: ' . $e);
    $r = fb_job_start('fbtest', array('op' => 'copy', 'loc' => 'v:HD_a2', 'path' => '', 'names' => array('own2'), 'dest_loc' => 's:Public', 'dest_path' => 'own'), $e);
    $j = $r ? fb_read_json(fb_job_file($r['id'])) : array('state' => $e, 'errors' => array());
    ok($j['state'] === 'failed' && preg_grep('/mine\.txt: Linux does not let fbtest read it/', $j['errors']) && is_file("$V/Public/own/own2/open.txt") && !file_exists("$V/Public/own/own2/mine.txt"), 'a copy leaves out what the user may not read, and says so: ' . json_encode($j['errors']));
    ok(fb_job_start('fbtest', array('op' => 'delete', 'loc' => 'v:HD_a2', 'path' => '', 'names' => array('own2')), $e) === null && strpos($e, 'Linux does not let') === 0, 'nothing removed from a folder the user may not change: ' . $e);
    @mkdir("$V/fbtest", 0777); chmod("$V/fbtest", 0777); file_put_contents("$V/fbtest/only-fbtest.txt", 'x'); chmod("$V/fbtest/only-fbtest.txt", 0666);
    @mkdir("$V/test", 0777); chmod("$V/test", 0777);
    ok(strpos($names('fbtest2', 'fbtest'), 'refused: Not allowed: the share "fbtest" is not open to fbtest2') === 0 && $names('fbtest', 'fbtest') !== '', 'through the volume a share keeps Samba\'s rules: not open to fbtest2 (drwxrwxrwx or not)');
    ok(!fb_mkdir('fbtest2', 'v:HD_a2', 'test', 'nope', $e) && strpos($e, 'read only for fbtest2') !== false && !is_dir("$V/test/nope"), '... and read only stays read only: ' . $e);
    ok(fb_read_bytes('fbtest2', 'v:HD_a2', 'fbtest', 'only-fbtest.txt', 0, 1, $e) === null && !fb_job_start('fbtest2', array('op' => 'delete', 'loc' => 'v:HD_a2', 'path' => 'fbtest', 'names' => array('only-fbtest.txt')), $e), '... nor read or removed from there');
    ok(fb_resolve_writable('fbtest', 'v:HD_a2', '', $e) === null, 'the volume\'s top: as Linux allows (root\'s, 0755): not for users to add to');
    $t = fb_tar_size('fbtest', 'v:HD_a2', '', array('own2', 'priv7'), $e);
    ok($t && $t['files'] === 1, 'a download as tar leaves out what the user may not read (' . json_encode($t) . ')');
    $r = fb_search_start('fbtest', array('loc' => 'v:HD_a2', 'path' => '', 'mask' => '*.txt'), $e);
    $found = $r ? implode(',', array_map(function ($l) { return json_decode($l, true)['n']; }, file(fb_paths()['jobs'] . '/' . $r['id'] . '.found', FILE_IGNORE_NEW_LINES))) : $e;
    $r = fb_search_start('fbtest2', array('loc' => 'v:HD_a2', 'path' => '', 'mask' => '*.txt'), $e);
    $found2 = $r ? implode(',', array_map(function ($l) { return json_decode($l, true)['n']; }, file(fb_paths()['jobs'] . '/' . $r['id'] . '.found', FILE_IGNORE_NEW_LINES))) : $e;
    ok(!in_array('only-fbtest.txt', explode(',', $found2), true), 'a search does not look into a share the user may not open: ' . $found2);
    ok(!in_array('s.txt', explode(',', $found), true) && in_array('open.txt', explode(',', $found), true), 'a search does not look where the user may not: ' . $found);
}
echo "unlocked Cryptomator vaults (/mnt/cryptomator)\n";
@mkdir("$R/proc", 0755); @mkdir("$R/mnt/cryptomator/Local AI", 0777, true); @mkdir("$R/mnt/cryptomator/Theirs", 0700, true); @mkdir("$V/Public/Decrypted", 0777);
chmod("$R/mnt/cryptomator/Local AI", 0777); chmod("$R/mnt/cryptomator/Theirs", 0700);
file_put_contents("$R/mnt/cryptomator/Local AI/model.gguf", 'gguf');
file_put_contents("$R/proc/mounts", "/dev/sda2 /mnt/HD/HD_a2 ext4 rw 0 0\ncryptomator:Local_AI /mnt/cryptomator/Local\\040AI fuse.cryptomator rw,nosuid,nodev,allow_other 0 0\n"
    . "cryptomator:Theirs /mnt/cryptomator/Theirs fuse.cryptomator rw 0 0\ncryptomator:Dec /mnt/HD/HD_a2/Public/Decrypted fuse.cryptomator rw 0 0\nsshfs#x /mnt/other fuse.sshfs rw 0 0\n");
$l = fb_locations('fbtest2');
ok(isset($l['c:Local AI']) && $l['c:Local AI']['kind'] === 'vault' && !isset($l['c:Decrypted']), 'an unlocked vault on /mnt/cryptomator is a location (one inside a volume is reached there)');
ok($root ? !isset($l['c:Theirs']) && isset(fb_locations('yonevelt')['c:Theirs']) : true, '... for users only if Linux lets them in (administrators: all)');
$r = fb_list('fbtest2', 'c:Local AI', '', $e);
ok($r && $r['items'][0]['n'] === 'model.gguf' && fb_mkdir('fbtest2', 'c:Local AI', '', 'new', $e), 'browse and change it as Linux allows: ' . $e);
fb_save_app_config(array('others' => 'shares'));
ok(!isset(fb_locations('fbtest2')['c:Local AI']), 'only shares: no vault locations for users');
unlink("$R/proc/mounts");
ok(!isset(fb_locations('yonevelt')['c:Local AI']), 'locked (not mounted): gone');
fb_save_app_config(array('others' => 'system'));
ok(isset(fb_locations('fbtest2')['r:']) && fb_list('fbtest2', 'r:', 'etc', $e) !== null, 'the whole system: Root too, as Linux allows');
fb_save_app_config(array('others' => 'shares'));

echo "local AI models (Hugging Face, Ollama)\n";
$aq = function ($q) { $e = ''; $r = fb_ai_query('fbtest', $q, $e); return $r === null ? array('error' => $e) : $r; };
$r = $aq(array('what' => 'hf_search', 'q' => 'qwen', 'filter' => 'gguf'));
$ids = isset($r['models']) ? array_column($r['models'], 'id') : array();
ok(in_array('acme/qwen-small', $ids, true) && in_array('acme/only-with-filter', $ids, true) && !in_array('../evil', $ids, true) && $r['models'][0]['downloads'] === 123456, 'Hugging Face: search with a filter, bad names dropped: ' . json_encode($ids));
$r = $aq(array('what' => 'hf_files', 'id' => 'acme/tiny-gguf'));
ok(isset($r['files']) && array_column($r['files'], 'path') === array('README.md', 'tiny-Q4.gguf', 'tiny-Q8.gguf', 'sub/config.json') && $r['files'][1]['size'] == 300000 && strlen($r['sha']) === 40, 'Hugging Face: a model\'s files with their sizes (not ../evil)');
$r = $aq(array('what' => 'hf_files', 'id' => 'acme/gated'));
ok(isset($r['error']) && strpos($r['error'], 'access token') !== false, 'a gated model without a token: told why');
ok(isset($aq(array('what' => 'hf_files', 'id' => 'acme/gated', 'token' => 'hf_testtoken123'))['files']), '... with the token: its files');
ok(isset($aq(array('what' => 'hf_files', 'id' => '../../etc'))['error']), 'Hugging Face: only owner/model names');
// buckets (huggingface.co/buckets/...)
$r = $aq(array('what' => 'hf_search', 'q' => 'https://huggingface.co/buckets/acme/mirror', 'models' => 1, 'buckets' => 1));
ok(isset($r['models']) && count($r['models']) === 1 && $r['models'][0]['id'] === 'acme/mirror' && $r['models'][0]['kind'] === 'bucket' && $r['models'][0]['files'] === 3, 'a bucket\'s address: that bucket (no model search for an address): ' . json_encode($r));
$r = $aq(array('what' => 'hf_search', 'q' => 'hf://buckets/acme/mirror/tree/models/sub', 'models' => 0, 'buckets' => 1));
ok(isset($r['models'][0]) && $r['models'][0]['prefix'] === 'models/sub', 'an address with /tree/<folder>: that folder of it');
$r = $aq(array('what' => 'hf_search', 'q' => 'acme', 'models' => 1, 'buckets' => 1));
$kinds = isset($r['models']) ? array_map(function ($x) { return (isset($x['kind']) ? $x['kind'] : 'model') . ':' . $x['id']; }, $r['models']) : array();
ok(in_array('bucket:acme/mirror', $kinds, true) && !in_array('bucket:acme/secret', $kinds, true) && in_array('model:acme/tiny-gguf', $kinds, true), 'both sources: an owner\'s public buckets first, then the models: ' . json_encode($kinds));
$r = $aq(array('what' => 'hf_search', 'q' => 'acme/secret', 'models' => 0, 'buckets' => 1));
ok(isset($r['models']) && !$r['models'] && strpos($r['note'], 'private') !== false, 'a private bucket without a token: none, told why: ' . json_encode($r));
$r = $aq(array('what' => 'hf_search', 'q' => 'acme/secret', 'models' => 0, 'buckets' => 1, 'token' => 'hf_testtoken123'));
ok(isset($r['models'][0]) && $r['models'][0]['private'] === true, '... with the token: found');
ok(isset($aq(array('what' => 'hf_search', 'q' => '', 'models' => 0, 'buckets' => 1))['note']) && isset($aq(array('what' => 'hf_search', 'q' => 'a b/c', 'models' => 0, 'buckets' => 1))['note']), 'buckets: nothing typed, or not an owner / address: told what to type');
$r = $aq(array('what' => 'hf_bucket_files', 'id' => 'acme/mirror'));
ok(isset($r['files']) && array_column($r['files'], 'path') === array('models/README.md', 'models/sub/tiny-Q4.gguf', 'notes.txt') && $r['files'][1]['size'] == 300000, 'a bucket\'s files over two pages (a link and ../evil left out): ' . json_encode($r));
$r = $aq(array('what' => 'hf_bucket_files', 'id' => 'acme/mirror', 'prefix' => 'models/sub'));
ok(isset($r['files']) && array_column($r['files'], 'path') === array('tiny-Q4.gguf'), 'a folder of a bucket: its files, named from there');
ok(isset($aq(array('what' => 'hf_bucket_files', 'id' => 'acme/secret'))['error']) && isset($aq(array('what' => 'hf_bucket_files', 'id' => 'acme/mirror', 'prefix' => '../x'))['error']), 'a private bucket without a token, a bad folder: refused');
$r = $aq(array('what' => 'ollama_search', 'q' => 'tiny', 'cap' => 'tools'));
ok(isset($r['models']) && array_column($r['models'], 'id') === array('tinyllm', 'badllm', 'someone/custom-model') && $r['models'][0]['sizes'] === array('1b', '7b') && $r['models'][0]['pulls'] === '1.2M' && $r['models'][0]['desc'] === 'A tiny model for tests. & more', 'Ollama: the models of a search page: ' . json_encode($r));
$r = $aq(array('what' => 'ollama_tags', 'id' => 'tinyllm'));
ok(isset($r['tags']) && array_column($r['tags'], 'tag') === array('latest', '1b') && $r['tags'][0]['size'] === '4.7GB', 'Ollama: a model\'s tags (its own only): ' . json_encode($r));
$r = $aq(array('what' => 'ollama_manifest', 'id' => 'tinyllm', 'tag' => 'latest'));
ok(isset($r['parts']) && $r['parts'] === 3 && $r['size'] == 250000 + 23 + 20, 'Ollama: a tag\'s size from its manifest: ' . json_encode($r));
$ai = function ($u, $q) use (&$e) {
    $r = fb_ai_start($u, $q + array('loc' => 's:Public', 'path' => 'own'), $e);
    if ($r === null) return 'refused: ' . $e;
    $j = fb_read_json(fb_job_file($r['id']));
    return $j['state'] . ($j['errors'] ? ': ' . implode(' / ', $j['errors']) : '');
};
$hf = function ($f) { return array('path' => $f, 'size' => $f === 'tiny-Q4.gguf' ? 300000 : ($f === 'README.md' ? 7 : 2000)); };
$res = $ai('fbtest', array('service' => 'hf', 'id' => 'acme/tiny-gguf', 'rev' => str_repeat('ab', 20), 'sub' => 1, 'files' => array_map($hf, array('README.md', 'tiny-Q4.gguf', 'sub/config.json'))));
ok($res === 'done' && file_get_contents("$V/Public/own/tiny-gguf/README.md") === "# tiny\n" && filesize("$V/Public/own/tiny-gguf/tiny-Q4.gguf") === 300000 && is_file("$V/Public/own/tiny-gguf/sub/config.json") && !file_exists("$V/Public/own/tiny-gguf/tiny-Q8.gguf"), 'Hugging Face: the ticked files, into a folder named after the model: ' . $res);
ok(!glob("$V/Public/own/tiny-gguf/.*.fb-part") && !glob("$V/Public/own/tiny-gguf/sub/.*.fb-part"), '... no part files left');
if ($root) ok(fileowner("$V/Public/own/tiny-gguf") === 1007 && fileowner("$V/Public/own/tiny-gguf/sub/config.json") === 1007, '... folders and files belong to fbtest');
file_put_contents("$V/Public/own/tiny-gguf/.tiny-Q8.gguf.fb-part", substr(fake_bytes_t('hf:tiny-Q8.gguf', 2000), 0, 700));
$res = $ai('fbtest', array('service' => 'hf', 'id' => 'acme/tiny-gguf', 'sub' => 1, 'files' => array($hf('tiny-Q8.gguf'), $hf('tiny-Q4.gguf'))));
ok($res === 'done' && file_get_contents("$V/Public/own/tiny-gguf/tiny-Q8.gguf") === fake_bytes_t('hf:tiny-Q8.gguf', 2000), 'a stopped file is continued; one already there is skipped: ' . $res);
$res = $ai('fbtest', array('service' => 'hf', 'id' => 'acme/gated', 'files' => array($hf('README.md'))));
ok(strpos($res, 'failed') === 0 && strpos($res, 'access token') !== false && !file_exists("$V/Public/own/README.md"), 'a gated model without a token: failed, told why');
ok($ai('fbtest', array('service' => 'hf', 'id' => 'acme/gated', 'token' => 'hf_testtoken123', 'files' => array($hf('README.md')))) === 'done' && is_file("$V/Public/own/README.md"), '... with the token: downloaded (no folder for the model when not asked)');
ok(strpos($ai('fbtest', array('service' => 'hf', 'id' => 'acme/tiny-gguf', 'files' => array(array('path' => '../x', 'size' => 1)))), 'refused') === 0
    && strpos($ai('fbtest', array('service' => 'hf', 'id' => 'acme/tiny-gguf', 'files' => array())), 'refused') === 0
    && strpos($ai('fbtest', array('service' => 'hf', 'id' => 'acme/tiny-gguf', 'token' => 'bad token!', 'files' => array($hf('README.md')))), 'refused') === 0, 'bad file names, nothing ticked and a bad token refused');
ok(strpos($ai('fbtest', array('service' => 'hf', 'id' => 'acme/tiny-gguf', 'files' => array($hf('README.md')), 'loc' => 's:test', 'path' => '')), 'refused: You can only read') === 0, 'not into a read-only share');
$res = $ai('fbtest', array('service' => 'hf', 'bucket' => 1, 'id' => 'acme/mirror', 'sub' => 1, 'files' => array(array('path' => 'models/README.md', 'size' => 7), array('path' => 'notes.txt', 'size' => 2000))));
ok($res === 'done' && file_get_contents("$V/Public/own/mirror/models/README.md") === fake_bytes_t('bucket:models/README.md', 7) && filesize("$V/Public/own/mirror/notes.txt") === 2000, 'a bucket: its ticked files (through the CDN redirect), into a folder named after it: ' . $res);
$res = $ai('fbtest', array('service' => 'hf', 'bucket' => 1, 'id' => 'acme/mirror', 'prefix' => 'models/sub', 'files' => array(array('path' => 'tiny-Q4.gguf', 'size' => 300000))));
ok($res === 'done' && file_get_contents("$V/Public/own/tiny-Q4.gguf") === fake_bytes_t('bucket:models/sub/tiny-Q4.gguf', 300000), 'a folder of a bucket: its files, without the folders above them: ' . $res);
@unlink("$V/Public/own/tiny-Q4.gguf");
ok(strpos($ai('fbtest', array('service' => 'hf', 'bucket' => 1, 'id' => 'acme/secret', 'files' => array(array('path' => 'notes.txt', 'size' => 2000)))), 'failed') === 0
    && $ai('fbtest', array('service' => 'hf', 'bucket' => 1, 'id' => 'acme/secret', 'token' => 'hf_testtoken123', 'files' => array(array('path' => 'notes.txt', 'size' => 2000)))) === 'done', 'a private bucket: with its token only');
@unlink("$V/Public/own/notes.txt");
ok(strpos($ai('fbtest', array('service' => 'hf', 'bucket' => 1, 'id' => 'acme/mirror', 'prefix' => '../etc', 'files' => array(array('path' => 'passwd', 'size' => 1)))), 'refused') === 0, 'a bad folder of a bucket: refused');
$res = $ai('fbtest', array('service' => 'ollama', 'id' => 'tinyllm', 'tag' => 'latest', 'path' => 'own/ollama'));
$blobs = glob("$V/Public/own/ollama/blobs/sha256-*");
ok(strpos($res, 'refused') === 0, 'into a folder that is not there: refused');
@mkdir("$V/Public/own/ollama", 0777);
$res = $ai('fbtest', array('service' => 'ollama', 'id' => 'tinyllm', 'tag' => 'latest', 'path' => 'own/ollama'));
$blobs = glob("$V/Public/own/ollama/blobs/sha256-*");
$man = "$V/Public/own/ollama/manifests/registry.ollama.ai/library/tinyllm/latest";
$okb = count($blobs) === 3;
foreach ($blobs as $b) if (hash_file('sha256', $b) !== substr(basename($b), 7)) $okb = false;
ok($res === 'done' && $okb && is_file($man) && json_decode(file_get_contents($man), true)['schemaVersion'] === 2, 'Ollama: the parts in blobs/sha256-..., the manifest in manifests/registry.ollama.ai/library/tinyllm/latest: ' . $res);
$res = $ai('fbtest', array('service' => 'ollama', 'id' => 'badllm', 'tag' => 'latest', 'path' => 'own/ollama'));
ok(strpos($res, 'failed') === 0 && strpos($res, 'damaged') !== false && !is_file("$V/Public/own/ollama/manifests/registry.ollama.ai/library/badllm/latest") && count(glob("$V/Public/own/ollama/blobs/sha256-*")) === 3, 'a damaged part: not kept (the shared ones stay), no manifest, told why: ' . $res);
ok(!array_filter(fb_jobs('fbtest'), function ($j) { return isset($j['hdrs']) || isset($j['dl']); }) && !preg_grep('/hf_testtoken123/', array_map('file_get_contents', glob(fb_paths()['jobs'] . '/*.json'))), 'the access token is neither listed nor kept');

if (getenv('FB_REAL_NET')) {
    // the real sites, with no certificate authorities of the system (like the NAS's old list): only the app's own
    echo "local AI models from the real Hugging Face and Ollama (FB_REAL_NET)\n";
    putenv('FB_AI_HF'); putenv('FB_AI_OLLAMA'); putenv('FB_AI_REG');
    $r = $aq(array('what' => 'hf_files', 'id' => 'Qwen/Qwen2.5-0.5B-Instruct-GGUF'));
    ok(isset($r['files']) && count($r['files']) > 5, 'Hugging Face: a real model\'s files');
    @mkdir("$V/Public/own/real", 0777);
    $res = $ai('fbtest', array('service' => 'hf', 'id' => 'Qwen/Qwen2.5-0.5B-Instruct-GGUF', 'path' => 'own/real', 'sub' => 1, 'rev' => $r['sha'],
        'files' => array_values(array_filter($r['files'], function ($f) { return in_array($f['path'], array('README.md', 'LICENSE'), true); }))));
    ok($res === 'done' && strpos(file_get_contents("$V/Public/own/real/Qwen2.5-0.5B-Instruct-GGUF/README.md"), 'Qwen') !== false, 'Hugging Face: real files downloaded: ' . $res);
    $res = $ai('fbtest', array('service' => 'ollama', 'id' => 'all-minilm', 'tag' => '22m', 'path' => 'own/real'));
    ok($res === 'done' && is_file("$V/Public/own/real/manifests/registry.ollama.ai/library/all-minilm/22m"), 'Ollama: a real (small) model downloaded and checked: ' . $res);
}

echo "tabs and favourites in the settings\n";
$s = fb_save_settings('fbtest', array('dual' => true, 'oneClick' => true, 'panels' => array(array('tabs' => array(array('loc' => 's:Public', 'path' => 'Docs', 'name' => 'mine', 'lock' => 'newtab'), array('loc' => 'evil', 'path' => 'x'), array('loc' => 'v:HD_a2', 'path' => '', 'lock' => 'bad')), 'tab' => 9)),
    'favs' => array(array('loc' => 's:Public', 'path' => 'Docs'), 'junk')));
ok($s['dual'] && $s['oneClick'] && count($s['panels'][0]['tabs']) === 2 && $s['panels'][0]['tabs'][0]['lock'] === 'newtab' && $s['panels'][0]['tabs'][1]['lock'] === '' && $s['panels'][0]['tab'] === 1, 'tabs cleaned and kept');
ok($s['favs'] === array(array('loc' => 's:Public', 'path' => 'Docs')), 'favourites cleaned and kept');
exit($fails ? 1 : 0);
EOF

export APP V R T FB_ROOT="$R" FB_NAS_PROG="$T/np" FB_JOB_SYNC=1
export FB_AI_HF=http://127.0.0.1:8097/hf FB_AI_OLLAMA=http://127.0.0.1:8097/ollama FB_AI_REG=http://127.0.0.1:8097/reg
# like the NAS's PHP, which is built without fnmatch(); the ctype extension may be missing too
NASPHP="-d short_open_tag=On -d disable_functions=fnmatch,ctype_digit,ctype_alpha,ctype_alnum,mb_strlen,iconv"
echo "server side (lib.php, job.php)"
php $NASPHP "$T/t.php"; RC=$?
echo "wget from BusyBox (fewer options)"
cat > "$T/t2.php" <<'PHPEOF'
<?php
require getenv('APP') . '/web/lib.php';
$V = getenv('V');
$w = fb_wget_info();
$r = fb_wget_start('fbtest', array('loc' => 's:Public', 'path' => 'own', 'url' => 'http://127.0.0.1:8097/big.bin', 'name' => 'bb.bin', 'tries' => 3, 'rate' => '1m', 'nocert' => 1, 'agent' => 1), $e);
$j = $r ? fb_read_json(fb_job_file($r['id'])) : array('state' => $e, 'args' => array());
$ok = $w && !$w['gnu'] && $w['name'] === 'BusyBox wget' && $j['state'] === 'done' && md5_file("$V/Public/own/bb.bin") === md5_file(getenv('T') . '/www/big.bin')
    && !in_array('-t', $j['args'], true) && !preg_grep('/limit-rate/', $j['args']);
echo $ok ? "  ok    BusyBox wget: downloaded, without the options it does not have\n" : "  FAIL  BusyBox wget: " . json_encode($j) . "\n";
exit($ok ? 0 : 1);
PHPEOF
FB_WGET="$T/bbwget" php $NASPHP "$T/t2.php" || RC=1
echo "every PHP file parses with short open tags on (the NAS PHP has them: a <? anywhere starts PHP code)"
for f in "$APP"/web/*.php; do
    if php -d short_open_tag=On -l "$f" > /dev/null 2>&1; then echo "  ok    $(basename "$f")"; else echo "  FAIL  $(basename "$f"): $(php -d short_open_tag=On -l "$f" 2>&1 | head -1)"; RC=1; fi
done
echo "download lists (dllists.php, dlrun.php)"
cat > "$T/t3.php" <<'PHPEOF'
<?php
umask(0);
require getenv('APP') . '/web/lib.php';
$fails = 0;
function ok($c, $what) { global $fails; echo ($c ? "  ok    " : "  FAIL  ") . $what . "\n"; if (!$c) $fails++; }
$e = '';
$V = getenv('V');
$W = 'http://127.0.0.1:8097';
$big = getenv('T') . '/www/big.bin';
$L = function ($sc) { $tz = new DateTimeZone('Europe/London'); return function ($s) use ($tz) { $d = new DateTime($s, $tz); return $d->getTimestamp(); }; };
$at = $L(null);
$sc = function ($x) { return array_replace_recursive(fb_dl_default_sched(), array('tz' => 'Europe/London'), $x); };
$nx = function ($s, $after) use ($at) { $n = fb_dl_next($s, $at($after)); return $n ? date('Y-m-d H:i', $n[0]) : 'none'; };
date_default_timezone_set('Europe/London');

echo " schedules\n";
ok($nx($sc(array('type' => 'once', 'start' => '2026-12-24T18:30')), '2026-12-01 00:00') === '2026-12-24 18:30' && $nx($sc(array('type' => 'once', 'start' => '2026-12-24T18:30')), '2026-12-25 00:00') === 'none', 'one time');
ok($nx($sc(array('type' => 'daily', 'every' => 2, 'start' => '2026-12-01T03:00')), '2026-12-02 12:00') === '2026-12-03 03:00', 'every 2 days');
$wk = $sc(array('type' => 'weekly', 'days' => array(1, 5), 'start' => '2026-12-02T09:00'));
ok($nx($wk, '2026-12-02 09:00') === '2026-12-04 09:00' && $nx($wk, '2026-12-04 10:00') === '2026-12-07 09:00', 'weekly on Monday and Friday');
ok($nx($sc(array('type' => 'weekly', 'every' => 2, 'days' => array(1), 'start' => '2026-11-30T07:00')), '2026-11-30 08:00') === '2026-12-14 07:00', 'every 2 weeks');
$mo = $sc(array('type' => 'monthly', 'mdays' => array('last'), 'start' => '2027-01-15T06:00'));
ok($nx($mo, '2027-01-15 07:00') === '2027-01-31 06:00' && $nx($mo, '2027-01-31 07:00') === '2027-02-28 06:00', 'monthly on the last day');
ok($nx($sc(array('type' => 'monthly', 'mdays' => array(31), 'start' => '2027-01-01T06:00')), '2027-01-31 07:00') === '2027-03-31 06:00', 'the 31st: months without it are left out');
$m6 = $sc(array('type' => 'monthly', 'mdays' => array(1), 'start' => '2027-01-01T06:00'));
$m6['months'] = array(6);
ok($nx($m6, '2027-01-01 07:00') === '2027-06-01 06:00', 'only the ticked months');
$rp = $sc(array('type' => 'daily', 'start' => '2026-12-01T08:00', 'rep' => array('on' => true, 'every' => 3600, 'dur' => 10800)));
ok($nx($rp, '2026-12-05 09:30') === '2026-12-05 10:00' && $nx($rp, '2026-12-05 10:30') === '2026-12-06 08:00', 'repeat every hour for 3 hours');
ok(fb_dl_next($rp, $at('2026-12-05 09:30'))[1] === $at('2026-12-05 08:00'), '... the repetition window starts at 08:00');
ok($nx($sc(array('type' => 'once', 'start' => '2026-01-01T00:00', 'rep' => array('on' => true, 'every' => 900, 'dur' => 0))), '2026-12-05 09:20') === '2026-12-05 09:30', 'repeat every 15 minutes indefinitely');
ok($nx($sc(array('type' => 'daily', 'start' => '2026-12-01T08:00', 'expire' => array('on' => true, 'at' => '2026-12-03T00:00'))), '2026-12-02 09:00') === 'none', 'expired');
ok($nx($sc(array('type' => 'daily', 'start' => '2027-03-27T01:30')), '2027-03-27 12:00') === '2027-03-28 02:30', 'a time the clocks skip (summer time) runs an hour later');
$t0 = $at('2026-12-05 12:00');
putenv('FB_NOW=' . $t0);
ok(fb_dl_clean_sched(array('type' => 'once', 'start' => '2026-12-05T11:00', 'tz' => 'Europe/London'), null, $e) === null && strpos($e, 'passed') !== false, 'a one-time start that has passed is refused');
ok(fb_dl_clean_sched(array('type' => 'weekly', 'start' => '2026-12-06T11:00', 'tz' => 'Europe/London'), null, $e) === null && strpos($e, 'day of the week') !== false, 'weekly without a day is refused');
ok(fb_dl_clean_sched(array('type' => 'daily', 'start' => '2026-12-06T11:00', 'tz' => 'Mars/Base', 'rep' => array('on' => 1, 'every' => 3600, 'dur' => 1800)), null, $e) === null && strpos($e, 'longer') !== false, 'repetition longer than its duration is refused');
ok(fb_dl_clean_sched(array('type' => 'daily', 'start' => '2026-12-06T11:00', 'tz' => 'Mars/Base'), null, $e)['tz'] === 'UTC', 'an unknown time zone becomes UTC');

echo " running a list\n";
@mkdir("$V/Public/dl", 0777); @mkdir("$V/Public/dl2", 0777);
$item = function ($name, $url, $x = array()) use ($W) { return array('kind' => 'wget', 'req' => $x + array('loc' => 's:Public', 'path' => 'dl', 'url' => $W . $url, 'name' => $name)); };
$tick = function ($n = 1) { for ($i = 0; $i < $n; $i++) fb_dl_tick_all(); };
$one = function ($id) { return fb_dl_load($id); };
$pub = function ($u, $id) { foreach (fb_dl_lists($u) as $l) if ($l['id'] === $id) return $l; return null; };
ok(fb_dl_add('fbtest', array('item' => $item('x', '/hello.txt', array('loc' => 's:test', 'path' => '')), 'newName' => 'nope'), $e) === null && strpos($e, 'read') !== false, 'an item into a read-only share is refused when it is added');
$a = fb_dl_add('fbtest', array('item' => $item('hello.txt', '/hello.txt', array('login' => 'joe', 'password' => 'p@ss:w')), 'newName' => 'ISO images', 'tz' => 'Europe/London'), $e);
ok($a && $a['name'] === 'ISO images', 'a new list with an item');
ok(fb_dl_add('fbtest', array('item' => $item('big.bin', '/big.bin'), 'list' => $a['id']), $e) !== null, 'an item added to it');
ok(fb_dl_add('fbtest', array('item' => array('kind' => 'ai', 'req' => array('service' => 'hf', 'id' => 'acme/tiny-gguf', 'loc' => 's:Public', 'path' => 'dl', 'sub' => 1,
    'files' => array(array('path' => 'README.md', 'size' => 7), array('path' => 'sub/config.json', 'size' => 2000)))), 'list' => $a['id']), $e) !== null, 'a Hugging Face model added to it');
ok(fb_dl_add('fbtest2', array('item' => $item('y', '/hello.txt'), 'list' => $a['id']), $e) === null, 'another user cannot add to it');
$p = $pub('fbtest', $a['id']);
ok($p && $p['state'] === 'wait' && count($p['items']) === 3 && $p['items'][0]['login'] && strpos(json_encode($p), 'p@ss') === false, 'the page sees it, without the password');
ok(!$pub('fbtest2', $a['id']), 'other users do not');
fb_dl_cmd('fbtest', array('cmd' => 'start', 'ids' => array($a['id'])), $e);
$tick(4);
$l = $one($a['id']);
ok($l['state'] === 'ok' && $l['items'][0]['state'] === 'ok' && $l['items'][1]['state'] === 'ok' && $l['items'][2]['state'] === 'ok', 'Start now: every item downloaded, one after the other (' . $l['state'] . ')');
ok(file_get_contents("$V/Public/dl/hello.txt") === "hello wget\n" && md5_file("$V/Public/dl/big.bin") === md5_file($big) && is_file("$V/Public/dl/tiny-gguf/sub/config.json"), '... the files are there');
ok(!glob("$V/Public/dl/.fb-*") && !glob("$V/Public/dl/tiny-gguf/sub/.*fb-part"), '... no part files left');
$jobs = fb_jobs('fbtest');
ok(count(array_filter($jobs, function ($j) { return strpos($j['label'], 'ISO images: ') === 0; })) >= 2, 'its downloads show in the jobs line with the list\'s name');
// the log: what each run and download did, without passwords
$lg = fb_dl_log_get('fbtest', array('id' => $a['id']), $e);
$tx = $lg ? $lg['text'] : '';
ok(strpos($tx, '=== Started with Start now: 3 of 3 items to download.') !== false && strpos($tx, 'Item 3 of 3 "Hugging Face acme/tiny-gguf": starting, into Public/dl') !== false, 'the log: the run and each item: ' . substr($tx, 0, 200));
ok(strpos($tx, 'Hugging Face acme/tiny-gguf: 2 files') !== false && preg_match('/\[1\/2\] tiny-gguf\/README\.md \(7 bytes\): started\./', $tx) && preg_match('/\[2\/2\] tiny-gguf\/sub\/config\.json: done, 2 KB in/', $tx), '... the files of a model, one by one');
ok(preg_match('/=== Finished\. 3 of 3 items finished; this run: [\d.]+ (KB|bytes) in/', $tx) && strpos($tx, 'finished (') !== false, '... and the totals at the end');
ok(strpos($tx, 'p@ss') === false && strpos($tx, 'joe:') === false, '... never a password');
fb_dl_log($a['id'], 'see https://joe:secret@host.example/x?X-Amz-Signature=abc&t=1 Authorization: Bearer hf_abcdefghijk token=zzz');
$tx = fb_dl_log_get('fbtest', array('id' => $a['id']), $e)['text'];
ok(strpos($tx, 'secret') === false && strpos($tx, 'Signature') === false && strpos($tx, 'hf_abcdef') === false && strpos($tx, 'zzz') === false && strpos($tx, 'https://***@host.example/x?...') !== false, 'logins, query strings and tokens are hidden in the log');
ok(fb_dl_log_get('fbtest2', array('id' => $a['id']), $e) === null, 'another user cannot read it');
// an item's files and progress
$l = $one($a['id']);
ok(!empty($l['items'][2]['flist']) && $l['items'][2]['flist'][0]['st'] === 'ok' && $l['items'][2]['flist'][1]['n'] === 'tiny-gguf/sub/config.json', 'the model\'s files and their states are kept with the item');
$ig = fb_dl_item_get('fbtest', array('id' => $a['id'], 'item' => $l['items'][2]['id']), $e);
ok($ig && !$ig['running'] && count($ig['files']) === 2 && $ig['files'][1]['st'] === 'ok' && $ig['files'][1]['d'] == 2000 && $ig['item']['model'] === 'acme/tiny-gguf' && $ig['item']['sub'], 'an item\'s window: its files from the disk, with what each has');
$ig = fb_dl_item_get('fbtest', array('id' => $a['id'], 'item' => $l['items'][0]['id']), $e);
ok($ig && $ig['item']['login'] === 'joe' && $ig['item']['hasPassword'] && strpos(json_encode($ig), 'p@ss') === false && $ig['files'][0]['st'] === 'ok', '... an address: its login shown, never its password');
ok(fb_dl_item_get('fbtest2', array('id' => $a['id'], 'item' => $l['items'][0]['id']), $e) === null, '... not for other users');
// an item changed in its window (a list of its own, in a folder of its own)
@mkdir("$V/Public/dl3", 0777);
$ed = fb_dl_add('fbtest', array('item' => $item('hello.txt', '/hello.txt', array('path' => 'dl3', 'login' => 'joe', 'password' => 'p@ss:w')), 'newName' => 'Edits', 'tz' => 'Europe/London'), $e);
fb_dl_add('fbtest', array('item' => array('kind' => 'ai', 'req' => array('service' => 'hf', 'id' => 'acme/tiny-gguf', 'loc' => 's:Public', 'path' => 'dl3', 'sub' => 1,
    'files' => array(array('path' => 'README.md', 'size' => 7), array('path' => 'sub/config.json', 'size' => 2000)))), 'list' => $ed['id']), $e);
fb_dl_add('fbtest', array('item' => $item('big.bin', '/big.bin', array('path' => 'dl3')), 'list' => $ed['id']), $e);
fb_dl_cmd('fbtest', array('cmd' => 'start', 'ids' => array($ed['id'])), $e);
$tick(4);
$l = $one($ed['id']);
$i0 = $l['items'][0];
$sv = fb_dl_item_save('fbtest', array('id' => $ed['id'], 'item' => $i0['id'], 'keepPassword' => true,
    'spec' => array('kind' => 'wget', 'req' => array('loc' => 's:Public', 'path' => 'dl3', 'url' => $W . '/hello.txt', 'name' => 'hello-renamed.txt', 'login' => 'joe', 'password' => ''))), $e);
$l = $one($ed['id']);
ok($l['state'] === 'ok' && $sv && $l['items'][0]['id'] === $i0['id'] && $l['items'][0]['req']['name'] === 'hello-renamed.txt' && $l['items'][0]['req']['password'] === 'p@ss:w' && $l['items'][0]['state'] === 'wait', 'an address renamed: it downloads again; its password stays (' . $e . ')');
fb_dl_item_save('fbtest', array('id' => $ed['id'], 'item' => $i0['id'], 'spec' => array('kind' => 'wget', 'req' => array('loc' => 's:Public', 'path' => 'dl3', 'url' => $W . '/hello.txt', 'name' => 'hello-renamed.txt', 'login' => ''))), $e);
ok(!isset($one($ed['id'])['items'][0]['req']['password']) || $one($ed['id'])['items'][0]['req']['password'] === '', '... or goes when it is removed');
$i2 = $l['items'][1];
$sv = fb_dl_item_save('fbtest', array('id' => $ed['id'], 'item' => $i2['id'], 'spec' => array('kind' => 'ai', 'req' => array('service' => 'hf', 'id' => 'acme/tiny-gguf', 'loc' => 's:Public', 'path' => 'dl3', 'sub' => 1,
    'files' => array(array('path' => 'README.md', 'size' => 7), array('path' => 'sub/config.json', 'size' => 2000), array('path' => 'tiny-Q4.gguf', 'size' => 300000))))), $e);
$l = $one($ed['id']);
ok($sv && count($l['items'][1]['req']['files']) === 3 && $l['items'][1]['state'] === 'wait' && $l['items'][1]['done'] == 2007 && $l['items'][1]['size'] == 302007, 'a model with one more file ticked: it downloads again (the files that are there count as done) (' . $e . ')');
ok(fb_dl_item_save('fbtest', array('id' => $ed['id'], 'item' => $i2['id'], 'spec' => array('kind' => 'wget', 'req' => array('url' => $W . '/x'))), $e) === null && strpos($e, 'kind') !== false, 'an item keeps its kind');
ok(fb_dl_item_save('fbtest', array('id' => $ed['id'], 'item' => $i2['id'], 'spec' => array('kind' => 'ai', 'req' => array('service' => 'hf', 'id' => 'acme/tiny-gguf', 'loc' => 's:Public', 'path' => 'dl3', 'files' => array()))), $e) === null && strpos($e, 'Tick') !== false, '... and the same checks as a new one');
$tx = fb_dl_log_get('fbtest', array('id' => $ed['id']), $e)['text'];
ok(strpos($tx, 'Item 1 of 3 "hello-renamed.txt": changed in its window (name); it downloads again at the next start.') !== false && strpos($tx, 'changed in its window (files)') !== false, 'changes are in the log');
fb_dl_cmd('fbtest', array('cmd' => 'start', 'ids' => array($ed['id'])), $e);
$tick(4);
$l = $one($ed['id']);
ok($l['state'] === 'ok' && is_file("$V/Public/dl3/hello-renamed.txt") && is_file("$V/Public/dl3/tiny-gguf/tiny-Q4.gguf") && filesize("$V/Public/dl3/tiny-gguf/tiny-Q4.gguf") === 300000, '... and they download at the next start');
$tx = fb_dl_log_get('fbtest', array('id' => $ed['id']), $e)['text'];
ok(strpos($tx, 'tiny-gguf/README.md: already there with the right size (7 bytes), not downloaded again.') !== false, '... the files already there are not downloaded again');
$l['state'] = 'run'; $l['items'][2]['state'] = 'run'; $l['items'][2]['job'] = 'abababababababab'; fb_dl_save($l);
ok(fb_dl_item_save('fbtest', array('id' => $ed['id'], 'item' => $l['items'][2]['id'], 'spec' => array('kind' => 'wget', 'req' => array('loc' => 's:Public', 'path' => 'dl3', 'url' => $W . '/big.bin', 'name' => 'big.bin'))), $e) === null && strpos($e, 'downloading') !== false, 'a downloading item cannot be changed');
$sv = fb_dl_item_save('fbtest', array('id' => $ed['id'], 'item' => $l['items'][0]['id'], 'move' => true, 'spec' => array('kind' => 'wget', 'req' => array('loc' => 's:Public', 'path' => 'dl2', 'url' => $W . '/hello.txt', 'name' => 'hello-renamed.txt', 'login' => ''))), $e);
ok($sv && $one($ed['id'])['items'][0]['req']['path'] === 'dl2' && $one($ed['id'])['items'][0]['state'] === 'ok' && is_file("$V/Public/dl2/hello-renamed.txt") && !is_file("$V/Public/dl3/hello-renamed.txt"), 'another item\'s target folder can be changed while the list runs (its file is moved) (' . $e . ')');
$l = $one($ed['id']); $l['moving'] = ''; fb_dl_save($l);
ok(fb_dl_save_page('fbtest', array('id' => $ed['id'], 'items' => array(array('id' => $l['items'][0]['id']), array('id' => $l['items'][1]['id']), array('id' => $l['items'][2]['id'], 'loc' => 's:Public', 'path' => 'dl2'))), $e) === null && strpos($e, 'is downloading') !== false, '... in the editor too, but not the one that is downloading');
fb_dl_delete('fbtest', array('ids' => array($ed['id'])), $e);
ok($one($ed['id']) === null || $one($ed['id'])['state'] === 'run', '(a running list is not deleted)');
$l['state'] = 'ok'; $l['items'][2]['state'] = 'ok'; $l['items'][2]['job'] = ''; fb_dl_save($l);
fb_dl_delete('fbtest', array('ids' => array($ed['id'])), $e);
ok($one($ed['id']) === null && !is_file(fb_dl_log_file($ed['id'])), 'a deleted list takes its log with it');


// a stopped download is continued where it stopped
$l = $one($a['id']);
$l['state'] = 'stop';
$l['items'][1]['state'] = 'stop';
$l['items'][1]['done'] = 100000;
unlink("$V/Public/dl/big.bin");
file_put_contents("$V/Public/dl/" . fb_dl_part_name($l['items'][1]), substr(file_get_contents($big), 0, 100000));
fb_dl_save($l);
fb_dl_cmd('fbtest', array('cmd' => 'start', 'ids' => array($a['id'])), $e);
$l = $one($a['id']);
ok($l['items'][0]['state'] === 'ok' && $l['items'][1]['state'] === 'wait', 'Start after Stop: only what is not finished');
$tick(3);
$l = $one($a['id']);
ok($l['state'] === 'ok' && md5_file("$V/Public/dl/big.bin") === md5_file($big) && !glob("$V/Public/dl/.fb-*"), 'the stopped download was continued (-c) and finished');
fb_dl_cmd('fbtest', array('cmd' => 'start', 'ids' => array($a['id'])), $e);
ok($one($a['id'])['items'][0]['state'] === 'wait' && $one($a['id'])['items'][0]['done'] == 0, 'Start when everything is finished: all of it again');
$tick(4);
ok(is_file("$V/Public/dl/hello (2).txt"), '... "keep both" as the item says');

echo " errors, retries, limits\n";
$b = fb_dl_add('fbtest', array('item' => $item('nf.txt', '/nothing-here'), 'newName' => 'Broken', 'tz' => 'Europe/London'), $e);
fb_dl_save_page('fbtest', array('id' => $b['id'], 'set' => array('missed' => true, 'retry' => array('on' => true, 'every' => 60, 'times' => 2), 'limit' => array('on' => true, 'sec' => 3600))), $e);
fb_dl_cmd('fbtest', array('cmd' => 'start', 'ids' => array($b['id'])), $e);
$tick(2);
$l = $one($b['id']);
ok($l['state'] === 'err' && $l['items'][0]['state'] === 'err' && $l['items'][0]['err'] !== '' && $l['retryAt'] === $t0 + 60, 'an item fails: finished with errors, tried again in a minute');
$tx = fb_dl_log_get('fbtest', array('id' => $b['id']), $e)['text'];
ok(strpos($tx, 'nf.txt: FAILED') !== false && strpos($tx, 'wget said:') !== false && strpos($tx, '404') !== false && strpos($tx, 'Item 1 of 1 "nf.txt": FAILED - ') !== false && strpos($tx, '=== Finished with errors.') !== false && strpos($tx, 'tried again at') !== false,
    'the log: the error, what wget said, and when it is tried again' . (strpos($tx, 'wget said:') !== false ? '' : ': ' . substr($tx, -500)));
putenv('FB_NOW=' . ($t0 + 61)); $tick(3);
putenv('FB_NOW=' . ($t0 + 122)); $tick(3);
putenv('FB_NOW=' . ($t0 + 183)); $tick(3);
$l = $one($b['id']);
ok($l['retries'] === 2 && $l['retryAt'] === 0 && $l['state'] === 'err', 'tried again 2 times, then it stays finished with errors');
$l['state'] = 'run'; $l['runStart'] = $t0 - 4000; $l['items'][0]['state'] = 'wait'; fb_dl_save($l);
putenv('FB_NOW=' . $t0); $tick();
$l = $one($b['id']);
ok($l['state'] === 'stop' && strpos($l['note'], 'longer than 1 hour') !== false, 'a list that runs longer than its limit is stopped');

echo " the schedule\n";
$s = fb_dl_save_page('fbtest', array('id' => $b['id'], 'items' => array(array('id' => $l['items'][0]['id'])), 'sched' => array('type' => 'once', 'start' => '2026-12-05T12:05', 'tz' => 'Europe/London')), $e);
ok($s && $s['next'] === $t0 + 300 && $s['state'] === 'stop', 'a one-time start: planned (' . $e . ')');
$c = fb_dl_add('fbtest', array('item' => $item('hello.txt', '/hello.txt', array('path' => 'dl2')), 'newName' => 'Night', 'tz' => 'Europe/London'), $e);
$s = fb_dl_save_page('fbtest', array('id' => $c['id'], 'sched' => array('type' => 'daily', 'start' => '2026-12-05T12:05', 'tz' => 'Europe/London')), $e);
ok($s['state'] === 'sch' && $s['next'] === $t0 + 300, 'a new list with a schedule shows Scheduled');
$tick();
ok($one($c['id'])['state'] === 'new', 'not before its time');
putenv('FB_NOW=' . ($t0 + 310)); $tick(3);
$l = $one($c['id']);
ok($l['state'] === 'ok' && is_file("$V/Public/dl2/hello.txt") && $l['next'] === $t0 + 300 + 86400 && $l['note'] === '', 'it ran at its time; the next start is tomorrow');
// missed while the NAS was off
putenv('FB_NOW=' . ($t0 + 300 + 86400 + 3 * 3600)); $tick(3);
$l = $one($c['id']);
ok($l['state'] === 'ok' && strpos($l['note'], 'Started late') === 0 && is_file("$V/Public/dl2/hello (2).txt"), 'a missed start runs as soon as possible: ' . $l['note']);
$l['set']['missed'] = false; fb_dl_save($l);
putenv('FB_NOW=' . ($t0 + 300 + 2 * 86400 + 3 * 3600)); $tick(3);
$l = $one($c['id']);
ok(strpos($l['note'], 'was missed') !== false && !is_file("$V/Public/dl2/hello (3).txt") && $l['next'] === $t0 + 300 + 3 * 86400, '... or not, if the settings say so');
// repetition with stop at the end of the duration
$l['sched'] = $sc(array('type' => 'daily', 'start' => '2026-12-01T08:00', 'rep' => array('on' => true, 'every' => 3600, 'dur' => 7200, 'stop' => true)));
fb_dl_plan($l, $at('2026-12-10 07:00')); $l['set']['missed'] = true; fb_dl_save($l);
putenv('FB_NOW=' . $at('2026-12-10 08:00')); $tick(2);
$l = $one($c['id']);
ok($l['runUntil'] === $at('2026-12-10 10:00') && $l['next'] === $at('2026-12-10 09:00'), 'a repeated start remembers the end of its duration');
$l['state'] = 'run'; $l['items'][0]['state'] = 'wait'; $l['runStart'] = $at('2026-12-10 08:00'); $l['next'] = $at('2026-12-11 08:00'); fb_dl_save($l);
$h = fb_dl_load($c['id']);
putenv('FB_NOW=' . $at('2026-12-10 10:00')); fb_dl_tick($h, $at('2026-12-10 10:00'));
ok($h['state'] === 'stop' && strpos($h['note'], 'repetition') !== false, '"stop at the end of the repetition duration"');
// deleted when it will not run again
$d = fb_dl_add('fbtest', array('item' => $item('hello.txt', '/hello.txt', array('path' => 'dl2')), 'newName' => 'Once', 'tz' => 'Europe/London'), $e);
putenv('FB_NOW=' . $t0);
fb_dl_save_page('fbtest', array('id' => $d['id'], 'sched' => array('type' => 'once', 'start' => '2026-12-05T12:01', 'tz' => 'Europe/London'),
    'set' => array('missed' => true, 'limit' => array('on' => true, 'sec' => 3600), 'del' => array('on' => true, 'sec' => 3600))), $e);
putenv('FB_NOW=' . ($t0 + 70)); $tick(3);
ok($one($d['id']) && $one($d['id'])['state'] === 'ok' && !$one($d['id'])['next'], 'a one-time list ran');
putenv('FB_NOW=' . ($t0 + 70 + 3700)); $tick();
ok(!$one($d['id']) && is_file("$V/Public/dl2/hello (3).txt"), '... and was deleted an hour later, its file stays');

echo " pause, stop, the app turned off\n";
$l = $one($a['id']);
$l['state'] = 'run'; $l['items'][1]['state'] = 'run'; $l['items'][1]['job'] = 'ffffffffffffffff'; fb_dl_save($l);
@mkdir(fb_paths()['jobs'], 0700, true);
fb_write_file(fb_job_file('ffffffffffffffff'), json_encode(array('id' => 'ffffffffffffffff', 'user' => 'fbtest', 'op' => 'wget', 'state' => 'running', 'pid' => getmypid(), 'bytes' => 300000, 'bytesDone' => 1000, 'speed' => 5, 'errors' => array(), 'label' => 'x')));
fb_dl_cmd('fbtest', array('cmd' => 'pause', 'ids' => array($a['id'])), $e);
ok(is_file(fb_paths()['jobs'] . '/ffffffffffffffff.cancel') && $pub('fbtest', $a['id'])['state'] === 'pausing' && strpos($one($a['id'])['note'], 'Paused with the Pause button at ') === 0, 'Pause: the running download is told to stop; the list shows Pausing, and says who paused it');
fb_write_file(fb_job_file('ffffffffffffffff'), json_encode(array('id' => 'ffffffffffffffff', 'user' => 'fbtest', 'op' => 'wget', 'state' => 'cancelled', 'bytes' => 300000, 'bytesDone' => 1000, 'errors' => array(), 'label' => 'x')));
$tick();
$l = $one($a['id']);
ok($l['state'] === 'pause' && $l['items'][1]['state'] === 'pause' && $l['items'][1]['done'] == 1000, '... then Paused, the item keeps what it has');
fb_dl_cmd('fbtest', array('cmd' => 'stop', 'ids' => array($a['id'])), $e);
ok($one($a['id'])['state'] === 'stop' && $one($a['id'])['items'][1]['state'] === 'stop', 'Stop on a paused list');
$l = $one($a['id']); $l['state'] = 'run'; $l['items'][1]['state'] = 'run'; $l['items'][1]['job'] = 'dddddddddddddddd'; fb_dl_save($l);
fb_write_file(fb_job_file('dddddddddddddddd'), json_encode(array('id' => 'dddddddddddddddd', 'user' => 'fbtest', 'op' => 'wget', 'state' => 'cancelled', 'bytes' => 300000, 'bytesDone' => 2000, 'errors' => array(), 'label' => 'x')));
$tick();
$l = $one($a['id']);
ok($l['state'] === 'stop' && $l['items'][1]['state'] === 'stop' && strpos($l['note'], 'was cancelled') !== false, 'a download cancelled in the jobs line stops its list (instead of starting again)');
fb_dl_cmd('fbtest', array('cmd' => 'start', 'ids' => array($a['id'])), $e);
fb_dl_app_off();
$l = $one($a['id']);
ok($l['want'] === 'pause' && $l['appOff'], 'the app turned off: running lists pause');
fb_dl_app_on();
ok($one($a['id'])['state'] === 'run' && !$one($a['id'])['appOff'], '... and carry on when it is turned on');
$tick(4);
ok($one($a['id'])['state'] === 'ok', '... to the end');
// a download whose process is gone (the NAS was restarted) is started again
$l = $one($a['id']); $l['state'] = 'run'; $l['items'][2]['state'] = 'run'; $l['items'][2]['job'] = 'eeeeeeeeeeeeeeee'; fb_dl_save($l);
fb_write_file(fb_job_file('eeeeeeeeeeeeeeee'), json_encode(array('id' => 'eeeeeeeeeeeeeeee', 'user' => 'fbtest', 'op' => 'ai', 'state' => 'running', 'pid' => 999999, 'bytes' => 1, 'bytesDone' => 0, 'errors' => array(), 'label' => 'x')));
touch(fb_job_file('eeeeeeeeeeeeeeee'), time() - 30);
$tick(3);
ok($one($a['id'])['state'] === 'ok', 'a download that was cut off (NAS restarted) is started again');

echo " target folders\n";
$l = $one($a['id']);
$ids = array($l['items'][0]['id'], $l['items'][1]['id'], $l['items'][2]['id']);
$r = fb_dl_target_check('fbtest', array('id' => $a['id'], 'items' => $ids, 'loc' => 's:test', 'path' => ''), $e);
ok($r && !$r['write'] && strpos($r['why'], 'read') !== false, 'a folder the user cannot write to: told why');
$f1 = $l['items'][1]['file'];
file_put_contents("$V/Public/dl2/$f1", 'other');
$r = fb_dl_target_check('fbtest', array('id' => $a['id'], 'items' => $ids, 'loc' => 's:Public', 'path' => 'dl2', 'move' => 1), $e);
ok($r['write'] && $r['moveFinished'] === 4 && $r['movePartial'] === 0 && !$r['cross'] && $r['free'] > 0 && $r['conflicts'], 'the check: what is moved, the free space, names already there (' . json_encode($r) . ')');
$s = fb_dl_save_page('fbtest', array('id' => $a['id'], 'items' => array(array('id' => $ids[1], 'loc' => 's:Public', 'path' => 'dl2', 'move' => 1), array('id' => $ids[0]), array('id' => $ids[2], 'loc' => 's:Public', 'path' => 'dl2', 'move' => 1))), $e);
$tick();
ok($s && $s['items'][0]['id'] === $ids[1] && $s['items'][0]['path'] === 'dl2', 'saved: new order, new target folders');
$bigs = function () use ($V, $big) { return array_filter(glob("$V/Public/dl2/big*.bin"), function ($f) use ($big) { return md5_file($f) === md5_file($big); }); };
ok(count($bigs()) === 1 && file_get_contents("$V/Public/dl2/$f1") === 'other' && !is_file("$V/Public/dl/$f1") && is_file("$V/Public/dl2/tiny-gguf/sub/config.json") && !is_dir("$V/Public/dl/tiny-gguf"), 'the finished files were moved ("keep both" for a name already there), the empty folders left behind removed');
ok(!$one($a['id'])['moving'], '... the move is over');
$l = $one($a['id']);
$l['state'] = 'run'; fb_dl_save($l);
$l['items'][0]['state'] = 'run'; fb_dl_save($l);
ok(fb_dl_save_page('fbtest', array('id' => $a['id'], 'items' => array(array('id' => $l['items'][0]['id'], 'loc' => 's:Public', 'path' => 'dl'))), $e) === null && strpos($e, 'is downloading') !== false, 'not for the item that is downloading');
$l['items'][0]['state'] = 'wait'; fb_dl_save($l);
$l['state'] = 'stop'; $l['items'][0]['state'] = 'stop'; $l['items'][0]['done'] = 10; fb_dl_save($l);
$part = "$V/Public/dl2/" . fb_dl_part_name($l['items'][0]);
file_put_contents($part, 'partial');
$s = fb_dl_save_page('fbtest', array('id' => $a['id'], 'items' => array(array('id' => $ids[1], 'loc' => 's:Public', 'path' => 'dl'), array('id' => $ids[0]), array('id' => $ids[2]))), $e);
ok($s && !is_file($part) && $one($a['id'])['items'][0]['done'] == 0, 'without moving: the partly downloaded file is removed, the download starts again in the new folder');
$s = fb_dl_save_page('fbtest', array('id' => $a['id'], 'items' => array(array('id' => $ids[1]), array('new' => $item('n.txt', '/hello.txt')))), $e);
ok($s && count($s['items']) === 2 && $s['items'][1]['label'] === 'n.txt', 'items removed and a new one added on Save');

echo " deleting\n";
$l = $one($a['id']); $l['state'] = 'run'; fb_dl_save($l);
fb_dl_delete('fbtest', array('ids' => array($a['id'])), $e);
ok($one($a['id']) && strpos($e, 'stop it first') !== false, 'a running list is not deleted');
$l['state'] = 'stop'; fb_dl_save($l);
fb_dl_delete('fbtest2', array('ids' => array($a['id'])), $e);
ok((bool)$one($a['id']), 'another user cannot delete it');
fb_dl_delete('fbtest', array('ids' => array($a['id'])), $e);
ok(!$one($a['id']) && count($bigs()) === 1, 'deleted; the downloaded files stay');
ok((fileperms(fb_dl_dir()) & 0777) === 0700 && (fileperms(fb_dl_file($c['id'])) & 0777) === 0600, 'the lists are readable by root only');
exit($fails ? 1 : 0);
PHPEOF
FB_NO_RUNNER=1 php $NASPHP "$T/t3.php" || RC=1
HERE_FB=$(cd "$(dirname "$0")/.." && pwd)
php "$HERE_FB/test/functions.php" "$HERE_FB/src/filebrowser/web" | tr ' ' '\n' | grep -v -x -e opcache_invalidate -e posix_geteuid -e function_exists > "$T/scan.txt"
php -r 'require getenv("APP") . "/web/lib.php"; echo implode("\n", fb_needed_functions()), "\n";' > "$T/list.txt"
if diff "$T/scan.txt" "$T/list.txt" > "$T/fdiff.txt"; then echo "  ok    fb_needed_functions() lists every PHP function the app calls"
else echo "  FAIL  fb_needed_functions() differs from what the app calls:"; cat "$T/fdiff.txt"; RC=1; fi

echo "downloads as tar (dl.php)"
cat > "$T/dl.php" <<'EOF'
<?php
$_GET = array('loc' => $argv[1], 'path' => $argv[2], 'names' => array_slice($argv, 3));
$_SERVER['REQUEST_METHOD'] = 'GET';
putenv('FB_TEST_USER=' . getenv('U'));
require getenv('APP') . '/web/dl.php';
EOF
mkdir -p "$T/x1" "$T/x2"
longname=$(printf 'n%.0s' {1..120})
mkdir -p "$V/Public/Docs/$longname"
echo long > "$V/Public/Docs/$longname/f.txt"
U=fbtest php $NASPHP "$T/dl.php" s:Public "" Docs .wdmc readme.txt > "$T/a.tar" 2>/dev/null
U=fbtest php $NASPHP "$T/dl.php" s:Public "" Docs readme.txt > "$T/b.tar"
mkdir -p "$V/Public/Docs/.wdmc"; echo x > "$V/Public/Docs/.wdmc/thumb"
U=fbtest php $NASPHP "$T/dl.php" s:Public "" Docs readme.txt > "$T/c.tar"
U=yonevelt php $NASPHP "$T/dl.php" s:Public "" Docs > "$T/d.tar"
check() { if eval "$2"; then echo "  ok    $1"; else echo "  FAIL  $1"; RC=1; fi; }
check "hidden folder named: refused" "! tar -tf '$T/a.tar' >/dev/null 2>&1"
check "tar readable by GNU tar, long names" "tar -xf '$T/b.tar' -C '$T/x1' && cmp -s '$T/x1/Docs/big.bin' '$V/Public/Docs/big.bin' && [ \"\$(cat '$T/x1/Docs/$longname/f.txt')\" = long ]"
check "users: hidden folders left out inside" "! tar -tf '$T/c.tar' | grep -q wdmc"
check "administrators: everything" "tar -tf '$T/d.tar' | grep -q 'Docs/.wdmc/thumb'"
if command -v python3 >/dev/null; then
    check "tar readable by Python's tarfile too" "python3 -c 'import tarfile,sys; t=tarfile.open(sys.argv[1]); assert len(t.getnames())>5' '$T/b.tar'"
fi

echo "a 32-bit PHP (the NAS is armv7): sizes and positions over 2 GB"
# a 32-bit PHP: ARMPHP, or PHP for armhf run by qemu (an armhf sysroot with php8.3 in /opt/armroot)
if [ -z "${ARMPHP:-}" ] && command -v qemu-arm >/dev/null && [ -x /opt/armroot/usr/bin/php8.3 ]; then ARMPHP="qemu-arm -L /opt/armroot /opt/armroot/usr/bin/php8.3 -n"; fi
if [ -z "${ARMPHP:-}" ]; then echo "  (skipped: no 32-bit PHP here - set ARMPHP)"; else
B="$V/Public/b32"
mkdir -p "$B"
truncate -s 3G "$B/s3"
truncate -s 5G "$B/s5"
printf MARK | dd of="$B/s5" bs=1 seek=4831838208 conv=notrunc 2>/dev/null
fallocate -l 2200M "$B/f22" 2>/dev/null || rm -f "$B/f22"
export ARMPHP B
cat > "$T/t32.php" <<'PHPEOF'
<?php
require getenv('APP') . '/web/lib.php';
$fails = 0;
function ok($c, $what) { global $fails; echo ($c ? "  ok    " : "  FAIL  ") . $what . "\n"; if (!$c) $fails++; }
$B = getenv('B');
$e = '';
ok(PHP_INT_SIZE === 4, 'PHP\'s integers are 32-bit here');
ok(@filesize("$B/s5") !== 5368709120 && fb_fsize("$B/s3") === 3221225472.0 && fb_fsize("$B/s5") === 5368709120.0, 'sizes over 2 and 4 GB: exact (PHP itself reads ' . @filesize("$B/s5") . ' for 5 GB)');
if (is_file("$B/f22")) ok(fb_stat_size(stat("$B/f22"), "$B/f22") === 2306867200.0, 'a big file that fills its blocks: exact from its stat');
$h = fopen("$B/s5", 'rb');
ok(fb_seek($h, 4831838208.0) && fread($h, 4) === 'MARK', 'to a position past 4 GB');
ok(fb_bytes_arg('5368709120') === 5368709120.0 && fb_bytes_arg(5368709120.0) === 5368709120.0 && fb_bytes_arg('-1') === -1.0, 'byte counts from the page');
$r = fb_read_bytes('fbtest', 's:Public', 'b32', 's5', '4831838208', 4, $e);
ok($r && base64_decode($r['data']) === 'MARK' && $r['size'] === 5368709120.0, 'the hex view past 4 GB (' . $e . ')');
// a model's file already there (2.2 GB): the download job sees it is complete
if (is_file("$B/f22")) {
    $p = fb_paths();
    @mkdir($p['jobs'], 0700, true);
    @mkdir($p['data'] . '/lists', 0700, true);
    $lid = 'abcdefabcdef0123';
    @unlink(fb_dl_log_file($lid));
    $mk = function ($id, $size) use ($B, $lid) {
        $job = array('id' => $id, 'user' => 'fbtest', 'op' => 'ai', 'service' => 'hf', 'label' => 'L: Hugging Face acme/big', 'dir' => $B, 'root' => dirname($B),
            'model' => 'acme/big', 'tag' => '', 'hdrs' => array(), 'gnu' => true, 'wget' => '/usr/bin/wget', 'ca' => array(), 'own' => array(), 'mode' => 0644, 'dmode' => 0755, 'admin' => false,
            'state' => 'queued', 'started' => time(), 'files' => 1, 'filesDone' => 0, 'bytes' => $size, 'bytesDone' => 0, 'speed' => 0, 'current' => '', 'errors' => array(), 'items' => array(),
            'dl' => array(array('url' => 'http://127.0.0.1:9/never', 'rel' => 'f22', 'size' => $size)), 'list' => $lid, 'listTz' => 'Europe/London');
        fb_write_file(fb_job_file($id), json_encode($job));
        exec(getenv('ARMPHP') . ' -f ' . escapeshellarg(getenv('APP') . '/web/job.php') . ' ' . $id . ' 2>&1', $o);
        return fb_read_json(fb_job_file($id));
    };
    $j = $mk('3232323232323201', 2306867200.0);
    $lg = (string)@file_get_contents(fb_dl_log_file($lid));
    ok($j['state'] === 'done' && $j['flist'][0]['st'] === 'skip' && strpos($lg, '[1/1] f22: already there with the right size (2.1 GB), not downloaded again.') !== false, 'a 2.2 GB model file already there is seen as complete (no "wrong size")');
    $j = $mk('3232323232323202', 2306867201.0);
    $lg = (string)@file_get_contents(fb_dl_log_file($lid));
    ok($j['state'] === 'failed' && $j['flist'][0]['st'] === 'err' && strpos($lg, '[1/1] f22: FAILED') !== false && strpos($lg, 'wget said:') !== false, '... one byte short: it is downloaded, and a failure is logged with what wget said');
    @unlink("$B/.f22.fb-part");
}
exit($fails ? 1 : 0);
PHPEOF
U=fbtest $ARMPHP "$T/t32.php" || RC=1
cat > "$T/dl32.php" <<'EOF'
<?php
$_GET = array('loc' => 's:Public', 'path' => 'b32');
if ($argv[1] === 'range') { $_GET['name'] = 's5'; $_SERVER['HTTP_RANGE'] = 'bytes=4831838208-4831838211'; } else $_GET['names'] = array($argv[1]);
$_SERVER['REQUEST_METHOD'] = 'GET';
putenv('FB_TEST_USER=fbtest');
require getenv('APP') . '/web/dl.php';
EOF
check "a download of a file past 4 GB (a range there)" "[ \"\$($ARMPHP '$T/dl32.php' range 2>/dev/null)\" = MARK ]"
$ARMPHP "$T/dl32.php" s5 2>/dev/null | head -c 1024 > "$T/h5.bin"
$ARMPHP "$T/dl32.php" s3 2>/dev/null | head -c 1024 > "$T/h3.bin"
check "tar of files over 2 and 4 GB: their sizes in the headers" "[ \"\$(dd if='$T/h5.bin' bs=1 skip=124 count=11 2>/dev/null)\" = 50000000000 ] && [ \"\$(dd if='$T/h3.bin' bs=1 skip=124 count=11 2>/dev/null)\" = 30000000000 ]"
rm -rf "$B"
fi

echo
if [ "$RC" -eq 0 ]; then echo "All tests passed."; else echo "Some tests failed."; exit 1; fi
