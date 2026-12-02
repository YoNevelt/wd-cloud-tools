#!/bin/sh
# called when the app is enabled (also at boot); restores only once per boot
path=$(dirname "$0")
"$path/bootrestore.sh"
exit 0
