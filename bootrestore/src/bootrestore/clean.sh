#!/bin/sh
# called before the app is removed; restored files stay until the next reboot
rm -f "${BOOTRESTORE_ROOT:-}/var/www/apps/bootrestore"
rm -f "${BOOTRESTORE_MARKER:-/tmp/bootrestore.done}"
exit 0
