#!/bin/sh
# restored files are left in place; they disappear with the next reboot anyway
rm -f "${BOOTRESTORE_MARKER:-/tmp/bootrestore.done}"
exit 0
