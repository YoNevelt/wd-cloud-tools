#!/bin/bash
# File operations on a mounted (unlocked) vault. Usage: test_fs.sh <mounted folder> [scratch folder]
# Run it as the vault user (e.g. sudo -u yonevelt). Prints FAIL lines on problems, DONE at the end.
HERE=$(cd "$(dirname "$0")/.." && pwd)
M="$1/run$$"; S="${2:-/tmp}/fstest-scratch-$$"; mkdir -p "$M" "$S"
fail() { echo "FAIL: $*"; }
cd "$M" || exit 1
# small file
echo hello > a.txt && [ "$(cat a.txt)" = hello ] || fail small
# append
echo world >> a.txt && [ "$(cat a.txt)" = $'hello\nworld' ] || fail append
# big random file
head -c 50000000 /dev/urandom > $S/big; cp $S/big big.bin; cmp -s $S/big big.bin || fail big-copy
[ "$(stat -c %s big.bin)" = 50000000 ] || fail big-size
# random-offset overwrite with dd
dd if=/dev/urandom of=$S/patch bs=1 count=7777 status=none
dd if=$S/patch of=big.bin bs=1 seek=1234567 conv=notrunc status=none
dd if=$S/patch of=$S/big bs=1 seek=1234567 conv=notrunc status=none
cmp -s $S/big big.bin || fail patch
# truncate shrink / extend
truncate -s 100000 big.bin; truncate -s 100000 $S/big; cmp -s $S/big big.bin || fail truncate-shrink
truncate -s 300000 big.bin; truncate -s 300000 $S/big; cmp -s $S/big big.bin || fail truncate-extend
# O_TRUNC rewrite
echo short > big.bin; [ "$(cat big.bin)" = short ] || fail otrunc
# dirs
mkdir -p d1/d2/d3 && echo x > d1/d2/d3/f && [ -f d1/d2/d3/f ] || fail mkdir-p
mv d1 dX && [ "$(cat dX/d2/d3/f)" = x ] || fail rename-dir
[ -e d1 ] && fail old-dir-still-there
mv dX/d2/d3/f dX/g && [ "$(cat dX/g)" = x ] || fail rename-file
echo new > n1; echo old > n2; mv n1 n2 && [ "$(cat n2)" = new ] && [ ! -e n1 ] || fail rename-replace
mkdir e1 e2; mv e1 e2 2>/dev/null; [ -d e2 ] && [ ! -e e1 ] || fail rename-dir-over-empty
mkdir f1 f2; touch f2/x; mv -T f1 f2 2>/dev/null && fail rename-over-nonempty
rmdir dX/d2/d3 && [ ! -e dX/d2/d3 ] || fail rmdir
rmdir dX 2>/dev/null && fail rmdir-nonempty
rm -r dX f1 f2 e2 || fail rm-r
# unlink while open
exec 5<>openfile; echo data >&5; rm openfile; [ -e openfile ] && fail unlink-open-visible; echo more >&5; exec 5>&-
# timestamps
touch -d '2020-01-02 03:04:05' a.txt; [ "$(stat -c %Y a.txt)" = "$(date -d '2020-01-02 03:04:05' +%s)" ] || fail mtime
# symlink
ln -s a.txt link && [ "$(readlink link)" = a.txt ] && [ "$(cat link)" = $'hello\nworld' ] || fail symlink
# hard link refused
ln a.txt hard 2>/dev/null && fail hardlink-allowed
# many files + readdir
mkdir many; for i in $(seq 1 1500); do echo $i > many/file-$i-$(printf '%0100d' 0); done
[ "$(ls many | wc -l)" = 1500 ] || fail "readdir count $(ls many | wc -l)"
[ "$(cat many/file-777-$(printf '%0100d' 0))" = 777 ] || fail long-name
# long name (>220 chars -> cryptofs shortening)
L=$(printf 'n%.0s' $(seq 1 240)); echo long > $L && [ "$(cat $L)" = long ] || fail very-long-name
# unicode
echo ü > 'Ärger ünd Öl €.txt' && [ "$(cat 'Ärger ünd Öl €.txt')" = ü ] || fail unicode
# exclusive create
set -o noclobber; echo x > a.txt 2>/dev/null && fail noclobber; set +o noclobber
# parallel writers
for j in 1 2 3 4; do (head -c 3000000 /dev/urandom > $S/p$j; cp $S/p$j par$j) & done; wait
for j in 1 2 3 4; do cmp -s $S/p$j par$j || fail parallel$j; done
# tar round trip of a tree
mkdir $S/tree; (cd "$HERE" && tar cf - src helper) | (cd $S/tree && tar xf -)
cp -a $S/tree tree && diff -r $S/tree tree >/dev/null || fail tree-copy
# statfs / du
df "$M" >/dev/null || fail df
echo DONE
