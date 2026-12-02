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
putenv("MCU_NAS_PROG=$np");
putenv("MCU_ROOT=$root");
putenv("MCU_PASSWD=$t/passwd");
putenv("MCU_GROUP=$t/group");
mkdir("$np/mycloudupgrade", 0755, true);
mkdir("$root/usr/local/bin", 0755, true);
require "$here/src/mycloudupgrade/web/lib.php";

echo "access control:\n";
check('admin via primary group is admin', mcu_user_is_admin('admin'));
check('member of administrators is admin', mcu_user_is_admin('yonevelt'));
check('root (uid 0) is admin', mcu_user_is_admin('root'));
check('other users are not', !mcu_user_is_admin('guest'));
check('unknown users are not', !mcu_user_is_admin('nobody'));
check('odd user names are refused', !mcu_user_is_admin('admin:x') && !mcu_user_is_admin('../admin'));
putenv('MCU_TEST_USER=guest');
$u = '';
check('denial names the user and the group', strpos(mcu_check_admin($u), '"guest", who is not in the "administrators" group') !== false);
putenv('MCU_TEST_USER=admin');
check('admin passes the check', mcu_check_admin($u) === '' && $u === 'admin');

echo "same-origin guard:\n";
$_SERVER['HTTP_HOST'] = 'nas.local:8543';
$_SERVER['HTTP_ORIGIN'] = 'https://nas.local:8543'; $_SERVER['HTTP_SEC_FETCH_SITE'] = 'same-origin';
check('same origin accepted', mcu_same_origin());
$_SERVER['HTTP_ORIGIN'] = 'https://evil.example';
check('other origin refused', !mcu_same_origin());
$_SERVER['HTTP_ORIGIN'] = 'https://nas.local:8543'; $_SERVER['HTTP_SEC_FETCH_SITE'] = 'cross-site';
check('cross-site fetch refused', !mcu_same_origin());
unset($_SERVER['HTTP_ORIGIN'], $_SERVER['HTTP_SEC_FETCH_SITE']);
check('requests without those headers pass (older browsers)', mcu_same_origin());

echo "paths:\n";
foreach (array('custom/persist/sbin', 'custom', 'a.b/c-d/e_f') as $ok) check("valid source $ok", mcu_valid_source($ok));
foreach (array('', '/etc', '../etc', 'custom/../..', 'a//b', 'a/./b', 'a b', 'a;rm', "a\nb", 'custom/') as $bad) {
    check('invalid source ' . json_encode($bad), !mcu_valid_source($bad));
}
check('target /usr/local/bin allowed', mcu_valid_target('/usr/local/bin'));
check('target /etc refused', !mcu_valid_target('/etc'));

echo "settings file:\n";
$c = mcu_conf_read();
check('defaults when there is no file', $c['restore_ssh_keys'] && $c['commands_source'] === 'custom/persist/sbin' && $c['commands_target'] === '/usr/local/bin');
$err = '';
$w = mcu_conf_write(array('restore_ssh_keys' => false, 'restore_profile' => true, 'link_commands' => true,
    'commands_source' => '/custom/apps/', 'commands_target' => '/usr/sbin'), $err);
$c = mcu_conf_read();
check('written and read back', $w !== false && !$c['restore_ssh_keys'] && $c['restore_profile'] && $c['commands_source'] === 'custom/apps' && $c['commands_target'] === '/usr/sbin');
check('file readable by the shell script', strpos(file_get_contents("$np/custom/mycloudupgrade.conf"), "restore_ssh_keys=no\n") !== false);
check('bad source refused', mcu_conf_write(array('commands_source' => '../etc', 'commands_target' => '/usr/sbin'), $err) === false);
check('bad target refused', mcu_conf_write(array('commands_source' => 'custom', 'commands_target' => '/etc'), $err) === false);
check('refused write leaves the file alone', mcu_conf_read()['commands_source'] === 'custom/apps');
put("$np/custom/mycloudupgrade.conf", "commands_source=../../etc\ncommands_target=/tmp\nrestore_profile=no\n");
$c = mcu_conf_read();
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
foreach (mcu_scan('custom/persist/sbin', '/usr/local/bin') as $r) $rows[$r['name']] = $r;
check('script detected', $rows['cmcli']['type'] === 'script (sh)' && $rows['cmcli']['command'] === 'cmcli');
check('linked state shown', $rows['cmcli']['state'] === 'linked');
check('ARM program in app folder detected', $rows['nano']['type'] === 'app folder' && $rows['nano']['note'] === 'runs bin/nano' && $rows['nano']['state'] === 'not linked yet');
check('app folder with same-name program', $rows['cryptomator-cli']['command'] === 'cryptomator-cli');
check('folder without a program is no command', $rows['empty']['command'] === '' && $rows['empty']['type'] === 'folder');
check('non-executable file noted', $rows['notes.txt']['command'] === '' && $rows['notes.txt']['note'] === 'not executable');
check('hidden entry ignored', $rows['.hidden']['command'] === '' && $rows['.hidden']['note'] === 'hidden - ignored');
check('name taken by firmware shown', $rows['fwtool']['state'] === 'name taken by firmware' && $rows['fwtool']['type'] === 'script (python3)');
check('ELF architecture read', mcu_describe_file("$s/nano/bin/nano") === 'program (ARM)');
check('missing folder gives null', mcu_scan('custom/nope', '/usr/local/bin') === null);
check('folder created', mcu_create_source('custom/new/apps', $err) && is_dir("$np/custom/new/apps"));
check('creating over a file refused', !mcu_create_source('custom/persist/sbin/cmcli', $err));

echo "SSH keys:\n";
$KEY1 = 'ssh-ed25519 AAAAC3NzaC1lZDI1NTE5AAAAIGtestkeyonlyfortestsAAAAAAAAAAAAAAAA me@pc';
$KEY2 = 'from="192.168.1.0/24" ssh-rsa AAAAB3NzaC1yc2EAAAADAQABAAABAQtestkeytwo other';
$n = 0;
check('keys with comments, options and CRLF accepted', mcu_check_keys("# mine\r\n$KEY1\r\n\r\n$KEY2\r\n", $n, $err) === "# mine\n$KEY1\n\n$KEY2\n" && $n === 2);
check('private key refused', mcu_check_keys("-----BEGIN OPENSSH PRIVATE KEY-----\nb3BlbnNzaA==\n", $n, $err) === false && strpos($err, 'PRIVATE') !== false);
check('garbage refused with line number', mcu_check_keys("$KEY1\nhello world\n", $n, $err) === false && strpos($err, 'Line 2') !== false);
check('empty text is allowed', mcu_check_keys('', $n, $err) === '' && $n === 0);
check('keys stored with mode 600', mcu_save_keys_text("$KEY1\n", $n, $err) && (fileperms("$np/custom/persist/settings/authorized_keys") & 0777) === 0600);
check('... and put in use (.ssh 700, file 600)', file_get_contents("$root/home/root/.ssh/authorized_keys") === "$KEY1\n"
    && (fileperms("$root/home/root/.ssh") & 0777) === 0700 && (fileperms("$root/home/root/.ssh/authorized_keys") & 0777) === 0600);

echo "profile:\n";
mcu_conf_write(array('restore_profile' => true, 'restore_ssh_keys' => true), $err);
check('profile stored and linked', mcu_save_profile_text("export A=1\r\nalias ll='ls -l'", $err)
    && file_get_contents("$np/custom/persist/settings/profile") === "export A=1\nalias ll='ls -l'\n"
    && readlink("$root/home/root/.profile") === "$np/custom/persist/settings/profile");
$ed = mcu_editor_text("$np/nope", "$root/home/root/.profile");
check('editor falls back to the file in use', $ed['from'] === 'live' && strpos($ed['text'], 'export A=1') === 0);

echo "SSH login mode:\n";
// fake sshd (fails on BROKEN), fake /proc with the listener and a session, a real process gets the HUP
mkdir("$t/bin", 0755, true);
put("$t/bin/sshd", "#!/bin/sh\n[ \"\$1\" = \"-t\" ] && ! grep -q BROKEN \"\$3\"\n", 0755);
$listener = proc_open('exec sh -c ' . escapeshellarg('trap "echo HUP >> ' . $t . '/hups" HUP; while :; do sleep 1; done'), array(), $pipes);
$lpid = proc_get_status($listener)['pid'];
put("$t/proc/$lpid/cmdline", "sshd: /usr/sbin/sshd -E /var/log/sshd.log -f /etc/ssh/sshd_config [listener] 0 of 10-100 startups");
put("$t/proc/999999/cmdline", "sshd: sshd@pts/0");
putenv("MCU_SSHD=$t/bin/sshd");
putenv("MCU_PROC=$t/proc");
put("$root/etc/ssh/sshd_config", "Port 22\nAllowUsers sshd\nPubkeyAuthentication yes\nPasswordAuthentication yes\nMatch User x\n  PasswordAuthentication yes\n");
$ss = mcu_ssh_status();
check('running sshd found, session ignored', $ss['running'] && $ss['password'] === 'yes' && $ss['config'] === "$root/etc/ssh/sshd_config");
check('key only applied', mcu_ssh_apply('key', $err));
usleep(1500000);
$cfg = file_get_contents("$root/etc/ssh/sshd_config");
check('... PasswordAuthentication no comes first', mcu_sshd_option(explode("\n", $cfg), 'PasswordAuthentication') === 'no');
check('... Match block untouched, other lines kept', strpos($cfg, "Match User x\n  PasswordAuthentication yes") !== false && strpos($cfg, 'AllowUsers sshd') !== false);
check('... sshd reloaded (HUP)', is_file("$t/hups"));
check('... status shows key only', mcu_ssh_status()['password'] === 'no');
check('storing no keys refused while key only is set', mcu_conf_write(array('ssh_login' => 'key'), $err) && !mcu_save_keys_text('', $n, $err) && strpos($err, 'lock you out') !== false);
unlink("$root/home/root/.ssh/authorized_keys");
check('key only refused when no key is in use', !mcu_ssh_apply('key', $err) && strpos($err, 'at least one') !== false);
put("$root/etc/ssh/sshd_config", "PasswordAuthentication no\nBROKEN\n");
check('config rejected by sshd -t is not used', !mcu_ssh_apply('key+password', $err) && strpos($err, 'rejected') !== false
    && file_get_contents("$root/etc/ssh/sshd_config") === "PasswordAuthentication no\nBROKEN\n");
check('unknown mode refused', !mcu_ssh_apply('none', $err));
proc_terminate($listener, 9);
rrmdir("$t/proc/$lpid");
check('SSH off: explained', !mcu_ssh_apply('key+password', $err) && strpos($err, 'Settings > Network') !== false && !mcu_ssh_status()['running']);
check('settings merge keeps ssh_login', mcu_conf_write(array('commands_target' => '/usr/local/bin'), $err) && mcu_conf_read()['ssh_login'] === 'key');

echo "uploads:\n";
$src = 'custom/persist/sbin';
$done = false;
check('first piece written', mcu_upload_chunk($src, 'tool.bin', 0, 6, 'abc', false, $done, $err) && !$done);
check('piece out of order refused', !mcu_upload_chunk($src, 'tool.bin', 5, 6, 'x', false, $done, $err));
check('restart and finish', mcu_upload_chunk($src, 'tool.bin', 0, 6, 'abc', false, $done, $err)
    && mcu_upload_chunk($src, 'tool.bin', 3, 6, 'def', false, $done, $err) && $done && file_get_contents("$s/tool.bin") === 'abcdef');
check('no leftover .part file', !file_exists("$s/.upload-tool.bin.part"));
check('existing file not replaced without asking', !mcu_upload_chunk($src, 'tool.bin', 0, 1, 'z', false, $done, $err) && $err === 'exists');
check('replaced when asked', mcu_upload_chunk($src, 'tool.bin', 0, 1, 'z', true, $done, $err) && $done && file_get_contents("$s/tool.bin") === 'z');
check('empty file uploads', mcu_upload_chunk($src, 'empty.txt', 0, 0, '', false, $done, $err) && $done && filesize("$s/empty.txt") === 0);
foreach (array('../x', '.hidden', 'a/b', 'a b', '', 'x..y') as $bad) {
    check('bad file name refused: ' . json_encode($bad), !mcu_upload_chunk($src, $bad, 0, 1, 'x', false, $done, $err));
}
check('missing source folder refused', !mcu_upload_chunk('custom/none', 'a', 0, 1, 'x', false, $done, $err));

echo "install:\n";
$work = "$t/arch";
mkdir("$work/app/bin", 0755, true);
put("$work/app/bin/app", "#!/bin/sh\n", 0755);
put("$work/app/README", "hi\n");
exec('cd ' . escapeshellarg($work) . ' && tar -czf ' . escapeshellarg("$s/app.tar.gz") . ' app && tar -cf ' . escapeshellarg("$s/plain.tar") . ' app');
$inst = array();
check('tar.gz installed', mcu_install_archive($src, 'app.tar.gz', false, $inst, $err) && $inst === array('app'));
check('... execute bit kept', is_executable("$s/app/bin/app"));
check('... archive kept when not asked to delete', is_file("$s/app.tar.gz"));
check('plain .tar installed and deleted when asked', mcu_install_archive($src, 'plain.tar', true, $inst, $err) && !file_exists("$s/plain.tar"));
exec('cd ' . escapeshellarg($work) . ' && tar -czf ' . escapeshellarg("$s/evil1.tgz") . ' --absolute-names ' . escapeshellarg("$work/app/README") . ' 2>/dev/null');
check('absolute paths refused', !mcu_install_archive($src, 'evil1.tgz', false, $inst, $err) && strpos($err, 'outside') !== false);
mkdir("$work/d", 0755, true);
put("$work/x", "x");
exec('cd ' . escapeshellarg("$work/d") . ' && tar -czf ' . escapeshellarg("$s/evil2.tgz") . ' --absolute-names ../x 2>/dev/null');
check('archive really holds ../x', strpos(shell_exec('tar -tzf ' . escapeshellarg("$s/evil2.tgz")), '../x') !== false);
check('../ paths refused', !mcu_install_archive($src, 'evil2.tgz', false, $inst, $err) && !file_exists("$np/custom/persist/x"));
symlink('/etc', "$work/d/etclink");
exec('cd ' . escapeshellarg("$work/d") . ' && tar -czf ' . escapeshellarg("$s/evil3.tgz") . ' etclink');
check('links pointing outside refused', !mcu_install_archive($src, 'evil3.tgz', false, $inst, $err) && !is_link("$s/etclink"));
put("$s/fake.tar.gz", "not an archive");
check('broken archive reported', !mcu_install_archive($src, 'fake.tar.gz', false, $inst, $err) && strpos($err, 'not a valid archive') !== false);
check('only archives can be installed', !mcu_install_archive($src, 'notes.txt', false, $inst, $err));
if (trim((string)shell_exec('command -v busybox'))) {
    // the NAS uses BusyBox tar, which reports stripped paths as a warning instead of listing them
    put("$t/bb/tar", "#!/bin/sh\nexec busybox tar \"\$@\"\n", 0755);
    $path = getenv('PATH');
    putenv("PATH=$t/bb:$path");
    rrmdir("$s/app");
    check('BusyBox tar: good archive installed', mcu_install_archive($src, 'app.tar.gz', false, $inst, $err) && is_executable("$s/app/bin/app"));
    check('BusyBox tar: absolute paths refused', !mcu_install_archive($src, 'evil1.tgz', false, $inst, $err));
    check('BusyBox tar: ../ paths refused', !mcu_install_archive($src, 'evil2.tgz', false, $inst, $err) && !file_exists("$s/x"));
    check('BusyBox tar: links pointing outside refused', !mcu_install_archive($src, 'evil3.tgz', false, $inst, $err));
    putenv("PATH=$path");
}
$rows = array();
foreach (mcu_scan($src, '/usr/local/bin') as $r) $rows[$r['name']] = $r;
check('archives offer Install', $rows['app.tar.gz']['action'] === 'install' && $rows['app.tar.gz']['type'] === 'archive');
check('non-executable files offer Make executable', $rows['notes.txt']['action'] === 'chmod');
check('made executable', mcu_make_executable($src, 'notes.txt', $err) && is_executable("$s/notes.txt"));
check('folders cannot be made executable', !mcu_make_executable($src, 'app', $err));

echo "deleting:\n";
put("$s/gone.txt", "x");
mkdir("$s/oldapp/bin", 0755, true);
put("$s/oldapp/bin/oldapp", "#!/bin/sh\n", 0755);
symlink("$s/oldapp/bin/oldapp", "$root/usr/local/bin/oldapp");
symlink("$s/gone.txt", "$root/usr/local/bin/gone");
put("$t/outside/keep.txt", "keep");
symlink("$t/outside", "$s/outlink");
$del = array();
check('file, app folder and link deleted', mcu_delete($src, array('gone.txt', 'oldapp', 'outlink'), $del, $err)
    && $del === array('gone.txt', 'oldapp', 'outlink') && !file_exists("$s/gone.txt") && !file_exists("$s/oldapp") && !is_link("$s/outlink"));
check('... their command links removed', !is_link("$root/usr/local/bin/oldapp") && !is_link("$root/usr/local/bin/gone"));
check('... a link is removed, not followed', is_file("$t/outside/keep.txt"));
check('nothing selected refused', !mcu_delete($src, array(), $del, $err));
foreach (array('..', '.', '../x', 'a/b', '') as $bad) {
    check('bad name refused: ' . json_encode($bad), !mcu_delete($src, array($bad), $del, $err));
}
check('missing entry reported', !mcu_delete($src, array('nothere'), $del, $err) && strpos($err, 'not found') !== false);
check('partial result reported', !mcu_delete($src, array('notes.txt', 'nothere'), $del, $err) && $del === array('notes.txt')
    && strpos($err, 'Deleted 1') === 0);
check('stored settings protected', !mcu_delete('custom/persist', array('settings'), $del, $err) && is_dir("$np/custom/persist/settings"));
check('persist.d protected', !mcu_delete('custom', array('persist.d'), $del, $err));
check('inside settings refused', !mcu_delete('custom/persist/settings', array('authorized_keys'), $del, $err));
check('the app folder refused', !mcu_delete('mycloudupgrade', array('web'), $del, $err) && is_dir("$np/mycloudupgrade"));
check('bad folder refused', !mcu_delete('../etc', array('passwd'), $del, $err));
put("$np/custom/persist.d/old.sh", "echo old\n");
check('script deleted from persist.d', mcu_delete('custom/persist.d', array('old.sh'), $del, $err) && !file_exists("$np/custom/persist.d/old.sh"));
check('upload into persist.d', mcu_upload_chunk('custom/persist.d', '60-new.sh', 0, 3, "ls\n", false, $done, $err) && $done
    && is_file("$np/custom/persist.d/60-new.sh"));

echo "downloads:\n";
$d = mcu_download_file('keys');
check('key file offered as authorized_keys', $d !== null && $d['name'] === 'authorized_keys' && $d['text'] === file_get_contents("$np/custom/persist/settings/authorized_keys"));
$d = mcu_download_file('profile');
check('profile offered', $d !== null && $d['name'] === 'profile');
check('anything else refused', mcu_download_file('../../etc/passwd') === null && mcu_download_file('') === null);

echo "status:\n";
$st = mcu_status();
check('status has ssh, keys and profile', isset($st['ssh']['running'], $st['keys']['text'], $st['profile']['text']) && $st['name'] === 'My Cloud Upgrade');
check('version reported', $st['version'] === MCU_VERSION);

rrmdir($t);
echo "\n" . ($fails === 0 ? "All web tests passed." : "$fails web test(s) failed.") . "\n";
exit($fails === 0 ? 0 : 1);
