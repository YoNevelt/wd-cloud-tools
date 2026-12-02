#!/bin/sh
# Saves root's current login settings (.profile) and SSH keys (authorized_keys) into Boot Restore's
# fixed folder, the same as the "Save current" buttons on its settings page, then applies them.
# Run over SSH as root. Adjust NAS_PROG if the app is installed on a volume other than HD_a2.
set -e
NAS_PROG=/mnt/HD/HD_a2/Nas_Prog
SETTINGS=$NAS_PROG/custom/persist/settings
mkdir -p "$SETTINGS"

if [ -f /home/root/.profile ] && [ ! -L /home/root/.profile ]; then
    cp /home/root/.profile "$SETTINGS/profile"
    echo "saved /home/root/.profile"
elif [ ! -f "$SETTINGS/profile" ]; then
    cp "$(dirname "$0")/profile" "$SETTINGS/profile"
    echo "no .profile yet - saved the example profile"
fi

if [ -f /home/root/.ssh/authorized_keys ]; then
    cp /home/root/.ssh/authorized_keys "$SETTINGS/authorized_keys"
    chmod 600 "$SETTINGS/authorized_keys"
    echo "saved /home/root/.ssh/authorized_keys"
else
    echo "no /home/root/.ssh/authorized_keys - set up key login first, then run this again"
fi

"$NAS_PROG/bootrestore/bootrestore.sh" --force
tail -n 20 "$NAS_PROG/custom/bootrestore.log"
