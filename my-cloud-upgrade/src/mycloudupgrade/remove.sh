#!/bin/sh
# removes only the app's own folder; Nas_Prog/custom (your files) is kept
path=$1
case "$path" in
    */Nas_Prog/mycloudupgrade) rm -rf "$path" ;;
esac
exit 0
