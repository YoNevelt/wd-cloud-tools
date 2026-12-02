#!/bin/sh
# removes only the app's own folder; Nas_Prog/custom/cryptomator (the vault list) and the vaults are kept
path=$1
case "$path" in
    */Nas_Prog/cryptomator) rm -rf "$path" ;;
esac
exit 0
