#!/bin/sh
# called before the app is removed; restored files stay until the next reboot
rm -f "${MCU_ROOT:-}/var/www/apps/mycloudupgrade"
rm -f "${MCU_MARKER:-/tmp/mycloudupgrade.done}"
exit 0
