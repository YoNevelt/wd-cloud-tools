#!/bin/sh
# called before the app is removed: lock all vaults and remove the page link.
# The vault list (Nas_Prog/custom/cryptomator) and the vaults themselves are kept.
path=$(cd "$(dirname "$0")" && pwd)
sh "$path/lockall.sh"
rm -f "${CRYPTOMATOR_ROOT:-}/var/www/apps/cryptomator"
exit 0
