#!/bin/sh
# called when the app is disabled: lock all vaults (their files stay where they are)
path=$(cd "$(dirname "$0")" && pwd)
sh "$path/lockall.sh"
exit 0
