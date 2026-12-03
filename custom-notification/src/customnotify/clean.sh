#!/bin/sh
# called before the app is removed: remove the page link. The NAS's SMS settings stay as they are, and so
# does Nas_Prog/custom/customnotify (the copy of the earlier SMS provider settings and the change log).
rm -f "${CN_ROOT:-}/var/www/apps/customnotify"
exit 0
