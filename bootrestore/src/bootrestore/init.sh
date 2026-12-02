#!/bin/sh
# called by the App Server after install and when it (re)scans apps
path=${1:-$(dirname "$0")}
"$path/bootrestore.sh"
exit 0
