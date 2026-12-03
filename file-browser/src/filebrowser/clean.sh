#!/bin/sh
# called before the app is removed: take the page away. The settings and sign-ins in
# Nas_Prog/custom/filebrowser are kept.
rm -f "${FB_ROOT:-}/var/www/apps/filebrowser"
exit 0
