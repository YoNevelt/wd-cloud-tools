#!/bin/sh
# removes only the app's own folder; Nas_Prog/custom/filebrowser (settings, sign-ins) is kept
path=$1
case "$path" in
    */Nas_Prog/filebrowser) rm -rf "$path" ;;
esac
exit 0
