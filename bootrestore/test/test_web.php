<?php
// Tests for the settings page functions (web/lib.php) against a fake NAS folder.
// Usage: php test/test_web.php
$here = dirname(__DIR__);
$t = sys_get_temp_dir() . '/brweb' . getmypid();
$np = "$t/Nas_Prog";
$root = "$t/root";
$fails = 0;

function check($name, $ok)
{
    global $fails;
    echo ($ok ? "  ok    " : "  FAIL  ") . $name . "\n";
    if (!$ok) $fails++;
}
function rrmdir($d)
{
    if (is_link($d) || is_file($d)) { unlink($d); return; }
    if (!is_dir($d)) return;
    foreach (scandir($d) as $f) if ($f !== '.' && $f !== '..') rrmdir("$d/$f");
    rmdir($d);
}
function put($f, $text, $mode = 0644)
{
    @mkdir(dirname($f), 0755, true);
    file_put_contents($f, $text);
    chmod($f, $mode);
}

// fake system files and NAS layout
put("$t/passwd", "root:x:0:0::/home/root:/bin/sh\nadmin:x:500:1001::/home/admin:/bin/sh\nyonevelt:x:1001:2002::/home/yonevelt:/bin/sh\nguest:x:1002:2002::/home/guest:/bin/sh\n");
put("$t/group", "administrators:x:1001:yonevelt\nadmins:x:2002:guest\n");
putenv("BOOTRESTORE_NAS_PROG=$np");
putenv("BOOTRESTORE_ROOT=$root");
putenv("BOOTRESTORE_PASSWD=$t/passwd");
putenv("BOOTRESTORE_GROUP=$t/group");
mkdir("$np/bootrestore", 0755, true);
mkdir("$root/usr/local/bin", 0755, true);
require "$here/src/bootrestore/web/lib.php";

echo "access control:\n";
check('admin via primary group is admin', br_user_is_admin('admin'));
check('member of administrators is admin', br_user_is_admin('yonevelt'));
check('root (uid 0) is admin', br_user_is_admin('root'));
check('other users are not', !br_user_is_admin('guest'));
check('unknown users are not', !br_user_is_admin('nobody'));
check('odd user names are refused', !br_user_is_admin('admin:x') && !br_user_is_admin('../admin'));
putenv('BOOTRESTORE_TEST_USER=guest');
$u = '';
check('denial names the user and the group', strpos(br_check_admin($u), '"guest", who is not in the "administrators" group') !== false);
putenv('BOOTRESTORE_TEST_USER=admin');
check('admin passes the check', br_check_admin($u) === '' && $u === 'admin');

echo "same-origin guard:\n";
$_SERVER['HTTP_HOST'] = 'nas.local:8543';
$_SERVER['HTTP_ORIGIN'] = 'https://nas.local:8543'; $_SERVER['HTTP_SEC_FETCH_SITE'] = 'same-origin';
check('same origin accepted', br_same_origin());
$_SERVER['HTTP_ORIGIN'] = 'https://evil.example';
check('other origin refused', !br_same_origin());
$_SERVER['HTTP_ORIGIN'] = 'https://nas.local:8543'; $_SERVER['HTTP_SEC_FETCH_SITE'] = 'cross-site';
check('cross-site fetch refused', !br_same_origin());
unset($_SERVER['HTTP_ORIGIN'], $_SERVER['HTTP_SEC_FETCH_SITE']);
check('requests without those headers pass (older browsers)', br_same_origin());

echo "paths:\n";
foreach (array('custom/persist/sbin', 'custom', 'a.b/c-d/e_f') as $ok) check("valid source $ok", br_valid_source($ok));
foreach (array('', '/etc', '../etc', 'custom/../..', 'a//b', 'a/./b', 'a b', 'a;rm', "a\nb", 'custom/') as $bad) {
    check('invalid source ' . json_encode($bad), !br_valid_source($bad));
}
check('target /usr/local/bin allowed', br_valid_target('/usr/local/bin'));
check('target /etc refused', !br_valid_target('/etc'));

echo "settings file:\n";
$c = br_conf_read();
check('defaults when there is no file', $c['restore_ssh_keys'] && $c['commands_source'] === 'custom/persist/sbin' && $c['commands_target'] === '/usr/local/bin');
$err = '';
$w = br_conf_write(array('restore_ssh_keys' => false, 'restore_profile' => true, 'link_commands' => true,
    'commands_source' => '/custom/apps/', 'commands_target' => '/usr/sbin'), $err);
$c = br_conf_read();
check('written and read back', $w !== false && !$c['restore_ssh_keys'] && $c['restore_profile'] && $c['commands_source'] === 'custom/apps' && $c['commands_target'] === '/usr/sbin');
check('file readable by the shell script', strpos(file_get_contents("$np/custom/bootrestore.conf"), "restore_ssh_keys=no\n") !== false);
check('bad source refused', br_conf_write(array('commands_source' => '../etc', 'commands_target' => '/usr/sbin'), $err) === false);
check('bad target refused', br_conf_write(array('commands_source' => 'custom', 'commands_target' => '/etc'), $err) === false);
check('refused write leaves the file alone', br_conf_read()['commands_source'] === 'custom/apps');
put("$np/custom/bootrestore.conf", "commands_source=../../etc\ncommands_target=/tmp\nrestore_profile=no\n");
$c = br_conf_read();
check('hand-edited bad values are ignored', $c['commands_source'] === 'custom/persist/sbin' && $c['commands_target'] === '/usr/local/bin' && !$c['restore_profile']);

echo "folder listing:\n";
$s = "$np/custom/persist/sbin";
put("$s/cmcli", "#!/bin/sh\necho\n", 0755);
put("$s/notes.txt", "hello\n", 0644);
put("$s/nano/bin/nano", "\x7fELF\x01\x01\x01" . str_repeat("\0", 11) . "\x28\x00" . str_repeat("\0", 40), 0755);
put("$s/cryptomator-cli/cryptomator-cli", "#!/bin/sh\n", 0755);
mkdir("$s/empty", 0755, true);
put("$s/.hidden", "#!/bin/sh\n", 0755);
put("$s/fwtool", "#!/usr/bin/env python3\n", 0755);
put("$root/usr/local/bin/fwtool", "firmware");
symlink("$s/cmcli", "$root/usr/local/bin/cmcli");
$rows = array();
foreach (br_scan('custom/persist/sbin', '/usr/local/bin') as $r) $rows[$r['name']] = $r;
check('script detected', $rows['cmcli']['type'] === 'script (sh)' && $rows['cmcli']['command'] === 'cmcli');
check('linked state shown', $rows['cmcli']['state'] === 'linked');
check('ARM program in app folder detected', $rows['nano']['type'] === 'app folder' && $rows['nano']['note'] === 'runs bin/nano' && $rows['nano']['state'] === 'not linked yet');
check('app folder with same-name program', $rows['cryptomator-cli']['command'] === 'cryptomator-cli');
check('folder without a program is no command', $rows['empty']['command'] === '' && $rows['empty']['type'] === 'folder');
check('non-executable file noted', $rows['notes.txt']['command'] === '' && strpos($rows['notes.txt']['note'], 'chmod +x') !== false);
check('hidden entry ignored', $rows['.hidden']['command'] === '' && $rows['.hidden']['note'] === 'hidden - ignored');
check('name taken by firmware shown', $rows['fwtool']['state'] === 'name taken by firmware' && $rows['fwtool']['type'] === 'script (python3)');
check('ELF architecture read', br_describe_file("$s/nano/bin/nano") === 'program (ARM)');
check('missing folder gives null', br_scan('custom/nope', '/usr/local/bin') === null);
check('folder created', br_create_source('custom/new/apps', $err) && is_dir("$np/custom/new/apps"));
check('creating over a file refused', !br_create_source('custom/persist/sbin/cmcli', $err));

echo "saving keys and profile:\n";
check('no keys to save is an error', !br_save_keys($err));
put("$root/home/root/.ssh/authorized_keys", "ssh-ed25519 AAAA one\n", 0600);
check('keys saved with mode 600', br_save_keys($err) && (fileperms("$np/custom/persist/settings/authorized_keys") & 0777) === 0600);
put("$root/home/root/.profile", "export A=1\n");
check('profile saved', br_save_profile($err) && file_get_contents("$np/custom/persist/settings/profile") === "export A=1\n");
unlink("$root/home/root/.profile");
symlink("$np/custom/persist/settings/profile", "$root/home/root/.profile");
check('linked profile is not saved over itself', !br_save_profile($err) && strpos($err, 'already a link') !== false);

echo "status:\n";
$st = br_status();
check('keys same as in use', $st['keys']['saved'] === 1 && $st['keys']['same'] === true);
check('profile linked', $st['profile']['linked'] === true);
check('version reported', $st['version'] === BR_VERSION);

rrmdir($t);
echo "\n" . ($fails === 0 ? "All web tests passed." : "$fails web test(s) failed.") . "\n";
exit($fails === 0 ? 0 : 1);
