#!/bin/sh
# removes only the app's own folder; Nas_Prog/custom/customnotify (the settings) is kept
path=$1
case "$path" in
    */Nas_Prog/customnotify) rm -rf "$path" ;;
esac
exit 0
