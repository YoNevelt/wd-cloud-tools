#!/bin/sh
# called when the app is disabled: take the page away, so nobody can sign in while it is off.
# Copy / move / delete jobs that are running finish on their own.
rm -f "${FB_ROOT:-}/var/www/apps/filebrowser"
exit 0
